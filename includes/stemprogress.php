<?php
// Who has finished an assignment, who has started, who hasn't, and which answers wait for the teacher to grade.
// Used by the class page (one line per assignment) and by course/isolateassessgrade.php (names).

require_once __DIR__ . '/stemstatus.php';

/** @return array aid => list of section names the assignment is limited to, for assignments inside such a block */
function stemSectionLimits($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT itemorder FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    $items = unserialize($stm->fetchColumn(0));
    $byItem = [];
    $walk = function ($items, $limit) use (&$walk, &$byItem) {
        foreach ($items as $item) {
            if (is_array($item)) {
                $own = empty($item['grouplimit']) ? $limit : array_map('strtolower', $item['grouplimit']);
                $walk($item['items'] ?? [], $own);
            } else if ($limit !== null) {
                $byItem[$item] = $limit;
            }
        }
    };
    $walk($items ?: [], null);
    if (count($byItem) == 0) {
        return [];
    }
    $ph = Sanitize::generateQueryPlaceholders($byItem);
    $stm = $DBH->prepare("SELECT id,typeid FROM imas_items WHERE itemtype='Assessment' AND id IN ($ph)");
    $stm->execute(array_keys($byItem));
    $limits = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $limits[$row['typeid']] = $byItem[$row['id']];
    }
    return $limits;
}

/** @return array uid => ['section'=>string] for the class's students who aren't locked out */
function stemRoster($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT userid,section FROM imas_students WHERE courseid=? AND locked=0');
    $stm->execute([$cid]);
    $roster = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $roster[$row['userid']] = ['section' => $row['section']];
    }
    return $roster;
}

/**
 * Scores that stand for only part of an assignment: started, never finished, and not every question answered.
 * @return array aid => uid => "3 of 5 answered"
 */
function stemUnfinished($cid, $uid = null)
{
    global $DBH;
    require_once __DIR__ . '/stemstatus.php';
    // one query for the whole class; stemRecordStates would add two per student
    $query = "SELECT iar.assessmentid,iar.userid,iar.status,iar.lastchange,iar.timelimitexp,iar.scoreddata,
        (ia.timelimit<>0 AND EXISTS(SELECT 1 FROM imas_exceptions AS e WHERE e.userid=iar.userid
            AND e.assessmentid=iar.assessmentid AND e.itemtype='A' AND e.timeext>0)) AS extratime
        FROM imas_assessment_records AS iar JOIN imas_assessments AS ia ON ia.id=iar.assessmentid
        WHERE ia.courseid=? AND (iar.status&3)>0 AND (iar.status&64)=0";
    $args = [$cid];
    if ($uid !== null) {
        $query .= ' AND iar.userid=?';
        $args[] = $uid;
    }
    $stm = $DBH->prepare($query);
    $stm->execute($args);
    $out = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $state = stemRecordState($row, time());
        if ($state['total'] !== null && $state['answered'] < $state['total']) {
            $out[$row['assessmentid']][$row['userid']] = sprintf(_('%1$d of %2$d answered'), $state['answered'], $state['total']);
        }
    }
    return $out;
}

/**
 * Answers waiting for a person to grade them, by the same test as course/report-ungraded.php: the latest try
 * of the latest version of a question is marked -2 and has no score override. A comment is not a score.
 * Also answers with an AI suggestion, or a failed AI check, that the teacher has not decided (stemAiWaiting).
 * Scored work is only decoded for hand-graded assessments and for records flagged as having an AI check waiting.
 * @return array aid => uid => list of ['qn'=>0-based question, 'attempt'=>0-based attempt]
 */
