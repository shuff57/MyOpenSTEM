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
 * Unfinished first attempts. A fully answered quiz may still be waiting for the student to turn it in.
 * @return array aid => uid => "3 of 5 answered" or "Not turned in"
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
        } else if (($row['status'] & 1) && $state['total'] > 0) {
            $out[$row['assessmentid']][$row['userid']] = _('Not turned in');
        }
    }
    return $out;
}

/**
 * Answers waiting for a person to grade them, by the same test as course/report-ungraded.php: the latest try
 * of the latest version of a question is marked -2 and has no score override or comment.
 * @return array aid => uid => list of ['qn'=>0-based question, 'attempt'=>0-based attempt, 'answer'=>its first words]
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
                            'qid' => (int) ($qver['qid'] ?? 0), 'attempts' => count($data['assess_versions']), 'answer' => stemAnswerStart($lasttry['stuans'] ?? '')];
                        break;
                    }
                }
            }
        }
    }
    return $out;
}

/** The first words of a written answer, for a list; the name of the file when one was turned in */
function stemAnswerStart($answer, $length = 70)
{
    if (!is_string($answer)) {
        return '';
    }
    if (preg_match('/@FILE:([^@]*)@/', $answer, $file)) {
        return sprintf(_('File: %s'), basename($file[1]));
    }
    $words = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</div>'], [' <br', ' </p>', ' </li>', ' </div>'], $answer)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $words = trim(preg_replace('/[\s\x{A0}]+/u', ' ', $words) ?? '');
    if (mb_strlen($words) <= $length) {
        return $words;
    }
    return rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($words, 0, $length)), ' ,.;:') . '…';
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

/**
 * The questions one student got under 60% on in finished or past-due counted work, lowest score first, for their teacher.
 * An answer that waits to be graded is not one of them.
 * @return array ['name', 'assignment', 'aid', 'n' => its number in that work, 'answer' => what the student gave for a
 *               number or a text, '' for any other kind, 'choice' => whether an option was picked if known] for each question
 */
