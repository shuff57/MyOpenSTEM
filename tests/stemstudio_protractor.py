"""Exercise the inline teacher module, actual instrument and native scoring offline."""
import base64
import json
import os
from pathlib import Path
import subprocess

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
EDITOR = (ROOT/'javascript/stemstudio-protractor.js').read_text()
IMAGE = 'data:image/png;base64,' + base64.b64encode((ROOT/'img/studio/angles.png').read_bytes()).decode()
HARNESS = """
    const node = (tag,text,parent) => {
        const el = document.createElement(tag);
        if (text!=null) el.textContent=text;
        if (parent) parent.append(el);
        return el;
    };
    const button=(text,parent,fn)=>{
        const el=node('button',text,parent);
        el.type='button';
        el.addEventListener('click',fn);
        return el;
    };
    const field=(parent,label,value,fn,opt={})=>{
        const wrap=node('label',label,parent);
        const input=node(opt.choices?'select':opt.rows?'textarea':'input',null,wrap);
        if (opt.choices) {
            for (const [key,text] of Object.entries(opt.choices)) node('option',text,input).value=key;
        } else if (opt.rows) input.rows=opt.rows;
        else input.type=opt.type||'text';
        if (input.type==='checkbox') input.checked=!!value;
        else input.value=value;
        for (const k of ['min','max','step']) if (k in opt) input[k]=opt[k];
        if (fn) input.addEventListener('input',()=>fn(input.value));
        return input;
    };
    const nativeMount=FigureAngle.mount;
    window.mounted=[];
    window.unmounted=0;
    FigureAngle.mount=(root,config,box)=>{
        mounted.push(structuredClone(config));
        const view=nativeMount(root,config,box);
        const release=view.destroy;
        view.destroy=()=>{unmounted++;release.call(view)};
        return view;
    };
    window.credit=angleCredit;
    window.openEditor=(measurement=false)=>{
        window.item=newAngleQuestion();
        if (measurement) {
            item.angle.mode='measure';
            item.targetImage={id:'angles',alt:'Two rays meet near the corner.'};
            item.prompt='Measure the angle shown.';
            item.target=67;
            item.tolerance=1;
        }
        const card=document.querySelector('main');
        card.replaceChildren();
        window.promptInput=field(card,'Prompt',item.prompt,value=>item.prompt=value);
        window.pointsInput=field(card,'Points',item.points,value=>item.points=Number(value),{type:'number'});
        window.saved=0;
        window.pendingFlags=[];
        window.bubbled=0;
        card.oninput=card.onchange=()=>bubbled++;
        window.options={item,card,node,button,field,changed:()=>saved++,
            promptInput,pointsInput,pendingChanged:value=>pendingFlags.push(value)};
        if (measurement) options.imageUrl=id=>id==='angles'?imageData:'';
        else options.drawOnly=true;
        window.view=angleEditor(options);
    };
"""
SCORER = r"""
$allowedmacros=[];
require 'assessment/libs/figureangle.php';
[$item,$responses]=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
$step=$item['angle']['step'];
$scores=[];
foreach ($responses as $answer) {
    $scores[]=figureanglecredit($answer,$item['target'],$step,$item['tolerance'],
        $item['near']['tolerance']??0,$item['near']['percent']??0);
}
echo json_encode($scores,JSON_THROW_ON_ERROR);
"""


def compare_native(page):
    responses = [str(i) for i in range(181)] + [f' {i} ° ' for i in range(181)]
    responses += ['0.0', '-0', '180°°', '', ' ', '06', '180.0', '60 or 60', '181', '60º', '6 0', '８０',
                  '60\0', '60\u2028°\u00a0', '\uFEFF67°', '67°\u0085', '60°\u200b', '1e2']
    item = page.evaluate('item')
    expected = json.loads(subprocess.check_output([os.getenv('PHP_BIN', 'php'), '-r', SCORER], cwd=ROOT,
                                                  input=json.dumps([item, responses]), text=True))
    assert page.evaluate('answers=>answers.map(text=>credit(item,text))', responses) == expected
    assert page.evaluate('''answers=>answers.every(text=>{
        const n=FigureAngle.parse(text,item.angle.step);
        return n===null ? credit(item,text)===0 : credit(item,text)===credit(item,String(n));
    })''', responses)


