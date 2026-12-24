"""Live-app checks for the freefall sim, run as a student in the real assess2 client.
Started by sim_live.sh (SIM=freefall sh tests/sim_live.sh), which builds the stack and sets the PROJV_* environment.

Each scenario starts from a fresh attempt, and the app draws a new random problem every time. The problem is read
from the page (the screen reader description and the slider), and the expected answers are computed here, independently,
from t = sqrt(2h/g).
"""
import json
import math
import os
import re
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import APP, CTR, Student, check, fresh_attempt, run, server_record, shot  # noqa: E402

READY = ".freefallsim canvas"
SIM = ".freefallsim"
RANGE = SIM + " input[type=range]"
PLANETS = {"Earth": 9.8, "the Moon": 1.6, "Mars": 3.7, "Jupiter": 24.8}


def fmt(v):
    """A number the way the sim's JavaScript writes it into the box (up to 3 decimals, no trailing zeros)."""
    return ("%.3f" % v).rstrip("0").rstrip(".")


def window(g, T, tol):
    """Heights whose fall time is within tol of T, computed here: h = g t^2 / 2 at T -/+ tol."""
    return 0.5 * g * (T - tol) ** 2, 0.5 * g * (T + tol) ** 2


def scores(h, g, T, tol, top):
    return 0 < h <= top and abs(math.sqrt(2 * h / g) - T) <= tol + 1e-9


def problem(page):
    """The problem as the student sees it, from the page itself."""
    desc = page.locator(SIM + " .sr-only").inner_text()
    m = re.search(r"Free fall on (.+?)\. Gravitational acceleration is ([\d.]+) meters per second squared\..*?"
                  r"from ([\d.]+) to ([\d.]+) meters.*?after ([\d.]+) seconds, give or take ([\d.]+) seconds", desc, re.S)
    planet, g, lo, hi, T, tol = m.group(1), float(m.group(2)), float(m.group(3)), float(m.group(4)), float(m.group(5)), float(m.group(6))
    sl = page.locator(RANGE)
    attrs = [float(sl.get_attribute(a)) for a in ("min", "max", "step")]
    return {"desc": desc, "planet": planet, "g": g, "T": T, "tol": tol, "min": attrs[0], "max": attrs[1], "step": attrs[2],
            "desc_range": (lo, hi)}


def grid(p):
    """Every position the slider can take, as the strings the sim writes into the box."""
    n = int(round((p["max"] - p["min"]) / p["step"]))
    return [fmt(p["min"] + k * p["step"]) for k in range(n + 1)]


def box(page):
    return page.locator("#qn0")


def height_attr(page):
    return page.locator(SIM).get_attribute("data-height")


def set_box(page, text):
    b = box(page)
    b.fill(text)
    b.dispatch_event("change")


def drop(page):
    """Press Drop and wait for the result. Returns the fall time the sim reports."""
    st = page.locator(SIM + " [data-role=status]")
    page.locator(SIM + " [data-role=drop]").click()
    page.wait_for_function("document.querySelector('.freefallsim [data-role=status]').textContent.indexOf('fell for') >= 0", timeout=15000)
    return float(re.search(r"fell for ([\d.]+) s", st.inner_text()).group(1))


