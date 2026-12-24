<?php

require_once __DIR__ . '/stemstudioauthor.php';
require_once __DIR__ . '/stemstudiopapergraph.php';
require_once __DIR__ . '/stemstudiopaperspecimen.php';
require_once __DIR__ . '/stemstudiopaperlabels.php';

function stemStudioWorksheetDom(string $clean): DOMDocument {
    $doc = new DOMDocument();
    $doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $clean . '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    return $doc;
}

function stemStudioWorksheetBody(DOMDocument $doc): string {
    $result = '';
    foreach ($doc->getElementsByTagName('body')->item(0)->childNodes as $node) {
        $result .= $doc->saveHTML($node);
    }
    return trim($result);
}

function stemStudioWorksheetHtml(string $html, bool $blankGraph = false, ?array &$figures = null): string {
    global $imasroot;
    $clean = Sanitize::incomingHtml(preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $html), true);
    $doc = stemStudioWorksheetDom($clean);
    $xpath = new DOMXPath($doc);
    $class = 'contains(concat(" ", normalize-space(@class), " "), "%s")';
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
    stemStudioPaperLabels($doc, $xpath, $figures);
    // Native tables are deliberately scrollable online. A printed table
    // needs its entire width, plus a stable way to match cells to the key.
    foreach ($xpath->query('//table[' . sprintf($class, ' gridded ') . ']') as $table) {
        $index = 0;
        foreach ($xpath->query('./tbody/tr/td | ./tr/td', $table) as $cell) {
            $control = $xpath->query('.//textarea | .//select | .//input[not(@type="hidden")]', $cell)->item(0);
            if (!$control || !preg_match('/^qn\d+/', $control->getAttribute('name'))) continue;
            $marker = $doc->createElement('small', ++$index . '. ');
            $marker->setAttribute('class', 'studio-paper-part');
            $cell->insertBefore($marker, $cell->firstChild);
        }
        if ($index) {
            $table->setAttribute('class', $table->getAttribute('class') . ' studio-paper-table');
        }
        // Printed data grids need the same width as response grids. Keep
        // studio-paper-table for numbered responses: package export uses
        // that class to decide whether the cells own the question's parts.
        $frame = $table->parentNode;
        if ($frame instanceof DOMElement && $frame->tagName === 'div' &&
            !preg_match('/(?:^|\s)studio-paper-grid(?:\s|$)/', $frame->getAttribute('class')) &&
            ($index || (preg_match('/(?:^|;)\s*overflow-x\s*:\s*auto\b/i', $frame->getAttribute('style')) &&
                $xpath->query('./thead/tr/th[@scope="col"]', $table)->length))) {
            $frame->setAttribute('class', trim($frame->getAttribute('class') . ' studio-paper-grid'));
        }
    }
    foreach ($xpath->query('//input | //select | //textarea | //button') as $element) {
        $type = $element->getAttribute('type');
        $line = in_array($element->tagName, ['select', 'textarea'], true) ||
            ($element->tagName === 'input' && !in_array($type, ['hidden', 'checkbox', 'radio', 'button', 'submit'], true));
        $blank = $doc->createTextNode($line ? ' __________ ' : '');
        if ($line && $xpath->query('ancestor::table[' . sprintf($class, ' studio-paper-table ') . ']', $element)->length) {
            $blank = $doc->createElement('span', '__________');
            $blank->setAttribute('class', 'studio-paper-line');
        }
        $element->parentNode->replaceChild($blank, $element);
    }
    foreach ($xpath->query('//label[starts-with(@for, "qn")]') as $label) {
        $label->removeAttribute('for');
    }
    return stemStudioWorksheetBody($doc);
}

