<?php
// Exercise the question as authored, including the interpreter and String scorer.
// php tests/plantcell_question.php
// python3 tests/plantcell_browser.py uses --browser to get the filtered page and scripts.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'plantcell');
require __DIR__ . '/sim_engine.php';

function plantcellExample() {
    $doc = file_get_contents(__DIR__ . '/../assessment/libs/plantcell.html');
    $read = function ($id) use ($doc) {
        if (!preg_match('/<pre id="' . $id . '">(.*?)<\/pre>/s', $doc, $m)) throw new Exception('Missing ' . $id);
        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    return array('id' => 1, 'qtype' => 'string', 'control' => $read('control'), 'qcontrol' => '',
        'qtext' => $read('qtext'), 'answer' => '', 'solution' => '', 'solutionopts' => 0,
        'extref' => '', 'hasimg' => 0, 'ownerid' => 1, 'license' => 1, 'userights' => 0,
        'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0, 'avgtime' => 0,
        'broken' => 0, 'lastmoddate' => 0);
}

$row = plantcellExample();
$all = $row;
$all['control'] = preg_replace('/^\$partialcredit = .*$/m', '', $all['control']);
$one = $row;
$one['control'] = str_replace('"nucleus","chloroplast"', '"wall"', $row['control']);
$explore = $row;
$explore['control'] = 'loadlibrary("plantcell")' . "\n" . '$sim = plantcellsetup(null,$thisq,0)' . "\n" . '$answer = "sample"';
$explore['qtext'] = '$sim';

if (in_array('--browser', $argv, true)) {
    $out = array();
    foreach (array('many' => $row, 'one' => $one, 'explore' => $explore) as $id => $question) {
        $disp = engineShow($question, 912, $id === 'many' ? '3, 2' : null);
        $out[$id] = array('html' => engineFiltered($disp), 'js' => engineScripts($disp));
    }
    echo json_encode($out, JSON_THROW_ON_ERROR);
    exit;
}
$checks = 0;
function checkPlant($condition, $msg) {
    global $checks;
    if (!$condition) throw new Exception($msg);
    $checks++;
}
foreach (engineSeeds(6) as $seed) {
    $disp = engineShow($row, $seed);
    $body = engineFiltered($disp);
    $scripts = engineScripts($disp);
    checkPlant(empty($disp['errors']), 'Render error ' . json_encode($disp['errors']));
    checkPlant(strpos($body, 'id="qn0"') !== false && strpos($body, 'id="plantcell_') !== false, 'Missing question controls');
    checkPlant(count($scripts) === 1 && str_starts_with($scripts[0], 'initstack.push(function(){'), 'Missed script');
    checkPlant(!preg_match('/nucleus|chloroplast|chlorophyll|vacuole|mitochondrion|cytoplasm|membrane|cell wall|plantcellscore|plantcellpartial|plantcellkey/i', $body . $scripts[0]), 'Answer leaked');
    $solution = engineFiltered(engineShow($row, $seed, null, true));
    checkPlant(str_contains($solution, 'Part 3 (Nucleus), Part 2 (Chloroplast)'), 'Solution unavailable after release');
    checkPlant(!preg_match('/[\x24\x60]|\/\//', $scripts[0]), 'Unsafe script token');
    foreach (array('2,3'=>1,'3, 2'=>1,' 2 ,   3 '=>1,'2'=>.5,'3'=>.5,'1'=>0,'3,1'=>0,'3,2,1'=>0,
        '2,2'=>0,'3,2,3'=>0,'wrong'=>0,' WRONG '=>0,'incorrect'=>0,'wrong or wrong'=>0,
        '2,3,'=>0,',3'=>0,'23'=>0,'2e0,3'=>0,'0'=>0,'8'=>0,'2, or 3'=>0,''=>0) as $text=>$score) {
        $got = engineScore($row, $seed, (string)$text);
        checkPlant($got == $score, "Seed $seed, '$text' expected $score, got $got");
    }
    checkPlant(engineScore($all, $seed, '2') == 0 && engineScore($all, $seed, '3,2') == 1, 'All or nothing');
    checkPlant(engineScore($one, $seed, '7') == 1 && engineScore($one, $seed, '7,2') == 0, 'Single answer');
}
// All 127 reachable nonempty teacher choices. Check full, subset and an
// extra distractor with the real question scorer, including single targets.
$ids = array('vacuole', 'chloroplast', 'nucleus', 'mitochondrion', 'cytoplasm', 'membrane', 'wall');
for ($mask = 1; $mask < 128; ++$mask) {
    $chosen = array();
    $parts = array();
    $outside = null;
    foreach ($ids as $i => $id) {
        if (($mask >> $i) & 1) {
            $chosen[] = $i+1;
            $parts[] = '"' . $id . '"';
        } else $outside = $i+1;
    }
    $variant = $row;
    $variant['control'] = str_replace('"nucleus","chloroplast"', implode(',', $parts), $row['control']);
    $full = implode(',', array_reverse($chosen));
    checkPlant(engineScore($variant, 771, $full) == 1, "Unreachable mask $mask");
    if ($outside) checkPlant(engineScore($variant, 771, "$full,$outside") == 0, "Extra choice on mask $mask");
    $subset = implode(',', array_slice($chosen, 1));
    $expected = (count($chosen)-1) / count($chosen);
    checkPlant(engineScore($variant, 771, $subset) == round($expected, 3), "Partial score on mask $mask");
}
checkPlant(plantcellscore(array('6','3'), array('nucleus'), 1) === '3', 'Read multipart choice');
checkPlant(plantcellscore(array('6','3'), array('membrane')) !== '6', 'Require part index');
checkPlant(plantcellscore('3', array('nucleus','nucleus')) !== '3', 'Reject duplicate targets');
checkPlant(plantcellscore('1', array('unknown')) !== '1', 'Reject unknown target');
checkPlant(plantcellkey(array('chloroplast')) === 'Part 2 (Chloroplast)', 'Solution formatting');
checkPlant(!preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise), 'Engine noise ' . substr($engineNoise, 0, 500));
echo "$checks plant cell checks passed\n";
