<?php
// Run from stemstudio_target_import.py in an isolated local checkout.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','figuretarget');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$data=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
$item=$data['item'];
$bytes=base64_decode($data['upload'],true);
if ($item['targetImage']['id']!=='studio-'.hash('sha256',$bytes)) throw new Exception('Mismatched upload');
$image=imagecreatefromstring($bytes);
imagesavealpha($image,true);
ob_start();
imagepng($image);
$path=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',ob_get_clean()).'.png';
$exists=file_exists($path);
try {
    $id=stemStudioSaveImage($bytes);
    if (basename($path)!=="$id.png" || !is_file($path)) throw new Exception('Unexpected re-encoded image');
    $item['targetImage']['id']=$id;
    $draft=stemStudioNormalizeDraft(['title'=>'Imported target','questions'=>[$item]]);
    $preview=stemStudioCheckDraft($DBH,$draft,true)[0];
    if (($preview['scoredParts']??null)!==1) throw new Exception('Preview failed '.json_encode($preview));
    $question=stemStudioCompileQuestion($draft['questions'][0],true);
    $row=['id'=>1,'qtype'=>$question['type'],'control'=>$question['control'],'qtext'=>$question['text'],
        'answer'=>'','qcontrol'=>'','solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,
        'license'=>1,'userights'=>0,'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
    foreach ($data['cases'] as $answer=>$expected) {
        $score=engineScore($row,7,$answer);
        if (abs($score-$expected)>1e-8) throw new Exception("Unexpected score $score for $answer");
    }
} finally {
    if (!$exists && is_file($path)) unlink($path);
}
echo "Imported target image, draft and native scoring passed\n";
