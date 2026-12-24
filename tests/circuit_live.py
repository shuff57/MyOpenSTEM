"""Live-app checks for the circuit sim, run as a student in the real assess2 client.
Started by `SIM=circuit sh tests/sim_live.sh`, which builds the stack and sets the PROJV_* environment.

Each scenario starts from a fresh attempt, and the app draws a new random problem every time. The problem is read
from the page, and the expected current and every wiring are computed here, independently of the PHP and JS.
"""
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, run, shot  # noqa: E402

READY = ".circsim canvas"
RES = ".circsim [data-role=res]"
BOX = "#qn0"


def current(V, R, mask):
    """Battery V, resistors R, bit i of mask set puts resistor i in the parallel bank."""
    ser = [R[i] for i in range(len(R)) if not (mask >> i) & 1]
    par = [R[i] for i in range(len(R)) if (mask >> i) & 1]
    r = sum(ser) + (1.0 / sum(1.0 / x for x in par) if par else 0.0)
    return V / r


def num(v):
    return str(int(v)) if float(v) == int(v) else repr(float(v))


def text(R, mask):
    return "S:%s|P:%s" % (",".join(num(R[i]) for i in range(len(R)) if not (mask >> i) & 1),
                          ",".join(num(R[i]) for i in range(len(R)) if (mask >> i) & 1))


def problem(s):
    """The problem as the student sees it, from the screen reader description on the page."""
    desc = s.page.locator(".circsim .sr-only").first.inner_text()
    m = re.search(r"Battery: ([0-9.]+) volts\. Resistors \(ohms\): ([0-9., ]+?)\. Target current: ([0-9.]+) amps, give or take ([0-9.]+) amps", desc)
    V = float(m.group(1))
    R = [float(x) for x in m.group(2).split(",")]
    target, tol = float(m.group(3)), float(m.group(4))
    n = len(R)
    passing = [k for k in range(1 << n) if abs(current(V, R, k) - target) <= tol + 1e-9]
    return desc, V, R, target, tol, passing


def groups(s):
    return [s.page.locator(RES).nth(i).get_attribute("data-group") for i in range(s.page.locator(RES).count())]


def wire(s, mask):
    """Click resistor buttons until the sim holds `mask` (a student using only the buttons)."""
    now = groups(s)
    for i, g in enumerate(now):
        want = "P" if (mask >> i) & 1 else "S"
        if g != want:
            s.page.locator(RES).nth(i).click()
    return groups(s)


def mask_of(g):
    return sum(1 << i for i, x in enumerate(g) if x == "P")


def ammeter(s):
    return float(s.page.locator(".circsim [data-role=ammeter]").inner_text().replace("A", "").strip())


def state_pairs(s, R):
    """(value, group) pairs sorted, so equal-valued resistors can swap places and still compare equal."""
    return sorted(zip(R, groups(s)))


