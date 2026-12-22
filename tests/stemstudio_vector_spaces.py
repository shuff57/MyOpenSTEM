"""Offline native checks for table labels with trailing non-painting spaces.

PHP_BIN=php python3 -B tests/stemstudio_vector_spaces.py
"""
from base64 import b64encode
import json
import os
import subprocess
from unittest.mock import patch

from stemstudio_vector_table import ROOT, stream, table_pdf


def sample(first=b'(Air m ) Tj', extra=b''):
    # Make a real PDF, letting the existing writer calculate its own xref.
    def changed(body, *args):
        if b'(60) Tj' in body:
            body=body.replace(b'(60) Tj', first)+extra+b'\n'
        return stream(body, *args)
    with patch('stemstudio_vector_table.stream',changed):
        return table_pdf()


CHECK=r"""
require 'includes/stemstudiovector.php';
function requireSpace(bool $value,string $case): void {
    global $checks;
    if (!$value) throw new LogicException($case);
    ++$checks;
}
// The marker outside the selection is wrapped in a page-sized soft mask.
// An actual intersection, text, stroke or transform must not be ignored.
function withMargin(string $svg,string $variant=''): string {
    $rule='<path fill-rule="nonzero" fill="#141414" fill-opacity="1" d="M 26 8 L 330 8 L 330 10 L 26 10 Z"/>';
    $wrapper='<defs><mask id="mask-751"></mask>'.
        '<clipPath id="clip-752"><rect x="0" y="0" width="500" height="400"/></clipPath>'.
        '<g id="source-753" clip-path="url(#clip-752)">'.
        '<g clip-path="url(#clip-752)">'.$rule.'</g>'.$rule.'</g></defs>'.
        '<g mask="url(#mask-751)"><use xlink:href="#source-753" transform="matrix(1, 0, 0, 1, 4, 6)"/></g>';
    $wrapper=match($variant) {
        'translated'=>str_replace('4, 6)','4, 100)',$wrapper),
        'transform'=>str_replace('matrix(1,','matrix(2,',$wrapper),
        'extra'=>str_replace('fill-rule=','stroke-width="200" stroke="black" fill-rule=',$wrapper),
        'text'=>str_replace('</g></defs>','<text>Covered</text></g></defs>',$wrapper),
        'bend'=>str_replace('L 330 8','L 330 7',$wrapper),
        'hidden'=>str_replace('</g></defs>','<path fill-rule="nonzero" fill="#141414" fill-opacity="1" '.
            'd="M 80 200 L 140 200 L 140 202 L 80 202 Z"/></g></defs>',$wrapper),
        default=>$wrapper,
    };
    return str_replace('</svg>',$wrapper.'</svg>',$svg);
}
$checks=0;
foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as $case=>$encoded) {
    $tmp=tmpfile();
    fwrite($tmp,base64_decode($encoded,true));
    fflush($tmp);
    $file=stream_get_meta_data($tmp)['uri'];
    [$svg,$text,$proof]=stemStudioPdfDrawingPage($file,1);
    $raw=stemStudioPdfProcess(['/usr/bin/pdftohtml','-xml','-i','-q','-zoom','1','-nomerge','-noroundcoord',
        '-f','1','-l','1','-stdout',$file],1800000);
    foreach ([1800,2000] as $scale) {
        $bytes=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to',(string)$scale,
            '-png','-singlefile',$file],13000000);
        $image=imagecreatefromstring($bytes);
        $size=[imagesx($image),imagesy($image)];
        $box=array_map(fn($x)=>(int)round($x*$scale/500),[50,80,400,240]);
        $read=static function($ink,$words=null) use ($file,$scale,$image,$size,$box,$proof,$text) {
            try {
                return (new StemStudioPdfDrawing($file,1))->read($ink,$text,$box,$size,$image,$scale,$words??$proof);
            } catch (InvalidArgumentException $e) {
                return null;
            }
        };
        $drawing=$read($svg);
        if ($case!=='plain' && $case!=='switch') {
            requireSpace($drawing===null,"$case $scale");
            continue;
        }
        requireSpace(array_slice(array_column($drawing['labels']??[],'text'),0,2)===['Air','m'],"labels $scale");
        requireSpace(count($drawing['paths'])===32,"unchanged paths $scale");
        $without=preg_replace('~<use [^>]*x="126\.6620*"[^>]*/>~','',$svg,1,$count);
        requireSpace($count===1,"terminal empty glyph $scale");
        if ($case==='switch') {
            requireSpace($read($without)===$drawing,"direct next origin $scale");
            $moved=str_replace('x="130.554"','x="130.954"',$without);
            requireSpace($moved!==$without && $read($moved)===null,"shifted next origin $scale");
            continue;
        }
        requireSpace($read($without)===null,"no spacing evidence $scale");
        requireSpace($read($svg,StemStudioPdfDrawing::printedWords($text,$raw,1))===null,"no deferred proof $scale");
        $other=str_replace('Air m ','Air n ',$raw);
        requireSpace($other!==$raw && $read($svg,StemStudioPdfDrawing::printedWords($text,$other,1,true))===null,
            "wrong unit $scale");
        $duplicate=preg_replace('~<text [^>]+>Air m </text>~','$0$0',$raw,1,$count);
        requireSpace($count===1 && $read($svg,StemStudioPdfDrawing::printedWords($text,$duplicate,1,true))===null,
            "duplicate run $scale");
        requireSpace($read(withMargin($svg))===$drawing,"off-crop rectangles $scale");
        foreach (['translated','transform','text','bend','extra','hidden'] as $variation)
            requireSpace($read(withMargin($svg,$variation))===null,"margin $variation $scale");
        $overlap=str_replace('x="103.338"','x="94.2"',$svg);
        requireSpace($svg!==$overlap && $read($overlap)===null,"overlapping glyphs $scale");
        $missing=preg_replace('~<use [^>]*x="103\.3380*"[^>]*/>~','',$svg,1,$count);
        requireSpace($count===1 && $read($missing)===null,"unconfirmed letter $scale");
    }
    fclose($tmp);
}
echo "$checks table spacing, crop, overlay and margin checks passed.\n";
"""


def main():
    pages={
        'plain':sample(),
        'switch':sample(b'(Air m ) Tj ET BT /F1 12 Tf 130.554 215 Td (X) Tj'),
        'different':sample(b'/Span << /ActualText (Air n ) >> BDC (Air m ) Tj EMC'),
        'double':sample(b'(Air m  ) Tj'),
        'overlap':sample(b'[(A) 540 (ir m )] TJ'),
        'occluded':sample(extra=b'1 g 90 208 38 20 re f\n'),
        'hidden':sample(b'3 Tr (Air m ) Tj'),
    }
    data={k:b64encode(v).decode() for k,v in pages.items()}
    subprocess.run([os.environ.get('PHP_BIN','php'),'-r',CHECK],cwd=ROOT,
                   input=json.dumps(data).encode(),check=True)


if __name__=='__main__':
    main()
