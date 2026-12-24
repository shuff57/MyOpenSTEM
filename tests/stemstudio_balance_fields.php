<?php
// Synthetic reaction keys and native grading after teacher review.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiobalancefields.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function balanceFieldCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function scoreBalanceFields(array $compiled,array $inputs,array $expected): void {
    global $DBH;
    $_POST=[];
    foreach ($inputs as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    $grade=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    balanceFieldCheck(empty($grade['errors']) && array_map('floatval',$grade['raw'])===$expected,
        'Incorrect score for '.json_encode($inputs));
}

$intro='Balance each chemical equation: ';
$equation='___Fe + ___O₂ → ___Fe₂O₃';
$source=['worksheetImport'=>true,'title'=>'Oxidation','type'=>'essay','points'=>2,
    'prompt'=>$intro.$equation.'  ___ : ___ : ___','referenceKey'=>'4Fe + 3O2 -> 2Fe2O3',
    'sourceWarning'=>'Check diagram.','diagram'=>['id'=>'cell-diagram','alt'=>'Sample image']];
stemStudioRecordCheck($source,'blind');
$source['verified']=$source['answerVerified']=true;
$q=stemStudioRecoverWorksheetFields(['questions'=>[$source]])['questions'][0];
balanceFieldCheck($q['type']==='multipart' && $q['diagram']===$source['diagram'] &&
    $q['prompt']===$source['prompt'] && $q['referenceKey']===$source['referenceKey'] &&
    str_contains($q['sourceWarning'],'Check diagram.'),'Keep printed text, drawing, private reference and warning');
balanceFieldCheck(array_column($q['parts'],'number')===['4','3','2'] &&
    array_column($q['parts'],'points')===[0.67,0.67,0.66] &&
    array_column($q['parts'],'tolerance')===['0','0','0'],'One exact coefficient per formula and conserved total');
balanceFieldCheck(!isset($q['answerCheck']) && !isset($q['answerSeal']) && !isset($q['sourceCheck']) &&
    !$q['verified'] && !$q['answerVerified'] && empty($q['approved']),'Clear old review');
