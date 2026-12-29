<?php
// Build the candidate on stdout. pack.sh keeps it private and publishes it only
// after roundtrip.php reads it through the application's import parser.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/parse.php';

// Errors from seedParse and PHP warnings can contain entire lines of a question.
// Only report diagnostics we created ourselves, never the offending value.
class PackError extends RuntimeException {}

set_error_handler(static function () {
    throw new PackError('could not read or write pack data');
});
set_exception_handler(static function (Throwable $e) {
    $reason = $e instanceof PackError ? $e->getMessage() : 'invalid pack input';
    fwrite(STDERR, "pack: $reason\n");
    exit(1);
});

const PACK_HEADERS = [
    'PACKAGE DESCRIPTION', 'INSTALLNAME', 'START LIBRARY', 'ID', 'UID', 'LASTMODDATE', 'NAME', 'PARENT',
    'START LIBRARY ITEMS', 'LIBID', 'QSETIDS', 'START QUESTION', 'QID', 'UQID', 'LASTMOD', 'DESCRIPTION',
    'AUTHOR', 'OWNERID', 'USERIGHTS', 'CONTROL', 'QCONTROL', 'QTYPE', 'QTEXT', 'ANSWER', 'SOLUTION',
    'SOLUTIONOPTS', 'EXTREF', 'LICENSE', 'ANCESTORAUTHORS', 'OTHERATTRIBUTION', 'QIMGS',
];

function packCheckField(string $value, string $field): void {
    // setupdb.php uses TEXT. admin/importlib.php right-trims each 4096-byte
    // read, which has room for 4094 bytes of data, a newline and a terminator.
    if (strlen($value) > 65535) {
        throw new PackError("$field exceeds TEXT capacity");
    }
    foreach (explode("\n", $value) as $i => $line) {
        if (strlen($line) > 4094 || rtrim($line) !== $line || in_array(trim($line), PACK_HEADERS, true)) {
            throw new PackError("$field line " . ($i + 1) . ' is too long, has trailing whitespace or is a pack header');
        }
    }
}

function packPlainText($value): bool {
    return is_string($value) && $value !== ''
        && preg_match('/^\s|\s$|[\p{Cc}\p{Cf}\p{Zl}\p{Zp}<>]/uD', $value) === 0;
}

