"""Protected ticket and printed QR checks against disposable fictional fixtures."""

import base64
import os
from pathlib import Path
import subprocess
import tempfile


def exercise_pass(browser, base, disabled_base, ticket_link, qr, manual):
    page = browser.new_page(reduced_motion="reduce")
    page.context.grant_permissions(["clipboard-read", "clipboard-write"], origin=base)
    endpoint = base + "/pass.php"
    page.goto(ticket_link)
    code = page.locator("[data-pass-code]")
    disclosure = page.get_by_text("Can't scan the QR?", exact=True)
    disclosure.wait_for()
    assert not code.is_visible()
    assert not page.get_by_text("Staff sign-in").count()
    disclosure.focus()
    page.keyboard.press("Enter")
    code.wait_for()
    assert code.text_content() == manual
    assert page.get_by_text("Awaiting approval", exact=False).is_visible()
    for width in (320, 360, 390, 768, 1440):
        page.set_viewport_size({"width": width, "height": 900})
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
    copy = page.get_by_role("button", name="Copy code")
    copy.focus()
    page.keyboard.press("Enter")
    page.get_by_text("Manual code copied.").wait_for()
    assert page.evaluate("navigator.clipboard.readText()") == manual
    page.evaluate("navigator.clipboard.writeText('')")
    before = page.locator("[data-ticket-code-expiry]").text_content()
    with page.expect_response(lambda response: response.url == endpoint and response.request.method == "POST") as request:
        page.get_by_role("button", name="Refresh pass status").click()
    metadata = request.value.json()
    assert page.locator("[data-ticket-code-expiry]").text_content() == before
    remaining = page.locator("[data-countdown]").text_content().split()[0]
    minutes, seconds = map(int, remaining.split(":"))
    assert abs(minutes * 60 + seconds - (metadata["manual"]["expiry_epoch"] - metadata["server_time"])) <= 2
    assert request.value.headers["cache-control"] == "no-store, private"
    assert request.value.headers["referrer-policy"] == "no-referrer"
    assert page.evaluate("localStorage.length === 0 && sessionStorage.length === 0")

    page.evaluate("() => { window.printInvocations = 0; window.print = () => { window.printInvocations++; }; }")
    page.get_by_role("button", name="Print or save PDF").click()
    invocations = page.evaluate("window.printInvocations")
    assert invocations == 1, invocations
    page.emulate_media(media="print")
    assert not code.is_visible()
    assert page.get_by_text("Saved status snapshot.", exact=False).is_visible()
    with tempfile.TemporaryDirectory() as directory:
        pdf = Path(directory) / "ticket.pdf"
        page.pdf(path=pdf, format="A4")
        description = subprocess.check_output(["pdftotext", str(pdf), "-"], text=True)
        assert "Saved status snapshot" in description and manual not in description
        subprocess.run(["pdftoppm", "-singlefile", "-r", "150", "-png", str(pdf),
                        str(Path(directory) / "raster")], check=True)
        raster = base64.b64encode((Path(directory) / "raster.png").read_bytes()).decode()
        page.add_script_tag(url=base + "/assets/js/vendor/jsQR.js")
        decoded = page.evaluate("""async raster => {
            const image = new Image();
            image.src = 'data:image/png;base64,' + raster;
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = image.naturalWidth;
            canvas.height = image.naturalHeight;
            const context = canvas.getContext('2d');
            context.drawImage(image, 0, 0);
            return jsQR(context.getImageData(0, 0, canvas.width, canvas.height).data,
                        canvas.width, canvas.height)?.data;
        }""", raster)
        assert decoded == qr, "Printed PDF QR did not decode"

    output = os.environ.get("SMARTVISIT_PHASE4C_SCREENSHOTS")
    if output:
        redact = [page.locator(".ticket-qr img")]
        page.screenshot(path=str(Path(output) / "pass-print.png"), full_page=True, mask=redact, mask_color="#d9ccba")
        page.emulate_media(media="screen")
        disclosure.click()
        for width in (390, 1440):
            page.set_viewport_size({"width": width, "height": 900})
            page.screenshot(path=str(Path(output) / f"pass-{width}.png"), full_page=True, mask=redact, mask_color="#d9ccba")
        page.set_viewport_size({"width": 390, "height": 900})
        disclosure.click()
        page.screenshot(path=str(Path(output) / "pass-manual-390.png"), full_page=True,
                        mask=[*redact, code], mask_color="#d9ccba")
    page.emulate_media(media="screen")
    page.route(endpoint, lambda route: route.abort(), times=1)
    page.get_by_role("button", name="Refresh pass status").click()
    page.get_by_text("Temporarily unable to verify status.", exact=False).wait_for()
    assert not code.is_visible()
    page.get_by_role("button", name="Refresh pass status").click()
    code.wait_for()
    page.close()

    disabled = browser.new_page()
    disabled.goto(ticket_link.replace(base, disabled_base, 1))
    disabled.get_by_text("Can't scan the QR?", exact=True).click()
    disabled.get_by_text("Manual code unavailable.", exact=False).wait_for()
    assert disabled.locator(".ticket-qr img").is_visible()
    disabled.close()
    no_js = browser.new_page(java_script_enabled=False)
    no_js.goto(ticket_link)
    assert no_js.get_by_text("with JavaScript enabled", exact=False).is_visible()
    assert not no_js.locator("[data-ticket-body]").is_visible()
    no_js.close()
    print("PASS visitor ticket keyboard, countdown, copy, refresh, fallback, network, print click and PDF QR decode")
