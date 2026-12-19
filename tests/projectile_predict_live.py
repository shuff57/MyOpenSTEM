"""Live-app checks for the projectile sim's predict-first variant (docs/projectile-sim.md, "Predict-first variant"), run as a
student in the real assess2 client. Started by:  SIM_VARIANT=predict SIM=projectile sh tests/sim_live.sh

The question has two parts: #qn1000 asks for the smaller launch angle (the one below 45 degrees) that lands on the target,
#qn1001 holds the sim. Each part is worth half the points and is graded by the server on its own.
The expected answers are computed here in Python from what the page shows (speed, target, tolerance, g), not from the library.
tests/projectile_live.py is a script that runs on import, so the few helpers needed are written here.
"""
import math
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402

READY = ".projsim canvas"
CALC, SIM = "#qn1000", "#qn1001"


def landing(v0, angle, g=9.8):
    """Landing distance in meters from ground level (no air resistance)."""
    return v0 * v0 * math.sin(math.radians(2 * angle)) / g


def fmt(x):
    """The way the sim prints an angle: one decimal, no trailing .0."""
    x = round(x, 1)
    return "%d" % x if x == int(x) else repr(x)


def num(x, places=3):
    x = round(x, places)
    return "%d" % x if x == int(x) else repr(x)


def problem(page):
    """The problem as the student sees it, from the page itself: v0, target, tol, g. None if the page does not say."""
    desc = page.locator(".projsim .sr-only").inner_text()
    body = page.locator("body").inner_text()
    pats = [(desc, r"speed ([\d.]+) meters"), (desc, r"target is ([\d.]+) meters"), (desc, r"give or take ([\d.]+) meters"),
            (body, r"g = ([\d.]+) m/s")]
    found = [re.search(p, t) for t, p in pats]
    if not all(found) or not re.search(r"height of 0 meters", desc):
        return None
    return tuple(float(f.group(1)) for f in found)


def smaller(v0, target, g):
    """The launch angle below 45 degrees that lands exactly on the target: sin(2 theta) = g d / v0^2."""
    return 0.5 * math.degrees(math.asin(min(1.0, g * target / (v0 * v0))))


def halfwidth(v0, target, tol, g):
    """The part-1 band the question states: the smaller of the two distances from the exact angle to the edges of the band of
    angles the sim accepts (the band runs up to 90 minus its lower edge when target + tol is past the maximum range).
    Worked out independently of the library and the question code."""
    th = smaller(v0, target, g)
    lo = 0.5 * math.degrees(math.asin((target - tol) * g / (v0 * v0)))
    top = (target + tol) * g / (v0 * v0)
    hi = 0.5 * math.degrees(math.asin(top)) if top < 1 else 90 - lo
    return min(th - lo, hi - th)


def sim_passes(v0, target, tol, g, angle):
    return 0 <= angle <= 90 and abs(landing(v0, angle, g) - target) <= tol + 1e-9


def wrong_angle(v0, target, tol, g):
    """An angle the sim must reject: well outside the target zone."""
    for a in (5, 85, 10, 80, 0, 90):
        if abs(landing(v0, a, g) - target) > tol + 1.5:
            return a
    return None


def fill(page, sel, text):
    box = page.locator(sel)
    box.fill(text)
    box.dispatch_event("input")
    box.dispatch_event("change")


def play(browser, calc, sim, label):
    """A fresh attempt: fill the two boxes the way a student would, press Submit once. Returns (student, (score, possible), problem) or None."""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    p = s.page
    prob = problem(p)
    if not check(prob is not None, "%s: the page states the problem" % label):
        s.close()
        return None
    c, m = calc(*prob), sim(*prob)
    if c is not None:
        fill(p, CALC, c)
    if m is not None:
        fill(p, SIM, m)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted) and fb is not None, "%s: Submit posted both answers to the scorer (%s, score %s)" % (label, posted, fb))
    return s, fb, prob


