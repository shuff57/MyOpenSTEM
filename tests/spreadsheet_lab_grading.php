<?php

require_once __DIR__ . '/../assess2/questions/scorepart/SpreadsheetLabGrader.php';

use IMathAS\assess2\questions\scorepart\SpreadsheetLabGrader;

function checkScore(string $content, string $format, float $expected, string $method = 'densityspreadsheet'): void
{
    if (abs(SpreadsheetLabGrader::grade($content, $format, $method) - $expected) > 1e-8) {
        throw new RuntimeException('A spreadsheet earned the wrong calculation score.');
    }
}

function rejectSheet(string $content, string $format, string $method = 'densityspreadsheet'): void
{
    try {
        SpreadsheetLabGrader::grade($content, $format, $method);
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
rejectSheet(str_repeat('z', SpreadsheetLabGrader::MAX_FILE_BYTES + 1), 'csv');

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

$growth = "start_cm,end_cm,change_cm\n6.7,9.4,2.7\n5.3,4.2,-1.1\n0,0,0\n";
checkScore($growth, 'csv', 1, 'plantgrowthspreadsheet');
checkScore(str_replace('-1.1', '1.1', $growth), 'csv', 2 / 3, 'plantgrowthspreadsheet');
rejectSheet(str_replace('5.3,4.2', '5.3,-4.2', $growth), 'csv', 'plantgrowthspreadsheet');

$propagation = "started,successful,success_pct\n14,9,64.2857\n10,0,0\n8,8,100\n";
checkScore($propagation, 'csv', 1, 'propagationspreadsheet');
checkScore(str_replace('64.2857', '0.642857', $propagation), 'csv', 2 / 3, 'propagationspreadsheet');
rejectSheet(str_replace('10,0,0', '0,0,0', $propagation), 'csv', 'propagationspreadsheet');
rejectSheet(str_replace('8,8,100', '8,9,100', $propagation), 'csv', 'propagationspreadsheet');
rejectSheet(str_replace('8,8,100', '8,7.5,100', $propagation), 'csv', 'propagationspreadsheet');

$descriptive = "observation,mean,median,sample_sd\n3,7.5,7.5,3.6968\n7\n8,,,\n12\n";
checkScore($descriptive, 'csv', 1, 'descriptivespreadsheet');
checkScore(str_replace('3.6968', '3.2016', $descriptive), 'csv', 2 / 3, 'descriptivespreadsheet');
checkScore("observation,mean,median,sample_sd\n4,4,4,0\n4\n4\n", 'csv', 1, 'descriptivespreadsheet');
checkScore("observation,mean,median,sample_sd\n-7,-4,-4,3\n-4\n-1\n", 'csv', 1, 'descriptivespreadsheet');
rejectSheet(str_replace("\n7\n", "\n7,7.5\n", $descriptive), 'csv', 'descriptivespreadsheet');
rejectSheet(str_replace("\n12\n", "\nnot numeric\n", $descriptive), 'csv', 'descriptivespreadsheet');
rejectSheet($descriptive . str_repeat("8\n", 197), 'csv', 'descriptivespreadsheet');

$regression = "x,y,slope,intercept\n-2,7,-2.5,2\n0,2\n3,-5.5\n";
checkScore($regression, 'csv', 1, 'regressionspreadsheet');
checkScore(str_replace('-2.5,2', '-2.5,', $regression), 'csv', .5, 'regressionspreadsheet');
checkScore("x,y,slope,intercept\n-1,4,0,4\n0,4\n1,4\n", 'csv', 1, 'regressionspreadsheet');
rejectSheet("x,y,slope,intercept\n2,3,0,3\n2,3\n2,3\n", 'csv', 'regressionspreadsheet');
rejectSheet("x,y,slope,intercept\n0.1,1,0,2\n0.1,2\n0.1,3\n", 'csv', 'regressionspreadsheet');
rejectSheet(str_replace("3,-5.5", "3", $regression), 'csv', 'regressionspreadsheet');

$regressionRows = '<row r="1"><c r="A1" t="inlineStr"><is><t>x</t></is></c><c r="B1" t="inlineStr"><is><t>y</t></is></c>'
    . '<c r="C1" t="inlineStr"><is><t>slope</t></is></c><c r="D1" t="inlineStr"><is><t>intercept</t></is></c></row>'
    . '<row r="2"><c r="A2"><v>-2</v></c><c r="B2"><v>7</v></c>'
    . '<c r="C2"><f>SLOPE(B2:B4,A2:A4)</f><v>-2.5</v></c><c r="D2"><v>2</v></c></row>'
    . '<row r="3"><c r="A3"><v>0</v></c><c r="B3"><v>2</v></c></row>'
    . '<row r="4"><c r="A4"><v>3</v></c><c r="B4"><v>-5.5</v></c></row>';
checkScore(workbook($regressionRows), 'xlsx', 1, 'regressionspreadsheet');
checkScore(workbook(str_replace('<v>-2.5</v>', '', $regressionRows)), 'xlsx', .5, 'regressionspreadsheet');
rejectSheet(workbook(str_replace('r="D2"', 'r="E2"', $regressionRows)), 'xlsx', 'regressionspreadsheet');

$rate = "start_x,end_x,start_y,end_y,rate\n0,4,30,20,-2.5\n2,8,15,33,3\n";
checkScore($rate, 'csv', 1, 'ratespreadsheet');
checkScore(str_replace('33,3', '33,', $rate), 'csv', .5, 'ratespreadsheet');
rejectSheet(str_replace('2,8,15', '2,2,15', $rate), 'csv', 'ratespreadsheet');

$pv = "pressure_kpa,volume_ml,pv_kpa_ml\n20,22,440\n40,15,600\n50,17,850\n";
checkScore($pv, 'csv', 1, 'pressurevolumespreadsheet');
rejectSheet(str_replace('40,15', '40,0', $pv), 'csv', 'pressurevolumespreadsheet');

$area = "width,height,rectangle_area\n0.75,2.5,1.875\n0.5,6,3\n1,0,0\n";
checkScore($area, 'csv', 1, 'rectanglespreadsheet');
rejectSheet(str_replace('1,0,0', '1,-1,-1', $area), 'csv', 'rectanglespreadsheet');

$ledger = "change,balance\n25.50,25.50\n-12.60,12.90\n-15.01,-2.11\n";
checkScore($ledger, 'csv', 1, 'ledgerspreadsheet');
checkScore(str_replace('-12.60,12.90', '-12.60,20', $ledger), 'csv', 2 / 3, 'ledgerspreadsheet');
rejectSheet(str_replace('-15.01', '-15.001', $ledger), 'csv', 'ledgerspreadsheet');

$ratios = "current_assets,current_liabilities,sales,net_income,current_ratio,net_margin_pct\n"
    . "24,12,50,-5,2,-10\n16,5,240,7,3.2,2.9167\n";
checkScore($ratios, 'csv', 1, 'financialratiosspreadsheet');
checkScore(str_replace('3.2,2.9167', '3.2,', $ratios), 'csv', .75, 'financialratiosspreadsheet');
rejectSheet(str_replace('24,12', '24,0', $ratios), 'csv', 'financialratiosspreadsheet');

$chiSquare = "observed,expected,contribution\n0,4.5,4.5\n9,6.5,0.9615\n";
checkScore($chiSquare, 'csv', 1, 'chisquarecontributionspreadsheet');
rejectSheet(str_replace('9,6.5', '9,0', $chiSquare), 'csv', 'chisquarecontributionspreadsheet');
rejectSheet(str_replace('9,6.5', '9.1,6.5', $chiSquare), 'csv', 'chisquarecontributionspreadsheet');

echo "Spreadsheet graders passed CSV, XLSX, calculation, partial-credit and format checks.\n";
