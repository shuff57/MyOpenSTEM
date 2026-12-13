<?php

function canReviewInstructorRequests(int $userId, int $rights, int $specialRights): bool {
    global $CFG;

    if ($rights === 100) {
        return true;
    }
    $reviewerId = (int) ($CFG['GEN']['instructor_request_reviewer_id'] ?? 0);
    if ($reviewerId > 0) {
        return $rights >= 40 && $userId === $reviewerId;
    }
    return $rights >= 20 && ($specialRights & 64) === 64;
}

function sendInstructorRequestMessage(int $recipientId, string $subject, string $message, int $senderId = 0): void {
    global $DBH;

    $statement = $DBH->prepare(
        'INSERT INTO imas_msgs (courseid,title,message,msgto,msgfrom,senddate,deleted) VALUES (0,?,?,?,?,?,?)'
    );
    if (!$statement->execute([$subject, $message, $recipientId, $senderId, time(), $senderId === 0 ? 1 : 0])) {
        throw new RuntimeException('Unable to send instructor request message');
    }
}

function emailInstructorRequestReviewer(int $requestId): void {
    global $CFG;

    $url = $CFG['GEN']['instructor_request_mail_url'] ?? '';
    $token = $CFG['GEN']['instructor_request_mail_token'] ?? '';
    if ($url === '' || $token === '') {
        return;
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['requestId' => $requestId]),
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
    ]);
    curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($status !== 202) {
        error_log('MyOpenSTEM educator request notification failed (HTTP ' . $status . ')');
    }
}
