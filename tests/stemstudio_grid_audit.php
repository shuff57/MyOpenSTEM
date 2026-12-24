<?php
// Real Poppler, verSHion drawer and grading. The only simulated responses
// come from the model gateway. Run with a disposable qimages directory.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
const GRID_ROWS=[['Number','Double','Triple'],['3','6',''],['9','','27'],['11','',''],['0','','0']];
const GRID_ANSWERS=['9','18','22','33','0'];
const GRID_TRANSCRIPT="Complete the table.\nNumber | Double | Triple\n3 | 6 | [blank]\n9 | [blank] | 27\n11 | [blank] | [blank]\n0 | [blank] | 0";

function stemStudioModel($instructions,$input,$task,$schema,$images=null): array {
    global $calls,$entry,$imageDigest,$auditCredit;
    $op=array_key_first($input);
    $calls[]=$op;
    if ($meter=StemStudioUsage::$active) {
        $model=StemStudioWorksheetModels::models()[$task]['model'];
        $meter->end($meter->start($model),200,['id'=>'synthetic-'.count($calls),'model'=>$model,
            'usage'=>['prompt_tokens'=>30,'completion_tokens'=>5,'cost'=>0.000001]]);
    }
    gridAssert(!preg_match('/sourceGrid|sourceCheck|sourcePage|pageHash|\.pdf|referenceKey|answerSeal|tableCells/',
        json_encode($input)),'private context reached a reader');
    if ($op==='page') {
        gridAssert($input===['page'=>1] && $task==='hint' && $images['type']==='image' &&
            hash('sha256',base64_decode($images['source']['data'],true))===$imageDigest,'expected only the printed image');
        return ['results'=>[$entry]];
    }
    if ($op==='cards') {
        gridAssert($task==='review' && count($images)>2 && $images[0]['type']==='image' &&
            hash('sha256',base64_decode($images[0]['source']['data'],true))===$imageDigest &&
            !array_column($input['cards'],'credit') && count($input['cards'])===1,'expected two independent images without weights');
        return ['results'=>[['index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,
            'credit'=>$auditCredit??$entry['credit'],'responseCount'=>5,'evidence'=>'The printed grid has exactly five answer cells.']]];
    }
    gridAssert(in_array($op,['questions','problems','pairs'],true),'unexpected retry or fallback '.$op);
    $request=$input[$op][0];
    if ($op==='questions') {
        gridAssert($request['cellOrder']===GRID_POS,'wrong visual addresses');
        $triples=array_map(static fn($p,$key)=>[...$p,$key],GRID_POS,GRID_ANSWERS);
        return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode(array_reverse($triples))]]];
    }
    $fields=[];
    foreach ($request['requestedFields'] as $f) {
        $i=$f['field']-1;
        gridAssert([$f['row'],$f['column']]===GRID_POS[$i],'lost cell in blind check');
        if ($op==='pairs') {
            gridAssert($f['independent']===GRID_ANSWERS[$i] && $f['proposed']['answer']===GRID_ANSWERS[$i],'crossed evidence');
            $fields[]=['field'=>$i+1,'verdict'=>'agree','check'=>'The two readings match the corresponding multiple.'];
        } else {
            gridAssert(!isset($f['proposed']) && !isset($f['independent']),'exposed the proposed answer');
            $fields[]=['field'=>$i+1,'solution'=>GRID_ANSWERS[$i]];
        }
    }
    return ['results'=>[['index'=>0,'fields'=>$fields]]];
}

