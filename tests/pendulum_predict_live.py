"""Live-app checks for the pendulum sim's predict-first variant (docs/pendulum-sim.md, "Predict-first variant"), run as a student
in the real assess2 client. Started by:  SIM_VARIANT=predict SIM=pendulum sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the calculated string length in meters, #qn1001 holds the sim. Each part is worth half
the points and is graded by the server on its own. The expected answers are computed here in Python from what the page shows
(g, target period, tolerance), from T = 2 pi sqrt(L / g), not from the library. Part 1 must accept exactly the lengths the sim
accepts: the window lo..hi, where lo and hi are the lengths whose periods are target -/+ tolerance.
"""
import math
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from pendulum_live import READY, SIM, problem, period, scores, boxstr  # noqa: E402

CALC, BOX = "#qn1000", "#qn1001"
ROLE = SIM + " [data-role=%s]"


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")
    page.wait_for_timeout(150)


def mid(p):
    """The middle of the scoring window in length, which is where part 1's accepted band is centred."""
    return (p["lo"] + p["hi"]) / 2


def half(p):
    return (p["hi"] - p["lo"]) / 2


def right_calc(p):
    """What a student who calculated L = g T^2 / (4 pi^2) and rounded to three decimals would type."""
    return "%.3f" % p["Lstar"]


def wrong_calc(p):
    return "%.3f" % (p["Lstar"] * 1.5 + 0.1)


