"""Run the teacher's optional name review and grade the saved label fields offline."""
from copy import deepcopy
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import HTML, serve, engine


def worksheet():
    names=['Ocular lenses','Stage','Coarse adjustment knob','Condenser','Fine adjustment knob',
           'Iris diaphragm','Power switch','Objective lenses','Eyepiece tube','Microscope slide',
           'Revolving nosepiece','Illuminator']
    return dict(worksheetImport=True, type='multipart', title='Sample', prompt='Label the parts of a compound microscope.',
                approved=True, verified=True, answerVerified=True, answerSeal='old', answerCheck='old', sourceCheck='old',
                points=len(names), diagram=dict(id='cell-diagram',alt='Twelve numbered callouts'),
                responseLayout=dict(owner=0,fields=[dict(kind='label',box=[]) for _ in names],figureBox=[0,0,950,960]),
                parts=[dict(prompt=f'{i+1}. ___',type='string',blankanswer=name,points=1) for i,name in enumerate(names)])


def run(browser,width,item,check_scores=True):
    page=browser.new_page(viewport={'width':width,'height':840},has_touch=width<500,service_workers='block')
    page.set_default_timeout(7000)
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    content=HTML.replace("if (item.title==='Flower')","if (item.title)")
    def route(r):
        if r.request.url=='https://studio.test/':
            return r.fulfill(body=content,content_type='text/html')
        if '/assessment/qimages/' in r.request.url:
            return r.fulfill(status=204)
        return serve(r)
    page.route('**/*',route)
    page.goto('https://studio.test/')
    page.wait_for_function("typeof window.reopenDrawing==='function'")
    page.evaluate("""row=>{for(const k in item)delete item[k];Object.assign(item,row);reopenDrawing()}""",item)
    panel=page.locator('.studio-microscope-terms')
    panel.locator('summary').click()
    all_names=panel.get_by_role('checkbox',name='Select all 9 suggestions')
    apply=panel.get_by_role('button',name='Apply selected names')
    expect(apply).to_be_disabled()
    all_names.check()
    expect(apply).to_be_enabled()
    assert page.evaluate('item')==item
    assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    if check_scores:
        # A teacher can remove one option and close without committing any change.
        child=panel.get_by_role('checkbox',name='Part 1 (1) · Also accept “eyepieces” for “Ocular lenses”')
        child.uncheck()
        assert all_names.evaluate('el=>el.indeterminate')
        panel.locator('summary').click()
        panel.locator('summary').click()
        expect(apply).to_be_disabled()
        all_names.check()
    apply.click()
    after=page.evaluate('item')
    assert not after['approved'] and not after['verified'] and not after['answerVerified']
    assert all(k not in after for k in ('answerSeal','answerCheck','sourceCheck'))
    assert after['diagram']==item['diagram'] and after['responseLayout']==item['responseLayout']
    assert not errors,errors
    page.close()
    if not check_scores:return after
    alternates={0:'eyepieces',2:'coarse focus knob',4:'fine focus knob',6:'on/off switch',7:'objectives',
                8:'ocular tube',9:'slide',10:'turret',11:'light source'}
    expected=deepcopy(item['parts'])
    for i,name in alternates.items():expected[i]['blankalt1']=name
    assert after['parts']==expected
    assert engine(after)=={'needsReview':True}
    checked=dict(after,approved=True)
    assert 'eyepieces' not in engine(checked)['html'].lower()
    def grade(q,answers):
        return list(map(float,engine(q,responses={f'qn{1000+i}':a for i,a in enumerate(answers)})['raw']))
    normal=[part['blankanswer'] for part in expected]
    other=[alternates.get(i,v) for i,v in enumerate(normal)]
    assert grade(checked,normal)==grade(checked,other)==[1]*len(expected)
    assert grade(checked,other[1:]+other[:1])==[0]*len(expected)
    assert grade(checked,['']*len(expected))==[0]*len(expected)


if __name__=='__main__':
    with sync_playwright() as p:
        browser=getattr(p,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            run(browser,width,worksheet())
            print(width,'optional microscope names, review, native grading and privacy passed')
        browser.close()
