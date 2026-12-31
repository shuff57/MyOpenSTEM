<?php
// Scripted independent answers and contradictory reviews. No external models.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=0;
$count=0;
function verdictAssert(bool $ok,string $why): void {
    global $count;
    ++$count;
    if (!$ok) throw new LogicException($why);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioText($text,int $max,bool $required=false): string {
    if (!is_string($text) || mb_strlen($text)>$max || ($required && !trim($text))) throw new LogicException('Fixture text');
    return trim($text);
}
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $script;
    $op=array_key_first($input);
    verdictAssert($script && count($input[$op])===1 && $input[$op][0]['index']===0,'Unexpected model call');
    [$expected,$reply]=array_shift($script);
    verdictAssert($expected===$op,'Unexpected independent or review operation');
    if ($op==='problems') verdictAssert(!preg_match('/proposed|independent|referenceKey|blankanswer/',json_encode($input)),'Proposed key in blind solve');
    if ($reply===null) throw new RuntimeException('Reviewer unavailable');
    $entry=['index'=>0];
    if (isset($input[$op][0]['requestedFields'])) {
        $fields=[];
        foreach ($reply as $i=>$text) $fields[]=['field'=>$i+1]+($op==='problems'?['solution'=>$text]:['verdict'=>'agree','check'=>$text]);
        $entry['fields']=array_reverse($fields);
    } elseif ($op==='problems') $entry['solution']=$reply;
    else $entry+=['check'=>$reply,'verdict'=>'agree'];
    return ['results'=>[$entry]];
}
function verdictImport(array $q,array $calls,?string $expected): array {
    global $script;
    $script=$calls;
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true))['questions'][0];
    verdictAssert(!$script && ($saved['answerCheck']??null)===$expected &&
        !empty($saved['verified'])===($expected!==null) && isset($saved['answerSeal'])===($expected!==null),
        'Unexpected approval or missed verification: '.json_encode($calls));
    verdictAssert(($saved['parts']??$saved['referenceKey']??$saved['number'])===
        ($q['parts']??$q['referenceKey']??$q['number']),'Reader changed the teacher key');
    if ($expected===null) {
        try {
            stemStudioCompileQuestion($saved,true);
            verdictAssert(false,'Unverified key entered an assignment');
        } catch (InvalidArgumentException $e) { verdictAssert(str_contains($e->getMessage(),'approve'),'Wrong hold reason'); }
        $saved['approved']=true;
    }
    return stemStudioCompileQuestion($saved,true);
}

$refusals=['There is not enough information to confirm the first point.',
    'Cannot determine the height of this point on the graph.',
    'I cannot verify this reading.',"I can’t\nread the tick marks.",
    'We are unable to identify label B.', 'Insufficient evidence to support the proposed answer.',
    'Result: not enough data to determine the pressure.', 'The image is unreadable.',
    'I could not independently check the diagram.', 'The first label fits, but cannot determine the second.',
    'Unable to read the mass column.', 'I cannot determine the value because the graph is missing.',
    'There is insufficient visual information to confirm the label.',
    'No reliable evidence to support this answer.', 'The proposed answer cannot be verified.',
    'We are unsure which segment is marked.', 'I’m not sure which item this refers to.',
    'It is unclear whether the tick is positive.', 'There is uncertainty about which point is marked.',
    'It is not possible to identify this tick.', "I’m unable to read this result.",
    "The value is approximate, I could not determine its sign.", "I was not able to confirm the graph.",
    'I cannot decide which point the arrow names.', 'I could not match this graph to the source image.',
    'The proposed answer is not correct for mean.', 'My independent solution differs from the proposed answer.',
    'The proposed value has the wrong sign after subtraction.',
    'The independent answer uses an incorrect unit of measurement.',
    'The key says twelve but the independently calculated result is twenty.',
    'The independently computed result is 8.25, whereas the proposed answer gives 8.52.',
    'The proposed key lists −3, yet my calculation gives 3.',
    'The second field is wrong in the answer key.', 'The labels are wrong, although the points look fine.'];
