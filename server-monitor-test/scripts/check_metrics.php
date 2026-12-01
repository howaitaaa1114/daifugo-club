<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__) . '/app/monitoring.php';
try {
    $path = '/var/www/private/config/database.php';
    if (!is_readable($path)) { throw new RuntimeException('設定ファイルを読み取れません。'); }
    $config = require $path;
    if (!is_array($config) || !is_array($config['monitor'] ?? null)) {
        throw new RuntimeException('監視設定が不正です。');
    }
    $snapshot = collect_resource_snapshot($config['monitor']);
    echo json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    if ($snapshot['services']['apache']['status'] === 'error' || $snapshot['services']['mysql']['status'] === 'error') {
        fwrite(STDERR, "サービスの状態を取得できませんでした。\n"); exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "監視情報の取得に失敗しました。設定・権限・Linux環境を確認してください。\n"); exit(1);
}
