<?php
// Offline only. Actual conversion, recovery, native compilation and scoring.
// The reader doubles agree even when a proposed answer is deliberately bad.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/studio_statistics.inc.php';

$checked=0;
function proofExpect(bool $ok,string $message): void {
    global $checked;
    ++$checked;
    if (!$ok) throw new RuntimeException($message);
}
function proofSlot(string $prompt,string $kind='value'): array {
    $row=['prompt'=>$prompt,'label'=>'1','directions'=>'','parts'=>[],'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>[['kind'=>$kind,'box'=>[]]]];
    $item=stemStudioInventoryQuestion($row,1,'Algebra',null);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    return $item;
}
function proofImport(string $prompt,?string $sample=null,array $other=[]): array {
    global $scenario;
    $scenario=['key'=>$sample??'792','reading'=>$sample??'792','verdict'=>'agree','blind'=>false,'reviewed'=>false];
    $trace=['pages'=>[]];
    if ($sample===null) $draft=['questions'=>[proofSlot($prompt)],'reviewNotes'=>''];
    else {
        $kind=$other ? ['Mc'=>['answers'=>array_map(static fn($v)=>['text'=>$v,'correct'=>$v===$sample],[$sample,...$other])]]:
            ['Short'=>['sample'=>$sample]];
        $trace['pages'][]=['page'=>1,'items'=>[],'warnings'=>[],'questions'=>[['label'=>'1','stem'=>$prompt,'kind'=>$kind]]];
        $draft=stemStudioConvertTrace('/unused',$trace,'Synthetic');
    }
    stemStudioCompleteKeys($draft);
    if ($other) stemStudioRestoreChoices($draft,$trace);
    stemStudioCheckImportedAnswers($draft,$trace,[]);
    $copy=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,48,JSON_THROW_ON_ERROR);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($copy))['questions'][0];
}

function proofReopened(array $item,string $tag): void {
    global $DBH;
    $item+=['worksheetImport'=>true,'points'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('e',64)]];
    foreach (['blind','fields','reconciled','calculation'] as $method) {
        $item['answerCheck']=$method;
        $item['answerSeal']=stemStudioAnswerSeal($item);
        $item['verified']=$item['answerVerified']=true;
        $job=['state'=>'ready','fingerprint'=>'demo','draft'=>['questions'=>[$item]]];
        $latest=stemStudioLatestImport($job,null)['conversion']['draft'];
        $normalized=stemStudioNormalizeDraft($job['draft']);
        foreach ([$latest,$normalized] as $copy) {
            $q=$copy['questions'][0];
            proofExpect(empty($q['verified']) && empty($q['answerVerified']) && empty($q['approved']),
                "$tag: stale $method approval");
            proofExpect(isset(stemStudioCheckDraft($DBH,$copy,true)[0]['error']),"$tag: compiled a bad key");
        }
        proofExpect(stemStudioHeldReceipt($item) && stemStudioImportRetryPlan($job,'demo')===[] &&
            !stemStudioReusableImport($job,'other'),"$tag: unsafe reuse");
        $job['draft']['questions'][0]['prompt'].=' Edited.';
        proofExpect(!stemStudioHeldReceipt($job['draft']['questions'][0]),"$tag: reused a changed prompt");
        $approved=stemStudioNormalizeDraft(['questions'=>[['approved'=>true]+$item]])['questions'][0];
        proofExpect(!empty($approved['approved']) && empty($approved['verified']),"$tag: lost an explicit decision");
    }
}

function proofScore(array $item,string $value,int $expected): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    foreach ([7,91] as $seed) {
        try {
            $_POST=['qn0'=>$value];
            $grade=quiet(fn()=>stemStudioStandalone($DBH,$q,$seed,true)->scoreQuestion(0));
        } finally { $_POST=[]; }
        proofExpect(empty($grade['errors']) && (float)$grade['raw'][0]===(float)$expected,'Unexpected credit for '.$value);
    }
}

