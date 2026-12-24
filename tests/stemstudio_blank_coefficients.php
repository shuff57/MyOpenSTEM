<?php
// An imported balancing equation counts an empty box whose coefficient is 1.
// The student player never sends an empty box for scoring, so this goes
// through the real local V2 endpoints and posts exactly what the player does.
if (PHP_SAPI!=='cli') exit(2);

// The two shapes an import produces: slots printed in the prompt, and one
// labelled field per formula.
function blankSlots(string $equation,array $keys): array {
    $parts=[];
    foreach ($keys as $i=>$key)
        $parts[]=['type'=>'number','points'=>1,'prompt'=>'Blank '.($i+1).' [blank]','number'=>$key,'tolerance'=>'0'];
    return ['type'=>'multipart','points'=>count($keys),'worksheetImport'=>true,'approved'=>true,
        'prompt'=>"Balancing practice\nBalance the following chemical equations.\n".$equation,'parts'=>$parts];
}
function blankLabelled(string $equation,array $fields): array {
    $parts=[];
    foreach ($fields as [$formula,$key])
        $parts[]=['type'=>'number','points'=>1,'coefficientFor'=>$formula,'prompt'=>'Coefficient of '.$formula,
            'number'=>$key,'tolerance'=>'0'];
    return ['type'=>'multipart','points'=>count($fields),'worksheetImport'=>true,'approved'=>true,
        'prompt'=>'Balance the equations below: '.$equation,'parts'=>$parts];
}
$ammonia=blankSlots('[1] N₂ + [2] H₂ → [3] NH₃',['1','3','2']);
$bromide=blankSlots('[1] Al(OH)₃ + [2] HBr → [3] AlBr₃ + [4] H₂O',['1','3','1','3']);
$salt=blankSlots('[1] NaOH + [2] HCl → [3] NaCl + [4] H₂O',['1','1','1','1']);
$hydroxide=blankLabelled('___ Mg(OH)₂ + ___ HCl → ___ MgCl₂ + ___ H₂O',
    [['Mg(OH)₂','1'],['HCl','2'],['MgCl₂','1'],['H₂O','2']]);
$authored=$ammonia;
unset($authored['worksheetImport']);
// The server normalizes these fields on save.
define('GRADEBOOK_FIXTURE_ITEMS',array_map(static fn($q)=>$q+['answerVerified'=>false,'verified'=>false,'verification'=>''],
    [$ammonia,$bromide,$salt,$hydroxide,$authored]));
require __DIR__.'/stemstudio_gradebook.php';

$DBH->exec('UPDATE imas_questions SET attempts=3');

// One submission. The player posts every box, and names for scoring only the
// boxes that hold something.
function blankSubmit(int $uid,int $qn,array $boxes,array $tries): array {
    $post=$sent=[];
    foreach ($boxes as $i=>$value) {
        $post['qn'.(1000*($qn+1)+$i)]=$value;
        if (trim($value)!=='') $sent[]=$i;
    }
    $time=(time()-2)*1000;
    $response=gradebookRequest('scorequestion',$uid,$uid,$post+[
        'toscoreqn'=>json_encode([(string)$qn=>$sent]),
        'verification'=>json_encode([(string)$qn=>['regen'=>0,'tries'=>$tries]]),
        'timeactive'=>'1000','lastloaded'=>(string)$time]);
    gradebookCheck(empty($response['error']) && empty($response['scoreerrors']),'Submission failed for question '.$qn);
    return $response;
}
function blankShares(int $uid,int $qn): array {
    $review=gradebookRequest('gbloadquestionver',80,$uid,[],$qn);
    return array_map('floatval',array_column($review['parts'],'score'));
}
function blankExpect(int $uid,int $qn,array $expected,string $why): void {
    $shares=blankShares($uid,$qn);
    gradebookCheck($shares===array_map('floatval',$expected),$why.': '.json_encode($shares));
}

