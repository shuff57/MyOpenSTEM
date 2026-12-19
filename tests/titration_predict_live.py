"""Live-app checks for the titration sim's predict-first variant (docs/titration-sim.md, "Predict-first variant"), run as a
student in the real assess2 client. Started by:  SIM_VARIANT=predict SIM=titration sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated volume of NaOH at the equivalence point (mL), #qn1001 holds the sim.
Each part is worth half the points and is graded by the server on its own. The expected answers are computed here in Python from
what the page shows (Ca, Va, Cb, tolerance), as Veq = Ca Va / Cb in exact decimal arithmetic, not from the library.
"""
import os
import sys
from decimal import Decimal

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from titration_live import READY, problem, veq_of, sstr, slider, meter, ph_py  # noqa: E402

CALC, SIM = "#qn1000", "#qn1001"
HALF = Decimal("0.5")


def fill(page, sel, text):
    b = page.locator(sel)
    b.fill(text)
    b.dispatch_event("input")
    b.dispatch_event("change")


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would (calc and sim are functions of (veq, tol) returning the text to
    type, or None to leave the box empty), press Submit once. Returns (student, (score, possible), (ca, va, cb, vmax, tol, veq))."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    c, m = calc(veq, tol), sim(veq, tol)
    if c is not None:
        fill(p, CALC, c)
    if m is not None:
        fill(p, SIM, m)
    try:
        posted, fb = s.submit()
    except Exception as e:
        posted, fb = [], None
        print("      (no score came back: %s)" % str(e).splitlines()[0][:90])
    check(any("scorequestion" in u for u in posted) and fb is not None,
          "%s: Submit posted both answers to the scorer (score %s)" % (label, fb))
    return s, fb, (ca, va, cb, vmax, tol, veq)


def right_calc(veq, tol):
    return sstr(veq)


def right_sim(veq, tol):
    return sstr(veq)


def wrong_calc(veq, tol):
    return sstr(veq * Decimal("1.5") + 7)


