<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiocost.php';
require_once __DIR__.'/../includes/stemstudiousage.php';
$checks = 0;
function costCheck(bool $ok, string $reason): void {
    global $checks;
    $checks++;
    if (!$ok) throw new RuntimeException($reason);
}
$sonnet = 'claude-sonnet-5-5';
$haiku = 'claude-haiku-5-5';
$chat = ['prompt_tokens'=>13370,'completion_tokens'=>871,'total_tokens'=>14241];
$native = ['input_tokens'=>1840,'output_tokens'=>1235,'output_tokens_details'=>['thinking_tokens'=>448]];
costCheck(stemStudioPriceCall($sonnet,$chat)['nano']===35450000,'compatibility counts');
costCheck(stemStudioPriceCall($sonnet,$native)['nano']===16030000,'thinking already included');
costCheck(stemStudioPriceCall($sonnet,$chat+['prompt_tokens_details'=>['cached_tokens'=>100]])['nano']===35260000,'inclusive cache');
$cache = ['cache_creation_input_tokens'=>3,'cache_read_input_tokens'=>5,
    'cache_creation'=>['ephemeral_5m_input_tokens'=>1,'ephemeral_1h_input_tokens'=>2]];
costCheck(stemStudioPriceCall($sonnet,$native+$cache)['nano']===16041000,'additive cache');
foreach ([100000=>10000500,100001=>50003000] as $in=>$price) {
    costCheck(stemStudioPriceCall($haiku,['input_tokens'=>$in,'output_tokens'=>1])['nano']===$price,'Haiku boundary');
}
costCheck(stemStudioPriceCall($haiku,['input_tokens'=>99993,'output_tokens'=>1]+$cache)['nano']===50001875,'cache threshold');
foreach ([[],['input_tokens'=>-1]+$native,['output_tokens'=>'1']+$native,['total_tokens'=>2]+$chat,
    ['cache_creation_input_tokens'=>4]+$native,['service_tier'=>'batch']+$native,['speed'=>'fast']+$native,
    ['inference_geo'=>'us']+$native,['server_tool_use'=>['web_search_requests'=>1]]+$native] as $bad) {
    try { stemStudioPriceCall($sonnet,$bad); costCheck(false,'unpriceable usage'); }
    catch (UnexpectedValueException $e) { costCheck(true,'rejected'); }
}
try { stemStudioPriceCall('future-model',$native); costCheck(false,'unknown model'); }
catch (UnexpectedValueException $e) { costCheck(true,'rejected'); }

