<?php
declare(strict_types=1);

/** 必要な測定値を検証してから1行だけ保存する。日時はDBにUTCで保存。 */
function save_metrics(PDO $db, array $snapshot): void
{
    $memory = $snapshot['memory'] ?? null;
    $disk = $snapshot['disk'] ?? null;
    if (!is_array($memory) || !is_array($disk)) { throw new InvalidArgumentException('監視値が不足しています。'); }
    foreach ([$snapshot['cpu_percent'] ?? null, $memory['percent'] ?? null, $disk['percent'] ?? null] as $percent) {
        if ((!is_float($percent) && !is_int($percent)) || !is_finite((float) $percent) || $percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('使用率が不正です。');
        }
    }
    foreach ([$memory['total_bytes'] ?? null, $memory['available_bytes'] ?? null, $memory['used_bytes'] ?? null,
        $disk['total_bytes'] ?? null, $disk['free_bytes'] ?? null, $disk['used_bytes'] ?? null] as $bytes) {
        if (!is_int($bytes) || $bytes < 0) { throw new InvalidArgumentException('容量が不正です。'); }
    }
    if ($memory['total_bytes'] === 0 || $disk['total_bytes'] === 0
        || $memory['available_bytes'] > $memory['total_bytes'] || $memory['used_bytes'] !== $memory['total_bytes'] - $memory['available_bytes']
        || $disk['free_bytes'] > $disk['total_bytes'] || $disk['used_bytes'] !== $disk['total_bytes'] - $disk['free_bytes']
        || abs((float) $memory['percent'] - round(100 * $memory['used_bytes'] / $memory['total_bytes'], 2)) > 0.01
        || abs((float) $disk['percent'] - round(100 * $disk['used_bytes'] / $disk['total_bytes'], 2)) > 0.01
        || !is_string($disk['path'] ?? null) || $disk['path'] === '' || $disk['path'][0] !== '/' || strlen($disk['path']) > 255
        || !is_string($snapshot['sampled_at'] ?? null)) {
        throw new InvalidArgumentException('監視値が不正です。');
    }
    $sampled = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $snapshot['sampled_at']);
    if ($sampled === false || $sampled->format('c') !== $snapshot['sampled_at']) {
        throw new InvalidArgumentException('取得時刻が不正です。');
    }
    $timestamp = $sampled->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $sql = 'INSERT INTO server_metrics (sampled_at, cpu_percent, memory_total_bytes, memory_available_bytes, memory_used_bytes, memory_percent, disk_mount, disk_total_bytes, disk_used_bytes, disk_free_bytes, disk_percent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $statement = $db->prepare($sql);
    $statement->execute([$timestamp, $snapshot['cpu_percent'], $memory['total_bytes'], $memory['available_bytes'],
        $memory['used_bytes'], $memory['percent'], $disk['path'], $disk['total_bytes'], $disk['used_bytes'],
        $disk['free_bytes'], $disk['percent']]);
}
