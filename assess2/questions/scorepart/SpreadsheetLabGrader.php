<?php

namespace IMathAS\assess2\questions\scorepart;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/** Recompute lab calculations using the observations in an uploaded workbook or CSV. */
final class SpreadsheetLabGrader
{
    public const MAX_FILE_BYTES = 262144;
    private const MAX_SHEET_BYTES = 262144;
    private const HEADERS = [
        'densityspreadsheet' => ['mass_g', 'volume_ml', 'density_g_ml'],
        'plantgrowthspreadsheet' => ['start_cm', 'end_cm', 'change_cm'],
        'propagationspreadsheet' => ['started', 'successful', 'success_pct'],
        'descriptivespreadsheet' => ['observation', 'mean', 'median', 'sample_sd'],
        'regressionspreadsheet' => ['x', 'y', 'slope', 'intercept'],
        'ratespreadsheet' => ['start_x', 'end_x', 'start_y', 'end_y', 'rate'],
        'pressurevolumespreadsheet' => ['pressure_kpa', 'volume_ml', 'pv_kpa_ml'],
        'rectanglespreadsheet' => ['width', 'height', 'rectangle_area'],
        'ledgerspreadsheet' => ['change', 'balance'],
        'financialratiosspreadsheet' => ['current_assets', 'current_liabilities', 'sales', 'net_income', 'current_ratio', 'net_margin_pct'],
        'chisquarecontributionspreadsheet' => ['observed', 'expected', 'contribution'],
    ];
    private const MAX_MEASUREMENT_ROWS = 50;
    private const MAX_STATISTICS_ROWS = 200;
    private const XML_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const OFFICE_REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public static function supports(mixed $method): bool
    {
        return is_string($method) && isset(self::HEADERS[$method]);
    }

    public static function headers(string $method): array
    {
        return self::HEADERS[$method] ?? [];
    }

    public static function grade(string $content, string $extension, string $method): float
    {
        $headers = self::HEADERS[$method] ?? throw new InvalidArgumentException(_('Unknown spreadsheet lab.'));
        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException(_('The lab spreadsheet must be no larger than 256 KB.'));
        }
        $summaryInputs = match ($method) {
            'descriptivespreadsheet' => 1,
            'regressionspreadsheet' => 2,
            default => 0,
        };
        $maxRows = $summaryInputs ? self::MAX_STATISTICS_ROWS : self::MAX_MEASUREMENT_ROWS;
        $minRows = match ($method) {
            'ratespreadsheet', 'ledgerspreadsheet', 'financialratiosspreadsheet', 'chisquarecontributionspreadsheet' => 2,
            default => 3,
        };
        $rowLimit = sprintf(_('Include between %d and %d data rows.'), $minRows, $maxRows);
        $columns = count($headers);
        $rows = match ($extension) {
            'csv' => self::csvRows($content, $maxRows, $rowLimit),
            'xlsx' => self::workbookRows($content, $columns, $maxRows, $rowLimit),
            default => throw new InvalidArgumentException(_('Upload a CSV or an XLSX spreadsheet.')),
        };
        if ($rows === [] || array_shift($rows) !== $headers) {
            $message = match ($columns) {
                3 => _('Use these three column headers in order: %s.'),
                4 => _('Use these four column headers in order: %s.'),
                default => _('Use these column headers in order: %s.'),
            };
            throw new InvalidArgumentException(sprintf($message, implode(', ', $headers)));
        }
        if (count($rows) < $minRows) {
            throw new InvalidArgumentException($rowLimit);
        }

