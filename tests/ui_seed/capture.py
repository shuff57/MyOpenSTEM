"""Screenshots of every scene the UX council and the blind comparison look at, from the seeded `moui` stack.

    sh tests/ui_seed/reset.sh && python3 tests/ui_seed/capture.py OUTDIR [SCENE_PREFIX ...]

Writes OUTDIR/<scene>-d.png (1280x800) and, for phone scenes, OUTDIR/<scene>-p.png (390x844). Pictures hold the whole
scrolled page, cut off at 2200 (desktop) or 2600 (phone) pixels. A scene that fails is reported and leaves no picture;
the run exits 1. Restore the snapshot before a run; scenes that change data
restore it again themselves, and the run ends on a restored snapshot.
"""
import os
import re
import subprocess
import sys

from PIL import Image
from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8276"
PW = open(os.path.expanduser("~/.cache/moui/seedpw")).read().strip()
SIZES = {"d": (1280, 800, 2200), "p": (390, 844, 2600)}
BUTTON = re.compile(r"^\s*(Start|Resume|Continue)( assignment)?\s*$")


def go(page, path):
    response = page.goto(BASE + path)
    if response is not None and response.status >= 400:
        raise RuntimeError("%s answered %d" % (path, response.status))
    page.wait_for_load_state("networkidle")


def sign_in(page, user, password=PW):
    go(page, "/index.php")
    page.fill("input[name=username]", user)
    page.fill("input[name=password]", password)
    page.locator("input[name=password]").press("Enter")
    if password == PW:  # a picture of the sign-in page must not pass for a signed-in one
        page.wait_for_selector("input[name=password]", state="detached")
    page.wait_for_load_state("networkidle")


def settle(page):
    page.evaluate("document.activeElement && document.activeElement.blur()")
    page.wait_for_timeout(800)


def start(page, aid):
    """Open an assignment at its first question."""
    go(page, "/assess2/?cid=1&aid=%d" % aid)
    button = page.locator("button", has_text=BUTTON)
    if button.count():
        button.first.click()
    page.wait_for_selector("input[id^=qn], textarea[id^=qn]")
    page.wait_for_timeout(1200)


# ---- steps -----------------------------------------------------------------

def url(path):
    return lambda page: go(page, path)


def signin_error(page):
    sign_in(page, "rrivera", "not-the-password")


def add_students_form(page):
    go(page, "/course/addstudents.php?cid=2")


def join_error(page):
    go(page, "/forms.php?action=enroll")
    page.fill("input[name=cid]", "1")
    page.get_by_text("I was given a class key").click()
    page.fill("input[name=ekey]", "river24")
    page.locator("input[name=ekey]").press("Enter")
    page.wait_for_load_state("networkidle")


def question_blank(page):
    start(page, 4)


def question_wrong(page):
    start(page, 4)
    page.fill("#qn0", "16")
    settle(page)
    page.get_by_role("button", name=re.compile("^(Submit Question|Check answer|Check)")).first.click()
    page.wait_for_timeout(2500)


def question_unreadable(page):
    start(page, 4)
    # real keystrokes: fill() skips the key events a live answer preview listens for
    page.locator("#qn0").press_sequentially("4//x", delay=60)
    page.locator("#qn0").press("Tab")
    page.wait_for_timeout(1500)


def question_reload(page):
    start(page, 3)
    page.fill("#qn0", "3")
    settle(page)
    page.reload()
    page.wait_for_load_state("networkidle")
    start(page, 3)


def quiz_answered(page):
    """Answer all four quiz questions and stop on the last one, before turning it in."""
    start(page, 3)
    for i, value in enumerate(("3", "7", "0", "1")):
        if i:
            page.click("a.qstep[href$='/skip/%d']" % (i + 1))
            page.wait_for_selector("#qn%d, #qn%d-0" % (i, i))
        if page.locator("#qn%d" % i).count():
            page.fill("#qn%d" % i, value)
        else:
            page.locator("input[name=qn%d][value='%s']" % (i, value)).check()
        settle(page)
    # the answers are saved a few seconds after the last one is picked
    page.wait_for_selector(".completion-summary:has-text('answered and saved')")


def quiz_confirm(page):
    """Press the hand-in button and stop on whatever asks "are you sure"."""
    quiz_answered(page)
    page.get_by_role("button", name=re.compile("^(Submit assessment|Submit assignment|Turn in)", re.I)).first.click()
    page.wait_for_timeout(1500)


