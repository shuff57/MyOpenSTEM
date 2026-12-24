"""Live-app checks for the punnett sim, run as a student in the real assess2 client.
Started by sim_live.sh:  SIM=punnett sh tests/sim_live.sh

The app draws a new random problem for every fresh attempt, so each scenario reads the problem from the page and
works out the right answers here, independently of the PHP. The assessment allows 3 tries per question, so a
scenario that submits several times keeps to one attempt and each alternative spelling gets its own fresh attempt.
"""
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import check, fresh_attempt, Student, server_record, shot, run  # noqa: E402

READY = ".punnettsim [data-role=square]"
GAM = {0: (0, 0), 1: (0, 1), 2: (1, 1)}  # 1 is a recessive allele in that gamete


def percent(i, j, ask):
    """Percent of the four squares showing the phenotype for parents with i and j recessive alleles."""
    dom = sum(1 for a in GAM[i] for b in GAM[j] if a + b < 2)
    return (dom if ask == "dominant" else 4 - dom) * 25


def geno(L, k):
    return L + L if k == 0 else (L + L.lower() if k == 1 else L.lower() * 2)


def cross(L, i, j, sep=" x "):
    return geno(L, i) + sep + geno(L, j)


def square(L, i, j, dom, rec):
    """What the sim must show for parents i, j: gametes, the four cells, the tally and the percentages."""
    left, top = GAM[i], GAM[j]
    g = lambda r: L.lower() if r else L
    cells = [[geno(L, left[r] + top[c]) for c in range(2)] for r in range(2)]
    tally = [sum(1 for r in range(2) for c in range(2) if left[r] + top[c] == k) for k in range(3)]
    d = percent(i, j, "dominant")
    return {"left": [g(left[0]), g(left[1])], "top": [g(top[0]), g(top[1])], "cells": cells,
            "tally": ["%s: %d" % (geno(L, k), tally[k]) for k in range(3)],
            "pct": [str(d) + "%", str(100 - d) + "%"], "names": [dom, rec]}


READ = """() => {
  const root = document.querySelector('.punnettsim');
  const q = r => root.querySelector('[data-role=' + r + ']');
  const t = r => q(r).textContent.trim();
  const cell = (r, c) => q('cell' + r + c).querySelector('[data-role=geno]').textContent.trim();
  return {left: [t('left0'), t('left1')], top: [t('top0'), t('top1')],
    cells: [[cell(0,0), cell(0,1)], [cell(1,0), cell(1,1)]],
    tally: Array.from(q('tally').children).map(e => e.textContent.trim()),
    pct: [t('barpct0'), t('barpct1')], names: [t('barlabel0'), t('barlabel1')],
    pressed: Array.from(root.querySelectorAll('button[data-p]')).map(b => b.getAttribute('data-p') + b.getAttribute('data-g') + ':' + b.getAttribute('aria-pressed')),
    status: t('status')};
}"""

FIT = """() => {
  const root = document.querySelector('.punnettsim');
  const rr = root.getBoundingClientRect(), bad = [];
  if (root.scrollWidth > root.clientWidth + 1) bad.push('root scrollWidth ' + root.scrollWidth + ' > clientWidth ' + root.clientWidth);
  if (rr.right > window.innerWidth + 1 || rr.left < -1) bad.push('root outside the viewport ' + rr.left + '..' + rr.right + ' of ' + window.innerWidth);
  root.querySelectorAll('*').forEach(e => {
    if (e.closest('[data-role=desc]')) return;
    const r = e.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) return;
    if (r.right > rr.right + 1 || r.left < rr.left - 1) bad.push((e.getAttribute('data-role') || e.tagName) + ' sticks out ' + r.left.toFixed(0) + '..' + r.right.toFixed(0) + ' of ' + rr.left.toFixed(0) + '..' + rr.right.toFixed(0));
    if (e.clientWidth > 0 && e.scrollWidth > e.clientWidth + 1) bad.push((e.getAttribute('data-role') || e.tagName) + ' text clipped ' + e.scrollWidth + ' > ' + e.clientWidth);
  });
  return bad;
}"""


