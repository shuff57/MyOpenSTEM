<?php
// Original, offline graph-paper exercises. Requires GD and Poppler.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiostructured.php';
require_once __DIR__.'/../includes/stemstudiovector.php';
require_once __DIR__.'/../includes/worksheetresponseplan.php';

$checks=0;
function paperCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}

// Independent drawing and raster controls. The sheet extends beyond all
// four edges. Its lines alternate direction and miss pixel centres.
function paperSheet(string $case): array {
    $scan=imagecreatetruecolor(1800,900);
    imagefill($scan,0,0,0xffffff);
    $svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1800 900">';
    $text='<doc><page width="1800" height="900"/></doc>';
    $stroke=match($case) {
        'tinted'=>'#d8baf8','dark'=>'#707070','faint'=>'#efefef','gray'=>'#cccccc',default=>'#d8dce0'
    };
    $width=match($case) {
        'wide'=>'1.1','narrow'=>'0.25','thin'=>'0.5','unit'=>'1',default=>'0.7'
    };
    $fg='<path d="M215 252 L584 252" stroke="#27252b" stroke-width="2" fill="none"/>';
    if ($case==='late') $svg.=$fg;
    foreach ([0,1] as $axis) {
        if ($case==='none' || ($case==='parallel' && $axis)) continue;
        $max=$axis?900:1800;
        $end=$axis?1800:900;
        $pitch=$case==='rectangle' && $axis?32:40;
        for ($at=12,$i=0;$at<$max;$at+=$pitch,++$i) {
            if (($at===92 && $case==='outside gap') || ($axis===0 && $at===292 && $case==='inside gap')) continue;
            $v=$at+($case==='off pixel'?0.95:0.35);
            $offset=$at===292 && $axis===0;
            if ($offset && $case==='misaligned') $v+=0.3;
            $start=$offset && $case==='short'?5:0;
            $tail=$offset && $case==='skew'?$v+1:$v;
            $a=$axis?"$start $v":"$v $start";
            $b=$axis?"$end $tail":"$tail $end";
            $d=$i%2?"M$b L$a":"M$a L$b";
            $paint=$case==='inconsistent' && $offset?'#d6dce0':$stroke;
            $extra=match($case) {
                'opacity'=>' stroke-opacity=".7"','dashes'=>' stroke-dasharray="1 1"',
                'rounded'=>' stroke-linecap="round"', default=>''
            };
            $line='<path d="'.$d.'" fill="none" stroke="'.$paint.'" stroke-width="'.$width.'"'.$extra.'/>';
            $svg.=$line;
            if ($offset && $case==='duplicate') $svg.=$line;
            $ink=hexdec(substr($stroke,1));
            if ($axis) imageline($scan,0,$at,1799,$at,$ink);
            else {
                if ($offset && $case==='unprinted') continue;
                $j=$offset && $case==='shift'?$at+2:$at;
                if ($offset && $case==='wrong color') $ink=0xcad8db;
                imageline($scan,$j,0,$j,899,$ink);
                if ($offset && $case==='thick') imageline($scan,$j+1,0,$j+1,899,$ink);
                if ($offset && $case==='soft') imageline($scan,$j-1,0,$j-1,899,0xf9fafb);
            }
        }
    }
    if ($case==='interrupted') imagesetpixel($scan,292,339,0xffffff);
    if ($case==='ink blot') imagesetpixel($scan,292,339,0x202020);
    if ($case==='no drawing') $fg='';
    if ($case!=='late') $svg.=$fg;
    if ($fg && $case!=='absent') imagefilledrectangle($scan,215,251,583,252,0x27252b);
    if ($case==='foreign line') $svg.='<path d="M92 372 L432 372" fill="none" stroke="#27252b"/>';
    if ($case==='unrelated mask') {
        $svg.='<path d="M215 350 L584 350 L584 390 L215 390 Z" fill="#111111"/>';
        imagefilledrectangle($scan,215,350,583,389,0x111111);
    }
    if ($case==='complete cover') {
        $svg.='<path d="M200 372 L600 372" fill="none" stroke="#27252b" stroke-width="2"/>';
        imagefilledrectangle($scan,200,371,599,372,0x27252b);
    }
    $box=$case==='at edge'?[212,200,400,320]:[200,200,400,320];
    return (new StemStudioPdfDrawing())->read($svg.'</svg>',$text,$box,[1800,900],$scan,1800);
}

