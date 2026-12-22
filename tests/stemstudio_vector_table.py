"""Real Poppler table extraction. Run PHP_BIN=php python3 -B tests/stemstudio_vector_table.py."""
from base64 import b64encode
import json
import os
import subprocess

from stemstudio_vector_import import ROOT, stream


def table_pdf(case='complete'):
    # Five columns and two rows. Each edge is a distinct translucent fill.
    # A table is not permission to turn unrelated faint ink into a shape.
    alpha = '.08' if case == 'faded' else '.1412'
    ink = '.07 .12 .19 rg' if case == 'color' else '.0784 g'
    background = ['.96 .95 .92 rg'] + [f'{x} 190 72 60 re f' for x in range(70, 430, 72)]
    lines = [f'{x} {y} 72 .75 re f' for y in [130, 190, 250] for x in range(70, 430, 72)]
    lines += [f'{min(x, 429.25)} {y} .75 60 re f' for y in [130, 190] for x in range(70, 431, 72)]
    if case == 'duplicate':
        lines.append(lines[1])
    if case == 'missing':
        lines.pop(18)
    if case == 'shifted':
        lines[3] = '284 130 72 .75 re f'
    if case == 'partial':
        lines.pop(2)
    if case == 'annotation':
        lines.append('365 169 40 .75 re f')
    if case == 'clip':
        lines.insert(0, '72 120 365 160 re W n')
    if case == 'extra':
        lines.append('285 122 8 6 re f')
    cells = ['BT /F1 14 Tf %d %d Td (%d) Tj ET' % (94+72*i, y, 60+row*10+i)
             for row, y in enumerate([215, 155]) for i in range(5)]
    if case == 'empty':
        cells.pop()
    if case == 'faint-text':
        cells[0]='q .71 g '+cells[0]+' Q'
    if case == 'cover':
        cells.append('1 g 92 154 26 20 re f')
    if case == 'hidden':
        cells.append('1 g BT /F1 12 Tf 94 175 Td (HIDDEN) Tj ET')
    if case == 'substitute':
        cells[2] = cells[2].replace('(62) Tj', '/Span << /ActualText (92) >> BDC (62) Tj EMC')
    commands = ['q /Fade gs /Paper Do Q'] if case.startswith('form') else []
    commands += background + ['q /Fade gs', ink] + lines + ['Q 0 g'] + cells
    form = {'form-cross': '70 192 40 30 re f', 'form-text': 'BT /F1 12 Tf 26 366 Td (PRIVATE) Tj ET',
            'form-curve': '40 360 m 55 355 60 351 80 375 c f'}.get(case, '45 355 410 4 re f')
    # A transparency form with a page-wide box. Only decoded rectangular
    # paint entirely outside the selection may be ignored.
    resources = (b'/Resources << /Font << /F1 3 0 R >> /ExtGState << /Fade << /ca '+alpha.encode()+
                 b' /BM /Normal >> >> /XObject << /Paper 6 0 R >> >>')
    objects = [b'<< /Type /Catalog /Pages 2 0 R >>',
               b'<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
               b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
               b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '+resources+b' >>',
               stream(('\n'.join(commands)+'\n').encode()),
               stream((form+'\n').encode(), b'/Type /XObject /Subtype /Form /BBox [0 0 500 400] '
                      b'/Resources << /Font << /F1 3 0 R >> >> /Group << /S /Transparency /I true /K false >>')]
    pdf = b'%PDF-1.4\n'
    xref = b'xref\n0 7\n0000000000 65535 f \n'
    for i, body in enumerate(objects, 1):
        xref += b'%010d 00000 n \n' % len(pdf)
        pdf += b'%d 0 obj\n' % i + body + b'\nendobj\n'
    return pdf + xref + b'trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n' % len(pdf)


CASES = ('complete', 'form-margin', 'form-cross', 'faded', 'color', 'duplicate', 'missing', 'shifted',
         'partial', 'annotation', 'clip', 'extra', 'empty', 'cover', 'hidden', 'substitute', 'faint-text')
CHECK = r"""
require_once "includes/stemstudiovector.php";
$results=[];
foreach (json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as $name=>$bytes) {
    $tmp=tmpfile();
    fwrite($tmp,base64_decode($bytes,true));
    fflush($tmp);
    $file=stream_get_meta_data($tmp)['uri'];
    [$svg,$text,$printed]=stemStudioPdfDrawingPage($file,1);
    foreach ([1800,2000] as $scale) {
        $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to',(string)$scale,
            '-png','-singlefile',$file],13000000);
        $image=imagecreatefromstring($png);
        $canvas=[imagesx($image),imagesy($image)];
        $box=array_map(fn($x)=>(int)round($x*$scale/500),[50,80,400,240]);
        $read=static fn($source,$area,$words)=>(new StemStudioPdfDrawing($file,1))->read(
            $svg,$text,$area,$canvas,$source,$scale,$words);
        $check=static function($bitmap,$region,$labels) use ($read) {
            try {
                return $read($bitmap,$region,$labels);
            } catch (InvalidArgumentException $error) {
                return ["held"=>$error->getTrace()[0]["line"]??$error->getLine()];
            }
        };
        $results[$name][$scale]=$check($image,$box,$printed);
        if ($name==='complete') {
            $results['absent'][$scale]=$check(null,$box,$printed);
            $results['unproven'][$scale]=$check($image,$box,[]);
            $results['trimmed'][$scale]=$check($image,[$box[0],$box[1],$box[2]-100,$box[3]],$printed);
            imagefilledrectangle($image,intdiv($scale*32,100),intdiv($scale*28,100),
                intdiv($scale*40,100),intdiv($scale*31,100),0xffffff);
            $results['erased'][$scale]=$check($image,$box,$printed);
        }
    }
    fclose($tmp);
}
echo json_encode($results,JSON_THROW_ON_ERROR);
"""


def native():
    data = {k: b64encode(table_pdf(k)).decode() for k in CASES}
    result = subprocess.run([os.getenv('PHP_BIN', 'php'), '-r', CHECK], cwd=ROOT,
                            input=json.dumps(data).encode(), stdout=subprocess.PIPE, check=True)
    return json.loads(result.stdout)


if __name__ == '__main__':
    for name, scales in native().items():
        for scale, result in scales.items():
            if name == 'complete':
                assert 'held' not in result, (name, scale, result)
                rules = [p for p in result['paths'] if p.get('tableRule')]
                assert len(rules) == 27 and len(result['paths']) == 32, (name, scale)
                assert all(abs(p['fillOpacity']-.1412)<.001 and p['fill']=='#141414' for p in rules)
                assert sorted(l['text'] for l in result['labels']) == [str(60+x) for x in (0,1,2,3,4,10,11,12,13,14)]
            else:
                assert 'held' in result, (name, scale)
    print('Table labels, original opacity, incomplete rows, unsupported paint and hidden print checked at both scales.')
