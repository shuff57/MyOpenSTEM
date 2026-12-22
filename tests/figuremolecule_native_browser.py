"""Offline molecular-geometry checks against the native question and grading engine."""
import json
import math
import os
from pathlib import Path
import re
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright


FIXTURE = Path(__file__).with_name('figuremolecule_question.php')
MODELS = ('BeCl2', 'BF3', 'CH4', 'NH3', 'H2O', 'PCl5', 'SF6', 'XeF4', 'SF4')
ITEM = dict(type='figuremolecule', title='Molecular geometry', molecule='NH3', points=1,
            prompt='Rotate the molecule and answer each question.', showLonePairs=True, partial=True,
            criteria=[dict(check='shape', weight=2), dict(check='geometry', weight=1),
                      dict(check='lone', weight=1), dict(check='angle', weight=2, tolerance=1)])
PAIR = dict(ITEM, molecule='PCl5', showLonePairs=False, criteria=[dict(check='pair', target=120, weight=1)])


def native(item=ITEM, saved='', command='--item', answers=None):
    body = dict(item=item, saved=saved) if answers is None else dict(item=item, answers=answers)
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(FIXTURE), command],
                                   input=json.dumps(body).encode()))


def config(case):
    match = re.search(r'window\.FigureMolecule\.start\((\{.*\})\);\}\);$', case['js'][0])
    spec = json.loads(match[1])
    assert set(spec) == {'id', 'qn', 'checks', 'model'} | ({'target'} if 'pair' in spec['checks'] else set())
    assert set(spec['model']) == {'name', 'open', 'atoms', 'lone'}
    return spec


def action(board, label):
    return board.get_by_role('button', name=label, exact=True)


def field(board, label):
    return board.get_by_label(label, exact=True)


def atom(board, index):
    return action(board, f'Select atom {index}')


def fit(page, board):
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert board.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert board.evaluate("""el=>[...el.querySelectorAll('button,select,input')].every(n=>{
        const box=n.getBoundingClientRect(), parent=el.getBoundingClientRect();
        return !box.width || box.left>=parent.left-1 && box.right<=parent.right+1;
    })""")


def boot(page, case, disabled=False):
    page.goto('about:blank')
    # A real fieldset tests the same disabled path used during submission.
    page.set_content('<!doctype html><form><fieldset id="hold" style="min-width:0" ' +
                     ('disabled' if disabled else '') + '>' + case['html'] + '</fieldset></form>')
    page.evaluate("""([scripts,spec])=>{
        window.changes=[];
        window.spec=spec;
        window.initstack=[];
        for(const t of ['input','change']) document.addEventListener(t,e=>{
            if (e.target.name==='qn0') changes.push([e.type,e.target.value]);
        });
        for (let i=0;i<2;i++) {
            scripts.forEach(src=>window.eval(src));
            while (initstack.length) initstack.shift()();
        }
        window.player=FigureMolecule.start(spec);
    }""", [case['js'], config(case)])
    box, board = page.locator('#qn0'), page.locator('.fmolecule')
    expect(board).to_have_count(1)
    assert not page.evaluate('changes')
    fit(page, board)
    assert box.get_attribute('name') == 'qn0'
    assert box.evaluate("el => el.form===document.querySelector('form')")
    return box, board


