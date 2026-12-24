<?php
// Internal worker for stemstudio_practice_replay.py. Read one page on stdin.
if (PHP_SAPI !== 'cli') exit(2);

class PracticeReplayFailure extends RuntimeException {}

function replayRequire(bool $ok, string $code): void {
    if (!$ok) throw new PracticeReplayFailure($code);
}

function replayCopyTree(string $source, string $dest): void {
    mkdir($dest, 0700);
    foreach (new FilesystemIterator($source) as $file) {
        $name = $file->getFilename();
        if ($name === 'qimages' && basename($source) === 'assessment') continue;
        if ($file->isDir()) replayCopyTree($file->getPathname(), "$dest/$name");
        else copy($file->getPathname(), "$dest/$name");
    }
}

function replayWorkspace(string $root, string $dir): void {
    // Run the related PHP trees at one isolated root: their __DIR__ paths
    // address both shared includes and the writable image store.
    foreach (['includes', 'assessment', 'assess2', 'filter'] as $name) {
        replayCopyTree("$root/$name", "$dir/$name");
    }
    mkdir($dir.'/assessment/qimages', 0700);
    symlink($root.'/img', $dir.'/img');
    symlink($root.'/katex', $dir.'/katex');
    chdir($dir);
}

class PracticeReplayDB extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $query), $options);
    }
}

function replayCompiler(array $item): ?array {
    try {
        return stemStudioCompileQuestion($item, true);
    } catch (InvalidArgumentException) {
        return null;
    }
}

function replayVersionRows(array $question, bool $line): array {
    if ($line) {
        $family = stemStudioLinearFamily($question);
        return array_map(static fn($row) => stemStudioLineExample($row, $family['ymax']), $family['rows'] ?? []);
    }
    $family = stemStudioNumericFamily($question);
    return $family ? array_map(static fn($row) => explode(',', $row)[1], explode("\n", $family['variants'])) : [];
}

function replayRender(PDO $db, array $native, int $seed): array {
    $render = stemStudioRender($db, $native, $seed, true, false);
    replayRequire(empty($render['errors']) && count($render['weights']) === 1, 'native-render');
    replayRequire(!isset($render['jsparams']['ans']), 'student-answer-leak');
    $scripts = [];
    foreach ($render['jsparams']['scripts'] ?? [] as $script) {
        if ($script[0] === 'code') $scripts[] = $script[1];
    }
    preg_match('/window\.figurelineStart\.apply\(null,(\[[^\]]+\])\)/', implode("\n", $scripts), $setup);
    return [$render['html'], stemStudioPlain($render['html']), isset($setup[1]) ? json_decode($setup[1], true) : null];
}

function replayProbes(string $answer, bool $line, array $q): array {
    if (!$line) return [[$answer, 1], [(string)((int)$answer+1), 0], ['', 0]];
    [$a, $b] = explode(';', $answer);
    [$x, $y] = array_map('floatval', explode(',', $b));
    $ymax = $q['diagram']['params']['ymax'];
    [$ax, $ay] = array_map('intval', explode(',', $a));
    $xmax = $q['diagram']['params']['xmax'];
    $dx = $x-$ax;
    $dy = $y-$ay;
    $outside = (int)floor(2*$xmax/abs($dx))+1;
    $offX = $ax+$outside*$dx;
    $offY = $ay+$outside*$dy;
    $miss = $y == $ymax ? $y-1 : $y+1;
    $probes = [[$answer, 1], ["$b;$a", 1], ["$a;$a", 0], ["$a;$x,$miss", 0], ["$a;$offX,$offY", 0], ['', 0]];
    // When the grid permits two non-intercept crossings, the printed
    // directions decide whether that alternate correct line earns credit.
    foreach ([-1, 2] as $k) {
        $cx = $ax + $k*$dx;
        $cy = $ay + $k*$dy;
        if ($cx != 0 && $x != 0 && abs($cx) <= $xmax && abs($cy) <= $ymax) {
            $probes[] = ["$b;$cx,$cy", $q['lineVersions']['requireIntercept'] ? 0 : 1];
            break;
        }
    }
    return $probes;
}

function replayForms(PDO $db, array $q, array $native, bool $line): array {
    $keys = replayVersionRows($q, $line);
    $count = $q[$line ? 'lineVersions' : 'numericVersions']['count'] ?? 0;
    $selector = '$pick = rand(0,'.($count-1).')';
    replayRequire($count >= 2 && $count === count($keys) && ($native['isrand'] ?? null) === 1 &&
        substr_count($native['control'], $selector) === 1, 'version-count');

    // Identify the row corresponding to each rendered form, then run the
    // scorer with the original control and a real seed that reaches that row.
    $slots = [];
    foreach ($keys as $index => $answer) {
        $pinned = $native;
        $pinned['control'] = str_replace($selector, '$pick = '.$index, $native['control']);
        [, $display] = replayRender($db, $pinned, 7);
        replayRequire(!isset($slots[$display]), 'duplicate-display');
        $slots[$display] = $index;
    }
    $forms = [];
    for ($attempt = 0; $attempt < 256 && count($forms) < $count; $attempt++) {
        $seed = ($attempt*7919) % 9999 + 1;
        [$html, $display, $setup] = replayRender($db, $native, $seed);
        replayRequire(isset($slots[$display]), 'unlisted-seeded-version');
        $index = $slots[$display];
        if (isset($forms[$index])) continue;
        $answer = $keys[$index];
        foreach (replayProbes($answer, $line, $q) as [$input, $expected]) {
            $_POST = ['qn0' => $input];
            try {
                $result = stemStudioStandalone($db, $native, $seed, true)->scoreQuestion(0);
                $raw = $result['raw'] ?? [];
                replayRequire(empty($result['errors']) && count($raw) === 1 &&
                    is_numeric($raw[0]) && (float)$raw[0] === (float)$expected, 'native-score');
            } finally {
                $_POST = [];
            }
        }
        $forms[$index] = compact('html', 'answer', 'seed', 'setup');
    }
    replayRequire(count($forms) === $count, 'unreached-version');
    ksort($forms);
    return array_values($forms);
}

