"""Offline checks of the real PHP-filtered flower and cell on one page."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright

EXAMPLE = Path(__file__).with_name('flower3d_question.php')
MULTIPLE = ('Choose 2 parts or type their numbers separated by commas. Select a part again to remove it. '
            'For full marks, choose all the correct parts. Any incorrect choice gives zero for the whole answer.')
SINGLE = 'Select one part or type its number in the answer box.'


def mount(page, flower, cell=None, *, reverse=False, prefill=None, initial_lock=None):
    page.goto('about:blank')
    cases = [flower, cell] if cell else [flower]
    page.set_content(''.join(c['html'] for c in cases))
    assert page.locator('[id^="flower3d_"] li').count() == 10
    if prefill is not None:
        # A restored value starts unfocused. Typing here schedules a change
        # event on blur, including when disabling the field before mounting.
        page.locator('#qn0').evaluate('(el,value)=>el.value=value',prefill)
    if initial_lock:
        page.locator('#qn0').evaluate("(el,flag)=>flag==='absent'?el.remove():el[flag]=true", initial_lock)
    if reverse:
        cases.reverse()
    # Assessment navigation can send the initialization scripts twice. There
    # must be only one renderer and one answer event per interaction.
    page.evaluate("""scripts => {
        window.initstack = [];
        window.events = [];
        // Read the two ends of the rendered leader line. The hit tests
        // below use actual pointer events, independent of model internals.
        const ctx = CanvasRenderingContext2D.prototype;
        const {moveTo,fillText} = ctx;
        ctx.moveTo = function(x,y) {
            this.leader = [x,y];
            return moveTo.apply(this,arguments);
        };
        ctx.fillText = function(number,x,y) {
            if (String(number)==='10') this.canvas.tenth={pin:[x,y],mesh:this.leader};
            return fillText.apply(this,arguments);
        };
        for (const type of ['input', 'change']) {
            document.addEventListener(type, e => events.push([type,e.target.id,e.target.value]));
        }
        for (let i=0; i<2; i++) {
            scripts.forEach(s => window.eval(s));
            while (initstack.length) initstack.shift()();
        }
    }""", [script for case in cases for script in case['js']])
    page.wait_for_function("Array.from(document.querySelectorAll('canvas')).every(c => c.width > 100)")
    assert page.locator('canvas').count() == len(cases)
    assert page.locator('#plantcell-style').count() == 1
    assert page.evaluate("""() => {
        const ids = [...document.querySelectorAll('[id]')].map(el => el.id);
        return ids.length === new Set(ids).size && document.documentElement.scrollWidth <= innerWidth;
    }""")
    assert page.evaluate('events') == []


def check_both(page, cases, reverse):
    mount(page, cases['many'], cases['cell'], reverse=reverse)
    flower = page.locator('div[id^="flower3d_"][data-ready]')
    cell = page.locator('div[id^="plantcell_"][data-ready]')
    flower_box = page.get_by_role('textbox', name='Question 1', exact=True)
    cell_box = page.get_by_role('textbox', name='Question 2', exact=True)
    selected = flower.locator('.fl-plant-parts [aria-pressed=true]')
    cell_selected = cell.locator('.fl-plant-parts [aria-pressed=true]')
    for host, box, name, count in ((flower, flower_box, 'Flower parts', 10), (cell, cell_box, 'Cell parts', 7)):
        prefix = host.get_attribute('id')
        assert box.get_attribute('aria-describedby') == f'{prefix}-directions {prefix}-format'
        expect(box).to_have_accessible_description(MULTIPLE)
        choices = host.get_by_role('group', name=name, exact=True).get_by_role('button')
        assert choices.count() == count
        for index, label in enumerate(choices.evaluate_all("els => els.map(el => el.getAttribute('aria-label'))")):
            assert label.startswith(f'Part {index+1}, ') and len(label) > 16
        assert host.locator('canvas').evaluate("""c => {
            const pixels=c.getContext('2d').getImageData(0,0,c.width,c.height).data;
            return pixels.some((v,i)=> i%4===0 && Math.abs(v-pixels[i+1]) > 20);
        }""")
    assert flower_box.input_value() == '10, 2' and cell_box.input_value() == '3, 2'
    assert selected.all_text_contents() == ['Part 2', 'Part 10']
    assert cell_selected.all_text_contents() == ['Part 2', 'Part 3']
    assert 'stalk' not in flower.inner_html().lower()
    assert 'chloroplast' not in cell.inner_html().lower()
    assert cell.get_by_role('group', name='Flower view').count() == 0

    # Interior inspection opens the cutaway temporarily. Escape restores the
    # teacher's prior view and keyboard focus, leaving both answers untouched.
    cut = flower.get_by_role('button', name='Cutaway', exact=True)
    spread = flower.get_by_role('button', name='Spread parts', exact=True)
    assert cut.get_attribute('aria-pressed') == 'true' and spread.get_attribute('aria-pressed') == 'false'
    cut.tap()
    spread.press('Space')
    assert flower.locator('.fl-plant-section-status').inner_text() == 'Whole flower · separated'
    jump = flower.get_by_role('combobox', name='Inspect without answering')
    jump.select_option('8')
    assert cut.get_attribute('aria-pressed') == 'true'
    assert 'Part 8' in flower.locator('.fl-plant-preview').inner_text()
    flower.get_by_role('button', name='Select Part 8', exact=True).press('Escape')
    assert jump.evaluate('el => el === document.activeElement')
    assert cut.get_attribute('aria-pressed') == 'false' and spread.get_attribute('aria-pressed') == 'true'
    canvas = flower.get_by_role('img', name='3D flower')
    for key in ('ArrowRight', '=', 'Shift+ArrowUp', 'Home'):
        canvas.press(key)
    assert cut.get_attribute('aria-pressed') == 'true' and spread.get_attribute('aria-pressed') == 'false'
    assert flower.locator('.fl-plant-level').inner_text() == '100%'
    assert page.evaluate('events') == []
    assert flower_box.input_value() == '10, 2' and cell_box.input_value() == '3, 2'
    def hit(location, touch):
        canvas.evaluate("""c => new Promise(resolve => requestAnimationFrame(() =>
            requestAnimationFrame(() => resolve())))""")
        x, y = canvas.evaluate('(c,key)=>c.tenth[key]', location)
        action = canvas.tap if touch else canvas.click
        action(position={'x': x, 'y': y})
    hit('mesh', True)
    assert flower_box.input_value() == '2'
    hit('pin', False)
    assert flower_box.input_value() == '2, 10'
    jump.select_option('10')
    assert flower.locator('.fl-plant-level').inner_text() == '200%'
    hit('mesh', False)
    assert flower_box.input_value() == '2'
    hit('mesh', True)
    assert flower_box.input_value() == '2, 10'
    assert cell_box.input_value() == '3, 2'
    assert page.evaluate('events') == [[kind, 'qn0', value]
                                      for value in ('2', '2, 10') * 2 for kind in ('input', 'change')]
    canvas.press('Home')
    page.evaluate('events=[]')
    jump.select_option('10')
    flower.get_by_role('button', name='Remove Part 10', exact=True).tap()
    assert flower_box.input_value() == '2'
    flower.get_by_role('button', name='Select Part 10', exact=True).press('Enter')
    assert flower_box.input_value() == '2, 10'
    assert page.evaluate('events') == [[kind, 'qn0', value]
                                      for value in ('2', '2, 10') for kind in ('input', 'change')]
    flower.get_by_role('button', name='Back to view').tap()
    flower.get_by_role('button', name='Part 1, Broad').press('ArrowLeft')
    last = flower.get_by_role('button', name='Part 10, Narrow')
    assert last.evaluate('el => el === document.activeElement')
    last.press('Space')
    assert flower_box.input_value() == '2'
    last.tap()
    assert selected.all_text_contents() == ['Part 2', 'Part 10']
    assert cell_selected.all_text_contents() == ['Part 2', 'Part 3']
    cell.get_by_role('button', name='Part 2, Green').tap()
    assert cell_box.input_value() == '3' and flower_box.input_value() == '2, 10'
    cell_box.fill('10')
    assert cell_selected.count() == 0 and 'from 1 to 7' in cell.inner_text()
    expect(cell_box).to_have_accessible_description(
        MULTIPLE + ' Use different part numbers from 1 to 7, separated by commas.')
    expect(flower_box).to_have_accessible_description(MULTIPLE)
    for invalid in ('010', '1e1', '10,10', '10,11', '10,,', ',10', '10' + ' ' * 511, '2,'+'\u2009'*170+'10',
                    '2\u00a010', '1\u200b0,2', '2,\u202f,10', '2，10', '2;10', '2,\u20092'):
        flower_box.fill(invalid)
        assert selected.count() == 0 and 'from 1 to 10' in flower.inner_text()
    # One trailing comma starts the next choice: show the earlier part for
    # editing only, keep the typed text, and leave native grading to reject it.
    flower_box.fill('10,')
    assert selected.all_text_contents() == ['Part 10']
    assert 'Incomplete list' in flower.locator('.fl-plant-info').inner_text()
    assert flower_box.input_value() == '10,'
    for space in ('\u00a0', '\u2009', '\u202f', '\u200b', '\ufeff', '\u3000'):
        pasted = '2'+space+','+space+'10'
        flower_box.fill(pasted)
        assert selected.all_text_contents() == ['Part 2', 'Part 10']
        assert flower_box.input_value() == pasted and 'from 1 to 10' not in flower.inner_text()
    flower_box.fill(' 10 , 1 ')
    assert selected.all_text_contents() == ['Part 1', 'Part 10']
    assert 'from 1 to 10' not in flower.inner_text()
    assert cell_box.input_value() == '10' and 'from 1 to 7' in cell.inner_text()
    flower_box.press('Tab')
    page.evaluate('events=[]')
    for flag in ('readOnly', 'disabled'):
        flower_box.evaluate('(el,flag)=>el[flag]=true', flag)
        assert last.get_attribute('aria-disabled') == 'true'
        assert 'Answer locked · Parts 1, 10' in flower.locator('.fl-plant-info').inner_text()
        last.tap(force=True)
        last.press('Enter')
        hit('mesh', True)
        jump.select_option('10')
        assert flower.locator('.fl-plant-choose').is_hidden()
        assert 'Part 10' in flower.locator('.fl-plant-preview').inner_text()
        assert selected.all_text_contents() == ['Part 1', 'Part 10']
        assert flower_box.input_value() == ' 10 , 1 '
        assert page.evaluate('events') == []
        flower_box.evaluate('(el,flag)=>el[flag]=false', flag)
        assert last.is_enabled() and flower.locator('.fl-plant-choose').is_visible()
        flower.get_by_role('button', name='Back to view').tap()


def check_remount(page, case):
    # Reuse the actual anonymous native configuration for a second viewer.
    # No listener from the first mount may keep it alive or update it later.
    config = json.loads(case['js'][0].rsplit('plantcellStart(', 1)[1].rsplit(');});', 1)[0])
    assert page.evaluate("""async cfg=>{
        const host=document.createElement('div');
        host.id='lock-test';
        const directions=document.createElement('p');
        directions.className='studio-specimen-flower3d-2';
        const box=document.createElement('input');
        box.setAttribute('aria-describedby','before');
        box.value='2, 10';
        document.body.append(directions,host,box);
        const model=window.plantcellStart(cfg,host,box);
        if (directions.id!=='lock-test-directions' ||
            box.getAttribute('aria-describedby')!=='before lock-test-directions lock-test-format') return false;
        const button=host.querySelector('.fl-plant-parts button');
        // Lock and attempt an edit before the observer fires.
        box.disabled=true;
        button.click();
        await Promise.resolve();
        if (box.value!=='2, 10' || button.getAttribute('aria-disabled')!=='true' ||
            button.getAttribute('aria-pressed')!=='false') return false;
        box.setAttribute('aria-describedby',box.getAttribute('aria-describedby')+' after');
        let stray=0;
        model.restore=model.setReadOnly=()=>stray++;
        model.destroy();
        box.disabled=false;
        box.dispatchEvent(new Event('input'));
        box.dispatchEvent(new Event('change'));
        await Promise.resolve();
        if (stray || host.hasChildNodes() || directions.id ||
            box.getAttribute('aria-describedby')!=='before after') return false;
        directions.id='before';
        const next=window.plantcellStart(cfg,host,box);
        model.destroy();
        if (!host.dataset.ready || !box.getAttribute('aria-describedby').includes('lock-test-format')) return false;
        const current=host.querySelector('.fl-plant-parts button');
        current.click();
        const ok=box.value==='1, 2, 10' && current.getAttribute('aria-disabled')===null;
        const undo=host.querySelector('[aria-label="Undo answer"]');
        next.reset();
        current.click();
        undo.click();
        if (box.value!=='') return false;
        current.click();
        box.value='3';
        undo.click();
        if (box.value!=='3' || undo.getAttribute('aria-disabled')!=='true') return false;
        next.destroy();
        if (directions.id!=='before' || box.getAttribute('aria-describedby')!=='before after') return false;
        directions.remove();
        box.remove();
        host.remove();
        return ok;
    }""", config)


def check_modes(page, cases):
    selected = page.locator('.fl-plant-parts [aria-pressed=true]')
    box = page.locator('#qn0')
    # A newer empty autosave deliberately clears the prior answer.
    mount(page, cases['many'], prefill='')
    assert box.input_value() == '' and selected.count() == 0
    # Locked reviews may omit the input or contain a newer blank autosave.
    for lock in ('absent', 'disabled', 'readOnly'):
        mount(page, cases['many'], initial_lock=lock, prefill=None if lock=='absent' else '')
        assert page.locator('.fl-plant-parts [aria-disabled=true]').count() == 10
        assert 'Answer locked' in page.locator('.fl-plant-info').inner_text()
        page.locator('.fl-plant-parts button').first.press('Space')
        assert selected.all_text_contents() == (['Part 2', 'Part 10'] if lock=='absent' else [])
        assert page.evaluate('events') == []
    check_remount(page, cases['many'])
    mount(page, cases['one'])
    expect(box).to_have_accessible_description(SINGLE)
    page.get_by_role('button', name='Part 10, Narrow').tap()
    assert box.input_value() == '10' and selected.all_text_contents() == ['Part 10']
    page.get_by_role('button', name='Part 1, Broad').press('Enter')
    assert box.input_value() == '1' and selected.all_text_contents() == ['Part 1']
    box.fill('10,1')
    expect(box).to_have_accessible_description(SINGLE + ' Use one part number from 1 to 10.')
    assert selected.count() == 0 and 'Use one part number from 1 to 10' in page.locator('body').inner_text()
    box.fill('10')
    assert selected.all_text_contents() == ['Part 10']
    mount(page, cases['explore'])
    page.get_by_role('button', name='Flower stalk', exact=True).tap()
    assert 'water and sugars' in page.locator('.fl-plant-info').inner_text()
    page.get_by_role('combobox', name='Inspect a part').select_option(label='Ovule')
    assert 'fertilization' in page.locator('.fl-plant-info').inner_text()
    page.get_by_role('button', name='Back to view').press('Enter')
    assert 'water and sugars' in page.locator('.fl-plant-info').inner_text()
    assert box.input_value() == '' and page.evaluate('events') == []


def run():
    cases = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(EXAMPLE), '--browser']))
    with sync_playwright() as p:
        name = os.getenv('BROWSER', 'chromium')
        browser = getattr(p, name).launch()
        for width, scheme in ((320, 'dark'), (1180, 'light')):
            page = browser.new_page(viewport={'width': width, 'height': 850}, has_touch=True, color_scheme=scheme)
            page.set_default_timeout(5000)
            errors = []
            page.on('pageerror', lambda error: errors.append(str(error)))
            check_both(page, cases, reverse=width == 320)
            check_modes(page, cases)
            assert not errors, errors
            page.close()
            print('Native flower and cell checks passed on', name, 'at', width, 'px')
        browser.close()


if __name__ == '__main__':
    run()
