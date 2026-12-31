<?php
// php tests/stemworksheet_scoring.php [--json]
// Native render, score and worksheet snapshot without a configured site.
// The browser test uses the very same snapshots for the document writers.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
require_once 'includes/sanitize.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudioworksheet.php';

$DBH = new class extends PDO { public function __construct() {} };
$myrights = 40;
$imasroot = '';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = ['graphdisp' => 1, 'mathdisp' => 9, 'userprefs' => ['graphdisp' => 1, 'drawentry' => 1]];

function checkPaper(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}

// A slash normally takes just the nearest ASCIIMath tokens. A whole
// differential or primed variable has to stay together on paper.
$rates = stemStudioWorksheetWithTex(['directionsHtml' => '<p>`ds/dR`</p>',
    'questions' => [['html' => "<p>`r'/r`</p><code>`ds/dR`</code>", 'context' => '<p>`dr/ds`</p>',
        'key' => "`ds / dR` and `r' / r`"]]], true);
$topRate = '\\frac{{{d}{s}}}{{{d}{R}}}';
$primeRate = "\\frac{{{r}'}}{{r}}";
$rate = $rates['questions'][0];
checkPaper(str_contains($rates['directionsHtml'], $topRate) &&
    str_contains($rate['html'], $primeRate) && str_contains($rate['html'], '<code>`ds/dR`</code>') &&
    str_contains($rate['context'], '\\frac{{{d}{r}}}{{{d}{s}}}') &&
    str_contains($rate['key'], $topRate) && str_contains($rate['key'], $primeRate),
    'Complete numerator and denominator in worksheet rates');
$ordinary = new AMtoTeX();
foreach (['dy/dx', 'dt/dz', 'a/b', 'cds/dR', 'ds/dR+1', 'ds/dR^2', 's/t/u', '"ds/dR"', 'dr / (ds+1)', "a+b'/b", "r'/r^2"] as $expression) {
    $result = stemStudioWorksheetWithTex(['directions' => '', 'questions' => [['html' => '`' . $expression . '`']]]);
    checkPaper(str_contains(html_entity_decode($result['questions'][0]['html']), $ordinary->convert($expression)),
        'Keep ordinary ASCIIMath grouping for ' . $expression);
}

// Use the actual multipart renderer. It adds an empty afterquestion marker
// between the response field and its equation preview button.
$calculation = ['type' => 'multipart', 'description' => 'PRIVATE_FIXTURE_MARKER',
    'control' => '$anstypes = array("calculated","calculated")' . "\n" . '$answer = array(77231,77232)',
    'text' => '<p>FIRST $answerbox[0] SECOND $answerbox[1]</p>'];
$paper = stemWorksheetRenderItem($DBH, $calculation, 7, 0, true, 4);
checkPaper($paper['issue'] === '' && substr_count($paper['html'], '__________') === 2 &&
    !str_contains($paper['html'], _('Preview')) && !str_contains($paper['html'], '<button') &&
    str_contains($paper['key'], '77231') && str_contains($paper['key'], '77232'), 'Multipart equation previews');
$roundTrip = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [
    $paper + stemWorksheetItem(0, $calculation['description'], 4, 0, 7)]]);
foreach (['print', 'docx', 'key', 'vershion'] as $format) {
    $form = stemWorksheetOutput($roundTrip, $format, 0)['questions'][0];
    checkPaper(substr_count($form['html'], '__________') === 2 && !str_contains($form['html'], '7723') &&
        (in_array($format, ['print', 'docx'], true) ? !array_key_exists('key', $form) :
        str_contains($form['key'], '77232')), 'Preserve responses and separate teacher keys in ' . $format);
}

// The question editor can wrap a single response to fit a narrow screen.
// Regenerate the blank from the native field, never from its value or label.
$entryStyle = 'display:inline-flex;align-items:center;max-width:100%;flex-wrap:wrap;gap:6px';
$entryBox = '<span class="stem-entry"><span style="' . $entryStyle . '">$answerbox</span></span>';
foreach (['string' => 'ZEPHYR', 'number' => '98173'] as $kind => $secret) {
    $source = ['type' => $kind, 'description' => 'PRIVATE_FIXTURE_MARKER',
        'control' => '$answer = "' . $secret . '"', 'text' => '<p>ENTRY ' . $entryBox . ' END</p>'];
    $entry = stemWorksheetRenderItem($DBH, $source, 7, 0, true, 3);
    checkPaper($entry['issue'] === '' && str_contains($entry['key'], $secret), 'Printable wrapped ' . $kind);
    $copy = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [
        $entry + stemWorksheetItem(0, $source['description'], 3, 0, 7)]]);
    foreach (['print', 'docx', 'key', 'vershion'] as $format) {
        $form = stemWorksheetOutput(stemStudioValidateWorksheet($copy), $format, 0)['questions'][0];
        checkPaper(preg_match('/ENTRY\s+_{10}\s+END/', strip_tags($form['html'])) &&
            !str_contains($form['html'], $secret) && !str_contains($form['html'], 'style=') &&
            (in_array($format, ['print', 'docx'], true) ? !isset($form['key']) : str_contains($form['key'], $secret)),
            'Wrapped entry and separate key in ' . $format);
    }
}
$plainEntry = str_replace('$answerbox', '<input type="text" id="qn1" value="PRIVATE_FIXTURE_MARKER">', $entryBox);
foreach (['file', 'directions', 'preview'] as $origin) {
    checkPaper(str_contains(stemStudioWorksheetHtml($plainEntry, origin: $origin), 'worksheet-unsupported'),
        'Do not infer a native field in ' . $origin);
}
foreach ([str_replace('gap:6px', 'gap:var(--spacing)', $plainEntry),
    str_replace('gap:6px', 'gap:6px;opacity:0.01', $plainEntry),
    str_replace('<input', 'Other <input', $plainEntry),
    str_replace('<input', '<input hidden', $plainEntry),
    str_replace('<input', '<input readonly', $plainEntry),
    str_replace('<input', '<input disabled', $plainEntry),
    str_replace('</span></span>', '<input type="hidden" value="PRIVATE_FIXTURE_MARKER"></span></span>', $plainEntry),
    str_replace('</span></span>', '<input type="text" id="qn2"></span></span>', $plainEntry),
    str_replace('<input', '<template>PRIVATE_FIXTURE_MARKER</template><input', $plainEntry),
    str_replace('<input', '<!-- hidden --><input', $plainEntry),
    str_replace(['<span style', '</span></span>'], ['<p style', '</p></span>'], $plainEntry),
    str_replace('</span></span>', '<span id="p2"></span></span></span>', $plainEntry),
    str_replace('</span></span>', '<span id="p1">PRIVATE_FIXTURE_MARKER</span></span></span>', $plainEntry),
    str_replace('type="text"', 'type="range"', $plainEntry)] as $other) {
    $result = stemStudioWorksheetHtml($other, origin: 'native');
    checkPaper(str_contains($result, 'worksheet-unsupported') && !str_contains($result, 'PRIVATE_FIXTURE_MARKER'),
        'Unknown formatting, mixed content and non-text fields keep their paper hold');
}