gradebookRequest('startassess',200,200);
// The blank coefficient of 1 is left empty and the rest is right.
blankSubmit(200,0,['','3','2'],[0,0,0]);
blankExpect(200,0,[1,1,1],'An empty 1 beside a finished equation');
// Two empty 1s in one equation.
blankSubmit(200,1,['','3','','3'],[0,0,0,0]);
blankExpect(200,1,[1,1,1,1],'Two empty 1s');
// Every coefficient is 1. One written box starts the equation.
blankSubmit(200,2,['1','','',''],[0,0,0,0]);
blankExpect(200,2,[1,1,1,1],'An equation of 1s with one written');
// The labelled shape, with the boxes the other way round.
blankSubmit(200,3,['','2','','2'],[0,0,0,0]);
blankExpect(200,3,[1,1,1,1],'Labelled coefficients');
// A hand-authored question keeps its own rule.
blankSubmit(200,4,['','3','2'],[0,0,0]);
blankExpect(200,4,[0,1,1],'Hand-authored blanks');

gradebookRequest('startassess',201,201);
// Wholly blank: nothing is sent, so nothing can be earned, 1s included.
foreach ([0=>3,1=>4,2=>4,3=>4] as $qn=>$count) {
    blankSubmit(201,$qn,array_fill(0,$count,''),array_fill(0,$count,0));
    gradebookCheck(array_sum(blankShares(201,$qn))==0,'Wholly blank equation '.$qn);
}
// An unfinished equation, a zero and an empty box that is not 1.
blankSubmit(201,0,['','3',''],[0,0,0]);
blankExpect(201,0,[0,1,0],'An empty 1 in an unfinished equation');
blankSubmit(201,1,['0','3','','3'],[0,0,0,0]);
blankExpect(201,1,[0,1,1,1],'A written zero is not an empty box');
blankSubmit(201,3,['1','','1','2'],[0,0,0,0]);
blankExpect(201,3,[1,0,1,1],'An empty box whose coefficient is 2');
// Finishing the equation later earns the 1 then, and a right box that was
// already counted does not spend another try.
blankSubmit(201,0,['','3','2'],[0,1,0]);
blankExpect(201,0,[1,1,1],'A 1 completed by a later submission');
$read=$DBH->prepare('SELECT scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
$tries=static function () use ($read,$aid): int {
    $read->execute([$aid,201]);
    $data=json_decode(gzuncompress($read->fetchColumn()),true,64,JSON_THROW_ON_ERROR);
    // An open cursor would keep SQLite locked against the next request.
    $read->closeCursor();
    return count($data['assess_versions'][0]['questions'][0]['question_versions'][0]['tries'][0]);
};
gradebookCheck($tries()===1,'Unexpected tries for the empty box');
blankSubmit(201,0,['','3','2'],[1,2,1]);
gradebookCheck($tries()===1,'A counted empty box spent another try');

// Saved but not submitted work is scored at hand-in by the same rule.
$DBH->exec('DELETE FROM imas_assessment_records');
gradebookRequest('startassess',200,200);
$time=(time()-2)*1000;
$save=gradebookRequest('autosave',200,200,['qn1000'=>'','qn1001'=>'3','qn1002'=>'2','qn2000'=>'','qn2001'=>'',
    'qn2002'=>'','qn2003'=>'','autosave-tosaveqn'=>'[[1,2],[]]',
    'autosave-verification'=>json_encode([['regen'=>0,'tries'=>[0,0,0]],['regen'=>0,'tries'=>[0,0,0,0]]]),
    'autosave-timeactive'=>'[1000,1000]','autosave-lastloaded'=>json_encode([$time,$time])]);
gradebookCheck(($save['autosave']??null)==='done','Autosave failed');
gradebookRequest('endassess',200,200);
blankExpect(200,0,[1,1,1],'Saved work handed in');
gradebookCheck(array_sum(blankShares(200,1))==0,'An untouched equation earned credit at hand-in');
echo "$checks empty coefficient submission checks passed\n";
