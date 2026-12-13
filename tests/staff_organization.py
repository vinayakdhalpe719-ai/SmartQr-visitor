"""Batch B cross-role checks invoked by the disposable operations suite."""

from base64 import b64decode
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import re
import secrets

from auth_integration import Client, csrf, database, request_status, require, sign_in

ACCOUNTS = "/admin/accounts.php"
DIRECTORY = "/admin/departments.php"
ORGANIZATION = "/admin/organization.php"
SCANNER = "/admin/scanner.php"
PROFILE = "/admin/profile.php"
ACCESS = "/staff-access.php"


def submit(client, route, status, **data):
    _, page = request_status(client, route, 200)
    return request_status(client, route, status, dict(data, csrf=csrf(page)))


def invitation(admin, email, role="security_guard", **overrides):
    values = dict(action="invite", email=email, role=role, name="Fictional Batch Staff")
    _, page = submit(admin, ACCOUNTS, 200, **(values | overrides))
    token = re.search(r"/staff-access.php#([a-f0-9]{64})", page).group(1)
    _, listing = request_status(admin, ACCOUNTS, 200)
    require(token not in listing, "Invitation token reappeared in the account list")
    require(database("$q=$db->prepare('SELECT LENGTH(token_hash) FROM staff_invitations WHERE token_hash=?');"
                     "$q->execute([hash(\"sha256\",$argv[1],true)]);echo $q->fetchColumn();", token) == "32",
            "Invitation digest missing")
    return token


def redeem(client, token, password, **extra):
    _, page = request_status(client, ACCESS, 200)
    require(token not in page, "Public invitation shell reflected token")
    response, body = client.request(ACCESS, dict(extra, csrf=csrf(page), token=token, password=password))
    require(token not in body and password not in body, "Redemption exposed a credential")
    return response.status


def exercise_batch_b(port, other_port, admin, admin_email, password):
    email = "batch-guard@example.test"
    token = invitation(admin, email)
    replacement = invitation(admin, email)
    require(redeem(Client(port), token, password) == 422, "A replaced invitation remained active")
    request_status(Client(port), ACCESS, 403, {"token": replacement, "password": password})
    with ThreadPoolExecutor(max_workers=2) as pool:
        attempts = list(pool.map(lambda p: redeem(Client(p), replacement, password,
                                                  role="administrator", email="tamper@example.test"),
                                 (port, other_port)))
    require(sorted(attempts) == [200, 422], "Concurrent redemption failed single-use protection")
    guard, guard_other = Client(port), Client(other_port)
    require(sign_in(guard, email, password)[0].getheader("Location") == "scanner.php", "Assigned role was changed")
    sign_in(guard_other, email, password)
    for route in (ACCOUNTS, ORGANIZATION, DIRECTORY, "/admin/reports.php"):
        request_status(guard, route, 403)
    sign_in(Client(port), "tamper@example.test", password, 401)
    submit(admin, ACCOUNTS, 422, action="invite", email=email, name="Duplicate", role="security_guard")
    submit(admin, ACCOUNTS, 422, action="invite", email="invalid-role@example.test", name="Wrong role", role="owner")
    _, listing = request_status(admin, ACCOUNTS, 200)
    require("Accepted" in listing and "Revoked" in listing, "Invitation states missing")

    expired = invitation(admin, "expired-batch@example.test")
    database("$s=$db->prepare('UPDATE staff_invitations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE email=?');"
             "$s->execute([$argv[1]]);", "expired-batch@example.test")
    require(redeem(Client(port), expired, password) == 422, "Expired link was accepted")
    cancelled = invitation(admin, "revoke-batch@example.test")
    revoked_id = database("$q=$db->prepare('SELECT id FROM staff_invitations WHERE email=?');"
                          "$q->execute([$argv[1]]);echo $q->fetchColumn();", "revoke-batch@example.test")
    submit(admin, ACCOUNTS, 303, action="revoke_invite", id=revoked_id)
    require(redeem(Client(port), cancelled, password) == 422, "Revoked link was accepted")

    id_ = database("$q=$db->prepare('SELECT id FROM admins WHERE email=?');"
                   "$q->execute([$argv[1]]);echo $q->fetchColumn();", email)
    next_password = secrets.token_urlsafe(24)
    submit(guard, PROFILE, 422, current="incorrect", password=next_password)
    submit(guard, PROFILE, 303, current=password, password=next_password)
    request_status(guard_other, SCANNER, 303)
    sign_in(guard, email, next_password)
    sign_in(guard_other, email, next_password)
    _, reset_page = submit(admin, ACCOUNTS, 200, action="reset_invite", id=id_)
    reset_token = re.search(r"/staff-access.php#([0-9a-f]{64})", reset_page).group(1)
    require(redeem(Client(port), reset_token, password) == 200, "Reset redemption failed")
    require(redeem(Client(port), reset_token, password) == 422, "Reset replay succeeded")
    request_status(guard_other, SCANNER, 303)
    sign_in(guard_other, email, next_password, 401)
    sign_in(guard, email, password)
    submit(admin, ACCOUNTS, 303, action="update", id=id_, role="administrator", active="1", name="Updated Staff")
    request_status(guard, ACCOUNTS, 303)
    sign_in(guard, email, password)
    request_status(guard, ACCOUNTS, 200)
    submit(admin, ACCOUNTS, 303, action="revoke_sessions", id=id_)
    request_status(guard, ACCOUNTS, 303)
    # Seed only this isolated invitation bucket to exercise the HTTP limit deterministically.
    database("require 'includes/operations.php';operationQuery($db,'INSERT INTO login_rate_limits (client_key,attempts,expires_at)"
             " VALUES (?,30,UNIX_TIMESTAMP()+60) ON DUPLICATE KEY UPDATE attempts=30,expires_at=UNIX_TIMESTAMP()+60',"
             "[hash('sha256','staff-invitation:'.inet_pton('127.0.0.1'),true)]);")
    require(redeem(Client(port), "f" * 64, password) == 429, "Invitation rate limiting missing")
    print("PASS assignment, actor authorization, invitation state and races, password change/reset and session revocation")

    request_status(admin, ORGANIZATION, 403, {"name": "CSRF"})
    submit(admin, ORGANIZATION, 303, name="Fictional Central Library", facility="North Desk",
           reception="Reception extension 42", privacy_contact="privacy@example.test", instructions="Have your pass ready.",
           approval_policy="automatic")
    submit(admin, DIRECTORY, 303, kind="department", id="", active="1", name="Reference")
    department = database("echo $db->query(\"SELECT id FROM departments WHERE name='Reference'\")->fetchColumn();")
    submit(admin, DIRECTORY, 303, kind="host", id="", active="1", name="Fictional Host", department_id=department)
    host = database("echo $db->query(\"SELECT id FROM hosts WHERE name='Fictional Host'\")->fetchColumn();")
    visitor = Client(port)
    _, form = request_status(visitor, "/register.php", 200)
    require("Fictional Central Library" in form and "Fictional Host" in form, "Public directory or branding missing")
    values = dict(csrf=csrf(form), name="Fictional Batch Visitor", purpose="Meeting", host="Forged host")
    request_status(visitor, "/register.php", 422, dict(values, submission=secrets.token_hex(16)))
    response, _ = request_status(visitor, "/register.php", 303, dict(
        values, submission=secrets.token_hex(16), directory_target=f"h:{host}"))
    qr = response.getheader("Location").split("#")[1]
    _, metadata = request_status(visitor, "/pass.php", 200, {"credential": qr})
    require(json.loads(metadata)["host"] == "Fictional Host · Reference" and json.loads(metadata)["status"] == "Approved",
            "Directory snapshot or configured approval policy was ignored")
    submit(admin, DIRECTORY, 303, kind="host", id=host, active="0", name="Renamed Host", department_id=department)
    request_status(visitor, "/register.php", 422, dict(
        values, submission=secrets.token_hex(16), directory_target=f"h:{host}"))
    require(json.loads(request_status(visitor, "/pass.php", 200, {"credential": qr})[1])["host"]
            == "Fictional Host · Reference", "Directory edits changed a historical visit")
    require("privacy@example.test" in request_status(visitor, "/privacy.php", 200)[1], "Privacy contact missing")
    if os.environ.get("SMARTVISIT_BROWSER") == "1":
        check_batch_b_layouts(port, admin_email, password, qr, replacement)
    print("PASS organization persistence, directory validation, configured approval and immutable host descriptions")


