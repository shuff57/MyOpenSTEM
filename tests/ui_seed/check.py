"""Browser checks of the teacher and student interface, on the seeded `moui` stack.

    sh tests/ui_seed/reset.sh && python3 tests/ui_seed/check.py [CHECK ...]

Each check is a function named check_*. Exit status 1 if any fails. Restore the data afterwards: a check may write.
"""
import os
import re
import subprocess
import sys
import traceback

from playwright.sync_api import sync_playwright

from capture import go, sign_in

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
    page.set_default_timeout(150000)
    if user:
        sign_in(page, user)
    return context, page


def overflow(page):
    return page.evaluate("document.documentElement.scrollWidth - window.innerWidth")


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
    """The class page's side column does not repeat the header."""
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    side = page.locator("#leftcontent").inner_text()
    for word in ("Roster", "Gradebook", "Messages", "Forums", "Calendar", "Log Out"):
        assert word not in side, "side column still lists " + word
    assert "Course Settings" in side
    context.close()
    context, page = open_page(browser, "laptop", "jprice")
    go(page, "/course/course.php?cid=1")
    assert page.locator("#leftcontent").count() == 0, "a student still has a side column"
    assert page.locator("#centercontent .item").count() >= 4, "assignments are missing"
    context.close()


def check_student_keeps_course_map(browser):
    """What only the student's old side column offered is in the Menu."""
    context, page = open_page(browser, "phone", "jprice")
    go(page, "/course/course.php?cid=1")
    page.locator("details.stem-menu > summary").click()
    assert page.locator("details.stem-menu a", has_text="Course Map").is_visible(), "no Course Map in the Menu"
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
        shown = " | ".join(page.locator(".stem-status").all_inner_texts())
        for word in words:
            assert word in shown, "%s: no %r in %r" % (user, word, shown)
        context.close()
    context, page = open_page(browser, "laptop", "rrivera")
    go(page, "/course/course.php?cid=1")
    assert page.locator(".stem-todo, .stem-status").count() == 0, "a teacher sees student status"
    context.close()


def check_todo_rules(browser):
    """Hidden, locked, excused and future work stays off the list; extensions bring work back."""
    root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    command = ["docker", "compose", "-p", "moui", "--env-file", os.path.expanduser("~/.cache/moui/pilot.env"),
               "-f", root + "/deploy/nas/compose.yaml", "exec", "-T", "--user", "www-data", "app", "php"]
    with open(os.path.join(root, "tests/ui_seed/todo_rules.php")) as script:
        result = subprocess.run(command, stdin=script, capture_output=True, text=True, timeout=600)
    assert result.returncode == 0 and "ok   extra time puts it back" in result.stdout, "todo_rules.php: " + result.stdout[-2000:]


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