def wrong_sim(veq, tol):
    return sstr(veq + 5)  # veq is at most 45 mL, so this stays inside the 60 mL burette


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    check(p.locator(CALC).count() == 1 and p.locator(SIM).count() == 1 and p.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    text = p.locator("body").inner_text()
    check("Part 1" in text and "Part 2" in text, "the text labels Part 1 and Part 2")
    check(p.locator(".titsim canvas").count() == 1 and p.locator(".titsim input[type=range]").count() == 1, "one sim on the page")
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    print("   the page says Ca=%s Va=%s Cb=%s tol=%s; independently computed Veq=%s" % (ca, va, cb, tol, sstr(veq)))
    check(p.locator(CALC).input_value() == "" and p.locator(SIM).input_value() == "", "both boxes start empty")
    html = p.content()
    check("titrationscore" not in html and "titrationeq" not in html and "About " not in html and "Ca Va / Cb" not in html,
          "no grading call or worked answer in the page the student gets")
    slider(s).fill("12.5")
    check(p.locator(SIM).input_value() == "12.5" and p.locator(CALC).input_value() == "",
          "the slider wrote 12.5 into part 2's box and left part 1's empty (%r, %r)" % (p.locator(SIM).input_value(), p.locator(CALC).input_value()))
    fill(p, SIM, "30")
    check(slider(s).input_value() == "30", "typing 30 in part 2's box moves the slider (%s)" % slider(s).input_value())
    check(abs(meter(s) - ph_py(ca, va, cb, 30.0)) <= 0.0101, "the pH meter reads %.2f at 30 mL (independent formula %.4f)" % (meter(s), ph_py(ca, va, cb, 30.0)))
    fill(p, CALC, "45")
    check(slider(s).input_value() == "30" and p.locator(SIM).input_value() == "30",
          "typing in part 1's box does not move the sim or touch part 2 (slider %s, box %r)" % (slider(s).input_value(), p.locator(SIM).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(p, "titration_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    for label, calc, sim, want in (("both right", right_calc, right_sim, Decimal(1)),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, HALF),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, HALF),
                                   ("both wrong", wrong_calc, wrong_sim, Decimal(0)),
                                   ("sim left alone, calculation right", right_calc, lambda v, t: None, HALF),
                                   ("calculation left blank, sim right", lambda v, t: None, right_sim, HALF)):
        r = play(browser, calc, sim, label)
        s, fb, (ca, va, cb, vmax, tol, veq) = r
        got = None if fb is None else Decimal(str(fb[0])) / Decimal(str(fb[1]))
        check(got is not None and got == want,
              "%s (Veq=%s): the real scorer gave %s of %s (expected %.0f%%)" % (label, sstr(veq), fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        if label == "both right":
            check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes any volume inside the band the sim accepts, and nothing outside; junk scores nothing"""
    def off(mult):
        return lambda veq, tol: sstr(veq + mult * tol)

    for label, calc, want in (("0.8 tolerances above Veq", off(Decimal("0.8")), Decimal(1)),
                              ("0.8 tolerances below Veq", off(Decimal("-0.8")), Decimal(1)),
                              ("exactly Veq plus the tolerance", off(Decimal(1)), Decimal(1)),
                              ("exactly Veq minus the tolerance", off(Decimal(-1)), Decimal(1)),
                              ("1.3 tolerances above Veq", off(Decimal("1.3")), HALF),
                              ("1.3 tolerances below Veq", off(Decimal("-1.3")), HALF),
                              ("text", lambda v, t: "abc", HALF),
                              ("the right number then text", lambda v, t: sstr(v) + "abc", HALF),
                              ("the right number with a unit", lambda v, t: sstr(v) + " mL", HALF)):
        s, fb, (ca, va, cb, vmax, tol, veq) = play(browser, calc, right_sim, "part 1 " + label)
        got = None if fb is None else Decimal(str(fb[0])) / Decimal(str(fb[1]))
        check(got is not None and got == want, "part 1, %s (Veq=%s, tol=%s): scored %s of %s (expected %.0f%%)" % (label, sstr(veq), tol, fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # a tampered part 2: its numeric prefix is the passing volume, so a loose grader would give it marks
    s, fb, _ = play(browser, right_calc, lambda v, t: sstr(v) + "abc", "part 2 tampered")
    check(fb is not None and Decimal(str(fb[0])) / Decimal(str(fb[1])) == HALF, "a tampered part 2 (the right volume with 'abc' after it) earns nothing, part 1 still counts (%s)" % (fb,))
    s.close()
    # part 2 outside its band by just over the tolerance, with part 1 right
    s, fb, (ca, va, cb, vmax, tol, veq) = play(browser, right_calc, lambda v, t: sstr(v + t + Decimal("0.05")), "part 2 just outside")
    check(fb is not None and Decimal(str(fb[0])) / Decimal(str(fb[1])) == HALF, "part 2 at Veq + tol + 0.05 earns nothing, part 1 still counts (%s)" % (fb,))
    s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved volume"""
    s, fb, (ca, va, cb, vmax, tol, veq) = play(browser, lambda v, t: sstr(v + Decimal("0.05")), right_sim, "reopen")
    p = s.page
    want_calc, want_sim = p.locator(CALC).input_value(), p.locator(SIM).input_value()
    check(want_calc == sstr(veq + Decimal("0.05")) and want_sim == sstr(veq), "both boxes held what was typed before the reload (%r, %r)" % (want_calc, want_sim))
    s.reopen(READY)
    check(p.locator(CALC).input_value() == want_calc and p.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value(), want_calc, want_sim))
    check(abs(float(slider(s).input_value()) - float(want_sim)) <= 0.05 and abs(meter(s) - ph_py(ca, va, cb, float(want_sim))) <= 0.0101,
          "and the sim reopened at the submitted volume (slider %s, meter %.2f)" % (slider(s).input_value(), meter(s)))
    rec = server_record()
    check(want_calc in rec["raw"] and want_sim in rec["raw"], "the server's own record holds both answers")
    check(rec["score"] == 10.0, "and the gradebook record holds 10 points (%s)" % rec["score"])
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
