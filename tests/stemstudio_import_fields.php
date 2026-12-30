<?php
// Offline progress and cache controls. No site credentials, jobs or API calls.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
$CFG['GEN']['filesigsecret']=random_bytes(32);
$checks=0;
function importFieldCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    $checks++;
}

$multi=['type'=>'multipart','worksheetImport'=>true,'prompt'=>'Private question','referenceKey'=>"Private A\nPrivate B",
    'parts'=>[
        ['type'=>'essay','referenceKey'=>'Private A'],
        ['type'=>'essay','referenceKey'=>"Private A\nPrivate B"],
        ['type'=>'essay','rubric'=>'Private rubric'],
        ['type'=>'number','number'=>0],
        ['type'=>'string','blankanswer'=>'0','blankalt1'=>'none'],
        ['type'=>'essay','referenceKey'=>'[{"kind":[],"stem":"Private"}]']
    ]];
$native=['type'=>'table','worksheetImport'=>true,'prompt'=>'Complete the table.',
    'table'=>['rows'=>[['Trial','Value'],['Worked','1'],['B',['answer'=>'0','accept'=>['zero']]],
        ['C',['answer'=>'','roundedSuggestion'=>'10']]],'sourceRows'=>['first'=>24,'last'=>25,'examples'=>1]]];
$questions=[$multi,$native,['type'=>'essay','referenceKey'=>'Private key'],['type'=>'essay']];
$draft=['questions'=>$questions];
$counts=['questions'=>4,'fields'=>10,'keyed'=>5,'missingTableKeys'=>1];
importFieldCheck(stemStudioImportSummary($draft)===$counts,'Miscounted a parent, printed example, zero or suggested key');
$manual=$native;
$manual['table']['rows'][3][1]=['answer'=>'','grading'=>'written'];
importFieldCheck(stemStudioImportSummary(['questions'=>[$manual]])===['questions'=>1,'fields'=>2,'keyed'=>1,'writtenTableCells'=>1],
    'A blank optional reference needs no key and supplies no key');
importFieldCheck(stemStudioImportSummary(['questions'=>[$manual,$native]])===
    ['questions'=>2,'fields'=>4,'keyed'=>2,'missingTableKeys'=>1,'writtenTableCells'=>1],'A written cell hid a missing key elsewhere');
$manual['table']['rows'][3][1]['answer']='0';
importFieldCheck(stemStudioImportSummary(['questions'=>[$manual]])===['questions'=>1,'fields'=>2,'keyed'=>1,'writtenTableCells'=>1],
    'A written reference of zero must still be teacher graded');
foreach (['number'=>'number','numfunc'=>'expression','chemeqn'=>'equation','string'=>'blankanswer',
    'choices'=>'correct','multans'=>'correct'] as $type=>$field) {
    $two=['questions'=>[['type'=>$type,$field=>'0'],['type'=>$type,'referenceKey'=>'Private']]];
    importFieldCheck(stemStudioImportSummary($two)===['questions'=>2,'fields'=>2,'keyed'=>1],
        'A native answer must use its own key');
}
$matches=['type'=>'matching','item2'=>'Zero','match2'=>0,'item4'=>'One','match4'=>'1'];
$graph=['type'=>'trig','wave'=>'sin','amplitude'=>2,'midline'=>0,'gradeaxes'=>true,'gradebounds'=>'1'];
foreach ([
    [$matches,2,2],[$matches+['item3'=>'Two'],3,2],[$matches+['match1'=>'Two'],3,2],
    [$matches+['item3'=>' Zero ','match3'=>'2'],3,2],[$matches+['item3'=>'Two','match3'=>' 0 '],3,2],
    [$matches+['item1'=>'Two','match1'=>str_repeat('x',251)],3,2],
    [['type'=>'matching','match1'=>'0'],2,0],[['type'=>'matching'],2,0],
    [$graph,5,5],[['gradeaxes'=>false]+$graph,3,3],[['gradeaxes'=>1,'gradebounds'=>0]+$graph,3,3],
    [['gradeaxes'=>'0','gradebounds'=>false]+$graph,1,1],[['wave'=>'0']+$graph,5,0],
    [['amplitude'=>'0']+$graph,5,0],[['midline'=>'-6']+$graph,5,0],
    [['type'=>'multipart','parts'=>[$matches,['type'=>'essay','referenceKey'=>'Text']]],3,3],
] as [$question,$fields,$keyed]) {
    importFieldCheck(stemStudioImportSummary(['questions'=>[$question]])===['questions'=>1,'fields'=>$fields,'keyed'=>$keyed],
        'Match each editable pair and each generated graph control to its own response');
}
foreach (['',' ','[blank]','___','?','[]','{}','null','unknown','Review'] as $value) {
    importFieldCheck(stemStudioImportSummary(['questions'=>[['type'=>'essay','referenceKey'=>$value]]])['keyed']===0,
        'A placeholder was counted as a key');
}
$job=['state'=>'running','started'=>time(),'fingerprint'=>'Private digest','previousNano'=>12,
    'usageFile'=>'Private filename','previousPartial'=>true];
