"""Exercise written answers, grading and learner review in a disposable class.

Run like stemstudio_player.py with --image, --browser and --width 320 or 1180.
"""
import argparse
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import autosaved, classroom, login
from stemstudio_sketch_browser import button
from stemstudio_sketch_classroom import publish

DRAFT = {'title': 'Studio practice', 'questions': [
    {'type': 'multipart', 'title': 'Wave observation', 'prompt': 'Use the wave drawing to answer both parts.',
     'points': 3, 'diagram': {'id': 'native-wave', 'alt': 'A wave with several crests.'},
     'parts': [
         {'type': 'number', 'prompt': 'How many cycles in 1 second if the period is 0.5 seconds?',
          'number': '2', 'points': 1},
         {'type': 'essay', 'prompt': 'Describe how you measured one cycle.',
          'points': 2, 'rubric': 'Private method | 2'}]},
    {'type': 'essay', 'title': 'Light', 'prompt': 'Describe a fair test of light on seedlings.',
     'points': 2, 'rubric': 'Private criterion | 2'}]}

# Include a long, unbroken instrument identifier in both directions.
OBSERVATION = 'Measure from one crest to the next. Run ' + 'abc019' * 15
METHOD = 'Keep temperature constant and compare seedling heights.'
COMMENT = 'Check the run identifier ' + 'abc021' * 15


def contrast(page, base, theme):
    page.goto(base + '/forms.php?action=chguserinfo')
    page.locator('#usertheme').select_option(theme)
    page.locator('#useed').select_option('0')
    page.locator('#useeqed').select_option('0')
    # Keep the disposable account's deliberately empty email address.
    with page.expect_navigation():
        page.locator('#pageform').evaluate('form => form.submit()')


def fits(page, theme):
    expect(page.locator(f'link[rel="stylesheet"][href*="/themes/{theme}"]')).to_have_count(1)
    expect(page.locator('.questionpane > .question')).to_have_count(2)
    # The question has its own horizontal scroller. Measuring the page alone
    # misses a textarea clipped inside a perfectly fitting question.
    def check():
        overflow = page.evaluate("""() => {
            const boxes = document.querySelectorAll('.questionpane > .question, .question > .question,' +
                ' .scoredetails, .fbbox, .introtext[id^=qnwrap], textarea[name^=qn], input.text[name^=qn]');
            return [document.documentElement, ...boxes].filter(e => {
                const r = e.getBoundingClientRect();
                return r.width && (r.left < -1 || r.right > innerWidth + 1 || e.scrollWidth > e.clientWidth + 1);
            }).map(e => [e.id || e.className || e.tagName, e.clientWidth, e.scrollWidth]);
        }""")
        assert not overflow, overflow

    check()
    # A user stylesheet can enlarge answer text independently of viewport zoom.
    larger = page.add_style_tag(content='.question :is(input.text, textarea) { font-size: 200% !important }')
    check()
    larger.evaluate('e => e.remove()')


def configure(page, url):
    page.goto(url)
    # An existing assignment keeps these under "More options".
    rest = page.locator('details.stem-assessment-rest')
    if rest.get_attribute('open') is None:
        rest.locator('> summary').click()
    button(page, 'Expand All').first.click()
    page.locator('#subtype').select_option('by_assessment')
    page.locator('#displaymethod').select_option('full')
    page.locator('#defattempts').fill('1')
    for key, value in [('showscores', 'total'), ('viewingb', 'after_take'),
                       ('scoresingb', 'manual'), ('showwork', '0')]:
        page.locator('#' + key).select_option(value)
    with page.expect_response(lambda r: 'addassessment2.php' in r.url and r.request.method == 'POST') as saved:
        button(page, 'Save changes').first.click()
    assert saved.value.status in (200, 302, 303)
    page.wait_for_load_state()


def review(page):
    expect(page.locator('#qnwrap1001')).to_contain_text(OBSERVATION)
    expect(page.locator('#qnwrap1')).to_contain_text(METHOD)
    expect(page.locator('#qn1000')).to_have_value('2')
    expect(page.locator('textarea[name^=qn]')).to_have_count(0)


