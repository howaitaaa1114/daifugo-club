<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/service_snapshot.php';

function dashboard_data(): array
{
    $result = ['metrics' => null, 'database_error' => false, 'services' => null,
        'warning' => 80, 'critical' => 90, 'stale_after' => 75];
    try {
        $path = '/var/www/private/config/database.php';
        if (!is_readable($path)) { throw new RuntimeException('設定を読めません。'); }
        $config = require $path;
        if (!is_array($config) || !is_array($config['monitor'] ?? null) || !is_string($config['paths']['runtime_dir'] ?? null)) {
            throw new RuntimeException('設定が不正です。');
        }
        $monitor = $config['monitor'];
        $warning = $monitor['warning_percent'] ?? 80;
        $critical = $monitor['critical_percent'] ?? 90;
        $stale = $monitor['stale_after_seconds'] ?? 75;
        if (!is_numeric($warning) || !is_numeric($critical) || $warning < 0 || $critical > 100 || $warning >= $critical
            || !is_int($stale) || $stale < 1) { throw new RuntimeException('設定が不正です。'); }
        $result['warning'] = (float) $warning;
        $result['critical'] = (float) $critical;
        $result['stale_after'] = $stale;
        $result['services'] = read_service_snapshot($config['paths']['runtime_dir']);
    } catch (Throwable $e) { /* 設定を表示せず、取得不可として扱う */ }
    try {
        $row = monitor_db()->query('SELECT sampled_at, cpu_percent, memory_total_bytes, memory_available_bytes, memory_used_bytes, memory_percent, disk_mount, disk_total_bytes, disk_used_bytes, disk_free_bytes, disk_percent FROM server_metrics ORDER BY sampled_at DESC, id DESC LIMIT 1')->fetch();
        $result['metrics'] = $row ?: null;
    } catch (Throwable $e) { $result['database_error'] = true; }
    return $result;
}

function format_bytes($bytes): string
{
    if (!is_numeric($bytes) || (float) $bytes < 0) { return '取得不可'; }
    $n = (float) $bytes; $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB']; $i = 0;
    while ($n >= 1024 && $i < count($units) - 1) { $n /= 1024; $i++; }
    return number_format($n, $i === 0 ? 0 : 1) . ' ' . $units[$i];
}

function metric_level($value, float $warning, float $critical): string
{
    if (!is_numeric($value) || $value < 0 || $value > 100) { return 'unknown'; }
    return $value >= $critical ? 'critical' : ($value >= $warning ? 'warning' : 'normal');
}

function is_stale(?string $timestamp, int $seconds): bool
{
    if (!$timestamp) { return true; }
    $time = strtotime($timestamp);
    return $time === false || $time > time() + 30 || time() - $time > $seconds;
}
