"""Offline Studio to V2 chemistry balancing, teacher edits and weighted credit.

python3 -B tests/stemstudio_balance_classroom.py --image <local image> --browser chromium --width 320
Requires the cached application and MySQL images used by stemstudio_player.
"""
import argparse
import json
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_classroom_helpers import public_response
from stemstudio_player import SUBMIT, classroom, container, login
from stemstudio_sketch_v2 import form
from stemstudio_vector_classroom import action, button


REACTION = 'Balance the equation: ___ CH₄ + ___ O₂ → ___ CO₂ + ___ H₂O ___ : ___ : ___ : ___'
ORIGINAL = 'Balance the equation: 2 H2 + ___ O2 -> ___ H2O'
EDITED = ORIGINAL.replace('2 H2', '4 H2')
COPIED = ORIGINAL.replace('2 H2', '6 H2')
FORMULAS = (['CH₄', 'O₂', 'CO₂', 'H₂O'], ['O2', 'H2O'])
POINTS = ([0.25, 0.5, 1, 1.25], [1, 1])
METHANE = ['1', '2', '1', '2']
WATER = ['2', '4']
COPY_KEY = ['3', '6']
STALE = ['1', '2']
SOURCE_KEY = '2H2 + 1O2 -> 2H2O'
REFERENCE = 'Worksheet reference for comparison only'
PRIVATE = re.compile(r'private-balance|referenceKey|answerSeal|sourceCheck|worksheetImport|'
                     r'Worksheet reference for comparison only|Review coefficients|'
                     r'coefficientFor|sourceWarning|1CH4|1CO2|(?:2|4)H2\s*\+\s*(?:1|2)O2', re.I)


def questions(image):
    # Start with only the printed tasks. Ask the same local planner that handles
    # a new import to propose answers and parts, with no synthetic approvals.
    prepare = r"""
    chdir('/var/www/html');
    require_once 'includes/sanitize.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    require_once 'includes/stemstudiobalancefields.php';
    $questions=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
    foreach ($questions as &$q) stemStudioPlanBalance($q);
    echo json_encode($questions,JSON_THROW_ON_ERROR);
    """
    source = [dict(type='essay', worksheetImport=True, title=f'Private-balance {i}',
                   prompt=prompt, points=3-i) for i, prompt in enumerate((REACTION, ORIGINAL))]
    planned = container('run', '--pull=never', '--network=none', '--rm', '-i',
                        '--entrypoint', 'php', image, '-r', prepare, data=json.dumps(source))
    items = json.loads(planned.stdout)
    assert len(items) == 2
    for i, item in enumerate(items):
        assert item['type'] == 'multipart' and item['prompt'] == source[i]['prompt']
        assert not item.get('verified') and not item.get('approved')
        assert [p['coefficientFor'] for p in item['parts']] == FORMULAS[i]
        assert [p['number'] for p in item['parts']] == (METHANE, STALE)[i]
        assert all(p['tolerance'] == '0' for p in item['parts'])
    return items


def verify(items, edited):
    assert [item['points'] for item in items] == [3, 2]
    assert items[1]['referenceKey'] == SOURCE_KEY
    assert [item['prompt'] for item in items] == [REACTION, EDITED if edited else ORIGINAL]
    for i, item in enumerate(items):
        assert item.get('approved')
        assert [p['number'] for p in item['parts']] == (METHANE, WATER if edited else STALE)[i]
        assert [p['points'] for p in item['parts']] == POINTS[i]
        assert all(p['tolerance'] == '0' for p in item['parts'])


def equation(scope, i, *, player=False):
    line = scope.locator('.studio-coefficient-line')
    expect(line).to_have_count(1)
    labels = line.locator('label')
    expect(labels).to_have_count(len(FORMULAS[i]))
    for position, species in enumerate(FORMULAS[i]):
        label = labels.nth(position)
        expect(label).to_have_attribute('title', 'Coefficient of ' + species)
        # The live player annotates unequal weighting alongside each formula.
        text = label.text_content().strip()
        if player and (i == 0 or text.startswith('(')):
            points = re.escape(str(POINTS[i][position]))
            assert re.fullmatch(rf'\({points} points?\)\s*{re.escape(species)}', text), text
        else:
            assert text == species, text
        expect(label.locator('input')).to_be_visible()
    expect(line.locator('input')).to_have_count(len(FORMULAS[i]))
    expect(scope).not_to_contain_text('___')
    if i:
        expect(line).to_contain_text('4 H2')
        expect(scope).not_to_contain_text(re.compile(r'smallest|lowest|least', re.I))
        expect(scope).to_contain_text('Use whole-number coefficients consistent with the printed values, including any 1s.')
    else:
        expect(scope).to_contain_text(re.compile(r'smallest whole-number coefficients.*including any 1s', re.I))


