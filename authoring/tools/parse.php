<?php
// Question files: headers, CONTROL, QTEXT, optional SOLUTION and RESOURCES, then BOOK.
// Format: ../stages/03-write/references/format.md
if (PHP_SAPI !== 'cli') {
    exit;
}

// The shell wrappers check live source evidence on the host. The engine has no
// access to that evidence, so bind this invocation to exactly the mounted inputs.
// This digest detects a file swap. It is not an approval or a substitute for the gate.
function seedRequirePreflight(string $work): void {
    $path = "$work/book.json";
    $config = is_file($path) ? json_decode(file_get_contents($path), true) : [];
    $managed = str_contains((string)realpath($work) . '/', '/banks/')
        || (is_array($config) && array_key_exists('text_gate', $config));
    if (!$managed) return;
    if (!is_array($config['text_gate'] ?? null)) {
        throw new RuntimeException('HOLD: unbound book workspace');
    }
    if (!hash_equals(seedInputDigest($work), (string)getenv('STEM_PREFLIGHT_INPUT'))) {
        throw new RuntimeException('HOLD: use the wrapper to recheck the current built page and verification evidence');
    }
}

function seedInputDigest(string $work): string {
    $files = ["$work/manifest.tsv", ...glob("$work/q/*.q"), ...glob("$work/probes/*.json")];
    if (is_file("$work/book.json")) $files[] = "$work/book.json";
    if (is_file("$work/groups.tsv")) $files[] = "$work/groups.tsv";
    sort($files, SORT_STRING);
    $hash = hash_init('sha256');
    foreach ($files as $file) {
        if (is_link($file) || !is_file($file)) throw new RuntimeException('HOLD: missing or unsafe input');
        hash_update($hash, substr($file, strlen($work) + 1) . "\0" . hash_file('sha256', $file) . "\n");
    }
    return hash_final($hash);
}

function seedBook(string $work): array {
    $book = json_decode((string)file_get_contents("$work/book.json"), true);
    foreach (['slug', 'book', 'attribution'] as $k) {
        if (!is_string($book[$k] ?? null) || trim($book[$k]) === '') {
            throw new RuntimeException("book.json needs $k");
        }
    }
    // Chapter 0 is a real chapter, as is the string "0" in an edited manifest.
    if ((!is_string($book['chapter'] ?? null) && !is_int($book['chapter'] ?? null))
        || !preg_match('/^(?:[0-9]+|[A-Z])$/D', (string)$book['chapter'])) {
        throw new RuntimeException('book.json needs chapter (number or appendix letter)');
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
    $rows = file("$work/manifest.tsv", FILE_IGNORE_NEW_LINES);
    if ($rows === false) {
        throw new RuntimeException('Cannot read manifest.tsv');
    }
    foreach ($rows as $i => $line) {
        [$id, $section, $title] = explode("\t", $line, 3) + [1 => '', 2 => ''];
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $id) || trim($section) === '' || trim($title) === '') {
            throw new RuntimeException('Invalid manifest.tsv row ' . ($i + 1));
        }
        if (isset($out[$id])) {
            throw new RuntimeException("Duplicate manifest.tsv ID $id on row " . ($i + 1));
        }
        $out[$id] = ['section' => $section, 'title' => $title];
    }
    return $out;
}

// One plain label and HTTPS link per line. The app stores help as delimited
// text and the standalone preview inserts its fields into HTML attributes.
function seedResources(string $resources): string {
    $links = [];
    foreach (explode("\n", $resources) as $line) {
        if (trim($line) === '') {
            continue;
        }
        [$label, $url] = array_map('trim', explode('|', $line, 2) + [1 => '']);
        if (!preg_match('/^[\p{L}\p{N} .,:?()–—-]{1,80}$/uD', $label)
            || !str_starts_with($url, 'https://') || !filter_var($url, FILTER_VALIDATE_URL)
            || parse_url($url, PHP_URL_USER) !== null || preg_match('~[<>"\x27|\s]|!!|\x7e\x7e~', $url)) {
            throw new RuntimeException('RESOURCES needs one plain label | https://... per line');
        }
        $links[] = "$label!!$url!!0!!";
    }
    return implode('~~', $links);
}

const SEED_PART_TYPES = [
    'number', 'calculated', 'choices', 'multans', 'matching', 'string', 'essay',
    'numfunc', 'interval', 'calcinterval', 'chemeqn',
];

