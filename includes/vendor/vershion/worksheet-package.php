<?php

// Adapted from verSHion's Test Parrot package and document reader in src/formats.rs
// at 62265c89be5876162f9a3f2b6428035ca9e2375a. SPDX-License-Identifier: MIT
// Structured nodes and choice/part handling checked against 85cc2488.
require_once __DIR__ . '/../../stemstudioworksheet.php';

function vershionWorksheet(array $package): array {
    $isBank = ($package['format'] ?? '') === 'test-parrot/question-bank';
    if (!$isBank && ($package['format'] ?? '') !== 'test-parrot/package') {
        throw new InvalidArgumentException(_('Choose a verSHion package or question bank.'));
    }
    $exams = $isBank ? [] : ($package['exams'] ?? []);
    if (!is_array($exams) || !array_is_list($exams) || count($exams) > 1 || !empty($package['requiredFeatures'])) {
        throw new InvalidArgumentException(_('Choose a verSHion file with one exam or a question bank using standard features.'));
    }
    $entries = $isBank ? [['id' => 'bank', 'record' => $package]] : ($package['questionBanks'] ?? []);
    if (!is_array($entries) || !array_is_list($entries) || !$entries) {
        throw new InvalidArgumentException(_('The verSHion file has no question banks.'));
    }
    $questions = [];
    $figures = [];
    $name = '';
    foreach ($entries as $entry) {
        $bankId = stemStudioText($entry['id'] ?? '', 254, true);
        $record = $entry['record'] ?? [];
        $bank = $record['bank'] ?? [];
        if (!empty($record['requiredFeatures']) || isset($questions[$bankId]) ||
            !is_array($bank['questions'] ?? null) || !array_is_list($bank['questions'])) {
            throw new InvalidArgumentException(_('The verSHion file contains an unsupported or duplicate question bank.'));
        }
        if ($name === '') {
            $name = stemStudioText($bank['name'] ?? '', 254);
        }
        $ownVersion = ($record['generator']['name'] ?? '') === 'MyOpenSTEM' ? ($record['generator']['version'] ?? '') : '';
        $questions[$bankId] = [];
        if (!is_array($record['media'] ?? [])) throw new InvalidArgumentException(_('Invalid verSHion media list.'));
        foreach ($record['media'] ?? [] as $asset) {
            $id = $asset['id'] ?? '';
            if (is_string($id) && preg_match('/^sha256:([0-9a-f]{64})$/D', $id, $match)) {
                $figures[$match[1]] = $asset['data'] ?? $asset['bytes'] ?? $asset['base64'] ?? null;
            }
        }
        foreach ($bank['questions'] as $question) {
            if (!is_array($question)) throw new InvalidArgumentException(_('Invalid verSHion question.'));
            $id = stemStudioText($question['id'] ?? '', 254, true);
            if (isset($questions[$bankId][$id])) {
                throw new InvalidArgumentException(_('The verSHion file contains a duplicate question ID.'));
            }
            if (isset($question['stem']) && (!is_array($question['stem']) ||
                !is_array($question['stem']['content'] ?? []) || !array_is_list($question['stem']['content'] ?? []))) {
                throw new InvalidArgumentException(_('Invalid verSHion question document.'));
            }
            if ($ownVersion === '2' && !isset($question['title'])) {
                $question['title'] = '';
                // The exporter uses a heading for the title and paragraphs for directions and prompts.
                foreach ($question['stem']['content'] ?? [] as $index => $node) {
                    $text = $node['content'][0]['text'] ?? null;
                    if (($node['type'] ?? null) === 'heading' && is_string($text)) {
                        $question['title'] = $text;
                        array_splice($question['stem']['content'], $index, 1);
                        break;
                    }
                }
            }
            $questions[$bankId][$id] = [$question, $ownVersion === '3'];
        }
    }
    $exam = $exams[0] ?? null;
    $ordered = [];
    if ($exam !== null) {
        if (!is_array($exam['positions'] ?? null) || !array_is_list($exam['positions']) || !empty($exam['requiredFeatures'])) {
            throw new InvalidArgumentException(_('The verSHion exam has an unsupported question layout.'));
        }
        foreach ($exam['positions'] as $position) {
            if (is_array($position)) vershionWorksheetCheckContent($position);
            $ref = $position['question'] ?? [];
            $bank = stemStudioText($ref['bank'] ?? '', 254, true);
            $id = stemStudioText($ref['question'] ?? '', 254, true);
            if (!isset($questions[$bank][$id])) {
                throw new InvalidArgumentException(_('A question referenced by the verSHion exam is missing.'));
            }
            $ordered[] = [...$questions[$bank][$id], $position];
        }
    } else {
        foreach ($questions as $bank) {
            foreach ($bank as $entry) {
                $ordered[] = [...$entry, []];
            }
        }
    }
    if (!$ordered || count($ordered) > 150) {
        throw new InvalidArgumentException(_('Choose a verSHion file with 1 to 150 printable questions.'));
    }
    $name = stemStudioText($exam['name'] ?? $name, 254);
    $sheet = ['title' => $name === '' ? _('Imported worksheet') : $name,
        'directions' => stemStudioText($exam['directions'] ?? '', 10000), 'questions' => []];
    $sections = ['directions' => [], 'ending' => []];
    foreach ($ordered as [$question, $own, $position]) {
        vershionWorksheetCheckContent($question);
        $partPoints = [];
        $heading = $context = '';
        $sections['context'] = [];
        // The desktop reader ignores exam directions. Our package therefore
        // keeps them in a visible stem, with enough structure to restore them
        // as editable fields here without printing them twice.
        if ($own && is_array($question['stem']['content'] ?? null)) {
            $body = [];
            foreach ($question['stem']['content'] as $node) {
                $section = $node['worksheetSection'] ?? '';
                if ($section === 'heading' && ($node['type'] ?? '') === 'heading' && !$heading &&
                    is_array($node['content'] ?? null) && count($node['content']) === 1 && is_string($node['content'][0]['text'] ?? null)) {
                    $heading = stemStudioText(vershionWorksheetLiteral($node['content'][0]), 254);
                } elseif (!$partPoints && ($question['type'] ?? '') === 'short-answer' &&
                    is_array($node['worksheetPointSummary'] ?? null) && array_is_list($node['worksheetPointSummary']) &&
                    ($node['type'] ?? '') === 'paragraph' && count($node['content'] ?? []) === 1 &&
                    is_string($node['content'][0]['text'] ?? null)) {
                    // A diagram or table can keep all the parts together.
                    // Remove only the matching generated point label.
                    $labels = [];
                    foreach ($node['worksheetPointSummary'] as $i => $points) {
                        if (!is_numeric($points)) throw new InvalidArgumentException(_('Check the verSHion part points.'));
                        $labels[] = sprintf(_('Part %d'), $i + 1) . ' (' . $points . ($points == 1 ? ' point)' : ' points)');
                    }
                    if (implode(' · ', $labels) === $node['content'][0]['text']) $partPoints = $node['worksheetPointSummary'];
                    else $body[] = $node;
                } elseif (in_array($section, ['directions', 'context', 'ending'], true)) {
                    $html = vershionWorksheetDocument($node, $figures, $sheet['figures'], $unused,
                        own: true, pictures: $sections[$section]);
                    if ($section === 'context') $context .= $html;
                    else $sheet[$section . 'Html'] = ($sheet[$section . 'Html'] ?? '') . $html;
                } else {
                    $body[] = $node;
                }
            }
            $question['stem']['content'] = $body;
        }
        $wholeScoreParts = $own && ($question['type'] ?? '') === 'short-answer'
            ? ($question['worksheetWholeScoreParts'] ?? null) : null;
        // Keep an edited teacher note. Only the exact generated instruction
        // is redundant when we restore the one-score setting in Studio.
        $note = $question['suggestedAnswer']['content'][0] ?? null;
        if ($wholeScoreParts !== null && vershionWorksheetGeneratedText($note, 'worksheetManualGrading',
            'Manual grading required. Use the original scoring rule for one overall score.')) {
            array_shift($question['suggestedAnswer']['content']);
        }
        $render = vershionWorksheetQuestion($question, $figures, $sheet['figures'], $partPoints, $own);
        $sheet['questions'][] = [
            'id' => bin2hex(random_bytes(8)),
            'title' => stemStudioText($question['title'] ?? _('Imported question'), 254),
            'heading' => $heading, 'context' => $context, 'space' => $own ? ($position['space'] ?? 'lines') : 'lines',
            'html' => $render['html'], 'key' => $render['key'],
            'choiceSets' => $render['choiceSets'],
            'studentPictures' => $render['pictures'], 'contextPictures' => $sections['context'],
            ...($wholeScoreParts !== null ? ['wholeScoreParts' => $wholeScoreParts] : []),
            'points' => $position['points'] ?? $question['points'] ?? ($partPoints ? array_sum($partPoints) : 1),
            'parts' => $partPoints, 'lines' => $position['workLines'] ?? 2, 'pageBreak' => $position['pageBreak'] ?? false,
        ];
    }
    $sheet['directionsPictures'] = $sections['directions'];
    $sheet['endingPictures'] = $sections['ending'];
    return stemStudioValidateWorksheet($sheet);
}

