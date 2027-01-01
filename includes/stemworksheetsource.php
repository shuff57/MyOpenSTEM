<?php

// Source snapshots are teacher documents. They never read a student's attempt.
// Use the same native seed to render both the prompt and the teacher's answer.
// Select-all supplies literal option text, even when the text starts with
// "A: ". Resolve the printed index before flattening the answer. Include image
// sources in the comparison, since some options have no text at all.
function stemWorksheetChoiceKey(DOMXPath $xp, int $index, string $answer, bool $custom,
    array $params = [], ?array &$sets = null): ?string {
    $id = 1000 + $index;
    $selector = $index === 0 ? '@id="qnwrap0" or @id="qnwrap1000"' : '@id="qnwrap' . $id . '"';
    $groups = $xp->query('//*[' . $selector . '][@role="group" or @role="radiogroup"][.//img or .//input[@type="checkbox"]]');
    if (!$groups->length) return null;
    $group = $groups->item(0);
    // Matching already supplies letters for the printed order. Its labels
    // are not checkbox choices, even if the word bank contains pictures.
    if ($xp->query('.//select | .//*[contains(concat(" ",normalize-space(@class)," ")," matchans ")]', $group)->length) return null;
    $options = $xp->query('./ol/li/label | ./ul/li/label | ./div[@class="choice"]/label | ' .
        './span[@class="inline-choice"]/label | ./div[@class="match"]/*[self::ol or self::ul]/li/label', $group);
    if ($groups->length !== 1 || $options->length < 2 || $options->length > 26) {
        return preg_match('~<img\b~i', $answer) ? _('Teacher review') : null;
    }
    $signature = static function (string $html): ?array {
        $clean = stemStudioWorksheetHtml($html, origin: 'file');
        if (str_contains($clean, 'worksheet-unsupported') || str_contains($clean, 'worksheet-missing-figure')) return null;
        $doc = stemWorksheetDom($clean);
        $images = [];
        foreach ($doc->getElementsByTagName('img') as $img) $images[] = $img->getAttribute('src');
        return [$images, stemStudioPlain($clean)];
    };
    $labels = [];
    foreach ($options as $label) $labels[] = $signature($label->ownerDocument->saveHTML($label));
    $multiple = $group->getAttribute('role') === 'group';
    // Native print data includes the actual selected indices and the shuffled
    // order. The displayed HTML alone cannot distinguish an option called
    // "<em>or</em>" from the separator between two acceptable sets.
    $native = $params[(int)substr($group->getAttribute('id'), 6)] ?? [];
    if ($multiple && !$custom && ($native['qtype'] ?? '') === 'multans') {
        $order = $native['livepoll_randkeys'] ?? [];
        $selected = $native['livepoll_ans'] ?? '';
        if (!is_array($order) || count($order) !== count($labels) || !is_scalar($selected) || trim($answer) === '') {
            return _('Teacher review');
        }
        $order = array_map('strval', $order);
        $keys = $choices = [];
        foreach (explode(' or ', (string)$selected) as $set) {
            if ($keys) $keys[] = '— ' . _('or') . ' —';
            $letters = '';
            foreach (explode(',', $set) as $original) {
                $position = array_search(trim($original), $order, true);
                if ($position === false || empty($labels[$position]) || $labels[$position] === [[], '']) return _('Teacher review');
                $letter = chr(65 + $position);
                if (str_contains($letters, $letter)) return _('Teacher review');
                $letters .= $letter;
                [$images, $text] = $labels[$position];
                $keys[] = rtrim($letter . ': ' . ($images ? '[Figure] ' : '') . $text);
            }
            $choices[] = $letters;
        }
        $sets = $choices;
        return implode("\n", $keys);
    }
    $rows = $multiple ? preg_split('~<br\s*/?>~i', preg_replace('~^\s*<br\s*/?>~i', '', $answer)) : [$answer];
    $keys = [];
    foreach ($rows as $position => $row) {
        // The native select-all renderer separates acceptable sets with
        // an emphasized, localized "or". This is not another chosen option,
        // even when the word itself also appears among the choices.
        if ($multiple && $position > 0 && $position < count($rows) - 1 && trim($row) === '<em>' . _('or') . '</em>') {
            $keys[] = '— ' . _('or') . ' —';
            continue;
        }
        $key = $signature($row);
        $matches = $key === null ? [] : array_keys($labels, $key, true);
        // The engine prefixes a single-choice key with its printed letter.
        // A different option may itself begin with that same literal text.
        if ((!$multiple || $custom) && preg_match('/^([A-Z]):\s*(.*)$/s', $row, $letter)) {
            $short = $signature($letter[2]);
            $option = ord($letter[1]) - 65;
            $prefixed = $short !== null && ($labels[$option] ?? null) === $short ? [$option] : [];
            // An author's $showanswer can be an option itself instead of
            // the engine's prefixed representation of a different option.
            if ($custom && $matches && $prefixed && $matches !== $prefixed) return _('Teacher review');
            if (!$custom || !$matches) {
                $matches = $prefixed;
                $key = $short;
            }
        }
        if (count($matches) !== 1 || $key === [[], '']) return _('Teacher review');
        $keys[] = rtrim(chr(65 + $matches[0]) . ': ' . ($key[0] ? '[Figure] ' : '') . $key[1]);
    }
    return rtrim(implode("\n", $keys));
}