// Only the engine knows which preview button and output belong to a
// response field. An authored button can have the exact same label and ID.
$input = '<input id="qn1000" type="text">';
$gap = '<span class="afterquestion"></span>';
$button = '<button class="btn" id="pbtn1000" type="button">' . _('Preview') . '</button>';
foreach ([$input . $button, $input . $gap . $button,
    $input . $gap . str_replace('type="button"', 'type="button" onclick="showSpecimen()"', $button)] as $preview) {
    foreach (['native', 'directions', 'file', 'preview'] as $origin) {
        checkPaper(str_contains(stemStudioWorksheetHtml($preview, origin: $origin), 'worksheet-unsupported'),
            'A custom preview button still needs replacement');
    }
}
foreach (['point', 'vector', 'units'] as $kind) {
    $control = $kind === 'units' ? '$answer = 5' :
        '$answer = "1,2"' . "\n" . '$answerformat = "list"' . "\n" . '$displayformat = "' . $kind . '"';
    $text = 'First $answerbox' . ($kind === 'units' ? ' cm $previewloc' : '') . ' end';
    $expected = ['units' => '__________ cm', 'point' => '( __________ )', 'vector' => '< __________ >'][$kind];
    foreach (['calculated', 'multipart'] as $type) {
        if ($type === 'multipart') {
            $control = '$anstypes = array("calculated","number")' . "\n" .
                str_replace(['$answer ', '$answerformat ', '$displayformat '],
                    ['$answer[0] ', '$answerformat[0] ', '$displayformat[0] '], $control) . "\n" . '$answer[1] = 9';
            $text = str_replace(['$answerbox', '$previewloc'], ['$answerbox[0]', '$previewloc[0]'], $text) .
                ' other $answerbox[1]';
        }
        $source = ['type' => $type, 'description' => 'Fixture', 'control' => $control, 'text' => $text];
        $normal = stemStudioRender($DBH, $source, 7, true, false);
        checkPaper(str_contains($normal['html'], 'id="pbtn'), 'Interactive preview remains available');
        $formatted = stemWorksheetRenderItem($DBH, $source, 7, 0, true, 4);
        checkPaper($formatted['issue'] === '' && $formatted['key'] !== '' &&
            str_contains(stemStudioPlain($formatted['html']), 'First ' . $expected . ' end'),
            'Keep delimiters or units exactly once in ' . $type . ' ' . $kind);
    }
}
$wrapping = '<table><tr><td style="overflow-wrap:normal;word-break:normal;hyphens:none">COLUMN</td>' .
    '<td style="hyphens:none">TOTAL</td></tr></table>';
checkPaper(stemStudioWorksheetHtml($wrapping, origin: 'native') === '<table><tr><td>COLUMN</td><td>TOTAL</td></tr></table>',
    'A non-hyphenating column remains visible without copying its style');
foreach (['hyphens:var(--rule)', 'hyphens:none;mask:none', 'overflow-wrap:inherit', 'word-break:unknown'] as $style) {
    checkPaper(str_contains(stemStudioWorksheetHtml('<p style="' . $style . '">TEXT</p>', origin: 'native'),
        'worksheet-unsupported'), 'Do not drop unknown formatting');
}
// Native static prompt drawings use a transient response alongside the held
// item. Neither the old client nor the saved-file reader accepts SVG.
$axis = '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="PRIVATE_FIXTURE_MARKER" ' .
    'viewBox="0 0 300 120" font-size="16" width="100%" style="max-width:25em">' .
    '<rect width="300" height="120" fill="#fff"/><g stroke="#346" stroke-width="2">' .
    '<path d="M12 60H280 M20 50V70 L22,70"/><polyline points="32,20 42,30 60,45" fill="none"/>' .
    '<ellipse cx="200" cy="60" rx="31.333333333333" ry="11" fill="none"/>' .
    '<circle cx="100" cy="60" r="6" fill="black"/></g><text x="15" y="94">0</text></svg>';
$probe = static function (string $svg, bool $drawings = true) use ($DBH, $calculation): array {
    $question = $calculation;
    $question['text'] = $svg . $question['text'];
    return stemWorksheetRenderItem($DBH, $question, 7, 0, true, 4, collectDrawing: $drawings);
};
$oldClient = $probe($axis, false);
$heldItem = $probe($axis);
$transient = $heldItem['pendingDrawing'] ?? null;
unset($heldItem['pendingDrawing']);
checkPaper($heldItem === $oldClient && $heldItem['issue'] === 'interactive' && !$heldItem['key'] &&
    !str_contains($heldItem['html'], '<svg') && str_contains($heldItem['html'], 'worksheet-unsupported'),
    'Missing graphics support retains the exact original hold');
checkPaper($transient && str_contains($transient['svg'], '>0</text>') &&
    !str_contains(json_encode($transient), 'PRIVATE_FIXTURE_MARKER') &&
    str_contains($transient['svg'], 'viewBox="0 0 300 120"') && str_contains($transient['svg'], 'width="300"') &&
    substr_count($transient['html'], $transient['token']) === 1 &&
    substr_count($transient['html'], '__________') === 2 && $transient['key'] === $paper['key'],
    'Visible plot and calculated blanks have a PNG candidate and the original key');
