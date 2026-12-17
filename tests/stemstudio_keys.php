<?php
// Offline contract tests with a scripted drafting provider.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
class StemStudioModelRetry extends RuntimeException {
    public bool $throttled=true;
}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'ollama']]];
}
function stemStudioModel($instruction,$content,$task,$schema,$images): array {
    global $requests,$reply;
    $requests[]=$content['questions'];
    return $reply($content['questions']);
}
function checkKeys(bool $ok): void {
    if (!$ok) throw new Exception('Key generation contract failed');
}
$essay=['type'=>'essay','prompt'=>'Explain this observation.'];
$multipart=['type'=>'multipart','prompt'=>'Two parts','parts'=>[$essay,$essay]];
$draft=['questions'=>[$essay,$essay,$multipart,$essay+['referenceKey'=>'provided'],$essay+['diagram'=>['id'=>'missing']]],'reviewNotes'=>''];
$requests=[];
$reply=function ($batch) {
    global $requests;
    $key=['type'=>'essay','answer'=>'proposed'];
    if (count($requests)===1) return ['keys'=>[
        ['index'=>0]+$key,['index'=>1]+$key,['index'=>1]+$key,
        ['index'=>2,'type'=>'review','answer'=>''],['index'=>3]+$key,['index'=>-1]+$key
    ]];
    return ['keys'=>[['index'=>2]+$key,['index'=>1,'type'=>'number','answer'=>'0']]];
};
stemStudioCompleteKeys($draft);
checkKeys(array_column($requests[0],'index')===[0,1,2] && count($requests[0][2]['parts'])===2);
checkKeys(count($requests)===3 && array_column($requests[1],'index')===[1] && array_column($requests[2],'index')===[2]);
[$first,$second,$third,$fourth,$fifth]=$draft['questions'];
checkKeys($first['referenceKey']==='proposed' && $second['number']==='0');
checkKeys($third['type']==='multipart' && $third['parts']===$multipart['parts'] && $third['referenceKey']==='proposed');
checkKeys($fourth['referenceKey']==='provided' && stemStudioNeedsReference($fifth));
foreach (['invalid','throttled'] as $mode) {
    $requests=[];
    $draft=['questions'=>array_fill(0,50,$essay),'reviewNotes'=>''];
    $reply=function () use ($mode) {
        if ($mode==='throttled') throw new StemStudioModelRetry();
        return ['keys'=>'invalid'];
    };
    stemStudioCompleteKeys($draft);
    checkKeys(count($requests)===($mode==='invalid'?12:1));
    checkKeys(count(array_filter($draft['questions'],'stemStudioNeedsReference'))===50);
}
echo "Key generation contract passed\n";
checkKeys(stemStudioFractionProblem('Evaluate each expression. (-(1)/(2)) - (-3 (1)/(8)) - 1 (4)/(5)')===[33,40]);
checkKeys(stemStudioFractionProblem('2 - (7)/(8) + (-7 (5)/(8))')===[-13,2]);
checkKeys(stemStudioFractionProblem('Find each sum. (-(13)/(8)) + 3 (4)/(5)')===[87,40]);
checkKeys(stemStudioFractionProblem('Find each sum. 4 (1)/(2) + (-1 (4)/(7))')===[41,14]);
checkKeys(stemStudioFractionProblem('Find each difference. (-2 (1)/(4)) - 1 (1)/(2)')===[-15,4]);
checkKeys(stemStudioFractionProblem('Find each difference. (-4) - (-(1)/(2))')===[-7,2]);
foreach (['Find each sum. 1/2 - 1/3','Find each difference. 2/3 + 1/3',
    '1/2 - \left(1/3 - 1/4\right)','1/2 - (1/3 - 1/4)','1/2 + 1/0 + 1','2/3 + 5 * 2 - 1','1/2 + 1/3 - 2 rounded'] as $bad)
    checkKeys(stemStudioFractionProblem($bad)===null);
