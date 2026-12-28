<?php
// Validate the rendered controls on each version. Keep this in step with
// javascript/stemwidgets.js. The actual grading test is shared in check.php.

function plotList(DOMElement $g, string $key, string $separator = '|'): array {
    return $g->hasAttribute($key) ? array_map('trim', explode($separator, $g->getAttribute($key))) : [];
}

function plotValue(DOMElement $g, string $key, $default = null): ?float {
    if (!$g->hasAttribute($key)) {
        return $default;
    }
    $raw = $g->getAttribute($key);
    return is_numeric($raw) && is_finite((float)$raw) ? (float)$raw : null;
}

function plotNumbers(DOMElement $g, string $key, string $separator = '|'): array {
    $values = plotList($g, $key, $separator);
    foreach ($values as $value) {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return [];
        }
    }
    return array_map('floatval', $values);
}

function plotHas(DOMElement $g, string ...$keys): int {
    return count(array_filter($keys, fn($key) => $g->hasAttribute("data-$key")));
}

// Keep the scale and step defaults in sync with entry() in stemwidgets.js.
// A correct answer must be reachable at the advertised precision, including
// when the underlying calculated field normally accepts a fraction.
function entryError(DOMXPath $xp, DOMElement $entry, array $types, array $key, callable $score): ?string {
    $inputs = $xp->query('.//input[starts-with(@name, "qn")] | .//select | .//textarea', $entry);
    if ($entry->tagName !== 'span' || $inputs->length !== 1 || $inputs->item(0)->getAttribute('type') !== 'text'
            || $xp->query('ancestor::*[contains(concat(" ", normalize-space(@class), " "), " stem-entry ")]', $entry)->length) {
        return 'use one text answer box inside each span.stem-entry';
    }
    $name = $inputs->item(0)->getAttribute('name');
    $i = $name === 'qn0' ? 0 : (int)substr($name, 2) - 1000;
    $mode = $entry->hasAttribute('data-mode') ? $entry->getAttribute('data-mode') : 'number';
    $settings = [
        'number' => [-INF, INF, null], 'count' => [0, INF, 0], 'probability' => [0, 1, 4],
        'percent' => [0, 100, 2], 'percentile' => [0, 100, 0], 'correlation' => [-1, 1, 4],
        'zscore' => [-INF, INF, 2], 'term' => [-INF, INF, null],
    ];
    if (!isset($settings[$mode])) {
        return 'unknown stem-entry mode';
    }
    [$min, $max, $places] = $settings[$mode];
    if ($entry->hasAttribute('data-places')) {
        $digits = $entry->getAttribute('data-places');
        if (!preg_match('/^[0-9]$/D', $digits) || $mode === 'term' || ($mode === 'count' && $digits !== '0')) {
            return 'stem-entry needs 0 to 9 decimal places, zero for counts and none for text';
        }
        $places = (int)$digits;
    }
    $allowed = $mode === 'term' ? ['string'] : ['number', 'calculated'];
    if (!in_array($types[$i] ?? '', $allowed, true)) {
        return "stem-entry mode $mode needs a " . implode(' or ', $allowed) . ' answer';
    }
    if ($places === null) {
        return null;
    }
    // The engine wraps displayed fractions in AsciiMath delimiters.
    $value = trim($key[$i][$name] ?? '', '`');
    if (preg_match('~^([+-]?\d+)\s*/\s*(\d+)$~D', $value, $parts) && (float)$parts[2] > 0) {
        $value = (float)$parts[1] / (float)$parts[2];
    }
    if (!is_numeric($value) || !is_finite((float)$value) || $value < $min || $value > $max) {
        return "stem-entry needs a value in the $mode range for part " . ($i + 1);
    }
    $stop = number_format((float)$value, $places, '.', '');
    if (($score($i, [$name => $stop]) ?? 0) < 0.999) {
        return 'stem-entry precision cannot reach a correct answer for part ' . ($i + 1);
    }
    return null;
}

