<?php

require_once __DIR__ . '/stemstudiopdfchapters.php';

const STEM_STUDIO_PDF_MAX_BYTES = 20 * 1024 * 1024;
const STEM_STUDIO_PDF_MAX_RANGE = 8;
const STEM_STUDIO_PDF_MAX_REFERENCE_CHARACTERS = 40000;

function stemStudioPdfAvailable(): bool {
    return function_exists('proc_open') && is_executable('/usr/bin/timeout') &&
        is_executable('/usr/bin/pdfinfo') && is_executable('/usr/bin/pdftotext');
}

function stemStudioPdfProcess(array $command, int $maxBytes): string {
    if (!stemStudioPdfAvailable()) {
        throw new RuntimeException(_('The site administrator needs to enable PDF course references.'));
    }
    $process = proc_open(array_merge(['/usr/bin/timeout', '--kill-after=2s', '10s'], $command),
        [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, null, ['LC_ALL' => 'C']);
    if (!is_resource($process)) {
        throw new RuntimeException(_('The PDF could not be processed.'));
    }
    $output = stream_get_contents($pipes[1], $maxBytes + 1);
    fclose($pipes[1]);
    $status = proc_close($process);
    if (is_string($output) && strlen($output) > $maxBytes) {
        throw new InvalidArgumentException(_('The PDF contains too much data to read at once. Try a smaller file or page range.'));
    }
    if ($status !== 0 || $output === false) {
        throw new InvalidArgumentException(_('The PDF could not be read. Choose an unencrypted PDF.'));
    }
    return $output;
}

function stemStudioPdfPageCount(string $path): int {
    $info = stemStudioPdfProcess(['/usr/bin/pdfinfo', $path], 32768);
    if (preg_match('/^Encrypted:\h+yes\b/m', $info)) {
        throw new InvalidArgumentException(_('Choose an unencrypted PDF.'));
    }
    if (!preg_match('/^Pages:\h+([1-9][0-9]*)\h*$/m', $info, $matches)) {
        throw new InvalidArgumentException(_('The PDF has no readable pages.'));
    }
    return (int) $matches[1];
}

// Preview one page for a teacher-selected crop. Do not publish the full page
// to the question image directory or depend on a selectable text layer.
function stemStudioCropPreview(string $path, int $page): array {
    $count = stemStudioPdfPageCount($path);
    if ($page < 1 || $page > $count) {
        throw new InvalidArgumentException(sprintf(_('Choose a page from 1 to %d.'), $count));
    }
    $png = stemStudioPdfProcess(['/usr/bin/pdftoppm', '-f', (string)$page, '-l', (string)$page,
        '-scale-to', '2000', '-png', '-singlefile', $path], 13000000);
    if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
        throw new InvalidArgumentException(_('Could not render this page. Try a screenshot instead.'));
    }
    return ['pages'=>$count, 'png'=>base64_encode($png)];
}

function stemStudioPdfReadText(string $path, int $first, int $last, int $maxBytes): string {
    return stemStudioPdfProcess(['/usr/bin/pdftotext', '-f', (string)$first, '-l', (string)$last,
        '-enc', 'UTF-8', '-eol', 'unix', '-layout', $path, '-'], $maxBytes);
}

// Poppler emits a form feed even for a page containing only an image.
function stemStudioPortraitScan(string $output,array|false $dimensions): bool {
    return $dimensions && $dimensions[0]>0 && $dimensions[1]>$dimensions[0] &&
        strspn($output," \t\r\n\f")===strlen($output);
}

function stemStudioPdfTextPages(string $output, int $first, int $last): array {
    $pages = [];
    foreach (array_slice(explode("\f", $output), 0, $last - $first + 1) as $index => $page) {
        $text = trim(preg_replace('/[ \t]+/', ' ', $page));
        if ($text !== '') {
            $pages[] = ['number' => $first + $index, 'text' => $text];
        }
    }
    if (!$pages) {
        throw new InvalidArgumentException(_('These pages have no selectable text. Choose different pages or a text-based PDF.'));
    }
    return $pages;
}

function stemStudioPdfSelectedPages(string $path, int $first, int $last): array {
    $pages = stemStudioPdfTextPages(stemStudioPdfReadText($path, $first, $last, 192000), $first, $last);
    if (array_sum(array_map('mb_strlen', array_column($pages, 'text'))) > STEM_STUDIO_PDF_MAX_REFERENCE_CHARACTERS) {
        throw new InvalidArgumentException(_('These pages contain too much text. Choose a smaller page range.'));
    }
    return $pages;
}

function stemStudioCoursePdfs(PDO $db, int $cid): array {
    $stmt = $db->prepare('SELECT id, title, pages, chapters FROM imas_stem_course_pdfs WHERE courseid=? ORDER BY id');
    $stmt->execute([$cid]);
    $pdfs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($pdfs as &$pdf) {
        $pdf['chapters'] = $pdf['chapters'] === null ? null : json_decode($pdf['chapters'], true, 16, JSON_THROW_ON_ERROR);
    }
    unset($pdf);
    return $pdfs;
}

