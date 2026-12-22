<?php
// Real V2 requests in isolated CLI processes, synthetic users and a private
// temporary SQLite gradebook. No web server, model, cloud storage or uploads.
if (PHP_SAPI!=='cli') exit(2);
$free=['type'=>'essay','prompt'=>'Sketch an outline.','points'=>2,'sketch'=>['mode'=>'freehand'],
    'rubric'=>'Private outline criterion | 2'];
$mixed=['type'=>'multipart','prompt'=>'Draw and explain.','points'=>6,'parts'=>[
    ['type'=>'essay','prompt'=>'Draw a line.','points'=>3,'sketch'=>['mode'=>'line','xmin'=>-4,'xmax'=>4,'ymin'=>-4,'ymax'=>4],
        'rubric'=>'Private line criterion | 3'],
    ['type'=>'number','prompt'=>'Count.','number'=>'2','points'=>1],
    ['type'=>'essay','prompt'=>'Explain.','points'=>2,'rubric'=>'Private reasoning criterion | 2'],
]];
define('GRADEBOOK_FIXTURE_ITEMS',[$free,$mixed]);
require __DIR__.'/stemstudio_gradebook.php';
$DBH->exec('UPDATE imas_questions SET attempts=2');
copy("$root/includes/stemstudiograding.php","$dir/includes/stemstudiograding.php");
require "$dir/includes/stemstudiograding.php";

function sketchForm(array $answers,bool $autosave=false): array {
    $post=$part=$verification=$active=$loaded=[];
    foreach ($answers as $qn=>$parts) {
        foreach ($parts as $i=>$raw) $post['qn'.($qn===0?0:2000+$i)]=$raw;
        $part[$qn]=array_keys($parts);
        $verification[$qn]=['regen'=>0,'tries'=>array_fill(0,count($parts),0)];
        $active[$qn]=1000;
        $loaded[$qn]=(time()-2)*1000;
    }
    if ($autosave) return $post+['autosave-tosaveqn'=>json_encode($part),'autosave-verification'=>json_encode($verification),
        'autosave-timeactive'=>json_encode($active),'autosave-lastloaded'=>json_encode($loaded)];
    return $post+['toscoreqn'=>json_encode($part),'verification'=>json_encode($verification),
        'timeactive'=>implode(',',$active),'lastloaded'=>implode(',',$loaded)];
}
function sketchSaved(array $q,int $box,string $expected,int $tries): void {
    gradebookCheck(empty($q['errors']) && $q['try']===$tries && !str_contains($q['html'],'Private '),'Attempt state or rubric leak.');
    $doc=new DOMDocument();
    @$doc->loadHTML($q['html'],LIBXML_NONET);
    $input=(new DOMXPath($doc))->query('//input[@name="qn'.$box.'"]')->item(0);
    gradebookCheck($input && $input->getAttribute('value')===$expected && $input->hasAttribute('data-studio-sketch'),
        'Changed saved work for field '.$box.' (expected '.strlen($expected).' bytes, got '.strlen($input?->getAttribute('value')??'').').');
}

