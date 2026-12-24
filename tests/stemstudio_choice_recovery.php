<?php
// Synthetic worksheet traces only. Exercise the native shuffled selectors and
// the teacher's trial scorer with the same answers a student can actually see.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function choiceCheck(bool $condition,string $message): void {
    global $checks;
    ++$checks;
    if (!$condition) throw new RuntimeException($message);
}

function choiceKind(array $values,array $marked=[]): array {
    return ['Mc'=>['answers'=>array_map(static fn($value)=>['text'=>$value,'correct'=>in_array($value,$marked,true)],$values)]];
}

function choiceDraft(string $prompt,array $values,$key,array $marked=[],?array $old=null): array {
    $kind=choiceKind($values,$marked);
    $q=($old??stemStudioConvertKind($prompt,$kind,1))+['title'=>'1','points'=>1,'worksheetImport'=>true,'sourcePage'=>1];
    if ($key!==null) $q['referenceKey']=$key;
    $trace=['pages'=>[['questions'=>[['kind'=>$kind]]]]];
    $draft=['questions'=>[$q]];
    stemStudioRestoreChoices($draft,$trace);
    $q=$draft['questions'][0];
    stemStudioUpdateVerification($q);
    return $q;
}

function visibleChoices(array $q): array {
    global $DBH;
    $q['approved']=true;
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    preg_match_all('~<label for="qn0-([0-9]+)">(.*?)</label>~s',$render['html'],$matches);
    return array_combine($matches[2],$matches[1]);
}

$numbers=['0','1','2','4'];
foreach (['0, 2, 4','2; 0; 4','2 and 4 and 0',' 0, 2, and 4 '] as $key) {
    $q=choiceDraft('Select all even numbers.',$numbers,$key);
    choiceCheck($q['type']==='multans' && $q['correct']==='0' && $q['correct2']==='2' &&
        $q['correct3']==='4' && $q['wrong1']==='1' && !isset($q['wrong2']),"Incorrect mapping of $key");
    choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='All of: 0, 2, 4',
        "Independent verification lost a zero in $key");
    $choices=visibleChoices($q);
    choiceCheck(count($choices)===4 && isset($choices[0]),'Missing zero in the student preview');
    foreach ([[[0,2,4],1],[[2,4],0],[[0,1,2,4],0],[[0],0]] as [$picked,$credit]) {
        $posted=array_map(static fn($value)=>$choices[$value],$picked);
        $trial=stemStudioTrial($DBH,$q,['qn0'=>$posted],true);
        choiceCheck($trial['parts'][0]['credit']===$credit || $trial['parts'][0]['credit']===(float)$credit,
            "Native trial used an incorrect answer for $key");
    }
}
foreach (['0',0] as $key) {
    $q=choiceDraft('Which number is neither positive nor negative?',$numbers,$key);
    choiceCheck($q['type']==='choices' && $q['correct']==='0','A single zero must still be a key');
    choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='0',
        'Independent verification lost a single zero');
    $choices=visibleChoices($q);
    choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>$choices[0]],true)['parts'][0]['credit']==1,'Selecting zero should earn credit');
}
$q=choiceDraft('Select all positive even numbers.',$numbers,'2,4');
choiceCheck($q['type']==='multans' && $q['wrong1']==='0','Zero must also remain available as a distractor');
choiceCheck(stemStudioBlindProblem($q,0)['options']===$numbers && stemStudioProposedKey($q)==='All of: 2, 4',
    'The blind verifier must see the zero distractor');
$trace=['pages'=>[['page'=>1,'items'=>[['label'=>'1','question_index'=>0,'status'=>'saved','figure'=>'none']],'questions'=>[[]]]]];
$q['title']='Page 1 · 1';
$q['sourceWarning']='No answer was supplied. Verify the prompt and add a key or use manual grading.';
$review=stemStudioSourceGroups([$q],$trace)[1][0]??[];
choiceCheck(($review['options']??null)===$numbers && ($review['selectAll']??null)===true &&
    !isset($review['teacherReference']),'The source reviewer must see all options without the answer key');
$single=['type'=>'choices','prompt'=>'Choose one.','correct'=>'2','wrong1'=>'4'];
foreach (['correct2','correct3','correct4','correct5','correct6','wrong4','wrong5','wrong6'] as $extra) {
    foreach (['0','5'] as $value) {
        $q=$single+[$extra=>$value];
        choiceCheck(stemStudioBlindProblem($q,0)['options']===[] && stemStudioProposedKey($q)===null,
            "An option the native grader omits was included in a single-choice check ($extra)");
    }
}
foreach (['   ','2',false,0] as $value) {
    choiceCheck(stemStudioProposedKey($single+['wrong2'=>$value])===null,'Malformed or duplicate option was accepted');
}
choiceCheck(stemStudioProposedKey($single+['correct2'=>'','wrong2'=>'0'])==='2',
    'An unused editor field should not block a valid zero distractor');
foreach (['0, 2, 0','0, 2, 4, 7'] as $key) {
    $q=choiceDraft('Select all even numbers.',$numbers,$key);
    choiceCheck($q['type']==='essay' && $q['referenceKey']===$key,'A duplicate or unknown key must stay unresolved');
}

