<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/auth.php';
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['admin_id']) || !is_int($_SESSION['admin_id'])) {
    http_response_code(401); echo json_encode(['error' => 'ログインが必要です。'], JSON_UNESCAPED_UNICODE); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); echo '{"error":"Method not allowed"}'; exit;
}
session_write_close();
// 監視収集は行わず、DBと既存のサービス状態ファイルのみ読み取る。
require dirname(__DIR__, 2) . '/app/dashboard.php';
try {
    $data = dashboard_data();
    $data['metrics_stale'] = is_stale($data['metrics'] ? $data['metrics']['sampled_at'] . ' UTC' : null, $data['stale_after']);
    $data['services_stale'] = is_stale($data['services']['sampled_at'] ?? null, $data['stale_after']);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(503); echo json_encode(['error' => '監視データを取得できません。'], JSON_UNESCAPED_UNICODE);
}