function stemUngraded($cid, $aids, $uid = null)
{
    global $DBH;
    $out = [];
    if (count($aids) == 0) {
        return $out;
    }
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $hand = array_values(array_intersect(stemHandGradedAids($cid), $aids));
    $handSql = count($hand) == 0 ? '' : 'ia.id IN (' . Sanitize::generateQueryPlaceholders($hand) . ') OR ';
    // status2 bits 2 and 4: an AI suggestion or a failed AI check waits (assess2/AssessRecord.php)
    $stm = $DBH->prepare("SELECT iar.assessmentid,iar.userid,iar.scoreddata,iar.status2,ia.showscores
        FROM imas_assessments AS ia
        JOIN imas_assessment_records AS iar ON iar.assessmentid=ia.id
        JOIN imas_students AS istu ON istu.userid=iar.userid AND istu.courseid=ia.courseid
        WHERE ia.courseid=? AND (ia.submitby='by_question' OR (iar.status&64)=64) AND iar.lastchange>0
            AND ia.id IN ($ph) AND ($handSql(iar.status2&6)>0)" . ($uid === null ? '' : ' AND iar.userid=?'));
    $stm->execute(array_merge([$cid], array_values($aids), $hand, $uid === null ? [] : [$uid]));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $data = json_decode(Sanitize::gzexpand($row['scoreddata']), true);
        if (isset($data['scoreoverride'])) {
            continue; // the teacher has set the score for the whole assignment
        }
        $ai = ($row['status2'] & 6) > 0;
        $found = [];
        $credited = []; // AI checks on parts that another try already answered exactly
        foreach (($data['assess_versions'] ?? []) as $attempt => $aver) {
            foreach ($aver['questions'] as $qn => $q) {
                $item = ['qn' => $qn, 'attempt' => $attempt, 'attempts' => count($data['assess_versions'])];
                $state = $ai ? stemAiWaiting($q, $row['showscores'] === 'during') : null;
                if ($state === 'waiting') {
                    $found[] = $item;
                    continue;
                }
                $qver = end($q['question_versions']);
                if (isset($qver['scoreoverride']) && !is_array($qver['scoreoverride'])) {
                    continue; // a single-score question the teacher has scored
                }
                foreach (($qver['tries'] ?? []) as $pn => $part) {
                    $lasttry = end($part);
                    if (($lasttry['raw'] ?? 0) == -2 && !isset($qver['scoreoverride'][$pn])) {
                        $found[] = $item;
                        continue 2;
                    }
                }
                if ($state === 'credited') {
                    $credited[] = $item;
                }
            }
        }
        // The record's flag says something is undecided (a retry penalty can leave a suggestion worth more
        // than the later exact answer), so never drop a flagged student from the list.
        $found = $found ?: $credited;
        if ($found) {
            $out[$row['assessmentid']][$row['userid']] = $found;
        }
    }
    return $out;
}

/**
 * Whether any version of one stored question has an AI check the teacher has not decided with a score.
 * A comment alone does not decide it.
 * @param bool $allTries true when every try counts toward the score, else only the last one does
 * @return string|null 'waiting', or 'credited' when the only such parts were also answered exactly
 */
function stemAiWaiting($question, $allTries)
{
    if (!empty($question['withdrawn'])) {
        return null;
    }
    $result = null;
    foreach ($question['question_versions'] as $qver) {
        if (!empty($qver['singlescore']) ||
            (isset($qver['scoreoverride']) && !is_array($qver['scoreoverride']))) {
            continue;
        }
        foreach (($qver['tries'] ?? []) as $pn => $tries) {
            if (isset($qver['scoreoverride'][$pn])) {
                continue;
            }
            $counted = $allTries ? $tries : array_slice($tries, -1);
            if (!array_filter($counted, function ($try) { return isset($try['aicheck']); })) {
                continue;
            }
            if (!array_filter($counted, function ($try) { return ($try['raw'] ?? 0) >= 1; })) {
                return 'waiting';
            }
            $result = 'credited';
        }
    }
    return $result;
}

/**
 * The class's assessments that may hold a question a person has to grade: essay or file upload, or a
 * multipart or conditional question with such a part, a manual answer, or code borrowed from another question.
 * Only these are worth decoding on the class page.
 */
