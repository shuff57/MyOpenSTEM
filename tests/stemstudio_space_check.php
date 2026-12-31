<?php
require __DIR__.'/../includes/stemstudioconversion.php';
if (!function_exists('_')) { function _($s) { return $s; } }
function check($ok,$what) { if (!$ok) { echo "FAIL $what\n"; exit(1); } }
$equation=['type'=>'chemeqn','prompt'=>'Balance.','equation'=>'2H2 + O2 -> 2H2O'];
check(stemStudioSpaceBox($equation)===['asks'=>'Balance.','answer'=>$equation['equation']],'native equation reported empty');
check(stemStudioSpaceBox(['type'=>'essay']+$equation)['answer']==='','equation supplied for an unrelated field');
check(stemStudioSpaceBox(['type'=>'numfunc','expression'=>'-7/4'])['answer']==='-7/4','fraction reported empty');
$card=['worksheetImport'=>true,'sourcePage'=>1,'title'=>'Page 1 · 1','prompt'=>'Cross Tt x Tt.','points'=>1,'type'=>'essay',
    'referenceKey'=>'TT, Tt, Tt, tt','verified'=>true,'answerVerified'=>true,'answerSeal'=>'x'];
$spaces=[];
foreach (['top left'=>'TT','top right'=>'Tt','bottom left'=>'Tt','bottom right'=>'tt'] as $at=>$key)
    $spaces[]=['prompt'=>"Square, $at box: ___",'answer'=>$key];
$draft=['questions'=>[$card]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>$spaces]]]);
$q=$draft['questions'][0];
check($q['type']==='multipart' && count($q['parts'])===4,'one box per space');
check($q['parts'][3]['referenceKey']==='tt','key per space');
check(!$q['verified'] && !isset($q['answerSeal']) && str_contains($q['sourceWarning'],'second time'),'held for review');
$notice=_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.');
$old=['sourceWarning'=>$notice.' Check the image.','prompt'=>'Cross ___']+$card;
$repaired=stemStudioSpaceRepair($old,['prompt'=>'Complete the square.','spaces'=>$spaces])[0];
check($repaired['sourceWarning']==='Check the image. '.stemStudioSpaceNotice() && !$repaired['verified'] &&
    !isset($repaired['answerSeal']),'retire only the obsolete warning after a complete repair');
$still=stemStudioSpaceRepair($old,['prompt'=>'Cross ___','spaces'=>$spaces])[0];
check(str_contains($still['sourceWarning'],$notice) && !$still['verified'],'prompt still has an open blank');

$two=['type'=>'multipart','parts'=>[['type'=>'essay','prompt'=>'a ___','points'=>.5,'referenceKey'=>'1'],
    ['type'=>'essay','prompt'=>'b ___','points'=>.5]]]+$card;
unset($two['referenceKey']);
$typed=$two;
$typed['parts']=[
    ['type'=>'string','prompt'=>'Choose the matching letter ___','points'=>.5,'blankanswer'=>'B'],
    ['type'=>'number','prompt'=>'Temperature ___','points'=>.5,'number'=>'-2']
];
check(array_column(stemStudioSpaceInputs([$typed],1)[0]['boxes'],'answer')===['B','-2'],'send native keys');
$lines=['spaces'=>[['prompt'=>'Letter ___','answer'=>'b'],['prompt'=>'Value ___','answer'=>'−2.0']]];
check(stemStudioSpaceRepair($typed,$lines)===null,'same native keys must not trigger a rewrite');
$lines['spaces'][0]['answer']='C';
$lines['spaces'][1]['answer']='2';
$held=stemStudioSpaceRepair($typed,$lines)[0];
check(!$held['verified'] && $held['parts']===$typed['parts'] && !isset($held['answerSeal']) &&
    substr_count($held['sourceWarning'],'two ways')===2,'hold both disagreements without adding essay keys');
