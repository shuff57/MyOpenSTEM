<?php
// Synthetic inventory and local model doubles. Even unanimous readers
// must not override a mixed number or resolve malformed adjacency.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/studio_statistics.inc.php';

$checks=0;
function fractionBoundaryCheck(bool $ok,string $message): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($message);
}
function fractionBoundaryImport(string $prompt,string $trap): array {
    global $scenario;
    $scenario=['key'=>$trap,'reading'=>$trap,'verdict'=>'agree','blind'=>false,'reviewed'=>false];
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>[],'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
    $item=stemStudioInventoryQuestion($row,1,'Fractions',null);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    $draft=['questions'=>[$item],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(
        json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR)));
}
function fractionBoundaryStale(string $prompt,array $fields): void {
    global $DBH;
    $q=$fields+['worksheetImport'=>true,'prompt'=>$prompt,'title'=>'Fraction','points'=>1,'sourcePage'=>1,
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)],'answerCheck'=>'blind'];
    $q['answerSeal']=stemStudioAnswerSeal($q);
    $q['verified']=$q['answerVerified']=true;
    $q['verification']='Verified';
    $draft=['questions'=>[$q]];
    $job=['state'=>'ready','fingerprint'=>'same-file','draft'=>$draft];
    $latest=stemStudioLatestImport($job,null)['conversion']['draft'];
    $normal=stemStudioNormalizeDraft($draft);
    $refresh=$draft;
    stemStudioRefreshRetiredResults($refresh);
    fractionBoundaryCheck(stemStudioHeldReceipt($q) && stemStudioImportRetryPlan($job,'same-file')===[],
        'Lost local reuse of a signed answer for '.$prompt);
    fractionBoundaryCheck($q['answerSeal']!==null && !stemStudioVerifiedArithmetic($q) &&
        isset(stemStudioCheckDraft($DBH,$normal,true)[0]['error']),'Accepted a signed wrong key for '.$prompt);
    foreach ([$normal,$latest,$refresh] as $stage) {
        $item=$stage['questions'][0];
        fractionBoundaryCheck(empty($item['verified']) && empty($item['answerVerified']) && empty($item['approved']) &&
            $item['prompt']===$prompt && array_intersect_key($item,$fields)===$fields,'Stale flags or changed answer for '.$prompt);
    }
    $draft['questions'][0]['approved']=true;
    $manual=stemStudioNormalizeDraft($draft)['questions'][0];
    fractionBoundaryCheck(!empty($manual['approved']) && empty($manual['verified']) &&
        array_intersect_key($manual,$fields)===$fields,'Changed a teacher decision for '.$prompt);
}

$mixed='Calculate. \(2\frac{1}{2} + \frac{1}{2}\)';
foreach ([
    [$mixed,'3/1','11'],
    ['Calculate. \(-2\frac{1}{2} + \frac{1}{2}\)','-2/1','-10'],
    ['Calculate. \(2 \frac{1}{2} + \frac{1}{2}\).','3/1','11'],
    ['Find each sum. \(2\,\frac{1}{3}+2\frac{1}{3}\)','14/3','14'],
    ['Calculate. \(2\frac{1}{2} + \frac{1}{2} + 1\frac{1}{2}\)','9/2','33/2'],
    ['Calculate. \(1\dfrac{1}{4} + 2\tfrac{1}{2}\)','15/4','53/4'],
    ['Calculate. \(2\frac{2}{3}\cdot 3\)','8/1','22'],
    ['Calculate. \(2·\frac{1}{2}\)','1/1','21/2'],
    ['Calculate. \(2⋅\frac{1}{2}\)','1/1','21/2'],
    ['Evaluate each expression. \(2\frac{3}{4}\div 1\frac{1}{2}\)','11/6','23/22'],
    ['Calculate. \(\frac{1}{2}+\frac{1}{2}\)','1/1','2'],
    ['Calculate. 2 1/2 + 1/2','3/1','11'],
    ['Find each difference. 2 (1)/(2) - (-(1)/(2))','3/1','11'],
    ['Evaluate each expression. (-(1)/(2)) × (-4)','2/1','-2'],
] as [$prompt,$expected,$trap]) {
    $draft=fractionBoundaryImport($prompt,$trap);
    $q=$draft['questions'][0];
    fractionBoundaryCheck(!$scenario['blind'] && !$scenario['reviewed'] && $q['prompt']===$prompt &&
        !empty($q['verified']) && empty($q['approved']) && ($q['expression']??null)===$expected &&
        stemStudioVerification($q)==='Exact fraction','Incorrect local fraction for '.$prompt);
    fractionBoundaryCheck(!isset(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),'Preflight failed for '.$prompt);
    $compiled=stemStudioCompileQuestion($q,true);
    $preview=stemStudioRender($DBH,$compiled,7,true,false);
    fractionBoundaryCheck(empty($preview['errors']) && str_contains($preview['html'],'name="qn0"'),
        'Missing student expression field for '.$prompt);
    foreach ([[$expected,1.],[$trap,0.],['',0.]] as [$value,$want]) {
        $post=['qn0'=>$value];
        try {
            $_POST=$post;
            $grade=quiet(fn()=>stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0));
        } finally {$_POST=[];}
        fractionBoundaryCheck(empty($grade['errors']) && (float)$grade['raw'][0]===$want,'Native score for '.$prompt);
    }
    fractionBoundaryStale($prompt,['type'=>'numfunc','variables'=>'x','expression'=>$trap]);
}

foreach ([
    '2(1)/(2) + 1/2','2(-(1)/(2)) + 1/2','(1)/(2)3 + 1/2','\frac{1}{2}3 + 1/2',
    '2\frac{3}{2} + 1/2','2\frac{1}{0} + 1/2','2\frac{1}{2}\frac{1}{3} + 1/2',
    '2.\frac{1}{2} + 1/2','2.5\frac{1}{2} + 1/2','2\frac{1}{2}3 + 1/2','1/2 - (1/3 - 1/4)',
] as $body) fractionBoundaryCheck(stemStudioFractionProblem($body)===null,'Joined or regrouped '.$body);
foreach ([
    'Calculate. \(2(1)/(2) + 1/2\)','Calculate. \(\frac{1}{2}3 + 1/2\)',
    'Calculate. \(2\frac{1}{2}\frac{1}{3} + 1/2\)','Calculate. \(2.\frac{1}{2} + 1/2\)',
    'Calculate. \(2\)\(1\) + 1/2',
] as $prompt) {
    $draft=fractionBoundaryImport($prompt,'11');
    fractionBoundaryCheck(empty($draft['questions'][0]['verified']) &&
        isset(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),'Unclear adjacency passed for '.$prompt);
    fractionBoundaryStale($prompt,['type'=>'number','number'=>'11']);
}
fractionBoundaryStale($mixed,['type'=>'number','number'=>'11']);
fractionBoundaryStale($mixed,['type'=>'essay','referenceKey'=>'11']);
fractionBoundaryStale($mixed,['type'=>'choices','correct'=>'11','wrong'=>'3']);
echo "$checks fraction operand, saved answer, preview and native checks passed.\n";
