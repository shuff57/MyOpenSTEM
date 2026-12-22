<?php
// Offline with GD and Poppler. A small label outside a pie slice can
// overlap the slice's bounding box. No imported pages or services.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiostructured.php';
require_once __DIR__.'/../includes/stemstudiovector.php';
require_once __DIR__.'/../includes/worksheetresponseplan.php';

$checks=0;
function scaleCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function scaleHold(string $why,callable $read): void {
    try {
        $read();
    } catch (InvalidArgumentException $e) {
        scaleCheck($e->getMessage()!=='',$why);
        return;
    }
    throw new LogicException($why);
}
function scalePdf(string $body): string {
    $objects=[
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '.
            '/Resources << /Font << /F1 4 0 R >> >> >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Length '.strlen($body)." >>\nstream\n".$body."\nendstream"
    ];
    $bytes="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($bytes));
        $bytes.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $bytes.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($bytes)."\n%%EOF\n";
}

// Deterministic low-resolution evidence. A faint crossbar and right stem
// leave only one dark edge. The corresponding detail PDF must independently
// show the full H. No installed font influences these controls.
function scaleGlyph(string $file,string $area,bool $faint=false,bool $late=false,
    array $crop=[270,450,540,540]): array {
    $svg='<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.
        'viewBox="0 0 500 400"><defs><g id="glyph-1-2"><path d="M0 0 L0 -2.2 L.28 -2.2 '.
        'L.28 -1.28 L1.42 -1.28 L1.42 -2.2 L1.7 -2.2 L1.7 0 L1.42 0 L1.42 -1 L.28 -1 L.28 0 Z"/>'.
        '</g></defs>';
    $glyph='<g fill="#000000"><use x="150" y="200" xlink:href="#glyph-1-2"/></g>';
    $text='<doc><page width="500" height="400"><word xMin="150" yMin="197.5" xMax="152" yMax="201">H</word></page></doc>';
    $scan=imagecreatetruecolor(1800,1440);
    imagefill($scan,0,0,0xffffff);
    imagefilledrectangle($scan,540,712,540,719,$faint?0xeeeeee:0);
    imagefilledrectangle($scan,545,712,545,719,0xbbbbbb);
    imagefilledrectangle($scan,541,716,544,716,0xbbbbbb);
    $svg.=($late?$glyph.$area:$area.$glyph).'</svg>';
    return (new StemStudioPdfDrawing($file,1))->read($svg,$text,$crop,[1800,1440],$scan,1800,[true]);
}

$area=static fn($d,$style='')=>'<path d="'.$d.'" fill="#386729" '.$style.'/>';
$triangle='M100 160 L100 240 L172 240 Z';
$ink='150 200 .28 2.2 re 151.42 200 .28 2.2 re 150 201 1.7 .28 re f';
stemStudioWithCoursePdf(scalePdf($ink),function($file) use ($area,$triangle) {
    // Both diagonals, both signs, plus the usual Cairo trailing move.
    foreach ([$triangle.' M100 160','M200 160 L200 240 L128 240 Z',
        'M100 240 L100 160 L172 160 Z','M200 240 L200 160 L128 160 Z'] as $d) {
        $drawing=scaleGlyph($file,$area($d,'stroke="#000000" stroke-width=".2" stroke-linejoin="round"'));
        scaleCheck(count($drawing['paths'])===1 && array_column($drawing['labels'],'text')===['H'],
            'Separated polygon blocked a supported detail check');
    }
    $separate=$area($triangle);
    scaleHold('No higher resolution evidence',fn()=>scaleGlyph('',$separate));
    scaleHold('Insufficient contrast on the original',fn()=>scaleGlyph($file,$separate,true));
    scaleHold('Never move a covered label ahead of later paint',fn()=>scaleGlyph($file,$separate,false,true));
    scaleHold('Do not exceed the detail area budget',fn()=>scaleGlyph($file,$separate,false,false,[0,0,1500,1000]));
    foreach ([
        'enclosing fill'=>$area('M100 160 L200 160 L200 240 L100 240 Z'),
        'slanted edge through glyph'=>$area('M100 150 L100 240 L190 240 Z'),
        'near miss inside the ink guard'=>$area('M100 152 L100 240 L188 240 Z'),
        'stroke reaches glyph'=>$area($triangle,'stroke="#000000" stroke-width="21" stroke-linejoin="round"'),
        'miter envelope'=>$area($triangle,'stroke="#000000" stroke-width="4" stroke-linejoin="miter"'),
        'curved boundary'=>$area('M100 160 L100 240 L172 240 C196 116 96 152 100 160 Z'),
        'second polygon'=>$area($triangle.' M149 197 L152 197 L152 202 L149 202 Z'),
        'second dark stroke'=>$separate.'<path d="M150 190 L150 210" fill="none" stroke="#000000"/>'
    ] as $why=>$object) scaleHold($why,fn()=>scaleGlyph($file,$object));
    return [];
});
foreach (['1 1 1 rg 150 200 2 2 re f','150 200 .28 2.2 re f'] as $weak) {
    stemStudioWithCoursePdf(scalePdf($weak),function ($file) use ($area,$triangle) {
        scaleHold('Incomplete higher resolution glyph',fn()=>scaleGlyph($file,$area($triangle)));
        return [];
    });
}