// Check the selected question before extracting sections, looking up media
// or collecting public descriptions. Correct options are still visible.
function vershionWorksheetCheckContent(array $node, bool $answer = false): void {
    if (($node['hidden'] ?? false) === true || ($node['visible'] ?? true) === false) {
        throw new InvalidArgumentException(_('Remove hidden content from the verSHion document before opening this worksheet.'));
    }
    $type = $node['type'] ?? '';
    if ($answer && in_array($type, ['block-image', 'inline-image'], true)) {
        throw new InvalidArgumentException(_('A verSHion answer contains a picture. Replace it with a text answer in verSHion before opening this worksheet.'));
    }
    foreach ($node as $field => $child) {
        if (!is_array($child)) continue;
        if (!is_int($field) && !in_array($field, [
            'stem', 'content', 'choices', 'parts', 'prompts', 'wordBank', 'suggestedAnswer',
        ], true)) continue;
        vershionWorksheetCheckContent($child, $answer || $type === 'blank' || $field === 'suggestedAnswer');
    }
}

// A teacher can edit a tagged paragraph or add more text to it. Remove
// only the exact label that Studio will generate again from the controls.
function vershionWorksheetGeneratedText($block, string $tag, string $text, array $marks = []): bool {
    return ($block[$tag] ?? false) === true && ($block['type'] ?? '') === 'paragraph' &&
        is_array($block['content'] ?? null) && count($block['content']) === 1 &&
        ($block['content'][0]['type'] ?? '') === 'text' && ($block['content'][0]['text'] ?? '') === $text &&
        ($block['content'][0]['marks'] ?? []) === $marks;
}

