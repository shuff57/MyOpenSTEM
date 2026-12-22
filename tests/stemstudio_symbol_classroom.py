"""Exercise literal math symbols on pinned labels in a disposable signed-in V2 assessment.

Use the same --image, --browser and --width arguments as stemstudio_player.py.
A generated diagram and two teacher-edited keys exercise the shipped browser
collector, autosave, server restore, three actual attempts and the gradebook.
"""
import argparse
import base64
import html
from io import BytesIO
import json
import re

from PIL import Image, ImageDraw
from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import classroom, login
from stemstudio_sketch_v2 import form


PROMPT = ('Write the dot arrangement as rows by columns with a multiplication sign. '
          'For the arrows, enter a plus-minus sign followed by the first letter of velocity.')
ALT = 'A rectangular array of dots on the left. Two opposite arrows of equal length on the right.'
KEY = ('2 × 4', '±v')
ASCII = ('2 * 4', '+-v')
POINTS = (.01, 1.99)
PRIVATE = re.compile(r'private-symbols|"(?:blankanswer|blankalt[12]|answerSeal|sourceWarning)"\s*:', re.I)


def activity():
    # No text, word bank, metadata, original document or answer-bearing art.
    image = Image.new('RGB', (800, 400), 'white')
    ink = ImageDraw.Draw(image)
    ink.line((400, 20, 400, 380), fill='#a0a9b1', width=3)
    for x in (80, 160, 240, 320):
        for y in (90, 180):
            ink.ellipse((x-17, y-17, x+17, y+17), fill='#16425b')
    for y, end, step in ((90, 740, -30), (180, 460, 30)):
        ink.line((460, y, 740, y), fill='#12604d', width=8)
        ink.polygon([(end, y), (end+step, y-20), (end+step, y+20)], fill='#12604d')
    buf = BytesIO()
    image.save(buf, 'PNG')
    png = 'data:image/png;base64,' + base64.b64encode(buf.getvalue()).decode('ascii')
    return dict(format='figure-activity-9', type='figurelabels', title='Symbols in a diagram',
                prompt=PROMPT, points=2, diagram=dict(alt=ALT, png=png),
                parts=[dict(type='string', prompt='___', blankanswer=label, points=weight,
                            pin=dict(x=x, y=75)) for label, weight, x in zip(ASCII, POINTS, (25, 75))])


def author(page, base, route):
    def response(action):
        return page.expect_response(lambda r: 'action='+action in r.url)
    page.goto(base+'/course/stemstudio.php?'+route)
    card = page.locator('#studio-draft-questions > fieldset')
    with page.expect_file_chooser() as chooser:
        page.get_by_role('button', name='Import figure activity', exact=True).click()
    with response('saveIllustration') as picture, response('autosave') as first:
        chooser.value.set_files(dict(name='private-symbols.activity.json', mimeType='application/json',
                                     buffer=json.dumps(activity()).encode()))
    assert first.value.ok and picture.value.ok
    image_id = picture.value.json()['id']
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    fields = card.locator('.studio-parts [data-part-key]')
    expect(fields).to_have_count(2)
    for index, (old, new) in enumerate(zip(ASCII, KEY)):
        field = fields.nth(index)
        expect(field).to_have_value(old)
        with response('autosave') as saved:
            field.fill(new)
            field.blur()
        assert saved.value.ok
        expect(page.locator('#studio-sync')).to_have_text('Saved')
    review = card.get_by_label('I checked the source, response type and answer')
    expect(review).not_to_be_checked()
    with response('autosave') as approved:
        review.check()
    assert approved.value.ok
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    with response('load') as restored:
        page.reload()
    item, = restored.value.json()['draft']['document']['questions']
    assert item['approved'] and item['points']==2 and item['prompt']==PROMPT
    parts = [dict(part,blankanswer=value) for part,value in zip(activity()['parts'],KEY)]
    assert item['parts']==parts and item['diagram']==dict(id=image_id,alt=ALT)
    for i, text in enumerate(KEY):
        expect(fields.nth(i)).to_have_value(text)
    with response('check') as checked:
        page.locator('#studio-check').click()
    check, = checked.value.json()['checks']
    assert 'error' not in check and check['scoredParts']==2
    with response('publish') as published:
        page.locator('#studio-publish').click()
    stored = published.value.json()['saved']['document']
    assert len(stored['published'])==1 and stored['questions']==[item]
    print('Two approved symbol labels and unequal points survived save, reopen and assignment.',flush=True)


