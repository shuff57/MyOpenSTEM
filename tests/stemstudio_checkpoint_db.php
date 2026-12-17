<?php
// CLI, configured test install. Use a temporary table that shadows the
// application table for this connection. Never touch existing teacher records.
if (PHP_SAPI!=='cli') exit(2);
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
$DBH->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$schema=$DBH->query('SHOW CREATE TABLE imas_stemstudio')->fetchColumn(1);
if (!str_starts_with($schema,'CREATE TABLE ')) throw new RuntimeException('Missing studio table');
$DBH->exec('CREATE TEMPORARY TABLE '.substr($schema,strlen('CREATE TABLE ')));
function checkpointCheck($ok) { if (!$ok) throw new RuntimeException('Checkpoint check failed'); }
$job=['state'=>'running','started'=>time(),'title'=>'Test','fingerprint'=>'fixed'];
$save=fn($rev,$data)=>stemStudioSave($DBH,42,10,'lastImport',$rev,$data)['revision'];
$load=fn()=>stemStudioLoad($DBH,42,10,'lastImport');
$revision=$save(0,$job);
$draft=['questions'=>[['type'=>'essay','prompt'=>'Explain the plot','worksheetImport'=>true,'approved'=>true,'verified'=>true,'answerSeal'=>'stale']]];
foreach (['answers','verification','source'] as $stage) {
    if ($stage==='verification') $draft['questions'][0]['referenceKey']='Sample';
    $job=stemStudioCheckpoint($job,$stage,$draft);
    $revision=$save($revision,$job);
    $loaded=$load();
    checkpointCheck($loaded['revision']===$revision && $loaded['document']===$job);
    checkpointCheck(stemStudioImportProgress($job)['keys']===($stage==='answers'?0:1));
    checkpointCheck(stemStudioLoad($DBH,42,11,'lastImport')['document']===null);
}
$job['state']='failed';
$revision=$save($revision,$job);
$partial=$load()['document'];
$q=$partial['draft']['questions'][0];
checkpointCheck(!$q['verified'] && !$q['approved'] && !isset($q['answerSeal']) && $q['referenceKey']==='Sample');
checkpointCheck(stemStudioImportRetryPlan($partial,'fixed')===null);
try { $save($revision-1,$draft); throw new Exception('Stale overwrite'); }
catch (StemStudioConflict $e) {}
checkpointCheck($load()['document']===$partial);
echo "Checkpoint recovery, isolation and revision checks passed\n";
