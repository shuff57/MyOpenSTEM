"""Review imported atomic keys, then grade the repaired table in a disposable V2 class.

python3 -B tests/stemstudio_atomic_classroom.py --image <local image> --width 320
Uses the isolated MySQL, app and synthetic accounts from stemstudio_player.
"""
import argparse
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_balance_classroom import studio_api, trial
from stemstudio_classroom_helpers import public_response
from stemstudio_player import SUBMIT, classroom, login
from stemstudio_sketch_v2 import form
from stemstudio_vector_classroom import action, button


BASE = 'Complete the table for neutral atoms.'
PROMPT = BASE + ' Round each atomic mass to the nearest whole number to estimate its mass number.'
HEADERS = ['Element', 'Atomic number', 'Atomic mass', 'Mass number', 'Neutrons']
GIVENS = [['Lithium', '3', '6.94'], ['Carbon', '6', '12.011']]
WEIGHTS = [1, 3, 2, 4]
WRONG = ['8', '5', '13', '7']
# Each wrong pair is internally consistent, but contradicts the printed mass.
# From the directions the mass estimates are 7 and 12. Subtract 3 and 6 respectively.
RIGHT = ['7', '4', '12', '6']
BASIS = ['Round 6.94 to 7.',
         'Round 6.94 to 7. Subtract the atomic number from the mass number. 7 − 3 = 4.',
         'Round 12.011 to 12.',
         'Round 12.011 to 12. Subtract the atomic number from the mass number. 12 − 6 = 6.']
ATTEMPTS = [(WRONG, [0, 0, 0, 0], 0),
            (['7', '5', '12', '7'], [1, 0, 1, 0], 3),
            (RIGHT, [1, 1, 1, 1], 10)]
PRIVATE = re.compile(r'Atomic-private|worksheetImport|answerSeal|sourceCheck|atomicOptions|'
                     r'Use checked values|Review atomic values|Round 6\.94 to 7|Round 12\.011 to 12|'
                     r'Subtract the atomic number from the mass number', re.I)


def table(keys):
    cells = [dict(answer=key, weight=w) for key, w in zip(keys, WEIGHTS, strict=True)]
    return dict(rows=[HEADERS, GIVENS[0] + cells[:2], GIVENS[1] + cells[2:]])