foreach (['regular','unit','thin','off pixel','gray'] as $case) {
    $drawing=paperSheet($case);
    paperCheck($drawing['width']===400 && $drawing['height']===320 &&
        count($drawing['paths'])===19 && !$drawing['labels'],"Lost a mark in $case");
    foreach ($drawing['paths'] as $i=>$path) {
        [[,$x,$y],[,$u,$v]]=$path['d'];
        if ($i===18) {
            paperCheck([$x,$y,$u,$v]==[15,52,384,52] && $path['lineWidth']==2 && $path['stroke']==='#27252b',
                "Foreground changed in $case");
            continue;
        }
        $j=$i<10?$i:$i-10;
        $at=12.5+40*$j;
        $end=$i<10?320:400;
        $a=$j%2?0:$end;
        $b=$end-$a;
        paperCheck(($i<10?[$x,$y,$u,$v]:[$y,$x,$v,$u])==[$at,$a,$at,$b] &&
            $path['lineWidth']==1 && !$path['fill'] && $path['stroke']===($case==='gray'?'#cccccc':'#d8dce0'),
            "Changed rule $i in $case");
    }
}
paperCheck(count(paperSheet('none')['paths'])===1,'An ordinary contained line should still work');

// Negative controls must leave an image rather than synthesizing lines.
foreach (['late','tinted','dark','faint','wide','narrow','parallel','rectangle','outside gap',
    'inside gap','misaligned','short','skew','inconsistent','opacity','dashes','rounded','duplicate',
    'unprinted','shift','wrong color','thick','soft','interrupted','ink blot','no drawing','absent',
    'foreign line','unrelated mask','complete cover','at edge'] as $case) {
    try {
        paperSheet($case);
        throw new LogicException("Unsafe paper accepted: $case");
    } catch (InvalidArgumentException) {
        ++$checks;
    }
}

// Render a complete synthetic sheet. Exercise both real Poppler scales,
// including the crop identity and approval boundary on the worksheet path.
function paperPdf(): string {
    $art=".85 .86 .87 RG .2 w\n";
    for ($i=5;$i<500;$i+=10) $art.="$i 0 m $i 400 l S\n";
    for ($i=5;$i<400;$i+=10) $art.="0 $i m 500 $i l S\n";
    $art.="0 G .75 w 128 217 m 282 217 l S 128 237 m 282 237 l S\n".
        "0 g BT /F1 9 Tf 144 224 Td (A) Tj 96 0 Td (B) Tj ET\n";
    $objects=[
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '.
            '/Resources << /Font << /F1 4 0 R >> >> >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($art)." >>\nstream\n".$art."endstream"
    ];
    $pdf="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$obj) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$obj\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
stemStudioWithCoursePdf(paperPdf(),function($pdf) {
    $manual=stemStudioPdfDrawing($pdf,1,[400,400,800,400],[2000,1600]);
    $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to','1800',
        '-png','-singlefile',$pdf],13000000);
    $tmp=tmpfile();
    fwrite($tmp,$png);
    fflush($tmp);
    $scan=imagecreatefromstring($png);
    $box=[200,250,600,500];
    $piece=imagecreatefromstring(stemStudioTaskCrop($scan,$box));
    imagesavealpha($piece,true);
    ob_start();
    imagepng($piece);
    $id='studio-'.hash('sha256',ob_get_clean());
    $item=['type'=>'number','worksheetImport'=>true,'number'=>'2','tolerance'=>'0','points'=>3,
        'prompt'=>'Count the entries.','sourcePage'=>1,'approved'=>false,
        'diagram'=>['id'=>$id,'alt'=>'A row on squared paper.'],
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$png)],
        'responseLayout'=>['owner'=>0,'figureBox'=>$box,'fields'=>[['kind'=>'value','box'=>[]]]]];
    $wrong=$item;
    $wrong['diagram']['id']='studio-'.str_repeat('a',64);
    $draft=['questions'=>[$item,$wrong]];
    stemStudioPreparePdfDrawings($draft,$pdf,[1=>stream_get_meta_data($tmp)['uri']]);
    fclose($tmp);
    $inventory=$draft['questions'][0]['diagram']['pdfObjects']??null;
    unset($draft['questions'][0]['diagram']['pdfObjects']);
    paperCheck($inventory && $draft===['questions'=>[$item,$wrong]],'Changed ownership, approval, key or original crop');
    foreach ([360=>$inventory,400=>$manual] as $height=>$drawing) {
        paperCheck($drawing['width']===$height*2 && $drawing['height']===$height &&
            count($drawing['paths'])===32 && array_column($drawing['labels'],'text')===['A','B'],
            'Missing rule, foreground line or label');
        foreach (array_slice($drawing['paths'],0,30) as $i=>$p) {
            $v=$i<20?1:2;
            $expected=($v===1?$i+0.5:29.5-$i)*$height/10;
            paperCheck($p['lineWidth']==1 && abs($p['d'][0][$v]-$expected)<=1 &&
                $p['d'][0][$v]===$p['d'][1][$v] && $p['d'][0][3-$v]===($v===1?$height:0) &&
                $p['d'][1][3-$v]===($v===1?0:$height*2),'Rule moved, clipped incorrectly or reversed');
        }
    }
    return [];
});
echo "$checks graph-paper geometry, printed evidence, fallback and ownership checks passed.\n";
