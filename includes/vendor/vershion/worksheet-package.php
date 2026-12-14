<?php

// Adapted from verSHion's Test Parrot package and document reader in src/formats.rs
// at 62265c89be5876162f9a3f2b6428035ca9e2375a. SPDX-License-Identifier: MIT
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
        $titleInHeading = ($record['generator']['name'] ?? '') === 'MyOpenSTEM' &&
            ($record['generator']['version'] ?? '') === '2';
        $questions[$bankId] = [];
        foreach ($record['media'] ?? [] as $asset) {
            $id = $asset['id'] ?? '';
            if (is_string($id) && preg_match('/^sha256:([0-9a-f]{64})$/D', $id, $match)) {
                $figures[$match[1]] = $asset['data'] ?? $asset['bytes'] ?? $asset['base64'] ?? null;
            }
        }
        foreach ($bank['questions'] as $question) {
            $id = stemStudioText($question['id'] ?? '', 254, true);
            if (isset($questions[$bankId][$id])) {
                throw new InvalidArgumentException(_('The verSHion file contains a duplicate question ID.'));
            }
            if ($titleInHeading && !isset($question['title'])) {
                $question['title'] = '';
                // The exporter uses a heading for the title and paragraphs for directions and prompts.
                foreach ($question['stem']['content'] ?? [] as $index => $node) {
                    $text = $node['content'][0]['text'] ?? null;
                    if (($node['type'] ?? null) === 'heading' && is_string($text)) {
                        $question['title'] = $text;
                        unset($question['stem']['content'][$index]);
                        break;
                    }
                }
            }
            $questions[$bankId][$id] = $question;
        }
    }
    $exam = $exams[0] ?? null;
    $ordered = [];
    if ($exam !== null) {
        if (!is_array($exam['positions'] ?? null) || !array_is_list($exam['positions']) || !empty($exam['requiredFeatures'])) {
            throw new InvalidArgumentException(_('The verSHion exam has an unsupported question layout.'));
        }
        foreach ($exam['positions'] as $position) {
            $ref = $position['question'] ?? [];
            $bank = stemStudioText($ref['bank'] ?? '', 254, true);
            $id = stemStudioText($ref['question'] ?? '', 254, true);
            if (!isset($questions[$bank][$id])) {
                throw new InvalidArgumentException(_('A question referenced by the verSHion exam is missing.'));
            }
            $ordered[] = [$questions[$bank][$id], $position];
        }
    } else {
        foreach ($questions as $bank) {
            foreach ($bank as $question) {
                $ordered[] = [$question, []];
            }
        }
    }
    if (!$ordered || count($ordered) > 150) {
        throw new InvalidArgumentException(_('Choose a verSHion file with 1 to 150 printable questions.'));
    }
    $name = stemStudioText($exam['name'] ?? $name, 254);
    $sheet = ['title' => $name === '' ? _('Imported worksheet') : $name,
        'directions' => stemStudioText($exam['directions'] ?? '', 5000), 'questions' => []];
    foreach ($ordered as [$question, $position]) {
        $partPoints = [];
        $render = vershionWorksheetQuestion($question, $figures, $sheet['figures'], $partPoints);
        $sheet['questions'][] = [
            'id' => bin2hex(random_bytes(8)),
            'title' => stemStudioText($question['title'] ?? _('Imported question'), 254),
            'html' => $render['html'], 'key' => $render['key'],
            'points' => $position['points'] ?? $question['points'] ?? ($partPoints ? array_sum($partPoints) : 1),
            'parts' => $partPoints, 'lines' => $position['workLines'] ?? 2, 'pageBreak' => $position['pageBreak'] ?? false,
        ];
    }
    return stemStudioValidateWorksheet($sheet);
}