importFieldCheck(stemStudioLatestImport(null,null)['conversion']===null,'A missing job became available');
foreach (['answers','verification','source'] as $stage) {
    $checkpoint=stemStudioCheckpoint($job,$stage,$draft);
    $poll=stemStudioImportProgress($checkpoint);
    $latest=stemStudioLatestImport($checkpoint,null);
    importFieldCheck(array_intersect_key($poll,$counts)===$counts && $poll['keys']===1 && $poll['stage']===$stage,
        'Lost progress or called an incomplete question keyed');
    importFieldCheck(array_intersect_key($latest['progress'],$counts)===$counts && $latest['summary']===null &&
        !array_intersect(array_keys($latest['conversion']),['draft','usageFile','fingerprint','previousNano','previousPartial']) &&
        !str_contains(json_encode($latest),'Private'),'A live status leaked data or lost its field counts');
    importFieldCheck($draft['questions']===$questions,'Counting changed a draft');
}
$redraw=stemStudioImportProgress(['stage'=>'redraw']+$checkpoint);
importFieldCheck(!$redraw['questions'] && !$redraw['fields'] && !$redraw['keyed'],'Redraw showed prior worksheet counts');

// A generated table remains a single essay until all trace-indexed passes
// finish. Check the entire vector, including the first field in a later card.
$text="Supply the missing values.\nSample | Length | Width | Depth";
for ($i=1;$i<=27;$i++) $text.="\nSample $i | [blank] | [blank] | [blank]";
$table=stemStudioSourceResponseTable($text);
$raw=['worksheetImport'=>true,'points'=>1,'type'=>'essay','title'=>'Samples','prompt'=>$text];
$planned=['questions'=>1,'fields'=>81,'keyed'=>0,'pendingTables'=>1];
importFieldCheck(stemStudioImportSummary(['questions'=>[$raw]])===$planned,'Source blanks were not counted');
$filled=$raw+['tableCells'=>array_fill(0,81,'7')];
$filled['tableCells'][0]=['answer'=>'0','accept'=>['zero']];
$filled['referenceKey']=stemStudioTableReference($table,$filled['tableCells']);
foreach (['referenceKey'=>'Edited','tableCells'=>array_slice($filled['tableCells'],1)] as $name=>$edit)
    importFieldCheck(stemStudioImportSummary(['questions'=>[[$name=>$edit]+$filled]])===$planned,
        'A stale table vector was counted');
