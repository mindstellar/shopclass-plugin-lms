-- Progress outgrew TEXT (64 KB) on a course with many quizzes. MODIFY to the same type again changes nothing, so a re-run is safe.

ALTER TABLE /*TABLE_PREFIX*/t_lms_enrolment MODIFY s_progress MEDIUMTEXT NULL;