def quiz_submitted(page):
    quiz_confirm(page)
    confirm = page.get_by_role("alertdialog").get_by_role("button", name=re.compile("^Turn in$"))
    confirm.first.click()
    page.wait_for_timeout(3000)


def create_form(page):
    go(page, "/course/addassessment.php?cid=2&block=0&tb=b")


def create_empty(page):
    """Creates an assignment in the empty course and stops where the teacher adds questions."""
    create_form(page)
    page.get_by_label("Assignment name").fill("Week 1 practice")
    page.get_by_role("button", name="Next: pick questions").click()
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(1500)


def hold(page, pattern):
    """A slow network: the request is made and never answered, so the picture shows the waiting state."""
    page.route(pattern, lambda route: None)


def question_saving(page):
    start(page, 4)
    page.fill("#qn0", "10")
    settle(page)
    hold(page, "**/scorequestion.php*")
    page.get_by_role("button", name=re.compile("^(Submit Question|Check answer|Check)")).first.click()
    page.wait_for_timeout(6000)  # long enough for the slow-connection message


def score_written(page):
    """Give the waiting essay full marks and press save."""
    go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7")
    page.get_by_role("button", name=re.compile("^Full credit")).first.click()
    page.get_by_role("button", name=re.compile("^Save( changes)?$", re.I)).first.click()
    page.wait_for_timeout(1500)


def score_saving(page):
    hold(page, "**/gbsave.php*")
    score_written(page)
    page.wait_for_timeout(4500)  # long enough for the slow-connection message


def score_saved(page):
    score_written(page)
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(1000)


def students_added(page):
    """Follow the app's way of adding students from an empty roster."""
    add_students_form(page)
    page.get_by_label("Type or paste").fill("Ana Lopez\nBen Carter")
    page.get_by_role("button", name="Add 2 students").click()
    page.wait_for_load_state("networkidle")


def joined(page):
    go(page, "/forms.php?action=enroll")
    page.fill("input[name=cid]", "1")
    page.get_by_text("I was given a class key").click()
    page.fill("input[name=ekey]", "river42")
    page.locator("input[name=ekey]").press("Enter")
    page.wait_for_load_state("networkidle")


def library_chosen(page):
    """New assignment, then pick the starter library so its questions are listed."""
    create_empty(page)
    page.get_by_role("button", name="Change the library").click()
    frame = page.frame_locator("iframe")
    name = frame.get_by_text("Algebra 1 - Starter Questions").first
    name.wait_for()
    # the starter library may already be picked, and a click would unpick it
    if name.locator("xpath=ancestor::li[@role='treeitem'][1]").get_attribute("aria-checked") != "true":
        name.click()
    frame.get_by_role("button", name="Use Libraries").click()
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(2500)


def published(page):
    """New assignment with three questions, then assign it to the class."""
    create_empty(page)
    for index in range(3):
        page.locator("#selq tbody input[type=checkbox]").nth(index).check()
    page.get_by_role("button", name="Add to assignment").click()
    page.wait_for_timeout(2500)
    page.get_by_role("button", name="Assign to students").click()
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(1500)


