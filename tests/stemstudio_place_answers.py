"""Author directly on catalog images offline, including a fresh hidden render.

Uses the normal Studio page, native PHP scoring, SQLite reopen and local images.
Run with a disposable assessment/qimages and the packaged verSHion renderer.
"""
import base64
import hashlib
import json
import os
import re
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def button(element, name):
    return element.get_by_role('button', name=name, exact=True)


def label(element, name):
    return element.get_by_label(name, exact=True)


def php(args, data):
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), *args],
                                   input=json.dumps(data).encode(), cwd=ROOT))


def native(item, *attempts):
    return php(['tests/stemstudio_figure_question.php', '--json'], dict(item=item, attempts=attempts))


class Picker:
    def __init__(self, browser, width, items=None):
        self.assets = {}
        self.checks, self.renders = [], []
        self.page, self.saves, self.errors = load_questions(
            browser, width, items or [], assets=self.assets, preview=self.preview, renderer=self.render)
        self.page.set_default_timeout(20000)
        self.picker = self.page.locator('#studio-picker')
        self.editor = self.page.get_by_role('dialog', name='Place answers on the figure', exact=True)
        self.prompt = label(self.editor, 'Question for students')
        self.description = label(self.editor, 'Image description for students')
        self.answer = label(self.editor, 'Correct answer')
        self.board = self.editor.locator('.studio-board')
        self.add = button(self.editor, 'Add question')
        self.back = button(self.editor, 'Cancel')
        self.extra = button(self.editor, 'Add field')
        self.launch = button(self.picker, 'Place answers on figure')
        self.start = self.page.locator('#studio-browse')
        self.browse = self.picker.get_by_role('combobox', name='Browse', exact=True)
        self.search = label(self.picker, 'Search figures and settings')
        self.cards = self.page.locator('#studio-draft-questions > fieldset')
        self.sync = self.page.locator('#studio-sync')

    def render(self, request):
        self.renders.append(request)
        result = php(['-r', """
            define('SIM_NAME','figuregrid');
            require 'tests/sim_engine.php';
            require_once 'includes/stemstudio.php';
            require_once 'includes/stemstudioconversion.php';
            $r=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
            if (!empty($r['preview'])) $png=stemStudioRenderPng($r);
            else {
                $id=stemStudioRenderFigure($r);
                $png=file_get_contents('assessment/qimages/'.$id.'.png');
            }
            echo json_encode(['png'=>base64_encode($png),'id'=>$id??null],JSON_THROW_ON_ERROR);
        """], request)
        if request.get('preview'):
            return dict(png=result['png'])
        png = base64.b64decode(result['png'], validate=True)
        assert result['id'] == 'studio-' + hashlib.sha256(png).hexdigest()
        self.assets['/assessment/qimages/'+result['id']+'.png'] = png
        return dict(id=result['id'])

    def preview(self, item):
        self.checks.append(item)
        result = native(item)
        if 'error' in result:
            return dict(check=result)
        return dict(check={k: result[k] for k in ['html', 'points', 'seeds', 'scoredParts']})

    def option(self, source):
        return self.picker.locator('#studio-results button:has(img[src$="/img/studio/'+source+'.png"])')

    def choose(self, source='waves', search='Waves'):
        self.start.click()
        self.browse.select_option('figures')
        self.search.fill(search)
        self.option(source).click()
        expect(self.launch).to_be_visible()

    def open(self):
        self.launch.click()
        expect(self.prompt).to_be_focused()
        expect(self.add).to_be_enabled()
        self.fits()

    def fits(self):
        assert self.editor.evaluate("""dialog=>{
            const rect=dialog.getBoundingClientRect();
            if (dialog.scrollWidth>dialog.clientWidth+1 || rect.width>innerWidth+1) return false;
            for (const el of dialog.querySelectorAll('button,input,textarea,select')) {
                if (!el.getClientRects().length || el.closest('.studio-board')) continue;
                const b=el.getBoundingClientRect();
                if (b.left<rect.left-1 || b.right>rect.right+1) return false;
            }
            return true;
        }""")

    def clear(self):
        assert not self.errors, self.errors
        self.page.close()