// The complete inventory route with the same physical rectangle at both
// scales. Render an original PDF and calculate the stored crop ID just as
// Studio does. The source bitmap stays at 1800 regardless of label size.
$art=".22 .51 .26 rg .25 w 1 j 1 J 100 260 m 228 150 l 100 150 l h B\n".
    "0 g BT /F1 3.5 Tf 194 240 Td (Leaf) Tj ET\n";
stemStudioWithCoursePdf(scalePdf($art),function($file) {
    $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to','1800',
        '-png','-singlefile',$file],13000000);
    $tmp=tmpfile();
    fwrite($tmp,$png);
    fflush($tmp);
    $scans=[1=>stream_get_meta_data($tmp)['uri']];
    $scan=imagecreatefromstring($png);
    $crop=[170,300,500,675];
    $bounds=stemStudioTaskCropBounds($scan,$crop);
    scaleCheck(array_values($bounds)===[306,432,594,540],'Unexpected inventory rectangle');
    $piece=imagecreatefromstring(stemStudioTaskCrop($scan,$crop));
    imagesavealpha($piece,true);
    ob_start();
    imagepng($piece);
    $id='studio-'.hash('sha256',ob_get_clean());
    $item=['type'=>'number','worksheetImport'=>true,'number'=>'37','tolerance'=>'0','sourcePage'=>1,
        'prompt'=>'Read the indicated value.','points'=>4,'approved'=>false,
        'diagram'=>['id'=>$id,'alt'=>'Green area with a label.'],
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$png)],
        'responseLayout'=>['owner'=>0,'figureBox'=>$crop,'fields'=>[['kind'=>'value','box'=>[]]]]];
    $stale=$wrong=$offset=$item;
    $stale['sourceCheck']['pageHash']=str_repeat('a',64);
    $wrong['diagram']['id']='studio-'.str_repeat('f',64);
    $offset['responseLayout']['figureBox'][0]++;
    $draft=['questions'=>[$item,$stale,$wrong,$offset,$item+['answerSeal'=>str_repeat('1',64)],
        array_replace($item,['approved'=>true]),$item+['sourceDetached'=>true]]];
    $before=$draft;
    stemStudioPreparePdfDrawings($draft,$file,$scans);
    $objects=$draft['questions'][0]['diagram']['pdfObjects']??null;
    scaleCheck($objects && [$objects['width'],$objects['height']] === [594,540],
        'Expected an editable picture matching the inventory pixels');
    $again=$draft;
    stemStudioPreparePdfDrawings($again,$file,$scans);
    scaleCheck($again===$draft,'Opening a second time changed the proposal');
    unset($draft['questions'][0]['diagram']['pdfObjects']);
    scaleCheck($draft===$before && hash_file('sha256',$scans[1])===hash('sha256',$png),
        'Unexpected change to the scan, grade, review, source or another crop');
    $manual=stemStudioPdfDrawing($file,1,[340,480,660,600],[2000,1600]);
    scaleCheck(array_column($objects['labels'],'text')===['Leaf'] &&
        array_column($manual['labels'],'text')===['Leaf'] && count($objects['paths'])===1 &&
        count($manual['paths'])===1,'Incorrect paths or labels');
    $label=$objects['labels'][0];
    $labels=[['Leaf',(int)round(100*$label['x']),(int)round(100*$label['y'])]];
    scaleCheck($objects['cropCheck']===hash('crc32b',json_encode([$id,1,$labels])),
        'The transcription must be tied to the unchanged 1800 crop');
    foreach (['x','y','width','height'] as $field) {
        scaleCheck(abs($label[$field]-.9*$manual['labels'][0][$field])<.02,'Label drift');
    }
    foreach ($manual['paths'][0]['d'] as $i=>$op) {
        $got=$objects['paths'][0]['d'][$i];
        scaleCheck($got[0]===$op[0],'Shifted contour command');
        for ($j=1;$j<count($op);++$j) scaleCheck(abs($got[$j]-.9*$op[$j])<.02,'Contour drift');
    }
    $large=$before+['reviewNotes'=>str_repeat('a',2000000)];
    $guard=$large;
    stemStudioPreparePdfDrawings($guard,$file,$scans);
    scaleCheck($guard===$large,'Document size budget exceeded');
    fclose($tmp);
    return [];
});
echo "$checks checks passed for separated polygons, glyph visibility, identity and inventory coordinates.\n";
