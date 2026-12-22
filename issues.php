<?php

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/issuereports.php';

if (!stemIssuesAvailable($installname, (int)$myrights)) {
    http_response_code(403);
    exit(_('Sign in to report an issue.'));
}

$userId = (int)$_SESSION['userid'];
$canReview = canReviewInstructorRequests($userId, (int)$myrights, (int)$myspecialrights);
$issuesPath = $imasroot . '/issues.php';
$kinds = stemIssueKinds();
$statuses = stemIssueStatuses();
$issueId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$statusFilter = is_string($_GET['status'] ?? null) && isset($statuses[$_GET['status']]) ? $_GET['status'] : '';
$before = filter_var($_GET['before'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$stemIssueDialog = ($_GET['report'] ?? '') !== '1';
if (!$stemIssueDialog) {
    $issueId = 0;
}
$stemIssueUseDialog = false;
$stemIssueForm = ['key' => bin2hex(random_bytes(16)), 'kind' => 'bug', 'title' => '', 'description' => ''] +
    stemIssueContext($_GET['page'] ?? '', $_GET['course'] ?? 0);
$error = '';
$submitJson = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit' &&
    ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['issue_token'] ?? null;
    if (!is_string($token) || !hash_equals(stemIssueToken(), $token)) {
        http_response_code(403);
        exit(_('Refresh the page and try again.'));
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'submit') {
        $stemIssueDialog = false;
        $issueId = 0;
        $key = $_POST['submission_key'] ?? '';
        $keyValid = is_string($key) && preg_match('/^[a-f0-9]{32}$/D', $key);
        $kind = Sanitize::onlyString($_POST['kind'] ?? '');
        $title = trim(Sanitize::onlyString($_POST['title'] ?? ''));
        $description = trim(Sanitize::onlyString($_POST['description'] ?? ''));
        $stemIssueForm = [
            'key' => $keyValid ? $key : $stemIssueForm['key'],
            'kind' => isset($kinds[$kind]) ? $kind : 'bug',
            'title' => mb_substr($title, 0, 120),
            'description' => mb_substr($description, 0, 4000),
        ] + stemIssueContext($_POST['page'] ?? '', $_POST['course'] ?? 0);
        if (!$keyValid || !isset($kinds[$kind]) || mb_strlen($title) < 3 || mb_strlen($title) > 120 ||
            mb_strlen($description) < 3 || mb_strlen($description) > 4000) {
            http_response_code(422);
            $error = _('Choose an issue type and enter a title and description.');
        } else {
            try {
                $issueId = submitStemIssue($DBH, $userId, $key, $stemIssueForm,
                    (int)($CFG['GEN']['instructor_request_reviewer_id'] ?? 0), $issuesPath);
                if ($submitJson) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['url' => $issuesPath . '?id=' . $issueId, 'next_key' => bin2hex(random_bytes(16))]);
                    exit;
                }
                $_SESSION['stem_issue_notice'] = 'submitted';
                header('Location: ' . $issuesPath . '?id=' . $issueId, true, 303);
                exit;
            } catch (Throwable $exception) {
                http_response_code(500);
                error_log('Could not save a MyOpenSTEM issue report');
                $error = _('The report couldn’t be saved. Try again.');
            }
        }
    } else if ($action === 'review') {
        if (!$canReview) {
            http_response_code(403);
            exit(_('Only site reviewers can update an issue.'));
        }
        $status = Sanitize::onlyString($_POST['status'] ?? '');
        $note = trim(Sanitize::onlyString($_POST['review_note'] ?? ''));
        if ($issueId === 0 || !isset($statuses[$status]) || mb_strlen($note) > 1000) {
            http_response_code(422);
            $error = _('Choose a status and keep your note to 1,000 characters or fewer.');
        } else {
            try {
                $update = $DBH->prepare('UPDATE imas_stem_issue_reports SET status=?, review_note=?, updated_at=? WHERE id=?');
                $update->execute([$status, $note, time(), $issueId]);
                $found = $DBH->prepare('SELECT 1 FROM imas_stem_issue_reports WHERE id=?');
                $found->execute([$issueId]);
                if ($found->fetchColumn()) {
                    $_SESSION['stem_issue_notice'] = 'updated';
                    header('Location: ' . $issuesPath . '?id=' . $issueId, true, 303);
                    exit;
                }
            } catch (Throwable $exception) {
                http_response_code(500);
                error_log('Could not update a MyOpenSTEM issue report');
                $error = _('The update couldn’t be saved. Try again.');
            }
        }
    } else {
        http_response_code(400);
        exit(_('Choose an issue action.'));
    }
}
if ($submitJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $error]);
    exit;
}

