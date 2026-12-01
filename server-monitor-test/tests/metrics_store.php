<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/metrics_store.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { fwrite(STDERR, "pdo_sqlite が必要です。\n"); exit(1); }
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE server_metrics (sampled_at TEXT, cpu_percent REAL, memory_total_bytes INTEGER, memory_available_bytes INTEGER, memory_used_bytes INTEGER, memory_percent REAL, disk_mount TEXT, disk_total_bytes INTEGER, disk_used_bytes INTEGER, disk_free_bytes INTEGER, disk_percent REAL)');
$snapshot = ['sampled_at' => '2026-12-01T03:00:00+00:00', 'cpu_percent' => 23.5,
    'memory' => ['total_bytes' => 1000, 'available_bytes' => 400, 'used_bytes' => 600, 'percent' => 60.0],
    'disk' => ['path' => '/', 'total_bytes' => 2000, 'free_bytes' => 500, 'used_bytes' => 1500, 'percent' => 75.0]];
save_metrics($db, $snapshot);
$row = $db->query('SELECT * FROM server_metrics')->fetch(PDO::FETCH_ASSOC);
if (!$row || $row['sampled_at'] !== '2026-12-01 03:00:00' || (float) $row['cpu_percent'] !== 23.5 || (int) $row['disk_used_bytes'] !== 1500) { throw new RuntimeException('正常な保存に失敗'); }
$invalid = [$snapshot, $snapshot, $snapshot, $snapshot];
$invalid[0]['cpu_percent'] = 101;
$invalid[1]['memory']['available_bytes'] = 2000;
$invalid[2]['disk']['total_bytes'] = 0;
$invalid[3]['sampled_at'] = 'invalid';
foreach ($invalid as $item) {
    try { save_metrics($db, $item); throw new LogicException('不正なデータを保存'); } catch (InvalidArgumentException $e) { }
}
if ((int) $db->query('SELECT COUNT(*) FROM server_metrics')->fetchColumn() !== 1) { throw new RuntimeException('不正なデータが保存された'); }
echo "metrics store tests passed\n";
