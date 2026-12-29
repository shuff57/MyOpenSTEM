<?php

// Source snapshots are teacher documents. They never read a student's attempt.
// Use the same native seed to render both the prompt and the teacher's answer.
function stemWorksheetAnswer(array $answers, string $control): string {
    if (str_contains($control, '$grid = "-10,10,-10,10,1,1,440,440"') &&
        preg_match('/^\$answers = (\[.*\])$/m', $control, $match)) {
        $objects = json_decode($match[1], true);
        if (is_array($objects) && !array_filter($objects, fn($value) => !is_string($value))) {
            return implode('; ', $objects);
        }
    }
    $parts = [];
    foreach (array_values($answers) as $i => $answer) {
        if (is_array($answer)) $answer = implode(' / ', array_filter($answer, 'is_scalar'));
        $text = is_scalar($answer) ? (string)$answer : '';
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $text);
        $text = preg_replace('~<br\s*/?>|</(?:p|li|tr)>~i', "\n", $text);
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));
        $parts[] = sprintf(_('Part %d'), $i + 1) . '. ' . ($text !== '' ? $text : _('Teacher review'));
    }
    return implode("\n", $parts);
}

function stemWorksheetRenderItem(PDO $db, array $source, int $seed, int $version, bool $draft,
    float $points, ?array $override = null): array {
    // Studio's paired values cycle in the order entered, even for A. This copy
    // of Common Control is never written back to the assignment or its bank.
    $control = $source['control'];
    if (preg_match('/^\$inputs = \[[^\n]+\]\R\$keys = \[[^\n]+\]\R\$pick = rand\(0,(\d+)\)\r?$/m', $control, $m)) {
        $source['control'] = preg_replace_callback('/^\$pick = rand\(0,\d+\)\r?$/m',
            fn() => '$pick = ' . ($version % (1 + (int)$m[1])), $control);
    }
    $type = $source[$draft ? 'type' : 'qtype'];
    $graph = $_SESSION['graphdisp'] ?? 1;
    try {
        $_SESSION['graphdisp'] = 1;
        $render = stemStudioRender($db, $source, $seed, $draft, false);
        if (!empty($render['errors'])) throw new InvalidArgumentException(_('Preview this question first.'));
        $raw = $render['html'];
        $problem = forcefiltergraph($raw);
        $_SESSION['graphdisp'] = 0;
        require_once __DIR__ . '/../filter/graph/sscrtotext.php';
        $key = stemStudioRender($db, $source, $seed, $draft);
    } finally {
        $_SESSION['graphdisp'] = $graph;
    }
    $weights = resolveQuestionPartWeights($render['weights'] ?? [], $override);
    $sum = array_sum($weights);
    $parts = $sum > 0 && count($weights) > 1
        ? array_map(fn($weight) => round($points * $weight / $sum, 4), $weights) : [];
    // Only Studio's unannotated, fixed-range plot gets the large paper grid.
    // Custom bounds, background curves and other diagrams must stay intact.
    $plane = $type === 'draw' && str_contains($control, '$grid = "-10,10,-10,10,1,1,440,440"')
        && str_contains($control, '$snaptogrid = "1:1"')
        && preg_match('~\bscript=[\'"]setBorder\(5\);\s*initPicture\(-10,10,-10,10\);axes\(1,1,1,1,1\);[\'"]~', $raw);
    $html = stemStudioWorksheetHtml($problem, str_contains($control, '$gridchoices ='), $plane);
    $issue = '';
    if (in_array($type, ['file', 'fileupload', 'video', 'audio'], true) ||
        preg_match('/\b(?:plantcellsetup|figureviewssetup|figuretargetsetup|loadlibrary\(["\'](?:figuretarget|figureviews|plantcell)["\'])/i', $control) ||
        preg_match('~<(?:iframe|video|audio|object|applet)\b|<input[^>]*type=["\']?file\b~i', $raw) ||
        (str_contains($raw, '<canvas') && !str_contains($raw, 'drawcanvas')) ||
        preg_match('/<embed\b/i', $problem) ||
        (str_contains($raw, 'studio-chart') && !preg_match('~<(?:img|table)\b~i', $html))) {
        $issue = 'interactive';
    }
    if (str_contains($html, 'worksheet-missing-figure')) $issue = 'figure';
    if (trim(str_replace('_', '', stemStudioPlain($html))) === '' && !str_contains($html, '<img')) $issue = 'preview';
    return ['html' => $html, 'parts' => $parts, 'points' => $points, 'issue' => $issue,
        'key' => $issue || !empty($key['errors']) ? '' : stemWorksheetAnswer((array)($key['jsparams']['ans'] ?? []), $control),
        'lines' => match ($type) {
            'essay' => 6, 'choices', 'multans', 'matching', 'draw', 'string' => 0,
            'multipart', 'conditional' => 0,
            default => min(6, max(3, 1 + (int)ceil($points))),
        }];
}

