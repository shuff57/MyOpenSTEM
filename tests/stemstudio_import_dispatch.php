<?php
// Synthetic PDF and image imports with Poppler and the real conversion path.
// The provider is a local double. As with stemstudio_document_pipeline.php,
// use a disposable assessment/qimages directory for the audited crop.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetdrawing.php';
$standalone=[];
stemStudioUpgradeCrops($standalone,[],'');
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

class StemStudioConflict extends RuntimeException {}
class StemStudioModelRetry extends RuntimeException {
    public function __construct(public bool $throttled=true) { parent::__construct('Synthetic provider error'); }
}
function dispatchCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
}
function stemStudioText($value,$max,$required=false) {return $value;}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {
    global $mode;
    if ($mode==='arithmetic') return ['document'=>['hint'=>['provider'=>'claude','model'=>'claude-haiku-5-5']]];
    if (in_array($mode,['conflict','storage','throttle','crop-stop','inventory-size','structured-size'],true))
        return ['document'=>array_fill_keys(['draft','hint'],['provider'=>'mock','model'=>'local'])];
    return ['document'=>StemStudioWorksheetModels::models()];
}
function stemStudioModel($instruction,$input,$task,$schema,$images=null): array {
    global $mode,$calls,$budget,$inFlight,$peak;
    $kind=array_key_first($input);
    if (isset($schema['properties']['rows'])) $kind='template';
    if (isset($input['auditNotes'])) $kind='structured';
    $calls[]=$kind;
    if ($mode==='parallel') {
        // Use the rolling scheduler's actual fiber suspension point with
        // local-file transport, without registering an HTTP handler.
        $peak=max($peak,++$inFlight);
        $handle=curl_init('file://'.__FILE__);
        curl_setopt($handle,CURLOPT_RETURNTRANSFER,true);
        dispatchCheck(StemStudioParallel::send($handle)===file_get_contents(__FILE__),'Local scheduler response mismatch');
        $inFlight--;
    }
    if ($mode==='crop-stop' && !$input) throw new StemStudioModelRetry();
    if ($task==='review') StemStudioWorksheetModels::takeReview();
    $credit=['total'=>'','parts'=>[]];
    if ($mode==='inventory-size' && $kind==='page') return ['results'=>[[
        'index'=>0,'label'=>'1','owner'=>0,'directions'=>'','settings'=>'','kind'=>'none','box'=>[],
        'credit'=>$credit,'prompt'=>'Calculate each.','parts'=>['a. 8 + 4 = ___','b. 12 - 4 = ___'],
        'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])
    ]]];
    if ($mode==='inventory-size' && $kind==='cards') return ['results'=>[[
        'index'=>0,'matches'=>true,'clean'=>true,'supported'=>true,'responseCount'=>2,
        'credit'=>$credit,'evidence'=>'Both printed questions and answer spaces are represented.'
    ]]];
    if ($kind==='page') return ['results'=>[]];
    if ($kind==='structured') return ['results'=>[['index'=>0,'prompt'=>'Find the orbital speed.','label'=>'1',
        'credit'=>$credit,'box'=>[10,25,700,100]]]];
    if ($kind==='template') {
        dispatchCheck(count($calls)<=2,'A second template reader started after a throttle');
        throw new StemStudioModelRetry($mode!=='ordinary');
    }
    if ($kind==='questions' && $task==='review') {
        dispatchCheck(count($images)===3,'Expected the original and one labeled crop');
        return ['results'=>[['index'=>0,'clean'=>true,'matches'=>true,'supported'=>true,
            'evidence'=>'All reported givens are visible on the worksheet.','credit'=>$credit]]];
    }
    if ($kind==='questions') {
        if ($mode==='writer-stop' && count($calls)===2) throw new StemStudioModelRetry();
        return ['keys'=>array_map(fn($q)=>['index'=>$q['index'],'type'=>'essay','answer'=>'Argon.'],$input['questions'])];
    }
    if ($kind==='problems') {
        dispatchCheck(!str_contains(json_encode($input),'Argon.'),'Proposed key exposed to blind solver');
        if ($mode==='checker-stop') throw new StemStudioModelRetry();
        return ['results'=>[]];
    }
    if ($kind==='cells') {
        if ($mode==='variants-stop') throw new StemStudioModelRetry();
        if ($mode==='deadline') $budget->deadline=microtime(true)+10;
        dispatchCheck(count($input['cells'])<=40,'Unbounded synonym proposal');
        return ['results'=>array_map(fn($c)=>['index'=>$c['index'],'variants'=>['dictyosome','Golgi body']],$input['cells'])];
    }
    if ($kind==='pairs') {
        if ($mode==='confirm-stop') throw new StemStudioModelRetry();
        dispatchCheck(count($input['pairs'])<=60,'Unbounded synonym comparison');
        return ['results'=>array_map(fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$input['pairs'])];
    }
    throw new LogicException('Unexpected model request');
}
function dispatchPdf(string $text): string {
    $stream="BT /F1 14 Tf 40 740 Td (".str_replace("\n",") Tj 0 -25 Td (",$text).") Tj ET\n";
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Count 1 /Kids [4 0 R] >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents 5 0 R >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream'];
    $pdf="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}

$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_gateway'=>true,
    'stem_ai_url'=>'disabled://local','filesigsecret'=>[random_bytes(32)]];