$reasons=['I is iodine.', 'O is oxygen.', 'The 8 cm depth equals 80 mm.',
    'The point at 12 cm is unambiguous.', 'The measurement uncertainty is 0.5 cm.',
    'The key reports 12.0 but the independent calculation gives 12.',
    'The prompt asks which label has the wrong unit.',
    'The first cart carries twelve boxes while the second cart carries twenty.',
    'Two distinct lines pass through this point, so a unique slope cannot be determined.',
    'Not enough information: two different triangles fit the given lengths.',
    'Cannot determine a unique slope because many different lines pass through the point.',
    'The correct choice is “cannot determine” since either ordering is possible.',
    'A single sample cannot determine causality. Both solutions explain this.',
    'Insufficient information: there is one equation in two variables.',
    'The plant cannot make sugars without light.', 'A missing addend is found by subtraction.'];
foreach ($refusals as $text) {
    verdictAssert(stemStudioNeedsDetail(['verdict'=>'agree','check'=>$text]),'Accepted check: '.$text);
    verdictAssert(!stemStudioReadSolutions(['results'=>[['index'=>0,'solution'=>$text]]],[['index'=>0]]),'Accepted solution: '.$text);
}
foreach (['The proposed answer is incorrect.', 'The key does not match the scale.',
    'The proposed value conflicts with the data.', 'The heading is unclear.', 'I am uncertain of the second point.',
    'I disagree with the final value.', 'The proposed answer still contradicts the evidence.',
    "The proposed answer\ndoesn’t match the graph.", "I cannot\u{00a0}confirm the height.",
    str_repeat("\u{200b}",18),'Looks good',[],null] as $text)
    verdictAssert(stemStudioNeedsDetail(['verdict'=>'agree','check'=>$text]),'Accepted contradictory or malformed review');
foreach ($reasons as $text) {
    verdictAssert(!stemStudioNeedsDetail(['verdict'=>'agree','check'=>$text]),'Unexpected hold: '.$text);
    verdictAssert(stemStudioNeedsDetail(['verdict'=>'uncertain','check'=>$text]),'A positive phrase changed the verdict');
}
foreach (array_merge($reasons,['I','O','0','µm','leaf','root','Na','-2','0.08 m']) as $text)
    verdictAssert(stemStudioReadSolutions(['results'=>[['index'=>0,'solution'=>$text]]],[['index'=>0]])===[$text],
        'Short or reasoned solution refused: '.$text);