def check_batch_b_layouts(port, email, password, qr, invitation_token):
    from playwright.sync_api import sync_playwright

    base = f"http://127.0.0.1:{port}"
    screenshots = os.environ.get("SMARTVISIT_BATCH_B_SCREENSHOTS")
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path=os.environ.get("CHROMIUM_BIN", "/usr/bin/chromium"))
        page = browser.new_page()
        page.goto(base + "/admin/login.php")
        page.get_by_label("Email").fill(email)
        page.get_by_label("Password").fill(password)
        page.get_by_role("button", name="Sign in").click()
        page.wait_for_url("**/admin/dashboard.php")
        page.goto(base + ORGANIZATION)
        page.locator('input[type=file]').set_input_files({
            "name": "invalid.png", "mimeType": "image/png", "buffer": b"not an image",
        })
        page.get_by_role("button", name="Save settings").click()
        page.get_by_text("Upload a PNG or JPEG", exact=False).wait_for()
        page.get_by_label("Organization name").fill("Fictional Central Library")
        page.locator('input[type=file]').set_input_files({
            "name": "test-logo.png", "mimeType": "image/png",
            "buffer": b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+lm2sAAAAASUVORK5CYII="),
        })
        page.get_by_role("button", name="Save settings").click()
        page.wait_for_url("**/organization.php?updated=1")
        page.goto(base + "/register.php")
        require(page.locator(".registration-intro .organization-identity img").count() == 1, "Validated logo missing")
        page.goto(base + ACCESS + "#" + invitation_token)
        require(page.evaluate("location.hash === ''") and page.locator("[data-invitation-token]").input_value() == invitation_token,
                "Invitation fragment was not removed from the address")
        require(page.evaluate("token => !JSON.stringify(localStorage).includes(token) && !JSON.stringify(sessionStorage).includes(token)", invitation_token),
                "Invitation was persisted in browser storage")
        routes = {"staff": ACCOUNTS, "organization": ORGANIZATION, "departments": DIRECTORY,
                  "account-settings": PROFILE, "registration": "/register.php", "pass": f"/pass.php#{qr}",
                  "invitation": ACCESS}
        for width in (320, 390, 768, 1440):
            page.set_viewport_size({"width": width, "height": 900})
            for name, route in routes.items():
                require(page.goto(base + route).ok, "New layout route failed to load")
                if name == "pass":
                    page.locator(".ticket-qr img").wait_for()
                require(page.evaluate("document.documentElement.scrollWidth <= innerWidth"), f"{name} overflows at {width}")
                if screenshots and width in (390, 1440):
                    page.screenshot(path=str(Path(screenshots) / f"{name}-{width}.png"), full_page=True,
                                    mask=[page.locator(".ticket-qr img")], mask_color="#d9ccba")
        browser.close()
    print("PASS 28 new mobile, tablet and desktop browser layouts")
