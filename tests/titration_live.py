"""Live-app checks for the titration sim, run as a student in the real assess2 client.
Started by `SIM=titration sh tests/sim_live.sh`, which builds the stack and sets the PROJV_* environment.

Each scenario starts from a fresh attempt, and the app draws a new random problem every time. The problem is read
from the page and the expected answers are computed here, in Python, independently of the library.
"""
import json
import math
import os
import re
import subprocess
import sys
from decimal import Decimal

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import APP, CTR, check, fresh_attempt, run, server_record, shot, Student  # noqa: E402

READY = ".titsim canvas"
KW = 1e-14


def problem(s):
    """The problem as the student sees it, from the page's own description: (ca, va, cb, vmax, tol)."""
    desc = s.page.locator(".titsim .sr-only").inner_text()
    m = re.search(r"holds ([\d.]+) milliliters of ([\d.]+) molar hydrochloric acid.*?titrated with ([\d.]+) molar sodium hydroxide"
                  r".*?holds up to ([\d.]+) milliliters.*?to within ([\d.]+) milliliters", desc, re.S)
    if not m:
        raise RuntimeError("could not read the problem from: " + desc)
    va, ca, cb, vmax, tol = (Decimal(g) for g in m.groups())
    return ca, va, cb, vmax, tol


def veq_of(ca, va, cb):
    return ca * va / cb  # exact decimal arithmetic


def ph_py(ca, va, cb, vb):
    """pH from the charge balance h - kw/h = (ca*va - cb*vb)/(va+vb), solved by bisection on log10(h).
    Deliberately not the closed form the library uses."""
    d = (float(ca) * float(va) - float(cb) * vb) / (float(va) + vb)
    lo, hi = -15.0, 2.0
    for _ in range(200):
        mid = (lo + hi) / 2
        h = 10 ** mid
        if h - KW / h > d:
            hi = mid
        else:
            lo = mid
    return -(lo + hi) / 2


def ph_php(ca, va, cb, vbs):
    """titrationph from the library under test (the copy the app serves), run inside the app container."""
    calls = ",".join("titrationph(%s,%s,%s,%s)" % (ca, va, cb, v) for v in vbs)
    code = '$allowedmacros=array();require "/var/www/html/assessment/libs/titration.php";echo json_encode(array(%s));' % calls
    out = subprocess.run([CTR, "exec", APP, "php", "-r", code], capture_output=True, text=True).stdout
    return json.loads(out)


def sstr(d):
    """A volume as the sim writes it into the box: at most 2 decimals, no trailing zeros."""
    q = Decimal(d).quantize(Decimal("0.01"))
    t = format(q, "f")
    return t.rstrip("0").rstrip(".") if "." in t else t


def slider(s):
    return s.page.locator(".titsim input[type=range]")


def box(s):
    return s.page.locator("#qn0")


def meter(s):
    return float(s.page.locator(".titsim [data-role=ph]").inner_text())


def indicator(s):
    return s.page.locator(".titsim [data-role=indicator]").inner_text()


def plot_geometry(s):
    pl, pt, pr, pb = (float(x) for x in s.page.locator(".titsim").get_attribute("data-plot").split(","))
    return pl, pt, pr, pb


def pixels(s, x, y, r=2):
    """RGBA of the canvas pixels around (x, y), in the canvas's own 640 by 312 coordinates."""
    return s.page.evaluate("""([x, y, r]) => {
        const c = document.querySelector('.titsim canvas'), g = c.getContext('2d');
        const d = g.getImageData(Math.max(0, Math.floor(x) - r), Math.max(0, Math.floor(y) - r), 2 * r + 1, 2 * r + 1).data;
        const out = [];
        for (let i = 0; i < d.length; i += 4) { out.push([d[i], d[i + 1], d[i + 2], d[i + 3]]); }
        return out;
    }""", [x, y, r])


def has_red(px):
    return any(r > 180 and g < 90 and b < 90 and a > 200 for r, g, b, a in px)


def has_blue(px):
    return any(b > 150 and r < 110 and g < 150 and a > 100 for r, g, b, a in px)


