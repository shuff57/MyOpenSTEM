<?php

// Run from a configured MyOpenSTEM install: php tests/stemstudio_tests.php
// The tests render and score synthetic questions without writing course data.
if (PHP_SAPI !== 'cli') {
    exit;
}

chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioworksheet.php';
require_once 'includes/stemstudiograding.php';
require_once 'includes/stemstudiosource.php';
require_once 'includes/stemstudiopdf.php';
require_once 'includes/stemstudiobookdrafts.php';
require_once 'includes/dadquestionimport.php';
require_once 'includes/vendor/vershion/worksheet-package.php';
$myrights = 40;
$_SESSION['graphdisp'] = 1;
$_SESSION['mathdisp'] = 9;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1];

$checks = 0;
function verifyStudio(bool $condition, string $label): void {
    global $checks;
    $checks++;
    if (!$condition) {
        fwrite(STDERR, $label . PHP_EOL);
        exit(1);
    }
}

$licenseDraft = ['title' => 'Probability practice', 'library' => ['book' => 'Practice', 'chapter' => 'Probability', 'section' => 'Events'],
    'sourceLabel' => 'Adapted from OpenIntro Statistics', 'questions' => [[
        'title' => 'Complement', 'type' => 'number', 'points' => 1, 'prompt' => 'Find 1 − 0.25.', 'number' => '0.75',
    ]]];
$defaultLicense = stemStudioLibraryEntries($DBH, $licenseDraft, false)[0];
$explicitLicense = stemStudioLibraryEntries($DBH, $licenseDraft, false, QUESTION_LICENSE_CC_BY_SA_30)[0];
verifyStudio($defaultLicense['license'] === null && $explicitLicense['license'] === QUESTION_LICENSE_CC_BY_SA_30 &&
    $defaultLicense['fingerprint'] === $explicitLicense['fingerprint'],
    'Expected an explicitly licensed seed to retain its selected license without creating a duplicate question');

$shelf = "<script>\nconst UNITS = " . json_encode([['2', 'Linear functions', [
    ['num' => '2.1', 'title' => 'Growth', 'read' => '../../integrated-math-1/chapter-2-linear-functions/2.1_growth.html'],
    ['num' => '2.2', 'title' => 'Slope', 'read' => '../../integrated-math-1/chapter-2-linear-functions/2.2_slope.html'],
    ['num' => '2.3', 'title' => 'Review', 'read' => null],
]]], JSON_THROW_ON_ERROR) . ";\n</script>";
$slug = stemStudioBookSlug('https://oerbookshelf.app/shelf/integrated-math-1/');
$chapter = stemStudioBookshelfSections($shelf, $slug, '2');
verifyStudio($chapter['title'] === 'Linear functions' && $chapter['sections'] === [[
    'path' => '/integrated-math-1/chapter-2-linear-functions/2.1_growth', 'title' => 'Growth', 'number' => '2.1',
], [
    'path' => '/integrated-math-1/chapter-2-linear-functions/2.2_slope', 'title' => 'Slope', 'number' => '2.2',
]], 'Expected the public chapter section and its canonical path');
$catalog = stemStudioBookshelfCatalog('<title>Integrated Math 1</title>' . $shelf, $slug);
verifyStudio($catalog['url'] === 'https://oerbookshelf.app/shelf/integrated-math-1/' && $catalog['title'] === 'Integrated Math 1'
    && $catalog['chapters'][0]['sections'] === [['number' => '2.1', 'title' => 'Growth'], ['number' => '2.2', 'title' => 'Slope']],
    'Expected a saved catalog with readable section labels and no section URLs');
verifyStudio(stemStudioDecodeCourseBooks(json_encode($catalog, JSON_THROW_ON_ERROR)) === [$catalog],
    'Expected an existing single-book catalog to load as a list with its metadata intact');
$secondCatalog = array_replace($catalog, ['url' => 'https://oerbookshelf.app/shelf/algebra-1/', 'title' => 'Algebra 1']);
verifyStudio(stemStudioDecodeCourseBooks(json_encode([$catalog, $secondCatalog], JSON_THROW_ON_ERROR)) === [$catalog, $secondCatalog],
    'Expected both catalogs to load in saved order');