function stemStudioSaveCoursePdf(PDO $db, int $cid, string $title, array $file): void {
    $path = $file['tmp_name'] ?? '';
    $size = ($file['error'] ?? null) === UPLOAD_ERR_OK && is_string($path) && is_uploaded_file($path) ? filesize($path) : false;
    if (!$size || $size > STEM_STUDIO_PDF_MAX_BYTES) {
        throw new InvalidArgumentException(_('Choose a PDF of up to 20 MB.'));
    }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf') {
        throw new InvalidArgumentException(_('Choose a PDF file.'));
    }
    $pages = stemStudioPdfPageCount($path);
    $chapters = json_encode(stemStudioDetectPdfChapters($path, $pages), JSON_THROW_ON_ERROR);
    $digest = hash_file('sha256', $path, true);
    if ($digest === false) {
        throw new RuntimeException(_('The uploaded PDF could not be opened.'));
    }
    $content = fopen($path, 'rb');
    if ($content === false) {
        throw new RuntimeException(_('The uploaded PDF could not be opened.'));
    }
    try {
        $stmt = $db->prepare('INSERT INTO imas_stem_course_pdfs (courseid, title, pages, digest, content, chapters)
            VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE chapters=COALESCE(chapters, ?)');
        $stmt->bindValue(1, $cid, PDO::PARAM_INT);
        $stmt->bindValue(2, $title);
        $stmt->bindValue(3, $pages, PDO::PARAM_INT);
        $stmt->bindValue(4, $digest, PDO::PARAM_LOB);
        $stmt->bindValue(5, $content, PDO::PARAM_LOB);
        $stmt->bindValue(6, $chapters);
        $stmt->bindValue(7, $chapters);
        $stmt->execute();
    } finally {
        fclose($content);
    }
}

function stemStudioRemoveCoursePdf(PDO $db, int $cid, int $id): void {
    $stmt = $db->prepare('DELETE FROM imas_stem_course_pdfs WHERE courseid=? AND id=?');
    $stmt->execute([$cid, $id]);
}

function stemStudioStoredCoursePdf(PDO $db, int $cid, int $id): array {
    $stmt = $db->prepare('SELECT title, pages, content, chapters FROM imas_stem_course_pdfs WHERE courseid=? AND id=?');
    $stmt->execute([$cid, $id]);
    $pdf = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pdf) {
        throw new StemStudioConflict(_('This PDF is no longer saved for the class. Reload Assessment studio and select a reference.'));
    }
    return $pdf;
}

function stemStudioWithCoursePdf(string $content, callable $useFile): array {
    $path = tempnam(sys_get_temp_dir(), 'stem-pdf-');
    if ($path === false) {
        throw new RuntimeException(_('The saved PDF could not be opened.'));
    }
    try {
        if (file_put_contents($path, $content) !== strlen($content)) {
            throw new RuntimeException(_('The saved PDF could not be opened.'));
        }
        return $useFile($path);
    } finally {
        unlink($path);
    }
}

function stemStudioIndexCoursePdf(PDO $db, int $cid, int $id): array {
    $pdf = stemStudioStoredCoursePdf($db, $cid, $id);
    if ($pdf['chapters'] !== null) {
        return json_decode($pdf['chapters'], true, 16, JSON_THROW_ON_ERROR);
    }
    $chapters = stemStudioWithCoursePdf($pdf['content'], fn($path) => stemStudioDetectPdfChapters($path, (int)$pdf['pages']));
    $stmt = $db->prepare('UPDATE imas_stem_course_pdfs SET chapters=? WHERE courseid=? AND id=? AND chapters IS NULL');
    $stmt->execute([json_encode($chapters, JSON_THROW_ON_ERROR), $cid, $id]);
    return $chapters;
}

function stemStudioCoursePdfReference(PDO $db, int $cid, int $id, int $first, int $last): array {
    if ($first < 1 || $last < $first || $last - $first >= STEM_STUDIO_PDF_MAX_RANGE) {
        throw new InvalidArgumentException(sprintf(_('Choose a range of up to %d PDF pages.'), STEM_STUDIO_PDF_MAX_RANGE));
    }
    $pdf = stemStudioStoredCoursePdf($db, $cid, $id);
    if ($last > (int)$pdf['pages']) {
        throw new InvalidArgumentException(_('The selected range extends past the end of this PDF.'));
    }
    $pages = stemStudioWithCoursePdf($pdf['content'], fn($path) => stemStudioPdfSelectedPages($path, $first, $last));
    return ['mode' => 'pdf-reference', 'book' => $pdf['title'], 'firstPage' => $first, 'lastPage' => $last, 'pages' => $pages];
}

function stemStudioPdfChapterPages(string $path, int $first, int $last): array {
    $pages = stemStudioPdfTextPages(stemStudioPdfReadText($path, $first, $last, 4000000), $first, $last);
    $lengths = array_map('mb_strlen', array_column($pages, 'text'));
    $excerpts = array_sum($lengths) > STEM_STUDIO_PDF_MAX_REFERENCE_CHARACTERS;
    if ($excerpts) {
        $limit = intdiv(STEM_STUDIO_PDF_MAX_REFERENCE_CHARACTERS, count($pages));
        foreach ($pages as &$page) {
            $page['text'] = mb_substr($page['text'], 0, $limit);
        }
        unset($page);
    }
    return ['pages' => $pages, 'excerpts' => $excerpts];
}

function stemStudioCoursePdfChapterReference(PDO $db, int $cid, int $id, int $chapterStart): array {
    $pdf = stemStudioStoredCoursePdf($db, $cid, $id);
    $chapters = $pdf['chapters'] === null ? [] : json_decode($pdf['chapters'], true, 16, JSON_THROW_ON_ERROR);
    $chapter = array_column($chapters, null, 'firstPage')[$chapterStart] ?? null;
    if (!$chapter) {
        throw new InvalidArgumentException(_('Choose a detected chapter from this PDF.'));
    }
    $first = $chapter['firstPage'];
    $last = $chapter['lastPage'];
    $content = stemStudioWithCoursePdf($pdf['content'], fn($path) => stemStudioPdfChapterPages($path, $first, $last));
    return ['mode' => 'pdf-reference', 'book' => $pdf['title'], 'chapterTitle' => $chapter['title'],
        'firstPage' => $first, 'lastPage' => $last] + $content;
}
