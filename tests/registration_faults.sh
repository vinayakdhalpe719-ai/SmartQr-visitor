#!/usr/bin/env bash
# Fault-injection checks against an isolated, temporary SQL container.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
image="${1:-mysql:8.4}"
case "$image" in mysql:8.4|mariadb:10.11|mariadb:11.8) ;; *) exit 2 ;; esac
container="smartvisit-registration-$(openssl rand -hex 6)"
export MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)" MYSQL_PASSWORD="$(openssl rand -hex 24)"
export MYSQL_DATABASE=smartvisit_test MYSQL_USER=smartvisit_test FAULT_DB_PASSWORD="$(openssl rand -hex 24)"
trap 'docker rm -f -v "$container" >/dev/null 2>&1 || true' EXIT
docker run -d --name "$container" -p 127.0.0.1::3306 \
    -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE -e MYSQL_USER -e MYSQL_PASSWORD "$image" >/dev/null
mysql_root() {
    docker exec -i "$container" sh -c '
        client=$(command -v mariadb || command -v mysql)
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$client" --protocol=TCP -h127.0.0.1 -uroot "$@"
    ' sql "$@"
}
for _ in {1..90}; do
    if mysql_root -e 'SELECT 1' >/dev/null 2>&1; then break; fi
    sleep 1
done
mysql_root -N -e 'SELECT VERSION()'
sed -e 's/EXISTS smartvisit$/EXISTS smartvisit_test/' -e 's/^USE smartvisit;/USE smartvisit_test;/' database/schema.sql | mysql_root
export DB_HOST=127.0.0.1 DB_PORT="$(docker port "$container" 3306/tcp | cut -d: -f2)"
export DB_NAME="$MYSQL_DATABASE" DB_USER="$MYSQL_USER" DB_PASSWORD="$MYSQL_PASSWORD"
"${PHP_BIN:-php}" scripts/migrate.php
mysql_root <<SQL
CREATE USER 'smartvisit_fault'@'%' IDENTIFIED BY '$FAULT_DB_PASSWORD';
GRANT SELECT ON smartvisit_test.* TO 'smartvisit_fault'@'%';
GRANT INSERT ON smartvisit_test.visitors TO 'smartvisit_fault'@'%';
GRANT INSERT ON smartvisit_test.visits TO 'smartvisit_fault'@'%';
GRANT INSERT, DELETE ON smartvisit_test.visit_pass_codes TO 'smartvisit_fault'@'%';
SQL
python3 -u tests/registration_failures.py