def right_sim(p):
    """A slider position that scores, one that differs from the calculation's string (so a grader that mixes up the two
    parts compares two different strings and cannot pass by accident)."""
    c = right_calc(p)
    cands = [boxstr(v) for v in p["hits"] if boxstr(v) != c and boxstr(v) != "%g" % float(c)]
    return cands[len(cands) // 2] if cands else None


def wrong_sim(p):
    return boxstr(min(p["grid"], key=lambda v: abs(v - 0.5 * p["Lstar"])))


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once.
    Returns (student, (score, possible), problem) or None."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = problem(s)
    if not p:
        s.close()
        return None
    c, m = calc(p), sim(p)
    if not check(m is not None, "%s: precondition: a scoring slider position other than the calculated length exists (%s)" % (label, p["hits"])):
        s.close()
        return None
    if c is not None:
        fill(s.page, CALC, c)
    if m is not None:
        fill(s.page, BOX, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, p


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    check(pg.locator(CALC).count() == 1 and pg.locator(BOX).count() == 1 and pg.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    body = pg.locator("body").inner_text()
    check("Part 1" in body and "Part 2" in body, "the text labels Part 1 and Part 2")
    check("three decimal places" in body, "part 1 tells the student how many decimals to give")
    check(pg.locator(SIM + " canvas").count() == 1, "one sim on the page")
    p = problem(s)
    if not p:
        s.close()
        return
    html = pg.content()
    check("pendulumscore" not in html and "A string length of about" not in html and "L = g T" not in html, "no grading call or worked answer in the page the student gets")
    check(("%.3f" % p["Lstar"]) not in html, "the correct length %.3f m is not in the page the student gets" % p["Lstar"])
    check(pg.locator(CALC).input_value() == "" and pg.locator(BOX).input_value() == "", "both boxes open empty")
    v = p["grid"][len(p["grid"]) // 3]
    pg.locator(SIM + " input[type=range]").fill(boxstr(v))
    pg.wait_for_timeout(300)
    check(pg.locator(BOX).input_value() == boxstr(v) and pg.locator(CALC).input_value() == "",
          "the slider wrote %s into part 2's box and left part 1's empty (%r, %r)" % (boxstr(v), pg.locator(BOX).input_value(), pg.locator(CALC).input_value()))
    check(pg.locator(ROLE % "length").text_content().strip() == boxstr(v) + " m", "the sim shows %s m (%r)" % (boxstr(v), pg.locator(ROLE % "length").text_content()))
    x = p["grid"][int(len(p["grid"]) * 0.7)]
    check(boxstr(x) != boxstr(v), "precondition: %s differs from %s" % (boxstr(x), boxstr(v)))
    fill(pg, BOX, boxstr(x))
    check(pg.locator(ROLE % "length").text_content().strip() == boxstr(x) + " m" and abs(float(pg.locator(SIM + " input[type=range]").input_value()) - x) <= p["step"],
          "typing %s in part 2's box moves the sim (%r)" % (boxstr(x), pg.locator(ROLE % "length").text_content()))
    y = p["grid"][int(len(p["grid"]) * 0.2)]
    check(abs(y - x) > p["step"], "precondition: %s is somewhere else on the slider than %s" % (boxstr(y), boxstr(x)))
    fill(pg, CALC, boxstr(y))
    check(pg.locator(ROLE % "length").text_content().strip() == boxstr(x) + " m" and pg.locator(BOX).input_value() == boxstr(x),
          "typing a length in part 1's box does not move the sim or touch part 2 (%r, %r)" % (pg.locator(ROLE % "length").text_content(), pg.locator(BOX).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(pg, "pendulum_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    for label, calc, sim, want in (("both right", right_calc, right_sim, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, 0.5),
                                   ("calculation blank, sim right", lambda p: None, right_sim, 0.5),
                                   ("both wrong", wrong_calc, wrong_sim, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, p = r
        c, m = calc(p), sim(p)
        if c is not None:
            check(scores(p, float(c)) == (calc is right_calc), "%s: precondition: %s m %s by the independent formula" % (label, c, "scores" if calc is right_calc else "does not score"))
        check(scores(p, float(m)) == (sim is right_sim), "%s: precondition: %s m %s by the independent formula" % (label, m, "scores" if sim is right_sim else "does not score"))
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes exactly the lengths the sim takes, and nothing outside; junk scores nothing; a tampered part 2 earns nothing"""
    def at(delta_in_halfwidths):
        return lambda p: "%.5f" % (mid(p) + delta_in_halfwidths * half(p))

    for label, calc, want, kind in (("0.8 half-widths above the middle of the window", at(0.8), 1.0, "band"), ("0.8 half-widths below", at(-0.8), 1.0, "band"),
                                    ("1.3 half-widths above", at(1.3), 0.5, "band"), ("1.3 half-widths below", at(-1.3), 0.5, "band"),
                                    ("text in part 1", lambda p: "abc", 0.5, "junk"), ("a number then text in part 1", lambda p: right_calc(p) + "abc", 0.5, "junk"),
                                    ("a length with units in part 1", lambda p: right_calc(p) + " m", 0.5, "junk")):
        r = play(browser, calc, right_sim, label)
        if r is None:
            continue
        s, fb, p = r
        c = calc(p)
        if kind == "band":
            inside = abs(float(c) - mid(p)) <= half(p)
            check(inside == (want == 1.0) and scores(p, float(c)) == (want == 1.0),
                  "part 1 %s: precondition: %s m is %s the band %.4f..%.4f, which is what the sim's own check says" % (label, c, "inside" if want == 1.0 else "outside", p["lo"], p["hi"]))
        elif c != "abc":
            check(scores(p, float(right_calc(p))), "part 1 %s: precondition: %s alone would score if only its number were read" % (label, right_calc(p)))
        got = None if fb is None else fb[0] / fb[1]
        check(got is not None and abs(got - want) < 1e-6, "part 1 %s: scored %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # the calculation as a student really does it: three decimals of the exact length is inside the band on every planet
    r = play(browser, lambda p: "%.3f" % p["Lstar"], right_sim, "three decimals of the exact length")
    if r is not None:
        s, fb, p = r
        check(abs(round(p["Lstar"], 3) - mid(p)) <= half(p), "precondition: %.3f is inside the band (half-width %.4f m)" % (p["Lstar"], half(p)))
        check(fb is not None and fb[0] == fb[1] > 0, "the length rounded to three decimals scores part 1 as well as the sim (app says %s)" % (fb,))
        s.close()

    # a tampered part 2: its numeric prefix scores, so a loose grader would give it marks
    for label, tamper in (("a scoring length with junk after it", lambda p: right_sim(p) + "abc"), ("a scoring length with units", lambda p: right_sim(p) + " m"),
                          ("the word wrong", lambda p: "wrong")):
        r = play(browser, right_calc, tamper, "part 2 tampered: " + label)
        if r is not None:
            s, fb, p = r
            check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "%s in part 2 earns nothing, part 1 still counts (app says %s)" % (label, fb))
            s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved length"""
    r = play(browser, right_calc, right_sim, "reopen")
    if r is None:
        return
    s, fb, p = r
    pg = s.page
    want_calc, want_sim = pg.locator(CALC).input_value(), pg.locator(BOX).input_value()
    check(fb is not None and fb[0] == fb[1] > 0, "the answers scored full marks first (app says %s)" % (fb,))
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    check(pg.locator(CALC).input_value() == want_calc and pg.locator(BOX).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (pg.locator(CALC).input_value(), pg.locator(BOX).input_value(), want_calc, want_sim))
    check(pg.locator(ROLE % "length").text_content().strip() == want_sim + " m" and abs(float(pg.locator(SIM + " input[type=range]").input_value()) - float(want_sim)) <= p["step"],
          "and the sim reopened at the submitted length (%r)" % pg.locator(ROLE % "length").text_content())
    raw = server_record()["raw"]
    check(all(re.search(r'[\\"]%s[\\"]' % re.escape(v), raw) for v in (want_calc, want_sim)), "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
