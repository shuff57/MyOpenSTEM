"""A box the student empties again is not an answer at turn-in time.

python -B tests/stemstudio_cleared_classroom.py --image IMAGE [--browser webkit]

A cleared box is still autosaved blank (so the old text stays gone). The header
count and the turn-in box must not count it, before or after a reload.
"""
import argparse
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright
from stemstudio_player import autosaved, classroom, login
from stemstudio_symbol_classroom import KEY, author

# Fluent wraps numbers in invisible direction marks.
MARKS = str.maketrans('', '', chr(0x2068) + chr(0x2069))


def one_sitting(teacher, base, route):
    teacher.goto(base + '/course/addassessment2.php?' + route.replace('aid=', 'id='))
    # An existing assignment keeps these under "More options".
    rest = teacher.locator('details.stem-assessment-rest')
    if rest.get_attribute('open') is None:
        rest.locator('> summary').click()
    teacher.get_by_role('button', name='Expand All', exact=True).first.click()
    teacher.locator('#subtype').select_option('by_assessment')
    teacher.locator('#displaymethod').select_option('full')
    teacher.locator('#defattempts').fill('1')
    with teacher.expect_response(lambda r: 'addassessment2.php' in r.url and r.request.method == 'POST'):
        teacher.get_by_role('button', name='Save changes', exact=True).first.click()
    teacher.wait_for_load_state()


def student(page, base, route):
    header = page.locator('#assess-header')
    pins = page.locator('#questionwrap0 .studio-answer-pin input:visible')

    def open_question():
        page.goto('about:blank')
        page.goto(base + '/assess2/?' + route)
        page.get_by_role('button', name=re.compile('^(Start|Resume|Continue)')).first.click()
        expect(pins).to_have_count(2)

    def turn_in_says(answered, text):
        expect(header).to_contain_text(re.compile('Answered:.*' + str(answered)))
        assert 'Answered: %d/1' % answered in header.inner_text().translate(MARKS)
        header.get_by_role('button', name='Turn in', exact=True).click()
        dialog = page.get_by_role('alertdialog')
        expect(dialog).to_be_visible()
        assert text in dialog.inner_text().translate(MARKS), dialog.inner_text()
        dialog.get_by_role('button', name='Keep working').click()
        expect(dialog).to_have_count(0)

    def enter(values, saved=True):
        def fill():
            for index, value in values.items():
                pins.nth(index).fill(value)
                pins.nth(index).blur()
        if not saved:
            return fill()
        with autosaved(page, {'qn' + str(1000 + i): value for i, value in values.items()}):
            fill()

    all_in, none_in = 'You answered the question.', 'No answer yet for question 1'
    open_question()
    turn_in_says(0, none_in)
    enter({0: KEY[0], 1: KEY[1]})
    turn_in_says(1, all_in)
    enter({0: ''})
    turn_in_says(0, 'Turn in')  # one part left: neither unanswered nor all answered
    header.get_by_role('button', name='Turn in', exact=True).click()
    dialog = page.get_by_role('alertdialog')
    assert not re.search('No answer yet|You answered', dialog.inner_text())
    dialog.get_by_role('button', name='Keep working').click()
    enter({1: ''}, saved=False)
    # Not counted before the autosave has run, and opening the Turn in box sends it at once.
    with autosaved(page, {'qn1001': ''}):
        turn_in_says(0, none_in)
    open_question()
    expect(pins.nth(0)).to_have_value('')
    expect(pins.nth(1)).to_have_value('')
    turn_in_says(0, none_in)
    enter({0: '0', 1: KEY[1]})  # zero is an answer
    turn_in_says(1, all_in)
    open_question()
    turn_in_says(1, all_in)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=390)
    args = parser.parse_args()
    try:
        with classroom(args.image) as (base, seed), sync_playwright() as pw:
            browser = getattr(pw, args.browser).launch()
            errors = []
            try:
                route = 'cid={cid}&aid={aid}'.format(**seed)
                teacher = login(browser, base, seed['users']['teacher'], 1180, errors)
                learner = login(browser, base, seed['users']['student'], args.width, errors,
                                touch=args.width < 500)
                for page in (teacher, learner):
                    page.set_default_timeout(15000)
                one_sitting(teacher, base, route)
                author(teacher, base, route)
                student(learner, base, route)
                assert not errors, errors
            finally:
                browser.close()
    except PlaywrightError as error:
        raise RuntimeError(str(error).split('Call log:', 1)[0].strip()) from None
    print(args.browser, args.width, 'cleared boxes are not counted as answers')


if __name__ == '__main__':
    main()
