# AlmaLinux 10.2 仮想マシンへの配置・動作確認（STEP 10）

この手順は、作成済みの **AlmaLinux 10.2のテスト用VM** にSERVER MONITORを配置し、
VM内のブラウザーから確認するためのものです。本番VPSでは実行しないでください。
この手順書は準備済みですが、実際のVMでの実行結果はまだ確認できていません。

## 0. 始める前に

- コマンドはWindowsではなく **AlmaLinuxのVM内の端末** で実行します。
- VM内にブラウザーが必要です。設定例は `127.0.0.1:8081` 専用なので、ホストPCの
  ブラウザーからは開けません。VMにGUIがない場合は、設定を変更する前に相談してください。
- インターネットに公開しないでください。今回のHTTP通信は暗号化されません。
- 以下は新規のテスト環境を想定します。既存のMySQL・Apache・同名DB・ファイルがある
  場合は、上書き・削除せず先に内容を確認してください。
- MySQL・Apacheの停止テストは、他のアプリがそのVMを使っていないことを確認してから行います。

```bash
cat /etc/os-release
getenforce
df -h /
```

OSがAlmaLinux 10.2であること、ディスクに余裕があることを確認します。SELinuxは無効化せず、
現在の状態を控えてください。VMのメモリが約1GBの場合、MySQLなどを含む環境の起動後に
空きメモリも確認してください。

## 1. 必要なソフトを準備する

既存環境の場合、インストール前にパッケージ名・バージョン・競合を確認します。以下は
10系で利用できるパッケージの例です。利用可能なリポジトリによって名前が異なる場合は、
エラーを無視せずそこで止めてください。

```bash
sudo dnf info mysql8.4-server php php-mysqlnd httpd php-fpm cronie git
sudo dnf install mysql8.4-server php php-mysqlnd httpd php-fpm cronie git
php -v
php -m | grep -i pdo_mysql
sudo systemctl enable --now mysqld php-fpm crond
systemctl is-active mysqld php-fpm crond
```

`pdo_mysql` が表示され、3つのサービスが `active` であることを確認します。MySQLの初期
セキュリティ設定が未実施の場合は `sudo mysql_secure_installation` を対話的に実行します。
これはMySQLの設定を変更するため、既存DBがある場合は内容を確認してから実施してください。

## 2. コードを取得して配置する

作業用ディレクトリで、まだ `daifugo-club` が存在しないことを確認し、GitHubから取得します。

```bash
cd ~
ls -ld daifugo-club
```

`No such file or directory` と表示された場合だけ、次を実行します。すでに存在する場合は
上書きせず、既存フォルダーの状態を確認してください。

```bash
git clone https://github.com/howaitaaa1114/daifugo-club.git
ls ~/daifugo-club/server-monitor-test
ls -ld /var/www/server-monitor
```

`/var/www/server-monitor` が存在しない場合だけ、監視サイト部分をコピーします。既存の
配置がある場合は上書きしないでください。

```bash
sudo cp -a ~/daifugo-club/server-monitor-test /var/www/server-monitor
cd /var/www/server-monitor
ls public app scripts sql deploy
```

この配置先はApacheの公開範囲より広いプロジェクト全体です。Apacheに公開するのは、後で
指定する `/var/www/server-monitor/public` だけです。

## 3. MySQLのDBと専用ユーザーを作成する

以下は初回のみです。まずMySQL管理者でログインします。管理者の認証方法はVMの設定に
合わせてください。

```bash
mysql -u root -p
```

MySQLの `mysql>` 画面で、まず既存DBを調べます。

```sql
SHOW DATABASES LIKE 'server_monitor';
```

存在しないことを確認し、次を実行します。パスワードは自分で決めた強いものに置き換え、
他の人に送らないでください。SQLの入力履歴にも注意してください。

```sql
CREATE DATABASE server_monitor CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'server_monitor_app'@'localhost' IDENTIFIED BY '自分で決めた強いパスワード';
GRANT SELECT, INSERT, UPDATE, DELETE ON server_monitor.* TO 'server_monitor_app'@'localhost';
EXIT;
```

同じ名前のDBやユーザーが存在する場合は、この手順を続けずに確認してください。
続いて端末で、テーブルの設計をDB管理者として一度だけ読み込みます。

```bash
cd /var/www/server-monitor
mysql -u root -p server_monitor < sql/schema.sql
mysql -u root -p server_monitor -e 'SHOW TABLES;'
```

`admins`、`login_limits`、`server_metrics` が表示されればOKです。最新の `schema.sql`
には `login_limits` が含まれるので、新規作成では `sql/002_login_limits.sql` を実行しません。
以前のSTEP 1〜8のSQLで既に作成済みの場合は、READMEのSTEP 9の移行手順を参照してください。

