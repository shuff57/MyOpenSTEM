<?php
// Real local V2 endpoints, synthetic users, and a disposable assessment database.
if (PHP_SAPI!=='cli') exit(2);
$segment=['type'=>'figurepoints','prompt'=>'Select the matching intervals.','points'=>3,
    'labels'=>'ABCDEF','scoring'=>'segment','targets'=>[[1,2],[3,1]],
    'graph'=>['mode'=>'segments','pick'=>'many',
        'x'=>['label'=>'Time (s)','min'=>0,'max'=>12,'step'=>1,'divisions'=>2],
        'y'=>['label'=>'Height (m)','min'=>0,'max'=>20,'step'=>2,'divisions'=>2],
        'vertices'=>[[0,0],[2,2],[4,2],[6,4],[8,4],[10,10]]]];
$single=['graph'=>['pick'=>'one']+$segment['graph'],'targets'=>[[2,1]],'scoring'=>'all','points'=>2]+$segment;
$strict=['targets'=>[[1,1],[2,1]],'scoring'=>'all','points'=>5]+$segment;
$heavy=['labels'=>'ABCDEFGHIJKL','points'=>100,
    'graph'=>['vertices'=>array_map(static fn($i)=>[$i,$i%2],range(0,11))]+$segment['graph'],
    'targets'=>array_map(static fn($i)=>[$i,$i===11?1:100],range(1,11))]+$segment;
define('GRADEBOOK_FIXTURE_ITEMS',[$segment,$single,$strict,$heavy]);
require __DIR__.'/stemstudio_gradebook.php';
$DBH->exec('UPDATE imas_questions SET attempts=2 WHERE id IN (1,2,4)');

// The optional browser driver sends only form data. Start a fresh V2
// request for every action and again to restore the answer from storage.
if (($argv[1]??'')==='--browser') {
    while (($line=fgets(STDIN))!==false) {
        [$action,$data]=json_decode($line,true,16,JSON_THROW_ON_ERROR);
        if (!in_array($action,['startassess','autosave','scorequestion'],true)) exit(2);
        $result=gradebookRequest($action,200,200,$data);
        gradebookCheck(empty($result['error']) && empty($result['warning']) && empty($result['scoreerrors']) &&
            ($action!=='autosave' || ($result['autosave']??'')==='done'),'Browser request failed: '.$action);
        $reload=$action==='startassess'?$result:gradebookRequest('startassess',200,200);
        $q=$reload['questions'][0];
        gradebookCheck(!isset($q['jsparams']['ans']) && !isset($q['rawscore']) &&
            !str_contains($q['html'],'autoshowans'),'Exposed unreleased grade');
        $out=['html'=>$q['html'],'js'=>array_column($q['jsparams']['scripts'],1),'params'=>$q['jsparams'][0],
            'session'=>array_intersect_key($q,array_flip(['try','tries_max','regen','parts','answeights','usedautosave']))];
        if ($q['try']>0) {
            $history=gradebookRequest('gbloadquestionver',80,200,[],0);
            $out['teacher']=['answers'=>$history['other_tries'][0],'raw'=>$history['rawscore']];
        }
        echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
        fflush(STDOUT);
    }
    exit;
}

function segmentAutoForm(array $values,array $prior=[]): array {
    $parts=$verification=$active=$loaded=[];
    $post=[];
    foreach ($values as $i=>$value) {
        $post['qn'.$i]=$value;
        $parts[$i]=[0];
        $verification[$i]=['regen'=>0,'tries'=>[$prior[$i]??0]];
        $active[$i]=100;
        $loaded[$i]=(time()-1)*1000;
    }
    return $post+['autosave-tosaveqn'=>json_encode($parts),'autosave-verification'=>json_encode($verification),
        'autosave-timeactive'=>json_encode($active),'autosave-lastloaded'=>json_encode($loaded)];
}

