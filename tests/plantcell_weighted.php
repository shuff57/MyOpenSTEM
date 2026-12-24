<?php
// Score every possible subset of a four-part plant question, including distractors.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','plantcell');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$weights=['chloroplast'=>3,'wall'=>4,'nucleus'=>2,'membrane'=>1];
$item=['type'=>'plantcell','prompt'=>'Choose the four requested parts.','targets'=>['wall','nucleus','membrane','chloroplast'],
    'partial'=>true,'partWeights'=>$weights,'points'=>10];
$q=stemStudioCompileQuestion($item,true);
if (stemStudioCheckScoring($DBH,$item,$q)!==1) throw new Exception('Scoring check failed');
$row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
    'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
    'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
$parts=[7=>4,3=>2,6=>1,2=>3];
for ($mask=0;$mask<128;++$mask) {
    $selected=[];
    $sum=0;
    for ($n=7;$n>0;--$n) if ($mask & (1<<($n-1))) {
        $selected[]=$n;
        $sum+=$parts[$n]??0;
    }
    $expected=array_diff($selected,array_keys($parts)) ? 0 : $sum/10;
    $actual=engineScore($row,7,implode(',',$selected));
    if (abs($actual-$expected)>.00001) throw new Exception("Selection $mask expected $expected got $actual");
}
foreach ([null,[],['wall'=>1],['other'=>1]+$weights,['wall'=>0]+$weights,['nucleus'=>101]+$weights,
        ['membrane'=>1.5]+$weights,['chloroplast'=>'3']+$weights] as $bad) {
    try {stemStudioCompileQuestion(['partWeights'=>$bad]+$item,true);}
    catch (InvalidArgumentException $e) {continue;}
    throw new Exception('Invalid weights accepted');
}
$disp=engineShow($row,7);
if (preg_match('/plantcellweighted|4,2,1,3|partWeights/',engineFiltered($disp).implode('',engineScripts($disp))))
    throw new Exception('Private weights in student markup');
// Editing just the shares changes the score, never the learner payload.
$updated=$item;
$updated['partWeights']['wall']=14;
$draft=stemStudioNormalizeDraft(['title'=>'Cells','questions'=>[$updated]]);
if ($draft['questions'][0]!==$updated) throw new Exception('Shares changed on save');
$changed=stemStudioCompileQuestion($draft['questions'][0],true);
$revised=['control'=>$changed['control'],'qtext'=>$changed['text']]+$row;
if (abs(engineScore($revised,7,'7')-.7)>1e-8) throw new Exception('Updated shares ignored');
$public=static function($disp) {
    if (!empty($disp['errors']) || isset($disp['jsparams']['ans'])) throw new Exception('Unexpected learner output');
    return preg_replace('/plantcell_[a-f0-9]+/','plantcell_ID',engineFiltered($disp).json_encode($disp['jsparams'],JSON_THROW_ON_ERROR));
};
if ($public($disp)!==$public(engineShow($revised,7))) throw new Exception('Learner output changed with grading shares');
$tie=['chloroplast'=>100,'nucleus'=>100,'wall'=>1,'membrane'=>99,'vacuole'=>100];
$q=stemStudioCompileQuestion(['targets'=>array_keys($tie),'partWeights'=>$tie]+$item,true);
if (engineScore(['control'=>$q['control'],'qtext'=>$q['text']]+$row,7,'2,7,3')!=201/400) throw new Exception('Weighted fraction rounded before multiplication');
foreach ([['partial'=>false],['partial'=>1],['partial'=>null],
          ['targets'=>['wall'],'partWeights'=>['wall'=>1]],['targets'=>['wall','wall'],'partWeights'=>['wall'=>1,'nucleus'=>3]]] as $bad) {
    try {stemStudioCompileQuestion($bad+$item,true);}
    catch (InvalidArgumentException $e) {continue;}
    throw new Exception('Invalid weighted grading mode accepted');
}
echo "Plant weights passed all 128 selections, malformed input and hidden grading checks\n";
