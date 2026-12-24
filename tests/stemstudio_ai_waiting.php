<?php
// Where a pending AI check shows up besides the gradebook view: the teacher's
// "Work to grade" list and counts (includes/stemprogress.php), the student's
// neutral "awaiting grade" flag, and the same points to approve from every
// gradebook endpoint. Real V2 endpoints on SQLite, stand-in judge.
if (PHP_SAPI!=='cli') exit(2);
$rows=[['Function','Organelle'],
    ['packages proteins',['answer'=>'Golgi apparatus']],
    ['makes ATP',['answer'=>'mitochondria']]];
define('GRADEBOOK_FIXTURE_ITEMS',[
    ['type'=>'table','points'=>4,'prompt'=>'Name the organelle.','table'=>['rows'=>$rows]],
    ['type'=>'essay','points'=>2,'prompt'=>'Explain.','rubric'=>'Explains | 2']]);
putenv('STEM_TEST_JUDGE=same');
require __DIR__.'/stemstudio_gradebook.php';
require_once "$root/includes/stemprogress.php";
putenv("STEM_TEST_JUDGE_LOG=$dir/judged.log");
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (questionsetid, response_hash, verdict, created,
    UNIQUE(questionsetid,response_hash))');
$DBH->exec('UPDATE imas_questions SET attempts=5');
$DBH->exec('CREATE TABLE imas_courses (id,itemorder)');
gradebookRow($DBH,'imas_courses',['id'=>$cid,'itemorder'=>serialize([])]);
$DBH->exec('UPDATE imas_students SET locked=0'); // the roster query compares with a number

function judge(string $mode): void { putenv("STEM_TEST_JUDGE=$mode"); }
function restart(int $student=200): void {
    global $DBH;
    $DBH->prepare('DELETE FROM imas_assessment_records WHERE userid=?')->execute([$student]);
    $DBH->exec('DELETE FROM imas_stem_cell_meaning');
    gradebookRequest('startassess',$student,$student);
}
function stored(int $student=200): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT scoreddata,status2 FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$student]);
    $row=$read->fetch(PDO::FETCH_ASSOC);
    $read->closeCursor();
    return ['data'=>json_decode(gzuncompress($row['scoreddata']),true),'bits'=>(int)$row['status2']&6];
}
// $answers is part => response for question $qn.
function submit(array $answers,int $student=200,int $qn=0): array {
    $done=stored($student)['data']['assess_versions'][0]['questions'][$qn]['question_versions'];
    $done=end($done);
    $tries=$qn===0?[count($done['tries'][0]??[]),count($done['tries'][1]??[])]:[count($done['tries'][0]??[])];
    $post=['toscoreqn'=>json_encode([$qn=>array_keys($answers)]),
        'verification'=>json_encode([$qn=>['regen'=>0,'tries'=>$tries]]),
        'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500'];
    foreach ($answers as $part=>$answer) $post['qn'.($qn===0?1000+$part:$qn)]=$answer;
    $reply=gradebookRequest('scorequestion',$student,$student,$post);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Submission failed: '.json_encode($reply));
    return $reply;
}
function grade(array $scores,int $student=200,array $feedback=[]): void {
    $reply=gradebookRequest('gbsave',80,$student,['scores'=>json_encode($scores),
        'feedback'=>$feedback?json_encode($feedback):'{}']);
    gradebookCheck(empty($reply['error']),'Teacher save failed');
}
// uid => "question@attempt" list, from the same function the pages use.
function waiting(?int $student=null): array {
    global $cid,$aid;
    $out=[];
    foreach (stemWaiting($cid,$student)[$aid]??[] as $uid=>$items)
        $out[$uid]=array_values(array_unique(array_map(static fn($i)=>$i['qn'].'@'.$i['attempt'],$items)));
    return $out;
}
$wrong=[0=>'dictyosome',1=>'powerhouse'];

// Exact answers: nothing waits, and a record with no AI flag is never opened.
// A record that can't be unpacked would raise an error if it were.
restart(201);
submit([0=>'Golgi apparatus',1=>'mitochondria'],201);
gradebookCheck(waiting()===[] && stored(201)['bits']===0,'Exact answers are waiting');
$DBH->exec("UPDATE imas_questionset SET qtype='multipart' WHERE id=2");
$saved=$DBH->query("SELECT scoreddata FROM imas_assessment_records WHERE userid=201")->fetchColumn(0);
$handGraded=$DBH->query('SELECT qtype,control FROM imas_questionset WHERE id=2')->fetch(PDO::FETCH_ASSOC);
$DBH->exec("UPDATE imas_questionset SET qtype='number',control='' WHERE id=2");
$DBH->exec("UPDATE imas_assessment_records SET scoreddata=x'00' WHERE userid=201");
gradebookCheck(stemHandGradedAids($cid)===[] && waiting()===[] && stemWaitingList($cid)===[],
    'A record with no AI flag was opened');
$DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE userid=201')->execute([$saved]);

// A suggestion reaches the list, the counts and the next-student link, even
// though the assessment has no hand-graded question type.
restart(200);
submit($wrong);
gradebookCheck(stored()['bits']===2 && waiting()===[200=>['0@0']] && waiting(200)===[200=>['0@0']] &&
    waiting(201)===[],'Suggestion not waiting: '.json_encode(waiting()));
$list=stemWaitingList($cid);
gradebookCheck(count($list)===1 && $list[0]['uid']===200 && $list[0]['questions']===[1] &&
    str_contains(stemWaitingUrl($cid,$list[0]),'uid=200&from=waiting'),'List: '.json_encode($list));
$groups=stemGroups($cid,[$aid],stemRoster($cid))[$aid];
gradebookCheck($groups['grade']===[200],'Class count: '.json_encode($groups['grade']));
// A comment alone decides nothing; scores do, and zero is a decision.
grade([],200,['0-0-0'=>'Check your spelling.']);
gradebookCheck(waiting()===[200=>['0@0']],'A comment cleared the suggestion');
grade(['0-0-0-0'=>1]);
gradebookCheck(waiting()===[200=>['0@0']],'One decision cleared both parts');
grade(['0-0-0-1'=>0]);
gradebookCheck(waiting()===[] && stemWaitingList($cid)===[],'Decided parts still waiting');

// A failed check waits too, and a score for the whole assignment settles it.
judge('throw');
restart();
submit($wrong);
gradebookCheck(stored()['bits']===4 && waiting()===[200=>['0@0']],'Failed check not waiting');
grade(['gen'=>3]);
gradebookCheck(waiting()===[],'An assignment score left it waiting');
judge('same');

// A later exact answer settles it. With a retry penalty the suggestion is
// still worth more, so the student stays on the list.
restart();
submit([0=>'dictyosome']);
submit([0=>'Golgi apparatus']);
gradebookCheck(stored()['bits']===0 && waiting()===[],'An exact retry is still waiting');
$DBH->exec("UPDATE imas_questions SET penalty='50' WHERE id=1");
$DBH->exec("UPDATE imas_assessments SET showscores='during'");
restart();
submit([0=>'dictyosome']);
submit([0=>'Golgi apparatus']);
gradebookCheck(stored()['bits']===2 && waiting()===[200=>['0@0']],'A better suggestion was dropped');
$DBH->exec("UPDATE imas_questions SET penalty='0' WHERE id=1");

// The student is told it waits for the teacher, in the words used for any
// hand-graded answer, and learns nothing else. The teacher's parts are unmarked.
restart();
$reply=submit($wrong);
gradebookCheck(($reply['questions'][0]['parts'][0]['req_manual']??null)===true,'No waiting flag on submit');
// While the gradebook holds scores back there is no zero to explain.
gradebookCheck(!str_contains(json_encode(gradebookRequest('gbloadassess',200,200)),'"req_manual":true'),
    'Flag shown while the gradebook holds scores');
$DBH->exec("UPDATE imas_assessments SET scoresingb='immediately'");
// loadquestion and startassess need a live session the fixture doesn't route;
// getscores and the gradebook endpoints serve the same question objects.
foreach (['getscores','gbloadassess','gbloadquestionver'] as $endpoint) {
    $body=json_encode(gradebookRequest($endpoint,200,200));
    gradebookCheck(!preg_match('/ai_checks|ai_pending|aicheck|suggested/',$body),"Student saw an AI note: $endpoint");
    gradebookCheck(str_contains($body,'"req_manual":true'),"Student not told: $endpoint");
}
// No wrong mark sits beside "not graded yet"; the teacher still sees one.
$marked=static function (int $actor): bool {
    $body=json_encode(gradebookRequest('gbloadquestionver',$actor,200));
    return str_contains($body,'redx') || str_contains($body,'ansred');
};
gradebookCheck(!$marked(200),'A waiting part is marked wrong for the student');
gradebookCheck($marked(80),'The teacher lost the mark');
$teacher=gradebookRequest('gbloadassess',80,200);
gradebookCheck(!str_contains(json_encode($teacher),'"req_manual":true'),'Teacher part marked hand graded');
grade(['0-0-0-0'=>1,'0-0-0-1'=>0]);
gradebookCheck(!str_contains(json_encode(gradebookRequest('gbloadassess',200,200)),'"req_manual":true'),
    'Student still told after the decision');
