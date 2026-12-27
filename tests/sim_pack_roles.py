"""Checks the starter pack the way people meet it: imported by an administrator, found and used by a teacher, and played by a
student. Started by sim_pack_roles.sh, which builds the stack and sets the PROJV_* environment.

  1. administrator: imports docs/sim-starter-pack.imas through admin/importlib.php (what the pilot did); skipped when
     PROJV_ADMINPW is not set, for a site that already has the pack (tests/pilot_roles.sh)
  2. teacher (rights 40, a different account, never given the pack directly):
       - opens the question library picker and sees the pack, with the right counts per subject
       - for each sim: creates a hidden draft assessment in the browser, opens the picker, browses the subject library,
         finds the question by its title, checks it, presses "Add N questions", and sees it listed in the assessment
       - makes one more assessment from the whole pack (every question of the pack in one go)
       - previews every question with the teacher's own Preview page
  3. student (rights 10, enrolled in the teacher's course):
       - plays each sim's assessment with that sim's own live test (tests/<sim>_live.py), unchanged, against the question
         the teacher added from the imported library, not the doc's sample copy
       - opens the all-in-one assessment and visits every question
The assessments are made available with one SQL update (the date window); everything else is what the teacher's browser
session produced.
"""
import json
import os
import re
import subprocess
import sys
import zlib

from playwright.sync_api import sync_playwright

BASE = os.environ["PROJV_BASE"]
ADMINPW = os.environ.get("PROJV_ADMINPW", "")  # empty: the pack is already on the site, so step 1 is skipped (pilot_roles.sh)
ROLEPW = os.environ["PROJV_ROLEPW"]
DB = os.environ["PROJV_DB"]
APP = os.environ["PROJV_APP"]
PACK = os.environ.get("PROJV_PACK", "")
ROOT = os.environ["PROJV_ROOT"]
IDS = json.loads(os.environ["PROJV_IDS"])
CTR = os.environ.get("DOCKER", "podman")
CID = IDS["cid"]
ONLY = os.environ.get("PROJV_ONLY", "").split()
SHOTS = os.environ.get("PROJV_SHOTS")
failures = 0

# sim -> (subject library, title the pack gives the question)
SUBJECT = {"projectile": "Physics", "freefall": "Physics", "incline": "Physics", "spring": "Physics", "pendulum": "Physics",
           "circuit": "Physics", "titration": "Chemistry", "punnett": "Biology"}
ADD_PICKED = re.compile(r"^Add (1 question|\d+ questions)$")  # the picker's button, once something is ticked
PARENT = "Interactive sims starter pack"
# the pack's questions: each sim's sample question, then the predict-first variant of each sim whose doc has one (<sim>:predict)
KEYS = sorted(SUBJECT) + [x + ":predict" for x in sorted(SUBJECT)
                          if "```predict-control\n" in open(os.path.join(ROOT, "docs", x + "-sim.md")).read()]
COUNTS = {sub: sum(1 for k in KEYS if SUBJECT[k.split(":")[0]] == sub) for sub in ("Physics", "Chemistry", "Biology")}


def check(cond, msg):
    global failures
    print(("ok:   " if cond else "FAIL: ") + msg, flush=True)
    if not cond:
        failures += 1
    return bool(cond)


def sql(q):
    return subprocess.run([CTR, "exec", DB, "sh", "-c",
                           'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Nse "%s"' % q],
                          capture_output=True, text=True, check=True).stdout.strip()


def login(page, user, pw):
    page.goto(BASE + "/index.php")
    page.fill("input[name=username]", user)
    page.fill("input[name=password]", pw)
    page.locator("form").first.evaluate("f => f.submit()")
    # wait for the sign-in form to go, not for the network to settle (a redirect can land after networkidle under load)
    page.wait_for_selector("input[name=password]", state="detached", timeout=30000)
    page.wait_for_load_state("networkidle")


def new_page(browser, errs, user, pw, width=1200, height=1300):
    page = browser.new_page(viewport={"width": width, "height": height})
    page.on("pageerror", lambda e: errs.append("pageerror: " + str(e)))
    page.on("console", lambda m: errs.append("console: " + m.text[:200]) if m.type == "error" else None)
    login(page, user, pw)
    return page


