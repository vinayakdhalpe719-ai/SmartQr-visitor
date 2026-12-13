"""Cross-role visitor journey with loopback timings on a dedicated empty test database."""

import json
import os
import re
import secrets
import tempfile
from time import perf_counter

from playwright.sync_api import sync_playwright

from auth_integration import (
    Client, TEST_PASS_CODE_KEY, create_account, csrf, database, request_status, require, sign_in, server,
)
from operations_integration import available_port, review_request, visit_id


def main():
    os.environ.setdefault("APP_PASS_CODE_KEY", TEST_PASS_CODE_KEY)
    require(re.fullmatch(r"smartvisit_test(?:_[a-z0-9]+)?", os.environ.get("DB_NAME", "")),
            "Use an isolated smartvisit_test database.")
    require(database("echo $db->query('SELECT (SELECT COUNT(*) FROM admins) + "
                     "(SELECT COUNT(*) FROM visits) + (SELECT COUNT(*) FROM visitors) + "
                     "(SELECT COUNT(*) FROM activity_logs) + (SELECT COUNT(*) FROM login_rate_limits)')->fetchColumn();") == "0",
            "Use an empty test database.")
    port = available_port()
    base = f"http://127.0.0.1:{port}"
    scanner = "/admin/scanner.php"
    password = secrets.token_urlsafe(24)
    admin_email, guard_email = "journey-admin@example.test", "journey-guard@example.test"
    timings = {}

    def timed(name, action):
        started = perf_counter()
        result = action()
        timings[name] = round((perf_counter() - started) * 1000, 1)
        return result

    with tempfile.TemporaryDirectory() as sessions:
        try:
            create_account(admin_email, "Fictional Journey Admin", "administrator", password)
            create_account(guard_email, "Fictional Journey Guard", "security_guard", password)
            database("require 'includes/operations.php';"
                     "for ($i=0;$i<150;$i++) { registerVisit($db, "
                     "['submission'=>bin2hex(random_bytes(16)), 'name'=>'Fictional Fixture '.$i,"
                     "'host'=>'Example Reception','purpose'=>'Meeting'], 'disposable-fixture', null); }")
            with server(port, sessions, AUTH_IDLE_SECONDS="120", APP_BASE_URL=base), sync_playwright() as playwright:
                browser = playwright.chromium.launch(executable_path=os.environ.get("CHROMIUM_BIN", "/usr/bin/chromium"))
                page = browser.new_page()
                timed("homepage browser navigation", lambda: page.goto(base, wait_until="load"))
                page.get_by_role("link", name="Register a visit").click()
                page.get_by_label("Full name").fill("Fictional Journey Visitor")
                page.get_by_label("Person or department").fill("Fictional Library")
                page.get_by_role("radio", name="Meeting").check()

                def submit_registration():
                    page.get_by_role("button", name="Generate visitor pass").click()
                    page.wait_for_url("**/pass.php?ref=*")

                timed("registration click to pass navigation", submit_registration)
                reference, qr = re.search(r"ref=([A-F0-9]{16})#([a-f0-9]{64})$", page.url).groups()
                page.get_by_text("Awaiting approval", exact=False).wait_for()
                page.get_by_text("Can't scan the QR?", exact=True).click()
                manual = page.locator("[data-pass-code]").text_content()
                require(re.fullmatch(r"[0-9]{8}", manual), "Expected an eight-digit code")
                require(page.locator("[data-countdown]").is_visible(), "Countdown missing")
                visitor, guard, admin = Client(port), Client(port), Client(port)
                _, pass_json = timed("pass status POST", lambda: request_status(
                    visitor, "/pass.php", 200, {"credential": qr}))
                require(json.loads(pass_json)["status"] == "Pending approval", "Pending phase mismatch")
                guard_login, _ = sign_in(guard, guard_email, password)
                admin_login, _ = sign_in(admin, admin_email, password)
                require(guard_login.getheader("Location").endswith("scanner.php")
                        and admin_login.getheader("Location").endswith("dashboard.php"), "Role landing page mismatch")
                request_status(guard, "/admin/reports.php", 403)
                _, station = request_status(guard, scanner, 200)
                for label, code in (("QR verification POST", qr), ("manual verification POST", manual)):
                    _, review = timed(label, lambda: request_status(
                        guard, scanner, 200, {"csrf": csrf(station), "code": code, "action": "verify"}))
                    require("Confirm approval" in review and "Confirm check-in" not in review, "Verification skipped approval")
                _, review = request_status(guard, scanner, 200, review_request(review, "approve"))
                require("Confirm check-in" in review, "Approval skipped check-in")
                _, review = timed("check-in POST", lambda: request_status(
                    guard, scanner, 200, review_request(review, "check_in")))
                page.get_by_text("Checked in", exact=False).wait_for(timeout=22000)
                _, dashboard = timed("dashboard GET", lambda: request_status(admin, "/admin/dashboard.php", 200))
                require(re.search(r"Currently inside</h3>\s*<strong>1</strong>", dashboard), "Dashboard occupancy mismatch")
                _, review = timed("checkout POST", lambda: request_status(
                    guard, scanner, 200, review_request(review, "check_out")))
                require("Checkout recorded." in review, "Checkout did not complete")
                page.get_by_text("Visit completed", exact=False).wait_for(timeout=22000)
                require(not page.locator("[data-pass-code]").is_visible(), "Completed ticket exposed a manual code")
                _, dashboard = request_status(admin, "/admin/dashboard.php", 200)
                require(re.search(r"Currently inside</h3>\s*<strong>0</strong>", dashboard), "Checkout left occupancy behind")
                _, history = request_status(admin, "/admin/visitors.php?q=" + reference, 200)
                require(reference in history and "Checked out" in history, "Visitor history mismatch")
                _, report = timed("unfiltered report GET", lambda: request_status(admin, "/admin/reports.php", 200))
                require("Reports" in report, "Report missing")
                _, csv = timed("unfiltered report CSV GET", lambda: request_status(admin, "/admin/reports.php?export=csv", 200))
                require(len(csv.splitlines()) == 152 and reference in csv and "checked_out" in csv, "CSV mismatch")
                state = database(
                    "$q=$db->prepare('SELECT status, checked_in_at IS NOT NULL, checked_out_at IS NOT NULL "
                    "FROM visits WHERE id=?');$q->execute([$argv[1]]);echo implode(chr(58),$q->fetch(PDO::FETCH_NUM));",
                    visit_id(reference))
                require(state == "checked_out:1:1", "Database attendance mismatch")
                events = database(
                    "$q=$db->prepare('SELECT action FROM activity_logs WHERE visit_id=? ORDER BY id');"
                    "$q->execute([$argv[1]]);echo implode(chr(44),$q->fetchAll(PDO::FETCH_COLUMN));", visit_id(reference))
                require(events == "visit_registered,visit_approve,visit_check_in,visit_check_out", "Audit event mismatch")
                browser.close()
        finally:
            database("$db->exec('DELETE FROM activity_logs');$db->exec('DELETE FROM visits');$db->exec('DELETE FROM visitors');"
                     "$db->exec('DELETE FROM admins');$db->exec('DELETE FROM login_rate_limits');")
    print("PASS integrated visitor, guard and administrator journey with live polling, occupancy and audit")
    print("Loopback single samples (ms), 151 fictional visits:", json.dumps(timings))


if __name__ == "__main__":
    main()
