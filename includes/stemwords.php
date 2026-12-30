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
 * "Fri, Dec 25, 11:59 PM", "Wed, Aug 4, 2027, 10:00 AM". The year is left out inside the school year it is now.
 * The spaces don't break, so a date stays on one line.
 */
function stemDate($time, $now = null)
{
    return stemDay($time, $now) . stemOneLine(', ' . tzdate('g:i A', $time));
}

/** The day, with its time of day on hover and for a screen reader: for a table with a date in every row. HTML. */
function stemDayTimed($time, $now = null)
{
    return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $time) . '" title="' . stemDate($time, $now) . '">' . stemDay($time, $now)
        . '<span class="sr-only">' . stemOneLine(', ' . tzdate('g:i A', $time)) . '</span></time>';
}

/** The year a school year starts in: one runs from July to June */
function stemSchoolYear($time)
{
    return (int) tzdate('Y', $time) - ((int) tzdate('n', $time) < 7 ? 1 : 0);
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

/** The same distinction as on the teacher's assignment page. Older assessments have other modes. */
function stemWorkKind($line)
{
    if ($line['ver'] <= 1 || !isset($line['submitby'])) {
        return '';
    }
    if (($line['displaymethod'] ?? '') === 'drill') {
        return _('Drill');
    }
    return $line['submitby'] === 'by_assessment' ? _('Quiz') : _('Homework');
}

/** The day alone, for something that has no time worth reading: "Fri, Dec 25" */
function stemDay($time, $now = null)
{
    $year = stemSchoolYear($time) === stemSchoolYear($now ?? time()) ? '' : ', Y';
    return stemOneLine(tzdate('D, M j' . $year, $time));
}

/** "today", "yesterday" or "8 days ago", with the day and time to point at. HTML. */
function stemDaysAgo($time)
{
    $days = (int) round((strtotime(tzdate('Y-m-d', time())) - strtotime(tzdate('Y-m-d', $time))) / 86400);
    return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $time) . '" title="' . stemDate($time) . '">'
        . ($days <= 0 ? _('today') : ($days === 1 ? _('yesterday') : sprintf(_('%d days ago'), $days))) . '</time>';
}

/** A date in a row of a list: the end of the day, as most are, needs no time said. "Fri, Dec 25", "Fri, Dec 25, 10:00 AM". */
function stemDateShort($time, $now = null)
{
    return stemMinutes($time) === 1439 ? stemDay($time, $now) : stemDate($time, $now);
}

/**
 * The same as stemDate, with how soon it is for the coming week: "Fri, Dec 25, 11:59 PM (in 2 days)". For students.
 * @param bool $short for a row of a list, as stemDateShort
 */
function stemDateSoon($time, $now = null, $short = false)
{
    $now = $now ?? time();
    $days = (int) round((strtotime(tzdate('Y-m-d', $time)) - strtotime(tzdate('Y-m-d', $now))) / 86400);
    $date = $short ? stemDateShort($time, $now) : stemDate($time, $now);
    if ($days < 0 || $days > 6 || $time < $now) {
        return $date;
    }
    $soon = $days === 0 ? _('today') : ($days === 1 ? _('tomorrow') : sprintf(_('in %d days'), $days));
    return $date . ' ' . stemOneLine('(' . $soon . ')');
}

/** Keeps a few words on one line */
function stemOneLine($words)
{
    return str_replace(' ', "\u{A0}", $words);
}

/**
 * "Due Fri, Dec 25, 11:59 PM · 4 questions": on a narrow screen it breaks between the parts, not inside one, and no dot
 * is left at the end or the start of a line. A named part gets its name as a class.
 * @param bool $html the parts are HTML already
 */
function stemBits($parts, $html = false)
{
    $out = '';
    foreach ($parts as $class => $part) {
        $out .= '<span class="stem-bit' . (is_string($class) ? ' ' . $class : '') . '">'
            . ($out === '' ? '' : '<span class="stem-dot"> · </span>') . ($html ? $part : Sanitize::encodeStringForDisplay($part)) . '</span>';
    }
    return '<span class="stem-bits">' . $out . '</span>';
}

