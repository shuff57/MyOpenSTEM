<?php

require_once __DIR__ . '/lefthanddevauth.php';

function startAccessRequest(string $role): void {
    global $imasroot;
    header('Location: ' . $imasroot . '/lefthanddev.php?request=' . $role, true, 303);
    exit;
}

function accessRequestIdentity(PDO $db, int $userId): ?string {
    $stmt = $db->prepare("SELECT SHA2(CONCAT('myopenstem-access-request:', subject), 256)
        FROM imas_lefthanddev_logins WHERE userid=?" . ($db->inTransaction() ? ' FOR UPDATE' : ''));
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();
    return $hash === false ? null : $hash;
}

function accessRequestToken(): string {
    return $_SESSION['access_request_token'] ??= bin2hex(random_bytes(32));
}

function requireAccessRequestToken(): void {
    $token = $_POST['access_token'] ?? null;
    if (!is_string($token) || !hash_equals(accessRequestToken(), $token)) {
        http_response_code(403);
        exit(_('Refresh the page and try again.'));
    }
}
