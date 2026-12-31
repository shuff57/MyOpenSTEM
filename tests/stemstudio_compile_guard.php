<?php
// Synthetic cards only. The last import step must leave every card either
// compilable or carrying a reason, without writing an answer or approving.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function guardCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function guardOne(array $q,array $others=[]): array {
    $draft=['questions'=>[$q,...$others]];
    stemStudioGuardCompile($draft);
    $again=$draft;
    stemStudioGuardCompile($again);
    guardCheck($again===$draft,'A second pass changes nothing: '.($q['title']??''));
    return $draft['questions'][0];
}
function guardCard(array $fields): array {
    return $fields+['title'=>'Page 1 · 9','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
        'verified'=>true,'answerVerified'=>true,'verification'=>'Verified','answerCheck'=>'blind'];
}
function guardEssay(string $prompt,string $key='sample'): array {
    return ['type'=>'essay','points'=>0.25,'prompt'=>$prompt]+($key===''?[]:['referenceKey'=>$key]);
}
function guardText(string $prompt,string $key): array {
    return ['type'=>'string','points'=>0.25,'prompt'=>$prompt,'blankanswer'=>$key,'blankalt1'=>'','blankalt2'=>''];
}
function guardHeld(array $q): bool {
    return empty($q['approved']) && empty($q['verified']) && empty($q['answerVerified']) &&
        !isset($q['answerCheck']) && !isset($q['answerSeal']) && !isset($q['sourceCheck']);
}
// An unrepairable card keeps its content, gains its reason and shows no check.
function guardBlocked(array $q,array $was): bool {
    $marks=['sourceWarning'=>1,'compileHold'=>1,'approved'=>1,'verified'=>1,'answerVerified'=>1,'verification'=>1];
    return empty($q['approved']) && empty($q['verified']) && empty($q['answerVerified']) &&
        str_contains($q['sourceWarning']??'','Cannot be assigned yet.') &&
        array_diff_key($q,$marks)==array_diff_key($was,$marks);
}

// Label lines which the parts ask again under their heading.
$counts=guardCard(['type'=>'multipart','prompt'=>"Count the beads.\n\nTotals:\nAB: ___\nAb: ___\nab: ___\n\nName:\nRule: ___",
    'parts'=>[guardEssay('Totals, AB: ___'),guardEssay('Totals, Ab: ___'),guardEssay('Totals, ab: ___'),
        guardEssay('Name, Rule: ___')]]);
foreach ($counts['parts'] as &$part) $part['points']=0.25;
unset($part);
guardCheck(stemStudioImportCompileError($counts)!==null,'The repeated blanks block assignment as read');
$q=guardOne($counts);
guardCheck(stemStudioImportCompileError($q)===null && $q['prompt']==='Count the beads.','Repeated label lines and their headings are removed');
guardCheck($q['parts']===$counts['parts'],'Parts and keys are untouched');
guardCheck(guardHeld($q) && str_contains($q['sourceWarning'],'Check this changed question'),'A repaired card returns to review');

// Must fail: a blank nobody asks for, and one which differs only in case.
foreach (["Totals:\nAB: ___\nAb: ___\nCD: ___","Totals:\nAB: ___\naB: ___"] as $shared) {
    $bad=guardCard(['type'=>'multipart','prompt'=>$shared,'parts'=>[guardEssay('Totals, AB: ___'),guardEssay('Totals, Ab: ___')]]);
    foreach ($bad['parts'] as &$part) $part['points']=0.5;
    unset($part);
    $q=guardOne($bad);
    guardCheck(guardBlocked($q,$bad),'An unowned blank is not removed');
    guardCheck(str_contains($q['sourceWarning'],'blank in “'),'The reason names the blank');
}
guardCheck(stemStudioOwnedSharedBlanks(["Box:".chr(10)."x: ___"],['Box, x: ___','x: ___'])===null,'Two parts cannot own one blank');

// A sentence restated in pieces keeps its words.
$sentence=guardCard(['type'=>'multipart','prompt'=>"A warm gas is called a ___ gas and a cold one is called a ___\ngas here.",
    'parts'=>[guardEssay('First blank: A warm gas is called a ___ gas','hot'),
        guardEssay('Second blank: and a cold one is called a ___ gas here.','cool')]]);
