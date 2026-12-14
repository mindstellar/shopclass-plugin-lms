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
use mindstellar\exception\ConflictException;
use mindstellar\exception\ForbiddenException;
use mindstellar\exception\InvalidException;
use mindstellar\exception\RefusedException;
use mindstellar\listing\form\ListingForm;
use mindstellar\listing\ListingInput;
use mindstellar\listing\ListingService;
use mindstellar\listing\ListingStore;
use mindstellar\listing\ListingValidator;
use mindstellar\listing\PhotoService;
use mindstellar\listing\PhotoStore;
use mindstellar\lms\Teacher\Role;
use mindstellar\lms\Teacher\TeacherPolicy;
use mindstellar\lms\Teacher\TeacherSettings;
use mindstellar\user\UserStore;
use mindstellar\utility\Utils;

/**
 * A teacher's course details: the product (title, description, category, price, photo) and the course facts.
 * Only a teacher's own draft is reached; anything else answers not_found. The owner always comes from the account.
 */
final class CourseDetails
{
    private ?ListingService $listings;
    private Courses $courses;
    private DraftStore $drafts;
    private CourseReview $review;

    public function __construct(
        Store $store,
        private TeacherPolicy $policy,
        private TeacherSettings $settings,
        ?ListingService $listings = null,
        ?CourseReview $review = null
    ) {
        $this->drafts = new DraftStore($store);
        $this->courses = new Courses($store);
        $this->review = $review ?? new CourseReview($store, $policy, $settings);
        $this->listings = $listings;
    }

    public static function real(): self
    {
        return new self(Plugin::store(), TeacherPolicy::real(), new TeacherSettings());
    }

    /** Save the fields first. An incomplete course or a photo warning leaves the work with the teacher. */
    public function saveForm(Editor $by, int $id, array $fields, string $action, string $photoWarning = ''): EditResult
    {
        if (!in_array($action, ['save', 'send'], true) || $by->isAdmin()) {
            return self::notFound();
        }
        if ($action === 'send') {
            $by = Editor::teacher($by->userId(), true);
        }
        $saved = $id > 0 ? $this->save($by, $id, $fields) : $this->create($by, $fields);
        if ($photoWarning !== '' && !isset($saved->errors['photo'])) {
            return new EditResult($saved->ok, $saved->code, $saved->message, $saved->courseId, 0, $saved->errors + ['photo' => $photoWarning]);
        }
        if (!$saved->ok || $action !== 'send' || $saved->errors) {
            return $saved;
        }

        return $this->review->submit($by, $saved->courseId);
    }

    /**
     * Make a draft course: the product posted as the teacher role, then its course row.
     *
     * @param array{title:string,description:string,category:int,price:string,learn:string,certificate:bool,photo:?string} $in
     */
    public function create(Editor $by, array $in): EditResult
    {
        unset($in['locale']);
        $userId = $by->userId();
        if ($by->isAdmin() || !$this->policy->isTeacher($userId)) {
            return self::notFound();
        }
        $errors = $this->errors($in);
        if ($errors !== array()) {
            return self::invalid($errors);
        }
        [$photo, $photoError] = self::photo($in['photo'] ?? null);
        $actor = self::actor($userId);
        try {
            $data = ListingInput::fromArray($this->form($in, null), $actor, true);
            $id = $this->listings()->create($this->countCover($data, 0, $photo !== null), $actor)->id();
        } catch (\Throwable $e) {
            return self::refusal($e);
        }

        try {
            $this->courses->save(new Course($id, !empty($in['certificate']), array(), self::teacherName($userId), Course::learnFromText((string) ($in['learn'] ?? '')), Course::DRAFT));
            if ($photo !== null) {
                $photoError = $this->saveCover($id, $photo);
            }
        } catch (\Throwable $e) {
            $this->listings()->delete($id, self::secret($id), $actor);

            return EditResult::fail(EditResult::REFUSED, __('The course could not be saved. Try again.', 'lms'));
        }

        return new EditResult(true, EditResult::ADDED, __('The draft is saved.', 'lms'), $id, 0, $photoError);
    }

