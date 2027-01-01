<?php
// Compile a teacher's private triangle and use the real offline learner engine.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuretriangle');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$checks=0;
function triAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function triQuestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function triPublic(array $row,?string $saved=null): array {
    $disp=engineShow($row,7,$saved);
    triAssert(empty($disp['errors']) && !isset($disp['jsparams']['ans']),json_encode($disp['errors']??'Leaked key'));
    return ['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
}

$area=['measure'=>'area','tolerance'=>0,'weight'=>3];
$offset=['measure'=>'offset','tolerance'=>0.1,'weight'=>1];
$item=['type'=>'figuretriangle','points'=>1,'title'=>'Move B','prompt'=>'Construct the requested triangle.',
    'triangle'=>['base'=>10,'offset'=>5,'height'=>7],'solution'=>['offset'=>3,'height'=>4],
    'criteria'=>[$area,$offset],'partial'=>true];
if (in_array('--item',$argv,true)) {
    $input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    echo json_encode(triPublic(triQuestion($input)),JSON_THROW_ON_ERROR);
    exit;
}
$row=triQuestion($item);
if (in_array('--browser',$argv,true)) {
    $out=[];
    foreach (['fresh'=>null,'saved'=>'-2.5,4.25','zero'=>'0,0','invalid'=>'21,4'] as $name=>$saved) {
        $out[$name]=triPublic($row,$saved);
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

function triReject(array $overrides): void {
    global $item;
    try { triQuestion($overrides+$item); }
    catch (InvalidArgumentException $e) { triAssert(true,''); return; }
    throw new RuntimeException('Malformed triangle accepted: '.var_export($overrides,true));
}

// The only varying values in student markup should be the widget ID, public
// geometry, visibility and the learner's own input. Test the real math filter.
function triPayload(array $row,?string $saved,string $expected,array $public): string {
    $disp=engineShow($row,7,$saved);
    $html=engineFiltered($disp);
    $scripts=engineScripts($disp);
    triAssert(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($scripts)===1 &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Invalid learner payload');
    triAssert(preg_match('/id="(figuretriangle_[a-f0-9]+)"/',$html,$id)===1,'Missing triangle');
    $args=json_encode([$id[1],0,$expected,$public],JSON_THROW_ON_ERROR);
    triAssert(str_contains($scripts[0],'window.figuretriangleStart.apply(null,'.$args.');'),'Unexpected public settings');
    triAssert(str_contains($scripts[0],file_get_contents(__DIR__.'/../assessment/libs/figuretriangle.js')),
        'Native math filter changed the widget script');
    return str_replace($id[1],'triangle-id',json_encode($disp,JSON_THROW_ON_ERROR));
}
$alternate=triQuestion(['solution'=>['offset'=>-2.21,'height'=>8.45],
    'criteria'=>[['measure'=>'height','tolerance'=>0.07,'weight'=>99]],'partial'=>false]+$item);
$hidden=triQuestion(['showMeasurements'=>false]+$item);
foreach ([''=>'','-2.5,4.25'=>'-2.5,4.25','0,0'=>'0,0','21,4'=>'','3,4 or 0,0'=>''] as $saved=>$expected) {
    $public=$item['triangle']+['showMeasurements'=>true];
    $input=$saved===''?null:$saved;
    triAssert(triPayload($row,$input,$expected,$public)===triPayload($alternate,$input,$expected,$public),
        'Private grading changes affected public markup or scripts');
    triPayload($hidden,$input,$expected,$item['triangle']+['showMeasurements'=>false]);
}
$strict=triQuestion(['partial'=>false]+$item);
$everything=triQuestion(['criteria'=>[['measure'=>'area','tolerance'=>10000,'weight'=>1]]]+$item);
$cases=['3,4'=>1,'(3, 4)'=>1,' ( 3,4 ) '=>1,'(−3, 4)'=>.75,'−.5,4'=>.75,'3,.5'=>.25,
    '+3,+4'=>1,' 03.00 , 04.0 '=>1,'2.90,4'=>1,'3.10,4'=>1,'2.89,4'=>.75,
    '3.11,4'=>.75,'3,3.99'=>.25,'3,4.01'=>.25,'3,0'=>.25,'-10,4'=>.75,'20,4'=>.75,
    '-10.01,4'=>0,'20.01,4'=>0,'3,20.01'=>0,'3,-0.01'=>0,'0,0'=>0,'-5.25,0.25'=>0];
$bad=['','0','3,','3,4,5',',4','3,4.000','3.000,4','3.,4','3,4.','3.0e0,4','3,4x','3,4 or 0,0',
    '3;4','wrong',' WRONG ','incorrect','NaN,4','3,Infinity','3,4%','3/1,4','3,4<foo>','3,4+0','3,-4',
    '(3,4','3,4)','((3,4))','(3),(4)','(3,4) 1','−.001,4','3,−.1','.,4',
    '3,-0','3,4$','3,4'."\0",'٣,٤','0003,4','20.01,4','-10.01,4','3,20.01'];
foreach (engineSeeds(3) as $seed) {
    foreach ($cases as $answer=>$expected) {
        triAssert(abs(engineScore($row,$seed,$answer)-$expected)<1e-9,'Unexpected weighted credit for '.$answer);
        triAssert(engineScore($strict,$seed,$answer)==($expected===1?1:0),'All-or-nothing failed for '.$answer);
        triAssert(engineScore($hidden,$seed,$answer)==$expected,'Hiding measurements changed a grade');
    }
    foreach ($bad as $answer) triAssert(engineScore($everything,$seed,$answer)==0,'Malformed reply earned credit: '.$answer);
    foreach (['-10,20','20,20','-10,0','0,0'] as $answer)
        triAssert(engineScore($everything,$seed,$answer)==1,'Valid extreme point rejected');
    $revealed=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??'';
    triAssert(str_contains($revealed,'(3, 4)') && str_contains($revealed,'example'),'Missing released example');
}

$perimeter=['measure'=>'perimeter','weight'=>1,'tolerance'=>0];
$height=['measure'=>'height','weight'=>1,'tolerance'=>0];
$iso=['triangle'=>['base'=>6,'offset'=>-1.5,'height'=>3.5],'criteria'=>[$perimeter]]+$item;
$equal=triQuestion($iso);
$close=triQuestion(['criteria'=>[['tolerance'=>0.01]+$perimeter]]+$iso);
// 3–4–5 sides give perimeter 16. Near the apex, round each perimeter to two places.
triAssert(engineScore($equal,7,'3.19,4')==1 && engineScore($equal,7,'3.2,4')==0 &&
    engineScore($close,7,'3.2,4')==1 && engineScore($close,7,'3,4.01')==0,'Perimeter rounding');
$rounded=triQuestion(['triangle'=>['base'=>3,'offset'=>1,'height'=>1.23],
    'solution'=>['offset'=>1,'height'=>1.01],'criteria'=>[['tolerance'=>0.01]+$area]]+$item);
triAssert(engineScore($rounded,7,'0,1.02')==1 && engineScore($rounded,7,'0,1')==0,
    'Compare independently rounded areas, including a half-cent boundary');
$zero=triQuestion(['solution'=>['offset'=>0,'height'=>0],'criteria'=>[$height]]+$item);
triAssert(engineScore($zero,7,'-9,0')==1 && engineScore($zero,7,'0,0')==1 &&
    engineScore($zero,7,'0,0.01')==0 && engineScore($zero,7,'')==0,'A flat triangle differs from no answer');
$all=['solution'=>['offset'=>-2.5,'height'=>4.25],
    'criteria'=>[$area,$height,['weight'=>100]+$offset,$perimeter]]+$item;
$allRow=triQuestion($all);
triAssert(engineScore($allRow,7,'-2.5,4.25')==1 && engineScore($allRow,7,'12.5,4.25')==5/105,
    'Reflection matches perimeter, height and area but not offset');
$largest=['triangle'=>['base'=>100,'offset'=>-100,'height'=>0],'solution'=>['offset'=>200,'height'=>200]]+$item;
triAssert(engineScore(triQuestion($largest),7,'200,200')==1,'Maximum supported coordinates');
foreach ([$item,$all,$largest,['showMeasurements'=>false]+$iso] as $source) {
    $draft=stemStudioNormalizeDraft(['questions'=>[$source]]);
    triAssert($draft['questions'][0]===$source,'Lost triangle settings on reload');
    $compiled=stemStudioCompileQuestion($source,true);
    triAssert(stemStudioCheckScoring($DBH,$source,$compiled)===1,'Full and empty self-checks');
    $preview=stemStudioCheckDraft($DBH,$draft,true)[0];
    triAssert(($preview['scoredParts']??null)===1,'Preview failed: '.($preview['error']??''));
}
foreach (['triangle','solution','partial','criteria'] as $field) {
    $missing=$item;
    unset($missing[$field]);
    try { triQuestion($missing); throw new RuntimeException('Missing '.$field.' accepted'); }
    catch (InvalidArgumentException $e) { triAssert(true,''); }
}
foreach ([null,false,0,101,'10',2.5,[]] as $value) triReject(['triangle'=>['base'=>$value]+$item['triangle']]);
foreach (['triangle','solution'] as $field) {
    foreach ([null,'',false,[],['offset'=>0],$item[$field]+['extra'=>0]] as $badPoint) triReject([$field=>$badPoint]);
    foreach ([['height'=>20.01],['height'=>-0.01],['offset'=>-10.01],['offset'=>20.01],
        ['height'=>0.005],['offset'=>'3'],['offset'=>true],['height'=>INF],['offset'=>NAN]] as $badPoint)
        triReject([$field=>$badPoint+$item[$field]]);
}
foreach ([null,0,1,[], 'false'] as $flag) {
    triReject(['partial'=>$flag]);
    triReject(['showMeasurements'=>$flag]);
}
foreach ([null,[],[$area,$area],['a'=>$area],[$area,42],[$area,[]],array_fill(0,5,$offset)] as $list)
    triReject(['criteria'=>$list]);
foreach ([['measure'=>'angle'],['measure'=>[]],['measure'=>'Area'],['weight'=>0],['weight'=>101],
    ['weight'=>'3'],['weight'=>false],['weight'=>1.1],['tolerance'=>-0.01],['tolerance'=>10000.01],
    ['tolerance'=>0.001],['tolerance'=>false],['tolerance'=>'0'],['extra'=>true]] as $badRule)
    triReject(['criteria'=>[$badRule+$area]]);
foreach ([['prompt'=>' '],['worksheetImport'=>true],['diagram'=>['id'=>'circle']],['pin'=>true],
    ['figure'=>'circle'],['variants'=>'a,1'],['bestOf'=>1]] as $badItem) triReject($badItem);
triAssert(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,500));
echo "$checks triangle grading, privacy and compiler checks passed\n";
