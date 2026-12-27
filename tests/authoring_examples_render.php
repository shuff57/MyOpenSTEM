<?php
// CLI companion for authoring_examples.py --browser. Input is the public guide examples.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'stats');
require __DIR__ . '/sim_engine.php';
$_SESSION['mathdisp'] = $_SESSION['userprefs']['mathdisp'] = 9;
$examples = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$out = [];
foreach ($examples as [$name, $type, $control, $prompt]) {
    $row = [
        'id' => 1, 'qtype' => $type, 'control' => $control, 'qtext' => $prompt, 'qcontrol' => '',
        'answer' => '', 'solution' => '', 'solutionopts' => 0, 'extref' => '', 'hasimg' => 0,
        'ownerid' => 1, 'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0,
        'a11yalttype' => 0, 'avgtime' => 0, 'broken' => 0, 'lastmoddate' => 0, 'description' => $name
    ];
    foreach (['student' => false, 'preview' => true] as $layout => $showAnswers) {
        $result = engineShow($row, 11, null, $showAnswers);
        $out[$name][$layout] = engineFiltered($result);
        if (!empty($result['errors']) || $engineNoise !== '') {
            throw new RuntimeException($name . ' ' . $engineNoise . json_encode($result['errors'] ?? []));
        }
    }
}
echo json_encode($out, JSON_THROW_ON_ERROR);