    /**
     * Save the details of an own draft. The draft check, the product and the course facts all run under the course lock,
     * so a course put live meanwhile is left alone.
     *
     * @param array{title:string,description:string,category:int,price:string,learn:string,certificate:bool,photo:?string} $in
     */
    public function save(Editor $by, int $itemId, array $in): EditResult
    {
        unset($in['locale']);
        $userId = $by->userId();
        if (!$this->mayEdit($by, $itemId)) {
            return self::notFound();
        }
        $errors = $this->errors($in, static fn (): int => self::category($itemId));
        if ($errors !== array()) {
            return self::invalid($errors, $itemId);
        }
        [$photo, $photoError] = self::photo($in['photo'] ?? null);

        return $this->review->edit($by, $itemId, function (Course $course, EditTarget $target) use ($userId, $itemId, $in, $photo, $photoError): EditResult {
            $course->certificate = !empty($in['certificate']);
            $course->learn = Course::learnFromText((string) ($in['learn'] ?? ''));
            if ($target->isDraft()) {
                $product = self::draftProduct($itemId, $in, $photo);
                if ($product instanceof EditResult) {
                    return $product;
                }
                $target->setProduct($product);
            } else {
                $result = $this->writeProduct($itemId, $in, $photo, self::actor($userId), privateCover: !$course->published());
                if (!$result->ok) {
                    return $result;
                }
                if (!$course->published() && $photo !== null) {
                    $photoError = $this->saveCover($itemId, $photo);
                }
            }
            $message = $target->immediate($course) ? __('The course is updated.', 'lms') : __('The draft is saved.', 'lms');

            return new EditResult(true, EditResult::SAVED, $message, $itemId, 0, $photoError);
        });
    }

    private function saveCover(int $itemId, string $photo): array
    {
        return $this->drafts->saveCover($itemId, $photo) ? [] : ['photo' => __('The photo could not be saved.', 'lms')];
    }

    /** Called after every plugin has allowed first publication, inside the approval transaction. */
    public function publishCover(int $id, int $adminId): void
    {
        $key = $this->drafts->cover($id);
        if ($key === '') {
            return;
        }
        [$path, $errors] = self::reviewPhoto($id, $key);
        if ($errors) {
            throw new ConflictException($errors['photo']);
        }
        try {
            if ($path !== null) {
                $actor = Actor::admin($adminId, Utils::getClientIp());
                if (!(new PhotoService())->add($id, self::photoFiles($path), $actor)) {
                    throw new ConflictException(__('The photo could not be saved.', 'lms'));
                }
            }
            $this->drafts->clearProduct($id);
        } finally {
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
        }
    }

    /** @return array{0:?string,1:array<string,string>} */
    private static function reviewPhoto(int $id, string $key): array
    {
        if ($key === '' || !ListingForm::asked('photos')) {
            return [null, []];
        }
        $source = DraftCover::path($id, $key);
        [$valid, $errors] = self::photo($source);
        $copy = $valid === null ? null : DraftCover::workingCopy($valid);
        if ($copy === null) {
            $errors['photo'] ??= __('The photo could not be saved.', 'lms');
        }

        return [$copy, $errors];
    }

    private static function draftProduct(int $itemId, array $in, ?string $photo): array|EditResult
    {
        $product = [
            'title' => trim(strip_tags((string) $in['title'])),
            'description' => osc_sanitize_html((string) ($in['description'] ?? '')),
            'category' => (int) $in['category'],
            'price' => trim((string) $in['price']),
            'locale' => osc_current_user_locale(),
        ];
        if (mb_strlen(trim(strip_tags($product['description']))) < 3) {
            return self::invalid(['description' => __('Add a course description.', 'lms')], $itemId);
        }
        if ($photo !== null) {
            $product['cover'] = DraftCover::store($itemId, $photo);
            if ($product['cover'] === null) {
                return self::invalid(['photo' => __('The photo could not be saved.', 'lms')], $itemId);
            }
        }

        return $product;
    }

