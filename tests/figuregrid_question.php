<?php
// Native authoring, student rendering and scoring, including the AsciiMath filter.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$checks=0;
function gridAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function gridQuestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function gridPublic(array $row,?string $saved=null): array {
    $disp=engineShow($row,7,$saved);
    gridAssert(empty($disp['errors']) && !isset($disp['jsparams']['ans']),json_encode($disp['errors']??'Leaked answer'));
    return ['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
}

$area=['measure'=>'area','tolerance'=>0,'weight'=>3];
$perimeter=['measure'=>'perimeter','tolerance'=>0,'weight'=>1];
$item=['type'=>'figuregrid','points'=>4,'title'=>'Adjust the outline','prompt'=>'Move sides to meet the two measurements.',
    'grid'=>[3,7,8,13,13,3],'solution'=>[3,8,8,13,13,3],'showMeasurements'=>true,
    'criteria'=>[$area,$perimeter],'partial'=>true];
if (in_array('--item',$argv,true)) {
    $input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    echo json_encode(gridPublic(gridQuestion($input)),JSON_THROW_ON_ERROR);
    exit;
}
$row=gridQuestion($item);
$hidden=gridQuestion(['showMeasurements'=>false]+$item);
$stairs=[0,2,2,4,4,6,6,8,8,10,10,12,12,14,14,0];
$long=['grid'=>$stairs,'solution'=>$stairs]+$item;
if (in_array('--browser',$argv,true)) {
    $out=['hidden'=>gridPublic($hidden),'long'=>gridPublic(gridQuestion($long))];
    foreach (['fresh'=>null,'saved'=>'3,8,8,13,13,3','invalid'=>'3,7,8,7,13,3','other'=>'0,9,7,12,8,0'] as $name=>$saved)
        $out[$name]=gridPublic($row,$saved);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

function gridPayload(array $row,?string $saved,array $start,bool $show): string {
    $disp=engineShow($row,7,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    gridAssert(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($js)===1 &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Invalid learner payload');
    gridAssert(preg_match('/id="(figuregrid_[a-f0-9]+)"/',$html,$id)===1,'Missing grid');
    $args=json_encode([$id[1],0,$start,$show],JSON_THROW_ON_ERROR);
    gridAssert(str_contains($js[0],'window.figuregridStart.apply(null,'.$args.');'),'Unexpected public settings');
    gridAssert(str_contains($js[0],file_get_contents(__DIR__.'/../assessment/libs/figuregrid.js')),
        'Native filter changed grid script');
    return str_replace($id[1],'grid-id',json_encode($disp,JSON_THROW_ON_ERROR));
}

$alternate=gridQuestion(['solution'=>[0,10,8,16,16,0],
    'criteria'=>[['measure'=>'perimeter','tolerance'=>20,'weight'=>99]],'partial'=>false]+$item);
foreach ([null,'3,8,8,13,13,3','3,7,8,13,13,3','3,8,8,8,13,3','wrong'] as $saved) {
    gridAssert(gridPayload($row,$saved,$item['grid'],true)===gridPayload($alternate,$saved,$item['grid'],true),
        'Private solution or grading criteria changed student content');
    gridPayload($hidden,$saved,$item['grid'],false);
}

// The target is a 10 by 10 square with a 5 by 5 corner removed.
// Distinct outlines can earn full credit. Order, turns and topology must stay valid.
$strict=gridQuestion(['partial'=>false]+$item);
$cases=['3,8,8,13,13,3'=>1,' 3, 8 ,8,13, 13,3 '=>1,'0,9,7,12,8,0'=>1,'0,5,5,10,10,0'=>1,
    '3,7,8,13,13,3'=>.25,'0,6,7,11,10,0'=>.75,'0,6,6,11,10,0'=>0,
    '3,8,8,3,13,13'=>0,'0,10,10,0'=>0,'3,7,8,7,13,3'=>0,'3,8,8,13,17,3'=>0];
$bad=['','wrong',' WRONG ','incorrect','wrong or wrong','3,8,8,13,13,3 or 1','(3,8,8,13,13,3)',
    '3,8,8,13,13','3,8,8,13,13,3,','3,,8,8,13,13,3','03,8,8,13,13,3','3.0,8,8,13,13,3',
    '3,8,8,13,13,+3','3,8,8,13,13,-3','3,8,8,13,13,3e0','3,8,8,13,13,3%','3,8,8,13,13,3'."\0",
    '3,8,8,13,13,3+0','3,8,8,13,13,3/1','3,8,8,13,13,3<foo>','3,8,8,13,13,3'.str_repeat(' ',129)];
foreach (engineSeeds(3) as $seed) {
    foreach ($cases as $answer=>$expected) {
        gridAssert(engineScore($row,$seed,$answer)==$expected,'Unexpected weighted score for '.$answer);
        gridAssert(engineScore($strict,$seed,$answer)==($expected===1?1:0),'All or nothing for '.$answer);
        gridAssert(engineScore($hidden,$seed,$answer)==$expected,'Measurement visibility changed a score');
    }
    foreach ($bad as $answer) gridAssert(engineScore($row,$seed,$answer)==0,'Malformed answer earned credit: '.json_encode($answer));
    $released=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??'';
    gridAssert(str_contains($released,'example') && str_contains($released,'3, 8, 8, 13, 13, 3'),'Missing released example');
}
$tol=['criteria'=>[['tolerance'=>5,'weight'=>100]+$area,['tolerance'=>2]+$perimeter]]+$item;
$near=gridQuestion($tol);
gridAssert(AssessUtils::isGradedFigure($near) && !AssessUtils::isCompleteScore(.99,AssessUtils::isGradedFigure($near)),
    'A near miss must not count as full credit');
foreach (['3,7,8,13,13,3'=>1,'3,6,8,13,13,3'=>1/101,'0,6,7,11,10,0'=>1,
    '0,6,7,12,10,0'=>100/101] as $answer=>$score)
    gridAssert(engineScore($near,7,$answer)==$score,'Tolerance or credit rounding for '.$answer);
$rectangle=['grid'=>[3,7,8,3],'solution'=>[0,16,16,0],'criteria'=>[$area]]+$item;
foreach ([$item,$tol,$rectangle,$long,['showMeasurements'=>false]+$item] as $source) {
    $draft=stemStudioNormalizeDraft(['questions'=>[$source]]);
    gridAssert($draft['questions'][0]===$source,'Lost grid settings on reload');
    $compiled=stemStudioCompileQuestion($source,true);
    gridAssert(stemStudioCheckScoring($DBH,$source,$compiled)===1,'Full and empty self-checks');
    $preview=stemStudioCheckDraft($DBH,$draft,true)[0];
    gridAssert(($preview['scoredParts']??null)===1,'Preview failed: '.($preview['error']??''));
}

function rejectGrid(array $source): void {
    try { gridQuestion($source); }
    catch (InvalidArgumentException $e) { gridAssert(true,''); return; }
    throw new RuntimeException('Malformed grid accepted: '.var_export($source,true));
}
foreach (['grid','solution','partial','criteria','showMeasurements'] as $field) {
    $missing=$item;
    unset($missing[$field]);
    rejectGrid($missing);
}
foreach (['grid','solution'] as $field) {
    foreach ([null,[],false,'3,7,8,13,13,3',[3,7,8],[3,7,8,13,13],[3,7,8,13,13,3,4,5],
        [3,7,8,7,13,3],[3,7,8,13,13,7],[3,7,8,13,13,8],[3,8,8,3,13,13],array_merge($stairs,[15,0]),
        [3,7,8,13,13,3,'extra'=>3]] as $outline) rejectGrid([$field=>$outline]+$item);
    foreach (['3',-1,17,3.5,false,null,[]] as $value)
        rejectGrid([$field=>[$value,7,8,13,13,3]]+$item);
}
foreach ([null,0,1,[], 'false'] as $flag) {
    rejectGrid(['partial'=>$flag]+$item);
    rejectGrid(['showMeasurements'=>$flag]+$item);
}
foreach ([null,[],[$area,$area],['a'=>$area],[$area,42],[$area,[]],[$area,$perimeter,$area]] as $list)
    rejectGrid(['criteria'=>$list]+$item);
foreach ([['measure'=>'length'],['measure'=>[]],['measure'=>'Area'],['weight'=>0],['weight'=>101],
    ['weight'=>'3'],['weight'=>false],['weight'=>1.1],['tolerance'=>-1],['tolerance'=>21],
    ['tolerance'=>.1],['tolerance'=>false],['tolerance'=>'0'],['extra'=>true]] as $badRule)
    rejectGrid(['criteria'=>[$badRule+$area]]+$item);
foreach ([['prompt'=>' '],['worksheetImport'=>true],['diagram'=>['id'=>'circle']],['pin'=>true],
    ['figure'=>'circle'],['variants'=>'a,1'],['bestOf'=>1]] as $badItem) rejectGrid($badItem+$item);
require_once __DIR__.'/../includes/stemstudiotrial.php';
foreach (['3,7,8,13,13,3'=>0.25,'3,8,8,13,13,3'=>1.0,'0,6,6,11,10,0'=>0.0] as $response=>$expected) {
    $trial=stemStudioTrial($DBH,$item,['qn0'=>$response],true);
    gridAssert($trial['parts'][0]['credit']===$expected,'Unexpected grid trial credit');
}
gridAssert(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,500));
echo "$checks grid grading, privacy and compiler checks passed\n";