# (scene, signed-in user or None, phone too, steps)
SCENES = [
    ("t1-signin", None, True, url("/index.php")),
    ("t1-signin-wrong", None, True, signin_error),
    ("t1-home", "rrivera", True, url("/index.php")),
    ("t1-home-new", "nalvarez", True, url("/index.php")),
    ("t2-course-empty", "nalvarez", True, url("/course/course.php?cid=2&folder=0")),
    ("t2-roster-empty", "nalvarez", True, url("/course/listusers.php?cid=2")),
    ("t2-add-students", "nalvarez", True, add_students_form),
    ("t2-roster", "rrivera", True, url("/course/listusers.php?cid=1")),
    ("t3-course", "rrivera", True, url("/course/course.php?cid=1&folder=0")),
    ("t3-create", "nalvarez", True, create_form),
    ("t3-questions", "rrivera", True, url("/course/addquestions2.php?cid=1&aid=3")),
    ("t3-settings", "rrivera", False, url("/course/addassessment.php?cid=1&id=3")),
    ("t4-gradebook", "rrivera", True, url("/course/gradebook.php?cid=1")),
    ("t4-assignment", "rrivera", True, url("/course/isolateassessgrade.php?cid=1&aid=1")),
    ("t5-student", "rrivera", True, url("/course/gradebook.php?cid=1&stu=6")),
    ("t6-to-grade", "rrivera", True, url("/course/report-ungraded.php?cid=1")),
    ("t6-grade-written", "rrivera", True, url("/assess2/gbviewassess.php?cid=1&aid=2&uid=7")),
    ("t6-adjust", "rrivera", True, url("/assess2/gbviewassess.php?cid=1&aid=1&uid=6")),
    ("s1-home-new", "kmorgan", True, url("/index.php")),
    ("s1-join", "kmorgan", True, url("/forms.php?action=enroll")),
    ("s1-join-wrong", "kmorgan", True, join_error),
    ("s2-home", "jprice", True, url("/index.php")),
    ("s2-course", "jprice", True, url("/course/course.php?cid=1&folder=0")),
    ("s5-grades", "jprice", True, url("/course/gradebook.php?cid=1")),
    ("s5-feedback", "jprice", True, url("/assess2/gbviewassess.php?cid=1&aid=1&uid=4")),
    ("s3-start", "jprice", True, url("/assess2/?cid=1&aid=3")),
    ("s3-question", "jprice", True, question_blank),
    ("s4-unreadable", "jprice", True, question_unreadable),
    ("s4-wrong", "jprice", True, question_wrong),
    ("s4-reload", "jprice", True, question_reload),
    ("s3-ready", "jprice", True, quiz_answered),
    ("s3-confirm", "jprice", True, quiz_confirm),
    ("s3-done", "jprice", True, quiz_submitted),
    ("t3-new-draft", "nalvarez", True, create_empty),
    ("t2-added", "nalvarez", True, students_added),
    ("s1-joined", "kmorgan", True, joined),
    ("t3-library", "nalvarez", True, library_chosen),
    ("t3-published", "nalvarez", True, published),
    ("s4-saving", "jprice", True, question_saving),
    ("t6-saving", "rrivera", True, score_saving),
    ("t6-saved", "rrivera", True, score_saved),
]

# scene -> (what the panel is looking at, the action just taken, or "")
NOTES = {
    "t1-signin": ("Sign-in page, not signed in", ""),
    "t1-signin-wrong": ("Sign-in page after a failed sign-in", "Typed a username and a wrong password and pressed Enter"),
    "t1-home": ("Teacher's home page, one course with students", ""),
    "t1-home-new": ("New teacher's home page, one empty course", ""),
    "t2-course-empty": ("Teacher's course page: brand-new course, no students, no assignments", ""),
    "t2-roster-empty": ("Teacher's roster: no students yet", ""),
    "t2-add-students": ("Teacher's way to add students, opened from the roster", "Clicked Add students"),
    "t2-roster": ("Teacher's roster with eight students", ""),
    "t3-course": ("Teacher's course page with five assignments", ""),
    "t3-create": ("Teacher creating a new assignment", ""),
    "t3-questions": ("Teacher's view of the questions in an assignment", ""),
    "t3-settings": ("Teacher's settings for an existing assignment (dates, publishing)", ""),
    "t3-new-draft": ("Teacher right after creating a new assignment, before adding questions", "Named it 'Week 1 practice' and created it"),
    "t4-gradebook": ("Teacher's gradebook: who has finished and how they scored", ""),
    "t4-assignment": ("Teacher's results for one assignment, per student", ""),
    "t5-student": ("Teacher looking at one struggling student", ""),
    "t6-to-grade": ("Teacher looking for work that needs grading", ""),
    "t6-grade-written": ("Teacher grading one student's written answer", ""),
    "t6-adjust": ("Teacher reviewing one student's scored work to change a score", ""),
    "s1-home-new": ("New student's home page, in no course", ""),
    "s1-join": ("Student joining a course", ""),
    "s1-join-wrong": ("Student joining a course after a mistake", "Entered class ID 1 with a wrong key and pressed Enter"),
    "s2-home": ("Student's home page", ""),
    "s2-course": ("Student's course page: finding what is due", ""),
    "s5-grades": ("Student's grades", ""),
    "s5-feedback": ("Student reading feedback on a graded assignment", ""),
    "s3-start": ("Student about to start a quiz", ""),
    "s3-question": ("Student on a homework question, nothing typed yet", ""),
    "s4-unreadable": ("Student on a homework question with a badly formed answer", "Typed 4//x and left the box"),
    "s4-wrong": ("Student right after a wrong answer on homework", "Typed 16 and submitted the question"),
    "s4-reload": ("Student back on a quiz question after reloading the page", "Typed 3, then reloaded the page before submitting"),
    "s3-ready": ("Student on the last quiz question with all four answered, not yet turned in",
                 "A few seconds after picking the last answer"),
    "s3-confirm": ("Student being asked to confirm turning in the quiz", "Pressed Turn in with all four answered"),
    "s3-done": ("Student right after turning in the quiz", "Pressed Turn in and confirmed"),
    "t2-added": ("Teacher after using the app's way of adding students to an empty course",
                 "Typed two names and pressed Add students"),
    "s1-joined": ("Student right after joining a course", "Entered the class ID and key and pressed Enter"),
    "t3-library": ("Teacher choosing questions for a new assignment", "Picked the starter question library"),
    "t3-published": ("Teacher right after making a new assignment visible to students",
                     "Added three questions and pressed Assign to students"),
    "s4-saving": ("Student's answer being sent over a slow connection",
                  "Typed 10 and pressed submit; about six seconds later, no reply from the server yet"),
    "t6-saving": ("Teacher's score being saved over a slow connection",
                  "Gave full credit and pressed save; about six seconds later, no reply from the server yet"),
    "t6-saved": ("Teacher right after saving a score", "Gave full credit and pressed save"),
}


