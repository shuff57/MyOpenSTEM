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
checkMatching($saved['stuans'] === [] && $saved['post'] === $blank &&
    $record->getPartsEntered(3, [], [1]) === [], 'Cleared draft still counts as an answer');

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
checkMatching($saved['stuans'] === ['0|1|', '0'] &&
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
    public $single = false;
    public $required = false;
    public $scoreOnClear = false;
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
        $row = ['id' => 1, 'qtype' => 'multipart', 'hasimg' => 0, 'answer' => '', 'qcontrol' => '',
            'qtext' => '$answerbox[0] $answerbox[1]', 'solution' => '', 'solutionopts' => 0, 'extref' => '',
            'ownerid' => 1, 'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0,
            'avgtime' => 0, 'broken' => 0, 'lastmoddate' => 0, 'control' =>
            '$anstypes=array("number","matching")
$answer[0]=0
$questions[1]=array("A","B","C")
$answers[1]=array("X","Y","Z")
$noshuffle[1]="all"'];
        if ($this->scoreOnClear) $row['control'] .= "\n" . '$scoremethod[1]="submitblank"';
        if ($this->required) $row['control'] .= "\n" . '$scoremethod["whole"]="allornothing"';
        if ($this->single) {
            $row['qtype'] = 'matching';
            $row['qtext'] = '$answerbox';
            $row['control'] = '$questions=array("A","B","C")
$answers=array("X","Y","Z")
$noshuffle="all"';
        }
        return $row;
    }
};

function matchingRecord($settings, $tries = []) {
    $version = ['qid' => 1, 'seed' => 7, 'answeights' => $settings->single ? [1] : [1, 1], 'tries' => $tries];
    $data = ['submissions' => $tries ? [1] : [], 'assess_versions' => [['lastchange' => 101,
        'questions' => [['question_versions' => [$version]]]]]];
    $record = new AssessRecord(new PDO('sqlite::memory:'), $settings);
    $record->setRecord(['userid' => 1, 'starttime' => 100, 'agroupid' => 0, 'status' => 0,
        'scoreddata' => gzcompress(json_encode($data))]);
    return $record;
}

// An end-of-attempt submission with no changed fields finalizes the saved answers.
$settings->single = true;
foreach (['auto', 'submit', 'wrong', 'immediate'] as $action) {
    $record = matchingRecord($settings);
    $initial = $record->getQuestionHtml(0);
    checkMatching($initial['usedautosave'] === [] && $record->getPartsEntered(0, [], [1]) === [],
        'New matching question started with an answer');
    $_POST = ['qn0-0' => '0', 'qn0-1' => '-', 'qn0-2' => '-'];
    $record->setAutoSave(107, 7, 0, 0);
    $_POST['qn0-0'] = '-';
    $record->setAutoSave(108, 8, 0, 0);
    $out = $record->getQuestionHtml(0);
    checkMatching($out['usedautosave'] === [] && substr_count($out['html'], 'value="-" selected="1"') === 3,
        'Cleared single match would be submitted after reload');
    if ($action === 'immediate') {
        // Submit a correct answer before the next autosave can replace the blank rows.
        $_POST = ['qn0-0' => '0', 'qn0-1' => '1', 'qn0-2' => '2'];
        $record->scoreQuestion(0, 1000, $record->addSubmission(109), [0 => true]);
        checkMatching($record->getQuestionPartScores(0)[0] == 2, 'Correct direct submission lost credit');
        $_POST = [];
        $record->scoreAutosaves();
        [$score, , $parts] = $record->getQuestionPartScores(0);
        checkMatching($score == 2 && $parts[0]['try'] === 1, 'Old blank rows overwrote the correct try');
        continue;
    }
    if ($action === 'wrong') {
        $_POST = ['qn0-0' => '1', 'qn0-1' => '2', 'qn0-2' => '0'];
        $record->setAutoSave(109, 9, 0, 0);
    }
    $_POST = [];
    $record->scoreAutosaves($action === 'submit' ? $record->addSubmission(110) : false);
    [$score, , $parts] = $record->getQuestionPartScores(0);
    checkMatching($score == 0 && $parts[0]['try'] === ($action === 'wrong' ? 1 : 0),
        'Only a real wrong answer should use a zero-credit try');
    if ($action === 'wrong') {
        checkMatching($record->getStuanswers()[0][1] === '1|2|0', 'Wrong selection was discarded');
    }
}

// Exercise automatic grading and direct submission of a numeric neighbor after reload.
$settings->single = false;
foreach ([false, true] as $prior) {
    $tries = $prior ? [1 => [['stuans' => '0|1|2', 'raw' => 1, 'sub' => 0, 'time' => 2]]] : [];
    foreach (['auto', 'neighbor', 'reselect'] as $action) {
        $record = matchingRecord($settings, $tries);
        $record->getQuestionHtml(0);
        $_POST = ['qn1001-0' => '-', 'qn1001-1' => '-', 'qn1001-2' => '-'];
        if (!$prior) {
            $_POST['qn1001-0'] = '0';
            $record->setAutoSave(107, 7, 0, 1);
            $_POST['qn1001-0'] = '-';
        }
        $record->setAutoSave(108, 8, 0, 1);
        $out = $record->getQuestionHtml(0);
        checkMatching($out['usedautosave'] === [] && substr_count($out['html'], 'value="-" selected="1"') === 3,
            'Reload marked cleared rows for resubmission');
        $_POST['qn1000'] = '0';
        if ($action === 'neighbor') {
            $record->scoreQuestion(0, 1000, $record->addSubmission(110), [0 => true]);
            $out = $record->getQuestionHtml(0);
            checkMatching(substr_count($out['html'], 'value="-" selected="1"') === 3,
                'Submitting a neighbor lost the clear');
        } else {
            $record->setAutoSave(109, 9, 0, 0);
            if ($action === 'reselect') {
                $_POST['qn1001-0'] = '0';
                $record->setAutoSave(110, 10, 0, 1);
            }
            $_POST = [];
            $record->scoreAutosaves();
        }
        [$score, , $parts] = $record->getQuestionPartScores(0);
        $expectedTries = (int)$prior + (int)($action === 'reselect');
        $expectedScore = $action === 'reselect' ? 1.33 : ($prior ? 2 : 1);
        checkMatching($parts[0]['score'] == 1 && $parts[1]['try'] === $expectedTries && $score == $expectedScore,
            "Unexpected matching tries or credit after $action");
    }
}

