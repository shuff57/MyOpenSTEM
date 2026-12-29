<?php
// Utilities shared by independent student rendering and offline answer probes.
if (PHP_SAPI !== 'cli') exit;

// DOM removal handles nesting. Stripping the tags alone would retain private text.
function visibleMarkup(string $html): string {
    if (!preg_match('~\bhidden\b|/\*|\b(?:opacity|display|visibility)\s*:|<(?:script|style|template|noscript)\b~i', $html)) {
        return $html;
    }
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . protectInequalities($html) . '</div>', LIBXML_NONET);
    $xp = new DOMXPath($dom);
    $remove = [];
    foreach ($xp->query('//script|//style|//template|//noscript|//*[@hidden or @style or @aria-hidden or @class]') as $node) {
        if (in_array($node->nodeName, ['script', 'style', 'template', 'noscript'], true)
                || $node->hasAttribute('hidden') || strtolower(trim($node->getAttribute('aria-hidden'))) === 'true'
                || preg_match('/(?:^|\s)hidden(?:\s|$)/i', $node->getAttribute('class'))
                || preg_match('/(?:^|;)\s*(?:display\s*:\s*none\b|visibility\s*:\s*(?:hidden|collapse)\b|'
                              . 'opacity\s*:\s*(?:0+(?:\.0*)?|\.0+)%?\s*(?:!important\s*)?(?:;|$))/i',
                              preg_replace('~/\*.*?\*/~s', '', $node->getAttribute('style')))) {
            $remove[] = $node;
        }
    }
    foreach ($remove as $node) {
        $node->parentNode?->removeChild($node);
    }
    $body = $dom->getElementsByTagName('body')->item(0);
    if (!$body) return '';
    $result = '';
    foreach ($body->childNodes as $node) $result .= $dom->saveHTML($node);
    return $result;
}

// Every actual engine part needs a visible response field and a scoring probe.
// A literal array can be extended by $anstypes[2] just as a loop can add parts.
function renderedParts(array $q, array $params, string $html): array {
    // A stylesheet can hide any element. Do not try to reproduce the CSS
    // cascade in a plain-text export, including CSS built by question code.
    if (preg_match('~<(?:style|link)\b~i', $html)) {
        throw new RuntimeException('cannot isolate student content with a custom stylesheet');
    }
    $multipart = $q['TYPE'] === 'multipart';
    $base = $multipart ? 1000 : 0;
    $rendered = [];
    foreach ($params as $index => $param) {
        if (is_int($index) && isset($param['qtype'])) $rendered[$index - $base] = $param['qtype'];
    }
    ksort($rendered);
    if (!$rendered || array_keys($rendered) !== range(0, count($rendered) - 1)
            || array_diff($rendered, SEED_PART_TYPES)) {
        throw new RuntimeException('missing, noncontiguous or unsupported rendered part types');
    }
    if (!$multipart && $rendered !== [$q['TYPE']]) {
        throw new RuntimeException('single response type disagrees with engine');
    }
    if ($multipart && !$q['dynamic'] && array_slice($rendered, 0, count($q['anstypes'])) !== $q['anstypes']) {
        throw new RuntimeException('declared part types disagree with the rendered controls');
    }
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . visibleMarkup(protectInequalities($html)) . '</div>', LIBXML_NONET);
    $xp = new DOMXPath($dom);
    $fields = [];
    foreach ($xp->query('//input[@name]|//select[@name]|//textarea[@name]') as $field) {
        if (!preg_match('/^qn(\d+)(?:$|-|\[)/', $field->getAttribute('name'), $match)) continue;
        $i = (int)$match[1] - $base;
        if (strtolower($field->getAttribute('type')) === 'hidden' && ($rendered[$i] ?? '') !== 'draw') continue;
        $fields[$i] = true;
    }
    ksort($fields);
    if (array_keys($rendered) !== array_keys($fields)) {
        throw new RuntimeException('the rendered answer boxes do not match the engine part indices');
    }
    return $rendered;
}

function roundedProbe(float $value, int $places, ?int $significant): string {
    // Round the significant digits first. Formatting the original binary
    // float can append spurious digits, while an E mantissa with a decimal
    // point can fail the engine's integer-only guard.
    if ($significant !== null && $places < 0) {
        $digits = round($value / (10 ** -$places));
        return number_format($digits, 0, '.', '') . str_repeat('0', -$places);
    }
    return number_format(round($value, $places), max(0, $places), '.', '');
}

function alternativeProbe(string $type, string $value): string {
    if ($type === 'numfunc') {
        return preg_match('/[<>=]/', $value) ? $value . '+7' : "($value)+7";
    }
    if ($type === 'chemeqn') {
        if (str_contains($value, '->')) {
            return str_contains($value, 'Fe') ? '2H_2 + O_2 -> 2H_2O' : '4Fe + 3O_2 -> 2Fe_2O_3';
        }
        return str_contains($value, 'Xe') ? 'KCl' : 'XeF_6';
    }
    if ($type === 'string') {
        $bad = 'zzzz';
        while (stripos($value, $bad) !== false) $bad .= 'z';
        return $bad;
    }
    // An arbitrary constant interval might actually be the requested answer.
    // Use an endpoint absent from all numeric bounds, even when written as decimals.
    preg_match_all('/[+-]?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/', $value, $matches);
    $numbers = array_map('floatval', $matches[0]);
    $start = 2;
    while (in_array((float)$start, $numbers, true) || in_array((float)($start + 1), $numbers, true)) $start += 2;
    return '[' . $start . ',' . ($start + 1) . ']';
}

// Translate a blind reader's letters back to the controls in the independent render.
// Text, chemistry, algebra, intervals and numeric answers go through the native scorer.
function readerScore(string $answer, string $type, string $name, int $part, array $opts,
                     string $expected, callable $score): ?float {
    if ($type === 'matching') {
        $letters = strtolower(preg_replace('/\s+/', '', $answer));
        return $letters === $expected ? 1.0 : 0.0;
    }
    if ($type === 'choices' || $type === 'multans') {
        $letters = array_map('trim', explode(',', strtolower($answer)));
        if (count($letters) !== count(array_unique($letters)) || ($type === 'choices' && count($letters) !== 1)) {
            return 0.0;
        }
        $labels = array_keys($opts[$name] ?? []);
        $selected = [];
        foreach ($letters as $letter) {
            if (!preg_match('/^[a-z]$/D', $letter)) return 0.0;
            $position = ord($letter) - 97;
            if (!array_key_exists($position, $labels)) return 0.0;
            $selected[$labels[$position]] = (string)$labels[$position];
        }
        $answer = $type === 'choices' ? reset($selected) : $selected;
    }
    return $score($part, [$name => $answer]);
}
