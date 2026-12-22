<?php
// Isolated authoring metadata test. Synthetic cards and an in-memory database.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioanswerseal.php';
require_once __DIR__.'/../includes/stemstudiosourcelinks.php';
require_once __DIR__.'/../includes/stemstudiopublished.php';

$checks=0;
function sourceCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function sourceCard(int $id): array {
    return [
        'type'=>'multipart','worksheetImport'=>true,'title'=>'Practice '.$id,
        'sourcePage'=>1+intdiv($id,10),'sourceLabel'=>'  Example sheet  ',
        'prompt'=>'Explain the diagram.','referenceKey'=>'Private note '.$id,'points'=>3,
        'diagram'=>['id'=>'studio-'.hash('sha256','diagram '.$id),'alt'=>'Chart',
            'params'=>['width'=>400,'height'=>280],'originalCrop'=>['id'=>'studio-'.hash('sha256','crop '.$id)]],
        'parts'=>[
            ['type'=>'number','prompt'=>'First reading','number'=>'7','tolerance'=>0.25,'points'=>1.0],
            ['type'=>'essay','prompt'=>'Explain','rubric'=>'Original','points'=>2]],
        'approved'=>false,'verified'=>true,'answerVerified'=>true,'verification'=>'Checked',
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','test page')],
        'answerCheck'=>'checked','sourceWarning'=>'Check your labels.'
    ];
}
function sourceSave(array $questions,array $links): array {
    $draft=['title'=>'Test draft','questions'=>$questions,'sourceLinks'=>stemStudioSourceLinks($links)];
    return json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
}
function sourceExpect(array $link,array $indices): array {
    return ['batch'=>$link['batch'],'match'=>$link['match'],'indices'=>$indices];
}
function sourceReject($input,array $card): void {
    try {
        stemStudioSourceLinks($input);
        sourceCheck(false,'Malformed metadata passed the draft parser.');
    } catch (InvalidArgumentException $e) {}
    $draft=['questions'=>[$card],'sourceLinks'=>$input];
    sourceCheck(stemStudioReconnectGroups($draft,4,9)===[],'Malformed metadata linked an upload.');
}
function sourceIssue(array $questions): ?array {
    return stemStudioIssueSourceLink(['questions'=>$questions],hash('sha256','fixture bytes'),4,9);
}
function sourceResolve(array $questions,array $links): array {
    return stemStudioReconnectGroups(sourceSave($questions,$links),4,9);
}

$secret=str_repeat('a',32);
$CFG=['GEN'=>['filesigsecret'=>[$secret]]];
$a=sourceCard(1);
$b=sourceCard(2);
$c=sourceCard(3);
$held=$a;
unset($held['sourceCheck']);
$heldLink=sourceIssue([$held,$b]);
$detached=stemStudioPublishedSource($held);
sourceCheck($detached['sourcePage']===$held['sourcePage'] && stemStudioSourceCardDigest($detached)===null,
    'An assigned copy can keep a page number but never its live source link.');
sourceCheck(sourceResolve([$b,$detached],[$heldLink])===[sourceExpect($heldLink,[0])],
    'A copy inherited a deleted card’s source group.');
sourceCheck(sourceResolve([$b,$detached,$held],[$heldLink])===[sourceExpect($heldLink,[0,2])],
    'Adding a detached copy made the original upload ambiguous.');
$a['answerSeal']=stemStudioAnswerSeal($a);
$before=serialize($a);
$sha=hash('sha256','fixture bytes');
$one=sourceIssue([$a,$b]);
$two=sourceIssue([$c]);
sourceCheck(is_array($one) && is_array($two),'Failed to issue links.');
sourceCheck(array_keys($one)===['batch','match','rows'] && count($one['rows'])===2,'Unexpected shape.');
sourceCheck((bool)preg_match('/^[a-f0-9]{32}$/D',$one['batch']) &&
    $one['match']===hash('sha256','studio-source-v1:'.$one['batch'].':'.$sha),'Incorrect file match.');
sourceCheck($one['batch']!==$two['batch'] && $one['match']!==$two['match'],'Reused file identity.');
sourceCheck(!str_contains(json_encode($one),$sha) &&
    !str_contains(json_encode($one),$a['referenceKey']),'Saved the raw digest or private material.');
sourceCheck(serialize($a)===$before && $a['answerSeal']===stemStudioAnswerSeal($a),'Source signing changed the answer seal.');
sourceCheck(stemStudioSourceLinks([])===[] && stemStudioReconnectGroups(['questions'=>[$a]],4,9)===[],'Missing links.');
$draft=sourceSave([$a,$b,$c],[$one,$two]);
$expected=[sourceExpect($one,[0,1]),sourceExpect($two,[2])];
sourceCheck(stemStudioReconnectGroups($draft,4,9)===$expected,'Save and reopen.');
$db=new PDO('sqlite::memory:');
$db->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER,ownerid INTEGER,kind TEXT,revision INTEGER,document TEXT,modified INTEGER)');
$db->exec("INSERT INTO imas_stemstudio VALUES (4,9,'draft',1,'{}',0)");
$saved=stemStudioSave($db,4,9,'draft',1,$draft);
$reopened=stemStudioLoad($db,4,9,'draft');
sourceCheck($reopened===$saved && stemStudioReconnectGroups($reopened['document'],4,9)===$expected,
    'Stored metadata changed during a native draft round trip.');
