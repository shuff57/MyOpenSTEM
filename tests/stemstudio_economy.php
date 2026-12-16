<?php
// Offline only. No real model or credential is used, including with the optional
// student-page corpus. Fixture rows stand in for the independent vision read.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checks = 0;
function economyCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    $checks++;
}
function stemStudioModelReady($task='draft') { return true; }
function stemStudioModelSettings() {
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'claude-sonnet-5-5'],
        'hint'=>['provider'=>'claude','model'=>'claude-haiku-5-5']]];
}
function stemStudioModel($instruction,$data,$task,$schema,$image) {
    global $read,$calls;
    $calls[]=$data;
    if ($task==='hint') {
        economyCheck($data===['page'=>1] && !empty($image['source']['data']),'vision read was not blind');
        $meter=StemStudioUsage::$active;
        if ($meter) $meter->end($meter->start('claude-haiku-5-5'),200,['usage'=>['input_tokens'=>1000,'output_tokens'=>100]]);
        return $read;
    }
    economyCheck(count($data['questions'])===1,'retry scope');
    return ['keys'=>[['index'=>$data['questions'][0]['index'],'type'=>'number','answer'=>'4']]];
}

$rows=stemStudioSimplePage("Find each sum.\n1) (-7) + 11     2) 3 + 8\nFind each difference.\n3) 2 − (-2)");
$read=['simple'=>true,'rows'=>$rows];
$draft=stemStudioPageMatch($rows,$read,7,'Review');
economyCheck(array_column($draft['questions'],'number')===['4','11','4'],'signed results');
economyCheck($draft['questions'][0]['sourcePage']===7,'page offset');
foreach (['label'=>'2','expression'=>'(-7) - 11','direction'=>'Find each difference.'] as $field=>$bad) {
    $changed=$read;
    $changed['rows'][0][$field]=$bad;
    economyCheck(stemStudioPageMatch($rows,$changed,1,'')===null,'source mismatch');
}
foreach ([[],['simple'=>false,'rows'=>$rows],['simple'=>true,'rows'=>array_reverse($rows)],['simple'=>true,'rows'=>array_slice($rows,1)]] as $bad) {
    economyCheck(stemStudioPageMatch($rows,$bad,1,'')===null,'unsafe page accepted');
}
foreach (['1) 4 + 7','3) 4 - 2','2) 1 2 + 3','2) 2^3 + 4','2) 2 ÷ 0','2) 5 ÷ 2','2) 4 + 6 m','2) 7 - 3 = 4','2) (1)2 + 1','Draw the diagram.'] as $bad) {
    economyCheck(stemStudioSimplePage("Calculate.\n1) 2 + 1\n$bad")===null,'unsupported page '.$bad);
}
for ($a=-12;$a<=12;$a++) {
    for ($b=-12;$b<=12;$b++) {
        foreach (['+'=>$a+$b,'-'=>$a-$b,'×'=>$a*$b,'÷'=>$b && $a%$b===0 ? intdiv($a,$b) : null] as $op=>$want) {
            $s="($a) $op ($b)";
            economyCheck(stemStudioIntegerPair($s)===$want,'integer evaluation');
            economyCheck((stemStudioIndependentNumber("Calculate. $s")[0]??null)===$want,'independent check');
        }
    }
}
$header="# | Mass m | Velocity v | Momentum p\n";
foreach (['1 | 2 kg | 3 m/s | [blank]'=>'6 kg·m/s','2 | [blank] | 2 m/s | 10 kg·m/s'=>'5 kg',
          '3 | 4 kg | [blank] | 1 kg·m/s'=>'0.25 m/s'] as $row=>$want) {
    $q=['type'=>'essay','prompt'=>$header.$row];
    $q['referenceKey']=stemStudioCalculatedReference($q);
    economyCheck(str_ends_with($q['referenceKey'],'= '.$want) && !stemStudioVerifiedArithmetic($q),'table candidate verified itself');
}
foreach (['1 | 2 g | 3 m/s | [blank]','1 | [blank] | 0 m/s | 10 kg·m/s','1 | [blank] | 3 m/s | 1 kg·m/s',
          '1 | 2 kg | [blank] | [blank]','1 | 2 kg | 2 m/s | 6 kg·m/s'] as $bad) {
    economyCheck(stemStudioProductTable($header.$bad)===null,'bad table');
}
$job=['state'=>'ready','fingerprint'=>'doc','draft'=>$draft];
$job['draft']['questions'][1]=['type'=>'essay','prompt'=>'2 + 2','worksheetImport'=>true,'verified'=>false];
$job['draft']['questions'][2]=['type'=>'essay','prompt'=>'Describe two plus two.','worksheetImport'=>true,'verified'=>false];
$job['draft']['reviewNotes']='2 responses need a manual key or rubric. ';
$plan=stemStudioImportRetryPlan($job,'doc');
economyCheck($plan===[1,2],'missing keys');
$calls=[];
$fixed=stemStudioRetryMissingKeys($job['draft'],$plan,'Retry');
economyCheck(count($calls)===1 && $calls[0]['questions'][0]['index']===1,'retired good question or local answer');
economyCheck($fixed['questions'][0]===$draft['questions'][0] && empty($fixed['questions'][2]['verified']),'preserve unrelated and hold uncertain');
$job['draft']['questions'][1]['sourceWarning']='ambiguous';
economyCheck(stemStudioImportRetryPlan($job,'doc')===null,'source warning must block reuse');

