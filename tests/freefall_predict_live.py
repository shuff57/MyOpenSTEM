"""Live-app checks for the freefall sim's predict-first variant (docs/freefall-sim.md, "Predict-first variant"), run as a student
in the real assess2 client. Started by:  SIM_VARIANT=predict SIM=freefall sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated release height in meters, #qn1001 holds the sim. Each part is worth
half the points and is graded by the server on its own. The expected answers are computed here in Python from what the page shows
(g, the target time, the tolerance, the slider range), never from the library: h = g t^2 / 2, and the sim's window is the heights
whose fall time sqrt(2h/g) is within the tolerance of the target.
"""
import math
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from freefall_live import READY, SIM, RANGE, problem, window, scores, fmt, grid, height_attr, drop  # noqa: E402

CALC, SIMBOX = "#qn1000", "#qn1001"


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def textbook(g, T):
    """The calculation the student is asked for: h = g t^2 / 2, written to 2 decimals as a student would."""
    return 0.5 * g * T * T


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once.
    Returns (student, feedback, problem) or None. calc and sim are functions of the problem that return the text to type, or None."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "%s: the page states the problem" % label):
        s.close()
        return None
    c, m = calc(prob), sim(prob)
    if c is not None:
        fill(p, CALC, c)
    if m is not None:
        fill(p, SIMBOX, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, prob


def passing(p):
    """Slider positions that score, computed independently."""
    return [v for v in grid(p) if scores(float(v), p["g"], p["T"], p["tol"], p["max"])]


def right_sim(p):
    ok = passing(p)
    return min(ok, key=lambda v: abs(float(v) - textbook(p["g"], p["T"]))) if ok else None


def wrong_sim(p):
    return fmt(p["min"])  # one slider step: a fall of a fraction of a second


def right_calc(p):
    return fmt(round(textbook(p["g"], p["T"]), 2))


def wrong_calc(p):
    return fmt(round(textbook(p["g"], p["T"]) * 1.5 + 10, 2))


def pct(fb):
    return None if fb is None else fb[0] / fb[1]


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    check(pg.locator(CALC).count() == 1 and pg.locator(SIMBOX).count() == 1 and pg.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    body = pg.locator("body").inner_text()
    check("Part 1" in body and "Part 2" in body, "the text labels Part 1 and Part 2")
    check(pg.locator(SIM + " canvas").count() == 1, "one sim on the page")
    p = problem(pg)
    g, T, tol = p["g"], p["T"], p["tol"]
    lo, hi = window(g, T, tol)
    print("   the page says %s g=%s T=%s tol=%s, slider %s..%s step %s; independently the window is %.3f..%.3f m, textbook height %.3f m" %
          (p["planet"], g, T, tol, p["min"], p["max"], p["step"], lo, hi, textbook(g, T)))
    vis = " ".join(pg.locator("p").all_inner_texts())
    check(("%g s" % T) in vis and ("%g m/s" % g) in vis, "the visible text states the target time (%g s) and g (%g m/s2)" % (T, g))
    check(len(passing(p)) >= 2, "precondition: at least two slider positions score")
    html = pg.content()
    sol = ["%.2f" % lo, "%.2f" % hi, "%.2f" % textbook(g, T), "%.2f" % ((lo + hi) / 2)]
    check("freefallscore" not in html and "Release height about" not in html and not any(('"%s"' % v) in html for v in sol),
          "no grading call, worked answer or correct height in the page the student gets (%s)" % sol)
    check(pg.locator(CALC).input_value() == "" and pg.locator(SIMBOX).input_value() == "", "both boxes start empty")

    v = grid(p)[len(grid(p)) // 3]
    pg.locator(RANGE).fill(v)
    check(pg.locator(SIMBOX).input_value() == v and pg.locator(CALC).input_value() == "",
          "the slider wrote %s into part 2's box and left part 1's empty (%r, %r)" % (v, pg.locator(SIMBOX).input_value(), pg.locator(CALC).input_value()))
    t = drop(pg)
    check(abs(t - math.sqrt(2 * float(v) / g)) < 0.006 and pg.locator(CALC).input_value() == "",
          "Drop from %s m reports %.2f s, matching sqrt(2h/g) = %.3f, and part 1's box is still empty" % (v, t, math.sqrt(2 * float(v) / g)))
    fill(pg, SIMBOX, "7.25")
    check(height_attr(pg) == "7.25", "typing 7.25 in part 2's box moves the sim (height %s)" % height_attr(pg))
    fill(pg, CALC, "11.5")
    pg.wait_for_timeout(500)
    check(height_attr(pg) == "7.25" and pg.locator(SIMBOX).input_value() == "7.25",
          "typing in part 1's box does not move the sim or touch part 2 (%s, %r)" % (height_attr(pg), pg.locator(SIMBOX).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(pg, "freefall_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    for label, calc, sim, want in (("both right", right_calc, right_sim, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, 0.5),
                                   ("both wrong", wrong_calc, wrong_sim, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, p = r
        g, T, tol = p["g"], p["T"], p["tol"]
        lo, hi = window(g, T, tol)
        h = float(calc(p))
        m = float(sim(p) or "nan")
        check((lo <= h <= hi) == (label.startswith("calculation right") or label == "both right"),
              "%s: precondition: the typed calculation %s %s inside the window %.3f..%.3f" % (label, calc(p), "is" if lo <= h <= hi else "is not", lo, hi))
        check(scores(m, g, T, tol, p["max"]) == (label.endswith("sim right") or label == "both right"),
              "%s: precondition: the typed sim height %s %s in the window" % (label, sim(p), "is" if scores(m, g, T, tol, p["max"]) else "is not"))
        got = pct(fb)
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        if label == "both right":
            check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
        s.close()


def scenario_band(browser):
    """scenario 3: part 1 takes exactly the heights the sim takes: the same height typed in both boxes scores both parts just
    inside either end of the window and neither just outside it"""
    for label, where, want in (("just inside the low end", lambda lo, hi: lo + 0.05 * (hi - lo), 1.0),
                               ("just inside the high end", lambda lo, hi: hi - 0.05 * (hi - lo), 1.0),
                               ("just outside the low end", lambda lo, hi: lo - 0.05 * (hi - lo), 0.0),
                               ("just outside the high end", lambda lo, hi: hi + 0.05 * (hi - lo), 0.0)):
        holder = {}

        def typed(p):
            lo, hi = window(p["g"], p["T"], p["tol"])
            holder["v"] = "%.4f" % where(lo, hi)
            return holder["v"]

        r = play(browser, typed, typed, label)
        if r is None:
            continue
        s, fb, p = r
        g, T, tol = p["g"], p["T"], p["tol"]
        v = float(holder["v"])
        want_in = want == 1.0
        check(scores(v, g, T, tol, p["max"]) == want_in, "%s: independently, %s m %s in the sim's window" % (label, holder["v"], "is" if want_in else "is not"))
        got = pct(fb)
        check(got is not None and abs(got - want) < 1e-6, "%s (%s m in both boxes): the real scorer gave %s of %s (expected %.0f%%)" % (label, holder["v"], fb and fb[0], fb and fb[1], want * 100))
        s.close()


def scenario_junk(browser):
    """scenario 4: junk in part 1 scores nothing for that part; a tampered part 2 earns nothing"""
    for label, calc in (("text", lambda p: "abc"), ("a number then text", lambda p: right_calc(p) + "abc"),
                        ("the number with a unit", lambda p: right_calc(p) + " m"), ("zero", lambda p: "0"), ("a negative height", lambda p: "-" + right_calc(p))):
        r = play(browser, calc, right_sim, "part 1 " + label)
        if r is None:
            continue
        s, fb, _ = r
        check(fb is not None and abs(pct(fb) - 0.5) < 1e-6, "part 1 %s scored nothing, part 2 still counts (%s)" % (label, fb))
        s.close()

    # a tampered part 2: its numeric prefix is a passing height, so a loose grader would give it marks
    r = play(browser, right_calc, lambda p: right_sim(p) + "abc", "part 2 tampered")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(pct(fb) - 0.5) < 1e-6, "a tampered part 2 ('12.5abc' style) earns nothing, part 1 still counts (%s)" % (fb,))
        s.close()
    r = play(browser, right_calc, lambda p: "wrong", "part 2 the word wrong")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(pct(fb) - 0.5) < 1e-6, "the literal word wrong in part 2 earns nothing (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 5: both answers survive Submit and a reload, and the sim reopens at the saved height"""
    r = play(browser, right_calc, right_sim, "reopen")
    if r is None:
        return
    s, fb, p = r
    pg = s.page
    want_calc, want_sim = pg.locator(CALC).input_value(), pg.locator(SIMBOX).input_value()
    s.reopen(READY)
    check(pg.locator(CALC).input_value() == want_calc and pg.locator(SIMBOX).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (pg.locator(CALC).input_value(), pg.locator(SIMBOX).input_value(), want_calc, want_sim))
    shown = pg.locator(RANGE).input_value()
    check(height_attr(pg) == want_sim and shown != "" and abs(float(shown) - float(want_sim)) < 1e-6,
          "and the sim reopened at the submitted height (sim %s, slider %s)" % (height_attr(pg), shown))
    rec = server_record()
    check(bool(re.search(r'[\\"]' + re.escape(want_calc) + r'[\\"]', rec["raw"])) and bool(re.search(r'[\\"]' + re.escape(want_sim) + r'[\\"]', rec["raw"])),
          "the server's own record holds both answers (%s, %s)" % (want_calc, want_sim))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_band, scenario_junk, scenario_reopen])
