<?php
// Confirm the student response and the teacher's actual score independently.
if (PHP_SAPI!=='cli') exit(2);
define('GRADEBOOK_FIXTURE_ITEMS',[
    ['type'=>'multipart','prompt'=>'Draw and count.','points'=>4,'parts'=>[
        ['type'=>'essay','prompt'=>'Draw a line.','points'=>3,
            'sketch'=>['mode'=>'line','xmin'=>-4,'xmax'=>4,'ymin'=>-4,'ymax'=>4],
            'rubric'=>'Private line criterion | 3'],
        ['type'=>'number','prompt'=>'Count.','number'=>'2','points'=>1],
    ]],
]);
require __DIR__.'/stemstudio_gradebook.php';
require_once "$root/includes/migratesettings.php";
$legacy=$DBH->query('SELECT * FROM imas_assessments')->fetch(PDO::FETCH_ASSOC);
$legacy['deffeedback']='NoScores-N';
foreach ([0,8] as $shuffle) {
    $legacy['shuffle']=$shuffle;
    gradebookCheck(migrateAssessSettings1to2($legacy)['showscores']==='none','Legacy hidden policy changed');
}
function checkStudioVisibility(array $reply,string $policy,string $path): void {
    $total=in_array($policy,['during','at_end','total'],true);
    $detail=$policy==='during' || $policy==='at_end';
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),"$path failed");
    gradebookCheck($reply['showscores']===($total?$policy:'none'),"$path policy");
    gradebookCheck(array_key_exists('score',$reply) && $reply['score']===($total?1:null),"$path total");
    gradebookCheck(!str_contains(json_encode($reply),'Private line criterion'),"$path rubric");
    gradebookCheck(count($reply['questions'])===1 && isset($reply['questions'][0]['score'])===$detail,"$path question");
    if (!$detail) foreach ($reply['questions'][0]['parts'] as $part) {
        gradebookCheck(!isset($part['score']) && !isset($part['rawscore']),"$path part");
    }
    if (!$total) {
        gradebookCheck(empty($reply['scored_attempt']) && count($reply['prev_attempts'])===1
            && !isset($reply['prev_attempts'][0]['score']),"$path attempt history");
    }
}
$line=';;;;;;(5,125,125,125.6,123.5);;;;[5,"(0,0),(.02,.05)"]';
foreach (['none','never','','total','at_end','during'] as $policy) {
    $DBH->prepare("UPDATE imas_assessments SET submitby='by_assessment', showscores=?")->execute([$policy]);
    // Each endpoint gets a different learner and its own attempt in the disposable class.
    foreach ([200=>'scorequestion',201=>'endassess'] as $student=>$endpoint) {
        $DBH->prepare('DELETE FROM imas_assessment_records WHERE userid=?')->execute([$student]);
        $start=gradebookRequest('startassess',$student,$student);
        gradebookCheck(!empty($start['has_active_attempt']),"Could not start $endpoint");
        $form=['qn1000'=>$line,'qn1001'=>'2'];
        $timing=['verification'=>'[{"regen":0,"tries":[0,0]}]','lastloaded'=>(string)((time()-1)*1000),'timeactive'=>'1000'];
        if ($endpoint==='endassess') {
            $form['autosave-tosaveqn']='[[0,1]]';
            foreach ($timing as $k=>$v) $form['autosave-'.$k]=$k==='verification'?$v:"[$v]";
            $save=gradebookRequest('autosave',$student,$student,$form);
            gradebookCheck(($save['autosave']??'')==='done','Autosave failed');
            $form=[];
        } else {
            $form+=$timing+['toscoreqn'=>'[[0,1]]','endattempt'=>'true'];
        }
        checkStudioVisibility(gradebookRequest($endpoint,$student,$student,$form),$policy,"$endpoint $policy");
        checkStudioVisibility(gradebookRequest('getscores',$student,$student),$policy,"getscores $endpoint $policy");
        $teacher=gradebookRequest('gbloadquestionver',80,$student);
        gradebookCheck($teacher['score']==1 && $teacher['parts'][0]['req_manual']
            && $teacher['parts'][1]['score']==1,"Teacher lost mixed credit on $endpoint $policy");
    }
}
// A teacher may show the automatic total while holding gradebook edits.
// Editing a sketch, its numeric sibling or the overall score must not change
// the total in the student's history until the applicable release.
function assignStudioMarks(array $marks,int $release=0): void {
    $save=gradebookRequest('gbsave',80,200,['scores'=>json_encode($marks),'feedback'=>'{}','releasescore'=>$release]);
    gradebookCheck(empty($save['error']),'Could not save teacher marks');
}
function checkStudioSummary(array $history,float $recorded,bool $visible): void {
    $launch=gradebookRequest('loadassess',200,200);
    $scores=gradebookRequest('getscores',200,200);
    $teacher=gradebookRequest('gbloadassess',80,200);
    $student=gradebookRequest('gbloadassess',200,200);
    gradebookCheck($teacher['gbscore']==$recorded,'Teacher grade was modified by summary rules, got '.
        $teacher['gbscore'].' instead of '.$recorded);
    gradebookCheck($student['gbscore']==($visible?$recorded:'N/A'),'Learner grade release status');
    gradebookCheck($scores['score']===end($history),'Current attempt exposed a gradebook edit');
    gradebookCheck(array_column($scores['prev_attempts'],'score')===$history,'Past attempt exposed a gradebook edit');
    foreach ([$launch,$scores] as $response) {
        gradebookCheck($visible?($response['scored_attempt']['score']??-1)==$recorded:empty($response['scored_attempt']),
            'Recorded attempt disagrees with grade release');
        foreach ($response['prev_attempts'] as $i=>$entry) {
            gradebookCheck(!isset($entry['score']) || $entry['score']===$history[$i],'Wrong attempt history');
        }
    }
    if (!$visible) {
        $q=gradebookRequest('gbloadquestionver',200,200);
        gradebookCheck(!str_contains(json_encode([$q,$student,$launch,$scores]),'"scoreoverride"'),
            'Hidden points were sent as override metadata');
    }
}
$DBH->exec("ALTER TABLE imas_assessments ADD keepscore TEXT DEFAULT 'best'");
foreach (['best'=>4,'average'=>2.8,'last'=>1.5] as $keep=>$recorded) {
    $DBH->prepare('DELETE FROM imas_assessment_records WHERE userid=?')->execute([200]);
    $DBH->prepare("UPDATE imas_assessments SET keepscore=?,defregens=2,showscores='total',
        scoresingb='manual',enddate=2000000000")->execute([$keep]);
    foreach (['2','3'] as $n=>$answer) {
        $start=gradebookRequest('startassess',200,200);
        gradebookCheck(!empty($start['has_active_attempt']),'Could not start retake');
        $reply=gradebookRequest('scorequestion',200,200,[
            'qn1000'=>$line,'qn1001'=>$answer,'toscoreqn'=>'[[0,1]]','endattempt'=>'true',
            'verification'=>json_encode([['regen'=>$n,'tries'=>[0,0]]]),
            'lastloaded'=>(string)((time()-1)*1000),'timeactive'=>'1000',
        ]);
        gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),
            "Could not submit $keep attempt $n: ".($reply['error']??'scoring error'));
        gradebookCheck(($reply['score']??-1)===(1-$n) && empty($reply['scored_attempt']),'Retake exposed held marks');
        assignStudioMarks(["$n-0-0-0"=>$n===0?1:0.5]);
    }
    checkStudioSummary([1,0],$recorded,false);
    assignStudioMarks([],1);
    checkStudioSummary([4,1.5],$recorded,true);
    assignStudioMarks([],0);
    checkStudioSummary([1,0],$recorded,false);
}
assignStudioMarks(['gen'=>3.25]);
checkStudioSummary([1,0],3.25,false);
assignStudioMarks(['gen'=>'','1-0-0-0'=>0]);
checkStudioSummary([1,0],0,false);
assignStudioMarks(['1-0-0-0'=>0.5]);
foreach (['never','after_due','after_lp','after_take'] as $release) {
    foreach ([time()+3600,time()-3600] as $due) {
        $DBH->prepare('UPDATE imas_assessments SET scoresingb=?,enddate=?')->execute([$release,$due]);
        $visible=$release==='after_take' || ($due<time() && $release!=='never');
        checkStudioSummary($visible?[4,1.5]:[1,0],1.5,$visible);
    }
}
// The score used by a conditional end message follows the same release as
// the one used for the total. Historical settings must fail closed.
foreach (['', 'none', 'misspelled'] as $release) {
    $DBH->prepare('UPDATE imas_assessments SET scoresingb=?,enddate=2000000000')->execute([$release]);
    checkStudioSummary([1,0],1.5,false);
}
$msg=serialize(['msgs'=>[3=>'High mark',1=>'Partial mark'],'type'=>0,'def'=>'Needs review',
    'commonmsg'=>'Finish reflection.']);
