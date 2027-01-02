<?php

namespace IMathAS\assess2\questions;

use Sanitize;

final class SpreadsheetLabTemplates
{
    private const FILES = [
        'densityspreadsheet' => 'density',
        'plantgrowthspreadsheet' => 'plant-height-change',
        'propagationspreadsheet' => 'propagation-success',
        'descriptivespreadsheet' => 'descriptive-statistics',
        'regressionspreadsheet' => 'linear-regression',
        'ratespreadsheet' => 'average-rate',
        'pressurevolumespreadsheet' => 'pressure-volume',
        'rectanglespreadsheet' => 'rectangle-area',
        'ledgerspreadsheet' => 'running-balance',
        'financialratiosspreadsheet' => 'financial-ratios',
        'chisquarecontributionspreadsheet' => 'chi-square-contribution',
    ];

    public static function urls(string $method, string $siteRoot): array
    {
        $file = self::FILES[$method] ?? null;
        if ($file === null) {
            return [];
        }

        $urls = [];
        foreach (['xlsx', 'csv'] as $extension) {
            $path = '/filestore/lab-templates/v1/' . $file . '.' . $extension;
            if (is_file(dirname(__DIR__, 2) . $path)) {
                $urls[$extension] = $siteRoot . $path;
            }
        }
        return $urls;
    }

    public static function downloadLinks(string $method, string $siteRoot, string $prompt): string
    {
        $links = [];
        foreach (self::urls($method, $siteRoot) as $extension => $url) {
            // Older lab prompts may already link to the starter by its absolute URL.
            $path = preg_quote($url, '~');
            $pattern = "~<a\b[^>]*\s+href\s*=\s*([\"'])(?:https?://[^/\"']+)?" . $path . '\1~i';
            if (preg_match($pattern, $prompt)) {
                continue;
            }
            $label = $extension === 'xlsx' ? _('Download Excel template') : _('Download CSV template');
            $links[] = '<a href="' . Sanitize::encodeStringForDisplay($url) . '" download>' .
                Sanitize::encodeStringForDisplay($label) . '</a>';
        }
        return $links === [] ? '' : '<p class="spreadsheet-template-downloads">' . implode(' · ', $links) . '</p>';
    }
}
