<?php
// Run alone or pass a browser-saved synthetic draft on stdin with --studio.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$count=0;
function checkStudioGraph(bool $ok,string $message): void {
    global $count;
    if (!$ok) throw new RuntimeException($message);
    ++$count;
}
if (($argv[1]??'')==='--roundtrip') {
    // Exercise the production draft update and reload before reopening in the browser.
    $draft=stemStudioNormalizeDraft(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR));
    $DBH->exec("CREATE TABLE imas_stemstudio (assessmentid INTEGER,ownerid INTEGER,kind TEXT,
        revision INTEGER,document TEXT,modified INTEGER);
        INSERT INTO imas_stemstudio VALUES (1,2,'draft',1,'{}',0)");
    stemStudioSave($DBH,1,2,'draft',1,$draft);
    $saved=stemStudioLoad($DBH,1,2,'draft');
    checkStudioGraph($saved['revision']===2,'Failed to reopen the saved draft.');
    echo json_encode($saved['document'],JSON_THROW_ON_ERROR);
    exit;
}
if (($argv[1]??'')==='--studio') {
    $item=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
} else {
    $drawing=['nodes'=>['worksheetGraphX'=>[510,616],'worksheetGraphY'=>[33,305],
        'p0'=>[156,536],'p1'=>[301.6,305],'p2'=>[592.8,305],'p3'=>[884,74]],
        'segments'=>[['from'=>'p0','to'=>'p1'],['from'=>'p1','to'=>'p2'],['from'=>'p2','to'=>'p3']]];
    $item=['worksheetImport'=>true,'approved'=>false,'type'=>'number','title'=>'Walking','points'=>4,
        'prompt'=>'How many minutes did the walker rest?','units'=>'min','number'=>'4','tolerance'=>'0.25',
        'referenceKey'=>'Private teacher guidance','diagram'=>['source'=>'geometry-diagram',
            'params'=>['width'=>960,'height'=>636,'font'=>'Sans','diagram'=>json_encode($drawing)],
            'originalCrop'=>['id'=>'studio-'.str_repeat('a',64),'alt'=>'Original distance–time graph'],
            'alt'=>'Line graph of Distance (km) against Time (min).','id'=>'studio-'.str_repeat('b',64)]];
}
checkStudioGraph(empty($item['approved']),'Approval was inherited by a replacement.');
$draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
$q=$draft['questions'][0];
checkStudioGraph($q['diagram']===$item['diagram'],'The drawing or original crop changed after normalization.');
$blocked=false;
try { stemStudioCompileQuestion($q,true); }
catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'approve'); }
checkStudioGraph($blocked,'An unreviewed replacement was assignable.');

// Replacing a graph can change the correct numeric answer. A teacher may
// keep that answer on an unfinished draft, including when a prior source
// checked out. Only a new approval may make the replacement assignable.
$outdated=$q;
$outdated['number']='999';
$outdated['referenceKey']='999 min';
$outdated['verified']=$outdated['answerVerified']=true;
$outdated['approved']=false;
unset($outdated['sourceWarning']);
$review=stemStudioNormalizeDraft(['questions'=>[$outdated]])['questions'][0];
checkStudioGraph(empty($review['approved']) && empty($review['verified']) && empty($review['answerVerified']) &&
    $review['number']==='999','The stale answer was silently changed or verified.');
foreach ([$outdated,$review] as $stale) {
    $blocked=false;
    try { stemStudioCompileQuestion($stale,true); }
    catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'approve'); }
    checkStudioGraph($blocked,'A stale numeric answer could be assigned after replacing its figure.');
}

// A catalog PNG represents the saved image path only. The browser test
// verifies byte-identical native preview and commit without writing qimages.
$q['diagram']['id']='coordinate-grid';
$q['approved']=true;
$written=['type'=>'essay']+array_diff_key($q,array_flip(['number','units','tolerance']));
$multi=['type'=>'multipart','parts'=>[
    ['type'=>'number','number'=>'4','prompt'=>'Minutes at rest','points'=>2],
    ['type'=>'essay','prompt'=>'Explain the horizontal segment.','points'=>2]
]]+array_diff_key($q,array_flip(['number','units','tolerance']));
foreach ([$q,$written,$multi] as $question) {
    $compiled=stemStudioCompileQuestion($question,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    checkStudioGraph(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
        str_contains($student['html'],'coordinate-grid.png') &&
        !preg_match('/private teacher|original distance|worksheetGraph|studio-[a-f0-9]{64}|originalCrop|pdfObjects|cropCheck/i',$student['html']),
        'The teacher reference or graph metadata leaked into a student question.');
    checkStudioGraph($compiled['type']===$question['type'] && $compiled['points']===4,'The grading type or point value changed.');
}
foreach (['4 min'=>1,'4.2 min'=>1,'4.3 min'=>0,'4'=>0,'4 s'=>0,'5 min'=>0] as $input=>$expected) {
    $_POST=['qn0'=>(string)$input];
    $score=stemStudioStandalone($DBH,stemStudioCompileQuestion($q,true),7,true)->scoreQuestion(0);
    $_POST=[];
    checkStudioGraph(empty($score['errors']) && (float)$score['raw'][0]===(float)$expected,
        'Unexpected native score for '.$input);
}
echo "$count line graph checks passed\n";