// Remove a complete illustration before parsing any adjacent text. HTML
// parsing the two together can treat a comparison like x<y as the start of
// a tag and turn the drawing's labels into an apparent answer.
function stemWorksheetWithoutKeyDrawings(string $text): string {
    if (!preg_match('~<svg\b~i', $text)) return $text;
    // Ignore complete illustrations, including nested viewports. A key
    // can contain ordinary HTML attributes and entities such as &deg;.
    // Nothing we drop here will be interpreted or drawn.
    $text = preg_replace('~<!--.*?-->~s', '', $text) ?? '';
    preg_match_all('~</?svg(?=[\s/>])(?:[^<>"\']++|"[^"]*"|\'[^\']*\')*>~i', $text, $tags, PREG_OFFSET_CAPTURE);
    $depth = $end = 0;
    $written = '';
    foreach ($tags[0] as [$tag, $at]) {
        if (!$depth) {
            $written .= substr($text, $end, $at - $end);
        }
        if ($tag[1] === '/') $depth--;
        elseif (!str_ends_with($tag, '/>')) $depth++;
        if ($depth < 0) return '';
        if ($depth) continue;
        $end = $at + strlen($tag);
    }
    $written .= substr($text, $end);
    return $depth || preg_match('~</?svg\b~i', $written) ? '' : $written;
}

function stemWorksheetAnswer(array $answers, string $control, string $prompt = '', string $otherCode = '',
    array $params = [], ?array &$choiceSets = null, bool $wholeScore = false): string {
    if (str_contains($control, '$grid = "-10,10,-10,10,1,1,440,440"') &&
        preg_match('/^\$answers = (\[.*\])$/m', $control, $match)) {
        $objects = json_decode($match[1], true);
        if (is_array($objects) && !array_filter($objects, fn($value) => !is_string($value))) {
            return implode('; ', $objects);
        }
    }
    $parts = [];
    // A scalar showanswer describes all responses. Its index zero does
    // not identify the first choice group or any individual part.
    $combined = $wholeScore && count($answers) === 1;
    $choices = !$combined && str_contains($prompt, 'qnwrap') && (str_contains($prompt, '<img') || str_contains($prompt, 'checkbox'))
        ? new DOMXPath(stemWorksheetDom($prompt)) : null;
    // Included Common Control can set an override too. Treat ambiguous keys
    // conservatively without fetching or evaluating another copy of its code.
    // Match the name only. A line continuation can precede the opening '('.
    $custom = $choices && preg_match('/\$showanswer\b|\b(?:include|import)codefrom\b/i', $control . "\n" . $otherCode);
    foreach (array_values($answers) as $i => $answer) {
        $prefix = $combined ? '' : sprintf(_('Part %d'), $i + 1) . '. ';
        if (is_array($answer)) $answer = implode(' / ', array_filter($answer, 'is_scalar'));
        $text = is_scalar($answer) ? (string)$answer : '';
        $sets = null;
        $choiceKey = $choices ? stemWorksheetChoiceKey($choices, $i, $text, $custom, $params, $sets) : null;
        if ($sets) $choiceSets[$i] = $sets;
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $text);
        $text = stemWorksheetWithoutKeyDrawings($text);
        if ($choiceKey !== null || preg_match('~<img\b~i', $text)) {
            $parts[] = $prefix . ($choiceKey ?? _('Teacher review'));
            continue;
        }
        $text = preg_replace('~<br\s*/?>|</(?:p|li|tr)>~i', "\n", $text);
        // Preserve literal comparisons including x<y and z>1. A tag must
        // have a delimiter, an assigned attribute or a known HTML flag.
        $flags = 'hidden|nowrap|open|reversed|checked|selected|disabled|readonly|multiple|required|autofocus';
        $text = preg_replace('~<(?![!?/]|[a-z][\w:.-]*(?:\s*/?>|\s+(?:[\w:.-]+\s*=|(?:' . $flags . ')\b)))~i', '&lt;', $text) ?? '';
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));
        $parts[] = $prefix . ($text !== '' ? $text : _('Teacher review'));
    }
    return implode("\n", $parts);
}

