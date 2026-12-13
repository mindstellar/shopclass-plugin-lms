<?php

/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms;

use mindstellar\auth\Actor;
use mindstellar\currency\Money;
use mindstellar\database\Db;
use mindstellar\exception\ForbiddenException;
use mindstellar\exception\InvalidException;
use mindstellar\exception\RefusedException;
use mindstellar\listing\form\ListingForm;
use mindstellar\listing\ListingInput;
use mindstellar\listing\ListingService;
use mindstellar\listing\ListingStore;
use mindstellar\listing\PhotoService;
use mindstellar\listing\PhotoStore;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;
use mindstellar\utility\Utils;

/**
 * A teacher's course details: the product (title, description, category, price, photo) and the course facts.
 * Only a teacher's own draft is reached; anything else answers not_found. The owner always comes from the account.
 */
final class CourseDetails
{
    private ?ListingService $listings;

    public function __construct(
        private Courses $courses,
        private TeacherPolicy $policy,
        private TeacherSettings $settings,
        ?ListingService $listings = null
    ) {
        $this->listings = $listings;
    }

    public static function real(): self
    {
        return new self(Plugin::courses(), TeacherPolicy::real(), new TeacherSettings());
    }

    /**
     * Make a draft course: the product posted as the teacher role, then its course row.
     *
     * @param array{title:string,description:string,category:int,price:string,learn:string,certificate:bool,photo:?string} $in
     */
    public function create(Editor $by, array $in): EditResult
    {
        $userId = $by->userId();
        if ($by->isAdmin() || !$this->policy->mayCreate($userId)) {
            return self::notFound();
        }
        $errors = $this->errors($in);
        if ($errors !== array()) {
            return self::invalid($errors);
        }
        [$photo, $photoError] = self::photo($in['photo'] ?? null);
        $actor = self::actor($userId);
        try {
            $id = $this->listings()->create(ListingInput::fromArray($this->form($in, $photo), $actor, true), $actor)->id();
        } catch (\Throwable $e) {
            return self::refusal($e);
        }

        try {
            $this->courses->save(new Course($id, !empty($in['certificate']), array(), '', Course::learnFromText((string) ($in['learn'] ?? '')), Course::DRAFT));
        } catch (\Throwable $e) {
            $this->listings()->delete($id, self::secret($id), $actor);

            return EditResult::fail(EditResult::REFUSED, __('The course could not be saved. Try again.', 'lms'));
        }

        return new EditResult(true, EditResult::ADDED, __('The draft is saved.', 'lms'), $id, 0, $photoError);
    }

    /**
     * Save the details of an own draft: the product first, then the course facts under the course lock.
     *
     * @param array{title:string,description:string,category:int,price:string,learn:string,certificate:bool,photo:?string} $in
     */
    public function save(Editor $by, int $itemId, array $in): EditResult
    {
        $userId = $by->userId();
        if (!$this->mayEdit($by, $itemId)) {
            return self::notFound();
        }
        $errors = $this->errors($in);
        if ($errors !== array()) {
            return self::invalid($errors, $itemId);
        }
        [$photo, $photoError] = self::photo($in['photo'] ?? null);
        $actor  = self::actor($userId);
        $before = self::photoIds($itemId);
        try {
            $this->update($itemId, $in, $photo, $actor);
            if ($photo !== null) {
                $this->replacePhoto($itemId, $in, $photo, $before, $actor);
            }
        } catch (\Throwable $e) {
            return self::refusal($e, $itemId);
        }

        return $this->courses->change(
            $itemId,
            function (?Course $course) use ($userId, $in, $photoError): EditResult {
                if ($course === null || !$this->policy->mayEdit($userId, $course)) {
                    return self::notFound();
                }
                $course->certificate = !empty($in['certificate']);
                $course->learn       = Course::learnFromText((string) ($in['learn'] ?? ''));
                $this->courses->save($course);

                return new EditResult(true, EditResult::SAVED, __('The draft is saved.', 'lms'), $course->itemId, 0, $photoError);
            },
            static fn (): EditResult => EditResult::fail(EditResult::BUSY, CourseEditor::busy(), $itemId)
        );
    }