function stemHandGradedAids($cid)
{
    global $DBH;
    $stm = $DBH->prepare("SELECT DISTINCT q.assessmentid FROM imas_assessments AS a
        JOIN imas_questions AS q ON q.assessmentid=a.id JOIN imas_questionset AS qs ON qs.id=q.questionsetid
        WHERE a.courseid=? AND (qs.qtype IN ('essay','file') OR
            (qs.qtype IN ('multipart','conditional') AND (qs.control LIKE '%essay%' OR qs.control LIKE '%file%'
                OR qs.control LIKE '%manual%' OR qs.control LIKE '%codefrom%')))");
    $stm->execute([$cid]);
    return $stm->fetchAll(PDO::FETCH_COLUMN, 0);
}

/** Everything in the class that waits to be graded, or one student's share, keyed as stemUngraded returns it */
function stemWaiting($cid, $uid = null)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT id FROM imas_assessments WHERE courseid=?');
    $stm->execute([$cid]);
    return stemUngraded($cid, $stm->fetchAll(PDO::FETCH_COLUMN, 0), $uid);
}

/**
 * Sorts a class into groups for each assignment. Excused students and students outside a section-limited
 * block are left out of the other groups. A student who turned work in and has another try open has finished.
 * @param array $roster  uid => ['section'=>string]
 * @return array aid => ['finished'=>uid[], 'started'=>uid[], 'none'=>uid[], 'excused'=>uid[], 'grade'=>uid[]]
 */
function stemGroups($cid, $aids, $roster, $ungraded = null)
{
    global $DBH;
    $out = [];
    if (count($aids) == 0) {
        return $out;
    }
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $records = [];
    $stm = $DBH->prepare("SELECT assessmentid,userid,status,lastchange FROM imas_assessment_records
        WHERE assessmentid IN ($ph)");
    $stm->execute(array_values($aids));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $records[$row['assessmentid']][$row['userid']] = $row;
    }
    $excused = [];
    $stm = $DBH->prepare("SELECT typeid,userid FROM imas_excused WHERE type='A' AND typeid IN ($ph)");
    $stm->execute(array_values($aids));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $excused[$row['typeid']][$row['userid']] = true;
    }
    $limits = stemSectionLimits($cid);
    if ($ungraded === null) {
        $ungraded = stemUngraded($cid, $aids);
    }

    foreach ($aids as $aid) {
        $groups = ['finished' => [], 'started' => [], 'none' => [], 'excused' => [], 'grade' => []];
        foreach ($roster as $uid => $stu) {
            // work already handed in waits for grading even if the student has since changed section
            if (isset($ungraded[$aid][$uid]) && !isset($excused[$aid][$uid])) {
                $groups['grade'][] = $uid;
            }
            if (isset($limits[$aid]) && !in_array(strtolower('s-' . $stu['section']), $limits[$aid])) {
                continue;
            }
            if (isset($excused[$aid][$uid])) {
                $groups['excused'][] = $uid;
                continue;
            }
            $rec = $records[$aid][$uid] ?? null;
            if ($rec !== null && (($rec['status'] & 64) > 0 || (($rec['status'] & 3) == 0 && $rec['lastchange'] > 0))) {
                $groups['finished'][] = $uid;
            } else if ($rec !== null && ($rec['status'] & 3) > 0) {
                $groups['started'][] = $uid;
            } else {
                $groups['none'][] = $uid;
            }
        }
        $out[$aid] = $groups;
    }
    return $out;
}

/**
 * Work waiting for the teacher to grade, in grading order: assignment by due date, then student last name.
 * Covers the same students as the "to grade" counts.
 * @return array list of ['aid','uid','assignment','student','turnedin','questions'=>1-based numbers,
 *                    'attempt'=>0-based first attempt with work waiting,'attempts'=>how many the student has]
 */
