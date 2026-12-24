"""PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_axes.py

Exercise the native PDF reader and Studio review using original pages and
intercepted storage. No site, model, or database is required.
"""
from base64 import b64decode
from io import BytesIO
import json
import os
from pathlib import Path
from subprocess import check_output
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, urlsplit

from PIL import Image, ImageChops
from playwright.sync_api import expect, sync_playwright

from stemstudio_vector_pages import CROP, PREVIEW, pdf_page
from stemstudio_vector_safety import EDITED, ORIGINAL, PAIR, ROOT, Studio, button, page_html


def extract(name):
    with TemporaryDirectory() as temp:
        path = Path(temp)/(name+'.pdf')
        path.write_bytes(pdf_page(name))
        php = r"""
        require 'includes/stemstudiovector.php';
        $frame=stemStudioCropPreview($argv[1],1);
        try {
            $drawing=stemStudioPdfDrawing($argv[1],1,json_decode($argv[2]),json_decode($argv[3]));
            echo json_encode([$frame,$drawing],JSON_THROW_ON_ERROR);
        } catch (InvalidArgumentException $e) {
            echo json_encode([$frame,$e->getMessage()],JSON_THROW_ON_ERROR);
        }
        """
        return json.loads(check_output([os.environ.get('PHP_BIN','php'), '-r', php, str(path),
                                        json.dumps(CROP), json.dumps(PREVIEW)], cwd=ROOT))


class AxisStudio(Studio):
    def respond(self, route):
        url = urlsplit(route.request.url)
        if url.hostname == 'studio.test' and url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'cropPreview':
                return route.fulfill(json=self.preview)
            if action == 'pdfDrawing':
                bounds = json.dumps(dict(box=CROP,canvas=PREVIEW), separators=(',',':'))
                assert bounds.encode() in route.request.post_data_buffer
                return route.fulfill(json={'drawing':self.drawing})
        if url.path.startswith('/assessment/qimages/') and Path(url.path).stem in self.images:
            return route.fulfill(content_type='image/png', body=self.images[Path(url.path).stem])
        return super().respond(route)

    def __init__(self,browser,html,name,width,preview,drawing):
        self.images = {}
        self.preview,self.drawing = preview,drawing
        super().__init__(browser,html)
        page = self.page
        page.set_viewport_size({'width':width, 'height':820 if width==320 else 1450})
        # WebKit can omit multipart binary buffers from the intercepted
        # request. Keep the exact two blobs passed to fetch in all engines.
        page.evaluate("""() => {
            const send=window.fetch;
            window.pictures=[];
            window.fetch=async (url,options)=>{
                if (String(url).includes('action=saveIllustration')) {
                    const reader=new FileReader();
                    const png=await new Promise(resolve=>{
                        reader.onload=()=>resolve(reader.result.split(',')[1]);
                        reader.readAsDataURL(options.body.get('file'));
                    });
                    window.pictures.push(png);
                }
                return send(url,options);
            };
        }""")
        button(self.first,'Crop from worksheet').click()
        source = self.crop.locator('input[type=file]')
        with page.expect_response('**/*action=cropPreview'):
            source.set_input_files({'name':name+'.pdf','mimeType':'application/pdf','buffer':pdf_page(name)})
        expect(self.crop.locator('.studio-crop-main')).to_be_visible()
        for label,value in zip(('Width','Height','Left','Top'), CROP[2:]+CROP[:2]):
            self.crop.get_by_label(label+' (px)').fill(str(value))
        self.crop.get_by_label('Image description for students').fill('Graph with two labelled axes')
        if self.share.is_visible() and self.share.is_checked():
            self.share.uncheck()
        self.open()


def verify_ink(studio):
    # Compare each word to Poppler's bitmap before selecting any object.
    # The whole chart still passes when an axis is upside down or horizontal.
    scores = studio.editor.locator('canvas').evaluate("""async (current,drawing)=>{
        const {compareVector,drawVector}=await import('/javascript/stemstudio-vector-drawing.js');
        const original=document.querySelector('.studio-crop canvas[aria-label="Selected area"]');
        const crop=(source,l)=>{
            const c=document.createElement('canvas');
            c.width=Math.ceil(l.width+12); c.height=Math.ceil(l.height+14);
            c.getContext('2d').drawImage(source,6-Math.round(l.x-l.width/2),7-Math.round(l.y-l.height/2));
            return c;
        };
        const wrong=document.createElement('canvas');
        for (const l of drawing.labels) if (l.rotation) l.rotation*=-1;
        drawVector(wrong,drawing);
        return drawing.labels.filter(l=>l.rotation).map(l=>{
            const ref=crop(original,l);
            function score(canvas){
                const m=compareVector(ref,crop(canvas,l));
                return Math.min(m.precision,m.recall);
            }
            return [l.text,score(current),score(wrong)];
        });
    }""",studio.drawing)
    assert sorted(t[0] for t in scores)==['(m/s)','Speed']
    for _,good,flipped in scores:
        assert good>=.78 and good>flipped, scores
    return [round(score,3) for _,score,_ in scores]


