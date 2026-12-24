"""Offline, signed-in Studio to V2 substitution and integer arithmetic checks.

python3 -B tests/stemstudio_substitution_classroom.py --image <local image> --browser chromium --width 320
Uses the disposable classroom and cached MySQL image from stemstudio_player.
"""
import argparse
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_algebra_classroom import check_mobile_submit
from stemstudio_classroom_helpers import public_response
from stemstudio_player import SUBMIT, classroom, login
from stemstudio_sketch_v2 import form
from stemstudio_vector_classroom import action, button


# A valid expanded key, incorrect attempts, then equivalent expressions.
# The first wrong and first correct answers are also typed by the student.
CASES = [
    (dict(type='numfunc', prompt='Evaluate each function. f(t) = t^2 + 1; find f(2x).',
          expression='4x^2+1', variables='x'),
     ['(2y)^2+1', '4x^2+1.000001', '2x^2+1'], ['(2x)^2+1', '(8x^2+2)/2', '1+4x^2']),
    (dict(type='numfunc', prompt=r'Evaluate each function. \(h(u)=u^{3}+1\), evaluate \(h(y-1)\).',
          expression='y^3-3y^2+3y', variables='y'),
     ['(y-1)^3+1.000001', '(x-1)^3+1', 'y^3-3y^2+3y-1'], ['(y-1)^3+1', 'y(y^2-3y+3)', 'y^3-3y^2+3y']),
    (dict(type='number', prompt='Evaluate each expression. 6 × (19 − 4) + 3^4', number='171'),
     ['170.9999', '171.00001', '102'], ['171', '171.0']),
]
PRIVATE = re.compile(r'private-substitution|answerSeal|sourceCheck|worksheetImport|answerCheck|referenceKey', re.I)


def no_keys(text):
    compact = re.sub(r'[\s*]', '', text).replace('−', '-')
    assert '4x^2+1' not in compact and 'y^3-3y^2+3y' not in compact
    assert not re.search(r'(?<![\w.])171(?![\w.])', text)


def trial(page, card, value, expected):
    card.locator('[data-trial-field="qn0"]').fill(value)
    with action(page, 'trialItem') as score:
        button(card, 'Check trial score').click()
    assert score.value.json()['parts'] == [dict(credit=expected, points=2)], value


def author(page, base, route):
    page.goto(base + '/course/stemstudio.php?' + route)
    api = base + '/course/stemstudio-api.php?' + route + '&action='
    sync = page.locator('#studio-sync')
    cards = page.locator('#studio-draft-questions > fieldset')
    previews = page.locator('#studio-preview article')

    def call(name, data=None):
        headers = {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}
        result = page.request.fetch(api + name, method='POST' if data is not None else 'GET',
                                    headers=headers, data=data)
        assert result.ok, (name, result.status)
        return result.json()

    def load():
        expect(sync).to_have_text('Saved', timeout=15000)
        return call('load')['draft']['document']['questions']

    def reload():
        expect(page.locator('#studio-live')).not_to_contain_text('Updating…', timeout=15000)
        page.reload()
        expect(cards).to_have_count(len(CASES))
        return load()

    def save():
        with action(page, 'saveDraft') as response:
            page.locator('#studio-save-draft').click()
        result = response.value.json()
        assert result['saved']['document']['questions'] == load()
        return result['checks']

    # The only seeded state is the public exercise and its proposed answer.
    # Normalization must establish verification without provided receipts.
    items = [dict(q, worksheetImport=True, points=2, title=f'Private-substitution {i}')
             for i, (q, _, _) in enumerate(CASES)]
    draft = dict(title='Function practice', questions=items)
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    original = reload()
    for i, item in enumerate(original):
        assert item.get('verified') and item.get('answerVerified') and not item.get('approved')
        assert not {'answerSeal', 'answerCheck', 'sourceCheck'} & item.keys()
        assert ('Polynomial substitution' if i < 2 else 'Integer arithmetic') in item['verification']

    key = cards.first.get_by_label('Correct expression', exact=True)
    key.fill('4x^2+2')
    checks = save()
    assert 'error' in checks[0] and all(c.get('scoredParts') == 1 for c in checks[1:])
    expect(page.locator('#studio-publish')).to_be_disabled()
    held = reload()[0]
    assert not held.get('verified') and not held.get('approved') and held['expression'] == '4x^2+2'

    # Explicit teacher review of an equivalent reordered expression must
    # retain exact grading. Then restore the original automatic route.
    key.fill('1+4x^2')
    approval = cards.first.get_by_label('I checked the source, response type and answer')
    approval.check()
    assert save()[0].get('scoredParts') == 1
    assert load()[0]['approved']
    trial(page, previews.first, '4x^2+1.000001', 0)
    trial(page, previews.first, '(2x)^2+1', 1)
    key.fill('4x^2+1')
    expect(approval).not_to_be_checked()
    assert all(c.get('scoredParts') == 1 for c in save())
    saved = reload()
    for i, item in enumerate(saved):
        assert all(item[k] == v for k, v in items[i].items())
        assert item['verified'] and item['answerVerified'] and not item.get('approved')

    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    assert all(c.get('scoredParts') == 1 for c in checked.value.json()['checks'])
    expect(previews).to_have_count(len(CASES))
    for i, (item, wrong, right) in enumerate(CASES):
        card = previews.nth(i)
        if item['type'] == 'numfunc':
            expect(card).to_contain_text('Enter an equivalent polynomial in ' + item['variables'] + '.')
        for value in ['', *wrong]:
            trial(page, card, value, 0)
        for value in right:
            trial(page, card, value, 1)
        button(card, 'Reset response').click()
    assert load() == saved
    # Imported answers need the teacher's approval, then a fresh check, before
    # they can be published.
    expect(page.locator('#studio-publish')).to_be_disabled()
    for box in page.get_by_label('I checked the source, response type and answer').all():
        with action(page, 'autosave'):
            box.check()
    approved = load()
    # Approval may replace the automatic receipt. The question itself, its key
    # included, must not change.
    receipts = ('approved', 'verified', 'answerVerified', 'verification')
    content = lambda rows: [{k: v for k, v in row.items() if k not in receipts} for row in rows]
    assert all(item['approved'] for item in approved) and content(approved) == content(saved)
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    assert all(c.get('scoredParts') == 1 for c in checked.value.json()['checks'])
    with action(page, 'publish') as publish:
        page.locator('#studio-publish').click()
    document = publish.value.json()['saved']['document']
    assert document['questions'] == approved and len(set(document['published'])) == len(CASES)
    print('Verification, changed key, explicit review, reload, native Trial and publication passed.', flush=True)


