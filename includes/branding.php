<?php

function myOpenStemLogo(string $installname, string $imasroot, int $width, string $theme = '', bool $withAttribution = true): ?string
{
    if ($installname !== 'MyOpenSTEM' || in_array($theme, ['highcontrast.css', 'highcontrast_dark.css'], true)) {
        return null;
    }

    $logo = sprintf(
        '<img src="%s" alt="MyOpenSTEM" width="%d" height="%d" style="max-width:100%%;height:auto;vertical-align:middle">',
        Sanitize::encodeStringForDisplay($imasroot . '/img/branding/myopenstem-logo.svg'),
        $width,
        (int) round($width * 128 / 600)
    );

    if (!$withAttribution) {
        return $logo;
    }

    return '<span class="stem-wordmark">' . $logo . '<span class="stem-wordmark-attribution">'
        . Sanitize::encodeStringForDisplay(_('by LeftHandDev')) . '</span></span>';
}

function siteFaviconLinks(string $installname, string $imasroot, array $settings): string
{
    $brandedDefault = !isset($settings['favicon']) && $installname === 'MyOpenSTEM';
    $favicon = $settings['favicon'] ?? ($brandedDefault ? $imasroot . '/img/branding/myopenstem-favicon.ico' : '/favicon.ico');
    $links = sprintf(
        '<link rel="icon" sizes="%s" href="%s">',
        $brandedDefault ? '16x16 32x32 48x48' : '32x32',
        Sanitize::encodeStringForDisplay($favicon)
    );
    if (isset($settings['svgfavicon'])) {
        $links .= '<link rel="icon" sizes="any" type="image/svg+xml" href="'
            . Sanitize::encodeStringForDisplay($settings['svgfavicon']) . '">';
    }
    return $links;
}
