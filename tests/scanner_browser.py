"""Chromium workstation checks against local fictional fixtures."""

from os import environ
from pathlib import Path
from time import perf_counter


def exercise_station(browser, base, email, password, create_pass):
    output = environ.get("SMARTVISIT_STATION_SCREENSHOTS")
    station_url = base + "/admin/scanner.php"
    elapsed = []
    no_js = browser.new_page(java_script_enabled=False)
    no_js.goto(base + "/admin/login.php")
    no_js.get_by_label("Email").fill(email)
    no_js.get_by_label("Password").fill(password)
    no_js.get_by_role("button", name="Sign in").click()
    no_js.goto(station_url)
    no_js.get_by_label("Pass code").fill(create_pass())
    no_js.get_by_role("button", name="Verify pass").click()
    no_js.get_by_role("button", name="Confirm approval").wait_for()
    no_js.close()

    for width in (390, 1440):
        page = browser.new_page(viewport={"width": width, "height": 900}, reduced_motion="reduce")
        page.goto(base + "/admin/login.php")
        page.get_by_label("Email").fill(email)
        page.get_by_label("Password").fill(password)
        page.get_by_role("button", name="Sign in").click()
        page.goto(station_url)
        original = page.evaluate("performance.timeOrigin")

        def screenshot(state):
            if output:
                page.screenshot(path=str(Path(output) / f"station-{state}-{width}.png"), full_page=True)

        screenshot("ready")
        page.evaluate("""() => {
            navigator.mediaDevices.getUserMedia = async () => {
                throw new DOMException('Test denial', 'NotAllowedError');
            };
        }""")
        page.get_by_role("button", name="Start camera").click()
        page.get_by_text("Could not open the camera.", exact=False).wait_for()
        screenshot("denied")
        input_box = page.get_by_label("Pass code")
        input_box.fill("f" * 64)
        input_box.press("Enter")
        page.get_by_text("Pass not recognized.").wait_for()
        assert page.locator("[data-feedback]").get_attribute("role") == "status"
        screenshot("invalid")

        code = create_pass()
        started = perf_counter()
        input_box.fill(code)
        input_box.press("Enter")
        page.get_by_text("Valid pass. Staff approval", exact=False).wait_for()
        verified_seconds = perf_counter() - started
        assert page.evaluate("document.activeElement.matches('[data-result-message]')")
        assert code not in page.content()
        screenshot("approval-required")
        page.get_by_role("button", name="Confirm approval").click()
        page.get_by_text("Approval recorded.", exact=False).wait_for()
        screenshot("verified")
        check_in_started = perf_counter()

        if width == 390:
            def lose_response(route):
                response = route.fetch()
                assert response.status == 200
                route.abort()

            page.route(station_url, lose_response, times=1)
            page.get_by_role("button", name="Confirm check-in").click()
            page.get_by_text("Outcome unknown.", exact=False).wait_for()
            assert page.get_by_role("button", name="Confirm check-in").is_disabled()
            page.get_by_role("button", name="Check current state").click()
            page.get_by_text("Current visit state refreshed.").wait_for()
            page.locator(".station-state").filter(has_text="Checked in").wait_for()
        else:
            page.get_by_role("button", name="Confirm check-in").click()
            page.get_by_text("Check-in recorded.").wait_for()
        check_in_seconds = perf_counter() - check_in_started
        screenshot("check-in")
        page.get_by_role("button", name="Confirm checkout").click()
        page.get_by_text("Checkout recorded.").wait_for()
        screenshot("checkout")
        page.get_by_role("button", name="Next visitor").click()
        page.get_by_text("Ready for the next visitor.").wait_for()
        assert page.evaluate("performance.timeOrigin") == original, "Workspace reloaded"
        elapsed.append((width, verified_seconds, check_in_seconds))

        # A local canvas stream supplies frames. QR recognition is stubbed here to
        # exercise capture continuity separately from the real decoder regression.
        code = create_pass()
        page.evaluate("""code => {
            window.cameraStarts = 0;
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 160;
            document.body.append(canvas);
            canvas.hidden = true;
            const ctx = canvas.getContext('2d');
            window.setInterval(() => ctx.fillRect(0, 0, 160, 160), 80);
            navigator.mediaDevices.getUserMedia = async options => {
                window.cameraStarts++;
                window.selectedFixtureCamera = options.video.deviceId?.exact;
                return canvas.captureStream(15);
            };
            navigator.mediaDevices.enumerateDevices = async () => [
                {kind: 'videoinput', deviceId: 'a', label: 'Fixture camera A'},
                {kind: 'videoinput', deviceId: 'b', label: 'Fixture camera B'}
            ];
            window.jsQR = () => ({data: code});
        }""", code)
        verifications = []
        page.on("request", lambda request: verifications.append(request)
                if request.method == "POST" and 'name="code"' in (request.post_data or "") else None)
        page.get_by_role("button", name="Start camera").click()
        page.get_by_text("Valid pass. Staff approval", exact=False).wait_for()
        device_selector = page.get_by_role("combobox", name="Camera device", exact=True)
        device_selector.wait_for()
        page.get_by_role("button", name="Next visitor").click()
        page.get_by_text("Ready for the next visitor.").wait_for()
        page.wait_for_timeout(650)  # More than three polling intervals on a held frame.
        assert len(verifications) == 1
        assert page.evaluate("window.cameraStarts") == 1
        assert page.locator("video").is_visible()
        device_selector.select_option("b")
        page.wait_for_function("window.cameraStarts === 2 && window.selectedFixtureCamera === 'b'")
        page.get_by_role("button", name="Stop camera").click()
        assert page.locator("video").evaluate("video => video.srcObject === null")

        page.evaluate("""() => {
            navigator.mediaDevices.getUserMedia = async () => {
                throw new DOMException('Test missing device', 'NotFoundError');
            };
        }""")
        page.get_by_role("button", name="Start camera").click()
        page.get_by_text("No camera is available.", exact=False).wait_for()
        page.close()

    print("PASS Chromium station flow, lost response reconciliation, camera continuity and duplicate suppression")
    print("Automated Chromium actions (mobile check-in includes forced reconciliation): " +
          ", ".join(f"{width}px verify {verify:.2f}s, check-in {check_in:.2f}s"
                    for width, verify, check_in in elapsed))


