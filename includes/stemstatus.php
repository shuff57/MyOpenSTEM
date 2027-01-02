<?php
// Plain status words for a student's assignments ("Not started", "Started: 3 of 5 answered",
// "Finished") and the "To do" list built from them.
//
// Which assignments a student may see follows course/courseshowitems.php: block dates and section limits
// (loadItemShowData), the student's exceptions, availability, dates, prerequisites and excusals.

require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/stemwords.php';
require_once __DIR__ . '/exceptionfuncs.php';
require_once __DIR__ . '/reqscorefuncs.php';

/** A zero on unopened work may be an explicit grade or just the empty record's default. */
function stemRecordedScore($record)
{
    if ($record['score'] > 0) {
        return true;
    }
    if (empty($record['paper'])) {
        return false;
    }
    $data = json_decode(Sanitize::gzexpand($record['paper']), true);
    return isset($data['scoreoverride']);
}

/**
 * Where one assessment record stands.
 * @param array|null $rec  imas_assessment_records row (status, lastchange, timelimitexp, scoreddata) or null;
 *                        'extratime' is true when the teacher has given more time that isn't used yet;
 *                        'maxtries' (by question) is question id => tries allowed, 0 for no limit
 * @return array ['state'=>none|started|retake|timeup|done|grading, 'answered'=>?int, 'total'=>?int],
 *               plus 'retry' => how many answered questions lack full credit and still have tries,
 *               'canReopen' => a submission still stands until the student starts using more time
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
        $submitted = ($rec['status'] & 64) > 0;
        $out['state'] = $submitted && ($rec['status'] & 3) > 0 ? 'retake' : 'started';
        if ($submitted && ($rec['status'] & 3) == 0) {
            $out['canReopen'] = true;
        }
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
        $exact = !empty($qver['exact_completion']);
        $score = $q['rawscore'] ?? 1;
        // withdrawn, already full credit, or the answer was shown
        if ($max === null || ($exact ? $score >= 1 : $score > .99) || !empty($qver['jumptoans'])) {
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
            if ($raw >= 0 && $raw < ($exact ? 1 : .99) && ($max == 0 || count($part) < $max)) {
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

/** A saved first quiz, distinct from a submitted attempt the teacher has allowed the student to reopen. */
function stemQuizPending($st)
{
    return ($st['state'] ?? '') === 'started' && ($st['submitby'] ?? '') === 'by_assessment' && empty($st['canReopen']);
}

/** The words a student reads for a state */
function stemStatusWords($st)
{
    switch ($st['state']) {
        case 'started':
            if (!empty($st['canReopen'])) {
                return _('Turned in. More time available.');
            }
            if (empty($st['answered'])) {
                return _('Started');
            }
            if ($st['answered'] >= $st['total']) {
                return ($st['submitby'] ?? '') === 'by_assessment'
                    ? sprintf(_('Started: all %d answered, not turned in yet'), $st['total'])
                    : _('Started');
            }
            return sprintf(_('Started: %1$d of %2$d answered'), $st['answered'], $st['total']);
        case 'retake':
            return _('Started: your new try is not turned in yet');
        case 'timeup':
            return _('Finished: time is up');
        case 'done':
            // by question, this state means every question has an answer, not that each is right
            if (!empty($st['retry'])) {
                return sprintf(ngettext('Started: all answered, %d question to try again', 'Started: all answered, %d questions to try again', $st['retry']), $st['retry']);
            }
            return _('Finished');
        case 'grading':
            if (!empty($st['retry'])) {
                return sprintf(ngettext('Waiting for your teacher to grade it: %d question to try again', 'Waiting for your teacher to grade it: %d questions to try again', $st['retry']), $st['retry']);
            }
            return _('Finished. Waiting for your teacher to grade it');
    }
    return _('Not started');
}

/**
 * Whether a student may see the score of one of their assignments now. $line is the row from loadItemShowData, with the
 * student's own dates; the class's hours to a LatePass and its end decide it for scores that wait for those.
 */
