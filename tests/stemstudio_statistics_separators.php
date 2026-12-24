<?php
// Offline. Exercise the inventory, key writer, saved imports and native
// scorer. The test writer deliberately proposes the old misparsed answer.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
define('STEM_STUDIO_IMPORT_EXPIRY',2690);
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

function statsAssert(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
function stemStudioModel($instruction,$content,$task,$schema,$images): array {
    global $writerCalls,$writerAnswer;
    ++$writerCalls;
    return ['keys'=>[['index'=>0,'type'=>'number','answer'=>$writerAnswer]]];
}
function statsQuestion(string $prompt,string $proposed,bool $planned=true): array {
    global $writerCalls,$writerAnswer;
    $writerCalls=0;
    $writerAnswer=$proposed;
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>[],'kind'=>'none',
        'box'=>[],'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
    $item=stemStudioInventoryQuestion($row,1,'Statistics',null);
    statsAssert(is_array($item),'Failed to read statistics question');
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    if (!$planned) unset($item['responseLayout']);
    $draft=['questions'=>[$item],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    return $draft['questions'][0];
}
function statsScore(array $item,string $response): float {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    $_POST=['qn0'=>$response];
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    statsAssert(empty($result['errors']),'Could not score a synthetic response');
    return (float)$result['raw'][0];
}

foreach ([
    ['Find the mean of 1,250, 2,750.','250.75'],
    ['Calculate the median of 1,250, 2,750, 3,000.','2.5'],
    ['Find the range of 1,200, 1,450, 1,750.','749'],
    ['Find the mode of 1,200, 2,200, and 3,200.','200'],
    ['Find the mean of -1,250, -2,750.','249.25'],
    ['Find the mean of 1,000,2,000.','0.75'],
    ['Find the mean of 1,250.','125.5'],
    ['Find the mean of 1,5, 2,5.','3.25'],
    ['Calculate the mean of 1,5.','3'],
    ['Find the mean of 1.25, 2.75.','2'],
    ["Find the mean of 1\u{202f}250, 2\u{202f}750.",'2000'],
] as [$prompt,$proposed]) {
    foreach ([true,false] as $planned) {
        $item=statsQuestion($prompt,$proposed,$planned);
        statsAssert($writerCalls===1 && ($item['number']??null)===$proposed,
            'Expected a proposed key separate from the local calculation for '.$prompt);
        statsAssert(stemStudioIndependentNumber(stemStudioPlainProblem($prompt))===null &&
            empty($item['verified']) && !stemStudioVerifiedArithmetic($item),'Self-approved '.$prompt);
        // Old local calculations carry flags but no independent seal.
        $old=['verified'=>true,'answerVerified'=>true,'verification'=>'Verified']+$item;
        $job=['state'=>'ready','fingerprint'=>'test','draft'=>['title'=>'Numbers','questions'=>[$old]]];
        statsAssert(!stemStudioReusableImport($job,'test'),'Reused an ambiguous data set');
        $draft=stemStudioLatestImport($job,null)['conversion']['draft'];
        $saved=stemStudioNormalizeDraft($draft);
        foreach ([$draft,$saved] as $copy) {
            $q=$copy['questions'][0];
            statsAssert(!$q['verified'] && !$q['answerVerified'] && $q['number']===$proposed,
                'A stale result was restored or silently changed');
            try {
                stemStudioCompileQuestion($q,true);
                throw new RuntimeException('Assigned an ambiguous data set without review');
            } catch (InvalidArgumentException $error) {
                statsAssert(str_contains($error->getMessage(),'approve'),'Failure outside the review gate');
            }
        }
    }
}
foreach ([
    ['Find the mean of 1250, 2750.','2000'],
    ['Find the mean of 1, 250, 2, 750.','250.75'],
    ['Calculate the median of -1250, 2750, 3000.','2750'],
    ['Find the range of -750, -450, and 150.','900'],
    ['Find the mode of 2,2,3.','2'],
    ['Find the mean of -1,-2,-3.','-2'],
    ['Find the median of 13, 4, 11, 2, 17, 9.','10'],
    ['Find the mean of 2, 3.','2.5'],
] as [$prompt,$expected]) {
    $q=statsQuestion($prompt,'99');
    statsAssert(!$writerCalls && !empty($q['verified']) && $q['number']===$expected,
        'Unambiguous list lost exact verification for '.$prompt);
    statsAssert(statsScore($q,$expected)===1. && statsScore($q,'99')===0.,'Incorrect native score for '.$prompt);
}
echo "Ambiguous number separators, cache recovery, assignment gates and native statistics scores passed\n";
