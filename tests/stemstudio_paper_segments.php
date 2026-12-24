<?php
// Real native assignment and portable print data with synthetic prompts only.
// Run normally and with php -d disable_functions=imagecreate,imagepng to test text-only delivery.
// --sheet-json emits the validated assignment for browser print checks.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../filter/filter.php';

$checks = 0;
function checkPrint(bool $ok, string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}

// Only the SQLite columns read by AssessInfo and the question engine.
$courseenddate = 2000000000;
$DBH->exec("CREATE TABLE imas_assessments (
    id INT, courseid INT, name TEXT, ver INT, eqnhelper INT, showtips INT, enddate INT, defattempts INT,
    defpenalty TEXT, defregenpenalty TEXT, displaymethod TEXT, submitby TEXT, defregens INT, showans TEXT,
    minscore INT, timelimit INT, overtime_grace INT, noprint INT, intro TEXT, extrefs TEXT, msgtoinstr INT,
    posttoforum INT, ptsposs INT, reviewdate INT, password TEXT, allowlate INT, LPcutoff INT, showwork INT,
    avail INT, shuffle INT, itemorder TEXT);
    CREATE TABLE imas_questions (
    id INT, assessmentid INT, questionsetid INT, points INT, attempts INT, penalty TEXT, regen INT,
    showans TEXT, showhints INT, showwork INT, partpoints TEXT);
    CREATE TABLE imas_questionset (
    id INT, description TEXT, qtype TEXT, qtext TEXT, control TEXT, qcontrol TEXT, answer TEXT, solution TEXT,
    solnopts INT, hasimg INT, a11yalttype INT, a11yalt INT, solutionopts INT, lastmoddate INT);
    INSERT INTO imas_assessments VALUES (
    1,1,'Reading line graphs',2,0,0,2000000000,1,'0','0','full','by_question',1,'never',0,0,0,0,
    'Read each question.','',0,0,10,0,'',0,0,0,0,6,'[1,2]')");

function paperSegments(array $items, int $version): array {
    global $DBH;
    $DBH->exec('DELETE FROM imas_questions; DELETE FROM imas_questionset');
    foreach ($items as $i => $item) {
        $q = stemStudioCompileQuestion($item, true);
        $DBH->prepare("INSERT INTO imas_questions VALUES (?,1,?,?,1,'0',1,'N',0,0,NULL)")
            ->execute([$i+1,$i+1,$item['points']]);
        $DBH->prepare("INSERT INTO imas_questionset VALUES (?,'PRIVATE KEY',?,?,?,'','','',0,0,0,0,0,0)")
            ->execute([$i+1,$q['type'],$q['text'],$q['control']]);
    }
    $before = $_SESSION['graphdisp'];
    $sheet = stemStudioWorksheetSeed($DBH,1,1,$version);
    checkPrint(!isset($GLOBALS['stemStudioPaperGraph']) && $_SESSION['graphdisp'] === $before, 'Paper mode leaked');
    $reopened = stemStudioValidateWorksheet(json_decode(json_encode($sheet,JSON_THROW_ON_ERROR),true));
    checkPrint($sheet === $reopened && $sheet === stemStudioWorksheetWithTex($reopened,true), 'Unstable portable sheet');
    return $reopened;
}

$many = ['type'=>'figurepoints', 'prompt'=>'When does the height increase?', 'labels'=>'WQTY', 'points'=>5,
    'graph'=>['mode'=>'segments','pick'=>'many',
        'x'=>['label'=>'Time (hr)','min'=>0,'max'=>3,'step'=>1,'divisions'=>4],
        'y'=>['label'=>'Height (cm)','min'=>0,'max'=>4,'step'=>1,'divisions'=>2],
        'vertices'=>[[0,0],[1,2],[2,2],[3,4]]],
    'targets'=>[[1,17],[3,83]], 'scoring'=>'segment'];
$one = ['prompt'=>'When is the height constant?', 'points'=>2,
    'graph'=>['pick'=>'one']+$many['graph'], 'scoring'=>'all','targets'=>[[2,1]]] + $many;
$sheet = paperSegments([$many,$one],0);
$gd = function_exists('imagecreate') && function_exists('imagepng');
checkPrint(array_column($sheet['questions'],'key') === ['WQ,TY','QT'], 'Teacher keys changed');
checkPrint(array_column($sheet['questions'],'points') === [5.0,2.0], 'Points changed');
checkPrint(count($sheet['figures'] ?? []) === (int)$gd, 'Same public graph should need only one PNG');
$coordinates = 'W (0, 0), Q (1, 2), T (2, 2), Y (3, 4)';
foreach ([$many,$one] as $i => $item) {
    $q = $sheet['questions'][$i];
    $html = $q['html'];
    $text = stemStudioPlain($html);
    foreach ([$item['prompt'],'Time (hr) from 0 to 3 in steps of 0.25','Height (cm) from 0 to 4 in steps of 0.5',
        $coordinates,'Either direction',$i ? 'Choose one segment' : 'Choose all matching segments'] as $required) {
        checkPrint(str_contains($text,$required), 'Missing on paper '.$required);
    }
    checkPrint(str_contains($text,'Separate pairs with commas') === !$i, 'Wrong selection instructions');
    checkPrint($q['title'] === '' && !preg_match('~(?:PRIVATE|WQ|QT|TY|goals?|targets?|initstack|<script|<input|<canvas|<button|<select)~', $html)
        && substr_count($text,'__________') === 1, 'Key, control or missing answer line');
    if ($gd) {
        $id = array_key_first($sheet['figures']);
        checkPrint(substr_count($html,'<img') === 1 && str_contains($html,'#stem-worksheet-figure-'.$id)
            && str_contains($html,'alt="Line graph.') && substr_count($html,$coordinates) === 2, 'Missing graph or alt');
    } else checkPrint(!str_contains($html,'<img') && str_contains($text,'graph paper'), 'No-GD fallback missing');
}

