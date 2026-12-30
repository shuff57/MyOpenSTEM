<?php

require_once __DIR__ . '/stemstudioauthor.php';

require_once __DIR__ . '/stemworksheethtml.php';
require_once __DIR__ . '/stemworksheetsource.php';
require_once __DIR__ . '/stemworksheetproject.php';
require_once __DIR__ . '/questionpartpoints.php';

// Group only a standalone differential ratio or primed quotient. In
// longer expressions the author controls precedence with parentheses.
function stemWorksheetFormula(AMtoTeX $converter, string $expression): string {
    // A copied prime can be a typographic apostrophe or a Unicode prime.
    // Use its ASCII spelling only when the whole quotient matches below.
    $formula = strtr(trim($expression), ['’' => "'", '′' => "'", '″' => "''", '‴' => "'''", '⁗' => "''''"]);
    if (preg_match('~^(d[a-zA-Z])\h*/\h*(d[a-zA-Z])$~uD', $formula, $parts) ||
        (str_contains($formula, "'") && preg_match(
            "~^([a-zA-Z]'{0,4}|[0-9]+)\\h*/\\h*([a-zA-Z]'{0,4}|[0-9]+)$~uD", $formula, $parts
        ))) {
        // dx, dy, dz and dt already have definitions in AMtoTeX. Keep the
        // original grouping for these and other single ASCIIMath tokens.
        $operand = static fn(string $s): string =>
            preg_match('~^(?:d[xyzt]|[a-zA-Z]|[0-9]+)$~D', $s) ? $s : '(' . $s . ')';
        $expression = $operand($parts[1]) . '/' . $operand($parts[2]);
    }
    return $converter->convert($expression);
}

function stemStudioWorksheetWithTex(array $sheet, bool $includeKey = false): array {
    require_once __DIR__ . '/../filter/math/ASCIIMath2TeX.php';
    $converter = new AMtoTeX();
    $convert = static function (string $html) use ($converter): string {
        if (!str_contains($html, chr(96))) return $html;
        $doc = stemWorksheetDom($html);
        $xp = new DOMXPath($doc);
        // Program literals and attribute values are not ASCIIMath, even when
        // they contain paired backticks. Only rewrite visible prose nodes.
        foreach ($xp->query('//body//text()[not(ancestor::pre or ancestor::code or ancestor::kbd or ancestor::samp)]') as $node) {
            $node->nodeValue = preg_replace_callback('~(?<!\\\\)\x60([^\x60\r\n]+)\x60~u', static function ($match) use ($converter) {
                $tex = stemWorksheetFormula($converter, $match[1]);
                return $tex === '' ? $match[0] : ' \\(' . $tex . '\\) ';
            }, $node->nodeValue);
        }
        return stemWorksheetBody($doc);
    };
    foreach ($sheet['questions'] as &$item) {
        $item['html'] = $convert($item['html']);
        if (isset($item['context'])) $item['context'] = $convert($item['context']);
        if ($includeKey) {
            $item['key'] = preg_replace_callback('/`([^`\r\n]+)`/u', function ($match) use ($converter) {
                $tex = stemWorksheetFormula($converter, $match[1]);
                return $tex === '' ? $match[0] : '\\(' . $tex . '\\)';
            }, $item['key']);
        }
    }
    unset($item);
    $sheet['directionsHtml'] = $convert(($sheet['directionsHtml'] ?? '') ?: nl2br(htmlspecialchars($sheet['directions'], ENT_QUOTES), false));
    $sheet['endingHtml'] = $convert($sheet['endingHtml'] ?? '');
    return $sheet;
}

function stemStudioWorksheetFigure(string $id, $data): array {
    $bytes = is_string($data) && strlen($data) <= 2000000 ? base64_decode($data, true) : false;
    $image = is_string($bytes) && $bytes !== '' ? @getimagesizefromstring($bytes) : false;
    if (!$image || !in_array($image['mime'], ['image/png', 'image/jpeg'], true) ||
        $image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > 12000000 ||
        !hash_equals(hash('sha256', $bytes), $id)) {
        throw new InvalidArgumentException(_('A worksheet figure needs valid embedded PNG or JPEG data.'));
    }
    return ['mimeType' => $image['mime'], 'data' => base64_encode($bytes)];
}