$source=['version'=>1,'pageHash'=>str_repeat('e',64)];
foreach ([
    ['Give the element symbols.',['Iodine: ___','Oxygen: ___'],'label',['I','O'],['I','O'],['I is iodine.','O is oxygen.'],'O'],
    ['Read each depth.',['Tank I: ___ cm','Tank II: ___ cm'],'value',['8','12'],['0.08 m','120 mm'],
        ['80 mm equals 8 cm.','120 mm equals 12 cm.'],'8 m']
] as [$prompt,$parts,$kind,$answers,$solutions,$reasons,$wrong]) {
    $q=stemStudioInventoryQuestion(compact('prompt','parts')+['kind'=>'none','box'=>[],'label'=>'1','settings'=>'',
        'responses'=>array_fill(0,2,['kind'=>$kind,'box'=>[]]),'owner'=>0,'directions'=>''],1,'Fixture',null);
    $q['sourceCheck']=$source;
    $fields=[];
    foreach ($answers as $i=>$answer) $fields[]=['field'=>$i+1,'type'=>$kind==='label'?'label':'number','answer'=>$answer];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>$fields],stemStudioPendingFields($q));
    foreach ([$wrong,$refusals[0],$refusals[1]] as $decline)
        verdictImport($q,[['problems',[$decline,$solutions[1]]]],null);
    verdictImport($q,[['problems',$solutions],['pairs',[$reasons[0],$refusals[1]]]],null);
    verdictImport($q,[['problems',[$solutions[0],'I cannot decide which point the arrow names.']]],null);
    verdictImport($q,[['problems',$solutions],['pairs',[$reasons[0],'The second field is wrong in the answer key.']]],null);
    verdictImport($q,[['problems',$solutions],['pairs',null]],null);
    $compiled=verdictImport($q,[['problems',$solutions],['pairs',$reasons]],'fields');
    foreach ([$answers,array_reverse($answers)] as $attempt) {
        $_POST=['qn1000'=>$attempt[0],'qn1001'=>$attempt[1]];
        $raw=quiet(fn()=>stemStudioStandalone($DBH,$compiled,19,true)->scoreQuestion(0)['raw']);
        $_POST=[];
        verdictAssert(array_map('floatval',$raw)===array_fill(0,2,$attempt===$answers?1.:0.),'Native short key changed');
    }
}
// A positive verdict cannot substitute an operand or a different part for
// the final result. Exercise actual dispatch, persistence and grading.
$slots=['A. Total distance: ___ m','B. Distance left: ___ m'];
$item=stemStudioInventoryQuestion(['prompt'=>'Two stages cover 6 m and 9 m on a 40 m course.',
    'parts'=>$slots,'kind'=>'none','box'=>[],'label'=>'1','settings'=>'',
    'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]]),'owner'=>0,'directions'=>''],1,'Route',null);
$item['sourceCheck']=$source;
$agree=['The lengths of the stages give this result.','The second value matches the remaining distance.'];
foreach (['15','6'] as $proposed) {
    $question=$item;
    stemStudioApplyFieldKeys($question,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>1,'type'=>'number','answer'=>$proposed],['field'=>2,'type'=>'number','answer'=>'25']
    ]],stemStudioPendingFields($question));
    $valid=$proposed==='15';
    foreach (['15 m','A: 15 m','A. Total distance: 15 m', '6 m + 9 m = 15 m.',
        '1500 cm', "First stage: 6 m. Add 9 m.\nFinal answer: 15 m.",
        "15 m because the two lengths are added.", "6 + 9 = 15.\n**Final answer:** 0.015 km"] as $reading) {
        $solution=['problems',[$reading,"40 m − 15 m = 25 m"]];
        $compiled=verdictImport($question,$valid?[$solution,['pairs',$agree]]:[$solution],$valid?'fields':null);
        if (!$valid) continue;
        foreach (['15'=>1.,'6'=>0.,''=>0.] as $attempt=>$expected) {
            $_POST=['qn1000'=>(string)$attempt,'qn1001'=>'25'];
            $raw=quiet(fn()=>stemStudioStandalone($DBH,$compiled,17,true)->scoreQuestion(0)['raw']);
            $_POST=[];
            verdictAssert(array_map('floatval',$raw)===[$expected,1.],'Operand was graded instead of the total');
        }
    }
    foreach (["A. Total distance: 6 m.\nFinal answer: 15 m.",'B: 15 m','A: 6 m or 15 m',
        "6 m.\nFinal answer: 15 m.",'15 m if the first stage counts, otherwise 9 m.',
        'A. Total distance: 15 m. Final answer: 6 m.',"15 m; correction: 6 m.",
        'A: 15 m. The final total is 15 kg.', 'A: 6 m. The answer is not visible.'] as $reading)
        verdictImport($question,[['problems',[$reading,'25 m']]],null);
    $blind=['problems',[$proposed.' m','25 m']];
    $review='The first stage is 6 m. The final total is 15 m.';
    verdictImport($question,[$blind,['pairs',[$review,$agree[1]]]],$valid?'fields':null);
    verdictImport($question,[$blind,['pairs',['The final distance is 19 m.',$agree[1]]]],null);
}

// A whole-question disagreement may be resolved only with fresh evidence.
$q=['type'=>'essay','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,'title'=>'Plant','sourceCheck'=>$source,
    'prompt'=>'Which plant organ absorbs water from the soil?','referenceKey'=>'root'];
$good='The root absorbs water through root hairs.';
$retry=[['problems',null],['problems',null]];
verdictImport($q,[['problems','root'],['pairs','My independent solution differs from the proposed answer.'],...$retry],null);
verdictImport($q,[['problems','root'],['pairs','The proposed answer is not correct.'],
    ['problems','root'],['pairs','The revised key is not correct for the absorption question.']],null);
