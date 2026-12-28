<?php
// A cleared dropdown must stay blank after saving and reopening an assignment.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../assess2/AssessRecord.php';

$settings = new class {
    public function getSetting($name) { return 42; }
};
$record = new AssessRecord(null, $settings);
$record->setRecord(['userid' => 1, 'starttime' => 100, 'scoreddata' => '']);
$_FILES = [];
$_SESSION['choicemap'][42] = [3 => [2, 0, 1], 5000 => [1, 0], 5001 => [1, 0]];

foreach ([[3, 0, 'qn3'], [4, 0, 'qn5000'], [4, 1, 'qn5001']] as [$qn, $part, $name]) {
    $_POST = [$name => '1'];
    $record->setAutoSave(101, 1, $qn, $part);
    $_POST = [];
    $record->setAutoSave(102, 2, $qn, $part);
    if ($record->getAutoSaves($qn)['stuans'][$part] !== 0) {
        throw new RuntimeException('Omitting a field erased the choice that maps to index zero');
    }
    $_POST = [$name => 'NA'];
    $record->setAutoSave(103, 3, $qn, $part);
    $saved = $record->getAutoSaves($qn);
    if ($saved['stuans'][$part] !== '' || $saved['post'][$name] !== 'NA') {
        throw new RuntimeException('Clearing a dropdown left the previous choice in the draft');
    }
    $_POST = [$name => '0'];
    $record->setAutoSave(104, 4, $qn, $part);
    if ($record->getAutoSaves($qn)['stuans'][$part] !== $_SESSION['choicemap'][42][substr($name, 2)][0]) {
        throw new RuntimeException('A new selection did not replace the blank');
    }
}
if ($record->getAutoSaves(4)['stuans'] !== [1, 1]) {
    throw new RuntimeException('Editing a dropdown changed the neighboring part');
}
echo "Dropdown autosave passed\n";