function vershionWorksheetQuestion(array $question, array $media, ?array &$figures, array &$partPoints): array {
    $blanks = [];
    $html = vershionWorksheetDocument($question['stem'] ?? null, $media, $figures, $blanks);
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
                $render = vershionWorksheetQuestion($part, $media, $figures, $unused);
                $label = sprintf(_('Part %d'), $index + 1);
                $html .= '<p><strong>' . htmlspecialchars($label) . '</strong></p>' . $render['html'];
                $key .= ($key === '' ? '' : "\n") . $label . '. ' . $render['key'];
                $showPoints = $showPoints && isset($part['points']);
                $partPoints[] = $part['points'] ?? 1;
            }
            if (!$showPoints) {
                $partPoints = [];
            }
            break;
        case 'multiple-choice':
        case 'true-false':
            $choices = $question['choices'] ?? null;
            if (!is_array($choices) || !array_is_list($choices) || count($choices) < 2 || count($choices) > 26) {
                throw new InvalidArgumentException(_('The verSHion question has an unsupported choice list.'));
            }
            $options = [];
            $answers = [];
            foreach ($choices as $index => $choice) {
                $option = vershionWorksheetDocument($choice['content'] ?? null, $media, $figures, $unusedBlanks);
                $options[] = '<li>' . $option . '</li>';
                if (($choice['correct'] ?? false) === true) {
                    $answers[] = chr(65 + $index) . ': ' . vershionWorksheetPlain($option);
                }
            }
            $html .= '<ol type="A">' . implode('', $options) . '</ol>';
            $key = implode("\n", $answers);
            break;
        case 'fill-in-the-blank':
            $key = implode(' / ', $blanks);
            break;
        case 'short-answer':
            $key = vershionWorksheetPlain(vershionWorksheetDocument($question['suggestedAnswer'] ?? null, $media, $figures, $unusedBlanks));
            break;
        case 'matching':
            $matches = [];
            $options = [];
            foreach ($question['wordBank'] ?? [] as $option) {
                $id = stemStudioText($option['id'] ?? '', 254, true);
                $options[$id] = vershionWorksheetDocument($option['content'] ?? null, $media, $figures, $unusedBlanks);
            }
            foreach ($question['prompts'] ?? [] as $prompt) {
                $left = vershionWorksheetDocument($prompt['content'] ?? null, $media, $figures, $unusedBlanks);
                $html .= '<div>' . $left . ' __________ </div>';
                $answer = stemStudioText($prompt['answer'] ?? '', 254);
                if (isset($options[$answer])) {
                    $matches[] = vershionWorksheetPlain($left) . ' — ' . vershionWorksheetPlain($options[$answer]);
                }
            }
            $html .= '<p><strong>' . _('Word bank') . '</strong></p><ul><li>' . implode('</li><li>', $options) . '</li></ul>';
            $key = implode("\n", $matches);
            break;
        default:
            throw new InvalidArgumentException(_('This verSHion question type does not have a printable worksheet equivalent.'));
    }
    return ['html' => $html === '' ? '<p>__________</p>' : $html, 'key' => $key === '' ? _('Teacher review') : $key];
}

function vershionWorksheetDocument($node, array $media, ?array &$figures, ?array &$blanks): string {
    if ($node === null) {
        return '';
    }
    if (!is_array($node)) {
        throw new InvalidArgumentException(_('The verSHion question text is invalid.'));
    }
    $type = $node['type'] ?? '';
    if ($type === 'text') {
        $raw = $node['text'] ?? '';
        $text = htmlspecialchars(vershionWorksheetLegacyMath(stemStudioText($raw, 60000)),
            ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($node['marks'] ?? [] as $mark) {
            $tag = match (is_string($mark) ? $mark : ($mark['type'] ?? '')) {
                'bold', 'strong' => 'strong', 'italic', 'em' => 'em', 'subscript' => 'sub', 'superscript' => 'sup', default => '',
            };
            if ($tag !== '') {
                $text = "<$tag>$text</$tag>";
            }
        }
        // Text nodes can have significant whitespace between differently formatted phrases.
        return (preg_match('/^\s/u', $raw) ? ' ' : '') . $text . (preg_match('/\s$/u', $raw) ? ' ' : '');
    }
    if ($type === 'inline-math' || $type === 'display-math') {
        return '\\(' . htmlspecialchars(stemStudioText($node['source'] ?? '', 2000), ENT_QUOTES) . '\\)';
    }
    if ($type === 'hard-break') {
        return '<br>';
    }
    if (in_array($type, ['rule', 'horizontal-rule', 'divider'], true)) {
        return '<hr>';
    }
    if ($type === 'block-image' || $type === 'inline-image') {
        $asset = $node['asset'] ?? '';
        $alt = htmlspecialchars(stemStudioText($node['alt'] ?? $node['caption'] ?? '', 254), ENT_QUOTES);
        if (is_string($asset) && preg_match('/^sha256:([a-f0-9]{64})$/D', $asset, $match) && isset($media[$match[1]])) {
            $id = $match[1];
            $figures[$id] ??= stemStudioWorksheetFigure($id, $media[$id]);
            return '<img src="#stem-worksheet-figure-' . $id . '" alt="' . $alt . '">';
        }
        throw new InvalidArgumentException(_('A figure is missing from the verSHion file. Export it with its images embedded.'));
    }
    $html = '';
    foreach ($node['content'] ?? [] as $child) {
        $html .= vershionWorksheetDocument($child, $media, $figures, $blanks);
    }
    if ($type === 'blank') {
        $blanks[] = vershionWorksheetPlain($html);
        return ' __________ ';
    }
    $tag = match ($type) {
        'paragraph', 'heading' => 'p', 'blockquote' => 'blockquote', 'code-block' => 'pre',
        'bullet-list', 'task-list' => 'ul', 'ordered-list' => 'ol', 'list-item', 'task-item' => 'li',
        'table' => 'table', 'table-row' => 'tr', 'table-cell' => 'td', 'table-header' => 'th', default => '',
    };
    return $tag === '' ? $html : "<$tag>$html</$tag>";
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
    return stemStudioPlain(preg_replace('/<img\b[^>]*\balt="([^"]*)"[^>]*>/i', ' [Figure: $1] ', $html));
}
