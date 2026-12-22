"""Round-trip the shipped vector illustrations in the real teacher editor.

PHP_BIN=php python3 -B tests/stemstudio_illustration_catalog.py
Set BROWSER=firefox or webkit to switch engines, WIDTH=320 for a narrow viewport.
Pass source IDs to exercise a subset. All requests are intercepted locally.
The only image data saved are temporary in-memory copies of the editor's PNGs.
"""
import argparse
import base64
import hashlib
import io
import json
import os
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from PIL import Image, ImageChops
from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html

NATIVE = ['native-punnett', 'native-wave', 'native-heating']
NORMALIZE = """
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$draft=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
echo json_encode(stemStudioNormalizeDraft($draft),JSON_THROW_ON_ERROR);
"""


def catalog():
    folder = ROOT / 'img/studio'
    figures = json.loads((folder/'catalog.json').read_text())['figures']
    ids = {path.stem for path in (folder/'sources').glob('*.json')}
    assert len(ids) >= 687
    assert ids == {key for key in figures if key.startswith('shelf-')}
    return NATIVE + sorted(ids)


def question(source):
    diagram=dict(id=source, alt='Classroom diagram', labels='north, south')
    # Earlier versions allowed changes to a hidden animation layer and a
    # comment-only color. New edits must leave those draft settings intact.
    if source=='shelf-06d8c39443ee5a931975':
        diagram['params']={'0':'Previously saved label'}
    if source=='shelf-922c729a004828fb42c0':
        diagram['params']={'#b3520f':'#919293'}
    return dict(type='multipart', points=3, title=source, prompt='Enter the number and its label.',
                diagram=diagram,
                parts=[dict(type='number', prompt='Enter the value.', number='17', points=2,
                            pin=dict(x=24, y=36, width=20)),
                       dict(type='string', prompt='Direction ___', blankanswer='north', points=1,
                            pin=dict(x=73, y=64, width=25))])


def normalize(draft):
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), '-r', NORMALIZE], cwd=ROOT,
                                   input=json.dumps(draft).encode()))


def upload_image(request, webkit_files):
    payload = request.post_data_buffer
    assert b'filename="illustration.png"' in payload.split(b'\r\n\r\n', 1)[0]
    png = payload.split(b'\r\n\r\n', 1)[1].rsplit(b'\r\n--', 1)[0]
    if webkit_files:
        png = base64.b64decode(webkit_files.pop(0),validate=True)
    assert len(png) <= 4_000_000
    with Image.open(io.BytesIO(png)) as im:
        assert im.format == 'PNG' and 0 < im.width*im.height <= 16_000_000
        im.verify()
    return 'studio-' + hashlib.sha256(png).hexdigest(), png


def white_background(png):
    with Image.open(io.BytesIO(png)) as im:
        rgba = im.convert('RGBA')
        return Image.alpha_composite(Image.new('RGBA', rgba.size, 'white'), rgba).convert('RGB')


def changed_pixels(original, edited):
    before, after = map(white_background, (original, edited))
    assert before.size == after.size
    difference = ImageChops.difference(before, after)
    # Ignore alpha-only differences and tiny antialiasing changes.
    r, g, b = difference.split()
    return sum(ImageChops.lighter(r, ImageChops.lighter(g, b)).histogram()[16:])


def check_frames(page):
    folder=ROOT/'img/studio'
    records=json.loads((folder/'illustration-frames.json').read_text())
    assert 'shelf-802402544019a6cea00b' in records
    cases=[]
    for key,record in records.items():
        raw=json.loads((folder/'sources'/(key+'.json')).read_text())
        assert record['sha256']==hashlib.sha256(raw.encode()).hexdigest(),key
        cases.append([key,raw,record])
    page.evaluate(r"""
    async cases=>{
        const {illustrationControls,illustrationFrame,illustrationUrl}=await import(
            '/javascript/stemstudio-illustration-controls.js?v=1');
        const parse=raw=>new DOMParser().parseFromString(raw,'image/svg+xml').documentElement;
        for (const [key,raw,record] of cases) {
            const svg=parse(raw);
            const frame=await illustrationFrame(svg,key,raw,'');
            if (JSON.stringify(frame)!==JSON.stringify(record)) throw Error(key+' · inactive measurements');
            const changed=await illustrationFrame(svg,key,raw+' ','');
            const defaults=illustrationControls(svg);
            if (JSON.stringify(changed)!==JSON.stringify(defaults)) throw Error(key+' · stale overrides');
            if (JSON.stringify(frame.hidden)===JSON.stringify(defaults.hidden) &&
                JSON.stringify([...frame.colors].sort())===JSON.stringify([...defaults.colors].sort())) {
                throw Error(key+' · unnecessary exception');
            }
        }
        // Inline CSS, attributes and literal captions can share a color token.
        const sample=parse('<svg xmlns="http://www.w3.org/2000/svg">'+
            '<style>/* #abcdef */ .dim{opacity:0} .dot{stroke:#123456}</style>'+
            '<rect class="dot" style="fill:#cc4422" width="24" height="24"/>'+
            '<text fill="#abcdef">#123456</text><text class="dim">Hidden</text></svg>');
        const {colors,hidden}=illustrationControls(sample);
        if (colors.sort().join(',')!=='#123456,#abcdef,#cc4422' || hidden.join(',')!=='1')
            throw Error('Missing inline paint or visible labels');
        const edited=parse(decodeURIComponent(illustrationUrl(sample,{'#123456':'#fffaaa',
            '#cc4422':'#3366ff','#abcdef':'#cd1234'}).split(',')[1]));
        if (!edited.querySelector('style').textContent.includes('stroke:#fffaaa') ||
            edited.querySelector('rect').getAttribute('style')!=='fill:#3366ff' ||
            edited.querySelector('text').getAttribute('fill')!=='#cd1234' ||
            edited.querySelector('text').textContent!=='#123456') throw Error('Incorrect color replacement');
    }
    """,cases)
    print(len(records),'source-specific overrides and stale-source guards passed',flush=True)