def parse_cases(page):
    values = ['', ' ', '\v\t\r\n ', '-,-,-,-,-,-', '4,3,1,1,2,107', '4,3,0,1,2,0.000',
              ' 4 \t, 3 , 0 , 1 , 2 , 180.000 \r', '9,5,4,-,3,0', '1,1,0,1,-,-',
              '-,-,-,-,-,170', '-,-,-,3,2,-', '1,1,0,-,-,-', '4,3,1,1,1,107',
              '4,3,1,1,4,107', '0,1,0,-,-,-', '1,0,0,-,-,-', '1,1,5,-,-,-', '10,1,0,-,-,-',
              '-,-,-,-,-', '-,-,-,-,-,-,-', '4,3,1,1,2,1 07', '4,3,1,1,2,1\n07', ' 4,3,1,1,2,107\u00a0',
              '-,-,-,1,2,-', '-,-,-,2,-,-', '-,-,-,-,4,-', '-,-,-,1,6,-', '-,-,-,0,1,-',
              '-,-,-,1,1,-', '-,-,-,01,2,-', ' ' * 128, ' ' * 129]
    values += ['4,3,0,1,2,' + s for s in (
        '0', '0.1', '9.5', '179.985', '180', '180.001', '181', '179.9999', '+10', '-0', '.1',
        '11.', '015', '01.00', '1e2', '١٧٩', '104°', '87\x00', '', '0.3.1')]
    for item in [ITEM, PAIR, dict(ITEM, criteria=[dict(check='lone', weight=2)])]:
        spec = config(native(item))
        expected = native(item, command='--parse', answers=values)
        got = page.evaluate('([a,s])=>a.map(v=>FigureMolecule.parse(v,s))', [values, spec])
        assert got == expected, [(v, a, b) for v, a, b in zip(values, got, expected) if a != b]
        assert page.evaluate('s=>[null,undefined,0,false,[],{}].every(x=>FigureMolecule.parse(x,s)===null)', spec)


def scene_point(board, index):
    sphere = board.locator(f'.fm-scene [data-atom="{index}"] circle[fill^="url"]')
    sphere.scroll_into_view_if_needed()
    box = sphere.bounding_box()
    return box['x'] + box['width'] / 2, box['y'] + box['height'] / 2


def motion(page, board, box):
    stage = board.locator('.fm-stage')
    scene = stage.locator('svg')
    before = scene.inner_html()
    stage.press('ArrowRight')
    assert before != scene.inner_html()
    stage.press('Home')
    assert before == scene.inner_html()
    x, y = scene_point(board, 1)
    page.mouse.move(x, y)
    page.mouse.down()
    # A second touch to zoom cancels an imminent tap on the first atom.
    stage.dispatch_event('pointerdown', dict(pointerId=9999, pointerType='touch',
                                             isPrimary=False, bubbles=True, button=0))
    page.mouse.up()
    expect(box).to_have_value('')
    assert not page.evaluate('changes')
    page.mouse.down()
    page.mouse.move(x + 52, y + 18, steps=6)
    page.mouse.up()
    assert before != scene.inner_html()
    action(board, 'Reset view').press('Enter')
    # A drag returning to its starting point must never register as a selection.
    x, y = scene_point(board, 2)
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(x + 29, y - 13, steps=3)
    page.mouse.move(x, y, steps=3)
    page.mouse.up()
    assert not page.evaluate('changes')
    expect(box).to_have_value('')


