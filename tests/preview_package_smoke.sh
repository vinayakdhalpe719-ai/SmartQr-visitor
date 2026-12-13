#!/usr/bin/env bash
# Run the built archive behind a disposable Apache/PHP image and database.
# The Apache image must have mod_rewrite, AllowOverride All and PDO MySQL.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
archive="$(realpath "${1:?Pass the runtime ZIP}")"
apache_image="${SMARTVISIT_APACHE_IMAGE:?Set the local PHP/Apache test image}"
database_image="${2:-mysql:8.4}"
case "$database_image" in mysql:8.4|mariadb:11.8) ;; *) exit 2 ;; esac
tag="smartvisit-preview-test-$(openssl rand -hex 6)"
web="$(mktemp -d)"
trap 'docker rm -f -v "$tag-app" "$tag-db" >/dev/null 2>&1 || true; docker network rm "$tag" >/dev/null 2>&1 || true; rm -rf "$web"' EXIT
unzip -tq "$archive"
unzip -q "$archive" -d "$web"
[[ -f "$web/.htaccess" && ! -e "$web/config/local.php" && ! -e "$web/tests" && ! -e "$web/database" && ! -e "$web/.git" ]]
chmod -R a+rX "$web"

export MYSQL_DATABASE=smartvisit_test MYSQL_USER=smartvisit_test
export MYSQL_PASSWORD="$(openssl rand -hex 24)" MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
docker network create "$tag" >/dev/null
docker run -d --name "$tag-db" --network "$tag" -p 127.0.0.1::3306 \
    -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE -e MYSQL_USER -e MYSQL_PASSWORD "$database_image" >/dev/null
mysql_root() {
    docker exec -i "$tag-db" sh -c '
        client=$(command -v mariadb || command -v mysql)
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$client" -h 127.0.0.1 -uroot "$@"
    ' sql "$@"
}
for _ in {1..90}; do
    if mysql_root -e 'SELECT 1' >/dev/null 2>&1; then break; fi
    sleep 1
done
mysql_root -N -e 'SELECT VERSION()'
sed -e 's/EXISTS smartvisit$/EXISTS smartvisit_test/' -e 's/^USE smartvisit;/USE smartvisit_test;/' database/schema.sql | mysql_root
export DB_HOST=127.0.0.1 DB_PORT="$(docker port "$tag-db" 3306/tcp | cut -d: -f2)"
export DB_NAME="$MYSQL_DATABASE" DB_USER="$MYSQL_USER" DB_PASSWORD="$MYSQL_PASSWORD"
export APP_PASS_CODE_KEY="$(openssl rand -hex 32)" PREVIEW_FIXTURE_PASSWORD="$(openssl rand -hex 24)"
"${PHP_BIN:-php}" scripts/migrate.php
printf '%s\n' "$PREVIEW_FIXTURE_PASSWORD" |
    "${PHP_BIN:-php}" scripts/create-admin.php preview-test@example.test 'Fictional Preview Test' administrator
# Materialize the host-shaped configuration only in the disposable extraction.
DB_HOST="$tag-db" DB_PORT=3306 "${PHP_BIN:-php}" -r '
    $settings = [];
    foreach (["DB_HOST","DB_PORT","DB_NAME","DB_USER","DB_PASSWORD","APP_PASS_CODE_KEY"] as $key) {
        $settings[$key] = getenv($key);
    }
    echo "<?php return " . var_export($settings, true) . ";", PHP_EOL;
' >"$web/config/local.php"
chmod 644 "$web/config/local.php"
docker run -d --name "$tag-app" --network "$tag" -p 127.0.0.1::80 \
    -v "$web:/var/www/html:ro" "$apache_image" >/dev/null
export PREVIEW_FIXTURE_PORT="$(docker port "$tag-app" 80/tcp | cut -d: -f2)"
for _ in {1..30}; do
    if curl -fsS "http://127.0.0.1:$PREVIEW_FIXTURE_PORT/" >/dev/null 2>&1; then break; fi
    sleep .5
done
PYTHONPATH=tests python3 - <<'PY'
import json
import os
from urllib.request import urlopen

from auth_integration import Client, request_status, require, sign_in
from operations_integration import register, scan

port = int(os.environ["PREVIEW_FIXTURE_PORT"])
guest, staff = Client(port), Client(port)
for path in ("/", "/privacy.php", "/assets/css/fonts.css", "/assets/css/style.css", "/assets/css/ticket.css",
             "/assets/js/pass.js", "/assets/js/staff-login.js", "/invitation.php", "/kiosk.php", "/assets/js/kiosk.js", "/staff-access.php", "/assets/js/staff-access.js", "/assets/fonts/space-grotesk.woff2", "/assets/js/vendor/jsQR.js"):
    with urlopen(f"http://127.0.0.1:{port}{path}", timeout=8) as asset:
        require(asset.status == 200 and asset.read(1), "Missing packaged route or asset")
for path in ("/.env", "/.git/HEAD", "/config/local.php", "/includes/auth.php", "/database/schema.sql",
             "/router.php", "/health.php", "/scripts/reset-staff-mfa.php", "/includes/mfa.php", "/tests/auth_integration.py", "/docs/v2/PHASE_4E.md"):
    request_status(guest, path, 403)
for path in ("/admin/scanner.php", "/admin/accounts.php", "/admin/profile.php",
             "/admin/organization.php", "/admin/departments.php", "/admin/visitor-operations.php", "/admin/overdue.php"):
    request_status(guest, path, 303)
reference, qr, _ = register(guest, "", "Fictional Packaged Visitor")
response, text = request_status(guest, "/pass.php", 200, {"credential": qr})
ticket = json.loads(text)
require("no-store" in response.getheader("Cache-Control") and response.getheader("Referrer-Policy") == "no-referrer",
        "Ticket privacy headers missing")
require("default-src 'self'" in response.getheader("Content-Security-Policy"), "CSP missing")
require(ticket["name"] == "Fictional Packaged Visitor" and ticket["status"] == "Pending approval", "Ticket mismatch")
request_status(guest, "/pass.php", 404, {"credential": ticket["manual"]["value"]})
sign_in(staff, "preview-test@example.test", os.environ["PREVIEW_FIXTURE_PASSWORD"])
for path in ("/admin/dashboard.php", "/admin/accounts.php", "/admin/profile.php",
             "/admin/organization.php", "/admin/departments.php", "/admin/visitor-operations.php", "/admin/overdue.php"):
    request_status(staff, path, 200)
_, review = scan(staff, ticket["manual"]["value"])
require("Confirm approval" in review, "Packaged manual scanner failed")
print("PASS packaged Apache access rules, local assets, PDO registration, protected pass, sign-in and scanner")
PY