    /** Used only by CourseReview inside the course lock, with fields from the private copy. */
    public function applyProduct(int $id, array $product, int $adminId): EditResult
    {
        $errors = $this->errors($product, static fn (): int => self::category($id));
        if ($errors !== []) {
            return self::invalid($errors, $id);
        }
        $actor = Actor::admin($adminId, Utils::getClientIp());
        [$path, $errors] = self::reviewPhoto($id, $product['cover'] ?? '');
        if ($errors) {
            return self::invalid($errors, $id);
        }
        try {
            return $this->writeProduct($id, $product, $path, $actor);
        } finally {
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
        }
    }

    private function writeProduct(int $itemId, array $in, ?string $photo, Actor $actor, bool $privateCover = false): EditResult
    {
        try {
            $public = $privateCover ? null : $photo;
            $before = $public === null ? [] : self::photoIds($itemId);
            $this->update($itemId, $in, $public, $actor, $privateCover && $photo !== null);
            if ($public !== null) {
                $this->replacePhoto($itemId, $in, $public, $before, $actor);
            }
        } catch (\Throwable $e) {
            return self::refusal($e, $itemId);
        }

        return EditResult::ok(EditResult::SAVED, '', $itemId);
    }

    /**
     * What the details form shows for an own draft, or null for any other course. The price is as typed: "35.00" reads 35.
     *
     * @return array{title:string,description:string,category:int,price:string,currency:string,decimals:int,learn:string,certificate:bool,state:string,photo:string,share:int}|null
     */
    public function read(Editor $by, int $itemId): ?array
    {
        if ($by->isAdmin() || !in_array($this->policy->verdict($by->userId(), $itemId), [TeacherPolicy::EDIT, TeacherPolicy::WAITING], true)) {
            return null;
        }

        return $this->review->details($itemId);
    }

    /** ListingInput parses the separators of the person sending the form. */
    public static function priceInput(?int $micros, int $decimals): string
    {
        if ($micros === null) {
            return '';
        }
        $value = Money::fromMicros($micros, $decimals);
        if ($decimals > 0) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return str_replace('.', (string) osc_locale_dec_point(), $value);
    }

    /** Current product values for a review comparison. */
    public function live(int $itemId): ?array
    {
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
        $text     = $texts[self::locale()] ?? (reset($texts) ?: array());
        $photo    = PhotoStore::firstImage($itemId);
        $currency = (string) ($row['fk_c_currency_code'] ?: osc_currency());
        $decimals = Money::decimals($currency === '' ? null : $currency);
        $price    = is_numeric($row['i_price']) ? (int) $row['i_price'] : null;

        return array(
            'locale'      => (string) ($text['fk_c_locale_code'] ?? self::locale()),
            'title'       => (string) ($text['s_title'] ?? ''),
            'description' => (string) ($text['s_description'] ?? ''),
            'category'    => (int) $row['fk_i_category_id'],
            'price'       => self::priceInput($price, $decimals),
            'currency'    => $currency,
            'decimals'    => $decimals,
            'learn'       => implode("\n", $course->learn),
            'certificate' => $course->certificate,
            'state'       => $course->state,
            'photo'       => $photo === null ? '' : (string) osc_get_resource_url($photo, 'preview'),
            'share'       => $this->settings->share(),
        );
    }

    /**
     * What the details form of a new course starts with.
     *
     * @return array{title:string,description:string,category:int,price:string,currency:string,decimals:int,learn:string,certificate:bool,state:string,photo:string,share:int}
     */
    public function blank(): array
    {
        $currency = (string) osc_currency();

        return array(
            'title' => '', 'description' => '', 'category' => 0, 'price' => '', 'currency' => $currency, 'decimals' => Money::decimals($currency === '' ? null : $currency),
            'learn' => '', 'certificate' => true, 'state' => '', 'photo' => '', 'share' => $this->settings->share(),
        );
    }

    /** The teacher's share of a typed price, ready to print, or '' with no usable price. */
    public function earning(string $price, string $currency): string
    {
        $micros = trim($price) === '' ? null : Money::parse($price);
        if ($micros === null || $micros <= 0) {
            return '';
        }

        return Money::format((int) round($micros * $this->settings->share() / 100), $currency, Money::decimals($currency === '' ? null : $currency));
    }

    private function mayEdit(Editor $by, int $itemId): bool
    {
        $course = $by->isAdmin() ? null : $this->courses->find($itemId);

        return $course !== null && $this->policy->mayEdit($by->userId(), $course);
    }

