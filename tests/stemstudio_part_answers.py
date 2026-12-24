"""Teacher recovery after an interrupted keying step, using the actual worksheet editor."""
import json
import os
from pathlib import Path
import sys
from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import load_questions


def exercise(browser, width, originals):
    protected = dict(originals[0], referenceKey='Keep my original solution.')
    questions = [*originals, protected]
    page, saves, errors = load_questions(browser, width, questions)
    title = 'Set answers by part'
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = cards.get_by_role('button', name=title)
    dialog = page.get_by_role('dialog', name=title)
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    apply = dialog.get_by_role('button',name='Apply answers')
    expect(launch).to_have_count(len(originals))
    for n,original in enumerate(originals):
        launch.nth(n).click()
        first = dialog.get_by_label('Answer for part 1')
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        first.fill('Reference that should be discarded')
        dialog.get_by_role('button',name='Cancel').click()
        expect(undo).to_be_disabled()
        launch.nth(n).click()
        expect(first).to_have_value('')
        apply.click()
        expect(dialog).to_be_visible()
        for i,part in enumerate(original['parts']):
            dialog.get_by_label('Answer for part '+str(i+1)).fill('Private reasoning '+str(i))
        dialog.get_by_label('Grading for part 1').select_option('number')
        apply.click()
        expect(dialog).to_be_visible()
        first.fill('0')
        apply.click()
        expect(dialog).not_to_be_visible()
        expect(sync).to_have_text('Saved')
        edited = saves[-1]
        assert edited[:n]+edited[n+1:]==questions[:n]+questions[n+1:]
        q = edited[n]
        assert q['diagram']==original['diagram'] and q['prompt']==original['prompt']
        assert not q.get('verified') and not q.get('approved')
        assert q['parts'][0]['number']=='0' and q['parts'][0]['type']=='number'
        for i,(before,after) in enumerate(zip(original['parts'],q['parts'],strict=True)):
            assert before['prompt']==after['prompt'] and before['points']==after['points']
            if i:
                assert after['type']=='essay' and after['referenceKey']=='Private reasoning '+str(i)
        undo.click()
        expect(sync).to_have_text('Saved')
        expect(launch).to_have_count(len(originals))
        assert saves[-1]==questions
    assert not errors, errors
    page.close()
    print(width, 'px mixed grading, cancellation, validation, review and undo passed')


if __name__=='__main__':
    examples = json.loads(Path(sys.argv[1]).read_text())['3023'] if len(sys.argv)>1 else [{
        'prompt':'Use the graph.','type':'multipart','worksheetImport':True,'points':1,
        'diagram':{'id':'native-wave','alt':'Wave graph'},
        'parts':[{'type':'essay','prompt':'What is the minimum?','points':.25},
                 {'type':'essay','prompt':'Explain how to determine the period.','points':.75}]}]
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,examples)
        browser.close()
