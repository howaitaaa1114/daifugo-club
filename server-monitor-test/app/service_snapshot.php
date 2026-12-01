<?php
declare(strict_types=1);

/** 診断結果はDBとは別の非公開ディレクトリに原子的に保存する。 */
function write_service_snapshot(string $runtime, array $services): void
{
    $file = tempnam($runtime, 'services-');
    if ($file === false) { throw new RuntimeException('状態ファイルを作成できません。'); }
    try {
        $json = json_encode(['sampled_at' => gmdate('c'), 'services' => $services], JSON_THROW_ON_ERROR);
        if (file_put_contents($file, $json, LOCK_EX) === false || !chmod($file, 0640)
            || !rename($file, rtrim($runtime, '/') . '/services.json')) {
            throw new RuntimeException('状態ファイルを保存できません。');
        }
    } finally {
        if (is_file($file)) { unlink($file); }
    }
}

function read_service_snapshot(string $runtime): ?array
{
    $contents = @file_get_contents(rtrim($runtime, '/') . '/services.json');
    if ($contents === false || strlen($contents) > 16384) { return null; }
    $data = json_decode($contents, true);
    if (!is_array($data) || !is_string($data['sampled_at'] ?? null)
        || strtotime($data['sampled_at']) === false || !is_array($data['services'] ?? null)) { return null; }
    foreach (['apache', 'mysql'] as $key) {
        if (!in_array($data['services'][$key]['status'] ?? null, ['running', 'stopped', 'unknown', 'error'], true)) { return null; }
    }
    return $data;
}
