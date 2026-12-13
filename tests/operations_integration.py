"""Exercise live operations with an empty, isolated MySQL test database."""

from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone
from zoneinfo import ZoneInfo
import os
import json
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tempfile
from urllib.parse import quote

from auth_integration import (
    Client, PHP, TEST_PASS_CODE_KEY, create_account, csrf, database, request_status, require, server, sign_in,
)

TODAY = datetime.now(ZoneInfo("Asia/Kolkata")).date().isoformat()
VISITORS = "/admin/visitors.php"
SCANNER = "/admin/scanner.php"
ACCOUNTS = "/admin/accounts.php"
REPORTS = "/admin/reports.php"


def available_port():
    with socket.socket() as probe:
        probe.bind(("127.0.0.1", 0))
        return probe.getsockname()[1]


def register(client, email, name="Fictional Visitor", route="/register.php"):
    _, document = request_status(client, route, 200)
    submission = re.search(r'name="submission" value="([^"]+)"', document).group(1)
    data = dict(csrf=csrf(document), submission=submission, name=name, company="Example Studio",
                email=email, host="Example Host", purpose="Meeting")
    response, _ = request_status(client, route, 303, data)
    location = response.getheader("Location")
    reference, token = re.search(r"ref=([A-F0-9]{16})#([a-f0-9]{64})$", location).groups()
    return reference, token, data


def visit_id(reference):
    return database(
        "$s=$db->prepare('SELECT id FROM visits WHERE reference_code=?');"
        "$s->execute([$argv[1]]);echo $s->fetchColumn();", reference,
    )


def command(client, reference, action, status=303):
    route = f"/admin/visit.php?id={visit_id(reference)}"
    _, page = request_status(client, route, 200)
    return request_status(client, route, status, {"csrf": csrf(page), "action": action})


def scan(client, token, action="verify", status=200):
    _, page = request_status(client, SCANNER, 200)
    if action == "verify":
        return request_status(client, SCANNER, status, {"csrf": csrf(page), "code": token, "action": action})
    return request_status(client, SCANNER, status, confirmation_request(client, token, action))


def confirmation_request(client, token, action):
    _, page = scan(client, token)
    require(token not in page, "Raw QR token was reflected in HTML")
    return review_request(page, action)


def review_request(page, action):
    def field(name):
        match = re.search(rf'name="{name}" value="([a-f0-9]{{64}})"', page)
        return match.group(1) if match else ""

    return {"csrf": csrf(page), "action": action, "confirmation": field("confirmation"),
            "context": field("context")}


def expire_review_ticket(client, sessions):
    subprocess.run([PHP, "-d", f"session.save_path={sessions}", "-r",
                    "session_id(trim(fgets(STDIN))); session_start();"
                    "$_SESSION['scan_review']['ticket']['expires'] = 1; session_write_close();"],
                   input=client.cookie.split("=", 1)[1] + "\n", text=True, check=True)



def reject_fixture(port, email, password, reference):
    staff = Client(port)
    sign_in(staff, email, password)
    command(staff, reference, "reject")


