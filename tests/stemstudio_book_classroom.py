"""Assign a changed textbook spectrum, submit it and reopen its private source.

python3 -B tests/stemstudio_book_classroom.py --image <local NAS image> --browser firefox --width 320
Uses disposable MySQL and the locally shipped WASM. No external test endpoints.
"""
import argparse
import json
from pathlib import Path
import re
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import classroom, login


def exercise(browser, base, seed, width):
    samples = json.loads(check_output(['node', str(Path(__file__).with_name('stemstudio_book_topics.mjs')), '--json']))
    neon = next(q for q in samples if q['diagram']['id'].endswith('-neon-spectrum'))
    route = 'cid={cid}&aid={aid}'.format(**seed)
    errors = []
    teacher = login(browser, base, seed['users']['teacher'], width, errors, touch=width < 500)
    teacher.goto(base + '/course/stemstudio.php?' + route)
    teacher.set_default_timeout(12000)
    api = base + '/course/stemstudio-api.php?' + route + '&action='

    def call(name, body=None):
        headers = {'X-STEM-STUDIO': teacher.locator('#stem-studio').get_attribute('data-token')}
        result = teacher.request.fetch(api + name, method='POST' if body is not None else 'GET', headers=headers, data=body)
        assert result.ok, (name, result.status, result.json().get('error'))
        return result.json()

    def action(name):
        return teacher.expect_response(lambda r: 'action=' + name in r.url)

    def read():
        expect(teacher.locator('#studio-sync')).to_have_text('Saved')
        return call('load')['draft']['document']['questions'][0]

    def editor():
        teacher.locator('[data-textbook-edit]').click()
        window = teacher.locator('.studio-book-editor')
        expect(window.get_by_label('I checked the student picture and description')).to_be_enabled(timeout=30000)
        return window

    # A teacher may choose to keep an earlier key. The server must prevent
    # publication in this state even if another client bypasses the UI.
    call('autosave', {'draft': {'title': 'Neon isotopes', 'questions': [neon]}, 'revision': 0})
    teacher.reload()
    window = editor()
    for mass, value in enumerate(['90', '1', '9'], 20):
        window.locator(f'[name="peak{mass}"]').fill(value)
    update = window.get_by_label('Update these answers with the picture')
    expect(update).to_be_visible()
    expect(window.get_by_label('Move answers below the picture')).not_to_be_checked()
    window.get_by_label('I checked the student picture and description').check()
    with action('autosave'):
        window.get_by_role('button', name='Apply figure', exact=True).click()
    kept = read()
    assert kept['diagram']['bookReview'] and kept['parts'] == neon['parts']
    # Trial scoring should reveal the stale key while it is still held.
    # Compare the previous and changed isotope counts without approving.
    live = teacher.locator('#studio-live')
    expect(live.locator('.studio-book-review')).to_contain_text('current answer key')
    expect(live.locator('.studio-question-preview')).to_be_visible()
    previous = {f'qn{1000+i}': p['number'] for i,p in enumerate(neon['parts'])}
    stale = call('trialItem', {'item':kept,'responses':previous})
    changed = call('trialItem', {'item':kept,'responses':dict(previous,qn1000='200')})
    assert [p['credit'] for p in stale['parts']] == [1,1,1]
    assert [p['credit'] for p in changed['parts']] == [0,1,1]
    assert read() == kept
    result = call('check', {'draft': {'title': 'Neon isotopes', 'questions': [kept]}})
    assert 'textbook' in result['checks'][0]['error']
    expect(teacher.locator('#studio-filter-review')).to_be_visible()
    teacher.locator('#studio-next-review').click()
    expect(teacher.get_by_role('button', name='I checked this figure and its answers')).to_be_focused()
    with action('autosave'):
        teacher.locator('#studio-undo-draft').click()
    assert read() == neon
    window = editor()
    for mass, value in enumerate(['90', '1', '9'], 20):
        window.locator(f'[name="peak{mass}"]').fill(value)
    update.check()
    window.get_by_label('I checked the student picture and description').check()
    with action('saveIllustration') as image, action('autosave'):
        window.get_by_role('button', name='Apply figure and answers').click()
    saved = read()
    diagram = saved['diagram']
    assert image.value.json()['id'] == diagram['id'] and not diagram.get('bookReview')
    assert diagram['bookRecipe']['params']['custom'] == '20:90,21:1,22:9'
    assert [p['number'] for p in saved['parts']] == ['200', '91.00', '-0.0100']
    assert [p['pin'] for p in saved['parts']] == [p['pin'] for p in neon['parts']]
    teacher.reload()
    window = editor()
    expect(window.locator('[name="peak20"]')).to_have_value('90')
    window.get_by_role('button', name='Cancel').click()
    with action('check') as checked:
        teacher.locator('#studio-check').click()
    check = checked.value.json()['checks'][0]
    assert check.get('scoredParts') == 3, check.get('error')
    with action('publish') as published:
        teacher.locator('#studio-publish').click()
    qid, = published.value.json()['saved']['document']['published']
    source = call('copyPublished', {'id': qid})['question']
    assert source['diagram'] == diagram and source['parts'] == saved['parts']
    sheet = call('worksheetSource', {})['worksheet']
    exported = call('checkWorksheet', {'worksheet': sheet, 'output': 'json'})['worksheet']
    assert exported['figures'] and 'bookRecipe' not in json.dumps(exported)
    reopened = call('openWorksheet', {'format': 'myopenstem/worksheet', 'version': 1, 'worksheet': exported})
    assert reopened['worksheet']['figures'] == exported['figures']

    student = login(browser, base, seed['users']['student'], width, errors, touch=width < 500)
    student.goto(base + '/assess2/?' + route)
    with student.expect_response(lambda r: 'startassess.php' in r.url) as started:
        student.get_by_role('button', name=re.compile('^Start')).first.click()
    assert 'bookRecipe' not in started.value.text()
    inputs = student.locator('.studio-answer-pin input:visible')
    expect(inputs).to_have_count(3)
    picture = student.locator('img[src*="' + diagram['id'] + '"]:visible').first
    expect(picture).to_have_attribute('alt', diagram['alt'])
    assert picture.evaluate('async i=>{await i.decode();return i.naturalWidth>300}')
    assert not student.evaluate("performance.getEntriesByType('resource').some(e=>e.name.includes('.wasm'))")
    for index, value in enumerate(('200', '91', '-0.01')):
        inputs.nth(index).fill(value)
    with student.expect_response(lambda r: 'scorequestion.php' in r.url) as score:
        student.get_by_role('button', name='Submit Question').click()
    assert score.value.ok
    expect(student.locator('.scoreresult:visible').first).to_contain_text(
        re.compile(r'Score on last try: \u2068?4\u2069? of \u2068?4\u2069?'))
    teacher.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2]))
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 4/4')
    assert not errors, errors
    print(width, 'textbook edit, review gate, undo, PNG, reload, publication, portable copy, 3 pins and 4/4 gradebook passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            exercise(browser, base, seed, args.width)
        finally:
            browser.close()
