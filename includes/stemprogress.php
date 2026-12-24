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
 * of the latest version of a question is marked -2 and has no score override or comment.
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
    $stm = $DBH->prepare("SELECT iar.assessmentid,iar.userid,iar.scoreddata FROM imas_assessments AS ia
        JOIN imas_assessment_records AS iar ON iar.assessmentid=ia.id
        JOIN imas_students AS istu ON istu.userid=iar.userid AND istu.courseid=ia.courseid
        WHERE ia.courseid=? AND (ia.submitby='by_question' OR (iar.status&64)=64) AND iar.lastchange>0
            AND ia.id IN ($ph)" . ($uid === null ? '' : ' AND iar.userid=?'));
    $stm->execute(array_merge([$cid], array_values($aids), $uid === null ? [] : [$uid]));
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $data = json_decode(Sanitize::gzexpand($row['scoreddata']), true);
        if (isset($data['scoreoverride'])) {
            continue; // the teacher has set the score for the whole assignment
        }
        foreach (($data['assess_versions'] ?? []) as $attempt => $aver) {
            foreach ($aver['questions'] as $qn => $q) {
                $qver = end($q['question_versions']);
                if (isset($qver['scoreoverride']) && !is_array($qver['scoreoverride'])) {
                    continue; // a single-score question the teacher has scored
                }
                foreach (($qver['tries'] ?? []) as $pn => $part) {
                    $lasttry = end($part);
                    if (($lasttry['raw'] ?? 0) == -2 && !isset($qver['scoreoverride'][$pn]) && empty($qver['feedback'])) {
                        $out[$row['assessmentid']][$row['userid']][] = ['qn' => $qn, 'attempt' => $attempt,
                            'attempts' => count($data['assess_versions'])];
                        break;
                    }
                }
            }
        }
    }
    return $out;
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
    return stemUngraded($cid, stemHandGradedAids($cid), $uid);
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
        $ungraded = stemUngraded($cid, array_intersect($aids, stemHandGradedAids($cid)));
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

/** The list on the "To grade" page */
function stemWaitingHtml($list, $cid)
{
    if (count($list) == 0) {
        return '<p class="stem-waiting-none">' . _('Nothing is waiting for you to grade.') . '</p>';
    }
    $byAid = [];
    foreach ($list as $item) {
        $byAid[$item['aid']][] = $item;
    }
    $out = '<section class="stem-waiting" aria-label="' . _('To grade') . '">';
    $out .= '<p><a class="abutton primary" href="../' . Sanitize::encodeStringForDisplay(stemWaitingUrl($cid, $list[0]))
        . '">' . _('Start grading') . '</a></p>';
    foreach ($byAid as $items) {
        $out .= '<h2 id="waiting-' . $items[0]['aid'] . '">' . Sanitize::encodeStringForDisplay($items[0]['assignment']) . ' <span>'
            . sprintf(_('%d to grade'), count($items)) . '</span></h2><ul>';
        foreach ($items as $item) {
            $what = count($item['questions']) == 1 ? sprintf(_('Question %d'), $item['questions'][0])
                : sprintf(_('Questions %s'), implode(', ', $item['questions']));
            if ($item['attempts'] > 1) {
                $what = sprintf(_('Attempt %d'), $item['attempt'] + 1) . ', ' . $what;
            }
            $out .= '<li><a href="../' . Sanitize::encodeStringForDisplay(stemWaitingUrl($cid, $item)) . '">'
                . Sanitize::encodeStringForDisplay($item['student']) . '</a> <span>'
                . Sanitize::encodeStringForDisplay($what . ' · ' . sprintf(_('turned in %s'), stemDate($item['turnedin'])))
                . '</span></li>';
        }
        $out .= '</ul>';
    }
    return $out . '</section>';
}

/** @return int how many students an assignment is for */
function stemGroupSize($groups)
{
    return count($groups['finished']) + count($groups['started']) + count($groups['none']);
}

/** "6 of 8 finished" */
function stemFinishedWords($groups)
{
    return sprintf(_('%1$d of %2$d finished'), count($groups['finished']), stemGroupSize($groups));
}