function replayQuestion(PDO $db, array $q, array $beforeSave): array {
    replayRequire($q === $beforeSave, 'reopened-question-changed');
    replayRequire(empty($q['approved']), 'unexpected-teacher-approval');
    $line = ($q['linePractice'] ?? null) === true;
    $number = ($q['numericPractice'] ?? null) === true;
    replayRequire(!($line && $number), 'conflicting-practice-modes');
    $assigned = replayCompiler($q);
    if (!$line && !$number) return ['status' => 'unsupported', 'question' => $q];

    $status = $assigned === null ? 'teacher_hold' : 'auto_ready';
    replayRequire(($assigned !== null) === stemStudioVerifiedArithmetic($q), 'assignment-readiness');
    if ($assigned !== null) {
        $check = stemStudioCheckDraft($db, ['questions'=>[$q]], true)[0];
        replayRequire(($check['scoredParts'] ?? null) === 1, 'assignable-without-automatic-credit');
    }
    // This is the native teacher-only preview path used by trial scoring.
    // Never save its copy or use it to report assignment readiness.
    $preview = $assigned ?? replayCompiler(stemStudioPrivatePreviewItem($q));
    replayRequire($preview !== null, 'practice-preview-unavailable');
    return ['status'=>$status, 'question'=>$q, 'forms'=>replayForms($db, $q, $preview, $line)];
}

$dir = sys_get_temp_dir().'/stemstudio-practice-replay-'.bin2hex(random_bytes(12));
if (!mkdir($dir, 0700)) exit(2);
try {
    replayWorkspace(dirname(__DIR__), $dir);
    require_once "$dir/includes/sanitize.php";
    require_once "$dir/includes/stemstudiotrial.php";
    require_once "$dir/includes/stemstudioconversion.php";

    $DBH = new PracticeReplayDB('sqlite:'.$dir.'/draft.sqlite');
    $DBH->exec('CREATE TABLE imas_stemstudio (assessmentid,ownerid,kind,revision INTEGER,document,modified,
        PRIMARY KEY(assessmentid,ownerid,kind))');
    $myrights = 40;
    $_SESSION = ['graphdisp'=>1, 'mathdisp'=>9, 'userprefs'=>['graphdisp'=>1, 'drawentry'=>1]];
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $imasroot = '';
    $CFG = ['GEN'=>['filesigsecret'=>random_bytes(32)]];
    ['draft'=>$draft, 'receipts'=>$receipts, 'images'=>$images] =
        json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
    foreach ($images as $id => $encoded) {
        $bytes = base64_decode($encoded, true);
        replayRequire($bytes !== false && 'studio-'.hash('sha256', $bytes) === $id &&
            (getimagesizefromstring($bytes)[2] ?? null) === IMAGETYPE_PNG, 'crop-digest');
        file_put_contents("$dir/assessment/qimages/$id.png", $bytes);
    }
    foreach ($draft['questions'] as $i => &$q) {
        // The archived worker's ephemeral secret is unavailable. Transplant
        // only the receipt already evidenced by its bound native report.
        replayRequire(empty($q['approved']), 'input-already-approved');
        if (!empty($receipts[$i])) $q['answerSeal'] = stemStudioAnswerSeal($q);
    }
    unset($q);
    $draft = stemStudioRecoverWorksheetFields($draft);
    foreach ($draft['questions'] as &$q) stemStudioOfferPractice($q);
    unset($q);

    $beforeSave = stemStudioNormalizeDraft($draft);
    stemStudioSave($DBH, 1, 1, 'draft', 0, $beforeSave);
    $saved = stemStudioLoad($DBH, 1, 1, 'draft');
    replayRequire($saved['revision'] === 1 && $saved['document'] === $beforeSave, 'reopened-draft-changed');
    // Reopen without the renderer attestations from the import session.
    unset($_SESSION['stem_student_renders']);
    $reopened = stemStudioNormalizeDraft($saved['document']);
    replayRequire($reopened === $beforeSave, 'reopened-normalization-changed');
    $results = [];
    foreach ($reopened['questions'] as $i => $q) {
        try {
            $results[] = replayQuestion($DBH, $q, $beforeSave['questions'][$i]);
        } catch (Throwable $error) {
            $results[] = ['status'=>'incorrect', 'question'=>$q,
                'issue'=>$error instanceof PracticeReplayFailure ? $error->getMessage() : 'worker-question'];
        }
    }
    foreach ($images as $id => $encoded) {
        replayRequire(hash_file('sha256', "$dir/assessment/qimages/$id.png") === substr($id, 7), 'original-crop-changed');
    }
    $response = ['results'=>$results];
} catch (Throwable $error) {
    $response = ['error'=>$error instanceof PracticeReplayFailure ? $error->getMessage() : 'worker-environment'];
} finally {
    chdir(sys_get_temp_dir());
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($dir);
}
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