foreach ([false,true] as $missing) {
    $old=$filled;
    if ($missing) {
        $old['tableCells'][78]='?';
        $old['referenceKey']=stemStudioTableReference($table,$old['tableCells']);
    }
    stemStudioRecordCheck($old,'blind');
    $old['verified']=$old['answerVerified']=true; // Status from before individual cell gates.
    importFieldCheck(stemStudioSolutionEvidence($old)!==null && stemStudioMergedResponseBlanks($old),
        'Control does not reach the signed legacy recovery path');
    $source=['questions'=>[$old]];
    $ready=['state'=>'ready','draft'=>$source,'fingerprint'=>'same'];
    $before=serialize($ready);
    $expected=['questions'=>2,'fields'=>81,'keyed'=>$missing?80:81];
    if ($missing) $expected['missingTableKeys']=1;
    importFieldCheck(stemStudioImportSummary($source)===['questions'=>1,'fields'=>81,'keyed'=>$expected['keyed'],
        'pendingTables'=>1],'Generated table keys shifted');
    $result=stemStudioLatestImport($ready,null);
    $blocks=$result['conversion']['draft']['questions'];
    importFieldCheck($result['summary']===$expected && $result['progress']===null &&
        count(stemStudioTableAnswerCells($blocks[0]))===78,'Wrong field count after a table split');
    foreach ($blocks as $block)
        importFieldCheck(empty($block['verified']) && empty($block['answerVerified']) &&
            !isset($block['answerSeal']) && !isset($block['answerCheck']),'A child inherited an old group approval');
    importFieldCheck(stemStudioImportRetryPlan($ready,'same')===($missing?null:[]),
        'First complete block masked an unresolved later key, or complete local reuse was rejected');
    importFieldCheck(serialize($ready)===$before,'Mutated an existing import job');
    $interrupted=stemStudioCheckpoint(['started'=>1]+$job,'source',$source);
    $expired=stemStudioLatestImport($interrupted,null);
    importFieldCheck($expired['conversion']['state']==='failed' && $expired['progress']===null &&
        $expired['summary']===$expected,'Expired import did not summarize the recoverable draft');
    if ($missing) {
        foreach ($blocks as &$block) {
            unset($block['sourceWarning'],$block['sourceCheck']);
            stemStudioRecordCheck($block,'blind');
            $block['verified']=true;
            $incomplete=(stemStudioImportSummary(['questions'=>[$block]])['missingTableKeys']??0)>0;
            importFieldCheck(stemStudioVerifiedArithmetic($block)!==$incomplete,'An old seal cannot bypass incomplete table keys');
        }
        unset($block);
        $ready['draft']['questions']=$blocks;
        importFieldCheck(stemStudioImportRetryPlan($ready,'same')===null,'A stale native block bypassed the missing key gate');
        foreach ($blocks[1]['table']['rows'] as &$row) foreach ($row as &$cell) {
            if (is_array($cell) && $cell['answer']==='') $cell['grading']='written';
        }
        unset($row,$cell);
        stemStudioRecordCheck($blocks[1],'blind');
        $blocks[1]['verified']=true;
        $ready['draft']['questions']=$blocks;
        importFieldCheck(stemStudioImportSummary($ready['draft'])===
            ['questions'=>2,'fields'=>81,'keyed'=>80,'writtenTableCells'=>1],'A manual blank should remain unkeyed');
        importFieldCheck(stemStudioImportRetryPlan($ready,'same')===null,'A manual blank bypassed cache completeness');
    } else {
        $other=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Explain.','referenceKey'=>'Private key','points'=>1];
        stemStudioRecordCheck($other,'blind');
        $ready['draft']['questions']=array_merge([$old],array_fill(0,99,$other));
        importFieldCheck(stemStudioImportRetryPlan($ready,'same')===null,'Per-question recovery bypassed the draft limit');
    }
}
$teacher=['type'=>'table','points'=>3,'prompt'=>'Complete the table.','worksheetImport'=>true,
    'table'=>['rows'=>[['Column'],[['answer'=>'','grading'=>'written']],[['answer'=>'undetermined']],
        [['answer'=>'unknown','grading'=>'text']]]]];
importFieldCheck(stemStudioImportSummary(['questions'=>[$teacher]])===['questions'=>1,'fields'=>3,'keyed'=>1,
    'missingTableKeys'=>1,'writtenTableCells'=>1],'Blank written responses and literal keys are intentional');
foreach (['','undetermined','?','Unknown','[blank]','unreadable'] as $marker) {
    $item=$teacher;
    $item['table']['rows']=[['Type'],[['answer'=>$marker]]];
    stemStudioRecordCheck($item,'blind');
    importFieldCheck(empty($item['answerVerified']) && !stemStudioVerifiedArithmetic($item),'Placeholder received automatic approval');
}
echo "$checks import progress and complete cache checks passed\n";
