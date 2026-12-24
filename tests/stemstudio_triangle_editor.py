"""Exercise the teacher editor, shared drawing and scoring entirely offline."""
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright


ROOT = Path(__file__).resolve().parents[1]
SAMPLE = {'type':'figuretriangle','points':1,'title':'Triangle','prompt':'Move B.',
          'triangle':{'base':10,'offset':5,'height':7},
          'solution':{'offset':3,'height':4},
          'criteria':[{'measure':'area','weight':3,'tolerance':0},
                      {'measure':'offset','weight':1,'tolerance':.1}], 'partial':True}


def score_checks(page):
    page.evaluate("""()=>{
        const {validTriangle:valid,triangleCredit:score}=api;
        const check=(condition,label)=>{if(!condition) throw Error(label)};
        const grade=(x,y,spec=item)=>score(spec,{offset:x,height:y});
        check(valid(item) && grade(3,4)===100,'model');
        check(grade(3.1,4)===100 && grade(3.11,4)===75 && grade(2.9,4)===100,'boundary');
        check(grade(3,4.01)===25 && grade(3,4.01,{...item,partial:false})===0,'all required');
        check(grade(20,4)===75 && grade(20.01,4)===0 && grade(-10,4)===75 && grade(-10.01,4)===0,'edges');
        check(grade(3,-1)===0 && grade(3,20.01)===0 && grade(3.001,4)===0 && grade('3',4)===0,'invalid input');
        const criterion=(measure,tolerance=0)=>({...item,criteria:[{measure,weight:1,tolerance}]});
        check(grade(7,4,criterion('perimeter'))===100 && grade(8,4,criterion('perimeter'))===0,'reflection');
        check(grade(-2,4,criterion('height'))===100 && grade(3,4.11,criterion('height',.1))===0,'height');
        const flat={...criterion('area'),triangle:{base:1,offset:-1,height:2},solution:{offset:1,height:0}};
        check(valid(flat) && grade(0,0,flat)===100 && grade(0,.01,flat)===0,'zero and half-cent');
        check(grade(0,.01,{...flat,solution:{offset:1,height:.02}})===100,'round then compare');
        check(valid({...item,showMeasurements:false}) && valid({...item,showMeasurements:true}),'visibility');
        check(valid({...item,triangle:{base:100,offset:200,height:200}}),'maximum');
        for (const patch of [{type:'string'},{partial:1},{showMeasurements:'false'},{showMeasurements:null},
            ...[0,101,1.5,'10',Infinity,NaN,true].map(base=>({triangle:{...item.triangle,base}})),
            ...[-1,20.01,1.001,'1',Infinity,NaN].map(height=>({solution:{offset:0,height}})),
            {triangle:{...item.triangle,answers:[]}}, {solution:{...item.solution,extra:1}},
            {criteria:[]},{criteria:[item.criteria[0],item.criteria[0]]},{criteria:new Array(3)},
            ...[{measure:'constructor'},{measure:'z'},{weight:0},{weight:1.2},{weight:101},{weight:'1'},
                {tolerance:10000.1},{tolerance:-.1},{tolerance:.001},{tolerance:null},{more:1}].map(rule=>
                ({criteria:[{...item.criteria[0],...rule}]}))]) {
            check(!valid({...item,...patch}),'accepted '+JSON.stringify(patch));
        }
    }""")


