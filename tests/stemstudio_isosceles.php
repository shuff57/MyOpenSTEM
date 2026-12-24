<?php
// Offline synthetic vector worksheet. Run in the Studio image with Poppler,
// verSHion and a disposable assessment/qimages directory.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function isoCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}

function isoPage(): string {
    $content="0 G 1.3 w 380 390 m 520 390 l 450 514 l h S\n".
        "407 457 m 423 447 l S 477 447 m 493 457 l S\n".
        "1 0 0 RG 398 390 m 398 397 394 403 389 406 c S\n".
        "502 390 m 502 397 506 403 511 406 c S\n".
        "0 g BT /F1 11 Tf 405 398 Td (61\\260) Tj ET\n".
        "BT /F1 11 Tf 488 398 Td (x) Tj ET\n";
    require_once __DIR__.'/studio_vector_page.inc.php';
    return studioVectorPage($content);
}

stemStudioWorkspace(function($dir) {
    $file="$dir/test.pdf";
    file_put_contents($file,isoPage());
    $raw=stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-singlefile','-png',$file],13000000);
    file_put_contents($scan="$dir/page.png",$raw);
    $page=imagecreatefromstring($raw);
    $box=[399,400,601,595];
    $crop=imagecrop($page,$bounds=stemStudioTaskCropBounds($page,$box));
    $id='studio-'.hash('sha256',stemStudioImagePng(stemStudioTaskCrop($page,$box)));
    $item=['worksheetImport'=>true,'points'=>3,'type'=>'number','prompt'=>'Calculate angle x.',
        'sourcePage'=>1,'verified'=>false,'answerVerified'=>false,'number'=>'61','tolerance'=>'0',
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$raw)],
        'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]],'figureBox'=>$box],
        'diagram'=>['id'=>$id,'alt'=>'Original angle exercise']];
    $draft=['questions'=>[$item]];
    [$svg,$text,$printed]=stemStudioPdfDrawingPage($file,1);
    $objects=(new StemStudioPdfDrawing($file,1))->read($svg,$text,array_values($bounds),[1800,1800],$page,1800,$printed);
    $spec=StemStudioIsosceles::spec($objects);
    isoCheck($spec!==null,'A complete triangle must yield a native drawing');
    $g=json_decode($spec['params']['diagram'],true);
    isoCheck(count($g['segments'])===5 && count($g['paths'])===2 && array_column($g['labels'],'text')===['61°','x'],
        'Keep all sides, marks, arcs and literal printed symbols');
    $png=stemStudioRenderPng($spec);
    isoCheck(StemStudioIsosceles::matches($crop,$png,$objects['labels']),'Source and native pixels disagree');
    foreach (['label','given','arc','tick','extra label','extra tick'] as $case) {
        $v=$g;
        switch ($case) {
            case 'label': array_pop($v['labels']);break;
            case 'given': array_shift($v['labels']);break;
            case 'arc': array_pop($v['paths']);break;
            case 'tick': array_pop($v['segments']);break;
            case 'extra label': $v['labels'][]=['at'=>[400,400],'text'=>'w','size'=>42];break;
            case 'extra tick':
                $v['nodes']['start']=[500,810]; $v['nodes']['end']=[510,980];
                $v['segments'][]=['from'=>'start','to'=>'end','width'=>6];break;
        }
        $other=$spec;
        $other['params']['diagram']=json_encode($v);
        isoCheck(!StemStudioIsosceles::matches($crop,stemStudioRenderPng($other),$objects['labels']),
            'Failed to reject changed ink in '.$case);
    }
    foreach (['unpaired','duplicate','extra','misplaced','exterior','missing label','unsupported text','dashed','clipped'] as $case) {
        $v=$objects;
        switch ($case) {
            case 'unpaired': unset($v['paths'][1]);break;
            case 'duplicate': $v['paths'][2]=$v['paths'][1];break;
            case 'extra': $v['paths'][]=$v['paths'][1];break;
            case 'misplaced': $v['paths'][1]['d']=[['M',20,20],['L',39,34]];break;
            case 'exterior': $v['labels'][0]['text']='270°';break;
            case 'missing label': unset($v['labels'][0]);break;
            case 'unsupported text': $v['labels'][1]['text']='xy';break;
            case 'dashed': $v['paths'][0]['dash']=[3,3];break;
            case 'clipped': $v['paths'][0]['clip']=[20,20,40,40];break;
        }
        isoCheck(StemStudioIsosceles::spec($v)===null,"Unsupported input $case");
    }
    foreach (['verified'=>true,'approved'=>true,'answerSeal'=>'prior','answerCheck'=>'independent','pin'=>['x'=>20,'y'=>10],
        'sourceDetached'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$raw),'panelReview'=>'shared']] as $key=>$value)
        isoCheck(!StemStudioIsosceles::candidate([$key=>$value]+$item),'Changed '.$key);
    $bad=$draft;
    $bad['questions'][0]['diagram']['id']='studio-'.str_repeat('b',64);
    $bad['questions'][]=['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]]+$item;
    $before=$bad;
    stemStudioPrepareIsosceles($bad,$file,[1=>$scan]);
    isoCheck($bad===$before,'Stale crop or page must not be used');
    $stale=$draft;
    imagepng(imagerotate($page,90,0xffffff),"$dir/rotated.png");
    $stale['questions'][0]['sourceCheck']['pageHash']=hash_file('sha256',"$dir/rotated.png");
    $before=$stale;
    stemStudioPrepareIsosceles($stale,$file,[1=>"$dir/rotated.png"]);
    isoCheck($stale===$before,'Do not transfer coordinates from another orientation');
    $new='studio-'.hash('sha256',stemStudioImagePng($png));
    $path=__DIR__.'/../assessment/qimages/'.$new.'.png';
    $existing=is_file($path);
    try {
        stemStudioPrepareIsosceles($draft,$file,[1=>$scan]);
        $q=$draft['questions'][0];
        isoCheck($q['diagram']['id']===$new && $q['diagram']['originalCrop']===$item['diagram'],'Missing original crop');
        isoCheck($q['diagram']['params']===$spec['params'] && $q['diagram']['source']==='geometry-diagram','Lost editability');
        foreach (['type','prompt','number','tolerance','points','responseLayout'] as $key)
            isoCheck($q[$key]===$item[$key],'Changed '.$key);
        isoCheck(empty($q['approved']) && empty($q['verified']) && !isset($q['sourceCheck']) && !empty($q['sourceWarning']),
            'Teacher must check the new drawing');
        $before=$draft;
        stemStudioPrepareIsosceles($draft,$file,[1=>$scan]);
        isoCheck($draft===$before,'Reopening must not change the drawing');
        stemStudioRecordCheck($q,'blind');
        isoCheck(!stemStudioSourceReady($q) && empty($q['verified']),'An answer receipt must not verify the drawing');
    } finally {
        if (!$existing && is_file($path)) unlink($path);
    }
});
echo "$checks isosceles drawing checks passed.\n";
