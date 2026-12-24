<?php
// Run with the same PHP CLI as tests/figuremolecule_question.php.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuremolecule');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$count=0;
function directionsAssert(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new RuntimeException($why);
    $count++;
}
function directionsHold(array $item): void {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
    directionsAssert($draft['questions'][0]===$item,'Normalization rewrote an instruction or grading choice.');
    $check=stemStudioCheckDraft($DBH,$draft,true)[0];
    directionsAssert(str_contains($check['error']??'','starter instructions'),'Accepted conflicting instructions.');
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Published stale starter.');
    } catch (InvalidArgumentException $e) {
        directionsAssert(str_contains($e->getMessage(),'starter instructions'),'Unrelated failure.');
    }
}
$rows=json_decode(file_get_contents(__DIR__.'/../assessment/libs/figuremolecule-starters.json'),true,8,JSON_THROW_ON_ERROR);
$starter=array_values(array_filter($rows,fn($q)=>$q['molecule']==='XeF4'))[0];
directionsAssert(stemStudioMoleculeStarterIndex(json_encode($rows))===stemStudioMoleculeStarters(),'Starter registry drift.');
foreach (['','<html>Redirect</html>','[]',str_repeat(' ',65537),json_encode((object)$rows),
    json_encode([$starter,$starter]),json_encode(array_fill(0,65,$starter)),json_encode([null]),
    json_encode([$starter+['points'=>4]]),json_encode([['title'=>[]]+$starter]),
    json_encode([['prompt'=>"Hidden\0text"]+$starter]),json_encode([['molecule'=>'none']+$starter]),
    json_encode([['criteria'=>(object)$starter['criteria']]+$starter]),
    json_encode([['criteria'=>[['check'=>'pair','target'=>45]]]+$starter]),
    json_encode([['criteria'=>[['check'=>'shape','weight'=>1]]]+$starter]),
    json_encode([['criteria'=>[['check'=>'angle'],['check'=>'pair','target'=>180]]]+$starter])] as $bad) {
    try {
        stemStudioMoleculeStarterIndex($bad);
        throw new RuntimeException('Malformed starter registry accepted.');
    } catch (InvalidArgumentException $e) {
        directionsAssert(str_contains($e->getMessage(),'list of molecule instructions'),'Unclear registry error.');
    }
}
$original=$starter+['type'=>'figuremolecule','partial'=>true,'showLonePairs'=>false,'points'=>1];
foreach ([3,2,2,3] as $i=>$weight) $original['criteria'][$i]['weight']=$weight;
$known=stemStudioCompileQuestion($original,true);
directionsAssert(str_contains($known['text'],'180°') && str_contains($known['text'],'XeF₄'),'Valid file changed.');
foreach ([true,false] as $partial) {
    $edited=$original;
    $edited['partial']=$partial;
    $edited['showLonePairs']=!$partial;
    $edited['points']=9998;
    $edited['title']='Custom title';
    $edited['criteria'][0]['weight']=99;
    $edited['criteria']=array_reverse($edited['criteria']);
    $accepted=stemStudioCompileQuestion($edited,true);
    directionsAssert(!empty($accepted['control']),'Changed only grade policy, shares or order.');
    $edited['criteria'][0]['target']=90;
    directionsHold($edited);
    $edited['prompt']=str_replace(' ',"\r\n\u{00A0}",$edited['prompt']);
    directionsHold($edited);
    $edited['prompt']='Discuss the original 180° drawing, then answer for this one.';
    directionsAssert(!empty(stemStudioCompileQuestion($edited,true)['control']),'Overruled custom teacher wording.');
}
foreach (array_keys($starter['criteria']) as $index) {
    $missing=$original;
    array_splice($missing['criteria'],$index,1);
    directionsHold($missing);
}
$models=json_decode(file_get_contents(__DIR__.'/../assessment/libs/figuremolecule.json'),true,8,JSON_THROW_ON_ERROR);
foreach ($models as $model) {
    $edited=$original;
    $edited['molecule']=$model['name'];
    $edited['criteria'][3]=['check'=>'angle','weight'=>3,'tolerance'=>0.5];
    directionsHold($edited);
    foreach (array_unique(array_column($model['pairs'],2)) as $target) {
        if (!figuremoleculepairtarget($model,$target)) continue;
        $edited['criteria'][3]=['check'=>'pair','weight'=>3,'target'=>$target];
        if ($target==180 && $model['name']==='XeF4') continue;
        directionsHold($edited);
        $custom=$edited;
        $custom['prompt']='Use the model. Follow the requested angle.';
        directionsAssert(!empty(stemStudioCompileQuestion($custom,true)['control']),'Blocked a valid custom pair.');
    }
}
// Reconstruct a previously stored question packet, including its old
// conflicting prose. Student attempts use the stored controls, not the new
// draft compiler. Neither the old score nor the saved selection can change.
$old=$original;
$old['prompt']='Select the requested pair.';
$old['criteria'][3]['target']=90;
$compiled=stemStudioCompileQuestion($old,true);
$row=['id'=>1,'qtype'=>$compiled['type'],'control'=>$compiled['control'],'qtext'=>$known['text'],
    'answer'=>'','qcontrol'=>'','solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,
    'license'=>1,'userights'=>0,'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
foreach (['8,5,2,1,2,-'=>.7,'8,5,2,1,3,-'=>1.] as $answer=>$score) {
    $display=engineShow($row,19,$answer);
    directionsAssert(empty($display['errors']) && str_contains($display['html'],$answer),'Lost saved historical pair.');
    directionsAssert(abs(engineScore($row,19,$answer)-$score)<1e-12,'Regraded historical answer.');
}
echo "$count starter, custom rules, publication and historical-packet checks passed.\n";
