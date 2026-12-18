"""End to end: real question engine -> real browser -> real scorer.

For several seeds of the sample question in docs/projectile-sim.md:
  1. the engine renders what a student is sent (markup plus extracted scripts);
  2. a browser replays it the way the assessment client does (window.eval each
     script, then drain initstack) and a "student" interacts with it;
  3. whatever the student leaves in the answer box goes back through the real scorer.

Checks that the browser physics and the server physics agree, that both correct
angles score, and that a wrong one does not. Needs python3 playwright and podman
(the engine needs the app image's PHP extensions).

  python3 tests/projectile_e2e.py [screenshot.png]
"""
import json
import os
import subprocess
import sys

from playwright.sync_api import sync_playwright

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
IMAGE = os.environ.get("APP_IMAGE", "localhost/studio-release-app:latest")
failures = 0


def check(cond, msg):
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg)
    if not cond:
        failures += 1


def php(*args):
    cmd = ["podman", "run", "--rm", "-v", ROOT + ":/app:Z", "-w", "/app", "--entrypoint", "php", IMAGE,
           "tests/projectile_e2e.php", *args]
    return json.loads(subprocess.run(cmd, check=True, capture_output=True, text=True).stdout)


# the assessment client runs each question script with window.eval, then drains initstack
CLIENT = """(scripts) => {
  window.initstack = [];
  scripts.forEach(function (s) {
    if (s[0] === 'code') { window.eval(s[1]); }
    for (var i = 0; i < initstack.length; i++) { initstack[i](); }
    initstack.length = 0;
  });
}"""

SEEDS = [10010, 50110, 100370]
shot = sys.argv[1] if len(sys.argv) > 1 else None

with sync_playwright() as p:
    browser = p.chromium.launch()
    for seed in SEEDS:
        data = php("render", str(seed))
        cfg, roots = data["cfg"], data["roots"]
        print("\nseed %d: v0=%s target=%s tol=%s roots=%s" % (seed, cfg["v0"], cfg["target"], cfg["tol"], roots))
        check(not data["errors"], "engine rendered without errors")

        page = browser.new_page(viewport={"width": 760, "height": 560})
        errors = []
        page.on("pageerror", lambda e: errors.append(str(e)))
        page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        page.set_content("<!doctype html><html><body style='font-family:sans-serif;max-width:700px;margin:1em auto'>"
                         "<style>.sr-only{position:absolute;left:-9999px}</style>" + data["html"] + "</body></html>")
        page.evaluate(CLIENT, data["scripts"])
        check(not errors, "client replay produced no errors: %s" % errors)
        check(page.locator(".projsim canvas").count() == 1, "sim is on the page after the client replay")

        box = page.locator("#qn0")
        status = page.locator(".projsim [data-role=status]")
        slider = page.locator(".projsim input[type=range]")

        def shoot(angle_text):
            """A student types an angle, launches, and waits for the shot to land."""
            status.evaluate("el => el.textContent = ''")
            box.fill(angle_text)
            box.dispatch_event("input")
            page.locator(".projsim [data-role=launch]").click()
            page.wait_for_function("document.querySelector('.projsim [data-role=status]').textContent.indexOf('landed') >= 0",
                                   timeout=8000)
            landed = float(status.inner_text().split("landed")[1].split("m")[0])
            return landed, box.input_value()

        # both correct angles
        for r in roots:
            landed, left_in_box = shoot(str(r))
            check(abs(landed - cfg["target"]) <= cfg["tol"] + 0.06,
                  "angle %s: browser shot landed %.1f m, target %s +/- %s" % (r, landed, cfg["target"], cfg["tol"]))
            check(left_in_box == str(r), "angle %s: the box still holds %s after launching" % (r, left_in_box))
            check(php("score", str(seed), left_in_box)["score"] == 1, "angle %s: real scorer gives full marks" % r)
            if shot and seed == SEEDS[0] and r == roots[0]:
                page.screenshot(path=shot)

        # a miss
        landed, left_in_box = shoot("5")
        check(abs(landed - cfg["target"]) > cfg["tol"], "angle 5: browser shot lands %.1f m, outside the zone" % landed)
        check(php("score", str(seed), left_in_box)["score"] == 0, "angle 5: real scorer gives no credit")

        # slider only (no typing): the slider writes the same value the scorer sees
        for r in roots:
            step = round(r * 2) / 2  # the slider moves in 0.5 degree steps
            slider.fill("%g" % step)
            got = box.input_value()
            check(got == "%g" % step, "slider at %g writes %s to the box" % (step, got))
            res = php("score", str(seed), got)
            check(res["score"] == 1 and not res["noise"],
                  "slider step %g (nearest to root %s) scores through the real scorer" % (step, r))
        check(not errors, "no errors after interaction: %s" % errors)
        page.close()
    browser.close()

print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
sys.exit(1 if failures else 0)