function stemWorksheetItem(int $slot, string $title, float $points, int $qid, int $seed): array {
    return ['id' => bin2hex(random_bytes(8)), 'qid' => $qid, 'seed' => $seed, 'slot' => $slot,
        'title' => $title, 'points' => $points, 'parts' => [], 'heading' => '', 'lines' => 2,
        'html' => '', 'context' => '', 'key' => '', 'include' => true, 'space' => 'lines',
        'issue' => 'preview', 'pageBreak' => false];
}

function stemWorksheetDraft(PDO $db, array $draft, bool $canGradeAxes, int $version, string $name): array {
    $items = [];
    foreach (stemStudioDraftItems($draft) as $slot => $entry) {
        $seed = 311 + $slot + 1009 * $version;
        $title = is_string($entry['title'] ?? null) ? mb_substr($entry['title'], 0, 254) : '';
        $points = filter_var($entry['points'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9998]]);
        $item = stemWorksheetItem($slot, $title, $points ?: 1, 0, $seed);
        try {
            $source = stemStudioCompileQuestion($entry, $canGradeAxes);
            $item = stemWorksheetRenderItem($db, $source, $seed, $version, true, $source['points']) + $item;
            if (isset($entry['diagram'])) $item['diagram'] = stemWorksheetDiagram($entry['diagram']);
        } catch (InvalidArgumentException | RuntimeException | TypeError $error) {
            // An incomplete or held draft stays visible. Never set its approval
            // flag or print a partial question as if it were a finished item.
            $item['issue'] = !empty($entry['worksheetImport']) ? 'review' : 'preview';
            $item['html'] = is_string($entry['prompt'] ?? null) ?
                '<p>' . nl2br(htmlspecialchars(mb_substr($entry['prompt'], 0, 2000), ENT_QUOTES)) . '</p>' : '';
        }
        $items[] = $item;
    }
    return ['title' => stemStudioText($draft['title'] ?? '', 254) ?: $name, 'directions' => '', 'questions' => $items];
}

function stemStudioWorksheetSeed(PDO $db, int $cid, int $aid, ?int $version = null): array {
    require_once __DIR__ . '/../assess2/AssessInfo.php';
    $version ??= 0;
    $info = new AssessInfo($db, $aid, $cid, false);
    $info->loadQuestionSettings('all', false, false);
    // Use AssessInfo's fixed-seed mode on this local instance only. It handles
    // pools, replacement, page groups and ordering with no global RNG changes.
    $shuffle = (int)$info->getSetting('shuffle');
    $info->overrideSetting('shuffle', $shuffle | 4);
    [$ids, $seeds] = $info->assignQuestionsAndSeeds(false, $version * 1009);
    if (!$ids) throw new InvalidArgumentException(_('Add questions to the assignment or use the current draft.'));
    if (count($ids) > 150) throw new InvalidArgumentException(_('Choose an assignment with at most 150 questions.'));
    $between = $info->getSetting('interquestion_text') ?: [];
    $items = [];
    $stmt = $db->prepare('SELECT partpoints FROM imas_questions WHERE id=? AND assessmentid=?');
    foreach ($ids as $slot => $qid) {
        $setting = $info->getQuestionSettings($qid);
        $seed = (int)$seeds[$slot];
        $points = (float)($setting['points_possible'] ?? 0);
        $item = stemWorksheetItem($slot, '', $points, $qid, $seed);
        foreach ($between as $index => $section) {
            $before = (int)($section['displayBefore'] ?? -1);
            if (!empty($section['ispage']) && $before === $slot) {
                $item['pageBreak'] = true;
                if (!empty($section['pagetitle'])) $item['context'] .= '<h3>' . htmlspecialchars($section['pagetitle']) . '</h3>';
            }
            $mapped = is_array($setting['text'] ?? null) && in_array($index, $setting['text'], true);
            $positioned = $slot >= $before && $slot <= (int)($section['displayUntil'] ?? $before);
            if (($mapped || (!($shuffle & 49) && $positioned) || (!empty($section['ispage']) && $before === $slot)) && !empty($section['text'])) {
                $item['context'] .= stemStudioWorksheetHtml(forcefiltergraph($section['text']));
            }
        }
        try {
            if (!$setting) throw new InvalidArgumentException();
            $source = $info->getQuestionSetData($setting['questionsetid']);
            $item['title'] = mb_substr((string)$source['description'], 0, 254);
            $stmt->execute([$qid, $aid]);
            $override = decodeQuestionPartPoints($stmt->fetchColumn() ?: null);
            $item = stemWorksheetRenderItem($db, $source, $seed, $version, false, $points, $override) + $item;
        } catch (InvalidArgumentException | RuntimeException | TypeError $error) {
            if ($error instanceof PDOException) throw $error;
            // The unresolved slot remains in the editor and prevents export.
        }
        $items[] = $item;
    }
    $intro = stemStudioWorksheetHtml(forcefiltergraph((string)$info->getSetting('intro')));
    $directions = trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:div|p|li)>~i', "\n", $intro)), ENT_QUOTES, 'UTF-8'));
    return ['title' => $info->getSetting('name'), 'directions' => $directions, 'directionsHtml' => $intro, 'questions' => $items];
}
