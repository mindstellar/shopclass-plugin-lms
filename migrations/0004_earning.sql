-- What teachers earn: one row per sale, refund or payout. Amounts are micros, dates are site time.

CREATE TABLE IF NOT EXISTS /*TABLE_PREFIX*/t_lms_earning (
    pk_i_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fk_i_teacher_id INT UNSIGNED NOT NULL,
    s_kind VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    fk_i_order_id INT UNSIGNED NULL,
    fk_i_line_id INT UNSIGNED NULL,
    fk_i_item_id INT UNSIGNED NULL,
    i_gross BIGINT NOT NULL DEFAULT 0,
    i_rate SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    i_net BIGINT NOT NULL,
    s_currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    dt_date DATETIME NOT NULL,
    s_note VARCHAR(190) NULL,
    PRIMARY KEY (pk_i_id),
    KEY idx_lms_earning_teacher (fk_i_teacher_id, s_kind, dt_date),
    UNIQUE KEY uq_lms_earning_line (s_kind, fk_i_line_id),
    KEY idx_lms_earning_order (fk_i_order_id)
) ENGINE=InnoDB DEFAULT CHARACTER SET 'utf8mb4' COLLATE 'utf8mb4_general_ci';
