<?php
// php tests/stemstudio_vector_privacy.php
// SQLite only. No PDF tools, external models, browser, image writes or live accounts.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figurepoints');
require __DIR__ . '/sim_engine.php';
require_once __DIR__ . '/../includes/stemstudiolibrary.php';
require_once __DIR__ . '/../includes/stemstudiopublished.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';
require_once __DIR__ . '/../includes/stemstudiotrial.php';
require_once __DIR__ . '/../includes/stemstudioindependent.php';
require_once __DIR__ . '/../includes/stemstudioconversion.php';

$CFG['GEN']['filesigsecret'] = [random_bytes(32)];
$courseenddate = 2000000000;
$checks = 0;
function vectorCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

$diagram = [
    'id'=>'studio-'.hash('sha256', 'edited raster'), 'alt'=>'Wave on a marked scale',
    'originalCrop'=>['id'=>'studio-'.hash('sha256', 'original crop'), 'alt'=>'PrivateCropDescription'],
    'pdfDrawing'=>[
        'version'=>1, 'width'=>120, 'height'=>80,
        'paths'=>[['d'=>[['M',2,3],['L',77,22]], 'fill'=>null, 'stroke'=>'#c52314',
            'lineWidth'=>1, 'cap'=>'butt', 'join'=>'round', 'rule'=>'nonzero']],
        'labels'=>[['text'=>'PrivateVectorLabel', 'x'=>60, 'y'=>42, 'width'=>90, 'height'=>8, 'color'=>'#000000']],
    ],
];
$item = ['type'=>'string', 'title'=>'Wave reading', 'prompt'=>'Name the pattern ___.', 'points'=>1,
    'blankanswer'=>'TideMarker42', 'diagram'=>$diagram, 'sourcePage'=>2, 'worksheetImport'=>true,
    'approved'=>true, 'referenceKey'=>'PrivateTeacherReference'];
$draft = stemStudioNormalizeDraft(['title'=>'Reading scales', 'questions'=>[$item],
    'library'=>['book'=>'Practice', 'chapter'=>'Figures', 'section'=>'Waves']]);

// Precreate a revision so this exercises the real optimistic update on SQLite.
$DBH->exec("CREATE TABLE imas_stemstudio (
    assessmentid INT, ownerid INT, kind TEXT, revision INT, document TEXT, modified INT);
    INSERT INTO imas_stemstudio VALUES (1,2,'draft',1,'{}',0)");
stemStudioSave($DBH, 1, 2, 'draft', 1, $draft);
$saved = stemStudioLoad($DBH, 1, 2, 'draft')['document']['questions'][0];
vectorCheck($saved['diagram'] === $diagram, 'Lost private editor state saving the draft');
vectorCheck(stemStudioLoad($DBH, 1, 9, 'draft')['document'] === null, 'Another owner read the draft');
vectorCheck(stemStudioPublishedSource($saved)['diagram'] === $diagram, 'Lost generated IDs on publication');

$private = ['pdfDrawing', 'originalCrop', 'PrivateVectorLabel', '#c52314', 'PrivateCropDescription',
    $diagram['originalCrop']['id'], 'PrivateTeacherReference'];
function vectorRedacted(string $where, array $data, bool $hideKey = false): void {
    global $private, $item, $checks;
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    foreach ($private as $token) {
        if (str_contains($json, $token)) throw new RuntimeException("Private figure data in $where");
    }
    if ($hideKey && str_contains($json, $item['blankanswer'])) throw new RuntimeException("Answer leaked in $where");
    ++$checks;
}

// Exercise actual model request builders, including answer-blind passes.
$writer = stemStudioKeyRequest($saved, 1);
$blind = stemStudioBlindProblem($saved, 1);
vectorCheck($writer['figureRequired'] && $blind['imageRequired'], 'Model requests stopped requiring the picture');
vectorRedacted('writer and blind solver', [$writer, $blind], true);
vectorRedacted('draft repair', stemStudioDraftModelItem($saved));

// Stand in for the edited PNG with known local art. Never touch the shared image store.
$saved['diagram']['id'] = 'native-wave';
$images = stemStudioKeyImages([1=>$saved], [$writer]);
vectorCheck(count($images) === 2 && base64_decode($images[1]['source']['data'], true) ===
    file_get_contents(__DIR__ . '/../img/quickscience/waves.png'), 'Solver did not get just the selected raster');
vectorRedacted('model image blocks', $images, true);
$draft['questions'] = [$saved];
$compiled = stemStudioCompileQuestion($saved, true);
$library = stemStudioLibraryEntries($DBH, $draft, true);
vectorRedacted('native question and shared library', [$compiled, $library]);
$changed = $saved;
$changed['diagram']['pdfDrawing']['labels'][0]['text'] = 'ReplacementLabel';
vectorCheck(stemStudioAnswerSeal($saved) !== stemStudioAnswerSeal($changed), 'Stale verification survived an edit');
vectorCheck(stemStudioCompileQuestion($changed, true) === $compiled, 'Private data affects native output');
$edited = $draft;
$edited['questions'] = [$changed];
vectorCheck(stemStudioLibraryEntries($DBH, $edited, true) === $library, 'Editor data affects the shared copy');
vectorCheck(stemStudioDraftModelItem($saved) === stemStudioDraftModelItem($changed), 'Editor state affects draft repair');
$check = stemStudioCheckDraft($DBH, $draft, true);
vectorCheck(($check[0]['scoredParts'] ?? 0) === 1, 'No successful native score check');
vectorRedacted('preview', $check, true);
foreach (['TideMarker42'=>1, 'not a wave'=>0] as $response=>$credit) {
    $trial = stemStudioTrial($DBH, $saved, ['qn0'=>$response], true);
    vectorCheck(($trial['parts'][0]['credit'] ?? -1) == $credit, 'Incorrect trial grade');
    vectorRedacted('trial', $trial, true);
}

