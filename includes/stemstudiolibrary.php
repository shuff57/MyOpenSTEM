<?php

require_once __DIR__ . '/stemstudio.php';
require_once __DIR__ . '/stemstudioauthor.php';
require_once __DIR__ . '/questionlicenses.php';

function stemStudioLibraryEntries(PDO $db, array $draft, bool $canGradeAxes, ?int $license = null): array {
    if ($license !== null && !isset(questionLicenseChoices()[$license])) {
        throw new InvalidArgumentException(_('Choose a supported question license.'));
    }
    $location = $draft['library'] ?? [];
    $book = stemStudioText($location['book'] ?? '', 160);
    $chapter = stemStudioText($location['chapter'] ?? '', 160);
    if ($book === '' || $chapter === '') {
        throw new InvalidArgumentException(_('Enter a book and chapter for this library.'));
    }
    $defaultSection = stemStudioText($location['section'] ?? '', 160);
    $attribution = Sanitize::stripHtmlTags(stemStudioText($draft['sourceLabel'] ?? '', 254));
    foreach (stemStudioCheckDraft($db, $draft, $canGradeAxes) as $check) {
        if (isset($check['error'])) {
            throw new InvalidArgumentException($check['error']);
        }
    }
    stemStudioRequireTeacherApproval(stemStudioDraftItems($draft));
    $entries = [];
    foreach (stemStudioDraftItems($draft) as $item) {
        $section = stemStudioText($item['librarySection'] ?? '', 160);
        if ($section === '') {
            $section = $defaultSection;
        }
        if ($section === '') {
            throw new InvalidArgumentException(_('Enter a default section or choose a library section for every question.'));
        }
        $question = stemStudioCompileQuestion($item, $canGradeAxes);
        $rubrics = stemStudioDraftRubricOverrides($item);
        $needsHomework = $item['type'] === 'trig' &&
            ((string)($item['gradebounds'] ?? '') === '1' || (string)($item['gradeaxes'] ?? '') === '1');
        $fingerprint = hash('sha256', json_encode([$question, $rubrics, $attribution], JSON_THROW_ON_ERROR));
        $entries[] = compact('book', 'chapter', 'section', 'question', 'rubrics', 'attribution', 'needsHomework', 'fingerprint', 'license');
    }
    return $entries;
}

function stemStudioLibraryFolder(PDO $db, int $owner, int $group, int $parent, string $name, bool $shared): int {
    // The caller locks the owner row before looking up or creating any folders.
    $rights = $shared ? 4 : 0;
    $find = $db->prepare('SELECT id FROM imas_libraries WHERE ownerid=? AND parent=? AND name=? AND userights=? AND deleted=0 ORDER BY id LIMIT 1');
    $find->execute([$owner, $parent, $name, $rights]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    [$fraction, $seconds] = explode(' ', microtime());
    $insert = $db->prepare('INSERT INTO imas_libraries (uniqueid,adddate,lastmoddate,name,ownerid,userights,sortorder,parent,groupid,federationlevel)
        VALUES (?,?,?,?,?,?,1,?,?,0)');
    $insert->execute([$seconds . substr($fraction, 2, 6), $seconds, $seconds, $name, $owner, $rights, $parent, $group]);
    return (int)$db->lastInsertId();
}

function stemStudioSaveLibrary(PDO $db, int $owner, array $entries, bool $shared = false): array {
    $db->beginTransaction();
    try {
        $findOwner = $db->prepare('SELECT groupid FROM imas_users WHERE id=? AND rights>=20 FOR UPDATE');
        $findOwner->execute([$owner]);
        $group = $findOwner->fetchColumn();
        if ($group === false) {
            throw new InvalidArgumentException(_('A teacher must own this library.'));
        }
        $root = stemStudioLibraryFolder($db, $owner, (int)$group, 0, $shared ? 'bookSHelf Question Libraries' : _('My Book Libraries'), $shared);
        $find = $db->prepare('SELECT q.questionsetid, iq.deleted, iq.license, EXISTS(SELECT 1 FROM imas_library_items i
            WHERE i.libid=q.libraryid AND i.qsetid=q.questionsetid AND i.deleted=0) AS listed
            FROM imas_stem_library_questions q LEFT JOIN imas_questionset iq ON iq.id=q.questionsetid
            WHERE q.libraryid=? AND q.fingerprint=?');
        $insert = $db->prepare('INSERT INTO imas_stem_library_questions
            (libraryid,fingerprint,questionsetid,points,needs_homework,rubrics) VALUES (?,?,?,?,?,?)');
        $added = 0;
        $existing = 0;
        $sections = [];
        foreach ($entries as $entry) {
            $book = stemStudioLibraryFolder($db, $owner, (int)$group, $root, $entry['book'], $shared);
            $chapter = stemStudioLibraryFolder($db, $owner, (int)$group, $book, $entry['chapter'], $shared);
            $section = stemStudioLibraryFolder($db, $owner, (int)$group, $chapter, $entry['section'], $shared);
            $sections[$section] = $entry['section'];
            $find->execute([$section, $entry['fingerprint']]);
            $saved = $find->fetch(PDO::FETCH_ASSOC);
            if ($saved) {
                if ($saved['deleted'] === null || (int)$saved['deleted'] !== 0 || !$saved['listed']) {
                    throw new InvalidArgumentException(_('A matching question was removed. Restore it in Library Management before saving this batch.'));
                }
                if (isset($entry['license']) && (int)$saved['license'] !== $entry['license']) {
                    throw new InvalidArgumentException(_('A matching question has a different license. Review its license in Library Management before saving this batch.'));
                }
                $existing++;
                continue;
            }
            $qsetid = insertQuickAssessmentQuestion($db, $owner, $entry['question'], $section, $shared, $entry['attribution'], $entry['license'] ?? null);
            $insert->execute([$section, $entry['fingerprint'], $qsetid, $entry['question']['points'], (int)$entry['needsHomework'],
                json_encode($entry['rubrics'], JSON_THROW_ON_ERROR)]);
            $added++;
        }
        $db->commit();
        return ['added' => $added, 'existing' => $existing, 'sections' => $sections];
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function stemStudioLibraryQuestionDefaults(PDO $db, array $questionIds, int $userid, bool $canGradeAxes): array {
    $placeholders = implode(',', array_fill(0, count($questionIds), '?'));
    $query = $db->prepare("SELECT b.questionsetid, b.points, b.needs_homework, b.rubrics, q.ownerid, q.userights, q.deleted
        FROM imas_stem_library_questions b JOIN imas_questionset q ON q.id=b.questionsetid
        WHERE b.questionsetid IN ($placeholders)");
    $query->execute(array_values($questionIds));
    $defaults = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['deleted'] || ((int)$row['ownerid'] !== $userid && (int)$row['userights'] === 0)) {
            throw new InvalidArgumentException(_('A library question is no longer available to you.'));
        }
        if ($row['needs_homework'] && !$canGradeAxes) {
            throw new InvalidArgumentException(_('Use a homework-style assessment for library questions that grade trig graph axes.'));
        }
        $defaults[(int)$row['questionsetid']] = ['points' => (int)$row['points'],
            'rubrics' => json_decode($row['rubrics'], true, 32, JSON_THROW_ON_ERROR)];
    }
    return $defaults;
}
