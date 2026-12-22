"""Local image suggestions, editable controls and source review in the worksheet importer.

Run from an isolated Studio copy with verSHion installed, like stemstudio_rebuild.py.
No live account, external content, OCR or paid redraws are used.
"""
import base64
import json
import os
import subprocess

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT
from stemstudio_plot_copy import load_questions
from stemstudio_rebuild import button


def catalog(page):
    return page.evaluate("""async () => {
        const {findStarter}=await import('/javascript/stemstudio-visual-library.js?v=1');
        const {figures}=await (await fetch('/img/studio/catalog.json')).json();
        const samples=Object.keys(figures).filter(id=>Object.keys(figures[id][3]).length);
        let matched=0;
        const held=[];
        const wrong=[];
        for (const id of samples) {
            const image=new Image();
            image.src='/img/studio/'+id+'.png';
            await image.decode();
            const result=findStarter(image);
            if (!result) held.push(id);
            else if (result.id===id && !result.preset) matched++;
            else wrong.push([id,result.id,result.preset?.key]);
        }
        const blank=document.createElement('canvas');
        blank.width=blank.height=320;
        const g=blank.getContext('2d');
        const controls=[];
        for (const draw of [()=>{},()=>{g.lineWidth=4;g.beginPath();g.arc(160,160,120,0,Math.PI*2);g.stroke();},
            ()=>{g.font='20px sans-serif';for(let i=0;i<11;i++)g.fillText('Explain what you noticed.',12,25+i*25); }]) {
            g.fillStyle='white';g.fillRect(0,0,320,320);g.fillStyle='black';
            draw();
            controls.push(findStarter(blank)?.id||null);
        }
        return {matched,held,wrong,controls};
    }""")


def exercise(browser, width, worker):
    assets, renders = {}, []

    def php(action, **data):
        worker.stdin.write(json.dumps(dict(action=action,**data))+'\n')
        worker.stdin.flush()
        return json.loads(worker.stdout.readline())

    def render(source, values):
        result=php('render',spec=dict(id=source,params=values))
        assert result['real'], 'Set up the verSHion renderer for these checks'
        return result['image']

    def register(data):
        name=php('image',upload=data)
        assets['/assessment/qimages/'+name+'.png']=base64.b64decode(data)
        return name

    def renderer(spec):
        renders.append(spec)
        png=render(spec['id'],spec['params'])
        return dict(png=png) if spec.get('preview') else dict(id=register(png))

    cases=[('earth-layers',{'view':'Cutaway'}),('parallel-lines',{'angle':106})]
    original=[]
    for i,(source,params) in enumerate(cases):
        crop=register(render(source,params))
        original.append(dict(type='number',number=str(8+i),points=3,prompt='Examine the worksheet drawing.',
            worksheetImport=True,approved=True,verified=True,answerVerified=True,answerCheck='old',
            sourceCheck={'version':1},answerSeal='old',pin=dict(x=22,y=45,width=25),
            diagram=dict(id=crop,alt='Printed example')))
    page,saves,errors=load_questions(browser,width,original,assets=assets,renderer=renderer)
    page.set_default_timeout(20000)
    try:
        cards=page.locator('#studio-draft-questions > fieldset')
        expect(cards).to_have_count(len(cases))
        page.get_by_role('checkbox',name='Live preview').uncheck()
        dialog=page.locator('dialog.studio-rebuild')
        lookup=dialog.locator('.studio-similar-drawing')
        picker=dialog.get_by_role('combobox',name='Drawing type',exact=True)
        sync=page.locator('#studio-sync')
        for index,(source,params) in enumerate(cases):
            card=cards.nth(index)
            previous=len(saves)
            before=len(renders)
            button(card,'Rebuild drawing').press('Enter')
            expect(lookup).to_contain_text('Similar drawing.')
            expect(dialog.get_by_role('heading')).to_be_focused()
            assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
            assert len(renders)==before and len(saves)==previous
            use=lookup.get_by_role('button')
            use.tap() if width==320 else use.press('Enter')
            expect(picker).to_have_value(source)
            expect(dialog.locator('summary').first).to_be_focused()
            if index==0:
                setting=dialog.get_by_role('combobox',name='View',exact=True)
                expect(setting).to_have_value('Cutaway')
                expect(dialog.locator('.studio-edit-preview')).to_contain_text('Preview · not applied')
                assert renders[-1]['params']==params and renders[-1]['preview']
                page.once('dialog',lambda msg:msg.dismiss())
                picker.select_option('parallel-lines')
                expect(picker).to_have_value(source)
                expect(setting).to_have_value('Cutaway')
                button(dialog,'Reset changes').click()
                expect(setting).to_have_value('Whole circle')
                use.press('Enter')
                expect(setting).to_have_value('Cutaway')
            else:
                # The family can match without inferring any of the printed values.
                angle=dialog.get_by_label('Angle above m, right of the transversal',exact=True)
                expect(angle).not_to_have_value('106')
                angle.fill('106')
            action=button(dialog,'Compare with worksheet')
            expect(action).to_be_enabled()
            action.click()
            comparison=page.get_by_role('dialog',name='Compare worksheet and redraw')
            expect(comparison).to_contain_text('clears answer positions')
            assert len(saves)==previous
            accept=button(comparison,'Use redraw')
            expect(accept).to_be_disabled()
            comparison.get_by_role('checkbox').check()
            accept.click()
            expect(sync).to_have_text('Saved')
            updated=saves[-1][index]
            assert updated['diagram']['source']==source and updated['diagram']['params']==params
            assert updated['diagram']['originalCrop']==original[index]['diagram']
            assert updated['number']==str(8+index) and not updated['approved']
            assert not any(updated.get(k) for k in ('verified','answerVerified','pin','sourceCheck','answerCheck','answerSeal'))
            page.locator('#studio-undo-draft').click()
            expect(sync).to_have_text('Saved')
            assert saves[-1][index]==original[index]
            print(width,source,'choice, review, answer preservation and Undo passed')
        if width==1180:
            stats=catalog(page)
            print(stats)
            assert stats['controls']==[None]*3 and not stats['wrong']
            assert stats['matched']+len(stats['held'])==221 and stats['matched']>=218
        assert not errors,errors
    finally:
        page.close()


if __name__=='__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            with subprocess.Popen([os.environ.get('PHP_BIN','php'),'tests/stemstudio_image_handoff.php'],
                    cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as process:
                exercise(browser,width,process)
            assert process.returncode==0
        browser.close()
