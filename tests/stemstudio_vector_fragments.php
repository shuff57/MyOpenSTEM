<?php
// Two independent synthetic readings of a rotated axis. Units, whitespace,
// direction and glyph visibility must not be inferred from context.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiovector.php';
$checks=0;
function fragmentCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new LogicException($what);
    ++$checks;
}

foreach ([-90,90] as $turn) {
    $y=fn($offset)=>$turn===90?12+$offset:124-$offset;
    $x=$turn===90?22:26;
    $box=function ($from,$to,$label) use ($y) {
        $a=min($y($from),$y($to));
        $b=max($y($from),$y($to));
        return '<word xMin="20" xMax="28" yMin="'.$a.'" yMax="'.$b.'">'.$label.'</word>';
    };
    $run=fn($offset,$text)=>'<text font="7" width="0" height="8" left="'.$x.'" top="'.($y($offset)-6).'">'.$text.'</text>';
    // The word boxes need not occur in paint order.
    $words=$box(46,62,'(mm)').$box(0,24,'Growth').$box(27,43,'rate');
    $read=fn($direct,$bbox=null)=>StemStudioPdfDrawing::printedWords(
        '<html><body><doc><page>'.($bbox??$words).'</page></doc></body></html>',
        '<pdf2xml><page number="3">'.$direct.'</page></pdf2xml>',3);
    $expected=[1=>$turn,2=>$turn,0=>$turn];
    $a=$run(0,'Gr');
    $b=$run(8,'ow');
    $c=$run(16,'th rate (m');
    $d=$run(54,'m)');
    $full=$a.$b.$c.$d;
    fragmentCheck($read($run(0,'Growth rate (mm)'))===$expected,'Intact label');
    fragmentCheck($read($full)===$expected,'Multiple mid-word splits');
    fragmentCheck($read($run(0,'G').$run(4.5,'rowth rate (mm)'))===$expected,'First letter and uneven advance');
    fragmentCheck($read($run(0,'Growth ra').$run(35,'te (mm)'))===$expected,'Interior split after a word');
    fragmentCheck($read($run(0,'Growth rate (m').$d)===$expected,'Only unit split');
    fragmentCheck($read($run(0,'Δ').$run(5,'t'),$box(0,9,'Δt'))===[0=>$turn],'Exact multibyte text');
    fragmentCheck($read($run(0,'Growth').$run(27,'rate (mm)'))===$expected,'Separate, intact runs');
    fragmentCheck($read($full.$run(80,'Outside'))===$expected,'Unrelated label outside span');

    // Every nonempty prefix inside the first word, including its
    // penultimate letter. A ninth run exceeds the conservative bound.
    for ($i=1;$i<6;$i++) {
        $joined=$run(0,substr('Growth',0,$i)).$run(4*$i,substr('Growth rate (mm)',$i));
        fragmentCheck($read($joined)===$expected,'Valid split '.$i);
    }
    $long='';
    foreach (str_split('ABCDEFGHI') as $index=>$char) $long.=$run(4*$index,$char);
    fragmentCheck(!array_filter($read($long,$box(0,36,'ABCDEFGHI'))),'Too many fragments');

    foreach ([
        'reordered'=>$a.$c.$b.$d,
        'wrong paint order'=>$a.$run(16,'ow').$run(8,'th rate (m').$d,
        'coincident offsets'=>$a.$run(0,'ow').$c.$d,
        'near word edge'=>$a.$run(.2,'ow').$c.$d,
        'next word'=>$a.$run(28,'ow').$c.$d,
        'unit overhang'=>$a.$b.$c.$run(63,'m)'),
        'gap'=>$a.$b.$c.$run(45,'m)'),
        'wrong font'=>$a.str_replace('font="7"','font="2"',$b).$c.$d,
        'no font'=>str_replace('font="7"','',$full),
        'tilt'=>$a.str_replace('left="'.$x.'"','left="'.($x+.01).'"',$b).$c.$d,
        'height change'=>$a.str_replace('height="8"','height="8.1"',$b).$c.$d,
        'nonzero advance'=>$a.str_replace('width="0"','width=".1"',$b).$c.$d,
        'nearby baseline'=>str_replace('left="'.$x.'"','left="'.($x+.001).'"',$full),
        'close but different height'=>str_replace('height="8"','height="8.001"',$full),
        'formatting'=>$a.$run(8,'<b>ow</b>').$c.$d,
        'hidden metadata'=>$a.str_replace('font="7"','font="7" opacity="0"',$b).$c.$d,
        'intervening object'=>$a.'<image/>'.$b.$c.$d,
        'missing fragment'=>$a.$c.$d,
        'missing tail'=>$a.$b.$c,
        'trailing bytes'=>$a.$b.$c.$run(54,'m)X'),
        'extra space'=>str_replace('th rate','th  rate',$full),
        'omitted space'=>str_replace('th rate','thrate',$full),
        'lookalike replacement'=>str_replace('ow','0w',$full),
        'misplaced closing glyph'=>$a.$b.$c.$run(62,'m)'),
        'wrong unit'=>$a.$b.$c.$run(54,'L)'),
        'wrong case'=>$a.$b.$c.$run(54,'M)'),
        'duplicate'=>$full.$full,
        'duplicate interior'=>$full.$b,
        'unclaimed interior'=>$run(10,'z').$full,
        'offset foreign run'=>$full.str_replace('left="'.$x.'"','left="'.($x+.50).'"',$b),
        'ambiguous final word'=>$full.$run(57,'m)')
    ] as $label=>$other) fragmentCheck(!array_filter($read($other)),$label);
    foreach ([
        'first word repeated'=>$words.$box(0,24,'Growth'),
        'last word repeated'=>$words.$box(46,62,'(mm)'),
        'competing interior word'=>$words.$box(8,14,'ow'),
        'ambiguous overlaid column'=>$words.str_replace(['xMin="20"','xMax="28"'],
            ['xMin="20.4"','xMax="28.4"'],$box(3,15,'rate')),
        'replacement in bounding boxes'=>str_replace('(mm)','(cm)',$words),
        'omitted word'=>str_replace($box(27,43,'rate'),'',$words),
        'partial bounding box'=>str_replace($box(46,62,'(mm)'),$box(46,52,'(mm)'),$words),
        'large gap'=>$box(0,24,'Growth').$box(35,43,'rate').$box(46,62,'(mm)'),
        'reversed words'=>$box(0,24,'Growth').$box(27,43,'(mm)').$box(46,62,'rate')
    ] as $label=>$other) fragmentCheck(!array_filter($read($full,$other)),$label);
}

