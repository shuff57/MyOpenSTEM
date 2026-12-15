<?php

require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/instructorrequests.php';
require_once __DIR__ . '/includes/teachersignup.php';

header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
$key = teacherSignupKey($CFG);
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
if ($key === null || !hash_equals('Bearer ' . $key, $headers['authorization'] ?? '')) {
    http_response_code(403);
    exit;
}

$body = file_get_contents('php://input', false, null, 0, 8193);
$data = $body !== false && strlen($body) <= 8192 ? json_decode($body, true) : null;
$subject = $data['subject'] ?? '';
$name = trim(Sanitize::stripHtmlTags(Sanitize::onlyString($data['name'] ?? '')));
$school = trim(Sanitize::stripHtmlTags(Sanitize::onlyString($data['school'] ?? '')));
$email = trim(Sanitize::onlyString($data['email'] ?? ''));
$directory = trim(Sanitize::onlyString($data['directory'] ?? ''));
if (!is_string($subject) || !preg_match('/^[A-Za-z0-9]{8,64}$/D', $subject) ||
    $name === '' || mb_strlen($name) > 101 || $school === '' || mb_strlen($school) > 200 ||
    strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    ($directory !== '' && (strlen($directory) > 500 || !filter_var($directory, FILTER_VALIDATE_URL) ||
        parse_url($directory, PHP_URL_SCHEME) !== 'https'))) {
    http_response_code(400);
    exit;
}

try {
    $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $names = preg_split('/\s+/u', $name, 2, PREG_SPLIT_NO_EMPTY);
    $uid = LeftHandDevAuth::provisionStudent($DBH, $subject,
        mb_substr($names[0], 0, 50, 'UTF-8'), mb_substr($names[1] ?? '', 0, 50, 'UTF-8'),
        $CFG['GEN']['homelayout'] ?? '|0,1,2||0,1');
    submitLinkedInstructorRequest($uid, $school, $email, $directory);
    $request = $DBH->prepare('SELECT 1 FROM imas_instr_acct_reqs WHERE userid=? AND auth_subject_hash=UNHEX(?)');
    if (!$request->execute([$uid, hash('sha256', 'myopenstem-access-request:' . $subject)]) || !$request->fetchColumn()) {
        throw new RuntimeException('Teacher request was not saved');
    }
    http_response_code(204);
} catch (Throwable $error) {
    error_log('Could not complete verified LeftHandDev teacher signup');
    http_response_code(503);
}
