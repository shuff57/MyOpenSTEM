<?php

// Build ordinary IMathAS questions from the structured assignment form.
function buildQuickAssessmentQuestion(array $fields, bool $canGradeAxes): array {
    $get = static function (string $key) use ($fields): string {
        return is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
    };
    $plain = static function (string $text): string {
        return strtr(Sanitize::encodeStringForDisplay($text), [
            '\\' => '&#92;', '$' => '&#36;', '[' => '&#91;',
        ]);
    };
    $type = $get('type');
    if ($type === 'trig') {
        $wave = $get('wave');
        $amplitude = filter_var($get('amplitude'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $midline = filter_var($get('midline'), FILTER_VALIDATE_INT, ['options' => ['min_range' => -5, 'max_range' => 5]]);
        if (!in_array($wave, ['sin', 'cos'], true) || $amplitude === false || $midline === false) {
            throw new InvalidArgumentException(_('Choose sine or cosine, an integer amplitude from 1 to 5, and an integer midline from -5 to 5.'));
        }
        $gradeAxes = $get('gradeaxes') === '1';
        if ($gradeAxes && !$canGradeAxes) {
            throw new InvalidArgumentException(_('Use a homework-style assessment to grade the axis spacing.'));
        }
        return buildQuickTrigQuestion($wave, $amplitude, $midline, $gradeAxes);
    }

    $prompt = $get('prompt');
    if ($prompt === '' || mb_strlen($prompt) > 2000) {
        throw new InvalidArgumentException(_('Enter a question prompt of up to 2,000 characters.'));
    }
    $description = mb_substr(Sanitize::stripHtmlTags($prompt), 0, 254);
    $text = nl2br($plain($prompt), false) . "\n\n" . '$answerbox';
    if ($type === 'number') {
        $answer = filter_var($get('number'), FILTER_VALIDATE_FLOAT);
        if ($answer === false || !is_finite($answer)) {
            throw new InvalidArgumentException(_('Enter a valid number for the answer.'));
        }
        $control = '$answer = ' . json_encode($answer);
    } else if ($type === 'choices') {
        $choices = array_values(array_filter(
            array_map($get, ['correct', 'wrong1', 'wrong2', 'wrong3']),
            static function ($choice) { return $choice !== ''; }
        ));
        if ($get('correct') === '' || count($choices) < 2 || count(array_unique($choices)) !== count($choices) ||
            max(array_map('mb_strlen', $choices)) > 250
        ) {
            throw new InvalidArgumentException(_('Enter a correct answer and at least one distinct distractor, up to 250 characters each.'));
        }
        $control = '$questions = ' . json_encode(array_map($plain, $choices), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n" . '$answer = 0';
    } else {
        throw new InvalidArgumentException(_('Choose a question type.'));
    }
    return ['description' => $description, 'type' => $type, 'control' => $control, 'text' => $text];
}

function buildQuickTrigQuestion(string $wave, int $amplitude, int $midline, bool $gradeAxes): array {
    $equation = 'y=' . ($amplitude === 1 ? '' : $amplitude) . $wave . '(x)';
    $equation .= $midline > 0 ? '+' . $midline : ($midline < 0 ? (string) $midline : '');
    $description = sprintf(_('Graph %s in radians'), $equation);
    $plot = sprintf(_('Plot the five key points of `%s` from `0` to `2pi`.'), $equation);
    $xs = ['0', 'pi/2', 'pi', '3*pi/2', '2*pi'];
    $ys = $wave === 'cos' ? [1, 0, -1, 0, 1] : [0, 1, 0, -1, 0];
    $answers = [];
    foreach ($ys as $i => $y) {
        $answers[] = $xs[$i] . ',' . ($midline + $amplitude * $y);
    }
    $answers = json_encode($answers, JSON_UNESCAPED_SLASHES);
    $ylim = $amplitude + abs($midline) + 1;
    $bounds = "-pi/2,5*pi/2,-$ylim,$ylim";
    if (!$gradeAxes) {
        return [
            'description' => $description, 'type' => 'draw',
            'control' => implode("\n", [
                '$grid = "' . $bounds . ',pi/2,1,600,300"',
                '$snaptogrid = "pi/2:1"',
                '$answerformat = "twopoint,dot"',
                '$answers = ' . $answers,
            ]),
            'text' => $plot . "\n\n" . '$answerbox',
        ];
    }

    $control = implode("\n", [
        '$anstypes = "choices,choices,draw"',
        '$answeights = [15,15,70]',
        '$questions[0] = ["π/4","π/2","π"]',
        '$questions[1] = ' . json_encode(array_map('strval', [$amplitude / 4, $amplitude / 2, $amplitude])),
        '$answer[0] = 1',
        '$answer[1] = 1',
        '$displayformat[0] = "select"',
        '$displayformat[1] = "select"',
        '$noshuffle[0] = "all"',
        '$noshuffle[1] = "all"',
        '$xsteps = ["pi/4","pi/2","pi"]',
        '$xi = getstuans($stuanswers,$thisq,0)',
        '$yi = getstuans($stuanswers,$thisq,1)',
        '$xstep = $xsteps[1]',
        '$ystep = $questions[1][1]',
        'if ($xi !== null && $xi >= 0 && $xi <= 2) { $xstep = $xsteps[$xi] }',
        'if ($yi !== null && $yi >= 0 && $yi <= 2) { $ystep = $questions[1][$yi] }',
        '$grid[2] = "' . $bounds . ',$xstep,$ystep,600,300"',
        '$snaptogrid[2] = "pi/4:0.5"',
        '$answerformat[2] = "twopoint,dot"',
        '$answers[2] = ' . $answers,
    ]);
    $text = sprintf(_('Set the axis spacing for `%s`.'), $equation) . "\n\n" .
        _('Horizontal tick spacing for four equal intervals from `0` to `2pi`') . ' $answerbox[0]' . "\n\n" .
        _('Vertical tick spacing for four equal intervals from the minimum to the maximum') . ' $answerbox[1]' .
        "\n\n///\n\n" . $plot . "\n\n" . '$answerbox[2]';
    return ['description' => $description, 'type' => 'multipart', 'control' => $control, 'text' => $text];
}

function insertQuickAssessmentQuestion(PDO $db, int $userid, array $question): int {
    [$fraction, $seconds] = explode(' ', microtime());
    $uniqueid = $seconds . substr($fraction, 2, 6);
    $author = $db->prepare('SELECT CONCAT(LastName, ",", FirstName) FROM imas_users WHERE id=?');
    $author->execute([$userid]);
    $stmt = $db->prepare("INSERT INTO imas_questionset
        (uniqueid, adddate, lastmoddate, description, ownerid, author, userights,
         qtype, control, qtext, qcontrol, answer, solution, extref, ancestors, ancestorauthors, otherattribution, isrand)
        VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, '', '', '', '', '', '', '', 0)");
    $stmt->execute([$uniqueid, $seconds, $seconds, $question['description'], $userid, $author->fetchColumn(),
        $question['type'], $question['control'], $question['text']]);
    $id = (int) $db->lastInsertId();
    $stmt = $db->prepare('INSERT INTO imas_library_items (libid, qsetid, ownerid, lastmoddate) VALUES (0, ?, ?, ?)');
    $stmt->execute([$id, $userid, $seconds]);
    return $id;
}
