<?php
/*
 * This file is part of the LMS plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\lms\demo;

use mindstellar\auth\Actor;
use mindstellar\billing\Billing;
use mindstellar\billing\gateway\OfflineGateway;
use mindstellar\billing\Invoices;
use mindstellar\billing\Order;
use mindstellar\billing\OrderLineStore;
use mindstellar\billing\OrderStore;
use mindstellar\billing\Receipts;
use mindstellar\category\CategoryService;
use mindstellar\comment\CommentService;
use mindstellar\database\Db;
use mindstellar\listing\ListingInput;
use mindstellar\listing\ListingService;
use mindstellar\listing\VariantStore;
use mindstellar\lms\Access;
use mindstellar\lms\Admin\LessonForm;
use mindstellar\lms\Course;
use mindstellar\lms\DbEnrolmentStore;
use mindstellar\lms\Decision;
use mindstellar\lms\Enrolment;
use mindstellar\lms\Files;
use mindstellar\lms\Lesson;
use mindstellar\lms\Plugin;
use mindstellar\lms\Products;
use mindstellar\lms\Quiz;
use mindstellar\lms\Text;
use mindstellar\moderation\CommentModeration;
use mindstellar\user\AccountService;
use mindstellar\user\UserStore;
use mindstellar\widgets\WidgetConfig;
use mindstellar\widgets\WidgetStore;

/**
 * Builds and removes the Fernhill Academy demo. Every row it makes and every setting it changes
 * is written to the key-value group "lms_demo" first, and only what is listed there is removed.
 */
final class Seed
{
    /** The contact e-mail of every demo course; a product without it is never deleted. */
    public const SCHOOL_EMAIL = 'demo-school@example.com';

    /** The folder under uploads that holds the teacher and hero photos. */
    public const UPLOADS = 'lms-demo';

    /** Switched off while the seed runs, so demo orders and reviews send no mail and take no invoice number. */
    private const QUIET = array('billing_invoice_on' => Invoices::PREF_ON, 'billing_receipt_email' => Receipts::PREF_EMAIL, 'notify_new_comment' => 'notify_new_comment', 'notify_new_comment_user' => 'notify_new_comment_user');

    /** @var array<string,array<int|string,mixed>> what the ledger holds, by kind */
    private array $ledger = array();

    /** @var string[] things the run skipped, for the person reading the output */
    private array $notes = array();

    private Actor $admin;

    /** @var (\Closure(string):void)|null */
    private ?\Closure $log = null;

    /** Replaces the Digital Goods check in tests. */
    public static ?bool $digitalGoods = null;

    public function __construct(private string $dataDir)
    {
    }

    /**
     * Why the seed will not run here, or null when it may.
     *
     * @param array<string,mixed> $opts
     */
    public static function refusal(array $opts, string $sapi): ?string
    {
        if ($sapi !== 'cli') {
            return 'The demo seed runs from the command line only.';
        }
        if (empty($opts['yes'])) {
            return 'Nothing was changed. Add --yes to build the demo, or --clear --yes to remove it.';
        }
        if (!function_exists('osc_is_shop_mode') || !osc_is_shop_mode()) {
            return 'This site is not in shop mode. The demo needs a shop site.';
        }
        if (!class_exists(Plugin::class) || !function_exists('osc_kv_get')) {
            return 'The LMS plugin is not switched on.';
        }
        $password = $opts['password'] ?? null;
        if (is_string($password) && mb_strlen($password) < AccountService::MIN_PASSWORD_LENGTH) {
            return sprintf('The password needs at least %d characters.', AccountService::MIN_PASSWORD_LENGTH);
        }

        return null;
    }

