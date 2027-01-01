<?php
// php roundtrip.php <work dir> <candidate.imas> [--draft]
// Read-only. On success stdout contains counts, IDs and a digest, never content.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/pack.php';

require_once __DIR__ . '/librarypackreader.php';

function checkImport(string $file, array $input): array {
    ['book' => $book, 'questions' => $questions, 'stamp' => $stamp] = $input;
    $sections = array_values(array_unique(array_column($questions, 'section')));
    $chapter = seedChapterLabel($book);
    $libraries = [$book['book'], $chapter, ...$sections];
    $names = $parents = $items = $uids = $dates = $owners = $rights = [];
    foreach ($libraries as $i => $name) {
        $lib = $i + 1;
        $names[$lib] = seedLibraryLabel($name);
        $parents[$lib] = (string)min($i, 2);
        $uids[$lib] = seedUid($book, "lib/$name");
        $dates[$lib] = (string)$stamp;
        $owners[$lib] = '1';
        $rights[$lib] = '0';
    }
    $qid = 0;
    foreach ($questions as $q) {
        $lib = 3 + array_search($q['section'], $sections, true);
        $items[$lib][] = ++$qid;
    }
    $items = array_map(fn($list) => implode(',', $list), $items);
    $parsed = parselibs($file);
    if ($parsed !== ["{$book['book']}, $chapter questions", $names, $parents, $items, $uids, $dates, $owners, $rights, 'MyOpenSTEM']) {
        throw new PackError('library, order or membership did not round-trip');
    }

    // Like importlib.php with all libraries selected, skip empty item lists.
    // Its parseqs builds each field with .= on an initially unset array key.
    set_error_handler(static function ($level, $message) {
        if ($level === E_WARNING && ($message === 'Undefined variable $qdata' || str_starts_with($message, 'Undefined array key '))) {
            return true;
        }
        throw new PackError('question importer warning');
    });
    try {
        $rows = parseqs($file, implode(',', array_filter($parsed[3])), 0);
    } finally {
        restore_error_handler();
    }
    if (array_keys($rows) !== range(1, count($questions))) {
        throw new PackError('question ids or order did not round-trip');
    }
    $qid = 0;
    foreach ($questions as $id => $q) {
        ++$qid;
        $expected = [
            'qid' => (string)$qid, 'uqid' => seedUid($book, $id), 'lastmod' => (string)$stamp,
            'description' => $q['TITLE'], 'author' => 'MyOpenSTEM', 'ownerid' => '1', 'userights' => '0',
            'control' => $q['CONTROL'], 'qcontrol' => '', 'qtype' => $q['TYPE'], 'qtext' => $q['QTEXT'],
            'answer' => '', 'solution' => $q['SOLUTION'], 'solutionopts' => (string)$q['solutionopts'],
            'extref' => $q['extref'], 'license' => (string)$book['license'], 'ancestorauthors' => '', 'otherattribution' => $book['attribution'],
        ];
        if ($rows[$qid] !== $expected || $q['solutionopts'] !== ($q['SOLUTION'] === '' ? 0 : 5)) {
            throw new PackError("$id question fields did not round-trip");
        }
    }
    // The importer ignores some extra lines and overwrites duplicate records.
    // Reject those too, including any bytes after the last question.
    $digest = hash_file('sha256', $file);
    if ($digest !== hash('sha256', packBytes($input))) {
        throw new PackError('unexpected bytes in the import pack');
    }
    return [
        'roundtrip' => true,
        'counts' => [
            'manifest' => count($input['manifest']), 'included' => count($questions),
            'missing' => count($input['missing']), 'sections' => count($sections), 'libraries' => count($libraries),
        ],
        'included_ids' => array_map('strval', array_keys($questions)),
        'missing_ids' => $input['missing'],
        'pack_sha256' => $digest,
    ];
}

if (($argc !== 3 && !($argc === 4 && $argv[3] === '--draft')) || is_link($argv[2]) || !is_file($argv[2])) {
    throw new PackError('usage: php roundtrip.php <work dir> <candidate.imas> [--draft]');
}
loadImportParser();
$report = checkImport($argv[2], packInputs(rtrim($argv[1], '/')));
$report['mode'] = $argc === 4 ? 'draft' : 'pack';
echo json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
