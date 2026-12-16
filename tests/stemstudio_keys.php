<?php
// Offline contract tests with a scripted drafting provider.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
class StemStudioModelRetry extends RuntimeException {
    public bool $throttled=true;
}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'ollama']]];
}
function stemStudioModel($instruction,$content,$task,$schema,$images): array {
    global $requests,$reply;
    $requests[]=$content['questions'];
    return $reply($content['questions']);
}
function checkKeys(bool $ok): void {
    if (!$ok) throw new Exception('Key generation contract failed');
}
$essay=['type'=>'essay','prompt'=>'Explain this observation.'];
$multipart=['type'=>'multipart','prompt'=>'Two parts','parts'=>[$essay,$essay]];
$draft=['questions'=>[$essay,$essay,$multipart,$essay+['referenceKey'=>'provided'],$essay+['diagram'=>['id'=>'missing']]],'reviewNotes'=>''];
$requests=[];
$reply=function ($batch) {
    global $requests;
    $key=['type'=>'essay','answer'=>'proposed'];
    if (count($requests)===1) return ['keys'=>[
        ['index'=>0]+$key,['index'=>1]+$key,['index'=>1]+$key,
        ['index'=>2,'type'=>'review','answer'=>''],['index'=>3]+$key,['index'=>-1]+$key
    ]];
    return ['keys'=>[['index'=>2]+$key,['index'=>1,'type'=>'number','answer'=>'0']]];
};
stemStudioCompleteKeys($draft);
checkKeys(array_column($requests[0],'index')===[0,1,2] && count($requests[0][2]['parts'])===2);
checkKeys(count($requests)===3 && array_column($requests[1],'index')===[1] && array_column($requests[2],'index')===[2]);
[$first,$second,$third,$fourth,$fifth]=$draft['questions'];
checkKeys($first['referenceKey']==='proposed' && $second['number']==='0');
checkKeys($third['type']==='multipart' && $third['parts']===$multipart['parts'] && $third['referenceKey']==='proposed');
checkKeys($fourth['referenceKey']==='provided' && stemStudioNeedsReference($fifth));
foreach (['invalid','throttled'] as $mode) {
    $requests=[];
    $draft=['questions'=>array_fill(0,50,$essay),'reviewNotes'=>''];
    $reply=function () use ($mode) {
        if ($mode==='throttled') throw new StemStudioModelRetry();
        return ['keys'=>'invalid'];
    };
    stemStudioCompleteKeys($draft);
    checkKeys(count($requests)===($mode==='invalid'?12:1));
    checkKeys(count(array_filter($draft['questions'],'stemStudioNeedsReference'))===50);
}
echo "Key generation contract passed\n";
