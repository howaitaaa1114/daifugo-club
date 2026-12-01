# SERVER MONITOR テスト版

AlmaLinux 上の仮想マシンで動作確認する管理者専用のサーバー監視サイトです。
大富豪アプリやゲームプラットフォームとは連携しません。

仮想マシンへの配置と一連の動作確認は [VM_SETUP.md](VM_SETUP.md) を参照してください。

現在は **STEP 9（セキュリティ対策・Apache設定例）まで** です。仮想マシンでの実際の
動作確認はまだできていません。インターネットに公開せず、信頼できる仮想マシン内で検証してください。

## 作成済みファイル

| ファイル | 役割 |
| --- | --- |
| `sql/schema.sql` | 管理者と監視履歴のテーブル定義 |
| `config.example.php` | DB接続先、監視対象と警告値の設定ひな形 |
| `app/db.php` | 非公開設定を読み込みPDOでMySQLに接続 |
| `scripts/check_db.php` | 接続と2つのテーブルを確認するCLI |
| `app/auth.php` | セッション、CSRFと未認証アクセスの制御 |
| `public/` | ログイン、ログアウト、仮の管理画面とCSS |
| `scripts/create_admin.php` | 対話型の管理者アカウント作成CLI |
| `app/monitoring.php` | LinuxのCPU・メモリ・ディスク・サービス情報の取得 |
| `scripts/check_metrics.php` | 監視情報を表示するCLI。DBへの保存はしない |
| `tests/monitoring.php` | CPUやメモリの計算・無効値の検査 |
| `app/metrics_store.php` | 取得値の検証とMySQLへの保存 |
| `scripts/collect_metrics.php` | 定期収集と重複起動の防止 |
| `deploy/cron.example` | 30秒間隔で収集するcron設定例 |
| `tests/metrics_store.php` | 保存処理と不正データの検査 |
| `app/dashboard.php` | 最新監視値とサービス状態の読み込み・表示用処理 |
| `app/service_snapshot.php` | サービス状態の非公開ファイルへの保存・読込 |
| `tests/dashboard.php` | 表示の基準値とサービス状態の読み書きテスト |
| `app/history.php` | 履歴期間の検証と集計クエリ |
| `public/api/history.php` | 認証済みユーザー向けの履歴取得API |
| `public/assets/history.js` | 外部サービスに依存しないグラフ描画 |
| `tests/history.php` | 履歴期間と無効な指定のテスト |
| `public/api/metrics.php` | 認証済みユーザー向けの最新値・サービス状態取得API |
| `public/assets/dashboard.js` | 画面を再読み込みせず最新値を更新 |
| `app/login_limit.php` | DBを用いた接続元ごとのログイン試行制限 |
| `sql/002_login_limits.sql` | 既存DBに制限用テーブルを追加するSQL |
| `scripts/prune_login_limits.php` | 期限を過ぎた制限記録を整理 |
| `deploy/apache-local.conf.example` | 仮想マシン内限定のApache設定例 |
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
`password_hash` には `password_hash()` の結果を保存します。`login_limits` は接続元単位の
試行回数を保持します。IPアドレスはハッシュで保存しますが、匿名化を保証するものではありません。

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
MySQL 8.0 以降のテスト用DBがある場合は、DB管理者でそのDBを選択した上で
`mysql -u root -p server_monitor < sql/schema.sql` を実行し、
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

## STEP 3：管理者アカウントとログインの確認

STEP 2の設定とDB接続を完了した後、Linuxの対話型端末で実行します。
`apache` が設定ファイルを読めるようSTEP 2で設定している場合の例です。

```bash
sudo -u apache php scripts/create_admin.php
```

管理者IDとパスワードを画面に従って入力します。パスワードは表示されず、ハッシュ化
してDBに保存します。IDは英数字・`_`・`.`・`-` の64文字以内で、大文字小文字を区別
します。パスワードは12〜72バイトです。同じIDを二重登録することはできません。

Apacheの設定は後のSTEPで整備するため、今はVM内だけで確認できます。VMの端末で
次のコマンドを実行し、VM内のブラウザーで `http://127.0.0.1:8080/` を開きます。
このPHP内蔵サーバーは一時的なテスト専用です。終了はCtrl+Cです。