def trial(page, card, values, credits, weights):
    fields = card.locator('[data-trial-field]')
    expect(fields).to_have_count(len(values))
    for n, value in enumerate(values):
        fields.nth(n).fill(value)
    with action(page, 'trialItem') as result:
        button(card, 'Check trial score').click()
    assert result.value.json()['parts'] == [
        dict(credit=credit, points=weight) for credit, weight in zip(credits, weights, strict=True)
    ], values


def studio_api(page, base, route):
    api = base + '/course/stemstudio-api.php?' + route + '&action='

    def call(name, data=None, status=200):
        headers = {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}
        response = page.request.fetch(api + name, method='GET' if data is None else 'POST',
                                      headers=headers, data=data)
        assert response.status == status, (name, response.status)
        return response.json()

    return call


def author(page, base, route, items):
    page.goto(base + '/course/stemstudio.php?' + route)
    call = studio_api(page, base, route)
    cards = page.locator('#studio-draft-questions > fieldset')
    previews = page.locator('#studio-preview article')
    publish = page.locator('#studio-publish')
    approval = 'I checked the source, response type and answer'
    sign = [cards.nth(i).get_by_label(approval) for i in range(2)]

    def load():
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
        return call('load')['draft']

    def reload():
        expect(page.locator('#studio-live')).not_to_contain_text('Updating…', timeout=15000)
        page.reload()
        expect(cards).to_have_count(2)
        return load()['document']['questions']

    def save():
        with action(page, 'saveDraft') as response:
            page.locator('#studio-save-draft').click()
        body = response.value.json()
        assert body['saved']['document'] == load()['document']
        return body['checks']

    def check():
        for box in sign:
            expect(box).to_be_checked()
        with action(page, 'check') as checked:
            page.locator('#studio-check').click()
        assert [c['scoredParts'] for c in checked.value.json()['checks']] == [4, 2]
        expect(previews).to_have_count(2)
        expect(publish).to_be_enabled()

    draft = dict(title='Balancing reactions', questions=items)
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    original = reload()
    assert all(not q.get('approved') and not q.get('verified') for q in original)
    parts = cards.first.locator('.studio-parts > fieldset')
    expect(parts).to_have_count(4)
    for n, share in enumerate(POINTS[0]):
        parts.nth(n).get_by_label('Points', exact=True).fill(str(share))
    for box in sign:
        expect(box).not_to_be_checked()
        box.check()
    assert [c['scoredParts'] for c in save()] == [4, 2]
    verify(reload(), False)
    check()
    trial(page, previews.last, STALE, [1, 1], POINTS[1])

    # Change one printed value and nothing else. Even explicit human approval
    # cannot authorize grading with the obsolete key for the earlier ratio.
    cards.last.locator('[data-review-field="prompt"]').first.fill(EDITED)
    expect(sign[0]).to_be_checked()
    expect(sign[1]).not_to_be_checked()
    before = load()['document']['questions']
    with action(page, 'autosave') as autosave:
        sign[1].check()
    assert autosave.value.ok and load()['document']['questions'] == before
    expect(sign[0]).to_be_checked()
    expect(sign[1]).not_to_be_checked()
    expect(cards.first.locator('.studio-approval-issue')).to_be_hidden()
    notice = cards.last.locator('.studio-approval-issue')
    expect(notice).to_be_visible()
    expect(notice).to_contain_text('O2, H2O')
    expect(notice).to_contain_text('Review coefficients')
    checks = save()
    problem = checks[1]['error']
    assert checks[0]['scoredParts'] == 4 and 'O2, H2O' in problem and 'Review coefficients' in problem, problem
    expect(previews.last.locator('.studio-error')).to_have_text(problem)
    expect(publish).to_be_disabled()
    saved = load()
    stale = saved['document']['questions'][1]
    assert stale['prompt'] == EDITED and [p['number'] for p in stale['parts']] == STALE
    assert not stale.get('verified') and not stale.get('approved')
    expect(sign[1]).not_to_be_checked()
    # Exercise the server boundary, independent of the disabled button.
    attempt = dict(saved['document'], questions=[saved['document']['questions'][0], dict(stale, approved=True)])
    denied = call('publish', dict(draft=attempt, revision=saved['revision']), 422)
    assert denied['error'] == problem
    assert load() == saved and not saved['document'].get('published')

    reference = cards.last.get_by_label(REFERENCE, exact=True)
    expect(reference).to_have_value(SOURCE_KEY)
    review = cards.last.locator('.studio-balance-review')
    summary = review.locator('summary')
    expect(summary).to_have_text('Review coefficients')
    with action(page, 'balanceOptions') as proposal:
        summary.click()
    assert proposal.value.json()['fields'] == [
        dict(formula=formula, number=value, change=True)
        for formula, value in zip(FORMULAS[1], WATER, strict=True)]
    expect(review.locator('strong')).to_have_text('4H2 + 2O2 → 4H2O')
    expect(review.locator('li')).to_have_text(['Part 1 · O2 · 1 → 2', 'Part 2 · H2O · 2 → 4'])
    assert load() == saved
    button(review, 'Use balanced coefficients').click()
    expect(summary).to_be_focused()
    expect(notice).to_be_hidden()
    expect(sign[0]).to_be_checked()
    expect(sign[1]).not_to_be_checked()
    expect(reference).to_have_value(SOURCE_KEY)
    expect(publish).to_be_disabled()
    revised = load()['document']['questions']
    corrected = [dict(p, number=value) for p, value in zip(stale['parts'], WATER, strict=True)]
    assert revised == [saved['document']['questions'][0], dict(stale, parts=corrected)]
    page.locator('#studio-undo-draft').click()
    assert load()['document'] == saved['document']
    page.locator('#studio-redo-draft').click()
    assert load()['document']['questions'] == revised
    assert 'approve' in save()[1]['error']
    assert reload() == revised
    expect(reference).to_have_value(SOURCE_KEY)
    with action(page, 'balanceOptions'):
        summary.click()
    expect(review.get_by_role('status')).to_contain_text('balance every element')
    expect(button(review, 'Use balanced coefficients')).to_have_count(0)
    expect(sign[1]).not_to_be_checked()
    sign[1].check()
    assert [c['scoredParts'] for c in save()] == [4, 2]
    final = reload()
    verify(final, True)
    check()
    for i in range(2):
        equation(previews.nth(i).locator('.studio-question-preview'), i)
    # An empty box whose coefficient is 1 counts as that 1; an empty 2 does not.
    trial(page, previews.first, ['', '2', '1', '2'], [1, 1, 1, 1], POINTS[0])
    trial(page, previews.first, ['1', '2', '', '2'], [1, 1, 1, 1], POINTS[0])
    trial(page, previews.first, ['1', '', '1', '2'], [1, 0, 1, 1], POINTS[0])
    trial(page, previews.first, ['2', '4', '2', '4'], [0, 0, 0, 0], POINTS[0])
    trial(page, previews.first, METHANE, [1, 1, 1, 1], POINTS[0])
    trial(page, previews.last, STALE, [0, 0], POINTS[1])
    trial(page, previews.last, WATER, [1, 1], POINTS[1])
    assert load()['document']['questions'] == final
    with action(page, 'publish') as response:
        publish.click()
    document = response.value.json()['saved']['document']
    assert document['questions'] == final and len(set(document['published'])) == 2
    print('Stale approval denied, repair, Undo/Redo, review, save/reopen, Trial and publish passed.', flush=True)
    return document