// A checkbox key uses a leading break for every correct option. Preserve
// those boundaries and match the actual shuffled labels in the student copy.
function stemStudioPaperAnswer(string $markup, string $rendered, int $slot): string {
    $lines=array_map(static fn($line)=>trim(html_entity_decode(strip_tags($line),ENT_QUOTES,'UTF-8')),
        preg_split('~<br\s*/?>~i',$markup));
    $lines=array_values(array_filter($lines,'strlen'));
    if (count($lines)<2 || !preg_match('~^\s*<br\s*/?>~i',$markup)) return implode("\n",$lines);
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$rendered,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath=new DOMXPath($doc);
    $labels=$xpath->query('//*[@id="qnwrap'.$slot.'" and @role="group"]//label');
    if ($labels->length>26 || count(array_unique($lines))!==count($lines)) return implode("\n",$lines);
    $answers=[];
    $matched=[];
    foreach ($labels as $index=>$label) {
        $value=trim($label->textContent);
        if (!in_array($value,$lines,true)) continue;
        if (isset($matched[$value])) return implode("\n",$lines);
        $matched[$value]=true;
        $answers[]=chr(65+$index).': '.$value;
    }
    if (count($answers)!==count($lines)) return implode("\n",$lines);
    return implode("\n",$answers);
}

function stemStudioWorksheetSeed(PDO $db, int $cid, int $aid, ?int $version = null): array {
    require_once __DIR__ . '/../assess2/AssessInfo.php';
    $info = new AssessInfo($db, $aid, $cid, false);
    $info->loadQuestionSettings('all', false, false);
    [$ids, $seeds] = $info->assignQuestionsAndSeeds();
    if (!$ids) {
        throw new InvalidArgumentException(_('Add questions to the assignment before creating a worksheet.'));
    }
    $items = $figures = [];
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
        $ogMath = $_SESSION['mathdisp'] ?? null;
        try {
            // Keep formulas as math, even for a teacher using the legacy
            // image fallback. Formula images can displace a real diagram
            // when exporting the question to another application.
            $_SESSION['mathdisp'] = 9;
            $_SESSION['graphdisp'] = 1;
            $render = stemStudioPaperRender($db, $source, $seed, $figures);
            $_SESSION['graphdisp'] = 0;
            require_once __DIR__ . '/../filter/graph/sscrtotext.php';
            $keyRender = stemStudioRender($db, $source, $seed);
            $key = array_values((array)($keyRender['jsparams']['ans'] ?? []));
        } finally {
            $_SESSION['graphdisp'] = $ogGraph;
            if ($ogMath === null) unset($_SESSION['mathdisp']);
            else $_SESSION['mathdisp'] = $ogMath;
        }
        if (!empty($render['errors']) || !empty($keyRender['errors'])) {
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
            ? array_map(fn($weight) => round($points * $weight / $weightTotal, 4), array_values($partWeights)) : [];
        $answer = array_map(function ($answerPart, $index) use ($key, $render) {
            if (is_array($answerPart)) {
                $answerPart = implode(' / ', array_filter($answerPart, 'is_scalar'));
            }
            $answerPart = stemStudioPaperAnswer(is_scalar($answerPart) ? (string)$answerPart : '',
                $render['html'], count($key)>1 ? 1000+$index : 0);
            $prefix = count($key) > 1 ? sprintf(_('Part %d'), $index + 1) . '. ' : '';
            return $prefix . ($answerPart !== '' ? $answerPart : _('Teacher review'));
        }, $key, array_keys($key));
        if ($plot=AssessUtils::studioPlotRules($source)) {
            $answer=[$plot->teacherKey()];
        } elseif (AssessUtils::hasStudioPlotPolicy($source)) {
            throw new InvalidArgumentException(_('This plot’s grading settings need review.'));
        } elseif (str_contains($source['control'], '$grid = "-10,10,-10,10,1,1,440,440"') &&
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
            // Question-bank descriptions are private and can include answers.
            // Only headings written in the worksheet editor go to students.
            'title' => '', 'points' => $points, 'parts' => $parts,
            'html' => stemStudioWorksheetHtml(forcefiltergraph($problem), str_contains($source['control'], '$gridchoices ='), $figures),
            'key' => implode("\n", $answer), 'lines' => 2, 'pageBreak' => false,
        ];
    }
    $directions = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:div|p|li)>~i', "\n",
        (string)$info->getSetting('intro'))), ENT_QUOTES, 'UTF-8');
    $sheet = ['title' => $info->getSetting('name'), 'directions' => mb_substr(trim($directions), 0, 5000), 'questions' => $items];
    if ($figures) $sheet['figures'] = $figures;
    return $sheet;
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

