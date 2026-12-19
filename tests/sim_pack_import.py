"""Imports docs/sim-starter-pack.imas through the app's own importer, as the administrator, and checks what it stored.
Started by sim_pack.sh, which builds the stack and sets the PROJV_* environment.

  1. import it: 4 new libraries, one new question and library item per sample question and per predict-first variant
     (docs/<sim>-sim.md), nothing updated
  2. import it again with the default "update if not edited locally": nothing new, nothing updated
  3. every stored question equals its doc (control, qtext, type), is public (use rights 2) and sits in its subject library
  4. each stored question renders from its database row through the real question engine, with its sim script deferred
"""
import json
import os
import re
import subprocess
import sys
import zlib

from playwright.sync_api import sync_playwright

BASE = os.environ["PROJV_BASE"]
PW = os.environ["PROJV_ADMINPW"]
APP = os.environ["PROJV_APP"]
PACK = os.environ["PROJV_PACK"]
ROOT = os.environ["PROJV_ROOT"]
CTR = os.environ.get("CTR", "podman")
failures = 0

SUBJECTS = {"projectile": "Physics", "freefall": "Physics", "incline": "Physics", "spring": "Physics", "pendulum": "Physics",
            "circuit": "Physics", "titration": "Chemistry", "punnett": "Biology"}
PARENT = "Interactive sims starter pack"


def check(cond, msg):
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg, flush=True)
    if not cond:
        failures += 1
    return bool(cond)


def norm(s):
    """What the importer does to a value: every line right-trimmed, the whole right-trimmed."""
    return "\n".join(l.rstrip() for l in re.split(r"\r\n|\r|\n", s)).rstrip()


def doc_blocks(key):
    """The control, text and type of a question in its doc. A key is a sim name (its sample question) or <sim>:predict (its
    predict-first variant, whose fences are ```predict-control and so on)."""
    sim, _, variant = key.partition(":")
    pre = "predict-" if variant == "predict" else ""
    doc = open(os.path.join(ROOT, "docs", sim + "-sim.md")).read()
    c = re.search(r"```" + pre + r"control\n(.*?)```", doc, re.S).group(1)
    q = re.search(r"```" + pre + r"qtext\n(.*?)```", doc, re.S).group(1)
    t = re.search(r"```" + pre + r"qtype\n(.*?)```", doc, re.S)
    return norm(c), norm(q), (t.group(1).strip() if t else ("multipart" if pre else "string"))


def has_predict(sim):
    return "```predict-control\n" in open(os.path.join(ROOT, "docs", sim + "-sim.md")).read()


def do_import(page, label, pack=None):
    page.goto(BASE + "/admin/importlib.php")
    page.set_input_files("input[name=userfile]", pack or PACK)
    page.locator("input[type=submit]").first.click()
    page.wait_for_load_state("networkidle")
    body = page.locator("body").inner_text()
    if not check("Select Libraries to import" in body, label + ": the importer read the file and offers the libraries"):
        print(body[:600])
        return None
    check(page.locator("input[name='libs[]']:checked").count() == 4, label + ": all 4 libraries are offered and selected")
    page.locator("input[name=process]").click()
    page.wait_for_load_state("networkidle")
    body = page.locator("body").inner_text()
    check("Import Successful" in body, label + ": the importer reports success")
    counts = {}
    for key in ("New Libraries", "New Questions", "Updated Libraries", "Updated Questions", "New Library items"):
        m = re.search(re.escape(key) + r":\s*(\d+)", body)
        counts[key] = int(m.group(1)) if m else None
    print("   " + label + ": " + ", ".join("%s %s" % (k, v) for k, v in counts.items()))
    return counts


sims = sorted(f[:-len("-sim.md")] for f in os.listdir(os.path.join(ROOT, "docs")) if f.endswith("-sim.md"))
check(sorted(SUBJECTS) == sims, "the test knows every sim that has a doc: %s" % ", ".join(sims))
keys = sims + [x + ":predict" for x in sims if has_predict(x)]  # the questions the pack should hold: samples, then predict-first variants
check(True, "the pack should hold %d questions: %d samples and %d predict-first variants" % (len(keys), len(sims), len(keys) - len(sims)))