$DBH->prepare("UPDATE imas_assessments SET scoresingb='manual', endmsg=?")->execute([$msg]);
$stored=$DBH->query('SELECT scoreddata FROM imas_assessment_records WHERE CAST(userid AS INTEGER)=200')->fetchColumn();
$original=json_decode(gzuncompress($stored),true,100,JSON_THROW_ON_ERROR);
$write=$DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE CAST(userid AS INTEGER)=200');
foreach (['weights','time','raw','tries','version','attempt','qid'] as $case) {
    $data=$original;
    $first=&$data['assess_versions'][0];
    $q=&$first['questions'][0];
    $version=&$q['question_versions'][0];
    switch ($case) {
        case 'weights': unset($version['answeights']); break;
        case 'time': unset($version['tries'][1][0]['sub']); break;
        case 'raw': unset($version['tries'][1][0]['raw']); break;
        case 'tries': unset($version['tries']); break;
        case 'version':
            $q['question_versions'][1]=$version;
            unset($version['scoreoverride']);
            $q['scored_version']=1;
            break;
        case 'attempt': $first['scoreoverride']=4; unset($version['scoreoverride']); break;
        case 'qid': $version['qid']=99999; break;
    }
    $write->execute([gzcompress(json_encode($data,JSON_THROW_ON_ERROR))]);
    $response=gradebookRequest('getscores',200,200);
    gradebookCheck(!isset($response['prev_attempts'][0]['score']) && $response['prev_attempts'][1]['score']===0,
        "Damaged earlier attempt disclosed or fabricated points ($case)");
    unset($first,$q,$version);
}
// A gradebook read retotals every attempt. Never turn damaged work into a
// different saved mark, release a held grade, or disclose part of the record.
$row=fn()=> $DBH->query('SELECT * FROM imas_assessment_records WHERE CAST(userid AS INTEGER)=200')->fetch(PDO::FETCH_ASSOC);
foreach (['raw','sub','unknown sub','time','tries','lost part','weights','partial','sparse','qid','earlier try','empty','single'] as $case) {
    $data=$original;
    $v=&$data['assess_versions'][1]['questions'][0]['question_versions'][0];
    switch ($case) {
        case 'empty': $data['assess_versions']=[]; break;
        case 'single':
            $v['answeights']=[1];
            $v['scored_try']=[0];
            unset($v['tries'][1][0]['raw']);
            break;
        case 'raw': unset($v['tries'][1][0]['raw']); break;
        case 'sub': unset($v['tries'][0][0]['sub']); break;
        case 'unknown sub': $v['tries'][1][0]['sub']=99999; break;
        case 'time': unset($v['tries'][0][0]['time']); break;
        case 'tries': unset($v['tries']); break;
        case 'lost part': unset($v['tries'][1]); break;
        case 'weights': unset($v['answeights']); break;
        case 'partial':
            unset($v['answeights'],$v['tries'][1]);
            $v['scored_try']=[0,-1];
            break;
        case 'sparse': $v['answeights']=[0=>3,2=>1]; break;
        case 'qid': $v['qid']=99999; break;
        case 'earlier try':
            $v['tries'][1][]=$v['tries'][1][0];
            unset($v['tries'][1][0]['raw']);
            break;
    }
    unset($v);
    $write->execute([gzcompress(json_encode($data,JSON_THROW_ON_ERROR))]);
    $before=$row();
    foreach ([['getscores',200],['gbloadassess',200],['gbloadassess',80],['gbloadassessver',200],
              ['gbloadquestionver',200],['gbsave',80]] as [$endpoint,$actor]) {
        $post=$endpoint==='gbsave'?['scores'=>'{}','feedback'=>'{}','releasescore'=>1]:[];
        $reply=json_decode(gradebookWire($endpoint,$actor,
            ['aid'=>44,'cid'=>3,'uid'=>200,'qn'=>0,'ver'=>1,'practice'=>0],$post),true,64,JSON_THROW_ON_ERROR);
        gradebookCheck($reply===['error'=>'invalid_record'],"$endpoint accepted damaged $case");
        gradebookCheck($row()===$before,"$endpoint changed damaged $case");
    }
}
$write->execute([$stored]);
checkStudioSummary([1,0],1.5,false);
gradebookCheck(AssessUtils::getEndMsg($msg,null,4)==='Finish reflection.','Missing total selected a graded message');
foreach (['by_question','by_assessment'] as $mode) {
    $DBH->exec('DELETE FROM imas_assessment_records');
    $DBH->prepare("UPDATE imas_assessments SET showscores='none',submitby=?,defregens=1")->execute([$mode]);
    gradebookRequest('startassess',200,200);
    $reply=gradebookRequest('scorequestion',200,200,[
        'qn1000'=>$line,'qn1001'=>'3','toscoreqn'=>'[[0,1]]','endattempt'=>'true',
        'verification'=>'[{"regen":0,"tries":[0,0]}]',
        'lastloaded'=>(string)((time()-1)*1000),'timeactive'=>'1000',
    ]);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),"Could not submit $mode");
    foreach ([0,1,0] as $release) {
        assignStudioMarks(['0-0-0-0'=>1],$release);
        $summary=gradebookRequest('getscores',200,200);
        $gb=gradebookRequest('gbloadassess',200,200);
        gradebookCheck($summary['score']===null && $gb['gbscore']===($release?3:'N/A'),"$mode hidden grade");
        $expect=$release?'High mark':'Needs review';
        gradebookCheck(str_contains($summary['endmsg'],$expect) && str_contains($summary['endmsg'],'Finish reflection.'),
            "$mode end message did not respect grade release");
    }
}
// Withdrawal is a common point policy for the class. It applies equally to
// attempts started before and after a question was withdrawn.
$DBH->exec("UPDATE imas_assessments SET showscores='total', submitby='by_assessment'");
foreach ([4,0] as $points) {
    $DBH->exec("UPDATE imas_questions SET withdrawn=1,points=$points");
    $DBH->exec("UPDATE imas_assessments SET ptsposs=$points");
    $info=new AssessInfo($DBH,44,3,false);
    $info->loadQuestionSettings('all',false,false);
    $record=new AssessRecord($DBH,$info,false);
    $record->setRecord($DBH->query('SELECT * FROM imas_assessment_records')->fetch(PDO::FETCH_ASSOC));
    $record->withdrawQuestions([1=>$points]);
    $record->saveRecordIfNeeded();
    foreach ([0,1,0] as $release) {
        assignStudioMarks([],$release);
        checkStudioSummary([$points],$points,(bool)$release);
    }
}
// The teacher can enter a grade without a learner submission. createRecord
// builds a status -1 version with no tries, even before a question is shown.
$DBH->exec("UPDATE imas_questions SET withdrawn=0,points=4");
$DBH->exec("UPDATE imas_assessments SET ptsposs=4,scoresingb='after_take'");
$DBH->exec("ALTER TABLE imas_students ADD lockaid");
foreach (['by_question','by_assessment'] as $mode) {
    $DBH->exec('DELETE FROM imas_assessment_records');
    $DBH->prepare('UPDATE imas_assessments SET submitby=?')->execute([$mode]);
    $info=new AssessInfo($DBH,44,3,false);
    $info->loadQuestionSettings('all',false,false);
    $record=new AssessRecord($DBH,$info);
    $record->loadRecord(200);
    $record->createRecord(false,0,false);
    $record->saveRecordIfNeeded();
    foreach ([2.75,'',0,''] as $override) {
        assignStudioMarks(['gen'=>$override]);
        $student=gradebookRequest('gbloadassess',200,200);
        if ($override==='') {
            gradebookCheck(gradebookRequest('gbloadassess',80,200)['gbscore']===0 && (float)$row()['score']===0.0,
                "$mode cleared override was still recorded");
        }
        gradebookCheck($student['gbscore']===($override===''?'N/A':$override),"$mode unstarted grade");
        $attempt=json_decode(gzuncompress($row()['scoreddata']),true)['assess_versions'][0];
        gradebookCheck($attempt['status']===-1 && $attempt['questions'][0]['question_versions'][0]['tries']===[],
            "$mode override fabricated work");
    }
}
// Actual conditional answers occupy two slots but share just one raw mark.
$DBH->prepare("UPDATE imas_questionset SET qtype='conditional',control=?,qtext=?,qcontrol='',answer=''")
    ->execute(['$anstypes="number,number"'."\n".'$answer=0.5','Give a pair. $answerbox[0] $answerbox[1]']);
