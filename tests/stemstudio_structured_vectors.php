<?php
// Run on an isolated app with Poppler and writable assessment/qimages.
// Single-page structured fallback after the inventory has declined.
// The PDF, crop, conversion checkpoints, compiler and scorer are real.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true,
    'stem_ai_url'=>'http://127.0.0.1:1'];
StemStudioWorksheetModels::$active=true;
$checks=0;
function structuredVectorCheck(bool $ok,string $why): void {
    global $checks,$case;
    if (!$ok) throw new LogicException("$case: $why");
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {
    structuredVectorCheck(is_string($text) && mb_strlen($text)<=$limit && (!$required || trim($text)!==''),'Invalid text');
    return trim($text);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}

// The model declines the inventory and its optional schematic trace. The
// independent source audit is required even when the PDF is simple.
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $calls,$box,$prompt,$key,$case,$correction,$hold;
    $op=array_key_first($input);
    $credit=['total'=>'3','parts'=>[]];
    structuredVectorCheck(!preg_match('/pdfObjects|pdfDrawing|HIDDEN|originalCrop|answerSeal|pageHash|#000000/',json_encode($input)),
        'Private drawing information leaked to a model');
    if ($op==='page') {
        if (!isset($input['auditNotes'])) {
            $calls[]='inventory';
            return ['results'=>[]];
        }
        $calls[]='rows';
        $correction=(bool)$input['auditNotes'];
        $crop=$case==='corrected' && !$correction ? [300,200,500,800] : $box;
        return ['results'=>[['index'=>0,'label'=>'1','prompt'=>$prompt,'box'=>$crop,'credit'=>$credit]]];
    }
    if ($op==='questions' && $role==='review') {
        $calls[]='audit';
        structuredVectorCheck(count($images)===3 && isset($input['questions'][0]['box']),'Missing original or crop');
        $ok=$case!=='corrected' || $correction;
        $scope=[];
        if ($case==='angle') {
            structuredVectorCheck(isset($schema['properties']['results']['items']['properties']['angleSource']),
                'An isolated angle needs source evidence');
            $scope=['angleSource'=>['label'=>'1','scope'=>'item','basis'=>'triangle','direction'=>'']];
        }
        return ['results'=>[['index'=>0,'supported'=>true,'matches'=>$ok,'clean'=>true,'credit'=>$credit,
            'evidence'=>$ok?'The figure and the printed request both agree.':'The selected figure is missing the left label.']+$scope]];
    }
    if (!$input && $role==='hint') {
        $calls[]='trace';
        return ['results'=>[]];
    }
    $calls[]=$op;
    structuredVectorCheck((bool)$images,'Expected the student picture');
    return match($op) {
        'questions'=>['keys'=>[['index'=>0,'type'=>'number','answer'=>$key]]],
        'problems'=>['results'=>[['index'=>0,'solution'=>$case==='bad-key'?'5':($hold?'':$key)]]],
        'pairs'=>['results'=>[['index'=>0,'verdict'=>'agree','check'=>'The supplied result matches the plotted values.']]],
        default=>throw new LogicException('Unexpected request')
    };
}

