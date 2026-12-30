<?php

// Reserve a position in the part heading for the assessment's actual weight.
// In a paper copy or an ungraded preview the empty span takes up no space.
function questionPartPointsMarker(int $part): string {
    return '<span class="question-part-value-' . $part . '"></span>';
}

/**
 * Validate the point values shared by the quick builder and assessment editor.
 * Return the part values and their whole-number question total.
 */
function parseQuestionPartPoints(array $values): array {
    $points = [];
    $totalHundredths = 0;
    foreach ($values as $index => $value) {
        $amount = is_numeric($value) ? filter_var($value, FILTER_VALIDATE_FLOAT) : false;
        if ($amount === false || $amount <= 0 || $amount > 9998 || round($amount, 2) !== $amount) {
            throw new InvalidArgumentException(sprintf(_('Part %d'), $index + 1) . '. ' .
                _('Enter positive points with up to two decimal places.'));
        }
        $points[] = $amount;
        $totalHundredths += (int) round($amount * 100);
    }
    if ($totalHundredths < 100 || $totalHundredths % 100 !== 0 || $totalHundredths > 999800) {
        throw new InvalidArgumentException(_('The part points must add up to a whole-number total from 1 to 9998.'));
    }
    return [$points, intdiv($totalHundredths, 100)];
}

function decodeQuestionPartPoints(?string $value): ?array {
    $points = $value === null ? null : json_decode($value, true);
    if (!is_array($points) || !array_is_list($points) || count($points) < 2) {
        return null;
    }
    try {
        return parseQuestionPartPoints($points)[0];
    } catch (InvalidArgumentException $e) {
        return null;
    }
}

function canOverrideQuestionPartWeights(array $weights, $wholeScoreMethod = ''): bool {
    return count($weights) > 1 && array_is_list($weights) && min($weights) > 0 &&
        !in_array($wholeScoreMethod, ['acct', 'singlescore', 'allornothing'], true);
}

function resolveQuestionPartWeights(array $weights, ?array $override, $wholeScoreMethod = ''): array {
    if ($override !== null && count($override) === count($weights) &&
        canOverrideQuestionPartWeights($weights, $wholeScoreMethod)) {
        return $override;
    }
    return $weights;
}
