<?php
// Run php tests/stemstudio_grid_recovery.php. Single selected PDF page.
// Real Poppler, job status, writer queue, field checks, costs and grade engine.
// No network or site configuration. The only double is the provider boundary.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
const GRID_KEY=['9','18','22','33','0'];
const GRID_ROWS=[['Number','Double','Triple'],['3','6',''],['9','','27'],['11','',''],['0','','0']];

function stemStudioModel($instructions,$input,$task,$schema,$images=null): array {
    global $calls,$reply;
    $op=array_key_first($input);
    $calls[]=$op;
    gridAssert($op==='questions','private reference reached a checker: '.$op);
    gridAssert(count($input['questions'])===1 && $input['questions'][0]['cellOrder']===GRID_POS,'lost address request');
    $model=StemStudioWorksheetModels::models()[$task]['model'];
    $meter=StemStudioUsage::$active;
    $meter->end($meter->start($model),200,['id'=>'synthetic','model'=>$model,
        'usage'=>['prompt_tokens'=>30,'completion_tokens'=>5,'cost'=>0.000001]]);
    return ['keys'=>[['index'=>0]+$reply]];
}
function gridHold(array $draft,?string $reference,bool $aligned): array {
    gridAssert(count($draft['questions'])===1,'question count');
    $q=$draft['questions'][0];
    gridAssert($q['type']==='table' && $q['points']===1 && $q['sourcePage']===1 &&
        str_contains($q['prompt'],'Complete the table.'),'lost native grid, printed points or directions');
    gridAssert(!isset($q['tableCells']) && !isset($q['answerCheck']) && empty($q['verified']) && empty($q['approved']) &&
        empty($q['answerVerified']) && empty($q['answerSeal']) && !stemStudioVerification($q),'ready without checking');
    gridAssert(!empty($q['sourceWarning']) && ($q['referenceKey']??null)===$reference &&
        stemStudioProposedKey($q)===null,'missing private reference, warning or eligible for whole-item check');
    foreach (GRID_ROWS as $r=>$row) foreach ($row as $c=>$given) {
        $actual=$q['table']['rows'][$r][$c];
        if ($given!=='') gridAssert($actual===$given,'changed printed given');
        else {
            $index=array_search([$r,$c+1],GRID_POS,true);
            gridAssert(is_int($index) && $actual['answer']===($aligned?GRID_KEY[$index]:''),
                'borrowed note line as key or misplaced aligned suggestion');
        }
    }
    $summary=stemStudioImportSummary($draft);
    gridAssert($summary['fields']===5 && $summary['keyed']===($aligned?5:0) &&
        ($summary['missingTableKeys']??0)===($aligned?0:5),'incorrect field or key count');
    return $q;
}

