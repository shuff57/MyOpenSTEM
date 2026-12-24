<?php
// Plain status words for a student's assignments ("Not started", "Started · 3 of 5 answered",
// "Turned in") and the "To do" list built from them.
//
// Which assignments a student may see follows course/courseshowitems.php: block dates and section limits
// (loadItemShowData), the student's exceptions, availability, dates, prerequisites and excusals.

require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/exceptionfuncs.php';
require_once __DIR__ . '/reqscorefuncs.php';

/**
 * Where one assessment record stands.
 * @param array|null $rec  imas_assessment_records row (status, lastchange, timelimitexp, scoreddata) or null;
 *                        'extratime' is true when the teacher has given more time that isn't used yet;
 *                        'maxtries' (by question) is question id => tries allowed, 0 for no limit
 * @return array ['state'=>none|started|retake|timeup|done|grading, 'answered'=>?int, 'total'=>?int],
 *               plus 'retry' => how many answered questions lack full credit and still have tries
 */
function stemRecordState($rec, $now)
{
    $out = ['state' => 'none', 'answered' => null, 'total' => null];
    if (empty($rec) || (($rec['status'] & 3) == 0 && $rec['lastchange'] == 0)) {
        return $out; // never started, or practice only
    }
    $data = null;
    if (!empty($rec['scoreddata'])) {
        $data = json_decode(Sanitize::gzexpand($rec['scoreddata']), true);
    }
    $versions = $data['assess_versions'] ?? [];

    // unused extra time reopens a quiz that was turned in (assess2/startassess.php does this on the next start)
    $extratime = !empty($rec['extratime']);
    if (($rec['status'] & 3) > 0 || ($extratime && ($rec['status'] & 64) > 0)) {
        // an attempt is open (by assessment), or questions remain (by question)
        if (!$extratime && $rec['timelimitexp'] > 0 && $now > $rec['timelimitexp']) {
            $out['state'] = 'timeup';
            return $out;
        }
        $out['state'] = (($rec['status'] & 64) > 0 && !$extratime) ? 'retake' : 'started';
        if ($versions) {
            $last = $versions[count($versions) - 1];
            $autosaves = (($rec['status'] & 1) > 0) ? ($data['autosaves'] ?? []) : [];
            $answered = 0;
            foreach ($last['questions'] as $qn => $q) {
                $qver = end($q['question_versions']);
                if (!empty($qver['tries']) || isset($autosaves[$qn])) {
                    $answered++;
                }
            }
            $out['answered'] = $answered;
            $out['total'] = count($last['questions']);
        }
        return $out;
    }

    $out['state'] = 'done';
    // a teacher's score for the whole assignment stands, and nothing more can be tried after time runs out
    $expired = !$extratime && $rec['timelimitexp'] > 0 && $now > $rec['timelimitexp'];
    if (!empty($rec['maxtries']) && $versions && !isset($data['scoreoverride']) && !$expired) {
        $retry = stemRetryCount($versions[count($versions) - 1]['questions'], $rec['maxtries']);
        if ($retry > 0) {
            $out['retry'] = $retry;
        }
    }
    // same test as the teacher's "needs grading" report: a latest try marked -2 with no score or comment
    foreach ($versions as $aver) {
        foreach ($aver['questions'] as $q) {
            $qver = end($q['question_versions']);
            foreach (($qver['tries'] ?? []) as $pn => $part) {
                $lasttry = end($part);
                if (($lasttry['raw'] ?? 0) == -2 && !isset($qver['scoreoverride'][$pn]) && empty($qver['feedback'])) {
                    $out['state'] = 'grading';
                    return $out;
                }
            }
        }
    }
    return $out;
}

/** Answered questions short of full credit that the student can still try again */
function stemRetryCount($questions, $maxtries)
{
    $n = 0;
    foreach ($questions as $q) {
        $qver = end($q['question_versions']);
        $max = $maxtries[$qver['qid'] ?? 0] ?? null;
        // withdrawn, already full credit, or the answer was shown
        if ($max === null || ($q['rawscore'] ?? 1) > 0.99 || !empty($qver['jumptoans'])) {
            continue;
        }
        $override = $qver['scoreoverride'] ?? [];
        if (!is_array($override)) {
            continue; // the teacher set this question's score
        }
        // a new version asked for and not answered yet
        if (empty($qver['tries']) && count($q['question_versions']) > 1) {
            $n++;
            continue;
        }
        foreach (($qver['answeights'] ?? [1]) as $pn => $weight) {
            if ($weight == 0 || isset($override[$pn])) {
                continue;
            }
            $part = $qver['tries'][$pn] ?? [];
            $last = $part ? end($part) : [];
            $raw = $last['raw'] ?? 0;
            // -2 waits for the teacher
            if ($raw >= 0 && $raw < .99 && ($max == 0 || count($part) < $max)) {
                $n++;
                break;
            }
        }
    }
    return $n;
}

