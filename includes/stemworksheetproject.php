<?php

// Layout belongs to a position. Each version has its own frozen prompt and
// teacher key, so a reopened file does not depend on a live question bank.
function stemWorksheetDiagram($diagram): ?array {
    if (!is_array($diagram)) return null;
    // Studio asks for this text explicitly in the student description field.
    // Keep it separate from arbitrary image metadata and generator settings.
    $alt = stemStudioText($diagram['alt'] ?? '', 500);
    $description = $alt === '' ? [] : ['alt' => $alt];
    $source = $diagram['source'] ?? $diagram['id'] ?? null;
    if ($source === null || (is_string($source) && preg_match('/^studio-[a-f0-9]{64}$/D', $source))) {
        return $description ?: null; // An uploaded image has no generator.
    }
    if (!is_string($source) || !preg_match('/^[a-z0-9-]{1,90}$/D', $source) || str_starts_with($source, 'studio-')) return null;
    $params = $diagram['params'] ?? [];
    if (!is_array($params) || strlen(json_encode($params)) > 60000) throw new InvalidArgumentException(_('Check the figure settings.'));
    $illustration = preg_match('/^(?:shelf-[a-f0-9]{20}|native-(?:wave|heating|punnett))$/D', $source);
    foreach ($params as $key => $value) {
        // The SVG editor records a replacement by its original paint color.
        if ($illustration && preg_match('/^#[a-f0-9]{6}$/iD', (string)$key) &&
            is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD', $value)) continue;
        if (!is_scalar($value) || !preg_match('/^[a-zA-Z0-9_-]{1,90}$/D', (string)$key)) throw new InvalidArgumentException(_('Check the figure settings.'));
    }
    return ['source' => $source, 'params' => $params] + $description;
}

// A flattened package has no generator or movable covers. Bind public
// descriptions to both position and asset, after stripping all raw HTML
// attributes. Two choices can use the same bytes with different labels.
function stemWorksheetStudentPictures(string &$html, $pictures, $masks = null): array {
    if (!is_array($pictures) || !array_is_list($pictures)) {
        throw new InvalidArgumentException(_('Check the worksheet picture descriptions.'));
    }
    if (!$pictures) return [];
    if ($masks || preg_match('/class="[^"]*\bstudio-answer-pin\b/', $html)) {
        throw new InvalidArgumentException(_('Use the original editable worksheet to move numbered spaces on a flattened picture.'));
    }
    $doc = stemWorksheetDom($html);
    $images = $doc->getElementsByTagName('img');
    $clean = [];
    foreach ($pictures as $index => $picture) {
        $id = $picture['asset'] ?? null;
        if (count($pictures) !== $images->length || !is_string($id) ||
            $images[$index]->getAttribute('src') !== '#stem-worksheet-figure-' . $id) {
            throw new InvalidArgumentException(_('Restore the original worksheet pictures to keep their descriptions in order.'));
        }
        $entry = ['asset' => $id];
        $image = $images[$index];
        $count = $picture['answerSpaces'] ?? null;
        if ($count !== null && (!is_int($count) || $count < 1 || $count > 100)) {
            throw new InvalidArgumentException(_('Check the number of answer spaces on the worksheet picture.'));
        }
        if (isset($picture['alt']) || $count !== null) {
            // The generated description can list up to 100 numbered positions.
            $entry['alt'] = stemStudioText($picture['alt'] ?? '', $count ? 5000 : 500, true);
            $image->setAttribute('alt', $entry['alt']);
            $image->setAttribute('data-student-description', 'true');
        }
        if ($count !== null) {
            $entry['answerSpaces'] = $count;
            $image->setAttribute('class', 'worksheet-pinned');
            $image->setAttribute('data-answer-spaces', (string)$count);
        }
        $clean[] = $entry;
    }
    $html = stemWorksheetBody($doc);
    return array_column($clean, 'alt') ? $clean : [];
}

// Published questions retain their public artwork path, but may no longer
// have the builder's descriptor. Recover a recipe only for a single known
// reference picture. Never guess settings for an uploaded raster or option.
function stemWorksheetArtwork(string $html): ?array {
    if (substr_count($html, '<img ') !== 1 || str_contains($html, 'role="') ||
        !preg_match('~<img [^>]*\bsrc="([^"]+)"~', $html, $match)) return null;
    $path = stemWorksheetImagePath($match[1]);
    $source = match ($path) {
        '/img/quickscience/waves.png' => 'native-wave',
        '/img/quickscience/heating-curve.png' => 'native-heating',
        '/img/quickscience/punnett-square.png' => 'native-punnett',
        default => preg_match('~^/img/studio/([a-z0-9-]{1,90})\.png$~D', (string)$path, $asset) ? $asset[1] : null,
    };
    return $source === null ? null : stemWorksheetDiagram(['source' => $source]);
}

// The original blanks continue to cover the same pixels if a teacher moves
// a writing field. Keep only geometry, never the labels under the blanks.
function stemWorksheetMasks(string $html, $saved): array {
    if (substr_count($html, '<img ') !== 1) {
        if ($saved && str_contains($html, '<img')) throw new InvalidArgumentException(_('Keep the numbered spaces with one picture.'));
        return [];
    }
    if ($saved === null) {
        if (!str_contains($html, 'studio-answer-pin')) return [];
        $doc = stemWorksheetDom($html);
        $saved = [];
        foreach ((new DOMXPath($doc))->query('//*[contains(concat(" ",normalize-space(@class)," ")," studio-answer-pin ")]') as $pin) {
            if (!preg_match('/^left:([\d.]+)%;top:([\d.]+)%$/D', $pin->getAttribute('style'), $pos)) {
                return []; // The media renderer explains how to repair malformed fields.
            }
            $saved[] = ['x' => (float)$pos[1], 'y' => (float)$pos[2]];
        }
    }
    if (!is_array($saved) || !array_is_list($saved) || count($saved) > 100) {
        throw new InvalidArgumentException(_('Invalid worksheet answer positions.'));
    }
    $clean = [];
    foreach ($saved as $pin) {
        foreach (['x', 'y'] as $axis) {
            $v = $pin[$axis] ?? null;
            if (!is_numeric($v) || !is_finite((float)$v) || $v < 0 || $v > 100) {
                throw new InvalidArgumentException(_('Invalid worksheet answer position.'));
            }
        }
        $clean[] = ['x' => (float)$pin['x'], 'y' => (float)$pin['y']];
    }
    return $clean;
}

function stemWorksheetContent(array $item): array {
    $points = is_numeric($item['points'] ?? null) ? (float)$item['points'] : -1;
    if (!is_finite($points) || $points < 0 || $points > 9998) throw new InvalidArgumentException(_('Worksheet points are out of range.'));
    $parts = $item['parts'] ?? [];
    if (!is_array($parts) || count($parts) > 100) throw new InvalidArgumentException(_('Invalid worksheet part points.'));
    foreach ($parts as $weight) {
        if (!is_numeric($weight) || !is_finite((float)$weight) || (float)$weight < 0 || (float)$weight > $points) {
            throw new InvalidArgumentException(_('Worksheet part points are out of range.'));
        }
    }
    $issue = $item['issue'] ?? '';
    if (!in_array($issue, ['', 'interactive', 'preview', 'review', 'figure'], true)) throw new InvalidArgumentException(_('Unknown worksheet warning.'));
    $diagram = stemWorksheetDiagram($item['diagram'] ?? null);
    $html = stemStudioWorksheetHtml(stemStudioText($item['html'] ?? '', 60000), origin: 'file',
        studentAlt: $diagram['alt'] ?? null);
    $pictures = stemWorksheetStudentPictures($html, $item['studentPictures'] ?? [], $item['masks'] ?? null);
    $context = stemStudioWorksheetHtml(stemStudioText($item['context'] ?? '', 60000), origin: 'file');
    $contextPictures = stemWorksheetStudentPictures($context, $item['contextPictures'] ?? []);
    if (str_contains($html, 'worksheet-missing-figure')) $issue = 'figure';
    if (str_contains($html, 'worksheet-unsupported')) $issue = 'interactive';
    if (trim(str_replace('_', '', stemStudioPlain($html))) === '' && !str_contains($html, '<img')) $issue = $issue ?: 'preview';
    // Keys can contain code samples. Validate the same size limit as other
    // fields, without trimming significant spaces at the start of a line.
    $key = $item['key'] ?? '';
    stemStudioText($key, 10000);
    $clean = ['qid' => (int)($item['qid'] ?? 0), 'seed' => (int)($item['seed'] ?? 0),
        'title' => stemStudioText($item['title'] ?? '', 254), 'points' => $points, 'parts' => array_values($parts),
        'context' => $context, 'html' => $html, 'issue' => $issue, 'key' => rtrim(str_replace(["\r\n", "\r"], "\n", $key), "\n")];
    if (isset($item['wholeScoreParts'])) {
        $count = $item['wholeScoreParts'];
        // Conditional inputs use the engine's 1000 slots per question,
        // independently of the limit on explicit part allocations.
        if ($parts || !is_int($count) || $count < 2 || $count > 1000) {
            throw new InvalidArgumentException(_('Invalid worksheet part count for a single score.'));
        }
        $clean['wholeScoreParts'] = $count;
    }
    if ($diagram && str_contains($html, '<img')) $clean['diagram'] = $diagram;
    elseif (!$diagram && ($artwork = stemWorksheetArtwork($html))) $clean['diagram'] = $artwork;
    if ($pictures) $clean['studentPictures'] = $pictures;
    if ($contextPictures) $clean['contextPictures'] = $contextPictures;
    if (($item['pictureKeyReview'] ?? false) === true) $clean['pictureKeyReview'] = true;
    // Private comparison text only. A save midway through editing choices
    // must not turn temporary captions into the teacher's confirmed set.
    if (isset($item['pictureKeyCaptions'])) {
        $captions = $item['pictureKeyCaptions'];
        if (!is_array($captions) || !array_is_list($captions) || count($captions) < 2 || count($captions) > 26) {
            throw new InvalidArgumentException(_('Check the original worksheet choice captions.'));
        }
        $remaining = 60000;
        foreach ($captions as $caption) {
            $text = stemStudioText($caption, $remaining);
            $remaining -= mb_strlen($text);
            $clean['pictureKeyCaptions'][] = $text;
        }
    }
    // A teacher-only list of accepted letter sets for each select-all part.
    // Keep the printed key editable. The exporter checks both against the
    // current choices before transferring any machine-readable selection.
    $choiceSets = $item['choiceSets'] ?? [];
    if (!is_array($choiceSets)) throw new InvalidArgumentException(_('Check the worksheet answer choices.'));
    foreach ($choiceSets as $part => $sets) {
        if (!is_int($part) || $part < 0 || $part >= ($clean['wholeScoreParts'] ?? 100) ||
            !is_array($sets) || !array_is_list($sets) || !$sets) {
            throw new InvalidArgumentException(_('Check the worksheet answer choices.'));
        }
        foreach ($sets as $letters) {
            if (!is_string($letters) || !preg_match('/^[A-Z]{1,26}$/D', $letters) ||
                count(array_unique(str_split($letters))) !== strlen($letters)) {
                throw new InvalidArgumentException(_('Check the worksheet answer choices.'));
            }
        }
        $clean['choiceSets'][$part] = $sets;
    }
    $masks = stemWorksheetMasks($html, $item['masks'] ?? null);
    if ($masks) $clean['masks'] = $masks;
    return $clean;
}

function stemWorksheetLayout(array $item): array {
    $space = $item['space'] ?? 'lines';
    $lines = $item['lines'] ?? 0;
    if (!in_array($space, ['lines', 'blank', 'grid'], true) || !is_int($lines) || $lines < 0 || $lines > 20) {
        throw new InvalidArgumentException(_('Choose 0 to 20 lines of response space.'));
    }
    return ['heading' => stemStudioText($item['heading'] ?? '', 254), 'include' => ($item['include'] ?? true) === true,
        'space' => $space, 'lines' => $lines, 'pageBreak' => ($item['pageBreak'] ?? false) === true];
}

function stemStudioValidateWorksheet(array $sheet): array {
    $count = $sheet['versionCount'] ?? 1;
    if (!is_int($count) || $count < 1 || $count > 8) throw new InvalidArgumentException(_('Choose 1 to 8 worksheet versions.'));
    if (!is_array($sheet['questions'] ?? null) || !array_is_list($sheet['questions']) || count($sheet['questions']) > 150) {
        throw new InvalidArgumentException(_('Invalid worksheet question list.'));
    }
    $clean = ['title' => stemStudioText($sheet['title'] ?? '', 254, true),
        'directions' => stemStudioText($sheet['directions'] ?? '', 10000),
        'directionsHtml' => stemStudioWorksheetHtml(stemStudioText($sheet['directionsHtml'] ?? '', 60000), origin: 'file'),
        'endingHtml' => stemStudioWorksheetHtml(stemStudioText($sheet['endingHtml'] ?? '', 60000), origin: 'file'),
        'versionCount' => $count, 'questions' => []];
    foreach (['directions', 'ending'] as $section) {
        $field = $section . 'Pictures';
        $pictures = stemWorksheetStudentPictures($clean[$section . 'Html'], $sheet[$field] ?? []);
        if ($pictures) $clean[$field] = $pictures;
    }
    $seen = [];
    foreach ($sheet['questions'] as $item) {
        if (!is_array($item) || !is_string($item['id'] ?? null) || !preg_match('/^[a-f0-9]{16}$/D', $item['id']) || isset($seen[$item['id']])) {
            throw new InvalidArgumentException(_('Invalid worksheet question.'));
        }
        $seen[$item['id']] = true;
        $question = ['id' => $item['id']] + stemWorksheetContent($item) + stemWorksheetLayout($item);
        $variants = $item['versions'] ?? [];
        if (!is_array($variants) || !array_is_list($variants) || count($variants) !== $count - 1) {
            throw new InvalidArgumentException(_('One or more worksheet versions are missing.'));
        }
        foreach ($variants as $variant) {
            if (!is_array($variant)) throw new InvalidArgumentException(_('Check the worksheet versions.'));
            $question['versions'][] = stemWorksheetContent($variant);
        }
        $clean['questions'][] = $question;
    }
    $figures = $sheet['figures'] ?? [];
    if (!is_array($figures) || count($figures) > 150) throw new InvalidArgumentException(_('Invalid worksheet figure list.'));
    $bytes = 0;
    foreach (stemWorksheetReferences($clean) as $id) {
        $clean['figures'][$id] = stemStudioWorksheetFigure($id, $figures[$id]['data'] ?? null);
        $stock = $figures[$id]['stock'] ?? null;
        if (is_string($stock) && preg_match('/^[a-z0-9-]{1,90}$/D', $stock)) $clean['figures'][$id]['stock'] = $stock;
        $bytes += strlen($clean['figures'][$id]['data']);
        if ($bytes > 2000000) throw new InvalidArgumentException(_('The worksheet exceeds the embedded figure size limit.'));
    }
    return $clean;
}

function stemWorksheetReferences(array $sheet): array {
    $html = [$sheet['directionsHtml'], $sheet['endingHtml'] ?? ''];
    foreach ($sheet['questions'] as $question) {
        foreach ([$question, ...($question['versions'] ?? [])] as $item) {
            $html[] = $item['html'];
            $html[] = $item['context'];
        }
    }
    preg_match_all('/<img\b[^>]*\bsrc="#stem-worksheet-figure-([a-f0-9]{64})"/', implode('', $html), $matches);
    return array_unique($matches[1]);
}

// ECMAScript whitespace except CR and LF. A pasted heading can include
// nonbreaking spaces or a byte order mark, which PHP trim() leaves intact.
const STEM_WORKSHEET_KEY_SPACE = '[\x09\x0b\x0c\p{Z}\x{feff}]';

// Match numberedKeys() in the worksheet editor. Split only on a complete
// sequence of real headings. Text mentioning other parts stays verbatim.
function stemWorksheetKeySections(string $key, string $heading, int $count): array {
    $space = STEM_WORKSHEET_KEY_SPACE;
    preg_match_all('/^' . $space . '*' . $heading . '\./imu', $key, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $all = $aligned = [];
    foreach ($matches as $match) {
        $number = (int)($match[1][0] ?: $match[2][0]);
        if ($count && $number > $count) continue;
        [$text, $offset] = $match[0];
        if (!$all && preg_match('/[^\x09-\x0d\p{Z}\x{feff}]/u', substr($key, 0, $offset))) return [];
        if (!$all || !preg_match('/^' . $space . '/u', $text)) $aligned[] = [$number, $offset];
        $all[] = [$number, $offset];
    }
    if (!$all) return $count > 1 ? [] : [$key];
    foreach ([$all, $aligned] as $rows) {
        if (array_column($rows, 0) !== range(1, $count ?: count($rows))) continue;
        $parts = [];
        foreach ($rows as $i => [, $offset]) {
            $start = $i ? $offset : 0;
            $end = isset($rows[$i + 1]) ? $rows[$i + 1][1] - 1 : strlen($key);
            $parts[] = substr($key, $start, $end - $start);
        }
        return $parts;
    }
    return [];
}

// An older snapshot could encode an alternative separator as a selected
// option. Preserve each unambiguous part and leave the editable key intact.
function stemWorksheetTeacherKey(array $form, bool $reviewPictures = false): string {
    if (!empty($form['pictureKeyReview'])) return _('Teacher review');
    $key = $form['key'];
    // Only new snapshots have this count. They always transfer as a single
    // manually graded answer. Even a numbered explanation containing "B: or"
    // is teacher text, not a legacy list of automatic checkbox selections.
    if (isset($form['wholeScoreParts'])) return $key;
    $pad = STEM_WORKSHEET_KEY_SPACE . '*';
    $ambiguous = '/\n' . $pad . '([A-Z]):' . $pad . '(?:or|' . preg_quote(_('or'), '/') . ')' . $pad . '(?=\n)/iu';
    if (!str_contains($form['html'], 'role="group"') || !preg_match_all($ambiguous, $key, $matches)) return $key;

    // A written answer can contain those same lines. Associate only real
    // select-all lists with the part headings or native end markers.
    $label = str_replace('%d', '([1-9]\d*)', preg_quote(_('Part %d'), '/'));
    $heading = '(?:' . $label . '|Part ([1-9]\d*))';
    $xp = new DOMXPath(stemWorksheetDom($form['html']));
    // Only a teacher exporter with a confirmation step can resolve a
    // caption that looks like a separator. It must check every letter
    // and caption against a single top-level list before asking.
    if ($reviewPictures && count($form['parts']) <= 1 &&
        $xp->query('//*[@role="group" or @role="radiogroup"]')->length === 1) {
        $pictured = [];
        foreach ($xp->query('//*[@role="group"]/*[self::ol or self::ul]/li') as $i => $option) {
            if ($option->getElementsByTagName('img')->length) $pictured[] = chr(65 + $i);
        }
        if (!array_diff($matches[1], $pictured)) return $key;
    }
    $select = [];
    $part = 0;
    foreach ($xp->query('//*[@role="group"][ol or ul] | //*[@class="afterquestion"] | ' .
        '//*[@class="question"]/*[self::strong or self::b]') as $node) {
        if ($node->getAttribute('role') === 'group') $select[$part] = true;
        elseif ($node->getAttribute('class') === 'afterquestion') ++$part;
        elseif (preg_match('/^' . $heading . '$/iu', trim($node->textContent), $match)) {
            $part = (int)($match[1] ?: $match[2]) - 1;
        }
    }
    $parts = stemWorksheetKeySections($key, $heading, count($form['parts']));
    if (!$parts) return $key;
    foreach ($parts as $part => $text) {
        if (isset($select[$part]) && empty($form['choiceSets'][$part]) && preg_match($ambiguous, $text)) {
            $prefix = count($parts) > 1 ? sprintf(_('Part %d'), $part + 1) . '. ' : '';
            $parts[$part] = $prefix . _('Teacher review');
        }
    }
    return implode("\n", $parts);
}

// A fresh allowlist, not a clone of the teacher record. No internal description,
// question ID, code, source, unselected version, rubric or key goes to students.
function stemWorksheetOutput(array $sheet, string $output, int $version, bool $reviewPictures = false): array {
    if ($version < 0 || $version >= $sheet['versionCount']) throw new InvalidArgumentException(_('Choose a valid worksheet version.'));
    $key = $output === 'key' || $output === 'vershion';
    $out = ['title' => $sheet['title'], 'directions' => $sheet['directions'], 'directionsHtml' => $sheet['directionsHtml'],
        'endingHtml' => $sheet['endingHtml'], 'label' => $sheet['versionCount'] > 1 ? chr(65 + $version) : '', 'questions' => []];
    $instructions = $out['directionsHtml'] . $out['endingHtml'];
    if (str_contains($instructions, 'worksheet-missing-figure')) throw new InvalidArgumentException(_('Edit the directions to replace a missing figure.'));
    if (str_contains($instructions, 'worksheet-unsupported')) throw new InvalidArgumentException(_('Replace the interactive or styled directions with printable instructions.'));
    foreach ($sheet['questions'] as $index => $question) {
        if (!$question['include']) continue;
        $form = $version ? $question['versions'][$version - 1] : $question;
        if ($form['issue'] || str_contains($form['context'], 'worksheet-missing-figure') ||
            str_contains($form['context'], 'worksheet-unsupported')) {
            throw new InvalidArgumentException(sprintf(_('Question %d needs a paper version. Edit it or leave it out before exporting.'), $index + 1));
        }
        $item = ['heading' => $question['heading'], 'space' => $question['space'], 'lines' => $question['lines'],
            'pageBreak' => $question['pageBreak'], 'points' => $form['points'], 'parts' => array_map('floatval', $form['parts']),
            'html' => $form['html'], 'context' => $form['context']];
        if (isset($form['wholeScoreParts'])) $item['wholeScoreParts'] = $form['wholeScoreParts'];
        // Identical four-place values can also come from very close
        // weights. Flag the rounding without inferring a grading rule.
        $parts = $item['parts'];
        if (count($parts) > 1 && min($parts) === max($parts) &&
            round($item['points'] / count($parts), 4) === $parts[0] &&
            abs(array_sum($parts) - $item['points']) > 1e-8) {
            $item['roundedParts'] = true;
        }
        // Used only to erase the original label during image composition.
        if (!empty($form['masks'])) $item['masks'] = $form['masks'];
        if ($key) $item['key'] = stemWorksheetTeacherKey($form, $output === 'vershion' && $reviewPictures);
        if ($output === 'vershion') {
            if (!empty($form['pictureKeyReview'])) $item['pictureKeyReview'] = true;
            elseif (!empty($form['choiceSets'])) $item['choiceSets'] = $form['choiceSets'];
            $item['id'] = $question['id'];
            $item['title'] = $item['heading'];
        }
        $out['questions'][] = $item;
    }
    if (!$out['questions']) throw new InvalidArgumentException(_('Choose at least one question to export.'));
    $refs = stemWorksheetReferences($out);
    foreach ($refs as $id) {
        $out['figures'][$id] = array_intersect_key($sheet['figures'][$id], ['mimeType' => true, 'data' => true]);
    }
    return stemStudioWorksheetWithTex($out, $key);
}

function stemWorksheetSource(PDO $db, int $cid, int $aid, array $body, bool $canGradeAxes, string $name,
    ?array &$drawings = null, ?array &$blankPlots = null): array {
    $version = $body['version'] ?? 0;
    $count = $body['versionCount'] ?? 1;
    if (!is_int($version) || !is_int($count) || $version < 0 || $count < 1 || $version + $count > 8) {
        throw new InvalidArgumentException(_('Choose 1 to 8 worksheet versions.'));
    }
    $source = $body['source'] ?? 'assessment';
    if ($source !== 'assessment' && ($source !== 'draft' || !is_array($body['draft'] ?? null))) {
        throw new InvalidArgumentException(_('Choose an assignment or current draft.'));
    }
    // Imported control and prompt dependencies are resolved by the engine
    // during rendering. Keep their reads in the same snapshot as the assignment.
    $ownTransaction = $source === 'assessment' && !$db->inTransaction();
    if ($ownTransaction) {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->beginTransaction();
    }
    try {
        $snapshot = $source === 'assessment' ? stemWorksheetAssessment($db, $cid, $aid) : null;
        $sheet = stemWorksheetForms($db, $cid, $aid, $body['draft'] ?? [], $canGradeAxes, $name, $snapshot, $version, $count, $drawings,
            ($body['checkPlotLabels'] ?? false) === true, $blankPlots);
        if ($ownTransaction) $db->commit();
    } catch (Throwable $e) {
        if ($ownTransaction && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return stemStudioValidateWorksheet($sheet);
}

function stemWorksheetForms(PDO $db, int $cid, int $aid, array $draft, bool $canGradeAxes, string $name,
    ?AssessInfo $snapshot, int $version, int $count, ?array &$drawings = null, bool $checkPlotLabels = false,
    ?array &$blankPlots = null): array {
    $remaining = 2000000;
    for ($i = 0; $i < $count; $i++) {
        $collect = $drawings !== null && count($drawings) < 150 && $remaining > 0;
        $form = $snapshot ? stemStudioWorksheetSeed($db, $cid, $aid, $version + $i, $snapshot, $collect, $blankPlots !== null) :
            stemWorksheetDraft($db, $draft, $canGradeAxes, $version + $i, $name, $collect, $blankPlots !== null);
        if ($blankPlots !== null) foreach ($form['questions'] as $slot => $item) {
            if (!isset($item['pendingBlankPlot'])) continue;
            unset($form['questions'][$slot]['pendingBlankPlot']);
            // The editor counts unique images, not positions. Multiple
            // questions and versions may share a single paper scale.
            $blankPlots[] = ['slot' => $slot, 'version' => $i] + $item['pendingBlankPlot'];
        }
        // Separate temporary drawings before validating or caching the forms.
        // The ordinary worksheet remains safe if a client ignores the extra data.
        if ($collect) foreach ($form['questions'] as $slot => $item) {
            if (!isset($item['pendingDrawing'])) continue;
            unset($form['questions'][$slot]['pendingDrawing']);
            if (isset($item['pendingDrawing']['pointPlot']) && !$checkPlotLabels) continue;
            $entry = ['slot' => $slot, 'version' => $i] + $item['pendingDrawing'];
            $size = strlen(json_encode($entry, JSON_THROW_ON_ERROR));
            if (count($drawings) >= 150 || $size > $remaining) continue;
            $remaining -= $size;
            $drawings[] = $entry;
        }
        if (!$i) {
            $sheet = $form;
            $sheet['versionCount'] = $count;
        } else {
            if (count($form['questions']) !== count($sheet['questions'])) {
                throw new InvalidArgumentException(_('These versions do not have the same number of question positions.'));
            }
            foreach ($form['questions'] as $slot => $question) $sheet['questions'][$slot]['versions'][] = $question;
        }
    }
    return $sheet;
}

function stemWorksheetCheck(array $worksheet, array $body): array {
    $output = $body['output'] ?? 'json';
    if ($output === 'json') return $worksheet;
    if (!in_array($output, ['print', 'docx', 'key', 'vershion'], true) || !is_int($body['version'] ?? 0)) {
        throw new InvalidArgumentException(_('Choose a valid worksheet output.'));
    }
    return stemWorksheetOutput($worksheet, $output, $body['version'] ?? 0, ($body['reviewPictureChoices'] ?? false) === true);
}
