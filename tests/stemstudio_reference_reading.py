"""Offline CHEM 11 reference diagrams in native student questions and printable worksheets.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_reference_reading.py
Uses the player stylesheet, enhancement script, local images and native PHP renderer.
"""
from io import BytesIO
import json
import os
from subprocess import check_output

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_starter_packages import ROOT, fixture, local_page, printable, round_trip


SLUGS = ('density-by-displacement', 'definition-measurement', 'meniscus-at-eye-level',
         'meteorite-neon-spectrum', 'solubility-observations', 'molecular-prefixes',
         'acid-name-patterns', 'thermal-equilibrium', 'mass-moles-entities',
         'limiting-particle-counts', 'valence-transfer', 'dilution-comparison', 'boyle-comparison')
PINNED = 'meteorite-neon-spectrum'
# Coordinates of the actual readings in the published fallback PNGs. Keep the
# nearby baselines and bar outlines outside the measurement.
READINGS = {
    'density-by-displacement': [('10.0 mL',(420,1054,626,1111)), ('14.5 mL',(706,1054,958,1111))],
    'solubility-observations': [('36',(616,477,700,548)), ('37',(716,477,823,548))],
}


def originals():
    source = """import {bookTopics} from './javascript/stemstudio-book-topics.js';
        console.log(JSON.stringify(bookTopics().map(t=>t.question)));"""
    items = json.loads(check_output(['node','--input-type=module','-e',source],cwd=ROOT))
    return [next(q for q in items if q['diagram']['id']=='book-chem-11-'+slug) for slug in SLUGS]


def render(questions):
    # Assign native question indices so adjacent diagrams have independent inputs.
    php = """
    define('SIM_NAME','figuregrid');
    require 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioworksheet.php';
    $out=[];
    foreach(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR) as $i=>$item) {
        $engine=stemStudioStandalone($DBH,stemStudioCompileQuestion($item,true),7,true);
        $engine->setState(['seeds'=>[$i=>7],'qsid'=>[$i=>0]]);
        $render=$engine->displayQuestion($i,['printformat'=>true,'hideans'=>true,'includeans'=>false,
            'showallparts'=>true,'showhints'=>0]);
        if (!empty($render['errors'])) throw new RuntimeException('Could not render a textbook figure.');
        $out[]=$render['html'];
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);"""
    return json.loads(check_output([os.environ.get('PHP_BIN','php'),'-r',php],cwd=ROOT,
                                   input=json.dumps(questions).encode()))


def paper(browser, questions):
    data = fixture(questions)
    page = local_page(browser,data['graphs'])
    sheet = data['worksheet']
    _, restored, _ = round_trip(page,sheet)
    for document in (sheet,restored):
        rows = printable(page,document)
        assert len(rows)==len(questions)
        for q,row in zip(questions,rows):
            image, = row['images']
            assert image['alt']==q['diagram']['alt'] and image['ink']>0
            assert not row['live'] and row['overflow']<=1, q['title']
            assert image['alt'] not in row['text']
            assert not any(text in row['text'] for text in ('Enlarge figure','Show description'))
    page.close()


def button(scope, name):
    return scope.get_by_role('button',name=name,exact=True)


def pan(page, image):
    # A visible zoom toggle alone is insufficient. A keyboard user needs a
    # focusable, named surface that scrolls independently of the page.
    handle = image.evaluate_handle("""img=>{
        for(let el=img.parentElement; el && el!==document.body; el=el.parentElement)
            if (el.scrollWidth>el.clientWidth+2 && /auto|scroll/.test(getComputedStyle(el).overflowX))
                return el;
        throw Error('No horizontal panning surface');
    }""")
    assert handle.evaluate("""el=>el.tabIndex===0 && !!(el.getAttribute('aria-label') ||
        document.getElementById(el.getAttribute('aria-labelledby'))?.textContent.trim())""")
    for _ in range(3):
        if handle.evaluate('el=>document.activeElement===el'):
            break
        page.keyboard.press('Tab')
    assert handle.evaluate('el=>document.activeElement===el'), 'Cannot tab to the enlarged drawing'
    for axis,positive,negative in [('Left','ArrowRight','ArrowLeft'),('Top','ArrowDown','ArrowUp')]:
        pos, room = handle.evaluate("""(e,axis)=>[e['scroll'+axis],axis==='Left'?
            e.scrollWidth-e.clientWidth:e.scrollHeight-e.clientHeight]""",axis)
        if room>2:
            page.keyboard.press(positive if pos<room/2 else negative)
            page.wait_for_function('(args)=>Math.abs(args[0]["scroll"+args[1]]-args[2])>1',
                                   arg=[handle,axis,pos],timeout=3500)
    # Let the browser finish any animated key pan before measuring ink.
    handle.evaluate("""el=>new Promise(resolve=>{
        let last, frames=0;
        function settled() {
            const at=el.scrollLeft+','+el.scrollTop;
            frames=last===at?frames+1:0;
            last=at;
            if (frames===4) resolve(); else requestAnimationFrame(settled);
        }
        settled();
    })""")
    return handle


