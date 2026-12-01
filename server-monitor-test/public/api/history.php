<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/auth.php';
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['admin_id']) || !is_int($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'ログインが必要です。'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); echo '{"error":"Method not allowed"}'; exit;
}
session_write_close();
require dirname(__DIR__, 2) . '/app/db.php';
require dirname(__DIR__, 2) . '/app/history.php';
$period = $_GET['period'] ?? '1h';
try {
    if (!is_string($period)) { throw new InvalidArgumentException('期間が不正です。'); }
    history_period($period);
    $result = read_history(monitor_db(), $period);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    http_response_code(400); echo json_encode(['error' => '期間が正しくありません。'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(503); echo json_encode(['error' => '履歴を取得できません。'], JSON_UNESCAPED_UNICODE);
}