sourceCheck(stemStudioLoad($db,4,10,'draft')['document']===null,'Wrong owner loaded a source.');
try {
    stemStudioSave($db,4,9,'draft',1,['questions'=>[$c]]);
    sourceCheck(false,'An out-of-date save succeeded.');
} catch (StemStudioConflict $e) {}
sourceCheck(stemStudioLoad($db,4,9,'draft')===$saved,'A stale save replaced the links.');
sourceCheck(stemStudioReconnectGroups($draft,5,9)===[] && stemStudioReconnectGroups($draft,4,10)===[] &&
    stemStudioReconnectGroups($draft,9,4)===[],'Wrong assessment or teacher.');
sourceCheck(stemStudioReconnectGroups($draft,0,9)===[] && stemStudioReconnectGroups($draft,4,-9)===[],'Nonpositive context.');
sourceCheck(stemStudioReconnectGroups(['questions'=>[2=>$a]]+$draft,4,9)===[],'Sparse question list.');
$edited=array_reverse($a,true);
$edited['diagram']=array_reverse($edited['diagram'],true);
$edited['parts'][0]=array_reverse($edited['parts'][0],true);
$edited['sourceLabel']=trim($a['sourceLabel']);
foreach (['approved','verified','answerVerified','verification','answerSeal','answerCheck','sourceWarning'] as $flag)
    unset($edited[$flag]);
sourceCheck(sourceResolve([$c,$edited,['type'=>'essay'],$b],[$one,$two])===
    [sourceExpect($one,[1,3]),sourceExpect($two,[0])],'Reordering or refreshed status lost a group.');
$edited['approved']=true;
sourceCheck(sourceResolve([$edited],[$one])===[sourceExpect($one,[0])],'Approval broke the source link.');
sourceCheck(sourceResolve([$a,$edited,$b],[$one])===[sourceExpect($one,[2])],'A duplicate current card was linked.');
$dupe=sourceIssue([$a,$edited,$b]);
sourceCheck(sourceResolve([$a,$b],[$dupe])===[sourceExpect($dupe,[1])],'A duplicate original became eligible after a deletion.');
$partial=$dupe;
$partial['rows'][0]=str_repeat('0',64);
sourceCheck(sourceResolve([$a,$b],[$partial])===[sourceExpect($partial,[1])],'A damaged row hid a duplicate.');
$independent=sourceIssue([$a,$c]);
sourceCheck(sourceResolve([$a,$b,$c],[$partial,$independent])===
    [sourceExpect($partial,[1]),sourceExpect($independent,[2])],'A different upload overrode duplicate evidence.');
$overlap=sourceIssue([$edited,$c]);
sourceCheck(sourceResolve([$a,$b,$c],[$one,$overlap])===
    [sourceExpect($one,[1]),sourceExpect($overlap,[2])],'Matching two source uploads must remain ambiguous.');
$again=sourceIssue([$a,$b]);
sourceCheck(sourceResolve([$a,$b],[$one,$again])===[],'Repeated upload silently chose an owner.');
sourceCheck(sourceResolve([$b,$c],[$one,$two])===[sourceExpect($one,[0]),sourceExpect($two,[1])],
    'Deleting an unrelated card broke surviving indices.');

$changes=[];
foreach (['type'=>'number','sourcePage'=>2,'title'=>'Renamed','sourceLabel'=>'Different file',
    'referenceKey'=>'Changed key','points'=>4,'prompt'=>'Edited','worksheetImport'=>false,
    'diagram'=>['id'=>$a['diagram']['id']],'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)],
    'parts'=>array_reverse($a['parts']),'extra'=>'not signed'] as $field=>$value)
    $changes[]=[$field=>$value]+$a;
foreach (['id','alt'] as $k) {
    $q=$a;
    $q['diagram'][$k]='replacement';
    $changes[]=$q;
}
$q=$a; $q['diagram']['originalCrop']['id']='different'; $changes[]=$q;
$q=$a; $q['diagram']['params']['width']++; $changes[]=$q;
$q=$a; $q['parts'][0]['number']='8'; $changes[]=$q;
$q=$a; $q['parts'][0]['approved']=true; $changes[]=$q;
$q=$a; $q['parts'][1]['rubric']='Revision'; $changes[]=$q;
$q=$a; unset($q['sourceCheck']); $changes[]=$q;
foreach ($changes as $index=>$q)
    sourceCheck(sourceResolve([$q,$b],[$one])===[sourceExpect($one,[1])],'Changed card matched at '.$index);