function packBook(string $work): array {
    try {
        $book = seedBook($work);
    } catch (Throwable $e) {
        throw new PackError('book.json needs a slug, book, chapter and attribution');
    }
    // json_decode silently keeps the last occurrence of a repeated key.
    // Inspect the top-level keys in the already validated JSON, including escapes.
    $raw = file_get_contents("$work/book.json");
    if (!preg_match_all('/"(?:[^"\\\\]++|\\\\.)*+"|[{}:]/s', $raw, $tokens)) {
        throw new PackError('invalid book.json');
    }
    $depth = 0;
    $seen = [];
    foreach ($tokens[0] as $i => $token) {
        if ($token === '{') {
            $depth++;
        } elseif ($token === '}') {
            $depth--;
        } elseif ($token === ':' && $depth === 1) {
            $key = json_decode($tokens[0][$i - 1]);
            if (isset($seen[$key])) {
                throw new PackError('duplicate book.json key');
            }
            $seen[$key] = true;
        }
    }
    if (!packPlainText($book['slug']) || str_contains($book['slug'], '/') || !packPlainText($book['book'])) {
        throw new PackError('invalid book.json slug or book');
    }
    $credit = $book['attribution'];
    $plain = html_entity_decode($credit, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (!packPlainText($credit) || !packPlainText($plain) || !preg_match('/\p{L}/u', $plain)
        || preg_match('/\b(?:fill[\s_-]*in|to[\s-]?do|tbd|tba|placeholder|unresolved|to be determined)\b/iu', $plain)
        || preg_match('/^(?:n\/?a|none|unknown|missing|pending|not provided)\b/iu', $plain)
        || preg_match('/\b(?:javascript|vbscript|file)\s*:|\bdata\s*:[^\s]*,/iu', $plain)) {
        throw new PackError('book.json needs a non-placeholder plain text attribution');
    }
    packCheckField($credit, 'attribution');
    // Existing banks used license 3. Managed drafts must not infer a Creative
    // Commons grant from the source book or the presence of an attribution.
    if (!array_key_exists('license', $book)) {
        $book['license'] = isset($book['text_gate']) ? 0 : 3;
    }
    require_once dirname(__DIR__, 2) . '/includes/questionlicenses.php';
    if (!is_int($book['license']) || !isset(questionLicenseChoices()[$book['license']])) {
        throw new PackError('unknown question license ID');
    }
    return $book;
}

function packQuestion(string $file, string $id, array $manifest): array {
    $text = str_replace("\r\n", "\n", file_get_contents($file));
    if (preg_match('/[\x00-\x08\x0b-\x1f\x7f]/u', $text) !== 0) {
        throw new PackError("$id has invalid text or line endings");
    }
    try {
        $q = seedParse($file, $manifest);
    } catch (Throwable $e) {
        throw new PackError("$id failed question parsing");
    }
    // seedParse preserves source order through BOOK, then adds derived fields.
    $keys = array_keys($q);
    $fields = array_slice($keys, 0, array_search('BOOK', $keys, true) + 1);
    $blocks = array_splice($fields, array_search('CONTROL', $fields, true));
    if (array_diff($fields, ['ID', 'TITLE', 'TYPE', 'NOTES', 'FIXED', 'SOURCE'])
        || !preg_match('/^CONTROL QTEXT( SOLUTION)?( RESOURCES)? BOOK$/D', implode(' ', $blocks))) {
        throw new PackError("$id has an unknown header or out-of-order question blocks");
    }
    if (mb_strlen($q['TITLE'], 'UTF-8') > 254) {
        throw new PackError("$id has an overlong title");
    }
    foreach (['TITLE', 'CONTROL', 'QTEXT', 'SOLUTION', 'extref'] as $field) {
        packCheckField($q[$field], "$id $field");
    }
    if (preg_match('/\b(?:includecodefrom|includeqtextfrom)\s*\(/i', $q['CONTROL'] . "\n" . $q['QTEXT'])) {
        throw new PackError("$id references another question");
    }
    unset($q['BOOK'], $q['NOTES']);
    $q['section'] = $manifest[$id]['section'];
    return $q;
}

function packInputs(string $work): array {
    seedRequirePreflight($work);
    foreach (['book.json', 'manifest.tsv', 'q'] as $name) {
        $path = "$work/$name";
        if (is_link($path) || !($name === 'q' ? is_dir($path) : is_file($path))) {
            throw new PackError("missing or unsafe $name");
        }
    }
    $book = packBook($work);
    try {
        $manifest = seedManifest($work);
    } catch (Throwable $e) {
        throw new PackError('invalid or duplicate manifest row');
    }
    $uids = $sections = [];
    foreach ($manifest as $id => $row) {
        if (strlen((string)$id) > 253 || !packPlainText($row['section'])
            || preg_match('/[\p{Cc}]/u', $row['title']) !== 0 || !preg_match('/\S/u', $row['title'])) {
            throw new PackError("invalid manifest fields for $id");
        }
        $sections[$row['section']] = $row['section'];
        $uids[] = seedUid($book, $id);
    }
    $libraries = [$book['book'], seedChapterLabel($book), ...array_values($sections)];
    $labels = [];
    foreach ($libraries as $name) {
        $label = seedLibraryLabel($name);
        packCheckField($label, 'library name');
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', $label), 'UTF-8');
        if (mb_strlen($label, 'UTF-8') > 254 || isset($labels[$key])) {
            throw new PackError('overlong or colliding library name');
        }
        $labels[$key] = true;
        $uids[] = seedUid($book, "lib/$name");
    }
    if (count(array_unique($uids)) !== count($uids)) {
        throw new PackError('colliding question or library unique ids');
    }

    // Inventory the directory separately. Walking just the manifest would
    // silently omit a typo in a filename, a hidden question or an extra draft.
    foreach (scandir($work) as $name) {
        if (str_ends_with(strtolower($name), '.q')) {
            throw new PackError('misplaced question outside q/');
        }
    }
    $files = [];
    foreach (scandir("$work/q") as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = "$work/q/$name";
        if (is_link($path) || !is_file($path)) {
            throw new PackError('unsafe entry in q/');
        }
        if (str_ends_with(strtolower($name), '.q')) {
            $id = substr($name, 0, -2);
            if (!str_ends_with($name, '.q') || !isset($manifest[$id])) {
                throw new PackError('unlisted or misnamed question in q/');
            }
            $files[$id] = $path;
        }
    }
    if (!$files) {
        throw new PackError('no question files');
    }
    $questions = $missing = [];
    $stamp = 0;
    foreach (array_keys($manifest) as $id) {
        if (!isset($files[$id])) {
            $missing[] = (string)$id;
            continue;
        }
        $questions[$id] = packQuestion($files[$id], (string)$id, $manifest);
        $stamp = max($stamp, filemtime($files[$id]));
    }
    return compact('book', 'manifest', 'questions', 'missing', 'stamp');
}

function packBytes(array $input): string {
    ['book' => $book, 'questions' => $questions, 'stamp' => $stamp] = $input;
    $top = $book['book'];
    $chapter = seedChapterLabel($book);
    $o = "PACKAGE DESCRIPTION\n$top, $chapter questions\nINSTALLNAME\nMyOpenSTEM\n";
    $libs = [$top => [1, 0], $chapter => [2, 1]];
    $items = [];
    // The importer tests !empty(QSETIDS). A singleton "0" would disappear.
    $qid = 1;
    foreach ($questions as $q) {
        $libs[$q['section']] ??= [count($libs) + 1, 2];
        $items[$libs[$q['section']][0]][] = $qid++;
    }
    foreach ($libs as $name => [$id, $parent]) {
        $label = seedLibraryLabel($name);
        $o .= "\nSTART LIBRARY\nID\n$id\nUID\n" . seedUid($book, "lib/$name") . "\nLASTMODDATE\n$stamp\nOWNERID\n1\nUSERIGHTS\n0\nNAME\n$label\nPARENT\n$parent\n";
    }
    foreach ($items as $lib => $list) {
        $ids = implode(',', $list);
        if (strlen($ids) > 32766) {
            throw new PackError('section exceeds the QSETIDS line limit');
        }
        $o .= "\nSTART LIBRARY ITEMS\nLIBID\n$lib\nQSETIDS\n$ids\n";
    }
    $qid = 1;
    foreach ($questions as $id => $q) {
        $o .= "\nSTART QUESTION\nQID\n" . $qid++ . "\n\nUQID\n" . seedUid($book, $id) . "\n\nLASTMOD\n$stamp\n\nDESCRIPTION\n{$q['TITLE']}\n\nAUTHOR\nMyOpenSTEM\n\nOWNERID\n1\n\nUSERIGHTS\n0\n"
            . "\nCONTROL\n{$q['CONTROL']}\n\nQCONTROL\n\n\nQTYPE\n{$q['TYPE']}\n\nQTEXT\n{$q['QTEXT']}\n\nANSWER\n\n\nSOLUTION\n{$q['SOLUTION']}\n\nSOLUTIONOPTS\n{$q['solutionopts']}\n\nEXTREF\n{$q['extref']}\n\nLICENSE\n{$book['license']}\n\nANCESTORAUTHORS\n\n\nOTHERATTRIBUTION\n{$book['attribution']}\n";
    }
    return $o;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if ($argc !== 2) {
        throw new PackError('usage: php pack.php <work dir> > candidate.imas');
    }
    echo packBytes(packInputs(rtrim($argv[1], '/')));
}
