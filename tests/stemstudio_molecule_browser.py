"""Offline teacher controls, actual student player and native PHP scoring."""
import json
import os
from pathlib import Path
import re
import subprocess

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
EDITOR = (ROOT/'javascript/stemstudio-molecule.js').read_text()
PLAYER = (ROOT/'assessment/libs/figuremolecule.js').read_text()
MODELS = json.loads((ROOT/'assessment/libs/figuremolecule.json').read_text())
CSS = re.sub(r'@import[^;]+;', '', (ROOT/'course/stemstudio.css').read_text())
HARNESS = """
    const nativeMount=FigureMolecule.mount;
    window.mounted=[];
    window.disposed=0;
    FigureMolecule.mount=(host,config,input)=>{
        mounted.push(structuredClone(config));
        const view=nativeMount(host,config,input);
        const release=view.destroy;
        view.destroy=()=>{++disposed;release();};
        return view;
    };
    window.scoreAnswers=(q,list)=>list.map(text=>moleculeCredit(q,text,models));
    window.configFor=q=>moleculeConfig(q,models);
    window.item=newMoleculeQuestion();
    window.changes=0;
    window.bubbled=0;
    const root=document.querySelector('#settings');
    root.oninput=root.onchange=()=>++bubbled;
    window.setup=()=>window.editor=moleculeEditor({root,item,models,change:()=>++changes});
    setup();
"""


def native(flag, item, answers=None):
    command = [os.environ.get('PHP_BIN', 'php'), 'tests/figuremolecule_question.php', '--'+flag]
    raw = subprocess.check_output(command, cwd=ROOT, timeout=30,
                                  input=json.dumps({'item': item, 'answers': answers}).encode())
    return json.loads(raw)


def compare_native(page, item, answers):
    public = page.evaluate('q=>configFor(q)', item)
    script = native('item', item)['js'][0]
    config = json.loads(re.search(r'window\.FigureMolecule\.start\((\{.*\})\);\}\);$', script).group(1))
    del config['id'], config['qn']
    assert config == public, (config, public)
    expected = native('score', item, answers)
    local = page.evaluate('([q,a])=>scoreAnswers(q,a)', [item, answers])
    assert len(expected) == len(local) == len(answers)
    for raw, native_score, trial in zip(answers, expected, local):
        assert abs(native_score-trial) < 1e-12, (item['molecule'], raw, native_score, trial)


def all_models(page):
    for model in MODELS:
        q = page.evaluate('item')
        q.update(molecule=model['name'], showLonePairs=True)
        q['criteria'][-1].update(tolerance=.1)
        assert q['criteria'][-1]['check'] == 'angle'
        answers = ['', '-,-,-,-,-,-', '4,3,1,1,2,107', '3,3,0,1,2,109.5', '-,-,0,-,-,-',
                   '1,1,0,1,1,180', '1,1,0,1,2,1e2', '1,1,0,1,-,-', ' 1 , 1 , 0 , - , 1 , 0.0 ']
        for i, j, a in model['pairs']:
            answers += [f'-,-,-,{j},{i},{a}', f'-,-,-,{i},{j},{a-.1:.3f}', f'-,-,-,{i},{j},{a-.101:.3f}']
        compare_native(page, q, answers)
        targets = sorted({p[2] for p in model['pairs']})
        if len(targets) > 1:
            q.update(criteria=[{'check': 'pair', 'target': targets[1], 'weight': 99},
                               {'check': 'lone', 'weight': 1}])
            responses = [f'-,-,0,{j},{i},-' for i, j, a in model['pairs']]
            compare_native(page, q, responses + ['-,-,0,1,-,-', '-,-,0,1,2,90', '-,-,0,1,1,-'])


