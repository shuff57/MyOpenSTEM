<?php
// The existing native diagram accepts 26 labels. The importer must not
// reduce them to 12 prompts, flatten the key, or drop a missing middle ID.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$calls=[];
$checks=0;
function labelAssert(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
function stemStudioModelSettings(): array {return ['document'=>['draft'=>['provider'=>'claude']]];}
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $calls,$scenario,$n;
    $ids=array_column($input['questions'][0]['requestedFields'],'field');
    labelAssert(!str_contains(json_encode($input),'Private') && count($input['questions'])===1 && $images,'Unsafe writer input');
    $calls[]=$ids;
    $fields=[];
    foreach (array_reverse($ids) as $id) {
        if ($scenario==='explanation' && $id===$n) {
            $fields[]=['field'=>$id,'answer'=>'Private explanation of the function.','type'=>'essay'];
            continue;
        }
        $bad=$id===9 && (count($calls)===1 || $scenario==='incomplete');
        $fields[]=['field'=>$id,'answer'=>$bad?'one or two':'Private'.chr(64+$id),'type'=>'label'];
    }
    return ['keys'=>[['index'=>0,'answer'=>'','type'=>'multipart','fields'=>$fields]]];
}
function labelInventory(int $count,bool $pin=false): array {
    $parts=$fields=[];
    foreach (range(0,$count-1) as $i) {
        $parts[]=chr(65+$i).($i%2?' [blank]':'');
        $x=50+180*($i%5);
        $y=36+158*intdiv($i,5);
        $fields[]=['kind'=>'label','box'=>$pin?[$x,$y,$x+130,$y+65]:[]];
    }
    return ['label'=>'7','prompt'=>'Identify the indicated structures.','directions'=>'','kind'=>'schematic',
        'box'=>[10,10,990,990],'settings'=>'','owner'=>0,'parts'=>$parts,'responses'=>$fields];
}
$scan=imagecreatetruecolor(1600,1200);
imagefill($scan,0,0,0xffffff);
foreach (range(0,25) as $i) {
    imagestring($scan,5,35+($i%5)*285,60+intdiv($i,5)*189,chr(65+$i),0);
}
foreach ([[13,'incomplete'],[13,'unpinned'],[26,'pinned'],[26,'unpinned']] as [$n,$scenario]) {
    $calls=[];
    $q=stemStudioInventoryQuestion(labelInventory($n,$scenario==='pinned'),1,'Practice',$scan);
    labelAssert($q && stemStudioLongLabelLayout($q),'Rejected long diagram');
    labelAssert(count(stemStudioPendingFields($q))===$n && count(stemStudioDraftModelItem($q)['parts'])===$n,'Truncated layout');
    $draft=['questions'=>[$q],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    labelAssert($calls===[range(1,$n),[9]],'A retry sent existing answers or lost an address');
    $q=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
    $stats=stemStudioImportSummary($draft);
    labelAssert($stats['fields']===$n && $stats['keyed']===$n-($scenario==='incomplete'?1:0),'Incorrect field count');
    labelAssert(abs(array_sum(array_column($q['parts'],'points'))-1)<0.00001,'Changed question points');
    if ($scenario==='incomplete') {
        labelAssert(!$q['verified'] && $q['parts'][8]['blankanswer']==='' && $q['parts'][9]['blankanswer']==='PrivateJ' &&
            stemStudioNeedsReference($q) && !stemStudioCheckableFields($q),'An unkeyed position shifted its neighbour');
        try {
            stemStudioCompileQuestion(['approved'=>true]+$q,true);
            labelAssert(false,'Manual approval concealed a missing key');
        } catch (InvalidArgumentException $e) {
            labelAssert(str_contains($e->getMessage(),'accepted answer'),'Unexpected rejection');
        }
        $q['parts'][8]['blankanswer']='PrivateI';
    }
    labelAssert(!stemStudioNeedsReference($q) && !stemStudioUnkeyedMultipart($q),'Completed diagram still missing a label');
    $pin=$scenario==='pinned';
    labelAssert(count(array_column($q['parts'],'pin'))===($pin?$n:0),'Incomplete automatic pin set');
    labelAssert((bool)stemStudioCheckableFields($q)===!$pin,'Placement review or field comparison bypassed');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    labelAssert(substr_count($student['html'],'<input')===$n && !str_contains(json_encode($student),'Private') &&
        substr_count($student['html'],'studio-answer-pin')===($pin?$n:0),'Missing input or private data in learner view');
    $_POST=[];
    foreach ($q['parts'] as $i=>$part) {
        labelAssert($part['blankanswer']==='Private'.chr(65+$i),'Key order');
        $_POST['qn'.(1000+$i)]=$i===8?'wrong':$part['blankanswer'];
    }
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    labelAssert(count($result['raw'])===$n && $result['raw'][8]==0 && array_sum($result['raw'])==$n-1,'Wrong label score');
}
// A separate explanation belongs after the picture. Preserve both its
// teacher reference and all label addresses across an out-of-order retry.
$calls=[];
$n=17;
$scenario='explanation';
$row=labelInventory($n);
$row['parts'][16]='Explain the function of structure J.';
$row['responses'][16]['kind']='written';
$q=stemStudioInventoryQuestion($row,1,'Practice',$scan);
labelAssert($q && stemStudioLongLabelLayout($q) && count(stemStudioPendingFields($q))===17,'Written follow-up merged into labels');
$draft=['questions'=>[$q],'reviewNotes'=>''];
stemStudioCompleteKeys($draft);
$q=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
labelAssert($calls===[range(1,17),[9]] && $q['parts'][8]['blankanswer']==='PrivateI' &&
    $q['parts'][16]['type']==='essay' && $q['parts'][16]['referenceKey']==='Private explanation of the function.' &&
    !stemStudioNeedsReference($q) && stemStudioLongLabelLayout($q),'Lost explanation, key or retry address');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
labelAssert(substr_count($student['html'],'<input')===16 && substr_count($student['html'],'<textarea')===1 &&
    !str_contains(json_encode($student),'Private'),'Written follow-up leaked a key or lost an answer box');
foreach (['pinned','two-blanks','unrequested','middle'] as $bad) {
    $copy=$row;
    if ($bad==='pinned') $copy['responses'][16]['box']=[10,10,150,55];
    if ($bad==='two-blanks') $copy['parts'][16]='Explain the difference between ___ and ___.';
    if ($bad==='unrequested') $copy['parts'][16]='Q';
    if ($bad==='middle') {
        $copy['parts'][9]='Why are these connected?';
        $copy['responses'][9]['kind']='written';
    }
    labelAssert(stemStudioInventoryQuestion($copy,1,'Practice',$scan)===null,'Invalid explanation accepted: '.$bad);
}
foreach (['mixed','noname','duplicate','owner','source','too-many','two-blanks'] as $bad) {
    $row=labelInventory($bad==='too-many'?27:15);
    if ($bad==='mixed') $row['responses'][9]['kind']='written';
    if ($bad==='noname') $row['parts'][1]='___';
    if ($bad==='duplicate') $row['parts'][1]='A [blank]';
    if ($bad==='owner') $row['owner']=3;
    if ($bad==='source') { $row['box']=[]; $row['kind']='none'; }
    if ($bad==='two-blanks') $row['parts'][1]='B ___ and ___';
    labelAssert(stemStudioInventoryQuestion($row,1,'Practice',$scan)===null,'Invalid diagram passed: '.$bad);
}
echo "$checks long diagram field, retry, review, privacy and native grade checks passed\n";