def exercise_manual_mode(browser, base, disabled_base, email, password, fixture, rate_limit, expire_ticket, reject):
    scanner_path = "/admin/scanner.php"
    station_url = base + scanner_path
    output = environ.get("SMARTVISIT_PHASE4B_SCREENSHOTS")
    page = browser.new_page(reduced_motion="reduce")
    page.goto(base + "/admin/login.php")
    page.get_by_label("Email").fill(email)
    page.get_by_label("Password").fill(password)
    page.get_by_role("button", name="Sign in").click()
    page.wait_for_url("**/admin/dashboard.php")
    page.goto(station_url)
    input_box = page.get_by_label("Pass code", exact=True)
    keyboard = page.get_by_role("button", name="Full credential keyboard")
    verify = page.get_by_role("button", name="Verify pass")
    result = page.locator("[data-result]")
    assert page.locator('[data-verify] input[name="code"]').count() == 1
    contrast = page.locator("#station-code-help").evaluate("""help => {
        function lightness(cssColor) {
            const channels = cssColor.match(/[0-9.]+/g).slice(0, 3).map(channel => Number(channel) / 255);
            return channels.reduce((sum, channel, index) => sum + [0.2126, 0.7152, 0.0722][index] *
                (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4), 0);
        }
        const foreground = lightness(getComputedStyle(help).color);
        const background = lightness(getComputedStyle(help.closest('[data-workspace]')).backgroundColor);
        return (Math.max(foreground, background) + 0.05) / (Math.min(foreground, background) + 0.05);
    }""")
    assert contrast >= 4.5, "Manual instructions have insufficient contrast"

    def capture(state, width):
        if output:
            assert input_box.input_value() == ""
            page.screenshot(path=str(Path(output) / f"scanner-{state}-{width}.png"), full_page=True)

    for width in (320, 360, 390, 768, 1440):
        page.set_viewport_size({"width": width, "height": 900})
        assert page.evaluate("document.documentElement.scrollWidth === innerWidth")
        for control in (keyboard, input_box, verify):
            assert control.bounding_box()["height"] >= 44
        if width in (390, 1440):
            capture("ready", width)

    keyboard.focus()
    page.keyboard.press("Space")
    assert input_box.get_attribute("inputmode") == "text"
    assert input_box.evaluate("input => document.activeElement === input")
    keyboard.focus()
    page.keyboard.press("Enter")
    assert input_box.get_attribute("inputmode") == "numeric"

    code = "00000481"
    _, full = fixture(code, "active")
    requests = []
    page.on("request", lambda request: requests.append(request.url)
            if request.method == "POST" and request.url == station_url else None)
    input_box.press_sequentially(code)
    page.locator("[data-verify]").evaluate("form => { form.requestSubmit(); form.requestSubmit(); }")
    result.get_by_text("Approval required", exact=True).wait_for()
    assert requests == [station_url]
    assert input_box.input_value() == "" and code not in page.content() and full not in page.content()
    assert page.evaluate("document.activeElement.matches('[data-result-message]')")
    assert result.get_by_role("button", name="Confirm check-in").count() == 0
    for width in (320, 360, 390, 768, 1440):
        page.set_viewport_size({"width": width, "height": 900})
        assert page.evaluate("document.documentElement.scrollWidth === innerWidth")
        if width in (390, 1440):
            capture("review", width)

    session = next(cookie for cookie in page.context.cookies() if cookie["name"] == "SMARTVISITSESSID")
    expire_ticket(f'SMARTVISITSESSID={session["value"]}')
    result.get_by_role("button", name="Confirm approval").click()
    result.get_by_text("Confirmation expired or already used.", exact=False).wait_for()
    result.get_by_role("button", name="Confirm approval").click()
    result.get_by_text("Approval recorded.", exact=False).wait_for()
    result.get_by_role("button", name="Confirm check-in").click()
    result.get_by_text("Check-in recorded.").wait_for()
    result.get_by_role("button", name="Confirm checkout").click()
    result.get_by_text("Checkout recorded.").wait_for()
    result.get_by_role("button", name="Next visitor").click()
    result.get_by_text("Ready for the next visitor.").wait_for()
    assert input_box.get_attribute("inputmode") == "numeric"

    def verify_entry(value, status):
        input_box.fill(value)
        with page.expect_response(lambda response: response.url == station_url and response.request.method == "POST") as received:
            input_box.press("Enter")
        assert received.value.status == status

    fixture("00000482", "expired")
    fixture("00000483", "revoked")
    for wrong in ("00000480", "00000482", "00000483"):
        verify_entry(wrong, 404)
        result.get_by_text("Pass not recognized.", exact=True).wait_for()
        result.get_by_text("Try the original QR", exact=False).wait_for()
        assert page.evaluate("document.activeElement.matches('[data-result-message]')")

    _, legacy_qr = fixture("00000484", "active")
    rate_limit(True)
    try:
        verify_entry("00000484", 429)
        result.get_by_text("Manual lookup temporarily unavailable.", exact=False).wait_for()
        result.get_by_text("Try the original QR", exact=False).wait_for()
        page.context.grant_permissions(["clipboard-read", "clipboard-write"], origin=base)
        page.evaluate("text => navigator.clipboard.writeText(text)", legacy_qr)
        input_box.focus()
        page.keyboard.press("Control+v")
        assert input_box.input_value() == legacy_qr
        assert input_box.get_attribute("inputmode") == "text"
        input_box.press("Enter")
        result.get_by_text("Approval required", exact=True).wait_for()
    finally:
        rate_limit(False)

    stale_ref, _ = fixture("00000485", "active")
    verify_entry("00000485", 200)
    result.get_by_text("Approval required", exact=True).wait_for()
    reject(stale_ref)
    result.get_by_role("button", name="Confirm approval").click()
    result.get_by_text("Rejected visit.", exact=False).wait_for()
    verify_entry("00000485", 404)
    result.get_by_text("Pass not recognized.", exact=True).wait_for()
    assert page.evaluate("localStorage.length === 0 && sessionStorage.length === 0")
    page.close()

    disabled = browser.new_page()
    disabled.goto(disabled_base + "/admin/login.php")
    disabled.get_by_label("Email").fill(email)
    disabled.get_by_label("Password").fill(password)
    disabled.get_by_role("button", name="Sign in").click()
    disabled.wait_for_url("**/admin/dashboard.php")
    disabled.goto(disabled_base + scanner_path)
    assert not disabled.locator("[data-keyboard]").count()
    disabled_input = disabled.get_by_label("Full QR credential", exact=True)
    disabled_input.fill("00000484")
    disabled_input.press("Enter")
    disabled.get_by_text("Pass not recognized.", exact=True).wait_for()
    disabled_input.fill(legacy_qr)
    disabled_input.press("Enter")
    disabled.get_by_role("button", name="Confirm approval").wait_for()
    disabled.close()
    rate_limit(False)
    print("PASS Chromium short-code input, ticket expiry, duplicate submits, rejection, rate limits, paste, fallback and five viewport widths")
