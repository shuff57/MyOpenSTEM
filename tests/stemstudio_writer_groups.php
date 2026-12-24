<?php
// Offline capacity and ownership checks. Only the model is replaced. The
// request builder, reply validator, retry loop and field counts are real.
if (PHP_SAPI!=='cli') exit(2);
const STUDIO_TEST_RELAY=true;
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function writerCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function writerQuestion(int $index,int $width,string $kind): array {
    $row=['label'=>(string)($index+1),'directions'=>'','prompt'=>'Record each requested result.',
        'kind'=>'none','settings'=>'','box'=>[],'owner'=>0,
        'parts'=>array_map(static fn($i)=>"Trial $i ___",range(1,$width)),
        'responses'=>array_fill(0,$width,['kind'=>$kind,'box'=>[]])];
    $q=stemStudioInventoryQuestion($row,1,'Private synthetic source',null);
    if (!$q) throw new LogicException('Invalid synthetic inventory');
    return $q;
}
function writerAnswer(int $index,int $field,string $kind): string {
    if ($kind==='label') return str_pad('Name '.chr(65+intdiv($index,26)).chr(65+$index%26).chr(64+$field),80,'a');
    return (string)(100*($index+1)+$field);
}
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['model'=>'writer','provider'=>'claude'],
        'hint'=>['model'=>'checker','provider'=>'claude']]];
}
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $calls,$mode,$terra;
    $batch=$input['questions'];
    $calls[]=$batch;
    $indices=array_column($batch,'index');
    writerCheck($task===($terra?'hint':'draft') && $images===null,'Writer route or attachment changed');
    writerCheck(count($indices)<=10 && count(array_unique($indices))===count($indices),'Writer question limit or duplicate');
    $text=json_encode($input,JSON_THROW_ON_ERROR);
    writerCheck(!str_contains($text,'Private synthetic source'),'Private source leaked');
    if ($terra) {
        // Build the actual relay payload in memory. Never open a socket.
        $payload=StemStudioWorksheetModels::payload(StemStudioWorksheetModels::VISION,$instruction,$text,[],$schema);
        writerCheck($payload['max_tokens']===8192 && $payload['reasoning_effort']==='high' &&
            $payload['response_format']===['type'=>'json_object'] &&
            str_contains($payload['messages'][0]['content'],json_encode($schema)) &&
            $schema['properties']['keys']['items']['properties']['fields']['items']['required']===['field','type','answer'],
            'Reassess output headroom for the current relay limits and schema');
    }
    if ($mode==='throttle') throw new StemStudioModelRetry();
    if ($mode==='empty' || ($mode==='failed-first' && count($calls)===1)) return ['keys'=>[]];
    $keys=[];
    foreach ($batch as $row) {
        $index=$row['index'];
        $fields=[];
        foreach ($row['requestedFields'] as $request) {
            $id=$request['field'];
            if ($mode==='partial' && count($calls)===1 && $index===1 && $id===2) continue;
            $fields[]=['field'=>$id,'type'=>$request['kind']==='label'?'label':'number',
                'answer'=>writerAnswer($index,$id,$request['kind'])];
            if ($mode==='duplicate' && $index===1 && $id===1) $fields[]=end($fields);
        }
        $keys[]=['index'=>$index,'type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)];
        if ($mode==='duplicate' && $index===0) $keys[]=end($keys);
    }
    $reply=['keys'=>array_reverse($keys)];
    // Conservative size fixture for compact JSON, not a token estimate.
    if ($mode==='success') writerCheck(strlen(json_encode($reply))<=4096,'Oversized synthetic reply');
    return $reply;
}
function writerRun(int $count,int $width,string $kind,string $scenario='success',bool $singletons=false,bool $active=true): array {
    global $calls,$mode,$terra;
    $calls=[];
    $mode=$scenario;
    $terra=StemStudioWorksheetModels::$active=$active;
    $draft=['questions'=>array_map(static fn($i)=>writerQuestion($i,$width,$kind),range(0,$count-1)),'reviewNotes'=>''];
    stemStudioCompleteKeys($draft,$singletons);
    $summary=stemStudioImportSummary($draft);
    writerCheck($summary['questions']===$count && $summary['fields']===$count*$width,'Source field count changed');
    $missing=0;
    foreach ($draft['questions'] as $i=>$q) {
        writerCheck(empty($q['approved']) && empty($q['answerVerified']) && empty($q['verified']),
            'A writer response bypassed independent verification');
        $missing+=count(stemStudioPendingFields($q));
        foreach ($q['parts'] as $slot=>$part) {
            $key=$part['number']??$part['referenceKey']??$part['blankanswer']??null;
            if ($key===null) continue;
            writerCheck($key===writerAnswer($i,$slot+1,$kind),'Reversed replies changed question or field ownership');
            if ($kind==='value') writerCheck($part['type']===($width<=8?'number':'essay'),'Changed the native scoring limit');
        }
    }
    writerCheck($missing===$summary['fields']-$summary['keyed'] && ($missing>0)===($draft['reviewNotes']!==''),
        'Missing keys must remain visible for teacher review');
    return [count($calls),$summary['keyed']];
}

