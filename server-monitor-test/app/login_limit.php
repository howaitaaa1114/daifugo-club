<?php
declare(strict_types=1);

function login_address_key(?string $address): string
{
    $packed = is_string($address) ? @inet_pton($address) : false;
    // プロキシヘッダーは信用しない。アドレス不明時は共通の制限に入れる。
    return hash('sha256', $packed === false ? 'unknown' : $packed);
}

function limit_window(int $windowStart, int $attempts, int $now, int $max, int $seconds): array
{
    if ($max < 1 || $max > 100 || $seconds < 1 || $seconds > 86400 || $now < 0 || $attempts < 0) {
        throw new InvalidArgumentException('ログイン制限設定が不正です。');
    }
    if ($windowStart > $now || $now - $windowStart >= $seconds) { $windowStart = $now; $attempts = 0; }
    if ($attempts >= $max) { return ['allowed' => false, 'start' => $windowStart, 'attempts' => $attempts]; }
    return ['allowed' => true, 'start' => $windowStart, 'attempts' => $attempts + 1];
}

/** アドレス単位の試行をDB上で原子的に予約する。複数プロセスでも上限を共有する。 */
function claim_login_attempt(PDO $db, string $key, int $max, int $seconds, ?int $now = null): bool
{
    $now = $now ?? time();
    // 設定検証はトランザクション開始前に行う。
    limit_window($now, 0, $now, $max, $seconds);
    $db->beginTransaction();
    try {
        $insert = $db->prepare('INSERT INTO login_limits (address_hash, window_start, attempts) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE address_hash = address_hash');
        $insert->execute([$key, $now]);
        $read = $db->prepare('SELECT window_start, attempts FROM login_limits WHERE address_hash = ? FOR UPDATE');
        $read->execute([$key]);
        $row = $read->fetch();
        if (!$row) { throw new RuntimeException('ログイン制限を確認できません。'); }
        $decision = limit_window((int) $row['window_start'], (int) $row['attempts'], $now, $max, $seconds);
        $update = $db->prepare('UPDATE login_limits SET window_start = ?, attempts = ? WHERE address_hash = ?');
        $update->execute([$decision['start'], $decision['attempts'], $key]);
        $db->commit();
        return $decision['allowed'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $e;
    }
}

function clear_login_attempts(PDO $db, string $key): void
{
    $statement = $db->prepare('DELETE FROM login_limits WHERE address_hash = ?');
    $statement->execute([$key]);
}
