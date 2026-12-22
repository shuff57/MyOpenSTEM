"""Exercise native student answer controls on diagrams and in graded tables."""
import json
import os
from subprocess import check_output
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_templates import ROOT, check

# Small protected rectangles around printed givens in the shipped images.
# Each tuple gives left, top, right and bottom as percentages of the image.
# An answer field can fit inside the frame and still cover a clue.
PRINTED = {
    'inclined-plane': [(42,26,60,51),(2,78,98,91),(53,6,94,35),(85,6,95,88),(24,42,48,75)],
    'mass-spectrum': [(0,0,100,15),(0,10,17,100),(37,20,49,86),(49,70,78,86),(13,83,100,100),(94,6,100,89)],
    'fraction-models': [(8,28,92,48)],
    'mapping-diagram': [(8,6,95,19)],
    'volume-by-displacement': [(15,3,30,97),(70,3,85,97)],
    'plate-boundaries': [(17,12,82,19),(43,35,57,55)],
    'body-map': [(55,9,80,55)],
    'food-web': [(58,8,70,18),(57,25,90,64),(57,78,71,88)],
    'moon-seasons': [(76,20,87,27),(45,9,56,18)],
    'experiment-flow': [(65,16,71.6,18.4),(62,33,75,36)],
    'break-even': [(62,46,89,74)],
    'complex-plane': [(53,12,68,53)],
    'scatterplot': [(62,14,90,44)],
    'base-ten-blocks': [(4,18,85,57)],
    'starter-coordinate-grid': [(31,30,63,75),(6,41,87,48)],
    'starter-sequences-series': [(12,9,87,69),(10,75,35,99)],
    'conic-sections': [(4,11,65,94)],
    'starter-limits-discontinuities': [(21,24,56,68)],
    'histogram': [(44,6,62,93),(62,38,95,91)],
    'loan-amortisation': [(4,3,48,24),(4,29,86,93)],
    'titration-curve': [(7,33,69,36),(51,22,54,89),(8,52,46,72)],
    'cell-cycle': [(29,11,69,63),(72,25,99,32)],
    'pendulum': [(35,14,70,70)],
    'starter-map-scale': [(3,3,52,58),(3,60,98,90)],
    'starter-climate-graph': [(9,65,91,79)],
    'action-potential': [(10,5,50,61),(11,41,97,47)],
    'hr-diagram': [(68,9,99,54),(63,74,75,78)],
    'temperature-reading': [(32,36,98,81)],
    'science-comparison': [(5,38,96,65)],
    'orthographic': [(3,19,22,53),(55,5,87,65)]
}


def fixtures():
    questions=json.loads(check_output(['node','tests/stemstudio_templates.mjs'],cwd=ROOT))
    pinned=[]
    for q in questions:
        parts=q['parts'] if q['type']=='multipart' else [q]
        if any('pin' in p for p in parts):
            pinned.append(q)
    assert len(pinned)>=42
    assert set(PRINTED)<={q['diagram']['id'] for q in pinned}
    tables=[q for q in questions if q['type']=='table']
    assert len(tables)>=39
    items=pinned+tables
    return list(zip(items,check(items,student=True),strict=True))


def exercise_table(form,question,width):
    title=question['title']
    cells=[c for row in question['table']['rows'] for c in row if isinstance(c,dict)]
    table=form.locator('table')
    assert table.locator('input,select').count()==len(cells),(title,width,'cell count')
    assert table.evaluate('el=>el.parentElement.clientWidth<=window.innerWidth'),(title,width,'overflow')
    expected={}
    for index,cell in enumerate(cells):
        name=f'qn{1000+index}'
        field=table.locator(f'[name="{name}"]')
        answer=cell['answer']
        if 'options' in cell:
            options=field.locator('option:not([value=NA])').all_text_contents()
            assert options==cell['options'],(title,name,options)
            field.select_option(label=answer)
            expected[name]=str(options.index(answer))
        else:
            field.fill(answer)
            expected[name]=answer
    actual=form.evaluate('el=>Object.fromEntries(new FormData(el))')
    assert actual==expected,(title,width,actual)
    return len(cells)


def exercise(browser,width,examples):
    page=browser.new_page(viewport={'width':width,'height':840},has_touch=width<500)
    errors=[]
    page.on('pageerror',lambda error:errors.append(str(error)))

    def assets(route):
        url=urlsplit(route.request.url)
        if url.netloc=='studio.test' and url.path.startswith('/img/') and url.path.endswith('.png'):
            path=(ROOT/url.path[1:]).resolve()
            if path.is_relative_to(ROOT/'img') and path.is_file():
                return route.fulfill(path=path)
        errors.append(url.path)
        return route.abort()

    page.route('**/*',assets)
    page.set_content('<base href="https://studio.test/"><style>body{margin:0}</style><form></form>')
    page.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    form=page.locator('form')
    table_count=cell_count=0
    for q,preview in examples:
        title=q['title']
        form.evaluate('(el,html)=>{el.innerHTML=html}',preview['html'])
        if q['type']=='table':
            table_count+=1
            cell_count+=exercise_table(form,q,width)
            continue
        image=form.locator('.studio-diagram img')
        image.evaluate('el=>el.decode()')
        pins=form.locator('.studio-answer-pin')
        assert not form.locator('.studio-pin-number').count(),(width,title,'fell back to list')
        protected=PRINTED.get(q['diagram']['id'],[])
        boxes=pins.evaluate_all('''(pins,rectangles)=>pins.map(pin=>{
            const image=pin.parentElement.querySelector('img').getBoundingClientRect();
            const box=pin.getBoundingClientRect();
            const area=[(box.left-image.left)*100/image.width,(box.top-image.top)*100/image.height,
                (box.right-image.left)*100/image.width,(box.bottom-image.top)*100/image.height];
            const [l,t,r,b]=area;
            const hidden=rectangles.filter(([x1,y1,x2,y2])=>l<x2 && r>x1 && t<y2 && b>y1);
            return {area,hidden};
        })''',protected)
        parts=q['parts'] if q['type']=='multipart' else [q]
        expected={f'qn{1000+i}' if len(parts)>1 else 'qn0':part.get('number',part.get('blankanswer'))
                  for i,part in enumerate(parts) if 'pin' in part}
        assert len(boxes)==len(expected)
        for box in boxes:
            left,top,right,bottom=box['area']
            assert not box['hidden'] and min(left,top)>=-0.3 and max(right,bottom)<=100.3,(width,title,box)
        for name,value in expected.items():
            field=pins.locator(f'input[name="{name}"]')
            assert value is not None
            field.fill(value)
        if q['diagram']['id'] in ['mapping-diagram','volume-by-displacement']:
            # Switching layouts must move the existing inputs without losing answers.
            toggle=form.locator('.studio-answer-layout')
            toggle.press('Enter')
            expect(form.locator('.studio-pin-number')).to_have_count(len(expected))
            toggle.press('Enter')
            expect(form.locator('.studio-pin-number')).to_have_count(0)
        answers=form.evaluate('el=>Object.fromEntries(new FormData(el))')
        assert {k:answers[k] for k in expected}==expected,(width,title)
    assert not errors,errors
    page.close()
    print(width,'px ·',len(examples)-table_count,'native diagrams,',table_count,'tables,',cell_count,
          'cells, printed clues and submission names passed')


if __name__=='__main__':
    examples=fixtures()
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,examples)
        browser.close()
