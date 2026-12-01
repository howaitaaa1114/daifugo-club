<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require dirname(__DIR__) . '/app/db.php';
require dirname(__DIR__) . '/app/login_limit.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: /dashboard.php', true, 303);
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    if (!verify_csrf()) {
        http_response_code(403);
        $error = '操作を確認できませんでした。ページを更新して再度お試しください。';
    } else {
        try {
            $path = '/var/www/private/config/database.php';
            if (!is_readable($path)) { throw new RuntimeException('設定がありません。'); }
            $config = require $path;
            $security = is_array($config) ? ($config['security'] ?? []) : [];
            $max = $security['login_attempts'] ?? 5;
            $seconds = $security['login_window_seconds'] ?? 900;
            if (!is_int($max) || !is_int($seconds)) { throw new RuntimeException('設定が不正です。'); }
            $db = monitor_db();
            $key = login_address_key($_SERVER['REMOTE_ADDR'] ?? null);
            $allowed = claim_login_attempt($db, $key, $max, $seconds);
            $validInput = is_string($username) && preg_match('/\A[a-zA-Z0-9_.-]{1,64}\z/', $username)
                && is_string($password) && strlen($password) >= 1 && strlen($password) <= 72;
            if (!$allowed) {
                http_response_code(429);
                $error = 'ログイン試行が多すぎます。しばらくしてから再度お試しください。';
            } elseif (!$validInput) {
                $error = 'IDまたはパスワードが正しくありません。';
            } else {
                $statement = $db->prepare('SELECT id, password_hash FROM admins WHERE username = ?');
                $statement->execute([$username]);
                $admin = $statement->fetch();
                $dummyHash = '$2y$10$EZqI991SwOgAybZrt8AB..NqFyEZMRjwhFvEh7kz9WKCqYmgE2h7u';
                $verified = password_verify($password, $admin ? $admin['password_hash'] : $dummyHash);
                if (!$admin || !$verified) {
                    $error = 'IDまたはパスワードが正しくありません。';
                } else {
                    clear_login_attempts($db, $key);
                    if (!session_regenerate_id(true)) { throw new RuntimeException('セッション更新に失敗しました。'); }
                    $_SESSION = ['admin_id' => (int) $admin['id']];
                    header('Location: /dashboard.php', true, 303);
                    exit;
                }
            }
        } catch (Throwable $e) {
            http_response_code(503);
            $error = '現在ログインできません。管理者にお問い合わせください。';
        }
    }
}
?><!doctype html>
<html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ログイン | SERVER MONITOR</title><link rel="stylesheet" href="/assets/style.css"></head>
<body><main class="panel"><p class="eyebrow">SERVER MONITOR</p><h1>管理者ログイン</h1><p class="muted">管理者IDとパスワードを入力してください。</p>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= escape_html($error) ?></p><?php endif; ?>
<form method="post" action="/login.php"><input type="hidden" name="csrf" value="<?= escape_html(csrf_token()) ?>"><label for="username">管理者ID</label><input id="username" name="username" maxlength="64" autocomplete="username" required><label for="password">パスワード</label><input id="password" name="password" type="password" maxlength="72" autocomplete="current-password" required><button type="submit">ログイン</button></form></main></body></html>