// The source reader retained a single printed answer line. Keep the
// student box in that position through normalization and actual grading.
foreach ([
    ['Calculate. 1000 + 1000 = ___','2000'], ['Evaluate. 7 − 9 = [blank]','-2'],
    ['Calculate: −14 × 0 = ___','0'], ["Evaluate each expression.\n16 ÷ 4 = ___",'4'],
    ['Evaluate. 31 × 25 = ___','775'], ["Solve for x. 2x + 3 = 11\nx = ___",'4'],
    ["Solve each equation.\n−3a − 5 = 10\na = ___",'-5'],["Solve for r. -64r − 9374 = -10206\nr = ___",'13']
] as [$prompt,$key]) {
    $item=proofImport($prompt);
    proofExpect(!empty($item['verified']) && !empty($item['answerVerified']) && empty($item['approved']) &&
        $item['type']==='number' && $item['prompt']===$prompt && $item['number']===$key &&
        $item['tolerance']==='0' && !$scenario['blind'] && !$scenario['reviewed'],'Local result blank '.$prompt);
    $compiled=stemStudioCompileQuestion($item,true);
    proofExpect(substr_count($compiled['text'],'$answerbox')===1 &&
        str_contains($compiled['text'],'= <span>$answerbox</span>') &&
        !preg_match(STEM_STUDIO_BLANK,$compiled['text']),'Student response location '.$compiled['text']);
    proofScore($item,$key,1);
    proofScore($item,(string)((int)$key+1),0);
    proofScore($item,'',0);
    $item['number']=(string)((int)$key+1);
    proofExpect(stemStudioNumericConflict($item) && !stemStudioVerifiedArithmetic($item),'Stale result accepted');
}
foreach (['Calculate. 2 + ___ = ___','Calculate. 2 + 3 = ___ cm','Evaluate. 7 ÷ 2 = ___',
    'Calculate. 7 ÷ 0 = ___','Calculate. 1₂ + 3 = ___','Calculate. 3 x 8 = ___',
    'Calculate. 2 + 3 = ___ Explain.','Calculate. 2 + 3 = ___ ___','Evaluate. 2 + 3 ___',
    "Solve for x. 3x + 4 = 7\ny = ___","Solve for t. 3x + 4 = 7\nx = ___",
    "Solve for x. 2x − 3 = 0\nx = ___",'Solve for x. 2x + 3 = 4 x = ___',
    "Solve for e. 2e + 1 = 3\ne = ___","Solve for x. 0x + 3 = 3\nx = ___","Solve for x. 2x + 3 = 5\nx = ___\nShow all work."
] as $prompt) {
    $item=proofSlot($prompt);
    $before=$item;
    proofExpect(!stemStudioFillProvenValue($item) && $item===$before,'Unsupported result blank '.$prompt);
}
foreach ([['sourceCheck'=>[]],['sourceDetached'=>true],['responseLayout'=>null],['sourceWarning'=>'Check sign.'],
    ['approved'=>true],['parts'=>[]],['referenceKey'=>'7']] as $fields) {
    $item=$fields+proofSlot('Calculate. 4 + 3 = ___');
    proofExpect(!stemStudioFillProvenValue($item),'Ineligible result blank');
}

