<?php
// Helper for stemstudio_teacher_approval_browser.py. Reads one Studio API
// request from stdin and answers it with the real compiler and scorer. No
// database is kept and nothing is called over the network.
if (PHP_SAPI !== 'cli') exit(2);
$request = json_decode(stream_get_contents(STDIN), true);
if (!is_array($request)) exit(0); // Run alone, this helper has nothing to do.
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioindependent.php';
require_once __DIR__.'/../includes/worksheetacceptance.php';
$CFG['GEN']['filesigsecret'] = [random_bytes(32)];
$body = $request['body'] ?? [];

try {
    switch ($request['action']) {
        case 'fixture':
            $checked = ['type'=>'number', 'title'=>'Sum', 'points'=>1, 'worksheetImport'=>true,
                'prompt'=>'What is 2 + 2?', 'number'=>'4'];
            stemStudioRecordCheck($checked, 'blind');
            $result = ['questions'=>[$checked,
                ['type'=>'string', 'title'=>'Organelle', 'points'=>1, 'worksheetImport'=>true,
                    'prompt'=>'Name the powerhouse of the cell. ___', 'blankanswer'=>'mitochondria',
                    'blankalt1'=>'mitochondrion'],
                ['type'=>'number', 'title'=>'No key', 'points'=>1, 'worksheetImport'=>true,
                    'prompt'=>'What is 6 times 7?', 'number'=>''],
                ['type'=>'table', 'title'=>'Table', 'points'=>2, 'worksheetImport'=>true,
                    'prompt'=>'Complete the table.',
                    'table'=>['rows'=>[['Item','Answer'], ['A', ['answer'=>'']], ['B', ['answer'=>'7']]]]],
                ['type'=>'multipart', 'title'=>'Loose blank', 'points'=>2, 'worksheetImport'=>true,
                    'prompt'=>'The cell has a ___ around it.', 'parts'=>[
                        ['type'=>'essay', 'points'=>1, 'prompt'=>'Explain one difference.', 'referenceKey'=>'Any one.'],
                        ['type'=>'essay', 'points'=>1, 'prompt'=>'Give one example.', 'referenceKey'=>'Any one.']]],
            ]];
            break;
        case 'acceptance':
            $result = stemStudioAcceptance($DBH, $body['item'], true);
            break;
        case 'previewItem':
            $result = ['check'=>stemStudioCheckDraft($DBH,
                ['questions'=>[stemStudioPrivatePreviewItem($body['item'])]], true)[0]];
            break;
        case 'check':
            $result = ['checks'=>stemStudioCheckDraft($DBH, stemStudioNormalizeDraft($body['draft']), true)];
            break;
        case 'trialItem':
            $result = stemStudioTrial($DBH, $body['item'], $body['responses'], true);
            break;
        default:
            $result = ['error'=>'Unexpected action '.$request['action']];
    }
} catch (InvalidArgumentException | RuntimeException $error) {
    $result = ['error'=>$error->getMessage()];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