// A direct submit posts every row, even when only the numeric neighbor is scored.
// Older players also list the cleared part for grading.
// The same question's autosave queue is skipped, so the clear may still be pending.
foreach ([false, true] as $prior) {
    foreach ([[false, [0]], [true, [0]], [false, [0, 1]], [true, [0, 1]]] as [$saved, $submitted]) {
        $tries = $prior ? [1 => [['stuans' => '0|1|2', 'raw' => 1, 'sub' => 0, 'time' => 2]]] : [];
        $record = matchingRecord($settings, $tries);
        $record->getQuestionHtml(0);
        if (!$prior) {
            $_POST = ['qn1001-0' => '0', 'qn1001-1' => '-', 'qn1001-2' => '-'];
            $record->setAutoSave(107, 7, 0, 1);
        }
        $record->getQuestionHtml(0);
        $_POST = ['qn1001-0' => '-', 'qn1001-1' => '-', 'qn1001-2' => '-'];
        if ($saved) $record->setAutoSave(108, 8, 0, 1);
        $_POST['qn1000'] = '0';
        $submission = $record->addSubmission(109);
        $record->scoreQuestion(0, 1000, $submission, $record->isSubmissionAllowed(0, 1, $submitted));
        $out = $record->getQuestionHtml(0);
        checkMatching($out['usedautosave'] === [] && substr_count($out['html'], 'value="-" selected="1"') === 3,
            'A pending clear was lost on direct submission');
        $_POST = [];
        $record->scoreAutosaves($submission);
        $record->regradeQuestion(1, 'last');
        [$score, , $parts] = $record->getQuestionPartScores(0);
        checkMatching($parts[0]['score'] == 1 && $parts[1]['try'] === (int)$prior && $score == ($prior ? 2 : 1),
            'A pending clear used a try or changed credit');
    }
}

// An older blank try may be posted untouched. Do not make it look like a new draft.
$record = matchingRecord($settings, [1 => [['stuans' => '||', 'raw' => 0, 'sub' => 0, 'time' => 2]]]);
$record->getQuestionHtml(0);
$_POST = ['qn1000' => '0', 'qn1001-0' => '-', 'qn1001-1' => '-', 'qn1001-2' => '-'];
$record->scoreQuestion(0, 1000, $record->addSubmission(109), [0 => true]);
checkMatching(!$record->getAutoSaves(0), 'Untouched blank try created a draft');

// The player must distinguish a configured blank from an ordinary matching clear.
$settings->scoreOnClear = true;
$record = matchingRecord($settings, [1 => [['stuans' => '0|1|2', 'raw' => 1, 'sub' => 0, 'time' => 2]]]);
$out = $record->getQuestionHtml(0);
checkMatching(!empty($out['jsparams'][1001]['scoreOnClear']) && !isset($out['jsparams'][1001]['submitblank']),
    'Explicit blank grading must preserve the distinction between changed and untouched rows');
$record->scoreQuestion(0, 1000, $record->addSubmission(109), [0 => true, 1 => true]);
checkMatching($record->getQuestionPartScores(0)[2][1]['try'] === 2, 'Configured blank was skipped');
// Returning to the initial blank doesn't submit this part, even when a changed
// blank would be graded. Discard an interim autosave instead of finalizing it.
$record = matchingRecord($settings);
$record->getQuestionHtml(0);
$_POST = ['qn1000' => '3', 'qn1001-0' => '0', 'qn1001-1' => '-', 'qn1001-2' => '-'];
foreach ([0, 1] as $pn) $record->setAutoSave(107, 7, 0, $pn);
$_POST['qn1000'] = '0';
$_POST['qn1001-0'] = '-';
$record->scoreQuestion(0, 1000, $record->addSubmission(109), [0 => true]);
checkMatching($record->getQuestionHtml(0)['usedautosave'] === [], 'Cleared interim draft reappeared');
$_POST = [];
$record->scoreAutosaves();
checkMatching($record->getQuestionPartScores(0)[2][1]['try'] === 0, 'Cleared interim draft was graded');
$settings->scoreOnClear = false;

// A whole-question grading rule requires a submission for every part.
$settings->required = true;
$record = matchingRecord($settings);
$out = $record->getQuestionHtml(0);
checkMatching(!empty($out['jsparams']['submitall']), 'Expected required submission');
$_POST = ['qn1000' => '0', 'qn1001-0' => '-', 'qn1001-1' => '-', 'qn1001-2' => '-'];
$record->scoreQuestion(0, 1000, $record->addSubmission(109), $record->isSubmissionAllowed(0, 1, [0, 1]));
checkMatching($record->getQuestionPartScores(0)[2][1]['try'] === 1, 'Required blank was skipped');
echo "Matching autosave passed\n";
