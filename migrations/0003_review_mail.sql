-- Keep an existing choice when the migration runs again.
INSERT IGNORE INTO /*TABLE_PREFIX*/t_preference (s_section, s_name, s_value, e_type)
VALUES ('lms', 'notify_review_courses', '1', 'BOOLEAN');
