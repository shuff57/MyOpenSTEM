<?php
// First-upload label pages through stemStudioConvertDocument, with scripted
// provider replies. Synthetic drawings; disposable assessment/qimages.
//   php tests/stemstudio_label_live.php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';

$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_sonnet'=>true,'stem_ai_url'=>'http://127.0.0.1:1'];
$checks=0;
function liveCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function stemStudioText($text,int $limit,bool $required=false): string {return trim($text);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>array_fill_keys(['draft','hint'],['provider'=>'cheaper','model'=>'synthetic'])];
}
// $page describes the single card the scripted reader and writer return.
function stemStudioModel($instructions,$input,$role,$schema,$images): array {
    global $page;
    $op=array_key_first($input);
    $credit=['total'=>'','parts'=>[]];
    if ($op==='page') return ['results'=>[['index'=>0,'label'=>'1','kind'=>'schematic','settings'=>'',
        'parts'=>$page['parts'],'owner'=>0,'responses'=>$page['responses'],'directions'=>'',
        'prompt'=>$page['prompt'],'box'=>[0,0,1000,1000],'credit'=>$credit]]];
    if ($op==='cards') return ['results'=>[['index'=>0,'supported'=>true,'matches'=>true,'clean'=>true,
        'responseCount'=>max(1,count($page['parts'])),'credit'=>$credit,'evidence'=>'Each arrow has one space.']]];
    if ($op==='questions') return ['keys'=>[['index'=>0]+$page['key']]];
    throw new LogicException('Unscripted request: '.$op);
}
function liveImport(GdImage $image): array {
    ob_start();
    imagepng($image);
    $draft=stemStudioConvertDocument(['type'=>'image','bytes'=>ob_get_clean(),
        'checkpoint'=>static function() {}],'Science');
    liveCheck(count($draft['questions'])===1,'Lost or duplicated the exercise');
    $q=$draft['questions'][0];
    if ($id=$q['diagram']['id']??null) register_shutdown_function(static function() use ($id) {
        $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
        if (is_file($file)) unlink($file);
    });
    return $draft;
}
// Separate pinned fields, held for review, no key on screen, and position
// matters once the teacher approves.
function liveFields(array $draft,array $answers,array $alternates=[]): array {
    global $DBH;
    $q=stemStudioNormalizeDraft($draft)['questions'][0];
    $n=count($answers);
    liveCheck(($q['type']??'')==='multipart' && count($q['parts'])===$n,'Fields were not separated: '.$q['type']);
    liveCheck(count(array_filter(array_column($q['parts'],'pin')))===$n,'Fields are not on the image');
    liveCheck(array_column($q['parts'],'blankanswer')===$answers,'Wrong key order');
    liveCheck(empty($q['approved']) && empty($q['verified']) && empty($q['answerVerified']) &&
        !isset($q['answerSeal']) && !isset($q['answerCheck']) && !empty($q['sourceWarning']),'Not held for review');
    $held=false;
    try { stemStudioCompileQuestion($q,true); }
    catch (InvalidArgumentException $e) { $held=true; }
    liveCheck($held,'Compiled without teacher approval');
    $again=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$q]]))['questions'][0];
    liveCheck($again['parts']===$q['parts'],'Reopening moved or lost fields');
    $q['approved']=true;
    $html=stemStudioCompileQuestion($q,true)['text'];
    liveCheck(substr_count($html,'studio-answer-pin')===$n,'Missing on-image inputs');
    foreach (array_filter([...$answers,...$alternates]) as $word)
        liveCheck(stripos($html,'>'.$word.'<')===false && stripos($html,'"'.$word.'"')===false,'Exposed '.$word);
    $compiled=stemStudioCompileQuestion($q,true);
    $score=static function (array $values) use ($DBH,$compiled) {
        $_POST=array_combine(array_map(static fn($i)=>'qn'.(1000+$i),array_keys($values)),$values);
        $scored=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        liveCheck(empty($scored['errors']),'Grading error');
        return array_map('floatval',$scored['raw']);
    };
    liveCheck($score($answers)===array_fill(0,$n,1.0),'Correct answers rejected');
    if (array_filter($alternates)) {
        $other=array_map(static fn($a,$b)=>$a?:$b,$alternates,$answers);
        liveCheck($score($other)===array_fill(0,$n,1.0),'Alternate names rejected');
    }
    liveCheck($score(array_fill(0,$n,''))===array_fill(0,$n,0.0),'Blank earned credit');
    liveCheck($score([...array_slice($answers,1),$answers[0]])===array_fill(0,$n,0.0),'Moved answers earned credit');
    return $q;
}

