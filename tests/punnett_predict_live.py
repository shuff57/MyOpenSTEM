"""Live-app checks for the punnett sim's predict-first variant (docs/punnett-sim.md, "Predict-first variant"), run as a student in
the real assess2 client. Started by:  SIM_VARIANT=predict SIM=punnett sh tests/sim_live.sh

The question has two parts: #qn1000 asks how many of the 4 squares of the Punnett square must show the asked phenotype for the
target percent (a whole number, graded as a number with no tolerance), #qn1001 holds the sim (a cross such as "Tt x tt"). Each part
is worth half the points and is graded by the server on its own.
The expected answers are computed here in Python from what the page shows (the target percent, the phenotype asked, the letter),
with the independent genetics of punnett_live.py, never from the library.
"""
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402
from punnett_live import READY, problem, percent, cross, square, shown, pressed, click  # noqa: E402

CALC, SIM = "#qn1000", "#qn1001"


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def facts(s):
    """The problem as the student sees it, plus the number of squares worked out here: percent of 4 squares."""
    p = problem(s)
    body = s.page.locator("body").inner_text()
    m = re.search(r"For exactly (\d+) percent of the offspring to show ([^,]+), how many of the 4 squares must show ([^?]+)\?", body)
    p["part1_target"] = int(m.group(1)) if m else None
    p["part1_same"] = bool(m) and int(m.group(1)) == p["target"] and m.group(2).strip() == p["askname"] and m.group(3).strip() == p["askname"]
    # the count of squares, two independent ways: the target percent of 4, and counted off the square of a cross that reaches it
    p["squares"] = p["target"] * 4 // 100
    i, j = p["pairs"][0]
    cells = [c for row in square(p["L"], i, j, p["dom"], p["rec"])["cells"] for c in row]
    dominant = sum(1 for c in cells if c[0].isupper() or c[1].isupper())
    p["counted"] = dominant if p["ask"] == "dominant" else 4 - dominant
    return p


def right_calc(p):
    return str(p["squares"])


def wrong_calc(p):
    return str((p["squares"] + 2) % 5)  # never the right count


def right_cross(p):
    i, j = p["pairs"][-1]
    return cross(p["L"], i, j)