$linear='Solve the equation. 2(3r - 5) = 2r - 17';
$both='Solve the following equations (answers as fractions or decimals). 2(3r - 5) = 2r - 17';
$function='Evaluate each function. g(t) = 2t² − 3; find g(-4)';
$power='Evaluate each expression. −(4² − 9) × 3 + 5';
$ratio='Solve each equation. \(7-\frac{4k-3}{6}=9\)';
foreach ([
    [$linear,'-1.75','1.75'],[$both,'-1.75','1.75'],[$function,'29','35'],[$power,'-16','16'],
    [$ratio,'-2.25','2.25'],['Calculate. 84 ÷ (9 - 3) + (-5)^2','39','29'],
    ['Evaluate \(12\) + \(3\)','15','123'],['Calculate \(−24\) \div \(-4\)','6','-6'],
    ['Calculate \(14\) × \(-2\)','-28','28'],['Evaluate \(2\) − \(−1\)','3','1'],
    ['**Solve for w**: 3w − 4 = 11','5','4'],["**Solve each equation**:\n3w − 4 = 11",'5','4'],
    ["Solve each equation.\n−7 = q/12",'-84','84'],['Solve for z. z / -9 = 4','-36','36'],
    ['Solve the equation. \(-4 = k/−3\)','12','-12'],['Solve for t. t/5 = 0','0','5'],
    ['**Evaluate each function**: n(t)=3t²−1; find n(-2)','11','-13'],
    ['**Solve each proportion**: (3)/(x) = (9)/(12)','4','36'],
    ['Calculate. \(6^{2} - (4 + 5)\)','27','45'],['Solve each proportion. (2)/(3) = (8)/(n)','12','-12'],
    ['Evaluate each function. \(f(t)=|t-3|-2\); find \(f(-4)\)','5','-5'],
    ['Evaluate each function. \(f(x)=-3\cdot 5^{-x+2}-1\); find \(f(4)\)','-1.12','-1.2'],
] as [$prompt,$value,$trap]) {
    $item=proofImport($prompt);
    proofExpect($item['type']==='number' && $item['number']===$value && ($item['tolerance']??null)==='0' &&
        !empty($item['verified']) && empty($item['approved']) && !$scenario['blind'] && !$scenario['reviewed'] &&
        !isset($item['answerSeal']) && $item['prompt']===$prompt,'Unproved inventory answer for '.$prompt);
    proofScore($item,$value,1);
    proofScore($item,$trap,0);
    proofScore($item,(string)((float)$value+0.00001),0);
    $wrong=proofImport($prompt,$trap);
    proofExpect(empty($wrong['verified']) && empty($wrong['approved']) &&
        isset(stemStudioCheckDraft($DBH,['questions'=>[$wrong]],true)[0]['error']),
        'Wrong printed key accepted for '.$prompt);
    proofReopened(['prompt'=>$prompt,'type'=>'number','number'=>$trap],$prompt);
}
foreach (['t/0 = 3','t/−0 = 3','t/05 = 3','t/1 2 = 3','t/2 = 1 3','t/2.5 = 3','t/2 = 3.5',
    't/--3 = 4','t/2 = -+4','2/t = 4','t/u = 3','t/3 = 1/2','t/2/3 = 4','-t/3 = 4',
    '2t/3 = 4','t + 1/3 = 4','(t + 1)/3 = 4','t/3 + 1 = 4','t/3 = 4 = 5','u/3 = 4',
    't/3 = 4 kg','t/3 = 4. Show your work.','t/10000 = 4','t/2 = 10000'] as $body) {
    $item=proofSlot('Solve for t. '.$body);
    $before=$item;
    proofExpect(!stemStudioFillProvenValue($item) && $item===$before,'Unsafe ungrouped division '.$body);
}
$fraction=['worksheetImport'=>true,'type'=>'numfunc','variables'=>'x','expression'=>'-1/3',
    'prompt'=>'Calculate 1/6 − 1/2. Give your answer as a fraction in lowest terms.'];
proofExpect(!stemStudioNumericConflict($fraction),'A matching reduced-fraction key was held.');
foreach (['1/3','-2/6','-1/3 + 0','-0.3333'] as $wrong)
    proofExpect(stemStudioNumericConflict(['expression'=>$wrong]+$fraction),'Wrong or unreduced key passed.');
foreach (['-1.75','-7/4','r = -7/4','\(-\frac{7}{4}\)'] as $sample) {
    $item=proofImport($both,$sample);
    proofExpect($item['type']==='number' && !empty($item['verified']) && !isset($item['answerSeal']) &&
        $item['number']==='-1.75' && !$scenario['blind'],'Lost either allowed form for '.$sample);
    proofScore($item,'7/-4',1);
    proofScore($item,'-1.75',1);
    proofScore($item,'-1.75000000000000001',0);
}
foreach (['7/-4','(-7)/(4)','-1 3/4','−1.750','-175e-2','-175%','-\frac{7}{4}','r = -7/4','\(-7/4\)'] as $alias) {
    $item=proofImport($linear,'-1.75',[$alias,'7']);
    proofExpect(empty($item['verified']) && empty($item['approved']),'Two equivalent choices passed for '.$alias);
    proofReopened(['prompt'=>$linear,'type'=>'choices','correct'=>'-1.75','wrong1'=>$alias,'wrong2'=>'7'],$alias);
}
$choices=proofImport($linear,'-1.75',['1.75','-1.75001']);
proofExpect(!empty($choices['verified']) && $choices['type']==='choices','Distinct choices blocked');
statisticsScores($choices,['-1.75','1.75','-1.75001']);