def exercise(browser, width):
    mobile = width == 320
    page = browser.new_page(viewport={'width':width,'height':825},has_touch=mobile,service_workers='block')
    page.context.set_offline(True)
    page.set_default_timeout(4500)
    errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.set_content('<!doctype html><html><head><meta charset="utf-8"></head><body><main class="stem-studio"></main></body></html>')
    # Inline local stylesheet imports too. A blank document has no base URL.
    styles=(ROOT/'course/stemstudio.css').read_text()
    while styles.startswith('@import url(\''):
        rule,styles=styles.split('\n',1)
        path=rule.split("'")[1].split('?')[0]
        page.add_style_tag(path=str(ROOT/'course'/path))
    page.add_style_tag(content=styles)
    page.add_script_tag(path=str(ROOT/'assessment/libs/figureangle.js'))
    page.evaluate('value=>window.imageData=value', IMAGE)
    page.add_script_tag(type='module',content=EDITOR+'\n'+HARNESS)
    page.wait_for_function('typeof openEditor==="function"')
    page.evaluate('openEditor()')
    def field(label):
        if label in ('Snap step in degrees','Baseline','Scale markings'):
            return page.get_by_role('combobox',name=label,exact=True)
        return page.get_by_label(label,exact=True)
    def button(label):
        return page.get_by_role('button',name=label,exact=True)
    def click(label):
        el=button(label)
        if mobile:
            el.tap()
        else:
            el.press('Enter')
    def fits():
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert page.evaluate("""Array.from(document.querySelectorAll('.ae-actions button,.ae-settings input:not([type=checkbox]),.ae-settings select'))
            .every(el=>el.offsetHeight===0 || el.getBoundingClientRect().height>=43.5)""")
    trial=field('Trial answer in degrees')
    score=page.locator('.ae-score')
    key=field('Correct angle in degrees')
    start=field('Starting angle in degrees')
    full=field('Full-credit tolerance in degrees')
    close=field('Near-credit tolerance in degrees')
    percent=field('Near credit percent')
    partial=field('Give partial credit for close answers')
    readout=field('Show angle reading')
    step=field('Snap step in degrees')
    prompt=field('Prompt')
    ray=button('Move blue ray')
    expect(ray).to_be_visible()
    expect(trial).to_have_value('')
    expect(close).to_be_hidden()
    assert page.evaluate('saved===0 && view.valid() && view.check() && !view.pending()')
    assert page.evaluate('mounted')==[{'angle':page.evaluate('item.angle')}]
    fits()
    if mobile:
        click('Go to trial')
        expect(page.locator('.studio-angle-trial')).to_be_focused()
        click('Back to settings')
        expect(page.locator('.ae-settings')).to_be_focused()
    else:
        expect(button('Go to trial')).to_have_count(0)

    # Trying answers does not save settings, invalidate approvals or update the key.
    ray.press('ArrowRight')
    expect(trial).to_have_value('31')
    click('Move ray up by 1°')
    expect(trial).to_have_value('32')
    click('Undo')
    expect(trial).to_have_value('31')
    click('Redo')
    expect(trial).to_have_value('32')
    click('Show correct angle')
    expect(trial).to_have_value('60')
    expect(score).to_contain_text('Full credit')
    click('Reset trial')
    expect(trial).to_have_value('')
    trial.fill(' 82 °')
    expect(score).to_contain_text('No credit')
    assert page.evaluate('saved===0 && bubbled===0 && item.target===60')
    click('Use trial as correct angle')
    expect(key).to_have_value('82')
    expect(prompt).to_have_value('Draw an 82° angle.')
    expect(score).to_contain_text('Full credit')
    assert page.evaluate('saved===1 && item.target===82 && mounted.length===1')
    trial.fill('25')
    click('Use trial as starting angle')
    expect(start).to_have_value('25')
    assert page.evaluate('saved===2 && item.angle.start===25 && mounted.length===2')
    click('Reset trial')
    ray.press('ArrowUp')
    expect(trial).to_have_value('26')

    # Incompatible settings must survive an unrelated card rerender, block
    # saving and preserve the previously valid model until repaired.
    step.select_option('5')
    expect(key).to_have_attribute('aria-invalid','true')
    assert page.evaluate('view.pending() && !view.valid() && !view.check() && !view.setTarget(85)')
    expect(key).to_be_focused()
    expect(button('Use trial as correct angle')).to_be_disabled()
    assert page.evaluate('saved===2 && item.angle.step===1 && item.target===82')
    page.evaluate("""()=>{
        window.oldPrompt=promptInput;
        window.oldPoints=pointsInput;
        promptInput=oldPrompt.cloneNode(true);
        pointsInput=oldPoints.cloneNode(true);
        promptInput.addEventListener('input',()=>item.prompt=promptInput.value);
        pointsInput.addEventListener('input',()=>item.points=Number(pointsInput.value));
        oldPrompt.replaceWith(promptInput);
        oldPoints.replaceWith(pointsInput);
        document.querySelector('main').append(view.root);
        view.bind(promptInput,pointsInput);
    }""")
    key.fill('80')
    expect(prompt).to_have_value('Draw an 80° angle.')
    assert page.evaluate("oldPrompt.value==='Draw an 82° angle.' && !view.pending() && saved===3 && item.angle.step===5")
    assert page.evaluate('pendingFlags')==[True,False]
    expect(trial).to_have_value('26')
    expect(score).to_contain_text('5° steps')
    assert page.evaluate("!view.setTarget(71) && !view.setTarget('70') && view.setTarget(70)")
    expect(prompt).to_have_value('Draw a 70° angle.')
    prompt.fill('Construct a matching angle.')
    assert page.evaluate('view.setTarget(65)')
    expect(prompt).to_have_value('Construct a matching angle.')
    expect(page.locator('.ae-warning')).to_contain_text('Check that the prompt matches')
    prompt.fill('Construct an angle matching the diagram.')
    expect(page.locator('.ae-warning')).to_be_empty()
    full.fill('8')
    partial.check()
    expect(close).to_be_visible()
    assert page.evaluate('view.valid() && item.near.tolerance>8 && item.near.percent===50')
    close.fill('15')
    percent.fill('35')
    trial.fill('80°')
    expect(score).to_contain_text('35% credit')
    field('Points').fill('7')
    expect(score).to_contain_text('2.45 of 7 points')
    expect(page.locator('.ae-key')).to_contain_text('60° to 70°')
    expect(page.locator('.ae-settings')).to_contain_text('50° to 55° or 75° to 80°')
    compare_native(page)
    trial.fill('81°')
    expect(score).to_contain_text('5° steps')
    trial.fill('80°')
    full.fill('15')
    expect(close).to_have_attribute('aria-invalid','true')
    assert page.evaluate('view.pending() && item.tolerance===8')
    click('Restore saved settings')
    expect(full).to_have_value('8')
    expect(score).to_contain_text('35% credit')
    key.fill('90')
    full.fill('90')
    expect(full).to_have_attribute('aria-invalid','true')
    click('Restore saved settings')
    partial.uncheck()
    assert page.evaluate("!('near' in item)")
    expect(score).to_contain_text('No credit')
    partial.check()
    assert page.evaluate('item.near.percent===35 && item.near.tolerance===15')
    field('Baseline').select_option('left')
    field('Scale markings').select_option('ticks')
    readout.check()
    expect(trial).to_have_value('80°')
    assert page.evaluate('mounted.at(-1)')=={'angle':page.evaluate('item.angle')}
    assert page.evaluate('mounted.every(config=>Object.keys(config).length===1 && Object.keys(config.angle).length===6)')
    assert page.evaluate('mounted.length===unmounted+1 && item.angle.readout && item.angle.scale==="ticks"')
    fits()

    # A measuring instrument moves freely. It writes an answer only when
    # explicitly transferred or typed. Editing its description keeps alignment.
    assert page.evaluate("view.destroy();view.destroy();!view.valid() && !view.setTarget(90) && unmounted===mounted.length")
    page.evaluate('openEditor(true)')
    expect(step).to_have_count(0)
    expect(ray).to_be_visible()
    expect(button('Use measurement')).to_have_count(0)
    assert page.evaluate("""()=>{
        try {angleEditor({...options,drawOnly:true})}catch(e){return true}
        return false;
    }""")
    assert page.evaluate("Object.keys(mounted.at(-1)).join(',')==='angle,image'")
    assert page.evaluate('mounted.at(-1).angle')==page.evaluate('item.angle')
    assert page.evaluate('mounted.at(-1).image')=={'src':IMAGE,'alt':'Two rays meet near the corner.'}
    click('Ray')
    click('Move ray up by 1°')
    expect(trial).to_have_value('')
    assert page.evaluate('saved===0')
    readout.check()
    expect(button('Use measurement')).to_be_enabled()
    ray.press('Shift+ArrowUp')
    expect(trial).to_have_value('')
    page.evaluate('window.mountsBeforeAlt=mounted.length')
    description=field('Student image description')
    description.fill('  A pair of rays meet at C.  ')
    expect(page.locator('.fangle-board img')).to_have_attribute('alt','A pair of rays meet at C.')
    assert page.evaluate('mounted.length===mountsBeforeAlt')
    click('Use measurement')
    expect(trial).to_have_value('35')
    assert page.evaluate('item.target===67 && saved===2')
    click('Use trial as correct angle')
    expect(key).to_have_value('35')
    expect(prompt).to_have_value('Measure the angle shown.')
    trial.fill('120')
    click('Fill correct answer')
    expect(trial).to_have_value('35')
    compare_native(page)
    description.fill('  ')
    expect(description).to_have_attribute('aria-invalid','true')
    assert page.evaluate('view.pending() && saved===3')
    click('Restore saved settings')
    expect(description).to_have_value('A pair of rays meet at C.')
    trial.fill('36')
    expect(score).to_contain_text('Full credit')
    trial.fill('37')
    expect(score).to_contain_text('No credit')
    click('Reset trial')
    expect(trial).to_have_value('')
    click('Use measurement')
    expect(trial).to_have_value('30')
    expect(page.locator('style[data-angle-editor]')).to_have_count(1)
    fits()
    assert page.evaluate("view.destroy();unmounted===mounted.length && !document.querySelector('.studio-angle-editor')")
    assert not errors,errors
    page.close()
    print(width,'px draw and measure, teacher grading, restored edits, keyboard/touch, native parity passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for screen in (320,1180):
            exercise(browser,screen)
        browser.close()
