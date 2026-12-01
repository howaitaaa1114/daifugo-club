# SERVER MONITOR テスト版

AlmaLinux 上の仮想マシンで動作確認する管理者専用のサーバー監視サイトです。
大富豪アプリやゲームプラットフォームとは連携しません。

現在は **STEP 1（ディレクトリ構成とDB設計）のみ** です。ログイン、PDO接続、
監視、グラフ、cronによる収集などはまだ実装していません。

## 作成済みファイル

| ファイル | 役割 |
| --- | --- |
| `sql/schema.sql` | 管理者と監視履歴のテーブル定義 |
| `config.example.php` | DB接続先、監視対象と警告値の設定ひな形 |
| `.gitignore` | ローカル設定や実行時データの誤登録を防ぐ設定 |
| `README.md` | 構成と動作確認方法 |

## 今後の予定構成

```text
server-monitor-test/
├── public/           ApacheのDocumentRoot（画面・認証済みAPI・CSS・JS）
├── app/              認証、PDO接続、監視などの非公開処理
├── scripts/          収集と管理者作成用CLI
├── sql/schema.sql    DB定義
├── config.example.php
└── README.md
```

DBの接続情報を含む実際の設定は公開領域の外、例えば
`/var/www/private/config/database.php` に配置します。Apacheが公開するのは
`public/` のみです。ディレクトリは機能実装時に作成します。

## DB設計

`admins.username` はASCIIの大文字小文字を区別する一意の管理者IDです。対応する
`password_hash` には後のSTEPで `password_hash()` の結果を保存します。

`server_metrics` は有効な監視結果を1行ずつ追加し、`sampled_at` にUTCで記録します。
容量はバイト、使用率は0〜100のパーセントです。メモリ使用量は `MemTotal -
MemAvailable` として扱い、ディスク使用率は指定したファイルシステムの取得値を使う
予定です。初回のCPU差分が未計測の場合や必要な値の取得失敗時には、正常な履歴として
保存しません。履歴取得は日時のインデックスを使用します。

監視値はCLIから約30秒ごとに収集し、画面は保存済みの状態を5秒ごとに確認する
設計です。画面の確認間隔と収集間隔は異なります。履歴の保存期間や集計方法、
DB停止時の状態表示は後のSTEPで設計・実装します。

## STEP 1 の確認方法

ファイル構成と `sql/schema.sql`、`config.example.php` を確認してください。
MySQL 8.0 以降のテスト用DBがある場合は、専用ユーザーでそのDBを選択した上で
`mysql -u server_monitor_app -p server_monitor < sql/schema.sql` を実行し、
`SHOW TABLES;` と `SHOW CREATE TABLE server_metrics;` で確認できます。
このSQLはテーブルを新規作成するため、既存のテーブルがあるDBには実行しないでください。
DB・専用ユーザーの作成手順と権限設定はSTEP 2で整備します。