def interact(page):
    box, board = boot(page, native())
    expect(box).not_to_be_visible()
    expect(box).to_be_enabled()
    assert page.evaluate("new FormData(document.querySelector('form')).get('qn0')") == ''
    guide = board.locator('summary')
    guide.press('Enter')
    expect(box).to_be_visible()
    expect(box).to_have_accessible_name('Question 1 Molecule response')
    guide.press('Enter')
    expect(box).not_to_be_visible()
    board.scroll_into_view_if_needed()
    motion(page, board, box)
    action(board, 'Best view').press('Enter')
    expect(board.locator('.fm-lone')).to_have_count(1)
    page.touchscreen.tap(*scene_point(board, 1))
    expect(box).to_have_value('-,-,-,1,-,-')
    action(board, 'Undo answer').press('Enter')
    expect(box).to_have_value('')
    expect(action(board, 'Redo answer')).to_be_focused()
    action(board, 'Redo answer').press('Enter')
    expect(action(board, 'Undo answer')).to_be_focused()
    expect(box).to_have_value('-,-,-,1,-,-')
    atom(board, 2).press('Enter')
    expect(box).to_have_value('-,-,-,1,2,-')
    atom(board, 3).tap()
    expect(box).to_have_value('-,-,-,1,2,-')
    expect(board).to_contain_text('Remove one')
    atom(board, 1).tap()
    expect(box).to_have_value('-,-,-,-,2,-')
    board.locator('.fm-stage').press('1')
    field(board, 'Molecular shape').select_option('4')
    field(board, 'Electron geometry').select_option('3')
    field(board, 'Lone pairs on the central atom').select_option('0')
    expect(box).to_have_value('4,3,0,1,2,-')
    field(board, 'Lone pairs on the central atom').select_option('1')
    angle = field(board, 'Angle in degrees')
    angle.press_sequentially('107.000')
    answer = '4,3,1,1,2,107.000'
    expect(box).to_have_value(answer)
    expect(board.locator('.fm-error')).not_to_be_visible()
    assert '107°' not in board.inner_text()
    assert page.evaluate("new FormData(document.querySelector('form')).get('qn0')") == answer
    events = page.evaluate('changes')
    assert all(k == ('change' if i % 2 else 'input') for i, (k, _) in enumerate(events))
    assert len(events) % 2 == 0 and events[-2:] == [['input', answer], ['change', answer]]
    action(board, 'Undo answer').press('Enter')
    expect(box).to_have_value('4,3,1,1,2,-')
    action(board, 'Redo answer').press('Enter')
    expect(box).to_have_value(answer)
    for value in ['181', '108.', '09', '1 07', '1e2', '105.0001']:
        angle.fill(value)
        expect(box).to_have_value('4,3,1,1,2,-')
        expect(angle).to_have_value(value)
        expect(angle).to_have_attribute('aria-invalid', 'true')
        expect(board.locator('.fm-error')).to_contain_text('not saved')
    angle.fill('108')
    expect(box).to_have_value('4,3,1,1,2,108')
    partial = page.evaluate("new FormData(document.querySelector('form')).get('qn0')")
    angle.fill('108.001')
    assert native(command='--score', answers=[answer, partial, box.input_value(), '4,3,1,1,-,107', '']) == [1, 1, 2/3, 2/3, 0]
    action(board, 'Clear answer').tap()
    expect(box).to_have_value('')
    expect(angle).to_have_value('')
    expect(board.locator('.fm-atom[aria-pressed=true]')).to_have_count(0)
    action(board, 'Undo answer').tap()
    expect(box).to_have_value('4,3,1,1,2,108.001')
    box.evaluate("""el=>{
        el.value='';
        for (const t of ['input','change','stemstudio:trialreset']) el.dispatchEvent(new Event(t,{bubbles:true}));
    }""")
    expect(angle).to_have_value('')
    expect(action(board, 'Undo answer')).to_be_disabled()
    expect(action(board, 'Redo answer')).to_be_disabled()