def read_numbers(page, image, viewport, slug):
    # Pan the givens into view. Measure actual displayed pixels at device scale 1,
    # independent of the intrinsic PNG dimensions and any max-height CSS.
    w,h = image.evaluate('i=>[i.naturalWidth,i.naturalHeight]')
    heights = []
    for label, (l,t,r,b) in READINGS[slug]:
        viewport.evaluate("""(el,[x,y])=>{
            el.scrollIntoView({block:'center',behavior:'instant'});
            const img=el.querySelector('img').getBoundingClientRect(),box=el.getBoundingClientRect();
            el.scrollTo({left:el.scrollLeft+img.left-box.left+x*img.width-el.clientWidth/2,
                top:el.scrollTop+img.top-box.top+y*img.height-el.clientHeight/2,behavior:'instant'});
        }""",[(l+r)/(2*w),(t+b)/(2*h)])
        box = image.bounding_box()
        frame = viewport.as_element().bounding_box()
        screen = Image.open(BytesIO(page.screenshot())).convert('L')
        left, right = [round(box['x']+v*box['width']/w) for v in (l,r)]
        top, bottom = [round(box['y']+v*box['height']/h) for v in (t,b)]
        assert max(0,frame['x'])<=left<right<=min(screen.width,frame['x']+frame['width']),label
        assert max(0,frame['y'])<=top<bottom<=min(screen.height,frame['y']+frame['height']),label
        bounds = screen.crop((left,top,right,bottom)).point(lambda v:255 if v<176 else 0).getbbox()
        assert bounds and bounds[3]-bounds[1]>=12, (slug,label,bounds)
        nominal = 26 if slug=='density-by-displacement' else 34
        assert abs((bounds[3]-bounds[1])-nominal*box['height']/h)<3, (slug,label,bounds)
        heights.append(bounds[3]-bounds[1])
    return heights


def legacy(form, markup):
    """Previously assigned figures lack a marker. Ignore similar non-Studio frames."""
    old = markup.replace(' class="studio-reference"','')
    assert old!=markup and 'max-width:640px' in old
    form.evaluate("""async (form,html)=>{
        form.innerHTML=html;
        const q=form.querySelector('.question'),frame=q.querySelector('div[style]'),image=frame.querySelector('img');
        image.alt='Read the scale from <left> to right & compare.';
        const ordinary=frame.cloneNode(true), interactive=frame.cloneNode(true), other=frame.cloneNode(true);
        ordinary.firstElementChild.src='data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"></svg>';
        interactive.append(document.createElement('input'));
        other.setAttribute('style','width:100%;max-width:640px');
        q.append(ordinary,interactive,other);
        await Promise.all([...q.querySelectorAll('img')].map(i=>i.decode()));
    }""",old)
    for iteration in range(2):
        scope = form.locator('.studio-reference')
        expect(scope).to_have_count(1)
        expect(form.locator('.studio-reference-actions')).to_have_count(1)
        expect(button(scope,'Enlarge figure')).to_have_attribute('aria-expanded','false')
        expect(button(scope,'Show description')).to_have_attribute('aria-expanded','false')
        button(scope,'Show description').press('Enter')
        expect(scope.locator('.studio-reference-text')).to_have_text('Read the scale from <left> to right & compare.')
        expect(scope.locator('.studio-reference-text *')).to_have_count(0)
        button(scope,'Enlarge figure').press('Space')
        expect(button(scope,'Fit figure')).to_have_attribute('aria-expanded','true')
        expect(button(scope,'Hide description')).to_have_attribute('aria-expanded','true')
        if iteration==0:
            # Navigation can restore a clone of the enhanced markup, without event listeners.
            scope.evaluate('el=>el.replaceWith(el.cloneNode(true))')
        else:
            scope.locator('.studio-reference-scroll').press('Escape')
            expect(button(scope,'Enlarge figure')).to_be_focused()
            expect(button(scope,'Hide description')).to_be_visible()