foreach (['A and C','A & C only','Both A & C','Either A or C','A, B and C','A, B, and C',
    'All of the above','None of the above.','All the above','None of the above is correct'] as $relative) {
    $values=['2','4','5',$relative];
    foreach ([[],[$relative],['2','5']] as $marked) {
        $q=choiceDraft('Which are prime?',$values,$marked?null:$relative,$marked);
        $expected=$marked?implode(', ',$marked):$relative;
        choiceCheck($q['type']==='essay' && $q['referenceKey']===$expected,"Wrong written key for $relative");
        choiceCheck($q['prompt']==="Which are prime?\nA. 2\nB. 4\nC. 5\nD. ".$relative,
            "Original option order was lost for $relative");
        choiceCheck(!$q['verified'] && str_contains($q['sourceWarning'],'printed order') &&
            substr_count($q['sourceWarning'],'written response')===1,"Missing teacher warning for $relative");
        $held=false;
        try { stemStudioCompileQuestion($q,true); } catch (InvalidArgumentException $error) {
            $held=str_contains($error->getMessage(),'approve');
        }
        choiceCheck($held,"Unreviewed $relative was assignable");
    }
    $older=['type'=>'choices','prompt'=>'Which are prime?','correct'=>$relative,'wrong1'=>'2','wrong2'=>'4','wrong3'=>'5'];
    choiceCheck(stemStudioProposedKey($older)===null && stemStudioBlindProblem($older,0)['options']===[],
        "Do not verify an older shuffled selector with $relative");
}
$letters=['(A) 2','b) 4','C. 5','D) A and C'];
$q=choiceDraft('Which are prime?',$letters,'Teacher reference only');
choiceCheck($q['prompt']==="Which are prime?\n".implode("\n",$letters),'Existing printed labels must not be duplicated');
$q['approved']=true;
foreach ([7,33,123] as $seed) {
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),$seed,true,false);
    $visible=trim(strip_tags($render['html']));
    choiceCheck(str_contains($visible,implode("\n",$letters)) && !str_contains($visible,'Teacher reference only') &&
        str_contains($render['html'],'<textarea') && !str_contains($render['html'],'type=radio'),
        'Written choices changed order, became a selector or exposed the key');
}
choiceCheck(stemStudioTrial($DBH,$q,['qn0'=>'D'],true)['parts'][0]['credit']===null,
    'Position-dependent answers require a teacher to grade them');
foreach (['All of the above','None of the above'] as $relative) {
    $q=choiceDraft('Select all even numbers.',['0','2','3',$relative],'0,2');
    choiceCheck($q['type']==='essay' && $q['referenceKey']==='0,2','Multi-select must also retain relative options');
}

$old=['type'=>'number','prompt'=>"Which?\n0\n1\n2\nA and C",'number'=>'0','sourceWarning'=>'Check the context.'];
$q=choiceDraft('Which?',['0','1','2','A and C'],null,[],$old);
choiceCheck($q['type']==='essay' && $q['referenceKey']==='0' && !isset($q['number']) &&
    str_starts_with($q['sourceWarning'],'Check the context.') && str_contains($q['prompt'],'A. 0'),
    'Preserve the numeric suggestion and other teacher warnings in an older draft');
$old=$q;
$q=choiceDraft('Which?',['0','1','2','A and C'],null,[],$old);
choiceCheck($q===$old,'A repeated restoration must not duplicate labels or warnings');

$parts=[['stem'=>'Which are prime?','kind'=>choiceKind(['2','4','5','A and C'],['A and C'])],
    ['stem'=>'How many even primes are there?','kind'=>['Short'=>['sample'=>'1']]]];
$q=stemStudioConvertKind('Classify these numbers.',['Multipart'=>['parts'=>$parts]],2);
choiceCheck($q['type']==='multipart' && $q['parts'][0]['type']==='essay' && $q['parts'][1]['type']==='number'
    && str_contains($q['sourceWarning'],'printed order'),'Warning must reach the multipart review card');

foreach (['vitamins A and C','both vitamins A and C','vitamins both A and C','Reagents A and B',
    'C and O','H and Cl','Alice and Charlie','X and Y','A and C react','All of the above-ground leaves',
    'Protons and neutrons','Both the same'] as $literal) {
    foreach ([[],[$literal]] as $marked) {
        $q=choiceDraft('Which label describes the sample?',['One','Two','Three',$literal],$marked?null:$literal,$marked);
        choiceCheck($q['type']==='choices' && $q['correct']===$literal,"Misclassified ordinary content $literal");
    }
}
$q=choiceDraft('Which diagram labels identify the anthers?',['A','B','C','A and C'],'A and C');
choiceCheck($q['type']==='choices','Diagram labels are independent of the positions of the choices');
foreach ([['C and O','B and C','Na and Cl','H and O'],['A and D','C and D','B and E','A and C'],
    ['A and B','C and D','E and F','G and H']] as $pairs) {
    $q=choiceDraft('Which pair belongs together?',$pairs,$pairs[1]);
    choiceCheck($q['type']==='choices' && stemStudioProposedKey($q)===$pairs[1],
        'Do not mistake a list of paired symbols for option references');
}
echo "$checks worksheet choice recovery and native scoring checks passed\n";
