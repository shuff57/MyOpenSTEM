<?php

require_once __DIR__ . '/instructorrequests.php';

function stemIssuesAvailable(string $installname, int $rights): bool {
    return $installname === 'MyOpenSTEM' && $rights >= 10 && !empty($_SESSION['userid']) && empty($_SESSION['ltiitemtype']);
}

function stemIssueKinds(): array {
    return ['bug' => _('Bug'), 'quirk' => _('Quirk'), 'improve' => _('Improvement')];
}

function stemIssueStatuses(): array {
    return ['open' => _('Open'), 'in_progress' => _('In progress'), 'resolved' => _('Resolved')];
}

function stemIssueToken(): string {
    return $_SESSION['stem_issue_token'] ??= bin2hex(random_bytes(32));
}

function stemIssueContext($path, $course): array {
    $path = is_string($path) && strlen($path) <= 200 && preg_match('~\A/(?:[\w-]+/)*[\w-]+\.php\z~', $path) ? $path : '';
    $course = filter_var($course, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]) ?: 0;
    return ['page' => $path, 'course' => $course];
}

function submitStemIssue(PDO $db, int $userId, string $key, array $report, int $reviewerId, string $issuesPath): int {
    $db->beginTransaction();
    try {
        $account = $db->prepare('SELECT id FROM imas_users WHERE id=? FOR UPDATE');
        $account->execute([$userId]);
        if (!$account->fetchColumn()) {
            throw new RuntimeException('Issue reporter account not found');
        }
        $existing = $db->prepare('SELECT id FROM imas_stem_issue_reports WHERE userid=? AND submission_key=UNHEX(?)');
        $existing->execute([$userId, $key]);
        $id = (int)$existing->fetchColumn();
        if ($id === 0) {
            $now = time();
            $insert = $db->prepare('INSERT INTO imas_stem_issue_reports
                (userid, submission_key, kind, title, description, page_path, courseid, created_at, updated_at)
                VALUES (?,UNHEX(?),?,?,?,?,?,?,?)');
            $insert->execute([$userId, $key, $report['kind'], $report['title'], $report['description'],
                $report['page'], $report['course'], $now, $now]);
            $id = (int)$db->lastInsertId();
            if ($reviewerId > 0 && $reviewerId !== $userId) {
                $reviewer = $db->prepare('SELECT rights, specialrights FROM imas_users WHERE id=?');
                $reviewer->execute([$reviewerId]);
                $access = $reviewer->fetch(PDO::FETCH_NUM);
                if ($access && canReviewInstructorRequests($reviewerId, (int)$access[0], (int)$access[1])) {
                    $link = Sanitize::encodeStringForDisplay($issuesPath . '?id=' . $id);
                    $title = Sanitize::encodeStringForDisplay($report['title']);
                    sendPersonalInboxMessage($db, $reviewerId, _('New MyOpenSTEM issue report'),
                        '<p>' . $title . '</p><p><a href="' . $link . '">' . _('Open issue report') . '</a></p>');
                }
            }
        }
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}