def scenario_right_and_wrong(browser):
    """scenario 1: render, the box, Drop, a wrong height then a right one through Submit, gradebook, reopen"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    check(pg.locator(READY).count() == 1, "the real assess2 app rendered the sim inside the question")
    check(pg.locator("#qn0").count() == 1, "the app's own answer box (qn0) sits beside it")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    shot(pg, "freefall_1_question.png")
    p = problem(pg)
    g, T, tol = p["g"], p["T"], p["tol"]
    lo, hi = window(g, T, tol)
    print("   the page says %s g=%s T=%s tol=%s, slider %s..%s step %s; independently the window is %.3f..%.3f m" %
          (p["planet"], g, T, tol, p["min"], p["max"], p["step"], lo, hi))
    check(PLANETS.get(p["planet"]) == g, "the planet and its g agree (%s, %s)" % (p["planet"], g))
    check((p["min"], p["max"]) == p["desc_range"], "the slider range matches the range the description states")
    check(p["min"] == p["step"] and p["max"] >= hi and p["max"] >= 0.5 * g * 25 - 1e-9, "the slider covers the whole window and 5 s of fall")
    on_slider = [v for v in grid(p) if scores(float(v), g, T, tol, p["max"])]
    check(len(on_slider) >= 2, "at least two slider positions score, computed independently: %s" % on_slider[:6])
    check(pg.locator(SIM + " canvas[aria-hidden=true]").count() == 1 and pg.locator(SIM + " [role=status][aria-live=polite]").count() == 1,
          "accessibility: drawing hidden, live status present")
    check(pg.locator(SIM + " label[for]").count() == 1 and pg.locator(SIM + " button").count() == 1, "the slider is labelled and Drop is a button")
    html = pg.content()
    sol = [fmt(lo), fmt(hi), "%.2f" % lo, "%.2f" % hi, "%.2f" % (0.5 * g * T * T)]
    check("freefallscore" not in html and "Release height about" not in html, "no grading call or worked answer in the page the student gets")
    check(not any(v in p["desc"] for v in sol[2:]) and not any(('"%s"' % v) in html for v in sol[2:]), "the correct heights are not in the page (%s)" % sol[2:])
    start = height_attr(pg)
    check(box(pg).input_value() == "" and start is not None, "opened with an empty box and a neutral starting height (%s m)" % start)

    # typing in the box: a valid height moves the sim; anything else is ignored without error
    set_box(pg, "7.25")
    check(height_attr(pg) == "7.25" and abs(float(pg.locator(RANGE).input_value()) - 7.25) <= p["step"], "typing 7.25 moved the sim (height %s, slider %s)" % (height_attr(pg), pg.locator(RANGE).input_value()))
    for junk in ["abc", "-3", "0", "", "wrong", "7 m", "1e400", str(p["max"] + 50), "0x10"]:
        set_box(pg, "7.25")
        set_box(pg, junk)
        check(height_attr(pg) == "7.25" and box(pg).input_value() == junk, "typing %r is ignored: sim stays at 7.25, box keeps what was typed" % junk)
    check(not s.errs, "no browser errors from typing junk: %s" % s.errs)
    set_box(pg, str(p["max"]))
    check(height_attr(pg) == fmt(p["max"]), "typing the slider top (%s) moves the sim" % p["max"])
    set_box(pg, str(p["max"] + 0.5))
    check(height_attr(pg) == fmt(p["max"]), "typing just above the slider top is ignored")

    # a drop from a clearly wrong height
    wrong = fmt(p["min"])
    set_box(pg, wrong)
    t = drop(pg)
    check(abs(t - math.sqrt(2 * float(wrong) / g)) < 0.006, "Drop from %s m reports %.2f s, matching sqrt(2h/g) = %.3f" % (wrong, t, math.sqrt(2 * float(wrong) / g)))
    check(pg.locator(SIM).get_attribute("data-drops") == "1", "the drop was kept as a marker")
    check(abs(t - T) > tol, "that fall time is outside the target band")
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave the wrong height no credit (app says %s)" % (fb,))
    check(box(pg).input_value() == wrong, "the box still holds what was submitted")

    # a right height, reached the way a slider-only student would
    good = min(on_slider, key=lambda v: abs(float(v) - 0.5 * g * T * T))
    pg.locator(RANGE).fill(good)
    check(box(pg).input_value() == good, "the slider wrote %s into the answer box" % good)
    t = drop(pg)
    check(abs(t - math.sqrt(2 * float(good) / g)) < 0.006 and abs(t - T) <= tol + 0.006, "Drop from %s m reports %.2f s, inside the %s +/- %s s target" % (good, t, T, tol))
    check(pg.locator(SIM).get_attribute("data-drops") == "1", "the app redrew the question after Submit, so the earlier marker is gone, as documented")
    shot(pg, "freefall_1_dropped.png")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks (app says %s)" % (fb,))
    shot(pg, "freefall_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    saved = box(pg).input_value()
    shown = pg.locator(RANGE).input_value()
    check(saved == good, "reopening restores the submitted height into the answer box (%s)" % saved)
    check(shown != "" and abs(float(shown) - float(saved)) < 1e-6 and height_attr(pg) == good, "...and the sim reopens at that height (slider %s, sim %s)" % (shown, height_attr(pg)))
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def edge_scenario(browser, which):
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    p = problem(pg)
    g, T, tol = p["g"], p["T"], p["tol"]
    lo, hi = window(g, T, tol)
    w = hi - lo
    if which == "low":
        out, inside = lo - 0.05 * w, lo + 0.05 * w
    else:
        out, inside = hi + 0.05 * w, hi - 0.05 * w
    print("   %s g=%s T=%s tol=%s window %.3f..%.3f; outside %.3f, inside %.3f" % (p["planet"], g, T, tol, lo, hi, out, inside))
    check(not scores(out, g, T, tol, p["max"]) and scores(inside, g, T, tol, p["max"]), "independently: %.3f misses and %.3f hits" % (out, inside))
    set_box(pg, fmt(out))
    t = drop(pg)
    check(abs(t - T) > tol, "Drop from %s m takes %.2f s, outside the band" % (fmt(out), t))
    _, fb = s.submit()
    check(fb is not None and fb[0] == 0, "just outside the %s end of the window scores 0 (app says %s)" % (which, fb))
    set_box(pg, fmt(inside))
    t = drop(pg)
    check(abs(t - T) <= tol + 0.006, "Drop from %s m takes %.2f s, inside the band" % (fmt(inside), t))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "just inside the %s end of the window gets full marks (app says %s)" % (which, fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_low_edge(browser):
    """scenario 2: both ends of the window are valid answers: the low end"""
    edge_scenario(browser, "low")


def scenario_high_edge(browser):
    """scenario 3: both ends of the window are valid answers: the high end"""
    edge_scenario(browser, "high")


def scenario_junk(browser):
    """scenario 4: the word wrong and an above-range height score 0 through Submit, then the middle scores"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    p = problem(pg)
    g, T, tol = p["g"], p["T"], p["tol"]
    set_box(pg, "wrong")
    _, fb = s.submit()
    check(fb is not None and fb[0] == 0, "the literal word wrong scores 0 (app says %s)" % (fb,))
    # a height past the slider top that would have the right fall time on a different problem: any number above the range
    big = fmt(p["max"] * 3)
    set_box(pg, big)
    _, fb = s.submit()
    check(fb is not None and fb[0] == 0, "an above-range height (%s) scores 0 (app says %s)" % (big, fb))
    mid = fmt(round(0.5 * g * T * T, 2))
    set_box(pg, mid)
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the middle of the window (%s m) scores full marks (app says %s)" % (mid, fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_control_only(browser):
    """scenario 5: slider only, never typed, never submitted: dirty tracking and autosave"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    p = problem(pg)
    pg.wait_for_timeout(2500)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    g = grid(p)
    v = g[int(len(g) * 0.3)]
    pg.locator(RANGE).fill(v)
    check(box(pg).input_value() == v, "the slider wrote %s into the answer box" % v)
    pg.wait_for_timeout(1500)
    shot(pg, "freefall_5_slider.png")
    n = len(s.calls)
    pg.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    pg.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the slider-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    check(box(pg).input_value() == v, "the unsubmitted slider height came back after a reload (%s)" % box(pg).input_value())
    check(pg.locator(RANGE).input_value() == v and height_attr(pg) == v, "and the sim reopened at %s m" % v)
    rec = server_record()
    check(bool(re.search(r'[\\"]' + re.escape(v) + r'[\\"]', rec["raw"])) and rec["autosave"], "the server's own record holds the %s the student never submitted" % v)
    check(rec["score"] == 0.0 and "Score on last try" not in pg.locator("body").inner_text() and pg.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    n = len(s.calls)
    pg.wait_for_timeout(3000)
    check(not [c for c in s.calls[n:] if "autosave" in c], "restoring the saved height queued nothing new to save")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_drop_only(browser):
    """scenario 6: a student who only presses Drop (never touches the slider or the box) still has the height saved"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    p = problem(pg)
    check(box(pg).input_value() == "", "the box starts empty")
    start = height_attr(pg)
    # not drop(), which waits out the fall: the box is written on the press, and the page has to
    # close within the 3 seconds before the app's own autosave sends it
    pg.locator(SIM + " [data-role=drop]").click()
    check(box(pg).input_value() == start, "Drop wrote the height dropped from (%s) into the box" % start)
    n = len(s.beacons)
    pg.reload()
    pg.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.beacons[n:]), "the Drop-only answer was flushed by autosave on unload")
    s.reopen(READY)
    check(box(pg).input_value() == start and height_attr(pg) == start, "and it came back after reopening (%s)" % box(pg).input_value())
    s.close()