$issue = null;
$reports = [];
$older = false;
$filters = $canReview ? [] : ['r.userid=?'];
$args = $canReview ? [] : [$userId];
$from = ' FROM imas_stem_issue_reports r JOIN imas_users u ON u.id=r.userid';
if ($issueId > 0) {
    $filters[] = 'r.id=?';
    $args[] = $issueId;
} else {
    if ($statusFilter !== '') {
        $filters[] = 'r.status=?';
        $args[] = $statusFilter;
    }
    if ($before > 0) {
        $filters[] = 'r.id<?';
        $args[] = $before;
    }
}
if ($filters) {
    $from .= ' WHERE ' . implode(' AND ', $filters);
}
try {
    if ($issueId > 0) {
        $stmt = $DBH->prepare('SELECT r.*, u.FirstName, u.LastName' . $from);
        $stmt->execute($args);
        $issue = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$issue) {
            http_response_code(404);
            $error = _('Issue report not found.');
        }
    } else if ($stemIssueDialog) {
        $stmt = $DBH->prepare('SELECT r.id, r.title, r.kind, r.status, r.created_at, u.FirstName, u.LastName' . $from . ' ORDER BY r.id DESC LIMIT 31');
        $stmt->execute($args);
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($reports) > 30) {
            array_pop($reports);
            $older = true;
        }
    }
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('Could not load MyOpenSTEM issue reports');
    $error = _('Issues couldn’t be loaded. Try again in a moment.');
}

