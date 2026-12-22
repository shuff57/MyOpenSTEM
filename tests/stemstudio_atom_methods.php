<?php
// Synthetic atom-count exercises. Only the teacher sees the worked keys.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('a',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function atomCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

$mismatch=_('Check the part labels and missing answers. The private reference could not be matched in order.');
$parts=$lines=[];
$entries=['24.305 g Mg','0.40 mol CO₂','0.50 mol NaCl','0.1 mol N₂','4.0026 g He'];
$weights=[0.11,0.22,0.36,0.14,0.17];
$keys=['(24.305 g ÷ 24.305 g/mol)Nₐ = 6.022 × 10²³ Mg atoms',
    '(0.40 mol)Nₐ(3 atoms/molecule) = 7.2 × 10²³ atoms total',
    '(0.50 mol)Nₐ(2 atoms/formula unit) = 6.0 × 10²³ atoms total',
    '(0.1 mol)Nₐ(2 atoms/molecule) = 1 × 10²³ atoms total',
    '(4.0026 g ÷ 4.0026 g/mol)Nₐ = 6.022 × 10²³ He atoms'];
foreach ($entries as $i=>$entry) {
    $label=chr(97+$i).'. ';
    $parts[]=['type'=>'essay','points'=>$weights[$i],'prompt'=>$label.$entry];
    $lines[]=$label.$keys[$i];
}
$method='Using Nₐ = 6.022 × 10²³ particles/mol:';
$body=implode("\r\n",$lines);
$q=['type'=>'multipart','worksheetImport'=>true,'points'=>1,'parts'=>$parts,
    'prompt'=>'Calculate the number of atoms in the samples.',
    'referenceKey'=>$method."\r\n\r\n".$body,'sourceWarning'=>"Keep this warning. $mismatch"];
stemStudioRecordCheck($q,'blind');
$draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
atomCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeated repair changed the draft');
$item=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
atomCheck($item['referenceKey']===$q['referenceKey'] && $item['points']===1,'Lost method, work or total');
foreach ($parts as $i=>$part) {
    atomCheck($item['parts'][$i]===($part+['referenceKey'=>$keys[$i]]),'Incorrect key, prompt or weight');
}
atomCheck(!$item['verified'] && !$item['answerVerified'] && !isset($item['answerSeal']) &&
    !isset($item['answerCheck']) && !str_contains($item['sourceWarning'],$mismatch) &&
    str_contains($item['sourceWarning'],'Keep this warning.'),'Stale warning, lost warning or approval');
try {
    stemStudioCompileQuestion($item,true);
    throw new RuntimeException('Missing approval gate');
} catch (InvalidArgumentException $e) {
    atomCheck(str_contains($e->getMessage(),'approve'),'Wrong rejection');
}
$compiled=stemStudioCompileQuestion(['approved'=>true]+$item,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
atomCheck(empty($student['errors']) && count(stemStudioWrittenParts($student))===5 &&
    array_map('floatval',$student['weights'])===$weights,'Written fields or original weights lost');
atomCheck(!preg_match('~Nₐ|6\.022|particles/mol|atoms total|atoms/(?:molecule|formula unit)~u',
    json_encode($student,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),'Method or answer exposed');

$variant=['referenceKey'=>"Using N_A = 6.022 x 10^23 particles / mol\n".
    str_replace($keys[2],'6.0 × 10²³ atoms',$body)]+$q;
stemStudioRecoverResponseKeys($variant);
atomCheck(count(array_column($variant['parts'],'referenceKey'))===5 &&
    $variant['parts'][2]['type']==='essay','Do not auto-score an unsupported atom total');
foreach ([$method.' b. hidden answer'."\n".$body, "Using the table:\n".$body,
    str_replace('10²³','10²⁴',$method)."\n".$body, "$method\n$method\n$body",
    "$method\n".str_replace('c. ','d. ',$body), "$method\n".str_replace($lines[3],'',$body),
    "$method\n".str_replace($lines[2],$lines[2].' (d) another result',$body)] as $key) {
    $bad=['referenceKey'=>$key]+$q;
    stemStudioRecoverResponseKeys($bad);
    atomCheck($bad['parts']===$parts && !$bad['verified'] && !isset($bad['answerSeal']) &&
        substr_count($bad['sourceWarning'],$mismatch)===1,'Do not shift a malformed key');
}
foreach ([['approved'=>true],['bestOf'=>3],['variants'=>'x,2'],['prompt'=>'Calculate the mass.']] as $change) {
    $other=$change+$q;
    stemStudioRecoverResponseKeys($other);
    atomCheck($other['parts']===$parts,'Do not rewrite approved, optional or unrelated work');
}
echo "$checks atom method and written-key checks passed\n";
