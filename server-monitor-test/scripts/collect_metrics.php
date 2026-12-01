<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__) . '/app/db.php';
require dirname(__DIR__) . '/app/monitoring.php';
require dirname(__DIR__) . '/app/metrics_store.php';
require dirname(__DIR__) . '/app/service_snapshot.php';

$lock = null;
try {
    $configPath = '/var/www/private/config/database.php';
    if (!is_readable($configPath)) { throw new RuntimeException('設定を読み取れません。'); }
    $config = require $configPath;
    $monitor = is_array($config) ? ($config['monitor'] ?? null) : null;
    $runtime = is_array($config) ? ($config['paths']['runtime_dir'] ?? null) : null;
    if (!is_array($monitor) || !is_string($runtime) || $runtime === '' || $runtime[0] !== '/' || !is_dir($runtime)) {
        throw new RuntimeException('監視設定が不正です。');
    }
    $lock = @fopen(rtrim($runtime, '/') . '/collect.lock', 'c');
    if ($lock === false) { throw new RuntimeException('ロックファイルを開けません。'); }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fwrite(STDOUT, gmdate('c') . " 別の収集処理が実行中のため見送りました。\n");
        exit(0);
    }
    $services = ['apache' => read_service(is_string($monitor['apache_service'] ?? null) ? $monitor['apache_service'] : ''),
        'mysql' => read_service(is_string($monitor['mysql_service'] ?? null) ? $monitor['mysql_service'] : '')];
    try {
        write_service_snapshot($runtime, $services);
    } catch (Throwable $e) {
        fwrite(STDERR, gmdate('c') . " サービス状態の保存に失敗しました。\n");
    }
    $snapshot = collect_resource_snapshot($monitor, $services);
    save_metrics(monitor_db(), $snapshot);
    if ($services['apache']['status'] === 'error' || $services['mysql']['status'] === 'error') {
        fwrite(STDERR, gmdate('c') . " 監視値を保存しましたが、サービス状態を取得できませんでした。\n");
    } else {
        fwrite(STDOUT, gmdate('c') . " 監視値を保存しました。\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, gmdate('c') . " 収集または保存に失敗しました。設定、権限、監視対象、MySQLを確認してください。\n");
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
