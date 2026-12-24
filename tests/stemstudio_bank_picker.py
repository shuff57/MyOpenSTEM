"""Select one drawing from a private verSHion bank without sending unrelated questions.

Run in an isolated Studio fixture with its verSHion renderer. Supply --pdf for a
second pass with the same bank embedded by verSHion src/bankexport.rs.
"""
import argparse
import base64
import json
import os
from pathlib import Path
from types import SimpleNamespace

from playwright.sync_api import expect, sync_playwright
from stemstudio_bank_roundtrip import approval, button, load_questions, Picker, png, reference, save


def sample():
    questions=[dict(stem='PRIVATE STEM',explanation='PRIVATE ANSWER',media='PRIVATE MEDIA',
        figure=dict(id='bar-chart',params={'title':'PRIVATE TITLE'})) for _ in range(34)]
    questions[1]['figure']=dict(id='earth-layers',params={'view':'Cutaway'})
    questions[2]['figure']=dict(id='earth-layers',params={'view':'NO_SUCH_OPTION'})
    questions[3]['figure']=dict(id='not-a-generator',params={'unavailable':True})
    questions[4].pop('figure')
    return dict(kind='test-parrot-question-bank',version=1,questions=questions,name='PRIVATE NAME')


def exercise(browser,width,pdf):
    item=dict(worksheetImport=True,approved=True,points=2,prompt='Count the bands.',type='number',
        number='3',tolerance='0')
    fixture=SimpleNamespace(assets={},renders=[])
    page,saves,errors=load_questions(browser,width,[item],assets=fixture.assets,
        renderer=lambda req: Picker.render(fixture,req))
    page.set_default_timeout(18000)
    try:
        opened=[]
        page.on('filechooser',lambda ev:opened.append(ev))
        page.get_by_role('checkbox',name='Live preview').uncheck()
        card=page.locator('#studio-draft-questions > fieldset').first
        dialog=page.get_by_role('dialog',name='Import a figure')
        search=dialog.get_by_role('searchbox')
        select=dialog.get_by_role('combobox',name='Bank drawing')
        view=button(dialog,'Preview drawing')
        sample_image=dialog.locator('.studio-edit-preview img')
        apply=button(dialog,'Apply figure changes')
        def offer(value,mode='Open verSHion bank…'):
            with page.expect_file_chooser() as event:
                button(card,mode).click()
            assert len(opened)==1
            opened.clear()
            if isinstance(value,bytes):
                upload=dict(name='PRIVATE.pdf',mimeType='application/pdf',buffer=value)
            else:
                upload=dict(name='PRIVATE.json',mimeType='application/json',buffer=json.dumps(value).encode())
            event.value.set_files(upload)
            expect(dialog).to_be_visible()
        def clean():
            assert 'PRIVATE' not in dialog.inner_text()
            assert 'PRIVATE' not in json.dumps([fixture.renders,saves])
            assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        def cancel():
            button(dialog,'Cancel').click()
            expect(dialog).to_be_hidden()
            expect(approval(card)).to_be_checked()
            assert not saves
        offer(b'%PDF-1.5\n'+json.dumps(sample()).encode()+b'\n%%EOF')
        expect(dialog).to_contain_text('original verSHion bank PDF')
        cancel()
        offer([dict(id='backup',**sample()),dict(id='backup2',**sample())],'Open figure JSON')
        expect(dialog).to_contain_text('64 drawings in 68 questions')
        search.fill('Q2')
        expect(select.locator('option')).to_have_count(2)
        expect(select.locator('option').last).to_contain_text('Bank 2 · Q2')
        clean()
        cancel()
        offer(pdf.read_bytes() if pdf else sample())
        expect(dialog).to_contain_text('32 drawings in 34 questions')
        expect(dialog).to_contain_text('Skipped 1 unsupported')
        clean()
        button(dialog,'Next drawings').click()
        expect(select.locator('option')).to_have_count(2)
        button(dialog,'Previous drawings').click()
        search.fill('not found')
        expect(view).to_be_disabled()
        search.fill('earth')
        expect(select.locator('option')).to_have_count(2)
        select.select_option(index=1)
        view.click()
        expect(dialog).to_contain_text('Could not preview')
        assert not fixture.renders
        search.fill('2')
        expect(select.locator('option')).to_have_count(1)
        view.press('Enter')
        expect(apply).to_be_enabled()
        expect(dialog).to_contain_text('Missing settings use current defaults')
        spec=dict(id='earth-layers',params={'view':'Cutaway'})
        assert png(base64.b64decode(sample_image.get_attribute('src').split(',')[1]))==reference(spec)
        assert fixture.renders==[{**spec,'preview':True}]
        assert save(button(dialog,'Download figure JSON'))==spec
        clean()
        dialog.get_by_label('Image description for students').fill('Geology')
        back=button(dialog,'Back to bank')
        page.once('dialog',lambda q:q.dismiss())
        back.click()
        expect(apply).to_be_enabled()
        page.once('dialog',lambda q:q.accept())
        back.click()
        expect(select).to_be_focused()
        expect(select.locator('option')).to_have_count(1)
        assert not saves
        view.click()
        expect(apply).to_be_enabled()
        expect(approval(card)).to_be_checked()
        # A teacher can go back while the renderer is still responding.
        # A late Apply must never update the question behind the picker.
        page.evaluate("""()=>{
            const fetch=window.fetch;
            window.fetch=async(...args)=>{
                const res=await fetch(...args);
                if (String(args[0]).includes('action=renderFigure')) {
                    window.fetch=fetch;
                    await new Promise(resolve=>window.releaseRender=resolve);
                }
                return res;
            };
        }""")
        apply.click()
        page.wait_for_function("typeof window.releaseRender==='function'")
        back.click()
        expect(select).to_be_focused()
        page.evaluate('releaseRender()')
        expect(page.locator('#studio-message')).to_have_text('Import cancelled.')
        expect(approval(card)).to_be_checked()
        assert not saves
        view.click()
        expect(apply).to_be_enabled()
        dialog.get_by_label('Image description for students').fill(' ')
        apply.click()
        expect(dialog.get_by_label('Image description for students')).to_be_focused()
        assert not saves
        dialog.get_by_label('Image description for students').fill('Earth in section')
        apply.click()
        expect(dialog).to_be_hidden()
        expect(approval(card)).not_to_be_checked()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        saved=saves[-1][0]
        assert saved['diagram']['source']==spec['id'] and saved['diagram']['params']==spec['params']
        assert saved['number']=='3' and saved['prompt']==item['prompt']
        assert saved['diagram']['alt']=='Earth in section'
        assert 'PRIVATE' not in json.dumps([fixture.renders,saves])
        page.locator('#studio-undo-draft').click()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1][0]==item
        assert not errors,errors
        print(width,'private bank filter, preview, grade isolation, Undo and', 'PDF' if pdf else 'JSON', 'passed')
    finally:
        page.close()


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--pdf',type=Path)
    args=parser.parse_args()
    expect.set_options(timeout=16000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,args.pdf)
        browser.close()