def restore(page):
    saved = '4,3,0,-,2,107.000'
    box, board = boot(page, native(saved=saved))
    expect(box).to_have_value(saved)
    expect(box).not_to_be_visible()
    expect(field(board, 'Angle in degrees')).to_have_value('107.000')
    expect(field(board, 'Lone pairs on the central atom')).to_have_value('0')
    expect(atom(board, 2)).to_have_attribute('aria-pressed', 'true')
    atom(board, 1).press('Enter')
    expect(box).to_have_value('4,3,0,1,2,107.000')
    box.evaluate('el=>el.form.reset()')
    expect(box).to_have_value(saved)
    expect(atom(board, 1)).to_have_attribute('aria-pressed', 'false')
    guide = board.locator('summary')
    guide.press('Enter')
    expect(box).to_be_visible()
    box.fill('4, 3, 1, 1, 3, 107')
    expect(atom(board, 3)).to_have_attribute('aria-pressed', 'true')
    expect(field(board, 'Lone pairs on the central atom')).to_have_value('1')
    expect(action(board, 'Undo answer')).to_be_disabled()
    guide.press('Enter')
    expect(box).not_to_be_visible()
    box.evaluate("""el=>{el.value='4,3,1,2,2,107'; el.dispatchEvent(new Event('input',{bubbles:true}));}""")
    expect(box).to_be_visible()
    expect(board.locator('.fm-error')).to_contain_text('could not be read')
    expect(atom(board, 2)).to_be_disabled()
    action(board, 'Clear answer').tap()
    expect(box).to_have_value('')
    action(board, 'Undo answer').tap()
    expect(box).to_have_value('4,3,1,2,2,107')
    box.fill('4,3,1,3,2,107')
    expect(atom(board, 2)).to_be_enabled()
    assert page.evaluate("""()=>{
        const el=document.getElementById('qn0');
        const note=document.createElement('strong');
        note.textContent='Assessment feedback';
        el.parentNode.append(note);
        return el.form!==null;
    }""")
    guide.press('Enter')
    expect(box).not_to_be_visible()
    expect(page.get_by_text('Assessment feedback')).to_be_visible()
    page.evaluate('player.destroy()')
    expect(box).to_be_visible()
    expect(page.get_by_text('Assessment feedback')).to_be_visible()
    assert box.input_value() == '4,3,1,3,2,107'
    page.evaluate('window.player=FigureMolecule.start(spec)')
    expect(page.locator('.fmolecule')).to_have_count(1)
    expect(atom(page, 3)).to_have_attribute('aria-pressed', 'true')
    expect(page.get_by_text('Assessment feedback')).to_be_visible()
    # Recovery on a fresh reload with an unrecognizable answer is lossless.
    invalid = '4,3,1,2,2,107'
    box, board = boot(page, native(saved=invalid))
    expect(box).to_be_visible()
    expect(box).to_be_enabled()
    expect(box).to_have_value(invalid)
    expect(board.locator('summary')).to_have_attribute('aria-controls', 'qn0')
    assert board.locator('details').evaluate('el=>el.open')
    expect(board.locator('.fm-error')).to_contain_text('could not be read')
    assert page.evaluate("new FormData(document.querySelector('form')).get('qn0')") == invalid
    # A pre-existing message in the answer paragraph remains exposed.
    case = native(saved=saved)
    case['html'] = case['html'].replace('Molecule response <input', 'Review in progress. Molecule response <input')
    box, board = boot(page, case)
    expect(box).to_be_visible()
    expect(page.get_by_text('Review in progress. Molecule response')).to_be_visible()
    expect(box).to_have_value(saved)


def locks(page):
    saved = '4,3,1,1,2,107'
    box, board = boot(page, native(saved=saved), disabled=True)
    expect(box).not_to_be_visible()
    expect(box).to_be_disabled()
    expect(box).to_have_value(saved)
    board.locator('summary').press('Enter')
    expect(box).to_be_visible()
    expect(box).to_be_disabled()
    board.locator('summary').press('Enter')
    expect(box).not_to_be_visible()
    choice = atom(board, 2)
    expect(choice).to_be_disabled()
    page.locator('#hold').evaluate('el=>el.disabled=false')
    expect(choice).to_be_enabled()
    for method in ('readOnly', 'disabled', 'fieldset', 'question'):
        page.evaluate("""method=>{
            const el=document.getElementById('qn0');
            if (method==='fieldset') document.getElementById('hold').disabled=true;
            else if (method==='question') el.closest('.question').setAttribute('data-readonly-question','');
            else el[method]=true;
            document.querySelector('.fm-atom').click();
            player.reset();
        }""", method)
        expect(choice).to_be_disabled()
        expect(action(board, 'Clear answer')).to_be_disabled()
        page.touchscreen.tap(*scene_point(board, 2))
        board.locator('.fm-stage').press('1')
        expect(box).to_have_value(saved)
        assert page.evaluate('changes') == []
        page.evaluate("""()=>{
            const el=document.getElementById('qn0');
            el.readOnly=el.disabled=document.getElementById('hold').disabled=false;
            el.closest('.question').removeAttribute('data-readonly-question');
        }""")
        expect(choice).to_be_enabled()
    choice.tap()
    expect(box).to_have_value('4,3,1,1,-,107')
    page.evaluate('player.reset()')
    expect(box).to_have_value('')
    expect(action(board, 'Undo answer')).to_be_disabled()


