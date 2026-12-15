# Changelog

## Unreleased

### New
- Teacher earnings: each paid course line pays the teacher a share (the site rate or their own), taken back on a refund (a part refund by amount takes back the same share) or cancel. Teachers get an Earnings page, an earned-this-month number and a read-only API route.
- Plugins → LMS → Teachers: set a teacher's rate, record hand payouts (the teacher is told by e-mail) and download a month's CSV.

### Changed
- A course file someone may not have answers 404, not 403 (needs Digital Goods with the `DownloadRefused` event).
- The teacher's Students page, student detail and API show the date a student completed the course.
- The teacher's share now pays out by hand; its help text says what it covers.
- An earnings row that fails to write is tried again on the job queue.
- A deleted teacher who is still owed money stays on the Teachers screen and can be paid.
- A former teacher with earnings keeps the Earnings link in the account menu.

### For developers
- Table `t_lms_earning` holds sales, refunds and payouts; uninstall keeps it as an accounting record.

## 1.0.0-beta3

### New
- Teachers add and remove lesson files (needs Digital Goods 2.6.0). Files added to a change that waits for approval stay private until it is approved.
- Teachers get a Students page: their own students' names and progress, and one student's lessons and quiz scores. No contact details.
- Each teacher has a public page at `learn/teacher/{username}`: photo, headline, About and live courses. The headline is set on Teaching.
- Course boxes and cards link a teacher's name to their page.
- Read-only teacher API routes under `ext/lms/teach`, with the `ext:lms:teach` scope.
- The data export has a teacher's headline and courses. Deleting the user removes the headline.
- New courses and their photos stay private until approval. Refused edits stay private until approval or discard.
- Teachers can edit lessons and quizzes and send courses for approval.
- Admins can preview submissions, set the final price and return a course with a note.
- Changes to live courses wait for approval by default. Admins can allow immediate edits.
- Teachers make their own courses in My account: the Teacher role, Teaching, Courses I teach, course details, and the order of sections, lessons and quizzes.
- Settings, Teachers: the teacher's share and the categories teachers can post in.
- A teacher's course description keeps bold, lists and links.
- The admin course builder marks lessons and quizzes with no content as Empty.

### Changed
- Six old teacher editor messages were retired from the translation catalogue.
- Needs Shopclass 7.2 or later.
- Account menu: My courses has an icon, and the teacher entries sit under a Teaching group.
- A course needs an account at checkout: a guest's cart with a course is refused (Shopclass 7.2 and later). The cart says so before Place order.

### For developers
- The admin and the teacher pages share one course editor and one lesson editor.
- `ext.lms.course` gains `teacher_url`, `teacher_headline` and `teacher_about` for a teacher's course.
- `assets/admin-outline.js` is gone; the admin builder loads `assets/outline.js`.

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