/** @return array aid => state (see stemRecordState) for the assessments this user has a record on */
function stemRecordStates($aids, $userid)
{
    global $DBH;
    $states = [];
    if (count($aids) == 0) {
        return $states;
    }
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $maxtries = [];
    $stm = $DBH->prepare("SELECT q.id,q.assessmentid,q.attempts,a.defattempts FROM imas_questions AS q
        JOIN imas_assessments AS a ON a.id=q.assessmentid
        WHERE a.submitby='by_question' AND q.withdrawn=0 AND q.assessmentid IN ($ph)");
    $stm->execute(array_values($aids));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $maxtries[$row['assessmentid']][$row['id']] = $row['attempts'] == 9999 ? (int) $row['defattempts'] : (int) $row['attempts'];
    }
    $stm = $DBH->prepare("SELECT r.assessmentid,r.status,r.lastchange,r.timelimitexp,r.scoreddata,a.submitby,
        (a.timelimit<>0 AND EXISTS(SELECT 1 FROM imas_exceptions AS e WHERE e.userid=r.userid
            AND e.assessmentid=r.assessmentid AND e.itemtype='A' AND e.timeext>0)) AS extratime
        FROM imas_assessment_records AS r JOIN imas_assessments AS a ON a.id=r.assessmentid
        WHERE r.userid=? AND r.assessmentid IN ($ph)");
    $stm->execute(array_merge([$userid], array_values($aids)));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $row['maxtries'] = $maxtries[$row['assessmentid']] ?? [];
        $states[$row['assessmentid']] = stemRecordState($row, time())
            + ['submitby' => $row['submitby'], 'comment' => ($row['status'] & 8) > 0];
    }
    return $states;
}

/** The words a student reads for a state */
function stemStatusWords($st)
{
    switch ($st['state']) {
        case 'started':
            if (empty($st['answered'])) {
                return _('Started');
            }
            if ($st['answered'] >= $st['total']) {
                return ($st['submitby'] ?? '') === 'by_assessment'
                    ? sprintf(_('All %d answered, not turned in yet'), $st['total'])
                    : _('Started');
            }
            return sprintf(_('Started: %1$d of %2$d answered'), $st['answered'], $st['total']);
        case 'retake':
            return _('Turned in once. Your new try is not turned in yet');
        case 'timeup':
            return _('Time is up');
        case 'done':
            // by question, this state means every question has an answer, not that each is right
            if (!empty($st['retry'])) {
                return sprintf(ngettext('All answered: %d question to try again', 'All answered: %d questions to try again', $st['retry']), $st['retry']);
            }
            return ($st['submitby'] ?? '') === 'by_question' ? _('All questions answered') : _('Turned in');
        case 'grading':
            if (!empty($st['retry'])) {
                return sprintf(ngettext('Waiting for your teacher to grade it: %d question to try again', 'Waiting for your teacher to grade it: %d questions to try again', $st['retry']), $st['retry']);
            }
            return _('Turned in. Waiting for your teacher to grade it');
    }
    return _('Not started');
}

/** "Due today, 11:59 pm", "Due tomorrow, 8:00 am", "Due Thu 12/24, 11:59 pm" */
function stemDueWords($end, $now)
{
    if ($end >= 2000000000) {
        return _('No due date');
    }
    $day = tzdate('Y-m-d', $end);
    if ($day === tzdate('Y-m-d', $now)) {
        return sprintf(_('Due today, %s'), tzdate('g:i a', $end));
    }
    if ($day === tzdate('Y-m-d', strtotime('+1 day', $now))) {
        return sprintf(_('Due tomorrow, %s'), tzdate('g:i a', $end));
    }
    return sprintf(_('Due %s'), tzdate('D n/j, g:i a', $end));
}

/**
 * Assignments in one class that this student can work on now and has not finished.
 * The class page globals it needs are set for the call and put back afterwards.
 */