```bash
sudo -u apache php -S 127.0.0.1:8080 -t public
```

1. 未ログインで `/dashboard.php` を開き、ログイン画面へ移動することを確認する。
2. 間違ったIDまたはパスワードでログインできないことを確認する。
3. 作成したIDでログインして管理者ページが開くことを確認する。
4. ログアウト後、再び `/dashboard.php` を開くとログイン画面に戻ることを確認する。

ログイン成功時はセッションIDを再生成し、ログアウトはCSRFトークン付きPOSTのみを
受け付けます。HTTPSではセッションCookieにSecure属性が付きます。Apache/PHP-FPM、
HTTPSとSELinuxはSTEP 9も参照してください。

## STEP 4：監視情報の取得確認

STEP 2で作った `/var/www/private/config/database.php` の `monitor` 設定を使用します。
`disk_path` は監視対象のディレクトリを一つ指定します（初期値は `/`）。仮想
ファイルシステムを全列挙しないため、選択したパス上のファイルシステムのみを測定します。
容量はバイトで、PHPの `disk_free_space()` が報告する空き容量から使用量を算出するため、
予約領域を含むファイルシステムでは `df` の使用量と一致しない場合があります。

VMで次を実行します。設定を読み取れるユーザーで実行してください。

```bash
php tests/monitoring.php
sudo -u apache php scripts/check_metrics.php
```

CPUは `/proc/stat` を約0.25秒間隔で2回読み差分を算出します。メモリは `/proc/meminfo`
の総量・利用可能量・空き・バッファ・キャッシュを読みます。サービスは `systemctl show`
で `httpd.service` と `mysqld.service` を確認し、`running`、`stopped`、`unknown`、
`error` を返します。サービスが存在しない場合や取得に失敗した場合は `error` で、
停止中とは区別します。サービス停止・再起動は管理者がVMで実行してください。
読み取りにroot権限は付与せず、実行ユーザーとSELinuxの制約は実機で確認します。

画面アクセスでは取得を行いません。このCLIは表示・診断用であり、DBへ保存しません。
CPU・メモリ・ディスクの取得に失敗した場合は数値を出さず、終了コード1を返します。
サービス取得に失敗した場合は該当サービスを `error` として表示し、終了コード1を返します。
30秒ごとの保存は次のSTEP 5の手順を参照してください。

## STEP 5：監視履歴の収集と保存

STEP 2のDB・スキーマ・設定ファイルとSTEP 4の取得確認を終えてから実行します。
例はプロジェクトを `/var/www/server-monitor` に配置し、PHP-FPMと収集を `apache`
ユーザーで実行する場合です。実際のパス・ユーザーが違う場合は例を編集してください。
設定の `runtime_dir` と `log_dir` の初期値も以下に合わせています。

```bash
cd /var/www/server-monitor
sudo install -d -o apache -g apache -m 750 /var/lib/server-monitor /var/log/server-monitor
php tests/monitoring.php
php tests/metrics_store.php
sudo -u apache php scripts/collect_metrics.php
```

`metrics_store.php` のテストはPHPの `pdo_sqlite` 拡張が必要です。これはテスト用で、
実際の保存先はMySQLです。直接収集の成功後、MySQL管理者で次を確認します。

```sql
SELECT sampled_at, cpu_percent, memory_percent, disk_mount, disk_percent
FROM server_metrics ORDER BY sampled_at DESC LIMIT 5;
```

実際の定期収集を有効にするには、`cronie` の導入とサービス稼働を確認し、
`deploy/cron.example` の実行ユーザー、実行ファイルのパス、ログのパスを確認した上で、
`/etc/cron.d/server-monitor` に配置します。既存ファイルがないことを確認してから
`sudo install -o root -g root -m 644 deploy/cron.example /etc/cron.d/server-monitor` を実行します。

```bash
sudo dnf install cronie
sudo systemctl enable --now crond
sudo tail -f /var/log/server-monitor/collect.log
```

