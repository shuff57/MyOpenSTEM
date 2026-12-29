<?php
require_once __DIR__ . '/stemstudioverify.php';
// Only ship references to known assets and re-encoded PNGs into question text.
function stemStudioFigurePath(string $id): string {
    if (in_array($id,['native-punnett','native-wave','native-heating'],true)) {
        return '/img/quickscience/' . stemStudioFigures()[substr($id,7)][0];
    }
    if (preg_match('/^[a-z0-9-]{1,90}$/D', $id) && is_file(__DIR__ . "/../img/studio/$id.png")) {
        return "/img/studio/$id.png";
    }
    if (preg_match('/^studio-[a-f0-9]{64}$/D', $id) && is_file(__DIR__ . "/../assessment/qimages/$id.png")) {
        return "/assessment/qimages/$id.png";
    }
    throw new InvalidArgumentException(_('Choose an available figure.'));
}

// Share the exact GD conversion between preview and Apply. PNGs can have
// partially transparent edges, and GD stores alpha with seven bits.
function stemStudioEncodePng(string $bytes): string {
    $info = @getimagesizefromstring($bytes);
    if (!$info || $info[0] * $info[1] > 16000000 || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)
        || !($image = @imagecreatefromstring($bytes))) {
        throw new InvalidArgumentException(_('Choose a readable figure up to 16 megapixels.'));
    }
    imagesavealpha($image, true);
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

function stemStudioSaveImage(string $bytes): string {
    $png = stemStudioEncodePng($bytes);
    $id = 'studio-' . hash('sha256', $png);
    $path = __DIR__ . "/../assessment/qimages/$id.png";
    if (!is_file($path) && file_put_contents($path, $png, LOCK_EX) !== strlen($png)) {
        throw new RuntimeException(_('The figure could not be saved.'));
    }
    return $id;
}

function stemStudioFigureHtml(array $item, array $question): string {
    global $imasroot;
    $diagram = $item['diagram'];
    $path = stemStudioFigurePath($diagram['id'] ?? '');
    $alt = encodeQuickQuestionText(stemStudioText($diagram['alt'] ?? '', 500, true));
    $image = '<img src="' . $imasroot . $path . '" alt="' . $alt . '" style="display:block;width:100%;height:auto;background:white">';
    // Pinned answers need a minimum canvas inside their scrollable wrapper.
    // A plain reference image must fit even a narrow phone or split pane.
    $pinned = !empty($item['pin']) || !empty($item['parts'][0]['pin']);
    $frame = '<div style="position:relative;width:100%;max-width:640px' . ($pinned ? ';min-width:320px' : '') . '">' . $image;
    $parts = $item['type'] === 'multipart' ? $item['parts'] : [$item];
    $labels = [];
    foreach ($parts as $i => $part) {
        if (empty($part['pin'])) {
            if (empty($labels)) continue;
            throw new InvalidArgumentException(_('Place every answer on the figure or remove all positions.'));
        }
        if (count($labels) !== $i || !in_array($part['type'], ['number','string','numfunc'], true)) {
            throw new InvalidArgumentException(_('Position only number, expression or text answers, one for each part.'));
        }
        foreach (['x','y'] as $axis) {
            $value = filter_var($part['pin'][$axis] ?? null, FILTER_VALIDATE_FLOAT);
            if ($value === false || !is_finite($value) || $value < 0 || $value > 100) {
                throw new InvalidArgumentException(_('Place answers inside the figure.'));
            }
            $position[$axis] = round($value, 2);
        }
        $box = '[AB' . ($item['type'] === 'multipart' ? $i : '') . ']';
        $label = $i + 1;
        // Anchor the field inward at an edge so the first characters remain reachable.
        $offset = static function ($percent, $margin) {
            if ($percent < $margin) return 50 * $percent / $margin;
            if ($percent > 100 - $margin) return 100 - 50 * (100 - $percent) / $margin;
            return 50;
        };
        $dx = $offset($position['x'], 20);
        $dy = $offset($position['y'], 10);
        $frame .= '<span class="studio-answer-pin" style="position:absolute;left:' . $position['x'] . '%;top:' . $position['y'] .
            '%;transform:translate(-'.$dx.'%,-'.$dy.'%);white-space:nowrap;background:white;color:black;padding:2px">' .
            '<strong>' . $label . '</strong> ' . $box . '</span>';
        $labels[] = $label . '. ' . encodeQuickQuestionText(str_replace('___', '', $part['prompt']));
    }
    $frame .= '</div>';
    if (!$labels) return $frame . "\n\n" . $question['text'];
    $intro = $item['type'] === 'multipart' ? encodeQuickQuestionText($item['prompt']) . '<br>' : '';
    $chips = '';
    if (!empty($diagram['labels'])) {
        foreach (explode(',', stemStudioText($diagram['labels'], 400)) as $chip) {
            if (trim($chip) !== '') $chips .= '<button type="button" class="studio-label" draggable="true" aria-pressed="false">' .
                encodeQuickQuestionText(trim($chip)) . '</button> ';
        }
    }
    $layout = '<button type="button" class="studio-answer-layout" style="display:none">Move answer fields below the image</button>';
    return '<div class="studio-diagram" style="overflow-x:auto;padding:1em 0">' . $intro . implode('<br>', $labels) . '<br>' . $chips . $layout . $frame . '</div>';
}

