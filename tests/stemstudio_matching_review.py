"""Compare review counts and jumps with actual SQLite-rendered student controls.

PHP_BIN=php python3 tests/stemstudio_matching_review.py
Browser requests remain inside the existing offline fixture.
"""
import json
import os
import re
import subprocess

from playwright.sync_api import expect, sync_playwright

from stemstudio_graph_question import engine
from stemstudio_plot_copy import ROOT, load_questions


def imported(kind, **settings):
    return dict(type=kind, worksheetImport=True, approved=True, points=1,
                prompt='Answer in the correct order.', **settings)


SPARSE = imported('matching', item2='SECRET Zero', match2=0, item4='SECRET One', match4='1')
GRAPH = imported('trig', wave='sin', amplitude='2', midline=0, gradeaxes=True, gradebounds=True)
MIXED = dict(imported('multipart', parts=[
    dict(type='number', prompt='Two plus two?', number='4', points=1), SPARSE]), points=2)
INCOMPLETE = imported('matching', item1='SECRET First', match2='SECRET B',
                      item4='SECRET Last', match4='SECRET D')


def native_parity():
    valid = [SPARSE, MIXED, dict(SPARSE, item1='SECRET Two', match1='2')]
    for bounds, axes in [(True, True), (1, 0), ('0', '1'), (' 1 ', False), (False, False)]:
        valid.append(dict(GRAPH, gradebounds=bounds, gradeaxes=axes))
    invalid = [
        (INCOMPLETE, ['match1','item2']),
        (dict(SPARSE, item4=' SECRET Zero '), ['item4']),
        (dict(SPARSE, match4='0'), ['match4']),
        (dict(SPARSE, item4='x'*251), ['item4']),
        (dict(SPARSE, item2='', match2=''), ['item1']),
        (dict(GRAPH, amplitude=6), ['amplitude']),
        (dict(GRAPH, midline=-6), ['midline']),
        (dict(GRAPH, wave=''), ['wave'])
    ]
    questions = valid + [q for q,_ in invalid]
    js = r"""
        import {readFileSync} from 'node:fs';
        import {worksheetQuestion} from './javascript/stemstudio-worksheet-review.js';
        const items=JSON.parse(readFileSync(0,'utf8'));
        const original=JSON.stringify(items);
        const rows=items.map((q,i)=>worksheetQuestion(q,i));
        if (JSON.stringify(items)!==original) throw new Error('Review changed a question');
        console.log(JSON.stringify(rows));
    """
    raw = subprocess.check_output(['node','--input-type=module','-e',js], cwd=ROOT, text=True,
                                  input=json.dumps(questions))
    assert 'SECRET' not in raw
    for i,(q,row) in enumerate(zip(questions,json.loads(raw))):
        check = engine(item=q,preview=True)
        if i >= len(valid):
            assert check.get('error'), i
            assert [issue['field'] for issue in row['issues']]==invalid[i-len(valid)][1], (i,row)
            continue
        assert not row['issues'] and not check.get('error'), (i,row.get('issues'),check.get('error'))
        # A radio group has several HTML inputs but only one native response.
        names = list(dict.fromkeys(re.findall(r'name="(qn[^"]*)"',check['html'])))
        assert row['automatic']==len(row['fields'])==len(names), (i,names,row)
        if q['type']=='trig':
            labels = re.findall(r'(Horizontal|Vertical) (?:tick )?(spacing|bounds)',check['html'])
            expected = [' '.join(pair) for pair in labels]+['Drawing']
            assert [field['name'] for field in row['fields']]==expected
        elif q['type']=='multipart':
            assert names==['qn1000','qn1001-0','qn1001-1']
            assert [f['field'] for f in row['fields']]==['number','match2','match4']
        else:
            assert names==['qn0-'+str(j) for j in range(len(names))]
    print(len(questions), 'native matching and graph checks passed')


def exercise(browser, width):
    graph = GRAPH if width > 500 else dict(GRAPH, gradeaxes=1, gradebounds=' 1 ')
    questions = [INCOMPLETE, graph, MIXED]
    page,saves,errors = load_questions(browser,width,questions)
    panel = page.locator('#studio-worksheet-review')
    rows = panel.locator('.worksheet-review-list > details')
    titles = rows.locator(':scope > summary')
    cards = page.locator('#studio-draft-questions > fieldset')
    bar = page.locator('#studio-worksheet-navigation')
    back = bar.get_by_role('button',name='Back to list')
    def press(control):
        control.focus()
        control.press('Enter')
    def jump(number, name, field):
        press(panel.get_by_role('button',name=f'Question {number} · {name}',exact=True))
        target = cards.nth(number-1).locator(f'[data-review-field="{field}"]')
        expect(target).to_be_focused()
        expect(bar).to_contain_text(name.split(' · ')[0])
        return target

    summary = panel.locator(':scope > summary')
    expect(summary).to_contain_text('11 automatic')
    expect(summary).to_contain_text('2 missing keys')
    press(summary)
    expect(rows).to_have_count(3)
    for i,n in enumerate([3,5,3]):
        expect(titles.nth(i)).to_contain_text(f'{n} automatic')
        press(titles.nth(i))
    jump(1,'Pair 4 · Automatic','match4')
    press(back)
    for axis in ['Horizontal','Vertical']:
        for setting,field in [('bounds','gradebounds'),('spacing','gradeaxes')]:
            target = jump(2,f'{axis} {setting} · Automatic',field)
            expect(target).to_be_checked()
            press(back)
    jump(2,'Drawing · Automatic','wave')
    press(back)
    for pair in (2,4):
        jump(3,f'Part 2, pair {pair} · Automatic',f'match{pair}')
        press(back)
    assert not saves and not errors,errors
    assert 'SECRET' not in panel.inner_html()+bar.inner_html()
    assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')

    panel.get_by_label('Show imported questions').select_option('key')
    answer = jump(1,'Pair 1 · Add match','match1')
    answer.fill('SECRET A')
    expect(summary).to_contain_text('1 missing key')
    press(bar.get_by_role('button',name='Next issue'))
    second = cards.first.locator('[data-review-field=item2]')
    expect(second).to_be_focused()
    second.fill('SECRET First')
    expect(summary).to_contain_text('1 setting to check')
    press(back)
    panel.get_by_label('Show imported questions').select_option('settings')
    second = jump(1,'Pair 2 · Use a distinct item','item2')
    second.fill('SECRET Second')
    expect(summary).not_to_contain_text('setting to check')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert not errors,errors
    assert saves[-1][1:]==questions[1:]
    assert saves[-1][0]['match1']=='SECRET A' and saves[-1][0]['item2']=='SECRET Second'
    assert not saves[-1][0]['approved']
    assert 'SECRET' not in panel.inner_html()+bar.inner_html()

    press(back)
    panel.get_by_label('Show imported questions').select_option('all')
    for setting, remaining in [('gradeaxes',9),('gradebounds',7)]:
        cards.nth(1).locator(f'[data-review-field="{setting}"]').uncheck()
        expect(summary).to_contain_text(f'{remaining} automatic')
    expect(titles.nth(1)).to_contain_text('1 automatic')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert not saves[-1][1]['approved'] and saves[-1][2]==MIXED
    assert not errors,errors
    page.close()
    print(width, 'px matching and graph counts, jumps, repair and autosave passed')


if __name__=='__main__':
    native_parity()
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (1160,360):
            exercise(browser,width)
        browser.close()
