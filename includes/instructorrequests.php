<?php

require_once __DIR__ . '/inbox.php';
require_once __DIR__ . '/accessrequests.php';

function pendingInstructorRequestCondition(): string {
    return "ir.status<10 AND (
        (ir.auth_subject_hash IS NULL AND iu.rights=12)
        OR (iu.rights=10 AND EXISTS (
            SELECT 1 FROM imas_lefthanddev_logins l WHERE l.userid=iu.id
            AND ir.auth_subject_hash=UNHEX(SHA2(CONCAT('myopenstem-access-request:', l.subject), 256))
        ))
    )";
}

function notifyInstructorRequestReviewer(int $requestId): void {
    global $DBH, $CFG;

    $reviewerId = (int) ($CFG['GEN']['instructor_request_reviewer_id'] ?? 0);
    if ($reviewerId <= 0) {
        return;
    }
    $reviewer = $DBH->prepare('SELECT rights,specialrights FROM imas_users WHERE id=?');
    $reviewer->execute([$reviewerId]);
    $rights = $reviewer->fetch(PDO::FETCH_NUM);
    if ($rights && canReviewInstructorRequests($reviewerId, (int)$rights[0], (int)$rights[1])) {
        $url = Sanitize::encodeStringForDisplay($GLOBALS['basesiteurl'] . '/admin/approvepending2.php?from=home&request=' . $requestId);
        sendInstructorRequestMessage($reviewerId, _('New educator account request'),
            '<p>' . _('An educator account request is waiting for your review.') . '</p><p><a href="' .
            $url . '">' . _('Review educator requests') . '</a></p>');
    }
}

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
    sendPersonalInboxMessage($DBH, $recipientId, $subject, $message, $senderId);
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
