<?php
// Offline controls for new inventory only. No course, provider, or uploads.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$count=0;
function ownerExpect(bool $ok,string $why): void {
    global $count;
    ++$count;
    if (!$ok) throw new LogicException($why);
}
function ownerCard(string $prompt,bool $pictured=true): array {
    $item=['prompt'=>$prompt,'sourcePage'=>1,'worksheetImport'=>true,'type'=>'number','number'=>'7',
        'tolerance'=>'0','points'=>3,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('d',64)],
        'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0]];
    if ($pictured) {
        $item['diagram']=['id'=>'studio-'.str_repeat('e',64),'alt'=>'Two vessels on one sheet'];
        $item['responseLayout']['figureBox']=[45,150,470,680];
    }
    return $item;
}
foreach ([
    'Read plot C6. Give the number of observations.',
    'Study food web LM. Which plant does the mouse consume?',
    'Use food webs LM and ML. Identify the common herbivore.',
    'Observe the printed figure A. Find the length. x = ___ cm.',
    'Trace circuit LV. Find the total current.',
    'Scale R4 is marked in milligrams. Read the red index.',
    'Probe T7 is in a water bath. Probe display: ___ °C',
    'Read the red index on instrument X.',
    'Use the given chart K1.',
    'Read gauge U. Temperature: ___ °F'
] as $text) {
    $items=[ownerCard($text,false)];
    stemStudioReviewNamedFigures($items);
    ownerExpect(($items[0]['sourceCheck']['panelReview']??null)==='missing' && !stemStudioSourceReady($items[0]) &&
        str_contains($items[0]['sourceWarning'],'picture'),'No picture but passed: '.$text);
    $items=[ownerCard($text)];
    $before=$items;
    stemStudioReviewNamedFigures($items);
    ownerExpect($items===$before,'Single attached prompt changed: '.$text);
}
foreach ([
    'Draw graph J, then read graph J.',
    'Use the diagram K you drew in part A.',
    'Sketch a food web using the following words.',
    'Scale K reads 12 g. Reading: ___ g',
    'Probe A is a thermocouple. Name its two metals.',
    'Refer to graph A of y = 2x + 6.',
    'Use the table below. Mass | Time',
    'Read the numbers 4 and 7. What is their sum?',
    'Read a temperature of 20 °C. Convert to degrees Fahrenheit.',
    'Question 5. A meter is used to measure length.'
] as $text) {
    $items=[ownerCard($text,false)];
    $before=$items;
    stemStudioReviewNamedFigures($items);
    ownerExpect($items===$before,'Invented dependency: '.$text);
}
foreach ([
    ['Read graph Z3.','Study graph Z3.'],
    ['Read panel A.','Read panel A again.'],
    ['Read gauge L.','Study figure H.'],
    ['Read graph R in the shared chart.', 'Read graph S in the shared chart.'],
    ['Use panel B and C.','Use panel B.'],
    ['Compare panel K with panel L.','Read panel K.'],
    ['Use diagrams AC and CA.', 'Read diagram CA.'],
    ['Refer to the same figure A.','Describe your answer to the first task.']
] as [$a,$b]) {
    $items=[ownerCard($a),ownerCard($b)];
    $before=$items;
    stemStudioReviewNamedFigures($items);
    ownerExpect($items===$before,'Incorrect shared-picture hold: '.$a);
}
$a=ownerCard('Read graph A.');
$b=ownerCard('Use graph B.');
foreach ([
    ['sourcePage'=>2], ['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]],
    ['sourceCheck'=>null], ['sourceDetached'=>true], ['worksheetImport'=>false], ['approved'=>true],
    ['qid'=>702], ['answerSeal'=>str_repeat('a',64)], ['answerVerified'=>true], ['verified'=>true],
    ['diagram'=>['id'=>'studio-'.str_repeat('a',64)]],
    ['responseLayout'=>['figureBox'=>[501,150,900,680]]]
] as $change) {
    $items=[$a,$change+$b];
    $before=$items;
    stemStudioReviewNamedFigures($items);
    ownerExpect($items===$before,'Borrowed identity or reopened work: '.json_encode($change));
}
foreach ([
    ['Read plot Y1.','Read plot Y7.'],
    ['Study food web ZP.','Study food web PZ.'],
    ['Trace circuit AB.','Trace circuit BA.'],
    ['Scale X is marked in grams. Read the red index.','Scale Y is in newtons. Read the red index.'],
    ['Probe B is in a fridge. Probe display: ___ °C','Probe C is in water. Probe display: ___ °F']
] as [$a,$b]) {
    $items=[ownerCard($a),ownerCard($b)];
    $old=$items;
    stemStudioReviewNamedFigures($items);
    foreach ($items as $i=>$q) {
        ownerExpect(($q['sourceCheck']['panelReview']??'')==='shared' && !stemStudioSourceReady($q),'Missed incompatible name');
        unset($q['sourceCheck']['panelReview'],$q['sourceWarning']);
        ownerExpect($q===$old[$i],'Changed a crop, grade or source');
    }
    $held=$items;
    stemStudioReviewNamedFigures($items);
    ownerExpect($items===$held,'Review should be idempotent');
}

// Keep the audit that establishes exact-unit grading. Even a later full
// answer check cannot approve the missing image on its own.
$credit=['total'=>'7','parts'=>['5','2']];
$source=['prompt'=>'Read the red index on instrument K2.','parts'=>[
    '(a) Enter a number followed by the unit symbol g.','(b) Name the physical quantity in grams: ___'],
    'kind'=>'none','label'=>'7','settings'=>'','owner'=>0,'directions'=>'','box'=>[],
    'responses'=>[['kind'=>'value','box'=>[]],['kind'=>'label','box'=>[]]],'credit'=>$credit];
$q=stemStudioInventoryQuestion($source,1,'Measurement',null);
stemStudioApplyPrintedCredit($q,$source,['credit'=>$credit]);
$q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
$items=[$q];
stemStudioReviewNamedFigures($items);
$q=$items[0];
stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'type'=>'label','answer'=>'mass'],['field'=>1,'type'=>'essay','answer'=>'60 g']
]],stemStudioPendingFields($q));
ownerExpect(($q['parts'][0]['exactUnit']??false) && $q['parts'][0]['units']==='g' &&
    $q['points']===7 && array_map('floatval',array_column($q['parts'],'points'))===[5.,2.],'Lost answer format or printed points');