def student(page, base, route):
    page.bring_to_front()
    page.goto(base + '/assess2/?' + route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as started:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(started.value, True)
    assert not PRIVATE.search(started.value.text())
    attempts = [
        [(['2', '4', '2', '4'], 0), (['', '2', '1', '2'], 2.75), (METHANE, 3)],
        [(STALE, 0), (WATER, 2)],
    ]
    for i, stages in enumerate(attempts):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        card = page.locator(f'.question.qscope{i+1}:visible')
        equation(card, i, player=True)
        fields = card.locator('input[name]:visible')
        expect(fields).to_have_count(len(FORMULAS[i]))
        assert all(fields.nth(n).input_value() == '' for n in range(len(FORMULAS[i])))
        assert not PRIVATE.search(card.inner_html())
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        for values, earned in stages:
            for n, value in enumerate(values):
                fields.nth(n).fill(value)
            with page.expect_response(lambda r: 'scorequestion.php' in r.url) as result:
                page.get_by_role('button', name=SUBMIT).click()
            public_response(result.value, earned != 3-i)
            assert not PRIVATE.search(result.value.text())
            post = form(result.value.request)
            given = [post[k] for k in sorted(post) if re.fullmatch(r'qn\d+', k)]
            assert given == values, (given, values)
            expected = re.compile(rf'Score on last try: \u2068?{re.escape(str(earned))}\u2069? of \u2068?{3-i}')
            expect(page.locator('.scoreresult:visible').first).to_contain_text(expected)
        print('Student scores passed for question', i+1, [s for _, s in stages], flush=True)


def gradebook(page, base, route, uid, ids):
    # Read the scored versions served to the actual instructor. A matching
    # total alone would miss a replaced question or missing previous tries.
    with page.expect_response(lambda r: 'gbloadassess.php' in r.url) as response:
        page.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(uid))
    for label in ('Score in Gradebook', 'Score on this attempt'):
        expect(page.locator('body')).to_contain_text(f'{label}: 5/5')
    record = response.value.json()
    attempt, = record['assess_versions']
    assert record['gbscore'] == attempt['score'] == 5 and record['scored_version'] == 0
    versions = []
    assert len(attempt['questions']) == 2
    for i, (question,) in enumerate(attempt['questions']):
        assert int(question['qid']) == ids[i] and question['scored']
        assert question['score'] == 3-i and question['rawscore'] == 1
        assert [part['score'] for part in question['parts']] == POINTS[i]
        if i:
            assert question['other_tries'] == [['1', '2'], ['2', '4']], question['other_tries']
        versions.append({k: question[k] for k in ('qid', 'qsetid', 'ver', 'seed', 'try', 'score', 'parts',
                                                   'other_tries', 'other_tries_time')})
    return attempt['starttime'], attempt['lastchange'], versions


