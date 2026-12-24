<?php
// Used only by tests/stemstudio_ai_gradebook.py: the real gradebook endpoints
// over a disposable SQLite class with a stand-in judge. One JSON request per
// input line, [actor, endpoint, query, data]. Actor 0 sets the class up.
if (PHP_SAPI!=='cli') exit(2);
$rows=[['Function','Organelle'],
    ['packages proteins',['answer'=>'Golgi apparatus']],
    ['makes ATP',['answer'=>'mitochondria']]];
$table=['type'=>'table','points'=>4,'prompt'=>'Name the organelle for each job.','table'=>['rows'=>$rows]];
define('GRADEBOOK_FIXTURE_ITEMS',[$table,
    ['type'=>'essay','points'=>2,'prompt'=>'Explain why a muscle cell has many mitochondria.','rubric'=>'Explains | 2'],
    $table]);
putenv('STEM_TEST_JUDGE=same');
require dirname(__DIR__,2).'/stemstudio_gradebook.php';
putenv("STEM_TEST_JUDGE_LOG=$dir/judged.log");
$DBH->exec('CREATE TABLE imas_stem_cell_meaning (questionsetid, response_hash, verdict, created,
    UNIQUE(questionsetid,response_hash))');
$DBH->exec('UPDATE imas_questions SET attempts=5');
$DBH->exec("UPDATE imas_assessments SET showscores='during', scoresingb='immediately'");

function request(string $endpoint,int $actor,array $post=[]): array {
    $reply=gradebookRequest($endpoint,$actor,200,$post);
    if (!empty($reply['error']) || !empty($reply['scoreerrors'])) {
        throw new RuntimeException("$endpoint: ".json_encode($reply));
    }
    return $reply;
}
// $answers is question number => part => response.
function submit(array $answers,int $attempt,bool $end): void {
    foreach ($answers as $qn=>$parts) {
        $record=request('startassess',200);
        $post=['toscoreqn'=>json_encode([$qn=>array_keys($parts)]),
            'verification'=>json_encode([$qn=>['regen'=>$attempt,
                'tries'=>array_map(static fn($p)=>$p['try'],$record['questions'][$qn]['parts'])]]),
            'lastloaded'=>(string)((time()-2)*1000),'timeactive'=>'1500'];
        foreach ($parts as $part=>$answer) $post['qn'.($qn===1?$qn:($qn+1)*1000+$part)]=$answer;
        request('scorequestion',200,$post);
    }
    if ($end) request('endassess',200);
}

while (($line=fgets(STDIN))!==false) {
    [$actor,$endpoint,$query,$data]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    $response=['ok'=>true];
    if ($actor===0 && $endpoint==='homework') {
        // One part the AI would accept, one it could not judge, and a second
        // table with two suggestions. The essay waits as hand-graded work.
        submit([0=>[0=>'dictyosome']],0,false);
        putenv('STEM_TEST_JUDGE=throw');
        submit([0=>[1=>'powerhouse']],0,false);
        putenv('STEM_TEST_JUDGE=same');
        submit([1=>[0=>'They need a lot of energy.'],2=>[0=>'golgi stack thing',1=>'energy factory']],0,false);
    } else if ($actor===0 && $endpoint==='quiz') {
        // Attempt 1 is exact and scored. Attempt 2 is the near miss.
        $DBH->exec("ALTER TABLE imas_assessments ADD COLUMN keepscore DEFAULT 'best'");
        $DBH->exec("UPDATE imas_assessments SET submitby='by_assessment', showscores='at_end', defregens=2");
        submit([0=>[0=>'Golgi apparatus',1=>'mitochondria']],0,true);
        submit([0=>[0=>'dictyosome',1=>'mitochondria']],1,true);
    } else if ($actor===0 && $endpoint==='viewonlytutor') {
        $DBH->exec('UPDATE imas_assessments SET tutoredit=0');
        symlink("$root/includes/checkdata.php","$dir/includes/checkdata.php");
    } else {
        $allowed=['gbloadassess','gbloadassessver','gbloadquestionver'];
        if ($actor===80) $allowed[]='gbsave';
        // the student's own taking screen
        if ($actor===200) array_push($allowed,'loadassess','startassess','scorequestion','autosave',
            'getscores','endassess','savework');
        if (!in_array($actor,[80,81,200],true) || !in_array($endpoint,$allowed,true)
            || ($query['cid']??'')!=='3' || ($query['aid']??'')!=='44') exit(2);
        $response=json_decode(gradebookWire($endpoint,$actor,$query,$data),false,64,JSON_THROW_ON_ERROR);
    }
    echo json_encode($response,JSON_THROW_ON_ERROR),"\n";
    fflush(STDOUT);
}
