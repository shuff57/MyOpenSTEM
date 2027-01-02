<?php

require_once __DIR__ . '/../assess2/questions/scorepart/SpreadsheetDensityGrader.php';

use IMathAS\assess2\questions\scorepart\SpreadsheetDensityGrader;

function checkScore(string $content, string $format, float $expected): void
{
    if (abs(SpreadsheetDensityGrader::grade($content, $format) - $expected) > 1e-8) {
        throw new RuntimeException('A spreadsheet earned the wrong calculation score.');
    }
}

function rejectSheet(string $content, string $format): void
{
    try {
        SpreadsheetDensityGrader::grade($content, $format);
    } catch (InvalidArgumentException) {
        return;
    }
    throw new RuntimeException('A malformed spreadsheet should not be graded.');
}

function workbook(string $rows, string $target = 'worksheets/sheet1.xml', bool $extraSheet = false): string
{
    $x = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $r = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $p = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $temp = tempnam(sys_get_temp_dir(), 'density-test-');
    $zip = new ZipArchive();
    if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create the test workbook.');
    }
    $extra = $extraSheet ? '<sheet name="Other" sheetId="2" r:id="rId2"/>' : '';
    $zip->addFromString('xl/workbook.xml', "<workbook xmlns=\"$x\" xmlns:r=\"$r\"><sheets>"
        . '<sheet name="Measurements" sheetId="1" r:id="rId1"/>' . $extra . '</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', "<Relationships xmlns=\"$p\">"
        . "<Relationship Id=\"rId1\" Type=\"$r/worksheet\" Target=\"$target\"/></Relationships>");
    $zip->addFromString('xl/sharedStrings.xml', "<sst xmlns=\"$x\">"
        . '<si><t>mass_g</t></si><si><t>volume_ml</t></si><si><r><t>density_</t></r><r><t>g_ml</t></r></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet xmlns=\"$x\"><sheetData>$rows</sheetData></worksheet>");
    $zip->close();
    $content = file_get_contents($temp);
    unlink($temp);
    return $content;
}

$header = "mass_g,volume_ml,density_g_ml\n";
$csv = $header . "24,9,2.6667\n15,5,3\n18,12,1.5\n";
checkScore($csv, 'csv', 1);
checkScore("\xEF\xBB\xBF" . str_replace("\n", "\r\n", $csv), 'csv', 1);
checkScore(str_replace('18,12,1.5', '18,12,', $csv), 'csv', 2 / 3);
checkScore(str_replace('24,9,2.6667', '24,9,1.7', $csv), 'csv', 2 / 3);
checkScore($header . "24,9,2\n15,5,1\n18,12,2\n", 'csv', 0);
rejectSheet("mass_g,density_g_ml,volume_ml\n24,4,8\n", 'csv');
rejectSheet(str_replace('15,5,3', '15,0,3', $csv), 'csv');
rejectSheet(str_replace('15,5,3', 'mass,5,3', $csv), 'csv');
rejectSheet($header . "24,9,2.6667\n15,5,3\n", 'csv');
rejectSheet($header . str_repeat("18,12,1.5\n", 51), 'csv');
rejectSheet(str_repeat('z', SpreadsheetDensityGrader::MAX_FILE_BYTES + 1), 'csv');

$rows = '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
    . '<row r="2"><c r="A2"><v>24</v></c><c r="B2"><v>9</v></c><c r="C2"><f>A2/B2</f><v>2.66666666667</v></c></row>'
    . '<row r="3"><c r="A3"><v>15</v></c><c r="B3"><v>5</v></c><c r="C3"><v>3</v></c></row>'
    . '<row r="4"><c r="A4"><v>18</v></c><c r="B4"><v>12</v></c><c r="C4"><v>1.5</v></c></row>';
checkScore(workbook($rows), 'xlsx', 1);
checkScore(workbook($rows, '/xl/worksheets/sheet1.xml'), 'xlsx', 1);
checkScore(workbook(str_replace('<v>2.66666666667</v>', '', $rows)), 'xlsx', 2 / 3);
checkScore(workbook(str_replace('<c r="C3"><v>3</v></c>', '<c r="C3" t="b"><v>1</v></c>', $rows)), 'xlsx', 2 / 3);
rejectSheet(workbook($rows, 'worksheets/sheet1.xml', true), 'xlsx');
rejectSheet(workbook($rows, 'worksheets/unavailable.xml'), 'xlsx');
rejectSheet(workbook(str_replace('<c r="C4">', '<c r="D4">', $rows)), 'xlsx');

echo "Spreadsheet density grader passed CSV, XLSX, rounding, partial-credit and format checks.\n";