function stemMissedQuestions($cid, $uid)
{
    global $DBH;
    $stm = $DBH->prepare("SELECT a.id,a.name,iar.scoreddata FROM imas_assessment_records AS iar JOIN imas_assessments AS a ON a.id=iar.assessmentid
        WHERE a.courseid=? AND iar.userid=? AND a.cntingb IN (1,2) AND ((iar.status&64)=64 OR a.enddate<?)
        AND NOT EXISTS (SELECT 1 FROM imas_excused AS x WHERE x.type='A' AND x.typeid=a.id AND x.userid=iar.userid)
        ORDER BY a.enddate DESC");
    $stm->execute([$cid, $uid, time()]);
    $missed = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $data = json_decode(Sanitize::gzexpand($row['scoreddata']), true);
        $version = $data['assess_versions'][$data['scored_version'] ?? 0] ?? null;
        foreach ($version['questions'] ?? [] as $n => $q) {
            $last = $q['question_versions'][$q['scored_version'] ?? 0] ?? null;
            foreach ($last['tries'] ?? [] as $part) {
                if ((end($part)['raw'] ?? 0) == -2 && !isset($last['scoreoverride'])) {
                    continue 2; // waits for the teacher
                }
            }
            if (!empty($last['tries']) && isset($q['rawscore']) && $q['rawscore'] < .6 && !isset($last['scoreoverride'])) {
                // A stored null is a blank response. Keep missing data and multipart work distinct.
                $try = count($last['tries']) === 1 ? end($last['tries'][array_key_first($last['tries'])]) : false;
                $answer = is_array($try) && array_key_exists('stuans', $try) ? (string) $try['stuans'] : null;
                $missed[] = ['qid' => (int) $last['qid'], 'score' => $q['rawscore'], 'assignment' => $row['name'], 'aid' => (int) $row['id'], 'n' => $n + 1,
                    'answer' => $answer === null ? null : stemAnswerStart($answer, 40)];
            }
        }
    }
    if (!$missed) {
        return [];
    }
    usort($missed, fn($a, $b) => $a['score'] <=> $b['score']); // one score, and the latest work stands first
    $qids = array_values(array_unique(array_column($missed, 'qid')));
    $stm = $DBH->prepare('SELECT q.id,qs.description,qs.qtype FROM imas_questions AS q JOIN imas_questionset AS qs ON qs.id=q.questionsetid
        WHERE q.id IN (' . Sanitize::generateQueryPlaceholders($qids) . ')');
    $stm->execute($qids);
    $about = $stm->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    foreach ($missed as &$q) {
        $q['name'] = trim($about[$q['qid']]['description'] ?? '');
        // a choice is kept by its place in a list that is shuffled for each student: only what was typed can be said here
        $type = $about[$q['qid']]['qtype'] ?? '';
        if ($type === 'choices' && $q['answer'] !== null) {
            // Zero is the first option. A blank choice can be stored as NA, an empty string or null.
            if (preg_match('/^[0-9]+$/D', $q['answer'])) {
                $q['choice'] = true;
            } elseif ($q['answer'] === 'NA' || $q['answer'] === '') {
                $q['choice'] = false;
            }
        }
        if ($q['answer'] === null || !in_array($type, ['number', 'calculated', 'string', 'numfunc'], true)) {
            $q['answer'] = '';
        }
        $q['name'] = $q['name'] !== '' ? $q['name'] : sprintf(_('Question %d'), $q['n']);
    }
    return $missed;
}

/** The questions a student has trouble with, each a link to the answer they gave. $viewUrl: their work, without the assignment. */
function stemTroubleList($missed, $viewUrl)
{
    if (!$missed) {
        return '';
    }
    // Keep the five lowest scores in sight even when one assignment also has less urgent work.
    $shown = count($missed) > 6 ? 5 : count($missed);
    $out = '<section class="stem-trouble" aria-labelledby="stem-trouble-heading"><h2 id="stem-trouble-heading">' . _('Trouble with') . '</h2>'
        . '<p>' . _('Open a question to see the full problem and the student’s response, including any option they picked.') . '</p>'
        . stemTroubleGroups(array_slice($missed, 0, $shown), $viewUrl, 'first');
    if ($shown < count($missed)) {
        $out .= '<details><summary>' . sprintf(_('%d more questions'), count($missed) - $shown) . '</summary>'
            . stemTroubleGroups(array_slice($missed, $shown), $viewUrl, 'more') . '</details>';
    }
    return $out . '</section>';
}

/** Group by ID, as names can repeat. Each part of the list has its own headings. */
function stemTroubleGroups($missed, $viewUrl, $part)
{
    $byAssignment = [];
    foreach ($missed as $q) {
        $byAssignment[$q['aid']][] = $q;
    }
    $out = '';
    foreach ($byAssignment as $aid => $questions) {
        $heading = 'stem-trouble-' . $part . '-' . intval($aid);
        $out .= '<h3 id="' . $heading . '">' . Sanitize::encodeStringForDisplay($questions[0]['assignment']) . '</h3>'
            . '<ul aria-labelledby="' . $heading . '">';
        usort($questions, fn($a, $b) => $a['n'] <=> $b['n']);
        foreach ($questions as $q) {
            $number = sprintf(_('Question %d'), $q['n']);
            $title = $q['name'] === $number ? _('View question') : $q['name'];
            $label = $q['name'] === $number
                ? ' aria-label="' . Sanitize::encodeStringForDisplay(sprintf(_('View question %d'), $q['n'])) . '"' : '';
            $out .= '<li><span>' . $number . '</span> '
                . '<a' . $label . ' href="' . Sanitize::encodeStringForDisplay($viewUrl . '&aid=' . $q['aid']) . '#qwrap' . $q['n'] . '">'
                . Sanitize::encodeStringForDisplay($title) . '</a>';
            if (isset($q['choice'])) {
                $out .= ' <span>' . ($q['choice'] ? _('Option selected') : _('No option selected')) . '</span>';
            } elseif (($q['answer'] ?? '') !== '') {
                $out .= ' <span>' . sprintf(_('Answered %s'), '<b>' . Sanitize::encodeStringForDisplay($q['answer']) . '</b>') . '</span>';
            }
            $out .= '</li>';
        }
        $out .= '</ul>';
    }
    return $out;
}

/** Only the paper theme draws score shading. Comments are available in every theme. */
function stemScoreKey($words, $withFeedback = false)
{
    global $stemPaperShell;
    $labels = [];
    if ($stemPaperShell) {
        $labels[] = '<span class="stem-shading"><span class="stem-low stem-low-key">' . _('Shaded') . '</span> ' . $words . '</span>';
    }
    if ($withFeedback) {
        $labels[] = '<span>' . stemFeedbackSign('') . ' ' . _('you wrote feedback') . '</span>';
    }
    return $labels ? '<p class="stem-gb-key">' . implode(' ', $labels) . '</p>' : '';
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
    $stm = $DBH->prepare("SELECT assessmentid,userid,status,lastchange,score,
        IF(lastchange=0 AND (status&3)=0 AND score=0,scoreddata,NULL) AS paper
        FROM imas_assessment_records WHERE assessmentid IN ($ph)");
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
            // A recorded score on unopened work was entered by the teacher for work done on paper.
            // Points earned during an open first attempt do not finish it.
            if ($rec !== null && (($rec['status'] & 64) > 0
                || (($rec['status'] & 3) == 0 && ($rec['lastchange'] > 0 || stemRecordedScore($rec))))) {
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
 * Work waiting for the teacher to grade, in grading order: assignment by due date, then who turned it in first.
 * Covers the same students as the "to grade" counts.
 * @return array list of ['aid','uid','assignment','student','turnedin','questions'=>1-based numbers,
 *                    'answer'=>the first words of the first answer waiting, 'attempt'=>0-based first attempt with work waiting,'attempts'=>how many the student has]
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
        WHERE iar.assessmentid IN ($ph) ORDER BY iar.lastchange,iu.LastName,iu.FirstName");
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
                'turnedin' => (int) $times[$aid][$uid], 'questions' => array_keys($questions), 'answer' => $first['answer'],
                'attempt' => $first['attempt'], 'attempts' => $first['attempts'], 'qid' => $first['qid']];
        }
    }
    return $out;
}