StemStudioWorksheetModels::$active=true;
$outer=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
foreach (['conflict'=>StemStudioConflict::class,'storage'=>PDOException::class,'throttle'=>StemStudioModelRetry::class] as $mode=>$exception) {
    StemStudioWorksheetModels::$reviewsLeft=2;
    $calls=[];
    $checkpoint=static function($stage,$draft) use (&$calls,$mode) {
        $calls[]='checkpoint';
        dispatchCheck($stage==='answers' && isset($draft['questions'][0]['diagram']['id']),'Missing audited crop');
        if ($mode==='conflict') throw new StemStudioConflict('Replaced');
        throw new PDOException('Storage error');
    };
    $text=$mode==='throttle'?'1. Find the area of right triangles.':'1. Find the orbital speed.';
    try {
        stemStudioConvertDocument(['type'=>'document','bytes'=>dispatchPdf($text),'checkpoint'=>$checkpoint],'Synthetic');
        throw new LogicException('The conversion ignored a hard stop');
    } catch (RuntimeException $error) {
        dispatchCheck($error::class===$exception,'The original conversion error was hidden');
        dispatchCheck($calls===($mode==='throttle'?['page','template']:['page','structured','questions','checkpoint']),
            'A fallback ran after a checkpoint or throttle');
    }
    dispatchCheck(StemStudioWorksheetModels::$importBudget===$outer && !$outer->stopped,'Failure leaked its import allowance');
}
foreach (['structured-size','inventory-size'] as $mode) {
    $calls=[];
    $source=['type'=>'document','bytes'=>dispatchPdf('1. Find the orbital speed.')];
    if ($mode==='inventory-size') {
        ob_start();
        imagepng(imagecreatetruecolor(20,20));
        $source=['type'=>'image','bytes'=>ob_get_clean()];
    }
    $source['checkpoint']=static function ($stage,$draft) use (&$calls) {
        $calls[]='checkpoint';
        $draft['reviewNotes']=str_repeat('x',2500001);
        $revision=1;
        $job=['state'=>'running','started'=>time()];
        stemStudioSaveImportCheckpoint(new PDO('sqlite::memory:'),1,1,$revision,$job,stemStudioCheckpoint($job,$stage,$draft));
    };
    try {
        stemStudioConvertDocument($source,'Synthetic');
        throw new LogicException('The conversion continued after an oversized checkpoint');
    } catch (StemStudioConflict $e) {
        dispatchCheck(str_contains($e->getMessage(),'fewer pages') && str_contains($e->getMessage(),'latest import'),
            'An oversized checkpoint did not offer recovery guidance');
        dispatchCheck($calls===($mode==='inventory-size'?['page','cards','checkpoint']:['page','structured','questions','checkpoint']),
            'The oversized draft triggered extra model work or another conversion');
    }
}
$mode='crop-stop';
$calls=$crops=[];
$result=stemStudioConvertDocument(['type'=>'document','bytes'=>dispatchPdf('1. Find the orbital speed.'),
    'checkpoint'=>static function ($stage,$draft) use (&$crops) {
        $crops[]=$draft['questions'][0]['diagram']['id'];
    }],'Synthetic');
$q=$result['questions'][0];
dispatchCheck($calls===['page','structured','questions',null] && $crops && count(array_unique($crops))===1 &&
    $q['diagram']['id']===$crops[0] && !isset($q['diagram']['source']) && empty($q['verified']) &&
    empty($q['approved']) && stemStudioNeedsReference($q),'Redraw throttle lost the audited crop or started more work');
dispatchCheck(StemStudioWorksheetModels::$importBudget===$outer && !$outer->stopped,'A completed import leaked its throttle');
StemStudioWorksheetModels::$importBudget=null;

