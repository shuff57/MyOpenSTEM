<?php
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
            if (!in_array($types[$i] ?? '', ['number', 'calculated'], true) || $field->hasAttribute('data-mq')) {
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
            $valid = $plain && substr_count($equation, '→') === 1 && count($terms) === $numbers && $numbers <= 12
                && !array_filter($terms, fn($s) => !preg_match('/^[A-Z(][A-Za-z()0-9₀-₉⁰¹²³⁴⁵⁶⁷⁸⁹⁺⁻]*$/uD', $s))
                && in_array($g->getAttribute('data-display'), ['', 'compare'], true);
            break;
        case 'trace':
            $fixed = $labels('equation');
            $valid = ($fixed || ($radios >= 2 && count($groups) === 1))
                && !array_filter($fixed, fn($s) => substr_count($s, '→') !== 1)
                && ($g->getAttribute('data-display') === 'sides' ? $numbers === 2 && $fixed
                    : count($labels('elements')) === $numbers);
            break;
        case 'ions':
            $valid = $checks >= 2 && count($groups) === 1 && $checks === $fields->length;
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
