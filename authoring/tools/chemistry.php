<?php
// The formula picker handles neutral formulas with at most one level of
// parentheses. Validate the printed tokens without inferring a student answer.
function chemistrySymbols(string $formula): array {
    $plain = strtr($formula, array_combine(mb_str_split('₀₁₂₃₄₅₆₇₈₉'), range(0, 9)));
    $atom = '[A-Z][a-z]?[0-9]{0,3}';
    if (mb_strlen($formula) > 64 || !preg_match("/^(?:$atom|\\((?:$atom)+\\)[0-9]{0,3})+$/D", $plain)
            || preg_match('/(?<![0-9])0+(?![0-9])/', $plain)) {
        return [];
    }
    preg_match_all('/[A-Z][a-z]?/', $plain, $symbols);
    return array_unique($symbols[0]);
}

// Read a printed ion as [body, charge magnitude, sign, polyatomic]. Accept only
// the superscript charge the drawing understands.
function chemistryIon(string $ion): ?array {
    if (mb_strlen($ion) > 64 || !preg_match('/^([A-Z][A-Za-z₀-₉0-9]*)([⁰¹²³⁴⁵⁶⁷⁸⁹]*)([⁺⁻])$/uD', $ion, $m)
            || !chemistrySymbols($m[1])) {
        return null;
    }
    $charge = $m[2] === '' ? 1 : (int)strtr($m[2], array_combine(mb_str_split('⁰¹²³⁴⁵⁶⁷⁸⁹'), range(0, 9)));
    return $charge >= 1 && $charge <= 4 ? [$m[1], $charge, $m[3], preg_match_all('/[A-Z0-9₀-₉]/u', $m[1]) > 1] : null;
}

// Neutral formula for a pair of ions, used only to match printed checkboxes.
function chemistrySalt(array $cation, array $anion): string {
    for ($divisor = $cation[1]; $cation[1] % $divisor || $anion[1] % $divisor; $divisor--);
    $part = function (array $ion, int $n): string {
        $body = $n > 1 && $ion[3] ? '(' . $ion[0] . ')' : $ion[0];
        return $body . ($n > 1 ? strtr((string)$n, array_combine(range(0, 9), mb_str_split('₀₁₂₃₄₅₆₇₈₉'))) : '');
    };
    return $part($cation, intdiv($anion[1], $divisor)) . $part($anion, intdiv($cation[1], $divisor));
}

// Validate a single matching exercise by the printed row labels. The player
// shuffles both sides and uses the resulting option indices at run time.
function chemistryMatching(DOMXPath $xp, DOMElement $g, ?array $names, ?string $pattern = null,
        array|int|null $expected = null, int $optionLength = 64): bool {
    $options = [];
    foreach ($xp->query('.//ul[contains(concat(" ", normalize-space(@class), " "), " matchans ")]/li', $g) as $li) {
        $parts = $xp->query('./node()[not(self::span[@class="matchletter"])]', $li);
        $option = trim(implode('', array_map(fn($p) => $p->textContent, iterator_to_array($parts))));
        if ($option === '' || mb_strlen($option) > $optionLength || ($pattern && !preg_match($pattern, $option))) {
            return false;
        }
        $options[] = $option;
    }
    if (count($options) < 2 || count($options) > 12 || count(array_unique($options)) !== count($options)) {
        return false;
    }
    if (is_int($expected) && count($options) !== $expected
            || is_array($expected) && (count($options) !== count($expected) || array_diff($options, $expected))) {
        return false;
    }
    $values = array_merge(['-'], array_map('strval', array_keys($options)));
    $found = [];
    $group = null;
    foreach ($g->getElementsByTagName('select') as $field) {
        $id = $field->getAttribute('id');
        $name = explode('-', $field->getAttribute('name'))[0];
        $group ??= $name;
        if (!preg_match('/^[\w-]+$/D', $id) || !str_starts_with($name, 'qn') || $name !== $group
                || array_map(fn($o) => $o->getAttribute('value'), iterator_to_array($field->getElementsByTagName('option'))) !== $values) {
            return false;
        }
        $found[] = trim($xp->query('.//label[@for="' . $id . '"]', $g)->item(0)->textContent ?? '');
    }
    if ($names === null) {
        // Formula sorts get their names directly from the shuffled rows.
        $names = $found;
        foreach ($names as $name) {
            if (mb_strlen($name) > 64 || !preg_match('/^(?:[A-Z][a-z]?[₀-₉]*)+$/uD', $name)) {
                return false;
            }
        }
    }
    return $names && count(array_unique($names)) === count($names) && count($found) === count($names) && !array_diff($names, $found);
}

// Match each observation to a printed sample in every sort. The engine
// shuffles the rows and the option letters separately for each question part.
function chemistrySamples(DOMXPath $xp, DOMElement $g, int $selects): bool {
    $samples = plotList($g, 'data-samples');
    $labels = plotList($g, 'data-labels');
    $notes = plotList($g, 'data-observations');
    $mode = $g->getAttribute('data-display');
    $paired = $mode === 'paired';
    $count = $paired ? 1 : count($labels);
    if (!in_array($mode, ['sort', 'paired', 'evidence'], true) || count($samples) < 2 || count($samples) > 8
            || count(array_unique($samples)) !== count($samples) || count($labels) < 1 || count($labels) > 2
            || count(array_unique($labels)) !== count($labels) || $selects !== $count * count($samples)
            || array_filter(array_merge($labels, $samples), fn($s) => $s === '' || mb_strlen($s) > 64)
            || ($notes && count($notes) !== count($samples))
            || array_filter($notes, fn($s) => $s === '' || mb_strlen($s) > 200)) {
        return false;
    }
    $expected = null;
    if ($paired) {
        $pieces = plotList($g, 'data-pieces');
        if (count($labels) !== 2 || count($pieces) !== 4 || $pieces[0] === $pieces[1] || $pieces[2] === $pieces[3]
                || array_filter($pieces, fn($s) => $s === '' || mb_strlen($s) > 64)) {
            return false;
        }
        $expected = plotList($g, 'data-pairs');
        if (!$expected) {
            foreach ([0, 1] as $a) {
                foreach ([2, 3] as $b) {
                    $expected[] = $pieces[$a] . ' · ' . $pieces[$b];
                }
            }
        }
        if (count($expected) !== 4 || count(array_unique($expected)) !== 4) {
            return false;
        }
    } elseif ($g->hasAttribute('data-pieces') || $g->hasAttribute('data-pairs')) {
        return false;
    }
    $blocks = $xp->query('./div[contains(concat(" ", normalize-space(@class), " "), " stem-work ")]', $g);
    $groups = [];
    foreach ($blocks as $k => $block) {
        $categories = $mode === 'evidence' && $k === 0;
        $reasons = $mode === 'evidence' && $k === 1;
        if (!chemistryMatching($xp, $block, $samples, null, $categories ? 2 : $expected, $reasons ? 200 : 64)) {
            return false;
        }
        $groups[] = explode('-', $block->getElementsByTagName('select')->item(0)->getAttribute('name'))[0];
    }
    return count($groups) === $count && count(array_unique($groups)) === $count;
}

