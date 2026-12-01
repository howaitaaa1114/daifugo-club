<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_login();
require dirname(__DIR__) . '/app/dashboard.php';
$data = dashboard_data();
$metrics = $data['metrics'];
$metricTime = $metrics ? $metrics['sampled_at'] . ' UTC' : null;
$serviceTime = $data['services']['sampled_at'] ?? null;
$labels = ['running' => '稼働中', 'stopped' => '停止中', 'unknown' => '状態を確認中', 'error' => '取得失敗'];
$cards = [
    ['title' => 'CPU', 'key' => 'cpu', 'percent' => $metrics['cpu_percent'] ?? null, 'details' => []],
    ['title' => 'メモリ', 'key' => 'memory', 'percent' => $metrics['memory_percent'] ?? null,
     'details' => ['使用量' => ['memory_used_bytes', $metrics['memory_used_bytes'] ?? null], '総量' => ['memory_total_bytes', $metrics['memory_total_bytes'] ?? null], '利用可能' => ['memory_available_bytes', $metrics['memory_available_bytes'] ?? null]]],
    ['title' => 'ディスク', 'key' => 'disk', 'percent' => $metrics['disk_percent'] ?? null,
     'details' => ['使用量' => ['disk_used_bytes', $metrics['disk_used_bytes'] ?? null], '総容量' => ['disk_total_bytes', $metrics['disk_total_bytes'] ?? null], '空き容量' => ['disk_free_bytes', $metrics['disk_free_bytes'] ?? null]]],
];
$metricAlert = $data['database_error'] ? 'データベースに接続できません。監視データを取得できない状態です。' : (!$metrics ? '監視データがありません。収集スクリプトの実行後に確認してください。' : (is_stale($metricTime, $data['stale_after']) ? '監視データが古くなっています。収集処理を確認してください。' : ''));
?><!doctype html>
<html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ダッシュボード | SERVER MONITOR</title><link rel="stylesheet" href="/assets/style.css"></head>
<body class="dashboard-body"><main class="dashboard"><header class="dashboard-header"><div><p class="eyebrow">SERVER MONITOR</p><h1>監視ダッシュボード</h1><p class="muted">保存された最新の監視データを表示しています。</p></div><form action="/logout.php" method="post"><input type="hidden" name="csrf" value="<?= escape_html(csrf_token()) ?>"><button type="submit">ログアウト</button></form></header>
<p id="refresh-status" class="alert" role="status" hidden></p><p id="metric-alert" class="alert" role="status"<?= $metricAlert === '' ? ' hidden' : '' ?>><?= escape_html($metricAlert) ?></p>
<section aria-label="リソース使用状況" class="metric-grid">
<?php foreach ($cards as $card): $value = $card['percent']; $level = metric_level($value, $data['warning'], $data['critical']); ?>
<article class="metric-card <?= escape_html($level) ?>" data-metric="<?= escape_html($card['key']) ?>"><h2><?= escape_html($card['title']) ?></h2><p class="metric-value"><?= $level === 'unknown' ? '取得不可' : escape_html(number_format((float) $value, 1) . '%') ?></p>
<progress max="100" value="<?= $level === 'unknown' ? '0' : escape_html((string) $value) ?>" aria-label="<?= escape_html($card['title']) ?>使用率"<?= $level === 'unknown' ? ' hidden' : '' ?>></progress><p class="metric-label"<?= $level === 'unknown' ? ' hidden' : '' ?>><?= $level === 'critical' ? '危険：使用率が高くなっています' : ($level === 'warning' ? '注意：使用率が高くなっています' : '通常') ?></p>
<?php if ($card['key'] === 'disk'): ?><p class="muted">監視対象：<span id="disk-mount"><?= $metrics ? escape_html((string) $metrics['disk_mount']) : '未取得' ?></span></p><?php endif; ?>
<?php if ($card['details']): ?><dl><?php foreach ($card['details'] as $name => [$field, $amount]): ?><div><dt><?= escape_html($name) ?></dt><dd data-field="<?= escape_html($field) ?>"><?= escape_html(format_bytes($amount)) ?></dd></div><?php endforeach; ?></dl><?php endif; ?></article>
<?php endforeach; ?></section>
<section class="services-panel"><h2>サービスの状態</h2><p id="service-alert" class="alert"<?= is_stale($serviceTime, $data['stale_after']) ? '' : ' hidden' ?>>サービス状態が未取得か古くなっています。</p><div class="service-grid">
<?php foreach (['apache' => 'Apache', 'mysql' => 'MySQL'] as $key => $name): $status = $data['services']['services'][$key]['status'] ?? 'error'; ?><div class="service-row"><span><?= escape_html($name) ?></span><strong data-service="<?= escape_html($key) ?>" class="service-status <?= escape_html($status) ?>"><?= escape_html($labels[$status] ?? '取得失敗') ?></strong></div><?php endforeach; ?></div>
<p class="muted">サービス確認時刻：<span id="service-time"><?= $serviceTime ? escape_html((new DateTimeImmutable($serviceTime))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y/m/d H:i:s')) . '（日本時間）' : '未取得' ?></span></p></section>
<p class="muted">監視データ取得時刻：<span id="metric-time"><?= $metricTime ? escape_html((new DateTimeImmutable($metricTime))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y/m/d H:i:s')) . '（日本時間）' : '未取得' ?></span></p>
<section class="history-panel" aria-labelledby="history-title"><div class="history-heading"><div><h2 id="history-title">使用率の推移</h2><p class="muted">各期間の平均値を表示します。時刻は日本時間です。</p></div><label for="history-period">表示期間 <select id="history-period"><option value="1h">直近1時間</option><option value="24h">直近24時間</option><option value="7d">直近7日間</option></select></label></div>
<p id="history-message" class="muted" role="status">履歴を読み込んでいます。</p><div class="history-grid">
<article class="chart-card"><h3>CPU使用率</h3><canvas id="chart-cpu" aria-label="CPU使用率の履歴グラフ" role="img"></canvas></article>
<article class="chart-card"><h3>メモリ使用率</h3><canvas id="chart-memory" aria-label="メモリ使用率の履歴グラフ" role="img"></canvas></article>
<article class="chart-card"><h3>ディスク使用率</h3><canvas id="chart-disk" aria-label="ディスク使用率の履歴グラフ" role="img"></canvas></article>
</div><noscript>グラフを表示するにはJavaScriptを有効にしてください。</noscript></section>
<p class="muted">画面は5秒ごとに保存済みデータを確認します。監視データの収集は約30秒ごとです。</p><noscript>自動更新にはJavaScriptが必要です。</noscript><script src="/assets/dashboard.js" defer></script><script src="/assets/history.js" defer></script></main></body></html>
