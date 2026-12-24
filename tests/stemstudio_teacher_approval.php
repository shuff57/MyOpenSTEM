<?php
// php tests/stemstudio_teacher_approval.php — nothing imported reaches an
// assignment or a library without the teacher's approval, and what a card says
// it accepts is what the scorer accepts. Uses the real publisher and a
// disposable SQLite database from the gradebook fixture. No model call.
if (PHP_SAPI !== 'cli') exit(2);
define('GRADEBOOK_FIXTURE_ITEMS', [
    ['type'=>'string', 'title'=>'Elements', 'points'=>1, 'prompt'=>'Name the element Fe. ___',
        'blankanswer'=>'iron'],
]);
require __DIR__.'/stemstudio_gradebook.php';
// The fixture assembles its own include folder. Add the library, trial and
// listing code to it, so each loads the same compiler the publisher uses.
foreach (['stemstudiolibrary','stemstudiotrial','worksheetacceptance'] as $name)
    copy("$root/includes/$name.php", "$dir/includes/$name.php");
foreach (['questionlicenses','worksheetmeaning','stemstudiomodels','stemstudioindependent'] as $name)
    if (!file_exists("$dir/includes/$name.php")) symlink("$root/includes/$name.php", "$dir/includes/$name.php");
symlink("$root/assess2/questions", "$dir/assess2/questions");
foreach (['stemstudiolibrary','stemstudiotrial','worksheetacceptance','stemstudioindependent'] as $name)
    require_once "$dir/includes/$name.php";

$count = 0;
function approvalCheck(bool $ok, string $why): void {
    global $count;
    ++$count;
    if (!$ok) throw new RuntimeException($why);
}
function approvalRefusal(callable $action): ?InvalidArgumentException {
    try { $action(); } catch (InvalidArgumentException $error) { return $error; }
    return null;
}
function approvalState(): array {
    global $DBH;
    $state = [];
    foreach (['imas_questions','imas_questionset','imas_library_items','imas_assessments','imas_stemstudio'] as $table)
        $state[$table] = $DBH->query("SELECT * FROM $table ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
    return $state;
}

// The fixture above published a hand-written question with no approval flag.
approvalCheck(($published['saved']['document']['published'] ?? []) !== [], 'Hand-written draft needed approval');
$revision = $published['saved']['revision'];

$auto = ['type'=>'number', 'title'=>'Sum', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'What is 2 + 2?', 'number'=>'4'];
stemStudioRecordCheck($auto, 'blind');
approvalCheck($auto['verified'] && stemStudioVerifiedArithmetic($auto), 'The fixture is not an automatically checked card');
stemStudioCompileQuestion($auto, true); // Compiles, so preview and checking still work.
$typed = ['type'=>'string', 'title'=>'Colour', 'points'=>1, 'worksheetImport'=>true,
    'prompt'=>'What color is a ripe tomato? ___', 'blankanswer'=>'red', 'blankalt1'=>'Red', 'approved'=>true];
$draft = static fn(array ...$items) => ['title'=>'Approval', 'library'=>['book'=>'Book', 'chapter'=>'1', 'section'=>'1.1'],
    'questions'=>$items];

// A direct publish request or library save of an unapproved card writes nothing.
foreach ([[$auto], [$typed, $auto], [['approved'=>1]+$auto], [['approved'=>'true']+$auto]] as $n => $items) {
    $normal = stemStudioNormalizeDraft($draft(...$items));
    $before = approvalState();
    foreach ([
        static fn() => stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $revision, $normal),
        static fn() => stemStudioLibraryEntries($DBH, $normal, true),
        static fn() => stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $revision, $draft(...$items)),
    ] as $request) {
        $error = approvalRefusal($request);
        approvalCheck($error !== null && str_contains($error->getMessage(), 'approval'),
            "Unapproved import was not refused ($n)");
        approvalCheck(approvalState() === $before, "A refused request wrote something ($n)");
    }
    if ($n === 1) approvalCheck(str_contains($error->getMessage(), 'Question 2'), 'The refusal did not name the card');
}

// Preview, trial scoring and the accepted list all work before approval.
$checks = stemStudioCheckDraft($DBH, ['questions'=>[stemStudioPrivatePreviewItem($auto)]], true);
approvalCheck(!isset($checks[0]['error']), 'Preview needed approval');
$trial = static function (array $item, array $responses) use ($DBH): array {
    return array_column(stemStudioTrial($DBH, $item, $responses, true)['parts'], 'credit');
};
approvalCheck($trial($auto, ['qn0'=>'4']) === [1.0] && $trial($auto, ['qn0'=>'5']) === [0.0], 'Trial before approval');

