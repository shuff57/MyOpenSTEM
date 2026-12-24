"""Publish, attempt and inspect a Studio draft in an isolated replica.

Run with --image <locally built NAS image>. Needs Podman, cached MySQL 8.4,
Node, and Python Playwright. The app cannot reach a model or an external DB.
"""
import argparse
from contextlib import ExitStack, contextmanager
import json
from pathlib import Path
import re
import secrets
import socket
import subprocess
import time
from xml.etree import ElementTree
from zipfile import ZipFile

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
QUESTION_COUNT = 12
# The pilot names the button for what it does: a scored, written or unscored answer.
# Its accessible name also carries the hidden question number.
SUBMIT = re.compile(r"^(Check|Save|Submit) (answer|all parts)\b", re.I)


def container(*args, data=None, check=True):
    return subprocess.run(["podman", *args], input=data, text=True, check=check, timeout=150,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE)


@contextmanager
def classroom(image):
    tag = "studio-class-" + secrets.token_hex(6)
    app, db = tag + "-app", tag + "-db"
    dbpass = secrets.token_hex(16)
    # No host data directory, credentials, DNS to the outside or published DB port.
    with ExitStack() as cleanup:
        container("network", "create", "--internal", tag)
        cleanup.callback(container, "network", "rm", tag, check=False)
        container("run", "-d", "--pull=never", "--name", db, "--network", tag,
                  "--network-alias", "db", "--tmpfs", "/var/lib/mysql",
                  "-e", "MYSQL_DATABASE=imathas", "-e", "MYSQL_USER=imathas",
                  "-e", "MYSQL_PASSWORD=" + dbpass, "-e", "MYSQL_ROOT_PASSWORD=" + secrets.token_hex(16),
                  "docker.io/library/mysql:8.4")
        cleanup.callback(container, "rm", "-fv", db, check=False)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            address = "127.0.0.1:" + str(sock.getsockname()[1])
        base = "http://" + address
        container("run", "-d", "--pull=never", "--name", app, "--network", tag,
                  "-p", address + ":80", "-e", "IMATHAS_URL=" + base,
                  "-e", "IMATHAS_DB_PASSWORD=" + dbpass,
                  "-e", "IMATHAS_FILE_PRESECRET=" + secrets.token_hex(24),
                  "-e", "IMATHAS_FILE_SIGSECRET=" + secrets.token_hex(24), image)
        cleanup.callback(container, "rm", "-fv", app, check=False)
        for _ in range(90):
            # The temporary MySQL server used during setup has only a Unix socket.
            ready = container("exec", db, "sh", "-c", 'MYSQL_PWD="$MYSQL_PASSWORD" mysql '
                              '-h 127.0.0.1 --protocol=tcp -u imathas imathas -Nse "SELECT 1"', check=False)
            if ready.returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError("Disposable database did not start")
        boot = container("exec", "-i", "--user", "www-data", app, "php", "/opt/imathas/bootstrap.php",
                         data=secrets.token_hex(24) + "Aa9!")
        assert "Database setup complete" in boot.stdout
        seed = container("exec", "-i", "--user", "www-data", "-e", "STEM_STUDIO_DISPOSABLE_TEST=1",
                         app, "php", data=Path(__file__).with_name("studio_player_seed.php").read_text())
        yield base, json.loads(seed.stdout)


@contextmanager
def autosaved(page, expected, check=None):
    """Change answers inside the block, then wait for the app to autosave them itself.

    There is no Save button unless a save fails. The changes may arrive in more
    than one request. ``expected`` maps input names to the values last sent.
    """
    from stemstudio_sketch_v2 import form
    received = []

    def seen(response):
        if "autosave.php" in response.url:
            received.append(response)

    page.on("response", seen)
    try:
        yield
        sent, read, deadline = {}, 0, time.monotonic() + 20
        while True:
            while read < len(received):
                response = received[read]
                read += 1
                assert response.ok, ("Autosave failed", response.status)
                result = response.json()
                assert result.get("autosave") == "done" and not result.get("warning"), result
                if check:
                    check(response)
                sent.update(form(response.request))
            if all(sent.get(name) == value for name, value in expected.items()):
                break
            assert time.monotonic() < deadline, ("Autosave changed or missed an answer",
                                                 {name: (value, sent.get(name)) for name, value in expected.items()
                                                  if sent.get(name) != value})
            page.wait_for_timeout(100)
        header = page.locator("#assess-header")
        expect(header.locator(".save-status")).to_have_text("Progress saved")
        expect(header.get_by_role("button", name="Save progress")).to_have_count(0)
    finally:
        page.remove_listener("response", seen)