// Use both graphics and typed data at the payload ceiling. A client can
// represent the very same 1,500 visible vertices with either entry mode.
$graphics=implode(',',array_fill(0,750,'(29,197),(77,149)')).';;;;;;;;';
$typed=implode(',',array_fill(0,750,'(1.0000000,2.0000000),(3.0000000,4.0000000)'));
$padding=49152-strlen($graphics)-strlen($typed)-strlen(';;[0.7,""]');
while ($padding>0) {
    $typed=preg_replace('/(?<=\d)(?=[,)])/','0',$typed,$padding,$added);
    if (!$added) throw new RuntimeException('No decimal positions to extend.');
    $padding-=$added;
}
$outline=$graphics.';;[0.7,"'.$typed.'"]';
$line=';;;;;;(5,125,125,125.6,123.5);;;;[5,"(0,0),(.02,.05)"]';
$answers=[[$outline],[$line,'2','Reasoning.']];
gradebookCheck(strlen($outline)===49152,'Wrong boundary in fixture.');
$start=gradebookRequest('startassess',200,200);
foreach ([0=>0,1=>2000] as $n=>$box) {
    $q=$start['questions'][$n];
    sketchSaved($q,$box,'',0);
    gradebookCheck($q['status']==='unattempted' && !isset($q['score']) && empty($q['usedautosave']),'Blank became an attempt.');
}
$auto=gradebookRequest('autosave',200,200,sketchForm($answers,true));
gradebookCheck(($auto['autosave']??null)==='done','Sketch autosave failed.');
$resume=gradebookRequest('startassess',200,200);
foreach ([0=>0,1=>2000] as $n=>$box) {
    $q=$resume['questions'][$n];
    sketchSaved($q,$box,$answers[$n][0],0);
    gradebookCheck($q['status']==='unattempted' && in_array(0,$q['usedautosave'],true),'Autosaving spent an attempt.');
}
$submit=gradebookRequest('scorequestion',200,200,sketchForm($answers));
gradebookCheck(empty($submit['scoreerrors']) && empty($submit['error']),'A valid stored sketch failed native scoring.');
foreach ([$submit,gradebookRequest('startassess',200,200)] as $view) {
    foreach ([0=>0,1=>2000] as $n=>$box) {
        $q=$view['questions'][$n];
        sketchSaved($q,$box,$answers[$n][0],1);
        gradebookCheck(!isset($q['score']) && !isset($q['jsparams']['ans']) && empty($q['usedautosave']),
            'Student saw a withheld grade or stale autosave.');
    }
}
foreach ([0=>0,1=>2000] as $n=>$box) {
    $q=gradebookRequest('gbloadquestionver',80,200,[],$n);
    sketchSaved($q,$box,$answers[$n][0],1);
    $history=$q['other_tries'][0][0];
    gradebookCheck($history[0]==='draw' && $history[1]===$answers[$n][0] && count($history[2])>=12 &&
        !empty($q['parts'][0]['req_manual']) && $q['parts'][0]['score']==0,'Lost manual review or drawing history.');
}
gradebookCheck($q['parts'][1]['score']==1 && !$q['parts'][1]['req_manual'] && $q['parts'][2]['req_manual'] &&
    array_column($q['parts'],'points_possible')===[3,1,2],'Drawing changed sibling grading.');
$info=new AssessInfo($DBH,$aid,$cid,'all',true);
$record=new AssessRecord($DBH,$info,false);
$record->loadRecord(200,false);
$rubrics=stemStudioRubricQuestions($DBH,$info);
gradebookCheck(array_keys($rubrics)===[1,2] && $rubrics[2]['parts']===[0,2],'Missing teacher rubric targets.');
gradebookCheck(stemStudioManualContext($info,$record,0,0)===null && stemStudioManualContext($info,$record,1,0)===null &&
    stemStudioManualContext($info,$record,1,2)['response']==='Reasoning.',
    'Only the ordinary written sibling is eligible for text grading suggestions.');
$marks=['scores'=>json_encode(['0-0-0-0'=>.5,'0-1-0-0'=>1,'0-1-0-2'=>.75]),'feedback'=>'{}','releasescore'=>1];
gradebookCheck(gradebookRequest('gbsave',200,200,$marks)===['error'=>'no_access'],'A learner changed their own grade.');
$graded=gradebookRequest('gbsave',80,200,$marks);
gradebookCheck($graded['gbscore']==6.5,'Expected 1 + 3 + 1 + 1.5 points after teacher review.');
$review=gradebookRequest('gbloadquestionver',200,200,[],1);
sketchSaved($review,2000,$line,1);
gradebookCheck(array_column($review['parts'],'score')===[3,1,1.5] && !$review['parts'][0]['req_manual'],
    'A released score or its drawing changed after review.');