    /**
     * Remove what an earlier run made, then build the demo.
     *
     * @param array{yes?:bool,password?:?string,photos?:?string,home?:bool,log?:?\Closure} $opts
     *
     * @return array{ok:bool,error:string,counts:array<string,int>,logins:list<array{email:string,name:string,courses:int}>,password:string,notes:string[]}
     */
    public function run(array $opts, string $sapi = PHP_SAPI): array
    {
        $out     = array('ok' => false, 'error' => '', 'counts' => array(), 'logins' => array(), 'password' => '', 'notes' => array());
        $refusal = self::refusal($opts, $sapi);
        if ($refusal !== null) {
            return array('error' => $refusal) + $out;
        }
        $this->start($opts);
        $stuck = $this->filesStuck();
        if ($stuck !== null) {
            return array('error' => $stuck) + $out;
        }
        $school   = require $this->dataDir . '/school.php';
        $people   = require $this->dataDir . '/students.php';
        $password = is_string($opts['password'] ?? null) ? $opts['password'] : bin2hex(random_bytes(6));
        $photos   = rtrim((string) ($opts['photos'] ?? $this->dataDir . '/photos'), '/') . '/';
        $campus   = !empty($opts['home']) || (function_exists('osc_current_web_theme') && osc_current_web_theme() === 'campus');

        try {
            $this->wipe();
            $this->quiet();
            $this->refuseTakenEmails(array_keys($people['students']));
            $categories = $this->categories($school['categories']);
            $courses    = array();
            foreach (glob($this->dataDir . '/courses/*.php') ?: array() as $file) {
                $data                  = require $file;
                $courses[$data['key']] = $this->course($data, $categories[$data['category']], $photos);
                $this->say('Course: ' . $data['title']);
            }
            $users = $this->students($people['students'], $password);
            foreach ($people['students'] as $key => [, $seats]) {
                foreach ($seats as $seat) {
                    $this->seat($users[$key], $courses[$seat[0]], (int) $seat[1], $seat[2], array_slice($seat, 3));
                }
                $this->say('Student: ' . $key);
            }
            $this->reviews($people['reviews'], $users, $courses);
            if ($campus) {
                $this->home($school, $courses, $photos);
            } else {
                $this->notes[] = 'Campus is not the active theme, so the home page sections and the Campus settings were left alone. Pass --home to write them anyway.';
            }
            $this->settings($school, $campus);
            if (!osc_billing_enabled()) {
                $this->notes[] = 'Billing is off on this site, so nobody can buy a course or open the orders page. Switch it on under Settings > Billing.';
            }
        } catch (\Throwable $e) {
            $this->restore('quiet');

            return array('error' => get_class($e) . ': ' . $e->getMessage() . ' Run the seed again, or with --clear, to remove what was made.', 'notes' => $this->notes) + $out;
        }
        $this->restore('quiet');

        foreach ($people['students'] as $key => [$name, $seats]) {
            $out['logins'][] = array('email' => self::email($key), 'name' => $name . ' (demo)', 'courses' => count($seats));
        }

        return array('ok' => true, 'counts' => $this->counts(), 'password' => $password, 'notes' => $this->notes) + $out;
    }