$checks=0;
stemStudioWorkspace(static function($dir) {
    global $mode,$calls,$reply,$CFG,$DBH;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>$dir.'/absent',
        'stem_worksheet_sonnet'=>true,'stem_worksheet_parallel'=>false,'stem_import_usage_dir'=>$dir];
    $models=StemStudioWorksheetModels::models();
    $path=$dir.'/grid.pdf';
    file_put_contents($path,gridDocument(false,'1. Complete the table. [1 point]'));
    $fields=['reuse'=>'1'];
    $source=stemStudioPrepareImport($path,false,$fields,$models,null);
    $full="Number | Double | Triple\n3 | 6 | 9\n9 | 18 | 27\n11 | 22 | 33\n0 | 0 | 0";
    $wrong=str_replace('3 | 6 |','3 | 8 |',$full);
    $cases=[
        'essay'=>['essay','PrivateCanary. Check which multiples were intended.'],
        'table'=>['table','PrivateCanary. The columns show multiples of the first number.'],
        'zero'=>['table','0'],
        'short'=>['table','["9","18"]',"9\n18"],
        'five-lines'=>['essay',"PrivateCanary\nmanual calculation\ncompare\nrecheck\nrevise"],
        'changed-given'=>['essay',$wrong],
        'changed-zero'=>['table',str_replace('0 | 0 | 0','1 | 0 | 0',$full)],
        'wrong-header'=>['essay',str_replace('Double | Triple','Triple | Double',$full)],
        'short-row'=>['table',str_replace('9 | 18 | 27','9 | 18',$full)],
        'no-heading'=>['essay',substr($full,strpos($full,"\n")+1)],
        'aligned'=>['essay',$full],
        'reordered'=>['table',str_replace("3 | 6 | 9\n9 | 18 | 27","9 | 18 | 27\n3 | 6 | 9",$full)],
    ];
    foreach ($cases as $mode=>$case) {
        $calls=$stages=[];
        $reply=['type'=>$case[0],'answer'=>$case[1]];
        $reference=$case[2]??$case[1];
        $aligned=in_array($mode,['aligned','reordered'],true);
        $job=stemStudioBeginImport('Practice',$source['fingerprint'],$dir,null,null);
        $job=stemStudioReserveSelection($job,1,1,null);
        $checkpoint=static function($stage,$draft) use (&$job,&$stages,$dir,$reference,$aligned) {
            $before=!$stages;
            $stages[]=$stage;
            $job=stemStudioCheckpoint($job,$stage,$draft);
            $progress=stemStudioLatestImport($job,$dir);
            gridAssert(!isset($progress['conversion']['draft']) && $progress['progress']['fields']===5 &&
                !str_contains(json_encode($progress),'PrivateCanary'),'status leaked private data or lost fields');
            gridHold($job['draft'],$before?null:$reference,!$before && $aligned);
        };
        $draft=stemStudioConvertDocument(['type'=>'document','bytes'=>$source['data'],'firstPage'=>1,'lastPage'=>1,
            'checkpoint'=>$checkpoint],'Practice',$job['usageFile']);
        $cost=stemStudioImportCost($dir.'/'.$job['usageFile']);
        gridAssert($calls===['questions'] && end($stages)==='verification' && $cost['route']==='response-table' &&
            $cost['stages']['verification']===0 && $cost['stages']['answers']===1000 && $cost['attempts']===1,
            'unexpected assessment or spend');
        foreach ([['state'=>'failed'],['state'=>'running','started'=>1],['state'=>'ready','draft'=>$draft]] as $status) {
            $jobCopy=$status+$job;
            $done=stemStudioLatestImport($jobCopy,$dir);
            $restored=json_decode(json_encode($done['conversion']['draft']),true);
            gridHold($restored,$reference,$aligned);
            $normal=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($restored));
            $q=gridHold($normal,$reference,$aligned);
        }
        gridAssert(stemStudioPrepareImport($path,false,$fields,$models,$jobCopy)['plan']===null,'reused held import');
        try {
            stemStudioCompileQuestion($q,true);
            gridAssert(false,'allowed unchecked assignment');
        } catch (InvalidArgumentException $e) {
            gridAssert(str_contains($e->getMessage(),'approve'),'unrelated assignment error');
        }
        foreach (GRID_POS as $index=>[$r,$c]) $q['table']['rows'][$r][$c-1]['answer']=GRID_KEY[$index];
        $q['approved']=true;
        $native=stemStudioCompileQuestion($q,true);
        gridAssert(stemStudioCheckScoring($DBH,$q,$native)===5,'manual repair scoring');
        $render=stemStudioRender($DBH,$native,7,true,false);
        gridAssert(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
            !preg_match('/PrivateCanary|referenceKey|tableCells|sourceCheck/',json_encode($render)) &&
            !str_contains($render['html'],$full),'teacher-only reference in student view');
        $stake=$q;
        $stake['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
        $stake['answerCheck']='fields';
        $stake['answerSeal']='stale';
        $stake['sourceWarning']='An earlier warning.';
        $stake['verified']=$stake['answerVerified']=true;
        $other=['type'=>'number','prompt'=>'Calculate 1 + 1.','number'=>'2','points'=>1,
            'sourcePage'=>1,'worksheetImport'=>true,'approved'=>true,'title'=>'Separate'];
        $next=['sourcePage'=>2]+$stake;
        $original=['title'=>'Synthetic','reviewNotes'=>'Prior note','questions'=>[$stake,$other,$next]];
        $held=stemStudioGridReview($original,1);
        gridAssert(stemStudioGridReview($held,1)===$held,'duplicate source warning');
        gridAssert($held['questions'][1]===$other && $held['questions'][2]===$next &&
            str_contains($held['reviewNotes'],'Prior note'),'late review touched another question or erased notes');
        $one=$held['questions'][0];
        gridAssert(empty($one['verified']) && empty($one['approved']) && empty($one['answerSeal']) &&
            !isset($one['sourceCheck']) && !isset($one['answerCheck']) && $one['referenceKey']===$reference &&
            str_contains($one['sourceWarning'],'An earlier warning.') && $one['table']===$q['table'],
            'late source review lost review, reference or addressed values');
        $copy=$q;
        unset($copy['referenceKey']);
        gridAssert(stemStudioCompileQuestion($copy,true)===$native,'private note altered native content');
    }
    // A matching number of lines does not prove one key per blank in an
    // older essay. A true vector of one independent answer per line still works.
    $mode='legacy';
    $essay=['title'=>'Table','worksheetImport'=>true,'type'=>'essay','points'=>5,'sourcePage'=>1,
        'prompt'=>"Complete the table.\nNumber | Double | Triple\n3 | 6 | ___\n9 | ___ | 27\n11 | ___ | ___\n0 | ___ | 0"];
    foreach ([$wrong,str_replace(' | ','|',$wrong),str_replace(' | ',' || ',$wrong),
        "Number | Double | Triple\n3\n9\n11\n0","9\n18\n22 | 33\n33\n0",
        "Number | Double | Triple\n3 | |\n9 | |\n11 | |\n0 | |","9\n18\n | | \n33\n0"] as $lines) {
        $q=$essay+['referenceKey'=>$lines,'answerCheck'=>'independent','verified'=>true,'answerVerified'=>true];
        gridAssert(!stemStudioRecoverKeyedTable($q) && $q['type']==='essay' && $q['referenceKey']===$lines &&
            !isset($q['table']) && !isset($q['answerCheck']) && empty($q['verified']),'legacy recovery consumed a rejected grid');
        $q=stemStudioRecoverWorksheetFields(['questions'=>[$essay+['referenceKey'=>$lines]]])['questions'][0];
        gridAssert($q['type']==='essay' && $q['referenceKey']===$lines && empty($q['verified']),'legacy reopen consumed pipe lines');
    }
    foreach ([GRID_KEY,['|x|','|y|','|z|','|v|','|w|'],['P(A | B)','P(A | C)','|v| + 2','1','0']] as $lines) {
        $q=$essay+['referenceKey'=>implode("\n",$lines)];
        gridAssert(stemStudioRecoverKeyedTable($q) && $q['type']==='table','broke existing per-line key');
        foreach (GRID_POS as $index=>[$r,$c])
            gridAssert($q['table']['rows'][$r][$c-1]['answer']===$lines[$index],'changed legacy per-line key');
    }
    $table=stemStudioSourceResponseTable($essay['prompt']);
    $q=$essay+['referenceKey'=>'PrivateCanary'];
    $stale=$table;
    $stale['rows'][1][1]='8';
    foreach ([[[$q],$stale],[[$q,$essay],$table],[[['approved'=>true]+$q],$table]] as [$questions,$physical]) {
        $original=['questions'=>$questions];
        gridAssert(stemStudioGridRecovery($original,$physical)===$original,'overwrote a stale, unrelated or approved item');
    }
});
echo "$checks offline grid recovery checks passed\n";
