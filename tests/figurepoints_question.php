<?php
// Run the compiled question through the native interpreter, filter and scorer.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$checks=0;
function pointsAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function pointsQuestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function pointsPublic(array $item,?string $saved=null): array {
    $disp=engineShow(pointsQuestion($item),7,$saved);
    $html=engineFiltered($disp);
    $js=engineScripts($disp);
    pointsAssert(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($js)===1 &&
        substr_count($html,'id="qn0"')===1 && !str_contains($html,'<script'),'Invalid learner payload');
    pointsAssert(preg_match('/id="(figurepoints_[a-f0-9]+)"/',$html,$id)===1,'Missing plotting area');
    $args=json_encode([$id[1],0,$item['labels'],$item['min'],$item['max']],JSON_THROW_ON_ERROR);
    pointsAssert(str_contains($js[0],'window.figurepointsStart.apply(null,'.$args.');'),'Unexpected public settings');
    pointsAssert(str_contains($js[0],file_get_contents(__DIR__.'/../assessment/libs/figurepoints.js')),
        'Native filter changed plotting script');
    return ['html'=>$html,'js'=>$js,'payload'=>str_replace($id[1],'plot-id',json_encode($disp,JSON_THROW_ON_ERROR))];
}

$item=['type'=>'figurepoints','points'=>4,'title'=>'Plot two points','prompt'=>'Plot both points from the table.',
    'labels'=>'XZ','min'=>-10,'max'=>10,'targets'=>[[-3,2,3],[4,-5,1]],'scoring'=>'axis'];