foreach (['preview', 'file', 'directions'] as $origin) {
    $drawing = [];
    $blocked = stemStudioWorksheetHtml($axis, origin: $origin, staticDrawing: $drawing);
    checkPaper(!$drawing && str_contains($blocked, 'worksheet-unsupported'), 'Native drawings only');
}
foreach ([
    '<text x="12" y="60" fill="white">PRIVATE_FIXTURE_MARKER</text>',
    '<g aria-hidden="true"><text x="12" y="60">PRIVATE_FIXTURE_MARKER</text></g>',
    '<text hidden x="12" y="60">PRIVATE_FIXTURE_MARKER</text>',
    '<text x="12" y="60" opacity="0">PRIVATE_FIXTURE_MARKER</text>',
    '<g style="display:none"><circle r="2" cx="9" cy="10"/></g>',
    '<title>PRIVATE_FIXTURE_MARKER</title>', '<desc>PRIVATE_FIXTURE_MARKER</desc>',
    '<g transform="translate(10)"/>', '<use href="#path"/>', '<image href="data:,"/>',
    '<foreignObject/>', '<svg/>', '<animate/>', '<path d="M1 1H12" onclick="unused"/>',
    '<path d="M1 1H12" stroke="url(#paint)"/>', '<path d="M1 2H3T5 4"/>',
    '<path d="M1 2H301"/>', '<path d="M1 2L3"/>', '<path d="M1 2L3,4 junk"/>',
    '<circle cx="1" cy="1" r="20"/>', '<path d="M1 2H3" d="M1 2H4"/>',
    '<rect x="292" y="10" width="35" height="10"/>', '<g><circle cx="4" cy="5" r="1"/>',
    '<circle cx="100" cy="60" r="1e20"/>', '<circle cx="1" cy="3"/>',
    str_repeat('<g>', 10) . str_repeat('</g>', 10), str_repeat('<g/>', 260),
] as $unsupported) {
    $bad = $probe(str_replace('</svg>', $unsupported . '</svg>', $axis));
    checkPaper(!isset($bad['pendingDrawing']) && $bad['issue'] !== '' &&
        !str_contains(json_encode($bad), 'PRIVATE_FIXTURE_MARKER'), 'Unsupported or private drawing stays held');
}
foreach ([$axis . $axis, '<label>' . $axis . '</label>', '<div role="group">' . $axis . '</div>',
    $axis . '<button>Check</button>', $axis . '<details><summary>Reveal</summary>PRIVATE_FIXTURE_MARKER</details>',
    $axis . '<img src="/img/studio/box-plot.png">', str_replace('max-width:25em', 'visibility:hidden', $axis),
    str_replace('300 120', '90000 120', $axis)] as $input) {
    checkPaper(!isset($probe($input)['pendingDrawing']), 'Hold mixed, staged or unsupported images');
}
// A paper drawing cannot depend on styles from the surrounding page.
// Changing the size of covered text, for example, could expose a label.
$label = '<text x="12" y="60">HIDDEN</text><rect x="8" y="45" width="53" height="22" fill="white"/>';
$covered = str_replace('</svg>', $label . '</svg>', $axis);
$inherits = str_replace(' font-size="16"', '', $covered);
foreach ([
    $covered, $inherits, str_replace(' font-size="16"', '', $axis),
    str_replace('</svg>', '<circle cx="17" cy="94" r="12" fill="white"/></svg>', $axis),
    str_replace('</svg>', '<path d="M10 80H100V110H10Z" fill="white"/></svg>', $axis),
    '<div style="font-size:8px">' . $inherits . '</div>',
    '<p style="font-family:serif">' . $axis . '</p>', '<div style="overflow:hidden">' . $axis . '</div>',
    '<p style="color:white">' . str_replace('>0</text>', '>HIDDEN</text>', str_replace('<text ', '<text fill="currentColor" ', $axis)) . '</p>',
    '<figure aria-hidden="true">' . $axis . '</figure>', '<div hidden>' . $axis . '</div>',
    str_replace('width="100%"', 'width="120" height="300"', $axis),
    '<div class="studio-chart"></div>' . $axis, $axis . '<div class="studio-chart">No data</div>',
] as $input) {
    checkPaper(!isset($probe($input)['pendingDrawing']), 'Hold dependent or covered labels and unrelated charts');
}
$long = $probe($axis . str_repeat('X', 60000 - mb_strlen($heldItem['html'])));
checkPaper(mb_strlen($long['html']) === 60000 && !isset($long['pendingDrawing']), 'Hold oversized paper replacement');
$longKey = ['type' => 'number', 'description' => 'Large answer',
    'control' => '$answer = 4' . "\n" . '$showanswer = "' . str_repeat('A', 11000) . '"',
    'text' => $axis . '<p>VALUE $answerbox</p>'];
$plainKey = stemWorksheetRenderItem($DBH, array_replace($longKey, ['text' => '<p>VALUE $answerbox</p>']), 7, 0, true, 4);
$tooLarge = stemWorksheetRenderItem($DBH, $longKey, 7, 0, true, 4, collectDrawing: true);
checkPaper(mb_strlen($plainKey['key']) > 10000 && !isset($tooLarge['pendingDrawing']) &&
    $tooLarge['issue'] === 'interactive' && !$tooLarge['key'], 'Hold oversized paper key');
$emptySvg = '<svg role="img" viewBox="0 0 100 100"><rect x="10" y="10" width="80" height="80" fill="none" stroke="none"/></svg>';
foreach ([$emptySvg, str_replace('fill="none"', 'fill="#FFF"', $emptySvg),
    '<svg role="img" viewBox="0 0 100 100"><g fill="none"><circle cx="30" cy="30" r="9"/></g></svg>',
    '<svg role="img" viewBox="0 0 100 100"><line x1="3" y1="4" x2="13" y2="14"/></svg>'] as $blank) {
    checkPaper(!isset($probe($blank)['pendingDrawing']), 'No painting instructions for a blank picture');
}
checkPaper(isset($probe(str_replace('stroke="none"', 'stroke="#123"', $emptySvg))['pendingDrawing']),
    'A dark outline on white paper remains printable');
$answerSvg = '<svg viewBox="0 0 40 40"><g><text x="1" y="8">PRIVATE_FIXTURE_MARKER</text></g></svg>';
checkPaper(stemWorksheetAnswer(['Correct value: 4 ' . $answerSvg], '') === 'Part 1. Correct value: 4' &&
    stemWorksheetAnswer([$answerSvg . '<p>x &lt; 3</p>' . $answerSvg . 'Second line'], '') === "Part 1. x < 3\nSecond line" &&
    stemWorksheetAnswer([$answerSvg], '') === 'Part 1. ' . _('Teacher review'),
    'Keep the written answer around key drawings but never use text from inside a graphic');
checkPaper(stemWorksheetAnswer(['x<y ' . $answerSvg], '') === 'Part 1. x<y' &&
    stemWorksheetAnswer([$answerSvg . ' u<v'], '') === 'Part 1. u<v' &&
    stemWorksheetAnswer(['x<y' . $answerSvg . '<br>z &gt; 1'], '') === "Part 1. x<y\nz > 1" &&
    stemWorksheetAnswer(['<p><b>Answer</b><svg/> 4</p>'], '') === 'Part 1. Answer 4' &&
    stemWorksheetAnswer(['<svg><text>HIDDEN</text>'], '') === 'Part 1. ' . _('Teacher review'),
    'Comparisons must not swallow a drawing boundary or pull hidden labels into the key');