def browser_checks(port, admin_email, password, reference, token, sessions, settings):
    from playwright.sync_api import sync_playwright

    paths = [
        "/", "/register.php", "/privacy.php", "/admin/dashboard.php", VISITORS, SCANNER,
        ACCOUNTS, REPORTS, "/admin/entrance.php", "/admin/activity.php", "/admin/register.php",
        f"/pass.php?ref={reference}#{token}", f"/admin/visit.php?id={visit_id(reference)}",
    ]
    base = f"http://127.0.0.1:{port}"
    with sync_playwright() as playwright:
        executable = os.environ.get("CHROMIUM_BIN", "/usr/bin/chromium")
        browser = playwright.chromium.launch(executable_path=executable)
        signed_in = browser.new_page()
        page_errors = []
        signed_in.on("pageerror", lambda error: page_errors.append(str(error)))
        signed_in.goto(base + "/admin/login.php")
        signed_in.get_by_label("Email").fill(admin_email)
        signed_in.get_by_label("Password").fill(password)
        signed_in.get_by_role("button", name="Sign in").click()
        signed_in.wait_for_url("**/admin/dashboard.php")
        anonymous = browser.new_page()
        screenshot_dir = os.environ.get("SMARTVISIT_SCREENSHOTS")
        visual_dir = os.environ.get("SMARTVISIT_PHASE4D_SCREENSHOTS")

        def capture(page, name, width):
            if visual_dir and width in (390, 1440):
                page.screenshot(path=str(Path(visual_dir) / f"{name}-{width}.png"), full_page=True,
                                mask=[page.locator(".pass-qr img, [data-pass-code], [data-ticket-full]")],
                                mask_color="#d9ccba")

        for width in (320, 360, 390, 768, 1024, 1440):
            signed_in.set_viewport_size({"width": width, "height": 900})
            anonymous.set_viewport_size({"width": width, "height": 900})
            require(anonymous.goto(base + "/admin/login.php").ok, "Login page unavailable")
            require(anonymous.evaluate("document.documentElement.scrollWidth <= innerWidth"), "Login overflows")
            capture(anonymous, "login", width)
            for path in paths:
                require(signed_in.goto(base + path).ok, "Page failed in Chromium")
                require(not re.search(r"Academic demonstration|Academic project demo|SmartVisit P11|Demo Workspace",
                                      signed_in.locator("body").inner_text(), re.I), "Academic branding remains")
                require(signed_in.locator("h1").count() == 1, f"Missing heading at {path.split('#')[0]}")
                require(signed_in.evaluate("document.documentElement.scrollWidth <= innerWidth"),
                        f"Page overflows at {width}px: {path.split('#')[0]}")
                if visual_dir and width in (390, 1440) and path.startswith("/pass.php"):
                    signed_in.locator(".pass-qr img").wait_for()
                name = path.split("?")[0].rsplit("/", 1)[-1].removesuffix(".php") or "landing"
                capture(signed_in, "walk-in" if path == "/admin/register.php" else name, width)
                if screenshot_dir and width in (390, 1440) and path == "/register.php":
                    name = path.rsplit("/", 1)[-1].replace(".php", "") or "landing"
                    signed_in.screenshot(path=str(Path(screenshot_dir) / f"{name}-{width}.png"), full_page=True)
                if path == "/register.php":
                    require(signed_in.evaluate("document.fonts.ready.then(() => document.fonts.check('700 48px Space Grotesk'))"),
                            "Heading font did not load")
                    require(not signed_in.get_by_label("Custom reason", exact=True).is_visible(), "Reason initially visible with JS")
                    option = signed_in.get_by_role("radio", name="Other")
                    option.focus()
                    signed_in.keyboard.press("Space")
                    reason_field = signed_in.get_by_label("Custom reason", exact=True)
                    require(reason_field.is_visible(), "Keyboard did not reveal reason")
                    require(not reason_field.evaluate("input => input.checkValidity()"), "Blank reason accepted by browser")
                    reason_field.fill("Collect fictional library materials")
                    require(reason_field.evaluate("input => input.checkValidity()"), "Browser rejected valid reason")
                    if screenshot_dir and width in (390, 1440):
                        signed_in.screenshot(path=str(Path(screenshot_dir) / f"register-other-{width}.png"), full_page=True)
                    signed_in.get_by_role("radio", name="Meeting").check()
                    require(reason_field.is_disabled(), "Stale reason would be submitted")

        signed_in.set_viewport_size({"width": 360, "height": 900})
        signed_in.emulate_media(reduced_motion="reduce")
        signed_in.goto(base + "/admin/dashboard.php")
        menu = signed_in.get_by_role("button", name="Open navigation")
        require(menu.bounding_box()["height"] >= 44, "Mobile navigation target is too small")
        menu.focus()
        signed_in.keyboard.press("Enter")
        current = signed_in.locator(".nav-link[aria-current=page]")
        require(current.is_visible(), "Keyboard did not expose the current navigation link")
        contrast = current.evaluate("""link => {
            function luminance(color) {
                const channels = color.match(/[0-9]+/g).slice(0, 3).map(value => Number(value) / 255);
                return channels.reduce((sum, value, i) => sum + [0.2126, 0.7152, 0.0722][i] *
                    (value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4), 0);
            }
            const style = getComputedStyle(link);
            return (luminance(style.color) + .05) / (luminance(style.backgroundColor) + .05);
        }""")
        require(contrast >= 4.5, "Current navigation text has insufficient contrast")
        require(current.evaluate("link => getComputedStyle(link).transitionDuration === '0s'"),
                "Reduced motion did not suppress the navigation transition")
        signed_in.keyboard.press("Escape")
        require(menu.evaluate("button => document.activeElement === button && getComputedStyle(button).outlineStyle !== 'none'"),
                "Closing mobile navigation did not restore visible keyboard focus")
        print("PASS mobile navigation target, keyboard focus, current-state contrast and reduced motion")

        no_js = browser.new_page(java_script_enabled=False)
        no_js.goto(base + "/register.php")
        no_js.get_by_label("Full name").fill("Fictional Keyboard Visitor")
        no_js.get_by_label("Person or department").fill("Fictional Library")
        no_js.get_by_role("radio", name="Other").check()
        no_js.get_by_label("Custom reason", exact=True).fill("Collect fictional library materials")
        no_js.get_by_role("button", name="Generate visitor pass").click()
        no_js.wait_for_url("**/pass.php?ref=*")
        print("PASS keyboard purpose selection, conditional validation, and registration with JavaScript disabled")

        for path, expected in [
            (f"/pass.php?ref={reference}#{token}", token),
            ("/admin/entrance.php", base + "/register.php"),
        ]:
            signed_in.goto(base + path)
            signed_in.add_script_tag(url=base + "/assets/js/vendor/jsQR.js")
            signed_in.locator(".pass-qr img").wait_for()
            decoded = signed_in.locator(".pass-qr img").evaluate("""async image => {
                await image.decode();
                const canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(image, 0, 0);
                const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
                return jsQR(pixels.data, pixels.width, pixels.height).data;
            }""")
            require(decoded == expected, "Generated QR did not decode to the intended payload")
        signed_in.goto(base + SCANNER)
        signed_in.evaluate("""() => {
            navigator.mediaDevices.getUserMedia = async () => {
                throw new DOMException('Denied by test', 'NotAllowedError');
            };
        }""")
        signed_in.get_by_role("button", name="Start camera").click()
        signed_in.get_by_text("Could not open the camera.", exact=False).wait_for()
        require(not page_errors, "Chromium reported a JavaScript error")
        from scanner_browser import exercise_station

        exercise_station(browser, base, admin_email, password, lambda: register(Client(port), "")[1])
        from scanner_browser import exercise_manual_mode

        def manual_fixture(code, state):
            ref, qr, _ = register(Client(port), "", name="Fictional Reception Visitor")
            database("require 'includes/operations.php';"
                     "$q=$db->prepare('DELETE FROM visit_pass_codes WHERE visit_id=?');$q->execute([$argv[1]]);"
                     "$offset=$argv[3]==='expired' ? '-1 second' : '+5 minutes';"
                     "$until=min(utcSql(venueNow()->modify($offset)), $argv[4]);"
                     "if (!reservePassCode($db,$argv[1],$until,$argv[2])) exit(1);",
                     visit_id(ref), code, state,
                     database("$q=$db->prepare('SELECT qr_expires_at FROM visits WHERE reference_code=?');"
                              "$q->execute([$argv[1]]);echo $q->fetchColumn();", ref))
            if state == "revoked":
                actor = Client(port)
                sign_in(actor, admin_email, password)
                command(actor, ref, "revoke")
            return ref, qr

        def set_browser_rate_limit(blocked):
            database("require 'includes/operations.php';"
                     "$q=$db->prepare('SELECT id FROM admins WHERE email=?');$q->execute([$argv[1]]);"
                     "$account=hash('sha256','smartvisit:scanner-pass-code:staff:'.$q->fetchColumn(),true);"
                     "$global=hash('sha256','smartvisit:scanner-pass-code:global',true);"
                     "$q=$db->prepare('DELETE FROM login_rate_limits WHERE client_key IN (?,?)');"
                     "$q->execute([$account,$global]);"
                     "if ($argv[2]==='block') operationQuery($db,'INSERT INTO login_rate_limits "
                     "(client_key, attempts, expires_at) VALUES (?,10,UNIX_TIMESTAMP()+60)',[$account]);",
                     admin_email, "block" if blocked else "clear")

        disabled_port = available_port()
        with server(disabled_port, sessions, **dict(settings, APP_PASS_CODE_KEY="")):
            exercise_manual_mode(
                browser, base, f"http://127.0.0.1:{disabled_port}", admin_email, password,
                manual_fixture, set_browser_rate_limit,
                lambda cookie: expire_review_ticket(Client(port, cookie), sessions),
                lambda ref: reject_fixture(port, admin_email, password, ref),
            )
        from pass_browser import exercise_pass

        guest = Client(port)
        ref, qr, _ = register(guest, "private-visitor@example.test", name="Fictional Print Visitor")
        manual = "00000657"
        database("require 'includes/operations.php';"
                 "$q=$db->prepare('SELECT id, qr_expires_at FROM visits WHERE reference_code=?');"
                 "$q->execute([$argv[1]]);$v=$q->fetch();"
                 "operationQuery($db,'DELETE FROM visit_pass_codes WHERE visit_id=?',[$v['id']]);"
                 "$expiry=min($v['qr_expires_at'],utcSql(venueNow()->modify('+5 minutes')));"
                 "if (!reservePassCode($db,(string)$v['id'],$expiry,$argv[2])) exit(1);", ref, manual)
        other_ref, other_qr, _ = register(guest, "", name="Fictional Second Ticket")
        for denied in (ref, manual, "f" * 64):
            request_status(guest, "/pass.php", 404, {"credential": denied})
        _, shell = request_status(guest, "/pass.php?ref=" + ref, 200)
        require(manual not in shell and "Fictional Print Visitor" not in shell, "Public reference exposed a ticket")

        def metadata(token):
            return json.loads(request_status(guest, "/pass.php?ref=" + other_ref, 200, {"credential": token})[1])

        first = metadata(qr)
        require(first["name"] == "Fictional Print Visitor" and first["issued"].endswith("IST")
                and "private-visitor" not in json.dumps(first) and qr not in json.dumps(first),
                "Ticket leaked data or used the unrelated public reference")
        require(metadata(other_qr)["name"] == "Fictional Second Ticket", "Ticket proof crossed visitors")
        with server(disabled_port, sessions, **dict(settings, APP_PASS_CODE_KEY="")):
            exercise_pass(browser, base, f"http://127.0.0.1:{disabled_port}",
                          f"{base}/pass.php?ref={ref}#{qr}", qr, manual)

        operator = Client(port)
        sign_in(operator, admin_email, password)
        _, review = scan(operator, manual)
        require("Fictional Print Visitor" in review, "Presented code failed on the staff scanner")
        request_status(operator, SCANNER, 200, review_request(review, "approve"))
        require(metadata(qr)["status"] == "Approved", "Approval status stale")
        scan(operator, qr, "check_in")
        require(metadata(qr)["status"] == "Checked in", "Check-in status stale")
        scan(operator, qr, "check_out")
        require(metadata(qr)["state"] == "completed" and metadata(qr)["manual"] is None, "Checkout ticket stale")
        database("$q=$db->prepare('UPDATE visit_pass_codes SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE visit_id=?');"
                 "$q->execute([$argv[1]]);", visit_id(other_ref))
        require(metadata(other_qr)["manual"] is None and metadata(other_qr)["can_verify"], "Short expiry disabled QR")
        command(operator, other_ref, "reject")
        rejected = metadata(other_qr)
        require(rejected["state"] == "declined" and rejected["credential_state"] == "Pass revoked."
                and "name" not in rejected, "Rejection or revocation exposed data")
        database("$q=$db->prepare('UPDATE visits SET qr_revoked_at=NULL, qr_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND "
                 "WHERE reference_code=?');$q->execute([$argv[1]]);", ref)
        expired = metadata(qr)
        require(expired["state"] == "expired" and "name" not in expired and "manual" not in expired,
                "Expired pass returned identifying information or credentials")
        set_browser_rate_limit(False)
        print("PASS ticket authorization, cross-visitor isolation, staff verification and visit transitions")
        browser.close()
    print("PASS 84 Chromium layout checks, both genuine QR image round trips, and camera denial fallback")