verifyStudio(stemStudioDecodeCourseBooks(null) === [], 'Expected an empty list for courses without a book');
if (stemStudioPdfAvailable()) {
    $samplePdf = __DIR__ . '/../docs/GettingStarted.pdf';
    verifyStudio(stemStudioPdfPageCount($samplePdf) === 8, 'Expected Poppler to identify the reference PDF page count');
    $pages = stemStudioPdfSelectedPages($samplePdf, 2, 3);
    verifyStudio(array_column($pages, 'number') === [2, 3] && str_starts_with($pages[0]['text'], 'The Course Page')
        && str_starts_with($pages[1]['text'], 'Adding a Block or Folder'), 'Expected only the two selected PDF pages with the original PDF page numbers');
}
$outline = '<pdf2xml><outline><item page="1">Contents</item><item page="2">Part 1: Algebra</item><outline>' .
    '<item page="3">Chapter 1: Linear Models</item><outline><item page="6">1.1 Practice</item></outline>' .
    '<item page="13">Chapter 2: Functions</item></outline><item page="22">Index</item></outline></pdf2xml>';
verifyStudio(stemStudioPdfOutlineChapters($outline, 24) === [
    ['title' => 'Chapter 1: Linear Models', 'firstPage' => 3, 'lastPage' => 12],
    ['title' => 'Chapter 2: Functions', 'firstPage' => 13, 'lastPage' => 21],
], 'Expected chapter bookmarks to use physical PDF pages and skip parts, sections and the index');
$numberedOutline = '<pdf2xml><outline><item page="1">Preface</item><item page="2">1 Linear Models</item>' .
    '<outline><item page="3">1.1 Exercises</item></outline><item page="5">2 Functions</item>' .
    '<item page="8">A Exercise solutions</item><item page="10">B Data sets within the text</item>' .
    '<item page="11">C Distribution tables</item></outline></pdf2xml>';
verifyStudio(stemStudioPdfOutlineChapters($numberedOutline, 12) === [
    ['title' => '1 Linear Models', 'firstPage' => 2, 'lastPage' => 4],
    ['title' => '2 Functions', 'firstPage' => 5, 'lastPage' => 7],
], 'Expected numbered chapter bookmarks to end before lettered answer keys and reference tables');
$headedPdfText = "Contents\nChapter 1 · Linear Models .... 3\nChapter 2 · Functions .... 5\f" .
    "Chapter 1\nLinear Models\nLesson text\fChapter 1\nRunning heading and exercises\f" .
    "Chapter 2: Functions\nLesson text\fAppendix A\nReference table\f";
verifyStudio(stemStudioPdfTextChapters($headedPdfText, 5) === [
    ['title' => 'Chapter 1 · Linear Models', 'firstPage' => 2, 'lastPage' => 3],
    ['title' => 'Chapter 2: Functions', 'firstPage' => 4, 'lastPage' => 4],
], 'Expected text chapter detection to ignore contents entries and repeated headings');
verifyStudio(stemStudioPdfTextChapters("Practice problems\nFind the next value.\f", 1) === [],
    'Expected an unstructured PDF to fall back to page ranges');
$oversizedSections = array_map(fn($number) => ['title' => 'Section ' . $number, 'num' => '3.' . $number,
    'read' => '../../integrated-math-1/chapter-3-examples/3.' . $number . '_example.html'], range(1, 15));
$largeShelf = 'const UNITS = ' . json_encode([['3', 'Examples', $oversizedSections]], JSON_THROW_ON_ERROR) . ';';
$sampled = stemStudioBookshelfSections($largeShelf, $slug, '3', sampleLargeChapter: true);
verifyStudio($sampled['sampled'] && count($sampled['sections']) === 12 && $sampled['sections'][0]['number'] === '3.1'
    && $sampled['sections'][11]['number'] === '3.15', 'Expected a large chapter to sample across the chapter instead of dropping the end');
