# Changelog

## Unreleased

### New
- Published courses tell search engines they are a course (Course) on Shopclass 7.3 or later.

### Changed
- On Shopclass 7.3, course access after payment runs as a core fulfilment step: a failure is tried again, and the order page shows it.
- On Shopclass 7.3, a refund takes the course access back in the same way.

### Fixed
- The product page of a course no longer lists every lesson file under "Files included" (Digital Goods 2.7.0 or later).
- On Shopclass 7.3, a course can be approved or unpublished while its category or its teacher's account is off.
- Approving a course that is marked as spam says that it stays hidden, not that it is live.

## 1.0.1

### Fixed
- Unlisted Vimeo videos play: links with the video's hash (vimeo.com/<id>/<hash> or ?h=<hash>) are accepted and kept.

## 1.0.0

### Changed
- First stable release.

## 1.0.0-beta5

### Fixed
- The REST API reports the one-seat-per-course refusal by its own code instead of a general error.

## 1.0.0-beta4

### Fixed
- Teacher profiles open with rewritten URLs.
- Screen readers announce the course photo picker.
- Teacher pages label total enrolments across courses.
- Public teacher pages show the uploaded profile photo.

## 1.0.0-beta3

### Changed
- Links and forms keep the visitor's language on Shopclass 7.3 and later.
- Requires Shopclass 7.2.0.beta2 in shop mode.
- Carts containing a course ask guests to sign in before checkout.
- My courses has an icon, and teachers get a Teaching menu.
- The course builder marks empty lessons and quizzes.
- The teacher category picker groups subcategories under their parents.

### New
- Admins can grant the Teacher role and choose where teachers can post courses.
- Teachers can draft courses with a cover, formatted description, price and learning goals.
- Teachers can add, edit and reorder sections, lessons and quizzes.
- Teachers can upload lesson files with Digital Goods 2.6.0 or later.
- New courses, covers and pending lesson files stay private until approved.
- Teachers can submit or withdraw courses and see when they requested review.
- Admins can preview submissions, compare changes and set the final price.
- The Courses menu shows how many submissions need review.
- Teachers receive decisions in their submission language with a link to the course or editor.
- Live courses keep their approved content during review. Admins can allow immediate edits.
- Teachers can revise or discard refused edits. Publishing them requires fresh approval.
- Admins can discard pending edits after a teacher loses access.
- Course cards and pages link to a teacher's public profile and live courses.
- Teachers can edit their headline and About text and see recent enrolments.
- Teachers can search their students and see progress, quiz scores and completion dates.
- Admins can set a default sales share and individual teacher rates.
- Teachers can see monthly earnings, refunds and payouts in their account.
- Cancellations and refunds reverse the corresponding share of earnings.
- Admins can record manual payouts, email the teacher and download a monthly CSV.
- Former teachers keep access to earnings. Admins can settle balances after account deletion.
- Personal data exports include the teacher's headline, courses and earnings.

### Fixed
- The shop cannot publish an unapproved draft from the listing screen.
- Waiting courses open a read-only outline from lesson and quiz links.
- The Edited label appears only on changes to published courses.
- Prices keep their value across languages, and review dates use the site's time zone.
- Upload errors name each refused lesson file.
- Restricted course files return 404 with Digital Goods support.
- Failed earnings entries are retried automatically.

### For developers
- Read-only routes under `ext/lms/teach` use the `ext:lms:teach` scope.
- The teacher API includes quiz pass marks, completion dates and earnings.
- `ext.lms.course` adds `teacher_url`, `teacher_headline` and `teacher_about`.
- Admin and teacher pages share the course and lesson editors and `assets/outline.js`.
- Uninstall keeps `t_lms_earning` for accounting records.

## 1.0.0-beta2

Free courses need no extra switch, and quizzes can ask about code.

### Changed
- A course is free when its product price is 0. The Free switch is gone, so every course at 0 is now open to signed-in visitors.

### Fixed
- Quizzes, titles, the teacher name and "What students will learn" keep HTML tags and other code as typed.
- A quiz shows the line breaks and indents of its note, questions and answers.
- Code in a lesson's text stays text when the lesson is opened in the editor again.

### For developers
- The API gives section and lesson titles as plain text, without `&amp;` and other entities.

## 1.0.0-beta1

First public beta. Sell courses as shop products or give them free: lessons with text, video by link and files, drip lessons, progress, quizzes and certificates.

## 0.6.1

