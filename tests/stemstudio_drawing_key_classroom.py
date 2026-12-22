"""Review a verSHion label key and try the privately exported activity in a disposable class.

Pass the same --image as stemstudio_player.py. --editor (or WORKSHEET_EDITOR)
must point to the offline Figure Studio with the worksheet panel.
"""
import argparse
import html
import json
import os
from pathlib import Path
import re

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import classroom, login
from stemstudio_sketch_v2 import form

ALT = 'Plant cell with fourteen pointers numbered down both sides.'
ALTERNATE = 'OtherAcceptedSpelling'
PRIVATE = re.compile(r'private-cell|"(?:blankanswer|blankalt[12]|answerSeal|worksheetReference|drawingRows)"', re.I)


def create(browser, editor, width):
    page = browser.new_page(viewport=dict(width=width, height=850), has_touch=width<500,
                            offline=True, service_workers='block')
    errors = []
    page.on('pageerror', lambda err: errors.append(str(err)))
    page.goto(editor.resolve().as_uri())
    page.locator('#browse').click()
    page.locator('#search').fill('cell-diagram')
    page.locator('#results button').filter(has=page.get_by_text('Cell diagram', exact=True)).click()
    # The teacher has a key on screen. The grading copy must be the student rendering.
    page.locator('#key').click()
    page.locator('#gradeDrawingLabels').click()
    copy = page.frame_locator('iframe[title="Edit and grade the drawing copy"]')
    dialog = copy.get_by_role('dialog', name='Label this diagram')
    dialog.get_by_role('button', name='Use 14 drawing labels').click()
    expect(dialog.get_by_label('Correct name')).to_have_value('Nucleolus')
    dialog.get_by_text('Alternatives and printed marker',exact=True).click()
    dialog.get_by_label('Also accept 2').fill(ALTERNATE)
    dialog.get_by_label('Points for this label').fill('0.5')
    dialog.get_by_role('button', name='Next', exact=True).click()
    dialog.get_by_label('Points for this label').fill('2.5')
    dialog.get_by_label('Image description for students').fill(ALT)
    save = dialog.get_by_role('button',name='Save label exercise')
    expect(save).to_be_disabled()
    dialog.get_by_label('I checked each pin').check()
    save.click()
    with page.expect_download() as file:
        copy.locator('#labelsFiles').get_by_role('button',name='Private homework activity').click()
    result = json.loads(file.value.path().read_bytes())
    assert not errors, errors
    page.close()
    assert len(result['parts'])==14 and result['points']==15
    assert result['parts'][0]['blankalt2']==ALTERNATE and 'labels' not in result['diagram']
    return result


def publish(page, base, route, activity):
    def response(action):
        return page.expect_response(lambda r:'action='+action in r.url)

    page.goto(base+'/course/stemstudio.php?'+route)
    card = page.locator('#studio-draft-questions > fieldset')
    with page.expect_file_chooser() as file:
        page.get_by_role('button',name='Import figure activity',exact=True).click()
    with response('saveIllustration') as image, response('autosave') as saved:
        file.value.set_files(dict(name='private-cell.activity.json',mimeType='application/json',
                                  buffer=json.dumps(activity).encode()))
    assert image.value.ok and saved.value.ok
    image_id=image.value.json()['id']
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(card.locator('.studio-parts [data-part-key]')).to_have_count(14)
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).not_to_be_checked()
    with response('autosave') as approved:
        approval.check()
    assert approved.value.ok
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    with response('load') as loaded:
        page.reload()
    item, = loaded.value.json()['draft']['document']['questions']
    assert item['approved'] and item['points']==15 and item['parts']==activity['parts']
    assert item['diagram']==dict(id=image_id,alt=ALT)
    with response('check') as checked:
        page.locator('#studio-check').click()
    check, = checked.value.json()['checks']
    assert 'error' not in check and check['scoredParts']==14, check.get('error')
    with response('publish') as assigned:
        page.locator('#studio-publish').click()
    doc = assigned.value.json()['saved']['document']
    assert len(doc['published'])==1 and doc['questions']==[item]
    print('All 14 markers, keys and weights survived review and assignment.', flush=True)


