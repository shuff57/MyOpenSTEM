<?php
// How this site writes a date, a percent and a score, the same on every page. validate.php loads it.
// javascript/stemwords.js writes scores the same way in the browser.

/**
 * "Fri, Dec 25", "Fri, Dec 25, 10:00 am", "Fri, Dec 25, 2026". The time is left out when it is 11:59 pm, the
 * end of the day, and the year when it is this one. The spaces don't break, so a date stays on one line.
 */
function stemDate($time, $now = null)
{
    $clock = tzdate('g:i a', $time);
    return stemDay($time, $now) . ($clock === '11:59 pm' ? '' : stemOneLine(', ' . $clock));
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

/** "Due Fri, Dec 25 · Not started": on a narrow screen it breaks between the parts, not inside one */
function stemBits($parts)
{
    return implode(' · ', array_map(function ($part) {
        return '<span class="stem-bit">' . Sanitize::encodeStringForDisplay($part) . '</span>';
    }, $parts));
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

/** "40 of 50 (80%)" */
function stemScore($got, $possible, $marks = [])
{
    if ($possible <= 0) {
        return sprintf(_('%s points'), (float) $got);
    }
    return sprintf(_('%1$s of %2$s (%3$s)'), (float) $got, (float) $possible, stemPercent($got, $possible, $marks));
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
        . '<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M2.5 2.5h11v8h-6l-3 3v-3h-2z"/></svg>'
        . ($label === '' ? '' : '<span class="sr-only">' . $label . '</span>') . '</span>';
}