// Compare ungraded curves with the same horizontal and vertical scales.
// A text alternative must still explain each model without the widget.
function validCurvePair(DOMXPath $xp, DOMElement $root): bool {
    $plots = $xp->query('./div[contains(concat(" ", normalize-space(@class), " "), " stem-density ")]', $root);
    if ($plots->length !== 2 || $xp->query('.//input | .//select | .//textarea | .//button', $root)->length) {
        return false;
    }
    $labels = [];
    foreach ($plots as $plot) {
        $alt = $xp->query('.//*[contains(concat(" ", normalize-space(@class), " "), " stem-plot-alt ")]', $plot)->item(0);
        $label = trim($plot->getAttribute('data-label'));
        $cuts = plotNumbers($plot, 'data-cuts');
        $shade = $plot->getAttribute('data-shade');
        if (!$alt || trim($alt->textContent) === '' || $label === '' || isset($labels[$label])
            || $plot->getAttribute('data-kind') !== 'normal' || $plot->hasAttribute('data-bounds')
            || plotValue($plot, 'data-mean', 0) === null || !(plotValue($plot, 'data-sd', 1) > 0)
            || ($plot->hasAttribute('data-cuts') && !$cuts) || count($cuts) > 2
            || (count($cuts) === 2 && $cuts[0] >= $cuts[1])
            || !in_array($shade, ['', 'left', 'right', 'middle', 'tails'], true)
            || ($shade !== '' && !$cuts) || (in_array($shade, ['middle', 'tails'], true) && count($cuts) !== 2)) {
            return false;
        }
        $labels[$label] = true;
    }
    return true;
}

function plotNames(DOMXPath $xp, DOMElement $g, string $class = ''): array {
    $path = $class === '' ? '.' : './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]';
    $names = [];
    foreach ($xp->query($path . '//input[@type="text"]', $g) as $input) {
        $names[] = $input->getAttribute('name');
    }
    return $names;
}

function plotSource(DOMXPath $xp, string $name): ?DOMElement {
    $source = null;
    foreach ($xp->query('//*[@data-source]') as $node) {
        if ($node->getAttribute('data-source') === $name) {
            if ($name === '' || $source !== null) {
                return null;
            }
            $source = $node;
        }
    }
    return $source;
}

function plotInputs(DOMXPath $xp, DOMElement $g): array {
    $names = [];
    $refs = plotList($g, 'data-inputs') ?: plotList($g, 'data-input');
    if ($refs) {
        foreach ($refs as $name) {
            $node = plotSource($xp, $name);
            if (!$node || count($fields = plotNames($xp, $node)) !== 1) {
                return [];
            }
            $names[] = $fields[0];
        }
        return count($names) === count(array_unique($names)) ? $names : [];
    }
    return plotNames($xp, $g, 'stem-value') ?: plotNames($xp, $g);
}

// Radio labels are paired with their own ids, even when the engine shuffles
// the answer choices. A total count of spans cannot detect a mislabeled option.
function plotRadioLabels(DOMXPath $xp, DOMElement $source): array {
    $labels = [];
    $group = null;
    foreach ($xp->query('.//input[@type="radio" or @type="checkbox"]', $source) as $input) {
        $group ??= $input->getAttribute('name');
        if ($input->getAttribute('type') !== 'radio' || $input->getAttribute('name') !== $group) {
            return [];
        }
        $id = $input->getAttribute('id');
        if (!preg_match('/^[\w-]+$/', $id)) {
            return [];
        }
        $label = $xp->query('.//label[@for="' . $id . '"]', $source);
        if ($label->length !== 1) {
            return [];
        }
        $labels[] = $label->item(0);
    }
    return $labels;
}