    /**
     * Remove the demo and put back the settings and home sections it changed.
     *
     * @param array{yes?:bool,log?:?\Closure} $opts
     *
     * @return array{ok:bool,error:string,removed:array<string,int>,notes:string[]}
     */
    public function clear(array $opts, string $sapi = PHP_SAPI): array
    {
        $refusal = self::refusal(array('password' => null) + $opts, $sapi);
        if ($refusal !== null) {
            return array('ok' => false, 'error' => $refusal, 'removed' => array(), 'notes' => array());
        }
        $this->start($opts);
        $stuck = $this->filesStuck();
        if ($stuck !== null) {
            return array('ok' => false, 'error' => $stuck, 'removed' => array(), 'notes' => array());
        }
        try {
            $removed = $this->wipe();
        } catch (\Throwable $e) {
            return array('ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage(), 'removed' => array(), 'notes' => $this->notes);
        }

        return array('ok' => true, 'error' => '', 'removed' => $removed, 'notes' => $this->notes);
    }

    /** Why the demo cannot be removed now: its practice files need Digital Goods to go. Null when it can. */
    private function filesStuck(): ?string
    {
        $on = self::$digitalGoods ?? (class_exists('mindstellar\\digitalgoods\\Files') && class_exists('mindstellar\\digitalgoods\\Storage'));
        if ($on || $this->listed('dgfiles') === array()) {
            return null;
        }

        return 'Digital Goods is off, so the demo\'s practice files cannot be removed. Nothing was changed. Switch Digital Goods on and run the seed again.';
    }

    /** @param array<string,mixed> $opts */
    private function start(array $opts): void
    {
        $this->notes  = array();
        $this->ledger = array();
        $this->log    = ($opts['log'] ?? null) instanceof \Closure ? $opts['log'] : null;
        foreach (osc_kv_list(Plugin::DEMO_GROUP, 100) as $row) {
            if (is_array($row['value'] ?? null)) {
                $this->ledger[(string) $row['key']] = $row['value'];
            }
        }
        $first       = (int) Db::scalar('SELECT MIN(pk_i_id) FROM ' . DB_TABLE_PREFIX . 't_admin');
        $this->admin = Actor::admin(max(1, $first), '127.0.0.1');
    }

    private function say(string $line): void
    {
        if ($this->log !== null) {
            ($this->log)($line);
        }
    }

    /** Write one made row to the ledger before anything else happens to it. */
    private function record(string $kind, int|string $id, mixed $mark = true): void
    {
        $this->ledger[$kind][$id] = $mark;
        osc_kv_set(Plugin::DEMO_GROUP, $kind, $this->ledger[$kind]);
    }

    /** @return array<int|string,mixed> */
    private function listed(string $kind): array
    {
        return $this->ledger[$kind] ?? array();
    }

    private static function email(string $key): string
    {
        return 'demo-' . $key . '@example.com';
    }

    private static function locale(): string
    {
        return (string) osc_language();
    }

    // ── settings ────────────────────────────────────────────────────────────────────────────

    /** Change one preference, keeping what it was (or that it was absent) in the ledger under $kind. */
    private function prefer(string $kind, string $section, string $name, string $value, string $type = 'STRING'): void
    {
        $id = $section . ' ' . $name;
        if (!isset($this->ledger[$kind][$id])) {
            $old = Db::selectOne('SELECT s_value, e_type FROM ' . DB_TABLE_PREFIX . 't_preference WHERE s_section = ? AND s_name = ?', array($section, $name));
            $this->record($kind, $id, $old === null ? array('had' => false) : array('had' => true, 'value' => (string) $old['s_value'], 'type' => (string) $old['e_type']));
        }
        osc_set_preference($name, $value, $section, $type);
    }

    /** Put back every preference listed under $kind and forget the list. */
    private function restore(string $kind): int
    {
        $count = 0;
        foreach ($this->listed($kind) as $id => $old) {
            [$section, $name] = explode(' ', (string) $id, 2);
            if (!empty($old['had'])) {
                osc_set_preference($name, (string) $old['value'], $section, (string) $old['type']);
            } else {
                osc_delete_preference($name, $section);
            }
            $count++;
        }
        unset($this->ledger[$kind]);
        osc_kv_delete(Plugin::DEMO_GROUP, $kind);
        osc_reset_preferences();

        return $count;
    }

    private function quiet(): void
    {
        foreach (self::QUIET as $name) {
            $this->prefer('quiet', 'osclass', $name, '0', 'BOOLEAN');
        }
        osc_reset_preferences();
    }

    /**
     * @param array<string,mixed> $school
     */
    private function settings(array $school, bool $campus): void
    {
        $this->prefer('prefs', Plugin::PAGE, 'school_name', $school['school']);
        $this->prefer('prefs', Plugin::PAGE, 'signed_by', $school['signed_by']);
        $this->prefer('prefs', Plugin::PAGE, 'signer_role', $school['signer']);
        $this->prefer('prefs', Plugin::PAGE, 'show_counts', '1', 'BOOLEAN');
        $this->prefer('prefs', Plugin::PAGE, 'show_students', '1', 'BOOLEAN');
        // The text of the site language is read first, then the plain name.
        $texts = array(array('osclass', 'pageTitle', $school['school']));
        if ($campus) {
            $texts[] = array('campus', 'announcement', $school['notice']);
            $texts[] = array('campus', 'footer_note', $school['footer']);
        }
        foreach ($texts as [$section, $name, $text]) {
            $this->prefer('prefs', $section, $name, $text);
            $this->prefer('prefs', $section, $name . self::locale(), $text);
        }
        osc_reset_preferences();
    }

    // ── categories and courses ──────────────────────────────────────────────────────────────

    /**
     * The id of each topic: a top-level category of that name when the site has one, else a new one.
     *
     * @param string[] $names
     *
     * @return array<string,int>
     */
    private function categories(array $names): array
    {
        $p   = DB_TABLE_PREFIX;
        $out = array();
        foreach ($names as $name) {
            $found = Db::scalar("SELECT c.pk_i_id FROM {$p}t_category c JOIN {$p}t_category_description d ON d.fk_i_category_id = c.pk_i_id WHERE c.fk_i_parent_id IS NULL AND d.s_name = ? ORDER BY c.pk_i_id LIMIT 1", array($name));
            if ($found !== null && $found !== false) {
                $out[$name] = (int) $found;
                continue;
            }
            $id = CategoryService::make()->create(null, array('i_expiration_days' => 0, 'b_price_enabled' => 1), array(self::locale() => array('s_name' => $name, 's_description' => '')), true);
            $this->record('categories', $id, $name);
            $out[$name] = $id;
        }

        return $out;
    }

    /**
     * One course: the product, its practice files, lessons, quizzes and outline.
     *
     * @param array<string,mixed> $data one file of courses/
     *
     * @return array{id:int,key:string,title:string,free:bool}
     */
    private function course(array $data, int $categoryId, string $photos): array
    {
        $locale = self::locale();
        $form   = array(
            'catId'        => $categoryId,
            'title'        => array($locale => $data['title']),
            'description'  => array($locale => $data['summary'] . "\n\n" . implode("\n\n", $data['about'])),
            'price'        => $data['price'],
            'currency'     => osc_currency(),
            'contactName'  => 'Fernhill Academy (demo)',
            'contactEmail' => self::SCHOOL_EMAIL,
            'product'      => array('sell' => 1),
        );
        $service = new ListingService();
        $save    = fn (array $form) => $service->create(ListingInput::fromArray($form, $this->admin, true), $this->admin, true);
        $photo   = $photos . 'c-' . $data['key'] . '.jpg';
        $copy    = null;
        if (is_file($photo)) {
            // A photo is moved into the product, so it gets a copy.
            $copy = (string) tempnam(sys_get_temp_dir(), 'lmsdemo');
            copy($photo, $copy);
        }
        try {
            $saved = $save($form + ($copy === null ? array() : array('photos' => array($copy))));
        } catch (\Throwable $e) {
            if ($copy === null) {
                throw $e;
            }
            $this->notes[] = 'Photo of "' . $data['title'] . '" was refused: ' . $e->getMessage();
            $saved         = $save($form);
        } finally {
            if ($copy !== null && is_file($copy)) {
                unlink($copy);
            }
        }
        $itemId = (int) $saved->id();
        $this->record('items', $itemId);

        $fileIds = $this->files($itemId, $data['files'] ?? array());
        $videos  = require $this->dataDir . '/videos.php';
        $lessons = Plugin::lessons();
        $nextId  = static fn (): int => Plugin::store()->nextId();
        $course  = Plugin::courses()->create($itemId);
        $n       = 0;
        foreach ($data['sections'] as [$title, $drip, $entries]) {
            $ids = array();
            foreach ($entries as $entry) {
                if ($entry[0] === 'quiz') {
                    $lesson = $lessons->create($itemId, Lesson::QUIZ, $entry[1]);
                    $post   = array('title' => $entry[1], 'intro' => '', 'pass' => '70', 'attempts' => (string) ($data['attempts'] ?? 0), 'shuffle' => '', 'reveal' => '1', 'questions' => (string) json_encode(self::questions($entry[2])));
                } else {
                    $extra  = $entry[4] ?? array();
                    $video  = isset($extra['video']) ? $videos[$extra['video']] : null;
                    $lesson = $lessons->create($itemId, Lesson::LESSON, $entry[0]);
                    $post   = array(
                        'title'   => $entry[0],
                        'body'    => self::body($entry, $data['closing'][$n % count($data['closing'])], $video),
                        'video'   => $video['url'] ?? '',
                        'length'  => $video['length'] ?? (string) $entry[1],
                        'drip'    => (string) $drip,
                        'preview' => empty($extra['preview']) ? '' : '1',
                        'files'   => array_values(array_intersect_key($fileIds, array_flip($extra['files'] ?? array()))),
                    );
                    $n++;
                }
                $read = LessonForm::read($post, $lesson, $nextId, null, array_values($fileIds));
                if ($read['lesson'] === null) {
                    throw new \RuntimeException('"' . $post['title'] . '" was refused: ' . implode(' ', $read['errors']));
                }
                $lessons->save($read['lesson']);
                $ids[] = $lesson->id;
            }
            $course->sections[] = array('id' => $nextId(), 'title' => Text::line($title, Course::MAX_TITLE), 'items' => $ids);
        }
        $course->certificate = !empty($data['certificate']);
        $course->teacher     = $data['teacher'];
        $course->learn       = $data['learn'];
        Plugin::courses()->save($course);

        return array('id' => $itemId, 'key' => $data['key'], 'title' => $data['title'], 'free' => (int) $data['price'] === 0);
    }

    /**
     * A lesson's text: what it is about, something to try, and a closing line.
     *
     * @param array<int,mixed>          $entry
     * @param array<string,string>|null $video
     */
    private static function body(array $entry, string $closing, ?array $video): string
    {
        $html = isset($entry[4]['body'])
            ? $entry[4]['body']
            : '<p>' . htmlspecialchars((string) $entry[2]) . '</p><h3>Try it</h3><p>' . htmlspecialchars((string) $entry[3]) . '</p><p>' . htmlspecialchars($closing) . '</p>';
        if ($video !== null) {
            $html .= '<p><em>' . htmlspecialchars('Demo note: the video on this page is the open film "' . $video['title'] . '" (' . $video['credit'] . ', ' . $video['licence'] . '). It stands in for the recording of this lesson.') . '</em></p>';
        }

        return $html;
    }

    /**
     * The quiz editor's questions from the short form: a right answer starts with a star.
     *
     * @param array<int,array{0:string,1:string[]}> $short
     *
     * @return list<array{type:string,text:string,options:list<array{text:string,right:bool}>}>
     */
    private static function questions(array $short): array
    {
        $out = array();
        foreach ($short as [$text, $answers]) {
            $options = array();
            foreach ($answers as $answer) {
                $options[] = array('text' => ltrim($answer, '*'), 'right' => $answer[0] === '*');
            }
            $right = count(array_filter($options, static fn (array $o): bool => $o['right']));
            $texts = array_column($options, 'text');
            $out[] = array('type' => $texts === array('True', 'False') ? Quiz::BOOL : ($right > 1 ? Quiz::MULTI : Quiz::SINGLE), 'text' => $text, 'options' => $options);
        }

        return $out;
    }

    /**
     * Store a course's practice files with Digital Goods. Without it there are none.
     *
     * @param array<string,string[]> $files name => lines
     *
     * @return array<string,int> name => file id
     */
    private function files(int $itemId, array $files): array
    {
        $dg = 'mindstellar\\digitalgoods\\';
        if ($files === array()) {
            return array();
        }
        if (!Files::available() || !class_exists($dg . 'Storage') || !class_exists($dg . 'Uploads')) {
            if (!in_array($skip = 'Digital Goods is off, so the lessons have no practice files.', $this->notes, true)) {
                $this->notes[] = $skip;
            }

            return array();
        }
        // The site's own list of extensions and its files-per-product limit are for sellers' uploads; the type check is kept.
        $types = ($dg . 'Uploads')::typeMap();
        $out   = array();
        foreach ($files as $name => $lines) {
            $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            $tmp  = (string) tempnam(sys_get_temp_dir(), 'lmsdemo');
            file_put_contents($tmp, $ext === 'pdf' ? self::pdf($lines) : implode("\n", $lines) . "\n");
            $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $key  = ($dg . 'Storage')::newKey($itemId, $ext);
            if (!in_array($type, $types[$ext] ?? array(), true) || !($dg . 'Storage')::put($tmp, $key, $type)) {
                $this->notes[] = 'Practice file ' . $name . ' was not stored: Digital Goods could not take it.';
            } else {
                $out[$name] = $this->file($itemId, $name, $key, $type, (int) filesize($tmp));
            }
            unlink($tmp);
        }

        return $out;
    }

    /** Add one stored file to its product and list it, so --clear removes it when Digital Goods no longer does. */
    private function file(int $itemId, string $name, string $key, string $type, int $size): int
    {
        $id = (int) ('mindstellar\\digitalgoods\\Files')::add(array(
            'fk_i_item_id'   => $itemId,
            's_name'         => $name,
            's_token'        => bin2hex(random_bytes(16)),
            's_key'          => $key,
            's_content_type' => $type,
            'i_size'         => $size,
            'dt_date'        => date('Y-m-d H:i:s'),
        ));
        $this->record('dgfiles', $id, $key);

        return $id;
    }

    /**
     * A one-page PDF of plain lines; the first is the heading.
     *
     * @param string[] $lines
     */
    private static function pdf(array $lines): string
    {
        $text = "BT /F1 15 Tf 17 TL 56 780 Td\n";
        foreach (array_values($lines) as $i => $line) {
            $text .= '(' . str_replace(array('\\', '(', ')'), array('\\\\', '\\(', '\\)'), $line) . ") Tj T*\n" . ($i === 0 ? "/F1 10 Tf 15 TL\n" : '');
        }
        $objects = array(
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($text . 'ET') . " >>\nstream\n" . $text . "ET\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',
        );
        $pdf     = "%PDF-1.4\n";
        $offsets = array();
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf      .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }

    // ── students ────────────────────────────────────────────────────────────────────────────

    /** @param string[] $keys */
    private function refuseTakenEmails(array $keys): void
    {
        foreach ($keys as $key) {
            if (Db::scalar('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_user WHERE s_email = ?', array(self::email($key)))) {
                throw new \RuntimeException('An account ' . self::email($key) . ' is on this site and the seed did not make it.');
            }
        }
    }

    /**
     * @param array<string,array{0:string,1:array}> $students
     *
     * @return array<string,int> key => user id
     */
    private function students(array $students, string $password): array
    {
        $accounts = new AccountService();
        $out      = array();
        foreach ($students as $key => [$name]) {
            $made = $accounts->register(array('s_name' => $name . ' (demo)', 's_email' => self::email($key), 's_password' => $password, 's_password2' => $password), $this->admin);
            $this->record('users', (int) $made['id'], self::email($key));
            $out[$key] = (int) $made['id'];
        }

        return $out;
    }

    /**
     * Enrol one student in one course the way the site would, then study it.
     *
     * @param array{id:int,key:string,title:string,free:bool} $course
     * @param int|string                                      $done  entries to finish, or 'all'
     * @param string[]                                        $flags admin, fail, refund
     */
    private function seat(int $userId, array $course, int $days, int|string $done, array $flags): void
    {
        $orderId = null;
        if (in_array('admin', $flags, true)) {
            $seat = Plugin::enrolments()->enrolByAdmin($userId, $course['id']);
        } elseif ($course['free']) {
            $seat = Plugin::enrolments()->enrolFree($userId, $course['id']);
        } else {
            $orderId = $this->order($userId, $course);
            $seat    = Plugin::enrolments()->seatOf($userId, $course['id']);
            if ($seat === null || !$seat->isActive()) {
                throw new \RuntimeException('The paid order for "' . $course['title'] . '" did not enrol its buyer.');
            }
        }
        // The one direct write: only this seat's own enrol date moves back.
        Db::execute(
            'UPDATE ' . DbEnrolmentStore::table() . ' SET dt_enrolled = ? WHERE pk_i_id = ? AND fk_i_user_id = ?',
            array(gmdate('Y-m-d H:i:s', time() - $days * 86400 - ($userId % 9) * 1800), $seat->id, $userId)
        );
        $this->study($userId, $course['id'], $done, in_array('fail', $flags, true));
        if ($orderId !== null && in_array('refund', $flags, true)) {
            $order = OrderStore::find($orderId);
            if ($order === null || !Billing::refund($order)) {
                throw new \RuntimeException('The order for "' . $course['title'] . '" could not be refunded.');
            }
        }
    }

    /**
     * A paid order for one course, placed and paid through core, so the plugin's own hook enrols.
     *
     * @param array{id:int,key:string,title:string,free:bool} $course
     */
    private function order(int $userId, array $course): int
    {
        $product = Products::find($course['id']);
        $user    = UserStore::find($userId);
        $price   = (int) ($product['price'] ?? 0);
        $variant = VariantStore::ofItems(array($course['id']))[$course['id']][0]['pk_i_id'] ?? null;
        $order   = OrderStore::create($userId, OfflineGateway::ID, $price, (string) $product['currency'], 0, array(
            '_kind'     => Order::KIND_GOODS,
            '_label'    => $course['title'],
            '_shipping' => array('method' => null, 'label' => null),
            '_buyer'    => array('email' => (string) ($user['s_email'] ?? ''), 'name' => (string) ($user['s_name'] ?? ''), 'phone' => ''),
            'lms_demo'  => true,
        ));
        $id = $order->getId();
        $this->record('orders', $id, $userId);
        OrderLineStore::add($id, array(array('kind' => OrderLineStore::KIND_ITEM, 'item_id' => $course['id'], 'variant_id' => $variant === null ? null : (int) $variant, 'title' => $course['title'], 'qty' => 1, 'unit' => $price, 'amount' => $price)));
        // Marked as sent, so no order mail goes to an example.com address.
        foreach (array(Receipts::MAIL_PLACED, Receipts::MAIL_ADMIN, Receipts::MAIL_REFUNDED) as $mail) {
            OrderStore::markMailSent($id, $mail);
        }
        OrderStore::markReceiptSent($id);
        Billing::markPaid(OrderStore::find($id) ?? $order, 'demo-' . $id);
        // Enrol now: on core 7.3 enrolment is a background job, and the seed studies the course next.
        \mindstellar\job\JobWorker::run(10, 20, 'billing.fulfil');

        return $id;
    }

    /** Mark lessons done and pass quizzes in outline order, as far as $done and the drip dates allow. */
    private function study(int $userId, int $itemId, int|string $done, bool $failNext): void
    {
        $course = Plugin::courses()->find($itemId);
        if ($course === null) {
            return;
        }
        $ids     = $course->lessonIds();
        $lessons = Plugin::lessons()->many($ids);
        $target  = $done === 'all' ? count($ids) : (int) $done;
        foreach ($ids as $i => $id) {
            $lesson = $lessons[$id];
            $isQuiz = $lesson->type === Lesson::QUIZ;
            if ($i >= $target && !($failNext && $isQuiz)) {
                continue;
            }
            if (Access::lesson($userId, $id)->state !== Decision::OPEN) {
                break;
            }
            if (!$isQuiz) {
                Plugin::enrolments()->mark($userId, $itemId, $id, true);
                continue;
            }
            $right = $i < $target;
            Plugin::enrolments()->attempt($userId, $itemId, $id, self::answers($lesson->quiz ?? array(), $right), Quiz::rev($lesson->quiz ?? array()));
            if (!$right) {
                break;
            }
        }
    }

    /**
     * What a student ticks: every right answer, or one wrong answer per question.
     *
     * @param array<string,mixed> $quiz
     *
     * @return array<int,int[]>
     */
    private static function answers(array $quiz, bool $right): array
    {
        $out = array();
        foreach ($quiz['questions'] ?? array() as $question) {
            $picked = array_values(array_filter($question['options'], static fn (array $o): bool => $o['right'] === $right));
            $out[(int) $question['id']] = array_column($right ? $picked : array_slice($picked, 0, 1), 'id');
        }

        return $out;
    }

    /**
     * Star-rated reviews, each written by a student who is enrolled in the course.
     *
     * @param array<int,array{0:string,1:string,2:int,3:string,4:string}>             $reviews
     * @param array<string,int>                                                       $users
     * @param array<string,array{id:int,key:string,title:string,free:bool}>           $courses
     */
    private function reviews(array $reviews, array $users, array $courses): void
    {
        if (!osc_comments_enabled() || !osc_comment_ratings_enabled()) {
            $this->notes[] = 'Comments or star ratings are off on this site, so no review was written.';

            return;
        }
        $service = new CommentService();
        // Core's "your comment is live" mail would go to every demo student.
        osc_remove_hook('hook_email_comment_validated', 'fn_email_comment_validated');
        foreach ($reviews as [$student, $course, $stars, $title, $text]) {
            $userId = $users[$student];
            if (Plugin::enrolments()->active($userId, $courses[$course]['id']) === null) {
                continue;
            }
            $saved = $service->post($courses[$course]['id'], array('title' => $title, 'body' => $text, 'rating' => $stars), Actor::user($userId, '127.0.0.1'));
            $this->record('comments', $saved->id());
            if (!$saved->isLive()) {
                CommentModeration::make()->activate($saved->id());
            }
        }
        osc_add_hook('hook_email_comment_validated', 'fn_email_comment_validated');
    }

    // ── home page ───────────────────────────────────────────────────────────────────────────

    /**
     * Hide the sections on the home page and add the school's own five after them.
     *
     * @param array<string,mixed>                                           $school
     * @param array<string,array{id:int,key:string,title:string,free:bool}> $courses
     */
    private function home(array $school, array $courses, string $photos): void
    {
        foreach (WidgetStore::rowsAt('home') as $id => $row) {
            $config = json_decode((string) $row['s_config'], true);
            $config = is_array($config) ? $config : array();
            if (WidgetConfig::enabled($config)) {
                $this->record('hidden', $id);
                WidgetStore::update($id, array('s_config' => (string) json_encode(array(WidgetConfig::ENABLED => false) + $config, JSON_UNESCAPED_UNICODE)));
            }
        }
        $teachers = array('title' => '', 'text' => $school['teachers_text']);
        foreach ($school['teachers'] as $i => $teacher) {
            $n         = $i + 1;
            $teachers += array($n . '_name' => $teacher['name'], $n . '_line' => $teacher['line'], $n . '_about' => $teacher['about'], $n . '_photo' => $this->photo($photos, $teacher['photo'], 264));
        }
        $hero = $school['hero'];
        $rows = array(
            array('campus.hero', 'Hero', array('title' => $hero['title'], 'text' => $hero['text'], 'image' => $this->photo($photos, $hero['image'], 1200), 'image_alt' => $hero['image_alt'], 'popular' => 1, 'course' => $courses[$school['featured'][0]]['id'])),
            array('campus.featured', 'Featured courses', array('title' => '', 'text' => $school['featured_text'], 'source' => 'picked', 'ids' => implode(', ', array_map(static fn (string $key): int => $courses[$key]['id'], $school['featured'])), 'count' => 4)),
            array('campus.catalogue', 'All courses', array('title' => '', 'count' => 12)),
            array('campus.teachers', 'Teachers', $teachers),
            array('campus.promise', 'Promise', array()),
        );
        $first = WidgetStore::nextOrder('home');
        foreach ($rows as $i => [$type, $description, $config]) {
            $id = WidgetStore::add(array(
                's_description' => $description,
                's_location'    => 'home',
                'e_kind'        => 'HTML',
                's_content'     => '',
                'i_order'       => $first + $i,
                's_type'        => $type,
                's_config'      => (string) json_encode((object) $config, JSON_UNESCAPED_UNICODE),
            ));
            $this->record('widgets', $id, $type);
        }
    }

    /**
     * Put one photo under uploads, no wider than $width, and give what an image field stores for it; '' when the photo is not there.
     * With GD it is saved as WebP at that width; without, it is copied as it is.
     */
    private function photo(string $photos, string $name, int $width): string
    {
        $uploads = (string) osc_uploads_path();
        if (!is_file($photos . $name)) {
            return '';
        }
        if (!str_starts_with($uploads, ABS_PATH)) {
            if (!in_array($skip = 'The uploads folder is outside the site folder, so the home page has no photos.', $this->notes, true)) {
                $this->notes[] = $skip;
            }

            return '';
        }
        $dir = $uploads . self::UPLOADS . '/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->notes[] = 'Photo ' . $name . ' could not be copied to ' . $dir;

            return '';
        }
        $small  = pathinfo($name, PATHINFO_FILENAME) . '.webp';
        $source = function_exists('imagewebp') ? @imagecreatefromjpeg($photos . $name) : false;
        if ($source !== false) {
            $scaled = imagesx($source) > $width ? imagescale($source, $width) : $source;
            $stored = $scaled !== false && imagewebp($scaled, $dir . $small, 74) ? $small : '';
        } else {
            $stored = copy($photos . $name, $dir . $name) ? $name : '';
        }
        if ($stored === '') {
            $this->notes[] = 'Photo ' . $name . ' could not be copied to ' . $dir;

            return '';
        }
        $this->record('files', $stored);

        return WidgetConfig::imageValue(osc_base_url() . substr($dir, strlen(ABS_PATH)) . $stored);
    }

