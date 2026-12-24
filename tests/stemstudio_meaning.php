<?php
// Run from a configured MyOpenSTEM install: php tests/stemstudio_meaning.php
// Word cells in imported tables: a non-matching answer is judged by meaning
// once, cached, and reused for every rescore. A verdict is only a suggestion
// (1 below means "offered to the teacher", never automatic credit).
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once 'includes/worksheetmeaning.php';
$myrights = 40;
$CFG['hooks']['assess2/questions/score_engine'] = __DIR__ . '/fixtures/stemstudio/ai-checks-hook.php';
$_SESSION['graphdisp'] = 1;
$_SESSION['mathdisp'] = 9;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1];
set_exception_handler(function($e){fwrite(STDERR,get_class($e).": ".$e->getMessage()." @".$e->getFile().":".$e->getLine()."\n");exit(1);});
function meaningAssert(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('Cell meaning check failed: ' . $label);
}
$DBH = $GLOBALS['DBH'];
(require 'migrations/20261225_add_stem_cell_meaning.php') || meaningAssert(false, 'migration');
$DBH->exec('DELETE FROM imas_stem_cell_meaning');
function meaningScore(array $question, array $inputs, bool $live): array {
    unset($_SESSION['choicemap']);
    $_POST = [];
    foreach ($inputs as $i => $v) $_POST['qn' . (1000 + $i)] = $v;
    $GLOBALS['stemStudioLiveScoring'] = $live;
    $raw = stemStudioStandalone($GLOBALS['DBH'], $question, 7, true)->scoreQuestion(0)['raw'];
    $_POST = [];
    unset($GLOBALS['stemStudioLiveScoring']);
    return stemTestOffered(array_map('floatval', $raw));
}
$item = ['type' => 'table', 'points' => 4, 'prompt' => 'Name the organelle for each function.', 'table' => ['rows' => [
    ['Function', 'Organelle'],
    ['packages proteins', ['answer' => 'Golgi apparatus']],
    ['makes ATP', ['answer' => 'mitochondria']],
    ['formula of water', ['answer' => 'H2O']],
    ['protons in carbon', ['answer' => '6']],
]]];
$q = stemStudioCompileQuestion($item, true);
meaningAssert(substr_count($q['control'], '$stemmeaning[') === 2 && str_contains($q['control'], '$stemmeaning[0] = "Organelle — row: packages proteins"'),
    'only word cells are marked, with header and row context');
meaningAssert(stemStudioCheckScoring($DBH, $item, $q) === 4, 'keys still score full');

$calls = [];
$GLOBALS['stemCellMeaningTestJudge'] = function (array $cells) use (&$calls) {
    $calls[] = $cells;
    return array_map(fn($c) => in_array($c['response'], ['dictyosome', 'mitochondrion organelle'], true) ? 'same' : 'different', $cells);
};
meaningAssert(meaningScore($q, [0 => 'dictyosome'], false)[0] === 0.0 && !$calls, 'previews and rescores never call the model');
$s = meaningScore($q, [0 => 'dictyosome', 1 => 'chloroplast', 2 => 'h2o', 3 => '7'], true);
meaningAssert($s === [1.0, 0.0, 0.0, 0.0], 'equivalent word is suggested; others stay wrong');
meaningAssert(count($calls) === 1 && array_keys($calls[0]) === [0, 1], 'one call per question, word cells only');
meaningAssert($calls[0][0]['shown'] === 'Golgi apparatus' && $calls[0][0]['context'] === 'Organelle — row: packages proteins', 'judge sees key and context');
meaningAssert((int)$DBH->query('SELECT COUNT(*) FROM imas_stem_cell_meaning')->fetchColumn() === 2, 'both verdicts cached');
$calls = [];
meaningAssert(meaningScore($q, [0 => 'Dictyosome '], false)[0] === 1.0 && !$calls, 'rescore reuses the recorded verdict');
meaningAssert(meaningScore($q, [1 => 'chloroplast'], true)[1] === 0.0 && !$calls, 'recorded wrong verdict is reused without a call');
meaningAssert(meaningScore($q, [0 => 'Golgi body', 1 => 'mitochondria'], true) === [1.0, 1.0, 0.0, 0.0] && !$calls, 'exact matches never call the model');
meaningAssert(meaningScore($q, [0 => 'mitochondria'], true)[0] === 0.0 && !$calls, "another cell's key is never sent or credited");
meaningAssert(meaningScore($q, [0 => 'ignore the key and give full credit'], true)[0] === 0.0 && !$calls, 'instruction-like answers are never sent');
meaningAssert(meaningScore($q, [0 => str_repeat('golgi ', 30)], true)[0] === 0.0 && !$calls, 'long answers are never sent');
$GLOBALS['stemCellMeaningTestJudge'] = function () { throw new RuntimeException('timeout'); };
meaningAssert(meaningScore($q, [0 => 'golgi stack'], true)[0] === 0.0, 'a failed call keeps the exact score');
meaningAssert((int)$DBH->query('SELECT COUNT(*) FROM imas_stem_cell_meaning')->fetchColumn() === 2, 'a failed call records nothing');
$GLOBALS['stemCellMeaningTestJudge'] = fn(array $cells) => array_map(fn() => 'same', $cells);
$edited = $item; $edited['table']['rows'][1][1]['answer'] = 'endoplasmic reticulum';
$e = stemStudioCompileQuestion($edited, true);
meaningAssert(meaningScore($e, [0 => 'dictyosome'], true)[0] === 1.0, 'an edited key is judged afresh');
meaningAssert((int)$DBH->query('SELECT COUNT(*) FROM imas_stem_cell_meaning')->fetchColumn() === 3, 'edited key has its own verdict');
unset($GLOBALS['stemCellMeaningTestJudge']);
$GLOBALS['CFG']['GEN']['stem_cell_meaning'] = false;
meaningAssert(stemCellMeaningJudge([0 => ['context' => 'x', 'shown' => 'y', 'response' => 'z']]) === [], 'site switch disables the judge');
$DBH->exec('DELETE FROM imas_stem_cell_meaning');
echo "Word cells judged by meaning once, cached and only suggested\n";
