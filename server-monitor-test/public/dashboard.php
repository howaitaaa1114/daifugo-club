<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/auth.php';
require_login();
?><!doctype html>
<html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ダッシュボード | SERVER MONITOR</title><link rel="stylesheet" href="/assets/style.css"></head>
<body><main class="panel"><p class="eyebrow">SERVER MONITOR</p><h1>管理者ページ</h1><p class="muted">ログインしました。監視機能は次のSTEP以降で追加します。</p><form action="/logout.php" method="post"><input type="hidden" name="csrf" value="<?= escape_html(csrf_token()) ?>"><button type="submit">ログアウト</button></form></main></body></html>