    // ── removal ─────────────────────────────────────────────────────────────────────────────

    /**
     * Remove every row the ledger lists and put back what it changed. A listed row that no longer
     * looks like the seed's own is left alone.
     *
     * @return array<string,int> how many of each kind were removed or put back
     */
    private function wipe(): array
    {
        $p       = DB_TABLE_PREFIX;
        $removed = array('settings' => $this->restore('quiet') + $this->restore('prefs'), 'sections' => 0, 'shown' => 0, 'reviews' => 0, 'orders' => 0, 'courses' => 0, 'students' => 0, 'categories' => 0, 'photos' => 0);

        foreach ($this->listed('widgets') as $id => $type) {
            $row = WidgetStore::find((int) $id);
            if ($row !== null && $row['s_type'] === $type && $row['s_location'] === 'home') {
                $removed['sections'] += WidgetStore::delete((int) $id);
            }
        }
        foreach ($this->listed('hidden') as $id => $unused) {
            $row    = WidgetStore::find((int) $id);
            $config = $row === null ? null : json_decode((string) $row['s_config'], true);
            if (is_array($config) && ($config[WidgetConfig::ENABLED] ?? null) === false) {
                unset($config[WidgetConfig::ENABLED]);
                WidgetStore::update((int) $id, array('s_config' => (string) json_encode((object) $config, JSON_UNESCAPED_UNICODE)));
                $removed['shown']++;
            }
        }

        $demo = static fn (mixed $email): bool => is_string($email) && str_starts_with($email, 'demo-') && str_ends_with($email, '@example.com');
        foreach ($this->listed('comments') as $id => $unused) {
            $comment = (new CommentService())->find((int) $id);
            if ($comment !== null && $demo($comment['s_author_email'] ?? null) && CommentModeration::make()->delete((int) $id)) {
                $removed['reviews']++;
            }
        }
        // Core has no order delete and keeps orders when a user goes, so the seed removes its own rows.
        foreach ($this->listed('orders') as $id => $userId) {
            $order = OrderStore::find((int) $id);
            if ($order !== null && $order->getUserId() === (int) $userId && $order->meta('lms_demo') === true) {
                Db::execute("DELETE FROM {$p}t_billing_order_line WHERE fk_i_order_id = ?", array((int) $id));
                Db::execute("DELETE FROM {$p}t_billing_document WHERE fk_i_order_id = ?", array((int) $id));
                $removed['orders'] += Db::execute("DELETE FROM {$p}t_billing_order WHERE pk_i_id = ?", array((int) $id));
            }
        }
        $removed['practice files'] = $this->wipeFiles();
        $listings                  = new ListingService();
        foreach ($this->listed('items') as $id => $unused) {
            $item = \Item::getInstance()->findByPrimaryKey((int) $id);
            if (is_array($item) && ($item['s_contact_email'] ?? '') === self::SCHOOL_EMAIL && $listings->delete((int) $id, (string) $item['s_secret'], $this->admin) !== false) {
                $removed['courses']++;
            }
        }
        $accounts = new AccountService();
        foreach ($this->listed('users') as $id => $email) {
            $user = UserStore::find((int) $id);
            if ($user !== null && $demo($email) && ($user['s_email'] ?? '') === $email) {
                Plugin::enrolments()->forgetUser((int) $id);
                $accounts->delete((int) $id, $this->admin);
                $removed['students']++;
            }
        }
        foreach ($this->listed('categories') as $id => $name) {
            $now = Db::scalar("SELECT s_name FROM {$p}t_category_description WHERE fk_i_category_id = ? LIMIT 1", array((int) $id));
            if ($now !== $name) {
                continue;
            }
            if (Db::count("{$p}t_item", 'fk_i_category_id = ?', array((int) $id)) > 0 || Db::count("{$p}t_category", 'fk_i_parent_id = ?', array((int) $id)) > 0) {
                $this->notes[] = 'The category "' . $name . '" now holds other products or categories, so it stays.';
                continue;
            }
            CategoryService::make()->delete((int) $id);
            $removed['categories']++;
        }
        $dir = osc_uploads_path() . self::UPLOADS . '/';
        foreach ($this->listed('files') as $name => $unused) {
            if (is_file($dir . basename((string) $name)) && unlink($dir . basename((string) $name))) {
                $removed['photos']++;
            }
        }
        if (is_dir($dir) && count((array) scandir($dir)) === 2) {
            rmdir($dir);
        }
        osc_kv_delete_group(Plugin::DEMO_GROUP);
        $this->ledger = array();

        return $removed;
    }