def screen(browser,width,questions,markup):
    page = browser.new_page(viewport={'width':width,'height':840},has_touch=width<500,service_workers='block')
    page.set_default_timeout(8000)
    errors, requests = [], []
    page.on('pageerror',lambda e:errors.append(str(e)))
    home = 'https://studio.test/'
    files = {'img/studio/'+q['diagram']['id']+'.png' for q in questions}
    start = ('<!doctype html><meta charset="utf-8"><div id="app" class="assess-player">'
             '<form id="answers"><div class="questionpane"><div class="question">'+markup[0]+'</div></div></form></div>')

    def route(r):
        url = r.request.url
        if url==home:
            return r.fulfill(content_type='text/html',body=start)
        requests.append(url)
        if url.startswith(home) and url[len(home):] in files:
            return r.fulfill(path=ROOT/url[len(home):])
        errors.append('Unexpected resource '+url[:100])
        return r.abort()

    page.route('**/*',route)
    page.goto(home)
    page.add_style_tag(path=ROOT/'assess2/vue/css/style.css')
    page.add_script_tag(path=ROOT/'javascript/stemstudio-labels.js')
    form = page.locator('#answers')
    expect(button(form,'Enlarge figure')).to_have_count(1)
    # Exercise both the initial document scan and later player insertions.
    form.evaluate("""async (form,questions)=>{
        window.submits=0;
        form.addEventListener('submit',event=>{event.preventDefault(); window.submits++});
        for (const markup of questions) {
            const pane=document.createElement('div');
            pane.className='questionpane';
            pane.innerHTML='<div class="question">'+markup+'</div>';
            form.append(pane);
        }
        await Promise.all([...form.querySelectorAll('img')].map(i=>i.decode()));
    }""",markup[1:])
    expect(form.locator('.studio-reference')).to_have_count(12)
    expect(button(form,'Enlarge figure')).to_have_count(12)
    expect(button(form,'Show description')).to_have_count(12)
    assert len(requests)==len(files) and not errors, (len(requests),errors)
    first = form.locator('.studio-reference').first
    other = form.locator('.studio-reference').nth(1)
    form.locator('input[name=qn1000]').fill('2.8')
    form.locator('input[name=qn4000]').fill('94')
    values = 'form=>JSON.stringify([...new FormData(form)])'
    before = form.evaluate(values)
    answers = dict(json.loads(before))
    assert answers.get('qn1000')=='2.8' and answers.get('qn4000')=='94'
    fits = '()=>document.documentElement.scrollWidth<=innerWidth+1 && Math.abs(scrollX)<1'
    sizes = {}
    for i,slug in enumerate(SLUGS):
        question = form.locator('.questionpane').nth(i)
        desc = questions[i]['diagram']['alt']
        img = question.locator('img[src*="book-chem-11-"]')
        expect(img).to_have_attribute('alt',desc)
        if slug==PINNED:
            expect(question.locator('.studio-reference')).to_have_count(0)
            expect(question.locator('.studio-answer-pin')).to_have_count(3)
            expect(button(question,'Move answer fields below the image')).to_be_visible()
            continue
        scope = question.locator('.studio-reference')
        assert scope.locator('button').evaluate_all("""nodes=>nodes.length===2 &&
            nodes.every(btn=>btn.type==='button' && !btn.name)""")
        assert desc not in scope.inner_text()
        initial_width = img.bounding_box()['width']
        button(scope,'Show description').press('Enter')
        expect(button(scope,'Hide description')).to_be_visible()
        expect(scope.locator('.studio-reference-text')).to_have_text(desc)
        assert scope.inner_text().count(desc)==1 and page.evaluate(fits), slug
        button(scope,'Enlarge figure').press('Space')
        expect(button(scope,'Fit figure')).to_be_visible()
        assert img.bounding_box()['width']>initial_width and page.evaluate(fits), slug
        if slug in READINGS:
            viewport = pan(page,img)
            sizes[slug] = read_numbers(page,img,viewport,slug)
            assert page.evaluate(fits), slug
        if i==0:
            # Toggling one of two simultaneous images cannot affect the other.
            expect(button(other,'Enlarge figure')).to_be_visible()
            button(other,'Show description').press('Enter')
            expect(button(first,'Hide description')).to_be_visible()
            button(other,'Enlarge figure').press('Space')
            expect(button(form,'Fit figure')).to_have_count(2)
            assert page.evaluate(fits)
            button(other,'Fit figure').press('Enter')
            button(other,'Hide description').press('Space')
            expect(button(first,'Fit figure')).to_be_visible()
            assert form.evaluate(values)==before
            page.emulate_media(media='print')
            expect(form.locator('.studio-reference button:visible')).to_have_count(0)
            assert desc not in scope.inner_text() and img.is_visible()
            assert img.bounding_box()['width']<=width and page.evaluate(fits)
            page.emulate_media(media='screen')
        button(scope,'Fit figure').press('Enter')
        assert abs(img.bounding_box()['width']-initial_width)<1
        button(scope,'Hide description').press('Space')
        expect(button(scope,'Show description')).to_be_visible()
        expect(img).to_have_attribute('alt',desc)
        assert desc not in scope.inner_text() and page.evaluate(fits), slug
    assert form.evaluate(values)==before and page.evaluate('window.submits')==0
    assert len(requests)==len(files) and not errors, (len(requests),errors)
    legacy(form,markup[0])
    assert not errors and page.evaluate('window.submits')==0, errors
    page.close()
    print(width,'px, 12 reference figures and one pinned spectrum. Enlarged digit heights',sizes)


if __name__=='__main__':
    questions = originals()
    markup = render(questions)
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            screen(browser,width,questions,markup)
        paper(browser,questions)
        browser.close()
    print('13 printable reference diagrams passed before and after worksheet export.')
