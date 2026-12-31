<?php
// The same imported blank should appear once on screen, in print and in the
// native scorer. All inputs are synthetic. No model or saved assessment.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function inlineNumberCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}
function inlineNumberViews(array $item,int $count): array {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    $view=stemStudioRender($DBH,$q,7,true,false);
    $html=$view['html'];
    inlineNumberCheck(empty($view['errors']) && !str_contains($html,'___') &&
        !str_contains($html,'[blank]') && substr_count($html,'name="qn')===$count,'Unexpected fields');
    for ($i=0;$i<$count;$i++) {
        $id=$count===1?0:1000+$i;
        inlineNumberCheck(substr_count($html,'name="qn'.$id.'"')===1 &&
            $view['jsparams'][$id]['qtype']==='number','Missing or duplicate numeric position');
    }
    $paper=stemStudioWorksheetHtml($html);
    inlineNumberCheck(preg_match_all('/_{2,}/',$paper)===$count && !str_contains($paper,'<input'),
        'A paper copy must have one writing line per position');
    $student=preg_replace('/<input\b[^>]*name="(qn\d+)"[^>]*>/','{$1}',$html);
    return [html_entity_decode(strip_tags($student)),html_entity_decode(strip_tags($paper)),$html];
}

$base=['label'=>'1','kind'=>'none','settings'=>'','directions'=>'','box'=>[],'owner'=>0,'parts'=>[],
    'responses'=>[['kind'=>'value','box'=>[]]]];
$single=stemStudioInventoryQuestion(['prompt'=>'Temperature: [blank]°C.']+$base,1,'Temperature',null);
stemStudioApplySingleResponse($single,'number','-4');
$single['approved']=true;
[$student,$paper]=inlineNumberViews($single,1);
inlineNumberCheck(str_contains($student,'Temperature: {qn0}°C.') &&
    preg_match('/Temperature:\s+_{10}\s*°C\./u',$paper),'The printed °C must follow the input');
foreach (['-4'=>1,'4'=>0,''=>0] as $value=>$expected) {
    $trial=stemStudioTrial($DBH,$single,['qn0'=>(string)$value],true);
    inlineNumberCheck($trial['parts'][0]['credit']===$expected*1.0,'Single field score changed');
}

$multi=stemStudioInventoryQuestion(['prompt'=>'Read the invoice.',
    'parts'=>['Mass: ______kg','Cost: $___ each.'],'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]])]+$base,
    1,'Quantities',null);
stemStudioApplyFieldKeys($multi,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'type'=>'number','answer'=>'12'],['field'=>1,'type'=>'number','answer'=>'3']
]],stemStudioPendingFields($multi));
$multi['approved']=true;
$original=$multi;
[$student,$paper]=inlineNumberViews($multi,2);
inlineNumberCheck($multi===$original && str_contains($student,'Mass: {qn1000}kg') &&
    str_contains($student,'Cost: ${qn1001} each.'),'Adjacent unit, currency or field order lost');
inlineNumberCheck(preg_match('/Mass:\s+_{10}\s*kg.*Cost: \$\s*_{10}\s+each\./s',$paper)===1,
    'Printed units separated from their fields');
foreach ([['3','12',[1.,1.]],['4','12',[0.,1.]],['3','10',[1.,0.]],['','',[0.,0.]]] as [$a,$b,$want]) {
    $trial=stemStudioTrial($DBH,$multi,['qn1000'=>$a,'qn1001'=>$b],true);
    inlineNumberCheck(array_column($trial['parts'],'credit')===$want,'A response affected its neighbor');
}

$pinned=$multi;
$pinned['diagram']=['id'=>'coordinate-grid','alt'=>'Read the grid','allowPartialPins'=>true];
$pinned['parts'][0]['pin']=['x'=>30,'y'=>40];
[$student,,$html]=inlineNumberViews($pinned,2);
inlineNumberCheck(substr_count($html,'studio-answer-pin')===1 && str_contains($student,'Cost: ${qn1001} each.'),
    'Mixed placement changed the other part');