function validAxisModel(DOMXPath $xp, DOMElement $g, array $names): bool {
    $kind = $g->getAttribute('data-kind');
    $side = $g->getAttribute('data-shade');
    $params = [
        'normal' => ['mean', 'sd'], 't' => ['df'], 'f' => ['df', 'df2'],
        'chi' => ['df'], 'exponential' => ['rate'], 'uniform' => [], 'selected' => []
    ];
    $n = plotValue($g, 'data-n', 1);
    if (!isset($params[$kind]) || !($n >= 1 && floor($n) == $n)
            || !in_array($side, ['', 'left', 'right', 'tails', 'choice'], true)
            || ($side === 'tails' && !in_array($kind, ['normal', 't'], true))
            || (in_array($kind, ['chi', 'f', 'exponential'], true) && plotValue($g, 'data-min') < 0)) {
        return false;
    }
    if ($side === 'choice') {
        $tails = $xp->query('//div[contains(concat(" ", normalize-space(@class), " "), " stem-tail ")]');
        $matches = [];
        foreach ($tails as $tail) {
            if (!$g->hasAttribute('data-tail') || $tail->getAttribute('data-tail') === $g->getAttribute('data-tail')) {
                $matches[] = $tail;
            }
        }
        if (count($matches) !== 1) {
            return false;
        }
        $labels = array_map(fn($label) => trim($label->textContent), plotRadioLabels($xp, $matches[0]));
        if (count($labels) !== 3 || array_diff(['Left tail', 'Right tail', 'Two tails'], $labels)) {
            return false;
        }
    }
    if ($kind === 'selected') {
        $source = plotSource($xp, $g->getAttribute('data-model-from'));
        if (!$source || count($labels = plotRadioLabels($xp, $source)) < 2) {
            return false;
        }
        foreach ($labels as $label) {
            $models = $xp->query('.//*[@data-model]', $label);
            if ($models->length !== 1) {
                return false;
            }
            $model = $models->item(0);
            $choice = $model->getAttribute('data-model');
            if ($choice === 'scale') {
                continue;
            }
            if (!in_array($choice, ['normal', 't', 'chi', 'f'], true)
                    || (in_array($choice, ['chi', 'f'], true) && plotValue($g, 'data-min') < 0)) {
                return false;
            }
            foreach ($params[$choice] as $key) {
                if ($model->hasAttribute("data-$key")) {
                    $value = plotValue($model, "data-$key");
                    if ($value === null || ($key !== 'mean' && $value <= 0)) {
                        return false;
                    }
                } else {
                    $params['selected'][$key] = $key;
                }
            }
        }
        foreach (['mean', 'sd', 'df', 'df2'] as $key) {
            if ($g->hasAttribute("data-$key-from")) {
                $params['selected'][$key] = $key;
            }
        }
    }
    foreach ($params[$kind] as $param) {
        $attr = 'data-' . $param;
        if ($g->hasAttribute($attr . '-from')) {
            $node = plotSource($xp, $g->getAttribute($attr . '-from'));
            if (!$node || $g->hasAttribute($attr) || count($fields = plotNames($xp, $node)) !== 1
                    || in_array($fields[0], $names, true)) {
                return false;
            }
        } elseif ($param === 'mean' ? plotValue($g, $attr, 0) === null : !(plotValue($g, $attr, $param === 'sd' ? 1 : null) > 0)) {
            return false;
        }
    }
    return true;
}

function seriesCount(DOMXPath $xp, DOMElement $g, array $names): int {
    $labels = plotList($g, 'data-labels');
    $xs = plotNames($xp, $g, 'stem-x');
    $n = count($labels ?: $xs);
    $steps = $g->getAttribute('data-type') === 'steps';
    $shared = $g->getAttribute('data-shared') === '1';
    $observed = plotList($g, 'data-observed', ',');
    $cdf = plotList($g, 'data-cumulative', ',');
    $max = plotValue($g, 'data-max');
    if ($n < 2 || $n > 12 || ($xs && $labels) || in_array('', $labels, true) || array_intersect($names, $xs)
            || (!$steps && $g->getAttribute('data-type') !== 'bars') || ($steps && ($shared || $observed || $cdf))
            || ($observed && ($cdf || count($observed) !== $n)) || ($cdf && count($cdf) !== $n)) {
        return 0;
    }
    foreach ($observed ?: $cdf as $i => $value) {
        if ($observed && str_starts_with($value, '@')) {
            $source = plotSource($xp, substr($value, 1));
            if (!$source || count($fields = plotNames($xp, $source)) !== 1 || array_intersect($names, $fields)) {
                return 0;
            }
        } elseif (!is_numeric($value) || $value < 0 || $value > $max || ($cdf && $i && $value < $cdf[$i - 1])) {
            return 0;
        }
    }
    return $shared ? 1 : $n;
}

function validEventPlot(DOMXPath $xp, DOMElement $g, array $options): bool {
    $view = $g->getAttribute('data-view');
    $fields = $xp->query('.//input[@type="checkbox"]', $g);
    $n = $fields->length;
    if ($n < 2 || $n > 36 || !in_array($view, ['grid', 'tiles', 'counts', 'spinner', 'die', 'coins'], true)) {
        return false;
    }
    $name = explode('[', $fields->item(0)->getAttribute('name'))[0];
    $labels = array_values($options[$name] ?? []);
    if (count($labels) !== $n || count(array_unique($labels)) !== $n || in_array('', $labels, true)
            || ($view === 'spinner' && $n > 12)) {
        return false;
    }
    if ($view === 'counts' || $view === 'die') {
        $values = preg_replace('/^x\s*=\s*/i', '', str_replace('`', '', $labels));
        if (count(array_filter($values, 'is_numeric')) !== $n || count(array_unique($values, SORT_NUMERIC)) !== $n) {
            return false;
        }
        sort($values, SORT_NUMERIC);
        if ($view === 'die' && $values != range(1, $n)) {
            return false;
        }
    } elseif ($view === 'coins') {
        if (!in_array($n, [4, 8], true) || count(preg_grep($n === 4 ? '/^[HT]{2}$/' : '/^[HT]{3}$/', $labels)) !== $n) {
            return false;
        }
    }
    $order = plotList($g, 'data-order');
    if (($order && (count($order) !== $n || array_diff($labels, $order)))
            || ($g->hasAttribute('data-details') && (!$order || count(plotList($g, 'data-details')) !== $n))) {
        return false;
    }
    foreach (['heights' => $n, 'lambda' => 1, 'trials' => 1, 'chance' => 1] as $key => $count) {
        $attr = "data-$key-from";
        if ($g->hasAttribute($attr)) {
            $node = plotSource($xp, $g->getAttribute($attr));
            if (!$node || count(plotNames($xp, $node)) !== $count) {
                return false;
            }
        }
    }
    $models = plotHas($g, 'heights-from', 'trials-from', 'lambda-from');
    return $g->hasAttribute('data-trials-from') === $g->hasAttribute('data-chance-from')
        && $models <= 1 && (!$models || $view === 'counts');
}