def draft():
    js = "import {templates} from './javascript/stemstudio-templates.js';console.log(JSON.stringify(templates()))"
    items = json.loads(subprocess.check_output(["node", "--input-type=module", "-e", js], cwd=ROOT))
    by_title = {item["title"]: item["question"] for item in items}
    questions = [by_title[title] for title in [
        "Complete a Punnett square", "Recipe batches", "Line graph of plant growth",
        "Right triangle", "Which points satisfy the inequality?"]]
    # Missing the last point earns 200/201, which rounds to one gradebook point.
    for target, weight in zip(questions[2]["targets"], [1, 100, 100, 1], strict=True):
        target[2] = weight
    questions.append(dict(
        title="Track motion", type="multipart", worksheetImport=True, approved=False, points=2,
        prompt="A cart starts at x = 0.50 m and comes to rest at x = 0 m. Give the displacement and final speed.",
        parts=[
            dict(type="number", prompt="Displacement = ___ m", number="−.50", tolerance="0", points=1),
            dict(type="number", prompt="Final speed = ___ m/s", number="0", tolerance="0", points=1)
        ]))
    questions.extend([
        dict(title="Even numbers", type="multans", points=1, prompt="Select every even number.",
             correct="0", correct2="2", wrong1="1", wrong2="3"),
        by_title["Supplementary angles"], by_title["From flower to fruit"],
        dict(title="PRIVATE teacher solution", type="number", prompt="Double {{value}}.",
             number="8", points=1, variants="4,8\n9,18"),
        dict(by_title["Select segments on a distance–time graph"], points=2),
        dict(title="Small lengths", type="number", points=1,
             prompt="Report two micrometres with units to three significant figures.",
             number="2.00e-6", units="m", sigfigs="3")
    ])
    return {"title": "Studio practice", "questions": questions}


def login(browser, base, user, width, errors, *, touch=False):
    name, password, _ = user
    # Route interception cancels WebKit's unload beacon as the old page
    # disappears. Leave local requests native and block outside traffic.
    ctx = browser.new_context(viewport={"width": width, "height": 850}, service_workers="block", has_touch=touch,
                              proxy={"server": "http://127.0.0.1:9", "bypass": "127.0.0.1"})
    page = ctx.new_page()
    page.on("pageerror", lambda exc: errors.append(str(exc)))
    page.on("response", lambda r: errors.append((r.status, r.url.split("?")[0])) if r.status >= 400 else None)
    response = ctx.request.post(base + "/index.php", max_redirects=0, form={
        "username": name, "password": password, "tzname": "UTC", "tzoffset": "0"})
    assert response.status in (302, 303)
    return page


def publish(page, base, route):
    page.goto(base + "/course/stemstudio.php?" + route)
    token = page.locator("#stem-studio").get_attribute("data-token")
    saved = page.request.post(base + "/course/stemstudio-api.php?" + route + "&action=autosave",
                              headers={"X-STEM-STUDIO": token}, data={"draft": draft(), "revision": 0})
    assert saved.ok and saved.json()["revision"] == 1
    page.reload()
    approval = page.get_by_label("I checked the source, response type and answer")
    expect(approval).not_to_be_checked()
    with page.expect_response(lambda r: "action=autosave" in r.url) as response:
        approval.check()
    assert response.value.ok
    expect(page.locator("#studio-sync")).to_have_text("Saved")
    page.reload()
    expect(approval).to_be_checked()
    with page.expect_response(lambda r: "action=check" in r.url) as response:
        page.locator("#studio-check").click()
    checks = response.value.json()["checks"]
    assert len(checks) == QUESTION_COUNT and all("error" not in check for check in checks), [c.get("error") for c in checks]
    with page.expect_response(lambda r: "action=publish" in r.url) as response:
        page.locator("#studio-publish").click()
    published = response.value.json()["saved"]["document"]["published"]
    assert len(set(published)) == QUESTION_COUNT


