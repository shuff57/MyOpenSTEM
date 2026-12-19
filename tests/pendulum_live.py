"""Live-app checks for the pendulum sim, run as a student in the real assess2 client.
Run it with:  SIM=pendulum sh tests/sim_live.sh      (sim_live.sh builds the stack and sets the PROJV_* environment)

The app draws a new random problem (and a random planet) for every fresh attempt, so each scenario reads the problem
from the page and computes the expected answer independently here, from T = 2 pi sqrt(L / g). Nothing is imported
from the PHP library.
"""
import math
import os
import re
import subprocess
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import APP, CTR, check, fresh_attempt, run, server_record, shot, Student  # noqa: E402

READY = ".pendsim canvas"
SIM = ".pendsim"


def period(L, g):
    return 2 * math.pi * math.sqrt(L / g)


def boxstr(v):
    """What the sim writes into the answer box for a length: String(Number(v.toFixed(4)))."""
    return ("%.4f" % v).rstrip("0").rstrip(".")


def problem(s):
    """The problem as the student gets it: g, target, tolerance, slider range and step, all read from the page.
    Returns a dict, or None (after a failed check) when the page does not say what it should."""
    desc = s.page.locator(SIM + " .sr-only").text_content() or ""
    sl = s.page.locator(SIM + " input[type=range]")
    m1 = re.search(r"pendulum on (.+?), where g is ([\d.]+) meters per second squared", desc)
    m2 = re.search(r"from ([\d.]+) to ([\d.]+) meters, so that the period equals ([\d.]+) seconds, give or take ([\d.]+) seconds", desc)
    if not check(bool(m1 and m2), "the page states the planet, g, the length range, the target period and the tolerance (%r)" % desc[:120]):
        return None
    p = {"planet": m1.group(1), "g": float(m1.group(2)), "lmin": float(m2.group(1)), "lmax": float(m2.group(2)),
         "T": float(m2.group(3)), "tol": float(m2.group(4)),
         "min": float(sl.get_attribute("min")), "max": float(sl.get_attribute("max")), "step": float(sl.get_attribute("step")),
         "desc": desc}
    p["dec"] = len(sl.get_attribute("step").split(".")[1]) if "." in sl.get_attribute("step") else 0
    p["Lstar"] = p["g"] * (p["T"] / (2 * math.pi)) ** 2
    p["lo"] = p["g"] * ((p["T"] - p["tol"]) / (2 * math.pi)) ** 2
    p["hi"] = p["g"] * ((p["T"] + p["tol"]) / (2 * math.pi)) ** 2
    n = int(round((p["max"] - p["min"]) / p["step"]))
    p["grid"] = [round(p["min"] + i * p["step"], p["dec"]) for i in range(n + 1)]
    p["hits"] = [v for v in p["grid"] if scores(p, v)]
    print("   %s: g=%s, target %s +/- %s s; slider %s..%s step %s; window %.4f..%.4f m (%d slider positions score)"
          % (p["planet"], p["g"], p["T"], p["tol"], p["min"], p["max"], p["step"], p["lo"], p["hi"], len(p["hits"])), flush=True)
    return p


def scores(p, L):
    return L > 0 and abs(period(L, p["g"]) - p["T"]) <= p["tol"] + 1e-9


def read(s):
    pg = s.page
    return {"box": pg.locator("#qn0").input_value(), "slider": pg.locator(SIM + " input[type=range]").input_value(),
            "out": pg.locator(SIM + " [data-role=length]").text_content(),
            "watch": pg.locator(SIM + " [data-role=watch]").text_content(),
            "status": pg.locator(SIM + " [data-role=status]").text_content()}


def type_box(s, text):
    s.page.locator("#qn0").fill(text)
    s.page.wait_for_timeout(150)


def slide(s, v):
    s.page.locator(SIM + " input[type=range]").fill(boxstr(v))
    s.page.wait_for_timeout(150)


