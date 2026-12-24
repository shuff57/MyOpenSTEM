<?php
// In the project root: php tests/stemstudio_grid_receipts.php
// Pure synthetic usage records. The data: streams are memory-only. No model,
// upload, database, usage directory, account or site configuration.
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/includes/stemstudiocost.php';
function gridLog(array $events): string {
    if (($events[2]['route']??'')==='response-table' && isset($events[array_key_last($events)]['finished'])) {
        $events[array_key_last($events)]+=['dispatches'=>count(array_column($events,'start'))];
    }
    return 'data:text/plain;base64,'.base64_encode(implode("\n",array_map(
        static fn($e)=>json_encode($e,JSON_THROW_ON_ERROR),$events))."\n");
}
$begin=['version'=>1,'started'=>101,'provider'=>'cheaper'];
$page=['pages'=>1];
$local=['route'=>'response-table','grid'=>['rows'=>5,'columns'=>3,'blanks'=>5]];
$ok=['finished'=>102,'success'=>true,'questions'=>1];
$stop=['finished'=>102,'success'=>false,'questions'=>0];
$usage=['prompt_tokens'=>10,'completion_tokens'=>3,'cost'=>0.0000001];
$start=static fn($id,$stage)=>['start'=>$id,'model'=>'gpt-6.1-terra','stage'=>$stage];
$end=static fn($id)=>['end'=>$id,'status'=>200,'id'=>'response-'.$id,'model'=>'gpt-6.1-terra','usage'=>$usage];
$writer=$start('php-1','answers');
$paid=$end('php-1');
$check=$start('php-2','verification');
$checked=$end('php-2');
$another=$start('php-3','verification');
$done=$end('php-3');
$open=[$begin,$page,$local];
$input=[...$open,$writer,$paid];
$writerOnly=[...$input,$ok];
$verified=[...$input,$check,$checked,$ok];
$valid=[
    // Completion describes a finished conversion, not an answer approval.
    'held writer only'=>$writerOnly,
    'writer and check'=>$verified,
    'zero-priced writer'=>[...$open,$writer,['usage'=>['cost'=>0]+$usage]+$paid,$ok],
    'priced retry'=>[...$input,$start('php-2','answers'),$checked,$another,$done,$ok],
    'concurrent checks'=>[...$input,$check,$another,$done,$checked,$ok],
    'concurrent writers'=>[...$open,$writer,$start('php-2','answers'),$checked,$paid,$ok],
    'early stop w/o question count'=>[...$open,['finished'=>102,'success'=>false]],
    'zero-priced held and reviewed'=>[...$open,$writer,['usage'=>['cost'=>0]+$usage]+$paid,$check,
        ['usage'=>['cost'=>0]+$usage]+$checked,$ok],
    'failed before any dispatch'=>[...$open,$stop],
    'failed after writer'=>[...$input,$stop],
    'failed after verification'=>[...$input,$check,$checked,$stop],
    'minimum grid'=>[$begin,$page,['grid'=>['rows'=>3,'columns'=>2,'blanks'=>2]]+$local,$writer,$paid,$ok],
    'split grid'=>[$begin,$page,['grid'=>['rows'=>31,'columns'=>6,'blanks'=>135]]+$local,$writer,$paid,['questions'=>2]+$ok],
    // Historical meters retain different ID, stage and route conventions.
    'engine'=>[$begin,$page,['start'=>0,'model'=>'gpt-6.1-terra'],$end(0),$writer,$paid,$ok],
    'redraw'=>[$begin,['route'=>'redraw'],$start('php-1','source'),$paid,$ok],
    'missing keys'=>[$begin,$page,['route'=>'missing-keys'],$writer,$paid,$ok],
    'inventory legacy'=>[$begin,$page,$start('php-1','source'),$paid,$start('php-2','source'),
        ['model'=>'gpt-6.2-sol']+$checked,['route'=>'inventory'],['route'=>'verified-template'],$start('php-3','answers'),$done,$ok],
    'old local failure'=>[$begin,['finished'=>102,'success'=>false]],
];
$invalid=[
    'page before start'=>[$page,$begin,$local,$writer,$paid,$ok],
    'duplicate page before'=>[$begin,$page,$page,$local,$writer,$paid,$ok],
    'duplicate page after'=>[...$input,$page,$ok],
    'late page overwrite'=>[...$input,['pages'=>30],$ok],
    'loose page'=>[$begin,['pages'=>'1'],$local,$writer,$paid,$ok],
    'duplicate receipt'=>[...$open,$local,$writer,$paid,$ok],
    'out of order receipt'=>[$begin,$page,$writer,$paid,$local,$ok],
    'duplicate route override'=>[...$open,['route'=>'missing-keys'],$writer,$paid,$ok],
    'invalid route combination'=>[...$open,['inventory_decline'=>'unrelated'],$writer,$paid,$ok],
    'invalid geometry'=>[$begin,$page,['grid'=>['rows'=>3,'columns'=>2,'blanks'=>3]]+$local,$writer,$paid,$ok],
    'extra receipt payload'=>[$begin,$page,$local+['detail'=>1],$writer,$paid,$ok],
    'receipt concealed by start'=>[$begin+$local,$page,['start'=>0,'model'=>'gpt-6.1-terra'],$end(0),$ok],
    'receipt concealed by page'=>[$begin,$page+$local,['start'=>0,'model'=>'gpt-6.1-terra'],$end(0),$ok],
    'stage missing'=>[...$open,array_diff_key($writer,['stage'=>1]),$paid,$ok],
    'source on local route'=>[...$open,$start('php-1','source'),$paid,$ok],
    'conversion on local route'=>[...$open,$start('php-1','conversion'),$paid,$ok],
    'engine starts on local route'=>[...$open,$start(0,'answers'),$end(0),$ok],
    'verification before writer'=>[...$open,$start('php-1','verification'),$paid,$ok],
    'writer after verification'=>[...$input,$check,$checked,$start('php-3','answers'),$done,$ok],
    'verification overlaps writer'=>[...$open,$writer,$check,$checked,$paid,$ok],
    'reused completed start'=>[...$input,$writer,['id'=>'distinct-response']+$paid,$ok],
    'mixed start and end'=>[...$open,$writer+['end'=>'hidden'],$paid,$ok],
    'mixed page and start'=>[$begin,$page+$writer,$local,$writer,$paid,$ok],
    'mixed audit and start'=>[...$input,['scaleAudit'=>[]]+$check,$ok],
    'mixed end and stage'=>[...$open,$writer,$paid+['stage'=>'source'],$ok],
    'mixed finish and start'=>[...$input,$ok+$check],
    'late pending writer'=>[...$open,$writer,$stop],
    'unclosed meter'=>[...$input],
    'failed missing usage'=>[...$input,$check,['usage'=>null]+$checked,$stop],
    'duplicate provider response'=>[...$input,$check,['id'=>$paid['id']]+$checked,$ok],
    'missing finish success'=>[...$input,['finished'=>102,'questions'=>1]],
    'finish before start'=>[...$input,['finished'=>100]+$ok],
    'invalid success flag'=>[...$input,['success'=>'1']+$ok],
    'negative reported questions'=>[...$input,['questions'=>-1]+$ok],
    'no successful question'=>[...$input,['questions'=>0]+$ok],
    'success with no dispatch'=>[...$open,$ok],
    'first call ID skipped'=>[...$open,$start('php-2','answers'),$checked,$ok],
    'whole missing call in middle'=>[...$input,$another,$done,$ok],
    'out-of-order start IDs'=>[...$open,$start('php-2','answers'),$writer,$checked,$paid,$ok],
    'mixed custom and canonical IDs'=>[...$input,$start('other','verification'),$end('other'),$ok],
    'missing final question count'=>[...$input,['finished'=>102,'success'=>true]],
    'impossible final question count'=>[...$input,['questions'=>6]+$ok],
    'missing last whole call'=>[...$input,['dispatches'=>2]+$ok],
    'missing count'=>[...$input,['dispatches'=>null]+$ok],
    'loose count'=>[...$input,['dispatches'=>'1']+$ok],
    'extra call'=>[...$input,$check,$checked,['dispatches'=>1]+$ok],
    'post-finish event'=>[...$writerOnly,$check],
];
$failed=[];
foreach ([true=>$valid,false=>$invalid] as $good=>$cases) {
    $pass=0;
    foreach ($cases as $label=>$events) {
        $r=stemStudioImportCost(gridLog($events));
        if ((bool)$good!==(!$r['issues']) || ($good && !str_starts_with($label,'old') &&
            in_array($local,$events,true) && ($r['route']!=='response-table' || $r['pages']!==1))) {
            $failed[]=$label;
            continue;
        }
        $pass++;
    }
    echo ($good?'valid':'invalid')." $pass/".count($cases)."\n";
}
$summary=stemStudioCostSummary(array_map('gridLog',[
    $verified,$valid['failed before any dispatch'],$valid['failed after writer'],
    $invalid['failed missing usage'],$invalid['late page overwrite'],$invalid['mixed audit and start'],
]));
$expect=['imports'=>6,'complete'=>1,'incomplete'=>3,'failed'=>2,'nano'=>600,'successNano'=>200,'pages'=>1,'questions'=>1];
if (stemStudioImportCost(gridLog($invalid['late page overwrite']))['pages']!==1) $failed[]='overwrote actual page count';
if ($summary!==$expect) $failed[]='known charges / summary '.json_encode($summary);
foreach (['source on local route','conversion on local route','verification before writer','duplicate provider response'] as $label) {
    $r=stemStudioImportCost(gridLog($invalid[$label]));
    if ($r['nano']!==100 || $r['calls']!==1 || array_sum($r['stages'])!==100) $failed[]='known charge lost: '.$label;
}
if ($failed) {echo implode("\n",$failed)."\n";exit(1);}
echo "Known charges, stage totals and completed-only rollup agree.\n";