gradebookRequest('startassess',201,201);
gradebookRequest('autosave',201,201,sketchForm([[';;;;;;;;']],true));
$cleared=gradebookRequest('startassess',201,201)['questions'][0];
sketchSaved($cleared,0,'',0);
gradebookCheck($cleared['status']==='unattempted' && !str_contains($cleared['html'],'role="alert"'),
    'An autosaved clear became an attempt or a malformed drawing.');
$oversize=str_repeat('(10,20),(30,40);',129).';;;;;;;';
gradebookRequest('autosave',201,201,sketchForm([[$oversize]],true));
$warn=gradebookRequest('startassess',201,201)['questions'][0];
sketchSaved($warn,0,'',0);
gradebookCheck($warn['status']==='unattempted' && str_contains($warn['html'],'role="alert"'),
    'Oversized autosave lost its warning or spent an attempt.');
$reject=gradebookRequest('scorequestion',201,201,sketchForm([[$oversize]]));
gradebookCheck(str_contains($reject['questions'][0]['html'],'role="alert"') &&
    str_contains($reject['questions'][0]['html'],'128 strokes') &&
    !str_contains($reject['questions'][0]['html'],$oversize),'Oversize drawing failed silently.');

// Exercise the identical assignment as a printable handout. A saved
// student's answer must never become part of a worksheet or teacher key.
copy("$root/includes/stemstudioworksheet.php","$dir/includes/stemstudioworksheet.php");
foreach (['stemstudiopapergraph','stemstudiopaperspecimen','stemstudiopaperlabels'] as $file)
    symlink("$root/includes/$file.php","$dir/includes/$file.php");
symlink("$root/filter","$dir/filter");
require_once "$dir/includes/stemstudioworksheet.php";
require_once "$root/filter/filter.php";
if (!in_array('partpoints',array_column($DBH->query('PRAGMA table_info(imas_questions)')->fetchAll(),'name'),true))
    $DBH->exec('ALTER TABLE imas_questions ADD COLUMN partpoints TEXT');
$sheet=stemStudioWorksheetSeed($DBH,$cid,$aid,0);
$roundtrip=stemStudioValidateWorksheet(json_decode(json_encode($sheet,JSON_THROW_ON_ERROR),true));
gradebookCheck(json_encode($sheet,JSON_THROW_ON_ERROR)===json_encode($roundtrip,JSON_THROW_ON_ERROR) &&
    !isset($GLOBALS['stemStudioPaperGraph']),'Unstable worksheet or leaked print mode.');
[$blank,$grid]=$sheet['questions'];
gradebookCheck(str_contains($blank['html'],'studio-paper-sketch') && str_contains($blank['html'],'14em') &&
    !str_contains($blank['html'],'<img') && !str_contains($blank['html'],'__________'),'Missing freehand work space.');
gradebookCheck(str_contains($grid['html'],'x-axis runs from -4 to 4 and the y-axis from -4 to 4') &&
    substr_count($grid['html'],'<img')===1 && substr_count($grid['html'],'__________')===2 &&
    count($sheet['figures'])===1,'Grid, scale or space for an adjacent response lost on paper.');
gradebookCheck($blank['points']==2 && $grid['parts']==[3,1,2],'Paper changed the drawing weights.');
gradebookCheck($blank['key']==='Teacher review' && $grid['key']==="Part 1. Teacher review\nPart 2. 2\nPart 3. Teacher review",
    'A manual drawing produced a key or obscured an adjacent answer.');
foreach ([$blank,$grid] as $q) {
    gradebookCheck(!preg_match('~Private|<script|<input|<button|<canvas|<textarea|drawtools|studio-sketch-help|48 KiB|1,500 points~',
        $q['html']) && !str_contains(json_encode($q),$graphics) && !str_contains(json_encode($q),'(5,125,125,125.6,123.5)'),
        'The handout contains student work, rubric notes or online controls.');
}
echo "$checks drawing gradebook checks passed including a 49,152-byte keyboard submission.\n";