// Each half of a name or formula has two choices. All four combinations
// must map to distinct printed options in the same radio group.
function chemistryNameParts(DOMXPath $xp, DOMElement $g, int $groups): bool {
    $pattern = match ($g->getAttribute('data-display')) {
        'prefix' => '/^([a-z]+) ([a-z]+)$/iD',
        'hydrate-name' => '/^(.+) ([a-z]+hydrate)$/iD',
        'hydrate-formula' => '/^([A-Z][A-Za-z₀-₉()]*)·([1-9]\d?H₂O)$/uD',
        'acid-formula' => '/^(H[₂-₉]?)([A-Z][a-z]?O[₂-₉]?\(aq\))$/uD',
        default => null
    };
    $names = plotList($g, 'data-labels');
    $rows = $groups === 1 ? [$g] : iterator_to_array($g->getElementsByTagName('fieldset'));
    if (!$pattern || $groups < 1 || $groups > 6 || count($rows) !== $groups || count($names) !== $groups
            || count(array_unique($names)) !== $groups || array_filter($names, fn($s) => !$s || mb_strlen($s) > 64)) {
        return false;
    }
    foreach ($rows as $row) {
        $left = $right = $pairs = [];
        foreach (plotRadioLabels($xp, $row) as $label) {
            $value = trim($label->textContent);
            if (mb_strlen($value) > 64 || !preg_match($pattern, $value, $m)) {
                return false;
            }
            $left[$m[1]] = $right[$m[2]] = $pairs[$value] = true;
        }
        if (count($left) !== 2 || count($right) !== 2 || count($pairs) !== 4) {
            return false;
        }
    }
    return true;
}

function chemistryGrid(DOMElement $g): bool {
    $groups = plotList($g, 'data-groups');
    $periods = plotList($g, 'data-periods');
    foreach ([[18, $groups], [7, $periods]] as [$limit, $labels]) {
        if (count($labels) < 2 || count($labels) > 4) {
            return false;
        }
        foreach ($labels as $k => $n) {
            if (!preg_match('/^[1-9]\d?$/D', $n) || $n > $limit || ($k && $n <= $labels[$k - 1])) {
                return false;
            }
        }
    }
    $symbols = plotList($g, 'data-symbols');
    return count($symbols) === count($groups) * count($periods) && count(array_unique($symbols)) === count($symbols)
        && !array_filter($symbols, fn($s) => !preg_match('/^[A-Z][a-z]?$/D', $s));
}

function chemistryReading(string $s): bool {
    return preg_match('/^\d+(?:\.\d{1,6})?$/D', $s) && $s > 0 && $s <= 1000000;
}

// Only the printed names and readings belong here. Neither the order of
// temperatures nor the letters assigned by the engine determine a choice.
function chemistryContact(DOMXPath $xp, DOMElement $g): bool {
    $samples = plotList($g, 'data-samples');
    $readings = plotList($g, 'data-readings');
    $options = plotList($g, 'data-options');
    $names = plotList($g, 'data-labels');
    if (count($samples) !== 2 || $samples[0] === $samples[1] || count($readings) !== 2
            || array_filter($readings, fn($v) => !preg_match('/^-?\d{1,4}(?:\.\d{1,3})?$/D', $v) || $v < -273.15)
            || array_filter(array_merge($samples, $names, $options), fn($s) => $s === '' || mb_strlen($s) > 64)) {
        return false;
    }
    if ($g->getAttribute('data-display') === 'compare') {
        return count($names) === 2 && count($options) === 1 && !in_array($options[0], $samples, true)
            && chemistryMatching($xp, $g, $names, null, array_merge($samples, $options));
    }
    $printed = array_map(fn($o) => trim($o->textContent), plotRadioLabels($xp, $g));
    return $g->getAttribute('data-display') === 'flow' && !$names && count($options) === 3
        && count(array_unique($options)) === 3 && count($printed) === 3 && !array_diff($options, $printed);
}

// Derive the time range from the plotted minutes, including uneven spacing.
// A completed graph is a given. A graph under construction has no data-y.
function chemistryHeatingRanges(DOMXPath $xp, DOMElement $g, int $numbers): ?array {
    $mode = $g->getAttribute('data-display');
    $build = $mode === 'plot';
    $selector = 'div[contains(concat(" ",normalize-space(@class)," "), " stem-scatter ")]';
    $plots = $xp->query($build ? ".//$selector" :
        'ancestor::*[contains(concat(" ",normalize-space(@class)," "), " question ")][1]//' . $selector . '[@data-y]', $g);
    if ($plots->length !== 1 || plotHas($g, 'min', 'precision', 'units', 'labels')) {
        return null;
    }
    $plot = $plots->item(0);
    $times = plotNumbers($plot, 'data-x');
    if (count($times) < 2 || count($times) > ($build ? 12 : 50) || $times[0] !== 0.0
            || end($times) > 10000 || plotHas($plot, 'refit', 'slope', 'intercept')
            || count(plotInputs($xp, $plot)) !== ($build ? $numbers : 0)) {
        return null;
    }
    foreach ($times as $j => $time) {
        if ($time != floor($time) || ($j && $time <= $times[$j - 1])) {
            return null;
        }
    }
    if ($build) {
        $lo = plotValue($plot, 'data-ymin');
        $hi = plotValue($plot, 'data-ymax');
        return !$g->hasAttribute('data-max') && !$plot->hasAttribute('data-y') && $numbers === count($times)
            && plotValue($plot, 'data-step') === 1.0 && $hi > 0 && $hi == floor($hi)
            && ($lo === 0.0 || $lo === -$hi) && $hi - $lo <= 100 ? array_fill(0, $numbers, [$lo, $hi, 0]) : null;
    }
    $rates = $mode === 'rates';
    $limits = plotNumbers($g, 'data-max');
    $values = plotNumbers($plot, 'data-y');
    if ((!$rates && $mode !== 'interval') || $numbers !== ($rates ? 4 : 3)
            || array_filter(plotList($g, 'data-max'), fn($v) => !preg_match('/^(?:\d+\.?\d*|\.\d+)$/D', $v))
            || count($limits) !== ($rates ? 2 : 1) || count($values) !== count($times)
            || min($values) < 0 || max($values) > $limits[0] || min($values) === max($values)) {
        return null;
    }
    $minutes = [0, end($times), 0];
    $ranges = [[0, $limits[0], 0], $minutes];
    return array_merge($ranges, $rates ? array_fill(0, 2, [0, $limits[1], 0]) : [$minutes]);
}

