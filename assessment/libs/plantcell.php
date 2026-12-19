<?php
// A model of a photosynthetic plant cell. See plantcell.html for the question template.
global $allowedmacros;
array_push($allowedmacros, 'plantcellsetup', 'plantcellscore', 'plantcellpartial', 'plantcellweighted', 'plantcellkey');

function plantcellparts() {
    static $parts;
    if (!isset($parts)) {
        $parts = json_decode(file_get_contents(__DIR__ . '/plantcell/parts.json'), true, 16, JSON_THROW_ON_ERROR);
    }
    return $parts;
}

function plantcelltargets($targets) {
    $order = array_column(plantcellparts(), 'id');
    $numbers = array();
    foreach ((array)$targets as $id) {
        $index = array_search($id, $order, true);
        if ($index === false || in_array($index + 1, $numbers, true)) return array();
        $numbers[] = $index + 1;
    }
    return $numbers;
}

function plantcellinput($value, $part) {
    if (is_array($value)) $value = $part === null ? '' : ($value[$part] ?? '');
    return is_scalar($value) ? trim((string)$value) : '';
}

// Only a list of distinct visible numbers is a submission. Never award a point
// for an invalid token by dropping it or by coercing it to a number.
function plantcellnumbers($text) {
    if (!preg_match('/^[1-7](?:\s*,\s*[1-7]){0,6}$/D', $text)) return array();
    $ids = array_map('intval', explode(',', $text));
    return count(array_unique($ids)) === count($ids) ? $ids : array();
}

function plantcellfraction($text, $targets) {
    $wanted = plantcelltargets($targets);
    $chosen = plantcellnumbers($text);
    if (!$wanted || !$chosen || array_diff($chosen, $wanted)) return 0;
    return count($chosen) / count($wanted);
}

// A String question compares the provided key to the response. Return the
// response only when the set matches. Never echo arbitrary text as a key
// because " or " in a String key would create more valid alternatives.
function plantcellscore($stua, $targets, $part = null) {
    $text = plantcellinput($stua, $part);
    if (plantcellfraction($text, $targets) == 1) return $text;
    return strcasecmp($text, 'wrong') === 0 ? 'incorrect' : 'wrong';
}

function plantcellpartial($stua, $targets, $part = null) {
    $text = plantcellinput($stua, $part);
    $fraction = plantcellfraction($text, $targets);
    return ($fraction > 0 && $fraction < 1) ? array($text, $fraction) : array();
}

// Relative shares follow the teacher's target order, independent of click order.
function plantcellweighted($stua, $targets, $shares, $part = null) {
    $text = plantcellinput($stua, $part);
    $wanted = plantcelltargets($targets);
    $chosen = plantcellnumbers($text);
    if (!$chosen || array_diff($chosen, $wanted) || !is_array($shares) || !array_is_list($shares)
        || count($shares) !== count($wanted)) return [];
    $earned = 0;
    foreach ($wanted as $i=>$number) {
        $share = $shares[$i];
        if (!is_numeric($share) || $share != (int)$share || $share < 1 || $share > 100) return [];
        if (in_array($number, $chosen, true)) $earned += $share;
    }
    $total = array_sum($shares);
    return $earned < $total ? [$text, $earned / $total] : [];
}

function plantcellkey($targets) {
    $labels = array();
    $parts = plantcellparts();
    foreach (plantcelltargets($targets) as $n) $labels[] = "Part $n (" . $parts[$n-1]['name'] . ')';
    return $labels ? implode(', ', $labels) : 'Check the plant cell targets';
}

function plantcellsetup($stua, $qn, $count = 1, $part = null) {
    $count = max(0, min(7, intval($count)));
    $data = plantcellparts();
    $list = '';
    foreach ($data as $index => &$item) {
        $number = $index + 1;
        $item['id'] = 'p' . $number;
        if ($count) unset($item['name'], $item['description']);
        $line = $count ? 'Part ' . $number . '. ' . $item['clue'] : $item['name'] . '. ' . $item['description'];
        $list .= '<li>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</li>';
    }
    unset($item);
    $id = uniqid('plantcell_');
    $cfg = array('id' => $id, 'qn' => $part === null ? intval($qn)-1 : 1000*intval($qn)+intval($part),
        'count' => $count, 'parts' => $data, 'saved' => plantcellnumbers(plantcellinput($stua, $part)));
    $json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    $help = $count === 0 ? 'Rotate the model and choose a part to learn its function.'
        : ($count === 1 ? 'Select one part or type its number in the answer box.'
            : "Choose $count parts or type their numbers separated by commas. Select a part again to remove it.");
    $js = file_get_contents(__DIR__ . '/plantcell/model.js') . file_get_contents(__DIR__ . '/plantcell/answer.js');
    return '<div style="max-width:680px"><p>' . $help . '</p><div id="' . $id . '"><ul>' . $list . '</ul></div></div>'
        . '<script type="text/javascript">initstack.push(function(){' . $js . 'plantcellStart(' . $json . ');});</script>';
}