function stemScoreShown($line, $now, $latepasshrs, $courseend)
{
    if ($line['ver'] <= 1) {
        return !in_array(explode('-', $line['deffeedback'])[0], ['NoScores', 'EndScore', 'EachAtEnd'], true);
    }
    if ($line['scoresingb'] === 'after_lp') {
        $late = ($line['allowlate'] % 10) - 1; // ignore "allow use after"
        // 0 is now "unlimited"
        $last = $late == 0 ? 2000000000 : strtotime('+' . ($latepasshrs * $late) . ' hours', $line['enddate']);
        $last = min($last, $courseend);
        if ($line['LPcutoff'] > 0) {
            $last = min($last, $line['LPcutoff']);
        }
        return $now >= max($line['enddate'], $last);
    }
    return !(($line['scoresingb'] === 'after_due' && $now < $line['enddate']) || $line['scoresingb'] === 'never'
        || ($line['scoresingb'] === 'manual' && empty($line['manualreleased'])));
}

/**
 * Whether a score is under the least the teacher asks for, so that it earns nothing and Grades says "No credit"
 * (the same test as in course/gbtable2.php). $line is the row from loadItemShowData; a least score over 10000 is a percent.
 */
function stemNoCredit($line)
{
    $least = $line['minscore'];
    return ($least < 10000 && $line['ptsearned'] < $least)
        || ($least > 10000 && $line['ptsearned'] < ($least - 10000) / 100 * $line['ptsposs']);
}

/** The score of one assignment, in the words the student's Grades has for it */
function stemOwnScore($line)
{
    return stemNoCredit($line) ? _('No credit') : stemScore($line['ptsearned'], $line['ptsposs']);
}

/** "Due Fri, Dec 25, 11:59 PM (in 2 days)" */
function stemDueWords($end, $now)
{
    if ($end >= 2000000000) {
        return _('No due date');
    }
    return sprintf(_('Due %s'), stemDateSoon($end, $now));
}

/**
 * Assignments in one class that this student can work on now and has not finished.
 * The class page globals it needs are set for the call and put back afterwards.
 * $progress gets how much of all that has opened so far is 'done', of the 'total'. What was due before a student joined is
 * left out of it for the rest of that visit, as in stemMissedList. It is only shown: no grade reads it.
 */
function stemOpenWork($courseid, $uid, $preview = false, &$missed = null, &$comments = null, $pastDays = 14, &$progress = null)
{
    global $DBH;
    $names = ['cid', 'studentid', 'studentinfo', 'exceptions', 'excused', 'courseenddate'];
    $saved = [];
    foreach ($names as $n) {
        if (array_key_exists($n, $GLOBALS)) {
            $saved[$n] = $GLOBALS[$n];
        }
    }
    $work = stemOpenWorkFor($courseid, $uid, $preview, $missed, $comments, $pastDays, $progress);
    foreach ($names as $n) {
        if (array_key_exists($n, $saved)) {
            $GLOBALS[$n] = $saved[$n];
        } else {
            unset($GLOBALS[$n]);
        }
    }
    return $work;
}

