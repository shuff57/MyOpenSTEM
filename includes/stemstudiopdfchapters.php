<?php

function stemStudioPdfChapterHeading(string $line): ?array {
    if (preg_match('/(?:\.{2,}|…+|\h{3,})\h*(?:[0-9]+|[ivxlcdm]+)$/iu', $line)) {
        return null;
    }
    if (!preg_match('/\A(chapter|unit|module)\h+([0-9]+|[ivxlcdm]+)(?=\z|[\h:.\-–—])(?:\h*[:.\-–—]\h*|\h+)?(.*)\z/iu', $line, $parts)) {
        return null;
    }
    return ['kind' => strtolower($parts[1]), 'key' => strtolower($parts[1] . ' ' . $parts[2]), 'subtitle' => trim($parts[3])];
}

function stemStudioPdfEndMatter(string $title): bool {
    return preg_match('/\A(?:appendix|appendices|glossary|bibliography|index)(?:\z|[\s:.\-–—])/iu', $title) === 1
        || preg_match('/\A[A-Z][\h:.\-–—]+(?i:exercise solutions|answer keys?|data sets within the text|distribution tables)(?:\z|[\s:.\-–—])/u',
            $title) === 1;
}

function stemStudioPdfChapterRanges(array $starts, array $endMatter, int $pageCount): array {
    ksort($starts, SORT_NUMERIC);
    $pages = array_keys($starts);
    $chapters = [];
    foreach ($pages as $index => $first) {
        $after = $pages[$index + 1] ?? $pageCount + 1;
        foreach ($endMatter as $end) {
            if ($end > $first && $end < $after) {
                $after = $end;
            }
        }
        $chapters[] = ['title' => $starts[$first], 'firstPage' => $first, 'lastPage' => $after - 1];
    }
    return $chapters;
}

function stemStudioPdfOutlineChapters(string $xml, int $pageCount): array {
    $doc = new DOMDocument();
    if ($xml === '' || !$doc->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        return [];
    }
    $xpath = new DOMXPath($doc);
    $explicit = [];
    $seen = [];
    $byDepth = [];
    $endMatter = [];
    foreach ($xpath->query('/pdf2xml/outline//item') as $item) {
        $page = (int)$item->getAttribute('page');
        $title = mb_substr(trim(preg_replace('/\s+/u', ' ', $item->textContent) ?? ''), 0, 160);
        if ($page < 1 || $page > $pageCount || $title === '') {
            continue;
        }
        if (stemStudioPdfEndMatter($title)) {
            $endMatter[] = $page;
        } elseif ($heading = stemStudioPdfChapterHeading($title)) {
            $kind = $heading['kind'] === 'chapter' ? 'chapter' : 'unit';
            if (!isset($seen[$heading['key']])) {
                $explicit[$kind][$page] ??= $title;
                $seen[$heading['key']] = true;
            }
        } elseif (!preg_match('/\A(?:cover|title page|copyright|dedication|(?:table of )?contents|preface|foreword|acknowledgments?|part\s|volume\s)(?:\b|\z)/iu', $title)) {
            $depth = $xpath->query('ancestor::outline', $item)->length;
            $byDepth[$depth][$page] ??= $title;
        }
    }
    ksort($byDepth, SORT_NUMERIC);
    return stemStudioPdfChapterRanges($explicit['chapter'] ?? $explicit['unit'] ?? (reset($byDepth) ?: []), $endMatter, $pageCount);
}

function stemStudioPdfTextChapters(string $text, int $pageCount): array {
    $starts = [];
    $seen = [];
    $endMatter = [];
    foreach (explode("\f", $text) as $index => $page) {
        $lines = array_slice(array_values(array_filter(array_map('trim', explode("\n", $page)), 'strlen')), 0, 12);
        if (!$lines || $index >= $pageCount || preg_grep('/\A(?:table of )?contents\z/i', $lines)) {
            continue;
        }
        if (stemStudioPdfEndMatter($lines[0])) {
            $endMatter[] = $index + 1;
        }
        foreach ($lines as $lineIndex => $line) {
            if (mb_strlen($line) > 160) {
                continue;
            }
            $heading = stemStudioPdfChapterHeading($line);
            if (!$heading || isset($seen[$heading['key']])) {
                continue;
            }
            $kind = $heading['kind'] === 'chapter' ? 'chapter' : 'unit';
            $title = $line;
            $subtitle = $lines[$lineIndex + 1] ?? '';
            if ($heading['subtitle'] === '' && $subtitle !== '' && !ctype_digit($subtitle) && !stemStudioPdfChapterHeading($subtitle)) {
                $title .= ' · ' . $subtitle;
            }
            $starts[$kind][$index + 1] ??= mb_substr($title, 0, 160);
            $seen[$heading['key']] = true;
        }
    }
    return stemStudioPdfChapterRanges($starts['chapter'] ?? $starts['unit'] ?? [], $endMatter, $pageCount);
}

function stemStudioDetectPdfChapters(string $path, int $pageCount): array {
    if (is_executable('/usr/bin/pdftohtml')) {
        try {
            $xml = stemStudioPdfProcess(['/usr/bin/pdftohtml', '-xml', '-i', '-q', '-f', '1', '-l', '1', '-stdout', $path], 512000);
            $chapters = stemStudioPdfOutlineChapters($xml, $pageCount);
            if ($chapters) {
                return $chapters;
            }
        } catch (InvalidArgumentException | RuntimeException $error) {
            // The PDF may still have chapter headings in its text.
        }
    }
    try {
        return stemStudioPdfTextChapters(stemStudioPdfReadText($path, 1, $pageCount, 4000000), $pageCount);
    } catch (InvalidArgumentException | RuntimeException $error) {
        return [];
    }
}