/** The address of the grading screen for one entry of stemWaitingList, relative to the site root */
function stemWaitingUrl($cid, $item)
{
    return 'assess2/gbviewassess.php?cid=' . intval($cid) . '&aid=' . $item['aid'] . '&uid=' . $item['uid']
        . '&from=waiting' . ($item['attempts'] > 1 ? '&av=' . $item['attempt'] : '')
        . (isset($item['roundSize']) ? '&of=' . intval($item['roundSize']) : '');
}

/**
 * "Start grading (4 waiting)" opens the first answer waiting, wherever a teacher may start.
 * @param array  $list  stemWaitingList, or the part of it this button is for
 * @param string $root  path from the page to the site root
 * @param string $where words for a screen reader that say which work, when it is not the whole class's
 */
function stemGradeButton($list, $cid, $root, $class = 'abutton primary stem-grade-now', $where = '', $words = '')
{
    if (count($list) == 0) {
        return '';
    }
    $shown = $words === '' ? sprintf(_('Start grading (%d waiting)'), count($list)) : $words;
    $said = trim($shown . ' ' . $where);
    return '<a class="' . $class . '" href="' . Sanitize::encodeStringForDisplay($root . stemWaitingUrl($cid, reset($list)))
        . '" aria-label="' . Sanitize::encodeStringForDisplay($said) . '">' . $shown . '</a>';
}

/** "Question 1", or "Attempt 2, Questions 1, 3" when a student has more than one */
function stemWaitingWhat($item)
{
    $what = count($item['questions']) == 1 ? sprintf(_('Question %d'), $item['questions'][0])
        : sprintf(_('Questions %s'), implode(', ', $item['questions']));
    return $item['attempts'] > 1 ? sprintf(_('Attempt %d'), $item['attempt'] + 1) . ', ' . $what : $what;
}

/** The list on the "Grade work" page: per assignment one button and one row per student, whoever turned it in first on top */
function stemWaitingHtml($list, $cid, $roundSize = 0)
{
    if (count($list) == 0) {
        return '<p class="stem-waiting-none">' . _('Nothing is waiting for you to grade.') . '</p><p><a class="abutton" href="gradebook.php?cid='
            . (int) $cid . '">' . _('Back to Gradebook') . '</a></p>';
    }
    $byAid = [];
    foreach ($list as $item) {
        if ($roundSize > count($list)) {
            $item['roundSize'] = $roundSize;
        }
        $byAid[$item['aid']][] = $item;
    }
    $asked = stemWaitingAsked($list);
    $out = '';
    foreach ($byAid as $aid => $items) {
        // what every row would repeat is said once, over them
        $whats = array_unique(array_map('stemWaitingWhat', $items));
        $facts = [count($items) == 1 ? _('1 to grade') : sprintf(_('%d to grade'), count($items))];
        if (count($whats) == 1) {
            array_unshift($facts, $whats[0]);
        }
        $ask = count($whats) == 1 && count(array_unique(array_column($items, 'qid'))) == 1 ? $asked[$items[0]['qid']] ?? '' : '';
        $name = Sanitize::encodeStringForDisplay($items[0]['assignment']);
        $out .= '<section class="stem-waiting" aria-labelledby="waiting-' . $aid . '"><div class="stem-waiting-head"><div><h2 id="waiting-' . $aid . '">'
            . $name . '</h2><p>' . stemBits($facts) . '</p>'
            . ($ask === '' ? '' : '<p class="stem-waiting-asked">' . Sanitize::encodeStringForDisplay($ask) . '</p>') . '</div>'
            . stemGradeButton($items, $cid, '../', 'abutton' . ($out === '' ? ' primary' : ''), count($byAid) > 1 ? sprintf(_('in %s'), $items[0]['assignment']) : '', _('Start grading'))
            . '</div>' . (count($items) == 1 ? '' : '<p>' . _('Or pick a student, oldest first') . '</p>') . '<ul>';
        foreach ($items as $item) {
            $out .= '<li><a href="../' . Sanitize::encodeStringForDisplay(stemWaitingUrl($cid, $item)) . '">'
                . Sanitize::encodeStringForDisplay($item['student']) . '</a> <span class="stem-waiting-answer">'
                . (count($whats) == 1 ? '' : Sanitize::encodeStringForDisplay(stemWaitingWhat($item) . ($item['answer'] === '' ? '' : ': ')))
                . Sanitize::encodeStringForDisplay($item['answer']) . '</span> <span class="stem-waiting-time"><span class="sr-only">'
                . _('turned in') . ' </span>' . stemDate($item['turnedin']) . '</span></li>';
        }
        $out .= '</ul></section>';
    }
    return $out;
}

