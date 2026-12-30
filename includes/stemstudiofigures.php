<?php
require_once __DIR__ . '/stemstudioverify.php';
require_once __DIR__ . '/stemstudioangleredraw.php';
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

// A blank response region can replace a solution even on figures without
// a show_answers switch. The --student-copies catalog test exercises every
// request produced by studentEdits, including such multi-setting recipes.
function stemStudioStudentSettings(string $source,array $params): bool {
    if (array_key_exists('show_answers',$params) && $params['show_answers']!==true) return true;
    foreach (['answer','answer_key','key_line'] as $answer) if (($params[$answer]??null)===false) return true;
    if (in_array($source,['motion-map','ray-diagram'],true) && ($params['key']??null)===false) return true;
    if ($source==='derivative-graphs' && ($params['key_list']??null)===false) return true;
    $blankSettings=match ($source) {
        'bohr-model'=>['empty'=>true,'nucleus'=>'Blank'],
        'orbital-diagram'=>['blank'=>true,'config_blank'=>true],
        'bond-energy-curve'=>['hide_names'=>true,'guide_labels'=>'Blank lines'],
        'heating-cooling-curve'=>['seg_labels'=>'Blank lines','temp_labels'=>'Blank lines'],
        'population-growth'=>['blank'=>true],
        'punnett-square'=>['filled'=>false,'geno_ratio_style'=>'Blank line','pheno_ratio_style'=>'Blank line'],
        'pedigree'=>['genotypes'=>'Blanks'],
        default=>[]
    };
    foreach ($blankSettings as $name=>$value) if (($params[$name]??null)===$value) return true;
    return false;
}

// Only server renders may remember a hidden copy. A teacher's uploaded
// image, an imported flag or a matching filename cannot attest to its pixels.
// Keep just the last few drafts' public image/settings digests in the session.
// A new session can recheck a saved or portable copy with the local renderer.
function stemStudioStudentRenderKey(string $source,array $params,string $id): string {
    ksort($params);
    return hash('sha256',json_encode([$source,$params,$id],JSON_THROW_ON_ERROR));
}

function stemStudioRememberStudentRender(string $key): void {
    $recent=$_SESSION['stem_student_renders']??[];
    $recent[$key]=true;
    $_SESSION['stem_student_renders']=array_slice($recent,-128,null,true);
}

// An older receipt still binds the original diagram to the unchanged item.
// It cannot verify the answer under the newer result-checking rules.
function stemStudioSignedStudentDiagram(?array $item,string $source,array $params,string $id): bool {
    $diagram=$item['diagram']??null;
    if (empty($item['worksheetImport']) || ($diagram['id']??null)!==$id ||
        ($diagram['source']??null)!==$source || ($diagram['params']??null)!==$params ||
        !is_string($item['answerSeal']??null)) return false;
    $seal=stemStudioAnswerSeal($item);
    return ($seal!==null && hash_equals($seal,$item['answerSeal'])) || stemStudioRetiredResult($item);
}

function stemStudioMatchesStudentRender(string $source,array $params,string $id,?array $import=null): bool {
    if (!stemStudioStudentSettings($source,$params)) return false;
    try {
        $key=stemStudioStudentRenderKey($source,$params,$id);
        if (isset($_SESSION['stem_student_renders'][$key])) return true;
        // The caller checks the saved PNG digest on every use. Only reuse
        // a legacy comparison for these exact settings and pixels after
        // authenticating the complete item again, including any edits.
        $signed=stemStudioSignedStudentDiagram($import,$source,$params,$id);
        if ($signed && isset($_SESSION['stem_legacy_student_renders'][$key])) return true;
        if (!function_exists('stemStudioRenderPng')) {
            if (!is_file(__DIR__.'/stemstudioconversion.php')) return false;
            require_once __DIR__.'/stemstudioconversion.php';
        }
        if (session_status()===PHP_SESSION_ACTIVE) stemStudioUseModelBudget('render',120);
        $png=stemStudioRenderPng(['id'=>$source,'params'=>$params]);
        // The native saver normalizes through GD. A package may instead
        // contain the matching original PNG. Neither check writes an image.
        if ($id!=='studio-'.hash('sha256',$png) &&
            $id!=='studio-'.hash('sha256',stemStudioEncodePng($png))) {
            // Earlier imports used the document renderer for the student
            // copy. Font changes can alter pixels even with identical
            // settings. Only retry an intact signed worksheet diagram after
            // the current renderer has validated and rendered the settings.
            // Never cache this exception as proof for an unsigned upload.
            if (!$signed) return false;
            if (session_status()===PHP_SESSION_ACTIVE) stemStudioUseModelBudget('render',120);
            $matches=stemStudioWorkspace(static function ($dir) use ($source,$params,$id) {
                stemStudioEngine($dir, ['VERSHION_RENDER_FIG'=>$source,
                    'VERSHION_FIG_PARAMS'=>json_encode($params,JSON_THROW_ON_ERROR),
                    'VERSHION_OUT'=>"$dir/render.png"], 15);
                $bytes=@file_get_contents("$dir/render.png");
                return $bytes!==false && $id==='studio-'.hash('sha256',stemStudioEncodePng($bytes));
            });
            if ($matches) {
                $recent=$_SESSION['stem_legacy_student_renders']??[];
                $recent[$key]=true;
                $_SESSION['stem_legacy_student_renders']=array_slice($recent,-128,null,true);
            }
            return $matches;
        }
        stemStudioRememberStudentRender($key);
        return true;
    } catch (StemStudioModelBudgetExceeded $error) {
        throw $error;
    } catch (InvalidArgumentException|RuntimeException|JsonException $error) {
        return false;
    }
}

