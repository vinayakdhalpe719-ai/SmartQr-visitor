"""Exercise Batch C public and staff flows on the disposable operations database."""

from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta
import json
import os
from pathlib import Path
import re
import secrets
from zoneinfo import ZoneInfo

from auth_integration import Client, csrf, database, require, request_status, sign_in
from operations_integration import review_request, scan
from staff_organization import submit

OPERATIONS = "/admin/visitor-operations.php"
VISITOR_INVITE = "/invitation.php"
SCANNER = "/admin/scanner.php"


def form(client, path, status, **values):
    return submit(client, path, status, submission=secrets.token_hex(16), **values)


def pass_from(response):
    return re.search(r"ref=([A-F0-9]{16})(?:&kiosk=1)?#([a-f0-9]{64})$", response.getheader("Location")).groups()


def metadata(client, token):
    return json.loads(request_status(client, "/pass.php", 200, {"credential": token})[1])


def browse_kiosk(port, department):
    from playwright.sync_api import sync_playwright

    base = f"http://127.0.0.1:{port}"
    output = os.environ.get("SMARTVISIT_BATCH_C_SCREENSHOTS")
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(executable_path=os.environ.get("CHROMIUM_BIN", "/usr/bin/chromium"))
        page = browser.new_page(viewport={"width": 390, "height": 900})
        page.clock.install()
        page.goto(base + "/kiosk.php")
        require(page.get_by_text("Staff sign-in").count() == 0 and page.locator("[name=remember]").count() == 0,
                "Kiosk exposed personal-device controls")
        for width in (320, 390, 768, 1440):
            page.set_viewport_size({"width": width, "height": 900})
            require(page.evaluate("document.documentElement.scrollWidth <= innerWidth"), "Kiosk layout overflows")
            if output and width in (390, 1440):
                page.screenshot(path=str(Path(output) / f"kiosk-{width}.png"), full_page=True)
        page.get_by_label("Full name").fill("Fictional Kiosk Visitor")
        page.locator("[name=directory_target]").select_option(department)
        page.get_by_role("radio", name="Meeting").check()
        page.keyboard.press("Tab")
        page.get_by_role("button", name="Generate visitor pass").click()
        page.get_by_text("Fictional Kiosk Visitor", exact=True).wait_for()
        require(page.evaluate("location.hash === '' && localStorage.length === 0 && sessionStorage.length === 0"),
                "Kiosk retained the URL token or browser storage")
        page.clock.fast_forward(95000)
        page.wait_for_url("**/kiosk.php")
        require(page.get_by_label("Full name").input_value() == "", "Kiosk retained the previous visitor")
        browser.close()
    print("PASS kiosk navigation, inactivity reset, responsive layouts and no personal storage")


