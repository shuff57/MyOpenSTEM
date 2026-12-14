<?php

const STEM_STUDIO_SOURCE_MAX_BYTES = 1500000;

function stemStudioBookSlug(string $url): string {
    if (!preg_match('~\Ahttps://oerbookshelf\.app/shelf/([a-z0-9]+(?:-[a-z0-9]+)*)/?(?:#[a-z0-9-]+)?\z~', $url, $match)) {
        throw new InvalidArgumentException(_('Enter a public bookSHelf contents link from oerbookshelf.app/shelf/.'));
    }
    return $match[1];
}

function stemStudioBookshelfPage(string $path): string {
    $body = '';
    $request = curl_init('https://oerbookshelf.app' . $path);
    curl_setopt_array($request, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_WRITEFUNCTION => static function ($request, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 1500000) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (curl_exec($request) !== true || curl_getinfo($request, CURLINFO_HTTP_CODE) !== 200) {
        throw new RuntimeException(_('A bookSHelf page could not be read. Check that the book and its sections are publicly available.'));
    }
    return $body;
}

function stemStudioBookshelfSections(string $html, string $slug, string $chapter): array {
    if (!preg_match('/^const UNITS = (\[.*\]);\h*$/m', $html, $match)) {
        throw new InvalidArgumentException(_('This contents page has no supported bookSHelf chapter list.'));
    }
    $units = json_decode($match[1], true, 24);
    if (!is_array($units)) {
        throw new InvalidArgumentException(_('This contents page has no supported bookSHelf chapter list.'));
    }
    foreach ($units as $unit) {
        if (($unit[0] ?? null) !== $chapter || !is_array($unit[2] ?? null)) {
            continue;
        }
        $sections = [];
        foreach ($unit[2] as $section) {
            $read = $section['read'] ?? '';
            if (!is_string($read) || !preg_match('~\A\.\./\.\./(' . preg_quote($slug, '~') .
                    '/chapter-[a-z0-9-]+/[0-9]+\.[0-9]+_[a-z0-9_-]+\.html)\z~', $read, $path)) {
                continue;
            }
            // The contents catalog lists .html files; the public site serves the extensionless path.
            $sections[] = ['path' => '/' . substr($path[1], 0, -5), 'title' => stemStudioText($section['title'] ?? '', 160, true),
                'number' => stemStudioText($section['num'] ?? '', 20, true)];
        }
        if (!$sections || count($sections) > 12) {
            throw new InvalidArgumentException(_('Choose a chapter with one to twelve readable sections.'));
        }
        return ['title' => stemStudioText($unit[1] ?? '', 160, true), 'sections' => $sections];
    }
    throw new InvalidArgumentException(_('That chapter number was not found in the book.'));
}

function stemStudioBookshelfSectionText(string $html): string {
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $main = $doc->getElementById('main-content');
    if (!$main) {
        throw new InvalidArgumentException(_('A section is missing its lesson text.'));
    }
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('.//script | .//style | .//nav | .//aside | .//button | .//template', $main) as $node) {
        $node->parentNode->removeChild($node);
    }
    $headings = [];
    foreach ($xpath->query('.//h2 | .//h3', $main) as $heading) {
        $headings[] = trim($heading->textContent);
    }
    $text = preg_replace('/\s+/u', ' ', $main->textContent);
    return mb_substr(implode("\n", $headings), 0, 1500) . "\n" . mb_substr(trim($text ?? ''), 0, 5200);
}

function stemStudioBookshelfChapter(string $url, string $chapter): array {
    $slug = stemStudioBookSlug($url);
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,2})\z/', $chapter)) {
        throw new InvalidArgumentException(_('Enter a chapter number.'));
    }
    $html = stemStudioBookshelfPage('/shelf/' . $slug . '/');
    $unit = stemStudioBookshelfSections($html, $slug, $chapter);
    preg_match('~<title>([^<]+)</title>~i', $html, $title);
    $book = stemStudioText(html_entity_decode($title[1] ?? $slug, ENT_QUOTES, 'UTF-8'), 160, true);
    foreach ($unit['sections'] as &$section) {
        $section['text'] = stemStudioBookshelfSectionText(stemStudioBookshelfPage($section['path']));
    }
    unset($section);
    return ['mode' => 'chapter', 'book' => $book, 'chapter' => $chapter, 'title' => $unit['title'], 'sections' => $unit['sections']];
}

function stemStudioWorksheetAttachment($data): array {
    if (!is_string($data) || $data === '' || strlen($data) > 4 * intdiv(STEM_STUDIO_SOURCE_MAX_BYTES + 2, 3)) {
        throw new InvalidArgumentException(_('Choose a worksheet PDF or image of up to 1.5 MB.'));
    }
    $bytes = base64_decode($data, true);
    if ($bytes === false || strlen($bytes) > STEM_STUDIO_SOURCE_MAX_BYTES) {
        throw new InvalidArgumentException(_('Choose a worksheet PDF or image of up to 1.5 MB.'));
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new InvalidArgumentException(_('Choose a PDF, JPEG, PNG, or WebP worksheet.'));
    }
    return ['type' => $mime === 'application/pdf' ? 'document' : 'image', 'source' => [
        'type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes),
    ]];
}
