<?php
// A word blank that is its own question gets the same "AI suggests, you
// approve" note as one among several. Real V2 endpoints, stand-in judge.
if (PHP_SAPI!=='cli') exit(2);
$word=static fn(string $prompt,string $key)=>['type'=>'string','points'=>1,'worksheetImport'=>true,'approved'=>true,
    'prompt'=>$prompt,'blankanswer'=>$key,'blankalt1'=>'','blankalt2'=>'',
    'answerVerified'=>false,'verified'=>false,'verification'=>''];
define('GRADEBOOK_FIXTURE_ITEMS',[
    $word('Is this caused by a dominant or recessive trait? ___','Dominant'),
    $word('Name the compound. ___','Sodium chloride')]);
putenv('STEM_TEST_JUDGE=same');
require __DIR__.'/stemstudio_gradebook.php';
putenv("STEM_TEST_JUDGE_LOG=$dir/judged.log");
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (questionsetid, response_hash, verdict, created,
    UNIQUE(questionsetid,response_hash))');
$DBH->exec('UPDATE imas_questions SET attempts=9');

function judged(): array {
    global $dir;
    return is_file("$dir/judged.log") ? file("$dir/judged.log",FILE_IGNORE_NEW_LINES) : [];
}
function record(): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT scoreddata,score FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,200]);
    $row=$read->fetch(PDO::FETCH_ASSOC);
    $read->closeCursor();
    $data=json_decode(gzuncompress($row['scoreddata']),true,64,JSON_THROW_ON_ERROR);
    return ['questions'=>$data['assess_versions'][0]['questions'],'score'=>(float)$row['score']];
}
// [raw, note state] of each try of one question.
function tries(int $qn): array {
    return array_map(static fn($t)=>[(float)$t['raw'],$t['aicheck']['state']??null],
        record()['questions'][$qn]['question_versions'][0]['tries'][0]??[]);
}
function answer(int $qn,string $text): void {
    $done=record()['questions'][$qn]['question_versions'][0]['tries'][0]??[];
    if (is_file($GLOBALS['dir'].'/judged.log')) unlink($GLOBALS['dir'].'/judged.log');
    $reply=gradebookRequest('scorequestion',200,200,['toscoreqn'=>json_encode([$qn=>[0]]),
        'verification'=>json_encode([$qn=>['regen'=>0,'tries'=>[count($done)]]]),
        'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500',"qn$qn"=>$text]);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Submission failed: '.json_encode($reply));
    gradebookCheck(!preg_match('/ai_checks|ai_pending|aicheck|suggested/',json_encode($reply)),'Student saw an AI note');
}
$started=gradebookRequest('startassess',200,200);
gradebookCheck(empty($started['error']),'Attempt did not start: '.json_encode($started));

// A slip earns nothing and waits for the teacher.
answer(0,'dominent');
gradebookCheck(judged()===['dominent'] && record()['score']===0.0 && tries(0)===[[0.0,'suggested']],
    'The slip was not noted: '.json_encode([judged(),record()['score'],tries(0)]));
$all=gradebookRequest('gbloadassess',80,200);
gradebookCheck(($all['ai_pending']['suggested']??0)===1 && ($all['ai_pending']['items'][0]['key']??null)==='0-0-0-0',
    'No suggestion for the teacher: '.json_encode($all['ai_pending']??null));
gradebookRequest('gbsave',80,200,['scores'=>json_encode(['0-0-0-0'=>1]),'feedback'=>'{}']);
gradebookCheck(record()['score']===1.0,'Approval did not give the point');

// The other choice and a chemical name are never sent.
answer(0,'recessive');
gradebookCheck(!judged() && (tries(0)[1]??null)===[0.0,null],'The other choice was judged');
answer(1,'sodium cloride');
gradebookCheck(!judged() && tries(1)===[[0.0,null]],'A chemical name was judged');
answer(0,'Dominant');
gradebookCheck(!judged() && (tries(0)[2]??null)===[1.0,null],'The exact answer was judged or lost');
echo "$checks standalone word suggestion checks passed\n";