def position(model, index):
    # A small camera adjustment clears overlaps between the larger
    # interactive targets. Atom coordinates still come from the renderer.
    opening = {'CH4': (182, 21), 'NH3': (0, 52), 'H2O': (69, 37),
               'PCl5': (235, 0), 'SF6': (325, 25), 'XeF4': (315, 25), 'SF4': (341, 56)}
    turn, tilt = map(math.radians, opening.get(model['name'], model['open']))
    x, y, z = model['atoms'][index]['pos']
    horizontal = x * math.cos(turn) + z * math.sin(turn)
    vertical = x * math.sin(turn) * math.sin(tilt) + y * math.cos(tilt) - z * math.cos(turn) * math.sin(tilt)
    return 194 + 99 * horizontal, 150 - 99 * vertical


def models(page):
    public = []
    for name in MODELS:
        case = native(dict(ITEM, molecule=name))
        model = config(case)['model']
        public.append(model)
        box, board = boot(page, case)
        scene = board.locator('.fm-scene')
        expect(scene.locator('[data-atom]')).to_have_count(len(model['atoms'])-1)
        expect(board.locator('.fm-atom')).to_have_count(len(model['atoms'])-1)
        assert scene.locator('.fm-lone').count() == len(model['lone']), name
        assert scene.locator('[data-badge]').count() == len(model['atoms'])-1, name
        assert 'overlap' not in board.inner_text().lower(), name
        for i in range(1, len(model['atoms'])):
            ball = scene.locator(f'[data-atom="{i}"] circle[fill^="url"]')
            x, y = ball.evaluate("el=>[el.cx.baseVal.value,el.cy.baseVal.value]")
            assert math.dist((x, y), position(model, i)) < 0.001
        action(board, 'Best view').press('Enter')
        assert scene.locator('.fm-lone').count() == len(model['lone']), name
        assert scene.locator('[data-badge]').count() == len(model['atoms']) - 1, name
        for i in range(1, len(model['atoms'])):
            x, y = scene_point(board, i)
            page.touchscreen.tap(x, y)
            expect(atom(board, i)).to_have_attribute('aria-pressed', 'true')
            expect(box).to_have_value(f'-,-,-,{i},-,-')
            page.mouse.click(x, y)
            expect(box).to_have_value('')
        assert '°' not in board.inner_text()
        if name in ('CH4', 'SF6'):
            field(board, 'Lone pairs on the central atom').select_option('0')
            expect(box).to_have_value('-,-,0,-,-,-')
            assert native(dict(ITEM, molecule=name), command='--score', answers=[box.input_value()]) == [1/6]
    return public


