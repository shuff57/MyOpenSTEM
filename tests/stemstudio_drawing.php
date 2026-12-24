<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
function stemStudioText($s,$length,$required=false) { return $s; }
function drawingAssert($ok,$message) { if (!$ok) throw new Exception($message); }
function stemStudioModel($instruction,$data,$role,$schema,$images) {
    global $mode,$shape;
    if ($role==='hint') return ['results'=>[['index'=>0]+$shape]];
    drawingAssert($role==='draft','Must work even when no specialist slots remain');
    drawingAssert(count($images)>=4 && !str_contains(json_encode($data),'PRIVATE'),'Missing pixels or leaked key');
    if ($mode==='timeout') throw new RuntimeException('Unavailable');
    if (isset($data['indices'])) {
        $cells=[['Atoms','Count'],['H2O',''],['NaCl','2']];
        if (str_contains($data["exercise"]??"","Group A")) $cells=[["Group A","Group B"],["",""]];
        $copy=$cells;
        if ($mode==='missing') array_pop($copy);
        if ($mode==='wrong') $copy[1][0]='H2O2';
        if ($mode==='leak') $copy[1][1]='3';
        if ($mode==='case') $copy[2][0]='NACL';
        $row=['index'=>0,'legible'=>true,'original'=>$cells,'rendered'=>$copy,
            'evidence'=>'Six individual cells including one blank.'];
        return ['results'=>$mode==='duplicate'?[$row,$row]:[$row]];
    }
    $results=[];
    foreach ($data['exercises'] as $row) {
        $table=str_contains($row['prompt'],' | ');
        $counts=$table?[1,0,3,2]:[0,0];
        $results[]=['index'=>$row['index'],'clean'=>true,'matches'=>true,'supported'=>true,
            'detailsMatch'=>$mode!=='wrong','sourceDetails'=>'source cells and arrows',
            'studentDetails'=>'rendered cells and arrows','sourceCounts'=>$counts,
            'studentCounts'=>$mode==='missing'?[0,0]:$counts,'distinctions'=>'single',
            'scaleStatus'=>'none','sourceReadings'=>[],'studentReadings'=>[],
            'evidence'=>'Independently checked all given labels and marks.'];
    }
    return compact('results');
}
$shape=['edges'=>[[45,500,940,500,0,1]],'labels'=>[['at'=>[200,220],'text'=>'(−4.00, 0) m']],
    'circles'=>[[500,500,200,1]],'shading'=>[[80,500,200,500,200,310]]];