$other = paperSegments([['scoring'=>'all','targets'=>[[2,1]]]+$many, ['targets'=>[[3,1]]]+$one],1);
checkPrint(array_column($other['questions'],'key') === ['QT','TY']
    && array_column($other['questions'],'html') === array_column($sheet['questions'],'html')
    && ($other['figures'] ?? []) === ($sheet['figures'] ?? []), 'Changing weights or keys changed the printed problem');

if ($gd) {
    $bytes = base64_decode($sheet['figures'][$id]['data'],true);
    $img = imagecreatefromstring($bytes);
    checkPrint($img && hash('sha256',$bytes) === $id, 'Invalid embedded PNG');
    $ink = static function ($x,$y) use ($img) {
        $rgb = imagecolorsforindex($img,imagecolorat($img,$x,$y));
        return [$rgb['red'],$rgb['green'],$rgb['blue']] === [18,43,58];
    };
    // In particular, badges near the two corner points must not erase
    // the start or end of the sloping intervals on the printed graph.
    $vertices = [[62,610],[335,330],[609,330],[882,50]];
    foreach ($vertices as $i => [$x,$y]) {
        checkPrint($ink($x,$y) && $ink($x+4,$y+4), 'Missing printed vertex '.$i);
        if (!$i) continue;
        [$a,$b] = $vertices[$i-1];
        $clear = true;
        for ($j=0; $j<=280; $j++) {
            if (!$ink((int)round($a+($x-$a)*$j/280),(int)round($b+($y-$b)*$j/280))) $clear = false;
        }
        checkPrint($clear,'Discontinuous line at segment '.$i);
    }
    checkPrint(!$ink(472,190) && !$ink(472,470), 'Extra plotted segment');

    // Forty minor ticks leave only 20.5 pixels per interval. At either
    // edge a single row would erase half of the twelve endpoint letters.
    foreach ([0,29] as $first) {
        $dense = new StemStudioPaperGraph([]);
        $graph = $many['graph'];
        $graph['x']['max'] = 10;
        $graph['vertices'] = array_map(static fn($i) => [$i/4,$first ? 4 : 0],range($first,$first+11));
        $dense->segments('ABCDEFGHIJKL', $graph);
        $image = imagecreatefromstring(base64_decode(reset($dense->figures)['data'],true));
        for ($i=0; $i<12; $i++) {
            $x = 62+(int)round(($first+$i)*20.5);
            $cx = max(71,min(873,$x));
            $cy = ($first ? 50 : 610)+($first ? 1 : -1)*($i%2 ? 59 : 25);
            $inkCount = 0;
            for ($u=$cx-8; $u<=$cx+8; $u++) for ($v=$cy-10; $v<=$cy+10; $v++) {
                $pixel = imagecolorsforindex($image,imagecolorat($image,$u,$v));
                if ($pixel['red'] < 35 && $pixel['green'] < 60 && $pixel['blue'] < 80) ++$inkCount;
            }
            checkPrint($inkCount >= 5, 'Missing crowded label '.chr(65+$i));
        }
    }
}

$paper = new StemStudioPaperGraph([]);
$graph = $many['graph'];
foreach ([['WWTY',$graph], ['ABC',$graph], ['WQTY',['targets'=>$many['targets']]+$graph],
    ['WQTY',['vertices'=>[[0,0],[1,2],[1,2],[3,4]]]+$graph], ['WQTY',['pick'=>'unknown']+$graph]] as [$labels,$bad]) {
    checkPrint($paper->segments($labels,$bad) === '' && !$paper->figures, 'Malformed geometry accepted');
}

// Simulate a full media allowance. All coordinates must stand on their own.
$full = new StemStudioPaperGraph([['data'=>str_repeat('a',2000000)]]);
$graph['x'] = ['label'=>'Time & distance ($)','min'=>-1.5,'max'=>1.5,'step'=>0.5,'divisions'=>2];
$graph['vertices'] = array_map(static fn($i) => [$i/4-1.5,($i%7)*0.5],range(0,11));
$copy = $full->segments('ABCDEFGHIJKL',$graph);
checkPrint(!str_contains($copy,'<img') && str_contains($copy,'Time &amp; distance (&#36;)') &&
    str_contains($copy,'-1.5 to 1.5 in steps of 0.25') && str_contains($copy,'graph paper'), 'Incomplete fallback');
foreach ($graph['vertices'] as $i => [$x,$y]) {
    checkPrint(str_contains($copy,chr(65+$i).' ('.$x.', '.$y.')'), 'Lost vertex in crowded graph');
}
if (in_array('--sheet-json',$argv,true)) echo json_encode($sheet,JSON_THROW_ON_ERROR);
else echo $checks.' paper segment checks passed '.($gd ? 'with graphics' : 'without GD')."\n";