def problem(s):
    """The problem as the student sees it, from the page text only."""
    desc = s.page.locator(".punnettsim [data-role=desc]").text_content()
    m = re.search(r"allele (\w) \(([^)]+)\) is dominant over the allele (\w) \(([^)]+)\)", desc)
    n = re.search(r"The goal is (\d+) percent of the offspring showing ([^.]+)\.", desc)
    L, dom, rec, target, askname = m.group(1), m.group(2), m.group(4), int(n.group(1)), n.group(2)
    ask = "dominant" if askname == dom else "recessive"
    visible = s.page.locator("body").inner_text()
    vm = re.search(r"exactly (\d+) percent of their offspring show ([^.]+)\.", visible)
    same = bool(vm) and int(vm.group(1)) == target and vm.group(2).strip() == askname
    pairs = [(i, j) for i in range(3) for j in range(3) if percent(i, j, ask) == target]
    return {"L": L, "dom": dom, "rec": rec, "target": target, "ask": ask, "askname": askname, "pairs": pairs,
            "unordered": sorted({(min(i, j), max(i, j)) for i, j in pairs}), "visible_matches": same}


def click(s, p, g):
    s.page.locator('.punnettsim button[data-p="%d"][data-g="%d"]' % (p, g)).click()


def pick(s, i, j):
    click(s, 0, i)
    click(s, 1, j)


def box(s):
    return s.page.locator("#qn0").input_value()


def type_box(s, text):
    b = s.page.locator("#qn0")
    b.fill(text)
    b.dispatch_event("input")
    b.dispatch_event("change")


def shown(s):
    return s.page.evaluate(READ)


def pressed(i, j):
    return ["0%d:%s" % (g, "true" if g == i else "false") for g in range(3)] + ["1%d:%s" % (g, "true" if g == j else "false") for g in range(3)]


def open_problem(browser):
    fresh_attempt()
    s = Student(browser)
    s.open(READY)
    return s, problem(s)


def scenario_render(browser):
    """scenario 1: renders, wrong cross scores 0, right cross scores full marks, gradebook, reopen restores"""
    s, p = open_problem(browser)
    L = p["L"]
    check(s.page.locator(".punnettsim").count() == 1 and s.page.locator(".punnettsim button[data-p]").count() == 6, "the real assess2 app rendered the sim with six genotype buttons")
    check(s.page.locator("#qn0").count() == 1, "the app's own answer box (qn0) sits beside it")
    check(not s.errs, "no browser errors on load: %s" % s.errs)
    check(p["visible_matches"], "the question text and the screen reader description state the same goal")
    print("   the page says %s dominant over %s, asking %s = %d percent; independent answers: %s" % (L, L.lower(), p["ask"], p["target"], [cross(L, i, j) for i, j in p["pairs"]]))
    check(p["target"] in ((0, 50, 75, 100) if p["ask"] == "dominant" else (0, 25, 50, 100)) and p["pairs"], "the goal is one a single gene can reach")
    html = s.page.content() + s.page.locator("body").inner_text()
    check("punnettscore" not in html and "Any of" not in html, "no grading call or worked answer in the page the student gets")
    leaked = [cross(L, i, j) for i in range(3) for j in range(3) if cross(L, i, j).replace(" ", "") in html.replace(" ", "")]
    check(not leaked, "no cross is written out anywhere in the page the student gets %s" % leaked)
    st = shown(s)
    check(box(s) == "" and all(x.endswith("false") for x in st["pressed"]), "neutral start: no parent chosen, answer box empty")
    shot(s.page, "punnett_1_question.png")

    wrong = next((i, j) for i in range(3) for j in range(3) if percent(i, j, p["ask"]) != p["target"])
    click(s, 0, wrong[0])
    check(box(s) == "", "choosing only one parent does not write the box")
    click(s, 1, wrong[1])
    check(box(s) == cross(L, *wrong), "choosing both parents writes the cross into the box: %r" % box(s))
    exp = square(L, wrong[0], wrong[1], p["dom"], p["rec"])
    st = shown(s)
    check(all(st[k] == exp[k] for k in ("left", "top", "cells", "tally", "pct", "names")) and st["pressed"] == pressed(*wrong),
          "the square, tally and percentages match the independent count for %s: %s" % (cross(L, *wrong), st["cells"]))
    type_box(s, "TTt x x garbage")
    check(shown(s)["pressed"] == pressed(*wrong) and not s.errs, "typing junk in the box is ignored without error")
    pick(s, *wrong)
    posted, fb = s.submit()
    check(any("scorequestion" in u for u in posted), "Submit posted the answer to assess2/scorequestion.php (%s)" % posted)
    check(fb is not None and fb[0] == 0, "the real scorer gave %s (%d percent) no credit (app says %s)" % (cross(L, *wrong), percent(*wrong, p["ask"]), fb))

    right = p["pairs"][-1]
    type_box(s, cross(L, *right))
    check(shown(s)["pressed"] == pressed(*right), "typing a valid cross in the box moves the buttons to it")
    st, exp = shown(s), square(L, right[0], right[1], p["dom"], p["rec"])
    check(all(st[k] == exp[k] for k in ("left", "top", "cells", "tally", "pct")), "and redraws the square and percentages")
    posted, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "the real scorer gave full marks to %s (app says %s)" % (cross(L, *right), fb))
    shot(s.page, "punnett_1_scored.png")
    check(server_record()["score"] == 10.0, "the gradebook record holds 10 points in the database")
    s.reopen(READY)
    check(box(s) == cross(L, *right), "reopening restores the submitted cross into the answer box (%r)" % box(s))
    st = shown(s)
    check(st["pressed"] == pressed(*right) and st["cells"] == exp["cells"] and st["pct"] == exp["pct"], "...and the buttons, square and percentages reopen at that cross")
    check(not s.errs, "no browser errors after playing, submitting and reopening: %s" % s.errs)
    s.close()