function stemWaitingList($cid, $ungraded = null)
{
    global $DBH;
    $ungraded = $ungraded ?? stemWaiting($cid);
    if (count($ungraded) == 0) {
        return [];
    }
    $aids = array_keys($ungraded);
    $groups = stemGroups($cid, $aids, stemRoster($cid), $ungraded);
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $times = [];
    $names = [];
    $stm = $DBH->prepare("SELECT iar.assessmentid,iar.userid,iar.lastchange,iu.FirstName,iu.LastName
        FROM imas_assessment_records AS iar JOIN imas_users AS iu ON iu.id=iar.userid
        WHERE iar.assessmentid IN ($ph) ORDER BY iu.LastName,iu.FirstName");
    $stm->execute($aids);
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $times[$row['assessmentid']][$row['userid']] = $row['lastchange'];
        $names[$row['assessmentid']][$row['userid']] = $row['FirstName'] . ' ' . $row['LastName'];
    }
    $out = [];
    $stm = $DBH->prepare("SELECT id,name FROM imas_assessments WHERE id IN ($ph) ORDER BY enddate,name");
    $stm->execute($aids);
    while ($a = $stm->fetch(PDO::FETCH_ASSOC)) {
        $aid = $a['id'];
        foreach ($names[$aid] as $uid => $student) {
            if (!in_array($uid, $groups[$aid]['grade'])) {
                continue;
            }
            $first = $ungraded[$aid][$uid][0];
            $questions = [];
            foreach ($ungraded[$aid][$uid] as $item) {
                if ($item['attempt'] == $first['attempt']) {
                    $questions[$item['qn'] + 1] = true;
                }
            }
            ksort($questions);
            $out[] = ['aid' => (int) $aid, 'uid' => (int) $uid, 'assignment' => $a['name'], 'student' => $student,
                'turnedin' => (int) $times[$aid][$uid], 'questions' => array_keys($questions),
                'attempt' => $first['attempt'], 'attempts' => $first['attempts']];
        }
    }
    return $out;
}

/** The address of the grading screen for one entry of stemWaitingList, relative to the site root */
function stemWaitingUrl($cid, $item)
{
    return 'assess2/gbviewassess.php?cid=' . intval($cid) . '&aid=' . $item['aid'] . '&uid=' . $item['uid']
        . '&from=waiting' . ($item['attempts'] > 1 ? '&av=' . $item['attempt'] : '');
}

/** The list on the "Work to grade" page */
function stemWaitingHtml($list, $cid)
{
    if (count($list) == 0) {
        return '<p class="stem-waiting-none">' . _('Nothing is waiting for you to grade.') . '</p>';
    }
    $byAid = [];
    foreach ($list as $item) {
        $byAid[$item['aid']][] = $item;
    }
    $out = '<section class="stem-waiting" aria-label="' . _('Waiting to be graded') . '">';
    $out .= '<p><a class="abutton primary" href="../' . Sanitize::encodeStringForDisplay(stemWaitingUrl($cid, $list[0]))
        . '">' . _('Start grading') . '</a></p>';
    foreach ($byAid as $items) {
        $out .= '<h2>' . Sanitize::encodeStringForDisplay($items[0]['assignment']) . ' <span>'
            . sprintf(_('%d to grade'), count($items)) . '</span></h2><ul>';
        foreach ($items as $item) {
            $what = count($item['questions']) == 1 ? sprintf(_('Question %d'), $item['questions'][0])
                : sprintf(_('Questions %s'), implode(', ', $item['questions']));
            if ($item['attempts'] > 1) {
                $what = sprintf(_('Attempt %d'), $item['attempt'] + 1) . ', ' . $what;
            }
            $out .= '<li><a href="../' . Sanitize::encodeStringForDisplay(stemWaitingUrl($cid, $item)) . '">'
                . Sanitize::encodeStringForDisplay($item['student']) . '</a> <span>'
                . Sanitize::encodeStringForDisplay($what . ' · ' . sprintf(_('turned in %s'), tzdate('D n/j, g:i a', $item['turnedin'])))
                . '</span></li>';
        }
        $out .= '</ul>';
    }
    return $out . '</section>';
}

/** "6 of 8 finished · 2 to grade" */
function stemCountWords($groups)
{
    $total = count($groups['finished']) + count($groups['started']) + count($groups['none']);
    if ($total == 0) {
        return _('No students yet');
    }
    $words = sprintf(_('%1$d of %2$d finished'), count($groups['finished']), $total);
    if (count($groups['grade']) > 0) {
        $words .= ' · ' . sprintf(_('%d to grade'), count($groups['grade']));
    }
    return $words;
}

