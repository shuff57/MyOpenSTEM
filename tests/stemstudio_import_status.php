<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY = 2690;
$checks = 0;
function statusCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}

$dir = sys_get_temp_dir().'/status-'.bin2hex(random_bytes(10));
$name = StemStudioUsage::filename();
$job = ['usageFile'=>$name,'previousNano'=>123,'started'=>time(),'state'=>'running'];
try {
    statusCheck(stemStudioImportStatus(null,null)===null,'disabled');
    statusCheck(stemStudioImportStatus(null,$dir)['total']===0,'first use');
    statusCheck(stemStudioImportStatus($job,$dir)['running'],'queued');
    $log = new StemStudioUsage($dir,'claude',$name);
    $log->write(['pages'=>2]);
    $log->write(['start'=>0,'model'=>'claude-sonnet-5-5']);
    $log->write(['end'=>0,'status'=>200,'id'=>'secret-id','usage'=>['prompt_tokens'=>100,'completion_tokens'=>20]]);
    $call = $log->start('claude-haiku-5-5');
    $live = stemStudioImportStatus($job,$dir);
    statusCheck($live===['running'=>true,'latest'=>400000,'calls'=>1,'pages'=>2,'total'=>400123,'estimated'=>false,'partial'=>false],'live totals or private metadata');
    $log->end($call,200,['usage'=>['input_tokens'=>10,'output_tokens'=>3]]);
    $log->write(['finished'=>time(),'success'=>true,'questions'=>1]);
    $job['state'] = 'ready';
    $done = stemStudioImportStatus($job,$dir);
    statusCheck($done['total']===402623 && !$done['running'] && !$done['partial'],'complete');
    statusCheck(stemStudioImportStatus(['usageFile'=>'../'.$name]+$job,$dir)['partial'],'unsafe filename');
    statusCheck(stemStudioImportStatus(['previousPartial'=>true]+$job,$dir)['partial'],'history');
    statusCheck(stemStudioImportStatus(['state'=>'running','started'=>1,'usageFile'=>'missing']+$job,$dir)['partial'],'expired');
    $failed = new StemStudioUsage($dir,'claude');
    $failed->start('claude-sonnet-5-5');
    $failed->write(['finished'=>time(),'success'=>false]);
    $status = stemStudioImportStatus(['usageFile'=>basename($failed->path),'previousNano'=>$done['total'],'state'=>'failed'],$dir);
    statusCheck($status['partial'] && $status['total']===$done['total'],'failure preserves prior spend');

    $models = ['draft'=>['model'=>'primary'],'hint'=>['model'=>'secondary']];
    $key = stemStudioImportFingerprint(__FILE__,false,[],$models);
    statusCheck($key===stemStudioImportFingerprint(__FILE__,false,['reuse'=>'1','firstPage'=>'','lastPage'=>''],$models),'same request');
    foreach ([[__FILE__,true,[],$models],[__FILE__,false,['firstPage'=>'2'],$models],
        [__FILE__,false,['lastPage'=>'4'],$models],[$log->path,false,[],$models],
        [__FILE__,false,[],['hint'=>['model'=>'new']]+$models]] as $args) {
        statusCheck(stemStudioImportFingerprint(...$args)!==$key,'different request');
    }
    $CFG['GEN']['filesigsecret']=[bin2hex(random_bytes(20))];
    $item=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Supply a value','referenceKey'=>'42','answerCheck'=>'blind'];
    $item['answerSeal']=stemStudioAnswerSeal($item);
    stemStudioUpdateVerification($item);
    $job['fingerprint']=$key;
    $job['draft']=['questions'=>[$item]];
    statusCheck(stemStudioReusableImport($job,$key),'matching signed answer');
    statusCheck(!stemStudioReusableImport(null,$key),'no history');
    statusCheck(!stemStudioReusableImport($job,'different'),'different file');
    statusCheck(!stemStudioReusableImport(['state'=>'failed']+$job,$key),'failed');
    statusCheck(!stemStudioReusableImport(['draft'=>['reviewNotes'=>'Review page 1']+$job['draft']]+$job,$key),'incomplete page');
    foreach ([['verified'=>false],['approved'=>true],['referenceKey'=>'changed'],['worksheetImport'=>false]] as $change) {
        $job['draft']['questions']=[$item,$change+$item];
        statusCheck(!stemStudioReusableImport($job,$key),'invalid component');
    }
    $item['diagram']=['id'=>'studio-'.str_repeat('a',64)];
    $item['answerSeal']=stemStudioAnswerSeal($item);
    $job['draft']['questions']=[$item];
    statusCheck(!stemStudioReusableImport($job,$key),'missing figure');
} finally {
    foreach (glob("$dir/*.jsonl") as $path) unlink($path);
    rmdir($dir);
}
echo "$checks import status checks passed\n";
