<?php
// Plain status words for a student's assignments ("Not started", "Started · 3 of 5 answered",
// "Turned in") and the "To do" list built from them.
//
// Which assignments a student may see follows course/courseshowitems.php: block dates and section limits
// (loadItemShowData), the student's exceptions, availability, dates, prerequisites and excusals.

require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/stemwords.php';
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

/** "Due Fri, Dec 25 (in 2 days)" */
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
 * $progress gets how much of all that has opened so far is 'done', of the 'total'. It is only shown: no grade reads it.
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
        $stm = $DBH->prepare("SELECT assessmentid FROM imas_assessment_records
            WHERE userid=? AND score>0 AND assessmentid IN ($ph)");
        $stm->execute(array_merge([$uid], array_column($closed, 'id')));
        $scored = array_flip($stm->fetchAll(PDO::FETCH_COLUMN));
    }
    $notDone = 0;
    foreach ($past as $line) {
        $st = stemItemState($line, $states);
        // never opened, or a quiz with answers saved and never turned in
        if (($st['state'] === 'none' && !isset($scored[$line['id']]))
            || ($st['state'] === 'started' && ($st['submitby'] ?? '') === 'by_assessment')
        ) {
            $notDone++;
            $missed[] = ['aid' => $line['id'], 'cid' => $courseid, 'name' => $line['name'], 'enddate' => $line['enddate'],
                // only when the class still lets it be opened for practice
                'url' => ($line['ver'] > 1 && $line['reviewdate'] > $now) ? "assess2/?cid=$courseid&aid={$line['id']}" : ''];
        }
    }
    foreach ($older as $line) {
        // the row alone tells enough here: ptsstatus is 1 for a try that is not turned in, or answered one by one
        if (isset($line['ptsstatus']) ? ($line['ver'] > 1 && $line['ptsstatus'] == 1 && $line['submitby'] === 'by_assessment')
            : !isset($scored[$line['id']])
        ) {
            $notDone++;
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
    $total = count($open) + count($past) + count($older);
    $progress = ['done' => $total - $notDone - count($work), 'total' => $total];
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

/**
 * @param array  $work      rows from stemOpenWork, any order
 * @param string $root      path from the current page to the site root, e.g. "../"
 * @param array  $classes   cid => class name, to name the class on the home page; empty on a class page
 * @param array  $missed    past due and never turned in, listed apart: it is not something to do
 */
function stemTodoList($work, $root, $classes = [], $missed = [])
{
    $now = time();
    usort($work, function ($a, $b) {
        return [$a['enddate'], $a['name']] <=> [$b['enddate'], $b['name']];
    });
    $out = '<section class="stem-todo" aria-labelledby="stem-todo-heading"><h2 id="stem-todo-heading">'
        . _('To do') . '</h2>';
    if (count($work) == 0) {
        return $out . '<p class="stem-todo-none">' . _('Nothing due right now.') . '</p></section>'
            . stemMissedList($missed, $root, $classes);
    }
    $out .= '<ul>';
    foreach ($work as $w) {
        $today = tzdate('Y-m-d', $w['enddate']) === tzdate('Y-m-d', $now);
        $meta = [($today ? 'stem-due-today' : 0) => stemDueWords($w['enddate'], $now)];
        // Start says it is not started; how long it is says more
        if ($w['status']['state'] !== 'none') {
            $meta[] = stemStatusWords($w['status']);
        } else if (!empty($w['questions'])) {
            $meta[] = sprintf(ngettext('%d question', '%d questions', $w['questions']), $w['questions']);
        }
        if (isset($classes[$w['cid']])) {
            $meta[] = $classes[$w['cid']];
        }
        $ask = !empty($w['timed']) ? ' onclick="return confirm(\'' . Sanitize::encodeStringForJavascript(
            _('This assignment has a time limit. Choose OK to start or continue.')) . '\')"' : '';
        $out .= '<li><a href="' . Sanitize::encodeStringForDisplay($root . $w['url']) . '"' . $ask . '>'
            . '<span class="stem-todo-name">' . Sanitize::encodeStringForDisplay($w['name']) . '</span>'
            . ' <span class="stem-todo-meta">' . stemBits($meta) . '</span>'
            . ' <span class="stem-todo-go">' . ($w['status']['state'] === 'none' ? _('Start') : _('Continue')) . '</span>'
            . '</a></li>';
    }
    return $out . '</ul></section>' . stemMissedList($missed, $root, $classes);
}

/** "1 of 4 done" with its bar: how far a student is in one class. HTML, '' when nothing has opened yet. */
function stemProgressWords($progress)
{
    return empty($progress['total']) ? '' : '<p class="stem-todo-progress">'
        . sprintf(_('%1$d of %2$d done'), $progress['done'], $progress['total'])
        . ' <span class="stem-bar" aria-hidden="true"><span style="inline-size:'
        . round(100 * $progress['done'] / $progress['total']) . '%"></span></span></p>';
}

/**
 * One card with buttons of its own, beside the To do cards. Like those it opens wherever it is pressed.
 * @param string $words   HTML: what stands under the name
 * @param array  $does    [[url, label], ...], the likeliest first
 * @param int    $opens   which of those the rest of the card stands for
 */
function stemWorkRow($name, $words, $does, $class = 'stem-card-name', $opens = 0)
{
    $out = '<li class="stem-card"><div class="stem-card-words"><span class="' . $class . '">' . Sanitize::encodeStringForDisplay($name) . '</span>' . ($words === '' ? '' : ' <span class="stem-todo-meta">' . $words . '</span>') . '</div>';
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
        $out .= stemWorkRow($c['name'], isset($classes[$c['cid']]) ? stemBits([$classes[$c['cid']]]) : '',
            [[$root . $c['url'], _('Read feedback')]]);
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

/** Not something to do: opening a past-due assignment only starts a practice copy, and the link says so. */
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
    return stemMissedSection(array_diff_key($missed, $before), 'stem-missed', _('Past due, not turned in'), $root, $classes)
        . stemMissedSection($before, 'stem-before', _('Due before you joined'), $root, $classes);
}

function stemMissedSection($missed, $id, $heading, $root, $classes)
{
    if (!$missed) {
        return '';
    }
    $out = '<section class="stem-todo stem-missed" aria-labelledby="' . $id . '-heading"><h2 id="' . $id . '-heading">'
        . $heading . '</h2><ul>';
    foreach ($missed as $m) {
        $meta = [sprintf(_('Was due %s'), stemDate($m['enddate']))];
        if (isset($classes[$m['cid']])) {
            $meta[] = $classes[$m['cid']];
        }
        $does = [];
        $ask = stemAskUrl($m['cid'], $m['name'], $root);
        if ($ask !== '') {
            $does[] = [$ask, _('Ask for more time')];
        } else {
            $meta[] = _('Ask your teacher for more time');
        }
        if (!empty($m['url'])) {
            $does[] = [$root . $m['url'], _('Practice')];
            $meta[] = _('Practice doesn’t change your grade');
        }
        $out .= stemWorkRow($m['name'], stemBits($meta), $does, 'stem-missed-name', count($does) - 1);
    }
    return $out . '</ul></section>';
}