function validPlanningPlot(DOMXPath $xp, DOMElement $g, array $names): bool {
    if (plotHas($g, 'critical', 'level') !== 1 || plotHas($g, 'sigma', 'proportion', 'proportion-from') !== 1
            || plotValue($g, 'data-min') !== 1.0 || plotValue($g, 'data-step') !== 1.0
            || plotValue($g, 'data-max') > 1e6 || !(plotValue($g, 'data-goal') > 0)
            || !(plotValue($g, 'data-compare', 1) > 0) || !(plotValue($g, 'data-critical', 1) > 0)
            || ($g->hasAttribute('data-level') && !in_array(plotValue($g, 'data-level'), [80, 90, 93, 95, 98, 99]))) {
        return false;
    }
    if ($g->hasAttribute('data-sigma')) {
        return plotValue($g, 'data-sigma') > 0;
    }
    if ($g->hasAttribute('data-proportion')) {
        $p = plotValue($g, 'data-proportion');
        return $p > 0 && $p < 1;
    }
    $source = plotSource($xp, $g->getAttribute('data-proportion-from'));
    if (!$source) {
        return false;
    }
    $fields = plotNames($xp, $source);
    if (!$xp->query('.//input[@type="radio" or @type="checkbox"]', $source)->length) {
        return count($fields) === 1 && !array_intersect($fields, $names);
    }
    $labels = plotRadioLabels($xp, $source);
    if ($fields || count($labels) < 2) {
        return false;
    }
    $numeric = false;
    foreach ($labels as $label) {
        $p = $xp->query('.//*[@data-proportion]', $label);
        $value = $p->length ? $p->item(0)->getAttribute('data-proportion') : trim($label->textContent, " \t\n\r`");
        if ($p->length > 1 || ($value !== 'none' && (!is_numeric($value) || $value <= 0 || $value >= 1))) {
            return false;
        }
        $numeric = $numeric || $value !== 'none';
    }
    return $numeric;
}

function validTrialPlot(DOMElement $g): bool {
    $n = plotValue($g, 'data-trials');
    $faces = plotValue($g, 'data-faces');
    $cut = plotValue($g, $g->hasAttribute('data-above') ? 'data-above' : 'data-below');
    return plotHas($g, 'above', 'below') === 1 && $n >= 1 && $n <= 1000 && floor($n) === $n
        && plotValue($g, 'data-max') === $n && plotValue($g, 'data-min') === 0.0 && plotValue($g, 'data-step') === 1.0
        && $faces >= 2 && $faces <= 100 && floor($faces) === $faces && $cut >= 1 && $cut <= $faces;
}

function validComparisonPlot(DOMElement $g): bool {
    if (plotValue($g, 'data-min') !== 0.0 || plotValue($g, 'data-max') !== 100.0) {
        return false;
    }
    if ($g->hasAttribute('data-widths')) {
        $widths = plotNumbers($g, 'data-widths');
        return !plotHas($g, 'inside', 'total') && count($widths) === 2 && min($widths) > 0;
    }
    $total = plotValue($g, 'data-total');
    $inside = plotValue($g, 'data-inside');
    return $total >= 1 && $total <= 200 && floor($total) === $total && $inside !== null
        && $inside >= 0 && $inside <= $total && floor($inside) === $inside;
}

function validBins(DOMElement $g): bool {
    $edges = plotNumbers($g, 'data-edges');
    $counts = plotNumbers($g, 'data-frequencies');
    if (count($counts) < 2 || count($counts) > 20 || count($edges) !== count($counts) + 1 || max($counts) <= 0) {
        return false;
    }
    foreach ($counts as $i => $v) {
        $width = $edges[$i + 1] - $edges[$i];
        if ($v < 0 || floor($v) !== $v || $width <= 0 || abs($width - ($edges[1] - $edges[0])) >= 1e-7) {
            return false;
        }
    }
    return true;
}

