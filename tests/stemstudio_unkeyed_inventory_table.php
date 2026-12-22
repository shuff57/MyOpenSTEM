<?php
// Offline synthetic inventory. Use a typed drawing with a stand-in ID. No
// stored image, page reader, model credentials or live assessment is needed.
if (PHP_SAPI!=='cli') exit(2);
// The inventory worker can encounter a table before loading the assignment
// verifier. An unconfigured worker must simply decline to sign the grid.
require_once __DIR__.'/../includes/worksheetinventory.php';
require_once __DIR__.'/../includes/worksheettableblocks.php';
if (stemStudioInventoryGridSeal([])!==null) throw new RuntimeException('Unexpected unsigned grid seal.');
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function gridOriginCheck(bool $pass,string $why): void {
    global $checks;
    ++$checks;
    if (!$pass) throw new RuntimeException($why);
}
function gridOriginQuestion(string $prompt): array {
    $q=['title'=>'Page 3 · 2','type'=>'essay','points'=>1,'worksheetImport'=>true,
        'verified'=>false,'answerVerified'=>false,'sourcePage'=>3,'sourceLabel'=>'Samples · Page 3','prompt'=>$prompt];
    $spec=stemStudioTableDrawing($prompt);
    if (!$spec) throw new RuntimeException('Expected a drawing fixture.');
    $q['diagram']=['id'=>'studio-'.str_repeat('b',64),'source'=>$spec['id'],'params'=>$spec['params'],'alt'=>'Worksheet figure · 2'];
    $seal=stemStudioInventoryGridSeal($q);
    if ($seal!==null) $q['sourceGridSeal']=$seal;
    return $q;
}
function gridOriginReopen(array $q): array {
    $draft=['questions'=>[$q]];
    stemStudioApplyTableKeys($draft);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $next=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    stemStudioApplyTableKeys($next);
    $next=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($next));
    gridOriginCheck($next['questions']===$draft['questions'] && count($next['questions'])===1,'Unstable table on reopen.');
    return $next['questions'][0];
}
function gridOriginStudent(array $q,string $tag,int $auto): void {
    global $DBH;
    $draft=stemStudioNormalizeDraft(['questions'=>[$q]]);
    $check=stemStudioCheckDraft($DBH,$draft,true)[0];
    gridOriginCheck(($check['scoredParts']??null)===$auto,'Unexpected automatic scoring count.');
    $compiled=stemStudioCompileQuestion($draft['questions'][0],true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    gridOriginCheck(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
        preg_match_all('/\bname="qn1\d{3}"/',$student['html'])===3,'Missing student fields or disclosed key.');
    $payload=json_encode([$compiled,$student],JSON_THROW_ON_ERROR);
    gridOriginCheck(!str_contains($payload,'sourceGridSeal') && !str_contains($payload,$tag),'Private source tag in compiled output.');
}

$body="\nTrial | Initial | Final | Change\nDemo | 30 | 35 | 5\nA | 11 | ___ | 4\nB | ___ | 17 | 9\nC | 22 | 22 | ___";
$stem='Complete the table. The demo row is a worked example.'.$body;
$q=gridOriginQuestion($stem);
$tag=$q['sourceGridSeal'];
$plan=stemStudioResponsePlan($q);
gridOriginCheck(count($plan)===3 && $tag!==stemStudioAnswerSeal($q),'Source identity is not an answer seal.');
foreach ([false,true] as $audit) {
    $input=$q;
    if ($audit) $input['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
    $t=gridOriginReopen(array_reverse($input,true));
    gridOriginCheck($t['type']==='table' && $t['points']===3 && stemStudioResponsePlan($t)===$plan,
        'Keyless source lost its independent response fields.');
    gridOriginCheck($t['table']['rows'][1]===['Demo','30','35','5'] &&
        $t['table']['sourceRows']===['first'=>2,'last'=>4,'examples'=>1],'Lost worked example or row identity.');
    gridOriginCheck(!array_intersect_key($t,array_flip(['diagram','answerSeal','answerCheck','sourceGridSeal','sourceCheck','referenceKey'])) &&
        empty($t['verified']) && empty($t['answerVerified']) && empty($t['approved']) && !empty($t['sourceWarning']),
        'A missing key must not gain approval, an answer seal or a redundant drawing.');
    gridOriginCheck(stemStudioImportSummary(['questions'=>[$t]])===
        ['questions'=>1,'fields'=>3,'keyed'=>0,'missingTableKeys'=>3],'Missing-key report miscounted blank cells.');
    foreach ([false,true] as $approval) {
        $attempt=['approved'=>$approval]+$t;
        $check=stemStudioCheckDraft($DBH,['questions'=>[$attempt]],true)[0];
        gridOriginCheck(isset($check['error']),'Unresolved answers must block assignment even after approval.');
    }
}
foreach ($t['table']['rows'] as &$row) foreach ($row as &$cell) if (is_array($cell)) {
    gridOriginCheck($cell===['answer'=>''],'An unkeyed field gained an answer.');
    $cell['grading']='written';
}
unset($row,$cell);
gridOriginStudent(['approved'=>true]+$t,$tag,0);
gridOriginStudent(['approved'=>true,'sourceGridSeal'=>$tag]+$t,$tag,0);
$t['table']['rows'][2][2]=['answer'=>'15','grading'=>'number','tolerance'=>'0'];
gridOriginStudent(['approved'=>true]+$t,$tag,1);
// The established, independently checked route must still accept a complete
// writer response in any order, without carrying over the temporary tag.
$keyed=$q;
stemStudioApplyCellKeys($keyed,stemStudioKeyRequest($keyed,0),json_encode([[4,4,'0'],[2,3,'15'],[3,2,'8']]));
stemStudioRecordCheck($keyed,'blind');
$accepted=gridOriginReopen($keyed);
gridOriginCheck($accepted['type']==='table' && !empty($accepted['verified']) && !isset($accepted['sourceGridSeal']),
    'The independently checked table lost its verified status.');
gridOriginStudent($accepted,$tag,3);

$legacy=$q;
unset($legacy['sourceGridSeal']);
gridOriginCheck(stemStudioTableBlocks($legacy)===null && count(stemStudioTableTransfer($legacy)['blocks'])===1,
    'The teacher must choose whether to convert an older essay.');
foreach ([['sourceGridSeal'=>str_repeat('a',64)],['sourceGridSeal'=>[$tag]],['sourceGridSeal'=>stemStudioAnswerSeal($q)],
    ['title'=>'A different question'],['sourcePage'=>4],['sourceLabel'=>'Other page'],['points'=>3],
    ['referenceKey'=>'Check explanations'],['answerCheck'=>'blind'],['answerSeal'=>$tag],['approved'=>true],
    ['verified'=>true],['sourceWarning'=>'Review'],['rubric'=>'Accept reasoning'],['hintNotes'=>'Hint'],
    ['qid'=>22],['pin'=>['x'=>2,'y'=>2]],['variants'=>'2,3'],['responseLayout'=>['fields'=>[]]],
    ['prompt'=>str_replace('11','12',$stem)],['prompt'=>str_replace('Initial | Final','Final | Initial',$stem)],
    ['diagram'=>['id'=>'other']+$q['diagram']],['diagram'=>['alt'=>'Edited']+$q['diagram']],
    ['diagram'=>['markup'=>['version'=>1]]+$q['diagram']],['diagram'=>['params'=>[]]+$q['diagram']]] as $edit) {
    gridOriginCheck(stemStudioTableBlocks($edit+$q)===null,'Stale provenance after edit to '.array_key_first($edit));
}
$replacement=gridOriginQuestion(str_replace('A | 11','A | 10',$stem));
gridOriginCheck(stemStudioTableBlocks(['sourceGridSeal'=>$tag]+$replacement)===null,'Tag replayed against a different grid.');
foreach ([null,'short',random_bytes(32)] as $secret) {
    $original=$CFG['GEN']['filesigsecret'];
    $CFG['GEN']['filesigsecret']=[$secret];
    gridOriginCheck(stemStudioTableBlocks($q)===null,'Missing or rotated signer trusted an old source tag.');
    if (!$secret || strlen($secret)<16) gridOriginCheck(gridOriginQuestion($stem)===$legacy,'Unsigned inventory issued a tag.');
    $CFG['GEN']['filesigsecret']=$original;
}
foreach (['Study this example.','Example only.','Use the table to explain the trend.','Do not fill in the table.',
    'Complete the table and explain your reasoning.','Complete the table. Which trial changed most?',
    'Complete the table. Leave trial C blank.','Complete each paragraph.','Fill in the chart only if instructed.',
    'Complete the table. For reference only.','Complete the table. The C row is an example.',
    'Complete the table. Then draw a chart.',''] as $words) {
    gridOriginCheck(stemStudioTableBlocks(gridOriginQuestion($words.$body))===null,'Incidental chart became a graded task.');
}
foreach ([['B |','A |'],['Change','Final'],['B | ___','B | '],['C | 22','C | ___ kg'],['C | 22','C | ?'],
    ['Change','Final or Initial'],['A | 11','___ | 11'],['A | 11','Example | 11']] as [$from,$to]) {
    gridOriginCheck(stemStudioTableBlocks(gridOriginQuestion(str_replace($from,$to,$stem)))===null,
        'An ambiguous row, column or field became a graded task.');
}
$single="\nSample | Speed (m/s)\nNorth | a. ___\nWest | b. ___";
foreach (['Fill in the empty cells.',"Complete each sample's speed.",'Complete the missing values. Round to the nearest tenth.',
    'Fill in all the blanks in the table below.'] as $words) {
    $table=stemStudioTableBlocks(gridOriginQuestion($words.$single))[0]['table']??[];
    gridOriginCheck(($table['rows'][1][1]??null)===['answer'=>'','label'=>'a.'] &&
        ($table['rows'][2][1]??null)===['answer'=>'','label'=>'b.'],'Lost printed blank labels.');
}
echo "$checks unkeyed inventory table checks passed.\n";
