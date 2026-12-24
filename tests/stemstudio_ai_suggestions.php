<?php
// "AI suggests, you approve": the real V2 endpoints on SQLite with a stand-in
// judge. A meaning verdict never changes a score. It is noted on the try for
// the teacher, and only a gradebook override gives credit.
if (PHP_SAPI!=='cli') exit(2);
$rows=[['Function','Organelle'],
    ['packages proteins',['answer'=>'Golgi apparatus','accept'=>['Golgi body']]],
    ['makes ATP',['answer'=>'mitochondria']]];
define('GRADEBOOK_FIXTURE_ITEMS',[['type'=>'table','points'=>4,
    'prompt'=>'Name the organelle for each function.','table'=>['rows'=>$rows]]]);
putenv('STEM_TEST_JUDGE=same');
require __DIR__.'/stemstudio_gradebook.php';
putenv("STEM_TEST_JUDGE_LOG=$dir/judged.log");
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (questionsetid, response_hash, verdict, created,
    UNIQUE(questionsetid,response_hash))');
$DBH->exec('UPDATE imas_questions SET attempts=5');

function judge(string $mode): void { putenv("STEM_TEST_JUDGE=$mode"); }
function judged(): array {
    global $dir;
    return is_file("$dir/judged.log") ? file("$dir/judged.log",FILE_IGNORE_NEW_LINES) : [];
}
// A fresh attempt, with an empty verdict cache unless the test keeps it.
function restart(int $student=200,bool $keepVerdicts=false): void {
    global $DBH,$dir;
    $DBH->prepare('DELETE FROM imas_assessment_records WHERE userid=?')->execute([$student]);
    if (!$keepVerdicts) $DBH->exec('DELETE FROM imas_stem_cell_meaning');
    if (is_file("$dir/judged.log")) unlink("$dir/judged.log");
    gradebookRequest('startassess',$student,$student);
}
function record(int $student=200): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT scoreddata,score,status2 FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$student]);
    $row=$read->fetch(PDO::FETCH_ASSOC);
    $read->closeCursor();
    $data=json_decode(gzuncompress($row['scoreddata']),true,64,JSON_THROW_ON_ERROR);
    return ['data'=>$data,'version'=>$data['assess_versions'][0]['questions'][0]['question_versions'][0],
        'score'=>(float)$row['score'],'bits'=>(int)$row['status2']&6];
}
function store(array $data,int $student=200): void {
    global $DBH,$aid;
    $DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE assessmentid=? AND userid=?')
        ->execute([gzcompress(json_encode($data,JSON_THROW_ON_ERROR)),$aid,$student]);
}
// [raw, note state] of each try of one part.
function tries(int $part,int $student=200): array {
    return array_map(static fn($t)=>[(float)$t['raw'],$t['aicheck']['state']??null],
        record($student)['version']['tries'][$part]??[]);
}
// $answers is part => response; only those parts are submitted.
function submit(array $answers,int $student=200): array {
    $done=record($student)['version']['tries'];
    $post=['toscoreqn'=>json_encode([0=>array_keys($answers)]),
        'verification'=>json_encode([0=>['regen'=>0,'tries'=>[count($done[0]??[]),count($done[1]??[])]]]),
        'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500'];
    foreach ($answers as $part=>$answer) $post['qn'.(1000+$part)]=$answer;
    $reply=gradebookRequest('scorequestion',$student,$student,$post);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Submission failed: '.json_encode($reply));
    checkNoNotes($reply,'scorequestion');
    return $reply;
}
function checkNoNotes(array $reply,string $path): void {
    gradebookCheck(!preg_match('/ai_checks|ai_pending|aicheck|suggested/',json_encode($reply)),"Student saw an AI note: $path");
}
function teacherView(int $student=200): array {
    $all=gradebookRequest('gbloadassess',80,$student);
    return [$all['ai_pending']??['suggested'=>0,'failed'=>0,'items'=>[]],
        $all['assess_versions'][0]['questions'][0][0]['ai_checks']??[]];
}
function override(array $scores,int $student=200): float {
    $reply=gradebookRequest('gbsave',80,$student,['scores'=>json_encode($scores),'feedback'=>'{}']);
    gradebookCheck(empty($reply['error']),'Teacher save failed');
    return record($student)['score'];
}
function regrade(string $try,int $student=200): void {
    global $DBH,$aid,$cid;
    $info=new AssessInfo($DBH,$aid,$cid,false);
    $info->loadQuestionSettings('all',true,false);
    $record=new AssessRecord($DBH,$info,false);
    $record->loadRecord($student,false);
    $record->setTeacherInGb(true);
    $record->regradeQuestion(1,$try);
    $record->saveRecord();
}
$wrong=[0=>'dictyosome',1=>'powerhouse'];

