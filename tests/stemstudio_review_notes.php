<?php
// Offline synthetic conversion and real normalized autosave for stemstudio_review_notes.py.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

function expectNote(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}

if (($argv[1]??'')==='--store') {
    $db=new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER, ownerid INTEGER, kind TEXT, revision INTEGER,
        document TEXT, modified INTEGER, PRIMARY KEY (assessmentid,ownerid,kind))');
    // Exercise the production revisioned UPDATE path without MySQL INSERT IGNORE.
    $db->exec("INSERT INTO imas_stemstudio VALUES (1,1,'draft',1,'null',0)");
    while (($line=fgets(STDIN))!==false) {
        $request=json_decode($line,true,64,JSON_THROW_ON_ERROR);
        if (isset($request['draft'])) {
            $draft=stemStudioNormalizeDraft($request['draft']);
            stemStudioSave($db,1,1,'draft',$request['revision'],$draft);
        }
        echo json_encode(stemStudioLoad($db,1,1,'draft'),JSON_THROW_ON_ERROR)."\n";
        fflush(STDOUT);
    }
    exit;
}

$short=['stem'=>'Add 3 and 4.','kind'=>['Short'=>['sample'=>'7']]];
$choice=['stem'=>'Which picture shows a liquid?','sourceWarning'=>'Check the supplied labels.',
    'kind'=>['Mc'=>['answers'=>[['text'=>'First','image'=>'a.png','correct'=>true],
        ['text'=>'Second','image'=>'b.png','correct'=>false]]]]];
$page=static fn(int $page,array $questions=[],array $warnings=[],array $items=[]) =>
    compact('page','questions','warnings','items');
$convert=static fn(string $title,array $pages) => stemStudioConvertTrace('/unused',compact('pages'),$title);
$first=$convert('Matter.pdf',[
    $page(6,array_fill(0,36,$short+['points'=>1.5])),
    $page(7),$page(8),$page(9,[$choice]),$page(10),
    $page(11,[$short],[],[['index'=>0,'label'=>'4a','question_index'=>0],
        ['index'=>1,'label'=>'4b','status'=>'dropped']]),
]);
$notes=$first['reviewNotes'];
expectNote(mb_strlen($notes)<=2000 && str_starts_with($notes,'• Matter.pdf · Pages 7–8, 10 · No questions were read.'),
    'An empty page was hidden by earlier fractional-point notes');
expectNote(str_contains($notes,'Page 11 · Some exercises were skipped.') &&
    str_contains($notes,'Page 9 · Rebuild the illustrated options before assigning.') &&
    substr_count($notes,'Some import notes were shortened.')===1 &&
    strpos($notes,'shortened')<strpos($notes,'Original points'),'Skipped exercises or truncation lost');
$flag=stemStudioNormalizeDraft($first)['questions'][36];
expectNote(substr_count($flag['sourceWarning'],'illustrated options')===1 &&
    str_contains($flag['sourceWarning'],'Check the supplied labels.') && empty($flag['verified']) &&
    empty($flag['approved']),'The illustrated choice needs its own retained warning');
$keyNote='1 responses need a manual key or rubric.';
$afterKeys=stemStudioReviewNotes($notes,$keyNote);
expectNote(str_starts_with($afterKeys,explode("\n",$notes)[0]) && mb_strlen($afterKeys)<=2000 &&
    substr_count($afterKeys,'shortened')===1 && str_contains($afterKeys,$keyNote) &&
    stemStudioReviewNotes('',$keyNote)===$keyNote,'The manual key count replaced page warnings');
$plain=$choice;
unset($plain['sourceWarning']);
foreach ($plain['kind']['Mc']['answers'] as &$answer) unset($answer['image']);
unset($answer);
$complete=$convert('Practice.pdf',[$page(1,[$plain],[],[['index'=>0,'question_index'=>0],
    ['index'=>1,'status'=>'merged_into_previous_page']])]);
expectNote($complete['reviewNotes']==='' && empty($complete['questions'][0]['sourceWarning']),
    'Text-only choices or merged continuations falsely flagged');
$wrapped=$convert('Notes.pdf',[$page(3,[$short],["One detail.\n• ".str_repeat('x',2200)]),$page(4)]);
expectNote(mb_strlen($wrapped['reviewNotes'])<=2000 && substr_count($wrapped['reviewNotes'],"\n• ")===0 &&
    str_starts_with($wrapped['reviewNotes'],'• Notes.pdf · Page 4') && str_contains($wrapped['reviewNotes'],'shortened'),
    'Multi-line warning text displaced the page summary or shortening notice');
$autoChoice=$choice;
unset($autoChoice['sourceWarning']);
$sourcePage=$page(9,[$autoChoice],[],[['index'=>0,'question_index'=>0,'status'=>'saved','label'=>'1','figure'=>'none']]);
$candidate=$convert('Figures.pdf',[$sourcePage]);
expectNote(stemStudioSourceGroups($candidate['questions'],['pages'=>[$sourcePage]])===[] &&
    !stemStudioSourceReady($candidate['questions'][0]),'A clean source check cannot supply absent illustrated options');
$last=$convert('Motion.pdf',[$page(1,[$short],[str_repeat('🔬',2100)]),$page(2),$page(3)]);
$range=['first'=>12,'through'=>13,'last'=>15];
$partial=stemStudioPageCheckpoint(['state'=>'failed'],$range,
    $convert('Forces.pdf',[$page(12,[$short]),$page(13,[$short])]));
if (($argv[1]??'')==='--fixtures') {
    echo json_encode([['state'=>'ready','draft'=>$first],$partial,['state'=>'ready','draft'=>$last]],JSON_THROW_ON_ERROR);
} else echo "Scoped import warnings, manual key counts and illustrated choices passed.\n";