### Fixed
- A refund that lands while the payment is being handled no longer leaves the course open.
- Refunding one of two paid orders for a course keeps the course open.
- Removing a course clears its students' progress and certificates; their access stays.
- Long courses with many quizzes no longer lose all student progress.
- Submitting a quiz twice counts one try.
- A quiz form opened before the quiz was saved is not marked; the student is asked to answer again.
- Two admins adding lessons to a course at once no longer lose one.
- The quiz result no longer marks a question the student was never asked.

### For developers
- `tools/seed-demo.php` refuses to run or `--clear` while Digital Goods is off and the demo has practice files.

## 0.6.0

### New
- A course has a Teacher name and up to 8 "What students will learn" lines. The course box and the Campus theme show both.
- The course box shows how many students a course has. Turn it off under Settings.
- Themes get a link to a course's first preview lesson. Campus shows it as "Watch a free lesson".
- Course builder: delete a lesson or quiz from its row, and see how many files a lesson has.
- The Courses list shows each course's picture and teacher, and finds a course by its teacher.
- The course outline on the product page shows what each row is (video, reading, quiz), a quiz's question count and the course totals.
- Lesson pages number the sections and say each file's kind.
- My courses cards name the teacher.

### Performance
- Course, lesson and My courses pages read all of a course's lessons in one query.

### Fixed
- A lesson's video poster is the product's full-size photo, not the small one stretched.
- The Students screen shows a preview lesson as open, as the student sees it.
- Lesson, quiz and My courses pages are readable in a dark theme that has no core colour variables (Aisle).
- Lesson text keeps its paragraph gaps in themes that reset margins.

### For developers
- `ext.lms.course` gains `teacher`, `learn`, `students`, `files` and `preview_url`.
- `lms_course_outline($productId)` gives a theme the public outline of a course.
- `tools/seed-demo.php` builds a demo school and `--clear` removes it. Uninstalling also removes its list of rows.

## 0.5.0

### New
- Students get a certificate when they complete a course that has the Certificate switch on. It prints on one A4 page, or saves as a PDF from the print window.
- Every certificate has a public check link that says whether it is valid. A revoked student's link says "No longer valid".
- Wrong certificate codes are limited to 30 an hour from one address; the number is on the settings page.
- The certificate settings now work: school name, logo, who signed it and the lesson and quiz counts.
- A Certificate button on My courses and the course page, and a "Certificate when you finish" line in the course box.
- Students screen: a Certificate link for each student who has one.
- A completed course that is no longer sold stays on My courses with its Certificate button.

### For developers
- API routes for a signed-in user: `GET ext/lms/courses`, `GET ext/lms/courses/{id}`, `GET ext/lms/lessons/{id}` and `POST ext/lms/lessons/{id}/complete`, with the scopes `ext:lms:read` and `ext:lms:write`.
- `ext.lms.course` gains `certificate` and, for a student who has completed the course, `certificate_url`.

## 0.4.0

### New
- Students take quizzes: single choice, multiple choice and true or false, marked on the server.
- Pass mark, attempts allowed, shuffled answers and the best score all work as the quiz editor saves them.
- A result page shows the score, the pass mark and the tries left. Right answers are never shown.
- A passed quiz counts as done, so a course with quizzes can now be Completed.
- Students screen: quiz results per student, and Allow another try for a student with no tries left.
- Quiz results are in the personal data download.

## 0.3.0

### New
- Students mark lessons done, and a course is Completed once every lesson is done and every quiz is passed.
- Mark done on the lesson page; the lesson and course pages show progress.
- My courses has tabs for All, In progress, Completed and Access ended, and each card shows the student's progress.
- The Continue learning strip shows the next lesson and progress; the course box shows how many lessons are done.
- `ext.lms.course` gives an enrolled caller `done`, `total` and `completed`, and `url` now leads to the next lesson.
- Students screen: see a course's students, enrol by e-mail, revoke and restore access, and see a student's progress. The Courses list shows students and completions.
- A user's enrolments are in their personal data download and are removed with the account.

## 0.2.0

### New
- Students enrol by buying a course, or with one click when it is free.
- A refund or a cancelled order takes the course away; buying again brings it back.
- A cart of courses asks for no delivery, and a course can be bought once per student.
- The receipt of a paid order links to each course.
- Course and lesson pages, My courses in the account menu, and a Continue learning strip for themes.
- Lessons open on their drip day. Lesson files need Digital Goods 2.5.0 or later.

## 0.1.0

### New
- Turn a product into a course and build its sections, lessons and quizzes in the admin. Students cannot open courses yet; that comes in 0.2.0.