def run(browser, base, seed, width, theme):
    route = 'cid={cid}&aid={aid}'.format(**seed)
    gradebook = base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2])
    errors = []
    teacher = login(browser, base, seed['users']['teacher'], 1180, errors)
    student = login(browser, base, seed['users']['student'], width, errors, touch=width == 320)
    configure(teacher, base + '/course/addassessment2.php?cid={cid}&id={aid}'.format(**seed))
    publish(teacher, base, route, DRAFT)
    contrast(student, base, theme)
    student.goto(base + '/assess2/?' + route)
    start = student.get_by_role('button', name=re.compile('^(Start|Resume|Continue)')).first
    start.click()
    answers = [('#qn1000', '2'), ('#qn1001', OBSERVATION), ('#qn1', METHOD)]
    expect(student.locator('textarea[name^=qn]')).to_have_count(2)
    fits(student, theme)
    with autosaved(student, {selector[1:]: answer for selector, answer in answers}):
        for selector, answer in answers:
            field = student.locator(selector)
            if width == 320:
                field.tap()
            else:
                field.focus()
            expect(field).to_be_focused()
            field.fill(answer)
            field.press('Tab')
    fits(student, theme)
    student.reload()
    start.click()
    for selector, answer in answers:
        expect(student.locator(selector)).to_have_value(answer)
    fits(student, theme)
    with student.expect_response(lambda r: 'scorequestion.php' in r.url) as scored:
        button(student, 'Turn in').first.click()
        dialog = student.get_by_role('alertdialog')
        expect(dialog).to_contain_text(re.compile(r'You answered all \u2068?2\u2069? questions\.'))
        button(dialog, 'Turn in').click()
    assert scored.value.json()['score'] == 1 and 'Private ' not in scored.value.text()
    student.wait_for_url('**#/summary')

    other = 'highcontrast_dark.css' if theme == 'highcontrast.css' else 'highcontrast.css'
    contrast(teacher, base, other)
    teacher.set_viewport_size({'width': width, 'height': 720})
    teacher.goto(gradebook)
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 1/5')
    review(teacher)
    # Ungraded written work opens with its feedback box already showing.
    expect(teacher.locator('#fb0')).to_be_visible()
    teacher.locator('#fb0').focus()
    expect(teacher.locator('#fb0')).to_be_focused()
    teacher.locator('#fb0').fill(COMMENT)
    # Overall feedback stays folded away until the teacher asks for it.
    teacher.get_by_role('button', name='Comment on the whole assignment', exact=True).press('Enter')
    teacher.locator('#fbgen').fill('Lab feedback. ' + COMMENT)
    fits(teacher, other)
    fields = teacher.locator('.scoredetails input[type=text]')
    expect(fields).to_have_count(3)
    expect(fields.first).to_have_value('1')
    fields.nth(1).fill('2')
    fields.nth(2).fill('1')
    teacher.get_by_role('checkbox', name='Release grade to student on Save').check()
    with teacher.expect_response(lambda r: 'gbsave.php' in r.url) as saved:
        button(teacher, 'Save changes').click()
    assert saved.value.ok
    expect(teacher.locator('.gb-saved')).to_contain_text(re.compile(r'Score in gradebook: \u2068?4/5\b'))
    with student.expect_response(lambda r: 'gbloadassess.php' in r.url) as received:
        student.goto(gradebook)
    assert 'Private ' not in received.value.text()
    expect(student.locator('body')).to_contain_text('Score in Gradebook: 4/5')
    review(student)
    expect(student.locator('#qn1000')).to_be_disabled()
    # A learner reads the whole-assignment comment first.
    expect(student.locator('div.fbbox:visible')).to_have_text(['Lab feedback. ' + COMMENT, COMMENT])
    fits(student, theme)
    assert not errors, errors


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=320)
    parser.add_argument('--theme', choices=['highcontrast.css', 'highcontrast_dark.css'], default='highcontrast.css')
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            run(browser, base, seed, args.width, args.theme)
            print(args.browser, args.width, args.theme, 'answers restored, marked and released')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
