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
    ];
    private const MIN_ROWS = 3;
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
        $columns = count($headers);
        $rows = match ($extension) {
            'csv' => self::csvRows($content, $maxRows),
            'xlsx' => self::workbookRows($content, $columns, $maxRows),
            default => throw new InvalidArgumentException(_('Upload a CSV or an XLSX spreadsheet.')),
        };
        if ($rows === [] || array_shift($rows) !== $headers) {
            $message = $columns === 3 ? _('Use these three column headers in order: %s.') : _('Use these four column headers in order: %s.');
            throw new InvalidArgumentException(sprintf($message, implode(', ', $headers)));
        }
        if (count($rows) < self::MIN_ROWS) {
            throw new InvalidArgumentException(self::rowLimitMessage($maxRows));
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
        foreach ($rows as $row) {
            [$before, $after, $answer] = array_map([self::class, 'number'], $row);
            $expected = match ($method) {
                'densityspreadsheet' => self::density($before, $after),
                'plantgrowthspreadsheet' => self::growth($before, $after),
                'propagationspreadsheet' => self::propagation($before, $after),
            };
            if (self::matches($answer, $expected) && ($method === 'plantgrowthspreadsheet' || $answer >= 0)) {
                $correct++;
            }
        }
        return $correct / count($rows);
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

    private static function rowLimitMessage(int $maxRows): string
    {
        return sprintf(_('Include between %d and %d data rows.'), self::MIN_ROWS, $maxRows);
    }

    private static function number(string $cell): ?float
    {
        if (!is_numeric($cell)) {
            return null;
        }
        $value = (float) $cell;
        return is_finite($value) ? $value : null;
    }

    private static function csvRows(string $content, int $maxRows): array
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
                    throw new InvalidArgumentException(self::rowLimitMessage($maxRows));
                }
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function workbookRows(string $content, int $columns, int $maxRows): array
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
            return self::sheetRows(self::xml($zip, $worksheet), $strings, $columns, $maxRows);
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

    private static function sheetRows(DOMXPath $sheet, array $strings, int $columns, int $maxRows): array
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
                throw new InvalidArgumentException(self::rowLimitMessage($maxRows));
            }
        }
        return $rows;
    }
}