function seedParse(string $file, array $manifest): array {
    $id = basename($file, '.q');
    $text = str_replace("\r", '', file_get_contents($file));
    $parts = preg_split('/^=== (CONTROL|QTEXT|SOLUTION|RESOURCES|BOOK)[ \t]*$/m', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    $q = [];
    foreach (preg_split('/\n/', trim(array_shift($parts))) as $line) {
        if (!preg_match('/^([A-Z]+):\s*(.*)$/', $line, $m)) {
            throw new RuntimeException("bad header line: $line");
        }
        if (in_array($m[1], ['CONTROL', 'QTEXT', 'SOLUTION', 'RESOURCES', 'BOOK'], true)) {
            throw new RuntimeException("use a === {$m[1]} block");
        }
        if (isset($q[$m[1]])) {
            throw new RuntimeException("duplicate header {$m[1]}");
        }
        $q[$m[1]] = trim($m[2]);
    }
    for ($i = 0; $i < count($parts); $i += 2) {
        if (isset($q[$parts[$i]]) || isset($q['BOOK'])) {
            throw new RuntimeException('each block must appear once and BOOK must come last');
        }
        // A mistyped solution heading would otherwise publish the answer in the prompt.
        if ($parts[$i] !== 'BOOK' && preg_match('/^[ \t]*===/m', $parts[$i + 1])) {
            throw new RuntimeException('unknown or malformed block heading');
        }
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
    if ($q['TYPE'] !== 'multipart' && !in_array($q['TYPE'], SEED_PART_TYPES, true)) {
        throw new RuntimeException("unsupported TYPE {$q['TYPE']}");
    }
    $n = preg_match_all('~^[ \t]*\$v\s*=\s*rand\(\s*0\s*,\s*(\d+)\s*\)[ \t]*;?[ \t]*(?://.*)?$~m', $q['CONTROL'], $m);
    if ($n !== 1 || preg_match_all('/^\s*\$v\s*=(?!=)/m', $q['CONTROL']) !== 1) {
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
    if (preg_match('/(?<!\\\\)\$(?:answers?|showanswer|solution|matchlist)\b/i', $q['QTEXT'])) {
        throw new RuntimeException('QTEXT must not interpolate a key or solution');
    }
    if (preg_match('~<(?:style|link)\b~i', $q['QTEXT'])) {
        throw new RuntimeException('QTEXT cannot add a stylesheet to the student prompt');
    }
    $q['SOLUTION'] ??= '';
    if (preg_match('/\$(?:answerbox|hintloc|showanswerloc)\b/', $q['SOLUTION'])) {
        throw new RuntimeException('SOLUTION cannot contain response or hint placeholders');
    }
    if (preg_match('/<(?:input|button|select|textarea|script|form)\b/i', $q['SOLUTION'])) {
        throw new RuntimeException('SOLUTION must be read-only, without forms or scripts');
    }
    preg_match_all('/(?<!\\\\)\$([a-z_]\w*)/i', $q['SOLUTION'], $variables);
    foreach (array_unique($variables[1]) as $var) {
        if (!preg_match('/^\s*\$' . $var . '\b(?:\[[^\n]*?\])*\s*=/m', $q['CONTROL'])) {
            throw new RuntimeException("SOLUTION needs \$$var defined in CONTROL");
        }
    }
    // Current version (1), only when answers are released (4). Never offer
    // this solution as a worked example during a live attempt (2).
    $q['solutionopts'] = $q['SOLUTION'] === '' ? 0 : 5;
    $q['extref'] = seedResources($q['RESOURCES'] ?? '');
    $q['showhints'] = (str_contains($q['QTEXT'], '$hintloc') ? 1 : 0) | ($q['extref'] !== '' ? 2 : 0);
    if (($q['showhints'] & 1) && !preg_match('/^\s*\$hints\b/m', $q['CONTROL'])) {
        throw new RuntimeException('$hintloc needs $hints defined in CONTROL');
    }
    $q['anstypes'] = [];
    // A part per row of a plot: the count changes with the version, so the checker asks the app what it drew.
    $q['dynamic'] = $q['TYPE'] === 'multipart' && preg_match('/^\s*\$anstypes\[\$\w+\]\s*=/m', $q['CONTROL']) === 1;
    if ($q['TYPE'] === 'multipart' && !$q['dynamic']) {
        if (!preg_match('~^[ \t]*\$anstypes\s*=\s*(?:array\()?([^)\n;]+?)\)?[ \t]*;?[ \t]*(?://.*)?$~m', $q['CONTROL'], $m)) {
            throw new RuntimeException('multipart needs $anstypes = array("...") on one line, literal types');
        }
        preg_match_all('/[a-z]+/', $m[1], $t);
        $q['anstypes'] = $t[0];
        if (!$q['anstypes'] || array_diff($q['anstypes'], SEED_PART_TYPES)) {
            throw new RuntimeException('multipart needs supported literal part types');
        }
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