/** "6 of 8 finished · 2 to grade" */
function stemCountWords($groups)
{
    if (stemGroupSize($groups) == 0) {
        return _('No students yet');
    }
    $words = stemFinishedWords($groups);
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
 * @param array  $facts   what else to say in the line above the names ("50 points")
 */
function stemGroupList($groups, $names, $detail, $viewUrl, $scores = [], $openNotStarted = false, $facts = [])
{
    $sections = [
        'grade' => _('To grade'),
        'none' => _('Not started'), // who to chase comes first
        'started' => _('Started, not finished'),
        'finished' => _('Finished'),
        'excused' => _('Excused'),
    ];
    $out = '<section class="stem-who" aria-labelledby="stem-who-heading"><h2 id="stem-who-heading" class="sr-only">'
        . _('Who has finished') . '</h2><p class="stem-who-sum">'
        . stemBits(array_merge([stemCountWords($groups)], $facts)) . '</p><dl>';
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

/** @return array [ids of the class's items that students can come to, when the class ends]; folders not open yet are left out */
function stemShownItems($cid, $now)
{
    global $DBH;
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
    return [$shown, $courseEnd];
}

/**
 * What a class is working on, for its card on the teacher's home page.
 * @return array ['due'=>?row that is open and due next, 'opens'=>?row that opens next, 'drafts'=>int not assigned yet]
 */
function stemClassWork($cid, $now)
{
    global $DBH;
    [$shown] = stemShownItems($cid, $now);
    $out = ['due' => null, 'opens' => null, 'drafts' => 0];
    $stm = $DBH->prepare("SELECT a.id,a.name,a.startdate,a.enddate,a.avail,a.date_by_lti,i.id AS itemid FROM imas_assessments AS a
        JOIN imas_items AS i ON i.typeid=a.id AND i.itemtype='Assessment' WHERE a.courseid=? ORDER BY a.enddate,a.name");
    $stm->execute([$cid]);
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($row['avail'] == 0) {
            $out['drafts']++;
        } else if ($row['date_by_lti'] == 1 || !in_array($row['itemid'], $shown)) {
            continue;
        } else if ($row['startdate'] > $now) {
            if ($out['opens'] === null || $row['startdate'] < $out['opens']['startdate']) {
                $out['opens'] = $row;
            }
        } else if ($out['due'] === null && $row['enddate'] > $now && $row['enddate'] < 2000000000) {
            $out['due'] = $row;
        }
    }
    return $out;
}

/**
 * Each student's past-due work not finished and points on graded work. Only assignments that count in the
 * gradebook are looked at. Unscored, excused and not-yet-due work counts for nothing, and unfinished work
 * behind a prerequisite isn't called missing.
 * @return array uid => ['late'=>aid[] past due and not finished, 'begun'=>int of these were started,
 *                       'got'=>float, 'poss'=>float, 'scored'=>int]; a key is left out when it is empty
 */
function stemTally($cid, $ungraded = null)
{
    global $DBH;
    $now = time();
    [$shown, $courseEnd] = stemShownItems($cid, $now);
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
                $tally[$uid]['late'][] = $aid;
                if (in_array($uid, $groups[$aid]['started'])) {
                    $tally[$uid]['begun'] = ($tally[$uid]['begun'] ?? 0) + 1;
                }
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

    return $tally;
}

/**
 * Students who may need help, worst first: two or more past-due assignments not finished (or one and nothing
 * graded yet), or under 60% of the points on graded work.
 * @return array list of ['uid'=>int, 'name'=>string, 'late'=>aid[], 'missing'=>int how many those are (of these,
 *                    'begun'=>int were started), 'scored'=>int, 'avg'=>?float]
 */
function stemNeedsHelp($cid, $ungraded = null)
{
    global $DBH;
    $help = [];
    foreach (stemTally($cid, $ungraded) as $uid => $t) {
        $missing = count($t['late'] ?? []);
        $scored = $t['scored'] ?? 0;
        $avg = $scored > 0 ? 100 * $t['got'] / $t['poss'] : null; // by points, as a points gradebook totals
        if ($missing >= 2 || ($missing == 1 && $scored == 0) || ($avg !== null && $avg < 60)) {
            $help[$uid] = ['uid' => $uid, 'late' => $t['late'] ?? [], 'missing' => $missing, 'begun' => $t['begun'] ?? 0,
                'scored' => $scored, 'avg' => $avg];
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

/** In words, why a student is on the "May need help" list. No points: the gradebook's own total counts other work. */
function stemHelpWhy($row)
{
    $why = [];
    if ($row['avg'] !== null && $row['avg'] < 60) {
        $why[] = _('low scores on graded work');
    }
    if ($row['missing'] > $row['begun']) {
        $why[] = sprintf(_('%d missing'), $row['missing'] - $row['begun']);
    }
    if ($row['begun'] > 0) {
        $why[] = sprintf(_('%d past due and not finished'), $row['begun']);
    }
    if ($row['scored'] == 0) {
        $why[] = _('no graded work yet');
    }
    return $why;
}

/** "Message" and "Give more time", the two things to do for a student who is behind */
function stemHelpActions($cid, $row, $canMessage)
{
    $name = '<span class="sr-only"> ' . Sanitize::encodeStringForDisplay($row['name']) . '</span>';
    $out = '';
    if ($canMessage) {
        $out .= '<a class="abutton" href="../msgs/msglist.php?cid=' . intval($cid) . '&amp;add=new&amp;to='
            . intval($row['uid']) . '">' . _('Message') . $name . '</a>';
    }
    if (count($row['late']) > 0) { // more time does nothing for work that is finished
        $out .= '<a class="abutton" href="gradebook.php?cid=' . intval($cid) . '&amp;massexception=1&amp;uid='
            . intval($row['uid']) . '&amp;late=' . implode('-', array_map('intval', $row['late'])) . '">'
            . _('Give more time') . $name . '</a>';
    }
    return $out;
}

/**
 * The students who may need help, one line each, or nothing when nobody is listed. On a phone it starts
 * folded, so the class's work stays in sight.
 */
function stemHelpList($help, $cid)
{
    if (count($help) == 0) {
        return '';
    }
    $canMessage = stemMessageSetting($cid) < 4;
    $out = '<details id="need-help" class="stem-help noborder" open><summary><h2>'
        . (count($help) == 1 ? _('1 student may need help') : sprintf(_('%d students may need help'), count($help)))
        . '</h2></summary><ul>';
    foreach ($help as $row) {
        $out .= '<li><p><a href="gradebook.php?cid=' . intval($cid) . '&amp;stu=' . intval($row['uid']) . '">'
            . Sanitize::encodeStringForDisplay($row['name']) . '</a> <span>' . stemBits(stemHelpWhy($row)) . '</span></p>'
            . '<div class="stem-help-do">' . stemHelpActions($cid, $row, $canMessage) . '</div></li>';
    }
    return $out . '</ul><details class="stem-help-rule noborder"><summary>' . _('Why are they listed?') . '</summary><p>'
        . _('Two or more past-due assignments missing or not finished (one, if nothing is graded yet), or under 60% of the points on finished, graded work.')
        . ' ' . _('Most urgent first.')
        . ' ' . _('The percent in the gradebook also counts work that is not finished or graded, so it can be lower.') . '</p></details></details>'
        . '<script>if (matchMedia("(max-width: 480px)").matches && location.hash !== "#need-help") {'
        . ' document.getElementById("need-help").open = false; }</script>';
}

/**
 * The class page's confirmation after "Assign to students": what was assigned, when it is due, and the one
 * thing left to do in a class with no students.
 */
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
    $said = [];
    if ($row['date_by_lti'] == 0 && $row['enddate'] > 0) {
        // the app may have picked this date, so changing it is one press away
        $said[] = ($row['enddate'] < 2000000000 ? sprintf(_('Due %s'), stemDate($row['enddate'])) : _('No due date'))
            . ' · <a href="addassessment2.php?cid=' . (int) $cid . '&amp;id=' . (int) $aid . '">' . _('Change')
            . '<span class="sr-only"> ' . _('the due date') . '</span></a>';
    }
    if ($row['date_by_lti'] == 0 && $row['startdate'] > time()) {
        $said[] = sprintf(_('Students will first see it %s.'), stemDate($row['startdate']));
    }
    if (stemInClosedFolder($items, (int) $row['itemid'])) {
        $said[] = _('It is in a folder your students can\'t open right now.');
    }
    $out = '<div class="stem-done" role="status"><p><span class="stem-done-mark" aria-hidden="true">&#10003;</span> <strong>'
        . sprintf(_('Assigned “%1$s” to %2$s.'), Sanitize::encodeStringForDisplay($row['name']), Sanitize::encodeStringForDisplay($className))
        . '</strong></p>';
    foreach ($said as $line) {
        $out .= '<p>' . $line . '</p>';
    }
    if ($noStudents) {
        $out .= '<p>' . _('Add students so they can see it.') . '</p><p class="stem-done-next"><a class="abutton primary" href="addstudents.php?cid=' . (int) $cid . '">'
            . _('Add students') . '</a> <span>' . sprintf(_('Class setup: %1$d of %2$d done'), 2, 3) . '</span></p>';
    }
    return $out . '</div>';
}

/**
 * The three things that make a class ready.
 * @return array list of ['short'=>string, 'name'=>string, 'done'=>bool, 'url'=>string from the course folder, 'button'=>string, 'how'=>string]
 */
function stemSetupSteps($cid, $students, $newAssignmentUrl)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT COUNT(*),SUM(avail>0),MAX(IF(avail=0,id,0)) FROM imas_assessments WHERE courseid=?');
    $stm->execute([$cid]);
    [$made, $shown, $draft] = $stm->fetch(PDO::FETCH_NUM);
    return [
        ['short' => _('Add students'), 'name' => _('Add your students'), 'done' => $students > 0,
            'url' => 'addstudents.php?cid=' . (int) $cid, 'button' => _('Add students'), 'how' => ''],
        ['short' => _('Make an assignment'), 'name' => _('Make an assignment'), 'done' => $made > 0,
            'url' => $newAssignmentUrl, 'button' => _('New assignment'), 'how' => ''],
        ['short' => _('Assign it'), 'name' => _('Assign it to your class'), 'done' => $shown > 0,
            'url' => $draft > 0 ? 'addquestions2.php?cid=' . (int) $cid . '&aid=' . (int) $draft : '',
            'button' => _('Finish and assign'), 'how' => _('Opens after step 2')],
    ];
}

/**
 * The setup steps on the class page, shown until all are done. The next one is lit and has the filled button;
 * the ones after it are dimmed, and the ones done are named on one line.
 * @return string HTML, or '' when the class has students and an assignment they can see
 */
function stemSetupList($cid, $students, $newAssignmentUrl)
{
    $steps = stemSetupSteps($cid, $students, $newAssignmentUrl);
    $did = array_column(array_filter($steps, function ($step) { return $step['done']; }), 'name');
    if (count($did) == count($steps)) {
        return '';
    }
    $out = '<section id="class-setup" class="stem-setup' . ($students > 0 ? '' : ' stem-no-students') . '" aria-labelledby="class-setup-heading">'
        . '<div class="stem-setup-head"><h2 id="class-setup-heading">' . _('Get your class ready') . '</h2><p class="stem-setup-count">'
        . sprintf(_('%1$d of %2$d done'), count($did), count($steps)) . '</p></div>'
        . '<div class="stem-bar" aria-hidden="true"><span style="inline-size:' . round(100 * count($did) / count($steps)) . '%"></span></div>';
    if ($did) {
        $out .= '<p class="stem-setup-did"><span aria-hidden="true">&#10003;</span> ' . sprintf(_('Done: %s'), implode(', ', $did)) . '</p>';
    }
    $out .= '<ol>';
    $current = true;
    foreach ($steps as $n => $step) {
        if ($step['done']) {
            continue;
        }
        $out .= '<li value="' . ($n + 1) . '" class="' . ($current ? 'stem-step-now" aria-current="step' : 'stem-step-later') . '">'
            . '<span class="stem-step-mark" aria-hidden="true">' . ($n + 1) . '</span><span class="stem-step-name">' . $step['name'] . '</span>';
        if ($step['url'] !== '') {
            $out .= ' <a class="abutton' . ($current ? ' primary' : '') . '" href="' . Sanitize::encodeStringForDisplay($step['url']) . '">'
                . $step['button'] . '</a>';
        } else {
            $out .= ' <span class="stem-step-said">' . $step['how'] . '</span>';
        }
        $out .= '</li>';
        $current = false;
    }
    return $out . '</ol></section>';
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
