-- STEP 1〜8で作成済みのDBに追加するマイグレーション。既存テーブルは削除しない。
CREATE TABLE login_limits (
    address_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    PRIMARY KEY (address_hash),
    KEY login_limits_window_start_idx (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
