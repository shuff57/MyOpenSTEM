"""Helpers for a sim's live test (tests/<sim>_live.py), run by tests/sim_live.sh as a student in the real assess2 client.

    import os, sys
    sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
    from sim_live_lib import check, fresh_attempt, Student, server_record, run

    def scenario_one(browser):
        fresh_attempt()
        s = Student(browser)
        s.open(".mysim")                      # selector that exists once the sim has rendered
        ...
        posted, fb = s.submit()               # (assess2 POSTs made, (score, possible)) via the app's Submit button
        check(fb == (10.0, 10.0), "full marks")
        s.close()

    run([scenario_one, scenario_two])         # runs them all, prints a summary, exits non-zero on any FAIL

The app draws a new random problem for each fresh attempt, so read the problem from the page and compute the
expected answer independently in Python (do not import the sim's PHP logic).
"""
import json
import os
import re
import subprocess
import sys

from playwright.sync_api import sync_playwright

BASE = os.environ["PROJV_BASE"]
PW = os.environ["PROJV_STUPW"]
DB = os.environ["PROJV_DB"]
APP = os.environ["PROJV_APP"]
IDS = json.loads(os.environ["PROJV_IDS"])
SHOTS = os.environ.get("PROJV_SHOTS")
CID, AID, STUID = IDS["cid"], IDS["aid"], IDS["stuid"]
# Which browser and window size the student uses. PROJV_BROWSER=chromium (default), firefox or webkit; PROJV_BROWSER_WS=ws://... connects
# to a Playwright server instead of launching (see docs/sim-authoring.md for WebKit); PROJV_BROWSER_PATH points at
# a browser build the installed Playwright can drive when its own download is a different revision.
# PROJV_VIEWPORT=390x844 sets the student's window (default 1000x1300). Scenarios that set their own size keep it.
BROWSER = os.environ.get("PROJV_BROWSER", "chromium")
VIEWPORT = dict(zip(("width", "height"), (int(v) for v in os.environ.get("PROJV_VIEWPORT", "1000x1300").split("x"))))
# PROJV_DEVICE="iPhone 13" (any name in Playwright's device list) emulates that phone: its window, pixel ratio, user agent and touch, and
# the app's Submit button is pressed with a tap. It is an emulation in the chosen browser, not a real device.
DEVICE = os.environ.get("PROJV_DEVICE")
DEVICES = {}  # Playwright's device descriptors, filled in by run()
ASSESS = "%s/assess2/?cid=%d&aid=%d" % (BASE, CID, AID)
failures = 0


def check(cond, msg):
    """Print ok/FAIL and count failures. Always check the thing the student or teacher would see."""
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg, flush=True)
    if not cond:
        failures += 1
    return bool(cond)


CTR = os.environ.get("DOCKER", "podman")  # the same switch sim_live.sh honors


def sql(q):
    return subprocess.run([CTR, "exec", DB, "sh", "-c",
                           'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Nse "%s"' % q],
                          capture_output=True, text=True, check=True).stdout.strip()


def fresh_attempt():
    """Forget the student's attempt so the next open() starts a new one with a new random problem."""
    sql("DELETE FROM imas_assessment_records WHERE assessmentid=%d" % AID)


def server_record():
    """What the server itself stored for the student: {'score': float, 'autosave': bool, 'raw': str}.
    'raw' is the decompressed record, so `'40' in rec['raw']` checks that an unsubmitted answer was saved."""
    php = ("require '/var/www/html/config.php';"
           "$r=$DBH->query('SELECT scoreddata,score FROM imas_assessment_records WHERE assessmentid=%d AND userid=%d')->fetch(PDO::FETCH_ASSOC);"
           "if(!$r){echo json_encode(['score'=>null,'autosave'=>false,'raw'=>'']);exit;}"
           "$d=gzuncompress($r['scoreddata']);"
           "echo json_encode(['score'=>(float)$r['score'],'autosave'=>strpos($d,'autosave')!==false,'raw'=>$d]);") % (AID, STUID)
    out = subprocess.run([CTR, "exec", APP, "php", "-r", php], capture_output=True, text=True).stdout
    return json.loads(out)


def shot(page, name):
    """Save a screenshot when PROJV_SHOTS names a directory."""
    if SHOTS:
        page.screenshot(path=os.path.join(SHOTS, name))


def shown_score(page, reply):
    """(score, possible) as the result line says it, or None. A miss says "Not right yet." (or "Not correct." after the last try) and no points, so then the
    server's reply has to hold a zero too."""
    line = page.locator(".scoreresult").first
    line.wait_for(timeout=15000)
    text = line.inner_text().replace("\u2068", "").replace("\u2069", "")  # the app isolates numbers
    m = re.search(r"Score on last try: (\S+) of (\S+) \(", text)
    if m:
        return float(m.group(1)), float(m.group(2))
    sent = reply.json().get("questions", [])
    scored = [q for q in (sent.values() if isinstance(sent, dict) else sent) if q and "score" in q]
    if re.search("Not (right yet|correct)", text) and len(scored) == 1 and float(scored[0]["score"]) == 0:
        return 0.0, float(scored[0]["points_possible"])
    return None