// Only the editable JSON download needs to carry local generated images.
// Operate on the already validated sheet. No URL supplied in an editor is
// fetched, and no draft settings or teacher answers are added to the HTML.
function stemStudioPortableWorksheet(array $sheet): array {
    $root = $GLOBALS['imasroot'] ?? '';
    if ($root !== '' && (!str_starts_with($root, '/') || str_starts_with($root, '//'))) return $sheet;
    $prefix = $root . '/assessment/qimages/studio-';
    $figures = $sheet['figures'] ?? [];
    $size = array_sum(array_map('strlen', array_column($figures, 'data')));
    foreach ($sheet['questions'] as $index => &$item) {
        if (!str_contains($item['html'], $prefix)) continue;
        $doc = stemStudioWorksheetDom($item['html']);
        $changed = false;
        foreach ($doc->getElementsByTagName('img') as $image) {
            $src = $image->getAttribute('src');
            if (!str_starts_with($src, $prefix) ||
                !preg_match('/^([a-f0-9]{64})\.png$/D', substr($src, strlen($prefix)), $match)) continue;
            if (trim($image->getAttribute('srcset')) !== '' ||
                ($image->parentNode->nodeName === 'picture' && $image->parentNode->getElementsByTagName('source')->length)) {
                throw new InvalidArgumentException(sprintf(
                    _('Question %d has multiple sources for a Studio picture. Choose one image before downloading.'), $index + 1));
            }
            $id = $match[1];
            if (!isset($figures[$id])) {
                // The same exact local path, realpath and digest checks as
                // pinned diagrams. A missing crop must not look portable.
                $bytes = stemStudioPaperSource($src, $figures);
                $info = $bytes !== null ? @getimagesizefromstring($bytes) : false;
                if (!$info || $info[2] !== IMAGETYPE_PNG) {
                    throw new InvalidArgumentException(sprintf(
                        _('Question %d has a missing, changed or oversized Studio picture. Replace it before downloading.'), $index + 1));
                }
                if (count($figures) >= 150 || $size + 4 * ceil(strlen($bytes) / 3) > 2000000 ||
                    $info[0] * $info[1] > 12000000) {
                    throw new InvalidArgumentException(sprintf(
                        _('The picture in question %d exceeds the worksheet image limits. Use a smaller picture or download fewer questions.'), $index + 1));
                }
                // A valid PNG header alone does not establish a readable image.
                if (!function_exists('imagecreatefromstring') || !@imagecreatefromstring($bytes)) {
                    throw new InvalidArgumentException(sprintf(
                        _('The Studio picture in question %d could not be decoded. Replace it before downloading.'), $index + 1));
                }
                $figures[$id] = stemStudioWorksheetFigure($id, base64_encode($bytes));
                $size += strlen($figures[$id]['data']);
            }
            $image->setAttribute('src', '#stem-worksheet-figure-' . $id);
            $changed = true;
        }
        if ($changed) $item['html'] = stemStudioWorksheetBody($doc);
    }
    unset($item);
    if ($figures) $sheet['figures'] = $figures;
    return $sheet;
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
    $clean['figures'] = [];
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
        if (!is_array($parts) || !array_is_list($parts) || count($parts) > STEM_STUDIO_TABLE_MAX_CELLS) {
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
            // An 80-cell table can include six choices per cell and a
            // 120-character answer on each numbered line of its key.
            'html' => stemStudioWorksheetHtml(stemStudioText($item['html'] ?? '', 120000, true), false, $clean['figures']),
            'key' => stemStudioText($item['key'] ?? '', 16000),
            'lines' => max(0, min(20, (int)($item['lines'] ?? 0))), 'pageBreak' => ($item['pageBreak'] ?? false) === true,
        ];
    }
    // Only count actual images in the sanitized DOM. A reference without
    // its bytes would silently turn into alt text on the next open or print.
    preg_match_all('~<img\b[^>]*\ssrc="#stem-worksheet-figure-([a-f0-9]{64})"~i',
        implode('', array_column($clean['questions'], 'html')), $references);
    $needed = array_flip($references[1]);
    if (array_diff_key($needed, $clean['figures'] ?? [])) {
        throw new InvalidArgumentException(_('A worksheet figure is missing. Add the question again from the shelf or open a copy with its images.'));
    }
    if ($needed) $clean['figures'] = array_intersect_key($clean['figures'], $needed);
    else unset($clean['figures']);
    return $clean;
}
