<?php

require_once '../init.php';
require_once '../assess2/AssessHelpers.php';
require_once '../assess2/AssessStandalone.php';
require_once '../includes/updateptsposs.php';

if (!isset($teacherid)) {
    http_response_code(403);
    exit(_('You need to log in as a teacher to access this page.'));
}

$cid = (int) Sanitize::courseId($_GET['cid'] ?? 0);
$aid = (int) Sanitize::onlyInt($_GET['aid'] ?? 0);
$qid = (int) Sanitize::onlyInt($_GET['id'] ?? 0);
$back = "addquestions2.php?cid=$cid&aid=$aid";
$action = "editpartpoints.php?cid=$cid&aid=$aid&id=$qid";
$saving = $_SERVER['REQUEST_METHOD'] === 'POST';
$error = '';
$points = [];
$editable = false;
$groupTotalLocked = false;

try {
    if ($saving) {
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $DBH->beginTransaction();
    }
    $stm = $DBH->prepare('SELECT qs.*, q.points, q.partpoints, q.fixedseeds, a.defpoints, a.itemorder
        FROM imas_questions q
        JOIN imas_assessments a ON q.assessmentid = a.id
        JOIN imas_questionset qs ON qs.id = q.questionsetid
        WHERE q.id = ? AND a.id = ? AND a.courseid = ? AND a.ver > 1 AND q.withdrawn = 0
        AND qs.qtype = \'multipart\'' . ($saving ? ' FOR UPDATE' : ''));
    $stm->execute([$qid, $aid, $cid]);
    $row = $stm->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        http_response_code(404);
        throw new InvalidArgumentException(_('This multipart question is unavailable.'));
    }

    $found = false;
    foreach (explode(',', $row['itemorder']) as $item) {
        $members = explode('~', $item);
        $group = strpos($members[0], '|') !== false ? explode('|', array_shift($members)) : null;
        if (in_array((string) $qid, $members, true)) {
            $found = true;
            $groupTotalLocked = count($members) > 1 && ($group === null || (int) $group[0] < count($members));
            break;
        }
    }
    if (!$found) {
        http_response_code(404);
        throw new InvalidArgumentException(_('This multipart question is unavailable.'));
    }

    $qsid = (int) $row['id'];
    $questionData = $row;
    $questionData['a11yalttype'] = 0;
    $preview = new AssessStandalone($DBH);
    $preview->setQuestionData($qsid, $questionData);
    $preview->setState(['qsid' => [$qsid], 'seeds' => [(int) $row['fixedseeds'] ?: 12345]]);
    $preview->displayQuestion(0);
    $question = $preview->getQuestion();
    $weights = $question->getAnswerPartWeights();
    if (!empty($question->getJsParams()['submitall']) || !canOverrideQuestionPartWeights($weights)) {
        throw new InvalidArgumentException(_('Point editing is available for multipart questions with independently scored parts worth points.'));
    }

    $weights = resolveQuestionPartWeights($weights, decodeQuestionPartPoints($row['partpoints']));
    $currentTotal = (int) ($row['points'] == 9999 ? $row['defpoints'] : $row['points']);
    $weightTotal = array_sum($weights);
    $cumulativeWeight = 0;
    $assignedCents = 0;
    foreach ($weights as $weight) {
        $cumulativeWeight += $weight;
        $cents = (int) round($currentTotal * 100 * $cumulativeWeight / $weightTotal);
        $points[] = ($cents - $assignedCents) / 100;
        $assignedCents = $cents;
    }

    $_SESSION['editpartpoints_key'] ??= bin2hex(random_bytes(32));
    $formKey = hash_hmac('sha256', serialize([
        $cid, $aid, $qid, $qsid, $row['control'], $row['qtext'], $row['answer'], $row['fixedseeds'],
        $currentTotal, $row['partpoints'], $groupTotalLocked
    ]), $_SESSION['editpartpoints_key']);
    $editable = true;

    if ($saving) {
        if (!is_string($_POST['formkey'] ?? null) || !hash_equals($formKey, $_POST['formkey'])) {
            http_response_code(409);
            throw new InvalidArgumentException(_('The form has expired or the question settings changed. Review the current points before saving.'));
        }
        $submitted = $_POST['points'] ?? null;
        if (!is_array($submitted) || array_keys($submitted) !== array_keys($points)) {
            throw new InvalidArgumentException(_('Enter the points for each part.'));
        }
        $originalPoints = array_map('floatval', $points);
        $points = array_map(static fn($value) => is_string($value) ? $value : '', $submitted);
        [$newPoints, $newTotal] = parseQuestionPartPoints($points);
        if ($groupTotalLocked && $newTotal !== $currentTotal) {
            throw new InvalidArgumentException(_('Keep the same question total for a group that selects a subset of its questions.'));
        }
        if ($newPoints !== $originalPoints) {
            $stm = $DBH->prepare('UPDATE imas_questions SET points = ?, partpoints = ? WHERE id = ?');
            $stm->execute([$newTotal, json_encode($newPoints), $qid]);
            updatePointsPossible($aid, $row['itemorder'], $row['defpoints']);
            AssessHelpers::retotalAll($cid, $aid, true, false, '', false);
            TeacherAuditLog::addTracking($cid, 'Question Settings Change', $qid, [
                'aid' => $aid,
                'points' => ['old' => $currentTotal, 'new' => $newTotal],
                'partpoints' => ['old' => implode(', ', $originalPoints), 'new' => implode(', ', $newPoints)],
            ]);
        }
        $DBH->commit();
        header('Location: ' . $back, true, 303);
        exit;
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (PDOException $e) {
    http_response_code(500);
    error_log($e->getMessage());
    $error = _('The part points could not be saved. Reload the page and try again.');
}
if ($saving && $DBH->inTransaction()) {
    $DBH->rollBack();
}

$pagetitle = _('Edit part points');
$curBreadcrumb = $breadcrumbbase . ' <a href="' . Sanitize::encodeStringForDisplay($back) . '">' .
    _('Add/Remove Questions') . '</a> &gt; ' . $pagetitle;
require '../header.php';
?>
<div class="pagetitle"><h1><?= $pagetitle ?></h1></div>
<?php if ($error !== '') { ?>
    <p role="alert" class="noticetext"><?= Sanitize::encodeStringForDisplay($error) ?></p>
<?php } ?>
<?php if ($editable) { ?>
    <p><?= Sanitize::encodeStringForDisplay($row['description']) ?></p>
    <p><?= _('Enter a positive point value for each part. The sum becomes the question total and existing scores are recalculated.') ?></p>
    <?php if ($groupTotalLocked) { ?>
        <p><?= sprintf(_('This question group requires keeping the current total of %d points.'), $currentTotal) ?></p>
    <?php } ?>
    <form method="post" action="<?= Sanitize::encodeStringForDisplay($action) ?>" id="edit-part-points">
        <input type="hidden" name="formkey" value="<?= $formKey ?>">
        <?php foreach ($points as $index => $value) { ?>
            <p><label><?= sprintf(_('Part %d'), $index + 1) ?>
                <input name="points[]" type="number" min="0.01" max="9998" step="0.01" required
                    value="<?= Sanitize::encodeStringForDisplay((string) $value) ?>">
            </label></p>
        <?php } ?>
        <p><?= _('Total points') ?> <output id="part-points-total"><?= array_sum(array_map('floatval', $points)) ?></output></p>
        <button type="submit"><?= _('Save part points') ?></button>
        <a href="<?= Sanitize::encodeStringForDisplay($back) ?>"><?= _('Cancel') ?></a>
    </form>
    <script>
        document.getElementById('edit-part-points').addEventListener('input', function () {
            const fields = Array.from(this.querySelectorAll('input[type="number"]'));
            const cents = fields.reduce((total, field) => total + Math.round((field.valueAsNumber || 0) * 100), 0);
            document.getElementById('part-points-total').value = cents / 100;
        });
    </script>
<?php } else { ?>
    <p><a href="<?= Sanitize::encodeStringForDisplay($back) ?>"><?= _('Back to Add/Remove Questions') ?></a></p>
<?php } ?>
<?php require '../footer.php'; ?>
