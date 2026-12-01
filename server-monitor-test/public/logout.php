<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if (!verify_csrf()) {
    http_response_code(403);
    exit('操作を確認できませんでした。');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'domain' => $params['domain'], 'secure' => $params['secure'], 'httponly' => true, 'samesite' => 'Strict']);
}
session_destroy();
header('Location: /login.php', true, 303);
exit;