def author(page, base, route):
    page.goto(base + '/course/stemstudio.php?' + route)
    call = studio_api(page, base, route)
    card = page.locator('#studio-draft-questions > fieldset')
    approval = card.get_by_label('I checked the source, response type and answer')
    warning = card.locator('.studio-approval-issue')
    panel = card.locator('.studio-atomic-review')
    summary = panel.locator('summary')
    apply = button(panel, 'Use checked values')
    preview = page.locator('#studio-preview article')
    publish = page.locator('#studio-publish')
    sync = page.locator('#studio-sync')

    def load():
        expect(sync).to_have_text('Saved', timeout=20000)
        return call('load')['draft']

    def read():
        item, = load()['document']['questions']
        return item

    def keys(expected):
        fields = card.locator('table.gridded input[data-review-field=answer]')
        expect(fields).to_have_count(4)
        assert fields.evaluate_all('els=>els.map(el=>el.value)') == expected
        assert read()['table'] == table(expected)

    def review():
        expect(summary).to_have_text('Review atomic values')
        with action(page, 'atomicOptions') as options:
            summary.click()
        assert options.value.ok and 'no-store' in options.value.headers['cache-control']
        return options.value.json()

    def check():
        with action(page, 'check') as response:
            page.locator('#studio-check').click()
        result, = response.value.json()['checks']
        expect(preview).to_have_count(1)
        return result

    # Begin with no stated rounding rule. Opening the review must not adopt
    # even an internally consistent mass/neutron pair or invent a convention.
    original = dict(title='Atomic-private source', type='table', points=10,
                    worksheetImport=True, prompt=BASE, table=table(WRONG))
    draft = dict(title='Atoms and estimated mass numbers', questions=[original])
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    page.reload()
    expect(card).to_have_count(1)
    loaded = read()
    assert loaded == dict(original, answerVerified=False, verified=False, verification='')
    blocked = review()
    assert not blocked['changes'] and blocked['checked'] == 0
    assert 'specify rounding to the nearest whole number' in blocked['issue']
    expect(panel.get_by_role('status')).to_have_text(blocked['issue'])
    expect(apply).to_have_count(0)
    expect(approval).not_to_be_checked()
    expect(publish).to_be_disabled()
    keys(WRONG)
    assert read() == loaded

    # A teacher can approve a genuinely unresolved case based on classroom
    # context. That decision isn't an automatic check or an authority to
    # publish after adding a contradictory rounding rule.
    approval.check()
    assert read() == dict(loaded, approved=True)
    expect(approval).to_be_checked()
    expect(warning).to_be_hidden()
    assert check()['scoredParts'] == 4
    expect(publish).to_be_enabled()
    card.locator('[data-review-field=prompt]').first.fill(PROMPT)
    expect(summary).to_be_visible()
    expect(panel).not_to_have_attribute('open', '')
    assert read()['prompt'] == PROMPT
    expect(approval).not_to_be_checked()
    expect(publish).to_be_disabled()
    # The rejected approval has to clear on autosave itself, before a full
    # preview or reload. A second attempt must not slip past the same hold.
    stale = dict(loaded, prompt=PROMPT, approved=False)
    for _ in range(2):
        with action(page, 'autosave') as autosave:
            approval.check()
        assert autosave.value.ok
        assert read() == stale
        expect(approval).not_to_be_checked()
        expect(warning).to_be_visible()
        expect(warning).to_contain_text('row 1, column 4')
        expect(warning).to_contain_text('Review atomic values')
        expect(sync).to_have_text('Saved')
        expect(publish).to_be_disabled()
    with action(page, 'saveDraft') as saved:
        page.locator('#studio-save-draft').click()
    body = saved.value.json()
    error = body['checks'][0]['error']
    assert 'Review atomic values' in error and 'row 1, column 4' in error, error
    expect(preview.locator('.studio-error')).to_have_text(error)
    expect(publish).to_be_disabled()
    expect(approval).not_to_be_checked()
    snapshot = load()
    assert snapshot['document'] == body['saved']['document']
    assert snapshot['document']['questions'] == [stale] and not snapshot['document'].get('published')
    # A stale browser that still posts an approval cannot bypass the hold.
    attempted = dict(snapshot['document'], questions=[dict(stale, approved=True)])
    denied = call('publish', dict(draft=attempted, revision=snapshot['revision']), 422)
    assert denied['error'] == error and load() == snapshot
    keys(WRONG)

    # Both the private API response and visible explanations must address the
    # same four cells. Inspecting the proposal leaves the draft untouched.
    proposed = review()
    changes, lines = [], []
    for i, basis in enumerate(BASIS):
        row, col = 1 + i // 2, 3 + i % 2
        element = GIVENS[row-1][0]
        changes.append(dict(row=row, col=col, element=element, before=WRONG[i], answer=RIGHT[i], basis=basis))
        lines.append(f'Table row {row} · {HEADERS[col]} · {element} · {WRONG[i]} → {RIGHT[i]}. {basis}')
    assert proposed == dict(issue='', checked=4, changes=changes), proposed
    expect(panel.locator('li')).to_have_text(lines)
    assert read() == stale
    keys(WRONG)
    apply.click()
    expect(summary).to_be_focused()
    expect(approval).not_to_be_checked()
    expect(publish).to_be_disabled()
    keys(RIGHT)
    corrected = read()
    assert corrected == dict(stale, table=table(RIGHT))
    expect(warning).to_be_hidden()
    expect(approval).to_be_enabled()
    page.locator('#studio-undo-draft').click()
    keys(WRONG)
    assert read() == stale
    page.locator('#studio-redo-draft').click()
    keys(RIGHT)
    assert read() == corrected
    expect(warning).to_be_hidden()
    expect(approval).not_to_be_checked()
    page.reload()
    expect(card).to_have_count(1)
    assert read() == corrected
    expect(approval).not_to_be_checked()
    expect(publish).to_be_disabled()
    assert review() == dict(issue='', checked=4, changes=[])
    expect(panel.get_by_role('status')).to_contain_text('No changes suggested')
    expect(apply).to_have_count(0)
    approval.check()
    approved = read()
    assert approved == dict(corrected, approved=True)
    expect(approval).to_be_checked()
    expect(warning).to_be_hidden()
    assert check()['scoredParts'] == 4
    for answers, credits, _ in ATTEMPTS:
        trial(page, preview, answers, credits, WEIGHTS)
    assert read() == approved
    with action(page, 'publish') as published:
        publish.click()
    document = published.value.json()['saved']['document']
    assert document['questions'] == [approved]
    qid, = document['published']
    page.reload()
    expect(sync).to_have_text('Added to assessment')
    assert call('load')['draft']['document'] == document
    print('Rounding hold, four proofs, Undo/Redo, reapproval, Trial and publish passed', flush=True)
    return qid


