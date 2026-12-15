<?php

require_once __DIR__ . '/includes/accessrequests.php';
$no_session_handler = fn() => startAccessRequest('teacher');
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/instructorrequests.php';

if (!LeftHandDevAuth::accessRequestsEnabled($CFG)) {
    header('Location: newinstructor.php', true, 303);
    exit;
}

$uid = (int)$userid;
$linked = LeftHandDevAuth::userIsLinked($DBH, $uid);
$request = $DBH->prepare('SELECT status FROM imas_instr_acct_reqs WHERE userid=?');
$request->execute([$uid]);
$status = $request->fetchColumn();
$canSubmit = $linked && (int)$myrights === 10 && $status === false;
$error = '';
$school = $email = $directory = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAccessRequestToken();
    if (!$canSubmit) {
        header('Location: requestteacher.php', true, 303);
        exit;
    }
    $school = trim(Sanitize::onlyString($_POST['school'] ?? ''));
    $email = trim(Sanitize::onlyString($_POST['work_email'] ?? ''));
    $directory = trim(Sanitize::onlyString($_POST['directory'] ?? ''));
    if ($school === '' || mb_strlen($school) > 200 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = _('Enter your school or college and a valid work email.');
    } else if ($directory !== '' && (strlen($directory) > 500 || !filter_var($directory, FILTER_VALIDATE_URL) ||
        parse_url($directory, PHP_URL_SCHEME) !== 'https')) {
        $error = _('Use an HTTPS link to your school’s staff directory.');
    } else {
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            $DBH->beginTransaction();
            $account = $DBH->prepare('SELECT rights FROM imas_users WHERE id=? FOR UPDATE');
            $account->execute([$uid]);
            $rights = (int)$account->fetchColumn();
            $request->execute([$uid]);
            $hash = accessRequestIdentity($DBH, $uid);
            $created = $rights === 10 && $request->fetchColumn() === false && $hash !== null;
            if ($created) {
                $now = time();
                $data = ['reqmade'=>$now, 'school'=>$school, 'work_email'=>$email, 'directory'=>$directory];
                $insert = $DBH->prepare('INSERT INTO imas_instr_acct_reqs (userid,status,reqdate,reqdata,auth_subject_hash)
                    VALUES (?,0,?,?,UNHEX(?))');
                $insert->execute([$uid,$now,json_encode($data, JSON_THROW_ON_ERROR),$hash]);
                notifyInstructorRequestReviewer($uid);
            }
            $DBH->commit();
        } catch (Throwable $exception) {
            if ($DBH->inTransaction()) {
                $DBH->rollBack();
            }
            $created = false;
            error_log('Could not save LeftHandDev educator request');
            $error = _('Your request could not be saved. Please try again.');
        }
        if ($error === '') {
            if ($created) {
                emailInstructorRequestReviewer($uid);
            }
            header('Location: requestteacher.php', true, 303);
            exit;
        }
    }
}

$pagetitle = _('Request teacher access');
$escape = [Sanitize::class, 'encodeStringForDisplay'];
require __DIR__ . '/header.php';
?>
<div class="breadcrumb"><a href="index.php"><?= _('My courses') ?></a></div>
<div class="pagetitle"><h1><?= $pagetitle ?></h1></div>

<?php if (!$linked) { ?>
    <p><?= _('Link your LeftHandDev sign-in to this MyOpenSTEM account to request teacher access.') ?></p>
    <p><a href="actions.php?action=logout"><?= _('Sign out to link your account') ?></a></p>
<?php } else if ($canSubmit) { ?>
    <?php if ($error !== '') { ?><p class="noticetext" role="alert"><?= $escape($error) ?></p><?php } ?>
    <form id="pageform" method="post">
        <p><?= _('Tell us where you teach. We’ll send the decision to your MyOpenSTEM Messages.') ?></p>
        <input type="hidden" name="access_token" value="<?= $escape(accessRequestToken()) ?>">
        <div class="stem-request-fields">
            <label class="stem-request-field"><?= _('School or college') ?>
                <input name="school" autocomplete="organization" maxlength="200" required value="<?= $escape($school) ?>">
            </label>
            <label class="stem-request-field"><?= _('Work email') ?>
                <input name="work_email" type="email" autocomplete="email" maxlength="254" required value="<?= $escape($email) ?>">
            </label>
            <label class="stem-request-field"><?= _('Staff directory link (optional)') ?>
                <input name="directory" type="url" autocomplete="url" maxlength="500" placeholder="https://" value="<?= $escape($directory) ?>">
            </label>
        </div>
        <p><input type="submit" value="<?= $escape(_('Submit teacher request')) ?>"></p>
    </form>
<?php } else { ?>
    <p role="status"><?php
    if ($myrights > 19 || (int)$status === 11) {
        echo _('Teacher access is active.');
    } else if ((int)$status === 10) {
        echo _('Your teacher request was declined. You can still use your student courses.');
    } else if ((int)$status === 4) {
        echo _('More information is needed. Check Messages for what to send.');
    } else if ($status !== false) {
        echo _('Your teacher request is pending review.');
    } else {
        echo _('This account can’t submit a teacher request.');
    }
    ?></p>
    <p><a class="abutton" href="<?= $myrights > 19 ? 'index.php' : 'msgs/msglist.php?cid=0' ?>"><?= $myrights > 19 ? _('Open My courses') : _('Open Messages') ?></a></p>
<?php } ?>
<?php require __DIR__ . '/footer.php'; ?>