def assert_phase2_registration(visitor, guard, admin):
    _, page = request_status(visitor, "/register.php", 200)
    form = dict(csrf=csrf(page), submission=secrets.token_hex(16), name="Fictional Minimal",
                host="Fictional Desk", purpose="Other")
    request_status(visitor, "/register.php", 422, form)
    request_status(visitor, "/register.php", 422, dict(form, custom_reason="   "))
    _, error = request_status(visitor, "/register.php", 422, dict(form, custom_reason="x" * 161))
    require("x" * 161 in error, "Failed validation did not preserve custom reason")
    cause = '<script>alert("fictional")</script>'
    before = int(datetime.now(timezone.utc).timestamp())
    response, _ = request_status(visitor, "/register.php", 303,
                                  dict(form, custom_reason="  " + cause + "  ", date="1999-01-01"))
    ref, token = re.search(r"ref=([A-F0-9]{16})#([a-f0-9]{64})$", response.getheader("Location")).groups()
    row = database(
        "$s=$db->prepare('SELECT v.visit_date, UNIX_TIMESTAMP(v.created_at), v.custom_reason, "
        "v.contact_email, p.email, p.organization FROM visits v JOIN visitors p ON p.id=v.visitor_id "
        "WHERE reference_code=?');$s->execute([$argv[1]]);echo json_encode(array_values($s->fetch()));", ref,
    )
    date, created, reason, contact, profile_email, organization = json.loads(row)
    after = int(datetime.now(timezone.utc).timestamp())
    require(before <= int(created) <= after, "Registration timestamp was not generated by the server")
    require(date == datetime.fromtimestamp(int(created), ZoneInfo("Asia/Kolkata")).date().isoformat()
            and reason == cause and contact is None and profile_email is None and organization is None,
            "Unexpected walk-in or optional values")
    for document in (scan(guard, token)[1],
                     request_status(guard, f"/admin/visit.php?id={visit_id(ref)}", 200)[1],
                     request_status(admin, REPORTS + "?q=" + ref, 200)[1]):
        require(cause not in document and "&lt;script&gt;" in document, "Reason was not escaped")
    response, _ = request_status(visitor, "/register.php", 303, dict(
        form, submission=secrets.token_hex(16), purpose="Meeting", email="", company="", custom_reason="Stale",
    ))
    next_ref = re.search(r"ref=([A-F0-9]{16})", response.getheader("Location")).group(1)
    require(database("$s=$db->prepare('SELECT custom_reason IS NULL FROM visits WHERE reference_code=?');"
                     "$s->execute([$argv[1]]);echo $s->fetchColumn();", next_ref) == "1",
            "Non-Other purpose stored a stale reason")
    database("$s=$db->prepare('UPDATE visits SET created_at=? WHERE reference_code=?');"
             "$s->execute(['2026-12-10 18:29:59',$argv[1]]);"
             "$s->execute(['2026-12-10 18:30:00',$argv[2]]);", ref, next_ref)
    for route in (VISITORS, REPORTS, REPORTS + "?export=csv&"):
        query = "from=2026-12-11&to=2026-12-11&q=Fictional%20Minimal"
        path = route + query if route.endswith("&") else route + "?" + query
        _, output = request_status(admin, path, 200)
        require(next_ref in output and ref not in output and "11 Dec 2026, 00:00:00 IST" in output,
                "IST midnight filter or display mismatch")
    print("PASS minimal registration, mandatory Other, UTC timestamps, safe rendering, and IST midnight reports")