$long=['labels'=>'ABCDEFGHIJKL','targets'=>array_fill(0,12,[-10,10,100])]+$item;
$positive=['min'=>0,'max'=>2,'labels'=>'B','targets'=>[[0,2,1]]]+$item;
$states=['fresh'=>null,'saved'=>'-3,2;-','invalid'=>'0,2;11,4','full'=>'-3,2;4,-5'];
if (in_array('--item',$argv,true)) {
    $out=pointsPublic(json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR));
    unset($out['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
if (in_array('--browser',$argv,true)) {
    $out=['positive'=>pointsPublic($positive),'long'=>pointsPublic($long)];
    foreach ($states as $name=>$saved) $out[$name]=pointsPublic($item,$saved);
    foreach ($out as &$case) unset($case['payload']);
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
$other=['scoring'=>'all','targets'=>[[6,9,100],[8,3,40]]]+$item;
foreach ($states as $saved) {
    pointsAssert(pointsPublic($item,$saved)['payload']===pointsPublic($other,$saved)['payload'],
        'Private targets, weights or credit policy changed unreleased student content');
}
$cases=['-3,2;4,-5'=>[1,1,1],'−3, 2; 4, −5'=>[1,1,1],'-3,2;-'=>[0,.75,.75],'-;4,-5'=>[0,.25,.25],
    '-3,2;0,-5'=>[0,.75,.875],'-3,1;4,-5'=>[0,.25,.625],'-3,0;4,0'=>[0,0,.5],
    '4,-5;-3,2'=>[0,0,0],'0,0;0,0'=>[0,0,0],'-;-'=>[0,0,0]];
$bad=['','wrong','WRONG','incorrect','-3,2','-3,2;','-3,2;4,-5;','-3,2;11,-5','-3,2;4,-11',
    '-3,2;4.0,-5','-3,2;04,-5','-3,2;4,-5+0','-3,2;4,','-3,2;4,-5 or 1','(-3,2);(4,-5)',
    "-3,2;4,-5\0",'-3,2;4,-5'.str_repeat(' ',200)];
foreach (['all','point','axis'] as $i=>$mode) {
    $row=pointsQuestion(['scoring'=>$mode]+$item);
    foreach (engineSeeds(3) as $seed) {
        foreach ($cases as $answer=>$scores)
            pointsAssert(engineScore($row,$seed,$answer)==$scores[$i],$mode.' score for '.$answer);
        foreach ($bad as $answer)
            pointsAssert(engineScore($row,$seed,$answer)==0,'Bad submission scored: '.json_encode($answer));
        $key=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??null;
        pointsAssert($key==='X (-3, 2), Z (4, -5)','Missing or incorrect released answer');
    }
}
$extreme=$long;
$extreme['targets'][0][2]=1;
$extremeRow=pointsQuestion($extreme);
$almost=array_fill(0,12,'-10,10');
$almost[0]='-10,9';
$fraction=engineScore($extremeRow,7,implode(';',$almost));
pointsAssert($fraction===2201/2202 && AssessUtils::embeddedScore([$fraction],$extremeRow)===$fraction &&
    !AssessUtils::isCompleteScore($fraction,true),'A single missing axis must allow another attempt: '.$fraction);
$almost=array_fill(0,12,'-');
$almost[0]='-10,9';
pointsAssert(engineScore($extremeRow,7,implode(';',$almost))===1/2202,'Smallest axis credit must survive');
$near=pointsQuestion(['targets'=>[[-3,2,100],[4,-5,1]]]+$item);
$score=engineScore($near,7,'-3,2;4,0');
pointsAssert(AssessUtils::isGradedFigure($near) && $score>.99 && $score<1 &&
    !AssessUtils::isCompleteScore($score,true),'Small missed weights must still permit a retry');
pointsAssert(engineScore(pointsQuestion($long),7,implode(';',array_fill(0,12,'-10,10')))==1,'Coincident points');
pointsAssert(engineScore(pointsQuestion($positive),7,'-1,2')==0,'Negative points on first-quadrant plot');
foreach ([$item,$long,$positive,$other] as $source) {
    $draft=stemStudioNormalizeDraft(['questions'=>[$source]]);
    pointsAssert($draft['questions'][0]===$source,'Lost settings on reload');
    pointsAssert(stemStudioCheckScoring($DBH,$source,stemStudioCompileQuestion($source,true))===1,'Full/empty scoring');
    $preview=stemStudioCheckDraft($DBH,$draft,true)[0];
    pointsAssert(($preview['scoredParts']??null)===1,'Preview failed: '.($preview['error']??''));
}
function rejectPoints(array $source): void {
    try { pointsQuestion($source); }
    catch (InvalidArgumentException $e) { pointsAssert(true,''); return; }
    throw new RuntimeException('Malformed plot accepted: '.json_encode($source));
}
foreach (['labels','targets','scoring','min','max'] as $field) {
    $missing=$item;
    unset($missing[$field]);
    rejectPoints($missing);
}
foreach (['','A','XX','xy','XA ','A1','ABCDEFGHIJKLM',null,[]] as $labels)
    rejectPoints(['labels'=>$labels]+$item);
foreach ([null,'',true,'axes',[]] as $mode) rejectPoints(['scoring'=>$mode]+$item);
foreach ([['min'=>-9],['min'=>'-10'],['max'=>11,'min'=>-11],['min'=>0,'max'=>1],
    ['prompt'=>' '],['worksheetImport'=>true],['diagram'=>['id'=>'circle']],['pin'=>true],
    ['figure'=>'circle'],['variants'=>'a,1'],['bestOf'=>1]] as $badItem) rejectPoints($badItem+$item);
foreach ([null,[],false,'4,-5,1',[4,-5],[4,-5,1,2],[11,-5,1],[4,-11,1],[4.5,-5,1],[4,'-5',1],
    [4,-5,true],[4,-5,0],[4,-5,101],[4,-5,1.5],['x'=>4,'y'=>-5,'weight'=>1]] as $target)
    rejectPoints(['targets'=>[[-3,2,3],$target]]+$item);
pointsAssert(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,500));
echo "$checks point plotting, scoring, privacy and compiler checks passed\n";
