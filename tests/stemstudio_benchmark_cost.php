<?php
// Run in a disposable installation configured with the same model settings as
// production. The student PDF directory must not contain any publisher keys.
if (PHP_SAPI!=='cli') exit;
if ($argc!==5 || $argv[1]!=='--live') {
    fwrite(STDERR,"Usage: php tests/stemstudio_benchmark_cost.php --live MANIFEST STUDENT_DIR NEW_RESULTS_DIR\n");
    exit(2);
}
$docs = json_decode(file_get_contents($argv[2]),true,64,JSON_THROW_ON_ERROR);
$source = realpath($argv[3]);
if (!$docs || !$source || !mkdir($argv[4],0700)) exit(2);
$root = realpath($argv[4]);
require_once __DIR__.'/stemstudio_benchmark_inputs.php';
studioBenchmarkInputs($docs,$source);
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudiocost.php';
$bad = false;
foreach ($docs as $doc) {
    $id = $doc['id'];
    $CFG['GEN']['stem_import_usage_dir'] = "$root/$id";
    try {
        $draft = stemStudioConvertDocument(studioBenchmarkUpload($doc,$source),$id);
    } catch (Throwable $error) {
        $bad = true;
        fwrite(STDERR,"Failed to convert $id\n");
    }
    $files = glob("$root/$id/*.jsonl");
    if (count($files)!==1) throw new RuntimeException("Missing or duplicate usage for $id");
    $row = stemStudioImportCost($files[0]);
    echo json_encode(['worksheet'=>$id]+$row,JSON_THROW_ON_ERROR)."\n";
    if ($row['issues'] || !$row['success']) $bad = true;
}
exit($bad ? 1 : 0);