function stemWorksheetRenderItem(PDO $db, array $source, int $seed, int $version, bool $draft,
    float $points, ?array $override = null, bool $fixedSeed = false, bool $collectDrawing = false, bool $collectPlots = false): array {
    // Studio's paired values cycle in the order entered, even for A. This copy
    // of Common Control is never written back to the assignment or its bank.
    $control = $source['control'];
    if (!$fixedSeed && preg_match('/^\$inputs = \[[^\n]+\]\R\$keys = \[[^\n]+\]\R\$pick = rand\(0,(\d+)\)\r?$/m', $control, $m)) {
        $source['control'] = preg_replace_callback('/^\$pick = rand\(0,\d+\)\r?$/m',
            fn() => '$pick = ' . ($version % (1 + (int)$m[1])), $control);
    }
    $type = $source[$draft ? 'type' : 'qtype'];
    // A paper export represents the chosen question for every teacher. Never
    // substitute an alternate question based on the current viewer's settings.
    if (!$draft) $source['a11yalttype'] = 0;
    $graph = $_SESSION['graphdisp'] ?? null;
    $math = $_SESSION['mathdisp'] ?? null;
    $prefs = $_SESSION['userprefs'] ?? null;
    try {
        $_SESSION['graphdisp'] = 1;
        $_SESSION['mathdisp'] = 9;
        $_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1, 'mathdisp' => 9] + ($prefs ?? []);
        $render = stemStudioRender($db, $source, $seed, $draft, false, omitInputPreviews: true);
        if (!empty($render['errors'])) throw new InvalidArgumentException(_('Preview this question first.'));
        $raw = $render['html'];
        $scripts = $render['jsparams']['scripts'] ?? [];
        // Recognize only the exact native pie renderer. It normally relies on
        // a third-party script. Never run it or copy it into a worksheet.
        $pie = $scripts && str_contains($control, '$stemchart = piechart(') && function_exists('piechart') &&
            preg_match('~<script[^>]*>(.*?)</script>~s', piechart([], [], 340, 210), $match) &&
            $scripts === [['code', trim($match[1])]];
        $_SESSION['graphdisp'] = 0;
        require_once __DIR__ . '/../filter/graph/sscrtotext.php';
        $key = stemStudioRender($db, $source, $seed, $draft);
    } finally {
        if ($graph === null) unset($_SESSION['graphdisp']);
        else $_SESSION['graphdisp'] = $graph;
        if ($math === null) unset($_SESSION['mathdisp']);
        else $_SESSION['mathdisp'] = $math;
        if ($prefs === null) unset($_SESSION['userprefs']);
        else $_SESSION['userprefs'] = $prefs;
    }
    // In the native print renderer submitall reflects the evaluated whole
    // method (including scoremethod['whole']) or a multi-input conditional.
    // Conditionals have just one weight, even with several answer boxes.
    $params = $render['jsparams'];
    $wholeScoreParts = 0;
    if (!empty($params['submitall'])) {
        $wholeScoreParts = $type === 'conditional'
            ? count(array_filter($params, fn($param) => isset($param['qtype'])))
            : count($render['weights']);
    }
    $weights = $wholeScoreParts ? [] : resolveQuestionPartWeights($render['weights'] ?? [], $override);
    $sum = array_sum($weights);
    $parts = $sum > 0 && count($weights) > 1
        ? array_map(fn($weight) => round($points * $weight / $sum, 4), $weights) : [];
    // Only Studio's unannotated, fixed-range plot gets the large paper grid.
    // Custom bounds, background curves and other diagrams must stay intact.
    $plane = $type === 'draw' && str_contains($control, '$grid = "-10,10,-10,10,1,1,440,440"')
        && str_contains($control, '$snaptogrid = "1:1"')
        && preg_match('~\bscript=[\'"]setBorder\(5\);\s*initPicture\(-10,10,-10,10\);axes\(1,1,1,1,1\);[\'"]~', $raw);
    $plot = $collectPlots ? [] : null;
    $html = stemStudioWorksheetHtml($raw, str_contains($control, '$gridchoices ='), $plane, 'native',
        $pie ? $control : null, blankPlot: $plot);
    // Keep the current hold until the editor has made a real PNG. A
    // drawing may replace only its own warning, never a second omission.
    $drawing = null;
    if ($collectDrawing && !$scripts && $type !== 'draw' && str_contains($html, 'worksheet-unsupported') &&
        stripos($raw, '<svg') !== false && stripos($raw, 'studio-chart') === false && !str_contains($raw, '#stem-worksheet-figure-')) {
        $drawing = [];
        $candidate = stemStudioWorksheetHtml($raw, str_contains($control, '$gridchoices ='), $plane, 'native', staticDrawing: $drawing);
        if ($drawing && substr_count($candidate, $drawing['token']) === 1 && substr_count($candidate, '<img ') === 1) {
            $held = $html;
            $html = $candidate;
        } else {
            $drawing = null;
        }
    }
    $issue = '';
    if (($scripts && (!$pie || !str_contains($html, 'worksheet-pie'))) || str_contains($html, 'worksheet-unsupported') ||
        in_array($type, ['file', 'fileupload', 'video', 'audio'], true) ||
        preg_match('/\b(?:plantcellsetup|figureviewssetup|figuretargetsetup|figuregridsetup|figuretrianglesetup|loadlibrary\(["\'](?:figuregrid|figuretriangle|figuretarget|figureviews|plantcell)["\'])/i', $control) ||
        (str_contains($raw, 'studio-chart') && !preg_match('~<(?:img|table)\b~i', $html))) {
        $issue = 'interactive';
    }
    if (str_contains($html, 'worksheet-missing-figure')) $issue = 'figure';
    if (trim(str_replace('_', '', stemStudioPlain($html))) === '' && !str_contains($html, '<img')) $issue = 'preview';
    $choiceSets = [];
    $answer = $issue || !empty($key['errors']) ? '' : stemWorksheetAnswer((array)($key['jsparams']['ans'] ?? []),
        $control, $raw, ($source['qcontrol'] ?? '') . "\n" . ($source['answer'] ?? ''), $key['jsparams'] ?? [], $choiceSets, $wholeScoreParts > 1);
    $item = ['html' => $html, 'parts' => $parts, 'points' => $points, 'issue' => $issue, 'key' => $answer,
        ...($wholeScoreParts > 1 ? ['wholeScoreParts' => $wholeScoreParts] : []),
        ...($choiceSets ? ['choiceSets' => $choiceSets] : []),
        'lines' => match ($type) {
            'essay' => 6, 'choices', 'multans', 'matching', 'draw', 'string' => 0,
            'multipart', 'conditional' => 0,
            default => min(6, max(3, 1 + (int)ceil($points))),
        }];
    if ($plot && !$issue) {
        // An existing picture may be unrelated. Keep the manual check
        // even if the drawing pass can recover that picture for print.
        $item['pendingBlankPlot'] = $drawing || $scripts || $plane || str_contains($html, '<img')
            ? ['review' => true] : $plot;
    }
    if (!$drawing) return $item;

    // Use the real content validator before offering the replacement.
    // Otherwise one oversized prompt or key can reject every version.
    if (!$issue && $answer !== '') {
        try {
            $checked = stemWorksheetContent($item);
            if (!$checked['issue'] && substr_count($checked['html'], $drawing['token']) === 1) {
                $item['pendingDrawing'] = $drawing + ['html' => $html, 'key' => $answer];
                if ($choiceSets) $item['pendingDrawing']['choiceSets'] = $choiceSets;
            }
        } catch (InvalidArgumentException $e) {
            // Keep this version's original warning.
        }
    }
    unset($item['choiceSets']);
    return array_replace($item, ['html' => $held, 'issue' => 'interactive', 'key' => '']);
}