$bankSummary = stemStudioBookDraftsSummary(['chapters' => [
    ['key' => '1', 'draft' => ['questions' => [['title' => 'Question']]], 'checked' => true],
    ['key' => '2', 'claim' => 'internal', 'claimedUntil' => time() + 300],
]]);
verifyStudio($bankSummary['chapters'] === [
    ['key' => '1', 'checked' => true, 'questionCount' => 1, 'running' => false],
    ['key' => '2', 'questionCount' => 0, 'running' => true],
], 'Expected chapter summaries to show progress without exposing stored questions or claim tokens');
$bankQuestion = stemStudioBookDraftItem(['type' => 'multipart', 'title' => '6.1–6.2 Geometry practice', 'points' => 11,
    'parts' => [['type' => 'number', 'points' => 3], ['type' => 'essay', 'points' => 7]]],
    ['6.1' => 'Congruence'], 'Geometry reference');
verifyStudio($bankQuestion['points'] === 10 && !isset($bankQuestion['librarySection']) && $bankQuestion['sourceLabel'] === 'Geometry reference',
    'Expected generated multipart totals to match part points and topic ranges to stay in chapter practice');
$singleSection = stemStudioBookshelfSections($shelf, $slug, '2', '2.2');
verifyStudio(count($singleSection['sections']) === 1 && $singleSection['sections'][0]['number'] === '2.2',
    'Expected only the selected section to be included in a book reference');
try {
    stemStudioBookshelfSections($shelf, $slug, '2', '4.1');
    verifyStudio(false, 'A section outside the selected chapter was accepted');
} catch (InvalidArgumentException $expected) {
    verifyStudio(true, 'Expected the reference section to belong to the selected chapter');
}
$chapterText = stemStudioBookshelfSectionText('<main id="main-content"><h2>Growth</h2><script>hidden()</script><p>Rate of change</p></main>');
verifyStudio(str_contains($chapterText, 'Rate of change') && !str_contains($chapterText, 'hidden()'), 'Expected only chapter content');
try {
    stemStudioBookSlug('https://example.invalid/shelf/integrated-math-1/');
    verifyStudio(false, 'An unrelated source host was accepted');
} catch (InvalidArgumentException $expected) {
    verifyStudio(true, 'Expected the bookSHelf source host');
}
$pdf = stemStudioWorksheetAttachment(base64_encode("%PDF-1.7\n"));
verifyStudio($pdf['type'] === 'document' && $pdf['source']['media_type'] === 'application/pdf', 'Expected a PDF document attachment');
$picture = stemStudioWorksheetAttachment(base64_encode(file_get_contents('img/quickscience/waves.png')));
verifyStudio($picture['type'] === 'image' && $picture['source']['media_type'] === 'image/png', 'Expected a PNG image attachment');

verifyStudio(stemStudioComposerSetup(['type' => '', 'difficulty' => '', 'figure' => '']) === [],
    'Let AI choose leaves all composer preferences open');
verifyStudio(stemStudioComposerSetup(['type' => 'trig', 'difficulty' => 'medium', 'figure' => 'none']) ===
    ['type' => 'trig', 'difficulty' => 'medium', 'figure' => 'none'],
    'Keep the selected question type, difficulty and no-reference-figure preference');
try {
    stemStudioComposerSetup(['figure' => 'custom']);
    verifyStudio(false, 'An unsupported composer figure was accepted');
} catch (InvalidArgumentException $expected) {
    verifyStudio(true, 'Only supported figures can be chosen in the composer');
}

$wave = ['title' => 'Wave', 'type' => 'multipart', 'prompt' => 'Study the wave.', 'figure' => 'wave', 'points' => 5,
    'parts' => [
        ['type' => 'number', 'prompt' => 'Find the wavelength.', 'number' => '4', 'points' => 2],
        ['type' => 'essay', 'prompt' => 'Explain your result.', 'points' => 3],
    ]];
$trig = ['title' => 'Sine', 'type' => 'trig', 'wave' => 'sin', 'amplitude' => '1', 'midline' => '0',
    'gradeaxes' => '1', 'gradebounds' => '1', 'points' => 6];
