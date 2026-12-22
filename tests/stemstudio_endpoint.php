<?php
// CLI-only, disposable test worker. No database, site credentials or teacher data.
if (PHP_SAPI!=='cli' || $argc!==3) exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
const STUDIO_TEST_RELAY=true;
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/quickassessmentquestions.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$CFG['GEN']['stem_worksheet_vision']=getenv('STUDIO_VISION')?:StemStudioWorksheetModels::VISION;
$CFG['GEN']['stem_worksheet_sonnet']=getenv('STUDIO_HYBRID')==='1';
$CFG['GEN']['stem_worksheet_terra_primary']=getenv('STUDIO_PRIMARY_TERRA')==='1';
$imasroot='';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
if (!mkdir($argv[2],0700)) exit(2);
$CFG['GEN']['stem_import_usage_dir']=$argv[2].'/usage';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$checkpoint=static function (string $stage,array $draft) use ($argv) {
    $path=$argv[2].'/checkpoint.json';
    $snapshot=stemStudioCheckpoint([],$stage,$draft);
    foreach ($snapshot['draft']['questions'] as $q) {
        if (empty($q['diagram'])) continue;
        $image=stemStudioFigurePath($q['diagram']['id']);
        $to=$argv[2].'/'.basename($image);
        if (!is_file($to) && !copy(dirname(__DIR__).$image,$to)) throw new RuntimeException('Missing recovery figure');
    }
    $json=json_encode($snapshot,JSON_THROW_ON_ERROR);
    if (file_put_contents($path.'.tmp',$json)!==strlen($json) || !rename($path.'.tmp',$path)) {
        throw new RuntimeException('Checkpoint write failed');
    }
};
$draft=stemStudioConvertDocument(['checkpoint'=>$checkpoint,'type'=>'document','bytes'=>file_get_contents($argv[1])],'Benchmark');
foreach ($draft['questions'] as $q) {
    if (isset($q['diagram'])) {
        $path=stemStudioFigurePath($q['diagram']['id']);
        if (!copy(dirname(__DIR__).$path,$argv[2].'/'.basename($path))) throw new RuntimeException('Missing figure');
    }
}
file_put_contents($argv[2].'/draft.json',json_encode($draft,JSON_THROW_ON_ERROR));
$saved=stemStudioNormalizeDraft(json_decode(file_get_contents($argv[2].'/draft.json'),true,80,JSON_THROW_ON_ERROR));
if (array_column($saved['questions'],'verified')!==array_column($draft['questions'],'verified')) {
    throw new RuntimeException('Verification changed during save and reload');
}
foreach ($saved['questions'] as $q) {
    if ($q['verified']) stemStudioCompileQuestion($q,true);
}
require_once __DIR__.'/stemstudio_first_native.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$report=stemStudioFirstNative($DBH,$saved,hash_file('sha256',$argv[2].'/draft.json'));
$json=json_encode($report,JSON_THROW_ON_ERROR);
if (file_put_contents($argv[2].'/native.json',$json)!==strlen($json))
    throw new RuntimeException('Missing first-pass engine report');
echo count($draft['questions'])." questions, ".count(array_filter(array_column($draft['questions'],'verified')))." locally verified\n";
