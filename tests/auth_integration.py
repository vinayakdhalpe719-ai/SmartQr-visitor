"""Exercise staff authentication over HTTP against an isolated MySQL test database."""

import contextlib
import http.client
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import tempfile
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BIN", "php")
IDLE_SECONDS = 3
ATTEMPT_LIMIT = 12
WINDOW_SECONDS = 60
LOGIN = "/admin/login.php"
DASHBOARD = "/admin/dashboard.php"
LOGOUT = "/admin/logout.php"
OPERATIONS = (DASHBOARD, "/admin/visitors.php", "/admin/scanner.php")
RESTRICTED = ("/admin/accounts.php", "/admin/reports.php")


TEST_PASS_CODE_KEY = secrets.token_hex(32)


class Client:
    def __init__(self, port, cookie=None):
        self.port = port
        self.cookie = cookie

    def request(self, path, data=None, headers=None):
        headers = {} if headers is None else headers.copy()
        if self.cookie:
            headers["Cookie"] = self.cookie
        body = None
        if data is not None:
            body = urllib.parse.urlencode(data)
            headers["Content-Type"] = "application/x-www-form-urlencoded"

        connection = http.client.HTTPConnection("127.0.0.1", self.port, timeout=8)
        try:
            connection.request("POST" if body is not None else "GET", path, body, headers)
            response = connection.getresponse()
            content = response.read().decode()
            for name, value in response.getheaders():
                if name.lower() == "set-cookie" and value.startswith("SMARTVISITSESSID="):
                    cookie = value.split(";", 1)[0]
                    self.cookie = None if cookie.endswith("=deleted") else cookie
            return response, content
        finally:
            connection.close()


def require(condition, description):
    if not condition:
        raise AssertionError(description)


def request_status(client, path, expected, data=None, headers=None):
    response, body = client.request(path, data, headers)
    require(response.status == expected, f"{path}: expected {expected}, received {response.status} {body[:160]}")
    return response, body


def csrf(body):
    match = re.search(r'name="csrf" value="([a-f0-9]{64})"', body)
    require(match is not None, "CSRF token missing")
    return match.group(1)


def sign_in(client, email, password, status=303):
    _, page = request_status(client, LOGIN, 200)
    return request_status(client, LOGIN, status, {
        "email": email, "password": password, "csrf": csrf(page),
    })


@contextlib.contextmanager
def server(port, sessions, *, stderr=subprocess.DEVNULL, **settings):
    environment = dict(os.environ, AUTH_COOKIE_SECURE="0",
                       AUTH_IDLE_SECONDS=str(IDLE_SECONDS),
                       AUTH_LOGIN_LIMIT=str(ATTEMPT_LIMIT),
                       AUTH_LOGIN_WINDOW_SECONDS=str(WINDOW_SECONDS))
    environment.setdefault("APP_PASS_CODE_KEY", TEST_PASS_CODE_KEY)
    environment.setdefault("APP_REAL_VISITOR_INTAKE", "0")
    environment.update(settings)
    process = subprocess.Popen(
        [PHP, "-d", f"session.save_path={sessions}", "-d", "session.gc_probability=0",
         "-S", f"127.0.0.1:{port}", str(ROOT / "router.php")],
        cwd=ROOT, env=environment, stdout=subprocess.DEVNULL, stderr=stderr,
    )
    try:
        for _ in range(50):
            if process.poll() is not None:
                raise RuntimeError("PHP test server stopped during startup")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.1)
        else:
            raise RuntimeError("PHP test server did not start")
        yield
    finally:
        process.terminate()
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()


def database(statement, *arguments):
    script = "require 'config/database.php'; $db = connectDatabase(); " + statement
    return subprocess.check_output([PHP, "-r", script, "--", *arguments], cwd=ROOT, text=True).strip()