def alternative(browser, label, build, want=None):
    """One fresh attempt that submits one right answer in a given form. `want` asks for a problem of a certain
    kind (for example one with a heterozygous answer); fresh attempts are drawn until one comes up."""
    for tries in range(10):
        s, p = open_problem(browser)
        if want is None or want(p):
            break
        s.close()
    else:
        check(False, "%s: no suitable problem in 10 fresh attempts" % label)
        return
    L = p["L"]
    try:
        txt, via_buttons, pair = build(p)
    except (IndexError, KeyError, ValueError):
        # build() works from the page's target and an independent count; when they disagree there is nothing to try
        check(False, "%s: the independent count finds no cross that reaches the page's %s %d percent" % (label, p["ask"], p["target"]))
        s.close()
        return
    if via_buttons:
        pick(s, *pair)
    else:
        type_box(s, txt)
    check(shown(s)["pressed"] == pressed(*pair), "%s: the sim shows %s" % (label, txt))
    _, fb = s.submit()
    check(fb is not None and fb[0] == fb[1] > 0, "%s: %r for %s %d percent scored full marks (app says %s)" % (label, box(s), p["ask"], p["target"], fb))
    check(not s.errs, "%s: no browser errors: %s" % (label, s.errs))
    s.close()


def scenario_alternatives(browser):
    """scenario 2: every other valid way to answer scores: reversed order, compact X, a different cross"""
    def reversed_(p):
        i, j = p["pairs"][0]
        a, b = (j, i) if i != j else (i, j)
        return cross(p["L"], a, b), False, (a, b)
    alternative(browser, "reversed parent order", reversed_)

    def compact(p):
        i, j = p["pairs"][-1]
        return cross(p["L"], i, j, "X"), False, (i, j)
    alternative(browser, "no spaces, capital X", compact)

    def heterozygote_flipped(p):
        i, j = next((i, j) for i, j in p["pairs"] if 1 in (i, j))
        txt = cross(p["L"], i, j).replace(p["L"] + p["L"].lower(), p["L"].lower() + p["L"])
        return txt, False, (i, j)
    alternative(browser, "tT spelling of the heterozygote", heterozygote_flipped, want=lambda p: any(1 in ij for ij in p["pairs"]))

    def other_cross(p):
        firsts = p["unordered"]
        i, j = firsts[-1]
        return cross(p["L"], j, i), True, (j, i)
    alternative(browser, "a different cross with the same percentage, picked with the buttons", other_cross, want=lambda p: len(p["unordered"]) > 1)