def exercise(browser,width):
    page=browser.new_page(viewport={'width':width,'height':780},has_touch=width<500)
    page.set_default_timeout(5000)
    errors=[]
    page.on('pageerror',lambda error: errors.append(str(error)))
    # A synthetic origin permits relative CSS imports and real ES modules
    # in WebKit. Fulfil the entire page from the checkout, including imports.
    def local(route):
        url = urlsplit(route.request.url)
        if url.netloc != 'studio.test':
            return route.abort()
        if url.path == '/':
            return route.fulfill(content_type='text/html', body=(
                '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
                '<link href="/course/stemstudio.css" rel="stylesheet">'
                '<script src="/assessment/libs/figuretriangle.js"></script>'
                '<main class="stem-studio" id="fixture"></main>'))
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.suffix in ('.js', '.css') and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', local)
    page.goto('https://studio.test/')
    page.evaluate("""async data=>{
        window.api=await import('/javascript/stemstudio-triangle.js');
        window.item=data;
        window.saves=0;
        window.edits=0;
        window.mounts=[];
        const mount=FigureTriangle.mount;
        FigureTriangle.mount=(host,config,change)=>{
            mounts.push(structuredClone(config));
            return mount(host,config,change);
        };
        fixture.addEventListener('input',()=>edits++);
        fixture.addEventListener('change',()=>edits++);
        window.editor=api.triangleEditor(fixture,item,()=>saves++);
    }""",SAMPLE)
    score_checks(page)

    def button(name):
        return page.get_by_role('button',name=name,exact=True)

    def field(name):
        return page.get_by_label(name,exact=True)

    def check_width():
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def check_credit(expected):
        button('Check answer').click()
        expect(page.get_by_role('status')).to_contain_text(f'Practice score · {expected}%')

    check_width()
    assert page.evaluate('saves===0 && editor.valid()')
    assert page.evaluate('mounts[0]')==SAMPLE['triangle']
    assert page.locator('style[data-triangle-editor]').count()==1
    assert field('B height').input_value()=='7'
    assert field('Show area and perimeter to students').is_checked()
    expect(page.locator('.studio-triangle-editor')).to_contain_text('Target 20 square units · 75% credit')
    button('Model answer').press('Enter')
    assert page.evaluate('saves===0 && item.solution.height===4')
    button('Move point B').press('Shift+ArrowUp')
    assert page.evaluate('item.solution.height===5 && item.triangle.height===7 && saves===1')
    expect(page.locator('.studio-triangle-editor')).to_contain_text('Target 25 square units')
    button('Move point B').scroll_into_view_if_needed()
    rect=button('Move point B').bounding_box()
    x,y=rect['x']+rect['width']/2,rect['y']+rect['height']/2
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x+18,y-9,steps=5)
    page.mouse.up()
    assert page.evaluate('item.solution.height>5 && item.solution.offset>3 && saves===2')
    field('B horizontal position').fill('3')
    field('B height').fill('4')
    assert page.evaluate('item.solution.height===4 && item.solution.offset===3')
    assert 'Area 20' in page.locator('.ft-metrics').inner_text()
    field('Show area and perimeter to students').uncheck()
    assert 'Area 20' in page.locator('.ft-metrics').inner_text()
    snapshot=page.evaluate('[item,saves,edits]')
    button('Try as student').click()
    check_width()
    assert page.evaluate('mounts.at(-1)')=={**SAMPLE['triangle'],'showMeasurements':False}
    assert 'Area' not in page.locator('.ft-metrics').inner_text()
    expect(page.get_by_text('Grade area',exact=True)).not_to_be_visible()
    assert 'Target' not in page.locator('.studio-triangle-editor').inner_text()
    check_credit(0)
    field('B height').fill('4')
    check_credit(75)
    field('B horizontal position').fill('3.1')
    check_credit(100)
    field('B height').fill('7')
    check_credit(25)
    field('B height').fill('2.555')
    assert page.evaluate('!editor.valid()')
    button('Reset attempt').click()
    assert field('B height').input_value()=='7'
    assert page.evaluate('[item,saves,edits]')==snapshot
    button('Starting drawing').click()
    assert page.evaluate('editor.valid()')
    field('B height').fill('4')
    expect(page.locator('.studio-triangle-editor')).to_contain_text('starting drawing already earns 75%')
    field('B height').fill('7')
    field('Base length AC').fill('2')
    assert page.evaluate('item.triangle.base===10 && !editor.valid()')
    button('Model answer').click()
    assert page.evaluate("document.activeElement===document.querySelector('input[aria-invalid=true]')")
    field('Base length AC').fill('12')
    assert page.evaluate('item.triangle.base===12 && editor.valid()')
    assert 'Area 42' in page.locator('.ft-metrics').inner_text()
    field('Base length AC').fill('10')
    field('Area shares').fill('2')
    field('Horizontal position shares').fill('3')
    field('Area tolerance').fill('1.25')
    field('Grade height').check()
    field('Grade perimeter').check()
    assert page.evaluate('item.criteria.length===4 && editor.valid()')
    check_width()
    field('Grade height').uncheck()
    field('Grade perimeter').uncheck()
    button('Try as student').click()
    field('B height').fill('4.25')
    check_credit(40)
    button('Model answer').click()
    field('Area shares').fill('0')
    assert page.evaluate('!editor.valid() && item.criteria[0].weight===2')
    field('Require all selected measurements').check()
    assert page.evaluate('editor.valid() && !item.partial')
    button('Try as student').press('Enter')
    field('B height').fill('4')
    check_credit(0)
    field('B horizontal position').fill('3')
    check_credit(100)
    button('Model answer').click()
    field('Grade area').uncheck()
    field('Grade horizontal position').click()
    assert field('Grade horizontal position').is_checked()
    assert page.evaluate('editor.valid() && item.criteria.length===1 && edits===0')
    page.evaluate("""()=>{
        editor.destroy();
        if (fixture.childElementCount!==0) throw Error('editor left behind');
        window.editor=api.triangleEditor(fixture,JSON.parse(JSON.stringify(item)),()=>saves++);
    }""")
    assert page.locator('style[data-triangle-editor]').count()==1
    assert page.locator('.ft-construction').count()==1
    assert page.evaluate("mounts.every(cfg=>Object.keys(cfg).every(k=>['base','height','offset','showMeasurements'].includes(k)))")
    assert not errors,errors
    page.close()
    print(width,'px triangle teacher controls, model, widget, scoring and rehearsal passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