def paper_copies(page, errors):
    page.locator('[data-tab="worksheet"]').click()
    with page.expect_popup() as popup:
        page.locator("#studio-versions").click()
    versions = popup.value
    versions.on("pageerror", lambda exc: errors.append(str(exc)))
    versions.on("response", lambda r: errors.append((r.status, r.url.split("?")[0])) if r.status >= 400 else None)
    try:
        items = versions.locator(".worksheet-question")
        expect(items).to_have_count(4 * QUESTION_COUNT, timeout=15000)
        versions.wait_for_load_state()
        assert "PRIVATE" not in versions.content()
        expect(versions.locator(".worksheet-answer")).to_have_count(2 * QUESTION_COUNT)
        expect(versions.locator("input, select, textarea")).to_have_count(0)
        for copy, (value, key) in enumerate([(4, 8), (9, 18)]):
            position = QUESTION_COUNT * copy
            for i in range(position, position + QUESTION_COUNT):
                expect(items.nth(i).locator(".worksheet-answer")).to_have_count(0)
            student = items.nth(position + 9)
            teacher = items.nth(position + 2 * QUESTION_COUNT + 9)
            expect(student.locator("h2")).to_have_text("Question 10 (1 point)")
            for card in [student, teacher]:
                expect(card).to_contain_text(f"Double {value}.")
            expect(student).not_to_contain_text(re.compile(rf"\b{key}\b"))
            expect(teacher.locator(".worksheet-answer")).to_have_text(str(key))
            segment = items.nth(position + 10)
            expect(segment).to_contain_text("Choose all matching segments")
            expect(segment.locator("img")).to_have_count(1)
            expect(segment).not_to_contain_text("AB,DE")
            expect(items.nth(position + 2 * QUESTION_COUNT + 10).locator(".worksheet-answer")).to_have_text("AB,DE")
            expect(items.nth(position + 5)).to_contain_text("Displacement = __________ m")
            expect(items.nth(position + 5)).to_contain_text("Final speed = __________ m/s")
            expect(items.nth(position + 1).locator(".studio-paper-part")).to_have_count(6)
        assert versions.locator("img[data-worksheet-figure]").count() >= 4
        assert versions.locator("img").evaluate_all("imgs => imgs.length && imgs.every(i => i.complete && i.naturalWidth)")
        # The print shortcut defaults to student copies. Simulate the
        # browser's print/afterprint lifecycle without opening the OS dialog.
        versions.evaluate("window.print = () => { window.which = document.body.dataset.print; }")
        versions.emulate_media(media="print")
        expect(versions.locator(".worksheet-answer:visible")).to_have_count(0)
        expect(versions.locator(".worksheet-version:visible")).to_have_count(2)
        for mode, visible, keys in [("key", 2, 2 * QUESTION_COUNT), ("all", 4, 2 * QUESTION_COUNT), ("student", 2, 0)]:
            versions.emulate_media(media="screen")
            versions.locator(f'button[data-print="{mode}"]').click()
            assert versions.evaluate("window.which") == mode
            versions.emulate_media(media="print")
            expect(versions.locator(".worksheet-version:visible")).to_have_count(visible)
            expect(versions.locator(".worksheet-answer:visible")).to_have_count(keys)
            versions.evaluate("window.dispatchEvent(new Event('afterprint'))")
            expect(versions.locator(".worksheet-answer:visible")).to_have_count(0)
    finally:
        versions.close()
    with page.expect_response(lambda r: "action=worksheetSource" in r.url) as response:
        page.locator("#studio-load-sheet").click()
    source = response.value.json()["worksheet"]
    assert len(source["questions"]) == QUESTION_COUNT and "PRIVATE" not in json.dumps(source)
    headings = page.get_by_label("Printed heading (optional)")
    expect(headings).to_have_count(QUESTION_COUNT)
    headings.first.fill("Inheritance")
    with page.expect_response(lambda r: "action=saveWorksheet" in r.url) as response:
        page.locator("#studio-save-sheet").click()
    saved = response.value.json()["saved"]["document"]
    assert saved["questions"][0]["title"] == "Inheritance"
    assert [q["key"] for q in saved["questions"]] == [q["key"] for q in source["questions"]]
    assert saved["figures"] == source["figures"] and len(saved["figures"]) >= 1
    page.reload()
    page.locator('[data-tab="worksheet"]').click()
    expect(headings.first).to_have_value("Inheritance")
    # Refreshing the shelf after an edit must carry the image even if the
    # corresponding question was removed before the last save.
    page.locator("#studio-sheet-items > li").nth(2).get_by_role("button", name="Remove", exact=True).click()
    with page.expect_response(lambda r: "action=saveWorksheet" in r.url) as response:
        page.locator("#studio-save-sheet").click()
    fewer = response.value.json()["saved"]["document"]
    assert len(fewer.get("figures", {})) < len(saved["figures"])
    page.locator("#studio-load-sheet").click()
    page.get_by_role("button", name="Add Question 3", exact=True).click()
    expect(headings).to_have_count(QUESTION_COUNT)
    graph = page.locator("#studio-sheet-items .studio-question-html").last.locator("img[data-worksheet-figure]")
    expect(graph).to_be_visible()
    asset = graph.get_attribute("data-worksheet-figure")
    assert asset and asset in saved["figures"]
    with page.expect_download(timeout=30000) as student_docx:
        page.locator("#studio-docx").click()
    with ZipFile(student_docx.value.path()) as doc:
        root = ElementTree.fromstring(doc.read("word/document.xml"))
        body = " ".join(root.itertext())
        assert "PRIVATE" not in body and "Answer key" not in body and "Teacher review" not in body
        assert "Inheritance" in body and "Double " in body
        assert "Choose all matching segments" in body and "AB,DE" not in body
        assert len([name for name in doc.namelist() if name.startswith("word/media/")]) >= 2
    page.locator(".studio-worksheet-exports summary").click()
    with page.expect_popup() as popup:
        page.locator("#studio-print").click()
    student = popup.value
    try:
        expect(student.locator(".worksheet-question")).to_have_count(QUESTION_COUNT)
        student.wait_for_load_state()
        expect(student.locator("h2").first).to_have_text("1. Inheritance (4 points)")
        expect(student.locator(".worksheet-answer")).to_have_count(0)
        expect(student.locator(".worksheet-question").last.locator("img")).to_have_count(1)
        assert student.locator("img").evaluate_all("imgs => imgs.length && imgs.every(i => i.complete && i.naturalWidth)")
        assert "PRIVATE" not in student.content()
    finally:
        student.close()
    portable_copies(page, asset)