function structuredVectorPdf(string $graphic,string $question): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [4 0 R 6 0 R] /Count 2 >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
    foreach (["BT /F1 12 Tf 72 230 Td (HIDDEN) Tj ET\n",
        "BT /F1 12 Tf 55 375 Td (Worked example: 6 N + 2 N = 8 N in the same direction.) Tj ET\n".
        "BT /F1 11 Tf 55 349 Td (1. $question) Tj ET\n".$graphic] as $i=>$body) {
        $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents '.(5+2*$i).
            ' 0 R /Resources << /Font << /F1 3 0 R >> >> >>';
        $objects[]='<< /Length '.strlen($body)." >>\nstream\n".$body."endstream";
    }
    $pdf="%PDF-1.4\n";
    $xref="xref\n0 8\n0000000000 65535 f \n";
    foreach ($objects as $index=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($index+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 8 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}

$label=static fn($x,$y,$t)=>"0 g BT /F1 12 Tf $x $y Td ($t) Tj ET\n";
$force="0 G 1.5 w 180 145 m 340 145 l S 330 152 m 340 145 l 330 138 l S\n".
    "180 145 m 180 265 l S 173 255 m 180 265 l 187 255 l S\n".$label(240,124,'4 N').$label(135,205,'3 N');
$forcePrompt='The force vectors are perpendicular. Find the resultant magnitude in N. ___';
$graph="0 G 1.2 w 90 290 m 90 125 l 407 125 l S\n".
    "0 0.3 0.9 RG 2 w 90 125 m 245 262 l 400 262 l S\n".
    $label(185,92,'Time in s').$label(65,288,'Distance').$label(72,115,'0').$label(239,105,'4').$label(396,105,'8');
$graphPrompt='How many seconds pass before the plotted distance becomes constant? ___';
$tri="0 G 1.2 w 110 125 m 110 275 l 370 125 l h S\n110 138 m 123 138 l 123 125 l S\n".
    $label(90,280,'A').$label(90,108,'B').$label(378,108,'C').$label(285,136,'30°');
$tri=str_replace('°',chr(176),$tri);
$triPrompt='Find angle A in degrees. ___';
$forceExpected=['3','N','4','N'];
foreach ([
    'force'=>[$force,$forcePrompt,'5',$forceExpected],
    'bad-key'=>[$force,$forcePrompt,'9',$forceExpected],
    'plot'=>[$graph,$graphPrompt,'4',['Distance','0','4','Time','in','s','8']],
    'angle'=>[$tri,$triPrompt,'60',['A','30°','B','C']],
    'no-solution'=>[$force,$forcePrompt,'5',$forceExpected],
    'corrected'=>[$force,$forcePrompt,'5',$forceExpected],
    'cropped'=>[$force,$forcePrompt,'5',[]],
    'unpainted'=>[$force.'1 g '.substr($label(215,220,'HIDDEN'),4),$forcePrompt,'5',[]],
    'occluded'=>[$force."1 g 130 197 47 24 re f\n",$forcePrompt,'5',[]],
    'hidden'=>[$force.str_replace('Tf','Tf 3 Tr',$label(215,220,'HIDDEN')),$forcePrompt,'5',[]]
] as $case=>[$graphic,$prompt,$key,$expected]) {
    $calls=$snapshots=[];
    $hold=in_array($case,['cropped','occluded','no-solution','bad-key'],true);
    $box=$case==='cropped'?[300,200,500,800]:[100,200,900,800];
    StemStudioWorksheetModels::$reviewsLeft=4;
    $draft=stemStudioRunConversion(['type'=>'document','bytes'=>structuredVectorPdf($graphic,$prompt),'firstPage'=>2,'lastPage'=>2,
        'checkpoint'=>static function ($stage,$draft) use (&$snapshots) {
            $snapshots[$stage][]=$draft;
        }],'Practice',['provider'=>'local','model'=>'fixture']);
    $stored=json_decode(json_encode(stemStudioFinishTables($draft),JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR)['questions'][0];
    $image=$stored['diagram'];
    $original=$snapshots['answers'][0]['questions'][0];
    if ($case==='force') $first=$original;
    $preKey=$snapshots['answers'][1]['questions'][0];
    unset($preKey['diagram']['pdfObjects']);
    structuredVectorCheck($preKey===$original,'A proposal changed the audited item before solving');
    structuredVectorCheck($stored['sourcePage']===2 && $stored['type']==='number' && $stored['number']===$key &&
        $stored['points']===3 && !isset($stored['responseLayout']),'Page, response or credit changed');
    structuredVectorCheck(!isset($original['diagram']['pdfObjects']) && !isset($image['pdfDrawing']) &&
        !isset($image['originalCrop']) && $original['diagram']===array_diff_key($image,['pdfObjects'=>true]),
        'The source image or the earlier checkpoint changed');
    structuredVectorCheck(!str_contains(json_encode($stored),'HIDDEN') &&
        array_column($image['pdfObjects']['labels']??[],'text')===$expected && isset($image['pdfObjects'])===(bool)$expected,
        'Missing drawing or concealed ink in proposal');
    structuredVectorCheck($calls[0]==='inventory' && $calls[1]==='rows' && $calls[2]==='audit' &&
        count(array_keys($calls,'audit',true))===($case==='corrected'?2:1) &&
        count(array_keys($calls,'trace',true))===($graphic===$graph || $graphic===$tri?0:1),'Unexpected model requests');
    structuredVectorCheck((bool)stemStudioVerification($stored)===!$hold &&
        empty($snapshots['verification'][0]['questions'][0]['answerVerified']),'Drawing affected verification');
    if ($case==='bad-key') structuredVectorCheck(count(array_keys($calls,'problems',true))===1 &&
        !in_array('pairs',$calls,true) && empty($stored['answerSeal']) && empty($stored['approved']) &&
        str_contains($stored['sourceWarning']??'',stemStudioScalarNotice()),
        'A conflicting key went on to comparison, a second reader or automatic approval');
    if ($hold) continue;
    if ($case==='angle') {
        structuredVectorCheck(stemStudioPdfAngleTriangle($stored)===60.0 && stemStudioSourceReady($stored),
            'No independent check of the square, vertex labels and acute angle');
        $wrong=['number'=>'30']+$stored;
        $wrong['answerSeal']=stemStudioAnswerSeal($wrong);
        structuredVectorCheck(!stemStudioVerification($wrong),'A signed answer contradicted the printed angle');
        $unmarked=$stored;
        array_pop($unmarked['diagram']['pdfObjects']['paths']);
        $unmarked['answerSeal']=stemStudioAnswerSeal($unmarked);
        structuredVectorCheck(!stemStudioVerification($unmarked) && !stemStudioSourceReady($unmarked),
            'Triangle claim without the actual square was accepted');
    }
    if ($expected) {
        $changed=$stored;
        $changed['diagram']['pdfObjects']['labels'][0]['text']='Changed';
        structuredVectorCheck(stemStudioVerification($changed)===null,'Changed object retained approval');
    }
    $compiled=stemStudioCompileQuestion($stored,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    structuredVectorCheck(str_contains($student['html'],$image['id']) &&
        !preg_match('/pdfObjects|pdfDrawing|HIDDEN|cropCheck/',json_encode($student)),'Student lost image or received private data');
    foreach ([$key,'','9'] as $attempt) {
        $_POST=['qn0'=>$attempt];
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        structuredVectorCheck(empty($score['errors']) && (float)$score['raw'][0]===($attempt===$key?1.:0.),'Incorrect native score');
    }
}

$case='ownership';
stemStudioWorkspace(static function($dir) use ($first,$force,$forcePrompt,$label) {
    $pdf="$dir/fixture.pdf";
    $scan="$dir/page.png";
    $makeScan=static function($graphic) use ($pdf,$scan,$forcePrompt) {
        file_put_contents($pdf,structuredVectorPdf($graphic,$forcePrompt));
        file_put_contents($scan,stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','2','-l','2','-scale-to','1800','-png','-singlefile',$pdf],13000000));
    };
    $makeScan($force);
    global $prompt,$box;
    $box=[100,200,900,800];
    $original=['questions'=>[$first]];
    $link=['question'=>$first,'box'=>$box];
    $prepare=static function($draft,$links) use ($pdf,$scan) {
        stemStudioPreparePdfDrawings($draft,$pdf,[2=>$scan],$links);
        return $draft;
    };
    structuredVectorCheck(isset($prepare($original,[$link])['questions'][0]['diagram']['pdfObjects']),'Valid source not linked');
    foreach ([null,[],[null],[['box'=>$box]],[['question'=>$first]],[1=>$link],
        [array_replace($link,['question'=>array_replace($first,['title'=>'Other question'])])]] as $links)
        structuredVectorCheck($prepare($original,$links)===$original,'Missing or stale source used');
    foreach ([[],[100,200,900],['100',200,900,800],[900,200,100,800],[100,200,901,800],[100,200,900,1001]] as $bad)
        structuredVectorCheck($prepare($original,[['box'=>$bad]+$link])===$original,'Malformed or shifted box used');
    foreach ([['sourcePage'=>1],['approved'=>true],['verified'=>true],['sourceDetached'=>true],
        ['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('0',64)]],['answerCheck'=>[]],
        ['responseLayout'=>null],['responseLayout'=>['figureBox'=>$box]],['diagram'=>['id'=>'studio-'.str_repeat('1',64),'alt'=>'Other']],
        ['diagram'=>$first['diagram']+['source'=>'circle','params'=>[]]]] as $edit) {
        $q=$edit+$first;
        $draft=['questions'=>[$q]];
        structuredVectorCheck($prepare($draft,[['question'=>$q]+$link])===$draft,'Invalid source, layout or protected item changed');
    }
    // No attachment was supplied by a legacy caller.
    $prompt=$forcePrompt;
    $legacy=stemStudioStructuredPage('Force vectors',$scan,2,'Practice');
    structuredVectorCheck($legacy['questions'][0]===$first,'Legacy caller changed');
    $box=[100,200,900];
    structuredVectorCheck(stemStudioStructuredPage('Force vectors',$scan,2,'Practice',[],null,$pdf)===null,
        'Incomplete box accepted');
    file_put_contents($pdf,'Invalid PDF');
    structuredVectorCheck($prepare($original,[$link])===$original,'Failed preparation changed the image');
    $box=[100,200,900,800];
    structuredVectorCheck(stemStudioStructuredPage('Force vectors',$scan,2,'Practice',[],null,$pdf)===$legacy,
        'Failed drawing extraction discarded the audited page');

    // These regions have the same visible pixels. Only the second one
    // has invisible letters. They must be checked at their own positions.
    $line="0 G 1.2 w 150 125 m 250 125 l S\n".$label(175,150,'P');
    $makeScan("q 1 0 0 1 -75 0 cm\n".$line."Q\nq 1 0 0 1 175 0 cm\n".$line.
        str_replace('Tf','Tf 3 Tr',$label(215,220,'HIDDEN'))."Q\n");
    $page=imagecreatefrompng($scan);
    $draft=['questions'=>[]];
    $links=[];
    foreach ([[50,200,450,800],[550,200,950,800]] as $i=>$rect) {
        $q=$first;
        $q['title']='Question '.($i+1);
        $q['sourceCheck']['pageHash']=hash_file('sha256',$scan);
        $q['diagram']['id']=stemStudioSaveImage(stemStudioTaskCrop($page,$rect));
        $draft['questions'][]=$q;
        $links[]=['question'=>$q,'box'=>$rect];
    }
    $rows=$prepare($draft,$links)['questions'];
    structuredVectorCheck($rows[0]['diagram']['id']===$rows[1]['diagram']['id'],'Expected identical raster crops');
    structuredVectorCheck(isset($rows[0]['diagram']['pdfObjects']) && $rows[1]===$draft['questions'][1],
        'Same pixels incorrectly shared the drawing');
    structuredVectorCheck($prepare($draft,array_reverse($links))===$draft,'Crossed source bindings accepted');
});
echo "$checks checks passed for structured PDF proposals, ownership, review and native grading\n";