check(stemStudioSpaceDiffers('−2 N','2 N') && !stemStudioSpaceDiffers('x = -2 N','−2 N'),'signed measurement');
$draft=['questions'=>[$two]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>[['prompt'=>'a ___','answer'=>'9'],['prompt'=>'b ___','answer'=>'2']]]]]);
check(array_column($draft['questions'][0]['parts'],'referenceKey')===['1','2'],'fills only the empty key');
$before=$draft;
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>[['prompt'=>'a ___','answer'=>'7']]]]]);
check($draft===$before,'never removes a box');
stemStudioApplySpaces($draft,2,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>$spaces]]]);
check($draft===$before,'another page cannot rewrite it');
$approved=['questions'=>[['approved'=>true]+$card]]; $before=$approved;
stemStudioApplySpaces($approved,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>$spaces]]]);
check($approved===$before,'approved cards stay');

$many=[];
for ($i=1;$i<=15;$i++) $many[]=['prompt'=>"Row $i: ___",'answer'=>"$i"];
$draft=['questions'=>[$card]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>-1,'prompt'=>'Label each.','spaces'=>$many]]]);
check(count($draft['questions'])===3 && count($draft['questions'][1]['parts'])===12 && count($draft['questions'][2]['parts'])===3,'long set becomes cards');
$volts=['type'=>'essay','prompt'=>'V1 ___','referenceKey'=>'30 V (V = 3 A x 10)','sourcePage'=>1,'worksheetImport'=>true,'points'=>1];
$draft=['questions'=>[$volts]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>[['prompt'=>'V1 ___','answer'=>'12 V']]]]]);
check($draft['questions'][0]['referenceKey']==='12 V' && str_contains($draft['questions'][0]['sourceWarning'],'two ways'),'unchecked answer takes the page reading');
$draft=['questions'=>[['answerVerified'=>true]+$volts]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>[['prompt'=>'V1 ___','answer'=>'12 V']]]]]);
check(str_starts_with($draft['questions'][0]['referenceKey'],'30 V') && !$draft['questions'][0]['answerVerified'],'checked answer is kept but held');
$tf=['type'=>'choices','prompt'=>'Speed is a vector.','correct'=>'False','wrong1'=>'True','sourcePage'=>1,'worksheetImport'=>true,'points'=>1];
$draft=['questions'=>[$tf]];
stemStudioApplySpaces($draft,1,['cards'=>[['index'=>0,'prompt'=>'','spaces'=>[['prompt'=>'x','answer'=>'T']]]]]);
check($draft['questions'][0]['correct']==='True','true or false swaps');
check(!stemStudioSpaceDiffers('9.90 m/s','9.9') && !stemStudioSpaceDiffers('it adds up','adds up to'),'rewording is not a difference');
check(stemStudioSpaceDiffers('3 A (series circuit, so I_2 = I_T)','2 A'),'a subscript is not the answer');
check(stemStudioSpaceDiffers('R_T = R1 + R2 = 10 + 20 = 30 ohm. Assumed.','10'),'an operand is not the answer');
check(!stemStudioSpaceDiffers('V1 = (3 A)(10) = 30 V','30 V'),'same result');
$draft=['questions'=>[['worksheetImport'=>true,'type'=>'essay','prompt'=>'1 [blank]','diagram'=>['id'=>1],'answerVerified'=>true,'verified'=>true]]];
stemStudioHoldPointerNames($draft);
check(!$draft['questions'][0]['verified'],'a pointer name waits for the teacher');
$bank=$two;
$bank['parts'][1]['referenceKey']='Cytoplasm (this term is not listed in the word bank).';
$clean=['referenceKey'=>'Use a term in the word bank.']+$card;
$draft=['questions'=>[$bank,$clean,['approved'=>true]+$bank,['worksheetImport'=>false]+$bank]];
$before=$draft;
stemStudioCheckSpaces($draft,[]);
$held=$draft['questions'][0];
check(!$held['verified'] && !$held['answerVerified'] && !isset($held['answerSeal']),'word bank conflict needs review');
check($held['parts']===$bank['parts'] && str_contains($held['sourceWarning'],'word bank'),'preserve the explanation for review');
check(array_slice($before['questions'],1)===array_slice($draft['questions'],1),'clean, approved and authored cards unchanged');
echo "ok\n";