$chemistry = ['type' => 'chemeqn', 'prompt' => 'Balance the formation of water.', 'equation' => '2H2 + O2 -> 2H2O', 'points' => 3];
$algebra = ['type' => 'numfunc', 'prompt' => 'Expand (x+1)^2.', 'expression' => 'x^2+2x+1', 'variables' => 'x', 'points' => 2];
$blank = ['type' => 'string', 'prompt' => 'The highest point of a wave is a ___.', 'blankanswer' => 'crest', 'points' => 1];
$results = stemStudioCheckDraft($DBH, ['questions' => [$wave, $trig, $chemistry, $algebra, $blank]], true);
verifyStudio(count($results) === 5, 'Expected one result per question');
foreach ($results as $index => $result) {
    verifyStudio(!isset($result['error']), 'Question ' . ($index + 1) . ': ' . ($result['error'] ?? ''));
    verifyStudio($result['seeds'] === [7, 99, 4242], 'Expected three rendering seeds');
    verifyStudio($result['scoredParts'] === ($index === 1 ? 0 : 1), 'Unexpected native scoring coverage');
}
verifyStudio(str_contains($results[0]['html'], '/img/quickscience/waves.png'), 'Expected the shared wave figure');
verifyStudio(str_contains($results[1]['html'], 'Plot the five key points'), 'Expected the five-point radian graph');
verifyStudio(isset(stemStudioCheckDraft($DBH, ['questions' => [$trig]], false)[0]['error']), 'Expected axes validation');
$compiledTrig = stemStudioCompileQuestion($trig, true);
$xmin = evalbasic('-pi/2', true);
$xmax = evalbasic('5*pi/2', true);
[$width, $height] = getsnapwidthheight($xmin, $xmax, -2, 2, 600, 300, evalbasic('pi/4') . ':0.5');
$dots = [];
foreach ([0, 1, 0, -1, 0] as $i => $y) {
    $x = evalbasic($i . '*pi/2', true);
    $dots[] = '(' . round(5 + ($x - $xmin) * ($width - 10) / ($xmax - $xmin)) . ',' .
        round($height - 5 - ($y + 2) * ($height - 10) / 4) . ')';
}
$choices = ['qn1000' => '1', 'qn1001' => '2', 'qn1002' => '1', 'qn1003' => '1'];
foreach ([5, 4] as $dotCount) {
    $_POST = $choices + ['qn1004' => implode(';;', ['', implode(',', array_slice($dots, 0, $dotCount)), '', '', ''])];
    $score = stemStudioStandalone($DBH, $compiledTrig, 7, true)->scoreQuestion(0)['raw'];
    verifyStudio(array_map('floatval', array_slice($score, 0, 4)) === [1.0, 1.0, 1.0, 1.0],
        'Expected full credit for correct axis bounds and scale');
    verifyStudio(((float)$score[4] === 1.0) === ($dotCount === 5), 'Expected all five required dots for full credit');
}
$_POST = ['qn1000' => '0', 'qn1001' => '0', 'qn1002' => '0', 'qn1003' => '0', 'qn1004' => ''];
$wrongAxes = stemStudioStandalone($DBH, $compiledTrig, 7, true)->scoreQuestion(0)['raw'];
verifyStudio(array_map('floatval', $wrongAxes) === [0.0, 0.0, 0.0, 0.0, 0.0], 'Expected zero for wrong bounds and scale');
$_POST = [];
$bad = $wave;
$bad['points'] = 4;
verifyStudio(isset(stemStudioCheckDraft($DBH, ['questions' => [$bad]], true)[0]['error']), 'Expected part total validation');