        foreach ($rows as &$row) {
            if ($summaryInputs && count($row) >= $summaryInputs && count($row) < $columns) {
                $row = array_pad($row, $columns, '');
            }
            if (count($row) !== $columns) {
                throw new InvalidArgumentException(sprintf(_('Each data row must have %d columns.'), $columns));
            }
        }
        unset($row);
        return $summaryInputs
            ? self::gradeSummary($rows, $summaryInputs)
            : self::gradeMeasurements($rows, $method);
    }

    private static function gradeMeasurements(array $rows, string $method): float
    {
        $correct = 0;
        $balanceInCents = 0;
        $answerCount = $method === 'financialratiosspreadsheet' ? 2 : 1;
        foreach ($rows as $row) {
            $values = array_map([self::class, 'number'], $row);
            $answers = array_splice($values, -$answerCount);
            $expected = match ($method) {
                'densityspreadsheet' => [self::density(...$values)],
                'plantgrowthspreadsheet' => [self::growth(...$values)],
                'propagationspreadsheet' => [self::propagation(...$values)],
                'ratespreadsheet' => [self::rate(self::boundedValues($values))],
                'pressurevolumespreadsheet' => [self::product(self::boundedValues($values), true)],
                'rectanglespreadsheet' => [self::product(self::boundedValues($values), false)],
                'ledgerspreadsheet' => [self::ledgerBalance(self::boundedValues($values)[0], $balanceInCents)],
                'financialratiosspreadsheet' => self::financialRatios(self::boundedValues($values)),
                'chisquarecontributionspreadsheet' => [self::chiSquareContribution(self::boundedValues($values))],
            };
            foreach ($expected as $i => $value) {
                if (!is_finite($value)) {
                    throw new InvalidArgumentException(_('One of the calculated results is outside the supported range.'));
                }
                if (in_array($method, ['densityspreadsheet', 'propagationspreadsheet', 'pressurevolumespreadsheet',
                    'rectanglespreadsheet', 'chisquarecontributionspreadsheet'], true) && $answers[$i] < 0) {
                    continue;
                }
                if (self::matches($answers[$i], $value)) {
                    $correct++;
                }
            }
        }
        return $correct / (count($rows) * $answerCount);
    }

    private static function boundedValues(array $values): array
    {
        foreach ($values as $value) {
            if ($value === null || abs($value) > 1e9) {
                throw new InvalidArgumentException(_('Enter a finite number between -1,000,000,000 and 1,000,000,000 for every observation.'));
            }
        }
        return $values;
    }

    private static function rate(array $values): float
    {
        [$startX, $endX, $startY, $endY] = $values;
        if ($endX <= $startX) {
            throw new InvalidArgumentException(_('For each interval, end_x must be greater than start_x.'));
        }
        return ($endY - $startY) / ($endX - $startX);
    }

    private static function product(array $values, bool $pressureVolume): float
    {
        [$first, $second] = $values;
        if ($pressureVolume && ($first <= 0 || $second <= 0)) {
            throw new InvalidArgumentException(_('Enter positive pressure and volume measurements.'));
        }
        if (!$pressureVolume && ($first <= 0 || $second < 0)) {
            throw new InvalidArgumentException(_('Enter a positive width and a nonnegative height for each rectangle.'));
        }
        return $first * $second;
    }

    private static function ledgerBalance(float $change, int &$balanceInCents): float
    {
        $rounded = round($change, 2);
        if (abs($rounded - $change) > 0.00000001) {
            throw new InvalidArgumentException(_('Enter each amount with at most two decimal places.'));
        }
        $balanceInCents += (int) round($rounded * 100);
        return $balanceInCents / 100;
    }

    private static function financialRatios(array $values): array
    {
        [$assets, $liabilities, $sales, $income] = $values;
        if ($assets < 0 || $liabilities <= 0 || $sales <= 0) {
            throw new InvalidArgumentException(_('Enter nonnegative current assets and positive current liabilities and sales.'));
        }
        return [$assets / $liabilities, 100 * ($income / $sales)];
    }

    private static function chiSquareContribution(array $values): float
    {
        [$observed, $expected] = $values;
        if ($observed < 0 || floor($observed) !== $observed || $expected <= 0) {
            throw new InvalidArgumentException(_('Enter a nonnegative whole observed count and a positive expected count.'));
        }
        return ($observed - $expected) ** 2 / $expected;
    }

    private static function density(?float $mass, ?float $volume): float
    {
        if ($mass === null || $volume === null || $mass <= 0 || $volume <= 0) {
            throw new InvalidArgumentException(_('Each measurement needs a positive numeric mass and volume.'));
        }
        $expected = $mass / $volume;
        if (!is_finite($expected)) {
            throw new InvalidArgumentException(_('One of the measurement ratios is outside the supported range.'));
        }
        return $expected;
    }

    private static function growth(?float $start, ?float $end): float
    {
        if ($start === null || $end === null || $start < 0 || $end < 0 || $start > 1e9 || $end > 1e9) {
            throw new InvalidArgumentException(_('Enter nonnegative numeric starting and ending measurements in centimeters.'));
        }
        return $end - $start;
    }

    private static function propagation(?float $started, ?float $successful): float
    {
        if ($started === null || $successful === null || $started < 1 || $started > 1e9 ||
            floor($started) !== $started || floor($successful) !== $successful ||
            $successful < 0 || $successful > $started) {
            throw new InvalidArgumentException(_('Use whole-number counts. Successful plants must be between zero and the number started.'));
        }
        return 100 * ($successful / $started);
    }

    private static function gradeSummary(array $rows, int $inputColumns): float
    {
        $observations = [];
        foreach ($rows as $i => $row) {
            foreach (array_slice($row, 0, $inputColumns) as $column => $value) {
                $value = self::number($value);
                if ($value === null || abs($value) > 1e9) {
                    throw new InvalidArgumentException(_('Enter a finite number between -1,000,000,000 and 1,000,000,000 for every observation.'));
                }
                $observations[$column][] = $value;
            }
            if ($i > 0 && array_filter(array_slice($row, $inputColumns), static fn($value) => $value !== '')) {
                throw new InvalidArgumentException(_('Put the calculated results on the first data row only.'));
            }
        }
        $expected = $inputColumns === 1
            ? self::descriptiveStatistics($observations[0])
            : self::regression($observations[0], $observations[1]);
        $submitted = array_slice($rows[0], $inputColumns);
        $correct = 0;
        foreach ($expected as $column => $value) {
            if (self::matches(self::number($submitted[$column]), $value)) {
                $correct++;
            }
        }
        return $correct / count($expected);
    }

    private static function descriptiveStatistics(array $values): array
    {
        $n = count($values);
        $mean = array_sum($values) / $n;
        $sumSquares = 0.0;
        foreach ($values as $value) {
            $sumSquares += ($value - $mean) ** 2;
        }
        sort($values, SORT_NUMERIC);
        $middle = intdiv($n, 2);
        $median = $n % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
        return [$mean, $median, sqrt($sumSquares / ($n - 1))];
    }

    private static function regression(array $x, array $y): array
    {
        if (min($x) === max($x)) {
            throw new InvalidArgumentException(_('Use at least two different x values to fit a regression line.'));
        }
        $meanX = array_sum($x) / count($x);
        $meanY = array_sum($y) / count($y);
        $sumSquares = 0.0;
        $sumProducts = 0.0;
        foreach ($x as $i => $value) {
            $dx = $value - $meanX;
            $sumSquares += $dx ** 2;
            $sumProducts += $dx * ($y[$i] - $meanY);
        }
        if ($sumSquares <= 0) {
            throw new InvalidArgumentException(_('The fitted line is outside the supported range.'));
        }
        $slope = $sumProducts / $sumSquares;
        $intercept = $meanY - $slope * $meanX;
        if (!is_finite($slope) || !is_finite($intercept)) {
            throw new InvalidArgumentException(_('The fitted line is outside the supported range.'));
        }
        return [$slope, $intercept];
    }

    private static function matches(?float $answer, float $expected): bool
    {
        // Accept the value rounded to four decimals, or a saved value with more precision.
        return $answer !== null && abs($answer - $expected) <= 0.0000500001;
    }

    private static function number(string $cell): ?float
    {
        if (!is_numeric($cell)) {
            return null;
        }
        $value = (float) $cell;
        return is_finite($value) ? $value : null;
    }

    private static function csvRows(string $content, int $maxRows, string $rowLimit): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to read CSV data.');
        }
        try {
            fwrite($stream, $content);
            rewind($stream);
            $rows = [];
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $row = array_map(static fn($value) => trim((string) $value), $row);
                if (array_filter($row, static fn($value) => $value !== '')) {
                    $rows[] = $row;
                }
                if (count($rows) > $maxRows + 1) {
                    throw new InvalidArgumentException($rowLimit);
                }
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function workbookRows(string $content, int $columns, int $maxRows, string $rowLimit): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'lab-sheet-');
        if ($temp === false) {
            throw new RuntimeException('Unable to allocate workbook storage.');
        }
        $zip = new ZipArchive();
        $opened = false;
        try {
            if (file_put_contents($temp, $content) !== strlen($content)) {
                throw new RuntimeException('Unable to read workbook data.');
            }
            $opened = $zip->open($temp, ZipArchive::RDONLY) === true;
            if (!$opened || $zip->numFiles > 200) {
                throw new InvalidArgumentException(_('Use a small XLSX workbook containing only the lab worksheet.'));
            }
            $workbook = self::xml($zip, 'xl/workbook.xml');
            $workbook->registerNamespace('s', self::XML_NS);
            $sheets = $workbook->query('/s:workbook/s:sheets/s:sheet');
            if ($sheets->length !== 1) {
                throw new InvalidArgumentException(_('Use an XLSX workbook with exactly one worksheet.'));
            }
            $relationship = $sheets->item(0)->getAttributeNS(self::OFFICE_REL_NS, 'id');
            $relationships = self::xml($zip, 'xl/_rels/workbook.xml.rels');
            $relationships->registerNamespace('r', self::PACKAGE_REL_NS);
            $worksheet = null;
            foreach ($relationships->query('/r:Relationships/r:Relationship') as $node) {
                if ($node->getAttribute('Id') !== $relationship) {
                    continue;
                }
                $target = $node->getAttribute('Target');
                if ($node->getAttribute('Type') === self::OFFICE_REL_NS . '/worksheet' &&
                    $node->getAttribute('TargetMode') !== 'External' &&
                    preg_match('~^(?:/xl/)?worksheets/[a-zA-Z0-9_-]+\.xml$~D', $target)) {
                    $worksheet = str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target;
                }
                break;
            }
            if ($worksheet === null) {
                throw new InvalidArgumentException(_('The workbook worksheet could not be read.'));
            }
            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $lookup = self::xml($zip, 'xl/sharedStrings.xml');
                $lookup->registerNamespace('s', self::XML_NS);
                foreach ($lookup->query('/s:sst/s:si') as $node) {
                    $strings[] = self::textRuns($lookup, $node);
                }
            }
            return self::sheetRows(self::xml($zip, $worksheet), $strings, $columns, $maxRows, $rowLimit);
        } finally {
            if ($opened) {
                $zip->close();
            }
            unlink($temp);
        }
    }

    private static function xml(ZipArchive $zip, string $entry): DOMXPath
    {
        $bytes = $zip->getFromName($entry, self::MAX_SHEET_BYTES + 1);
        $document = new DOMDocument();
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_SHEET_BYTES ||
            preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $bytes) ||
            !@$document->loadXML($bytes, LIBXML_NONET) || $document->doctype !== null) {
            throw new InvalidArgumentException(_('A required XLSX worksheet or workbook entry could not be read.'));
        }
        return new DOMXPath($document);
    }

    private static function textRuns(DOMXPath $lookup, DOMElement $node): string
    {
        $text = '';
        foreach ($lookup->query('./s:t|./s:r/s:t', $node) as $part) {
            $text .= $part->textContent;
        }
        return $text;
    }

    private static function sheetRows(DOMXPath $sheet, array $strings, int $columns, int $maxRows, string $rowLimit): array
    {
        $sheet->registerNamespace('s', self::XML_NS);
        $rows = [];
        foreach ($sheet->query('/s:worksheet/s:sheetData/s:row') as $row) {
            $values = array_fill(0, $columns, '');
            $seen = [];
            foreach ($sheet->query('s:c', $row) as $cell) {
                $type = $cell->getAttribute('t');
                $value = (string) $sheet->evaluate('string(s:v)', $cell);
                if ($type === 's') {
                    if (!ctype_digit($value) || !array_key_exists((int) $value, $strings)) {
                        throw new InvalidArgumentException(_('An XLSX text cell could not be read.'));
                    }
                    $value = $strings[(int) $value];
                } elseif ($type === 'inlineStr') {
                    $inline = $sheet->query('s:is', $cell)->item(0);
                    $value = $inline instanceof DOMElement ? self::textRuns($sheet, $inline) : '';
                } elseif (!in_array($type, ['', 'n', 'str'], true)) {
                    // Preserve the occupied cell so invalid Excel types cannot count as a numeric answer.
                    $value = '#INVALID!';
                }
                $value = trim($value);
                if (!preg_match('/^([A-Z])[1-9][0-9]*$/D', $cell->getAttribute('r'), $match) ||
                    ord($match[1]) - ord('A') >= $columns) {
                    if ($value !== '') {
                        throw new InvalidArgumentException(sprintf(_('Use only columns A through %s for the lab data.'), chr(ord('A') + $columns - 1)));
                    }
                    continue;
                }
                $column = ord($match[1]) - ord('A');
                if (isset($seen[$column])) {
                    throw new InvalidArgumentException(_('A workbook row contains the same cell more than once.'));
                }
                $seen[$column] = true;
                $values[$column] = $value;
            }
            if (array_filter($values, static fn($value) => $value !== '')) {
                $rows[] = $values;
            }
            if (count($rows) > $maxRows + 1) {
                throw new InvalidArgumentException($rowLimit);
            }
        }
        return $rows;
    }
}
