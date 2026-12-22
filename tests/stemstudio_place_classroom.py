"""Create three diagram questions in Studio, then print and grade them offline.

Run as for stemstudio_player.py with a local app image including verSHion.
The disposable classroom has no access to external services.
"""
import argparse
from hashlib import sha256
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import ROOT, classroom, login
from stemstudio_place_answers import button, label


def author(teacher, base, route, errors):
    teacher.goto(base+'/course/stemstudio.php?'+route)
    api = base+'/course/stemstudio-api.php?'+route+'&action='

    def call(name, data=None):
        headers = {'X-STEM-STUDIO': teacher.locator('#stem-studio').get_attribute('data-token')}
        result = teacher.request.fetch(api+name, method='POST' if data is not None else 'GET',
                                       headers=headers, data=data)
        assert result.ok, (name, result.status)
        return result.json()

    def receive(name):
        return teacher.expect_response(lambda r: 'action='+name in r.url and r.request.method == 'POST')

    def saved():
        expect(teacher.locator('#studio-sync')).to_have_text('Saved', timeout=20000)
        return call('load')['draft']['document']['questions']

    picker = teacher.locator('#studio-picker')
    editor = teacher.get_by_role('dialog', name='Place answers on the figure', exact=True)
    cards = teacher.locator('#studio-draft-questions > fieldset')

    def choose(query, source, hide=False):
        teacher.locator('#studio-browse').click()
        picker.get_by_role('combobox', name='Browse', exact=True).select_option('figures')
        label(picker, 'Search figures and settings').fill(query)
        picker.locator('#studio-results button:has(img[src$="/img/studio/'+source+'.png"])').click()
        if hide:
            with receive('renderFigure') as draw:
                picker.get_by_role('checkbox', name='Hide answer labels for students').check()
            assert draw.value.ok
        button(picker, 'Place answers on figure').click()
        expect(label(editor, 'Question for students')).to_be_focused()
        expect(button(editor, 'Add question')).to_be_enabled()

    def place(kind, value, caption, points, x, y):
        editor.get_by_role('combobox', name='Answer type', exact=True).select_option(kind)
        label(editor, 'Correct answer').fill(value)
        label(editor, 'Points').fill(str(points))
        label(editor, 'Directions for this field (optional)').fill(caption)
        label(editor, 'Left (%)').fill(str(x))
        label(editor, 'Top (%)').fill(str(y))

    def add(count):
        with receive('previewItem') as checked:
            button(editor, 'Preview as student').click()
        assert checked.value.ok
        window = teacher.get_by_role('dialog', name='Student view', exact=True)
        expect(window.locator('.studio-answer-pin input:visible')).to_have_count(count)
        assert 'palisade mesophyll' not in window.inner_text().lower()
        button(window, 'Back to editing').click()
        with receive('autosave'):
            button(editor, 'Add question').click()
        expect(picker).not_to_be_visible()
        return saved()

    choose('Waves', 'waves')
    label(editor, 'Question for students').fill('Use the wave to answer all three questions.')
    label(editor, 'Image description for students').fill(
        'Displacement ranges from negative three to positive three centimeters. '
        'High points are at one and five meters. Low points are at three and seven meters.')
    place('number', '3', 'Amplitude in centimeters', 1, 22, 83)
    button(editor, 'Add field').click()
    place('string', 'crest', 'What do we call a high point of the wave?', 1, 68, 9)
    button(editor, 'Add field').click()
    place('numfunc', '4*f', 'Speed in meters per second for frequency f hertz', 2, 81, 83)
    label(editor, 'Variables').fill('f')
    first, = add(3)
    assert first['type'] == 'multipart' and first['points'] == 4
    assert [p['type'] for p in first['parts']] == ['number', 'string', 'numfunc']
    teacher.locator('#studio-draft-title').fill('Reading diagrams')
    choose('leaf cross', 'leaf-cross-section', hide=True)
    label(editor, 'Question for students').fill('Name the layer of elongated cells below the upper epidermis.')
    label(editor, 'Image description for students').fill(
        'A leaf in cross section showing the cell layers above and below the air spaces.')
    place('string', 'palisade mesophyll', '', 1, 32, 23)
    items = add(1)
    assert len(items) == 2 and items[0] == first
    art = items[1]['diagram']
    assert art['source'] == 'leaf-cross-section' and art['params']['show_answers'] is False
    assert items[1]['pin'] == {'x': 32, 'y': 23} and items[1]['points'] == 1
    # Upload an existing public example as if it were a private teacher file.
    # A filename is not an appropriate title, question prompt or description.
    teacher.locator('#studio-browse').click()
    picker.get_by_role('combobox', name='Browse', exact=True).select_option('figures')
    button(picker, 'Use my image…').click()
    upload = teacher.get_by_role('dialog', name='Place answers on your image', exact=True)
    source = label(upload, 'Image file')
    source.set_input_files(dict(name='PRIVATE-name.png', mimeType='image/png', buffer=b'not an image'))
    with receive('saveIllustration') as rejected:
        button(upload, 'Upload image').click()
    assert rejected.value.status == 422
    expect(upload.get_by_role('status')).to_contain_text('readable')
    errors.remove((422, base+'/course/stemstudio-api.php'))
    # Inspect the actual submitted file without modifying the request.
    # Playwright may omit multipart bodies from requests to a real server.
    teacher.evaluate("""()=>{
        const send = window.fetch;
        window.fetch = function(url, options) {
            if (String(url).includes('action=saveIllustration')) {
                const file = options.body.get('file');
                window.sentFigure = [file.name, file.size];
            }
            return send.apply(this, arguments);
        };
    }""")
    chart = (ROOT/'img/studio/bar-chart.png').read_bytes()
    source.set_input_files(dict(name='PRIVATE-name.png', mimeType='image/png',
                                buffer=chart))
    with receive('saveIllustration') as stored:
        button(upload, 'Upload image').click()
    assert stored.value.ok and teacher.evaluate('window.sentFigure') == ['figure', len(chart)]
    expect(label(editor, 'Question for students')).to_be_focused()
    label(editor, 'Question for students').fill('How many students walk or take the bus?')
    label(editor, 'Image description for students').fill(
        'Ways to travel to school. Twelve walk, nine travel by car, six by bus and three by bike.')
    place('number', '18', '', 1, 81, 22)
    label(editor, 'I checked the image and description for answers and private details.').check()
    final = add(1)
    assert final[:2] == items and len(final) == 3 and 'PRIVATE-name' not in str(final)
    assert final[2]['diagram']['id'] == stored.value.json()['id']
    assert final[2]['pin'] == {'x': 81, 'y': 22}
    items = final
    teacher.reload()
    expect(cards).to_have_count(3)
    expect(teacher.locator('#studio-draft-title')).to_have_value('Reading diagrams')
    assert saved() == items
    expect(cards.locator('.studio-board button:visible')).to_have_count(5)
    with receive('check') as report:
        teacher.locator('#studio-check').click()
    assert [c.get('scoredParts') for c in report.value.json()['checks']] == [3, 1, 1]
    with receive('publish') as publication:
        teacher.locator('#studio-publish').click()
    ids = publication.value.json()['saved']['document']['published']
    assert len(ids) == 3
    for item, qid in zip(items, ids, strict=True):
        copy = call('copyPublished', {'id': qid})['question']
        assert copy['diagram'] == item['diagram']
        assert copy.get('parts') == item.get('parts') and copy.get('pin') == item.get('pin')
    print('Created, previewed, saved, reopened and published five fields', flush=True)
    return items