function vershionWorksheetQuestion(array $question, array $media, ?array &$figures, array &$partPoints, bool $own = false): array {
    $blanks = [];
    $choiceSets = [];
    $pictures = [];
    // Rebuilding the choice control restores its print and keyboard prompts.
    if ($own && ($question['type'] ?? '') === 'multiple-choice' && is_array($question['stem']['content'] ?? null) &&
        array_is_list($question['stem']['content'])) {
        foreach ($question['stem']['content'] as $i => $block) {
            if (vershionWorksheetGeneratedText($block, 'worksheetChoiceHint', 'Circle one.', ['italic']) ||
                vershionWorksheetGeneratedText($block, 'worksheetChoiceHint', 'Circle all that apply.', ['italic'])) {
                array_splice($question['stem']['content'], $i, 1);
                break;
            }
        }
    }
    $html = vershionWorksheetDocument($question['stem'] ?? null, $media, $figures, $blanks, own: $own, pictures: $pictures);
    $key = '';
    $type = $question['type'] ?? (isset($question['parts']) ? 'multipart' :
        (isset($question['choices']) ? 'multiple-choice' : 'short-answer'));
    switch ($type) {
        case 'multipart':
            $parts = $question['parts'] ?? [];
            if (!is_array($parts) || !array_is_list($parts) || !$parts || count($parts) > 30) {
                throw new InvalidArgumentException(_('The verSHion question has an unsupported set of parts.'));
            }
            $showPoints = true;
            $unused = [];
            foreach ($parts as $index => $part) {
                if (!is_array($part) || isset($part['subparts']) || isset($part['parts']) || ($part['type'] ?? '') === 'multipart') {
                    throw new InvalidArgumentException(_('Open a verSHion worksheet with a single level of question parts.'));
                }
                $points = $part['points'] ?? null;
                if ($own && is_numeric($points) && vershionWorksheetGeneratedText($part['stem']['content'][0] ?? null,
                    'worksheetPartPoints', '(' . $points . ($points == 1 ? ' point)' : ' points)'))) {
                    array_shift($part['stem']['content']);
                }
                $render = vershionWorksheetQuestion($part, $media, $figures, $unused, $own);
                array_push($pictures, ...$render['pictures']);
                if ($render['choiceSets']) $choiceSets[$index] = $render['choiceSets'][0];
                $label = sprintf(_('Part %d'), $index + 1);
                $html .= '<strong>' . htmlspecialchars($label) . '</strong><br>' . $render['html'] . '<span class="afterquestion"></span>';
                $key .= ($key === '' ? '' : "\n") . $label . '. ' . $render['key'];
                $showPoints = $showPoints && isset($part['points']);
                $partPoints[] = $part['points'] ?? 1;
            }
            if (!$showPoints) {
                $partPoints = [];
            }
            $html = '<div class="question">' . $html . '</div>';
            break;
        case 'multiple-choice':
        case 'true-false':
            $choices = $question['choices'] ?? null;
            if (!is_array($choices) || !array_is_list($choices) || count($choices) < 2 || count($choices) > 26) {
                throw new InvalidArgumentException(_('The verSHion question has an unsupported choice list.'));
            }
            $options = [];
            $answers = [];
            $selected = '';
            foreach ($choices as $index => $choice) {
                $option = vershionWorksheetDocument($choice['content'] ?? null, $media, $figures, $unusedBlanks,
                    own: $own, pictures: $pictures);
                if (stemStudioPlain($option) === '' && !str_contains($option, '<img')) {
                    throw new InvalidArgumentException(_('The verSHion file has an empty choice.'));
                }
                $options[] = '<li>' . $option . '</li>';
                if (($choice['correct'] ?? false) === true) {
                    $letter = chr(65 + $index);
                    $selected .= $letter;
                    $answers[] = $letter . ': ' . vershionWorksheetPlain($option);
                }
            }
            $role = count($answers) > 1 || !empty($question['allowMultiple']) ? 'group' : 'radiogroup';
            // The package has explicit correctness flags. Preserve them even
            // if an option's literal text looks like an answer separator.
            if ($role === 'group' && $selected !== '') $choiceSets[0] = [$selected];
            $html .= '<div role="' . $role . '"><ol type="A">' . implode('', $options) . '</ol></div>';
            $key = implode("\n", $answers);
            break;
        case 'fill-in-the-blank':
            if (!$blanks) throw new InvalidArgumentException(_('The verSHion file has no printable blanks.'));
            $key = implode(' / ', $blanks);
            break;
        case 'short-answer':
            $key = vershionWorksheetKey(vershionWorksheetDocument($question['suggestedAnswer'] ?? null, $media, $figures, $unusedBlanks, own: $own));
            break;
        case 'matching':
            $matches = [];
            $options = [];
            if (!is_array($question['wordBank'] ?? null) || !is_array($question['prompts'] ?? null) ||
                !$question['prompts'] || !$question['wordBank'] || count($question['wordBank']) > 26) {
                throw new InvalidArgumentException(_('Check the verSHion matching lists.'));
            }
            foreach ($question['wordBank'] ?? [] as $option) {
                $id = stemStudioText($option['id'] ?? '', 254, true);
                if (isset($options[$id])) throw new InvalidArgumentException(_('Duplicate verSHion matching option.'));
                $options[$id] = vershionWorksheetMatchText($option['content'] ?? null, $media, $figures, $own);
            }
            $html .= '<div role="group"><div class="match"><ol>';
            foreach ($question['prompts'] ?? [] as $prompt) {
                $left = vershionWorksheetMatchText($prompt['content'] ?? null, $media, $figures, $own);
                $html .= '<li> __________ ' . $left . '</li>';
                $answer = stemStudioText($prompt['answer'] ?? '', 254);
                $match = array_search($answer, array_map('strval', array_keys($options)), true);
                if ($match === false) throw new InvalidArgumentException(_('A verSHion matching answer is missing.'));
                $matches[] = chr(97 + $match);
            }
            $html .= '</ol></div><div class="match"><ul class="matchans">';
            foreach (array_values($options) as $index => $option) {
                $html .= '<li><span class="matchletter">' . chr(97 + $index) . '.</span> ' . $option . '</li>';
            }
            $html .= '</ul></div></div>';
            $key = implode(' ', $matches);
            break;
        default:
            throw new InvalidArgumentException(_('This verSHion question type does not have a printable worksheet equivalent.'));
    }
    return ['html' => $html === '' ? '<p>__________</p>' : $html, 'key' => $key === '' ? _('Teacher review') : $key,
        'choiceSets' => $choiceSets, 'pictures' => $pictures];
}

