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
        $gradeSpacing = $get('gradeaxes') === '1';
        $gradeBounds = $get('gradebounds') === '1';
        if (($gradeSpacing || $gradeBounds) && !$canGradeAxes) {
            throw new InvalidArgumentException(_('Use a homework-style assessment to grade axis bounds or spacing.'));
        }
        return buildQuickTrigQuestion($wave, $amplitude, $midline, $gradeSpacing, $gradeBounds);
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
    } else if ($type === 'choices' || $type === 'multans') {
        $correctFields = $type === 'multans' ? ['correct', 'correct2', 'correct3'] : ['correct'];
        $nonempty = static function ($choice) { return $choice !== ''; };
        $correct = array_values(array_filter(array_map($get, $correctFields), $nonempty));
        $choices = array_values(array_filter(
            array_merge($correct, array_map($get, ['wrong1', 'wrong2', 'wrong3'])), $nonempty
        ));
        if (count($correct) < ($type === 'multans' ? 2 : 1) || count($choices) <= count($correct) ||
            count(array_unique($choices)) !== count($choices) || max(array_map('mb_strlen', $choices)) > 250
        ) {
            throw new InvalidArgumentException($type === 'multans'
                ? _('Enter at least two correct answers and one distractor. Each option must be distinct and up to 250 characters.')
                : _('Enter a correct answer and at least one distinct distractor, up to 250 characters each.'));
        }
        $control = '$questions = ' . json_encode(array_map($plain, $choices), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($type === 'multans') {
            $control .= "\n" . '$answers = "' . implode(',', array_keys($correct)) . '"' . "\n" . '$scoremethod = "allornothing"';
        } else {
            $control .= "\n" . '$answer = 0';
        }
    } else if ($type === 'matching') {
        $items = [];
        $matches = [];
        for ($i = 1; $i <= 4; $i++) {
            $item = $get('item' . $i);
            $match = $get('match' . $i);
            if ($item === '' && $match === '') {
                continue;
            }
            if ($item === '' || $match === '' || mb_strlen($item) > 250 || mb_strlen($match) > 250) {
                throw new InvalidArgumentException(_('Fill in both sides of each matching pair, up to 250 characters per side.'));
            }
            $items[] = $item;
            $matches[] = $match;
        }
        if (count($items) < 2 || count(array_unique($items)) !== count($items) || count(array_unique($matches)) !== count($matches)) {
            throw new InvalidArgumentException(_('Enter at least two matching pairs with distinct items and distinct answers.'));
        }
        $control = '$questions = ' . json_encode(array_map($plain, $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n" . '$answers = ' . json_encode(array_map($plain, $matches), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n" . '$displayformat = "select"';
    } else {
        throw new InvalidArgumentException(_('Choose a question type.'));
    }
    return ['description' => $description, 'type' => $type, 'control' => $control, 'text' => $text];
}

function buildQuickTrigQuestion(string $wave, int $amplitude, int $midline, bool $gradeSpacing, bool $gradeBounds): array {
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
    if (!$gradeSpacing && !$gradeBounds) {
        return [
            'description' => $description, 'type' => 'draw',
            'control' => implode("\n", [
                '$grid = "-pi/2,5*pi/2,-' . $ylim . ',' . $ylim . ',pi/2,1,600,300"',
                '$snaptogrid = "pi/2:1"',
                '$answerformat = "twopoint,dot"',
                '$answers = ' . $answers,
            ]),
            'text' => $plot . "\n\n" . '$answerbox',
        ];
    }

    $minimum = $midline - $amplitude;
    $maximum = $midline + $amplitude;
    $yLower = $minimum - 1;
    $yUpper = $maximum + 1;
    $defaultYStep = $amplitude / 2;
    $parts = [];
    if ($gradeBounds) {
        $tooLow = $minimum - 2;
        $tooHigh = $maximum + 2;
        $parts['xbounds'] = [
            _('Horizontal bounds with `pi/2` of room on each side of the interval from `0` to `2pi`'),
            ['[−π, 5π/2]', '[−π/2, 5π/2]', '[−π/2, 3π]'], ['-pi,5*pi/2', '-pi/2,5*pi/2', '-pi/2,3*pi'], 1,
        ];
        $parts['ybounds'] = [
            _('Vertical bounds with one unit below the minimum and one unit above the maximum'),
            ["[$yLower, $tooHigh]", "[$tooLow, $yUpper]", "[$yLower, $yUpper]"],
            ["$yLower,$tooHigh", "$tooLow,$yUpper", "$yLower,$yUpper"], 2,
        ];
    }
    if ($gradeSpacing) {
        $ysteps = array_map('strval', [$amplitude / 4, $defaultYStep, $amplitude]);
        $parts['xstep'] = [
            _('Horizontal tick spacing for four equal intervals from `0` to `2pi`'),
            ['π/4', 'π/2', 'π'], ['pi/4', 'pi/2', 'pi'], 1,
        ];
        $parts['ystep'] = [_('Vertical tick spacing for four equal intervals from the minimum to the maximum'), $ysteps, $ysteps, 1];
    }

    $plotPart = count($parts);
    $control = [
        '$anstypes = "' . str_repeat('choices,', $plotPart) . 'draw"',
        '$answeights = ' . json_encode(array_merge(array_fill(0, $plotPart, 30 / $plotPart), [70])),
        '$xbounds = "-pi/2,5*pi/2"',
        '$ybounds = "-' . $ylim . ',' . $ylim . '"',
        '$xstep = "pi/2"',
        '$ystep = "' . $defaultYStep . '"',
    ];
    $text = [sprintf(_('Set up the graph for `%s`.'), $equation)];
    $i = 0;
    foreach ($parts as $variable => [$prompt, $labels, $values, $correct]) {
        $control[] = '$questions[' . $i . '] = ' . json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $control[] = '$answer[' . $i . '] = ' . $correct;
        $control[] = '$displayformat[' . $i . '] = "select"';
        $control[] = '$noshuffle[' . $i . '] = "all"';
        $control[] = '$gridchoices = ' . json_encode($values, JSON_UNESCAPED_SLASHES);
        $control[] = '$selection = getstuans($stuanswers,$thisq,' . $i . ')';
        $control[] = 'if ($selection === null || $selection < 0 || $selection > 2) { $selection = ' . $correct . ' }';
        $control[] = '$' . $variable . ' = $gridchoices[$selection]';
        $text[] = $prompt . ' $answerbox[' . $i . ']';
        $i++;
    }
    $control[] = '$grid[' . $plotPart . '] = "$xbounds,$ybounds,$xstep,$ystep,600,300"';
    $control[] = '$snaptogrid[' . $plotPart . '] = "pi/4:0.5"';
    $control[] = '$answerformat[' . $plotPart . '] = "twopoint,dot"';
    $control[] = '$answers[' . $plotPart . '] = ' . $answers;
    array_push($text, '///', $plot, '$answerbox[' . $plotPart . ']');
    return ['description' => $description, 'type' => 'multipart', 'control' => implode("\n", $control), 'text' => implode("\n\n", $text)];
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