def php_page(g, T, stua="", tol=0.1, planet="P"):
    code = ('global $allowedmacros;$allowedmacros=array();require "/var/www/html/assessment/libs/freefall.php";'
            'echo freefallsetup(%s,1,null,array("planet"=>%s,"g"=>%s,"target"=>%s,"tol"=>%s));'
            % (json.dumps(stua), json.dumps(planet), g, T, tol))
    return subprocess.run([CTR, "exec", APP, "php", "-r", code], capture_output=True, text=True, check=True).stdout


HARNESS = """<!doctype html><html><body><script>var initstack=[];var evlog=[];</script>
<input id="qn0" type="text" value="%s">
<script>var b=document.getElementById("qn0");["input","change"].forEach(function(t){b.addEventListener(t,function(){evlog.push(t+":"+b.value);});});</script>
%s
<script>initstack.forEach(function(f){f();});</script></body></html>"""


def load(browser, g, T, box_value="", stua="", planet="P", reduced=False):
    page = browser.new_page(viewport={"width": 800, "height": 1000}, reduced_motion="reduce" if reduced else "no-preference")
    errs = []
    page.on("pageerror", lambda e: errs.append("pageerror: " + str(e)))
    page.on("console", lambda m: errs.append("console: " + m.text[:200]) if m.type == "error" else None)
    page.set_content(HARNESS % (box_value, php_page(g, T, stua, planet=planet)))
    page.wait_for_timeout(200)
    return page, errs