function stemOpenWork($courseid, $uid, $preview = false, &$missed = null, &$comments = null, $pastDays = 14)
{
    global $DBH;
    $names = ['cid', 'studentid', 'studentinfo', 'exceptions', 'excused', 'courseenddate'];
    $saved = [];
    foreach ($names as $n) {
        if (array_key_exists($n, $GLOBALS)) {
            $saved[$n] = $GLOBALS[$n];
        }
    }
    $work = stemOpenWorkFor($courseid, $uid, $preview, $missed, $comments, $pastDays);
    foreach ($names as $n) {
        if (array_key_exists($n, $saved)) {
            $GLOBALS[$n] = $saved[$n];
        } else {
            unset($GLOBALS[$n]);
        }
    }
    return $work;
}

function stemOpenWorkFor($courseid, $uid, $preview, &$missed, &$comments, $pastDays)
{
    global $DBH;
    // here, not at the top: it declares getpts, which some pages that only need status words declare themselves
    require_once __DIR__ . '/loaditemshowdata.php';
    $stm = $DBH->prepare('SELECT s.id,s.section,s.latepass,s.latepassmult,c.itemorder,c.latepasshrs,c.enddate
        FROM imas_students AS s JOIN imas_courses AS c ON c.id=s.courseid WHERE s.userid=? AND s.courseid=?');
    $stm->execute([$uid, $courseid]);
    $stu = $stm->fetch(PDO::FETCH_ASSOC);
    if (!$stu && $preview) { // a teacher in Student view has no student row
        $stm = $DBH->prepare("SELECT 0 AS id,'' AS section,0 AS latepass,1 AS latepassmult,itemorder,latepasshrs,enddate
            FROM imas_courses WHERE id=?");
        $stm->execute([$courseid]);
        $stu = $stm->fetch(PDO::FETCH_ASSOC);
    }
    if (!$stu) {
        return [];
    }
    $items = unserialize($stu['itemorder']);
    if (empty($items)) {
        return [];
    }
    $GLOBALS['cid'] = $courseid;
    $GLOBALS['studentid'] = $stu['id'];
    $GLOBALS['studentinfo'] = ['section' => $stu['section']];
    $GLOBALS['courseenddate'] = $stu['enddate'];
    $GLOBALS['excused'] = loadExcusals($courseid, $uid);
    $GLOBALS['exceptions'] = loadExceptions($courseid, $uid);
    if (count($GLOBALS['exceptions']) > 0) {
        upsendexceptions($items);
    }
    $exceptionfuncs = new ExceptionFuncs($uid, $courseid, true, $stu['latepass'], $stu['latepasshrs'] * $stu['latepassmult']);

    $now = time();
    $open = [];
    $past = []; // due in the last $pastDays days, to find what was never turned in
    foreach (loadItemShowData($items, false, false) as $itemid => $line) {
        if (($line['itemtype'] ?? '') !== 'Assessment' || $line['avail'] != 1 || $line['date_by_lti'] == 1) {
            continue;
        }
        if (!empty($GLOBALS['excused']['A' . $line['id']])) {
            continue;
        }
        $exception = $GLOBALS['exceptions'][$itemid] ?? null;
        if ($exception !== null) {
            list($useexception) = $exceptionfuncs->getCanUseAssessException($exception, $line);
            if ($useexception) {
                $line['startdate'] = $exception['startdate'];
                $line['enddate'] = $exception['enddate'];
            }
        }
        if ($line['enddate'] == 2000000000 && $stu['enddate'] < 2000000000) {
            $line['enddate'] = $stu['enddate'];
        }
        if ($line['startdate'] >= $now || $line['enddate'] <= $now - $pastDays * 86400) {
            continue;
        }
        if ($line['reqscorejson'] !== '' && ($exception === null || ($exception['waivereqscore'] & 1) == 0)) {
            if (!meetsReqScore(json_decode($line['reqscorejson'], true))) {
                continue;
            }
        }
        $line['cid'] = $courseid;
        if ($line['enddate'] <= $now) {
            $past[] = $line;
        } else {
            $open[] = $line;
        }
    }

    $states = stemRecordStates(array_column(array_merge($open, $past), 'id'), $uid);
    // a score on work never opened was typed in by the teacher, for work done on paper
    $scored = [];
    if ($past) {
        $ph = Sanitize::generateQueryPlaceholders($past);
        $stm = $DBH->prepare("SELECT assessmentid FROM imas_assessment_records
            WHERE userid=? AND score>0 AND assessmentid IN ($ph)");
        $stm->execute(array_merge([$uid], array_column($past, 'id')));
        $scored = array_flip($stm->fetchAll(PDO::FETCH_COLUMN));
    }
    foreach ($past as $line) {
        $st = stemItemState($line, $states);
        // never opened, or a quiz with answers saved and never turned in
        if (($st['state'] === 'none' && !isset($scored[$line['id']]))
            || ($st['state'] === 'started' && ($st['submitby'] ?? '') === 'by_assessment')
        ) {
            $missed[] = ['aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'], 'enddate' => $line['enddate'],
                // only when the class still lets it be opened for practice
                'url' => ($line['ver'] > 1 && $line['reviewdate'] > $now) ? "assess2/?cid=$courseid&aid={$line['id']}" : ''];
        }
    }
    // what the teacher wrote, where the student is allowed to see it
    $said = array_filter(array_merge($past, $open), function ($line) use ($states) {
        return !empty($states[$line['id']]['comment']);
    });
    if ($said && !$preview) {
        $ph = Sanitize::generateQueryPlaceholders($said);
        $stm = $DBH->prepare("SELECT id,viewingb FROM imas_assessments WHERE id IN ($ph)");
        $stm->execute(array_column($said, 'id'));
        $when = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($said as $line) {
            $show = $when[$line['id']] ?? 'never';
            if ($show === 'immediately' || $show === 'after_take' || ($show === 'after_due' && $line['enddate'] <= $now)) {
                $comments[] = ['aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'],
                    'url' => "assess2/gbviewassess.php?cid=$courseid&aid={$line['id']}&uid=$uid"];
            }
        }
    }
    $work = [];
    foreach ($open as $line) {
        $st = stemItemState($line, $states);
        // homework with a wrong answer and tries left is still to do
        if (in_array($st['state'], ['done', 'grading', 'timeup'], true) && empty($st['retry'])) {
            continue;
        }
        $work[] = [
            'aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'], 'enddate' => $line['enddate'],
            'status' => $st,
            // an older timed assessment starts its clock as soon as it loads, so ask first
            'timed' => $line['ver'] == 1 && $line['timelimit'] != 0,
            'url' => $line['ver'] > 1 ? "assess2/?cid=$courseid&aid={$line['id']}"
                : "assessment/showtest.php?id={$line['id']}&cid=$courseid",
        ];
    }
    return $work;
}

