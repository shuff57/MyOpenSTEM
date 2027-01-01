<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

$courseId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$fromStdin = ($argv[2] ?? '') === '--stdin';
if (($argc !== 2 && !($argc === 3 && $fromStdin)) || $courseId === false) {
    fwrite(STDERR, "Usage: php util/seedstemlibrary.php <owner-course-id> [--stdin]\n");
    exit(1);
}

try {
    $json = $fromStdin ? stream_get_contents(STDIN) :
        file_get_contents(__DIR__ . '/stem-library-seeds/integrated-math-1-linear-functions.json');
    if ($json === false) {
        throw new RuntimeException('Could not read the question library package.');
    }
    $manifest = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    $drafts = $manifest['drafts'] ?? null;
    if (($manifest['format'] ?? null) !== 'myopenstem/book-library-seed' ||
            ($manifest['version'] ?? null) !== 1 || !is_array($drafts) || !array_is_list($drafts) || !$drafts) {
        throw new InvalidArgumentException('The question library package is invalid.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudiolibrary.php';
$myrights = 40;
$_SESSION['graphdisp'] = 1;
$_SESSION['mathdisp'] = 9;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1];

try {
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $course = $DBH->prepare('SELECT ownerid FROM imas_courses WHERE id=?');
    $course->execute([$courseId]);
    $owner = $course->fetchColumn();
    if ($owner === false) {
        throw new InvalidArgumentException('The owner course does not exist.');
    }

    $entries = [];
    foreach ($drafts as $draft) {
        array_push($entries, ...stemStudioLibraryEntries($DBH, stemStudioNormalizeDraft($draft), true));
    }
    $result = stemStudioSaveLibrary($DBH, (int)$owner, $entries, true);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
