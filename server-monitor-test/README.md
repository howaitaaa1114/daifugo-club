# SERVER MONITOR テスト版

AlmaLinux 上の仮想マシンで動作確認する管理者専用のサーバー監視サイトです。
大富豪アプリやゲームプラットフォームとは連携しません。

現在は **STEP 2（PDO接続）まで** です。ログイン、監視、グラフ、cronによる
収集などはまだ実装していません。

## 作成済みファイル

| ファイル | 役割 |
| --- | --- |
| `sql/schema.sql` | 管理者と監視履歴のテーブル定義 |
| `config.example.php` | DB接続先、監視対象と警告値の設定ひな形 |
| `app/db.php` | 非公開設定を読み込みPDOでMySQLに接続 |
| `scripts/check_db.php` | 接続と2つのテーブルを確認するCLI |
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
DB・専用ユーザーの作成手順は以下を使用してください。テーブル作成には専用ユーザー
ではなく初期設定用の管理者を使います。

## STEP 2：仮想マシンでのDB初期設定と接続確認

以下は新規のテスト用AlmaLinux 10系VMを想定しています。既存のDBやユーザーがある
環境では名前・権限を確認し、既存の設定を上書きしないでください。MySQLのパッケージ名
は有効なリポジトリで `dnf info mysql8.4-server` などを使い確認してください。

```bash
sudo dnf install mysql8.4-server php php-mysqlnd
sudo systemctl enable --now mysqld
php -m | grep -i pdo_mysql
sudo mysql_secure_installation
```

MySQL管理者でログインし（例: `mysql -u root -p`）、次のSQLを実行します。
`自分で決めた強いパスワード` は専用ユーザー用に置き換えてください。パスワードは
共有・Gitへの登録をしないでください。SQL入力履歴が残る環境では履歴の取り扱いにも
注意してください。アプリ自身はrootを使いません。

```sql
CREATE DATABASE server_monitor CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'server_monitor_app'@'localhost' IDENTIFIED BY '自分で決めた強いパスワード';
GRANT SELECT, INSERT, UPDATE, DELETE ON server_monitor.* TO 'server_monitor_app'@'localhost';
```

MySQLを終了し、プロジェクトの `server-monitor-test` ディレクトリで以下を実行します。
MySQL管理者の認証方法はVMの設定に合わせてください。

```bash
mysql -u root -p server_monitor < sql/schema.sql
sudo install -d -o root -g apache -m 750 /var/www/private /var/www/private/config
sudo install -o root -g apache -m 640 config.example.php /var/www/private/config/database.php
sudo vi /var/www/private/config/database.php
```

設定ファイルの `password` を先ほど設定した値に変更します。PHP文字列の構文として
正しく記述し、特殊文字を含む場合は適切にエスケープしてください。`user` は専用ユーザー、
`host` は `127.0.0.1` のままにします。MySQLのアカウントの接続元の照合は環境により
異なるため、認証できない場合はMySQLのホスト設定を確認してください。`apache` グループは
Webサーバーの実行ユーザーが設定を読み取るための例です。実際のPHP-FPM実行ユーザーと
グループを確認し、それに合わせてください。設定ファイルはDocumentRoot内に置きません。

```bash
sudo php scripts/check_db.php
sudo -u apache php scripts/check_db.php
```

両方で「接続成功」と表示されることを確認します。失敗時は `php -m`、MySQLの状態、
設定ファイルのアクセス権、専用ユーザーの接続元とパスワードを確認します。表示される
エラーには接続情報の詳細を含めません。ApacheやPHP-FPMからの実際の接続、SELinux設定、
ログインと画面は後のSTEPで確認します。スキーマを再実行すると既存テーブルのエラーに
なるため、既存データを削除せずに状態を確認してください。