def wrong_cross(p):
    i, j = next((i, j) for i in range(3) for j in range(3) if percent(i, j, p["ask"]) != p["target"])
    return cross(p["L"], i, j)


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once. Returns (student, feedback, facts) or None."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = facts(s)
    if not check(p["part1_same"] and p["squares"] == p["counted"] and p["pairs"],
                 "%s: part 1 states the same goal as the sim (%s percent %s) and the count of squares is %d both ways" % (label, p["target"], p["askname"], p["squares"])):
        s.close()
        return None
    c, m = calc(p), sim(p)
    if c is not None:
        fill(s.page, CALC, c)
    if m is not None:
        fill(s.page, SIM, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, p


def frac(fb):
    return None if fb is None else fb[0] / fb[1]


def scenario_wiring(browser):
    """scenario 1: two boxes, the sim drives part 2 only, typing in part 2 moves the sim, typing in part 1 does not"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    check(pg.locator(CALC).count() == 1 and pg.locator(SIM).count() == 1 and pg.locator("#qn0").count() == 0,
          "the question has a box for part 1 (#qn1000) and one for part 2 (#qn1001), and no #qn0")
    body = pg.locator("body").inner_text()
    check("Part 1" in body and "Part 2" in body, "the text labels Part 1 and Part 2")
    check(pg.locator(".punnettsim").count() == 1 and pg.locator(".punnettsim button[data-p]").count() == 6, "one sim on the page, with six genotype buttons")
    p = facts(s)
    check(p["part1_same"] and p["squares"] == p["counted"], "part 1 asks the same goal as the sim: %s percent %s = %d of the 4 squares" % (p["target"], p["askname"], p["squares"]))
    check(p["visible_matches"], "part 2's text and the screen reader description state the same goal")
    L = p["L"]
    check(pg.locator(CALC).input_value() == "" and pg.locator(SIM).input_value() == "", "both boxes start empty")
    wrong = next((i, j) for i in range(3) for j in range(3) if percent(i, j, p["ask"]) != p["target"])
    click(s, 0, wrong[0])
    check(pg.locator(SIM).input_value() == "", "choosing only one parent writes nothing")
    click(s, 1, wrong[1])
    check(pg.locator(SIM).input_value() == cross(L, *wrong) and pg.locator(CALC).input_value() == "",
          "the genotype buttons wrote %r into part 2's box and left part 1's empty (%r, %r)" % (cross(L, *wrong), pg.locator(SIM).input_value(), pg.locator(CALC).input_value()))
    st, exp = shown(s), square(L, wrong[0], wrong[1], p["dom"], p["rec"])
    check(all(st[k] == exp[k] for k in ("left", "top", "cells", "tally", "pct", "names")) and st["pressed"] == pressed(*wrong),
          "the square, tally and percentages match the independent count for %s" % cross(L, *wrong))
    right = p["pairs"][-1]
    fill(pg, SIM, cross(L, *right))
    check(shown(s)["pressed"] == pressed(*right), "typing a valid cross in part 2's box moves the buttons to it")
    fill(pg, CALC, "3")
    pg.wait_for_timeout(400)
    check(shown(s)["pressed"] == pressed(*right) and pg.locator(SIM).input_value() == cross(L, *right),
          "typing in part 1's box does not move the sim or touch part 2 (%r)" % pg.locator(SIM).input_value())
    fill(pg, SIM, "TTt x x garbage")
    check(shown(s)["pressed"] == pressed(*right) and not s.errs, "junk typed in part 2's box is ignored without error")
    html = pg.content() + body
    check("punnettscore" not in html and "Any of" not in html, "no grading call or worked answer in the page the student gets")
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(pg, "punnett_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    for label, calc, sim, want in (("both right", right_calc, right_cross, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_cross, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_cross, 0.5),
                                   ("both wrong", wrong_calc, wrong_cross, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, p = r
        got = frac(fb)
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%; the count was %s, the cross %r)"
              % (label, fb and fb[0], fb and fb[1], want * 100, s.page.locator(CALC).input_value(), s.page.locator(SIM).input_value()))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()
    r = play(browser, right_calc, right_cross, "both right, gradebook")
    if r is not None:
        s, fb, p = r
        check(server_record()["score"] == 10.0, "the gradebook record holds 10 points for both parts right")
        shot(s.page, "punnett_predict_2.png")
        s.close()


def scenario_part1(browser):
    """scenario 3: part 1 takes the right whole number and nothing else; junk scores nothing; a tampered part 2 earns nothing"""
    cases = (("the count as 'N.0'", lambda p: "%d.0" % p["squares"], 1.0),
             ("the count with spaces around it", lambda p: " %d " % p["squares"], 1.0),
             ("one square too many", lambda p: str(p["squares"] + 1), 0.5),
             ("one square too few", lambda p: str(p["squares"] - 1), 0.5),
             ("half a square over", lambda p: "%.1f" % (p["squares"] + 0.5), 0.5),
             ("the percentage instead of the count", lambda p: str(p["target"] if p["target"] != p["squares"] else 25), 0.5),
             ("text", lambda p: "abc", 0.5),
             ("the right number then text", lambda p: "%dabc" % p["squares"], 0.5),
             ("nothing", lambda p: None, 0.5))
    for label, calc, want in cases:
        r = play(browser, calc, right_cross, "part 1 " + label)
        if r is None:
            continue
        s, fb, p = r
        got = frac(fb)
        check(got is not None and abs(got - want) < 1e-6, "part 1 %s (%r, count %d): scored %s of %s (expected %.0f%%)"
              % (label, s.page.locator(CALC).input_value(), p["squares"], fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # a tampered part 2: its cross is right but carries extra text, so a loose grader would give it marks
    r = play(browser, right_calc, lambda p: right_cross(p) + "abc", "part 2 tampered")
    if r is not None:
        s, fb, p = r
        check(fb is not None and abs(fb[0] / fb[1] - 0.5) < 1e-6, "a tampered part 2 (right cross + 'abc') earns nothing, part 1 still counts (%s)" % (fb,))
        s.close()

    # the two answers in the wrong boxes: the cross in part 1 and the count in part 2
    r = play(browser, lambda p: right_cross(p), right_calc, "answers in each other's boxes")
    if r is not None:
        s, fb, p = r
        check(fb is not None and fb[0] == 0, "the cross in part 1 and the count in part 2 earn nothing (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved cross"""
    r = play(browser, right_calc, right_cross, "reopen")
    if r is None:
        return
    s, fb, p = r
    pg, L = s.page, p["L"]
    want_calc, want_sim = pg.locator(CALC).input_value(), pg.locator(SIM).input_value()
    s.reopen(READY)
    check(pg.locator(CALC).input_value() == want_calc and pg.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (pg.locator(CALC).input_value(), pg.locator(SIM).input_value(), want_calc, want_sim))
    i, j = p["pairs"][-1]
    st, exp = shown(s), square(L, i, j, p["dom"], p["rec"])
    check(st["pressed"] == pressed(i, j) and st["cells"] == exp["cells"] and st["pct"] == exp["pct"], "and the sim reopened at the submitted cross %s" % want_sim)
    rec = server_record()
    check(want_sim in rec["raw"] and want_calc in rec["raw"], "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_control_only(browser):
    """scenario 5: a count typed and a cross picked with the buttons, never submitted: autosave on unload keeps both"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    pg = s.page
    p = facts(s)
    L = p["L"]
    pg.wait_for_timeout(2500)
    check(not s.autosaved(), "opening the question autosaves nothing")
    fill(pg, CALC, right_calc(p))
    i, j = 2, 1
    click(s, 0, i)
    click(s, 1, j)
    check(pg.locator(SIM).input_value() == cross(L, i, j), "the buttons wrote %r into part 2's box" % cross(L, i, j))
    pg.wait_for_timeout(1500)
    n = len(s.calls)
    pg.reload()
    pg.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the unsubmitted answers to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    check(pg.locator(CALC).input_value() == right_calc(p) and pg.locator(SIM).input_value() == cross(L, i, j),
          "both unsubmitted answers came back after a reload (%r, %r)" % (pg.locator(CALC).input_value(), pg.locator(SIM).input_value()))
    st, exp = shown(s), square(L, i, j, p["dom"], p["rec"])
    check(st["pressed"] == pressed(i, j) and st["cells"] == exp["cells"], "and the sim reopened at that cross")
    rec = server_record()
    check(cross(L, i, j) in rec["raw"] and rec["autosave"] and rec["score"] == 0.0 and "Score on last try" not in pg.locator("body").inner_text() and pg.locator(".scoreresult").count() == 0,
          "the server holds the cross the student never submitted, and nothing was scored")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_part1, scenario_reopen, scenario_control_only])