$DBH->exec('DELETE FROM imas_assessment_records');
gradebookRequest('startassess',200,200);
gradebookRequest('scorequestion',200,200,[
    'qn1001'=>'3','toscoreqn'=>'[[0,1]]','endattempt'=>'true',
    'verification'=>'[{"regen":0,"tries":[0]}]',
    'lastloaded'=>(string)((time()-1)*1000),'timeactive'=>'1000',
]);
$tries=json_decode(gzuncompress($row()['scoreddata']),true)['assess_versions'][0]['questions'][0]['question_versions'][0]['tries'];
gradebookCheck(!array_key_exists('raw',$tries[1][0]) && $tries[1][0]['stuans']==='3' &&
    gradebookRequest('getscores',200,200)['score']===2 &&
    gradebookRequest('gbloadassess',80,200)['gbscore']===2,'Conditional answer-only slot was rejected');
$cleared=gradebookRequest('gbclearattempt',80,200,['type'=>'attempt','keepver'=>0,'aver'=>0]);
gradebookCheck(!empty($cleared['replaced_deleted']) && $cleared['gbscore']===0 &&
    gradebookRequest('gbloadassess',80,200)['gbscore']===0 && (float)$row()['score']===0.0,
    'Could not reopen a replacement version');
echo "$checks score visibility checks passed\n";
