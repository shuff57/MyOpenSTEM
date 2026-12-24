<?php
// How this site writes a date, a percent and a score, the same on every page. init.php loads it, so pages for
// people who are not signed in have it too. javascript/stemwords.js writes scores the same way in the browser.

/** date() in the user's time zone. Where nobody is signed in there is none to know, so it is the server's. */
function tzdate($string, $time)
{
    global $tzoffset, $tzname;
    $time = intval($time);
    if ($tzname != '' || $tzoffset === null) {
        return date($string, $time);
    }
    $serveroffset = date('Z') + intval(floor($tzoffset * 60));
    return date($string, intval($time - $serveroffset));
}

/**
 * "Fri, Dec 25", "Fri, Dec 25, 10:00 am", "Fri, Dec 25, 2026". The time is left out when it is 11:59 pm, the
 * end of the day, and the year when it is this one. The spaces don't break, so a date stays on one line.
 */
function stemDate($time, $now = null)
{
    $clock = tzdate('g:i a', $time);
    return stemDay($time, $now) . ($clock === '11:59 pm' ? '' : stemOneLine(', ' . $clock));
}

/**
 * When things in a class open and are due unless someone says otherwise, in minutes after midnight.
 * imas_courses.deftime holds both. 600, or the 106000600 that class settings used to save for it, is the value
 * a class is created with, which nobody chose: those are due at the end of the day.
 * @return array [opens, due]
 */
function stemCourseTimes($stored)
{
    $stored = (int) $stored;
    if (in_array($stored, [600, 106000600], true) && !isset($GLOBALS['CFG']['CPS']['deftime'])) {
        return [600, 1439];
    }
    $due = $stored % 10000;
    return [$stored > 10000 ? intdiv($stored, 10000) % 10000 : $due, $due];
}

/**
 * The time of day this class's newest assignment is due, so a teacher sets it once. A class with a time of its own in
 * its settings keeps that. An end date stamped to the second says nothing, and neither does 10:00 am unless a teacher
 * picked it (stemNoteDueTime): every assignment used to start with it.
 * @return int|null minutes after midnight
 */
