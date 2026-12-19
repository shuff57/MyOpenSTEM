"""Live-app checks for the incline sim's predict-first variant (docs/incline-sim.md, "Predict-first variant"), run as a student in
the real assess2 client. Started by:  SIM_VARIANT=predict SIM=incline sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated ramp angle in degrees, #qn1001 holds the sim. Each part is worth half
the points and is graded by the server on its own. The expected answers are computed here in Python from what the page shows
(mu, g, target, tolerance), not from the library: a = g (sin t - mu cos t) = g sqrt(1+mu^2) sin(t - atan mu), so the angle for
a target is t = atan(mu) + asin(target / (g sqrt(1+mu^2))), and the band that scores is the angles for target -/+ tol.
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from incline_live import READY, SLIDER, problem, edges, accel, measured  # noqa: E402

CALC, SIM = "#qn1000", "#qn1001"
STATUS = ".inclinesim [data-role=status]"


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def exact_angle(mu, g, target):
    """The one angle (degrees) at which the block accelerates at the target."""
    return math.degrees(math.atan(mu) + math.asin(target / (g * math.sqrt(1 + mu * mu))))


def f1(x):
    return "%.1f" % x


def f3(x):
    return "%.3f" % x


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once. Returns (student, (score, possible), (mu, g, target, tol)) or None."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    try:
        _, mu, g, target, tol, amax = problem(s)
    except Exception as e:
        check(False, "%s: the page states the problem (%s)" % (label, e))
        s.close()
        return None
    c, m = calc(mu, g, target, tol), sim(mu, g, target, tol)
    if c is not None:
        fill(p, CALC, c)
    if m is not None:
        fill(p, SIM, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, (mu, g, target, tol)


def right_calc(mu, g, target, tol):
    return f1(exact_angle(mu, g, target))


def right_sim(mu, g, target, tol):
    return f1(exact_angle(mu, g, target))


def wrong_sim(mu, g, target, tol):
    return "0"  # flat: the block does not move, a = 0, and every target on the page is at least 0.5


def wrong_calc(mu, g, target, tol):
    return f1(exact_angle(mu, g, target) + 10)


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    check(p.locator(CALC).count() == 1 and p.locator(SIM).count() == 1 and p.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    body = p.locator("body").inner_text()
    check("Part 1" in body and "Part 2" in body, "the text labels Part 1 and Part 2")
    check(p.locator(".inclinesim canvas").count() == 1, "one sim on the page")
    check(p.locator(CALC).input_value() == "" and p.locator(SIM).input_value() == "" and p.locator(SLIDER).input_value() == "0",
          "both boxes start empty and the ramp starts flat")
    try:
        _, mu, g, target, tol, amax = problem(s)
    except Exception as e:
        check(False, "the page states the problem (%s)" % e)
        s.close()
        return
    lo, hi = edges(mu, g, target, tol)
    print("   mu=%s g=%s target=%s tol=%s; independent exact angle %.3f, band %.3f to %.3f" % (mu, g, target, tol, exact_angle(mu, g, target), lo, hi))
    check(lo < exact_angle(mu, g, target) < hi and 1.0 <= hi - lo <= 1.7, "(independent) the exact angle is inside a band 1 to 1.7 degrees wide (%.3f)" % (hi - lo))
    html = p.content()
    check("inclinescore" not in html and "inclineband" not in html and "inclineangle" not in html, "no grading call in the page the student gets")

    p.locator(SLIDER).fill("30")
    p.wait_for_timeout(300)
    check(p.locator(SIM).input_value() == "30" and p.locator(CALC).input_value() == "",
          "the slider wrote 30 into part 2's box and left part 1's empty (%r, %r)" % (p.locator(SIM).input_value(), p.locator(CALC).input_value()))
    fill(p, SIM, "45")
    p.wait_for_timeout(300)
    check(p.locator(SLIDER).input_value() == "45" and p.locator(".inclinesim [data-role=angle]").inner_text().startswith("45"),
          "typing 45 in part 2's box moves the sim (slider %s)" % p.locator(SLIDER).input_value())
    fill(p, CALC, "20")
    p.wait_for_timeout(500)
    check(p.locator(SLIDER).input_value() == "45" and p.locator(SIM).input_value() == "45",
          "typing in part 1's box does not move the sim or touch part 2 (slider %s, box %r)" % (p.locator(SLIDER).input_value(), p.locator(SIM).input_value()))
    p.locator(".inclinesim [data-role=release]").click()
    p.wait_for_function("(function(){var t=document.querySelector('.inclinesim [data-role=status]').textContent;"
                        "return t.indexOf('Measured acceleration')>=0||t.indexOf('does not move')>=0;})()", timeout=12000)
    text = p.locator(STATUS).inner_text()
    if accel(45, mu, g) > 0:
        got = measured(text)
        check(got is not None and abs(got - accel(45, mu, g)) <= 0.011, "releasing at 45 degrees measured %s, matching the independent a = %.3f" % (got, accel(45, mu, g)))
    check(p.locator(CALC).input_value() == "20" and p.locator(SIM).input_value() == "45", "Release writes part 2's box only (%r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(p, "incline_predict_1.png")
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
        s, fb, (mu, g, target, tol) = r
        lo, hi = edges(mu, g, target, tol)
        c, m = float(calc(mu, g, target, tol)), float(sim(mu, g, target, tol))
        check((lo <= c <= hi) == (calc is right_calc) and (abs(accel(m, mu, g) - target) <= tol) == (sim is right_sim),
              "%s: precondition (independent): the calculation %s is %s the band %.3f to %.3f, the sim angle %s gives a = %.3f vs target %s" %
              (label, c, "inside" if calc is right_calc else "outside", lo, hi, m, accel(m, mu, g), target))
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()
    r = play(browser, right_calc, right_sim, "gradebook")
    if r is not None:
        s, fb, _ = r
        check(server_record()["score"] == 10.0, "both right: the gradebook record holds 10 points in the database")
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes any angle inside the band the sim accepts, and nothing outside; junk scores nothing"""
    def at(delta, edge):
        def f(mu, g, target, tol):
            lo, hi = edges(mu, g, target, tol)
            return f3(lo + delta if edge == "lo" else hi + delta)
        return f

    for label, calc, want in (("0.03 degree inside the low edge", at(0.03, "lo"), 1.0), ("0.03 degree inside the high edge", at(-0.03, "hi"), 1.0),
                              ("0.05 degree below the low edge", at(-0.05, "lo"), 0.5), ("0.05 degree above the high edge", at(0.05, "hi"), 0.5),
                              ("text in part 1", lambda mu, g, t, tol: "abc", 0.5),
                              ("an angle then text in part 1", lambda mu, g, t, tol: right_calc(mu, g, t, tol) + "abc", 0.5)):
        r = play(browser, calc, right_sim, label)
        if r is None:
            continue
        s, fb, (mu, g, target, tol) = r
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "part 1 %s: scored %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # a tampered part 2: its numeric prefix is a passing angle, so a loose grader would give it marks
    def tampered(mu, g, target, tol):
        return right_sim(mu, g, target, tol) + "abc"

    r = play(browser, right_calc, tampered, "part 2 tampered")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "a tampered part 2 ('41.3abc' style) earns nothing, part 1 still counts (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved angle"""
    r = play(browser, right_calc, right_sim, "reopen")
    if r is None:
        return
    s, fb, (mu, g, target, tol) = r
    p = s.page
    want_calc, want_sim = p.locator(CALC).input_value(), p.locator(SIM).input_value()
    s.reopen(READY)
    check(p.locator(CALC).input_value() == want_calc and p.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value(), want_calc, want_sim))
    shown = float(p.locator(".inclinesim [data-role=angle]").inner_text().rstrip("\u00b0 "))
    check(abs(float(p.locator(SLIDER).input_value()) - float(want_sim)) <= 0.1 and abs(shown - float(want_sim)) <= 0.05,
          "and the sim reopened at the submitted angle (slider %s, label %r)" % (p.locator(SLIDER).input_value(), p.locator(".inclinesim [data-role=angle]").inner_text()))
    rec = server_record()
    check(want_calc in rec["raw"] and want_sim in rec["raw"], "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