$sheet = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [[
    'id' => '1234567890abcdef', 'title' => 'Wave', 'points' => 5, 'parts' => [2, 3],
    'html' => '<p>Graph `sin(x)` <img src="/img/quickscience/waves.png" alt="Wave" onerror="alert(1)"></p>'.
        '<script>alert(1)</script><div class="drawcanvas"><canvas></canvas></div>',
    'key' => 'Teacher answer', 'lines' => 4, 'pageBreak' => true,
]]]);
$item = $sheet['questions'][0];
verifyStudio($item['parts'] === [2, 3] && $item['pageBreak'] && $item['lines'] === 4, 'Expected worksheet layout and points');
verifyStudio(!str_contains($item['html'], 'alert(1)') && !str_contains($item['html'], '<canvas'), 'Expected static sanitized HTML');
verifyStudio(str_contains($item['html'], 'stem-worksheet-grid.svg') && str_contains($item['html'], 'waves.png'), 'Expected both figures');
verifyStudio(str_contains(stemStudioWorksheetWithTex($sheet)['questions'][0]['html'], '\('), 'Expected Word math input');
$sheet['questions'][0]['key'] = "Part 1. `sin(x)`\nPart 2. Teacher review";
$exported = stemStudioWorksheetWithTex($sheet, true)['questions'][0];
$keyWithoutDisplayStyle = str_replace('\displaystyle{', '', $exported['key']);
verifyStudio(str_contains($keyWithoutDisplayStyle, 'Part 1. \(\sin') && str_contains($exported['key'], "\nPart 2. Teacher review"),
    'Expected verSHion math in the answer key with part numbering intact');
verifyStudio(stemStudioAllowsHints('by_question', 'full', 0, false), 'Expected untimed homework hints');
verifyStudio(!stemStudioAllowsHints('by_assessment', 'full', 0, false), 'Expected no hints on by-assessment submissions');
verifyStudio(!stemStudioAllowsHints('by_question', 'full', 30, false), 'Expected no hints on timed questions');
verifyStudio(!stemStudioAllowsHints('by_question', 'skip', 0, true), 'Expected no hints on passworded questions');
verifyStudio(stemStudioRubric("Crests | 2\nHorizontal distance | 1") === [
    ['criterion' => 'Crests', 'max' => 2], ['criterion' => 'Horizontal distance', 'max' => 1],
], 'Expected a typed rubric');
$written = stemStudioRender($DBH, stemStudioCompileQuestion($wave, true), 7, true, false);
verifyStudio(stemStudioWrittenParts($written) === [1], 'Only the written part of the wave question can have a rubric');
$rubricWave = $wave;
$rubricWave['parts'][0]['rubric'] = 'An automatic answer should never have an AI rubric';
$rubricWave['parts'][1]['rubric'] = "Identifies consecutive crests | 1\nComputes their horizontal separation | 2";
verifyStudio(stemStudioDraftRubricOverrides($rubricWave, true) === ['rubric' => '', 'parts' => [1 => $rubricWave['parts'][1]['rubric']]],
    'Publish the supplied rubric on its written part only');
verifyStudio(stemStudioDraftModelItem($rubricWave)['parts'][1]['rubric'] === $rubricWave['parts'][1]['rubric'],
    'Keep the written rubric when submitting a question for repair');
$revised = $rubricWave;
$revised['parts'][0]['number'] = '5';
$revised['parts'][1]['rubric'] = 'Unexpected replacement | 1';
verifyStudio(stemStudioPreserveDraftRubrics($rubricWave, $revised)['parts'][1]['rubric'] === $rubricWave['parts'][1]['rubric'],
    'Keep an edited rubric when repair leaves the written prompt unchanged');
$revised['parts'][1]['prompt'] = 'Describe how the vertical axis shows amplitude.';
verifyStudio(stemStudioPreserveDraftRubrics($rubricWave, $revised)['parts'][1]['rubric'] === $revised['parts'][1]['rubric'],
    'Accept a revised rubric when repair changes its written prompt');
$essay = ['type' => 'essay', 'prompt' => 'Explain the result.', 'points' => 2, 'rubric' => 'Uses evidence | 2'];
verifyStudio(stemStudioDraftRubricOverrides($essay, true) === ['rubric' => 'Uses evidence | 2', 'parts' => []],
    'Publish a standalone written rubric at question scope');