# Drive only public editor controls. A baseline export uses the very same
# rasterizer as the edited image so a change of browser font cannot pass.
EXERCISE = r"""
async ({sources, saved}) => {
    const cards = [...document.querySelectorAll('#studio-draft-questions > fieldset')];
    const results = [];
    for (const [index,source] of sources.entries()) {
        const require = (ok,message) => { if (!ok) throw Error(source+' · '+message); };
        const card = cards[index];
        const board = card.querySelector('.studio-board');
        const image = board.querySelector('img');
        const details = card.querySelector('.studio-art details');
        const status = document.querySelector('#studio-message');
        const open = () => {
            require(!details.hidden && details.querySelector('summary')?.textContent === 'Edit illustration',
                'missing illustration controls');
            if (!details.open) details.querySelector('summary').click();
            require(details.open, 'closed editor');
        };
        // Applying an edit changes src on the same element. In Firefox a
        // decode started during that swap can refer to the previous request.
        // Wait for the actual card image, then verify the saved PNG decodes.
        const loaded = async () => {
            const expected = image.src;
            if (!image.complete || image.currentSrc !== expected) {
                await new Promise((resolve,reject) => {
                    const finish = () => {
                        clearTimeout(timer);
                        image.removeEventListener('load',finish);
                        image.removeEventListener('error',finish);
                        if (image.currentSrc===expected && image.complete && image.naturalWidth) resolve();
                        else reject(Error(source+' · image failed to load'));
                    };
                    const timer = setTimeout(finish,15000);
                    image.addEventListener('load',finish);
                    image.addEventListener('error',finish);
                });
            }
            await image.decode();
            require(image.isConnected && image.currentSrc===expected && image.naturalWidth>0,
                'wrong image after load');
        };
        await loaded();
        const size = image.naturalWidth/image.naturalHeight;
        const id = () => image.src.split('/').pop().split('.')[0];
        const pins = () => [...board.querySelectorAll('button[aria-label^="Answer "]')].map(mark =>
            [parseFloat(mark.style.left),parseFloat(mark.style.top)]);
        const intact = () => require(JSON.stringify(pins()) === '[[24,36],[73,64]]', 'missing or moved pins');
        intact();
        open();
        const all = [...details.querySelectorAll('.studio-params label input')];
        const labels = all.filter(el => el.type === 'text');
        const colors = all.filter(el => el.type === 'color');
        const name = el => el.parentElement.textContent.trim();
        const apply = [...details.querySelectorAll('button')].find(b => b.textContent === 'Apply illustration changes');
        const bounds = details.getBoundingClientRect();
        require(bounds.left>=-1 && bounds.right<=window.innerWidth+1, 'editor exceeds viewport');
        require([apply,...all].every(el=>{
            const box=el.getBoundingClientRect();
            return box.width>0 && box.left>=bounds.left-1 && box.right<=bounds.right+1;
        }), 'editor control outside the card');
        const save = async () => {
            require(apply && !apply.disabled && apply.getClientRects().length, 'apply not available');
            apply.click();
            const panel = card.closest('.studio-panel');
            if (panel.hasAttribute('aria-busy')) {
                await new Promise((resolve,reject) => {
                    const watch = new MutationObserver(() => {
                        if (panel.hasAttribute('aria-busy')) return;
                        clearTimeout(alarm);
                        watch.disconnect();
                        resolve();
                    });
                    const alarm = setTimeout(() => {watch.disconnect(); reject(Error(source+' · save timeout'));},15000);
                    watch.observe(panel,{attributes:true,attributeFilter:['aria-busy']});
                });
            }
            require(!details.open && status.textContent.includes('Illustration updated'),status.textContent);
            await loaded();
            require(/^studio-[a-f0-9]{64}$/.test(id()), 'image failed to save');
            require(Math.abs(image.naturalWidth/image.naturalHeight - size) < .01, 'changed aspect ratio');
            intact();
            return id();
        };
        if (saved) {
            const prior = saved[index];
            require(prior.id===id(), 'reopened a different image');
            const field = all.find(el => name(el) === prior.control);
            require(field?.value===prior.value, 'lost '+prior.control+' on reopen');
            results.push(await save());
            continue;
        }
        require(labels.length || colors.length, 'no label or color controls');
        const control = labels[0] || colors[0];
        const title = name(control);
        const palette = colors.map(el=>name(el).replace('Replace ','')).sort();
        if (source==='shelf-922c729a004828fb42c0') {
            // The first three hex values in this source are in a CSS comment.
            // The only painted elements are the curve and the axis.
            require(palette.join(',')==='#3d5a80,#504e49', 'unexpected colors '+palette);
        }
        if (source==='shelf-06d8c39443ee5a931975') {
            // Label 1 is on the hidden animation rail. The first visible
            // card must still use its original parameter index of 1.
            require(title==='Label 2' && control.value==='1', 'hidden label or changed indices');
        }
        if (source==='shelf-802402544019a6cea00b') {
            // A paused animation hides four rank tags in its finished frame.
            require(title==='Label 5' && control.value==='pizza' && !palette.includes('#b3520f'),
                'inactive rank tags or paint');
        }
        if (source==='shelf-7fab36c815b3eaccfc92') require(!palette.includes('#def541'),'clip-path color');
        if (source==='shelf-b1694b7ea35b1445c864') require(!palette.includes('#def416'),'marker color');
        if (source.startsWith('native-')) {
            for (const color of ['#111827','#374151','#ffffff']) require(palette.includes(color),'missing '+color);
            if (source==='native-heating') require(palette.includes('#dc2626'),'missing heating line');
        }
        const original = control.value;
        const value = labels.length ? (original === 'Q7' ? 'K8' : 'Q7') :
            (original === '#f009ba' ? '#004acf' : '#f009ba');
        const key = labels.length ? String(Number(title.replace('Label ',''))-1) : title.replace('Replace ','');
        const baseline = await save();
        open();
        require(control.getClientRects().length && !control.disabled && !control.readOnly, 'inaccessible '+title);
        control.value=value;
        control.dispatchEvent(new Event('input',{bubbles:true}));
        require(id()===baseline, 'changed the original before applying');
        const updated = await save();
        results.push({id:updated, baseline, control:title, value, key, labels:labels.length, colors:colors.length});
    }
    return results;
}
"""


