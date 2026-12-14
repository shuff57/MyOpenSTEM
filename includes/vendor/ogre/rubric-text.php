<?php

// Adapted from O.G.R.E.'s textToCriteria point format in ogre-desktop/src/lib/rubric-utils.ts
// at 6a8c0853cee827c9aba66f34432ce6ffb6c1dd99.
function ogrePointCriteria(string $text): array {
    $criteria = [];
    $category = '';
    $modelStart = strpos($text, '--- Model Response ---');
    if ($modelStart !== false) {
        $text = substr($text, 0, $modelStart);
    }
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^##\s+(.+?)(?:\s*\[(\d+(?:\.\d+)?)%\])?$/', $line, $match)) {
            if (isset($match[2])) {
                throw new InvalidArgumentException(_('Convert OGRE percentage weights to points before pasting this rubric.'));
            }
            $category = $match[1];
            continue;
        }
        if (!preg_match('/^(.+?)\s*\((\d{1,4}(?:\.\d{1,3})?)\s*pts?(?:,\s*(\d+(?:\.\d+)?)%\s*)?\)\s*(?::\s*(.*))?$/i', $line, $match)) {
            throw new InvalidArgumentException(_('Use scored OGRE criteria in the form Criterion (2pts) with an optional description.'));
        }
        if (($match[3] ?? '') !== '') {
            throw new InvalidArgumentException(_('Convert OGRE percentage weights to points before pasting this rubric.'));
        }
        $criterion = ($category === '' ? '' : $category . ' — ') . $match[1];
        if (($match[4] ?? '') !== '') {
            $criterion .= ' — ' . $match[4];
        }
        [$whole, $decimal] = array_pad(explode('.', $match[2], 2), 2, '');
        $points = (int)$whole * 1000 + (int)str_pad($decimal, 3, '0');
        if ($points <= 0) {
            throw new InvalidArgumentException(_('Give every imported OGRE criterion a positive point value.'));
        }
        $criteria[] = ['text' => $criterion, 'points' => $points];
    }
    return $criteria;
}
