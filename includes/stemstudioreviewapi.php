<?php
// Multipart actions for reviewing imported cards. stemstudio-api.php has already
// checked the teacher, course, assessment and request token, and its catch
// blocks answer any error thrown here.
require_once __DIR__.'/stemstudiofix.php';
require_once __DIR__.'/stemstudiocorrections.php';

const STEM_STUDIO_REVIEW_ACTIONS=['fixQuestion','fixDecision','parityCheck','correctionPage'];

// The session counter is not locked, so requests sent together all pass it.
// The two actions that cost money count in a locked file for each teacher. A
// count that cannot be kept refuses the call.
function stemStudioUseLockedBudget(?string $usageDir,int $uid,string $use,int $limit): void {
    if (!$usageDir) throw new InvalidArgumentException(_('Configure worksheet inference and cost tracking first.'));
    $folder=dirname(rtrim($usageDir,'/')).'/worksheet-limits';
    if (!is_dir($folder) && !@mkdir($folder,0700,true) && !is_dir($folder)) throw new RuntimeException('Model budget folder');
    $file=@fopen("$folder/$use-$uid",'c+');
    if (!$file || !flock($file,LOCK_EX)) throw new RuntimeException('Model budget file');
    try {
        $now=time();
        $slot=intdiv($now,900);
        $kept=explode(' ',(string)stream_get_contents($file));
        $count=(int)$kept[0]===$slot ? (int)($kept[1]??0) : 0;
        if ($count>=$limit) throw new StemStudioModelBudgetExceeded(($slot+1)*900-$now);
        $line="$slot ".($count+1);
        if (!ftruncate($file,0) || !rewind($file) || fwrite($file,$line)!==strlen($line) || !fflush($file)) {
            throw new RuntimeException('Model budget write');
        }
    } finally {
        flock($file,LOCK_UN);
        fclose($file);
    }
}

// $path and $model are for tests: a command-line run has no upload and no provider.
function stemStudioReviewAction(string $action,PDO $db,int $cid,int $aid,int $uid,bool $canGradeAxes,?string $usageDir,
        ?string $path=null,?callable $model=null): void {
    $model??='stemStudioModel';
    header('Cache-Control: private, no-store');
    if ($action==='fixDecision') {
        stemStudioJson(['logged'=>stemStudioCorrectionDecide($_POST['caseId']??null,$uid,$aid,
            ($_POST['accepted']??'')==='1')]);
        return;
    }
    $path??=stemStudioReviewUpload($_FILES);
    if ($action==='correctionPage') {
        stemStudioUseModelBudget('render',120);
        session_write_close();
        stemStudioJson(['logged'=>stemStudioCorrectionAttachPage($_POST['caseId']??null,$uid,$aid,$path)]);
        return;
    }
    $draft=stemStudioReviewDraft($db,$aid,$uid,$_POST['revision']??null);
    $page=filter_var($_POST['page']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$page) throw new InvalidArgumentException(_('This question has no source page to compare.'));
    $release=static function () { session_write_close(); };
    if ($action==='fixQuestion') {
        $index=filter_var($_POST['index']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $item=stemStudioReviewItem($draft,$index);
        stemStudioFixable($item);
        if (($item['sourcePage']??null)!==$page) throw new StemStudioConflict(_('This draft changed. Save it, or reload before trying again.'));
        $note=stemStudioText($_POST['note']??'',1000,true);
        stemStudioUseModelBudget('render',120);
        stemStudioUseLockedBudget($usageDir,$uid,'fix',12);
        $scan=stemStudioReviewPage($path,$page);
        [$result,$cost]=stemStudioReviewModelRun($usageDir,'fix',$release,static fn()=>
            stemStudioFixQuestion($db,$item,$note,($_POST['figure']??'')==='1',$scan,$canGradeAxes,$model));
        // Logged now, so a proposal the teacher never answers is still a case.
        // One that changed nothing can never be taken as the right answer.
        $figures=$result['newFigure'] ? [$result['newFigure']['id']=>base64_decode($result['newFigure']['data'])] : [];
        $result['caseId']=stemStudioCorrectionSave(['kind'=>'fix','user'=>$uid,'course'=>$cid,'assessment'=>$aid,
            'note'=>$note,'before'=>$item,'after'=>$result['after'],'decision'=>$result['unchanged']?'unchanged':null,
            'model'=>$cost['models'],'sourcePage'=>$page,
            'siblings'=>stemStudioCorrectionSiblings($draft['questions'],$item)],$path,$page,$figures);
        stemStudioJson($result+['cost'=>$cost]);
        return;
    }
    require_once __DIR__.'/stemstudioparity.php';
    $indices=json_decode((string)($_POST['indices']??''),true,3);
    if (!is_array($indices) || !array_is_list($indices) || !$indices || count($indices)>STEM_STUDIO_PARITY_BATCH ||
        $indices!==array_values(array_unique($indices))) {
        throw new InvalidArgumentException(_('Choose the questions to check.'));
    }
    $items=[];
    foreach ($indices as $index) {
        $item=stemStudioReviewItem($draft,$index);
        if (($item['sourcePage']??null)!==$page) throw new StemStudioConflict(_('This draft changed. Save it, or reload before trying again.'));
        $items[$index]=$item;
    }
    stemStudioUseModelBudget('render',120);
    stemStudioUseLockedBudget($usageDir,$uid,'parity',60);
    $scan=stemStudioReviewPage($path,$page);
    [$results,$cost]=stemStudioReviewModelRun($usageDir,'parity',$release,static fn()=>
        stemStudioParityCheck($db,$items,$scan,$canGradeAxes,$model));
    stemStudioJson(['results'=>$results,'cost'=>$cost]);
}
