<?php
// Check the rendered field order and per-version metadata needed by
// stemchemistry.js. The ordinary answer key and score still belong to check.php.
function chemistryError(DOMXPath $xp, DOMElement $g, array $types): ?string {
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
