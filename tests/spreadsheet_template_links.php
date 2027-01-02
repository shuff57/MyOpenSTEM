<?php

require_once __DIR__ . '/../includes/sanitize.php';

use IMathAS\assess2\questions\SpreadsheetLabTemplates;

function expectLinkCount(string $method, string $root, string $prompt, int $expected): void
{
    $links = SpreadsheetLabTemplates::downloadLinks($method, $root, $prompt);
    if (substr_count($links, '<a ') !== $expected) {
        throw new RuntimeException('Unexpected generated links for ' . $prompt);
    }
}

// Use a disposable web root so the test also covers installations with missing starter files.
$webRoot = sys_get_temp_dir() . '/spreadsheet-links-' . bin2hex(random_bytes(8));
$questions = $webRoot . '/assess2/questions';
$downloads = $webRoot . '/filestore/lab-templates/v1';
$classFile = $questions . '/SpreadsheetLabTemplates.php';
$xlsx = $downloads . '/linear-regression.xlsx';
$csv = $downloads . '/linear-regression.csv';
mkdir($questions, 0700, true);
mkdir($downloads, 0700, true);
try {
    copy(__DIR__ . '/../assess2/questions/SpreadsheetLabTemplates.php', $classFile);
    require $classFile;
    $method = 'regressionspreadsheet';
    expectLinkCount($method, '', '', 0);
    touch($csv);
    expectLinkCount($method, '', '', 1);
    touch($xlsx);
    expectLinkCount($method, '', '', 2);
    expectLinkCount('takeanything', '', '', 0);

    $path = '/filestore/lab-templates/v1/linear-regression';
    $absolute = '<a href="https://hw.example.test' . $path . '.csv">Existing CSV</a>';
    expectLinkCount($method, '', $absolute, 1);
    $relative = "<a href='/school$path.xlsx'>Existing Excel</a>";
    expectLinkCount($method, '/school', $relative, 1);
    expectLinkCount($method, '', '<a data-href="' . $path . '.xlsx">Unlinked</a>', 2);
} finally {
    foreach ([$classFile, $xlsx, $csv] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$questions, dirname($questions), $downloads, dirname($downloads),
        dirname(dirname($downloads)), $webRoot] as $directory) {
        rmdir($directory);
    }
}

echo "Spreadsheet template link tests passed.\n";
