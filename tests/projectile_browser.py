"""Browser test for assessment/libs/projectile.php.

Renders the real library output into tests/projectile_harness.php and drives it
with Playwright. Needs python3 playwright, plus php or podman to render the page.

  python3 tests/projectile_browser.py [screenshot.png]
"""
import math
import os
import shutil
import subprocess
import sys
import tempfile

from playwright.sync_api import sync_playwright

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
failures = 0


def check(cond, msg):
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg)
    if not cond:
        failures += 1


def render():
    if shutil.which("php"):
        cmd = ["php", "tests/projectile_harness.php"]
    else:
        cmd = ["podman", "run", "--rm", "-v", ROOT + ":/app:Z", "-w", "/app",
               "docker.io/library/php:8.4-apache-bookworm", "php", "tests/projectile_harness.php"]
    return subprocess.run(cmd, cwd=ROOT, check=True, capture_output=True, text=True).stdout


def rng(v0, ang):
    return v0 * v0 * math.sin(math.radians(2 * ang)) / 9.8


def dark_pixels(page, sim, box):
    # count non-white pixels inside a canvas rectangle (x, y, w, h in canvas px)
    return page.evaluate(
        """([sim, box]) => {
          const c = document.querySelectorAll('.projsim canvas')[sim];
          const d = c.getContext('2d').getImageData(box[0], box[1], box[2], box[3]).data;
          let n = 0;
          for (let i = 0; i < d.length; i += 4) { if (d[i] < 240 || d[i+1] < 240 || d[i+2] < 240) n++; }
          return n;
        }""", [sim, box])


html = render()
path = os.path.join(tempfile.mkdtemp(), "harness.html")
open(path, "w").write(html)
shot = sys.argv[1] if len(sys.argv) > 1 else None

with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page(viewport={"width": 760, "height": 1500})
    errors = []
    page.on("pageerror", lambda e: errors.append(str(e)))
    page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
    page.goto("file://" + path)

    sims = page.locator(".projsim")
    check(sims.count() == 3, "three sims rendered")
    check(not errors, "no page or console errors on load: %s" % errors)

    a_slider = sims.nth(0).locator("input[type=range]")
    a_box = page.locator("#qn0")
    check(a_box.input_value() == "", "A: answer box stays empty until the student acts")
    check(a_slider.input_value() == "45", "A: slider starts at 45")

    # slider -> box, with events a framework would observe
    a_slider.fill("30")
    check(a_box.input_value() == "30", "A: moving the slider writes the angle into the answer box")
    ev = page.evaluate("events")
    check(ev.get("qn0:input", 0) >= 1 and ev.get("qn0:change", 0) >= 1, "A: input and change events fired on the box: %s" % ev)
    check("30" in sims.nth(0).locator("[data-role=angle]").inner_text(), "A: angle readout follows the slider")

    # box -> slider (keyboard users typing the angle)
    a_box.fill("50")
    a_box.dispatch_event("input")
    check(a_slider.input_value() == "50", "A: typing in the answer box moves the slider")
    a_box.fill("999")
    a_box.dispatch_event("input")
    check(a_slider.input_value() == "50", "A: an out-of-range typed angle is ignored")
    a_box.fill("50")
    a_box.dispatch_event("input")

    # launch: wait for the animation to finish
    before = dark_pixels(page, 0, [0, 0, 640, 280])
    sims.nth(0).locator("[data-role=launch]").click()
    status = sims.nth(0).locator("[data-role=status]")
    page.wait_for_function("document.querySelector('.projsim [data-role=status]').textContent.indexOf('landed') >= 0", timeout=8000)
    text = status.inner_text()
    landed = float(text.split("landed")[1].split("m")[0])
    check(abs(landed - rng(20, 50)) < 0.06, "A: sim lands %.1f m, physics says %.1f m" % (landed, rng(20, 50)))
    check(a_box.input_value() == "50", "A: launching keeps the angle in the answer box")
    after = dark_pixels(page, 0, [0, 0, 640, 280])
    check(after > before + 200, "A: canvas drew a trajectory (%d -> %d dark pixels)" % (before, after))
    check(dark_pixels(page, 0, [0, 244, 640, 12]) > 50, "A: ground and target zone are drawn")

    # restore
    b_slider = sims.nth(1).locator("input[type=range]")
    check(b_slider.input_value() == "62.5", "B: reopens at the saved angle")
    check("62.5" in sims.nth(1).locator("[data-role=angle]").inner_text(), "B: readout shows the saved angle")
    check(page.locator("#qn1").input_value() == "62.5", "B: restoring does not rewrite the box")
    check("qn1:change" not in page.evaluate("events"), "B: restoring fires no change event (no false dirty flag)")

    # multipart box index
    sims.nth(2).locator("input[type=range]").fill("20")
    check(page.locator("#qn3001").input_value() == "20", "C: multipart sim writes to qn3001")
    check(page.locator("#qn0").input_value() == "50" and page.locator("#qn1").input_value() == "62.5",
          "C: other boxes untouched")

    # running init twice must not double-bind
    n = page.evaluate("events")["qn0:change"]
    page.evaluate("runInit()")
    a_slider.fill("40")
    check(page.evaluate("events")["qn0:change"] == n + 1, "re-running initstack does not bind handlers twice")

    # reduced motion finishes at once
    ctx = browser.new_context(reduced_motion="reduce", viewport={"width": 760, "height": 1500})
    rpage = ctx.new_page()
    rpage.goto("file://" + path)
    rpage.locator(".projsim").nth(0).locator("input[type=range]").fill("35")
    rpage.locator(".projsim").nth(0).locator("[data-role=launch]").click()
    t = rpage.locator(".projsim").nth(0).locator("[data-role=status]").inner_text()
    check("landed" in t, "reduced motion: result shown immediately")

    if shot:
        page.screenshot(path=shot, full_page=True)
    check(not errors, "no page or console errors after interaction: %s" % errors)
    browser.close()

print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
sys.exit(1 if failures else 0)
