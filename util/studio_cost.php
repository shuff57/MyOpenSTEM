<?php
// CLI only. Read private event logs without exposing requests or model replies.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/stemstudiocost.php';
$dir = $argv[1]??dirname(__DIR__).'/privfilestore/worksheet-usage';
$month = $argv[2]??'';
if (!is_dir($dir) || !preg_match('/^(?:[0-9]{6})?$/D',$month)) {
    fwrite(STDERR,"Usage: php util/studio_cost.php DIRECTORY [YYYYMM]\n");
    exit(2);
}
$files = glob($dir.'/'.$month.'*.jsonl');
if (!$files) { fwrite(STDERR,"No worksheet usage found.\n"); exit(2); }
$partial = false;
foreach ($files as $path) {
    $row = stemStudioImportCost($path);
    echo json_encode(['import'=>basename($path,'.jsonl')]+$row, JSON_THROW_ON_ERROR)."\n";
    if ($row['issues']) $partial = true;
}
exit($partial ? 1 : 0);
