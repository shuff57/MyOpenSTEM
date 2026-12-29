<?php
// Run in a disposable configured install, with the existing Studio starter
// fixtures. No questions, attempts, projects or grading settings are saved.
// node tests/stemstudio_templates.mjs | php tests/stemworksheet_starters.php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';

$starters = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
verifyStudio(is_array($starters) && count($starters) >= 515, 'Expected the Studio starter fixtures');
$paired = null;
foreach (array_chunk($starters, 40) as $batch) {
    $paper = stemWorksheetSource($DBH, 0, 0, ['source' => 'draft',
        'draft' => ['title' => 'Fixture', 'questions' => $batch]], true, 'Fixture');
    verifyStudio(count($paper['questions']) === count($batch), 'A starter lost its position');
    foreach ($paper['questions'] as $i => $question) {
        verifyStudio($question['issue'] === '' && $question['key'] !== '' && !str_contains($question['key'], 'Teacher review'),
            'Missing printable prompt or key for ' . $batch[$i]['type']);
        if (!empty($batch[$i]['variants'])) $paired ??= $batch[$i];
        if ($batch[$i]['type'] === 'plot') {
            verifyStudio(str_contains($question['html'], 'worksheet-plane'), 'Use the padded fixed-range plot');
        }
    }
    foreach (['print', 'docx', 'key', 'vershion'] as $format) {
        $out = stemWorksheetOutput($paper, $format, 0);
        verifyStudio(count($out['questions']) === count($batch), 'Lost an item in ' . $format);
        foreach ($out['questions'] as $item) {
            verifyStudio(isset($item['key']) === in_array($format, ['key', 'vershion'], true), 'Key in wrong product');
        }
    }
}

verifyStudio($paired !== null, 'Expected a paired starter');
$compiled = stemStudioCompileQuestion($paired, true);
$fixed = static fn(int $version) => stemWorksheetRenderItem($DBH, $compiled, 311, $version, true,
    $compiled['points'], fixedSeed: true);
verifyStudio($fixed(0) === $fixed(1), 'A fixed seed must select the same paired input and answer');
$draft = ['source' => 'draft', 'draft' => ['title' => 'Fixture', 'questions' => [$paired]], 'versionCount' => 2];
$forms = stemWorksheetSource($DBH, 0, 0, $draft, true, 'Fixture');
$q = $forms['questions'][0];
verifyStudio($q['html'] !== $q['versions'][0]['html'] && $q['key'] !== $q['versions'][0]['key'],
    'Unconstrained paired variants advance with their matching keys');
echo count($starters) . " Studio starters passed all four worksheet projections\n";