// A teacher can edit a guided label set in the general multipart editor.
// Only the guided editor's exact suffix and pinned label forms are reserved.
// Never rewrite public prose or reattach a description by part order.
function stemStudioCheckMarkerDescriptions(array $parts, string $text): void {
    $printed = [];
    foreach ($parts as $part) {
        if ($part['type'] !== 'string' || !is_string($part['prompt'] ?? null)) return;
        if ($part['prompt'] === '___') continue;
        if (!preg_match('/^([A-Za-z]|[0-9]{1,3}) ___$/D', $part['prompt'], $match)) return;
        $printed[] = $match[1];
    }
    $notes = [];
    foreach (explode("\n", $text) as $line) {
        if (!preg_match('/^Marker ([A-Za-z]|[0-9]{1,3}) — (\S(?:[^\r\n\x{2028}\x{2029}]*\S)?)$/uD', $line, $match) ||
            isset($notes[strtoupper($match[1])])) return;
        $notes[strtoupper($match[1])] = $match[1];
    }
    if (count($notes) > 26) return;
    foreach ($notes as $marker) {
        if (!in_array($marker, $printed, true)) {
            throw new InvalidArgumentException(sprintf(
                _('Check printed marker %s. Restore it on the matching answer pin, or update or remove its line under “Printed marker descriptions” in the question prompt.'),
                $marker));
        }
    }
}

