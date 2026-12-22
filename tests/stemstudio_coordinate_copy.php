<?php
// Offline Studio save, review gate, native grading and private teacher trial.
// --cases accepts the exact copies produced by stemstudio_coordinate_copy.mjs.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function copyCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
    ++$GLOBALS['checks'];
}
function deniedCopy(array $item): void {
    try { stemStudioCompileQuestion($item,true); }
    catch (InvalidArgumentException $e) {
        copyCheck($e->getMessage()!=='','No review feedback');
        return;
    }
    throw new RuntimeException('Compiled an unreviewed or malformed plot');
}
function reopenedPlot(array $item): array {
    $draft=json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'][0];
}
$axis=['min'=>-6,'max'=>6,'step'=>1,'divisions'=>1];
$sample=['type'=>'figurepoints','labels'=>'PQ','title'=>'Plot point Q','points'=>4,'scoring'=>'point',
    'worksheetImport'=>true,'approved'=>false,'prompt'=>'Reflect P over the y-axis and plot Q.',
    'sourceWarning'=>'Check the printed grid and fixed point.',
    'graph'=>['x'=>['label'=>'x']+$axis,'y'=>['label'=>'y']+$axis,'connect'=>false,'locks'=>[[-3,2],[null,null]]],
    'targets'=>[[-3,2,1],[3,2,1]]];
$cases=in_array('--cases',$argv,true)?json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR):[$sample];
copyCheck(is_array($cases) && count($cases)>0,'No graph copies to test');
foreach ($cases as $item) {
    $saved=reopenedPlot($item);
    copyCheck($saved['targets']===$item['targets'] && $saved['graph']===$item['graph'] &&
        $saved['prompt']===$item['prompt'] && $saved['points']===$item['points'] &&
        empty($saved['approved']) && empty($saved['verified']) && empty($saved['answerVerified']) &&
        reopenedPlot($saved)===$saved,'A plot or review state changed on reopen');
    deniedCopy($saved);
    $approved=reopenedPlot(['approved'=>true]+$saved);
    $q=stemStudioCompileQuestion($approved,true);
    $preview=stemStudioCheckDraft($DBH,['questions'=>[$approved]],true)[0];
    copyCheck(($preview['scoredParts']??null)===1,'A fixed point must not be a second answer');
    $row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
    $disp=engineShow($row,7);
    $scripts=engineScripts($disp);
    copyCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']) && count($scripts)===1 &&
        preg_match('/\nwindow\.figurepointsStart\.apply\(null,(\[.*\])\);\}\);$/D',$scripts[0],$match)===1,
        'Missing native player');
    $args=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
    copyCheck(array_slice($args,1)===[0,$saved['labels'],null,null,$item['graph']] &&
        $args[5]['connect']===false && $args[5]['locks'][1]===[null,null] &&
        !str_contains(engineFiltered($disp).$scripts[0],$item['sourceWarning']),'A private answer reached the player');
    $pair=static fn($p)=>$p[0].','.$p[1];
    [$fixed,$goal]=array_map($pair,$item['targets']);
    $changed=$row;
    $alternative=$approved;
    $alternative['targets'][1]=$item['targets'][0];
    $changed['control']=stemStudioCompileQuestion($alternative,true)['control'];
    $normalize=static fn($payload)=>preg_replace('/figurepoints_[a-f0-9]+/','player',json_encode($payload,JSON_THROW_ON_ERROR));
    copyCheck($normalize($disp)===$normalize(engineShow($changed,7)),'Hidden target changed the public question');
    foreach (["$fixed;$goal"=>1,"-;$goal"=>1,"$fixed;-"=>0,''=>0,"$fixed;$fixed"=>0,
        "$goal;$fixed"=>0,"$goal;$goal"=>0,"$fixed;$goal;-"=>0] as $input=>$expected) {
        $credit=engineScore($row,7,$input);
        $trial=stemStudioTrial($DBH,$saved,['qn0'=>$input],true)['parts'];
        copyCheck($credit==$expected && count($trial)===1 && $trial[0]['credit']==$expected &&
            $trial[0]['points']===$item['points'] && !$saved['approved'],'Wrong credit, fixed-point share or review state');
    }
}
foreach (['false',null,0,1,[],['target'=>true]] as $invalid) {
    $bad=$sample;
    $bad['graph']['connect']=$invalid;
    deniedCopy(['approved'=>true]+$bad);
}
$bad=$sample;
$bad['graph']['extra']='not public';
deniedCopy(['approved'=>true]+$bad);
$bad=$sample;
$bad['graph']['locks'][0]=[1,2];
deniedCopy(['approved'=>true]+$bad);
echo "$checks fixed-point copy, native scoring and review checks passed\n";
