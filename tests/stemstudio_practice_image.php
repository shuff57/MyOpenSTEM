<?php
// Script just the inventory and the independent comparison. Feed the same
// raster data and drawing response plan through the native importer as an
// image upload. No text or PDF geometry is available to the converter.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioText($s,$max,$required=false) { return $s; }
function stemStudioModel($prompt,$input,$role,$schema,$images) {
    global $source,$calls;
    $calls[]=$role;
    $credit=['total'=>'','parts'=>[]];
    if (isset($input['page'])) {
        if ($source!==base64_decode($images['source']['data'])) throw new LogicException('Wrong page sent');
        $rows=[];
        foreach (['y = 2x + 1','y = -3/4x - 2'] as $i=>$equation) {
            $rows[]=['index'=>$i+1,'label'=>($i+1).')','owner'=>0,'directions'=>'Graph each linear equation. Label the y-intercept.',
                'prompt'=>$equation,'parts'=>[],'responses'=>[['kind'=>'drawing','box'=>[]]],
                'kind'=>'grid','settings'=>json_encode(['xHalf'=>6,'yHalf'=>6,'numbered'=>true,'numberEvery'=>$i+1]),
                'box'=>[25+500*$i,140,475+500*$i,955],'credit'=>$credit];
        }
        return ['results'=>$rows];
    }
    if ($role==='review') StemStudioWorksheetModels::takeReview();
    if (array_column($input['cards']??[],'index')!==[0,1] || count($images)<4)
        throw new LogicException('Missing visual comparison');
    if (empty($schema['properties']['results']['items']['properties']['lineSource']))
        throw new LogicException('Missing second reading of printed scale and coefficients');
    return ['results'=>array_map(static fn($i)=>['index'=>$i,'clean'=>true,'matches'=>true,'supported'=>true,
        'lineSource'=>['label'=>(string)($i+1),'blankUnit'=>true,'openFrame'=>false,'numberEvery'=>$i+1,'requireIntercept'=>true,
            'xmax'=>6,'ymax'=>6,'m'=>$i?-3:2,'d'=>$i?4:1,'b'=>$i?-2:1],
        'responseCount'=>1,'credit'=>$credit,'evidence'=>'The blank grid and printed equation match the original.'],[0,1])];
}
$CFG['GEN']=['filesigsecret'=>random_bytes(32),'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$im=imagecreatetruecolor(1000,550);
imagefill($im,0,0,0xffffff);
imagestring($im,5,20,8,'Graph each linear equation. Label the y-intercept.',0);
foreach ([0,1] as $i) {
    $x=500*$i+35;
    imagestring($im,5,$x,45,$i?'2) y = -3/4x - 2':'1) y = 2x + 1',0);
    for ($k=0;$k<=12;$k++) {
        $ink=$k===6?0:0xaaaaaa;
        imageline($im,$x+35*$k,90,$x+35*$k,510,$ink);
        imageline($im,$x,90+35*$k,$x+420,90+35*$k,$ink);
        if ($k!==6 && ($k-6)%($i+1)===0) {
            imagestring($im,2,$x+35*$k,302,(string)($k-6),0);
            imagestring($im,2,$x+212,90+35*$k,(string)(6-$k),0);
        }
    }
}
ob_start(); imagepng($im); $source=ob_get_clean();
stemStudioWorkspace(function($dir) {
    global $source,$calls;
    file_put_contents($path="$dir/upload.png",$source);
    $draft=stemStudioInventoryDocument([$path],1,'Test',static function(){});
    if (StemStudioWorksheetModels::$reviewsLeft!==1) throw new LogicException('Review budget');
    if (count($draft['questions']??[])!==2 || $calls!==['hint','review']) throw new LogicException('Skipped page or audit');
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$path]);
    if ($calls!==['hint','review']) throw new LogicException('Redundant answer request for a checked line');
    $draft=stemStudioNormalizeDraft(json_decode(json_encode($draft),true));
    foreach ($draft['questions'] as $i=>$q) {
        $native=stemStudioCompileQuestion($q,true);
        if ($native['isrand']!==1 || !str_contains($native['control'],'figurelinecredit'))
            throw new LogicException('Missing automatic line grading');
        if (empty($q['verified']) || !stemStudioVerifiedArithmetic($q) || stemStudioNeedsReference($q) ||
            ($q['answerCheck']??null)!=='line-points') throw new LogicException('Missed a checked, solvable line');
        if (!str_contains($native['control'],'figurelinesetup($thisq,6,6,'.($i+1).')') ||
            !$q['lineVersions']['requireIntercept']) throw new LogicException('Lost label interval or required intercept');
        $original=$q;
        stemStudioOfferPractice($q);
        if ($original!==$q) throw new LogicException('Reissued proof');
        foreach (['prompt'=>'Graph y = 5x + 4','referenceKey'=>'(0,1) and (1,2)','linePractice'=>false,
            'answerSeal'=>'expired','sourceCheck'=>[]] as $name=>$value)
            if (stemStudioVerifiedArithmetic([$name=>$value]+$q)) throw new LogicException('Kept stale proof');
        $raw=$q;
        foreach (['linePractice','lineVersions','referenceKey','answerCheck','answerSeal','verification'] as $key)
            unset($raw[$key]);
        $raw['verified']=$raw['answerVerified']=false;
        $audit=['label'=>(string)($i+1),'blankUnit'=>true,'openFrame'=>false,'numberEvery'=>$i+1,'requireIntercept'=>true,
            'xmax'=>6,'ymax'=>6,'m'=>$i?-3:2,'d'=>$i?4:1,'b'=>$i?-2:1];
        foreach (['label'=>'9','blankUnit'=>false,'openFrame'=>true,'numberEvery'=>2-$i,'requireIntercept'=>false,'xmax'=>7,'ymax'=>5,'m'=>1,'b'=>3,'d'=>2] as $field=>$bad) {
            $candidate=$raw;
            stemStudioApplyLineAudit($candidate,['kind'=>'grid','parts'=>[],'label'=>($i+1).')'],
                ['matches'=>true,'clean'=>true,'supported'=>true,'responseCount'=>1,
                 'evidence'=>'Independent reading of the original page.','lineSource'=>[$field=>$bad]+$audit]);
            if ($candidate!==$raw) throw new LogicException('Conflicting printed '.$field.' was accepted');
        }
        foreach (['Every 2nd line'=>2,'Every 5th line'=>5,'Every 10th line'=>10,'No numbers'=>0] as $style=>$interval) {
            $sample=$raw;
            $sample['diagram']['params']['xnum']=$sample['diagram']['params']['ynum']=$style;
            $checked=stemStudioAuditedLineFamily($sample);
            if (($checked['numberEvery']??null)!==($interval===2?2:null))
                throw new LogicException('Unanchored or missing tick spacing');
        }
        if (empty($q['linePractice']) || $q['lineVersions']['count']<2 || !isset($q['diagram']['originalCrop']) ||
            !str_ends_with($q['title'],($i+1).')') || !empty($q['approved'])) throw new LogicException('Lost practice or source');
    }
});
StemStudioWorksheetModels::$reviewsLeft=0;
$calls=[];
stemStudioWorkspace(function($dir) {
    global $source,$calls;
    file_put_contents($path="$dir/no-review.png",$source);
    $draft=stemStudioInventoryDocument([$path],1,'Test',static function(){});
    if ($calls!==['hint','draft'] || count($draft['questions']??[])!==2)
        throw new LogicException('Missing independent fallback with no review budget');
});
echo "Numbered image import and independent source comparison passed\n";