def shot(page, name):
    if SHOTS:
        page.screenshot(path=os.path.join(SHOTS, name), full_page=True)


def import_pack(browser):
    errs = []
    page = new_page(browser, errs, "pilotadmin", ADMINPW)
    page.goto(BASE + "/admin/importlib.php")
    page.set_input_files("input[name=userfile]", PACK)
    page.locator("input[type=submit]").first.click()
    page.wait_for_load_state("networkidle")
    check("Select Libraries to import" in page.locator("body").inner_text(), "administrator: the importer read the pack")
    page.locator("input[name=process]").click()
    page.wait_for_load_state("networkidle")
    body = page.locator("body").inner_text()
    check("Import Successful" in body and "New Libraries: 4" in body and ("New Questions: %d" % len(KEYS)) in body,
          "administrator: imported 4 libraries and %d questions" % len(KEYS))
    check(not errs, "administrator: no browser errors %s" % errs)
    page.close()


def open_picker(page, aid):
    """The teacher's Add/Remove Questions page for an assessment, with the library picker open (its own iframe)."""
    page.goto("%s/course/addquestions2.php?cid=%d&aid=%d" % (BASE, CID, aid))
    page.wait_for_load_state("networkidle")
    page.locator("button", has_text="Change source").click()
    fr = page.frame_locator("iframe[src*=libtree3]")
    fr.locator("li[data-id=lib0]").wait_for(timeout=15000)
    return fr


def new_draft(page, name):
    """Name a new assignment and go on to its questions; it stays hidden until assigned. Returns the new assessment's id."""
    page.goto("%s/course/addassessment2.php?cid=%d" % (BASE, CID))
    page.wait_for_load_state("networkidle")
    page.fill("input[name=name]", name)
    page.get_by_role("button", name="Next: pick questions").click()
    page.wait_for_url(re.compile(r"addquestions2\.php\?cid=\d+&aid=\d+"), timeout=30000)
    page.wait_for_load_state("networkidle")
    return int(re.search(r"aid=(\d+)", page.url).group(1))


def choose_libs(page, fr, names):
    """In the picker: tick exactly the named subject libraries, whatever was ticked on opening, press Use Libraries."""
    pack = fr.locator(".tree-label", has_text=PARENT).first.locator("xpath=ancestor::li[1]")
    if pack.get_attribute("aria-expanded") != "true":
        pack.locator(".tree-expander").first.click()
    wanted = {fr.locator("li[data-id=lib0]"): False, pack: False}
    for n in COUNTS:
        label = fr.locator(".tree-label", has_text=re.compile("^" + n + "$"))
        wanted[label.locator("xpath=ancestor::li[1]")] = n in names
    for item, want in wanted.items():
        own = item.locator("xpath=./div//input[@type='checkbox']")  # not a child library's box
        if own.count() and own.is_checked() != want:
            item.locator("xpath=./div//span[contains(@class,'tree-label')]").click()
    page.locator("#GB_footer").get_by_role("button", name="Use Libraries").click()
    page.wait_for_selector("input[name='nchecked[]']", timeout=15000)
    page.wait_for_timeout(1000)


