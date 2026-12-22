"""Local Poppler check for small printed words and signed numeric labels at both worksheet scales.

Run PHP_BIN=php python3 -B tests/stemstudio_vector_ticks.py in a test copy.
No question images, provider calls or worksheet data.
"""
from base64 import b64encode
import json
import os
import subprocess

from stemstudio_vector_import import pdf, ROOT

CHECK=r'''
require_once "includes/stemstudiovector.php";
$output=[];
foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as $name=>$encoded) {
    $input=tmpfile();
    fwrite($input,base64_decode($encoded,true));fflush($input);
    $file=stream_get_meta_data($input)['uri'];
    foreach([1800,2000] as $scale) {
        $range=['-f','1','-l','1'];
        $png=stemStudioPdfProcess(['/usr/bin/pdftoppm',...$range,'-scale-to',(string)$scale,'-png','-singlefile',$file],13000000);
        $image=imagecreatefromstring($png);
        [$left,$top,$right,$bottom]=array_map(fn($v)=>(int)round($v*$scale/792),[62,115,295,340]);
        $bounds=[$left,$top,$right-$left,$bottom-$top];
        $canvas=[imagesx($image),imagesy($image)];
        try {
            [$svg,$text,$prints]=stemStudioPdfDrawingPage($file,1);
            $d=(new StemStudioPdfDrawing($file,1))->read($svg,$text,$bounds,$canvas,$image,$scale,$prints);
            $output[$name][$scale]=array_column($d['labels'],'text');
        }catch(RuntimeException|InvalidArgumentException $e){
            $output[$name][$scale]=null;
        }
    }
    fclose($input);
}
echo json_encode($output,JSON_THROW_ON_ERROR);
'''


def execute(batch):
    p=subprocess.run([os.environ.get('PHP_BIN','php'),'-r',CHECK],input=json.dumps({k:b64encode(v).decode() for k,v in batch.items()}).encode(),cwd=ROOT,capture_output=True,check=True)
    assert not p.stderr,p.stderr[:500]
    return json.loads(p.stdout)


def make(body):return pdf(body,width=612,height=792)


base=b'0 G 1 w 90 590 m 264 590 l S\n'


def mark(x=116,y=570,t=b'-1',sz=7,ink=b'0.18 g',prefix=b''):
    return ink+b' BT /F1 %s Tf %s %s Td '%(str(sz).encode(),str(x).encode(),str(y).encode())+prefix+b'('+t+b') Tj ET\n'


printed=b''.join(mark(x=100+19*i,sz=6,t=b'-1') for i in range(6))
last=mark(sz=6,t=b'-1')
shift=last.replace(b'(-1) Tj',b'/Span << /ActualText (-4) >> BDC (-1) Tj EMC')
# Prior and subsequent dark ink should not rescue an ambiguous tick.
def cases():
    thin=mark(sz=6,t=b'illuminated',ink=b'0.28 g')
    # A thin i or l can split its ink evenly across two adjacent pixels.
    # Retrying still needs verifiable visible text at both resolutions.
    return {
        'thin':base+thin,
        'thinBlack':base+mark(sz=6,t=b'individual',ink=b'0 g'),
        'thinGray':base+mark(sz=6,t=b'Circulation',ink=b'0.5 g'),
        'thinWhite':base+mark(sz=6,t=b'ordinal',ink=b'1 g'),
        'thinHidden':base+thin.replace(b'Tf',b'Tf 3 Tr'),
        'thinSwapped':base+thin.replace(b'(illuminated) Tj',b'/Span << /ActualText (illustrated) >> BDC (illuminated) Tj EMC'),
        'thinAfter':base+thin+b'1 g 115 568 40 10 re f\n',
        'thinInk':base+b'0.28 g 114 569 41 9 re f\n'+thin,
        'thinFaint':base+b'0.32 g 114 569 41 9 re f\n'+thin,
        'thinLine':base+b'0 G 1 w 106 572 m 246 572 l S\n'+thin,
        'thinOver':base+thin+b'0 G 1 w 106 572 m 246 572 l S\n',
        'thinClip':base+b'q 115 568 11 10 re W n '+thin+b'Q\n',
        'thinEdge':base+mark(x=61,sz=6,t=b'illuminated'),
        'small':base+printed,
        'white':base+mark(sz=6,t=b'-1',ink=b'1 g'),
        'covered':base+last+b'1 g 114 569 20 9 re f\n',
        'substituted':base+shift,
        'hidden':base+last.replace(b'Tf',b'Tf 3 Tr'),
        'black':base+b'0 g 114 569 20 9 re f\n'+mark(sz=6,t=b'-1',ink=b'0 g'),
        'sameGray':base+b'0.18 g 114 569 20 9 re f\n'+last,
        'low':base+b'0.21 g 114 569 20 9 re f\n'+last,
        'lowWithEdge':base+b'0.28 g 116 568 20 10 re f\n'+last,
        'clipped':base+b'q 115 568 4 10 re W n '+last+b'Q\n',
        'priorDarkRule':base+b'0 G 1 w 106 572 m 246 572 l S\n'+printed,
        'afterRule':base+printed+b'0 G 1 w 106 572 m 246 572 l S\n',
        'outside':base+mark(x=55,sz=6,t=b'-1'),
        'clippedEdge':base+mark(x=61,sz=6,t=b'-1'),
        'tiny':base+mark(sz=.5,t=b'-1'),
        'tiny_2':base+mark(sz=1.5,t=b'-1'),
        'single-digit':base+b''.join(mark(x=100+19*i,sz=5,t=b'1') for i in range(6)),
        'mixed':base+printed+mark(y=544,sz=6,t=b'-1',ink=b'1 g'),
        'visible':base+mark(sz=18,t=b'A')
    }


if __name__=='__main__':
    # Negative cases must still be refused before an editable draft exists.
    fixtures=cases()
    checks=execute({key:make(body) for key,body in fixtures.items()})
    expected={'small':['-1']*6, 'single-digit':['1']*6, 'visible':['A'], 'outside':[],
              'thin':['illuminated'], 'thinBlack':['individual'], 'thinGray':['Circulation']}
    assert set(checks)==set(fixtures)
    for name,results in checks.items():
        assert set(results)=={'1800','2000'}
        for scale,value in results.items():
            assert value==expected.get(name), (name,scale,value)
    print(f'{len(checks)*2} original word, tick, clip, occlusion and visibility checks passed')