balanceFieldCheck(stemStudioRecoverBalanceFields($q)===$q,'Idempotent conversion');
$saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode(['questions'=>[$q]]),true)));
balanceFieldCheck(!empty(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Require teacher approval');
$q=$saved['questions'][0];
$q['approved']=true;
balanceFieldCheck((stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['scoredParts']??null)===3,'Individually scored');
$compiled=stemStudioCompileQuestion($q,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
balanceFieldCheck(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
    substr_count($student['html'],'cell-diagram.png')===1 && !str_contains($student['html'],'4Fe') &&
    !str_contains($student['html'],'Check diagram.') && str_contains($student['html'],'Fe₂O₃'),
    'Keep keys and warnings out of the student view');
scoreBalanceFields($compiled,['4','3','2'],[1.,1.,1.]);
scoreBalanceFields($compiled,['5','2','1'],[0.,0.,0.]);
scoreBalanceFields($compiled,['','',''],[0.,0.,0.]);
scoreBalanceFields($compiled,['4','3.01','2'],[1.,0.,1.]);
$q['parts'][0]['points']=1;
$q['parts'][1]['points']=$q['parts'][2]['points']=0.5;
$q['parts'][1]['tolerance']='0.1';
$edited=stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0];
balanceFieldCheck($edited['parts']===$q['parts'],'Preserve teacher changes');
scoreBalanceFields(stemStudioCompileQuestion($edited,true),['4','3.01','2'],[1.,1.,1.]);

$group=['prompt'=>$intro.'___ Mg(OH)₂ + ___ HCl -> ___ MgCl₂ + ___ H₂O',
        'referenceKey'=>'1Mg(OH)2 + 2HCl → 1MgCl₂ + 2H₂O']+$source;
$parts=stemStudioRecoverBalanceFields($group)['parts'];
balanceFieldCheck(array_column($parts,'number')===['1','2','1','2'],'Parentheses and explicit ones');
foreach ([
    ['type'=>'string'],['worksheetImport'=>false],['approved'=>true],['points'=>0],['points'=>1.5],
    ['hintNotes'=>'Private'],['qid'=>123],['rubric'=>'Evaluate the method.'],['parts'=>[]],['pin'=>1],
    ['sourceWarning'=>str_repeat('x',500)],['referenceKey'=>''],['referenceKey'=>[]],['prompt'=>[]],
    ['referenceKey'=>'8Fe + 6O2 -> 4Fe2O3'],['referenceKey'=>'4Fe + 3O2 -> 3Fe2O3'],
    ['referenceKey'=>'0Fe + 3O2 -> 2Fe2O3'],['referenceKey'=>'4.0Fe + 3O2 -> 2Fe2O3'],
    ['referenceKey'=>'3O2 + 4Fe -> 2Fe2O3'],['referenceKey'=>'4Fe + 3O2 -> 2O3Fe2'],
    ['referenceKey'=>'4Fe + 3O2 -> 2Fe2O3 or another answer'],
    ['prompt'=>'Do not balance each equation: '.$equation],['prompt'=>'Use fractions. '.$intro.$equation],
    ['prompt'=>$intro.$equation.' ___:___'],['prompt'=>$intro.$equation.' ___:___:___:___'],
    ['prompt'=>$intro.'Fe + ___O₂ → ___Fe₂O₃'],['prompt'=>$intro.'___Fe + ___O₂ → ___Fe₂O₃ + ___Fe'],
    ['prompt'=>$intro.$equation.' Explain.'],['prompt'=>'Show your work. '.$source['prompt']],
    ['prompt'=>$intro.'___H2 + ___O2 -> ___H2O','referenceKey'=>'2H2 + O2 -> 2H2O'],
    ['prompt'=>$intro.'___Xx + ___O2 -> ___XxO2','referenceKey'=>'1Xx + 1O2 -> 1XxO2'],
    ['prompt'=>$intro.'___C + ___O2 -> ___CO + ___CO2','referenceKey'=>'3C + 2O2 -> 2CO + 1CO2'],
    ['prompt'=>$intro.'___C0 + ___O2 -> ___C0O2','referenceKey'=>'1C0 + 1O2 -> 1C0O2'],
    ['prompt'=>$intro.'___H+ + ___Cl- -> ___HCl','referenceKey'=>'1H+ + 1Cl- -> 1HCl']
] as $diff) {
    $bad=$diff+$source;
    balanceFieldCheck(stemStudioRecoverBalanceFields($bad)===$bad,'Unsupported case changed '.json_encode($diff));
}
echo "$checks balancing coefficient checks passed\n";
$printed=['prompt'=>'Balance the equation: 2 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O',
    'worksheetImport'=>true,'type'=>'essay','title'=>'A chemistry task','points'=>2];
$whole='Balance this equation using the smallest positive whole-number coefficients. Fill in all three coefficients.';
$reaction='___ Al + ___ O₂ → ___ Al₂O₃';
foreach ([$whole,'Balance the following equation with integer coefficients:',
    'Balance each equation. Enter the 3 missing coefficients:'] as $line) {
    $item=['prompt'=>$line."\n".$reaction]+$printed;
    stemStudioPlanBalance($item);
    balanceFieldCheck(($item['type']??'')==='multipart' && array_column($item['parts'],'number')===['4','3','2'] &&
        empty($item['verified']) && empty($item['approved']),'Respect integer coefficient directions');
    $item['approved']=true;
    $student=stemStudioCompileQuestion($item,true);
    balanceFieldCheck(str_contains($student['text'],$line) && !str_contains($student['text'],'___') &&
        substr_count($student['text'],'$answerbox')===3,'Preserve directions beside three inputs');
    scoreBalanceFields($student,['4','3','2'],[1.,1.,1.]);
    scoreBalanceFields($student,['4','6','2'],[1.,0.,1.]);
}
foreach ([str_replace('three','four',$whole),str_replace('three','2',$whole),
    'Balance this equation using fractional coefficients.','Show all steps. '.$whole,
    'Balance the equation. Write 3 coefficients and classify the reaction.',
    'Balance the equation. Enter all but one coefficient.'] as $line) {
    balanceFieldCheck(stemStudioBalanceLayout($line.' '.$reaction)===null,'Keep extra tasks and contradictory counts in review');
}
$planned=$printed;
stemStudioPlanBalance($planned);
balanceFieldCheck(array_column($planned['parts'],'number')===['1','1','2'] && !$planned['verified'] &&
    abs(array_sum(array_column($planned['parts'],'points'))-2)<1e-9,'Respect explicit coefficients');
$planned['approved']=true;
$compiled=stemStudioCompileQuestion($planned,true);
balanceFieldCheck(str_contains($compiled['text'],'studio-coefficient-line') &&
    str_contains($compiled['text'],'2 HCl') && !str_contains($compiled['text'],'___') &&
    substr_count($compiled['text'],'$answerbox')===3 && !str_contains($compiled['control'],'$answerboxsize[3]'),'Three inline boxes');
foreach ([7,64,781] as $seed) {
    $student=stemStudioRender($DBH,$compiled,$seed,true,false);
    balanceFieldCheck(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
        !str_contains($student['html'],'1MgCl') && !str_contains($student['html'],'[AB') &&
        str_contains($student['html'],'2 HCl') && str_contains($student['html'],'Mg(OH)₂') &&
        substr_count($student['html'],'<input')===3,'Inline equation student view');
}
scoreBalanceFields($compiled,['1','1','2'],[1.,1.,1.]);
scoreBalanceFields($compiled,['0','1','3'],[0.,1.,0.]);
$planned['parts'][0]['prompt']='My own prompt';
balanceFieldCheck(!str_contains(stemStudioCompileQuestion($planned,true)['text'],'studio-coefficient-line'),'Preserve teacher part edits');
foreach (['4 HCl','1 HCl','0 HCl','HCl','03 HCl','2 HCL'] as $wrong) {
    $row=['prompt'=>str_replace('2 HCl',$wrong,$printed['prompt'])]+$printed;
    $unchanged=$row;
    stemStudioPlanBalance($row);
    balanceFieldCheck($row===$unchanged,'Conflicting or ambiguous given must not be filled');
}
// The source auditor sees one equation. In the signed-off inventory the
// trusted parser derives the scoring slots from the actual species.
foreach ([$intro.$equation.' ___ : ___ : ___',$printed['prompt']] as $i=>$prompt) {
    $row=['label'=>'8','kind'=>'none','directions'=>'','prompt'=>$prompt,'owner'=>0,'box'=>[],
        'parts'=>[],'responses'=>[['kind'=>'value','box'=>[]]],'settings'=>''];
    $q=stemStudioInventoryQuestion($row,1,'Classroom',null);
    balanceFieldCheck($q && count(stemStudioResponsePlan($q))===1,'Recognized balance inventory');
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
    $d=['questions'=>[$q],'reviewNotes'=>''];
    stemStudioCompleteKeys($d);
    $q=$d['questions'][0];
    balanceFieldCheck($q['type']==='multipart' && count($q['parts'])===3 &&
        !isset($q['sourceCheck']) && !isset($q['responseLayout']) && !$q['verified'] &&
        !stemStudioNeedsReference($q),'Balancing did not replace the single source layout');
    $correct=$i?['1','1','2']:['4','3','2'];
    balanceFieldCheck($correct===array_column($q['parts'],'number'),'Wrong coefficient order');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    scoreBalanceFields($compiled,$correct,[1.,1.,1.]);
    $correct[1]='0';
    scoreBalanceFields($compiled,$correct,[1.,0.,1.]);
    $row['responses'][0]['kind']='written';
    $q=stemStudioInventoryQuestion($row,1,'Classroom',null);
    $original=$q;
    stemStudioPlanBalance($q);
    balanceFieldCheck($q===$original,'Written response was overridden');
}
// The PDF may preserve the length of the printed lines and list the
// question number after shared directions. Each term still owns one box.
$long='____ Na + ______ Br₂ → __________ NaBr';
foreach ([
    'Balance the equations below:',
    'Please balance each of the following chemical reactions:',
    'Directions: Balance these equations shown below. Write all three coefficients:',
    'Balance the equations below by writing the correct coefficients. Ensure the number of atoms on both sides matches.',
    'Question 7. Balance the chemical equation given below using the smallest whole-number coefficients.',
] as $intro) {
    $row=['label'=>'7','kind'=>'none','directions'=>$intro,'prompt'=>$long,'owner'=>0,'box'=>[],
        'parts'=>[],'responses'=>[['kind'=>'value','box'=>[]]],'settings'=>''];
    $q=stemStudioInventoryQuestion($row,1,'Practice',null);
    balanceFieldCheck($q && count(stemStudioResponsePlan($q))===1,'One inventory entry for a balancing exercise');
    $d=['questions'=>[$q],'reviewNotes'=>''];
    stemStudioCompleteKeys($d);
    $q=$d['questions'][0];
    balanceFieldCheck($q['type']==='multipart' && array_column($q['parts'],'number')===['2','1','2'] &&
        array_column($q['parts'],'coefficientFor')===['Na','Br₂','NaBr'] &&
        empty($q['verified']) && empty($q['approved']) && !stemStudioUnassignedPrompt($q),'Unlinked long answer space');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    balanceFieldCheck(str_contains($compiled['text'],$intro) && !str_contains($compiled['text'],'___') &&
        substr_count($compiled['text'],'$answerbox')===3,'Lost direction or duplicated a blank');
    scoreBalanceFields($compiled,['2','1','2'],[1.,1.,1.]);
    scoreBalanceFields($compiled,['1','2',''],[0.,0.,0.]);
}
foreach (['Classify each reaction. ','Find the molar mass. ','Use multiples. ','Write names. ','Skip item 3. '] as $extra)
    balanceFieldCheck(stemStudioBalanceLayout($extra.'Balance the equations below: '.$long)===null,'Dropped the other task');
foreach ([' Count the atoms.', ' ____ : ______', ' ____ : ____ : ____ : ______', ' + ____ Na', ' ____ mol'] as $extra)
    balanceFieldCheck(stemStudioBalanceLayout('Balance the equations below: '.$long.$extra)===null,'Lost trailing work or duplicate formula');

// The teacher can change one printed value while keeping the original
// number of fields, labels, weights and visible species. A previous key
// cannot survive as either an approval or a full-credit submission.
function balanceAfterEdit(array $item,string $reason): void {
    global $DBH;
    $item['approved']=$item['verified']=$item['answerVerified']=true;
    $item['answerCheck']='blind';
    $item['answerSeal']=stemStudioAnswerSeal($item);
    $saved=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    balanceFieldCheck(empty($saved['approved']) && !$saved['verified'] && !$saved['answerVerified'] &&
        !isset($saved['answerSeal']) && $saved['parts']===$item['parts'],$reason.' approval');
    $issue=stemStudioCoefficientIssue($item);
    balanceFieldCheck($issue!=='' && empty(stemStudioVerification($item)),$reason.' issue');
    foreach ([$item,$saved,stemStudioPrivatePreviewItem($saved)] as $test) {
        $check=stemStudioCheckDraft($DBH,['questions'=>[$test]],true,true)[0];
        balanceFieldCheck(($check['error']??'')===$issue,$reason.' stale compile');
    }
}
function balanceProposal(string $line,int $points=2): array {
    $item=['type'=>'essay','worksheetImport'=>true,'points'=>$points,'prompt'=>'Balance the equation: '.$line];
    stemStudioPlanBalance($item);
    balanceFieldCheck($item['type']==='multipart' && empty($item['approved']) && !$item['verified'],'Missing proposal');
    return $item;
}
$water=balanceProposal('2 H2 + ___ O2 -> ___ H2O');
$water['prompt']=str_replace('2 H2 +','4 H2 +',$water['prompt']);
$water['parts'][0]['points']=0.25;
$water['parts'][1]['points']=1.75;
balanceAfterEdit($water,'Printed coefficient changed');
$proposal=stemStudioBalanceOptions($water);
balanceFieldCheck(array_column($proposal['fields'],'number')===['2','4'] &&
    $proposal['equation']==='4H2 + 2O2 -> 4H2O' && !str_contains($proposal['directions'],'smallest'),'Scaled repair');
foreach ($proposal['fields'] as $i=>$field) $water['parts'][$i]['number']=$field['number'];
$water['approved']=true;
$saved=stemStudioNormalizeDraft(['questions'=>[$water]])['questions'][0];
balanceFieldCheck($saved['approved'] && !$saved['verified'] && $water['parts']===$saved['parts'] &&
    $saved['referenceKey']===$water['referenceKey'],'Keep the original reference distinct from the new keys');
$compiled=stemStudioCompileQuestion($saved,true);
balanceFieldCheck(str_contains($compiled['text'],'4 H2') && !str_contains($compiled['text'],'smallest') &&
    str_contains($compiled['text'],'printed values'),'Updated directions with a given');
scoreBalanceFields($compiled,['1','2'],[0.,0.]);
scoreBalanceFields($compiled,['2','4'],[1.,1.]);
scoreBalanceFields($compiled,['2',''],[1.,0.]);
$legacy=$water;
foreach ($legacy['parts'] as $i=>$part) {
    unset($legacy['parts'][$i]['coefficientFor']);
    $legacy['parts'][$i]['prompt']=stemStudioCoefficientPrompt($part['coefficientFor'],$i);
}
balanceFieldCheck(stemStudioCoefficientIssue($legacy)==='' &&
    str_contains(stemStudioCompileQuestion($legacy,true)['text'],'printed values'),'Older fixed coefficient label');
$legacy['parts'][0]['number']='1';
balanceAfterEdit($legacy,'Stale legacy label');
balanceAfterEdit(['prompt'=>'2 H2 + ___ O2 ___ H2O']+$legacy,'Edited legacy direction and missing arrow');
$algebra=['type'=>'multipart','worksheetImport'=>true,'prompt'=>'Balance the equation. 2x + 4 = 8',
    'parts'=>[['type'=>'number','prompt'=>'Coefficient of x','number'=>'2'],
        ['type'=>'number','prompt'=>'Value of x','number'=>'2']]];
balanceFieldCheck(!stemStudioHasCoefficientFields($algebra) && stemStudioCoefficientIssue($algebra)==='',
    'Ordinary algebra coefficients are not a reaction');
balanceFieldCheck(!stemStudioHasCoefficientFields(['parts'=>[['prompt'=>['bad']]]]+$algebra),
    'An unrecognized label is not a reaction');
foreach (['3 H2 + ___ O2 -> ___ H2O','4 H2 -> ___ O2 + ___ H2O','4 H2 + ___ O2 -> ___ H2O2',
    '4 H2 + ___ O2 -> ___ H2O ___ : ___ : ___'] as $bad)
    balanceAfterEdit(['prompt'=>'Balance the equation: '.$bad]+$water,'Inconsistent source');
foreach (['Any nonzero multiple is valid. Balance the equation:',
    'Balance this equation using the smallest whole-number coefficients:'] as $bad)
    balanceAfterEdit(['prompt'=>$bad.' 4 H2 + ___ O2 -> ___ H2O']+$water,'Contradictory convention');
$methane=balanceProposal('1 CH4 + ___ O2 -> 1 CO2 + ___ H2O');
$methane['prompt']='Balance the equation: 2 CH4 + ___ O2 -> 2 CO2 + ___ H2O';
balanceAfterEdit($methane,'Two altered givens');
foreach ([0,1] as $i) $methane['parts'][$i]['number']='4';
$methane['approved']=true;
scoreBalanceFields(stemStudioCompileQuestion($methane,true),['4','4'],[1.,1.]);
$methane['prompt']=str_replace('2 CO2','3 CO2',$methane['prompt']);
balanceAfterEdit($methane,'Different printed multiples');
$mixed=balanceProposal('___ Fe + ___ O2 -> ___ Fe2O3 ___ : ___ : ___');
$mixed['parts']=array_reverse($mixed['parts']);
$mixed['approved']=true;
$mixed['parts'][2]['tolerance']='0.1';
$compiled=stemStudioCompileQuestion($mixed,true);
balanceFieldCheck(strpos($compiled['text'],'$answerbox[2] Fe<')!==false &&
    strpos($compiled['text'],'$answerbox[0] Fe2O3<')!==false,'Boxes stay with each species');
scoreBalanceFields($compiled,['2','3','4.02'],[1.,1.,1.]);
scoreBalanceFields($compiled,['4','3','2'],[0.,1.,0.]);
foreach ([['prompt'=>'Coefficient of O2'],['coefficientFor'=>'O2'],['units'=>'mol'],['sigfigs'=>'2'],
    ['number'=>'2.0000000000000001'],['number'=>'4'],['type'=>'essay'],['number'=>[]]] as $change) {
    $broken=$mixed;
    $broken['parts'][0]=$change+$broken['parts'][0];
    balanceAfterEdit($broken,'Edited field');
}
echo "$checks total balancing and inline layout checks passed\n";