/** @return array question id => its words on one line, for the questions in stemWaitingList that can be shown that way */
function stemWaitingAsked($list)
{
    global $DBH;
    $qids = array_values(array_unique(array_filter(array_column($list, 'qid'))));
    if (count($qids) == 0) {
        return [];
    }
    require_once __DIR__ . '/questionsearch.php';
    $ph = Sanitize::generateQueryPlaceholders($qids);
    $stm = $DBH->prepare("SELECT q.id,s.qtext FROM imas_questions AS q JOIN imas_questionset AS s ON s.id=q.questionsetid WHERE q.id IN ($ph)");
    $stm->execute($qids);
    return array_map('questionTextLine', $stm->fetchAll(PDO::FETCH_KEY_PAIR));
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

/** The check before those words once everyone has finished, or '' */
function stemFinishedMark($groups)
{
    return stemGroupSize($groups) > 0 && count($groups['finished']) == stemGroupSize($groups) ? stemDoneMark() : '';
}

/** What hiding an assignment does to students who have started it. HTML. */
function stemHidingWords($cid, $aid)
{
    $groups = stemGroups($cid, [$aid], stemRoster($cid))[$aid] ?? null;
    $done = $groups ? count($groups['finished']) : 0;
    return ($done === 0 ? _('Students have started.') : ($done === 1 ? _('1 student has finished.') : sprintf(_('%d students have finished.'), $done)))
        . ' ' . _('Hiding it stops anyone still working. All work and scores are kept.');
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
 * Who has finished one assignment: a line that says how far the class is, then every student by name in groups,
 * the ones to do something about first.
 * @param array  $groups  one entry of stemGroups
 * @param array  $names   uid => "First Last"
 * @param array  $detail  uid => how far or how well ("3 of 5 answered", "40 of 50 (80%)")
 * @param array  $when    uid => time the work was turned in
 * @param string $viewUrl link to a student's work, without the uid
 * @param array  $scores  uid => percent, for the order of the finished ones
 * @param array  $facts   what else to say in the first line ("50 points")
 * @param array  $may     what this teacher or tutor can do: 'open' (work not started), 'message', 'time' => address of
 *                        "Give more time" without the uid, 'grade' => the button that starts grading,
 *                        'messageAll' => address that takes a list of students, 'link' => HTML at the end of the first line
 */
function stemGroupList($groups, $names, $detail, $when, $viewUrl, $scores = [], $facts = [], $may = [])
{
    $size = stemGroupSize($groups);
    $out = '<section class="stem-who" aria-labelledby="stem-who-heading"><h2 id="stem-who-heading" class="sr-only">'
        . _('Who has finished') . '</h2><div class="stem-who-sum"><div>'
        . '<p>' . ($size == 0 ? _('No students yet') : '<strong>' . stemFinishedMark($groups) . stemFinishedWords($groups) . '</strong>')
        . ($facts ? ' · ' . stemBits($facts) : '') . '</p>'
        . ($size == 0 ? '' : '<div class="stem-bar" aria-hidden="true"><span style="inline-size:'
            . round(100 * count($groups['finished']) / $size) . '%"></span></div>') . '</div>';
    // Explain the combined group even if the teacher cannot send a message.
    if ($groups['none'] && $groups['started']) {
        $all = array_merge($groups['none'], $groups['started']);
        if (!empty($may['messageAll'])) {
            $out .= stemMessageGroup($may['messageAll'], $all, sprintf(_('Message %d who haven’t finished'), count($all)), empty($may['grade']));
        } else {
            $out .= '<span>' . sprintf(_('%d not finished'), count($all)) . '</span>';
        }
    }
    $out .= ($may['link'] ?? '') . '</div><dl>';
    $graded = array_diff($groups['finished'], $groups['grade']); // the others are named once, under "To grade"
    $sections = [
        'grade' => [_('To grade'), $groups['grade']],
        'none' => [_('Not started'), $groups['none']],
        'started' => [_('Started'), $groups['started']],
        'finished' => [count($graded) < count($groups['finished']) ? _('Finished and graded') : _('Finished'), $graded],
        'excused' => [_('Excused'), $groups['excused']],
    ];
    foreach ($sections as $key => [$label, $uids]) {
        if ($key !== 'finished' && count($uids) == 0) {
            continue;
        }
        $behind = $key === 'none' || $key === 'started';
        $label .= ' (' . count($uids) . ')';
        if ($key === 'finished' && count($uids) > 1 && $scores) {
            $label .= _(', lowest score first');
        }
        $do = '';
        if ($key === 'grade' && !empty($may['grade'])) {
            $do = $may['grade'];
        } else if ($behind && count($uids) > 1 && !empty($may['messageAll'])) {
            $do = stemMessageGroup($may['messageAll'], $uids, sprintf(_('Message all %d'), count($uids)));
        }
        $out .= '<div class="stem-who-' . $key . ($key === 'finished' && $scores ? ' stem-who-scored' : '') . '"><dt><span>' . $label . '</span>' . $do . '</dt><dd>';
        usort($uids, function ($a, $b) use ($names, $scores, $when, $key) {
            // lowest first, the ones to look at; and the answers in the order they are graded in
            $by = $key === 'finished' ? ($scores[$a] ?? INF) <=> ($scores[$b] ?? INF)
                : ($key === 'grade' ? ($when[$a] ?? 0) <=> ($when[$b] ?? 0) : 0);
            return $by ?: strcasecmp($names[$a] ?? '', $names[$b] ?? '');
        });
        if (count($uids) == 0) {
            $out .= '<span class="stem-who-empty">' . _('Nobody') . '</span>';
        } else {
            $out .= '<ul>';
            foreach ($uids as $uid) {
                $name = Sanitize::encodeStringForDisplay($names[$uid] ?? '');
                if ($key !== 'excused' && ($key !== 'none' || !empty($may['open']))) {
                    $name = '<a href="' . Sanitize::encodeStringForDisplay($viewUrl . '&uid=' . intval($uid))
                        . '">' . $name . '</a>';
                }
                $low = $key === 'finished' && isset($scores[$uid]) && $scores[$uid] < 60; // the line "may need help" is drawn at
                $out .= '<li>' . $name . ' <span class="stem-who-how' . ($low ? ' stem-low' : '') . '">'
                    . ($key === 'grade' ? '' : Sanitize::encodeStringForDisplay($detail[$uid] ?? '')) . '</span>';
                if ($behind) {
                    // buttons in a row with room for them, one menu on a phone
                    $row = ['uid' => $uid, 'name' => $names[$uid] ?? '', 'late' => []];
                    $time = empty($may['time']) ? '' : $may['time'] . '&uid=' . intval($uid);
                    $out .= '<span class="stem-help-do">' . stemHelpActions($GLOBALS['cid'], $row, !empty($may['message']), $time) . '</span>';
                } else if (!empty($when[$uid])) {
                    $out .= ' <span class="stem-who-when">' . sprintf(_('Turned in %s'), stemDate($when[$uid])) . '</span>';
                }
                $out .= '</li>';
            }
            $out .= '</ul>';
        }
        $out .= '</dd></div>';
    }
    return $out . '</dl>' . (array_filter($graded, fn($uid) => isset($scores[$uid]) && $scores[$uid] < 60)
        ? stemScoreKey(_('final score below 60%')) : '') . '</section>';
}

/** Open the teacher's compose page with these students checked. */
function stemMessageGroup($action, $uids, $words, $primary = false)
{
    $out = '<form method="post" action="' . Sanitize::encodeStringForDisplay($action) . '">';
    foreach ($uids as $uid) {
        $out .= '<input type="hidden" name="checked[]" value="' . intval($uid) . '">';
    }
    return $out . '<button type="submit"' . ($primary ? ' class="primary"' : '') . '>'
        . Sanitize::encodeStringForDisplay($words) . '</button></form>';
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

/** Work the roster checks for missing submissions. Use the same rules on the results page. */
function stemProgressWork($cid, $now, $only = null)
{
    global $DBH;
    [$shown, $courseEnd] = stemShownItems($cid, $now);
    if (count($shown) == 0) {
        return [];
    }
    $ph = Sanitize::generateQueryPlaceholders($shown);
    $stm = $DBH->prepare("SELECT a.id,a.startdate,a.enddate,a.ptsposs,a.reqscorejson,a.gbcategory
        FROM imas_assessments AS a JOIN imas_items AS i ON i.typeid=a.id AND i.itemtype='Assessment'
        WHERE a.courseid=? AND a.avail=1 AND a.cntingb=1 AND a.date_by_lti<>1 AND a.ver>1 AND i.id IN ($ph)"
        . ($only === null ? '' : ' AND a.id=?'));
    $stm->execute(array_merge([$cid], $shown, $only === null ? [] : [$only]));
    $off = stemUncountedCategories($cid);
    $assessments = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if (!isset($off[$row['gbcategory']])) {
            if ($row['enddate'] == 2000000000) {
                $row['enddate'] = $courseEnd;
            }
            $assessments[$row['id']] = $row;
        }
    }
    return $assessments;
}

/** The roster and both views of an assignment use the same cutoff for unfinished work. */
function stemProgressLate($item, $now, $extension = 0)
{
    return $item && $item['startdate'] <= $now && $item['reqscorejson'] === ''
        && max($item['enddate'], $extension) < $now;
}

/**
 * Each student's past-due work not finished and points on graded work. Only assignments that count in the
 * gradebook are looked at. Unscored, excused and not-yet-due work counts for nothing, and unfinished work
 * behind a prerequisite isn't called missing.
 * @return array uid => ['late'=>aid[] past due and not finished, 'begun'=>int of these were started,
 *                       'finished'=>int including work waiting for grading, 'got'=>float, 'poss'=>float,
 *                       'scored'=>int]; a key is left out when it is empty
 */
function stemTally($cid, $ungraded = null)
{
    global $DBH;
    $now = time();
    $assessments = stemProgressWork($cid, $now);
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
        if ($a['startdate'] > $now) {
            continue;
        }
        foreach ($groups[$aid]['finished'] as $uid) {
            $tally[$uid]['finished'] = ($tally[$uid]['finished'] ?? 0) + 1;
        }
        $graded = array_diff($groups[$aid]['finished'], $groups[$aid]['grade']);
        foreach (array_merge($groups[$aid]['started'], $groups[$aid]['none']) as $uid) {
            if (stemProgressLate($a, $now, $extended[$aid][$uid] ?? 0)) {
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
 *                    'begun'=>int were started), 'finished'=>int, 'scored'=>int, 'avg'=>?float]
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
                'finished' => $t['finished'] ?? 0, 'scored' => $scored, 'avg' => $avg];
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
    if ($row['missing'] > $row['begun']) {
        $why[] = sprintf(_('%d missing'), $row['missing'] - $row['begun']);
    }
    if ($row['begun'] > 0) {
        $why[] = sprintf(_('%d not finished'), $row['begun']);
    }
    $why[] = $row['finished'] === 1 ? _('1 regular assignment finished') : sprintf(_('%d regular assignments finished'), $row['finished']);
    if ($row['avg'] !== null && $row['avg'] < 60) {
        $why[] = _('low scores');
    }
    if ($row['scored'] == 0) {
        $why[] = _('no scores on finished work');
    }
    return $why;
}

/**
 * "Message" and "Give more time", the two things to do for a student who is behind
 * @param string $moreTime where "Give more time" goes, when not to the student's late work in the whole class
 */
function stemHelpActions($cid, $row, $canMessage, $moreTime = '')
{
    $does = [];
    if ($canMessage) {
        $does[] = ['../msgs/msglist.php?cid=' . intval($cid) . '&add=new&to=' . intval($row['uid']), _('Message')];
    }
    if ($moreTime === '' && count($row['late']) > 0) { // more time does nothing for work that is finished
        $moreTime = 'gradebook.php?cid=' . intval($cid) . '&massexception=1&uid=' . intval($row['uid'])
            . '&late=' . implode('-', array_map('intval', $row['late']));
    }
    if ($moreTime !== '') {
        $does[] = [$moreTime, _('Give more time')];
    }
    $out = '';
    foreach ($does as [$url, $words]) {
        $out .= '<a class="abutton" href="' . Sanitize::encodeStringForDisplay($url) . '">' . $words
            . '<span class="sr-only"> ' . Sanitize::encodeStringForDisplay($row['name']) . '</span></a>';
    }
    return $out;
}

/**
 * The students who may need help, one line each: the name opens the student's page, which has the rest to do for them.
 * Nothing when nobody is listed. It starts folded, so the class's work stays in sight; #need-help opens it.
 */
function stemHelpList($help, $cid)
{
    if (count($help) == 0) {
        return '';
    }
    $canMessage = stemMessageSetting($cid) < 4;
    $out = '<details id="need-help" class="stem-help noborder"><summary><h2>' . stemHelpCount(count($help)) . '</h2></summary><ul>';
    foreach ($help as $row) {
        $out .= '<li><p><a href="gradebook.php?cid=' . intval($cid) . '&amp;stu=' . intval($row['uid']) . '&amp;from=course">'
            . Sanitize::encodeStringForDisplay($row['name']) . '</a> <span>' . stemBits(stemHelpWhy($row)) . '</span></p>'
            . '<div class="stem-help-do">' . stemHelpActions($cid, $canMessage ? ['late' => []] + $row : $row, $canMessage) . '</div></li>';
    }
    return $out . '</ul><details class="stem-help-rule noborder"><summary>' . _('Why are they listed?') . '</summary><p>' . stemHelpRule()
        . '</p></details></details><script>if (location.hash === "#need-help") {'
        . ' document.getElementById("need-help").open = true; }</script>';
}

/** "2 students may need help" */
function stemHelpCount($n)
{
    return $n == 1 ? _('1 student may need help') : sprintf(_('%d students may need help'), $n);
}

/** What puts a student on that list */
function stemHelpRule()
{
    return _('Students appear here with at least two overdue assignments, or one if they have no scores on finished work. They also appear if they earned less than 60% of the points on finished, graded work.')
        . ' ' . _('This check covers visible assignments that count toward the grade. It excludes practice and extra credit. Finished work includes assignments waiting for a grade.')
        . ' ' . _('Students with more overdue assignments come first. Ties go by lower average, then by name.')
        . ' ' . _('The gradebook can include missing and unfinished work, so its percentage may differ.');
}

/**
 * The class page's confirmation after "Assign to students": what was assigned, when it is due, and the one
 * thing left to do in a class with no students.
 */
function stemAssignedNotice($cid, $aid, $items, $noStudents = false)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT a.name,a.itemorder,a.startdate,a.enddate,a.date_by_lti,i.id AS itemid FROM imas_assessments AS a
        JOIN imas_items AS i ON i.typeid=a.id AND i.itemtype=\'Assessment\' WHERE a.id=? AND a.courseid=? AND a.avail=1');
    $stm->execute([$aid, $cid]);
    $row = $stm->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        return '';
    }
    $name = '<strong>' . Sanitize::encodeStringForDisplay($row['name']) . '</strong>';
    $due = '';
    if ($row['date_by_lti'] == 0 && $row['enddate'] > 0) {
        // the app may have picked this date, so changing it is one press away
        $due = ($row['enddate'] < 2000000000 ? sprintf(_('Due %s.'), stemDate($row['enddate'])) : _('No due date.'))
            . ' <a class="stem-change-due" href="addassessment2.php?cid=' . (int) $cid . '&amp;id=' . (int) $aid . '">' . _('Change due date') . '</a>';
    }
    // Count the questions each student receives, including draws from pools.
    $count = stemQuestionCount($row['itemorder']);
    $summary = trim(sprintf(ngettext('%d question.', '%d questions.', $count), $count) . ' ' . $due);
    // The assignment is published even if nobody has joined the class yet.
    $said = $noStudents ? [sprintf(_('%s is ready and assigned to this class.'), $name), $summary,
        _('No students yet.') . ' ' . _('Students will see it once you add them.')]
        : [sprintf(_('%s is assigned.'), $name) . ' ' . $summary];
    if ($row['date_by_lti'] == 0 && $row['startdate'] > time()) {
        $said[] = sprintf(_('Students will first see it %s.'), stemDate($row['startdate']));
    }
    if (stemInClosedFolder($items, (int) $row['itemid'])) {
        $said[] = _('It is in a folder your students can’t open right now.');
    }
    $out = '<div class="stem-done" role="status">';
    foreach (array_filter($said) as $more) {
        $out .= '<p>' . $more . '</p>';
    }
    if ($noStudents) {
        $out .= stemSetupSaid([false, true, true])
            . '<p class="stem-done-next"><a class="abutton primary" href="addstudents.php?cid=' . (int) $cid . '">' . _('Add students') . '</a>'
            . ' <a href="addstudents.php?cid=' . (int) $cid . '#join">' . _('Class join link') . '</a></p>';
    }
    return $out . '</div>';
}