stemStudioWorkspace(static function ($dir) {
    global $mode,$calls;
    $pdf="$dir/page.pdf";
    $png="$dir/page.png";
    imagepng(imagecreatetruecolor(20,20),$png);
    $mode='arithmetic';
    $calls=[];
    file_put_contents($pdf,dispatchPdf("Calculate.\n1. 8 + 4\n2. 7 - 5"));
    try {
        stemStudioTryTextPage($pdf,$png,1,'Synthetic',['provider'=>'claude','model'=>'claude-sonnet-5-5']);
        throw new LogicException('Arithmetic transcription swallowed a throttle');
    } catch (StemStudioModelRetry $e) {
        dispatchCheck($e->throttled && $calls===['template'],'Unexpected arithmetic retry');
    }
    $mode='ordinary';
    $calls=[];
    dispatchCheck(stemStudioTemplatePage('1. Find the area of right triangles.',$png,1,'Synthetic')===null &&
        $calls===['template'],'A recoverable template miss should still allow fallback');
});

$table=['type'=>'table','worksheetImport'=>true,'sourcePage'=>1,'prompt'=>'Name the organelle.','points'=>1,'title'=>'Page 1',
    'table'=>['rows'=>[['Function','Name'],['Packages proteins',['answer'=>'Golgi apparatus']]]]];
stemStudioRecordCheck($table,'blind');
$pending=['sourcePage'=>1,'worksheetImport'=>true,'type'=>'essay','prompt'=>'Name a chemical element.','title'=>'Page 1'];
ob_start();
imagepng(imagecreatetruecolor(20,20));
$image=ob_get_clean();
foreach (['writer-stop','checker-stop','retry'] as $mode) {
    $calls=[];
    $count=$mode==='writer-stop'?2:1;
    $draft=['title'=>'Retry','questions'=>[$table,...array_fill(0,$count,$pending)],
        'reviewNotes'=>sprintf('%d responses need a manual key or rubric.',$count)];
    $plan=stemStudioImportRetryPlan(['state'=>'ready','fingerprint'=>'abc','draft'=>$draft],'abc');
    dispatchCheck($plan===range(1,$count),'The retry did not target the missing essay');
    $result=stemStudioConvertDocument(['type'=>'image','bytes'=>$image,'retryIndices'=>$plan,'retryDraft'=>$draft],'Retry');
    dispatchCheck($result['questions'][0]===$table && ($result['questions'][1]['referenceKey']??null)==='Argon.',
        'An existing signed table changed or the successful answer was lost');
    dispatchCheck(!array_intersect($calls,['cells','pairs']),'Retry sent a table for new variants');
    if ($mode==='writer-stop') dispatchCheck($calls===['questions','questions'],'Verification ran after writer throttle');
    if ($mode==='checker-stop') dispatchCheck($calls===['questions','problems'],'Checker continued after throttle');
    if ($mode==='retry') dispatchCheck(count($calls)>2,'A throttle leaked into the next import');
    dispatchCheck(StemStudioWorksheetModels::$importBudget===null,'Import allowance survived after returning a draft');
}

foreach ([1,2] as $allowance) {
    $mode='parallel';
    $calls=[];
    $inFlight=$peak=0;
    $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
    $budget->writers=$budget->checks=$allowance;
    $draft=['questions'=>array_fill(0,40,$pending),'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    dispatchCheck($calls===[...array_fill(0,$allowance,'questions'),...array_fill(0,$allowance,'problems')] &&
        $budget->writers===0 && $budget->checks===0 && $inFlight===0 && $peak===$allowance &&
        count(array_column($draft['questions'],'referenceKey'))===10*$allowance,
        'Parallel workers overspent or lost the shared allowance');
}
foreach (['none','no-writers','no-checks','late','deadline','variants-stop','confirm-stop','normal'] as $mode) {
    $budget=StemStudioWorksheetModels::$importBudget=new StemStudioImportBudget();
    if ($mode!=='none') $budget->deadline=microtime(true)+($mode==='late'?200:420);
    if ($mode==='no-writers') $budget->writers=0;
    if ($mode==='no-checks') $budget->checks=0;
    $draft=['questions'=>array_fill(0,100,$table)];
    $before=$draft;
    $calls=[];
    stemStudioExpandTableAccepts($draft);
    $expected=match($mode) {
        'normal','confirm-stop'=>['cells','pairs'],
        'deadline','variants-stop'=>['cells'],
        default=>[],
    };
    dispatchCheck($calls===$expected,'Optional requests exceeded the remaining budget or deadline');
    if ($mode==='normal') {
        dispatchCheck($budget->writers===11 && $budget->checks===31 &&
            $draft['questions'][0]['table']['rows'][1][1]['accept']===['dictyosome'] &&
            stemStudioVerifiedArithmetic($draft['questions'][0]) && $draft['questions'][99]===$table,
            'Missing confirmation, changed untouched cells, or incorrect call limits');
    } else dispatchCheck($before===$draft,'Unconfirmed alternatives changed a signed answer');
    if (str_ends_with($mode,'-stop')) dispatchCheck($budget->stopped,'A throttle did not stop the allowance');
}
StemStudioWorksheetModels::$importBudget=null;
echo "Import stop conditions, targeted retries and bounded table variants passed\n";