    /**
     * What the details form shows for an own draft, or null for any other course.
     *
     * @return array{title:string,description:string,category:int,price:string,currency:string,learn:string,certificate:bool,state:string,photo:string,share:int}|null
     */
    public function read(Editor $by, int $itemId): ?array
    {
        if (!$this->mayEdit($by, $itemId)) {
            return null;
        }
        $course = $this->courses->find($itemId);
        $row    = ListingStore::find($itemId, array('fk_i_category_id', 'i_price', 'fk_c_currency_code'));
        if ($course === null || $row === null) {
            return null;
        }
        $texts = array_column(
            Db::select('SELECT fk_c_locale_code, s_title, s_description FROM ' . DB_TABLE_PREFIX . 't_item_description WHERE fk_i_item_id = ?', array($itemId)),
            null,
            'fk_c_locale_code'
        );
        $text  = $texts[self::locale()] ?? (reset($texts) ?: array());
        $photo = PhotoStore::firstImage($itemId);

        return array(
            'title'       => (string) ($text['s_title'] ?? ''),
            'description' => (string) ($text['s_description'] ?? ''),
            'category'    => (int) $row['fk_i_category_id'],
            'price'       => is_numeric($row['i_price']) ? Money::fromMicros((int) $row['i_price'], Money::decimals((string) $row['fk_c_currency_code'] ?: null)) : '',
            'currency'    => (string) ($row['fk_c_currency_code'] ?: osc_currency()),
            'learn'       => implode("\n", $course->learn),
            'certificate' => $course->certificate,
            'state'       => $course->state,
            'photo'       => $photo === null ? '' : (string) osc_get_resource_url($photo, 'preview'),
            'share'       => $this->settings->share(),
        );
    }

    private function mayEdit(Editor $by, int $itemId): bool
    {
        $course = $by->isAdmin() ? null : $this->courses->find($itemId);

        return $course !== null && $this->policy->mayEdit($by->userId(), $course);
    }

    /**
     * The plugin's own checks, before core sees the form: a title, an allowed category and a price core can read.
     *
     * @return array<string,string> field => message
     */
    private function errors(array $in): array
    {
        $errors = array();
        if (trim((string) ($in['title'] ?? '')) === '') {
            $errors['title'] = __('Add a title.', 'lms');
        }
        $price = trim((string) ($in['price'] ?? ''));
        if ($price !== '' && Money::parse($price) === null) {
            $errors['price'] = _m('Price must be a number.');
        }
        if (!$this->settings->allows((int) ($in['category'] ?? 0))) {
            $errors['category'] = __('Pick a category.', 'lms');
        }

        return $errors;
    }

    /**
     * What ListingInput reads. Nothing about the owner, the contact, the place or the product options comes from $in.
     *
     * @return array<string,mixed>
     */
    private function form(array $in, ?string $photo): array
    {
        $locale = self::locale();

        return array(
            'catId'       => (string) (int) $in['category'],
            'title'       => array($locale => (string) $in['title']),
            'description' => array($locale => (string) ($in['description'] ?? '')),
            'price'       => trim((string) ($in['price'] ?? '')),
            'currency'    => (string) osc_currency(),
            'product'     => array('sell' => '1'),
            'photos'      => $photo === null ? array() : array($photo),
        );
    }

    /** One edit of the product, keeping the place it has. */
    private function update(int $itemId, array $in, ?string $photo, Actor $actor): void
    {
        $place = ListingStore::location($itemId) ?? array();
        $form  = array(
            'id'        => $itemId,
            'secret'    => self::secret($itemId),
            'countryId' => (string) ($place['fk_c_country_code'] ?? ''),
            'country'   => (string) ($place['s_country'] ?? ''),
            'regionId'  => (string) ($place['fk_i_region_id'] ?? ''),
            'region'    => (string) ($place['s_region'] ?? ''),
            'cityId'    => (string) ($place['fk_i_city_id'] ?? ''),
            'city'      => (string) ($place['s_city'] ?? ''),
            'cityArea'  => (string) ($place['s_city_area'] ?? ''),
            'address'   => (string) ($place['s_address'] ?? ''),
        ) + $this->form($in, $photo);
        $this->listings()->update(ListingInput::fromArray($form, $actor, false), $actor);
    }

