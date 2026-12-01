<?php
declare(strict_types=1);

// 本番の値はWeb公開領域の外に保存し、秘密情報をGitに含めない。
// このひな形はSTEP 2以降で使用する予定です。
return [
    'database' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'server_monitor',
        'user' => 'server_monitor_app',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
    'monitor' => [
        'disk_path' => '/',
        'apache_service' => 'httpd.service',
        'mysql_service' => 'mysqld.service',
        'warning_percent' => 80,
        'critical_percent' => 90,
        'stale_after_seconds' => 75,
    ],
    'paths' => [
        'runtime_dir' => '/var/lib/server-monitor',
        'log_dir' => '/var/log/server-monitor',
    ],
];
