# Deploy SmartVisit

GitHub Pages serves static files. SmartVisit needs a PHP process and a private MySQL service.

## Apache and MySQL

1. Install Apache 2.4, PHP 8.2+ with PDO MySQL, and MySQL 8.4 LTS. Enable PHP handling in Apache through PHP-FPM or the distribution PHP module. Enable Apache SSL and headers modules.
2. Copy source to a read-only application directory. Adapt [the virtual host example](apache-vhost.conf) to the site's domain, filesystem paths and certificate. Keep PHP error display off, use a private writeable session directory, inspect `apachectl configtest`, and verify that every listed internal URL returns a denial.
3. Run the baseline on a fresh database, then use the migration account and `php scripts/migrate.php`. Use a dedicated runtime account without DDL privileges. Set `APP_BASE_URL` to the canonical HTTPS URL and `AUTH_COOKIE_SECURE=1`. Inject secrets through the service manager or PHP-FPM pool from a protected environment source outside the web root. Restart PHP workers after changing them.
4. Restrict MySQL to loopback or the application's private network. For a remote service set `DB_SSL_CA` to the provider CA certificate and use the matching DNS name. Require encrypted transport on the MySQL account/server. Keep port 3306 off the public network.
5. Run the connection check and request `/health.php`. Verify sign-in, internal-path protection, and camera access using the deployed HTTPS hostname. Print the entrance QR only after verifying the URL on a device in the intended audience.

The Apache example needs environment-specific PHP handler, certificate, host and database permissions. It is a configuration template. The development router was exercised in this workspace.

## Backup and restore

Use an authorized account and a protected directory. Backups can contain visitor names, account hashes and historical metadata. Encrypt and limit access.

```sh
umask 077
mysqldump --single-transaction --no-tablespaces -u backup_operator -p --databases smartvisit > /secure/backups/smartvisit.sql
```

To exercise recovery, import into an isolated MySQL instance. The dump selects the `smartvisit` database, so do not point this command at the live server during a drill.

```sh
mysql -h isolated-restore-host -u restore_operator -p < /secure/backups/smartvisit.sql
```

Set `DB_HOST` to that instance and check the restored schema and row counts. Restore to production only within an authorized maintenance plan.

## Optional Azure architecture

An Azure Linux VM can run Apache and PHP-FPM. Place Azure Database for MySQL Flexible Server on private connectivity in the same virtual network. Permit only the app subnet to reach MySQL. Expose HTTPS through the web server or a managed ingress. Use NSGs, private DNS, TLS for database connections and secret injection from a protected service configuration. Configure backups, monitoring, and operator-managed retention. This is an architecture option and was not provisioned.

For shared hosting, see the [InfinityFree deployment checklist](INFINITYFREE.md).
