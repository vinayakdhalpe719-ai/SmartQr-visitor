"""Exercise staff MFA with fictional fixtures on a disposable database."""

from base64 import b32decode
import hashlib
import hmac
import os
from pathlib import Path
import re
import secrets
import subprocess
import tempfile
import time

from auth_integration import Client, LOGIN, PHP, ROOT, create_account, csrf, database, require, request_status, server, sign_in
from operations_integration import available_port


def code_for(key, timestamp):
    digest = hmac.new(b32decode(key), (timestamp // 30).to_bytes(8, "big"), hashlib.sha1).digest()
    offset = digest[-1] & 15
    return f"{(int.from_bytes(digest[offset:offset + 4], 'big') & 0x7fffffff) % 1000000:06d}"


def challenge(client):
    return request_status(client, LOGIN, 200)[1]


def post_code(client, page, code, status):
    return request_status(client, LOGIN, status, {"stage": "mfa", "csrf": csrf(page), "code": code})


def screenshots(port, email, password):
    output = os.environ.get("SMARTVISIT_MFA_SCREENSHOTS")
    if not output:
        return
    from playwright.sync_api import sync_playwright

    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path=os.environ.get("CHROMIUM_BIN", "/usr/bin/chromium"))
        page = browser.new_page()
        page.goto(f"http://127.0.0.1:{port}{LOGIN}")
        page.get_by_label("Email").fill(email)
        page.get_by_label("Password").fill(password)
        page.get_by_role("button", name="Sign in").click()
        page.get_by_role("heading", name="Verify your sign-in").wait_for()
        for width in (320, 390, 768, 1440):
            page.set_viewport_size({"width": width, "height": 900})
            require(page.evaluate("document.documentElement.scrollWidth <= innerWidth"), f"Verification layout overflows at {width}px")
            page.get_by_label("Verification code").focus()
            page.keyboard.press("Tab")
            require(page.get_by_role("button", name="Verify", exact=True).evaluate("el => el === document.activeElement"),
                    "Verification form keyboard order failed")
            if width in (390, 1440):
                page.screenshot(path=str(Path(output) / f"mfa-{width}.png"), full_page=True)
        browser.close()
    print("PASS MFA Chromium keyboard navigation and four viewport widths")


def main():
    require(re.fullmatch(r"smartvisit_test(?:_[a-z0-9]+)?", os.environ.get("DB_NAME", "")),
            "Use a disposable SmartVisit test database")
    outcome = subprocess.check_output([PHP, "-r",
        "require 'includes/mfa.php'; echo staffMfaStep('12345678901234567890', '287082', -1, 59);"], cwd=ROOT, text=True)
    require(outcome == "1", "RFC 6238 SHA-1 test vector failed")
    email = "mfa-guard@example.test"
    admin_email = "mfa-admin@example.test"
    password, replacement = secrets.token_urlsafe(26), secrets.token_urlsafe(26)
    key = secrets.token_hex(32)
    create_account(email, "Fictional MFA Guard", "security_guard", password)
    create_account(admin_email, "Fictional MFA Administrator", "administrator", password)
    port = available_port()
    options = dict(AUTH_MFA_REQUIRED="1", AUTH_MFA_KEY=key, AUTH_MFA_ACCOUNT_LIMIT="6",
                   AUTH_MFA_PEER_LIMIT="30", AUTH_IDLE_SECONDS="120", AUTH_LOGIN_LIMIT="100")
    with tempfile.TemporaryDirectory() as sessions, server(port, sessions, **options):
        admin, guard = Client(port), Client(port)
        sign_in(admin, admin_email, password)
        request_status(admin, "/admin/accounts.php", 303)
        old = request_status(guard, LOGIN, 200)[1]
        anonymous_cookie = guard.cookie
        _, _ = request_status(guard, LOGIN, 303, {"csrf": csrf(old), "email": email, "password": password})
        require(guard.cookie != anonymous_cookie, "Password step did not rotate the anonymous session")
        pending_cookie = guard.cookie
        request_status(guard, "/admin/scanner.php", 303)
        request_status(Client(port), LOGIN, 403, {"stage": "mfa", "code": "123456"})
        response, form = request_status(guard, LOGIN, 200)
        require("no-store" in response.getheader("Cache-Control"), "Enrollment is cacheable")
        setup = re.search(r"<code>([A-Z2-7]{32})</code>", form).group(1)
        request_status(guard, LOGIN, 403, {"stage": "mfa", "csrf": "wrong", "code": "123456"})
        post_code(guard, form, "invalid", 401)
        now = int(time.time())
        accepted_code = code_for(setup, now)
        _, issued = post_code(guard, form, accepted_code, 200)
        codes = re.findall(r"<code>([0-9A-F]{5}(?:-[0-9A-F]{5}){3})</code>", issued)
        require(len(set(codes)) == 8 and guard.cookie != pending_cookie, "Recovery issuance or session rotation failed")
        request_status(Client(port, pending_cookie), "/admin/scanner.php", 303)
        request_status(guard, "/admin/scanner.php", 200)
        request_status(guard, "/admin/accounts.php", 403)
        request_status(guard, "/admin/reports.php", 403)
        require(codes[0] not in request_status(guard, "/admin/profile.php", 200)[1], "Recovery codes persisted in output")
        require(database("echo $db->query('SELECT LENGTH(sealed_secret) FROM staff_mfa')->fetchColumn();") == "48", "Unexpected sealed secret size")

        screenshots(port, email, password)
        another = Client(port)
        sign_in(another, email, password)
        page = challenge(another)
        post_code(another, page, accepted_code, 401)
        response, _ = post_code(another, page, codes[0], 303)
        require(response.getheader("Location") == "scanner.php", "Recovery did not preserve guard destination")
        stolen = Client(port)
        sign_in(stolen, email, password)
        page = challenge(stolen)
        post_code(stolen, page, codes[0], 401)
        post_code(stolen, page, "invalid", 401)
        response, _ = post_code(stolen, page, codes[1], 429)
        require(int(response.getheader("Retry-After")) > 0, "Missing MFA retry boundary")
        request_status(stolen, "/admin/dashboard.php", 303)

        reset = subprocess.run([PHP, "scripts/reset-staff-mfa.php", email], input=replacement + "\n",
                               cwd=ROOT, text=True, capture_output=True)
        require(reset.returncode == 0, "Operator recovery failed: " + reset.stderr)
        request_status(guard, "/admin/scanner.php", 303)
        request_status(another, "/admin/scanner.php", 303)
        sign_in(Client(port), email, password, status=401)
        reenroll = Client(port)
        sign_in(reenroll, email, replacement)
        page = challenge(reenroll)
        require(setup not in page and "setup key" in page, "Reset didn't force new enrollment")
        _, kiosk = request_status(reenroll, "/kiosk.php", 200)
        request_status(reenroll, "/kiosk.php", 403, {"action": "start_kiosk"})
        request_status(reenroll, "/kiosk.php", 303, {"action": "start_kiosk", "csrf": csrf(kiosk)})
        require("setup key" not in challenge(reenroll), "Kiosk preserved a staff challenge")
        rows = database("echo $db->query('SELECT COUNT(*) FROM staff_mfa_recovery')->fetchColumn();")
        require(rows == "0", "Operator reset retained recovery codes")
        admin_form = challenge(admin)
        admin_setup = re.search(r"<code>([A-Z2-7]{32})</code>", admin_form).group(1)
        post_code(admin, admin_form, code_for(admin_setup, int(time.time())), 200)
        request_status(admin, "/admin/accounts.php", 200)
        request_status(admin, "/admin/reports.php", 200)
        require("auth mfa operator reset" in request_status(admin, "/admin/activity.php", 200)[1],
                "Operator reset was not audited")

        peer_port = available_port()
        with server(peer_port, sessions, **(options | {"AUTH_MFA_PEER_LIMIT": "1"})):
            limited = Client(peer_port)
            sign_in(limited, admin_email, password)
            post_code(limited, challenge(limited), "invalid", 429)
    print("PASS RFC TOTP, MFA access gate, CSRF, replay, recovery, rate limiting, role boundaries and operator reset")


if __name__ == "__main__":
    main()