$nestedKey = '<svg viewBox="0 0 100 100"><svg><text>HIDDEN</text></svg><svg/></svg>';
checkPaper(stemWorksheetAnswer(['Before ' . $nestedKey . 'after'], '') === 'Part 1. Before after' &&
    stemWorksheetAnswer(['x<y and z>1 ' . $answerSvg], '') === 'Part 1. x<y and z>1' &&
    stemWorksheetAnswer(['x<y and z>1' . $answerSvg . '<script defer>HIDDEN</script><br><b>Line two</b>'], '') ===
        "Part 1. x<y and z>1\nLine two" &&
    stemWorksheetAnswer(['<p>4</p><svg><text>HIDDEN</text></svg></svg>'], '') === 'Part 1. ' . _('Teacher review'),
    'Nested SVGs and pairs of comparison signs keep the written answer separate');
$angle = '<svg width=40><text>90&deg;HIDDEN</text></svg>';
foreach (['', $angle, $nestedKey] as $illustration) {
    checkPaper(stemWorksheetAnswer(['x<y and z>1' . $illustration], '') === 'Part 1. x<y and z>1' &&
        stemWorksheetAnswer([$illustration . 'x<y'], '') === 'Part 1. x<y' &&
        stemWorksheetAnswer(['<table><tr><td nowrap>4</td></tr></table>' . $illustration], '') === 'Part 1. 4' &&
        stemWorksheetAnswer(['<ol reversed><li>Four</li></ol>' . $illustration], '') === 'Part 1. Four' &&
        stemWorksheetAnswer(['<details open>Four</details>' . $illustration], '') === 'Part 1. Four',
        'Do not mistake written comparisons for tags, or HTML flags for comparisons');
}
// Exercise the assignment path, including the separate response and two
// forms, without a site or a student's data.
require_once 'assess2/AssessInfo.php';
$snapshot = new class($axis, $calculation) extends AssessInfo {
    private array $fixture;
    public function __construct(string $svg, array $example, private int $slots = 1) {
        $this->fixture = ['id' => 8, 'qtype' => $example['type'], 'control' => $example['control'],
            'qtext' => $svg . $example['text'], 'qcontrol' => '', 'answer' => '', 'solution' => '',
            'solnopts' => 0, 'hasimg' => 0, 'a11yalttype' => 0, 'a11yalt' => 0, 'solutionopts' => 0,
            'description' => $example['description'], 'lastmoddate' => 0];
    }
    public function getSetting($key) { return ['shuffle' => 4, 'name' => 'Fixture', 'intro' => ''][$key]; }
    public function overrideSetting($key, $value) {}
    public function assignQuestionsAndSeeds($ispractice = false, $attempt = 0, $oldquestions = false, $oldseeds = false) {
        return [range(31, 30 + $this->slots), array_fill(0, $this->slots, 7)];
    }
    public function extractSettings($keys) { return []; }
    public function getQuestionSettings($id) { return ['questionsetid' => 8, 'points_possible' => 4]; }
    public function getQuestionSetting($id, $field) { return null; }
    public function getQuestionSetData($qsid) { return $this->fixture; }
};
$batch = [];
$held = stemWorksheetForms($DBH, 1, 2, [], false, '', $snapshot, 0, 2, $batch);
$sheet = stemStudioValidateWorksheet($held);
checkPaper(count($batch) === 2 && array_column($batch, 'slot') === [0, 0] && array_column($batch, 'version') === [0, 1] &&
    $batch[0]['token'] === $batch[1]['token'] && !str_contains(json_encode($held), 'pendingDrawing') &&
    !str_contains(json_encode($held), '<svg') && $sheet['questions'][0]['versions'][0]['issue'] === 'interactive',
    'Bounded per-version drawings travel separately from the held assignment');
if (in_array('--drawing', $argv, true)) {
    echo json_encode(['worksheet' => $sheet, 'drawings' => $batch], JSON_THROW_ON_ERROR);
    exit;
}

// A dark point just past an end-aligned tick is in its row but does not
// cover it. An axis name can also be above the point in the same column.
$plot = '<svg role="img" viewBox="0 0 310 194" font-size="14" aria-label="PRIVATE_FIXTURE_MARKER">' .
    '<rect width="310" height="194" fill="#fff"/><path d="M52 28V160H290" fill="none" stroke="#346"/>' .
    '<text x="52" y="17">Reading (°C)</text><g text-anchor="end"><text x="44" y="36">50</text></g>' .
    '<polyline points="52,32 180,70 290,85" stroke="#135" fill="none"/>' .
    '<circle cx="52" cy="32" r="4" fill="#135"/></svg>';
$checkedPlot = $probe($plot)['pendingDrawing'] ?? null;
checkPaper($checkedPlot && isset($checkedPlot['pointPlot']) && !isset($checkedPlot['svg']) &&
    !str_contains(json_encode($checkedPlot), 'PRIVATE_FIXTURE_MARKER'), 'A point near a tick requires an ink check');
foreach ([
    str_replace('cx="52"', 'cx="51"', $plot),
    str_replace('cy="32"', 'cy="31"', $plot),
    str_replace('r="4"', 'r="12"', $plot),
    str_replace('text-anchor="end"', 'text-anchor="middle"', $plot),
    str_replace('x="44"', 'x="44" text-anchor="start"', $plot),
    str_replace('text-anchor="end"', 'text-anchor="end" stroke="black"', $plot),
    str_replace('>50<', '>Other<', $plot),
    str_replace('Reading (°C)', str_repeat('X', 25), $plot),
    str_replace('x="52" y="17"', 'x="52" y="17" font-size="25"', $plot),
    str_replace('Reading (°C)', '測定値', $plot),
    str_replace('>50<', '>५०<', $plot),
    str_replace('>50<', '>5</text><text x="44" y="36" opacity="0">0<', $plot),
    str_replace('viewBox="0 0 310 194"', 'viewBox="0 0 500 500"', $plot),
    str_replace('</svg>', str_repeat('<text x="44" y="170">0</text>', 11) . '</svg>', $plot),
    str_replace('</svg>', '<rect x="30" y="23" width="15" height="18" fill="white"/></svg>', $plot),
] as $unsupported) {
    checkPaper(!isset($probe($unsupported)['pendingDrawing']), 'Hold covered or ambiguous plot labels');
}
$plotClass = get_class($snapshot);
$plotSource = new $plotClass($plot, $calculation);
$oldPlots = $plots = [];
$oldHeld = stemWorksheetForms($DBH, 1, 2, [], false, '', $plotSource, 0, 2, $oldPlots);
$plotHeld = stemWorksheetForms($DBH, 1, 2, [], false, '', $plotSource, 0, 2, $plots, true);
// Each rendered version gets a new local question ID.
$oldHeld['questions'][0]['id'] = $plotHeld['questions'][0]['id'];
$oldHeld['questions'][0]['versions'][0]['id'] = $plotHeld['questions'][0]['versions'][0]['id'];
checkPaper(!$oldPlots && count($plots) === 2 && $oldHeld === $plotHeld &&
    $oldHeld['questions'][0]['issue'] === 'interactive' && !str_contains(json_encode($plotHeld), 'pointPlot'),
    'Old clients keep the original hold and no temporary plot');
