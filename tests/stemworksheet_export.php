<?php
// CLI only, using the existing Studio synthetic fixtures on a disposable install.
// Does not assign questions, change approvals or read student records.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/stemstudio_tests.php';
require_once 'includes/stemstudioconversion.php';
$initial = $checks;
$private = 'PRIVATE_FIXTURE_MARKER';
$chips = '<div class="studio-diagram"><button class="studio-label">CHIP_1</button>' .
    '<button class="studio-label">CHIP_2</button></div>';
$bank = stemStudioWorksheetHtml($chips, origin: 'native');
verifyStudio(str_contains($bank, '<strong>' . _('Word bank') . '</strong>') &&
    preg_match('/CHIP_1\s+·\s+CHIP_2/', $bank) && !str_contains($bank, 'button') &&
    stemStudioWorksheetHtml($bank, origin: 'file') === $bank,
    'One printable word bank survives a project reopen with labels kept apart');
$picture = '<img src="/img/studio/box-plot.png" alt="' . $private . '">';
$options = '<div role="group" id="qnwrap0"><ol><li><label>AA</label></li><li><label>' . $picture .
    '</label></li><li><label>CC</label></li></ol></div>';
$checkboxes = str_replace([$picture, '<label>'], ['A: AA', '<input type="checkbox"><label>'], $options);
verifyStudio(stemWorksheetAnswer(['<br/>A: AA<br/>CC'], '', $checkboxes) === "Part 1. B: A: AA\nC: CC",
    'A literal prefix on a select-all label must keep the rendered option index');
verifyStudio(stemWorksheetAnswer(['A: AA'], '$showanswer = $questions[1]', $checkboxes) === 'Part 1. ' . _('Teacher review'),
    'Do not guess between a literal checkbox label and a custom key with the same prefix');
// Exercise the native answer box with the same structural labels as above.
foreach ([['CC', '0 or 1'], ['or', '0 or 1'], ['or', '2'], ['A: AA', '2'], ['<em>or</em>', '0,2,1']] as [$last, $set]) {
    $control = '$questions = array("AA","BB","' . $last . '")' . "\n" .
        '$noshuffle = "all"' . "\n" . '$answers = "' . $set . '"';
    $native = stemWorksheetRenderItem($DBH, ['type' => 'multans', 'description' => 'Fixture', 'control' => $control,
        'text' => '$answerbox'], 7, 0, true, 1);
    [$expected, $sets] = match ($set) {
        '2' => ['C: ' . $last, ['C']],
        '0,2,1' => ["A: AA\nC: or\nB: BB", ['ACB']],
        default => ["A: AA\n— " . _('or') . " —\nB: BB", ['A', 'B']]
    };
    verifyStudio($native['key'] === 'Part 1. ' . $expected, 'Separate alternatives from literal checkbox labels');
    $saved = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [['id' => str_repeat('a', 16)] + $native]]);
    verifyStudio($saved['questions'][0]['choiceSets'] === [$sets] &&
        stemWorksheetOutput($saved, 'vershion', 0)['questions'][0]['choiceSets'] === [$sets],
        'Preserve native checkbox sets through a private worksheet reopen');
    verifyStudio(stemWorksheetOutput($saved, 'key', 0)['questions'][0]['key'] === $native['key'] &&
        !isset(stemWorksheetOutput($saved, 'print', 0)['questions'][0]['choiceSets']) &&
        !isset(stemWorksheetOutput($saved, 'docx', 0)['questions'][0]['choiceSets']), 'Only private copies receive checkbox sets');
}
verifyStudio(stemWorksheetAnswer(['<br/>' . $picture . '<br/>CC'], '', $options) === "Part 1. B: [Figure]\nC: CC",
    'A picture-only answer keeps its letter before the key becomes plain text');
verifyStudio(stemWorksheetAnswer(['<br/>' . $picture . '<br/>CC'], '', str_replace('AA', $picture, $options)) ===
    'Part 1. ' . _('Teacher review'), 'Do not infer an answer letter when two pictures look the same');
