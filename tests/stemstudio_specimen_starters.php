<?php
// No configured server or course. Check authoring, native trials and stored attempts.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','flower3d');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$count=0;
function starterAssert(bool $ok,string $message): void {
    global $count;
    if (!$ok) throw new RuntimeException($message);
    ++$count;
}
function heldSpecimen(array $item): void {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
    $saved=$draft['questions'][0];
    starterAssert($saved['targets']===$item['targets'] && $saved['prompt']===$item['prompt'],'Autosave rewrote the conflicting key.');
    if (!empty($item['worksheetImport']))
        starterAssert(!$saved['approved'] && !$saved['verified'] && !$saved['answerVerified'],'Conflicting key still approved.');
    $check=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    starterAssert(str_contains($check['error']??'','3D starter prompt'),'No useful preview error.');
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Allowed a question with a conflicting starter prompt.');
    } catch (InvalidArgumentException $e) {
        starterAssert(str_contains($e->getMessage(),'3D starter prompt'),'Wrong compilation error.');
    }
}

$flower='Select the two parts that make up a stamen.';
$cell='Select the structure that contains most of the cell’s DNA and the one that carries out photosynthesis.';
foreach ([
    ['flower3d',$flower,'filament','anther','petal','sepal','4','1','1,2','3,4'],
    ['plantcell',$cell,'chloroplast','nucleus','wall','membrane','2','7','6,7','2,3']
] as [$type,$prompt,$a,$b,$x,$y,$one,$other,$pair,$key]) {
    $starter=['type'=>$type,'title'=>'Teacher title','prompt'=>$prompt,'targets'=>[$a,$b],
        'partial'=>true,'partWeights'=>[$b=>1,$a=>3],'points'=>8];
    $known=stemStudioCompileQuestion($starter,true);
    $trial=stemStudioTrial($DBH,$starter,['qn0'=>$one],true)['parts'][0];
    starterAssert($trial['points']==8 && $trial['credit']===.75,'Wrong share after changing target order.');
    $stale=$starter;
    unset($stale['partWeights']);
    $stale['partial']=false;
    starterAssert(stemStudioTrial($DBH,$stale,['qn0'=>$one],true)['parts'][0]['credit']==0,'Changed exact grading.');
    foreach ([[$a],[$a,$x],[$a,$b,$x],[$x,$y]] as $targets) {
        $stale['targets']=$targets;
        heldSpecimen($stale);
        heldSpecimen(['worksheetImport'=>true,'approved'=>true,
            'prompt'=>"\u{feff}".str_replace(' '," \n\u{00A0}",$prompt)] + $stale);
    }
    heldSpecimen(['prompt'=>$prompt===$flower?$cell:$flower]+$stale);
    $stale['title']=$type==='flower3d'?'Interactive 3D flower':'Interactive 3D plant cell';
    $stale['prompt']=$prompt.' Instead of selecting those structures, find the two alternatives discussed in class.';
    $stale['partial']=true;
    $stale['partWeights']=[$x=>3,$y=>1];
    $custom=stemStudioCompileQuestion($stale,true);
    starterAssert(stemStudioTrial($DBH,$stale,['qn0'=>$other],true)['parts'][0]['credit']===.75,
        'Rejected teacher-authored instructions under an unchanged starter title.');

    // A previously assigned packet can already contain the old prompt and
    // a different key. It must continue to replay and use its original rule.
    $row=['id'=>1,'qtype'=>$custom['type'],'control'=>$custom['control'],'qtext'=>$known['text'],
        'answer'=>'','qcontrol'=>'','solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,
        'license'=>1,'userights'=>0,'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
    foreach ([[$pair,1],[$other,.75],[$key,0]] as [$answer,$credit]) {
        $display=engineShow($row,19,$answer);
        starterAssert(empty($display['errors']) && str_contains($display['html'],'value="'.$answer.'"'),'Lost historical selection.');
        starterAssert(engineScore($row,19,$answer)==$credit,'Regraded historical assignment.');
    }
}
starterAssert(!preg_match('/Warning|Notice|Caught error|Deprecated/',$engineNoise),'Unexpected engine output.');
echo "$count specimen starter, scoring and historical attempt checks passed.\n";
