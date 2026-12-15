<?php

require_once __DIR__ . '/stemstudiopdf.php';
require_once __DIR__ . '/stemstudiosource.php';
require_once __DIR__ . '/stemstudiolibrary.php';

function stemStudioBookDraftsLoad(PDO $db, int $cid, int $owner, string $book, bool $lock = false): ?array {
    $stmt = $db->prepare('SELECT document FROM imas_stem_course_book_drafts WHERE courseid=? AND ownerid=? AND bookkey=UNHEX(?)' .
        ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$cid, $owner, hash('sha256', $book)]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : json_decode($value, true, 64, JSON_THROW_ON_ERROR);
}

function stemStudioBookDraftsWrite(PDO $db, int $cid, int $owner, string $book, array $document): void {
    $stmt = $db->prepare('UPDATE imas_stem_course_book_drafts SET document=? WHERE courseid=? AND ownerid=? AND bookkey=UNHEX(?)');
    $stmt->execute([json_encode($document, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $cid, $owner, hash('sha256', $book)]);
}

function stemStudioBookDraftsSummary(?array $document): ?array {
    if ($document === null) {
        return null;
    }
    foreach ($document['chapters'] as &$chapter) {
        $chapter['questionCount'] = count($chapter['draft']['questions'] ?? []);
        $chapter['running'] = ($chapter['claimedUntil'] ?? 0) > time();
        unset($chapter['draft'], $chapter['claim'], $chapter['claimedUntil']);
    }
    unset($chapter);
    return $document;
}

function stemStudioBookDraftsStart(PDO $db, int $cid, int $owner, string $book, int $count): array {
    $saved = stemStudioBookDraftsLoad($db, $cid, $owner, $book);
    if ($saved !== null) {
        return $saved;
    }
    $pdfId = preg_match('/\Apdf:([1-9][0-9]*)\z/', $book, $match) ? (int)$match[1] : null;
    if ($pdfId !== null) {
        $pdfs = array_column(stemStudioCoursePdfs($db, $cid), null, 'id');
        if (!isset($pdfs[$pdfId])) {
            throw new InvalidArgumentException(_('Choose a PDF saved in this course.'));
        }
        $title = $pdfs[$pdfId]['title'];
        $chapters = $pdfs[$pdfId]['chapters'] ?? stemStudioIndexCoursePdf($db, $cid, $pdfId);
        $chapters = array_map(fn($chapter) => ['key' => (string)$chapter['firstPage'], 'title' => $chapter['title']], $chapters);
    } else {
        $books = array_column(stemStudioCourseBooks($db, $cid), null, 'url');
        if (!isset($books[$book])) {
            throw new InvalidArgumentException(_('Choose a book saved in this course.'));
        }
        $title = $books[$book]['title'];
        $chapters = array_map(fn($chapter) => ['key' => (string)$chapter['number'],
            'title' => mb_substr(sprintf(_('Chapter %s · %s'), $chapter['number'], $chapter['title']), 0, 160)], $books[$book]['chapters']);
    }
    if (!$chapters) {
        throw new InvalidArgumentException(_('This reference has no detected chapters. You can still draft questions from individual page ranges.'));
    }
    $document = ['book' => $book, 'title' => $title, 'count' => $count, 'pdfId' => $pdfId, 'chapters' => $chapters];
    $stmt = $db->prepare('INSERT INTO imas_stem_course_book_drafts (courseid, ownerid, bookkey, document)
        VALUES (?, ?, UNHEX(?), ?) ON DUPLICATE KEY UPDATE document=document');
    $stmt->execute([$cid, $owner, hash('sha256', $book), json_encode($document, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return stemStudioBookDraftsLoad($db, $cid, $owner, $book);
}

function stemStudioBookDraftsClaim(PDO $db, int $cid, int $owner, string $book, ?string $retry): array {
    $db->beginTransaction();
    try {
        $document = stemStudioBookDraftsLoad($db, $cid, $owner, $book, true);
        if ($document === null) {
            throw new InvalidArgumentException(_('Start a question bank for this book first.'));
        }
        foreach ($document['chapters'] as $chapter) {
            if (($chapter['claimedUntil'] ?? 0) > time()) {
                throw new StemStudioConflict(_('A chapter is already drafting for this book. Wait for it to finish and reload the bank.'));
            }
        }
        $index = null;
        foreach ($document['chapters'] as $i => $chapter) {
            if (!isset($chapter['draft']) && ($retry === null ? !isset($chapter['error']) : $chapter['key'] === $retry)) {
                $index = $i;
                break;
            }
        }
        $claim = null;
        if ($index !== null) {
            $claim = bin2hex(random_bytes(16));
            $document['chapters'][$index]['claim'] = $claim;
            $document['chapters'][$index]['claimedUntil'] = time() + 300;
            unset($document['chapters'][$index]['error']);
            stemStudioBookDraftsWrite($db, $cid, $owner, $book, $document);
        }
        $db->commit();
        return [$document, $index, $claim];
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function stemStudioBookDraftsFinish(PDO $db, int $cid, int $owner, string $book, int $index, string $claim, array $result): array {
    $db->beginTransaction();
    try {
        $document = stemStudioBookDraftsLoad($db, $cid, $owner, $book, true);
        if (($document['chapters'][$index]['claim'] ?? null) !== $claim) {
            throw new StemStudioConflict(_('This chapter has already been picked up by another tab. Reload the bank.'));
        }
        $chapter = &$document['chapters'][$index];
        unset($chapter['claim'], $chapter['claimedUntil']);
        $chapter = $result + $chapter;
        unset($chapter);
        stemStudioBookDraftsWrite($db, $cid, $owner, $book, $document);
        $db->commit();
        return $document;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function stemStudioBookDraftItem(array $question, array $sections, string $sourceLabel): array {
    $item = stemStudioDraftModelItem($question);
    if (($item['type'] ?? '') === 'multipart' && !empty($item['parts'])) {
        $partPoints = array_map(fn($part) => filter_var($part['points'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 9998]]), $item['parts']);
        $total = array_sum($partPoints);
        if (!in_array(false, $partPoints, true) && $total <= 9998) {
            $item['points'] = $total;
        }
    }
    if (preg_match('/^\s*(\d+\.\d+)\b(?!\s*[-–—]\s*\d)/u', $item['title'] ?? '', $match) && isset($sections[$match[1]])) {
        $item['librarySection'] = mb_substr($match[1] . ' ' . $sections[$match[1]], 0, 160);
    }
    return $item + ['sourceLabel' => $sourceLabel];
}

function stemStudioBookDraftsGenerate(PDO $db, int $cid, int $owner, string $book, ?string $retry): array {
    if (!stemStudioModelReady('draft')) {
        throw new InvalidArgumentException(_('The site administrator has not configured a drafting model.'));
    }
    [$document, $index, $claim] = stemStudioBookDraftsClaim($db, $cid, $owner, $book, $retry);
    if ($index === null) {
        return $document;
    }
    $chapter = $document['chapters'][$index];
    try {
        if ($document['pdfId'] === null && !in_array($book, array_column(stemStudioCourseBooks($db, $cid), 'url'), true)) {
            throw new InvalidArgumentException(_('This book was removed from the course. Add it back to continue drafting.'));
        }
        $source = $document['pdfId'] !== null
            ? stemStudioCoursePdfChapterReference($db, $cid, $document['pdfId'], (int)$chapter['key'])
            : stemStudioBookshelfChapter($book, $chapter['key'], sampleLargeChapter: true);
        $brief = _('Draft original practice aligned with the main concepts of this chapter. If drafting a single question, choose one representative topic. Keep multipart questions focused on one task. Avoid graph-axis grading.');
        $draft = stemStudioGenerateDraft($brief, $document['count'], source: $source);
        $draft['title'] = $chapter['title'];
        $draft['library'] = ['book' => $document['title'], 'chapter' => $chapter['title'], 'section' => _('Chapter practice')];
        if ($document['pdfId'] !== null) {
            $pageLabel = $source['firstPage'] === $source['lastPage'] ? sprintf(_('PDF page %d'), $source['firstPage'])
                : sprintf(_('PDF pages %d–%d'), $source['firstPage'], $source['lastPage']);
            $basis = $pageLabel . ($source['excerpts'] ? ' (' . _('excerpts') . ')' : '');
        } else {
            $basis = empty($source['sampled']) ? '' : _('Selected sections');
        }
        $draft['sourceLabel'] = implode(' · ', array_filter([mb_substr($document['title'], 0, 100), mb_substr($chapter['title'], 0, 100), $basis]));
        $sections = array_column($source['sections'] ?? [], 'title', 'number');
        $draft['questions'] = array_map(fn($question) => stemStudioBookDraftItem($question, $sections, $draft['sourceLabel']), $draft['questions']);
        $draft = stemStudioNormalizeDraft($draft);
        $checks = stemStudioCheckDraft($db, $draft, false, true);
        $result = ['draft' => $draft, 'checked' => !array_filter($checks, fn($check) => isset($check['error']))];
    } catch (StemStudioModelBudgetExceeded $error) {
        stemStudioBookDraftsFinish($db, $cid, $owner, $book, $index, $claim, []);
        throw $error;
    } catch (InvalidArgumentException | RuntimeException $error) {
        if ($error instanceof PDOException) {
            stemStudioBookDraftsFinish($db, $cid, $owner, $book, $index, $claim, []);
            throw $error;
        }
        $result = ['error' => mb_substr($error->getMessage(), 0, 254)];
    } catch (Throwable $error) {
        stemStudioBookDraftsFinish($db, $cid, $owner, $book, $index, $claim, []);
        throw $error;
    }
    return stemStudioBookDraftsFinish($db, $cid, $owner, $book, $index, $claim, $result);
}

function stemStudioBookDraftsReview(PDO $db, ?array $document, string $key): array {
    foreach ($document['chapters'] ?? [] as $chapter) {
        if ($chapter['key'] === $key && isset($chapter['draft'])) {
            return ['draft' => $chapter['draft'], 'checks' => stemStudioCheckDraft($db, $chapter['draft'], false, true)];
        }
    }
    throw new InvalidArgumentException(_('Choose a drafted chapter to review.'));
}

function stemStudioBookDraftsSaveLibrary(PDO $db, int $owner, ?array $document): array {
    $entries = [];
    foreach ($document['chapters'] ?? [] as $chapter) {
        if (!empty($chapter['checked'])) {
            array_push($entries, ...stemStudioLibraryEntries($db, $chapter['draft'], false));
        }
    }
    if (!$entries) {
        throw new InvalidArgumentException(_('Draft a chapter that passes the checks before saving to your book library.'));
    }
    return stemStudioSaveLibrary($db, $owner, $entries);
}
