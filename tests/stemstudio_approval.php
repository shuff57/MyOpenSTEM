<?php
// No network, provider keys or database required.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
function stemStudioModelReady($task) {return true;}
function stemStudioModelSettings() {
    return ['document'=>['hint'=>['provider'=>'claude','model'=>'a'],'draft'=>['provider'=>'claude','model'=>'b']]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images) {
    global $mode;
    if ($mode==='timeout') throw new RuntimeException();
    $row=['index'=>0,'matches'=>true,'supported'=>true,'clean'=>true,'evidence'=>'The exact prompt appears above a blank answer line.'];
    if ($mode==='duplicate') return ['results'=>[$row,$row]];
    if ($mode==='foreign') $row['index']=9;
    if ($mode==='empty') $row['evidence']='';
    if ($mode==='malformed') $row['clean']='true';
    if (isset($row[$mode])) $row[$mode]=false;
    return ['results'=>[$row]];
}
function checkApproval($ok,$why) {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    $checks++;
}
$checks=0;
$base=['type'=>'essay','prompt'=>'Identify this element.','worksheetImport'=>true,'sourcePage'=>1,
    'title'=>'Page 1 · 1','referenceKey'=>'Gold','sourceWarning'=>'No answer was supplied. Verify the prompt and add a key or use manual grading.'];
$source=['label'=>'1','index'=>0,'question_index'=>0,'status'=>'saved','figure'=>'none'];
$page=['page'=>1,'items'=>[$source],'questions'=>[[]]];
function checkImport($item,$page,$pages=[1=>__FILE__]) {
    $draft=['questions'=>[$item]];
    stemStudioCheckSources($draft,['pages'=>[$page]],$pages);
    return $draft['questions'][0];
}
$mode='pass';
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),'No answer check');
stemStudioRecordCheck($base,'blind');
foreach (['timeout','duplicate','foreign','empty','malformed','matches','supported','clean'] as $mode) {
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),$mode);
}
$mode='pass';
$ok=checkImport($base,$page);
checkApproval($ok['verified'] && stemStudioVerifiedArithmetic($ok) && $ok['sourceWarning']===$base['sourceWarning'],'Signed source');
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page,[])),'Missing scan');
foreach (['sourceCheck','answerSeal','referenceKey','diagram','prompt','sourcePage','sourceWarning'] as $field) {
    $changed=$ok;
    $changed[$field]='edit';
    checkApproval(!stemStudioVerifiedArithmetic($changed),$field);
}
foreach ([['reason'=>'lost'],['figure_review'=>['cropped']],['label'=>'2'],['status'=>'skipped'],['figure'=>'attached']] as $change) {
    $bad=$page;
    $bad['items']=[$change+$source];
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$bad)),'Unreliable source');
}
$page['items'][]=['status'=>'skipped'];
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),'Missing exercise');
array_pop($page['items']);
foreach (['Unknown warning','Missing source exercises. Check this page before approving.',
    'This question refers to an earlier image. Attach the correct figure before assigning.'] as $warning) {
    $bad=$base;
    $bad['sourceWarning'].=' '.$warning;
    stemStudioRecordCheck($bad,'blind');
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($bad,$page)),'Unresolved warning');
}
$shape=['start'=>[0,0],'segments'=>[[[1,0],[2,1],[2,2]],[[1,2],[0,1],[0,0]],
    [[0,-1],[-1,-2],[-2,-2]],[[-2,-1],[-1,0],[0,0]]]];
function polarTest($shape) {
    return stemStudioPolarLobes(['diagram'=>['source'=>'polar-grid','params'=>['rmax'=>4,
        'curve_beziers'=>json_encode(['paths'=>[$shape]])]]]);
}
checkApproval(polarTest($shape)['quadrants']==='I and III','Symmetric lobes');
$shape['segments'][0][1]=[3,1];
checkApproval(polarTest($shape)===null,'Asymmetric controls');
$shape['segments'][0][1]=[-2,1];
$shape['segments'][3][0]=[2,-1];
checkApproval(polarTest($shape)===null,'Crossed quadrants');
echo "$checks approval checks passed\n";
