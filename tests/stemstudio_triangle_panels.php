<?php
// Run in the offline Studio image with Poppler and verSHion.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/studio_vector_page.inc.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function panelCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
stemStudioWorkspace(function($dir) {
    $pdf="$dir/test.pdf";
    $content="0 G 1.3 w 380 390 m 460 390 l 380 470 l h S\n".
        "420 385 m 420 395 l S 375 430 m 385 430 l S\n".
        "380 390 m 395 390 l 395 405 l 380 405 l h S\n".
        "490 390 m 570 390 l 530 460 l h S\n".
        "505 428 m 515 422 l S 545 422 m 555 428 l S\n";
    file_put_contents($pdf,studioVectorPage($content));
    $raw=stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-singlefile','-png',$pdf],13000000);
    file_put_contents($scan="$dir/page.png",$raw);
    $page=imagecreatefromstring($raw);
    $box=[400,450,650,590];
    $crop=imagecrop($page,$bounds=stemStudioTaskCropBounds($page,$box));
    [$svg,$text,$printed]=stemStudioPdfDrawingPage($pdf,1);
    $objects=(new StemStudioPdfDrawing($pdf,1))->read($svg,$text,array_values($bounds),[1800,1800],$page,1800,$printed);
    $spec=StemStudioIsosceles::spec($objects);
    panelCheck($spec!==null,'Two disjoint triangles with ticks and a square');
    $drawing=json_decode($spec['params']['diagram'],true);
    panelCheck(count($drawing['segments'])===4 && count($drawing['paths'])===3 && !$drawing['labels'],
        'All ticks, printed square and both triangles, no added labels');
    $png=stemStudioRenderPng($spec);
    panelCheck(StemStudioIsosceles::matches($crop,$png,[]),'Printed panel differs from native ink');
    foreach (['missing tick','duplicate tick','unowned tick','overlap','stray square','duplicate square','distorted square','clipped','arc'] as $case) {
        $v=$objects;
        $p=&$v['paths'];
        switch ($case) {
            case 'missing tick':array_pop($p);break;
            case 'duplicate tick':$p[1]=$p[2];break;
            case 'unowned tick':$p[1]['d']=[['M',5,5],['L',24,24]];break;
            case 'overlap':$p[4]=$p[0];break;
            case 'stray square':
                foreach ($p[3]['d'] as &$c) if (isset($c[1])) $c[1]+=55;
                unset($c);break;
            case 'duplicate square':$p[]=$p[3];break;
            case 'distorted square':$p[3]['d'][2][1]+=5;break;
            case 'clipped':$p[0]['clip']=[0,0,22,22];break;
            case 'arc':$p[]=['d'=>[['M',10,10],['C',11,11,13,13,14,14]]]+$p[0];break;
        }
        unset($p);
        panelCheck(StemStudioIsosceles::spec($v)===null,$case);
    }
    $id='studio-'.hash('sha256',stemStudioImagePng(stemStudioTaskCrop($page,$box)));
    $item=['worksheetImport'=>true,'points'=>3,'type'=>'essay','prompt'=>'Identify the equal angles in each triangle.',
        'sourcePage'=>1,'verified'=>false,'answerVerified'=>false,
        'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$raw)],
        'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]],'figureBox'=>$box],
        'diagram'=>['id'=>$id,'alt'=>'Equal angles']];
    $draft=['questions'=>[$item]];
    $path=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',stemStudioImagePng($png)).'.png';
    $existing=is_file($path);
    try {
        stemStudioPrepareIsosceles($draft,$pdf,[1=>$scan]);
        $q=$draft['questions'][0];
        panelCheck(($q['diagram']['originalCrop']??null)===$item['diagram'] && $q['diagram']['params']===$spec['params'],'Keep the matched source');
        panelCheck(!isset($q['sourceCheck']) && !empty($q['sourceWarning']) && empty($q['approved']) &&
            empty($q['verified']) && empty($q['answerVerified']),'Hold for teacher review');
    } finally {
        if (!$existing && is_file($path)) unlink($path);
    }
});
echo "$checks triangle panel checks passed.\n";
