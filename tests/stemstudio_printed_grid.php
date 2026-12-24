<?php
// Offline Poppler tests. The source of every value, blank, header and total
// is a real PDF stream. No image transcription or answer model is involved.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
const GRID_ROWS=[['Number','Double','Triple'],['120','240',''],['1.20','','3.60'],['-5','',''],['0','','0']];
$checks=0;
stemStudioWorkspace(static function($dir) {
    global $mode,$CFG;
    $CFG['GEN']['filesigsecret']=[random_bytes(32)];
    $pdf="$dir/table.pdf";
    $png="$dir/table.png";
    $read=static function(string $bytes,?string $otherLayout=null) use ($pdf,$png,$dir) {
        file_put_contents($pdf,$bytes);
        stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-png','-singlefile',$pdf,"$dir/table"],1024);
        $layout=stemStudioPdfReadText($pdf,1,1,32000);
        $result=stemStudioReadPrintedGrid($pdf,$png,1,'Practice',$otherLayout??$layout,$review,$pending);
        return [$result,$review,$pending,$layout];
    };
    $drawing=gridDrawing();
    $name="BT /F1 10 Tf 75 742 Td (Name) Tj ET\n104 741 m 278 741 l S\n";
    $divider="44 759 m 540 759 l S\n";
    $heading=static fn($s)=>"BT /F1 18 Tf 72 767 Td ($s) Tj ET\n";
    $title=$heading('Math Practice').$divider.$name;
    $flat=$drawing;
    foreach (GRID_POS as [$r,$c]) {
        $x=106+140*($c-1);
        $y=630-50*$r;
        $flat.="$x $y m ".($x+55)." $y l S\n";
    }
    $positive=[
        'plain'=>gridPdf($drawing),
        'plain subject title'=>gridPdf($heading('Measurement practice').$drawing),
        'page footer'=>gridPdf($drawing."BT /F1 9 Tf 528 29 Td (Page 12) Tj ET\n"),
        'offset name rule'=>gridPdf(str_replace('104 741','120 741',$name).$drawing),
        'full heading tint'=>gridPdf("q 0.92 g 72 610 420 50 re f Q\n".$drawing),
        'student ID, title and divider'=>gridPdf($title.$drawing),
        'one total'=>gridPdf(gridDrawing('1. Complete the table. [1 point]')),
        'separate total'=>gridPdf(gridDrawing('1. Complete the table. (7 points)')),
        'same page'=>gridPdf(gridDrawing('Fill every blank cell in the table.')),
        'named targets'=>gridPdf(gridDrawing('Write one number in each empty box in the table.')),
        'absolute page edges'=>gridPdf($drawing,size:'595.2756 841.8898'),
        'drawn lines'=>gridPdf(str_replace('Complete the table.','Complete the table. Write your answers on the lines.',$flat)),
        'rounding'=>gridPdf(gridDrawing('Complete the table. Round to two decimal places.')),
    ];
    foreach ($positive as $mode=>$bytes) {
        [$result,$review,$pending,$layout]=$read($bytes);
        gridAssert($result && !$review && !$pending,'visible exercise did not pass');
        if ($mode==='plain') $ordinary=$layout;
        $q=$result['draft']['questions'][0];
        $total=match($mode) {'one total'=>1,'separate total'=>7,default=>null};
        gridAssert(stemStudioSourceTablePoints($q)===$total && !isset($q['referenceKey']) &&
            !isset($q['answerCheck']) && !isset($q['answerSeal']) && empty($q['verified']),'premature key or credit');
        $draft=stemStudioGridRecovery($result['draft'],$result['table']);
        $item=$draft['questions'][0];
        gridAssert($item['type']==='table' && count($draft['questions'])===1 && $item['points']===($total??5) &&
            array_map(static fn($f)=>[$f['row'],$f['column']],stemStudioResponsePlan($item))===GRID_POS,'shifted blanks');
        foreach (GRID_ROWS as $r=>$row) foreach ($row as $c=>$value) {
            $cell=$item['table']['rows'][$r][$c];
            gridAssert($value===''?is_array($cell) && $cell['answer']==='':$cell===$value,'lost a printed value or inferred a key');
        }
    }
    $negative=[
        'open border'=>str_replace('72 560 m 492 560 l S','72 560 m 218 560 l S',$drawing),
        'overprinted answer'=>str_replace('(120) Tj','(120) Tj 0 0 Td (127) Tj',$drawing),
        'decimal overwritten'=>str_replace('(1.20) Tj','[(1.) 245 (20)] TJ',$drawing),
        'negative sign overlapped'=>str_replace('(-5) Tj','[(-) 290 (5)] TJ',$drawing),
        'white text'=>str_replace('(120) Tj','1 g (120) Tj 0 g',$drawing),
        'invisible text'=>str_replace('(120) Tj','3 Tr (120) Tj 0 Tr',$drawing),
        'digit erased'=>$drawing."q 1 g 120 577 17 17 re f Q\n",
        'body tint'=>"q 0.94 g 352 560 140 50 re f Q\n".$drawing,
        'partly tinted header'=>"q 0.94 g 72 610 140 50 re f Q\n".$drawing,
        'arrow or other mark'=>$drawing."384 478 m 419 482 l S\n",
        'mixed drawn and empty'=>$drawing."384 478 m 419 478 l S\n",
        'orphan task'=>$drawing."BT /F1 14 Tf 72 344 Td (2. Which total is greatest?) Tj ET\n",
        'multiple tasks above'=>str_replace('Complete the table.','Complete the table. Then find the median.',$drawing),
        'not every cell'=>str_replace('Complete the table.','Fill in the Double column of the table.',$drawing),
        'allocation'=>str_replace('Complete the table.','Complete the table. (2 points) per cell.',$drawing),
        'reference'=>str_replace('Complete the table.','Complete the table. The answers are 1, 2, 3, 4, 5.',$drawing),
        'response limit'=>str_replace('Complete the table.','Complete the table. Each row has 1 response.',$drawing),
        'reserved space'=>str_replace('Triple','Reserved',$drawing),
        'administrative'=>str_replace('Triple','TA use',$drawing),
        'teacher column'=>str_replace('Triple','Teacher initials',$drawing),
        'duplicate titles'=>str_replace('Triple','double',$drawing),
        'footer with instruction'=>$drawing."BT /F1 9 Tf 505 29 Td (Page 3 only) Tj ET\n",
        'trailing number in corner'=>$drawing."BT /F1 9 Tf 528 29 Td (24) Tj ET\n",
        'operation without divider'=>$heading('Multiplication').$drawing,
        'semantic page title'=>$heading('Odd Rows').$divider.$drawing,
        'operation in heading'=>$heading('Subtraction').$divider.$drawing,
        'precision in heading'=>$heading('Three Decimal Places').$divider.$drawing,
        'marked content'=>str_replace('(120) Tj','/Span << /ActualText (127) >> BDC (120) Tj EMC',$drawing),
        'label over border'=>str_replace('106 580 Td','203 580 Td',$drawing),
    ];
    foreach ($negative as $mode=>$commands) {
        [$result,$review,$pending]=$read(gridPdf($commands));
        gridAssert(!$result && !$pending && $review===1,'unsafe local read or missing hold');
    }
    $mode='independent layout';
    foreach (['120'=>'127','1.20'=>'1.2','-5'=>'5','Triple'=>'Double'] as $value=>$substitute) {
        [$result,$review,$pending]=$read($positive['plain'],str_replace($value,$substitute,$ordinary));
        gridAssert(!$result && !$pending && $review===1,'layout mismatch');
    }
    $mode='changed font map';
    foreach (['0','7'] as $digit) {
        [$result,$review,$pending]=$read(gridMapped($drawing,false,$digit));
        gridAssert(!$result && !$pending && $review===1,'remapped base font trusted');
    }
    $mode='outside scope';
    foreach (['Read the table.','Plot the results.','How many readings are shown?'] as $direction) {
        [$result,$review,$pending]=$read(gridPdf(gridDrawing($direction)));
        gridAssert(!$result && !$pending && !$review,'unrelated reference intercepted');
    }
});
echo "$checks physical PDF grid checks passed\n";