def scenario_wrong_then_right(browser):
    """scenario 1: the starting wiring is wrong, a correct wiring scores through Submit"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    check(s.page.locator(READY).count() == 1, "the real assess2 app rendered the sim inside the question")
    check(s.page.locator(BOX).count() == 1, "the app's own answer box (qn0) sits beside it")
    desc, V, R, target, tol, passing = problem(s)
    n = len(R)
    print("   the page says V=%s R=%s target=%s tol=%s; %d of %d wirings pass" % (V, R, target, tol, len(passing), 1 << n))
    check(s.page.locator(RES).count() == n, "one button per resistor (%d)" % n)
    check(n in (3, 4) and V in (6, 9, 12) and R == sorted(R) and len(set(R)) > 1, "a battery of 6, 9 or 12 V and 3 or 4 sorted resistors, not all equal")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    check(groups(s) == ["S"] * n and s.page.locator(BOX).input_value() == "", "the sim starts with everything in series and writes nothing into the box")
    check(abs(ammeter(s) - current(V, R, 0)) < 0.0006, "the ammeter reads %.3f A for the all-series start (computed here: %.4f)" % (ammeter(s), current(V, R, 0)))
    check(0 not in passing and len(passing) >= 1 and len(passing) <= (1 << n) // 2, "the starting wiring is wrong and a solution exists (%d of %d pass)" % (len(passing), 1 << n))
    html = s.page.content()
    check("circuitscore" not in html and "circuitexample" not in html and "For example" not in html and "Any wiring that reads" not in html,
          "no grading call or worked answer in the page the student gets")
    check(not any(text(R, k) in html for k in passing), "no passing wiring is spelled out in the page")
    shot(s.page, "circuit_1_start.png")

    # one student action that writes the box: move a resistor out and back
    s.page.locator(RES).nth(0).click()
    check(groups(s)[0] == "P", "a click moves the resistor into the parallel bank")
    check(s.page.locator(RES).nth(0).get_attribute("aria-pressed") == "true", "...and aria-pressed says so")
    check(abs(ammeter(s) - current(V, R, 1)) < 0.0006, "...and the ammeter follows (%.3f A, computed here %.4f)" % (ammeter(s), current(V, R, 1)))
    s.page.locator(RES).nth(0).click()
    check(s.page.locator(BOX).input_value() == text(R, 0), "the box holds the wiring: %r" % s.page.locator(BOX).input_value())
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave the all-series wiring no credit (app says %s)" % (fb,))

    k = passing[0]
    wire(s, k)
    check(abs(ammeter(s) - current(V, R, k)) < 0.0006, "wiring %s reads %.3f A, computed here %.4f A (target %s)" % (text(R, k), ammeter(s), current(V, R, k), target))
    check(s.page.locator(BOX).input_value() == text(R, k), "the box holds %s" % text(R, k))
    shot(s.page, "circuit_1_wired.png")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks (app says %s)" % (fb,))
    shot(s.page, "circuit_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    saved = s.page.locator(BOX).input_value()
    check(saved == text(R, k), "reopening restores the submitted wiring into the answer box (%s)" % saved)
    check(state_pairs(s, R) == sorted(zip(R, ["P" if (k >> i) & 1 else "S" for i in range(n)])), "...and the sim reopens with the same resistors in the same groups")
    check(abs(ammeter(s) - current(V, R, k)) < 0.0006, "...and the ammeter reads the same")
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def scenario_typed_and_alternatives(browser):
    """scenario 2: typed answers, tampered answers, and a different valid wiring score through Submit"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    _, V, R, target, tol, passing = problem(s)
    n = len(R)
    print("   V=%s R=%s target=%s tol=%s; passing masks %s" % (V, R, target, tol, passing))
    texts = sorted({text(R, k) for k in passing})
    box = s.page.locator(BOX)
    if not check(passing, "the independent Python calculation finds a passing wiring for the page's target (if not, PHP and Python disagree about the current)"):
        s.close()
        return

    # typing a valid wiring drives the sim; an invalid one is ignored without error
    k = passing[-1]
    ser = [num(R[i]) for i in range(n) if not (k >> i) & 1]
    par = [num(R[i]) for i in range(n) if (k >> i) & 1]
    typed = "  s : %s | p : %s  " % (" , ".join(reversed(ser)), " , ".join(reversed(par)))
    box.fill(typed)
    box.dispatch_event("input")
    check(sorted(zip(R, groups(s))) == sorted(zip(R, ["P" if (k >> i) & 1 else "S" for i in range(n)])), "typing %r moved the resistors to match (spaces, case and order ignored)" % typed)
    check(abs(ammeter(s) - current(V, R, k)) < 0.0006, "...and the ammeter reads %.3f A (computed here %.4f)" % (ammeter(s), current(V, R, k)))
    before = groups(s)
    junk = ["wrong", "S:1|P:2", "S:" + ",".join(num(x) for x in R[1:]) + "|P:", "S:" + ",".join(num(x) for x in R) + ",5|P:", "S:-3," + ",".join(num(x) for x in R[1:]) + "|P:",
            "S:" + ",".join(num(x) for x in R), "P:1e1|S:", "S:|P:", "", "|", "S:a|P:b"]
    for j in junk:
        box.fill(j)
        box.dispatch_event("input")
    check(groups(s) == before, "typed junk and wrong-resistor wirings left the sim unchanged (%d strings)" % len(junk))
    check(not s.errs, "no browser errors from invalid typing: %s" % s.errs)

    # a tampered answer (a resistor dropped) is graded 0 by the real scorer
    box.fill("S:" + ",".join(num(x) for x in R[1:]) + "|P:")
    box.dispatch_event("input")
    box.dispatch_event("change")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == 0, "a wiring with a resistor dropped scores 0 through Submit (app says %s)" % (fb,))

    # the typed, reordered, spaced, lower-case spelling of a valid wiring scores
    box = s.page.locator(BOX)
    box.fill(typed)
    box.dispatch_event("input")
    box.dispatch_event("change")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the typed spelling %r scores full marks through Submit (app says %s)" % (typed, fb))
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points")
    if len(texts) > 1:
        print("   (this wiring, %s, differs from the first passing one, %s)" % (text(R, k), text(R, passing[0])))
    else:
        print("   (only one distinct wiring passes this problem)")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_other_wiring_by_buttons(browser):
    """scenario 3: on a problem with several distinct valid wirings, a different one, set with the buttons, scores"""
    s, found = None, None
    for attempt in range(40):  # about 1 problem in 5 has more than one distinct wiring that reaches the target
        fresh_attempt()
        s = Student(browser)
        s.open(READY)
        found = problem(s)
        if len({text(found[2], k) for k in found[5]}) >= 2:
            break
        s.close()
        s = None
    check(s is not None, "found a problem with several distinct passing wirings (after %d draws)" % (attempt + 1))
    if s is None:
        return
    _, V, R, target, tol, passing = found
    n = len(R)
    distinct = sorted({text(R, k) for k in passing})
    first = passing[0]
    alt = [k for k in passing if text(R, k) != text(R, first)][-1]
    print("   V=%s R=%s target=%s tol=%s; passing wirings %s; trying the second one, %s" % (V, R, target, tol, distinct, text(R, alt)))
    # two different wirings really do read (about) the same current on the ammeter
    wire(s, first)
    r1 = ammeter(s)
    wire(s, alt)
    r2 = ammeter(s)
    check(abs(r1 - current(V, R, first)) < 0.0006 and abs(r2 - current(V, R, alt)) < 0.0006 and abs(r1 - target) <= tol + 0.0006 and abs(r2 - target) <= tol + 0.0006,
          "%s reads %.3f A and %s reads %.3f A, both within %s of the target %s" % (text(R, first), r1, text(R, alt), r2, tol, target))
    check(s.page.locator(BOX).input_value() == text(R, alt), "the box holds %s" % text(R, alt))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks for the other wiring %s (app says %s)" % (text(R, alt), fb))
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_autosave(browser):
    """scenario 4: buttons only, never typed, never submitted: dirty tracking and autosave"""
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    s.page.wait_for_timeout(2500)
    _, V, R, target, tol, passing = problem(s)
    n = len(R)
    check(not [c for c in s.calls if "autosave" in c], "opening the question autosaves nothing (restoring is not a false change)")
    k = (1 << n) - 2 if n > 1 else 0  # everything but the first resistor in parallel
    wire(s, k)
    want = text(R, k)
    check(s.page.locator(BOX).input_value() == want, "the buttons wrote %s into the answer box" % want)
    s.page.wait_for_timeout(1500)
    shot(s.page, "circuit_4_buttons.png")
    n0 = len(s.calls)
    s.page.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    s.page.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n0:]), "the app flushed the button-only change to assess2/autosave.php on unload (%s)" % s.calls[n0:])
    s.reopen(READY)
    check(s.page.locator(BOX).input_value() == want, "the unsubmitted wiring came back after a reload: %s" % s.page.locator(BOX).input_value())
    check(state_pairs(s, R) == sorted(zip(R, ["P" if (k >> i) & 1 else "S" for i in range(n)])), "and the sim reopened with the same resistors in each group")
    check([s.page.locator(RES).nth(i).get_attribute("aria-pressed") for i in range(n)] == ["true" if x == "P" else "false" for x in groups(s)], "aria-pressed matches the restored groups")
    check(abs(ammeter(s) - current(V, R, k)) < 0.0006, "and the ammeter reads %.3f A (computed here %.4f)" % (ammeter(s), current(V, R, k)))
    rec = server_record()
    check(want in rec["raw"] and rec["autosave"], "the server's own record holds the wiring the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in s.page.locator("body").inner_text() and s.page.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def canvas_box(s):
    return s.page.evaluate("""() => {
        const cv = document.querySelector('.circsim canvas'), c = cv.getContext('2d');
        const w = cv.width, h = cv.height, d = c.getImageData(0, 0, w, h).data;
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
            const i = (y * w + x) * 4;
            if (d[i] < 254 || d[i + 1] < 254 || d[i + 2] < 254) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
        }
        return [x0, y0, x1, y1, w, h];
    }""")


def scenario_canvas_extremes(browser):
    """scenario 5: every wiring, including all-series and all-parallel, fits the canvas and the ammeter matches"""
    done = set()
    for attempt in range(10):
        fresh_attempt()
        s = Student(browser)
        s.open(READY)
        _, V, R, target, tol, passing = problem(s)
        n = len(R)
        if n in done:
            s.close()
            continue
        done.add(n)
        bad, worst, shown = [], [99, 99, 99, 99], 0
        for k in range(1 << n):
            wire(s, k)
            x0, y0, x1, y1, w, h = canvas_box(s)
            worst = [min(worst[0], x0), min(worst[1], y0), min(worst[2], w - 1 - x1), min(worst[3], h - 1 - y1)]
            if x0 < 6 or y0 < 6 or x1 > w - 7 or y1 > h - 7 or x1 < 0:
                bad.append((text(R, k), (x0, y0, x1, y1)))
            if abs(ammeter(s) - current(V, R, k)) >= 0.0006:
                bad.append((text(R, k), "ammeter %.3f vs %.4f" % (ammeter(s), current(V, R, k))))
            if k in (0, (1 << n) - 1, (1 << n) // 2 + 1):
                shot(s.page, "circuit_5_n%d_%s.png" % (n, text(R, k).replace("|", "_").replace(":", "").replace(",", "-")))
                shown += 1
        check(not bad, "%d resistors %s: all %d wirings (all series, all parallel, mixed) stay inside the canvas, nearest drawn pixel %s px from the left/top/right/bottom edge%s" % (
            n, R, 1 << n, worst, "" if not bad else "; PROBLEMS " + str(bad[:4])))
        check(not s.errs, "no browser errors while toggling every wiring: %s" % s.errs)
        s.close()
        if done >= {3, 4}:
            break
    check(4 in done, "a four-resistor problem came up and was checked (sizes seen: %s)" % sorted(done))


if __name__ == "__main__":
    run([scenario_wrong_then_right, scenario_typed_and_alternatives, scenario_other_wiring_by_buttons, scenario_autosave, scenario_canvas_extremes])
