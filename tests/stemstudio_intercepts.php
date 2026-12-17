<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
function stemStudioModelReady($task) {return true;}
function stemStudioModelSettings() {return ['document'=>['hint'=>['provider'=>'claude','model'=>'a'],'draft'=>['provider'=>'claude','model'=>'b']]];}
function checkIntercept($ok) {if (!$ok) throw new RuntimeException('Intercept check failed');}
foreach (['-x + 4'=>'-1','x + 4'=>'1','2/3x + 4'=>'2/3'] as $eq=>$m) {
    $q=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Find the slope and y-intercept of each line. y = '.$eq,
        'sourceWarning'=>'checked','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],'referenceKey'=>"Slope: $m; y-intercept: (0, 4)."];
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $saved=json_decode(json_encode($draft['questions'][0]),true);
    checkIntercept($saved['verified'] && stemStudioVerification($saved));
    foreach (['prompt'=>$q['prompt'].' Explain.','referenceKey'=>"Slope: $m; y-intercept: (0, 5).",'diagram'=>[],'slopeConflict'=>true] as $field=>$bad) {
        checkIntercept(!stemStudioSlopeInterceptMatches([$field=>$bad]+$q));
    }
    unset($saved['sourceCheck']);
    checkIntercept(!stemStudioVerification($saved));
}
echo "Signed intercept verification passed\n";