$DBH->exec("UPDATE imas_assessments SET showscores='never'");
restart();
$reply=submit($wrong);
gradebookCheck(!str_contains(json_encode($reply),'"req_manual":true'),'Flag shown while scores are hidden');

// An extension without penalty: every gradebook endpoint offers the same points.
foreach (['exceptionpenalty','exceptionpenaltyinterval'] as $column)
    $DBH->exec("ALTER TABLE imas_assessments ADD COLUMN $column INTEGER DEFAULT 0");
$DBH->exec('UPDATE imas_assessments SET exceptionpenalty=50,enddate='.(time()-3600));
gradebookRow($DBH,'imas_exceptions',['userid'=>200,'assessmentid'=>$aid,'itemtype'=>'A','startdate'=>1,
    'enddate'=>time()+3600,'islatepass'=>0,'is_lti'=>0,'exceptionpenalty'=>0,'exceptionpenaltyinterval'=>0,
    'exceptionpenaltyscope'=>'both','manualexceptionend'=>null,'waivereqscore'=>0,'timeext'=>0,'attemptext'=>0]);
restart();
submit($wrong);
$values=[
    gradebookRequest('gbloadassess',80,200)['assess_versions'][0]['questions'][0][0]['ai_checks'][0]['value'],
    gradebookRequest('gbloadquestionver',80,200)['ai_checks'][0]['value'],
    gradebookRequest('gbloadassessver',80,200)['questions'][0][0]['ai_checks'][0]['value']];
gradebookCheck($values===[1,1,1],'Extension ignored: '.json_encode($values));
$DBH->exec('DELETE FROM imas_exceptions');
$DBH->exec('UPDATE imas_assessments SET exceptionpenalty=0,enddate=2000000000');

// An answer on an older version of a homework question still waits.
$DBH->exec('UPDATE imas_questions SET regen=3');
restart();
submit($wrong);
gradebookRequest('loadassess',200,200);
$record=stored()['data'];
$versions=&$record['assess_versions'][0]['questions'][0]['question_versions'];
$versions[]=['qid'=>$versions[0]['qid'],'seed'=>7,'tries'=>[]];
unset($versions);
$DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE userid=200')
    ->execute([gzcompress(json_encode($record))]);
gradebookCheck(waiting()===[200=>['0@0']],'Older version dropped: '.json_encode(waiting()));

// A quiz attempt that isn't the scored one is listed with its attempt number.
$DBH->exec("ALTER TABLE imas_assessments ADD COLUMN keepscore DEFAULT 'best'");
$DBH->exec("UPDATE imas_assessments SET submitby='by_assessment', showscores='at_end', defregens=2");
restart();
function submitAttempt(int $attempt,array $answers): void {
    $post=['toscoreqn'=>json_encode([0=>[0,1]]),'verification'=>json_encode([0=>['regen'=>$attempt,'tries'=>[0,0]]]),
        'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500','endattempt'=>'true',
        'qn1000'=>$answers[0],'qn1001'=>$answers[1]];
    $reply=gradebookRequest('scorequestion',200,200,$post);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Attempt failed: '.json_encode($reply));
}
submitAttempt(0,['Golgi apparatus','mitochondria']);
gradebookRequest('startassess',200,200);
submitAttempt(1,$wrong);
$list=stemWaitingList($cid);
gradebookCheck(waiting()===[200=>['0@1']] && $list[0]['attempt']===1 &&
    str_ends_with(stemWaitingUrl($cid,$list[0]),'&av=1'),'Second attempt: '.json_encode($list));

// The student's score screens are told which scores still wait, so that work
// nobody has graded is not shown as a zero.
$DBH->exec("UPDATE imas_assessments SET scoresingb='immediately'");
$seen=gradebookRequest('getscores',200,200);
gradebookCheck(empty($seen['prev_attempts'][0]['waiting']) && ($seen['prev_attempts'][1]['waiting']??null)===true &&
    ($seen['scored_attempt']['waiting']??null)===true,'Waiting attempt not flagged: '.json_encode($seen['prev_attempts']??$seen));