// Every listed form scores as the card says.
$CFG['GEN']['stem_cell_meaning'] = true;
$cards = [
    'number' => ['type'=>'number', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'Give the y-intercept of y = 2x + 5.',
        'number'=>'5'],
    'decimal' => ['type'=>'number', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'What is 25 / 2?', 'number'=>'12.5'],
    'exact' => ['type'=>'number', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'What is 6 times 7?', 'number'=>'42',
        'tolerance'=>'0'],
    'string' => ['type'=>'string', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'Name the powerhouse of the cell. ___',
        'blankanswer'=>'mitochondria', 'blankalt1'=>'mitochondrion'],
    'choices' => ['type'=>'choices', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'Pick the warm color.',
        'correct'=>'red', 'wrong1'=>'blue', 'wrong2'=>'green'],
];
foreach ($cards as $name => $card) {
    $listed = stemStudioAcceptance($DBH, $card, true)['fields'];
    approvalCheck(count($listed) === 1 && $listed[0]['key'] !== '' && $listed[0]['rules'] !== [], "Nothing listed for $name");
    if ($name === 'choices') {
        approvalCheck($listed[0]['key'] === 'red', 'The correct choice is not named');
        continue;
    }
    $field = $listed[0];
    foreach (array_merge([$field['key']], $field['also'], $field['added'], $field['accepted']) as $text)
        approvalCheck($trial($card, ['qn0'=>$text]) === [1.0], "$name lists $text, which the scorer refuses");
    foreach ($field['rejected'] as $text)
        approvalCheck($trial($card, ['qn0'=>$text]) !== [1.0], "$name says $text is wrong, but it scores");
    $rules = implode(' ', $field['rules']);
    if ($name === 'decimal') approvalCheck(str_contains($rules, 'Exact value only') &&
        str_contains($rules, 'To accept close answers') && !str_contains($rules, '%'),
        'The imported default is not shown: '.$rules);
    if ($name === 'exact') approvalCheck(str_contains($rules, 'Exact value only'), 'Exactness is not shown: '.$rules);
    if ($name === 'string') approvalCheck(str_contains($rules, 'AI'), 'Nothing is said about AI: '.$rules);
}
approvalCheck(approvalRefusal(static fn() => stemStudioAcceptance($DBH, ['number'=>''] + $cards['number'], true)) !== null,
    'An empty key still listed answers');

// Where the site lets a model judge a response, the card and the trial say so.
// The listing itself scores with the fixed rules and calls nothing.
$CFG['GEN']['stem_ai_response_text'] = true;
$CFG['GEN']['stem_ai_url'] = 'http://127.0.0.1:9';
$CFG['GEN']['stem_ai_model'] = 'fixture';
approvalCheck(stemStudioCanGradeWithAi(), 'The fixture does not switch AI grading on');
$words = ['type'=>'multipart', 'points'=>2, 'worksheetImport'=>true, 'prompt'=>'Name each organelle.', 'parts'=>[
    ['type'=>'string', 'points'=>1, 'prompt'=>'Packages proteins ___', 'blankanswer'=>'Golgi apparatus'],
    ['type'=>'string', 'points'=>1, 'prompt'=>'Makes most ATP ___', 'blankanswer'=>'mitochondria']]];
foreach (stemStudioAcceptance($DBH, $words, true)['fields'] as $field)
    approvalCheck(($field['ai'] ?? false) === true && str_contains(implode(' ', $field['rules']), 'AI may suggest'),
        'The AI check is not stated: '.implode(' ', $field['rules']));
$check = stemStudioCheckDraft($DBH, ['questions'=>[stemStudioPrivatePreviewItem($words)]], true)[0];
approvalCheck(($check['aiCheck'] ?? false) === true, 'The trial was not told about the AI check');
$CFG['GEN']['stem_cell_meaning'] = false;
foreach (stemStudioAcceptance($DBH, $words, true)['fields'] as $field)
    approvalCheck(!isset($field['ai']) && !str_contains(implode(' ', $field['rules']), 'AI may'), 'Claimed an AI check');
