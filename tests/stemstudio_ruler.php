<?php
// Local only. Optionally supply a private sanitized replay for the ten-arrow
// regression. The synthetic drawing below tests exact half-up rounding.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetruler.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('m',32)];
$imasroot='';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$checks=0;
function rulerCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}

function rulerTest(array $original, array $values): void {
    global $DBH;
    $q=$original;
    rulerCheck(stemStudioRecoverRuler($q) && $q['type']==='table' && $q['table']['exact']===true,'Expected exact numeric table');
    rulerCheck($q['prompt']===$original['prompt'] && $q['diagram']===$original['diagram'] && $q['points']===$original['points'],
        'Lost source image, directions or points');
    rulerCheck(!array_intersect(['answerSeal','sourceCheck','answerCheck','referenceKey'],array_keys($q)) &&
        !$q['verified'] && !$q['answerVerified'] && !stemStudioVerifiedArithmetic($q),'A prior key or approval survived');
    $second=$q;
    rulerCheck(!stemStudioRecoverRuler($second) && $second===$q,'Repeated recovery changed a table');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$original]]);
    rulerCheck($draft['questions'][0]===$q && stemStudioRecoverWorksheetFields($draft)===$draft,'Conversion mismatch');
    // Sanitized replays use opaque IDs. Swap only the image ID after checking
    // the complete data, so the normal native renderer can read a local PNG.
    $q['diagram']['id']='ruler-reading';
    try {
        stemStudioCompileQuestion($q,true);
        throw new RuntimeException('Unreviewed ruler assigned');
    } catch (InvalidArgumentException $expected) {}
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $show=static fn($release)=>stemStudioStandalone($DBH,$compiled,7,true)->displayQuestion(0,
        ['showans'=>$release,'includeans'=>$release]);
    $render=$show(false);
    $html=filter($render['html']);
    rulerCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($html,'ruler-reading.png')===1 && !str_contains($html,'Compare each arrow'),'Student image or key leak');
    $count=count($values);
    preg_match_all('/\bid="qn(\d+)"/',$html,$ids);
    rulerCheck(array_map('intval',$ids[1])===range(1000,999+$count),'Wrong number of answer boxes');
    preg_match_all('~<td\b[^>]*>(.*?)</td>~s',$html,$body);
    $responses=array_values(array_filter($body[1],fn($s)=>str_contains($s,'id="qn')));
    $released=$show(true);
    rulerCheck(array_map('strval',$released['jsparams']['ans']??[])===$values,'Unexpected released answers');
    rulerCheck(stemStudioCheckScoring($DBH,$q,$compiled)===$count,'Native correct and empty checks failed');
    $post=$_POST;
    foreach ($values as $i=>$value) {
        rulerCheck(stemStudioPlain($responses[$i])===($i%2?'mm':'cm'),'Missing printed unit');
        $_POST['qn'.(1000+$i)]=$value;
    }
    $_POST['qn1000']=(string)((float)$values[0]+0.01);
    $_POST['qn1003']=(string)((float)$values[3]-0.01);
    $raw=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'];
    $_POST=$post;
    foreach ($values as $i=>$value)
        rulerCheck((int)$raw[$i]===($i===0 || $i===3 ? 0 : 1),'Incorrect exact grade for field '.$i);
}

$d=['nodes'=>['zero'=>[10,130],'end'=>[310,130]],'scales'=>[
    ['start'=>0,'end'=>3,'minor'=>0.1,'major'=>1,'from'=>'zero','to'=>'end']]];
foreach ([65,189,310] as $i=>$x) {
    $d['labels'][]=['text'=>'cm','at'=>[$x,20]];
    $d['labels'][]=['text'=>'mm','at'=>[$x,40]];
    $d['nodes']['stem'.$i]=[$x,60];
    $d['nodes']['a'.$i]=[$x-5,110];
    $d['nodes']['b'.$i]=[$x+5,110];
    $d['nodes']['tip'.$i]=[$x,127];
    $d['segments'][]=['from'=>'stem'.$i,'to'=>'tip'.$i];
    $d['paths'][]=['kind'=>'polyline','nodes'=>['a'.$i,'b'.$i,'tip'.$i,'a'.$i],'fill'=>'#000000'];
}
foreach (range(1,3) as $n) $d['labels'][]=['text'=>(string)$n,'at'=>[10+100*$n,150]];
$d['paths']=array_reverse($d['paths']);
$key="Left to right:\n1. 0.6 cm; 6 mm\n2. 1.8 cm; 18 mm\n3. 3.0 cm; 30 mm";
$base=['type'=>'essay','worksheetImport'=>true,'points'=>1,'verified'=>true,'answerVerified'=>true,
    'sourceCheck'=>['version'=>1],'answerCheck'=>'blind','answerSeal'=>'old',
    'prompt'=>'Use the metric ruler. Choose the closest millimeter marking. If the arrow falls exactly halfway in '.
        'between two marks, use the next highest millimeter mark. Write the length from the zero edge to each arrow in both cm and mm.',
    'referenceKey'=>$key,'diagram'=>['id'=>'ruler-reading','alt'=>'Three arrows above a ruler.','source'=>'geometry-diagram',
        'params'=>['diagram'=>json_encode($d)]]];
rulerTest($base,['0.6','6','1.8','18','3.0','30']);
foreach (['','Left to right:',str_replace('1.8','1.7',$key),str_replace('18 mm','17 mm',$key),
    str_replace('1.8 cm; 18 mm','1.7 cm; 17 mm',$key),str_replace('1.8 cm','1.8 mm',$key),
    str_replace('3. 3.0','2. 3.0',$key),str_replace('0.6 cm; 6 mm','0.5 cm; 5 mm',$key),
    str_replace('Left to right','Right to left',$key),$key."\n4. 3.1 cm; 31 mm"] as $bad) {
    $q=['referenceKey'=>$bad]+$base;
    rulerCheck(!stemStudioRecoverRuler($q) && $q['type']==='essay' && $q['referenceKey']===$bad &&
        !$q['answerVerified'] && !$q['verified'] && !isset($q['answerSeal']) && !isset($q['table']),'Bad key accepted');
    $again=$q;
    rulerCheck(!stemStudioRecoverRuler($again) && $q===$again,'Warning was duplicated');
}
foreach (['labels','segments','paths','scales'] as $field) {
    $q=$base;
    $broken=$d;
    array_pop($broken[$field]);
    $q['diagram']['params']['diagram']=json_encode($broken);
    rulerCheck(!stemStudioRecoverRuler($q) && !$q['verified'] && !isset($q['table']),'Incomplete diagram accepted');
}
foreach ([['approved'=>true],['worksheetImport'=>false],['type'=>'string'],['rubric'=>'Teacher rubric'],
    ['pin'=>['x'=>10,'y'=>20]],['parts'=>[]],['prompt'=>'Measure each arrow in mm only.']] as $protected) {
    $q=$before=$protected+$base;
    rulerCheck(!stemStudioRecoverRuler($q) && $q===$before,'Changed existing teacher work');
}
if (isset($argv[1])) {
    $items=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR);
    rulerTest($items[2928][0],['0.5','5','2.1','21','3.7','37','5.3','53','7.1','71','8.8','88','10.4','104','11.5','115','13.1','131','15.0','150']);
}
echo "$checks ruler checks passed\n";