$onImage=['diagram'=>$pinned['diagram'],'pin'=>$pinned['parts'][0]['pin']]+$single;
[,,$html]=inlineNumberViews($onImage,1);
inlineNumberCheck(substr_count($html,'studio-answer-pin')===1 &&
    str_contains($html,'°C.'),'A single pinned field lost its label or its printed unit');
$literal=['prompt'=>'<b>Length</b> [AB1] $answerbox[1] ___ cm <script>1</script>']+$single;
[$student,,$html]=inlineNumberViews($literal,1);
inlineNumberCheck(str_contains($student,'<b>Length</b> [AB1] $answerbox[1] {qn0} cm <script>1</script>') &&
    !str_contains($html,'<script>') && !str_contains($html,'<b>Length</b>'),'Prompt text became executable markup');

// A single number cannot grade two imported blanks, even with prior approval.
try {
    stemStudioCompileQuestion(['prompt'=>'___ and [blank]']+$single,true);
    throw new LogicException('Compiled two printed responses into a single number');
} catch (InvalidArgumentException $e) {
    inlineNumberCheck(str_contains($e->getMessage(),'one graded field'),'Wrong rejection for a merged response');
}
// Retain the normal below-prompt control for markup, ordinary authored
// numbers (including ambiguous markers) and other response types.
foreach (['No marker','A | B'."\n".'a | ___'."\n".'b | 7',
    'a___b','\(x = ___\)','$x = ___$','\___','`1 + ___`'] as $prompt) {
    $q=stemStudioCompileQuestion(['prompt'=>$prompt]+$single,true);
    inlineNumberCheck(str_ends_with($q['text'],"\n\n".'$answerbox'),'Unsafe inline replacement: '.$prompt);
}
foreach ([['worksheetImport'=>false,'worksheetNumberBlank'=>true],['type'=>'essay'],
    ['type'=>'numfunc','expression'=>'x','variables'=>'x']] as $change) {
    $q=stemStudioCompileQuestion($change+['prompt'=>'x = ___']+$single,true);
    inlineNumberCheck(str_ends_with($q['text'],"\n\n".'$answerbox'),'Changed a different response type');
}
$authored=stemStudioCompileQuestion(['worksheetImport'=>false,'prompt'=>'___ and [blank]']+$single,true);
inlineNumberCheck(str_ends_with($authored['text'],"\n\n".'$answerbox'),'Changed authored number fallback');
$exponent='and is \(4.560 \times 10^{___}\) g.';
foreach (['essay','number'] as $type) {
    $raised=['type'=>$type,'prompt'=>$exponent,'number'=>'-3']+$single;
    $q=stemStudioCompileQuestion($raised,true);
    $view=stemStudioRender($DBH,$q,7,true,false);
    inlineNumberCheck(empty($view['errors']) && substr_count($view['html'],'name="qn0"')===1,
        'Exponent blank must have one response');
    foreach ([$view['html'],stemStudioWorksheetHtml($view['html'])] as $html) {
        inlineNumberCheck(str_contains($html,'4.560 × 10<sup>___</sup> g.') && !str_contains($html,'times'),
            'Printed exponent lost its place or significant digits');
    }
}
foreach (['\(3 \times 10^{-3}\)','\(x_{i} + 10^{___}\)','\\'.substr($exponent,7)] as $safe) {
    $q=stemStudioCompileQuestion(['prompt'=>$safe]+$single,true);
    inlineNumberCheck(!str_contains($q['text'],'<sup>'),'Changed other TeX');
}
inlineNumberCheck(!str_contains(stemStudioCompileQuestion(['worksheetImport'=>false,'prompt'=>$exponent]+$single,true)['text'],
    '<sup>'),'Changed non-imported math');
echo "$checks imported numeric input placement and scoring checks passed\n";
