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
from urllib.parse import urlencode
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
    """The Menu holds the account actions; on a phone it also holds the class tabs that don't fit."""
    for user, grades in (("rrivera", "Gradebook"), ("jprice", "Grades")):
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, user)
            go(page, "/course/course.php?cid=1")
            where = "%s %s" % (user, size)
            tabs = page.locator("#navlist a:visible").all_inner_texts()
            assert "Class" in tabs and grades in tabs, "%s: tabs are %s" % (where, tabs)
            assert ("Students" in tabs) == (user == "rrivera"), "%s: tabs are %s" % (where, tabs)
            page.locator("details.stem-menu > summary").click()
            menu = page.locator("details.stem-menu li a:visible").all_inner_texts()
            menu = [item.strip() for item in menu]
            assert menu[-1] == "Sign out" and "Report an issue" in menu and "Account settings" in menu, \
                "%s: menu is %s" % (where, menu)
            assert ("Messages" in menu) == (size == "phone") and ("Messages" in tabs) == (size == "laptop"), \
                "%s: Messages is in the wrong place" % where
            assert overflow(page) <= 0, where + ": the open menu overflows the screen"
            page.keyboard.press("Escape")
            assert page.locator("details.stem-menu[open]").count() == 0, where + ": Escape left the menu open"
            page.locator("details.stem-menu > summary").click()
            page.mouse.click(5, SIZES[size][1] - 5)  # a blank corner, away from the open menu
            assert page.locator("details.stem-menu[open]").count() == 0, where + ": a click outside left it open"
            context.close()


def check_no_repeated_links(browser):
    """The class page's "Class tools" do not repeat the header."""
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    page.locator(".stem-class-tools > summary").click()
    side = page.locator(".stem-class-tools .stem-tool-panel").inner_text()
    for word in ("Roster", "Gradebook", "Messages", "Forums", "Calendar", "Log Out"):
        assert word not in side, "Class tools still list " + word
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
    assert page.locator("details.stem-menu a", has_text="Class Map").is_visible(), "no Class Map in the Menu"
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
            # past due and never started is listed apart, so it is not mistaken for work that can be done
            missed = ["Explain your reasoning"] if user == "jprice" else []
            assert page.locator(".stem-missed-name").all_inner_texts() == missed, "%s %s: wrong past due" % (user, path)
            listed = page.locator("#centercontent .item .title").all_inner_texts()
            for name in names + missed:
                assert not any(name in row for row in listed), "%s %s: %s is listed twice" % (user, path, name)
            if user == "jprice":
                said = page.locator(".stem-comments a").all_inner_texts()
                assert said == ["Linear equations practice"], "%s: %s" % (path, said)
            assert overflow(page) <= 0, "%s %s: wider than the screen" % (user, path)
        page.locator(".stem-todo li a").first.click()
        page.locator("button", has_text=re.compile(r"^\s*(Start|Resume|Continue)\s*$")).first.wait_for()
        context.close()


def check_status_words(browser):
    """The class page says in words where each assignment stands."""
    expected = {"jprice": ["All questions answered \u00b7 Score 80%", "Not started"],
                "nkim": ["Started: 3 of 5 answered", "Waiting for your teacher to grade it"],
                "pnair": ["Started: 2 of 4 answered"]}
    for user, words in expected.items():
        context, page = open_page(browser, "laptop", user)
        go(page, "/course/course.php?cid=1")
        # work still to do says where it stands on its To do card, the rest on its row below
        shown = " | ".join(page.locator(".stem-status, .stem-todo-meta").all_inner_texts())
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
    assert [text[:10] for text in page.locator(".stem-work-grade").all_inner_texts()] == ["4 to grade"], "what waits is not beside its assignment"
    page.locator("#centercontent").get_by_role("link", name="Slope and intercept quiz", exact=True).click()
    page.locator(".stem-who").wait_for()
    assert overflow(page) <= 0, "results page wider than the screen"
    groups = {key: page.locator(".stem-who-%s dd" % key).inner_text() for key in ("finished", "started", "none")}
    assert "Maya Chen" in groups["finished"], groups
    assert "Priya Nair" in groups["started"] and "2 of 4" in groups["started"], groups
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
    context.close()


def check_may_need_help(browser):
    """The teacher sees who is struggling, and why, on the class page and the gradebook."""
    context, page = open_page(browser, "phone", "rrivera")
    for path in ("/course/course.php?cid=1", "/course/gradebook.php?cid=1"):
        go(page, path)
        assert not page.locator(".stem-help li").first.is_visible(), "the list pushes the class's work off a phone's screen: " + path
        page.locator(".stem-help > summary").click()
        rows = page.locator(".stem-help li").all_inner_texts()
        assert len(rows) == 2 and "Sam Whitfield" in rows[0] and "Devon Brooks" in rows[1], (path, rows)
        rule = page.locator("details.stem-help-rule")
        assert not rule.locator("p").is_visible(), "the listing rule is open before anyone asks: " + path
        assert "2 missing" in rows[0] and "low scores on graded work" in rows[1], (path, rows)
        assert overflow(page) <= 0, path + ": wider than the screen"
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
    assert page.get_by_role("link", name="Grade work (4 waiting)").count() == 1, "the gradebook does not say what waits"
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
    shown = page.locator("#myTable tbody td:visible")
    assert shown.count() == 0, "the wide table's cells are in the list"
    # one assignment at a time
    page.locator("#stem-gb-pick").select_option(label="Explain your reasoning")
    assert shown.count() == 9 and shown.filter(has_text="To grade").count() == 4, "unscored answers look like zeros: %s" % shown.all_inner_texts()
    assert shown.filter(has_text="Missing").count() == 3 and overflow(page) <= 0, shown.all_inner_texts()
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
    assert page.locator("#myTable tbody td", has_text="To grade").count() == 4, "unscored answers look like zeros"
    assert page.get_by_role("link", name="Grade work (4 waiting)").count() == 1, "the gradebook does not say what waits"
    assert overflow(page) <= 0, "the page itself scrolls sideways"
    sam = page.locator("#myTable tbody tr", has_text="Whitfield")
    assert sam.locator(".stem-missing").count() == 2, "past-due work not turned in does not say Missing"
    assert page.get_by_role("button", name="Sort Linear equations practice").count() == 1, "sorting lost the column's name"
    averages = page.locator("#myTable tr", has_text="Averages")
    assert averages.locator("td", has_text="after grading").count() == 1, "an average counts ungraded answers as 0"
    # Score colors: red under 60%, green from 80%. The averages have decimals: 32.9 of 50 is 66%, 25 of 40 is 63%
    page.evaluate("conditionalColor('myTable', 0, 60, 80)")
    color = lambda who, title: page.evaluate("""([who, title]) => {
        const col = [...document.querySelectorAll('#myTable thead tr:first-child th')].findIndex(th => th.textContent.includes(title));
        const row = [...document.querySelectorAll('#myTable tbody tr')].find(tr => tr.textContent.includes(who));
        return getComputedStyle(row.cells[col]).backgroundColor; }""", [who, title])
    red, green, plain = "rgb(255, 153, 153)", "rgb(153, 255, 153)", "rgb(255, 255, 255)"
    for who, title, want in (("Averages", "Linear equations", plain), ("Averages", "Slope and intercept", plain),
                             ("Chen", "Linear equations", green), ("Brooks", "Linear equations", red),
                             ("Bello", "Total", plain), ("Chen", "Total", green), ("Brooks", "Total", red)):
        assert color(who, title) == want, "score color of %s, %s: %s" % (who, title, color(who, title))
    # "2 of 4 answered" is a 0 so far, so it sorts with the zeros and not as a 2
    for click in range(2):  # highest first: Nair's 0 so far ties with Brooks's 0 and stays below it
        page.get_by_role("button", name="Sort Slope and intercept quiz").click()
    names = page.locator("#myTable tbody tr").evaluate_all("rows => rows.map(row => row.cells[0].textContent.trim())")
    place = {who: next(i for i, name in enumerate(names) if who in name) for who in ("Bello", "Brooks", "Nair", "Kim")}
    assert place["Kim"] < place["Brooks"] < place["Nair"] < place["Bello"], names
    page.locator("#myTable tbody tr", has_text="Brooks").get_by_role("link", name="Brooks, Devon").click()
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
            page.get_by_role("button", name="Select", exact=True).click()
        assert tick_all.is_visible() == (size == "phone"), "%s: select all is missing or shown twice" % size
        go(page, "/course/addquestions2.php?cid=1&aid=3")
        assert page.get_by_role("link", name="Make a copy to edit").count() == 1, "locked questions offer no copy"
        assert page.locator(".breadcrumb").inner_text().endswith("> Slope and intercept quiz"), \
            "the trail does not name the assignment"
        context.close()


