<?php

// Collect the public scale of a native response widget, never its values.
// This is a small subset of stemwidgets.js. An existing data series, fit,
// linked field, custom mode or mixed plot needs the author's paper version.
final class StemWorksheetBlankPlot {
    private static function number(string $value): ?float {
        return preg_match('/^-?(?:0|[1-9]\d{0,3})(?:\.\d{1,3})?$/D', $value) ? (float)$value : null;
    }

    private static function spec(DOMXPath $xp, DOMElement $node): ?array {
        $kind = $node->getAttribute('class');
        $allowed = match ($kind) {
            'stem-scatter' => ['x', 'xmin', 'xmax', 'ymin', 'ymax', 'step', 'xlabel', 'ylabel'],
            'stem-graph' => ['type', 'labels', 'min', 'max', 'step', 'xlabel', 'ylabel'],
            'stem-axis' => ['min', 'max', 'step', 'precision', 'label', 'marker', 'orientation'],
            'stem-interval' => ['min', 'max', 'step', 'marker'],
            default => [],
        };
        if (!$allowed || $node->tagName !== 'div') return null;
        foreach ($node->attributes as $attribute) {
            if ($attribute->name === 'class') continue;
            if (!str_starts_with($attribute->name, 'data-') ||
                !in_array(substr($attribute->name, 5), $allowed, true)) return null;
        }
        // Use only standalone widgets, outside answer choices and tables.
        foreach ($xp->query('ancestor::*[not(self::html or self::body)]', $node) as $parent) {
            if ($parent->tagName !== 'div' || !preg_match('/^(?:question qscope\d+|stem-responses)$/D', $parent->getAttribute('class')) ||
                !in_array($parent->getAttribute('role'), ['', 'region'], true)) return null;
        }
        if ($xp->query('.//*[not(self::div or self::span or self::input)]', $node)->length) return null;
        $fields = $xp->query('.//input', $node);
        foreach ($fields as $field) {
            if ($field->getAttribute('type') !== 'text' || $field->getAttribute('value') !== '' ||
                $field->hasAttribute('readonly') || $field->hasAttribute('disabled') || $field->hasAttribute('data-mq')) return null;
        }
        $get = static fn(string $field, string $fallback = '') => $node->hasAttribute('data-' . $field)
            ? $node->getAttribute('data-' . $field) : $fallback;
        $prefix = $kind === 'stem-scatter' ? 'y' : '';
        $line = $kind === 'stem-graph';
        $min = self::number($get($prefix . 'min', $line ? '0' : ''));
        $max = self::number($get($prefix . 'max', $line ? '10' : ''));
        $step = self::number($get('step', $line || ($kind === 'stem-axis' && !$node->hasAttribute('data-precision')) ? '1' : ''));
        if ($min === null || $max === null || $min >= $max || !($step > 0)) return null;
        $span = ($max - $min) / $step;
        if ($span < 1 - 1e-6 || $span > 100 + 1e-6 || abs($span - round($span)) > 1e-6) return null;
        $spec = ['min' => $min, 'max' => $max, 'step' => $step];
        if ($kind === 'stem-axis' || $kind === 'stem-interval') {
            if ($fields->length !== ($kind === 'stem-axis' ? 1 : 2)) return null;
            $label = $get('label');
            if ($kind === 'stem-axis' && $node->hasAttribute('data-precision')) {
                if (!preg_match('/^[0-3]$/D', $get('precision'))) return null;
            } elseif ($kind === 'stem-axis' && ($label !== '' || $node->hasAttribute('data-marker') || $get('orientation') !== '')) {
                return null;
            }
            if (!in_array($get('orientation'), ['', 'vertical'], true)) return null;
            $spec['vertical'] = $get('orientation') === 'vertical';
            if ($node->hasAttribute('data-marker')) {
                $marker = self::number($get('marker'));
                if ($marker === null || $marker < $min || $marker > $max) return null;
                $spec['marker'] = $marker;
            }
            $spec['label'] = $label;
        } else {
            // Native line plots always measure height from zero. A scatter
            // plot instead uses its explicit lower and upper bounds.
            if ($line && ($get('type') !== 'line' || $min !== 0.0)) return null;
            $values = explode('|', $get($kind === 'stem-scatter' ? 'x' : 'labels'));
            if (count($values) !== $fields->length || count($values) < 2 || count($values) > 12) return null;
            $x = [];
            foreach ($values as $i => $value) {
                $coord = self::number($value);
                if ($coord === null || ($i && $coord <= $x[$i - 1])) return null;
                if ($i >= 2 && abs(($coord - $x[$i - 1]) - ($x[1] - $x[0])) > 1e-6) return null;
                $x[] = $coord;
            }
            if (($node->hasAttribute('data-xmin') && self::number($get('xmin')) !== $x[0]) ||
                ($node->hasAttribute('data-xmax') && self::number($get('xmax')) !== end($x))) return null;
            $spec['x'] = $x;
            $spec['xlabel'] = !$line && $get('xlabel') === '' ? 'x' : trim($get('xlabel'));
            $spec['ylabel'] = !$line && $get('ylabel') === '' ? 'y' : trim($get('ylabel'));
        }
        foreach (['label', 'xlabel', 'ylabel'] as $attr) {
            if (isset($spec[$attr]) && !preg_match('/^[\pL\pN ,·.()\/%+\x{2212}-]{0,40}$/uD', $spec[$attr])) return null;
        }
        return $spec;
    }

    public static function collect(DOMXPath $xp): array {
        $review = ['review' => true];
        // Other plots and chemistry instruments can carry given data. Even
        // when a second, blank scale could be drawn, it is not the full task.
        $other = ['stem-curve-pair', 'stem-density', 'stem-tail', 'stem-marks', 'stem-coverage',
            'stem-sampling', 'stem-venn', 'stem-sortvenn', 'stem-fillvenn', 'stem-probtree',
            'stem-events', 'stem-series', 'stem-observations', 'stem-bins', 'stem-chem'];
        $nodes = [];
        foreach ($xp->query('//*[contains(@class,"stem-")]') as $node) {
            $classes = preg_split('/\s+/', trim($node->getAttribute('class')));
            if (array_intersect($classes, $other)) return $review;
            if (array_intersect($classes, ['stem-scatter', 'stem-axis', 'stem-interval', 'stem-graph'])) $nodes[] = $node;
        }
        if (!$nodes) return [];
        if (count($nodes) > 2 || $xp->query('//img | //svg | //canvas | //embed | //*[@data-pie]')->length) return $review;
        $panels = [];
        foreach ($nodes as $node) {
            $spec = self::spec($xp, $node);
            if (!$spec) return $review;
            if ($panels) {
                // One shared picture keeps a matched pair together in every format.
                if ($node->getAttribute('class') !== $nodes[0]->getAttribute('class') ||
                    !$node->parentNode->isSameNode($nodes[0]->parentNode) || !isset($spec['x'], $panels[0]['x']) ||
                    !$node->hasAttribute('data-ylabel') || !$nodes[0]->hasAttribute('data-ylabel') ||
                    $spec['ylabel'] === '' || $panels[0]['ylabel'] === '' || $spec['ylabel'] === $panels[0]['ylabel'] ||
                    array_diff_key($spec, ['ylabel' => true]) !== array_diff_key($panels[0], ['ylabel' => true])) return $review;
            }
            $panels[] = $spec;
        }
        return ['panels' => $panels];
    }
}
