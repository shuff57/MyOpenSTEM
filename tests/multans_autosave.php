<?php
// A multans response can be a set of checked boxes, including the empty set.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../assess2/AssessRecord.php';

function checkDraft(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}

$settings = new class {
    public function getSetting($name) { return 42; }
};
$record = new AssessRecord(null, $settings);
$record->setRecord(['userid' => 1, 'starttime' => 100, 'scoreddata' => '']);
$_SESSION['choicemap'][42] = [3 => [2, 0, 1], 5000 => [1, 0], 5001 => [1, 0]];
$_FILES = [];

// A single-part group with shuffled options. Zero is a valid choice.
$_POST = ['qn3-multans' => '', 'qn3' => [1 => '1']];
$record->setAutoSave(101, 1, 3, 0);
checkDraft($record->getAutoSaves(3)['stuans'][0] === '0', 'Index zero did not survive the shuffle');
$_POST = ['qn3-multans' => ''];
$record->setAutoSave(102, 2, 3, 0);
$saved = $record->getAutoSaves(3);
checkDraft($saved['stuans'][0] === '' && $saved['post'] === [], 'A cleared group retained a selection');

// Two different groups on the same question can be saved in one request.
$_POST = ['qn5000' => ['0', '1'], 'qn5000-multans' => '',
    'qn5001' => ['0'], 'qn5001-multans' => '', 'qn5002' => '0'];
foreach ([0, 1, 2] as $pn) $record->setAutoSave(103, 3, 4, $pn);
$saved = $record->getAutoSaves(4);
checkDraft($saved['stuans'] === ['1|0', '1', '0'], 'Saved choices or the numeric part changed');
checkDraft(count($saved['post']) === 3, 'Presence markers reached the scoring data');
$_POST = ['qn5000-multans' => '', 'qn5001-multans' => ''];
$record->setAutoSave(104, 4, 4, 1);
$saved = $record->getAutoSaves(4);
checkDraft($saved['stuans'] === ['1|0', '', '0'] &&
    $saved['post'] === ['qn5000' => ['0', '1'], 'qn5002' => '0'], 'Clearing another part changed this one');
$_POST = [];
$record->setAutoSave(105, 5, 4, 0);
checkDraft($record->getAutoSaves(4)['stuans'] === ['1|0', '', '0'], 'Missing input erased a saved choice');
$_POST = ['qn5000-multans' => '', 'qn5001-multans' => '', 'qn5001' => [1 => '1']];
foreach ([0, 1] as $pn) $record->setAutoSave(106, 6, 4, $pn);
$saved = $record->getAutoSaves(4);
checkDraft($saved['stuans'] === ['', '0', '0'] && !isset($saved['post']['qn5000']) &&
    $saved['post']['qn5001'] === [1 => '1'], 'Clearing the first part or reselecting an option failed');
echo "Multiple-answer autosave passed\n";