def check_grading_list(browser):
    """The teacher gets a ready list of answers to grade, and each opens with a way back to it."""
    context, page = open_page(browser, "phone", "rrivera")
    go(page, "/course/course.php?cid=1")
    page.get_by_role("link", name="Grade work (4 waiting)").click()
    rows = page.locator(".stem-waiting li")
    rows.first.wait_for()
    assert rows.count() == 4 and "Priya Nair" in " ".join(rows.all_inner_texts()), rows.all_inner_texts()
    assert overflow(page) <= 0, "the list is wider than the screen"
    page.get_by_role("link", name="Grade 4 answers").click()
    page.wait_for_url("**/gbviewassess.php?*from=waiting")
    page.locator(".breadcrumb a", has_text="To grade").click()
    page.wait_for_url("**/course/report-ungraded.php?cid=1")
    page.get_by_text("Find other work or change a score").click()
    page.get_by_label("An assessment score of zero").check()
    page.get_by_role("button", name="Search submissions").click()
    page.locator("#grade-search-results li").first.wait_for()
    context.close()
    context, page = open_page(browser, "laptop", "jprice")
    go(page, "/course/course.php?cid=1")
    assert page.locator(".stem-grade-now").count() == 0, "a student sees the grading link"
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
        assert first.startswith("Save and grade next"), "saving and moving on is not the first button: " + first
        assert overflow(page) <= 0, "the grading screen is wider than the screen"
        for typo in ("8/10", "eight"):
            box.fill(typo)
            page.get_by_text("Enter a number").wait_for()
            assert page.get_by_role("button", name="Save Changes").is_disabled(), "a typo can be saved as 0"
        box.fill("0")
        page.get_by_role("button", name="Save and grade next").click()
        page.wait_for_url("**uid=7&from=waiting&of=*")
        box.wait_for()
        left = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", page.locator(".gb-left").inner_text())
        assert re.match("1 of [3-9] graded", left), "no count of how far along grading is: " + left
        box.fill("8")
        page.locator(".scoredetails .fbbox").first.click()
        page.keyboard.type("Good reasoning.")
        page.get_by_role("button", name="Save Changes").click()
        page.locator(".gb-saved", has_text="left.").wait_for()
        said = page.locator(".gb-saved").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")
        assert re.match("Saved. 2 of [4-9] graded, [2-7] left.", said), "saving does not say how far along: " + said
        assert page.locator(".gb-todo").count() == 0, "still marked ungraded after saving"
        assert "2 of " in page.locator(".gb-left").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), ""), \
            "the count does not move when the score is saved"
        assert page.get_by_role("button", name=re.compile("^Grade next:")).count() == 1, "nothing left to save, but asked to"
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
        page.get_by_role("button", name="Save Changes").click()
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
                save = page.get_by_role("button", name="Save Changes").first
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
        page.locator(".scoredetails .fbbox").first.click()
        page.keyboard.type("Good start.")
        page.get_by_role("button", name="Save Changes").click()

    try:
        restore()
        others = database(ask=everyone)
        attempts = record(2, 7)[2]
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, screen)
        grade(page)
        page.locator(".gb-saved", has_text="left.").wait_for()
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
                assert re.search("Still saving .*[678].* s", page.locator(".gb-savebar").inner_text()), page.locator(".gb-savebar").inner_text()
                assert page.get_by_role("button", name="Try again").count() == 0, "asked to send it again too soon"
                page.clock.run_for(10000)
            page.get_by_role("button", name="Try again").click()
            page.locator(".gb-saved", has_text="left.").wait_for()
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
            rows = page.locator("#qform table.gbstu:not(.gbtot) tbody tr")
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
            page.get_by_role("button", name="Next", exact=True).click()
            page.wait_for_url("**stu=*")
            page.wait_for_function("document.querySelector('h1').textContent !== 'Devon Brooks'")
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
                page.get_by_role("button", name="Edit offline scores").click()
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
        page.get_by_role("button", name="Save Changes").click()
        page.locator(".gb-saved", has_text="Saved").wait_for()
        assert float(record(1, 6)[0]) == 30, record(1, 6)[0]

        # another save, a slow one: the override waits like the scores do
        page.hold = True
        page.locator("#scorebox1").fill("4")
        page.get_by_role("button", name="Save Changes").click()
        page.wait_for_function("document.querySelector('.gb-savebar').textContent.includes('Saving')")
        override.evaluate("box => box.focus()")
        page.keyboard.type("5")
        assert override.input_value() == "30" and override.evaluate("box => box.closest('[inert]') !== null"), \
            "an override can be typed into a save on its way"
        assert "Saving" in page.locator(".gb-savebar").inner_text(), "the save is forgotten"
        page.hold = False
        held.pop().continue_()
        page.locator(".gb-saved", has_text="Saved").wait_for()
        override.fill("35")
        assert "Not saved yet" in page.locator(".gb-saved").inner_text() or "changed" in page.locator(".gb-saved").inner_text(), \
            "a typed override looks saved"
        leave("a changed override")
        override.press("Enter")
        page.locator(".gb-saved", has_text="Saved").wait_for()
        assert float(record(1, 6)[0]) == 35, record(1, 6)[0]

        page.locator("#scorebox0").fill("ten")
        leave("a score that is not a number")
        page.locator("#scorebox0").fill("10")
        del asked[:]
        page.evaluate("setTimeout(() => { location.href = '../course/gradebook.php?cid=1'; }, 0)")
        page.wait_for_url("**/course/gradebook.php?cid=1")
        assert asked == [], "a warning with nothing to lose"

        # Enter once more after a save changes nothing, on the screen or in the record
        go(page, "/assess2/gbviewassess.php?cid=1&aid=2&uid=7")
        page.locator("#scorebox0").fill("7")
        page.locator("#scorebox0").press("Enter")
        page.locator(".gb-saved", has_text="left.").wait_for()
        before = record(2, 7)
        page.locator("#scorebox0").press("Enter")
        page.wait_for_timeout(500)
        said = page.locator(".gb-saved").inner_text()
        assert "Saved." in said and "left." in said and record(2, 7) == before, said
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
                boxes = [box.bounding_box() for box in picks.all()]
                assert len(boxes) == 2 + sections and overflow(page) <= 0, (width, sections, boxes)
                assert abs(boxes[-1]["y"] - boxes[-2]["y"]) < 2, "%d: the order drops to its own line" % width
                assert all(box["height"] <= 60 for box in boxes), "%d: a label breaks: %s" % (width, boxes)
                links = page.locator(".stem-gb-ways a:visible")
                assert links.count() == 0, "links before an assignment is chosen"
                for name, words, lead in (("Linear equations practice", ["Everyone's results"], "isolateassessgrade.php"),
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
        page.get_by_role("button", name="Add students").click()
        page.get_by_text("Nobody was added yet").wait_for()
        assert "Ana Lopez" in page.get_by_label("Type or paste").input_value(), "the typed list is lost"
        page.get_by_label("Type or paste").fill("Ana Lopez\nCarter, Ben")
        page.get_by_role("button", name="Add students").click()
        page.locator(".stem-added-count", has_text="Added 2 students").wait_for()
        asked = []
        page.once("dialog", lambda dialog: (asked.append(dialog.message), dialog.dismiss()))
        page.locator(".stem-workspace-bar").get_by_role("link", name="Class", exact=True).click()
        assert asked and page.locator(".stem-added").count() == 1, "leaving loses the passwords without asking"
        rows = [row.split() for row in page.locator(".stem-added tbody tr").all_inner_texts()]
        assert len(rows) == 2 and overflow(page) <= 0, rows
        username = page.locator(".stem-added td.pii-username").first.inner_text()
        password = page.locator(".stem-added td.pii-security").first.inner_text()
        go(page, "/course/addstudents.php?cid=2")
        page.get_by_label("Type or paste").fill("Ana Lopez")
        page.get_by_role("button", name="Add students").click()
        page.get_by_text("Already in this class").wait_for()
        go(page, "/course/listusers.php?cid=2")
        assert page.locator("#myTable tbody tr").count() == 2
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


def check_create_assignment(browser):
    """A teacher goes from the class page to an assigned homework; nobody else can assign it."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "nalvarez")
            go(page, "/course/course.php?cid=2&folder=0")
            page.get_by_role("link", name="New assignment").first.click()
            page.get_by_label("Assignment name").fill("Friday practice")
            box = page.get_by_role("button", name="Next: add questions").first.bounding_box()
            assert box["y"] + box["height"] <= SIZES[size][1], "%s: the next step is off the screen %s" % (size, box)
            page.get_by_text("More settings").click()
            assert page.locator("input[name=duedate]:visible, input[name=edate]:visible").count() == 1, "two due dates"
            assert not page.locator("input[name=avail]").first.is_visible()
            later = size == "laptop"
            if later:  # a teacher who picks a later opening day keeps it
                page.get_by_label("Right away").uncheck()
                page.locator("input[name=sdate]").fill((date.today() + timedelta(days=2)).isoformat())
            page.get_by_role("button", name="Next: add questions").first.click()
            assign = page.locator("form.stem-assign button[type=submit]")
            assert assign.is_disabled(), "an empty assignment can be assigned"
            library = page.locator("#potential-questions")
            assert not assign.is_visible(), "assigning is offered before there are questions"
            step = page.locator(".stem-steps li[aria-current=step] strong")
            assert step.inner_text() == "Pick questions", step.inner_text()
            assert not page.get_by_role("link", name="Browse question library").is_visible()
            for index in range(3):
                page.locator("#selq tbody input[type=checkbox]").nth(index).check()
            page.get_by_role("button", name="Add selected questions").click()
            page.get_by_text("Questions added.").wait_for()
            assert page.get_by_label("Due time").input_value() == "23:59", "not due at the end of the day"
            assert assign.is_enabled() and assign.is_visible()
            assert assign.bounding_box()["y"] < library.bounding_box()["y"], "assigning is left under the library"
            assert step.inner_text() == "Check the due date", step.inner_text()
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
            assert page.get_by_text("Students can't see this yet").is_visible(), "assigned without the token"
            wanted = date.today() + timedelta(days=30)
            due.fill(wanted.isoformat())
            page.get_by_role("button", name="Assign to students").click()
            done = page.locator(".stem-done")
            done.wait_for()
            said = done.inner_text().replace(chr(0xa0), " ")  # a date keeps to one line
            assert "Friday practice" in said and wanted.strftime("%a, %b ") + str(wanted.day) in said, said
            assert ("first see it" in said) == later, said
            assert "Assigned" in said and "Add students so they can see it." in said, said
            assert overflow(page) <= 0, size
            context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_question_picker(browser):
    """The first question to tick is on the first screen; a click on its row ticks it; every way in still works."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "nalvarez")
            page.context.route(re.compile(r"cdnjs|jsdelivr|unpkg|googleapis"), lambda route: route.abort())
            go(page, "/course/addassessment2.php?cid=2&block=0")
            page.get_by_label("Assignment name").fill("Friday practice")
            page.get_by_role("button", name="Next: add questions").first.click()
            rows = page.locator("#selq tbody tr")
            rows.first.wait_for()
            boxes = page.locator("#selq tbody input[type=checkbox]")
            assert boxes.first.bounding_box()["y"] < min(SIZES[size][1], 800), "%s: %s" % (size, boxes.first.bounding_box())
            add = page.get_by_role("button", name="Add selected questions")
            page.get_by_text("Tick some first").wait_for()
            assert add.is_disabled()
            rows.nth(1).locator(".stem-qtext").click()
            page.get_by_text("1 ticked").wait_for()
            assert boxes.nth(1).is_checked() and add.is_enabled()
            boxes.nth(1).uncheck()
            page.get_by_text("Tick some first").wait_for()
            assert add.is_disabled(), "nothing is ticked, yet it can be added"
            page.get_by_label("Select all").check()
            assert boxes.count() == page.locator("#selq tbody input:checked").count() > 10
            page.get_by_label("Select all").uncheck()

            rows.first.locator(".dropdown-toggle").click()
            menu = rows.first.locator(".dropdown-menu").bounding_box()
            assert menu["x"] >= 0 and menu["x"] + menu["width"] <= SIZES[size][0], "%s: menu %s" % (size, menu)
            page.keyboard.press("Escape")
            page.get_by_role("link", name="Write your own").click()
            page.locator("#quick-question :is(textarea, select, input):visible").first.wait_for()
            assert overflow(page) <= 0, size
            page.locator("#search").fill("tickets")
            page.get_by_role("button", name="Search", exact=True).click()
            page.wait_for_function("document.querySelectorAll('#selq tbody tr').length < 5")
            assert "movie tickets" in rows.first.inner_text(), rows.first.inner_text()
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
            page.get_by_label("Hidden").check()
            due.fill(wanted.isoformat())
            page.get_by_role("button", name="Save Changes").click()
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
            restore()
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
        page.get_by_role("button", name="Save Changes").click()
        page.wait_for_load_state("networkidle")
        assert due(page, 1) == "23:59", "moving the day is not picking the time"
        for wanted in ("10:00", "15:30", "10:00"):
            page.get_by_label("Assignment name").fill("Friday practice")
            page.locator("#duetime").fill(wanted)
            page.get_by_role("button", name="Next: add questions").first.click()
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
            context.close()

        context, page = open_page(browser, "phone", "kmorgan")
        for cid, key, said in (("999", "x", "No class has that ID"), ("1", "", "needs a class key"),
                               ("1", "river24", "class key is not right")):
            go(page, "/forms.php?action=enroll")
            assert page.locator(".breadcrumb").inner_text() == "My classes > Join a class", "the trail does not name the page"
            page.get_by_label("Class ID").fill(cid)
            page.get_by_label("Class key").fill(key)
            page.get_by_role("button", name="Join class").click()
            page.get_by_role("alert").filter(has_text=said).wait_for()
            assert page.get_by_label("Class ID").input_value() == cid and overflow(page) <= 0, said
            assert page.get_by_role("link", name="Grades").count() == 0, "class tabs before joining"
        page.get_by_label("Class key").fill("river42")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text("You joined Algebra 1 - Period 3.").wait_for()
        page.get_by_role("link", name="Open Algebra 1 - Period 3").click()
        page.wait_for_url("**/course/course.php?cid=1*")
        go(page, "/forms.php?action=enroll")
        page.get_by_label("Class ID").fill("1")
        page.get_by_label("Class key").fill("river42")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text("You are already in Algebra 1 - Period 3.").wait_for()
        go(page, "/forms.php?action=enroll")
        page.get_by_label("Class ID").fill(" " + BASE + "/directaccess.php?cid=1&ekey=river42 ")
        page.get_by_role("button", name="Join class").click()
        page.get_by_text("You are already in Algebra 1 - Period 3.").wait_for()
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_join_link(browser):
    """One link gets a student to the right class, signed in or not, with an account or without. It adds nobody by itself."""
    link = BASE + "/join.php?cid=2&ekey=maple57"

    def filled_in(page, name):
        assert page.get_by_label("Class ID").input_value() == "2", name + ": the class ID was lost"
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
        page.get_by_text("You joined Algebra 1 - Period 5.").wait_for()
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


def check_roster(browser):
    """The roster says who has work missing, sorts on a phone, and makes new sign-in cards only for its own students."""
    try:
        context, page = open_page(browser, "laptop", "rrivera")
        go(page, "/course/gradebook.php?cid=1")
        totals = page.evaluate("""Object.fromEntries([...document.querySelectorAll('#myTable tbody tr')].map(row =>
            [row.querySelector('th a')?.textContent.replace(/\\s+/g, ' ').trim(), row.querySelector('.stem-row-total')?.textContent.trim()]))""")
        go(page, "/course/listusers.php?cid=1")
        assert page.locator("h1").inner_text() == "Students (8)", page.locator("h1").inner_text()
        rows = {row[1].strip(): row for row in page.evaluate(
            "[...document.querySelectorAll('#myTable tbody tr')].map(row => [...row.cells].map(cell => cell.innerText))")}
        assert rows["Whitfield, Sam"][2].strip() == "2" and rows["Chen, Maya"][2].strip() == "0", rows
        for name, row in rows.items():
            assert totals[name] == row[3].strip(), "%s: %s here, %s in the gradebook" % (name, row[3], totals[name])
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
        page.get_by_label("Sort").select_option(label="Longest away")
        assert "Whitfield" in page.locator("#myTable tbody tr").first.inner_text(), "sorting on a phone"
        page.get_by_role("button", name="Select", exact=True).click()
        page.get_by_label("Select Sam Whitfield").check()
        page.get_by_label("Select Maya Chen").check()
        assert page.locator(".stem-roster-bar strong").inner_text() == "2 selected"
        for width in (360, 390):  # two lines, so the list can still be read above it
            page.set_viewport_size({"width": width, "height": 800})
            assert page.locator(".stem-roster-bar").bounding_box()["height"] <= 105, (width, page.locator(".stem-roster-bar").bounding_box())
        page.get_by_role("button", name="New sign-in cards").click()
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
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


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
        page.get_by_role("button", name="Select", exact=True).click()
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
        for size in ("phone", "laptop"):
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/listusers.php?cid=1")
            assert page.locator(".stem-paper-shell").count() == 0, "this is not the high-contrast page"
            assert not page.locator("#stem-roster-sort").is_visible() and not page.locator(".stem-roster-pick").is_visible(), size
            row = page.locator("#myTable tbody tr", has_text="Whitfield")
            assert "missing" not in row.inner_text() and "Visited" not in row.inner_text(), row.inner_text()
            button = row.locator(".stem-roster-row-actions > summary")
            button.click()
            menu, by = row.locator(".stem-roster-row-actions > ul").bounding_box(), button.bounding_box()
            assert menu["x"] >= 0 and menu["x"] + menu["width"] <= SIZES[size][0], (size, menu)
            assert min(abs(menu["y"] - by["y"] - by["height"]), abs(menu["y"] + menu["height"] - by["y"])) < 12, (size, menu, by)
            context.close()
        context, page = open_page(browser, "laptop", "nalvarez")
        go(page, "/course/course.php?cid=2")
        assert page.get_by_role("link", name="copy assignments from another class").is_visible()
        page.locator(".stem-add-menu > summary").click()
        assert page.locator(".stem-add-menu a").first.is_visible(), "nothing but assignments can be added to a new class"
        go(page, "/course/addstudents.php?cid=2")
        page.get_by_label("Type or paste").fill("Ana Lopez")
        page.get_by_role("button", name="Add students").click()
        password = page.locator("td.pii-security").inner_text()
        assert page.locator("body").inner_text().count(password) == 1, "the password is on the page twice"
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
        page.locator(".stem-add-menu > summary").click()
        page.locator(".stem-add-menu").get_by_role("link", name="Folder").click()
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
        assert "Not correct" in said and "2 tries left" in said and "Details" not in said, said
        assert page.get_by_role("button", name="Try again").count() == 0, "two buttons lead to the same retry"
        head = re.sub("[" + chr(0x2068) + chr(0x2069) + "]", "", page.locator("#assess-header").inner_text())
        assert "1 to try again" in head, "a wrong answer reads as finished: " + head
        assert "check again" in said, "a wrong answer does not point back to the question: " + said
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
        page.get_by_text("We can't read that.").wait_for()
        page.wait_for_timeout(4000)  # past the self-save
        said = page.locator("#assess-header").inner_text() + page.locator(".answer-note").inner_text()
        assert "Saving" not in said, "says it is saving what it cannot read"
        page.locator("#qn0").press("Control+a")
        page.locator("#qn0").press_sequentially("4", delay=60)  # the answer preview listens for real keys
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        assert page.locator("#stem-crumb").text_content() == "Inequalities homework", "the way back has no name at its end"
        context.close()

        context, page = open_page(browser, "phone", "jprice")
        quiz_answered(page)
        assert page.locator(".qsteps .qstep").count() == 4, "no numbered steps"
        assert page.locator(".qsteps .qstep-mark").count() == 4, "answered questions are not marked"
        assert page.get_by_role("button", name="Turn in", exact=True).count() == 1, "two Turn in buttons"
        assert overflow(page) <= 0
        page.get_by_text("Saved. Not turned in yet.").wait_for()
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
        page.get_by_role("heading", name=re.compile("^Turned in:")).wait_for()
        page.get_by_text(re.compile("You got .+ of .+ questions right")).wait_for()
        assert page.get_by_role("tab").count() == 0, "two ways to review"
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

    def press(page):
        page.get_by_role("button", name=re.compile("^Check answer")).first.click()

    try:
        # the same answer sent again: after the first was scored, and three times at once
        for parts, box in (("one part", "#qn0"), ("the second of two parts", "#qn1001")):
            for at_once in (False, True):
                restore()
                if box != "#qn0":
                    database(TWO_PARTS)
                context, page = open_page(browser, "laptop", "jprice")
                start(page, 4)
                page.evaluate(twice, {"at_once": at_once})
                page.locator(box).fill("16")
                press(page)
                page.wait_for_function("window.sentAnswers.length > 0 && window.sentAnswers.every(x => x.state() !== 'pending')")
                page.wait_for_timeout(1500)
                answers = page.evaluate("async () => (await Promise.all(window.sentAnswers)).map(a => a.error || 'scored')")
                used = tries()
                assert sum(used) == 1, "%s, at once %s: the tries are %s after %s" % (parts, at_once, used, answers)
                assert record(4, 4)[0] == 0, "a wrong answer scored"
                context.close()

        # the page's own way of sending again, when the first was scored but the reply was lost, and when it never arrived
        for lost in ("reply", "request", "failure"):
            restore()
            context, page = open_page(browser, "phone", "jprice")
            start(page, 4)
            page.clock.install()
            sent, held = [], []

            def answer(route):
                sent.append(route.request.post_data)
                if len(sent) > 1:
                    route.continue_()
                    return
                if lost != "request":
                    route.fetch()  # the server has it
                if lost == "failure":
                    route.abort()
                else:
                    held.append(route)
            page.route("**/scorequestion.php*", answer)
            page.locator("#qn0").fill("16")
            press(page)
            again = page.get_by_role("button", name="Try again")
            if lost == "failure":
                note = page.locator(".answer-note.warn")
                note.wait_for()
                assert tries() == [1], tries()
                assert page.locator("#qn0").input_value() == "16", "the typed answer is gone"
                press(page)
            else:
                page.wait_for_timeout(300)
                page.clock.run_for(7000)
                assert re.search("Still sending .*[678].* s", page.locator(".answer-note").inner_text()), \
                    page.locator(".answer-note").inner_text()
                assert again.count() == 0, "asked to send it again too soon"
                page.clock.run_for(10000)
                again.click()
            page.locator(".scoreresult", has_text="Not correct").wait_for()
            said = page.locator(".scoreresult").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")
            assert "2 tries left" in said, "%s: %s" % (lost, said)
            assert tries() == [1], "%s: %s" % (lost, tries())
            assert len(sent) == 2, "%s: sent %d times" % (lost, len(sent))
            assert page.get_by_role("alertdialog").count() == 0, "an error covers the result"
            for route in held:
                route.abort()  # the page gave this one up when it sent the second

            # the next answer is a new try, and it counts
            page.locator("#qn0").fill("4")
            press(page)
            page.locator(".scoreresult", has_text="Correct").wait_for()
            assert tries() == [2] and record(4, 4)[0] == 10, (tries(), record(4, 4)[0])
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
        check = page.get_by_role("button", name=re.compile("^Check answer"))
        check.click()
        page.locator(".answer-note.warn").wait_for()
        assert not sent and page.get_by_role("alertdialog").count() == 0, sent
        box.press_sequentially("4//x", delay=40)
        before = check.bounding_box()["y"]
        check.click()
        page.get_by_text("We can't read that.").wait_for()
        page.wait_for_timeout(600)
        assert not sent, "an answer nobody can read was sent"
        assert page.evaluate("document.activeElement.id") == "qn0", "the cursor is not back in the box"
        assert abs(check.bounding_box()["y"] - before) <= 30, "the button moved away from under the finger"

        box.fill("16")
        box.press("Enter")
        page.locator(".scoreresult", has_text="Not correct").wait_for()
        assert len(sent) == 1, "Enter did not check the answer: %s" % sent
        secondary = lambda: "secondary" in check.get_attribute("class")
        assert secondary(), "the filled button asks for the same answer again"
        assert check.is_enabled(), "an answer that changed unnoticed could not be sent"
        box.press("Enter")
        page.locator(".answer-note.warn").wait_for()
        assert len(sent) == 1 and tries() == [1], "the same answer went out again"
        assert page.url.endswith("/skip/1"), "Enter left the question: " + page.url
        box.press("Control+a")
        box.press_sequentially("4", delay=40)
        assert not secondary(), "the button does not wake up for a new answer"
        assert page.locator(".scoreresult").count() == 0, "a new answer still reads as wrong"
        box.press("Enter")
        page.locator(".scoreresult", has_text="Correct").wait_for()
        assert len(sent) == 2 and tries() == [2], (sent, tries())
        context.close()

        # an unreadable answer pressed twice is sent as it is: the page may be the one that is wrong
        context, page = open_page(browser, "laptop", "mchen")
        start(page, 4)
        page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
        page.locator("#qn0").press_sequentially("4//x", delay=40)
        check = page.get_by_role("button", name=re.compile("^Check answer"))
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
        page.locator(".answer-note", has_text="Your answer was saved").wait_for()

        page.route("**/autosave.php*", lambda route: route.abort())
        page.locator("#qn0").fill("5")
        page.locator("#qn0").press("Tab")
        page.get_by_text("The site is not responding").wait_for()
        page.keyboard.press("Escape")
        save = page.locator(".answer-note").get_by_role("button", name="Save progress")
        save.wait_for()
        assert page.locator("#qn0").input_value() == "5", "a failed save lost the answer"
        page.unroute("**/autosave.php*")
        save.click()
        page.locator(".answer-note", has_text="Progress saved").wait_for()

        back = page.locator(".assess-back")
        back.click()
        dialog = page.get_by_role("alertdialog")
        dialog.wait_for()
        dialog.get_by_role("button").last.click()
        dialog.wait_for(state="detached")
        assert "/assess2/" in page.url, "it left without being told to: " + page.url
        back.click()
        dialog.get_by_role("button").first.click()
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


def check_button(page):
    return page.get_by_role("button", name=re.compile("^Check answer"))


def lose_reply(page, times=1, path="scorequestion"):
    """The server gets the next answer, but its reply never reaches the page."""
    lost = []

    def answer(route):
        if len(lost) < times:
            lost.append(route)
            route.fetch()
            route.abort()
        else:
            route.continue_()
    page.route("**/%s.php*" % path, answer)


def said(page):
    return page.locator(".answer-note").inner_text().replace(chr(0x2068), "").replace(chr(0x2069), "")


def warns_on_leaving(page):
    return page.evaluate("""() => {
        const leaving = new Event('beforeunload', {cancelable: true});
        window.dispatchEvent(leaving);
        return leaving.defaultPrevented;
    }""")


def check_work_kept_after_lost_reply(browser):
    """Work added after an answer whose reply was lost is kept, is saved, and uses no try."""
    def work():
        question = record(4, 4)[2]["assess_versions"][-1]["questions"][0]
        return question["question_versions"][-1].get("work", "")

    try:
        for how in ("Check", "the save", "leaving"):
            restore()
            database("UPDATE imas_assessments SET showwork=1 WHERE id=4")
            context, page = open_page(browser, "laptop", "jprice")
            start(page, 4)
            lose_reply(page)
            page.locator("#qn0").fill("16")
            check_button(page).click()
            page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
            assert tries() == [1] and work() == "", (tries(), work())

            # the saves fail at first, so what is not saved yet can be seen
            page.route("**/autosave.php*", lambda route: route.abort())
            page.get_by_role("button", name="Add Work").click()
            page.frame_locator(".showworkwrap iframe").locator("body").click()
            page.keyboard.type("I took 6 from both sides")
            if how == "Check":
                check_button(page).click()
                page.locator(".answer-note", has_text="had arrived after all").wait_for()
                assert "work you added since" in said(page), said(page)
                assert "Not correct" in page.locator(".scoreresult").inner_text(), "the result is not shown"
                page.get_by_text("The site is not responding").wait_for()
                page.keyboard.press("Escape")
                page.locator(".answer-note", has_text="not saved yet").wait_for()
                page.unroute("**/autosave.php*")
                page.locator(".answer-note").get_by_role("button", name="Save progress").click()
            elif how == "leaving":
                page.unroute("**/autosave.php*")
                check_button(page).click()
                page.locator(".answer-note", has_text="had arrived after all").wait_for()
                assert warns_on_leaving(page), "leaving drops the work without a word"
                page.wait_for_timeout(1500)  # the page saves as it is left
                assert "6 from both sides" in work() and tries() == [1], (work(), tries())
                context.close()
                continue
            else:
                page.unroute("**/autosave.php*")
                page.locator("#qn0").click()  # leaving the editor saves
            page.locator(".answer-note", has_text="The work you added since is saved").wait_for()
            assert "6 from both sides" in work(), "%s: the server never got the work: %r" % (how, work())
            assert "6 from both sides" in page.frame_locator(".showworkwrap iframe").locator("body").inner_text()
            assert tries() == [1], "%s: saving the work used a try: %s" % (how, tries())

            # it is still there for the next answer and after a reload
            page.locator("#qn0").fill("4")
            check_button(page).click()
            page.locator(".scoreresult", has_text="Correct").wait_for()
            assert tries() == [2] and "6 from both sides" in work(), (tries(), work())
            page.reload()
            start(page, 4)
            assert tries() == [2] and "6 from both sides" in work(), (tries(), work())
            context.close()
    finally:
        restore()


def check_newer_answer_kept(browser):
    """What is typed after an answer has left stays in the box, is said not to be sent, and is not sent by itself."""
    try:
        # a corrected answer, pressed or left alone, after the reply to the first was lost
        for size, how in (("phone", "Check"), ("laptop", "the save")):
            restore()
            context, page = open_page(browser, size, "jprice")
            start(page, 4)
            lose_reply(page)
            page.locator("#qn0").fill("16")
            check_button(page).click()
            page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
            page.locator("#qn0").fill("4")
            if how == "Check":
                check_button(page).click()
            else:
                page.locator("#qn0").press("Tab")
            page.locator(".answer-note", has_text="Your earlier answer").wait_for()
            assert said(page) == "Your earlier answer, 16, was checked and is not correct. " \
                "The new one in the box has not been sent yet.", said(page)
            assert page.locator("#qn0").input_value() == "4", "%s: the newer answer is gone" % how
            assert page.locator(".scoreresult").count() == 0, "%s: the newer answer reads as wrong" % how
            assert "ansred" not in page.locator("#qn0").get_attribute("class"), "%s: the newer answer is marked wrong" % how
            assert "secondary" not in check_button(page).get_attribute("class"), "Check waits for another answer"
            page.wait_for_timeout(4500)  # time for a save
            assert warns_on_leaving(page), "leaving drops the newer answer without a word"
            assert tries() == [1] and record(4, 4)[0] == 0, "%s: it was sent by itself: %s" % (how, tries())
            assert page.locator("#qn0").input_value() == "4", "%s: the save took the newer answer" % how
            check_button(page).click()
            page.locator(".scoreresult", has_text="Correct").wait_for()
            assert tries() == [2] and record(4, 4)[0] == 10, (how, tries(), record(4, 4)[0])
            context.close()

        # two answers whose replies were lost: the one that was checked is named, not the last one
        restore()
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        lose_reply(page, 2)
        for value in ("16", "17"):
            page.locator("#qn0").fill(value)
            check_button(page).click()
            page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
            page.wait_for_function("!document.querySelector('.stem-busy')")
        page.locator("#qn0").fill("4")
        check_button(page).click()
        page.locator(".answer-note", has_text="Your earlier answer").wait_for()
        assert "earlier answer, 16, was checked" in said(page) and page.locator("#qn0").input_value() == "4", said(page)
        assert tries() == [1], tries()
        context.close()

        # the second part, typed only after the first was sent
        restore()
        database(TWO_PARTS)
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        lose_reply(page)
        page.locator("#qn1000").fill("16")
        check_button(page).click()
        page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
        page.locator("#qn1001").fill("7")
        check_button(page).click()
        page.locator(".answer-note", has_text="Your earlier answer, ").wait_for()
        assert "16" in said(page) and "has not been sent" in said(page), said(page)
        assert page.locator("#qn1000").input_value() == "16" and page.locator("#qn1001").input_value() == "7", \
            [page.locator("#qn1000").input_value(), page.locator("#qn1001").input_value()]
        assert sum(tries()) == 1, tries()
        check_button(page).click()
        page.locator(".answer-note", has_text="Your earlier answer").wait_for(state="detached")
        page.wait_for_function("!document.querySelector('.stem-busy')")
        assert tries() == [1, 1] and record(4, 4)[0] == 5, (tries(), record(4, 4)[0])
        context.close()

        # one more tick than was sent
        restore()
        database("UPDATE imas_questionset SET qtype='multans', control='$questions=array(4,5,6); $answers=\\'0,1\\'; "
                 "$noshuffle=\\'all\\';' WHERE id=11")
        context, page = open_page(browser, "phone", "jprice")
        go(page, "/assess2/?cid=1&aid=4")
        page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)")).first.click()
        lose_reply(page)
        rows = page.locator("#questionwrap0 li label")
        rows.nth(1).click()
        check_button(page).click()
        page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
        rows.nth(0).click()
        check_button(page).click()
        page.locator(".answer-note", has_text="Your earlier answer was checked").wait_for()
        assert page.locator("#questionwrap0 input:checked").count() == 2 and tries() == [1], tries()
        check_button(page).click()
        page.locator(".scoreresult", has_text="Correct").wait_for()
        assert tries() == [2], tries()
        context.close()

        # the first was right: nothing more can be sent, so its own result stands, and the page says what happened
        restore()
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        lose_reply(page)
        page.locator("#qn0").fill("4")
        check_button(page).click()
        page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
        page.locator("#qn0").fill("16")
        check_button(page).click()
        page.locator(".scoreresult", has_text="Correct").wait_for()
        assert "earlier answer, 4, was checked" in said(page) and "was not sent" in said(page), said(page)
        assert page.locator("#qn0").input_value() == "4" and tries() == [1], (page.locator("#qn0").input_value(), tries())
        context.close()

        # scores never shown, and the answer was saved before a reload: the new copy reads the same as the one on the page
        restore()
        database("UPDATE imas_assessments SET showscores='none' WHERE id=4")
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        page.locator("#qn0").fill("16")
        page.locator("#qn0").press("Tab")
        page.locator(".answer-note", has_text="Progress saved").wait_for()
        page.reload()
        start(page, 4)
        held = hold(page, "scorequestion")
        page.get_by_role("button", name=re.compile("^Submit answer")).click()
        page.wait_for_timeout(500)
        page.locator("#qn0").fill("4")
        deliver(held)
        page.locator(".answer-note", has_text="Your earlier answer, ").wait_for()
        assert said(page) == "Your earlier answer, 16, was checked. The new one in the box has not been sent yet.", said(page)
        assert page.locator("#qn0").input_value() == "4" and stored(4)[0] == ["16"], (page.locator("#qn0").input_value(), stored(4))
        assert warns_on_leaving(page), "leaving drops the newer answer without a word"
        page.get_by_role("button", name=re.compile("^Submit answer")).click()
        page.locator(".answer-note", has_text="Your earlier answer").wait_for(state="detached")
        page.wait_for_function("!document.querySelector('.stem-busy')")
        assert stored(4)[0] == ["16", "4"], stored(4)
        context.close()

        # typed while a slow check is still on its way
        restore()
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        held = []
        page.route("**/scorequestion.php*", lambda route: held.append(route) if not held else route.continue_())
        page.locator("#qn0").fill("16")
        check_button(page).click()
        page.wait_for_timeout(500)
        page.locator("#qn0").fill("4")
        held[0].continue_()
        page.locator(".answer-note", has_text="Your earlier answer, ").wait_for()
        assert page.locator("#qn0").input_value() == "4" and tries() == [1], (page.locator("#qn0").input_value(), tries())
        context.close()
    finally:
        restore()