verifyStudio(stemWorksheetAnswer(['B: ' . $picture], '', str_replace('role="group"', 'role="radiogroup"', $options)) ===
    'Part 1. B: [Figure]', 'Use the supplied letter for a matching picture');
verifyStudio(stemWorksheetAnswer(['B: ' . $picture], '', str_replace(['role="group"', 'AA'],
    ['role="radiogroup"', 'B: ' . $picture], $options)) === 'Part 1. B: [Figure]',
    'An explicit letter takes priority over an option containing the letter itself');
$ambiguous = str_replace(['role="group"', 'AA'], ['role="radiogroup"', 'B: ' . $picture], $options);
foreach ([['$showanswer = $questions[0]', ''], ['', '$showanswer[0] = $questions[0]'],
    ['includecodefrom(1)', ''], ['', 'importcodefrom (2)'],
    ["includecodefrom &\n(1)", ''], ['', "importcodefrom & \r\n(2)"]] as [$control, $otherCode]) {
    verifyStudio(stemWorksheetAnswer(['B: ' . $picture], $control, $ambiguous, $otherCode) === 'Part 1. ' . _('Teacher review'),
        'Do not choose between conflicting custom and prefixed keys');
}
$matching = '<div role="group" id="qnwrap0"><div class="match"><ul class="matchans"><li>' . $picture . '</li></ul></div></div>';
verifyStudio(stemWorksheetAnswer(['b a'], '', $matching) === 'Part 1. b a', 'Retain a matching key when the word bank has a picture');
foreach (['horiz', 'inline', 'column'] as $layout) {
    $tag = $layout === 'inline' ? 'span' : 'div';
    $group = '<' . $tag . ' id="qnwrap0" role="group">';
    foreach (['AA', $picture, 'CC'] as $i => $option) {
        $choice = '<input type="checkbox"><label>' . $option . '</label>';
        $group .= match ($layout) {
            'horiz' => '<div class="choice">' . $choice . '</div>',
            'inline' => '<span class="inline-choice">' . $choice . '</span>',
            'column' => '<div class="match"><ul><li>' . $choice . '</li></ul></div>',
        };
    }
    $group .= '</' . $tag . '>';
    $plain = stemStudioWorksheetHtml($group, origin: 'native');
    verifyStudio(substr_count($plain, '<li>') === 3 && str_contains($plain, '<ol type="A">') &&
        !str_contains($plain, $private), 'Keep the printed letter sequence for ' . $layout);
    verifyStudio(stemWorksheetAnswer(['<br/>' . $picture . '<br/>CC'], '', $group) === "Part 1. B: [Figure]\nC: CC",
        'Resolve the complete picture key in ' . $layout);
}
foreach (['role="button"', 'tabindex="0"', 'onclick="void(0)"'] as $attrs) {
    $markup = '<div class="drawcanvas" ' . $attrs . '><img src="/img/quickscience/waves.png"></div>';
    verifyStudio(str_contains(stemStudioWorksheetHtml($markup, origin: 'native'), 'worksheet-unsupported'),
        'Do not replace a control that uses a drawing wrapper');
    $embed = '<div class="drawcanvas"><embed type="image/svg+xml" script="initPicture(-1,1,-1,1);" ' . $attrs . '></div>';
    verifyStudio(str_contains(stemStudioWorksheetHtml($embed, origin: 'native'), 'worksheet-unsupported'),
        'Check original graph controls before converting the embed to a picture');
}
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
$project['questions'][2]['html'] .= '<!--' . $private . '--><span aria-hidden="true" class="private">' . $private .
    '</span><p hidden>' . $private . '</p><span style="display: none;">' . $private . '</span>' .
    '<input type="hidden" value="' . $private . '"><details class="hint"><summary>Test</summary>' . $private . '</details>' .
    '<dialog hidden>' . $private . '</dialog><span hidden popover>' . $private . '</span><img src="/img/quickscience/waves.png" alt="' . $private . '">' .
    '<span style="opacity:0%">' . $private . '</span><div class="studio-chart"><p class="sr-only private">' . $private . '</p></div>' .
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
$artwork = ['waves' => 'native-wave', 'heating-curve' => 'native-heating', 'punnett-square' => 'native-punnett'];
foreach ($artwork as $file => $name) {
    $content = stemWorksheetContent(['points' => 1, 'html' => '<img src="/img/quickscience/' . $file . '.png">']);
    verifyStudio($content['diagram'] === ['source' => $name, 'params' => []], 'Recover editable native artwork');
}
$alias = 'vs-' . str_repeat('a', 64);
foreach (['box-plot', $alias] as $id) {
    $ref = '<img src="/img/studio/' . $id . '.png" />';
    $content = stemWorksheetContent(['points' => 1, 'html' => $ref]);
    verifyStudio($content['diagram']['source'] === $id, 'Recover the stable catalog reference');
    $recipe = ['source' => 'box-plot', 'params' => ['setting' => $private]];
    $saved = stemWorksheetContent(['points' => 1, 'html' => $ref, 'diagram' => $recipe]);
    verifyStudio($saved['diagram'] === $recipe, 'Retain the original settings when already provided');
    $withArt = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [['id' => str_repeat('d', 16)] + $saved]]);
    foreach (['docx', 'print'] as $mode) {
        $public = stemWorksheetOutput($withArt, $mode, 0);
        verifyStudio(!isset($public['questions'][0]['diagram']) && !str_contains(json_encode($public), $private),
            'No private settings in a student file');
    }
}
foreach ([$options, $picture . $picture, '<img src="/assessment/qimages/studio-' . str_repeat('e', 64) . '.png">',
    '<img src="/img/quickscience/other.png">', '<img src="#stem-worksheet-figure-' . str_repeat('a', 64) . '">'] as $html) {
    verifyStudio(stemWorksheetArtwork($html) === null, 'Do not guess recipes for options, uploaded or unrelated images');
}
$paper = ['title' => 'Fixture', 'questions' => [stemWorksheetItem(0, '', 1, 0, 1)]];
$paper['questions'][0]['html'] = $blank['prompt'];
$paper['questions'][0]['issue'] = '';
// A small project file can still exceed either limit applied by openWorksheet.
// Use different pixels at compression level zero for predictable encoded sizes.
foreach ([[1, 151, 'Invalid worksheet figure list.'], [500, 2, 'The worksheet exceeds the embedded figure size limit.']]
    as [$size, $total, $message]) {
    $packed = $paper;
    $image = imagecreatetruecolor($size, $size);
    for ($i = 1; $i <= $total; $i++) {
        imagesetpixel($image, 0, 0, $i);
        ob_start();
        imagepng($image, null, 0);
        $bytes = ob_get_clean();
        $id = hash('sha256', $bytes);
        $packed['questions'][0]['html'] .= '<img src="#stem-worksheet-figure-' . $id . '">';
        $packed['figures'][$id] = ['data' => base64_encode($bytes)];
        if ($i === $total - 1) {
            verifyStudio(count(stemStudioValidateWorksheet($packed)['figures']) === $i, 'Reopen every embedded picture below the limit');
        }
    }
    verifyStudio(strlen(json_encode($packed, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) < 2500000,
        'Keep each attachment boundary case below the overall file limit');
    try {
        stemStudioValidateWorksheet($packed);
        verifyStudio(false, 'The reader accepted an oversized collection of embedded pictures');
    } catch (InvalidArgumentException $e) {
        verifyStudio($e->getMessage() === _($message), 'Report the specific embedded picture limit');
    }
    unset($packed, $bytes, $image);
}
$blocked = static function (array $input, string $format): bool {
    try {
        stemWorksheetOutput(stemStudioValidateWorksheet(stemStudioValidateWorksheet($input)), $format, 0);
        return false;
    } catch (InvalidArgumentException $expected) {
        return true;
    }
};
foreach (['<style>.qscope1 .x {display:none}</style><b class="x">' . $private . '</b>',
    '<svg aria-hidden="true"><text>' . $private . '</text></svg>',
    '<span aria-hidden="true">' . $private . '</span>',
    '<pre role="img" aria-hidden="true">' . $private . '</pre>',
    '<table><tr><td>Mass</td><td aria-hidden="true">' . $private . '</td></tr></table>',
    '<ol><li aria-hidden="true"><img src="/img/studio/box-plot.png"></li></ol>',
    '<details><summary>Help</summary><video src="activity"></video></details>',
    '<details><summary>Predict first</summary>' . $private . '</details>',
    '<dialog>' . $private . '</dialog>', '<span popover>' . $private . '</span>',
    '<label>Upload<span style="opacity:0"><input type="file"></span></label>',
    '<select><option>One <span aria-hidden="true">' . $private . '</span></option></select>',
    '<select><option>Two <canvas></canvas></option></select>',
    '<div aria-hidden="true"><img src="/img/studio/box-plot.png" alt="' . $private . '"></div>',
    '<button aria-hidden="true">' . $private . '</button>',
    '<script>' . $private . '</script>', '<embed src="activity">', '<iframe></iframe>', '<canvas></canvas>',
    '<input type="button" value="' . $private . '">', '<div style="filter:opacity(0)">' . $private . '</div>',
    '<span style="font-size:00px">' . $private . '</span>',
    '<button class="drawcanvas"><img src="/img/quickscience/waves.png"></button>',
    '<div class="drawcanvas"><img src="/img/quickscience/waves.png"></div>',
    '<div class="drawcanvas"><img src="/img/quickscience/waves.png"><input type="button" value="' . $private . '"></div>',
    '<input id="qn0"><button id="pbtn0">' . $private . '</button>',
    '<div class="studio-chart"><span class="sr-only private">' . $private . '</span><embed src="activity"></div>'] as $unprintable) {
    $case = $paper;
    $case['questions'][0]['html'] .= $unprintable;
    $checked = stemStudioValidateWorksheet($case);
    verifyStudio(!str_contains(json_encode($checked), $private) && $checked['questions'][0]['issue'] === 'interactive',
        'Script, scoped visibility and unsupported media cannot become student text');
    foreach (['print', 'docx', 'key', 'vershion'] as $format) {
        verifyStudio($blocked($case, $format), 'Unsupported imports stay blocked on reopen');
        verifyStudio($blocked($paper + ['directionsHtml' => $unprintable], $format), 'Directions cannot drop interactive content');
        verifyStudio($blocked($paper + ['endingHtml' => $unprintable], $format), 'End notes cannot drop interactive content');
        $context = $paper;
        $context['questions'][0]['context'] = $unprintable;
        verifyStudio($blocked($context, $format), 'Context cannot drop interactive content');
    }
}
$literal = chr(96) . 'x' . chr(96);
$paper['questions'][0]['html'] = '<pre>' . $literal . '</pre><code>' . $literal . '</code><p>' . $literal . '</p>';
$code = stemWorksheetOutput(stemStudioValidateWorksheet($paper), 'docx', 0)['questions'][0]['html'];
verifyStudio(substr_count($code, $literal) === 2 && substr_count($code, '\(') === 1, 'Only prose backticks are math');
foreach (['hidden', 'class="private"', 'style="opacity:0%"'] as $hide) {
    $graph = '<p>OK</p><embed type="image/svg+xml" ' . $hide . ' script="' . $private . '">';
    verifyStudio(stemStudioWorksheetHtml($graph, origin: 'native') === '<p>OK</p>', 'Remove hidden graphs before rasterization');
}
$graph = '<p>OK</p><embed type="image/svg+xml" aria-hidden="true" script="' . $private . '">';
verifyStudio(stemStudioWorksheetHtml($graph, origin: 'native') === '<p>OK</p>' . stemWorksheetUnavailable(),
    'Discard graph code before rasterization and warn about a potentially visible omitted graph');
verifyStudio(stemWorksheetSeeds([4, 4], [[], []], true, 1) === [1013, 1013], 'Same-seed assignments advance together');
verifyStudio(stemWorksheetSeeds([4, 4], [[5, 7, 11], [7, 11, 13]], true, 1) === [11, 11], 'Same-seed lists use the intersection');
verifyStudio(stemWorksheetSeeds([4, 7], [[3, 4, 5], [7]], false, 2) === [5, 7], 'Cycle each fixed list without inventing seeds');
try {
    stemWorksheetSeeds([4, 4], [[5], [7]], true, 1);
    verifyStudio(false, 'Conflicting fixed seeds were ignored');
} catch (InvalidArgumentException $e) {
    verifyStudio(str_contains($e->getMessage(), 'overlap'), 'Explain conflicting fixed seeds');
}
$body = ['source' => 'draft', 'draft' => $draft, 'versionCount' => 3];
$atOnce = stemWorksheetSource($DBH, 0, 0, $body, true, 'Fixture');
$preferences = $_SESSION['userprefs'];
$mathMode = $_SESSION['mathdisp'];
$_SESSION['userprefs'] = ['graphdisp' => 0, 'drawentry' => 0];
$_SESSION['mathdisp'] = 2;
$rerun = stemWorksheetSource($DBH, 0, 0, $body, true, 'Fixture');
verifyStudio($_SESSION['userprefs'] === ['graphdisp' => 0, 'drawentry' => 0] && $_SESSION['mathdisp'] === 2, 'Restore viewer preferences');
$_SESSION['userprefs'] = $preferences;
$_SESSION['mathdisp'] = $mathMode;
foreach ([0, 1, 2] as $version) {
    foreach (['print', 'key'] as $format) {
        verifyStudio(stemWorksheetOutput($atOnce, $format, $version) === stemWorksheetOutput($rerun, $format, $version),
            'Deterministic prompt/key generation across display preferences');
    }
}
verifyStudio(array_column($atOnce['questions'][0]['versions'], 'seed') === [1320, 2329], 'Distinct draft version seeds');
$atOnce['endingHtml'] = $atOnce['questions'][1]['html'];
foreach (['print', 'docx', 'vershion'] as $format) {
    verifyStudio(stemWorksheetOutput($atOnce, $format, 1)['endingHtml'] !== '', 'Preserve closing directions');
}
// Use the existing synthetic Test Parrot package, including its two ordered
// positions, embedded image, multipart weights and choice flags.
$exchange = json_decode(json_encode($titledPackage), true);
$bank = &$exchange['questionBanks'][0]['record'];
$bank['generator'] = ['name' => 'MyOpenSTEM', 'version' => '3'];
$bank['bank']['questions'][0]['allowMultiple'] = true;
$paragraph = static fn(string $s) => $doc($s)['content'][0];
$stem = &$bank['bank']['questions'][1]['stem']['content'];
$stem[0]['worksheetSection'] = 'directions';
$stem[1]['worksheetSection'] = 'heading';
$stem[] = ['worksheetSection' => 'context'] + $paragraph('CONTEXT_MARK');
$stem[] = ['worksheetSection' => 'ending'] + $paragraph('END_MARK');
$stem[] = ['type' => 'code-block', 'content' => [
    ['type' => 'text', 'text' => $literal], ['type' => 'hard-break'],
    ['type' => 'text', 'text' => '    ' . $literal, 'marks' => ['inline-code']],
]];
$stem[] = ['type' => 'table', 'content' => [['type' => 'table-row', 'content' => [[
    'type' => 'table-cell', 'header' => true, 'colspan' => 2, 'content' => [$paragraph('HEADER_MARK')],
]]]]];
$stem[] = ['type' => 'paragraph', 'content' => [['type' => 'display-math', 'source' => 'x']]];
$exchange['exams'][0]['positions'][0] += ['workLines' => 7, 'space' => 'grid', 'pageBreak' => true];
$roundtrip = vershionWorksheet($exchange);
$item = $roundtrip['questions'][0];
verifyStudio($roundtrip['directionsHtml'] !== '' && str_contains($roundtrip['endingHtml'], 'END_MARK') &&
    str_contains($item['context'], 'CONTEXT_MARK') && $item['heading'] !== '', 'Restore separate rich directions and heading');
verifyStudio(!str_contains($item['html'], 'CONTEXT_MARK') && !str_contains($item['html'], 'END_MARK'),
    'Avoid printing both the directions and their portable fallback');
verifyStudio($item['lines'] === 7 && $item['space'] === 'grid' && $item['pageBreak'], 'Keep the exam position layout');
verifyStudio(str_contains($item['html'], "\n    " . $literal) && str_contains($item['html'], '<th colspan="2">') &&
    str_contains($item['html'], '\[x\]'), 'Keep code whitespace, table headers and display math');
verifyStudio(str_contains($roundtrip['questions'][1]['html'], 'role="group"'), 'Remember the multiple-select control');
$stem[] = ['type' => 'unknown-interactive'];
try {
    vershionWorksheet($exchange);
    verifyStudio(false, 'An unknown document block was omitted');
} catch (InvalidArgumentException $e) {
    verifyStudio(str_contains($e->getMessage(), 'cannot be printed'), 'Explain unsupported package content');
}
unset($stem, $bank);
$chart = $blank + ['chart' => 'pie', 'chartlabels' => 'A|B', 'chartdata' => '12,8'];
$paperChart = stemWorksheetSource($DBH, 0, 0, ['source' => 'draft', 'draft' => ['questions' => [$chart]]], true, 'Fixture');
$display = stemWorksheetOutput($paperChart, 'print', 0)['questions'][0]['html'];
verifyStudio(str_contains($display, 'worksheet-pie') && str_contains($display, '60%') && str_contains($display, '40%') &&
    !str_contains($display, 'script') && !str_contains($display, 'data-pie'), 'Represent the native pie without a network script');
verifyStudio(str_contains(stemStudioWorksheetHtml('<div class="piechart" data-pie="[]"></div>', origin: 'file'),
    'worksheet-unsupported'), 'Imported scripts cannot claim to be native chart data');
$metadata = 'class="piechart" data-pie="' . htmlspecialchars(json_encode([[$private, 40], ['B', 60]]), ENT_QUOTES) . '"';
verifyStudio(stemStudioWorksheetHtml('<input type="hidden" ' . $metadata . '>', origin: 'native') === '',
    'Remove hidden inputs before looking at chart metadata');
verifyStudio(str_contains(stemStudioWorksheetHtml('<div ' . $metadata . '></div>', origin: 'native'), 'worksheet-unsupported'),
    'An unverified chart in directions cannot promote metadata to student text');
$previewButton = '<input id="qn0"><button class="btn" type="button" id="pbtn0">' . _('Preview') . '</button>';
verifyStudio(str_contains(stemStudioWorksheetHtml($previewButton, origin: 'directions'), 'worksheet-unsupported'),
    'A visible button in assignment directions is never an engine-generated equation preview');
verifyStudio(str_contains(stemStudioWorksheetHtml(str_replace(_('Preview'), 'MARK', $previewButton), origin: 'native'),
    'worksheet-unsupported'), 'Require the native preview label as well as adjacent IDs');
$nativeChart = stemStudioCompileQuestion($chart, true);
$pieRender = stemStudioRender($DBH, $nativeChart, 311, true, false);
$unverified = '<div class="studio-chart"><div ' . $metadata . '></div></div>';
foreach ([$unverified, '<div hidden>' . $pieRender['html'] . '</div>' . $unverified,
    '<div hidden>' . $pieRender['html'] . '</div>'] as $case) {
    $checked = stemStudioWorksheetHtml($case, origin: 'native', pieControl: $nativeChart['control']);
    verifyStudio(!str_contains($checked, $private) && str_contains($checked, 'worksheet-unsupported'),
        'Require one visible chart matching the generated sector data');
}
echo ($checks - $initial) . " worksheet export checks passed\n";