class Student:
    """One signed-in student with a browser page. Collects browser errors and assess2 POSTs."""

    def __init__(self, browser):
        self.ctx = browser.new_context(**DEVICES[DEVICE]) if DEVICE else None
        self.page = self.ctx.new_page() if DEVICE else browser.new_page(viewport=VIEWPORT)
        self.errs, self.calls, self.beacons = [], [], []
        self.page.on("pageerror", lambda e: self.errs.append("pageerror: " + str(e)))
        self.page.on("console", lambda m: self.errs.append("console: " + m.text[:200]) if m.type == "error" else None)
        self.page.on("request", lambda r: self.calls.append(r.url.replace(BASE, "").split("?")[0])
                     if "/assess2/" in r.url and "/vue/" not in r.url and r.method == "POST" else None)
        # sendBeacon requests only: what the page sends as it closes, not the timed autosave
        # (Chromium calls that resource type "ping", other browsers "beacon")
        self.page.on("request", lambda r: self.beacons.append(r.url.replace(BASE, "").split("?")[0])
                     if r.resource_type in ("ping", "beacon") else None)
        self.page.goto(BASE + "/index.php")
        self.page.fill("input[name=username]", "projstu")
        self.page.fill("input[name=password]", PW)
        self.page.locator("form").first.evaluate("f => f.submit()")
        # Wait until the sign-in form is gone, not just for the network to go quiet: under load "networkidle" can return
        # before the login redirect lands, and a goto that follows then collides with it.
        try:
            self.page.wait_for_selector("input[name=password]", state="detached", timeout=30000)
        except Exception:
            raise RuntimeError("login failed: still on the sign-in form")
        self.page.wait_for_load_state("networkidle")

    def _enter(self, ready):
        # the landing page is drawn by the Vue app after load, so wait for the button rather than looking for it
        btn = self.page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)( quiz| homework)?\s*$")).first
        btn.wait_for(state="visible", timeout=30000)
        btn.click()
        self.page.wait_for_selector(ready, timeout=30000)

    def open(self, ready):
        """Go to the assessment and press whichever of Start/Resume/Continue it offers. `ready` is a CSS selector
        that exists once the sim has rendered."""
        self.page.goto(ASSESS)
        self._enter(ready)
        self.page.wait_for_timeout(800)

    def reopen(self, ready):
        """Reload the way a student leaving and coming back would; assess2 returns to its landing page.
        Answers queued but not yet saved are flushed with sendBeacon (assess2/autosave.php) as the page unloads."""
        self.page.reload()
        self.page.wait_for_load_state("networkidle")
        self._enter(ready)
        self.page.wait_for_timeout(1000)

    def autosaved(self):
        """True if the app has posted to assess2/autosave.php (it does this when the page unloads)."""
        return any("autosave" in c for c in self.calls)

    def _press(self, button):
        btn = self.page.get_by_role("button", name=button)
        btn.tap() if (DEVICE and DEVICES[DEVICE].get("has_touch")) else btn.click()

    def _held(self, n):
        """True if the app did not send the answer because it can't read it: it says so and waits for a second press.
        That is right only when nothing was sent and some box holds more than a number."""
        for _ in range(100):
            if any("scorequestion" in c for c in self.calls[n:]):
                return False
            if self.page.locator(".answer-note", has_text="No try was used").count():
                break
            self.page.wait_for_timeout(50)
        else:
            return False
        typed = self.page.evaluate("[...document.querySelectorAll('input[id^=qn]')].map(e => e.value.trim())")
        check(any(v and not re.fullmatch(r"[-+]?[0-9]*[.]?[0-9]+", v) for v in typed),
              "an answer is held back only when it isn't a plain number %s" % typed)
        self.page.wait_for_timeout(300)
        check(not any("scorequestion" in c for c in self.calls[n:]), "the first press on an answer nobody can read sends nothing")
        return True

    def submit(self, button=re.compile("^(Check answer|Try again)")):
        """Press the app's Submit button. Returns (the assess2 POSTs it made, (score, possible) or None)."""
        n = len(self.calls)
        # Wait for the scorer's response, not just for the text: "Score on last try" is already on the page after the
        # first submit of an attempt, so a second submit could otherwise return the previous score.
        with self.page.expect_response(lambda r: "scorequestion" in r.url, timeout=15000) as reply:
            self._press(button)
            if self._held(n):
                self.page.wait_for_timeout(1100)
                self._press(button)
        self.page.wait_for_timeout(500)
        return self.calls[n:], shown_score(self.page, reply.value)

    def close(self):
        self.page.close()
        if self.ctx:
            self.ctx.close()


def launch(pw):
    """The browser the run is for (see BROWSER)."""
    kind = getattr(pw, BROWSER)
    ws = os.environ.get("PROJV_BROWSER_WS")
    if ws:  # a Playwright server (`playwright run-server`) that already runs the browser, for example WebKit in a container
        return kind.connect(ws)
    path = os.environ.get("PROJV_BROWSER_PATH")
    return kind.launch(executable_path=path) if path else kind.launch()


def run(scenarios):
    """Run each scenario(browser), then print the summary and exit non-zero if anything failed."""
    with sync_playwright() as pw:
        if DEVICE:
            DEVICES.update(pw.devices)
            if DEVICE not in DEVICES:
                raise SystemExit("PROJV_DEVICE %r is not a Playwright device name" % DEVICE)
        browser = launch(pw)
        v = DEVICES[DEVICE]["viewport"] if DEVICE else VIEWPORT
        print("browser: %s %s, window %dx%d%s" % (BROWSER, browser.version, v["width"], v["height"], ", emulating " + DEVICE if DEVICE else ""), flush=True)
        for sc in scenarios:
            print("\n== " + (sc.__doc__ or sc.__name__).strip().splitlines()[0], flush=True)
            sc(browser)
        browser.close()
    print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
    sys.exit(1 if failures else 0)
