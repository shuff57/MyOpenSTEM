"""Eight independently checked CHEM 11 drawings through a disposable class.

python3 -B tests/stemstudio_book_diagram_classroom.py --image <local NAS image> --width 320
Needs local Playwright, Pillow and the offline images used by stemstudio_player.
The exercises isolate one graded field per drawing from the multi-part starters.
"""
import argparse
from base64 import b64decode, b64encode
from hashlib import sha256
from io import BytesIO
import json
import re
from subprocess import check_output

from PIL import Image, ImageChops
from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import ROOT, classroom, container, login
from stemstudio_vector_classroom import action, button, pixels as canvas_pixels, same_image


# Changed SVG digests were obtained by independently running the pinned
# book's recipes on its manifest, outside Studio, before testing the port.
REVISION = 'aa7d3563c8f84d1204f0d3d4d90fa053b5c998c8'
CASES = {
    'molecular-prefixes': dict(
        raster='2e4fa58b02c4569ce79f374f3951775ce27a95ea963ffa3c192b3c3c61600cf5',
        original='0cac1dd43c71f286febe768907b7374278ee6e084df7d9d248ee1336636539e7',
        params=dict(right_second=5, right_name='dinitrogen pentoxide'),
        digest='084a3b6e05734076a736efe02fa5a33c4290e63a09530f0964a6ecff4bdbefe0',
        prompt='How many oxygen atoms are in eleven molecules of the compound shown on the right?',
        old='44', answer=str(11*5), word='dinitrogen pentoxide'),
    'acid-name-patterns': dict(
        raster='e6128908d2d0385e055ffd2c336fd73389c84c0aadae559bccafd42e9edf4ab6',
        original='920e9005007d041e66135d60e4ee1f2f7eccb2ea17bb8ee433a3c95890462931',
        params=dict(anion_1_from='nitrate', anion_1_name='nitric acid'),
        digest='970322d023d2d192c76fa850f9832c48588b4ed5544dbd43866151ad87952cd2',
        prompt='The first anion listed under the lower heading gives the acid with formula ___. '
               'Use ordinary digits and omit the state symbol.',
        old='H2SO4', answer='HNO3', word='nitric acid'),
    'thermal-equilibrium': dict(
        raster='e61bdb9ee92b2c058741761588fe9f84e579b0b92815a737a40693ccde7ec70b',
        original='2dfb086b25298fcff3083cfeebf65ad571e6bf393d1b400055b2d18dce74019c',
        params=dict(before_note='Unequal temperatures', warm='Hot'),
        digest='6369a2b31f777be8e1ac97309031501f8deb6d56efafbbd2e7ead781804ed916',
        prompt='The two blocks have equal constant heat capacities and start at 62 °C and 20 °C. '
               'No energy escapes. What final temperature in °C do they share?',
        old='41', answer=str((62+20)//2), word='unequal temperatures', gap='Warm block', stale=('warm','High'),
        alt='The Hot and Cool blocks have unequal temperatures. Heat flows from Hot to Cool until their temperatures match.'),
    'mass-moles-entities': dict(
        raster='72f7dc940bd503c3655efd478a8df42ee4a7b23adac60d8728dbd8064f46db2b',
        original='79447e39796e1cf90b50becf99321a13af3572d03aace833e92e51cf85108bc0',
        params=dict(count_unit='particles'),
        digest='ac3d65c292fa4d83a3c67107306d86c15707c1061726c2c60188a34dceb29345',
        prompt='Use the conversion map with 0.30 mol of helium atoms and 6.0 × 10²³ particles per mole. '
               'Give the particle count in units of 10²² particles.',
        old='18', answer=str(3*6), word='particles'),
    'limiting-particle-counts': dict(
        raster='f8f677c7497474869c361ebe037e060eb780f97622a49ebff8af44bf0804d014',
        original='f17d072f01741e83e6de0a22c66f2f50dcfa6e52f8c4d2a2d42bd7f2b8a39b6b',
        params=dict(halogen='Br', excess='Halogen'),
        digest='ec34ade92292c129dcc3ae9a60dafb942ad2dde85d2f0ab558a5552c0dd55cc6',
        prompt='For seven identical reactions as shown, how many unreacted halogen molecules remain in all?',
        old='0', answer=str(7*(6-4)), word='hydrogen bromide'),
    'valence-transfer': dict(
        raster='123c2c4a019f3da4ad4760132f2c51969f53c26ce7ddb4a280d748831acd86c4',
        original='2bb38bae37defee9994ae179decd8c0b0b520ca9e2dbff574aba27419c398a80',
        params=dict(metal='K', nonmetal='F'),
        digest='dd47147971d27d49238880bac3cff6094aafac7ee407a168c2033352340f30f8',
        prompt='Use atomic numbers Na = 11 and K = 19. How many electrons are in two of the metal ions shown, in total?',
        old='20', answer=str(2*(19-1)), word='potassium', pin=dict(x=49, y=80, width=25)),
    'dilution-comparison': dict(
        raster='bf6437742b3ed920e517350dd640eaf138d4972471685288c365ea9079e55d35',
        original='37503e8186eed3138854ad77317e3d5982f5dd9cf01f5097a0a65c6a475bc92e',
        params=dict(factor='1.5', solute='copper sulfate'),
        digest='ff4a6df1994bfc4a38087bfc1de3914abbc494eab84d6b58f1231d896cb8c2b0',
        prompt='A 0.48 mol/L stock is diluted to twice the original volume. Give the new concentration in mmol/L.',
        new_prompt='A 0.48 mol/L stock is diluted to 1.5 times the original volume. Give the new concentration in mmol/L.',
        old='240', answer=str(480*2//3), word='copper sulfate', pin=dict(x=50, y=20, width=25),
        gap='Volume factor', stale=('solute','copper chloride'),
        alt='Adding solvent increases the solution volume to 1.5 times the original volume. The same amount of copper sulfate remains.'),
    'boyle-comparison': dict(
        raster='3075b9561642856030a4d375578c7688a9010e9ba86dbcfa9dc8c04e7ec6def0',
        original='5f3272d5c6a0b918bf9b098e68882dc1c45f9b71fd2342bcad3720f918b47d0e',
        params=dict(right='Pressure vs. 1/V'),
        digest='6f7cd0ed99d0117023c55f0d84229489178f9f0306e8da7fd6a87da6e9dfaa73',
        prompt='Use the straight line for a fixed amount of gas at constant temperature. '
               'The pressure is 63 kPa at 0.80 L. What is the pressure in kPa at 0.30 L?',
        old='168', answer=str(63*8//3), word='reciprocal', gap='Right graph', pin=dict(x=40, y=36, width=25),
        stale=('right','Pressure vs. V⁻¹'),
        alt='At fixed temperature and amount, pressure falls as volume increases. The right graph shows pressure vs. 1/V rising linearly from the origin.'),
}
PRIVATE = re.compile(r'bookRecipe|bookReview|private classroom|\.figure\.json', re.I)


def references():
    # Obtain the SVGs from local code, trust them only after matching the
    # frozen book bytes. No Studio rendering or draft helper is involved.
    script = """
        import {readFileSync as read} from 'node:fs';
        import {entries} from './javascript/stemstudio-book-catalog.js';
        import * as wasm from './javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm.js';
        import {initialValues} from './javascript/bookshelf/c4f4890232/controls.js';
        const [revision,cases]=JSON.parse(read(0,'utf8'));
        const {drawFor,generatorParams,recipeSchema,recipeAlt,applyRecipe}=
            await import('./javascript/bookshelf/'+revision.slice(0,10)+'/recipes.js');
        wasm.initSync({module:read('./javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm_bg.wasm')});
        const results=[];
        for (const [slug,test] of Object.entries(cases)) {
            const {recipe,generator,cls,title,alt}=entries.find(f=>f.slug===slug);
            results.push([{},test.params].map(params=>{
                const {values}=initialValues(recipeSchema(recipe),params);
                const raw=drawFor(wasm,recipe,generator,JSON.stringify(generatorParams(recipe,values)));
                return applyRecipe(recipe,raw,{cls,title,alt:recipeAlt(recipe,values,alt)},values);
            }));
        }
        console.log(JSON.stringify(results));
    """
    pairs=json.loads(check_output(['node','--input-type=module','-e',script],cwd=ROOT,
                                  input=json.dumps([REVISION,CASES]).encode()))
    for (slug,c),pair in zip(CASES.items(),pairs,strict=True):
        assert [sha256(s.encode()).hexdigest() for s in pair]==[c['original'],c['digest']],slug
    return pairs


def reference_image(page, svg):
    # The book's print layout uses the static state. Chromium decodes the
    # initial frame even under reduced motion. Remove the animation media
    # rules explicitly after checking the unmodified source digest.
    svg=re.sub(r'^@media screen.*$', '', svg, flags=re.M)
    data=page.evaluate("""async source=>{
        const img=new Image();
        img.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(source);
        await img.decode();
        const canvas=document.createElement('canvas');
        canvas.width=2*img.naturalWidth; canvas.height=2*img.naturalHeight;
        const ctx=canvas.getContext('2d');
        ctx.fillStyle='white'; ctx.fillRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(img,0,0,canvas.width,canvas.height);
        return canvas.toDataURL('image/png').split(',')[1];
    }""",svg)
    return Image.open(BytesIO(b64decode(data))).convert('RGB')


def pixels(node,size):
    # WebKit can resolve decode() before the first paint. In that interval
    # a canvas copy can be completely black even for a correct, loaded PNG.
    # Require a stable source across two frames and compare each local
    # preview blob independently with the full, visible raster.
    blob=node.evaluate("""async img=>{
        await img.decode();
        const src=img.currentSrc;
        await new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)));
        if (!src || !img.complete || src!==img.currentSrc) throw Error('Picture changed during display');
        if (!src.startsWith('blob:'+location.origin+'/')) return null;
        const file=await (await fetch(src)).blob();
        return new Promise((done,fail)=>{
            const reader=new FileReader();
            reader.onload=()=>done(reader.result.split(',')[1]);
            reader.onerror=fail;
            reader.readAsDataURL(file);
        });
    }""")
    result=canvas_pixels(node,size)
    if blob:
        same_image(result,Image.open(BytesIO(b64decode(blob,validate=True))).convert('RGB'))
    return result


def questions():
    samples=json.loads(check_output(['node','--input-type=module','-e',
        "import {bookTopics} from './javascript/stemstudio-book-topics.js';"
        "console.log(JSON.stringify(bookTopics().map(t=>t.question)))"],cwd=ROOT))
    assert len(samples)==13
    originals,questions=[],[]
    for slug,c in CASES.items():
        starter,=(s for s in samples if s['diagram']['id']=='book-chem-11-'+slug)
        originals.append(starter)
        diagram=starter['diagram']
        item=dict(title='Private classroom '+slug,prompt=c['prompt'],points=1,diagram=diagram)
        if '___' in c['prompt']:
            item.update(type='string',blankanswer=c['old'])
        else:
            item.update(type='number',number=c['old'],tolerance='0')
        if 'pin' in c:
            item['pin']=c['pin']
        questions.append(item)
    return originals,questions


def teacher_edits(page,base,route):
    page.bring_to_front()
    page.emulate_media(reduced_motion='reduce')
    page.goto(base+'/course/stemstudio.php?'+route)
    api=base+'/course/stemstudio-api.php?'+route+'&action='
    def call(name,body=None):
        result=page.request.fetch(api+name,method='POST' if body is not None else 'GET',data=body,
            headers={'X-STEM-STUDIO':page.locator('#stem-studio').get_attribute('data-token')})
        assert result.ok,(name,result.status)
        return result.json()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        return call('load')['draft']['document']['questions']

    cards=page.locator('#studio-draft-questions > fieldset')
    window=page.locator('.studio-book-editor')
    review=window.get_by_label('I checked the student picture and description')
    description=window.get_by_label('Image description for students')
    apply=button(window,'Apply figure')
    preview=window.locator('.studio-edit-preview img')

    def editor(card):
        card.locator('[data-textbook-edit]').click()
        expect(review).to_be_enabled(timeout=45000)
        expect(apply).to_be_disabled()
        assert window.evaluate('d=>d.scrollWidth<=d.clientWidth+1')

    def control(key):
        return window.locator(f'.studio-book-inputs [name="{key}"]')

    def rendered():
        # Chromium may defer canvas.toBlob for just over five seconds
        # under load. Use the same bounded wait as the classroom page.
        expect(window.locator('.studio-book-pending')).to_have_count(0,timeout=15000)
        expect(window.locator('.studio-error')).to_have_count(0)

    def change(c):
        for key,value in c['params'].items():
            field=control(key)
            if field.evaluate("e=>e.tagName==='SELECT'"):
                field.select_option(value)
            else:
                field.fill(str(value))
        expect(review).not_to_be_checked()
        rendered()
        expect(apply).to_be_disabled()

    def check_settings(c,target):
        for key,value in c['params'].items():
            expect(control(key)).to_have_value(str(value))
        rendered()
        same_image(pixels(preview,target.size),target)
        assert window.evaluate('d=>d.scrollWidth<=d.clientWidth+1')

    # First use the real supplied questions. Export only the teacher's new
    # picture. Cancelling must leave each supplied question unchanged.
    starters,items=questions()
    call('autosave',dict(revision=0,draft=dict(title='Textbook starters',questions=starters)))
    page.reload()
    expect(cards).to_have_count(8)
    images,originals,files=[],[],[]
    for i,((slug,c),pair) in enumerate(zip(CASES.items(),references(),strict=True)):
        original,target=(reference_image(page,s) for s in pair)
        # The bundled PNG is produced once with Chromium. Pin its decoded
        # RGB bytes independently of the current browser's text renderer.
        board=pixels(cards.nth(i).locator('.studio-board img'),original.size)
        assert sha256(board.tobytes()).hexdigest()==c['raster'],slug
        editor(cards.nth(i))
        same_image(pixels(preview,original.size),original)
        review.check()
        change(c)
        check_settings(c,target)
        assert ImageChops.difference(original,target).getbbox(),slug
        if 'gap' in c:
            expect(window).to_contain_text(c['gap'])
            expect(review).to_be_disabled()
            # Merely touching the supplied text cannot replace review.
            description.fill(description.input_value()+' ')
            expect(review).to_be_disabled()
            description.fill(c['alt'])
            review.check()
            # A description checked for one edit must not authorize another.
            key,value=c['stale']
            control(key).fill(value)
            rendered()
            expect(review).not_to_be_checked()
            expect(review).to_be_disabled()
            expect(apply).to_be_disabled()
            # Adding whitespace leaves the earlier description unchanged
            # in the actual trimmed text that would be sent to students.
            description.fill(c['alt']+'  ')
            expect(review).to_be_disabled()
            expect(apply).to_be_disabled()
            expect(button(window,'Download figure JSON')).to_be_disabled()
            control(key).fill(c['params'][key])
            check_settings(c,target)
            description.fill(c['alt'])
        else:
            assert c['word'] in description.input_value().lower(),slug
        alt=description.input_value()
        assert alt!=starters[i]['diagram']['alt']
        review.check()
        with page.expect_download() as export:
            button(window,'Download figure JSON').click()
        contents=export.value.path().read_bytes()
        file=json.loads(contents)
        assert file['recipe']==slug and file['params']==c['params'] and file['alt']==alt
        assert not {'parts','prompt','number','blankanswer','pin','answers'}.intersection(file)
        button(window,'Cancel').click()
        expect(window).to_have_count(0)
        images.append(target)
        originals.append(original)
        files.append((contents,alt))
    assert saved()==starters

    # Import those exact bytes into one-field exercises. File descriptions
    # are untrusted until the teacher reviews them in the editor.
    call('autosave',dict(revision=1,draft=dict(title='Chemistry practice',questions=items)))
    page.reload()
    expect(cards).to_have_count(8)
    for i,(slug,c) in enumerate(CASES.items()):
        card=cards.nth(i)
        contents,alt=files[i]
        with page.expect_file_chooser() as chooser:
            button(card,'Open figure JSON').click()
        chooser.value.set_files(dict(name='private-classroom.figure.json',mimeType='application/json',buffer=contents))
        expect(preview).to_be_visible(timeout=45000)
        if slug=='molecular-prefixes':
            expect(window).to_contain_text('Changing a formula does not update the typed compound name')
        check_settings(c,images[i])
        expect(apply).to_be_disabled()
        if description.input_value()!=alt:
            window.locator('details summary').filter(has_text='description').click()
            button(window,'Use file description').click()
        expect(description).to_have_value(alt)
        if 'pin' in c:
            expect(window.get_by_label('Move answers below the picture')).not_to_be_checked()
        review.check()
        with action(page,'saveIllustration') as sent, action(page,'autosave'):
            apply.click()
        item=saved()[i]
        diagram=item['diagram']
        assert sent.value.json()['id']==diagram['id'] and diagram['alt']==alt and diagram['bookReview']
        if slug=='molecular-prefixes':
            expect(card.locator('.studio-book-review')).to_contain_text('Check both names against the formulas')
        assert diagram['bookRecipe']==dict(book='chem-11',revision=REVISION,slug=slug,params=c['params'])
        assert item.get('pin')==c.get('pin') and item.get('number',item.get('blankanswer'))==c['old']
        same_image(pixels(card.locator('.studio-board img'),images[i].size),images[i])
        print(slug,'source, edited pixels and figure file verified',flush=True)

    held=saved()
    result=call('check',dict(draft=dict(title='Chemistry practice',questions=held)))
    assert len(result['checks'])==8 and all('textbook' in r.get('error','').lower() for r in result['checks'])
    page.reload()
    for i,(slug,c) in enumerate(CASES.items()):
        card=cards.nth(i)
        editor(card)
        check_settings(c,images[i])
        expect(description).to_have_value(held[i]['diagram']['alt'])
        button(window,'Reset to textbook').click()
        rendered()
        same_image(pixels(preview,originals[i].size),originals[i])
        change(c)
        check_settings(c,images[i])
        button(window,'Cancel').click()
        assert saved()[i]==held[i]
        if 'new_prompt' in c:
            with action(page,'autosave'):
                card.get_by_label('Prompt',exact=True).fill(c['new_prompt'])
        if c['old']!=c['answer']:
            with action(page,'autosave'):
                card.get_by_label('Correct text' if '___' in c['prompt'] else 'Correct number',exact=True).fill(c['answer'])
        with action(page,'autosave'):
            button(card,'I checked this figure and its answers').click()
        item=saved()[i]
        assert not item['diagram'].get('bookReview') and item.get('number',item.get('blankanswer'))==c['answer']
        assert item['prompt']==c.get('new_prompt',c['prompt']) and item.get('pin')==c.get('pin')
    final=saved()
    with action(page,'check') as checked:
        page.locator('#studio-check').click()
    checks=checked.value.json()['checks']
    assert len(checks)==8 and all('error' not in r for r in checks)
    with action(page,'publish') as published:
        page.locator('#studio-publish').click()
    ids=published.value.json()['saved']['document']['published']
    assert len(set(ids))==8
    for qid,item in zip(ids,final,strict=True):
        source=call('copyPublished',dict(id=qid))['question']
        assert source['diagram']==item['diagram'] and source.get('pin')==item.get('pin')
    return images,final


def paper_images(app,worksheet,images):
    # Below-picture questions retain exactly the edited PNG. For on-picture
    # answers the printer rescales the art and substitutes a dot and number.
    # Compare those three to a direct GD resize in the same offline image.
    posted=[]
    for c,image in zip(CASES.values(),images,strict=True):
        if 'pin' in c:
            data=BytesIO()
            image.save(data,format='PNG')
            posted.append(b64encode(data.getvalue()).decode())
    resize=r"""
    foreach (json_decode(stream_get_contents(STDIN),true) as $bytes) {
        $source=imagecreatefromstring(base64_decode($bytes,true));
        $w=imagesx($source); $h=imagesy($source);
        $scale=min(1500/$w,720/$h);
        $dw=round($scale*$w); $dh=round($scale*$h);
        $canvas=imagecreatetruecolor($dw+72,$dh+72);
        imagefill($canvas,0,0,0xffffff);
        imagecopyresampled($canvas,$source,36,36,0,0,$dw,$dh,$w,$h);
        ob_start();
        imagepng($canvas);
        echo base64_encode(ob_get_clean()),"\n";
    }
    """
    plain=iter(container('run','--pull=never','--network=none','--rm','-i','--entrypoint','php',
                         app,'-r',resize,data=json.dumps(posted)).stdout.splitlines())
    paper=[]
    for item,image,c in zip(worksheet['questions'],images,CASES.values(),strict=True):
        key,=re.findall(r'#stem-worksheet-figure-([a-f0-9]{64})',item['html'])
        data=b64decode(worksheet['figures'][key]['data'],validate=True)
        assert sha256(data).hexdigest()==key
        marked=Image.open(BytesIO(data)).convert('RGB')
        if 'pin' in c:
            source=Image.open(BytesIO(b64decode(next(plain)))).convert('RGB')
            assert marked.size==source.size
            x=36+round((marked.width-73)*c['pin']['x']/100)
            y=36+round((marked.height-73)*c['pin']['y']/100)
            assert marked.getpixel((x,y))==(0,0,0)
            left,top,right,bottom=ImageChops.difference(source,marked).getbbox()
            assert x-95<=left<x<right<=x+95 and y-95<=top<y<bottom<=y+95
        else:
            same_image(image,marked)
        paper.append(marked)
    return paper


def print_checks(teacher,app,images):
    teacher.locator('[data-tab="worksheet"]').click()
    with action(teacher,'worksheetSource'):
        teacher.locator('#studio-load-sheet').click()
    teacher.locator('.studio-worksheet-exports summary').click()
    with teacher.expect_download(timeout=30000) as exported:
        teacher.locator('#studio-download').click()
    contents=exported.value.path().read_bytes()
    assert not PRIVATE.search(contents.decode())
    with action(teacher,'openWorksheet') as opened:
        teacher.locator('#studio-import').set_input_files(dict(name='local.worksheet.json',
            mimeType='application/json',buffer=contents))
    worksheet=opened.value.json()['worksheet']
    paper=paper_images(app,worksheet,images)
    for output in ('print','key'):
        with teacher.expect_popup() as popup:
            teacher.locator('#studio-'+output).click()
        page=popup.value
        try:
            records=page.locator('.worksheet-question')
            expect(records).to_have_count(8)
            page.emulate_media(media='print')
            page.wait_for_load_state()
            assert not PRIVATE.search(page.content())
            for i,c in enumerate(CASES.values()):
                item=records.nth(i)
                picture=item.locator('img')
                expect(picture).to_be_visible()
                same_image(paper[i],pixels(picture,paper[i].size))
                answer=item.locator('.worksheet-answer')
                if output=='print':
                    expect(answer).to_have_count(0)
                    assert '____' in item.inner_text() and not revealed(c,item.inner_text())
                else:
                    expect(answer).to_be_visible()
                    assert revealed(c,answer.inner_text()),i
        finally:
            page.close()


def revealed(case,text):
    return re.search(r'\b'+re.escape(case['answer'])+r'\b',text,re.I)


def public_response(response,hidden):
    assert response.ok and not PRIVATE.search(response.text())
    questions=response.json()['questions']
    for q in (questions.values() if isinstance(questions,dict) else questions):
        if q and hidden:
            assert 'ans' not in q.get('jsparams',{}),'Unreleased response exposed the answer key'


def student_attempt(page,base,route,images,final):
    page.bring_to_front()
    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r:'startassess.php' in r.url) as response:
        page.get_by_role('button',name=re.compile('^Start')).first.click()
    public_response(response.value,True)
    for i,(slug,c) in enumerate(CASES.items()):
        if i:
            page.get_by_role('link',name=re.compile('Next question',re.I)).first.click()
        diagram=final[i]['diagram']
        img=page.locator('img[src*="'+diagram['id']+'"]:visible')
        expect(img).to_have_attribute('alt',diagram['alt'])
        # Check both the file the learner receives and the visible picture.
        # Let a question transition paint before copying the decoded pixels.
        url=base+'/assessment/qimages/'+diagram['id']+'.png'
        assert img.evaluate('img=>img.currentSrc.split("?")[0]')==url,slug
        asset=page.request.get(url,max_redirects=0)
        assert asset.ok and 'studio-'+sha256(asset.body()).hexdigest()==diagram['id'],slug
        same_image(images[i],Image.open(BytesIO(asset.body())).convert('RGB'))
        delta=ImageChops.difference(images[i],pixels(img,images[i].size))
        assert delta.getbbox() is None,(slug,delta.getbbox(),delta.getextrema())
        field=page.locator('input[name^=qn]:visible')
        expect(field).to_have_count(1)
        field.scroll_into_view_if_needed()
        expect(field).to_have_value('')
        bounds=field.evaluate("""e=>{
            const pin=e.closest('.studio-answer-pin');
            const b=(pin||e).getBoundingClientRect();
            return [b.left,b.top,b.right,b.bottom,pin?.style.left,pin?.style.top];
        }""")
        x,y,r,b,left,top=bounds
        rect=img.bounding_box()
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),slug
        assert -1<=x<r<=page.viewport_size['width']+1,slug
        if 'pin' in c:
            assert [left,top]==[str(c['pin'][k])+'%' for k in ('x','y')]
            # Check the entire pin including its printed number and padding
            # over the actual edited pixels at this viewport.
            box=(round((x-rect['x'])*images[i].width/rect['width']),
                 round((y-rect['y'])*images[i].height/rect['height']),
                 round((r-rect['x'])*images[i].width/rect['width']),
                 round((b-rect['y'])*images[i].height/rect['height']))
            assert min(pair[0] for pair in images[i].crop(box).getextrema())>=240,(slug,box)
        else:
            assert not left and y>=rect['y']+rect['height']-1,slug
        assert not revealed(c,page.locator('body').inner_text()+' '+diagram['alt']),slug
        wrong=c['old'] if c['answer']!=c['old'] else str(int(c['answer'])+1)
        for entry,expected in [(wrong,0),(c['answer'],1)]:
            field.fill(entry)
            with page.expect_response(lambda response:'scorequestion.php' in response.url) as score:
                page.get_by_role('button',name='Submit Question').click()
            public_response(score.value,expected==0)
            expect(page.locator('.scoreresult:visible').first).to_contain_text(
                re.compile(rf'Score on last try: \u2068?{expected}\u2069? of \u2068?1'))
        print(slug,'on image' if 'pin' in c else 'below image','0/1 then 1/1',flush=True)
    assert not page.evaluate("performance.getEntriesByType('resource').some(e=>e.name.includes('.wasm'))")


def exercise(browser,base,seed,width,app):
    errors=[]
    route='cid={cid}&aid={aid}'.format(**seed)
    teacher,student=[login(browser,base,seed['users'][role],width,errors,touch=width<500)
                     for role in ('teacher','student')]
    for page in (teacher,student):
        page.set_default_timeout(15000)
    images,final=teacher_edits(teacher,base,route)
    print_checks(teacher,app,images)
    student_attempt(student,base,route,images,final)
    teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2]))
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 8/8')
    assert not errors,errors
    print(browser.browser_type.name,width,'eight figure checks, student and key prints, gradebook 8/8 passed')


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image',required=True)
    parser.add_argument('--browser',choices=['chromium','firefox','webkit'],default='chromium')
    parser.add_argument('--width',type=int,default=1180)
    args=parser.parse_args()
    with classroom(args.image) as (base,seed),sync_playwright() as pw:
        browser=getattr(pw,args.browser).launch()
        try:
            exercise(browser,base,seed,args.width,args.image)
        finally:
            browser.close()


if __name__=='__main__':
    try:
        main()
    except PlaywrightError as error:
        raise RuntimeError(str(error).split('Call log:',1)[0].strip()) from None