if (in_array('--point-plot', $argv, true)) {
    echo json_encode(['worksheet' => stemStudioValidateWorksheet($plotHeld), 'drawings' => $plots], JSON_THROW_ON_ERROR);
    exit;
}

// A paper plot is a separate scale, never data extracted from the key.
$rise = '<div class="stem-scatter" data-x="0|1" data-ymin="-5" data-ymax="20" data-step="1" ' .
    'data-xlabel="Trial" data-ylabel="Height (m)"><div>Start $answerbox[0]</div><div>End $answerbox[1]</div></div>';
$plotQuestion = ['text' => '<p>Mark each height.</p>' . $rise] + $calculation;
$plotFixture = new $plotClass('', $plotQuestion);
$oldPaper = stemWorksheetForms($DBH, 1, 2, [], false, '', $plotFixture, 0, 2);
$blankPlots = [];
$newPaper = stemWorksheetForms($DBH, 1, 2, [], false, '', $plotFixture, 0, 2, blankPlots: $blankPlots);
$oldPaper['questions'][0]['id'] = $newPaper['questions'][0]['id'];
$oldPaper['questions'][0]['versions'][0]['id'] = $newPaper['questions'][0]['versions'][0]['id'];
checkPaper($newPaper === $oldPaper && count($blankPlots) === 2 && array_column($blankPlots, 'version') === [0, 1] &&
    $blankPlots[0]['panels'] === $blankPlots[1]['panels'] && $blankPlots[0]['panels'][0]['x'] === [0.0, 1.0] &&
    !preg_match('/7723|PRIVATE|answer|qn[0-9]|<|>/', json_encode($blankPlots)) &&
    !str_contains(json_encode($newPaper), 'pendingBlankPlot'), 'Blank graph settings are public, per version and transient');

$repeated = new $plotClass('', $plotQuestion, 19);
$allPanels = [];
$manyForms = stemWorksheetForms($DBH, 1, 2, [], false, '', $repeated, 0, 8, blankPlots: $allPanels);
checkPaper(count($allPanels) === 152 && count(array_column($allPanels, 'panels')) === 152 &&
    $allPanels[151] === ['slot' => 18, 'version' => 7, 'panels' => $blankPlots[0]['panels']] &&
    !str_contains(json_encode($manyForms), 'pendingBlankPlot'), 'Repeated scales count as one picture across eight versions');

$blank = static function (string $content, string $origin = 'native'): array {
    $scale = [];
    $input = '<input type="text" value="" aria-label="PRIVATE_FIXTURE_MARKER">';
    $html = str_replace(['$answerbox[0]', '$answerbox[1]'], $input, $content);
    $prompt = stemStudioWorksheetHtml($html, origin: $origin, blankPlot: $scale);
    checkPaper($prompt === stemStudioWorksheetHtml($html, origin: $origin), 'Plot extraction must not rewrite the task');
    return $scale['panels'] ?? [];
};
$numberLine = '<div class="stem-axis" data-min="-4" data-max="6" data-step="0.5" data-precision="1" ' .
    'data-orientation="vertical" data-marker="0"><div>$answerbox[0]</div></div>';
$interval = '<div class="stem-interval" data-min="-1.25" data-max="3.75" data-step="0.25">' .
    '<div>Left $answerbox[0]</div><div>Right $answerbox[1]</div></div>';
$lineTask = '<div class="stem-graph" data-type="line" data-labels="0|1" data-min="0" data-max="8" data-step="1">' .
    '<div class="stem-boxes">$answerbox[0] $answerbox[1]</div></div>';
$second = str_replace('Height (m)', 'Length (m)', $rise);
$scatterA = str_replace('data-ymin="-5"', 'data-ymin="0"', $rise);
$lineB = str_replace(['data-max="8"', 'data-labels="0|1"'], ['data-max="20"',
    'data-labels="0|1" data-xlabel="Trial" data-ylabel="Path (m)"'], $lineTask);
checkPaper($blank($scatterA) && $blank($lineB) && !$blank($scatterA . $lineB),
    'Matching numbers do not make a scatter and a line graph a pair');
$fromDefaults = str_replace(' data-min="0" data-max="8" data-step="1"', '', $lineTask);
$defaultLine = $blank($fromDefaults)[0];
checkPaper($defaultLine['min'] === 0.0 && $defaultLine['max'] === 10.0 && $defaultLine['step'] === 1.0 &&
    $defaultLine['xlabel'] === '' && $defaultLine['ylabel'] === '', 'Use line defaults without inventing axis names');
$plainAxis = '<div class="stem-axis" data-min="0" data-max="9">$answerbox[0]</div>';
checkPaper($blank($plainAxis)[0]['step'] === 1.0, 'Plain axis defaults to unit steps');
// A printable picture or drawable SVG can coexist with another graph.
// Recovering the picture must not hide that a paper scale is missing.
foreach (['<img src="/img/studio/example.png" alt="Trial setup">', $axis] as $picture) {
    $pictured = new $plotClass($picture, $plotQuestion);
    $manual = $artwork = [];
    $unchanged = stemWorksheetForms($DBH, 1, 2, [], false, '', $pictured, 0, 1, $artwork, true, $manual);
    checkPaper($manual === [['slot' => 0, 'version' => 0, 'review' => true]] &&
        ($picture === $axis ? count($artwork) === 1 : str_contains($unchanged['questions'][0]['html'], '<img')),
        'Keep the other picture and the request for a paper graph');
}
// A blank number line cannot stand in for a simulated instrument.
$apparatus = '<div class="stem-chem" data-kind="buret" data-initial="1.34" data-final="13.88">' .
    '<p>Delivered (mL) $answerbox[0]</p></div>';