function stemStudioFigureHtml(array $item, array $question, array $partText = []): string {
    global $imasroot;
    $diagram = $item['diagram'];
    $path = stemStudioFigurePath($diagram['id'] ?? '');
    $alt = encodeQuickQuestionText(stemStudioText($diagram['alt'] ?? '', 500, true));
    $image = '<img src="' . $imasroot . $path . '" alt="' . $alt . '" style="display:block;width:100%;height:auto;background:white">';
    // Pinned answers need a minimum canvas inside their scrollable wrapper.
    // A plain reference image must fit even a narrow phone or split pane.
    $parts = $item['type'] === 'multipart' ? $item['parts'] : [$item];
    $pinned = count(array_column($parts,'pin'));
    // Optional descriptions are already visible in the teacher's prompt.
    // Keep only the public lines after its explicit heading for the player.
    $notes = '';
    $heading = "\n\nPrinted marker descriptions\n";
    if ($pinned && $item['type'] === 'multipart' && is_string($item['prompt'] ?? null) &&
        ($start = strrpos($item['prompt'], $heading)) > 0) {
        $text = substr($item['prompt'], $start + strlen($heading));
        if ($pinned === count($parts)) stemStudioCheckMarkerDescriptions($parts, $text);
        $notes = ' data-marker-notes="' . encodeQuickQuestionText($text) . '"';
    }
    $owner = !empty($item['worksheetImport']) && $item['type']==='multipart' ? stemStudioResponseOwner($item) : null;
    if ($conflict=stemStudioConflictingPin($item)) {
        throw new InvalidArgumentException(sprintf(_('Part %d has an answer pin outside the selected figure scope. Change “Figure applies to” or remove that pin.'),$conflict));
    }
    // A reference drawing is printed once above its parts. Keep the student's
    // caption tied to the current part order, including after an editor move.
    $caption = $owner ?
        '<strong>'.encodeQuickQuestionText(sprintf(_('Figure for Part %d'),$owner)).'</strong><br>' : '';
    $frame = '<div' . ($pinned ? '' : ' class="studio-reference"') .
        ' style="position:relative;width:100%;max-width:640px' . ($pinned ? ';min-width:320px' : '') . '">' . $image;
    // A word bank is independent of whether the teacher has placed fields
    // on the image. Keep its scope restricted to this question's own inputs.
    $chips = '';
    if (isset($diagram['labels']) && ($pinned || in_array('string',array_column($parts,'type'),true))) {
        foreach (explode(',',stemStudioText($diagram['labels'],400)) as $chip) {
            if (trim($chip) !== '') $chips .= '<button type="button" class="studio-label" draggable="true" aria-pressed="false">' .
                encodeQuickQuestionText(trim($chip)) . '</button> ';
        }
    }
    if (!$pinned && $chips==='') return $caption . $frame . '</div>' . "\n\n" . $question['text'];
    // Older incomplete sets may have lost a position. Only a teacher's
    // explicit mixed layout may put some fields below the shared image.
    if ($pinned && $pinned !== count($parts) && ($diagram['allowPartialPins'] ?? false) !== true) {
        throw new InvalidArgumentException(_('Place every answer on the figure or choose to leave the others below.'));
    }
    $labels = [];
    $below = [];
    $occupied = [];
    foreach ($parts as $i => $part) {
        if (!array_key_exists('pin',$part)) {
            if ($item['type']==='multipart') {
                if (!isset($partText[$i])) throw new InvalidArgumentException(_('Check each part before assigning.'));
                $text = '<strong>' . encodeQuickQuestionText(sprintf(_('Part %d'),$i+1)) . '</strong>' .
                    questionPartPointsMarker($i) . '<br>' . $partText[$i];
            } else {
                $text = $question['text'];
            }
            $below[] = $chips!=='' && $part['type']==='string' ? '<div class="studio-label-other">'.$text.'</div>' : $text;
            continue;
        }
        $pin = $part['pin'];
        if (!is_array($pin) || !in_array($part['type'], ['number','string','numfunc'], true)) {
            throw new InvalidArgumentException(_('Position only number, expression or text answers on a figure.'));
        }
        foreach (['x','y'] as $axis) {
            $value = $pin[$axis] ?? null;
            if (!is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > 100) {
                throw new InvalidArgumentException(_('Place answers inside the figure.'));
            }
            $position[$axis] = round((float)$value, 2);
        }
        // Compare the actual CSS anchors, including imported numeric strings.
        // Two nearby positions are still distinct if either coordinate differs.
        $anchor = number_format($position['x'], 2) . ',' . number_format($position['y'], 2);
        if (isset($occupied[$anchor])) {
            throw new InvalidArgumentException(sprintf(
                _('Answer pins for parts %1$d and %2$d share the same position. Move one of the pins.'),
                $occupied[$anchor], $i + 1));
        }
        $occupied[$anchor] = $i + 1;
        $width = null;
        if (array_key_exists('width',$pin)) {
            $width = $pin['width'];
            if (!is_numeric($width) || !is_finite((float)$width) || $width < 12 || $width > 60) {
                throw new InvalidArgumentException(_('Choose a field width from 12% to 60% of the image.'));
            }
            $width = round((float)$width, 2);
        }
        $box = '[AB' . ($item['type'] === 'multipart' ? $i : '') . ']';
        $label = $i + 1;
        // Anchor the field inward at an edge so the first characters remain reachable.
        $offset = static function ($percent, $margin) {
            if ($percent < $margin) return 50 * $percent / $margin;
            if ($percent > 100 - $margin) return 100 - 50 * (100 - $percent) / $margin;
            return 50;
        };
        $dx = $offset($position['x'], $width === null ? 20 : max(13, $width/2));
        $dy = $offset($position['y'], 10);
        $size = $width === null ? '' : 'width:'.$width.'%;box-sizing:border-box;';
        $marker = $notes !== '' && $part['type'] === 'string' && is_string($part['prompt'] ?? null) &&
            preg_match('/^([A-Za-z]|[0-9]{1,3}) ___$/D', $part['prompt'], $printed)
            ? ' data-printed-marker="' . $printed[1] . '"' : '';
        $frame .= '<span class="studio-answer-pin'.($width===null?'':' studio-pin-sized').'"'.$marker.' style="'.$size.'position:absolute;left:' . $position['x'] . '%;top:' . $position['y'] .
            '%;transform:translate(-'.$dx.'%,-'.$dy.'%);white-space:nowrap;background:white;color:black;padding:2px">' .
            '<strong>' . $label . '</strong> ' . $box . '</span>';
        // Remove only the compiler's input placeholder, keeping expression
        // variable instructions and encoded literal markers from the prompt.
        $prompt = $partText[$i] ?? $question['text'];
        $native = '$answerbox' . ($item['type'] === 'multipart' ? "[$i]" : '');
        $directions = trim(str_replace([$box,$native], '', $prompt));
        if (!empty($item['worksheetImport']) && $part['type']==='number' &&
            ($pieces=quickWorksheetNumberPieces($part['prompt']??''))) {
            // The pin is the only answer position. Refer to it in the legend
            // so a second writing line is not left next to the printed unit.
            $directions=encodeQuickQuestionText($pieces[0].sprintf(_('(field %d)'),$label).$pieces[1]);
        }
        if ($hint=stemStudioUnitSymbolHint($part)) $directions.=' '.$hint;
        if ($directions!=='') {
            $labels[] = $label . '. ' . $directions . ($item['type']==='multipart' ? questionPartPointsMarker($i) : '');
        }
    }
    $frame .= '</div>';
    $intro = $item['type'] === 'multipart' ? stemStudioWorksheetTableText($item['prompt']??'', !empty($item['worksheetImport'])) . '<br>' : '';
    $layout = $pinned ? '<button type="button" class="studio-answer-layout" style="display:none">Move answer fields below the image</button>' : '';
    $html = '<div class="studio-diagram"'.$notes.' style="overflow-x:auto;padding:1em 0">' . $intro . ($labels ? implode('<br>', $labels).'<br>' : '') . $chips . $caption . $layout . $frame . '</div>';
    if ($below) $html .= "\n\n" . implode("\n\n", $below);
    if ($below && $chips!=='') $html = '<div class="studio-label-scope">'.$html.'</div>';
    return str_replace('///', '&#47;&#47;&#47;', $html);
}

