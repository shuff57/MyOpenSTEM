"""Send Studio's actual label-editor payload to PHP and grade native browser fields.

Use PHP_BIN for PHP CLI with SQLite and mbstring. All pages and requests are local fixtures.
"""
import argparse
import json
import math
import os
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_browser import HTML, ROOT


PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('d',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$draft=stemStudioNormalizeDraft(['questions'=>[$input['item']]]);
try {
    $compiled=stemStudioCompileQuestion($draft['questions'][0],true);
} catch (InvalidArgumentException $error) {
    if (!str_contains($error->getMessage(),'approve')) throw $error;
    echo json_encode(['needsReview'=>true]);
    exit;
}
if (isset($input['responses'])) {
    $_POST=$input['responses'];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    if (!empty($result['errors'])) throw new RuntimeException(json_encode($result['errors']));
    echo json_encode(['raw'=>$result['raw'],'scores'=>$result['scores']],JSON_THROW_ON_ERROR);
} else {
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    if (!empty($render['errors'])) throw new RuntimeException(json_encode($render['errors']));
    echo json_encode($render,JSON_THROW_ON_ERROR);
}
"""


def engine(item, **args):
    result = subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', PHP],
        cwd=ROOT, input=json.dumps(dict(item=item, **args)), text=True)
    return json.loads(result)


def serve(route):
    url = urlsplit(route.request.url)
    if url.netloc == 'studio.test' and route.request.method == 'GET':
        if url.path == '/':
            return route.fulfill(content_type='text/html', body=HTML)
        path = (ROOT / url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
    route.abort()


def handoff(browser, lettered):
    # Firefox rejects navigations in offline mode before route handlers run.
    # Intercept every request and serve only the local files above.
    context = browser.new_context(viewport={'width': 320 if lettered else 1060, 'height': 810},
                                  has_touch=lettered, service_workers='block')
    context.route('**/*', serve)
    errors = []
    context.on('weberror', lambda event: errors.append(str(event.error)))
    context.set_default_timeout(5000)
    teacher = context.new_page()
    teacher.goto('https://studio.test/')
    labels = list('ABCDEFGHIJKLM') if lettered else [str(i) for i in range(1, 14)]
    prompt = ('Identify the lettered structures A–M in the diagram.' if lettered else
              'Identify the numbered structures 1–13 in the diagram.')
    keys = ['Cuticle', 'Epidermis', 'Palisade layer', 'Vascular bundle', 'Xylem', 'Phloem',
            'Bundle sheath', 'Spongy layer', 'Air space', 'Guard cell', 'Stoma', 'Lower epidermis', 'Midrib']
    reference = '\n'.join(f'{label}. {key}' for label, key in zip(labels, keys))
    teacher.evaluate('args=>startEssay(...args)', [reference, 5, prompt])
    teacher.get_by_role('button', name='Create label fields').click()
    preview = teacher.get_by_role('dialog', name='Review label fields')
    apply = preview.get_by_role('button', name='Apply label fields')
    preview.get_by_text('Paste my answer key', exact=True).click()
    paste = preview.get_by_label('Teacher label key')
    paste.fill('A. Incomplete')
    expect(apply).to_be_disabled()
    preview.get_by_role('button', name='Discard paste').click()
    expect(apply).to_be_enabled()
    preview.get_by_text('Paste my answer key', exact=True).click()
    paste.fill('\n'.join(reversed(reference.splitlines())).replace('Midrib','Midvein'))
    preview.get_by_role('button', name='Fill label answers').click()
    expect(preview.get_by_label('Answer for '+labels[-1],exact=True)).to_have_value('Midvein')
    preview.get_by_role('button',name='Undo bulk edit').click()
    expect(preview.get_by_label('Answer for '+labels[-1],exact=True)).to_have_value('Midrib')
    first = preview.get_by_label('Points for '+labels[0], exact=True)
    first.fill('1')
    expect(apply).to_be_disabled()
    preview.get_by_role('button',name='Divide points evenly').click()
    expect(first).to_have_value('0.39')
    expect(apply).to_be_enabled()
    preview.get_by_label('Answer for '+labels[-1], exact=True).fill('Midvein')
    preview.get_by_label('Points for '+labels[0], exact=True).fill('0.40')
    expect(apply).to_be_disabled()
    preview.get_by_label('Points for '+labels[-1], exact=True).fill('0.37')
    apply.click()
    teacher.get_by_label('Image description for students').fill('Thirteen labeled structures')
    if lettered:
        for i in range(len(labels)):
            teacher.get_by_role('combobox', name='Place answer').select_option(str(i))
            teacher.get_by_label('Left (%)', exact=True).fill(str(10+20*(i % 5)))
            teacher.get_by_label('Top (%)', exact=True).fill(str(10+30*(i // 5)))
    assert engine(teacher.evaluate('item')) == {'needsReview': True}
    teacher.get_by_label('I checked the source, response type and answer').check()
    item = teacher.evaluate('item')
    assert item['points'] == 5 and item['approved'] and 'referenceKey' not in item
    assert [part['prompt'] for part in item['parts']] == [f'{label} ___' for label in labels]
    render = engine(item)
    assert not any(key in json.dumps(render) for key in keys + ['Midvein'])
    cents = [40] + [39]*5 + [38]*6 + [37]
    assert [round(100*float(w)) for w in render['weights']] == cents
    student = context.new_page()
    student.set_content('<base href="https://studio.test/"><form>'+render['html']+'</form>')
    student.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    fields = student.locator('form input')
    assert fields.count() == len(labels)
    assert student.get_by_alt_text('Thirteen labeled structures').evaluate('img=>img.naturalWidth>0')
    if lettered:
        legend = student.locator('.studio-diagram').inner_text().splitlines()
        assert all(f'{i}. {label}' in legend for i, label in enumerate(labels, 1)), legend
        expect(student.locator('.studio-pin-number')).to_have_count(13)
        student.get_by_role('button', name='Go to answer 13', exact=True).tap()
        expect(student.locator('#qn1012')).to_be_focused()
    else:
        assert fields.evaluate_all('inputs=>inputs.map(el=>el.previousSibling.textContent.trim())') == labels
    for i, key in enumerate(keys):
        fields.nth(i).fill(key)
    fields.first.fill(keys[1])

    def grade(wrong):
        responses = student.locator('form').evaluate('form=>Object.fromEntries(new FormData(form))')
        result = engine(item, responses=responses)
        expected = [int(i not in wrong) for i in range(len(labels))]
        assert [float(v) for v in result['raw']] == expected, result
        for i, fraction in enumerate(result['scores']):
            assert math.isclose(float(fraction), expected[i]*cents[i]/500, abs_tol=.000051), result
        return round(5*sum(float(v) for v in result['scores']), 2)

    # A creditworthy label in the wrong field and the old key both fail.
    assert grade({0, 12}) == 4.23
    fields.first.fill(keys[0])
    assert grade({12}) == 4.63
    fields.last.fill('Midvein')
    assert grade(set()) == 5
    assert not errors, errors
    context.close()
    print(('Lettered and pinned' if lettered else 'Numbered below image') +
          ' · 13 fields · checked review, privacy, teacher edits and scores of 4.23/5, 4.63/5 and 5/5')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default=os.environ.get('BROWSER','chromium'))
    args = parser.parse_args()
    with sync_playwright() as api:
        browser = getattr(api, args.browser).launch()
        handoff(browser, False)
        handoff(browser, True)
        browser.close()