def private_until_attempt(response, entered):
    assert response.ok
    data = response.json()
    text = html.unescape(json.dumps(data,ensure_ascii=False)).replace(r'\\u00d7', '×').replace(r'\\u00b1', '±')
    assert not PRIVATE.search(text), 'Private teacher data reached a student'
    # A response may echo the learner's own input. A completed part may
    # disclose its answer under the fixture's after_lastattempt policy.
    if KEY[0] not in entered:
        assert not re.search(r'2\s*×\s*4',text), 'First key released early'
    if KEY[1] not in entered:
        assert not re.search(r'±v',text,re.I), 'Second key released early'
    if 'autosave' in data and 'questions' not in data:
        assert data['autosave']=='done' and not data.get('warning')
        return []
    rows = data['questions']
    questions = [q for q in (rows.values() if isinstance(rows,dict) else rows) if q]
    if tuple(entered)!=KEY:
        assert all('ans' not in q.get('jsparams',{}) for q in questions), 'Key metadata released early'
    return questions


def student(page, teacher, base, route, uid):
    gradebook = base+'/assess2/gbviewassess.php?'+route+'&uid='+str(uid)
    start = page.get_by_role('button',name=re.compile('^(Start|Resume|Continue)$')).first
    question = page.locator('.question:visible').first
    pins = question.locator('.studio-answer-pin input:visible')
    page.goto(base+'/assess2/?'+route)

    def open_question(values, changed=()):
        # By-question delivery returns a summary first, then the actual
        # form with the per-part autosave information.
        with page.expect_response(lambda r:'startassess.php' in r.url) as resumed, \
                page.expect_response(lambda r:'loadquestion.php' in r.url) as loaded:
            start.click()
        private_until_attempt(resumed.value, values)
        row, = private_until_attempt(loaded.value, values)
        for name in ('1000','1001'):
            assert row['jsparams'][name]['calcformat']=='figurelabel'
        if changed:
            assert set(changed).issubset(row.get('usedautosave',[])), (
                'Server missed a changed label', changed, row.get('usedautosave'),
                [p.get('calcformat') for p in row.get('jsparams',{}).values() if isinstance(p,dict)])
        expect(question).to_contain_text(PROMPT)
        expect(question.get_by_alt_text(ALT)).to_be_visible()
        expect(pins).to_have_count(2)
        for i, value in enumerate(values):
            expect(pins.nth(i)).to_have_value(value)

    open_question(('', ''))
    # Three attempts. Solve only the low-value part on the second, then
    # update the other part without losing the previously correct one.
    for values, changed, score in ((ASCII, (0,1), '0'), ((KEY[0],ASCII[1]), (0,), '0.01'), (KEY, (1,), '2')):
        for i in changed:
            pins.nth(i).fill(values[i])
            pins.nth(i).blur()
        # Flush the actual V2 autosave queue without waiting for its timer.
        with page.expect_response(lambda r:'autosave.php' in r.url) as saved:
            page.locator('.assess-save button:visible').click()
        payload = form(saved.value.request)
        for i in changed:
            assert payload.get('qn'+str(1000+i))==values[i], (
                'Autosave changed a label', i, payload.get('qn'+str(1000+i)), payload.get('tosaveqn'))
        assert saved.value.json()['autosave']=='done'
        private_until_attempt(saved.value, values)
        page.reload()
        open_question(values, changed)
        with page.expect_response(lambda r:'scorequestion.php' in r.url) as submitted:
            page.get_by_role('button',name='Submit Question').click()
        private_until_attempt(submitted.value, values)
        expected = re.compile(rf'Score on last try: \u2068?{re.escape(score)}\u2069? of \u2068?2')
        expect(page.locator('.scoreresult:visible').first).to_contain_text(expected)
        teacher.goto(gradebook)
        for label in ('Score in Gradebook','Score on this attempt'):
            expect(teacher.locator('body')).to_contain_text(f'{label}: {score}/2')
        print('Autosaved, restored and scored',score,'of 2 in player and gradebook.',flush=True)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args=parser.parse_args()
    try:
        with classroom(args.image) as (base,seed), sync_playwright() as pw:
            browser=getattr(pw,args.browser).launch()
            errors=[]
            try:
                route='cid={cid}&aid={aid}'.format(**seed)
                teacher,learner=[login(browser,base,seed['users'][role],args.width,errors,touch=args.width<500)
                                 for role in ('teacher','student')]
                for page in (teacher,learner):
                    page.set_default_timeout(15000)
                author(teacher,base,route)
                student(learner,teacher,base,route,seed['users']['student'][2])
                assert not errors, 'Browser or request errors'
            finally:
                browser.close()
    except PlaywrightError as error:
        raise RuntimeError(str(error).split('Call log:',1)[0].strip()) from None
    print(args.browser,args.width,'literal symbol labels and unequal credit passed')


if __name__=='__main__':
    main()
