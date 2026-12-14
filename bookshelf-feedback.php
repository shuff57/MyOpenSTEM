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
$subject = bookshelfFeedbackSubject(
    $body === false ? '' : $body,
    $_SERVER['HTTP_X_BOOKSHELF_SIGNATURE'] ?? '',
    getenv('IMATHAS_BOOKSHELF_FEEDBACK_SECRET') ?: '',
    time()
);
if ($subject === null) {
    http_response_code(401);
    exit;
}

try {
    require_once __DIR__ . '/init_without_validate.php';
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo json_encode(['v' => 1, 'practice' => bookshelfPracticeFeedback($DBH, $subject)], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('Could not load bookSHelf practice feedback');
    http_response_code(503);
}
