<?php

// Run from a configured install: php util/seedstemlibrary.php <owner-course-id>
if (PHP_SAPI !== 'cli') {
    exit;
}

$courseId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($argc !== 2 || $courseId === false) {
    fwrite(STDERR, "Usage: php util/seedstemlibrary.php <owner-course-id>\n");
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

    $filename = __DIR__ . '/stem-library-seeds/integrated-math-1-linear-functions.json';
    $manifest = json_decode(file_get_contents($filename), true, 64, JSON_THROW_ON_ERROR);
    if (($manifest['format'] ?? null) !== 'myopenstem/book-library-seed' ||
            ($manifest['version'] ?? null) !== 1 || empty($manifest['drafts'])) {
        throw new InvalidArgumentException('The seed manifest is invalid.');
    }
    $entries = [];
    foreach ($manifest['drafts'] as $draft) {
        $entries = array_merge($entries, stemStudioLibraryEntries($DBH, stemStudioNormalizeDraft($draft), true));
    }
    $result = stemStudioSaveLibrary($DBH, (int)$owner, $entries, true);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