def point_on_canvas(s, ca, va, cb, vb):
    """Where the curve point (vb, pH) belongs in canvas coordinates: fixed pH axis 0 to 14, volume axis 0 to vmax."""
    pl, pt, pr, pb = plot_geometry(s)
    vmax = float(problem(s)[3])
    p = max(0.0, min(14.0, ph_py(ca, va, cb, vb)))
    return pl + vb / vmax * (pr - pl), pb - p / 14.0 * (pb - pt)


def scenario_wrong_then_right(browser):
    """scenario 1: typed wrong volume, then the right one by slider, through Submit; gradebook; reopen"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    check(s.page.locator(".titsim canvas").count() == 1, "the real assess2 app rendered the sim inside the question")
    check(box(s).count() == 1 and slider(s).count() == 1, "the app's own answer box (qn0) and the burette slider are both there")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    check(box(s).input_value() == "" and slider(s).input_value() == "0", "a new question opens at 0 mL with an empty answer box")
    check("0.00 mL" in s.page.locator(".titsim [data-role=volume]").inner_text() and meter(s) > 0, "the meter shows the starting pH")
    shot(s.page, "titration_1_question.png")
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    print("   the page says Ca=%s Va=%s Cb=%s max=%s tol=%s; independently computed Veq=%s" % (ca, va, cb, vmax, tol, veq))
    check(vmax == 60 and tol >= Decimal("0.1"), "the burette holds 60 mL and the tolerance is at least 0.1 mL")
    check(Decimal(10) <= veq <= Decimal(45), "the problem the page poses has Veq=%s mL, inside 10 to 45" % veq)
    html = s.page.content()
    check("titrationscore" not in html and "titrationeq" not in html and "About " not in html, "no grading call or worked answer in the page the student gets")
    check(str(veq) + " mL of NaOH" not in html, "the equivalence volume is not stated in the page")

    wrong = veq - 5
    box(s).fill(sstr(wrong))
    box(s).dispatch_event("input")
    check(abs(float(slider(s).input_value()) - float(wrong)) < 0.06, "typing %s in the box moves the slider (%s)" % (sstr(wrong), slider(s).input_value()))
    check(abs(meter(s) - ph_py(ca, va, cb, float(wrong))) <= 0.0101, "the pH meter reads %.2f for %s mL (independent formula %.4f)" % (meter(s), sstr(wrong), ph_py(ca, va, cb, float(wrong))))
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave %s mL no credit (app says %s)" % (sstr(wrong), fb))

    slider(s).fill(sstr(veq))
    check(box(s).input_value() == sstr(veq), "moving the slider to %s wrote exactly that into the answer box (%s)" % (sstr(veq), box(s).input_value()))
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for %s mL (app says %s)" % (sstr(veq), fb))
    shot(s.page, "titration_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    saved = box(s).input_value()
    shown = slider(s).input_value()
    check(saved != "" and abs(float(saved) - float(veq)) < 0.001, "reopening restores the submitted volume into the answer box (%s)" % saved)
    check(shown != "" and abs(float(shown) - float(saved)) <= 0.05, "...and the sim reopens at that volume (slider %s)" % shown)
    check(abs(meter(s) - ph_py(ca, va, cb, float(veq))) <= 0.0101, "...and the meter reads the pH at that volume (%.2f)" % meter(s))
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def scenario_neighbor_step(browser):
    """scenario 2: one slider step past the equivalence volume scores"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    v = veq + Decimal("0.05")
    print("   Veq=%s tol=%s, trying %s" % (veq, tol, sstr(v)))
    slider(s).fill(sstr(v))
    check(box(s).input_value() == sstr(v), "the slider wrote %s into the box" % sstr(v))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for one step above Veq, %s mL (app says %s)" % (sstr(v), fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_band(browser):
    """scenario 3: just outside the band misses on both sides, the band edge scores"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    print("   Veq=%s tol=%s" % (veq, tol))
    for off in (tol + Decimal("0.05"), -(tol + Decimal("0.05"))):
        v = veq + off
        slider(s).fill(sstr(v))
        _, fb = s.submit()
        check(fb is not None and fb[0] == 0, "%s mL, %s from Veq and outside the tolerance, scores 0 (app says %s)" % (sstr(v), off, fb))
    v = veq - tol
    slider(s).fill(sstr(v))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "%s mL, exactly Veq minus the tolerance, scores full marks (app says %s)" % (sstr(v), fb))
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_display(browser):
    """scenario 4: the pH meter, indicator, flask and curve over the full range, and typed junk is ignored"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    ca, va, cb, vmax, tol = problem(s)
    veq = veq_of(ca, va, cb)
    f = float(veq)
    volumes = sorted({0.0, 1.0, round(f / 2, 2), round(f - 0.1, 2), f, round(f + 0.1, 2), round(f + 5, 2), 59.95, 60.0})
    print("   Ca=%s Va=%s Cb=%s Veq=%s" % (ca, va, cb, veq))
    php = ph_php(ca, va, cb, volumes)
    for v, pp in zip(volumes, php):
        slider(s).fill(sstr(v))
        shown = meter(s)
        want = ph_py(ca, va, cb, v)
        check(abs(pp - want) < 1e-6, "PHP titrationph and the independent formula agree at %s mL (%.4f vs %.4f)" % (sstr(v), pp, want))
        check(abs(shown - round(pp, 2)) <= 0.0101, "the page's pH meter agrees with PHP at %s mL (meter %.2f, php %.4f)" % (sstr(v), shown, pp))
        ind = indicator(s)
        exp = "colorless" if want < 8.2 else ("pale pink" if want < 10 else "pink")
        check(ind == exp, "indicator at %s mL (pH %.2f) reads %s (expected %s)" % (sstr(v), want, ind, exp))
        # the red dot sits where the pH axis (0 to 14) and the volume axis (0 to 60) put it, including at the extremes
        x, y = point_on_canvas(s, ca, va, cb, v)
        pl, pt, pr, pb = plot_geometry(s)
        check(pl - 1 <= x <= pr + 1 and pt <= y <= pb, "%s mL maps to a point inside the plot area (%.0f, %.0f)" % (sstr(v), x, y))
        check(has_red(pixels(s, x, y)), "the curve's marker is drawn at (%.0f, %.0f) for %s mL" % (x, y, sstr(v)))
    shot(s.page, "titration_4_full.png")

    # the curve is traced all the way from 0 to the largest volume added (now 60 mL)
    traced = all(has_blue(pixels(s, *point_on_canvas(s, ca, va, cb, v))) for v in (5.0, f / 2, f - 1, f + 1, 30.0, 45.0, 58.0))
    check(traced, "the titration curve is traced through the steep jump, up to 60 mL")

    # flask color: colorless acid, pink once past the equivalence point
    fx, fy = (float(t) for t in s.page.locator(".titsim").get_attribute("data-flaskpt").split(","))
    slider(s).fill("0")
    r, g, b, a = pixels(s, fx, fy, 0)[0]
    check(g > 225 and r > 215, "the flask is colorless at 0 mL (rgb %d,%d,%d)" % (r, g, b))
    slider(s).fill(sstr(veq + 5))
    r, g, b, a = pixels(s, fx, fy, 0)[0]
    check(r > 215 and g < 140 and b > 120, "the flask is pink 5 mL past the equivalence point (rgb %d,%d,%d)" % (r, g, b))
    shot(s.page, "titration_4_pink.png")

    # the typed-value rules: a valid number updates the sim, anything else is ignored without error
    box(s).fill("12.5")
    box(s).dispatch_event("input")
    check(slider(s).input_value() == "12.5", "typing 12.5 moves the slider")
    keep = (slider(s).input_value(), meter(s))
    for junk in ("abc", "61", "-3", "60.5", "1e999", "12 mL", ""):
        box(s).fill(junk)
        box(s).dispatch_event("input")
        box(s).dispatch_event("change")
        check((slider(s).input_value(), meter(s)) == keep, "typing %r is ignored, the sim stays at %s mL" % (junk, keep[0]))
    box(s).fill("60")
    box(s).dispatch_event("input")
    check(slider(s).input_value() == "60", "typing the maximum, 60, is accepted")
    box(s).fill("0")
    box(s).dispatch_event("input")
    check(slider(s).input_value() == "0" and abs(meter(s) - ph_py(ca, va, cb, 0)) <= 0.0101, "typing 0 is accepted and the meter returns to the starting pH")
    check(not s.errs, "no browser errors across the whole range: %s" % s.errs)
    s.close()


