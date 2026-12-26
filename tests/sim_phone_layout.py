"""Layout check of a sim at a phone-sized window, as a student in the real assess2 client. Run it through the live harness
for a sim, in any browser and window size the harness can drive (see tests/sim_live_lib.py):

  SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 SIM=circuit sh tests/sim_live.sh
  SIM_VARIANT=predict SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 SIM=circuit sh tests/sim_live.sh   (the predict-first variant)
  PROJV_BROWSER=firefox PROJV_BROWSER_PATH=... PROJV_VIEWPORT=320x640 SIM_LIVE_SCRIPT=... SIM=titration sh tests/sim_live.sh

What it asserts, from the rendered page (not from the sim's source):
  - the sim draws, and the question's answer box is on the page
  - the sim's own box does not stick out past either edge of the window
  - no control in the sim (button, slider, select, field) sticks out past an edge, unless a scrolling container holds it
  - the page as a whole does not scroll sideways, and if it does, whether the sim is what causes it
Two more scenarios, each on a fresh attempt (the status line is still empty, which is when a box that reserved too little grows),
check that the Submit button does not move by itself. One uses each control of the sim (up to 14) and requires the button to be
where it was 150 ms after, 2 s later. The other types three values into the answer box and requires the button not to move
when the box loses focus, which is what the first press on Submit does to it.
It also reports, without failing, controls smaller than 24 by 24 CSS pixels (WCAG 2.2 target size, minimum), because a slider's
box can be short while its thumb is bigger; read those notes, they are not a verdict.
"""
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import BROWSER, VIEWPORT, Student, check, fresh_attempt, run, shot  # noqa: E402

SIM = os.environ.get("SIM", "")
# SIM_VARIANT=predict checks the predict-first variant (docs/sim-authoring.md): part 1's box is #qn1000, the sim's is #qn1001
SIMBOX = "#qn1001" if os.environ.get("SIM_VARIANT") == "predict" else "#qn0"
ROOTS = {"projectile": ".projsim", "freefall": ".freefallsim", "incline": ".inclinesim", "spring": ".springsim",
         "pendulum": ".pendsim", "circuit": ".circsim", "titration": ".titsim", "punnett": ".punnettsim"}
READY = {"punnett": ".punnettsim [data-role=square]"}

PROBE = """
(rootSel) => {
  const vw = window.innerWidth, root = document.querySelector(rootSel);
  const box = el => { const r = el.getBoundingClientRect(); return {l: r.left, r: r.right, w: r.width, h: r.height}; };
  const visible = el => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el);
    return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
  const scrolled = el => { for (let p = el.parentElement; p && p !== root.parentElement; p = p.parentElement) {
    const ox = getComputedStyle(p).overflowX; if ((ox === 'auto' || ox === 'scroll' || ox === 'hidden') && p.scrollWidth > p.clientWidth) return true; } return false; };
  const out = {vw: vw, docOverflow: document.documentElement.scrollWidth - vw, root: box(root), outside: [], small: [], controls: 0};
  const sel = 'button, input:not([type=hidden]), select, textarea, [role=button], [role=slider], a[href]';
  root.querySelectorAll(sel).forEach(el => {
    if (!visible(el)) return;
    out.controls++;
    const b = box(el), name = (el.getAttribute('aria-label') || el.innerText || el.name || el.type || el.tagName).trim().slice(0, 28);
    if ((b.r > vw + 1 || b.l < -1) && !scrolled(el)) out.outside.push(name + ' ' + Math.round(b.l) + '..' + Math.round(b.r));
    if (b.w < 24 || b.h < 24) out.small.push(el.tagName.toLowerCase() + (el.type ? '[' + el.type + ']' : '') + ' "' + name + '" ' + Math.round(b.w) + 'x' + Math.round(b.h));
  });
  // does the page scroll sideways because of the sim? Look for the widest thing outside the window that is not in the sim
  out.wide = [];
  if (out.docOverflow > 1) document.querySelectorAll('body *').forEach(el => { const b = box(el);
    if (b.r > vw + 1 && b.w > 0 && visible(el)) out.wide.push((root.contains(el) ? 'SIM ' : 'page ') + el.tagName.toLowerCase() + '.' + String(el.className).slice(0, 24) + ' to ' + Math.round(b.r)); });
  out.wide = out.wide.slice(0, 6);
  return out;
}
"""