def ball(page):
    x, y, r = [float(v) for v in page.locator(SIM + " canvas").get_attribute("data-ball").split(",")]
    return x, y, r


def inside_canvas(page, b):
    """The whole ball is on the canvas and on or above the ground line."""
    w, h = page.evaluate("[document.querySelector('.freefallsim canvas').width, document.querySelector('.freefallsim canvas').height]")
    x, y, r = b
    return r <= x <= w - r and r <= y and y + r <= h - 34 + 0.5


def red_at(page, b):
    px = page.evaluate("(b)=>Array.from(document.querySelector('.freefallsim canvas').getContext('2d').getImageData(Math.round(b[0]),Math.round(b[1]),1,1).data)", list(b))
    return px[0] > 180 and px[1] < 80 and px[2] < 80


def scenario_extremes(browser):
    """scenario 7: the object stays on the canvas at the minimum and maximum height on all four planets, and the clock and markers work"""
    for name, g in PLANETS.items():
        for T in (2.5,):
            page, errs = load(browser, g, T, planet=name)
            tag = "%s g=%s T=%s" % (name, g, T)
            p = problem(page)
            check(p["planet"] == name and p["g"] == g, "%s: standalone page built by the library under test" % tag)
            # the slider extremes
            for label, v in (("minimum", p["min"]), ("maximum", p["max"])):
                page.locator(RANGE).fill(fmt(v))
                b = ball(page)
                check(inside_canvas(page, b) and red_at(page, b) and height_attr(page) == fmt(v) and box(page).input_value() == fmt(v),
                      "%s: slider at %s %s m: ball at (%.0f,%.0f) wholly on the canvas and drawn" % (tag, label, fmt(v), b[0], b[1]))
            # typed extremes: the top works, just above is ignored, the top ball sits above the ground line by the full scale
            set_box(page, fmt(p["max"]))
            btop = ball(page)
            set_box(page, fmt(p["max"] + 1))
            check(ball(page) == btop and height_attr(page) == fmt(p["max"]), "%s: typing above the top changes nothing" % tag)
            # a real drop from the top: every frame stays on the canvas, falls monotonically and ends on the ground
            page.evaluate("""()=>{window.trace=[];var cv=document.querySelector('.freefallsim canvas');
              new MutationObserver(function(){window.trace.push(cv.getAttribute('data-ball'));}).observe(cv,{attributes:true,attributeFilter:['data-ball']});}""")
            t = drop(page)
            trace = [tuple(float(q) for q in r.split(",")) for r in page.evaluate("window.trace")]
            ys = [q[1] for q in trace]
            check(len(trace) > 20 and all(inside_canvas(page, q) for q in trace), "%s: %d frames of a %.2f s drop from %s m, every one wholly on the canvas" % (tag, len(trace), t, p["max"]))
            check(all(b2 >= a2 - 1e-6 for a2, b2 in zip(ys, ys[1:])) and ys[-1] > ys[0] + 100, "%s: the object only falls, from y=%.0f to y=%.0f" % (tag, ys[0], ys[-1]))
            check(abs(ys[-1] - (560 - 34 - 9)) < 1.0, "%s: it ends resting on the ground line (y=%.1f)" % (tag, ys[-1]))
            check(abs(t - math.sqrt(2 * p["max"] / g)) < 0.006, "%s: measured time %.2f s = sqrt(2h/g) = %.3f" % (tag, t, math.sqrt(2 * p["max"] / g)))
            # a drop from the bottom of the range, and the markers
            page.locator(RANGE).fill(fmt(p["min"]))
            drop(page)
            check(page.locator(SIM).get_attribute("data-drops") == "2", "%s: two drops, two faint markers" % tag)
            check(not errs, "%s: no browser errors: %s" % (tag, errs))
            page.close()