def hold(page, path, reaches=False):
    """The next request to that page of the server is kept back. With reaches, the server has it and only the reply waits."""
    held = []

    def keep(route):
        if held:
            route.continue_()
            return
        held.append((route, route.fetch() if reaches else None))
    page.route("**/%s.php*" % path, keep)
    return held


def deliver(held):
    route, reply = held[0]
    route.fulfill(response=reply or route.fetch())  # the server gets it even if the page has stopped listening


def wait_until(page, ready, message):
    """With the page's clock run ahead, as a save waits three seconds."""
    for _ in range(60):
        if ready():
            return
        page.clock.run_for(500)
        page.wait_for_timeout(50)
    raise AssertionError(message)


def stored(aid, uid=4):
    """What the server has for the first question: the answers it scored, one for each try, and the one it only saved."""
    data = record(aid, uid)[2]
    first = lambda found: (found[0] if isinstance(found, list) else found.get("0")) if found else None
    question = first(data["assess_versions"][-1]["questions"])
    scored = [one.get("stuans") for one in first(question["question_versions"][-1]["tries"]) or []]
    return scored, first((first(data.get("autosaves")) or {}).get("stuans"))


def check_press_waits_for_a_save(browser):
    """A press never goes past a save that is still out: the newest answer stays, and one press is one try."""
    try:
        # homework: the save is slow, the student presses and then types something else
        for reaches in (False, True):  # whether the server has the save, or gets it only at the end
            for typed in ("4", None):
                restore()
                context, page = open_page(browser, "phone", "jprice")
                start(page, 4)
                page.clock.install()
                sent, dropped = [], []
                page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
                page.on("requestfailed", lambda request: dropped.append(request.url))
                held = hold(page, "autosave", reaches)
                page.locator("#qn0").fill("16")
                page.locator("#qn0").press("Tab")
                wait_until(page, lambda: held, "the save did not start")
                check_button(page).click()
                page.clock.run_for(20000)
                assert "earlier answer is still being saved. Nothing was lost" in said(page), said(page)
                assert page.locator(".answer-note button").count() == 0, "a button that can't do anything safely"
                if typed:
                    page.locator("#qn0").fill(typed)
                    page.locator("#qn0").press("Tab")
                    page.clock.run_for(5000)
                assert not sent and not dropped, "the press went past the save, or gave it up: %s %s" % (sent, dropped)
                check_held = hold(page, "scorequestion")
                deliver(held)
                wait_until(page, lambda: check_held, "the answer did not go out after the save")
                # the 15 seconds start when the answer leaves, not at the press
                assert page.get_by_role("button", name="Try again").count() == 0, "asked to send it again at once"
                deliver(check_held)
                if typed:
                    page.locator(".answer-note", has_text="Your earlier answer").wait_for()
                    assert said(page) == "Your earlier answer, 16, was checked and is not correct. " \
                        "The new one in the box has not been sent yet.", said(page)
                    assert page.locator("#qn0").input_value() == "4", "the newer answer is gone"
                    wait_until(page, lambda: stored(4)[1] == "4", "the newest answer is not saved: %s" % (stored(4),))
                else:
                    page.locator(".scoreresult", has_text="Not correct").wait_for()
                page.clock.run_for(10000)
                page.wait_for_timeout(500)
                assert stored(4)[0] == ["16"], "one press on 16 left %s" % (stored(4),)
                assert len(sent) == 1 and not dropped, (sent, dropped)
                page.locator("#qn0").fill("4")
                check_button(page).click()
                page.locator(".scoreresult", has_text="Correct").wait_for()
                assert stored(4)[0] == ["16", "4"] and record(4, 4)[0] == 10, (stored(4), record(4, 4)[0])
                context.close()

    finally:
        restore()


