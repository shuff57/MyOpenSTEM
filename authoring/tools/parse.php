<?php
// Question files: "KEY: value" header lines, then "=== CONTROL", "=== QTEXT", "=== BOOK" blocks.
// Format: ../stages/03-write/references/format.md
if (PHP_SAPI !== 'cli') {
    exit;
}

function seedBook(string $work): array {
    $book = json_decode((string)file_get_contents("$work/book.json"), true);
    foreach (['slug', 'book', 'chapter', 'attribution'] as $k) {
        if (empty($book[$k])) {
            throw new RuntimeException("book.json needs $k");
        }
    }
    return $book;
}

function seedChapterLabel(array $book): string {
    $number = $book['chapter'];
    return preg_match('/^[A-Z]$/D', (string)$number) ? "Appendix $number" : "Chapter $number";
}

function seedLibraryLabel(string $name): string {
    return preg_match('/^(?:\d+|[A-Z])\.\d+$/D', $name) ? "Section $name" : $name;
}

function seedManifest(string $work): array {
    $out = [];
    foreach (file("$work/manifest.tsv", FILE_IGNORE_NEW_LINES) as $line) {
        [$id, $section, $title] = explode("\t", $line);
        $out[$id] = ['section' => $section, 'title' => $title];
    }
    return $out;
}

function seedParse(string $file, array $manifest): array {
    $id = basename($file, '.q');
    $parts = preg_split('/^=== (CONTROL|QTEXT|BOOK)[ \t]*$/m', str_replace("\r", '', file_get_contents($file)), -1, PREG_SPLIT_DELIM_CAPTURE);
    $q = [];
    foreach (preg_split('/\n/', trim(array_shift($parts))) as $line) {
        if (!preg_match('/^([A-Z]+):\s*(.*)$/', $line, $m)) {
            throw new RuntimeException("bad header line: $line");
        }
        $q[$m[1]] = trim($m[2]);
    }
    for ($i = 0; $i < count($parts); $i += 2) {
        $q[$parts[$i]] = trim($parts[$i + 1]);
    }
    foreach (['ID', 'TITLE', 'TYPE', 'CONTROL', 'QTEXT', 'BOOK'] as $k) {
        if (($q[$k] ?? '') === '') {
            throw new RuntimeException("missing $k");
        }
    }
    if ($q['ID'] !== $id || !isset($manifest[$id])) {
        throw new RuntimeException('ID must equal the file name and be listed in manifest.tsv');
    }
    if (!in_array($q['TYPE'], ['number', 'calculated', 'choices', 'multans', 'matching', 'string', 'essay', 'multipart'], true)) {
        throw new RuntimeException("unsupported TYPE {$q['TYPE']}");
    }
    $n = preg_match_all('/^\s*\$v\s*=\s*rand\(\s*0\s*,\s*(\d+)\s*\)/m', $q['CONTROL'], $m);
    if ($n !== 1) {
        throw new RuntimeException('CONTROL needs exactly one line: $v = rand(0,N)');
    }
    $q['versions'] = (int)$m[1][0] + 1;
    if ($q['versions'] < 4 && empty($q['FIXED'])) {
        throw new RuntimeException('at least 4 versions, or a FIXED: header giving the reason');
    }
    if (preg_match('/loadlibrary\s*\(\s*["\'](?!stats\b)/', $q['CONTROL'])) {
        throw new RuntimeException('only the stats library may be loaded');
    }
    // The engine ignores an array here and pairs item 1 with answer 1, and scoring still looks consistent.
    preg_match_all('/^\s*\$matchlist(?:\[\d+\])?\s*=\s*(.+)$/m', $q['CONTROL'], $ml);
    foreach ($ml[1] as $value) {
        $value = trim($value);
        if (preg_match('/^\$(\w+)\[\$v\]$/', $value, $var)) {
            preg_match('/^\s*\$' . $var[1] . '\s*=\s*array\(\s*(.)/m', $q['CONTROL'], $first);
            $ok = ($first[1] ?? '') === '"';
        } else {
            $ok = str_starts_with($value, '"');
        }
        if (!$ok) {
            throw new RuntimeException('$matchlist must be a string such as "2,0,1" (or $x[$v] from an array of such strings)');
        }
    }
    if (str_contains($q['CONTROL'], '$showanswer')) {
        throw new RuntimeException('do not set $showanswer');
    }
    $q['anstypes'] = [];
    // A part per row of a plot: the count changes with the version, so the checker asks the app what it drew.
    $q['dynamic'] = $q['TYPE'] === 'multipart' && preg_match('/^\s*\$anstypes\[\$\w+\]\s*=/m', $q['CONTROL']) === 1;
    if ($q['TYPE'] === 'multipart' && !$q['dynamic']) {
        if (!preg_match('/^\s*\$anstypes\s*=\s*(?:array\()?([^)\n]*)\)?\s*$/m', $q['CONTROL'], $m)) {
            throw new RuntimeException('multipart needs $anstypes = array("...") on one line, literal types');
        }
        preg_match_all('/[a-z]+/', $m[1], $t);
        $q['anstypes'] = $t[0];
    }
    return $q;
}

// Stable across rebuilds, so a later import or seed updates the same question in place.
function seedUid(array $book, string $key): string {
    return '91' . sprintf('%010u', crc32($book['slug'] . '/' . $key));
}

// Every written question in book order. Items without a file are left out.
function seedQuestions(string $work): array {
    $manifest = seedManifest($work);
    $book = seedBook($work);
    $out = [];
    foreach ($manifest as $id => $row) {
        if (!is_file("$work/q/$id.q")) {
            continue;
        }
        $q = seedParse("$work/q/$id.q", $manifest);
        $q['section'] = $row['section'];
        $out[$id] = $q;
    }
    if (count(array_unique(array_map(fn($id) => seedUid($book, $id), array_keys($out)))) !== count($out)) {
        throw new RuntimeException('duplicate unique ids');
    }
    return $out;
}
