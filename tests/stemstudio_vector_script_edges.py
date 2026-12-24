"""PHP_BIN=php python3 -B tests/stemstudio_vector_script_edges.py

Real offline Poppler, editable worksheet suggestions and manual extraction.
All documents are generated here. There are no model calls or saved assets.
"""
from base64 import b64encode
import json
import os
import subprocess

from stemstudio_vector_import import ROOT, pdf


CHECK = r'''
require_once "includes/stemstudiostructured.php";
require_once "includes/stemstudiovector.php";
require_once "includes/worksheetresponseplan.php";
foreach (json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR) as $name=>$encoded) {
    $result=stemStudioWithCoursePdf(base64_decode($encoded,true),function($file) {
        $raster=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to','1800',
            '-png','-singlefile',$file],13000000);
        $scan=tmpfile();
        fwrite($scan,$raster);
        fflush($scan);
        $path=stream_get_meta_data($scan)['uri'];
        $crop=[100,200,900,800];
        $slot=[605,635,715,670];
        $image=imagecreatefromstring(stemStudioTaskCrop(imagecreatefromstring($raster),$crop));
        imagesavealpha($image,true);
        ob_start();
        imagepng($image);
        $id='studio-'.hash('sha256',ob_get_clean());
        $item=['type'=>'essay','points'=>4,'sourcePage'=>1,'worksheetImport'=>true,'approved'=>false,
            'prompt'=>'Identify the quantity shown.','referenceKey'=>'Teacher reference',
            'diagram'=>['id'=>$id,'alt'=>'A labelled graph with a response box.'],
            'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$raster)],
            'responseLayout'=>['owner'=>0,'figureBox'=>$crop,'cropId'=>$id,
                'fields'=>[['kind'=>'written','box'=>$slot]]]];
        $stale=$item;
        $stale['responseLayout']['cropId']='studio-'.str_repeat('a',64);
        $draft=$before=['questions'=>[$item,$stale]];
        stemStudioPreparePdfDrawings($draft,$file,[1=>$path]);
        $objects=$draft['questions'][0]['diagram']['pdfObjects']??null;
        unset($draft['questions'][0]['diagram']['pdfObjects']);
        if ($before!==$draft || stemStudioResponseSpaces($draft['questions'][0])!==[1=>$slot] ||
            hash_file('sha256',$path)!==hash('sha256',$raster)) throw new LogicException('Changed source, key or placement');
        fclose($scan);
        try {
            $manual=stemStudioPdfDrawing($file,1,[200,320,1600,960],[2000,1600]);
        } catch (InvalidArgumentException $e) {
            if (!$e->getMessage()) throw $e;
            $manual=null;
        }
        return ['1800'=>$objects['labels']??null,'2000'=>$manual['labels']??null];
    });
    echo json_encode([$name,$result],JSON_THROW_ON_ERROR)."\n";
}
'''


def cases():
    def text(x, y, word, size=7, matrix='1 0 0 1'):
        return f'BT /F1 {size} Tf {matrix} {x} {y} Tm ({word}) Tj ET\n'

    base = text(170, 190, 'x', 1, '6 0 0 6')
    sub = text(173, 188.5, 'g', 1, '4 0 0 4')
    return {
        'tick': text(420, 190, '1000'),
        'upright': text(180, 190, 'X'),
        'vertical': text(170, 190, 'Distance', 6, '0 1 -1 0'),
        'below': base + sub,
        'above': base + text(173, 191.5, '2', 1, '4 0 0 4'),
        'empty margin': text(453, 190, 'Distance'),
        # The centre of each word is outside. Part of the text remains
        # visible, including text whose own glyph origins are all outside.
        'left': text(39, 190, '1000'),
        'right': text(445, 190, '1000'),
        'top': text(170, 321, 'Population', 8),
        'bottom': text(170, 77, 'Population', 8),
        'rotated': text(452, 251, 'Rate', 6, '0 1 -1 0'),
        'overhang': text(450.25, 190, 'j', 26),
        'hidden': base + sub.replace('Tm', 'Tm 3 Tr'),
        'covered': base + sub + '1 g 173 187 8 5 re f\n',
        'clipped': base + 'q 170 188.5 32 20 re W n\n'+sub+'Q\n',
    }


if __name__ == '__main__':
    axes = '1 w 1 J 1 j 100 280 m 100 100 l 420 100 l S\n.5 w 300 130 60 18 re S\n'
    inputs = {k: b64encode(pdf((axes+v).encode())).decode() for k, v in cases().items()}
    job = subprocess.run([os.getenv('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0', '-r', CHECK],
                         cwd=ROOT, input=json.dumps(inputs).encode(), capture_output=True, check=True)
    assert not job.stderr, job.stderr[:500]
    results = dict(json.loads(line) for line in job.stdout.splitlines())
    assert results.keys() == inputs.keys()
    expected = {'tick': ['1000'], 'vertical': ['Distance'], 'upright': ['X'],
                'below': ['x', 'g'], 'above': ['x', '2'], 'empty margin': []}
    for name, outcomes in results.items():
        assert set(outcomes) == {'1800', '2000'}
        for scale, labels in outcomes.items():
            assert (None if labels is None else [l['text'] for l in labels]) == expected.get(name), (name, scale, labels)
            if name in ('vertical', 'upright'):
                assert labels[0].get('rotation', 0) == (-90 if name == 'vertical' else 0)
            if name in ('below', 'above'):
                a, b = labels
                rise = (b['y']+.27*b['height'])-(a['y']+.27*a['height'])
                assert abs(rise-(1 if name == 'below' else -1)*1.5*int(scale)/500) < .25
                assert abs(b['height']/a['height']-2/3) < .01
    print(f'{len(results)*2} axis, script, crop edge and original response placement checks passed')
