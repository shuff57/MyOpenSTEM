<?php
// Offline CLI. Mount a disposable assessment/qimages and a new output directory.
// Input and output are separate so a stale render cannot satisfy a failed case.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/quickassessmentquestions.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

function replayStudentFigure(array $row, string $output): array {
    $prompt = $row['prompt']??'';
    if (!is_string($prompt) || trim($prompt)==='') throw new InvalidArgumentException('Missing prompt');
    $spec = $row['figure']??[];
    $id = stemStudioRenderFigure($spec);
    $path = __DIR__.'/..'.stemStudioFigurePath($id);
    $draft = stemStudioWorkspace(function($workspace) use($path,$prompt,$spec) {
        mkdir("$workspace/media");
        if (!copy($path,"$workspace/media/art.png")) throw new RuntimeException('Cannot stage image');
        $question = ['stem'=>$prompt, 'kind'=>['Short'=>['sample'=>'']],
            'image'=>['file'=>'media/art.png'],'figure'=>$spec];
        $page = ['page'=>1,'warnings'=>[],'questions'=>[$question]];
        return stemStudioConvertTrace($workspace,['pages'=>[$page]],'Offline test');
    });
    $item = json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR)['questions'][0];
    $diagram = $item['diagram'];
    if ($diagram['id']!==$id || $diagram['source']!==$spec['id'] ||
        stemStudioRenderFigure(['id'=>$diagram['source'],'params'=>$diagram['params']])!==$id) {
        throw new RuntimeException('Figure changed on reload');
    }
    $html = stemStudioFigureHtml($item,['text'=>encodeQuickQuestionText($item['prompt'])]);
    if (!str_contains($html,$id) || trim($item['prompt'])==='') throw new RuntimeException('Missing student content');
    if (!copy($path,$output.'/'.$row['png'])) throw new RuntimeException('Cannot export student figure');
    return ['sha256'=>hash_file('sha256',$path),'studentHtml'=>str_replace(stemStudioFigurePath($id),$row['png'],$html)];
}

$imasroot = '';
if ($argc!==3 || !is_file($argv[1]) || !is_dir($argv[2]) || count(scandir($argv[2]))!==2) {
    fwrite(STDERR,"Pass attempts.json and an empty output directory.\n");
    exit(2);
}
$input = file_get_contents($argv[1]);
$rows = json_decode($input,true,80,JSON_THROW_ON_ERROR);
if (!is_array($rows) || !array_is_list($rows) || !$rows) throw new InvalidArgumentException('Expected a nonempty attempt list');
$seen = $results = [];
$errors = 0;
foreach ($rows as $row) {
    $name = $row['id']??'';
    if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_-]{1,90}$/D',$name) ||
        isset($seen[$name]) || ($row['png']??'')!==$name.'.png') throw new InvalidArgumentException('Invalid case ID or PNG');
    $seen[$name] = true;
    try {
        $results[] = ['id'=>$name]+replayStudentFigure($row,$argv[2]);
    } catch (Throwable $e) {
        $results[] = ['id'=>$name,'error'=>$e->getMessage()];
        $errors++;
    }
}
$report = ['attemptsSha256'=>hash('sha256',$input),
    'engineSha256'=>hash_file('sha256',dirname(STEM_STUDIO_ENGINE).'/engine'),'cases'=>$results];
if (file_put_contents($argv[2].'/replay.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))===false) exit(2);
echo count($rows)." cases, $errors failures\n";
exit($errors ? 1 : 0);