def check_turn_in_waits_for_a_save(browser):
    """On a quiz, older text that is saved late never comes back over what the student corrected or emptied."""
    try:
        for old, new, turned_in, score in (("5", "3", "at once", 10), ("5", "3", "later", 10), ("3", "", "later", 0),
                                          *[("3", "", "at once", 0)] * 3):  # two waits that raced, so more than once
            restore()
            context, page = open_page(browser, "laptop", "jprice")
            start(page, 3)
            page.clock.install()
            sent, dropped = [], []
            page.on("request", lambda request: sent.append(request.url) if "scorequestion" in request.url else None)
            page.on("requestfailed", lambda request: dropped.append(request.url))
            held = hold(page, "autosave")
            page.locator("#qn0").fill(old)
            page.locator("#qn0").press("Tab")
            wait_until(page, lambda: held, "the save did not start")
            page.locator("#qn0").fill(new)
            page.locator("#qn0").press("Tab")
            page.clock.run_for(5000)
            if turned_in == "later":
                deliver(held)
                wait_until(page, lambda: (stored(3)[1] or "") == new and "saved" in said(page),
                           "the older answer stayed: %s, not %r" % (stored(3), new))
            page.locator("#assess-header .assess-header-tools button").last.click()
            page.get_by_text("Turn in early").click()
            page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
            if turned_in == "at once":
                page.clock.run_for(20000)
                assert not sent and not dropped, "turned in past the save, or gave it up: %s %s" % (sent, dropped)
                assert "Nothing was lost. Keep this page open" in said(page), said(page)
                deliver(held)
            page.get_by_text("Turned in").first.wait_for()
            assert record(3, 4)[0] == score, "%r then %r, turned in %s: %s" % (old, new, turned_in, record(3, 4)[0])
            assert (stored(3)[0] or [""])[-1] == new and len(stored(3)[0]) <= 1, stored(3)
            assert len(sent) == 1 and not dropped, (sent, dropped)
            context.close()
    finally:
        restore()


