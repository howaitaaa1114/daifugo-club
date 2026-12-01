<?php
declare(strict_types=1);

/** 設定ファイルとPDO接続はWeb公開ディレクトリ外に置く。 */
function monitor_db(): PDO
{
    $configPath = '/var/www/private/config/database.php';
    if (!is_file($configPath) || !is_readable($configPath)) {
        throw new RuntimeException('データベース設定を読み込めません。');
    }
    $config = require $configPath;
    $db = is_array($config) ? ($config['database'] ?? null) : null;
    if (!is_array($db)
        || !is_string($db['host'] ?? null)
        || !preg_match('/\A[a-zA-Z0-9.:-]+\z/', $db['host'])
        || !is_int($db['port'] ?? null) || $db['port'] < 1 || $db['port'] > 65535
        || !is_string($db['name'] ?? null) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $db['name'])
        || !is_string($db['user'] ?? null) || $db['user'] === '' || strtolower($db['user']) === 'root'
        || !is_string($db['password'] ?? null) || $db['password'] === ''
        || ($db['charset'] ?? null) !== 'utf8mb4') {
        throw new RuntimeException('データベース設定が正しくありません。');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
    try {
        $pdo = new PDO($dsn, $db['user'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    } catch (PDOException $e) {
        // 接続情報やドライバーの詳細を画面・ログに出さない。
        throw new RuntimeException('データベース接続に失敗しました。');
    }
}
