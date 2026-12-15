<?php

require_once __DIR__ . '/lefthanddevauth.php';

function teacherSignupKey(array $config): ?string {
    $key = $config['LEFTHANDDEV']['teacher_signup_key'] ?? '';
    return LeftHandDevAuth::accessRequestsEnabled($config) && preg_match('/^[a-f0-9]{64}$/D', $key) ? $key : null;
}

function validTeacherSignupReceipt(string $key, mixed $receipt): bool {
    if (!is_string($receipt) || !preg_match('/^([0-9]{10}\.[a-f0-9]{32})\.([a-f0-9]{64})$/D', $receipt, $matches)) {
        return false;
    }
    $until = (int)substr($matches[1], 0, 10);
    $now = time();
    return $until >= $now && $until <= $now + 600 &&
        hash_equals(hash_hmac('sha256', 'teacher-signup-confirmed:' . $matches[1], $key), $matches[2]);
}