verdictImport($q,[['problems','root'],['pairs','The proposed answer is not correct.'],
    ['problems','root'],['pairs',$good]],'reconciled');
verdictImport($q,[['problems',$refusals[0]],...$retry],null);
verdictImport($q,[['problems','root'],['pairs',$refusals[0]],...$retry],null);
verdictImport($q,[['problems','root'],['pairs',$refusals[0]],['problems','root'],['pairs',$refusals[1]]],null);
verdictImport($q,[['problems','root'],['pairs',$refusals[0]],['problems','root'],['pairs',$good]],'reconciled');
verdictImport($q,[['problems','root'],['pairs',$good]],'blind');
// Whole numerical answers use independent results even if the verdict is
// falsely positive. A contradictory first reading cannot be retried away.
$q=['type'=>'number','worksheetImport'=>true,'points'=>3,'sourcePage'=>1,'title'=>'Forces','sourceCheck'=>$source,
    'prompt'=>'Two perpendicular forces have magnitudes 3 N and 4 N. Find the resultant magnitude in N. ___','number'=>'5'];
$agree='The proposed answer matches the calculation.';
$unclear='I cannot confirm the result from the diagram.';
foreach (['The final value is 9 N.', 'The magnitude should be 9 N.',
    'The final result is 9 kg.', 'The key has the sign backwards. The magnitude should be -5 N.',
    'Solving gives 6 + 3 = 9 N.','The proposed answer of 5 N is incorrect.',
    'Force=3×3=9 N.', 'The correct force: 9 N.',
    'The second computation yields 9 N, not the proposed 5 N.'] as $contrary) {
    verdictImport($q,[['problems','5 N'],['pairs',$contrary]],null);
    verdictImport($q,[['problems','5 N'],['pairs',$unclear],['problems','5 N'],['pairs',$contrary]],null);
}
foreach (['The final answer is 5000 mN.','The first component is 3 N. The final magnitude is 5 N.'] as $correct)
    verdictImport($q,[['problems','5 N'],['pairs',$correct]],'blind');
foreach (['5','5 N','+5.0 newtons','5,000 mN','10/2 N','5.0e-3 kN',
    'The resultant magnitude is 5 N.','F = 5 N because the vectors are perpendicular.',
    "3² + 4² = 25.\nFinal answer: 5 N",'\\(\\boxed{5}\\)'] as $reported) {
    $ok=verdictImport($q,[['problems',$reported],['pairs',$agree]],'blind');
    verdictImport($q,[['problems','5 N'],['pairs',$unclear],['problems',$reported],['pairs',$agree]],'reconciled');
    $wrong=array_replace($q,['number'=>'9']);
    verdictImport($wrong,[['problems',$reported]],null);
    verdictImport($wrong,[['problems','9'],['pairs',$unclear],['problems',$reported]],null);
    foreach (['5','9',''] as $attempt) {
        $_POST=['qn0'=>$attempt];
        $raw=quiet(fn()=>stemStudioStandalone($DBH,$ok,19,true)->scoreQuestion(0)['raw']);
        $_POST=[];
        verdictAssert((float)$raw[0]===($attempt==='5'?1.:0.),'Incorrect numerical credit');
    }
}
foreach (['-5','5 J','5 n','5000 N','5.0000000000000001','5/0 N','F >= 5 N','5 N or 8 N',
    "5\nAnswer: 9","5\n5 - 2 = 3",'Final answer: 5; correction: 9.',
    '5 N (0.5 kN)','Final answer: 5 N, or 8 N if read backwards.',
    "First try 5 N.\nFinal answer: 8 N",'5 N?','3² + 4² = 25','F = 5 N; F = 8 N'] as $reported) {
    if (stemStudioWithheldEvidence(stemStudioEvidenceText($reported))) continue;
    verdictImport($q,[['problems',$reported]],null);
    verdictImport($q,[['problems','5'],['pairs',$unclear],['problems',$reported]],null);
}
verdictImport($q,[['problems','']],null);
$noComparison=static fn()=>throw new LogicException('Comparison scheduled after a scalar conflict');
foreach ([['6 N'],[]] as $first) verdictAssert(!stemStudioResolveSolutions([$q],[stemStudioBlindProblem($q,0)],
    $first,['5 N'],[],[],$noComparison),'The recheck ignored a missing or conflicting first result');

