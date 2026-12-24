<?php
// A spelling with a slash is not added on its own, even where it is the key's
// unit: the question may ask for one written form. Real engine, a stand-in
// model, no network or database.
define('SIM_NAME','plantcell');
require 'tests/sim_engine.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once 'includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function unitCheck(bool $condition,string $context):void {
    global $checks;
    ++$checks;
    if (!$condition) throw new RuntimeException($context);
}
function slashCheck(string $prompt,array $header,array $givens,array $keys,array $variants):void {
    global $DBH;
    $rows=[$header];
    foreach ($keys as $i=>$key) $rows[]=[$givens[$i],['answer'=>$key,'points'=>1]];
    $item=['title'=>'Page 1 · 2','type'=>'table','points'=>count($keys),'worksheetImport'=>true,'approved'=>false,
        'prompt'=>$prompt,'table'=>['caption'=>'Units','columnHeaders'=>true,'rowHeaders'=>true,'rows'=>$rows]];
    stemStudioRecordCheck($item,'fields');
    $draft=['questions'=>[$item]];
    stemStudioExpandTableAccepts($draft,function ($system,$data) use ($variants) {
        if (isset($data['cells'])) return ['results'=>array_map(fn($c)=>['index'=>$c['index'],'variants'=>$variants],
            $data['cells'])];
        // The reader confirms nothing.
        return ['results'=>array_map(fn($c)=>['index'=>$c['index'],'verdict'=>'different'],$data['pairs'])];
    });
    $item=$draft['questions'][0];
    foreach ($keys as $i=>$key) unitCheck(($item['table']['rows'][$i+1][1]['accept']??[])===[],
        "$prompt added ".json_encode($item['table']['rows'][$i+1][1]['accept']??[]));
    $item['approved']=true;
    foreach ($givens as $i=>$given) {
        if (!str_contains($given,'/')) continue;
        $response=[];
        foreach ($keys as $j=>$key) $response['qn'.(1000+$j)]=$given;
        $got=stemStudioTrial($DBH,$item,$response,true)['parts'][$i]['credit'];
        unitCheck((float)$got===0.0,"$prompt took the given $given back");
    }
}
slashCheck('Rewrite each unit of acceleration in its simplest exponent form.',['Unit as printed','Simplified unit'],
    ['m/s/s','cm/s/s'],['m/s²','cm/s²'],['m/s/s','cm/s/s']);
slashCheck('Unit 3 review. Write each formula.',['Quantity','Formula'],['density','speed'],['m/V','s/h'],
    ['m / V','s / h','m/V/1']);
slashCheck('Fill in the units.',['Quantity','Units'],['acceleration','density'],['m/s²','g/mL'],
    ['m/s/s','g/mL/1','m s/s/s','M/S/S','g / mL']);
echo "$checks unit spelling checks passed\n";
