"""Live-app checks for the projectile sim, run as a student in the real assess2 client.
Started by projectile_live.sh, which builds the stack and sets the PROJV_* environment.

Each scenario starts from a fresh attempt, and the app draws a new random problem every time.
"""
import json
import math
import os
import re
import subprocess
import sys

from playwright.sync_api import sync_playwright

BASE = os.environ["PROJV_BASE"]
PW = os.environ["PROJV_STUPW"]
DB = os.environ["PROJV_DB"]
APP = os.environ["PROJV_APP"]
CTR = os.environ.get("DOCKER", "podman")  # the same switch the shell scripts honor; sim_live_lib.py reads it too
IDS = json.loads(os.environ["PROJV_IDS"])
SHOTS = os.environ.get("PROJV_SHOTS")
# Same switches as sim_live_lib.py: PROJV_BROWSER, PROJV_BROWSER_PATH, PROJV_VIEWPORT (WxH)
BROWSER = os.environ.get("PROJV_BROWSER", "chromium")
VIEWPORT = dict(zip(("width", "height"), (int(v) for v in os.environ.get("PROJV_VIEWPORT", "1000x1300").split("x"))))
DEVICE = os.environ.get("PROJV_DEVICE")  # a Playwright device name to emulate, as in sim_live_lib.py
DEVICES = {}
CID, AID, STUID = IDS["cid"], IDS["aid"], IDS["stuid"]
ASSESS = "%s/assess2/?cid=%d&aid=%d" % (BASE, CID, AID)
failures = 0


def check(cond, msg):
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg, flush=True)
    if not cond:
        failures += 1


def sql(q):
    return subprocess.run([CTR, "exec", DB, "sh", "-c",
                           'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Nse "%s"' % q],
                          capture_output=True, text=True, check=True).stdout.strip()


def server_record():
    """What the server itself stored for the student: score, and whether an unsubmitted 40 is in the record."""
    php = ("require '/var/www/html/config.php';"
           "$r=$DBH->query('SELECT scoreddata,score FROM imas_assessment_records WHERE assessmentid=%d AND userid=%d')->fetch(PDO::FETCH_ASSOC);"
           "$d=gzuncompress($r['scoreddata']);"
           "echo json_encode(['score'=>(float)$r['score'],'autosave'=>strpos($d,'autosave')!==false,"
           "'has40'=>(bool)preg_match('/[\\\\\\\\\"]40[\\\\\\\\\"]/',$d)]);") % (AID, STUID)
    out = subprocess.run([CTR, "exec", APP, "php", "-r", php], capture_output=True, text=True).stdout
    return json.loads(out)


def roots(v0, d):
    th1 = 0.5 * math.degrees(math.asin(min(1, d * 9.8 / (v0 * v0))))
    return sorted({round(th1, 1), round(90 - th1, 1)})


def fresh_attempt():
    sql("DELETE FROM imas_assessment_records WHERE assessmentid=%d" % AID)


def shot(page, name):
    if SHOTS:
        page.screenshot(path=os.path.join(SHOTS, name))


class Student:
    def __init__(self, browser):
        self.ctx = browser.new_context(**DEVICES[DEVICE]) if DEVICE else None
        self.page = self.ctx.new_page() if DEVICE else browser.new_page(viewport=VIEWPORT)
        self.errs, self.calls = [], []
        self.page.on("pageerror", lambda e: self.errs.append("pageerror: " + str(e)))
        self.page.on("console", lambda m: self.errs.append("console: " + m.text[:200]) if m.type == "error" else None)
        self.page.on("request", lambda r: self.calls.append(r.url.replace(BASE, "").split("?")[0])
                     if "/assess2/" in r.url and "/vue/" not in r.url and r.method == "POST" else None)
        self.page.goto(BASE + "/index.php")
        self.page.fill("input[name=username]", "projstu")
        self.page.fill("input[name=password]", PW)
        self.page.locator("form").first.evaluate("f => f.submit()")
        # Wait until the sign-in form is gone, not just for the network to go quiet: "networkidle" can return before the
        # login redirect lands (it did, under load and in Firefox), the same race tests/sim_live_lib.py already handles.
        try:
            self.page.wait_for_selector("input[name=password]", state="detached", timeout=30000)
        except Exception:
            raise RuntimeError("login failed: still on the sign-in form")
        self.page.wait_for_load_state("networkidle")

    def open(self):
        """Go to the assessment and press whichever of Start/Resume/Continue the landing page offers."""
        p = self.page
        p.goto(ASSESS)
        self._enter()
        p.wait_for_timeout(800)

    def _enter(self):
        # the landing page is drawn by the Vue app after load, so wait for the button rather than looking for it
        btn = self.page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)\s*$")).first
        btn.wait_for(state="visible", timeout=30000)
        btn.click()
        self.page.wait_for_selector(".projsim canvas", timeout=30000)

    def reopen(self):
        """Reload the way a student leaving and coming back would; assess2 returns to its landing page."""
        self.page.reload()
        self.page.wait_for_load_state("networkidle")
        self._enter()
        self.page.wait_for_timeout(1000)

    def problem(self):
        """The problem as the student sees it: speed, target and tolerance from the page itself."""
        desc = self.page.locator(".projsim .sr-only").inner_text()
        v0 = float(re.search(r"speed ([\d.]+) meters", desc).group(1))
        target = float(re.search(r"target is ([\d.]+) meters", desc).group(1))
        tol = float(re.search(r"give or take ([\d.]+) meters", desc).group(1))
        return desc, v0, target, tol

    def shoot(self, angle):
        p = self.page
        status = p.locator(".projsim [data-role=status]")
        status.evaluate("e => e.textContent = ''")
        box = p.locator("#qn0")
        box.fill(str(angle))
        box.dispatch_event("input")
        p.locator(".projsim [data-role=launch]").click()
        p.wait_for_function("document.querySelector('.projsim [data-role=status]').textContent.indexOf('landed') >= 0", timeout=8000)
        return float(status.inner_text().split("landed")[1].split("m")[0])

    def submit(self):
        n = len(self.calls)
        btn = self.page.get_by_role("button", name="Submit Question")
        btn.tap() if (DEVICE and DEVICES[DEVICE].get("has_touch")) else btn.click()
        self.page.wait_for_function("document.body.innerText.indexOf('Score on last try') >= 0", timeout=15000)
        self.page.wait_for_timeout(500)
        text = self.page.locator("body").inner_text().replace("\u2068", "").replace("\u2069", "")  # the app isolates numbers
        m = re.search(r"Score on last try: (\S+) of (\S+) pts", text)
        return self.calls[n:], (float(m.group(1)), float(m.group(2))) if m else None


