<?php
// The selectable unit grid stays identical when printed labels are sparse.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiopapergraph.php';
$axis=[-7,7,1,1,'x'];
$other=[-7,7,1,1,'y'];
$make=static function(int $step) use ($axis,$other) {
    $paper=new StemStudioPaperGrid($axis,$other,700,700,false,$step);
    return imagecreatefromstring($paper->png());
};
$plain=$make(0);
foreach ([2,5,10] as $step) {
    $image=$make($step);
    $left=imagesx($image)-700-26;
    for ($i=-7;$i<=7;$i++) {
        foreach ([true,false] as $horizontal) {
            $cx=$horizontal?$left+50*($i+7):$left-22;
            $cy=$horizontal?776:50+50*(7-$i);
            $changed=false;
            for ($y=$cy-14;$y<=$cy+14;$y++) for ($x=$cx-19;$x<=$cx+19;$x++)
                if (imagecolorat($plain,$x,$y)!==imagecolorat($image,$x,$y)) $changed=true;
            if ($changed!==(($horizontal || $i!==0) && $i%$step===0)) throw new LogicException("Wrong label at $i for $step");
        }
    }
    for ($y=50;$y<=750;$y++) for ($x=$left;$x<=$left+700;$x++)
        if (imagecolorat($plain,$x,$y)!==imagecolorat($image,$x,$y)) throw new LogicException('Changed grid');
}
$open=imagecreatefromstring((new StemStudioPaperGrid($axis,$other,700,700,false,1,50))->png());
if (imagesx($open)!==imagesx($plain)+100 || imagesy($open)!==imagesy($plain)+100)
    throw new LogicException('Open frame extent');
$left=imagesx($plain)-700-26;
foreach ([[$left+50,65],[$left+20,100],[$left+750,820],[$left+780,800]] as [$x,$y])
    if (imagecolorat($open,$x,$y)===0) throw new LogicException('Missing extended rule');
if (imagecolorat($open,$left+25,75)!==0) throw new LogicException('Unexpected ink in open corner');
echo "Paper axes retain unit squares and zero-anchored numbering\n";