/**
 * Status words for one row of the class page. $line is the row from loadItemShowData.
 * $states is what stemRecordStates returned.
 */
function stemItemState($line, $states)
{
    if ($line['ver'] > 1) {
        $st = $states[$line['id']] ?? stemRecordState(null, time());
        if (isset($line['enddate']) && $line['enddate'] <= time()) {
            unset($st['retry']); // past due, another try earns nothing
        }
        return $st;
    }
    // older assessments keep only "some unanswered" (1) or "all attempted" (2)
    $map = [1 => 'started', 2 => 'done'];
    return ['state' => $map[$line['ptsstatus'] ?? 0] ?? 'none', 'answered' => null, 'total' => null];
}

/**
 * @param array  $work      rows from stemOpenWork, any order
 * @param string $root      path from the current page to the site root, e.g. "../"
 * @param array  $classes   cid => class name, to name the class on the home page; empty on a class page
 * @param array  $missed    past due and never turned in, listed apart: it is not something to do
 */
function stemTodoList($work, $root, $classes = [], $missed = [], $comments = [])
{
    $now = time();
    usort($work, function ($a, $b) {
        return [$a['enddate'], $a['name']] <=> [$b['enddate'], $b['name']];
    });
    $out = '<section class="stem-todo" aria-labelledby="stem-todo-heading"><h2 id="stem-todo-heading">' . _('To do') . '</h2>';
    if (count($work) == 0) {
        return $out . '<p class="stem-todo-none">' . _('Nothing due right now.') . '</p></section>'
            . stemMissedList($missed, $root, $classes) . stemCommentList($comments, $root);
    }
    $out .= '<ul>';
    foreach ($work as $w) {
        $meta = [stemDueWords($w['enddate'], $now), stemStatusWords($w['status'])];
        if (isset($classes[$w['cid']])) {
            array_unshift($meta, $classes[$w['cid']]);
        }
        $ask = !empty($w['timed']) ? ' onclick="return confirm(\'' . Sanitize::encodeStringForJavascript(
            _('This assignment has a time limit. Choose OK to start or continue.')) . '\')"' : '';
        $out .= '<li><a href="' . Sanitize::encodeStringForDisplay($root . $w['url']) . '"' . $ask . '>'
            . '<span class="stem-todo-name">' . Sanitize::encodeStringForDisplay($w['name']) . '</span>'
            . ' <span class="stem-todo-meta">' . Sanitize::encodeStringForDisplay(implode(' · ', $meta)) . '</span>'
            . ' <span class="stem-todo-go">' . ($w['status']['state'] === 'none' ? _('Start') : _('Continue')) . '</span>'
            . '</a></li>';
    }
    return $out . '</ul></section>' . stemMissedList($missed, $root, $classes) . stemCommentList($comments, $root);
}

