"""Check sign-in card privacy on the local UI fixtures. Never log or copy a password outside the page."""
from check import choose_students, go, open_page, overflow, restore, sync_playwright


def check_cards(browser, size, replace):
    context, page = open_page(browser, size, "rrivera" if replace else "nalvarez")
    try:
        page.add_init_script("""Object.defineProperty(navigator, 'clipboard', {
            value: {writeText: async text => {window.copied = text}}
        })""")
        if replace:
            go(page, "/course/listusers.php?cid=1")
            choose_students(page)
            for student in ("Sam Whitfield", "Maya Chen"):
                page.get_by_label("Select " + student).check()
            page.get_by_role("button", name="New sign-in cards").click()
            action, count = "Make new passwords", 2
        else:
            go(page, "/course/addstudents.php?cid=2")
            names = ["Ari Reed", "Ben West", "Cora Lake", "Dale Stone", "Eli Rose", "Fran Bell", "Gia Gold"]
            page.locator("#names").fill("\n".join(names))
            action, count = "Add 7 students", len(names)

        hide = page.get_by_label("Hide sign-in details on screen")
        hide.check()
        assert hide.locator("..").bounding_box()["height"] >= 44
        with page.expect_navigation() as navigation:
            page.get_by_role("button", name=action, exact=True).click()
        # Already hidden in the server response, before scripts have a chance to run.
        assert 'id="stem-signin-list" hidden' in navigation.value.text()
        table = page.locator("#stem-signin-list table")
        assert hide.is_checked() and table.is_hidden() and overflow(page) <= 0
        assert hide.locator("..").bounding_box()["height"] >= 44
        assert page.locator(".stem-cards").is_hidden()
        page.locator(".stem-signins-next").click()
        page.get_by_role("dialog").get_by_role("button", name="Stay on this page").click()
        assert table.is_hidden()
        hide.press("Space")
        assert table.is_visible() and table.locator("tbody tr").count() == count
        hide.check()
        assert table.is_hidden()

        page.emulate_media(media="print")
        assert page.locator(".stem-cards li:visible").count() == count
        assert table.is_hidden()
        page.emulate_media(media="screen")
        assert table.is_hidden() and page.locator(".stem-cards").is_hidden()
        page.get_by_role("button", name="Copy this list").click()
        page.get_by_role("button", name="Copied").wait_for()
        assert page.eval_on_selector_all("#stem-signin-list td", """cells =>
            cells.every(cell => cell.textContent.trim() && window.copied.includes(cell.textContent.trim()))""")
        assert table.is_hidden() and overflow(page) <= 0
    finally:
        context.close()


if __name__ == "__main__":
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch()
            for size, replace in (("laptop", False), ("phone", True)):
                restore()
                check_cards(browser, size, replace)
                print("PASS", size, "replacement cards" if replace else "new cards")
            browser.close()
    finally:
        restore()