/**
 * The steps of stemSetupSteps in one row, on a page that has just finished one of them: which are done and which is next.
 * @param array $done true or false for each step
 */
function stemSetupSaid($done)
{
    $names = stemSetupNames();
    $finished = stemSetupNames(true);
    $next = array_search(false, $done, true);
    $out = '<ol class="stem-steps stem-steps-line" aria-label="' . _('Setting up this class') . '">';
    // A teacher may have made and assigned work before inviting anyone.
    foreach (array_merge(array_keys($done, true, true), array_keys($done, false, true)) as $position => $i) {
        $name = $done[$i] ? $finished[$i] : $names[$i];
        $out .= '<li' . ($done[$i] ? ' class="done"' : ($i === $next ? ' aria-current="step"' : '')) . '><span class="stem-step-mark" aria-hidden="true">'
            . ($i === $next && $position !== $i ? '&#8594;' : $position + 1) . '</span> <strong>' . $name . '</strong>' . ($done[$i] ? '<span class="sr-only"> ' . _('done') . '</span>' : '') . '</li>';
    }
    return $out . '</ol>';
}

function stemSetupNames($done = false)
{
    if ($done) {
        return [_('Students added'), _('Assignment made'), _('Assigned to the class')];
    }
    return [_('Add students'), _('Make an assignment'), _('Assign to the class')];
}