function vershionWorksheetMatchText($doc, array $media, ?array &$figures, bool $own): string {
    // Keep the blank or letter on the same line as a simple entry.
    // Retain paragraph breaks when the entry has multiple blocks.
    if (($doc['type'] ?? '') === 'document' && is_array($doc['content'] ?? null) && count($doc['content']) === 1 &&
        ($doc['content'][0]['type'] ?? '') === 'paragraph') {
        $doc = $doc['content'][0];
        $doc['type'] = 'document';
    }
    return vershionWorksheetDocument($doc, $media, $figures, $unusedBlanks, own: $own);
}

function vershionWorksheetKey(string $html): string {
    if (str_contains($html, '<img')) {
        throw new InvalidArgumentException(_('A verSHion answer contains a picture. Replace it with a text answer in verSHion before opening this worksheet.'));
    }
    $lines = preg_replace('~<br>|</(?:p|h[1-6]|li|tr|pre)>~i', "\n", $html);
    return rtrim(html_entity_decode(strip_tags($lines), ENT_QUOTES | ENT_HTML5, 'UTF-8'), "\n");
}

function vershionWorksheetLiteral(array $node): string {
    $value = $node['text'];
    return ($node['worksheetEscaped'] ?? false) === true ? str_replace(['\\$', '\\*'], ['$', '*'], $value) : $value;
}