def exercise_batch_c(port, other_port, admin, password):
    guest = Client(port)
    guard = Client(port)
    sign_in(guard, "second@example.test", password)
    _, guard_page = request_status(guard, OPERATIONS, 200)
    request_status(guard, OPERATIONS, 403, {"csrf": csrf(guard_page), "action": "invite"})
    request_status(guest, OPERATIONS, 303)
    department = "d:" + database("echo $db->query('SELECT id FROM departments WHERE is_active=1 LIMIT 1')->fetchColumn();")
    common = dict(directory_target=department, purpose="Meeting")
    name = "Fictional Remembered Visitor"
    request_status(guest, "/register.php", 403, {"name": name, "remember": "1"})
    response, _ = form(guest, "/register.php", 303, **common, name=name, remember="1", email="return@example.test")
    first_ref, first_token = pass_from(response)
    cookies = [value for key, value in response.getheaders() if key.lower() == "set-cookie" and value.startswith("SMARTVISIT_RETURNING=")]
    require(len(cookies) == 1 and all(option in cookies[0].lower() for option in ("httponly", "secure", "samesite=lax")),
            "Returning cookie attributes missing")
    remembered = cookies[0].split(";")[0]
    guest.cookie += "; " + remembered
    _, recognized = request_status(guest, "/register.php", 200)
    require(name in recognized and "Forget this device" in recognized, "Returning credential not recognized")
    require(name not in request_status(guest, "/kiosk.php", 200)[1], "Kiosk showed remembered identity")
    require(name not in request_status(Client(port), "/register.php?email=return@example.test", 200)[1],
            "Public lookup exposed identity")
    response, _ = form(guest, "/register.php", 303, **common, name="Fictional Updated Visitor")
    second_ref, second_token = pass_from(response)
    require(first_ref != second_ref and first_token != second_token, "Returning visitor reused a visit")
    require(database("echo $db->query('SELECT COUNT(*) FROM visits WHERE is_returning=1')->fetchColumn();") == "1",
            "Returning classification missing")
    submit(guest, "/register.php", 303, action="forget")
    require(name not in request_status(Client(port, remembered), "/register.php", 200)[1], "Forgotten device remained valid")
    response, _ = form(Client(port), "/register.php", 303, **common, name=name, remember="1")
    expired_cookie = next(value.split(";")[0] for key, value in response.getheaders()
                          if key.lower() == "set-cookie" and value.startswith("SMARTVISIT_RETURNING="))
    database("$db->exec('UPDATE returning_devices SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND');")
    require(name not in request_status(Client(port, expired_cookie), "/register.php", 200)[1], "Expired device retained identity")
    response, _ = form(Client(port, remembered), "/kiosk.php", 303, **common, name="Fictional Walk-up", remember="1")
    require("&kiosk=1#" in response.getheader("Location") and not any(value.startswith("SMARTVISIT_RETURNING=")
            for key, value in response.getheaders() if key.lower() == "set-cookie"), "Kiosk persisted identity")

    now = datetime.now(ZoneInfo("Asia/Kolkata"))
    def when(minutes):
        return (now + timedelta(minutes=minutes)).strftime("%Y-%m-%dT%H:%M")

    def invite(**overrides):
        data = common | dict(action="invite", name="Fictional Scheduled Visitor",
                             arrival=when(10), departure=when(70), expiration=when(30)) | overrides
        _, page = submit(admin, OPERATIONS, 200, **data)
        return re.search(r"/invitation.php#([a-f0-9]{64})", page).group(1)

    submit(admin, OPERATIONS, 422, **common, action="invite", name="Invalid email fixture",
           arrival=when(10), departure=when(70), expiration=when(30), email="fixture@gmail.com")
    token = invite(preapprove="1")
    request_status(guest, VISITOR_INVITE, 403, {"action": "accept", "token": token})
    with ThreadPoolExecutor(max_workers=2) as pool:
        def accept(address):
            visitor = Client(address)
            _, page = request_status(visitor, VISITOR_INVITE, 200)
            return visitor.request(VISITOR_INVITE, dict(csrf=csrf(page), token=token, action="accept"))
        attempts = list(pool.map(accept, (port, other_port)))
    require(sorted(response.status for response, _ in attempts) == [303, 422], "Invitation redemption was not atomic")
    scheduled_ref, scheduled_qr = pass_from(next(response for response, _ in attempts if response.status == 303))
    record = metadata(guest, scheduled_qr)
    require(record["status"] == "Approved" and "IST" in record["scheduled"], "Scheduled pass or explicit preapproval missing")
    require("Confirm check-in" not in scan(guard, scheduled_qr)[1], "Early arrival bypassed scheduled gate")
    invite_id = database("echo $db->query('SELECT id FROM visitor_invitations ORDER BY id DESC LIMIT 1')->fetchColumn();")
    submit(admin, OPERATIONS, 303, action="cancel_invite", id=invite_id)
    require("Pass revoked." in scan(guard, scheduled_qr)[1], "Invitation cancellation did not revoke the pass")
    expiring = invite()
    database("$db->exec('UPDATE visitor_invitations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE accepted_visit_id IS NULL');")
    submit(guest, VISITOR_INVITE, 422, action="review", token=expiring)
    print("PASS returning-device consent, expiry and forget, kiosk isolation, scheduled acceptance, races and cancellation")

    _, issued = submit(admin, OPERATIONS, 200, **common, action="recurring_issue", name="Fictional Contractor",
                       company="Example Services", notes="Administrator-only sample", expiration=when(180))
    recurring = re.search(r'value="(r-[a-f0-9]{64})"', issued).group(1)
    _, review = scan(guard, recurring)
    require("Confirm identity and open visit" in review and recurring not in review
            and "Administrator-only sample" not in review, "Recurring review leaked credential or notes")
    count_before = database("echo $db->query('SELECT COUNT(*) FROM visits WHERE recurring_id IS NOT NULL')->fetchColumn();")
    _, prepared = request_status(guard, SCANNER, 200, review_request(review, "prepare_recurring"))
    require("Confirm check-in" in prepared, "Recurring visit did not enter the normal review")
    _, checked_in = request_status(guard, SCANNER, 200, review_request(prepared, "check_in"))
    _, second_review = scan(guard, recurring)
    _, reopened = request_status(guard, SCANNER, 200, review_request(second_review, "prepare_recurring"))
    require("Confirm checkout" in checked_in and "Confirm checkout" in reopened, "Existing active visit was not reused")
    require(int(database("echo $db->query('SELECT COUNT(*) FROM visits WHERE recurring_id IS NOT NULL')->fetchColumn();"))
            == int(count_before) + 1, "Recurring scan duplicated an active visit")
    request_status(guard, SCANNER, 200, review_request(reopened, "check_out"))
    credential_id = database("echo $db->query('SELECT id FROM recurring_credentials ORDER BY id DESC LIMIT 1')->fetchColumn();")
    _, renewed = submit(admin, OPERATIONS, 200, action="recurring_renew", id=credential_id, expiration=when(180))
    new_code = re.search(r'value="(r-[a-f0-9]{64})"', renewed).group(1)
    scan(guard, recurring, status=404)
    scan(guard, new_code)
    submit(admin, OPERATIONS, 303, action="recurring_revoke", id=credential_id)
    scan(guard, new_code, status=404)

    group_data = common | dict(action="group", group_name="Fictional Delegation",
                              members="Fictional Group One\nFictional Group Two", arrival=when(5), departure=when(45))
    _, group_page = request_status(guard, OPERATIONS, 200)
    group_data.update(csrf=csrf(group_page), submission=secrets.token_hex(16))
    _, group = request_status(guard, OPERATIONS, 200, group_data)
    refs = re.findall(r"pass.php\?ref=([A-F0-9]{16})#([a-f0-9]{64})", group)
    require(len(refs) == 2 and refs[0] != refs[1], "Group did not receive individual passes")
    _, replay = request_status(guard, OPERATIONS, 200, group_data)
    require(re.findall(r"pass.php\?ref=([A-F0-9]{16})#([a-f0-9]{64})", replay) == refs, "Group replay changed the passes")
    database("$db->exec('UPDATE visits SET scheduled_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE group_id IS NOT NULL');")
    database("$q=$db->prepare('UPDATE visits SET expected_departure_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE reference_code=?');"
             "$q->execute([$argv[1]]);", refs[0][0])
    scan(guard, refs[0][1], "check_in")
    _, overdue = request_status(guard, "/admin/overdue.php", 200)
    require("Fictional Group One" in overdue and "Fictional Group Two" not in overdue, "Overstay mixed absent members with attendees")
    require(metadata(guest, refs[1][1])["status"] == "Approved", "Absent member state changed")
    scan(guard, refs[0][1], "check_out")
    _, groups = request_status(guard, OPERATIONS, 200)
    require("2 registered · 0 inside · 1 completed" in groups, "Partial group attendance totals are wrong")
    response, csv = request_status(admin, "/admin/reports.php?export=analytics", 200)
    require("text/csv" in response.getheader("Content-Type") and "returning_count,1" in csv and "Departments,Reference" in csv,
            "Analytics CSV did not include expected recognition and department totals")
    request_status(guard, "/admin/reports.php?export=analytics", 403)

    database("$db->exec('UPDATE organization_settings SET retention_days=1 WHERE id=1');"
             "$q=$db->prepare('UPDATE visits SET checked_in_at=UTC_TIMESTAMP()-INTERVAL 3 DAY,"
             "checked_out_at=UTC_TIMESTAMP()-INTERVAL 2 DAY WHERE reference_code=?');$q->execute([$argv[1]]);", refs[0][0])
    submit(admin, OPERATIONS, 303, action="anonymize")
    require(database("$q=$db->prepare('SELECT p.full_name FROM visitors p JOIN visits v ON v.visitor_id=p.id "
                     "WHERE v.reference_code=?');$q->execute([$argv[1]]);echo $q->fetchColumn();", refs[0][0])
            == "Anonymized visitor", "Retention did not redact the completed visit")
    request_status(guest, "/pass.php", 404, {"credential": refs[0][1]})
    print("PASS recurring review, renewal, revocation, no duplicate attendance, groups, overdue, analytics and retention")
    if os.environ.get("SMARTVISIT_BROWSER") == "1":
        browse_kiosk(port, department)