def exercise(s,width,rotation):
    scores = verify_ink(s)
    canvas = s.editor.locator('canvas')
    index,label = next((i,l) for i,l in enumerate(s.drawing['labels']) if l['text']=='Speed')
    selected = 'label-'+str(index)
    canvas.scroll_into_view_if_needed()
    box = canvas.bounding_box()
    sx,sy = box['width']/CROP[2],box['height']/CROP[3]
    x,y = label['x']*sx,label['y']*sy
    if width==320:
        assert label['width']*sx<10
        # A tap on the nearby vertical axis still selects its actual line.
        canvas.tap(position={'x':(4*114-CROP[0])*sx, 'y':y})
        expect(s.pick).to_have_value('path-0')
        canvas.tap(position={'x':x+12,'y':y})
    else:
        # Opening fields used to recenter the dialog during the drag and
        # send the object far below the horizontal motion of the pointer.
        mouse = s.page.mouse
        mouse.move(box['x']+x,box['y']+y)
        mouse.down()
        assert abs(canvas.bounding_box()['y']-box['y'])<1
        mouse.move(box['x']+x+10,box['y']+y)
        mouse.up()
        at = lambda axis: float(s.editor.get_by_label(axis+' center').input_value())
        assert abs((at('Horizontal')-label['x'])*sx-10)<1 and abs(at('Vertical')-label['y'])<1
        button(s.editor,'Undo edit').click()
    expect(s.pick).to_have_value(selected)
    direction = s.editor.get_by_role('combobox', name='Text direction')
    text = s.editor.get_by_label('Label text', exact=True)
    face = s.editor.get_by_role('combobox', name='Letter style')
    for field in [s.pick,direction,text,face]:
        assert field.bounding_box()['height']>=44
    expect(direction).to_have_value(str(rotation))
    s.check.check()
    direction.focus()
    direction.select_option('0')
    expect(direction).to_be_focused()
    expect(s.apply).to_be_disabled()
    width_input = s.editor.get_by_label('Label width',exact=True)
    assert float(width_input.input_value())==label['height']
    direction.select_option(str(-rotation))
    assert float(width_input.input_value())==label['width']
    button(s.editor,'Undo edit').click()
    expect(direction).to_have_value('0')
    button(s.editor,'Redo edit').click()
    expect(direction).to_have_value(str(-rotation))
    expect(face).to_have_value('plain')
    s.check.check()
    face.focus()
    face.select_option('serifBold')
    expect(face).to_be_focused()
    expect(s.apply).to_be_disabled()
    button(s.editor,'Undo edit').click()
    expect(face).to_have_value('plain')
    button(s.editor,'Redo edit').click()
    expect(face).to_have_value('serifBold')
    text.focus()
    text.press('ControlOrMeta+a')
    text.press_sequentially('Pace')
    button(s.editor,'Show original').click()
    expect(s.check).to_be_disabled()
    button(s.editor,'Show changes').click()
    s.check.check()
    s.apply.click()
    expect(s.editor).not_to_be_visible()
    changed,other = s.saved()['questions']
    assert not changed.get('approved') and not changed.get('pin') and other==PAIR[1]
    diagram = changed['diagram']
    assert diagram['originalCrop']['id']==ORIGINAL and diagram['id']==EDITED
    expected = json.loads(json.dumps(s.drawing))
    expected['labels'][index].update(text='Pace',rotation=-rotation,face='serifBold')
    assert diagram['pdfDrawing']==expected
    original,edited = map(b64decode,s.page.evaluate('window.pictures'))
    s.images.update({ORIGINAL:original, EDITED:edited})
    px = lambda image: Image.open(BytesIO(image)).convert('RGB')
    left,top,w,h = CROP
    page = px(b64decode(s.preview['png']))
    assert not ImageChops.difference(px(original),page.crop((left,top,left+w,top+h))).getbbox()
    assert ImageChops.difference(px(original),px(edited)).getbbox()
    s.page.reload()
    button(s.first,'Edit PDF drawing').click()
    expect(s.check).not_to_be_checked()
    s.pick.select_option(selected)
    expect(text).to_have_value('Pace')
    expect(face).to_have_value('serifBold')
    expect(direction).to_have_value(str(-rotation))
    button(s.editor,'Cancel').click()
    assert not s.errors and len(s.uploads)==2, s.errors
    s.page.close()
    return scores


if __name__ == '__main__':
    family = os.environ.get('BROWSER','chromium')
    html = page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    _,message = extract('axis-diagonal')
    assert isinstance(message,str) and 'image crop' in message, message
    with sync_playwright() as pw:
        browser = getattr(pw,family).launch()
        for name,rotation in [('axis-up',-90),('axis-down',90)]:
            preview,drawing = extract(name)
            assert isinstance(drawing,dict), drawing
            assert sorted(l['text'] for l in drawing['labels'])==['(m/s)','(s)','0','1','2','3','Speed','Time']
            for label in drawing['labels']:
                assert label.get('rotation')==(rotation if label['text'] in ('Speed','(m/s)') else None)
            for width in [320,1180]:
                studio = AxisStudio(browser,html,name,width,preview,drawing)
                scores = exercise(studio,width,rotation)
                print(family,width,name,'title / units coverage',scores,'edit and reopen passed')
        browser.close()
