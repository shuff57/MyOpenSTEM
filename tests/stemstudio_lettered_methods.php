<?php
// Synthetic worksheet keys with shared method lines. No upload or model.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('v',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function methodCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
$mismatch=_('Check the part labels and missing answers. The private reference could not be matched in order.');
$parts=$lines=$answers=[];
foreach (['K','Ag','Zn','Mg','Ni'] as $i=>$symbol) {
    $label=chr(97+$i).'. ';
    $parts[]=['type'=>'essay','points'=>1,'prompt'=>$label.'2 mol of '.$symbol];
    $answers[]=$answer='Private calculation for sample '.($i+1).' with '.$symbol;
    $lines[]=$label.$answer;
}
$formula='Formula: m = n × M';
$body=implode("\r\n\r\n",$lines);
$q=['type'=>'multipart','worksheetImport'=>true,'points'=>5,'parts'=>$parts,
    'prompt'=>'Derive each result. Show your work and use two significant figures.',
    'referenceKey'=>$formula."\r\n  \r\n".$body,'sourceWarning'=>"Keep the drawing. $mismatch Verify rounding."];
stemStudioRecordCheck($q,'blind');
$before=$q;
$draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
methodCheck($draft===stemStudioRecoverWorksheetFields($draft),'Recovery must be idempotent');
$q=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
methodCheck($q['referenceKey']===$before['referenceKey'] && array_column($q['parts'],'referenceKey')===$answers,
    'Preserve the parent method, ordered keys and private work');
methodCheck(str_starts_with($q['sourceWarning'],'Keep the drawing. Verify rounding.') &&
    !str_contains($q['sourceWarning'],$mismatch) && !$q['verified'] && !isset($q['answerSeal']),'Stale warning or approval');
try {
    stemStudioCompileQuestion($q,true);
    throw new RuntimeException('Assigning without teacher review');
} catch (InvalidArgumentException $e) {
    methodCheck(str_contains($e->getMessage(),'approve'),'Wrong assignment gate');
}
$view=stemStudioRender($DBH,stemStudioCompileQuestion(['approved'=>true]+$q,true),7,true,false);
methodCheck(empty($view['errors']) && count(stemStudioWrittenParts($view))===5 &&
    !preg_match('/Private calculation|Formula:/',json_encode($view)),'Written fields or private key exposure');

$method='For particles, n = N / (Avogadro constant). For mass, n = m / M.';
foreach ([$formula,$method,'Use the appropriate molar mass.'] as $heading) {
    methodCheck(stemStudioLetteredKeyLines($heading."\n\n".$body)===$lines,'Recognized shared method');
}
foreach (["Other notes\n".$body,"Formula: unknown\n".$body,"Formula: m = n M a. hidden answer\n".$body,
    $formula."\n".$formula."\n".$body,$formula."\n".str_replace('c. ','b. ',$body),
    $formula."\n".str_replace($lines[1],'',$body),$formula."\n".$body."\nf. Additional key"] as $reference) {
    $bad=['referenceKey'=>$reference]+$before;
    stemStudioRecoverResponseKeys($bad);
    methodCheck($bad['parts']===$parts && substr_count($bad['sourceWarning'],$mismatch)===1 &&
        !$bad['verified'] && !isset($bad['answerSeal']),'Do not shift or silently skip unmatched references');
}
foreach (['$2.75 \times 10^{19}$ atoms'=>['2.75e19','atoms'],
    '\(8.12 \cdot 10^{-9}\) g'=>['8.12e-9','g'],
    '$1.20 \times 10^{4}$ molecules'=>['1.20e4','molecules']] as $text=>$expected) {
    $parsed=stemStudioLetteredQuantity($text);
    methodCheck([$parsed['number'],$parsed['unit']]===$expected,'Incorrect printed power or unit');
}
foreach (['$1.1 \times 10^{31}$ g','$1.1 \times 10^{3+1}$ mol','$1.1 \times 10^{8} g',
    '$1.1 \times 10^{3}$ litres','1.1 × 10² + 0 mol'] as $bad) {
    methodCheck(stemStudioLetteredQuantity($bad)===null,'Unsupported quantity accepted');
}
$mixed=['type'=>'multipart','worksheetImport'=>true,'points'=>4,'prompt'=>'Calculate the number of particles.',
    'referenceKey'=>$formula."\n\na. 6.022 × 10²³ molecules\nb. 6.022 × 10²³ formula units\nc. 8.11 × 10²³ molecules\nd. 6.022 × 10²³ molecules"];
foreach (['a. 1mol of NaCl','b. +1 mol of NaCl','c. +1 mol of NH₃','d. 12 atoms of Ar'] as $row)
    $mixed['parts'][]=['type'=>'essay','points'=>1,'prompt'=>$row];
stemStudioRecoverResponseKeys($mixed);
methodCheck(array_column($mixed['parts'],'type')===['essay','number','essay','essay'] &&
    count(array_column($mixed['parts'],'referenceKey'))===3 && !$mixed['verified'],
    'Always check particle type, given quantity and independent conversion before scoring');
echo "$checks shared worksheet method and quantity checks passed\n";
