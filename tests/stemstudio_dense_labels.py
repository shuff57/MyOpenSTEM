"""Exercise a 9 + 11 callout diagram with real student controls and native scoring."""
import base64
import json
import os
from pathlib import Path
import subprocess

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
POSITIONS = [(11, y) for y in (10, 18, 30, 39, 49, 53, 64, 70, 82)] + [
    (89, y) for y in (11, 19, 31, 45, 50, 54, 60, 66, 73, 86, 94)]
ANSWERS = [f'Zone {chr(65 + i)}' for i in range(len(POSITIONS))]
ITEM = {
    'type': 'multipart', 'points': len(POSITIONS), 'prompt': 'Label each region.',
    'diagram': {'id': 'cell-diagram', 'alt': 'Regions with callouts on both sides'},
    'parts': [{'type': 'string', 'points': 1, 'blankanswer': ANSWERS[i],
               'prompt': f'Label {i + 1} ___', 'pin': {'x': x, 'y': y, 'width': 20}}
              for i, (x, y) in enumerate(POSITIONS)]
}
PHP = r"""require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$compiled=stemStudioCompileQuestion($data['item'],true);
if (isset($data['responses'])) {
    $_POST=$data['responses'];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
} else {
    $result=stemStudioRender($DBH,$compiled,7,true,false);
}
if (!empty($result['errors'])) throw new RuntimeException(json_encode($result['errors']));
echo json_encode(isset($data['responses']) ? $result['raw'] : $result['html'],JSON_THROW_ON_ERROR);
"""


def native(**args):
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', PHP],
        cwd=ROOT, input=json.dumps(dict(item=ITEM, **args)), text=True))


def diagram():
    shapes = []
    for x, y in POSITIONS:
        start, end = (336, 620) if x == 11 else (1264, 980)
        shapes.append(f'<rect x="{16*x-160}" y="{9*y-14}" width="320" height="28"/>'
                      f'<path d="M{start} {9*y} H{end}"/><circle cx="{end}" cy="{9*y}" r="6"/>')
    svg = ('<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="900">'
           '<g stroke="black" stroke-width="3" fill="white">' + ''.join(shapes) + '</g></svg>')
    return 'data:image/svg+xml;base64,' + base64.b64encode(svg.encode()).decode()


def check_anchors(nodes):
    # A transform can move a box inward at the edges. Recover the image anchor.
    points = nodes.evaluate_all("""nodes=>{
        const img=document.querySelector('.studio-diagram img').getBoundingClientRect();
        return nodes.map(node=>{
            const r=node.getBoundingClientRect(), m=new DOMMatrix(getComputedStyle(node).transform);
            return [100*(r.left-m.e-img.left)/img.width,100*(r.top-m.f-img.top)/img.height];
        });
    }""")
    assert len(points) == len(POSITIONS)
    assert all(abs(a-b) < .1 for xy, ref in zip(points, POSITIONS) for a, b in zip(xy, ref)), points


def exercise(browser, html, width):
    page = browser.new_page(viewport={'width': width, 'height': 780}, has_touch=True)
    page.context.set_offline(True)
    page.set_default_timeout(6000)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.set_content(f'<form style="width:{268 if width == 320 else 904}px">{html}</form>')
    page.add_script_tag(path=str(ROOT / 'javascript/stemstudio-labels.js'))
    markers = page.locator('.studio-pin-number')
    layout = page.locator('.studio-answer-layout')
    dialog = page.get_by_role('dialog', name='Choose an answer number')
    zoom = page.get_by_role('button', name='Zoom in')
    zoom.wait_for()
    image = page.locator('.studio-diagram img')
    assert image.evaluate('el=>[el.naturalWidth,el.naturalHeight]') == [1600, 900]
    fitted_width = image.bounding_box()['width']
    check_anchors(markers)
    page.evaluate('window.fields=Array.from(document.querySelectorAll(".studio-answer-pin input"))')

    def grade(wrong):
        assert page.evaluate('fields.every(el=>el===document.getElementById(el.id))')
        responses = page.locator('form').evaluate('f=>Object.fromEntries(new FormData(f))')
        scores = native(responses=responses)
        assert list(map(float, scores)) == [int(i not in wrong) for i in range(20)], scores
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')

    grade(set(range(20)))
    swapped = {4: 14, 14: 4}
    # Tap the shared space between the closest pair on each side. Intentionally
    # swap the answers so that native scoring must reject both, even after zoom.
    for i, j in [(4, 5), (14, 13)]:
        markers.nth(i).evaluate("el=>el.scrollIntoView({block:'center'})")
        a, b = [markers.nth(k).bounding_box() for k in (i, j)]
        page.touchscreen.tap(a['x'] + a['width']/2, (a['y'] + b['y'] + a['height'])/2)
        expect(dialog.get_by_role('button', name=str(j+1), exact=True)).to_be_visible()
        dialog.get_by_role('button', name=str(i+1), exact=True).tap()
        expect(page.locator(f'#qn{1000+i}')).to_be_focused()
        page.keyboard.insert_text(ANSWERS[swapped[i]])
    zoom.tap()
    assert image.bounding_box()['width'] > fitted_width
    check_anchors(markers)
    for i, answer in enumerate(ANSWERS):
        marker = markers.nth(i)
        expect(marker).to_have_attribute('aria-controls', f'qn{1000+i}')
        if i in swapped:
            continue
        marker.press('Enter')
        expect(page.locator(f'#qn{1000+i}')).to_be_focused()
        page.keyboard.insert_text(answer)
    page.get_by_role('button', name='Fit to width').tap()
    assert abs(image.bounding_box()['width'] - fitted_width) < 1
    check_anchors(markers)
    grade(swapped)

    # Recover the two swapped responses via the inline chooser. Its target
    # must scroll into view in both directions, even within the narrow frame.
    layout.tap()
    check_anchors(page.locator('.studio-answer-pin'))
    for i in reversed(swapped):
        page.get_by_role('button', name='Go to an answer').tap()
        dialog.get_by_role('button', name=str(i+1), exact=True).tap()
        field = page.locator(f'#qn{1000+i}')
        expect(field).to_be_focused()
        assert field.evaluate("""el=>{
            const r=el.getBoundingClientRect(), v=el.closest('.studio-pin-inline').getBoundingClientRect();
            return r.left>=v.left-1 && r.right<=v.right+1 && r.top>=v.top-1 && r.bottom<=v.bottom+1;
        }""")
        assert field.input_value() == ANSWERS[swapped[i]]
        field.fill(ANSWERS[i])
    layout.tap()
    check_anchors(markers)
    assert page.evaluate('fields.map(el=>el.value)') == ANSWERS
    grade(set())
    assert not errors, errors
    page.close()


with sync_playwright() as pw:
    name = os.environ.get('BROWSER', 'chromium')
    browser = getattr(pw, name).launch()
    html = native().replace('/img/studio/cell-diagram.png', diagram())
    for width in (320, 1180):
        exercise(browser, html, width)
        print(f'{name} {width}px: dense label navigation, zoom and native grading passed')
    browser.close()