foreach ([[100,2,'value',10,13],[16,9,'value',8,16],[16,12,'value',8,16],[16,12,'label',8,16],
          [100,2,'label',10,13],[50,3,'value',10,10]] as [$n,$width,$kind,$expected,$original]) {
    writerCheck(writerRun($n,$width,$kind)===[$expected,$n*$width],'Incomplete short worksheet');
    $rows=array_merge(...$calls);
    writerCheck(array_column($rows,'index')===range(0,$n-1),'A first pass skipped or repeated a question');
    writerCheck(count(stemStudioProblemGroups($rows,10))===$original,'Independent checker grouping changed');
    foreach (stemStudioProblemGroups($rows,8) as $batch)
        writerCheck(count($batch)<=8 && count($batch)*$width<=16,'Independent checker field limit changed');
    writerCheck(count(stemStudioWriterGroups($rows,1))===$n,'One-question retries combined');
    if ($expected===$original) writerCheck(stemStudioProblemGroups($rows,10)===$calls,'Small worksheet repacked');
}

// First attempts precede retries. Terra splits one failed group into two.
// Other routes retry one at a time, always within the original 12 calls.
writerCheck(writerRun(100,2,'value','failed-first')===[12,200],'Two retry slots not preserved');
writerCheck(array_column(array_merge(...array_slice($calls,0,10)),'index')===range(0,99) &&
    array_column($calls[10],'index')===range(0,4) && array_column($calls[11],'index')===range(5,9),'Retry order changed');
writerCheck(writerRun(100,2,'value','failed-first',false,false)===[12,184] &&
    array_column($calls[10],'index')===[0] && array_column($calls[11],'index')===[1],'Ordinary writer retry policy changed');
writerCheck(writerRun(100,2,'value','partial')===[11,200] && array_column($calls[10],'index')===[1] &&
    array_column($calls[10][0]['requestedFields'],'field')===[2] &&
    !str_contains(json_encode($calls[10]),writerAnswer(1,1,'value')),'Retry contained an already completed key');
writerCheck(writerRun(100,2,'value','duplicate')===[12,197],'Duplicate indices or fields counted as success');
writerCheck(writerRun(100,2,'value','empty')===[12,0],'Empty replies must exhaust only the bounded retry budget');
writerCheck(writerRun(100,2,'value','throttle')===[1,0],'Throttling must stop the writer');
writerCheck(writerRun(8,2,'value','empty',true)===[8,0],'Singleton mode tried a second pass');
writerCheck(writerRun(16,2,'value','success',true)===[12,24],'Singleton mode exceeded the call cap');
writerCheck(writerRun(16,12,'written')===[12,144],'Written references must preserve the smaller call budget');