    /**
     * A course keeps one photo: the old ones go once the new one is stored. When the listing had no room for it,
     * the old ones go first and the photo is saved again.
     *
     * @param int[] $before
     */
    private function replacePhoto(int $itemId, array $in, string $photo, array $before, Actor $actor): void
    {
        $stored = array_diff(self::photoIds($itemId), $before) !== array();
        if (!$stored && !is_file($photo)) {
            return;
        }
        $photos = new PhotoService();
        foreach ($before as $old) {
            $photos->delete($old, $itemId, $actor);
        }
        if (!$stored) {
            $this->update($itemId, $in, $photo, $actor);
        }
    }

    /** @return int[] */
    private static function photoIds(int $itemId): array
    {
        return array_map(static fn (array $row): int => (int) $row['pk_i_id'], PhotoStore::ofItems(array($itemId)));
    }

    /**
     * The photo to store, or null with core's reason when its type or size is refused. A refused photo does not stop the save.
     *
     * @return array{0:?string,1:array<string,string>}
     */
    private static function photo(mixed $path): array
    {
        if (!is_string($path) || $path === '' || !ListingForm::asked('photos')) {
            return array(null, array());
        }
        $files   = array('name' => array(basename($path)), 'type' => array('image/*'), 'tmp_name' => array($path), 'error' => array(UPLOAD_ERR_OK), 'size' => array(is_file($path) ? (int) filesize($path) : 0));
        $notices = array();
        if (!PhotoService::checkTypes($files, $notices) || !PhotoService::checkSizes($files, $notices)) {
            return array(null, array('photo' => (string) ($notices[0] ?? _m('Image with an incorrect extension.'))));
        }

        return array($path, array());
    }

    private static function actor(int $userId): Actor
    {
        return Actor::user($userId, Utils::getClientIp())->postingAs(Role::ID);
    }

    private static function secret(int $itemId): string
    {
        return (string) (ListingStore::find($itemId, array('s_secret'))['s_secret'] ?? '');
    }

    private static function locale(): string
    {
        return (string) osc_current_user_locale();
    }

    private function listings(): ListingService
    {
        return $this->listings ??= new ListingService();
    }

    /** Core's answer as a result: its field errors by form field, or not_found when it refuses the teacher. */
    private static function refusal(\Throwable $e, int $itemId = 0): EditResult
    {
        if ($e instanceof ForbiddenException) {
            return self::notFound();
        }
        if ($e instanceof InvalidException) {
            $errors = array();
            foreach ($e->errors() as $error) {
                $field            = self::field($error['pointer']);
                $errors[$field] ??= $error['message'];
            }

            return self::invalid($errors, $itemId);
        }
        if ($e instanceof RefusedException) {
            return self::invalid(array('' => $e->getMessage()), $itemId);
        }

        throw $e;
    }

    /** The form field a core error points at; '' for the form as a whole. */
    private static function field(string $pointer): string
    {
        return match (true) {
            str_starts_with($pointer, '/title')       => 'title',
            str_starts_with($pointer, '/description') => 'description',
            $pointer === '/category_id'               => 'category',
            $pointer === '/price'                     => 'price',
            $pointer === '/photos'                    => 'photo',
            default                                   => '',
        };
    }

    /** @param array<string,string> $errors */
    private static function invalid(array $errors, int $itemId = 0): EditResult
    {
        return EditResult::fail(EditResult::INVALID, (string) reset($errors), $itemId, 0, $errors);
    }

    private static function notFound(): EditResult
    {
        return EditResult::fail(EditResult::NOT_FOUND, __('That course does not exist.', 'lms'));
    }
}