cronは毎分0秒と、30秒待った後に収集を起動します。排他ロックにより先行処理中は
後続を見送ります。収集する各数値が不正な場合やMySQLに接続できない場合は履歴を
追加せず、ログに失敗を記録します。MySQL停止中の履歴は保存できないため、その時間帯は
グラフに欠損が生じます。ログは増え続けるため運用時はlogrotate等で管理してください。

サービス状態はMySQLとは別に `runtime_dir/services.json` に保存します。状態の取得に
失敗したときは、数値が正常なら数値だけDBへ保存し、ログに警告を残します。Apache停止中は
画面にアクセスできず、MySQL停止中はDBへの保存に失敗します。既にログインしている場合は
MySQL停止中もサービスの直近の状態を画面で確認できますが、新しいログインはできません。

SELinuxが有効なVMで実行ユーザーの設定ファイル・runtime・ログへのアクセス権を確認し、
拒否が出たら監査ログから必要な設定を調べてください。SELinuxを無効化する手順は不要です。

## STEP 6：ダッシュボードの確認

STEP 2〜5の設定後、収集を少なくとも1回成功させ、STEP 3と同じ方法でログインします。
CPU・メモリ・ディスクの最新値と使用率、サービス状態、取得日時が表示されます。
使用率は設定の `warning_percent` 以上で注意、`critical_percent` 以上で危険として表示し、
取得日時が `stale_after_seconds` を超えると古いデータとして警告します。

```bash
php tests/dashboard.php
sudo -u apache php scripts/collect_metrics.php
sudo -u apache php -S 127.0.0.1:8080 -t public
```

VM内ブラウザーでログインし、数値やサービスの状態を確認します。MySQLを停止する場合は、
ログインしたままVM内で行い、収集処理を実行してから再読み込みしてください。状態ファイルが
読み取れない場合や、未取得・古い場合は画面に警告します。確認後はMySQLを再起動します。
Apacheが停止している間はブラウザーから画面を表示できません。実際のApacheでのテストは
Apache構成のSTEP以降で行ってください。

画面はSTEP 8のAjaxにより自動更新されます。

## STEP 7：履歴グラフの確認

STEP 5のcronでデータが貯まった後、ログインしたダッシュボードの「使用率の推移」で
1時間・24時間・7日間を切り替えます。CPU・メモリ・ディスクはそれぞれ別のグラフです。
描画用に1時間は30秒、24時間は5分、7日間は30分の区間ごとの平均にまとめます。
時間帯にデータがなければグラフを途切れさせます。集計した点がない場合はその旨を表示し、
履歴が不足しているときに仮の数値を表示しません。時刻は日本時間です。

```bash
php tests/history.php
```

ログアウトして `/api/history.php?period=1h` にアクセスすると401になり、履歴は取得できません。
ログイン中でも想定外の期間は400になります。MySQL停止中は取得失敗を表示します。
APIは保存されたデータを読み取るだけで、新たな監視収集は行いません。

## STEP 8：自動更新の確認

管理者でログインしてダッシュボードを開きます。画面は保存済みの最新値とサービス状態を
約5秒ごとに取得し、履歴グラフは約30秒ごとに取得します。監視値そのものの収集はcronの
約30秒間隔であり、ブラウザーを開くことで収集を実行しません。通信が遅い場合は重複を避け、
前回の処理が終わってから次の待機に入るため間隔が延びる場合があります。

1. CPUに負荷をかけ、次の収集後に画面を再読み込みせず数値やグラフが更新されることを確認する。
2. MySQL停止時にDB接続エラーが出て、既にログインしていればサービス状態が表示されることを確認する。
3. ログアウト後に `/api/metrics.php` と `/api/history.php` を直接開き、401になることを確認する。
4. 通信断・セッション終了時、古い表示を最新と誤認しないよう警告が表示されることを確認する。

使用するVMでの動作確認が必要です。Apache停止時は画面自体を取得できなくなります。

## STEP 9：セキュリティとApacheの仮想マシン用設定

### 既存DBへの追加