/**
 * The named groups shown above the score table of one assignment.
 * @param array  $groups  one entry of stemGroups
 * @param array  $names   uid => "First Last"
 * @param array  $detail  uid => extra words after a name ("3 of 5", "80%")
 * @param string $viewUrl link to a student's work, without the uid
 */
function stemGroupList($groups, $names, $detail, $viewUrl, $scores = [], $openNotStarted = false)
{
    $sections = [
        'grade' => _('Needs grading'),
        'none' => _('Not started'), // who to chase comes first
        'started' => _('Started, not finished'),
        'finished' => _('Finished'),
        'excused' => _('Excused'),
    ];
    $out = '<section class="stem-who" aria-labelledby="stem-who-heading"><h2 id="stem-who-heading">'
        . _('Who has finished') . '</h2><p class="stem-who-sum">' . Sanitize::encodeStringForDisplay(stemCountWords($groups))
        . '</p><dl>';
    foreach ($sections as $key => $label) {
        if (($key === 'grade' || $key === 'excused') && count($groups[$key]) == 0) {
            continue;
        }
        $out .= '<div class="stem-who-' . $key . '"><dt>' . $label . ' (' . count($groups[$key]) . ')</dt><dd>';
        $uids = $groups[$key];
        usort($uids, function ($a, $b) use ($names, $scores, $key) {
            if ($key === 'finished') { // lowest first: the ones to look at
                $by = ($scores[$a] ?? INF) <=> ($scores[$b] ?? INF);
                if ($by !== 0) {
                    return $by;
                }
            }
            return strcasecmp($names[$a] ?? '', $names[$b] ?? '');
        });
        if (count($uids) == 0) {
            $out .= '<span class="stem-who-empty">' . _('Nobody') . '</span>';
        } else {
            $out .= '<ul>';
            foreach ($uids as $uid) {
                $name = Sanitize::encodeStringForDisplay($names[$uid] ?? '');
                if ($key !== 'excused' && ($key !== 'none' || $openNotStarted)) {
                    $name = '<a href="' . Sanitize::encodeStringForDisplay($viewUrl . '&uid=' . intval($uid))
                        . '">' . $name . '</a>';
                }
                $more = ($key !== 'grade' && isset($detail[$uid]))
                    ? ' <span>' . Sanitize::encodeStringForDisplay($detail[$uid]) . '</span>' : '';
                $out .= '<li>' . $name . $more . '</li>';
            }
            $out .= '</ul>';
        }
        $out .= '</dd></div>';
    }
    return $out . '</dl></section>';
}

/** @return array gradebook category id => true for categories that add nothing to a grade */
function stemUncountedCategories($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT useweights,defaultcat FROM imas_gbscheme WHERE courseid=?');
    $stm->execute([$cid]);
    list($useweights, $default) = $stm->fetch(PDO::FETCH_NUM) ?: [0, ''];
    $default = explode(',', $default); // scale,scaletype,chop,dropn,weight,hidden,calctype
    $off = [];
    if (($default[5] ?? 0) == 1 || ($useweights == 1 && ($default[4] ?? 1) == 0)) {
        $off[0] = true;
    }
    $stm = $DBH->prepare('SELECT id,weight,hidden FROM imas_gbcats WHERE courseid=?');
    $stm->execute([$cid]);
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($row['hidden'] == 1 || ($useweights == 1 && $row['weight'] == 0)) {
            $off[$row['id']] = true;
        }
    }
    return $off;
}

/**
 * Students who may need help, worst first: two or more past-due assignments not finished (or one and nothing
 * graded yet), or under 60% of the points on graded work. Only assignments that count in the gradebook are
 * looked at. Unscored, excused and not-yet-due work counts for nothing, and unfinished work behind a
 * prerequisite isn't called missing.
 * @return array list of ['uid'=>int, 'name'=>string, 'missing'=>int, 'scored'=>int, 'avg'=>?float]
 */
