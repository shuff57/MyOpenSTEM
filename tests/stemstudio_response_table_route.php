<?php
// Run php tests/stemstudio_response_table_route.php. Single selected PDF page.
// Real Poppler, job status, writer queue, field checks, costs and grade engine.
// No network or site configuration. The only double is the provider boundary.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
const GRID_KEY=['6','10','14','21','0'];
const GRID_ROWS=[['Number','Double','Triple'],['2','4',''],['5','','15'],['7','',''],['0','','0']];

function stemStudioModel($instructions,$input,$task,$schema,$images=null): array {
    global $mode,$calls;
    $op=array_key_first($input);
    gridAssert(in_array($op,['questions','problems','pairs'],true),"unexpected $op dispatch");
    $meter=StemStudioUsage::$active;
    $writer=$op==='questions';
    gridAssert($task===($writer?'hint':'draft') && $meter->stage===($writer?'answers':'verification'),'wrong stage or role');
    gridAssert(count($input[$op])===1 && $input[$op][0]['index']===0,'wrong group owner');
    $entry=$input[$op][0];
    $model=StemStudioWorksheetModels::models()[$task]['model'];
    // The local proof must precede the first request. Nothing from the PDF
    // or task answers belongs in the meter.
    if (!$calls) {
        $log=array_map(fn($line)=>json_decode($line,true),file($meter->path));
        $route=array_values(array_filter($log,fn($e)=>isset($e['route'])));
        gridAssert(!array_column($log,'start') && count($route)===1 && $route[0]['route']==='response-table' &&
            ($route[0]['grid']['rows']??null)===5 && ($route[0]['grid']['columns']??null)===3 &&
            ($route[0]['grid']['blanks']??null)===5 &&
            !preg_match('/Triple|tableCells|source\.pdf|pageHash/',json_encode($log)),'missing or late proof receipt');
    }
    $calls[]=$op;
    $meter->end($meter->start($model),200,['id'=>'event-'.count($calls),'model'=>$model,
        'usage'=>['prompt_tokens'=>30,'completion_tokens'=>5,'cost'=>0.0000001]]);
    $payload=json_encode($input,JSON_THROW_ON_ERROR);
    gridAssert(!preg_match('/sourceCheck|answerSeal|pdfDrawing|pdfObjects|pageHash|Unselected exercise|source\.pdf/',$payload),'source metadata leaked');
    if ($op!=='pairs') gridAssert(!preg_match('/referenceKey|proposed|independent|tableCells/',$payload),'blind input exposed key');
    $result=[];
    if ($writer) {
        $retry=count($calls)>1;
        gridAssert($entry['cellOrder']===($retry?[GRID_POS[2]]:GRID_POS),'incorrect cell or retry order');
        foreach ($entry['cellOrder'] as $address) {
            $i=array_search($address,GRID_POS,true);
            if ($i===2 && ($mode==='omitted' || ($mode==='retry' && !$retry))) continue;
            $result[]=[...$address,$i===2 && $mode==='wrong'?'18':GRID_KEY[$i]];
        }
        return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode(array_reverse($result))]]];
    }
    foreach ($entry['requestedFields'] as $f) {
        $i=$f['field']-1;
        gridAssert([$f['row'],$f['column']]===GRID_POS[$i],'wrong blind cell');
        if ($op==='problems') {
            if ($mode==='incomplete' && $i===2) continue;
            $result[]=['field'=>$i+1,'solution'=>GRID_KEY[$i]];
        } else {
            gridAssert($f['independent']===GRID_KEY[$i] && $f['proposed']['answer']===GRID_KEY[$i],'unmatched evidence');
            $result[]=['field'=>$i+1,'verdict'=>$i===2 && $mode==='dispute'?'disagree':'agree',
                'check'=>'The corresponding row gives '.GRID_KEY[$i].'.'];
        }
    }
    return ['results'=>[['index'=>0,'fields'=>array_reverse($result)]]];
}

