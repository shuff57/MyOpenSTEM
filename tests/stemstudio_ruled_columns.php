<?php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

function ruledColumns(string $change=''): array {
    $im=imagecreatetruecolor(900,700);
    imagefill($im,0,0,0xffffff);
    imagefilledellipse($im,450,315,210,300,0x558833);
    imagesetpixel($im,450,315,random_int(1,0xfffffe));
    foreach ([[40,120,144],[40,340,144],[644,105,216],[644,220,216],[644,479,216]] as $i=>[$x,$y,$width]) {
        if ($change==='moved' && $i===0) $x+=20;
        if ($change==='short' && $i===2) $width-=20;
        if ($change==='extra' && $i===0) imageline($im,40,525,183,525,0);
        if ($change==='occupied' && $i===0) imagestring($im,2,$x+15,$y-18,'A',0);
        imagefilledrectangle($im,$x,$y,$x+$width-1,$y+1,0);
        if ($change==='no pointer' && $i===0) continue;
        if ($change==='thick pointer' && $i===0) imagefilledrectangle($im,192,$y-13,225,$y-3,0);
        if ($change==='low pointer' && $i===0) $y+=20;
        imageline($im,$i<2?$x+$width+8:$x-8,$y-9,450,285+$i*17,0);
    }
    ob_start();
    imagepng($im);
    $id=stemStudioSaveImage(ob_get_clean());
    $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
    register_shutdown_function(static function() use ($file) {if (is_file($file)) unlink($file);});
    return ['type'=>'essay','worksheetImport'=>true,'prompt'=>'Label the parts of a flower.',
        'points'=>2,'diagram'=>['id'=>$id,'alt'=>'Flower with pointers'],
        'referenceKey'=>"Right side, top to bottom: ovary, style, flower stalk (stem).\nLeft side, top to bottom: sepal, petal."];
}
$q=$before=ruledColumns();
if (!StemStudioRuledLabels::recover($q)) throw new LogicException('Missed aligned label stacks');
$q=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
if ($q['diagram']!==$before['diagram'] || $q['referenceKey']!==$before['referenceKey'] ||
    empty($q['sourceWarning']) || empty($q['sourcePointsReview']) || !empty($q['approved']) ||
    !empty($q['verified']) || !empty($q['answerVerified']) || array_sum(array_column($q['parts'],'points'))!=2 ||
    array_column($q['parts'],'blankanswer')!==['sepal','petal','ovary','style','flower stalk'] ||
    $q['parts'][4]['blankalt1']!=='stem') throw new LogicException('Key, original, points or review lost');
foreach ($q['parts'] as $i=>$part) {
    $pin=$part['pin'];
    if ($pin['width']!=($i<2?16:24) || abs($pin['x']*9-($i<2?112:752))>.1 ||
        abs($pin['y']*7-([120,340,105,220,479][$i]-10.5))>.1) throw new LogicException('Misplaced pin');
}
foreach (['moved','short','extra','occupied','no pointer','thick pointer','low pointer'] as $change) {
    $q=$before=ruledColumns($change);
    if (StemStudioRuledLabels::recover($q) || $q!==$before) throw new LogicException('Changed '.$change);
}
echo "Ruled columns, keys, review and seven ambiguous layouts passed\n";