// A single long or unconstrained answer prevents compacting its whole
// group. The queue may be long enough to require manual keys here.
$rows=array_map(static fn($i)=>stemStudioKeyRequest(writerQuestion($i,12,'value'),$i),range(0,15));
foreach (['written','drawing','response','unknown','work','supplyUnits','decimalPlaces','long'] as $case) {
    $unsafe=$rows;
    foreach ($unsafe as &$row) {
        if ($case==='long') $row['drawing']=['context'=>str_repeat('X',4000)];
        elseif (in_array($case,['work','supplyUnits','decimalPlaces'],true)) $row['requestedFields'][0]['format']=[$case=>1];
        else $row['requestedFields'][0]['kind']=$case;
    }
    unset($row);
    writerCheck(stemStudioWriterGroups($unsafe,10)===stemStudioProblemGroups($unsafe,10),'Expanded a long or unknown field');
}
$unsafe=$rows;
$unsafe[0]['requestedFields'][0]['kind']='written';
$unsafe[2]['requestedFields'][0]['format']=['printedUnit'=>'kg'];
$groups=stemStudioWriterGroups($unsafe,10);
writerCheck(count($groups)===9 && count($groups[0])===1 && count($groups[1])===2,'Mixed answer or printed unit grouping');

$rows=array_map(static fn($i)=>stemStudioKeyRequest(writerQuestion($i,2,'value'),$i),range(0,99));
$small=array_slice($rows,0,80);
writerCheck(stemStudioWriterGroups($small,10)===stemStudioProblemGroups($small,10),'Ten calls already leave retry room');
$large=$rows;
$large[0]['requestedFields']=array_map(static fn($i)=>['kind'=>'label','field'=>$i],range(1,17));
writerCheck(stemStudioWriterGroups($large,10)[0]===[$large[0]],'Oversized label diagram must keep a dedicated batch');
$questions=[];
foreach ($rows as $i=>&$row) {
    if ($i%2) continue;
    $row['figureRequired']=true;
    if ($i<60) $questions[$i]['diagram']['id']=$i<20?'shared':"drawing-$i";
}
unset($row);
$groups=stemStudioWriterGroups($rows,10,$questions);
$flat=array_merge(...$groups);
writerCheck(array_column($flat,'index')===[...range(1,99,2),...range(0,98,2)],'Stable order within text and image queues');
writerCheck(count($groups[5])===10 && count($groups[6])===4,'Shared image or distinct image limit changed');
foreach ($groups as $group) {
    $images=[];
    foreach ($group as $row) {
        writerCheck($row['figureRequired']===$group[0]['figureRequired'],'Image failure could affect plain text');
        $i=$row['index'];
        if ($row['figureRequired']) $images[$questions[$i]['diagram']['id']??"missing-$i"]=true;
    }
    writerCheck(count($images)<=4,'Distinct or missing images exceeded their reservation');
}

// Real table chunks can share an index, including a small final chunk.
// Their cell addresses and order must survive packing unchanged.
$cells=[];
foreach (range(1,21) as $r) foreach (range(1,4) as $c) $cells[]=[$r,$c];
$chunks=stemStudioCellRequests(['index'=>100,'tableBlanks'=>count($cells),'cellOrder'=>$cells]);
writerCheck(array_column($chunks,'tableBlanks')===[80,4],'Table chunk fixture changed');
$rows=array_map(static fn($i)=>stemStudioKeyRequest(writerQuestion($i,3,'value'),$i),range(0,99));
array_splice($rows,5,0,$chunks);
array_splice($rows,15,0,[$rows[15]]);
$groups=stemStudioWriterGroups($rows,10);
writerCheck(array_merge(...$groups)===$rows,'Changed cell addresses, repeats or row order');
foreach ($groups as $group) {
    writerCheck(count($group)===count(array_unique(array_column($group,'index'))),'An index was reused within a batch');
    $fields=0;
    foreach ($group as $row) $fields+=$row['tableBlanks']??count($row['requestedFields']);
    $limit=array_column($group,'tableBlanks')?16:24;
    writerCheck($fields<=$limit || count($group)===1,'A table or field reservation overflowed');
}
echo "Writer groups: $checks checks passed\n";
