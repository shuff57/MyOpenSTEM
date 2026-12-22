"""Check printed math operators in real PDF crops at both import sizes.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_operators.py
"""
from base64 import b64encode
import json
import os
import subprocess
from tempfile import NamedTemporaryFile

from playwright.sync_api import sync_playwright

from stemstudio_vector_ticks import ROOT, base, make, mark, execute


def symbols(body):
    # Symbol uses the real minus at slot 45. Keep every PDF offset intact.
    font = b'/BaseFont /Helvetica /Encoding /WinAnsiEncoding'
    blob = make(body)
    assert blob.count(font) == 1
    return blob.replace(font, b'/BaseFont /Symbol'.ljust(len(font)))


def examples():
    line = b''.join(mark(x=85+40*i, y=556, t=text, sz=21, ink=b'0 g')
                    for i, text in enumerate([b'-', b'+', b'=', b'5', b'-1']))
    return symbols(base+line)


PHP = r'''
require_once 'includes/stemstudiovector.php';
$file=$argv[1];
[$svg,$text,$prints]=stemStudioPdfDrawingPage($file,1);
foreach ([1800,2000] as $size) {
    $raster=imagecreatefromstring(stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1',
        '-scale-to',(string)$size,'-png','-singlefile',$file],13000000));
    [$x,$y,$right,$bottom]=array_map(fn($v)=>(int)round($v*$size/792),[62,180,295,270]);
    $width=$right-$x; $height=$bottom-$y;
    $drawing=(new StemStudioPdfDrawing($file,1))->read($svg,$text,[$x,$y,$width,$height],
        [imagesx($raster),imagesy($raster)],$raster,$size,$prints);
    $crop=imagecrop($raster,compact('x','y','width','height'));
    ob_start(); imagepng($crop); $png=base64_encode(ob_get_clean());
    echo json_encode(compact('size','drawing','png'),JSON_THROW_ON_ERROR)."\n";
}
'''


def extract():
    with NamedTemporaryFile(suffix='.pdf') as f:
        f.write(examples())
        f.flush()
        job = subprocess.run([os.getenv('PHP_BIN','php'),'-r',PHP,f.name],
                             cwd=ROOT, capture_output=True, check=True)
        assert not job.stderr, job.stderr[:500]
        return [json.loads(line) for line in job.stdout.splitlines()]


CHECK = r"""async ({drawing,png})=>{
    const {drawVector,validateDrawing,assertVisibleLabels,hitVector}=window.vector;
    const c=document.createElement('canvas'), source=document.createElement('canvas');
    const img=new Image();
    img.src='data:image/png;base64,'+png;
    await img.decode();
    source.width=img.width; source.height=img.height;
    const ctx=source.getContext('2d');
    ctx.drawImage(img,0,0);
    const d=validateDrawing(drawing);
    drawVector(c,d);
    const minus=d.labels[0], centre=minus.y+minus.height*(minus.mathAxis/1000-.5);
    const row=canvas=>{
        const {x,y,width:w,height:h}=minus;
        const top=Math.floor(y-h/2);
        const ink=canvas.getContext('2d').getImageData(Math.floor(x-w/2),top,Math.ceil(w),Math.ceil(h));
        let total=0,sum=0;
        for(let i=0;i<ink.data.length;i+=4){
            const value=255-ink.data[i];
            total+=value;
            sum+=value*(top+Math.floor(i/4/ink.width)+.5);
        }
        return sum/total;
    };
    const a=row(source),b=row(c);
    if(!(Math.abs(a-b)<=1.5 && Math.abs(centre-a)<=1.5 &&
          hitVector(c,d,minus.x,a)?.index===0)) throw Error('Minus moved '+[a,b,centre]);
    assertVisibleLabels(c,d,source);
    const requireHold=(fn,reason)=>{
        try { fn(); } catch(e) { if(e.message.includes(reason)) return; throw e; }
        throw Error('Expected hold '+reason);
    };
    for (const value of [-1,1.5,249,751,NaN,Infinity,'500',null,{},[500]]){
        const bad=structuredClone(d);
        bad.labels[0].mathAxis=value;
        requireHold(()=>validateDrawing(bad),'operator');
    }
    const shifted=structuredClone(d);
    shifted.labels[0].y+=12;
    drawVector(c,shifted);
    requireHold(()=>assertVisibleLabels(c,shifted,source),'printed position');
    drawVector(c,d);
    ctx.fillStyle='#fff';
    ctx.fillRect(minus.x-minus.width/2-1,centre-7,minus.width+2,14);
    requireHold(()=>assertVisibleLabels(c,d,source),'printed position');
    // Ordinary text edits must not inherit the operator alignment.
    const edit=structuredClone(d);
    edit.labels[0].text='7';
    drawVector(c,edit);
    const saved=c.toDataURL();
    delete edit.labels[0].mathAxis;
    drawVector(c,edit);
    if(c.toDataURL()!==saved) throw Error('Ordinary text moved');
    return [a,b,centre];
}"""


if __name__ == '__main__':
    minus = mark(x=120, y=556, t=b'-', sz=21, ink=b'0 g')
    damaged = execute({
        'missing':symbols(base+minus.replace(b'Tf',b'Tf 3 Tr')),
        'covered':symbols(base+minus+b'1 g 115 550 30 25 re f\n'),
        'clipped':symbols(base+b'q 115 550 11 25 re W n '+minus+b'Q\n'),
        'incorrect':symbols(base+minus.replace(b'(-) Tj',b'/Span << /ActualText (+) >> BDC (-) Tj EMC')),
    })
    assert all(r=={'1800':None,'2000':None} for r in damaged.values()),damaged
    rows = extract()
    assert [r['size'] for r in rows] == [1800,2000]
    source = (ROOT/'javascript/stemstudio-vector-drawing.js').read_bytes()
    with sync_playwright() as pw:
        browser = getattr(pw,os.getenv('BROWSER','chromium')).launch()
        page = browser.new_page(offline=True)
        page.evaluate("async src=>window.vector=await import(src)",
                      'data:text/javascript;base64,'+b64encode(source).decode())
        for row in rows:
            labels = row['drawing']['labels']
            assert [l['text'] for l in labels] == ['−','+','=','5','−1']
            assert ['mathAxis' in l for l in labels] == [True]*3+[False]*2,labels
            print(row['size'], 'source, rendered, outline', page.evaluate(CHECK,row))
        browser.close()
