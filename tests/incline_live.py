"""Live-app checks for the incline sim, run as a student in the real assess2 client.
Started by `SIM=incline sh tests/sim_live.sh`, which builds the stack and sets the PROJV_* environment.

Each scenario starts from a fresh attempt, and the app draws a new random problem every time. The seeded assessment
allows 3 submissions per attempt, so scenarios stay within that. The expected answers are computed here, independently
of the PHP: a = g(sin t - mu cos t) = g sqrt(1+mu^2) sin(t - atan mu), so a = target +/- tol is
t = asin((target +/- tol) / (g sqrt(1+mu^2))) + atan(mu).
"""
import math
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, run, shot  # noqa: E402

READY = ".inclinesim canvas"
SLIDER = ".inclinesim input[type=range]"
BOX = "#qn0"


def accel(theta, mu, g):
    a = g * (math.sin(math.radians(theta)) - mu * math.cos(math.radians(theta)))
    return a if a > 1e-9 else 0.0


def edges(mu, g, target, tol):
    """The real-valued edges (degrees) of the one band of angles that score."""
    k = g * math.sqrt(1 + mu * mu)
    phi = math.degrees(math.atan(mu))
    lo = math.degrees(math.asin((target - tol) / k)) + phi
    hi = math.degrees(math.asin((target + tol) / k)) + phi
    return lo, hi


def grid(x):
    return round(x, 1)


def problem(s):
    """The problem as the student reads it, from the page itself: mu, g, target, tol, max angle."""
    desc = s.page.locator(".inclinesim .sr-only").inner_text()
    mg = re.search(r"friction is (\d+(?:\.\d+)?) and g is (\d+(?:\.\d+)?) meters", desc)
    mu, g = float(mg.group(1)), float(mg.group(2))
    m = re.search(r"from 0 to (\d+(?:\.\d+)?) degrees, so that the block accelerates down the ramp at (\d+(?:\.\d+)?) meters per second squared, give or take (\d+(?:\.\d+)?)", desc)
    return desc, mu, g, float(m.group(2)), float(m.group(3)), float(m.group(1))


def release(s, angle):
    """Type the angle in the answer box (as the app's students do), press Release, wait for the result text."""
    p = s.page
    p.locator(".inclinesim [data-role=status]").evaluate("e => e.textContent = ''")
    p.locator(BOX).fill(str(angle))
    p.locator(".inclinesim [data-role=release]").click()
    p.wait_for_function("(function(){var t=document.querySelector('.inclinesim [data-role=status]').textContent;"
                        "return t.indexOf('Measured acceleration')>=0||t.indexOf('does not move')>=0;})()", timeout=12000)
    return p.locator(".inclinesim [data-role=status]").inner_text()


def measured(text):
    m = re.search(r"Measured acceleration: ([\d.]+)", text)
    return float(m.group(1)) if m else None


# The canvas, as a student sees it: how far the RAMP (near-black line) and the BLOCK (orange) reach, in canvas pixels
# (the canvas is 640x340). The ground line (grey) and the "Angle" label (top right) are excluded because they would
# hide clipping: the ground line spans the width and the label sits at the top edge in every frame.
BBOX = """() => {
  var cv = document.querySelector('.inclinesim canvas'), d = cv.getContext('2d').getImageData(0, 0, cv.width, cv.height).data;
  var x0 = cv.width, y0 = cv.height, x1 = -1, y1 = -1, n = 0, i, x, y, r, g, b;
  for (i = 0; i < d.length; i += 4) {
    r = d[i]; g = d[i + 1]; b = d[i + 2];
    if (d[i + 3] === 0) continue;
    var dark = r < 70 && g < 70 && b < 70, orange = r > 190 && g > 90 && g < 150 && b < 40;
    if (!dark && !orange) continue;
    x = (i / 4) % cv.width; y = Math.floor((i / 4) / cv.width);
    if (x > cv.width * 0.7 && y < 34) continue;
    n++;
    if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
  }
  return {x0: x0, y0: y0, x1: x1, y1: y1, n: n, w: cv.width, h: cv.height};
}"""


def inside(b, margin=4):
    return b["n"] > 300 and b["x0"] >= margin and b["y0"] >= margin and b["x1"] <= b["w"] - 1 - margin and b["y1"] <= b["h"] - 1 - margin


