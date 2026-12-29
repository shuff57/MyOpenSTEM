<?php
// CLI only, using the existing Studio synthetic fixtures on a disposable install.
// Does not assign questions, change approvals or read student records.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';
$initial = $checks;
$private = 'PRIVATE_FIXTURE_MARKER';
$draft = ['title' => 'Fixture', 'reviewNotes' => $private, 'questions' => [
    ['title' => $private] + $wave, $chemistry, $blank, ['rubric' => $private] + $essay,
]];
$project = stemWorksheetSource($DBH, 0, 0, ['source' => 'draft', 'draft' => $draft], true, 'Fixture');
verifyStudio(count($project['questions']) === count($draft['questions']), 'Draft items must keep their slots');
verifyStudio(!array_filter(array_column($project['questions'], 'issue')), 'Printable fixtures should be ready');
verifyStudio($project['questions'][0]['parts'] === [2.0, 3.0], 'Native part points');
verifyStudio($project === stemStudioValidateWorksheet($project), 'Worksheet validation is stable');
$project['questions'][0]['key'] = $private;
$project['questions'][0]['pageBreak'] = true;
$project['questions'][0]['space'] = 'grid';
$project['questions'][1]['include'] = false;
$project['questions'][1]['html'] = $private;
$project['questions'][2]['html'] .= '<!--' . $private . '--><span aria-hidden="true">' . $private .
    '</span><p hidden>' . $private . '</p><span style="display: none;">' . $private . '</span>' .
    '<input type="hidden" value="' . $private . '"><script>' . $private . '</script>' .
    '<strong title="' . $private . '" data-answer="' . $private . '">.</strong>';
$project = stemStudioValidateWorksheet($project);
foreach (['docx', 'print'] as $format) {
    $student = stemWorksheetCheck($project, ['output' => $format]);
    verifyStudio(count($student['questions']) === 3, 'Only selected items go to student output');
    verifyStudio(!str_contains(json_encode($student), $private), 'Private fields, hidden content and excluded questions');
    foreach ($student['questions'] as $visible) {
        verifyStudio(!array_intersect(['qid', 'id', 'seed', 'title', 'key', 'diagram', 'rubric', 'control', 'versions'], array_keys($visible)),
            'Student projection must not carry internal or teacher fields');
    }
    verifyStudio($student['questions'][0]['space'] === 'grid' && $student['questions'][0]['pageBreak'], 'Keep response layout');
}
$key = stemWorksheetCheck($project, ['output' => 'key']);
verifyStudio($key['questions'][0]['key'] === $private && count($key['questions']) === 3, 'Key uses the same selection');
$project['versionCount'] = 2;
foreach ($project['questions'] as &$q) $q['versions'] = [stemWorksheetContent($q)];
unset($q);
$project['questions'][0]['versions'][0]['html'] = $project['questions'][2]['html'];
$project['questions'][0]['versions'][0]['key'] = 'OTHER_' . $private;
$project = stemStudioValidateWorksheet($project);
verifyStudio(stemWorksheetOutput($project, 'key', 1)['questions'][0]['key'] === 'OTHER_' . $private, 'Second key follows its version');
verifyStudio(stemWorksheetOutput($project, 'print', 0)['label'] === 'A' &&
    stemWorksheetOutput($project, 'print', 1)['label'] === 'B', 'Printable version labels');
verifyStudio(!str_contains(json_encode(stemWorksheetOutput($project, 'print', 0)), $private), 'Teacher information from a different version');
$project['questions'][0]['versions'][0]['issue'] = 'interactive';
foreach (['print', 'docx', 'key', 'vershion'] as $format) {
    try {
        stemWorksheetOutput($project, $format, 1);
        verifyStudio(false, 'Unresolved interactive item exported');
    } catch (InvalidArgumentException $e) {
        verifyStudio(str_contains($e->getMessage(), 'Question 1'), 'Name the item blocking export');
    }
}
$project['questions'][0]['include'] = false;
verifyStudio(count(stemWorksheetOutput($project, 'print', 1)['questions']) === 2, 'Teacher can explicitly exclude an unsupported item');
$project['questions'][2]['html'] .= '<img src="https://example.invalid/' . $private . '.png">';
$rejected = stemStudioValidateWorksheet($project);
verifyStudio($rejected['questions'][2]['issue'] === 'figure' && !str_contains($rejected['questions'][2]['html'], $private),
    'Do not fetch or silently drop external images');
verifyStudio(!str_contains(stemStudioWorksheetHtml('<a href="/private">' . $blank['prompt'] . '</a>'), 'href'), 'Links never leave a worksheet');
verifyStudio(!str_contains(stemStudioWorksheetHtml('<textarea>' . $private . '</textarea>'), $private), 'No submitted responses');
verifyStudio(stemWorksheetImagePath('/assessment/qimages/../getfile.php') === null &&
    stemWorksheetImagePath('/img/studio/sample.png?key=private') === null, 'Only static local artwork');
echo ($checks - $initial) . " worksheet export checks passed\n";