function vershionWorksheetDocument($node, array $media, ?array &$figures, ?array &$blanks, bool $code = false, bool $own = false,
    ?array &$pictures = null): string {
    if ($node === null) {
        return '';
    }
    if (!is_array($node)) {
        throw new InvalidArgumentException(_('The verSHion question text is invalid.'));
    }
    $type = $node['type'] ?? '';
    if ($type === 'text') {
        $raw = $node['text'] ?? '';
        $marks = $node['marks'] ?? [];
        if (!is_string($raw) || mb_strlen($raw) > 60000 || !is_array($marks) || count($marks) > 24) {
            throw new InvalidArgumentException(_('The verSHion question text is invalid.'));
        }
        $tags = [];
        if (!$code) foreach ($marks as $mark) {
            $tag = match (is_string($mark) ? $mark : ($mark['type'] ?? '')) {
                'bold', 'strong' => 'strong', 'italic', 'em', 'emphasis' => 'em', 'subscript', 'sub' => 'sub',
                'superscript', 'sup' => 'sup', 'strike', 'strikethrough', 's' => 's', 'underline' => 'u',
                'inline-code', 'inlineCode', 'inline_code', 'code' => 'code', default => '',
            };
            if ($tag !== '') $tags[] = $tag;
        }
        // Whitespace between runs and the indentation of each line of code
        // are significant. Dollar signs inside code are always literal.
        if (!$code && !in_array('code', $tags, true)) {
            $raw = $own ? vershionWorksheetLiteral($node) : vershionWorksheetLegacyMath($raw);
        }
        $text = htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($tags as $tag) $text = "<$tag>$text</$tag>";
        return $text;
    }
    if ($type === 'inline-math' || $type === 'display-math') {
        $tex = htmlspecialchars(stemStudioText($node['source'] ?? '', 10000, true), ENT_QUOTES);
        return $type === 'display-math' ? '\\[' . $tex . '\\]' : '\\(' . $tex . '\\)';
    }
    if ($type === 'hard-break') {
        return $code ? "\n" : '<br>';
    }
    if (in_array($type, ['rule', 'horizontal-rule', 'divider'], true)) {
        return '<hr>';
    }
    if ($type === 'block-image' || $type === 'inline-image') {
        $asset = $node['asset'] ?? '';
        if (is_string($asset) && preg_match('/^sha256:([a-f0-9]{64})$/D', $asset, $match) && isset($media[$match[1]])) {
            $id = $match[1];
            $figures[$id] ??= stemStudioWorksheetFigure($id, $media[$id]);
            $kind = $node['worksheetKind'] ?? '';
            $class = is_string($kind) && preg_match('/^worksheet-(?:grid|plane|wave|heating|punnett)$/D', $kind)
                ? ' class="' . $kind . '"' : '';
            // Keep each visible occurrence separate, including two choices
            // that share pixels. Generic alt and captions may contain answers.
            $picture = ['asset' => $id];
            if ($own && $type === 'block-image' && isset($node['worksheetStudentAlt'])) {
                if ($pictures === null && !$class) {
                    throw new InvalidArgumentException(_('Move the described picture to a question prompt or choice before opening this worksheet.'));
                }
                $picture['alt'] = $node['worksheetStudentAlt'];
            }
            if ($own && isset($node['worksheetAnswerSpaces'])) {
                if ($class || !isset($picture['alt']) || $pictures === null) {
                    throw new InvalidArgumentException(_('Keep numbered answer spaces on a described worksheet picture in a prompt or choice.'));
                }
                $picture['answerSpaces'] = $node['worksheetAnswerSpaces'];
            }
            if ($own && $pictures !== null) $pictures[] = $picture;
            return '<img src="#stem-worksheet-figure-' . $id . '"' . $class . ' alt="">';
        }
        throw new InvalidArgumentException(_('A figure is missing from the verSHion file. Export it with its images embedded.'));
    }
    if (!is_array($node['content'] ?? []) || !array_is_list($node['content'] ?? [])) {
        throw new InvalidArgumentException(_('Invalid verSHion document contents.'));
    }
    if ($own && $type === 'panel' && in_array($node['worksheetList'] ?? '', ['a', 'A', 'i', 'I'], true)) {
        $items = [];
        foreach ($node['content'] ?? [] as $paragraph) {
            $prefix = $paragraph['content'][0] ?? null;
            if (($paragraph['type'] ?? '') !== 'paragraph' || ($prefix['type'] ?? '') !== 'text' ||
                ($prefix['worksheetLabel'] ?? false) !== true || !is_string($prefix['text'] ?? null) ||
                !preg_match('/^[A-Za-z]+\. $/D', $prefix['text'])) {
                $items = [];
                break;
            }
            array_shift($paragraph['content']);
            $items[] = ['type' => 'list-item', 'content' => $paragraph['content']];
        }
        if ($items) {
            $type = 'ordered-list';
            $node['listType'] = $node['worksheetList'];
            $node['content'] = $items;
        }
    }
    $html = '';
    foreach ($node['content'] ?? [] as $child) {
        $html .= vershionWorksheetDocument($child, $media, $figures, $blanks, $code || $type === 'code-block', $own, $pictures);
    }
    if ($type === 'blank') {
        $blanks[] = vershionWorksheetKey($html);
        return ' __________ ';
    }
    $attributes = '';
    if ($type === 'ordered-list') {
        $kind = $node['listType'] ?? '';
        if (in_array($kind, ['1', 'a', 'A', 'i', 'I'], true)) $attributes .= ' type="' . $kind . '"';
        if (is_int($node['start'] ?? null)) $attributes .= ' start="' . $node['start'] . '"';
    }
    if (in_array($type, ['table-cell', 'table-header'], true)) {
        foreach (['colspan', 'rowspan'] as $key) {
            if (is_int($node[$key] ?? null) && $node[$key] > 1) $attributes .= ' ' . $key . '="' . $node[$key] . '"';
        }
    }
    $tag = match ($type) {
        'document', 'link', 'panel', 'side-by-side', 'side-by-side-panel' => '',
        'paragraph' => 'p', 'heading' => 'h' . min(6, max(1, (int)($node['level'] ?? 3))),
        'blockquote' => 'blockquote', 'code-block' => 'pre',
        'bullet-list', 'task-list' => 'ul', 'ordered-list' => 'ol', 'list-item', 'task-item' => 'li',
        'table' => 'table', 'table-row' => 'tr', 'table-cell' => !empty($node['header']) ? 'th' : 'td', 'table-header' => 'th',
        default => throw new InvalidArgumentException(_('This verSHion document contains a block that cannot be printed.')),
    };
    return $tag === '' ? $html : "<$tag$attributes>$html</$tag>";
}

function vershionWorksheetLegacyMath(string $text): string {
    // Older worksheet packages put TeX in ordinary text nodes with dollar fences.
    // A closing dollar followed by a letter or digit is not a math delimiter.
    $fences = <<<'REGEX'
~(?<![\\$])\$\$(?!\$)([^$\r\n]+)\$\$(?!\$)|(?<![\\$])\$(?![\s$])((?:\\.|[^\\$\r\n])+?)(?<!\s)\$(?![\p{L}\p{N}_$])~u
REGEX;
    return preg_replace_callback($fences, static fn($match) =>
        isset($match[2]) ? '\\(' . $match[2] . '\\)' : '\\[' . $match[1] . '\\]', $text);
}

function vershionWorksheetPlain(string $html): string {
    // Match the native worksheet key. The choice letter and caption identify
    // the answer independently of the picture's student description.
    return stemStudioPlain(preg_replace('/<img\b[^>]*>/i', ' [Figure] ', $html));
}
