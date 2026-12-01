<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__) . '/app/db.php';
try {
    // すべての許可された制限時間（最大24時間）を超えた行だけ削除する。
    $statement = monitor_db()->prepare('DELETE FROM login_limits WHERE window_start < ? ORDER BY window_start LIMIT 1000');
    $statement->execute([time() - 86400]);
    fwrite(STDOUT, gmdate('c') . " 古いログイン制限記録を整理しました。\n");
} catch (Throwable $e) {
    fwrite(STDERR, gmdate('c') . " ログイン制限記録を整理できませんでした。\n");
    exit(1);
}