def assert_manual_codes(port, other_port, admin, guard, admin_email, password):
    with ThreadPoolExecutor(max_workers=2) as pool:
        results = list(pool.map(lambda address: register(Client(address), "", name=f"Fictional Code Fixture {address}"), (port, other_port)))

    ref, token, _ = results[0]
    legacy, legacy_token, _ = results[1]

    def code_for(credential):
        return database("require 'includes/operations.php';echo passCodeForCredential($db,$argv[1]);", credential)

    code = code_for(token)
    second_code = code_for(legacy_token)
    require(re.fullmatch(r"[0-9]{8}", code) and re.fullmatch(r"[0-9]{8}", second_code)
            and code != second_code, "Concurrent issuance produced invalid or colliding codes")
    require(code_for(code) == "", "Short code granted access to ticket credential")
    window = database(
        "$q=$db->prepare('SELECT TIMESTAMPDIFF(SECOND,v.created_at,c.expires_at), "
        "c.expires_at<=v.qr_expires_at FROM visits v JOIN visit_pass_codes c ON c.visit_id=v.id "
        "WHERE v.reference_code=?');$q->execute([$argv[1]]);echo implode(chr(58),$q->fetch(PDO::FETCH_NUM));", ref)
    require(0 < int(window.split(":")[0]) <= 900 and window.endswith(":1"), "Invalid lookup lifetime")
    shorter = database(
        "require 'includes/operations.php';"
        "$q=$db->prepare('DELETE FROM visit_pass_codes WHERE visit_id=?');$q->execute([$argv[1]]);"
        "$now=venueNow();$expires=utcSql($now->modify('+90 seconds'));"
        "issuePassCode($db,$argv[1],$now,$expires);"
        "$q=$db->prepare('SELECT expires_at FROM visit_pass_codes WHERE visit_id=?');"
        "$q->execute([$argv[1]]);echo $q->fetchColumn()===$expires ? 'ok' : 'wrong';", visit_id(legacy))
    require(shorter == "ok", "Short-code expiry exceeded a sooner QR expiry")

    fixture = database(
        "require 'includes/operations.php';"
        "$q=$db->prepare('DELETE FROM visit_pass_codes WHERE visit_id IN (?,?)');"
        "$q->execute([$argv[1],$argv[2]]);$until=utcSql(venueNow()->modify('+3 minutes'));"
        "$code=passCodeDigits(123);"
        "echo reservePassCode($db,$argv[1],$until,$code) && !reservePassCode($db,$argv[2],$until,$code) ? 'ok' : 'failed';",
        visit_id(ref), visit_id(legacy))
    require(fixture == "ok" and code_for(token) == "00000123", "Leading zeroes or collision handling failed")
    short = "00000123"
    require(code_for(legacy_token) == "" and f"Fictional Code Fixture {other_port}" in scan(guard, legacy_token)[1], "Historical QR failed")
    request_status(Client(port), SCANNER, 303, {"action": "verify", "code": short})
    request_status(guard, SCANNER, 403, {"action": "verify", "code": short})
    _, review = scan(guard, short)
    require(f"Fictional Code Fixture {port}" in review and "Confirm approval" in review and short not in review, "Manual verification mismatched QR")
    require(database(
        "$s=$db->prepare('SELECT approved_at IS NULL FROM visits WHERE reference_code=?');"
        "$s->execute([$argv[1]]);echo $s->fetchColumn();", ref) == "1", "Lookup approved a visit")
    approval = review_request(review, "approve")
    request_status(admin, SCANNER, 409, dict(approval, csrf=csrf(request_status(admin, SCANNER, 200)[1])))
    _, approved = request_status(guard, SCANNER, 200, approval)
    require("Confirm check-in" in approved, "Approval did not leave a separate check-in step")

    unknown = "99999421"
    _, miss = scan(guard, unknown, status=404)
    database("$s=$db->prepare('UPDATE visit_pass_codes SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE visit_id=?');"
             "$s->execute([$argv[1]]);", visit_id(ref))
    _, expired = scan(guard, short, status=404)
    require("Pass not recognized." in miss and "Pass not recognized." in expired and code_for(token) == "",
            "Expired code was exposed")
    require("Confirm check-in" in scan(guard, token)[1], "Short expiry disabled the QR credential")
    database("$s=$db->prepare('UPDATE visit_pass_codes SET expires_at=UTC_TIMESTAMP()+INTERVAL 2 MINUTE WHERE visit_id=?');"
             "$s->execute([$argv[1]]);", visit_id(ref))
    command(guard, ref, "revoke")
    require("Pass not recognized." in scan(guard, short, status=404)[1] and code_for(token) == "",
            "Revoked pass was exposed")
    require(database(
        "$s=$db->prepare('SELECT COUNT(*) FROM visit_pass_codes WHERE visit_id=?');"
        "$s->execute([$argv[1]]);echo $s->fetchColumn();", visit_id(ref)) == "0", "Revocation retained the reservation")

    same_admin = Client(other_port)
    sign_in(same_admin, admin_email, password)
    for client, number, status in ((admin, 6, 404), (same_admin, 4, 404), (same_admin, 1, 429)):
        for _ in range(number):
            scan(client, unknown, status=status)
    count = 14  # 10 from admin and four lookups above from the guard.
    for suffix in range(3):
        email = f"manual-limit-{suffix}@example.test"
        create_account(email, "Fictional limit fixture", "security_guard", password)
        account = Client(port)
        sign_in(account, email, password)
        for _ in range(6):
            if count >= 24:
                scan(account, unknown, status=429)
                require(f"Fictional Code Fixture {other_port}" in scan(account, legacy_token)[1], "Short-code limit blocked QR")
                print("PASS manual generation, concurrent issuance, collision, leading zeroes, expiry, revocation, authorization and shared limits")
                return
            scan(account, unknown, status=404)
            count += 1
    raise AssertionError("The installation rate limit was bypassed")


