<?php
// Offline import contract. Real Poppler, renderer, usage file, checkpoint
// handling and question engine. Only the model gateway is a test double.
// Use a disposable question image directory as for the other rendering tests.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checks=0;
function pipelineAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    $checks++;
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid fixture text');
    return trim($value);
}
function stemStudioModelReady($task='draft'): bool { return true; }
function stemStudioModelSettings(): array { return ['document'=>StemStudioWorksheetModels::models()]; }

function pipelinePdf(): string {
    $pages=[
        "BT /F1 14 Tf 40 740 Td (1. Calculate each. [4 points]) Tj 0 -25 Td (a. 8 + 4 = ___ [0.75 pts]) Tj 0 -25 Td (b. 12 - 4 = ___ [3.25 pts]) Tj\n".
        "0 -50 Td (2. Name the phase changes.) Tj 0 -25 Td (a. Liquid to gas ___) Tj 0 -25 Td (b. Gas to liquid ___) Tj ET\n",
        "BT /F1 14 Tf 40 740 Td (1. Complete the table. [1 point]) Tj ET\n".
        "40 580 260 120 re 170 580 m 170 700 l 40 660 m 300 660 l 40 620 m 300 620 l S\n".
        "BT /F1 14 Tf 50 675 Td (Number) Tj 130 0 Td (Double) Tj -130 -40 Td (2) Tj 0 -40 Td (5) Tj ET\n"
    ];
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Count 2 /Kids [4 0 R 6 0 R] >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    foreach ($pages as $stream) {
        $contents=count($objects)+2;
        $objects[]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents $contents 0 R >>";
        $objects[]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";
    }
    $pdf="%PDF-1.4\n";
    $size=count($objects)+1;
    $xref="xref\n0 $size\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}

// With --word run inside the disposable, internal-only document network.
// The file contains two synthetic source cards, no answer key or macros.
function pipelineWord(string $dir): string {
    $path=$dir.'/practice.docx';
    $zip=new ZipArchive();
    pipelineAssert($zip->open($path,ZipArchive::CREATE)===true,'Cannot create synthetic Word file');
    $zip->addFromString('[Content_Types].xml',<<<'XML'
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
 <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
 <Default Extension="xml" ContentType="application/xml"/>
 <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>
XML);
    $zip->addFromString('_rels/.rels',<<<'XML'
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
 <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML);
    $body='';
    foreach (pipelinePage(1) as $row) {
        $lines=[$row['label'].'. '.$row['prompt'],...$row['parts']];
        if ($row['index']===0) {
            $lines[0].=' [4 points]';
            $lines[1].=' [0.75 pts]';
            $lines[2].=' [3.25 pts]';
        }
        foreach ($lines as $line)
            $body.='<w:p><w:r><w:t>'.htmlspecialchars($line,ENT_XML1).'</w:t></w:r></w:p>';
    }
    $zip->addFromString('word/document.xml','<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'.
        '<w:body>'.$body.'<w:sectPr/></w:body></w:document>');
    pipelineAssert($zip->close(),'Cannot close synthetic Word file');
    $bytes=stemStudioWordPdf($path);
    file_put_contents($dir.'/proof.pdf',$bytes);
    $text=stemStudioPdfReadText($dir.'/proof.pdf',1,1,10000);
    pipelineAssert(stemStudioPdfPageCount($dir.'/proof.pdf')===1 && str_contains($text,'8 + 4') &&
        str_contains($text,'Gas to liquid') && substr_count($text,'___')===4,'Word conversion lost fields');
    return $bytes;
}

function pipelineScan(string $bytes,string $format): string {
    $page=imagecreatefromstring($bytes);
    ob_start();
    $ok=$format==='jpeg'?imagejpeg($page,null,90):imagewebp($page,null,90);
    $scan=ob_get_clean();
    pipelineAssert($ok && getimagesizefromstring($scan)[2]===($format==='jpeg'?IMAGETYPE_JPEG:IMAGETYPE_WEBP),
        'Unsupported image fixture');
    return $scan;
}

function pipelinePage(int $page): array {
    $row=['index'=>0,'label'=>'1','owner'=>0,'directions'=>'','settings'=>'','kind'=>'none','box'=>[],
        'credit'=>['total'=>'','parts'=>[]]];
    if ($page===2) return [['kind'=>'table','box'=>[60,110,505,275],'parts'=>[],'responses'=>[],'credit'=>['total'=>'1','parts'=>[]],
        'prompt'=>"Complete the table.\nNumber | Double\n2 | [blank]\n5 | [blank]"]+$row];
    return [
        ['prompt'=>'Calculate each.','parts'=>['a. 8 + 4 = ___','b. 12 - 4 = ___'],'credit'=>['total'=>'4','parts'=>['0.75','3.25']],
            'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])]+$row,
        ['index'=>1,'label'=>'2','prompt'=>'Name the phase changes.','parts'=>['a. Liquid to gas ___','b. Gas to liquid ___'],
            'responses'=>array_fill(0,2,['kind'=>'label','box'=>[]])]+$row
    ];
}

function stemStudioModel($instructions,$input,$task,$schema,$images=null): array {
    global $calls,$scans,$disagree,$creditConflict;
    $meter=StemStudioUsage::$active;
    $model=StemStudioWorksheetModels::models()[$task]['model'];
    $meter->end($meter->start($model),200,['model'=>$model,'usage'=>['prompt_tokens'=>10,'completion_tokens'=>3,'cost'=>0]]);
    $op=array_key_first($input);
    $calls[]=$op;
    if ($op==='page') {
        $page=$input['page'];
        $scan=base64_decode($images['source']['data'],true);
        pipelineAssert($task==='hint' && getimagesizefromstring($scan)[2]===IMAGETYPE_PNG,'Expected rasterized page');
        $scans[$page]=$scan;
        return ['results'=>pipelinePage($page)];
    }
    if ($op==='cards') {
        pipelineAssert(in_array($task,['draft','review'],true) && count($images)>=2,'Missing independent source audit');
        pipelineAssert(!array_column($input['cards'],'credit'),'The point comparison was not blind');
        return ['results'=>array_reverse(array_map(fn($card)=>['index'=>$card['index'],'matches'=>true,
            'credit'=>match (true) {
                str_starts_with($card['prompt'],'Calculate')=>['total'=>'4.0','parts'=>$creditConflict?['3.25','.75']:['.75','3.25']],
                str_starts_with($card['prompt'],'Complete')=>['total'=>'1','parts'=>[]],
                default=>['total'=>'','parts'=>[]]
            },
            'supported'=>true,'clean'=>true,'responseCount'=>2,'evidence'=>'Two separate blanks match the original page.'],$input[$op]))];
    }
    // Sentence blanks ask once for other wordings. None is offered here.
    if ($op==='cells') {
        pipelineAssert($task==='hint' && array_column($input['cells'],'answer')===['evaporation','condensation'],
            'Wrong wording request');
        return ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>[]],$input['cells'])];
    }
    pipelineAssert(in_array($op,['questions','problems','pairs'],true),'Unexpected model operation '.$op);
    $writer=$op==='questions';
    $compare=$op==='pairs';
    pipelineAssert($task===($writer?'hint':'draft'),'Wrong model route');
    if (!$compare) pipelineAssert(!preg_match('/evaporation|condensation|proposed|independent|referenceKey|blankanswer/i',
        json_encode($input)),'Private answers leaked to a solver');
    $rows=[];
    foreach ($input[$op] as $request) {
        $row=['index'=>$request['index']];
        $text=$request[$writer?'prompt':'question'];
        $table=str_contains($text,'Double');
        $math=str_contains($text,'Calculate');
        if ($writer && $table) {
            pipelineAssert($request['cellOrder']===[[1,2],[2,2]],'Cell addresses changed');
            $rows[]=$row+['type'=>'table','answer'=>'[[2,2,"10"],[1,2,"4"]]'];
            continue;
        }
        pipelineAssert(!$math || !$writer,'Local calculation was sent to the key writer');
        $answers=$math?['12','8']:($table?['4','10']:['evaporation','condensation']);
        $fields=[];
        foreach (array_reverse($request['requestedFields']) as $field) {
            $id=$field['field'];
            $answer=$answers[$id-1];
            if ($compare) {
                pipelineAssert($field['independent']===$answer && $field['proposed']['answer']===$answer,'Crossed fields');
                $entry=['check'=>'The independent result matches the corresponding blank.',
                    'verdict'=>$disagree && !$math && !$table && $id===2?'disagree':'agree'];
            } else $entry=$writer?['type'=>'label','answer'=>$answer]:['solution'=>$answer];
            $fields[]=['field'=>$id]+$entry;
        }
        $rows[]=$row+['fields'=>$fields]+($writer?['type'=>'multipart','answer'=>'']:[]);
    }
    return [$writer?'keys':'results'=>array_reverse($rows)];
}

