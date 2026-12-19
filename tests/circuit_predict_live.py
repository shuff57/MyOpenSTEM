"""Live-app checks for the circuit sim's predict-first variant (docs/circuit-sim.md, "Predict-first variant"), run as a student in
the real assess2 client. Started by:  SIM_VARIANT=predict SIM=circuit sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated total resistance in ohms (R = V / I), #qn1001 holds the sim, whose answer is the
wiring text (S:...|P:...). Each part is worth half the points and is graded by the server on its own.
The expected answers are computed here in Python from what the page shows (battery, resistors, target, tolerance), not from the library.
The part 1 band is the narrower half of the band of resistances the sim accepts: V tol / (target (target + tol)) ohms either side of V / target.
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from circuit_live import READY, RES, problem, groups, ammeter, current, text, num, state_pairs  # noqa: E402

CALC, SIM = "#qn1000", "#qn1001"


def fill(page, sel, value):
    box = page.locator(sel)
    box.fill(value)
    box.dispatch_event("input")
    box.dispatch_event("change")


def predicted(V, target):
    """The total resistance the circuit needs: R = V / I."""
    return V / target


def halfwidth(V, target, tol):
    """The part 1 band, either side of V / target, in ohms: the narrower side of what the sim accepts."""
    return V * tol / (target * (target + tol))


def ohms(x):
    return repr(round(x, 4))


def leak(html):
    return [w for w in ("circuitscore", "circuitexample", "For example", "any value within", "Any wiring that reads") if w in html]


def wiring_for(R, mask):
    return text(R, mask)


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once, return (Student, score pair, problem tuple)."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    prob = problem(s)
    _, V, R, target, tol, passing = prob
    if not check(bool(passing) and 0 not in passing, "%s: precondition: a solution exists and the all-series start is not one (V=%s R=%s target=%s tol=%s, %d wirings pass)" % (label, V, R, target, tol, len(passing))):
        s.close()
        return None
    c, m = calc(V, R, target, tol, passing), sim(V, R, target, tol, passing)
    if c is not None:
        fill(s.page, CALC, c)
    if m is not None:
        fill(s.page, SIM, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, prob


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
    check(p.locator(".circsim canvas").count() == 1, "one sim on the page")
    _, V, R, target, tol, passing = problem(s)
    n = len(R)
    print("   the page says V=%s R=%s target=%s tol=%s; R needed = %.4f ohms, part 1 band +/- %.4f; passing masks %s" % (V, R, target, tol, predicted(V, target), halfwidth(V, target, tol), passing))
    check("ohms" in body and repr(target) in body and num(V) + " volts" in body, "the visible text states the battery and the target current and asks for ohms")
    check(p.locator(RES).count() == n, "one button per resistor (%d)" % n)
    check(groups(s) == ["S"] * n and p.locator(CALC).input_value() == "" and p.locator(SIM).input_value() == "", "the sim starts all in series and both boxes are empty")

    html = p.content()
    check(not leak(html), "no grading call, worked answer or passing wiring in the page the student gets (found %s)" % leak(html))
    check(not any(text(R, k) in html for k in passing), "no passing wiring is spelled out in the page")
    p.locator(RES).nth(0).click()
    check(groups(s)[0] == "P" and abs(ammeter(s) - current(V, R, 1)) < 0.0006, "a click moves resistor 0 to the parallel bank and the ammeter reads %.3f A (computed here %.4f)" % (ammeter(s), current(V, R, 1)))
    check(p.locator(SIM).input_value() == text(R, 1) and p.locator(CALC).input_value() == "",
          "the click wrote %s into part 2's box and left part 1's empty (%r, %r)" % (text(R, 1), p.locator(SIM).input_value(), p.locator(CALC).input_value()))

    k = passing[-1]
    typed = " s : %s | p : %s " % (" , ".join(reversed([num(R[i]) for i in range(n) if not (k >> i) & 1])), " , ".join(reversed([num(R[i]) for i in range(n) if (k >> i) & 1])))
    fill(p, SIM, typed)
    check(state_pairs(s, R) == sorted(zip(R, ["P" if (k >> i) & 1 else "S" for i in range(n)])) and abs(ammeter(s) - current(V, R, k)) < 0.0006,
          "typing %r in part 2's box moves the sim (ammeter %.3f A, computed here %.4f)" % (typed, ammeter(s), current(V, R, k)))

    before, amm, box2 = groups(s), ammeter(s), p.locator(SIM).input_value()
    fill(p, CALC, "%.1f" % predicted(V, target))
    other = [m for m in range(1 << n) if state_pairs_for(R, m) != sorted(zip(R, before))][0]
    fill(p, CALC, text(R, other))
    p.wait_for_timeout(400)
    check(groups(s) == before and ammeter(s) == amm and p.locator(SIM).input_value() == box2,
          "typing a number, and even a wiring, in part 1's box does not move the sim or touch part 2's box (%s, %.3f A)" % (groups(s), ammeter(s)))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(p, "circuit_predict_1.png")
    s.close()


def state_pairs_for(R, mask):
    return sorted(zip(R, ["P" if (mask >> i) & 1 else "S" for i in range(len(R))]))


def right_calc(V, R, target, tol, passing):
    return ohms(predicted(V, target))


def right_sim(V, R, target, tol, passing):
    return wiring_for(R, passing[0])


def wrong_calc(V, R, target, tol, passing):
    return ohms(predicted(V, target) * 1.5 + 10)


def wrong_sim(V, R, target, tol, passing):
    return wiring_for(R, [m for m in range(1 << len(R)) if m not in passing][0])


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    for label, calc, sim, want in (("both right", right_calc, right_sim, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, 0.5),
                                   ("both wrong", wrong_calc, wrong_sim, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, (_, V, R, target, tol, passing) = r
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        if want == 1.0:
            check(server_record()["score"] == 10.0, "the gradebook record holds 10 points")
        if want == 0.0:
            check(not leak(s.page.content()), "after a failed submit with attempts left the page still holds no worked answer (found %s)" % leak(s.page.content()))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes any resistance inside its band and nothing outside; junk scores nothing; a tampered part 2 earns nothing"""
    def band(frac):
        return lambda V, R, target, tol, passing: ohms(predicted(V, target) + frac * halfwidth(V, target, tol))

    seen = []
    for label, calc, want in (("0.9 of the band above V / I", band(0.9), 1.0), ("0.9 of the band below V / I", band(-0.9), 1.0),
                              ("1.1 of the band above", band(1.1), 0.5), ("1.1 of the band below", band(-1.1), 0.5),
                              ("text in part 1", lambda *a: "abc", 0.5),
                              ("a number then text in part 1", lambda V, R, t, tol, p: num(round(predicted(V, t), 1)) + "abc", 0.5),
                              ("V times I instead of V / I", lambda V, R, t, tol, p: ohms(V * t), 0.5)):
        r = play(browser, calc, right_sim, label)
        if r is None:
            continue
        s, fb, (_, V, R, target, tol, passing) = r
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "part 1 %s: scored %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        if label.startswith("V times I"):
            check(abs(V * target - predicted(V, target)) > 1.5 * halfwidth(V, target, tol), "precondition: V times I is not within the band of V / I (%.3f vs %.3f)" % (V * target, predicted(V, target)))
        if label.startswith("0.9") and not seen:
            # the whole part 1 band is a resistance the sim accepts: the edge of the band, as a resistance, reads a current inside the sim's tolerance
            lo, hi = predicted(V, target) - 0.9 * halfwidth(V, target, tol), predicted(V, target) + 0.9 * halfwidth(V, target, tol)
            check(abs(V / lo - target) <= tol and abs(V / hi - target) <= tol and hi > lo > 0,
                  "both edges of part 1's band (%.3f and %.3f ohms) read %.4f and %.4f A, inside the sim's target %s +/- %s A" % (lo, hi, V / lo, V / hi, target, tol))
            seen.append(1)
        s.close()

    def dropped(V, R, target, tol, passing):
        return "S:" + ",".join(num(x) for x in R[1:]) + "|P:"

    def extra(V, R, target, tol, passing):
        return wiring_for(R, passing[0]).replace("|P:", ",5|P:", 1)

    def trailing(V, R, target, tol, passing):
        return wiring_for(R, passing[0]) + "x"

    for label, sim in (("a resistor dropped", dropped), ("an invented resistor added", extra), ("extra text after a valid wiring", trailing)):
        r = play(browser, right_calc, sim, "part 2 tampered: " + label)
        if r is None:
            continue
        s, fb, _ = r
        check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "a tampered part 2 (%s) earns nothing and part 1 still counts (%s)" % (label, fb))
        s.close()

    r = play(browser, lambda *a: None, right_sim, "part 1 left blank")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "a blank part 1 scores 0 for that part, part 2 still counts (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved wiring"""
    r = play(browser, right_calc, right_sim, "reopen")
    if r is None:
        return
    s, fb, (_, V, R, target, tol, passing) = r
    p = s.page
    want_calc, want_sim = p.locator(CALC).input_value(), p.locator(SIM).input_value()
    check(want_calc == ohms(predicted(V, target)) and want_sim == text(R, passing[0]), "precondition: the boxes hold what was typed (%r, %r)" % (want_calc, want_sim))
    s.reopen(READY)
    check(p.locator(CALC).input_value() == want_calc and p.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value(), want_calc, want_sim))
    k = passing[0]
    check(state_pairs(s, R) == state_pairs_for(R, k) and abs(ammeter(s) - current(V, R, k)) < 0.0006,
          "and the sim reopened with the submitted wiring (ammeter %.3f A, computed here %.4f)" % (ammeter(s), current(V, R, k)))
    rec = server_record()
    check(want_calc in rec["raw"] and want_sim in rec["raw"], "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