def verify_student(response, before=False):
    assert response.ok
    data = response.json()
    text = html.unescape(json.dumps(data, ensure_ascii=False))
    assert not PRIVATE.search(text), 'Teacher metadata reached the learner'
    if before:
        assert not any(term in text for term in ('Nucleolus','Nuclear envelope','Mitochondrion',ALTERNATE))
    return data


def try_activity(page, teacher, base, route, uid, activity):
    gradebook = base+'/assess2/gbviewassess.php?'+route+'&uid='+str(uid)
    page.goto(base+'/assess2/?'+route)
    start=page.get_by_role('button',name=re.compile('^(Start|Resume|Continue)$')).first
    question=page.locator('.question:visible').first
    pins=question.locator('.studio-answer-pin input:visible')

    def resume(values, changed=()):
        with page.expect_response(lambda r:'startassess.php' in r.url) as started, \
                page.expect_response(lambda r:'loadquestion.php' in r.url) as loaded:
            start.click()
        verify_student(started.value, not changed)
        data=verify_student(loaded.value, not changed)['questions']
        row,=(q for q in (data.values() if isinstance(data,dict) else data) if q)
        if changed:
            assert set(changed).issubset(row.get('usedautosave',[]))
        expect(question.get_by_alt_text(ALT)).to_be_visible()
        expect(pins).to_have_count(14)
        for i,value in enumerate(values):
            assert row['jsparams'][str(1000+i)]['calcformat']=='figurelabel'
            expect(pins.nth(i)).to_have_value(value)

    resume(['']*14)
    keys=[p['blankanswer'] for p in activity['parts']]
    # Submit adjacent answers, just the accepted alternate, then the rest.
    answers=keys[1:]+keys[:1]
    for changed,score in [(range(14),'0'),([0],'0.5'),(range(1,14),'15')]:
        if score=='0.5':
            answers[0]=ALTERNATE
        elif score=='15':
            answers[1:]=keys[1:]
        for i in changed:
            pins.nth(i).fill(answers[i])
            pins.nth(i).blur()
        with page.expect_response(lambda r:'autosave.php' in r.url) as saved:
            page.locator('.assess-save button:visible').click()
        assert verify_student(saved.value)['autosave']=='done'
        payload=form(saved.value.request)
        for i in changed:
            assert payload.get('qn'+str(1000+i))==answers[i], ('Autosave changed label',i+1)
        page.reload()
        resume(answers,changed)
        with page.expect_response(lambda r:'scorequestion.php' in r.url) as submitted:
            page.get_by_role('button',name='Submit Question').click()
        verify_student(submitted.value)
        expected=re.compile(rf'Score on last try: \u2068?{re.escape(score)}\u2069? of \u2068?15')
        expect(page.locator('.scoreresult:visible').first).to_contain_text(expected)
        teacher.goto(gradebook)
        for label in ('Score in Gradebook','Score on this attempt'):
            expect(teacher.locator('body')).to_contain_text(f'{label}: {score}/15')
        print('Autosave, restore, player and gradebook agree at',score,'of 15.',flush=True)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image',required=True)
    parser.add_argument('--browser',choices=['chromium','firefox','webkit'],default='chromium')
    parser.add_argument('--width',type=int,default=1180)
    parser.add_argument('--editor',type=Path,default=os.environ.get('WORKSHEET_EDITOR'))
    args=parser.parse_args()
    if not args.editor or not args.editor.is_file():
        parser.error('Provide Figure Studio.html with --editor.')
    try:
        with classroom(args.image) as (base,seed), sync_playwright() as pw:
            browser=getattr(pw,args.browser).launch()
            errors=[]
            try:
                activity=create(browser,args.editor,args.width)
                route='cid={cid}&aid={aid}'.format(**seed)
                teacher,learner=[login(browser,base,seed['users'][role],args.width,errors,touch=args.width<500)
                                 for role in ('teacher','student')]
                publish(teacher,base,route,activity)
                try_activity(learner,teacher,base,route,seed['users']['student'][2],activity)
                assert not errors, 'Browser or request errors'
            finally:
                browser.close()
    except PlaywrightError as error:
        raise RuntimeError(str(error).split('Call log:',1)[0].strip()) from None


if __name__=='__main__':
    main()