foreach ([
    [$function,'g(4) = 29'], [$function,'q(-4) = 29'], [$function,'35'], [$linear,'x = -7/4'],
    [$power,'w = -16'], [$ratio,'k = 9/4'], [$ratio,'-2.25 kg'],
    ['Solve the equation. 7w + 6 = 5','-0.14285714'],['Calculate. 1/2 + 1/4','0.5'],
    ['Evaluate each function. p(z)=2z; find q(4)','8'],
    ['Evaluate each function. p(z)=z²; find p(3) and p(4)','9'],
    ['Solve the equation. 2(w+3) = 2w+7','6'],
    ['Calculate. \(4\)\(5\) - 9','36'],['Calculate \(12 + 3','15'],['Evaluate \(12 x -3\)','-36'],
    ['Calculate 1\(2 + 3\)','15'], ['Evaluate 2₃ + 4','27'],
    ['Calculate \(2^12\)','4096'],['Calculate \(2^12\) + \(1\)','4097'],
    ['Solve for w: 3w cm − 4 cm = 11 cm','4'],['Solve each equation. 3g - 6 = 18 cm','8'],
    ['Evaluate each expression. 2^3 + 3^2 = ___','25'],['Evaluate each expression. $2^3 + 3^2$','25'],
    ['Evaluate each expression. `2^3 + 3^2`','25'],["Section D:\nCalculate 12 x -2",'-24'],
    ['For each item, solve for w: 3w − 4 = 11','4'],['Solve for w: 3w − 4 = 11. Give only the value of w.','4'],
    ['Solve each equation. 3w − 4 = 11. Check your answer.','4'],['Solve for w: a) 3w − 4 = 11','4'],
    ['Calculate \(2\) \times \(3\) + \(4\)','10'],['Evaluate \(24\) \div \(0\)','0']
] as [$prompt,$key]) proofReopened(['prompt'=>$prompt,'type'=>'essay','referenceKey'=>$key],$prompt);

foreach ([
    ['Answer both questions.',$function,$linear,'29','-1.75'],
    ['Evaluate each function.','a) g(t)=2t² − 3; find g(-4)','b) h(x)=2x+3; find h(4)','29','11'],
    ['Calculate:','1) 14 + 3','2) 14 - 3','17','11'],
] as [$prompt,$first,$second,$left,$right]) {
    $item=['type'=>'multipart','worksheetImport'=>true,'prompt'=>$prompt,'parts'=>[
        ['type'=>'number','prompt'=>$first,'number'=>$left,'points'=>1,'tolerance'=>'0'],
        ['type'=>'number','prompt'=>$second,'number'=>$right,'points'=>1,'tolerance'=>'0']],'points'=>2];
    proofExpect(!stemStudioNumericConflict($item),'Correct part held');
    $item['parts'][1]['number']=$left;
    proofReopened($item,'Swapped response');
}
foreach ([['approved'=>true],['rubric'=>'Show your work'],['sourcePointsReview'=>true],['qid'=>4],
    ['referenceKey'=>'wrong'],['sourceWarning'=>'Check source'],['sourceCheck'=>[]],['tolerance'=>'0.1'],
    ['responseLayout'=>null],['responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'written','box'=>[]]],'figureBox'=>[]]]
] as $change) {
    $item=$change+proofSlot($power);
    $unchanged=$item;
    proofExpect(!stemStudioFillProvenValue($item) && $item===$unchanged,'Changed a constrained response');
}
echo "$checked independent source, equivalent answer, receipt, privacy and scoring checks passed.\n";