function stemStudioPlot(array $item): array {
    $mode = $item['plotMode'] ?? 'dot';
    $answers = [];
    $values = explode(';', stemStudioText($item['coordinates'] ?? '', 250, true));
    if (!in_array($mode, ['dot','line','lineseg','vector'], true) || count($values)>12) {
        throw new InvalidArgumentException(_('Choose a drawing tool and up to 12 objects.'));
    }
    foreach ($values as $value) {
        $coords = array_map('trim', explode(',', $value));
        if (count($coords) !== ($mode === 'dot' ? 2 : 4)) throw new InvalidArgumentException(_('Enter x,y for a point or x1,y1,x2,y2 for each line.'));
        foreach ($coords as $number) {
            if (!preg_match('/^-?\d{1,2}$/D', $number) || abs((int)$number)>10) throw new InvalidArgumentException(_('Use whole coordinates from −10 to 10.'));
        }
        [$x,$y] = array_map('intval', $coords);
        if ($mode === 'dot') {
            $answers[] = "$x,$y";
        } else {
            $dx = $coords[2] - $x;
            $dy = $coords[3] - $y;
            if (!$dx && !$dy) throw new InvalidArgumentException(_('Choose two distinct endpoints.'));
            $line = $dx ? "($dy/$dx)*(x-($x))+($y)" : "x=$x";
            $range = $dx ? [$x, $x+$dx] : [$y, $y+$dy];
            $answers[] = match ($mode) {
                'vector' => 'vector,' . implode(',', $coords),
                'lineseg' => $line . ',' . min($range) . ',' . max($range),
                default => $line,
            };
        }
    }
    $prompt = stemStudioText($item['prompt'] ?? '', 2000, true);
    return ['description'=>mb_substr($prompt,0,254),'type'=>'draw','text'=>encodeQuickQuestionText($prompt) . "\n\n" . '$answerbox',
        'control'=>implode("\n", ['$grid = "-10,10,-10,10,1,1,440,440"', '$snaptogrid = "1:1"',
        '$answerformat = "twopoint,' . $mode . '"', '$answers = ' . json_encode($answers)])];
}