    /**
     * The plugin's own checks, before core sees the form: a title, an allowed category and a price core can read.
     * A draft keeps the category it has ($stored reads it) even when teachers may no longer pick it.
     *
     * @return array<string,string> field => message
     */
    private function errors(array $in, ?\Closure $stored = null): array
    {
        $errors = array();
        if (trim((string) ($in['title'] ?? '')) === '') {
            $errors['title'] = __('Add a title.', 'lms');
        }
        $price = trim((string) ($in['price'] ?? ''));
        if ($price !== '' && Money::parse($price) === null) {
            $errors['price'] = _m('Price must be a number.');
        }
        $category = (int) ($in['category'] ?? 0);
        if (!$this->settings->allows($category) && ($stored === null || !$this->settings->allows($category, $stored()))) {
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
        $locale = (string) ($in['locale'] ?? self::locale());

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
    private function update(int $itemId, array $in, ?string $photo, Actor $actor, bool $newCover = false): void
    {
        $place = ListingStore::location($itemId) ?? array();
        $form  = array(
            'id'        => $itemId,
            'secret'    => self::secret($itemId),
            'ownerId'   => $actor->isAdmin() ? (int) (ListingStore::find($itemId, ['fk_i_user_id'])['fk_i_user_id'] ?? 0) : null,
            'countryId' => (string) ($place['fk_c_country_code'] ?? ''),
            'country'   => (string) ($place['s_country'] ?? ''),
            'regionId'  => (string) ($place['fk_i_region_id'] ?? ''),
            'region'    => (string) ($place['s_region'] ?? ''),
            'cityId'    => (string) ($place['fk_i_city_id'] ?? ''),
            'city'      => (string) ($place['s_city'] ?? ''),
            'cityArea'  => (string) ($place['s_city_area'] ?? ''),
            'address'   => (string) ($place['s_address'] ?? ''),
        ) + $this->form($in, $photo);
        $data = ListingInput::fromArray($form, $actor, false);
        if ($photo === null && osc_item_photos_min() > 0) {
            $data = $this->countCover($data, $itemId, $newCover);
        }
        $this->listings()->update($data, $actor);
    }

    private function countCover(array $data, int $id, bool $newCover = false): array
    {
        $hasCover = $newCover || ($id > 0 && DraftCover::path($id, $this->drafts->cover($id)) !== null);

        return $hasCover ? ListingInput::withPrivatePhotos($data, 1) : $data;
    }

    /** The shop can change the minimum between submission and approval. */
    public function photoError(int $id): string
    {
        $min = osc_item_photos_min();
        if (!$min) {
            return '';
        }
        $data = $this->countCover(['idItem' => $id], $id);

        return ListingValidator::tooFewPhotos($data, $min)[0]['message'] ?? '';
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
        $files = self::photoFiles($path);
        $notices = array();
        if (!PhotoService::checkTypes($files, $notices) || !PhotoService::checkSizes($files, $notices)) {
            return array(null, array('photo' => (string) ($notices[0] ?? _m('Image with an incorrect extension.'))));
        }

        if ($files['size'][0] > 10 * 1024 * 1024) {
            return [null, ['photo' => __('Choose a photo under 10 MB.', 'lms')]];
        }

        return array($path, array());
    }

    private static function photoFiles(string $path): array
    {
        return array('name' => array(basename($path)), 'type' => array('image/*'), 'tmp_name' => array($path), 'error' => array(UPLOAD_ERR_OK), 'size' => array(is_file($path) ? (int) filesize($path) : 0));
    }

    private static function actor(int $userId): Actor
    {
        return Actor::user($userId, Utils::getClientIp())->postingAs(Role::ID);
    }

    /** The name the course page shows as its teacher: the account's name. The admin can change it in the builder. */
    private static function teacherName(int $userId): string
    {
        return Text::line((string) (UserStore::find($userId)['s_name'] ?? ''), Course::MAX_TEACHER);
    }

    private static function category(int $itemId): int
    {
        return (int) (ListingStore::find($itemId, array('fk_i_category_id'))['fk_i_category_id'] ?? 0);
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