def scenario_wrong_then_low_edge(browser):
    """scenario 1: render, no leaks, a wrong angle then the low edge of the band through Submit, gradebook, reopen"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    check(p.locator(READY).count() == 1, "the real assess2 app rendered the sim inside the question")
    check(p.locator(BOX).count() == 1, "the app's own answer box (qn0) sits beside it")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    desc, mu, g, target, tol, amax = problem(s)
    lo, hi = edges(mu, g, target, tol)
    print("   the page says mu=%s g=%s target=%s tol=%s range 0-%s; independently computed band %.3f to %.3f deg" % (mu, g, target, tol, amax, lo, hi))
    check(0.1 <= mu <= 0.45 and g == 9.8 and target >= 0.5 and amax == 60, "the problem on the page is in the specified ranges")
    check(p.locator(BOX).input_value() == "" and p.locator(SLIDER).input_value() == "0", "it opens flat (0 degrees) with an empty box: the opening position is not an answer")
    check(p.locator("label[for]", has_text="Ramp angle").count() == 1, "the slider has a visible label")
    check(p.locator(".inclinesim [role=status][aria-live=polite]").count() == 1 and p.locator(".inclinesim canvas[aria-hidden=true]").count() == 1,
          "polite live status region, canvas hidden from assistive tech")
    html = p.content()
    check("inclinescore" not in html and "inclineband" not in html and "Any ramp angle" not in html, "no grading call or worked answer in the page the student gets")
    check(not any(str(x) in desc for x in (grid(lo), grid(hi))), "the band edges are not in the page description")
    shot(p, "incline_1_opened.png")

    text = release(s, 0)  # flat never moves the block, whatever mu is (a fixed 10 degrees would move it for small mu)
    check("does not move" in text and measured(text) is None, "angle 0: the sim says the block does not move: %s" % text)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave the wrong angle no credit (app says %s)" % (fb,))

    low_in = grid(math.ceil(lo * 10) / 10 + 0.1)  # one slider step inside the edge, clear of any float tie
    text = release(s, low_in)
    got = measured(text)
    check(got is not None and abs(got - accel(low_in, mu, g)) <= 0.011, "released at %s: measured acceleration %s matches independent a = %.3f" % (low_in, got, accel(low_in, mu, g)))
    check(abs(accel(low_in, mu, g) - target) <= tol, "...which is within %s of the target %s" % (tol, target))
    check("the block slid" in text and re.search(r"in [\d.]+ s", text) is not None, "the status gives the distance and the time: %s" % text)
    check(re.fullmatch(r"t = [\d.]+ s", p.locator(".inclinesim [data-role=clock]").inner_text()) is not None and p.locator(".inclinesim [data-role=clock]").inner_text() != "t = 0.00 s",
          "the clock shows the slide time afterwards")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks (app says %s)" % (fb,))
    shot(p, "incline_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    saved = p.locator(BOX).input_value()
    shown = p.locator(SLIDER).input_value()
    check(saved != "" and abs(float(saved) - low_in) < 0.06, "reopening restores the submitted angle into the answer box (%s)" % saved)
    check(shown != "" and abs(float(shown) - float(saved)) <= 0.1, "...and the sim reopens at that angle (slider %s)" % shown)
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def scenario_high_edge(browser):
    """scenario 2: the word wrong, one step outside the high edge, and the high edge itself, through Submit"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    _, mu, g, target, tol, _ = problem(s)
    lo, hi = edges(mu, g, target, tol)
    print("   mu=%s g=%s target=%s tol=%s band %.3f to %.3f" % (mu, g, target, tol, lo, hi))
    p.locator(BOX).fill("wrong")
    _, fb = s.submit()
    check(fb is not None and fb[0] == 0, "typing the word wrong scores 0 (app says %s)" % (fb,))
    out = grid(math.floor(hi * 10) / 10 + 0.1)  # the first step above the band
    release(s, out)
    check(abs(accel(out, mu, g) - target) > tol, "angle %s is one step above the band: a = %.3f, target %s" % (out, accel(out, mu, g), target))
    _, fb = s.submit()
    check(fb is not None and fb[0] == 0, "...and the real scorer gives it no credit (app says %s)" % (fb,))
    high_in = grid(math.floor(hi * 10) / 10 - 0.1)  # one slider step inside the high edge
    text = release(s, high_in)
    got = measured(text)
    check(got is not None and abs(got - accel(high_in, mu, g)) <= 0.011 and abs(accel(high_in, mu, g) - target) <= tol,
          "released at %s: measured acceleration %s matches a = %.3f, inside the band" % (high_in, got, accel(high_in, mu, g)))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks at the high edge (app says %s)" % (fb,))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_extremes(browser):
    """scenario 3: canvas at 0, 60 and just above the sliding threshold; the answer box and the slider stay in step; trails"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    _, mu, g, target, tol, amax = problem(s)
    thr = math.degrees(math.atan(mu))
    just_above = grid(math.ceil(thr * 10) / 10 + 0.1)
    print("   mu=%s: sliding threshold %.2f deg, just above it %s" % (mu, thr, just_above))
    check(accel(just_above, mu, g) > 0 and accel(just_above - 0.2, mu, g) == 0, "(independent) %s is the first angle that moves the block" % just_above)

    b = p.evaluate(BBOX)
    check(inside(b), "opening, flat ramp: the whole drawing is on the canvas (box %s)" % b)
    p.locator(SLIDER).fill("60")
    b = p.evaluate(BBOX)
    check(inside(b) and b["y0"] < 40, "slider at 60 (not yet released): ramp top and the block's start corner are on the canvas (box %s)" % b)
    p.locator(SLIDER).fill("0")
    for ang in (0, 60, just_above):
        # release, and look at the canvas through the whole slide, not only at the end
        p.locator(".inclinesim [data-role=status]").evaluate("e => e.textContent = ''")
        p.locator(BOX).fill(str(ang))
        p.locator(".inclinesim [data-role=release]").click()
        worst, frames = [], 0
        for _ in range(14):
            b = p.evaluate(BBOX)
            frames += 1
            if not inside(b):
                worst.append(b)
            if p.locator(".inclinesim [data-role=status]").inner_text() != "":
                break
            p.wait_for_timeout(300)
        p.wait_for_function("document.querySelector('.inclinesim [data-role=status]').textContent!==''", timeout=12000)
        b = p.evaluate(BBOX)
        if not inside(b):
            worst.append(b)
        check(not worst, "release at %s deg: ramp and block stay on the canvas in all %d frames sampled (final box x %d-%d, y %d-%d of %dx%d)%s"
              % (ang, frames + 1, b["x0"], b["x1"], b["y0"], b["y1"], b["w"], b["h"], "" if not worst else " BAD: %s" % worst[:2]))
        text = p.locator(".inclinesim [data-role=status]").inner_text()
        if ang == 0:
            check("does not move" in text and "0 m/s" in text, "0 degrees: the sim says the block does not move, a = 0")
            shot(p, "incline_3_flat.png")
        elif ang == 60:
            check(b["y1"] - b["y0"] >= 0.7 * b["h"], "60 degrees: the scale is sized for it, the ramp fills at least 70%% of the canvas height (%d of %d px)" % (b["y1"] - b["y0"], b["h"]))
            got = measured(text)
            check(got is not None and abs(got - accel(60, mu, g)) <= 0.011, "60 degrees: block slides, measured %s matches independent a = %.3f" % (got, accel(60, mu, g)))
            shot(p, "incline_3_steep.png")
        else:
            got = measured(text)
            check(got is not None and abs(got - accel(just_above, mu, g)) <= 0.011, "%s degrees (just over the threshold): block creeps, measured %s matches a = %.4f" % (ang, got, accel(just_above, mu, g)))
    check(p.locator(".inclinesim").get_attribute("data-trails") == "2", "the two releases that moved the block left faint trails (data-trails=%s)" % p.locator(".inclinesim").get_attribute("data-trails"))
    b = p.evaluate(BBOX)
    check(inside(b), "with trails on the canvas the drawing is still fully visible")

    # typing in the answer box drives the sim; anything else is ignored without error
    p.locator(BOX).fill("45")
    check(p.locator(SLIDER).input_value() == "45", "typing 45 in the box moves the slider to 45")
    p.locator(BOX).fill("30")
    check(p.locator(SLIDER).input_value() == "30", "typing 30 moves it to 30")
    # junk must leave the ramp where it was (30), including values that would be valid angles if sloppily cleaned
    for bad in ("abc", "75", "-5", "", "4 5", "3 0", "4,5", "1e1000", "45deg", "0x10", "--5", "NaN"):
        p.locator(BOX).fill(bad)
        check(p.locator(SLIDER).input_value() == "30" and p.locator(".inclinesim [data-role=angle]").inner_text().startswith("30"), "typing %r is ignored: the ramp stays at 30" % bad)
    p.locator(BOX).fill(" 40 ")
    check(p.locator(SLIDER).input_value() == "40", "surrounding spaces are fine: ' 40 ' moves the ramp to 40 (the server trims too)")
    p.locator(BOX).fill("60")
    check(p.locator(SLIDER).input_value() == "60", "60 (the top of the range) is accepted")
    p.locator(BOX).fill("0")
    check(p.locator(SLIDER).input_value() == "0", "0 (the bottom of the range) is accepted")
    check(not s.errs, "no browser errors, including after bad input: %s" % s.errs)
    s.close()


def scenario_slider_only(browser):
    """scenario 4: only the slider moves; never typed, never submitted: the app's autosave keeps it, and it is restored"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    p.wait_for_timeout(2500)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    p.locator(SLIDER).fill("37.3")
    check(p.locator(BOX).input_value() == "37.3", "the slider wrote 37.3 into the answer box")
    p.wait_for_timeout(1500)
    shot(p, "incline_4_slider.png")
    n = len(s.calls)
    p.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    p.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the slider-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    check(p.locator(BOX).input_value() == "37.3", "the unsubmitted slider angle came back after a reload (%s)" % p.locator(BOX).input_value())
    check(p.locator(SLIDER).input_value() == "37.3" and p.locator(".inclinesim [data-role=angle]").inner_text().startswith("37.3"), "and the sim reopened at 37.3 degrees")
    rec = server_record()
    check("37.3" in rec["raw"] and rec["autosave"], "the server's own record holds the 37.3 the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in p.locator("body").inner_text() and p.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_phone_submit(browser):
    """scenario 5: on a phone-width window the sentence written when the block stops does not move the Submit button"""
    for width in (390, 320):
        fresh_attempt()
        s = Student(browser)
        s.open(READY)
        p = s.page
        p.set_viewport_size({"width": width, "height": 700})
        p.wait_for_timeout(1200)
        _, mu, g, target, tol, amax = problem(s)
        btn = p.get_by_role("button", name=re.compile("^(Check answer|Try again)"))

        def top():
            return btn.bounding_box()["y"] + p.evaluate("window.scrollY")

        slid = 0
        # the sentence is written when the slide ends; its text is longest for a long slide time, i.e. a shallow slope
        for angle in (grid(amax), grid(amax * 0.6), grid(amax * 0.35)):
            p.locator(".inclinesim [data-role=status]").evaluate("e => e.textContent = ''")
            p.locator(BOX).fill(str(angle))
            p.locator(".inclinesim [data-role=release]").click()
            p.wait_for_timeout(150)
            early = top()
            had = p.locator(".inclinesim [data-role=status]").inner_text()
            p.wait_for_function("(function(){var t=document.querySelector('.inclinesim [data-role=status]').textContent;"
                                "return t.indexOf('Measured acceleration')>=0||t.indexOf('does not move')>=0;})()", timeout=15000)
            p.wait_for_timeout(300)
            text = p.locator(".inclinesim [data-role=status]").inner_text()
            if "Measured acceleration" not in text:
                continue  # the block did not move at this angle: the sentence came at once, with the click, not later
            slid += 1
            rows = p.evaluate("""e => { const r = document.createRange(); r.selectNodeContents(e); return new Set([...r.getClientRects()].map(q => Math.round(q.top))).size; }""",
                              p.locator(".inclinesim [data-role=status]").element_handle())
            check(had == "", "%d px wide, %s deg: the sentence is not written yet 150 ms after Release (%r)" % (width, angle, had[:40]))
            check(abs(top() - early) <= 1, "%d px wide, %s deg: the Submit button did not move when the sentence was written (%.1f -> %.1f px; the sentence takes %d rows)" % (width, angle, early, top(), rows))
            p.wait_for_timeout(1500)
        check(slid >= 1, "%d px wide: the block slid at one angle at least, so the late sentence was exercised (%d)" % (width, slid))
        p.locator(BOX).fill(str(grid(amax * 0.6)))
        p.locator(BOX).evaluate("e => e.blur()")  # the app's entry-tips dropdown, shown while the box has focus, can cover Submit at 320 px
        p.wait_for_timeout(500)
        posted, fb = s.submit()
        check(any("scorequestion" in u for u in posted) and fb is not None, "%d px wide: one press on Submit posted the answer to the scorer (%s, score %s)" % (width, posted, fb))
        check(not s.errs, "%d px wide: no browser errors: %s" % (width, s.errs))
        s.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_wrong_then_low_edge, scenario_high_edge, scenario_extremes, scenario_slider_only, scenario_phone_submit])
