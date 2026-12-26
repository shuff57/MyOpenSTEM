"""Live-app checks for the spring sim, run as a student in the real assess2 client.
Started by sim_live.sh:  SIM=spring sh tests/sim_live.sh

Each scenario starts from a fresh attempt, and the app draws a new random problem every time. The expected
answer is computed here in Python from what the page shows (k, g, target, tolerance), not from the library.
"""
import os
import re
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run, CTR, APP  # noqa: E402

READY = ".springsim canvas"


def stretch(m, k, g):
    """Equilibrium stretch in cm of m grams on a spring of k N/m."""
    return m / 1000.0 * g / k * 100.0


def num(x):
    """The way the sim prints a mass: no trailing zeros."""
    x = round(x, 3)
    return "%d" % x if x == int(x) else repr(x)


def greedy(m):
    """The text the sim shows for a total: 200s, 100s, 50s, then the remainder as extra mass."""
    parts = []
    for t in (200, 100, 50):
        n = int(m / t + 1e-9)
        parts += ["%d g" % t] * n
        m -= n * t
    m = round(m, 3)
    if m > 0:
        parts.append(num(m) + " g extra")
    return " + ".join(parts) if parts else "no masses on the hook"


def tokens_for(m):
    out = []
    for t in (200, 100, 50):
        n = int(m / t + 1e-9)
        out += [t] * n
        m -= n * t
    return out


def problem(page):
    """The problem as the student sees it, from the page itself. None if the page does not say."""
    desc = page.locator(".springsim .sr-only").inner_text()
    pats = [r"constant is ([\d.]+) newtons", r"g is ([\d.]+) meters", r"stretch of ([\d.]+) centimeters", r"give or take ([\d.]+) centimeters"]
    found = [re.search(p, desc) for p in pats]
    if not all(found):
        return None
    return tuple(float(f.group(1)) for f in found)  # k, g, target, tol


def passing(k, g, target, tol):
    """Every multiple of 50 g from 0 to 1000 whose stretch is inside the target zone, worked out independently."""
    return [m for m in range(0, 1001, 50) if abs(stretch(m, k, g) - target) <= tol + 1e-9]


def mass(page):
    return page.locator(".springsim [data-role=mass]").inner_text().strip()


def breakdown(page):
    return page.locator(".springsim [data-role=breakdown]").inner_text().strip().strip("()")


def reading(page):
    m = re.search(r"([-\d.]+) cm", page.locator(".springsim [data-role=reading]").inner_text())
    return float(m.group(1)) if m else None


def boxval(page):
    return page.locator("#qn0").input_value()


def settled(page):
    page.wait_for_function("document.querySelector('.springsim [data-role=status]').textContent.indexOf('stretches') >= 0", timeout=6000)


def add(page, w):
    page.locator(".springsim [data-add='%d']" % w).click()


def clear(page):
    page.locator(".springsim [data-role=clear]").click()
    page.wait_for_timeout(100)


def hang(page, tokens):
    """Press the token buttons, as a student would, and wait for the spring to come to rest."""
    for w in tokens:
        add(page, w)
    settled(page)
    page.wait_for_timeout(1700)


