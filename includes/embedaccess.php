<?php
/**
 * The embed pages show any shared question by number, answer included, and students and visitors could use
 * that to look answers up. Only teachers may open a question this way: signed in as a teacher, or through a
 * link signed with a teacher account's password. Assignments do not use these pages.
 */

// Signed in as a teacher? Only reads the session: the embed pages reuse $_SESSION for their own settings.
function embedSessionIsTeacher(PDO $db): bool
{
    if (empty($_COOKIE[session_name()]) || !session_start(['read_and_close' => true])) {
        return false;
    }
    $userid = (int)($_SESSION['userid'] ?? 0);
    $_SESSION = array();
    if ($userid < 1) {
        return false;
    }
    $stm = $db->prepare('SELECT rights FROM imas_users WHERE id=?');
    $stm->execute([$userid]);
    return (int)$stm->fetchColumn() >= 20;
}

// May this account's signed links open questions? Accounts that sign in elsewhere store an empty password,
// which anyone could sign with, so a real password hash is required.
function embedSignerIsTeacher(PDO $db, $sid): bool
{
    if (!is_string($sid) || $sid === '') {
        return false;
    }
    $stm = $db->prepare('SELECT rights,password FROM imas_users WHERE SID=?');
    $stm->execute([$sid]);
    $user = $stm->fetch(PDO::FETCH_ASSOC);
    return $user && (int)$user['rights'] >= 20 && strlen((string)$user['password']) >= 20;
}

function embedRefuse(): void
{
    http_response_code(403);
    echo _('Sign in with a teacher account to open this question.');
    exit;
}
