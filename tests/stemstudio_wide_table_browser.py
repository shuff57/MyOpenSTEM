"""Check sticky row labels, keyboard focus and cell editing with the real question markup. Run from repo root."""
import os
from playwright.sync_api import sync_playwright
from pathlib import Path
import subprocess
markup=subprocess.check_output([os.environ.get('PHP_BIN','php'),'tests/stemstudio_wide_table.php','--html'],text=True)
base='<style>'+Path('imascore.css').read_text()+'</style>'
studio='<style>'+Path('course/stemstudio.css').read_text()+'</style>'
js=Path('javascript/stemstudio.js').read_text()
js=(js[js.index('    function node('):js.index('    async function api(')] +
    js[js.index('    function editAnswerCell('):js.index('    function editQuestion(')])
js+="""
let edits=0;
function invalidateDraft() {edits++;}
const rows=[Array.from({length:8},(_,i)=>'Column '+(i+1))];
for(let i=0;i<10;i++) rows.push(['Given '+i,...Array.from({length:7},()=>({answer:'42'}))]);
const item={table:{rows}};
editTable(item, document.querySelector('fieldset'));
"""
with sync_playwright() as p:
    b=p.chromium.launch()
    for width in [320, 768, 1024]:
        page=b.new_page(viewport={'width':width, 'height':800},has_touch=True)
        page.set_default_timeout(3000)
        page.route('**/*',lambda route:route.abort())
        page.set_content(base+markup)
        box=page.locator('[aria-label="Table responses"]')
        if width<960: assert box.evaluate('e=>e.clientWidth<e.scrollWidth')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('th[scope=row]').first.inner_text()=='Oxygen'
        box.evaluate('e=>e.scrollLeft=e.scrollWidth')
        if width<960: assert abs(box.bounding_box()['x'] - page.locator('th[scope=row]').first.bounding_box()['x'])<2
        for q in [1079,*range(1000,1010),1078,1079]:
            field=page.locator('#qn'+str(q))
            field.focus()
            rect=field.bounding_box()
            heading=page.locator('th[scope=row]').first.bounding_box()
            assert rect['x']>=heading['x']+heading['width']-1 and rect['x']+rect['width']<=width, (width,q,rect,heading)
        page.set_content(base+studio+'<main class="stem-studio"><div class="studio-panel"><fieldset></fieldset></div></main>')
        page.add_script_tag(content=js)
        button=lambda name: page.get_by_role('button',name=name,exact=True)
        add=button('Add column')
        add.tap()
        assert page.locator('table tr').first.locator('th').count()==9
        assert page.locator('.studio-table-editor p').inner_text().startswith('80 of 80')
        assert page.locator('input:focus').get_attribute('aria-label')=='Header, column 9'
        assert button('Make answer cell').first.is_disabled()
        add.tap()
        add.tap()
        add.tap()
        assert page.locator('table tr').first.locator('th').count()==12 and add.is_disabled()
        assert page.locator('input:focus').get_attribute('aria-label')=='Header, column 12'
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('.studio-table-editor [role=region]').evaluate('e=>e.scrollLeft>0 && e.scrollWidth>e.clientWidth')
        button('Make given text').last.tap()
        assert button('Make answer cell').last.is_enabled()
        button('Make answer cell').last.tap()
        assert page.locator('input:focus').get_attribute('aria-label')=='Answer, row 10, column 12'
        page.locator('input:focus').fill('42')
        assert page.evaluate('item.table.rows[10][11].answer')=='42'
        page.get_by_label('Grade as, row 10, column 12',exact=True).select_option('number')
        page.get_by_label('Absolute tolerance, row 10, column 12',exact=True).fill('0.5')
        assert page.evaluate('item.table.rows[10][11]')=={'answer':'42','grading':'number','tolerance':'0.5'}
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        button('Remove last column').tap()
        assert add.is_enabled()
        page.close()
        print(width,'native question and table editor passed')
    b.close()