// One [minimum, maximum, decimal places] per submitted field, in DOM order.
// A null entry is an ordinary box that the drawing leaves alone.
// The wet-gas dial uses its native axis, which check.php scores separately.
function chemistryRanges(DOMElement $g, int $numbers): ?array {
    $kind = $g->getAttribute('data-kind');
    $names = plotList($g, 'data-labels');
    $conditions = plotList($g, 'data-conditions');
    $units = plotList($g, 'data-units');
    $size = count($names);
    $unit = $g->getAttribute('data-unit');
    $places = plotList($g, 'data-precision');
    $hi = plotValue($g, 'data-max');
    $decimal = '/^(?:\d+\.?\d*|\.\d+)$/D';
    if ($kind === 'oxidation') {
        $species = plotList($g, 'data-species');
        $elements = plotList($g, 'data-elements');
        $change = $g->getAttribute('data-display') === 'change';
        if ($numbers < 1 || $numbers > 12 || count($species) !== $numbers || count($elements) !== $numbers
                || !in_array($g->getAttribute('data-display'), ['', 'change'], true) || ($change && $numbers % 2)) {
            return null;
        }
        $names = [];
        foreach ($species as $i => $printed) {
            foreach (preg_split('/\s*\+\s*/', $printed) as $formula) {
                $symbols = chemistrySymbols(preg_replace('/[⁰¹²³⁴⁵⁶⁷⁸⁹]*[⁺⁻]$/u', '', $formula));
                if (!in_array($elements[$i], $symbols, true)) {
                    return null;
                }
            }
            if ($change && $elements[$i] !== $elements[$i - $i % 2]) {
                return null;
            }
            $names[] = $change ? $elements[$i] : $elements[$i] . '|' . $printed;
        }
        return count(array_unique($names)) === ($change ? $numbers / 2 : $numbers)
            ? array_fill(0, $numbers, [-8, 8, 0]) : null;
    }
    if ($kind === 'ion-ratio') {
        $ions = plotList($g, 'data-ions');
        $entered = $g->getAttribute('data-display') === 'charges';
        if (!in_array($g->getAttribute('data-display'), ['', 'charges', 'counts'], true) || count($ions) < 2 || count($ions) > 12
                || count($ions) % 2 || ($entered ? count($ions) !== 2 || !in_array($numbers, [4, 5], true)
                    : $numbers !== count($ions))) {
            return null;
        }
        $pairs = [];
        foreach (array_chunk($ions, 2) as $pair) {
            $parts = array_map(fn($ion) => preg_match('/^[A-Z][a-z]?$/D', $ion) ? [$ion, 0, ''] : chemistryIon($ion), $pair);
            // Print both charges or neither. Entered charges come from the student.
            if (in_array(null, $parts, true) || $parts[0][0] === $parts[1][0]
                    || !in_array($parts[0][2] . $parts[1][2], $entered ? [''] : ['', '⁺⁻'], true)) {
                return null;
            }
            $pairs[] = implode('|', $pair);
        }
        return count(array_unique($pairs)) !== count($pairs) ? null : array_merge($entered ? [[-8, 8, 0], [-8, 8, 0]] : [],
            $numbers === 5 && $entered ? [null] : [], array_fill(0, count($ions), [1, 12, 0]));
    }
    if ($kind === 'bond-gap') {
        $bonds = plotList($g, 'data-bonds');
        $ranked = $g->getAttribute('data-display') === 'rank';
        $values = [];
        foreach (plotList($g, 'data-values') as $entry) {
            if (!preg_match('/^([A-Z][a-z]?) ([0-3](?:\.[0-9])?|4(?:\.0)?)$/D', $entry, $m) || isset($values[$m[1]])) {
                return null;
            }
            $values[$m[1]] = $m[2];
        }
        $axes = 0;
        foreach ($g->getElementsByTagName('div') as $div) {
            $axes += in_array('stem-axis', preg_split('/\s+/', $div->getAttribute('class')), true) ? 1 : 0;
        }
        if (!$bonds || count($bonds) > 8 || count(array_unique($bonds)) !== count($bonds)
                || !in_array($g->getAttribute('data-display'), ['', 'rank'], true)
                || ($axes ? $axes !== 1 || $numbers !== 1 || $ranked : $numbers !== count($bonds) * ($ranked ? 2 : 1))) {
            return null;
        }
        foreach ($bonds as $bond) {
            $ends = explode('–', $bond);
            if (count($ends) !== 2 || !isset($values[$ends[0]], $values[$ends[1]])) {
                return null;
            }
        }
        $ranges = [];
        for ($i = 0; $i < $numbers; $i++) {
            $ranges[] = $ranked && $i % 2 ? [1, 9, 0] : [0, 4, 1];
        }
        return $ranges;
    }
    if ($kind === 'formula-count') {
        $formula = $g->getAttribute('data-formula');
        $symbols = chemistrySymbols($formula);
        $element = $g->getAttribute('data-element');
        $group = $g->getAttribute('data-group');
        if ($numbers !== 1 || !$symbols || ($element !== '') === ($group !== '')) {
            return null;
        }
        $found = $element !== '' ? in_array($element, $symbols, true)
            : !preg_match('/[()]/', $group) && str_contains($formula, '(' . $group . ')');
        return $found ? [[0, 999, 0]] : null;
    }
    if ($kind === 'ion-symbol') {
        return $numbers === 1 ? [[-8, 8, 0]] : null;
    }
    if ($kind === 'formula-builder') {
        $mode = $g->getAttribute('data-display');
        $elements = plotList($g, 'data-elements');
        $columns = match ($mode) {
            'compare' => 3, 'units' => 2, 'binary', 'inventory' => 1, default => 0
        };
        if (!$columns || !$elements || $numbers !== count($elements) * $columns
                || array_filter($elements, fn($e) => !preg_match('/^[A-Z][a-z]?$/D', $e))
                || ($columns > 1 ? !preg_match('/^(?:[2-9]|[1-9]\d)$/D', $g->getAttribute('data-copies'))
                    : $g->hasAttribute('data-copies'))) {
            return null;
        }
        if ($mode === 'binary') {
            if ($size > 6 || $size * 2 !== $numbers || count(array_unique($names)) !== $size
                    || array_filter($names, fn($s) => $s === '' || mb_strlen($s) > 64)) {
                return null;
            }
            foreach (array_chunk($elements, 2) as [$a, $b]) {
                if ($a === $b) {
                    return null;
                }
            }
        } elseif (count($elements) > 6 || count(array_unique($elements)) !== count($elements) || $g->hasAttribute('data-labels')) {
            return null;
        }
        return array_fill(0, $numbers, [0, 200, 0]);
    }
    if (!$size || count(array_unique($names)) !== $size
            || array_filter(array_merge($names, $conditions, $units), fn($x) => $x === '' || mb_strlen($x) > 64)
            || array_filter($places, fn($x) => !preg_match('/^[0-6]$/D', $x))) {
        return null;
    }
    if ($kind === 'thermal-measure') {
        $lows = plotList($g, 'data-min');
        $highs = plotList($g, 'data-max');
        if ($size !== $numbers || $numbers > 4 || count($units) !== $numbers || count($places) !== $numbers
                || count($lows) !== $numbers || count($highs) !== $numbers || plotHas($g, 'unit', 'display')
                || array_diff($units, ['°C', 'K', 'J', 'kJ'])) {
            return null;
        }
        $ranges = [];
        foreach ($highs as $i => $max) {
            if (!preg_match($decimal, $max) || !preg_match('/^-?(?:\d+\.?\d*|\.\d+)$/D', $lows[$i])
                    || !in_array((float)$lows[$i], [0.0, -(float)$max], true)
                    || (in_array($units[$i], ['J', 'kJ'], true) && $lows[$i] == 0)) {
                return null;
            }
            $ranges[] = [(float)$lows[$i], (float)$max, (int)$places[$i]];
        }
        return $ranges;
    }
    if ($kind === 'matter-measure') {
        $mode = $g->getAttribute('data-display');
        $limits = plotList($g, 'data-max');
        $readings = plotList($g, 'data-readings');
        $gas = in_array($mode, ['syringe', 'tank'], true);
        $count = match ($mode) {
            'syringe', 'tank', 'volume', 'mass-change' => 1,
            'density' => 3, 'fractions' => 4, 'phases', 'mass' => min(2, $numbers), default => 0
        };
        if ($size !== $numbers || $numbers !== $count
                || ($gas || $mode === 'volume' ? !in_array($unit, ['mL', 'L'], true) : $g->hasAttribute('data-unit'))
                || count($readings) !== ($gas ? 2 : ($mode === 'density' ? 3 : 0))
                || array_filter($readings, fn($x) => !chemistryReading($x))
                || ($gas && ($readings[0] == $readings[1] || ($mode === 'tank' && $readings[0] > $readings[1])))) {
            return null;
        }
        if ($mode === 'phases') {
            return !$limits && !$places ? array_fill(0, $numbers, [0, 20, 0]) : null;
        }
        if (count($limits) !== $numbers || count($places) !== $numbers
                || array_filter($limits, fn($x) => !preg_match($decimal, $x))
                || ($mode === 'fractions' && ($limits[0] != 1 || $limits[2] != 1))) {
            return null;
        }
        return array_map(fn($limit, $digits) => [$mode === 'mass-change' ? -(float)$limit : 0,
            (float)$limit, (int)$digits], $limits, $places);
    }
    if ($kind === 'formula-sort') {
        return $numbers === $size ? array_fill(0, $numbers, [0, 200, 0]) : null;
    }
    if ($kind === 'particle-counts') {
        $counts = plotList($g, 'data-count');
        return $size <= 4 && $numbers === $size * count($counts) && $g->getAttribute('data-display') === ''
            && in_array($g->getAttribute('data-count'), ['protons|neutrons|electrons', 'protons|neutrons', 'neutrons|electrons', 'difference'], true)
            ? array_fill(0, $numbers, [0, $counts === ['difference'] ? 20 : 200, 0]) : null;
    }
    if ($kind === 'isotope-symbol') {
        $mode = $g->getAttribute('data-display');
        $row = $mode === 'match-atomic' ? [[0, 300, 0], [-8, 8, 0]] : [[0, 300, 0], [0, 120, 0], [-8, 8, 0]];
        if ($size > 4 || $numbers !== $size * count($row) || !in_array($mode, ['', 'match', 'match-atomic'], true)
                || ($mode === '' && array_filter($names, fn($s) => !preg_match('/^[A-Z][a-z]?$/D', $s)))) {
            return null;
        }
        return array_merge(...array_fill(0, $size, $row));
    }
    if ($kind === 'isotope-mass') {
        $mode = $g->getAttribute('data-display');
        $masses = plotList($g, 'data-masses');
        $shares = plotList($g, 'data-shares');
        $positive = '/^\d+(?:\.\d+)?$/D';
        if (!in_array($mode, ['', 'compare', 'shares'], true) || count($masses) !== $size || $size < 2
                || $size > ($mode ? 2 : 4) || $numbers !== ($mode ? 2 : 1)
                || !preg_match('/^[0-4]$/D', $g->getAttribute('data-precision'))) {
            return null;
        }
        foreach ($masses as $i => $mass) {
            if (strlen($mass) > 12 || !preg_match($positive, $mass) || $mass <= 0 || $mass > 400
                    || ($i && $mass <= $masses[$i - 1])) {
                return null;
            }
        }
        $digits = (int)$places[0];
        $axes = array_filter(iterator_to_array($g->getElementsByTagName('div')),
            fn($div) => in_array('stem-axis', preg_split('/\s+/', $div->getAttribute('class')), true));
        if ($mode === 'shares') {
            $mean = $g->getAttribute('data-mean');
            if ($shares || strlen($mean) > 12 || !preg_match($positive, $mean) || $mean < $masses[0] || $mean > $masses[1]) {
                return null;
            }
            if ($axes) {
                $inputs = reset($axes)->getElementsByTagName('input');
                if (count($axes) !== 1 || $inputs->length !== 1 || !$inputs->item(0)->isSameNode($g->getElementsByTagName('input')->item(0))) {
                    return null;
                }
            }
            return array_fill(0, 2, [0, 100, $digits]);
        }
        if ($axes || $g->hasAttribute('data-mean') || count($shares) !== $size
                || array_filter($shares, fn($s) => strlen($s) > 10 || !preg_match($positive, $s) || $s > 100)
                || ($mode !== 'compare' && abs(array_sum($shares) - 100) > 0.00001)) {
            return null;
        }
        // Extend both ends so the range itself doesn't answer a bounds question.
        $pad = max(1, ceil((max($masses) - min($masses)) / 3));
        return array_fill(0, $numbers, [max(0, floor(min($masses)) - $pad), ceil(max($masses)) + $pad, $digits]);
    }
    if ($kind === 'periodic-table') {
        return $g->getAttribute('data-display') === 'place' && !$g->hasAttribute('data-groups') && $size <= 6 && $size === $numbers
            && !array_filter($names, fn($s) => !preg_match('/^[A-Z][a-z]?$/D', $s))
            ? array_fill(0, $numbers, [1, 18, 0]) : null;
    }
    if ($kind === 'formula-mass') {
        $formula = $g->getAttribute('data-formula');
        $element = $g->getAttribute('data-element');
        $masses = plotList($g, 'data-masses');
        if ($size > 8 || $numbers !== 2 * $size || !preg_match('/^[0-6]$/D', $g->getAttribute('data-precision'))
                || !preg_match($decimal, $g->getAttribute('data-max')) || !($hi > 0)
                || ($element !== '') === ($formula !== '') || count($masses) !== ($element !== '' ? 1 : $size)
                || array_filter($masses, fn($m) => strlen($m) > 64 || !preg_match($decimal, $m) || $m <= 0)) {
            return null;
        }
        if ($element !== '') {
            foreach ($names as $name) {
                if (!in_array($element, chemistrySymbols($name), true)) {
                    return null;
                }
            }
        } else {
            $symbols = chemistrySymbols($formula);
            if (count($symbols) !== $size || array_diff($names, $symbols)) {
                return null;
            }
        }
        $ranges = [];
        foreach ($names as $name) {
            $ranges[] = [0, 999, 0];
            $ranges[] = [0, $hi, (int)$places[0]];
        }
        return $ranges;
    }
    if ($kind === 'mole-conversion') {
        $samples = plotList($g, 'data-samples');
        $limits = plotNumbers($g, 'data-max');
        if (!in_array($size, [2, 4, 6], true) || $numbers !== $size || count($places) !== $size
                || count($limits) !== $size || array_filter(plotList($g, 'data-max'), fn($v) => !preg_match($decimal, $v))
                || count($units) !== $size || count($samples) * 2 !== $size
                || count(array_unique($samples)) !== count($samples)
                || array_filter($samples, fn($s) => $s === '' || mb_strlen($s) > 64)
                || array_diff($units, ['u', 'mol', 'g', 'g/mol'])
                || ($g->hasAttribute('data-order') && $g->getAttribute('data-order') !== 'columns')) {
            return null;
        }
        return array_map(fn($limit, $p) => [0, $limit, (int)$p], $limits, $places);
    }
    if ($kind === 'ion-charge') {
        $mode = $g->getAttribute('data-display');
        $valence = $mode === 'valence';
        if (!in_array($mode, ['', 'valence', 'transfer'], true) || $size > ($valence ? 8 : 4)
                || $numbers !== $size * ($valence ? 2 : 1)) {
            return null;
        }
        return array_merge(...array_fill(0, $size, $valence ? [[0, 8, 0], [-8, 8, 0]] : [[-8, 8, 0]]));
    }
    if ($kind === 'shared-pairs') {
        $limits = ['pairs' => [[0, 8, 0]], 'electrons' => [[0, 16, 0]], 'pairs|electrons' => [[0, 8, 0], [0, 16, 0]]];
        $row = $limits[$g->getAttribute('data-count')] ?? null;
        $atoms = plotList($g, 'data-atoms');
        if (!$row || $size > 6 || $numbers !== $size * count($row) || ($g->hasAttribute('data-atoms')
                && (count($atoms) !== $size || array_filter($atoms, fn($a) => !preg_match('/^[A-Z][a-z]?(?:–[A-Z][a-z]?)?$/uD', $a))))) {
            return null;
        }
        return array_merge(...array_fill(0, $size, $row));
    }
    if ($kind === 'electrons') {
        return $size === $numbers && $size <= 4 ? array_fill(0, $size, [0, 60, 0]) : null;
    }
    if ($kind === 'mole-ratio') {
        return $size === 2 && $numbers === 2 ? [[1, 999, 0], [1, 999, 0]] : null;
    }
    if ($kind === 'reactant-comparison') {
        return $size === 2 && $numbers === 2 && count($places) === 1 && $hi > 0
            ? array_fill(0, 2, [0, $hi, (int)$places[0]]) : null;
    }
    if ($kind === 'quantities') {
        $scientific = $g->getAttribute('data-format') === 'scientific';
        if ($size > 2 || count($conditions) > 1 || count($units) !== $size || count($places) !== $size
                || $numbers !== $size * ($scientific ? 2 : 1)
                || ($scientific ? $g->hasAttribute('data-max') : $g->hasAttribute('data-format'))) {
            return null;
        }
        $ranges = [];
        foreach ($places as $p) {
            if ($scientific) {
                $ranges[] = [1, 10 - 10 ** -(int)$p, (int)$p];
                $ranges[] = [-99, 99, 0];
            } else {
                $ranges[] = [0, $hi, (int)$p];
            }
        }
        return $ranges;
    }
    if (trim($unit) === '' || mb_strlen($unit) > 64 || (count($conditions) > 1 && count($conditions) !== $size)) {
        return null;
    }
    if ($kind === 'gas-formula') {
        $elements = plotList($g, 'data-elements');
        $volumes = plotNumbers($g, 'data-volumes');
        if ($size !== 3 || count($volumes) !== 3 || min($volumes) <= 0 || max($volumes) > 1000000
                || $numbers !== 2 || count($elements) !== 2 || count(array_unique($elements)) !== 2
                || array_filter($elements, fn($e) => !preg_match('/^[A-Z][a-z]?$/D', $e))) {
            return null;
        }
        return [[1, 999, 0], [1, 999, 0]];
    }
    $initial = plotValue($g, 'data-initial');
    if ($numbers > 2 || $size !== $numbers + plotHas($g, 'initial') || count($places) !== 1
            || $g->hasAttribute('data-elements') || ($g->hasAttribute('data-initial') && !($initial > 0 && $initial <= $hi))) {
        return null;
    }
    return array_fill(0, $numbers, [0, $hi, (int)$places[0]]);
}

