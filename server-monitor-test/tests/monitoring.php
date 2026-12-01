<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/monitoring.php';
function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$a = parse_cpu_stat("cpu 100 0 50 850 0 0 0 0 30 0\n");
$b = parse_cpu_stat("cpu 120 0 60 920 0 0 0 0 40 0\n");
check(cpu_percent($a, $b) === 30.0, 'CPU差分が不正');
$memory = parse_meminfo("MemTotal: 1000 kB\nMemFree: 100 kB\nMemAvailable: 400 kB\nBuffers: 50 kB\nCached: 200 kB\n");
check($memory['percent'] === 60.0 && $memory['used_bytes'] === 600 * 1024, 'メモリ計算が不正');
foreach ([fn() => parse_cpu_stat('bad'), fn() => cpu_percent($a, $a), fn() => parse_meminfo('bad'), fn() => read_disk('invalid')] as $case) {
    try { $case(); throw new LogicException('無効な入力を受理'); } catch (RuntimeException $e) { }
}
check(read_service('anything;id')['status'] === 'error', '不正なサービスを受理');
echo "monitoring tests passed\n";
