<?php
// Older saved conversions have the generated unit instruction but no marker.
// Leave teacher-authored formats and ordinary numeric fields on native grading.
function stemStudioScientificInput(array $item,array $part): bool {
    if (empty($item['worksheetImport']) || ($part['type']??'')!=='number' ||
        ($part['units']??'')!=='' || ($part['sigfigs']??'')!=='' ||
        !preg_match('/[eE][+-]?\d+$/D',(string)($part['number']??''))) return false;
    $prompt=($item['prompt']??'')."\n".$part['prompt'];
    if (stemStudioNumberNeedsNotation($prompt) || preg_match('/\b(?:scientific notation|standard form|decimal (?:places?|notation|form))\b/iu',$prompt)) return false;
    return ($part['scientificInput']??false)===true ||
        preg_match('~^\h*[a-h][.)]\h+.+ Enter the number in (?:g|mol|moles?|molecules?|formula units?|atoms?|g/mol|amu)\.$~iuD',$part['prompt']);
}

function stemStudioQuantityHint(array &$question,int $i): void {
    $box='$answerbox['.$i.']';
    $hint=_('Enter a number without units. For example, 0.0024, 2.4e-3 or 2.4 × 10^-3.');
    $question['text']=str_replace($box,'<small>'.encodeQuickQuestionText($hint).'</small><br>'.$box,$question['text']);
}

// With no authored tolerance, retain the ordinary relative default.
function stemStudioRelativeLimit(float $key): float {
    $epsilon=$key==0 ? 1E-12 : min(1,abs($key))*1E-12;
    return $key==0 ? .0015/1000+$epsilon : (abs($key)+$epsilon)*(.0015+1E-12);
}

// Preserve the key and the tolerance as decimal strings. A comparison
// against a float or a rounded key can erase the last significant digit.
function stemStudioQuantityArguments(array $part, bool $scientific): string {
    $key=trim((string)$part['number']);
    $tolerance=trim((string)$part['tolerance']);
    return quoteQuickQuestionString($key).','.quoteQuickQuestionString($tolerance).','.
        ($scientific?'"scientific"':'"number"');
}

// A native conditional question has one score across all submitted answer boxes.
// The normal multipart builder has already validated and escaped the prompts.
function stemStudioBestOfQuestion(array $item, array $question): array {
    $parts = $item['parts'];
    $count = count($parts);
    $required = $item['bestOf'];
    if ($count > 6 || !is_int($required) || $required < 1 || $required >= $count || !empty($item['variants'])) {
        throw new InvalidArgumentException(_('Choose how many correct parts earn full credit or restore individual point weights.'));
    }
    $control = ['$anstypes = "' . implode(',', array_fill(0, $count, 'number')) . '"', '$hits = 0'];
    $keys = [];
    foreach ($parts as $i => $part) {
        if ($part['type'] !== 'number' || ($part['units'] ?? '') !== '' || ($part['sigfigs'] ?? '') !== '') {
            throw new InvalidArgumentException(_('Best-of grading supports numeric answers with absolute tolerances. Put units in the prompt or restore individual point weights.'));
        }
        $key = filter_var($part['number'] ?? '', FILTER_VALIDATE_FLOAT);
        if (!empty($item['worksheetImport'])) {
            require_once __DIR__.'/worksheetprecision.php';
            $part['tolerance'] = stemStudioImportTolerance($item,$part,true);
        }
        $rawTolerance = $part['tolerance'] ?? '';
        $tol = $rawTolerance === '' ? 0 : filter_var($rawTolerance, FILTER_VALIDATE_FLOAT);
        if ($key === false || !is_finite($key) || $tol === false || !is_finite($tol) || $tol < 0) {
            throw new InvalidArgumentException(sprintf(_('Check the number and tolerance for part %d.'), $i + 1));
        }
        $value = $rawTolerance==='' ? json_encode($key) : trim((string)$part['number']);
        $keys[] = ($i + 1) . '. ' . $value;
        $limit = stemStudioRelativeLimit($key);
        if (!is_finite($limit) || $limit <= 0) {
            throw new InvalidArgumentException(sprintf(_('Check the number and tolerance for part %d.'), $i + 1));
        }
        if (isset($part['pin'])) $control[] = '$answerboxsize['.$i.'] = 5';
        if ($i===0) $control[]='loadlibrary("stemstudioquantity")';
        $scientific=stemStudioScientificInput($item,$part);
        if ($rawTolerance!=='') $args=stemStudioQuantityArguments($part,$scientific);
        elseif ($scientific) $args=$value.','.json_encode($limit);
        else $args=quoteQuickQuestionString($value).','.quoteQuickQuestionString(json_encode($limit)).',"relative"';
        $control[]='$hits = $hits + stemstudioquantityscore(getstuans($stuanswers,$thisq,'.$i.'),'.$args.')';
        if ($scientific) stemStudioQuantityHint($question,$i);
    }
    $control[] = '$answer = min(1,$hits/'.$required.')';
    $control[] = '$showanswer = ' . quoteQuickQuestionString(implode(' · ', $keys));
    $question['type'] = 'conditional';
    $question['control'] = implode("\n", $control);
    $rule = sprintf(_('Get any %1$d of %2$d parts correct for full credit. Each correct answer earns an equal share. You can leave the others blank or try them without losing credit. Enter numbers only. For scientific notation, use a format like 2.4e-6.'), $required, $count);
    $question['text'] = '<p><strong>'.encodeQuickQuestionText($rule).'</strong></p>' . "\n" . $question['text'];
    return $question;
}

function stemStudioCheckBestOf(PDO $db, array $item, array $question): int {
    $post = $_POST;
    $answers = [];
    foreach ($item['parts'] as $i=>$part) $answers['qn'.(1000+$i)] = $part['number'];
    try {
        // Each part must earn its share on its own, even the last optional one.
        $attempts = array_chunk($answers, 1, true);
        $attempts[] = [];
        $attempts[] = array_slice($answers, 0, $item['bestOf'], true);
        $attempts[] = $answers;
        foreach ($attempts as $submitted) {
            $_POST = $submitted;
            $score = stemStudioStandalone($db, $question, 7, true)->scoreQuestion(0);
            $expected = round(min(1, count($submitted) / $item['bestOf']), 3);
            if (!empty($score['errors']) || abs(($score['raw'][0] ?? -1) - $expected) > .00001) {
                throw new InvalidArgumentException(_('The optional parts did not score as expected. Check the answers and grading rule.'));
            }
        }
    } finally {
        $_POST = $post;
    }
    return count($answers);
}
