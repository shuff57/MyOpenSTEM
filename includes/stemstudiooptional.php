<?php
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
        $rawTolerance = $part['tolerance'] ?? '';
        $tol = $rawTolerance === '' ? 0 : filter_var($rawTolerance, FILTER_VALIDATE_FLOAT);
        if ($key === false || !is_finite($key) || $tol === false || !is_finite($tol) || $tol < 0) {
            throw new InvalidArgumentException(sprintf(_('Check the number and tolerance for part %d.'), $i + 1));
        }
        $value = json_encode($key);
        $keys[] = ($i + 1) . '. ' . $value;
        // Follow NumberScorePart's default relative tolerance and its special case at zero.
        $epsilon = $key == 0 ? 1E-12 : min(1,abs($key))*1E-12;
        if ($rawTolerance === '') {
            $limit = $key == 0 ? .0015/1000 + $epsilon : (abs($key)+$epsilon)*(.0015+1E-12);
        } else {
            // A subtraction at a rounding boundary can lose precision for large quantities.
            $limit = $tol + max($epsilon, $tol > 0 ? abs($key)*PHP_FLOAT_EPSILON : 0);
        }
        if (!is_finite($limit) || $limit <= 0) {
            throw new InvalidArgumentException(sprintf(_('Check the number and tolerance for part %d.'), $i + 1));
        }
        if (isset($part['pin'])) $control[] = '$answerboxsize['.$i.'] = 5';
        // An untouched field must never count as zero.
        $control[] = 'if (stuansready($stuanswers,$thisq,'.$i.',$anstypes,"checknumeric")) {';
        $control[] = '    if (abs(getstuans($stuanswers,$thisq,'.$i.') - ('.$value.')) < '.json_encode($limit).') {';
        $control[] = '        $hits = $hits + 1';
        $control[] = '    }';
        $control[] = '}';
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