function stemOpenWorkFor($courseid, $uid, $preview, &$missed, &$comments, $pastDays, &$progress)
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
    $older = []; // due before that: only counted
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
        if ($line['startdate'] >= $now) {
            continue;
        }
        if ($line['reqscorejson'] !== '' && ($exception === null || ($exception['waivereqscore'] & 1) == 0)) {
            if (!meetsReqScore(json_decode($line['reqscorejson'], true))) {
                continue;
            }
        }
        $line['cid'] = $courseid;
        if ($line['enddate'] <= $now - $pastDays * 86400) {
            $older[] = $line;
        } else if ($line['enddate'] <= $now) {
            $past[] = $line;
        } else {
            $open[] = $line;
        }
    }

    $states = stemRecordStates(array_column(array_merge($open, $past), 'id'), $uid);
    // a score on work never opened was typed in by the teacher, for work done on paper
    $scored = [];
    if ($closed = array_merge($past, $older)) {
        $ph = Sanitize::generateQueryPlaceholders($closed);
        $stm = $DBH->prepare("SELECT assessmentid,score,
            IF(lastchange=0 AND (status&3)=0 AND score=0,scoreddata,NULL) AS paper
            FROM imas_assessment_records WHERE userid=? AND assessmentid IN ($ph)");
        $stm->execute(array_merge([$uid], array_column($closed, 'id')));
        while ($record = $stm->fetch(PDO::FETCH_ASSOC)) {
            if (stemRecordedScore($record)) {
                $scored[$record['assessmentid']] = true;
            }
        }
    }
    $notDone = 0;
    $passCandidates = [];
    $before = 0; // the part of that which was due before this student joined
    $joined = $_SESSION['stemjoinedat'][$courseid] ?? 0;
    foreach ($past as $line) {
        $st = stemItemState($line, $states);
        // never opened, or a quiz with answers saved and never turned in
        $pending = stemQuizPending($st);
        if (($st['state'] === 'none' && !isset($scored[$line['id']])) || $pending) {
            $notDone++;
            $before += $line['enddate'] < $joined ? 1 : 0;
            $missed[] = ['aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'], 'enddate' => $line['enddate'],
                'kind' => stemWorkKind($line),
                // loadassess offers turn-in instead of practice while an unsubmitted quiz exists.
                'pending' => $pending ? $st : null,
                'practice' => $line['ver'] > 1 && $line['reviewdate'] > $now,
                'url' => ($line['ver'] > 1 && ($pending || $line['reviewdate'] > $now)) ? "assess2/?cid=$courseid&aid={$line['id']}" : ''];
            // The class end caps every extension, including work with no assignment deadline.
            if (!$pending && !$preview && !isset($_SESSION['stuview']) && $now < $stu['enddate'] && $stu['latepass'] > 0
                && !empty($line['allowlate']) && empty($line['outofattempts'])) {
                $passCandidates[$line['id']] = array_key_last($missed);
            }
        }
    }
    if ($passCandidates) {
        foreach (stemMissedPasses($courseid, $uid, $exceptionfuncs, array_keys($passCandidates)) as $aid) {
            $missed[$passCandidates[$aid]]['latepass'] = true;
        }
    }
    $recentMissing = $notDone - $before;
    foreach ($older as $line) {
        // the row alone tells enough here: ptsstatus is 1 for a try that is not turned in, or answered one by one
        if (isset($line['ptsstatus']) ? ($line['ver'] > 1 && $line['ptsstatus'] == 1 && $line['submitby'] === 'by_assessment')
            : !isset($scored[$line['id']])
        ) {
            $notDone++;
            $before += $line['enddate'] < $joined ? 1 : 0;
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
                $scoreSaid = $line['ptsposs'] > 0 && isset($line['ptsearned']) && ($states[$line['id']]['state'] ?? '') === 'done'
                    && stemScoreShown($line, $now, $stu['latepasshrs'], $stu['enddate']);
                $comments[] = ['aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'],
                    'kind' => stemWorkKind($line),
                    'score' => $scoreSaid ? stemOwnScore($line) : '',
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
            'kind' => stemWorkKind($line),
            // an older timed assessment starts its clock as soon as it loads, so ask first
            'timed' => $line['ver'] == 1 && $line['timelimit'] != 0,
            'url' => $line['ver'] > 1 ? "assess2/?cid=$courseid&aid={$line['id']}"
                : "assessment/showtest.php?id={$line['id']}&cid=$courseid",
        ];
    }
    $total = count($open) + count($past) + count($older);
    $progress = ['done' => $total - $notDone - count($work), 'total' => $total - $before,
        'missing' => $notDone - $before, 'olderMissing' => $notDone - $before - $recentMissing];
    if ($work) {
        $ph = Sanitize::generateQueryPlaceholders($work);
        $stm = $DBH->prepare("SELECT id,itemorder FROM imas_assessments WHERE id IN ($ph)");
        $stm->execute(array_column($work, 'aid'));
        $orders = $stm->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($work as $k => $w) {
            $work[$k]['questions'] = stemQuestionCount($orders[$w['aid']] ?? '');
        }
    }
    return $work;
}

