<?php
// CLI only. Optional local replay contains keyed question arrays by page.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('k',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function listCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function listRecover(array $item): array {
    return stemStudioRecoverWorksheetFields(['questions'=>[$item]])['questions'][0];
}
function listScorer(array $item,int $count): array {
    global $DBH;
    $q=listRecover($item);
    listCheck($q['type']==='table' && count(stemStudioTableAnswerCells($q))===$count,'One answer per blank');
    listCheck($q['points']===$item['points'] && !isset($q['referenceKey']) && empty($q['verified']) &&
        empty($q['answerVerified']) && !isset($q['answerSeal']) && !empty($q['sourceWarning']),'Review and total');
    listCheck(listRecover($q)===$q,'Stable reopen');
    $normalized=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    listCheck($normalized['table']===$q['table'],'Preserve exactness and units');
    try {
        stemStudioCompileQuestion($q,true);
        throw new RuntimeException('Unchecked list compiled');
    } catch (InvalidArgumentException $expected) {}
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioStandalone($DBH,$compiled,7,true)->displayQuestion(0,['showans'=>false,'includeans'=>false]);
    listCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        !str_contains($render['html'],$q['sourceWarning']),'Student does not receive private review');
    preg_match_all('/\bid="qn(\d+)"/',$render['html'],$ids);
    listCheck(array_map('intval',$ids[1])===range(1000,999+$count),'Independent inputs');
    listCheck(stemStudioCheckScoring($DBH,$q,$compiled)===$count,'All and none');
    return $compiled;
}
function listScore(array $compiled,array $responses,array $expected): void {
    global $DBH;
    foreach ($responses as $i=>$answer) $_POST['qn'.(1000+$i)]=$answer;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    listCheck(empty($score['errors']) && array_values($score['raw'])==$expected,'Independent exact scores');
}
$common=['points'=>4,'type'=>'essay','worksheetImport'=>true,'verified'=>true,'answerVerified'=>true,'sourcePage'=>2];
$metric=['prompt'=>"Convert the following:\n25 600 mm = ___ m\n4.5 Mg = ___ kg\n600 µs = ___ ms\n1000 B = ___ kB",
    'referenceKey'=>"25.6 m\n4500 kg\n0.6 ms\n1 kB"]+$common;
$commonUnit=['prompt'=>"Convert the following to mm:\n2 m = ___\n0.25 km = ___",'referenceKey'=>"2000 mm\n250000 mm"]+$common;
$ions=['prompt'=>"Fill in the missing charges. The first one has been done for you.\nOH_¹⁻_   NH₄___\nSO₄___    ClO₂___",
    'referenceKey'=>"NH₄⁺\nSO₄²⁻; ClO₂⁻"]+$common;
$c=listScorer($metric,4);
listScore($c,['25.61','4500','0.59','1'],[0,1,0,1]);
listCheck(str_contains(listRecover($metric)['sourceWarning'],'1000 B'),'Byte convention');
listScorer($commonUnit,2);
$c=listScorer($ions,3);
listScore($c,['+1','2-','-'],[1,1,1]);
listScore($c,['-1','2+','-'],[0,0,1]);
foreach ([
    ['referenceKey'=>"25.6 m\n0.0045 kg\n0.6 ms\n1 kB"]+$metric,
    ['referenceKey'=>"25.6 m\n4500 kg\n0.6 ms\n1 KiB"]+$metric,
    ['referenceKey'=>"25.6 m\n4500 kg\n0.6 ms"]+$metric,
    ['prompt'=>str_replace('25 600','25 60',$metric['prompt'])]+$metric,
    ['referenceKey'=>"NH₄⁺\nClO₂⁻; SO₄²⁻"]+$ions,
    ['referenceKey'=>"NH₄⁺\nSO₄²⁻; ClO₂"]+$ions,
    ['referenceKey'=>"NH₄⁺\nSO₄²⁻; ClO₂⁻ or another answer"]+$ions,
    ['prompt'=>str_replace('OH_¹⁻_','OH___',$ions['prompt'])]+$ions,
    ['answerSeal'=>'stale']+$metric,['rubric'=>'Give credit for work']+$ions
] as $bad) {
    $held=listRecover($bad);
    listCheck($held['type']==='essay' && $held['referenceKey']===$bad['referenceKey'] && !$held['verified'] &&
        $held['prompt']===$bad['prompt'] && $held===listRecover($held),'Ambiguous or edited list remains intact');
}
foreach ([['worksheetImport'=>false]+$metric,['approved'=>true]+$ions] as $skip)
    listCheck(listRecover($skip)===$skip,'Manual or approved');
