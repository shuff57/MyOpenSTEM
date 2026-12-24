"""Teacher angle correction through the student gradebook, offline.

python3 -B tests/stemstudio_angle_repair_classroom.py --image <local image> --browser chromium --width 320
Requires a local app image with verSHion and the cached disposable MySQL image.
"""
import argparse
from hashlib import sha256
import json
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import SUBMIT, classroom, login
from stemstudio_vector_classroom import action, button


PROMPT = 'Find the missing angle y.'
PIN = dict(x=76, y=24, width=32)
ANSWER = str(90 - 18)
PRIVATE = re.compile(r'private-fan|originalCrop|worksheetAngle|sourceCheck|answerSeal|answerCheck|referenceKey', re.I)


def source_crop(call):
    # Render an original printed exercise without the guided editor's
    # worksheetAngle vertex. Only its raster and description enter the draft.
    geometry = dict(nodes=dict(O=[28, 268], A=[268, 268], B=[256.254, 193.836], C=[28, 28]),
                    segments=[{'from': 'O', 'to': ray, 'width': 3} for ray in 'ABC'],
                    angles=[{'vertex': 'O', 'from': 'A', 'to': 'C', 'right': True, 'radius': 20}],
                    labels=[dict(text='18°', at=[214, 244], size=21), dict(text='y°', at=[104, 159], size=21)])
    params = dict(width=300, height=300, font='Sans', diagram=json.dumps(geometry))
    image = call('renderFigure', dict(id='geometry-diagram', params=params))
    assert re.fullmatch(r'studio-[a-f0-9]{64}', image['id'])
    return dict(id=image['id'], alt='A square marks the right angle. The adjacent angles are 18° and y°.')


def repaired(item, crop, pin=None):
    assert item['worksheetImport'] and item['type'] == 'number' and item['points'] == 2
    assert item['number'] == ANSWER and item['tolerance'] == '0.2' and not item.get('referenceKey')
    assert item['prompt'] == PROMPT and item.get('pin') == pin
    assert not any(item.get(k) for k in ('approved', 'verified', 'answerVerified', 'verification'))
    assert not {'sourceCheck', 'answerCheck', 'answerSeal'} & item.keys()
    figure = item['diagram']
    assert figure['id'] != crop['id'] and figure['originalCrop'] == crop
    assert figure['source'] == 'geometry-diagram' and 'missing' not in figure
    assert '18°' in figure['alt'] and 'y°' in figure['alt'] and ANSWER not in figure['alt']
    drawing = json.loads(figure['params']['diagram'])
    assert set(drawing) == {'nodes', 'segments', 'angles'}
    a, b, mark = drawing['angles']
    assert a['label'] == '18°' and b['label'] == 'y°' and mark['right'] and 'label' not in mark


def author(page, base, route):
    page.goto(base + '/course/stemstudio.php?' + route)
    api = base + '/course/stemstudio-api.php?' + route + '&action='
    card = page.locator('#studio-draft-questions > fieldset')
    approval = card.get_by_label('I checked the source, response type and answer')
    sync = page.locator('#studio-sync')
    live = page.locator('#studio-live')

    def call(name, data=None):
        headers = {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}
        result = page.request.fetch(api + name, method='POST' if data is not None else 'GET',
                                    headers=headers, data=data)
        assert result.ok, (name, result.status)
        return result.json()

    def current():
        expect(sync).to_have_text('Saved', timeout=15000)
        item, = call('load')['draft']['document']['questions']
        return item

    def reload():
        expect(live).not_to_contain_text('Updating…', timeout=15000)
        page.reload()
        expect(card).to_have_count(1)
        return current()

    def apply(answer_only=False):
        button(card, 'Edit angles' if answer_only else 'Build editable angles').click()
        dialog = page.get_by_role('dialog', name='Match the angles')
        kind = dialog.get_by_label('Outer angle')
        given = dialog.get_by_label('Given 1 (degrees)')
        if answer_only:
            expect(kind).to_have_value('right')
            expect(given).to_have_value('18')
        else:
            kind.select_option('right')
            given.fill('18')
        fix = dialog.get_by_role('checkbox', name=re.compile('^Use calculated answer'))
        expect(fix).to_be_visible(timeout=15000)
        expect(fix).not_to_be_checked()
        expect(dialog).to_contain_text('72°')
        expect(dialog.locator('button.studio-primary')).to_be_disabled()
        fix.check()
        use = button(dialog, 'Apply answer only' if answer_only else 'Apply angle drawing')
        expect(use).to_be_disabled()
        dialog.get_by_label('I verified a square mark').check()
        expect(use).to_be_disabled()
        dialog.get_by_label('I checked the rays').check()
        with action(page, 'autosave') as save:
            use.click()
        assert save.value.ok
        expect(dialog).not_to_be_visible()
        expect(approval).not_to_be_checked()
        expect(page.locator('#studio-publish')).to_be_disabled()
        return current()

    crop = source_crop(call)
    # A previously approved, wrong numeric key must lose its approval.
    source = dict(type='number', number='71', tolerance='0.2', points=2,
                  diagram=crop, pin=dict(x=70, y=20, width=25),
                  title='Private-fan exercise', sourceLabel='Private-fan original',
                  prompt=PROMPT, worksheetImport=True, approved=True)
    draft = dict(title='Angle practice', questions=[source])
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    original = reload()
    expect(approval).to_be_checked()
    updated = apply()
    repaired(updated, crop)
    # A single Undo restores the original key, approval, pin and image together.
    page.locator('#studio-undo-draft').click()
    assert current() == original
    expect(approval).to_be_checked()
    page.locator('#studio-redo-draft').click()
    assert current() == updated
    assert reload() == updated

    # Deliberately mistype the key on a saved drawing. Repair only the key,
    # retaining the position the teacher chose on the *new* picture.
    for label, name in [('Left', 'x'), ('Top', 'y'), ('Width', 'width')]:
        card.get_by_label(label + ' (%)', exact=True).fill(str(PIN[name]))
    card.get_by_label('Correct number').fill('71')
    expect(approval).to_be_disabled()
    stale = current()
    assert stale['pin'] == PIN and stale['number'] == '71'
    # Even an explicit approval cannot publish a key inconsistent with the rays.
    result = call('check', dict(draft=dict(draft, questions=[dict(stale, approved=True)])))
    assert 'angle drawing' in result['checks'][0]['error']
    fixed = apply(answer_only=True)
    repaired(fixed, crop, PIN)
    assert fixed['diagram'] == updated['diagram']
    with action(page, 'saveDraft') as saved:
        page.locator('#studio-save-draft').click()
    assert 'approve' in saved.value.json()['checks'][0]['error']
    assert reload() == fixed
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()

    # The teacher may privately test a pending key. Trial must not approve it.
    field = live.locator('[data-trial-field="qn0"]')
    for value, credit in [('71', 0), ('71.7', 0), ('71.9', 1), (ANSWER, 1)]:
        field.fill(value)
        with action(page, 'trialItem') as trial:
            button(live, 'Check trial score').click()
        assert trial.value.json()['parts'] == [dict(credit=credit, points=2)], value
    assert current() == fixed
    expect(page.locator('#studio-publish')).to_be_disabled()
    with action(page, 'autosave'):
        approval.check()
    approved = current()
    assert approved == dict(fixed, approved=True)
    assert reload() == approved
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    check, = checked.value.json()['checks']
    assert check.get('scoredParts') == 1, check.get('error')
    assert crop['id'] not in check['html'] and not PRIVATE.search(check['html'])
    with action(page, 'publish') as published:
        page.locator('#studio-publish').click()
    document = published.value.json()['saved']['document']
    assert document['questions'] == [approved]
    qid, = document['published']
    copy = call('copyPublished', dict(id=qid))['question']
    repaired(copy, crop, PIN)
    assert copy['diagram'] == fixed['diagram']
    print('Redraw, Undo/Redo, pin-preserving correction, saved review, Trial and publication passed.', flush=True)
    return fixed['diagram']


