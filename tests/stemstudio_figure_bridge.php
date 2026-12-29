<?php
// CLI test transport for stemstudio_figure_roundtrip.py. Use disposable qimages.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

$imasroot = '';
$db = new PDO('sqlite::memory:');
// Seed one synthetic row to use Studio's revision-checked UPDATE path. The
// first-write INSERT IGNORE is MySQL-specific and is outside this test.
$db->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER, ownerid INTEGER, kind TEXT,
    revision INTEGER, document TEXT, modified INTEGER)');
$db->exec("INSERT INTO imas_stemstudio VALUES (1,1,'draft',1,'{}',0)");
$revision = 1;
while (($line = fgets(STDIN)) !== false) {
    try {
        [$action, $body] = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        if ($action === 'save') {
            $draft = stemStudioNormalizeDraft($body);
            $saved = stemStudioSave($db, 1, 1, 'draft', $revision, $draft);
            $loaded = stemStudioLoad($db, 1, 1, 'draft');
            if ($loaded !== $saved) throw new RuntimeException('Changed draft on reload');
            $revision = $loaded['revision'];
            $item = $loaded['document']['questions'][0];
            $diagram = $item['diagram'];
            // Default catalog art and older bare IDs refer to immutable image
            // files. Only an applied edit should be regenerated into qimages.
            if (str_starts_with($diagram['id'], 'studio-')) {
                $id = stemStudioRenderFigure(['id'=>$diagram['source'], 'params'=>$diagram['params']]);
                if ($id !== $diagram['id']) throw new RuntimeException('Changed figure on reload');
            }
            $student = stemStudioCompileQuestion($item, true)['text'];
            $paper = stemWorksheetContent(['points'=>$item['points'] ?? 1, 'diagram'=>$diagram,
                'html'=>stemStudioWorksheetHtml($student)]);
            $result = ['draft'=>$loaded['document'], 'student'=>$student, 'worksheet'=>$paper['html']];
        } elseif ($action === 'renderFigure' && ($body['preview'] ?? false) === true) {
            $pattern = __DIR__.'/../assessment/qimages/studio-*.png';
            $before = glob($pattern);
            $result = stemStudioFigurePreview($body);
            if ($before !== glob($pattern)) throw new RuntimeException('Preview wrote to qimages');
        } elseif ($action === 'renderFigure') {
            $id = stemStudioRenderFigure($body);
            $bytes = file_get_contents(__DIR__.'/..'.stemStudioFigurePath($id));
            $result = ['id'=>$id, 'stored'=>base64_encode($bytes)];
        } else {
            throw new InvalidArgumentException('Unknown bridge action');
        }
    } catch (InvalidArgumentException | RuntimeException $error) {
        $result = ['error'=>$error->getMessage()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
}