function stemNeedsHelp($cid, $ungraded = null)
{
    global $DBH;
    $now = time();
    $stm = $DBH->prepare('SELECT itemorder,enddate FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    list($order, $courseEnd) = $stm->fetch(PDO::FETCH_NUM);
    $shown = [];
    $walk = function ($items) use (&$walk, &$shown, $now) {
        foreach ($items as $item) {
            if (!is_array($item)) {
                $shown[] = $item;
                continue;
            }
            $avail = $item['avail'] ?? 1;
            $notYet = $avail == 1 && ($item['startdate'] ?? 0) > $now && ($item['SH'][0] ?? '') !== 'S';
            if ($avail > 0 && !$notYet) {
                $walk($item['items'] ?? []);
            }
        }
    };
    $walk(unserialize($order) ?: []);
    if (count($shown) == 0) {
        return [];
    }
    $ph = Sanitize::generateQueryPlaceholders($shown);
    $stm = $DBH->prepare("SELECT a.id,a.startdate,a.enddate,a.ptsposs,a.reqscorejson,a.gbcategory
        FROM imas_assessments AS a JOIN imas_items AS i ON i.typeid=a.id AND i.itemtype='Assessment'
        WHERE a.courseid=? AND a.avail=1 AND a.cntingb=1 AND a.date_by_lti<>1 AND a.ver>1 AND i.id IN ($ph)");
    $stm->execute(array_merge([$cid], $shown));
    $off = stemUncountedCategories($cid);
    $assessments = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if (!isset($off[$row['gbcategory']])) {
            $assessments[$row['id']] = $row;
        }
    }
    if (count($assessments) == 0) {
        return [];
    }
    $roster = stemRoster($cid);
    $aids = array_keys($assessments);
    $groups = stemGroups($cid, $aids, $roster, $ungraded);
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $scores = [];
    $stm = $DBH->prepare("SELECT assessmentid,userid,score FROM imas_assessment_records WHERE assessmentid IN ($ph)");
    $stm->execute($aids);
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $scores[$row['assessmentid']][$row['userid']] = $row['score'];
    }
    $extended = [];
    $stm = $DBH->prepare("SELECT assessmentid,userid,enddate FROM imas_exceptions
        WHERE itemtype='A' AND assessmentid IN ($ph)");
    $stm->execute($aids);
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $extended[$row['assessmentid']][$row['userid']] = $row['enddate'];
    }

    $tally = [];
    foreach ($assessments as $aid => $a) {
        $end = ($a['enddate'] == 2000000000) ? $courseEnd : $a['enddate'];
        if ($a['startdate'] > $now) {
            continue;
        }
        $graded = array_diff($groups[$aid]['finished'], $groups[$aid]['grade']);
        foreach (array_merge($groups[$aid]['started'], $groups[$aid]['none']) as $uid) {
            // a score on work never opened was typed in by the teacher, for work done on paper
            if (in_array($uid, $groups[$aid]['none']) && ($scores[$aid][$uid] ?? 0) > 0) {
                $graded[] = $uid;
            } else if ($a['reqscorejson'] === '' && max($end, $extended[$aid][$uid] ?? 0) < $now) {
                $tally[$uid]['missing'] = ($tally[$uid]['missing'] ?? 0) + 1;
            }
        }
        if ($a['ptsposs'] > 0) {
            foreach ($graded as $uid) {
                $tally[$uid]['got'] = ($tally[$uid]['got'] ?? 0) + ($scores[$aid][$uid] ?? 0);
                $tally[$uid]['poss'] = ($tally[$uid]['poss'] ?? 0) + $a['ptsposs'];
                $tally[$uid]['scored'] = ($tally[$uid]['scored'] ?? 0) + 1;
            }
        }
    }

    $help = [];
    foreach ($tally as $uid => $t) {
        $missing = $t['missing'] ?? 0;
        $scored = $t['scored'] ?? 0;
        $avg = $scored > 0 ? 100 * $t['got'] / $t['poss'] : null; // by points, as a points gradebook totals
        if ($missing >= 2 || ($missing == 1 && $scored == 0) || ($avg !== null && $avg < 60)) {
            $help[$uid] = ['uid' => $uid, 'missing' => $missing, 'scored' => $scored, 'avg' => $avg,
                'got' => $t['got'] ?? 0, 'poss' => $t['poss'] ?? 0];
        }
    }
    if (count($help) == 0) {
        return [];
    }
    $ph = Sanitize::generateQueryPlaceholders($help);
    $stm = $DBH->prepare("SELECT id,FirstName,LastName FROM imas_users WHERE id IN ($ph)");
    $stm->execute(array_keys($help));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $help[$row['id']]['name'] = $row['FirstName'] . ' ' . $row['LastName'];
    }
    usort($help, function ($a, $b) {
        return [-$a['missing'], $a['avg'] ?? 101, $a['name']] <=> [-$b['missing'], $b['avg'] ?? 101, $b['name']];
    });
    return $help;
}