// A real assigned question and its separate teacher-only copy. Only columns used
// by AssessInfo, the standalone renderer and the published membership query.
$DBH->exec("CREATE TABLE imas_assessments (
    id INT, courseid INT, name TEXT, ver INT, eqnhelper INT, showtips INT, enddate INT, defattempts INT,
    defpenalty TEXT, defregenpenalty TEXT, displaymethod TEXT, submitby TEXT, defregens INT, showans TEXT,
    minscore INT, timelimit INT, overtime_grace INT, noprint INT, intro TEXT, extrefs TEXT, msgtoinstr INT,
    posttoforum INT, ptsposs INT, reviewdate INT, password TEXT, allowlate INT, LPcutoff INT, showwork INT,
    avail INT, shuffle INT, itemorder TEXT, defpoints INT);
    INSERT INTO imas_assessments VALUES (1,1,'Waves',2,0,0,2000000000,1,'0','0','full','by_question',
        1,'never',0,0,0,0,'','',0,0,1,0,'',0,0,0,0,6,'[6]',1);
    CREATE TABLE imas_questions (
        id INT, assessmentid INT, questionsetid INT, points INT, attempts INT, penalty TEXT, regen INT,
        showans TEXT, showhints INT, showwork INT, partpoints TEXT);
    INSERT INTO imas_questions VALUES (6,1,7,1,1,'0',1,'N',0,0,NULL);
    CREATE TABLE imas_questionset (
        id INT, description TEXT, qtype TEXT, qtext TEXT, control TEXT, qcontrol TEXT, answer TEXT, solution TEXT,
        solnopts INT, hasimg INT, a11yalttype INT, a11yalt INT, solutionopts INT, lastmoddate INT,
        ownerid INT, deleted INT, replaceby INT)");
$DBH->beginTransaction();
$DBH->prepare("INSERT INTO imas_questionset VALUES (7,?,?,?,?,'','','',0,0,0,0,0,0,2,0,0)")
    ->execute([$compiled['description'], $compiled['type'], $compiled['text'], $compiled['control']]);
stemStudioSavePublished($DBH, 1, 2, [[6,7,$saved]]);
$DBH->commit();
$list = stemStudioPublishedList($DBH, 1, 2);
vectorCheck(array_column($list, 'id') === [6], 'Missing teacher copy');
vectorRedacted('assigned menu', $list, true);
$copy = stemStudioPublishedCopy($DBH, 1, 2, 6);
vectorCheck($copy['diagram'] === $saved['diagram'] && $copy['blankanswer'] === $item['blankanswer'] &&
    $copy['sourceDetached'] && !array_key_exists('approved', $copy), 'Copy lost editor data or inherited approval');
$copy['diagram']['pdfDrawing']['labels'][0]['text'] = 'Follow-up edit';
vectorCheck(stemStudioPublishedCopy($DBH, 1, 2, 6)['diagram'] === $saved['diagram'], 'Copy edited the assignment');
vectorCheck(stemStudioPublishedList($DBH, 1, 9) === [], 'Another owner listed a private copy');
try {
    stemStudioPublishedCopy($DBH, 1, 9, 6);
    throw new RuntimeException('Another owner opened the private copy');
} catch (InvalidArgumentException $expected) {}

$row = $DBH->query('SELECT * FROM imas_questionset WHERE id=7')->fetch(PDO::FETCH_ASSOC);
$student = stemStudioRender($DBH, $row, 7, false, false);
vectorRedacted('student render', $student, true);
$sheet = stemStudioPortableWorksheet(stemStudioValidateWorksheet(stemStudioWorksheetSeed($DBH, 1, 1, 0)));
vectorRedacted('portable teacher worksheet', $sheet);
$paper = $sheet['questions'][0];
vectorCheck(str_contains($paper['key'], $item['blankanswer']), 'Lost the separate teacher answer');
vectorRedacted('student print', [$paper['html'], $sheet['figures'] ?? []], true);
foreach ([$student['html'], $paper['html']] as $html) {
    vectorCheck(str_contains($html, '/img/quickscience/waves.png') && str_contains($html, $diagram['alt']),
        'Lost the visible diagram or description');
}
$DBH->exec("INSERT INTO imas_questionset (id, ownerid, description, deleted, replaceby) VALUES (8,2,'New',0,0);
    UPDATE imas_questions SET questionsetid=8 WHERE id=6");
vectorCheck(stemStudioPublishedList($DBH, 1, 2) === [], 'Stale private copy visible after replacement');
echo "Studio vector privacy: $checks checks passed\n";