SCREEN = """() => {
    const text = el => window.tinymce?.get(el.id)?.getContent() ?? el.value.trim();
    const boxes = [...document.querySelectorAll('#questionwrap0 :is(input,select,textarea)')]
        .filter(el => /^(qn|tc|qs)[0-9]/.test(el.name) && !el.disabled);
    const work = document.querySelector('.showworkwrap');
    return {
        boxes: boxes.map(el => [el.name, /radio|checkbox/.test(el.type) ? el.checked : text(el)]),
        // what a save would send: only what is ticked or filled in
        answer: boxes.filter(el => /radio|checkbox/.test(el.type) ? el.checked : !['', '-'].includes(text(el)))
            .map(el => [el.name.replace(/[[].*/, ''), /radio|checkbox/.test(el.type) ? el.value : text(el)]),
        work: !work ? null : work.querySelector('textarea') ? text(work.querySelector('textarea'))
            : [...work.querySelectorAll('a.attach')].map(a => a.innerText)
    };
}"""


def saved_answer(data):
    """The boxes of the first question as they were last saved in the background."""
    saves = data.get("autosaves") or {}
    post = ((saves[0] if isinstance(saves, list) else saves.get("0")) or {}).get("post") or {}
    out = []
    for name, value in post.items():
        for one in value.values() if isinstance(value, dict) else value if isinstance(value, list) else [value]:
            if not name.endswith("-val") and one not in ("", "-"):
                out.append([name, one])
    return sorted(out)