def create_account(email, name, role, password):
    subprocess.run([PHP, "scripts/create-admin.php", email, name, role],
                   input=password + "\n", text=True, cwd=ROOT, check=True, capture_output=True)


def main():
    require(re.fullmatch(r"smartvisit_test(?:_[a-z0-9]+)?", os.environ.get("DB_NAME", "")),
            "Use an isolated MySQL database called smartvisit_test or smartvisit_test_<suffix>.")
    require(database("echo $db->query('SELECT COUNT(*) FROM login_rate_limits')->fetchColumn();") == "0",
            "Use a test database with an empty login_rate_limits table.")
    report_floor = database("echo $db->query('SELECT COALESCE(MAX(id), 0) FROM activity_logs')->fetchColumn();")
    suffix = secrets.token_hex(8)
    admin_email = f"admin-{suffix}@example.test"
    guard_email = f"guard-{suffix}@example.test"
    password = secrets.token_urlsafe(32)
    display_name = '<script>alert("fixture")</script>'
    with socket.socket() as port_probe:
        port_probe.bind(("127.0.0.1", 0))
        port = port_probe.getsockname()[1]

    try:
        create_account(admin_email, display_name, "administrator", password)
        create_account(guard_email, "Test Security Guard", "security_guard", password)
        anonymous = Client(port)
        admin = Client(port)
        guard = Client(port)
        with tempfile.TemporaryDirectory() as sessions:
            with server(port, sessions):
                for route in OPERATIONS + RESTRICTED:
                    response, body = request_status(anonymous, route, 303)
                    require(response.getheader("Location") == "login.php" and not body,
                            "Unauthenticated route leaked content or used the wrong target")
                    require("no-store" in response.getheader("Cache-Control"), "Missing no-store header")
                for route in ("/", "/register.php", "/pass.php"):
                    request_status(anonymous, route, 200)
                print("PASS public routes, protected redirects and no-store")

                response, page = request_status(admin, LOGIN, 200)
                cookie_attributes = response.getheader("Set-Cookie")
                require("HttpOnly" in cookie_attributes and "SameSite=Lax" in cookie_attributes
                        and "; secure" not in cookie_attributes.lower(), "Unexpected local cookie attributes")
                original_id = admin.cookie
                request_status(admin, LOGIN, 403, {"email": admin_email, "password": password})
                response, _ = request_status(admin, LOGIN + "?next=https://example.test", 303, {
                    "email": admin_email, "password": password, "csrf": csrf(page),
                })
                require(response.getheader("Location") == "dashboard.php", "Login target was not fixed")
                require(admin.cookie and original_id != admin.cookie, "Login did not rotate the session ID")
                request_status(Client(port, original_id), DASHBOARD, 303)
                for route in OPERATIONS + RESTRICTED:
                    response, body = request_status(admin, route, 200)
                    require("no-store" in response.getheader("Cache-Control"), "Sensitive route is cacheable")
                    require(display_name not in body and "&lt;script&gt;" in body, "Display name was not escaped")
                print("PASS administrator access, login CSRF, session rotation, safe redirects and XSS escaping")

                guard_login, _ = sign_in(guard, guard_email, password)
                require(guard_login.getheader("Location") == "scanner.php", "Guard did not open the workspace")
                for route in OPERATIONS:
                    request_status(guard, route, 200)
                for route in RESTRICTED:
                    request_status(guard, route, 403)
                database("$s=$db->prepare(\"UPDATE admins SET role='security_guard' WHERE email=?\");$s->execute([$argv[1]]);", admin_email)
                request_status(admin, RESTRICTED[0], 403)
                print("PASS guard access, denied administrator routes and live role changes")

                request_status(guard, LOGOUT, 405)
                request_status(guard, LOGOUT, 403, {"csrf": "bad-token"})
                _, dashboard = request_status(guard, DASHBOARD, 200)
                logged_in_id = guard.cookie
                response, _ = request_status(guard, LOGOUT, 303, {"csrf": csrf(dashboard)})
                require(response.getheader("Location") == "login.php" and guard.cookie is None,
                        "Logout failed to expire cookie or redirect")
                request_status(Client(port, logged_in_id), DASHBOARD, 303)
                time.sleep(IDLE_SECONDS + 0.3)
                request_status(admin, DASHBOARD, 303)
                require(admin.cookie is None, "Idle session did not expire its cookie")
                print("PASS POST-only logout, logout CSRF, old-session rejection and idle timeout")

                bad = Client(port)
                cases = [
                    (admin_email, "incorrect-password"),
                    (f"missing-{suffix}@example.test", password),
                    ("", ""),
                    ("' OR 1=1 --", password),
                    (guard_email, "' OR 1=1 --"),
                    ("<script>alert(1)</script>", password),
                ]
                for email, submitted_password in cases:
                    _, body = sign_in(bad, email, submitted_password, 401)
                    require("Invalid email or password." in body and "<script>alert(1)</script>" not in body,
                            "Invalid credentials response exposed or reflected inputs")
                request_status(bad, LOGIN, 401, {"email[]": "x", "password[]": "y", "csrf": csrf(body)})
                for _ in range(ATTEMPT_LIMIT - 2 - len(cases) - 1):
                    sign_in(bad, guard_email, "incorrect-password", 401)
                response, _ = request_status(
                    Client(port, bad.cookie), LOGIN, 429,
                    {"email": guard_email, "password": password, "csrf": csrf(body)},
                    {"X-Forwarded-For": "192.0.2.55"},
                )
                require(int(response.getheader("Retry-After")) > 0, "No retry time on rate-limited response")
                print("PASS invalid, unknown, empty, array, SQL injection and XSS inputs")

            with server(port, sessions):
                sign_in(Client(port), guard_email, password, 429)
                database("$db->exec('UPDATE login_rate_limits SET expires_at = UNIX_TIMESTAMP() - 1');")
                sign_in(Client(port), guard_email, password)
                print("PASS rate limit persisted across restart, ignored spoofed forwarding and reset after window expiry")

            with server(port, sessions, AUTH_COOKIE_SECURE="1"):
                response, _ = request_status(Client(port), LOGIN, 200)
                require("; secure" in response.getheader("Set-Cookie").lower(), "Secure cookie flag missing")
            with server(port, sessions, DB_PASSWORD=secrets.token_hex(32)):
                outage = Client(port)
                _, page = request_status(outage, LOGIN, 200)
                _, error = request_status(outage, LOGIN, 503, {
                    "email": admin_email, "password": password, "csrf": csrf(page),
                })
                require(error == "Staff access is temporarily unavailable. Please try again later.",
                        "Raw database error exposed")
            print("PASS Secure cookie setting and sanitized database outage response")

        actions = database(
            "$s=$db->prepare('SELECT GROUP_CONCAT(DISTINCT action) FROM activity_logs WHERE id>?');"
            "$s->execute([$argv[1]]);echo $s->fetchColumn();", report_floor,
        )
        expected_actions = {"auth_login_success", "auth_login_failed", "auth_login_rate_limited",
                            "auth_logout", "auth_session_expired"}
        require(expected_actions <= set(actions.split(",")), "Expected authentication events were not recorded")
        print("PASS authentication audit events")
    finally:
        database(
            "$s=$db->prepare('DELETE FROM admins WHERE email IN (?, ?)');$s->execute([$argv[1],$argv[2]]);"
            "$s=$db->prepare(\"DELETE FROM activity_logs WHERE id>? AND action LIKE 'auth_%'\");"
            "$s->execute([$argv[3]]);"
            "$s=$db->prepare('DELETE FROM login_rate_limits WHERE client_key=?');"
            "$s->execute([hash('sha256',inet_pton('127.0.0.1'),true)]);",
            admin_email, guard_email, report_floor,
        )


if __name__ == "__main__":
    main()
