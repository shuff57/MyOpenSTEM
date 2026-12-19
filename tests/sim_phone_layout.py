"""Layout check of a sim at a phone-sized window, as a student in the real assess2 client. Run it through the live harness
for a sim, in any browser and window size the harness can drive (see tests/sim_live_lib.py):

  SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 SIM=circuit sh tests/sim_live.sh
  PROJV_BROWSER=firefox PROJV_BROWSER_PATH=... PROJV_VIEWPORT=320x640 SIM_LIVE_SCRIPT=... SIM=titration sh tests/sim_live.sh

What it asserts, from the rendered page (not from the sim's source):
  - the sim draws, and the question's answer box is on the page
  - the sim's own box does not stick out past either edge of the window
  - no control in the sim (button, slider, select, field) sticks out past an edge, unless a scrolling container holds it
  - the page as a whole does not scroll sideways, and if it does, whether the sim is what causes it
It also reports, without failing, controls smaller than 24 by 24 CSS pixels (WCAG 2.2 target size, minimum), because a slider's
box can be short while its thumb is bigger; read those notes, they are not a verdict.
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_live_lib import BROWSER, VIEWPORT, Student, check, fresh_attempt, run, shot  # noqa: E402

SIM = os.environ.get("SIM", "")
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
    check(s.page.locator("#qn0").count() == 1, "the answer box is on the page")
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


run([scenario_layout])