def teacher_part(browser, sims):
    errs = []
    page = new_page(browser, errs, "projteach", ROLEPW)

    print("\n== teacher: the library picker offers the pack")
    aid0 = new_draft(page, "Library check")
    fr = open_picker(page, aid0)
    fr.locator(".tree-label", has_text=PARENT).first.wait_for(timeout=15000)
    tree = json.loads(re.search(r"var treedata = (\[.*?\]);", fr.locator("body").inner_html(), re.S).group(1)
                      .replace("&lt;", "<").replace("&gt;", ">").replace("&amp;", "&"))
    top = [t for t in tree if t["label"] == PARENT]
    check(len(top) == 1 and top[0]["userights"] == 8, "the pack is offered as one library, open to all (%s)" % [t["label"] for t in tree])
    kids = {k["label"]: k["count"] for k in (top[0].get("children", []) if top else [])}
    check(kids == COUNTS, "its subject libraries hold the right number of questions: %s" % kids)
    shot(page, "teacher-picker.png")
    page.locator("#GB_footer").get_by_role("button", name="Close").click()

    print("\n== teacher: one assessment per sim, built from the imported library")
    made = {}
    for sim in sims:  # sim is a question key here: a sim name, or <sim>:predict
        subject = SUBJECT[sim.split(":")[0]]
        title = QTITLE[sim]
        aid = new_draft(page, "Sim check: " + sim)
        fr = open_picker(page, aid)
        choose_libs(page, fr, [subject])
        row = page.locator("tr", has_text=title)
        if not check(row.count() == 1, "%s: found %r in the %s library listing" % (sim, title, subject)):
            continue
        check(page.locator("tr", has_text="Interactive sims starter pack > " + subject).count() >= 1, "%s: listed under %s > %s" % (sim, PARENT, subject))
        row.locator("input[type=checkbox]").check()
        page.get_by_role("button", name=ADD_PICKED).click()
        page.wait_for_timeout(2500)
        page.wait_for_load_state("networkidle")
        added = sql("SELECT q.questionsetid FROM imas_questions q WHERE q.assessmentid=%d" % aid).split()
        want = [QSID[sim]]
        check(len(added) == 1 and added == want, "%s: the assessment holds exactly that question (set ids %s, expected %s)" % (sim, added, want))
        in_list = page.locator("body").inner_text()
        check(title in in_list, "%s: the question shows in the teacher's list of questions in the assessment" % sim)
        made[sim] = aid
        shot(page, "teacher-added-%s.png" % sim)

    print("\n== teacher: the whole pack in one assessment")
    aid_all = new_draft(page, "Whole pack")
    fr = open_picker(page, aid_all)
    choose_libs(page, fr, ["Physics", "Chemistry", "Biology"])
    boxes = page.locator("input[name='nchecked[]']")
    check(boxes.count() == len(KEYS), "all %d questions are listed (%d)" % (len(KEYS), boxes.count()))
    for i in range(boxes.count()):
        boxes.nth(i).check()
    page.get_by_role("button", name=ADD_PICKED).click()
    page.wait_for_timeout(3000)
    page.wait_for_load_state("networkidle")
    n_all = int(sql("SELECT COUNT(*) FROM imas_questions WHERE assessmentid=%d" % aid_all))
    check(n_all == len(KEYS), "the whole-pack assessment holds %d questions (%d)" % (len(KEYS), n_all))
    shot(page, "teacher-whole-pack.png")

    print("\n== teacher: Preview of every question")
    for sim in sims:
        qs = QSID[sim]
        perr = []
        pg = browser.new_page(viewport={"width": 1100, "height": 1000})
        pg.on("pageerror", lambda e: perr.append(str(e)))
        pg.on("console", lambda m: perr.append(m.text[:150]) if m.type == "error" else None)
        login(pg, "projteach", ROLEPW)
        pg.goto("%s/course/testquestion2.php?cid=%d&qsetid=%s" % (BASE, CID, qs))
        pg.wait_for_load_state("networkidle")
        pg.wait_for_timeout(2000)
        body = pg.locator("body").inner_text()
        check(not perr and len(body) > 200 and pg.locator("input[type=text], input[type=number], input:not([type])").count() >= 1
              and "Caught error" not in body, "%s: the teacher's Preview shows the question and its answer box with no errors %s" % (sim, perr[:2]))
        pg.close()

    check(not errs, "teacher: no browser errors in the library, picker and add pages %s" % errs[:3])
    page.close()
    return made, aid_all


def publish(aids):
    """The one thing not done in the browser: open the date window so the student can reach the draft assessments."""
    for aid in aids:
        sql("UPDATE imas_assessments SET avail=1, startdate=UNIX_TIMESTAMP()-86400, enddate=UNIX_TIMESTAMP()+604800, "
            "reviewdate=2000000000 WHERE id=%d" % aid)


