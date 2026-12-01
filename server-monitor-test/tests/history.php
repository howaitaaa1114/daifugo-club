<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/history.php';
foreach (['1h' => [3600, 30], '24h' => [86400, 300], '7d' => [604800, 1800]] as $period => $expected) {
    $result = history_period($period);
    if ($result['seconds'] !== $expected[0] || $result['bucket'] !== $expected[1]) { throw new RuntimeException('期間の設定が不正'); }
}
try { history_period('1h OR 1=1'); throw new LogicException('不正な期間を受理'); } catch (InvalidArgumentException $e) { }
echo "history tests passed\n";