## 4. DB接続情報を公開領域外に置く

まず以下が既に存在しないか確認します。存在する場合は上書きしないでください。

```bash
sudo ls -l /var/www/private/config/database.php
```

存在しない場合、設定ディレクトリとひな形を用意します。`apache` グループはVM内の
PHP-FPM実行ユーザーが属するグループと一致しているか確認してください。

```bash
sudo install -d -o root -g apache -m 750 /var/www/private /var/www/private/config
sudo install -o root -g apache -m 640 config.example.php /var/www/private/config/database.php
sudo vi /var/www/private/config/database.php
```

`'password' => ''` の空欄に、手順3で決めた**DB専用ユーザーのパスワード**を入力します。
これは次の手順で作るWeb管理者のパスワードとは別です。PHPの文字列構文に合わせ、`'` や
バックスラッシュを含む場合はエスケープしてください。パスワードはチャットに貼らないでください。

```bash
sudo -u apache php scripts/check_db.php
```

「接続成功」と出ればOKです。MySQLが動いていても認証できない場合、設定値、設定ファイルの
読み取り権限、PDOドライバー、MySQLユーザーの接続元を確認します。

## 5. 管理者を作り、監視情報を一度取得する

```bash
sudo -u apache php scripts/create_admin.php
```

画面の指示に従い、管理者IDとパスワードを入力します。パスワードは入力中に表示されません。
続いて、次のディレクトリが既に使われていないか確認します。

```bash
sudo ls -ld /var/lib/server-monitor /var/log/server-monitor
```

両方とも存在しない場合に作成し、確認用スクリプトと収集処理を実行します。

```bash
sudo install -d -o apache -g apache -m 750 /var/lib/server-monitor /var/log/server-monitor
php tests/monitoring.php
php tests/login_limit.php
sudo -u apache php scripts/check_metrics.php
sudo -u apache php scripts/collect_metrics.php
```

`check_metrics.php` ではCPU、メモリ、ディスクとサービス状態のJSONが表示されます。
Apacheがまだ起動していなければ停止状態になることがあります。取得失敗で `error` が
表示された場合は権限やサービス名を確認します。最後にDBへの保存を確認します。

```bash
mysql -u root -p server_monitor -e 'SELECT sampled_at, cpu_percent, memory_percent, disk_mount, disk_percent FROM server_metrics ORDER BY sampled_at DESC LIMIT 5;'
```

1行以上出れば保存できています。日時はUTCです。画面では日本時間に変換します。

## 6. 約30秒間隔の定期収集を設定する

既存の `/etc/cron.d/server-monitor` がないことを確認し、設定例のユーザー・パスを表示します。

```bash
sudo ls -l /etc/cron.d/server-monitor
cat deploy/cron.example
```

ファイルが存在せず、設定例の `/var/www/server-monitor`、`apache`、ログのパスが実際の
環境と一致している場合だけ配置します。既存ファイルがある場合は上書きせず内容を確認してください。

```bash
sudo install -o root -g root -m 644 deploy/cron.example /etc/cron.d/server-monitor
sudo systemctl status crond --no-pager
sudo tail -n 20 /var/log/server-monitor/collect.log
```

1分ほど待ってログとDBを再確認し、約30秒間隔で履歴が増えているか調べます。ログがまだ
ない場合はcronの起動時刻まで待ってから再確認してください。

## 7. ApacheからVM内限定で開く

まず、ポート8081が使われていないこと、既存設定を上書きしないことを確認します。

```bash
sudo ss -ltnp | grep ':8081'
sudo ls -l /etc/httpd/conf.d/server-monitor.conf
```

ポートが空いていて設定ファイルも存在しない場合に限り、次を実行します。PHP-FPMの実行
ユーザーが `apache` であることも、VMの設定で確認してください。

```bash
sudo install -o root -g root -m 644 deploy/apache-local.conf.example /etc/httpd/conf.d/server-monitor.conf
sudo apachectl configtest
```

`Syntax OK` の場合だけ、Apacheを起動します。すでに稼働中の場合は、起動後に設定を読み
直します。

```bash
sudo systemctl enable --now httpd
sudo systemctl reload httpd
systemctl is-active httpd php-fpm
```

VM内のブラウザーで **http://127.0.0.1:8081/** を開きます。これは管理画面専用の
ローカルテストで、ホストPCや外部には公開されません。

