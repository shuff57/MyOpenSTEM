<?php
// Public descriptions are authored text. Intercept a stale printed marker
// at assignment only, and keep even a stale question editable as a draft.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$DBH = new PDO('sqlite::memory:');
$imasroot = '';
$myrights = 40;
$_SESSION = ['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$checks = 0;
function reviewMarker(array $item, ?string $missing = null): void {
    global $checks;
    $saved = stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    if ($saved['prompt'] !== $item['prompt'] || $saved['parts'] !== $item['parts']) {
        throw new RuntimeException('Changed a teacher draft');
    }
    try {
        $question = stemStudioCompileQuestion($saved, true);
    } catch (InvalidArgumentException $error) {
        if ($missing === null || !str_contains($error->getMessage(),'marker '.$missing.'.') ||
            !str_contains($error->getMessage(),'Printed marker descriptions') ||
            !str_contains($error->getMessage(),'prompt')) throw $error;
        ++$checks;
        return;
    }
    if ($missing !== null) throw new RuntimeException('Released a stale description for marker '.$missing);
    if (str_contains($question['text'],'Pear') || !str_contains($question['text'],'Name each structure.')) {
        throw new RuntimeException('Changed the public question or revealed an answer');
    }
    ++$checks;
}
$body = "Name each structure.\nKeep this instruction.";
$heading = "\n\nPrinted marker descriptions\n";
$notes = "Marker B — Outer boundary.\nMarker 0 — Lowest of the three.";
$source = ['type'=>'multipart','title'=>'Labels','points'=>3,'prompt'=>$body.$heading.$notes,
    'diagram'=>['id'=>'cell-diagram','alt'=>'Three pointers.'],
    'parts'=>[
        ['type'=>'string','prompt'=>'B ___','blankanswer'=>'Pear','points'=>1,'pin'=>['x'=>12,'y'=>20]],
        ['type'=>'string','prompt'=>'A ___','blankanswer'=>'Fig','points'=>1,'pin'=>['x'=>12,'y'=>50]],
        ['type'=>'string','prompt'=>'0 ___','blankanswer'=>'Kiwi','points'=>1,'pin'=>['x'=>12,'y'=>80]],
    ]];
reviewMarker($source);
$import = $source;
$import['worksheetImport'] = true;
$import['approved'] = true;
reviewMarker($import);
$import['parts'][2]['prompt'] = '1 ___';
reviewMarker($import,'0');
$import['prompt'] = str_replace('Marker 0','Marker 1',$import['prompt']);
reviewMarker($import);
$changed = $source;
$changed['parts'] = array_reverse($source['parts']);
reviewMarker($changed);
$changed['parts'][1]['prompt'] = '___'; // A was never described.
reviewMarker($changed);
foreach (['C ___','b ___','___'] as $new) {
    $changed = $source;
    $changed['parts'][0]['prompt'] = $new;
    reviewMarker($changed,'B');
}
$changed['prompt'] = $body.$heading.'Marker 0 — Lowest of the three.';
reviewMarker($changed);
$changed = $source;
array_pop($changed['parts']);
$changed['points'] = 2;
reviewMarker($changed,'0');
$changed['parts'][1]['prompt'] = '0 ___';
reviewMarker($changed);
$changed = $source;
$changed['parts'][0]['prompt'] = '001 ___';
$changed['prompt'] = str_replace('Marker B','Marker 001',$changed['prompt']);
reviewMarker($changed);
$changed['parts'][0]['prompt'] = '1 ___';
reviewMarker($changed,'001');

// Any ordinary prose, unrelated headings or mixed question stays authored.
foreach (["\nMarker C — A footnote.",$heading.'Marker C - A footnote.',
          $heading."Marker C — First line.\nRead the notes on the next page.",
          $heading."Marker C — A word.\nMarker c — Another word."] as $suffix) {
    $legacy = $source;
    $legacy['prompt'] = $body.$suffix;
    reviewMarker($legacy);
}
$legacy = $source;
$legacy['parts'][0]['prompt'] = 'Point B ___';
reviewMarker($legacy);
$legacy = $source;
$legacy['parts'][0]['prompt'] = 'C ___';
unset($legacy['parts'][0]['pin']);
$legacy['diagram']['allowPartialPins'] = true;
reviewMarker($legacy);
unset($legacy['diagram']['allowPartialPins'],$legacy['parts'][1]['pin'],$legacy['parts'][2]['pin']);
reviewMarker($legacy);
unset($legacy['diagram']);
reviewMarker($legacy);
echo "Marker descriptions and assignment review passed ($checks checks)\n";