function stemStudioPlot(array $item): array {
    $mode = $item['plotMode'] ?? 'dot';
    $answers = [];
    $values = explode(';', stemStudioText($item['coordinates'] ?? '', 250, true));
    if (!in_array($mode, ['dot','line','lineseg','vector'], true) || count($values)>12) {
        throw new InvalidArgumentException(_('Choose a drawing tool and up to 12 objects.'));
    }
    if (array_key_exists('plotGrading',$item)) {
        require_once __DIR__.'/stemstudioplot.php';
        $rule=StudioPlotGrading::fromDraft($mode,$values,$item['plotGrading']);
        $prompt=stemStudioText($item['prompt']??'',2000,true);
        return ['description'=>mb_substr($prompt,0,254),'type'=>'draw',
            'text'=>encodeQuickQuestionText($prompt)."\n\n".encodeQuickQuestionText($rule->instructions())."\n\n".'$answerbox',
            'control'=>$rule->control()];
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

// Keep both columns as decimal text. A float can change an exact answer
// or make two distinct values in the prompt appear identical.
function stemStudioVariantPairs(string $variants): array {
    require_once __DIR__.'/../assessment/DecimalComparison.php';
    $rows = preg_split('/\R/', stemStudioText($variants, 1500, true));
    if (count($rows)<2 || count($rows)>40) throw new InvalidArgumentException(_('Enter 2 to 40 value and answer pairs.'));
    $values = $answers = $seen = [];
    foreach ($rows as $row) {
        $pair = array_map('trim',explode(',', $row));
        if (count($pair)!==2) throw new InvalidArgumentException(_('Use one value,answer pair per line.'));
        foreach ($pair as $column => $n) {
            $key = \IMathAS\assessment\DecimalComparison::canonicalKey($n);
            // Text precision and the interpreter's floating-point range
            // are independent limits. Nonzero inputs cannot round to zero.
            if ($key === null || !is_finite((float)$n) || ($key !== '0' && (float)$n == 0)) {
                throw new InvalidArgumentException(_('Use a finite number within the supported range for each value and answer.'));
            }
            if ($column === 0) {
                if (isset($seen[$key])) throw new InvalidArgumentException(_('Use distinct values for each version.'));
                $seen[$key] = true;
            }
        }
        $values[] = $pair[0];
        $answers[] = $pair[1];
    }
    return [$values, $answers];
}

// A teacher supplies matched values and keys. No teacher or model code is evaluated.
function stemStudioVariants(array $item, array $q): array {
    if ($item['type'] !== 'number' || !str_contains($item['prompt'], '{{value}}')) {
        throw new InvalidArgumentException(_('Use {{value}} in a number prompt to vary its value.'));
    }
    [$values, $answers] = stemStudioVariantPairs($item['variants']);
    if (stemStudioText($item['units'] ?? '', 60) !== '') {
        // The native unit formatter accepts uppercase E and unsigned
        // positive exponents. Keep the digits and any negative signs.
        $answers = array_map(static fn($key) => str_replace(['e', 'E+'], 'E', ltrim($key, '+')), $answers);
    }
    $q['control'] = '$inputs = ' . json_encode($values) . "\n" . '$keys = ' . json_encode($answers) .
        "\n" . '$pick = rand(0,' . (count($values)-1) . ')' . "\n" . '$given = $inputs[$pick]' . "\n" . '$answer = $keys[$pick]';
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

// Only direct temperature readings have this contract. A teacher can also
// use the same illustration for a conversion or a different calculation.
function stemStudioCheckThermometer(array $item): bool {
    if (empty($item['worksheetImport']) || ($item['type']??'')!=='number') return false;
    $text=preg_replace('/\s+/u',' ',trim($item['prompt']??''));
    if (!preg_match('/^(?:(?:read|write|record|give|find) the temperature(?: shown| indicated)? (?:on|by|of) (?:each|the|this) thermometer|what (?:temperature does (?:this|the) thermometer show|is the temperature (?:shown )?on (?:this|the) thermometer))[.?:]?\s*(?:_+\s*)?°\s*([CF])\.?$/iuD',$text,$m)) return false;
    $unit=strtoupper($m[1]);
    // C and F are electrical units in the assessment engine.
    $units=stemStudioText($item['units']??'',60);
    if ($units!=='' && $units!=='deg'.$unit)
        throw new InvalidArgumentException(sprintf(_('The prompt already gives the unit. Leave Required units blank for a number, or enter %s.'),'deg'.$unit));
    $diagram=$item['diagram']??null;
    $raw=$diagram['params']['diagram']??null;
    if (($diagram['source']??'')!=='geometry-diagram' || !is_string($raw)) return false;
    $drawing=json_decode($raw,true);
    $scale=$drawing['scales'][0]??null;
    if (($scale['id']??'')!=='worksheetThermometer') return false;
    $level=$scale['level']??null;
    $step=$scale['minor']??null;
    if (($drawing['labels'][0]['text']??'')!=='°'.$unit || !empty($item['variants']) ||
        !is_numeric($level) || !is_numeric($step) || $step<0.1 ||
        abs($level/$step-round($level/$step))>1e-7 || abs($level*10-round($level*10))>1e-7 ||
        !is_numeric($item['number']??null) || (float)$level!==(float)$item['number'])
        throw new InvalidArgumentException(_('Check the thermometer unit, the tick at the liquid level and the matching answer before assigning.'));
    return true;
}

// Only questions about the smallest interval have this contract. A cylinder
// can also be used to estimate a liquid level, volume or displacement.
function stemStudioCheckCylinderInterval(array $item): void {
    if (empty($item['worksheetImport']) || ($item['type']??null)!=='number' ||
        ($item['diagram']['source']??null)!=='geometry-diagram') return;
    $text=preg_replace('/\s+/u',' ',trim($item['prompt']??''));
    if (!preg_match('/^(?:A graduated cylinder can have numerous scales\. )?Determine the value for the minor grids on the cylinder\.(?: [a-z]\))?$/iD',$text)) return;
    $raw=$item['diagram']['params']['diagram']??null;
    $drawing=is_string($raw)?json_decode($raw,true):null;
    $scales=$drawing['scales']??null;
    $scale=$scales[0]??null;
    $labels=$drawing['labels']??null;
    $invalid=_('Check the cylinder labels and tick spacing. The answer must match one small division.');
    $finite=static fn($v)=>(is_int($v)||is_float($v)) && is_finite($v);
    $multiple=static fn($a,$b)=>is_finite($a/$b) && $a>=$b && abs($a/$b-round($a/$b))<=1e-7;
    $decimal='/^[+-]?(?:\d+\.?\d*|\.\d+)$/D';
    $minor=$scale['minor']??null;
    $major=$scale['major']??null;
    $end=$scale['end']??null;
    if (!is_array($scale) || count($scales)!==1 || ($scale['labels']??null)!=='none' ||
        isset($scale['level']) || isset($scale['fill']) || !empty($item['variants']) ||
        !$finite($scale['start']??null) || $scale['start']!=0 || !$finite($end) ||
        !$finite($minor) || !$finite($major) || $minor<=0 || $major<=$minor ||
        $end<2*$major || floor($end/$minor)>=3000 || !$multiple($major,$minor) ||
        !is_array($labels) || !array_is_list($labels) || count($labels)!==3 ||
        (!is_numeric($item['number']??null) || !preg_match($decimal,trim((string)$item['number']))) ||
        (float)$item['number']!==(float)$minor)
        throw new InvalidArgumentException($invalid);
    foreach (['medium','label_every'] as $property) {
        $spacing=$scale[$property]??0;
        if (!$finite($spacing) || ($spacing!=0 && (!$multiple($spacing,$minor) ||
            ($property==='medium' && !$multiple($major,$spacing))))) throw new InvalidArgumentException($invalid);
    }
    // Labels have their own positions. Moving an endpoint can detach
    // every major tick from the printed numbers without changing minor.
    // Match the editor's baseline allowance in stemstudio-cylinder.js.
    $node=static fn($name)=>is_string($name)?($drawing['nodes'][$name]??null):null;
    $point=static fn($p)=>is_array($p) && array_is_list($p) && count($p)===2 && $finite($p[0]) && $finite($p[1]);
    $from=$node($scale['from']??null);
    $to=$node($scale['to']??null);
    if (!$point($from) || !$point($to) || abs($from[0]-$to[0])>1 || $from[1]-$to[1]<1)
        throw new InvalidArgumentException($invalid);
    $gap=($from[1]-$to[1])*$major/$end;
    $baselines=[];
    foreach ($labels as $i=>$label) {
        $value=$label['text']??null;
        $at=$label['at']??$node($label['node']??null);
        $offset=$label['offset']??[0,0];
        $size=$label['size']??18;
        if (!is_string($value) || !preg_match($decimal,trim($value)) ||
            abs((float)$value-$i*$major)>1e-7 || !$point($at) || !$point($offset) || !$finite($size) || $size<=0)
            throw new InvalidArgumentException($invalid);
        $delta=$at[1]+$offset[1]-($from[1]-$i*$gap);
        if ($delta < -1 || $delta>$size*0.55+1) throw new InvalidArgumentException($invalid);
        $baselines[]=$delta-$size/3;
    }
    if (max($baselines)-min($baselines)>2) throw new InvalidArgumentException($invalid);
}

// Reopened imports may have empty optional controls instead of omitted
// properties. Use the same local calculation as verification for both.
// A comparison verdict alone is not evidence for an exact grading rule.
function stemStudioExactImportDefault(array $item): bool {
    if (empty($item['worksheetImport']) || !in_array($item['type']??null,['number','numfunc'],true) ||
        ($item['tolerance']??'')!=='' || ($item['sigfigs']??'')!=='') return false;
    unset($item['answerSeal'],$item['answerCheck']);
    return stemStudioVerifiedArithmetic($item);
}

// A stated or typed tolerance is the margin. Without one, the response must
// also have the key's value.
function stemStudioExpressionExactRules(array $item,array $part,string $index,array &$question): void {
    require_once __DIR__.'/worksheetprecision.php';
    require_once __DIR__.'/../assessment/DecimalComparison.php';
    $tol=\IMathAS\assessment\DecimalComparison::authored(
        stemStudioImportTolerance($item,$part,$item['type']==='multipart'));
    if ($tol===null || $tol<0) throw new InvalidArgumentException(_('Enter a nonnegative absolute tolerance.'));
    if ((float)$tol!=0.0) {
        $question['control'].="\n".'$abstolerance'.$index.' = '.json_encode($tol);
        return;
    }
    $line=static fn(string $name): ?string => preg_match('/^\$'.$name.preg_quote($index,'/').' = (".*"|\'.*\')$/m',
        $question['control'],$m) ? $m[1] : null;
    // A form rule already compares the written expression.
    if (str_contains((string)$line('answerformat'),'sameform')) return;
    $key=$line('answer');
    $variables=$line('variables');
    if ($key===null || $variables===null)
        throw new InvalidArgumentException(_('Check the key and variables, or choose Free response.'));
    if (!str_contains($question['control'],'loadlibrary("stemstudioquantity")'))
        $question['control'].="\n".'loadlibrary("stemstudioquantity")';
    $slot=$index===''?'':','.trim($index,'[]');
    $question['control'].="\n".'$stemexact'.$index.' = 1'."\n".
        'if (!stemstudioexactexpression(getstuans($stuanswers,$thisq'.$slot.'),'.$key.','.$variables.
        ($line('domain')===null?'':','.$line('domain')).')) {'."\n".
        '    $overridescore'.$index.' = 0'."\n".'}';
}

function stemStudioNumberRules(array $item, array $question): array {
    $tickReading = stemStudioCheckThermometer($item);
    stemStudioCheckCylinderInterval($item);
    stemStudioCheckAngleRedraw($item);
    if ($item['type']==='numfunc' && !empty($item['worksheetImport'])) {
        if (stemStudioGradeReducedFraction($item)) return stemStudioReducedFractionRules($question);
        if (stemStudioExactRatioKey($item)) return stemStudioFractionDecimalRules($question);
        if ($proof=stemStudioProvenSubstitution($item)) {
            $question['control'].="\n".'$scoremethod = "studiopolynomial"';
            $hint=sprintf(_('Enter an equivalent polynomial in %s. You can leave factors grouped. Use whole numbers or exact fractions for coefficients.'),$proof['variable']);
            $box="\n\n".'$answerbox';
            $question['text']=str_replace($box,' '.encodeQuickQuestionText($hint).$box,$question['text']);
            return $question;
        }
        $question=stemStudioExpansionRules($item,$question);
        $question=stemStudioCombinedRules($item,$question);
    }
    $proof=stemStudioNumberGradingProof($item);
    if (!empty($proof['allowFraction'])) return stemStudioFractionDecimalRules($question);
    if (($proof['kind']??null)==='Interest calculation in cents') {
        $hint=encodeQuickQuestionText(_('Enter the balance in dollars. Round only the final amount to the nearest cent.'));
        $question['text']=str_replace('$answerbox',$hint.' $answerbox',$question['text']);
    }
    if (!empty($item['worksheetImport']) && $item['type']==='number' && stemStudioAllowsFractionAndDecimal($item['prompt']))
        throw new InvalidArgumentException(_('Check the key and fraction or decimal directions. For a custom grading rule, choose Free response.'));
    $exactDefault=$proof!==null || stemStudioExactImportDefault($item);
    foreach ($item['type'] === 'multipart' ? $item['parts'] : [$item] as $i=>$part) {
        $index = $item['type'] === 'multipart' ? "[$i]" : '';
        // Relative error can give credit for a neighbouring integer or
        // a rounded fraction. Only exact, independently recognizable
        // imported arithmetic gets this default. Preserve authored rules.
        $arithmetic=!empty($item['worksheetImport']) && empty($item['variants']) &&
            !preg_match('/[₀-₉]/u',$part['prompt']??'') &&
            !array_intersect(array_keys($part),['domainmin','domainmax','sigfigs','units']) &&
            in_array($part['type'],['number','numfunc'],true);
        if ($exactDefault) $part['tolerance']='0';
        if (!empty($item['worksheetImport']) && empty($item['variants']) &&
            stemStudioGradePercentFraction($part,$index===''?'':$item['prompt'])) {
            $question['control'].="\n".'$abstolerance'.$index.' = 0'.
                "\n".'$requiretimes'.$index.' = "'.stemStudioPercentFractionFormat().'"';
            continue;
        }
        if ($part['type']==='numfunc' && ($arithmetic || $exactDefault) && ($part['variables']??'')==='x' &&
            ($fraction=stemStudioFractionProblem(stemStudioPlainProblem($part['prompt']))) &&
            ($part['expression']??'')===implode('/',$fraction)) {
            $tol=filter_var(($part['tolerance']??'')===''?'0':$part['tolerance'],FILTER_VALIDATE_FLOAT);
            if ($tol===false || !is_finite($tol) || $tol<0) throw new InvalidArgumentException(_('Enter a nonnegative absolute tolerance.'));
            $question['control'].="\n".'$abstolerance'.$index.' = '.json_encode($tol);
            continue;
        }
        // An imported expression takes no margin that nobody stated either.
        if (!empty($item['worksheetImport']) && $part['type']==='numfunc')
            stemStudioExpressionExactRules($item,$part,$index,$question);
        if ($part['type'] !== 'number') continue;
        if ($arithmetic && !array_key_exists('tolerance',$part) &&
            ($rule=stemStudioIndependentNumber(stemStudioPlainProblem($part['prompt']))) &&
            is_int($rule[0]) && is_numeric($part['number']??null) && (float)$rule[0]===(float)$part['number'])
            $part['tolerance']='0';
        // An imported field also takes the other ways of writing its number.
        if (($form=stemStudioNumberFormToken($item,$i,$part))!=='') {
            $question['control'].="\n".'$answerformat'.$index.' = "'.$form.'"';
            if ($form===STEM_STUDIO_NUMBER_FORM.'percent') {
                $box='$answerbox'.$index;
                $question['text']=str_replace($box,encodeQuickQuestionText(_('Percent (the % sign is optional)')).' '.$box,$question['text']);
            }
        }
        $units = stemStudioText($part['units'] ?? '', 60);
        if (array_key_exists('exactUnit',$part) && !is_bool($part['exactUnit'])) {
            throw new InvalidArgumentException(_('Check the unit symbol setting.'));
        }
        if (!empty($part['exactUnit'])) {
            $question['control'].="\n".'$requiretimes'.$index.' = "'.stemStudioUnitSymbolRule($units).'"';
            if (!isset($part['pin'])) {
                $box='$answerbox'.$index;
                $question['text']=str_replace($box,stemStudioUnitSymbolHint($part).'<br>'.$box,$question['text']);
            }
        }
        if ($units !== '') {
            if (!preg_match('~^[a-zA-Z][a-zA-Z0-9 ^*/.-]*$~D', $units)) {
                throw new InvalidArgumentException(_('Enter units such as m, kg or cm/s^2.'));
            }
            $question['control'] .= "\n" . '$answerformat' . $index . ' = "units"' .
                "\n" . '$answer' . $index . ' = ' . '$answer' . $index . ' . " ' . $units . '"';
        }
        // A relative default can award a different tick at high readings.
        // An explicit absolute tolerance always belongs to the teacher.
        if ($tickReading && ($part['tolerance'] ?? '') === '') $part['tolerance'] = '0';
        // An imported number takes no margin that nobody stated.
        if (!empty($item['worksheetImport']) && ($part['sigfigs'] ?? '') === '') {
            require_once __DIR__.'/worksheetprecision.php';
            $part['tolerance'] = stemStudioImportTolerance($item,$part,$item['type']==='multipart');
        }
        if (($part['tolerance'] ?? '') !== '') {
            require_once __DIR__.'/../assessment/DecimalComparison.php';
            $tol = \IMathAS\assessment\DecimalComparison::authored($part['tolerance']);
            if ($tol === null || $tol<0) throw new InvalidArgumentException(_('Enter a nonnegative absolute tolerance.'));
            $question['control'] .= "\n" . '$abstolerance' . $index . ' = ' . json_encode($tol);
        }
        if (($part['sigfigs'] ?? '') !== '') {
            $digits = filter_var($part['sigfigs'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>12]]);
            if (!$digits) throw new InvalidArgumentException(_('Choose 1 to 12 significant figures.'));
            $question['control'] .= "\n" . '$reqsigfigs' . $index . ' = "=' . $digits . '"';
            // Only newly compiled Studio measurements use exact significant-figure
            // rounding. Preserve a pre-existing whole or same-part score method.
            if ($units!=='' && !preg_match('/^\s*\$scoremethod(?:'.preg_quote($index,'/').')?\s*=/m', $question['control'])) {
                $question['control'] .= "\n" . '$scoremethod' . $index . ' = "studiosigunits"';
            }
        }
    }
    return $question;
}