function segmentSessionView(array $q,int $n,string $value,int $tries,?float $raw=null,bool $reveal=false): void {
    global $items;
    $html=$q['html'];
    gradebookCheck(empty($q['errors']) && $q['try']===$tries && $q['parts'][0]['try']===$tries &&
        $q['tries_max']===($n===2?1:2) && $q['exact_completion']===true,'Lost attempt state for question '.$n);
    gradebookCheck(str_contains($html,'name="qn'.$n.'"') && str_contains($html,'value="'.$value.'"'),
        'Changed saved answer on question '.$n);
    $scripts=$q['jsparams']['scripts']??[];
    gradebookCheck(count($scripts)===1 && preg_match('/window\.figuresegmentsStart\.apply\(null,(\[.*\])\);/',$scripts[0][1],$match),
        'Missing native segment setup');
    $args=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
    $graph=figuresegmentsmodel($items[$n]['labels'],$items[$n]['graph'])['public'];
    gradebookCheck($args===[$args[0],$n,$items[$n]['labels'],$graph] && str_contains($html,'id="'.$args[0].'"'),
        'Student graph or answer field does not match the original graph');
    $packet=json_encode($q,JSON_THROW_ON_ERROR);
    gradebookCheck(!isset($q['jsparams']['ans']) && !preg_match('/figuresegments(?:key|credit)|\\$goal|\"targets\"|\"scoring\"/',$packet),
        'Hidden scoring data in public question');
    preg_match('/<span id="ans\d+" class="hidden">([^<]+)</',$html,$answer);
    gradebookCheck(trim($answer[1]??'')===($reveal?stemStudioSegmentAnswer($items[$n]):'') &&
        str_contains($html,'class="autoshowans"')===$reveal,'Incorrect answer-release state');
    if ($raw===null) {
        gradebookCheck(!isset($q['score']) && !isset($q['rawscore']) && !isset($q['parts'][0]['rawscore']) &&
            !isset($q['gbscore']) && in_array($q['status'],['unattempted','attempted'],true) &&
            !preg_match('/\b(?:ansyel|ansred|ansgrn)\b/',$html),'Exposed a withheld grade');
    } else {
        $points=round($raw*$q['points_possible'],2);
        gradebookCheck($q['status']===($raw==1?'correct':($raw>0?'partial':'incorrect')) &&
            (float)$q['rawscore']===$raw && (float)$q['parts'][0]['rawscore']===$raw && (float)$q['score']===$points &&
            (float)$q['gbrawscore']===$raw && (float)$q['gbscore']===$points,'Wrong credit on question '.$n);
    }
}

function segmentHistory(int $actor,int $learner,array $attempts,?array $raw,bool $show): void {
    $record=gradebookRequest('gbloadassess',$actor,$learner);
    $version=$record['assess_versions'][0];
    $total=0;
    foreach ($attempts as $n=>$history) {
        $answer=$history[count($history)-1];
        foreach ([$version['questions'][$n][0],gradebookRequest('gbloadquestionver',$actor,$learner,[],$n)] as $q) {
            gradebookCheck($q['other_tries']===[$history],'Changed attempt history');
            segmentSessionView($q,$n,$answer,count($history),$raw[$n]??null,$show);
        }
        if ($raw!==null) $total+=round($raw[$n]*$q['points_possible'],2);
    }
    gradebookCheck($raw===null ? $record['gbscore']==='N/A' && $version['score']==='N/A' :
        (float)$record['gbscore']===(float)$total && (float)$version['score']===(float)$total,
        'Wrong release or assessment total');
}