/** In words, why a student is on the "May need help" list */
function stemHelpWhy($row)
{
    $why = [];
    if ($row['avg'] !== null && $row['avg'] < 60) {
        $why[] = sprintf(_('On graded work only: %1$s of %2$s points'), round($row['got'], 1), round($row['poss'], 1));
    }
    if ($row['missing'] > 0) {
        $why[] = sprintf(ngettext('%d past-due assignment not finished', '%d past-due assignments not finished',
            $row['missing']), $row['missing']);
    }
    if ($row['scored'] == 0) {
        $why[] = _('no graded work yet');
    }
    return $why;
}

/** The "May need help" list, or nothing when nobody is listed */
function stemHelpList($help, $cid)
{
    if (count($help) == 0) {
        return '';
    }
    $canMessage = stemMessageSetting($cid) < 4;
    $out = '<section class="stem-help" aria-labelledby="stem-help-heading"><h2 id="stem-help-heading">'
        . sprintf(_('May need help (%d)'), count($help)) . '</h2><ul>';
    foreach ($help as $row) {
        $why = stemHelpWhy($row);
        $out .= '<li><a href="gradebook.php?cid=' . intval($cid) . '&amp;stu=' . intval($row['uid']) . '">'
            . Sanitize::encodeStringForDisplay($row['name']) . '</a> <span>'
            . Sanitize::encodeStringForDisplay(implode(' · ', $why)) . '</span>';
        if ($canMessage) {
            $out .= ' <a class="stem-help-message" href="../msgs/msglist.php?cid=' . intval($cid) . '&amp;add=new&amp;to='
                . intval($row['uid']) . '">' . _('Message') . '<span class="sr-only"> '
                . Sanitize::encodeStringForDisplay($row['name']) . '</span></a>';
        }
        $out .= '</li>';
    }
    return $out . '</ul><div class="stem-help-rule"><p>' . _('Most urgent first.') . '</p><details class="noborder"><summary>'
        . _('Why are they listed?') . '</summary><p>'
        . _('Two or more past-due assignments not finished (one, if nothing is graded yet), or under 60% of the points on finished, graded work.')
        . ' ' . _('The gradebook % also counts unfinished and ungraded work, so it can be lower.') . '</p></details></div></section>';
}

