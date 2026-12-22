"""Assign ten labels on a teacher-redrawn flower in a disposable local class.

Use the same --image, --browser and --width options as stemstudio_player.py.
The generated original and all teacher answers are local synthetic test data.
"""
import argparse
from copy import deepcopy
import json
from pathlib import Path
import re
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import classroom, login


def exercise(browser, base, seed, width):
    sample = json.loads(check_output(['node', '--experimental-default-type=module',
                                     str(Path(__file__).with_name('flower_worksheet.mjs'))]))[0]
    keys = sample['answers']
    assert len(keys) == 10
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
        expect(teacher.locator('#studio-sync')).to_have_text('Saved', timeout=12000)
        return call('load')['draft']['document']['questions'][0]

    original = call('renderFigure', {'id': sample['crop']['source'], 'params': sample['crop']['params']})['id']
    title = 'Anatomy of a flower'
    parts = [{'prompt': f'{n} ___', 'type': 'string', 'blankanswer': term,
              'points': 2 if n == 10 else 1} for n, term in enumerate(keys, 1)]
    item = {'prompt': 'Identify the numbered parts of the flower in this diagram.', 'points': 11,
            'type': 'multipart', 'worksheetImport': True, 'sourceLabel': 'Synthetic original', 'sourcePage': 1,
            'diagram': {'id': original, 'alt': 'Flower with ten printed lines.'},
            'approved': False, 'parts': parts}
    call('autosave', {'draft': {'title': title, 'questions': [item]}, 'revision': 0})
    teacher.reload()
    teacher.get_by_role('button', name='Draw an editable flower', exact=True).click()
    editor = teacher.locator('dialog.studio-flower-art[open]')
    verify = editor.get_by_label('I checked the illustration and answer against the original')
    expect(verify).to_be_enabled(timeout=30000)
    editor.get_by_role('button', name='Shape', exact=True).click()
    editor.locator('[data-setting="span"]').fill('284')
    expect(verify).to_be_enabled(timeout=30000)
    verify.check()
    with action('autosave'):
        editor.get_by_role('button', name='Apply drawing', exact=True).click()
    saved = read()
    picture = saved['diagram']
    assert picture['originalCrop']['id'] == original and picture['id'] != original
    assert re.fullmatch('[a-f0-9]{32}', picture['flowerSet']) and not saved['approved']
    assert [p['blankanswer'] for p in saved['parts']] == keys
    assert [p['points'] for p in saved['parts']] == [1]*9 + [2]

    # A stale or different client cannot make a nonexistent marker, a repeated
    # marker or a known conflicting key assignable by ticking the approval box.
    for patch in ({'prompt': '11 ___'}, {'prompt': '1 ___'}, {'blankanswer': keys[0]}):
        altered = deepcopy(saved)
        altered['approved'] = True
        altered['parts'][-1].update(patch)
        checked = call('check', {'draft': {'title': title, 'questions': [altered]}})['checks'][0]
        expected = 'same printed label' if patch.get('prompt') == '1 ___' else 'flower'
        assert expected in checked.get('error', '').lower(), checked

    teacher.reload()
    expect(teacher.get_by_role('button', name='Edit flower drawing', exact=True)).to_be_visible()
    approval = teacher.get_by_label('I checked the source, response type and answer')
    last = teacher.locator('.studio-parts [data-review-field="prompt"]').last
    expect(last).to_have_value('10 ___')
    last.fill('11 ___')
    expect(approval).to_be_disabled()
    teacher.get_by_role('button', name='Review flower', exact=True).click()
    expect(last).to_be_focused()
    last.fill('10 ___')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    answer = teacher.locator('.studio-parts [data-review-field="blankanswer"]').last
    answer.fill(keys[0])
    expect(approval).to_be_disabled()
    teacher.get_by_role('button', name='Review flower', exact=True).click()
    expect(answer).to_be_focused()
    answer.fill(keys[-1])
    expect(approval).to_be_enabled()
    with action('autosave'):
        approval.check()
    assert read()['approved']
    with action('check') as checked:
        teacher.locator('#studio-check').click()
    result = checked.value.json()['checks'][0]
    assert result.get('scoredParts') == 10, result.get('error')
    with action('publish') as published:
        teacher.locator('#studio-publish').click()
    qid, = published.value.json()['saved']['document']['published']
    copy = call('copyPublished', {'id': qid})['question']
    assert copy['diagram'] == picture and [p['blankanswer'] for p in copy['parts']] == keys

    student = login(browser, base, seed['users']['student'], width, errors, touch=width < 500)
    student.goto(base + '/assess2/?' + route)
    with student.expect_response(lambda r: 'startassess.php' in r.url) as started, \
            student.expect_response(lambda r: 'loadquestion.php' in r.url) as loaded:
        student.get_by_role('button', name=re.compile('^Start')).first.click()
    payload = started.value.text() + loaded.value.text()
    for value in [original, picture['flowerSet'], 'originalCrop', 'flowerSet', 'blankanswer', *keys]:
        # "style" also occurs in CSS and HTML. Check the actual name as a
        # value in both responses and all displayed words separately.
        if value == 'Style':
            assert not re.search(r'\bStyle\b', payload) and not re.search(r'(?i)>\s*style\s*<', payload)
        else:
            assert value.lower() not in payload.lower(), value
    image = student.locator('img[src*="' + picture['id'] + '"]:visible').first
    expect(image).to_have_attribute('alt', picture['alt'])
    assert image.evaluate('async i=>{await i.decode();return i.naturalWidth>300}')
    inputs = student.locator('.question input[type=text]:visible')
    expect(inputs).to_have_count(10)
    text = student.locator('.question:visible').first.inner_text()
    for value in keys:
        assert not re.search(r'(?i)\b' + re.escape(value) + r'\b', text), value
    for i, key in enumerate(keys):
        inputs.nth(i).fill(key if i < 9 else keys[0])
    with student.expect_response(lambda r: 'scorequestion.php' in r.url) as submitted:
        student.get_by_role('button', name='Submit Question').click()
    assert submitted.value.ok
    expect(student.locator('.scoreresult:visible').first).to_contain_text(
        re.compile(r'Score on last try: \u2068?9\u2069? of \u2068?11\u2069?'))
    teacher.goto(base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2]))
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 9/11')
    assert not errors, errors
    print(width, 'flower edit, private source, approval guards, 10 typed labels and weighted 9/11 gradebook passed')


def main():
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


if __name__ == '__main__':
    main()