// Check the rendered field order and per-version metadata needed by
// stemchemistry.js. The ordinary answer key and score still belong to check.php.
function chemistryError(DOMXPath $xp, DOMElement $g, array $types, array $key, callable $score): ?string {
    $nested = '*[contains(concat(" ", normalize-space(@class), " "), " stem-chem ")]';
    if ($g->tagName !== 'div' || $xp->query("ancestor::$nested | .//$nested", $g)->length) {
        return 'use a separate div.stem-chem around each model';
    }
    $kind = $g->getAttribute('data-kind');
    $fields = $xp->query('.//input[starts-with(@name,"qn") and not(@type="hidden")] | .//select | .//textarea', $g);
    $numbers = $radios = $checks = $selects = 0;
    $groups = [];
    foreach ($fields as $field) {
        $type = $field->getAttribute('type');
        $name = explode('[', $field->getAttribute('name'))[0];
        if ($field->tagName === 'select') {
            $selects++;
        } elseif ($type === 'text') {
            $i = $name === 'qn0' ? 0 : (int)substr($name, 2) - 1000;
            // The density pad preserves the exact decimal text, including final zeros.
            if ($kind === 'density-reading') {
                if (!in_array($types[$i] ?? '', ['number', 'string'], true) || $field->hasAttribute('data-mq')
                        || !preg_match('/^(?:\d+\.?\d*|\.\d+)$/D', $key[$i][$name] ?? '')) {
                    return 'density-reading needs a decimal answer in a plain number or string field';
                }
            } elseif (!in_array($types[$i] ?? '', ['number', 'calculated'], true) || $field->hasAttribute('data-mq')) {
                return 'chemistry models need plain numeric fields for measurements and counts';
            }
            $numbers++;
        } elseif ($type === 'radio' || $type === 'checkbox') {
            $groups[$name] = true;
            $type === 'radio' ? $radios++ : $checks++;
        } else {
            return 'keep explanations outside the chemistry model';
        }
    }
    $plain = $numbers > 0 && $numbers === $fields->length;
    $labels = function (string $attribute) use ($g): array {
        $values = plotList($g, 'data-' . $attribute);
        return in_array('', $values, true) ? [] : $values;
    };
    $valid = false;
    switch ($kind) {
        case 'balance':
            $equation = $g->getAttribute('data-equation');
            $terms = preg_split('/\s*(?:→|\+)\s*/u', $equation);
            // The last product can come from a radio group of complete formulas.
            $open = (bool)preg_match('/→\s*□\s*$/uD', $equation);
            $formula = '/^[A-Z(][A-Za-z()0-9₀-₉⁰¹²³⁴⁵⁶⁷⁸⁹⁺⁻]*$/uD';
            if ($open) {
                array_pop($terms);
                $terms[] = 'H';
                $products = array_map(fn($o) => trim($o->textContent), plotRadioLabels($xp, $g));
                $plain = $numbers > 0 && $radios >= 2 && count($groups) === 1 && $numbers + $radios === $fields->length
                    && !array_filter($products, fn($s) => !preg_match($formula, $s));
            }
            $valid = $plain && substr_count($equation, '→') === 1 && count($terms) === $numbers && $numbers <= 12
                && !array_filter($terms, fn($s) => !preg_match($formula, $s))
                && in_array($g->getAttribute('data-display'), ['', 'compare'], true);
            break;
        case 'trace':
            $fixed = $labels('equation');
            $valid = ($fixed || ($radios >= 2 && count($groups) === 1)) && (!$selects || ($fixed && $selects === $fields->length))
                && !array_filter($fixed, fn($s) => substr_count($s, '→') !== 1)
                && ($g->getAttribute('data-display') === 'sides' ? $numbers === 2 && $fixed
                    : count($labels('elements')) === $numbers);
            break;
        case 'ions':
            $valid = $checks >= 2 && count($groups) === 1 && $checks === $fields->length;
            break;
        case 'ion-exchange':
            $ions = array_map('chemistryIon', $labels('ions'));
            $valid = count($ions) === 4 && !in_array(null, $ions, true) && count(array_unique($labels('ions'))) === 4
                && array_column($ions, 2) === ['⁺', '⁻', '⁺', '⁻'] && count($groups) === 1
                && ($radios >= 2 || $checks === 4) && max($radios, $checks) === $fields->length;
            if ($valid && $checks) {
                $printed = array_map(fn($o) => trim($o->textContent), iterator_to_array($xp->query('.//label[@for]', $g)));
                $pairs = [chemistrySalt($ions[0], $ions[1]), chemistrySalt($ions[0], $ions[3]),
                    chemistrySalt($ions[2], $ions[1]), chemistrySalt($ions[2], $ions[3])];
                sort($printed);
                sort($pairs);
                $valid = $printed === $pairs;
            }
            break;
        case 'proton-transfer':
            $acid = $g->getAttribute('data-acid');
            $moves = $bases = [];
            foreach (plotRadioLabels($xp, $g) as $option) {
                if (preg_match('/^(\S+)\(aq\) \+ H₂O\(l\) ([⇌→]) (\S+)\(aq\) \+ (H₃O⁺|OH⁻)\(aq\)$/uD',
                        trim($option->textContent), $m) && $m[1] === $acid) {
                    $moves[] = $m[2] . $m[4];
                    $bases[$m[4]][$m[3]] = true;
                }
            }
            $valid = $radios === 4 && $radios === $fields->length && count($groups) === 1 && trim($acid) !== ''
                && count(array_unique($moves)) === 4 && count($moves) === 4
                && count($bases['H₃O⁺']) === 1 && count($bases['OH⁻']) === 1;
            break;
        case 'solution':
            $valid = $radios >= 2 && count($groups) === 1 && $radios === $fields->length && $labels('solute');
            break;
        case 'lewis':
            $layout = $g->getAttribute('data-layout');
            $hydrogen = $layout === 'hydrogen';
            // The engine may render a choice menu as three radio options.
            $radio = !$hydrogen && $radios === 3 && count($groups) === 1;
            $valid = in_array($layout, ['', 'hydrogen', 'symmetric'], true) && $labels('species')
                && $numbers === 3 && count($labels('atoms')) === ($hydrogen ? 1 : 2)
                && $selects === ($hydrogen || $radio ? 0 : 1)
                && $numbers + $selects + ($radio ? 3 : 0) === $fields->length;
            if ($valid && !$hydrogen) {
                $orders = $radio ? [0] : [];
                $options = $radio ? './/label[@for]' : './/select/option';
                foreach ($xp->query($options, $g) as $opt) {
                    $label = trim($opt->textContent);
                    $orders[] = match (true) {
                        !$radio && in_array($opt->getAttribute('value'), ['NA', '-', ''], true) => 0,
                        (bool)preg_match('/^(?:[–—-]|single\b)/iu', $label) => 1,
                        (bool)preg_match('/^(?:=|double\b)/iu', $label) => 2,
                        (bool)preg_match('/^(?:≡|triple\b)/iu', $label) => 3,
                        default => -1
                    };
                }
                sort($orders);
                $valid = $orders === [0, 1, 2, 3];
            }
            break;
        case 'geometry':
            $centers = $labels('centers');
            $model = $g->getAttribute('data-model');
            $pairs = plotValue($g, 'data-pairs', 0);
            $valid = $plain && $centers && count($centers) === count($labels('species'))
                && !array_filter($centers, fn($c) => !preg_match('/^[A-Z][a-z]?$/D', $c))
                && $pairs !== null && $pairs >= 0 && $pairs <= 4 && floor($pairs) === $pairs
                && match ($model) {
                    '' => $numbers === count($centers),
                    'build' => $numbers === 3 && count($centers) === 1 && !$g->hasAttribute('data-pairs'),
                    'directions' => $numbers === 2 && count($centers) === 1,
                    default => false
                };
            break;
        case 'indicator':
            $moments = $labels('labels');
            $colors = $labels('colors');
            $printed = [];
            foreach ($xp->query('.//label[@for]', $g) as $label) {
                $printed[] = trim($label->textContent);
            }
            sort($printed);
            sort($moments);
            $valid = $radios === $fields->length && count($groups) === 1 && $radios >= 2 && $radios <= 6
                && count(array_unique($moments)) === $radios && $printed === $moments
                && count($labels('observations')) === $radios && count($colors) === $radios
                && !array_diff($colors, ['clear', 'pink', 'deep-pink', 'pink-flash', 'blue', 'blue-flash']);
            break;
        case 'solubility':
        case 'dilution':
        case 'reagent':
        case 'buret':
            // One independent choice (e.g. the solution state) can sit between two measurements.
            $mode = $g->getAttribute('data-mode');
            $valid = $plain || ($numbers === 2 && $numbers + $radios === $fields->length
                && $radios >= 2 && count($groups) === 1 && in_array($mode, ['capacity', 'seed', 'mix'], true));
            if (!$valid) {
                break;
            }
            $precision = $g->getAttribute('data-precision');
            if ($kind === 'solubility') {
                $precision = '0';
                $temps = plotNumbers($g, 'data-temperatures');
                $valid = plotValue($g, 'data-water') > 0 && in_array($mode, ['capacity', 'split', 'seed', 'cooling'], true)
                    && ($mode === 'cooling' ? $numbers === 3 && count($temps) === 2 && $temps[0] > $temps[1]
                        : $numbers === 2 && plotValue($g, 'data-added') !== null && plotValue($g, 'data-added') >= 0);
            } elseif ($kind === 'buret') {
                $precision = '2';
                $starts = plotNumbers($g, 'data-initial');
                $ends = plotNumbers($g, 'data-final');
                $valid = $plain && $numbers <= 6 && count($starts) === $numbers && count($ends) === $numbers;
                for ($i = 0; $valid && $i < $numbers; $i++) {
                    $valid = $starts[$i] >= 0 && $starts[$i] <= $ends[$i] && $ends[$i] <= 50;
                }
            } elseif ($kind === 'reagent') {
                $valid = $plain && $numbers === 1 && $labels('reagent') && plotValue($g, 'data-sample') > 0;
            } else {
                $volume = static function ($k) use ($g) {
                    $s = $g->getAttribute("data-$k");
                    return preg_match('/^[0-9]+(?:\.[0-9]+)? (?:mL|L)$/D', $s) && (float)$s > 0;
                };
                $valid = in_array($mode, ['stock', 'final', 'mix', 'water'], true)
                    && in_array($g->getAttribute('data-unit'), ['mL', 'L'], true)
                    && $numbers === ($mode === 'mix' ? 2 : 1)
                    && ($mode === 'final' || $volume('mark'))
                    && (!in_array($mode, ['final', 'water'], true) || $volume('stock'));
            }
            if (!$valid || !preg_match('/^[0-6]$/D', $precision)) {
                $valid = false;
                break;
            }
            foreach ($fields as $field) {
                if ($field->getAttribute('type') !== 'text') {
                    continue;
                }
                $axis = $xp->query('ancestor::div[contains(concat(" ", normalize-space(@class), " "), " stem-axis ")]',
                    $field)->item(0);
                $hi = match ($kind) {
                    'buret' => 50,
                    'solubility' => plotValue($g, 'data-max'),
                    default => plotValue($axis ?? $g, 'data-max')
                };
                $name = $field->getAttribute('name');
                $i = $name === 'qn0' ? 0 : (int)substr($name, 2) - 1000;
                $value = trim($key[$i][$name] ?? '', '`');
                if (!($hi > 0) || $hi > 1000000 || abs(round($hi, (int)$precision) - $hi) > 1e-9
                    || !is_numeric($value) || $value < 0 || $value > $hi
                    || ($score($i, [$name => number_format((float)$value, (int)$precision, '.', '')]) ?? 0) < 0.999) {
                    return "stem-chem $kind needs a reachable scale and precision for part " . ($i + 1);
                }
            }
            break;
        case 'reactant-roles':
            $names = $labels('labels');
            $amounts = plotNumbers($g, 'data-amounts');
            $roles = $xp->query('.//ul[contains(concat(" ",normalize-space(@class)," "), " matchans ")]/li', $g);
            // Compare the visible roles without the shuffled choice letters.
            $options = [];
            foreach ($roles as $role) {
                $parts = $xp->query('./node()[not(self::span[@class="matchletter"])]', $role);
                $options[] = trim(implode('', array_map(fn($p) => $p->textContent, iterator_to_array($parts))));
            }
            $valid = $fields->length === 2 && $selects === 2 && count($names) === 2
                && count(array_unique($names)) === 2 && count($amounts) === 2 && min($amounts) > 0
                && count($options) === 2 && $options[0] !== $options[1]
                && !array_filter(array_merge($names, $options), fn($s) => $s === '' || mb_strlen($s) > 64);
            $species = [];
            foreach ($fields as $field) {
                $id = $field->getAttribute('id');
                if (!$valid || !preg_match('/^[\w-]+$/D', $id)) {
                    $valid = false;
                    break;
                }
                $values = $xp->query('./option', $field);
                $valid = array_map(fn($o) => $o->getAttribute('value'), iterator_to_array($values)) === ['-', '0', '1'];
                $species[] = trim($xp->query('.//label[@for="' . $id . '"]', $g)->item(0)->textContent ?? '');
            }
            $valid = $valid && !array_diff($names, $species);
            break;
        case 'yield':
        case 'particle-pairs':
            $pairs = $kind === 'particle-pairs';
            $names = $labels('labels');
            $axes = $xp->query('.//div[contains(concat(" ",normalize-space(@class)," "), " stem-axis ")]', $g);
            $valid = count($names) === ($pairs ? 3 : $numbers) && count(array_unique($names)) === count($names)
                && !array_filter($names, fn($s) => mb_strlen($s) > 64)
                && $numbers >= 1 && $numbers <= 2 && $axes->length === $numbers;
            $hi = $valid ? plotValue($axes->item(0), 'data-max') : null;
            if ($pairs) {
                $counts = plotNumbers($g, 'data-counts');
                $options = array_map(fn($o) => trim($o->textContent), plotRadioLabels($xp, $g));
                $valid = $valid && $numbers === 2 && !$selects && $radios >= 2
                    && !array_diff(array_slice($names, 0, 2), $options)
                    && count($counts) === 2 && min($counts) >= 1 && max($counts) <= 60 && max($counts) == $hi
                    && !array_filter($counts, fn($n) => $n != floor($n));
            } else {
                $valid = $valid && $plain && $hi > 100 && $hi <= 1000000;
            }
            foreach ($axes as $axis) {
                $precision = $axis->getAttribute('data-precision');
                $valid = $valid && plotValue($axis, 'data-min') === 0.0 && plotValue($axis, 'data-max') === $hi
                    && $xp->query('.//input[starts-with(@name,"qn") and @type="text"]', $axis)->length === 1
                    && preg_match('/^[0-6]$/D', $precision) && (!$pairs || $precision === '0')
                    && round($hi, (int)$precision) == $hi && abs(plotValue($axis, 'data-step') * 10 ** (int)$precision - 1) <= 1e-9;
            }
            break;
        case 'sample-sort':
            $valid = $selects === $fields->length && chemistrySamples($xp, $g, $selects);
            break;
        case 'thermal-contact':
            $compare = $g->getAttribute('data-display') === 'compare';
            $valid = ($compare ? $selects === 2 && $fields->length === 2 : $radios === 3 && $fields->length === 3)
                && chemistryContact($xp, $g);
            break;
        case 'density-reading':
            $readings = plotList($g, 'data-readings');
            $valid = $plain && $numbers === 1 && count($readings) === 2
                && chemistryReading($readings[0]) && chemistryReading($readings[1])
                && !$g->hasAttribute('data-unit') && !$g->hasAttribute('data-max') && !$g->hasAttribute('data-precision');
            break;
        case 'name-builder':
            $valid = $radios === $fields->length && $radios === 4 * count($groups)
                && chemistryNameParts($xp, $g, count($groups));
            break;
        case 'thermal-measure':
        case 'heating-curve':
        case 'matter-measure':
        case 'formula-builder':
        case 'formula-sort':
        case 'ion-symbol':
        case 'periodic-table':
        case 'isotope-symbol':
        case 'particle-counts':
        case 'isotope-mass':
        case 'oxidation':
        case 'electrons':
        case 'ion-ratio':
        case 'ion-charge':
        case 'shared-pairs':
        case 'bond-gap':
        case 'formula-count':
        case 'formula-mass':
        case 'mole-conversion':
        case 'mole-ratio':
        case 'reactant-comparison':
        case 'gas-volumes':
        case 'gas-formula':
        case 'quantities':
            $mode = $g->getAttribute('data-display');
            if ($kind === 'formula-sort') {
                if ($selects < 2 || $selects > 8 || $selects + $numbers !== $fields->length) {
                    break;
                }
                if ($mode !== 'models') {
                    $valid = !$numbers && in_array($mode, ['types', 'reduce'], true)
                        && !$g->hasAttribute('data-labels') && !$g->hasAttribute('data-models')
                        && chemistryMatching($xp, $g, null, $mode === 'reduce' ? '/^(?:[A-Z][a-z]?[₀-₉]*)+$/uD' : null,
                            $mode === 'types' ? 2 : null);
                    break;
                }
                $models = $labels('models');
                if ($numbers !== $selects || count($models) !== 3
                        || !chemistryMatching($xp, $g, $labels('labels'), null, $models)) {
                    break;
                }
            }
            if ($kind === 'ion-symbol') {
                $symbols = array_map(fn($label) => trim($label->textContent), plotRadioLabels($xp, $g));
                if ($numbers !== 1 || $radios + 1 !== $fields->length || $radios < 2 || $radios > 6
                        || count(array_unique($symbols)) !== $radios
                        || array_filter($symbols, fn($s) => !preg_match('/^[A-Z][a-z]?$/D', $s))) {
                    break;
                }
            }
            if ($kind === 'periodic-table' && $mode !== 'place') {
                if (!$selects || $selects !== $fields->length) {
                    break;
                }
                if ($mode === 'locate') {
                    $valid = chemistryGrid($g);
                } else {
                    $names = $labels('labels');
                    $columns = $labels('groups');
                    $valid = $mode === '' && count($names) <= 6 && count($columns) === count($names)
                        && !array_filter($columns, fn($v) => !preg_match('/^([1-9]|1[0-8])$/D', $v))
                        && !array_filter($names, fn($s) => !preg_match('/^[A-Z][a-z]?$/D', $s))
                        && chemistryMatching($xp, $g, $names);
                }
                break;
            }
            if ($kind === 'isotope-symbol' && $mode !== '') {
                $pattern = $mode === 'match-atomic' ? '/^[₁-₉][₀-₉]{0,2}[A-Z][a-z]?$/uD' : '/^[A-Z][a-z]?$/D';
                if (!$numbers || $selects + $numbers !== $fields->length || !chemistryMatching($xp, $g, $labels('labels'), $pattern)) {
                    break;
                }
            }
            if (($kind === 'isotope-symbol' && $mode !== '') || $kind === 'ion-symbol' || $kind === 'formula-sort') {
                $fields = $xp->query('.//input[starts-with(@name,"qn") and @type="text"]', $g);
                $plain = true;
            }
            $ranges = $plain ? ($kind === 'heating-curve' ? chemistryHeatingRanges($xp, $g, $numbers)
                : chemistryRanges($g, $numbers)) : null;
            if (!$ranges) {
                break;
            }
            $valid = true;
            foreach ($fields as $index => $field) {
                if ($ranges[$index] === null) {
                    continue;
                }
                [$lo, $hi, $digits] = $ranges[$index];
                $name = $field->getAttribute('name');
                $i = $name === 'qn0' ? 0 : (int)substr($name, 2) - 1000;
                $value = trim($key[$i][$name] ?? '', '`');
                if (!($hi > $lo) || $hi > 1000000 || round($hi, $digits) != $hi
                        || !is_numeric($value) || $value < $lo || $value > $hi
                        || ($score($i, [$name => number_format((float)$value, $digits, '.', '')]) ?? 0) < 0.999) {
                    return "stem-chem $kind needs a reachable scale and precision for part " . ($i + 1);
                }
                $axis = $xp->query('ancestor::div[contains(concat(" ", normalize-space(@class), " "), " stem-axis ")]',
                    $field)->item(0);
                if (in_array($kind, ['thermal-measure', 'heating-curve'], true)) {
                    $entry = $xp->query('ancestor::span[contains(concat(" ", normalize-space(@class), " "), " stem-entry ")]',
                        $field)->item(0);
                    if ($entry && (($entry->hasAttribute('data-places') && $entry->getAttribute('data-places') !== (string)$digits)
                            || !in_array($entry->getAttribute('data-mode'), ['', 'number'], true)
                                && !($entry->getAttribute('data-mode') === 'count' && $lo == 0 && !$digits))) {
                        return "stem-chem $kind needs a matching entry mode and precision for part " . ($i + 1);
                    }
                }
                if ($axis && (!in_array($kind, ['gas-volumes', 'bond-gap', 'isotope-mass', 'thermal-measure'], true)
                        || plotValue($axis, 'data-min') !== ($kind === 'thermal-measure' ? (float)$lo : 0.0)
                        || plotValue($axis, 'data-max') !== (float)$hi || $axis->getAttribute('data-precision') !== (string)$digits
                        || abs(plotValue($axis, 'data-step') - 10 ** -$digits) > 1e-10)) {
                    return "stem-chem $kind needs matching drawing and axis scales for part " . ($i + 1);
                }
            }
            break;
        case 'gas-collection':
            $axis = $xp->query('.//div[contains(concat(" ", normalize-space(@class), " "), " stem-axis ")]', $g);
            $mixture = plotValue($g, 'data-mixture');
            $vapor = plotValue($g, 'data-vapor');
            $unit = trim($g->getAttribute('data-unit'));
            $valid = $plain && $numbers === 1 && $unit !== '' && mb_strlen($unit) <= 64
                && $mixture > $vapor && $vapor > 0 && $axis->length === 1
                && $xp->query('.//input[starts-with(@name,"qn") and @type="text"]', $axis->item(0))->length === 1
                && plotValue($axis->item(0), 'data-min') !== null && plotValue($axis->item(0), 'data-min') >= 0
                && preg_match('/^[0-6]$/D', $axis->item(0)->getAttribute('data-precision'));
            break;
        case 'pressure':
            $units = $labels('units');
            $valid = $plain && count($units) === $numbers
                && !array_diff($units, ['torr', 'mm Hg', 'atm', 'kPa', 'mbar', 'bar', 'Pa', 'psi']);
            break;
        case 'contact':
            $areas = plotNumbers($g, 'data-areas');
            $valid = $plain && $numbers === 1 && count($areas) === 2 && min($areas) > 0;
            break;
        case 'samples':
            $volumes = plotNumbers($g, 'data-volumes');
            $valid = $plain && $labels('unit') && count($volumes) === $numbers && min($volumes) > 0
                && $xp->query('.//div[contains(@class,"stem-scatter") and @data-ymax]', $g)->length === 1;
            break;
        case 'piston':
        case 'balloon':
        case 'manometer':
        case 'gauge':
            $axis = $xp->query('.//div[contains(@class,"stem-axis") and @data-min and @data-max and @data-step]', $g);
            if ($g->getAttribute('data-format') === 'scientific') {
                $valid = in_array($kind, ['piston', 'balloon'], true) && $plain && $numbers === 2 && $labels('unit');
            } else {
                $valid = $plain && $numbers === 1 && $axis->length === 1 && !$g->hasAttribute('data-format')
                    && (!$g->hasAttribute('data-initial') || plotValue($g, 'data-initial') > 0);
                if ($valid && $kind === 'manometer') {
                    $ref = plotValue($g, 'data-reference');
                    $valid = $ref !== null && $ref >= 0 && $ref >= plotValue($axis->item(0), 'data-min')
                        && $ref <= plotValue($axis->item(0), 'data-max');
                } elseif (!$labels('unit')) {
                    $valid = false;
                }
            }
            break;
        default:
            return 'unknown stem-chem model';
    }
    return $valid ? null : "invalid stem-chem $kind attributes or answer fields";
}