// The class page's confirmation after "Assign to students": what was assigned and when students get it.
function stemAssignedNotice($cid, $aid, $items, $className, $noStudents = false)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT a.name,a.startdate,a.enddate,a.date_by_lti,i.id AS itemid FROM imas_assessments AS a
        JOIN imas_items AS i ON i.typeid=a.id AND i.itemtype=\'Assessment\' WHERE a.id=? AND a.courseid=? AND a.avail=1');
    $stm->execute([$aid, $cid]);
    $row = $stm->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        return '';
    }
    $name = Sanitize::encodeStringForDisplay($row['name']);
    $said = [sprintf(_('Assigned “%1$s” to %2$s.'), $name, Sanitize::encodeStringForDisplay($className))];
    if ($noStudents) {
        $said[] = _('Add students so they can see it.');
    }
    if ($row['date_by_lti'] == 0 && $row['startdate'] > time()) {
        $said[] = sprintf(_('Students will first see it %s.'), tzdate('D n/j, g:i a', $row['startdate']));
    }
    if ($row['date_by_lti'] == 0 && $row['enddate'] > 0 && $row['enddate'] < 2000000000) {
        $said[] = sprintf(_('It is due %s.'), tzdate('D n/j, g:i a', $row['enddate']));
    }
    if (stemInClosedFolder($items, (int) $row['itemid'])) {
        $said[] = _('It is in a folder your students can\'t open right now.');
    }
    $first = array_shift($said);
    return '<div class="stem-done" role="status"><p><span class="stem-done-mark" aria-hidden="true">&#10003;</span> <strong>'
        . $first . '</strong></p>' . ($said ? '<p>' . implode(' ', $said) . '</p>' : '') . '</div>';
}

/** @return bool[] which of the three setup steps are done: students added, an assignment made, one assigned */
function stemSetupDone($cid, $students)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT COUNT(*),SUM(avail>0) FROM imas_assessments WHERE courseid=?');
    $stm->execute([$cid]);
    [$made, $shown] = $stm->fetch(PDO::FETCH_NUM);
    return [$students > 0, $made > 0, $shown > 0];
}

/**
 * The three things that make a class ready, shown until all are done. Only the first one still to do has a
 * filled button.
 * @return string HTML, or '' when the class has students and an assignment they can see
 */
function stemSetupList($cid, $students, $newAssignmentUrl)
{
    [$added, $made, $shown] = stemSetupDone($cid, $students);
    $steps = [
        [_('Add your students'), $added, 'addstudents.php?cid=' . (int) $cid, _('Add students'), ''],
        [_('Make an assignment'), $made, $newAssignmentUrl, _('New assignment'), ''],
        [_('Assign it to your class'), $shown, '', '', _('Add questions to the assignment, then choose Assign to students.')],
    ];
    if (!in_array(false, array_column($steps, 1), true)) {
        return '';
    }
    $current = true;
    $out = '<div id="class-setup" class="stem-setup' . ($students > 0 ? '' : ' stem-no-students') . '"><h2>' . _('Get your class ready') . '</h2>'
        . '<p class="stem-setup-count">' . sprintf(_('%1$d of %2$d done'), count(array_filter(array_column($steps, 1))), count($steps))
        . '</p><ol>';
    foreach ($steps as $n => [$name, $done, $url, $button, $how]) {
        $out .= '<li class="' . ($done ? 'stem-step-done' : 'stem-step-todo') . '"><span class="stem-step-mark" aria-hidden="true">'
            . ($done ? '&#10003;' : $n + 1) . '</span><span class="stem-step-name">' . $name . '</span>';
        if ($done) {
            // an assignment nobody can receive yet is not the end of the job
            $out .= ' <span class="stem-step-said">' . ($url === '' && $students == 0 ? _('Done, waiting for students') : _('Done')) . '</span>';
        } else {
            if ($url !== '') {
                $out .= ' <a class="abutton' . ($current ? ' primary' : '') . '" href="'
                    . Sanitize::encodeStringForDisplay($url) . '">' . $button . '</a>';
            } else {
                $out .= ' <span class="stem-step-said">' . $how . '</span>';
            }
            $current = false;
        }
        $out .= '</li>';
    }
    return $out . '</ol></div>';
}

function stemInClosedFolder($items, $itemid, $closed = false)
{
    foreach ((array) $items as $item) {
        if (is_array($item)) {
            $shut = $item['avail'] == 0 || ($item['avail'] == 1 && ($item['startdate'] > time() || $item['enddate'] < time()));
            if (stemInClosedFolder($item['items'], $itemid, $closed || $shut)) {
                return true;
            }
        } elseif ($closed && (int) $item === $itemid) {
            return true;
        }
    }
    return false;
}
