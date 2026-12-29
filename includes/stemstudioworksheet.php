<?php

require_once __DIR__ . '/stemstudioauthor.php';

require_once __DIR__ . '/stemworksheethtml.php';
require_once __DIR__ . '/stemworksheetsource.php';
require_once __DIR__ . '/stemworksheetproject.php';
require_once __DIR__ . '/questionpartpoints.php';

function stemStudioWorksheetWithTex(array $sheet, bool $includeKey = false): array {
    require_once __DIR__ . '/../filter/math/ASCIIMath2TeX.php';
    $converter = new AMtoTeX();
    foreach ($sheet['questions'] as &$item) {
        // Restrict conversion to text nodes so image attributes and teacher markup stay intact.
        $convert = static fn(string $text) => preg_replace_callback('~<[^>]+>|\x60([^\x60<]*)\x60~u', function ($match) use ($converter) {
            if (!isset($match[1])) {
                return $match[0];
            }
            $tex = $converter->convert(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'));
            return $tex === '' ? $match[0] : ' \\(' . htmlspecialchars($tex, ENT_NOQUOTES, 'UTF-8') . '\\) ';
        }, $text);
        $item['html'] = $convert($item['html']);
        if (isset($item['context'])) $item['context'] = $convert($item['context']);
        if ($includeKey) {
            $item['key'] = preg_replace_callback('/`([^`\r\n]+)`/u', function ($match) use ($converter) {
                $tex = $converter->convert($match[1]);
                return $tex === '' ? $match[0] : '\\(' . $tex . '\\)';
            }, $item['key']);
        }
    }
    unset($item);
    if (isset($convert)) {
        $sheet['directionsHtml'] = $convert(($sheet['directionsHtml'] ?? '') ?: nl2br(htmlspecialchars($sheet['directions'], ENT_QUOTES), false));
    }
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
