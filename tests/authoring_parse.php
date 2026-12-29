<?php
// Run in the same disposable offline PHP image as authoring/tools/check.sh.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__ . '/../authoring/tools/parse.php';

function expectParseFailure(callable $call, string $reason): void {
    try {
        $call();
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), $reason)) {
            throw $e;
        }
        return;
    }
    throw new RuntimeException("Expected failure for $reason");
}

umask(0077);
$work = sys_get_temp_dir() . '/parse-' . bin2hex(random_bytes(10));
mkdir($work);
try {
    $book = ['slug' => 'sample', 'book' => 'Sample', 'attribution' => 'Synthetic'];
    foreach ([0, '0', 12, 'B'] as $chapter) {
        file_put_contents("$work/book.json", json_encode($book + ['chapter' => $chapter]));
        $actual = seedBook($work);
        if ($actual['chapter'] !== $chapter || seedChapterLabel($actual) !== ($chapter === 'B' ? 'Appendix B' : "Chapter $chapter")) {
            throw new RuntimeException('Chapter label changed');
        }
    }
    foreach (['', ' ', null, false, -1, [], "1\nNAME"] as $chapter) {
        file_put_contents("$work/book.json", json_encode($book + ['chapter' => $chapter]));
        expectParseFailure(fn() => seedBook($work), 'needs chapter');
    }
    $row = "0.2-p01\t0.2\tExercise\n";
    file_put_contents("$work/manifest.tsv", $row);
    $manifest = seedManifest($work);
    file_put_contents("$work/manifest.tsv", $row . $row);
    expectParseFailure(fn() => seedManifest($work), 'Duplicate manifest.tsv ID');
    foreach (["0.2-p01\t0.2", "../x\t0.2\tExercise"] as $invalid) {
        file_put_contents("$work/manifest.tsv", $invalid);
        expectParseFailure(fn() => seedManifest($work), 'Invalid manifest.tsv row');
    }
    file_put_contents("$work/0.2-p01.q", "ID: 0.2-p01\nID: 0.2-p01\n");
    expectParseFailure(fn() => seedParse("$work/0.2-p01.q", $manifest), 'duplicate header');
    echo "Authoring parser checks passed\n";
} finally {
    foreach (glob("$work/*") as $path) unlink($path);
    rmdir($work);
}
