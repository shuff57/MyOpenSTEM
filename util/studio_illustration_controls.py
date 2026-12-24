"""Calibrate only exceptions to the Studio vector editor's normal visibility rules.

After refreshing the shelf catalog run python3 util/studio_illustration_controls.py.
Use --check to repeat the measurements and compare without writing. Requires the
same Playwright Chromium installation as studio_catalog.py. No external requests.
"""
import argparse
import hashlib
import json
from pathlib import Path

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
FOLDER = ROOT / 'img/studio'
OUTPUT = FOLDER / 'illustration-frames.json'
MODULE = ROOT / 'javascript/stemstudio-illustration-controls.js'

# Always test the original source. Existing draft labels, answers and PNGs
# are never used as inputs. Compare the production SVG renderer against
# itself, in the same browser, with exactly one setting changed at a time.
MEASURE = r"""
async data => {
    const {illustrationControls,illustrationText,illustrationUrl} = window.controls;
    const svg = new DOMParser().parseFromString(data,'image/svg+xml').documentElement;
    if (svg.localName!=='svg') throw Error('Invalid SVG');
    const defaults = illustrationControls(svg);
    const labels = illustrationText(svg);
    const colors = [...new Set(data.replace(/\/\*[\s\S]*?\*\/|url\([^)]*\)/gi,'')
        .match(/#[a-f0-9]{6}\b/ig)||[])];
    const canvas = document.createElement('canvas');
    canvas.width = Number(svg.getAttribute('width'));
    canvas.height = Number(svg.getAttribute('height'));
    const ctx = canvas.getContext('2d',{willReadFrequently:true});
    async function pixels(params) {
        const image = new Image();
        image.src = illustrationUrl(svg.cloneNode(true),params);
        await image.decode();
        ctx.fillStyle = '#fff';
        ctx.fillRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(image,0,0);
        return new Uint32Array(ctx.getImageData(0,0,canvas.width,canvas.height).data.buffer);
    }
    const baseline = await pixels({});
    const differs = async key => {
        const value = typeof key === 'string' ? (key==='#f009ba'?'#156196':'#f009ba') :
            (labels[key].textContent==='Q7'?'K8':'Q7');
        const edited = await pixels({[key]:value});
        return edited.some((pixel,i)=>pixel!==baseline[i]);
    };
    const settings = [...labels.keys(),...colors];
    const hidden=[], visible=[];
    for (let i=0; i<settings.length; i+=5) {
        const group=settings.slice(i,i+5);
        const changed=await Promise.all(group.map(differs));
        group.forEach((key,j)=>{
            if (typeof key==='number') {
                if (!changed[j]) hidden.push(key);
            } else if (changed[j]) visible.push(key);
        });
    }
    if (labels.length===hidden.length && !visible.length) throw Error('No visible control');
    if (JSON.stringify(defaults.hidden)===JSON.stringify(hidden) &&
        defaults.colors.length===visible.length && defaults.colors.every(key=>visible.includes(key))) return null;
    return {hidden,colors:visible};
}
"""


def measure():
    files = sorted((FOLDER/'sources').glob('*.json'))
    assert files
    records = {}
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        page = browser.new_page(color_scheme='light', reduced_motion='reduce', service_workers='block')
        page.route('**/*', lambda route: route.abort())
        page.evaluate("""async code=>{
            window.controls=await import('data:text/javascript;charset=utf-8,'+encodeURIComponent(code));
        }""", MODULE.read_text())
        for i, path in enumerate(files, 1):
            raw = json.loads(path.read_text())
            try:
                record = page.evaluate(MEASURE, raw)
            except Exception as error:
                raise RuntimeError(f'Cannot determine controls for {path.stem}') from error
            if record:
                records[path.stem] = {'sha256': hashlib.sha256(raw.encode()).hexdigest(), **record}
            if i % 100 == 0 or i == len(files):
                print(f'{i}/{len(files)} illustrations, {len(records)} exceptions', flush=True)
        browser.close()
    return records


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    options = parser.parse_args()
    results = measure()
    if options.check:
        if json.loads(OUTPUT.read_text()) != results:
            raise SystemExit('Update illustration-frames.json with util/studio_illustration_controls.py')
    else:
        OUTPUT.write_text('{\n' + ',\n'.join(
            json.dumps(key)+':'+json.dumps(value, separators=(',',':')) for key,value in results.items()
        ) + '\n}\n')