with sync_playwright() as pw:
    _path = os.environ.get("PROJV_BROWSER_PATH")
    _ws = os.environ.get("PROJV_BROWSER_WS")  # a Playwright server that already runs the browser (see sim_live_lib.py)
    if DEVICE:
        DEVICES.update(pw.devices)
    browser = getattr(pw, BROWSER).connect(_ws) if _ws else (getattr(pw, BROWSER).launch(executable_path=_path) if _path else getattr(pw, BROWSER).launch())

    _v = DEVICES[DEVICE]["viewport"] if DEVICE else VIEWPORT
    print("browser: %s %s, window %dx%d%s" % (BROWSER, browser.version, _v["width"], _v["height"], ", emulating " + DEVICE if DEVICE else ""), flush=True)
    print("\n== scenario 1: wrong angle, then a correct one, through Submit")
    fresh_attempt()
    s = Student(browser)
    s.open()
    check(s.page.locator(".projsim canvas").count() == 1, "the real assess2 app rendered the sim inside the question")
    check(s.page.locator("#qn0").count() == 1, "the app's own answer box (qn0) sits beside it")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    shot(s.page, "live_1_question.png")
    desc, v0, target, tol = s.problem()
    rts = roots(v0, target)
    print("   the page says v0=%s target=%s tol=%s; independently computed roots %s" % (v0, target, tol, rts))
    html = s.page.content()
    check("projscore" not in html and "Launch at " not in html, "no grading call or worked answer in the page the student gets")
    check(not any(str(r) in desc for r in rts), "the correct angles are not in the page description")

    land = s.shoot(5)
    check(abs(land - target) > tol, "angle 5 lands %.1f m, outside the zone" % land)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave the wrong angle no credit (app says %s)" % (fb,))
    land = s.shoot(rts[0])
    check(abs(land - target) <= tol + 0.06, "angle %s lands %.1f m inside the zone" % (rts[0], land))
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks (app says %s)" % (fb,))
    shot(s.page, "live_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen()
    saved = s.page.locator("#qn0").input_value()
    shown = s.page.locator(".projsim input[type=range]").input_value()
    check(saved != "" and abs(float(saved) - rts[0]) < 0.06, "reopening restores the submitted angle into the answer box (%s)" % saved)
    check(shown != "" and abs(float(shown) - float(saved)) <= 0.5, "...and the sim reopens at that angle (slider %s)" % shown)
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.page.close()

    print("\n== scenario 2: the other correct angle scores too")
    fresh_attempt()
    s = Student(browser)
    s.open()
    _, v0, target, tol = s.problem()
    rts = roots(v0, target)
    print("   v0=%s target=%s tol=%s roots %s" % (v0, target, tol, rts))
    land = s.shoot(rts[-1])
    check(abs(land - target) <= tol + 0.06, "angle %s lands %.1f m inside the zone" % (rts[-1], land))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for %s (app says %s)" % (rts[-1], fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.page.close()

    print("\n== scenario 3: slider only, never submitted: dirty tracking and autosave")
    fresh_attempt()
    s = Student(browser)
    s.open()
    s.page.wait_for_timeout(2500)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    s.page.locator(".projsim input[type=range]").fill("40")
    check(s.page.locator("#qn0").input_value() == "40", "the slider wrote 40 into the answer box")
    s.page.wait_for_timeout(1500)
    shot(s.page, "live_3_slider.png")
    n = len(s.calls)
    s.page.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    s.page.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the slider-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen()
    check(s.page.locator("#qn0").input_value() == "40", "the unsubmitted slider angle came back after a reload")
    check(s.page.locator(".projsim input[type=range]").input_value() == "40", "and the sim reopened at 40 degrees")
    rec = server_record()
    check(rec["has40"] and rec["autosave"], "the server's own record holds the 40 the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in s.page.locator("body").inner_text(), "nothing was scored: autosave is not a submission")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.page.close()
    browser.close()

print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
sys.exit(1 if failures else 0)