def scenario_junk(browser):
    """scenario 3: junk and near misses score 0 through Submit"""
    s, p = open_problem(browser)
    L = p["L"]
    i, j = p["pairs"][0]
    other = "R" if L != "R" else "T"
    for label, text in (("the right cross with the wrong allele letter", cross(other, i, j)),
                        ("a three-letter genotype", geno(L, i) + L.lower() + " x " + geno(L, j)),
                        ("the word wrong", "wrong")):
        type_box(s, text)
        _, fb = s.submit()
        check(fb is not None and fb[0] == 0, "%s (%r) scores 0 through the real scorer (app says %s)" % (label, text, fb))
    check(server_record()["score"] == 0.0, "nothing reached the gradebook")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_control_only(browser):
    """scenario 4: genotype buttons only, never typed, never submitted: autosave on unload, then restore"""
    s, p = open_problem(browser)
    L = p["L"]
    s.page.wait_for_timeout(2500)
    check(not s.autosaved(), "opening the question autosaves nothing (restoring is not a false change)")
    i, j = 2, 1
    pick(s, i, j)
    check(box(s) == cross(L, i, j), "the buttons wrote %r into the answer box" % cross(L, i, j))
    s.page.wait_for_timeout(1500)
    shot(s.page, "punnett_4_buttons.png")
    n = len(s.calls)
    s.page.reload()  # the app flushes queued answers with sendBeacon as the page unloads
    s.page.wait_for_load_state("networkidle")
    check(any("autosave" in c for c in s.calls[n:]), "the app flushed the button-only change to assess2/autosave.php on unload (%s)" % s.calls[n:])
    s.reopen(READY)
    check(box(s) == cross(L, i, j), "the unsubmitted cross came back after a reload (%r)" % box(s))
    st, exp = shown(s), square(L, i, j, p["dom"], p["rec"])
    check(st["pressed"] == pressed(i, j) and st["cells"] == exp["cells"] and st["pct"] == exp["pct"], "and the buttons, square and percentages reopened at that cross")
    rec = server_record()
    check(cross(L, i, j) in rec["raw"] and rec["autosave"], "the server's own record holds the cross the student never submitted")
    check(rec["score"] == 0.0 and "Score on last try" not in s.page.locator("body").inner_text() and s.page.locator(".scoreresult").count() == 0, "nothing was scored: autosave is not a submission")
    s.page.wait_for_timeout(1500)
    n = len(s.calls)
    s.page.reload()
    s.page.wait_for_load_state("networkidle")
    check(not any("autosave" in c for c in s.calls[n:]), "restoring fired no change: reloading an untouched reopened question autosaves nothing (%s)" % s.calls[n:])
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


def scenario_layout(browser):
    """scenario 5: all nine ordered parent pairs at 320 pixels wide: correct square, nothing overflows or clips"""
    s, p = open_problem(browser)
    L = p["L"]
    s.page.set_viewport_size({"width": 320, "height": 900})
    s.page.wait_for_timeout(300)
    bad_fit, bad_square = [], []
    for i in range(3):
        for j in range(3):
            pick(s, i, j)
            st, exp = shown(s), square(L, i, j, p["dom"], p["rec"])
            if not all(st[k] == exp[k] for k in ("left", "top", "cells", "tally", "pct", "names")) or box(s) != cross(L, i, j):
                bad_square.append((cross(L, i, j), st))
            fit = s.page.evaluate(FIT)
            if fit:
                bad_fit.append((cross(L, i, j), fit))
            if i == 1 and j == 1:
                shot(s.page, "punnett_5_narrow.png")
    check(not bad_square, "all nine pairs draw the right gametes, cells, tally and percentages %s" % bad_square[:1])
    check(not bad_fit, "all nine pairs fit inside the sim at 320 px: no overflow, no clipped text %s" % bad_fit[:2])
    s.page.set_viewport_size({"width": 1000, "height": 1300})
    check(not s.page.evaluate(FIT), "and at 1000 px")
    check(not s.errs, "no browser errors: %s" % s.errs)
    s.close()


if __name__ == "__main__":  # the predict-first test imports this module's helpers
    run([scenario_render, scenario_alternatives, scenario_junk, scenario_control_only, scenario_layout])