def pct(fb):
    return None if fb is None else fb[0] / fb[1]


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
    check(p.locator(".projsim canvas").count() == 1, "one sim on the page")
    html = p.content()
    check("projscore" not in html and "Launch at " not in html, "no grading call or worked answer in the page the student gets")
    prob = problem(p)
    if not check(prob is not None, "the page states the problem"):
        s.close()
        return
    v0, target, tol, g = prob
    th = smaller(v0, target, g)
    check(0 < th <= 45 + 1e-9, "precondition: the smaller angle is %.2f degrees, at most 45" % th)
    slider, out = p.locator(".projsim input[type=range]"), p.locator(".projsim [data-role=angle]")
    slider.fill("40")
    p.wait_for_timeout(300)
    check(p.locator(SIM).input_value() == "40" and p.locator(CALC).input_value() == "",
          "the slider wrote 40 into part 2's box and left part 1's empty (%r, %r)" % (p.locator(SIM).input_value(), p.locator(CALC).input_value()))
    status = p.locator(".projsim [data-role=status]")
    status.evaluate("e => e.textContent = ''")
    p.locator(".projsim [data-role=launch]").click()
    p.wait_for_function("document.querySelector('.projsim [data-role=status]').textContent.indexOf('landed') >= 0", timeout=8000)
    landed = float(status.inner_text().split("landed")[1].split("m")[0])
    check(abs(landed - landing(v0, 40, g)) < 0.06 and p.locator(SIM).input_value() == "40",
          "Launch landed %.1f m, as computed for 40 degrees (%.2f), and the box still holds 40" % (landed, landing(v0, 40, g)))
    fill(p, SIM, "62.5")
    p.wait_for_timeout(300)
    check(out.inner_text().startswith("62.5") and slider.input_value() == "62.5", "typing 62.5 in part 2's box moves the sim (%r, slider %s)" % (out.inner_text(), slider.input_value()))
    fill(p, CALC, "30")
    p.wait_for_timeout(500)
    check(out.inner_text().startswith("62.5") and p.locator(SIM).input_value() == "62.5" and slider.input_value() == "62.5",
          "typing in part 1's box does not move the sim or touch part 2 (%r, %r)" % (out.inner_text(), p.locator(SIM).input_value()))
    check(not s.errs, "no browser errors: %s" % s.errs)
    shot(p, "projectile_predict_1.png")
    s.close()