def portable_copies(page, graph_id):
    # Test the downloaded bytes. The editor can show an image that did
    # not survive JSON serialization after the last diagram was removed.
    for button, suffix in [("download", ".worksheet.json"), ("vershion", ".parrot.json")]:
        with page.expect_response(lambda r: "action=checkWorksheet" in r.url) as check, page.expect_download() as export:
            page.locator("#studio-" + button).click()
        canonical = check.value.json()["worksheet"]
        assert graph_id in canonical["figures"]
        file = export.value
        assert file.suggested_filename.endswith(suffix)
        contents = file.path().read_bytes()
        assert b"PRIVATE" not in contents
        with page.expect_response(lambda r: "action=openWorksheet" in r.url) as opened:
            page.locator("#studio-import").set_input_files({
                "name": file.suggested_filename, "mimeType": "application/json", "buffer": contents})
        assert opened.value.ok
        restored = opened.value.json()["worksheet"]
        assert canonical["figures"][graph_id] == restored["figures"][graph_id]
        assert graph_id in restored["questions"][-1]["html"]
        assert len(restored["questions"]) == QUESTION_COUNT
        if button == "download":
            assert restored == canonical
        for a, b in zip(canonical["questions"], restored["questions"], strict=True):
            for field in ["title", "points", "parts", "key"]:
                assert a[field] == b[field], (button, field, a[field], b[field])
            assert a["html"].count("<img") == b["html"].count("<img")
        expect(page.locator("#studio-sheet-items .studio-question-html").nth(1).locator("table .studio-paper-part")).to_have_count(6)
        expect(page.locator("#studio-sheet-items .studio-question-html").last.locator("img")).to_be_visible()
        page.locator("#studio-undo").click()