// The same number from a different row, column, unit or subtotal must
// not certify a table cell. Keep the original addresses and teacher keys.
$table=['worksheetImport'=>true,'type'=>'essay','points'=>2,'sourceCheck'=>$source,'sourcePage'=>1,
    'title'=>'Volume','tableCells'=>['650','260'],
    'prompt'=>"Complete the table. Add the two amounts.\nJar | Start (mL) | Added (mL) | End (mL)\nRed | 500 | 150 | ___\nBlue | 200 | 60 | ___"];
$table['referenceKey']=stemStudioTableReference(stemStudioSourceResponseTable($table['prompt']),$table['tableCells']);
$valid=['Red: 0.65 L','Blue: 200 mL + 60 mL = 260 mL.'];
$reviews=['Adding the two volumes gives 650 mL for the red jar.','The final answer is 260 mL.'];
verdictImport($table,[['problems',$valid],['pairs',$reviews]],'fields');
foreach (["Red: 650 mL.\nFinal volume: 650 L.",'Blue, End: 650 mL','Red, Added: 650 mL',
    "Red: 500 + 250 = 750.\nFinal answer: 650 mL.",
    "500 + 150 = 650.\nFinal answer: 150 mL."] as $bad)
    verdictImport($table,[['problems',[$bad,$valid[1]]]],null);
verdictImport($table,[['problems',$valid],['pairs',[$reviews[0],'The completed cell should be 60 mL.']]],null);

// Changing the header to a dropdown cannot suppress a numerical conflict.
foreach (['Hours','36 or 48','48 or 48.0'] as $heading) {
    $hours=array_replace($table,['title'=>'Work','tableCells'=>['48','36'],
        'prompt'=>"Complete the table. Each volunteer works 12 hours per week. Choose the total hours worked.\nVolunteer | Weeks | $heading\nFern | 4 | ___\nDean | 3 | ___"]);
    $hours['referenceKey']=stemStudioTableReference(stemStudioSourceResponseTable($hours['prompt']),$hours['tableCells']);
    $blind=['Fern: 48','Dean: 36'];
    if ($heading==='48 or 48.0') {
        verdictImport($hours,[['problems',$blind]],null);
        continue;
    }
    verdictImport($hours,[['problems',$blind],['pairs',[$agree,$agree]]],'fields');
    $hours['tableCells'][0]='36';
    $hours['referenceKey']=stemStudioTableReference(stemStudioSourceResponseTable($hours['prompt']),$hours['tableCells']);
    verdictImport($hours,[['problems',['Fern: 4 × 12 = 48. Final answer: 48.','Dean: 36']]],null);
    verdictImport($hours,[['problems',['Fern: 36','Dean: 36']],['pairs',['The correct answer is 48.',$agree]]],null);
}
verdictAssert(stemStudioDistinctQuantity(['answer'=>'2','accept'=>['2.0','200 cm']],'m'),'Equivalent amounts');
verdictAssert(!stemStudioDistinctQuantity(['answer'=>'2','accept'=>['3']],'m'),'Different amount in alternate');
verdictAssert(!stemStudioDistinctQuantity(['answer'=>'200 cm','options'=>['2 m','200 cm']],null),'Equivalent choices');

$buds=['type'=>'number','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,'title'=>'Data','sourceCheck'=>$source,
    'prompt'=>"Plant | Buds\nVine | 8\nFern | 13\nGive the buds for Fern.",'number'=>'13'];
verdictImport($buds,[['problems','The Fern row gives 13 buds.'],['pairs',$agree]],'blind');
foreach (['The Vine row gives 13 buds.','The Fern row gives 13 roots.','The Fern row gives 8 buds.'] as $bad)
    verdictImport($buds,[['problems',$bad]],null);
echo "$count evidence, short answer, recheck, teacher and native grading checks passed\n";