stemStudioWorkspace(function($dir) use ($argv) {
    global $CFG,$calls,$read;
    $secret=str_repeat('x',32);
    $one=stemStudioRedrawCache(2,$dir,$secret,__FILE__);
    economyCheck(is_dir($one) && $one!==stemStudioRedrawCache(3,$dir,$secret,__FILE__),'teacher scope');
    economyCheck($one!==stemStudioRedrawCache(2,$dir,$secret,__DIR__.'/../includes/stemstudio.php'),'renderer scope');
    economyCheck(stemStudioRedrawCache(0,$dir,$secret,__FILE__)===null,'anonymous cache');
    if (empty($argv[1])) return;
    $eligible=[];
    foreach (glob($argv[1].'/*.pdf') as $p) {
        $text=stemStudioPdfProcess(['/usr/bin/pdftotext','-layout',$p,'-'],32000);
        if (stemStudioSimplePage($text)) $eligible[]=basename($p);
    }
    economyCheck($eligible===['integer.pdf'],'unexpected eligible pages');
    $cfg=stemStudioModelSettings()['document']['draft'];
    $CFG['GEN']['stem_ai_claude_key_file']=__FILE__;
    $CFG['GEN']['stem_import_usage_dir']=$dir;
    $calls=[];
    $read=['simple'=>true,'rows'=>[]];
    foreach (['(-12) + 7','(-10) + (-7)','(-6) + 12','8 + 7','3 + 4','(-45) + 9','(-1) + (-46)','(-30) + 10',
        '(-34) + 50','38 + (-5)','2 - (-2)','(-1) - 10','8 - 7','(-8) - (-6)'] as $i=>$expr) {
        $read['rows'][]=['label'=>(string)($i+1),'direction'=>$i<10?'Find each sum.':'Find each difference.','expression'=>$expr];
    }
    $pdf=$argv[1].'/integer.pdf';
    $result=stemStudioConvertDocument(['type'=>'document','bytes'=>file_get_contents($pdf)],'Signed arithmetic');
    economyCheck(array_map('intval',array_column($result['questions'],'number'))===[-5,-17,6,15,7,-36,-47,-20,16,33,4,-11,1,-2],'publisher answers');
    $usage=stemStudioImportCost(glob("$dir/*.jsonl")[0]);
    economyCheck(!$usage['issues'] && $usage['route']==='verified-text' && $usage['nano']===150000 && count($calls)===1,'text pricing');
    $read['rows'][0]['expression']='12 + 7';
    economyCheck(stemStudioTryTextPage($pdf,$pdf,1,'Changed',$cfg)===null,'vision discrepancy');
});
echo "$checks economy checks passed\n";
