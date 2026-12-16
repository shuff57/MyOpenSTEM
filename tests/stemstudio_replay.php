<?php
// Use only on a disposable installation. Replaying figures creates question images.
if (PHP_SAPI !== 'cli') exit;
$corpus = realpath($argv[1] ?? '');
if ($argc !== 2 || !$corpus || !is_dir($corpus)) {
    fwrite(STDERR, "Pass the Round 61 documents directory.\n");
    exit(2);
}
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';
$total=$pics=$correct=$pages=$editable=0;
foreach(glob($corpus . '/*/store/trace.json') as $f) {
 $trace=json_decode(file_get_contents($f),true,100,JSON_THROW_ON_ERROR);
 $pages+=count($trace['pages']);
 $draft=stemStudioConvertTrace(dirname($f),$trace,'Replay');
 foreach ($draft['questions'] as &$item) {
  $total++;
  if(isset($item['diagram'])) $pics++;
  if(isset($item['diagram']['source'])) $editable++;
  // Exercise native rendering only. This does not assess answer correctness.
  $item['approved']=true;
 }
 unset($item);
 foreach (stemStudioCheckDraft($DBH,$draft,true) as $check) {
  if(isset($check['error']))echo basename(dirname($f,2)).' '.$check['index'].' '.$check['error']."\n";
  else $correct++;
 }
}
echo json_encode(compact('pages','total','pics','editable','correct')) . PHP_EOL;

verifyStudio($pages===45 && $total===353 && $editable===119 && $correct===$total, 'Round 61 replay mismatch');