foreach (['<p>Explain $answerbox[1]</p>', str_replace('[0]', '[1]', $plainAxis)] as $followUp) {
    $withInstrument = new $plotClass($apparatus, ['text' => $followUp] + $calculation);
    $manual = [];
    stemWorksheetForms($DBH, 1, 2, [], false, '', $withInstrument, 0, 1, blankPlots: $manual);
    checkPaper($manual === [['slot' => 0, 'version' => 0, 'review' => true]],
        'Identify a missing instrument without exporting its settings');
}
foreach (['stem-marks', 'stem-bins', 'stem-density', 'stem-venn', 'stem-curve-pair', 'stem-sampling'] as $widget) {
    $extra = '<div class="wide ' . $widget . '" data-points="77231,77232"></div>';
    foreach (['', $plainAxis] as $other) {
        $manual = [];
        stemStudioWorksheetHtml($extra . str_replace('$answerbox[0]', '<input type="text">', $other),
            origin: 'native', blankPlot: $manual);
        checkPaper($manual === ['review' => true], 'Name omitted widgets without extracting any supplied data');
    }
    checkPaper((bool)$blank('<div hidden>' . $extra . '</div>' . $plainAxis), 'Ignore hidden widgets');
}
$observe = [];
stemStudioWorksheetHtml(str_replace('data-x=', 'data-y="2|3" data-x=', $rise), origin: 'native', blankPlot: $observe);
checkPaper($observe === ['review' => true], 'Ask for a paper review without exporting the supplied series');
checkPaper($blank($numberLine)[0]['marker'] === 0.0 && $blank($numberLine)[0]['vertical'] &&
    !isset($blank($interval)[0]['marker']) && $blank($interval)[0]['min'] === -1.25 &&
    $blank($lineTask)[0]['max'] === 8.0 && count($blank($rise . $second)) === 2,
    'Keep vertical orientation, reference marks, unmarked scales and paired grids');
foreach (['preview', 'file', 'directions'] as $origin) checkPaper(!$blank($rise, $origin), 'Native plots only');
foreach ([
    $rise . $rise, str_replace('data-min="0"', 'data-min="-6"', $lineTask),
    str_replace('data-step="1"', 'data-step=""', $lineTask),
    $rise . str_replace('data-ymax="20"', 'data-ymax="10"', $second),
    $rise . $numberLine, $rise . $rise . $rise, '<table><tr><td>' . $rise . '</td></tr></table>',
    '<div hidden>' . $rise . '</div>', '<div aria-hidden="true">' . $rise . '</div>',
    str_replace('data-x=', 'data-y="31|32" data-x=', $rise), str_replace('data-x=', 'data-slope="3" data-x=', $rise),
    str_replace('data-x=', 'data-from="other" data-x=', $rise), str_replace('0|1', '1|1', $rise),
    str_replace('data-max="6"', 'data-max="nan"', $numberLine), str_replace('0.25', '0.001', $interval),
    str_replace('$answerbox[0]', '<input type="text" value="77231">', $numberLine),
    str_replace('$answerbox[0]', '<input type="text" disabled>', $numberLine),
    str_replace('$answerbox[1]', '', $lineTask), str_replace('data-type="line"', 'data-type="bars"', $lineTask),
] as $unsupported) checkPaper(!$blank($unsupported), 'Decline a hidden, ambiguous or supplied-data scale');
if (in_array('--blank-plot', $argv, true)) {
    echo json_encode(['worksheet' => stemStudioValidateWorksheet($newPaper), 'blankPlots' => $blankPlots], JSON_THROW_ON_ERROR);
    exit;
}

// A graph can be visible on screen but use a separate text alternative.
// Removing both the graph and its collapsed alternative would lose the task.
$graph = ['type' => 'calculated', 'description' => 'Fixture', 'control' => '$answer = 77231',
    'text' => '<p>Read the graph.</p><svg aria-hidden="true" viewBox="0 0 10 10">' .
        '<circle cx="3" cy="4" r="1"/></svg><details>PRIVATE_FIXTURE_MARKER</details>$answerbox'];
$graphItem = stemWorksheetRenderItem($DBH, $graph, 7, 0, true, 4);
checkPaper($graphItem['issue'] === 'interactive' && $graphItem['key'] === '' &&
    !str_contains($graphItem['html'], 'PRIVATE_FIXTURE_MARKER'), 'Do not silently discard a required graph');

foreach (['<svg><circle/></svg>', '<img src="/img/studio/box-plot.png">', '<button>Inspect</button>',
    '<embed type="image/svg+xml" script="PRIVATE_FIXTURE_MARKER">'] as $media) {
    $visual = '<p>Use the figure.</p><div aria-hidden="true">' . $media . 'PRIVATE_FIXTURE_MARKER</div>';
    foreach (['native', 'directions', 'file'] as $origin) {
        $held = stemStudioWorksheetHtml($visual, origin: $origin);
        checkPaper(str_contains($held, 'worksheet-unsupported') && !str_contains($held, 'PRIVATE_FIXTURE_MARKER') &&
            stemStudioWorksheetHtml($held, origin: 'file') === $held, 'Signal an omitted visual without exposing it');
    }
}
foreach (['<span aria-hidden="true">5 ft</span><span class="sr-only">five feet</span>',
    '<pre role="img" aria-hidden="true">A | ***</pre>',
    '<details><summary>Watch</summary><video src="lesson.mp4"></video></details>',
    '<details><summary>Predict first</summary><p>Then use 12.</p></details>',
    '<details><summary>Formula</summary><math><mn>12</mn></math></details>',
    '<label>Upload<span style="opacity:0"><input type="file"></span></label>',
    '<label>Upload<input type="file" class="sr-only"></label>',
    '<label>Upload<input type="file" style="opacity:0;color:transparent"></label>',
    '<label>Upload<input type="file" style="position:absolute;left:-9999px"></label>',
    '<label>Upload<span class="visually-hidden"><input type="file"></span></label>',
    '<label for="answer">Upload</label><div style="display:none"><input id="answer" type="file"></div>',
    '<label>Upload<span class="d-none"><input type="file"></span></label>',
    '<label for="answer">Upload</label><input type="file" id="answer" hidden>',
    '<div popover><canvas></canvas></div>', '<label>Upload<input type="file" style="opacity:0"></label>',
    '<div aria-hidden="true"><div style="width:40px;height:90px;background:red"></div></div>',
    '<div aria-hidden="true" role=" img "></div>',
    '<table><tr><td>Mass</td><td aria-hidden="true">12</td></tr></table>',
    '<ol><li aria-hidden="true">5 ft</li></ol>',
    '<table aria-hidden="true"><tr><td>12</td></tr></table>'] as $given) {
    $graph['text'] = 'Use this ' . $given . ' to calculate. $answerbox';
    $missing = stemWorksheetRenderItem($DBH, $graph, 7, 0, true, 4);
    checkPaper($missing['issue'] === 'interactive' && $missing['key'] === '' &&
        !preg_match('/5 ft|five feet|12|\*\*\*/', $missing['html']), 'Withhold the task when a given could be lost');
}
$spacer = '<table><tr><td rowspan="2">A</td><td>B</td></tr><tr aria-hidden="true"><td>&nbsp;</td></tr>' .
    '<tr><td>C</td><td>D</td></tr></table>';
