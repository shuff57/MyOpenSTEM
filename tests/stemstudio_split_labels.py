"""Replay a worksheet with a shared cell drawing, orphaned blanks and a function table.

An optional private path supplies a sanitized page instead of the synthetic prompts.
Use a local image fixture in either case. No visual answers are inferred.
"""
import argparse
import json
import os
from pathlib import Path
from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine, serve, HTML


def fixture():
    direction='Label the cell below and give the function of each cell part.'
    rows=[dict(worksheetImport=True,type='essay',prompt=direction+'\n\n[blank]',sourcePage=1,
               title='Page 1 · '+str(i+1),points=1,verified=False) for i in range(13)]
    rows[0].update(diagram=dict(id='cell-diagram',alt='Worksheet'),
        referenceKey='\n'.join(f'{i}. Unverified proposed label' for i in range(1,14)))
    rows[-1]['referenceKey']='No cell diagram was supplied.'
    rows.append(dict(worksheetImport=True,type='table',title='Page 1 · 14',sourcePage=1,points=13,
        prompt=direction,table={'rows':[['Cell part','Function']]+[
            [f'Term {i}',{'answer':'An example function'}] for i in range(1,14)]}))
    return rows


def review_page(browser, width):
    context=browser.new_context(viewport={'width':width,'height':830},has_touch=width<500,service_workers='block')
    context.set_default_timeout(5000)
    page=context.new_page()
    errors=[]
    page.on('pageerror',lambda err:errors.append(str(err)))
    content=HTML.replace("if (item.title==='Flower')", "if (item.worksheetImport && item.title)")
    content=content.replace('window.changes=0;', '''window.loadRows=rows=>{
        for (const key in item) delete item[key];
        Object.assign(item,rows[0]);
        state.draft.questions=[item,...rows.slice(1)];
        window.questions=state.draft.questions;
        renderDraft();
    };
    window.changes=0;''',1)
    def intercept(route):
        if route.request.url=='https://studio.test/':
            return route.fulfill(content_type='text/html',body=content)
        return serve(route)
    context.route('**/*',intercept)
    page.goto('https://studio.test/')
    page.wait_for_function("typeof window.loadRows==='function'")
    return context,page,errors


def check(browser, width, source):
    context,page,errors=review_page(browser,width)
    button=page.get_by_role('button',name='Review 13 split labels')
    dialog=page.get_by_role('dialog',name='Review label fields')
    for idx,patch in [(2,{'sourcePage':2}),(4,{'approved':True}),(1,{'title':'999'}),
                      (3,{'referenceKey':'A teacher answer'}),(2,{'rubric':'Keep this'}),
                      (6,{'diagram':{'id':'cell-diagram'}}),(13,{'type':'essay'})]:
        bad=fixture()
        bad[idx].update(patch)
        page.evaluate('loadRows',bad)
        assert not button.count()
    rows=source or fixture()
    rows[0]['diagram']['id']='cell-diagram'
    page.evaluate('loadRows',rows)
    button.click()
    expect(dialog.locator('li')).to_have_count(13)
    apply=dialog.get_by_role('button',name='Apply label fields')
    expect(apply).to_be_disabled()
    dialog.get_by_role('button',name='Zoom in').click()
    expect(dialog.locator('.studio-enlarged')).to_be_visible()
    dialog.get_by_role('button',name='Fit figure').click()
    assert dialog.locator('datalist option').count()==13
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert all(f.input_value()=='' for f in dialog.locator('input[list]').all())
    dialog.get_by_text('Paste my answer key',exact=True).click()
    pasted=dialog.get_by_label('Teacher label key')
    fill=dialog.get_by_role('button',name='Fill label answers')
    key='\n'.join(f'{i}\tTerm {i}' for i in reversed(range(1,14)))
    for invalid in [key+'\n1. Duplicate',key.split('\n',1)[1],key+'\n14. Extra',key.replace('Term 7','X\tY')]:
        pasted.fill(invalid)
        fill.click()
        expect(apply).to_be_disabled()
        assert all(f.input_value()=='' for f in dialog.locator('input[list]').all())
    pasted.fill(key)
    fill.click()
    expect(apply).to_be_enabled()
    assert [f.input_value() for f in dialog.locator('input[list]').all()]==[f'Term {i}' for i in range(1,14)]
    dialog.get_by_role('button',name='Undo bulk edit').click()
    expect(apply).to_be_disabled()
    assert all(f.input_value()=='' for f in dialog.locator('input[list]').all())
    dialog.get_by_role('button',name='Cancel').click()
    assert page.evaluate('questions')==rows
    button.click()
    for i in range(1,14):
        dialog.get_by_label('Answer for '+str(i),exact=True).fill('Teacher term '+str(i))
    apply.click()
    item,table=page.evaluate('questions')
    assert table==rows[-1] and item['diagram']==rows[0]['diagram']
    assert item['points']==13 and len(item['parts'])==13 and 'referenceKey' not in item
    assert not item['verified'] and not item.get('approved')
    assert engine(item)=={'needsReview':True}
    page.get_by_label('I checked the source, response type and answer').check()
    item=page.evaluate('item')
    student=engine(item)
    assert len(student['weights'])==13 and 'Teacher term' not in student['html']
    responses={'qn'+str(1000+i):f'Teacher term {i+1}' for i in range(13)}
    responses['qn1005']='Teacher term 2'
    assert [float(r) for r in engine(item,responses=responses)['raw']]==[1]*5+[0]+[1]*7
    assert not errors,errors
    context.close()
    print(width,'px · 13 reviewed fields, table preserved, native scoring and approval passed')


if __name__=='__main__':
    cli=argparse.ArgumentParser()
    cli.add_argument('--browser',choices=['chromium','firefox','webkit'],default=os.environ.get('BROWSER','chromium'))
    cli.add_argument('--fixture',type=Path)
    args=cli.parse_args()
    source=json.loads(args.fixture.read_text())['2101']['questions'] if args.fixture else None
    with sync_playwright() as api:
        browser=getattr(api,args.browser).launch()
        for width in (320,1180): check(browser,width,source)
        browser.close()