stemStudioRecordCheck($q,'fields');
$normalize=static fn($q)=>stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
$gate=static fn($q)=>stemStudioCheckDraft($DBH,$normalize($q),true)[0];
$saved=$normalize($q)['questions'][0];
ownerExpect(!empty($saved['answerVerified']) && empty($saved['verified']) && isset($gate($saved)['error']),
    'Answer evidence cleared an unresolved picture');
$trial=static fn($q,$value)=>array_column(stemStudioTrial($DBH,$q,['qn1000'=>$value,'qn1001'=>'mass'],true)['parts'],'credit');

// Mirror clearReview in the teacher UI. Add the source, approve, remove
// it and correct the prompt, then review and approve the revised item.
$edit=static function (&$item) {
    unset($item['sourceCheck'],$item['answerSeal'],$item['answerCheck'],$item['verification']);
    $item['approved']=$item['verified']=$item['answerVerified']=false;
};
$edit($saved);
$saved['diagram']=['id'=>'spring-scale','alt'=>'A calibrated spring scale.'];
ownerExpect(isset($gate($saved)['error']),'New picture silently approved');
$saved['approved']=true;
ownerExpect(!isset($gate($saved)['error']),'Teacher could not approve revised picture');
unset($saved['diagram']);
$saved['missingImage']=true;
$edit($saved);
ownerExpect(isset($gate($saved)['error']),'Removal kept approval');
$saved['prompt']='Instrument K2 reads sixty grams.';
ownerExpect(isset($gate($saved)['error']),'Edited prompt kept approval');
$saved['approved']=true;
$again=$normalize($saved)['questions'][0];
ownerExpect(!isset($gate($again)['error']) && $again['points']===7,'Rewritten independent question could not be approved');
ownerExpect($trial($again,'60 g')===[1.,1.] && $trial($again,'0.06 kg')===[0.,1.] &&
    $trial($again,'60')===[0.,1.],'Required symbol or grade changed');
echo "$count fresh panel, credit, review and teacher recovery checks passed\n";