def question_type(qtype, control, text=None):
    control = control.replace("'", "''")
    return "UPDATE imas_questionset SET qtype='%s', control='%s'%s WHERE id=11" % (
        qtype, control, ", qtext='%s'" % text if text else "")


def fill_boxes(*names):
    def fill(page, values, stay=False):
        for name, value in zip(names, values):
            page.locator("#" + name).fill(value)
            if not stay:
                page.locator("#" + name).press("Tab")
    return fill


def tick(page, wanted, stay=False):
    for i, box in enumerate(page.locator("#questionwrap0 input[type=checkbox]").all()):
        if box.is_checked() != (i in wanted):
            page.locator("#questionwrap0 li label").nth(i).click()


def match(page, values, stay=False):
    for i, value in enumerate(values):
        page.locator("#questionwrap0 select").nth(i).select_option(index=value)


def write(frame):
    def fill(page, value, stay=False):
        body = page.frame_locator(frame + " iframe").locator("body")
        body.click()
        page.keyboard.press("Control+a")
        page.keyboard.press("Backspace")
        page.keyboard.type(value)
        if not stay:
            page.locator("h1").first.click()
    return fill


def with_number(fill):
    """Shown work goes with an answer. Each answer is another wrong number, so that a press sends it."""
    def both(page, value, stay=False):
        fill(page, value, stay)
        if not stay:
            page.locator("#qn0").fill(str(20 + round(datetime.now().timestamp() * 100) % 100000))
            page.locator("#qn0").press("Tab")
    return both