function stemLastDueTime($cid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT deftime,jsondata FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    [$stored, $notes] = $stm->fetch(PDO::FETCH_NUM) ?: [0, ''];
    if (stemCourseTimes($stored) !== [600, 1439]) {
        return null;
    }
    $stm = $DBH->prepare('SELECT enddate FROM imas_assessments WHERE courseid=? AND date_by_lti=0
        AND enddate>0 AND enddate<2000000000 ORDER BY id DESC LIMIT 1');
    $stm->execute([$cid]);
    $end = (int) $stm->fetchColumn(0);
    if ($end === 0 || $end % 60 !== 0) {
        return null;
    }
    $minutes = stemMinutes($end);
    return $minutes === 600 && empty(json_decode((string) $notes, true)['dueAtTen']) ? null : $minutes;
}

/** The time of day, in minutes after midnight */
function stemMinutes($time)
{
    return 60 * (int) tzdate('G', $time) + (int) tzdate('i', $time);
}

/**
 * A teacher saved a due date: remembers for the class that 10:00 am is a time someone picked, if this one was.
 * @param int|null $before the due date it replaces, null for a new assignment
 */
function stemNoteDueTime($cid, $before, $due)
{
    global $DBH;
    if ($due <= 0 || $due >= 2000000000 || stemMinutes($due) !== 600 || ($before !== null && stemMinutes($before) === 600)) {
        return;
    }
    $stm = $DBH->prepare('SELECT jsondata FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    $notes = json_decode((string) $stm->fetchColumn(0), true) ?: [];
    if (empty($notes['dueAtTen'])) {
        $notes['dueAtTen'] = 1;
        $DBH->prepare('UPDATE imas_courses SET jsondata=? WHERE id=?')->execute([json_encode($notes), $cid]);
    }
}

/** The day alone, for something that has no time worth reading: "Fri, Dec 25" */
function stemDay($time, $now = null)
{
    $year = tzdate('Y', $time) === tzdate('Y', $now ?? time()) ? '' : ', Y';
    return stemOneLine(tzdate('D, M j' . $year, $time));
}

/** The same as stemDate, with how soon it is for the coming week: "Fri, Dec 25 (in 2 days)". For students. */
function stemDateSoon($time, $now = null)
{
    $now = $now ?? time();
    $days = (int) round((strtotime(tzdate('Y-m-d', $time)) - strtotime(tzdate('Y-m-d', $now))) / 86400);
    if ($days < 0 || $days > 6 || $time < $now) {
        return stemDate($time, $now);
    }
    $soon = $days === 0 ? _('today') : ($days === 1 ? _('tomorrow') : sprintf(_('in %d days'), $days));
    return stemDate($time, $now) . ' ' . stemOneLine('(' . $soon . ')');
}

/** Keeps a few words on one line */
function stemOneLine($words)
{
    return str_replace(' ', "\u{A0}", $words);
}

/** "Due Fri, Dec 25 · 4 questions": on a narrow screen it breaks between the parts, not inside one. A named part gets its name as a class. */
function stemBits($parts)
{
    return implode(' · ', array_map(function ($part, $class) {
        return '<span class="stem-bit' . (is_string($class) ? ' ' . $class : '') . '">' . Sanitize::encodeStringForDisplay($part) . '</span>';
    }, $parts, array_keys($parts)));
}

/**
 * "80%", a whole number. A percent is never rounded up to 100, to a multiple of 5 (where grade lines and
 * colors sit) or to one of $marks (a pass mark, in percent), so 59.6% reads 59% and not a pass.
 */
function stemPercent($got, $possible = 100, $marks = [])
{
    $exact = $possible > 0 ? round(100 * $got / $possible, 6) : 0;
    $whole = (int) round($exact);
    foreach (array_merge([5 * ceil($exact / 5)], $marks) as $mark) {
        if ($exact < $mark && $mark <= $whole) {
            $whole = (int) floor($exact);
        }
    }
    return $whole . '%';
}

/** "40 of 50 (80%)", with at most 3 decimals in the points */
function stemScore($got, $possible, $marks = [])
{
    if ($possible <= 0) {
        return sprintf(_('%s points'), round((float) $got, 3));
    }
    return sprintf(_('%1$s of %2$s (%3$s)'), round((float) $got, 3), round((float) $possible, 3), stemPercent($got, $possible, $marks));
}

/** A few quiet words beside or under a score that say how it stands. $words is HTML-safe. */
function stemNote($words, $class = '')
{
    return ' <span class="stem-note' . ($class === '' ? '' : ' ' . $class) . '">' . $words . '</span>';
}

/**
 * The words for the state the gradebook keeps with a score.
 * @param int    $state    1 no credit, 2 in progress, 4 practice, 5 not turned in, 6 nothing turned in, 7 not released
 * @param string $answered "3 of 5 answered", when only part of the work is done
 */
function stemScoreNote($state, $answered = '')
{
    $words = [
        1 => stemNote(_('no credit'), 'stem-nc'),
        2 => $answered === '' ? stemNote(_('in progress')) : '',
        4 => stemNote(_('practice')),
        5 => stemNote(_('not turned in')),
        6 => stemNote(_('nothing turned in')),
        7 => stemNote(_('not released yet')),
    ];
    return ($words[$state] ?? '') . ($answered === '' ? '' : stemNote($answered, 'stem-part'));
}

/** What an exception did: 1 is a date of the student's own, more is one plus the LatePasses used */
function stemExceptionNote($kind)
{
    if ($kind <= 1) {
        return stemNote(_('own due date'));
    }
    return stemNote(sprintf(ngettext('%d LatePass used', '%d LatePasses used', $kind - 1), $kind - 1));
}

/** The small speech bubble that says the teacher wrote feedback. $label '' leaves it to the words beside it. */
function stemFeedbackSign($label = null)
{
    $label = Sanitize::encodeStringForDisplay($label ?? _('has feedback'));
    return ' <span class="stem-feedback-sign"' . ($label === '' ? '' : ' title="' . $label . '"') . '>'
        . '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" aria-hidden="true" focusable="false"><path d="M2.5 2.5h11v8h-6l-3 3v-3h-2z"/></svg>'
        . ($label === '' ? '' : '<span class="sr-only">' . $label . '</span>') . '</span>';
}