def attempt(page, teacher, gradebook):
    def submit(earned, possible):
        with page.expect_response(lambda r: "scorequestion.php" in r.url) as response:
            page.get_by_role("button", name=SUBMIT).click()
        assert response.value.ok
        pattern = rf"Score on last try: \u2068?{earned}\u2069? of \u2068?{possible}\u2069?"
        expect(page.locator(".scoreresult:visible").first).to_contain_text(re.compile(pattern))

    def onwards():
        page.get_by_role("link", name=re.compile("Next question", re.I)).first.click()

    def resume_at(number):
        page.reload()
        start.click()
        page.locator(".qsteps .qstep").nth(number - 1).click()

    start = page.get_by_role("button", name=re.compile("^(Start|Resume|Continue)$")).first
    start.click()
    inputs = page.locator(".studio-answer-pin input:visible")
    expect(inputs).to_have_count(4)
    header = page.locator("#assess-header")
    save = header.get_by_role("button", name="Save progress")
    expect(save).to_have_count(0)
    page.evaluate("() => document.fonts.ready")
    header_height = header.bounding_box()["height"]
    expect(page.locator(".studio-answer-pin .question-part-points:visible")).to_have_count(0)
    expect(page.locator(".studio-diagram .question-part-points:visible")).to_have_count(4)
    values = ["TT", "Tt", "Tt", "TT"]
    with autosaved(page, {inputs.nth(i).get_attribute("name"): value for i, value in enumerate(values)}):
        for i, value in enumerate(values):
            inputs.nth(i).fill(value)
        inputs.last.blur()
    assert abs(header.bounding_box()["height"] - header_height) <= 1
    page.reload()
    start.click()
    for i, value in enumerate(values):
        expect(inputs.nth(i)).to_have_value(value)
    submit(3, 4)
    inputs.nth(3).fill("tt")
    submit(4, 4)
    onwards()
    cells = page.locator("table input[name^=qn]:visible")
    expect(cells).to_have_count(6)
    for i, value in enumerate(["6", "4", "4", "8", "18", "12"]):
        cells.nth(i).fill(value)
    submit(6, 6)
    onwards()

    def place(letter, height):
        page.get_by_label("y for " + letter, exact=True).select_option(height)
        page.get_by_role("button", name="Place " + letter, exact=True).click()

    for label, height in zip("BCD", ["6", "8", "7"]):
        place(label, height)
    submit(1, 1)
    partial = re.compile(r"Partial credit .*99\.5\u2069?%")
    expect(page.locator(".scoreresult.partial:visible").first).to_contain_text(partial)
    teacher.goto(gradebook)
    expect(teacher.locator("body")).to_contain_text(partial)
    page.locator(".fp-board:visible").get_by_role("button", name=re.compile("^D ")).click()
    place("D", "8")
    submit(1, 1)
    expect(page.locator(".scoreresult.correct:visible").first).to_be_visible()
    onwards()
    expect(inputs).to_have_count(1)
    inputs.fill("5.3")
    submit(1, 1)
    onwards()
    for label in ("(1, 1)", "(−2, 0)"):
        page.get_by_text(label, exact=True).first.click()
    submit(1, 1)
    onwards()
    blanks = page.locator("input[name^=qn]:visible")
    expect(blanks).to_have_count(2)
    expect(page.locator(".question-part-points:visible")).to_have_count(2)
    expect(page.locator("body")).not_to_contain_text("___")
    for i, (label, unit) in enumerate([("Displacement", "m"), ("Final speed", "m/s")]):
        text = blanks.nth(i).evaluate("""input => {
            let el = input.parentElement;
            while (!el.textContent.includes('=') && el.parentElement) el = el.parentElement;
            const copy = el.cloneNode(true);
            copy.querySelector('input[name="' + input.name + '"]').replaceWith('FIELD');
            return copy.textContent.replace(/\\s+/g, ' ').trim();
        }""")
        assert f"{label} = FIELD {unit}" in text, text
    blanks.first.fill("0.5")
    blanks.last.fill("0")
    submit(1, 2)
    blanks.first.fill("-0.5")
    submit(2, 2)
    onwards()
    # Preserve a literal "0" as an option when shuffled. Clearing the last
    # checkbox must also survive navigating away with an unfinished answer.
    choices = page.get_by_role("group", name="Question 7 Select one or more answers")
    expect(choices.get_by_role("checkbox")).to_have_count(4)
    zero = choices.get_by_role("checkbox", name="0", exact=True)
    zero.check()
    resume_at(7)
    expect(zero).to_be_checked()
    zero.uncheck()
    resume_at(7)
    expect(zero).not_to_be_checked()
    zero.check()
    choices.get_by_role("checkbox", name="2", exact=True).check()
    submit(1, 1)
    onwards()
    # The keyboard-only route sets 65 degrees, then restores it on resume.
    ray = page.locator(".fangle-ray:visible")
    for key in ("Home", "Shift+ArrowRight", "Shift+ArrowRight", "ArrowRight", "ArrowRight", "ArrowRight"):
        ray.press(key)
    resume_at(8)
    angle = page.locator("input[name^=qn]:visible")
    expect(angle).to_have_value("65")
    # Exercise the shipped helper bundle as well as the native scorer.
    # Pasted digits must not join on reload. A degree sign must survive.
    angle.fill("6\t5")
    angle.blur()
    resume_at(8)
    expect(angle).to_have_value("6\t5")
    submit(0, 1)
    angle.fill("65°")
    angle.blur()
    resume_at(8)
    expect(angle).to_have_value("65°")
    submit(1, 1)
    onwards()
    flower = page.locator('div[id^="flower3d_"][data-ready]:visible')
    parts = flower.locator(".fl-plant-parts button")
    expect(parts).to_have_count(10)
    parts.nth(6).click()
    submit(1, 2)
    parts.nth(7).click()
    submit(2, 2)
    onwards()
    prompt = page.get_by_text(re.compile(r"Double (4|9)\.")).last
    expect(prompt).to_be_visible()
    assert "PRIVATE" not in page.locator("body").inner_text()
    blanks.fill("8" if "Double 4." in prompt.inner_text() else "18")
    submit(1, 1)
    onwards()
    # Exercise the actual bundled collector through a partial score, a
    # reload with a second unsubmitted segment and a keyboard selection.
    board = page.locator(".fseg-board:visible")
    buttons = board.locator("button.fseg-choice")
    expect(buttons).to_have_count(5)
    expect(board).not_to_contain_text("AB,DE")
    ab = board.locator('button[data-segment="AB"]')
    de = board.locator('button[data-segment="DE"]')
    ab.press("Space")
    expect(ab).to_have_attribute("aria-pressed", "true")
    submit(1, 2)
    de.click()
    expect(de).to_have_attribute("aria-pressed", "true")
    resume_at(11)
    for button in [ab, de]:
        expect(button).to_have_attribute("aria-pressed", "true")
    expect(board.locator('button.fseg-choice[aria-pressed="true"]')).to_have_count(2)
    submit(2, 2)
    onwards()
    # A unit-bearing value retains its significant zeroes and Unicode prefix.
    blanks.fill("2.0 µm")
    submit(0, 1)
    exact = "+2.00\u202fμm"
    blanks.fill(exact)
    blanks.blur()
    resume_at(12)
    expect(blanks).to_have_value(exact)
    submit(1, 1)
    expect(page.locator("body")).to_contain_text(re.compile(r"Score: \u2068?23\u2069?/\u2068?23"))
    teacher.reload()
    expect(teacher.locator("body")).to_contain_text("Score in Gradebook: 23/23")
    expect(teacher.locator("body")).to_contain_text("Score on this attempt: 23/23")
    expect(teacher.locator("body")).not_to_contain_text(partial)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--image", required=True, help="Local NAS image built from the candidate")
    parser.add_argument("--browser", choices=["chromium", "firefox", "webkit"], default="chromium")
    parser.add_argument("--width", type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            errors = []
            route = "cid={cid}&aid={aid}".format(**seed)
            teacher = login(browser, base, seed["users"]["teacher"], args.width, errors)
            publish(teacher, base, route)
            paper_copies(teacher, errors)
            student = login(browser, base, seed["users"]["student"], args.width, errors)
            student.goto(base + "/assess2/?" + route)
            gradebook = base + "/assess2/gbviewassess.php?" + route + "&uid=" + str(seed["users"]["student"][2])
            attempt(student, teacher, gradebook)
            assert not errors, errors
            print(args.browser, args.width, "published 12, checked paper versions and separate keys, resumed pins, checkboxes, ray, segments and units, retried 3/4, 99.5% and 1/2, gradebook 23/23")
        finally:
            browser.close()


if __name__ == "__main__":
    main()