def type_answer(page, card, value):
    math = card.locator('.mq-editable-field:visible')
    if not math.count():
        card.locator('input[name]:visible').fill(value)
        return
    math.click()
    page.keyboard.press('Control+a')
    # MathQuill wraps a selection when the next key is an opening bracket.
    # Delete the prior attempt before entering a new grouped expression.
    page.keyboard.press('Backspace')
    # Exit the superscript before typing the additive constant. The student
    # controls here intentionally use a single one-digit power.
    base, caret, tail = value.partition('^')
    page.keyboard.type(base)
    if caret:
        page.keyboard.type('^' + tail[0])
        page.keyboard.press('ArrowRight')
        page.keyboard.type(tail[1:])
    if page.viewport_size['width'] < 500:
        check_mobile_submit(page, math)
    else:
        page.keyboard.press('Tab')


def student(page, base, route):
    page.bring_to_front()
    page.goto(base + '/assess2/?' + route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as started:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(started.value, True)
    assert not PRIVATE.search(started.value.text())
    no_keys(started.value.text())
    for i, (item, wrong, right) in enumerate(CASES):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        card = page.locator(f'.question.qscope{i+1}:visible')
        expect(card).to_contain_text('Evaluate each ' + ('function' if i < 2 else 'expression'))
        if item['type'] == 'numfunc':
            expect(card).to_contain_text('Enter an equivalent polynomial in ' + item['variables'] + '.')
        assert not PRIVATE.search(card.inner_html())
        no_keys(card.inner_text())
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        for value, points in [(wrong[0], 0), (right[0], 2)]:
            type_answer(page, card, value)
            with page.expect_response(lambda r: 'scorequestion.php' in r.url) as result:
                page.get_by_role('button', name=SUBMIT).click()
            public_response(result.value, points == 0)
            assert not PRIVATE.search(result.value.text())
            if not points:
                no_keys(result.value.text())
            post = form(result.value.request)
            given, = [v for k, v in post.items() if re.fullmatch(r'qn\d+', k)]
            # Check the wrong expression really reached the scorer intact,
            # rather than receiving zero for an empty or truncated field.
            compact = re.sub(r'[\s*]', '', given).replace('−', '-')
            assert re.sub(r'\^\(([23])\)', r'^\1', compact) == value, (i, value, given)
            pattern = re.compile(rf'Score on last try: \u2068?{points}\u2069? of \u2068?2')
            expect(page.locator('.scoreresult:visible').first).to_contain_text(pattern)
        print('Student wrong and correct attempts passed for question', i+1, flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        errors = []
        try:
            route = 'cid={cid}&aid={aid}'.format(**seed)
            teacher, learner = [login(browser, base, seed['users'][role], args.width, errors, touch=args.width < 500)
                                for role in ('teacher', 'student')]
            for page in (teacher, learner):
                page.set_default_timeout(20000)
            author(teacher, base, route)
            student(learner, base, route)
            teacher.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2]))
            for label in ('Score in Gradebook', 'Score on this attempt'):
                expect(teacher.locator('body')).to_contain_text(f'{label}: 6/6')
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'two polynomial substitutions, integer arithmetic and gradebook 6/6 passed')


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as exc:
        raise RuntimeError(str(exc).split('Call log:', 1)[0].strip()) from None
