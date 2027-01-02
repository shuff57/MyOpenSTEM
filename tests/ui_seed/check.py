"""Browser checks of the teacher and student interface, on the seeded `moui` stack.

    sh tests/ui_seed/reset.sh && python3 tests/ui_seed/check.py [CHECK ...]

Each check is a function named check_*. Exit status 1 if any fails. Restore the data afterwards: a check may write.
"""
import json
import os
import re
import subprocess
import sys
import traceback
import zlib
from datetime import date, datetime, time, timedelta
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urlsplit
from zoneinfo import ZoneInfo

from playwright.sync_api import sync_playwright

from capture import BASE, PW, go, library_chosen, question_wrong, quiz_answered, sign_in, start

SIZES = {"phone": (390, 844), "tablet": (768, 1024), "laptop": (1280, 800)}
SIGNED_IN_PAGES = {
    "rrivera": ["/index.php", "/course/course.php?cid=1", "/course/listusers.php?cid=1", "/course/gradebook.php?cid=1",
                "/assess2/gbviewassess.php?cid=1&aid=1&uid=4", "/msgs/msglist.php?cid=1", "/msgs/msglist.php?cid=0",
                "/forums/forums.php?cid=1", "/course/showcalendar.php?cid=1", "/forms.php?action=chguserinfo",
                "/issues.php"],
    "jprice": ["/index.php", "/course/course.php?cid=1", "/course/gradebook.php?cid=1", "/assess2/?cid=1&aid=4",
               "/assess2/gbviewassess.php?cid=1&aid=1&uid=4", "/forms.php?action=enroll"],
}


def open_page(browser, size, user=None):
    width, height = SIZES[size]
    context = browser.new_context(viewport={"width": width, "height": height}, is_mobile=size == "phone",
                                  has_touch=size == "phone", timezone_id="America/Los_Angeles")
    page = context.new_page()
    page.set_default_timeout(int(os.environ.get("CHECK_WAIT", 150000)))
    if user:
        sign_in(page, user)
    return context, page


def overflow(page):
    """How much wider the page is than the screen. A phone's own innerWidth grows with a page that is too wide."""
    return page.evaluate("document.documentElement.scrollWidth") - page.viewport_size["width"]


def database(*statements, ask=None):
    """Change the test database for one check, which restores it afterwards. With ask, returns that query's rows."""
    code = "<?php require '/var/www/html/config.php'; $in = json_decode(<<<'IN'\n" + json.dumps([statements, ask]) + \
        "\nIN, true); foreach ($in[0] as $q) { $DBH->exec($q); } " \
        "echo json_encode($in[1] ? $DBH->query($in[1])->fetchAll(PDO::FETCH_NUM) : []);"
    done = subprocess.run(["docker", "compose", "-p", "moui", "exec", "-T", "--user", "www-data", "app", "php"], input=code,
                          text=True, check=True, capture_output=True, cwd=Path(__file__).parent.parent.parent / "deploy/nas",
                          env={**os.environ, "COMPOSE_ENV_FILES": os.path.expanduser("~/.cache/moui/pilot.env")})
    return json.loads(done.stdout)


SAVED = re.compile(r"^\s*Saved\b")  # what the save bar says once a score is stored, and not "1 change not saved"


def save_here(page):
    """While grading, the filled button goes on to the next student; saving without leaving is in the page's menu."""
    page.locator(".gb-more-top > summary").click()
    page.get_by_role("button", name="Save and stay here").click()


def plain(locator):
    """Its words, without the marks that keep a name's own direction apart from the sentence."""
    return re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", locator.inner_text())


def next_student(page, name):
    """Waits until the page's title is there and names somebody else: while the next page loads it has no title at all."""
    page.wait_for_function("name => { const said = document.querySelector('h1')?.textContent.trim(); return !!said && said !== name; }", arg=name)


def restore():
    subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_one_header(browser):
    """Every signed-in page has the same one bar with the logo and Menu, and the bar fits the screen."""
    for user, paths in SIGNED_IN_PAGES.items():
        for size in SIZES:
            context, page = open_page(browser, size, user)
            for path in paths:
                go(page, path)
                where = "%s %s %s" % (user, size, path)
                assert page.locator(".stem-workspace-bar").count() == 1, where + ": not exactly one header"
                assert page.locator("details.stem-menu > summary").is_visible(), where + ": no Menu"
                bar = page.locator(".stem-workspace-bar").bounding_box()
                assert bar["x"] + bar["width"] <= SIZES[size][0] + 1, where + ": header wider than the screen"
                assert bar["height"] <= 130, where + ": header %d px tall" % bar["height"]
            context.close()


def check_menu(browser):
    """The account button holds the account actions; every class tab, Messages too, is in the tab row at both sizes."""
    for user, grades in (("rrivera", "Gradebook"), ("jprice", "Grades")):
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, user)
            go(page, "/course/course.php?cid=1")
            where = "%s %s" % (user, size)
            tabs = page.locator("#navlist a:visible").all_inner_texts()
            assert "Assignments" in tabs and grades in tabs, "%s: tabs are %s" % (where, tabs)
            assert ("Students" in tabs) == (user == "rrivera"), "%s: tabs are %s" % (where, tabs)
            page.locator("details.stem-menu > summary").click()
            menu = page.locator("details.stem-menu li a:visible").all_inner_texts()
            menu = [item.strip() for item in menu]
            assert menu[-1] == "Sign out" and "Report an issue" in menu and "Account settings" in menu, \
                "%s: menu is %s" % (where, menu)
            assert "Messages" not in menu and "Messages" in tabs, \
                "%s: Messages is in the wrong place" % where
            assert overflow(page) <= 0, where + ": the open menu overflows the screen"
            page.keyboard.press("Escape")
            assert page.locator("details.stem-menu[open]").count() == 0, where + ": Escape left the menu open"
            page.locator("details.stem-menu > summary").click()
            page.mouse.click(5, SIZES[size][1] - 5)  # a blank corner, away from the open menu
            assert page.locator("details.stem-menu[open]").count() == 0, where + ": a click outside left it open"
            context.close()


def check_long_name_keeps_one_row(browser):
    """A first name of any length leaves the account button beside the logo, and is read out whole.

    Changes two first names, so it restores the seed data when it's done."""
    name = "Maximiliana-Alexandrina Josephine"
    try:
        database("UPDATE imas_users SET FirstName='%s' WHERE SID IN ('rrivera','jprice')" % name)
        for user in ("rrivera", "jprice"):
            context, page = open_page(browser, "phone", user)
            for path in ("/index.php", "/course/course.php?cid=1"):
                for width in (320, 360, 390, 768, 1280):
                    page.set_viewport_size({"width": width, "height": 800})
                    go(page, path)
                    where = "%s %s %d" % (user, path, width)
                    account = page.locator("details.stem-menu > summary")
                    logo, button = page.locator(".stem-workspace-brand").bounding_box(), account.bounding_box()
                    assert button["y"] < logo["y"] + logo["height"] / 2 < button["y"] + button["height"], where + ": a second row"
                    assert button["x"] >= logo["x"] + logo["width"] and button["width"] >= 44, where + ": %s" % button
                    assert page.locator(".stem-workspace-bar").bounding_box()["height"] <= 100, where + ": the header is taller"
                    assert name in account.inner_text(), where + ": the name is not read out whole"
                    home = page.locator(".stem-brand-word").bounding_box()
                    assert home["width"] >= 44 and home["height"] >= 44 and home["x"] + home["width"] <= button["x"] + 1, (where, home)
                    tabs = page.locator("#navlist a").all()
                    for before, after in zip(tabs, tabs[1:]):
                        a, b = before.bounding_box(), after.bounding_box()
                        assert a["height"] >= 44 and b["height"] >= 44 and b["x"] - a["x"] - a["width"] >= 3.9, (where, a, b)
                    assert overflow(page) <= 0, where
            context.close()
    finally:
        restore()


def check_named_menu_buttons(browser):
    """An empty folder on the class page says "Add", and a student's quick links say so: neither is three bare dots.

    Adds a folder, so it restores the seed data when it's done."""
    try:
        restore()
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/addblock.php?cid=1&block=0&tb=b")
        page.locator("#title").fill("Extra reading")
        page.locator("input[name=avail][value='2']").check()
        page.locator("input[name=availbeh][value=O]").check()
        page.locator("input[name=innav]").check()
        page.locator("input[type=submit]").click()
        page.wait_for_url("**/course.php?*")
        context.close()
        for size in SIZES:
            for user, words, item in (("rrivera", "Add", "Forum"), ("jprice", "Quick links", "Extra reading")):
                context, page = open_page(browser, size, user)
                go(page, "/course/course.php?cid=1")
                button = page.locator(".midwrapper .stem-menu-button > summary", has_text=re.compile("^%s$" % words))
                assert button.count() == 1 and button.is_visible(), "%s: no button says %s" % (size, words)
                button.click()
                link = page.locator(".stem-tool-panel:visible").get_by_role("link", name=item, exact=True)
                assert link.is_visible() and overflow(page) <= 0, "%s: %s opens nothing" % (size, words)
                box, panel = button.bounding_box(), page.locator(".stem-tool-panel:visible").bounding_box()
                assert panel["x"] < box["x"] + box["width"] and box["x"] < panel["x"] + panel["width"], \
                    "%s: %s opens away from its button: %s %s" % (size, words, box, panel)
                context.close()
    finally:
        restore()


def tab_through(page, where, wanted):
    """Tab, forwards and back: the focused control is never under the bar at the foot of the window."""
    under = """() => { const e = document.activeElement, bar = document.querySelector('.stem-bottom-bar');
        if (!e || e === document.body || bar.contains(e)) { return null; }
        const r = e.getBoundingClientRect(), b = bar.getBoundingClientRect();
        // an editor taller than the room above the bar only has to start above it
        const low = Math.min(r.bottom, r.top + Math.min(r.height, 60));
        return [e.name || e.id || e.innerText.slice(0, 30) || e.tagName, low > b.top + 1 && r.top < b.bottom]; }"""
    page.locator(".stem-bottom-bar").wait_for()
    seen = set()
    page.evaluate("document.activeElement.blur(); scrollTo(0, 0)")
    for key in ["Tab"] * 60 + ["Shift+Tab"] * 60:
        page.keyboard.press(key)
        found = page.evaluate(under)
        if found:
            seen.add(found[0])
            assert not found[1], "%s: %s has the focus under the bar" % (where, found[0])
    assert wanted <= seen, "%s: not reached, so not checked: %s" % (where, wanted - seen)


def tab_through_scores(browser, theme):
    """The same on a score review with a change in it, which is where the save bar is."""
    for width, height, size in ((1280, 600, "laptop"), (390, 664, "phone"), (320, 568, "phone")):
        context, page = open_page(browser, size, "rrivera")
        page.set_viewport_size({"width": width, "height": height})
        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
        page.locator("#scorebox1").fill("5")
        tab_through(page, "score review, %s, %d" % (theme, width), {"scorebox%d" % qn for qn in range(5)})
        context.close()


def check_focus_not_under_the_bar(browser):
    """Tab, forwards and back, never leaves the focused control under the bar at the foot of the window."""
    tab_through_scores(browser, "default")
    for width, height, size in ((1280, 600, "laptop"), (390, 664, "phone")):
        context, page = open_page(browser, size, "nalvarez")
        page.set_viewport_size({"width": width, "height": height})
        for path, wanted in (("/course/addassessment2.php?cid=2&block=0&tb=t", {"name", "sdate", "stime"}),
                             ("/course/addstudents.php?cid=2", {"names"})):
            go(page, path)
            if "sdate" in wanted:
                page.get_by_text("More settings").click()
                page.get_by_label("Right away").uncheck()
            tab_through(page, "%s %d" % (path, width), wanted)
        context.close()


def check_no_repeated_links(browser):
    """The class page's "Class tools" do not repeat the header."""
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    page.locator(".stem-class-tools > summary").click()
    side = page.locator(".stem-class-tools .stem-tool-panel").inner_text()
    for word in ("Roster", "Gradebook", "Messages", "Forums", "Log Out"):
        assert word not in side, "Class tools still list " + word
    # "Calendar" there adds something to the class; the calendar itself is the header's
    assert page.locator(".stem-class-tools a[href*=showcalendar], .stem-class-tools a[href*='msglist']").count() == 0
    assert "Class settings" in side
    context.close()
    context, page = open_page(browser, "laptop", "jprice")
    go(page, "/course/course.php?cid=1")
    assert page.locator("#leftcontent, .stem-tool-panel").count() == 0, "a student still has a side column"
    center = page.locator("#centercontent").inner_text()  # each one is listed once, in To do, past due or below
    for name in ("Linear equations practice", "Explain your reasoning", "Slope and intercept quiz", "Inequalities homework"):
        assert name in center, "assignments are missing: " + name
    context.close()


def check_student_keeps_course_map(browser):
    """What only the student's old side column offered is in the Menu."""
    context, page = open_page(browser, "phone", "jprice")
    go(page, "/course/course.php?cid=1")
    page.locator("details.stem-menu > summary").click()
    assert page.locator("details.stem-menu a", has_text="Class map").is_visible(), "no Class map in the Menu"
    context.close()


def check_report_dialog_leaves_page_forms_alone(browser):
    """"Report an issue" keeps its own form on every page, so a page's Submit is not blocked and a report can be sent."""
    context, page = open_page(browser, "laptop", "rrivera")
    for path in ("/admin/importitems2.php?cid=1", "/course/chgforums.php?cid=1", "/course/chgoffline.php?cid=1",
                 "/course/report-recentchg.php?cid=1", "/course/course.php?cid=1"):
        go(page, path)
        assert page.locator("#stem-issue-title").count() == 0, "%s: the report form is among the page's" % path
        page.locator("details.stem-menu > summary").click()
        page.locator("details.stem-menu [data-stem-issue-open]").click()
        assert page.evaluate("""() => { const field = document.querySelector('#stem-issue-title');
            return !!field && !!field.form && document.querySelector('#stem-issue-dialog').contains(field.form); }"""), path
        page.keyboard.press("Escape")
        page.locator("#stem-issue-title").wait_for(state="detached")
    go(page, "/admin/importitems2.php?cid=1")
    with page.expect_navigation(timeout=10000):
        page.get_by_role("button", name="Submit", exact=True).click()
    context.close()

    try:
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/report-recentchg.php?cid=1")
        alerts = []
        page.on("dialog", lambda alert: (alerts.append(alert.message), alert.dismiss()))
        page.locator("details.stem-menu > summary").click()
        for report in ("Test report", "Second report"):  # a second one is not told it was already submitted
            page.locator("details.stem-menu [data-stem-issue-open]").click()
            page.locator("#stem-issue-dialog input[name=kind]").first.check()
            page.locator("#stem-issue-title").fill(report)
            page.locator("#stem-issue-description").fill("Sent from the recent changes page.")
            page.locator("#stem-issue-dialog [type=submit]").click()
            page.locator("#stem-issue-dialog [data-stem-issue-sent]").wait_for(timeout=10000)
            page.locator("#stem-issue-dialog button[data-stem-issue-close]:visible").last.click()
        assert not alerts, alerts
        context.close()
    finally:
        restore()


def check_forum_score_is_saved_before_replying(browser):
    """Open a graded thread directly and save a score before replying or modifying the post."""
    try:
        database("INSERT INTO imas_forums (id,courseid,name,description,postinstr,replyinstr,startdate,enddate,taglist,outcomes,autoscore,points) "
                 "VALUES (900,1,'Graded talk','','','',0,2000000000,'','','',10)",
                 "INSERT INTO imas_forum_threads (id,forumid,lastposttime,lastpostuser,views) VALUES (900,900,1,4,0)",
                 "INSERT INTO imas_forum_posts (id,forumid,threadid,userid,postdate,views,parent,posttype,subject,message,files,tag) "
                 "VALUES (900,900,900,4,1,0,0,0,'My answer','Slope is rise over run.','','')")
        context, page = open_page(browser, "laptop", "rrivera")
        errors = []
        page.on("pageerror", lambda error: errors.append("%s: %s" % (page.url, error)))
        page.on("dialog", lambda question: question.accept())
        for action, grade, target in (("Reply", 7, "reply"), ("Modify", 8, "900")):
            # A bookmarked thread has no cached list of neighboring posts.
            go(page, "/forums/posts.php?cid=1&forum=900&thread=900&page=1")
            assert not errors, errors
            score = page.locator("#scorebox900")
            score.fill("")
            score.press_sequentially(str(grade))
            if action == "Modify":
                page.locator("#dropdownMenu900").click()
            with page.expect_navigation():
                page.get_by_role("link", name=action, exact=True).first.click()
            page.wait_for_load_state("networkidle")
            scores = database(ask="SELECT userid,score FROM imas_grades "
                                  "WHERE gradetype='forum' AND gradetypeid=900 AND refid=900")
            assert [(int(uid), float(value)) for uid, value in scores] == [(4, grade)], \
                "%s stored %s, now on %s" % (action, scores, page.url)
            assert parse_qs(urlsplit(page.url).query).get("modify") == [target], page.url
            assert not errors, errors
        context.close()
    finally:
        restore()


def check_report_dialog_survives_closing_and_reopening(browser):
    """A draft is still there on reopening, even straight after closing, and the dialog never goes missing."""
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    page.locator("details.stem-menu > summary").click()
    opener, title = page.locator("details.stem-menu [data-stem-issue-open]"), page.locator("#stem-issue-title")
    opener.click()
    title.fill("Half written")
    page.locator("#stem-issue-dialog button[data-stem-issue-close]:visible").first.click()
    title.wait_for(state="detached")  # the Close button takes it off the page, as Escape does
    opener.click()
    assert title.input_value() == "Half written", "the draft was lost"
    # reopened before the browser has said the dialog closed
    page.evaluate("""() => { document.querySelector('#stem-issue-dialog button[data-stem-issue-close]').click();
                             document.querySelector('details.stem-menu [data-stem-issue-open]').click(); }""")
    page.wait_for_timeout(300)
    assert page.locator("#stem-issue-dialog[open]").count() == 1, "the reopened dialog was taken off the page"
    context.close()


def check_menu_stays_for_a_dialog(browser):
    """Closing "Report an issue" returns to the link it was opened from."""
    context, page = open_page(browser, "phone", "jprice")
    go(page, "/course/course.php?cid=1")
    page.locator("details.stem-menu > summary").click()
    page.locator("details.stem-menu [data-stem-issue-open]").click()
    page.locator("#stem-issue-dialog[open]").wait_for()
    page.keyboard.press("Escape")
    assert page.evaluate("document.activeElement.hasAttribute('data-stem-issue-open')"), "focus was lost"
    context.close()


def check_no_header_where_none_belongs(browser):
    """Signed-out pages and pop-up windows stay bare."""
    context, page = open_page(browser, "laptop")
    go(page, "/index.php")
    assert page.locator(".stem-workspace-bar").count() == 0, "signed-out page has the header"
    context.close()
    context, page = open_page(browser, "laptop", "rrivera")
    for path in ("/course/libtree3.php?cid=1&libtree=popup&libs=", "/gethomemenu.php"):
        go(page, path)
        assert page.locator(".stem-workspace-bar").count() == 0, path + ": a pop-up has the header"
    context.close()


def check_todo_list(browser):
    """A student sees what is open and unfinished, due next first, on the home page and the class page."""
    expected = {"jprice": ["Slope and intercept quiz", "Inequalities homework"], "nkim": ["Inequalities homework"],
                "pnair": ["Slope and intercept quiz", "Inequalities homework"]}
    for user, names in expected.items():
        context, page = open_page(browser, "phone", user)
        for path in ("/index.php", "/course/course.php?cid=1"):
            go(page, path)
            assert page.locator(".stem-todo-name").all_inner_texts() == names, "%s %s: wrong To do" % (user, path)
            for card in page.locator(".stem-todo-work").all():
                due = card.locator(".stem-due, .stem-due-today").inner_text().replace(chr(0xa0), " ")
                assert "11:59 PM" in due, (path, due)
                kind = "Quiz" if "quiz" in card.locator(".stem-todo-name").inner_text() else "Homework"
                assert kind in card.locator(".stem-todo-title .stem-todo-meta").inner_text(), card.inner_text()
                saved_quiz = user == "pnair" and kind == "Quiz"
                assert ("Not turned in" in card.inner_text()) == saved_quiz, (user, path, card.inner_text())
            # past due and never started is listed apart, so it is not mistaken for work that can be done
            missed = ["Explain your reasoning"] if user == "jprice" else []
            assert page.locator(".stem-missed-name").all_inner_texts() == missed, "%s %s: wrong past due" % (user, path)
            if path == "/index.php":
                assert page.locator(".stem-missing-total").all_inner_texts() == (["1 missing in the last 14 days"] if missed else [])
            listed = page.locator("#centercontent .item .title").all_inner_texts()
            for name in names + missed:
                assert not any(name in row for row in listed), "%s %s: %s is listed twice" % (user, path, name)
            if user == "jprice":
                # feedback is one card: on its own on the home page, on the finished work's card in the class
                card = page.locator(".stem-card", has=page.get_by_role("link", name="Read feedback"))
                said = card.locator(".stem-card-name").all_inner_texts()
                assert said == ["Linear equations practice"], "%s: %s" % (path, said)
                assert "Homework" in card.locator(".stem-todo-meta").inner_text(), path
            assert overflow(page) <= 0, "%s %s: wider than the screen" % (user, path)
        page.locator(".stem-todo li a").first.click()
        page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)( quiz| homework)?\s*$")).first.wait_for()
        context.close()


def check_due_today_is_prominent(browser):
    """Today's work stands out on both To do lists, including when font and colour rules compete."""
    zone = ZoneInfo("America/Los_Angeles")
    try:
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "jprice")
            for path in ("/index.php", "/course/course.php?cid=1"):
                now = datetime.now(zone)
                end = int(now.replace(hour=23, minute=59, second=59).timestamp())
                database("UPDATE imas_assessments SET enddate=%d WHERE id=3" % end)
                go(page, path)
                due = page.locator(".stem-todo-work .stem-due-today")
                assert due.count() == 1 and "(today)" in due.inner_text(), (path, size)
                assert due.evaluate("""d => {
                    const s = getComputedStyle(d), sample = document.createElement('span');
                    sample.style.color = 'var(--stem-danger)';
                    d.append(sample);
                    const danger = getComputedStyle(sample).color;
                    sample.remove();
                    return s.getPropertyValue('--stem-danger').trim() && s.color === danger && Number(s.fontWeight) >= 600;
                }"""), (path, size)
            context.close()
    finally:
        restore()


def check_status_words(browser):
    """The class page says in words where each assignment stands."""
    expected = {"jprice": ["80%", "4 questions"],
                "nkim": ["Started: 3 of 5 answered", "Waiting for your teacher to grade it"],
                "pnair": ["Started: 2 of 4 answered"]}
    for user, words in expected.items():
        context, page = open_page(browser, "laptop", user)
        go(page, "/course/course.php?cid=1")
        # work still to do says where it stands on its To do card, the rest on its row below
        # Start says what is not started, so that card says how many questions there are
        shown = " | ".join(page.locator(".stem-status, .stem-todo-meta").all_inner_texts())
        if user == "jprice":
            assert page.locator(".stem-todo-progress").inner_text().strip() == "1 of 4 done", "no count of what is done"
            assert page.locator(".stem-finished .stem-card-name").all_inner_texts() == ["Linear equations practice"]
        for word in words:
            assert word in shown, "%s: no %r in %r" % (user, word, shown)
        context.close()
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    assert page.locator(".stem-todo, .stem-status").count() == 0, "a teacher sees student status"
    context.close()


def run_in_app(name, last_case):
    """Runs one of the PHP rule scripts inside the app container."""
    root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    command = ["docker", "compose", "-p", "moui", "--env-file", os.path.expanduser("~/.cache/moui/pilot.env"),
               "-f", root + "/deploy/nas/compose.yaml", "exec", "-T", "--user", "www-data", "app", "php"]
    with open(os.path.join(root, "tests/ui_seed", name)) as script:
        result = subprocess.run(command, stdin=script, capture_output=True, text=True, timeout=600)
    assert result.returncode == 0 and "ok   " + last_case in result.stdout, name + ": " + result.stdout[-2000:]
    return result.stdout


def check_words_rules(browser):
    """Dates, percents and scores are written one way, never rounded up to a pass, on the server and in the browser."""
    told = run_in_app("words_rules.php", "every score is written")
    cases = json.loads(re.search(r"^cases (.*)$", told, re.M).group(1))
    assert len(cases) > 5, cases
    page = browser.new_page()
    page.add_script_tag(path=str(Path(__file__).parents[2] / "javascript/stemwords.js"))
    for got, possible, marks, want in cases:
        said = page.evaluate("([got, possible, marks]) => window.stemWords.score(got, possible, marks)",
                             [got, possible, marks])
        assert said == want, (got, possible, marks, said, want)
    page.close()


def check_todo_rules(browser):
    """Hidden, locked, excused and future work stays off the list; extensions bring work back."""
    run_in_app("todo_rules.php", "extra time puts it back")


def check_progress_rules(browser):
    """Who the teacher's counts include, and what waits for grading."""
    run_in_app("progress_rules.php", "a score typed in for work done on paper is not missing")


def check_teacher_results(browser):
    """Each assignment says how far the class is, and opens to the names."""
    context, page = open_page(browser, "phone", "rrivera")
    go(page, "/course/course.php?cid=1")
    counts = [text.replace(" \u00b7 Results", "") for text in page.locator(".stem-counts").all_inner_texts()]
    # open now first, then what comes later, then past due, each in the class's own order
    assert counts == ["4 of 8 finished", "0 of 8 finished", "6 of 8 finished", "5 of 8 finished"], counts
    with_results = ["Results" in text for text in page.locator(".stem-counts").all_inner_texts()]
    assert with_results == [True, False, True, False], "keep the grading action when answers are waiting"
    # The title link covers Results too. The label must stay inside its hit area.
    assert page.locator(".stem-work-results").count() == 2
    for label in page.locator(".stem-work-results").all():
        label.scroll_into_view_if_needed()
        assert label.evaluate("""e => {
            const box = e.getBoundingClientRect();
            const title = e.closest('.stem-work').querySelector('.title b a');
            return getComputedStyle(e).textDecorationLine.includes('underline') &&
                document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2) === title;
        }"""), "Results is outside the assignment link"
    assert [" ".join(text.split()) for text in page.locator(".stem-work-grade").all_inner_texts()] == ["4 to grade"], \
        "what waits is not beside its assignment"
    page.locator("#centercontent").get_by_role("link", name="Slope and intercept quiz", exact=True).click()
    page.locator(".stem-who").wait_for()
    assert overflow(page) <= 0, "results page wider than the screen"
    groups = {key: page.locator(".stem-who-%s dd" % key).inner_text() for key in ("finished", "started", "none")}
    assert "Maya Chen" in groups["finished"], groups
    assert "Priya Nair" in groups["started"] and "2 of 4" in groups["started"], groups
    follow_up = page.locator(".stem-who-sum button.primary")
    assert follow_up.inner_text() == "Message 4 who haven’t finished"
    assert page.locator(".stem-who-sum input[name='checked[]']").count() == 4
    assert "Sam Whitfield" in groups["none"], groups
    scores = [int(n) for n in re.findall(r"\((\d+)%\)", groups["finished"])]
    assert scores == sorted(scores) and len(scores) > 1, "finished students are not listed lowest first: %s" % scores
    assert page.locator(".stem-who-none a").count() > 0, "a student who has not started cannot be opened"
    rows = page.locator(".stem-who-finished li")
    assert rows.nth(1).bounding_box()["y"] > rows.nth(0).bounding_box()["y"], "names run together on one line"
    page.locator(".stem-who-finished a").first.click()
    page.wait_for_url("**/assess2/gbviewassess.php**")
    page.wait_for_function("() => document.body.innerText.includes('Devon Brooks')")
    go(page, "/course/course.php?cid=1")
    page.locator("#centercontent").get_by_role("link", name="Explain your reasoning", exact=True).click()
    assert not page.locator("#myTable").is_visible(), "the full table is open before anyone asks"
    page.locator(".stem-scores > summary").click()
    assert page.locator("#myTable").is_visible(), "the full table does not open"
    assert page.locator("#myTable td", has_text="To grade").count() == 4, "ungraded work shown as a score"
    average = page.locator("#myTable tr", has_text="Average").inner_text()
    assert "100%" in average, "unscored answers counted as zeros in the average: " + average
    # The title link covers the whole card. A tap over the count must open those results too.
    go(page, "/course/course.php?cid=1")
    finished = page.locator(".stem-counts", has_text="6 of 8 finished")
    assert "Results" in finished.inner_text()
    finished.scroll_into_view_if_needed()
    box = finished.bounding_box()
    page.touchscreen.tap(box["x"] + box["width"] / 2, box["y"] + box["height"] / 2)
    page.wait_for_url("**/isolateassessgrade.php?cid=1&aid=1")
    page.locator(".stem-who").wait_for()
    context.close()


def check_paper_work_not_missing(browser):
    """An unopened assignment with a paper score is graded, with no invented turn-in date or reminder."""
    try:
        database("INSERT INTO imas_assessment_records (assessmentid,userid,status,lastchange,score,scoreddata)"
                 " VALUES (1,8,0,0,15,'')")
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
            assert page.locator(".stem-who-sum p").inner_text() == "7 of 8 finished"
            paper = page.locator(".stem-who-finished li", has_text="Sam Whitfield")
            assert "15 of 50" in paper.inner_text() and "Turned in" not in paper.inner_text()
            assert "Noah Kim" in page.locator(".stem-who-started").inner_text()
            assert page.locator(".stem-who-none, .stem-who-sum form").count() == 0
            page.locator(".stem-scores > summary").click()
            row = page.locator("#myTable tr", has_text="Whitfield").inner_text()
            assert "Missing" not in row and "15" in row, row
            assert "Score entered" in row and "Never started" not in row, row
            context.close()
        # A blank record can exist with no activity. Keep its numerical zero and explain it the same way in both lists.
        database("UPDATE imas_assessment_records SET score=0 WHERE assessmentid=1 AND userid=8")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert "Missing" in page.locator(".stem-who-none li", has_text="Whitfield").inner_text()
        page.locator(".stem-scores > summary").click()
        row = page.locator("#myTable tr", has_text="Whitfield")
        assert "Missing" in row.inner_text() and row.locator("a[href*='uid=8']").first.inner_text().strip() == "0"
        # A teacher can deliberately enter the very same score. Only the saved override distinguishes it.
        database("UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=1 AND userid=8"
                 % zlib.compress(json.dumps({"scoreoverride": 0}).encode()).hex())
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert "0 of 50" in page.locator(".stem-who-finished li", has_text="Whitfield").inner_text()
        assert page.locator(".stem-who-none, .stem-who-sum form").count() == 0
        page.locator(".stem-scores > summary").click()
        assert "Score entered" in row.inner_text() and "Missing" not in row.inner_text()
        context.close()
    finally:
        restore()


def check_results_missing_matches_roster(browser):
    """Do not mark unopened work missing if the student might not be responsible for it."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        original = int(database(ask="SELECT msgset FROM imas_courses WHERE id=1")[0][0])
        database("UPDATE imas_courses SET msgset=4 WHERE id=1")
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert "2 not finished" in page.locator(".stem-who-sum").inner_text()
        assert not page.locator(".stem-who-sum form").count()
        database(f"UPDATE imas_courses SET msgset={original} WHERE id=1")
        for settings in ("cntingb=0", "cntingb=1,reqscorejson='[3,1,1]'"):
            database("UPDATE imas_assessments SET %s WHERE id=1" % settings)
            go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
            no_work = page.locator(".stem-who-none li", has_text="Whitfield")
            assert no_work.is_visible() and "Missing" not in no_work.inner_text(), settings
            page.locator(".stem-scores > summary").click()
            assert "Not started" in page.locator("#myTable tr", has_text="Whitfield").inner_text(), settings
        database("UPDATE imas_assessments SET reqscorejson='',enddate=2000000000 WHERE id=1",
                 "UPDATE imas_courses SET enddate=UNIX_TIMESTAMP()-600 WHERE id=1")
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert "Missing" in no_work.inner_text(), "the class ended before this undated work was started"
        page.locator(".stem-scores > summary").click()
        assert "Missing" in page.locator("#myTable tr", has_text="Whitfield").inner_text()
        # The same item can be due for one section only. A named student must be in that section.
        folder = ('a:10:{s:4:"name";s:6:"Week 1";s:2:"id";i:1;s:9:"startdate";i:0;s:7:"enddate";i:2000000000;'
                  's:5:"avail";i:2;s:2:"SH";s:2:"HO";s:6:"colors";s:0:"";s:11:"fixedheight";i:0;'
                  's:10:"grouplimit";a:1:{i:0;s:3:"s-9";}s:5:"items";a:1:{i:0;i:1;}}')
        database("UPDATE imas_courses SET blockcnt=1,itemorder='a:5:{i:0;%si:1;i:2;i:2;i:3;i:3;i:4;i:4;i:5;}' WHERE id=1" % folder)
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert no_work.count() == 0
        page.locator(".stem-scores > summary").click()
        assert "Missing" not in page.locator("#myTable tr", has_text="Whitfield").inner_text()
        database("UPDATE imas_students SET section='9' WHERE courseid=1 AND userid=8")
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert "Missing" in no_work.inner_text()
        page.locator(".stem-scores > summary").click()
        assert "Missing" in page.locator("#myTable tr", has_text="Whitfield").inner_text()
        database("UPDATE imas_students SET locked=UNIX_TIMESTAMP()-60 WHERE courseid=1 AND userid=8")
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        assert no_work.count() == 0
        page.locator(".stem-scores > summary").click()
        row = page.locator("#myTable tr", has_text="Whitfield")
        assert row.is_visible() and "Missing" not in row.inner_text(), "a locked student appears to owe work"
        context.close()
    finally:
        restore()


def check_teacher_screens_lead(browser):
    """What a teacher came for stands first: one filled button at home, the grade beside the name, Results once students
    have started, and the questions a student has trouble with, each opening the answer they gave."""
    for size in ("phone", "laptop"):
        context, page = open_page(browser, size, "rrivera")
        go(page, "/index.php")
        assert page.locator("h1:visible").inner_text() == "My classes"
        course = page.get_by_role("link", name="Algebra 1 - Period 3", exact=True)
        assert course.locator(".stem-open-cue").inner_text() == "Open"
        assert page.get_by_role("button", name="More for Algebra 1 - Period 3", exact=True).count() == 1
        filled = page.locator(".mainbody a.abutton.primary:visible, .mainbody button.primary:visible")
        assert filled.count() == 1, "%s: %s" % (size, filled.all_inner_texts())
        if size == "phone":
            page.set_viewport_size({"width": 320, "height": 844})
            course.locator(".stem-class-name").evaluate("el => el.textContent = 'Algebra with applications, afternoon section'")
            cue = page.locator(".courselist-teach .stem-open-cue").first
            assert cue.evaluate("el => el.offsetHeight <= parseFloat(getComputedStyle(el).lineHeight) + 1")
            assert overflow(page) <= 0
            page.locator(".courselist-teach .stem-class-name").first.evaluate("el => el.textContent = 'I'")
            assert cue.evaluate("el => el.offsetHeight <= parseFloat(getComputedStyle(el).lineHeight) + 1")
            page.set_viewport_size({"width": SIZES[size][0], "height": SIZES[size][1]})
        tabs = page.locator(".stem-tabs li")
        for aid, first in ((1, "Results"), (5, "Questions")):  # nobody has started the fifth
            go(page, "/course/addquestions2.php?cid=1&aid=%d" % aid)
            assert tabs.first.inner_text() == first and tabs.count() == 3, (aid, tabs.all_inner_texts())
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        said, bar = page.locator(".stem-who-sum p").bounding_box(), page.locator(".stem-who-sum .stem-bar").bounding_box()
        assert page.locator(".stem-who-sum p").inner_text() == "6 of 8 finished"
        assert page.locator(".stem-who-none .stem-who-how").inner_text() == "Missing"
        assert "below 60%" in page.locator(".stem-who .stem-gb-key").inner_text()
        key = page.locator(".stem-who .stem-gb-key").bounding_box()
        options = page.locator(".stem-scores > summary").bounding_box()
        assert options["y"] - key["y"] - key["height"] >= 12, "the key runs into grading options"
        form = page.locator(".stem-who-sum form")
        assert form.get_by_role("button", name="Message 2 who haven’t finished").is_visible()
        wanted = [parse_qs(urlsplit(a.get_attribute("href")).query)["uid"][0]
                  for a in page.locator(".stem-who-none li > a, .stem-who-started li > a").all()]
        assert len(wanted) == 2 and sorted(wanted) == sorted(form.locator("input").evaluate_all("all => all.map(i => i.value)"))
        assert "masssend=Message" in form.get_attribute("action") and form.locator("[name=message]").count() == 0
        form.get_by_role("button").click()  # open a blank draft only
        page.get_by_role("heading", name="Message 2 students").wait_for()
        assert sorted(page.locator("[name=tolist]").input_value().split(",")) == sorted(wanted)
        assert page.locator("[name=subject]").input_value() == "" and not page.locator("[name=aidselect]").count()
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        page.locator(".stem-who-sum .stem-bar").wait_for()
        assert 0 <= bar["x"] - said["x"] - said["width"] <= 24 and said["y"] <= bar["y"] <= said["y"] + said["height"], (said, bar)
        state = page.locator(".stem-state").inner_text()
        assert "Was due" in state and "Past due" not in state, state
        ways = page.get_by_role("navigation", name="Show results")
        for way, other in (("By question", "gb-itemanalysis2.php"), ("By student", "isolateassessgrade.php")):
            ways.get_by_role("link", name=way).click()
            page.wait_for_url("**/%s?cid=1&aid=1" % other)
            assert ways.locator("[aria-current]").inner_text() == way and overflow(page) <= 0, (size, way)
            assert page.locator("h1:visible").inner_text() == "Linear equations practice"

        # the way back is the page they came by, also after going on to the next student
        for start, back in (("&from=listusers", "Students"), ("&from=course", "Algebra 1 - Period 3"), ("", "Gradebook")):
            go(page, "/course/gradebook.php?cid=1&stu=6" + start)
            page.get_by_role("button", name="Next student").click()
            page.wait_for_url("**&stu=5*")
            assert page.locator(".breadcrumb > a").last.inner_text() == back, (start, page.locator(".breadcrumb").inner_text())
        go(page, "/course/gradebook.php?cid=1&stu=6")
        name, pages = page.locator("h1").bounding_box(), page.locator("#nextstu").bounding_box()
        if size == "laptop":
            assert pages["y"] < name["y"] + name["height"], "the way to the next student is not on the line of the name"
        else:  # a phone gives that line to the name
            assert name["y"] + name["height"] <= pages["y"] <= name["y"] + name["height"] + 40, (name, pages)
        work = page.locator("#myTable tbody tr:not(.stem-group) th").all_inner_texts()
        assert [text.strip() for text in work] == ["Explain your reasoning", "Slope and intercept quiz", "Linear equations practice",
                                                   "Inequalities homework"], work
        trouble = page.locator(".stem-trouble")
        assert trouble.locator("li").count() == 8 and trouble.locator("li:visible").count() == 5
        assert trouble.locator("h3:visible").count() == 2, "each question group should name its assignment"
        for name in ("Match slope", "Sign of the slope"):
            assert "Option selected" in trouble.locator("li", has_text=name).inner_text(), (size, name)
        assert trouble.locator("li").first.locator("span").first.inner_text().startswith("Question ")
        assert page.locator(".stem-gb-key").is_visible()
        first = trouble.locator("li").first
        page.emulate_media(media="print")
        assert "Question 1 Slope between two points" in " ".join(first.inner_text().split())
        assert not page.locator(".stem-low-key").is_visible(), "the printed key explains shading that does not print"
        page.emulate_media(media="screen")
        first.scroll_into_view_if_needed()
        assert first.evaluate("""row => {
            const r = row.getBoundingClientRect(), hit = document.elementFromPoint(r.right - 8, r.top + 8);
            return r.height >= 44 && hit?.closest('a') === row.querySelector('a');
        }"""), "the response end of a row does not open the problem"
        trouble.locator("summary").click()
        assert trouble.locator("li:visible").count() == 8 and overflow(page) <= 0
        assert trouble.locator("h3:visible").count() == 3
        assert trouble.locator("details h3").inner_text() == "Linear equations practice"
        assert trouble.locator("details li > span:first-child").all_inner_texts() == ["Question 3", "Question 4", "Question 5"]
        trouble.get_by_role("link", name="Match slope and y-intercept to an equation").click()
        page.wait_for_url("**/gbviewassess.php?*uid=6*#qwrap3")
        page.locator("#qwrap3").wait_for()
        page.wait_for_function("() => { const top = document.getElementById('qwrap3').getBoundingClientRect().top;"
                               " return top > -2 && top < innerHeight / 2; }")
        context.close()
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/gradebook.php?cid=1")
    heads = page.locator("#myTable thead th:visible").all_inner_texts()
    assert page.locator("#myTable thead tr").count() == 1 and heads[0].split("\n")[0] == "Name", heads
    assert "by last name" in heads[0] and heads[1].startswith("Grade") and "6 of 8 finished" in heads[2], heads
    page.get_by_role("link", name="Results for Linear equations practice, 6 of 8 finished").click()
    page.wait_for_url("**/isolateassessgrade.php?cid=1&aid=1")
    go(page, "/course/listusers.php?cid=1")
    cell = page.locator("#myTable tbody tr", has_text="Brooks").locator("td").nth(3).bounding_box()
    page.mouse.click(cell["x"] + cell["width"] / 2, cell["y"] + cell["height"] / 2)  # anywhere in the row opens the student
    page.wait_for_url("**/gradebook.php?cid=1&stu=6&from=listusers")
    context.close()


def check_teacher_facts_stay(browser):
    """Points beside the percent, icons that open what they say, no due date on an offline grade, whole words in a long
    name, and a phone's Filter that the keyboard meets only where it can be seen."""
    try:
        database("UPDATE imas_users SET FirstName='Christopher',LastName='Montgomery-Vanderbilt' WHERE id=7",
                 "UPDATE imas_students SET timelimitmult=1.5 WHERE courseid=1 AND userid=7",
                 "UPDATE imas_students SET locked=UNIX_TIMESTAMP()-9 WHERE courseid=1 AND userid=8",
                 "UPDATE imas_students SET gbcomment='Keep it up' WHERE courseid=1 AND userid=6",
                 "INSERT INTO imas_gbitems (id,courseid,name,points,showdate,gbcategory,outcomes) VALUES (71,1,'Paper quiz',10,UNIX_TIMESTAMP()-86400,0,'')",
                 "INSERT INTO imas_grades (gradetype,gradetypeid,userid,score,feedback) VALUES ('offline',71,6,8,'')")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/gradebook.php?cid=1")
        points = re.compile(r"\b\d+(\.\d+)? of \d+\b")

        def grades(with_points):
            cells = page.locator("#myTable tbody tr:not(.stem-gb-average) .stem-gb-total")
            cells.first.wait_for()
            link = page.locator("#myTable tr", has_text="Brooks").locator("td a[href*='aid=1&']")
            assert link.inner_text() == ("10 of 50" if with_points else "20%"), link.inner_text()
            paper = page.locator("#myTable tr", has_text="Brooks").locator("td a[href*='gbitem=71']")
            assert paper.inner_text() == ("8 of 10" if with_points else "80%"), paper.inner_text()
            for cell in cells.all():
                said = cell.inner_text()
                assert re.search(r"\d+%", said) and bool(points.search(said)) == with_points, (with_points, said)
                assert cell.bounding_box()["height"] <= 48, "a grade takes two lines: " + said
            average = page.locator("#myTable .stem-gb-average .stem-gb-total").inner_text()
            assert "%" in average and not points.search(average), average

        def show(which):
            page.locator("#stem-gb-filter > summary").click()
            page.get_by_text("Display options").click()
            with page.expect_response("**setgbmodeonly=true**"):
                page.locator("#gb-display-options").get_by_label(which, exact=True).check()
            page.keyboard.press("Escape")

        grades(True)
        show("Percent")
        grades(False)
        go(page, "/course/gradebook.php?cid=1")
        grades(False)
        show("Points")
        grades(True)
        heads = [" ".join(head.split()) for head in page.locator("#myTable thead th:visible").all_inner_texts()]
        paper = next(head for head in heads if "Paper quiz" in head)
        assert "10 pts" in paper and "Due" not in paper, "the day students see it is called a due date: " + paper
        assert any("Due" in head for head in heads), heads
        locked = page.locator("#myTable tbody label.greystrike")
        assert locked.count() == 1 and locked.evaluate("""label =>
            getComputedStyle(label).textDecorationLine.includes('line-through') &&
            getComputedStyle(label.querySelector('a')).display === 'inline'"""), "locked names lose their strikethrough"
        # The comment opens the student like the name, without ticking a selection box.
        page.locator("#myTable tbody th .stem-feedback-sign").click()
        page.wait_for_url("**/gradebook.php?cid=1&stu=6")
        assert page.locator("#stem-stu-notes[open]").count() == 1
        context.close()

        for size, width in (("laptop", 1280), ("laptop", 768), ("laptop", 601), ("phone", 390)):
            context, page = open_page(browser, size, "rrivera")
            page.set_viewport_size({"width": width, "height": 800})
            for who, sign in (("Montgomery", "Has a time limit or LatePass length of their own"), ("Whitfield", "Locked")):
                go(page, "/course/listusers.php?cid=1")
                page.locator("#myTable tbody tr", has_text=who).get_by_role("img", name=sign).click()
                page.wait_for_url("**/listusers.php?cid=1&chgstuinfo=true&uid=*")
            context.close()

        for width in (360, 390):
            context, page = open_page(browser, "phone", "rrivera")
            page.set_viewport_size({"width": width, "height": 800})
            go(page, "/course/gradebook.php?cid=1&stu=7")
            lines = page.locator("h1").evaluate("""h => { const text = document.createTreeWalker(h, NodeFilter.SHOW_TEXT), words = [];
                while (text.nextNode()) for (const word of text.currentNode.data.matchAll(/[^\\s-]+/g)) {
                    const range = document.createRange();
                    range.setStart(text.currentNode, word.index); range.setEnd(text.currentNode, word.index + word[0].length);
                    words.push([word[0], new Set([...range.getClientRects()].map(r => Math.round(r.top))).size]); }
                return words; }""")
            assert [word for word, _ in lines] == ["Christopher", "Montgomery", "Vanderbilt"] and all(n == 1 for _, n in lines), lines
            assert overflow(page) <= 0, "%d: a long name makes the page scroll sideways" % width
            edge = page.locator(".stem-standing").bounding_box()
            for way in page.locator(".stem-standing > .stem-help-do > *").all():
                box = way.bounding_box()
                assert box["x"] + box["width"] <= edge["x"] + edge["width"], "%d: %s leaves its card" % (width, way.inner_text())
            context.close()

        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/gradebook.php?cid=1")
        dots = page.locator("#headergradebook .stem-menu-button:not(#stem-gb-filter) > summary")
        page.get_by_role("link", name=re.compile("^Start grading")).focus()
        met = []
        while "stem-gb-pick" not in met and len(met) < 12:
            page.keyboard.press("Tab")
            met.append(page.evaluate("() => { const at = document.activeElement; return at.id || at.parentElement.id || at.className || at.tagName; }"))
        assert "stem-gb-pick" in met and "stem-gb-filter" not in met, "the keyboard stops at a button nobody sees: %s" % met
        dots.click()
        page.get_by_role("link", name="Filter", exact=True).click()
        assert page.locator("#stem-gb-filter > .stem-tool-panel").is_visible()
        page.keyboard.press("Escape")
        assert not page.locator("#stem-gb-filter > .stem-tool-panel").is_visible()
        page.wait_for_function("dots => dots === document.activeElement", arg=dots.element_handle())
        context.close()

        context, page = open_page(browser, "phone", "nalvarez")
        page.set_viewport_size({"width": 360, "height": 800})
        go(page, "/course/course.php?cid=2")
        step = page.locator(".stem-setup-rows > li", has_text="Make an assignment")
        name = step.locator(".stem-step-name")
        assert name.evaluate("name => name.scrollWidth <= name.clientWidth || getComputedStyle(name).display === 'inline'")
        assert name.evaluate("""name => { const text = name.firstChild, range = document.createRange(), at = text.data.indexOf('assignment');
            range.setStart(text, at); range.setEnd(text, at + 10); return range.getClientRects().length; }""") == 1, "assignment is cut in two"
        button, row = step.locator("a.abutton").bounding_box(), step.bounding_box()
        assert button["x"] + button["width"] <= row["x"] + row["width"] + .5 and overflow(page) <= 0, (button, row)
        context.close()
    finally:
        restore()


def check_teacher_with_few_rights(browser):
    """A teacher who may not make classes still gets from home to the students and the gradebook, own class or not."""
    try:
        for rights, owner in ((20, 2), (20, 3), (15, 2), (15, 3), (40, 2), (40, 3)):
            database("UPDATE imas_users SET rights=%d WHERE id=2" % rights, "UPDATE imas_courses SET ownerid=%d WHERE id=1" % owner)
            for size in ("phone", "laptop"):
                context, page = open_page(browser, size, "rrivera")
                for name, there in (("Students", "listusers.php"), ("Gradebook", "gradebook.php")):
                    go(page, "/index.php")
                    more = page.locator(".courselist-teach > li", has_text="Algebra 1 - Period 3").locator(".stem-course-options, .stem-class-options > summary")
                    assert more.count() == 1, "rights %d, owner %d: %d menus" % (rights, owner, more.count())
                    more.click()
                    page.locator(".courselist-teach a:visible").filter(has_text=re.compile("^%s$" % name)).click()
                    page.wait_for_url("**/course/%s?cid=1" % there)
                    if rights >= 20:  # below that the class itself lets nobody in as a teacher, and says so there
                        assert page.locator("#myTable tbody tr").count() >= 8, (rights, owner, size, name)
                context.close()
    finally:
        restore()


def check_may_need_help(browser):
    """The teacher sees who is struggling, and why, on the class page and the gradebook."""
    context, page = open_page(browser, "phone", "rrivera")
    path = "/course/course.php?cid=1"
    go(page, path)
    assert not page.locator(".stem-help li").first.is_visible(), "the list pushes the class's work off a phone's screen: " + path
    page.locator(".stem-help > summary").click()
    rows = page.locator(".stem-help li").all_inner_texts()
    assert len(rows) == 2 and "Sam Whitfield" in rows[0] and "Devon Brooks" in rows[1], (path, rows)
    rule = page.locator("details.stem-help-rule")
    assert not rule.locator("p").is_visible(), "the listing rule is open before anyone asks: " + path
    rule.locator("summary").click()
    assert "more overdue assignments come first" in rule.inner_text() and "lower average" in rule.inner_text()
    assert "2 missing" in rows[0] and "low scores" in rows[1], (path, rows)
    assert "no scores on finished work" in rows[0] and "no scores on finished work" not in rows[1], rows
    assert "0 regular assignments finished" in rows[0] and "2 regular assignments finished" in rows[1], rows
    assert "assignments waiting for a grade" in rule.inner_text()
    assert overflow(page) <= 0, path + ": wider than the screen"
    # the gradebook marks the same two in their rows, and its filter shows only them
    path = "/course/gradebook.php?cid=1"
    go(page, path)
    marked = page.locator("#myTable tbody tr", has=page.locator(".stem-help-fact:visible"))
    assert marked.count() == 2, (path, marked.all_inner_texts())
    page.locator("#headergradebook .stem-menu-button:not(#stem-gb-filter) > summary").click()
    page.get_by_role("link", name="Filter", exact=True).click()  # on a phone it waits in "More"
    box = page.locator("#stem-gb-filter > .stem-tool-panel").bounding_box()
    assert box["x"] >= 0 and box["x"] + box["width"] <= 390, "the filters are off the screen: %s" % box
    page.locator("#stem-gb-help").select_option(value="help")
    page.keyboard.press("Escape")
    rows = page.locator("#myTable tbody tr:not(.stem-gb-average):visible").all_inner_texts()
    assert len(rows) == 2 and "Devon Brooks" in " ".join(rows) and "2 missing" in " ".join(rows), (path, rows)
    assert overflow(page) <= 0, path + ": wider than the screen"
    go(page, "/course/course.php?cid=1")
    page.locator(".stem-help > summary").click()
    page.locator(".stem-help li a").first.click()
    page.wait_for_url("**/course/gradebook.php?cid=1&stu=*")
    context.close()
    context, page = open_page(browser, "laptop", "jprice")
    go(page, "/course/course.php?cid=1")
    assert page.locator(".stem-help").count() == 0, "a student sees who needs help"
    go(page, "/course/gradebook.php?cid=1")
    assert page.locator(".stem-help").count() == 0, "a student sees who needs help"
    context.close()


def check_gradebook_readable(browser):
    """A phone lists the students, a wider screen has the table with readable columns, and unscored answers are no zeros."""
    context, page = open_page(browser, "phone", "rrivera")
    go(page, "/course/gradebook.php?cid=1")
    rows = page.locator("#myTable tbody tr")
    rows.first.wait_for()
    assert rows.count() == 9 and overflow(page) <= 0, "the page itself scrolls sideways"
    assert page.get_by_role("link", name="Start grading (4 waiting)").count() == 1, "the gradebook does not say what waits"
    # every student's name, percent and what is missing or waiting is on the screen, without scrolling sideways
    for row in rows.all():
        total = row.locator(".stem-row-total")
        box, edge = total.bounding_box(), row.bounding_box()
        assert box["x"] >= 0 and box["x"] + box["width"] <= min(390, edge["x"] + edge["width"] + 1), "a total is off the screen"
        assert row.locator("a").first.bounding_box()["x"] < box["x"] and edge["height"] <= 80, (row.inner_text(), edge)
    said = {who: rows.filter(has_text=who).inner_text() for who in ("Whitfield", "Brooks", "Nair", "Chen")}
    assert "may need help" in said["Whitfield"] and "2 missing" in said["Whitfield"], said
    assert "may need help" in said["Brooks"] and "1 missing" in said["Brooks"] and "1 to grade" in said["Nair"], said
    assert "missing" not in said["Chen"] and "to grade" not in said["Chen"] and "help" not in said["Chen"], said
    assert "3 of 4 finished" in said["Chen"] and "0 of 4 finished" in said["Whitfield"], said
    assert page.locator(".stem-gb-counts").is_visible() and page.locator(".stem-gb-key").is_visible()
    assert "Ungraded answers count as 0 for now." in page.locator(".stem-gb-counts").inner_text()
    assert not page.locator(".stem-gb-key .stem-feedback-sign").is_visible()
    shade = lambda box: box.evaluate("e => getComputedStyle(e).backgroundColor")
    tinted = shade(page.locator(".stem-gb-key .stem-low-key"))
    assert tinted != "rgba(0, 0, 0, 0)" and shade(rows.filter(has_text="Price").locator(".stem-row-facts .stem-missing")) == tinted
    shown = page.locator("#myTable tbody td:visible")
    assert shown.count() == 0, "the wide table's cells are in the list"
    # one assignment at a time
    page.locator("#stem-gb-pick").select_option(label="Explain your reasoning")
    assert "5 of 8 finished" in page.locator(".stem-gb-ways:visible").inner_text()
    assert not page.locator(".stem-gb-counts").is_visible(), "the class rule is shown as the one assignment's rule"
    assert shown.count() == 9 and shown.filter(has_text="To grade").count() == 4, "unscored answers look like zeros: %s" % shown.all_inner_texts()
    assert shown.filter(has_text="Missing").count() == 3 and overflow(page) <= 0, shown.all_inner_texts()
    assert shade(shown.filter(has_text="Missing").first) == tinted
    page.locator("#stem-gb-pick").select_option(label="Linear equations practice")
    assert page.locator(".stem-gb-key .stem-feedback-sign").is_visible()
    assert shade(shown.filter(has_text="10 of 50").first) == tinted
    page.locator("#stem-gb-pick").select_option(index=0)
    assert shown.count() == 0, "the list does not come back"
    page.locator("#stem-gb-sort").select_option(label="Lowest first")
    totals = [int(n) for n in re.findall(r"(\d+)%", " ".join(rows.nth(n).locator(".stem-row-total").inner_text() for n in range(8)))]
    assert totals == sorted(totals) and totals[0] < totals[-1], "lowest first does not sort: %s" % totals
    # the whole row opens the student
    edge = rows.filter(has_text="Whitfield").bounding_box()
    page.mouse.click(edge["x"] + edge["width"] / 2, edge["y"] + edge["height"] - 8)
    page.wait_for_url("**&stu=*")
    assert page.locator("h1").inner_text() == "Sam Whitfield"
    context.close()

    context, page = open_page(browser, "tablet", "rrivera")
    go(page, "/course/gradebook.php?cid=1")
    heading = page.locator("#myTable thead th", has_text="Linear equations practice")
    heading.wait_for()
    assert heading.bounding_box()["width"] >= 80, "column headings squeezed"
    part = page.locator("#myTable td .stem-part", has_text="3 of 5 answered")
    score = part.locator("..").locator("a").bounding_box()
    note = part.bounding_box()
    assert note["y"] > score["y"] and abs(note["x"] + note["width"] - score["x"] - score["width"]) <= 2, (score, note)
    assert page.locator("#myTable tbody td .stem-to-grade").count() == 4, "unscored answers look like zeros"
    assert page.get_by_role("link", name="Start grading (4 waiting)").count() == 1, "the gradebook does not say what waits"
    assert overflow(page) <= 0, "the page itself scrolls sideways"
    sam = page.locator("#myTable tbody tr", has_text="Whitfield")
    assert sam.locator("td .stem-missing").count() == 2, "past-due work not turned in does not say Missing"
    assert page.get_by_role("button", name="Sort Linear equations practice").count() == 1, "sorting lost the column's name"
    averages = page.locator("#myTable tr", has_text="Class average")
    assert averages.locator("td", has_text="after grading").count() == 1, "an average counts ungraded answers as 0"
    # Score colors: red under 60%, green from 80%. The averages have decimals: 32.9 of 50 is 66%, 25 of 40 is 63%
    page.evaluate("conditionalColor('myTable', 0, 60, 80)")
    color = lambda who, title: page.evaluate("""([who, title]) => {
        const col = [...document.querySelectorAll('#myTable thead tr:first-child th')].findIndex(th => th.textContent.includes(title));
        const row = [...document.querySelectorAll('#myTable tbody tr')].find(tr => tr.textContent.includes(who));
        return getComputedStyle(row.cells[col]).backgroundColor; }""", [who, title])
    red, green, plain = "rgb(255, 153, 153)", "rgb(153, 255, 153)", "rgb(255, 255, 255)"
    for who, title, want in (("Class average", "Linear equations", plain), ("Class average", "Slope and intercept", plain),
                             ("Chen", "Linear equations", green), ("Brooks", "Linear equations", red),
                             ("Bello", "Grade", plain), ("Chen", "Grade", green), ("Brooks", "Grade", red)):
        assert color(who, title) == want, "score color of %s, %s: %s" % (who, title, color(who, title))
    # "2 of 4 answered" is a 0 so far, so it sorts with the zeros and not as a 2
    for click in range(2):  # highest first: Nair's 0 so far ties with Brooks's 0 and stays below it
        page.get_by_role("button", name="Sort Slope and intercept quiz").click()
    names = page.locator("#myTable tbody tr").evaluate_all("rows => rows.map(row => row.cells[0].textContent.trim())")
    place = {who: next(i for i, name in enumerate(names) if who in name) for who in ("Bello", "Brooks", "Nair", "Kim")}
    assert place["Kim"] < place["Brooks"] < place["Nair"] < place["Bello"], names
    page.locator("#myTable tbody tr", has_text="Brooks").get_by_role("link", name="Devon Brooks").click()
    page.wait_for_url("**&stu=*")
    page.locator("#myTable tbody th").get_by_role("link", name="Linear equations practice").click()
    page.wait_for_url("**/gbviewassess.php?*")
    context.close()
    context, page = open_page(browser, "phone", "nkim")
    go(page, "/course/gradebook.php?cid=1")
    table = page.locator("#myTable")
    table.wait_for()
    assert "Not graded yet" in table.inner_text(), "a student sees zero for an answer not yet graded"
    assert page.locator("h1", has_text="Your grades").count() == 1
    context.close()
    for size in SIZES:
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/listusers.php?cid=1")
        tick_all = page.get_by_role("button", name="Select all students")
        if size == "phone":  # the tick boxes and "Select all" wait behind one button
            choose_students(page)
        assert tick_all.is_visible() == (size == "phone"), "%s: select all is missing or shown twice" % size
        go(page, "/course/addquestions2.php?cid=1&aid=3")
        assert page.get_by_role("button", name="Make a copy to edit").count() == 1, "locked questions offer no copy"
        assert page.locator(".breadcrumb").inner_text().endswith("> Slope and intercept quiz"), \
            "the trail does not name the assignment"
        context.close()


def check_grading_list(browser):
    """The teacher gets a ready list of answers to grade, and each opens with a way back to it."""
    context, page = open_page(browser, "phone", "rrivera")
    go(page, "/course/course.php?cid=1")
    page.get_by_role("link", name="Start grading (4 waiting)").click()
    page.wait_for_url("**/gbviewassess.php?*from=waiting")  # straight to the first answer, and the list is a press away
    page.locator(".breadcrumb a", has_text="Grade work").click()
    rows = page.locator(".stem-waiting li")
    rows.first.wait_for()
    assert rows.count() == 4 and "Priya Nair" in " ".join(rows.all_inner_texts()), rows.all_inner_texts()
    assert overflow(page) <= 0, "the list is wider than the screen"
    page.get_by_role("link", name="Start grading").click()
    page.wait_for_url("**/gbviewassess.php?*from=waiting")
    page.locator(".breadcrumb a", has_text="Grade work").click()
    page.wait_for_url("**/course/report-ungraded.php?cid=1")
    title = page.locator("h1").inner_text()
    go(page, "/course/coursereports.php?cid=1")
    page.locator(".report-directory").get_by_role("link", name=title, exact=True).click()  # one name for one page
    page.wait_for_url("**/course/report-ungraded.php?cid=1")
    page.get_by_text("Change a score already given").click()
    page.get_by_label("A score of 0").check()
    page.get_by_role("button", name="Find work").click()
    page.locator("#grade-search-results li").first.wait_for()
    context.close()
    context, page = open_page(browser, "laptop", "jprice")
    go(page, "/course/course.php?cid=1")
    assert page.locator(".stem-grade-now").count() == 0, "a student sees the grading link"
    context.close()


def check_change_given_score(browser):
    """A teacher who knows the student can reach a scored question without guessing a search filter."""
    for size in SIZES:
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/report-ungraded.php?cid=1")
        page.get_by_text("Change a score already given").click()
        more = page.locator(".stem-grade-more")
        book = more.get_by_role("link", name="Open gradebook")
        assert book.is_visible() and book.bounding_box()["height"] >= 44 and overflow(page) <= 0, size
        assert book.bounding_box()["y"] < more.locator("#grade-search").bounding_box()["y"], size
        if size == "phone":
            search = more.get_by_role("button", name="Find work").bounding_box()
            assert search["y"] + search["height"] - more.bounding_box()["y"] <= SIZES[size][1], search
            options = more.locator("fieldset label").all()
            assert len(options) == 6 and all(opt.bounding_box()["height"] >= 44 for opt in options)
            boxes = [opt.bounding_box() for opt in options]
            assert all(a["y"] + a["height"] <= b["y"] for a, b in zip(boxes, boxes[1:])), boxes
        book.click()
        page.wait_for_url("**/gradebook.php?cid=1")
        assert overflow(page) <= 0, size
        page.locator("#myTable tbody tr", has_text="Brooks").get_by_role("link", name="Devon Brooks").click()
        page.wait_for_url("**/gradebook.php?cid=1&stu=6*")
        assert overflow(page) <= 0, size
        page.locator("#myTable tbody th").get_by_role("link", name="Linear equations practice").click()
        page.wait_for_url("**/gbviewassess.php?*")
        second = page.locator("#scorebox1")
        second.wait_for()
        assert second.is_editable() and float(second.input_value()) == 0, size
        context.close()


def check_practice_beside_feedback(browser):
    """A quiz never turned in, with a comment on it and LatePasses left, offers the comment and the practice.

    Moves a due date and gives LatePasses, so it restores the seed data when it's done."""
    try:
        restore()
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid=7",
                 "UPDATE imas_assessments SET allowlate=11,enddate=UNIX_TIMESTAMP()-3600 WHERE id=3",
                 "UPDATE imas_assessment_records SET status=status|8 WHERE assessmentid=3 AND userid=7")  # has a comment
        for size in SIZES:
            context, page = open_page(browser, size, "pnair")
            go(page, "/course/gradebook.php?cid=1")
            row = page.locator("table.stem-own tbody tr", has_text="Slope and intercept quiz")
            row.wait_for()
            for link in (row.get_by_role("link", name="Use LatePass"), row.get_by_role("button", name="Read feedback")):
                assert link.count() == 1, "%s: the row is not the one to check: %s" % (size, row.inner_text())
            practice = row.get_by_role("link", name="Practice Slope and intercept quiz")
            assert practice.count() == 1, "%s: a comment takes the place of the practice" % size
            assert "aid=3" in practice.get_attribute("href"), practice.get_attribute("href")
            assert page.get_by_text("Practice doesn’t change your grade.", exact=True).is_visible(), size
            covered = page.locator("table.stem-own tbody").evaluate(COVERED)
            assert covered == [] and overflow(page) <= 0, (size, covered)
            assert "Open quiz before practice" in practice.inner_text() and "Turn it in first." in row.inner_text()
            before = record(3, 7)
            practice.click()
            page.get_by_role("button", name="Turn it in now").wait_for()
            assert record(3, 7) == before, "opening the quiz submitted the saved attempt"
            assert int(database(ask="SELECT latepass FROM imas_students WHERE courseid=1 AND userid=7")[0][0]) == 3
            context.close()
    finally:
        restore()


def check_right_choice(browser):
    """The right choice has a check, on the first question too, and a part never marks another part's list.

    Changes two questions, so it restores the seed data when it's done."""
    try:
        restore()
        database("UPDATE imas_questions SET questionsetid=4 WHERE id=7",  # a choice question comes first: 2, 5, 8 or 16
                 "UPDATE imas_questionset SET qtype='multipart',control='$anstypes = array(\"number\",\"choices\")\n"
                 "$answer[0] = 4\n$questions[1] = array(\"4\",\"6\",\"8\")\n$answer[1] = 1\n$noshuffle = \"all\"',"
                 "qtext='Two and two: $answerbox[0]\n\nThree and three: $answerbox[1]' WHERE id=7")
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=3&uid=6")
            page.locator("#qnwrap2001").wait_for()
            page.locator("#questionwrap1 .gb-keymark").first.wait_for()
            for question, right in ((0, ["8"]), (1, ["6"])):
                marked = page.locator("#questionwrap%d li:has(.gb-keymark) > label" % question).all_inner_texts()
                assert [text.strip() for text in marked] == right, "question %d marks %s" % (question + 1, marked)
            answer = page.locator("#ans1-0")
            assert answer.is_visible() and answer.inner_text().strip() == "4", "the number part lost its right answer"
            assert not page.locator("#ans1-1").is_visible() and not page.locator("#ans0").is_visible(), \
                "a marked answer stands under its list again"
            context.close()
    finally:
        restore()


def check_add_instructions(browser):
    """Add instructions in the page's three-dot menu closes the menu, so the new box is in sight."""
    for size in SIZES:
        context, page = open_page(browser, size, "nalvarez")
        library_chosen(page)
        menu = page.locator("details.stem-menu-button", has=page.locator("#add-text-button"))
        menu.locator("summary").click()
        page.locator("#add-text-button").click()
        box = page.locator("[id^=textseg]").first
        box.wait_for()
        assert menu.get_attribute("open") is None, "%s: the menu stays over the new box" % size
        page.wait_for_function("() => document.activeElement.closest('[id^=textseg], .tox') !== null")
        assert box.evaluate("""e => { const r = e.getBoundingClientRect();
            const hit = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return hit !== null && e.contains(hit); }"""), \
            "%s: something lies over the new box" % size
        context.close()


def check_grading_screen(browser):
    """An answer waiting for a grade looks empty, one save records it and says so, and students aren't shown zeros.

    Changes scores, so it restores the seed data when it's done."""
    try:
        context, page = open_page(browser, "phone", "nkim")
        go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=5")
        view = page.locator(".gbmainview").first
        view.get_by_text("Not graded yet").first.wait_for()
        # students have a closed "Dates and details", with nothing in it or around it that changes a score
        controls = ".scoredetails input, .gb-savebar button, .gb-more button, #assessoverride"
        assert page.locator(controls).count() == 0, "a student gets the teacher's controls"
        assert page.locator(".gb-more > summary", has_text="other actions").count() == 0, \
            "a student gets the teacher's controls"
        assert page.locator(".gb-more[open]").count() == 0, "dates and details start open for a student"
        assert page.locator(".gb-yourscore").count() == 1, "a student is not given the view of their own work"
        assert not re.search(r"\b0(/| of )", page.locator(".gb-yourscore").inner_text()), "a student is shown a zero before grading"
        context.close()

        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/report-ungraded.php?cid=1")
        page.locator(".stem-waiting a", has_text="Noah Kim").click()
        box = page.locator("#scorebox0")
        box.wait_for()
        assert box.input_value() == "", "an ungraded answer shows a score"
        assert page.locator(".gb-todo").count() == 1, "it must say once that it is ungraded"
        shown = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", page.locator(".gbmainview").first.inner_text())
        assert "0/10" not in shown and "0 of 10" not in shown, "work waiting for a grade is shown as a zero"
        assert "0 of " in page.locator(".gb-left").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), ""), \
            "no count of what is graded"
        assert "question graded" not in shown, "one question is counted twice"
        assert "Time spent" not in shown, "timing sits under the question before anyone asks"
        first = page.locator(".gb-savebar button").first.inner_text()
        assert first.startswith("Save and next"), "saving and moving on is not the first button: " + first
        assert page.locator(".gb-savebar button").first.is_disabled(), "it can be pressed with no score given"
        assert overflow(page) <= 0, "the grading screen is wider than the screen"
        for typo in ("8/10", "eight"):
            box.fill(typo)
            page.get_by_text("Enter a number").wait_for()
            assert page.get_by_role("button", name=re.compile("^Save and next")).is_disabled(), "a typo can be saved as 0"
            assert box.input_value() == typo and box.get_attribute("aria-invalid") == "true"
            assert "For 8 out of 10, type 8" in page.locator("#scorehelp0").inner_text()
        box.fill("10,5")
        page.get_by_text("Above full credit.", exact=False).wait_for()
        assert box.input_value() == "10,5" and page.locator(".gb-savebar button.primary").is_enabled()
        box.fill("0")
        page.get_by_role("button", name="Save and next").click()
        page.wait_for_url("**uid=7&from=waiting&of=*")
        box.wait_for()
        left = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", page.locator(".gb-left").inner_text())
        assert re.match("1 of [3-9] graded", left), "no count of how far along grading is: " + left
        box.fill("8")
        page.get_by_role("button", name="Add feedback").click()
        page.locator(".scoredetails .fbbox").first.click()
        page.keyboard.type("Good reasoning.")
        save_here(page)
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        said = plain(page.locator(".gb-savebar")) + plain(page.locator(".gb-left"))
        assert re.search("Saved.*2 of [4-9] graded", said, re.S) and said.count("graded") == 1, "saving does not say once how far along: " + said
        assert page.locator(".gb-todo").count() == 0, "still marked ungraded after saving"
        assert "2 of " in page.locator(".gb-left").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), ""), \
            "the count does not move when the score is saved"
        assert page.get_by_role("button", name=re.compile("^Next: ")).count() == 1, "nothing left to save, but asked to"
        assert overflow(page) <= 0, "the saved bar is wider than the screen"
        assert "8 of 10" in page.locator(".bigquestionwrap .headerpane").inner_text(), \
            "the question just graded does not show its score"
        assert page.locator("body").inner_text().count("8 of 10") == 1, "the only question's score is repeated outside its heading"
        assert "Lucas" not in page.locator("#stem-crumb").inner_text() and page.locator("#stem-crumb").inner_text() == \
            "Priya Nair", "the way back does not end with the student"
        page.reload()
        box.wait_for()
        assert box.input_value() == "8"
        assert "Good reasoning." in page.locator(".scoredetails").inner_text() + page.locator(".scoredetails .fbbox").first.inner_text()
        go(page, "/course/report-ungraded.php?cid=1")
        left = " ".join(page.locator(".stem-waiting li").all_inner_texts())
        assert "Noah Kim" not in left and "Priya Nair" not in left and "Lucas Ortega" in left, left

        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
        second = page.locator("#scorebox1")
        second.wait_for()
        second.fill("5")
        page.get_by_role("button", name="Save", exact=True).click()
        page.locator(".gb-saved", has_text="15 of 50").wait_for()
        context.close()

        # the comment editor's toolbar opens under the box, and must not land on any part of the button that saves it
        long_comment = ["Line %d of a long comment." % n for n in range(1, 9)]
        for size in ("laptop", "phone"):
            for editor, lines in (("#fbgen", [" See you Monday."]), ("#fbgen", long_comment), ("#fb3", long_comment)):
                context, page = open_page(browser, size, "rrivera")
                go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=4")
                comment = page.locator(editor + ".mce-content-body")
                comment.wait_for()
                comment.click()
                page.keyboard.press("Control+End")
                for line in lines:
                    page.keyboard.type(line)
                    page.keyboard.press("Enter")
                save = page.get_by_role("button", name="Save", exact=True).first
                save.scroll_into_view_if_needed()
                page.wait_for_timeout(500)
                # the top, middle and bottom of the button each answer to the button, so nothing lies on it
                clear = save.evaluate("""button => {
                    const box = button.getBoundingClientRect();
                    return [box.top + 2, box.top + box.height / 2, box.bottom - 2].map(y => {
                        const hit = document.elementFromPoint(box.left + box.width / 2, y);
                        return hit === button || button.contains(hit);
                    });
                }""")
                assert clear == [True, True, True], \
                    "something lies on Save Changes (%s %s %d lines): %s" % (size, editor, len(lines), clear)
                save.click(timeout=10000)
                page.locator(".gb-saved").wait_for()
                context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


COVERED = """root => [...root.querySelectorAll('a[href], button, summary')].filter(e => e.checkVisibility()).flatMap(e => {
    e.scrollIntoView({block: 'center', inline: 'center'});
    const words = document.createRange(), seen = [], texts = document.createTreeWalker(e, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) {
        if (texts.currentNode.parentElement.getBoundingClientRect().width > 2) { // not words for a screen reader only
            words.selectNodeContents(texts.currentNode);
            seen.push(...words.getClientRects());
        }
    }
    return seen.filter(r => r.width > 6 && r.height > 6).flatMap(r =>
        [r.left + 3, (r.left + r.right) / 2, r.right - 3].map(x => document.elementFromPoint(x, (r.top + r.bottom) / 2))
            .filter(hit => !e.contains(hit)).map(hit => e.innerText + ' is under ' + (hit ? hit.outerHTML.slice(0, 90) : 'nothing')));
})"""


def check_grades_keep_assignment_types(browser):
    """A grade keeps its type after work leaves To do. A saved quiz is not a submission."""
    try:
        context, page = open_page(browser, "phone", "pnair")
        go(page, "/course/gradebook.php?cid=1")
        quiz = page.locator("table.stem-own tbody tr", has_text="Slope and intercept quiz")
        assert "Not turned in" in quiz.inner_text() and "2 of 4 answered" in quiz.inner_text(), quiz.inner_text()
        context.close()

        # Put completed work in a folder that has closed and excuse another assignment.
        folder = ('a:10:{s:4:"name";s:6:"Week 1";s:2:"id";i:1;s:9:"startdate";i:0;s:7:"enddate";i:1;'
                  's:5:"avail";i:1;s:2:"SH";s:2:"HO";s:6:"colors";s:0:"";s:11:"fixedheight";i:0;'
                  's:10:"grouplimit";a:0:{}s:5:"items";a:1:{i:0;i:1;}}')
        database("UPDATE imas_courses SET blockcnt=1,itemorder='a:5:{i:0;%si:1;i:2;i:2;i:3;i:3;i:4;i:4;i:5;}' WHERE id=1" % folder,
                 "UPDATE imas_assessments SET displaymethod='drill' WHERE id=4",
                 "INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) VALUES (4,1,'A',4,UNIX_TIMESTAMP())")
        context, page = open_page(browser, "phone", "jprice")
        go(page, "/course/gradebook.php?cid=1")
        rows = page.locator("table.stem-own tbody tr")
        closed = rows.filter(has_text="Linear equations practice")
        excused = rows.filter(has_text="Inequalities homework")
        assert closed.is_visible() and closed.locator(".stem-gb-kind").inner_text() == "Homework"
        assert "Excused" in excused.inner_text() and excused.locator(".stem-gb-kind").inner_text() == "Drill"
        assert excused.locator(".stem-todo-go").count() == 0
        assert overflow(page) <= 0
        context.close()
    finally:
        restore()


def check_grades_open_quiz(browser):
    """Saving all the answers is not submitting. A release setting must not change that status."""
    try:
        def grade_row():
            go(page, "/course/gradebook.php?cid=1")
            quiz = page.locator("table.stem-own tbody tr", has_text="Slope and intercept quiz")
            said = " ".join(quiz.inner_text().split())
            assert said.lower().count("not turned in") == 1 and "Continue" in said, said
            assert overflow(page) <= 0
            return said

        context, page = open_page(browser, "phone", "pnair")
        database("UPDATE imas_assessments SET scoresingb='after_take' WHERE id=3",
                 "UPDATE imas_assessment_records SET score=15 WHERE assessmentid=3 AND userid=7")
        hidden = grade_row()
        assert "2 of 4 answered" in hidden and "15 of 40" not in hidden and "%" not in hidden, hidden
        database("UPDATE imas_assessments SET scoresingb='immediately' WHERE id=3")
        released = grade_row()
        assert "15 of 40" in released and "2 of 4 answered" in released, released
        context.close()

        context, page = open_page(browser, "laptop", "jprice")
        quiz_answered(page)
        for release in ("immediately", "after_take"):
            database("UPDATE imas_assessments SET scoresingb='%s' WHERE id=3" % release)
            complete = grade_row()
            assert "4 of 4 answered" in complete and "0 of 40" not in complete, complete
        context.close()
    finally:
        restore()


def check_quiz_after_deadline(browser):
    """A saved quiz can still be handed in via its normal screen. Opening that screen does not submit it."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        quiz_answered(page)
        before = record(3, 4)
        assert before[1] & 1 and not before[1] & 64
        title = "Slope and intercept quiz"
        database("UPDATE imas_assessments SET scoresingb='after_take',enddate=UNIX_TIMESTAMP()-120,reviewdate=2000000000 WHERE id=3")
        for path in ("/index.php", "/course/course.php?cid=1", "/course/gradebook.php?cid=1"):
            go(page, path)
            if "gradebook" in path:
                row = page.locator(".stem-own tbody tr", has_text=title)
                group = row.locator("xpath=preceding-sibling::tr[contains(@class, 'stem-group')][1]")
                assert group.inner_text().strip() == "Missing" and not row.locator(".stem-done-mark").count()
                assert "4 of 4 answered" in row.inner_text() and "%" not in row.inner_text()
            else:
                row = page.locator("li.stem-card", has_text=title)
            assert "Not turned in" in row.inner_text() and not row.get_by_role("link", name="Practice " + title, exact=True).count()
            assert "extension" not in row.inner_text() and "Check LatePass" not in row.inner_text()
            action = "Open quiz before practice " if "gradebook" in path else "Open quiz "
            assert row.get_by_role("link", name=action + title, exact=True).is_visible() and overflow(page) <= 0
            if "gradebook" in path:
                assert "Turn it in first." in row.inner_text() and "Practice doesn’t change your grade." in row.inner_text()
        # Even with passes available, the card should lead to the saved quiz.
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid=4",
                 "UPDATE imas_assessments SET allowlate=11 WHERE id=3")
        go(page, "/index.php")
        pending = page.locator(".stem-missed li", has_text=title)
        assert pending.get_by_role("link", name="Open quiz " + title, exact=True).is_visible()
        assert pending.locator("a[href*='redeemlatepass']").count() == 0
        database("UPDATE imas_students SET latepass=0 WHERE courseid=1 AND userid=4",
                 "UPDATE imas_assessments SET allowlate=1 WHERE id=3")
        # With practice closed, the same page still offers the existing turn-in control.
        database("UPDATE imas_assessments SET reviewdate=0 WHERE id=3")
        go(page, "/course/gradebook.php?cid=1")
        row = page.locator(".stem-own tbody tr", has_text=title)
        assert "practice" not in row.inner_text().lower()
        page.get_by_role("link", name="Open quiz " + title, exact=True).click()
        turn_in = page.get_by_role("button", name="Turn it in now")
        turn_in.wait_for()
        assert record(3, 4) == before, "opening the quiz changed the student's work"
        with page.expect_response(re.compile(r"/endassess\.php")):
            turn_in.click()
        turn_in.wait_for(state="hidden")
        assert record(3, 4)[1] & 64, "the saved answers did not reach the teacher"
        go(page, "/course/gradebook.php?cid=1")
        row = page.locator(".stem-own tbody tr", has_text=title)
        assert row.locator(".stem-done-mark").count() == 1 and "Not turned in" not in row.inner_text()
        context.close()
    finally:
        restore()


def check_submitted_quiz_more_time(browser):
    """A time extension alone does not retract the previous submission."""
    try:
        before = record(3, 5)
        assert before[1] & 64 and not before[1] & 3
        database("UPDATE imas_assessments SET timelimit=600 WHERE id=3",
                 "INSERT INTO imas_exceptions (userid,assessmentid,itemtype,startdate,enddate,timeext)"
                 " SELECT 5,3,'A',0,enddate,15 FROM imas_assessments WHERE id=3")
        context, page = open_page(browser, "laptop", "mchen")
        for path, selector in (("/index.php", ".stem-todo-work"), ("/course/course.php?cid=1", ".stem-todo-work"),
                               ("/course/gradebook.php?cid=1", ".stem-own tbody tr")):
            go(page, path)
            quiz = page.locator(selector, has_text="Slope and intercept quiz")
            said = quiz.inner_text()
            assert "Turned in. More time available." in said and "not turned in" not in said.lower(), said
            assert "Continue" in said
        assert "40 of 40" in said and record(3, 5) == before
        assert "own due date" not in said, said
        staff, teacher = open_page(browser, "phone", "rrivera")
        go(teacher, "/course/gradebook.php?cid=1&stu=5")
        row = teacher.locator("table.stem-stu tbody tr", has_text="Slope and intercept quiz")
        assert "own due date" not in row.inner_text(), row.inner_text()
        database("UPDATE imas_exceptions SET enddate=enddate+86400 WHERE userid=5 AND assessmentid=3 AND itemtype='A'")
        for size in ({"width": 1280, "height": 800}, {"width": 390, "height": 844}):
            page.set_viewport_size(size)
            go(page, "/course/gradebook.php?cid=1")
            assert quiz.inner_text().count("own due date") == 1, quiz.inner_text()
            assert "own due date" in quiz.locator(".stem-grade-date").inner_text()
            assert "Turned in. More time available." in quiz.inner_text() and record(3, 5) == before
            assert overflow(page) <= 0
            teacher.set_viewport_size(size)
            go(teacher, "/course/gradebook.php?cid=1&stu=5")
            assert row.inner_text().count("own due date") == 1
            assert "own due date" in row.locator(".stem-grade-date").inner_text() and overflow(teacher) <= 0
        database("UPDATE imas_exceptions SET islatepass=1 WHERE userid=5 AND assessmentid=3 AND itemtype='A'")
        for viewer, path, line in ((teacher, "/course/gradebook.php?cid=1&stu=5", row), (page, "/course/gradebook.php?cid=1", quiz)):
            go(viewer, path)
            assert line.inner_text().count("1 LatePass used") == 1, line.inner_text()
            assert record(3, 5) == before
        staff.close()
        context.close()
    finally:
        restore()


def check_own_grades(browser):
    """A student's own grades: what is to do, then what is missing, then what is done, each with its next step."""
    for size in SIZES:
        context, page = open_page(browser, size, "jprice")
        go(page, "/course/gradebook.php?cid=1")
        rows = page.locator("table.stem-own tbody tr:not(.stem-group)")
        rows.first.wait_for()
        said = [[row.locator("th").inner_text().strip(), *[" ".join(re.findall(r"\S+", text)[:4]) for text in
                 row.locator(".stem-next > :is(a, button)").evaluate_all("all => all.map(a => a.firstChild.textContent)")]] for row in rows.all()]
        assert said == [["Slope and intercept quiz", "Start"], ["Inequalities homework", "Start"],
                        ["Explain your reasoning", "Ask for more time", "Practice"], ["Linear equations practice", "Read feedback"]], (size, said)
        assert rows.nth(0).locator(".stem-gb-kind").inner_text() == "Quiz", size
        assert rows.nth(1).locator(".stem-gb-kind").inner_text() == "Homework", size
        assert "Type and due date" in page.locator("table.stem-own thead").text_content()
        assert "11:59 PM" in rows.nth(0).locator(".stem-grade-date").inner_text().replace(chr(0xa0), " ")
        if size == "phone":
            assert rows.nth(2).locator(".stem-grade-date").bounding_box()["height"] <= 26, "short details should fit on one line"
        assert rows.nth(2).locator(".stem-practice-rule").inner_text() == "Practice doesn’t change your grade.", size
        for button in rows.locator(".stem-practice").all():
            assert button.bounding_box()["height"] >= 44, "%s: %s is a small target" % (size, button.inner_text())
        box = page.locator(".stem-sofar-box")
        assert "67% so far" in box.inner_text() and "40 of 60 points" in box.inner_text(), box.inner_text()
        rule = box.get_by_text("Missing work counts as 0.")
        assert not rule.is_visible(), size + ": the rules stand in the open"
        box.locator("summary").click()
        assert rule.is_visible(), size + ": the rules are nowhere"
        assert overflow(page) <= 0, size
        rows.nth(3).get_by_role("link", name="Read feedback").click()
        page.locator("#qwrap4 .gb-teachersaid").wait_for()
        go(page, "/course/gradebook.php?cid=1")
        assert "aid=3" in rows.nth(0).get_by_role("link", name="Start").get_attribute("href")
        go(page, "/index.php")
        assert page.locator("h1").inner_text() == "To do", page.locator("h1").inner_text()
        assert page.locator(".stem-state").inner_text() == "2 assignments, all due in the next 7 days", page.locator(".stem-state").inner_text()
        assert "40 of 50 (80%)" in page.locator(".stem-comments").inner_text(), "the feedback does not say which score it is about"
        context.close()


def check_row_links_reachable(browser):
    """Where a whole row opens the work, every other link and button in it still takes its own press, Use LatePass first.

    Gives LatePasses and moves due dates, so it restores the seed data when it's done."""
    hour = "UNIX_TIMESTAMP()-3600"
    try:
        restore()
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid IN (4,7)",
                 "UPDATE imas_assessments SET allowlate=11,enddate=%s WHERE id IN (1,2)" % hour,
                 "UPDATE imas_assessments SET allowlate=0 WHERE id=3",
                 "UPDATE imas_assessment_records SET status=status|128 WHERE assessmentid=1 AND userid=4",  # work can be added
                 "INSERT INTO imas_gbitems (courseid,name,points,showdate,gbcategory,cntingb,rubric,tutoredit,outcomes) VALUES "
                 "(1,'Notebook check',20,1766000000,0,1,0,0,'')",
                 "INSERT INTO imas_grades (gradetype,gradetypeid,userid,score,feedback) "
                 "SELECT 'offline',id,4,15,'<p>Neat notes.</p>' FROM imas_gbitems WHERE name='Notebook check'")
        for size in SIZES:
            context, page = open_page(browser, size, "jprice")
            for width in (360, 390) if size == "phone" else (SIZES[size][0],):
                page.set_viewport_size({"width": width, "height": SIZES[size][1]})
                go(page, "/course/gradebook.php?cid=1")
                rows = page.locator("table.stem-own tbody")
                words = rows.inner_text()
                for name in ("Use LatePass", "Attach Work", "Read feedback", "Ask for more time", "Practice"):
                    assert name in words, "%s is not on the page, so it is not checked: %s" % (name, words)
                assert page.get_by_text("Practice doesn’t change your grade.", exact=True).is_visible(), width
                assert rows.evaluate(COVERED) == [], (width, rows.evaluate(COVERED))
                if size == "phone":
                    for link in rows.get_by_role("link", name=re.compile("Use LatePass|Attach Work")).all():
                        assert link.bounding_box()["height"] >= 44, "%d: %s is a small target" % (width, link.inner_text())
                # a slip beside Use LatePass opens nothing; elsewhere the row still opens its work
                for name, opens in (("Explain your reasoning", False), ("Slope and intercept quiz", True)):
                    row = rows.locator("tr", has_text=name)
                    row.scroll_into_view_if_needed()
                    hit = row.evaluate("""row => { const r = row.querySelector('td[data-label=Due], td:nth-of-type(2)').getBoundingClientRect();
                        return !!document.elementFromPoint(r.right - 4, r.top + r.height / 2).closest('a') }""")
                    assert hit == opens, "%d %s: the rest of the row %s" % (width, name, "opens work" if hit else "is dead")
                assert overflow(page) <= 0, width
            for path in ("/index.php", "/course/course.php?cid=1"):
                go(page, path)
                assert page.locator("#centercontent, .midwrapper").first.evaluate(COVERED) == [], (size, path)
            go(page, "/course/gradebook.php?cid=1")
            use = page.locator("table.stem-own tr", has_text="Explain your reasoning").get_by_role("link", name="Use LatePass")
            use.tap() if size == "phone" else use.click()
            page.wait_for_url("**/redeemlatepass.php?*aid=2*")
            context.close()
            context, page = open_page(browser, size, "rrivera")
            for path in ("/index.php", "/course/course.php?cid=1", "/course/gradebook.php?cid=1", "/course/gradebook.php?cid=1&stu=4"):
                go(page, path)
                under = page.locator("#centercontent, .midwrapper").first.evaluate(COVERED)
                assert under == [], (size, path, under)
            context.close()
    finally:
        restore()


def check_own_feedback(browser):
    """A student's own work: the wrong question stands open, right ones take a line, and the way on is practice.

    Changes when one quiz can be read, so it restores the seed data when it's done."""
    try:
        restore()
        database("UPDATE imas_assessments SET viewingb='after_take' WHERE id=3")
        for size in SIZES:  # a quiz not turned in shows no attempt, and its dates can still be read
            context, page = open_page(browser, size, "pnair")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=3&uid=7")
            page.locator(".gb-more > summary").click()
            page.locator(".gb-more").get_by_text("Due:").wait_for()
            assert page.locator(".gb-questions").count() == 0, "this quiz shows an attempt, so the case is not checked"
            context.close()
    finally:
        restore()
    context, page = open_page(browser, "phone", "jprice")
    page.set_viewport_size({"width": 360, "height": 800})
    go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=4")
    page.locator(".gb-rightall").click()
    page.locator(".gb-unfold").first.wait_for()
    for heading in page.locator(".gb-right > .headerpane").all():
        box, show = heading.bounding_box(), heading.locator(".gb-unfold").bounding_box()
        assert box["y"] - 1 <= show["y"] and show["y"] + show["height"] <= box["y"] + box["height"] + 1 \
            and show["x"] + show["width"] <= box["x"] + box["width"], "360: Show leaves its box: %s %s" % (box, show)
        ends = heading.locator("strong").last.bounding_box()
        assert ends["x"] + ends["width"] <= show["x"], "360: Show stands on the score"
    context.close()
    for size in SIZES:
        context, page = open_page(browser, size, "jprice")
        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=4")
        top = page.locator(".gb-yourscore")
        top.wait_for()
        words = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", top.inner_text())
        assert "4 of 5 right" in words and "See question 4" in words, "%s: %s" % (size, words)
        folds = page.locator(".gb-unfold")
        assert folds.count() == 4 and page.locator(".gb-folded").count() == 4, size + ": right answers are not folded"
        assert page.locator("#questionwrap3").is_visible(), size + ": the wrong answer is folded"
        assert page.locator("#qwrap4 .keybtn").is_visible(), size + ": no way to the right answer"
        # what to look at again comes first, with the teacher's words before the way to the answer and one filled button
        assert [plain(head).strip() for head in page.locator(".gb-group").all()] == ["To look at again (1)", "Right (4)"], size
        note, key = page.locator("#qwrap4 .gb-teachersaid"), page.locator("#qwrap4 .keybtn")
        assert "Teacher feedback on this assignment" in plain(page.locator("#fblbltop")), size
        assert "Teacher feedback on question 4" in plain(note), size
        practice = page.locator("#qwrap4 .gb-practice")
        assert note.bounding_box()["y"] < practice.bounding_box()["y"] < key.bounding_box()["y"], size
        assert note.bounding_box()["y"] < key.bounding_box()["y"], size + ": the answer is offered before the hint"
        assert note.bounding_box()["y"] < page.locator("#questionwrap3").bounding_box()["y"], size + ": the note is below all the choices"
        if size == "phone":
            assert note.bounding_box()["y"] + note.bounding_box()["height"] < SIZES[size][1], "the question note starts off screen"
        assert not page.locator("#questionwrap3 input[type=radio]:visible").count(), "a saved answer looks editable"
        assert [plain(button) for button in page.locator(".gbmainview .primary").all()] == ["Practice question 4"], size
        assert page.locator("#qwrap4 .gb-picked").count() == 1, size + ": nothing says which choice was picked"
        key.click()
        assert page.locator("#qkey3 [id^=ans]").is_visible(), size + ": Show answer shows nothing"
        first = page.locator("#questionwrap0")
        right = page.locator(".gb-rightall")
        assert right.bounding_box()["y"] > page.locator("#qwrap4").bounding_box()["y"], size + ": right answers come first"
        assert not first.is_visible() and not folds.first.is_visible(), size
        right.click()
        assert folds.first.is_visible() and not first.is_visible(), size
        folds.first.click()
        assert first.is_visible() and folds.first.get_attribute("aria-expanded") == "true", size + ": Show shows nothing"
        assert "Your answer:" in first.inner_text() and page.locator("#qwrap1 .keybtn:visible").count() == 0, first.inner_text()
        top.get_by_role("link", name="See question").click()
        page.wait_for_function("Math.abs(document.getElementById('qwrap4').getBoundingClientRect().top) < innerHeight")
        details = page.locator(".gb-more > summary")
        assert details.bounding_box()["y"] > page.locator("#qwrap5").bounding_box()["y"], size + ": details stand in the way"
        assert overflow(page) <= 0, size
        practice = page.get_by_role("link", name="Practice the whole assignment")
        practice.click()
        page.get_by_role("button", name="Practice").first.wait_for()
        assert "/assess2/" in page.url and "aid=1" in page.url, page.url
        context.close()


def check_other_try_stays(browser):
    """A student who opens another try of a question still has it before them: it does not go into a closed group or fold.

    Adds tries to one student's work, so it restores the seed data when it's done."""
    try:
        restore()
        work = record(1, 4)[2]
        fifth, first = work["assess_versions"][0]["questions"][4], work["assess_versions"][0]["questions"][0]
        # question 5 is right and has the teacher's note on the try that counts; the other has neither
        for question in (fifth, first):
            other = json.loads(json.dumps(question["question_versions"][0]))
            other["tries"][0][0].update(raw=0, stuans="2", stuansval="2")
            question["question_versions"].append(other)
        fifth["question_versions"][0]["feedback"] = "<p>Good, and say why.</p>"
        database("UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=1 AND userid=4"
                 % zlib.compress(json.dumps(work).encode()).hex())
        for size in SIZES:
            context, page = open_page(browser, size, "jprice")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=4")
            page.locator(".gb-rightall").wait_for()

            def places():
                return [plain(head).strip() for head in page.locator(".gb-group").all()] \
                    + page.locator("[id^=qwrap]").evaluate_all("all => all.map(q => q.id)")

            def choose(question, version):
                page.locator("#qselect%d" % (question - 1)).click()
                page.locator("#qselect%d_%d" % (question - 1, version - 1)).click()
                page.wait_for_function("([id, n]) => document.getElementById(id).textContent.replace(/[\\u2068\\u2069]/g, '').includes('ersion ' + n)",
                                       arg=["qselect%d" % (question - 1), version])
                assert page.locator("#questionwrap%d" % (question - 1)).is_visible(), \
                    "%s: question %d went away when try %d was chosen" % (size, question, version)
                assert places() == before, (size, before, places())
                assert "4 of 5 right" in plain(page.locator(".gb-yourscore")), size

            before = places()
            assert before == ["To look at again (2)", "Right (3)", "qwrap4", "qwrap5", "qwrap1", "qwrap2", "qwrap3"], (size, before)
            choose(5, 2)
            choose(5, 1)
            page.locator(".gb-rightall").click()
            choose(1, 2)
            choose(1, 1)
            assert overflow(page) <= 0, size
            context.close()
    finally:
        restore()


def check_feedback_on_paper_work(browser):
    """Feedback on a grade typed in for work on paper opens from the student's Grades."""
    try:
        restore()
        database("INSERT INTO imas_gbitems (id,courseid,name,points,showdate,gbcategory,outcomes) VALUES (71,1,'Paper quiz',10,1,0,'')",
                 "INSERT INTO imas_grades (id,gradetype,gradetypeid,userid,score,feedback) VALUES (72,'offline',71,4,8,'<p>Neat work.</p>')")
        for size in SIZES:
            context, page = open_page(browser, size, "jprice")
            go(page, "/course/gradebook.php?cid=1")
            read = page.locator("table.stem-own tbody tr", has_text="Paper quiz").get_by_role("button", name="Read feedback")
            assert read.get_attribute("onclick") == "return showfb(72,'O')", (size, read.get_attribute("onclick"))
            read.click()
            words = page.frame_locator("#GB_window iframe").get_by_text("Neat work.")
            words.or_(page.get_by_text("Neat work.")).first.wait_for()
            context.close()
    finally:
        restore()


def check_no_credit_said_alike(browser):
    """Under the least score the teacher asks for, the home page and the class page say what Grades says."""
    try:
        restore()
        for least, says in ((45, "No credit"), (10090, "No credit"), (40, "40 of 50 (80%)"), (10080, "40 of 50 (80%)")):
            database("UPDATE imas_assessments SET minscore=%d WHERE id=1" % least,
                     "UPDATE imas_assessments SET defattempts=1 WHERE id=1")  # no tries left, so it is finished
            context, page = open_page(browser, "phone", "jprice")
            go(page, "/course/gradebook.php?cid=1")
            row = page.locator("table.stem-own tbody tr", has_text="Linear equations practice")
            assert says in row.inner_text(), (least, row.inner_text())
            for where, card in (("/index.php", ".stem-comments"), ("/course/course.php?cid=1", ".stem-finished")):
                go(page, where)
                words = page.locator(card, has_text="Linear equations practice").inner_text()
                assert says in words and ("40 of 50" in words) == ("40 of 50" in says), (least, where, words)
            context.close()
    finally:
        restore()


def record(aid, uid):
    """What the database holds for one student's work: the score, the status and the work itself, and how often it was logged."""
    score, status, packed = database(ask="SELECT score,status,HEX(scoreddata) FROM imas_assessment_records WHERE "
                                         "assessmentid=%d AND userid=%d" % (aid, uid))[0]
    logged = database(ask="SELECT COUNT(*) FROM imas_teacher_audit_log WHERE action='Change Grades' AND itemid=%d" % aid)[0][0]
    return float(score), status, json.loads(zlib.decompress(bytes.fromhex(packed))), logged


def check_save_once(browser):
    """However often one save is sent, there is one score, one comment and one log entry, the same as from a single save.

    Changes scores, so it restores the seed data when it's done."""
    everyone = "SELECT assessmentid,userid,score,status,lastchange,MD5(scoreddata) FROM imas_assessment_records " \
        "WHERE NOT (assessmentid=2 AND userid=7) ORDER BY assessmentid,userid"
    send = """([number, score]) => window.$.ajax({url: 'gbsave.php?cid=1&aid=2&uid=7', type: 'POST', dataType: 'json',
        data: {scores: JSON.stringify({'0-0-0-0': score}), feedback: JSON.stringify({'0-0-0': '<p>Good start.</p>'}),
               practice: 0, save: 'abcdefgh12-' + number}}).then(answer => answer)"""
    screen = "/assess2/gbviewassess.php?cid=1&aid=2&uid=7"

    def grade(page):
        page.locator("#scorebox0").fill("7")
        page.get_by_role("button", name="Add feedback").click()
        page.locator(".scoredetails .fbbox").first.click()
        page.keyboard.type("Good start.")
        save_here(page)

    try:
        restore()
        others = database(ask=everyone)
        attempts = record(2, 7)[2]
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, screen)
        grade(page)
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        once = record(2, 7)
        assert once[0] == 7 and once[3] == 1, once
        go(page, "/course/gradebook.php?cid=1")
        book = page.locator("#myTable").inner_text()
        context.close()
        same = lambda work: {**work, "gbsaves": None}  # which saves were seen is the one thing that may differ

        # the server records a save whose answer is lost; the page says so, and trying again changes nothing more
        for lost in ("fails", "never comes"):
            restore()
            context, page = open_page(browser, "phone", "rrivera")
            page.clock.install()
            sent = []

            def answer(route):
                sent.append(route.request.post_data)
                if len(sent) > 1:
                    route.continue_()
                    return
                route.fetch()  # the server has it
                if lost == "fails":
                    route.abort()
            page.route("**/gbsave.php*", answer)
            go(page, screen)
            page.locator("#scorebox0").wait_for()
            grade(page)
            if lost == "fails":
                page.locator(".gb-saved", has_text="Not saved").wait_for()
            else:
                page.wait_for_function("document.querySelector('.gb-savebar').textContent.includes('Saving')")
                assert page.locator(".gb-savebar button").count() == 1, "more than the pressed button shows during a save"
                assert page.evaluate("document.querySelector('#scorebox0').closest('[inert]') !== null"), \
                    "a score can be changed while it is on its way"
                page.clock.run_for(7000)
                assert "Slow connection. Your score is kept on this page until it is saved." in page.locator(".gb-savebar").inner_text(), page.locator(".gb-savebar").inner_text()
                assert page.get_by_role("button", name="Try again").count() == 0, "asked to send it again too soon"
                page.clock.run_for(10000)
            page.get_by_role("button", name="Try again").click()
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert len(sent) == 2 and re.findall(r'name="save"\s+(\S+)', sent[0]) == re.findall(r'name="save"\s+(\S+)', sent[1]) != [], \
                "the second try is not marked as the same save"
            again = record(2, 7)
            assert again[0] == once[0] and again[1] == once[1] and again[3] == 1, (lost, again[0], again[1], again[3])
            assert same(again[2]) == same(once[2]), "sending it twice left something else: " + lost
            assert [len(v["questions"][0]["question_versions"]) for v in again[2]["assess_versions"]] == \
                [len(v["questions"][0]["question_versions"]) for v in attempts["assess_versions"]], "an extra attempt"
            assert page.locator("#scorebox0").input_value() == "7"
            context.close()

        # the same save four times at once, then a later one, then the first arriving late
        restore()
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, screen)
        page.locator("#scorebox0").wait_for()
        answers = page.evaluate("async () => Promise.all([1, 1, 1, 1].map(n => (%s)([n, 0.7])))" % send)
        assert [float(a["gbscore"]) for a in answers] == [7] * 4 and record(2, 7)[3] == 1, answers
        assert same(record(2, 7)[2]) == same(once[2]), "four copies at once left something else"
        go(page, "/course/gradebook.php?cid=1")
        assert page.locator("#myTable").inner_text() == book, "the gradebook is not what one save leaves"
        go(page, screen)
        page.locator("#scorebox0").wait_for()
        assert float(page.evaluate(send, [2, 0.9])["gbscore"]) == 9
        assert float(page.evaluate(send, [1, 0.7])["gbscore"]) == 9, "an old save undid a newer one"
        assert (record(2, 7)[0], record(2, 7)[3]) == (9, 2)
        assert database(ask=everyone) == others, "another student's work changed"
        context.close()
    finally:
        restore()


def check_grading_run(browser):
    """Enter and the filled button save a score and open the next student, who is told of it; an empty box is never a 0.

    Changes scores, so it restores the seed data when it's done."""
    try:
        for size in ("laptop", "phone"):
            restore()
            context, page = open_page(browser, size, "rrivera")
            sent = []
            page.on("request", lambda request: "gbsave.php" in request.url and sent.append(request.post_data))
            go(page, "/course/report-ungraded.php?cid=1")
            page.locator(".stem-waiting a", has_text="Noah Kim").click()
            box, bar = page.locator("#scorebox0"), page.locator(".gb-savebar")
            box.wait_for()
            untouched = record(2, 11)
            main = bar.locator("button.primary")
            # nothing given: neither Enter nor the button saves, and the way past is a link
            box.press("Enter")
            box.fill("5")
            box.fill("")
            box.press("Enter")
            assert main.is_disabled() and "Give a score first" in bar.inner_text() and sent == [], "an empty score was sent"
            # a comment can be saved without a score, and that stays here: it does not go on past an answer with no score
            page.get_by_role("button", name="Add feedback").click()
            page.locator(".scoredetails .fbbox").first.click()
            page.keyboard.type("See me.")
            assert main.inner_text() == "Save" and main.is_enabled(), "a comment with no score cannot be saved, or is passed by"
            assert "1 answer still needs a score" in plain(bar), plain(bar)
            page.locator(".gb-skip").click()
            page.get_by_role("dialog").get_by_role("button", name="Leave without saving").click()
            page.wait_for_url("**uid=7&from=waiting&of=4")
            assert sent == [] and record(2, 11) == untouched, "skipping stored something"
            # Enter in the box
            box.wait_for()
            box.fill("7")
            assert "Lucas Ortega" in main.get_attribute("aria-label"), main.get_attribute("aria-label")
            assert "Next: Lucas Ortega" in plain(bar), "the next student's name reads as this one's"
            box.press("Enter")
            page.wait_for_url("**uid=9&from=waiting&of=4")
            told = page.locator(".gb-saved", has_text="Change this score")
            told.wait_for()
            assert "Saved Priya Nair. Score in gradebook: 7 of 10." in plain(told) and record(2, 7)[0] == 7, plain(told)
            assert "1 of 4 graded" in plain(page.locator(".gb-left")) and overflow(page) <= 0
            assert box.evaluate("box => box === document.activeElement") == (size == "laptop"), "the keyboard does not go on"
            page.keyboard.press("Enter")
            assert box.input_value() == "" and len(sent) == 1, "a second Enter saved the next student"
            assert "was=" not in page.url, "loading the page again would say it again"
            # a picked score, then Enter, with the comment box out for a teacher who writes comments
            page.get_by_role("button", name="Add feedback").click()
            page.locator(".scoredetails .fbbox").first.click()
            page.keyboard.type("Look again.")
            half = page.get_by_role("button", name="Half credit")
            half.click()
            assert half.get_attribute("aria-pressed") == "true" and box.input_value() == "5"
            half.press("Enter")
            page.wait_for_url("**uid=10&from=waiting&of=4")
            told.wait_for()
            assert "Saved Lucas Ortega. Score in gradebook: 5 of 10." in plain(told) and record(2, 9)[0] == 5, plain(told)
            assert page.locator(".scoredetails .fbbox").first.is_visible(), "the comment box closed for a teacher who comments"
            # back to the score just given, changed, and on again
            page.get_by_role("link", name="Change this score").click()
            page.wait_for_url("**uid=9&from=waiting&av=0&qv=0&of=4")
            page.wait_for_function("document.querySelector('#scorebox0')?.value === '5'")
            box.fill("6")
            main.click()
            page.wait_for_url("**uid=11&from=waiting&of=4")
            assert record(2, 9)[0] == 6
            for who, score in ((11, "0"), (10, "10")):
                box.wait_for()
                box.fill(score)
                page.wait_for_function("!document.querySelector('.gb-savebar button.primary').disabled")
                main.click()
                if who == 11:
                    page.wait_for_url("**uid=10&from=waiting&of=4")
            bar.get_by_text("That was the last one waiting.").wait_for()
            assert (record(2, 11)[0], record(2, 10)[0]) == (0, 10)
            assert main.inner_text() == "Back to Grade work"
            main.click()
            page.get_by_text("Nothing is waiting for you to grade.").wait_for()
            context.close()
    finally:
        restore()


def check_grading_reach(browser):
    """On the first written response, both score methods and Add feedback clear the fixed controls."""
    context, page = open_page(browser, "phone", "rrivera")
    try:
        for width in (320, 360, 390):
            page.set_viewport_size({"width": width, "height": 844})
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7")
            group = page.locator(".gb-quick").first
            group.wait_for()
            page.evaluate("document.fonts.ready")
            assert group.get_attribute("role") == "group" and "Score" in group.get_attribute("aria-label")
            buttons = group.locator("button").all()
            assert len(buttons) == 3 and overflow(page) <= 0, width
            limit = page.locator(".gb-savebar").bounding_box()["y"]
            targets = buttons + [page.locator("#scorebox0"), page.get_by_role("button", name="Add feedback").first]
            menu = page.locator("#qmore0")
            assert menu.evaluate("""el => {
                const s = getComputedStyle(el);
                return parseFloat(s.borderTopWidth) >= 1 && s.borderTopStyle === "solid" &&
                    s.borderTopColor !== "rgba(0, 0, 0, 0)";
            }"""), (width, "invisible question menu outline")
            targets.append(menu)
            for target in targets:
                box = target.bounding_box()
                assert min(box["height"], box["width"]) >= 44, (width, box)
                assert 0 <= box["y"] and box["y"] + box["height"] <= limit, (width, box, limit)
                assert target.evaluate("""el => {
                    const r = el.getBoundingClientRect();
                    return [r.top + 3, r.bottom - 3].every(y =>
                        el.contains(document.elementFromPoint(r.left + r.width / 2, y)));
                }"""), (width, target.inner_text())
            box = page.locator("#scorebox0")
            for value, message in (("10,5", "Above full credit"), ("8/10", "Enter a number")):
                box.fill(value)
                help_text = page.locator("#scorehelp0")
                assert message in help_text.inner_text()
                assert help_text.evaluate("""e => {
                    const r = e.getBoundingClientRect();
                    return r.top >= 0 && r.bottom <= document.querySelector(".gb-savebar").getBoundingClientRect().top;
                }"""), (width, message, help_text.bounding_box())
                assert box.evaluate("e => e.checkValidity()") == (value == "10,5")
            box.fill("")
        for width, height in ((320, 568), (360, 640), (390, 720)):
            page.set_viewport_size({"width": width, "height": height})
            tab_through(page, "quick scores %d" % width, {"No credit", "Half credit", "Full credit", "scorebox0", "Add feedback"})
            assert overflow(page) <= 0, (width, height)
    finally:
        context.close()


def check_choose_waiting_student(browser):
    """The progress row opens the grading list and protects a score in progress."""
    for size, width in (("phone", 320), ("phone", 390), ("laptop", 1280)):
        context, page = open_page(browser, size, "rrivera")
        try:
            page.set_viewport_size({"width": width, "height": SIZES[size][1]})
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=11&from=waiting&of=4")
            choose = page.locator(".gb-left").get_by_role("link", name="Choose student")
            choose.wait_for()
            assert overflow(page) <= 0 and choose.bounding_box()["height"] >= 44, width
            for action in (choose, page.locator(".gb-skip")):
                assert action.evaluate("""e => {
                    const r = e.getBoundingClientRect(), style = getComputedStyle(e);
                    return r.height >= 44 && r.width >= 44 && style.borderTopStyle === 'solid' &&
                        parseFloat(style.borderTopWidth) >= 1;
                }"""), (width, action.inner_text())
            assert choose.evaluate("""e => {
                const r = e.getBoundingClientRect();
                return [r.top + 2, r.bottom - 2].every(y => e.contains(document.elementFromPoint(r.x + r.width/2, y)));
            }"""), width
            page.locator("#scorebox0").fill("7")
            choose.click()
            page.get_by_role("dialog").get_by_role("button", name="Stay", exact=True).click()
            assert page.locator("#scorebox0").input_value() == "7"
            choose.click()
            page.get_by_role("dialog").get_by_role("button", name="Leave without saving").click()
            page.wait_for_url("**/course/report-ungraded.php?cid=1&of=4")
            rows = page.locator(".stem-waiting li")
            assert rows.count() == 4, width
            rows.filter(has_text="Priya Nair").get_by_role("link").first.click()
            page.wait_for_url("**/gbviewassess.php?*uid=7&from=waiting*")
            page.locator(".gb-head h1").filter(has_text="Priya Nair").wait_for()
            assert "Priya Nair" in plain(page.locator("h1"))

            # Two already graded and four still waiting. Either list route should keep the total.
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&from=waiting&of=6")
            choose.wait_for()
            assert "2 of 6 graded" in plain(page.locator(".gb-left"))
            choose.click()
            page.wait_for_url("**/course/report-ungraded.php?cid=1&of=6")
            assert "of=6" in page.locator(".stem-waiting-head a.abutton").first.get_attribute("href")
            rows.filter(has_text="Noah Kim").get_by_role("link").first.click()
            page.locator(".gb-head h1").filter(has_text="Noah Kim").wait_for()
            assert "2 of 6 graded" in plain(page.locator(".gb-left"))
        finally:
            context.close()


def check_save_when_choosing_student(browser):
    """Saving while leaving the first student keeps that grade in the round's progress."""
    def check_return(via, save_first):
        context, page = open_page(browser, "phone", "rrivera")
        try:
            go(page, "/course/report-ungraded.php?cid=1")
            page.locator(".stem-waiting a", has_text="Noah Kim").click()
            page.locator("#scorebox0").fill("7")
            if save_first:
                save_here(page)
                page.locator(".gb-saved", has_text=SAVED).wait_for()
            if via == "choose":
                page.get_by_role("link", name="Choose student").click()
            elif via == "breadcrumb":
                page.locator(".breadcrumb a", has_text="Grade work").click()
            else:
                page.locator(".gb-more-top > summary").click()
                page.locator(".gb-more-top").get_by_role("button", name="Back to Grade work").click()
            if not save_first:
                page.get_by_role("dialog").get_by_role("button", name="Save", exact=True).click()
            page.wait_for_url("**/course/report-ungraded.php?cid=1&of=4")
            assert record(2, 11)[0] == 7 and page.locator(".stem-waiting li").count() == 3
            page.locator(".stem-waiting a", has_text="Priya Nair").click()
            page.locator(".gb-head h1").filter(has_text="Priya Nair").wait_for()
            assert "1 of 4 graded" in plain(page.locator(".gb-left"))
            assert page.locator(".breadcrumb a", has_text="Grade work").get_attribute("href").endswith("cid=1&of=4")
            assert page.evaluate("window.exiturl").endswith("cid=1&of=4")
        finally:
            context.close()

    try:
        for route in ("choose", "breadcrumb", "menu"):
            for save_first in (False, True):
                restore()
                check_return(route, save_first)
    finally:
        restore()


def check_grading_stands_still(browser):
    """What a grader presses stays where it was: the note about the last save, and a slow save, take room that was there.
    From the first moment of a save the bar names whose score it is.

    Changes scores, so it restores the seed data when it's done."""
    def places(page):
        return [page.locator(one).first.bounding_box()["y"] for one in (".gb-savebar .primary", ".gb-quick button", ".gb-skip")]

    def skip(page):
        return page.locator(".gb-skip").bounding_box()

    try:
        restore()
        for size in SIZES:
            for width in ((320, 360, 390) if size == "phone" else (SIZES[size][0],)):
                context, page = open_page(browser, size, "rrivera")
                page.set_viewport_size({"width": width, "height": SIZES[size][1]})
                there = "/assess2/gbviewassess.php?cid=1&aid=2&uid=9&from=waiting&of=4"
                go(page, there)
                page.locator(".gb-skip").wait_for()
                page.wait_for_timeout(300)
                plainly = places(page)
                if size == "laptop":
                    assert "Enter in score box saves changes" in plain(page.locator("#qwrap1 .gb-enter:visible"))
                go(page, there + "&was=2-7-0-0")
                page.get_by_role("link", name="Change this score").wait_for()
                page.wait_for_timeout(300)
                assert places(page) == plainly, "%s %d: the note moves the buttons: %s %s" % (size, width, plainly, places(page))
                assert "Give a score first" in plain(page.locator(".gb-savebar")), "a save hid what the next score needs"
                assert page.locator(".gb-saved").evaluate("e => e.getAttribute('role') === 'status' && e.scrollWidth <= e.clientWidth + 1"), size
                tick, change = page.locator(".gb-saved .stem-done-mark").bounding_box(), page.locator(".gb-change")
                assert abs(tick["width"] - tick["height"]) < 1, (size, width, "the tick is squeezed", tick)
                assert change.evaluate("""e => { const a = document.createRange(); a.selectNodeContents(e.previousElementSibling);
                    const words = [...a.getClientRects()].pop(), link = e.getClientRects()[0];
                    return link.top > words.bottom - 4 || link.left - words.right >= 4; }"""), (size, width, "the link runs into the words")
                receipt = page.locator(".gb-saved").bounding_box()
                card = page.locator("#qwrap1").bounding_box()
                assert receipt["x"] >= card["x"] - 1 and receipt["width"] <= card["width"] + 2, (width, card, receipt)
                assert receipt["x"] + receipt["width"] <= card["x"] + card["width"] + 1, (width, card, receipt)
                if size == "phone":
                    assert page.locator(".gb-change").bounding_box()["height"] >= 44, "Change this score is too low for a finger"
                    assert receipt["y"] + receipt["height"] + 12 <= plainly[0] + 1, (width, receipt, plainly)
                    assert change.evaluate("""e => {
                        const r = e.getBoundingClientRect();
                        return [r.top + 2, r.bottom - 2].every(y =>
                            e.contains(document.elementFromPoint(r.x + r.width/2, y)));
                    }"""), (width, "Change this score is covered")
                assert overflow(page) <= 0, (size, width)
                # the first change here ends the note about the last student
                page.locator("#scorebox0").fill("7")
                page.locator(".gb-nextname").wait_for()
                assert "Saved" not in plain(page.locator(".gb-savebar")) and page.locator(".gb-savebar .stem-done-mark").count() == 0, \
                    (size, width, "a score that is not saved stands beside Saved", plain(page.locator(".gb-savebar")))
                now, scrolled = places(page), page.evaluate("scrollY")  # fill() scrolls first; the bar stays at the foot of the window
                assert page.locator(".gb-nextname").bounding_box()["width"] > 40, (size, width)
                assert [now[0], now[1] + scrolled, now[2]] == plainly, "%s %d: the first change moves the buttons: %s %s" % (size, width, plainly, now)

                page.clock.install()
                held = []
                page.route("**/gbsave.php*", lambda route: held.append(route))
                go(page, there)
                page.locator("#scorebox0").fill("7")
                assert "Next: " in plain(page.locator(".gb-savebar")), "nothing says who comes next"
                if size == "laptop":
                    assert "Enter in score box: Save and next" in plain(page.locator("#qwrap1 .gb-enter:visible"))
                at, stood = skip(page), places(page)
                main = page.locator(".gb-savebar button.primary").bounding_box()
                page.mouse.click(main["x"] + main["width"] / 2, main["y"] + main["height"] / 2)  # click() scrolls first
                page.clock.run_for(1000)
                bar = page.locator(".gb-savebar")
                assert "Saving Lucas Ortega’s score" in plain(bar), "nothing says what is being saved: " + plain(bar)
                assert page.locator(".gb-skip").get_attribute("href") is None, "a score on its way can be passed by"
                assert (skip(page), places(page)) == (at, stood), "%s %d: the save moves the buttons" % (size, width)
                page.clock.run_for(5000)
                assert "Your score is kept on this page" in plain(bar) and (skip(page), places(page)) == (at, stood), (size, width, plain(bar))
                assert "Retry in" in plain(bar)
                assert "Retry in" in plain(bar.locator(".gb-saved")), "countdown should be beside the save message"
                assert "Try again" in bar.locator("button.primary:disabled small:visible").inner_text(), "name the manual retry action"
                assert "seconds so far" in bar.locator(".gb-wait-time:visible").inner_text(), "keep elapsed time with the countdown"
                assert "you can choose Try again" in plain(bar.locator(".gb-saved .sr-only"))
                assert not page.locator(".gb-left .gb-choose").get_attribute("href"), "the teacher can leave a pending save"
                assert re.search(r"Retry in\W+[1-5]\W+s if needed", plain(bar)), plain(bar)
                assert page.get_by_role("button", name="Try again").count() == 0
                page.clock.run_for(5000)
                assert page.get_by_role("button", name="Try again").is_enabled() and places(page) == stood, (size, width)
                assert len(held) == 1 and overflow(page) <= 0, (size, width)
                held[0].abort()  # let go it would be saved, and the next size finds the student graded
                context.close()
    finally:
        restore()


ANSWER_SAID = r"""() => [...document.querySelectorAll(".gb-questions li")].filter(li => li.checkVisibility({visibilityProperty: true}) &&
        (li.querySelector(":scope > input:checked") || li.querySelector(".gb-keymark"))).map(li => {
    const words = [...li.querySelectorAll(":scope > :is(.gb-picked, .gb-keymark)")], label = li.querySelector("label").getBoundingClientRect();
    return words.length > 0 && words.every(w => /answer/.test(w.innerText) && w.getBoundingClientRect().width > 40)
        && words[0].getBoundingClientRect().left - label.right <= 24;
})"""


def check_answers_say_whose(browser):
    """Beside a picked choice stands whose answer it is, beside the right one that it is right, and every question's heading
    says how it went, with the score straight after it. Reading, a teacher's note has as much room over it as under it."""
    for size in SIZES:
        for user, uid in (("rrivera", 4), ("rrivera", 6), ("dbrooks", 6), ("jprice", 4)):
            context, page = open_page(browser, size, user)
            go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=%d" % uid)
            page.locator(".gb-questions .headerpane").first.wait_for()
            for group in page.locator(".gb-rightall").all():
                group.click()
            folded = page.locator('.gb-unfold[aria-expanded="false"]:visible')
            while folded.count():
                folded.first.click()
            page.wait_for_timeout(300)
            said = page.evaluate(ANSWER_SAID)
            assert len(said) >= 2 and all(said), (size, user, uid, said)
            whose = "Student’s answer" if user == "rrivera" else "Your answer"
            assert whose in page.locator(".gb-picked").first.inner_text(), (user, page.locator(".gb-picked").first.inner_text())
            choices = page.locator(".gb-questions ul.nomark.stem-cards:not(.stem-chips,.stem-pictures) > li")
            picked = choices.filter(has=page.locator("input:disabled:checked")).first
            other = choices.filter(has=page.locator("input:disabled:not(:checked)")).first
            assert picked.evaluate("e => getComputedStyle(e).backgroundColor") != other.evaluate("e => getComputedStyle(e).backgroundColor")
            if user == "rrivera" and uid == 6:
                assert page.locator(".gb-keymark").count() == 2 and "Correct answer" in page.locator(".gb-keymark").first.inner_text()
            heads = page.locator("[id^=qwrap] .headerpane:first-child .gb-verdict")
            assert heads.count() == 5, (size, user, uid, heads.count())
            assert all(re.fullmatch(r"(✓ )?Right|(✗ )?Wrong|Partly right|Not answered", plain(head).strip()) for head in heads.all()), \
                [plain(head) for head in heads.all()]
            if user == "rrivera":
                for card in page.locator(".bigquestionwrap").all():
                    box, head = card.locator(".gb-headbox input"), card.locator(".headerpane").first
                    assert box.bounding_box()["x"] - card.bounding_box()["x"] < 400, (size, "the score stands far from what it is about")
                    assert card.locator(".gb-scorename").evaluate("e => e.innerText === 'Score' && e.getBoundingClientRect().width > 20"), \
                        size + ": the box does not say what it is"
                    assert head.bounding_box()["height"] <= 66, (size, "the heading breaks in two", head.bounding_box())
            elif uid == 4:
                room = page.locator(".scoredetails .gb-teachersaid").first.evaluate("""note => {
                    const line = note.closest(".scoredetails"), box = note.getBoundingClientRect(), all = line.getBoundingClientRect();
                    return [box.top - all.top, all.bottom - box.bottom]; }""")
                assert abs(room[0] - 16) <= 4 and abs(room[0] - room[1]) <= 4, (size, "a note stands closer to one side", room)
            assert overflow(page) <= 0, (size, user)
            context.close()


BROKEN_WORDS = r"""() => [...document.querySelectorAll(".gb-verdict")].flatMap(verdict => {
    const words = [], texts = document.createTreeWalker(verdict, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) {
        for (const word of texts.currentNode.data.matchAll(/\S+/g)) {
            const at = document.createRange();
            at.setStart(texts.currentNode, word.index);
            at.setEnd(texts.currentNode, word.index + word[0].length);
            if (new Set([...at.getClientRects()].map(line => Math.round(line.top))).size > 1) { words.push(word[0]); }
        }
    }
    return words; })"""


def check_headings_say_what_is_there(browser):
    """A question's heading never breaks inside a word, and keeps to one line from 360 px. In a quiz still being taken an
    answer that is saved counts as answered, for the student too, as many as the gradebook says, and is not called no answer."""
    context, page = open_page(browser, "phone", "rrivera")
    for aid, uid in ((1, 11), (1, 6), (3, 7)):
        page.set_viewport_size({"width": 390, "height": 844})
        go(page, "/assess2/gbviewassess.php?cid=1&aid=%d&uid=%d" % (aid, uid))
        page.locator(".gb-verdict").first.wait_for()
        assert aid == 3 or uid == 6 or page.locator(".gb-verdict", has_text="Not answered").count() == 2
        folded = page.locator('.gb-unfold[aria-expanded="false"]:visible')
        for opened in (False, True):
            while opened and folded.count():
                folded.first.click()
            for width in (360, 374, 375, 389, 390, 480, 640, 641, 768):
                page.set_viewport_size({"width": width, "height": 844})
                page.wait_for_timeout(50)
                where = (aid, uid, width, "opened" if opened else "folded")
                assert page.evaluate(BROKEN_WORDS) == [], (where, page.evaluate(BROKEN_WORDS))
                tall = page.locator(".bigquestionwrap > .headerpane:first-child").evaluate_all("all => all.map(e => e.getBoundingClientRect().height)")
                assert max(tall) <= 66 and overflow(page) <= 0, (where, "a heading takes two lines", tall)
    assert [plain(head).strip() for head in page.locator(".gb-verdict").all()] == ["Answered", "Answered", "Not answered", "Not answered"]
    said = [box.get_attribute("placeholder") for box in page.locator(".gb-questions .question input[type=text]").all()]
    assert said == ["not turned in yet"] * 2, said
    own, seen = open_page(browser, "phone", "pnair")
    go(seen, "/assess2/gbviewassess.php?cid=1&aid=3&uid=7")
    seen.locator(".gb-verdict").first.wait_for()
    assert [plain(head).strip() for head in seen.locator(".gb-verdict").all()] == ["Answered", "Answered", "Not answered", "Not answered"]
    said = [box.get_attribute("placeholder") for box in seen.locator(".gb-questions .question input[type=text]").all()]
    assert said == ["not turned in yet"] * 2, "the student's own page: %s" % said
    own.close()
    go(page, "/course/gradebook.php?cid=1&stu=7")
    assert "2 of 4 answered" in page.locator("body").inner_text(), "the gradebook counts otherwise"

    # in homework an answer has to be turned in before it counts
    def with_saved(route):
        answer = route.fetch()
        data = answer.json()
        data["assess_versions"][0]["questions"][3][-1]["autosaves"] = [["5"]]
        route.fulfill(response=answer, json=data)
    page.route("**/gbloadassess.php*", with_saved)
    page.set_viewport_size({"width": 360, "height": 844})
    go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=11")
    page.locator(".gb-verdict").first.wait_for()
    assert [plain(head).strip() for head in page.locator(".gb-verdict").all()][3:] == ["Not turned in", "Not answered"]
    assert page.evaluate(BROKEN_WORDS) == [] and "Not turned in:" in page.locator(".gb-sorts").inner_text()
    context.close()


def check_gradebook_reads_in_groups(browser):
    """In the gradebook and on a student's page the order is said, each group of rows is of one kind under its name, what is
    done has a tick, and a heading's facts keep to a line each. A step looks the same on every page, and one is filled."""
    kind = {"Missing": lambda row: "Missing" in row, "Low scores": lambda row: int(re.search(r"\((\d+)%\)", row).group(1)) < 60,
            "To do": lambda row: "Start" in row or "Continue" in row, "Done": lambda row: re.search(r"\(\d+%\)", row)}
    looks = {}
    for size in SIZES:
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/gradebook.php?cid=1")
        if size == "laptop":
            assert page.locator(".stem-gb-order").inner_text() == "Assignments by due date"
            split = page.evaluate("""() => [...document.querySelectorAll("#myTable thead .stem-gb-sub > span")].filter(part => {
                const words = document.createRange(); words.selectNodeContents(part);
                return new Set([...words.getClientRects()].map(line => Math.round(line.top / 6))).size > 1; }).map(part => part.innerText)""")
            assert not split, "a fact in a heading breaks: %s" % split
            wide = page.locator("#myTable thead th.cat0").evaluate_all("all => all.map(e => e.getBoundingClientRect().width)")
            assert len(wide) == 4 and max(wide) < 1.25 * min(wide), wide
            edges = page.evaluate("""() => ["#headergradebook", "#myTable"].map(at => { const box = document.querySelector(at).getBoundingClientRect(); return [box.left, box.right]; })""")
            assert all(abs(a - b) <= 2 for a, b in zip(*edges)), "the table hangs out of the page's column: %s" % edges
            for cell in page.locator("#myTable tbody .stem-gb-total").all_inner_texts():
                assert re.fullmatch(r"\d+%", cell.split("\n")[0]), "more than the percent stands out: " + cell
        for user, path in (("rrivera", "/course/gradebook.php?cid=1&stu=6"), ("rrivera", "/course/gradebook.php?cid=1&stu=4"),
                           ("jprice", "/course/gradebook.php?cid=1"), ("mchen", "/course/gradebook.php?cid=1")):
            own, seen = (context, page) if user == "rrivera" else open_page(browser, size, user)
            go(seen, path)
            groups, group = {}, None
            for row in seen.locator("table.gbstu:not(.gbtot) tbody tr").all():
                if "stem-group" in (row.get_attribute("class") or ""):
                    group = row.inner_text().strip()
                    assert group not in groups, "%s: %s stands twice" % (path, group)
                    groups[group] = []
                else:
                    groups.setdefault(group, []).append(row.inner_text())
                    assert row.locator(".stem-done-mark").count() == (group == "Done"), (user, path, group, row.inner_text())
            assert None not in groups and all(groups.values()), (user, path, groups)
            for name, rows in groups.items():
                assert name not in kind or all(kind[name](row) for row in rows), (user, path, name, rows)
            assert overflow(seen) <= 0, (size, user, path)
            if user != "rrivera":
                own.close()
        go(page, "/course/gradebook.php?cid=1&stu=6")
        trouble = page.locator(".stem-trouble li", has_text="Find the y-intercept")
        assert "Answered -2" in trouble.inner_text(), trouble.inner_text()
        assert "Answered" not in page.locator(".stem-trouble li", has_text="Match slope").inner_text(), "a choice is told by its place"
        context.close()

        context, page = open_page(browser, size, "jprice")
        for path in ("/index.php", "/course/course.php?cid=1", "/course/gradebook.php?cid=1"):
            go(page, path)
            steps = page.locator(".midwrapper :is(.stem-practice, .stem-todo-go):visible").evaluate_all("""all => all.map(e => {
                const s = getComputedStyle(e);
                return [e.matches(".stem-practice") ? "other step" : s.backgroundColor === "rgba(0, 0, 0, 0)" ? "later work" : "next work",
                    [s.color, s.backgroundColor, s.borderTopColor, s.borderTopWidth, s.fontWeight, s.textDecorationLine].join()]; })""")
            assert [name for name, _ in steps].count("next work") == 1, "%s: not one thing to do next: %s" % (path, steps)
            for name, look in steps:
                looks.setdefault(name, set()).add(look)
            assert page.locator(".midwrapper .stem-done-mark").count() == 1, path + ": what is done has no tick"
        context.close()
    assert len(looks) == 3 and all(len(look) == 1 for look in looks.values()), looks


def check_nobody_in_the_class(browser):
    """A gradebook with no students offers to add some, and nothing to read in rows that are not there.

    Takes the students out, so it restores the seed data when it's done."""
    try:
        database("DELETE FROM imas_students WHERE courseid=1")
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/gradebook.php?cid=1")
            words = page.locator(".midwrapper").inner_text()
            assert "No students yet." in words and "Class average" not in words and "Shaded" not in words, words
            assert page.locator(".midwrapper .primary:visible").all_inner_texts() == ["Add students"], size
            assert overflow(page) <= 0, size
            page.get_by_role("link", name="Add students").click()
            page.wait_for_url("**/addstudents.php**")
            go(page, "/course/report-ungraded.php?cid=1")
            page.get_by_text("Change a score already given").click()
            assert page.locator(".stem-grade-more a[href*='gradebook.php']").count() == 0, size
            assert page.get_by_role("button", name="Find work").is_visible(), size
            page.locator(".midwrapper").get_by_role("link", name="Back to Gradebook").click()
            page.wait_for_url("**/gradebook.php?cid=1**")
            context.close()
    finally:
        restore()


def check_by_question_fits(browser):
    """By question shows how each question went without pushing the table aside; the other columns come when asked for."""
    for size in SIZES:
        context, page = open_page(browser, size, "rrivera")
        for width in ((360, 390) if size == "phone" else (1280,)):
            page.set_viewport_size({"width": width, "height": SIZES[size][1]})
            go(page, "/course/gb-itemanalysis2.php?cid=1&aid=1")
            box = page.locator(".report-scroll")
            assert box.evaluate("e => e.scrollWidth <= e.clientWidth + 1 && e.firstElementChild.offsetWidth >= e.clientWidth - 2"), (size, width)
            heads = page.locator("#myTable thead th:visible").all_inner_texts()
            assert "Average" in heads and len(heads) == (4 if size == "phone" else 6), heads
            page.get_by_role("button", name="Show all columns").click()
            assert page.locator("#myTable thead th:visible").count() >= 10 and overflow(page) <= 0
            page.get_by_role("button", name="Show fewer columns").click()
            assert page.locator("#myTable thead th:visible").count() == len(heads)
        context.close()


def check_score_put_back_is_saved(browser):
    """Grade all: a score changed, saved, and changed back is saved again, and says so only then.

    Changes scores, so it restores the seed data when it's done."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        there = "/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=1"
        go(page, there)
        box, said = page.locator("#mainform input[name^=ud]:visible").first, page.locator(".stem-save-said")
        was = box.input_value()

        def put(score, answer="Saved"):
            box.fill(score)
            page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
            page.locator("#quicksavebtn").click()
            page.wait_for_function("answer => document.querySelector('.stem-save-said').textContent.includes(answer)", arg=answer)
        assert was != "2"
        put("2")
        page.mouse.click(5, 400)
        page.wait_for_timeout(200)
        assert "Saved" in said.inner_text(), "the bar counts its own keeping as a change: " + said.inner_text()
        put(was)
        go(page, there)
        assert box.input_value() == was, "the bar said Saved, and the score is %s" % box.input_value()
        # a save that arrived although its answer never did: putting the old score back is still a change
        page.route(re.compile("quick=true"), lambda route: (route.fetch(), route.abort()))
        put("3", "Not saved")
        page.unroute_all()
        put(was)
        go(page, there)
        assert box.input_value() == was, "an answer that was lost leaves %s" % box.input_value()
        context.close()
    finally:
        restore()


def check_hidden_group_cards_wait(browser):
    """Grade all with "Grade one per group": what was changed for a student whose card is hidden is not called saved, and is
    saved once the card is back. The group's own score and note are saved for the whole group, and a partner's box that still
    shows the older note never takes them away again, whichever button saves.

    Puts two students in a group, so it restores the seed data when it's done."""
    there = "/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=1"
    try:
        for editor in (True, False):  # notes are written in an editor, or in a plain box
            restore()
            database("INSERT INTO imas_stugroupset (id,courseid,name) VALUES (1,1,'Pairs')", "INSERT INTO imas_stugroups (id,groupsetid,name) VALUES (1,1,'Pair one')",
                     "INSERT INTO imas_stugroupmembers (stugroupid,userid) VALUES (1,4),(1,6)", "UPDATE imas_assessments SET isgroup=2,groupsetid=1 WHERE id=1",
                     "UPDATE imas_assessment_records SET agroupid=1 WHERE assessmentid=1 AND userid IN (4,6)")
            database("DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',%d,id FROM imas_users WHERE SID='rrivera'" % editor)
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, there)
            page.wait_for_timeout(700)
            said, save = page.locator(".stem-save-said"), page.locator("#quicksavebtn")
            tick = page.get_by_label("Grade one per group")
            assert page.locator("#mainform textarea.fbbox").count() == (0 if editor else 7)

            def score(uid, on=page):
                return on.locator("#mainform input[name^='ud-%d-']" % uid)

            def note(uid, on=page):
                return on.locator("[id^=fb-][id$='-%d']" % uid).first

            def write(uid, words):
                note(uid).click()
                page.keyboard.press("ControlOrMeta+a")
                page.keyboard.type(words)

            def press(words):
                with page.expect_response(re.compile("quick=true")) as answer:
                    save.click()
                assert answer.value.text() == "saved"
                page.wait_for_function("words => document.querySelector('.stem-save-said').textContent.includes(words)", arg=words)

            def reads():
                fresh = context.new_page()
                go(fresh, there)
                now = [score(uid, fresh).input_value() for uid in (4, 5, 6)]
                notes = [note(uid, fresh).inner_text().strip() if editor else re.sub("<.*?>", "", note(uid, fresh).input_value()) for uid in (4, 5, 6)]
                fresh.close()
                return now, notes

            was, notes = reads()
            assert was[1] != "3"
            score(5).fill("3")
            write(5, "Look at the sign")
            tick.check()
            shown, partner = (4, 6) if score(4).is_visible() else (6, 4)
            assert not score(5).is_visible() and not score(partner).is_visible()
            press("Not saved for students hidden")
            assert "Saved" not in said.inner_text() and reads() == (was, notes), "a hidden student was saved after all"
            # what the group gets is stored, for both, and the hidden one still waits
            score(shown).fill("2")
            write(shown, "Well worked as a pair")
            press("Not saved for students hidden")
            assert reads() == (["2", was[1], "2"], ["Well worked as a pair", notes[1], "Well worked as a pair"]), reads()
            tick.uncheck()
            assert score(5).is_visible()
            page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
            press("Saved")
            assert reads() == (["2", "3", "2"], ["Well worked as a pair", "Look at the sign", "Well worked as a pair"]), reads()
            # one partner's score and the other's note, changed for one save, are both kept
            score(shown).fill("1")
            write(partner, "Check the last step")
            press("Saved")
            assert reads() == (["1", "3", "1"], ["Check the last step", "Look at the sign", "Check the last step"]), reads()
            # notes cleared where the card is hidden are not called saved
            tick.check()
            if not page.locator("#clrfeedback").is_visible():
                page.locator("[onclick*=filtersdiv]").click()
            page.locator("#clrfeedback").click()
            press("Not saved for students hidden")
            assert reads()[1] == ["", "Look at the sign", ""], reads()
            tick.uncheck()
            press("Saved")
            assert reads()[1] == ["", "", ""], reads()
            # the button that saves the whole page sends what is changed, and no older note over a newer one
            write(shown, "Good use of the table")
            press("Saved")
            score(5).fill("4")
            page.locator("#mainform").get_by_role("button", name="Save", exact=True).click()
            page.wait_for_url(re.compile("gb-itemanalysis2"))
            assert reads() == (["1", "4", "1"], ["Good use of the table", "", "Good use of the table"]), reads()
            context.close()
    finally:
        restore()


def check_older_assessment_notes_kept(browser):
    """Grade all in an assessment of the older kind: Save now stores the notes, in an editor or a plain box. Each member of a
    group has their own there, so only what is given with "Grade one per group" goes to both.

    Makes such an assessment, so it restores the seed data when it's done."""
    there = "/course/gradeallq.php?stu=0&gbmode=0&cid=1&aid=50&qid=50"
    try:
        for editor in (True, False):
            restore()
            database("INSERT INTO imas_stugroupset (id,courseid,name) VALUES (1,1,'Pairs')", "INSERT INTO imas_stugroups (id,groupsetid,name) VALUES (1,1,'Pair one')",
                     "INSERT INTO imas_stugroupmembers (stugroupid,userid) VALUES (1,4),(1,6)",
                     "INSERT INTO imas_assessments (id,courseid,name,summary,intro,startdate,enddate,displaymethod,defpoints,itemorder,isgroup,groupsetid,ver,ptsposs,deffeedback,endmsg,viddata,ancestors,password,ltisecret,extrefs) "
                     "VALUES (50,1,'Older practice','','',0,2000000000,'AllAtOnce',10,'50',2,1,1,10,'AsGo','','','','','','')",
                     "INSERT INTO imas_questions (id,assessmentid,questionsetid) VALUES (50,50,1)",
                     *["INSERT INTO imas_assessment_sessions (id,userid,assessmentid,agroupid,lti_sourcedid,questions,seeds,scores,attempts,lastanswers,reattempting,starttime,endtime,timeontask,bestseeds,bestscores,bestattempts,bestlastanswers,reviewseeds,reviewscores,reviewattempts,reviewlastanswers,reviewreattempting,feedback,ver) "
                       "VALUES (%d,%d,50,%d,'','50','1','4','1','5','',1700000000,1700000100,'10','1','4;4;4','1','5','','','','','','%s',1)" % row
                       for row in ((100, 4, 1, '{"Q0":"Try the first step again"}'), (101, 6, 1, ""), (102, 5, 0, ""))],
                     "DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',%d,id FROM imas_users WHERE SID='rrivera'" % editor)
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, there)
            page.wait_for_timeout(700)
            assert page.locator("#mainform textarea.fbbox").count() == (0 if editor else 3)

            def write(who, words):
                page.locator("[id='fb-0-%d']" % who).click()
                page.keyboard.press("ControlOrMeta+a")
                page.keyboard.type(words)

            def save():
                with page.expect_response(re.compile("quick=true")) as answer:
                    page.locator("#quicksavebtn").click()
                assert answer.value.text() == "saved"
                page.wait_for_function("document.querySelector('.stem-save-said').textContent.includes('Saved')")
                rows = database(ask="SELECT bestscores,feedback FROM imas_assessment_sessions WHERE assessmentid=50 ORDER BY id")
                return [float(row[0].split(";")[0]) for row in rows], \
                    [re.sub("<.*?>", "", json.loads(row[1]).get("Q0", "")) if row[1] else "" for row in rows]

            write(102, "Look at the sign")
            scores, notes = save()
            assert (scores, notes) == ([4, 4, 4], ["Try the first step again", "", "Look at the sign"]), (scores, notes)
            # each partner's own note, with the other's left as it is
            write(101, "Check the last step")
            page.locator("#mainform input[name^='ud-100-']").fill("3")
            scores, notes = save()
            assert (scores, notes) == ([3, 4, 4], ["Try the first step again", "Check the last step", "Look at the sign"]), (scores, notes)
            # what is given to the group goes to both, and stays after the tick is taken away
            page.locator("[name=onepergroup]").check()
            shown = 100 if page.locator("#mainform input[name^='ud-100-']").is_visible() else 101
            page.locator("#mainform input[name^='ud-%d-']" % shown).fill("2")
            write(shown, "Well worked as a pair")
            given = ([2, 2, 4], ["Well worked as a pair", "Well worked as a pair", "Look at the sign"])
            now = save()
            assert now == given, now
            page.locator("[name=onepergroup]").uncheck()
            write(102, "Look at the last sign")
            given[1][2] = "Look at the last sign"
            now = save()
            assert now == given, now
            context.close()
    finally:
        restore()


def given_scores(uid):
    """The scores a teacher has given in place of the worked-out ones: {question: {part: share of the points}}."""
    kept = database(ask="SELECT HEX(scoreddata) FROM imas_assessment_records WHERE assessmentid=1 AND userid=%d" % uid)
    questions = json.loads(zlib.decompress(bytes.fromhex(kept[0][0])))["assess_versions"][0]["questions"]
    return {n: q["question_versions"][-1]["scoreoverride"] for n, q in enumerate(questions) if q["question_versions"][-1].get("scoreoverride")}


def check_group_changes_counted_for_everyone(browser):
    """Grade all: a score or a release given to a pair is one change for each of the two, in the list of changes too, though
    they share one record.

    Puts two students in a group, so it restores the seed data when it's done."""
    try:
        for together in (False, True):
            restore()
            database("INSERT INTO imas_stugroupset (id,courseid,name) VALUES (1,1,'Pairs')", "INSERT INTO imas_stugroups (id,groupsetid,name) VALUES (1,1,'Pair one')",
                     "INSERT INTO imas_stugroupmembers (stugroupid,userid) VALUES (1,4),(1,6)",
                     "UPDATE imas_assessments SET isgroup=2,groupsetid=1,scoresingb='manual' WHERE id=1",
                     "UPDATE imas_assessment_records a JOIN imas_assessment_records b ON b.assessmentid=1 AND b.userid=4 "
                     "SET a.scoreddata=b.scoreddata,a.score=b.score,a.status=b.status WHERE a.assessmentid=1 AND a.userid=6",
                     "UPDATE imas_assessment_records SET agroupid=1 WHERE assessmentid=1 AND userid IN (4,6)")
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, "/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=1")
            page.wait_for_timeout(700)
            if together:
                page.get_by_label("Grade one per group").check()
            shown = 4 if page.locator("#mainform input[name^='ud-4-']").is_visible() else 6
            for uid in ((shown,) if together else (4, 6)):
                page.locator("#mainform input[name^='ud-%d-']" % uid).fill("2")
            page.locator("[name=domanualrelease]").check()
            with page.expect_response(re.compile("quick=true")) as answer:
                page.locator("#quicksavebtn").click()
            assert answer.value.text() == "saved"
            logged = database(ask="SELECT metadata FROM imas_teacher_audit_log WHERE action='Change Grades' AND itemid=1 ORDER BY id DESC LIMIT 1")
            changes = json.loads(logged[0][0])["changes"]
            for uid in ("4", "6"):
                assert changes.get(uid, {}).get("manually_released") == 1, "together %s: no release for %s: %s" % (together, uid, changes)
                assert any("new" in one for one in changes[uid].values() if isinstance(one, dict)), "together %s: no score for %s: %s" % (together, uid, changes)
            assert given_scores(4) == given_scores(6) and given_scores(4)[0], (given_scores(4), given_scores(6))
            assert database(ask="SELECT COUNT(*) FROM imas_assessment_records WHERE assessmentid=1 AND userid IN (4,6) AND status2&1") == [[2]]
            context.close()
    finally:
        restore()


def check_score_after_failed_save(browser):
    """Grade all after a save that failed: putting the old score back leaves the student with no given score, saving again
    stores what was never stored, and a save that arrived without an answer can still be taken back.

    Changes scores, so it restores the seed data when it's done."""
    try:
        for uid, qid, number in ((5, 1, 0), (11, 4, 3)):  # a worked-out score, and a question not answered
            there = "/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=%d" % qid
            restore()
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, there)
            box = page.locator("#mainform input[name^='ud-%d-']" % uid)
            was = box.input_value()
            assert (was == "N/A") == (qid == 4) and was != "4", was
            untouched = given_scores(uid)
            assert number not in untouched

            def save(score, answer="Saved", arrives=True):
                if answer != "Saved":
                    page.route(re.compile("quick=true"), lambda route: (route.fetch() if arrives else None, route.abort()))
                box.fill(score)
                page.wait_for_function("document.querySelector('.stem-save-said').textContent !== 'Saved'")
                page.locator("#quicksavebtn").click()
                page.wait_for_function("answer => document.querySelector('.stem-save-said').textContent.includes(answer)", arg=answer)
                page.unroute_all()
                return given_scores(uid)

            assert save("4", "Not saved", arrives=False) == untouched
            assert save(was) == untouched, "question %d: the old score became a given one: %s" % (qid, given_scores(uid))
            assert save("4", "Not saved", arrives=False) == untouched
            given = save("4")
            assert list(given[number].values() if isinstance(given[number], dict) else given[number]) == [0.4], given
            go(page, there)
            assert box.input_value() == "4"
            save("3", "Not saved")
            save("4")
            go(page, there)
            assert box.input_value() == "4", "an answer that was lost leaves %s" % box.input_value()
            context.close()
            # not answered: the lost save is taken back altogether
            restore()
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, there)
            box = page.locator("#mainform input[name^='ud-%d-']" % uid)
            assert save("4", "Not saved") != untouched
            save(was)
            go(page, there)
            assert box.input_value() == was, "an answer that was lost leaves %s" % box.input_value()
            context.close()
    finally:
        restore()


def check_save_after_signed_out(browser):
    """Signed out in between, a save says so in one line with a way to sign in that keeps what was typed; then it saves."""
    try:
        for path, box, value, press in (
                ("/course/masschgdates.php?cid=1", "#qform input[id^=edate]:visible", (date.today() + timedelta(days=40)).strftime("%m/%d/%Y"), None),
                ("/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=1", "#mainform input[name^=ud]:visible", "4", None),
                ("/course/addassessment2.php?cid=1&id=3", "#name", "Slope quiz, renamed", "Questions")):
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, path)
            page.wait_for_timeout(200)
            field, said = page.locator(box).first, page.locator(".stem-save-said")

            def save():
                if press is None:
                    page.locator("#quicksavebtn").click()
                else:
                    page.locator(".stem-tabs").get_by_role("link", name=press, exact=True).first.click()
                    page.get_by_role("dialog").get_by_role("button", name="Save", exact=True).click()
            context.clear_cookies()
            field.fill(value)
            field.press("Tab")
            save()
            page.wait_for_function("/signed out/.test(document.querySelector('.stem-save-said').textContent)")
            assert said.inner_text() == "Not saved. You are signed out. Sign in, then save again", path + ": " + said.inner_text()
            assert page.locator(".stem-save-bar").bounding_box()["height"] < 120 and field.input_value() == value, path
            with context.expect_page() as opened:
                said.get_by_role("link").click()
            other = opened.value
            other.locator("#username, input[name=username]").first.fill("rrivera")
            other.locator("input[type=password]").first.fill(PW)
            other.locator("input[type=password]").first.press("Enter")
            other.get_by_text("My classes").first.wait_for()
            other.close()
            assert field.input_value() == value, path + ": signing in lost what was typed"
            save()
            if press is None:
                page.wait_for_function("document.querySelector('.stem-save-said').textContent.includes('Saved')")
            else:
                page.wait_for_url("**/addquestions2.php**")
            go(page, path)
            assert page.locator(box).first.input_value() == value, path + ": not saved after signing in"
            context.close()
    finally:
        restore()


def check_last_link_wins(browser):
    """Assignment settings: another link pressed while a save is on its way is where it goes, with what was typed since."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/addassessment2.php?cid=1&id=3")
        name, tabs = page.locator("#name"), page.locator(".stem-tabs")
        save = page.get_by_role("dialog").get_by_role("button", name="Save", exact=True)
        name.fill("Slope and intercept quiz A")
        let_go = held_save(page, r"addassessment2\.php")
        tabs.get_by_role("link", name="Questions", exact=True).first.click()
        save.click()
        name.fill("Slope and intercept quiz B")
        tabs.get_by_role("link", name="Results", exact=True).first.click()
        save.click()
        let_go()
        let_go()
        page.wait_for_url("**/isolateassessgrade.php**")
        assert database(ask="SELECT name FROM imas_assessments WHERE id=3")[0][0] == "Slope and intercept quiz B"
        context.close()
    finally:
        restore()


def check_dates_name_hidden_titles(browser):
    """Change dates calls a text whose title is hidden by its first words, as the class page's own questions do."""
    try:
        database("INSERT INTO imas_inlinetext (id,courseid,title,text,startdate,enddate,fileorder,avail,outcomes) VALUES "
                 "(90,1,'##hidden##','<p>Bring a ruler on Friday</p>',0,2000000000,'',2,'')",
                 "INSERT INTO imas_items (id,courseid,itemtype,typeid) VALUES (90,1,'InlineText',90)",
                 "UPDATE imas_courses SET itemorder='a:5:{i:0;i:1;i:1;i:2;i:2;i:3;i:3;i:4;i:4;i:90;}' WHERE id=1")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/masschgdates.php?cid=1")
        words = page.locator("#qform").inner_text()
        assert "Bring a ruler on Friday" in words and "##" not in words, words
        context.close()
    finally:
        restore()


def check_save_without_every_score(browser):
    """Whatever is typed can be saved, with Enter too, while an answer has no score and there is no next student to go to.

    Changes scores, so it restores the seed data when it's done."""
    def comment(page, qn, words):
        page.locator("#qwrap%d" % (qn + 1)).get_by_role("button", name="Add feedback").click()
        page.wait_for_function("""id => {
            const field = document.getElementById(id), r = field.getBoundingClientRect();
            return document.activeElement === field && r.top >= 0 &&
                r.bottom <= document.querySelector('.gb-savebar').getBoundingClientRect().top &&
                field.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2));
        }""", arg="fb%d" % qn)
        page.locator("#fb%d" % qn).click()
        page.keyboard.type(words)

    try:
        for how, editor in (("button", None), ("Enter", None), ("Control+Enter", 1), ("Meta+Enter", 1),
                            ("Control+Enter", 0), ("Meta+Enter", 0)):
            restore()
            database("DELETE FROM imas_assessment_records WHERE assessmentid=2 AND userid<>7")
            if editor is not None:
                database("DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                         "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',%d,id FROM imas_users WHERE SID='rrivera'" % editor)
            context, page = open_page(browser, "phone", "rrivera")
            sent = []
            page.on("request", lambda request: "gbsave.php" in request.url and sent.append(request.post_data))
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&from=waiting")
            bar, box = page.locator(".gb-savebar"), page.locator("#scorebox0")
            main = bar.locator("button.primary")
            box.wait_for()
            assert main.is_disabled() and bar.locator(".gb-skip").count() == 0, "the last one waiting has something after it"
            comment(page, 0, "See me about this.")
            note = page.locator("#fbnote0")
            assert "graded at 0" in plain(note) and page.locator("#fb0").get_attribute("aria-describedby") == "fbnote0"
            assert note.evaluate("""el => {
                const r = el.getBoundingClientRect();
                return r.top >= 0 && r.bottom <= document.querySelector(".gb-savebar").getBoundingClientRect().top;
            }"""), (editor, note.bounding_box())
            if how == "button":
                field = page.locator("#fb0")
                assert field.evaluate("e => e.isContentEditable && e.getAttribute('aria-multiline') === 'true'")
                page.evaluate("window.currentComment = tinymce.get('fb0')")
                box.fill("8")
                assert not note.count() and not page.locator("#fb0").get_attribute("aria-describedby")
                box.fill("")
                assert "graded at 0" in plain(note)
                assert field.get_attribute("aria-describedby") == "fbnote0"
                assert field.inner_text().strip() == "See me about this."
                assert page.evaluate("tinymce.get('fb0') === window.currentComment"), "changing a score replaced the editor"
            assert main.inner_text() == "Save" and main.is_enabled(), "the last answer's comment cannot be saved"
            if how == "Enter":
                box.press("Enter")
            elif how.endswith("+Enter"):
                field = page.locator("#fb0")
                assert field.evaluate("e => e.isContentEditable ? 'rich' : e.tagName") == ("rich" if editor else "TEXTAREA")
                for score in ("8", "", "x", ""):
                    box.fill(score)
                    assert field.evaluate("e => (e.isContentEditable ? e.innerText : e.value).trim()") == "See me about this."
                    assert bool(field.get_attribute("aria-keyshortcuts")) == (score != "x")
                field.click()
                field.press("End")
                assert how in field.get_attribute("aria-keyshortcuts").split()
                assert overflow(page) <= 0 and field.evaluate("""e => {
                    const r = e.getBoundingClientRect();
                    return r.left >= 0 && r.right <= document.documentElement.clientWidth;
                }"""), (how, editor, field.bounding_box())
                page.keyboard.press("Enter")
                page.keyboard.type("Second line.")
                assert not sent, "a line break sent the comment"
                page.keyboard.press(how)
            else:
                main.click()
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert len(sent) == 1 and re.search(r'name="scores"\s+\{\}', sent[0]), "an empty score box was sent as a score"
            assert "See me about this." in json.dumps(record(2, 7)[2])
            assert not note.count() and box.input_value() == "0" and record(2, 7)[0] == 0
            if how == "button":
                page.reload()
                box.wait_for()
                assert box.input_value() == "0" and not note.count(), "the saved points differ from the warning"
            if how.endswith("+Enter"):
                assert "Second line." in json.dumps(record(2, 7)[2]) and "uid=7" in page.url
            context.close()

        # five questions, two of them made to wait for a score: one gets a score, the other only a comment
        def waits(route):
            answer = route.fetch()
            data = answer.json()
            for question in data["assess_versions"][0]["questions"][1:3]:
                for part in question[0]["parts"]:
                    part["req_manual"] = True
            route.fulfill(response=answer, json=data)

        for start in ("", "&from=waiting"):
            restore()
            context, page = open_page(browser, "laptop", "rrivera")
            page.route("**/gbloadassess.php*", waits)
            go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6" + start)
            bar = page.locator(".gb-savebar")
            main = bar.locator("button.primary")
            page.locator("#scorebox1").wait_for()
            assert main.is_disabled() and "Give a score first" in plain(bar), plain(bar)
            page.locator("#scorebox1").fill("5")
            comment(page, 2, "Show your steps.")
            assert main.inner_text() == "Save" and main.is_enabled() and "1 answer still needs a score" in plain(bar), plain(bar)
            page.locator("#scorebox1").press("Enter")
            page.wait_for_function("!document.querySelector('.gb-savebar').textContent.includes('Saving')")
            for _ in range(20):
                if record(1, 6)[0] == 15:
                    break
                page.wait_for_timeout(250)
            assert record(1, 6)[0] == 15 and "Show your steps." in json.dumps(record(1, 6)[2]) and "uid=6" in page.url
            context.close()
    finally:
        restore()


def check_feedback_drafts(browser):
    """A quick score or failed save must not restore the old comment over what a teacher typed."""
    try:
        restore()
        database("DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                 "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',0,id FROM imas_users WHERE SID='rrivera'")
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&from=waiting&of=4")
        page.locator("#qwrap1 .gb-fbadd").click()
        box, field = page.locator("#scorebox0"), page.locator("textarea#fb0")
        words = "Check your steps.\nKeep this line."
        field.fill(words)
        page.locator(".gb-quick button").last.click()
        assert field.input_value() == words and box.input_value() == "10"
        page.route("**/gbsave.php*", lambda route: route.abort(), times=1)
        field.press("Control+Enter")
        again = page.locator(".gb-save-failed button.primary")
        again.wait_for()
        assert field.input_value() == words and not field.get_attribute("aria-keyshortcuts")
        assert record(2, 7)[0] == 0
        again.click()
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        score, _, answer, _ = record(2, 7)
        assert score == 10 and all(line in json.dumps(answer) for line in words.splitlines())
        field.fill("")
        box.fill("9")
        assert field.input_value() == "", "the old comment reappeared instead of staying erased"
        context.close()
    finally:
        restore()


def check_feedback_on_other_versions(browser):
    """Discard only the changes the teacher agreed to remove, and only when the version actually loads."""
    try:
        for question, size, aid, uid in ((True, "phone", 1, 6), (False, "laptop", 2, 7)):
            restore()
            menu, api = ("qselect0", "gbloadquestionver") if question else ("assess_select", "gbloadassessver")
            work = record(aid, uid)[2]
            first = work["assess_versions"][0]
            versions = first["questions"][0]["question_versions"]
            versions[0]["feedback"] = "Prior comment."
            if question:
                versions.append(versions[0])
            else:
                work["assess_versions"].append(first)
            database("UPDATE imas_assessments SET defattempts=2 WHERE id=%d" % aid,
                     "UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=%d AND userid=%d" %
                     (zlib.compress(json.dumps(work).encode()).hex(), aid, uid),
                     "DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',%d,id FROM imas_users WHERE SID='rrivera'" % int(not question))
            context, page = open_page(browser, size, "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=%d&uid=%d" % (aid, uid))
            title, field, box = page.locator("#" + menu), page.locator("#fb0"), page.locator("#scorebox0")
            field.wait_for()
            def showing():
                return int(re.search(r"(?:Version|Attempt) (\d+)", plain(title))[1]) - 1

            def change(version):
                title.click()
                page.locator("#%s_%d" % (menu, version)).click()
                return page.get_by_role("alertdialog")

            def comment():
                return field.evaluate("e => (e.isContentEditable ? e.innerText : e.value).trim()")

            initial = showing()
            if question:
                page.locator("#scorebox1").fill("5")
            field.fill("Do not send this.")
            box.fill("7")
            change(1 - initial).get_by_role("button", name="Cancel").click()
            assert comment() == "Do not send this." and box.input_value() == "7"
            page.route("**/" + api + ".php*", lambda route: route.abort(), times=1)
            change(1 - initial).get_by_role("button", name="Discard and switch").click()
            page.locator("#error_body").wait_for()
            page.get_by_role("dialog").get_by_role("button").click()
            assert showing() == initial and comment() == "Do not send this." and box.input_value() == "7"
            change(1 - initial).get_by_role("button", name="Discard and switch").click()
            wait_until(page, lambda: showing() != initial, "did not switch")
            page.wait_for_function("id => document.activeElement.id === id", arg=menu)
            assert comment() == "Prior comment." and box.input_value() != "7"
            if question:
                assert page.locator("#scorebox1").input_value() == "5", "switching erased a different question’s score"
            field.fill("Current feedback.")
            box.fill("6")
            with page.expect_request("**/gbsave.php*") as sent:
                field.press("Control+Enter")
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            after = record(aid, uid)
            assert "Do not send" not in sent.value.post_data and "Do not send" not in json.dumps(after[2])
            assert "Current feedback." in json.dumps(after[2])
            if question:
                assert given_scores(uid)[1] in ([.5], {"0": .5})
            field.fill("Temporary comment.")
            change(initial).get_by_role("button", name="Discard and switch").click()
            wait_until(page, lambda: showing() == initial, "did not return")
            page.wait_for_function("id => document.activeElement.id === id", arg=menu)
            assert comment() == "Prior comment." and record(aid, uid) == after
            # The server recorded this save, but the browser never saw its reply.
            field.fill("Did that save?")
            page.route("**/gbsave.php*", lambda route: (route.fetch(), route.abort()), times=1)
            field.press("Control+Enter")
            page.locator(".gb-save-failed").wait_for()
            accepted = record(aid, uid)
            assert "Did that save?" in json.dumps(accepted[2])
            warning = change(1 - initial)
            assert "last save may have reached" in plain(warning)
            assert warning.get_by_role("button", name="Discard and switch").count() == 0
            warning.get_by_role("button", name="Save and stay here").click()
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert showing() == initial and record(aid, uid) == accepted, "retry repeated an accepted change"
            field.fill("Check again.")
            page.route("**/gbsave.php*", lambda route: route.abort(), times=1)
            field.press("Control+Enter")
            page.locator(".gb-save-failed").wait_for()
            box.fill("x")
            change(1 - initial).get_by_role("button", name="Stay and fix it").click()
            page.wait_for_function("() => document.activeElement.id === 'scorebox0'")
            assert box.input_value() == "x" and comment() == "Check again."
            assert showing() == initial and record(aid, uid) == accepted
            context.close()
    finally:
        restore()


def check_rendered_feedback(browser):
    """An editor removing the old version must not submit its rendered maths on the new one."""
    try:
        for question, size in ((False, "laptop"), (True, "phone")):
            restore()
            original = record(2, 7)
            context, page = open_page(browser, size, "rrivera")
            path = "/assess2/gbviewassess.php?cid=1&aid=2&uid=7"
            go(page, path)
            page.locator("#scorebox0").fill("8")
            save_here(page)
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            work = record(2, 7)[2]
            first, second = work["assess_versions"][0], original[2]["assess_versions"][0]

            def response(attempt):
                return attempt["questions"][0]["question_versions"][0]

            formula = '<p>First comment. <span class="AM">`x^2`</span></p>'
            response(first)["feedback"] = formula
            response(second)["feedback"] = "<p>Second comment.</p>"
            response(second)["tries"][0][0]["stuans"] = "Second explanation."
            if question:
                first["questions"][0]["question_versions"].append(response(second))
                method, menu, status = "by_question", "qselect0", record(1, 7)[1]
            else:
                work["assess_versions"].append(second)
                method, menu, status = "by_assessment", "assess_select", original[1]
            database("UPDATE imas_assessments SET submitby='%s',defattempts=2 WHERE id=2" % method,
                     "UPDATE imas_assessment_records SET status=%d,scoreddata=UNHEX('%s') WHERE assessmentid=2 AND userid=7"
                     % (int(status), zlib.compress(json.dumps(work).encode()).hex()))
            before = record(2, 7)
            go(page, path)
            field = page.locator("#fb0")
            field.wait_for()
            page.wait_for_function("() => tinymce.get('fb0')?.initialized")

            def show(index):
                page.evaluate("window.oldEditor = tinymce.get('fb0')")
                page.locator("#" + menu).click()
                page.locator("#%s_%d" % (menu, index)).click()
                page.wait_for_function("() => tinymce.get('fb0')?.initialized && tinymce.get('fb0') !== window.oldEditor")

            if "Second" in field.inner_text():
                show(0)
            field.locator("img.AMimg").wait_for(state="attached")
            show(1)
            assert field.inner_text().strip() == "Second comment." and record(2, 7) == before
            page.locator("#scorebox0").fill("6")
            with page.expect_request("**/gbsave.php*") as sent:
                page.locator(".gb-savebar button.primary", has_text="Save").click()
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert "First comment." not in sent.value.post_data
            attempts = record(2, 7)[2]["assess_versions"]
            answers = attempts[0]["questions"][0]["question_versions"] if question else [response(v) for v in attempts]
            assert len(answers) == 2 and answers[0]["feedback"] == formula
            assert answers[1]["feedback"] == "<p>Second comment.</p>" and answers[1]["scoreoverride"]
            context.close()
    finally:
        restore()


def check_practice_comment(browser):
    """Only the whole-assignment note can be saved on practice. No graded attempt is created."""
    try:
        for size in ("laptop", "phone"):
            restore()
            rehearsal = record(2, 7)[2]
            if size == "phone":
                # Existing practice feedback must not take a real answer out of the grading queue.
                rehearsal["assess_versions"][0]["questions"][0]["question_versions"][0]["feedback"] = "Practice only."
            database("UPDATE imas_assessment_records SET practicedata=UNHEX('%s'),status=status|16 WHERE assessmentid=2 AND userid=7"
                     % zlib.compress(json.dumps(rehearsal).encode()).hex(),
                     "DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',%d,id FROM imas_users WHERE SID='rrivera'" % int(size == "phone"))
            context, page = open_page(browser, size, "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&fb=1")
            field = page.locator("#qwrap1 #fb0")
            field.wait_for()
            progress = page.locator(".gb-left")
            assert "0 of 4 graded" in plain(progress)
            menu = page.locator("#assess_select")
            menu.click()
            page.locator("#assess_select_1").click()
            wait_until(page, lambda: "Practice" in plain(menu), "did not open practice")
            assert "0 of 4 graded" in plain(progress)
            if size == "phone":
                assert "Practice only." in plain(page.locator("#qwrap1"))
                assert page.locator("#qwrap1 .gb-headscore").is_visible()
            assert not page.locator("#qwrap1 .gb-scorerow").count()
            before = record(2, 7)
            assert "Practice doesn’t change the student’s grade." in page.locator("body").inner_text()
            assert "Give a score first" not in plain(page.locator(".gb-savebar"))
            assert "To grade" not in plain(page.locator("#qwrap1"))
            assert not page.locator("#qwrap1 .gb-fbadd, #qwrap1 .gb-comment-field, #scorebox0").count()
            page.locator("details.gb-more summary").click()
            page.get_by_role("button", name="Feedback on the whole assignment").click()
            page.locator("#fbgen").fill("Practice note.")
            page.locator("#fbgen").press("Control+Enter")
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert overflow(page) <= 0
            practice = database(ask="SELECT HEX(practicedata) FROM imas_assessment_records WHERE userid=7 AND assessmentid=2")[0][0]
            assert "Practice note." in json.loads(zlib.decompress(bytes.fromhex(practice)))["assess_versions"][0]["feedback"]
            stored = record(2, 7)
            assert stored[0] == before[0] and stored[2]["assess_versions"] == before[2]["assess_versions"]
            assert "0 of 4 graded" in plain(progress)
            menu.click()
            page.locator("#assess_select_0").click()
            field.wait_for()
            assert "To grade" in plain(page.locator("#qwrap1")) and page.locator("#scorebox0").is_visible()
            assert "0 of 4 graded" in plain(progress)
            assert "Practice note." not in page.locator("body").inner_text()
            context.close()
    finally:
        restore()


def check_grading_after_loading_versions(browser):
    """The first blank keeps keyboard focus when a later question also needs its latest version."""
    try:
        work = record(1, 6)[2]
        versions = work["assess_versions"][0]["questions"][2]["question_versions"]
        versions.append(versions[0])
        database("UPDATE imas_assessments SET defattempts=2 WHERE id=1",
                 "UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=1 AND userid=6" %
                 zlib.compress(json.dumps(work).encode()).hex())

        def waits(route):
            response = route.fetch()
            data = response.json()
            questions = data["assess_versions"][0]["questions"]
            # Use the first copy for the previous best. The newer answer needs a teacher.
            questions[2].sort(key=lambda version: version.get("html") is None)
            questions[2][0]["scored"] = True
            questions[2][1].pop("scored", None)
            for version in (questions[1][0], questions[2][1]):
                for part in version["parts"]:
                    part["req_manual"] = True
            route.fulfill(response=response, json=data)

        context, page = open_page(browser, "laptop", "rrivera")
        held = []
        page.route("**/gbloadassess.php*", waits)
        page.route("**/gbloadquestionver.php*", lambda route: held.append(route))
        page.goto(BASE + "/assess2/gbviewassess.php?cid=1&aid=1&uid=6&from=waiting&of=4&was=2-7-0-0")
        wait_until(page, lambda: len(held) == 1, "did not request the newer version")
        page.locator(".gb-loading-version").wait_for()
        held[0].continue_()
        page.locator(".gb-loading-version").wait_for(state="hidden")
        page.wait_for_function("() => document.activeElement.id === 'scorebox1'")
        assert "Version 2" in plain(page.locator("#qselect2"))
        context.close()
    finally:
        restore()


def check_move_attempt(browser):
    """A move must not put a score or comment onto a different attempt, even after a lost reply."""
    def attempts():
        versions = record(2, 7)[2]["assess_versions"]
        questions = [v["questions"][0]["question_versions"][0] for v in versions]
        return [(q["tries"][0][0]["stuans"], q.get("feedback")) for q in questions]

    try:
        for lost, practice in ((False, False), (True, False), (False, True), (True, True)):
            restore()
            work = record(2, 7)[2]
            if practice:
                database("UPDATE imas_assessment_records SET practicedata=scoreddata,status=status|16 WHERE assessmentid=2 AND userid=7")
            versions = work["assess_versions"]
            versions.append(json.loads(json.dumps(versions[0])))
            for version, word in zip(versions, ("First", "Second")):
                question = version["questions"][0]["question_versions"][0]
                question["tries"][0][0]["stuans"] = word + " explanation."
                question["feedback"] = word + " saved comment."
            database("UPDATE imas_assessments SET defattempts=2,keepscore='last' WHERE id=2",
                     "UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=2 AND userid=7" %
                     zlib.compress(json.dumps(work).encode()).hex(),
                     "DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',0,id FROM imas_users WHERE SID='rrivera'")
            context, page = open_page(browser, "phone" if lost else "laptop", "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&av=0")
            field, score = page.locator("#fb0"), page.locator("#scorebox0")
            move = page.get_by_role("button", name="Make this the last attempt", exact=True)
            move.wait_for()
            assert field.input_value() == "First saved comment."
            if practice and lost:
                # A teacher may have followed a link to the question without an attempt number.
                page.evaluate("history.replaceState(null, '', '?cid=1&aid=2&uid=7#qwrap1')")
            requests = []
            page.on("request", lambda r: requests.append(r) if "gbsetlast.php" in r.url else None)
            field.fill("Only for first.")
            assert move.is_disabled() and "Save" in page.locator("#gb-before-move").inner_text()
            score.fill("7")
            assert move.is_disabled() and not requests and overflow(page) <= 0
            field.press("Control+Enter")
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            assert attempts() == [("First explanation.", "Only for first."), ("Second explanation.", "Second saved comment.")]
            saved = record(2, 7)
            move.click()
            dialog = page.get_by_role("alertdialog")
            dialog.get_by_role("button", name="Cancel").click()
            assert record(2, 7) == saved and not requests
            move.click()
            held = []
            page.route("**/gbsetlast.php*", lambda route: held.append(route))
            dialog.get_by_role("button").last.click()
            wait_until(page, lambda: len(held) == 1, "move was not sent")
            assert field.evaluate("e => e.closest('[inert]') !== null")
            if lost:
                held[0].fetch()
                held[0].abort()
                reload = page.get_by_role("link", name="Reload attempts")
                reload.wait_for()
                assert score.count() == 0 and field.count() == 0, "editable attempts in an unknown order"
                assert overflow(page) <= 0 and "av=" not in reload.get_attribute("href")
                assert "#" not in reload.get_attribute("href")
                reload.click()
            else:
                held[0].continue_()
            wait_until(page, lambda: "Attempt 2" in plain(page.locator("#assess_select")), "wrong attempt after move")
            assert len(requests) == 1 and score.input_value() == "7" and field.input_value() == "Only for first."
            assert attempts() == [("Second explanation.", "Second saved comment."), ("First explanation.", "Only for first.")]
            assert record(2, 7)[0] == 7
            assert move.count() == 0, "practice is separate from the graded attempts"
            if practice:
                original = database(ask="SELECT HEX(practicedata) FROM imas_assessment_records WHERE assessmentid=2 AND userid=7")
                field.fill("Still for the first.")
                score.fill("8")
                field.press("Control+Enter")
                page.locator(".gb-saved", has_text=SAVED).wait_for()
                assert database(ask="SELECT HEX(practicedata) FROM imas_assessment_records WHERE assessmentid=2 AND userid=7") == original
                assert record(2, 7)[0] == 8
                assert attempts() == [("Second explanation.", "Second saved comment."), ("First explanation.", "Still for the first.")]
                menu = page.locator("#assess_select")
                menu.click()
                page.locator("#assess_select_2").click()
                wait_until(page, lambda: "Practice" in plain(menu), "practice disappeared")
                menu.click()
                assert "Attempt 1" in plain(page.locator("#assess_select_0"))
                assert "Attempt 2" in plain(page.locator("#assess_select_1"))
                page.locator("#assess_select_1").click()
                wait_until(page, lambda: "Attempt 2" in plain(menu), "moved attempt disappeared")
                assert field.input_value() == "Still for the first." and score.input_value() == "8"
            context.close()
    finally:
        restore()


def check_delete_attempt_feedback(browser):
    """Pending feedback cannot follow a position when the underlying attempt is deleted."""
    try:
        for lost in (False, True):
            restore()
            work = record(2, 7)[2]
            versions = work["assess_versions"]
            versions.append(json.loads(json.dumps(versions[0])))
            for version, word in zip(versions, ("First", "Second")):
                question = version["questions"][0]["question_versions"][0]
                question["feedback"] = word + " comment."
                question["tries"][0][0]["stuans"] = word + " answer."
            database("UPDATE imas_assessments SET defattempts=2,keepscore='last' WHERE id=2",
                     "UPDATE imas_assessment_records SET scoreddata=UNHEX('%s') WHERE assessmentid=2 AND userid=7" %
                     zlib.compress(json.dumps(work).encode()).hex(),
                     "DELETE FROM imas_user_prefs WHERE item='useed' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                     "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'useed',0,id FROM imas_users WHERE SID='rrivera'")
            context, page = open_page(browser, "phone" if lost else "laptop", "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7&av=0")
            field = page.locator("textarea#fb0")
            page.wait_for_function("() => document.getElementById('fb0')?.value === 'First comment.'")
            before = record(2, 7)
            field.fill("Only on the deleted answer.")
            details = page.locator("details.gb-more")
            if not details.evaluate("e => e.open"):
                details.locator("summary").click()
            delete = page.get_by_role("button", name="Delete this attempt", exact=True)
            dialog = page.get_by_role("alertdialog")
            delete.click()
            assert "Save your changes" in plain(dialog) and dialog.get_by_role("button").count() == 1
            dialog.get_by_role("button", name="Cancel").click()
            assert record(2, 7) == before and field.input_value() == "Only on the deleted answer."
            field.press("Control+Enter")
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            held = []
            page.route("**/gbclearattempt.php*", lambda route: held.append(route))
            delete.click()
            dialog.get_by_role("button", name="Delete work").click()
            wait_until(page, lambda: len(held) == 1, "no delete request")
            assert not dialog.count() and field.evaluate("e => !!e.closest('[inert]')")
            if lost:
                held[0].fetch()
                held[0].abort()
                reload = page.get_by_role("link", name="Reload attempts")
                reload.wait_for()
                assert not field.count()
                reload.click()
            else:
                held[0].continue_()
            page.wait_for_function("() => document.getElementById('fb0')?.value === 'Second comment.'")
            page.locator("#scorebox0").fill("6")
            field.press("Control+Enter")
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            score, _, saved, _ = record(2, 7)
            assert score == 6 and len(saved["assess_versions"]) == 1 and len(held) == 1
            remaining = saved["assess_versions"][0]["questions"][0]["question_versions"][0]
            assert remaining["feedback"] == "Second comment." and remaining["tries"][0][0]["stuans"] == "Second answer."
            context.close()
    finally:
        restore()


def check_change_same_attempt(browser):
    """ "Change this score" opens the attempt that was scored, and the score it is told with is the gradebook's.

    Changes scores, so it restores the seed data when it's done."""
    try:
        for submitby in ("by_assessment", "by_question"):
            restore()
            waiting = record(2, 7)
            context, page = open_page(browser, "laptop", "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7")
            page.locator("#scorebox0").fill("8")
            save_here(page)
            page.locator(".gb-saved", has_text=SAVED).wait_for()
            # a second attempt, which waits, after the first got 8
            work = record(2, 7)[2]
            again = waiting[2]["assess_versions"][0]
            answer = again["questions"][0]["question_versions"][0]["tries"][0][0]
            answer["stuans"] = "My second attempt."
            if submitby == "by_question":
                work["assess_versions"][0]["questions"][0]["question_versions"] += again["questions"][0]["question_versions"]
            else:
                work["assess_versions"].append(again)
            database("UPDATE imas_assessments SET submitby='%s',defattempts=2 WHERE id=2" % submitby,
                     "UPDATE imas_assessment_records SET status=%d,scoreddata=UNHEX('%s') WHERE assessmentid=2 AND userid=7"
                     % (int(waiting[1]), zlib.compress(json.dumps(work).encode()).hex()))
            go(page, "/course/report-ungraded.php?cid=1")
            page.locator(".stem-waiting a", has_text="Priya Nair").click()
            second = page.get_by_text("My second attempt.")
            second.wait_for()
            box = page.locator("#scorebox0")
            assert box.input_value() == "", submitby
            box.fill("3")
            box.press("Enter")
            told = page.locator(".gb-saved", has_text="Change this score")
            told.wait_for()
            assert "Saved Priya Nair. Score in gradebook: 8 of 10." in plain(told), (submitby, plain(told))
            page.get_by_role("link", name="Change this score").click()
            second.wait_for()
            page.wait_for_function("document.querySelector('#scorebox0')?.value === '3'")
            context.close()
    finally:
        restore()


def check_review_save_in_reach(browser):
    """Save is reachable from the first edit, including while writing feedback above a phone keyboard."""
    def reachable(page, bar):
        # A locator click scrolls first, which would hide a regression here.
        assert overflow(page) <= 0 and bar.count() == 1
        assert bar.evaluate("""bar => {
            const b = bar.getBoundingClientRect(), button = bar.querySelector('button.primary');
            const r = button.getBoundingClientRect();
            return b.top >= 0 && b.bottom <= innerHeight + 1 && r.height >= 44 &&
                [r.top + 2, r.bottom - 2].every(y => button.contains(document.elementFromPoint(r.left + r.width / 2, y)));
        }"""), (page.viewport_size, bar.bounding_box(), plain(bar))

    try:
        for size in ("laptop", "phone"):
            restore()
            context, page = open_page(browser, size, "rrivera")
            held = []
            page.route("**/gbsave.php*", lambda route: held.append(route))
            go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
            bar = page.locator(".gb-savebar")
            main, status = bar.locator("button.primary"), bar.get_by_role("status")
            box = page.locator("#scorebox1")
            box.fill("5")
            assert page.evaluate("document.documentElement.scrollHeight > 2 * innerHeight")
            assert "1 change not saved" in plain(status) and main.is_enabled()
            if size == "phone":
                # Some keyboards pan and shrink only the visual viewport. The field
                # starts above its new top, while Save would be below its bottom.
                assert box.evaluate("""box => {
                    window.scrollBy(0, box.getBoundingClientRect().top - 40);
                    const view = window.visualViewport;
                    Object.defineProperties(view, {
                        offsetTop: {value: 120, configurable: true},
                        height: {value: 360, configurable: true}
                    });
                    try {
                        view.dispatchEvent(new Event('resize'));
                        const r = box.getBoundingClientRect(), b = document.querySelector('.gb-savebar').getBoundingClientRect();
                        return document.activeElement === box && r.top >= view.offsetTop && r.bottom < b.top &&
                            Math.abs(b.bottom - view.offsetTop - view.height) <= 1;
                    } finally {
                        delete view.offsetTop;
                        delete view.height;
                        view.dispatchEvent(new Event('resize'));
                    }
                }"""), "the keyboard hides the score or Save"
                # Other keyboards resize the layout viewport too.
                page.evaluate("scrollTo(0, 0)")
                page.set_viewport_size({"width": 320, "height": 360})
                page.wait_for_function("""() => {
                    const r = document.querySelector('#scorebox1').getBoundingClientRect();
                    return r.top >= 0 && r.bottom < document.querySelector('.gb-savebar').getBoundingClientRect().top;
                }""")
            else:
                assert page.locator("#qwrap2 .gb-enter").is_visible()
            reachable(page, bar)
            page.locator("#qwrap2").get_by_role("button", name="Add feedback").click()
            comment = page.locator("#fb1.mce-content-body")
            comment.click()
            for line in range(8):
                page.keyboard.type("Step %d" % (line + 1))
                page.keyboard.press("Enter")
            page.keyboard.type("Check the signs.")
            assert "2 changes not saved" in plain(status) and not held
            page.wait_for_function("""() => {
                const tools = [...document.querySelectorAll('.tox-tinymce-inline')].find(e => e.checkVisibility());
                return document.activeElement.id === 'fb1' && tools &&
                    tools.getBoundingClientRect().bottom <= document.querySelector('.gb-savebar').getBoundingClientRect().top;
            }""")
            reachable(page, bar)
            r = main.bounding_box()
            tap = page.touchscreen.tap if size == "phone" else page.mouse.click
            with page.expect_request("**/gbsave.php*"):
                tap(r["x"] + r["width"] / 2, r["y"] + r["height"] / 2)
            assert main.is_disabled() and "Saving Devon Brooks" in plain(status) and len(held) == 1
            reachable(page, bar)
            held[0].abort()
            bar.get_by_role("button", name="Try again").wait_for()
            assert "Not saved" in plain(status) and box.input_value() == "5" and "Check the signs." in comment.inner_text()
            reachable(page, bar)
            page.unroute_all()
            main.press("Enter")
            status.filter(has_text=SAVED).wait_for()
            score, _, work, writes = record(1, 6)
            assert "15 of 50" in plain(status) and score == 15 and writes == 1 and "Check the signs." in json.dumps(work)
            reachable(page, bar)
            context.close()

        # All right and folded up. The single bar follows the work on a short page.
        context, page = open_page(browser, "laptop", "rrivera")
        page.set_viewport_size({"width": 1280, "height": 1100})
        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=5")
        bar, box = page.locator(".gb-savebar"), page.locator("#scorebox0")
        box.fill("9")
        reachable(page, bar)
        last = page.locator("#qwrap5").bounding_box()
        assert last["y"] + last["height"] <= bar.bounding_box()["y"]
        assert bar.evaluate("e => document.documentElement.scrollHeight <= innerHeight && e.getBoundingClientRect().bottom < innerHeight")
        box.press("Enter")
        bar.get_by_role("status").filter(has_text=SAVED).wait_for()
        assert "49 of 50" in plain(bar) and "uid=5" in page.url
        context.close()
    finally:
        restore()


def check_review_bar(browser):
    """Reviewing scored work: a save bar that says how things stand from the start, Undo, and a question before anything is lost.

    Changes scores, so it restores the seed data when it's done."""
    screen = "/assess2/gbviewassess.php?cid=1&aid=1&uid=6"
    try:
        restore()
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            go(page, screen)
            bar, box = page.locator(".gb-savebar"), page.locator("#scorebox1")
            box.wait_for()
            before = record(1, 6)
            rest = lambda: "No changes yet" in plain(bar) and bar.locator("button.primary").is_disabled()
            assert rest(), "nothing says that every change is saved: " + plain(bar)
            assert "Student 2 of 7" in plain(page.locator(".gb-stuplace")) and "with work" in plain(page.locator(".gb-stuplace"))
            chips = page.locator(".gb-sorts a")
            assert chips.all_inner_texts() == ["2", "3", "4", "5"] and "Wrong:" in page.locator(".gb-sorts").inner_text()
            assert all(min(chip.bounding_box()["width"], chip.bounding_box()["height"]) >= 44 for chip in chips.all()), size
            # a right answer is one line that still has its score box, and the line opens it
            first = page.locator("#qwrap1 .bigquestionwrap")
            assert first.bounding_box()["height"] <= 64 and page.locator("#scorebox0").is_visible(), (size, first.bounding_box())
            if size == "phone":
                page.set_viewport_size({"width": 360, "height": SIZES[size][1]})
                assert first.bounding_box()["height"] <= 64, "the line breaks in two on a narrow phone"
                page.set_viewport_size({"width": SIZES[size][0], "height": SIZES[size][1]})
            # an open question menu covers the next question's dots
            page.locator("#qmore1").click()
            for item in page.locator("#qmenu1 li").all():
                item.scroll_into_view_if_needed()
                assert item.evaluate("""item => { const r = item.getBoundingClientRect();
                    return [.1, .5, .9].every(part => item.contains(document.elementFromPoint(r.left + r.width * part, r.top + r.height / 2))); }"""), \
                    (size, item.inner_text(), "something lies over the open menu")
            page.locator("#qmore1").click()
            page.get_by_role("button", name=re.compile("^Show question .*1")).click()
            assert first.bounding_box()["height"] > 100, "the question does not open"
            page.locator("#scorebox0").fill("9")  # the box is not under the line that folds it
            box.fill("5")
            at = bar.bounding_box()
            assert at["y"] + at["height"] <= SIZES[size][1] + 1, "%s: the bar is off the screen %s" % (size, at)
            assert "2 changes not saved" in plain(bar) and bar.locator("button.primary").inner_text() == "Save", plain(bar)
            bar.get_by_role("button", name="Undo").click()
            page.get_by_role("alertdialog").get_by_role("button", name="Undo").click()
            bar.get_by_text("No changes yet").wait_for()
            assert (page.locator("#scorebox0").input_value(), box.input_value()) == ("10", "0"), "Undo leaves what was typed"
            assert record(1, 6) == before
            # leaving: stay, or go without saving, or save and go
            box.fill("5")
            page.locator(".breadcrumb a", has_text="Gradebook").click()
            ask = page.get_by_role("dialog", name="Save your changes?")
            assert ask.bounding_box()["x"] >= 0 and overflow(page) <= 0
            ask.get_by_role("button", name="Stay").click()
            assert box.input_value() == "5" and "gbviewassess" in page.url
            box.fill("5x")
            page.get_by_role("link", name="Next student").click()
            wrong = page.get_by_role("dialog", name="A score is not a number")
            assert wrong.get_by_role("button", name="Save").count() == 0, "offers to save a typo"
            wrong.get_by_role("button", name="Stay and fix it").click()
            box.fill("5")
            page.locator(".breadcrumb a", has_text="Gradebook").click()
            ask.get_by_role("button", name="Leave without saving").click()
            page.wait_for_url("**/course/gradebook.php?*")
            assert record(1, 6) == before, "left without saving, and it was saved"
            go(page, screen)
            box.fill("5")
            page.get_by_role("link", name="Next student").click()
            ask.get_by_role("button", name="Save").click()
            next_student(page, "Devon Brooks")
            assert "uid=6" not in page.url and record(1, 6)[0] == 15, record(1, 6)[0]
            # an emptied box takes the teacher's score away again, and one that never had one shows what it had
            go(page, screen)
            box.fill("")
            box.press("Enter")
            page.locator(".gb-saved", has_text="10 of 50").wait_for()
            assert record(1, 6)[0] == 10
            page.locator("#scorebox2").fill("")
            page.locator("#scorebox2").press("Tab")
            assert page.locator("#scorebox2").input_value() == "0" and bar.locator("button.primary").is_disabled() and "not saved" not in plain(bar)
            context.close()
        # after a save that got no answer Undo is not offered, and while one is on its way leaving is asked about
        context, page = open_page(browser, "laptop", "rrivera")
        page.route("**/gbsave.php*", lambda route: route.abort())
        go(page, screen)
        page.locator("#scorebox1").fill("5")
        page.locator(".gb-savebar button.primary").click()
        page.get_by_role("button", name="Try again").wait_for()
        page.locator("#scorebox1").fill("6")
        assert page.locator(".gb-savebar").get_by_role("button", name="Undo").count() == 0
        page.unroute_all()
        page.route("**/gbsave.php*", lambda route: None)
        page.locator(".gb-savebar button.primary").click()
        assert page.locator("#questionwrap1").evaluate("e => e.closest('[inert]') === null"), "the student's work is locked too"
        page.locator(".breadcrumb a", has_text="Gradebook").click()
        page.get_by_role("dialog", name="Still saving").get_by_role("button", name="Keep waiting").click()
        assert "gbviewassess" in page.url
        page.unroute_all(behavior="ignoreErrors")
        context.close()
    finally:
        restore()


def check_student_page(browser):
    """One student's grades: every row opens the work, and its menu excuses that row alone."""
    excused = "SELECT userid,typeid FROM imas_excused"
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            page.on("dialog", lambda dialog: dialog.accept())
            go(page, "/course/gradebook.php?cid=1&stu=6")
            assert page.locator("h1").inner_text() == "Devon Brooks" and overflow(page) <= 0, size
            assert "low scores" in page.locator(".stem-standing").inner_text(), "nothing says why the student is listed"
            assert page.get_by_role("button", name="Message Devon").is_visible(), "no way to write to the student"
            assert page.locator("#qform input[type=checkbox]:visible").count() == 0, "tick boxes before anyone asks for them"
            rows = page.locator("#qform table.gbstu:not(.gbtot) tbody tr:not(.stem-group)")
            assert rows.locator("th a").count() == rows.count() == 4, "an assignment cannot be opened from its row"
            if size == "phone":
                assert max(row.bounding_box()["height"] for row in rows.all()) <= 90, "a row takes more than its lines"
            row = rows.filter(has_text="Explain your reasoning")
            row.locator("summary").click()
            panel = row.locator(".stem-tool-panel").bounding_box()
            assert panel["x"] >= 0 and panel["x"] + panel["width"] <= SIZES[size][0], (size, panel)
            row.get_by_role("button", name="Excuse").click()
            page.wait_for_load_state("networkidle")
            assert database(ask=excused) == [[6, 2]], "%s: excused %s" % (size, database(ask=excused))
            go(page, "/course/gradebook.php?cid=1&stu=6")
            row.locator("summary").click()
            row.get_by_role("button", name="Un-excuse").click()
            page.wait_for_load_state("networkidle")
            assert database(ask=excused) == [], "%s: %s" % (size, database(ask=excused))

            go(page, "/course/gradebook.php?cid=1&stu=6")
            page.locator(".stem-class-tools > summary").click()
            page.get_by_role("link", name="Select several assignments").click()
            several = page.get_by_role("button", name="Give more time")
            assert page.locator("#qform input[type=checkbox]:visible").count() == 4 and overflow(page) <= 0, size
            assert page.locator("#stem-gb-bulk button.stem-needs-tick:enabled").count() == 0, "acts on nothing"
            rows.nth(1).locator("input[type=checkbox]").check()
            assert page.locator("#stem-gb-bulk .stem-ticked").inner_text() == "1"
            page.locator("#stem-gb-bulk").get_by_role("button", name="Done").click()
            assert page.locator("#qform input[type=checkbox]:visible").count() == 0, "Done leaves the boxes"
            page.get_by_role("button", name="Next student").click()
            page.wait_for_url("**stu=*")
            next_student(page, "Devon Brooks")
            context.close()
    finally:
        restore()


def check_enter_saves_scores(browser):
    """Enter in a typed-in score saves that score and nothing else, and no form acts on ticked students by itself.

    Changes scores, so it restores the seed data when it's done."""
    kept = "SELECT gi.name,g.score FROM imas_grades AS g JOIN imas_gbitems AS gi ON gi.id=g.gradetypeid " \
        "WHERE g.gradetype='offline' AND g.userid=6 ORDER BY gi.name"
    try:
        database("INSERT INTO imas_gbitems (courseid,name,points,showdate,gbcategory,cntingb,rubric,tutoredit,outcomes) VALUES "
                 "(1,'Notebook check',20,1766000000,0,1,0,0,''),(1,'Poster',10,1766000000,0,1,0,0,'')",
                 "INSERT INTO imas_grades (gradetype,gradetypeid,userid,score,feedback) SELECT 'offline',id,6,8,'' FROM imas_gbitems "
                 "WHERE name='Notebook check'")
        for size in ("laptop", "phone"):
            context, page = open_page(browser, size, "rrivera")
            asked = []
            page.on("dialog", lambda dialog: (asked.append(dialog.message), dialog.accept()))
            for name, box, score in (("Notebook check", "score[", 12 if size == "laptop" else 15), ("Poster", "score[", 9)):
                go(page, "/course/gradebook.php?cid=1&stu=6")
                page.locator(".stem-class-tools > summary").click()
                page.get_by_role("button", name="Change scores from paper").click()
                typed = page.locator("#myTable tbody tr", has_text=name).locator("input[name*='%s']" % box)
                typed.click()  # nothing lies over it
                typed.fill(str(score))
                with page.expect_navigation():
                    typed.press("Enter")
                assert [float(s) for n, s in database(ask=kept) if n == name] == [score], (size, name, database(ask=kept))
            assert asked == [] and database(ask="SELECT * FROM imas_excused") == [], "Enter excused something: %s" % asked
            # whatever has the focus, Enter in these forms never presses a button that acts on students
            for path in ("gradebook.php?cid=1", "gradebook.php?cid=1&stu=6", "isolateassessgrade.php?cid=1&aid=1"):
                go(page, "/course/" + path)
                first = page.evaluate("""() => [...document.querySelectorAll('#qform, #sform')].map(form => {
                    const button = [...form.elements].find(el => el.type === 'submit');
                    return button ? button.name + button.id : '';
                })""")
                assert len(first) == 1 and first[0] in ("", "savechgbtn"), "Enter on %s presses %s" % (path, first)
            context.close()
    finally:
        restore()


def check_override_kept(browser):
    """A score for the whole assignment cannot be typed while a save is on its way, and nothing typed is left without a warning.

    Changes scores, so it restores the seed data when it's done."""
    screen = "/assess2/gbviewassess.php?cid=1&aid=1&uid=6"
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        asked = []
        page.on("dialog", lambda dialog: (asked.append(dialog.type), dialog.dismiss()))

        def leave(what):
            del asked[:]
            page.evaluate("setTimeout(() => { location.href = '../course/gradebook.php?cid=1'; }, 0)")
            page.wait_for_timeout(700)
            assert asked == ["beforeunload"] and "gbviewassess.php" in page.url, "no warning about " + what

        held = []
        page.route("**/gbsave.php*", lambda route: held.append(route) if page.hold else route.continue_())
        page.hold = False
        go(page, screen)
        more, override = page.locator(".gb-more-top > summary"), page.locator("#assessoverride")
        more.click()
        page.get_by_role("button", name="Override").click()
        override.fill("30")
        leave("an override that is not saved")
        page.get_by_role("button", name="Save", exact=True).click()
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        assert float(record(1, 6)[0]) == 30, record(1, 6)[0]

        # another save, a slow one: the override waits like the scores do
        page.hold = True
        page.locator("#scorebox1").fill("4")
        page.get_by_role("button", name="Save", exact=True).click()
        page.wait_for_function("document.querySelector('.gb-savebar').textContent.includes('Saving')")
        override.evaluate("box => box.focus()")
        page.keyboard.type("5")
        assert override.input_value() == "30" and override.evaluate("box => box.closest('[inert]') !== null"), \
            "an override can be typed into a save on its way"
        assert "Saving" in page.locator(".gb-savebar").inner_text(), "the save is forgotten"
        page.hold = False
        held.pop().continue_()
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        override.fill("35")
        assert "1 change not saved" in plain(page.locator(".gb-saved")), \
            "a typed override looks saved"
        leave("a changed override")
        override.press("Enter")
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        assert float(record(1, 6)[0]) == 35, record(1, 6)[0]

        page.locator("#scorebox0").fill("ten")
        leave("a score that is not a number")
        page.locator("#scorebox0").fill("10")
        del asked[:]
        page.evaluate("setTimeout(() => { location.href = '../course/gradebook.php?cid=1'; }, 0)")
        page.wait_for_url("**/course/gradebook.php?cid=1")
        assert asked == [], "a warning with nothing to lose"

        # Enter once more after a save changes nothing, on the screen or in the record
        go(page, screen.replace("uid=6", "uid=9"))
        page.locator("#scorebox1").fill("7")
        page.locator("#scorebox1").press("Enter")
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        before, words = record(1, 9), page.locator(".gb-saved").inner_text()
        page.locator("#scorebox1").press("Enter")
        page.wait_for_timeout(500)
        said = page.locator(".gb-saved").inner_text()
        assert "Saved." in said and said == words and record(1, 9) == before, said
        go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7")
        page.locator("#scorebox0").fill("7")
        save_here(page)
        page.locator(".gb-saved", has_text=SAVED).wait_for()
        # a save number that is no number is no error
        answer = page.context.request.post(BASE + "/assess2/gbsave.php?cid=1&aid=2&uid=7", form={
            "scores": "{}", "feedback": "{}", "practice": "0", "save[]": "abcdefgh12-1"})
        assert answer.ok and float(answer.json()["gbscore"]) == 7, answer.status
        context.close()
    finally:
        restore()


def check_gradebook_phone_links(browser):
    """On a phone the chosen assignment leads where its heading does, and a class with sections keeps its choices in line."""
    try:
        database("INSERT INTO imas_gbitems (courseid,name,points,showdate,gbcategory,cntingb,rubric,tutoredit,outcomes) VALUES "
                 "(1,'Notebook check',20,1766000000,0,1,0,0,'')",
                 "INSERT INTO imas_forums (courseid,name,description,startdate,enddate,replyby,postby,points,cntingb,gbcategory,"
                 "avail,settings,defdisplay,sortby,postinstr,replyinstr,taglist,outcomes,forumtype,caltag,rubric,tutoredit,groupsetid,allowlate) "
                 "VALUES (1,'Class talk','',0,2000000000,1766000000,1766000000,5,1,0,1,0,0,0,'','','','',0,'',0,0,0,0)",
                 "INSERT INTO imas_items (courseid,itemtype,typeid) SELECT 1,'Forum',id FROM imas_forums WHERE name='Class talk'")
        # the gradebook lists only discussions that stand on the class page
        order, item = database(ask="SELECT itemorder,(SELECT MAX(id) FROM imas_items) FROM imas_courses WHERE id=1")[0]
        count = int(re.match(r"a:(\d+):", order).group(1))
        database("UPDATE imas_courses SET itemorder='a:%d:%si:%d;i:%d;}' WHERE id=1" % (count + 1, order.split(":", 2)[2][:-1], count, item))
        context, page = open_page(browser, "phone", "rrivera")
        for sections in (False, True):
            if sections:
                database("UPDATE imas_students SET section=IF(userid<8,'Period 3','Period 4') WHERE courseid=1")
            for width in (360, 390):
                page.set_viewport_size({"width": width, "height": 800})
                go(page, "/course/gradebook.php?cid=1")
                picks = page.locator(".stem-gb-picks > label:visible")
                assert page.locator(".stem-gb-mixed").is_visible(), "mixed work needs a key for completion counts"
                assert "3 of 4 finished" in page.locator("#myTable tr", has_text="Chen").inner_text()
                boxes = [box.bounding_box() for box in picks.all()]
                assert len(boxes) == 2 + sections and overflow(page) <= 0, (width, sections, boxes)
                assert abs(boxes[-1]["y"] - boxes[-2]["y"]) < 2, "%d: the order drops to its own line" % width
                assert all(box["height"] <= 80 for box in boxes), "%d: a label breaks: %s" % (width, boxes)
                links = page.locator(".stem-gb-ways a:visible")
                assert links.count() == 0, "links before an assignment is chosen"
                for name, words, lead in (("Linear equations practice", ["Who has finished"], "isolateassessgrade.php"),
                                          ("Notebook check", ["Everyone's scores", "Settings"], "addgrades.php"),
                                          ("Class talk", ["Settings"], "addforum.php")):
                    page.locator("#stem-gb-pick").select_option(label=name)
                    assert links.all_inner_texts() == words, (name, links.all_inner_texts())
                    assert all(a.bounding_box()["height"] >= 44 for a in links.all()) and overflow(page) <= 0, (name, width)
                    assert all(lead in a.get_attribute("href") for a in links.all()), name
        page.locator("#stem-gb-pick").select_option(label="Linear equations practice")
        links.first.click()
        page.wait_for_url("**/isolateassessgrade.php*")
        assert page.locator("h1").inner_text() == "Linear equations practice"
        # Excusing everyone from one assignment leaves completion counts for the other three.
        database("INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) "
                 "SELECT userid,courseid,'A',4,UNIX_TIMESTAMP() FROM imas_students WHERE courseid=1")
        go(page, "/course/gradebook.php?cid=1")
        assert "3 of 3 finished" in page.locator("#myTable tr", has_text="Chen").inner_text()
        # A visible assignment outside the grade can have answers to grade without any zeros in the total.
        database("UPDATE imas_assessments SET cntingb=3 WHERE courseid=1 AND id=2")
        go(page, "/course/gradebook.php?cid=1&gbmode=3")
        assert "Explain your reasoning" in page.locator("#stem-gb-pick").text_content()
        assert "Ungraded answers" not in page.locator(".stem-gb-counts").inner_text()
        database("UPDATE imas_assessments SET cntingb=1 WHERE courseid=1 AND id=2")
        # When the class has just opened, work can be counted before a grade exists.
        database("UPDATE imas_assessments SET startdate=UNIX_TIMESTAMP()-3600,enddate=UNIX_TIMESTAMP()+86400 WHERE courseid=1 AND id IN (1,2,3)",
                 "UPDATE imas_gbitems SET cntingb=0 WHERE courseid=1",
                 "UPDATE imas_forums SET cntingb=0 WHERE courseid=1",
                 "UPDATE imas_students SET locked=UNIX_TIMESTAMP()-60 WHERE courseid=1 AND userid IN "
                 "(SELECT userid FROM imas_assessment_records WHERE assessmentid=2)")
        go(page, "/course/gradebook.php?cid=1")
        sam = page.locator("#myTable tr", has_text="Whitfield")
        assert "0 of 3 finished" in sam.inner_text() and not sam.locator(".stem-row-total").count(), sam.inner_text()
        assert "Ungraded answers" not in page.locator(".stem-gb-counts").inner_text()
        context.close()
    finally:
        restore()


def check_add_students(browser):
    """A teacher adds students by name and can hand each a sign-in that works; nobody else can.

    Creates accounts, so it restores the seed data when it's done."""
    try:
        context, page = open_page(browser, "phone", "nalvarez")
        go(page, "/course/course.php?cid=2")
        page.locator(".stem-no-students").get_by_role("link", name="Add students").click()
        page.get_by_label("Type or paste").fill("Ana Lopez\nCarter, Ben\nCher")
        page.get_by_role("button", name=re.compile("^Add ")).click()
        page.get_by_text("Nobody was added yet").wait_for()
        assert "Ana Lopez" in page.get_by_label("Type or paste").input_value(), "the typed list is lost"
        page.get_by_label("Type or paste").fill("Ana Lopez\nCarter, Ben")
        page.get_by_role("button", name=re.compile("^Add (students|\\d+ students?)$")).click()
        page.locator(".stem-added-count", has_text="Added 2 students").wait_for()
        page.locator(".stem-workspace-bar").get_by_role("link", name="Assignments", exact=True).click()
        page.get_by_role("dialog").get_by_role("button", name="Stay on this page").click()
        assert page.locator(".stem-added").count() == 1, "leaving loses the passwords without asking"
        notice = plain(page.locator(".stem-signins-keep"))
        assert "only once" in notice and "New sign-in cards" in notice and "Students" in notice, notice
        assert "select the student" in notice and "Select students" in notice
        assert page.locator(".stem-card-help > summary").is_visible()
        assert "fix a name" in page.locator(".stem-card-help > summary").inner_text()
        assert "Reset password or edit details" in page.locator(".stem-card-help").text_content()
        rows = [row.split() for row in page.locator(".stem-added tbody tr").all_inner_texts()]
        assert len(rows) == 2 and overflow(page) <= 0, rows
        username = page.locator(".stem-added td.pii-username").first.inner_text()
        password = page.locator(".stem-added td.pii-security").first.inner_text()
        context.grant_permissions(["clipboard-read", "clipboard-write"])
        page.get_by_role("button", name="Copy this list").click()
        page.get_by_role("button", name="Copied").wait_for()
        copied = page.evaluate("navigator.clipboard.readText()")
        assert password in copied and copied.rstrip().endswith(BASE), "the copied list does not say where to sign in"
        page.locator(".stem-signins-next").click()  # kept, so it no longer asks
        page.wait_for_url("**/course/addassessment**")
        go(page, "/course/addstudents.php?cid=2")
        page.get_by_label("Type or paste").fill("Ana Lopez")
        page.get_by_role("button", name=re.compile("^Add (students|\\d+ students?)$")).click()
        page.get_by_text("Already in this class").wait_for()
        names = page.get_by_label("Type or paste")
        names.fill("Ana C Lopez")
        page.get_by_role("link", name="Cancel", exact=True).click()
        page.get_by_role("dialog").get_by_role("button", name="Stay on this page").click()
        assert names.input_value() == "Ana C Lopez"
        names.fill("Ana Lopez")
        page.get_by_role("link", name="Cancel", exact=True).click()
        page.wait_for_url("**/course/listusers.php?cid=2")  # everybody already here, no warning
        go(page, "/course/listusers.php?cid=2")
        assert page.locator("#myTable tbody tr").count() == 2
        # names from a file only fill the box: the teacher reads them before anybody is added
        go(page, "/course/addstudents.php?cid=2")
        chosen = page.locator(".stem-names-file input[type=file]")
        chosen.set_input_files({"name": "names.csv", "mimeType": "text/csv",
                                "buffer": 'Last name,First name\n"De La Cruz",Mia\nNguyen,Theo\n'.encode()})
        page.get_by_role("button", name="Add 2 students").wait_for()
        names = page.get_by_label("Type or paste")
        assert "Mia" in names.input_value() and "First name" not in names.input_value(), names.input_value()
        chosen.set_input_files({"name": "names.xlsx", "mimeType": "application/zip", "buffer": b"PK\x03\x04"})
        page.get_by_role("alert").filter(has_text="That file can’t be read here.").wait_for()
        assert "Mia" in names.input_value(), "a file that cannot be read empties the box"
        assert overflow(page) <= 0

        def from_file(text, coding="utf-8"):
            names.fill("")
            chosen.set_input_files({"name": "names.csv", "mimeType": "text/csv", "buffer": text.encode(coding)})
            page.wait_for_function("document.getElementById('names').value !== ''")
            return [[cell.split("\n")[0] for cell in row.locator("td").all_inner_texts()]
                    for row in page.locator(".stem-name-preview tbody tr").all()]

        order, doubt = page.locator(".stem-names-order"), page.locator(".stem-names-doubt")
        # two columns without headings are read as the same two pasted from a spreadsheet, and the page says that it guessed
        assert from_file("Ana,Lopez\nBen,Carter\n") == [["Ana", "Lopez"], ["Ben", "Carter"]]
        assert names.input_value() == "Ana\tLopez\nBen\tCarter" and order.is_visible() and doubt.is_visible()
        order.get_by_role("button", name="Swap first and last names").click()
        assert names.input_value() == "Lopez\tAna\nCarter\tBen", names.input_value()
        assert from_file("Lopez, Ana\nCarter, Ben\n") == [["Ana", "Lopez"], ["Ben", "Carter"]] and not order.is_visible()
        # a heading or a total is not a student; one that cannot be told apart is marked, and one press leaves it out
        assert from_file("Prénom,Nom\nZoë,Müller\n") == [["Zoë", "Müller"]] and not doubt.is_visible()
        assert from_file("Nachname;Vorname\nMüller;Zoë\n") == [["Zoë", "Müller"]]
        assert from_file('Student,ID,Section,Quiz 1\n"    Points Possible",,,10\n"Lopez, Ana",101,P5,8\n"Carter, Ben",102,P5,9\n') \
            == [["Ana", "Lopez"], ["Ben", "Carter"]] and not doubt.is_visible()
        assert from_file("Tên,Họ\nAnh,Tran\n") == [["Tên", "Họ"], ["Anh", "Tran"]] and doubt.is_visible()
        page.get_by_role("button", name="Leave out: Tên Họ").click()
        assert names.input_value() == "Anh\tTran" and not doubt.is_visible(), names.input_value()
        names.fill("Ana Lopez\nPoints Possible\n陳 美玲")
        assert page.locator(".stem-name-doubt").count() == 1, "only the total is in doubt"
        assert overflow(page) <= 0
        # Excel's plain CSV is not UTF-8
        assert from_file("First name,Last name\nJosé,Núñez\nZoë,D’Arcy\n", "cp1252") == [["José", "Núñez"], ["Zoë", "D’Arcy"]]
        page.get_by_role("button", name="Add 2 students").click()
        page.locator(".stem-added-count", has_text="Added 2 students").wait_for()
        assert page.locator(".stem-added tbody tr > :first-child").all_inner_texts() == ["José Núñez", "Zoë D’Arcy"]
        page.get_by_role("button", name="Copy this list").click()
        page.get_by_role("button", name="Copied").wait_for()
        go(page, "/course/addstudents.php?cid=2")
        group = ["Ari Reed", "Ben West", "Cora Lake", "Dale Stone", "Eli Rose", "Fran Bell", "Gia Gold"]
        page.locator("#names").fill("\n".join(group))
        page.get_by_role("button", name="Add 7 students").click()
        scroll = page.get_by_role("region", name="Student sign-in cards")
        scroll.wait_for()
        assert scroll.evaluate("list => list.scrollHeight > list.clientHeight && list.scrollWidth <= list.clientWidth")
        assert page.locator(".stem-cards li").count() == len(group), "print view omitted a card"
        page.get_by_role("button", name="Copy this list").click()
        page.get_by_role("button", name="Copied").wait_for()
        copied = page.evaluate("navigator.clipboard.readText()")
        assert all(n in copied for n in group), "incomplete class list"
        context.close()

        context = browser.new_context(viewport={"width": 390, "height": 844})
        page = context.new_page()
        sign_in(page, username, password)
        page.wait_for_url("**action=forcechgpwd*")
        page.get_by_label("The password you just used").wait_for()
        context.close()

        context, page = open_page(browser, "laptop", "nalvarez")
        go(page, "/admin/importstu.php?cid=2")
        assert page.locator("input[type=file]").count() == 0, "a teacher can enroll other people's accounts by file"
        context.close()

        context, page = open_page(browser, "laptop", "jprice")
        go(page, "/course/addstudents.php?cid=1")
        assert page.locator("textarea#names").count() == 0, "a student can add students"
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_one_width(browser):
    """Every tab of a class ends at the same right edge on a laptop, so nothing jumps sideways between them; on a phone the
    button beside a tab's title stands clear of the line over it."""
    context, page = open_page(browser, "laptop", "rrivera")
    ends = {}
    for path in ("/index.php", "/course/course.php?cid=1", "/course/listusers.php?cid=1", "/course/gradebook.php?cid=1",
                 "/course/gradebook.php?cid=1&stu=6", "/course/addassessment2.php?cid=1&id=4", "/course/addquestions2.php?cid=1&aid=4",
                 "/course/addstudents.php?cid=1", "/assess2/gbviewassess.php?cid=1&aid=1&uid=6", "/forms.php?action=enroll"):
        go(page, path)
        ends[path] = page.evaluate("() => { const e = document.querySelector('.mainbody > .midwrapper');"
                                   " return Math.round(e.getBoundingClientRect().right - parseFloat(getComputedStyle(e).paddingRight)); }")
    assert len(set(ends.values())) == 1, "pages end at different places: %s" % ends
    context.close()
    context, page = open_page(browser, "phone", "rrivera")
    for width in (360, 390):
        page.set_viewport_size({"width": width, "height": 844})
        go(page, "/course/listusers.php?cid=1")
        words = page.evaluate("() => { const r = document.createRange();"
                              " r.selectNodeContents([...document.querySelectorAll('.breadcrumb a')].pop()); return r.getBoundingClientRect().bottom; }")
        button = page.get_by_role("link", name="Add students").bounding_box()
        assert button["y"] - words >= 4, "%d px: the button is %.1f px under the class name" % (width, button["y"] - words)
    context.close()


def check_quiz_needs_takes(browser):
    """A quiz with no takes, or a question with no tries, locks students out, so neither is ever saved as a blank."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")

        def opened(group="Display and attempts"):
            go(page, "/course/addassessment2.php?cid=1&id=3")
            page.get_by_text("More settings").click()
            page.get_by_text(group).click()

        save = page.get_by_role("button", name="Save", exact=True)
        for column in ("defregens", "defattempts"):
            stored = lambda: database(ask="SELECT %s FROM imas_assessments WHERE id=3" % column)[0][0]
            field = page.locator("#" + column)
            database("UPDATE imas_assessments SET %s=2 WHERE id=3" % column)  # 2, so that a saved blank (1) would show
            was = stored()

            opened()
            field.fill("")
            page.get_by_text("Display and attempts").click()  # closed again: the save has to show the field
            save.click()
            page.wait_for_timeout(1500)
            assert stored() == was, "%s stored %s" % (column, stored())
            assert field.is_visible(), "%s: nothing on screen says why it was not saved" % column

            # a blank that gets past the browser is stored as one
            opened()
            field.fill("")
            field.evaluate("field => field.form.noValidate = true")
            with page.expect_navigation():
                save.click()
            assert stored() == 1, "%s stored %s" % (column, stored())

            # a 0 already stored must not stop the save once the field is put away by copying another's options
            database("UPDATE imas_assessments SET %s=0 WHERE id=3" % column)
            opened()
            page.locator("#copyfrom").select_option(index=1)
            save.click()
            page.wait_for_timeout(1500)
            assert stored() > 0, "%s: it was not saved" % column
        context.close()
    finally:
        restore()


def assignment_settings(page, aid):
    go(page, "/course/addassessment2.php?cid=1&id=%d" % aid)
    page.get_by_text("More settings").click()
    page.get_by_text("Display and attempts").click()
    return page.get_by_role("button", name="Save", exact=True)


def check_copied_counts_are_never_zero(browser):
    """Options copied from an assignment that holds no takes or tries do not bring the zeros along."""
    try:
        database("UPDATE imas_assessments SET defregens=0, defattempts=0 WHERE id=2",
                 "UPDATE imas_assessments SET defregens=2, defattempts=2 WHERE id=3")
        context, page = open_page(browser, "laptop", "rrivera")
        save = assignment_settings(page, 3)
        page.locator("#copyfrom").select_option(value="2")
        with page.expect_navigation():
            save.click()
        stored = database(ask="SELECT defregens,defattempts FROM imas_assessments WHERE id=3")[0]
        assert stored == [1, 1], "stored %s" % stored
        context.close()
    finally:
        restore()


def check_copying_ignores_the_put_away_settings(browser):
    """A stored value outside a field's limits does not stop the save once copying puts the field away."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        for column, bad in (("defattempts", 200), ("defregens", 2000), ("earlybonus", 65535)):
            database("UPDATE imas_assessments SET %s=%d WHERE id=3" % (column, bad))
            save = assignment_settings(page, 3)
            page.locator("#copyfrom").select_option(value="2")
            save.click()
            page.wait_for_timeout(1500)
            stored = database(ask="SELECT %s FROM imas_assessments WHERE id=3" % column)[0][0]
            assert stored != bad, "%s %d: it was not saved" % (column, bad)
        context.close()
    finally:
        restore()


def check_copying_group_work_makes_a_group_set(browser):
    """An imported assignment is for groups but has no group set; copying its options still makes one."""
    try:
        database("UPDATE imas_assessments SET isgroup=3, groupsetid=0 WHERE id=2")
        context, page = open_page(browser, "laptop", "rrivera")
        save = assignment_settings(page, 5)
        page.locator("#copyfrom").select_option(value="2")
        with page.expect_navigation():
            save.click()
        isgroup, sets = database(ask="SELECT a.isgroup, COUNT(s.id) FROM imas_assessments AS a LEFT JOIN imas_stugroupset "
                                     "AS s ON s.id=a.groupsetid WHERE a.id=5 GROUP BY a.id, a.isgroup")[0]
        assert isgroup == 3 and sets == 1, "group assignment %s with %s group sets" % (isgroup, sets)
        context.close()
    finally:
        restore()


def check_homework_needs_versions(browser):
    """A homework saved with the number of versions blank is sent back, not quietly given one."""
    try:
        database("UPDATE imas_assessments SET defregens=2 WHERE id=1")
        context, page = open_page(browser, "laptop", "rrivera")
        save = assignment_settings(page, 1)
        page.locator("#defregens").fill("")
        page.get_by_text("Display and attempts").click()  # closed again: the save has to show the field
        save.click()
        page.wait_for_timeout(1500)
        stored = database(ask="SELECT defregens FROM imas_assessments WHERE id=1")[0][0]
        assert stored == 2, "stored %s" % stored
        assert page.locator("#defregens").is_visible(), "nothing on screen says why it was not saved"
        context.close()
    finally:
        restore()


def check_create_assignment(browser):
    """A teacher goes from the class page to an assigned homework; nobody else can assign it."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "nalvarez")
            go(page, "/course/course.php?cid=2&folder=0")
            page.get_by_role("link", name="New assignment").first.click()
            assert page.locator(".stem-steps li:first-child strong").first.inner_text() == "Name"
            page.get_by_label("Assignment name").fill("Friday practice")
            box = page.get_by_role("button", name="Next: pick questions").first.bounding_box()
            assert box["y"] + box["height"] <= SIZES[size][1], "%s: the next step is off the screen %s" % (size, box)
            if size == "phone":
                for width in (360, 390):
                    page.set_viewport_size({"width": width, "height": SIZES[size][1]})
                    settings = page.locator(".stem-assessment-advanced > summary").bounding_box()
                    bar = page.locator(".stem-assessment-start").bounding_box()
                    assert settings["y"] + settings["height"] + 8 <= bar["y"], (width, settings, bar)
                    assert settings["height"] >= 44 and overflow(page) <= 0
            page.get_by_text("More settings").click()
            assert page.locator("input[name=duedate]:visible, input[name=edate]:visible").count() == 1, "two due dates"
            assert not page.locator("input[name=avail]").first.is_visible()
            # a new quiz shows scores and answers while it is taken, and the list in More settings says so once it is picked
            facts, homework = page.locator(".stem-type-facts"), page.locator(".stem-types label", has_text="Homework")
            quiz = page.locator(".stem-types label", has_text="Quiz")
            quiz.click()
            page.wait_for_function("/take it/.test(document.querySelector('.stem-type-facts').innerText)")
            assert facts.locator("li").all_inner_texts() == ["Tries for each question: 3", "Times they can take it: 20", "Scores shown: after each try",
                                                             "Correct answer shown: after the last try"], facts.inner_text()
            assert "Students answer everything, then turn it in." in quiz.inner_text(), quiz.inner_text()
            assert "They can take it up to 20 times." in quiz.inner_text(), quiz.inner_text()
            assert "The best score counts." in quiz.inner_text()
            for rule, words in (("last", "last"), ("average", "average"), ("best", "best")):
                page.locator("#keepscore").select_option(value=rule)
                quiz.get_by_text(re.compile("The %s score counts" % words)).wait_for()
            takes = page.get_by_label("Times they can take it")
            assert takes.count() == 1 and takes.input_value() == "20", "the number of times is not under Type, or not the default"
            assert 0 < takes.bounding_box()["y"] - quiz.bounding_box()["y"] - quiz.bounding_box()["height"] < 80, "it is not right under Type"
            homework.click()
            page.wait_for_function("!/take it/.test(document.querySelector('.stem-type-facts').innerText)")
            assert not takes.is_visible(), "homework asks how often it can be taken"
            quiz.click()
            takes.fill("")  # stored as 0 it would lock every student out
            assert not takes.evaluate("box => box.form.checkValidity()"), "a quiz can be made with no number of times"
            takes.fill("20")
            homework.click()
            assert "Students check each answer as they go." in homework.inner_text(), homework.inner_text()
            assert "3 tries for each question." in homework.inner_text(), homework.inner_text()
            later = size == "laptop"
            if later:  # a teacher who picks a later opening day keeps it
                page.get_by_label("Right away").uncheck()
                page.locator("input[name=sdate]").fill((date.today() + timedelta(days=2)).isoformat())
            page.get_by_role("button", name="Next: pick questions").first.click()
            assign = page.locator("form.stem-assign button[type=submit]")
            assert assign.is_disabled(), "an empty assignment can be assigned"
            library = page.locator("#potential-questions")
            assert not assign.is_visible(), "assigning is offered before there are questions"
            step = page.locator(".stem-steps li[aria-current=step] strong")
            assert step.inner_text() == "Questions", step.inner_text()
            assert not page.get_by_role("link", name="Browse question library").is_visible()
            for index in range(3):
                page.locator("#selq tbody input[type=checkbox]").nth(index).check()
            page.get_by_role("link", name="Name", exact=True).click()  # picks are not lost on the way out
            page.get_by_role("dialog").get_by_role("button", name="Keep picking").click()
            assert page.locator("#selq tbody input:checked").count() == 3, "%s: the picks are gone" % size
            page.get_by_role("button", name="Add 3 questions").click()
            page.get_by_text("Questions added.").wait_for()
            assert page.get_by_label("Due time").input_value() == "23:59", "not due at the end of the day"
            assert assign.is_enabled() and assign.is_visible()
            assert assign.bounding_box()["y"] < library.bounding_box()["y"], "assigning is left under the library"
            assert step.inner_text() == "Assign", step.inner_text()
            assert page.get_by_role("link", name="Browse question library").is_visible()
            page.get_by_label("Due date").fill("2020-01-01")
            assign.click()
            page.get_by_text("still ahead").wait_for()
            question_page = page.url
            aid = question_page.split("aid=")[1].split("&")[0]
            due = page.get_by_label("Due date")
            assert overflow(page) <= 0, size
            page.context.request.post(BASE + "/course/stemassign.php?cid=2&aid=" + aid,
                                      form={"duedate": "2099-01-01", "duetime": "10:00", "token": "wrong"})
            go(page, "/course/addquestions2.php?cid=2&aid=" + aid)
            assert page.get_by_text("Students can’t see this yet").is_visible(), "assigned without the token"
            wanted = date.today() + timedelta(days=30)
            due.fill(wanted.isoformat())
            page.get_by_role("button", name=re.compile("^Assign")).click()
            done = page.locator(".stem-done")
            done.wait_for()
            said = done.inner_text().replace(chr(0xa0), " ")  # a date keeps to one line
            assert "Friday practice" in said and wanted.strftime("%a, %b ") + str(wanted.day) in said, said
            assert ("first see it" in said) == later, said
            assert "is ready" in said and "Students will see it once you add them." in said, said
            assert done.get_by_role("link", name="Add students").is_visible(), said
            assert overflow(page) <= 0, size
            assert "assigned to this class" in said and "No students yet" in said, said
            assert "3 questions." in said, said
            new_work = page.locator("#headercourse").get_by_role("link", name="New assignment")
            assert new_work.is_visible() and "primary" not in new_work.get_attribute("class"), size
            change = done.get_by_role("link", name="Change due date")
            assert change.evaluate("a => a.getClientRects().length === 1")
            assert change.bounding_box()["height"] >= (44 if size == "phone" else 32)
            assert done.locator("li:last-child[aria-current=step] strong").inner_text() == "Add students"
            assert done.locator("li[aria-current=step] .stem-step-mark").inner_text() == "→"
            done.get_by_role("link", name="Class join link").click()
            page.locator("details[open] #join .stem-join-link").wait_for()
            assert overflow(page) <= 0, size
            context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_new_assignment_copy_settings(browser):
    """A copied quiz inherits the original rules, even when the new assignment began as homework."""
    try:
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addassessment2.php?cid=1&block=0")
            page.get_by_label("Assignment name").fill("Another quiz")
            page.locator(".stem-types label", has_text="Homework").click()
            more = page.locator(".stem-assessment-advanced > summary")
            more.click()
            source = page.locator("#copyfrom")
            source.select_option(value="3")
            notice = page.locator("#addform .stem-field-note", has_text="Type and grading settings")
            assert "Slope and intercept quiz" in notice.inner_text()
            assert page.locator(".stem-types, .stem-type-facts").count() == 0
            source.select_option(value="0")
            assert not notice.is_visible() and page.locator(".stem-types label", has_text="Homework").locator("input").is_checked()
            source.select_option(value="3")
            more.click()
            assert notice.is_visible() and overflow(page) <= 0
            page.get_by_role("button", name="Next: pick questions").first.click()
            page.locator("#potential-questions").wait_for()
            aid = int(parse_qs(urlsplit(page.url).query)["aid"][0])
            settings = "SELECT submitby,keepscore,defregens,defattempts FROM imas_assessments WHERE courseid=1 AND id="
            original = database(ask=settings + "3")
            assert aid != 3 and original[0][0] == "by_assessment" and database(ask=settings + str(aid)) == original
            context.close()
    finally:
        restore()


def check_question_picker(browser):
    """The first question to tick is on the first screen; a click on its row ticks it; every way in still works."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "nalvarez")
            page.context.route(re.compile(r"cdnjs|jsdelivr|unpkg|googleapis"), lambda route: route.abort())
            go(page, "/course/addassessment2.php?cid=2&block=0")
            page.get_by_label("Assignment name").fill("Friday practice")
            page.get_by_role("button", name="Next: pick questions").first.click()
            rows = page.locator("#selq tbody tr:not(.stem-group)")
            rows.first.wait_for()
            boxes = page.locator("#selq tbody input[type=checkbox]")
            assert boxes.first.bounding_box()["y"] < min(SIZES[size][1], 800), "%s: %s" % (size, boxes.first.bounding_box())
            add = page.locator("#addbar button.primary").first
            page.get_by_text("No questions picked").wait_for()
            assert add.is_disabled() and add.is_visible(), "the bar is not there before a question is ticked"
            assert not page.locator("#addbar .dropdown-toggle").is_visible()
            assert page.locator("#stem-tick-first").is_visible()
            if size == "phone":
                hit = rows.nth(1).locator("td").first.bounding_box()
                assert min(hit["width"], hit["height"]) >= 44, hit
            rows.nth(1).locator(".stem-qtext").click()
            page.get_by_text("1 picked").wait_for()
            assert boxes.nth(1).is_checked() and add.is_enabled() and add.inner_text() == "Add 1 question", add.inner_text()
            boxes.nth(1).uncheck()
            page.get_by_text("No questions picked").wait_for()
            assert add.is_disabled() and add.is_visible(), "nothing is ticked, yet it can be added"
            boxes.first.check()
            page.get_by_role("button", name="More for the selected questions").click()
            page.locator("#stem-tick-all").click()
            assert page.locator("#stem-tick-none:focus").count() == 1
            assert boxes.count() == page.locator("#selq tbody input:checked").count() > 10
            page.locator("#addbar").get_by_role("button", name="Clear").click()
            assert page.locator("#selq tbody input:checked").count() == 0 and add.is_disabled()
            page.locator("#stem-tick-first").click()
            assert boxes.count() == page.locator("#selq tbody input:checked").count()
            page.locator("#stem-tick-none").click()
            first = page.locator("#stem-tick-first")
            assert first.inner_text() == "Select all %d" % boxes.count()
            first.press("Enter")
            assert page.locator("#stem-tick-none:focus").count() == 1
            page.keyboard.press("Space")
            assert page.locator("#stem-tick-first:focus").count() == 1 and not page.locator("#selq tbody input:checked").count()

            rows.first.locator(".dropdown-toggle").click()
            menu = rows.first.locator(".dropdown-menu").bounding_box()
            assert menu["x"] >= 0 and menu["x"] + menu["width"] <= SIZES[size][0], "%s: menu %s" % (size, menu)
            page.keyboard.press("Escape")
            page.get_by_role("link", name="Write your own").click()
            page.locator("#quick-question :is(textarea, select, input):visible").first.wait_for()
            assert overflow(page) <= 0, size
            page.locator("#search").fill("tickets")
            page.get_by_role("button", name="Search", exact=True).click()
            page.wait_for_function("document.querySelectorAll('#selq tbody tr:not(.stem-group)').length < 5")
            assert "movie tickets" in rows.first.inner_text(), rows.first.inner_text()
            context.close()

            # Enter in the search box with questions ticked asks, and neither that press nor holding it answers
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addquestions2.php?cid=1&aid=4")
            holds = "SELECT itemorder FROM imas_assessments WHERE id=4"
            before = database(ask=holds)
            free = page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]")
            free.first.wait_for()
            free.first.check()
            free.nth(1).check()
            page.locator("#search").fill("tickets")
            page.locator("#search").focus()
            for _ in range(3):  # the second and third are the key held down
                page.keyboard.down("Enter")
            page.keyboard.up("Enter")
            ask = page.get_by_role("dialog").filter(has_text="questions you picked?")
            ask.wait_for()
            page.wait_for_timeout(500)
            assert ask.is_visible() and page.locator("#selq tbody input:checked").count() == 2, "%s: Enter answered it" % size
            page.keyboard.press("Enter")  # a second Enter keeps picking
            ask.wait_for(state="hidden")
            assert page.locator("#selq tbody input:checked").count() == 2 and database(ask=holds) == before, \
                "%s: searching added questions" % size
            page.get_by_role("button", name="Search", exact=True).click()
            ask.get_by_role("button", name="Leave them out").click()
            page.wait_for_function("document.querySelectorAll('#selq tbody tr:not(.stem-group)').length < 5")
            assert database(ask=holds) == before, "%s: searching added questions" % size
            context.close()
    finally:
        restore()


def check_assignment_pages(browser):
    """An assignment's three pages carry its name and lead to each other; a hidden one keeps the dates it is given."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addquestions2.php?cid=1&aid=4")
            state = page.locator(".stem-state")
            assert "Due" in state.inner_text() and "points" in state.inner_text(), state.inner_text()
            for tab in ("Settings", "Results", "Questions"):
                page.locator(".stem-tabs").get_by_role("link", name=tab).click()
                page.wait_for_load_state("networkidle")
                assert page.locator(".stem-tabs [aria-current]").inner_text() == tab
                assert "Inequalities homework" in page.locator("h1:visible").first.inner_text(), tab
                assert overflow(page) <= 0, "%s %s" % (size, tab)
            page.locator(".stem-title-actions .stem-menu-button > summary").click()
            panel = page.locator(".stem-title-actions .stem-tool-panel").bounding_box()
            assert panel["x"] >= 0 and panel["x"] + panel["width"] <= SIZES[size][0], "%s: %s" % (size, panel)
            page.keyboard.press("Escape")

            state.get_by_role("link", name="Change").click()
            due = page.locator("input[name=edate]")
            due.wait_for()
            wanted = date.today() + timedelta(days=11)
            page.get_by_label("Only me").check()
            due.fill(wanted.isoformat())
            page.get_by_role("button", name="Save", exact=True).click()
            page.wait_for_url("**/addquestions2.php**")
            shown = state.inner_text().replace(chr(0xa0), " ")
            assert wanted.strftime("%b ") + str(wanted.day) in shown, "%s: the new due date is lost: %s" % (size, shown)
            restore()
            context.close()
    finally:
        restore()


def check_change_points(browser):
    """Points can change after students start: their scores follow, a wrong number or a stranger changes nothing."""
    worth = "SELECT points FROM imas_questions WHERE assessmentid=3 ORDER BY id"
    scores = "SELECT userid,score FROM imas_assessment_records WHERE assessmentid=3 ORDER BY userid"
    try:
        for size in ("phone", "laptop"):
            before = dict(database(ask=scores))
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addquestions2.php?cid=1&aid=3")
            change = page.get_by_role("button", name="Change points")
            change.click()
            box = page.get_by_label("Slope between two points")
            box.fill("30")
            page.get_by_role("button", name="Cancel").click()
            assert box.count() == 0 and change.is_visible(), "cancel leaves the boxes"
            change.click()
            assert box.input_value() == "10", "cancel kept the number"
            box.fill("-4")
            page.get_by_role("button", name="Save points").click()
            assert box.is_visible() and database(ask=worth)[0][0] == 9999, "a wrong number was sent"
            box.fill("30")
            assert overflow(page) <= 0, size
            page.get_by_role("button", name="Save points").click()
            page.wait_for_url("**stempoints=saved**")
            assert "60 points" in page.locator(".stem-state").inner_text().replace(chr(0xa0), " ")
            assert [row[0] for row in database(ask=worth)] == [30, 9999, 9999, 9999]
            after = dict(database(ask=scores))
            assert float(after[5]) == 60 and before.keys() == after.keys(), "scores did not follow: %s" % after
            assert all(float(after[who]) - float(before[who]) in (0, 20) for who in before), (before, after)
            assert database(ask="SELECT ptsposs FROM imas_assessments WHERE id=3") == [[60]]
            assert database(ask="SELECT COUNT(*) FROM imas_teacher_audit_log WHERE action='Question Settings Change'") == [[1]]
            page.context.request.post(BASE + "/course/stempoints.php?cid=1&aid=3", form={"pts[7]": "5", "token": "wrong"})
            assert database(ask=worth)[0][0] == 30, "changed without the token"
            restore()
            context.close()
        context, page = open_page(browser, "laptop", "jprice")
        page.context.request.post(BASE + "/course/stempoints.php?cid=1&aid=3", form={"pts[7]": "5", "token": ""})
        assert database(ask=worth)[0][0] == 9999, "a student changed the points"
        context.close()
    finally:
        restore()


def check_group_points(browser):
    """In a group that uses all its questions each keeps its own points; opening the page or saving another changes none."""
    worth = "SELECT points FROM imas_questions WHERE assessmentid=%d ORDER BY id"
    points = lambda aid: [row[0] for row in database(ask=worth % aid)]
    try:
        for size in ("phone", "laptop"):
            database("UPDATE imas_assessments SET itemorder='2|0|~7~8,1|0|~9~10' WHERE id=3",
                     "UPDATE imas_assessments SET itemorder='3|0|~11~12~13' WHERE id=4",
                     "UPDATE imas_questions SET points=20 WHERE id IN (7,12)")
            context, page = open_page(browser, size, "rrivera")
            total = page.locator("#pttotal")
            go(page, "/course/addquestions2.php?cid=1&aid=3")
            assert total.inner_text() == "40" and page.locator(".stem-qname").count() == 4, "the list is not there"
            assert "different questions from a group" in page.locator(".stem-list-note").inner_text()
            page.get_by_role("button", name="Change points").click()
            first, second = page.get_by_label("Slope between two points"), page.get_by_label("Find the y-intercept")
            assert (first.input_value(), second.input_value()) == ("20", "10")
            page.get_by_role("button", name="Save points").click()
            page.get_by_role("button", name="Change points").click()  # nothing had changed, so nothing was sent
            second.fill("15")
            assert overflow(page) <= 0, size
            page.get_by_role("button", name="Save points").click()
            page.wait_for_url("**stempoints=saved**")
            assert points(3) == [20, 15, 9999, 9999], "a question that was left alone changed: %s" % points(3)
            assert total.inner_text() == "45"
            assert float(database(ask="SELECT score FROM imas_assessment_records WHERE assessmentid=3 AND userid=5")[0][0]) == 55
            page.get_by_role("button", name="Change points").click()
            page.get_by_label("Points for questions in group").fill("30")
            page.get_by_role("button", name="Save points").click()
            page.wait_for_url("**stempoints=saved**")
            page.get_by_text("Points saved").wait_for()
            assert points(3) == [20, 15, 30, 30], "one box speaks for a group that uses one of two: %s" % points(3)

            go(page, "/course/addquestions2.php?cid=1&aid=4")  # nobody has started this one
            assert total.inner_text() == "40" and page.locator(".questions-in-assessment .stem-qname").count() == 3
            assert "work through these questions together" in page.locator(".stem-list-note").inner_text()
            page.wait_for_timeout(500)
            assert points(4) == [9999, 20, 9999], "opening the page changed the points: %s" % points(4)
            assert overflow(page) <= 0, size
            with page.expect_response("**/addquestionssave.php**"):
                page.get_by_label("Default").fill("5")
                page.get_by_label("Default").press("Tab")
            page.wait_for_function("document.getElementById('pttotal').textContent === '30'")
            assert points(4) == [9999, 20, 9999], points(4)
            with page.expect_response("**/addquestionssave.php**"):
                page.get_by_label("Points for questions in group").fill("7")
                page.get_by_label("Points for questions in group").press("Tab")
            assert points(4) == [7, 7, 7], "the group's own box sets them all: %s" % points(4)

            database("UPDATE imas_assessments SET itemorder='1|0~11~12~13' WHERE id=4",
                     "UPDATE imas_questions SET points=20 WHERE id=12")
            with page.expect_response("**/addquestionssave.php**"):  # a student may get any one, so these are made even
                go(page, "/course/addquestions2.php?cid=1&aid=4")
            assert total.inner_text() == "7" and page.locator(".questions-in-assessment .stem-qname").count() == 3
            assert overflow(page) <= 0, "%s: a group is wider than the screen" % size
            assert points(4) == [7, 7, 7], points(4)

            # With replacement or more picks than questions, students can see different sets.
            for picks in ("3|1|~11~12~13", "4|0|~11~12~13"):
                database("UPDATE imas_assessments SET itemorder='%s' WHERE id=4" % picks)
                go(page, "/course/addquestions2.php?cid=1&aid=4")
                assert "different questions from a group" in page.locator(".stem-list-note").inner_text(), (picks, size)
                assert points(4) == [7, 7, 7], (points(4), picks)
            restore()
            context.close()
    finally:
        restore()


def check_save_and_hide(browser):
    """Both ways to hide started work say what will happen and keep all student answers and scores."""
    try:
        work = "SELECT userid,status,score,HEX(scoreddata) FROM imas_assessment_records WHERE assessmentid=3 ORDER BY userid"
        before = database(ask=work)
        assert before
        settings = "SELECT scoresingb,extrefs,keepscore,startdate,enddate FROM imas_assessments WHERE id=3"
        rules = database(ask=settings)
        for size in ("phone", "laptop"):
            database("UPDATE imas_assessments SET avail=1 WHERE id=3")
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addassessment2.php?cid=1&id=3")
            page.get_by_label("Only me").check()
            if size == "phone":
                page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first.click()
                controls = page.get_by_role("dialog")
                stay = controls.get_by_role("button", name="Keep editing")
                stay.wait_for()
                assert stay.evaluate("button => button === document.activeElement")
            else:
                controls = page.locator("#addform .stem-save-bar")
            with page.expect_navigation():
                controls.get_by_role("button", name="Save and hide", exact=True).click()
            assert database(ask="SELECT avail FROM imas_assessments WHERE id=3") == [[0]]
            assert database(ask=work) == before, "hiding the assignment changed a record"
            assert database(ask=settings) == rules, "hiding the assignment changed settings"
            audit = database(ask="SELECT metadata FROM imas_teacher_audit_log WHERE courseid=1 AND itemid=3 "
                                 "AND action='Assessment Settings Change' ORDER BY id DESC LIMIT 1")
            assert json.loads(audit[0][0])["avail"] == {"old": 1, "new": 0}
            context.close()

        # An edit made alongside hiding still uses the full settings save.
        database("UPDATE imas_assessments SET avail=1 WHERE id=3")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/addassessment2.php?cid=1&id=3")
        page.locator("#name").fill("Slope quiz for next week")
        page.get_by_label("Only me").check()
        with page.expect_navigation():
            page.get_by_role("button", name="Save and hide", exact=True).click()
        assert database(ask="SELECT avail,name FROM imas_assessments WHERE id=3") == [[0, "Slope quiz for next week"]]
        context.close()
    finally:
        restore()


def check_hide_with_instructions(browser):
    """Hide-only survives editor normalization and a lost response. Deliberate edits still reach the server."""
    path = "/course/addassessment2.php?cid=1&id=3"
    rules = "SELECT scoresingb,extrefs,intro,summary FROM imas_assessments WHERE id=3"
    work = "SELECT userid,status,score,HEX(scoreddata) FROM imas_assessment_records WHERE assessmentid=3 ORDER BY userid"
    try:
        database("UPDATE imas_assessments SET intro='<p>Line one<br />Line two</p>',summary='Before class' WHERE id=3")
        settings, answers = database(ask=rules), database(ask=work)
        for size, availability in (("phone", 1), ("laptop", 1), ("laptop", 2)):
            database("UPDATE imas_assessments SET avail=%d WHERE id=3" % availability)
            context, page = open_page(browser, size, "rrivera")
            go(page, path)
            page.wait_for_function("() => window.tinymce?.get('intro')?.initialized && tinymce.get('summary')?.initialized")
            page.get_by_label("Only me").check()
            if size == "phone":
                questions = page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first
                questions.click()
                dialog = page.get_by_role("dialog")
                page.route(re.compile(r"addassessment2\.php"), lambda route: route.abort(), times=1)
                dialog.get_by_role("button", name="Save and hide").click()
                page.locator(".stem-save-bar[data-state=failed]").wait_for()
                assert database(ask="SELECT avail FROM imas_assessments WHERE id=3") == [[1]]
                questions.click()
                controls = dialog
            else:
                controls = page.locator("#addform .stem-save-bar")
            with page.expect_navigation():
                controls.get_by_role("button", name="Save and hide", exact=True).click()
            assert database(ask="SELECT avail FROM imas_assessments WHERE id=3") == [[0]]
            assert database(ask=rules) == settings, (size, availability)
            assert database(ask=work) == answers, (size, availability)
            context.close()

        database("UPDATE imas_assessments SET avail=1 WHERE id=3")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, path)
        page.locator(".stem-assessment-rest > summary").click()
        page.locator(".stem-assessment-description > summary").click()
        page.frame_locator("#intro_ifr").locator("body").fill("New directions for Wednesday.")
        page.get_by_label("Only me").check()
        with page.expect_navigation():
            page.get_by_role("button", name="Save and hide", exact=True).click()
        avail, intro = database(ask="SELECT avail,intro FROM imas_assessments WHERE id=3")[0]
        assert avail == 0 and "New directions for Wednesday." in intro
        context.close()
    finally:
        restore()


def check_show_started_work(browser):
    """Showing an assignment again changes only its visibility, even after a missing reply."""
    path = "/course/addassessment2.php?cid=1&id=3"
    work = "SELECT userid,status,score,HEX(scoreddata) FROM imas_assessment_records WHERE assessmentid=3 ORDER BY userid"
    settings = "SELECT scoresingb,extrefs,keepscore,startdate,enddate,intro,summary FROM imas_assessments WHERE id=3"
    history = ("SELECT metadata FROM imas_teacher_audit_log WHERE courseid=1 AND itemid=3 "
               "AND action='Assessment Settings Change' ORDER BY id DESC LIMIT 1")
    count = "SELECT COUNT(*) FROM imas_teacher_audit_log WHERE courseid=1 AND itemid=3 AND action='Assessment Settings Change'"
    try:
        database("UPDATE imas_assessments SET intro='<p>Friday<br />quiz</p>',summary='Before class' WHERE id=3")
        answers, rules = database(ask=work), database(ask=settings)
        assert answers
        for size in ("laptop", "phone"):
            database("UPDATE imas_assessments SET avail=0 WHERE id=3")
            actions = database(ask=count)[0][0]
            context, page = open_page(browser, size, "rrivera")
            go(page, path)
            page.wait_for_function("() => window.tinymce?.get('intro')?.initialized && tinymce.get('summary')?.initialized")
            page.get_by_label("Students, on these dates").check()
            note = page.locator("#stem-showing")
            assert "Dates and access rules" in note.inner_text() and overflow(page) <= 0
            controls = page.locator("#addform .stem-save-bar")
            save = controls.get_by_role("button", name="Save and show", exact=True)
            save.wait_for()
            page.wait_for_function("""() => {
                const n = document.querySelector("#stem-showing").getBoundingClientRect();
                return n.top >= 0 && n.bottom <= document.querySelector("#addform .stem-save-bar").getBoundingClientRect().top;
            }""")
            if size == "phone":
                # The server accepted the change but the reply never reached the teacher.
                questions = page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first
                questions.click()
                dialog = page.get_by_role("dialog")
                assert note.inner_text() in dialog.inner_text()
                assert dialog.get_by_role("button", name="Keep editing").evaluate("e => e === document.activeElement")
                page.route(re.compile(r"addassessment2\.php"), lambda route: (route.fetch(), route.abort()), times=1)
                dialog.get_by_role("button", name="Save and show", exact=True).click()
                page.locator(".stem-save-bar[data-state=failed]").wait_for()
                assert database(ask="SELECT avail FROM imas_assessments WHERE id=3") == [[1]]
                questions.click()
                save = dialog.get_by_role("button", name="Save and show", exact=True)
            with page.expect_navigation():
                save.click()
            assert database(ask="SELECT avail FROM imas_assessments WHERE id=3") == [[1]]
            assert database(ask=settings) == rules and database(ask=work) == answers
            assert database(ask=count)[0][0] == actions + 1, "showing the assignment logged the same change twice"
            assert json.loads(database(ask=history)[0][0]) == {
                "source": "/course/addassessment2.php", "avail": {"old": 0, "new": 1}}
            context.close()

        # A new date really is an edit and must still be stored.
        database("UPDATE imas_assessments SET avail=0 WHERE id=3")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, path)
        wanted = date.today() + timedelta(days=13)
        page.get_by_label("Students, on these dates").check()
        page.locator("input[name=edate]").fill(wanted.isoformat())
        with page.expect_navigation():
            page.get_by_role("button", name="Save and show", exact=True).click()
        visible, due = database(ask="SELECT avail,enddate FROM imas_assessments WHERE id=3")[0]
        assert visible == 1 and datetime.fromtimestamp(due, ZoneInfo("America/Los_Angeles")).date() == wanted
        context.close()
    finally:
        restore()


def check_hidden_after_start(browser):
    """An assignment hidden after students started is not a new draft: it keeps its tabs, its results and its lock."""
    try:
        database("UPDATE imas_assessments SET avail=0 WHERE id=3")
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addquestions2.php?cid=1&aid=3")
            assert "Hidden from students" in page.locator(".stem-state").inner_text(), page.locator(".stem-state").inner_text()
            assert page.locator(".stem-steps").count() == 0, "it shows the steps of a new assignment"
            assert page.get_by_role("button", name="Change points").is_visible() and overflow(page) <= 0, size
            assert "quickassessmentquestion.js" not in page.content(), "loads the script for writing questions"
            page.locator(".stem-tabs").get_by_role("link", name="Results").click()
            page.get_by_text("4 of 8 finished").wait_for()
            context.close()
    finally:
        restore()


def check_due_time(browser):
    """New work is due at the end of a school day, or at the time the class last chose; the old 10:00 am is no choice."""
    def due(page, cid):
        go(page, "/course/addassessment2.php?cid=%d&block=0" % cid)
        day = date.fromisoformat(page.locator("#duedate").input_value())
        assert day.weekday() < 5 and day >= date.today() + timedelta(days=6), day
        return page.locator("#duetime").input_value()

    ten = int(datetime.combine(date.today() + timedelta(days=8), time(10), ZoneInfo("America/Los_Angeles")).timestamp())
    try:
        database("UPDATE imas_assessments SET enddate=%d WHERE courseid=1" % ten)
        context, page = open_page(browser, "laptop", "rrivera")
        assert due(page, 1) == "23:59", "nobody picked the 10:00 am of old assignments"
        go(page, "/course/addassessment2.php?cid=1&id=5")
        page.locator("input[name=edate]").fill((date.today() + timedelta(days=9)).isoformat())
        page.get_by_role("button", name="Save", exact=True).click()
        page.wait_for_load_state("networkidle")
        assert due(page, 1) == "23:59", "moving the day is not picking the time"
        for wanted in ("10:00", "15:30", "10:00"):
            page.get_by_label("Assignment name").fill("Friday practice")
            page.locator("#duetime").fill(wanted)
            page.get_by_role("button", name="Next: pick questions").first.click()
            page.locator(".stem-steps").wait_for()
            assert due(page, 1) == wanted, "the class's last time is forgotten"
        context.close()
    finally:
        restore()


def check_forgot_username(browser):
    """Someone who has signed in before can have their username emailed to them."""
    try:
        page = browser.new_page()
        go(page, "/forms.php?action=lookupusername")
        page.locator("input[name=email]").fill("rrivera@example.invalid")
        page.wait_for_timeout(3500)  # sent sooner than a person could, it is refused
        with page.expect_navigation() as sent:
            page.locator("input[name=email]").press("Enter")
        assert sent.value.status == 200, sent.value.status
        assert "1 usernames match" in page.locator("body").inner_text(), page.locator("body").inner_text()
        page.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_join_class(browser):
    """Joining and signing in: a mistake stays on the form, and success names the class."""
    try:
        for size in SIZES:
            context = browser.new_context(viewport={"width": SIZES[size][0], "height": SIZES[size][1]})
            page = context.new_page()
            sign_in(page, "kmorgan", "not-the-password")
            assert page.locator("#username").input_value() == "kmorgan", "the username was thrown away"
            assert page.locator("#password[aria-invalid=true]").evaluate("box => box === document.activeElement"), \
                "the box to type in again is not marked"
            assert page.locator("#username[aria-invalid]").count() == 0, "the username is marked, though nobody can say it is the wrong one"
            forgot = page.locator("a[href*='action=resetpw']")
            assert forgot.count() == 2 and forgot.first.is_visible() and forgot.last.is_visible(), "no way to a new password"
            assert page.get_by_role("alert").get_by_role("link", name="reset your password").count() == 1, "the words of the mistake hold no way out of it"
            assert "ask your teacher" in page.get_by_role("alert").inner_text(), "students with a sign-in card may have no email"
            assert forgot.last.bounding_box()["y"] > page.locator(".stem-login-submit").bounding_box()["y"], "the way to it has moved"
            # Caps Lock is said beside the password's name, so nothing under it moves
            before = page.locator("#password").bounding_box()["y"]
            page.locator("#password").evaluate("""box => box.dispatchEvent(new KeyboardEvent('keydown',
                {key: 'A', modifierCapsLock: true, bubbles: true}))""")
            assert page.get_by_text("Caps Lock is on").is_visible(), "nothing says that Caps Lock is on"
            assert page.locator("#password").bounding_box()["y"] == before, "the form moved"
            page.locator("#username").focus()
            assert page.get_by_text("Caps Lock is on").count() == 0, "Caps Lock is said away from the password"
            page.locator(".stem-login-help > summary").click()
            menu = page.locator(".stem-login-help .stem-tool-panel").bounding_box()
            assert menu["x"] >= 0 and menu["x"] + menu["width"] <= SIZES[size][0] and menu["y"] >= 0, menu
            assert overflow(page) <= 0, size
            opened = page.locator(".stem-login-help[open]")
            page.keyboard.press("Escape")
            assert opened.count() == 0, size + ": Escape leaves Help open"
            assert page.locator(".stem-login-help > summary").evaluate("name => name === document.activeElement"), size + ": the place is lost"
            page.locator(".stem-login-help > summary").click()
            assert opened.count() == 1, size
            page.locator("#stem-sign-in").click()
            assert opened.count() == 0, size + ": Help stays open over the page"
            context.close()

        context, page = open_page(browser, "phone", "kmorgan")
        # a class with a key and an ID no class has get the same words, so nobody learns from them which classes there are
        no_key, bad_key = "Class ID %s didn’t work without a class key.", "That key doesn’t match class %s."
        for cid, key, said in (("999", "", no_key % 999), ("999", "x", bad_key % 999), ("1", "", no_key % 1), ("1", "  ", no_key % 1),
                               ("1", "river24", bad_key % 1)):
            go(page, "/forms.php?action=enroll")
            assert page.locator("h1").inner_text() == "Join your class" and page.locator(".stem-workspace-bar a", has_text="Home").is_visible(), \
                "the page does not say what it is, or has no way back"
            assert not page.get_by_label("Class key").is_visible(), "a box is there before anyone needs it"
            assert page.locator("label[for=cid] + #cid + #cid-note").is_visible(), cid
            page.get_by_label("Class code or link").fill(cid)
            assert page.locator("label[for=ekey] + #ekey + #key-note").is_visible(), cid
            assert page.get_by_label("Class key").is_visible(), "a class ID needs its key, and there is no box for it"
            page.get_by_label("Class key").fill(key)
            page.get_by_role("button", name="Join class").click()
            page.get_by_role("alert").filter(has_text=said).wait_for()
            assert page.get_by_label("Class code or link").input_value() == cid and overflow(page) <= 0, said
            assert page.locator("#ekey[aria-invalid=true]").count() == 1 and page.locator("#cid[aria-invalid]").count() == 0, \
                "the key is the box to look at, and it is not the one that is marked"
            line = page.locator("#cid-compare")
            assert line.is_visible() and cid in line.inner_text(), "nothing says that the ID can be the wrong one too"
            assert page.get_by_role("link", name="Grades").count() == 0, "class tabs before joining"
        page.get_by_label("Class key").fill("river42")
        page.get_by_role("button", name="Join class").click()
        page.wait_for_url("**/course/course.php?cid=1*")  # straight to the class, which says so once
        page.get_by_text(re.compile("You joined Algebra 1 - Period 3\\.$")).wait_for()
        assert "Algebra 1 - Period 3" in page.locator("h1").inner_text(), "nothing names the class that was joined"
        # what was due before is out of the way, and not counted against someone new
        done = page.locator(".stem-todo-progress")
        assert re.fullmatch(r"✓\s*You joined Algebra 1 - Period 3\.\s*0 of 2 done", done.inner_text().strip()), done.inner_text()
        due = page.locator(".stem-todo").first.bounding_box()["y"]
        assert done.evaluate("""p => {
            const range = document.createRange(), box = p.getBoundingClientRect();
            range.selectNodeContents(p.querySelector('.stem-joined').nextSibling);
            const words = range.getBoundingClientRect();
            return words.width > 50 && words.bottom <= box.bottom + 1 && words.right <= box.right + 1;
        }"""), "the welcome message hid the progress count"
        old = page.locator("details.stem-before")
        assert old.locator("summary").inner_text().strip() == "Due before you joined (2)" and old.get_attribute("open") is None
        assert page.locator("#stem-missed-heading").count() == 0, "a new student is told that work is missing"
        assert not page.locator(".stem-missing-total").count(), "pre-join work counted as missing"
        old.locator("summary").click()
        assert old.get_by_role("link", name=re.compile("^Practice")).count() == 2, "the older work cannot be practised"
        page.reload()
        assert page.locator(".stem-joined").count() == 0, "said again on the next visit"
        assert done.inner_text().strip() == "0 of 2 done", done.inner_text()
        assert abs(page.locator(".stem-todo").first.bounding_box()["y"] - due) < 1, "the work moves once the message has gone"
        go(page, "/index.php")
        assert page.locator(".stem-home-count").is_visible() and old.is_visible()
        assert not page.locator(".stem-missing-total").count(), "the home total includes work due before joining"
        go(page, "/forms.php?action=enroll")
        page.get_by_label("Class code or link").fill("1")
        page.get_by_label("Class key").fill("river42")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text("You are already in this class.").wait_for()
        assert "Algebra 1 - Period 3" in page.locator("h1").inner_text()
        go(page, "/forms.php?action=enroll")
        page.get_by_label("Class code or link").fill(" " + BASE + "/directaccess.php?cid=1&ekey=river42 ")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text("You are already in this class.").wait_for()
        assert "Algebra 1 - Period 3" in page.locator("h1").inner_text()
        context.close()
        restore()

        # a student in no class joins from the home page, with the same checks and Enter as well as the button
        context, page = open_page(browser, "phone", "kmorgan")
        joined = "SELECT COUNT(*) FROM imas_students AS s JOIN imas_users AS u ON u.id=s.userid WHERE u.SID='kmorgan'"
        go(page, "/index.php")
        assert page.locator("h1").inner_text() == "Join your class", page.locator("h1").inner_text()
        for key, said in (("", no_key % 1), ("river24", bad_key % 1)):
            go(page, "/index.php")
            page.get_by_label("Class code or link").fill("1")
            page.get_by_label("Class key").fill(key)
            page.get_by_label("Class key").press("Enter")
            page.get_by_role("alert").filter(has_text=said).wait_for()
            assert page.locator("#ekey[aria-invalid=true]").count() == 1, "the wrong box is not marked"
            assert int(database(ask=joined)[0][0]) == 0, "joined without the class key"
        go(page, "/index.php")
        page.get_by_label("Class code or link").fill(BASE + "/join.php?cid=1&ekey=river42")
        assert page.get_by_label("Class code or link").input_value() == "1", "a pasted link stays a link"
        assert page.get_by_label("Class key").input_value() == "river42", "a pasted link's key is lost"
        page.get_by_label("Class code or link").press("Enter")
        page.wait_for_url("**/course/course.php?cid=1*")
        page.get_by_text(re.compile("You joined Algebra 1 - Period 3\\.$")).wait_for()
        assert "Algebra 1 - Period 3" in page.locator("h1").inner_text()
        assert int(database(ask=joined)[0][0]) == 1
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_join_focus(browser):
    """Focus the only task on a laptop, without bypassing class instructions, tutor links or notices."""
    try:
        context, page = open_page(browser, "laptop")
        go(page, "/index.php")
        assert page.locator("#username:focus").count() == 1
        assert "For teachers and students" in plain(page.locator(".stem-login-title"))
        go(page, "/join.php?cid=2&ekey=maple57")
        assert not page.locator(".stem-login-title span").count()
        assert page.locator(".stem-login-joining a").is_visible() and not page.locator("#username:focus").count()
        assert "sign-in card" in page.locator(".stem-login-joining").inner_text()
        assert page.locator("#loginbox").inner_text().count("sign-in card") == 1
        context.close()
        context, page = open_page(browser, "laptop", "kmorgan")
        go(page, "/index.php")
        assert page.locator("#cid:focus").count() == 1
        go(page, "/forms.php?action=enroll")
        assert page.locator(".stem-workspace-brand[aria-current=location]").is_visible()
        assert page.locator(".breadcrumb a[href='index.php']").count() == 0
        assert "12-sunny or just 12" in page.locator("#cid-note").inner_text()
        assert "secret word" in page.locator("#cid-note").inner_text() and "dash" in page.locator("#cid-note").inner_text()
        assert "class number to see the key" in page.locator("#cid-note").inner_text()
        if page.locator("select#courseselect").count() == 0:
            assert page.locator("#cid:focus").count() == 1
        database("INSERT INTO imas_tutors (userid,courseid,section,hidefromcourselist) SELECT id,2,'',1 FROM imas_users WHERE SID='kmorgan'")
        go(page, "/index.php")
        assert page.locator("#unhidelinktutor a").is_visible() and not page.locator("#cid:focus").count()
        context.close()
        database("DELETE FROM imas_tutors WHERE courseid=2 AND userid=(SELECT id FROM imas_users WHERE SID='kmorgan')",
                 "UPDATE imas_users SET email='BOUNCEDstudent@example.invalid' WHERE SID='kmorgan'")
        context, page = open_page(browser, "laptop", "kmorgan")
        go(page, "/index.php")
        assert page.locator(".sysnotice a").is_visible() and not page.locator("#cid:focus").count()
        context.close()
    finally:
        restore()


def check_join_corrections(browser):
    """Students can correct the original text, or paste the number and word from a teacher's message."""
    try:
        for size, path in (("phone", "/index.php"), ("laptop", "/forms.php?action=enroll")):
            context, page = open_page(browser, size)
            sign_in(page, " kmorgan ")
            go(page, path)
            code, key = page.locator("#cid"), page.locator("#ekey")
            join = page.get_by_role("button", name="Join class")
            text = '12sunny "<&> &amp;'
            code.fill(text)
            join.click()
            page.locator("#join-problem").wait_for()
            assert code.input_value() == text and code.evaluate("e => e === document.activeElement"), "lost the typo or focus"
            assert "12sunny" not in page.url and code.get_attribute("aria-invalid") == "true"
            assert abs(code.bounding_box()["width"] - join.bounding_box()["width"]) < 2 and overflow(page) <= 0
            page.reload()
            assert code.input_value() == "", "pasted text still present after the correction page"
            code.fill("“1-river24”")
            code.press("Enter")
            page.get_by_role("alert").filter(has_text="That key doesn’t match class 1.").wait_for()
            assert code.input_value() == "1" and key.input_value() == "river24" and "river24" not in page.url
            code.fill("Class number: 1, secret word: River42")
            code.press("Tab")
            assert code.input_value() == "1" and key.input_value() == "River42"
            join.click()
            page.wait_for_url("**/course/course.php?cid=1*")
            page.get_by_text(re.compile("You joined Algebra 1 - Period 3\\.$")).wait_for()
            context.close()
            if size == "phone":
                restore()
        # A username created by an administrator may literally start with a space.
        # An exact match must still open that account, even with a second, trimmed name.
        database("UPDATE imas_users SET SID=' kmorgan' WHERE SID='nalvarez'")
        context, page = open_page(browser, "laptop")
        sign_in(page, " kmorgan ", "not-the-password")
        assert page.locator("#stem-login-error").is_visible(), "a username with spaces still needs its password"
        context.close()
        context, page = open_page(browser, "laptop", " kmorgan")
        assert "Algebra 1 - Period 5" in page.locator(".midwrapper").inner_text()
        context.close()
    finally:
        restore()


def check_join_self_study(browser):
    """With a self-study course to choose, the button is there for it and for a class with an ID.

    Turns a class into such a course, so it restores the seed data when it's done."""
    try:
        restore()
        for size in SIZES:
            database("UPDATE imas_courses SET istemplate=4,enrollkey='' WHERE id=2",
                     "DELETE FROM imas_students WHERE courseid=2 AND userid=(SELECT id FROM imas_users WHERE SID='kmorgan')")
            context, page = open_page(browser, size, "kmorgan")
            go(page, "/forms.php?action=enroll")
            choose, join = page.get_by_label("Choose a class"), page.get_by_role("button", name="Join class")
            note = page.locator("#selfenrollwarn")
            assert join.count() == 1 and join.is_visible(), size + ": nothing to press"
            assert not page.locator("#cid").evaluate("e => e === document.activeElement"), "focus skipped the class picker"
            assert page.get_by_label("Class code or link").is_visible() and note.inner_text() == "", size
            choose.select_option(label="Algebra 1 - Period 5")
            assert "independent practice" in note.inner_text(), size + ": nothing says what a self-study course is"
            assert not page.get_by_label("Class code or link").is_visible() and not page.get_by_label("Class key").is_visible(), size
            assert join.is_visible() and overflow(page) <= 0, size + ": nothing to press once a course is chosen"
            choose.select_option(label="Join with a class ID")
            assert page.get_by_label("Class code or link").is_visible() and note.inner_text() == "" and join.is_visible(), size
            page.get_by_label("Class code or link").fill("1")
            page.get_by_label("Class key").fill("river24")
            join.click()
            page.get_by_role("alert").filter(has_text="That key doesn’t match class 1.").wait_for()
            choose.select_option(label="Algebra 1 - Period 5")
            join.click()
            page.get_by_text(re.compile("You joined Algebra 1 - Period 5\\.$")).wait_for()
            assert "Algebra 1 - Period 5" in page.locator("h1").inner_text()
            context.close()
    finally:
        restore()


def check_sign_up_without_class(browser):
    """A new account says something about a class only when one was typed."""
    try:
        for typed, said in (("", None), ("abc", "The class ID is a number."), ("999", "Class ID 999 didn’t work")):
            context, page = open_page(browser, "phone")
            go(page, "/forms.php?action=newuser")
            page.wait_for_timeout(5500)  # sent sooner than a person could, it is refused
            who = "new" + (typed or "none")
            for name, value in (("SID", who), ("pw1", "a-long-passphrase"), ("pw2", "a-long-passphrase"), ("firstname", "Nia"),
                                ("lastname", "Stone"), ("email", who + "@example.invalid"), ("courseid", typed)):
                page.locator("input[name=%s]" % name).fill(value)
            if page.locator("input[name=agree]").count():
                page.locator("input[name=agree]").check()
            page.get_by_role("button", name="Create student account").click()
            page.get_by_role("heading", name="Your account is ready").wait_for()
            words = page.locator(".midwrapper").inner_text()
            assert "Class ID 0" not in words, words
            if said is None:
                assert "class" not in words.lower(), "it speaks of a class nobody typed: " + words
            else:
                assert said in words and "You are not in your class yet." in words, words
            assert page.locator(".midwrapper").get_by_role("link", name="Sign in").is_visible(), words
            context.close()
    finally:
        restore()


def check_join_link(browser):
    """One link gets a student to the right class, signed in or not, with an account or without. It adds nobody by itself."""
    link = BASE + "/join.php?cid=2&ekey=maple57"

    def filled_in(page, name):
        assert page.get_by_label("Class code or link").input_value() == "2", name + ": the class ID was lost"
        assert page.get_by_label("Class key").input_value() == "maple57", name + ": the class key was lost"
        assert overflow(page) <= 0, name

    try:
        context, page = open_page(browser, "phone", "nalvarez")
        go(page, "/course/addstudents.php?cid=2#join")
        assert page.locator(".stem-join-link").inner_text() == link, page.locator(".stem-join-link").inner_text()
        said = page.locator(".stem-join-copy-all").get_attribute("data-copy")
        assert link in said and "class ID 2" in said and "maple57" in said, said
        page.get_by_role("button", name="Show on screen").click()
        assert page.locator(".stem-join-screen").get_by_text("maple57").is_visible(), "the class cannot read the key"
        database("UPDATE imas_courses SET enrollkey='maple57; ;' WHERE id=2")  # a key ends in ";" as easily as not
        go(page, "/course/addstudents.php?cid=2#join")
        assert page.locator("#stem-join-key").count() == 0, "a blank key is offered"
        assert page.locator(".stem-join-link").inner_text() == link, page.locator(".stem-join-link").inner_text()
        page.goto(BASE + "/join.php?cid=2")
        assert page.get_by_text("Algebra 1 - Period 5").count() == 0, "no key names the class"
        # nor does the blank one let anybody in
        other, new = open_page(browser, "phone", "kmorgan")
        for blank in ("", " "):
            go(new, "/forms.php?action=enroll")
            new.get_by_label("Class code or link").fill("2")
            new.get_by_label("Class key").fill(blank)
            new.get_by_role("button", name="Join class").click()
            new.get_by_role("alert").filter(has_text="didn’t work without a class key").wait_for()
        other.close()
        database("UPDATE imas_courses SET enrollkey='maple57' WHERE id=2")
        context.close()

        context, page = open_page(browser, "phone", "kmorgan")
        page.goto(link)
        filled_in(page, "signed in")
        assert page.get_by_text("to join Algebra 1 - Period 5").is_visible(), "the class is not named"
        go(page, "/index.php")
        assert page.get_by_text("Algebra 1 - Period 5").count() == 0, "opening the link joined the class"
        page.goto(BASE + "/join.php?cid=2&ekey=wrong")
        assert page.get_by_text("Algebra 1 - Period 5").count() == 0, "a wrong key names the class"
        context.close()

        context, page = open_page(browser, "phone")
        page.goto(link)
        page.fill("input[name=username]", "kmorgan")
        page.fill("input[name=password]", PW)
        page.locator("input[name=password]").press("Enter")
        page.get_by_role("button", name="Join class").wait_for()
        filled_in(page, "signed out")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text(re.compile("You joined Algebra 1 - Period 5\\.$")).wait_for()
        assert "Algebra 1 - Period 5" in page.locator("h1").inner_text()
        context.close()

        context, page = open_page(browser, "phone")
        page.goto(link)
        page.locator(".stem-login-joining a").click()
        filled_in(page, "new account")
        page.wait_for_timeout(5500)  # sent sooner than a person could, it is refused
        for name, value in (("SID", "newstudent"), ("pw1", "a-long-passphrase"), ("pw2", "a-long-passphrase"),
                            ("firstname", "Nia"), ("lastname", "Stone"), ("email", "nstone@example.invalid")):
            page.locator("input[name=%s]" % name).fill(value)
        if page.locator("input[name=agree]").count():
            page.locator("input[name=agree]").check()
        page.get_by_role("button", name="Create student account").click()
        page.get_by_text("You joined Algebra 1 - Period 5.").wait_for()
        assert overflow(page) <= 0
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def choose_students(page):
    """On a phone the roster's tick boxes come with "Select students" in "More"."""
    page.locator("#headerlistusers .stem-menu-button > summary").click()
    page.get_by_role("link", name="Select students").click()


def check_roster(browser):
    """The roster says who has work missing, sorts on a phone, and makes new sign-in cards only for its own students."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/gradebook.php?cid=1")
        totals = page.evaluate("""Object.fromEntries([...document.querySelectorAll('#myTable tbody tr')].map(row =>
            [row.querySelector('th a')?.textContent.replace(/\\s+/g, ' ').trim(), row.querySelector('.stem-row-total')?.textContent.replace('so far', '').trim()]))""")
        go(page, "/course/listusers.php?cid=1")
        assert page.locator("h1").inner_text() == "Students (8)", page.locator("h1").inner_text()
        assert "below 60%" in page.locator(".stem-gb-key").inner_text()
        assert "in progress or waiting for a grade" in page.locator(".stem-gb-key").inner_text()
        assert not page.locator("#myTable tr", has_text="Nair").locator(".stem-roster-grade.stem-low").count()
        assert "or unfinished" in page.locator("#myTable thead").inner_text()
        assert "checkboxes" in page.locator(".stem-card-replacement").inner_text()
        rows = {row[1].strip(): row for row in page.evaluate(
            "[...document.querySelectorAll('#myTable tbody tr')].map(row => [row.cells[0].innerText, row.cells[1].querySelector('a').innerText,"
            "...[...row.cells].slice(2).map(cell => cell.innerText)])")}
        assert rows["Sam Whitfield"][3].strip() == "2 missing" and rows["Maya Chen"][3].strip() == "None", rows
        for name, row in rows.items():
            grade = re.sub(r"\d+ to grade", "", row[2]).strip()
            assert totals[name] == grade, "%s: %s here, %s in the gradebook" % (name, grade, totals[name])
        page.get_by_role("button", name="Missing").click()
        assert "Whitfield" in page.locator("#myTable tbody tr").first.inner_text(), "Missing does not start with the most"
        assert not page.locator(".stem-roster-bar").is_visible(), "actions show before anyone is ticked"
        menu = page.locator("#myTable tbody tr").last.locator(".stem-roster-row-actions")
        menu.locator("summary").click()
        menu.locator("ul").wait_for()
        box = menu.locator("ul").bounding_box()
        assert box["x"] >= 0 and box["x"] + box["width"] <= 1280 and box["y"] + box["height"] <= 800, box
        context.close()

        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/listusers.php?cid=1")
        assert not page.locator("#myTable tbody input").first.is_visible(), "tick boxes show before anyone wants them"
        assert "Select students" in page.locator(".stem-card-replacement").inner_text()
        headings = "#myTable thead :is(input, button.tsortbtn)"
        assert page.locator(headings).count() > 1
        for width, index in ((390, -1), (1280, 0), (360, -1)):
            page.set_viewport_size({"width": width, "height": 800})
            page.wait_for_function("([sel, index]) => [...document.querySelectorAll(sel)].every(el => el.tabIndex === index)",
                                   arg=[headings, index])
        page.get_by_label("Sort").select_option(label="Longest away")
        assert "Whitfield" in page.locator("#myTable tbody tr").first.inner_text(), "sorting on a phone"
        choose_students(page)
        page.get_by_label("Select Sam Whitfield").check()
        page.get_by_label("Select Maya Chen").check()
        assert page.locator(".stem-roster-bar strong").inner_text() == "2 selected"
        for width in (360, 390):  # two lines, so the list can still be read above it
            page.set_viewport_size({"width": width, "height": 800})
            assert page.locator(".stem-roster-bar").bounding_box()["height"] <= 105, (width, page.locator(".stem-roster-bar").bounding_box())
        page.get_by_role("button", name="New sign-in cards").click()
        page.wait_for_url("**/course/newsignins.php?*")
        assert page.locator(".stem-new-signins li").count() == 2 and page.locator(".stem-signins").count() == 0, \
            "passwords changed without asking"
        page.get_by_role("button", name="Make new passwords").click()
        page.locator(".stem-signins").wait_for()
        assert overflow(page) <= 0
        cards = dict(zip(page.locator("td.pii-username").all_inner_texts(), page.locator("td.pii-security").all_inner_texts()))
        assert set(cards) == {"mchen", "swhitfield"}, list(cards)
        # the roster's own request, without the page's token or for someone in another class, changes nothing
        for form in ({"checked[]": "6", "token": "wrong"}, {"checked[]": "12", "token": "wrong"}):
            answer = page.context.request.post(BASE + "/course/newsignins.php?cid=1", form=form)
            assert "stem-signins-keep" not in answer.text(), "a password was made without the token"
        context.close()
        for user, password, works in (("mchen", cards["mchen"], True), ("mchen", PW, False), ("dbrooks", PW, True)):
            context, page = open_page(browser, "laptop")
            go(page, "/index.php")
            page.fill("input[name=username]", user)
            page.fill("input[name=password]", password)
            page.locator("input[name=password]").press("Enter")
            page.wait_for_load_state("networkidle")
            assert (page.locator(".stem-login-error").count() == 0) == works, (user, works)
            assert ("forcechgpwd" in page.url) == (password != PW), page.url
            context.close()
        context, page = open_page(browser, "laptop", "jprice")
        answer = page.context.request.post(BASE + "/course/newsignins.php?cid=1", form={"checked[]": "5"})
        assert "stem-new-signins" not in answer.text(), "a student can make passwords"
        context.close()
    finally:
        restore()


def check_new_passwords(browser):
    """New sign-in cards go only to accounts that are nothing but this teacher's students, whatever is sent."""
    passwords = "SELECT id,password,forcepwreset FROM imas_users WHERE id BETWEEN 2 AND 12 ORDER BY id"
    try:
        database("UPDATE imas_users SET rights=20 WHERE id=4", "UPDATE imas_users SET rights=12 WHERE id=5",
                 "INSERT INTO imas_tutors (userid,courseid,section) VALUES (6,2,'')",
                 "INSERT INTO imas_teachers (userid,courseid) VALUES (7,2)",
                 "UPDATE imas_users SET SID='lhd-0123456789abcdef',password='' WHERE id=8",
                 "INSERT INTO imas_lefthanddev_logins (subject,userid) VALUES ('test-8',8),('test-9',9)",
                 "INSERT INTO imas_students (userid,courseid,gbcomment,gbinstrcomment,custominfo) VALUES (10,2,'','',''),(12,1,'','','')",
                 "UPDATE imas_users SET SID='lti-1-77' WHERE id=11")
        before = database(ask=passwords)
        context, page = open_page(browser, "phone", "rrivera")
        address = BASE + "/course/newsignins.php?cid=1"

        def make(ids):
            """Ask for a token the way the page does, then send these students with it."""
            form = [("checked[]", str(i)) for i in ids]
            token = re.search(r'name="token" value="(\w+)"', page.context.request.post(
                address, headers={"Content-Type": "application/x-www-form-urlencoded"}, data=urlencode([("checked[]", "12")])).text())
            return page.context.request.post(address, headers={"Content-Type": "application/x-www-form-urlencoded"},
                                             data=urlencode(form + [("token", token.group(1))])).text()

        for i in range(2, 12):  # each alone with a good token: the teacher too, who is not a student here
            assert "stem-signins-keep" not in make([i]), "user %d got a new password" % i
        assert database(ask=passwords) == before, "a password changed"

        go(page, "/course/listusers.php?cid=1")
        choose_students(page)
        page.get_by_role("button", name="Select all students").click()
        page.get_by_role("button", name="New sign-in cards").click()
        page.locator(".stem-new-signins").wait_for()
        assert page.locator(".stem-new-signins li").all_inner_texts() == ["Kai Morgan"]
        why = page.locator(".stem-no-new li").all_inner_texts()
        assert len(why) == 3 and overflow(page) <= 0, why
        for words, names in (("LeftHandDev", ("Sam Whitfield", "Lucas Ortega", "Noah Kim")),
                             ("tutor", ("Jordan Price", "Maya Chen", "Devon Brooks", "Priya Nair")),
                             ("another teacher", ("Aisha Bello",))):
            line = [text for text in why if words in text]
            assert len(line) == 1 and all(name in line[0] for name in names), (words, why)
        page.locator(".stem-no-new a", has_text="Aisha Bello").click()  # one at a time is still the teacher's choice
        page.locator("#doresetpw").wait_for()
        assert page.locator("#doresetpw").is_enabled()

        assert "stem-signins-keep" in make(range(2, 13)), "an ordinary student got no card"
        changed = [now[0] for now, was in zip(database(ask=passwords), before) if now != was]
        assert [int(i) for i in changed] == [12], changed
        # a student in two of the teacher's own classes is only theirs
        database("INSERT INTO imas_teachers (userid,courseid) VALUES (2,2)")
        assert "stem-signins-keep" in make([10]), "a student in two of one teacher's classes got no card"
        context.close()
    finally:
        restore()


def check_password_pages_not_framed(browser):
    """No page can hold the pages that make or show passwords in a frame. In an LMS they open in a tab of their own."""
    context, page = open_page(browser, "laptop", "rrivera")
    for path, form in (("newsignins.php?cid=1", {"checked[]": "5"}), ("addstudents.php?cid=1", {"names": "Ana"})):
        sent = page.context.request.post(BASE + "/course/" + path, form=form).headers
        assert sent.get("x-frame-options") == "DENY" and "frame-ancestors 'none'" in sent.get("content-security-policy", ""), path
        go(page, "/course/listusers.php?cid=1")
        page.evaluate("""([path, checked]) => {
            const frame = Object.assign(document.createElement('iframe'), {name: 'held', width: 600, height: 500});
            document.body.append(frame);
            const form = Object.assign(document.createElement('form'), {method: 'post', action: path, target: 'held'});
            if (checked) { form.append(Object.assign(document.createElement('input'), {name: 'checked[]', value: checked})); }
            document.body.append(form); form.submit();
        }""", [path, form.get("checked[]", "")])
        held = page.frame_locator("iframe[name=held]")
        held.get_by_role("button", name="Open in a new tab").wait_for()
        assert held.locator("textarea#names, .stem-new-signins").count() == 0, path + " works in a frame"
        with context.expect_page() as opened:
            held.get_by_role("button", name="Open in a new tab").click()
        opened.value.locator("textarea#names, .stem-new-signins li").first.wait_for()
        opened.value.close()
    context.close()


def check_high_contrast(browser):
    """The high-contrast themes load none of the paper styles, and still show each thing once and keep every tool."""
    try:
        database("UPDATE imas_courses SET theme='highcontrast.css'")
        tab_through_scores(browser, "high contrast")
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/listusers.php?cid=1")
            assert page.locator(".stem-paper-shell").count() == 0, "this is not the high-contrast page"
            assert not page.locator(".stem-low-key").count(), "a shading key without any shading"
            assert not page.locator("#stem-roster-sort").is_visible() and not page.locator(".stem-roster-pick").is_visible(), size
            row = page.locator("#myTable tbody tr", has_text="Whitfield")
            assert row.inner_text().count("missing") == 1 and "Visited" not in row.inner_text(), row.inner_text()
            button = row.locator(".stem-roster-row-actions > summary")
            button.click()
            menu, by = row.locator(".stem-roster-row-actions > ul").bounding_box(), button.bounding_box()
            assert menu["x"] >= 0 and menu["x"] + menu["width"] <= SIZES[size][0], (size, menu)
            assert min(abs(menu["y"] - by["y"] - by["height"]), abs(menu["y"] + menu["height"] - by["y"])) < 12, (size, menu, by)
            go(page, "/course/gradebook.php?cid=1&stu=6")
            first = " ".join(page.locator(".stem-trouble li").first.inner_text().split())
            assert "Question 1 Slope between two points" in first, first
            context.close()
        context, page = open_page(browser, "laptop", "nalvarez")
        go(page, "/course/course.php?cid=2")
        assert page.get_by_role("link", name="copy assignments from another class").is_visible()
        page.locator(".stem-add-menu > summary").click()
        assert page.locator(".stem-add-menu a", has_text="Folder").first.is_visible(), "nothing but assignments can be added to a new class"
        go(page, "/course/addstudents.php?cid=2")
        page.get_by_label("Type or paste").fill("Ana Lopez")
        page.get_by_role("button", name=re.compile("^Add .*students?$")).click()
        password = page.locator("td.pii-security").inner_text()
        assert page.locator("body").inner_text().count(password) == 1, "the password is on the page twice"
        context.close()

        # Paper-colored controls and saved work must carry their text color into a dark class.
        database("UPDATE imas_courses SET theme='highcontrast_dark.css' WHERE id=1")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=9&from=waiting&of=4&was=2-7-0-0")
        page.locator(".gb-change").wait_for()
        assert page.locator('link[href*="highcontrast_dark.css"]').count()

        def assert_legible(selector):
            page.locator(selector).first.wait_for()
            contrast = page.locator(selector).first.evaluate("""el => {
                const light = rgb => {
                    const [r,g,b] = rgb.match(/[0-9.]+/g).map(Number).map(n => n / 255)
                        .map(c => c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4);
                    return .2126 * r + .7152 * g + .0722 * b;
                };
                let bg = el;
                while (bg.parentElement && getComputedStyle(bg).backgroundColor === 'rgba(0, 0, 0, 0)') bg = bg.parentElement;
                const a = light(getComputedStyle(el).color), b = light(getComputedStyle(bg).backgroundColor);
                return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
            }""")
            assert contrast >= 4.5, (selector, contrast)

        for selector in (".gb-choose", ".gb-skip", ".gb-change", "#gb-last-save", ".gb-answername + .introtext"):
            assert_legible(selector)

        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
        page.locator(".gb-questions .headerpane").first.wait_for()
        for group in page.locator(".gb-rightall").all():
            group.click()
        folded = page.locator('.gb-unfold[aria-expanded="false"]:visible')
        for _ in range(folded.count()):
            folded.first.click()
        typed = "#questionwrap1 input[type=text][id^=qn]:disabled"
        assert page.locator(typed).first.input_value()
        assert_legible(typed)
        assert_legible("#qwrap4 .gb-picked")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.set_viewport_size({"width": 320, "height": 844})
        assert_legible("#selq .stem-qtext")
        page.locator("#selq tbody input[type=checkbox]").first.check()
        assert_legible("#selq .stem-ticked .stem-qname")
        assert_legible("#selq .stem-ticked .stem-qtext")
        # The preview window calls this for both picked and unpicked rows.
        for box in page.locator("#selq tbody input[type=checkbox]").all()[:2]:
            box.evaluate("el => sethighlightrow(el.id)")
            for part in (".stem-qname", ".stem-qtext", ".stem-row-more"):
                assert_legible("#selq tr.highlight " + part)
        assert_legible("#stem-review-picks")
        assert_legible("#stem-tick-none")
        assert not page.locator("#stem-next-assign").is_visible()
        page.locator("#stem-review-picks").click()
        assert_legible("#stem-picked-questions li button")
        assert overflow(page) <= 0
        context.close()

        database("DELETE FROM imas_user_prefs WHERE item='usertheme' AND userid=(SELECT id FROM imas_users WHERE SID='rrivera')",
                 "INSERT INTO imas_user_prefs (item,value,userid) SELECT 'usertheme','highcontrast_dark.css',id FROM imas_users WHERE SID='rrivera'")
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/index.php")
        assert page.locator('link[href*="highcontrast_dark.css"]').count()
        course = page.get_by_role("link", name="Algebra 1 - Period 3", exact=True)
        assert course.locator(".stem-open-cue").inner_text() == "(Open)"
        assert overflow(page) <= 0
        context.close()
    finally:
        restore()


def check_class_groups(browser):
    """A teacher's class page puts open work first; folders keep their place and Reorder still has the whole list."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/course.php?cid=1&folder=0")
        heads = lambda: [text.split(" (")[0].split("\n")[0].strip() for text in page.locator(".stem-work-group h2").all_inner_texts()]
        assert heads() == ["Open now", "Coming up", "Past due"], heads()
        for width in (360, 390, 1280):
            page.set_viewport_size({"width": width, "height": 800})
            for link in page.locator(".stem-work > .title > b > a").all():
                assert link.evaluate("""a => {
                    a.scrollIntoView({block:'center', behavior:'instant'});
                    const r = a.getBoundingClientRect(), x = (r.left + r.right) / 2, y = (r.top + r.bottom) / 2;
                    return [-21.5, 0, 21.5].every(d => document.elementFromPoint(x, y + d)?.closest('a') === a);
                }"""), (width, link.inner_text())
        page.locator(".stem-class-tools > summary").click()
        page.locator(".stem-class-tools").get_by_role("link", name="Folder", exact=True).click()
        page.locator("input#title").fill("Extra practice")
        page.locator(".submit input[type=submit]").click()
        page.wait_for_load_state("networkidle")
        go(page, "/course/course.php?cid=1&folder=0")
        assert heads() == ["Open now", "Coming up", "Folders and other items", "Past due"], heads()
        assert "Extra practice" in page.locator("section[aria-labelledby=stem-group-other]").inner_text(), "the folder is lost"
        # each card's own menu still acts on its own item, wherever the card stands
        card = page.locator(".stem-work", has_text="Slope and intercept quiz")
        card.locator(".itemhdrdd button, .itemhdrdd summary").first.click()
        assert "id=3" in card.locator(".itemhdrdd a", has_text="Settings").get_attribute("href"), "a menu acts on another item"
        go(page, "/course/course.php?cid=1&quickview=on&teachview=1")
        listed = page.locator("#qviewtree").inner_text()
        for name in ("Linear equations practice", "Graphing lines", "Extra practice"):
            assert name in listed, "Reorder lost " + name
        context.close()

        title = "Solving systems of equations by graphing, substitution and elimination"
        database("UPDATE imas_assessments SET name='%s' WHERE id=3" % title)
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/course.php?cid=1")
        for width in (320, 360, 390):
            page.set_viewport_size({"width": width, "height": 844})
            link = page.locator(".stem-work > .title > b > a", has_text=title)
            lines, gap = link.evaluate("""a => {
                const label = document.createRange(), date = document.createRange();
                label.selectNodeContents(a);
                date.selectNodeContents(a.closest('.title').querySelector('.stem-work-dates .stem-bit'));
                return [label.getClientRects().length, date.getBoundingClientRect().top - label.getBoundingClientRect().bottom];
            }""")
            assert lines > 1 and gap >= 2 and overflow(page) <= 0, (width, lines, gap)
        context.close()
        context, page = open_page(browser, "phone", "jprice")
        go(page, "/course/course.php?cid=1&folder=0")
        assert page.locator(".stem-work-group").count() == 0, "a student's page is regrouped"
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_player(browser):
    """A student reads plain results, turns a quiz in from the last question and is told it is in."""
    try:
        context, page = open_page(browser, "laptop", "jprice")
        question_wrong(page)
        result = page.locator(".scoreresult")
        result.wait_for()
        said = result.inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")  # Fluent wraps numbers in these
        assert "Not right yet" in said and "2 tries left" in said and "Details" not in said, said
        assert answer_button(page).count() == 1, "two buttons lead to the same retry"
        head = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", page.locator("#assess-header").inner_text())
        assert "1 to try again" in head, "a wrong answer reads as finished: " + head
        assert "try again" in said, "a wrong answer does not point back to the question: " + said
        page.wait_for_function("""() => { const box = document.getElementById('qn0');
            return document.activeElement === box && box.selectionStart === 0 && box.selectionEnd === box.value.length; }""")
        assert "scoresays0" in page.locator("#qn0").get_attribute("aria-describedby").split()
        page.locator("#assess-header h1").click()
        page.locator("#qn0").click()
        picked = page.locator("#qn0").evaluate("e => [e.selectionStart, e.selectionEnd, e.value.length]")
        assert picked[0] == 0 and picked[1] == picked[2] > 0, "the wrong answer is not selected: %s" % picked
        ask = page.get_by_role("link", name="Ask your teacher about this question")
        with page.context.expect_page() as opened:
            ask.click()
        opened.value.wait_for_load_state("networkidle")
        subject = opened.value.locator("#subject").input_value()
        assert subject == "Question 1, Inequalities homework", "the message does not say which question: " + subject
        assert "Rivera" in opened.value.locator("form").first.inner_text(), "the message does not go to the teacher"
        opened.value.close()
        see_all(page)
        page.get_by_text("There is nothing to turn in.").wait_for()
        context.close()

        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        page.locator("#qn0").press_sequentially("4//x", delay=60)
        page.locator("#qn0").press("Tab")
        page.get_by_text("We can’t read that.").wait_for()
        page.wait_for_timeout(4000)  # past the self-save
        said = page.locator("#assess-header").inner_text() + page.locator(".answer-note").inner_text()
        assert "Saving" not in said, "says it is saving what it cannot read"
        # The preceding session left a checked answer in the box. Don't suggest deleting part of a second number.
        assert "16" in page.locator("#qn0").input_value() and "Take out" not in said, said
        # With one number there is an unambiguous correction.
        page.locator("#qn0").press("Control+a")
        page.locator("#qn0").press_sequentially("4//x", delay=60)
        page.locator("#qn0").press("Tab")
        assert page.locator("#qn0").input_value() == "4//x"
        page.locator(".answer-note", has_text="Take out “//” and “x”.").wait_for()
        said = page.locator(".answer-note").inner_text()
        assert "“//” and “x”" in said, said
        assert "Type just the number." in said, said
        page.locator("#qn0").press("Control+a")
        page.locator("#qn0").press_sequentially("k = 4", delay=60)
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Take out “k” and “=”.").wait_for()
        assert page.locator("#qn0").input_value() == "k = 4", "the correction changed what the student typed"
        page.locator("#qn0").press("Control+a")
        page.locator("#qn0").press_sequentially("4", delay=60)  # the answer preview listens for real keys
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        assert page.locator("#stem-crumb").text_content() == "Inequalities homework", "the way back has no name at its end"
        context.close()

        context, page = open_page(browser, "phone", "jprice")
        quiz_answered(page)
        assert page.locator(".qsteps .qstep").count() == 4, "no numbered steps"
        assert page.locator(".qsteps .qstep-answered", has_text="Answered").count() == 4, "answered questions are not marked"
        assert page.locator(".qsteps svg").count() == 0, "a tick on an answer nobody has marked reads as right"
        assert page.get_by_role("button", name=re.compile("^Turn in")).count() == 1, "two Turn in buttons"
        assert overflow(page) <= 0
        page.get_by_text(re.compile(r"answered and saved.\sNot\sturned\sin\syet.")).wait_for()
        bottom = page.locator(".completion-bar").get_by_role("button", name="Turn in")
        bottom.click()
        dialog = page.get_by_role("alertdialog")
        assert "Slope and intercept quiz" in dialog.inner_text(), dialog.inner_text()
        dialog.get_by_role("button", name="Keep working").click()
        dialog.wait_for(state="detached")
        bottom.click()
        said = page.get_by_role("alertdialog").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")
        assert "You answered all 4 questions" in said, said
        page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
        page.get_by_role("heading", name=re.compile("^Turned in")).wait_for()
        page.get_by_text(re.compile("You got .+ of .+ questions right|All .+ right")).wait_for()
        grades = page.get_by_role("link", name="Saved in your grades.")
        assert grades.get_attribute("href").endswith("/course/gradebook.php?cid=1")
        assert grades.bounding_box()["height"] >= 44
        assert page.get_by_role("tab").count() == 0, "two ways to review"
        if page.locator("table.scorelist").count() == 0:  # all right: the review has every question and its score
            review = page.get_by_role("link", name="Review your work").get_attribute("href")
            other = page.context.new_page()
            go(other, "/assess2/" + review)
            asked = other.locator(".gb-questions .bigquestionwrap > .headerpane")
            asked.first.wait_for()
            said = [re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", bar) for bar in asked.all_inner_texts()]
            assert len(said) == 4 and all("10 of 10" in bar for bar in said), said
            other.close()
        else:
            assert page.locator("table.scorelist tbody tr").count() == 4, "the question list is missing"
        onward = page.get_by_role("link", name=re.compile("^Next:"))
        assert "Inequalities homework" in onward.inner_text(), "the finish screen does not name what is due next"
        colors = onward.evaluate("e => [getComputedStyle(e).color, getComputedStyle(e).backgroundColor]")
        assert colors[0] == "rgb(255, 255, 255)" and colors[1] != colors[0], "the next link cannot be read: %s" % colors
        assert overflow(page) <= 0
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def see_all(page):
    """The list of questions of a homework is in the three-dot menu."""
    page.locator("#assess-header .assess-header-tools button").last.click()
    page.get_by_text("See all questions").click()


def tries(aid=4, uid=4, data=None):
    """How many tries at each part of the first question the server has for one student."""
    data = data or record(aid, uid)[2]
    question = data["assess_versions"][-1]["questions"][0]
    parts = question["question_versions"][-1]["tries"]  # keyed by part once a later part was answered first
    return [len(part) for part in (parts.values() if isinstance(parts, dict) else parts)]


TWO_PARTS = "UPDATE imas_questionset SET qtype='multipart', control='$anstypes = array(\"number\",\"number\");\n" \
    "$answer[0] = 4;\n$answer[1] = 7;', qtext='First $answerbox[0] and second $answerbox[1]' WHERE id=11"


def check_rounded_score_warning(browser):
    """A teacher can enter the displayed maximum for a weighted part without a warning.

    Extra credit still saves as entered. Restore the question and the student's record afterwards."""
    try:
        restore()
        database(TWO_PARTS.replace("$answer[0]", "$answeights = array(2,1);\n$answer[0]"))
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        page.locator("#qn1000").fill("3")
        page.locator("#qn1001").fill("6")
        answer_button(page).click()
        page.locator(".scoreresult:visible").first.wait_for()
        context.close()
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/assess2/gbviewassess.php?cid=1&aid=4&uid=4")
            box, hint = page.locator("#scorebox0-0"), page.locator("#scorehelp0")
            box.wait_for()
            assert "6.667" in box.locator("..").inner_text()
            if size == "phone":
                page.evaluate("document.fonts.ready")
                for width in (320, 360, 390):
                    page.set_viewport_size({"width": width, "height": 844})
                    heading = question_heading(page.locator(".bigquestionwrap").first, width)
                    for scorebox in (box, page.locator("#scorebox0-1")):
                        assert scorebox.bounding_box()["y"] >= heading["y"] + heading["height"]
                        assert scorebox.bounding_box()["height"] >= 44 and overflow(page) <= 0
            for score in ("6.667", "6,667", "N/A"):
                box.fill(score)
                assert box.evaluate("e => e.scrollWidth <= e.clientWidth"), (size, "the first digit is clipped", score)
                assert not hint.count() and not box.get_attribute("aria-describedby"), (size, score)
            box.fill("oops")
            assert "Enter a number" in hint.inner_text() and box.get_attribute("aria-invalid") == "true"
            for score in ("6.668", "7"):
                box.fill(score)
                assert "Above full credit" in hint.inner_text() and box.get_attribute("aria-describedby") == "scorehelp0"
                assert box.input_value() == score and overflow(page) <= 0
            save = page.locator(".gb-savebar button.primary")
            assert save.is_enabled()
            if size == "laptop":
                save.click()
                page.locator(".gb-saved", has_text=SAVED).wait_for()
                assert abs(record(4, 4)[0] - 7) < .001, record(4, 4)[0]
            context.close()
    finally:
        restore()


def check_send_once(browser):
    """However often an answer is sent, the server scores it once and uses one try.

    Answers questions as a student, so it restores the seed data when it's done."""
    twice = """async ({at_once}) => {
        const real = window.$.ajax, sent = [];
        window.$.ajax = options => {
            if (!/scorequestion/.test(options.url)) { return real(options); }
            const copy = {url: options.url, type: 'POST', dataType: 'json', data: options.data, processData: false, contentType: false};
            const first = real(copy);
            sent.push(first);
            if (at_once) { sent.push(real(copy)); return real(options); }
            return first.then(() => real(options));
        };
        window.sentAnswers = sent;
    }"""

    try:
        # the same answer sent again: after the first was scored, and three times at once
        for at_once in (False, True):
            restore()
            context, page = open_page(browser, "laptop", "jprice")
            start(page, 4)
            page.evaluate(twice, {"at_once": at_once})
            page.locator("#qn0").fill("16")
            answer_button(page).click()
            page.wait_for_function("window.sentAnswers.length > 0 && window.sentAnswers.every(x => x.state() !== 'pending')")
            page.wait_for_timeout(1500)
            answers = page.evaluate("async () => (await Promise.all(window.sentAnswers)).map(a => a.error || 'scored')")
            assert tries() == [1], "at once %s: the tries are %s after %s" % (at_once, tries(), answers)
            assert record(4, 4)[0] == 0, "a wrong answer scored"
            context.close()
    finally:
        restore()


WAY_ON = re.compile("^(Skip for now|Next question)$")  # the same link, named for what it does while an answer is on its way
CHECKING_1 = re.compile("Question .?1.? is still being checked")


def slow_line(page):
    return page.locator(".answer-note", has_text="Slow connection. Still checking your answer. You can go on")


def send_and_hold(page):
    """Answers question 1. The first request to score is held back and later ones go through; returns all of them."""
    sent = []

    def route(request):
        sent.append(request)
        if len(sent) > 1:
            request.continue_()
    page.route("**/scorequestion.php*", route)
    page.locator("#qn0").fill("16")
    answer_button(page).click()
    wait_until(page, lambda: sent, "the answer did not go out")
    return sent


def check_lost_score_reply(browser):
    """If the server already checked an answer, repeating it after recovery uses no further try."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        sent = []

        def drop_once(route):
            sent.append(route.request.method)
            if len(sent) == 1:
                assert route.fetch().ok
                route.abort()
            else:
                route.continue_()

        page.route("**/scorequestion.php*", drop_once)
        box = page.locator("#qn0")
        box.fill("16")
        answer_button(page).click()
        page.get_by_text("The site is not responding").wait_for()
        page.keyboard.press("Escape")
        assert tries() == [1] and box.input_value() == "16"
        answer_button(page).click()
        page.get_by_text("We already received a submission.", exact=False).wait_for()
        page.keyboard.press("Escape")
        page.locator(".scoreresult", has_text="Not right yet").wait_for()
        assert tries() == [1] and box.input_value() == "16"
        answer_button(page).click()
        page.locator(".answer-note.warn").wait_for()
        assert len(sent) == 2 and tries() == [1], (len(sent), tries())
        box.fill("4")
        answer_button(page).click()
        page.locator(".scoreresult", has_text="Correct").wait_for()
        assert len(sent) == 3 and tries() == [2] and record(4, 4)[0] > 0
        context.close()
    finally:
        restore()


def check_autosave_after_lost_reply(browser):
    """A conflict on autosave must not spend another try or discard an edit on another question."""
    try:
        for size, another, prior in (("laptop", False, False), ("phone", True, False), ("laptop", True, True)):
            restore()
            context, page = open_page(browser, size, "jprice")
            start(page, 4)
            if another:
                page.click("a.qstep[href$='/skip/2']")
                page.locator("#qn1").wait_for()
                if prior:
                    page.locator("#qn1").fill("6")
                    page.locator("#qn1").press("Tab")
                    wait_until(page, lambda: saved_boxes(qn=1).get("qn1") == "6", "the earlier draft is missing")
                page.click("a.qstep[href$='/skip/1']")
            sent = []

            def drop_once(route):
                sent.append(route.request.method)
                if len(sent) == 1:
                    assert route.fetch().ok
                    route.abort()
                else:
                    route.continue_()

            page.route("**/scorequestion.php*", drop_once)
            box = page.locator("#qn0")
            box.fill("16")
            answer_button(page).click()
            page.get_by_text("The site is not responding").wait_for()
            page.keyboard.press("Escape")
            assert tries() == [1]
            box.fill("12")
            box.press("Tab")
            if another:
                page.click("a.qstep[href$='/skip/2']")
                page.locator("#qn1").fill("5")
                page.locator("#qn1").press("Tab")
            page.get_by_text("No new changes were saved.", exact=False).wait_for()
            page.keyboard.press("Escape")
            if another:
                assert page.locator("#qn1").input_value() == "5"
                wait_until(page, lambda: saved_boxes(qn=1).get("qn1") == "5", "the other draft was lost")
                page.click("a.qstep[href$='/skip/1']")
            page.locator(".scoreresult:visible", has_text="Not right yet").wait_for()
            assert box.input_value() == "16" and not saved_boxes()
            answer_button(page).click()
            page.locator(".answer-note.warn").wait_for()
            assert len(sent) == 1 and tries() == [1] and not saved_boxes(), (sent, tries(), saved_boxes())
            box.fill("4")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            assert len(sent) == 2 and tries() == [2] and record(4, 4)[0] > 0
            if another:
                assert saved_boxes(qn=1).get("qn1") == "5"
            context.close()
    finally:
        restore()


def check_two_checked_elsewhere(browser):
    """An old tab must refresh every answer checked elsewhere, even if those answers were in one autosave."""
    try:
        restore()
        context, old = open_page(browser, "laptop", "jprice")
        start(old, 4)
        old.click("a.qstep[href$='/skip/2']")
        old.locator("#qn1").wait_for()
        old.click("a.qstep[href$='/skip/1']")
        fresh = context.new_page()
        start(fresh, 4)
        for n, answer in enumerate(("16", "4")):
            if n:
                fresh.click("a.qstep[href$='/skip/2']")
            fresh.locator("#qn%d" % n).fill(answer)
            answer_button(fresh).click()
            fresh.locator(".scoreresult:visible", has_text="Not right yet").wait_for()
        fresh.close()
        before = record(4, 4)[2]["assess_versions"][-1]["questions"]
        old.locator("#qn0").fill("12")
        old.locator("#qn0").press("Tab")
        old.click("a.qstep[href$='/skip/2']")
        old.locator("#qn1").fill("6")
        old.locator("#qn1").press("Tab")
        old.get_by_text("No new changes were saved.", exact=False).wait_for()
        old.keyboard.press("Escape")
        for n, answer in ((1, "4"), (0, "16")):
            if n == 0:
                old.click("a.qstep[href$='/skip/1']")
            old.locator(".scoreresult:visible", has_text="Not right yet").wait_for()
            assert old.locator("#qn%d" % n).input_value() == answer
            answer_button(old).click()
            old.locator(".answer-note.warn").wait_for()
        old.wait_for_timeout(3500)
        after = record(4, 4)[2]["assess_versions"][-1]["questions"]
        for n in (0, 1):
            assert not saved_boxes(qn=n)
            assert before[n]["question_versions"][-1]["tries"] == after[n]["question_versions"][-1]["tries"]
        context.close()
    finally:
        restore()


def check_answer_focus(browser):
    """A result doesn't pull a keyboard user out of the assignment menu. An edited answer sheds the old verdict."""
    try:
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        held = send_and_hold(page)
        menu = page.locator("#ltimenubutton")
        menu.focus()
        assert menu.evaluate("e => document.activeElement === e")
        held[0].continue_()
        page.locator(".scoreresult", has_text="Not right yet").wait_for()
        assert menu.evaluate("e => document.activeElement === e"), "the reply moved keyboard focus"
        assert "Not right yet" in page.locator(".reply-status[role=status]").inner_text()
        box = page.locator("#qn0")
        box.fill("12")
        answer_button(page).click()
        page.locator("#qn0:focus").wait_for()
        assert "scoresays0" in (box.get_attribute("aria-describedby") or "").split()
        box.fill("4")
        page.locator(".scoreresult").wait_for(state="hidden")
        assert "scoresays0" not in (box.get_attribute("aria-describedby") or "").split()
        assert tries() == [2]
        context.close()
    finally:
        restore()


def check_hung_check(browser):
    """While the reply to an answer does not come, the page says so and lets the student go on, and never offers to send
    it twice. When the reply comes the answer has counted once."""
    try:
        for size in ("phone", "laptop"):
            restore()
            context, page = open_page(browser, size, "jprice")
            go(page, "/assess2/?cid=1&aid=4")
            page.get_by_role("button", name="Start homework").click()
            page.locator("#qn0").wait_for()
            page.evaluate("document.fonts.ready")
            button_y = answer_button(page).bounding_box()["y"]
            held = send_and_hold(page)
            skip = page.get_by_role("link", name=WAY_ON)
            assert skip.is_disabled(), "the student is not asked to wait for the result first"
            slow_line(page).wait_for()
            assert abs(page.get_by_role("button", name="Checking...").bounding_box()["y"] - button_y) <= 1, size
            assert overflow(page) <= 0
            assert not re.search(r"\d", said(page)), "it counts the seconds: " + said(page)
            assert "another question" in said(page) and "Keep this tab open." in said(page), said(page)
            clock = page.locator(".submit-says .answer-waited")
            assert clock.is_visible() and clock.get_attribute("aria-hidden") == "true"
            page.wait_for_timeout(6000)  # longer than it once took to offer a second copy
            assert page.get_by_role("button", name=re.compile("again", re.I)).count() == 0, "it can be sent again"
            assert page.get_by_role("button", name="Checking...").is_disabled()
            assert skip.is_enabled(), "there is no way on"

            # out of the assignment and back in: the same answer, the same lock, the same words
            page.go_back()
            page.get_by_role("button", name=re.compile("^(Start|Resume) homework")).wait_for()
            page.go_forward()
            slow_line(page).wait_for(timeout=3000)
            assert page.locator("#qn0").input_value() == "16", "the answer is gone from its box"
            assert page.locator("#questionwrap0").evaluate("e => e.inert"), "it can be changed while it is out"
            assert page.get_by_role("button", name="Checking...").is_disabled() and skip.is_enabled()

            # to a question that is not loaded yet, back, and there again by its number
            skip.click()
            opens = page.get_by_role("status").filter(has_text="This question opens right after that.")
            opens.wait_for()
            assert CHECKING_1.search(opens.inner_text()), opens.inner_text()
            page.go_back()
            slow_line(page).wait_for(timeout=3000)
            page.click("a.qstep[href$='/skip/2']")
            opens.wait_for()

            held[0].continue_()
            page.locator("#qn1").wait_for()
            page.wait_for_timeout(1000)
            assert len(held) == 1, "it was sent %d times" % len(held)
            assert tries() == [1], tries()
            assert page.url.endswith("/skip/2"), "the reply took the student away: " + page.url
            assert page.locator("[role=dialog], [role=alertdialog]").count() == 0
            assert "Try again" in page.locator("a.qstep[href$='/skip/1']").inner_text(), "question 1 does not show its result"
            page.click("a.qstep[href$='/skip/1']")
            page.locator(".scoreresult:visible", has_text=re.compile("2.? tries left")).wait_for()
            assert page.locator("#qn0").input_value() == "16" and not page.locator("#questionwrap0").evaluate("e => e.inert")
            page.locator("#qn0").fill("4")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            assert tries() == [2] and record(4, 4)[0] > 0, tries()
            context.close()

    finally:
        restore()


def check_answer_during_hung_check(browser):
    """What is entered in another question while a check hangs is saved afterwards, whether the reply comes or not, and
    the answer that was out is still in its box."""
    try:
        for reply in ("comes", "fails"):
            restore()
            context, page = open_page(browser, "laptop", "jprice")
            start(page, 4)
            page.click("a.qstep[href$='/skip/2']")
            page.locator("#qn1").wait_for()
            page.click("a.qstep[href$='/skip/1']")
            held = send_and_hold(page)
            slow_line(page).wait_for()
            page.get_by_role("link", name=WAY_ON).click()
            note = page.locator(".answer-note", has_text="What you enter here is saved after that.")
            note.wait_for()
            assert CHECKING_1.search(note.inner_text()), note.inner_text()
            page.locator("#qn1").fill("5")
            page.locator("#qn1").press("Tab")
            assert answer_button(page).is_disabled(), "a second answer can be sent while the first is out"
            page.wait_for_timeout(1000)
            if reply == "comes":
                held[0].continue_()
            else:
                held[0].abort()
                page.get_by_text("The site is not responding").wait_for()
                page.keyboard.press("Escape")
            wait_until(page, lambda: saved_boxes(qn=1).get("qn1") == "5", "what was typed meanwhile was not saved")
            assert page.locator("#qn1").input_value() == "5" and page.url.endswith("/skip/2")
            page.click("a.qstep[href$='/skip/1']")
            assert page.locator("#qn0").input_value() == "16", "the answer is gone from its box"
            if reply == "fails":
                answer_button(page).click()
            page.locator(".scoreresult:visible", has_text=re.compile("2.? tries left")).wait_for()
            assert tries() == [1], tries()
            page.click("a.qstep[href$='/skip/2']")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            context.close()

    finally:
        restore()


def check_hung_turn_in(browser):
    """While a quiz is being turned in over a slow connection the student may look at the questions, but not change them."""
    try:
        context, page = open_page(browser, "laptop", "jprice")
        quiz_answered(page)
        held = []
        page.route("**/scorequestion.php*", lambda route: held.append(route))
        page.locator(".turn-in-bar").get_by_role("button", name="Turn in quiz").click()
        page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
        back = page.locator(".turn-in-bar").get_by_role("link", name="Previous question")
        assert back.is_disabled()
        page.locator(".answer-note", has_text="Slow connection. Keep this page open").wait_for()
        back.click()
        page.locator(".answer-note", has_text="Slow connection. Keep this page open").wait_for(timeout=3000)
        assert page.locator(".question[id^=questionwrap]").evaluate_all("all => all.length === 4 && all.every(e => e.inert)"), "an answer can be changed after turning in"
        assert page.locator(".turn-in-bar").get_by_role("button", name="Turning in...").is_disabled()
        held[0].continue_()
        page.get_by_role("heading", name=re.compile("^Turned in")).wait_for()
        assert len(held) == 1 and len(record(3, 4)[2]["assess_versions"]) == 1, "it was turned in twice"
        context.close()
    finally:
        restore()


def check_turn_in_once(browser):
    """A double press on "Turn in" turns the quiz in once, and the page says that it is on its way."""
    try:
        context, page = open_page(browser, "laptop", "jprice")
        quiz_answered(page)
        held = []
        page.route("**/scorequestion.php*", lambda route: held.append(route))
        page.locator(".turn-in-bar").get_by_role("button", name="Turn in quiz").click()
        page.get_by_role("alertdialog").get_by_role("button", name="Turn in").dblclick()
        busy = page.locator(".turn-in-bar").get_by_role("button", name="Turning in...")
        busy.wait_for()
        assert busy.is_disabled(), "it can be pressed again"
        page.wait_for_timeout(1000)
        assert len(held) == 1, "it was sent %d times" % len(held)
        held[0].continue_()
        page.get_by_role("heading", name=re.compile("^Turned in")).wait_for()
        assert len(record(3, 4)[2]["assess_versions"]) == 1, "it was turned in twice"
        context.close()
    finally:
        restore()


def check_homework_says(browser):
    """Homework says that checking hands an answer in, marks what is still open, and says at its end that all is saved."""
    try:
        for size in ("phone", "laptop"):
            restore()
            context, page = open_page(browser, size, "jprice")
            go(page, "/assess2/?cid=1&aid=4")
            page.get_by_text("There is nothing to turn in.").wait_for()
            page.get_by_role("button", name="Start homework").click()
            row = page.locator(".submitbtnwrap:visible")

            def says():
                return re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", row.inner_text())
            page.locator("#qn0").wait_for()
            assert "3 tries left. Each check uses 1 try." in says(), says()
            assert "turns in your answer" in says(), says()
            assert "Decimals are OK." in page.locator(".answer-note").inner_text()
            page.get_by_role("button", name="More about typing answers").click()
            page.locator(".answer-more-text").wait_for()
            page.locator("#assess-header .assess-header-tools button").last.click()
            page.get_by_text("Tries and points", exact=True).click()
            page.get_by_role("dialog").get_by_text("Recorded score").wait_for()
            page.keyboard.press("Escape")
            page.get_by_role("dialog").wait_for(state="detached")
            assert page.evaluate("document.activeElement.id") == "ltimenubutton", "the focus is lost after the dialog"

            page.locator("#qn0").fill("16")
            answer_button(page).click()
            page.locator(".scoreresult", has_text="Not right yet").wait_for()
            if size == "phone":
                assert not page.locator("#qn0:focus").count(), "a wrong answer reopened the phone keyboard"
            page.click("a.qstep[href$='/skip/3']")
            page.locator("input[name=qn2][value='0']").check()
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            assert "There is nothing to turn in at the end." in says(), "the last question does not say that all is saved: " + says()
            assert answer_button(page).count() == 0, "an unchanged correct choice invites another check"
            other = page.locator("input[name=qn2][value='1']")
            if other.is_enabled():
                other.check()
                answer_button(page).wait_for()
                assert not page.locator(".scoreresult:visible").count(), "the original result describes a different choice"
                assert row.get_by_role("link", name=re.compile("^Go to question .?1")).is_visible()
                assert "This edit hasn’t been checked." in says()
                page.locator("input[name=qn2][value='0']").check()
                page.locator(".scoreresult:visible", has_text="Correct").wait_for()
                assert answer_button(page).count() == 0
            marks = [step.inner_text().split() for step in page.locator("a.qstep").all()]
            assert "again" in marks[0] and "Correct" in marks[2] and len(marks[1]) == 3, marks
            row.get_by_role("link", name=re.compile("^Go to question .?1")).click()
            page.locator("#qn0").fill("4")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            page.click("a.qstep[href$='/skip/2']")
            page.locator("#qn1").fill("5")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            assert "Your work is saved, and there is nothing to turn in." in says(), says()
            assert overflow(page) <= 0
            if page.locator("#qn1").is_editable():
                page.locator("#qn1").fill("7")
                answer_button(page).wait_for()
                assert row.get_by_role("button", name="See your results").is_visible()
                assert "This edit hasn’t been checked." in says() and "nothing to turn in" not in says()
                page.locator("#qn1").fill("5")
                page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            row.get_by_role("button", name="See your results").click()
            page.get_by_text("there is nothing to turn in").wait_for()
            context.close()
    finally:
        restore()


def check_press_uses_no_try(browser):
    """Pressing Check, or Enter, on an unchanged, empty or unreadable answer sends nothing. Enter presses Check."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        sent = []
        page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
        box, note = page.locator("#qn0"), page.locator(".answer-note")
        check = answer_button(page)
        check.click()
        page.locator(".answer-note.warn").wait_for()
        assert not sent and page.get_by_role("alertdialog").count() == 0, sent
        box.press_sequentially("4//x", delay=40)
        before = check.bounding_box()["y"]
        check.click()
        page.get_by_text("We can’t read that.").wait_for()
        page.wait_for_timeout(600)
        assert not sent, "an answer nobody can read was sent"
        assert page.evaluate("document.activeElement.id") == "qn0", "the cursor is not back in the box"
        assert abs(check.bounding_box()["y"] - before) <= 30, "the button moved away from under the finger"

        page.evaluate("""() => {
            window.staleSavingLine = false;
            const box = document.querySelector('.skip-question-card');
            new MutationObserver(() => {
                if (box.querySelector('.scoreresult') && box.querySelector('.answer-note')?.innerText.includes('Saving')) {
                    window.staleSavingLine = true;
                }
            }).observe(box, {childList:true, characterData:true, subtree:true});
        }""")
        box.fill("16")
        box.press("Enter")
        page.locator(".scoreresult", has_text="Not right yet").wait_for()
        assert len(sent) == 1, "Enter did not check the answer: %s" % sent
        assert not page.evaluate("window.staleSavingLine"), "an extra Saving line pushed down the retry button"
        secondary = lambda: "secondary" in check.get_attribute("class")
        assert not secondary(), "no button on the screen stands out after a wrong answer"
        assert "try again" in page.locator(".scoreresult").inner_text(), "nothing asks for another answer first"
        assert check.is_enabled(), "an answer that changed unnoticed could not be sent"
        box.press("Enter")
        page.locator(".answer-note.warn").wait_for()
        assert len(sent) == 1 and tries() == [1], "the same answer went out again"
        assert page.url.endswith("/skip/1"), "Enter left the question: " + page.url
        box.press("Control+a")
        box.press_sequentially("4", delay=40)
        assert not secondary(), "the button pales for a new answer"
        assert page.locator(".scoreresult").count() == 0, "a new answer still reads as wrong"
        box.press("Enter")
        page.locator(".scoreresult", has_text="Correct").wait_for()
        assert len(sent) == 2 and tries() == [2], (sent, tries())
        assert check.count() == 0 and page.get_by_role("link", name="Next question").is_visible()
        if box.is_editable():
            box.fill("")
            check.wait_for()
            assert page.locator(".scoreresult").count() == 0, "a cleared answer still reads as correct"
            box.fill("6")
            check.wait_for()
            assert check.is_enabled() and page.locator(".scoreresult").count() == 0
            assert page.get_by_role("link", name="Next question").is_visible()
            box.fill("4")
            page.locator(".scoreresult", has_text="Correct").wait_for()
            assert check.count() == 0 and tries() == [2], "changing back used another try"
        context.close()

        # an unreadable answer pressed twice is sent as it is: the page may be the one that is wrong
        context, page = open_page(browser, "laptop", "mchen")
        start(page, 4)
        page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
        page.locator("#qn0").press_sequentially("4//x", delay=40)
        check = answer_button(page)
        check.click()
        page.wait_for_timeout(1300)
        assert len(sent) == 2, sent
        check.click()
        page.locator(".scoreresult").wait_for()
        assert len(sent) == 3 and tries(uid=5) == [1], (sent, tries(uid=5))
        context.close()

        # on a quiz Enter goes on to the next question and turns nothing in
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 3)
        page.locator("#qn0").fill("3")
        page.locator("#qn0").press("Enter")
        page.locator("#qn1").wait_for()
        page.wait_for_function("location.href.endsWith('/skip/2')")
        assert page.get_by_role("alertdialog").count() == 0
        context.close()
    finally:
        restore()


def check_undone_answer_on_resume(browser):
    """Saving an undo, then returning, must not offer to check the same response for another try."""
    try:
        for size, original, verdict in (("phone", "4", "Correct"), ("laptop", "16", "Not right yet")):
            restore()
            context, page = open_page(browser, size, "jprice")
            sent = []
            page.on("request", lambda r: sent.append(r.method) if "scorequestion.php" in r.url else None)
            start(page, 4)
            box = page.locator("#qn0")
            box.fill(original)
            answer_button(page).click()
            result = page.locator(".scoreresult:visible", has_text=verdict)
            result.wait_for()
            score = record(4, 4)[0]
            for edit in ("6", original):
                box.fill(edit)
                box.press("Tab")
                wait_until(page, lambda: saved_boxes().get("qn0") == edit, "the edit was not saved")
            start(page, 4)
            result.wait_for()
            assert box.input_value() == original and saved_boxes().get("qn0") == original
            if original == "4":
                assert not answer_button(page).count()
            else:
                answer_button(page).click()
                page.locator(".answer-note.warn", has_text="No try was used").wait_for()
            assert len(sent) == 1 and tries() == [1] and record(4, 4)[0] == score
            # Only identical answers resume as already checked. Keep the student's exact new input.
            box.fill("4.0")
            box.press("Tab")
            wait_until(page, lambda: saved_boxes().get("qn0") == "4.0", "the new entry was not saved")
            start(page, 4)
            assert box.input_value() == "4.0" and not page.locator(".scoreresult:visible").count()
            assert answer_button(page).is_enabled() and len(sent) == 1 and tries() == [1]
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            assert len(sent) == 2 and tries() == [2]
            context.close()
    finally:
        restore()


def check_retyped_answer_on_resume(browser):
    """Typing the checked answer back over a saved edit, after returning, is no change: Check uses no second try.
    A different answer still uses one."""
    words = ["two", "three", "four", "five", "six", "seven"]
    listed = '$questions = array("%s");\n' % '","'.join(words)
    cases = (("number", "phone", None, "4", "6", "8"),  # right the first time
             ("number", "laptop", None, "16", "6", "8"),
             ("number", "phone", None, "16", "", "8"),  # the box was cleared
             ("calculated", "laptop", "$answer = 4;", "16", "6", "8"),
             ("choices", "phone", listed + "$answer = 0;", None, None, None),
             ("multans", "laptop", listed + '$answers = "0,2,4";', None, None, None))
    try:
        for qtype, size, control, first, edit, other in cases:
            restore()
            if control:
                database("UPDATE imas_questionset SET qtype='%s',control='%s' WHERE id=11" % (qtype, control))
            context, page = open_page(browser, size, "jprice")
            sent = []
            page.on("request", lambda r: sent.append(r.method) if "scorequestion.php" in r.url else None)
            box, boxes = page.locator("#qn0"), page.locator("input[id^=qn0-]")

            def reopen():
                page.goto("about:blank")
                if qtype != "calculated":
                    return start(page, 4)
                go(page, "/assess2/?cid=1&aid=4")  # the input behind the keypad is hidden, so start() can't wait for it
                page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)")).first.click()
                page.locator("#mqinput-qn0").wait_for()
                page.wait_for_timeout(1200)

            def put(value):
                if qtype == "choices":
                    boxes.nth(value).check()
                elif qtype == "multans":
                    for i in range(boxes.count()):
                        boxes.nth(i).set_checked(i in value)
                elif qtype == "calculated":
                    page.locator("#mqinput-qn0").click()
                    for key in ["End"] + ["Backspace"] * 4 + list(value) + ["Tab"]:
                        page.keyboard.press(key)
                else:
                    box.fill(value)
                    box.press("Tab")

            def shows(value):
                if qtype == "choices":
                    return boxes.nth(value).is_checked()
                if qtype == "multans":
                    return {i for i in range(boxes.count()) if boxes.nth(i).is_checked()} == value
                return box.input_value() == value

            def saved(value):
                posted = saved_boxes().get("qn0")
                if qtype == "multans":
                    posted = posted.values() if isinstance(posted, dict) else posted or []
                    return {int(i) for i in posted} == value
                return posted == str(value)

            reopen()
            if qtype in ("choices", "multans"):
                # where each word landed: tick by the order on screen, which is not the order of the question
                order = [words.index(page.locator("label[for=qn0-%d]" % i).inner_text().strip()) for i in range(6)]
                if qtype == "choices":
                    first, edit, other = (order.index(i) for i in (1, 2, 3))
                else:
                    a, b = next((a, b) for a in range(6) for b in range(a + 1, 6) if order[a] > order[b])
                    c, d = [i for i in range(6) if i not in (a, b)][:2]
                    first, edit, other = {a, b}, {a, c}, {c, d}
            case = (qtype, size, first)
            right = first == "4"
            put(first)
            answer_button(page).click()
            result = page.locator(".scoreresult:visible")
            result.wait_for()
            score = record(4, 4)[0]

            put(edit)
            wait_until(page, lambda: saved(edit), "%s: the edit was not saved" % (case,))
            reopen()
            assert shows(edit) and not result.count() and answer_button(page).is_enabled(), case
            put(first)
            if right:
                result.wait_for()
                assert not answer_button(page).count(), case
            else:
                answer_button(page).click()
                page.locator(".answer-note.warn", has_text="No try was used").wait_for()
            wait_until(page, lambda: saved(first), "%s: the restored answer was not saved" % (case,))
            assert len(sent) == 1 and tries() == [1] and record(4, 4)[0] == score, (case, sent, tries())
            reopen()
            result.wait_for()
            assert shows(first) and (not right or not answer_button(page).count()), case

            put(edit)
            wait_until(page, lambda: saved(edit), "%s: the second edit was not saved" % (case,))
            reopen()
            put(other)
            answer_button(page).click()
            result.wait_for()
            assert len(sent) == 2 and tries() == [2], (case, sent, tries())
            context.close()
    finally:
        restore()


def check_resumed_edit(browser):
    """An autosaved edit is still available to check. Reopening it leaves the accepted score alone."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        sent = []
        page.on("request", lambda r: "scorequestion" in r.url and sent.append(r.url))
        box = page.locator("#qn0")
        box.fill("4")
        answer_button(page).click()
        page.locator(".scoreresult", has_text="Correct").wait_for()
        # An edit made immediately after a quick reply must survive its cleanup.
        box.fill("6")
        box.press("Tab")
        wait_until(page, lambda: saved_boxes().get("qn0") == "6", "the edit was not saved")
        score = record(4, 4)[0]
        assert score > 0 and box.is_editable()
        page.locator(".assess-back").click()
        page.wait_for_url("**/course/course.php*")
        start(page, 4)
        assert box.input_value() == "6" and not page.locator(".scoreresult:visible").count()
        assert "This edit hasn’t been checked." in page.locator(".submitbtnwrap:visible").inner_text()
        assert answer_button(page).is_enabled() and page.get_by_role("link", name="Next question").is_visible()
        assert len(sent) == 1 and tries() == [1] and record(4, 4)[0] == score
        row = page.locator(".submitbtnwrap:visible")
        assert "uses 1 try. 2 tries left." in plain(row), plain(row)
        assert row.locator("button.primary").count() == 1 and row.locator("button.primary.stem-check").is_visible()
        box.press("Enter")
        page.locator(".scoreresult:visible", has_text="Not right yet").wait_for()
        assert len(sent) == 2 and tries() == [2]
        context.close()
    finally:
        restore()


def check_answers_kept(browser):
    """What was typed is there after a reload, after leaving and after a failed save, and leaving a quiz asks first."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        start(page, 3)
        page.locator("#qn0").fill("3")
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        page.reload()
        start(page, 3)
        assert page.locator("#qn0").input_value() == "3", "a reload lost the answer"
        page.locator(".answer-note", has_text="Saved. You can change it until you turn it in.").wait_for()
        onward = page.get_by_role("link", name="Next question")
        saved_y = onward.bounding_box()["y"]

        page.route("**/autosave.php*", lambda route: route.abort())
        page.locator("#qn0").fill("5")
        assert "Saved." not in page.locator(".answer-note").inner_text(), "the new answer is still being typed"
        assert abs(onward.bounding_box()["y"] - saved_y) <= 1
        page.locator("#qn0").press("Tab")
        page.get_by_text("The site is not responding").wait_for()
        page.keyboard.press("Escape")
        save = page.locator(".answer-note").get_by_role("button", name="Save progress")
        save.wait_for()
        assert page.locator("#qn0").input_value() == "5", "a failed save lost the answer"
        page.unroute("**/autosave.php*")
        save.click()
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        assert abs(onward.bounding_box()["y"] - saved_y) <= 1, "Next moved after saving a restored answer"

        back = page.locator(".assess-back")
        back.click()
        dialog = page.get_by_role("alertdialog")
        dialog.wait_for()
        dialog.get_by_role("button", name="Cancel", exact=True).click()
        dialog.wait_for(state="detached")
        assert "/assess2/" in page.url, "it left without being told to: " + page.url
        back.click()
        dialog.get_by_role("button", name="OK", exact=True).click()
        page.wait_for_url("**/course/course.php*")
        start(page, 3)
        assert page.locator("#qn0").input_value() == "5", "leaving lost the answer"
        context.close()

        # a homework is left at once, and its typed answer waits too
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        page.locator("#qn0").fill("12")
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        page.locator(".assess-back").click()
        page.wait_for_url("**/course/course.php*")
        start(page, 4)
        assert page.locator("#qn0").input_value() == "12", "leaving lost the answer"
        assert tries() == [0] or tries() == [], "saving used a try: %s" % tries()
        context.close()
    finally:
        restore()


def check_failed_save_said_everywhere(browser):
    """An answer that could not be saved is said on every question, with a button that saves it, and never said twice.
    While an answer is being checked, the menu offers no turning in, as the header's button never did."""
    try:
        for size in SIZES:
            restore()
            context, page = open_page(browser, size, "jprice")
            start(page, 3)
            header = page.locator("#assess-header")
            save = page.get_by_role("button", name="Save progress")

            def to(qn):
                page.click("a.qstep[href$='/skip/%d']" % qn)
                page.locator("#questionwrap%d:visible" % (qn - 1)).locator("input").first.wait_for()
                page.wait_for_load_state("networkidle")
            for qn in (2, 3, 4, 1):  # opening a question for the first time sends the waiting save along
                to(qn)
            page.route("**/autosave.php*", lambda route: route.abort())
            page.locator("#qn0").fill("5")
            page.locator("#qn0").press("Tab")
            page.get_by_text("The site is not responding").wait_for()
            page.keyboard.press("Escape")
            page.locator(".answer-note", has_text="Not saved yet").wait_for()
            assert save.count() == 1 and "Not saved yet" not in header.inner_text(), "said twice: " + header.inner_text()
            for qn in (2, 4):  # the last one has "Turn in" under it
                to(qn)
                header.get_by_text("Not saved yet").wait_for()
                assert saved_boxes(3) == {}, "the save was not blocked"
                assert save.count() == 1 and save.is_visible() and save.is_enabled(), "no way to save it on question %d" % qn
                assert overflow(page) <= 0, "%s: the warning makes question %d too wide" % (size, qn)
            page.unroute("**/autosave.php*")
            save.click()
            save.wait_for(state="detached")
            wait_until(page, lambda: saved_boxes(3).get("qn0") == "5", "the button did not save the answer")
            assert "Not saved yet" not in header.inner_text(), header.inner_text()

            # nothing is turned in, or left for the list, while an answer is on its way
            page.goto("about:blank")
            start(page, 4)
            held = []
            page.route("**/scorequestion.php*", lambda route: held.append(route))
            page.locator("#qn0").fill("16")
            answer_button(page).click()
            wait_until(page, lambda: held, "the answer did not go out")
            page.locator("#assess-header .assess-header-tools button").last.click()
            item = page.get_by_role("menuitem").filter(has_text="See all questions")
            assert item.get_attribute("aria-disabled") == "true", "the menu works while an answer is being checked"
            item.dispatch_event("click")
            assert page.url.endswith("/skip/1"), "a disabled menu item did something: " + page.url
            held[0].continue_()
            page.locator(".scoreresult").wait_for()
            assert item.get_attribute("aria-disabled") is None, "the menu item stays off"
            context.close()
    finally:
        restore()


def answer_button(page):
    return page.get_by_role("button", name=re.compile("^(Check answer|Try again)"))


def said(page):
    return page.locator(".answer-note").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")


def saved_boxes(aid=4, uid=4, qn=0):
    """The boxes of a question, the first unless told otherwise, as the server last saved them in the background."""
    saves = (record(aid, uid)[2] or {}).get("autosaves") or {}
    saves = dict(enumerate(saves)) if isinstance(saves, list) else {int(key): save for key, save in saves.items()}
    return (saves.get(qn) or {}).get("post") or {}


def wait_until(page, ready, message):
    for _ in range(80):
        if ready():
            return
        page.wait_for_timeout(100)
    raise AssertionError(message)


def check_saved_answer_kept_on_leaving(browser):
    """Leaving the question while a save waits never empties the answer the server already has."""
    try:
        for still_out in (False, True):  # whether an earlier save is on its way too
            restore()
            context, page = open_page(browser, "laptop", "jprice")
            start(page, 4)
            box, held = page.locator("#qn0"), []

            def answer(value):
                box.fill(value)
                box.press("Tab")
            answer("5")
            wait_until(page, lambda: saved_boxes().get("qn0") == "5", "the first answer was not saved")
            if still_out:
                page.route("**/autosave.php*", lambda route: route.continue_() if held else held.append(route))
                answer("6")
                wait_until(page, lambda: held, "the second save did not start")
            answer("7")
            page.evaluate("location.hash = '#/'")  # the start screen, as the browser's Back does
            box.wait_for(state="detached")
            if still_out:
                held[0].continue_()
            page.wait_for_timeout(5000)  # time for the save that was waiting
            assert saved_boxes().get("qn0"), "leaving emptied the saved answer: %s" % saved_boxes()
            start(page, 4)
            assert box.input_value() != "", "the answer is not there on coming back"
            context.close()
    finally:
        restore()


def check_old_tab_keeps_newer_answers(browser):
    """A tab opened earlier, still blank, never wipes what the student answered elsewhere since."""
    try:
        restore()
        database(TWO_PARTS)
        context, old = open_page(browser, "laptop", "jprice")
        start(old, 4)
        old.locator("#qn1001").wait_for()
        new = context.new_page()
        start(new, 4)
        for name, value in (("qn1000", "3"), ("qn1001", "9")):
            new.locator("#" + name).fill(value)
            new.locator("#" + name).press("Tab")
        wait_until(new, lambda: saved_boxes() == {"qn1000": "3", "qn1001": "9"}, "the other tab did not save")
        assert old.locator("#qn1001").input_value() == ""
        old.locator("#qn1000").fill("16")
        answer_button(old).click()
        wait_until(old, lambda: tries()[:1] == [1], "the first part was not checked")
        old.wait_for_timeout(6000)  # time for the older tab to save what it shows
        assert saved_boxes().get("qn1001") == "9", "the older tab wiped the other part: %s" % saved_boxes()
        context.close()
    finally:
        restore()


MULTI_CREDIT = "UPDATE imas_questionset SET qtype='multans', control='$questions = array(\"4\",\"6\",\"7\");\n" \
    "$answers = \"0,1\";\n$noshuffle = \"all\";', qtext='Which numbers are even?' WHERE id=11"


def check_partial_edit(browser):
    """Partial credit belongs to the earlier selection, including after the new selection is restored."""
    try:
        restore()
        database(MULTI_CREDIT)
        context, page = open_page(browser, "phone", "jprice")

        def visit():
            go(page, "/assess2/?cid=1&aid=4")
            page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)")).first.click()
            page.locator("#questionwrap0 input[type=checkbox]").first.wait_for(state="attached")

        visit()
        page.locator("#questionwrap0 label", has_text="4").click()
        answer_button(page).click()
        partial = page.locator(".scoreresult:visible", has_text="Partially correct")
        partial.wait_for()
        score = record(4, 4)[0]
        assert 0 < score < 10 and tries() == [1]
        page.locator("#questionwrap0 label", has_text="6").click()
        partial.wait_for(state="hidden")
        wait_until(page, lambda: bool(saved_boxes()), "the changed selection was not saved")
        visit()
        assert page.locator("#questionwrap0 input[type=checkbox]:checked").count() == 2
        assert not page.locator(".scoreresult:visible").count()
        assert answer_button(page).is_enabled() and record(4, 4)[0] == score and tries() == [1]
        answer_button(page).click()
        page.locator(".scoreresult:visible", has_text="Correct").wait_for()
        assert tries() == [2] and record(4, 4)[0] == 10
        context.close()
    finally:
        restore()


def check_math_keypad(browser):
    """What the math keypad of a phone types is noticed like any typing."""
    try:
        restore()
        database("UPDATE imas_questionset SET qtype='calculated' WHERE id=11")
        context, page = open_page(browser, "phone", "jprice")
        sent = []
        page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
        go(page, "/assess2/?cid=1&aid=4")
        page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)")).first.click()
        box = page.locator("#mqinput-qn0")

        def keys(text):
            for sign in text:
                page.locator("#mqeditor .mqed-btn:visible").filter(
                    has_text=re.compile(r"^\s*%s\s*$" % re.escape(sign))).first.tap()
        box.tap()
        page.locator("#mqeditor").wait_for()
        page.wait_for_timeout(400)
        keys("4+")
        answer_button(page).tap()
        page.locator(".answer-note", has_text="No try was used").wait_for()
        page.wait_for_timeout(1200)
        assert not sent and "No try was used" in said(page), (sent, said(page))
        answer_button(page).tap()  # the second press sends it
        page.locator(".scoreresult").wait_for()
        assert len(sent) == 1 and tries() == [1], (sent, tries())
        assert "secondary" not in answer_button(page).get_attribute("class"), "no button stands out after a wrong answer"

        box.tap()
        page.locator("#mqeditor").wait_for()
        page.wait_for_timeout(400)
        page.locator("#mqeditor .mqed-btn:visible").filter(has_text="⌫").first.tap()
        keys("4")
        page.wait_for_timeout(200)
        assert page.locator(".scoreresult").count() == 0, "a new answer still reads as wrong"
        assert "secondary" not in answer_button(page).get_attribute("class"), "the button does not wake up for the keypad"
        context.close()
    finally:
        restore()


def check_math_edit(browser):
    """Keypad and keyboard edits must not leave a Correct verdict next to a different formula."""
    try:
        for qtype, size in (("calculated", "phone"), ("numfunc", "laptop")):
            restore()
            database("UPDATE imas_questionset SET qtype='%s' WHERE id=11" % qtype)
            context, page = open_page(browser, size, "jprice")
            go(page, "/assess2/?cid=1&aid=4")
            page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)")).first.click()
            math = page.locator("#mqinput-qn0")

            def key(char):
                if size == "phone":
                    page.locator("#mqeditor .mqed-btn:visible").filter(
                        has_text=re.compile(r"^\s*%s\s*$" % re.escape(char))).first.tap()
                else:
                    page.keyboard.press("Backspace" if char == "⌫" else char)

            def focus():
                if size == "phone":
                    math.tap()
                    page.locator("#mqeditor").wait_for()
                    page.wait_for_timeout(400)
                else:
                    math.click()

            focus()
            key("4")
            if size == "laptop":
                page.locator("#mqeditor").wait_for()
                for width in (500, 600, 719, 720, 768, 1280):
                    page.set_viewport_size({"width": width, "height": 800})
                    assert answer_button(page).evaluate("""e => {
                        const r = e.getBoundingClientRect();
                        return [r.left + 4, r.right - 4].every(x => e.contains(document.elementFromPoint(x, r.top + r.height / 2)));
                    }"""), (width, "the keypad covers Check answer")
                    assert overflow(page) <= 0, width
            answer_button(page).click()
            result = page.locator(".scoreresult", has_text="Correct")
            result.wait_for()
            assert answer_button(page).count() == 0
            focus()
            key("6")
            answer_button(page).wait_for()
            assert not result.count() and page.locator("#qn0").input_value() != "4"
            assert "2 tries left" in plain(page.locator(".submitbtnwrap:visible"))
            key("⌫")
            result.wait_for()
            assert page.locator("#qn0").input_value() == "4" and not answer_button(page).count()
            assert tries() == [1]
            context.close()
    finally:
        restore()


def check_hint_and_answered_count(browser):
    """The hint of a rounded number ends in one full stop, and a quiz with tries to spare counts what is answered."""
    try:
        database("UPDATE imas_questionset SET control=CONCAT(control, CHAR(10), '$reqdecimals = 2;') WHERE id=11")
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        assert "decimal places." in said(page) and ".." not in said(page), said(page)
        page.goto("about:blank")

        database("UPDATE imas_questions SET attempts=3 WHERE assessmentid=3")
        start(page, 3)
        page.locator("#qn0").fill("3")
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        page.goto(re.sub("#.*", "#/skip/4", page.url))
        foot = page.locator(".turn-in-bar [role=status]", has_text="answered. Not turned in yet.")

        def count():
            foot.wait_for()
            return foot.inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")
        assert count().startswith("1 of 4 answered"), count()
        page.reload()
        start(page, 3)
        page.goto(re.sub("#.*", "#/skip/4", page.url))
        assert count().startswith("1 of 4 answered"), count()
        context.close()
    finally:
        restore()


def check_player_fits(browser):
    """At every width the player stays inside the screen, its menu too, and the choices are easy to hit."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        for aid in (4, 3):
            start(page, aid)
            for width in (320, 360, 375, 390, 481, 768, 1280, 1440):
                page.set_viewport_size({"width": width, "height": 844})
                page.wait_for_timeout(120)
                where = "assignment %d at %d px" % (aid, width)
                assert overflow(page) <= 0, where + " is wider than the screen"
                page.locator("#assess-header .assess-header-tools button").last.click()
                menu = page.locator("#assess-header .dropdown-pane:visible, #assess-header .dropdown-menu:visible, "
                                    "#assess-header [role=menu]:visible").first.bounding_box()
                assert menu["x"] >= 0 and menu["x"] + menu["width"] <= width, "%s: the menu leaves the screen %s" % (where, menu)
                assert overflow(page) <= 0, where + " is too wide with the menu open"
                page.keyboard.press("Escape")
                if width <= 480:
                    head = page.locator("#assess-header").bounding_box()
                    assert head["height"] <= 60, "%s: the line above the question is %d px tall" % (where, head["height"])
        page.set_viewport_size({"width": 390, "height": 844})
        page.click("a.qstep[href$='/skip/4']")
        choices = page.locator(".question:visible ul.nomark > li > label")
        choices.first.wait_for()
        for box in [choice.bounding_box() for choice in choices.all()]:
            assert box["height"] >= 44 and box["width"] >= 300, "a choice is a small target: %s" % box
        choices.nth(1).click(position={"x": 290, "y": 12})
        assert page.locator(".question:visible ul.nomark input:checked").count() == 1, "the end of the row picks nothing"
        context.close()
    finally:
        restore()


def check_phone_layout(browser):
    """On a phone: no stray column header on grades, question cards without cell fills, and the add button follows."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        go(page, "/course/gradebook.php?cid=1")
        page.locator("#myTable tbody th").first.wait_for()
        assert not page.locator("#myTable thead").inner_text().strip(), "stray column header"
        comments = page.get_by_role("link", name="Read feedback")  # on its row; there is no second list of them
        box = comments.bounding_box()
        assert box and box["height"] >= 32, "the comments are not a link of their own: %s" % box
        assert page.locator("#myTable tbody tr").count() >= 3, "a student's grades are missing"
        practice = page.get_by_role("link", name="Practice Explain your reasoning")
        assert "aid=2" in practice.get_attribute("href"), "missing work does not lead to its practice"
        assert page.get_by_text("Practice doesn’t change your grade.", exact=True).is_visible(), \
            "nothing says that practice does not count"
        ask = page.get_by_role("link", name="Ask for more time")
        assert ask.count() == 1 and "add=new" in ask.get_attribute("href"), "missing work offers nothing to do about it"
        assert overflow(page) <= 0
        context.close()

        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/listusers.php?cid=1")
        actions = page.locator("#myTable tbody tr").first.locator(".stem-roster-row-actions > summary")
        box = actions.bounding_box()
        assert box and box["x"] + box["width"] <= 390, "a student's actions are off the screen: %s" % box

        go(page, "/course/addquestions2.php?cid=1&aid=3")
        page.locator(".questions-in-assessment tbody tr").first.wait_for()
        drawn = page.evaluate("""[...document.querySelectorAll('.questions-in-assessment tbody td')].filter(cell => {
            const style = getComputedStyle(cell);
            return cell.offsetParent && (style.backgroundColor !== 'rgba(0, 0, 0, 0)'
                || parseFloat(style.borderBottomWidth) > 0);
        }).length""")
        assert drawn == 0, "%d cells still paint a fill or a line inside their card" % drawn
        for state in ("highlight", "textsegmentrow"):
            fills = page.locator(".questions-in-assessment tbody tr").first.evaluate("""(row, state) => {
                const before = getComputedStyle(row).backgroundColor;
                row.classList.add(state);
                const after = getComputedStyle(row).backgroundColor;
                row.classList.remove(state);
                return [before, after];
            }""", state)
            assert fills[0] != fills[1], "a %s card looks like any other: %s" % (state, fills)
        context.close()

        context, page = open_page(browser, "phone", "nalvarez")
        library_chosen(page)
        page.locator("#selq tbody input[type=checkbox]").last.check()
        page.wait_for_timeout(500)
        add = page.get_by_role("button", name="Add 1 question")
        for row in (page.locator("#selq tbody tr:not(.stem-group)").first, page.locator("#selq tbody input[type=checkbox]").last):
            row.scroll_into_view_if_needed()
            box = add.bounding_box()
            assert 0 <= box["y"] and box["y"] + box["height"] <= 844, "the add button does not stay on the screen: %s" % box
        assert add.evaluate("""b => { const r = b.getBoundingClientRect();
            return b.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)); }"""), "covered"
        rest = page.get_by_role("button", name="Preview selected")
        assert not rest.is_visible(), "the other actions still cover the list"
        page.get_by_role("button", name="More for the selected questions").click()
        menu = page.locator("#addbar .splitbtn .dropdown-menu").bounding_box()
        assert menu["x"] >= 0 and menu["x"] + menu["width"] <= 390 and menu["y"] >= 0 and menu["y"] + menu["height"] <= 844, menu
        assert rest.is_visible(), "the other actions are nowhere"
        page.keyboard.press("Escape")
        add.click()
        page.get_by_text("Questions added.").wait_for()
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_assignment_settings(browser):
    """A due date is changed from the first screen of the settings, and the save button comes to the teacher."""
    try:
        for later, size in enumerate(SIZES):  # a date of its own each time: the bar is there only for a change
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addassessment.php?cid=1&id=3")
            due = page.locator("input[name=edate]")
            due.wait_for()
            bar = page.locator("#addform .stem-save-bar")
            rest = lambda: "No changes yet" in bar.inner_text() and not bar.get_by_role("button", name="Undo").is_visible()
            changed = "document.querySelector('#addform .stem-save-said').textContent === 'Changes not saved'"
            assert bar.is_visible() and rest(), "the save bar does not say that nothing has changed: " + bar.inner_text()
            page.get_by_label("Only me").check()
            hide = bar.get_by_role("button", name="Save and hide", exact=True)
            hide.wait_for()
            assert overflow(page) <= 0 and "stops anyone still working" in page.locator("#stem-hiding").inner_text()
            page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first.click()
            warning = page.get_by_role("dialog")
            assert "stops anyone still working" in warning.inner_text() and warning.get_by_role("button", name="Save and hide").is_visible()
            warning.get_by_role("button", name="Keep editing").click()
            page.get_by_label("Students, on these dates").check()
            bar.get_by_role("button", name="Save", exact=True).wait_for()
            assert rest() and page.locator("#stem-hiding").count() == 0
            assert not page.get_by_text("Copy options from").is_visible(), "rare options are on the first screen"
            assert due.is_visible() and overflow(page) <= 0, size
            more = page.locator(".stem-assessment-rest > summary")
            more.click()
            below = page.locator(".stem-assessment-rest fieldset").first.bounding_box()
            assert below["y"] >= more.bounding_box()["y"] + more.bounding_box()["height"] - 1, \
                "%s: the other options sit beside their heading" % size
            more.click()
            page.locator("iframe.tox-edit-area__iframe, .mce-edit-area iframe").first.content_frame \
                .locator("body").press_sequentially("x")
            page.wait_for_function(changed)  # typing in the editor counts too
            page.on("dialog", lambda dialog: dialog.accept())  # the browser's own question, on the way to the address
            go(page, "/course/addassessment.php?cid=1&id=3")
            due.wait_for()
            was = due.input_value()
            due.fill((date.today() + timedelta(days=20)).isoformat())
            due.press("Tab")
            page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first.click()
            page.get_by_role("dialog").get_by_role("button", name="Keep editing").click()
            bar.get_by_role("button", name="Undo").click()
            page.wait_for_function("was => document.querySelector('input[name=edate]').value === was", arg=was)
            page.wait_for_load_state("networkidle")
            assert rest(), "%s: undone, yet it still asks to be saved" % size
            wanted = date.today() + timedelta(days=9 + later)
            due.fill(wanted.isoformat())
            due.press("Tab")
            box = page.get_by_role("button", name="Save", exact=True).bounding_box()
            assert box["y"] + box["height"] <= SIZES[size][1], "%s: save is off the screen %s" % (size, box)
            page.get_by_role("button", name="Save", exact=True).click()
            page.wait_for_load_state("networkidle")
            go(page, "/course/addassessment.php?cid=1&id=3")
            assert page.locator("input[name=edate]").input_value() == wanted.isoformat(), "not saved"
            # a date picked from the little calendar counts as a change too
            database("UPDATE imas_assessments SET allowlate=11,LPcutoff=UNIX_TIMESTAMP()+1728000 WHERE id=3")
            go(page, "/course/addassessment.php?cid=1&id=3")
            due.wait_for()
            page.wait_for_load_state("networkidle")
            page.locator("details:has(input[name=lpdate])").evaluate_all("all => all.forEach(d => d.open = true)")
            limit = page.locator("input[name=lpdate]")
            was = limit.input_value()
            assert rest(), bar.inner_text()
            page.locator("button:has(img[alt=Calendar])").click()
            calendar = page.locator("#datepicker").bounding_box()
            assert calendar["x"] >= 0 and calendar["x"] + calendar["width"] <= SIZES[size][0], "%s: calendar %s" % (size, calendar)
            page.locator("#datepicker .dpTR td[onclick]").first.click()
            page.wait_for_function(changed)
            assert limit.input_value() != was, was
            context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


# The shared frame and the older pages: what every one of them has to keep.
FRAME_PAGES = {
    "rrivera": """/index.php
/course/course.php?cid=1
/course/listusers.php?cid=1
/course/gradebook.php?cid=1
/course/gradebook.php?cid=1&stu=6
/course/isolateassessgrade.php?cid=1&aid=1
/course/gb-itemanalysis2.php?cid=1&aid=1
/course/report-ungraded.php?cid=1
/course/addstudents.php?cid=1
/course/addassessment2.php?block=0&cid=1
/course/addassessment2.php?cid=1&id=4
/course/addquestions2.php?cid=1&aid=4
/course/listusers.php?cid=1&massexception=1&uid=6&late=2
/course/listusers.php?cid=1&chgstuinfo=true&uid=6
/course/listusers.php?cid=1&assigncode=1
/course/viewloginlog.php?cid=1&uid=6
/course/viewactionlog.php?cid=1&uid=6
/course/logingrid.php?cid=1
/course/latepasses.php?cid=1
/course/managetutors.php?cid=1
/course/managestugrps.php?cid=1
/course/enrollfromothercourse.php?cid=1
/course/exception.php?cid=1&aid=3&uid=6
/course/coursereports.php?cid=1
/course/coursemap.php?cid=1
/course/addgrades.php?cid=1&gbitem=new&grades=all
/course/chgoffline.php?cid=1
/course/gbcomments.php?cid=1&stu=0
/course/gb-export.php?cid=1&export=true
/course/masschgdates.php?cid=1
/course/chgassessments2.php?cid=1
/course/modquestion2.php?id=7&aid=3&cid=1&loc=1&from=addq2
/course/addblock.php?block=0&tb=b&cid=1
/course/addinlinetext.php?block=0&tb=b&cid=1
/course/addlinkedtext.php?block=0&tb=b&cid=1
/course/addforum.php?block=0&tb=b&cid=1
/course/addwiki.php?block=0&tb=b&cid=1
/course/copyitems.php?cid=1
/course/printlayoutword.php?cid=1&aid=3&from=addq2
/course/showcalendar.php?cid=1
/msgs/msglist.php?cid=1
/msgs/msglist.php?cid=1&add=new&to=6
/forums/forums.php?cid=1
/forms.php?action=chguserinfo
/forms.php?action=chgpwd
/admin/addcourse.php
/admin/forms.php?action=modify&id=1&cid=1
/help.php?section=usingimas""",
    "jprice": """/index.php
/course/course.php?cid=1
/course/gradebook.php?cid=1
/course/showcalendar.php?cid=1
/msgs/msglist.php?cid=1
/forms.php?action=chguserinfo
/forms.php?action=chgpwd
/help.php?section=usingimas""",
}
CONFIRM_PAGES = {  # address: how many students' work the page has to name
    "/course/deleteassessment.php?id=5&block=0&cid=1&remove=ask": None,
    "/course/deleteassessment.php?id=3&block=0&cid=1&remove=ask": 3,
    "/course/addquestions2.php?cid=1&aid=3&clearattempts=ask": 3,
}
FRAME_LOOK = r"""() => {
    const shown = e => e.checkVisibility({visibilityProperty: true, opacityProperty: true}) && !e.closest(".sr-only") &&
        e.getBoundingClientRect().width > 1 && e.getBoundingClientRect().height > 1;
    const words = e => (e.innerText || e.value || "").trim().replace(/\s+/g, " ");
    const lines = [], own = e => [...e.childNodes].filter(n => n.nodeType === 3 && n.textContent.trim());
    const bar = document.querySelector(".stem-workspace-bar"), foot = bar ? bar.getBoundingClientRect().bottom : null;
    for (const node of document.querySelectorAll(".midwrapper *")) {
        if (!shown(node) || node.closest(".question, .tox, mjx-container")) continue;
        for (const text of own(node)) {
            if (parseFloat(getComputedStyle(node).fontSize) === 0) continue;
            const at = document.createRange(); at.selectNodeContents(text);
            const box = at.getBoundingClientRect();
            if (box.height > 1) lines.push([box.top, parseFloat(getComputedStyle(node).fontSize), text.textContent.trim().slice(0, 40)]);
        }
    }
    const first = lines.length ? lines.reduce((a, b) => b[0] < a[0] ? b : a) : null;
    const crumb = document.querySelector(".breadcrumb"), up = crumb && [...crumb.querySelectorAll("a")].filter(shown).pop();
    const lit = document.querySelector("#navlist [aria-current]");
    const reach = [];
    for (const e of document.querySelectorAll("a[href], button, input, select, textarea, summary, [role=button]")) {
        if (!shown(e) || e.disabled || e.type === "hidden" || e.closest(".question, .tox, [role=application], .sr-only")) continue;
        e.scrollIntoView({block: "center"});
        const box = e.getClientRects()[0], x = (Math.max(box.left, 0) + Math.min(box.right, innerWidth)) / 2, y = (box.top + box.bottom) / 2;
        const on = (dx, dy) => {
            const hit = document.elementFromPoint(x + dx, y + dy), label = hit && hit.closest("label");
            return !!hit && (hit === e || e.contains(hit) || !!(label && label.control === e));
        };
        let tall = 0, wide = 0;
        for (let d = 0; d <= 22 && on(0, -d); d++) tall++;
        for (let d = 1; d <= 22 && on(0, d); d++) tall++;
        for (let d = 0; d <= 22 && on(-d, 0); d++) wide++;
        for (let d = 1; d <= 22 && on(d, 0); d++) wide++;
        if (tall && (tall < 38 || wide < 38)) reach.push([words(e).slice(0, 30) || e.name, wide, tall]);
    }
    scrollTo(0, 0);
    const look = e => { const s = getComputedStyle(e); return [s.color, s.textDecorationLine, s.borderTopWidth].join(" "); };
    return {
        first: first && [first[0] - foot, first[2]], crumb: crumb !== null && !!up && shown(up),
        titles: [...document.querySelectorAll("h1")].filter(shown).map(h => [words(h), h.getBoundingClientRect().top - foot, getComputedStyle(h).fontSize]),
        small: lines.filter(line => line[1] < 14), lit: lit && words(lit), up: up && words(up), header: bar !== null,
        said: [...document.querySelectorAll("h1, .breadcrumb, .midwrapper :is(button, a, label, summary, th, legend, input[type=submit], input[type=button])")]
            .filter(e => e.checkVisibility() && !e.closest(".question, .tox")).map(words).filter(Boolean),
        headline: [...document.querySelectorAll("h1, .midwrapper :is(button, a.abutton, input[type=submit])")].filter(shown).map(words),
        names: [...document.querySelectorAll(".midwrapper table:is(.gb, .gbstu, .gridded, .zebra) > tbody a[href]")].filter(shown).map(look),
        wide: document.documentElement.scrollWidth, reach,
    };
}"""
frame_seen = {}


def frame_pages(browser, size):
    """What each of those pages looks like on that screen, read once and kept for every check that asks."""
    if size not in frame_seen:
        frame_seen[size] = {}
        for user, paths in FRAME_PAGES.items():
            context, page = open_page(browser, size, user)
            tabs, paths = [page] + [context.new_page() for _ in range(5)], paths.split()
            for start_at in range(0, len(paths), len(tabs)):  # six at a time: they are only read
                group = list(zip(tabs, paths[start_at:start_at + len(tabs)]))
                for tab, path in group:
                    tab.goto(BASE + path, wait_until="commit")
                for tab, path in group:
                    tab.bring_to_front()
                    tab.wait_for_load_state("load")
                    tab.wait_for_timeout(250)
                    frame_seen[size][user + " " + path] = tab.evaluate(FRAME_LOOK)
            context.close()
    return frame_seen[size]


def check_one_word_per_thing(browser):
    """The old names (roster, course, assessment, exception ...) are gone from titles, buttons, links and labels."""
    old = re.compile(json.loads(re.search(r"^old words (.*)$", run_in_app("words_rules.php", "every score is written"), re.M).group(1)))
    names = [row[0] for row in database(ask="SELECT name FROM imas_assessments UNION SELECT name FROM imas_courses UNION "
             "SELECT CONCAT(FirstName,' ',LastName) FROM imas_users UNION SELECT FirstName FROM imas_users UNION SELECT CONCAT(LastName,', ',FirstName) FROM imas_users")]
    names = sorted(names + ["LatePasses", "LatePass", "Teacher"], key=len, reverse=True)
    wrong = []
    for where, seen in frame_pages(browser, "laptop").items():
        wrong += [(where, said) for said in seen["said"] if old.search(said)]
        for said in seen["headline"]:
            for name in names:
                said = said.replace(name, "")
            if re.search(r"\b[A-Z][a-z]+ [A-Z][a-z]+", said):
                wrong.append((where, "capitals: " + said))
    assert not wrong, wrong


def check_room_under_the_header(browser):
    """The first line stands 14 to 22 px under the header, and every title at the same height."""
    for size in ("phone", "laptop"):
        heights = {}
        for where, seen in frame_pages(browser, size).items():
            if seen["crumb"]:
                assert 13 <= seen["first"][0] <= 22, "%s %s: first line %s" % (size, where, seen["first"])
            heights[where] = seen["titles"][0][1]
        assert max(heights.values()) - min(heights.values()) <= 1, "%s: titles at different heights %s" % (size, heights)


def check_every_page_in_the_frame(browser):
    """One header, one title in one size, nothing smaller than 14 px, no page wider than the screen, the right tab lit."""
    for size in ("phone", "laptop"):
        for where, seen in frame_pages(browser, size).items():
            at = "%s %s: " % (size, where)
            assert seen["header"], at + "no header"
            assert len(seen["titles"]) == 1, at + "titles %s" % seen["titles"]
            assert seen["titles"][0][2] == ("24px" if size == "phone" else "32px"), at + "title %s" % seen["titles"]
            assert not seen["small"], at + "small text %s" % seen["small"]
            assert seen["wide"] <= SIZES[size][0], at + "%d px wide" % seen["wide"]
            for page_up, tab in (("Students", "Students"), ("Gradebook", "Gradebook")):
                if seen["up"] == page_up:
                    assert seen["lit"] == tab, at + "under %s, yet the tab lit is %s" % (seen["up"], seen["lit"])


def check_phone_reach(browser):
    """On a phone everything that can be pressed takes a finger: links, ticks and buttons of the shared pages."""
    short = {where: seen["reach"] for where, seen in frame_pages(browser, "phone").items() if seen["reach"]}
    # a link among words stands one line from the next, so its area is what the lines leave it
    allowed = {"email", "gradebook", "Home page", "Search terms"}
    short = {where: [one for one in all if one[0] not in allowed] for where, all in short.items()}
    assert not any(short.values()), {where: all for where, all in short.items() if all}


def check_names_in_tables_look_alike(browser):
    """A name in a row is blue with no line under it until it is pointed at; the account button keeps its arrow."""
    looks = set()
    for where, seen in frame_pages(browser, "laptop").items():
        looks |= {look for look in seen["names"] if where.split()[1].split("?")[0] in ("/course/listusers.php", "/course/logingrid.php", "/course/masschgdates.php")}
    assert len(looks) == 1 and " none " in looks.copy().pop(), looks
    context, page = open_page(browser, "phone", "rrivera")
    go(page, "/index.php")
    arrow = page.locator("details.stem-menu > summary").evaluate("e => getComputedStyle(e, '::after').content")
    assert arrow not in ("none", "normal", '""'), "the account button has no arrow on a phone"
    context.close()


def check_delete_says_what_goes(browser):
    """A page that deletes or clears asks by name, says whose work goes, and has one filled button and a way out."""
    for size in ("phone", "laptop"):
        context, page = open_page(browser, size, "rrivera")
        for path, students in CONFIRM_PAGES.items():
            go(page, path)
            where = "%s %s: " % (size, path)
            assert re.search(r"“.+”\?$", page.locator("h1").inner_text()), where + page.locator("h1").inner_text()
            told = page.locator(".stem-confirm").inner_text()
            assert "cannot be undone" in told, where + told
            if students is None:
                assert "No student" in told, where + told
            else:
                assert int(re.search(r"(\d+) students?’", told).group(1)) >= 1, where + told
            filled = page.locator(".midwrapper button.primary:visible")
            assert filled.count() == 1 and "stem-danger" in filled.get_attribute("class"), where + "filled buttons"
            assert page.locator(".stem-confirm").get_by_role("link", name="Cancel").is_visible(), where + "no way out"
        context.close()


def check_copy_only_on_a_press(browser):
    """Opening the copy address copies nothing; pressing Copy does, says so, links to the copy and can take it back."""
    count = "SELECT COUNT(*) FROM imas_assessments WHERE courseid=1"
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        before = database(ask=count)[0][0]
        go(page, "/course/copyoneitem.php?cid=1&copyid=5")
        assert database(ask=count)[0][0] == before, "a plain visit made a copy"
        go(page, "/course/course.php?cid=1")
        item = database(ask="SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=5")[0][0]
        with page.expect_navigation():
            page.evaluate("item => copyItem(item)", str(item))
        assert int(database(ask=count)[0][0]) == int(before) + 1, "no copy was made"
        said = page.locator(".stem-copied")
        assert "Copied" in said.inner_text() and "Graphing lines" in said.inner_text(), said.inner_text()
        page.reload()
        assert page.locator(".stem-copied").count() == 0, "it says so again on the next visit"
        context.close()
    finally:
        restore()


def held_save(page, pattern):
    """Holds back the requests of that pattern; each call of what it returns lets the oldest one go and waits for it."""
    waiting = []
    page.route(re.compile(pattern), lambda route: waiting.append(route))

    def let_go():
        for _ in range(100):
            if waiting:
                break
            page.wait_for_timeout(50)
        with page.expect_response(re.compile(pattern)):
            waiting.pop(0).continue_()
        page.wait_for_timeout(300)
    return let_go


def check_saved_means_what_was_sent(browser):
    """What is typed while a save is on its way stays "not saved" until a save of its own has stored it."""
    said = lambda page: page.locator(".stem-save-said").inner_text().strip()
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        soon = [(date.today() + timedelta(days=days)).strftime("%m/%d/%Y") for days in (31, 32, 33)]
        for path, boxes, values in (
                ("/course/masschgdates.php?cid=1", "#qform input[id^=edate]:visible", soon),
                ("/course/gradeallq2.php?stu=0&gbmode=0&cid=1&aid=1&qid=1", "#mainform input[name^=ud]:visible", ["7", "6", "5"])):
            go(page, path)
            let_go = held_save(page, "quick=true")
            field = page.locator(boxes)
            field.nth(0).fill(values[0])
            field.nth(0).press("Tab")
            page.locator("#quicksavebtn").click()
            page.wait_for_function("/Saving/.test(document.querySelector('.stem-save-said').textContent)")
            field.nth(0).click()  # a press that changes nothing leaves it at that
            page.wait_for_timeout(100)
            assert said(page).startswith("Saving"), path + ": " + said(page)
            field.nth(1).fill(values[1])
            field.nth(1).press("Tab")
            page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
            let_go()
            assert said(page) == "Changes not saved", path + ": says %r of a change it never sent" % said(page)
            page.locator("#quicksavebtn").click()  # and a press while one is on its way sends the rest after it
            field.nth(2).fill(values[2])
            field.nth(2).press("Tab")
            page.locator("#quicksavebtn").click()
            let_go()
            assert "Saved" not in said(page), path + ": " + said(page)
            let_go()
            assert SAVED.match(said(page).lstrip("✓ ")), path + ": " + said(page)
            page.unroute_all()
            go(page, path)
            kept = [field.nth(n).input_value() for n in range(3)]
            assert kept == values, "%s: %s came back as %s" % (path, values, kept)
            # a save that fails says so, and the change still counts
            page.route(re.compile("quick=true"), lambda route: route.abort())
            field.nth(0).fill(values[1])
            field.nth(0).press("Tab")
            page.locator("#quicksavebtn").click()
            page.wait_for_function("/Not saved/.test(document.querySelector('.stem-save-said').textContent)")
            field.nth(0).click()
            page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
            page.unroute_all()

        # the settings save on the way to another page: what is typed meanwhile is asked about again
        go(page, "/course/addassessment2.php?cid=1&id=3")
        name = page.locator("#name")
        name.fill("Slope and intercept quiz A")
        let_go = held_save(page, r"addassessment2\.php")
        page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first.click()
        page.get_by_role("dialog").get_by_role("button", name="Save", exact=True).click()
        page.wait_for_function("/Saving/.test(document.querySelector('.stem-save-said').textContent)")
        name.fill("Slope and intercept quiz B")
        page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
        let_go()
        page.get_by_role("dialog").get_by_role("button", name="Keep editing").click()
        assert name.input_value() == "Slope and intercept quiz B" and said(page) == "Changes not saved"
        page.unroute_all()
        assert database(ask="SELECT name FROM imas_assessments WHERE id=3")[0][0] == "Slope and intercept quiz A"
        page.locator(".stem-tabs").get_by_role("link", name="Questions", exact=True).first.click()
        page.get_by_role("dialog").get_by_role("button", name="Save", exact=True).click()
        page.wait_for_url("**/addquestions2.php**")
        assert database(ask="SELECT name FROM imas_assessments WHERE id=3")[0][0] == "Slope and intercept quiz B"

        # one student's work: its boxes wait with the save, so nothing typed can be called saved without being sent
        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=4")
        box = page.locator("input[id^=scorebox]:visible").first
        box.fill("3")
        let_go = held_save(page, r"gbsave\.php")
        page.locator(".gb-savebar button.primary").click()
        page.wait_for_function("document.querySelector('.gb-savebar button.primary').disabled")
        assert box.evaluate("e => e.closest('[inert]') !== null"), "a score can be typed while the last one is on its way"
        page.keyboard.type("9")
        let_go()
        assert box.input_value() == "3", box.input_value()
        context.close()
    finally:
        restore()


def check_picking_rows_is_no_change(browser):
    """Ticking which rows to change changes nothing yet, so the save bar stays at rest."""
    context, page = open_page(browser, "laptop", "rrivera")
    said = page.locator(".stem-save-said")
    go(page, "/course/masschgdates.php?cid=1")
    page.wait_for_timeout(200)
    page.locator("#cb0").check()
    page.locator("#swaptype").select_option(index=1)
    page.get_by_role("button", name="All", exact=True).click()
    page.wait_for_timeout(200)
    assert said.inner_text() == "No changes yet", "Change dates: " + said.inner_text()
    go(page, "/course/chgassessments2.php?cid=1")
    page.wait_for_timeout(200)
    page.locator("#alistul input").first.uncheck()
    page.get_by_role("button", name="None", exact=True).click()
    page.get_by_role("button", name="All", exact=True).click()
    page.locator("#alistul input").last.uncheck()
    page.get_by_role("button", name="Next: choose settings").click()
    page.wait_for_timeout(200)
    assert said.inner_text() == "No changes yet", "Change many: " + said.inner_text()
    context.close()


def check_copy_says_only_what_is_sure(browser):
    """The note after Copy never says students see a copy; it says "hidden" only of a hidden one, and stands beside it."""
    items = lambda *rest: "a:%d:{%s}" % (len(rest), "".join("i:%d;%s" % pair for pair in enumerate(rest)))
    folder = lambda avail, number, inside: ('a:10:{s:4:"name";s:%d:"%s";s:2:"id";i:%d;s:9:"startdate";i:0;s:7:"enddate";i:2000000000;'
        's:5:"avail";i:%d;s:2:"SH";s:2:"HO";s:6:"colors";s:0:"";s:11:"fixedheight";i:0;s:10:"grouplimit";a:0:{}s:5:"items";%s}'
        % (len("Folder %d" % number), "Folder %d" % number, number, avail, inside))
    order = items("i:5;", "i:2;", "i:3;", folder(0, 1, items("i:4;")), folder(2, 2, items()), "i:1;", "i:90;", "i:91;")
    text = ("INSERT INTO imas_inlinetext (id,courseid,title,text,startdate,enddate,fileorder,avail,outcomes) VALUES "
            "(%d,1,'%s','<p>Bring a ruler on Friday</p>',0,2000000000,'',%d,'')")
    try:
        database(text % (90, "##hidden##", 2), text % (91, "Notes for me", 0),
                 "INSERT INTO imas_items (id,courseid,itemtype,typeid) VALUES (90,1,'InlineText',90),(91,1,'InlineText',91)",
                 "UPDATE imas_courses SET blockcnt=3,itemorder='%s' WHERE id=1" % order)
        context, page = open_page(browser, "laptop", "rrivera")
        for what, name, hidden in (("1", "Linear equations practice (Copy)", False), ("4", "Inequalities homework (Copy)", False),
                                   ("90", "Bring a ruler on Friday", False), ("91", "Notes for me (Copy)", True),
                                   ("0-4", "Folder 1 (Copy)", True), ("0-6", "Folder 2 (Copy)", False)):
            go(page, "/course/course.php?cid=1")
            closed = page.locator("#blockh1[aria-expanded=false]")
            if what == "4" and closed.count():
                closed.click()  # the folder it is in stays open on the way back
                page.locator("[id='4']").wait_for()
            with page.expect_navigation():
                page.evaluate("what => copyItem(what)", what)
            page.wait_for_load_state("load")
            note = page.locator(".stem-copied")
            told = note.inner_text()
            assert "“%s”" % name in told and "##" not in page.locator(".midwrapper").inner_text(), told
            assert ("hidden from students" in told) == hidden and "can see" not in told and "can’t" not in told, told
            assert note.evaluate("(e, name) => e.nextElementSibling.innerText.includes(name)", name), what + ": the note is not beside the copy"
            box = note.bounding_box()
            assert box["y"] > 0 and box["y"] + box["height"] < SIZES["laptop"][1], what + ": the page did not come back to the copy"
        assert page.evaluate("scrollY") > 0
        student, seen = open_page(browser, "laptop", "jprice")
        go(seen, "/course/course.php?cid=1")
        assert "##" not in seen.locator("body").inner_text(), "a student reads the mark of a hidden title"
        assert "Notes for me" not in seen.locator("body").inner_text()
        go(page, "/course/deleteinlinetext.php?cid=1&id=90&block=0&remove=ask")
        assert page.locator("h1").inner_text() == "Delete “Bring a ruler on Friday”?", page.locator("h1").inner_text()
        student.close()
        context.close()
    finally:
        restore()


def check_delete_counts_only_students(browser):
    """A teacher's own try is not a student's, and is still said to go; drills, posts and a folder count the same way."""
    record = "INSERT INTO imas_assessment_records (assessmentid,userid,lti_sourcedid,scoreddata,practicedata) VALUES (4,%d,'','','')"
    drill = "INSERT INTO imas_drillassess_sessions (drillassessid,userid,curitem,seed,curscores,starttime,scorerec) VALUES (90,%d,0,1,'',0,'')"
    order = ('a:5:{i:0;i:1;i:1;i:2;i:2;i:3;i:3;i:5;i:4;a:10:{s:4:"name";s:3:"One";s:2:"id";i:1;s:9:"startdate";i:0;s:7:"enddate";i:2000000000;'
             's:5:"avail";i:2;s:2:"SH";s:2:"HO";s:6:"colors";s:0:"";s:11:"fixedheight";i:0;s:10:"grouplimit";a:0:{}s:5:"items";a:2:{i:0;i:4;i:1;i:90;}}}')
    pages = {"assignment": "/course/deleteassessment.php?id=4&block=0&cid=1&remove=ask", "clear": "/course/addquestions2.php?cid=1&aid=4&clearattempts=ask",
             "clear from settings": "/course/addassessment2.php?cid=1&id=4&clearattempts=ask",
             "drill": "/course/deletedrillassess.php?id=90&block=0&cid=1&remove=ask", "folder": "/course/deleteblock.php?cid=1&id=0-5&bid=1&remove=ask"}
    try:
        database("INSERT INTO imas_drillassess (id,name,summary,courseid,startdate,enddate,itemdescr,itemids,scoretype,showtype,n,classbests,showtostu) "
                 "VALUES (90,'Facts','',1,0,2000000000,'','','nat',0,1,'',0)", "INSERT INTO imas_items (id,courseid,itemtype,typeid) VALUES (90,1,'Drill',90)",
                 "UPDATE imas_courses SET blockcnt=2,itemorder='%s' WHERE id=1" % order)
        context, page = open_page(browser, "laptop", "rrivera")

        def told(wanted, not_wanted=()):
            for name, path in pages.items():
                go(page, path)
                words = page.locator(".stem-confirm").inner_text()
                assert re.search(wanted, words) and not any(one in words for one in not_wanted), "%s: %s" % (name, words)
        told("No student has any", ["such as a teacher"])
        database(record % 2, drill % 2)
        told("No student has any.*such as a teacher", ["1 student’s"])
        database(record % 6, drill % 7)
        for name, students in (("assignment", "1 student’s"), ("clear", "1 student’s"), ("drill", "1 student’s"), ("folder", "2 students’")):
            go(page, pages[name])
            words = page.locator(".stem-confirm").inner_text()
            assert students + " answers and scores" in words and "such as a teacher" in words, "%s: %s" % (name, words)
        database("DELETE FROM imas_assessment_records WHERE assessmentid=4", "DELETE FROM imas_drillassess_sessions")
        told("No student has any", ["such as a teacher", "goes too:"])
        context.close()
    finally:
        restore()


def check_prerequisites_fit_a_small_phone(browser):
    """"Change what must be done first" is no wider than a 360 px phone, with a prerequisite open too."""
    context, page = open_page(browser, "phone", "rrivera")
    page.set_viewport_size({"width": 360, "height": 780})
    go(page, "/course/masschgprereqs.php?cid=1")
    assert overflow(page) <= 0, "%d px too wide" % overflow(page)
    page.locator("#reqscoreshowtype0").select_option("after")
    page.wait_for_timeout(100)
    assert overflow(page) <= 0, "%d px too wide with a prerequisite open" % overflow(page)
    context.close()


def check_save_state_from_the_start(browser):
    """A page with boxes to fill says from the start that nothing is unsaved, then that something is, then not again."""
    context, page = open_page(browser, "laptop", "rrivera")
    for path, box in (("/forms.php?action=chguserinfo", "input[name=firstname]"), ("/admin/forms.php?action=modify&id=1&cid=1", "input[name=coursename]"),
                      ("/course/gbsettings.php?cid=1", "input[type=text]"), ("/course/masschgdates.php?cid=1", "#qform input[id^=edate]")):
        go(page, path)
        bar, field = page.locator(".stem-save-bar"), page.locator(box).locator("visible=true").first
        assert bar.locator(".stem-save-said").inner_text() == "No changes yet", path
        page.wait_for_timeout(200)
        was = field.input_value()
        field.fill(was + "1")
        page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'Changes not saved'")
        assert "stem-at-rest" not in bar.locator(".primary").get_attribute("class"), path + ": the button still looks at rest"
        field.fill(was)
        page.wait_for_function("document.querySelector('.stem-save-said').textContent === 'No changes yet'")
    context.close()


def check_dates_say_saved(browser):
    """Change dates saves on the page, says so, and what it saved is there on the next visit."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/masschgdates.php?cid=1")
        field = page.locator("#qform input[id^=edate]:visible").last
        wanted = (date.today() + timedelta(days=30)).strftime("%m/%d/%Y")
        field.fill(wanted)
        field.press("Tab")
        page.locator("#quicksavebtn").click()
        page.wait_for_function("/Saved/.test(document.querySelector('.stem-save-said').textContent)")
        go(page, "/course/masschgdates.php?cid=1")
        assert page.locator("#qform input[id^=edate]:visible").last.input_value() == wanted, "not saved"
        context.close()
    finally:
        restore()


def check_more_time_is_one_date(browser):
    """Giving more time shows one date and Save, the rest folded; saving it moves that student's due date."""
    try:
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/listusers.php?cid=1&massexception=1&uid=6&late=2")
        assert page.locator("h1:visible").all_inner_texts() == ["Give more time"]
        assert page.locator(".midwrapper .dateinput:visible").count() == 1, "more than the new due date is open"
        assert page.locator("details.stem-more-options").first.get_attribute("open") is None
        wanted = (date.today() + timedelta(days=12)).strftime("%m/%d/%Y")
        page.locator(".midwrapper .dateinput:visible").fill(wanted)
        page.get_by_role("button", name="Save", exact=True).click()
        page.wait_for_load_state("networkidle")
        ends = database(ask="SELECT enddate FROM imas_exceptions WHERE userid=6 ORDER BY enddate DESC LIMIT 1")
        assert ends and datetime.fromtimestamp(int(ends[0][0]), ZoneInfo("America/Los_Angeles")).strftime("%m/%d/%Y") == wanted, ends
        context.close()
    finally:
        restore()


def check_one_filled_button(browser):
    """A page a job passes through has one filled button, or a save bar that says nothing waits."""
    context, page = open_page(browser, "laptop", "rrivera")
    for path in ("/admin/addcourse.php", "/course/chgassessments2.php?cid=1", "/course/gb-export.php?cid=1&export=true",
                 "/course/modquestion2.php?id=7&aid=3&cid=1&loc=1&from=addq2", "/course/addinlinetext.php?block=0&tb=b&cid=1",
                 "/course/addblock.php?block=0&tb=b&cid=1", "/course/copyitems.php?cid=1", "/course/printlayoutword.php?cid=1&aid=3&from=addq2",
                 "/course/gradebook.php?cid=1", "/course/isolateassessgrade.php?cid=1&aid=2"):
        go(page, path)
        filled = page.evaluate("""() => [...document.querySelectorAll(".midwrapper :is(button, a, input)")].filter(e => {
            const [r, g, b, a] = getComputedStyle(e).backgroundColor.match(/[\\d.]+/g).map(Number);
            return e.checkVisibility() && e.getBoundingClientRect().height > 20 && a !== 0 && r < 90 && g < 110 && b < 150;
        }).map(e => e.innerText || e.value)""")
        assert len(filled) == 1, "%s: %s" % (path, filled)
    context.close()


def check_wait_says_what_is_true(browser):
    """While an answer is checked nothing is said of tries that may be gone, and once the wait is long the way on is
    named for what it does. Nothing under a finger moves for it."""
    try:
        for size, student in (("phone", "jprice"), ("laptop", "mchen")):
            context, page = open_page(browser, size, student)
            start(page, 4)
            row, skip = page.locator(".submitbtnwrap:visible"), page.get_by_role("link", name=WAY_ON)
            main = page.locator(".stem-check:visible")
            page.locator("#qn0").fill("16")
            page.locator("#qn0").press("Tab")
            page.locator(".answer-note", has_text="Progress saved").wait_for()
            assert skip.inner_text() == "Skip for now", skip.inner_text()
            before = skip.bounding_box(), main.bounding_box()
            held = send_and_hold(page)
            assert "tries left" not in row.inner_text() and "uses 1 try" not in row.inner_text(), row.inner_text()
            slow_line(page).wait_for()
            assert skip.inner_text() == "Next question" and skip.is_enabled(), skip.inner_text()
            assert "tries left" not in page.locator(".skip-question-card").inner_text(), row.inner_text()
            after = skip.bounding_box(), main.bounding_box()
            assert all(abs(a[at] - b[at]) <= 1 for a, b in zip(before, after) for at in "xy"), "%s: moved %s %s" % (size, before, after)
            held[0].continue_()
            page.locator(".scoreresult:visible", has_text=re.compile("2.? tries left")).wait_for()
            assert skip.inner_text() == "Skip for now", skip.inner_text()
            page.locator("#qn0").fill("15")  # a second answer: what the first left is not said while it is out
            page.unroute("**/scorequestion.php*")
            page.route("**/scorequestion.php*", lambda route: None)
            answer_button(page).click()
            page.get_by_role("button", name="Checking...").wait_for()
            assert "tries left" not in page.locator(".skip-question-card").inner_text(), row.inner_text()
            context.close()

        # a question of two parts keeps its result line while the next try is out, without its count of tries
        database(TWO_PARTS)
        context, page = open_page(browser, "phone", "dbrooks")
        start(page, 4)
        for box, value in (("#qn1000", "4"), ("#qn1001", "9")):
            page.locator(box).fill(value)
        answer_button(page).click()
        page.locator(".scoreresult:visible", has_text="tries left").wait_for()
        page.locator("#qn1001").fill("8")
        page.route("**/scorequestion.php*", lambda route: None)
        answer_button(page).click()
        page.get_by_role("button", name="Checking...").wait_for()
        assert "tries left" not in page.locator(".skip-question-card").inner_text(), page.locator(".skip-question-card").inner_text()
        context.close()

        # nor while a quiz whose questions have tries is turned in
        database("UPDATE imas_questions SET attempts=3 WHERE assessmentid=3",
                 "UPDATE imas_assessments SET showscores='during' WHERE id=3")
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 3)
        page.goto(re.sub("#.*", "#/skip/4", page.url))
        page.locator("input[name=qn3][value='1']").check()
        assert "3 tries left" in plain(page.locator(".submitbtnwrap:visible")), plain(page.locator(".submitbtnwrap:visible"))
        page.locator(".turn-in-bar").get_by_role("button", name="Turn in quiz").click()
        page.route("**/scorequestion.php*", lambda route: None)
        page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
        page.locator(".answer-note", has_text="Slow connection.").wait_for()
        assert "tries left" not in page.locator(".skip-question-card").inner_text(), page.locator(".skip-question-card").inner_text()
        context.close()
    finally:
        restore()


def check_tried_work_shows(browser):
    """An answer nobody has marked yet has a mark that is no tick, a wrong try is told in words and not on the bar, and a button that waits
    for a new answer is as grey as one that is off."""
    try:
        for size, student in (("phone", "jprice"), ("laptop", "abello")):  # neither has started either of the two
            context, page = open_page(browser, size, student)
            start(page, 4)
            bar = page.locator(".assess-progress")
            widths = "e => [...e.children].map(part => part.getBoundingClientRect().width / e.getBoundingClientRect().width)"
            assert sum(bar.evaluate(widths)) == 0, bar.evaluate(widths)
            said_before = bar.get_attribute("aria-valuenow")
            page.locator("#qn0").fill("16")
            answer_button(page).click()
            page.locator(".scoreresult", has_text="Not right yet").wait_for()
            page.wait_for_timeout(400)
            assert sum(bar.evaluate(widths)) == 0, "%s: a wrong try fills the bar %s" % (size, bar.evaluate(widths))
            assert bar.get_attribute("aria-valuenow") == said_before == "0", "a wrong answer counts as done"
            colours = bar.evaluate("e => [e, e.lastElementChild].map(one => getComputedStyle(one).backgroundColor)")
            assert colours[0] != colours[1], colours
            assert page.locator(".again-says .again-dot").bounding_box()["width"] >= 8, "the words have no dot"
            look = """e => { const s = getComputedStyle(e), off = document.createElement("button");
                off.disabled = true; off.className = "primary"; e.parentElement.append(off); const o = getComputedStyle(off);
                const all = [s, o].map(x => [x.color, x.backgroundColor, x.borderTopColor].join()); off.remove(); return all; }"""
            waits = answer_button(page).evaluate(look)
            assert waits[0] == waits[1], "%s: a button that waits looks like %s, one that is off like %s" % (size, *waits)
            assert "Change your answer" in page.locator("#" + answer_button(page).get_attribute("aria-describedby")).inner_text()
            page.locator("#qn0").fill("4")
            page.wait_for_timeout(300)
            assert len(set(answer_button(page).evaluate(look))) == 2, "it does not light up for a new answer"
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Correct").wait_for()
            page.click("a.qstep[href$='/skip/2']")
            page.locator("#qn1").fill("4")
            answer_button(page).click()
            page.locator(".scoreresult:visible", has_text="Not right yet").wait_for()
            if size == "laptop":  # done, to try again and the score all stand beside the name: the bar gives way, not the name
                assert page.locator("#assess-header h1").evaluate("e => e.scrollWidth <= e.clientWidth"), "the name is cut short"
            context.close()

            context, page = open_page(browser, size, student)
            quiz_answered(page)
            for step in page.locator(".qsteps .qstep").all():
                mark = step.locator(".qstep-mark")
                assert mark.count() == 1 and mark.bounding_box()["width"] >= 10, "an answered question has no mark"
                clear = mark.evaluate("""e => { const r = document.createRange(); r.selectNodeContents(e.previousElementSibling);
                    const a = r.getBoundingClientRect(), b = e.getBoundingClientRect(); return b.left >= a.right || b.bottom <= a.top; }""")
                assert clear, "the mark lies on the number"
            context.close()
    finally:
        restore()


def check_turn_in_once_said_once(browser):
    """The start page says once that a quiz is turned in once: in the teacher's words if they say it, else in its own."""
    once = re.compile(r"\bturn it in once\.")
    try:
        context, page = open_page(browser, "laptop", "jprice")
        for told, own in ((None, False), ("<p>Good luck.</p>", True), ("<p>You can turn it in only once</p>", False),
                          ("<p>Turn it in once you have checked it.</p>", True)):
            if told is not None:
                database("UPDATE imas_assessments SET summary='%s' WHERE id=3" % told)
            go(page, "/assess2/?cid=1&aid=3")
            page.reload()
            page.get_by_role("button", name="Start quiz").wait_for()
            assert bool(once.search(page.locator(".settings-list").first.inner_text())) == own, (told, page.locator(".launch-start").inner_text())
            assert len(once.findall(page.locator(".launch-start").inner_text())) <= 1, told
            assert "when you turn it in." in page.locator(".settings-list").first.inner_text()
        for setting in ("UPDATE imas_assessments SET showwork=2 WHERE id=3",
                        "UPDATE imas_questions SET showwork=2 WHERE assessmentid=3 ORDER BY id LIMIT 1"):
            database(setting)
            go(page, "/assess2/?cid=1&aid=3")
            page.get_by_role("button", name="Start quiz").wait_for()
            assert "when you turn it in." not in page.locator(".settings-list").first.inner_text(), setting
            database("UPDATE imas_assessments SET showwork=0 WHERE id=3",
                     "UPDATE imas_questions SET showwork=-1 WHERE assessmentid=3")
        database("UPDATE imas_assessments SET showscores='none' WHERE id=3")
        go(page, "/assess2/?cid=1&aid=3")
        page.get_by_role("button", name="Start quiz").wait_for()
        assert "when you turn it in." not in page.locator(".settings-list").first.inner_text()
        context.close()
    finally:
        restore()


# one question with an answer box of every kind that has small parts of its own
MANY_KINDS = r"""$anstypes = array("choices","choices","multans","calculated","draw","essay","matrix","file","number","choices","number");
$answer[10] = 5; $answerformat[10] = "nosolninf";
$questions[0] = array("One","Two"); $answer[0] = 0; $displayformat[0] = "inline";
$questions[1] = array("One","Two","Three","Four"); $answer[1] = 0; $displayformat[1] = "2column";
$questions[2] = array("One","Two"); $answers[2] = "0"; $displayformat[2] = "inline";
$answer[3] = "3/4"; $answers[4] = array("x","2,3"); $answerformat[4] = "line,dot,opendot"; $answer[5] = "a";
$answer[6] = "[(1,2),(3,4)]"; $answersize[6] = "2,2"; $answer[7] = "a"; $answer[8] = 4;
$questions[9] = array("One","Two"); $answer[9] = 0; $displayformat[9] = "select";"""
PLAYER_REACH = r"""() => {
    const shown = e => e.checkVisibility({visibilityProperty: true, opacityProperty: true}) && !e.closest(".sr-only") && e.getBoundingClientRect().width > 1;
    const short = [];
    for (const e of document.querySelectorAll("#app :is(a[href], button, input, select, textarea, [role=button], [data-drawaction], .mathquill-math-field)")) {
        if (!shown(e) || e.disabled || e.type === "hidden") continue;
        e.scrollIntoView({block: "center"});
        const label = e.labels && e.labels[0], side = e.getClientRects()[0], x = (side.left + side.right) / 2, y = (side.top + side.bottom) / 2;
        const on = (dx, dy) => { const hit = document.elementFromPoint(x + dx, y + dy);
            return !!hit && (hit === e || e.contains(hit) || !!label && (label === hit || label.contains(hit))); };
        const reach = (dx, dy) => { let n = 0; while (n < 43 && on(dx * (n + 1), dy * (n + 1))) n++; return n; };
        const wide = 1 + reach(-1, 0) + reach(1, 0), tall = 1 + reach(0, -1) + reach(0, 1);
        if (wide < 43 || tall < 43) short.push([e.tagName, e.name || e.className, (e.innerText || e.value || "").slice(0, 20), wide, tall]);
    }
    scrollTo(0, 0);
    return short;
}"""


# choices, ticks, matching and tables in every way a question can lay them out, with short and long words
SIDE_BY_SIDE = r"""$anstypes = array("choices","multans","choices","multans","choices","multans","choices","multans","matching","matching","matrix","choices");
$short = array("1/2","2/3","3/4","4/5","5/6","6/7"); $long = array("The line goes up from left to right as x grows","It is flat and never crosses the x-axis at all","No","It goes down from left to right as x grows");
$questions[0] = $short; $answer[0] = 0; $displayformat[0] = "horiz"; $questions[1] = $short; $answers[1] = "0"; $displayformat[1] = "horiz";
$questions[2] = $long; $answer[2] = 0; $displayformat[2] = "horiz"; $questions[3] = $long; $answers[3] = "0"; $displayformat[3] = "inline";
$questions[4] = $long; $answer[4] = 0; $displayformat[4] = "inline"; $questions[5] = $short; $answers[5] = "0"; $displayformat[5] = "2column";
$questions[6] = $short; $answer[6] = 0; $questions[7] = $long; $answers[7] = "0";
$questions[8] = array("1/2","2/3"); $answers[8] = array("a","b"); $questions[9] = array("1/2","2/3"); $answers[9] = array("a","b"); $displayformat[9] = "select";
$answer[10] = "[(1,2,3),(3,4,5)]"; $answersize[10] = "2,3"; $questions[11] = $short; $answer[11] = 0; $displayformat[11] = "inline";"""
# every spot of what can be pressed, that belongs to something else to press or, for a choice, to nothing
NOT_ITS_OWN = r"""() => {
    const press = "a[href], button, input, select, textarea, [role=button], [data-drawaction], .mathquill-math-field";
    const owner = hit => {  // the edge of a card in a list presses its own box, by script
        const label = hit && hit.closest("label"), card = hit && hit.closest("ul.stem-cards > li");
        return (label && label.control) || (hit && hit.closest(press)) || (card && card.querySelector("input[type=radio], input[type=checkbox]")); };
    const wrong = [];
    for (const e of document.querySelectorAll(".questionwrap :is(" + press + ")")) {
        if (e.type === "hidden" || e.disabled || e.closest(".sr-only") || !e.checkVisibility({visibilityProperty: true}) || e.getBoundingClientRect().width < 2) continue;
        const choice = /radio|checkbox/.test(e.type) && e.closest(".choice, .inline-choice, li:not(.likelines > li)"), tile = choice || e; // the row of "no solution" also holds the answer's own box
        tile.scrollIntoView({block: "center"});
        const box = tile.getBoundingClientRect(); let all = 0, own = 0; const mine = e.closest("label") && e.closest("label").control || e; const others = new Set();
        for (let x = box.left + 3; x < box.right - 2; x += 3) for (let y = box.top + 3; y < box.bottom - 2; y += 3) {
            const hit = owner(document.elementFromPoint(x, y)); all++;
            if (hit === mine) own++; else if (hit) others.add(hit.id || hit.className);
        }
        if (others.size || (choice && !choice.matches(".inline-choice") && own < .97 * all)) wrong.push([e.id || e.className, own, all, [...others].join()]);
    }
    scrollTo(0, 0);
    return wrong;
}"""
APART_FROM_ITS_WORDS = r"""() => [...document.querySelectorAll(".questionwrap [id^=qnwrap] input:is([type=radio], [type=checkbox])")].filter(e => {
    if (!e.closest("[id^=qnwrap]").matches("span")) return false;
    const words = document.createRange(); words.selectNodeContents(e.labels[0]);
    const first = words.getClientRects()[0], circle = e.getBoundingClientRect(), middle = (circle.top + circle.bottom) / 2;
    return first.left < circle.right || first.left - circle.right > 12 || middle < first.top || middle > first.bottom;
}).map(e => e.id)"""


def question_of(kinds, parts):
    database("UPDATE imas_questionset SET qtype='multipart', control='%s', qtext='%s' WHERE id=12" % (
        kinds.replace("\\", "\\\\").replace("'", "''"), "".join("<p>$answerbox[%d]</p>" % part for part in range(parts))))


def check_player_for_a_finger(browser):
    """On a phone everything to press while working takes a finger, inside a question too; the links under it stand 8 px
    apart; and the name of the assignment keeps off the header."""
    try:
        question_of(MANY_KINDS, 11)
        context, page = open_page(browser, "phone", "jprice")
        for where, aid, qn in (("start", 3, None), ("number", 4, 1), ("wrong", 4, 1), ("many kinds", 4, 2), ("choices", 3, 4)):
            if where == "start":
                go(page, "/assess2/?cid=1&aid=3")
                page.get_by_role("button", name="Start quiz").wait_for()
            else:
                if where != "wrong":
                    start(page, aid)
                    page.goto(re.sub("#.*", "#/skip/%d" % qn, page.url))
                    page.locator("#questionwrap%d:visible" % (qn - 1)).wait_for()
                    page.wait_for_timeout(1500)
                else:
                    page.locator("#qn0").fill("16")
                    answer_button(page).click()
                    page.locator(".scoreresult", has_text="Not right yet").wait_for()
                    page.wait_for_timeout(500)  # the card is drawn twice; measure the one that stays
                    skip, ask = page.get_by_role("link", name=WAY_ON).bounding_box(), page.get_by_role("link", name="Ask your teacher").bounding_box()
                    assert ask["y"] - skip["y"] - skip["height"] >= 8 and ask["height"] >= 44 <= skip["height"], (skip, ask)
                    above = skip["y"] - answer_button(page).bounding_box()["y"] - answer_button(page).bounding_box()["height"]
                    assert abs(ask["y"] - skip["y"] - skip["height"] - above) <= 1 and ask["height"] <= 46, "the links stand further apart than the first from the button: %s" % [skip, ask]
                seen = page.evaluate(FRAME_LOOK)
                assert 14 <= seen["first"][0] <= 22, "%s: the first line is %s px under the header" % (where, seen["first"])
                assert not seen["small"], "%s: small text %s" % (where, seen["small"])
            short = page.evaluate(PLAYER_REACH)
            assert not short, "%s: %s" % (where, short)
            assert not page.evaluate(NOT_ITS_OWN), "%s: a press lands on something else %s" % (where, page.evaluate(NOT_ITS_OWN))
            assert overflow(page) <= 0, where
        context.close()

        question_of(SIDE_BY_SIDE, 12)
        for size, widths in (("phone", (360, 390)), ("laptop", (1280,))):
            context, page = open_page(browser, size, "abello")
            page.set_viewport_size({"width": widths[0], "height": 844})
            start(page, 4)
            page.goto(re.sub("#.*", "#/skip/2", page.url))
            page.locator("#questionwrap1:visible .choice").first.wait_for()
            page.wait_for_timeout(1500)
            assert page.locator("#questionwrap1 .choice").count() == 16 and page.locator("#questionwrap1 .inline-choice").count() == 14
            for width in widths:
                page.set_viewport_size({"width": width, "height": 844})
                page.wait_for_timeout(200)
                wrong = page.evaluate(NOT_ITS_OWN)
                assert not wrong, "%d px: a press lands on something else %s" % (width, wrong)
                apart = page.evaluate(APART_FROM_ITS_WORDS)
                assert not apart, "%d px: a circle stands away from its words %s" % (width, apart)
                assert overflow(page) <= 0, width
                tiles = page.locator("#questionwrap1 .choice")
                for tile in tiles.all():
                    # The middle of each edge and the area inside the rounded corner
                    # must select the same choice, even on a long radio label.
                    for side in ("left", "right", "top", "bottom", "corner"):
                        tiles.evaluate_all("tiles => tiles.forEach(t => { t.querySelector('input').checked = false; })")
                        tile.scroll_into_view_if_needed()
                        box = tile.bounding_box()
                        w, h = box["width"], box["height"]
                        x, y = {"left": (1, h / 2), "right": (w - 1, h / 2), "top": (w / 2, 1),
                                "bottom": (w / 2, h - 1), "corner": (4, 4)}[side]
                        # Use the measured outer border as the origin on all four sides.
                        page.mouse.click(box["x"] + x, box["y"] + y)
                        picked = page.locator("#questionwrap1 .choice input:checked")
                        assert picked.count() == 1 and tile.locator("input").is_checked(), "%d px: missed %s of choice" % (width, side)
            context.close()

        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        back = page.locator(".assess-back")
        assert back.inner_text().strip() == "Back" and back.get_attribute("aria-label") == "Back to class", back.inner_text()
        context.close()
    finally:
        restore()


def check_closed_says_why(browser):
    """A closed assignment says what to do first in whole sentences, and why a LatePass cannot be used without saying more
    than is known: only that it was opened from grades, or that it is due when the class ends or later."""
    try:
        database("UPDATE imas_assessments SET reqscorejson='[1,90,1]', reqscoretype=1 WHERE id=4")
        said = {}
        def closed(name, aid):
            context, page = open_page(browser, "phone", "pnair")
            go(page, "/assess2/?cid=1&aid=%d" % aid)
            page.get_by_role("button", name="Back to class").wait_for()
            said[name] = re.sub(r"[\u2068\u2069]", "", page.locator(".closed-main").inner_text())
            context.close()
        closed("first", 4)
        assert "You can’t open this assignment yet. You need 90% on Linear equations practice first." in said["first"], said["first"]
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid=7",
                 "UPDATE imas_assessments SET allowlate=11, reviewdate=0, enddate=UNIX_TIMESTAMP()-3600 WHERE id=3",
                 "INSERT INTO imas_content_track (userid,courseid,type,typeid,viewtime,info) VALUES (7,1,'gbviewasid',3,UNIX_TIMESTAMP(),'')")
        closed("grades", 3)
        assert "you opened this assignment from your grades" in said["grades"] and "answers" not in said["grades"], said["grades"]
        database("UPDATE imas_courses SET enddate=UNIX_TIMESTAMP()-7200 WHERE id=1")
        closed("end", 3)
        assert "due on or after the day the class ends" in said["end"] and "has ended" not in said["end"], said["end"]
    finally:
        restore()


def check_questions_save_by_themselves(browser):
    """The Questions tab says how its own saving goes, and says "Saved" only of what was stored."""
    worth = lambda aid: [database(ask="SELECT defpoints FROM imas_assessments WHERE id=%d" % aid)[0][0]] + \
        [row[0] for row in database(ask="SELECT points FROM imas_questions WHERE assessmentid=%d ORDER BY id" % aid)]
    said = lambda page: page.locator("#submitnotice").inner_text().strip()
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        default, first = page.get_by_label("Default"), page.locator("#curqtbl input[id^='pts']").first
        first.wait_for()
        assert said(page) == "Changes save by themselves", said(page)
        before = worth(4)
        # typed and not sent: it says so, and a number typed back is no change
        default.fill("9")
        until(page, "Saves when you leave the box")
        assert worth(4) == before
        # held: it says that it is saving, and what is typed meanwhile is not called saved with it
        let_go = held_save(page, r"addquestionssave\.php")
        default.press("Tab")
        until(page, "Saving")
        first.fill("12")
        let_go()
        assert "Saved" not in said(page) and first.input_value() == "12", "says %r with a number in the box that was not sent" % said(page)
        assert worth(4)[0] == 9 and 12 not in worth(4), worth(4)
        first.press("Tab")
        let_go()
        until(page, "Saved")
        assert worth(4)[:2] == [9, 12], worth(4)
        # two changes in a row while one save is held: the second goes after it, and only then is it saved
        default.fill("8")
        default.press("Tab")
        first.fill("13")
        first.press("Tab")
        let_go()
        assert "Saved" not in said(page), "says %r before the second change was sent" % said(page)
        let_go()
        until(page, "Saved")
        assert worth(4)[:2] == [8, 13], worth(4)
        page.unroute_all()
        # no answer: it says so, offers to try again, and trying again stores it
        page.route(re.compile(r"addquestionssave\.php"), lambda route: route.abort())
        default.fill("6")
        default.press("Tab")
        until(page, "Not saved. Check your connection")
        first.click()
        page.wait_for_timeout(200)
        assert "Not saved" in said(page) and worth(4)[0] == 8, said(page)
        page.unroute_all()
        page.locator("#submitnotice").get_by_role("button", name="Try again").click()
        until(page, "Saved")
        assert worth(4)[0] == 6, worth(4)
        # an answer that is no answer, such as a page of the school's filter
        page.route(re.compile(r"addquestionssave\.php"), lambda route: route.fulfill(status=200, content_type="text/html", body="<h1>Blocked</h1>"))
        default.fill("5")
        default.press("Tab")
        until(page, "Not saved")
        assert worth(4)[0] == 6
        page.unroute_all()
        # signed out: said in words, with the way back in, and nothing is stored
        context.clear_cookies()
        page.locator("#submitnotice").get_by_role("button", name="Try again").click()
        until(page, "signed out")
        assert "✓" not in said(page) and worth(4)[0] == 6, said(page)
        context.close()
        # reading along after students have started, there is nothing here that saves by itself
        context, page = open_page(browser, "phone", "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=3")
        assert said(page) == "" and overflow(page) <= 0, said(page)
        context.close()
    finally:
        restore()


def check_adding_keeps_what_was_changed(browser):
    """Nothing typed or changed on the Questions tab is lost when questions are added or a save comes back, and "Saved" is
    only said once all of it is stored."""
    asks = re.compile(r"addquestionssave\.php")
    said = lambda page: page.locator("#submitnotice").inner_text().strip()
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    order = lambda: database(ask="SELECT itemorder FROM imas_assessments WHERE id=4")[0][0].split(",")
    intro = lambda: database(ask="SELECT intro FROM imas_assessments WHERE id=4")[0][0]
    points = lambda: float(database(ask="SELECT points FROM imas_questions WHERE id=%s" % re.split(r"[|~]", order()[0])[-1])[0][0])
    leaving = lambda page: page.evaluate("""() => { const event = document.createEvent('BeforeUnloadEvent');
        event.initEvent('beforeunload', false, true); return !window.dispatchEvent(event) || event.returnValue !== ''; }""")

    def start(size="laptop"):
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.locator("#curqtbl input[id^='pts']").first.wait_for()
        page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]").first.wait_for()
        return context, page, page.locator("#curqtbl input[id^='pts']").first

    def add(page):
        page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]").first.check()
        page.get_by_role("button", name="Add 1 question").click()

    def write(page, words):
        if page.locator("#textseg0").count() == 0:
            page.locator("details.stem-menu-button", has=page.locator("#add-text-button")).locator("summary").click()
            page.locator("#add-text-button").click()
        page.locator("[id^=textseg]").first.wait_for()
        page.wait_for_function("() => document.activeElement.closest('[id^=textseg]') !== null")
        page.keyboard.type(words)

    try:
        # a save that failed: while it still fails nothing is added and the points stay; then both are stored, with no "Try again"
        context, page, first = start()
        had, was = len(order()), points()
        page.route(asks, lambda route: route.abort())
        first.fill("17")
        first.press("Tab")
        until(page, "Not saved")
        assert leaving(page), "leaving does not ask"
        add(page)
        page.locator("#stem-ticked", has_text="Not added, because your last change is not saved.").wait_for()
        assert first.input_value() == "17" and "✓" not in said(page), said(page)
        assert page.locator("#selq tbody input:checked").count() == 1, "the picked question is gone"
        assert (len(order()), points()) == (had, was), "something was stored"
        page.unroute_all()
        page.get_by_role("button", name="Add 1 question").click()
        page.locator("#curqtbl input[id^='pts']").nth(had).wait_for()
        until(page, "Saved")
        assert first.input_value() == "17" and points() == 17 and len(order()) == had + 1, (first.input_value(), points(), order())
        assert not leaving(page), "everything is stored, and leaving still asks"
        context.close()
        restore()

        # the same with a question of one's own, whose button works again after a failure
        context, page, first = start()
        page.on("dialog", lambda dialog: (warned.append(dialog.message), dialog.dismiss()))
        warned = []
        page.route(asks, lambda route: route.abort())
        first.fill("18")
        first.press("Tab")
        until(page, "Not saved")
        page.get_by_role("link", name=re.compile("write your own", re.I)).first.click()
        page.locator("#quick-question-prompt").fill("What is 2 + 2?")
        page.locator("#quick-question-number").fill("4")
        own = page.get_by_role("button", name="Add to assignment")
        own.click()
        page.locator("#quick-question-status", has_text="Not added, because your last change is not saved.").wait_for()
        assert page.locator("#quick-question-prompt").input_value() == "What is 2 + 2?" and len(order()) == had
        page.unroute_all()
        own.click()
        page.locator("#curqtbl input[id^='pts']").nth(had).wait_for()
        until(page, "Saved")
        assert points() == 18 and len(order()) == had + 1 and not warned, (points(), order(), warned)
        context.close()
        restore()

        # instructions typed and not saved: they stay, and are stored with the question
        for size in ("laptop", "phone"):
            context, page, first = start(size)
            write(page, "Show every step")
            until(page, "not saved")
            assert leaving(page), "leaving does not ask"
            add(page)
            page.locator("#curqtbl input[id^='pts']").nth(had).wait_for()
            until(page, "Saved")
            assert "Show every step" in page.locator("#curqtbl").inner_text(), size + ": the words are gone"
            assert "Show every step" in intro() and len(order()) == had + 1, (size, intro(), order())
            go(page, "/course/addquestions2.php?cid=1&aid=4")
            page.locator("#curqtbl", has_text="Show every step").wait_for()
            context.close()
            restore()

        # typing on while Save All is on its way: the new words stay in the box, and are not called saved until they are
        context, page, first = start()
        write(page, "Show every step")
        let_go = held_save(page, r"addquestionssave\.php")
        page.get_by_role("button", name="Save All").first.click()
        until(page, "Saving")
        page.locator("[id^=textseg]").first.click()
        page.keyboard.press("Control+End")
        page.keyboard.type(" and check it")
        let_go()
        box = page.locator("[id^=textseg]").first
        assert "Show every step and check it" in box.inner_text(), "the new words are gone: %r" % box.inner_text()
        assert "✓" not in said(page) and leaving(page), "says %r of words that were not sent" % said(page)
        assert "Show every step" in intro() and "check it" not in intro(), intro()
        page.get_by_role("button", name="Save All").first.click()
        let_go()
        until(page, "Saved")
        assert "Show every step and check it" in intro() and not leaving(page), intro()
        # points changed and changed back before the answer: the last number is the one that is kept
        now = first.input_value()
        first.fill("3")
        first.press("Tab")
        first.fill(now)
        first.press("Tab")
        let_go()
        assert "✓" not in said(page), said(page)
        let_go()
        until(page, "Saved")
        assert first.input_value() == now and points() in (float(now), 9999.0), (now, points())
        page.unroute_all()

        # stored, but the answer was lost on the way: trying again works, also when more was changed or changed back
        def lose(route):
            route.fetch()
            route.abort()
        for number, then in (("21", None), ("22", "23"), ("24", "23")):
            page.route(asks, lose)
            first.fill(number)
            first.press("Tab")
            until(page, "Not saved")
            assert points() == float(number), points()
            page.unroute_all()
            if then:
                first.fill(then)
                first.press("Tab")
            else:
                page.locator("#submitnotice").get_by_role("button", name="Try again").click()
            until(page, "Saved")
            assert points() == float(then or number) and first.input_value() == (then or number), (number, then, points())
        # a list that somebody else changed is still not written over
        page.context.request.get(BASE + "/course/addquestions2.php?cid=1&aid=4")
        database("UPDATE imas_assessments SET itemorder=SUBSTRING_INDEX(itemorder, ',', 1) WHERE id=4")
        first.fill("25")
        first.press("Tab")
        until(page, "changed in another window")
        assert points() == 23 and len(order()) == 1, (points(), order())
        context.close()
        restore()

        # assigning leaves the page, so it waits for the save as well
        database("UPDATE imas_assessments SET avail=0 WHERE id=4")
        shown = lambda: int(database(ask="SELECT avail FROM imas_assessments WHERE id=4")[0][0])
        context, page, first = start()
        page.route(asks, lambda route: route.abort())
        first.fill("19")
        first.press("Tab")
        until(page, "Not saved")
        assign = page.locator("form.stem-assign button[type=submit]")
        assign.click()
        page.get_by_text("Not assigned, because your last change is not saved.").wait_for()
        assert shown() == 0 and first.input_value() == "19"
        page.unroute_all()
        assign.click()
        page.locator(".stem-done").wait_for()
        assert shown() == 1 and points() == 19, (shown(), points())
        context.close()
    finally:
        restore()


def check_question_list_shows_what_is_stored(browser):
    """The Questions tab draws each change, also with an empty place for instructions in the list, so words typed in one block
    never land on another. A question picked while another is being added is added after it."""
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    intro = lambda: [part["text"] for part in json.loads(database(ask="SELECT intro FROM imas_assessments WHERE id=4")[0][0]) if part]
    blocks = lambda page: [words.strip() for words in page.locator("#curqtbl div.textsegment").all_inner_texts()]

    def start(size="laptop"):
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.locator("#curqtbl input[id^='pts']").first.wait_for()
        page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]").first.wait_for()
        return context, page

    def type_in(page, number, words):
        page.locator("#textseg%d[contenteditable=true]" % number).click()
        page.wait_for_function("id => document.activeElement.id === id", arg="textseg%d" % number)
        page.keyboard.type(words)

    try:
        for size in ("laptop", "phone"):
            context, page = start(size)
            page.locator("details.stem-menu-button", has=page.locator("#add-text-button")).locator("summary").click()
            page.locator("#add-text-button").click()
            type_in(page, 3, "Show every step")
            page.get_by_role("button", name="Save All").first.click()
            until(page, "Saved")
            page.get_by_label("Move question 4").select_option("1")
            until(page, "Saved")
            page.locator("#curqtbl tbody tr:has(input[id^='pts'])").first.locator(".dropdown-toggle").click()
            page.get_by_role("link", name="Add instructions before").locator("visible=true").click()
            page.wait_for_function("() => document.activeElement.id === 'textseg1'")
            assert blocks(page) == ["Show every step", ""], (size, blocks(page))
            page.get_by_label("Move question 2").select_option("1")
            page.wait_for_function("() => document.querySelector('#textseg1').innerText.includes('Show every step')")
            until(page, "Saved")
            assert blocks(page) == ["", "Show every step"], "%s: the list on the page is not the one that is stored: %s" % (size, blocks(page))
            type_in(page, 0, "Read this first")
            page.get_by_role("button", name="Save All").first.click()
            until(page, "Saved")
            page.wait_for_timeout(300)
            stored = intro()
            assert len(stored) == 2 and "Read this first" in stored[0] and "Show every step" in stored[1], (size, stored)
            context.close()
            restore()

        # an empty place that was stored holds nothing back, also after the page is opened again
        database("UPDATE imas_assessments SET displaymethod='full' WHERE id=4")
        context, page = start()
        page.locator("#curqtbl tbody tr:has(input[id^='pts'])").first.locator(".dropdown-toggle").click()
        page.get_by_role("link", name="Add instructions before").locator("visible=true").click()
        page.wait_for_function("() => document.activeElement.id === 'textseg0'")
        page.get_by_label("New page").check()
        page.locator("#textsegheader0").wait_for()
        until(page, "Saved")
        context.close()
        context, page = start()
        assert blocks(page) == [""], blocks(page)
        total = page.locator("#pttotal")
        assert total.inner_text() == "30", total.inner_text()
        page.get_by_label("Default").fill("5")
        page.get_by_label("Default").press("Tab")
        until(page, "Saved")
        page.wait_for_function("() => document.querySelector('#pttotal').textContent === '15'")
        # words that were not sent stay, and are not called saved, when the list is drawn for another change
        let_go = held_save(page, r"addquestionssave\.php")
        page.get_by_label("Default").fill("4")
        page.get_by_label("Default").press("Tab")
        type_in(page, 0, "Typed meanwhile")
        page.locator("#search").focus()
        let_go()
        page.wait_for_function("() => document.querySelector('#pttotal').textContent === '12'")
        said = page.locator("#submitnotice").inner_text()
        assert blocks(page) == ["Typed meanwhile"] and "✓" not in said, (blocks(page), said)
        page.unroute_all()
        type_in(page, 0, "")
        page.get_by_role("button", name="Save All").first.click()
        until(page, "✓ Saved")
        assert "Typed meanwhile" in intro()[0], intro()
        context.close()
        restore()

        # the box that opens for instructions does not take the cursor back from somebody who went on, at once or a little later
        for at_once in (True, False):
            context, page = start()
            page.evaluate("() => document.getElementById('add-text-button').click()")
            if not at_once:
                page.wait_for_function("() => document.activeElement.id === 'textseg3'")
            page.locator("#defpts").evaluate("box => { box.focus(); box.select(); }")
            page.keyboard.type("1")
            page.wait_for_timeout(700)
            page.keyboard.type("5")
            assert page.evaluate("[document.activeElement.id, document.activeElement.value]") == ["defpts", "15"], \
                page.evaluate("[document.activeElement.id, document.activeElement.value]")
            page.keyboard.press("Tab")
            page.wait_for_function("() => document.querySelector('#pttotal').textContent === '45'")
            context.close()
            restore()

        # a question is ticked and added while one's own is still on its way: both come in, one after the other
        context, page = start()
        had = page.locator("#curqtbl input[id^='pts']").count()
        page.get_by_role("link", name=re.compile("write your own", re.I)).first.click()
        page.locator("#quick-question-prompt").fill("What is 2 + 2?")
        page.locator("#quick-question-number").fill("4")
        waiting = []
        page.route(re.compile(r"addquestionssave\.php"), lambda route: (waiting.append(route), len(waiting) > 1 and route.continue_()))
        page.get_by_role("button", name="Add to assignment").click()
        page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]").first.check()
        page.get_by_role("button", name="Add 1 question").click()
        page.wait_for_timeout(300)
        assert len(waiting) == 1, "two are sent at once"
        waiting[0].continue_()
        page.locator("#curqtbl input[id^='pts']").nth(had + 1).wait_for()
        until(page, "Saved")
        assert int(database(ask="SELECT COUNT(*) FROM imas_questions WHERE assessmentid=4")[0][0]) == had + 2
        assert page.locator("#statusmsg").text_content() != "Adding questions", "it says that it is still adding"
        assert page.locator("#selq tbody input:checked").count() == 0
        context.close()
    finally:
        restore()


def check_list_keeps_the_box_in_use(browser):
    """What somebody does in a box of the question list stands when a save comes back: formatting is saved like words, digits
    keep their order, and the cursor stays. What is not saved is said, and leaving asks."""
    asks = re.compile(r"addquestionssave\.php")
    said = lambda page: page.locator("#submitnotice").inner_text().strip()
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    intro = lambda: database(ask="SELECT intro FROM imas_assessments WHERE id=4")[0][0]
    points = lambda: [row[0] for row in database(ask="SELECT points FROM imas_questions WHERE assessmentid=4 ORDER BY id")]
    leaving = lambda page: page.evaluate("""() => { const event = document.createEvent('BeforeUnloadEvent');
        event.initEvent('beforeunload', false, true); return !window.dispatchEvent(event) || event.returnValue !== ''; }""")
    at = lambda page: page.evaluate("document.activeElement.id")

    def start(path="/course/addquestions2.php?cid=1&aid=4"):
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, path)
        page.locator("#curqtbl tr").nth(1).wait_for()
        return context, page

    try:
        # formatting after Save All, with the cursor still in the box
        context, page = start()
        page.locator("details.stem-menu-button", has=page.locator("#add-text-button")).locator("summary").click()
        page.locator("#add-text-button").click()
        page.wait_for_function("() => document.activeElement.id === 'textseg3'")
        page.wait_for_timeout(400)
        assert "Save All" not in said(page) and not leaving(page), "an empty place is called unsaved: " + said(page)
        save = page.get_by_role("button", name="Save All").first
        page.keyboard.type("Show every step")
        save.click()
        until(page, "✓ Saved")
        page.wait_for_timeout(300)
        assert at(page) == "textseg3", "the cursor left the box: " + at(page)
        for keys, wanted, there in ((["Control+a", "Control+b"], "<strong>", True), (["Control+b"], "<strong>", False), (["Control+a", "Control+i"], "<em>", True),
                                    (["Control+z"], "<em>", False), (["End", "Shift+Control+ArrowLeft", "Control+x"], "step", False)):
            for key in keys:
                page.keyboard.press(key)
            until(page, "Instructions not saved")
            assert leaving(page) and save.is_enabled(), keys
            save.click()
            until(page, "✓ Saved")
            assert (wanted in intro()) == there, (keys, intro())
            assert not leaving(page), keys
        page.get_by_role("button", name="Bullet list").first.click()
        until(page, "Instructions not saved")
        save.click()
        until(page, "✓ Saved")
        assert "<ul>" in intro(), intro()
        # undone to how the page came
        while "Show" in page.locator("#textseg3").inner_text():
            page.keyboard.press("Control+z")
        until(page, "Instructions not saved")
        assert leaving(page), "leaving does not ask"
        context.close()
        restore()

        # a number typed while the save of another comes back: first digit, reply, second digit
        context, page = start()
        boxes = page.locator("#curqtbl input[id^='pts']")
        for select in (True, False):
            let_go = held_save(page, r"addquestionssave\.php")
            boxes.nth(0).fill("7" if select else "6")
            if select:
                boxes.nth(0).press("Tab")
                boxes.nth(1).focus()
                boxes.nth(1).select_text()
                let_go()  # nothing typed yet: what is selected is still what the first digit takes the place of
                page.keyboard.type("18")
            else:
                boxes.nth(1).click()
                page.keyboard.press("Control+a")
                page.keyboard.type("2")
                let_go()
                page.keyboard.type("9")
            wanted = "18" if select else "29"
            assert boxes.nth(1).input_value() == wanted and at(page) == boxes.nth(1).get_attribute("id"), boxes.nth(1).input_value()
            assert "✓" not in said(page) and leaving(page), said(page)
            total = page.locator("#pttotal").inner_text()
            assert total == ("27" if select else "34"), "the total is behind: " + total
            boxes.nth(1).press("Tab")
            let_go()
            until(page, "✓ Saved")
            page.unroute_all()
            assert points()[:2] == [7 if select else 6, int(wanted)], points()
        # the same in instructions, and when a question of one's own arrives
        page.locator("details.stem-menu-button", has=page.locator("#add-text-button")).locator("summary").click()
        page.locator("#add-text-button").click()
        page.wait_for_function("() => document.activeElement.id === 'textseg3'")
        page.wait_for_timeout(400)
        page.get_by_role("link", name=re.compile("write your own", re.I)).first.click()
        page.locator("#quick-question-prompt").fill("What is 2 + 2?")
        page.locator("#quick-question-number").fill("4")
        let_go = held_save(page, r"addquestionssave\.php")
        page.get_by_role("button", name="Add to assignment").click()
        page.wait_for_timeout(200)
        page.locator("#textseg3").click()
        page.keyboard.type("Show eve")
        let_go()
        while boxes.count() < 4:  # the empty place was sent first
            let_go()
        page.keyboard.type("ry step")
        assert page.locator("#textseg3").inner_text().strip() == "Show every step" and at(page) == "textseg3", page.locator("#textseg3").inner_text()
        page.unroute_all()
        page.get_by_role("button", name="Save All").first.click()
        until(page, "✓ Saved")
        assert "Show every step" in intro() and len(points()) == 4, (intro(), points())

        # an answer lost, then a page that is not from here, such as the wifi's: trying again still works
        def lose(route):
            route.fetch()
            route.abort()
        page.route(asks, lose)
        boxes.nth(0).fill("11")
        boxes.nth(0).press("Tab")
        until(page, "Not saved")
        page.unroute_all()
        page.route(asks, lambda route: route.fulfill(status=200, content_type="text/html", body="<h1>Sign in to the wifi</h1>"))
        boxes.nth(0).fill("12")
        boxes.nth(0).press("Tab")
        page.wait_for_timeout(400)
        assert "Not saved" in said(page), said(page)
        page.unroute_all()
        page.locator("#submitnotice").get_by_role("button", name="Try again").click()
        until(page, "✓ Saved")
        assert points()[0] == 12, points()
        context.close()
        restore()

        # after students have started, a number of "Change points" is not saved until its button is pressed
        context, page = start("/course/addquestions2.php?cid=1&aid=3")
        page.get_by_role("button", name="Change points").click()
        assert not leaving(page), "nothing is typed, and leaving asks"
        page.get_by_label("Slope between two points").fill("30")
        until(page, "Points not saved. Press Save points.")
        assert leaving(page) and overflow(page) <= 0, "leaving does not ask"
        asked = []
        page.on("dialog", lambda dialog: (asked.append(dialog.type), dialog.accept()))
        page.get_by_role("button", name="Cancel").click()
        assert "Points not saved" not in said(page) and not leaving(page), said(page)
        page.get_by_role("button", name="Change points").click()
        page.get_by_label("Slope between two points").fill("30")
        page.get_by_label("Slope between two points").press("Enter")
        page.wait_for_url("**stempoints=saved**")
        assert not asked, asked
        context.close()
    finally:
        restore()


def check_box_changed_back_is_stored(browser):
    """In every box of the question list Enter saves and the cursor stays; what is typed after that, also the old value, is
    stored when the box is left. "Saved" is never said while a box holds something else."""
    said = lambda page: page.locator("#submitnotice").inner_text().strip()
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    stored = lambda: database(ask="SELECT itemorder,defpoints,drilljson FROM imas_assessments WHERE id=4")[0] + \
        [row[0] for row in database(ask="SELECT points FROM imas_questions WHERE assessmentid=4 ORDER BY id")]
    try:
        for method, order, boxes in (("skip", "1|0|Warmup~11~12,13", (("#pts-1", "7"), ("#defpts", "6"), ("#grppts-0", "8"), ("#grpn0", "2"), ("#grplabel-0", "Review"))),
                                     ("drill", "11,12,13", (("[id^=drilldispname]", "Slopes"),))):
            for box, new in boxes:
                for undo in (False, True):
                    database("UPDATE imas_assessments SET displaymethod='%s',itemorder='%s'%s WHERE id=4" % (
                        method, order, ",drilljson='%s'" % json.dumps({"dispnames": {}}) if method == "drill" else ""))
                    context, page = open_page(browser, "laptop", "rrivera")
                    go(page, "/course/addquestions2.php?cid=1&aid=4")
                    field = page.locator("#curqtbl " + box).first
                    field.wait_for()
                    before, old = stored(), field.input_value()
                    field.click()
                    page.keyboard.press("Control+a")
                    page.keyboard.type(new)
                    page.keyboard.press("Enter")
                    until(page, "✓ Saved")
                    page.wait_for_timeout(200)
                    assert stored() != before, (box, stored())
                    assert field.evaluate("box => box === document.activeElement"), box + ": Enter took the cursor away"
                    page.keyboard.press("Control+a")
                    if undo and old:
                        for _ in range(9):
                            if field.input_value() != old:
                                page.keyboard.press("Control+z")
                    if field.input_value() != old:
                        page.keyboard.type(old) if old else page.keyboard.press("Delete")
                    assert field.input_value() == old, (box, field.input_value(), old)
                    page.wait_for_timeout(100)
                    assert "✓" not in said(page), "%s: says %r of a box that holds something else" % (box, said(page))
                    page.keyboard.press("Tab")
                    until(page, "✓ Saved")
                    page.wait_for_timeout(200)
                    now = stored()
                    assert now[:2] + now[3:] == before[:2] + before[3:] and field.input_value() == old, (box, undo, before, now, field.input_value())
                    assert not re.search(new, str(now[2])), (box, now)
                    context.close()
                    restore()
    finally:
        restore()


def check_two_blocks_of_instructions(browser):
    """With more than one block, the one somebody is in stays the one its button and its windows work on when a save comes back."""
    until = lambda page, words: page.wait_for_function("words => document.querySelector('#submitnotice').innerText.includes(words)", arg=words)
    intro = lambda: [part for part in json.loads(database(ask="SELECT intro FROM imas_assessments WHERE id=4")[0][0]) if part]
    try:
        database("UPDATE imas_assessments SET displaymethod='full' WHERE id=4")
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.locator("#curqtbl input[id^='pts']").first.wait_for()
        page.evaluate("addtextsegment(2)")
        page.wait_for_function("() => document.activeElement.id === 'textseg2'")
        page.keyboard.type("Second block")
        page.evaluate("addtextsegment(0)")
        page.wait_for_function("() => document.activeElement.id === 'textseg0'")
        page.keyboard.type("First block")
        page.get_by_label("New page").first.check()
        page.locator("#textsegheader0[contenteditable=true]").wait_for()
        until(page, "✓ Saved")
        page.locator("#textseg0").click()
        page.wait_for_timeout(500)
        save = page.locator(".tox-tinymce-inline:visible").get_by_role("button", name="Save All")
        for words in (" one", " two"):
            page.keyboard.press("Control+End")
            page.keyboard.type(words)
            until(page, "Press Save All")
            assert save.is_enabled(), "it says to press a button that is off"
            save.click()
            until(page, "✓ Saved")
            page.wait_for_timeout(700)  # the other editors are made again
            assert page.evaluate("tinymce.activeEditor.id") == "textseg0", page.evaluate("tinymce.activeEditor.id")
        # a save comes back while the window for a link is open
        page.keyboard.type(" and")
        let_go = held_save(page, r"addquestionssave\.php")
        save.click()
        page.keyboard.press("Control+Home")
        page.keyboard.press("Shift+Control+ArrowRight")
        page.keyboard.press("Control+k")
        window = page.get_by_role("dialog")
        window.get_by_label("URL").fill("https://example.invalid/help")
        let_go()
        page.wait_for_timeout(700)
        assert window.is_visible() and window.get_by_label("URL").first.input_value() == "https://example.invalid/help", "the window is gone"
        window.get_by_role("button", name="Save", exact=True).click()
        page.unroute_all()
        until(page, "Press Save All")
        save.click()
        until(page, "✓ Saved")
        parts = intro()
        assert len(parts) == 2 and 'href="https://example.invalid/help"' in parts[0]["text"] and "First" in parts[0]["text"], parts
        assert " one two and" in parts[0]["text"] and "href" not in parts[1]["text"] and "Second block" in parts[1]["text"], parts
        assert parts[0]["pagetitle"] and "Second" not in parts[0]["pagetitle"], parts
        context.close()
    finally:
        restore()


def check_nothing_moves_on_a_tick_or_change(browser):
    """The bar for picked questions and the settings' save bar are there from the start, so nothing jumps when they are used."""
    for size in SIZES:
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        box = page.locator("#selq tbody tr:not(.qinassess) input[type=checkbox]").first
        box.wait_for()
        bar = page.locator("#addbar")
        where = lambda: [round(one.bounding_box()[k]) for one in (box, bar) for k in ("y", "height")]
        box.scroll_into_view_if_needed()
        rest = where()
        assert bar.is_visible() and page.get_by_text("No questions picked").is_visible(), size + ": a button that waits, and no words why"
        box.check()
        page.get_by_text("1 picked").wait_for()
        assert where() == rest, "%s: %s became %s after a tick" % (size, rest, where())
        box.uncheck()
        page.get_by_text("No questions picked").wait_for()
        assert where() == rest and overflow(page) <= 0, size
        go(page, "/course/addassessment2.php?cid=1&id=4")
        name, bar = page.locator("#name"), page.locator("#addform .stem-save-bar")
        name.wait_for()
        page.wait_for_function("document.querySelector('#addform .stem-save-said').textContent === 'No changes yet'")
        seen = lambda: [round(one.bounding_box()[k]) for one in (name, bar) for k in ("y", "height")]
        rest = seen()
        name.press_sequentially("x")
        page.wait_for_function("document.querySelector('#addform .stem-save-said').textContent === 'Changes not saved'")
        assert seen() == rest, "%s: %s became %s after a change" % (size, rest, seen())
        page.on("dialog", lambda dialog: dialog.accept())
        context.close()


def check_draft_leads_to_assigning(browser):
    """A draft with questions leads on to assigning it from the bar, and only one filled button is in sight at a time."""
    try:
        for size in SIZES:
            database("UPDATE imas_assessments SET avail=0 WHERE id=4")
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addquestions2.php?cid=1&aid=4")
            page.locator("#selq tbody input[type=checkbox]").first.wait_for()
            following = page.locator("#stem-next-assign")
            if page.locator("form.stem-assign").count() == 0:
                raise AssertionError("a hidden assignment with questions has no way to assign it")
            assign = page.locator("form.stem-assign button[type=submit]")
            filled = """() => [...document.querySelectorAll('.midwrapper .primary, #addbar .primary')].filter(e =>
                e.checkVisibility({visibilityProperty: true}) && !e.disabled && e.getBoundingClientRect().top < innerHeight - 1 &&
                e.getBoundingClientRect().bottom > 1).map(e => e.innerText.trim())"""
            page.locator("#selq tbody tr").last.scroll_into_view_if_needed()
            page.wait_for_timeout(300)
            assert following.is_visible() and page.evaluate(filled) == ["Next: assign"], (size, page.evaluate(filled))
            following.click()
            page.wait_for_timeout(500)
            assert assign.is_visible() and assign.bounding_box()["y"] < SIZES[size][1], "%s: it does not lead there" % size
            assert page.evaluate(filled) == ["Assign to students"], (size, page.evaluate(filled))
            assert overflow(page) <= 0, size
            context.close()
            restore()
    finally:
        restore()


def check_class_code(browser):
    """The ID and the key in one ("12-key") join a class wherever a class is asked for, and what a stranger reads never tells
    which classes there are."""
    joined = lambda cid, who="kmorgan": int(database(ask="SELECT COUNT(*) FROM imas_students AS s JOIN imas_users AS u ON u.id=s.userid "
                                            "WHERE u.SID='%s' AND s.courseid=%d" % (who, cid))[0][0])
    try:
        for start_at, code in (("/forms.php?action=enroll", "2-maple57"), ("/forms.php?action=enroll", " 2 – Maple57 "),
                               ("/index.php", "2 maple57"), ("/forms.php?action=enroll", BASE + "/join.php?cid=2&ekey=maple57")):
            context, page = open_page(browser, "phone", "kmorgan")
            go(page, start_at)
            assert not page.get_by_label("Class key").is_visible(), "a class code brings its own key, and the page asks for one"
            page.get_by_label("Class code or link").fill(code)
            page.get_by_label("Class code or link").press("Enter")
            page.wait_for_url("**/course/course.php?cid=2*")
            assert joined(2) == 1, code
            context.close()
            restore()
        # typed by hand, one press of the button is enough: nothing comes up under the pointer as the box is left
        for size, start_at in (("phone", "/forms.php?action=enroll"), ("laptop", "/forms.php?action=enroll"), ("phone", "/index.php")):
            context, page = open_page(browser, size, "kmorgan")
            go(page, start_at)
            page.get_by_label("Class code or link").press_sequentially("2-maple57")
            page.get_by_role("button", name="Join class").click()
            page.wait_for_url("**/course/course.php?cid=2*", timeout=10000)
            assert joined(2) == 1, "%s %s: one press did not join" % (size, start_at)
            context.close()
            restore()
        # sent whole, with no script to take it apart
        context, page = open_page(browser, "phone", "kmorgan")
        post = lambda form: page.context.request.post(BASE + "/actions.php?action=enroll", form=form)
        post({"courseselect": "0", "cid": "2-wrong", "ekey": ""})
        post({"courseselect": "0", "cid": "2-wrong", "ekey": "maple57"})  # a code brings its own key, and that one counts
        assert joined(2) == 0, "joined with a wrong key"
        post({"courseselect": "0", "cid": "2-maple57", "ekey": "wrong"})
        assert joined(2) == 1, "a key left in the other box wins over the code"
        context.close()
        restore()
        context, page = open_page(browser, "phone", "kmorgan")
        go(page, "/forms.php?action=enroll")
        page.get_by_label("Class code or link").fill("2")
        page.get_by_label("Class key").fill("wrong")
        page.get_by_label("Class code or link").fill("2-maple57")
        page.get_by_label("Class code or link").press("Tab")
        assert page.get_by_label("Class key").input_value() == "maple57", "the page shows another key than it sends"
        page.get_by_label("Class key").press("Enter")
        page.wait_for_url("**/course/course.php?cid=2*")
        assert joined(2) == 1
        # leaving a class that is not named changes nothing, and says so
        told = page.context.request.post(BASE + "/actions.php", form={"action": "unenroll"}).text()
        assert "You are still in all your classes." in told and "Type a class ID" not in told and joined(2) == 1
        context.close()
        restore()
        context, page = open_page(browser, "phone", "kmorgan")
        post = lambda form: page.context.request.post(BASE + "/actions.php?action=enroll", form=form)
        # a class with a key, one that does not exist, and each way to type it: the same words but for the number
        told = {}
        for typed, key in (("%s", ""), ("%s", "x9"), ("%s-x9", ""), ("%s x9", ""), (BASE + "/join.php?cid=%s&ekey=x9", "")):
            for cid in ("1", "999"):
                text = post({"courseselect": "0", "cid": typed % cid, "ekey": key}).text()
                words = re.sub(r"<script.*?</script>|<style.*?</style>|<[^>]*(?:value|content|href|action|data-[\w-]+)=[^>]*>|<[^>]+>", " ", text, flags=re.S)
                told.setdefault((typed, key), []).append(re.sub(r"\s+", " ", re.sub(r"\b%s\b" % cid, "N", words)))
        for typed, both in told.items():
            assert both[0] == both[1], "%s: a stranger can tell which class is real" % (typed,)
            assert "Algebra" not in both[0], typed
        assert post({"courseselect": "0", "cid": "2-maple57", "ekey": ""}).ok and joined(2) == 1
        context.close()
        restore()
        # and when an account is made
        context, page = open_page(browser, "phone")
        go(page, "/forms.php?action=newuser")
        assert page.locator("input[name=ekey]").is_visible(), "the class key box is hidden"
        page.wait_for_timeout(5500)  # sent sooner than a person could, it is refused
        for name, value in (("SID", "newstudent"), ("pw1", "a-long-passphrase"), ("pw2", "a-long-passphrase"), ("firstname", "Nia"),
                            ("lastname", "Stone"), ("email", "nstone@example.invalid"), ("courseid", "2-maple57")):
            page.locator("input[name=%s]" % name).fill(value)
        if page.locator("input[name=agree]").count():
            page.locator("input[name=agree]").check()
        page.get_by_role("button", name="Create student account").click()
        page.get_by_text("You joined Algebra 1 - Period 5.").wait_for()
        assert joined(2, "newstudent") == 1
        context.close()
        # the teacher's page and the projector give that code, and it is the one that works
        context, page = open_page(browser, "phone", "nalvarez")
        go(page, "/course/addstudents.php?cid=2#join")
        assert page.locator(".stem-join-typed .stem-join-word").inner_text() == "2-maple57", page.locator(".stem-join-typed").inner_text()
        page.get_by_role("button", name="Show on screen").click()
        assert page.locator(".stem-join-screen .stem-join-word").inner_text() == "2-maple57"
        assert overflow(page) <= 0
        context.close()
    finally:
        restore()


def one_door(page, at):
    ways = page.evaluate("""() => [...document.querySelectorAll('.midwrapper :is(a, button)')].filter(e =>
        e.checkVisibility() && !e.closest('.stem-names-file, .breadcrumb, details, form') &&
        /add|join|link|import|enroll|file/i.test(e.innerText)).map(e => e.innerText)""")
    assert ways == [], "%s: more ways to add students stand open: %s" % (at, ways)
    fold = page.locator("details.stem-other-ways")
    assert fold.count() == 1 and fold.locator("summary").is_visible(), at
    if fold.get_attribute("open") is None:
        fold.locator("summary").click()
    assert fold.get_by_text("Let students join with a link").first.is_visible(), at + ": the class link cannot be found"
    assert page.locator(".stem-add-do").evaluate("e => getComputedStyle(e).borderTopWidth") == "0px", at + ": a line cuts the button off from its box"
    assert page.locator(".stem-names-how").inner_text().count("spreadsheet") == 1 and overflow(page) <= 0, at


def check_one_door_to_adding(browser):
    """Adding students: one box with one line under it, the other ways in one fold, and nothing drawn between box and button."""
    for size in SIZES:
        context, page = open_page(browser, size, "nalvarez")
        for path in ("/course/addstudents.php?cid=2", "/course/listusers.php?cid=2"):
            go(page, path)
            one_door(page, "%s %s" % (size, path))
        context.close()


def check_names_file_dropped(browser):
    """A .csv file dropped on the box fills in its names, the box shows that it takes it, and the line above says so."""
    context, page = open_page(browser, "laptop", "nalvarez")
    go(page, "/course/addstudents.php?cid=2")
    box = page.locator("#names")
    assert "drop" in page.locator(".stem-names-how").inner_text(), page.locator(".stem-names-how").inner_text()
    drag = """(box, [kind, text, name]) => { const data = new DataTransfer(); data.items.add(new File([text], name, {type: 'text/csv'}));
        box.dispatchEvent(new DragEvent(kind, {dataTransfer: data, bubbles: true, cancelable: true})); return getComputedStyle(box).borderTopStyle; }"""
    names = ["First name,Last name\nAna,Lopez\nBen,Carter\n", "names.csv"]
    assert box.evaluate(drag, ["dragover"] + names) == "dashed", "nothing shows that the file can be let go here"
    assert box.evaluate(drag, ["dragleave"] + names) != "dashed"
    box.evaluate(drag, ["dragover"] + names)
    assert box.evaluate(drag, ["drop"] + names) != "dashed", "it still waits for a file"
    page.get_by_role("button", name="Add 2 students").wait_for()
    assert "Ana" in box.input_value() and "First name" not in box.input_value(), box.input_value()
    context.close()
    context, page = open_page(browser, "phone", "nalvarez")
    go(page, "/course/addstudents.php?cid=2")
    assert page.locator(".stem-names-file").get_by_role("button", name="Use a spreadsheet file").is_visible(), "no way to a file on a phone"
    context.close()


def check_cards_printed_said(browser):
    """Print is the filled button at every size. Copy keeps saying that it was done; after Print, which can be cancelled
    unseen, the page only says what to do next. The width stays."""
    try:
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "nalvarez")
            context.grant_permissions(["clipboard-read", "clipboard-write"])
            page.add_init_script("window.print = function () {}")
            go(page, "/course/addstudents.php?cid=2")
            page.locator("#names").fill("Ana Lopez\nCarter, Ben")
            page.get_by_role("link", name="Cancel", exact=True).click()
            page.get_by_role("dialog").get_by_role("button", name="Stay on this page").click()
            assert page.locator("#names").input_value() == "Ana Lopez\nCarter, Ben", "lost the draft class list"
            page.get_by_role("button", name="Add 2 students").click()
            page.locator(".stem-added-count").wait_for()
            cards = page.locator(".stem-signins table").bounding_box()
            controls = page.locator(".stem-added-actions").bounding_box()
            assert 0 <= cards["y"] - controls["y"] - controls["height"] <= 18, (cards, controls)
            assert page.locator(".stem-signins-next").bounding_box()["y"] > cards["y"] + cards["height"]
            shown = page.locator(".stem-added-actions :is(button, a), .stem-signins-next").all()
            assert len(shown) == 3, "check print, copy and the next step together"
            assert "primary" in page.locator(".stem-signins-print").get_attribute("class"), size
            assert len([one for one in shown if "primary" in (one.get_attribute("class") or "")]) == 1, size + ": more than one filled button"
            for button, words in ((page.locator(".stem-signins-print"), "Print again"), (page.get_by_role("button", name="Copy this list"), "Copied")):
                button = button.element_handle()
                wide = button.bounding_box()["width"]
                button.click()
                page.wait_for_function("([e, words]) => e.innerText.includes(words)", arg=[button, words])
                page.wait_for_timeout(3000)
                assert ("✓" in button.inner_text()) == (words == "Copied") and words in button.inner_text(), \
                    "%s: %r a while later" % (size, button.inner_text())
                notice = page.locator(".stem-signins-keep")
                assert ("If the cards printed" in notice.inner_text()) == (words == "Print again"), notice.inner_text()
                assert ("stem-done" in notice.get_attribute("class")) == (words == "Copied"), size + ": printing is called done"
                assert abs(button.bounding_box()["width"] - wide) <= 1, "%s: the button changed its width" % size
                if words == "Print again":
                    page.locator(".stem-signins-next").click()
                    page.get_by_role("dialog", name="Do you have the printed cards?").get_by_role("button", name="Stay on this page").click()
            assert overflow(page) <= 0, size
            context.close()
            restore()
    finally:
        restore()


def check_settings_lead_with_the_name(browser):
    """The name is the first field of the settings, for a new assignment and an old one, and More is in three named groups."""
    context, page = open_page(browser, "laptop", "rrivera")
    for path in ("/course/addassessment2.php?cid=1&block=0", "/course/addassessment2.php?cid=1&id=4"):
        go(page, path)
        first = page.locator("#addform :is(input:not([type=hidden]), select, textarea):visible").first
        assert first.get_attribute("id") == "name", "%s: %s comes first" % (path, first.get_attribute("name"))
    page.locator(".stem-title-actions .stem-menu-button > summary").click()
    heads = page.locator(".stem-tool-groups :is(h2, h3):visible").all_inner_texts()
    assert [one.strip().lower() for one in heads] == ["students", "questions", "old tools"], heads
    try:  # on a draft the settings are in there too, and not as something about the questions
        database("UPDATE imas_assessments SET avail=0 WHERE id=4")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.locator(".stem-title-actions .stem-menu-button > summary").click()
        group = page.locator(".stem-tool-groups > div", has=page.get_by_role("link", name="Settings", exact=True))
        assert group.locator("h2").inner_text().strip().lower() == "this assignment", group.inner_text()
        assert group.is_visible() and overflow(page) <= 0
    finally:
        restore()
    context.close()


def check_no_script_error_on_the_way_out(browser):
    """No page of an assignment's Questions tab logs a script error, as it opens or as it is left."""
    context, page = open_page(browser, "laptop", "rrivera")
    errors = []
    page.on("pageerror", lambda error: errors.append("%s: %s" % (page.url, error)))
    page.on("dialog", lambda dialog: dialog.accept())
    for path in ("/course/addquestions2.php?cid=1&aid=3&clearattempts=ask", "/course/addquestions2.php?cid=1&aid=3",
                 "/course/addquestions2.php?cid=1&aid=4", "/course/addassessment2.php?cid=1&id=4", "/course/addassessment2.php?cid=1&block=0",
                 "/course/addstudents.php?cid=1", "/course/manageqset.php?cid=1", "/forms.php?action=enroll", "/index.php"):
        go(page, path)
    assert not errors, errors
    context.close()


def check_player_words(browser):
    """What the player can say, also where no check comes by: no old names, no capitals inside a name, no long sentence."""
    told = Path(__file__).parent.parent.parent / "assess2/vue-src/src/locales/en.ftl"
    old = re.compile(json.loads(re.search(r"^old words (.*)$", run_in_app("words_rules.php", "every score is written"), re.M).group(1)))
    wrong, key = [], ""
    for line in told.read_text().splitlines():
        named = re.match(r"([a-z][\w-]*) = ?(.*)", line)
        key, said = (named.group(1), named.group(2)) if named else (key, re.sub(r"^\s*\*?\[\w+\]\s*", "", line.strip()))
        said = re.sub(r"\{[^}]*\}", "N", said)
        if line.startswith("#"):
            continue
        if old.search(said) or re.search(r"waitn|[Rr]edeem|hands in|for grading|extra time|\bSURE\b", said):
            wrong.append((key, said))
        if re.search(r"\b[A-Z][a-z]+ [A-Z][a-z]+", said.replace("LatePass", "").replace("LivePoll", "")):
            wrong.append((key, "capitals: " + said))
        wrong += [(key, "long: " + one) for one in re.split(r"[.?!]\s", said) if len(one.split()) > 25]
    assert not wrong, wrong


ONE_COLUMN = """() => {
    const seen = e => e.checkVisibility({visibilityProperty: true, opacityProperty: true}) && !e.closest('.sr-only, [aria-hidden=true]');
    const box = e => { const r = e.getBoundingClientRect(); return [Math.round(r.left), Math.round(r.right)]; };
    const all = pick => [...document.querySelectorAll('.midwrapper ' + pick)].filter(e => seen(e) && e.getBoundingClientRect().width > 1);
    const title = all('h1')[0].getBoundingClientRect().left;
    const blocks = all(':is(.stem-todo > h2, .stem-work-group h2, .stem-todo > ul, .item, .stem-help, .stem-who > dt, .stem-who > dd, .stem-trouble > h2,' +
        ' table.gbstu, .stem-sofar-box, .stem-fold, .stem-bottom-bar, .bigquestionwrap, .block > h2, .enrollment-card, #names)');
    return {title: Math.round(title), blocks: blocks.map(e => [e.id || e.className || e.tagName, ...box(e)])};
}"""


def check_one_column(browser):
    """A list or a form is the page's own column: what is on it shares the title's left edge and stays inside the 960 px. A wide
    table keeps its room."""
    pages = {"jprice": ["/index.php", "/course/course.php?cid=1", "/course/gradebook.php?cid=1", "/forms.php?action=enroll"],
             "rrivera": ["/index.php", "/course/course.php?cid=1", "/course/addstudents.php?cid=1", "/course/isolateassessgrade.php?cid=1&aid=1",
                         "/course/gradebook.php?cid=1&stu=6", "/assess2/gbviewassess.php?cid=1&aid=1&uid=6", "/course/report-ungraded.php?cid=1",
                         "/course/addassessment2.php?cid=1&block=0", "/course/addquestions2.php?cid=1&aid=4"]}
    for user, paths in pages.items():
        context, page = open_page(browser, "laptop", user)
        for width in (1280, 1440):
            page.set_viewport_size({"width": width, "height": 800})
            for path in paths:
                go(page, path)
                page.locator(".midwrapper h1").first.wait_for()
                page.wait_for_timeout(400)
                seen, where = page.evaluate(ONE_COLUMN), "%s at %d" % (path, width)
                for name, left, right in seen["blocks"]:
                    assert abs(left - seen["title"]) <= 2, "%s: %s starts at %d, the title at %d" % (where, name, left, seen["title"])
                    assert right - left <= 962, "%s: %s is %d px wide" % (where, name, right - left)
                assert overflow(page) <= 0, where
        if user == "rrivera":
            go(page, "/course/gradebook.php?cid=1")
            assert page.locator("#myTable").bounding_box()["width"] > 900, "the gradebook lost its room"
        context.close()


def check_one_action_bar(browser):
    """On every long page the bar with the button stays at the foot of the window, the button first and the words after it,
    and it covers neither the end of the page nor the box somebody is in."""
    pages = ["/course/addassessment2.php?cid=1&id=4", "/assess2/gbviewassess.php?cid=1&aid=1&uid=6", "/course/addquestions2.php?cid=1&aid=4",
             "/course/addassessment2.php?cid=1&block=0"]
    for size in ("phone", "laptop"):
        context, page = open_page(browser, size, "rrivera")
        for path in pages:
            go(page, path)
            bar = page.locator(".midwrapper .stem-bottom-bar:visible, .midwrapper .stem-save-bar:visible").first
            bar.wait_for()
            page.wait_for_timeout(500)
            where, tall = "%s %s" % (size, path), page.viewport_size["height"]
            long = page.evaluate("document.documentElement.scrollHeight") > tall + 100
            if path.endswith("id=4") or "gbviewassess" in path or "addquestions2" in path:
                assert long, where + ": not a long page, so nothing is checked"
            for place in ("0", "document.documentElement.scrollHeight / 2"):
                if long and not ("addquestions2" in path and place == "0"):  # its bar belongs to the library, further down
                    page.evaluate("window.scrollTo(0, %s)" % place)
                    page.wait_for_timeout(150)
                    if page.evaluate("document.documentElement.scrollHeight - scrollY - innerHeight") < 160:
                        continue  # the end of the page is in the window, and the bar at its own place there
                    box = bar.bounding_box()
                    assert abs(box["y"] + box["height"] - tall) <= 1, "%s: the bar is not at the foot of the window: %s" % (where, box)
            places = bar.evaluate("""bar => { const at = e => e && e.checkVisibility() && e.textContent.trim() ? e.getBoundingClientRect() : null;
                const main = at(bar.querySelector(':scope > .primary, :scope > .splitbtn')), edge = bar.getBoundingClientRect();
                const said = at(bar.querySelector('.stem-save-said, :scope > p')), pad = parseFloat(getComputedStyle(bar).paddingInlineStart);
                return [main.left - edge.left - pad, said ? said.left - main.right : null, said ? said.top - main.top : null]; }""")
            assert abs(places[0]) <= 1, "%s: the button is not at the left edge: %s" % (where, places)
            if size == "laptop" and places[1] is not None:
                assert 0 <= places[1] <= 170, "%s: the words are not beside the button: %s" % (where, places)
            # the last thing on the page can be read above the bar, and a box reached with Tab stops above it
            page.evaluate("window.scrollTo(0, document.documentElement.scrollHeight)")
            page.wait_for_timeout(150)
            box = bar.bounding_box()
            under = page.evaluate("""([top, bottom]) => [...document.querySelectorAll('.midwrapper :is(input, select, textarea, button, a)')].filter(e => {
                if (!e.checkVisibility({visibilityProperty: true}) || e.closest('.stem-bottom-bar, .stem-save-bar, .sr-only')) { return false; }
                e.focus(); const r = e.getBoundingClientRect(), b = document.querySelector('.midwrapper .stem-bottom-bar, .midwrapper .stem-save-bar').getBoundingClientRect();
                return document.activeElement === e && r.height && r.height < 200 && r.bottom > b.top + 2 && r.top < b.bottom - 2 && Math.abs(b.bottom - innerHeight) <= 1;
            }).map(e => (e.innerText || e.name || e.id || e.tagName).slice(0, 40))""", [box["y"], box["y"] + box["height"]])
            assert not under, "%s: in use, and under the bar: %s" % (where, under)
        context.close()


def check_one_busy_button(browser):
    """While an answer is checked and while a score is saved the button is the same grey, with a spinner, and says so."""
    try:
        looks = {}
        for user in ("jprice", "rrivera"):
            context, page = open_page(browser, "laptop", user)
            if user == "jprice":
                start(page, 4)
                page.route("**/scorequestion.php*", lambda route: None)
                page.locator("#qn0").fill("16")
                answer_button(page).click()
                busy = page.locator(".submitbtnwrap .stem-busy")
            else:
                go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
                page.route("**/gbsave.php*", lambda route: None)
                page.locator("#scorebox1").fill("5")
                page.locator(".gb-savebar button.primary").click()
                busy = page.locator(".gb-savebar .stem-busy")
            busy.wait_for()
            page.wait_for_timeout(400)
            looks[user] = busy.evaluate("""e => { const s = getComputedStyle(e), b = getComputedStyle(e, '::before'), a = getComputedStyle(e, '::after');
                return [s.color, s.backgroundColor, s.borderTopColor, [a, b].some(x => x.animationName !== 'none')]; }""")
            assert busy.is_disabled() and looks[user][3], (user, looks[user])
            # a slow one says how long it has been, where no screen reader reads it out every second
            waited = page.locator(".answer-waited" if user == "jprice" else ".gb-saved [aria-hidden]:not(.gb-tick)")
            stood = busy.bounding_box()["y"]
            waited.filter(has_text=re.compile(r"\d+\W+seconds so far")).wait_for()
            assert waited.get_attribute("aria-hidden") == "true"
            assert abs(busy.bounding_box()["y"] - stood) <= 1, user + ": the button moves when the seconds come"
            page.unroute_all()
            context.close()
        assert looks["jprice"] == looks["rrivera"], looks
    finally:
        restore()


def check_question_keeps_the_class(browser):
    """A question has the class's tabs over its one line, and answering is as near as before. Leaving with something typed is
    still safe: it is saved first or asked about."""
    try:
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "jprice")
            start(page, 4)
            tabs = page.locator("#navlistcont a:visible, .stem-class-nav a:visible")
            words = [word.strip() for word in tabs.all_inner_texts()]
            assert {"Assignments", "Grades", "Messages"} <= set(words), (size, words)
            assert tabs.first.bounding_box()["y"] < page.locator("#assess-header h1").bounding_box()["y"], size
            for part in (page.locator("#qn0"), answer_button(page)):
                box = part.bounding_box()
                assert box["y"] + box["height"] <= page.viewport_size["height"], "%s: the tabs push the answer off the screen" % size
            page.locator("#qn0").press_sequentially("4", delay=40)
            page.get_by_role("link", name="Grades", exact=True).first.click()
            page.wait_for_url("**/course/gradebook.php?cid=1*")
            page.go_back()
            page.wait_for_load_state("networkidle")
            start(page, 4)
            assert page.locator("#qn0").input_value() == "4", size + ": what was typed is gone"
            context.close()
            restore()
    finally:
        restore()


def check_answered_mark(browser):
    """An answered question is marked with a filled dot that is neither a tick nor green, and is called Answered."""
    try:
        context, page = open_page(browser, "laptop", "jprice")
        quiz_answered(page)
        marks = page.locator(".qsteps .qstep-written")
        assert marks.count() == 4 and page.locator(".qsteps li[title=Answered]").count() == 4
        for mark in marks.all():
            shape = mark.evaluate("e => { const s = getComputedStyle(e); return [s.borderRadius, s.clipPath, s.backgroundColor, e.offsetWidth === e.offsetHeight]; }")
            red, green, blue = [int(n) for n in re.findall(r"\d+", shape[2])[:3]]
            assert shape[0] == "50%" and shape[1] == "none" and shape[3] and blue > green, shape
        context.close()
    finally:
        restore()


def check_stacked_number_help(browser):
    """The next label stays in sight while typing, after leaving the box and on a retry."""
    control = '$anstypes = array("number","number","number")\n$answer[0]=4\n$answer[1]=7\n$answer[2]=6'
    prompt = "".join('<p><span>%s in mm</span> <span class="stem-entry">$answerbox[%d]</span></p>'
                     % (label, i) for i, label in enumerate(("Estimate", "Predicted height", "Measured height")))
    for size, extra in (("phone", ""), ("laptop", '\n$answerformat[1]="integer"')):
        try:
            database("UPDATE imas_questionset SET qtype='multipart', control='%s', qtext='%s' WHERE id=11"
                     % (control + extra, prompt))
            context, page = open_page(browser, size, "jprice")
            start(page, 4)
            boxes = page.locator(".question input[id^=qn]")
            note = page.locator(".answer-note")
            more = note.locator(".answer-more")
            assert boxes.count() == 3
            for i in range(3):
                box = boxes.nth(i)
                box.focus()
                assert not page.locator("#ehdd").is_visible(), "help covers the following part"
                assert box.evaluate("e => !!document.getElementById(e.getAttribute('aria-describedby'))?.textContent")
                assert more.is_visible()
                if extra:
                    words = note.locator('[role="status"]').inner_text()
                    assert str(i + 1) in words and ("decimal" in words) == (i != 1), words
            boxes.last.evaluate("e => e.blur()")
            assert not page.locator("#ehdd").is_visible(), "the popover returned on blur"
            boxes.first.fill("4")
            boxes.first.press("Tab")
            note.get_by_text("Progress saved", exact=True).wait_for()
            if extra:
                # A click need not focus the step button. Its change still selects the right part.
                boxes.first.focus()
                page.locator(".stem-entry").nth(1).locator(".stem-entry-step").last.evaluate("e => e.click()")
                assert boxes.nth(1).input_value() and "Part 2 · Enter an integer" in said(page)
                assert "decimal" not in said(page)
            boxes.nth(1).focus()
            for _ in range(12):
                page.keyboard.press("Tab")
                if more.evaluate("e => e === document.activeElement"):
                    break
            assert more.evaluate("e => e === document.activeElement")
            page.keyboard.press("Enter")
            help_text = note.locator(".answer-more-text")
            assert help_text.is_visible() and overflow(page) <= 0
            if extra:
                parts = help_text.locator(":scope > div")
                assert parts.count() == 3 and "Part 2" in said(page)
                assert "integer" in parts.nth(1).inner_text() and "decimal" not in parts.nth(1).inner_text()
                assert "decimal" in parts.last.inner_text()
            page.keyboard.press("Escape")
            assert more.get_attribute("aria-expanded") == "false"
            boxes.nth(1).fill("8")
            boxes.last.fill("6")
            answer_button(page).first.click()
            page.locator(".scoreresult:visible", has_text="Partially correct").first.wait_for()
            assert more.is_visible(), "the returned score removed help before the first retry"
            if extra:
                more.press("Enter")
                assert "Part 2" in said(page) and "integer" in said(page)
                more.press("Escape")
            boxes.nth(1).focus()
            assert more.is_visible() and not page.locator("#ehdd").is_visible()
            if extra:
                assert "Part 2 · Enter an integer" in said(page) and "decimal" not in said(page)
            boxes.nth(1).fill("7")
            answer_button(page).first.click()
            page.locator(".scoreresult.correct:visible", has_text="10 of 10").first.wait_for()
            context.close()
        finally:
            restore()


def check_more_about_typing_stays(browser):
    """The help on typing an answer is still a press away when the answer cannot be read, which is when it is needed."""
    try:
        context, page = open_page(browser, "phone", "jprice")
        start(page, 4)
        more = page.locator(".answer-note .answer-more")
        assert more.is_visible()
        page.locator("#qn0").press_sequentially("4//x", delay=40)
        page.locator("#qn0").press("Tab")
        page.get_by_text("We can’t read that.").wait_for()
        assert more.is_visible(), "the help is gone with the first mistake"
        more.click()
        assert page.locator(".answer-more-text").is_visible() and overflow(page) <= 0
        context.close()
    finally:
        restore()


def check_phone_tables_have_an_edge(browser):
    """Where a phone hides a table's headings, its first row closes the frame: rounded corners and a line on every side."""
    for user, path in (("jprice", "/course/gradebook.php?cid=1"), ("rrivera", "/course/gradebook.php?cid=1&stu=6"),
                       ("rrivera", "/course/gradebook.php?cid=1"), ("rrivera", "/course/listusers.php?cid=1")):
        context, page = open_page(browser, "phone", user)
        go(page, path)
        edge = page.evaluate("""() => { const table = document.querySelector('#myTable'), row = [...table.querySelectorAll('tbody tr')].find(e => e.checkVisibility());
            const line = e => { const s = getComputedStyle(e); return [s.borderTopWidth, s.borderLeftWidth, s.borderRightWidth, s.borderBottomWidth].every(w => parseFloat(w) >= 1)
                && s.borderTopLeftRadius !== '0px' && s.borderTopRightRadius !== '0px'; };
            const frames = [table, table.tBodies[0], table.parentElement].filter(line), top = row.getBoundingClientRect().top;
            return frames.map(e => Math.round(top - e.getBoundingClientRect().top)); }""")
        assert edge and min(edge) <= 3, "%s: the table has no top edge at its first row: %s" % (path, edge)
        context.close()


def question_heading(card, width):
    """Keep the question number and the word before it on one line at phone widths."""
    heading = card.locator(".headerpane > strong:first-child").first
    assert heading.evaluate("""el => {
        const r = document.createRange();
        r.selectNodeContents(el);
        return new Set(Array.from(r.getClientRects(), rect => Math.round(rect.y))).size === 1;
    }"""), (width, "the question number wrapped", heading.bounding_box())
    return heading.bounding_box()


def check_score_label_whole(browser):
    """On a phone the score box has its name before it, in the same size as the other words and clear of the box."""
    context, page = open_page(browser, "phone", "rrivera")
    for width in (320, 360, 390):
        page.set_viewport_size({"width": width, "height": 844})
        go(page, "/assess2/gbviewassess.php?cid=1&aid=1&uid=6")
        page.locator(".gb-scorename").first.wait_for()
        page.evaluate("document.fonts.ready")
        assert overflow(page) <= 0
        title = page.locator(".gb-facts > strong").first
        total = page.locator(".gb-facts .gb-total")
        assert title.evaluate("el => el.getBoundingClientRect().height <= parseFloat(getComputedStyle(el).lineHeight) + 1")
        assert total.bounding_box()["y"] >= title.bounding_box()["y"] + title.bounding_box()["height"] - 1
        for card in page.locator(".bigquestionwrap").all():
            heading = question_heading(card, width)
            label, box = card.locator(".gb-scorename"), card.locator(".gb-headbox input").bounding_box()
            if width == 320:
                assert box["y"] >= heading["y"] + heading["height"]
            at = label.bounding_box()
            assert at["x"] + at["width"] <= box["x"] and label.evaluate("e => parseFloat(getComputedStyle(e).fontSize)") >= 15, (width, at, box)
        # The correction belongs under the field, without taking space from the question name.
        card = page.locator("#qwrap1 .bigquestionwrap")
        field = card.locator("#scorebox0")
        start, saved = field.bounding_box(), field.input_value()
        for value in ("x", "11"):
            field.fill(value)
            help_text = card.locator("#scorehelp0")
            help_text.wait_for()
            question_heading(card, width)
            assert overflow(page) <= 0
            assert abs(field.bounding_box()["x"] - start["x"]) <= 1, (width, value)
            assert help_text.evaluate("el => el.scrollWidth <= el.clientWidth")
        field.fill(saved)
    context.close()


def check_review_picked_math(browser):
    """The review dialog renders the original exponent and preserves literal characters in the question name."""
    context, page = open_page(browser, "phone", "rrivera")
    try:
        path = "/course/addquestions2.php?cid=1&aid=4"
        go(page, path)
        boxes = page.locator("#selq tbody input[type=checkbox]")
        qid, other = int(boxes.first.input_value()), int(boxes.last.input_value())
        database(f"UPDATE imas_questionset SET description='Simplify `x^2` & compare <b>' WHERE id={qid}",
                 f"UPDATE imas_questionset SET description='Simplify   `x^2` & compare <b>' WHERE id={other}")
        go(page, path)
        row = page.locator(f"#selq tr:has(input[value='{qid}'])")
        row.locator(".stem-qname mjx-container").first.wait_for()
        row.locator("input[type=checkbox]").check()
        page.locator(f"#selq input[type=checkbox][value='{other}']").check()
        page.set_viewport_size({"width": 320, "height": 844})
        assert overflow(page) <= 0
        page.locator("#stem-review-picks").click()
        picks = page.locator("#stem-picked-questions li button")
        assert picks.count() == 2 and picks.filter(has_text=re.compile(rf"ID {other}$")).count() == 1
        pick = picks.filter(has_text=re.compile(rf"ID {qid}$"))
        assert row.locator(".stem-qtype").text_content().strip(" ·") in pick.text_content()
        pick.locator("mjx-container").first.wait_for()
        assert "& compare <b>" in pick.inner_text() and not pick.locator("b").count()
        assert overflow(page) <= 0
        pick.click()
        assert row.locator("input[type=checkbox]").is_checked()
    finally:
        context.close()
        restore()


def check_picker_groups(browser):
    """A long list of questions stands in groups by type, each with how many it holds, in the list's own order inside a group."""
    for size in ("phone", "laptop"):
        context, page = open_page(browser, size, "rrivera")
        go(page, "/course/addquestions2.php?cid=1&aid=4")
        page.locator("#selq tbody tr.stem-group").first.wait_for()
        rows, groups = page.locator("#selq tbody tr").evaluate_all("""all => all.map(row => [row.classList.contains('stem-group'),
            row.innerText.trim().split('\\n')[0], (row.querySelector('.stem-qtype') || {}).textContent, (row.querySelector('input[type=checkbox]') || {}).value])"""), []
        for heading, words, kind, value in rows:
            if heading:
                groups.append((words, []))
            else:
                groups[-1][1].append((kind.strip(" ·"), int(value)))
        assert len(groups) > 1 and len({name for name, _ in groups}) == len(groups), groups
        for name, inside in groups:
            assert name == "%s (%d)" % (inside[0][0], len(inside)) and len({kind for kind, _ in inside}) == 1, (name, inside)
        assert sum(len(inside) for _, inside in groups) == 15 and overflow(page) <= 0, groups
        assert "answer type" in page.locator(".stem-pick-hint").inner_text()
        review = page.locator("#stem-review-picks")
        assert not review.is_visible()
        boxes = page.locator("#selq tbody input[type=checkbox]")
        boxes.first.check()
        boxes.last.check()
        review.wait_for()
        assert review.bounding_box()["height"] >= 44
        add = page.locator("#addbar .splitbtn > button").first
        order = [add, page.locator("#addbar .dropdown-toggle"), page.locator("#stem-tick-none"), review]
        add.focus()
        assert add.evaluate("el => document.activeElement === el"), size
        for before, after in zip(order, order[1:]):
            first, second = before.bounding_box(), after.bounding_box()
            assert first["y"] + first["height"] <= second["y"] or first["x"] + first["width"] <= second["x"], (size, first, second)
            page.keyboard.press("Tab")
            assert after.evaluate("el => document.activeElement === el"), (size, after)
        review.click()
        dialog = page.get_by_role("dialog", name="Questions you picked")
        picks = dialog.locator("li button")
        assert picks.all_inner_texts() == page.locator("#selq tr:has(input:checked) .stem-qname").all_inner_texts()
        assert picks.count() == 2 and overflow(page) <= 0
        page.keyboard.press("Escape")
        assert review.evaluate("el => document.activeElement === el")
        review.click()
        picks.first.click()
        assert not dialog.is_visible() and boxes.first.evaluate("el => document.activeElement === el")
        assert boxes.first.is_checked() and boxes.last.is_checked()
        page.locator("#stem-tick-none").click()
        assert not review.is_visible() and not page.locator("#selq input:checked").count()
        context.close()


def spreadsheet(rows, hidden=None):
    """A small .xlsx of these rows, as Excel writes one: shared strings, and a first sheet that may be hidden."""
    import io
    import zipfile
    from xml.sax.saxutils import escape
    words = [cell for row in rows for cell in row]
    head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    main = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
    ties = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
    cells, n = [], 0
    for r, row in enumerate(rows, 1):
        cells.append('<row r="%d">' % r)
        for c in range(len(row)):
            cells.append('<c r="%s%d" t="s"><v>%d</v></c>' % (chr(65 + c), r, n))
            n += 1
        cells.append("</row>")
    data = "<worksheet xmlns='%s'><sheetData>%s</sheetData></worksheet>" % (main, "".join(cells))
    other = "<worksheet xmlns='%s'><sheetData><row r='1'><c r='A1' t='inlineStr'><is><t>%s</t></is></c></row></sheetData></worksheet>" % (main, hidden or "")
    sheets = ([(1, ' state="hidden"', other)] if hidden else []) + [(2, "", data)]
    out = io.BytesIO()
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as book:
        book.writestr("[Content_Types].xml", head + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>')
        book.writestr("xl/workbook.xml", head + '<workbook xmlns="%s" xmlns:r="%s"><sheets>%s</sheets></workbook>' % (main, ties, "".join(
            '<sheet name="S%d" sheetId="%d"%s r:id="rId%d"/>' % (at, at, state, at) for at, state, _ in sheets)))
        book.writestr("xl/_rels/workbook.xml.rels", head + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">%s</Relationships>'
                      % "".join('<Relationship Id="rId%d" Type="%s/worksheet" Target="worksheets/sheet%d.xml"/>' % (at, ties, at) for at, _, _ in sheets))
        book.writestr("xl/sharedStrings.xml", head + '<sst xmlns="%s">%s</sst>' % (main, "".join("<si><t>%s</t></si>" % escape(word) for word in words)))
        for at, _, text in sheets:
            book.writestr("xl/worksheets/sheet%d.xml" % at, head + text)
    return out.getvalue()


def check_names_from_a_spreadsheet(browser):
    """An .xlsx is read in the browser: the names of its first sheet that is shown fill the box, as from a .csv, and nothing
    is sent. An old .xls and a broken file say what to do. The box shows that a file can be dropped on it."""
    context, page = open_page(browser, "laptop", "nalvarez")
    go(page, "/course/addstudents.php?cid=2")
    assert page.locator(".stem-names-drop").is_visible(), "nothing shows where a file can be dropped"
    room = page.evaluate("""() => { const box = document.querySelector('#names'), s = getComputedStyle(box), drop = document.querySelector('.stem-names-drop');
        return drop.getBoundingClientRect().top - box.getBoundingClientRect().top - parseFloat(s.paddingTop) - 2 * parseFloat(s.lineHeight); }""")
    assert room >= 0, "the place to drop a file covers the example names by %d px" % -room
    sent = []
    page.on("request", lambda request: sent.append(request.url))
    names, chosen = page.locator("#names"), page.locator(".stem-names-file input[type=file]")
    kind = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
    for rows, hidden, want in (([["Last name", "First name", "Period"], ["De La Cruz", "Mia", "3"], ["Nguyen", "Theo", "3"]], None, ("Mia", "De La Cruz")),
                               ([["Student"], ["Lopez, Ana"], ["Smith & Sons, Ben"]], "Not This One", ("Ana", "Smith & Sons"))):
        names.fill("")
        chosen.set_input_files({"name": "class.xlsx", "mimeType": kind, "buffer": spreadsheet(rows, hidden)})
        page.wait_for_function("document.getElementById('names').value !== ''")
        page.get_by_role("button", name="Add 2 students").wait_for()
        assert "Not This One" not in names.input_value() and "name" not in names.input_value().lower(), names.input_value()
        assert all(part in names.input_value() for part in want), names.input_value()
    before = names.input_value()
    for name, told in (("old.xls", b"\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" + b"\0" * 600), ("cut.xlsx", spreadsheet([["Ana Lopez"]])[:200])):
        chosen.set_input_files({"name": name, "mimeType": "application/octet-stream", "buffer": told})
        page.get_by_role("alert").filter(has_text="pick CSV").wait_for()
        assert names.input_value() == before, name + ": the box was emptied"
    assert not sent, "a file with names left the browser: %s" % sent
    context.close()


def check_gradebook_sorts_and_shows(browser):
    """On a laptop too the gradebook shows one assignment and sorts from the lists over it; the headings that sort say so, and
    an assignment's points come with the pointer."""
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/gradebook.php?cid=1")
    heads = page.locator("#myTable thead th:visible")
    assert heads.first.get_attribute("aria-sort") == "ascending", "nothing says that the names are in order"
    arrows = page.evaluate("""() => [...document.querySelectorAll('#myTable thead th.tsortable')].filter(e => e.checkVisibility()).map(th =>
        [th, ...th.querySelectorAll('*')].some(e => /[\\u2191\\u2193\\u2195]/.test(getComputedStyle(e, '::after').content)))""")
    assert len(arrows) == 6 and all(arrows), arrows
    for head in heads.all()[2:]:
        assert "pts" not in head.inner_text() and " pts" in head.locator("[title]").first.get_attribute("title"), head.inner_text()
    assert heads.nth(1).inner_text().split() == ["Grade", "so", "far"], heads.nth(1).inner_text()
    assert "so far" not in page.locator("#myTable tbody").inner_text(), "said again in the rows"
    show, sort = page.locator("label:visible > #stem-gb-pick"), page.locator("label:visible > #stem-gb-sort")
    show.select_option(label="Slope and intercept quiz")
    assert heads.count() == 3 and "Slope" in heads.nth(2).inner_text() and overflow(page) <= 0, heads.all_inner_texts()
    show.select_option(index=0)
    assert heads.count() == 6
    sort.select_option(label="Lowest first")
    first = page.locator("#myTable tbody tr").first
    assert "Whitfield" in first.inner_text() and heads.nth(1).get_attribute("aria-sort") == "ascending", first.inner_text()
    page.get_by_role("button", name="Name", exact=True).click()
    page.wait_for_function("document.getElementById('stem-gb-sort').value === 'name'")
    page.get_by_role("button", name="Sort Slope and intercept quiz").click()
    page.wait_for_function("document.getElementById('stem-gb-sort').value === ''")
    context.close()


def check_home_has_the_class_tabs(browser):
    """A student with one class has its Grades and Messages at home too; with more classes, or none, there are none to choose."""
    try:
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "jprice")
            go(page, "/index.php")
            nav = page.locator("nav a:visible, #navlistcont a:visible")
            assert {"Assignments", "Grades", "Messages"} <= {word.strip() for word in nav.all_inner_texts()}, nav.all_inner_texts()
            label = "Class pages for Algebra 1 - Period 3"
            assert page.locator("#navlistcont").get_attribute("aria-label") == label
            page.get_by_role("link", name="Grades", exact=True).first.click()
            page.wait_for_url("**/course/gradebook.php?cid=1*")
            assert page.locator("#navlistcont").get_attribute("aria-label") == label
            go(page, "/course/course.php?cid=2")
            assert "not enrolled" in page.locator("body").inner_text()
            assert page.locator("#navlistcont").get_attribute("aria-label") == "Class pages"
            assert "Algebra 1 - Period 5" not in page.locator(".stem-workspace-bar").inner_html()
            context.close()
        database("INSERT INTO imas_students (userid,courseid,section) VALUES (4,2,'')")
        context, page = open_page(browser, "laptop", "jprice")
        go(page, "/index.php")
        assert page.get_by_role("link", name="Grades", exact=True).count() == 0, "with two classes nobody knows whose grades"
        context.close()
    finally:
        restore()


def check_setup_steps_and_draft(browser):
    """The three steps of a new class stay in sight on the pages that finish one, and work nobody can see yet says so on its own
    pages and in the class."""
    try:
        context, page = open_page(browser, "phone", "nalvarez")
        go(page, "/course/addstudents.php?cid=2")
        page.locator("#names").fill("Ana Lopez\nCarter, Ben")
        page.get_by_role("button", name="Add 2 students").click()
        steps = page.locator(".stem-setup-steps li, ol.stem-steps li")
        steps.first.wait_for()
        assert steps.count() == 3 and overflow(page) <= 0, steps.all_inner_texts()
        clear = """() => { const line = document.querySelector('.stem-steps-line').getBoundingClientRect(), all = [...document.querySelectorAll('.midwrapper :is(a, button, table, p)')]
            .filter(e => e.checkVisibility() && !e.closest('.stem-steps-line')).map(e => e.getBoundingClientRect());
            return Math.min(...all.map(r => Math.max(line.top - r.bottom, r.top - line.bottom)).filter(gap => gap > -line.height)); }"""
        for width in (390, 1280):
            page.set_viewport_size({"width": width, "height": 844})
            assert page.evaluate(clear) >= 12, "%d: the steps touch what is beside them: %s" % (width, page.evaluate(clear))
        context.close()
        database("UPDATE imas_assessments SET avail=0 WHERE id=4")
        context, page = open_page(browser, "phone", "rrivera")
        for path in ("/course/addquestions2.php?cid=1&aid=4", "/course/course.php?cid=1"):
            go(page, path)
            tag = page.locator(".stem-draft")
            assert tag.count() == 1 and tag.inner_text() == "Draft, students can’t see it yet" and tag.is_visible() and overflow(page) <= 0, path
        context.close()
        context, page = open_page(browser, "phone", "jprice")
        go(page, "/course/course.php?cid=1")
        assert "Draft" not in page.locator(".midwrapper").inner_text(), "a student is told about a draft"
        context.close()
    finally:
        restore()


def check_practice_said_on_the_card(browser):
    """Where a missing assignment can be practised, its card says that this changes no grade."""
    context, page = open_page(browser, "phone", "jprice")
    for path in ("/index.php", "/course/course.php?cid=1"):
        go(page, path)
        card = page.locator(".midwrapper li", has=page.get_by_role("link", name=re.compile("^Practice")))
        assert card.count() == 1 and "Practice doesn’t change your grade" in card.inner_text(), (path, card.all_inner_texts())
        assert "extension" in card.inner_text(), (path, card.inner_text())
    context.close()


def check_missed_work_options(browser):
    """Offer a LatePass check before practice, including after a personal deadline. Just looking must spend nothing."""
    try:
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid=4",
                 "UPDATE imas_assessments SET allowlate=11,enddate=UNIX_TIMESTAMP()-3600 WHERE id=2")
        context, page = open_page(browser, "phone", "jprice")
        paths = ("/index.php", "/course/course.php?cid=1")
        card = page.locator(".stem-missed li", has_text="Explain your reasoning")
        check = card.get_by_role("link", name=re.compile("^Check LatePass"))
        for path in paths:
            go(page, path)
            assert "practice can block your LatePass" in card.inner_text(), path
            assert check.is_visible() and check.bounding_box()["height"] >= 44 and overflow(page) <= 0
            assert card.locator(".stem-card-main").inner_text().startswith("Check LatePass")
            assert card.get_by_role("link", name=re.compile("^Practice")).is_visible()
            assert card.get_by_role("link", name=re.compile("^Ask for more time")).is_visible()
            check.tap()
            page.wait_for_url("**/course/redeemlatepass.php?cid=1&aid=2")
            assert page.locator("form [name=confirm]").count() and page.get_by_role("button", name="Use LatePass").is_visible()
            assert database(ask="SELECT latepass FROM imas_students WHERE courseid=1 AND userid=4") == [[3]]
            assert database(ask="SELECT COUNT(*) FROM imas_exceptions WHERE userid=4 AND itemtype='A' AND assessmentid=2") == [[0]]
        # The pass confirmation page refuses a pass that can no longer improve the score.
        database("UPDATE imas_assessments SET exceptionpenalty=100,exceptionpenaltyinterval=0 WHERE id=2")
        go(page, paths[0])
        assert not check.count() and "extension" in card.inner_text()
        database("INSERT INTO imas_exceptions (userid,assessmentid,itemtype,startdate,enddate)"
                 " VALUES (4,2,'A',0,UNIX_TIMESTAMP()+3600)")
        go(page, paths[0])
        assert not card.count() and page.locator(".stem-todo-work", has_text="Explain your reasoning").is_visible()
        database("UPDATE imas_assessments SET exceptionpenalty=0 WHERE id=2",
                 "UPDATE imas_exceptions SET enddate=UNIX_TIMESTAMP()-60 WHERE userid=4 AND assessmentid=2 AND itemtype='A'")
        go(page, paths[0])
        assert check.is_visible(), "no LatePass choice after the personal deadline"
        database("UPDATE imas_courses SET msgset=2 WHERE id=1")
        go(page, paths[0])
        assert check.is_visible() and "Ask your teacher" in card.inner_text()
        database("UPDATE imas_exceptions SET exceptionpenalty=100,exceptionpenaltyinterval=0 "
                 "WHERE userid=4 AND assessmentid=2 AND itemtype='A'")
        go(page, paths[0])
        assert not check.count() and "Ask your teacher for an extension" in card.inner_text()
        database("UPDATE imas_students SET latepass=0 WHERE userid=4 AND courseid=1")
        for path in paths:
            go(page, path)
            assert "Ask your teacher for an extension" in card.inner_text() and not check.count()
            assert not card.locator("a[href*='msgs/']").count() and overflow(page) <= 0
        context.close()
    finally:
        restore()


def check_missed_work_limits(browser):
    """A pass cannot restart a timer or move a deadline beyond the end of class."""
    try:
        database("UPDATE imas_students SET latepass=3 WHERE courseid=1 AND userid=4",
                 "UPDATE imas_assessments SET ver=1,timelimit=60,allowlate=11,enddate=UNIX_TIMESTAMP()-3600 WHERE id=2",
                 "INSERT INTO imas_assessment_sessions (userid,assessmentid,agroupid,lti_sourcedid,questions,seeds,scores,"
                 "attempts,lastanswers,reattempting,starttime,endtime,timeontask,bestseeds,bestscores,bestattempts,"
                 "bestlastanswers,reviewseeds,reviewscores,reviewattempts,reviewlastanswers,reviewreattempting,feedback,ver) "
                 "VALUES (4,2,0,'','6','1','-1','0','','',UNIX_TIMESTAMP()-7200,0,'0','1','-1','0','','','','','','','',1)")
        context, page = open_page(browser, "phone", "jprice")
        path = "/course/course.php?cid=1"
        card = page.locator(".stem-missed li", has_text="Explain your reasoning")
        check = card.locator("a[href*='redeemlatepass']")
        go(page, path)
        assert card.is_visible() and not check.count(), "an expired timer offers a pass"
        database("UPDATE imas_assessments SET timelimit=0 WHERE id=2")
        go(page, path)
        assert check.is_visible(), "the same work without a timer can still be extended"
        database("UPDATE imas_courses SET enddate=UNIX_TIMESTAMP()-1800 WHERE id=1")
        for end in ("UNIX_TIMESTAMP()-3600", "2000000000"):
            database("UPDATE imas_assessments SET enddate=" + end + " WHERE id=2")
            go(page, path)
            assert card.is_visible() and not check.count(), "no extension is possible after the class ends"
        context.close()
    finally:
        restore()


def check_phone_results_have_both_buttons(browser):
    """In a list of who has not finished, writing to a student and giving more time are buttons under the name, on a phone too."""
    context, page = open_page(browser, "phone", "rrivera")
    for width in (360, 390):
        page.set_viewport_size({"width": width, "height": 844})
        go(page, "/course/isolateassessgrade.php?cid=1&aid=1")
        for row in page.locator(".stem-who li:has(> a):has(> .stem-help-do)").all():
            row.scroll_into_view_if_needed()
            assert row.evaluate("""row => {
                const r = row.getBoundingClientRect(), a = row.querySelector('a');
                return [1, 22, 43].every(dy =>
                    document.elementFromPoint(r.left + 30, r.top + dy)?.closest('a') === a);
            }"""), (width, "the name has less than 44px above the actions")
        for name in ("Message", "Give more time"):
            ways = page.locator(".stem-help-do > *:visible", has_text=name)
            assert ways.count() == 2 and all(one.bounding_box()["height"] >= 44 for one in ways.all()), (width, name, ways.count())
            for way in ways.all():
                way.scroll_into_view_if_needed()
                assert way.evaluate("""a => {
                    const r = a.getBoundingClientRect();
                    return a.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2));
                }"""), (width, name, "the row covers its action")
        finished = page.locator(".stem-who-finished li").first
        finished.scroll_into_view_if_needed()
        assert finished.evaluate("""row => {
            const r = row.getBoundingClientRect();
            return document.elementFromPoint(r.right - 8, r.top + 8)?.closest('a') === row.querySelector('a');
        }"""), "the score end of the row does not open the work"
        assert overflow(page) <= 0, width
    context.close()


def main():
    wanted = sys.argv[1:]
    checks = [(name, run) for name, run in globals().items() if name.startswith("check_")
              and (not wanted or name in wanted)]
    failed = []
    with sync_playwright() as p:
        browser = p.chromium.launch()
        for name, run in checks:
            try:
                run(browser)
                print("PASS", name, flush=True)
            except Exception as error:
                failed.append(name)
                print("FAIL", name, str(error).splitlines()[0] if str(error) else "", flush=True)
                traceback.print_exc()
        browser.close()
    print("%d passed, %d failed" % (len(checks) - len(failed), len(failed)))
    sys.exit(1 if failed or not checks else 0)


if __name__ == "__main__":
    main()