// Drive the real Poppler text, SVG and bitmap readers. A PDF text array
// deliberately uses several strings within one word. No input files needed.
function fragmentPdf(string $body): string {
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

foreach ([-90=>'0 1 -1 0 83 168',90=>'0 -1 1 0 70 246'] as $angle=>$matrix) {
    $marks="0 G 2 w 114 288 m 114 125 l 399 125 l S\n";
    $label='[(Gr) 13 (ow) -9 (th \(m) 8 (m\))] TJ';
    $paint=fn($text)=>"BT /F1 13 Tf $matrix Tm $text ET\n";
    $readPdf=fn($art)=>stemStudioWithCoursePdf(fragmentPdf($marks.$art),
        static fn($file)=>stemStudioPdfDrawing($file,1,[200,320,1600,960],[2000,1600]));
    $result=$readPdf($paint($label));
    $rotations=array_column($result['labels'],'rotation','text');
    fragmentCheck(count($result['labels'])===2 && ($rotations['Growth']??null)===$angle &&
        ($rotations['(mm)']??null)===$angle,'PDF lost the original axis label or direction');
    foreach ([
        'replacement unit'=>$paint('/Span << /ActualText (Growth \(cm\)) >> BDC '.$label.' EMC'),
        'replacement word'=>$paint('/Span << /ActualText (Gr0wth \(mm\)) >> BDC '.$label.' EMC'),
        'hidden text'=>$paint('3 Tr '.$label),
        'white on white'=>"1 g\n".$paint($label),
        'covered label'=>$paint($label)."1 g 55 100 50 180 re f\n",
        'tilted text'=>"1 .01 -.01 1 0 0 cm\n".$paint($label),
        'overprint'=>$paint($label).$paint($label),
        'isolated glyph'=>$paint('[(Gr) 13 (owth x \(mm\))] TJ')
    ] as $why=>$art) {
        $held=false;
        try { $readPdf($art); }
        catch (InvalidArgumentException $e) { $held=true; }
        fragmentCheck($held,"Unsafe PDF accepted: $why");
    }
}
echo "OK $checks split vertical PDF label checks\n";