def type_total(page, text):
    box = page.locator("#qn0")
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def scenario_wrong_then_right(browser):
    """scenario 1: a wrong total, then the right one, through Submit; the gradebook; reopening restores it"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    check(p.locator(READY).count() == 1, "the real assess2 app rendered the sim inside the question")
    check(p.locator("#qn0").count() == 1, "the app's own answer box (qn0) sits beside it")
    check(p.locator(".springsim [data-add]").count() == 3, "three token buttons (50, 100, 200 g)")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    check(boxval(p) == "" and mass(p) == "0 g" and reading(p) == 0.0, "the default is 0 g and a reading of 0 cm, and the box is still empty (restoring writes nothing)")
    shot(p, "spring_1_question.png")
    prob = problem(p)
    if not check(prob is not None, "the page states k, g, the target stretch and the tolerance"):
        s.close()
        return
    k, g, target, tol = prob
    ok_masses = passing(k, g, target, tol)
    print("   the page says k=%s g=%s target=%s cm tol=%s cm; independently computed passing multiples of 50 g: %s" % (k, g, target, tol, ok_masses))
    if not check(len(ok_masses) == 1 and 50 <= ok_masses[0] <= 800, "exactly one multiple of 50 g reaches the target (the step trap is closed)"):
        s.close()
        return
    hidden = ok_masses[0]
    html = p.content()
    check("springscore" not in html and "springbreakdown" not in html and "any total from" not in html, "no grading call or worked answer in the page the student gets")
    check(str(hidden) + " g (" not in html, "the correct total is not spelled out in the page")
    check(0.0 < target and abs(stretch(0, k, g) - target) > tol, "0 g is outside the zone, so the default cannot already score")

    wrong = hidden + 50 if hidden + 50 <= 1000 else hidden - 50
    check(abs(stretch(wrong, k, g) - target) > tol, "precondition: %d g, one step off, is outside the zone (it misses by %.2f cm)" % (wrong, abs(stretch(wrong, k, g) - target)))
    hang(p, tokens_for(wrong))
    check(boxval(p) == str(wrong) and mass(p) == "%d g" % wrong, "the token buttons wrote %d into the answer box (box %r, readout %r)" % (wrong, boxval(p), mass(p)))
    check(breakdown(p) == greedy(wrong), "the breakdown reads %r (page %r)" % (greedy(wrong), breakdown(p)))
    check(abs((reading(p) or -1) - stretch(wrong, k, g)) < 0.006, "the ruler reading %.2f cm matches the independent x = m g / k = %.2f cm" % (reading(p) or -1, stretch(wrong, k, g)))
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave the wrong total no credit (app says %s)" % (fb,))
    check(boxval(p) == str(wrong) and mass(p) == "%d g" % wrong, "after Submit the sim reopens at the submitted total")

    clear(p)
    check(boxval(p) == "0" and mass(p) == "0 g", "Clear empties the hook and writes 0 into the box")
    hang(p, tokens_for(hidden))
    check(boxval(p) == str(hidden), "the right total %d g is in the box (%r)" % (hidden, boxval(p)))
    check(abs((reading(p) or -1) - stretch(hidden, k, g)) < 0.006 and abs((reading(p) or -1) - target) <= tol, "the ruler reading %.2f cm is inside the target zone %.1f +/- %.1f" % (reading(p) or -1, target, tol))
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks (app says %s)" % (fb,))
    shot(p, "spring_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    check(boxval(p) == str(hidden), "reopening restores the submitted total into the answer box (%r)" % boxval(p))
    check(mass(p) == "%d g" % hidden and breakdown(p) == greedy(hidden), "...and the sim reopens at that total with its breakdown (%r, %r)" % (mass(p), breakdown(p)))
    check(abs((reading(p) or -1) - stretch(hidden, k, g)) < 0.006, "...and the ruler reading is back")
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def scenario_tokens_of_50(browser):
    """scenario 2: the same total built only from 50 g tokens scores too"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    k, g, target, tol = prob
    ok_masses = passing(k, g, target, tol)
    if not check(len(ok_masses) == 1, "one passing multiple of 50 g: %s" % ok_masses):
        s.close()
        return
    hidden = ok_masses[0]
    n = hidden // 50
    hang(p, [50] * n)
    check(boxval(p) == str(hidden), "%d tokens of 50 g make %d g in the box (%r)" % (n, hidden, boxval(p)))
    check(breakdown(p) == " + ".join(["50 g"] * n), "the breakdown shows each 50 g token as the student hung it")
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for %d x 50 g (app says %s)" % (n, fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_typed(browser):
    """scenario 3: typing in the box drives the sim, invalid typing is ignored, a tampered answer scores 0, a typed non-multiple scores"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    k, g, target, tol = prob
    ok_masses = passing(k, g, target, tol)
    if not check(len(ok_masses) == 1, "one passing multiple of 50 g: %s" % ok_masses):
        s.close()
        return
    hidden = ok_masses[0]

    type_total(p, str(hidden))
    settled(p)
    check(mass(p) == "%d g" % hidden and breakdown(p) == greedy(hidden), "typing %d in the box hangs %s (readout %r, breakdown %r)" % (hidden, greedy(hidden), mass(p), breakdown(p)))
    check(abs((reading(p) or -1) - stretch(hidden, k, g)) < 0.006, "the ruler reading follows the typed total")
    p.wait_for_timeout(1700)

    other = 150 if hidden != 150 else 250
    for bad, why in (("abc", "text"), ("%dabc" % other, "a number followed by text"), ("1200", "more than the 1000 g cap"), ("-50", "a negative total"), ("1e400", "infinity"), ("", "blank")):
        if bad:
            # precondition: a loose reader (parseFloat, no range check) would have moved the sim to a different total
            loose = re.match(r"-?\d+(\.\d+)?", bad)
            if loose and bad != "1e400":  # 1e400 reads as Infinity, not as a number a loose parse would put on the sim; no precondition claimed
                check(float(loose.group(0)) != hidden, "precondition for %r: a loose parse (%s) would change the sim away from %d g" % (bad, loose.group(0), hidden))
        type_total(p, bad)
        p.wait_for_timeout(150)
        check(mass(p) == "%d g" % hidden and breakdown(p) == greedy(hidden), "typing %r (%s) is ignored: the sim stays at %d g (readout %r)" % (bad, why, hidden, mass(p)))
    check(not s.errs, "no browser errors from invalid typing: %s" % s.errs)

    # a tampered answer through Submit: its numeric prefix is the passing total, so a loose grader would give full marks
    tampered = "%dabc" % hidden
    check(abs(stretch(float(re.match(r"\d+", tampered).group(0)), k, g) - target) <= tol, "precondition: %r starts with the passing total %d" % (tampered, hidden))
    type_total(p, tampered)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the tampered answer to assess2/scorequestion.php")
    check(fb is not None and fb[0] == 0, "the real scorer gave %r no credit (app says %s)" % (tampered, fb))

    # a typed total that is not a multiple of 50 g, inside the zone
    bw = tol * 10 * k / g  # grams per tolerance
    alt = round(hidden + 0.3 * bw, 1)
    check(alt % 50 != 0 and abs(stretch(alt, k, g) - target) <= tol, "precondition: %s g is not a multiple of 50 and still inside the zone (%.3f cm off)" % (num(alt), abs(stretch(alt, k, g) - target)))
    type_total(p, num(alt))
    settled(p)
    check(mass(p) == "%s g" % num(alt) and breakdown(p) == greedy(alt), "typing %s hangs %s (breakdown %r)" % (num(alt), greedy(alt), breakdown(p)))
    check("extra" in breakdown(p), "the remainder that no token can make is shown as plain extra mass")
    check(abs((reading(p) or -1) - stretch(alt, k, g)) < 0.006, "the ruler reading follows the typed non-multiple")
    p.wait_for_timeout(1700)
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for the non-multiple %s g (app says %s)" % (num(alt), fb))
    s.reopen(READY)
    check(boxval(p) == num(alt) and mass(p) == "%s g" % num(alt), "reopening restores the typed non-multiple (%r)" % boxval(p))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_control_only(browser):
    """scenario 4: token buttons only, never typed, never submitted: dirty tracking, autosave, restore with the breakdown"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    k, g, target, tol = prob
    p.wait_for_timeout(2500)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    # no settled() or pause here: the box is written on each press, and the page has to close
    # within the 3 seconds before the app's own autosave sends the change
    for w in (50, 200, 100):  # deliberately not greedy order
        add(p, w)
    check(boxval(p) == "350", "the buttons wrote 350 into the answer box (%r)" % boxval(p))
    check(breakdown(p) == "50 g + 200 g + 100 g", "the sim shows the tokens in the order they were hung (%r)" % breakdown(p))
    n = len(s.beacons)
    p.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    p.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.beacons[n:]), "the app flushed the button-only change to assess2/autosave.php on unload (%s)" % s.beacons[n:])
    s.reopen(READY)
    shot(p, "spring_4_tokens.png")
    check(boxval(p) == "350", "the unsubmitted total came back after a reload (%r)" % boxval(p))
    check(mass(p) == "350 g" and breakdown(p) == greedy(350), "and the sim reopened at 350 g with the breakdown %r (page %r, %r)" % (greedy(350), mass(p), breakdown(p)))
    check(abs((reading(p) or -1) - stretch(350, k, g)) < 0.006, "and the ruler reading is back (%.2f cm)" % (reading(p) or -1))
    rec = server_record()
    check(bool(re.search(r'\\*"350\\*"', rec["raw"])) and rec["autosave"], "the server's own record holds the 350 the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in p.locator("body").inner_text() and p.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_controls(browser):
    """scenario 5: the cap, Remove last and Clear, and tokens added on top of a typed total"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    k, g, target, tol = prob
    add_btns = p.locator(".springsim [data-add]")
    undo = p.locator(".springsim [data-role=undo]")
    check(undo.is_disabled() and p.locator(".springsim [data-role=clear]").is_disabled(), "with nothing hung, Remove last and Clear are disabled")
    for _ in range(5):
        add(p, 200)
    settled(p)
    check(boxval(p) == "1000" and mass(p) == "1000 g", "five 200 g tokens make the 1000 g cap (%r)" % boxval(p))
    check(all(add_btns.nth(i).is_disabled() for i in range(3)), "at the cap every add button is disabled")
    check(abs((reading(p) or -1) - stretch(1000, k, g)) < 0.006, "the reading at the cap is %.2f cm" % stretch(1000, k, g))
    p.wait_for_timeout(1700)
    undo.click()
    settled(p)
    check(boxval(p) == "800" and mass(p) == "800 g" and not add_btns.nth(2).is_disabled(), "Remove last takes one token off: 800 g, and the buttons are live again")
    add(p, 50)
    check(boxval(p) == "850", "adding 50 g to 800 g gives 850 (%r)" % boxval(p))
    p.wait_for_timeout(1700)
    clear(p)
    check(boxval(p) == "0" and mass(p) == "0 g" and "no masses" in breakdown(p), "Clear takes everything off and writes 0 (%r)" % boxval(p))
    check(undo.is_disabled(), "Remove last is disabled again")
    p.wait_for_timeout(1700)
    type_total(p, "123.4")
    p.wait_for_timeout(200)
    check(breakdown(p) == "100 g + 23.4 g extra", "typed 123.4 hangs a 100 g token and 23.4 g of extra mass (%r)" % breakdown(p))
    add(p, 50)
    check(boxval(p) == "173.4" and breakdown(p) == "100 g + 50 g + 23.4 g extra", "a token added on top of the typed total gives 173.4 (%r, %r)" % (boxval(p), breakdown(p)))
    p.wait_for_timeout(1700)
    for want in ("123.4", "23.4", "0"):
        undo.click()
        p.wait_for_timeout(100)
        check(boxval(p) == want, "Remove last steps the total down to %s (%r)" % (want, boxval(p)))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


# ---- the canvas at the extremes, in a plain page that renders the library's own output ----

def render_sim(k, target, tol=0.2, g=9.8):
    """The library's own springsetup() output, rendered by PHP inside the app container (which has the library under test)."""
    php = ("$allowedmacros=array(); require '/var/www/html/assessment/libs/spring.php';"
           "echo springsetup('',1,null,array('k'=>%s,'g'=>%s,'target'=>%s,'tol'=>%s));") % (k, g, target, tol)
    out = subprocess.run([CTR, "exec", APP, "php", "-r", php], capture_output=True, text=True)
    return out.stdout


def page_for(k, target):
    return ("<!DOCTYPE html><html><head><meta charset=utf-8><style>.sr-only{position:absolute;left:-9999px}</style>"
            "<script>var initstack=[];</script></head><body><input id=qn0 type=text>%s"
            "<script>for(var i=0;i<initstack.length;i++){initstack[i]();}</script></body></html>") % render_sim(k, target)


INK = """() => {
  const c = document.querySelector('.springsim canvas'); const W = c.width, H = c.height;
  const d = c.getContext('2d').getImageData(0, 0, W, H).data;
  let x0 = W, x1 = -1, y0 = H, y1 = -1, ty = -1;
  for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
    const i = (y * W + x) * 4;
    if (d[i] < 250 || d[i+1] < 250 || d[i+2] < 250) {
      if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
      if (Math.abs(d[i] - 224) < 3 && Math.abs(d[i+1] - 120) < 3 && Math.abs(d[i+2] - 107) < 3 && y > ty) ty = y;
    }
  }
  return {x0, x1, y0, y1, ty, W, H};
}"""


def inside(b, pad=2):
    return b["x0"] >= pad and b["y0"] >= pad and b["x1"] <= b["W"] - 1 - pad and b["y1"] <= b["H"] - 1 - pad


def scenario_extremes(browser):
    """scenario 6: spring, masses and ruler fit the canvas at 0 g and 1000 g for k = 10, 25 and 50, also mid-bounce; reduced motion skips the bounce"""
    for k in (10, 25, 50):
        xfull = stretch(1000, k, 9.8)
        page = browser.new_page(viewport={"width": 700, "height": 900})
        errs = []
        page.on("pageerror", lambda e: errs.append(str(e)))
        html = page_for(k, round(xfull / 2, 1))
        if not check("springsim" in html, "k=%d: the library rendered inside the app container" % k):
            page.close()
            continue
        page.set_content(html)
        page.wait_for_selector(READY)
        b = page.evaluate(INK)
        check(inside(b), "k=%d, 0 g: everything is inside the canvas, nothing touches an edge %s" % (k, {a: b[a] for a in ("x0", "x1", "y0", "y1")}))
        check(reading(page) == 0.0 and mass(page) == "0 g", "k=%d, 0 g: reading 0 cm" % k)
        type_total(page, "1000")
        worst = dict(x0=999, x1=-1, y0=999, y1=-1)
        for _ in range(36):  # about two seconds, covering the whole bounce
            page.wait_for_timeout(55)
            b = page.evaluate(INK)
            worst = dict(x0=min(worst["x0"], b["x0"]), x1=max(worst["x1"], b["x1"]), y0=min(worst["y0"], b["y0"]), y1=max(worst["y1"], b["y1"]))
        worst.update(W=b["W"], H=b["H"])
        check(inside(worst), "k=%d, 0 -> 1000 g, every frame of the bounce is inside the canvas %s" % (k, {a: worst[a] for a in ("x0", "x1", "y0", "y1")}))
        check(mass(page) == "1000 g" and abs((reading(page) or -1) - xfull) < 0.006, "k=%d, 1000 g: reading %.2f cm, expected %.2f cm" % (k, reading(page) or -1, xfull))
        check(breakdown(page) == greedy(1000), "k=%d, 1000 g: five 200 g tokens" % k)
        check(0.55 * b["H"] < b["ty"] <= b["H"] - 3, "k=%d, 1000 g: the lowest mass token is drawn near the bottom, inside the canvas (row %d of %d)" % (k, b["ty"], b["H"]))
        type_total(page, "0")
        worst = dict(x0=999, x1=-1, y0=999, y1=-1)
        for _ in range(36):
            page.wait_for_timeout(55)
            b = page.evaluate(INK)
            worst = dict(x0=min(worst["x0"], b["x0"]), x1=max(worst["x1"], b["x1"]), y0=min(worst["y0"], b["y0"]), y1=max(worst["y1"], b["y1"]))
        worst.update(W=b["W"], H=b["H"])
        check(inside(worst), "k=%d, 1000 -> 0 g, every frame of the bounce back up is inside the canvas" % k)
        check(not errs, "k=%d: no page errors: %s" % (k, errs))
        shot(page, "spring_extreme_k%d.png" % k)
        page.close()

    # the bounce exists, and reduced motion skips it
    page = browser.new_page()
    page.set_content(page_for(25, 8.0))
    page.wait_for_selector(READY)
    type_total(page, "500")
    page.wait_for_timeout(120)
    check("stretches" not in page.locator(".springsim [data-role=status]").inner_text(), "with motion allowed the spring is still bouncing 120 ms after the change")
    settled(page)
    check("%.2f cm" % stretch(500, 25, 9.8) in page.locator(".springsim [data-role=status]").inner_text(), "and then announces where it came to rest")
    page.close()
    ctx = browser.new_context(reduced_motion="reduce")
    page = ctx.new_page()
    page.set_content(page_for(25, 8.0))
    page.wait_for_selector(READY)
    type_total(page, "500")
    page.wait_for_timeout(120)
    check("stretches" in page.locator(".springsim [data-role=status]").inner_text(), "with prefers-reduced-motion the spring jumps straight to rest (no bounce)")
    ctx.close()


def scenario_phone_submit(browser):
    """scenario 7: on a phone-width window the sentence the spring writes when it comes to rest does not move the Submit button"""
    for width in (390, 320):
        fresh_attempt()
        s = Student(browser)
        s.open(READY)
        p = s.page
        p.set_viewport_size({"width": width, "height": 700})
        p.wait_for_timeout(1200)
        btn = p.get_by_role("button", name=re.compile("^(Check answer|Try again)"))

        def top():
            return btn.bounding_box()["y"] + p.evaluate("window.scrollY")

        # the sentence is written about 1.4 s after the total changes, when the bounce ends; the longest ones are a full hook
        # and a full hook with a remainder (the longest breakdown). "before" is taken once the breakdown is on the page and the
        # sentence is not: that is when a student is reaching for Submit.
        for text in ("50", "1000", "949.9"):
            type_total(p, text)
            p.wait_for_timeout(150)
            before = top()
            check("stretches" not in p.locator(".springsim [data-role=status]").inner_text(), "%d px wide, %s g: the sentence is not written yet (the bounce is still on)" % (width, text))
            settled(p)
            p.wait_for_timeout(300)
            sent = p.locator(".springsim [data-role=status]")
            rows = p.evaluate("""e => { const r = document.createRange(); r.selectNodeContents(e); return new Set([...r.getClientRects()].map(q => Math.round(q.top))).size; }""",
                              sent.element_handle())
            check(abs(top() - before) <= 1, "%d px wide, %s g: the Submit button did not move when the sentence was written (%.1f -> %.1f px; the sentence takes %d rows)" % (width, text, before, top(), rows))
            p.wait_for_timeout(1300)
        # what the student does: type, wait for the spring, press Submit once
        type_total(p, "250")
        settled(p)
        p.wait_for_timeout(300)
        posted, fb = s.submit()
        check(any("scorequestion" in u for u in posted) and fb is not None, "%d px wide: one press on Submit posted the answer to the scorer (%s, score %s)" % (width, posted, fb))
        check(not s.errs, "%d px wide: no browser errors: %s" % (width, s.errs))
        s.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_wrong_then_right, scenario_tokens_of_50, scenario_typed, scenario_control_only, scenario_controls, scenario_extremes, scenario_phone_submit])
