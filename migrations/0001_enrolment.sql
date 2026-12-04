-- Who may open which course. Dates are UTC; certificate and progress columns fill in from 0.3.0.

CREATE TABLE IF NOT EXISTS /*TABLE_PREFIX*/t_lms_enrolment (
    pk_i_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fk_i_user_id INT UNSIGNED NOT NULL,
    fk_i_item_id INT UNSIGNED NOT NULL,
    fk_i_order_id INT UNSIGNED NULL,
    s_status VARCHAR(10) NOT NULL,
    dt_enrolled DATETIME NOT NULL,
    dt_completed DATETIME NULL,
    s_cert_code CHAR(16) NULL,
    i_done SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    s_progress TEXT NULL,
    PRIMARY KEY (pk_i_id),
    UNIQUE KEY uq_lms_enrolment_user_item (fk_i_user_id, fk_i_item_id),
    KEY idx_lms_enrolment_item_status (fk_i_item_id, s_status),
    KEY idx_lms_enrolment_order (fk_i_order_id),
    UNIQUE KEY uq_lms_enrolment_cert (s_cert_code)
) ENGINE=InnoDB DEFAULT CHARACTER SET 'utf8mb4' COLLATE 'utf8mb4_general_ci';