// Other wordings and layouts of a conversion list. The keys are still proved
// equal to the givens, so wrong, blank and swapped entries earn nothing.
foreach ([
    ['prompt'=>"Convert each measurement to km.\n1600.0 m = ___ km\n2050 cm = ___ km",'referenceKey'=>"1.6 km\n0.0205 km"],
    ['prompt'=>"Convert the following to km:\n1600.0 m = ___ 2050 cm = ___",'referenceKey'=>"1.6 km\n0.0205 km"],
    ['prompt'=>"Unit practice.\nConvert these measurements.\n1600.0 m = ___ km; 2050 cm = ___ km",'referenceKey'=>'1.6 km; 0.0205 km'],
    ['prompt'=>"Convert to km.\n1600.0 m = ___\n2050 cm = ___",'referenceKey'=>"1600.0 m = 1.6 km\n2050 cm = 0.0205 km"],
] as $list) {
    $c=listScorer($list+$common,2);
    listScore($c,['1.6','0.0205'],[1,1]);
    listScore($c,['0.0205','1.6'],[0,0]);
    listScore($c,['',''],[0,0]);
    listScore($c,['16','0.205'],[0,0]);
}
foreach ([
    ['prompt'=>"Convert each measurement to km.\n1600.0 m = ___ km\n2050 cm = ___ km",'referenceKey'=>"0.0205 km\n1.6 km"],
    ['prompt'=>"Convert each measurement to km. Show your work.\n1600.0 m = ___ km\n2050 cm = ___ km",'referenceKey'=>"1.6 km\n0.0205 km"],
    ['prompt'=>"Convert any one to km.\n1600.0 m = ___ km\n2050 cm = ___ km",'referenceKey'=>"1.6 km\n0.0205 km"],
    ['prompt'=>"Convert each measurement.\n1600.0 m = ___\n2050 cm = ___",'referenceKey'=>"1.6 km\n0.0205 km"],
    ['prompt'=>"Convert each to kilometers.\n1600.0 m = ___\n2050 cm = ___",'referenceKey'=>"1.6 km\n0.0205 km"],
] as $bad) {
    $held=listRecover($bad+$common);
    listCheck($held['type']==='essay' && $held['referenceKey']===$bad['referenceKey'] && !$held['verified'] &&
        $held['prompt']===$bad['prompt'],'Unproved conversion list remains intact: '.$bad['prompt']);
}
// A list with no stated unit cannot be proved, but labelled keys still give
// each printed line its own held response.
$labelled=listRecover(['prompt'=>"Convert each measurement.\n1600.0 m = ___\n2050 cm = ___",
    'referenceKey'=>"1600.0 m = 1.6 km\n2050 cm = 20.5 m"]+$common);
listCheck($labelled['type']==='multipart' && array_column($labelled['parts'],'referenceKey')===['1.6 km','20.5 m'] &&
    empty($labelled['verified']) && empty($labelled['answerVerified']),'Labelled list splits for review');
if (isset($argv[1])) {
    $pages=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR);
    listScorer($pages[2821][0],16);
    listCheck(str_contains(listRecover($pages[2821][0])['sourceWarning'],'NO₄'),'Uncertain symbol needs confirmation');
    listScorer($pages[2823][0],6);
    listScorer($pages[2823][1],12);
}
echo "$checks list checks passed\n";
