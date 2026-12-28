<?php

require_once __DIR__ . '/includes/accessrequests.php';
$no_session_handler = fn() => startAccessRequest('student');
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/studentaccess.php';
require_once __DIR__ . '/includes/joinlink.php';

if (!LeftHandDevAuth::accessRequestsEnabled($CFG)) {
    header('Location: forms.php?action=enroll', true, 303);
    exit;
}

$uid = (int)$userid;
$eligible = (int)$myrights >= 6 && LeftHandDevAuth::userIsLinked($DBH, $uid);
// from a teacher's class link (join.php), kept while they signed in; it only fills in the form
$courseId = (int)($_SESSION['stemjoining']['cid'] ?? 0);
$joinKey = (string)($_SESSION['stemjoining']['key'] ?? '');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAccessRequestToken();
    $key = $_POST['enrollment_key'] ?? '';
    // the box for the class also takes the ID and key in one, and the whole link
    [$courseId, $key] = is_string($_POST['courseid'] ?? null) && is_string($key) ? stemJoinTyped($_POST['courseid'], $key) : [null, $key];
    $courseId = filter_var($courseId, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
    $action = $_POST['course_action'] ?? null;
    if (!$eligible || !$courseId || !in_array($action, ['join','request'], true) || !is_string($key) || strlen($key) > 255) {
        $error = _('Enter the class ID your teacher gave you.');
    } else {
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            $result = studentCourseAccess($DBH, $uid, $courseId, $action === 'join' ? $key : null);
            $_SESSION['student_access_notice'] = ['course'=>$courseId, 'result'=>$result];
            header('Location: requeststudent.php', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Could not process LeftHandDev student course request');
            $error = _('Course access could not be saved. Please try again.');
        }
    }
}

$notice = $_SESSION['student_access_notice'] ?? null;
unset($_SESSION['student_access_notice']);
$joinCourse = null;
if (isset($notice['result']) && in_array($notice['result'], ['joined','already'], true)) {
    $stmt = $DBH->prepare('SELECT c.id,c.name,c.startdate FROM imas_courses c JOIN imas_students s ON s.courseid=c.id
        WHERE c.id=? AND s.userid=? AND c.available IN (0,2)');
    $stmt->execute([$notice['course'],$uid]);
    $joinCourse = $stmt->fetch(PDO::FETCH_ASSOC);
}
if ($eligible) {
    unset($_SESSION['stemjoining']);
}
$requests = $eligible ? studentUserRequests($DBH, $uid) : [];
$pagetitle = _('Join class');
$escape = [Sanitize::class, 'encodeStringForDisplay'];
require __DIR__ . '/header.php';
?>
<div class="breadcrumb"><a href="index.php"><?= stemHomeName() ?></a></div>
<div class="pagetitle"><h1><?= $pagetitle ?></h1></div>

<?php if (!$eligible) { ?>
    <p><?= _('Link your LeftHandDev sign-in to this MyOpenSTEM account to join a class through this form.') ?></p>
    <p><a href="actions.php?action=logout"><?= _('Sign out to link your account') ?></a></p>
<?php } else { ?>
    <?php if ($joinCourse) { ?>
        <p role="status"><?= sprintf(_('You’re enrolled in %s.'), $escape($joinCourse['name'])) ?></p>
        <?php if ((int)$joinCourse['startdate'] <= time()) { ?>
            <p><a class="abutton primary" href="course/course.php?cid=<?= (int)$joinCourse['id'] ?>"><?= _('Open class') ?></a></p>
        <?php } else { ?>
            <p><?= _('You can open the class from My classes when it starts.') ?></p>
        <?php } ?>
    <?php } else if (($notice['result'] ?? null) === 'pending') { ?>
        <p role="status"><?= _('Your request is waiting for teacher approval. Check this page or Messages for a decision.') ?></p>
    <?php } else if (($notice['result'] ?? null) === 'reviewed') { ?>
        <p role="status"><?= _('A teacher has already reviewed this request. See the status below.') ?></p>
    <?php } ?>
    <?php if ($error !== '') { ?><p class="noticetext" role="alert"><?= $escape($error) ?></p><?php } ?>
    <form id="pageform" method="post">
        <p><?= _('Use the class ID and class key from your teacher. If you don’t have a key, request teacher approval.') ?></p>
        <input type="hidden" name="access_token" value="<?= $escape(accessRequestToken()) ?>">
        <div class="stem-request-fields">
            <label class="stem-request-field"><?= _('Class ID, code or link') ?>
                <input name="courseid" autocomplete="off" autocapitalize="none" spellcheck="false" required value="<?= $courseId ?: '' ?>">
            </label>
            <label class="stem-request-field"><?= _('Class key') ?>
                <input name="enrollment_key" maxlength="255" autocomplete="off" value="<?= $escape($joinKey) ?>">
            </label>
        </div>
        <p>
            <button class="primary" type="submit" name="course_action" value="join"><?= _('Join class') ?></button>
            <button type="submit" name="course_action" value="request"><?= _('Request teacher approval') ?></button>
        </p>
    </form>
    <?php if ($requests) { ?>
        <h2><?= _('Your class requests') ?></h2>
        <ul>
        <?php foreach ($requests as $request) { ?>
            <li>
                <strong><?= $escape($request['name']) ?></strong>
                <span><?= match ((int)$request['status']) {
                    1 => _('Approved'), 2 => _('Declined'), default => _('Waiting for teacher approval'),
                } ?></span>
                <?php if ($request['studentid'] !== null && (int)$request['startdate'] <= time() && in_array((int)$request['available'], [0,2], true)) { ?>
                    <a href="course/course.php?cid=<?= (int)$request['id'] ?>"><?= _('Open class') ?></a>
                <?php } ?>
            </li>
        <?php } ?>
        </ul>
    <?php } ?>
<?php } ?>
<?php require __DIR__ . '/footer.php'; ?>