$checks=0;
stemStudioWorkspace(static function ($dir) {
    global $mode,$calls,$CFG,$DBH;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>$dir.'/absent',
        'stem_worksheet_sonnet'=>true,'stem_worksheet_parallel'=>false,'stem_import_usage_dir'=>$dir];
    $models=StemStudioWorksheetModels::models();
    $failed=null;
    foreach (['ok','selected','retry','wrong','omitted','incomplete','dispute','interrupt','resumed'] as $mode) {
        $calls=$stages=[];
        $page=$mode==='selected'?2:1;
        $path=$dir.'/exercise.pdf';
        file_put_contents($path,gridDocument($page===2));
        $fields=['reuse'=>'1','firstPage'=>(string)$page];
        $previous=$mode==='resumed'?$failed:null;
        $prior=$previous?stemStudioImportStatus($previous,$dir):null;
        $source=stemStudioPrepareImport($path,false,$fields,$models,$previous);
        gridAssert($source['plan']===null && $source['first']===$page && $source['last']===$page,'not fresh');
        $png=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f',(string)$page,'-l',(string)$page,
            '-scale-to','1800','-png','-singlefile',$path],13000000);
        $job=stemStudioBeginImport('Practice',$source['fingerprint'],$dir,$prior,null);
        $job=stemStudioReserveSelection($job,$page,$page,$previous);
        $queued=stemStudioLatestImport($job,$dir);
        gridAssert($queued['usage']['running'] && !$queued['usage']['calls'] && $queued['progress']['stage']==='conversion','not queued');
        $checkpoint=static function($stage,$draft) use (&$job,&$stages,$mode,$dir,$page) {
            $stages[]=$stage;
            gridAssert(empty($draft['questions'][0]['verified']) && !isset($draft['questions'][0]['answerSeal']),
                'a local grid proof alone cannot sign an answer');
            $job=stemStudioCheckpoint($job,$stage,$draft);
            $q=$job['draft']['questions'][0];
            $progress=stemStudioLatestImport($job,$dir);
            gridAssert(!isset($progress['conversion']['draft']) && $progress['progress']['stage']===$stage &&
                $progress['progress']['fields']===5 && $q['sourcePage']===$page,'checkpoint exposure or count');
            gridAssert(!$q['verified'] && !$q['answerVerified'] && !$q['approved'] && !empty($q['sourceWarning']) &&
                !array_intersect(['answerSeal','sourceCheck','answerCheck','verification'],array_keys($q)),'early approval');
            if ($stage==='verification' && $mode==='interrupt') throw new StemStudioConflict('Stop at checkpoint');
        };
        $attachment=['type'=>'document','bytes'=>$source['data'],'firstPage'=>$page,'lastPage'=>$page,'checkpoint'=>$checkpoint];
        try {
            $draft=stemStudioConvertDocument($attachment,'Practice',$job['usageFile']);
            gridAssert($mode!=='interrupt','interruption ignored');
            $job=['state'=>'ready','draft'=>$draft]+$job;
        } catch (StemStudioConflict $e) {
            gridAssert($mode==='interrupt' && $calls===['questions'],'unexpected retry after interruption');
            $job['state']='failed';
            $failed=$job;
        }
        $done=stemStudioLatestImport($job,$dir);
        $cost=stemStudioImportCost($dir.'/'.$job['usageFile']);
        $writers=count(array_keys($calls,'questions',true));
        gridAssert($cost['route']==='response-table' && !$cost['issues'] && $cost['pages']===1 &&
            $cost['success']===($mode!=='interrupt') && $cost['attempts']===count($calls) && $cost['calls']===count($calls) &&
            $cost['stages']===['conversion'=>0,'answers'=>100*$writers,'verification'=>100*(count($calls)-$writers),'source'=>0] &&
            !$done['usage']['partial'] && $done['usage']['latest']===100*count($calls) &&
            $done['usage']['total']===100*count($calls)+($mode==='resumed'?100:0),'wrong route or cost');
        gridAssert(!StemStudioWorksheetModels::$active && !StemStudioUsage::$active && $stages[0]==='answers' &&
            end($stages)==='verification' && !str_contains(json_encode($done),$job['usageFile']),'bad checkpoint or status');
        $ok=in_array($mode,['ok','selected','retry','resumed'],true);
        $summary=$done['summary'];
        $draft=stemStudioNormalizeDraft(json_decode(json_encode($done['conversion']['draft']),true));
        $q=$draft['questions'][0];
        gridAssert(count($draft['questions'])===1 && $q['sourcePage']===$page && $summary['fields']===5 &&
            $summary['keyed']===($mode==='omitted'?4:5) && empty($q['approved']) && $q['verified']===$ok,'teacher status');
        gridAssert((stemStudioPrepareImport($path,false,$fields,$models,$job)['plan']===[])===$ok,'cache decision');
        if ($mode==='interrupt') {
            gridAssert(!empty($q['sourceWarning']) && empty($q['answerSeal']) && empty($q['sourceCheck']),
                'interrupted receipt survived');
            continue;
        }
        gridAssert($q['type']==='table' && str_contains($q['prompt'],'Complete the table.') &&
            array_map(fn($f)=>[$f['row'],$f['column']],stemStudioResponsePlan($q))===GRID_POS,'lost table or addresses');
        foreach (GRID_ROWS as $r=>$row) foreach ($row as $c=>$v) if ($v!=='')
            gridAssert($q['table']['rows'][$r][$c]===$v,'changed printed value');
        foreach (GRID_POS as $i=>[$r,$c]) {
            $want=$i===2 ? match($mode) {'omitted'=>'','wrong'=>'18',default=>GRID_KEY[$i]} : GRID_KEY[$i];
            gridAssert($q['table']['rows'][$r][$c-1]['answer']===$want,'misplaced key or silently repaired wrong value');
        }
        if (!$ok) {
            gridAssert(empty($q['answerSeal']) && !stemStudioVerification($q),'unsupported answer receipt');
            try {
                stemStudioCompileQuestion($q,true);
                gridAssert(false,'allowed unchecked assignment');
            } catch (InvalidArgumentException $e) {
                gridAssert(str_contains($e->getMessage(),'approve'),'unrelated assignment error');
            }
            if ($mode==='omitted') {
                gridAssert(($summary['missingTableKeys']??null)===1 && $calls===['questions','questions'],
                    'should only retry a genuinely missing address');
            }
            if ($mode==='dispute') {
                $manual=stemStudioCompileQuestion(['approved'=>true]+$q,true);
                gridAssert(stemStudioCheckScoring($DBH,$q,$manual)===5,'explicit teacher decision unavailable');
            }
            continue;
        }
        gridAssert($calls===($mode==='retry'?['questions','questions','problems','pairs']:['questions','problems','pairs']) &&
            ($q['sourceCheck']['version']??null)===1 && $q['sourceCheck']['pageHash']===hash('sha256',$png) && $q['answerCheck']==='fields' &&
            hash_equals(stemStudioAnswerSeal($q),$q['answerSeal']),'missing independent evidence');
        $native=stemStudioCompileQuestion($q,true);
        gridAssert(stemStudioCheckScoring($DBH,$q,$native)===5,'native score check failed');
        $display=stemStudioRender($DBH,$native,7,true,false);
        $html=$display['html'];
        gridAssert(empty($display['errors']) && !isset($display['jsparams']['ans']) &&
            !preg_match('/answerSeal|tableCells|pageHash|sourceCheck|Unselected exercise|source\.pdf/',$html),
            'student view exposed source or key metadata');
        $document=new DOMDocument();
        gridAssert(@$document->loadHTML($html,LIBXML_NONET),'unreadable student table');
        $xpath=new DOMXPath($document);
        $names=[];
        foreach (GRID_POS as $i=>[$r,$c]) {
            $nodes=$xpath->query("//table/tbody/tr[$r]/*[$c]//input");
            gridAssert($nodes->length===1 && $nodes[0]->getAttribute('value')==='' &&
                $nodes[0]->getAttribute('name')==='qn'.(1000+$i),'wrong student response location');
            $names[]=$nodes[0]->getAttribute('name');
        }
        foreach ([GRID_KEY,['6','10','18','21','0']] as $i=>$answers) {
            $_POST=array_combine($names,$answers);
            $score=stemStudioStandalone($DBH,$native,7,true)->scoreQuestion(0);
            $_POST=[];
            gridAssert(empty($score['errors']) && $score['raw']===[1.,1.,$i?0.:1.,1.,1.],'wrong native marks');
        }
        if ($mode==='selected') {
            gridAssert(stemStudioPrepareImport($path,false,['reuse'=>'1','firstPage'=>'1'],$models,$job)['plan']===null,
                'cached the wrong physical page');
        }
        $job['draft']['questions'][0]['table']['rows'][3][1]['answer']='18';
        gridAssert(stemStudioPrepareImport($path,false,$fields,$models,$job)['plan']===null &&
            empty(stemStudioLatestImport($job,$dir)['conversion']['draft']['questions'][0]['verified']),'stale approval');
    }
});
echo "$checks response-table checks passed\n";
