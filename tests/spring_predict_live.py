"""Live-app checks for the spring sim's predict-first variant (docs/spring-sim.md, "Predict-first variant"), run as a student in
the real assess2 client. Started by:  SIM_VARIANT=predict SIM=spring sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated mass in grams, #qn1001 holds the sim. Each part is worth half the
points and is graded by the server on its own. This is also the first test of a multipart question with a sim in the real app.
The expected answers are computed here in Python from what the page shows (k, g, target, tolerance), not from the library.
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from spring_live import READY, problem, passing, greedy, mass, breakdown, reading, stretch, num  # noqa: E402

CALC, SIM = "#qn1000", "#qn1001"


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def predicted(k, g, target):
    """The mass in grams that stretches the spring to the target: x = m g / k, so m = 10 k x / g with x in cm."""
    return 10.0 * k * target / g


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once, return (score, possible, k, g, target, tol, session)."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "%s: the page states the problem" % label):
        s.close()
        return None
    k, g, target, tol = prob
    c, m = calc(k, g, target, tol), sim(k, g, target, tol)
    if c is not None:
        fill(p, CALC, c)
    if m is not None:
        fill(p, SIM, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, (k, g, target, tol)


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    check(p.locator(CALC).count() == 1 and p.locator(SIM).count() == 1 and p.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    check(p.locator("body").inner_text().count("Part 1") >= 1 and "Part 2" in p.locator("body").inner_text(), "the text labels Part 1 and Part 2")
    check(p.locator(".springsim canvas").count() == 1, "one sim on the page")
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    k, g, target, tol = prob
    p.wait_for_timeout(1500)
    p.locator(".springsim [data-add='100']").click()
    p.locator(".springsim [data-add='50']").click()
    p.wait_for_timeout(300)
    check(p.locator(SIM).input_value() == "150" and p.locator(CALC).input_value() == "", "the token buttons wrote 150 into part 2's box and left part 1's empty (%r, %r)" % (p.locator(SIM).input_value(), p.locator(CALC).input_value()))
    check(mass(p) == "150 g" and breakdown(p) == greedy(150), "the sim shows 150 g (%r)" % mass(p))
    p.wait_for_timeout(1700)
    fill(p, SIM, "300")
    p.wait_for_timeout(300)
    check(mass(p) == "300 g", "typing 300 in part 2's box moves the sim (%r)" % mass(p))
    p.wait_for_timeout(1700)
    fill(p, CALC, "750")
    p.wait_for_timeout(500)
    check(mass(p) == "300 g" and p.locator(SIM).input_value() == "300", "typing in part 1's box does not move the sim or touch part 2 (%r, %r)" % (mass(p), p.locator(SIM).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(p, "spring_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    cases = []

    def right_calc(k, g, target, tol):
        return num(round(predicted(k, g, target), 1))

    def right_sim(k, g, target, tol):
        ok = passing(k, g, target, tol)
        return str(ok[0]) if len(ok) == 1 else None

    def wrong_sim(k, g, target, tol):
        ok = passing(k, g, target, tol)
        return str(0 if ok[0] != 0 else 1000) if len(ok) == 1 else None

    def wrong_calc(k, g, target, tol):
        return num(round(predicted(k, g, target) * 1.5 + 100, 1))

    for label, calc, sim, want in (("both right", right_calc, right_sim, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, 0.5),
                                   ("both wrong", wrong_calc, wrong_sim, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, (k, g, target, tol) = r
        ok = passing(k, g, target, tol)
        check(len(ok) == 1, "%s: precondition: one passing multiple of 50 g (%s)" % (label, ok))
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes any mass inside the band the sim accepts, and nothing outside; junk scores nothing"""
    def band(delta_in_tol):
        def f(k, g, target, tol):
            return num(round(predicted(k, g, target) + delta_in_tol * tol * 10.0 * k / g, 2))
        return f

    def right_sim(k, g, target, tol):
        ok = passing(k, g, target, tol)
        return str(ok[0]) if len(ok) == 1 else None

    for label, calc, want in (("0.8 tolerances above the exact mass", band(0.8), 1.0), ("0.8 tolerances below", band(-0.8), 1.0),
                              ("1.3 tolerances above", band(1.3), 0.5), ("1.3 tolerances below", band(-1.3), 0.5),
                              ("text in part 1", lambda k, g, t, tol: "abc", 0.5), ("a number then text in part 1", lambda k, g, t, tol: num(round(predicted(k, g, t), 1)) + "abc", 0.5)):
        r = play(browser, calc, right_sim, label)
        if r is None:
            continue
        s, fb, _ = r
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "part 1 %s: scored %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # a tampered part 2: its numeric prefix is the passing total, so a loose grader would give it marks
    def tampered(k, g, target, tol):
        ok = passing(k, g, target, tol)
        return "%dabc" % ok[0] if len(ok) == 1 else None

    r = play(browser, lambda k, g, t, tol: num(round(predicted(k, g, t), 1)), tampered, "part 2 tampered")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "a tampered part 2 ('350abc' style) earns nothing, part 1 still counts (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved total"""
    r = play(browser, lambda k, g, t, tol: num(round(predicted(k, g, t), 1)),
             lambda k, g, t, tol: str(passing(k, g, t, tol)[0]), "reopen")
    if r is None:
        return
    s, fb, (k, g, target, tol) = r
    p = s.page
    want_calc, want_sim = p.locator(CALC).input_value(), p.locator(SIM).input_value()
    s.reopen(READY)
    check(p.locator(CALC).input_value() == want_calc and p.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value(), want_calc, want_sim))
    check(mass(p) == "%s g" % num(float(want_sim)) and abs((reading(p) or -1) - stretch(float(want_sim), k, g)) < 0.006,
          "and the sim reopened at the submitted total (%r, %.2f cm)" % (mass(p), reading(p) or -1))
    rec = server_record()
    check(want_calc in rec["raw"] and want_sim in rec["raw"], "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
