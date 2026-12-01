<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '0');
require dirname(__DIR__) . '/app/db.php';
if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) {
    fwrite(STDERR, "対話型のLinux端末で実行してください。\n"); exit(1);
}
fwrite(STDOUT, "管理者ID（英数字、_、.、-、64文字以内）: ");
$username = trim((string) fgets(STDIN));
if (!preg_match('/\A[a-zA-Z0-9_.-]{1,64}\z/', $username)) {
    fwrite(STDERR, "管理者IDが正しくありません。\n"); exit(1);
}
function read_secret(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    exec('stty -echo', $output, $status);
    if ($status !== 0) { throw new RuntimeException('端末のエコーを無効にできません。'); }
    try { $value = fgets(STDIN); } finally { exec('stty echo'); fwrite(STDOUT, "\n"); }
    if ($value === false) { throw new RuntimeException('パスワードを読み取れません。'); }
    return rtrim($value, "\r\n");
}
try {
    $password = read_secret('パスワード（12〜72バイト）: ');
    $confirm = read_secret('もう一度入力: ');
    if (strlen($password) < 12 || strlen($password) > 72 || !hash_equals($password, $confirm)) {
        throw new RuntimeException('パスワードの長さまたは確認入力が正しくありません。');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($hash === false) { throw new RuntimeException('パスワードを保存できません。'); }
    $statement = monitor_db()->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
    $statement->execute([$username, $hash]);
    fwrite(STDOUT, "管理者アカウントを作成しました。\n");
} catch (Throwable $e) {
    fwrite(STDERR, "作成に失敗しました。入力、IDの重複、DB接続を確認してください。\n"); exit(1);
}