$close='AB,BC,CD,DE,EF,FG,GH,HI,IJ,JK';
$complete=$close.',KL';
$start=gradebookRequest('startassess',200,200);
foreach ($start['questions'] as $n=>$q) segmentSessionView($q,$n,'',0);
$drafts=['BA','CB','AB,BC',$close];
foreach ([$drafts,[''],["A\tB,CD"]] as $answers) {
    $save=gradebookRequest('autosave',200,200,segmentAutoForm($answers));
    gradebookCheck(($save['autosave']??'')==='done' && empty($save['warning']),'Autosave failed');
    $resume=gradebookRequest('startassess',200,200);
    $drafts=$answers+$drafts;
    foreach ($drafts as $n=>$text) {
        segmentSessionView($resume['questions'][$n],$n,$text,0);
        gradebookCheck($start['questions'][$n]['seed']===$resume['questions'][$n]['seed'],'Reload changed the graph seed');
    }
}
$first=["A\tB,CD",'BA','AB',$close];
$submitted=gradebookSubmit(200,$first);
foreach ($first as $n=>$text) segmentSessionView($submitted['questions'][$n],$n,$text,1);
$attempts=array_map(static fn($text)=>[$text],$first);
segmentHistory(80,200,$attempts,[0,0,0,.999],true);
// A duplicate request from another open tab must not spend a retry.
$stale=gradebookRequest('autosave',200,200,segmentAutoForm(['AB,CD']));
gradebookCheck(($stale['error']??null)==='already_submitted','Old autosave changed the accepted response');
gradebookCheck((gradebookSubmit(200,['AB,CD'])['error']??null)==='already_submitted','Duplicate submission took a retry');
$edit=gradebookRequest('autosave',200,200,segmentAutoForm(['BA'],[1]));
gradebookCheck(($edit['autosave']??null)==='done','Could not save a retry in progress');
$reopen=gradebookRequest('startassess',200,200);
segmentSessionView($reopen['questions'][0],0,'BA',1);
$second=[0=>'dc,ba',1=>'cB',3=>$complete];
$retry=gradebookSubmit(200,$second,[0=>1,1=>1,3=>1]);
foreach ($second as $n=>$text) {
    $attempts[$n][]=$text;
    segmentSessionView($retry['questions'][$n],$n,$text,2);
}
// Even with up-to-date metadata, an exhausted question is no longer
// editable. A delayed autosave cannot replace the submitted value.
gradebookRequest('autosave',200,200,segmentAutoForm(['AB',2=>'AB,BC'],[2,2=>1]));
$locked=gradebookRequest('startassess',200,200);
foreach ($attempts as $n=>$answers) {
    segmentSessionView($locked['questions'][$n],$n,end($answers),count($answers));
    gradebookCheck(empty($locked['questions'][$n]['usedautosave']),'Used a locked autosave');
}
$read=$DBH->prepare('SELECT score, scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
$read->execute([$aid,200]);
[$total,$packed]=$read->fetch(PDO::FETCH_NUM);
$read->closeCursor();
$record=json_decode(gzuncompress($packed),true,64,JSON_THROW_ON_ERROR);
gradebookCheck((float)$total===105.0 && count($record['submissions'])===2,'Wrong stored total or submission count');
$expected=[[0,1],[0,1],[0],[1000/1001,1]];
foreach ($record['assess_versions'][0]['questions'] as $n=>$question) {
    $tries=$question['question_versions'][0]['tries'][0];
    gradebookCheck(array_column($tries,'stuans')===$attempts[$n] && array_column($tries,'raw')===$expected[$n],
        'Persisted answer or precision changed for '.$n);
}
$earned=[1,1,0,1];
segmentHistory(200,200,$attempts,null,false);
segmentHistory(80,200,$attempts,$earned,true);
// A second learner enters legitimate partial responses. History, scores
// and released answers must remain separate for the two records.
gradebookRequest('startassess',201,201);
$other=['ab','cb','AB,BC',$close];
gradebookSubmit(201,$other);
$history=array_map(static fn($answer)=>[$answer],$other);
segmentHistory(80,201,$history,[.6667,1,1,.999],true);
$release=['scores'=>'{}','feedback'=>'{}','releasescore'=>1];
gradebookRequest('gbsave',80,200,$release);
segmentHistory(200,200,$attempts,$earned,true);
segmentHistory(201,201,$history,null,false);
$DBH->exec("UPDATE imas_assessments SET ansingb='never'");
segmentHistory(200,200,$attempts,$earned,false);
echo "$checks V2 segment autosave, retry, gradebook, answer history and release checks passed\n";