def student(page, base, route):
    page.bring_to_front()
    page.goto(base + '/assess2/?' + route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as opened:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(opened.value, True)
    assert not PRIVATE.search(opened.value.text())
    scope = page.locator('.question.qscope1:visible')
    expect(scope).to_contain_text(PROMPT)
    assert not PRIVATE.search(scope.inner_html())
    grid = scope.locator('table.gridded')
    rows = grid.locator('tr')
    expect(rows).to_have_count(3)
    expect(rows.first.locator('th,td')).to_have_text(HEADERS)
    for r, givens in enumerate(GIVENS):
        cells = rows.nth(r+1).locator('th,td')
        expect(cells).to_have_count(5)
        for c, value in enumerate(givens):
            expect(cells.nth(c)).to_have_text(value)
        for c in (3, 4):
            expect(cells.nth(c).locator('input[name^="qn"]:visible')).to_have_value('')
    fields = grid.locator('input[name^="qn"]:visible')
    expect(fields).to_have_count(4)
    # Check unreleased keys in the actual response cells, separate from the
    # same small integers legitimately printed as givens in other columns.
    for i, field in enumerate(fields.all()):
        clues = field.evaluate("""el => [el.defaultValue, el.placeholder, el.title,
            el.closest('td').textContent].map(v => v.trim())""")
        assert not any(v in (RIGHT[i], WRONG[i]) for v in clues)
    for values, _, earned in ATTEMPTS:
        for i, value in enumerate(values):
            field = fields.nth(i)
            if field.input_value() != value:
                field.fill(value)
        with page.expect_response(lambda r: 'scorequestion.php' in r.url) as scored:
            page.get_by_role('button', name=SUBMIT).click()
        public_response(scored.value, earned < 10)
        assert not PRIVATE.search(scored.value.text())
        post = form(scored.value.request)
        assert [post[k] for k in sorted(post) if re.fullmatch(r'qn\d+', k)] == values
        score = re.compile(rf'Score on last try: \u2068?{earned}\u2069? of \u2068?10')
        expect(page.locator('.scoreresult:visible').first).to_contain_text(score)
        print('Student earned', earned, 'of 10', flush=True)


def gradebook(page, base, route, uid, qid):
    page.bring_to_front()
    with page.expect_response(lambda r: 'gbloadassess.php' in r.url) as report:
        page.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(uid))
    for label in ('Score in Gradebook', 'Score on this attempt'):
        expect(page.locator('body')).to_contain_text(f'{label}: 10/10')
    record = report.value.json()
    attempt, = record['assess_versions']
    assert record['gbscore'] == attempt['score'] == 10
    (question,), = attempt['questions']
    assert int(question['qid']) == qid and question['scored'] and question['score'] == 10
    assert [p['score'] for p in question['parts']] == WEIGHTS
    # The gradebook keeps prior responses by part, recording changes only.
    # Each field changed once. Both masses changed before the neutron counts.
    assert question['other_tries'] == [[before, after] for before, after in zip(WRONG, RIGHT, strict=True)]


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
            teacher, learner = [login(browser, base, seed['users'][role], args.width, errors,
                                      touch=args.width < 500) for role in ('teacher', 'student')]
            for page in (teacher, learner):
                page.set_default_timeout(20000)
            held = []
            teacher.on('response', lambda r: r.status == 422 and r.url.endswith('&action=acceptance')
                       and held.append((r.status, r.url.split('?')[0], r.json()['error'])))
            qid = author(teacher, base, route)
            # A held table has no accepted-answer notes; the server says why.
            for status, url, reason in held:
                assert 'choose Review' in reason, reason
                errors.remove((status, url))
            student(learner, base, route)
            gradebook(teacher, base, route, seed['users']['student'][2], qid)
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'four atomic repairs and weighted gradebook 10/10 passed')


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as exc:
        raise RuntimeError(str(exc).split('Call log:', 1)[0].strip()) from None
