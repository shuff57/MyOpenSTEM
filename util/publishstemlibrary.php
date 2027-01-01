<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../authoring/tools/librarypackreader.php';

// The book authoring tools export one book, one chapter, and its section
// libraries. Packages with external question dependencies need a different importer.
function readStemLibraryPack(string $file): array {
    $input = @file($file, FILE_IGNORE_NEW_LINES);
    if ($input === false || array_filter($input, static fn($line) => strlen($line) > 4094)) {
        throw new InvalidArgumentException('Unreadable or non-portable library package.');
    }
    $questionCount = count(array_keys($input, 'START QUESTION', true));
    unset($input);

    [, $names, $parents, $items, , , , , $source] = parselibs($file);
    if ($source !== 'MyOpenSTEM' || count($names) < 3 || count($items) !== count($names) - 2 ||
            ($parents[1] ?? null) !== '0' || ($parents[2] ?? null) !== '1' ||
            count($parents) !== count($names) || isset($items[1]) || isset($items[2])) {
        throw new InvalidArgumentException('Expected a MyOpenSTEM book chapter package.');
    }
    foreach ($names as $id => $name) {
        if ($name === '' || mb_strlen($name) > 254 || preg_match('/[<>\p{Cc}]/u', $name) !== 0 ||
                ($id > 2 && (($parents[$id] ?? null) !== '2' || empty($items[$id])))) {
            throw new InvalidArgumentException('Invalid book, chapter, or section in library package.');
        }
    }
    $questionIds = implode(',', $items);
    $listed = explode(',', $questionIds);
    if (count($listed) !== $questionCount || $questionCount < 1 ||
            count(array_unique($listed)) !== $questionCount) {
        throw new InvalidArgumentException('The package must list every question exactly once.');
    }

    // The existing parser appends to an unset key when it starts a new field.
    set_error_handler(static function ($level, $message) {
        if ($level === E_WARNING && ($message === 'Undefined variable $qdata' || str_starts_with($message, 'Undefined array key '))) {
            return true;
        }
        throw new RuntimeException('Could not read the library package.');
    });
    try {
        $questions = parseqs($file, $questionIds, 2);
    } finally {
        restore_error_handler();
    }
    if (count($questions) !== $questionCount || array_diff($listed, array_keys($questions)) ||
            count(array_unique(array_column($questions, 'uqid'))) !== $questionCount) {
        throw new InvalidArgumentException('The package question IDs did not round-trip.');
    }
    return [$names, $items, $questions];
}

function publishStemLibraryPacks(PDO $db, int $courseId, array $files): array {
    $db->beginTransaction();
    try {
        $ownerQuery = $db->prepare('SELECT u.id,u.groupid FROM imas_courses c JOIN imas_users u ON u.id=c.ownerid
            WHERE c.id=? AND u.rights>=20 FOR UPDATE');
        $ownerQuery->execute([$courseId]);
        $owner = $ownerQuery->fetch(PDO::FETCH_NUM);
        if (!$owner) {
            throw new InvalidArgumentException('The library owner course must belong to a teacher.');
        }
        [$ownerId, $groupId] = array_map('intval', $owner);
        $root = stemStudioLibraryFolder($db, $ownerId, $groupId, 0, 'bookSHelf Question Libraries', true);

        $fields = ['description', 'author', 'qtype', 'control', 'qcontrol', 'qtext', 'answer', 'solution',
            'solutionopts', 'extref', 'license', 'ancestorauthors', 'otherattribution'];
        $columns = implode(',', $fields);
        $placeholders = implode(',', array_fill(0, count($fields), '?'));
        $find = $db->prepare("SELECT id,ownerid,userights,deleted,$columns FROM imas_questionset WHERE uniqueid=? FOR UPDATE");
        $add = $db->prepare("INSERT INTO imas_questionset
            (uniqueid,adddate,lastmoddate,ownerid,userights,isrand,ancestors,$columns)
            VALUES (?,?,?,?,2,?,'',$placeholders)");
        $findMember = $db->prepare('SELECT deleted FROM imas_library_items WHERE libid=? AND qsetid=?');
        $addMember = $db->prepare('INSERT INTO imas_library_items (libid,qsetid,ownerid,lastmoddate) VALUES (?,?,?,?)');
        $counts = [];
        $now = time();
        foreach ($files as $file) {
            [$names, $items, $questions] = readStemLibraryPack($file);
            $book = stemStudioLibraryFolder($db, $ownerId, $groupId, $root, $names[1], true);
            $chapter = stemStudioLibraryFolder($db, $ownerId, $groupId, $book, $names[2], true);
            $total = ['added' => 0, 'existing' => 0];
            foreach ($items as $lib => $members) {
                $section = stemStudioLibraryFolder($db, $ownerId, $groupId, $chapter, $names[$lib], true);
                foreach (explode(',', $members) as $id) {
                    $question = $questions[$id];
                    if (!preg_match('/^91[0-9]{10}$/D', $question['uqid'] ?? '') ||
                            !isset(questionLicenseChoices()[$question['license'] ?? '']) ||
                            empty($question['otherattribution']) || !empty($question['qimgs']) ||
                            preg_match('/\b(includeqtextfrom|includecodefrom)\s*\(/i',
                                ($question['qtext'] ?? '') . ($question['control'] ?? ''))) {
                        throw new InvalidArgumentException('Unsupported question or missing source credit in library package.');
                    }
                    $values = array_map(static fn($field) => (string)($question[$field] ?? ''), $fields);
                    // Reserve an ID for this content revision without touching the
                    // source question or changing the ID of a published revision.
                    $uid = '82' . $question['uqid'] . sprintf('%05d', crc32(serialize($values)) % 100000);
                    $find->execute([$uid]);
                    $saved = $find->fetch(PDO::FETCH_NUM);
                    if ($saved === false) {
                        $random = (int)(preg_match('/((shuffle|getprimes?|rand[a-zA-Z]*)\s*\(|randweights)/', $question['control'] ?? '') === 1);
                        $add->execute([$uid, $now, $now, $ownerId, $random, ...$values]);
                        $questionId = (int)$db->lastInsertId();
                        $total['added']++;
                    } else {
                        [$questionId, $savedOwner, $rights, $deleted] = $saved;
                        if ((int)$savedOwner !== $ownerId || (int)$rights !== 2 || $deleted ||
                                array_map('strval', array_slice($saved, 4)) !== $values) {
                            throw new RuntimeException('A matching published question was edited, removed, or has conflicting ownership.');
                        }
                        $total['existing']++;
                    }

                    $findMember->execute([$section, $questionId]);
                    $membership = $findMember->fetchColumn();
                    if ($membership === false) {
                        $addMember->execute([$section, $questionId, $ownerId, $now]);
                    } elseif ((int)$membership !== 0) {
                        throw new RuntimeException('Restore a removed library membership before republishing.');
                    }
                }
            }
            $counts[] = ['book' => $names[1], 'chapter' => $names[2]] + $total;
        }
        $db->commit();
        return $counts;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

$courseId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($argc < 3 || $courseId === false) {
    fwrite(STDERR, "Usage: php util/publishstemlibrary.php <owner-course-id> <reviewed.imas> [<reviewed.imas> ...]\n");
    exit(1);
}

try {
    loadImportParser();
    require_once __DIR__ . '/../includes/stemstudiolibrary.php';
    require_once __DIR__ . '/../config.php';
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $counts = publishStemLibraryPacks($DBH, $courseId, array_slice($argv, 2));
    echo json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    // SQL errors may contain question content or connection details.
    $message = $error instanceof PDOException ? 'Database error while publishing the library.' : $error->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
