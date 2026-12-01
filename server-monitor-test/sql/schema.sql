-- MySQL 8.0 以降。あらかじめ作成した専用データベースを選択して実行する。
-- すべての取得日時は UTC として保存する。

CREATE TABLE admins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY admins_username_unique (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_limits (
    address_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    PRIMARY KEY (address_hash),
    KEY login_limits_window_start_idx (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE server_metrics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sampled_at DATETIME(6) NOT NULL,
    cpu_percent DECIMAL(5,2) NOT NULL,
    memory_total_bytes BIGINT UNSIGNED NOT NULL,
    memory_available_bytes BIGINT UNSIGNED NOT NULL,
    memory_used_bytes BIGINT UNSIGNED NOT NULL,
    memory_percent DECIMAL(5,2) NOT NULL,
    disk_mount VARCHAR(255) NOT NULL,
    disk_total_bytes BIGINT UNSIGNED NOT NULL,
    disk_used_bytes BIGINT UNSIGNED NOT NULL,
    disk_free_bytes BIGINT UNSIGNED NOT NULL,
    disk_percent DECIMAL(5,2) NOT NULL,
    PRIMARY KEY (id),
    KEY server_metrics_sampled_at_idx (sampled_at),
    CONSTRAINT server_metrics_cpu_range CHECK (cpu_percent BETWEEN 0 AND 100),
    CONSTRAINT server_metrics_memory_range CHECK (memory_percent BETWEEN 0 AND 100),
    CONSTRAINT server_metrics_disk_range CHECK (disk_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
