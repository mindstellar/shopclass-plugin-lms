# LMS

Sell courses from a Shopclass shop. A course is a shop product with sections, lessons with video links and files, and quizzes. Students buy it or enrol for free, follow their progress and get a certificate.

![The course builder](https://raw.githubusercontent.com/mindstellar/shopclass-plugin-lms/main/assets/screenshot-1.png)
![A lesson page](https://raw.githubusercontent.com/mindstellar/shopclass-plugin-lms/main/assets/screenshot-2.png)
![A quiz](https://raw.githubusercontent.com/mindstellar/shopclass-plugin-lms/main/assets/screenshot-3.png)
![A certificate](https://raw.githubusercontent.com/mindstellar/shopclass-plugin-lms/main/assets/screenshot-4.png)

## Requirements

- Shopclass 7.2.0.beta2 or later, in shop mode; course structured data (Course) needs Shopclass 7.3
- Digital Goods 2.6.0 or later for teacher lesson uploads; 2.5.0 is enough for files the admin manages
- PHP 8.2 or later
- No outside accounts. No cron, worker, Redis or shell needed.

## Install

1. Open **Plugins → Browse** (or upload the zip from the GitHub release).
2. Install.
3. Activate.

## Set up

1. Open **Plugins → LMS → Courses** and add a course from a product.
2. Build its sections, lessons and quizzes. Fill **Teacher** and **What students will learn** (up to 8 lines) if you want them in the course box.
3. Open **Plugins → LMS → Settings** for the certificate details, the student count and the account menu label.

## Who gets a course

- **Paid course:** the buyer is enrolled when the order is paid. Paying twice gives one seat.
- **Free course:** a product price of 0 makes the course free. A signed-in visitor enrols with one click, without the cart; anyone else signs in first. **Sell online** can be on or off.
- A product with no price ("Check with seller") is not free. With options, the course is free only when every option costs 0.
- If a free course gets a price later, its students keep it and new ones must buy it.
- A full refund or a cancelled order takes the course away, unless another paid order of the student has the course. Buying it again brings it back with the first enrol date.
- A refund of only part of an order does not take the course away. To take it away, refund the whole order.
- A course is bought once per student, with a quantity of 1. A cart with only courses asks for no delivery address.

## Teachers

A user who holds the **Teacher** role makes and sells their own courses from **My account**. Choose how people get the role in **Users → Settings → Roles**: only the admin gives it, users ask and the admin approves, or open to everyone.

- **Menu:** a teacher sees **Teaching**, **Courses I teach**, **Students** and **Earnings** in My account. **Teaching** shows live courses, enrolments, drafts and recent enrolments.
- **Course details:** title, description (bold, lists and links), category, price, one photo, what students will learn, a "Planned share" line and the Certificate switch. Enter a title, choose a category and add a photo if the shop requires one. Save the course as a **Draft**.
- Teachers can write lessons, add videos, choose how many days after enrolment a lesson opens, enable previews, and build quizzes.
- **Lesson files:** teachers add and remove files on the lesson form, through Digital Goods 2.6.0 or later with its file types, size and count limits. A file added while a change waits for approval stays private until it is approved. A file taken off its last lesson is deleted. Someone who may not have a course file gets 404 from the download link.
- To send a course for review, add a title, description, category, price and at least one lesson or quiz. Fill in every lesson and quiz. Enter 0 for a free course.
- Courses accept one photo. Set the listing photo minimum to zero or one.
- New courses and their photos stay private until approval. Lesson and quiz links open the read-only outline during review. Withdraw the submission to edit it.
- Under **Plugins → LMS → Courses → Waiting**, admins can compare changes, preview the course, adjust the price and approve it, or return it with a note.
- The teacher receives the decision by email. If the teacher loses access, an admin can return the course to drafts. The builder can discard unpublished changes after role removal.
- **Teacher name:** a teacher's course shows their account name, linked to their teacher page. Admin courses keep the name typed in the builder.
- **Students:** the teacher's own students only: name, enrolled date, progress and completed date. Find by name, and open a student for their lessons and best quiz scores. Teachers never see e-mail, phone, address or orders.
- **Teacher page:** `learn/teacher/{username}` shows the photo, name, headline, About text and live courses. The headline is set on **Teaching**; the photo and About come from the profile. The page shows while the user holds the role or owns a live teacher course; else it answers "not found".
- **Privacy:** the user's data export has the headline and the teacher's courses. Deleting the user removes the headline.
- **Own courses only:** a teacher reaches only their own courses. Any other course answers "not found". A course the admin gave to a teacher shows as live and cannot be edited by the teacher.
- **Role taken away:** the teacher keeps the live courses and sees a closed line on the teacher pages.

In **Plugins → LMS → Settings → Teachers**:

- **Changes to a live course** defaults to **Wait for approval**. Students see the published version until an admin approves the draft.
- **Go live at once** publishes edits immediately. The admin gets an edit notice and can unpublish the course from **Courses**.
- An open draft stays private when the setting changes. After a refusal the teacher can revise and resubmit the draft or discard it.
- **Teacher's share:** 0 to 100, default 70. It is the site rate: what a teacher gets from each sale, after discounts and without tax. A change counts for new sales only.
- **Categories teachers can post in:** none ticked means every category.

Teacher pages work in any theme. Campus styles them; other themes show the plugin's plain look.

## Earnings and payouts

Each paid course line of a teacher makes one earning row: the teacher's share of what the student paid, after discounts and without tax, rounded to the currency's decimals. Rows are written only while the course owner holds the Teacher role. A full refund, a cancelled order or a credit note naming the course line adds a row that takes the share back. A part refund by amount takes back the same share of each course line's earning. A row that fails to write is tried again on the job queue. Changing a rate never changes old rows.

- **Rate:** the site rate is in **Settings → Teachers → Teacher's share**. A teacher can have their own rate (0 to 100) set on **Plugins → LMS → Teachers → Set rate**; empty goes back to the site rate.
- **Balance:** the sum of a teacher's rows, per currency. It can go below zero, for a refund after a payout; the teacher sees "This will come off your next payout".
- **Payouts:** the site pays by hand. In **Plugins → LMS → Teachers**, **Record a payout** takes an amount (at most what is owed in that currency), a date and a reference, and e-mails the teacher. **Remove** on a payout row undoes a wrong entry, without mail. Sale and refund rows cannot be edited or removed.
- **Teachers screen:** a month picker, a find box, and per teacher the courses, enrolments, sales, balance and rate. **Earnings rows** opens one teacher's month and payouts.
- **CSV:** **Download CSV** gives one month, all teachers, with no buyer data: date, teacher, kind, order, course, amount, rate, share, currency and reference.
- **Earnings page:** a teacher sees **Earnings** in My account: balance, rate, the month by course, sales without the buyer, and payouts received. A former teacher with rows can still open it.
- **Privacy:** a teacher's data export lists their rows. Deleting the user keeps them as an accounting record.

## Students

Open **Plugins → LMS → Students** and pick a course to see everyone enrolled in it, with their progress, the order and the status. Find a student by name or e-mail.

- **Enrol by e-mail:** type the e-mail of an account on this site. The person gets the course at once, with no order.
- **Revoke access:** the student can no longer open lessons, download the files or show their certificate. Their progress is kept. The order and payment are not changed.
- **Restore access:** gives the course back with the first enrol date and the progress.
- **Progress:** shows each lesson as done (with the date), not done, or not open yet. A quiz shows the best score and the tries used.
- **Allow another try:** on a quiz with an attempt limit that the student has not passed. Their tries start again from 0 and the best score is kept.

The Courses list shows how many students each course has and how many completed it.

Removing a course in the builder keeps its students' access but clears their progress and certificates, so a course built again on the same product starts clean.

A student opens the product page, enrols or buys, then finds the course under **My courses** in their account.

The course box names the teacher, lists what students will learn and shows how many students a course has, from 1 up. Untick **Show how many students a course has** in **Settings** to hide the number.

## Quizzes

A quiz is an entry in the outline, like a lesson. The student opens it, answers every question and submits. The site marks it and shows the score.

- **Code:** a question or an answer can hold HTML tags or other code. Students see it as typed. The same goes for titles and "What students will learn".
- **Pass mark:** the percent of questions that must be right. A pass counts the quiz as done, and the course is completed when every lesson is done and every quiz is passed.
- **Attempts:** how many tries a student gets. 0 means no limit. A student who passed cannot take the quiz again.
- **Best score:** the best try is kept. A worse later try never lowers it, and a pass is never undone.
- **Show which answers were wrong:** the result lists each question as right or not right. The right answers are never shown.
- **No tries left:** the student cannot finish the course until you press **Allow another try** on their progress in **Students**.
- A quiz saved while a student has it open is not marked: the student is asked to answer it again, and no try is used. Submitting the same form twice counts one try.
- A quiz with no questions cannot be taken, and nobody can complete the course until it has questions or is removed. The course builder flags it.
- With no limit on attempts and wrong answers shown, a student can find the answers by trying again and again.

## Certificates

Turn on **Certificate** on a course. A student gets one when every lesson is done and every quiz is passed.

- **Where it is:** a **Certificate** button on My courses and on the course page.
- **Printing:** the page prints on one A4 landscape sheet from the browser. **Save as PDF** in the print dialog makes a file. No PDF library is needed.
- **Check link:** each certificate has a code and a public link. Anyone with the link sees the student's name, the course, the date and whether the certificate is valid. No sign-in is needed.
- **Revoke:** revoking a student's access makes the link say **No longer valid**, and the student can no longer open the certificate. Restoring access makes it valid again, with the same code.
- **Limit:** one address can try 30 wrong codes an hour, then waits. A real certificate does not count. Change the number, or set 0 for no limit, in **Settings**. Behind a proxy or CDN the server must pass on each visitor's own address (`REMOTE_ADDR`); if it cannot, all visitors share one count, so set 0. A code is 64 random bits, so 0 is safe against guessing.
- **Switching it off:** with the Certificate switch off, certificates already given are hidden and their links answer "not found". Switch it on again and they are back.
- The school name, logo and signature line are in **Plugins → LMS → Settings**. The date is the day the student completed the course.

## API

Four routes under `/api/v1/ext/lms/` give a signed-in user their own courses. They follow the same rules as the pages. The site's OpenAPI document lists them with their schemas.

| Route | Scope | What |
|---|---|---|
| `GET ext/lms/courses` | `ext:lms:read` | The caller's courses, `active` and `ended`, newest first. 200 at most, no paging. |
| `GET ext/lms/courses/{id}` | `ext:lms:read` | The outline with the caller's progress and the lesson to carry on with. `id` is the product id. |
| `GET ext/lms/lessons/{id}` | `ext:lms:read` | A lesson: text, video, files, done, previous and next. A quiz: the caller's state and the link to the quiz page. |
| `POST ext/lms/lessons/{id}/complete` | `ext:lms:write` | Mark a lesson done. Body `{"done": false}` un-marks it. Safe to repeat. |

- **Who can call:** a user's personal key or access token that holds the scope. A sign-in that asks for no scope gets both. A signed-in page holds both too, and writes with its page token. Admin keys and public keys cannot call these routes.
- **Not open yet:** a lesson that opens on a later day answers `403` with code `ext_lms_locked`, `opens_at` and the lesson's title.
- **No access:** a lesson or course the caller is not enrolled in answers `404`, the same as one that does not exist.
- **Preview lessons** can be read by any signed-in caller, without files.
- **Quizzes** give the count, the score and the tries. Questions and answers are never sent, and a quiz is taken on the site.
- The answer to the mark that completes a course has `certificate_url`.
- No answer may be cached: all carry `Cache-Control: private, no-store`.

Three read-only routes give a teacher their own courses and students. They need the `ext:lms:teach` scope on the teacher's personal key or token.

| Route | What |
|---|---|
| `GET ext/lms/teach/courses` | The teacher's courses: id, title, state, published, students, `edited_at`. |
| `GET ext/lms/teach/courses/{id}/students?q=&page=` | Students of one course, 20 a page, each with `completed_at`, with `meta` (`page`, `per_page`, `total`). `q` finds by name. |
| `GET ext/lms/teach/students/{id}` | One student by enrolment id: the outline with done marks, best quiz scores and each quiz's `pass_mark`. |

- A course or student that is not the teacher's, a user who is not a teacher and a teacher whose role was taken away all get `404` `not_found`.
- No answer holds a student's e-mail, phone, address or order.

One more read-only route gives a teacher their own earnings, with the same `ext:lms:teach` scope.

| Route | What |
|---|---|
| `GET ext/lms/teach/earnings?month=&page=` | `month` (`YYYY-MM`, the current month back 12), `rate`, `balances`, `negative`, `courses`, `totals`, `sales` (50 a page), `payouts`, `page`, `pages`, `total`. Amounts are per currency. No buyer or order. |

A caller who is not a teacher and has no rows gets `404` `not_found`.

Listings also carry `ext.lms.course`: whether the product is a course, its lesson and quiz counts, `certificate`, `teacher` (for a teacher's course also `teacher_url`, `teacher_headline` and `teacher_about`), `learn`, `preview_url` (the first preview lesson), `files` (how many a student can download), `students` (when the setting is on and there is one or more), and for an enrolled caller the progress and `certificate_url`.

## Themes

The plugin prints its own pages and the course box; a theme places and styles them.

- **Campus:** made for this plugin. Course cards, the full course page, lesson, quiz, My courses and certificate pages, and a home page of courses and teachers.
- **Storefront:** shows the course box on the product page and the student pages in the plugin's plain look.
- **Aisle:** shows no course box, because it does not run the `item_detail` hook. So the teacher, what students will learn, the student count and the one-click enrol button of a free course do not show there. The student pages work. Buyers still reach a course from My courses.
- Any other theme shows the course box if it runs `item_detail` on the product page.
- A theme that draws its own outline can call `lms_course_outline($productId)`: the product title and the public sections and rows, or `null`. Print the titles with `osc_esc_html()`.

## Notes / limits

- Unpublishing a course product also closes it for students who already enrolled. A student who completed it keeps the course on My courses, with only the Certificate button.
- The certificate and the check link show the student's account name as it is today, not as it was on the day of completion.
- Up to 500 lessons and quizzes, 100 sections per course.
- Videos are YouTube or Vimeo links. Nothing is hosted here.
- Courses and lessons are rows in core's `t_key_value` table. Enrolments are in the plugin's `t_lms_enrolment` table and earnings in `t_lms_earning`.
- Uninstalling removes them, the enrolment table and the settings. The earnings table stays as an accounting record, with its rows and payouts. The products and orders stay.

## For developers

Translations: copy `languages/lms.pot` to `languages/<locale>/messages.po`, translate, and compile to `messages.mo`. Rebuild the template with `php tools/make-pot.php`.

Tests: `./tests/run.sh` (unit; needs core and Digital Goods beside the plugin, or `SHOPCLASS_CORE` and `DIGITAL_GOODS`) and `php tests/integration/<file>.php` (needs core's scratch MySQL).

### Teacher pages

- **Role:** `lms_teacher`, registered with `posts_products`. Course posts are made as that role, so core keeps the description's sanitised HTML.
- Teacher pages use `lms-teach`, `lms-teach-courses`, `lms-teach-course`, `lms-teach-outline`, `lms-teach-lesson`, `lms-teach-quiz`, `lms-teach-students` and `lms-teach-earnings`. The public teacher page is `lms-teacher-page`.
- Teacher forms post to `lms-teach-course-save`, `lms-teach-outline-save`, `lms-teach-content-save`, `lms-teach-review` and `lms-teach-profile-save`.
- **Account menu:** items with the classes `opt_lms_teach`, `opt_lms_teach_courses`, `opt_lms_teach_students` and `opt_lms_teach_earnings`, added to `user_menu_filter` for teachers only, in a Teaching group. My courses (`opt_lms`) has an order and icon. The `group`, `order` and `icon` keys need Shopclass 7.2's grouped menu.
- **Markup:** every teacher page sits in `.lms-t`. Themes can rely on `lms-t-card`, `lms-t-head`, `lms-t-status` (with `lms-t-draft`, `lms-t-live` or `lms-t-off`), `lms-t-tabs`, `lms-t-field`, `lms-t-link` and `lms-t-hint`. Other `lms-t-*` classes are layout details and may change. The plugin ships a plain look in `assets/teach*.css`.
- **Teacher page markup:** sits in `.lms-tp`, with `lms-tp-head`, `lms-tp-photo`, `lms-tp-headline`, `lms-tp-about`, `lms-tp-counts`, `lms-tp-courses` and `lms-tp-card`. The plugin's plain look is `assets/teacher.css`.
- LMS stores `teacher_share_percent`, `teacher_category_ids` and `teacher_live_edits` (`wait` or `live`) in section `lms`.
- New courses use `draft`, `waiting` and `refused`. Published courses use `live`, `changes`, `waiting-edit` and `refused-edit`. The private copy uses `lms_draft`; key `f<productId>` there holds the files added and removed in a waiting change.
- **Earnings:** table `t_lms_earning` (migration `0004_earning.sql`): `s_kind` is `sale`, `refund` or `payout`; `i_net` is signed micros and the balance is its sum; `i_rate` is the rate in basis points, frozen per row; a unique key on kind and order line makes every write safe to repeat. Code is in `src/Earnings/`. The Earnings page sits in `.lms-t-earn`.
- Custom rates are the `rate` key of the teacher's value in the `lms_teacher` group. The admin screen is `lms-teachers`; Download CSV is a `GET` with `csv=YYYY-MM`.
- Headlines are in the `lms_teacher` group of `t_key_value`, keyed by user id.
- Decision emails use the language the teacher submitted in. When unavailable, LMS uses the site language.
- Review kind `lms.course` counts one `lms_review` entry per submission. Its mail preference is `notify_review_courses`.

### Demo data

A made-up school, Fernhill Academy: 12 courses, 6 teachers, 10 students, orders, reviews and a Campus home page. The scripts are not in the release zip: install the plugin from a git checkout to use them.

```bash
php tools/demo/fetch-photos.php                 # once, needs a Pexels key
php tools/seed-demo.php --yes --password=<pw>   # on the site, command line only
```

`php tools/seed-demo.php --clear --yes` removes the courses, students, orders, reviews, files, topics, photos and home sections the seed made, shows the home sections it hid and puts back the settings it changed. Nothing else is touched. Run it before uninstalling the plugin. It also names the site Fernhill Academy (demo) and puts the old title back on `--clear`. See [tools/demo/README.md](https://github.com/mindstellar/shopclass-plugin-lms/blob/main/tools/demo/README.md).

## Support

[GitHub issues](https://github.com/mindstellar/shopclass-plugin-lms/issues)

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
