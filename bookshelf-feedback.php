<?php

require_once __DIR__ . '/includes/bookshelffeedback.php';

header('Cache-Control: no-store');
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$body = file_get_contents('php://input', false, null, 0, 257);
$request = bookshelfFeedbackRequest(
    $body === false ? '' : $body,
    $_SERVER['HTTP_X_BOOKSHELF_SIGNATURE'] ?? '',
    getenv('IMATHAS_BOOKSHELF_FEEDBACK_SECRET') ?: '',
    time()
);
if ($request === null) {
    http_response_code(401);
    exit;
}

try {
    require_once __DIR__ . '/init_without_validate.php';
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if ($request['v'] === 1) {
        echo json_encode(['v' => 1, 'practice' => bookshelfPracticeFeedback($DBH, $request['subjectHash'])], JSON_THROW_ON_ERROR);
    } else {
        require_once __DIR__ . '/includes/bookshelfclassprofiles.php';
        $DBH->beginTransaction();
        [$status, $result] = bookshelfClassResponse($DBH, $request);
        $DBH->commit();
        http_response_code($status);
        echo json_encode($result, JSON_THROW_ON_ERROR);
    }
} catch (Throwable $error) {
    error_log('Could not load bookSHelf practice feedback');
    http_response_code(503);
}
