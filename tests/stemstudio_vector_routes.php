<?php
// Run in an isolated app with writable assessment/qimages and local Poppler.
// Only the model replies are fixtures. The page selection and inventory,
// crop storage, approval, editor data, native player and grader are real.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true,
    'stem_ai_url'=>'http://127.0.0.1:1'];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=3;
$checks=0;
function routeCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {
    routeCheck(is_string($text) && mb_strlen($text)<=$limit && (!$required || trim($text)!==''),'Invalid text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}

// Page 1 is intentionally outside the selected range. Page 3 has an
// invisible word. Its ordinary question and bitmap must still be usable.
function routeDocument(): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [4 0 R 6 0 R 8 0 R] /Count 3 >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    foreach ([1,2,3] as $page) {
        $body="BT /F1 12 Tf 72 360 Td (Count the straight sides. _____ ) Tj ET\n".
            "0 G 2 w 110 130 m 280 130 l S\n110 130 m 110 240 l S\n".
            ($page===3 ? "280 130 m 280 240 l S\n280 240 m 110 240 l S\n" : "110 240 m 280 130 l S\n").
            "0 g BT /F1 12 Tf 120 255 Td (Figure $page) Tj ET\n".
            ($page===3 ? "1 g BT /F1 12 Tf 340 240 Td (HIDDEN) Tj ET\n" : '');
        $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents '.(3+2*$page).
            ' 0 R /Resources << /Font << /F1 3 0 R >> >> >>';
        $objects[]="<< /Length ".strlen($body)." >>\nstream\n".$body."endstream";
    }
    $pdf="%PDF-1.4\n";
    $xref="xref\n0 10\n0000000000 65535 f \n";
    foreach ($objects as $index=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($index+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 10 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}

function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $calls,$disagree;
    $op=array_key_first($input);
    $calls[]=$op;
    routeCheck(!preg_match('/pdfObjects|pdfDrawing|HIDDEN|originalCrop|answerSeal|pageHash|#000000/',json_encode($input)),
        'Private drawing information leaked to a model');
    routeCheck((bool)$images,'Expected the student picture');
    $credit=['total'=>'','parts'=>[]];
    if ($op==='page') return ['results'=>[['index'=>0,'label'=>'1','kind'=>'schematic','settings'=>'','parts'=>[],
        'owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]],'directions'=>'',
        'prompt'=>'How many straight sides does the shape have? ___','box'=>[100,200,900,800],'credit'=>$credit]]];
    if ($op==='cards') return ['results'=>[['index'=>0,'supported'=>true,'matches'=>true,'clean'=>true,
        'responseCount'=>1,'credit'=>$credit,'evidence'=>'One complete shape and one numeric answer space.']]];
    routeCheck(in_array($op,['questions','problems','pairs'],true),'Unexpected request');
    $rows=[];
    foreach ($input[$op] as $q) {
        $i=$q['index'];
        $answer=(string)(3+$i);
        if ($op==='questions') $rows[]=['index'=>$i,'type'=>'number','answer'=>$answer];
        else {
            if ($op==='problems') {
                routeCheck(!isset($q['referenceKey']) && !str_contains(json_encode($q),'proposed'),'Answer leaked to solver');
                $result=['solution'=>$disagree?'9':$answer];
            } else {
                routeCheck($q['requestedFields'][0]['independent']===$answer,'Mismatched solution offered for approval');
                $result=['verdict'=>'agree','check'=>'Counted each side once and checked the figure.'];
            }
            $rows[]=['index'=>$i,'fields'=>[['field'=>1]+$result]];
        }
    }
    return [$op==='questions'?'keys':'results'=>$rows];
}

foreach ([[2,false],[3,false],[2,true]] as [$last,$disagree]) {
    $calls=$snapshots=[];
    $draft=stemStudioRunConversion(['type'=>'document','bytes'=>routeDocument(),'firstPage'=>2,'lastPage'=>$last,
        'checkpoint'=>static function ($stage,$draft) use (&$snapshots) {
            $snapshots[$stage]=$draft;
        }],'Polygons',['provider'=>'local','model'=>'fixture']);
    $draft=stemStudioFinishTables($draft);
    $expected=['page','cards'];
    if ($last===3) array_push($expected,'page','cards');
    array_push($expected,'questions','problems');
    if (!$disagree) $expected[]='pairs';
    routeCheck($calls===$expected,'Unexpected model traffic: '.implode(',',$calls));
    routeCheck(count($draft['questions'])===$last-1,'Incorrect page range');
    foreach ($draft['questions'] as $i=>$question) {
        $stored=json_decode(json_encode($question,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
        $image=$stored['diagram'];
        routeCheck($stored['sourcePage']===$i+2 && $stored['type']==='number' && $stored['number']===(string)(3+$i),
            'Source placement or answer lost');
        routeCheck(!str_contains(json_encode($stored),'HIDDEN'),'Hidden label entered the draft');
        routeCheck(!isset($image['pdfDrawing']) && !isset($image['originalCrop']),'Replaced the student raster');
        routeCheck($snapshots['verification']['questions'][$i]['diagram']===$image ||
            json_encode($snapshots['verification']['questions'][$i]['diagram'])===json_encode($image),'Changed the checked drawing');
        if (!$i) {
            routeCheck(array_column($image['pdfObjects']['labels']??[],'text')===['Figure','2'],'Missing editable labels');
            $edited=$stored;
            $edited['diagram']['pdfObjects']['labels'][0]['text']='Other';
            routeCheck(stemStudioVerification($edited)===null,'Changed drawing retained server approval');
        } else routeCheck(!isset($image['pdfObjects']),'Invisible text supplied editor data');
        routeCheck((bool)stemStudioVerification($stored)===!$disagree,'Incorrect verification after JSON round trip');
        if ($disagree) continue;
        $compiled=stemStudioCompileQuestion($stored,true);
        $student=stemStudioRender($DBH,$compiled,7,true,false);
        routeCheck(str_contains($student['html'],$image['id']) && !preg_match('/pdfObjects|pdfDrawing|HIDDEN|#000000/',
            json_encode($student)),'Student received private data or lost the source image');
        foreach ([$stored['number'],'','9'] as $attempt) {
            $_POST=['qn0'=>$attempt];
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            $_POST=[];
            routeCheck(empty($score['errors']) && (float)$score['raw'][0]===($attempt===$stored['number']?1.:0.),'Incorrect score');
        }
    }
}
echo "$checks checks passed for single and multipage PDF routes, approval, privacy and native grading\n";
