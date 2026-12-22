<?php
// php tests/stemstudio_context_recovery.php — synthetic imports, no provider.
// An old wrapper already contains the givens. Only the student-facing
// reference can be localized, and the new wording always needs review.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function contextAssert(bool $ok,string $label): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($label);
}
function contextSeal(array $draft): array {
    foreach ($draft['questions'] as &$row) $row['answerSeal']=stemStudioAnswerSeal($row);
    return $draft;
}
function contextPair(string $request,string $context='A cart rolls at 14 m/s for 6 seconds. How far does it roll?'): array {
    $base=['worksheetImport'=>true,'type'=>'essay','sourcePage'=>3,'sourceLabel'=>'Motion · Page 3',
        'approved'=>false,'answerCheck'=>'blind','verified'=>true,'answerVerified'=>true,'verification'=>'Old check'];
    $origin=['title'=>'Page 3 · 2b','points'=>2,'prompt'=>$context,'referenceKey'=>'PRIVATE distance 84 m']+$base;
    $item=['title'=>'Page 3 · 3','points'=>5,'referenceKey'=>'PRIVATE speed change 102 m',
        'prompt'=>"Context from exercise 2b (for reference only)\n".$context."\n\nQuestion\n".$request,
        'sourceWarning'=>'Check the reference to another problem and include its required information here.',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('d',64)]]+$base;
    return contextSeal(['title'=>'Motion','questions'=>[$origin,$item]]);
}
function contextUnchanged(array $draft,string $label): void {
    $original=$draft;
    stemStudioRecoverExerciseContexts($draft);
    contextAssert($draft===$original,$label);
}

foreach (['In problem 2b','In QUESTION #2b','in exercise 2b'] as $citation) {
    $request=$citation.', how far would the cart roll at 17 m/s?';
    $draft=contextPair($request);
    [$prior,$old]=$draft['questions'];
    $expected=str_replace($citation,ucfirst($citation)===$citation?'In the context above':'in the context above',$request);
    // A fresh conversion localizes the same phrase, without changing the
    // historical wrapper used as the attribution in a recovered document.
    $new=[$prior,array_replace($old,['prompt'=>$request])];
    stemStudioLinkExercises($new);
    contextAssert(str_ends_with($new[1]['prompt'],"\n\nQuestion\n".$expected),'Reader and recovery disagree');
    $recovered=stemStudioRecoverWorksheetFields($draft);
    [$unchanged,$q]=$recovered['questions'];
    contextAssert($unchanged===$prior && count($recovered['questions'])===2 &&
        $q['prompt']===str_replace($request,$expected,$old['prompt']),'Changed the context, order or attribution');
    foreach (['title','sourceLabel','sourcePage','referenceKey','type','points'] as $key)
        contextAssert($q[$key]===$old[$key],'Lost '.$key);
    contextAssert(!$q['approved'] && !$q['verified'] && !$q['answerVerified'] && $q['verification']==='' &&
        !array_intersect(['answerSeal','answerCheck','sourceCheck'],array_keys($q)) &&
        str_contains($q['sourceWarning'],'givens') && !stemStudioDependsOnProblem($q),'Review was bypassed');
    $normalized=stemStudioNormalizeDraft($recovered);
    $again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($normalized),true)));
    contextAssert($again===$normalized && $normalized['questions'][1]===$q,'Reopening changed the recovered row');
    $check=stemStudioCheckDraft($DBH,$normalized,true);
    contextAssert(isset($check[1]['error']) && str_contains($check[1]['error'],'approve'),'Assigned without teacher review');
    $q['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    contextAssert(!isset($check['error']) && str_contains($check['html'],'context above') &&
        str_contains($check['html'],'14 m/s') && str_contains($check['html'],'17 m/s') &&
        !str_contains($check['html'],'PRIVATE'),'Native preview lost the givens or exposed a private reference');
}

$request='In problem 2b, how far would the cart roll at 17 m/s?';
$base=contextPair($request);
[$prior,$item]=$base['questions'];
foreach ([
    [$item],[$item,$prior],[$prior,$prior,$item],[$prior,$item,$item],
    [$prior,['title'=>$prior['title'],'sourcePage'=>3,'sourceLabel'=>$prior['sourceLabel']],$item],
] as $rows) contextUnchanged(['questions'=>$rows],'Missing, late or ambiguous source');
contextUnchanged(['published'=>[7,8]]+$base,'Published snapshot');
contextUnchanged(['sourceLinks'=>[]]+$base,'Linked draft');
contextUnchanged([],'Missing draft');
contextUnchanged(['questions'=>[]],'Empty draft');
foreach ([0,1] as $index) {
    foreach (['answerSeal','answerCheck'] as $key) {
        $bad=$base;
        unset($bad['questions'][$index][$key]);
        contextUnchanged($bad,'Missing '.$key);
    }
    foreach (['prompt','referenceKey'] as $key) {
        $bad=$base;
        $bad['questions'][$index][$key].=' edited';
        contextUnchanged($bad,'Stale signature');
    }
    foreach (['qid'=>42,'rubric'=>'Written rubric','approved'=>true,'diagram'=>['id'=>'native-wave'],
        'worksheetImport'=>false,'sourceLabel'=>'Other · Page 3','sourcePage'=>4,'sourceWarning'=>'Needs review',
        'points'=>0,'referenceKey'=>'','hintNotes'=>'Teacher note','responseLayout'=>['fields'=>[]]] as $key=>$value) {
        $bad=$base;
        $bad['questions'][$index][$key]=$value;
        contextUnchanged(contextSeal($bad),'Protected field '.$key);
    }
}
foreach (['A cart moves. How far does it roll?','A cart moves at 14 m/s. Find the distance.',
    'A cart moves at 14 m/s for ___ seconds at 6 pm.','The 14 m/s cart in question 5 moves for 6 s.',
    'Read the chart to find the distance for 6 s at 14 m/s.','A cart travels for 6 s at 14 m/s. Answer: 84 m.',
    'Measure the time in steps 1 and 2.','Find the speed after 2 min and 4 s. Distance unspecified.'] as $context)
    contextUnchanged(contextPair($request,$context),'Unusable or unsafe context');
foreach (['Use your result in problem 2b to estimate the speed.', 'In question 2b, use the graph above.',
    'In exercise 2b, how far? Also see problem 8.', 'How does the cart in problem 2b compare to #4?',
    'In problem 2b, how far? In problem 2b, how long?', 'In problem 1, what is the distance?',
    'Using problem 2b, find the speed.', 'In problem 2b, find the distance ___.',
    'What is twice the distance calculated in problem 2b?', 'Find the speed in problem 2b, part A.'] as $request)
    contextUnchanged(contextPair($request),'Ambiguous request');
$bad=$base;
$bad['questions'][0]['prompt'].=' One more condition.';
contextUnchanged(contextSeal($bad),'Context differs despite two valid signatures');
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
contextUnchanged($base,'Rotated secret');
unset($CFG['GEN']['filesigsecret']);
contextUnchanged($base,'Unsigned installation');
echo "$checks signed worksheet context recovery checks passed\n";
