<?php
// Synthetic data only. Neither a live figure renderer nor a stored image is needed.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checks=0;
function gridTest(bool $passed,string $why): void {
    global $checks;
    ++$checks;
    if (!$passed) throw new RuntimeException($why);
}

$rows=$keys=['Run | Start | Stop | Red | Blue | Green','Example | 1 | 2 | 3 | 4 | 5'];
for ($r=1;$r<=17;$r++) {
    $rows[]="Run $r | ___ | ___ | ___ | ___ | ___";
    $keys[]="Run $r | ".(($r===16 || $r===17)?'?':'0')." | 2 | 3 | 4 | 5";
}
$source=['type'=>'essay','worksheetImport'=>true,'title'=>'Practice','points'=>17,'sourcePage'=>2,
    'prompt'=>"Complete the table.\n".implode("\n",$rows),'referenceKey'=>implode("\n",$keys)];
$grid=stemStudioTableDrawing($source['prompt']);
gridTest(is_array($grid),'The exercise must produce a drawing.');
$full=['source'=>$grid['id'],'params'=>$grid['params'],'id'=>'studio-'.str_repeat('1',64),'alt'=>'Worksheet table'];
$legacy=['params'=>['diagram'=>$grid['params']['diagram']]]+$full;
$plain=stemStudioTableBlocks($source);
// The first card ends before the unresolved rows, so it can still be assigned.
gridTest(count($plain)===2 && array_column($plain,'points')===[15,2],'Lost split or weights.');
gridTest(array_column(array_column($plain,'table'),'sourceRows')===[
    ['first'=>2,'last'=>16,'examples'=>1],['first'=>17,'last'=>18,'examples'=>1],
],'Lost source row ranges.');
$summary=stemStudioImportSummary(['questions'=>$plain]);
gridTest($summary===['questions'=>2,'fields'=>85,'keyed'=>83,'missingTableKeys'=>2],
    'Unknown cells must stay unresolved.');
$proposal=stemStudioTableTransfer($source);

$exercise=static function(array $drawing,bool $retire,string $case) use ($source,$plain,$proposal): void {
    $input=['diagram'=>$drawing]+$source;
    $candidate=stemStudioTableTransfer($input);
    $proposal['removeGrid']=$retire;
    gridTest($candidate===$proposal,"$case changed the manual transfer.");
    $out=stemStudioTableBlocks($input);
    $expected=$plain;
    if (!$retire) foreach ($expected as $i=>$q) $expected[$i]=['diagram'=>$drawing]+$q;
    gridTest($out===$expected,"$case altered the source or native fields.");
    foreach ($out as $card) gridTest(empty($card['approved']) && empty($card['verified']),"$case granted approval.");
    gridTest($input===['diagram'=>$drawing]+$source,"$case mutated the input.");
};
$exercise($full,true,'Current grid');
$exercise($legacy,true,'Legacy grid');
$exercise(['alt'=>'']+$legacy,true,'Legacy grid without a caption');
$exercise(['alt'=>'Review the final annotation.']+$legacy,false,'Teacher description');
$exercise(['source'=>'coordinate-grid']+$legacy,false,'Different generator');
$exercise(['id'=>$full['id'],'alt'=>$full['alt']],false,'Unrelated crop');
foreach ([$full,$legacy] as $exact) {
    foreach (['markup'=>['original'=>$full['id'],'layers'=>[['type'=>'arrow']]],
        'labels'=>'Red, Green','allowPartialPins'=>true,'custom'=>[]] as $key=>$value) {
        $exercise([$key=>$value]+$exact,false,"Image setting $key");
    }
    $art=json_decode($exact['params']['diagram'],true,16,JSON_THROW_ON_ERROR);
    $art['labels'][]=['text'=>'Check here','at'=>[150,45],'size'=>20];
    $changed=$exact;
    $changed['params']['diagram']=json_encode($art,JSON_THROW_ON_ERROR);
    $exercise($changed,false,'Extra annotation');
    $changed=$exact;
    $changed['params']['diagram'].="\n";
    $exercise($changed,false,'Nonidentical bytes');
    foreach (['width'=>1500,'font'=>'Serif','extra'=>false] as $key=>$value) {
        $changed=$exact;
        $changed['params'][$key]=$value;
        $exercise($changed,false,"Extra or edited parameter $key");
    }
}

// A separately printed chart can have the same number of columns as the
// exercise. Even a byte-identical redraw may be useful to the learner.
$context="Given values.\nUnit | First | Second\nA | 2 | 4\nB | 3 | 6\n\n";
$manual=['prompt'=>$context."Complete the table.\nItem | First | Second\nC | ___ | ___",
    'referenceKey'=>'1; 2']+$source;
$chart=stemStudioTableDrawing($manual['prompt']);
gridTest(is_array($chart),'Missing reference chart.');
$manual['diagram']=['params'=>['diagram'=>$chart['params']['diagram']]]+$legacy;
gridTest(!stemStudioTableTransfer($manual)['removeGrid'],'A separate reference chart was removed.');
echo "$checks exact grid, source drawing, annotation and transfer checks passed\n";