// Two close stacks of printed boxes beside a drawing.
$names=['petal','sepal','anther','filament','stigma','style','ovary','ovule'];
$img=imagecreatetruecolor(1000,500);
imagefill($img,0,0,0xffffff);
$page=['prompt'=>'Label the parts of a flower.','parts'=>[],'responses'=>[],'key'=>['type'=>'multipart','answer'=>'','fields'=>[]]];
foreach (['first','second','third','fourth'] as $r=>$rank) foreach (['Left'=>40,'Right'=>760] as $side=>$x) {
    $top=50+$r*48;
    imagerectangle($img,$x,$top,$x+200,$top+22,0);
    $page['parts'][]="$side blank, $rank from top: [blank]";
    $page['responses'][]=['kind'=>'label','box'=>[$x,$top*2,$x+200,($top+22)*2]];
    $page['key']['fields'][]=['field'=>count($page['parts']),'type'=>'label','answer'=>$names[count($page['parts'])-1]];
}
imagefilledellipse($img,500,250,200,200,0x555555);
liveFields(liveImport($img),$names);

// Printed rules only, and the reader returns the whole figure as one written
// answer. Its layout and source stamp must not keep the fields combined.
function liveRules(array $lines): GdImage {
    $img=imagecreatetruecolor(900,700);
    imagefill($img,0,0,0xffffff);
    imagefilledellipse($img,450,315,240,280,0x555555);
    imagesetpixel($img,450,315,random_int(1,0xfffffe));
    foreach ($lines as [$x,$y]) imagefilledrectangle($img,$x,$y,$x+179,$y+1,0);
    return $img;
}
$lines=[[40,120],[18,170],[120,520],[644,105],[691,220],[570,579]];
$page=['prompt'=>'Label the different parts of a flower','parts'=>[],'responses'=>[['kind'=>'written','box'=>[]]],
    'key'=>['type'=>'essay','fields'=>[],
        'answer'=>"Left side, top to bottom: sepal, petal, filament.\nRight side, top to bottom: ovary, style, stigma."]];
$q=liveFields(liveImport(liveRules($lines)),['sepal','petal','filament','ovary','style','stigma']);
liveCheck(!isset($q['responseLayout']),'Kept the single-field layout');

// The same collapse on a microscope page also receives the reviewed names.
$page['prompt']='Label the parts of a microscope';
$page['key']['answer']="Left (top to bottom): Ocular lens, Revolving nosepiece, Stage.\n".
    "Right side (from top to bottom): Arm, Illuminator, Base.";
liveFields(liveImport(liveRules($lines)),['Ocular lens','Revolving nosepiece','Stage','Arm','Illuminator','Base'],
    ['eyepiece','nosepiece','','','light source','']);

// A missing printed line leaves the written response alone.
$page['prompt']='Label the different parts of a flower';
$page['key']['answer']="Left side, top to bottom: sepal, petal, filament.\nRight side, top to bottom: ovary, style, stigma.";
$q=liveImport(liveRules(array_slice($lines,0,5)))['questions'][0];
liveCheck($q['type']==='essay' && empty($q['parts']) && empty($q['approved']),'Guessed a missing position');
echo "$checks live label import checks passed\n";
