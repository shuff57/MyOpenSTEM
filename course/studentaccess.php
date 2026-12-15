<?php

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../includes/studentaccess.php';

$cid = (int)$cid;
if (!LeftHandDevAuth::accessRequestsEnabled($CFG) || $cid < 1 || !isset($teacherid) || isset($instrPreviewId)) {
    http_response_code(403);
    exit(_('You need course teacher access to review these requests.'));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAccessRequestToken();
    $applicant = filter_var($_POST['applicant'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $decision = $_POST['decision'] ?? null;
    if (!$applicant || !in_array($decision, ['approve','decline'], true)) {
        http_response_code(400);
        $error = _('Choose an applicant and a decision.');
    } else {
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            reviewStudentCourseAccess($DBH, $cid, $applicant, (int)$userid, $decision === 'approve');
            $_SESSION['student_access_reviewed'] = $cid;
            header('Location: studentaccess.php?cid=' . $cid, true, 303);
            exit;
        } catch (DomainException $exception) {
            http_response_code(409);
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Could not review LeftHandDev student course request');
            http_response_code(500);
            $error = _('The decision could not be saved. Please try again.');
        }
    }
}
$reviewed = ($_SESSION['student_access_reviewed'] ?? null) === $cid;
if ($reviewed) {
    unset($_SESSION['student_access_reviewed']);
}
$stmt = $DBH->prepare("SELECT u.id,u.FirstName,u.LastName,r.requested_at
    FROM imas_student_course_requests r JOIN imas_users u ON u.id=r.userid
    JOIN imas_lefthanddev_logins l ON l.userid=r.userid
        AND r.auth_subject_hash=UNHEX(SHA2(CONCAT('myopenstem-access-request:', l.subject), 256))
    WHERE r.courseid=? AND r.status=0 ORDER BY r.requested_at,u.id");
$stmt->execute([$cid]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pagetitle = _('Student access requests');
$escape = [Sanitize::class, 'encodeStringForDisplay'];
require __DIR__ . '/../header.php';
?>
<div class="breadcrumb"><a href="course.php?cid=<?= $cid ?>"><?= $escape($coursename) ?></a>
    &gt; <a href="listusers.php?cid=<?= $cid ?>"><?= _('Roster') ?></a></div>
<div class="pagetitle"><h1><?= $pagetitle ?></h1></div>
<?php if ($reviewed) { ?><p role="status"><?= _('Decision saved.') ?></p><?php } ?>
<?php if ($error !== '') { ?><p class="noticetext" role="alert"><?= $escape($error) ?></p><?php } ?>
<?php if (!$requests) { ?>
    <p><?= _('No students are waiting for course access.') ?></p>
<?php } else { ?>
    <div class="stem-educator-queue">
        <ul class="userlist">
        <?php foreach ($requests as $request) { ?>
            <li>
                <form class="userdata" method="post">
                    <p><strong class="pii-full-name"><?= $escape(trim($request['FirstName'] . ' ' . $request['LastName'])) ?></strong>
                        · <?= $escape(tzdate('D n/j/y, g:i a', $request['requested_at'])) ?></p>
                    <input type="hidden" name="access_token" value="<?= $escape(accessRequestToken()) ?>">
                    <input type="hidden" name="applicant" value="<?= (int)$request['id'] ?>">
                    <p class="educator-review-actions">
                        <button class="primary" type="submit" name="decision" value="approve"><?= _('Approve and enroll') ?></button>
                        <button type="submit" name="decision" value="decline"><?= _('Decline request') ?></button>
                    </p>
                </form>
            </li>
        <?php } ?>
        </ul>
    </div>
<?php } ?>
<?php require __DIR__ . '/../footer.php'; ?>