// An always-"same" judge gives nothing.
restart();
submit($wrong);
$r=record();
gradebookCheck(judged()===array_values($wrong),'The live submission was not judged');
gradebookCheck($r['score']===0.0 && tries(0)===[[0.0,'suggested']] && tries(1)===[[0.0,'suggested']],
    'A suggestion earned credit or was not noted: '.json_encode([$r['score'],tries(0),tries(1)]));
gradebookCheck($r['bits']===2,'Record not flagged');
gradebookCheck(array_keys($r['version']['tries'][0][0]['aicheck'])===['state','hash'],'The note stores more than a state and hash');
[$pending,$checks_]=teacherView();
$first=['key'=>'0-0-0-0','part'=>0,'try'=>0,'state'=>'suggested','value'=>1,'override'=>null,'pending'=>true];
gradebookCheck($pending['suggested']===2 && $pending['failed']===0 && $checks_[0]===$first &&
    $pending['items'][0]===$first+['av'=>0,'qn'=>0,'qv'=>0],'Gradebook shape: '.json_encode([$pending,$checks_]));
foreach (['gbloadquestionver'=>[],'gbloadassessver'=>[]] as $endpoint=>$none) {
    $reply=gradebookRequest($endpoint,80,200);
    gradebookCheck(str_contains(json_encode($reply),'"ai_checks":[{"key":"0-0-0-0"'),"$endpoint lacks the notes");
}
foreach (['gbloadassess','gbloadquestionver','gbloadassessver','getscores','loadassess'] as $endpoint)
    checkNoNotes(gradebookRequest($endpoint,200,200),$endpoint);

// Approval gives the credit once; declining posts zero.
gradebookCheck(override(['0-0-0-0'=>1])===2.0,'Approval did not give the part');
gradebookCheck(override(['0-0-0-0'=>1])===2.0,'A second approval added credit');
[$pending,$checks_]=teacherView();
gradebookCheck($pending['suggested']===1 && $checks_[0]['override']===1 && $checks_[0]['pending']===false &&
    $checks_[1]['pending']===true && record()['bits']===2,'Approved note still pending');
gradebookCheck(override(['0-0-0-1'=>0])===2.0,'Declining changed the score');
gradebookCheck(teacherView()[0]['items']===[] && record()['bits']===0,'Decided notes still pending');

// Neither a re-score nor a later try removes an approval.
foreach (['first','last'] as $try) {
    regrade($try);
    gradebookCheck(record()['score']===2.0 && tries(0)===[[0.0,'suggested']] &&
        record()['version']['scoreoverride']==[1,0],"Regrade $try removed the approval");
}
submit([0=>'chloroplast']);
gradebookCheck(record()['score']===2.0,'A later try removed the approval');

// A verdict recorded earlier is a suggestion, never a score.
restart(201,true);
judge('throw');
submit($wrong,201);
gradebookCheck(!judged() && record(201)['score']===0.0 && tries(0,201)===[[0.0,'suggested']] &&
    tries(1,201)===[[0.0,'suggested']],'A cached verdict scored or was lost');

// Credit the old code gave survives only until the part is scored again.
function legacyCredit(): void {
    global $wrong;
    judge('same');
    restart();
    submit($wrong);
    $data=record()['data'];
    foreach ($data['assess_versions'][0]['questions'][0]['question_versions'][0]['tries'] as &$part) {
        $part[0]['raw']=1;
        unset($part[0]['aicheck']);
    }
    unset($part);
    store($data);
}
legacyCredit();
regrade('last');
gradebookCheck(record()['score']===0.0 && tries(0)===[[0.0,'suggested']] && record()['bits']===2,
    'Regrade kept AI credit or dropped it silently');
legacyCredit();
submit([1=>'chloroplast']);
gradebookCheck(tries(0)===[[0.0,'suggested']] && record()['score']===0.0,
    'A sibling submission kept AI credit or dropped it silently: '.json_encode(tries(0)));

// A failed or timed-out check is its own state.
judge('throw');
restart();
submit($wrong);
gradebookCheck(record()['score']===0.0 && tries(0)===[[0.0,'failed']] && record()['bits']===4,'Failure not noted');
[$pending]=teacherView();
gradebookCheck($pending['failed']===2 && $pending['suggested']===0,'Failures not listed');
regrade('last');
gradebookCheck(tries(0)===[[0.0,'failed']] && record()['bits']===4,'A re-score forgot the failed check');
submit([1=>'chloroplast']);
gradebookCheck(tries(0)===[[0.0,'failed']],'A sibling submission forgot the failed check');

// A site with AI checking off has nothing to note.
judge('off');
restart();
submit($wrong);
gradebookCheck(record()['score']===0.0 && tries(0)===[[0.0,null]] && record()['bits']===0,'AI off left a note');

