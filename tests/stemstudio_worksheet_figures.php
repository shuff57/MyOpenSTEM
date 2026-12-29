<?php
// Exercise only the Studio picture and worksheet boundaries. No site or DB.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/sanitize.php';
require_once __DIR__ . '/../includes/stemstudio.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';
$imasroot = '/local';

function checkWorksheetFigure(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}

$private = 'PRIVATE_FIXTURE_MARKER';
$alt = 'Gold & lime "labels" <test>';
$settings = [0 => 'Gold & ', '#336699' => '#2c5680'];
$diagram = ['source' => 'shelf-' . str_repeat('d', 20), 'alt' => $alt, 'params' => $settings];
$image = 'studio-' . str_repeat('a', 64);
$src = '/local/assessment/qimages/' . $image . '.png';
$picture = '<img src="' . $src . '" alt="' . $private . '" title="' . $private . '">';
$part = ['points' => 1, 'html' => $picture, 'diagram' => $diagram, 'key' => $private];
$clean = stemWorksheetContent($part);
checkWorksheetFigure($clean === stemWorksheetContent($clean), 'The validated picture must survive reopening');
checkWorksheetFigure($clean['diagram']['params'] === $settings, 'Keep label and paint settings');
checkWorksheetFigure(!str_contains($clean['html'], $private), 'Do not retain raw image attributes');
checkWorksheetFigure(stemWorksheetDom($clean['html'])->getElementsByTagName('img')[0]->getAttribute('alt') === $alt,
    'The paper uses only the student description');
$embedded = str_replace($src, '#stem-worksheet-figure-' . str_repeat('b', 64), $clean['html']);
checkWorksheetFigure(stemWorksheetContent(['html' => $embedded] + $clean)['html'] === $embedded,
    'Retain the description on an embedded picture');
$upload = stemWorksheetContent(['diagram' => ['id' => $image, 'alt' => $alt]] + $part);
checkWorksheetFigure($upload['html'] === $clean['html'] && $upload === stemWorksheetContent($upload),
    'Uploaded pictures keep the student description without a generator');
checkWorksheetFigure(!str_contains(stemWorksheetContent(['html' => $picture . $picture] + $part)['html'], 'Gold'),
    'Do not guess which picture a description belongs to');
checkWorksheetFigure(!str_contains(stemWorksheetContent(['diagram' => null] + $part)['html'], $private),
    'An unstructured description may reveal the answer');
checkWorksheetFigure(stemWorksheetDiagram(['source' => 'native-wave'] + $diagram)['params'] === $settings,
    'Native illustrations also support recoloring');
foreach ([['source' => 'ruler-reading'], ['params' => ['#336699' => 'url(test)']],
    ['params' => ['#invalid' => '#336699']], ['params' => ['nested' => []]], ['alt' => str_repeat('x', 501)]] as $invalid) {
    try {
        stemWorksheetDiagram($invalid + $diagram);
        throw new RuntimeException('Invalid picture metadata accepted');
    } catch (InvalidArgumentException $expected) {}
}
echo "Worksheet descriptions, embedded pictures, edits and rejected metadata passed\n";
