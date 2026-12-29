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
$_POST = $blank;
$record->setAutoSave(104, 4, 3, 0);
$saved = $record->getAutoSaves(3);
checkMatching($saved['stuans'] === [''] && $saved['post'] === $blank, 'Clearing left a stale match');

$_POST = $partial['post'];
$record->setAutoSave(104, 4, 3, 0);
foreach ([[], ['qn3-0' => '-'], ['qn3-1' => '-'], ['qn3-0' => 'invalid'] + $blank] as $post) {
    $_POST = $post;
    $record->setAutoSave(104, 4, 3, 0);
    $saved = $record->getAutoSaves(3);
    checkMatching($saved['stuans'] === $partial['stuans'] && $saved['post'] === $partial['post'],
        'Omitted or invalid rows erased the draft');
}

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

// With scores hidden, an extra blank try would replace the previously earned point.
$_SERVER['REQUEST_METHOD'] = 'POST';
$myrights = 100;
$userid = 1;
$imasroot = '';
$courseUIver = $assessUIver = $assessver = 2;
$isstudent = false;
$CFG = [];
$_SESSION['graphdisp'] = 1;
$_SESSION['mathdisp'] = 2;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1, 'mathdisp' => 2];
require_once __DIR__ . '/../assessment/interpret5.php';
require_once __DIR__ . '/../assessment/macros.php';
$settings = new class {
    public function getSetting($name) {
        return ['id' => 42, 'submitby' => 'by_question', 'showscores' => 'after', 'original_enddate' => 1000,
            'earlybonus' => [0, 0], 'retake_penalty' => ['penalty' => 0, 'n' => 1]][$name] ?? false;
    }
    public function getAllQuestionPoints() { return [1 => 2]; }
    public function loadQuestionSettings($ids, $load, $reload) {}
    public function getLatePenaltyParams() { return []; }
    public function getQuestionSettings($id) {
        return ['questionsetid' => 1, 'points_possible' => 2, 'tries_max' => 5, 'showans' => 'never',
            'retry_penalty' => 0, 'retry_penalty_after' => 1];
    }
    public function getQuestionSetting($id, $name) { return $this->getQuestionSettings($id)[$name] ?? false; }
    public function getQuestionSetData($id) {
        return ['id' => 1, 'qtype' => 'multipart', 'hasimg' => 0, 'answer' => '', 'qcontrol' => '',
            'qtext' => '$answerbox[0] $answerbox[1]', 'solution' => '', 'solutionopts' => 0, 'extref' => '',
            'ownerid' => 1, 'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0,
            'avgtime' => 0, 'broken' => 0, 'lastmoddate' => 0, 'control' =>
            '$anstypes=array("number","matching")
$answer[0]=0
$questions[1]=array("A","B","C")
$answers[1]=array("X","Y","Z")
$noshuffle[1]="all"'];
    }
};
$version = ['qid' => 1, 'seed' => 7, 'answeights' => [1, 1],
    'tries' => [1 => [['stuans' => '0|1|2', 'raw' => 1, 'sub' => 0, 'time' => 2]]]];
$data = ['submissions' => [1], 'assess_versions' => [['lastchange' => 101,
    'questions' => [['question_versions' => [$version]]]]]];
$_SESSION['choicemap'][42][1001] = [[0, 1, 2], [0, 1, 2]];
foreach (['clear', 'reselect', 'neighbor'] as $action) {
    $record = new AssessRecord(new PDO('sqlite::memory:'), $settings);
    $record->setRecord(['userid' => 1, 'starttime' => 100, 'agroupid' => 0, 'status' => 0,
        'scoreddata' => gzcompress(json_encode($data))]);
    $_POST = ['qn1000' => '0', 'qn1001-0' => '-', 'qn1001-1' => '-', 'qn1001-2' => '-'];
    $record->setAutoSave(108, 8, 0, 1);
    if ($action === 'neighbor') {
        // The player skips initial values for usedautosave parts, so even '-' would look changed.
        $out = $record->getQuestionHtml(0);
        checkMatching($out['usedautosave'] === [] && substr_count($out['html'], 'value="-" selected="1"') === 3,
            'Reload marked cleared rows for resubmission');
        $record->scoreQuestion(0, 1000, $record->addSubmission(110), [0 => true]);
        $out = $record->getQuestionHtml(0);
        checkMatching(substr_count($out['html'], 'value="-" selected="1"') === 3 &&
            $record->getQuestionPartScores(0)[0] == 2, 'Submitting a neighbor lost the clear or prior credit');
        continue;
    }
    $record->setAutoSave(108, 8, 0, 0);
    checkMatching($record->getAutoSaves(0)['stuans'] === [1 => '', 0 => '0'], 'Previous submission was not masked');
    $reselect = $action === 'reselect';
    if ($reselect) {
        $_POST['qn1001-0'] = '0';
        $record->setAutoSave(109, 9, 0, 1);
    }
    $_POST = [];
    $record->scoreAutosaves();
    [$score, , $parts] = $record->getQuestionPartScores(0);
    checkMatching($parts[0]['score'] == 1 && $parts[1]['try'] === ($reselect ? 2 : 1) &&
        $score == ($reselect ? 1.33 : 2), 'Finalizing a clear lost credit or ignored a new selection');
}
echo "Matching autosave passed\n";