def exercise(browser, width, html, sources, *, verify=False):
    page = browser.new_page(viewport={'width': width, 'height': 860}, has_touch=width < 500,
                            service_workers='block')
    page.set_default_timeout(15000)
    original = [question(key) for key in sources]
    draft = {'title': 'Illustration round trip', 'questions': original}
    images, uploads, errors = {}, [], []
    revision = 0
    page.on('pageerror', lambda ex: errors.append(str(ex)))
    webkit_files = []
    if browser.browser_type.name=='webkit':
        # The WebKit request inspector omits file bytes in multipart data.
        # Copy the exact Blob at fetch time without changing the request.
        page.expose_function('capturePng', lambda data: webkit_files.append(data))
        page.add_init_script('''{
            const send = window.fetch;
            window.fetch = async function(url,options) {
                if (options?.body instanceof FormData &&
                    new URL(url, location.href).searchParams.get('action')==='saveIllustration') {
                    const file=options.body.get('file');
                    const png=await new Promise((resolve,reject)=>{
                        const reader=new FileReader();
                        reader.onload=()=>resolve(reader.result);
                        reader.onerror=()=>reject(reader.error);
                        reader.readAsDataURL(file);
                    });
                    if (!png.startsWith('data:image/png;base64,')) throw Error('Missing PNG data');
                    await window.capturePng(png.split(',')[1]);
                }
                return send.apply(this,arguments);
            };
        }''')

    def local(route):
        nonlocal draft, revision
        req = route.request
        url = urlsplit(req.url)
        if url.netloc != 'studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': draft, 'revision': revision},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'saveIllustration':
                key, png = upload_image(req, webkit_files)
                uploads.append(key)
                images[key] = png
                return route.fulfill(json={'id': key})
            if action == 'autosave':
                payload = req.post_data_json
                assert payload['revision'] == revision
                draft = normalize(payload['draft'])
                revision += 1
                return route.fulfill(json={'revision': revision})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 3, 'seeds': [7], 'html': 'Local preview'}})
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[url.path.rsplit('/', 1)[1][:-4]])
        path = (ROOT/url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file() and path.suffix in ('.css','.js','.json','.png'):
            return route.fulfill(path=path)
        if url.path == '/favicon.ico':
            return route.fulfill(status=204)
        errors.append(url.path)
        return route.abort()

    page.route('**/*', local)
    try:
        page.goto('https://studio.test/course/stemstudio.php')
        controls = page.locator('#studio-draft-questions > fieldset .studio-art details summary',
                                has_text='Edit illustration')
        expect(controls).to_have_count(len(sources), timeout=20000)
        if verify:
            check_frames(page)
        results = page.evaluate(EXERCISE, {'sources': sources, 'saved': None})
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
        assert revision and not errors, errors
        assert uploads == [r[k] for r in results for k in ('baseline','id')]
        for old, new, result in zip(original, draft['questions'], results, strict=True):
            key = old['title']
            assert new['parts'] == old['parts'], (key, 'answer or pin changed')
            assert new['diagram']['source'] == key and new['diagram']['id'] == result['id']
            assert new['diagram']['alt'] == old['diagram']['alt'] and new['diagram']['labels'] == old['diagram']['labels']
            params = new['diagram']['params']
            # PHP emits a list for an object with just key "0".
            if isinstance(params, list):
                params = {str(i): value for i, value in enumerate(params)}
            expected = {**old['diagram'].get('params',{}), result['key']: result['value']}
            assert params == expected, (key, result, params)
            result['pixels'] = changed_pixels(images[result['baseline']], images[result['id']])
            assert result['pixels'] >= 5, (key, 'no visible change', result)
        page.reload()
        expect(controls).to_have_count(len(sources), timeout=20000)
        second = page.evaluate(EXERCISE, {'sources': sources, 'saved': results})
        assert uploads[len(sources)*2:] == second and not errors, errors
        expected = [item['id'] for item in results]
        if second != expected:
            # WebKit can rasterize the edges of a stretched caption one
            # shade differently on reload. Allow only sub-threshold changes
            # within 0.1% of the pixels. Chromium remains byte-for-byte exact.
            assert browser.browser_type.name=='webkit', (sources,expected,second)
            expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
            for old,new,first,last in zip(original,draft['questions'],expected,second,strict=True):
                if first==last:
                    continue
                assert old['parts']==new['parts'] and new['diagram']['id']==last, old['title']
                before,after=map(white_background,(images[first],images[last]))
                assert before.size==after.size
                diff=ImageChops.difference(before,after)
                r,g,b=diff.split()
                histogram=ImageChops.lighter(r,ImageChops.lighter(g,b)).histogram()
                assert not sum(histogram[16:]) and sum(histogram[1:])*1000<=before.width*before.height, (
                    old['title'],diff.getbbox(),diff.getextrema())
                print('WebKit edge antialiasing',old['title'],sum(histogram[1:]),'pixels',flush=True)
        return results
    finally:
        page.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('ids', nargs='*')
    parser.add_argument('--batch', type=int, default=15)
    args = parser.parse_args()
    all_ids = catalog()
    sources = args.ids or all_ids
    assert len(sources)==len(set(sources)) and set(sources)<=set(all_ids)
    assert 1 <= args.batch <= 100
    engine, width = os.environ.get('BROWSER','chromium'), int(os.environ.get('WIDTH','1180'))
    html = page_html()
    results = []
    with sync_playwright() as pw:
        browser = getattr(pw,engine).launch()
        for i in range(0,len(sources),args.batch):
            results.extend(exercise(browser,width,html,sources[i:i+args.batch],verify=i==0))
            print(f'{engine} {width}px · {len(results)}/{len(sources)} saved and reopened', flush=True)
        browser.close()
    labels = sum(r['labels']>0 for r in results)
    print(f'{sum(r["labels"] for r in results)} caption fields and '
          f'{sum(r["colors"] for r in results)} color controls')
    print(f'{labels} label edits, {len(results)-labels} color edits, '
          f'{sum(r["colors"]>0 for r in results)} with color controls. '
          f'Minimum changed pixels {min(r["pixels"] for r in results)}. '
          f'{len(results)*3} PNGs and {len(results)*2} pinned answers passed.')


if __name__ == '__main__':
    main()
