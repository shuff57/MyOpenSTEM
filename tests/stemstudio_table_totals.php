<?php
// Synthetic worksheet traces exercise the real converter, assignment check,
// renderer and scorer offline. No site account, uploads or solver calls.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function totalCheck(bool $condition,string $reason): void {
    global $checks;
    if (!$condition) throw new RuntimeException($reason);
    ++$checks;
}
function totalTrace(string $stem,int|float|null $points): array {
    $q=['stem'=>$stem,'kind'=>['Short'=>['answer'=>'']]];
    if ($points!==null) $q['points']=$points;
    $trace=['pages'=>[['page'=>2,'warnings'=>[],'questions'=>[$q]]]];
    $draft=stemStudioConvertTrace(__DIR__,$trace,'Table');
    stemStudioPlanWorksheet($draft);
    $item=$draft['questions'][0];
    totalCheck(($item['sourceTablePoints']??false)===($points!==null),'Distinguish a supplied total from the default.');
    return $item;
}
function totalConvert(array $q,int $points): array {
    $draft=['questions'=>[$q]];
    stemStudioApplyTableKeys($draft);
    totalCheck(count($draft['questions'])===1,'A small response grid fits one native question.');
    $item=$draft['questions'][0];
    totalCheck($item['type']==='table' && $item['points']===$points,'Preserve the source total through assignment.');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR));
    stemStudioApplyTableKeys($saved);
    totalCheck($saved['questions'][0]['points']===$points,'Reopening the table must not reset its total.');
    return $saved['questions'][0];
}
function totalScore(array $q,array $weights,array $answers,float $points): void {
    global $DBH;
    $q['approved']=true;
    $saved=stemStudioNormalizeDraft(['questions'=>[$q]]);
    $check=stemStudioCheckDraft($DBH,$saved,true)[0];
    totalCheck(($check['scoredParts']??null)===count($weights) && $check['points']===$q['points'],
        'All answer boxes must be scored under one native question total.');
    $compiled=stemStudioCompileQuestion($saved['questions'][0],true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    totalCheck(empty($student['errors']) && array_map('intval',$student['weights'])===$weights &&
        !preg_match('/145|256|379|694|answeights/',$student['html']),'The student sees the table without keys or weights.');
    $previous=$_POST;
    try {
        $_POST=[];
        unset($_SESSION['choicemap']);
        foreach ($answers as $i=>$answer) $_POST['qn'.(1000+$i)]=$answer;
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        totalCheck(empty($score['errors']) && abs($compiled['points']*array_sum($score['scores'])-$points)<1e-8,
            'Student credit is the proportion of earned shares times the original total.');
    } finally {
        $_POST=$previous;
    }
}

$stem="Complete the table.\nSample | Height | Width\nExample | 5 | 9\nGrass | ___ | ___\nElm | ___ | ___";
$reply=[[3,3,'694'],[2,2,'145'],[3,2,'379'],[2,3,'256']];
$answers=['145','256','379','694'];
foreach ([[null,4],[1,1],[1.0,1],[3,3],[12,12]] as [$given,$expected]) {
    $original=totalTrace($stem,$given);
    $request=stemStudioKeyRequest($original,0);
    totalCheck($request['cellOrder']===[[2,2],[2,3],[3,2],[3,3]],'The example consumes no share.');
    $keyed=$original;
    stemStudioApplyCellKeys($keyed,$request,json_encode($reply));
    totalCheck($keyed['tableCells']===$answers,'Restore out-of-order keys by cell, before calculating credit.');
    stemStudioRecordCheck($keyed,'blind');
    $table=totalConvert($keyed,$expected);
    totalCheck($table['verified'] && !isset($table['referenceKey']) && !isset($table['tableCells']),
        'A valid independent check for these exact keys carries into the table.');
    totalScore($table,[1,1,1,1],['145','0','379','0'],$expected/2);
    $weighted=$table;
    $weighted['table']['rows'][2][2]['weight']=2;
    $weighted['table']['rows'][3][1]['weight']=3;
    $weighted['table']['rows'][3][2]['weight']=4;
    $weighted=stemStudioNormalizeDraft(['questions'=>[$weighted]])['questions'][0];
    totalCheck(!$weighted['verified'] && $weighted['points']===$expected,'Edited weights keep the total but need review.');
    totalScore($weighted,[1,2,3,4],['145','0','379','0'],$expected*0.4);

    // A duplicate and an omission are different problems. Recover the omitted
    // key only. The teacher still needs to supply the conflicting first key.
    $partial=$original;
    $omitted=null;
    stemStudioApplyCellKeys($partial,$request,json_encode([$reply[0],$reply[1],$reply[2],[2,2,'200']]),$omitted);
    $retry=stemStudioCellRetry($partial,$request,$omitted);
    totalCheck(($retry['cellOrder']??null)===[[2,3]],'Only an omitted address can be retried.');
    stemStudioApplyCellKeys($partial,$retry,json_encode([$reply[3]]));
    $repaired=totalConvert($partial,$expected);
    totalCheck(!$repaired['verified'] && $repaired['table']['rows'][2][1]['answer']==='' &&
        $repaired['table']['rows'][2][2]['answer']==='256','Keep the duplicate blank in its own cell.');
    $repaired['approved']=true;
    totalCheck(isset(stemStudioCheckDraft($DBH,['questions'=>[$repaired]],true)[0]['error']),
        'Approval alone cannot supply a missing key.');
    $repaired['table']['rows'][2][1]['answer']='145';
    totalScore($repaired,[1,1,1,1],$answers,$expected);
}

// Recorded drafts before the explicit-one marker used 1 as the placeholder.
foreach ([1=>4,7=>7] as $old=>$expected) {
    $legacy=$keyed;
    unset($legacy['sourceTablePoints']);
    $legacy['points']=$old;
    totalConvert($legacy,$expected);
}
$pairStem="Write the formula and name for each compound.\nIon | Chloride\nCalcium | ___\nIron(III) | ___";
foreach ([[null,4],[1,1],[3,3]] as [$given,$expected]) {
    $pair=totalTrace($pairStem,$given);
    $pair['tableCells']=['CaCl₂ — calcium chloride','FeCl3 — iron(III) chloride'];
    $pair['referenceKey']=stemStudioTableReference(stemStudioPromptTable($pairStem),$pair['tableCells']);
    $table=totalConvert($pair,$expected);
    totalCheck(count(stemStudioTableAnswerCells($table))===4,'Splitting a formula and name creates two boxes per row.');
}

// Equal-rate rows can be joined before solving. Unequal rates need the
// original rows until each answer is available and can carry its own share.
$rows=[];
foreach (['Grass'=>'145','Elm'=>'379'] as $name=>$key) {
    $rows[]=['type'=>'essay','points'=>1,'worksheetImport'=>true,'referenceKey'=>$key,
        'prompt'=>"Complete the table.\nSample | Height\n$name | ___"];
}
$rows[0]['points']=3;
$draft=['questions'=>$rows];
stemStudioMergeTableRows($draft);
totalCheck($draft['questions']===$rows,'Keep separate rows when their grading rates differ before solving.');
stemStudioMergeKeyedRows($draft);
totalCheck(count($draft['questions'])===1 && $draft['questions'][0]['points']===4,'Sum the printed totals when keyed rows join.');
totalScore($draft['questions'][0],[3,1],['145','0'],3);
$rows[0]['points']=100;
$draft=['questions'=>$rows];
stemStudioMergeKeyedRows($draft);
totalCheck($draft['questions']===$rows,'Keep distinct questions when a cell share would exceed the native limit.');
foreach ([false,true] as $printed) {
    $draft=['questions'=>[]];
    foreach (['Grass','Elm'] as $name) {
        $item=['type'=>'essay','points'=>1,'worksheetImport'=>true,
            'prompt'=>"Complete the table.\nSample | Height | Width\n$name | ___ | ___"];
        if ($printed) $item['sourceTablePoints']=true;
        $draft['questions'][]=$item;
    }
    stemStudioMergeTableRows($draft);
    totalCheck(count($draft['questions'])===1,'Equal-rate rows should still merge.');
    $merged=$draft['questions'][0];
    $merged['tableCells']=$answers;
    $merged['referenceKey']=stemStudioTableReference(stemStudioPromptTable($merged['prompt']),$answers);
    $item=totalConvert($merged,$printed?2:4);
    totalScore($item,[1,1,1,1],['145','256','0','0'],$printed?1:2);
}
$draft=['questions'=>[]];
foreach (['Calcium'=>'CaCl₂ — calcium chloride','Iron(III)'=>'FeCl3 — iron(III) chloride'] as $ion=>$key) {
    $draft['questions'][]=['type'=>'essay','worksheetImport'=>true,'points'=>$ion==='Calcium'?3:1,
        'prompt'=>"Write the formula and name for each compound.\nIon | Chloride\n$ion | ___",'referenceKey'=>$key];
}
stemStudioMergeKeyedRows($draft);
$joined=$draft['questions'][0];
totalCheck(count($draft['questions'])===1 && $joined['points']===5,
    'Preserve a three-point row and count two responses in the unmarked row.');
totalScore($joined,[3,3,2,2],['CaCl2','calcium chloride','',''],3);
echo "$checks worksheet table total, share and native scoring checks passed.\n";
