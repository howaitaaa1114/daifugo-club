<?php
declare(strict_types=1);

/** Linuxの累積CPU時間。guest/guest_niceはuser/niceに含まれるため二重加算しない。 */
function parse_cpu_stat(string $text): array
{
    if (!preg_match('/^cpu\s+([0-9 ]+)\s*$/m', $text, $match)) {
        throw new RuntimeException('CPU情報を読み取れません。');
    }
    $fields = preg_split('/\s+/', trim($match[1]));
    if (count($fields) < 4) { throw new RuntimeException('CPU情報が不足しています。'); }
    $values = array_map('intval', array_slice($fields, 0, 8));
    $idle = $values[3] + ($values[4] ?? 0);
    return ['total' => array_sum($values), 'idle' => $idle];
}

function cpu_percent(array $first, array $second): float
{
    $total = $second['total'] - $first['total'];
    $idle = $second['idle'] - $first['idle'];
    if ($total <= 0 || $idle < 0 || $idle > $total) {
        throw new RuntimeException('CPU時間の差分が不正です。');
    }
    return round(100 * ($total - $idle) / $total, 2);
}

function read_cpu_percent(): float
{
    $first = @file_get_contents('/proc/stat');
    if ($first === false) { throw new RuntimeException('CPU情報を読み取れません。'); }
    usleep(250000);
    $second = @file_get_contents('/proc/stat');
    if ($second === false) { throw new RuntimeException('CPU情報を読み取れません。'); }
    return cpu_percent(parse_cpu_stat($first), parse_cpu_stat($second));
}

function parse_meminfo(string $text): array
{
    $values = [];
    foreach (['MemTotal', 'MemAvailable', 'MemFree', 'Buffers', 'Cached'] as $key) {
        if (!preg_match('/^' . $key . ':\s+(\d+)\s+kB\s*$/m', $text, $match)) {
            throw new RuntimeException('メモリ情報が不足しています。');
        }
        $values[$key] = (int) $match[1] * 1024;
    }
    if ($values['MemTotal'] <= 0 || $values['MemAvailable'] > $values['MemTotal']) {
        throw new RuntimeException('メモリ情報が不正です。');
    }
    $used = $values['MemTotal'] - $values['MemAvailable'];
    return ['total_bytes' => $values['MemTotal'], 'available_bytes' => $values['MemAvailable'],
        'free_bytes' => $values['MemFree'], 'buffers_bytes' => $values['Buffers'],
        'cached_bytes' => $values['Cached'], 'used_bytes' => $used,
        'percent' => round(100 * $used / $values['MemTotal'], 2)];
}

function read_memory(): array
{
    $text = @file_get_contents('/proc/meminfo');
    if ($text === false) { throw new RuntimeException('メモリ情報を読み取れません。'); }
    return parse_meminfo($text);
}

function read_disk(string $path): array
{
    if ($path === '' || $path[0] !== '/' || !is_dir($path)) {
        throw new RuntimeException('監視対象のディスクパスが不正です。');
    }
    $total = @disk_total_space($path);
    $free = @disk_free_space($path);
    if ($total === false || $free === false || $total <= 0 || $free < 0 || $free > $total) {
        throw new RuntimeException('ディスク情報を読み取れません。');
    }
    $used = $total - $free;
    return ['path' => $path, 'total_bytes' => (int) $total, 'free_bytes' => (int) $free,
        'used_bytes' => (int) $used, 'percent' => round(100 * $used / $total, 2)];
}

/** 指定されたサービスだけを引数配列でsystemctlに渡し、シェルを使用しない。 */
function read_service(string $unit): array
{
    if (!in_array($unit, ['httpd.service', 'mysqld.service'], true) || !function_exists('proc_open')) {
        return ['unit' => $unit, 'status' => 'error'];
    }
    $pipes = [];
    $process = @proc_open(['/usr/bin/systemctl', 'show', '--no-pager', '--no-ask-password',
        '--property=LoadState', '--property=ActiveState', $unit],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) { return ['unit' => $unit, 'status' => 'error']; }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $deadline = microtime(true) + 3;
    do {
        $stdout .= stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        $state = proc_get_status($process);
        if (!$state['running']) { break; }
        usleep(20000);
    } while (microtime(true) < $deadline);
    if ($state['running']) { proc_terminate($process); }
    $stdout .= stream_get_contents($pipes[1]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
    if ($state['running'] || !preg_match('/^LoadState=loaded$/m', $stdout)
        || !preg_match('/^ActiveState=([a-z-]+)$/m', $stdout, $match)) {
        return ['unit' => $unit, 'status' => 'error'];
    }
    $status = match ($match[1]) {
        'active' => 'running',
        'inactive', 'failed' => 'stopped',
        default => 'unknown',
    };
    return ['unit' => $unit, 'status' => $status, 'active_state' => $match[1]];
}

function collect_resource_snapshot(array $monitor, ?array $services = null): array
{
    $path = $monitor['disk_path'] ?? null;
    $apache = $monitor['apache_service'] ?? null;
    $mysql = $monitor['mysql_service'] ?? null;
    if (!is_string($path) || !is_string($apache) || !is_string($mysql)) {
        throw new RuntimeException('監視設定が不正です。');
    }
    return ['sampled_at' => gmdate('c'), 'cpu_percent' => read_cpu_percent(),
        'memory' => read_memory(), 'disk' => read_disk($path),
        'services' => $services ?? ['apache' => read_service($apache), 'mysql' => read_service($mysql)]];
}
