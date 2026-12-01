<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/login_limit.php';
function check_limit(bool $ok): void { if (!$ok) { throw new RuntimeException('制限テスト失敗'); } }
check_limit(login_address_key('127.0.0.1') === login_address_key('127.0.0.1'));
check_limit(login_address_key('127.0.0.1') !== login_address_key('127.0.0.2'));
$start = 1000; $attempts = 0;
for ($i = 0; $i < 5; $i++) {
    $result = limit_window($start, $attempts, 1001 + $i, 5, 900);
    check_limit($result['allowed']); $start = $result['start']; $attempts = $result['attempts'];
}
check_limit(!limit_window($start, $attempts, 1100, 5, 900)['allowed']);
check_limit(limit_window($start, $attempts, 1900, 5, 900)['allowed']);
try { limit_window(0, 0, 1, 0, 900); throw new LogicException('不正な制限値を受理'); } catch (InvalidArgumentException $e) { }
// SQLiteでトランザクションと一連の状態変化を検証する。MySQL固有の行ロックはVMで別途検証する。
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    class LimitTestDatabase extends PDO {
        public function prepare(string $query, array $options = []): PDOStatement|false {
            $query = str_replace(' ON DUPLICATE KEY UPDATE address_hash = address_hash', ' ON CONFLICT(address_hash) DO NOTHING', $query);
            $query = str_replace(' FOR UPDATE', '', $query);
            return parent::prepare($query, $options);
        }
    }
    $db = new LimitTestDatabase('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('CREATE TABLE login_limits (address_hash TEXT PRIMARY KEY, window_start INTEGER NOT NULL, attempts INTEGER NOT NULL)');
    $key = login_address_key('127.0.0.1');
    for ($i = 0; $i < 5; $i++) { check_limit(claim_login_attempt($db, $key, 5, 900, 1000 + $i)); }
    check_limit(!claim_login_attempt($db, $key, 5, 900, 1100));
    check_limit(claim_login_attempt($db, login_address_key('127.0.0.2'), 5, 900, 1100));
    clear_login_attempts($db, $key);
    check_limit(claim_login_attempt($db, $key, 5, 900, 1100));
}
echo "login limit tests passed\n";
