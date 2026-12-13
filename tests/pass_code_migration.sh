#!/usr/bin/env bash
# Verify fresh and populated upgrades on a disposable MySQL container.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
image="${1:-mysql:8.4}"
case "$image" in mysql:8.4|mariadb:11.8) ;; *) exit 2 ;; esac
container="smartvisit-pass-migration-$(openssl rand -hex 6)"
export MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
export MYSQL_USER=smartvisit_migration_test
export MYSQL_PASSWORD="$(openssl rand -hex 24)"
trap 'docker rm -f -v "$container" >/dev/null 2>&1 || true' EXIT
docker run -d --name "$container" -p 127.0.0.1::3306 \
    -e MYSQL_ROOT_PASSWORD -e MYSQL_USER -e MYSQL_PASSWORD -e MYSQL_DATABASE=smartvisit_test "$image" >/dev/null
mysql_test() {
    docker exec -i "$container" sh -c '
        client=$(command -v mariadb || command -v mysql)
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$client" -h 127.0.0.1 -uroot -BN "$@"
    ' sql "$@"
}
for _ in {1..90}; do
    if mysql_test -e 'SELECT 1' >/dev/null 2>&1; then break; fi
    sleep 1
done
mysql_test -e 'SELECT VERSION()'
export DB_HOST=127.0.0.1 DB_PORT="$(docker port "$container" 3306/tcp | cut -d: -f2)"
export DB_USER="$MYSQL_USER" DB_PASSWORD="$MYSQL_PASSWORD" DB_NAME=smartvisit_test
php_bin="${PHP_BIN:-php}"
use_test_database() {
    sed -e 's/EXISTS smartvisit$/EXISTS smartvisit_test/' -e 's/^USE smartvisit;/USE smartvisit_test;/'
}
verify_structure() {
    local unique_keys expiry_index foreign_key
    unique_keys="$(mysql_test "$DB_NAME" -e "SELECT COUNT(*) FROM information_schema.statistics
        WHERE table_schema=DATABASE() AND table_name='visit_pass_codes' AND non_unique=0
        AND column_name IN ('code_digest','visit_id')")"
    expiry_index="$(mysql_test "$DB_NAME" -e "SELECT COUNT(*) FROM information_schema.statistics
        WHERE table_schema=DATABASE() AND table_name='visit_pass_codes' AND column_name='expires_at'")"
    foreign_key="$(mysql_test "$DB_NAME" -e "SELECT COUNT(*) FROM information_schema.key_column_usage
        WHERE table_schema=DATABASE() AND table_name='visit_pass_codes'
        AND column_name='visit_id' AND referenced_table_name='visits' AND referenced_column_name='id'")"
    [[ "$unique_keys $expiry_index $foreign_key" == '2 1 1' ]]
    "$php_bin" scripts/check-db.php
    local constraint_result
    constraint_result="$("$php_bin" -r '
        require "config/database.php";
        try {
            connectDatabase()->exec("INSERT INTO visit_pass_codes VALUES (UNHEX(REPEAT(CHAR(48),64)), 0,
                UNHEX(REPEAT(CHAR(48),72)), UTC_TIMESTAMP())");
        } catch (PDOException $error) {
            echo $error->errorInfo[1] ?? "";
        }')"
    [[ "$constraint_result" == 1452 ]]
}
snapshot() {
    mysql_test "$DB_NAME" <<'SQL'
SET time_zone = '+00:00';
SELECT id, display_name, email, password_hash, role, is_active, created_at FROM admins ORDER BY id;
SELECT id, full_name, organization, email, created_at, updated_at FROM visitors ORDER BY id;
SELECT id, visitor_id, host_name, purpose, visit_date, status, checked_in_at, checked_out_at,
       created_at, HEX(qr_token_hash), qr_expires_at, approved_at, qr_revoked_at, reference_code
FROM visits ORDER BY id;
SELECT * FROM activity_logs ORDER BY id;
SQL
}
use_test_database < database/schema.sql | mysql_test
"$php_bin" scripts/migrate.php
"$php_bin" scripts/migrate.php
verify_structure
echo 'PASS fresh schema and migration rerun'
for baseline in d15333f c1c150c 61f1b7f 03e5c9e 122792e; do
    mysql_test -e 'DROP DATABASE smartvisit_test'
    git show "$baseline:database/schema.sql" | use_test_database | mysql_test
    git show "$baseline:database/seed.sql" | use_test_database | mysql_test
    for migration in 003_authentication.sql 004_operations.sql; do
        git show "$baseline:database/migrations/$migration" | mysql_test "$DB_NAME"
    done
    printf '%s\n' "$(openssl rand -hex 24)" |
        "$php_bin" scripts/create-admin.php migration-test@example.test 'Fictional Migration Account' administrator
    mysql_test "$DB_NAME" -e "UPDATE visits SET qr_token_hash=UNHEX(SHA2('disposable QR fixture',256)),
        qr_expires_at='2030-01-02 01:00:00', approved_at='2026-06-15 10:00:00' WHERE id=1"
    before="$(snapshot)"
    "$php_bin" scripts/migrate.php
    "$php_bin" scripts/migrate.php
    verify_structure
    [[ "$before" == "$(snapshot)" ]]
    [[ "$(mysql_test "$DB_NAME" -e 'SELECT COUNT(*) FROM visit_pass_codes')" == 0 ]]
    echo "PASS populated $baseline upgrade and rerun with staff, visitors, visit history, timestamps and QR digest preserved"
done