def write_scene_list(out):
    """OUTDIR/scenes.tsv, the list the panel prompt is filled from."""
    with open(os.path.join(out, "scenes.tsv"), "w") as listing:
        for name, _, phone, _ in SCENES:
            for size in ("d", "p") if phone else ("d",):
                path = os.path.abspath(os.path.join(out, "%s-%s.png" % (name, size)))
                if os.path.exists(path):
                    what, action = NOTES[name]
                    screen = "laptop 1280x800" if size == "d" else "phone 390x844"
                    listing.write("%s-%s\t%s\t%s (%s; taller pictures are the scrolled page)\t%s\n"
                                  % (name, size, path, what, screen, action))


# these leave the data changed, so each of their pictures starts from a restored snapshot
# Opening a question starts an attempt and may save an answer, so those count too.
# t6-saving counts as well: closing the page releases the held save, which then reaches the server.
DIRTY = ("s3-question", "s4-unreadable", "s4-wrong", "s4-reload", "s3-ready", "s3-confirm", "s3-done", "s4-saving",
         "t3-new-draft", "t2-added", "s1-joined", "t3-library", "t3-published", "t6-saving",
         "t6-saved")


def restore():
    script = os.path.join(os.path.dirname(os.path.abspath(__file__)), "reset.sh")
    subprocess.run(["sh", script], check=True, stdout=subprocess.DEVNULL)


def shoot(page, path, cap):
    page.wait_for_timeout(400)
    # a bar that stays at the foot of the window would lie across the middle of a picture of the whole page
    if page.evaluate("document.documentElement.scrollHeight > innerHeight"):
        page.add_style_tag(content=".stem-bottom-bar, #addbar, .gb-savebar { position: static !important }")
    page.screenshot(path=path, full_page=True)
    image = Image.open(path)
    if image.height > cap:
        image.crop((0, 0, image.width, cap)).save(path)


def main():
    out, only = sys.argv[1], sys.argv[2:]
    os.makedirs(out, exist_ok=True)
    failed = []
    with sync_playwright() as p:
        browser = p.chromium.launch()
        for name, user, phone, steps in SCENES:
            if only and not any(name.startswith(o) for o in only):
                continue
            for size in ("d", "p") if phone else ("d",):
                if name in DIRTY:
                    restore()
                width, height, cap = SIZES[size]
                context = browser.new_context(viewport={"width": width, "height": height}, is_mobile=size == "p",
                                              has_touch=size == "p", timezone_id="America/Los_Angeles")
                page = context.new_page()
                page.set_default_timeout(150000)
                path = os.path.join(out, "%s-%s.png" % (name, size))
                try:
                    if user:
                        sign_in(page, user)
                    steps(page)
                    shoot(page, path, cap)
                    print("ok", name, size, flush=True)
                except Exception as error:  # report every scene, then fail
                    failed.append("%s-%s" % (name, size))
                    print("FAIL", name, size, str(error).splitlines()[0], flush=True)
                    if os.path.exists(path):
                        os.remove(path)
                page.unroute_all(behavior="ignoreErrors")  # the held "slow network" requests
                context.close()
        browser.close()
    restore()
    write_scene_list(out)
    if failed:
        sys.exit("failed: " + ", ".join(failed))


if __name__ == "__main__":
    main()