$spaced = stemStudioWorksheetHtml($spacer, origin: 'native');
checkPaper(substr_count($spaced, '<tr>') === 3 && str_contains($spaced, 'rowspan="2"') &&
    !str_contains($spaced, 'aria-hidden') && !str_contains($spaced, 'worksheet-unsupported'),
    'Keep the blank row under a spanning cell');
foreach (['<!-- <svg></svg> -->', '<svg style="display:none"></svg>', '<!-- <video></video> -->',
    '<canvas style="display:none"></canvas>', '<input type="file" hidden>',
    '<label hidden>Upload<input type="file"></label>',
    '<div style="display:none"><input id="u" type="file"><label for="u">Upload</label></div>',
    '<input type="file" class="d-none">', '<input type="file" inert>', '<input type="file" style="visibility:hidden">',
    '<div style="opacity:0"><input type="file" hidden></div>',
    '<table><tr aria-hidden="true"><td>&nbsp;</td></tr></table>',
    '<div hidden><svg aria-hidden="true"></svg></div>', '<div aria-hidden="true"><svg hidden></svg></div>'] as $invisible) {
    $graph['text'] = $invisible . '<p>Calculate. $answerbox</p>';
    checkPaper(stemWorksheetRenderItem($DBH, $graph, 7, 0, true, 4)['issue'] === '',
        'A comment or invisible graphic needs no paper replacement');
}

$spec = ['type' => 'multipart', 'description' => 'Fixture',
    'control' => '$anstypes = array("number","number","number")' . "\n" . '$answer = array(77231,77232,77233)',
    'text' => '<strong>Part 1</strong> FIRST $answerbox[0] <strong>Part 2</strong> SECOND $answerbox[1] ' .
        '<strong>Part 3</strong> THIRD $answerbox[2]'];
$override = [2, 3, 5];
$thirds = [3.3333, 3.3333, 3.3333];
$expectedKey = "Part 1. 77231\nPart 2. 77232\nPart 3. 77233";
$cases = [
    '' => [.3333, .3333, 0],
    '$scoremethod[0] = "allornothing"' => [.3333, .3333, 0],
];
foreach (['allornothing' => 0, 'acct' => .667, 'singlescore' => .667] as $method => $score) {
    $cases['$scoremethod = "' . $method . '"'] = [$score];
    $cases['$scoremethod["whole"] = "' . $method . '"'] = [$score];
}
foreach ($cases as $rule => $scores) {
    $question = $spec;
    $question['control'] .= "\n" . $rule;
    $whole = count($scores) === 1;
    $_POST = ['qn1000' => '77231', 'qn1001' => '77232', 'qn1002' => '0'];
    $result = stemStudioStandalone($DBH, $question, 7, true)->scoreQuestion(0, [true, true, true]);
    $_POST = [];
    checkPaper(!$result['errors'] && $result['raw'] == [1, 1, 0] && $result['scores'] == $scores, "Scoring $rule");
    foreach ([null, $override] as $weights) {
        $item = stemWorksheetRenderItem($DBH, $question, 7, 0, true, 10, $weights);
        checkPaper(!$item['issue'] && $item['points'] === 10.0 && $item['key'] === $expectedKey &&
            substr_count($item['html'], '__________') === 3, "Lost a key, blank or total $rule");
        checkPaper($item['parts'] == ($whole ? [] : ($weights ?? $thirds)) &&
            ($item['wholeScoreParts'] ?? null) === ($whole ? 3 : null), "Incorrect worksheet awards $rule");
        if ($rule === '' && !$weights) $equal = $item;
        if ($rule === '' && $weights) $unequal = $item;
        if ($rule === '$scoremethod = "singlescore"' && $weights) $combined = $item;
    }
}
$weighted = $spec;
$weighted['control'] .= "\n" . '$answeights = array(1,3,6)';
checkPaper(stemWorksheetRenderItem($DBH, $weighted, 7, 0, true, 10)['parts'] == [1, 3, 6], 'Native weights');
checkPaper(stemWorksheetRenderItem($DBH, $weighted, 7, 0, true, 10, [5, 5])['parts'] == [1, 3, 6], 'Stale override');

// Exercise the assessment shape and an unheaded prompt with a freestanding
// last blank. Work lines must not replace any of the three responses.
$native = ['id' => 17, 'qtype' => 'multipart', 'qtext' => 'FIRST $answerbox[0] SECOND $answerbox[1] THIRD<p>$answerbox[2]</p>',
    'control' => $weighted['control'] . "\n" . '$scoremethod["whole"] = "allornothing"',
    'qcontrol' => '', 'answer' => '', 'description' => 'Fixture', 'solution' => '', 'solnopts' => 0,
    'hasimg' => 0, 'a11yalttype' => 0, 'a11yalt' => 0, 'solutionopts' => 0, 'lastmoddate' => 0];
$unheaded = stemWorksheetRenderItem($DBH, $native, 7, 0, false, 10, $override);
checkPaper($unheaded['parts'] === [] && $unheaded['wholeScoreParts'] === 3 &&
    $unheaded['key'] === $expectedKey, 'Assessment override cannot split a single score');

$choice = $spec;
$choice['control'] = <<<'CONTROL'
$anstypes = array("number","multans","number")
$answer[0] = 77231
$questions[1] = array("ALPHA","BETA","GAMMA")
$noshuffle[1] = "all"
$answers[1] = "0,2"
$answer[2] = 77233
$scoremethod = "acct"
CONTROL;
$mixed = stemWorksheetRenderItem($DBH, $choice, 7, 0, true, 10);
checkPaper($mixed['parts'] === [] && $mixed['choiceSets'] === [1 => ['AC']] &&
    $mixed['key'] === "Part 1. 77231\nPart 2. A: ALPHA\nC: GAMMA\nPart 3. 77233", 'Mixed response key');

// A single native key must survive even when part one has its own
// checkbox metadata. A conditional may only have the default explanation.
$firstChoice = ['type' => 'conditional', 'description' => 'Fixture', 'text' => 'FIRST $answerbox[0] SECOND $answerbox[1]',
    'control' => '$anstypes = "multans,number"' . "\n" . '$questions[0] = array("ALPHA","BETA","GAMMA")' . "\n" . '$answer = 0'];