def student_sim(sim, aid):
    ids = json.dumps({"cid": CID, "aid": aid, "stuid": IDS["stuid"]})
    env = dict(os.environ, PROJV_BASE=BASE, PROJV_STUPW=ROLEPW, PROJV_DB=DB, PROJV_APP=APP, PROJV_IDS=ids)
    name, _, variant = sim.partition(":")
    script = os.path.join(ROOT, "tests", name + ("_predict_live.py" if variant else "_live.py"))
    res = subprocess.run([sys.executable, script], env=env, capture_output=True, text=True)
    out = res.stdout.splitlines()
    ok = sum(1 for l in out if l.startswith("ok:"))
    bad = [l for l in out if l.startswith("FAIL")]
    check(res.returncode == 0 and ok > 0 and not bad, "%s: the sim's live test passes as the student, %d checks (exit %d, %d failed)" % (sim, ok, res.returncode, len(bad)))
    for l in bad[:6]:
        print("      " + l)
    if res.returncode != 0 and not bad:
        print("      " + (res.stderr.strip().splitlines() or ["(no output)"])[-1])


def student_all(browser, aid):
    errs = []
    page = new_page(browser, errs, "projstu", ROLEPW)
    page.goto("%s/assess2/?cid=%d&aid=%d" % (BASE, CID, aid))
    btn = page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)( quiz| homework)?\s*$")).first
    btn.wait_for(state="visible", timeout=30000)
    btn.click()
    page.wait_for_selector("input[name^=qn], input[id^=qn]", state="attached", timeout=30000)
    page.wait_for_timeout(1500)
    seen, texts = set(), set()
    for n in range(1, len(KEYS) + 1):
        # a student moves between questions with the Next button; the questions are numbered from 1
        page.wait_for_url(re.compile(r"#/skip/%d$" % n), timeout=15000)
        page.wait_for_selector("input[name^=qn], input[id^=qn]", state="attached", timeout=15000)
        page.wait_for_timeout(1200)
        body = page.locator("body").inner_text()
        if page.locator("input[name^=qn], input[id^=qn]").count() >= 1 and "Caught error" not in body:
            seen.add(n)
            texts.add(body)
        if n < len(KEYS):
            page.locator("button, a", has_text=re.compile(r"^\s*Next\s*$")).first.click()
    check(len(seen) == len(KEYS), "the student steps through all %d questions of the whole-pack assessment with Next, each with its answer box (%d)" % (len(KEYS), len(seen)))
    check(len(texts) == len(KEYS), "each step showed a different question (%d distinct pages of %d)" % (len(texts), len(KEYS)))
    check(not errs, "student: no browser errors across the whole-pack assessment %s" % errs[:3])
    shot(page, "student-whole-pack.png")
    page.close()


QTITLE = {}
QSID = {}

if __name__ == "__main__":
    sims = [k for k in KEYS if not ONLY or k.split(":")[0] in ONLY]
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        if ADMINPW:
            print("== administrator: import the pack")
            import_pack(browser)
        else:
            print("== administrator: import skipped (no PROJV_ADMINPW; the pack is already on this site)")
        for s in KEYS:
            uid = 9000000000000000 + zlib.crc32(("q:" + s).encode())
            QSID[s] = sql("SELECT id FROM imas_questionset WHERE uniqueid=%d" % uid)
            QTITLE[s] = sql("SELECT description FROM imas_questionset WHERE uniqueid=%d" % uid)
        check(all(QTITLE.values()), "every sim's question is in the database after the import")
        made, aid_all = teacher_part(browser, sims)
        publish(list(made.values()) + [aid_all])
        print("\n== student: each sim's own live test, against the teacher-added question")
        for sim in sims:
            if sim in made:
                print("-- " + sim, flush=True)
                student_sim(sim, made[sim])
        print("\n== student: the whole pack in one assessment")
        student_all(browser, aid_all)
        browser.close()
    print("\n%s" % ("%d FAILED" % failures if failures else "All passed"))
    sys.exit(1 if failures else 0)