def paper(teacher):
    teacher.locator('[data-tab="worksheet"]').click()
    with teacher.expect_popup() as popup:
        teacher.locator('#studio-versions').click()
    versions = popup.value
    try:
        rows = versions.locator('.worksheet-question')
        expect(rows).to_have_count(12, timeout=20000)
        expect(versions.locator('input,select,textarea')).to_have_count(0)
        assert 'PRIVATE-name' not in versions.content()
        for i in range(12):
            q = rows.nth(i)
            key = q.locator('.worksheet-answer')
            expect(key).to_have_count(int(i >= 6))
            assert q.locator('img').first.evaluate('async im=>{await im.decode();return im.naturalWidth>300}')
            word = ('crest','palisade mesophyll','18')[i % 3]
            assert (word in q.text_content().lower()) == (i >= 6)
    finally:
        versions.close()


def attempt(student, base, route, items):
    student.goto(base+'/assess2/?'+route)
    private = re.compile('palisade mesophyll|blankanswer|show_answers|leaf-cross-section|figureAnswerReview|PRIVATE-name', re.I)
    with student.expect_response(lambda r: 'startassess.php' in r.url) as response:
        student.get_by_role('button', name=re.compile('^Start')).first.click()
    assert response.value.ok and not private.search(response.value.text())
    for i, item in enumerate(items):
        if i:
            with student.expect_response(lambda r: 'loadquestion.php' in r.url) as response:
                student.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
            assert response.value.ok and not private.search(response.value.text())
        card = student.locator(f'.question.qscope{i+1}:visible')
        image = item['diagram']
        art = card.locator('img[src*="'+image['id']+'"]:visible').first
        expect(art).to_have_attribute('alt', image['alt'])
        assert art.evaluate('async im=>{await im.decode();return im.naturalWidth>300}')
        if i:
            png = student.request.get(art.evaluate('im=>im.src'))
            assert png.ok and 'studio-'+sha256(png.body()).hexdigest() == image['id']
        # The math editor hides the submitted input and focuses a sibling.
        inputs = card.locator('.studio-answer-pin input[name]')
        expect(inputs).to_have_count(1 if i else 3)
        assert inputs.evaluate_all('fields=>fields.every(el=>!el.value)')
        if not i:
            # Pick the list deliberately. The live player replaces the DOM
            # on each retry. It must keep the choice and the field links.
            switch = card.locator('.studio-answer-layout')
            if card.locator('.studio-pin-number').count():
                switch.click()
            expect(card.locator('.studio-pin-number')).to_have_count(0)
            switch.click()
            marker = button(card, 'Go to answer 3')
            math = card.locator('.mq-editable-field:visible')
            expect(math).to_have_count(1)
            editor = math.locator('.mq-textarea > [tabindex="0"]')
            expect(marker).to_have_attribute('aria-controls', math.get_attribute('id'))
            expect(marker).to_have_attribute('aria-description', 'No answer yet')
        assert not private.search(card.inner_text()) and 'crest' not in card.inner_text().lower()
        assert student.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        answers = [
            [(['3.01', 'trough', 'f'], 0), (['3', 'trough', '2*f+2*f'], 3), (['3', 'CREST', '4f'], 4)],
            [(['cuticle'], 0), (['Palisade mesophyll'], 1)],
            [(['17'], 0), (['18'], 1)]
        ][i]
        for values, points in answers:
            for n, text in enumerate(values):
                if n == 2:
                    marker.press('Enter')
                    expect(editor).to_be_focused()
                    expect(marker).to_have_class(re.compile(r'\bcurrent\b'))
                    student.keyboard.press('Control+a')
                    student.keyboard.type(text)
                    expect(marker).to_have_attribute('aria-description', 'Answer entered')
                    student.keyboard.press('Tab')
                else:
                    inputs.nth(n).fill(text)
            with student.expect_response(lambda r: 'scorequestion.php' in r.url) as result:
                student.get_by_role('button', name='Submit Question').click()
            assert result.value.ok
            if points < item['points']:
                assert not private.search(result.value.text())
            pattern = rf'Score on last try: \u2068?{points}\u2069? of \u2068?{item["points"]}\u2069?'
            expect(student.locator('.scoreresult:visible').first).to_contain_text(re.compile(pattern))


def exercise(browser, base, seed, width):
    route = 'cid={cid}&aid={aid}'.format(**seed)
    errors = []
    teacher, student = [login(browser, base, seed['users'][role], width, errors, touch=width < 500)
                        for role in ('teacher', 'student')]
    for page in (teacher, student):
        page.set_default_timeout(20000)
    items = author(teacher, base, route, errors)
    paper(teacher)
    print('Printed student sheets and teacher keys verified', flush=True)
    attempt(student, base, route, items)
    teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2]))
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 6/6')
    assert not errors, errors
    print(browser.browser_type.name, width, 'mixed pins 0/4, 3/4, 4/4, hidden copy and upload 0/1, 1/1 each passed')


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
