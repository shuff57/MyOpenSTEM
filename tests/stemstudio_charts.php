<?php
// Studio charts and drafting guides, through the real question engine. No database or web server:
//   podman run --rm --network none -v "$PWD":/app:ro --security-opt label=disable --entrypoint php \
//     localhost/studio-release-app:latest /app/tests/stemstudio_charts.php
if (PHP_SAPI !== 'cli') {
    exit;
}
define('SIM_NAME', 'stats');
chdir(dirname(__DIR__));
require __DIR__ . '/sim_engine.php';
require_once __DIR__ . '/../includes/stemstudio.php';
require_once __DIR__ . '/../includes/stemstudioworksheet.php';
$_SESSION['mathdisp'] = 9;

$checks = 0;
function ok(bool $condition, string $label): void {
    global $checks;
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
}

$charts = [
    'histogram' => ['chartdata' => '0, 1, 2, 5, 5, 6, 9, 10, 14, 15', 'chartstart' => '0', 'chartwidth' => '5', 'charttitle' => 'Minutes'],
    'bar' => ['chartlabels' => "Walk|Bus|Teacher's car", 'chartdata' => '12,9,6', 'charttitle' => 'How students travel'],
    'pie' => ['chartlabels' => 'Walk|Bus', 'chartdata' => '12,8'],
    'box' => ['chartdata' => '2,4,5,5,6,7,8,9,10', 'charttitle' => 'Hours'],
    'dot' => ['chartdata' => '1,2,2,3,3,3,5', 'charttitle' => 'Books read'],
    'stem' => ['chartdata' => '23,25,31,38,40', 'charttitle' => 'minutes'],
];
ok(array_keys($charts) === array_keys(stemStudioChartTypes()), 'every chart is exercised');

$base = ['type' => 'number', 'points' => 1, 'prompt' => 'How many values are there?', 'number' => '10'];
foreach ($charts as $chart => $fields) {
    $item = $base + ['chart' => $chart] + $fields;
    $items = [
        'single' => $item,
        'multipart' => ['type' => 'multipart', 'points' => 2, 'prompt' => 'Use the chart. It costs $5.', 'chart' => $chart,
            'parts' => [['type' => 'number', 'prompt' => 'Count.', 'number' => '3', 'points' => 1],
                ['type' => 'choices', 'prompt' => 'Pick.', 'correct' => 'Yes', 'wrong1' => 'No', 'points' => 1]]] + $fields,
        'essay' => ['type' => 'essay', 'points' => 1, 'prompt' => 'Describe it.', 'chart' => $chart] + $fields,
    ];
    foreach ($items as $shape => $draftItem) {
        $q = stemStudioCompileQuestion(stemStudioDraftModelItem($draftItem), false);
        foreach ([7, 99, 4242] as $seed) {
            ob_start();
            $r = stemStudioRender($DBH, $q, $seed, true);
            $noise = ob_get_clean();
            ok(empty($r['errors']) && trim($noise) === '', "$chart $shape engine: " . json_encode($r['errors'] ?? []) . $noise);
            $drawn = $chart === 'stem' ? '<thead>' : ($chart === 'pie' ? 'class="piechart"' : '<embed');
            ok(str_contains($r['html'], $drawn) && !str_contains($r['html'], '$stemchart'), "$chart $shape is drawn");
        }
        if ($shape !== 'essay') {
            ob_start();
            $scored = stemStudioCheckScoring($DBH, $draftItem, $q);
            ob_end_clean();
            ok($scored >= 1, "$chart $shape scores its key and not a blank");
        }
        // What the composer preview and the printed worksheet show.
        $preview = stemStudioPreviewHtml($r['html'], $chart);
        ok($chart === 'stem' || $chart === 'pie' || str_contains($preview, 'script='), "$chart $shape preview keeps the graph script");
        ok($chart !== 'pie' || str_contains($preview, '<span>Walk 60%'), "$chart $shape preview shows the pie values");
        ok(!str_contains($preview, 'studio-chart-graph'), "$chart $shape preview has no placeholder");
        $printed = stemStudioWorksheetHtml($r['html']);
        ok(!str_contains($printed, 'stem-worksheet-grid') && !str_contains($printed, '<embed'), "$chart $shape prints no blank grid");
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($printed)));
        ok(match ($chart) {
            'histogram' => str_contains($text, 'Frequency'),
            'bar' => str_contains($text, 'Walk') && str_contains($text, '12'),
            'pie' => str_contains($text, 'Walk 60%'),
            'box' => str_contains($text, 'Left side of box'),
            'dot' => str_contains($text, 'Number of Dots'),
            'stem' => str_contains($text, 'Stem') && str_contains($text, 'Key: 2|3 = 23'),
        }, "$chart $shape prints its values: $text");
        if (in_array($chart, ['histogram', 'bar', 'box', 'dot'], true)) {
            // The worksheet turns the graph into a picture first; then the values must stay off the page.
            $pictured = stemStudioWorksheetHtml(preg_replace('~<embed[^>]*>~', '<img src="/filter/graph/imgs/a.png" alt="">', $r['html']));
            $values = ['histogram' => 'Frequency', 'bar' => 'Walk', 'box' => 'Left side of box', 'dot' => 'Number of Dots'][$chart];
            ok(str_contains($pictured, '<img') && !str_contains(strip_tags($pictured), $values), "$chart $shape prints the picture alone");
        }
    }
}