def scenario_scores(browser):
    """scenario 2: each part is graded on its own and is worth half"""
    def right_calc(v0, target, tol, g):
        return num(round(smaller(v0, target, g), 1))

    def right_sim(v0, target, tol, g):
        return num(round(smaller(v0, target, g), 1))

    def wrong_calc(v0, target, tol, g):
        return num(round(smaller(v0, target, g) / 2.0 + 1.0, 1))  # far below the exact angle and its band

    def wrong_sim(v0, target, tol, g):
        a = wrong_angle(v0, target, tol, g)
        return None if a is None else str(a)

    for label, calc, sim, want in (("both right", right_calc, right_sim, 1.0),
                                   ("calculation right, sim wrong", right_calc, wrong_sim, 0.5),
                                   ("calculation wrong, sim right", wrong_calc, right_sim, 0.5),
                                   ("both wrong", wrong_calc, wrong_sim, 0.0)):
        r = play(browser, calc, sim, label)
        if r is None:
            continue
        s, fb, (v0, target, tol, g) = r
        th = smaller(v0, target, g)
        check(sim_passes(v0, target, tol, g, round(th, 1)) and wrong_angle(v0, target, tol, g) is not None
              and not sim_passes(v0, target, tol, g, wrong_angle(v0, target, tol, g)),
              "%s: precondition: %.1f degrees lands within %s m of %s m and the wrong angle %s does not" % (label, round(th, 1), tol, target, wrong_angle(v0, target, tol, g)))
        got = pct(fb)
        check(got is not None and abs(got - want) < 1e-6, "%s: the real scorer gave %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
        s.close()

    # the larger angle also lands on the target and the sim scores it, but part 1 asks for the smaller one, so part 1 rejects it
    # unless the two angles are so close that the larger one is inside the part-1 band
    def other_root(v0, target, tol, g):
        return num(round(90 - smaller(v0, target, g), 1))

    r = play(browser, other_root, other_root, "the larger angle in both parts")
    if r is not None:
        s, fb, (v0, target, tol, g) = r
        th = smaller(v0, target, g)
        inside = abs((round(90 - th, 1)) - th) <= halfwidth(v0, target, tol, g)
        close = abs(abs(round(90 - th, 1) - th) - halfwidth(v0, target, tol, g)) < 0.05  # too close to the edge to call
        check(sim_passes(v0, target, tol, g, round(90 - th, 1)), "precondition: %.1f degrees also lands on the target" % (90 - th))
        if close:
            print("   (the larger angle is at the edge of the part-1 band; the result is not checked)")
        else:
            want = 1.0 if inside else 0.5
            check(fb is not None and abs(pct(fb) - want) < 1e-6,
                  "the larger angle (%.1f) is %s the part-1 band (%.2f degrees each side of %.2f) and scored %s, as expected (%.0f%%)" % (
                      90 - th, "inside" if inside else "outside", halfwidth(v0, target, tol, g), th, fb, want * 100))
        s.close()


def scenario_tolerance(browser):
    """scenario 3: part 1 takes any angle inside the band, and every such angle also scores in the sim; nothing outside; junk scores nothing"""
    def band(frac):
        def f(v0, target, tol, g):
            return num(smaller(v0, target, g) + frac * halfwidth(v0, target, tol, g), 3)
        return f

    def right_sim(v0, target, tol, g):
        return num(round(smaller(v0, target, g), 1))

    for label, calc, want in (("0.8 half-widths above the exact angle", band(0.8), 1.0), ("0.8 half-widths below", band(-0.8), 1.0),
                              ("1.3 half-widths above", band(1.3), 0.5), ("1.3 half-widths below", band(-1.3), 0.5),
                              ("text in part 1", lambda v0, t, tol, g: "abc", 0.5),
                              ("a number then text in part 1", lambda v0, t, tol, g: num(round(smaller(v0, t, g), 1)) + "abc", 0.5)):
        r = play(browser, calc, right_sim, label)
        if r is None:
            continue
        s, fb, (v0, target, tol, g) = r
        check(halfwidth(v0, target, tol, g) > 0.1, "part 1 %s: precondition: the band is %.2f degrees each side" % (label, halfwidth(v0, target, tol, g)))
        check(fb is not None and abs(pct(fb) - want) < 1e-6, "part 1 %s: scored %s of %s (expected %.0f%%)" % (label, fb and fb[0], fb and fb[1], want * 100))
        s.close()

    # a student who calculates to the edge of the band and types the same angle in the sim scores both parts
    for label, frac in (("near the top edge", 0.9), ("near the bottom edge", -0.9)):
        r = play(browser, band(frac), band(frac), "the same angle %s of the band in both parts" % label)
        if r is None:
            continue
        s, fb, (v0, target, tol, g) = r
        a = smaller(v0, target, g) + frac * halfwidth(v0, target, tol, g)
        check(sim_passes(v0, target, tol, g, a), "precondition: %.3f degrees lands %.2f m from the target (tolerance %s)" % (a, abs(landing(v0, a, g) - target), tol))
        check(fb is not None and abs(pct(fb) - 1.0) < 1e-6, "%s: both parts score (%s)" % (label, fb))
        s.close()

    # a tampered part 2: its numeric prefix is a passing angle, so a loose grader would give it marks
    r = play(browser, lambda v0, t, tol, g: num(round(smaller(v0, t, g), 1)), lambda v0, t, tol, g: num(round(smaller(v0, t, g), 1)) + "abc", "part 2 tampered")
    if r is not None:
        s, fb, _ = r
        check(fb is not None and abs(pct(fb) - 0.5) < 1e-6, "a tampered part 2 ('33.4abc' style) earns nothing, part 1 still counts (%s)" % (fb,))
        s.close()


def scenario_reopen(browser):
    """scenario 4: both answers survive Submit and a reload, and the sim reopens at the saved angle"""
    r = play(browser, lambda v0, t, tol, g: num(round(smaller(v0, t, g), 1)),
             lambda v0, t, tol, g: num(round(90 - smaller(v0, t, g), 1)), "reopen")
    if r is None:
        return
    s, fb, (v0, target, tol, g) = r
    p = s.page
    check(fb is not None and abs(pct(fb) - 1.0) < 1e-6, "reopen: both right (smaller angle in part 1, larger in the sim) scored 100%% (%s)" % (fb,))
    want_calc, want_sim = p.locator(CALC).input_value(), p.locator(SIM).input_value()
    s.reopen(READY)
    check(p.locator(CALC).input_value() == want_calc and p.locator(SIM).input_value() == want_sim,
          "after a reload both boxes hold what was submitted (%r, %r; was %r, %r)" % (p.locator(CALC).input_value(), p.locator(SIM).input_value(), want_calc, want_sim))
    shown = p.locator(".projsim input[type=range]").input_value()
    check(shown != "" and abs(float(shown) - float(want_sim)) <= 0.25 + 1e-9 and p.locator(".projsim [data-role=angle]").inner_text().startswith(fmt(float(want_sim))),
          "and the sim reopened at the submitted angle (slider %s, was %s)" % (shown, want_sim))
    rec = server_record()
    check(want_calc in rec["raw"] and want_sim in rec["raw"], "the server's own record holds both answers")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":
    run([scenario_wiring, scenario_scores, scenario_tolerance, scenario_reopen])
