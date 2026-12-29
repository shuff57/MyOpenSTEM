"""Makes the seeded students' attempts and the teacher's grading by using the real app in a headless browser, so the
gradebook holds what the app itself recorded. Run by reset.sh after seed.php:  python3 seed.py ids.json
ROLEPW (the shared password of the fictional users) comes from the environment.
"""
import json
import os
import re
import sys

from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8276"
PW = os.environ["ROLEPW"]
IDS = json.load(open(sys.argv[1]))
CID = IDS["cid"]
A = IDS["assessments"]
errors = []

# Per question: r = right answer, w = wrong answer, - = leave it. A missing assignment was never opened.
# "state": "submit" turns the whole assignment in; "save" leaves it unsubmitted (in progress).
WORK = {
    "mchen": {"linear": "rrrrr", "slope": ("submit", "rrrr"),
              "explain": "Maria is not correct. If you distribute the 4 on the right side you get 4x + 8, which is exactly "
                         "the left side. Both sides are always equal, so every value of x is a solution. For example, "
                         "x = 0 gives 8 = 8 and x = 5 gives 28 = 28."},
    "jprice": {"linear": "rrrwr"},
    "dbrooks": {"linear": "rwwww", "slope": ("submit", "wwww")},
    "pnair": {"linear": "rrwrr", "slope": ("save", "rr--"),
              "explain": "I think Maria is wrong. When you multiply 4 by x and by 2 you get 4x + 8, so the two sides match. "
                         "That means there are a lot of answers that work, not none."},
    "swhitfield": {},
    "lortega": {"linear": "rwrrw", "slope": ("submit", "rrwr"),
                "explain": "Maria is correct because if you subtract 4x from both sides the x goes away, and then you "
                           "can't solve for x anymore."},
    "abello": {"linear": "rrrrw",
               "explain": "No, she is not correct. After subtracting 4x from both sides you get 8 = 8. That is a true "
                          "statement, so the equation has infinitely many solutions. No solution would be something "
                          "false like 8 = 2."},
    "nkim": {"linear": "rrw--", "slope": ("submit", "rwrr"),
             "explain": "She is not right because both sides are the same thing. I tried x = 1 and got 12 = 12."},
}


def sign_in(browser, user):
    ctx = browser.new_context(viewport={"width": 1280, "height": 900}, timezone_id="America/Los_Angeles")
    page = ctx.new_page()
    page.set_default_timeout(90000)  # generous: a busy machine is slow, not broken
    page.on("pageerror", lambda e: errors.append("%s: %s" % (user, e)))
    page.goto(BASE + "/index.php")
    page.fill("input[name=username]", user)
    page.fill("input[name=password]", PW)
    page.locator("form").first.evaluate("f => f.submit()")
    page.wait_for_selector("input[name=password]", state="detached")
    page.wait_for_load_state("networkidle")
    return ctx, page


def open_assessment(page, aid):
    page.goto("%s/assess2/?cid=%d&aid=%d" % (BASE, CID, aid))
    page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)( quiz| homework)?\s*$")).first.click()
    page.wait_for_selector("#qn0")


def go_next(page, i):
    page.click("a.qstep[href$='/skip/%d']" % (i + 2))
    page.wait_for_selector("#qn%d, #qn%d-0" % (i + 1, i + 1))


def settle(page):
    """Leave the field and pause, as a person would before pressing a button. Submitting in the same instant can
    queue an autosave after the submit has cleared the queue, which leaves a stray autosave in the record."""
    page.evaluate("document.activeElement && document.activeElement.blur()")
    page.wait_for_timeout(600)


def fill(page, i, q, mark):
    value = q["right"] if mark == "r" else q["wrong"]
    if q["qtype"] == "choices":
        page.locator("input[name=qn%d][value='%d']" % (i, value)).check()
    else:
        page.fill("#qn%d" % i, str(value))
    settle(page)


def submit_assessment(page):
    page.get_by_role("button", name="Turn in").first.click()
    with page.expect_response(lambda r: "scorequestion" in r.url) as resp:
        page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
    check_json(resp.value)
    page.wait_for_url("**#/summary")


def check_json(response):
    body = response.json()
    if "error" in body:
        raise RuntimeError("%s returned %s" % (response.url, body["error"]))