def exercise(browser, width):
    context = browser.new_context(offline=True, service_workers='block', has_touch=True,
                                  viewport={'width': width, 'height': 710}, reduced_motion='reduce')
    page = context.new_page()
    page.set_default_timeout(5000)
    errors = []
    page.on('pageerror', lambda err: errors.append(str(err)))
    page.on('request', lambda req: errors.append(req.url))
    page.set_content('<!doctype html><meta charset="utf-8"><main class="stem-studio">'
                     '<section class="studio-panel"><article id="settings"></article></section></main>')
    page.add_style_tag(content=CSS)
    page.add_script_tag(content=PLAYER)
    page.evaluate('m=>window.models=m', MODELS)
    page.add_script_tag(content=EDITOR + '\n' + HARNESS, type='module')
    page.wait_for_function('()=>!!window.editor')
    assert not errors, errors
    panel = page.locator('.smm')
    modal = panel.locator('dialog[open]')
    result = modal.locator('.smm-results')
    raw = modal.locator(':scope > input[hidden]')

    def control(role, name, container=panel):
        return container.get_by_role(role, name=name, exact=True)

    def action(name, container=modal):
        return control('button', name, container)

    def select(name, container=panel):
        return control('combobox', name, container)

    def click(name):
        if width == 320:
            action(name).tap()
        else:
            action(name).press('Enter')

    def fits():
        bad = page.evaluate("""()=>{
            const nodes=[document.documentElement,...document.querySelectorAll(
                '.smm,.smm-dialog,.smm-rules,.smm-row,.smm-choices,.fmolecule')];
            return nodes.filter(n=>n.clientWidth && n.scrollWidth>n.clientWidth+1)
                .map(n=>[n.className,n.clientWidth,n.scrollWidth]);
        }""")
        assert not bad, (width, bad)
        assert not errors, errors

    model = select('Molecule')
    task = select('Bond angle task')
    trial = action('Try as student', panel)
    expect(model).to_have_value('NH3')
    # Some Playwright engines report a disabled option as enabled when
    # its parent select is enabled. Check the actual option and navigation.
    expect(task.locator('option[value=pair]')).to_have_js_property('disabled', True)
    task.press('End')
    expect(task).to_have_value('angle')
    expect(panel.locator('.smm-share').first).to_have_text('33.3%')
    guide = panel.locator('.smm-guide')
    expect(guide.locator('ul')).to_be_hidden()
    guide.locator('summary').press('Enter')
    expect(guide).to_contain_text('107° (106° to 108°)')
    expect(guide).to_contain_text('Trigonal pyramidal')
    guide.locator('summary').press('Space')
    assert panel.locator('input[type=radio]').first.bounding_box()['width'] <= 26
    assert panel.locator('.smm-pick').first.bounding_box()['height'] >= 44
    assert task.bounding_box()['width'] >= 177
    assert page.evaluate("Array.from(document.querySelectorAll('[aria-describedby]')).every(el=>"
                         "!!document.getElementById(el.getAttribute('aria-describedby')))")
    fits()
    if width == 320:
        all_models(page)
    # Invalid parent edits temporarily disable grading without changing any teacher criteria.
    page.evaluate("item.prompt='';editor.refresh()")
    expect(trial).to_be_disabled()
    page.evaluate("item.prompt='Investigate this model.';item.title='Private title';editor.refresh()")
    snapshot = page.evaluate('item')
    assert page.evaluate('changes') == 0
    trial.press('Enter')
    expect(modal).to_be_visible()
    expect(modal.locator('.fm-scene')).to_be_visible()
    expect(result).to_be_hidden()
    expect(raw).to_have_value('')
    assert page.evaluate('mounted.at(-1)') == page.evaluate('configFor(item)')
    assert 'Private title' not in modal.inner_text()
    fits()
    click('Check trial score')
    expect(result).to_contain_text('0 of 1 point')
    select('Molecular shape', modal).select_option('4')
    expect(result).to_contain_text('Response changed')
    click('Check trial score')
    expect(result).to_contain_text('0.333 of 1 point')
    select('Electron geometry', modal).select_option('3')
    select('Lone pairs on the central atom', modal).select_option('1')
    click('Select atom 2')
    click('Select atom 1')
    degrees = control('textbox', 'Angle in degrees', modal)
    # Invalid drafts are visible even when the player's serialized answer has not changed.
    degrees.fill('1e2')
    click('Check trial score')
    expect(result).to_contain_text('Correct the angle')
    expect(degrees).to_be_focused()
    degrees.fill('106.000')
    expect(raw).to_have_value('4,3,1,2,1,106.000')
    degrees.press('Enter')
    expect(result).to_contain_text('1 of 1 point (100%)')
    expect(result).to_contain_text('107°')
    assert result.locator('li').count() == 4
    modal.locator('.fm-stage').press('ArrowRight')
    expect(result).to_contain_text('100%')
    click('Reset view')
    expect(raw).to_have_value('4,3,1,2,1,106.000')
    degrees.fill('105.999')
    click('Check trial score')
    expect(result).to_contain_text('4 of 6 shares earned')
    click('Undo answer')
    expect(result).to_contain_text('Response changed')
    expect(raw).to_have_value('4,3,1,2,1,106.000')
    click('Clear answer')
    expect(raw).to_have_value('')
    click('Undo answer')
    click('Check trial score')
    expect(result).to_contain_text('100%')
    assert page.evaluate('item') == snapshot and page.evaluate('changes') == 0
    page.evaluate("item.points=7;item.prompt='A new instruction.';editor.refresh()")
    expect(result).to_contain_text('7 of 7 points')
    expect(modal.locator('.smm-prompt')).to_have_text('A new instruction.')
    fits()
    click('Back to settings')
    expect(trial).to_be_focused()
    expect(modal).to_have_count(0)
    assert page.evaluate('disposed') == 1
    # A single test answer cannot trigger a dirty card or change approval.
    assert page.evaluate('bubbled===0 && changes===0')

    select('Molecular shape weight').select_option('3')
    select('Angle tolerance').select_option('0.5')
    control('checkbox', 'Show lone pairs').press('Space')
    control('radio', 'All or nothing').check()
    expect(select('Molecular shape weight')).to_have_count(0)
    assert page.evaluate('item.criteria[0].weight===3 && item.showLonePairs && !item.partial')
    trial.tap()
    assert len(page.evaluate('mounted.at(-1).model.lone')) == 1
    expect(raw).to_have_value('')
    expect(result).to_be_hidden()
    select('Molecular shape', modal).select_option('4')
    click('Check trial score')
    expect(result).to_contain_text('0 of 7 points')
    expect(result).to_contain_text('Full credit requires every answer')
    page.keyboard.press('Escape')
    expect(trial).to_be_focused()
    compare_native(page, page.evaluate('item'), ['4,-,-,-,-,-', '4,3,1,1,2,107.5', '4,3,1,2,1,107.501'])
    control('radio', 'Partial credit').check()
    expect(select('Molecular shape weight')).to_have_value('3')
    model.select_option('PCl5')
    expect(guide).to_contain_text('180° (179.5° to 180°)')
    task.select_option('pair')
    select('Requested angle').select_option('120')
    expect(select('Angle tolerance')).to_have_count(0)
    expect(select('Atom pair weight')).to_have_value('2')
    before = page.evaluate('[item,changes]')
    model.select_option('SF6')
    expect(modal).to_contain_text('no 120° angle')
    fits()
    page.keyboard.press('Escape')
    expect(model).to_be_focused()
    expect(model).to_have_value('PCl5')
    model.select_option('NH3')
    click('Cancel')
    assert page.evaluate('[item,changes]') == before
    model.select_option('SF6')
    click('Find a 90° pair')
    assert page.evaluate('changes') == before[1] + 1
    expect(model).to_have_value('SF6')
    expect(select('Requested angle')).to_have_value('90')
    expect(guide).to_contain_text('12 valid pairs at 90°')
    trial.press('Enter')
    assert page.evaluate('mounted.at(-1).target') == 90
    assert page.evaluate("!('pairs' in mounted.at(-1).model)")
    expect(control('textbox', 'Angle in degrees', modal)).to_have_count(0)
    i,j,_ = next(p for m in MODELS if m['name']=='SF6' for p in m['pairs'] if p[2]==90)
    click(f'Select atom {j}')
    click(f'Select atom {i}')
    click('Check trial score')
    expect(result).to_contain_text('Atom pair · Correct')
    expect(result).to_contain_text('2 of 7 shares earned')
    fits()
    click('Done')
    expect(trial).to_be_focused()

    model.select_option('NH3')
    action('Enter a bond angle').press('Enter')
    expect(select('Angle tolerance')).to_have_value('0.5')
    expect(select('Bond angle weight')).to_have_value('2')
    for name in ['Molecular shape','Electron geometry','Lone pairs on the central atom']:
        control('checkbox', name).uncheck()
    last = page.evaluate('[item,changes]')
    task.select_option('none')
    expect(panel.locator('.smm-notice')).to_contain_text('at least one answer')
    expect(task).to_have_value('angle')
    assert page.evaluate('[item,changes]') == last
    control('checkbox','Molecular shape').check()
    expect(select('Molecular shape weight')).to_have_value('3')
    assert page.evaluate("item.points===7 && item.prompt==='A new instruction.' && item.title==='Private title'")
    assert page.evaluate('bubbled===0')

    trial.press('Enter')
    page.evaluate("item.molecule='H2O';editor.refresh()")
    expect(modal).to_have_count(0)
    trial.press('Enter')
    page.evaluate('editor.destroy();editor.destroy()')
    expect(panel).to_have_count(0)
    assert page.evaluate('disposed===mounted.length')
    page.evaluate('setup();editor.refresh()')
    expect(model).to_have_value('H2O')
    fits()
    context.close()
    print(width, 'px teacher controls, scoring, cancellation, mounted student player and PHP agreement passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        engine = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(engine, size)
        engine.close()
