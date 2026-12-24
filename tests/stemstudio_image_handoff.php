<?php
// Local pipe for stemstudio_image_handoff.py. No web server or course database.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','figuretarget');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

function handoffRow(array $item): array {
    $question=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$question['type'],'control'=>$question['control'],'qtext'=>$question['text'],
        'answer'=>'','qcontrol'=>'','solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,
        'license'=>1,'userights'=>0,'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function learnerView(array $row): array {
    $disp=engineShow($row,7);
    if (!empty($disp['errors']) || isset($disp['jsparams']['ans'])) throw new Exception('Invalid learner view');
    return ['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
}

function saveDrawing(string $upload): string {
    $bytes=base64_decode($upload,true);
    $image=imagecreatefromstring($bytes);
    imagesavealpha($image,true);
    ob_start();
    imagepng($image);
    $name='studio-'.hash('sha256',ob_get_clean());
    $file=__DIR__."/../assessment/qimages/$name.png";
    if (!file_exists($file)) {
        register_shutdown_function(static function () use ($file) {
            if (is_file($file)) unlink($file);
        });
    }
    $id=stemStudioSaveImage($bytes);
    if ($id!==$name || !is_file($file)) throw new Exception('Unexpected saved drawing');
    return $id;
}

while (($line=fgets(STDIN))!==false) {
    $data=json_decode($line,true,16,JSON_THROW_ON_ERROR);
    switch ($data['action']) {
        case 'image':
            $result=saveDrawing($data['upload']);
            if (!empty($data['returnSaved'])) {
                $result=['id'=>$result,'png'=>base64_encode(file_get_contents(__DIR__ . '/..' . stemStudioFigurePath($result)))];
            }
            break;
        case 'render':
            require_once __DIR__.'/../includes/stemstudioconversion.php';
            $spec=$data['spec'];
            if (!preg_match('/^[a-z0-9-]+$/D',$spec['id'])) throw new Exception('Bad fixture name');
            $real=is_executable(STEM_STUDIO_ENGINE);
            $png=$real ? stemStudioRenderPng($spec) : file_get_contents(__DIR__.'/../img/studio/'.$spec['id'].'.png');
            $result=['image'=>base64_encode($png),'real'=>$real];
            break;
        case 'drawing':
            $row=handoffRow($data['item']);
            $result=learnerView($row);
            break;
        case 'normalize':
            $result=stemStudioNormalizeDraft($data['draft']);
            break;
        case 'review':
            $checks=stemStudioCheckDraft($DBH,$data['draft'],true);
            if (!str_contains($checks[0]['error']??'','approve it before assigning') ||
                ($checks[1]['scoredParts']??null)!==1) throw new Exception(json_encode($checks));
            $result=true;
            break;
        case 'learner':
            [$source,$target]=$data['draft']['questions'];
            stemStudioCompileQuestion($source,true); // Teacher has reapproved the edited image.
            $row=handoffRow($target);
            $result=learnerView($row);
            // A grading edit must never change student HTML or interaction code.
            $target['zones']=[['x'=>6,'y'=>83,'rx'=>3,'ry'=>2,'credit'=>100]];
            $public=static fn($view)=>preg_replace('/figuretarget_[a-f0-9]+/','figuretarget_ID',json_encode($view));
            if ($public($result)!==$public(learnerView(handoffRow($target)))) throw new Exception('Exposed grading data');
            break;
        case 'score':
            $result=engineScore($row,7,$data['answer']);
            break;
        default:
            throw new Exception('Unknown test action');
    }
    if (preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise)) throw new Exception(substr($engineNoise,0,500));
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
}