verifyStudio(isset(stemStudioCheckDraft($DBH, ['questions' => [$wave]], true, true)[0]['error']) &&
    !isset(stemStudioCheckDraft($DBH, ['questions' => [$wave]], true)[0]['error']),
    'Flag missing generated rubrics while preserving existing manual drafts');
$essay['rubric'] = 'Criterion without a weight';
verifyStudio(isset(stemStudioCheckDraft($DBH, ['questions' => [$essay]], true)[0]['error']),
    'Reject a malformed edited rubric before publication');
$rubricExample = stemStudioRubricDraftExample($written, [1], $written['weights'], 5);
verifyStudio(str_contains($rubricExample['question'], '[Written answer for part 2]') &&
    str_contains($rubricExample['question'], '[Figure: Displacement versus distance.'), 'Drafting examples identify the written answer and describe the figure');
verifyStudio(str_contains(stemStudioRubricQuestionText($written['html'], [1]), 'Crests at 1 m and 5 m reach 3 cm.'),
    'Grading input preserves the data in the wave figure description');
verifyStudio($rubricExample['written_parts'][0]['maximum_points'] === 3.0, 'Drafting examples carry the written part value');
$drafts = [
    ['part' => 2, 'criteria' => [['criterion' => 'Compare the crest positions', 'points' => 2]]],
    ['part' => 1, 'criteria' => [['criterion' => 'Use the vertical scale', 'points' => 1]]],
];
verifyStudio(stemStudioFormatRubricDrafts($drafts, [1, 2]) === [
    ['part' => 0, 'text' => 'Use the vertical scale | 1'],
    ['part' => 1, 'text' => 'Compare the crest positions | 2'],
], 'Draft rubrics follow the requested part order');
foreach ([['part' => 1], ['part' => 3], ['criteria' => [['criterion' => "Unclear\ncriterion", 'points' => 2]]]] as $invalid) {
    try {
        stemStudioFormatRubricDrafts([$invalid + $drafts[0], $drafts[1]], [1, 2]);
        $didReject = false;
    } catch (RuntimeException $error) {
        $didReject = true;
    }
    verifyStudio($didReject, 'Reject duplicate parts, unrequested parts and malformed criterion text');
}
$rubricQuestions = [9 => ['questionSetId' => 92, 'label' => 'Wave', 'parts' => [1, 2]]];
$override = [9 => ['questionSetId' => 92, 'rubric' => 'Graph evidence | 2', 'parts' => [1 => 'Horizontal distance | 3', 2 => '  ']]];
$rubricSettings = ['rubric' => 'Clear reasoning | 1', 'rubricOverrides' => stemStudioValidateRubricOverrides($override, $rubricQuestions)];
verifyStudio(stemStudioResolveRubric($rubricSettings, 9, 92, 1) === ['text' => 'Horizontal distance | 3', 'scope' => 'part'],
    'Expected the part rubric to take precedence');
verifyStudio(stemStudioResolveRubric($rubricSettings, 9, 92, 2) === ['text' => 'Graph evidence | 2', 'scope' => 'question'],
    'Expected a blank part rubric to inherit from the question');
verifyStudio(stemStudioResolveRubric($rubricSettings, 9, 93, 1) === ['text' => 'Clear reasoning | 1', 'scope' => 'assignment'],
    'Expected a replacement question to inherit the assignment rubric');
verifyStudio(stemStudioResolveRubric(['rubric' => 'Clear reasoning | 1'], 9, 92, 1)['scope'] === 'assignment',
    'Existing assessment rubrics must work without an overrides field');
$writtenQuestions = $rubricQuestions + [10 => ['questionSetId' => 94, 'label' => 'Explanation', 'parts' => []]];
$covered = ['rubric' => '', 'rubricOverrides' => $rubricSettings['rubricOverrides'] +
    [10 => ['questionSetId' => 94, 'rubric' => 'Uses evidence | 2', 'parts' => []]]];
stemStudioValidateGradingRubrics($covered, $writtenQuestions);
verifyStudio(stemStudioResolveRubric($covered, 10, 94, 0)['scope'] === 'question',
    'Allow grading without an assignment rubric when question and part rubrics cover the assessment');