foreach (['batch','match'] as $field) {
    $changed=$one;
    $changed[$field]=$two[$field];
    sourceCheck(sourceResolve([$a,$b],[$changed])===[],'Swapped '.$field.' passed.');
}
$changed=$one;
$changed['rows'][0]=$two['rows'][0];
sourceCheck(sourceResolve([$a,$b,$c],[$changed])===[sourceExpect($one,[1])],'Signature moved between uploads.');
$changed=$one;
$changed['rows'][0]=$one['rows'][1];
sourceCheck(sourceResolve([$a,$b],[$changed])===[],'Repeated signature.');
$changed=$one; array_pop($changed['rows']);
sourceCheck(sourceResolve([$a],[$changed])===[],'Truncated signed membership.');
$changed=$one; $changed['rows'][0]=$a['answerSeal'];
sourceCheck(sourceResolve([$a],[$changed])===[],'An answer seal substituted for a source signature.');
foreach ([null,[],[''],true,'short',[str_repeat('b',32),$secret]] as $bad) {
    $CFG['GEN']['filesigsecret']=$bad;
    sourceCheck(stemStudioReconnectGroups($draft,4,9)===[],'A missing, rotated or invalid key passed.');
    if ($bad!==[str_repeat('b',32),$secret]) sourceCheck(sourceIssue([$a])===null,'Malformed key issued a link.');
}
$CFG['GEN']['filesigsecret']=$secret;
sourceCheck(stemStudioReconnectGroups($draft,4,9)===$expected,'Scalar key compatibility.');
foreach (['',str_repeat('A',64),substr($sha,1),$sha."\n",$sha.'0'] as $bad)
    sourceCheck(stemStudioIssueSourceLink($draft,$bad,4,9)===null,'Malformed SHA-256.');
sourceCheck(stemStudioIssueSourceLink($draft,$sha,0,9)===null &&
    stemStudioIssueSourceLink($draft,$sha,4,-1)===null,'Issued for invalid context.');
foreach ([0,-1,'1',1.0,null,true] as $page)
    sourceCheck(sourceIssue([['sourcePage'=>$page]+$a])===null,'Invalid source page accepted.');
foreach ([[],[1=>$a],[$a,[]],[$a,null],[$a,['worksheetImport'=>false]+$b],
    [['sourceLabel'=>[]]+$a],[['prompt'=>"\xFF"]+$a],array_fill(0,101,$a)] as $bad)
    sourceCheck(sourceIssue($bad)===null,'Incomplete import was signed.');
$deep=$a;
for ($i=0;$i<70;$i++) $deep['prompt']=[$deep['prompt']];
sourceCheck(sourceIssue([$deep])===null,'Depth limit ignored.');

foreach ([null,false,'value',$one,[0=>$one,2=>$two],[[]],[$one,$one],[['extra'=>false]+$one],[$one,null]] as $bad)
    sourceReject($bad,$a);
foreach (['batch'=>[null,[],true,'',str_repeat('A',32),$one['batch']."\n"],
    'match'=>[[],str_repeat('A',64),$sha.'0',$sha."\n"],
    'rows'=>[true,null,[],[$sha."\n"],[str_repeat('Z',64)],[1=>$sha],array_fill(0,101,$sha),[[$sha]]]] as $field=>$values) {
    foreach ($values as $bad) sourceReject([[$field=>$bad]+$one],$a);
}
$groups=[];
for ($i=0;$i<101;$i++) $groups[]=sourceIssue([sourceCard($i)]);
sourceCheck(stemStudioSourceLinks($groups)===array_slice($groups,1),'Retained the wrong 100 groups.');
$hundred=array_map('sourceCard',range(1,100));
$large=sourceIssue($hundred);
$secondLarge=sourceIssue(array_map('sourceCard',range(101,200)));
sourceCheck(stemStudioSourceLinks([$large,$secondLarge])===[$large,$secondLarge],'Dropped the exact 200-row boundary.');
sourceCheck(stemStudioSourceLinks([$large,$secondLarge,$one])===[$secondLarge,$one],'Split or kept an expired group.');
sourceReject(array_merge([['unexpected'=>true]+$large],[$large,$secondLarge,$two]),$a);
$groups=[];
for ($i=0;$i<100;$i++) $groups[]=sourceIssue([sourceCard($i+1),sourceCard($i+101)]);
$live=sourceResolve(array_reverse($hundred),$groups);
sourceCheck(count($live)===100,'Maximum live group count.');
foreach ($groups as $i=>$group)
    sourceCheck($live[$i]===sourceExpect($group,[99-$i]),'Bounded reverse-order mapping.');
echo $checks." source-link checks passed\n";
