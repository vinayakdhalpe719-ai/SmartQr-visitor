# SmartVisit

SmartVisit is an IWT project for visitor registration and staff-controlled check-in. It uses HTML, CSS, vanilla JavaScript, PHP 8.2+, PDO and MySQL 8.4. An approval keeps a visit pending until reception verifies the pass and confirms arrival.

## Run locally

Install Git, PHP 8.2+ with `pdo_mysql`, and MySQL 8.4 LTS. Clone the repository after the source branch is published, or unpack the source ZIP and use the extracted project directory.

```sh
git clone https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system.git
cd smart-qr-visitor-system
php --ri pdo_mysql
```

For a fresh database, import the baseline as a MySQL administrator. The optional seed uses fictional names and historical visits. An existing database only needs the migration runner.

```sh
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql  # optional, once on a fresh database
```

The PHP migration runner uses the `DB_*` variables documented below. Temporarily set them for a dedicated MySQL migration account with schema privileges. If WSL root uses socket authentication, use a dedicated password-based migration account or apply the pending SQL files as root through the MySQL client. Apply `003_authentication.sql` before `004_operations.sql`. The PHP runner skips both when already applied.

```sh
php scripts/migrate.php
```

### Database configuration

Set variables in the same shell that runs PHP. PHP reads the process environment. The empty password in [.env.example](.env.example) is a reference value. Store secrets outside the project directory. Create a runtime MySQL account and save its generated password securely.

```sql
CREATE USER 'smartvisit_app'@'localhost' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, INSERT, UPDATE ON smartvisit.admins TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.visitors TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.visits TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT ON smartvisit.activity_logs TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON smartvisit.visit_pass_codes TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON smartvisit.login_rate_limits TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.organization_settings TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.departments TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.hosts TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.staff_invitations TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON smartvisit.returning_devices TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.recurring_credentials TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT ON smartvisit.visitor_groups TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.visitor_invitations TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON smartvisit.staff_mfa TO 'smartvisit_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON smartvisit.staff_mfa_recovery TO 'smartvisit_app'@'localhost';
```

Use the host component appropriate to the MySQL client's connection. For the local Bash workflow:

```bash
export DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=smartvisit DB_USER=smartvisit_app
export APP_BASE_URL=http://127.0.0.1:3000
read -rsp 'MySQL app password: ' DB_PASSWORD
printf '\n'
export DB_PASSWORD
php scripts/check-db.php
```

Create both roles using separate strong passwords. Passwords are read through standard input with a hidden prompt.

```bash
read -rsp 'Administrator password: ' staff_password
printf '\n'
printf '%s\n' "$staff_password" | php scripts/create-admin.php admin@example.test 'Initial Administrator' administrator
unset staff_password

read -rsp 'Security guard password: ' staff_password
printf '\n'
printf '%s\n' "$staff_password" | php scripts/create-admin.php guard@example.test 'Security Guard' security_guard
unset staff_password
```

Start with the allowlisted router. Open `http://127.0.0.1:3000/` on the **same computer**. Staff sign in at `/admin/login.php`.

```bash
bash scripts/setup-dev.sh
bash scripts/start-dev.sh
bash scripts/health-check.sh
bash scripts/stop-dev.sh  # when finished
```

For a foreground server use `php -S 127.0.0.1:3000 router.php`. Keep the router argument in all development launches.

### WSL Ubuntu

Install `git`, `php-cli`, `php-mysql`, and `mysql-server` using `sudo apt update` and `sudo apt install git php-cli php-mysql mysql-server`. When the distribution offers an older MySQL series, select 8.4 LTS from the official MySQL APT repository first. Run `sudo service mysql start`. With socket-authenticated root, run `sudo mysql < database/schema.sql`. The Bash workflow above works from the WSL shell. Windows typically forwards WSL loopback port 3000 to the Windows browser. Confirm with `curl -I http://127.0.0.1:3000/` on WSL and Windows.

### Windows PowerShell

Install MySQL Community Server 8.4, start its Windows service, and put the MySQL `bin` directory on PATH. Install the PHP Windows CLI and enable `extension=pdo_mysql` with `extension_dir="ext"` in the loaded `php.ini`. Use `php --ini` and `php --ri pdo_mysql` to verify. Open `mysql -u root -p` and enter `SOURCE C:/dev/smart-qr-visitor-system/database/schema.sql` using the actual checkout directory. Use `USE smartvisit;` then `SOURCE` for each pending migration in order, or use the PHP runner with the migration account.

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'smartvisit'
$env:DB_USER = 'smartvisit_app'
$env:APP_BASE_URL = 'http://127.0.0.1:3000'
$db = Read-Host 'MySQL app password' -AsSecureString
$env:DB_PASSWORD = [System.Net.NetworkCredential]::new('', $db).Password
Remove-Variable db

