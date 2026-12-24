"""Native grading hints on load and autosave, using synthetic local requests."""
from copy import deepcopy
import json
import os
import subprocess

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions, ROOT


def native_modes(draft):
    code = '''
        require "includes/stemstudioconversion.php";
        require "includes/stemstudioimportstatus.php";
        $draft=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        echo json_encode([stemStudioTableModes($draft),stemStudioImportSummary($draft)],JSON_THROW_ON_ERROR);
    '''
    result = subprocess.run([os.getenv('PHP_BIN','php'),'-r',code], cwd=ROOT, text=True,
                            input=json.dumps(draft), capture_output=True, check=True)
    return json.loads(result.stdout)


def exercise(browser,width):
    source = dict(type='table',prompt='Complete each row.',worksheetImport=True,points=4,
                  table=dict(rows=[
                      ['Code','Format','Value'],
                      [dict(answer='007'),'Exactly two decimal places',dict(answer='1.50')],
                      [dict(answer='12A'),'Include units',dict(answer='2.50 m')],
                  ]))
    draft = dict(questions=[source])
    expected = {'1.0':'code','1.2':'places','2.0':'code','2.2':'review'}
    modes, summary = native_modes(draft)
    assert modes==[expected],modes
    assert summary==dict(questions=1,fields=4,keyed=3,writtenTableCells=1),summary
    override = deepcopy(draft)
    override['questions'][0]['table']['rows'][2][2]=dict(answer='2.50',grading='number',tolerance='0')
    assert native_modes(override)==[[{k:v for k,v in expected.items() if k!='2.2'}],
                                    dict(questions=1,fields=4,keyed=4)]
    override['questions'][0]['table']['rows'][2][2]=dict(answer='')
    assert native_modes(override)[0]==[]
    assert native_modes(dict(questions=[source | dict(worksheetImport=False)]))[0]==[]

    page,saves,errors = load_questions(browser,width,[source],table_modes=lambda d:native_modes(d)[0])
    card = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-worksheet-review')
    summary = panel.locator(':scope > summary')
    expect(summary).to_contain_text('3 automatic')
    expect(summary).to_contain_text('1 manual')
    expect(summary).not_to_contain_text('Estimated')
    for answer in ('007','1.50','2.50','12A'):
        expect(panel).not_to_contain_text(answer)
    # Many edits can be undone before an autosave. The original suggestions
    # must return with the exact chart, never with a different prompt.
    page.evaluate("""() => {
        const edit=document.querySelector('#studio-draft-questions [data-review-field="prompt"]');
        const back=document.querySelector('#studio-undo-draft');
        const hint=document.querySelector('#studio-worksheet-review > summary');
        for (let n=1;n<=32;n++) {
            edit.value='Edited instructions '+n;
            edit.dispatchEvent(new Event('input',{bubbles:true}));
        }
        for (let n=32;n>0;n--) {
            if (back.disabled || !hint.textContent.includes('Estimated')) throw Error('Wrong history at '+n);
            back.click();
        }
        if (!back.disabled) throw Error('Unexpected Undo entry');
    }""")
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(summary).to_contain_text('3 automatic')
    expect(summary).to_contain_text('1 manual')
    expect(summary).not_to_contain_text('Estimated')
    assert not saves

    # If an earlier save completes while another edit is pending, its
    # result belongs to the saved JSON only. Undo has no reason to save it again.
    page.evaluate("""() => {
        const request=window.fetch;
        window.fetch=async (...args)=>{
            const reply=await request(...args);
            if (String(args[0]).includes('action=autosave')) {
                window.fetch=request;
                await new Promise(resolve=>window.deliverAdvice=resolve);
            }
            return reply;
        };
    }""")
    prompt=card.locator('[data-review-field="prompt"]')
    prompt.fill('Complete each row of this chart.')
    page.wait_for_function('!!window.deliverAdvice')
    prompt.fill('Complete each row of this chart. Show your work.')
    page.evaluate('window.deliverAdvice()')
    expect(page.locator('#studio-sync')).to_have_text('Unsaved changes')
    expect(summary).to_contain_text('Estimated')
    page.locator('#studio-undo-draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(prompt).to_have_value('Complete each row of this chart.')
    expect(summary).to_contain_text('3 automatic')
    expect(summary).to_contain_text('1 manual')
    expect(summary).not_to_contain_text('Estimated')
    assert len(saves)==1 and 'tableModes' not in saves[0][0]
    card.get_by_role('button',name='Review answers',exact=True).click()
    review = card.locator('.studio-cell-review')
    def next_answer():
        review.get_by_role('button',name='Next answer',exact=True).click()
    expect(review).to_contain_text('leading zeros')
    next_answer()
    expect(review).to_contain_text('stated number of decimal places')
    key = review.get_by_label('Answer, row 1, column 3',exact=True)
    key.fill('1.5')
    expect(review).not_to_contain_text('stated number of decimal places')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(key).to_be_focused()
    expect(review).to_contain_text('Students write the full response')
    expect(summary).to_contain_text('2 manual')
    assert saves[-1][0]['table']['rows'][1][2]=={'answer':'1.5'}
    assert 'tableModes' not in saves[-1][0]
    key.fill('1.50')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(review).to_contain_text('stated number of decimal places')
    next_answer()
    next_answer()
    expect(review).to_contain_text('Students write the full response')
    mode = review.get_by_label('Grade this answer as')
    expect(mode).to_have_value('')
    mode.select_option('text')
    expect(review).not_to_contain_text('Students write the full response')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(summary).to_contain_text('4 automatic')
    assert saves[-1][0]['table']['rows'][2][2]==dict(answer='2.50 m',grading='text')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()
    print(width,'px compiler table guidance, live edits and grading override passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
