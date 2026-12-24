<?php
// Offline replay of the private correction log. For every confirmed case: does
// the corrected question still compile, and does its own key still grade as
// correct? No model is called.
//
//   php tests/correction_replay.php /path/to/worksheet-corrections
//
// This checks the compiler and grader only. It does NOT show that the importer
// no longer makes the mistake: only importing the page again does that (see
// tests/correction_export.php). Figures kept with the cases are copied into
// assessment/qimages, so run it in a disposable copy of the app.
if (PHP_SAPI!=='cli') exit(2);
if ($argc!==2) {
    fwrite(STDERR,"Usage: php tests/correction_replay.php LOG_FOLDER\n");
    exit(2);
}
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiofix.php';
require_once __DIR__.'/correction_cases.php';
$CFG['GEN']['filesigsecret']=[bin2hex(random_bytes(32))];
$dir=rtrim($argv[1],'/');
$cases=correctionTruth($dir);
$totals=['compiles and grades'=>0,'fails'=>0,'figure missing'=>0];
foreach ($cases as $case) {
    $item=stemStudioFixStrip($case['after']);
    $missing=false;
    foreach (correctionFigureIds($item) as $id) {
        $target=__DIR__."/../assessment/qimages/$id.png";
        if (is_file($target)) continue;
        if (!is_file("$dir/figures/$id.png") || !@copy("$dir/figures/$id.png",$target)) $missing=true;
    }
    $detail='';
    if ($missing) $status='figure missing';
    else {
        try {
            $check=stemStudioCheckDraft($DBH,['title'=>'Replay','questions'=>[stemStudioPrivatePreviewItem($item)]],true)[0];
            $status=isset($check['error']) ? 'fails' : 'compiles and grades';
            $detail=$check['error']??'';
        } catch (Throwable $error) {
            $status='fails';
            $detail=$error->getMessage();
        }
    }
    ++$totals[$status];
    echo $case['id'],' ',$case['kind'],' ',$status,$detail==='' ? '' : ": $detail","\n";
}
echo count($cases),' confirmed cases: ',$totals['compiles and grades'],' compile and grade, ',$totals['fails'],' fail, ',
    $totals['figure missing'],' with a missing figure.',"\n";
echo "This does not show the importer has stopped making these mistakes; only a new import does.\n";
exit($totals['fails'] || $totals['figure missing'] ? 1 : 0);