def main():
    os.environ.setdefault("APP_PASS_CODE_KEY", TEST_PASS_CODE_KEY)
    require(re.fullmatch(r"smartvisit_test(?:_[a-z0-9]+)?", os.environ.get("DB_NAME", "")),
            "Use an isolated smartvisit_test database.")
    require(database("echo $db->query('SELECT (SELECT COUNT(*) FROM admins) + (SELECT COUNT(*) FROM visitors) + (SELECT COUNT(*) FROM visits) + (SELECT COUNT(*) FROM activity_logs) + (SELECT COUNT(*) FROM login_rate_limits)')->fetchColumn();") == "0",
            "Use an empty, dedicated test database.")
    password = secrets.token_urlsafe(24)
    admin_email, guard_email = "admin@example.test", "guard@example.test"
    email = "visitor@example.test"
    port, concurrent_port = available_port(), available_port()
    while concurrent_port == port:
        concurrent_port = available_port()
    visitor, admin, guard = Client(port), Client(port), Client(port)
    with tempfile.TemporaryDirectory() as sessions:
        settings = dict(AUTH_IDLE_SECONDS="120", AUTH_LOGIN_LIMIT="30", APP_BASE_URL=f"http://127.0.0.1:{port}")
        try:
            create_account(admin_email, "Fictional Administrator", "administrator", password)
            create_account(guard_email, "Fictional Guard", "security_guard", password)
            with server(port, sessions, **settings):
                sign_in(admin, admin_email, password)
                sign_in(guard, guard_email, password)
                for path in ("/.env", "/database/schema.sql", "/includes/auth.php", "/tests/auth_integration.py", "/router.php"):
                    request_status(visitor, path, 404)
                for path in (ACCOUNTS, REPORTS, "/admin/activity.php", REPORTS + "?export=csv"):
                    request_status(guard, path, 403)
                _, listing = request_status(admin, VISITORS, 200)
                require("No visits found" in listing, "Empty database state is missing")
                request_status(visitor, "/register.php", 403, {})
                _, page = request_status(visitor, "/register.php", 200)
                request_status(visitor, "/register.php", 422, {
                    "csrf": csrf(page), "submission": "a" * 32, "name": "A", "host": "B",
                    "purpose": "Invalid purpose",
                })
                reference, token, data = register(visitor, email, "=Fictional Visitor")
                rejected_payload = dict(data, submission="b" * 32, email="real-domain-address@gmail.com")
                _, rejection = request_status(visitor, "/register.php", 422, rejected_payload)
                require("Test mode accepts email addresses" in rejection, "Public email restriction missing")
                response, _ = request_status(visitor, "/register.php", 303, data)
                require(response.getheader("Location").endswith(f"{reference}#{token}"), "Registration replay changed the pass")
                require(database("echo $db->query('SELECT COUNT(*) FROM visits')->fetchColumn();") == "1", "Duplicate visit created")
                require(database("echo $db->query('SELECT status FROM visits')->fetchColumn();") == "pending", "Registration changed presence")
                print("PASS initial empty state, registration validation, CSRF and replay protection")

            with server(port, sessions, **settings), server(concurrent_port, sessions, **settings):
                require(database("echo $db->query('SELECT COUNT(*) FROM visits')->fetchColumn();") == "1", "Visit disappeared on restart")
                require("Valid pass. Staff approval" in scan(guard, token)[1], "Pass verification failed")
                scan(guard, token, "check_in", 409)
                second_guard = Client(concurrent_port)
                sign_in(second_guard, guard_email, password)
                approval = confirmation_request(guard, token, "approve")
                request_status(second_guard, SCANNER, 403, approval)
                _, second_station = request_status(second_guard, SCANNER, 200)
                request_status(second_guard, SCANNER, 409, dict(approval, csrf=csrf(second_station)))
                request_status(guard, SCANNER, 400, dict(approval, action="approve_and_check_in"))
                _, approved = request_status(guard, SCANNER, 200, approval)
                require("Approval recorded" in approved and "Confirm check-in" in approved,
                        "Separate approval did not issue a check-in ticket in the same review")
                require("<dt>Awaiting entry</dt><dd>1</dd>" in approved, "Awaiting-entry count did not refresh")
                request_status(guard, SCANNER, 409, approval)
                command(guard, reference, "approve", 409)
                expiring = confirmation_request(guard, token, "check_in")
                expire_review_ticket(guard, sessions)
                request_status(guard, SCANNER, 409, expiring)

                failure = database("require 'includes/operations.php';"
                                   "try { $visit=findVisit($db,'id',$argv[1]); changeVisit($db,$argv[1],'check_in','0',$visit['qr_token_hash']); }"
                                   "catch (PDOException $error) { echo $error->errorInfo[1]; }",
                                   visit_id(reference))
                require(failure == "1452", "Expected failed audit foreign key")
                require(database("echo $db->query('SELECT status FROM visits')->fetchColumn();") == "pending",
                        "Failed audit write did not roll back entry")

                confirmations = [(client, confirmation_request(client, token, "check_in"))
                                 for client in (guard, second_guard)]

                def attempt(pair):
                    client, data = pair
                    return client.request(SCANNER, data)[0].status

                with ThreadPoolExecutor(max_workers=2) as pool:
                    outcomes = sorted(pool.map(attempt, confirmations))
                    require(outcomes == [200, 409], f"Concurrent check-ins returned {outcomes}")
                require("already checked in" in scan(guard, token)[1], "Checked-in response missing")
                _, dashboard = request_status(admin, "/admin/dashboard.php", 200)
                require(re.search(r'Currently inside</h3><strong>1</strong>', dashboard), "Dashboard presence not live")
                database("$db->exec(\"UPDATE visits SET checked_in_at=UTC_TIMESTAMP()-INTERVAL 12 MINUTE WHERE status='checked_in'\");")
                checkout = confirmation_request(guard, token, "check_out")
                database("$s=$db->prepare('UPDATE visits SET qr_revoked_at=UTC_TIMESTAMP() WHERE id=?');$s->execute([$argv[1]]);", visit_id(reference))
                request_status(guard, SCANNER, 409, checkout)
                _, revoked = scan(guard, token)
                require("Pass revoked." in revoked and "Open visit details" not in revoked, "Revoked pass exposed details")
                database("$s=$db->prepare('UPDATE visits SET qr_revoked_at=NULL WHERE reference_code=?');$s->execute([$argv[1]]);", reference)
                departures = [(client, confirmation_request(client, token, "check_out"))
                              for client in (guard, second_guard)]
                with ThreadPoolExecutor(max_workers=2) as pool:
                    outcomes = sorted(pool.map(attempt, departures))
                    require(outcomes == [200, 409], f"Concurrent checkouts returned {outcomes}")
                request_status(guard, SCANNER, 409, departures[0][1])
                require("already checked out" in scan(guard, token)[1], "Checked-out response missing")
                require(database("echo $db->query('SELECT TIMESTAMPDIFF(MINUTE,checked_in_at,checked_out_at) FROM visits')->fetchColumn();") == "12", "Duration mismatch")
                print("PASS separate approval, CSRF/session binding, expiry, replay, transaction rollback, concurrent entry/exit and duration")

                for action in ("reject", "cancel", "revoke"):
                    other_ref, other_token, _ = register(guard, email, route="/admin/register.php")
                    command(guard, other_ref, action)
                    require("Pass revoked." in scan(guard, other_token)[1], "Revoked pass accepted")
                expired_ref, expired_token, _ = register(visitor, email)
                database("$s=$db->prepare('UPDATE visits SET qr_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE reference_code=?');$s->execute([$argv[1]]);", expired_ref)
                require("Pass expired." in scan(guard, expired_token)[1], "Expired pass accepted")
                scan(guard, secrets.token_hex(32), status=404)
                scan(guard, "bad", status=422)
                require(database("echo $db->query('SELECT COUNT(DISTINCT visitor_id) FROM visits')->fetchColumn();") == "5", "Unverified address merged visitor records")
                for index in range(17):
                    register(visitor, email)
                unicode_name = "校" * 90 + "🙂"
                unicode_ref, _, _ = register(visitor, "unicode@example.test", unicode_name)
                _, unicode_results = request_status(admin, VISITORS + "?q=" + quote(unicode_name), 200)
                require(unicode_ref in unicode_results and unicode_name in unicode_results, "Unicode round trip failed")
                _, first = request_status(admin, VISITORS + "?q=" + quote("Fictional") + "&from=" + TODAY, 200)
                require("Next page" in first, "History pagination missing")
                _, second = request_status(admin, VISITORS + "?page=2", 200)
                require("Previous page" in second and "Page 2" in second, "History second page missing")
                _, filtered = request_status(admin, VISITORS + "?status=checked_out&q=" + quote(reference), 200)
                require("1 total visits" in filtered and reference in filtered, "History search/status filter mismatch")
                response, csv = request_status(admin, REPORTS + "?export=csv&status=checked_out&to=" + TODAY, 200)
                require("text/csv" in response.getheader("Content-Type") and "'=Fictional Visitor" in csv
                        and "checked_out" in csv, "CSV filtering or formula protection failed")
                _, reports = request_status(admin, REPORTS + "?status=checked_out", 200)
                require(re.search(r'Average duration \(min\)</h3><strong>12.0?</strong>', reports), "Report average missing")
                print("PASS isolated visitor records, staff registration, rejection, cancellation, revocation, expiry, search, filters, pagination, reports and CSV")

                _, accounts = request_status(admin, ACCOUNTS, 200)
                secret = csrf(accounts)
                admin_id = database("echo $db->query(\"SELECT id FROM admins WHERE role='administrator'\")->fetchColumn();")
                guard_id = database("echo $db->query(\"SELECT id FROM admins WHERE role='security_guard'\")->fetchColumn();")
                request_status(admin, ACCOUNTS, 422, dict(csrf=secret, action="update", id=admin_id, active="0", role="administrator"))
                request_status(admin, ACCOUNTS, 422, dict(csrf=secret, action="update", id=admin_id, active="1", role="security_guard"))
                request_status(admin, ACCOUNTS, 303, dict(csrf=secret, action="update", id=guard_id, active="0", role="security_guard"))
                request_status(guard, SCANNER, 303)
                sign_in(Client(port), guard_email, password, 401)
                request_status(admin, ACCOUNTS, 303, dict(csrf=secret, action="update", id=guard_id, active="1", role="administrator"))
                sign_in(guard, guard_email, password)
                request_status(guard, REPORTS, 200)
                _, issued = request_status(admin, ACCOUNTS, 200, dict(csrf=secret, action="invite",
                    role="security_guard", name="Fictional Second Guard", email="second@example.test"))
                invitation = re.search(r"/staff-access.php#([0-9a-f]{64})", issued).group(1)
                recipient = Client(port)
                _, form = request_status(recipient, "/staff-access.php", 200)
                request_status(recipient, "/staff-access.php", 200,
                               dict(csrf=csrf(form), token=invitation, password=password))
                sign_in(Client(port), "second@example.test", password)
                _, audit = request_status(admin, "/admin/activity.php", 200)
                require("staff invitation accepted" in audit and "visit check out" in audit, "Audit events missing")
                print("PASS staff creation, activation, deactivation, role changes, last administrator and audit interface")

                assert_phase2_registration(visitor, guard, admin)
                boundary_a, _, _ = register(visitor, "")
                boundary_b, _, _ = register(visitor, "")
                database("$s=$db->prepare(\"UPDATE visits SET status='checked_in', checked_in_at=? WHERE reference_code=?\");"
                         "$s->execute(['2030-01-01 18:29:59',$argv[1]]);"
                         "$s->execute(['2030-01-01 18:30:00',$argv[2]]);", boundary_a, boundary_b)
                counts = database("require 'includes/scanner.php';"
                                  "echo json_encode(scannerMetrics($db, utcInstant('2030-01-02 01:00:00')));")
                require(json.loads(counts)["entries"] == 1 and json.loads(counts)["occupancy"] == 2,
                        "Scanner daily or occupancy counters are incorrect")
                print("PASS scanner counts across the IST day boundary")
                if os.environ.get("SMARTVISIT_BROWSER") == "1":
                    active_ref, active_token, _ = register(visitor, "")
                    browser_checks(port, admin_email, password, active_ref, active_token, sessions, settings)
                assert_manual_codes(port, concurrent_port, admin, guard, admin_email, password)
                from staff_organization import exercise_batch_b
                exercise_batch_b(port, concurrent_port, admin, admin_email, password)
                from smart_visitor_operations import exercise_batch_c
                exercise_batch_c(port, concurrent_port, admin, password)
        finally:
            database("$db->exec('DELETE FROM visitor_invitations');$db->exec('DELETE FROM returning_devices');"
                     "$db->exec('DELETE FROM staff_invitations');$db->exec('DELETE FROM activity_logs');$db->exec('DELETE FROM visits');$db->exec('DELETE FROM visitors');"
                     "$db->exec('DELETE FROM visitor_groups');$db->exec('DELETE FROM recurring_credentials');"
                     "$db->exec('DELETE FROM admins');$db->exec('DELETE FROM login_rate_limits');"
                     "$db->exec('DELETE FROM hosts');$db->exec('DELETE FROM departments');$db->exec('DELETE FROM organization_settings');")


if __name__ == "__main__":
    main()
