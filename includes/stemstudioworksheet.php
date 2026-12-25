<?php

require_once __DIR__ . '/stemstudioauthor.php';

function stemStudioWorksheetHtml(string $html, bool $blankGraph = false): string {
    global $imasroot;
    $clean = Sanitize::incomingHtml(preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $html), true);
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $clean . '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    $class = 'contains(concat(" ", normalize-space(@class), " "), "%s")';
    // A chart already turned into a picture prints as it is. One that was not cannot print, so print its
    // text alternative (the same values) instead of the blank plotting grid other graphs get. Never both:
    // the values would answer a question about reading the graph.
    foreach ($xpath->query('//*[' . sprintf($class, ' studio-chart ') . ']') as $chart) {
        if ($xpath->query('.//img', $chart)->length) continue;
        foreach ($xpath->query('.//embed', $chart) as $embed) {
            $embed->parentNode->removeChild($embed);
        }
        foreach ($xpath->query('.//*[' . sprintf($class, ' sr-only ') . ']', $chart) as $alternative) {
            $alternative->removeAttribute('class');
        }
    }
    $remove = array_map(fn($name) => sprintf($class, ' ' . $name . ' '), ['drawtools', 'sr-only', 'seqscoreresult']);
    foreach ($xpath->query('//*[' . implode(' or ', $remove) . '] | //iframe | //canvas') as $element) {
        $element->parentNode->removeChild($element);
    }
    foreach ($xpath->query('//*[' . sprintf($class, ' drawcanvas ') . '] | //embed') as $element) {
        $background = $element->getElementsByTagName('img')->item(0);
        $image = $background && !$blankGraph ? $background->cloneNode(true) : $doc->createElement('img');
        if (!$image->hasAttribute('src')) {
            $image->setAttribute('src', $imasroot . '/img/stem-worksheet-grid.svg');
            $image->setAttribute('alt', _('Blank grid for plotting'));
        }
        $element->parentNode->replaceChild($image, $element);
    }
    foreach ($xpath->query('//*[@class="studio-label"]') as $label) {
        $label->parentNode->replaceChild($doc->createTextNode(' ' . $label->textContent . ' '), $label);
    }
    foreach ($xpath->query('//input | //select | //textarea | //button') as $element) {
        $type = $element->getAttribute('type');
        $line = in_array($element->tagName, ['select', 'textarea'], true) ||
            ($element->tagName === 'input' && !in_array($type, ['hidden', 'checkbox', 'radio', 'button', 'submit'], true));
        $element->parentNode->replaceChild($doc->createTextNode($line ? ' __________ ' : ''), $element);
    }
    $result = '';
    foreach ($doc->getElementsByTagName('body')->item(0)->childNodes as $node) {
        $result .= $doc->saveHTML($node);
    }
    return trim($result);
}