// Exact and listed answers still score on their own.
judge('same');
restart();
submit([0=>'Golgi body',1=>'Mitochondria']);
gradebookCheck(record()['score']===4.0 && !judged() && tries(0)===[[1.0,null]] && record()['bits']===0,
    'Exact or listed answer changed');

// An exact answer on a later try settles the earlier suggestion.
judge('same');
restart();
submit([0=>'dictyosome']);
submit([0=>'Golgi apparatus']);
gradebookCheck(record()['score']===2.0 && teacherView()[0]['items']===[] && record()['bits']===0,
    'A credited part stayed pending');

// Only tries that count are listed. With scores shown during work every try
// counts; otherwise the last one replaces the earlier ones.
judge('mixed');
restart();
submit([0=>'dictyosome']);
submit([0=>'chloroplast']);
gradebookCheck(teacherView()[0]['items']===[],'A replaced answer was offered');
$DBH->exec("UPDATE imas_assessments SET showscores='during'");
[$pending]=teacherView();
gradebookCheck($pending['suggested']===1 && $pending['items'][0]['try']===0,'An earlier counted try was hidden');

// The value to post carries the penalty an exact answer would have had.
$DBH->exec("UPDATE imas_questions SET penalty='50'");
restart();
submit([0=>'chloroplast']);
submit([0=>'dictyosome']);
[$pending]=teacherView();
gradebookCheck($pending['items'][0]['try']===1 && $pending['items'][0]['value']===0.5,'Penalty: '.json_encode($pending));
gradebookCheck(override(['0-0-0-0'=>$pending['items'][0]['value']])===1.0,'Approved value differs from an exact answer');
$DBH->exec("UPDATE imas_questions SET penalty='0'");

// A changed key drops the suggestion made against the old one.
judge('same');
restart();
submit($wrong);
$edited=GRADEBOOK_FIXTURE_ITEMS[0];
$edited['table']['rows'][1][1]=['answer'=>'endoplasmic reticulum'];
$q=stemStudioCompileQuestion($edited,true);
$DBH->prepare('UPDATE imas_questionset SET control=?,qtext=? WHERE id=1')->execute([$q['control'],$q['text']]);
regrade('last');
gradebookCheck(tries(0)===[[0.0,null]] && tries(1)===[[0.0,'suggested']] && record()['score']===0.0,
    'A stale suggestion survived a key change: '.json_encode([tries(0),tries(1)]));
$q=stemStudioCompileQuestion(GRADEBOOK_FIXTURE_ITEMS[0],true);
$DBH->prepare('UPDATE imas_questionset SET control=?,qtext=? WHERE id=1')->execute([$q['control'],$q['text']]);

// Quiz mode: notes are keyed by attempt, including one that is not the
// scored attempt, and approving it gives the credit once.
$DBH->exec("ALTER TABLE imas_assessments ADD COLUMN keepscore DEFAULT 'best'");
$DBH->exec("UPDATE imas_assessments SET submitby='by_assessment', showscores='at_end', defregens=2");
judge('same');
restart();
// The quiz verification counts attempts where homework counts regenerations.
function submitAttempt(int $attempt,array $answers): void {
    $post=['toscoreqn'=>json_encode([0=>[0,1]]),'verification'=>json_encode([0=>['regen'=>$attempt,'tries'=>[0,0]]]),
        'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500','endattempt'=>'true',
        'qn1000'=>$answers[0],'qn1001'=>$answers[1]];
    $reply=gradebookRequest('scorequestion',200,200,$post);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Attempt failed: '.json_encode($reply));
    checkNoNotes($reply,'quiz scorequestion');
}
function attemptScores(): array {
    return array_map(static fn($a)=>(float)$a['score'],record()['data']['assess_versions']);
}
submitAttempt(0,['Golgi apparatus','powerhouse']);
gradebookRequest('startassess',200,200);
submitAttempt(1,$wrong);
gradebookCheck(attemptScores()===[2.0,0.0] && record()['score']===2.0 && record()['bits']===2,
    'Quiz attempts: '.json_encode([attemptScores(),record()['score']]));
[$pending]=teacherView();
$values=array_column($pending['items'],'value','key');
gradebookCheck(array_keys($values)===['0-0-0-1','1-0-0-0','1-0-0-1'],'Quiz keys: '.json_encode($pending));
gradebookCheck(override(['1-0-0-0'=>$values['1-0-0-0'],'1-0-0-1'=>$values['1-0-0-1']])===4.0 &&
    attemptScores()===[2.0,4.0],'Approving the unscored attempt: '.json_encode(attemptScores()));
foreach (['first','last'] as $try) {
    regrade($try);
    gradebookCheck(record()['score']===4.0 && attemptScores()===[2.0,4.0],"Quiz regrade $try removed the approval");
}
gradebookCheck(array_column(teacherView()[0]['items'],'key')===['0-0-0-1'],'The other attempt lost its note');
echo "$checks AI suggestion, approval and re-score checks passed\n";