/**
 * The three things that make a class ready.
 * @return array keyed by setup order, completed first, with name, done, url, button and how
 */
function stemSetupSteps($cid, $students, $newAssignmentUrl)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT COUNT(*),SUM(avail>0),MAX(IF(avail=0,id,0)) FROM imas_assessments WHERE courseid=?');
    $stm->execute([$cid]);
    [$made, $shown, $draft] = $stm->fetch(PDO::FETCH_NUM);
    [$add, $make, $assign] = stemSetupNames();
    [$added, $created, $assigned] = stemSetupNames(true);
    $steps = [
        ['name' => $students > 0 ? $added : _('Class list'), 'done' => $students > 0,
            'url' => 'addstudents.php?cid=' . (int) $cid, 'button' => $add, 'how' => ''],
        ['name' => $made > 0 ? $created : $make, 'done' => $made > 0,
            'url' => $newAssignmentUrl, 'button' => _('New assignment'), 'how' => ''],
        ['name' => $shown > 0 ? $assigned : $assign, 'done' => $shown > 0,
            'url' => $draft > 0 ? 'addquestions2.php?cid=' . (int) $cid . '&aid=' . (int) $draft : '',
            'button' => _('Finish and assign'), 'how' => _('After step 2')],
    ];
    // Keep the original keys so an earlier task completed out of order never renumbers another step.
    return array_filter($steps, fn($s) => $s['done']) + array_filter($steps, fn($s) => !$s['done']);
}

