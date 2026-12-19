"""Run the native question compiler and try both layouts at the corners of an image."""
import base64
import os
from pathlib import Path
import subprocess

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
render = r"""require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$item=['type'=>'multipart','prompt'=>'Label the plant cell.','points'=>2,
    'diagram'=>['id'=>'cell-diagram','labels'=>'Wall,Nucleus','alt'=>'Plant cell'],
    'parts'=>[
        ['type'=>'string','points'=>1,'blankanswer'=>'Wall','prompt'=>'Part A ___','pin'=>['x'=>0,'y'=>0]],
        ['type'=>'string','points'=>1,'blankanswer'=>'Nucleus','prompt'=>'Part B ___','pin'=>['x'=>100,'y'=>100]]
    ]];
$compiled=stemStudioCompileQuestion($item,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
echo $render['html'];
"""
html = subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', render], cwd=ROOT, text=True)
png = (ROOT / 'img/studio/cell-diagram.png').read_bytes()
html = html.replace('/img/studio/cell-diagram.png', 'data:image/png;base64,' + base64.b64encode(png).decode())

with sync_playwright() as pw:
    browser = pw.chromium.launch()
    for width in [320, 1060]:
        page = browser.new_page(viewport={'width': width, 'height': 780}, has_touch=True)
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.set_content(html)
        toggle = page.locator('.studio-answer-layout')
        assert not toggle.is_visible()
        page.add_script_tag(path=str(ROOT / 'javascript/stemstudio-labels.js'))
        page.evaluate("""() => {
            window.first = document.querySelector('input');
            window.edits = 0;
            document.addEventListener('input', () => ++window.edits);
        }""")
        first = page.locator('#qn1000')
        second = page.locator('#qn1001')
        wall = page.get_by_role('button', name='Wall')
        wall.tap()
        wall.press('Escape')
        first.tap()
        assert first.input_value() == ''
        wall.tap()
        first.tap()
        assert first.input_value() == 'Wall'
        toggle.tap()
        assert page.locator('.studio-pin-number').all_text_contents() == ['1', '2']
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('.studio-diagram').evaluate('el => el.scrollWidth <= el.clientWidth')
        assert first.bounding_box()['y'] >= page.locator('img').bounding_box()['y'] + page.locator('img').bounding_box()['height']
        page.get_by_role('button', name='Nucleus').press('Enter')
        second.press('Enter')
        assert second.input_value() == 'Nucleus'
        toggle.press('Enter')
        assert page.locator('.studio-pin-number').count() == 0
        assert page.evaluate("first === document.querySelector('input') && edits === 2")
        assert first.input_value() == 'Wall' and second.input_value() == 'Nucleus'
        assert page.evaluate("""() => {
            const b = document.querySelector('img').getBoundingClientRect();
            return [...document.querySelectorAll('input')].every(input => {
                const a = input.getBoundingClientRect();
                return a.left >= b.left && a.right <= b.right && a.top >= b.top && a.bottom <= b.bottom;
            });
        }""")
        assert not errors, errors
        page.close()
        print(f'{width}px answer fields and keyboard and touch labels passed')
    browser.close()