def scenario_autosave(browser):
    """scenario 5: slider only, never submitted: dirty tracking, autosave, restore"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    s.page.wait_for_timeout(2500)
    ca, va, cb, vmax, tol = problem(s)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    slider(s).fill("37.55")
    check(box(s).input_value() == "37.55", "the slider wrote 37.55 into the answer box")
    s.page.wait_for_timeout(1500)
    shot(s.page, "titration_5_slider.png")
    n = len(s.calls)
    s.page.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    s.page.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the slider-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    check(box(s).input_value() == "37.55", "the unsubmitted slider volume came back after a reload")
    check(slider(s).input_value() == "37.55", "and the sim reopened at 37.55 mL")
    check(abs(meter(s) - ph_py(ca, va, cb, 37.55)) <= 0.0101, "and the meter reads the pH at 37.55 mL (%.2f)" % meter(s))
    # the trace on reopening covers only what the saved volume reaches, not the whole burette
    check(has_blue(pixels(s, *point_on_canvas(s, ca, va, cb, 30.0))), "the reopened curve is traced up to the saved volume (30 mL)")
    check(not has_blue(pixels(s, *point_on_canvas(s, ca, va, cb, 50.0), 1)), "...and not beyond it (50 mL is untraced)")
    rec = server_record()
    check("37.55" in rec["raw"] and rec["autosave"], "the server's own record holds the 37.55 the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in s.page.locator("body").inner_text() and s.page.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_phone_submit(browser):
    """scenario 6: on a phone-width window, typing a volume and pressing Submit once submits; the status line does not move the button"""
    for width in (390, 320):
        # (a) the layout: when the box loses focus the sim writes its sentence into the status line, and nothing below may move
        for vol in ("12.5", "45"):
            fresh_attempt()
            s = Student(browser)
            s.open(READY)
            s.page.set_viewport_size({"width": width, "height": 700})
            s.page.wait_for_timeout(1200)
            p = s.page
            btn = p.get_by_role("button", name=re.compile("^(Check answer|Try again)"))

            def top():
                return btn.bounding_box()["y"] + p.evaluate("window.scrollY")

            box(s).click()
            box(s).fill(vol)
            box(s).dispatch_event("input")
            p.wait_for_timeout(500)
            before = top()
            box(s).evaluate("e => e.blur()")  # what the first press on Submit does to the box; it fires 'change'
            p.wait_for_timeout(800)
            say = p.locator(".titsim [data-role=status]").inner_text()
            check(say.startswith("Added "), "%d px wide, %s mL: the status sentence is there after the box loses focus (%r)" % (width, vol, say))
            check(abs(top() - before) <= 1, "%d px wide, %s mL: the Submit button did not move when the box lost focus (%.1f -> %.1f px)" % (width, vol, before, top()))
            s.close()
        # (b) what the student does: type, then press Submit once
        fresh_attempt()
        s = Student(browser)
        s.open(READY)
        s.page.set_viewport_size({"width": width, "height": 700})
        s.page.wait_for_timeout(1200)
        box(s).click()
        box(s).fill("12.5")
        box(s).dispatch_event("input")
        s.page.wait_for_timeout(500)
        try:
            posted, fb = s.submit()
        except Exception as e:  # the failure being tested for is a press that submits nothing
            posted, fb = [], None
            print("      (no score came back: %s)" % str(e).splitlines()[0][:90])
        check(any("scorequestion" in u for u in posted) and fb is not None,
              "%d px wide: one press on Submit after typing posted the answer to the scorer (%s, score %s)" % (width, posted, fb))
        check(not s.errs, "%d px wide: no browser errors: %s" % (width, s.errs))
        s.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_wrong_then_right, scenario_neighbor_step, scenario_band, scenario_display, scenario_autosave, scenario_phone_submit])