$p = Read-Host 'Administrator password' -AsSecureString
[System.Net.NetworkCredential]::new('', $p).Password | php scripts/create-admin.php admin@example.test 'Initial Administrator' administrator
Remove-Variable p
$p = Read-Host 'Security guard password' -AsSecureString
[System.Net.NetworkCredential]::new('', $p).Password | php scripts/create-admin.php guard@example.test 'Security Guard' security_guard
Remove-Variable p

php scripts/check-db.php
php -S 127.0.0.1:3000 router.php
```

Open `http://127.0.0.1:3000/`. Use Ctrl+C to stop the foreground server.

### Codex Cloud

Use `bash scripts/install-cloud-php.sh` for the default Debian workspace. Use the resulting `/workspace/scratch/smartvisit-php/php` for PHP commands if the system CLI is absent. Restart the existing `smartvisit-mysql` container with `docker start smartvisit-mysql` if stopped. For a new private development container:

```bash
umask 077
mkdir -p /workspace/scratch/smartvisit-mysql
db_env=/workspace/scratch/smartvisit-mysql/container.env
if [[ ! -e "$db_env" ]]; then
    {
        printf 'MYSQL_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)"
        printf 'MYSQL_DATABASE=smartvisit\nMYSQL_USER=smartvisit_app\n'
        printf 'MYSQL_PASSWORD=%s\n' "$(openssl rand -hex 24)"
    } > "$db_env"
fi
docker run --name smartvisit-mysql --env-file "$db_env" -p 127.0.0.1:3306:3306 -d mysql:8.4
```

Wait for MySQL to accept TCP connections. In a new database only, import `database/schema.sql` using `docker exec -i smartvisit-mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot' < database/schema.sql`.

```bash
source /workspace/scratch/smartvisit-mysql/container.env
export DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=smartvisit
export DB_USER="$MYSQL_USER" DB_PASSWORD="$MYSQL_PASSWORD"
unset MYSQL_ROOT_PASSWORD MYSQL_PASSWORD MYSQL_DATABASE MYSQL_USER
bash scripts/setup-dev.sh --migrate
```

That command assumes the local development container's schema privileges. Use a separate migration account in production. With a Codex HTTP preview configured for port 3000, set `APP_BASE_URL` to the exact preview URL shown by Codex. Then run `DEV_HOST=0.0.0.0 AUTH_COOKIE_SECURE=1 bash scripts/start-dev.sh` and `bash scripts/health-check.sh`. Open the preview through Codex as the environment owner. A Codex owner preview is private. Visitors outside that account need a deployment with a URL they can reach.

### Operational notes

- Show the pass at reception. Its token is in the URL fragment so it is omitted from normal server request logs. The token is private and the pass expires at the end of its scheduled visit date in UTC.
- The scanner asks for the camera only after the staff member starts it. Remote camera access normally requires HTTPS. Localhost works for browser testing. Use manual entry if access is denied.
- Set `AUTH_IDLE_SECONDS`, `AUTH_LOGIN_LIMIT` and `AUTH_LOGIN_WINDOW_SECONDS` as needed. Rate limits use the connection address, with a default of 10 submissions per 900 seconds. Configure trusted server real-IP handling behind a shared proxy.
- Set an organizational retention period before collecting real data. Establish a reviewed archive or purge process and contact point. This project has no automatic data purge.
- Use [deployment notes](deploy/README.md) for Apache, production HTTPS, backup and restore, and optional Azure architecture.

## Tests

Create an empty test database named `smartvisit_test` or `smartvisit_test_<suffix>` with its own test account. Apply the same baseline to the test database by replacing the two `smartvisit` database-name statements. Run migrations with the test database selected. The operation suite checks that the database is empty before it creates and cleans up its fixtures.

```bash
sed -e 's/EXISTS smartvisit$/EXISTS smartvisit_test/' -e 's/^USE smartvisit;/USE smartvisit_test;/' database/schema.sql | mysql -u root -p
export DB_NAME=smartvisit_test
php scripts/migrate.php
find . -name '*.php' -print0 | xargs -0 -n1 php -l
python3 tests/auth_integration.py
python3 tests/operations_integration.py
```

Export the test credential variables first. Set `PHP_BIN` to an alternate PHP executable if needed. With Python Playwright and Chromium installed, run `SMARTVISIT_BROWSER=1 python3 tests/operations_integration.py`. Set `CHROMIUM_BIN` to the Chromium executable when it differs from `/usr/bin/chromium`. See the [test report](docs/TEST_REPORT.md) for observed results and [submission](submission/) for academic deliverables.

## Production visitor operations

See [Batch C smart visitor operations](docs/production/BATCH_C_SMART_VISITOR_OPERATIONS.md) for migration 008, the reception and reporting workflows, and the shared-hosting deployment procedure.

## Staff MFA

Apply migration 009 and provision a private `AUTH_MFA_KEY` before enabling MFA. Use the staged enrollment, operator recovery and InfinityFree checklist in the [Batch D security and deployment guide](docs/production/BATCH_D_SECURITY_READINESS.md).
