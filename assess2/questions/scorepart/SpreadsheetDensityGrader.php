<?php

namespace IMathAS\assess2\questions\scorepart;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/** Deterministic grading for a spreadsheet of measured mass, volume, and calculated density. */
final class SpreadsheetDensityGrader
{
    public const MAX_FILE_BYTES = 262144;
    private const MAX_SHEET_BYTES = 262144;
    private const HEADERS = ['mass_g', 'volume_ml', 'density_g_ml'];
    private const MIN_ROWS = 3;
    private const MAX_ROWS = 50;
    private const XML_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const OFFICE_REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public static function grade(string $content, string $extension): float
    {
        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException(_('The lab spreadsheet must be no larger than 256 KB.'));
        }
        $rows = match ($extension) {
            'csv' => self::csvRows($content),
            'xlsx' => self::workbookRows($content),
            default => throw new InvalidArgumentException(_('Upload a CSV or an XLSX spreadsheet.')),
        };
        if ($rows === [] || array_shift($rows) !== self::HEADERS) {
            throw new InvalidArgumentException(_('Use these three column headers in order: mass_g, volume_ml, density_g_ml.'));
        }
        $count = count($rows);
        if ($count < self::MIN_ROWS || $count > self::MAX_ROWS) {
            throw new InvalidArgumentException(_('Include between 3 and 50 measurement rows.'));
        }

        $correct = 0;
        foreach ($rows as $row) {
            if (count($row) !== 3) {
                throw new InvalidArgumentException(_('Each measurement row must have three columns.'));
            }
            [$mass, $volume, $density] = array_map([self::class, 'number'], $row);
            if ($mass === null || $volume === null || $mass <= 0 || $volume <= 0) {
                throw new InvalidArgumentException(_('Each measurement needs a positive numeric mass and volume.'));
            }
            $expected = $mass / $volume;
            if (!is_finite($expected)) {
                throw new InvalidArgumentException(_('One of the measurement ratios is outside the supported range.'));
            }
            // Accept the value rounded to four decimals, or a saved value with more precision.
            if ($density !== null && $density >= 0 && abs($density - $expected) <= 0.0000500001) {
                $correct++;
            }
        }
        return $correct / $count;
    }

    private static function number(string $cell): ?float
    {
        if (!is_numeric($cell)) {
            return null;
        }
        $value = (float) $cell;
        return is_finite($value) ? $value : null;
    }

    private static function csvRows(string $content): array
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
                if (count($rows) > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException(_('Include between 3 and 50 measurement rows.'));
                }
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function workbookRows(string $content): array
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
            return self::sheetRows(self::xml($zip, $worksheet), $strings);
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

    private static function sheetRows(DOMXPath $sheet, array $strings): array
    {
        $sheet->registerNamespace('s', self::XML_NS);
        $rows = [];
        foreach ($sheet->query('/s:worksheet/s:sheetData/s:row') as $row) {
            $values = ['', '', ''];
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
                if (!preg_match('/^([ABC])[1-9][0-9]*$/D', $cell->getAttribute('r'), $match)) {
                    if ($value !== '') {
                        throw new InvalidArgumentException(_('Use only columns A, B, and C for the lab data.'));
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
            if (count($rows) > self::MAX_ROWS + 1) {
                throw new InvalidArgumentException(_('Include between 3 and 50 measurement rows.'));
            }
        }
        return $rows;
    }
}