foreach ($sentence['parts'] as &$part) $part['points']=0.5;
unset($part);
$q=guardOne($sentence);
guardCheck(stemStudioImportCompileError($q)===null && substr_count($q['prompt'],'(blank)')===2,'Restated sentence blanks become context');

// The same rule lets a page reading plan its fields.
$rows=stemStudioContextRows([['index'=>0,'label'=>'1','directions'=>'Count.','prompt'=>"Totals:\nAB: ___\nab: ___",
    'parts'=>['Box, left','Totals, AB: ___','Totals, ab: ___'],'responses'=>[['kind'=>'written','box'=>[]],
    ['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]],'kind'=>'none','owner'=>0,'box'=>[],'credit'=>[],'settings'=>'']]);
guardCheck(!preg_match(STEM_STUDIO_BLANK,$rows[0]['directions'].$rows[0]['prompt']),'Inventory rows drop owned blanks before planning');

// A copied context replaces the question number only when complete.
$first=guardCard(['title'=>'Page 1 · 4','type'=>'essay','prompt'=>"Beads\nA red bead weighs 2 g. A blue bead weighs 5 g.\nWhich is heavier?",
    'referenceKey'=>'blue']);
$next=guardCard(['title'=>'Page 1 · 5','type'=>'multipart','prompt'=>"Beads\nContext from Question 4: A red bead weighs 2 g. A blue bead weighs 5 g.\n\nTake two beads from Question 4.",
    'parts'=>[guardEssay('Total: ___'),guardEssay('Colors: ___')]]);
foreach ($next['parts'] as &$part) $part['points']=0.5;
unset($part);
guardCheck(stemStudioImportCompileError($next)!==null,'The question number blocks assignment as read');
$q=guardOne($next,[$first]);
guardCheck(stemStudioImportCompileError($q)===null && guardHeld($q),'A complete context compiles and is held');
guardCheck(str_contains($q['prompt'],'Context: A red bead') && str_contains($q['prompt'],'beads from the context above') &&
    !str_contains($q['prompt'],'Question 4'),'The reference points at the copied givens');
$missing=$first;
$missing['prompt'].="\nThe bag holds 9 beads.";
$answer=$next;
$answer['prompt']=str_replace('two beads from Question 4','the answer to Question 4',$answer['prompt']);
$figure=$first;
$figure['diagram']=['id'=>'studio-'.str_repeat('a',64),'alt'=>'Beads'];
foreach (['no such question'=>[$next,[]],'a given is missing'=>[$next,[$missing]],
    'it needs an earlier answer'=>[$answer,[$first]],'the figure was not copied'=>[$next,[$figure]]] as $why=>[$card,$others]) {
    $q=guardOne($card,$others);
    guardCheck(guardBlocked($q,$card) && str_contains($q['sourceWarning'],'Question prompt:'),
        'Keep the reference and say so when '.$why);
}

// One field without a key changes to teacher grading. Its neighbours stay.
$labels=guardCard(['type'=>'multipart','prompt'=>'Name each part.','parts'=>[
    guardText('Left: ___','root'),guardText('Middle: ___',''),guardText('Right: ___','leaf')]]);
$labels['points']=3;
foreach ($labels['parts'] as &$part) $part['points']=1;
unset($part);
guardCheck(stemStudioImportCompileError($labels)!==null,'An empty key blocks every field as read');
$q=guardOne($labels);
guardCheck(stemStudioImportCompileError($q)===null && guardHeld($q),'The card compiles and is held');
guardCheck($q['parts'][0]===$labels['parts'][0] && $q['parts'][2]===$labels['parts'][2],'Keyed fields are unchanged');
guardCheck($q['parts'][1]===['type'=>'essay','points'=>1,'prompt'=>'Middle: ___'],'No answer is invented');
guardCheck(str_contains($q['sourceWarning'],'part 2 (Middle: ___)'),'The reason names the field');

// A long label set on one picture may still hold that one written field.
$image=imagecreatetruecolor(200,200);
imagefill($image,0,0,imagecolorallocate($image,255,255,255));
ob_start();
imagepng($image);
$png=ob_get_clean();
$id=stemStudioSaveImage($png);
$many=guardCard(['type'=>'multipart','prompt'=>'Name each part of the drawing.','diagram'=>['id'=>$id,'alt'=>'Drawing'],
    'parts'=>[]]);
for ($i=1;$i<=15;$i++) $many['parts'][]=['points'=>1]+guardText($i.' ___',$i===8?'':'word'.chr(96+$i));
$many['points']=15;
$q=guardOne($many);
guardCheck(stemStudioImportCompileError($q)===null && $q['parts'][7]['type']==='essay','Fourteen labels and one written field compile');
$mixed=$q;
$mixed['parts'][7]['prompt']='Explain the drawing.';
guardCheck(studioMultipartPartLimit($mixed)===12,'Only a one-blank slot joins a long label set');
$mixed=$q;
$mixed['parts'][7]['pin']=['x'=>10,'y'=>10];
guardCheck(studioMultipartPartLimit($mixed)===12,'A written box is not placed among many labels');

// A chart answered as one field per cell becomes one table.
$chart="Complete the chart.\nItem | Color | Count\nCup | ___ | ___\nLid | ___ | ___";
$cells=['type'=>'multipart','prompt'=>$chart,'parts'=>[guardEssay('Cup, Color: ___','red'),guardEssay('Cup, Count: ___',''),
    guardText('Lid, Color: ___','blue'),guardEssay('Lid, Count: ___','4')]];
$q=guardOne(guardCard($cells));
guardCheck($q['type']==='table' && stemStudioImportCompileError($q)===null && guardHeld($q),'Each cell has its own field');
guardCheck($q['table']['rows'][1][1]===['answer'=>'red','grading'=>'written'] &&
    $q['table']['rows'][1][2]===['answer'=>'','grading'=>'written'] && $q['table']['rows'][2][1]===['answer'=>'blue'] &&
    $q['prompt']==='Complete the chart.','Answers keep their cell and teacher grading stays teacher grading');

// Rows packed into one box each are unpacked by their headings.
$packed=['type'=>'multipart','prompt'=>$chart,'parts'=>[
    guardEssay("Cup, Color: ___\nCup, Count: ___","Color: red\nCount: 2"),
    guardEssay("Lid, Color: ___\nLid, Count: ___","Color: blue\nCount: 4")]];
foreach ($packed['parts'] as &$part) $part['points']=0.5;
unset($part);
$q=guardOne(guardCard($packed));
guardCheck($q['type']==='table' && $q['table']['rows'][2][2]['answer']==='4' && guardHeld($q),'Packed rows split by heading');

// Must fail: keys which cannot be matched to cells stay merged and held.
$loose=$packed;
$loose['parts'][0]['referenceKey']='red and two';
$loose['sourceWarning']='Check the grouped responses and points. Grade this question manually.';
$q=guardOne(guardCard($loose));
guardCheck($q['type']==='multipart' && $q['parts']===$loose['parts'],'Unmatched answers are not moved');
guardCheck(guardHeld($q) && str_contains($q['sourceWarning'],'part 1 holds 2'),'A merged field is held with its count');

// Must fail: a compiling card with merged spaces is never left verified.
$merged=guardCard(['type'=>'multipart','prompt'=>'Answer both.','sourceWarning'=>
    'Check the grouped responses and points. Grade this question manually.',
    'parts'=>[guardEssay('Name ___ and ___','x'),guardEssay('Why?','y')]]);
foreach ($merged['parts'] as &$part) $part['points']=0.5;
unset($part);
guardCheck(stemStudioImportCompileError($merged)===null,'The merged card compiles');
$q=guardOne($merged);
guardCheck(guardHeld($q) && str_contains($q['sourceWarning'],'part 1 holds 2'),'It is still never silently merged');
$equation=guardCard(['type'=>'essay','prompt'=>'Balance: ___ H2 + ___ O2','referenceKey'=>'2, 1']);
guardCheck(guardOne($equation)===$equation,'A sentence or equation keeps its own review rules');

// One box holding a whole unkeyed chart gets a field for each blank.
$q=guardOne(guardCard(['type'=>'essay','prompt'=>$chart]));
guardCheck($q['type']==='table' && count(stemStudioTableAnswerCells($q))===4 && guardHeld($q),'A whole-chart box is split');
$q=guardOne(guardCard(['type'=>'essay','prompt'=>$chart,'referenceKey'=>'all red']));
guardCheck($q['type']==='essay' && $q['referenceKey']==='all red' && guardHeld($q),'A supplied answer is never dropped');

// Planning keeps a chart whole, so the table steps key each cell.
$kind=static fn(array $prompts,string $sample='')=>['Multipart'=>['parts'=>array_map(
    static fn($p)=>['stem'=>$p,'kind'=>['Short'=>['sample'=>$sample]]],$prompts)]];
$asked=['Cup, Color: ___','Cup, Count: ___','Lid, Color: ___','Lid, Count: ___'];
$q=stemStudioConvertKind($chart,$kind($asked),1);
guardCheck($q['type']==='essay' && $q['prompt']===$chart && !isset($q['parts']),'Chart parts collapse into the chart');
$q=stemStudioConvertKind($chart,$kind([...$asked,'What is a lid?']),1);
guardCheck($q['type']==='multipart' && count($q['parts'])===5,'A further question keeps the separate parts');

// An unkeyed table cell stays unconfirmed for key recovery, and is named.
$table=guardCard(['type'=>'table','points'=>2,'prompt'=>'Fill the table.','table'=>['rows'=>[
    ['Item','Color'],['Cup',['answer'=>'red']],['Lid',['answer'=>'']]]]]);
$q=guardOne($table);
guardCheck(guardBlocked($q,$table) && str_contains($q['sourceWarning'],'Row 2, column 2'),
    'The reason names the cell');

// A card nothing can repair keeps its contents and a reason.
$alone=guardCard(['type'=>'number','prompt'=>'Use your answer to Question 3. Double it.','number'=>'4']);
$q=guardOne($alone);
guardCheck(guardBlocked($q,$alone) && str_contains($q['sourceWarning'],'Cannot be assigned yet. Question prompt:'),
    'Carry an unrepairable card with its reason');
$word=guardCard(['type'=>'essay','prompt'=>'Use the word bank to label the parts of the tool. Word bank: Arm, Stage ___',
    'referenceKey'=>'Arm','diagram'=>['id'=>$id,'alt'=>'Tool']]);
guardCheck(stemStudioImportCompileError($word)===null,'One such card compiles alone');
$q=guardOne($word,[['title'=>'Page 1 · 10','referenceKey'=>'Stage']+$word]);
guardCheck(guardBlocked($q,$word) && str_contains($q['sourceWarning'],'cannot see the question title'),
    'Label cards checked together also get the reason');

// Publishing also reads the rubric.
$rubric=guardCard(['type'=>'essay','prompt'=>'Why?','referenceKey'=>'Because.','rubric'=>'Teacher reads it.']);
$q=guardOne($rubric);
guardCheck(guardBlocked($q,$rubric) && str_contains($q['sourceWarning'],'rubric'),'An unreadable rubric is named');

// A reason goes away with its cause, and other warnings stay.
$two=guardCard(['type'=>'table','points'=>2,'prompt'=>'Fill the table.','sourceWarning'=>'Read the units.',
    'table'=>['rows'=>[['Item','Color'],['Cup',['answer'=>'']],['Lid',['answer'=>'']]]]]);
$q=guardOne($two);
guardCheck(str_contains($q['sourceWarning'],'Row 1, column 2'),'The first unkeyed cell is named');
$draft=['questions'=>[$q]];
$draft['questions'][0]['table']['rows'][1][1]=['answer'=>'red'];
stemStudioGuardCompile($draft);
$q=$draft['questions'][0];
guardCheck(substr_count($q['sourceWarning'],'Cannot be assigned yet.')===1 && str_contains($q['sourceWarning'],'Row 2, column 2') &&
    !str_contains($q['sourceWarning'],'Row 1, column 2') && str_ends_with($q['sourceWarning'],'Read the units.'),
    'Filling one cell replaces its reason');
$draft['questions'][0]['table']['rows'][2][1]=['answer'=>'blue'];
stemStudioGuardCompile($draft);
$q=$draft['questions'][0];
guardCheck($q['sourceWarning']==='Read the units.' && !isset($q['compileHold']),'No reason remains once every cell has a key');

// Check marks return only to unchanged content with a matching seal.
$sealed=guardCard(['type'=>'number','prompt'=>'Use your answer to Question 3. Double it.','number'=>'4']);
$sealed['answerSeal']=stemStudioAnswerSeal($sealed);
$q=guardOne($sealed);
guardCheck(guardBlocked($q,$sealed),'A sealed blocked card shows no check');
$copy=$q;
stemStudioGuardClear($copy);
guardCheck($copy['verified'] && $copy['answerVerified'] && $copy['verification']==='Verified' &&
    !isset($copy['sourceWarning']) && stemStudioAnswerSeal($copy)===$copy['answerSeal'],'Clearing restores the sealed check');
$copy=$q;
$copy['number']='5';
stemStudioGuardClear($copy);
guardCheck(!$copy['verified'] && !$copy['answerVerified'],'Changed content gets no check back');

// A blocked essay which lacks a key stays eligible for a targeted retry.
$open=['title'=>'Page 1 · 9','type'=>'essay','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'prompt'=>'Use your answer to Question 3. Explain it.'];
$q=guardOne($open);
$job=static fn(array $item)=>['state'=>'ready','fingerprint'=>'same',
    'draft'=>['questions'=>[$item],'reviewNotes'=>'1 responses need a manual key or rubric.']];
guardCheck(isset($q['compileHold']) && stemStudioImportRetryPlan($job($open),'same')===[0] &&
    stemStudioImportRetryPlan($job($q),'same')===[0],'The retry plan ignores the reason');

// A blocked card can be saved, fixed and approved.
$saved=static fn(array $q)=>stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true))['questions'][0];
$publish=static function (array $q): ?string {
    try {
        stemStudioCompileQuestion($q,true);
        stemStudioDraftRubricOverrides($q,false);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    return null;
};
$q=$saved(guardOne($sealed));
guardCheck(empty($q['verified']) && empty($q['answerVerified']) && str_contains($q['sourceWarning'],'Cannot be assigned yet'),
    'Autosave keeps a blocked card unchecked with its reason');
$q=guardOne($two);
$q['table']['rows'][1][1]=['answer'=>'red'];
$q['table']['rows'][2][1]=['answer'=>'blue'];
$q['approved']=true;
$q=$saved($q);
guardCheck(!empty($q['approved']) && $publish($q)===null,'A fixed table card is approved and compiles');
// Use a native target available in the standard Studio library.
$target=['type'=>'figuretarget','title'=>'Page 1 · 9','prompt'=>'Mark the turn.','points'=>1,'worksheetImport'=>true,
    'targetImage'=>['id'=>$id,'alt'=>'Graph with a bend'],
    'zones'=>[['x'=>101,'y'=>50,'rx'=>5,'ry'=>5,'credit'=>100]]];
$q=guardOne($target);
guardCheck(str_contains($q['sourceWarning']??'','Cannot be assigned yet') && !isset($q['compileHold']),
    'A figure card carries only the reason');
$q['zones'][0]['x']=50;
$q['approved']=true;
guardCheck($publish($saved($q))===null,'A fixed figure card compiles');

// Teacher work is never touched.
foreach ([['approved'=>true],['qid'=>7]] as $owned) {
    $draft=['questions'=>[$owned+$labels]];
    $before=$draft;
    stemStudioGuardCompile($draft);
    guardCheck($draft===$before,'Leave a teacher-owned card alone');
}

// A retry which kept its original records is guarded again when reopened.
// Any other saved job is only read.
$job=['state'=>'ready','title'=>'Saved','started'=>time(),'draft'=>['questions'=>[$labels]]];
$latest=stemStudioLatestImport(['guardOnRead'=>true]+$job,null)['conversion'];
guardCheck(stemStudioImportCompileError($latest['draft']['questions'][0])===null && !isset($latest['guardOnRead']),
    'A reopened retry is assignable');
$latest=stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0];
guardCheck($latest['parts']===$labels['parts'] && !str_contains($latest['sourceWarning']??'','Cannot be assigned yet'),
    'Reading a saved job neither repairs nor marks it');

@unlink(__DIR__.'/..'.stemStudioFigurePath($id));
echo "stemstudio compile guard: $checks checks passed\n";
