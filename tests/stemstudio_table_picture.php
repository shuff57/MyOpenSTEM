<?php
// A table crop is left out of the student question only when it shows nothing
// but the table. Every extra mark keeps it. Synthetic pictures, offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
// Loaded together with the importer's table check, where present, to catch clashing names.
if (is_file($proof=__DIR__.'/../includes/worksheettableproof.php')) require_once $proof;
require_once __DIR__.'/../includes/stemstudiotablepicture.php';
$imasroot='';

$rows=[['KE, PE or B?','Statement:'],
    [['answer'=>'KE'],'1. The energy an object possesses due to its motion.'],
    [['answer'=>'PE'],'2. Depends upon object mass and object height.'],
    [['answer'=>'B'],'3. The amount is expressed using the unit joule.']];

// Draw at half size and double it, so the built-in font has page-like strokes.
function tablePicture(array $rows,?callable $extra=null): string {
    $small=imagecreatetruecolor(520,200);
    $white=imagecolorallocate($small,255,255,255);
    $black=imagecolorallocate($small,0,0,0);
    imagefill($small,0,0,$white);
    for ($r=0;$r<=count($rows);$r++) imageline($small,6,8+$r*30,508,8+$r*30,$black);
    foreach ([6,116,508] as $x) imageline($small,$x,8,$x,8+count($rows)*30,$black);
    foreach ($rows as $r=>$row) foreach ($row as $c=>$cell) {
        if (is_string($cell)) imagestring($small,3,$c?124:14,16+$r*30,$cell,$black);
        else imageline($small,32,30+$r*30,90,30+$r*30,$black);
    }
    if ($extra) $extra($small,$black);
    $image=imagescale($small,1040,400,IMG_NEAREST_NEIGHBOUR);
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

$saved=[];
$item=function (string $png,array $change=[]) use ($rows,&$saved): array {
    $path=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',$png).'.png';
    if (!is_file($path)) {
        file_put_contents($path,$png);
        $saved[]=$path;
    }
    return $change+['title'=>'Page 1 · 1','type'=>'table','points'=>3,'worksheetImport'=>true,'approved'=>true,
        'prompt'=>'Identify each statement as KE, PE or B.','table'=>['rows'=>$rows],
        'diagram'=>['id'=>basename($path,'.png'),'alt'=>'Worksheet figure · 1']];
};
$checks=0;
$check=function (bool $expected,array $question,string $label) use (&$checks): void {
    if (stemStudioPictureRepeatsTable($question)!==$expected) throw new RuntimeException("Table picture: $label");
    ++$checks;
};

try {
    $plain=tablePicture($rows);
    $check(true,$item($plain),'a bare table repeats the answer table');
    $mark=fn(callable $draw)=>$item(tablePicture($rows,$draw));
    $check(false,$mark(fn($i,$k)=>imageellipse($i,60,52,22,22,$k)),'a drawing in an answer cell');
    $check(false,$mark(function ($i,$k) {
        for ($n=0;$n<12;$n++) imagefilledellipse($i,24+($n%6)*12,44+intdiv($n,6)*10,4,4,$k);
    }),'dots in an answer cell');
    $check(false,$mark(fn($i,$k)=>imagepolygon($i,[470,42,500,42,485,66],$k)),'a drawing beside the words');
    $check(false,$mark(function ($i,$k) {
        for ($n=0;$n<40;$n++) imagefilledellipse($i,420+($n%10)*8,42+intdiv($n,10)*7,3,3,$k);
    }),'dots beside the words');
    $check(false,$mark(fn($i,$k)=>imagestring($i,3,130,160,'Use g = 9.8',$k)),'a note under the table');
    $check(false,$mark(fn($i,$k)=>imagestring($i,3,14,172,'Key',$k)),'a caption outside the table');
    $check(false,$mark(fn($i,$k)=>imagefilledrectangle($i,7,39,115,67,imagecolorallocate($i,230,230,230))),
        'a shaded cell');
    $check(false,$mark(fn($i,$k)=>imageline($i,130,62,400,62,imagecolorallocate($i,220,0,0))),'a coloured mark');
    $check(false,$mark(fn($i,$k)=>imageline($i,6,8,116,38,$k)),'a line across a cell');
    $check(false,$item($plain,['table'=>['rows'=>array_slice($rows,0,3)]]),'a row the table lacks');
    $short=$rows;
    $short[1][1]='1. Motion.';
    $check(false,$item($plain,['table'=>['rows'=>$short]]),'more printed than typed');
    $empty=$rows;
    $empty[2][1]='';
    $check(false,$item($plain,['table'=>['rows'=>$empty]]),'print where the table is empty');
    $bare=$item($plain);
    $check(false,['diagram'=>['alt'=>'Wave graphs','id'=>$bare['diagram']['id']]]+$bare,'a written description');
    $check(false,['diagram'=>$bare['diagram']+['source'=>'geometry-diagram']]+$bare,'a redraw');
    $check(false,['prompt'=>'Use the picture to fill in the table.']+$bare,'words that point at a picture');
    $check(false,['type'=>'essay']+$bare,'not a table card');
    $check(false,['worksheetImport'=>false]+$bare,'not an import');

    $shown=stemStudioCompileQuestion($mark(fn($i,$k)=>imageellipse($i,60,52,22,22,$k)),false);
    $hidden=stemStudioCompileQuestion($bare,false);
    if (!str_contains($shown['text'],'<img') || str_contains($hidden['text'],'<img'))
        throw new RuntimeException('Table picture: the compiled question');
    ++$checks;
} finally {
    foreach ($saved as $path) @unlink($path);
}
echo "table picture: $checks checks passed\n";
