<?php
// Exercise the production two-fiber scheduling, local file transport only.
// A multi-chunk table is one verification unit, even when the two solves
// for it are in flight at once. No access to provider code or site config.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
class StemStudioModelRetry extends RuntimeException { public bool $throttled=true; }
function stemStudioModelReady(string $unused): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function parallelGuard($condition,string $why): void {
    if (!$condition) throw new LogicException($why);
}
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $log,$scenario,$progress,$peak;
    $compare=isset($input['pairs']);
    $problems=$input[$compare?'pairs':'problems'];
    $first=$problems[0]['requestedFields'][0]['field'];
    $index=$problems[0]['index'];
    $log[]=($compare?'C':'S').$index.'.'.$first;
    parallelGuard(count($problems)===1 && $images===null,'Field group lost its bounds');
    if (!$compare) parallelGuard(!preg_match('/proposed|PRIVATE|referenceKey|tableCells|seal/i',json_encode($input)),'A key was sent to the blind solver');
    $progress++;
    $peak=max($peak,$progress);
    $file=$first===1?__FILE__:__DIR__.'/stemstudio_pipeline.php';
    $h=curl_init('file://'.$file);
    curl_setopt($h,CURLOPT_RETURNTRANSFER,true);
    $data=StemStudioParallel::send($h);
    $progress--;
    parallelGuard($data===file_get_contents($file),'Responses crossed between fibers');
    if ($scenario==='throttle' && !$compare && $first===1) throw new StemStudioModelRetry();
    if ($scenario==='failure' && $compare && $first===17 && !$index) throw new RuntimeException('Unsuccessful group');
    $fields=[];
    foreach ($problems[0]['requestedFields'] as $entry) {
        $id=$entry['field'];
        $answer=(string)(1000*($index+1)+$id);
        if ($compare) {
            parallelGuard($entry['independent']===$answer && $entry['proposed']['answer']===$answer,'Field alignment');
            $fields[]=['field'=>$id,'verdict'=>'agree','check'=>'The value matches this column and row exactly.'];
        } else $fields[]=['field'=>$id,'solution'=>$answer];
    }
    if ($scenario==='missing' && $first===17 && !$index) array_pop($fields);
    return ['results'=>[['index'=>$index,'fields'=>array_reverse($fields)]]];
}
function parallelSource(int $i): array {
    $q=['worksheetImport'=>true,'prompt'=>"Complete the table.\nTrial | Reading A | Reading B\n".
        implode("\n",array_map(fn($n)=>"Test $n | ___ | ___",range(1,16))),
        'type'=>'essay','points'=>2,'sourceLabel'=>'PRIVATE file',
        'tableCells'=>array_map(fn($id)=>(string)(1000*($i+1)+$id),range(1,32))];
    $table=stemStudioSourceResponseTable($q['prompt']);
    $q['referenceKey']=stemStudioTableReference($table,$q['tableCells']);
    return $q;
}
foreach (['normal','serial','missing','failure','throttle','cap'] as $scenario) {
    $CFG['GEN']['stem_worksheet_parallel']=$scenario!=='serial';
    $draft=['questions'=>array_map('parallelSource',range(0,$scenario==='cap'?10:1))];
    $log=[];
    $peak=$progress=0;
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $checks=array_map(static fn($q)=>!empty($q['verified']) && !empty($q['answerSeal']) &&
        stemStudioVerification($q)!==null,$draft['questions']);
    $expected=match($scenario) {
        'throttle'=>[false,false],
        'missing','failure'=>[false,true],
        'cap'=>array_merge(array_fill(0,8,true),[false,false,false]),
        default=>[true,true]
    };
    parallelGuard($checks===$expected,'Incorrect whole-question verification for '.$scenario);
    parallelGuard($progress===0 && $peak===($scenario==='serial'?1:2),'Concurrency bound for '.$scenario);
    if ($scenario==='normal') parallelGuard(array_slice($log,0,4)===['S0.1','S0.17','C0.1','C0.17'],'Two solves must precede comparisons');
    if ($scenario==='serial') parallelGuard(array_slice($log,0,4)===['S0.1','C0.1','S0.17','C0.17'],'Serial switch ignored');
    if ($scenario==='throttle') parallelGuard(count($log)===2,'New work started after throttling');
    if ($scenario==='cap') parallelGuard(count($log)===32,'Shared provider call allowance exceeded');
}
echo "Parallel field checks, serial fallback, isolation, partial failures and call bounds passed\n";
