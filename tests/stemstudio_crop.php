<?php
// Run inside a disposable worker with a writable tmpfs for assessment/qimages.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiopdf.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/quickassessmentquestions.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$imasroot='';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
function cropAssert($ok) {
    if (!$ok) throw new RuntimeException('Crop check failed');
}
$path=$argv[1];
$count=stemStudioPdfPageCount($path);
cropAssert($count>=2);
$first=stemStudioCropPreview($path,1);
$second=stemStudioCropPreview($path,2);
cropAssert($first['png']!==$second['png'] && $second['pages']===$count);
foreach ([0,-1,$count+1] as $bad) {
    try {
        stemStudioCropPreview($path,$bad);
        throw new RuntimeException('Invalid page accepted');
    } catch (InvalidArgumentException $expected) {}
}
$page=imagecreatefromstring(base64_decode($second['png'],true));
cropAssert(max(imagesx($page),imagesy($page))===2000);
$crop=imagecrop($page,['x'=>50,'y'=>100,'width'=>400,'height'=>250]);
ob_start();
imagepng($crop);
$id=stemStudioSaveImage(ob_get_clean());
$location=dirname(__DIR__).stemStudioFigurePath($id);
cropAssert(array_slice(getimagesize($location),0,2)===[400,250]);
$question=['title'=>'Check the diagram','type'=>'number','points'=>1,'prompt'=>'Find the value.',
    'number'=>'8','diagram'=>['id'=>$id,'alt'=>'A labeled diagram'],'worksheetImport'=>true,'sourcePage'=>2,
    'verified'=>true,'answerVerified'=>true,'approved'=>false];
$saved=stemStudioNormalizeDraft(['title'=>'Test','questions'=>[$question]])['questions'][0];
cropAssert(!$saved['verified'] && $saved['diagram']['id']===$id && $saved['sourcePage']===2);
try {
    stemStudioCompileQuestion($saved,true);
    throw new RuntimeException('Unapproved crop was accepted');
} catch (InvalidArgumentException $expected) {}
$saved['approved']=true;
$html=stemStudioCompileQuestion($saved,true)['text'];
cropAssert(str_contains($html,$id.'.png') && str_contains($html,'A labeled diagram'));
echo "Page bounds, two-page preview, image storage, reload and approval gate passed\n";
