"""Offline Studio drawing edits, grading-area review and real student scoring.

The isolated PHP worker uses verSHion when installed, otherwise catalog PNGs.
The worksheet, its image IDs, edits and student responses are synthetic.
"""
import base64
import json
import os
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from figuretarget_browser import mount
from stemstudio_activity_browser import ROOT
from stemstudio_plot_copy import load_questions


def button(scope, name):
    return scope.get_by_role('button',name=name,exact=True)


def exercise(browser, width, worker, starters):
    assets, renders = {}, []
    def php(action, **values):
        worker.stdin.write(json.dumps(dict(action=action,**values))+'\n')
        worker.stdin.flush()
        line=worker.stdout.readline()
        assert line, 'PHP stopped during '+action
        return json.loads(line)

    def image(data):
        name=php('image',upload=data)
        assets['/assessment/qimages/'+name+'.png']=base64.b64decode(data)
        return name

    def renderer(spec):
        result=php('render',spec=spec)
        renders.append((spec,result['real']))
        if spec.get('preview'):
            return {'png':result['image']}
        return {'id':image(result['image'])}

    cases=[
        ('parallel-lines','Angle above m, right of the transversal','angle',55,'Find the marked angle.'),
        ('coordinate-grid','x-axis to','xmax',10,'Read the rightmost x-coordinate.'),
    ]
    def worksheet(source, answer, prompt):
        crop=image(base64.b64encode((ROOT/'img/studio'/(source+'.png')).read_bytes()).decode())
        return dict(type='number',number=str(answer),points=2,prompt=prompt,worksheetImport=True,
            approved=True,verified=True,answerVerified=True,sourceCheck={'version':1},answerSeal='old',
            answerCheck='blind',diagram=dict(id=crop,alt='Printed '+source),pin=dict(x=22,y=45,width=25))

    original=[worksheet(src,n,prompt) for src,_,_,n,prompt in cases]+starters
    page,saves,errors=load_questions(browser,width,original,assets=assets,renderer=renderer)
    assert not errors, errors
    page.set_default_timeout(30000)
    cards=page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(original))
    page.get_by_role('checkbox',name='Live preview').uncheck()
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    dialog=page.locator('dialog.studio-rebuild')
    viewport={'width':width,'height':850}

    def learner(question):
        saved=php('normalize',draft={'questions':[question]})['questions'][0]
        # Normalization can add its own verification message to a worksheet.
        assert all(saved.get(k)==v for k,v in question.items())
        result=php('drawing',item=saved)
        student=browser.new_page(viewport=viewport,has_touch=width<500)
        def respond(route):
            path=urlsplit(route.request.url).path
            if path in assets:
                return route.fulfill(content_type='image/png',body=assets[path])
            return route.abort()
        student.route('**/*',respond)
        return student,result

    for index,(source,label,key,value,prompt) in enumerate(cases):
        card=cards.nth(index)
        launch=button(card,'Rebuild drawing')
        launch.press('Enter')
        expect(dialog.get_by_role('heading')).to_be_focused()
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        dialog.get_by_label('Drawing type').select_option(source)
        dialog.get_by_label('Image description for students').fill('Reviewed '+source)
        dialog.get_by_label(label,exact=True).fill(str(value))
        compare=button(dialog,'Compare with worksheet')
        expect(compare).to_be_enabled()
        compare.press('Enter')
        match=page.get_by_role('dialog',name='Compare worksheet and redraw')
        use=button(match,'Use redraw')
        expect(use).to_be_disabled()
        expect(match).to_contain_text('clears answer positions')
        if index==0:
            button(match,'Back to settings').press('Enter')
            expect(dialog.get_by_label(label,exact=True)).to_have_value(str(value))
            assert not saves
            compare.press('Enter')
        match.get_by_role('checkbox').check()
        expect(use).to_be_enabled()
        use.press('Enter')
        expect(dialog).to_have_count(0)
        expect(sync).to_have_text('Saved')
        updated=saves[-1][index]
        art=updated['diagram']
        assert art['source']==source and art['params'][key]==value and art['alt']=='Reviewed '+source
        assert art['originalCrop']==original[index]['diagram']
        assert not set(updated).intersection(['sourceCheck','answerSeal','answerCheck','pin'])
        assert not any(updated[k] for k in ['verified','approved','answerVerified'])
        assert updated['number']==str(value) and updated['prompt']==prompt
        button(card,'Compare with worksheet image').click()
        button(match,'Restore worksheet image').click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][index]['diagram']==original[index]['diagram']
        undo.click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][index]==updated
        card.get_by_label('I checked the source').check()
        expect(sync).to_have_text('Saved')
        student,view=learner(saves[-1][index])
        assert original[index]['diagram']['id'] not in view['html']
        student.set_content('<base href="https://classroom.invalid/">'+view['html'])
        expect(student.locator('img')).to_have_attribute('alt','Reviewed '+source)
        answer=student.locator('#qn0')
        answer.fill(str(value))
        assert php('score',answer=answer.input_value())==1
        assert php('score',answer=str(value+1))==0
        student.close()
        print(width,source,'review, restore, undo, reapproval and student scoring passed')

    edits={'lab-apparatus':('Volume reading (mL)','volume',18),
           'waves':('Amplitude (axis units)','amp',2),
           'residual-plot':('Point size','point_size','Large'),
           'pedigree':('Symbol size','symbol_size',22),
           'bohr-model':('Element','element','8 O - Oxygen')}
    assert set(edits)=={starter['targetImage']['id'] for starter in starters}
    for index,starter in enumerate(starters,len(cases)):
        source=starter['targetImage']['id']
        label,key,value=edits[source]
        card=cards.nth(index)
        launch=button(card,'Edit target drawing')
        launch.press('Enter')
        control=dialog.get_by_label(label,exact=True)
        if isinstance(value,str):
            control=dialog.get_by_role('combobox',name=label,exact=True)
            control.select_option(value)
        else:
            control.fill(str(value))
        review=button(dialog,'Review scoring areas')
        expect(review).to_be_enabled()
        review.press('Enter')
        areas=page.locator('dialog.studio-target')
        expect(areas.get_by_role('heading')).to_be_focused()
        expect(areas.get_by_label('Across (%)',exact=True)).to_have_value('50')
        assert areas.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        confirmed=areas.get_by_label('I checked the scoring areas')
        apply=button(areas,'Apply drawing and areas')
        if index==len(cases):
            button(areas,'Cancel').click()
            assert saves[-1][index]==starter
            review.click()
        apply.click()
        expect(confirmed).to_be_focused()
        confirmed.check()
        handle=button(areas,'Move target center')
        for _ in range(4):
            handle.press('Shift+ArrowRight')
        expect(confirmed).not_to_be_checked()
        confirmed.check()
        apply.press('Enter')
        expect(sync).to_have_text('Saved')
        changed=saves[-1][index]
        assert changed['zones']==[dict(x=70,y=50,rx=10,ry=10,credit=100)]
        artwork=changed['targetImage']
        assert artwork['source']==source and artwork['params'][key]==value
        launch.click()
        expect(control).to_have_value(str(value))
        button(dialog,'Cancel').click()
        button(card,'Edit target areas').click()
        areas.get_by_label('Question for students').fill('Mark the requested location.')
        button(areas,'Apply target areas').click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][index]['targetImage']==artwork
        student,view=learner(saves[-1][index])
        assert 'zones' not in json.dumps(view)
        mount(student,view)
        button(student,'Place at center').click()
        answer=student.locator('#qn0')
        assert php('score',answer=answer.input_value())==0
        for _ in range(4):
            button(student,'Move marker with arrow keys').press('Shift+ArrowRight')
        assert php('score',answer=answer.input_value())==1
        student.close()
        undo.click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][index]==changed
        undo.click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][index]==starter
        print(width,source,'artwork, area confirmation, student scoring and undo passed')
    assert not errors, errors
    assert all(any(r['id']==source and r.get('preview') for r,_ in renders) for source in edits)
    print(width,'px',len(renders),'local renders with', 'verSHion' if all(real for _,real in renders) else 'catalog PNGs')
    page.close()


if __name__=='__main__':
    data=subprocess.check_output(['node','--experimental-default-type=module','--input-type=module','-e',
        """import {templates} from './javascript/stemstudio-templates.js';
        console.log(JSON.stringify(templates().map(e=>e.question).filter(q=>q?.type==='figuretarget')))"""],cwd=ROOT)
    expect.set_options(timeout=20000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            with subprocess.Popen([os.environ.get('PHP_BIN','php'),'tests/stemstudio_image_handoff.php'],
                    cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True) as process:
                exercise(browser,width,process,json.loads(data))
            assert process.returncode==0
        browser.close()