$prompt="Atoms | Count\n--- | ---\nH₂O | [blank]\nNaCl | 2";
foreach (["A | B\nx | y", $prompt."\nz | z | x", str_replace('H₂O','<script>',$prompt)] as $bad) {
    drawingAssert(!stemStudioTableDrawing($bad),'Invalid table accepted');
}
foreach ([[1,2,-3,0],[500,500,10,2],[50,50,51,1],[0,0,1]] as $c) {
    drawingAssert(!stemStudioSchematic(['circles'=>[$c]]+$shape),'Invalid circle accepted');
}
foreach ([[20,20,30,30,40,40],[10,20,20,30,30,45],['70',80,50,70,90,90]] as $invalid) {
    drawingAssert(!stemStudioSchematic(['shading'=>[$invalid]]+$shape),'Invalid shading');
}
$src=__DIR__.'/../img/studio/spring.png';
$bytes=file_get_contents($src);
$id=stemStudioSaveImage($bytes);
$original=['title'=>'Example','prompt'=>$prompt,'type'=>'essay','referenceKey'=>'PRIVATE','diagram'=>['id'=>$id,'alt'=>'Table']];
foreach (['missing','wrong','timeout','leak','case','duplicate','good'] as $mode) {
    $questions=[$original,['prompt'=>'Gravity in orbit']+$original];
    stemStudioUpgradeCrops($questions,[$bytes,$bytes],$src);
    drawingAssert(isset($questions[0]['diagram']['source'])===($mode==='good'),'Wrong table decision '.$mode);
    if ($mode!=='good') drawingAssert($questions[0]===$original,'Original crop changed');
}
$saved=stemStudioNormalizeDraft(json_decode(json_encode(['title'=>'Draft','questions'=>$questions]),true));
foreach ($saved['questions'] as $i=>$q) {
    $d=$q['diagram'];
    drawingAssert(($d['source']??'')==='geometry-diagram','Missing source');
    $spec=['id'=>$d['source'],'params'=>$d['params']];
    drawingAssert(stemStudioRenderFigure($spec)===$d['id'],'Replay changed');
    $drawing=json_decode($spec['params']['diagram'],true);
    if ($i) $drawing['ellipses'][0]['rx']=99;
    else $drawing['labels'][0]['text']='Changed';
    $spec['params']['diagram']=json_encode($drawing);
    drawingAssert(stemStudioRenderFigure($spec)!==$d['id'],'No visible mutation');
}
echo "Editable table and schematic round trips, mutations and crop fallback passed\n";
foreach (['metaphase'=>"Metaphase II\n pole *----X_A----* pole",
          'anaphase'=>"Anaphase I\n pole *  ← X_A   X_a →  * pole"] as $phase=>$key) {
    $item=['type'=>'essay','worksheetImport'=>true,'prompt'=>"Draw and label a picture of $phase."];
    drawingAssert(!stemStudioMissingSketch($item+['referenceKey'=>$key]),'Valid spindle blocked');
    drawingAssert(stemStudioMissingSketch($item+['referenceKey'=>"Draw the spindle.\n* chromosomes * poles"]),'Rubric accepted');
    drawingAssert(!stemStudioVerifiedArithmetic($item+['referenceKey'=>$key]),'Unreviewed spindle accepted');
}
$long="Symbol | First category | Second category | Third category | Count | Name";
for ($i=1;$i<=23;$i++) $long.="\nA$i | [blank] | [blank] | [blank] | [blank] | [blank]";
$spec=stemStudioTableDrawing($long,$grid);
drawingAssert($spec && count($grid)===24 && stemStudioRenderFigure($spec),'Tall table failed');
drawingAssert(!stemStudioTableDrawing($long."\nA24 | x | x | x | x | x"),'Oversized grid');
$task=['type'=>'essay','worksheetImport'=>true,'prompt'=>'Draw a picture of anaphase.'];
drawingAssert(!stemStudioMissingSketch($task+['referenceKey'=>"Anaphase I:\n[ *--←X_A       X_a→--* ]"]),'Combined spindle arrows');
drawingAssert(stemStudioMissingSketch($task+['referenceKey'=>"Move these in opposite directions:\n* ← chromosome → *"]),'Rejected prose');
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
$empty=['worksheetImport'=>true,'sourcePage'=>1,'type'=>'essay','prompt'=>"Complete the table.\n".$prompt];
foreach (['wrong','timeout','good'] as $mode) {
    $draft=['questions'=>[$empty,$empty+['referenceKey'=>'PRIVATE']]];
    stemStudioRecoverTables($draft,[1=>$src]);
    drawingAssert(isset($draft['questions'][0]['diagram'])===($mode==='good'),'Whole page recovery');
    drawingAssert(!isset($draft['questions'][0]['verified']) && !isset($draft['questions'][1]['diagram']),'Unsafe recovery');
}
$mode='good';
$doc=['questions'=>[['worksheetImport'=>true,'prompt'=>'Analyze the orbit.','sourcePage'=>1]+$original]];
$before=null;
stemStudioUpgradeDocumentCrops($doc,[1=>$src],static function ($stage,$partial) use (&$before) { $before=$partial; });
drawingAssert($before['questions'][0]['diagram']['id']===$id && !isset($before['questions'][0]['diagram']['source']),'Missing recoverable crop');
drawingAssert($doc['questions'][0]['diagram']['source']==='geometry-diagram','Missed fallback drawing');
stemStudioUpgradeDocumentCrops($doc,[1=>$src],static function () {throw new Exception('Replaced existing spec');});
$crop=['sourceWarning'=>'This image is a source crop. Check for visible answers.']+$before['questions'][0];
foreach (['wrong','timeout','good'] as $mode) {
    $rows=[$crop,['sourceWarning'=>$crop['sourceWarning'].' Check labels.']+$crop,
        ['type'=>'multipart','parts'=>[['prompt'=>'Other']]]+$crop];
    stemStudioUpgradeCrops($rows,[$bytes,$bytes,$bytes],$src);
    drawingAssert(stemStudioSourceReady($rows[0])===($mode==='good'),'Source decision '.$mode);
    if ($mode==='good') drawingAssert($rows[0]['sourceCheck']['pageHash']===hash_file('sha256',$src),'Wrong page');
    else drawingAssert($rows[0]===$crop,'Rejected crop changed');
    drawingAssert(!stemStudioSourceReady($rows[1]) && !stemStudioSourceReady($rows[2]),'Unrelated warning cleared');
    drawingAssert(empty($rows[0]['verified']) && empty($rows[0]['answerSeal']),'Source check approved an answer');
}
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
foreach ($rows as $i=>$row) {
    $row['points']=1;
    if ($i===2) {
        // A correct shared answer cannot verify a prompt-only child.
        $missing=$row;
        stemStudioRecordCheck($missing,'blind');
        drawingAssert(empty($missing['answerVerified']) && empty($missing['verified']),
            'Missing response key retained parent approval');
        // With an actual key, the outstanding source warning still matters.
        $row['parts'][0]+=['type'=>'essay','referenceKey'=>'Other result','points'=>1];
    }
    stemStudioRecordCheck($row,'blind');
    drawingAssert($row['answerVerified'] && $row['verified']===($i===0),'Answer and source checks not independent');
    $row['diagram']['params']['diagram']='{}';
    drawingAssert(stemStudioVerification($row)===null,'Changed drawing retained approval');
}
$short="Complete the following table:\nGroup A | Group B\n___ | ___\nIce\nWood";
foreach (['wrong','timeout','good'] as $mode) {
    $item=['prompt'=>$short,'diagram'=>['id'=>$id,'alt'=>'List']]+$empty;
    $draft=['questions'=>[$item]];
    stemStudioRecoverTables($draft,[1=>$src]);
    $after=$draft['questions'][0];
    if ($mode==='good') drawingAssert(isset($after['diagram']['source']) && $after['prompt']===$short,'Missing single response row');
    else drawingAssert($after===$item,'List replaced without evidence');
}
foreach ([['prompt'=>'**Class Discussion:** Share observations.'],
    ['type'=>'multipart','parts'=>[['prompt'=>"Force | Weak | Strong\nRange | ___ | ___"]]],
    ['prompt'=>$short,'diagram'=>['source'=>'geometry-diagram','params'=>['diagram'=>'{"segments":[]}']]]] as $case) {
    $row=$case+$crop;
    stemStudioRecordCheck($row,'blind');
    drawingAssert(empty($row['answerVerified']),'Incomplete or discussion task accepted');
}
$math="Mass | Distance | Force\n\\(m_1\\) | \\(d\\) | ___\n\\(2m_2\\) | \\(3d\\) | ___";
$spec=stemStudioTableDrawing($math,$cells);
drawingAssert($spec && $cells[1]===['m₁','d',''] && $cells[2]===['2m₂','3d',''] && stemStudioRenderFigure($spec),'Simple math cells');
drawingAssert(!stemStudioTableDrawing(str_replace('m_1','m^2',$math)),'Complex expressions changed');
$spec=stemStudioTableDrawing($short);
$row=['prompt'=>$short,'diagram'=>['source'=>$spec['id'],'params'=>$spec['params'],'id'=>stemStudioRenderFigure($spec),'alt'=>'Table']]+$crop;
stemStudioRecordCheck($row,'blind');
drawingAssert(stemStudioSolutionEvidence($row)!==null && !$row['answerVerified'],
    'A complete response grid is valid evidence but two blanks still need separate fields');