/** How many questions a student gets from an assessment's itemorder: a pool "2|0~5~6~7" gives 2, "5~6" gives 1 */
function stemQuestionCount($itemorder)
{
    $n = 0;
    $list = json_decode((string) $itemorder, true); // the newer way it is stored
    if (is_array($list)) {
        foreach ($list as $slot) {
            $n += is_array($slot) ? (int) ($slot['n'] ?? 1) : 1;
        }
        return $n;
    }
    foreach (array_filter(explode(',', (string) $itemorder)) as $slot) {
        $pool = explode('|', $slot);
        $n += count($pool) > 1 ? (int) $pool[0] : 1;
    }
    return $n;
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

/** The line under the title "To do": how many there are in all, and how many of them come soon. */
function stemTodoCount($work, $now)
{
    $all = count($work);
    $soon = count(array_filter($work, function ($w) use ($now) { return $w['enddate'] < $now + 7 * 86400; }));
    if ($all === 0) {
        return _('Nothing due right now.');
    } else if ($soon === $all) {
        return $all === 1 ? _('1 assignment, due in the next 7 days') : sprintf(_('%d assignments, all due in the next 7 days'), $all);
    } else if ($soon === 0) {
        return sprintf(ngettext('%d assignment, not due in the next 7 days', '%d assignments, none due in the next 7 days', $all), $all);
    }
    return sprintf(_('%1$d assignments, %2$d due in the next 7 days'), $all, $soon);
}

/**
 * @param array  $work      rows from stemOpenWork, any order
 * @param string $root      path from the current page to the site root, e.g. "../"
 * @param array  $classes   cid => class name, to name the class on the home page; empty on a class page
 * @param array  $missed    past due and never turned in, listed apart: it is not something to do
 * @param string $title     id of the page's title when that already says "To do", with stemTodoCount under it
 */
function stemTodoList($work, $root, $classes = [], $missed = [], $title = '')
{
    $now = time();
    usort($work, function ($a, $b) {
        return [$a['enddate'], $a['name']] <=> [$b['enddate'], $b['name']];
    });
    if (count($work) == 0 && $title !== '') {
        return stemMissedList($missed, $root, $classes);
    }
    $out = '<section class="stem-todo" aria-labelledby="' . ($title ?: 'stem-todo-heading') . '">'
        . ($title !== '' ? '' : '<h2 id="stem-todo-heading">' . _('To do') . '</h2>');
    if (count($work) == 0) {
        return $out . '<p class="stem-todo-none">' . _('Nothing due right now.') . '</p></section>'
            . stemMissedList($missed, $root, $classes);
    }
    $out .= '<ul>';
    foreach ($work as $w) {
        $today = tzdate('Y-m-d', $w['enddate']) === tzdate('Y-m-d', $now);
        $meta = isset($classes[$w['cid']]) ? [$classes[$w['cid']]] : [];
        if (!empty($w['kind'])) {
            $meta[] = $w['kind'];
        }
        // Start says it is not started; how long it is says more
        if ($w['status']['state'] !== 'none') {
            $meta[] = stemStatusWords($w['status']);
            if (stemQuizPending($w['status'])
                    && (empty($w['status']['answered']) || $w['status']['answered'] < ($w['status']['total'] ?? 0))) {
                $meta[] = _('Not turned in');
            }
        } else if (!empty($w['questions'])) {
            $meta[] = sprintf(ngettext('%d question', '%d questions', $w['questions']), $w['questions']);
        }
        $ask = !empty($w['timed']) ? ' onclick="return confirm(\'' . Sanitize::encodeStringForJavascript(
            _('This assignment has a time limit. Choose OK to start or continue.')) . '\')"' : '';
        $out .= '<li><a class="stem-todo-work" href="' . Sanitize::encodeStringForDisplay($root . $w['url']) . '"' . $ask . '>'
            . '<span class="stem-todo-title"><span class="stem-todo-name">' . Sanitize::encodeStringForDisplay($w['name']) . '</span>'
            . ($meta ? ' <span class="stem-todo-meta">' . stemBits($meta) . '</span>' : '') . '</span>'
            . ' <span class="stem-todo-meta ' . ($today ? 'stem-due-today' : 'stem-due') . '">' . stemDueWords($w['enddate'], $now) . '</span>'
            . ' <span class="stem-todo-go">' . ($w['status']['state'] === 'none' ? _('Start') : _('Continue')) . '</span>'
            . '</a></li>';
    }
    return $out . '</ul></section>' . stemMissedList($missed, $root, $classes);
}

/**
 * "1 of 4 done" with its bar: how far a student is in one class. HTML, '' when nothing has opened yet.
 * @param string $said what has just happened, before it in the same line
 */
function stemProgressWords($progress, $said = '')
{
    $said = $said === '' ? '' : '<span class="stem-joined" role="status"><span class="stem-done-mark" aria-hidden="true">&#10003;</span>'
        . Sanitize::encodeStringForDisplay($said) . '</span> ';
    if (empty($progress['total'])) {
        return $said === '' ? '' : '<p class="stem-todo-progress">' . $said . '</p>';
    }
    return '<p class="stem-todo-progress">' . $said
        . sprintf(_('%1$d of %2$d done'), $progress['done'], $progress['total'])
        . ' <span class="stem-bar" aria-hidden="true"><span style="inline-size:'
        . round(100 * $progress['done'] / $progress['total']) . '%"></span></span></p>';
}

/**
 * One card with buttons of its own, beside the To do cards. Like those it opens wherever it is pressed.
 * @param string $words   HTML: what stands under the name
 * @param array  $does    [[url, label], ...], the likeliest first and the only one drawn as a button
 * @param int    $opens   which of those the rest of the card stands for
 * @param bool   $done    turned in: a check stands before the name
 */
function stemWorkRow($name, $words, $does, $class = 'stem-card-name', $opens = 0, $done = false)
{
    $out = '<li class="stem-card"><div class="stem-card-words"><span class="' . $class . '">' . ($done ? stemDoneMark() : '') . Sanitize::encodeStringForDisplay($name) . '</span>' . ($words === '' ? '' : ' <span class="stem-todo-meta">' . $words . '</span>') . '</div>';
    $links = [];
    foreach ($does as $i => [$url, $label]) {
        $links[] = '<a class="stem-practice' . ($i === $opens ? ' stem-card-main' : '') . '" href="' . Sanitize::encodeStringForDisplay($url) . '">' . $label
            . '<span class="sr-only"> ' . Sanitize::encodeStringForDisplay($name) . '</span></a>';
    }
    return $out . ($links ? '<div class="stem-card-do">' . implode(' ', $links) . '</div>' : '') . '</li>';
}

/** Where the teacher wrote something on the student's work. */
function stemCommentList($comments, $root, $classes = [])
{
    if (!$comments) {
        return '';
    }
    $out = '<section class="stem-todo stem-comments" aria-labelledby="stem-comments-heading"><h2 id="stem-comments-heading">'
        . _('Feedback from your teacher') . '</h2><ul>';
    foreach ($comments as $c) {
        $meta = array_filter([$classes[$c['cid']] ?? '', $c['kind'] ?? '', $c['score'] ?? '']);
        $out .= stemWorkRow($c['name'], $meta ? stemBits($meta) : '',
            [[$root . $c['url'], _('Read feedback')]], 'stem-card-name', 0, !empty($c['score']));
    }
    return $out . '</ul></section>';
}

/** The class's message setting: 0 everyone, 1 students to teacher only, 2 teacher to students, 3 students only, 4 off */
function stemMessageSetting($cid)
{
    global $DBH;
    static $known = [];
    if (!isset($known[$cid])) {
        $stm = $DBH->prepare('SELECT msgset FROM imas_courses WHERE id=?');
        $stm->execute([$cid]);
        $known[$cid] = (int) $stm->fetchColumn(0) % 5;
    }
    return $known[$cid];
}

function stemTeacherIds($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT userid FROM imas_teachers WHERE courseid=?');
    $stm->execute([$cid]);
    return $stm->fetchAll(PDO::FETCH_COLUMN);
}

/** The page where a student asks for more time on one assignment, or '' when the class's students may not write to the teacher */
function stemAskUrl($cid, $name, $root)
{
    static $to = [];
    if (stemMessageSetting($cid) >= 2) {
        return '';
    }
    if (!isset($to[$cid])) {
        // address it when there is one teacher, so the list of classmates is not the first thing met
        $teachers = stemTeacherIds($cid);
        $to[$cid] = count($teachers) == 1 ? '&to=' . intval($teachers[0]) : '';
    }
    return $root . 'msgs/msglist.php?cid=' . intval($cid) . '&add=new' . $to[$cid]
        . '&title=' . rawurlencode(sprintf(_('Can I still turn in %s?'), $name));
}

/** Use the same original dates, late penalties and individual overrides as the confirmation page.
 * The class item list has only the display dates and lacks the penalty settings. */
function stemMissedPasses($cid, $uid, $exceptionfuncs, $aids)
{
    global $DBH;
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $stm = $DBH->prepare("SELECT a.id,a.ver,a.startdate,a.enddate,a.timelimit,a.allowlate,a.LPcutoff,
        a.exceptionpenalty,a.exceptionpenaltyinterval,e.startdate AS estart,e.enddate AS eend,e.islatepass,e.is_lti,
        e.exceptionpenalty AS overridepenalty,e.exceptionpenaltyinterval AS overrideinterval,
        e.exceptionpenaltyscope AS overridescope,e.manualexceptionend
        FROM imas_assessments a LEFT JOIN imas_exceptions e
        ON e.assessmentid=a.id AND e.itemtype='A' AND e.userid=?
        WHERE a.courseid=? AND a.id IN ($ph)");
    $stm->execute(array_merge([$uid, $cid], $aids));
    $available = [];
    while ($a = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($a['eend'] === null) {
            $canUse = $exceptionfuncs->getCanUseAssessLatePass($a);
        } else {
            $exception = ['startdate' => $a['estart'], 'enddate' => $a['eend'],
                'islatepass' => $a['islatepass'], 'is_lti' => $a['is_lti']];
            list(, , $canUse) = $exceptionfuncs->getCanUseAssessException($exception, $a);
        }
        if ($canUse && (empty($a['timelimit']) || !in_array($exceptionfuncs->getTimelimitStatus($a['id'], $a['ver']), ['expired', 'outofattempts']))) {
            $available[] = $a['id'];
        }
    }
    return $available;
}

/** Count the same unfinished past work as class progress. Home lists individual rows only for recent work. */
function stemMissingSummary($progressIn, $pastDays)
{
    $count = array_sum(array_column($progressIn, 'missing'));
    if ($count === 0) {
        return '';
    }
    $words = sprintf(ngettext('%d missing assignment', '%d missing assignments', $count), $count);
    $older = array_sum(array_column($progressIn, 'olderMissing'));
    if ($older) {
        $words .= ' ' . sprintf(_('(%1$d due %2$d+ days ago)'), $older, $pastDays);
    }
    return $words;
}

/** Missed work may still have a saved quiz, an extension option or practice. */
function stemMissedList($missed, $root, $classes = [])
{
    if (!$missed) {
        return '';
    }
    usort($missed, function ($a, $b) {
        return [$b['enddate'], $a['name']] <=> [$a['enddate'], $b['name']];
    });
    // someone who has just joined did not miss what was due before that (said for the rest of this visit)
    $before = array_filter($missed, function ($m) {
        return $m['enddate'] < ($_SESSION['stemjoinedat'][$m['cid']] ?? 0);
    });
    $late = array_diff_key($missed, $before);
    return ($late ? '<section class="stem-todo stem-missed" aria-labelledby="stem-missed-heading"><h2 id="stem-missed-heading">'
            . _('Missing') . '</h2>' . stemMissedRows($late, $root, $classes) . '</section>' : '')
        // nothing here is asked of a new student, so it is out of the way with its count
        . ($before ? '<details class="stem-todo stem-missed stem-before stem-fold-group"><summary>' . sprintf(_('Due before you joined (%d)'), count($before))
            . '</summary>' . stemMissedRows($before, $root, $classes) . '</details>' : '');
}

function stemMissedRows($missed, $root, $classes)
{
    $out = '<ul>';
    foreach ($missed as $m) {
        $meta = isset($classes[$m['cid']]) ? [$classes[$m['cid']]] : [];
        if (!empty($m['kind'])) {
            $meta[] = $m['kind'];
        }
        $meta[] = sprintf(_('Was due %s'), stemDate($m['enddate']));
        $does = [];
        // A GET checks the details. Only the confirmation form can spend a LatePass.
        $checkPass = !empty($m['latepass']);
        if ($checkPass) {
            $does[] = [$root . 'course/redeemlatepass.php?cid=' . intval($m['cid']) . '&aid=' . intval($m['aid']), _('Check LatePass')];
        }
        $ask = stemAskUrl($m['cid'], $m['name'], $root);
        if ($ask !== '') {
            $does[] = [$ask, _('Ask for more time')];
        } else if ($checkPass || empty($m['url']) || !empty($m['pending'])) {
            $meta[] = _('Ask your teacher for more time');
        }
        if (!empty($m['pending'])) {
            $meta[] = _('Not turned in');
            $does[] = [$root . $m['url'], _('Open quiz')];
        } else if (!empty($m['url'])) {
            $does[] = [$root . $m['url'], _('Practice')];
            if ($checkPass) {
                $meta[] = _('Starting practice can block your LatePass');
            } else if ($ask === '') {
                $meta[] = _('Ask your teacher for an extension to submit');
            } else {
                $meta[] = _('You need an extension to turn this in');
            }
            $meta[] = _('Practice doesn’t change your grade');
        }
        $out .= stemWorkRow($m['name'], stemBits($meta), $does, 'stem-missed-name', $checkPass ? 0 : count($does) - 1);
    }
    return $out . '</ul>';
}