$checks=0;
stemStudioWorkspace(static function($dir) {
    global $CFG,$mode,$calls,$entry,$imageDigest,$auditCredit,$DBH;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>$dir.'/absent',
        'stem_worksheet_sonnet'=>true,'stem_worksheet_parallel'=>false,'stem_import_usage_dir'=>$dir];
    $original=['index'=>0,'label'=>'1','owner'=>0,'directions'=>'','settings'=>'','kind'=>'table',
        'box'=>[100,140,835,500],'parts'=>[],'responses'=>[],'credit'=>['total'=>'','parts'=>[]],
        'prompt'=>GRID_TRANSCRIPT];
    $pdf="$dir/grid.pdf";
    $png="$dir/print.png";
    $prepare=static function($bytes) use ($pdf,$png,$dir,&$imageDigest) {
        file_put_contents($pdf,$bytes);
        stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-png','-singlefile',$pdf,"$dir/print"],1024);
        $imageDigest=hash_file('sha256',$png);
        $text=stemStudioPdfReadText($pdf,1,1,32000);
        $direct=stemStudioReadPrintedGrid($pdf,$png,1,'Practice',$text,$review,$pending);
        return [$direct,$pending,$review];
    };
    $mode='agreement';
    [$local,$candidate,$review]=$prepare(gridMapped(gridDrawing(),true));
    gridAssert(!$local && $review===1 && $candidate['table']['rows'][4][2]==='0','unconfirmed embedded text');
    StemStudioWorksheetModels::$active=true;
    $inventory=static function(array $row,?array $independent=null) use ($png,&$entry,&$calls,&$auditCredit) {
        $entry=$row;
        $calls=[];
        $auditCredit=$independent;
        StemStudioWorksheetModels::$reviewsLeft=2;
        $result=stemStudioInventoryPage($png,1,'Practice');
        gridAssert($result && $calls===['page','cards'] && !empty($result['questions'][0]['sourceGridSeal']),'lack of corroboration');
        return $result;
    };
    $match=$inventory($original);
    gridAssert(stemStudioGridInventoryAgrees($candidate,$match),'rejected exact match');
    foreach ([
        'label'=>['label'=>'2'],
        'row'=>['prompt'=>str_replace('9 | [blank] | 27','8 | [blank] | 27',GRID_TRANSCRIPT)],
        'zero'=>['prompt'=>str_replace('0 | [blank] | 0','0 | [blank] | 8',GRID_TRANSCRIPT)],
        'precision'=>['prompt'=>str_replace('0 | [blank] | 0','0 | [blank] | 0.0',GRID_TRANSCRIPT)],
        'heading'=>['prompt'=>str_replace('Triple','Third',GRID_TRANSCRIPT)],
        'column'=>['prompt'=>str_replace('3 | 6 | [blank]','3 | [blank] | 6',GRID_TRANSCRIPT)],
        'direction'=>['prompt'=>str_replace('Complete the table.','Complete the table. Round the answers.',GRID_TRANSCRIPT)],
        'explicit credit'=>['credit'=>['total'=>'1','parts'=>[]]],
    ] as $mode=>$variation) {
        $other=$inventory($variation+$original);
        gridAssert(!stemStudioGridInventoryAgrees($candidate,$other),'different but freshly sealed image accepted');
    }
    foreach (['sourceWarning'=>'Review.','sourceDetached'=>true,'sourcePage'=>2,'sourcePointsReview'=>true,
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('0',64)],'sourceGridSeal'=>'stale',
        'missingImage'=>true,'referenceKey'=>'PrivateCanary','approved'=>true] as $mode=>$value) {
        $other=$match;
        $other['questions'][0][$mode]=$value;
        gridAssert(!stemStudioGridInventoryAgrees($candidate,$other),'stale claim accepted');
    }
    $mode='extra task';
    $other=$match;
    $other['questions'][]=$other['questions'][0];
    gridAssert(!stemStudioGridInventoryAgrees($candidate,$other) &&
        !stemStudioGridInventoryAgrees($candidate,['reviewNotes'=>'Check page.']+$match),'dropped task or warning');
    $mode='credit';
    [,$one]=$prepare(gridMapped(gridDrawing('1. Complete the table. [1 point]'),true));
    $weighted=['credit'=>['total'=>'1','parts'=>[]]]+$original;
    gridAssert(stemStudioGridInventoryAgrees($one,$inventory($weighted)) &&
        !stemStudioGridInventoryAgrees($one,$inventory($original)) &&
        !stemStudioGridInventoryAgrees($one,$inventory($weighted,['total'=>'4','parts'=>[]])),'credit conflict');
    StemStudioWorksheetModels::$active=false;
    $auditCredit=null;
    $digests=[];
    $drawing=gridDrawing();
    foreach ([
        'trusted'=>gridPdf($drawing),
        'corroborated'=>gridMapped($drawing,true),
        'wrong mapped digit'=>gridMapped($drawing,true,'8'),
        'untrusted mapped font'=>gridMapped($drawing,false),
        'missing border'=>gridPdf(str_replace('72 560 m 492 560 l S','72 560 m 290 560 l S',$drawing)),
    ] as $mode=>$bytes) {
        $calls=$stages=[];
        $entry=$original;
        [$direct,$pending,$review]=$prepare($bytes);
        $digests[$mode]=$imageDigest;
        $local=$mode==='trusted';
        $agrees=$mode==='corroborated';
        $held=!$local && !$agrees;
        gridAssert((bool)$direct===$local && (bool)$pending===($agrees || $mode==='wrong mapped digit') &&
            $review===($local?null:1),'unproved local route');
        if ($mode==='wrong mapped digit') gridAssert($pending['table']['rows'][4][2]==='8','bad mapping fixture');
        $file=StemStudioUsage::filename();
        $checkpoint=static function($stage,$draft) use (&$stages,$held) {
            $stages[]=$stage;
            $q=$draft['questions'][0];
            gridAssert(empty($q['approved']) && empty($q['verified']) && empty($q['answerSeal']),'premature approval');
            if ($held) gridAssert(!isset($q['sourceCheck']) &&
                str_contains($q['sourceWarning']??'','Compare every heading'),'checkpoint lost source hold');
        };
        $draft=stemStudioConvertDocument(['type'=>'document','bytes'=>$bytes,'checkpoint'=>$checkpoint],'Practice',$file);
        $receipt=stemStudioImportCost($dir.'/'.$file);
        $expected=$local?['questions','problems','pairs']:['page','cards','questions','problems','pairs'];
        gridAssert($calls===$expected && !$receipt['issues'] && $receipt['route']===($local?'response-table':'inventory') &&
            $receipt['success'] && $receipt['attempts']===count($expected) && $receipt['nano']===1000*count($expected) &&
            $receipt['stages']['source']===($local?0:2000) && $receipt['stages']['answers']===1000 &&
            $receipt['stages']['verification']===2000,'dispatch order or duplicate usage');
        gridAssert($stages[0]==='answers' && end($stages)==='verification','missing checkpoint');
        foreach (range(0,2) as $pass) {
            $q=$draft['questions'][0];
            gridAssert(count($draft['questions'])===1 && $q['type']==='table' && $q['points']===5 &&
                $q['table']['rows'][4][2]==='0' && empty($q['approved']) && !empty($q['verified'])===!$held,
                'wrong final shape, given or status');
            foreach (GRID_POS as $i=>[$r,$c]) gridAssert($q['table']['rows'][$r][$c-1]['answer']===GRID_ANSWERS[$i],'lost addressed answer');
            if ($held) {
                gridAssert(!isset($q['sourceCheck']) && !isset($q['answerSeal']) && empty($q['answerVerified']) &&
                    substr_count($q['sourceWarning']??'','Compare every heading')===1 &&
                    substr_count($draft['reviewNotes']??'','Compare every heading')===1,'source hold lost or repeated');
                try {
                    stemStudioCompileQuestion($q,true);
                    gridAssert(false,'assigned disputed table');
                } catch (InvalidArgumentException $e) {
                    gridAssert(str_contains($e->getMessage(),'approve'),'unrelated compile failure');
                }
            } else {
                gridAssert($q['sourceCheck']['pageHash']===$imageDigest && $q['answerCheck']==='fields' &&
                    hash_equals(stemStudioAnswerSeal($q),$q['answerSeal']),'lost source or answer evidence');
            }
            $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode($draft),true)));
        }
        $native=stemStudioCompileQuestion(['approved'=>true]+$q,true);
        gridAssert(stemStudioCheckScoring($DBH,$q,$native)===5,'teacher-confirmed answers failed native scoring');
    }
    gridAssert($digests['corroborated']===$digests['wrong mapped digit'],'image changed when only the text mapping changed');
});
echo "$checks visual table agreement and teacher recovery checks passed\n";
