<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/dashboard.php';
function check_dashboard(bool $ok): void { if (!$ok) { throw new RuntimeException('ダッシュボードテストに失敗'); } }
check_dashboard(format_bytes(1073741824) === '1.0 GiB');
check_dashboard(metric_level('79.99', 80, 90) === 'normal');
check_dashboard(metric_level('80.00', 80, 90) === 'warning');
check_dashboard(metric_level('90.00', 80, 90) === 'critical');
check_dashboard(metric_level(null, 80, 90) === 'unknown');
check_dashboard(is_stale(null, 75));
check_dashboard(!is_stale(gmdate('c'), 75));
$dir = sys_get_temp_dir() . '/monitor-test-' . bin2hex(random_bytes(8));
if (!mkdir($dir)) { throw new RuntimeException('テスト用ディレクトリの作成に失敗'); }
try {
    $services = ['apache' => ['unit' => 'httpd.service', 'status' => 'running'], 'mysql' => ['unit' => 'mysqld.service', 'status' => 'stopped']];
    write_service_snapshot($dir, $services);
    $saved = read_service_snapshot($dir);
    check_dashboard($saved !== null && $saved['services']['mysql']['status'] === 'stopped');
    file_put_contents($dir . '/services.json', '{invalid');
    check_dashboard(read_service_snapshot($dir) === null);
} finally {
    if (is_file($dir . '/services.json')) { unlink($dir . '/services.json'); }
    rmdir($dir);
}
echo "dashboard tests passed\n";