起動や接続に失敗した場合は `sudo journalctl -u httpd -n 50 --no-pager` と
`sudo tail -n 50 /var/log/httpd/server-monitor-error.log` を確認します。SELinuxが有効な
場合、8081のポートラベル、DB接続、設定ファイルと状態ファイルのラベル・権限によっては
拒否されます。SELinuxは無効化せず、`sudo ausearch -m AVC -ts recent` などで原因を確認
してください。`apachectl configtest` の成功だけでは実際のアクセス成功は保証されません。

## 8. ログイン・画面・APIを確認する

1. 未ログインで `http://127.0.0.1:8081/dashboard.php` を開き、ログイン画面へ移動する。
2. 手順5で作ったID・パスワードでログインする。
3. CPU、メモリ、ディスク、Apache、MySQL、取得日時が表示されることを確認する。
4. ダッシュボードを開いたまま、約30秒後の収集後に画面が更新されることを確認する。
5. 履歴グラフの期間を1時間・24時間・7日間に切り替える。最初は貯まった分だけ表示されます。
   7日分を確認するには、実際にその期間のデータを蓄積する必要があります。
6. ログアウト後、再び管理画面を開くとログイン画面に戻ることを確認する。

未ログイン状態で次を実行し、両方 `401` であることを確認します。

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8081/api/metrics.php
curl -s -o /dev/null -w '%{http_code}\n' 'http://127.0.0.1:8081/api/history.php?period=1h'
```

ログイン試行制限も確認する場合は、間違ったパスワードを5回入力した後、6回目が制限される
ことを確認します。**制限中は正しいパスワードでも同じ接続元から15分間ログインできません**。
他のテストを先に終えてから行うことをおすすめします。

## 9. 変化・停止のテスト（テスト用VMだけ）

各テスト前にVMの空き容量・メモリを確認し、無理な負荷をかけないでください。特にメモリ約1GBの
VMでは負荷を小さくし、必要ならテストを中止します。画面上の値が変化するまで最大で次の収集と
画面更新の時間を待ちます。

- CPU：別のVM内端末で `timeout 120s sha256sum /dev/zero > /dev/null` を実行し、使用率の
  変化を確認します。途中で止めるにはCtrl+Cです。
- メモリ：Python 3が利用可能なら、別端末で `python3 -c 'import time; x=bytearray(32*1024*1024); time.sleep(90)'`
  を実行し、終了前後の変化を確認します。32 MiBでも余裕がなければ実行しないでください。
- ディスク：`/var/tmp` が監視対象と同じファイルシステムで、32 MiB以上の余裕があることを
  確認してから、以下を**同じ端末で順に**実行します。`mktemp` が作った新しいファイルだけを
  対象とします。削除時は表示されるパスを確認し、確認に `y` と答えた場合だけ削除します。
  `/var/tmp` が別のファイルシステムの場合は監視値に反映されません。

  ```bash
  monitor_test_file=$(mktemp /var/tmp/server-monitor-test.XXXXXX)
  printf 'テスト対象: %s\n' "$monitor_test_file"
  dd if=/dev/zero of="$monitor_test_file" bs=1M count=32 status=progress
  # 収集と画面更新を待ち、表示を確認した後に実行する
  ls -l -- "$monitor_test_file"
  rm -i -- "$monitor_test_file"
  ```

  初めの `mktemp` が失敗した場合やパスが空の場合は、後続を実行しないでください。
  小さな変化なので、容量の丸め表示では使用率が変わらない場合があります。
- MySQL：ログイン状態を維持し、別端末で `sudo systemctl stop mysqld`。収集後、画面にDBエラーと
  MySQL停止状態が表示されるか確認します。**新しいログインとDB保存はできません**。確認後すぐに
  `sudo systemctl start mysqld` を実行し、再び収集・表示できるか確認します。
- Apache：`sudo systemctl stop httpd` 中はWeb画面が使えません。別端末の
  `systemctl is-active httpd` と収集結果で停止を確認し、すぐに `sudo systemctl start httpd` で
  戻します。起動後にサービス表示を確認します。

監視対象サービスの停止はそのサービスを使う他の処理にも影響します。必ずテスト専用VMで行って
ください。エラーや想定外の画面が出たら、パスワード・DB接続情報を隠したうえで、止まった手順と
表示内容を共有してください。

## 本番VPSに移す前に

VM用のApache設定はHTTP・localhost限定です。本番にはそのまま使いません。有効なHTTPS、
管理者のアクセス制限、強固な認証、監視ログとDBのバックアップ・保存期間・ローテーション、
SELinuxの適切な設定、運用・復旧手順を別途確認してください。実機テストの結果を反映した後で
移行します。
