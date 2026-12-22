<?php
// Offline native scoring. Optionally pass a local draft JSON for a private
// 15-row regression. No worksheet contents are emitted or saved.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('m',32)];
$imasroot='';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';

function metricCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function metricRecover(array $item): array {
    return stemStudioRecoverWorksheetFields(['questions'=>[$item]])['questions'][0];
}
function metricTestEngine(array $item,int $count,bool $usesD=true): array {
    global $DBH;
    $q=metricRecover($item);
    metricCheck($q['type']==='table' && $q['points']===$item['points'],'Expected one table and original point total');
    metricCheck(!isset($q['referenceKey']) && !isset($q['answerSeal']) && !isset($q['answerCheck']) &&
        !isset($q['sourceCheck']) && !$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']) &&
        !stemStudioVerifiedArithmetic($q),'The recovered rubric requires review');
    metricCheck(metricRecover($q)===$q,'Second recovery changed the draft');
    $cells=stemStudioTableAnswerCells($q);
    metricCheck(count($cells)===$count && count($q['table']['rows'])===1+intdiv($count,3),'Missing rows or responses');
    $lines=preg_split('/\R/u',trim($item['prompt']));
    metricCheck($q['prompt']===$lines[0],'Changed student directions');
    metricCheck(str_contains($q['sourceWarning'],'D for deka (10)')===$usesD,'Wrong private unit convention');
    foreach (array_slice($q['table']['rows'],1) as $i=>$row) {
        $printed=array_map('trim',explode('|',trim($lines[$i+2],'| ')));
        metricCheck(array_slice($row,0,2)===array_slice($printed,0,2),'Changed a row label or printed measurement');
    }
    try {
        stemStudioCompileQuestion($q,true);
        throw new RuntimeException('Unchecked metric chart can be assigned');
    } catch (InvalidArgumentException $expected) {}
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioStandalone($DBH,$compiled,7,true)->displayQuestion(0,['showans'=>false,'includeans'=>false]);
    $html=filter($render['html']);
    metricCheck(empty($render['errors']) && !isset($render['jsparams']['ans']),'Student render failed or exposed answers');
    metricCheck(!str_contains($html,'deka (10)') && !str_contains($html,'Inspect the crop.'),'Exposed a private teacher warning');
    preg_match_all('/\bid="qn(\d+)"/',$html,$ids);
    metricCheck(array_map('intval',$ids[1])===range(1000,999+$count),'Expected one independent input per conversion');
    preg_match_all('~<td\b[^>]*>(.*?)</td>~s',$html,$body);
    $responses=array_values(array_filter($body[1],fn($s)=>str_contains($s,'id="qn')));
    metricCheck(count($responses)===$count,'A converted value is missing its input');
    foreach ($cells as $i=>$cell) {
        $kind=stemStudioTableCellKind($cell);
        metricCheck($kind['kind']==='number' && $kind['unit']!=='' &&
            stemStudioPlain($responses[$i])===$kind['unit'],'Incorrect unit or exposed answer at index '.$i);
        $values[$i]=$kind['value'];
    }
    metricCheck(stemStudioCheckScoring($DBH,$q,$compiled)===$count,'Expected full and empty scores for each conversion');
    foreach ($values as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    $_POST['qn1000']='-999';
    $_POST['qn'.(999+$count)]='-999';
    $raw=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'];
    $_POST=[];
    foreach ($values as $i=>$value) {
        metricCheck(isset($raw[$i]) && (float)$raw[$i]===($i===0 || $i===$count-1?0.0:1.0),'Misgraded response '.$i);
    }
    return $compiled;
}

$item=['type'=>'essay','worksheetImport'=>true,'points'=>7,'sourceWarning'=>'Inspect the crop.',
    'prompt'=>"Convert all listed values.\n| Given measurement | Metric units |\n".
        "| 1. | 3.71 kg | ___ g | [blank] Dg | ___ mg |\n| 2. | 8.43 dm | ___ m | ___ mm | ___ hm |",
    'referenceKey'=>"Using D for deca (10)\n1) 3,710 g; 371 Dg; 3,710,000 mg\n2) 0.843 m; 843 mm; 0.00843 hm",
    'answerSeal'=>'stale','answerCheck'=>'blind','verified'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
metricCheck(stemStudioPromptTable($item['prompt'])===null,'Generic table recognition was broadened');
$compiled=metricTestEngine($item,6);
metricCheck(str_contains(metricRecover($item)['sourceWarning'],'Inspect the crop.'),'Dropped an existing warning');
$_POST=['qn1003'=>'0.84','qn1004'=>'843.0','qn1005'=>'0.008431'];
$raw=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'];
$_POST=[];
metricCheck((float)$raw[3]===0.0 && (float)$raw[4]===1.0 && (float)$raw[5]===0.0,'Exact conversions must not accept a rounded near miss');
$volume=['type'=>'essay','worksheetImport'=>true,'points'=>4,
    'prompt'=>"Convert each capacity.\nMeasurements | Metric units\n1 | 4,560 uL | ___ mL | ___ cL | ___ L\n2 | 0.078 hL | ___ L | ___ dL | ___ kL",
    'referenceKey'=>"1. 4.560 mL; 0.456 cL; 0.00456 L\n2. 7.800 L; 78 dL; 0.0078 kL"];
metricTestEngine($volume,6,false);
foreach ([
    ['prompt','___ m |','___ L |'],['prompt','___ mm','___ m'],['prompt','8.43 dm','8.43 Dm'],
    ['prompt','___ hm |','given |'],['prompt','2. |','3. |'],['prompt','Convert','Convert and round'],
    ['referenceKey','371 Dg','371 dg'],['referenceKey','3,710 g','3,70 g'],['referenceKey','0.843 m','0.8431 m'],
    ['referenceKey','0.843 m; 843 mm','843 mm; 0.843 m'],['referenceKey','2)','1)'],
    ['referenceKey',"Using D for deca (10)\n",''],['referenceKey','; 0.00843 hm','']
] as $i=>[$field,$from,$to]) {
    $bad=$item;
    $bad[$field]=str_replace($from,$to,$bad[$field]);
    $held=metricRecover($bad);
    metricCheck($held['type']==='essay' && $held['referenceKey']===$bad['referenceKey'] &&
        $held['prompt']===$bad['prompt'] && !$held['verified'] && !isset($held['answerSeal']),'Unsafe chart '.$i);
    metricCheck(metricRecover($held)===$held,'Repeated review warning');
}
foreach (['approved'=>true,'worksheetImport'=>false,'rubric'=>'Show the method','bestOf'=>1,'pin'=>[1],
          'sigfigs'=>3,'tolerance'=>'0.02'] as $key=>$value) {
    $protected=array_replace($item,[$key=>$value]);
    metricCheck(metricRecover($protected)===$protected,'Changed protected input '.$key);
}
if (isset($argv[1])) {
    $real=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR);
    metricTestEngine($real['questions'][2],45);
    echo "Private replay passed for 15 rows and 45 independent numeric responses.\n";
}
echo "Metric conversion recovery, review gate, rendering and scoring passed.\n";