with sync_playwright() as pw:
    browser = pw.chromium.launch()
    page = browser.new_page(viewport={"width": 1000, "height": 1000})
    errs = []
    page.on("pageerror", lambda e: errs.append(str(e)))
    page.goto(BASE + "/index.php")
    page.fill("input[name=username]", "pilotadmin")
    page.fill("input[name=password]", PW)
    page.locator("form").first.evaluate("f => f.submit()")
    try:
        page.wait_for_selector("input[name=password]", state="detached", timeout=30000)
    except Exception:
        raise RuntimeError("administrator login failed")
    page.wait_for_load_state("networkidle")

    print("\n== import 1: into an empty question set")
    c1 = do_import(page, "first import")
    if c1:
        check(c1["New Libraries"] == 4 and c1["New Questions"] == len(keys) and c1["New Library items"] == len(keys),
              "first import: 4 new libraries, %d new questions, %d new library items" % (len(keys), len(keys)))
        check(c1["Updated Libraries"] == 0 and c1["Updated Questions"] == 0, "first import: nothing updated")

    print("\n== import 2: the same file again (update if not edited locally)")
    c2 = do_import(page, "second import")
    if c2:
        check(c2["New Libraries"] == 0 and c2["New Questions"] == 0 and c2["New Library items"] == 0, "second import: no duplicates (0 new libraries, 0 new questions, 0 new items)")
        check(c2["Updated Libraries"] == 0 and c2["Updated Questions"] == 0, "second import: nothing updated, because nothing changed")

    print("\n== import 3: an improved question with a newer timestamp updates in place, without duplicating")
    import tempfile
    txt = open(PACK).read()
    uq = str(9000000000000000 + zlib.crc32(b"q:projectile"))
    pat = re.compile(r"(UQID\n" + uq + r"\n\nLASTMOD\n)(\d+)(\n\nDESCRIPTION\n)([^\n]*)(\n)")
    m = pat.search(txt)
    if check(m is not None, "found the projectile question in the pack to edit"):
        edited = pat.sub(lambda mm: mm.group(1) + "4102444800" + mm.group(3) + "Projectile launcher (edited by the test)" + mm.group(5), txt, count=1)
        tmp = os.path.join(tempfile.mkdtemp(), "edited.imas")
        open(tmp, "w").write(edited)
        c3 = do_import(page, "third import", tmp)
        if c3:
            check(c3["Updated Questions"] == 1 and c3["New Questions"] == 0 and c3["New Libraries"] == 0,
                  "third import: exactly 1 question updated, none duplicated (updated %s, new %s)" % (c3["Updated Questions"], c3["New Questions"]))
    check(not errs, "no browser errors during the imports: %s" % errs)
    browser.close()

print("\n== what the importer stored, and a render of each question from its database row")
subprocess.run([CTR, "cp", os.path.join(ROOT, "tests", "sim_engine.php"), APP + ":/var/www/html/tests/sim_engine.php"], check=True)
subprocess.run([CTR, "cp", os.path.join(ROOT, "tests", "sim_pack_check.php"), APP + ":/var/www/html/tests/sim_pack_check.php"], check=True)
res = subprocess.run([CTR, "exec", "--user", "www-data", APP, "php", "tests/sim_pack_check.php"] + keys, capture_output=True, text=True)
if res.returncode != 0:
    print(res.stdout[-800:], res.stderr[-800:])
rows = [json.loads(l) for l in res.stdout.splitlines() if l.startswith("{")]
libs = next((r["libraries"] for r in rows if "libraries" in r), [])
by_id = {l["id"]: l for l in libs}
parent = [l for l in libs if l["name"] == PARENT]
check(len(libs) == 4 and len(parent) == 1 and str(parent[0]["parent"]) == "0",
      "4 libraries stored, one top-level named %r: %s" % (PARENT, [l["name"] for l in libs]))
kids = {l["name"]: l for l in libs if parent and l["parent"] == parent[0]["id"]}
check(sorted(kids) == ["Biology", "Chemistry", "Physics"], "the subject libraries sit under it: %s" % sorted(kids))
check(all(str(l["userights"]) == "8" and str(l["deleted"]) == "0" for l in libs), "every library is open to all (use rights 8) and not deleted")

proj = next((r for r in rows if r.get("sim") == "projectile" and "row" in r), None)
check(proj is not None and proj["row"]["description"] == "Projectile launcher (edited by the test)",
      "the update changed the existing projectile question in place (description now %r)" % (proj and proj["row"]["description"]))

for s in keys:
    stored = next((r for r in rows if r.get("sim") == s and "row" in r), None)
    if not check(stored is not None, "%s: the question was stored" % s):
        continue
    row = stored["row"]
    control, qtext, qtype = doc_blocks(s)
    check(row["control"] == control, "%s: the stored control code equals the doc's" % s)
    check(row["qtext"] == qtext, "%s: the stored question text equals the doc's" % s)
    check(row["qtype"] == qtype, "%s: the stored type is %s" % (s, qtype))
    check(str(row["userights"]) == "2" and str(row["deleted"]) == "0" and row["author"] == "MyOpenSTEM",
          "%s: public to use, not deleted, author MyOpenSTEM (%s, %s)" % (s, row["userights"], row["author"]))
    sub = SUBJECTS[s.split(":")[0]]
    check(stored["libs"] == [sub], "%s: filed in the %s library (%s)" % (s, sub, stored["libs"]))
    renders = [r for r in rows if r.get("sim") == s and "seed" in r]
    check(len(renders) == 3 and all(not r["errors"] and r["scripts"] == 1 and r["deferred"] and r["box"] for r in renders),
          "%s: renders from the database row on 3 seeds with no errors, one deferred script and an answer box" % s)

noise = next((r["noise"] for r in rows if "noise" in r), None)
check(noise is not None and not re.search(r"Caught error|Warning|Notice|Deprecated", noise), "the engine reported no errors, warnings or notices" + ("" if not noise else ": " + noise[:200]))

print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
sys.exit(1 if failures else 0)