// A teacher supplies matched values and keys. No teacher or model code is evaluated.
function stemStudioVariants(array $item, array $q): array {
    if ($item['type'] !== 'number' || !str_contains($item['prompt'], '{{value}}')) {
        throw new InvalidArgumentException(_('Use {{value}} in a number prompt to vary its value.'));
    }
    $rows = preg_split('/\R/', stemStudioText($item['variants'], 1500, true));
    if (count($rows)<2 || count($rows)>40) throw new InvalidArgumentException(_('Enter 2 to 40 value and answer pairs.'));
    $values = $answers = [];
    foreach ($rows as $row) {
        $pair = array_map('trim',explode(',', $row));
        if (count($pair)!==2) throw new InvalidArgumentException(_('Use one value,answer pair per line.'));
        foreach ($pair as $n) {
            if (!is_numeric($n) || !is_finite((float)$n)) throw new InvalidArgumentException(_('Each value and answer must be a finite number.'));
        }
        $values[] = (float)$pair[0];
        $answers[] = (float)$pair[1];
    }
    if (count(array_unique($values))!==count($rows)) throw new InvalidArgumentException(_('Use distinct values for each version.'));
    $q['control'] = '$inputs = ' . json_encode($values) . "\n" . '$keys = ' . json_encode($answers) .
        "\n" . '$pick = rand(0,' . (count($rows)-1) . ')' . "\n" . '$given = $inputs[$pick]' . "\n" . '$answer = $keys[$pick]';
    $q['text'] = str_replace('{{value}}', '{$given}', $q['text']);
    $q['isrand'] = 1;
    return $q;
}

function stemStudioArithmeticValue(string $prompt): ?int {
    $prompt = str_replace(['\\(', '\\)', '\\times', '\\div', '−'], ['', '', '×', '÷', '-'], trim($prompt));
    // Only accept single-variable linear equations with an exact integer root.
    if (preg_match('/^Solve for x[.:]?\s+(-?\d{1,5})x\s*([+\-])\s*(\d{1,5})\s*=\s*(-?\d{1,5})\.?$/iD', $prompt, $m)) {
        $coefficient = (int)$m[1];
        $rhs = (int)$m[4] - ($m[2]==='+' ? (int)$m[3] : -(int)$m[3]);
        return $coefficient && $rhs%$coefficient===0 ? intdiv($rhs,$coefficient) : null;
    }
    if (!preg_match('/^(?:(?:Evaluate|Calculate|Find|What is)(?: each expression[.:])?\s+)?[`$]?(-?\d{1,6})\s*([+*×÷x\/-])\s*(-?\d{1,6})[`$]?\s*[=?]?\s*$/iuD', $prompt, $m)) return null;
    $a = (int)$m[1];
    $b = (int)$m[3];
    return match ($m[2]) {
        '+' => $a+$b, '-' => $a-$b, '*','×','x','X' => $a*$b,
        default => $b && $a%$b===0 ? intdiv($a,$b) : null,
    };
}

function stemStudioVerifiedArithmetic(array $item): bool {
    return stemStudioSourceReady($item) && stemStudioVerification($item)!==null;
}

function stemStudioNumberRules(array $item, array $question): array {
    foreach ($item['type'] === 'multipart' ? $item['parts'] : [$item] as $i=>$part) {
        if ($part['type'] !== 'number') continue;
        $index = $item['type'] === 'multipart' ? "[$i]" : '';
        $units = stemStudioText($part['units'] ?? '', 60);
        if ($units !== '') {
            if (!preg_match('~^[a-zA-Z][a-zA-Z0-9 ^*/.-]*$~D', $units)) {
                throw new InvalidArgumentException(_('Enter units such as m, kg or cm/s^2.'));
            }
            $question['control'] .= "\n" . '$answerformat' . $index . ' = "units"' .
                "\n" . '$answer' . $index . ' = ' . '$answer' . $index . ' . " ' . $units . '"';
        }
        if (($part['tolerance'] ?? '') !== '') {
            $tol = filter_var($part['tolerance'], FILTER_VALIDATE_FLOAT);
            if ($tol === false || !is_finite($tol) || $tol<0) throw new InvalidArgumentException(_('Enter a nonnegative absolute tolerance.'));
            $question['control'] .= "\n" . '$abstolerance' . $index . ' = ' . json_encode($tol);
        }
        if (($part['sigfigs'] ?? '') !== '') {
            $digits = filter_var($part['sigfigs'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>12]]);
            if (!$digits) throw new InvalidArgumentException(_('Choose 1 to 12 significant figures.'));
            $question['control'] .= "\n" . '$reqsigfigs' . $index . ' = "=' . $digits . '"';
        }
    }
    return $question;
}
