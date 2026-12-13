# SmartVisit installation guide

Use the included project source and [root README](../README.md) for exact Bash, Windows PowerShell, Ubuntu WSL and Codex Cloud commands.

1. Install PHP 8.2+ with PDO MySQL, MySQL 8.4 LTS and Git or a ZIP extractor.
2. Open the project root. Run `php --ri pdo_mysql`.
3. Start MySQL and import `database/schema.sql` on a fresh installation. Load the fictional seed only if wanted.
4. Export database settings for a migration account. Run `php scripts/migrate.php`. Existing databases require only missing migrations. Use the runtime account for the rest of the guide.
5. Export `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASSWORD`. Keep actual passwords outside source and the web document tree. Run `php scripts/check-db.php`.
6. Create administrator and guard accounts with `scripts/create-admin.php`, passing each password on standard input from a hidden prompt. Refer to the README for exact role commands on both shell types.
7. Start `php -S 127.0.0.1:3000 router.php` from the project root. Open `http://127.0.0.1:3000/` on that computer. Use `/admin/login.php` for staff. On Bash, the setup, start, health and stop wrappers offer the same workflow.
8. In Codex Cloud, use the authenticated port 3000 preview after binding PHP to `0.0.0.0`. Set the entrance QR URL and secure cookie configuration before starting it. For other audiences, use your own HTTPS deployment.

Production Apache, TLS, private database and backup instructions are in [deployment notes](../deploy/README.md).