def mixed(browser, width):
    s = Picker(browser, width)
    d = s.editor
    s.choose()
    s.open()
    # No inserted question or validation request just from opening and cancelling.
    s.prompt.fill('Discard this question')
    s.page.keyboard.press('Escape')
    expect(d).to_contain_text('Unsaved changes')
    s.back.click()
    expect(s.launch).to_be_focused()
    expect(s.cards).to_have_count(0)
    assert not s.saves and not s.checks
    s.open()
    expect(s.prompt).to_have_value('')
    s.prompt.fill('Use the plotted wave. Give the amplitude in cm, name a high point of the wave and double the frequency f.')
    s.description.fill('Displacement varies from negative three to positive three cm. The wave repeats every four meters.')
    left, top, size = (label(d, name+' (%)') for name in ('Left','Top','Width'))
    kind = d.get_by_role('combobox', name='Answer type', exact=True)
    points = label(d, 'Points')
    nav = d.get_by_role('combobox', name='Edit answer', exact=True)
    s.add.click()
    expect(d).to_contain_text('Choose a position')
    button(d, 'Place at center').click()
    left.fill('22.25')
    top.fill('20')
    size.fill('26')
    s.answer.fill('3')
    points.fill('0.5')
    label(d, 'Directions for this field (optional)').fill('Amplitude in cm')
    # Do not lose invalid or incomplete coordinates to blur or a field switch.
    left.fill('85.555')
    top.fill('101')
    size.fill('65')
    s.extra.click()
    nav.select_option('0')
    s.add.click()
    expect(left).to_be_focused()
    expect(left).to_have_value('85.555')
    expect(top).to_have_value('101')
    expect(size).to_have_value('65')
    assert not s.checks and not s.saves
    left.fill('22.25')
    top.fill('20')
    size.fill('26')
    nav.select_option('1')
    kind.select_option('string')
    s.answer.fill('crest')
    points.fill('0.5')
    left.fill('22.25')
    top.fill('20')
    s.add.click()
    expect(d).to_contain_text('Move this field away')
    top.fill('75')
    s.extra.click()
    kind.select_option('numfunc')
    expect(label(d,'Variables')).to_have_accessible_description(
        'Expression grading compares values and may accept close approximations. '
        'For an exact decimal, choose Number and set the tolerance to 0.')
    s.answer.fill('2*f')
    label(d,'Variables').fill('f')
    left.fill('76')
    top.fill('55')
    button(d, 'Remove field').click()
    button(d, 'Restore field').click()
    expect(s.answer).to_have_value('2*f')
    expect(d).to_contain_text('3 fields · 2 points')
    s.fits()
    button(d,'Preview as student').click()
    sample=s.page.get_by_role('dialog',name='Student view',exact=True)
    pins=sample.locator('.studio-answer-pin')
    expect(pins).to_have_count(3, timeout=25000)
    # Require one blank input on each pin. A role-scoped evaluate_all can
    # crash Firefox 159, and every() also succeeds on an empty list.
    for index in range(3):
        assert pins.nth(index).locator('input').input_value()==''
    button(sample,'Back to editing').click()
    expect(d).to_be_visible()
    assert len(s.checks)==1 and not s.saves
    # Changing an expression after Preview must trigger a new native check.
    s.answer.fill('f+f')
    s.add.click()
    expect(s.cards).to_have_count(1)
    expect(s.sync).to_have_text('Saved',timeout=15000)
    item,=s.saves[-1]
    assert item['type']=='multipart' and len(item['parts'])==3
    assert item['parts'][0]['pin']=={'x':22.25,'y':20,'width':26}
    assert item['parts'][2]['expression']=='f+f'
    # A live draft can request an additional preview after the insertion.
    assert s.checks[0]['parts'][-1]['expression']=='2*f' and s.checks[1]==item and not s.renders
    result=native(item,['3','CREST','2f'],['3.001','node','f'],['3','node','f'],[])
    assert result['earned']==[2,0,0.5,0] and result['item']==item, result.get('error')
    s.page.locator('#studio-undo-draft').click()
    expect(s.cards).to_have_count(0)
    s.page.locator('#studio-redo-draft').click()
    expect(s.cards).to_have_count(1)
    expect(s.sync).to_have_text('Saved')
    assert s.saves[-1]==[item]
    s.clear()
    restored=Picker(browser,width,[result['item']])
    expect(restored.cards).to_have_count(1)
    expect(restored.cards.locator('.studio-board button:visible')).to_have_count(3)
    button(restored.cards,'Replace figure').click()
    restored.search.fill('Waves')
    restored.option('waves').click()
    expect(button(restored.picker,'Replace figure')).to_be_visible()
    expect(restored.launch).to_have_count(0)
    assert not restored.saves
    restored.clear()
    print(width,'mixed fields, native preview and grades, cancel, invalid positions, undo, replacement and reload passed')




