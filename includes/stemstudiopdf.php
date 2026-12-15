<?php

const STEM_STUDIO_PDF_MAX_BYTES = 20 * 1024 * 1024;
const STEM_STUDIO_PDF_MAX_RANGE = 8;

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

function stemStudioPdfSelectedPages(string $path, int $first, int $last): array {
    $output = stemStudioPdfProcess(['/usr/bin/pdftotext', '-f', (string)$first, '-l', (string)$last,
        '-enc', 'UTF-8', '-eol', 'unix', '-layout', $path, '-'], 192000);
    $pages = [];
    $characters = 0;
    foreach (array_slice(explode("\f", $output), 0, $last - $first + 1) as $index => $page) {
        $text = trim(preg_replace('/[ \t]+/', ' ', $page));
        if ($text !== '') {
            $pages[] = ['number' => $first + $index, 'text' => $text];
            $characters += mb_strlen($text);
        }
    }
    if (!$pages) {
        throw new InvalidArgumentException(_('These pages have no selectable text. Choose different pages or a text-based PDF.'));
    }
    if ($characters > 40000) {
        throw new InvalidArgumentException(_('These pages contain too much text. Choose a smaller page range.'));
    }
    return $pages;
}

function stemStudioCoursePdfs(PDO $db, int $cid): array {
    $stmt = $db->prepare('SELECT id, title, pages FROM imas_stem_course_pdfs WHERE courseid=? ORDER BY id');
    $stmt->execute([$cid]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
    $digest = hash_file('sha256', $path, true);
    if ($digest === false) {
        throw new RuntimeException(_('The uploaded PDF could not be opened.'));
    }
    $content = fopen($path, 'rb');
    if ($content === false) {
        throw new RuntimeException(_('The uploaded PDF could not be opened.'));
    }
    try {
        $stmt = $db->prepare('INSERT INTO imas_stem_course_pdfs (courseid, title, pages, digest, content)
            VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id=id');
        $stmt->bindValue(1, $cid, PDO::PARAM_INT);
        $stmt->bindValue(2, $title);
        $stmt->bindValue(3, $pages, PDO::PARAM_INT);
        $stmt->bindValue(4, $digest, PDO::PARAM_LOB);
        $stmt->bindValue(5, $content, PDO::PARAM_LOB);
        $stmt->execute();
    } finally {
        fclose($content);
    }
}

function stemStudioRemoveCoursePdf(PDO $db, int $cid, int $id): void {
    $stmt = $db->prepare('DELETE FROM imas_stem_course_pdfs WHERE courseid=? AND id=?');
    $stmt->execute([$cid, $id]);
}

function stemStudioCoursePdfReference(PDO $db, int $cid, int $id, int $first, int $last): array {
    if ($first < 1 || $last < $first || $last - $first >= STEM_STUDIO_PDF_MAX_RANGE) {
        throw new InvalidArgumentException(sprintf(_('Choose a range of up to %d PDF pages.'), STEM_STUDIO_PDF_MAX_RANGE));
    }
    $stmt = $db->prepare('SELECT title, pages, content FROM imas_stem_course_pdfs WHERE courseid=? AND id=?');
    $stmt->execute([$cid, $id]);
    $pdf = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pdf) {
        throw new StemStudioConflict(_('This PDF is no longer saved for the course. Reload Assessment studio and select a reference.'));
    }
    if ($last > (int)$pdf['pages']) {
        throw new InvalidArgumentException(_('The selected range extends past the end of this PDF.'));
    }
    $path = tempnam(sys_get_temp_dir(), 'stem-pdf-');
    if ($path === false) {
        throw new RuntimeException(_('The saved PDF could not be opened.'));
    }
    try {
        if (file_put_contents($path, $pdf['content']) !== strlen($pdf['content'])) {
            throw new RuntimeException(_('The saved PDF could not be opened.'));
        }
        $pages = stemStudioPdfSelectedPages($path, $first, $last);
    } finally {
        unlink($path);
    }
    return ['mode' => 'pdf-reference', 'book' => $pdf['title'], 'firstPage' => $first, 'lastPage' => $last, 'pages' => $pages];
}