function validFitData(DOMXPath $xp, DOMElement $g): bool {
    $x = plotNumbers($g, 'data-x');
    $y = plotNumbers($g, 'data-y');
    if (count($x) < 2 || count($x) > 500 || count($x) !== count($y) || count(plotNames($xp, $g)) !== 2
            || $xp->query('.//select | .//textarea | .//input[@type="radio" or @type="checkbox" or @data-mq]', $g)->length) {
        return false;
    }
    foreach (['x' => $x, 'y' => $y] as $axis => $values) {
        $lo = plotValue($g, 'data-' . $axis . 'min', -INF);
        $hi = plotValue($g, 'data-' . $axis . 'max', INF);
        if ($lo === null || $hi === null || $lo >= $hi || $lo > min($values) || $hi < max($values)) {
            return false;
        }
    }
    return true;
}

// Use the same stop origins as the prediction widget. The spread always
// starts at zero even when the scale for the center starts below zero.
function samplingRange(DOMElement $g): ?array {
    $mu = plotValue($g, 'data-mean');
    $sd = plotValue($g, 'data-sd');
    $n = plotValue($g, 'data-n');
    $step = plotValue($g, 'data-step');
    $points = plotNumbers($g, 'data-points', ',');
    if ($mu === null || !($sd > 0) || !($n >= 2 && $n <= 500 && floor($n) === $n)
            || !($step > 0 && abs(1 / $step - round(1 / $step)) < 1e-6)
            || ($g->hasAttribute('data-center') && !in_array($g->getAttribute('data-center'), ['0', '1'], true))
            || ($g->hasAttribute('data-points') && (count($points) < 2 || count($points) > 200))
            || ($g->hasAttribute('data-population') && ($g->getAttribute('data-population') !== 'positive' || $mu <= 0 || $points))) {
        return null;
    }
    $unit = max($step, pow(10, floor(log10($sd))));
    $radius = ceil(3 * $sd / $unit) * $unit;
    return [$mu - $radius, $mu + $radius, $step];
}

function scaleSetupError(DOMXPath $xp, DOMElement $g, array $names, bool $precision): ?string {
    $plan = plotHas($g, 'goal', 'critical', 'level', 'compare', 'sigma', 'proportion', 'proportion-from');
    $trial = plotHas($g, 'trials', 'above', 'below', 'faces');
    $compare = plotHas($g, 'widths', 'total', 'inside');
    $residual = $g->hasAttribute('data-residuals-from');
    $extras = count(array_filter([$plan, $trial, $compare, $residual]));
    if (!$precision && ($extras || plotHas($g, 'kind', 'shade', 'mode', 'orientation', 'points', 'marker', 'label'))) {
        return 'add data-precision="1" and a data-step to use these stem-axis settings';
    }
    if ($extras > 1) {
        return 'use separate axes for sample size, trials, comparisons and residuals';
    }
    if (plotHas($g, 'orientation')) {
        if ($g->getAttribute('data-orientation') !== 'vertical'
                || plotHas($g, 'kind', 'mode', 'points') || $plan || $trial || $compare || $residual) {
            return 'use data-orientation="vertical" on a plain scale without a curve, mode or extra plot';
        }
    }
    if ($residual) {
        $source = plotSource($xp, $g->getAttribute('data-residuals-from'));
        if (!$source || !in_array('stem-scatter', preg_split('/\s+/', $source->getAttribute('class')), true)
                || !validFitData($xp, $source) || array_intersect($names, plotNames($xp, $source))) {
            return 'data-residuals-from needs a matching scatter plot with separate intercept and slope fields';
        }
        if ($g->getAttribute('data-mode') !== 'distance' || plotValue($g, 'data-marker') !== 0.0) {
            return 'a residual band needs data-mode="distance" and data-marker="0"';
        }
    }
    if (($plan || $trial || $compare) && (count($names) !== 1 || plotHas($g, 'kind', 'mode', 'points'))) {
        return 'use a single number field and omit data-kind, data-mode and data-points for this scale';
    }
    if ($plan && !validPlanningPlot($xp, $g, $names)) {
        return 'invalid planning scale. Start at 1, step by 1 and give a positive goal, a level or critical value, and either sigma or a proportion';
    }
    if ($trial && !validTrialPlot($g)) {
        return 'invalid trial scale. Use whole counts from 0 through data-trials, set data-faces and choose either data-above or data-below';
    }
    if ($compare && !validComparisonPlot($g)) {
        return 'invalid comparison scale. Use 0 to 100 and supply two positive widths or an inside count between 0 and the total';
    }
    return null;
}