def scenario_contract(browser):
    """scenario 8: the box events and restore order of the contract, on a standalone page built by the library under test"""
    # restore from the box first
    page, errs = load(browser, 3.7, 2.5, box_value="12.5", stua="20")
    check(height_attr(page) == "12.5" and page.evaluate("evlog.length") == 0, "restore: a filled box wins over the server value, and fires no events")
    page.close()
    # then the server value
    page, errs = load(browser, 3.7, 2.5, box_value="", stua="20")
    check(height_attr(page) == "20" and page.evaluate("evlog.length") == 0, "restore: with an empty box the saved answer is used, and fires no events")
    page.close()
    # an invalid box falls through to the server value; junk saved answer falls through to the neutral default
    page, errs = load(browser, 3.7, 2.5, box_value="abc", stua="20")
    check(height_attr(page) == "20", "restore: an invalid box falls through to the saved answer")
    page.close()
    page, errs = load(browser, 3.7, 2.5, box_value="", stua="-4")
    p = problem(page)
    check(height_attr(page) == fmt(math.floor(p["max"] / 2 / p["step"] + 0.5) * p["step"]) and page.evaluate("evlog.length") == 0, "restore: nothing valid gives the neutral default (half the range), no events")
    # control path fires input and change with the written value
    page.locator(RANGE).fill(fmt(p["step"] * 40))
    ev = page.evaluate("evlog")
    check(ev == ["input:" + fmt(p["step"] * 40), "change:" + fmt(p["step"] * 40)], "the slider writes the box and fires input then change: %s" % ev)
    page.evaluate("evlog.length=0")
    set_box(page, "5")
    check(page.evaluate("evlog") == ["input:5", "change:5"] and height_attr(page) == "5", "typing is not echoed back: the box was only written by the typist")
    check(not errs, "no browser errors: %s" % errs)
    page.close()
    # reduced motion skips the animation
    page, errs = load(browser, 1.6, 2.0, reduced=True)
    page.locator(SIM + " [data-role=drop]").click()
    try:
        page.wait_for_function("document.querySelector('.freefallsim [data-role=status]').textContent.indexOf('fell for') >= 0", timeout=800)
        answered = True
    except Exception:
        answered = False
    check(answered and page.locator(SIM + " [data-role=clock]").inner_text() == "%.2f s" % math.sqrt(2 * float(height_attr(page)) / 1.6),
          "reduced motion: Drop answered at once with the final time and no animation")
    page.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_right_and_wrong, scenario_low_edge, scenario_high_edge, scenario_junk, scenario_control_only, scenario_drop_only,
         scenario_extremes, scenario_contract])