unset($CFG['GEN']['stem_ai_response_text'], $CFG['GEN']['stem_ai_url'], $CFG['GEN']['stem_ai_model']);

// A key the importer could not call exact or rounded waits for the teacher.
// Its listing shows what it is scored with, and approval releases it.
$unsure = ['sourceWarning'=>stemStudioPrecisionNotice('number')] + $cards['decimal'];
$unsure['verified'] = $unsure['answerVerified'] = false;
approvalCheck(stemStudioPrecisionHeld($unsure) && stemStudioVerification($unsure) === null, 'Not held');
approvalCheck(str_contains(implode(' ', stemStudioAcceptance($DBH, $unsure, true)['fields'][0]['rules']), 'Exact value only'),
    'The listing does not show how a held key is scored');
approvalCheck(approvalRefusal(static fn() => stemStudioRequireTeacherApproval([$unsure])) !== null &&
    approvalRefusal(static fn() => stemStudioCompileQuestion($unsure, true)) !== null, 'A held key went through');
stemStudioRequireTeacherApproval([['approved'=>true] + $unsure]);
approvalCheck(!isset(stemStudioCheckDraft($DBH, ['questions'=>[['approved'=>true] + $unsure]], true)[0]['error']),
    'Approval did not release the held key');

// An empty key names the field and says where it is.
$empty = [
    [['number'=>''] + $cards['number'], 'Correct number', ['field'=>'number']],
    [['type'=>'multipart', 'points'=>2, 'worksheetImport'=>true, 'prompt'=>'Answer both parts.', 'parts'=>[
        ['type'=>'number', 'points'=>1, 'prompt'=>'First', 'number'=>'1'],
        ['type'=>'string', 'points'=>1, 'prompt'=>'Second ___', 'blankanswer'=>'']]],
        'Correct text', ['field'=>'blankanswer', 'part'=>1]],
    [['type'=>'table', 'points'=>1, 'worksheetImport'=>true, 'prompt'=>'Complete the table.',
        'table'=>['rows'=>[['Item','Answer'], ['A', ['answer'=>'']]]]], 'Row 1, column 2', ['row'=>1, 'col'=>1]],
];
foreach ($empty as [$item, $label, $at]) {
    foreach ([false, true] as $approved) {
        $check = stemStudioCheckDraft($DBH, ['questions'=>[['approved'=>$approved] + $item]], true)[0];
        approvalCheck(str_contains($check['error'] ?? '', $label) && ($check['at'] ?? null) === $at,
            "Empty key not named: $label / ".($check['error'] ?? 'no error'));
    }
}
$hand = stemStudioCheckDraft($DBH, ['questions'=>[['type'=>'number','points'=>1,'prompt'=>'x','number'=>'']]], true)[0];
approvalCheck(isset($hand['error']) && !isset($hand['at']), 'A hand-written draft changed');

// Approval lets the same cards through both doors.
$ready = stemStudioNormalizeDraft($draft(['approved'=>true] + $auto, $typed));
approvalCheck(count(stemStudioLibraryEntries($DBH, $ready, true)) === 2, 'Approved cards were refused by the library');
$before = count(approvalState()['imas_questions']);
stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $revision, $ready);
approvalCheck(count(approvalState()['imas_questions']) === $before + 2, 'Approved cards were not added');

// A margin the teacher turned on is in the stored question after publishing.
$margin = ['type'=>'number', 'title'=>'Ten thirds', 'points'=>1, 'worksheetImport'=>true, 'approved'=>true,
    'prompt'=>'What is 10/3? ___', 'number'=>'3.33', 'roundMatch'=>['key'=>'3.33','places'=>2]];
$revision = (int)$DBH->query('SELECT revision FROM imas_stemstudio WHERE kind=\'draft\'')->fetchColumn();
stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $revision, stemStudioNormalizeDraft($draft($margin)));
$stored = $DBH->query('SELECT control FROM imas_questionset ORDER BY id DESC LIMIT 1')->fetchColumn();
approvalCheck(str_contains($stored, 'stemstudiomargin(getstuans($stuanswers,$thisq),2,"3.33"'),
    "Published question lost the margin: $stored");
approvalCheck(str_contains(json_encode(stemStudioLibraryEntries($DBH, stemStudioNormalizeDraft($draft($margin)), true)),
    'stemstudiomargin('), 'Library entry lost the margin');

echo "$count teacher approval checks passed\n";