def together(page, public):
    box, board = boot(page, native(PAIR))
    assert '120°' in board.inner_text()
    assert '90°' not in board.inner_text() and '180°' not in board.inner_text()
    assert not board.locator('input,select').count()
    atom(board, 2).press('Enter')
    atom(board, 1).tap()
    expect(box).to_have_value('-,-,-,2,1,-')
    assert native(PAIR, command='--score', answers=[box.input_value(), '-,-,-,1,4,-', '-,-,-,2,3,-']) == [1, 0, 1]
    page.evaluate("""model=>{
        const host=document.createElement('div');
        host.id='second';
        const i=document.createElement('input');
        i.id=i.name='qn1001'; i.hidden=true; i.value='-,-,-,4,-,90';
        window.second=FigureMolecule.mount(host,{model,checks:['angle']},i);
        document.body.append(host,i);
    }""", public[6])
    second = page.locator('#second')
    expect(atom(second, 4)).to_have_attribute('aria-pressed', 'true')
    expect(atom(second, 1)).to_be_enabled()
    atom(second, 1).tap()
    expect(page.locator('#qn1001')).to_have_value('-,-,-,4,1,90')
    expect(box).to_have_value('-,-,-,2,1,-')
    assert page.evaluate("""()=>{
        const ids=Array.from(document.querySelectorAll('[id]'),item=>item.id);
        return ids.length===new Set(ids).size;
    }""")
    page.evaluate('second.destroy()')
    expect(second.locator('.fmolecule')).to_have_count(0)
    expect(board).to_have_count(1)
    # A changed source field in a reused host must never revive a previous question.
    page.evaluate("""()=>{
        const old=document.getElementById('qn0');
        const fresh=old.cloneNode();
        fresh.value='-,-,-,4,5,-';
        fresh.hidden=false;
        old.replaceWith(fresh);
        window.player=FigureMolecule.start(spec);
    }""")
    expect(atom(board, 4)).to_have_attribute('aria-pressed', 'true')
    expect(atom(board, 5)).to_have_attribute('aria-pressed', 'true')
    expect(atom(board, 1)).to_have_attribute('aria-pressed', 'false')
    expect(box).to_have_value('-,-,-,4,5,-')
    # Shape-only questions allow visual inspection without writing atom slots.
    box, board = boot(page, native(dict(ITEM, criteria=[dict(check='shape', weight=1)], showLonePairs=False)))
    assert not board.locator('.fm-lone').count() and 'Purple dots' not in board.inner_text()
    atom(board, 1).press('Enter')
    expect(box).to_have_value('')
    assert not page.evaluate('changes')
    # Exploration is the only mode that shows a measurement. The coordinates
    # projected by rotating must never change the actual 3-D angle.
    for model in public:
        angles = page.evaluate("""model=>{
            const host=document.querySelector('#explore')||document.body.appendChild(document.createElement('div'));
            host.id='explore';
            const view=FigureMolecule.mount(host,{model,checks:[],explore:true});
            const atoms=host.querySelectorAll('.fm-atom');
            const reading=host.querySelector('.fm-selection .fm-readout');
            const results=[];
            for(let i=0;i<atoms.length;i++) for(let j=i+1;j<atoms.length;j++){
                atoms[i].click(); atoms[j].click();
                const before=reading.innerText;
                host.querySelector('.fm-tools button').click();
                results.push([i+1,j+1,before,reading.innerText]);
                view.reset();
            }
            return results;
        }""", model)
        for a, b, before, after in angles:
            left, right = model['atoms'][a]['pos'], model['atoms'][b]['pos']
            dot = sum(x * y for x, y in zip(left, right))
            expected = round(math.degrees(math.acos(min(1, max(-1, dot)))), 1)
            assert before == after and before.endswith(f'{expected:g}°'), (model['name'], a, b, before)
        fit(page, page.locator('#explore .fmolecule'))
        expect(box).to_have_value('')
    assert not page.evaluate('changes')


def check():
    with sync_playwright() as api:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(api, engine).launch()
        context = browser.new_context(has_touch=True, offline=True, service_workers='block')
        errors, calls = [], []
        context.on('request', lambda r: calls.append(r.url[:60]) if r.url.startswith(('https:', 'http:')) else None)
        page = context.new_page()
        page.set_default_timeout(5500)
        page.on('pageerror', lambda error: errors.append(str(error)))
        for width in (320, 1180):
            page.set_viewport_size({'width': width, 'height': 840})
            interact(page)
            if width == 320:
                parse_cases(page)
            restore(page)
            locks(page)
            together(page, models(page))
            assert not errors and not calls, (errors, calls)
            print(engine, width, 'nine native models, response restoration, locking, scoring and exploration passed')
        browser.close()


if __name__ == '__main__':
    check()