def after_grading(page, base, route, uid, document):
    ids = document['published']
    earned = gradebook(page, base, route, uid, ids)
    page.goto(base + '/course/stemstudio.php?' + route)
    call = studio_api(page, base, route)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(page.locator('#studio-published-note')).to_be_visible()
    expect(cards).to_have_count(2)
    expect(cards.locator('input, textarea, .studio-balance-review')).to_have_count(0)
    cards.last.get_by_text('Prompt, answers and rubric', exact=True).click()
    expect(cards.last).to_contain_text(REFERENCE + ' · ' + SOURCE_KEY)
    initial = call('load')['draft']
    assert initial['document'] == document

    def assigned():
        # Compare two independent sources: the editable private originals and
        # the answer sheet rendered from the live assigned question sets.
        listing = call('publishedQuestions', {})['questions']
        assert [entry['id'] for entry in listing] == ids
        copies = [call('copyPublished', dict(id=qid))['question'] for qid in ids]
        assert copies[1]['prompt'] == EDITED and copies[1]['referenceKey'] == SOURCE_KEY
        sheet = call('worksheetSource', {})['worksheet']['questions']
        assert [int(item['qid']) for item in sheet] == ids
        for i, values in enumerate((METHANE, WATER)):
            assert not copies[i].get('approved') and not copies[i].get('verified')
            assert [p['number'] for p in copies[i]['parts']] == values
            assert sheet[i]['parts'] == POINTS[i] and sheet[i]['points'] == 3-i
            assert sheet[i]['key'].splitlines() == [
                f'Part {n}. {value}' for n, value in enumerate(values, 1)], sheet[i]['key']
        assert '4 H2' in sheet[1]['html'] and '6 H2' not in sheet[1]['html']
        return copies

    originals = assigned()
    # Try replacing the second key on the actual published document before
    # creating any new draft. The teacher cannot override a started attempt.
    stored = document['questions'][1]
    replacements = [dict(p, number=x) for p, x in zip(stored['parts'], COPY_KEY, strict=True)]
    altered = dict(stored, parts=replacements, approved=True)
    forged = dict(document, questions=[document['questions'][0], altered])
    refusal = call('publish', dict(draft=forged, revision=initial['revision']), 409)
    assert 'Students have already started' in refusal['error']
    assert call('load')['draft'] == initial

    with action(page, 'autosave'):
        button(cards.last, 'Copy to new draft').click()
    expect(cards).to_have_count(1)
    card = cards.first
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).not_to_be_checked()
    expect(card.get_by_label(REFERENCE, exact=True)).to_have_value(SOURCE_KEY)
    copy = call('load')['draft']['document']
    assert 'published' not in copy and len(copy['questions']) == 1
    item, = copy['questions']
    assert not item.get('approved') and item['parts'] == originals[1]['parts']
    card.locator('[data-review-field="prompt"]').first.fill(COPIED)
    review = card.locator('.studio-balance-review')
    with action(page, 'balanceOptions'):
        review.locator('summary').click()
    expect(review.locator('strong')).to_have_text('6H2 + 3O2 → 6H2O')
    button(review, 'Use balanced coefficients').click()
    expect(approval).not_to_be_checked()
    approval.check()
    with action(page, 'saveDraft') as response:
        page.locator('#studio-save-draft').click()
    saved = response.value.json()['saved']
    draft = saved['document']
    revised, = draft['questions']
    assert revised['approved'] and revised['prompt'] == COPIED and 'published' not in draft
    assert revised['referenceKey'] == SOURCE_KEY and revised['points'] == 2
    assert revised['parts'] == replacements
    preview = page.locator('#studio-preview article')
    trial(page, preview, WATER, [0, 0], POINTS[1])
    trial(page, preview, COPY_KEY, [1, 1], POINTS[1])
    assert assigned() == originals

    # An approved new exercise still cannot be added to an assessment in use.
    refusal = call('publish', dict(draft=draft, revision=saved['revision']), 409)
    assert 'Students have already started' in refusal['error']
    assert call('load')['draft'] == saved
    # Replay the old published envelope with its IDs, the original printed
    # value and the new answers. An old revision is refused. At the current
    # revision autosave can replace only the private draft slot. It drops the
    # publication marker and the inappropriate approval.
    call('autosave', dict(draft=forged, revision=initial['revision']), 409)
    assert call('load')['draft'] == saved
    updated = call('autosave', dict(draft=forged, revision=saved['revision']))
    private = call('load')['draft']
    assert private['revision'] == updated['revision'] and 'published' not in private['document']
    held = private['document']['questions'][1]
    assert not held.get('approved') and not held.get('verified')
    assert [p['number'] for p in held['parts']] == COPY_KEY and held['prompt'] == EDITED
    refusal = call('publish', dict(draft=forged, revision=updated['revision']), 409)
    assert 'Students have already started' in refusal['error']
    assert call('load')['draft'] == private and assigned() == originals
    assert gradebook(page, base, route, uid, ids) == earned
    print('Graded original, assigned keys, printed answers and student attempts unchanged after copy and repair.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    items = questions(args.image)
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        errors = []
        try:
            route = 'cid={cid}&aid={aid}'.format(**seed)
            teacher, learner = [login(browser, base, seed['users'][role], args.width, errors, touch=args.width < 500)
                                for role in ('teacher', 'student')]
            for page in (teacher, learner):
                page.set_default_timeout(20000)
            held = []
            teacher.on('response', lambda r: r.status == 422 and r.url.endswith('&action=acceptance')
                       and held.append((r.status, r.url.split('?')[0], r.json()['error'])))
            published = author(teacher, base, route, items)
            # A held table has no accepted-answer notes; the server says why.
            for status, url, reason in held:
                # Half-typed points can be asked about too, depending on timing.
                assert 'choose Review' in reason or 'whole-number total' in reason, reason
                errors.remove((status, url))
            student(learner, base, route)
            after_grading(teacher, base, route, seed['users']['student'][2], published)
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'six graded coefficients, fixed-value edit and gradebook 5/5 passed')


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as exc:
        raise RuntimeError(str(exc).split('Call log:', 1)[0].strip()) from None
