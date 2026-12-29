<?php
// Matching autosaves must distinguish an omitted part from clearing every row.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../assess2/AssessRecord.php';
require_once __DIR__ . '/../includes/sanitize.php';

function checkMatching(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$settings = new class {
    public function getSetting($name) { return 42; }
};
$record = new AssessRecord(null, $settings);
$record->setRecord(['userid' => 1, 'starttime' => 100, 'scoreddata' => '']);
$_FILES = [];
$map = [[2, 0, 1], [1, 0, 2]];
$_SESSION['choicemap'][42] = [3 => $map, 5000 => $map, 5002 => $map];

$blank = ['qn3-0' => '-', 'qn3-1' => '-', 'qn3-2' => '-'];
$_POST = $blank;
$record->setAutoSave(101, 1, 3, 0);
checkMatching($record->getPartsEntered(3, [], [1]) === [], 'Blank rows created a first attempt');

$_POST = ['qn3-0' => '0'] + $blank;
$record->setAutoSave(102, 2, 3, 0);
$partial = $record->getAutoSaves(3);
checkMatching($partial['stuans'] === ['||1'], 'First option or shuffled row lost');
foreach ([[], ['qn3-0' => '-'], ['qn3-1' => '-'], ['qn3-0' => 'invalid'] + $blank] as $post) {
    $_POST = $post;
    $record->setAutoSave(103, 3, 3, 0);
    $saved = $record->getAutoSaves(3);
    checkMatching($saved['stuans'] === $partial['stuans'] && $saved['post'] === $partial['post'],
        'Omitted or invalid rows erased the draft');
}
$_POST = $blank;
$record->setAutoSave(104, 4, 3, 0);
$saved = $record->getAutoSaves(3);
checkMatching($saved['stuans'] === [''] && $saved['post'] === $blank, 'Clearing left a stale match');

// Save two matching parts and a numeric neighbor together, then clear just one.
$_POST = ['qn5000-0' => '-', 'qn5000-1' => '1', 'qn5000-2' => '0', 'qn5001' => '0',
    'qn5002-0' => '0', 'qn5002-1' => '-', 'qn5002-2' => '-'];
foreach ([0, 1, 2] as $pn) $record->setAutoSave(105, 5, 4, $pn);
$before = $record->getAutoSaves(4);
checkMatching($before['stuans'] === ['0|1|', '0', '||1'], 'Shuffled answer zero or adjacent part lost');
$_POST = ['qn5002-0' => '-', 'qn5002-1' => " \t", 'qn5002-2' => ''];
$record->setAutoSave(106, 6, 4, 2);
$saved = $record->getAutoSaves(4);
checkMatching($saved['stuans'] === ['0|1|', '0', ''] &&
    $saved['post'] === array_replace($before['post'], ['qn5002-0' => '-', 'qn5002-1' => '-', 'qn5002-2' => '-']),
    'Clearing one part changed a neighbor or left nonblank scoring fields');
$_POST = ['qn5002-0' => '-', 'qn5002-1' => '1', 'qn5002-2' => '-'];
$record->setAutoSave(107, 7, 4, 2);
checkMatching($record->getAutoSaves(4)['stuans'] === ['0|1|', '0', '0||'], 'Reselection lost mapped zero');

// A blank draft must also override a previous submission without changing it.
$version = ['answeights' => [1], 'tries' => [[['stuans' => '0|1|2', 'raw' => 1]]]];
$data = ['assess_versions' => [['questions' => [['question_versions' => [$version]]]]]];
$record = new AssessRecord(null, $settings);
$record->setRecord(['userid' => 1, 'starttime' => 100, 'scoreddata' => gzcompress(json_encode($data))]);
$_SESSION['choicemap'][42][0] = $map;
$_POST = ['qn0-0' => '-', 'qn0-1' => '-', 'qn0-2' => '-'];
$record->setAutoSave(108, 8, 0, 0);
checkMatching($record->getAutoSaves(0)['stuans'] === [''] && $record->getStuanswers()[0][1] === '0|1|2' &&
    $record->getScoreIsCorrect()[1][1] === 1, 'Clearing failed to mask a submission or changed its credit');
echo "Matching autosave passed\n";