/**
 * The setup steps as numbered rows. Each action lines up with its label. A step that is done has a tick.
 * @param string $root   path from the page to the course folder
 * @param string $filled ' primary' when that button may be the page's filled one
 * Later steps show their button too, or why they have none yet.
 */
function stemSetupRows($steps, $root, $filled = ' primary')
{
    $out = '<ol class="stem-setup-rows">';
    $current = true;
    foreach (array_keys($steps) as $position => $n) {
        $step = $steps[$n];
        $class = $step['done'] ? 'stem-step-done' : ($current ? 'stem-step-now" aria-current="step' : 'stem-step-later');
        $mark = $current && $n !== $position ? '&#8594;' : $n + 1;
        $out .= '<li class="' . $class . '"><span class="stem-step-mark" aria-hidden="true">' . ($step['done'] ? '&#10003;' : $mark) . '</span>';
        $out .= '<span class="stem-step-name">' . $step['name'] . ($step['done'] ? '<span class="sr-only"> ' . _('done') . '</span>' : '') . '</span>';
        if (!$step['done']) {
            $out .= $step['url'] === '' ? ' <span class="stem-step-said">' . $step['how'] . '</span>'
                : ' <a class="abutton' . ($current ? $filled : '') . '" href="' . Sanitize::encodeStringForDisplay($root . $step['url']) . '">' . $step['button'] . '</a>';
        }
        $out .= '</li>';
        $current = $current && $step['done'];
    }
    return $out . '</ol>';
}

/** Home and the class show the same count. Draw the bar only when there is progress to show. */
function stemSetupBar($did, $total)
{
    return $did === 0 ? '' : '<div class="stem-bar" aria-hidden="true"><span style="inline-size:' . round(100 * $did / $total) . '%"></span></div>';
}

/**
 * The setup steps on the class page, shown until all are done: one card with how far the class is and a row for each step.
 * @return string HTML, or '' when the class has students and an assignment they can see
 */
function stemSetupList($cid, $students, $newAssignmentUrl)
{
    $steps = stemSetupSteps($cid, $students, $newAssignmentUrl);
    $did = count(array_filter($steps, function ($step) { return $step['done']; }));
    if ($did == count($steps)) {
        return '';
    }
    return '<section id="class-setup" class="stem-setup' . ($students > 0 ? '' : ' stem-no-students') . '" aria-labelledby="class-setup-heading">'
        . '<div class="stem-setup-head"><h2 id="class-setup-heading">' . _('Get your class ready') . '</h2><p class="stem-setup-count">'
        . sprintf(_('%1$d of %2$d done'), $did, count($steps)) . '</p></div>'
        . stemSetupBar($did, count($steps))
        . stemSetupRows($steps, '') . '</section>';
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
