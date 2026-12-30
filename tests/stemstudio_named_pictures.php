<?php
// A real text-layer PDF, with one question crossing the left edge of the
// crop. The colored question and numbers make accidental remnants visible.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetpictureoptions.php';
require_once __DIR__.'/../includes/worksheetnamedpictures.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function namedPictureCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($why);
}
function namedPicturePdf(string $body): string {
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 750] /Contents 5 0 R /Resources << /Font << /F1 4 0 R >> >> >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($body)." >>\nstream\n".$body."\nendstream"];
    $bytes="%PDF-1.4\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref.=sprintf("%010d 00000 n \n",strlen($bytes));
        $bytes.=($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $bytes.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($bytes)."\n%%EOF\n";
}
function namedPictureCleanup(string $png): void {
    $hash=hash('sha256',stemStudioEncodePng($png));
    $file=__DIR__.'/../assessment/qimages/studio-'.$hash.'.png';
    if (!file_exists($file)) register_shutdown_function(static function() use ($file,$hash) {
        if (!is_link($file) && is_file($file) && hash_file('sha256',$file)===$hash) unlink($file);
    });
}
$task='Which island has the tallest tower?';
$names=['Amber','Birch','Coral','Delta'];
$body="0 0 0 rg 150 450 290 165 re f\n1 0 0 rg BT /F1 12 Tf 54 360 Td (12 $task) Tj ET\n";
$prompt=$task;
foreach ($names as $i=>$name) {
    $n=$i+1;
    $x=98+$i*103;
    $body.="0 0 1 rg $x 230 26 ".(25+12*$i)." re f\n0 0 0 rg BT /F1 12 Tf $x 210 Td ($name) Tj ET\n".
        "1 0 1 rg BT /F1 12 Tf ".($x+6)." 185 Td (\\($n\\)) Tj ET\n";
    $prompt.="\n($n) $name";
}
$file=tempnam(sys_get_temp_dir(),'studio-pictured-');
register_shutdown_function(static function() use ($file) { if (is_file($file)) unlink($file); });
file_put_contents($file,namedPicturePdf($body));
$scan=imagecreatefromstring(stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1500','-png','-singlefile',$file],13000000));
$words=stemStudioTablePageWords($file,1,imagesx($scan),imagesy($scan));
$outer=[120,100,885,775];
$main=[220,100,800,460];
$row=['label'=>'12','directions'=>'Base your answers to questions 12 through 14 on the diagram below.',
    'prompt'=>$prompt,'kind'=>'schematic','owner'=>0,'box'=>$outer,'settings'=>'','parts'=>[],
    'responses'=>[['kind'=>'value','box'=>[]]]];
$other=['label'=>'13','box'=>$main,'prompt'=>'How many islands are shown?']+$row;
$rows=[$row,$other,['label'=>'14']+$other];
$raw=stemStudioTaskCrop($scan,$outer);
namedPictureCleanup($raw);
$q=stemStudioInventoryQuestion($row,1,'Islands',$scan);
$regions=StemStudioNamedPictures::regions($row,$q,$scan,$file,1,$rows);
namedPictureCheck($regions && $regions[0]===$main && $regions[1][1]>520 && $regions[1][3]<750,'Could not separate the pictures');
$png=StemStudioPictureOptions::join($scan,$main,$regions[1],true);
namedPictureCleanup($png);
$r=$row;
$card=$q;
$strip=StemStudioPictureOptions::prepare($r,$card,$scan,$file,1,false,$rows);
namedPictureCheck($strip===$regions[1] && $r['box']===$main && $card['responseLayout']['figureBox']===$main,
    'The page reader would see the wrong source boxes');
namedPictureCheck($card['diagram']['id']==='studio-'.hash('sha256',stemStudioEncodePng($png)) &&
    $card['diagram']['id']!==$q['diagram']['id'] && $card['prompt']===$q['prompt'] &&
    $raw===stemStudioTaskCrop($scan,$outer),'Changed the original scan, the task or the option names');
namedPictureCheck(!stemStudioInventoryChoices($card,'Delta') && empty($card['verified']),'Bypassed the independent page check');
$joined=imagecreatefromstring($png);
$blue=$black=0;
for ($y=0;$y<imagesy($joined);++$y) for ($x=0;$x<imagesx($joined);++$x) {
    $rgb=imagecolorat($joined,$x,$y);
    if ($rgb===0xff0000 || $rgb===0xff00ff) throw new LogicException('Repeated printed task or numbered positions');
    if ($rgb===0x0000ff) ++$blue;
    if ($rgb===0 && $y>540) ++$black;
}
namedPictureCheck($blue===26*4*(25+37+49+61) && $black>150,'Lost pictured alternatives or names');
$card['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
namedPictureCheck(stemStudioInventoryChoices($card,'Delta') && $card['correct']==='Delta' &&
    !str_contains($card['prompt'],'(1)') && empty($card['approved']),'Named options or the teacher review gate changed');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$card,true);
foreach ([7,99,4242] as $seed) {
    $render=stemStudioRender($DBH,$compiled,$seed,true,false);
    namedPictureCheck(substr_count($render['html'],$task)===1 && substr_count($render['html'],$card['diagram']['id'])===1,
        'Repeated or dropped the question or image in the student copy');
    $doc=new DOMDocument;
    $doc->loadHTML($render['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $options=[];
    foreach ($doc->getElementsByTagName('label') as $label) {
        $radio=$doc->getElementById($label->getAttribute('for'));
        if ($radio && $radio->getAttribute('name')==='qn0') $options[trim($label->textContent)]=$radio->getAttribute('value');
    }
    namedPictureCheck(count($options)===4 && !array_diff($names,array_keys($options)),'Lost a printed name');
    foreach ($options as $name=>$value) {
        try { $_POST=['qn0'=>$value]; $score=quiet(fn()=>stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0)); }
        finally { $_POST=[]; }
        namedPictureCheck(empty($score['errors']) && $score['raw']==[(int)($name==='Delta')],'Scored a printed position instead of a name');
    }
}
foreach ([[$row],[$row,['label'=>'18']+$other],[$row,['directions'=>'Different set']+$other],
          [...$rows,['label'=>'14','box'=>[220,100,800,430]]+$other]] as $group) {
    $r=$row; $c=$q;
    namedPictureCheck(!StemStudioPictureOptions::prepare($r,$c,$scan,$file,1,false,$group) && $r===$row && $c===$q,
        'Guessed which diagram was shared');
}
foreach (['prompt'=>'Edited','qid'=>12,'sourceCheck'=>[],'verified'=>true,'approved'=>true,
    'diagram'=>['id'=>'studio-'.str_repeat('f',64)],'sourceWarning'=>'Check'] as $k=>$v) {
    $r=$row; $before=$c=[$k=>$v]+$q;
    namedPictureCheck(!StemStudioPictureOptions::prepare($r,$c,$scan,$file,1,false,$rows) && $c===$before && $r===$row,
        'Replaced a reviewed or edited card');
}
$split=static fn($words,$names)=>StemStudioNamedPictures::strip($scan,$outer,$main,$words,'12 '.$task,$names);
namedPictureCheck(!$split([],$names) && !$split($words,array_reverse($names)),'Guessed on a scan or reversed labels');
foreach (['12','island','Delta','(2)'] as $word) {
    $missing=array_filter($words,static fn($w)=>$w[4]!==$word);
    namedPictureCheck(count($missing)<count($words) && !$split($missing,$names),'Ignored missing PDF text for '.$word);
}
namedPictureCheck(!$split([...$words,[340,793,359,819,'extra']],$names),'Dropped an additional line');
foreach ([[200,300],[812,779],[477,1129],[145,961]] as [$x,$y]) {
    imagesetpixel($scan,$x,$y,0x101010);
    namedPictureCheck(!$split($words,$names),'Discarded neighboring ink or clipped an illustration');
    imagesetpixel($scan,$x,$y,0xffffff);
}
imagefilledrectangle($scan,810,887,887,1050,0xffffff);
namedPictureCheck(!$split($words,$names),'Accepted a name with its picture missing');
echo "$checks named-picture checks passed\n";