/** "Whitfield,&nbsp;Sam", as the gradebook keeps it, the way people say it: "Sam Whitfield". Lists stay in order of the last name. */
function stemFirstLast($name)
{
    $parts = preg_split('/,(?:&nbsp;|\s)*/u', $name, 2);
    return count($parts) == 2 && $parts[1] !== '' ? $parts[1] . ' ' . $parts[0] : $name;
}

/**
 * A name in a list that is in order of the last name, which is the bold part: "Sam <b>Whitfield</b>". HTML.
 * @param string $name as stemFirstLast takes it
 */
function stemNameByLast($name)
{
    $parts = preg_split('/,(?:&nbsp;|\s)*/u', $name, 2);
    return '<span class="pii-full-name">' . (count($parts) == 2 && $parts[1] !== ''
        ? Sanitize::encodeStringForDisplay($parts[1]) . ' <b>' . Sanitize::encodeStringForDisplay($parts[0]) . '</b>'
        : Sanitize::encodeStringForDisplay($name)) . '</span>';
}

/** "Dec 25", for a heading over a narrow column */
function stemDayNarrow($time)
{
    return stemOneLine(tzdate('M j', $time));
}

/** The three dots of every menu that holds the rest, a page's or a row's; $words say in full what they open. HTML. */
function stemMoreDots($words)
{
    return '<span class="stem-item-options" aria-hidden="true" title="' . _('More') . '">&#8943;</span><span class="sr-only">'
        . Sanitize::encodeStringForDisplay($words) . '</span>';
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

/** The check before the name of something finished; the words near it say so too */
function stemDoneMark()
{
    return '<span class="stem-done-mark stem-done-row" aria-hidden="true"></span>';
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
    $label = Sanitize::encodeStringForDisplay($label ?? _('Has a comment'));
    return ' <span class="stem-feedback-sign"' . ($label === '' ? '' : ' title="' . $label . '"') . '>'
        . '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" aria-hidden="true" focusable="false"><path d="M2.5 2.5h11v8h-6l-3 3v-3h-2z"/></svg>'
        . ($label === '' ? '' : '<span class="sr-only">' . $label . '</span>') . '</span>';
}

/**
 * The save bar at the foot of a form (javascript/stem-save-bar.js): it says from the start whether anything is unsaved.
 * $button is the attributes of its button, $watch a selector for what it watches where that is not the form around it,
 * $skip one for boxes that only pick rows and are nothing to save.
 */
function stemSaveBar($save = null, $button = 'type="submit"', $watch = '', $skip = '')
{
    return '<div class="stem-bottom-bar stem-save-bar" data-watch="' . $watch . '" data-skip="' . htmlspecialchars($skip) . '"' . stemSaveWords()
        . '><span class="stem-save-said" role="status">' . _('No changes yet') . '</span> <button class="primary stem-at-rest" ' . $button . '>'
        . ($save ?? _('Save')) . '</button></div><script src="' . $GLOBALS['staticroot'] . '/javascript/stem-save-bar.js?v=122910" defer></script>';
}

/** What a save bar says of each state, starting at rest: attributes for a bar, also one whose page keeps count itself. */
function stemSaveWords()
{
    $says = ['rest' => _('No changes yet'), 'changed' => _('Changes not saved'), 'saving' => _('Saving…'), 'saved' => '✓ ' . _('Saved'),
        'failed' => _('Not saved. Please try again.'), 'offline' => _('Not saved. Check your connection, then try again.')];
    $html = ' data-state="rest"';
    foreach ($says as $state => $words) {
        $html .= ' data-' . $state . '="' . $words . '"';
    }
    return $html . stemSignedOutWords();
}

/** What a save bar says when the sign-in has run out: attributes for the bar. */
function stemSignedOutWords()
{
    return ' data-signedout="' . _('Not saved. You are signed out.') . '" data-signin="' . _('Sign in, then save again') . '"';
}

/** What to call a text on the class page: its title or, where the title is hidden, how it starts. */
function stemTextName($title, $text)
{
    if ($title !== '##hidden##') {
        return $title;
    }
    require_once __DIR__ . '/stemprogress.php';
    $start = stemAnswerStart((string) $text);
    return $start === '' ? _('Text without a title') : $start;
}

/** What the first page after signing in is called, in the header and in the line above a title: a student's is the to-do list. */
function stemHomeName()
{
    return ($GLOBALS['myrights'] ?? 0) > 10 ? _('My classes') : _('Home');
}
