<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
require dirname(__DIR__) . '/app/db.php';

try {
    $db = monitor_db();
    $db->query('SELECT 1')->fetchColumn();
    $db->query('SELECT 1 FROM admins LIMIT 1');
    $db->query('SELECT 1 FROM server_metrics LIMIT 1');
    fwrite(STDOUT, "接続成功: admins と server_metrics を確認しました。\n");
} catch (Throwable $e) {
    fwrite(STDERR, "接続またはテーブル確認に失敗しました。設定、権限、MySQLとPDOドライバーを確認してください。\n");
    exit(1);
}