stemStudioWorkspace(function ($dir) {
    global $CFG,$DBH,$calls,$scans,$disagree;
    $CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>$dir.'/absent',
        'stem_worksheet_sonnet'=>true,'stem_import_usage_dir'=>$dir];
    $pdf=['type'=>'document','bytes'=>pipelinePdf()];
    $scenarios=['whole','range','image','jpeg','webp','dispute','credit'];
    if (in_array('--word',$GLOBALS['argv'],true)) $scenarios[]='word';
    foreach ($scenarios as $scenario) {
        $calls=$jobs=$pages=[];
        $disagree=$scenario==='dispute';
        $GLOBALS['creditConflict']=$scenario==='credit';
        $attachment=match ($scenario) {
            'range'=>$pdf+['firstPage'=>2],
            'image'=>['type'=>'image','bytes'=>$scans[1]],
            'jpeg','webp'=>['type'=>'image','bytes'=>pipelineScan($scans[1],$scenario)],
            'word'=>['type'=>'document','bytes'=>pipelineWord($dir)],
            'dispute','credit'=>$pdf+['firstPage'=>1,'lastPage'=>1],
            default=>$pdf
        };
        $job=[];
        $attachment['pageProgress']=static function ($range,$partial) use (&$pages,&$job) {
            $pages[]=$job=stemStudioPageCheckpoint($job,$range,$partial);
        };
        $attachment['checkpoint']=static function ($stage,$draft) use (&$jobs,&$job) {
            $jobs[]=$job=stemStudioCheckpoint($job,$stage,$draft);
        };
        $file=StemStudioUsage::filename();
        $draft=stemStudioConvertDocument($attachment,'Sample',$file);
        $meter=stemStudioImportCost("$dir/$file");
        $q=$draft['questions'];
        $expected=match ($scenario) {'whole'=>[1,1,2],'range'=>[2],default=>[1,1]};
        $route=match(true) {
            $scenario==='range'=>'response-table',
            $scenario==='whole' || $attachment['type']==='image'=>'inventory-document',
            default=>'inventory'
        };
        pipelineAssert(array_column($q,'sourcePage')===$expected,'Page selection or order');
        pipelineAssert($meter['success'] && !$meter['issues'] && $meter['route']===$route &&
            $meter['calls']===count($calls) && $meter['questions']===count($expected) &&
            $meter['pages']===count(array_unique($expected)) && $meter['nano']===0,'Incomplete or duplicate usage events');
        if ($scenario==='range') {
            pipelineAssert($calls===['questions','problems','pairs'] && !empty($q[0]['verified']) &&
                ($q[0]['sourceCheck']['pageHash']??'')===hash('sha256',$scans[2]),'Local grid skipped checking or repeated transcription');
        } else {
            pipelineAssert(!array_diff(['page','cards','questions','problems','pairs'],$calls),'Stage missing');
        }
        pipelineAssert(!StemStudioWorksheetModels::$active && !StemStudioUsage::$active,'Leaked request state');
        pipelineAssert($jobs[0]['stage']==='answers' && end($jobs)['stage']==='verification','Missing checkpoint');
        if ($scenario==='whole') {
            pipelineAssert(count($pages)===2 && !isset($pages[0]['draft']) &&
                $pages[0]['partialPages']===['first'=>1,'last'=>2,'through'=>0] &&
                $pages[1]['partialPages']===['first'=>1,'last'=>2,'through'=>1] &&
                array_column($pages[1]['draft']['questions'],'sourcePage')===[1,1] &&
                !isset($jobs[0]['partialPages']),'Partial recovery mixed in another page');
            foreach ($pages[1]['draft']['questions'] as $saved)
                pipelineAssert(!$saved['approved'] && !$saved['verified'] && !$saved['answerVerified'] &&
                    !isset($saved['sourceCheck']) && !empty($saved['sourceWarning']),'Unchecked page approval');
        } else {
            pipelineAssert(!$pages,'Single page emitted a partial selection');
        }
        foreach ($jobs as $job) foreach ($job['draft']['questions'] as $item)
            pipelineAssert(!$item['approved'] && !$item['verified'] && !$item['answerVerified'] &&
                !array_intersect(['answerSeal','sourceCheck','answerCheck','verification'],array_keys($item)) &&
                !empty($item['sourceWarning']),'Unfinished check survived recovery');
        $summary=stemStudioImportSummary($draft);
        pipelineAssert($summary['fields']===2*count($q) && $summary['fields']===$summary['keyed'],'Missing response');
        if ($scenario!=='range') {
            $held=$scenario==='credit';
            pipelineAssert($q[0]['points']===4 && array_column($q[0]['parts'],'points')===($held?[2,2]:[.75,3.25]) &&
                !empty($q[0]['sourcePointsReview'])===$held,'Changed the printed points while solving');
            pipelineAssert(!empty($q[0]['verified'])!==$held && !empty($q[0]['answerVerified']),
                'A disputed credit amount must hold the question without losing its checked arithmetic');
            pipelineAssert(array_column($q[0]['parts'],'number')===['12','8'],'Arithmetic changed');
            pipelineAssert(array_column($q[1]['parts'],'blankanswer')===['evaporation','condensation'],'Label order changed');
            pipelineAssert((bool)$q[1]['verified']===!$disagree,'Single disputed label bypassed review');
        }
        if (in_array(2,$expected,true)) {
            $table=end($q);
            pipelineAssert($table['points']===1 && empty($table['sourcePointsReview']),'A one-point table became one point per cell');
            pipelineAssert($table['type']==='table' && $table['table']['rows'][1][1]['answer']==='4' &&
                $table['table']['rows'][2][1]['answer']==='10','Table addresses reversed');
        }
        foreach ($draft['questions'] as &$item) $item['approved']=true;
        unset($item);
        $roundtrip=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,100,JSON_THROW_ON_ERROR);
        foreach (stemStudioCheckDraft($DBH,$roundtrip,true) as $check)
            pipelineAssert(!isset($check['error']),'Native draft failed after review: '.($check['error']??''));
    }
});
echo "$checks offline document, range, scan, checkpoint, verification and grading checks passed\n";
