<?php
// Real writer batching, scheduling, field validation and checkpoints. The
// model is a local file transport with entirely synthetic responses.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function parallelWriterCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['model'=>'writer','provider'=>'cheaper']]];
}
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $peak,$active,$log,$mode;
    $batch=$input['questions'];
    $index=$batch[0]['index'];
    $call=count($log);
    $log[]=array_column($batch,'index');
    $peak=max($peak,++$active);
    $path=$call%2 ? __FILE__ : __DIR__.'/stemstudio_writer_groups.php';
    $h=curl_init('file://'.$path);
    curl_setopt($h,CURLOPT_RETURNTRANSFER,true);
    $body=StemStudioParallel::send($h);
    --$active;
    parallelWriterCheck($body===file_get_contents($path) && $task==='hint' && $images===null,'Wrong writer route');
    if (!$call && $mode==='throttle') throw new StemStudioModelRetry();
    if (!$call && $mode==='failure') throw new RuntimeException('Synthetic transient failure');
    if ($mode==='missing') return ['keys'=>[]];
    $keys=[];
    foreach ($batch as $row) {
        $i=$row['index'];
        $fields=[];
        foreach ($row['requestedFields'] as $field) {
            $id=$field['field'];
            if ($mode==='one-missing' && $call===0 && $i===0 && $id===2) continue;
            if ($mode==='one-missing' && $call>=10)
                parallelWriterCheck($i===0 && $id===2,'Retry included a completed field');
            $fields[]=['field'=>$id,'type'=>'number','answer'=>(string)(100*($i+1)+$id)];
        }
        $keys[]=['index'=>$i,'type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)];
    }
    return ['keys'=>array_reverse($keys)];
}
function parallelWriterSource(int $i): array {
    return stemStudioInventoryQuestion(['label'=>(string)($i+1),'directions'=>'','prompt'=>'Record the requested values.',
        'kind'=>'none','settings'=>'','box'=>[],'owner'=>0,'parts'=>['Trial 1 ___','Trial 2 ___'],
        'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])],1,'Offline test',null);
}
foreach (['normal','serial','one-missing','failure','missing','throttle','single','conflict'] as $mode) {
    $CFG['GEN']['stem_worksheet_parallel']=$mode!=='serial';
    $draft=['questions'=>array_map('parallelWriterSource',range(0,99)),'reviewNotes'=>''];
    $peak=$active=0;
    $log=$snapshots=[];
    $checkpoint=static function ($stage,$draft) use (&$snapshots,$mode) {
        parallelWriterCheck($stage==='answers','Checkpoint stage');
        $snapshots[]=stemStudioImportSummary($draft)['keyed'];
        if ($mode==='conflict') throw new LogicException('Superseded');
    };
    try {
        stemStudioCompleteKeys($draft,$mode==='single',$checkpoint);
        parallelWriterCheck($mode!=='conflict','Lost checkpoint failure');
    } catch (LogicException $e) {
        if ($mode!=='conflict' || $e->getMessage()!=='Superseded') throw $e;
    }
    [$calls,$count]=match($mode) {
        'throttle','conflict'=>[2,20], 'failure'=>[12,200], 'missing'=>[12,0], 'one-missing'=>[11,200],
        'single'=>[12,24], default=>[10,200]
    };
    parallelWriterCheck($active===0 && $peak===(in_array($mode,['serial','single'])?1:2),'Concurrency for '.$mode);
    parallelWriterCheck(count($log)===$calls && end($snapshots)===$count,'Call count or coverage for '.$mode);
    if ($mode==='normal' || $mode==='serial') parallelWriterCheck($snapshots===range(20,200,20),'Source-order checkpoints');
    if ($mode==='failure') parallelWriterCheck(array_slice($log,10)===[range(0,4),range(5,9)],'Changed retry order');
    foreach ($draft['questions'] as $i=>$question) {
        parallelWriterCheck(empty($question['verified']) && empty($question['approved']),'Writer approval');
        foreach ($question['parts'] as $j=>$part) if ($part['type']==='number')
            parallelWriterCheck($part['number']===(string)(100*($i+1)+$j+1),'A key moved to another field');
    }
}
echo "Parallel writer groups, checkpoints, cap, partial replies and throttling passed\n";
