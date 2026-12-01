<?php
declare(strict_types=1);

/** 許可された期間と集計間隔のみ使用する。 */
function history_period(string $period): array
{
    return match ($period) {
        '1h' => ['seconds' => 3600, 'bucket' => 30],
        '24h' => ['seconds' => 86400, 'bucket' => 300],
        '7d' => ['seconds' => 604800, 'bucket' => 1800],
        default => throw new InvalidArgumentException('期間が不正です。'),
    };
}

function read_history(PDO $db, string $period, ?int $now = null): array
{
    $setting = history_period($period);
    $now = $now ?? time();
    $start = $now - $setting['seconds'];
    // bucketは上記の固定値だけを埋め込み、ユーザー入力をSQLに直接使わない。
    $bucket = $setting['bucket'];
    $sql = "SELECT FLOOR(UNIX_TIMESTAMP(sampled_at) / $bucket) * $bucket AS bucket_time,
            AVG(cpu_percent) AS cpu, AVG(memory_percent) AS memory, AVG(disk_percent) AS disk,
            COUNT(*) AS sample_count
            FROM server_metrics WHERE sampled_at >= ? AND sampled_at <= ?
            GROUP BY bucket_time ORDER BY bucket_time ASC";
    $statement = $db->prepare($sql);
    $statement->execute([gmdate('Y-m-d H:i:s', $start), gmdate('Y-m-d H:i:s', $now)]);
    $points = [];
    foreach ($statement as $row) {
        $points[] = ['time' => (int) $row['bucket_time'], 'cpu' => round((float) $row['cpu'], 2),
            'memory' => round((float) $row['memory'], 2), 'disk' => round((float) $row['disk'], 2),
            'sample_count' => (int) $row['sample_count']];
    }
    return ['period' => $period, 'start' => $start, 'end' => $now, 'bucket_seconds' => $bucket, 'points' => $points];
}