def attempt(page, base, route, image):
    def public(response, unreleased):
        assert response.ok and not PRIVATE.search(response.text())
        assert image['originalCrop']['id'] not in response.text()
        if unreleased:
            questions = response.json()['questions']
            for q in questions.values() if isinstance(questions, dict) else questions:
                if q:
                    assert 'ans' not in q.get('jsparams', {})
                    assert not re.search(r'(?<![\w.])72(?:\.0+)?(?![\w.])', json.dumps(q)), 'Answer disclosed'

    page.bring_to_front()
    page.goto(base + '/assess2/?' + route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as started:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public(started.value, True)
    figure = page.locator('.studio-diagram:visible')
    art = figure.locator('img:visible')
    expect(art).to_have_attribute('alt', image['alt'])
    assert art.evaluate('async im=>{await im.decode();return im.naturalWidth>200 && im.naturalHeight>200}')
    url = base + '/assessment/qimages/' + image['id'] + '.png'
    assert art.evaluate('im=>im.currentSrc.split("?")[0]') == url
    png = page.request.get(url, max_redirects=0)
    assert png.ok and 'studio-' + sha256(png.body()).hexdigest() == image['id']
    assert not PRIVATE.search(figure.inner_html()) and not re.search(r'\b7[12]\b', figure.inner_text())
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    field = figure.locator('.studio-answer-pin input[name]:visible')
    expect(field).to_have_value('')
    assert field.evaluate("""el=>{
        const pos=el.closest('.studio-answer-pin').style;
        return [pos.left,pos.top,pos.width];
    }""") == [str(PIN[key]) + '%' for key in ('x', 'y', 'width')]
    for value, points in [('71', 0), (ANSWER, 2)]:
        field.fill(value)
        with page.expect_response(lambda r: 'scorequestion.php' in r.url) as score:
            page.get_by_role('button', name=SUBMIT).click()
        public(score.value, points == 0)
        expect(page.locator('.scoreresult:visible').first).to_contain_text(
            re.compile(rf'Score on last try: \u2068?{points}\u2069? of \u2068?2'))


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
            teacher, student = [login(browser, base, seed['users'][role], args.width, errors, touch=args.width < 500)
                                for role in ('teacher', 'student')]
            for page in (teacher, student):
                page.set_default_timeout(20000)
            image = author(teacher, base, route)
            attempt(student, base, route, image)
            teacher.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2]))
            # One question holds the whole score, so the grading page shows it once, in the score box.
            box = teacher.locator('#scorebox0')
            expect(box).to_have_value('2')
            expect(box.locator('xpath=..')).to_contain_text('/2')
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'signed-in student 71 → 0/2, 72 → 2/2, gradebook 2/2 passed')


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as exc:
        # Never report a session header from a failed local request.
        raise RuntimeError(str(exc).split('Call log:', 1)[0].strip()) from None