function stemStudioWorksheetSeed(PDO $db, int $cid, int $aid, ?int $version = null): array {
    require_once __DIR__ . '/../assess2/AssessInfo.php';
    $info = new AssessInfo($db, $aid, $cid, false);
    $info->loadQuestionSettings('all', false, false);
    [$ids, $seeds] = $info->assignQuestionsAndSeeds();
    if (!$ids) {
        throw new InvalidArgumentException(_('Add questions to the assignment before creating a worksheet.'));
    }
    $items = [];
    foreach ($ids as $position => $qid) {
        $setting = $info->getQuestionSettings($qid);
        $source = $info->getQuestionSetData($setting['questionsetid']);
        $seed = (int)$seeds[$position];
        // Cycle through the teacher's paired variants without changing student seeds.
        if ($version !== null && preg_match('/^\$inputs = \[[^\n]+\]\n\$keys = \[[^\n]+\]\n\$pick = rand\(0,(\d+)\)$/m', $source['control'], $m)) {
            $source['control'] = preg_replace_callback('/^\$pick = rand\(0,\d+\)$/m',
                fn() => '$pick = ' . ($version % (1+(int)$m[1])), $source['control']);
        }
        $ogGraph = $_SESSION['graphdisp'];
        try {
            $_SESSION['graphdisp'] = 1;
            $render = stemStudioRender($db, $source, $seed);
            $_SESSION['graphdisp'] = 0;
            require_once __DIR__ . '/../filter/graph/sscrtotext.php';
            $key = stemStudioRender($db, $source, $seed)['jsparams']['ans'] ?? [];
        } finally {
            $_SESSION['graphdisp'] = $ogGraph;
        }
        if (!empty($render['errors'])) {
            throw new InvalidArgumentException(sprintf(_('Question %d needs a successful preview before export.'), $position + 1));
        }
        $partWeights = $render['weights'] ?? [];
        $points = (float)$setting['points_possible'];
        $stmt = $db->prepare('SELECT partpoints FROM imas_questions WHERE id=?');
        $stmt->execute([$qid]);
        $override = decodeQuestionPartPoints($stmt->fetchColumn() ?: null);
        $partWeights = resolveQuestionPartWeights($partWeights, $override);
        $weightTotal = array_sum($partWeights);
        $parts = $weightTotal > 0 && count($partWeights) > 1
            ? array_map(fn($weight) => round($points * $weight / $weightTotal, 4), $partWeights) : [];
        $answer = array_map(function ($answerPart, $index) {
            if (is_array($answerPart)) {
                $answerPart = implode(' / ', array_filter($answerPart, 'is_scalar'));
            }
            $answerPart = html_entity_decode(strip_tags(is_scalar($answerPart) ? (string)$answerPart : ''), ENT_QUOTES, 'UTF-8');
            return sprintf(_('Part %d'), $index + 1) . '. ' . ($answerPart !== '' ? $answerPart : _('Teacher review'));
        }, array_values((array)$key), array_keys(array_values((array)$key)));
        if (str_contains($source['control'], '$grid = "-10,10,-10,10,1,1,440,440"') &&
            preg_match('/^\$answers = (\[.*\])$/m', $source['control'], $match)) {
            $objects = json_decode($match[1], true);
            if (is_array($objects) && !array_filter($objects, fn($value)=>!is_string($value))) {
                $answer = [implode('; ', $objects)];
            }
        }
        $intro = $setting['text'] ?? '';
        $problem = (is_string($intro) ? $intro : '') . $render['html'];
        $items[] = [
            'id' => bin2hex(random_bytes(8)), 'qid' => $qid, 'seed' => $seed,
            'title' => $source['description'], 'points' => $points, 'parts' => $parts,
            'html' => stemStudioWorksheetHtml(forcefiltergraph($problem), str_contains($source['control'], '$gridchoices =')),
            'key' => implode("\n", $answer), 'lines' => 2, 'pageBreak' => false,
        ];
    }
    $directions = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:div|p|li)>~i', "\n",
        (string)$info->getSetting('intro'))), ENT_QUOTES, 'UTF-8');
    return ['title' => $info->getSetting('name'), 'directions' => mb_substr(trim($directions), 0, 5000), 'questions' => $items];
}

