<?php
// The confirmPrintedLabels route is a private, read-only preview. No model
// calls, uploads or shared DB. The carrier, answers and card order differ.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudiosourcelinks.php';
require_once __DIR__.'/../includes/worksheetlabels.php';

$db=new PDO('sqlite::memory:');
$db->exec('CREATE TABLE imas_stemstudio(assessmentid int, ownerid int, kind text, revision int, document text)');
$CFG['GEN']['filesigsecret']=random_bytes(32);
$checks=0;
function savedLabelsCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function postedLabels(array $draft): array {
    $rows=[];
    foreach ([3,1,2] as $j=>$n) $rows[]=['question'=>$draft['questions'][$j+1],'number'=>$n,'answer'=>'Term '.$n];
    return $rows;
}
function previewLabels(array $draft,?array $posted=null,mixed $index=1,int $rev=5,int $aid=12,int $owner=8): bool {
    global $db;
    $db->exec('DELETE FROM imas_stemstudio');
    $db->prepare("INSERT INTO imas_stemstudio VALUES(12,8,'draft',5,?)")->execute([json_encode($draft,JSON_THROW_ON_ERROR)]);
    $before=stemStudioLoad($db,12,8,'draft');
    $writes=$db->query('SELECT total_changes()')->fetchColumn();
    try {
        return stemStudioConfirmPrintedLabels($db,$aid,$owner,$rev,$index,$posted??postedLabels($draft));
    } catch (StemStudioConflict $e) {
        return false;
    } finally {
        savedLabelsCheck(stemStudioLoad($db,12,8,'draft')===$before &&
            $db->query('SELECT total_changes()')->fetchColumn()===$writes,'Preview wrote to the draft.');
    }
}

$unrelated=['type'=>'essay','prompt'=>'Write a classroom rule.','points'=>2,'referenceKey'=>'Keep this answer.',
    'approved'=>true,'answerSeal'=>'existing','answerCheck'=>['unchanged']];
$items=[$unrelated];
foreach ([3,1,2] as $n) {
    $items[]=['worksheetImport'=>true,'type'=>'essay','title'=>"Page 2 · $n",'points'=>$n,
        'sourceLabel'=>'Lab','sourcePage'=>2,'sourceWarning'=>'Keep this warning.',
        'prompt'=>"Name each numbered part of the diagram.\n[blank]"];
}
$items[1]+=['diagram'=>['id'=>'studio-'.hash('sha256','crop'),'alt'=>'Leaf cutaway with arrows.'],
    'referenceKey'=>"2. Term 2\n3. Term 3\n1. Term 1",'answerCheck'=>['old'],'answerSeal'=>'old',
    'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','page')],'verified'=>true];
$items[]=$unrelated;
$draft=['title'=>'Preserve the assignment','questions'=>$items];
$posted=postedLabels($draft);
savedLabelsCheck(previewLabels($draft),'The exact saved map was refused.');
foreach ([[5,12,9],[5,13,8],[4,12,8],[6,12,8],[0,12,8]] as [$rev,$aid,$owner]) {
    savedLabelsCheck(!previewLabels($draft,$posted,1,$rev,$aid,$owner),'Wrong owner, assessment or revision.');
}
foreach ([-1,0,2,100,1.0,'1',null,[]] as $index)
    savedLabelsCheck(!previewLabels($draft,$posted,$index),'Invalid index.');
foreach ([[],array_slice($posted,0,1),array_slice($posted,0,2),array_reverse($posted),['bad'=>$posted],
        array_fill(0,27,$posted[0])] as $rows) savedLabelsCheck(!previewLabels($draft,$rows),'Invalid selection.');
foreach ([['answer'=>'Term 1'],['number'=>2],['number'=>'3'],['question'=>null]] as $delta) {
    $rows=$posted;
    $rows[0]=$delta+$rows[0];
    savedLabelsCheck(!previewLabels($draft,$rows),'A client-only assignment passed.');
}
foreach (['prompt','sourceWarning','points','referenceKey','answerSeal','sourceCheck','diagram'] as $key) {
    $bad=$draft;
    $bad['questions'][1][$key]=$key==='points'?5:'Changed';
    savedLabelsCheck(!previewLabels($bad,$posted),'Stale saved input passed.');
}
savedLabelsCheck(!previewLabels($draft+['published'=>true]),'Published draft.');
foreach ([['sourcePage'=>1],['sourceLabel'=>'Other'],['approved'=>true],['title'=>'Page 2 · 2'],['parts'=>[]],
        ['referenceKey'=>'Term 1'],['diagram'=>$items[1]['diagram']],['sourceDetached'=>true],['points'=>0],
        ['sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256','different')]],
        ['prompt'=>'A different task.'],['rubric'=>'Keep this rubric.'],['pin'=>['x'=>1,'y'=>2]]] as $delta) {
    $bad=$draft;
    $bad['questions'][2]=$delta+$items[2];
    savedLabelsCheck(!previewLabels($bad),'Another task, competing evidence or teacher work.');
}
$bad=$draft;
$bad['questions'][]=$items[2];
savedLabelsCheck(!previewLabels($bad),'Ambiguous group.');
$bad['questions'][5]['prompt']='Another task.';
savedLabelsCheck(!previewLabels($bad),'Repeated title on that source page.');
$bad['questions'][5]['title']='Page 2 · 7';
$bad['questions'][5]['sourceCheck']=['version'=>1,'pageHash'=>hash('sha256','different')];
savedLabelsCheck(!previewLabels($bad),'Two page hashes for one source.');
$linked=['questions'=>array_slice($items,1,3)];
$link=stemStudioIssueSourceLink($linked,hash('sha256','test'),12,8);
$other=stemStudioIssueSourceLink($linked,hash('sha256','test'),12,9);
savedLabelsCheck(previewLabels($draft+['sourceLinks'=>[$link]]),'One authenticated source.');
foreach ([[$other],[$link,$link],[],[null]] as $links)
    savedLabelsCheck(!previewLabels($draft+['sourceLinks'=>$links]),'Invalid membership.');
$changed=$draft;
$changed['questions'][2]['points']=7;
savedLabelsCheck(previewLabels($changed),'Keep the teacher’s current points with an unsigned legacy set.');
savedLabelsCheck(!previewLabels($changed+['sourceLinks'=>[$link]]),'A signed source lost one of its members.');
echo "Saved printed labels: $checks checks passed.\n";