// A value on the last edge stays in the last class; inner edges count to the right.
[$code] = stemStudioChartCode(['chart' => 'histogram', 'chartdata' => '0,5,10,15', 'chartstart' => '0', 'chartwidth' => '5']);
ok(str_contains($code, 'fdhistogram(array(1,1,2),'), "class counts: $code");

// Lists from the model mean the same as text, and survive a round trip through the draft fields.
$listed = stemStudioDraftModelItem($base + ['chart' => 'bar', 'chartlabels' => ['A', 'B'], 'chartdata' => [3, 4]]);
ok($listed['chartlabels'] === 'A|B' && $listed['chartdata'] === '3,4', 'list values are accepted');
ok(stemStudioDraftModelItem($listed) === $listed, 'round trip keeps the chart');

$bad = [
    'unknown chart' => ['chart' => 'radar', 'chartdata' => '1,2'],
    'quote in label' => ['chart' => 'bar', 'chartlabels' => 'a"b|c', 'chartdata' => '1,2'],
    'variable in label' => ['chart' => 'bar', 'chartlabels' => '$x|c', 'chartdata' => '1,2'],
    'markup in title' => ['chart' => 'dot', 'charttitle' => '<b>x</b>', 'chartdata' => '1,2'],
    'comment in title' => ['chart' => 'dot', 'charttitle' => 'a // b', 'chartdata' => '1,2'],
    'code in data' => ['chart' => 'dot', 'chartdata' => '1,2);phpinfo('],
    'long label' => ['chart' => 'bar', 'chartlabels' => str_repeat('a', 41) . '|b', 'chartdata' => '1,2'],
    'label count' => ['chart' => 'bar', 'chartlabels' => 'a|b|c', 'chartdata' => '1,2'],
    'all zero' => ['chart' => 'bar', 'chartlabels' => 'a|b', 'chartdata' => '0,0'],
    'negative count' => ['chart' => 'pie', 'chartlabels' => 'a|b', 'chartdata' => '-1,2'],
    'tiny width' => ['chart' => 'histogram', 'chartdata' => '0,100000', 'chartstart' => '0', 'chartwidth' => '0.0001'],
    'no width' => ['chart' => 'histogram', 'chartdata' => '0,1', 'chartstart' => '0'],
    'start above data' => ['chart' => 'histogram', 'chartdata' => '0,1', 'chartstart' => '1', 'chartwidth' => '1'],
    'huge box' => ['chart' => 'box', 'chartdata' => '0,1,2,3,900000'],
    'flat dot' => ['chart' => 'dot', 'chartdata' => '4,4,4'],
    'off step' => ['chart' => 'dot', 'chartdata' => '1,1.5,3'],
    'wide stem' => ['chart' => 'stem', 'chartdata' => '1,999'],
    'decimal stem' => ['chart' => 'stem', 'chartdata' => '1.5,2'],
    'too large' => ['chart' => 'dot', 'chartdata' => '1,99999999'],
    'with a figure' => ['chart' => 'dot', 'chartdata' => '1,2', 'figure' => 'wave'],
];
foreach ($bad as $label => $fields) {
    try {
        stemStudioCompileQuestion($base + $fields, false);
        ok(false, "accepted: $label");
    } catch (InvalidArgumentException $expected) {
        ok(true, $label);
    }
}
foreach ([
    'chart on a part' => ['type' => 'multipart', 'points' => 2, 'prompt' => 'x', 'parts' => [$base + ['chart' => 'dot', 'chartdata' => '1,2'], $base]],
    'chart with best of' => ['type' => 'multipart', 'points' => 1, 'bestOf' => 1, 'prompt' => 'x', 'chart' => 'dot', 'chartdata' => '1,2',
        'parts' => [$base, $base]],
] as $label => $item) {
    try {
        stemStudioCompileQuestion($item, false);
        ok(false, "accepted: $label");
    } catch (InvalidArgumentException $expected) {
        ok(true, $label);
    }
}

// Guides: one line per chart always, full rules only for what was picked, never the agent's code notes.
$plain = stemStudioGuideInstruction([], []);
foreach (array_keys(stemStudioChartTypes()) as $chart) {
    ok((bool)preg_match("/^$chart \|/m", $plain), "index line for $chart");
}
ok(!str_contains($plain, 'rules:'), 'no rules without a pick');
$picked = stemStudioGuideInstruction(['matching', 'matching', '../x', 'trig'], ['box', 'wave']);
ok(str_contains($picked, 'Matching rules:') && str_contains($picked, 'longest') && str_contains($picked, 'Box chart rules:'), 'picked rules and what they need');
foreach (['$', 'loadlibrary', 'versions', 'TIquartile('] as $agentOnly) {
    ok(!str_contains($picked, $agentOnly), "no agent-only text: $agentOnly");
}
ok(isset(stemStudioComposerOptions()['figure']['stem']) && stemStudioComposerSetup(['figure' => 'box']) === ['figure' => 'box'], 'composer offers charts');

// Only the server's graph survives; anything else is still sanitized.
$dirty = stemStudioPreviewHtml("<div class=\"studio-chart\"><embed type='image/svg+xml' script='x' /></div><script>alert(1)</script><b onclick=\"x()\">t</b>", 'dot');
ok(str_contains($dirty, "script='x'") && !str_contains($dirty, '<script') && !str_contains($dirty, 'onclick'), 'preview stays sanitized');

echo "$checks checks passed\n";
echo 'guide text sent: no pick ' . strlen($plain) . ' bytes, matching + box ' . strlen($picked) . " bytes\n";