function stemStudioWorksheetWithTex(array $sheet, bool $includeKey = false): array {
    require_once __DIR__ . '/../filter/math/ASCIIMath2TeX.php';
    $converter = new AMtoTeX();
    foreach ($sheet['questions'] as &$item) {
        // Restrict conversion to text nodes so image attributes and teacher markup stay intact.
        $item['html'] = preg_replace_callback('~<[^>]+>|\x60([^\x60<]*)\x60~u', function ($match) use ($converter) {
            if (!isset($match[1])) {
                return $match[0];
            }
            $tex = $converter->convert(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'));
            return $tex === '' ? $match[0] : ' \\(' . htmlspecialchars($tex, ENT_NOQUOTES, 'UTF-8') . '\\) ';
        }, $item['html']);
        if ($includeKey) {
            $item['key'] = preg_replace_callback('/`([^`\r\n]+)`/u', function ($match) use ($converter) {
                $tex = $converter->convert($match[1]);
                return $tex === '' ? $match[0] : '\\(' . $tex . '\\)';
            }, $item['key']);
        }
    }
    unset($item);
    return $sheet;
}

function stemStudioWorksheetFigure(string $id, $data): array {
    $bytes = is_string($data) && strlen($data) <= 2000000 ? base64_decode($data, true) : false;
    $image = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;
    if (!$image || !in_array($image['mime'], ['image/png', 'image/jpeg'], true) ||
        $image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > 12000000 ||
        !hash_equals(hash('sha256', $bytes), $id)) {
        throw new InvalidArgumentException(_('A worksheet figure needs valid embedded PNG or JPEG data.'));
    }
    return ['mimeType' => $image['mime'], 'data' => base64_encode($bytes)];
}

function stemStudioValidateWorksheet(array $sheet): array {
    if (!is_array($sheet['questions'] ?? null) || !array_is_list($sheet['questions']) || count($sheet['questions']) > 150) {
        throw new InvalidArgumentException(_('Invalid worksheet question list.'));
    }
    $clean = ['title' => stemStudioText($sheet['title'] ?? '', 254, true),
        'directions' => stemStudioText($sheet['directions'] ?? '', 5000), 'questions' => []];
    $figures = $sheet['figures'] ?? [];
    if (!is_array($figures) || count($figures) > 150) {
        throw new InvalidArgumentException(_('Invalid worksheet figure list.'));
    }
    $figureBytes = 0;
    foreach ($figures as $id => $figure) {
        $clean['figures'][$id] = stemStudioWorksheetFigure((string)$id, $figure['data'] ?? null);
        $figureBytes += strlen($clean['figures'][$id]['data']);
        if ($figureBytes > 2000000) {
            throw new InvalidArgumentException(_('The worksheet exceeds the embedded figure size limit.'));
        }
    }
    $seen = [];
    foreach ($sheet['questions'] as $item) {
        if (!is_array($item) || !is_string($item['id'] ?? null) || !preg_match('/^[a-f0-9]{16}$/D', $item['id']) ||
            isset($seen[$item['id']]) || !is_numeric($item['points'] ?? null)) {
            throw new InvalidArgumentException(_('Invalid worksheet question.'));
        }
        $points = (float)$item['points'];
        if (!is_finite($points) || $points < 0 || $points > 9998) {
            throw new InvalidArgumentException(_('Worksheet points are out of range.'));
        }
        $parts = $item['parts'] ?? [];
        if (!is_array($parts) || count($parts) > 30) {
            throw new InvalidArgumentException(_('Invalid worksheet part points.'));
        }
        foreach ($parts as $weight) {
            if (!is_numeric($weight) || !is_finite((float)$weight) || (float)$weight < 0 || (float)$weight > $points) {
                throw new InvalidArgumentException(_('Worksheet part points are out of range.'));
            }
        }
        $seen[$item['id']] = true;
        $clean['questions'][] = [
            'id' => $item['id'], 'qid' => (int)($item['qid'] ?? 0), 'seed' => (int)($item['seed'] ?? 0),
            'title' => stemStudioText($item['title'] ?? '', 254), 'points' => $points, 'parts' => array_values($parts),
            'html' => stemStudioWorksheetHtml(stemStudioText($item['html'] ?? '', 60000, true)),
            'key' => stemStudioText($item['key'] ?? '', 10000),
            'lines' => max(0, min(20, (int)($item['lines'] ?? 0))), 'pageBreak' => ($item['pageBreak'] ?? false) === true,
        ];
    }
    if (isset($clean['figures'])) {
        preg_match_all('/#stem-worksheet-figure-([a-f0-9]{64})\b/',
            implode('', array_column($clean['questions'], 'html')), $references);
        $clean['figures'] = array_intersect_key($clean['figures'], array_flip($references[1]));
    }
    return $clean;
}