$varies = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
checkPaper($varies['key'] === _('Answers may vary') && !isset($varies['choiceSets']), 'Conditional combined key');
$firstChoice['type'] = 'multipart';
$firstChoice['control'] = str_replace('$answer = 0', <<<'CONTROL'
$answers[0] = "0,2"
$answer[1] = 77232
$scoremethod = "singlescore"
$showanswer = "Select ALPHA and GAMMA. Then enter 77232."
CONTROL, $firstChoice['control']);
$explained = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
checkPaper($explained['key'] === 'Select ALPHA and GAMMA. Then enter 77232.' && !isset($explained['choiceSets']),
    'Preserve the combined explanation instead of matching it to the first option list');
$text = "Part 1. A: ALPHA\nB: or\nC: GAMMA\nPart 2. 77232";
$firstChoice['control'] = str_replace(['"BETA"', $explained['key']], ['"or"', str_replace("\n", '<br>', $text)],
    $firstChoice['control']);
$numbered = stemWorksheetRenderItem($DBH, $firstChoice, 7, 0, true, 10);
$manual = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [
    $numbered + stemWorksheetItem(0, 'Fixture', 10, 0, 7),
]]);
foreach (['key', 'vershion'] as $format) {
    checkPaper(stemWorksheetOutput($manual, $format, 0)['questions'][0]['key'] === $text,
        'Keep a literal or inside a numbered combined explanation');
}
unset($numbered['wholeScoreParts']);
$numbered['parts'] = [5, 5];
checkPaper(str_contains(stemWorksheetTeacherKey($numbered), 'Teacher review'), 'Keep the legacy checkbox safeguard');

// All standalone fixtures reuse the same question number.
unset($_SESSION['choicemap']);
$conditional = stemStudioCompileQuestion(['type' => 'multipart', 'points' => 10, 'prompt' => 'Fixture', 'bestOf' => 2,
    'parts' => array_map(fn($i) => ['type' => 'number', 'prompt' => 'Input ' . $i, 'number' => '7723' . $i], [1, 2, 3])], true);
$_POST = ['qn1000' => '77231', 'qn1001' => '0'];
$result = stemStudioStandalone($DBH, $conditional, 7, true)->scoreQuestion(0);
$_POST = [];
$optional = stemWorksheetRenderItem($DBH, $conditional, 7, 0, true, 10, $override);
checkPaper($result['scores'] == [.5] && !$result['errors'] && $optional['parts'] === [] &&
    $optional['wholeScoreParts'] === 3 && str_contains($optional['html'], 'any 2 of 3'), 'Best-of scoring');

checkPaper($optional['key'] === '1. 77231 · 2. 77232 · 3. 77233', 'One combined answer has no Part 1 prefix');
$large = ['type' => 'conditional', 'description' => 'Fixture',
    'control' => '$anstypes = "' . implode(',', array_fill(0, 101, 'number')) . '"' . "\n" . '$answer = 0',
    'text' => 'Inputs ' . implode(' ', array_map(fn($i) => '$answerbox[' . $i . ']', range(0, 100)))];
$largeItem = stemWorksheetContent(stemWorksheetRenderItem($DBH, $large, 7, 0, true, 10));
checkPaper($largeItem['wholeScoreParts'] === 101 && substr_count($largeItem['html'], '__________') === 101,
    'The part allocation limit does not apply to conditional input counts');
$large['type'] = 'multipart';
$large['control'] = '$anstypes = "' . str_repeat('number,', 100) . 'multans"' . "\n" . <<<'CONTROL'
$scoremethod = "singlescore"
$questions[100] = array("ALPHA","BETA","GAMMA")
$noshuffle[100] = "all"
$answers[100] = "0,2"
CONTROL;
$lateChoice = stemWorksheetContent(stemWorksheetRenderItem($DBH, $large, 7, 0, true, 10));
checkPaper($lateChoice['choiceSets'] === [100 => ['AC']], 'Late choices follow the native response count');

$sheet = ['title' => 'Fixture', 'questions' => []];
foreach ([$combined, $unheaded, $mixed, $optional, $equal, $unequal] as $i => $item) {
    $sheet['questions'][] = ['lines' => 2] + $item + stemWorksheetItem($i, 'PRIVATE_FIXTURE_MARKER', 10, 0, 7);
}
$saved = stemStudioValidateWorksheet($sheet);
$reopened = stemStudioValidateWorksheet(json_decode(json_encode($saved), true));
checkPaper($reopened == $saved, 'Private JSON round trip');
foreach ([['wholeScoreParts' => 3, 'parts' => $override], ['wholeScoreParts' => 1],
    ['wholeScoreParts' => 1001], ['wholeScoreParts' => '3']] as $invalid) {
    try {
        stemWorksheetContent($invalid + $combined);
        throw new RuntimeException('Accepted invalid whole-score data');
    } catch (InvalidArgumentException $expected) {}
}
$legacy = ['parts' => [3, 3, 3], 'points' => 9] + $sheet['questions'][0];
unset($legacy['wholeScoreParts']);
$legacySheet = stemStudioValidateWorksheet(['title' => 'Fixture', 'questions' => [$legacy]]);
$exact = stemWorksheetOutput($legacySheet, 'print', 0)['questions'][0];
checkPaper($exact['parts'] == [3, 3, 3] && !isset($exact['wholeScoreParts']) &&
    !isset($exact['roundedParts']), 'Keep legacy allocations and exact equal shares');
$versioned = $sheet['questions'][5];
$versioned['versions'] = [$combined];
$versions = stemStudioValidateWorksheet(['title' => 'Fixture', 'versionCount' => 2, 'questions' => [$versioned]]);
checkPaper(stemWorksheetOutput($versions, 'print', 0)['questions'][0]['parts'] == $override &&
    stemWorksheetOutput($versions, 'print', 1)['questions'][0]['wholeScoreParts'] === 3, 'Per-version scoring');
foreach (['print', 'docx'] as $format) {
    $out = stemWorksheetOutput($reopened, $format, 0);
    checkPaper(!preg_match('/7723[123]|choiceSets|"key"|PRIVATE_FIXTURE/', json_encode($out)), "Private data in $format");
    checkPaper(array_column($out['questions'], 'roundedParts') === [true] &&
        $out['questions'][4]['parts'] === $thirds && $out['questions'][4]['roundedParts'], 'Only label rounded shares');
}
if (in_array('--json', $argv, true)) echo json_encode($reopened, JSON_THROW_ON_ERROR);
else echo "Worksheet scoring and snapshot checks passed\n";