def scenario_layout(browser):
    """A student opens the question at this window size: the sim fits and its controls are reachable"""
    root = ROOTS[SIM]
    fresh_attempt()
    s = Student(browser)
    s.open(READY.get(SIM, root + " canvas"))
    s.page.wait_for_timeout(1500)
    m = s.page.evaluate(PROBE, root)
    print("   %s at %dx%d (window %d wide): sim box %d..%d (%d wide), %d visible controls, page overflow %dpx" % (
        BROWSER, VIEWPORT["width"], VIEWPORT["height"], m["vw"], m["root"]["l"], m["root"]["r"], m["root"]["w"], m["controls"], m["docOverflow"]))
    check(s.page.locator(SIMBOX).count() == 1, "the sim's answer box is on the page (%s)" % SIMBOX)
    check(m["root"]["r"] <= m["vw"] + 1 and m["root"]["l"] >= -1, "the sim's box fits inside the window (%d..%d of %d)" % (m["root"]["l"], m["root"]["r"], m["vw"]))
    check(m["controls"] >= 1, "the sim has visible controls (%d)" % m["controls"])
    check(not m["outside"], "no control sticks out past a window edge: %s" % m["outside"])
    sim_caused = [w for w in m["wide"] if w.startswith("SIM")]
    check(m["docOverflow"] <= 1 or not sim_caused,
          "the page does not scroll sideways because of the sim (page overflow %dpx; widest: %s)" % (m["docOverflow"], m["wide"]))
    if m["docOverflow"] > 1 and not sim_caused:
        print("note: the page scrolls sideways by %dpx, but not because of the sim: %s" % (m["docOverflow"], m["wide"]))
    for t in m["small"]:
        print("note: control under 24x24 px: " + t)
    check(not s.errs, "no browser errors: %s" % s.errs[:2])
    shot(s.page, "phone_%s_%s_%dx%d.png" % (SIM, BROWSER, VIEWPORT["width"], VIEWPORT["height"]))
    s.close()


def _fresh_attempt(browser):
    """A student's new attempt, with the sim drawn and nothing touched yet: the status line is still empty, which is when a box
    that reserved too little grows. Returns the student, the page and a function giving the Submit button's top in the page."""
    root = ROOTS[SIM]
    fresh_attempt()
    s = Student(browser)
    s.open(READY.get(SIM, root + " canvas"))
    p = s.page
    p.wait_for_timeout(1500)
    btn = p.get_by_role("button", name=re.compile("^(Check answer|Try again)"))
    return s, p, lambda: btn.bounding_box()["y"] + p.evaluate("window.scrollY")


def scenario_stable_after_controls(browser):
    """The Submit button does not move by itself after the student uses a control. A button that moves between the press and
    the release lands the click on the page behind it and submits nothing. This is the case of a sim that writes its sentence a
    moment after the control is used (a timer or an animation ending); the button may move with the control itself, so it
    is read 150 ms after and again 2 s after, and the two must agree."""
    root = ROOTS[SIM]
    s, p, top = _fresh_attempt(browser)
    sel = ", ".join(root + " " + t for t in ("button:not([disabled])", "input[type=range]", "select", "input[type=number]"))
    n = min(p.locator(sel).count(), 14)
    check(n >= 1, "the sim has controls to use (%d)" % n)
    for i in range(n):
        c = p.locator(sel).nth(i)
        if not c.is_visible():
            continue
        name = (c.get_attribute("aria-label") or c.get_attribute("data-role") or c.get_attribute("data-add") or c.inner_text() or c.get_attribute("type") or "control").strip()[:24]
        kind = c.evaluate("e => e.tagName.toLowerCase() + (e.type ? ':' + e.type : '')")
        if kind == "input:range":
            c.evaluate("e => { e.value = String((Number(e.min || 0) + Number(e.max || 100)) / 2); "
                       "e.dispatchEvent(new Event('input', {bubbles: true})); e.dispatchEvent(new Event('change', {bubbles: true})); }")
        elif kind == "select:select-one":
            c.select_option(index=1 if c.locator("option").count() > 1 else 0)
        elif kind == "input:number":
            c.fill("1")
        else:
            c.click()
        p.wait_for_timeout(150)
        early = top()
        p.wait_for_timeout(2000)  # past the longest animation any sim has (the spring's bounce is 1.4 s)
        late = top()
        check(abs(late - early) <= 1, "%s '%s': the Submit button did not move after the control was used (%.1f -> %.1f px)" % (kind, name, early, late))
    check(not s.errs, "no browser errors: %s" % s.errs[:2])
    s.close()


def scenario_stable_after_blur(browser):
    """The Submit button does not move when the answer box loses focus. Pressing Submit first takes the focus from the box, which
    fires 'change', and a sim that answers with a sentence then must not move the button under the finger."""
    s, p, top = _fresh_attempt(browser)
    box = p.locator(SIMBOX)
    if box.count() and box.is_visible():
        # A few values of different lengths, because a sentence that quotes the value wraps to a second row only for the longer
        # ones; each value differs from the one before, so that leaving the box fires 'change'.
        for val in ("1", "12.5", "37.25"):
            box.click()
            box.fill(val)
            box.dispatch_event("input")
            p.wait_for_timeout(300)
            before = top()
            box.evaluate("e => e.blur()")
            p.wait_for_timeout(1500)
            check(abs(top() - before) <= 1, "typed %s: the Submit button did not move when the answer box lost focus (%.1f -> %.1f px)" % (val, before, top()))
            p.wait_for_timeout(1500)  # a sim that answers after an animation has finished it before the next value
    else:
        print("note: the answer box is not visible in this sim, so the blur case was not run")
    check(not s.errs, "no browser errors: %s" % s.errs[:2])
    s.close()


run([scenario_layout, scenario_stable_after_controls, scenario_stable_after_blur])