$dir = sys_get_temp_dir().'/usage-'.bin2hex(random_bytes(10));
try {
    $meter = new StemStudioUsage($dir,'claude');
    $other = new StemStudioUsage($dir,'claude');
    costCheck($meter->path!==$other->path,'import isolation');
    $meter->write(['pages'=>2]);
    $meter->write(['start'=>0,'model'=>$sonnet]);
    $meter->write(['end'=>0,'status'=>200,'usage'=>$chat,'id'=>'a']);
    $meter->stage = 'answers';
    foreach (['b','c'] as $id) {
        $meter->end($meter->start($sonnet),200,['id'=>$id,'content'=>'PRIVATE','usage'=>$native]);
    }
    $meter->stage = 'verification';
    $meter->end($meter->start($haiku),200,['usage'=>$native,'id'=>'d']);
    $meter->stage = 'source';
    $meter->end($meter->start($sonnet),200,['usage'=>$native,'id'=>'e']);
    costCheck(!str_contains(file_get_contents($meter->path),'PRIVATE'),'content leaked');
    costCheck(!empty(stemStudioImportCost($meter->path)['issues']),'in progress');
    $meter->write(['finished'=>time(),'success'=>true,'questions'=>10]);
    $row = stemStudioImportCost($meter->path);
    costCheck(!$row['issues'] && $row['attempts']===5 && $row['calls']===5,'all stages');
    costCheck($row['http']===[200=>5],'response counts');
    costCheck($row['nano']===84341500 && $row['stages']['answers']===32060000,'sum including retries');
    costCheck($row['nano']===array_sum(array_column($row['models'],'nano')),'models reconcile');
    costCheck($row['nano']===array_sum($row['stages']),'stages reconcile');
    $other->write(['start'=>0,'model'=>$sonnet]);
    $other->write(['end'=>0,'usage'=>$chat,'status'=>200,'id'=>'a']);
    $other->write(['finished'=>time(),'success'=>false]);
    $summary = stemStudioCostSummary(glob("$dir/*.jsonl"));
    costCheck($summary['failed']===1 && $summary['complete']===1 && $summary['nano']===$row['nano']+35450000,'failed import spend');
    costCheck($summary['successNano']===$row['nano'],'failed excluded from average');
    foreach (['duplicate','missing','unpriced','timeout','old runtime','broken'] as $case) {
        $test = new StemStudioUsage($dir,'claude');
        $test->write(['pages'=>1]);
        if ($case!=='old runtime') {
            $test->write(['start'=>0,'model'=>$sonnet]);
            $test->write(['end'=>0,'usage'=>$chat,'status'=>200,'id'=>'a']);
        }
        $id = $test->start($case==='unpriced'?'unknown':$sonnet);
        if ($case!=='timeout') $test->end($id,200,['id'=>$case==='duplicate'?'a':'b','usage'=>$case==='missing'?null:$native]);
        if ($case==='broken') file_put_contents($test->path,"{\n",FILE_APPEND);
        $test->write(['finished'=>time(),'success'=>true]);
        $r = stemStudioImportCost($test->path);
        costCheck(!empty($r['issues']),$case);
        if ($case==='duplicate') costCheck($r['nano']===35450000,'duplicate billed twice');
    }
    costCheck(stemStudioCostSummary(glob("$dir/*.jsonl"))['incomplete']===6,'incomplete excluded');
    // Exercise the real conversion lifecycle, with no network request or database.
    function stemStudioModelSettings() { return ['document'=>['draft'=>['provider'=>'claude','model'=>'claude-sonnet-5-5']]]; }
    function stemStudioModelReady() { return true; }
    require_once __DIR__.'/../includes/stemstudioconversion.php';
    $CFG['GEN']['stem_import_usage_dir'] = $dir;
    $CFG['GEN']['stem_ai_claude_key_file'] = __FILE__;
    try {
        stemStudioConvertDocument(['type'=>'image','bytes'=>'invalid'],'PRIVATE');
        costCheck(false,'invalid image');
    } catch (InvalidArgumentException $e) {
        costCheck(StemStudioUsage::$active===null,'meter leaked after exception');
    }
    costCheck(stemStudioCostSummary(glob("$dir/*.jsonl"))['failed']===2,'recorded local failure');
} finally {
    foreach (glob("$dir/*.jsonl") as $path) unlink($path);
    rmdir($dir);
}
$file=tempnam(sys_get_temp_dir(),'studio-meter');
try {
    foreach ([['qwen3.8-omni-flash','deepseek-v4.1-flash-1214'],
              ['gpt-6.1-terra','deepseek-v4.1-flash-1214'],
              ['gpt-6.1-terra','claude-sonnet-5.5']] as $pair) {
        $events=[['started'=>1,'version'=>1,'provider'=>'cheaper'],['pages'=>1]];
        foreach ($pair as $i=>$model) {
            $events[]=['start'=>"php-$i",'stage'=>'source','model'=>$model];
            $events[]=['end'=>"php-$i",'status'=>200,'usage'=>$chat+['cost'=>0.0]];
        }
        $events[]=['route'=>'verified-template'];
        $events[]=['finished'=>2,'success'=>true];
        file_put_contents($file,implode("\n",array_map('json_encode',$events)));
        $u=stemStudioImportCost($file);
        costCheck($u['route']==='verified-template' && !$u['issues'] && $u['calls']===2,'Cached template source checks');
        unset($events[4]);
        file_put_contents($file,implode("\n",array_map('json_encode',$events)));
        costCheck((bool)stemStudioImportCost($file)['issues'],'Unpriced template call');
    }
    foreach (['inventory','legacy','inventory-document','missing','unpriced','wrong-stage','fallback','diagnostic-only'] as $scenario) {
        $pages=in_array($scenario,['inventory-document','missing'],true)?2:1;
        $events=[['started'=>1,'version'=>1,'provider'=>'cheaper'],['pages'=>$pages]];
        $i=0;
        foreach (range(1,$pages) as $page) {
            foreach (['gpt-6.1-terra',$pages===2?'deepseek-v4.1-flash-1214':'claude-sonnet-5.5'] as $model) {
                if ($scenario==='diagnostic-only' || ($scenario==='missing' && $i===3)) continue;
                $stage=$scenario==='wrong-stage'?'answers':'source';
                $events[]=['start'=>"php-$i",'stage'=>$stage,'model'=>$model];
                $events[]=['end'=>"php-$i",'status'=>200,'usage'=>$scenario==='unpriced' && $i===0?null:$chat+['cost'=>0.0]];
                $i++;
            }
        }
        if ($scenario==='fallback' || $scenario==='diagnostic-only') $events[]=['inventory_decline'=>'card rejected','index'=>0];
        $route=$scenario==='fallback'?'verified-template':($pages===2?'inventory-document':'inventory');
        $events[]=['route'=>$route];
        if ($scenario==='legacy') $events[]=['route'=>'verified-template'];
        $events[]=['finished'=>2,'success'=>true,'questions'=>5];
        file_put_contents($file,implode("\n",array_map('json_encode',$events)));
        $r=stemStudioImportCost($file);
        $complete=in_array($scenario,['inventory','inventory-document','legacy','fallback'],true);
        costCheck($complete?(!$r['issues'] && $r['route']===$route && $r['calls']===$pages*2):
            !empty($r['issues']),'Inventory metering '.$scenario);
    }
    $events=[['started'=>1,'version'=>1,'provider'=>'cheaper'],['route'=>'redraw'],
        ['start'=>'php-1','stage'=>'source','model'=>'gpt-6.1-terra'],
        ['start'=>'php-2','stage'=>'source','model'=>'deepseek-v4.1-flash-1214'],
        ['end'=>'php-2','status'=>200,'usage'=>$chat+['cost'=>0.012]],
        ['end'=>'php-1','status'=>200,'usage'=>$chat+['cost'=>0.035]],
        ['finished'=>2,'success'=>true]];
    file_put_contents($file,implode("\n",array_map('json_encode',$events)));
    $u=stemStudioImportCost($file);
    costCheck(!$u['issues'] && $u['route']==='redraw' && $u['calls']===2 && $u['nano']===47000000,'Overlapping usage and redraw');
} finally {unlink($file);}
echo "$checks cost checks passed\n";

costCheck(stemStudioPriceCall('gpt-6.2-sol',['prompt_tokens'=>8,'completion_tokens'=>3,'studio_estimate_pico'=>12345000])['nano']===12345,'direct estimate');
costCheck(stemStudioPriceCall('gpt-6.2-sol',['prompt_tokens'=>8,'completion_tokens'=>3,'cost'=>.00004])['nano']===40000,'fallback charge');