function stemWorksheetItem(int $slot, string $title, float $points, int $qid, int $seed): array {
    return ['id' => bin2hex(random_bytes(8)), 'qid' => $qid, 'seed' => $seed, 'slot' => $slot,
        'title' => $title, 'points' => $points, 'parts' => [], 'heading' => '', 'lines' => 2,
        'html' => '', 'context' => '', 'key' => '', 'include' => true, 'space' => 'lines',
        'issue' => 'preview', 'pageBreak' => false];
}

function stemWorksheetDraft(PDO $db, array $draft, bool $canGradeAxes, int $version, string $name,
    bool $collectDrawings = false, bool $collectPlots = false): array {
    $items = [];
    foreach (stemStudioDraftItems($draft) as $slot => $entry) {
        $seed = 311 + $slot + 1009 * $version;
        $title = is_string($entry['title'] ?? null) ? mb_substr($entry['title'], 0, 254) : '';
        $points = filter_var($entry['points'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9998]]);
        $item = stemWorksheetItem($slot, $title, $points ?: 1, 0, $seed);
        try {
            $source = stemStudioCompileQuestion($entry, $canGradeAxes);
            $item = stemWorksheetRenderItem($db, $source, $seed, $version, true, $source['points'],
                collectDrawing: $collectDrawings && !isset($entry['diagram']),
                collectPlots: $collectPlots && !isset($entry['diagram'])) + $item;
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

// Resolve the same introduction references as AssessInfo::processIntro, with
// a course check on each lookup and a bound on nested references.
function stemWorksheetLinkedText(PDO $db, int $cid, string $text): string {
    for ($pass = 0; $pass < 8; $pass++) {
        if (!preg_match('/ImportFrom:\s*([a-z]+)(\d+)/i', $text, $match)) return $text;
        $type = strtolower($match[1]);
        $sql = match ($type) {
            'link' => 'SELECT text FROM imas_linkedtext WHERE id=? AND courseid=?',
            'assessment' => 'SELECT intro FROM imas_assessments WHERE id=? AND courseid=?',
            default => null,
        };
        if (!$sql) break;
        $stmt = $db->prepare($sql);
        $stmt->execute([(int)$match[2], $cid]);
        $replacement = $stmt->fetchColumn();
        if (!is_string($replacement)) break;
        if ($type === 'assessment') {
            $intro = json_decode($replacement, true);
            if (is_array($intro) && is_string($intro[0] ?? null)) $replacement = $intro[0];
        }
        if (strlen($text) + strlen($replacement) > 240000) break;
        $text = substr_replace($text, $replacement, strpos($text, $match[0]), strlen($match[0]));
    }
    throw new InvalidArgumentException(_('Cannot load linked directions. Check that they are available in this course.'));
}

// Read settings, fixed seeds, part weights and question code once. All paper
// versions use these cached inputs even if the online assignment is edited.
function stemWorksheetAssessment(PDO $db, int $cid, int $aid): AssessInfo {
    require_once __DIR__ . '/../assess2/AssessInfo.php';
    $info = new AssessInfo($db, $aid, $cid, false);
    $info->loadQuestionSettings('all', true, false);
    $info->overrideSetting('intro', stemWorksheetLinkedText($db, $cid, (string)$info->getSetting('intro')));
    $sections = $info->getSetting('interquestion_text') ?: [];
    foreach ($sections as &$section) {
        if (!empty($section['text'])) $section['text'] = stemWorksheetLinkedText($db, $cid, $section['text']);
    }
    unset($section);
    $info->overrideSetting('interquestion_text', $sections);
    return $info;
}

function stemWorksheetSeeds(array $seeds, array $fixed, bool $same, int $version): array {
    // Fixed seed lists are intentional limits. Cycle them in their given
    // order. A single allowed seed or an invariant prompt can repeat.
    if ($same) {
        $common = null;
        foreach ($fixed as $pool) {
            if (!$pool) continue;
            $common = $common === null ? $pool : array_values(array_intersect($common, $pool));
        }
        if ($common === []) {
            throw new InvalidArgumentException(_('These questions require the same seed but their fixed seed lists do not overlap.'));
        }
        $seed = $common ? $common[$version % count($common)] : $seeds[0] + $version * 1009;
        return array_fill(0, count($seeds), (int)$seed);
    }
    foreach ($fixed as $slot => $pool) {
        if ($pool) $seeds[$slot] = $pool[$version % count($pool)];
    }
    return $seeds;
}

function stemStudioWorksheetSeed(PDO $db, int $cid, int $aid, ?int $version = null, ?AssessInfo $snapshot = null,
    bool $collectDrawings = false, bool $collectPlots = false): array {
    $version ??= 0;
    $info = $snapshot ?? stemWorksheetAssessment($db, $cid, $aid);
    // Use AssessInfo's fixed-seed mode on this local instance only. It handles
    // pools, replacement, page groups and ordering with no global RNG changes.
    $shuffle = (int)$info->getSetting('shuffle');
    $info->overrideSetting('shuffle', $shuffle | 4);
    [$ids, $seeds] = $info->assignQuestionsAndSeeds(false, $version * 1009);
    if (!$ids) throw new InvalidArgumentException(_('Add questions to the assignment or use the current draft.'));
    if (count($ids) > 150) throw new InvalidArgumentException(_('Choose an assignment with at most 150 questions.'));
    $fixed = array_map(fn($qid) => $info->getQuestionSetting($qid, 'fixedseeds') ?: [], $ids);
    $seeds = stemWorksheetSeeds($seeds, $fixed, (bool)($shuffle & 2), $version);
    $between = $info->extractSettings(['interquestion_text'])['interquestion_text'] ?? [];
    $items = [];
    $ending = '';
    foreach ($between as $index => $section) {
        if (empty($section['atend']) && (int)($section['displayBefore'] ?? -1) < count($ids)) continue;
        if (!empty($section['pagetitle'])) $ending .= '<h3>' . htmlspecialchars($section['pagetitle']) . '</h3>';
        if (!empty($section['text'])) $ending .= stemStudioWorksheetHtml($section['text'], origin: 'directions');
        unset($between[$index]);
    }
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
                $item['context'] .= stemStudioWorksheetHtml($section['text'], origin: 'directions');
            }
        }
        try {
            if (!$setting) throw new InvalidArgumentException();
            $source = $info->getQuestionSetData($setting['questionsetid']);
            if (!$source) throw new InvalidArgumentException();
            $item['title'] = mb_substr((string)$source['description'], 0, 254);
            $override = $info->getQuestionSetting($qid, 'partpoints') ?: null;
            $fixedSeed = !empty($fixed[$slot]) || (($shuffle & 2) && array_filter($fixed));
            $item = stemWorksheetRenderItem($db, $source, $seed, $version, false, $points, $override, $fixedSeed, $collectDrawings, $collectPlots) + $item;
        } catch (InvalidArgumentException | RuntimeException | TypeError $error) {
            if ($error instanceof PDOException) throw $error;
            // The unresolved slot remains in the editor and prevents export.
        }
        $items[] = $item;
    }
    $intro = stemStudioWorksheetHtml((string)$info->getSetting('intro'), origin: 'directions');
    $directions = trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:div|p|li)>~i', "\n", $intro)), ENT_QUOTES, 'UTF-8'));
    return ['title' => $info->getSetting('name'), 'directions' => $directions, 'directionsHtml' => $intro,
        'endingHtml' => $ending, 'questions' => $items];
}