    /** Remove the practice files the ledger lists, each only while its row still holds the key the seed gave it. */
    private function wipeFiles(): int
    {
        $dg    = 'mindstellar\\digitalgoods\\';
        $files = $this->listed('dgfiles');
        if ($files === array()) {
            return 0;
        }
        if (!class_exists($dg . 'Files') || !class_exists($dg . 'Storage')) {
            // filesStuck() refused the run before anything was removed.
            return 0;
        }
        $count = 0;
        foreach ($this->listed('items') as $itemId => $unused) {
            foreach (($dg . 'Files')::forItem((int) $itemId) as $row) {
                if (($files[(int) $row['pk_i_id']] ?? null) === $row['s_key']) {
                    ($dg . 'Storage')::delete((string) $row['s_key']);
                    ($dg . 'Files')::delete((int) $row['pk_i_id']);
                    $count++;
                }
            }
        }

        return $count;
    }

    // ── counts ──────────────────────────────────────────────────────────────────────────────

    /**
     * What is on the site now from this run, counted from the rows themselves.
     *
     * @return array<string,int>
     */
    private function counts(): array
    {
        $out = array('courses' => 0, 'free courses' => 0, 'sections' => 0, 'lessons' => 0, 'quizzes' => 0, 'practice files' => 0);
        $categories = array();
        foreach ($this->listed('items') as $id => $unused) {
            $course = Plugin::courses()->find((int) $id);
            if ($course === null) {
                continue;
            }
            $counts = $course->counts(Plugin::lessons()->many($course->lessonIds()));
            $out['courses']++;
            $out['free courses']   += (Products::find((int) $id)['price'] ?? null) === 0 ? 1 : 0;
            $out['sections']       += $counts['sections'];
            $out['lessons']        += $counts['lessons'];
            $out['quizzes']        += $counts['quizzes'];
            $out['practice files'] += count(Files::ofCourse((int) $id));
            $item = \Item::getInstance()->findByPrimaryKey((int) $id);
            $categories[(int) ($item['fk_i_category_id'] ?? 0)] = true;
        }
        $users = array_map('intval', array_keys($this->listed('users')));
        $seats = array(Enrolment::ACTIVE => 0, Enrolment::REVOKED => 0);
        $done  = 0;
        foreach ($users as $userId) {
            foreach (Plugin::enrolments()->all($userId, 0) as $seat) {
                $seats[$seat->status]++;
                $done += $seat->completedAt !== null ? 1 : 0;
            }
        }

        return $out + array(
            'topics'            => count($categories),
            'students'          => count($users),
            'seats'             => $seats[Enrolment::ACTIVE],
            'seats ended'       => $seats[Enrolment::REVOKED],
            'courses completed' => $done,
            'orders'            => count($this->listed('orders')),
            'reviews'           => count($this->listed('comments')),
            'home sections'     => count($this->listed('widgets')),
        );
    }
}
