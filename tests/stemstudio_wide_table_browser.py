"""Check sticky row labels, keyboard focus and cell editing with the real question markup. Run from repo root."""
import os
import re
from playwright.sync_api import sync_playwright
from pathlib import Path
import subprocess
from urllib.parse import urlsplit
markup=subprocess.check_output([os.environ.get('PHP_BIN','php'),'tests/stemstudio_wide_table.php','--html'],text=True)
base='<style>'+Path('imascore.css').read_text()+'</style>'
studio='<style>'+Path('course/stemstudio.css').read_text()+'</style>'
js=Path('javascript/stemstudio.js').read_text()
js=js[js.index('    function node('):js.index('    function field(')] + js[js.index('    function editTable('):js.index('    function editQuestion(')]
js+="""
let edits=0;
function invalidateDraft() {edits++;}
function renderDraft() {throw new Error('Local edits should not rebuild the whole draft');}
const rows=[Array.from({length:8},(_,i)=>'Column '+(i+1))];
for(let i=0;i<10;i++) rows.push(['Given '+i,...Array.from({length:7},()=>({answer:'42'}))]);
rows[1][1]={answer:'9',label:'Beryllium-'};
const item={table:{rows}};
editTable(item, document.querySelector('fieldset'));
"""
with sync_playwright() as p:
    b=getattr(p,os.environ.get('STUDIO_BROWSER',os.environ.get('BROWSER','chromium'))).launch()
    for width in [320, 768, 1024]:
        page=b.new_page(viewport={'width':width, 'height':800},has_touch=True)
        errors=[]
        page.on('pageerror',lambda error:errors.append(str(error)))
        page.set_default_timeout(3000)
        def local(route):
            url=urlsplit(route.request.url)
            if url.netloc=='table.test':
                if url.path=='/':
                    return route.fulfill(content_type='text/html',body=base+markup)
                # The review module shares helpers with the label editor.
                # Keep all transitive imports inside the local Studio modules.
                if re.fullmatch(r'/javascript/stemstudio-[a-z0-9-]+\.js',url.path):
                    return route.fulfill(path=Path(url.path.lstrip('/')))
            return route.abort()
        page.route('**/*',local)
        page.goto('https://table.test/')
        page.add_script_tag(path='javascript/stemstudio-labels.js')
        box=page.locator('[aria-label="Table responses"]')
        if width<960: assert box.evaluate('e=>e.clientWidth<e.scrollWidth')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('th[scope=row]').first.inner_text()=='Oxygen'
        box.evaluate('e=>e.scrollLeft=e.scrollWidth')
        if width<960: assert abs(box.bounding_box()['x'] - page.locator('th[scope=row]').first.bounding_box()['x'])<2
        for q in [1079,*range(1000,1010),1078,1079,*range(1078,1068,-1)]:
            field=page.locator('#qn'+str(q))
            field.focus()
            page.evaluate('() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
            rect=field.bounding_box()
            heading=page.locator('th[scope=row]').first.bounding_box()
            right=box.bounding_box()['x']+box.bounding_box()['width']
            assert rect['x']>=heading['x']+heading['width']-1 and rect['x']+rect['width']<=right+1, (width,q,rect,heading)
        page.set_content(base+studio+'<main class="stem-studio"><div class="studio-panel"><fieldset></fieldset></div></main>')
        errors=[]
        page.on('pageerror',lambda error:errors.append(str(error)))
        page.evaluate("""async () => {
            Object.assign(window, await import('/javascript/stemstudio-cell-grading.js'));
            const {tableCellNeedsKey}=await import('/javascript/stemstudio-review.js');
            window.tableCellNeedsKey=tableCellNeedsKey;
        }""")
        page.add_script_tag(content=js)
        assert not errors, errors
        assert page.locator('td strong').first.inner_text()=='Beryllium-'
        assert page.get_by_label('Answer, row 1, column 2',exact=True).input_value()=='9'
        button=lambda name: page.get_by_role('button',name=name,exact=True)
        button('Review answers').tap()
        review=page.locator('.studio-cell-review')
        assert 'Answer 1 of 70' in review.inner_text() and 'Given 0' in review.inner_text()
        assert review.locator('input:focus').input_value()=='9'
        assert 'Beryllium-' in review.inner_text()
        button('Next answer').tap()
        assert 'Column 3' in review.inner_text() and page.evaluate('edits')==0
        share=review.get_by_label('Shares for this answer',exact=True)
        assert share.input_value()=='1' and '1 of 70 shares' in review.inner_text()
        share.select_option('3')
        assert page.evaluate('item.table.rows[1][2].weight')==3
        assert '3 of 72 shares' in review.inner_text() and '4.17%' in review.inner_text()
        button('Previous answer').tap()
        assert share.input_value()=='1' and '1 of 72 shares' in review.inner_text()
        button('Next answer').tap()
        assert share.input_value()=='3'
        share.select_option('1')
        assert 'weight' not in page.evaluate('item.table.rows[1][2]')
        assert '1 of 70 shares' in review.inner_text()
        review.get_by_label('Answer, row 1, column 3',exact=True).focus()
        review.locator('input:focus').fill(' ')
        button('Next answer').tap()
        button('Next empty answer').tap()
        assert 'Answer 2 of 70' in review.inner_text()
        review.locator('input:focus').fill('v = d/t')
        assert 'give credit for d/t alone' in review.inner_text()
        review.locator('input:focus').fill('14')
        assert 'give credit for d/t alone' not in review.inner_text()
        assert not button('Next empty answer').is_visible()
        review.get_by_label('Also accept, comma separated, row 1, column 3',exact=True).fill('fourteen, 14.0')
        assert page.evaluate('item.table.rows[1][2]')=={'answer':'14','accept':['fourteen','14.0']}
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        button('Back to table').tap()
        assert page.locator('input:focus').input_value()=='14'
        assert page.locator('td input[aria-label^="Answer,"]').count()==70
        page.get_by_label('Answer, row 10, column 8',exact=True).fill('')
        button('Next empty answer').tap()
        assert 'Answer 70 of 70' in review.inner_text() and button('Next answer').is_disabled()
        review.locator('input:focus').fill('42')
        button('Back to table').tap()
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
        button('Remove last column').tap()
        assert add.is_enabled()
        button('Make given text').first.tap()
        assert page.evaluate('item.table.rows[1][1]')=='Beryllium-9'
        assert not errors, errors
        page.close()
        print(width,'native question and table editor passed')
    b.close()