def keyboard(browser,width):
    s=Picker(browser,width)
    d=s.editor
    # Use only the keyboard after the existing Studio shortcut.
    def tab_to(control):
        for _ in range(28):
            if control.evaluate("el=>el===document.activeElement"):
                return
            s.page.keyboard.press('Tab')
        raise AssertionError('Cannot reach '+control.evaluate('el=>el.outerHTML.slice(0,120)'))
    keys=s.page.keyboard
    s.start.focus()
    keys.press('Enter')
    expect(label(s.picker,'Search topics and objectives')).to_be_focused()
    keys.press('Shift+Tab')
    expect(s.browse).to_be_focused()
    keys.press('ArrowDown')
    expect(s.browse).to_have_value('figures')
    tab_to(s.search)
    keys.type('Waves')
    tab_to(s.option('waves'))
    keys.press('Enter')
    tab_to(s.launch)
    keys.press('Enter')
    expect(s.prompt).to_be_focused()
    keys.type('What is the wavelength in meters?')
    tab_to(s.description)
    keys.type('The first two crests are at one meter and five meters.')
    tab_to(s.answer)
    keys.type('4')
    center=button(d,'Place at center')
    tab_to(center)
    keys.press('Enter')
    pin=button(d,'Answer 1')
    expect(pin).to_be_focused()
    zoom=button(d,'Zoom in')
    # Tab still stays in the editor rather than the underlying picker.
    keys.press('Shift+Tab')
    expect(zoom).to_be_focused()
    keys.press('Enter')
    tab_to(pin)
    for _ in range(9):
        keys.press('Shift+ArrowRight')
    keys.press('ArrowDown')
    expect(label(d,'Left (%)')).to_have_value('95')
    expect(label(d,'Top (%)')).to_have_value('51')
    expect(pin).to_be_in_viewport(ratio=.9)
    tab_to(s.add)
    keys.press('Enter')
    expect(s.cards).to_have_count(1,timeout=15000)
    expect(s.sync).to_have_text('Saved',timeout=15000)
    item,=s.saves[-1]
    assert item['pin']=={'x':95,'y':51} and item['tolerance']=='0'
    assert native(item,['4'],['4.0001'],[])['earned']==[1,0,0]
    s.clear()
    print(width,'keyboard-only placement, zoom, arrow keys and exact scoring passed')


def hidden(browser,width):
    s=Picker(browser,width)
    d=s.editor
    s.choose('leaf-cross-section','leaf cross')
    hide=s.picker.get_by_role('checkbox',name='Hide answer labels for students')
    s.open()
    s.prompt.fill('Name the green layer just below the upper epidermis.')
    s.description.fill('A leaf in cross section with elongated cells near the top.')
    d.get_by_role('combobox', name='Answer type', exact=True).select_option('string')
    s.answer.fill('palisade mesophyll')
    button(d,'Place at center').click()
    s.add.click()
    expect(d).to_contain_text('Check the visible labels')
    clues=label(d,'I checked the visible labels for answer clues.')
    for control in [s.prompt, s.description, s.answer, label(d,'Directions for this field (optional)')]:
        clues.check()
        control.fill(control.input_value()+'a')
        expect(clues).not_to_be_checked()
    clues.check()
    label(d,'Points').fill('2')
    expect(clues).to_be_checked()
    kind=d.get_by_role('combobox',name='Answer type',exact=True)
    kind.select_option('number')
    expect(clues).not_to_be_checked()
    clues.check()
    label(d,'Absolute tolerance').fill('0.5')
    expect(clues).not_to_be_checked()
    kind.select_option('string')
    clues.check()
    label(d,'Top (%)').fill('45')
    expect(clues).not_to_be_checked()
    clues.check()
    s.extra.click()
    expect(clues).not_to_be_checked()
    button(d,'Remove field').click()
    s.add.click()
    expect(clues).to_be_focused()
    assert not s.checks
    s.back.click()
    hide.check()
    expect(s.launch).to_be_enabled(timeout=25000)
    s.open()
    s.prompt.fill('Name the green layer just below the upper epidermis.')
    s.description.fill('A leaf in cross section with elongated cells near the top.')
    d.get_by_role('combobox', name='Answer type', exact=True).select_option('string')
    s.answer.fill('palisade mesophyll')
    img=s.board.locator('img')
    expect(img).to_have_attribute('src',re.compile('^data:image/png;base64,'))
    bounds=img.bounding_box()
    img.click(position={'x':bounds['width']*.32,'y':bounds['height']*.23})
    button(d,'Preview as student').click()
    preview=s.page.get_by_role('dialog',name='Student view',exact=True)
    expect(preview.locator('.studio-answer-pin')).to_have_count(1,timeout=30000)
    assert 'palisade mesophyll' not in preview.inner_text().lower()
    button(preview,'Back to editing').click()
    s.add.click()
    expect(s.cards).to_have_count(1)
    expect(s.sync).to_have_text('Saved',timeout=15000)
    item,=s.saves[-1]
    art=item['diagram']
    assert art['source']=='leaf-cross-section' and art['id'] in {r.split('/')[-1][:-4] for r in s.assets}
    assert art['params']['show_answers'] is False
    assert item['prompt'].endswith(' ___') and item['type']=='string'
    assert [r.get('preview',False) for r in s.renders]==[True,False] and s.checks[0]==item
    trial=native(item,['Palisade mesophyll'],['Cuticle'],[])
    assert trial['earned']==[1,0,0] and trial['item']==item
    assert 'palisade mesophyll' not in trial['html'].lower()
    assert 'error' in native({**item,'diagram':{**art,'id':art['source']}})
    s.clear()
    print(width,'student copy, answer concealment, native approval check and saved image identity passed')


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            for exercise in (mixed, hidden, keyboard):
                exercise(browser, width)
        browser.close()