def submit(s):
    """Press Submit Question and wait for the app's own scorequestion round trip to finish, so a second submit in the
    same attempt cannot read the first one's score. Returns ((score, possible) or None)."""
    n = len(s.calls)
    s.page.get_by_role("button", name="Submit Question").click()
    for _ in range(150):
        if any("scorequestion" in c for c in s.calls[n:]):
            break
        s.page.wait_for_timeout(100)
    s.page.wait_for_load_state("networkidle")
    s.page.wait_for_timeout(700)
    text = s.page.locator("body").inner_text().replace("\u2068", "").replace("\u2069", "")
    m = re.search(r"Score on last try: (\S+) of (\S+) pts", text)
    return (float(m.group(1)), float(m.group(2))) if m else None


def try_answer(s, text, want_full, why):
    """Put text in the answer box, Submit it through the real app, and check the score."""
    type_box(s, text)
    fb = submit(s)
    if want_full:
        check(fb is not None and fb[0] == fb[1] > 0, "%s: full marks (app says %s)" % (why, fb))
    else:
        check(fb is not None and fb[0] == 0, "%s: no credit (app says %s)" % (why, fb))
    return fb


def scenario_render_and_grade(browser):
    """scenario 1: renders in the real app; a wrong length scores 0, the right one full marks, the gradebook holds it, reopening restores it"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    check(s.page.locator(SIM + " canvas").count() == 1, "the real assess2 app rendered the sim inside the question")
    check(s.page.locator("#qn0").count() == 1, "the app's own answer box (qn0) sits beside it")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    p = problem(s)
    if not p:
        s.close()
        return
    shot(s.page, "live_1_question.png")
    check(s.page.locator("#qn0").input_value() == "", "a fresh question opens with an empty answer box (the default slider position is not an answer)")
    d = float(s.page.locator(SIM + " input[type=range]").input_value())
    check(p["min"] <= d <= p["max"] and not scores(p, d), "the default slider position %s is in range and does not already score (T=%.3f vs target %s)" % (d, period(d, p["g"]), p["T"]))
    check(abs(d - round(d / p["step"]) * p["step"]) < 1e-9, "the default sits on a slider step")
    check(len(p["hits"]) >= 2, "at least two slider positions score for this problem (%s)" % p["hits"][:6])
    check(p["lmin"] == p["min"] and p["lmax"] == p["max"], "the page text and the slider agree on the length range")
    html = s.page.content()
    check("pendulumscore" not in html and "A string length of about" not in html, "no grading call or worked answer in the page the student gets")
    check(("%.3f" % p["Lstar"]) not in html, "the correct length %.3f m is not in the page the student gets" % p["Lstar"])

    # a wrong length by the slider alone, far from the window, through Submit
    wrong = min(p["grid"], key=lambda v: abs(v - 0.5 * p["Lstar"]))
    check(not scores(p, wrong) and abs(period(wrong, p["g"]) - p["T"]) > p["tol"] * 3, "precondition: %s m misses by well over the tolerance (T=%.3f)" % (wrong, period(wrong, p["g"])))
    slide(s, wrong)
    check(s.page.locator("#qn0").input_value() == boxstr(wrong), "the slider wrote %s into the answer box" % boxstr(wrong))
    n = len(s.calls)
    fb = submit(s)
    check(any("scorequestion" in u for u in s.calls[n:]), "Submit posted the answer to assess2/scorequestion.php (%s)" % s.calls[n:])
    check(fb is not None and fb[0] == 0, "the real scorer gave the wrong length no credit (app says %s)" % (fb,))
    # the right length, typed
    right = round(p["Lstar"], 3)
    check(scores(p, right), "precondition: %s m scores by the independent formula" % right)
    type_box(s, str(right))
    check(abs(float(s.page.locator(SIM + " input[type=range]").input_value()) - right) <= p["step"], "typing the length moved the slider to it")
    fb = submit(s)
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for %s m (app says %s)" % (right, fb))
    shot(s.page, "live_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    r = read(s)
    check(r["box"] == str(right), "reopening restores the submitted length into the answer box (%s)" % r["box"])
    check(r["slider"] != "" and abs(float(r["slider"]) - right) <= p["step"], "...and the sim reopens at that length (slider %s)" % r["slider"])
    check(r["out"].strip() == boxstr(right) + " m", "...and the readout says so (%s)" % r["out"])
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def scenario_alternatives(browser):
    """scenario 2: every valid length scores (both ends of the window, slider positions), near misses and junk do not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    lo_out, hi_out = round(p["lo"] - 0.0015, 4), round(p["hi"] + 0.0015, 4)
    lo_in, hi_in = round(p["lo"] + 0.0005, 4), round(p["hi"] - 0.0005, 4)
    check(not scores(p, lo_out) and not scores(p, hi_out) and scores(p, lo_in) and scores(p, hi_in),
          "precondition: %s and %s sit just outside the window, %s and %s just inside" % (lo_out, hi_out, lo_in, hi_in))
    try_answer(s, str(lo_out), False, "just below the short end of the window (%s m)" % lo_out)
    try_answer(s, str(hi_out), False, "just above the long end of the window (%s m)" % hi_out)
    try_answer(s, str(lo_in), True, "just inside the short end (%s m)" % lo_in)
    s.close()

    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    hi_in = round(p["hi"] - 0.0005, 4)
    check(scores(p, hi_in), "precondition: %s m is just inside the long end" % hi_in)
    try_answer(s, str(hi_in), True, "just inside the long end (%s m)" % hi_in)
    s.close()

    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p or not check(len(p["hits"]) >= 2, "the slider alone can reach the window"):
        s.close()
        return
    right = round(p["Lstar"], 3)
    junk = "%s abc" % right
    check(float(junk.split()[0]) == right and scores(p, right), "precondition: the scoring length %s with junk after it would score if only its leading number were read" % right)
    try_answer(s, "wrong", False, "the word wrong")
    try_answer(s, junk, False, "a scoring length with junk after it (%r)" % junk)
    slide(s, p["hits"][-1])
    check(s.page.locator("#qn0").input_value() == boxstr(p["hits"][-1]), "the slider wrote its last scoring position %s into the box" % p["hits"][-1])
    n = len(s.calls)
    fb = submit(s)
    check(fb is not None and fb[0] == fb[1] > 0, "the slider's last scoring position %s scores full marks, the slider alone is enough (app says %s)" % (p["hits"][-1], fb))
    s.close()

    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p or not check(len(p["hits"]) >= 2, "the slider alone can reach the window"):
        s.close()
        return
    right = round(p["Lstar"], 3)
    with_units = "%s m" % right
    check(scores(p, right), "precondition: %s scores, so %r would pass if the units were stripped" % (right, with_units))
    try_answer(s, with_units, False, "a scoring length with units (%r)" % with_units)
    slide(s, p["hits"][0])
    fb = submit(s)
    check(fb is not None and fb[0] == fb[1] > 0, "the slider's first scoring position %s scores full marks (app says %s)" % (p["hits"][0], fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_sim_inputs(browser):
    """scenario 3: Swing with reduced motion, the stopwatch result, typing in the box (valid updates the sim, invalid is ignored)"""
    fresh_attempt()
    s = Student(browser)
    s.page.emulate_media(reduced_motion="reduce")
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    check(read(s)["box"] == "" and "0.00 s" in read(s)["watch"], "opens with an empty box and the stopwatch at 0.00 s")
    L = p["grid"][len(p["grid"]) // 3]
    slide(s, L)
    r = read(s)
    check(r["box"] == boxstr(L) and r["out"].strip() == boxstr(L) + " m", "the slider wrote %s and the readout says %s" % (r["box"], r["out"]))
    s.page.locator(SIM + " [data-role=swing]").click()
    s.page.wait_for_timeout(200)
    r = read(s)
    T = period(L, p["g"])
    m = re.search(r"Length ([\d.]+) m: 10 swings took ([\d.]+) s, so the period is ([\d.]+) s\.", r["status"])
    if check(bool(m), "with prefers-reduced-motion Swing shows the result at once (status %r)" % r["status"]):
        ten, per = float(m.group(2)), float(m.group(3))
        check(abs(ten - 10 * T) <= 0.0051 and abs(per - T) <= 0.00051, "the ten swing time %.2f s and the period %.3f s match 2 pi sqrt(L/g) = %.4f s" % (ten, per, T))
        check(abs(per * 10 - ten) <= 0.006, "the displayed period is the displayed ten swing time over 10")
    check("10 of 10" in r["watch"] and ("%.2f" % (10 * T)) in r["watch"], "the stopwatch shows 10 of 10 swings and %.2f s (%r)" % (10 * T, r["watch"]))

    # Swing writes the length it swings into the box when the box does not already hold it
    fresh_attempt()
    s.reopen(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    r = read(s)
    d = float(r["slider"])
    check(r["box"] == "", "after a fresh attempt the box is empty again")
    s.page.locator(SIM + " [data-role=swing]").click()
    s.page.wait_for_timeout(200)
    check(read(s)["box"] == boxstr(d), "Swing on an untouched sim writes the length it swung (%s) into the box" % boxstr(d))

    # typing: a valid length updates the sim, anything else is ignored without error
    cur = read(s)
    x = p["grid"][int(len(p["grid"]) * 0.7)]
    check(boxstr(x) != cur["box"], "precondition: %s differs from the current length %s" % (x, cur["box"]))
    type_box(s, boxstr(x))
    r = read(s)
    check(abs(float(r["slider"]) - x) <= p["step"] / 2 + 1e-9 and r["out"].strip() == boxstr(x) + " m", "typing %s moves the slider and the readout (%s, %s)" % (boxstr(x), r["slider"], r["out"]))
    check("0.00 s" in r["watch"] and r["status"] == "", "...and resets the stopwatch and the result")
    between = round(x + p["step"] / 3, 4)
    type_box(s, boxstr(between))
    check(read(s)["out"].strip() == boxstr(between) + " m", "a typed length between slider positions is used exactly (%s)" % read(s)["out"])
    base = read(s)
    cur_slider = float(base["slider"])
    y = p["grid"][int(len(p["grid"]) * 0.25)]  # somewhere else on the slider, for the "leading number" cases
    # Each case is something a sloppy sim would act on: read the leading number, or clamp to the range. The precondition
    # says what such a sim would have done (moved the slider somewhere else), so a slider that stays put proves it was ignored.
    cases = [
        ("%sabc" % boxstr(y), "a number with junk after it", abs(y - cur_slider) > p["step"] / 2, "would jump to %s" % y),
        ("%s m" % boxstr(y), "a length with units", abs(y - cur_slider) > p["step"] / 2, "would jump to %s" % y),
        ("", "a blank box", abs(cur_slider - p["min"]) > 1e-9, "would clamp to the minimum %s" % p["min"]),
        (boxstr(p["max"] * 1.5), "a length above the slider range", abs(cur_slider - p["max"]) > 1e-9, "would clamp to the maximum %s" % p["max"]),
        ("-" + boxstr(y), "a negative length", abs(cur_slider - p["min"]) > 1e-9, "would clamp to the minimum %s" % p["min"]),
        ("0", "zero", abs(cur_slider - p["min"]) > 1e-9, "would clamp to the minimum %s" % p["min"]),
        ("wrong", "the word wrong", True, "has no number to act on"),
    ]
    for text, label, pre, what in cases:
        check(pre, "precondition for %s: a sloppy sim %s, the slider now sits at %s" % (label, what, cur_slider))
        type_box(s, text)
        r = read(s)
        check(r["slider"] == base["slider"] and r["out"] == base["out"], "typing %s (%r) is ignored without error (slider %s, readout %s)" % (label, text, r["slider"], r["out"]))
    check(not s.errs, "no browser errors from any of that: %s" % s.errs)
    shot(s.page, "live_3_sim.png")
    s.close()


def scenario_real_time(browser):
    """scenario 4: without reduced motion Swing runs in real time at the true period, the stopwatch follows, a run completes"""
    fresh_attempt()
    s = Student(browser)
    s.page.emulate_media(reduced_motion="no-preference")
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    L = p["grid"][int(len(p["grid"]) * 0.55)]
    T = period(L, p["g"])
    slide(s, L)
    cv = s.page.locator(SIM + " canvas")
    img0 = cv.evaluate("c => c.toDataURL()")
    t0 = time.time()
    s.page.locator(SIM + " [data-role=swing]").click()
    s.page.wait_for_timeout(600)
    img1 = cv.evaluate("c => c.toDataURL()")
    s.page.wait_for_timeout(1400)
    wall = time.time() - t0
    r = read(s)
    m = re.search(r"Stopwatch: ([\d.]+) s\s+Swings: (\d+) of 10", r["watch"])
    if check(bool(m), "the stopwatch is running (%r)" % r["watch"]):
        shown = float(m.group(1))
        check(abs(shown - wall) <= 0.6, "after %.2f s of wall time the stopwatch shows %.2f s: real time" % (wall, shown))
        check(abs(int(m.group(2)) - int(shown // T)) <= 1 and shown < 10 * T, "it has counted %s swing(s) of period %.3f s, as floor(%.2f / %.3f)" % (m.group(2), T, shown, T))
    check(r["status"].startswith("Swinging") and "took" not in r["status"], "no result is shown until 10 swings are done (%r)" % r["status"])
    shot(s.page, "live_4_swinging.png")
    check(img0 != img1, "the picture changes while it swings")
    # moving the slider stops the swing and resets the stopwatch
    slide(s, p["grid"][int(len(p["grid"]) * 0.4)])
    r = read(s)
    check("0.00 s" in r["watch"] and r["status"] == "", "moving the slider mid-swing stops it and resets the stopwatch (%r)" % r["watch"])
    # Show result now finishes a swing in progress
    s.page.locator(SIM + " [data-role=swing]").click()
    s.page.wait_for_timeout(300)
    s.page.locator(SIM + " [data-role=skip]").click()
    r = read(s)
    check("10 swings took" in r["status"] and "10 of 10" in r["watch"], "Show result now finishes a swing in progress at once (%r)" % r["status"])
    # a whole run to the end in real time, at the shortest string so it takes about 3 seconds
    slide(s, p["min"])
    Tm = period(p["min"], p["g"])
    t0 = time.time()
    s.page.locator(SIM + " [data-role=swing]").click()
    ok_ = True
    try:
        s.page.wait_for_function("document.querySelector('.pendsim [data-role=status]').textContent.indexOf('10 swings took') >= 0", timeout=int((10 * Tm + 6) * 1000))
    except Exception as e:
        ok_ = False
        print("   wait failed: %s" % str(e)[:120])
    took = time.time() - t0
    r = read(s)
    check(ok_ and abs(took - 10 * Tm) <= 1.2, "a full run at the shortest length (T=%.3f s) ends after %.2f s of wall time, expected about %.2f s" % (Tm, took, 10 * Tm))
    check("10 of 10" in r["watch"], "the stopwatch ended on 10 of 10 swings (%r)" % r["watch"])
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_autosave(browser):
    """scenario 5: slider only, never typed, never submitted: dirty tracking, autosave on unload, restore, not scored"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return
    s.page.wait_for_timeout(2500)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    # a position that does not score (the problem is random, so 35 percent of the range can land inside the window)
    v = next((g for g in (p["grid"][int(len(p["grid"]) * f)] for f in (0.35, 0.25, 0.45, 0.15, 0.6)) if not scores(p, g)), None)
    if not check(v is not None, "found a slider position that does not score"):
        s.close()
        return
    val = boxstr(v)
    check(not scores(p, v), "precondition: the slider position %s does not score, so this is a pure save/restore check" % val)
    check(s.page.locator("#qn0").input_value() == "", "precondition: the box is empty and nothing was typed")
    s.page.locator(SIM + " input[type=range]").fill(val)
    check(s.page.locator("#qn0").input_value() == val, "the slider wrote %s into the answer box" % val)
    s.page.wait_for_timeout(1500)
    shot(s.page, "live_5_slider.png")
    n = len(s.calls)
    s.page.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    s.page.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the slider-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    r = read(s)
    check(r["box"] == val, "the unsubmitted slider length came back after a reload (%s)" % r["box"])
    check(r["slider"] != "" and abs(float(r["slider"]) - v) <= 1e-9 and r["out"].strip() == val + " m", "and the sim reopened at %s m (slider %s, readout %s)" % (val, r["slider"], r["out"]))
    rec = server_record()
    check(re.search(r'[\\"]%s[\\"]' % re.escape(val), rec["raw"]) is not None and rec["autosave"], "the server's own record holds the %s the student never submitted" % val)
    check(rec["score"] == 0.0 and "Score on last try" not in s.page.locator("body").inner_text(), "nothing was scored: autosave is not a submission")
    # restoring is not a change: leaving again must not save again
    s.page.wait_for_timeout(1500)
    n = len([c for c in s.calls if "autosave" in c])
    s.page.reload()
    s.page.wait_for_load_state("networkidle")
    check(len([c for c in s.calls if "autosave" in c]) == n, "reopening and leaving again sends no further autosave (restoring fired no change)")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


# The picture at the extremes, for all four planets, from the library under test. The app picks one random planet per
# attempt, so this renders the library's own output for each planet in a plain page. It is not the assess2 client.
SAMPLE_PROBLEMS = [("Earth", 9.8), ("the Moon", 1.6), ("Mars", 3.7), ("Jupiter", 24.8)]
PHP_RENDER = ('if(!function_exists("_")){function _($s){return $s;}} $allowedmacros=array(); '
              'require "/var/www/html/assessment/libs/pendulum.php"; '
              'echo pendulumsetup("%s",1,null,array("g"=>%s,"target"=>%s,"tol"=>0.05,"planet"=>"%s"));')
SAMPLE_JS = """
async (ms) => {
  const cv = document.querySelector('.pendsim canvas'), ctx = cv.getContext('2d');
  const red = () => { const d = ctx.getImageData(0, 0, cv.width, cv.height).data;
    let n = 0, x0 = 1e9, x1 = -1, y0 = 1e9, y1 = -1;
    for (let i = 0; i < d.length; i += 4) { if (d[i] > 180 && d[i+1] < 90 && d[i+2] < 90) { const p = i / 4, x = p % cv.width, y = (p - x) / cv.width;
      n++; if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; } }
    return {n, x0, x1, y0, y1}; };
  const rest = red(); const t0 = performance.now(); let minN = 1e9, minCx = 1e9, maxCx = -1e9, minX = 1e9, maxX = -1, minY = 1e9, maxY = -1, frames = 0;
  while (performance.now() - t0 < ms) { await new Promise(r => requestAnimationFrame(r)); const b = red(); frames++;
    if (b.n < minN) minN = b.n; const cx = (b.x0 + b.x1) / 2; if (cx < minCx) minCx = cx; if (cx > maxCx) maxCx = cx;
    if (b.x0 < minX) minX = b.x0; if (b.x1 > maxX) maxX = b.x1; if (b.y0 < minY) minY = b.y0; if (b.y1 > maxY) maxY = b.y1; }
  return {rest, minN, minCx, maxCx, minX, maxX, minY, maxY, frames, W: cv.width, H: cv.height};
}
"""


def render_sim(page, g, target, planet, saved="", boxval=""):
    """Render the library's output the way the assess2 client does (initstack drained after load). saved is the server's
    saved answer given to pendulumsetup, boxval what the answer box already holds when the sim starts. Both are plain
    numbers or short test strings. Counts the input and change events the sim fires on the box in window.boxevents."""
    res = subprocess.run([CTR, "exec", APP, "php", "-r", PHP_RENDER % (saved, g, target, planet)], capture_output=True, text=True)
    html = res.stdout
    if not check("pendsim" in html, "the library renders for %s in the app container%s" % (planet, "" if "pendsim" in html else ": " + res.stderr[:200])):
        return False
    page.set_content('<!doctype html><html><body><script>var initstack=[];window.boxevents=0;</script>'
                     '<input id="qn0" type="text" value="%s">' % boxval
                     + '<script>var b=document.getElementById("qn0");b.addEventListener("input",function(){window.boxevents++;});'
                       'b.addEventListener("change",function(){window.boxevents++;});</script>'
                     + html + '<script>initstack.forEach(function(f){f();});</script></body></html>')
    page.wait_for_selector(SIM + " canvas")
    page.wait_for_timeout(200)
    return True


def scenario_canvas_extremes(browser):
    """scenario 6: the shortest and longest string on all four planets: the bob stays whole on the canvas at full swing"""
    page = browser.new_page(viewport={"width": 900, "height": 900})
    errs = []
    page.on("pageerror", lambda e: errs.append(str(e)))
    page.on("console", lambda m: errs.append(m.text[:200]) if m.type == "error" else None)
    for planet, g in SAMPLE_PROBLEMS:
        for target in (1.1, 2.85):
            if not render_sim(page, g, target, planet):
                continue
            sl = page.locator(SIM + " input[type=range]")
            lmin, lmax = float(sl.get_attribute("min")), float(sl.get_attribute("max"))
            for which, L in (("shortest", lmin), ("longest", lmax)):
                sl.fill(str(L))
                page.wait_for_timeout(100)
                T = period(L, g)
                page.locator(SIM + " [data-role=swing]").click()
                r = page.evaluate(SAMPLE_JS, int(max(0.9, T / 2 + 0.5) * 1000))
                label = "%s T=%s, %s string %s m (period %.2f s)" % (planet, target, which, L, T)
                full = r["rest"]["n"]
                check(full > 200, "%s: the bob is drawn (%d red pixels at rest)" % (label, full))
                check(r["minN"] >= 0.9 * full, "%s: the bob is never clipped over %d frames (fewest red pixels %d of %d)" % (label, r["frames"], r["minN"], full))
                check(r["minX"] >= 2 and r["maxX"] <= r["W"] - 3 and r["minY"] >= 2 and r["maxY"] <= r["H"] - 3,
                      "%s: it stays inside the %dx%d canvas (x %d..%d, y %d..%d)" % (label, r["W"], r["H"], r["minX"], r["maxX"], r["minY"], r["maxY"]))
                if which == "longest":
                    span = r["maxCx"] - r["minCx"]
                    # the string is about 320 px long: +/-8 degrees swings the bob about +/-44 px, so the observed span should be most of 89 px
                    check(span >= 0.8 * 2 * 320 * math.sin(math.radians(8)), "%s: the bob swings both sides of the vertical (centre moved %.0f px)" % (label, span))
                    if target == 2.85:
                        shot(page, "live_6_%s_longest.png" % planet.replace("the ", "").lower())
                else:
                    if target == 2.85:
                        shot(page, "live_6_%s_shortest.png" % planet.replace("the ", "").lower())
    check(not errs, "no browser errors rendering the extremes: %s" % errs)
    page.close()


def scenario_restore_order(browser):
    """scenario 7: restore order is box, then the saved answer, then the default; restoring fires no events (library output in a plain page)"""
    page = browser.new_page(viewport={"width": 900, "height": 700})
    errs = []
    page.on("pageerror", lambda e: errs.append(str(e)))
    g, target = 9.8, 2.0
    cases = [
        ("0.5", "", "0.5", "the saved answer when the box is empty"),
        ("0.5", "0.3", "0.3", "the box over the saved answer"),
        ("0.5", "junk", "0.5", "the saved answer when the box holds junk"),
        ("0.5", "99", "0.5", "the saved answer when the box holds an out of range length"),
        ("", "1.2", "1.2", "the box when there is no saved answer"),
        ("zzz", "", None, "the default when there is no usable answer anywhere"),
    ]
    for saved, boxval, want, label in cases:
        if not render_sim(page, g, target, "Earth", saved, boxval):
            continue
        sl = page.locator(SIM + " input[type=range]")
        dflt = sl.get_attribute("value")
        out = page.locator(SIM + " [data-role=length]").text_content().strip()
        events = page.evaluate("window.boxevents")
        want = want or dflt
        check(out == want + " m" and abs(float(sl.input_value()) - float(want)) <= 0.02 + 1e-9, "restores %s (readout %r, slider %s, expected %s)" % (label, out, sl.input_value(), want))
        check(events == 0, "...and fires no input or change event on the box while restoring (%d)" % events)
        if want == dflt:
            check(page.locator("#qn0").input_value() == boxval, "...and leaves the box as it was (%r)" % page.locator("#qn0").input_value())
    check(not errs, "no browser errors: %s" % errs)
    page.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_render_and_grade, scenario_alternatives, scenario_sim_inputs, scenario_real_time, scenario_autosave, scenario_canvas_extremes, scenario_restore_order])
