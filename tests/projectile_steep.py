"""Does the projectile ever leave the canvas? Launches at steep angles and checks
that the red projectile marker at the top of its arc is still inside the frame.

  python3 tests/projectile_steep.py [outdir]    (writes steep_<angle>.png when outdir is given)
"""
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


if shutil.which("php"):
    cmd = ["php", "tests/projectile_harness.php"]
else:
    cmd = ["podman", "run", "--rm", "-v", ROOT + ":/app:Z", "-w", "/app",
           "docker.io/library/php:8.4-apache-bookworm", "php", "tests/projectile_harness.php"]
html = subprocess.run(cmd, cwd=ROOT, check=True, capture_output=True, text=True).stdout
path = os.path.join(tempfile.mkdtemp(), "h.html")
open(path, "w").write(html)
outdir = sys.argv[1] if len(sys.argv) > 1 else None

# The harness has sim A (v0 20, from the ground) and sim B (v0 20, launcher 3 m up)
with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(reduced_motion="reduce", viewport={"width": 760, "height": 1500})
    page = ctx.new_page()
    page.goto("file://" + path)
    for sim, label in ((0, "ground"), (1, "3 m platform")):
        box = page.locator("#qn%d" % sim)
        for angle in (65, 75, 85, 90):
            box.fill(str(angle))
            box.dispatch_event("input")
            page.locator(".projsim").nth(sim).locator("[data-role=launch]").click()
            # find the highest dark pixel of the blue trajectory (rgb ~ 42,75,215) and the canvas top margin
            top = page.evaluate("""(sim) => {
              const c = document.querySelectorAll('.projsim canvas')[sim];
              const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
              for (let y = 0; y < c.height; y++) for (let x = 0; x < c.width; x++) {
                const i = (y * c.width + x) * 4;
                if (d[i] < 120 && d[i+1] < 140 && d[i+2] > 150) return y;   /* blue path */
              }
              return -1;
            }""", sim)
            check(top >= 3, "%s, %d deg: top of the arc is at y=%d, inside the canvas (needs >= 3)" % (label, angle, top))
            if outdir and angle in (85, 90):
                os.makedirs(outdir, exist_ok=True)
                page.locator(".projsim").nth(sim).screenshot(path=os.path.join(outdir, "steep_%s_%d.png" % (sim, angle)))
    browser.close()

print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
sys.exit(1 if failures else 0)