/** Where the teacher wrote something on the student's work. */
function stemCommentList($comments, $root)
{
    if (!$comments) {
        return '';
    }
    $links = [];
    foreach ($comments as $c) {
        $links[] = '<a href="' . Sanitize::encodeStringForDisplay($root . $c['url']) . '">'
            . Sanitize::encodeStringForDisplay($c['name']) . '</a>';
    }
    return '<p class="stem-comments"><strong>' . _('Comments from your teacher:') . '</strong> ' . implode(' · ', $links) . '</p>';
}

/** The class's message setting: 0 everyone, 1 students to teacher only, 2 teacher to students, 3 students only, 4 off */
function stemMessageSetting($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT msgset FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    return (int) $stm->fetchColumn(0) % 5;
}

function stemTeacherIds($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT userid FROM imas_teachers WHERE courseid=?');
    $stm->execute([$cid]);
    return $stm->fetchAll(PDO::FETCH_COLUMN);
}

/** Not something to do: opening a past-due assignment only starts a practice copy, and the link says so. */
function stemMissedList($missed, $root, $classes = [])
{
    if (!$missed) {
        return '';
    }
    usort($missed, function ($a, $b) {
        return [$b['enddate'], $a['name']] <=> [$a['enddate'], $b['name']];
    });
    // a link to ask with, for each class here whose students may write to the teacher
    $write = [];
    foreach (array_unique(array_column($missed, 'cid')) as $cid) {
        if (stemMessageSetting($cid) < 2) {
            // address it when there is one teacher, so the list of classmates is not the first thing met
            $teachers = stemTeacherIds($cid);
            $to = count($teachers) == 1 ? '&to=' . intval($teachers[0]) : '';
            $write[] = '<a href="' . Sanitize::encodeStringForDisplay($root . 'msgs/msglist.php?cid=' . intval($cid) . '&add=new' . $to) . '">'
                . (isset($classes[$cid]) ? sprintf(_('Message your %s teacher'), Sanitize::encodeStringForDisplay($classes[$cid]))
                    : _('Message your teacher')) . '</a>';
        }
    }
    $out = '<section class="stem-todo stem-missed" aria-labelledby="stem-missed-heading"><h2 id="stem-missed-heading">'
        . _('Past due, not turned in') . '</h2><p class="stem-todo-none">'
        . _('Ask your teacher if you can still turn these in for a grade. Practice does not change your grade.')
        . ($write ? ' <span class="stem-ask-teacher">' . implode(' · ', $write) . '</span>' : '') . '</p><ul>';
    foreach ($missed as $m) {
        $meta = [sprintf(_('Was due %s'), tzdate('D n/j, g:i a', $m['enddate']))];
        if (isset($classes[$m['cid']])) {
            array_unshift($meta, $classes[$m['cid']]);
        }
        $out .= '<li><span class="stem-missed-name">' . Sanitize::encodeStringForDisplay($m['name']) . '</span>'
            . ' <span class="stem-todo-meta">' . Sanitize::encodeStringForDisplay(implode(' · ', $meta)) . '</span>'
            . (empty($m['url']) ? '' : ' <a class="stem-practice" href="' . Sanitize::encodeStringForDisplay($root . $m['url']) . '">'
                . _('Practice') . '<span class="sr-only"> ' . Sanitize::encodeStringForDisplay($m['name']) . '</span></a>')
            . '</li>';
    }
    return $out . '</ul></section>';
}