def work_files(page, wanted, stay=False):
    """Files are told apart by their first letter: the server numbers a name it already has."""
    links = page.locator(".showworkwrap a.attach")
    for name in links.all_inner_texts():
        if name[0] not in wanted:
            page.locator(".showworkwrap li", has_text=name).get_by_role("button", name="Remove").click()
            page.get_by_role("alertdialog").locator("button.primary").click()
            page.locator(".showworkwrap a.attach", has_text=name).wait_for(state="detached")
    there = [name[0] for name in links.all_inner_texts()]
    for letter in wanted:
        if letter not in there:
            page.locator(".showworkwrap input[type=file]").set_input_files(
                {"name": letter + ".txt", "mimeType": "text/plain", "buffer": b"fictional work"})
            page.locator(".showworkwrap a.attach", has_text=re.compile("^" + letter)).wait_for()


# for each kind of answer: how to set it up, how to put a value on the screen, and what is changed into what
KINDS = {
    "single": (["UPDATE imas_questionset SET qtype='number' WHERE id=11"], fill_boxes("qn0"),
               [(["16"], ["17"]), (["18"], [""])]),
    "multipart": ([TWO_PARTS], fill_boxes("qn1000", "qn1001"),
                  [(["16", "8"], ["16", "9"]), (["17", "9"], ["", "9"]), (["18", "8"], ["", ""]), (["19", ""], ["19", "5"])]),
    "ticks": ([question_type("multans", '$questions=array("red","green","blue","brown","black"); $answers="4"; '
                                        '$noshuffle="all";')], tick,
              [((0, 1), (0, 2)), ((1, 2), (1,)), ((0,), ()), ((2,), (2, 3))]),
    "matrix": ([question_type("matrix", '$answer="[(1,2),(3,4)]"; $answersize="2,2";')],
               fill_boxes("qn0-0", "qn0-1", "qn0-2", "qn0-3"),
               [("5678", "5978"), ("6789", ["6", "", "8", "9"]), ("7895", [""] * 4)]),
    "matching": ([question_type("matching", '$questions=array("a","b","c"); $answers=array("one","two","three"); '
                                            '$noshuffle="all";')], match,
                 [((2, 1, 3), (3, 1, 2)), ((2, 3, 1), (0, 3, 1)), ((3, 2, 1), (0, 0, 0))]),
    "essay": ([question_type("essay", "")], fill_boxes("qn0"),
              [(["one"], ["one two"]), (["three"], [""])]),
    "essay in the editor": ([question_type("essay", '$displayformat="editor";')], write("#questionwrap0"),
                            [("one", "one two"), ("three", "")]),
    "work text": (["UPDATE imas_assessments SET showwork=1 WHERE id=4"], with_number(write(".showworkwrap")),
                  [("step one", "step one, step two"), ("step three", ""), ("", "step four")]),
    "work files": (["UPDATE imas_assessments SET showwork=5 WHERE id=4"], with_number(work_files),
                   [("a", "ab"), ("ab", "b"), ("a", ""), ("", "a")]),
}
MOMENTS = ("check out", "save out, then a check", "save out", "reply lost, then pressed", "reply lost, then saved")


def screen_kept(browser, *kinds):
    """After any reply, what can still be answered reads as it did the moment before, the next save stores just that, and
    one press is one try."""
    wrong = []
    try:
        for kind in kinds:
            setup, put, edits = KINDS[kind]
            restore()
            database(*setup, "UPDATE imas_assessments SET defattempts=99 WHERE id=4")
            context, page = open_page(browser, "laptop", "jprice")
            page.set_default_timeout(8000)

            def opened(tab):
                go(tab, "/assess2/?cid=1&aid=4")
                tab.locator("button:visible", has_text=re.compile("Start|Resume|Continue")).first.click()
                tab.locator("#questionwrap0").locator("input,select,textarea").first.wait_for(state="attached")
                if "work" in kind:
                    tab.get_by_role("button", name=re.compile("Add Work")).click()
                if kind in ("work text", "essay in the editor"):
                    tab.wait_for_function("window.tinymce?.activeEditor?.initialized")

            other = context.new_page()
            other.set_default_timeout(8000)
            page.clock.install()
            opened(page)
            now = []
            for moment, (first, then) in ((m, e) for m in MOMENTS for e in edits):
                try:
                    page.unroute_all()
                    idle = lambda: page.wait_for_function("!document.querySelector('.stem-busy')")
                    press = lambda: page.get_by_role("button", name=re.compile("^(Check|Submit|Send) answer")).click()
                    presses = 1
                    saves = hold(page, "autosave") if "save out" in moment else None
                    if "lost" in moment:
                        lose_reply(page)
                    put(page, first)
                    if saves is not None:
                        wait_until(page, lambda: saves, "the save did not start")
                    if moment == "check out":
                        checks = hold(page, "scorequestion")
                        press()
                        wait_until(page, lambda: checks, "nothing was sent")
                    elif moment == "save out, then a check":
                        press()
                    elif moment == "save out":
                        presses = 0
                    else:
                        press()
                        page.locator(".answer-note", has_text="couldn't reach the site").wait_for()
                        idle()
                    put(page, then, stay="check" in moment)  # the cursor is still there as the result arrives
                    place = page.evaluate("document.activeElement.id")
                    if moment == "save out, then a check":
                        checks = hold(page, "scorequestion")
                        deliver(saves)
                        wait_until(page, lambda: checks, "nothing was sent after the save")
                    shown = page.evaluate(SCREEN)
                    if "check" in moment:
                        deliver(checks)
                    elif saves is not None:
                        deliver(saves)
                    elif "pressed" in moment and shown["answer"]:
                        with page.expect_response("**/scorequestion.php*"):
                            press()
                    else:
                        with page.expect_response("**/autosave.php*"):
                            page.clock.run_for(4000)
                    idle()
                    page.wait_for_timeout(200)
                    after = page.evaluate(SCREEN)
                    assert after == shown, "the reply turned %s into %s" % (shown, after)
                    if "check" in moment and kind in ("single", "multipart", "matrix", "essay", "work text"):
                        assert page.evaluate("document.activeElement.id") == place, "the cursor is gone from " + place
                    page.clock.run_for(4000)
                    page.wait_for_timeout(150)
                    page.clock.run_for(4000)
                    page.wait_for_timeout(250)
                    after = page.evaluate(SCREEN)
                    assert after == shown, "the save turned %s into %s" % (shown, after)
                    opened(other)
                    reloaded = other.evaluate(SCREEN)
                    assert reloaded == shown, "on the screen %s, on the server %s" % (shown, reloaded)
                    data = record(4, 4)[2]
                    if "work" not in kind and kind != "multipart":
                        assert saved_answer(data) == sorted(shown["answer"]), "on the screen %s, saved %s" % (
                            shown["answer"], saved_answer(data))
                    before, now = now, tries(data=data)
                    used = [n - (before[i] if i < len(before) else 0) for i, n in enumerate(now)]
                    assert max(used + [0]) == presses and min(used + [0]) >= 0, "%d press: tries %s, then %s" % (
                        presses, before, now)
                except Exception as error:
                    wrong.append("%s, %s, %s to %s: %s" % (kind, moment, first, then, str(error).splitlines()[0]))
                    print("  " + wrong[-1], flush=True)
                    opened(page)
                    now = tries()
            context.close()
    finally:
        restore()
    assert not wrong, "%d cases: %s" % (len(wrong), wrong[0])


