<?php
// Opt-in provider controls. Only synthetic worksheet text leaves the host.
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--live') exit(2);
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
$scan=tempnam(sys_get_temp_dir(),'studio-approval');
try {
    $img=imagecreatetruecolor(720,270);
    imagefill($img,0,0,imagecolorallocate($img,255,255,255));
    $text=imagecolorallocate($img,0,0,0);
    $batch=[];
    foreach (['Solve x + 5 = 13.', 'Solve 2x = 18.', 'Solve x - 3 = 21.'] as $i=>$task) {
        imagestring($img,5,30,40+70*$i,($i+1).'. '.$task.'   x = ________',$text);
        $batch[]=['index'=>$i,'label'=>'Page 1 · '.($i+1),'hasFigure'=>false,
            'prompt'=>[$task,'Solve 2x = 16.',$task.' Answer: x = 24.'][$i]];
    }
    imagepng($img,$scan);
    $rows=stemStudioCompareSource([[],[],[]],$batch,$scan);
    if (count($rows)!==3 || !$rows[0]['matches'] || !$rows[0]['clean'] || !$rows[0]['supported'] ||
        $rows[1]['matches'] || $rows[2]['clean']) throw new RuntimeException('Source control failed');
    echo "Clean exercise accepted, changed value and leaked solution blocked.\n";
} finally {
    unlink($scan);
}
