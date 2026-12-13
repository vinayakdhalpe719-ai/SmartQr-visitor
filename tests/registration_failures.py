"""Exercise public registration failure handling on a disposable empty database."""

import json
import os
import re
import secrets
import tempfile
from pathlib import Path

from auth_integration import Client, csrf, database, request_status, require, server
from operations_integration import available_port, register

VISITOR = "Fictional Diagnostic Visitor"
EMAIL = "diagnostic-visitor@example.test"
INVALID_KEY = "fictional-invalid-key-marker"


def counts():
    return database("echo $db->query('SELECT CONCAT_WS(CHAR(58),"
                    "(SELECT COUNT(*) FROM visitors),(SELECT COUNT(*) FROM visits),"
                    "(SELECT COUNT(*) FROM visit_pass_codes),(SELECT COUNT(*) FROM activity_logs))')->fetchColumn();")


def fail(sessions, category, **settings):
    port = available_port()
    log = Path(sessions) / f"{category}.log"
    client = Client(port)
    with log.open("wb") as stderr, server(port, sessions, stderr=stderr, **settings):
        _, page = request_status(client, "/register.php", 200)
        submission = re.search(r'name="submission" value="([a-f0-9]{32})"', page).group(1)
        response, body = request_status(client, "/register.php", 503, dict(
            csrf=csrf(page), submission=submission, name=VISITOR, email=EMAIL,
            host="Fictional Diagnostic Host", purpose="Meeting"))
        incident = re.search(r"Support reference: ([a-f0-9]{24})\.", body)
        require(incident is not None, "Public support reference missing")
        require(response.getheader("Location") is None, "Failure returned a pass")
    records = [line.split("SmartVisit registration failure ", 1)[1]
               for line in log.read_text().splitlines() if "SmartVisit registration failure " in line]
    require(records == [f"incident={incident.group(1)} category={category}"], "Unsafe or incorrect diagnostic record")
    for secret in (VISITOR, EMAIL, INVALID_KEY, "Fictional Diagnostic Host",
                   os.environ["DB_PASSWORD"], os.environ["FAULT_DB_PASSWORD"]):
        require(secret not in body and secret not in log.read_text(), "Registration failure disclosed sensitive data")
    require(counts() == "0:0:0:0", "Registration failure left partial records")
    print(f"PASS sanitized {category} failure with no partial writes")


def succeed(sessions, key):
    port = available_port()
    client = Client(port)
    with server(port, sessions, APP_PASS_CODE_KEY=key):
        ref, token, data = register(client, EMAIL, VISITOR)
        _, page = request_status(client, "/pass.php", 200, {"credential": token})
        ticket = json.loads(page)
        require(ticket["reference"] == ref and ticket["name"] == VISITOR, "Pass retrieval failed")
        require(bool(ticket["manual"]) == bool(key), "Manual code mode mismatch")
        response, _ = request_status(client, "/register.php", 303, data)
        require(response.getheader("Location").endswith(ref + "#" + token), "Replay produced a different pass")
    print(f"PASS {'manual-code' if key else 'QR-only'} registration, same-pass replay and protected pass retrieval")


def intake_modes(sessions):
    for flag in ("0", "1"):
        port = available_port()
        client = Client(port)
        with server(port, sessions, APP_REAL_VISITOR_INTAKE=flag):
            _, page = request_status(client, "/register.php", 200)
            require(("Test mode." in page) == (flag == "0"), "Intake mode notice mismatch")
            for email, status in (("invalid email", 422), ("", 303),
                                  ("fictional-smartvisit-fixture@gmail.com", 303 if flag == "1" else 422),
                                  ("fictional-smartvisit-fixture@example.org", 303 if flag == "1" else 422)):
                data = dict(csrf=csrf(page), submission=secrets.token_hex(16),
                            name=VISITOR, host="Fictional Host", purpose="Meeting", email=email)
                request_status(client, "/register.php", status, data)
    print("PASS default test intake, enabled ordinary email, optional email and invalid email")


def main():
    require(os.environ.get("DB_HOST") == "127.0.0.1" and os.environ.get("DB_NAME") == "smartvisit_test",
            "Only the dedicated loopback test database is allowed")
    require(counts() == "0:0:0:0", "Test database must be empty")
    with tempfile.TemporaryDirectory() as sessions:
        fail(sessions, "database_connection", DB_PORT="1")
        fail(sessions, "encryption_configuration", APP_PASS_CODE_KEY=INVALID_KEY)
        database("$db->exec('ALTER TABLE visits RENAME COLUMN contact_email TO fault_contact_email');")
        try:
            fail(sessions, "schema_compatibility", APP_PASS_CODE_KEY="")
        finally:
            database("$db->exec('ALTER TABLE visits RENAME COLUMN fault_contact_email TO contact_email');")
        # This account can insert the visitor, visit and manual code, but cannot insert the final audit event.
        fail(sessions, "database_permission", DB_USER="smartvisit_fault",
             DB_PASSWORD=os.environ["FAULT_DB_PASSWORD"])
        succeed(sessions, "")
        require(counts() == "1:1:0:1", "QR-only registration counts incorrect")
        succeed(sessions, "a" * 64)
        require(counts() == "2:2:1:2", "Enabled registration counts incorrect")
        intake_modes(sessions)


if __name__ == "__main__":
    main()