foreach ([
    ['Wave, part 3', [9 => ['questionSetId' => 92, 'rubric' => '', 'parts' => [1 => 'Horizontal distance | 3']]] + $covered['rubricOverrides']],
    ['Explanation', [10 => ['questionSetId' => 95, 'rubric' => 'Uses evidence | 2']] + $covered['rubricOverrides']],
] as [$missing, $overrides]) {
    $error = '';
    try {
        stemStudioValidateGradingRubrics(['rubric' => '', 'rubricOverrides' => $overrides], $writtenQuestions);
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
    verifyStudio(str_contains($error, $missing), 'Identify the uncovered question or part when a rubric is required');
}
stemStudioValidateGradingRubrics(['rubric' => 'Uses evidence | 1', 'rubricOverrides' => []], $writtenQuestions);
try {
    stemStudioValidateGradingRubrics(['rubric' => 'Missing criterion weight', 'rubricOverrides' => []], $writtenQuestions);
    $error = '';
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
}
verifyStudio(str_contains($error, 'Criterion | points'), 'Validate the format of a supplied assignment rubric');
try {
    stemStudioEvaluateResponse($DBH, ['document' => $covered], [
        'response' => 'An explanation', 'qid' => 10, 'questionSetId' => 95,
    ], 0);
    $error = '';
} catch (InvalidArgumentException $exception) {
    $error = $exception->getMessage();
}
verifyStudio(str_contains($error, 'Add a rubric for this written response'),
    'Stop before model evaluation if a replacement question no longer has a rubric');
try {
    $override[9]['parts'][0] = 'Numeric part | 2';
    stemStudioValidateRubricOverrides($override, $rubricQuestions);
    $didReject = false;
} catch (InvalidArgumentException $error) {
    $didReject = true;
}
verifyStudio($didReject, 'Expected automatic part rubric to be rejected');
verifyStudio(stemStudioEditableItemOrder('[8,{"type":"pool","n":2,"replace":1,"qids":[4,5],"grouplabel":"Wave"}]')
    === '8,2|1|Wave~4~5', 'Expected existing JSON pools to survive draft publication');
$dad = dadQuestionEditorFields(<<<'QUESTION'
// === NAME - DESCRIPTION: Add one ===
// === SET QUESTION TYPE TO: number ===
// === COMMON CONTROL ===
// === Fixed values ===
$answer = 3
// === QUESTION TEXT ===
What is `2 + 1`? $answerbox
// === ANSWER ===
$solutionguide = 'The sum is three.'
QUESTION);
verifyStudio($dad['qtype'] === 'number' && $dad['description'] === 'Add one' && $dad['solution'] === '$solutionguide' &&
    str_contains($dad['control'], '// === Fixed values ===') && str_contains($dad['qtext'], '$answerbox'),
    'Load DAD question sections into the normal question editor fields with their solution guide');
verifyStudio(stemStudioNormalizeRubricText("## Model\nStarts at seven (1.5pts): Gives t(1).\nRule (2.5pts)\n--- Model Response ---\nSample") ===
    "Model — Starts at seven — Gives t(1). | 3\nModel — Rule | 5", 'Import OGRE point ratios and descriptions without including the model response');
try {
    stemStudioNormalizeRubricText("Proof (2pts, 25%): Explain the result.");
    $didReject = false;
} catch (InvalidArgumentException $error) {
    $didReject = str_contains($error->getMessage(), 'percentage weights');
}
verifyStudio($didReject, 'Identify an OGRE rubric whose percentage weights cannot be silently converted');

$doc = fn(string $text) => ['type' => 'document',
    'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aR1sAAAAASUVORK5CYII=';
$figureId = hash('sha256', base64_decode($png));
$choiceStem = $doc('Choose the matching figure.');
$choiceStem['content'][] = ['type' => 'block-image', 'asset' => 'sha256:' . $figureId, 'alt' => 'Sample figure'];
$package = ['format' => 'test-parrot/package', 'formatVersion' => '0.1.0', 'questionBanks' => [
    ['id' => 'samples', 'record' => ['bank' => ['name' => 'Practice', 'questions' => [
        ['id' => 'choice', 'type' => 'multiple-choice', 'points' => 2, 'stem' => $choiceStem, 'choices' => [
            ['content' => $doc('First option'), 'correct' => false], ['content' => $doc('Second option'), 'correct' => true],
        ]],
        ['id' => 'parts', 'type' => 'multipart', 'points' => 5, 'stem' => $doc('Explain your reasoning.'), 'parts' => [
            ['stem' => $doc('Part prompt A'), 'points' => 2, 'suggestedAnswer' => $doc('Answer A')],
            ['stem' => $doc('Part prompt B'), 'points' => 3, 'suggestedAnswer' => $doc('Answer B')],
        ]],
    ]], 'media' => [['id' => 'sha256:' . $figureId, 'data' => $png]]]],
], 'exams' => [['name' => 'Practice test', 'positions' => [
    ['question' => ['bank' => 'samples', 'question' => 'parts']],
    ['question' => ['bank' => 'samples', 'question' => 'choice']],
]]]];
$imported = vershionWorksheet($package);
verifyStudio($imported['title'] === 'Practice test' && $imported['questions'][0]['parts'] === [2, 3] &&
    str_contains($imported['questions'][0]['key'], 'Part 2. Answer B') &&
    $imported['questions'][1]['key'] === 'B: Second option',
    'Follow the verSHion exam order and carry multipart weights and choice keys into the editable worksheet');
verifyStudio(isset($imported['figures'][$figureId]) && str_contains($imported['questions'][1]['html'], '#stem-worksheet-figure-' . $figureId) &&
    $imported === stemStudioValidateWorksheet($imported),
    'Keep validated, embedded figures attached through worksheet validation');
$titledPackage = $package;
$titledBank = &$titledPackage['questionBanks'][0]['record'];
$titledBank['generator'] = ['name' => 'MyOpenSTEM', 'version' => '2'];
array_unshift($titledBank['bank']['questions'][1]['stem']['content'],
    $doc('Read the directions first.')['content'][0],
    ['type' => 'heading', 'level' => 3, 'content' => [['type' => 'text', 'text' => 'Sequences & reasoning']]]);
$titled = vershionWorksheet($titledPackage);
verifyStudio($titled['questions'][0]['title'] === 'Sequences & reasoning' &&
    str_contains($titled['questions'][0]['html'], 'Read the directions first.') &&
    str_contains($titled['questions'][0]['html'], 'Explain your reasoning.') &&
    !str_contains($titled['questions'][0]['html'], 'Sequences'),
    'Recover the editable title from its heading while keeping directions and prompt text');
verifyStudio($titled['questions'][1]['title'] === '', 'Preserve a blank title in a MyOpenSTEM export');
$titledBank['generator']['version'] = '1';
$legacySheet = vershionWorksheet($titledPackage);
verifyStudio($legacySheet['questions'][0]['title'] === $imported['questions'][0]['title'] &&
    str_contains($legacySheet['questions'][0]['html'], 'Sequences &amp; reasoning'),
    'Preserve the original prompt headings and title fallback for older packages');
verifyStudio(vershionWorksheetLegacyMath('Prices are $5 or $10. Plot $y=2\cos(x)-1$ and use $0$ to $2\pi$.') ===
    'Prices are $5 or $10. Plot \(y=2\cos(x)-1\) and use \(0\) to \(2\pi\).', 'Render legacy verSHion math without changing prices');
verifyStudio(vershionWorksheetLegacyMath('Solve $$x^2=9$$.') === 'Solve \[x^2=9\].', 'Preserve display math from legacy packages');
$package['exams'][0]['positions'][1]['question']['question'] = 'missing';
try {
    vershionWorksheet($package);
    $didReject = false;
} catch (InvalidArgumentException $error) {
    $didReject = str_contains($error->getMessage(), 'is missing');
}
verifyStudio($didReject, 'Reject a broken exam reference instead of omitting a question');
echo $checks . " studio checks passed" . PHP_EOL;