def by_question(page, spec, marks):
    for i, q in enumerate(spec["questions"]):
        if marks[i] == "-":
            break
        fill(page, i, q, marks[i])
        with page.expect_response(lambda r: "scorequestion" in r.url) as resp:
            page.get_by_role("button", name="Check answer").filter(visible=True).click()
        check_json(resp.value)
        page.wait_for_load_state("networkidle")
        # the player drops a checked answer from its auto-save queue 100ms after the press; moving on sooner than
        # any person could would auto-save it again, and the teacher would be told it was never scored
        page.wait_for_timeout(300)
        if i + 1 < len(spec["questions"]):
            go_next(page, i)


def quiz(page, spec, state, marks):
    n = len(spec["questions"])
    for i, q in enumerate(spec["questions"]):
        if marks[i] == "-":
            break
        fill(page, i, q, marks[i])
        if i + 1 < n:
            go_next(page, i)
    if state == "submit":
        submit_assessment(page)
    # otherwise leave it in progress: moving to the next question has already autosaved each answer


def student(browser, user, work):
    ctx, page = sign_in(browser, user)
    for key in ("linear", "slope", "explain"):
        if key not in work:
            continue
        spec = A[key]
        open_assessment(page, spec["aid"])
        if key == "linear":
            by_question(page, spec, work[key])
        elif key == "slope":
            quiz(page, spec, *work[key])
        else:
            page.fill("#qn0", work[key])
            submit_assessment(page)
        page.wait_for_load_state("networkidle")
        print("  %s: %s done" % (user, spec["name"]), flush=True)
    ctx.close()


def type_in(page, box, text):
    """Feedback boxes are inline editors, so type into them the way a teacher would."""
    box.click()
    page.keyboard.type(text)


def review(page, key, user):
    page.goto("%s/assess2/gbviewassess.php?cid=%d&aid=%d&uid=%d" % (BASE, CID, A[key]["aid"], IDS["users"][user]))
    box = page.locator("#fbgen.mce-content-body:visible")
    more = page.locator(".gb-more-top > summary")
    more.wait_for()
    page.wait_for_load_state("networkidle")
    if not box.count():  # there is no such feedback yet: the box is opened from the More menu
        more.click()
        page.get_by_role("button", name="Feedback on the whole assignment").click()
        box.wait_for()


def save_review(page):
    """Save, then load the page again: the caller reads back what was stored."""
    with page.expect_response(lambda r: "gbsave" in r.url) as resp:
        page.locator(".gb-savebar button.primary").click()
    if not resp.value.ok:
        raise RuntimeError("saving the review failed: HTTP %d" % resp.value.status)
    page.wait_for_load_state("networkidle")


def expect_saved(page, key, user, text):
    review(page, key, user)
    if text not in page.locator("#fbgen").inner_text():
        raise RuntimeError("the feedback for %s on %s was not saved" % (user, key))


def teacher(browser):
    ctx, page = sign_in(browser, "rrivera")

    # Jordan's graded assignment: a note on the missed question and one on the whole assignment
    review(page, "linear", "jprice")
    page.locator("#qwrap4").get_by_role("button", name="Add feedback").click()
    type_in(page, page.locator("#fb3"), "Check this one by putting your value back in: 2(2 - 3) is -2, not 10. "
                               "Divide both sides by 2 first, then add 3.")
    type_in(page, page.locator("#fbgen"), "Nice work, Jordan. Your two-step equations are solid. Before the next quiz, "
                                          "practice checking each answer in the original equation.")
    save_review(page)
    expect_saved(page, "linear", "jprice", "Nice work, Jordan")
    print("  rrivera: feedback for Jordan", flush=True)

    # Maya's written answer is graded; the other four are left waiting
    review(page, "explain", "mchen")
    page.fill("#scorebox0", "10")
    type_in(page, page.locator("#fbgen"), "Excellent explanation. Testing two values of x makes your argument convincing.")
    save_review(page)
    expect_saved(page, "explain", "mchen", "Excellent explanation")
    if page.input_value("#scorebox0") != "10":
        raise RuntimeError("Maya's score was not saved")
    print("  rrivera: graded Maya's written answer", flush=True)
    ctx.close()


with sync_playwright() as pw:
    browser = pw.chromium.launch()
    for user, work in WORK.items():
        student(browser, user, work)
    teacher(browser)
    browser.close()
if errors:
    print("page errors:\n  " + "\n  ".join(errors), file=sys.stderr)
    sys.exit(1)
