<?php
require_once __DIR__.'/worksheettable.php';

require_once __DIR__ . '/questionpartpoints.php';

// Build ordinary IMathAS questions from the structured assignment form.
function buildQuickAssessmentQuestion(array $fields, bool $canGradeAxes): array {
    $get = static function (string $key) use ($fields): string {
        return is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
    };
    $type = $get('type');
    if ($type === 'multipart') {
        return buildQuickMultipartQuestion($fields);
    }
    if ($type !== 'trig') {
        return buildQuickQuestionPart($fields);
    }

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

function encodeQuickQuestionText(string $text): string {
    return strtr(Sanitize::encodeStringForDisplay($text), [
        '\\' => '&#92;', '$' => '&#36;', '[' => '&#91;',
    ]);
}

// Studio can give each label on a single diagram its own graded field.
// The diagram itself is validated and rendered by stemStudioFigureHtml.
// A worksheet task can print up to 12 labelled text blanks (Formula, Molar
// mass, Mass of N, %N ...). Allow 12 written parts; other mixes keep 8.
function studioMultipartPartLimit(array $fields): int {
    if (($fields['type'] ?? '') !== 'multipart' || array_key_exists('bestOf', $fields) ||
        !is_array($fields['parts'] ?? null)) {
        return 8;
    }
    $text = true;
    foreach ($fields['parts'] as $part) {
        if (!in_array($part['type'] ?? '', ['essay', 'string'], true)) $text = false;
    }
    if (!isset($fields['diagram']['id'])) return $text ? 12 : 8;
    foreach ($fields['parts'] as $part) {
        if (($part['type'] ?? '') === 'string') continue;
        // One label of a long set may lack a key and be graded by the
        // teacher. It stays a plain one-blank slot listed under the picture.
        if (($part['type'] ?? '') !== 'essay' || isset($part['pin']) || !is_string($part['prompt'] ?? null) ||
            preg_match_all('/_{2,}|\[blank\]/iu', $part['prompt']) !== 1) return $text ? 12 : 8;
    }
    return 26;
}

function buildQuickMultipartQuestion(array $fields, bool $studio = false, ?array &$partText = null): array {
    $parts = $fields['parts'] ?? null;
    $limit = $studio ? studioMultipartPartLimit($fields) : 6;
    if (!is_array($parts) || count($parts) < 2 || count($parts) > $limit) {
        if ($limit === 26) throw new InvalidArgumentException(_('Add two to 26 labels to the diagram.'));
        throw new InvalidArgumentException(!$studio ? _('Add two to six parts to the question.') : ($limit === 12 ? _('Add two to 12 parts to the question.') : _('Add two to eight parts to the question.')));
    }
    $intro = is_string($fields['multipartintro'] ?? null) ? trim($fields['multipartintro']) : '';
    if (mb_strlen($intro) > 2000) {
        throw new InvalidArgumentException(_('Enter shared instructions of up to 2,000 characters.'));
    }
    $description = mb_substr(Sanitize::stripHtmlTags($intro), 0, 254);
    $text = $intro === '' ? [] : [stemStudioWorksheetTableText($intro,($fields['worksheetTable']??false)===true)];
    $types = [];
    $control = [];
    $customPoints = ($fields['custompartpoints'] ?? '') === '1';
    $partPoints = [];
    foreach (array_values($parts) as $index => $part) {
        $label = sprintf(_('Part %d'), $index + 1);
        if (!is_array($part)) {
            throw new InvalidArgumentException(_('Enter a prompt and answer for each part.'));
        }
        try {
            if ($studio && ($fields['worksheetTable'] ?? false) === true) $part['worksheetTable'] = true;
            $question = buildQuickQuestionPart($part, $index, $studio);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException($label . '. ' . $e->getMessage());
        }
        if ($index === 0 && $description === '') {
            $description = $question['description'];
        }
        if ($customPoints) {
            $partPoints[] = $part['points'] ?? '';
        }
        $types[] = $question['type'];
        $control[] = $question['control'];
        // Studio can position a subset of fields on a drawing. Preserve the
        // compiled prompts, native placeholders and directions without parsing HTML.
        if ($partText !== null) $partText[$index] = $question['text'];
        $location = $studio && !empty($part['worksheetNumberBlank']) ? questionPartPointsMarker($index) : '';
        $text[] = '<strong>' . Sanitize::encodeStringForDisplay($label) . '</strong>' . $location . '<br>' . $question['text'];
    }
    $question = [
        'description' => $description,
        'type' => 'multipart',
        'control' => '$anstypes = "' . implode(',', $types) . '"' . "\n" . implode("\n", $control),
        'text' => str_replace('///', '&#47;&#47;&#47;', implode("\n\n", $text)),
    ];
    if ($customPoints) {
        [$weights, $question['points']] = parseQuestionPartPoints($partPoints);
        $question['control'] .= "\n" . '$answeights = ' . json_encode($weights);
    }
    return $question;
}

// Only replace one ordinary writing space. A table needs cell addresses and
// an input inside a math expression can disappear when the math is rendered.
function quickWorksheetNumberPieces(string $prompt): ?array {
    require_once __DIR__ . '/worksheetblanks.php';
    [$prompt,$active]=stemStudioWorksheetSlotText($prompt);
    if (str_contains($active,'|') || preg_match_all(STEM_STUDIO_BLANK,$active,$matches,PREG_OFFSET_CAPTURE)!==1) return null;
    [$marker,$offset]=$matches[0][0];
    $left=substr($prompt,0,$offset);
    $right=substr($prompt,$offset+strlen($marker));
    if (str_ends_with($left, '\\') || substr_count($left, '`') % 2 ||
        substr_count($left, '\(') !== substr_count($left, '\)') ||
        substr_count($left, '\[') !== substr_count($left, '\]') ||
        (substr_count($left, '$') % 2 && str_contains($right, '$')) ||
        (preg_match('/[\pL\pN]$/uD', $left) && preg_match('/^[\pL\pN]/u', $right))) return null;
    return [$left, $right];
}

function buildQuickQuestionPart(array $fields, ?int $partNumber = null, bool $studio = false): array {
    $get = static function (string $key) use ($fields): string {
        return is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
    };
    $type = $get('type');
    $prompt = $get('prompt');
    if ($prompt === '' || mb_strlen($prompt) > 2000) {
        throw new InvalidArgumentException(_('Enter a question prompt of up to 2,000 characters.'));
    }
    $description = mb_substr(Sanitize::stripHtmlTags($prompt), 0, 254);
    $partIndex = $partNumber === null ? '' : '[' . $partNumber . ']';
    $text = stemStudioWorksheetTableText($prompt,($fields['worksheetTable']??false)===true) . "\n\n" . '$answerbox' . $partIndex;
    // A printed exponent blank is not a series of TeX subscripts. Format
    // just the complete scientific notation span after escaping the prompt.
    // Keep the native response outside the exponent, including on paper.
    if (($fields['worksheetTable']??false)===true && str_contains($prompt,'___') &&
        in_array($type,['number','essay'],true)) {
        $text=preg_replace('~(?<!&#92;)&#92;\(\h*([+−-]?\d+(?:\.\d+)?)\h*(?:&#92;(?:times|cdot)|×)\h*'.
            '10\h*\^\h*\{\h*(_{3,})\h*\}\h*&#92;\)~u','$1 × 10<sup>$2</sup>',$text);
    }
    if ($studio && $type==='essay' && array_key_exists('studioSketch',$fields)) {
        require_once __DIR__.'/stemstudiosketch.php';
        $type='draw';
        $options=stemStudioSketchOptions($fields['studioSketch']);
        if (isset($fields['studioSketchSheet']) && is_string($fields['studioSketchSheet']) &&
            preg_match('/^(?:points|pen|rays)-studio-[a-f0-9]{64}$/D',$fields['studioSketchSheet']) &&
            $fields['studioSketch']['mode']==='freehand') {
            $options['background']='"'.$fields['studioSketchSheet'].'"';
        }
    } else if ($type === 'essay') {
        $options = [];
    } else if ($type === 'number') {
        if (($fields['preserveNumber']??false)===true) {
            require_once __DIR__.'/../assessment/DecimalComparison.php';
            $answer = \IMathAS\assessment\DecimalComparison::authored($get('number'));
            if (is_string($answer)) {
                // Keep the exponent in the form understood by each formatter.
                $answer = !empty($fields['numberHasUnits']) ?
                    str_replace(['e','E+'],'E',ltrim($answer,'+')) : strtolower($answer);
            }
        } else {
            $answer = filter_var($get('number'), FILTER_VALIDATE_FLOAT);
        }
        if ($answer === false || $answer === null || !is_finite((float)$answer)) {
            throw new InvalidArgumentException(_('Enter a valid number for the answer.'));
        }
        $options = ['answer' => json_encode($answer)];
        if (($fields['worksheetNumberBlank'] ?? false) === true && ($pieces = quickWorksheetNumberPieces($prompt))) {
            // The wrapper keeps an adjacent unit out of the native variable name.
            $text = stemStudioWorksheetTableText($pieces[0]) . '<span>$answerbox' . $partIndex . '</span>' .
                stemStudioWorksheetTableText($pieces[1]);
        }
    } else if ($type === 'numfunc') {
        $options = buildQuickExpressionOptions($get('expression'), $get('variables'), $get('domainmin'), $get('domainmax'), $tree);
        $variables = array_map('trim', explode(',', $get('variables') ?: 'x'));
        $hint = quickExpressionVariableHint($tree, $variables, $prompt);
        if ($hint !== '') $text .= ' ' . encodeQuickQuestionText($hint);
    } else if ($type === 'chemeqn') {
        $options = buildQuickChemicalEquationOptions($get('equation'));
    } else if ($type === 'string') {
        $blankMarker = '/(?<!_)___(?!_)/';
        $worksheet=($fields['worksheetTextBlank']??false)===true;
        [$prompt,$active]=$worksheet ? stemStudioWorksheetSlotText($prompt) : [$prompt,$prompt];
        if (preg_match_all($blankMarker,$active,$slots,PREG_OFFSET_CAPTURE)!==1) {
            throw new InvalidArgumentException(_('Use exactly one ___ in the question text to mark the blank.'));
        }
        require_once __DIR__ . '/../assess2/questions/answerboxhelpers.php';
        $label = ($fields['studioLabel'] ?? false) === true;
        $accepted = [];
        $displayed = [];
        foreach (['blankanswer', 'blankalt1', 'blankalt2'] as $field) {
            $answer = $get($field);
            if ($answer === '' && $field !== 'blankanswer') {
                continue;
            }
            $spelling = $label ? figureLabelInput($answer) : $answer;
            $normalized = trim(preg_replace('/\s+/u', ' ', normalizemathunicode($spelling, $label)) ?? '');
            if ($normalized === '' || mb_strlen($answer) > 120 || preg_match('/ \*or\* /i', $normalized)) {
                throw new InvalidArgumentException(_('Enter each accepted answer separately, up to 120 characters.'));
            }
            $accepted[] = $normalized;
            $displayed[] = encodeQuickQuestionText($answer);
        }
        $options = [
            'answer' => quoteQuickQuestionString(implode(' *or* ', $accepted)),
            'strflags' => '"special_or' . ($label ? ',figurelabelwords=1' : '') . ($get('casesensitive') === '1' ? ',ignore_case=0' : '') . '"',
            'showanswer' => quoteQuickQuestionString(implode(', ', $displayed)),
        ];
        if ($label) $options['answerformat'] = '"figurelabel"';
        // The table formatter preserves the printed markers in order. Skip
        // the inactive ones while retaining table structure around the box.
        $skip=preg_match_all($blankMarker,substr($prompt,0,$slots[0][0][1]));
        $formatted=stemStudioWorksheetTableText($prompt,$worksheet || ($fields['worksheetTable']??false)===true);
        $text=preg_replace_callback($blankMarker,static function ($match) use (&$skip,$partNumber) {
            return $skip--===0 ? '[AB' . ($partNumber ?? '') . ']' : $match[0];
        },$formatted);
        if ($skip>=0) throw new InvalidArgumentException(_('Check the answer position in the question text.'));
    } else if ($type === 'choices' || $type === 'multans') {
        $correctFields = $type === 'multans' ? ['correct', 'correct2', 'correct3', 'correct4', 'correct5', 'correct6'] : ['correct'];
        if ($type==='choices' && $studio && $get('correctAlt')!=='') {
            if ($get('correct')==='') throw new InvalidArgumentException(_('Enter the first accepted option.'));
            $correctFields[]='correctAlt';
        }
        $nonempty = static function ($choice) { return $choice !== ''; };
        $correct = array_values(array_filter(array_map($get, $correctFields), $nonempty));
        $slots=$type==='multans' ? 6 : ($studio && in_array($fields['studioChoiceSlots']??null,[4,5,6],true)
            ? $fields['studioChoiceSlots'] : 3);
        $distractors=array_slice(['wrong1','wrong2','wrong3','wrong4','wrong5','wrong6'],0,$slots);
        $choices = array_values(array_filter(array_merge($correct,array_map($get,$distractors)), $nonempty));
        if (count($correct) < ($type === 'multans' ? 2 : 1) || count($choices) <= count($correct) ||
            count(array_unique($choices)) !== count($choices) || max(array_map('mb_strlen', $choices)) > 250
        ) {
            throw new InvalidArgumentException($type === 'multans'
                ? _('Enter at least two correct answers and one distractor. Each option must be distinct and up to 250 characters.')
                : _('Enter a correct answer and at least one distinct distractor, up to 250 characters each.'));
        }
        $table=$type==='choices' && ($fields['worksheetTable']??false)===true
            ?stemStudioChoiceTable($prompt,$choices):null;
        if ($table) {
            $text=stemStudioWorksheetTableText($table['prompt'])."\n\n".'$answerbox'.$partIndex;
            $rendered=array_map(static fn($row)=>stemStudioChoiceTableRow($table['header'],$row),$table['rows']);
        } else $rendered=array_map('encodeQuickQuestionText',$choices);
        $options = ['questions' => json_encode($rendered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        if ($type === 'multans') {
            $options['answers'] = '"' . implode(',', array_keys($correct)) . '"';
            $options['scoremethod'] = '"allornothing"';
        } else {
            // IMathAS maps the displayed radio index back to the original
            // option before evaluating its "or" list, including on rescore.
            $options['answer'] = count($correct)===2 ? '"0 or 1"' : '0';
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
        $options = [
            'questions' => json_encode(array_map('encodeQuickQuestionText', $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'answers' => json_encode(array_map('encodeQuickQuestionText', $matches), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'displayformat' => '"select"',
        ];
    } else {
        throw new InvalidArgumentException(_('Choose a question type.'));
    }
    $control = [];
    foreach ($options as $variable => $value) {
        $control[] = '$' . $variable . $partIndex . ' = ' . $value;
    }
    return ['description' => $description, 'type' => $type, 'control' => implode("\n", $control), 'text' => $text];
}

function quoteQuickQuestionString(string $text): string {
    // Keep literal backslashes and dollars out of the question interpreter's syntax.
    return strtr(json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), [
        '\\\\' => '\x5c', '$' => '\x24',
    ]);
}

function buildQuickChemicalEquationOptions(string $equation): array {
    require_once __DIR__ . '/../assess2/questions/QuestionGenerator.php';
    $equation = normalizeChemicalReaction(normalizemathunicode($equation));
    if (strlen($equation) > 350 || !preg_match('/\A[A-Za-z0-9^().\[\]*+> -]+\z/', $equation)) {
        throw new InvalidArgumentException(_('Enter one chemical equation, such as 2H2 + O2 -> 2H2O.'));
    }
    [$sides, $arrow] = parseChemical($equation);
    $error = _('Enter a reaction with formulas on both sides and positive whole-number coefficients.');
    if ($arrow === null || count($sides) !== 2) {
        throw new InvalidArgumentException($error);
    }
    foreach ($sides as $side) {
        foreach ($side as [$coefficient, $formula]) {
            if ($coefficient < 1 || !preg_match('/\A(?:[A-Z(\[][A-Za-z0-9().\[\]*]*|e)(?:\^\(\d*[+-]\))?(?:\((?:aq|s|l|g)\))?\z/', $formula)) {
                throw new InvalidArgumentException($error);
            }
        }
    }
    // Use subscripts in the displayed answer. The reaction parser accepts either notation.
    $equation = preg_replace('/([A-Za-z)\]])(\d+)/', '$1_$2', $equation);
    return ['answer' => quoteQuickQuestionString($equation), 'answerformat' => '"reaction"'];
}

// The native grader needs a variable list even for a constant such as sqrt(2).
// Read the existing parse tree, so the t in sqrt and the i in pi cannot be
// mistaken for variables. Never derive instructions from sampled scores.
function quickExpressionVariableHint(array $tree, array $variables, string $prompt): string {
    $unnamed = array_filter($variables, static fn($v) => !preg_match('/(?<![A-Za-z\\\\])' . preg_quote($v, '/') . '(?![A-Za-z])/u', $prompt));
    if (!$unnamed) return '';
    $uses = 0;
    $simple = count($variables) === 1;
    $nodes = [$tree];
    while ($nodes) {
        $node = array_pop($nodes);
        if ($node['type'] === 'variable' && in_array($node['symbol'], $variables, true)) ++$uses;
        if ($node['type'] === 'function' || ($node['type'] === 'operator' && !in_array($node['symbol'], ['+', '-', '~'], true))) {
            $simple = false;
        }
        foreach ($node as $child) if (is_array($child)) $nodes[] = $child;
    }
    if (!$uses) return '';
    // A single additive term like x-8 needs the specified name. More complex
    // expressions can cancel or use only some of the allowed variables.
    $hint = $simple && $uses === 1 ? _('Write your answer using %s.') : _('If your answer contains variables, use %s.');
    return sprintf($hint, implode(', ', $variables));
}

function buildQuickExpressionOptions(string $expression, string $variables, string $min, string $max, ?array &$tree = null): array {
    require_once __DIR__ . '/../assess2/questions/QuestionGenerator.php';
    $variables = array_map('trim', explode(',', $variables === '' ? 'x' : $variables));
    if (count($variables) > 3 || count(array_unique($variables)) !== count($variables) || in_array('e', $variables, true) ||
        !preg_match('/\A[A-Za-z](?:,[A-Za-z]){0,2}\z/', implode(',', $variables))
    ) {
        throw new InvalidArgumentException(_('Enter up to three different single-letter variables separated by commas. The letter e is reserved for Euler’s number.'));
    }
    $varList = implode(',', $variables);
    $expression = str_replace('×', '*', normalizemathunicode($expression));
    if (strlen($expression) > 250 || !preg_match('~\A[A-Za-z0-9_ .+*/^(),\[\]!-]+\z~', $expression)) {
        throw new InvalidArgumentException(_('Enter an algebraic expression such as 2(x+3) or sin(x).'));
    }

    $domain = '';
    if ($min !== '' || $max !== '') {
        $lower = filter_var($min, FILTER_VALIDATE_FLOAT);
        $upper = filter_var($max, FILTER_VALIDATE_FLOAT);
        if ($lower === false || $upper === false || !is_finite($upper - $lower) || $lower >= $upper) {
            throw new InvalidArgumentException(_('Enter a finite lower and upper grading bound, with the lower bound first.'));
        }
        $domain = json_encode($lower) . ',' . json_encode($upper);
    }

    // Use the same math parser and test-point selection as the native expression grader.
    [$vars, $testPoints] = numfuncGenerateTestpoints($varList, $domain);
    $parsed = parseMathQuiet(makepretty(numfuncPrepForEval($expression, $vars)), $varList, [], '', true);
    if ($parsed === false) {
        throw new InvalidArgumentException(_('Enter a valid expression using the listed variables.'));
    }
    $tree = $parsed->AST;
    foreach ($testPoints as $point) {
        if (!isNaN($parsed->evaluateQuiet(array_combine($vars, $point)))) {
            $options = ['answer' => quoteQuickQuestionString($expression), 'variables' => '"' . $varList . '"'];
            if ($domain !== '') {
                $options['domain'] = '"' . $domain . '"';
            }
            return $options;
        }
    }
    throw new InvalidArgumentException(_('The expression needs real values in the grading interval. Check the answer or choose a different interval.'));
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

// Return the description for a validated PNG, or null when no figure was chosen.
function validateQuickQuestionFigure(array $upload, $description): ?string {
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new InvalidArgumentException(_('The PNG exceeds the server’s upload limit. Export a smaller figure.'));
    }
    $path = $upload['tmp_name'] ?? '';
    if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException(_('The figure upload did not complete. Choose the PNG again.'));
    }
    $info = @getimagesize($path);
    if ($info === false || $info[2] !== IMAGETYPE_PNG) {
        throw new InvalidArgumentException(_('Choose a valid PNG image.'));
    }
    // Bound the decoded image size before asking libpng to read its pixels.
    if ($info[0] * $info[1] > 12000000) {
        throw new InvalidArgumentException(_('The figure is larger than 12 megapixels. Export a smaller PNG.'));
    }
    if (function_exists('imagecreatefrompng') && @imagecreatefrompng($path) === false) {
        throw new InvalidArgumentException(_('The PNG could not be read. Export the figure again.'));
    }
    $description = is_string($description) ? trim(Sanitize::stripHtmlTags($description)) : '';
    if (mb_strlen($description) > 254) {
        throw new InvalidArgumentException(_('Use 254 characters or fewer for the figure description.'));
    }
    return $description;
}

function insertQuickAssessmentQuestion(PDO $db, int $userid, array $question, int $library = 0, bool $shared = false,
    string $attribution = '', ?int $license = null): int {
    [$fraction, $seconds] = explode(' ', microtime());
    $uniqueid = $seconds . substr($fraction, 2, 6);
    $author = $db->prepare('SELECT CONCAT(LastName, ",", FirstName) FROM imas_users WHERE id=?');
    $author->execute([$userid]);
    $stmt = $db->prepare("INSERT INTO imas_questionset
        (uniqueid, adddate, lastmoddate, description, ownerid, author, userights,
         qtype, control, qtext, qcontrol, answer, solution, extref, ancestors, ancestorauthors, otherattribution, isrand, license)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', '', '', '', '', ?, ?, COALESCE(?, DEFAULT(license)))");
    $stmt->execute([$uniqueid, $seconds, $seconds, $question['description'], $userid, $author->fetchColumn(), $shared ? 2 : 0,
        $question['type'], $question['control'], $question['text'], $attribution, $question['isrand'] ?? 0, $license]);
    $id = (int) $db->lastInsertId();
    $stmt = $db->prepare('INSERT INTO imas_library_items (libid, qsetid, ownerid, lastmoddate) VALUES (?, ?, ?, ?)');
    $stmt->execute([$library, $id, $userid, $seconds]);
    return $id;
}