$reply=fn()=>['keys'=>[['index'=>0,'type'=>'number','answer'=>'3']]];
foreach (['Show your work.','Given: | Work: Formula: | Answer:','Show all steps.'] as $direction) {
    $draft=['questions'=>[['type'=>'essay','prompt'=>"How long? $direction"]],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    checkKeys($draft['questions'][0]['type']==='essay' && $draft['questions'][0]['referenceKey']==='3');
}
echo "Three-term fractions and work response checks passed\n";

StemStudioWorksheetModels::$active=true;
$CFG['GEN']['stem_worksheet_cheaper_key_file']='unused';
$requests=[];
$draft=['questions'=>array_fill(0,7,$essay),'reviewNotes'=>''];
$reply=fn()=>['keys'=>[]];
stemStudioCompleteKeys($draft);
checkKeys(array_map('count',$requests)===[7,4,3]);
checkKeys(array_column(array_merge($requests[1],$requests[2]),'index')===range(0,6));
checkKeys(count(array_filter($draft['questions'],'stemStudioNeedsReference'))===7);
$requests=[];
$draft=['questions'=>array_fill(0,6,$essay),'reviewNotes'=>''];
$reply=function ($batch) {
    global $requests;
    $keys=[];
    foreach ($batch as $q) {
        if (count($requests)===1 && $q['index']%2) continue;
        $keys[]=['index'=>$q['index'],'type'=>'essay','answer'=>'Proposed answer '.$q['index']];
    }
    return compact('keys');
};
stemStudioCompleteKeys($draft);
checkKeys(array_map(fn($batch)=>array_column($batch,'index'),$requests)===[[0,1,2,3,4,5],[1],[3],[5]]);
checkKeys(!array_filter($draft['questions'],'stemStudioNeedsReference'));
echo "Bounded Terra retries and complete-key exclusion passed\n";

foreach (['direct','polynomial','power','ambiguous','image','missing','wrong','explain','provided'] as $mode) {
    $options=[['text'=>'$2x + 3$'],['text'=>'$2x - 3$'],['text'=>'$x^2$']];
    if ($mode==='power') $options[1]['text']='$-8x^{4}+7x-8$';
    if ($mode==='ambiguous') $options[]=['text'=>'2x-3'];
    if ($mode==='image') $options[0]['image']=['file'=>'missing.png'];
    if ($mode==='provided') $options[0]['correct']=true;
    $question=['kind'=>['Mc'=>['answers'=>$options]]];
    $item=stemStudioConvertKind($mode==='explain'?'Explain.':'Simplify.',$question['kind'],1);
    if ($mode==='polynomial' || $mode==='power') {
        unset($item['referenceKey']);
        $item['type']='numfunc';
        $item['variables']='x';
        $item['expression']=$mode==='power'?'-8x^4+7x-8':'2x - 3';
    } elseif ($mode!=='provided') {
        $item['referenceKey']=match($mode) {'missing'=>'','wrong'=>'B',default=>'2x-3'};
    }
    $draft=['questions'=>[$essay,$item]];
    stemStudioRestoreChoices($draft,['pages'=>[['questions'=>[[]]],['questions'=>[$question]]]]);
    $out=$draft['questions'][1];
    if ($mode==='provided') checkKeys($out===$item);
    elseif ($mode==='power') checkKeys($out['type']==='choices' && $out['correct']==='\(-8x^{4}+7x-8\)');
    elseif (in_array($mode,['direct','polynomial'],true)) {
        checkKeys($out['type']==='choices' && $out['prompt']==='Simplify.' &&
            $out['correct']==='\(2x - 3\)' && count(stemStudioChoiceOptions($out))===3 &&
            !isset($out['expression']) && !isset($out['referenceKey']) && !$out['verified']);
    } else checkKeys(!empty($out['sourceWarning']) && !$out['verified'] && $out['prompt']===$item['prompt']);
}
echo "Unkeyed choice recovery and rejection checks passed\n";

$table="Time (s) | Distance (m)\n0 | 0\n1 | 5\n2 | 8";
$header="Speed\nGraph the following data on the grid below and answer the questions. SHOW WORK!\n".$table;
$withTable=fn($task,$data)=>['prompt'=>$header."\n\n".$task."\n".$data];
$items=[['prompt'=>$header],$withTable('What is the average speed after one second?',$table),
    $withTable('After two seconds?',$table),$withTable('After two seconds?',$table.'0')];
$before=$items;
stemStudioSeparatePlotTasks($items);
checkKeys($items[0]===$before[0] && $items[3]===$before[3] &&
    $items[2]['prompt']==="What is the average speed after two seconds? SHOW WORK!\n\n".$table &&
    substr_count($items[1]['prompt'],$table)===1);
$noContext=[$before[0],$before[2]];
stemStudioSeparatePlotTasks($noContext);
checkKeys($noContext[1]===$before[2]);
echo "Plot follow-up and conflicting table checks passed\n";

$source=['label'=>'2','status'=>'saved','question_index'=>0,'figure'=>'none'];
$drill=['stem'=>"Balance the equations.\na. H2 + O2 → H2O\nb. Na + Cl2 → NaCl\nc. N2 + H2 → NH3",
        'kind'=>['Short'=>['sample'=>'']]];
foreach ([$drill,['points'=>5]+$drill,['kind'=>['Short'=>['sample'=>'key']]]+$drill,
         ['stem'=>str_replace('b.','c.',$drill['stem'])]+$drill,['image'=>['file'=>'x']]+$drill] as $k=>$question) {
    $trace=['pages'=>[['items'=>[$source],'questions'=>[$question]]]];
    stemStudioSplitReactionDrills($trace);
    $page=$trace['pages'][0];
    checkKeys($k ? $page['questions']===[$question] :
        count($page['questions'])===3 && $page['items'][2]['label']==='2c' &&
        $page['items'][2]['question_index']===2 && str_contains($page['questions'][1]['stem'],'Balance the equations.'));
}
echo "Independent chemistry drill checks passed\n";

$dependent=['worksheetImport'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
foreach (['The same box is problem #3 is sitting still.', 'Use the answer to question 9.', 'As in exercise 4, find x.'] as $prompt) {
    $item=$dependent+['prompt'=>$prompt,'type'=>'essay'];
    stemStudioUpdateVerification($item);
    checkKeys(!$item['verified'] && !empty($item['sourceWarning']) && !stemStudioSourceReady($item));
}
checkKeys(stemStudioSourceReady($dependent+['prompt'=>'Problem 4. Add the same number to both sides.']));
checkKeys(stemStudioSourceReady(['prompt'=>'Use question 3.']));
echo "Cross-problem dependency checks passed\n";

$plotRow=fn($task)=>['kind'=>['Short'=>['sample'=>'']],'stem'=>$header."\n\n".$table."\n".$task];
$first=$plotRow('What is the average speed after one second?');
$next=$plotRow('After two seconds?');
foreach ([$next,['points'=>2]+$next,['image'=>['file'=>'x']]+$next,
    ['kind'=>['Short'=>['sample'=>'0']]]+$next,['stem'=>$header."\n\n".$table."0\nAfter two seconds?"]+$next] as $n=>$row) {
    $trace=['pages'=>[['questions'=>[$first,$row],'items'=>[$source,array_replace($source,['question_index'=>1])]]]];
    stemStudioSplitSharedPlot($trace);
    $page=$trace['pages'][0];
    checkKeys($n ? $page['questions']===[$first,$row] :
        (array_column($page['items'],'question_index')===[0,1,2] &&
        $page['questions'][0]['stem']===$header &&
        $page['questions'][2]['stem']==="What is the average speed after two seconds? SHOW WORK!\n\n".$table));
}
echo "Shared plot trace checks passed\n";

$parts=[];
foreach (range('a','j') as $letter) $parts[]=['stem'=>"$letter. H2 + O2 → H2O",'kind'=>['Short'=>['sample'=>'']]];
foreach (['plain','key','image','weighted'] as $case) {
    $rows=$parts;
    if ($case==='key') $rows[5]['kind']['Short']['sample']='0';
    if ($case==='image') $rows[3]['image']=['file'=>'x'];
    if ($case==='weighted') $rows[1]['points']=2;
    $parent=['stem'=>'Balance these equations.','kind'=>['Multipart'=>['parts'=>$rows]]];
    $trace=['pages'=>[['items'=>[$source],'questions'=>[$parent]]]];
    stemStudioSplitReactionDrills($trace);
    $qs=$trace['pages'][0]['questions'];
    checkKeys($case==='plain' ? (count($qs)===10 && $qs[9]['kind']===['Short'=>['sample'=>'']]) : $qs===[$parent]);
}
echo "Oversized multipart drill checks passed\n";