$notice = $_SESSION['stem_issue_notice'] ?? '';
unset($_SESSION['stem_issue_notice']);
$pagetitle = _('Issues');
$nologo = true;
$stemBrandShell = true;
$esc = [Sanitize::class, 'encodeStringForDisplay'];
require __DIR__ . '/header.php';
?>
<div class="stem-issues-page">
    <nav class="breadcrumb" aria-label="<?= _('Breadcrumb') ?>">
        <a href="index.php"><?= _('My courses') ?></a>
        <?php if ($issueId || !$stemIssueDialog) { ?>
            <span aria-hidden="true"> › </span><a href="issues.php"><?= _('Issues') ?></a>
        <?php } ?>
    </nav>
    <header class="stem-issues-heading">
        <div>
            <h1><?= $issue ? $esc($issue['title']) : ($stemIssueDialog ? _('Issues') : _('Report an issue')) ?></h1>
            <?php if (!$issueId && $stemIssueDialog) { ?><p><?= $canReview ? _('Review feedback from MyOpenSTEM users.') : _('Track the issues you’ve reported.') ?></p><?php } ?>
        </div>
        <?php if ($stemIssueDialog) { ?><a class="stem-issue-primary" data-stem-issue-open href="issues.php?report=1"><?= _('Report an issue') ?></a><?php } ?>
    </header>
    <?php if ($notice === 'submitted') { ?><p class="stem-issue-notice" role="status"><?= _('Report sent. You can check its status here.') ?></p><?php } ?>
    <?php if ($notice === 'updated' && !$error) { ?><p class="stem-issue-notice" role="status"><?= _('Issue updated.') ?></p><?php } ?>
    <?php if ($error) { ?><p class="noticetext" role="alert"><?= $esc($error) ?></p><?php } ?>

    <?php if (!$stemIssueDialog) { ?>
        <section class="stem-issue-card" aria-label="<?= _('Issue details') ?>"><?php require __DIR__ . '/includes/issuereportform.php'; ?></section>
    <?php } else if ($issue) { ?>
        <section class="stem-issue-card" aria-label="<?= _('Issue details') ?>">
            <div class="stem-issue-meta">
                <span class="stem-issue-chip" data-kind="<?= $esc($issue['kind']) ?>"><?= $kinds[$issue['kind']] ?></span>
                <span class="stem-issue-chip" data-status="<?= $esc($issue['status']) ?>"><?= $statuses[$issue['status']] ?></span>
                <?php if ($canReview) { ?><span class="pii-full-name"><?= $esc(trim($issue['FirstName'] . ' ' . $issue['LastName'])) ?></span><?php } ?>
                <time datetime="<?= gmdate('c', (int)$issue['created_at']) ?>"><?= $esc(tzdate('M j, Y', $issue['created_at'])) ?></time>
            </div>
            <p class="stem-issue-description"><?= $esc($issue['description']) ?></p>
            <?php if ($issue['page_path'] || $issue['courseid']) { ?>
                <p class="stem-issue-note">
                    <?php if ($issue['page_path']) { ?><?= _('Page') ?> <code><?= $esc($issue['page_path']) ?></code><?php } ?>
                    <?php if ($issue['courseid']) { ?><?= $issue['page_path'] ? ' · ' : '' ?><?= _('Course ID') ?> <?= (int)$issue['courseid'] ?><?php } ?>
                </p>
            <?php } ?>
            <?php if ($canReview) { ?>
                <form class="stem-issue-form stem-issue-review" method="post" action="issues.php?id=<?= (int)$issue['id'] ?>">
                    <input type="hidden" name="action" value="review">
                    <input type="hidden" name="issue_token" value="<?= $esc(stemIssueToken()) ?>">
                    <label for="stem-issue-status"><?= _('Status') ?></label>
                    <select id="stem-issue-status" name="status">
                        <?php foreach ($statuses as $status => $label) { ?><option value="<?= $status ?>"<?= $status === $issue['status'] ? ' selected' : '' ?>><?= $label ?></option><?php } ?>
                    </select>
                    <label for="stem-issue-note"><?= _('Note to the reporter (optional)') ?></label>
                    <textarea id="stem-issue-note" name="review_note" rows="3" maxlength="1000"><?= $esc($issue['review_note']) ?></textarea>
                    <button class="stem-issue-primary" type="submit"><?= _('Save update') ?></button>
                </form>
            <?php } else if ($issue['review_note'] !== '') { ?>
                <section class="stem-issue-review"><h2><?= _('Reviewer update') ?></h2><p class="stem-issue-description"><?= $esc($issue['review_note']) ?></p></section>
            <?php } ?>
        </section>
    <?php } else if (!$issueId && !$error) { ?>
        <nav class="stem-issues-filters" aria-label="<?= _('Filter by status') ?>">
            <?php foreach (['' => _('All')] + $statuses as $status => $label) { ?>
                <a href="issues.php<?= $status !== '' ? '?status=' . $status : '' ?>"<?= $status === $statusFilter ? ' aria-current="page"' : '' ?>><?= $label ?></a>
            <?php } ?>
        </nav>
        <?php if (!$reports) { ?>
            <p><?= _('No issues to show.') ?></p>
        <?php } else { ?>
            <ul class="stem-issues-list">
                <?php foreach ($reports as $report) { ?>
                    <li class="stem-issue-card">
                        <h2><a href="issues.php?id=<?= (int)$report['id'] ?>"><?= $esc($report['title']) ?></a></h2>
                        <div class="stem-issue-meta">
                            <span class="stem-issue-chip" data-kind="<?= $esc($report['kind']) ?>"><?= $kinds[$report['kind']] ?></span>
                            <span class="stem-issue-chip" data-status="<?= $esc($report['status']) ?>"><?= $statuses[$report['status']] ?></span>
                            <?php if ($canReview) { ?><span class="pii-full-name"><?= $esc(trim($report['FirstName'] . ' ' . $report['LastName'])) ?></span><?php } ?>
                            <time datetime="<?= gmdate('c', (int)$report['created_at']) ?>"><?= $esc(tzdate('M j, Y', $report['created_at'])) ?></time>
                        </div>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>
        <?php if ($older || $before) { ?>
            <nav class="stem-issues-filters" aria-label="<?= _('More reports') ?>">
                <?php if ($before) { ?><a href="issues.php<?= $statusFilter !== '' ? '?status=' . $statusFilter : '' ?>"><?= _('Newest reports') ?></a><?php } ?>
                <?php if ($older) { ?><a href="issues.php?before=<?= (int)end($reports)['id'] ?><?= $statusFilter !== '' ? '&amp;status=' . $statusFilter : '' ?>"><?= _('Older reports') ?></a><?php } ?>
            </nav>
        <?php } ?>
    <?php } ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