def check_screen_kept_boxes(browser):
    screen_kept(browser, "single", "matrix")


def check_screen_kept_parts(browser):
    screen_kept(browser, "multipart", "essay")


def check_screen_kept_ticks(browser):
    screen_kept(browser, "ticks")


def check_screen_kept_matching(browser):
    screen_kept(browser, "matching")


def check_screen_kept_editors(browser):
    screen_kept(browser, "essay in the editor", "work text")


def check_screen_kept_files(browser):
    screen_kept(browser, "work files")


def check_screen_kept_around(browser):
    """What the server closes is the server's, and the rest stays. The same for the work of a whole assignment, and for
    ticks that were all taken back before a quiz is turned in."""
    try:
        # the first part was right, so what replaced it is not taken; the second part can still be answered
        restore()
        database(TWO_PARTS, "UPDATE imas_assessments SET defattempts=9 WHERE id=4")
        context, page = open_page(browser, "laptop", "jprice")
        start(page, 4)
        fill = KINDS["multipart"][1]
        fill(page, ["4", "8"])
        held = hold(page, "scorequestion")
        check_button(page).click()
        page.wait_for_timeout(300)
        fill(page, ["5", "9"])
        deliver(held)
        page.locator(".answer-note", has_text="Your earlier answer").wait_for()
        boxes = page.evaluate(SCREEN)["boxes"]
        assert boxes == [["qn1000", "4"], ["qn1001", "9"]], boxes
        check_button(page).click()
        page.locator(".answer-note", has_text="Your earlier answer").wait_for(state="detached")
        page.wait_for_function("!document.querySelector('.stem-busy')")
        assert tries() == [1, 2], "the part that was right took another try: %s" % tries()
        assert page.evaluate(SCREEN)["boxes"] == boxes, page.evaluate(SCREEN)["boxes"]
        context.close()

        # the work of the whole assignment: 1 + 8 is one box for all, while working
        restore()
        database("UPDATE imas_assessments SET showwork=9, displaymethod='full' WHERE id=4")
        context, page = open_page(browser, "laptop", "jprice")

        def work():
            page.wait_for_function("window.tinymce?.get('swgen')?.initialized")
            return page.evaluate("tinymce.get('swgen').getContent()")

        def opened():
            go(page, "/assess2/?cid=1&aid=4")
            page.locator("button:visible", has_text=re.compile("Start|Resume|Continue")).first.click()
            page.locator("#questionwrap0 input").first.wait_for()
        opened()
        work()
        write(".showworkwrap")(page, "step one")
        held = hold(page, "autosave")
        page.wait_for_timeout(3500)
        assert held, "the work is not being saved"
        body = page.frame_locator(".showworkwrap iframe").locator("body")
        body.press("Control+End")
        page.keyboard.type(", step two")
        deliver(held)
        page.wait_for_timeout(500)
        assert work() == "<p>step one, step two</p>", "the save put back %s" % work()
        page.keyboard.type(", step three")
        assert work() == "<p>step one, step two, step three</p>", "the cursor moved: %s" % work()
        page.locator("h1").first.click()
        page.wait_for_timeout(4000)
        opened()
        assert work() == "<p>step one, step two, step three</p>", "the server has %s" % work()
        context.close()

        # a quiz: the right box ticked, saved, then unticked
        for untick, score in ((False, 10), (True, 0)):
            restore()
            database(question_type("multans", '$questions=array("red","green","blue"); $answers="0"; $noshuffle="all";')
                     .replace("id=11", "id=(SELECT questionsetid FROM imas_questions WHERE assessmentid=3 ORDER BY id LIMIT 1)"))
            context, page = open_page(browser, "laptop", "jprice")
            go(page, "/assess2/?cid=1&aid=3")
            page.locator("button:visible", has_text=re.compile("Start|Resume|Continue")).first.click()
            page.locator("#questionwrap0 input").first.wait_for()
            tick(page, (0,))
            page.wait_for_timeout(4000)
            assert saved_answer(record(3, 4)[2]) == [["qn0", "0"]], saved_answer(record(3, 4)[2])
            if untick:
                tick(page, ())
                page.wait_for_timeout(4000)
                assert saved_answer(record(3, 4)[2]) == [], saved_answer(record(3, 4)[2])
            page.locator("#assess-header .assess-header-tools button").last.click()
            page.get_by_text("Turn in early").click()
            page.get_by_role("alertdialog").get_by_role("button", name="Turn in").click()
            page.get_by_text("Turned in").first.wait_for()
            assert record(3, 4)[0] == score, "unticked %s: %s" % (untick, record(3, 4)[0])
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
        check_button(page).tap()
        page.locator(".answer-note", has_text="No try was used").wait_for()
        page.wait_for_timeout(1200)
        assert not sent and "No try was used" in said(page), (sent, said(page))
        check_button(page).tap()  # the second press sends it
        page.locator(".scoreresult").wait_for()
        assert len(sent) == 1 and tries() == [1], (sent, tries())
        assert "secondary" in check_button(page).get_attribute("class")

        box.tap()
        page.locator("#mqeditor").wait_for()
        page.wait_for_timeout(400)
        page.locator("#mqeditor .mqed-btn:visible").filter(has_text="⌫").first.tap()
        keys("4")
        page.wait_for_timeout(200)
        assert page.locator(".scoreresult").count() == 0, "a new answer still reads as wrong"
        assert "secondary" not in check_button(page).get_attribute("class"), "the button does not wake up for the keypad"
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
        comments = page.get_by_role("button", name="Read all feedback")
        box = comments.bounding_box()
        assert box and box["height"] >= 32, "the comments are not a link of their own: %s" % box
        assert page.locator("#myTable tbody tr").count() >= 3, "a student's grades are missing"
        practice = page.get_by_role("link", name="Explain your reasoning Practice only")
        assert "aid=2" in practice.get_attribute("href"), "missing work does not lead to its practice"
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
        add = page.get_by_role("button", name="Add selected questions")
        box = add.bounding_box()
        assert 0 <= box["y"] <= 20, "the add button does not stay at the top: %s" % box
        assert add.evaluate("""b => { const r = b.getBoundingClientRect();
            return b.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)); }"""), "covered"
        rest = page.get_by_role("button", name="Preview Selected").bounding_box()
        assert rest["y"] + rest["height"] < 0, "the other actions still cover the list"
        page.get_by_role("button", name="Options for adding").click()
        menu = page.locator("#addbar .splitbtn .dropdown-menu").bounding_box()
        assert menu["x"] >= 0 and menu["x"] + menu["width"] <= 390 and menu["y"] + menu["height"] <= 844, menu
        page.keyboard.press("Escape")
        add.click()
        page.get_by_text("Questions added.").wait_for()
        context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


def check_assignment_settings(browser):
    """A due date is changed from the first screen of the settings, and the save button comes to the teacher."""
    try:
        for size in SIZES:
            context, page = open_page(browser, size, "rrivera")
            go(page, "/course/addassessment.php?cid=1&id=3")
            due = page.locator("input[name=edate]")
            due.wait_for()
            bar = page.locator("#addform .stem-save")
            assert "stem-unsaved" not in bar.get_attribute("class"), "the save bar shows before anything changed"
            assert not page.get_by_text("Copy Options from").is_visible(), "rare options are on the first screen"
            assert due.is_visible() and overflow(page) <= 0, size
            more = page.locator(".stem-assessment-rest > summary")
            more.click()
            below = page.locator(".stem-assessment-rest fieldset").first.bounding_box()
            assert below["y"] >= more.bounding_box()["y"] + more.bounding_box()["height"] - 1, \
                "%s: the other options sit beside their heading" % size
            more.click()
            page.locator("iframe.tox-edit-area__iframe, .mce-edit-area iframe").first.content_frame \
                .locator("body").press_sequentially("x")
            assert "stem-unsaved" in bar.get_attribute("class"), "%s: typing in the editor does not count" % size
            go(page, "/course/addassessment.php?cid=1&id=3")
            due.wait_for()
            wanted = date.today() + timedelta(days=9)
            due.fill(wanted.isoformat())
            due.press("Tab")
            box = page.get_by_role("button", name="Save Changes").bounding_box()
            assert box["y"] + box["height"] <= SIZES[size][1], "%s: save is off the screen %s" % (size, box)
            page.get_by_role("button", name="Save Changes").click()
            page.wait_for_load_state("networkidle")
            go(page, "/course/addassessment.php?cid=1&id=3")
            assert page.locator("input[name=edate]").input_value() == wanted.isoformat(), "not saved"
            context.close()
    finally:
        subprocess.run(["sh", str(Path(__file__).with_name("reset.sh"))], check=True, stdout=subprocess.DEVNULL)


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