すでにSTEP 1〜8の古い `schema.sql` を実行したDBには、管理者権限で次のSQLを**一度だけ**
実行してください。既存の `admins`・`server_metrics` は削除しません。まだDBを作っていない
場合は、最新の `schema.sql` に含まれているため、この追加SQLを実行する必要はありません。
すでに `login_limits` が存在する場合は、上書きせず `SHOW CREATE TABLE login_limits;` で
構造を確認してください。

```bash
mysql -u root -p server_monitor < sql/002_login_limits.sql
```

`server_monitor_app` にSTEP 2のSELECT・INSERT・UPDATE・DELETE権限が必要です。
テーブル追加前やDB停止時、ログインは安全側に失敗します。`config.example.php` の
`security` で試行回数と制限秒数を調整できます。既存の設定ファイルに `security` が
ない場合は、5回・900秒を使います。CSRFが正しいPOSTのログイン試行を接続元IPごとに
制限し、成功時にそのIPの記録を消します。上限に達すると期間満了まで429を返します。
IP単位の制限なので同じ回線の利用者には共有され、分散攻撃を完全に防ぐものではありません。
`X-Forwarded-For` 等は信用しないため、リバースプロキシを使う場合は接続元を正しく扱う
信頼境界の設定が別途必要です。`deploy/cron.example` は1時間ごとに24時間を超えた
古い制限記録を最大1000件ずつ削除します。既にcronを設定している場合は、既存ファイルを
確認し、この行を追加してください。

### ApacheのVM内限定設定

以下は `/var/www/server-monitor` に本プロジェクトを置いた場合の例です。`8081` が空いている
ことと既存のApache設定を確認してください。`Listen 127.0.0.1:8081` と `Require local` により
この例はVM内からのみ接続でき、LANには公開されません。PHP-FPMの実行ユーザーが `apache`
であるか確認し、DB設定ファイルとサービス状態ファイルを必要な範囲で読めるようにします。

```bash
sudo dnf install httpd php-fpm php-mysqlnd
sudo systemctl enable --now php-fpm
sudo install -o root -g root -m 644 deploy/apache-local.conf.example /etc/httpd/conf.d/server-monitor.conf
sudo apachectl configtest
sudo systemctl enable --now httpd
```

すでにhttpdが動いている場合、`configtest` が成功してから `sudo systemctl reload httpd`
を行います。VM内ブラウザーで `http://127.0.0.1:8081/` を開いてください。設定例の
DocumentRootは `public/` のみで、`app/`、`scripts/`、DB設定を公開しません。PHPの公開エラー
表示は無効にし、エラーログへのアクセスは管理者に限定してください。

### SELinux・通信

SELinuxを有効にしたまま `getenforce`、`ls -Z /var/www/private/config/database.php`、
`ls -Z /var/lib/server-monitor/services.json`、監査ログを確認してください。ファイルのUnix権限が
正しくてもSELinuxで拒否されることがあります。必要なラベルやDB接続の許可は環境に合わせて
設定し、`httpd_can_network_connect_db` の変更も影響範囲を確認してから行ってください。
Apacheが8081で起動できない場合も、ポートの使用状況とSELinuxの `http_port_t` 設定を確認し、
必要に応じて管理者がポリシーを調整してください。`apachectl configtest` の成功だけでは
SELinuxによる起動・アクセス拒否がないことまでは確認できません。
この設定例はHTTPであり、VM外や本番への公開には使えません。本番移行時は有効なHTTPS、
管理者アクセスの制限、バックアップ、ログの保護・ローテーションを別途整えてください。
HTTPS終端のないHTTPではSecure Cookieは付かず、パスワードが暗号化されません。

### 確認

```bash
php tests/login_limit.php
sudo apachectl configtest
```

仮想マシン上で誤ったパスワードを5回入力すると、次の試行が制限されます。制限中は正しい
パスワードでも待機が必要です。同一IPで他の利用者も影響を受けるため、テスト環境でのみ
実行してください。15分後に再試行できます。ログアウト後の画面・APIへの未認証アクセス、
CSRFなしのログアウトが拒否されることも確認します。Apache・MySQL・SELinuxと複数プロセスでの
制限動作はSTEP 10で実環境を使って確認します。
