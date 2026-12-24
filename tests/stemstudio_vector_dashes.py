"""Offline Poppler → editable dashes → private SQLite draft → student PNG.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_dashes.py
"""
from base64 import b64encode
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_preview import ROOT, fixture
import stemstudio_vector_pages as pages

# One page of original line samples. Include a pale grid, reversed
# direction, odd cycles, dots, uniform shrink, a solid line and a rotation.
LINES = b"""0.76 G 1.5 w
[4 3] 1 d 78 298 m 374 298 l S
0.2 G [4 3] 0 d 374 271 m 78 271 l S
[3] 0 d 78 242 m 374 242 l S
[4 1 2] 6 d 78 210 m 374 210 l S
[0 6] 0 d 1 J 78 180 m 374 180 l S
q .5 0 0 .5 0 0 cm [9 3] 6 d 156 300 m 748 300 l S Q
[2 3] 4 d 78 129 m 374 129 l S
[] 0 d 0 J 78 110 m 374 110 l S
q 0 1 -1 0 425 90 cm [5 4] 1 d 10 0 m 220 0 l S Q
"""

PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require $argv[1].'/includes/stemstudioauthor.php';
$data=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
if ($data===null) {
    require 'includes/stemstudiovector.php';
    $file=$argv[1].'/lines.pdf';
    $result=[stemStudioPdfDrawing($file,1,[200,320,1600,960],[2000,1600]),stemStudioCropPreview($file,1)['png']];
} elseif (is_string($data)) {
    if (dirname((new ReflectionFunction('stemStudioSaveImage'))->getFileName())!==$argv[1].'/includes')
        throw new Exception('Expected the temporary image directory');
    $result=stemStudioSaveImage(base64_decode($data,true));
} else {
    $CFG['GEN']['filesigsecret']=[random_bytes(32)];
    $myrights=40;
    $imasroot='';
    $_SERVER['HTTP_HOST']='localhost';
    $_SERVER['REMOTE_ADDR']='127.0.0.1';
    $_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
    $db=new PDO('sqlite::memory:');
    $db->exec("CREATE TABLE imas_stemstudio (
        assessmentid INT, ownerid INT, kind TEXT, revision INT, document TEXT, modified INT);
        INSERT INTO imas_stemstudio VALUES (1,2,'draft',1,'{}',0)");
    $item=['type'=>'string','title'=>'Segments','points'=>1,'prompt'=>'Name the eighth sample. ___',
        'blankanswer'=>'SampleEight','diagram'=>$data,'worksheetImport'=>true,'approved'=>true];
    stemStudioSave($db,1,2,'draft',1,stemStudioNormalizeDraft(['questions'=>[$item]]));
    $saved=stemStudioLoad($db,1,2,'draft')['document']['questions'][0];
    $q=stemStudioCompileQuestion($saved,true);
    $view=stemStudioRender($db,$q,7,true,false);
    $scores=[];
    foreach (['SampleEight','SampleSeven'] as $answer) {
        $_POST=['qn0'=>$answer];
        $score=stemStudioStandalone($db,$q,7,true)->scoreQuestion(0);
        if (!empty($score['errors'])) throw new RuntimeException(json_encode($score['errors']));
        $scores[]=$score['raw'][0];
    }
    $result=[$saved['diagram'],$view['html'],$scores];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
"""

CHECK = r"""async ([module,edit,drawing,png])=>{
    const {drawVector,hitVector,compareVector}=await import(module);
    const {editVector,reopenVector}=await import(edit);
    const node=(tag,text,parent)=>{
        const el=document.createElement(tag);
        if (text) el.textContent=text;
        parent?.append(el);
        return el;
    };
    const original=node('canvas'), canvas=node('canvas'), src=new Image();
    src.src='data:image/png;base64,'+png;
    await src.decode();
    original.width=drawing.width;
    original.height=drawing.height;
    original.getContext('2d').drawImage(src,-200,-320);
    drawVector(canvas,drawing);
    const ink=compareVector(original,canvas);
    if (Math.min(ink.recall,ink.precision)<.99) throw Error('Different PDF and drawing '+JSON.stringify(ink));
    const white=(c,x,y)=>c.getContext('2d').getImageData(x,y,1,1).data[0]>224;
    // Probe centers of visible segments and real gaps. A blanket solid
    // stroke must fail even when broader ink coverage looks sufficient.
    for (const [x,y,index] of [[118,88,0],[130,88,null],[1290,196,1],[1274,196,null],
        [112,560,4],[124,560,null],[132,840,7],[1500,872,8],[1500,856,null]]) {
        if ([original,canvas].some(c=>white(c,x,y)!==(index===null)) ||
            (hitVector(canvas,drawing,x,y)?.index??null)!==index) throw Error('Wrong dash at '+[x,y]);
    }
    drawVector(canvas,drawing,{kind:'path',index:0});
    if (!white(canvas,130,88)) throw Error('Selection filled a gap');
    // Neither the clip edge nor moving a path resets the starting phase.
    // A lower solid line must remain selectable through an actual gap.
    const dash={...drawing.paths[0],dx:4,clip:[119,70,50,42]};
    const under={...drawing.paths[7],d:[['M',112,88],['L',180,88]]};
    const layered={...drawing,paths:[under,dash]};
    drawVector(canvas,layered);
    for (const [x,index] of [[116,0],[123,1],[134,0],[146,1],[177,0]]) {
        if (hitVector(canvas,layered,x,88)?.index!==index) throw Error('Wrong layer at '+x);
    }
    const images=new Map();
    const ui={root:document.body,node,active:()=>true,commit:figure=>window.saved=figure,
        button:(name,parent,click)=>Object.assign(node('button',name,parent),{onclick:click}),
        field:(parent,name,value,change,options={})=>{
            const input=node(options.choices?'select':'input',null,node('label',name,parent));
            if (options.choices) {
                for (const [key,label] of Object.entries(options.choices)) node('option',label,input).value=key;
            } else {
                Object.assign(input,options);
                if (input.type==='number') input.step='any';
            }
            input.value=value;
            input.addEventListener(options.choices?'change':'input',()=>change(input.value));
            return input;
        },
        api:async (action,form)=>{
            if (action!=='saveIllustration') throw Error(action);
            const reader=new FileReader();
            const url=await new Promise((resolve,reject)=>{
                reader.onerror=()=>reject(reader.error);
                reader.onload=()=>resolve(reader.result);
                reader.readAsDataURL(form.get('file'));
            });
            const id=await window.savePNG(url.split(',')[1]);
            images.set(id,url);
            return {id};
        }};
    window.openAgain=figure=>reopenVector({...ui,figure,imageUrl:id=>images.get(id)});
    await editVector({...ui,drawing,original,description:'Eight lines and one vertical guide'});
}"""


def module(source):
    return 'data:text/javascript;base64,'+b64encode(source.encode()).decode()


def run(stage, pw):
    fixture(stage)
    with patch.object(pages, 'TRIANGLE', LINES):
        (stage/'lines.pdf').write_bytes(pages.pdf_page('V1'))

    def native(data):
        cmd = [os.environ.get('PHP_BIN','php'),'-d','allow_url_fopen=0','-r',PHP,str(stage)]
        return json.loads(subprocess.check_output(cmd, cwd=ROOT, input=json.dumps(data).encode(), timeout=30))

    drawing, png = native(None)
    js = ROOT/'javascript'
    source = module((js/'stemstudio-vector-drawing.js').read_text())
    guard = module((js/'stemstudio-dialog-changes.js').read_text())
    script = re.sub(r'\./stemstudio-dialog-changes\.js(?:\?v=\d+)?',guard,
                    (js/'stemstudio-vector-editor.js').read_text())
    editor = module(re.sub(r'\./stemstudio-vector-drawing\.js(?:\?v=\d+)?',source,script))
    engine = os.environ.get('BROWSER','chromium')
    browser = getattr(pw,engine).launch()
    # WebKit's simulated disconnection also rejects a FileReader reading a
    # local canvas Blob. Block real requests without disabling local reads.
    context = browser.new_context(service_workers='block')
    context.route('**/*', lambda route: route.abort())
    page = context.new_page()
    page.set_default_timeout(6000)
    page.expose_function('savePNG', native)
    page.evaluate(CHECK,[source,editor,drawing,png])
    select = page.get_by_label('Drawing object')
    select.select_option('path-0')
    page.get_by_label('Horizontal shift').fill('4')
    page.get_by_text('Undo edit', exact=True).click()
    expect(page.get_by_label('Horizontal shift')).to_have_value('0')
    page.get_by_text('Redo edit', exact=True).click()
    page.get_by_label('I checked the drawing').check()
    page.get_by_text('Apply drawing', exact=True).click()
    page.wait_for_function('!!window.saved')
    saved, html, scores = native(page.evaluate('saved'))
    assert scores==[1,0], scores
    path = saved['pdfDrawing']['paths'][0]
    assert path == dict(drawing['paths'][0],dx=4) and path['dash']==[16,12] and path['dashOffset']==4
    assert saved['pdfDrawing']['paths'][1:]==drawing['paths'][1:]
    assert saved['id']+'.png' in html
    assert all(t not in html for t in ('SampleEight','pdfDrawing','dashOffset',saved['originalCrop']['id']))
    page.evaluate('openAgain',saved)
    select.select_option('path-0')
    expect(page.get_by_label('Horizontal shift')).to_have_value('4')
    select.select_option('')
    # Compare the reopened student view with the real PNG stored by PHP.
    data = b64encode((stage/'assessment/qimages'/(saved['id']+'.png')).read_bytes()).decode()
    assert page.evaluate("""async bytes=>{
        const img=new Image(), c=document.createElement('canvas');
        img.src='data:image/png;base64,'+bytes;
        await img.decode();
        c.width=img.naturalWidth;c.height=img.naturalHeight;
        const g=c.getContext('2d');
        g.drawImage(img,0,0);
        const red=x=>g.getImageData(x,88,1,1).data[0];
        return red(114)===255 && red(118)<224 && red(132)===255 &&
            c.toDataURL()===document.querySelector('dialog[open] canvas').toDataURL();
    }""",data)
    line_styles(page, native, saved, stage)
    browser.close()
    print(engine,'PDF dash spacing, selection, style changes, save, reopen, grading and student PNG passed')


def line_styles(page, native, saved, stage):
    label = page.get_by_label
    action = lambda name: page.get_by_role('button', name=name, exact=True)
    select = label('Drawing object')
    style = page.get_by_role('combobox',name='Line style',exact=True)
    check = label('I checked the drawing')
    offset = label('Pattern offset (px)')
    # Reset must follow the correct original path, even after deleting
    # an earlier path. Undo the reset, style replacement and removal.
    select.select_option('path-0')
    action('Remove line 1').click()
    select.select_option('path-2')
    expect(style).to_have_value('custom')
    style.select_option('dots')
    action('Reset line style').click()
    expect(style).to_have_value('custom')
    expect(offset).to_have_value('24')
    action('Undo edit').click()
    expect(style).to_have_value('dots')
    action('Undo edit').click()
    expect(style).to_have_value('custom')
    action('Undo edit').click()
    expect(select).to_have_value('path-0')
    # Changing an existing dash must not alter other values or its direction.
    select.select_option('path-1')
    label('Dash length (px)').fill('13.625')
    label('Gap (px)').fill('7.125')
    offset.fill('-1.75')
    select.select_option('path-3')
    page.get_by_text('Edit pattern lengths', exact=True).click()
    label('Length 2 (px)').fill('5.25')
    select.select_option('path-4')
    style.select_option('solid')
    select.select_option('path-7')
    check.check()
    style.select_option('dots')
    expect(check).not_to_be_checked()
    expect(style).to_be_focused()
    action('Undo edit').click()
    expect(style).to_have_value('solid')
    action('Redo edit').click()
    expect(style).to_have_value('dots')
    spacing = label('Dot spacing (px)')
    for field,value,fix in [(spacing,'0','18.5'),(offset,'-8193','-3.5')]:
        field.fill(value)
        expect(field).to_have_attribute('aria-invalid','true')
        for control in (style, select, check, action('Apply drawing')):
            expect(control).to_be_disabled()
        field.fill(fix)
        expect(style).to_be_enabled()
    action('Reset drawing').click()
    select.select_option('path-7')
    expect(style).to_have_value('solid')
    action('Undo edit').click()
    expect(spacing).to_have_value('18.5')
    expect(offset).to_have_value('-3.5')
    page.evaluate('window.saved=null')
    check.check()
    action('Apply drawing').click()
    page.wait_for_function('!!window.saved')
    edited, html, scores = native(page.evaluate('saved'))
    assert scores==[1,0], scores
    assert saved['alt']==edited['alt'] and saved['originalCrop']==edited['originalCrop']
    assert edited['id']!=saved['id'] and edited['id']+'.png' in html and edited['alt'] in html
    assert all(t not in html for t in ('SampleEight','pdfDrawing','dashOffset',saved['originalCrop']['id']))
    paths = saved['pdfDrawing']['paths']
    paths[1].update(dash=[13.625,7.125], dashOffset=-1.75)
    paths[3]['dash'][1]=5.25
    del paths[4]['dash'],paths[4]['dashOffset']
    paths[7].update(cap='round',dash=[0,18.5],dashOffset=-3.5)
    assert edited['pdfDrawing']==saved['pdfDrawing']
    page.evaluate('openAgain',edited)
    select.select_option('path-7')
    expect(style).to_have_value('dots')
    expect(offset).to_have_value('-3.5')
    expect(spacing).to_have_value('18.5')
    select.select_option('')
    data = b64encode((stage/'assessment/qimages'/(edited['id']+'.png')).read_bytes()).decode()
    assert page.evaluate("""async bytes=>{
        const img=new Image(),c=document.createElement('canvas');
        img.src='data:image/png;base64,'+bytes;
        await img.decode();
        c.width=img.width; c.height=img.height;
        const g=c.getContext('2d');
        g.drawImage(img,0,0);
        const red=x=>g.getImageData(x,840,1,1).data[0];
        return red(116)<224 && red(124)===255 && red(134)<224 &&
            c.toDataURL()===document.querySelector('dialog[open] canvas').toDataURL();
    }""",data)


if __name__=='__main__':
    with tempfile.TemporaryDirectory() as folder, sync_playwright() as playwright:
        run(Path(folder).resolve(),playwright)