grade(['1-0-0-0'=>0,'1-0-0-1'=>0]);
$seen=gradebookRequest('getscores',200,200);
gradebookCheck(!str_contains(json_encode([$seen['prev_attempts'],$seen['scored_attempt']]),'waiting'),
    'A graded zero is still flagged as waiting');

// Hand-graded questions are found as before, with or without AI checks.
$DBH->exec("UPDATE imas_assessments SET submitby='by_question', showscores='never', defregens=1");
$DBH->exec("UPDATE imas_questionset SET qtype='essay',control='' WHERE id=2");
judge('off');
restart();
submit([0=>'My explanation'],200,1);
gradebookCheck(stored()['bits']===0 && waiting()===[200=>['1@0']],'Essay not waiting: '.json_encode(waiting()));
grade([],200,['0-1-0'=>'Seen.']);
gradebookCheck(waiting()===[200=>['1@0']] && count(stemWaitingList($cid))===1 &&
    stemGroups($cid,[$aid],stemRoster($cid))[$aid]['grade']===[200],'A comment cleared a hand-graded answer');
grade(['0-1-0-0'=>0]);
gradebookCheck(waiting()===[] && stemWaitingList($cid)===[] &&
    stemGroups($cid,[$aid],stemRoster($cid))[$aid]['grade']===[],'A scored zero still waits');
judge('same');
restart();
submit([0=>'My explanation'],200,1);
submit($wrong);
gradebookCheck(waiting()===[200=>['0@0','1@0']],'Both kinds: '.json_encode(waiting()));

// A written answer alone, turned in: flagged until the teacher scores it.
$DBH->exec("UPDATE imas_assessments SET submitby='by_assessment', showscores='at_end', scoresingb='immediately'");
restart();
$reply=gradebookRequest('scorequestion',200,200,['toscoreqn'=>json_encode([1=>[0]]),
    'verification'=>json_encode([1=>['regen'=>0,'tries'=>[0]]]),'lastloaded'=>(string)((time()-2)*1000),
    'timeactive'=>'1500','endattempt'=>'true','qn1'=>'My explanation']);
gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Essay failed: '.json_encode($reply));
$seen=gradebookRequest('getscores',200,200);
gradebookCheck(($seen['scored_attempt']['waiting']??null)===true && ($seen['prev_attempts'][0]['waiting']??null)===true,
    'Essay attempt not flagged: '.json_encode($seen['scored_attempt']??$seen));
grade(['0-1-0-0'=>0]);
$seen=gradebookRequest('getscores',200,200);
gradebookCheck(empty($seen['scored_attempt']['waiting']),'A scored essay is still flagged');

// A comment with no score grades nothing: the gradebook, the counts and the student pages keep it waiting,
// and the student reads the comment.
restart();
$reply=gradebookRequest('scorequestion',200,200,['toscoreqn'=>json_encode([1=>[0]]),
    'verification'=>json_encode([1=>['regen'=>0,'tries'=>[0]]]),'lastloaded'=>(string)((time()-2)*1000),
    'timeactive'=>'1500','endattempt'=>'true','qn1'=>'My explanation']);
gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Essay failed: '.json_encode($reply));
grade([],200,['0-1-0'=>'Say more.']);
$seen=gradebookRequest('getscores',200,200);
gradebookCheck(waiting()===[200=>['1@0']] && ($seen['scored_attempt']['waiting']??null)===true &&
    ($seen['prev_attempts'][0]['waiting']??null)===true,'A comment stopped an essay waiting');
$view=gradebookRequest('gbloadassess',200,200);
$shown=$view['assess_versions'][$view['scored_version']??0]['questions'][1][0];
gradebookCheck(($shown['parts'][0]['req_manual']??null)===true && str_contains($shown['feedback']??'','Say more.') &&
    $shown['status']==='attempted','Commented essay as the student sees it: '.json_encode($shown));
grade(['0-1-0-0'=>1]);
$seen=gradebookRequest('getscores',200,200);
$view=gradebookRequest('gbloadassess',200,200);
$shown=$view['assess_versions'][$view['scored_version']??0]['questions'][1][0];
gradebookCheck(waiting()===[] && empty($seen['scored_attempt']['waiting']) && empty($seen['prev_attempts'][0]['waiting']) &&
    empty($shown['parts'][0]['req_manual']) && str_contains($shown['feedback']??'','Say more.'),
    'A scored essay with a comment still waits');
echo "$checks AI waiting-list, student flag and extension checks passed\n";
