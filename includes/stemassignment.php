<?php
// What a teacher's pages about one assignment share: its name with Preview and More, the line that says how it
// stands, and the Questions, Settings and Results tabs. A draft has the steps of a new assignment in place of the tabs.

require_once __DIR__ . '/stemprogress.php';

/**
 * The head of the Results, Questions and Settings pages, the same on all three.
 * @param array  $row  the assignment: name, avail, startdate, enddate, date_by_lti, ver, submitby, password, ptsposs
 * @param string $here 'questions', 'settings' or 'results'
 * @param array  $o    'taken' => students have started, 'empty' => it has no questions yet,
 *                     'leave' => an attribute for the links, on a page that may hold unsaved work,
 *                     'change' => where "Change" goes ('' leaves it out),
 *                     'instructions' => true on the page that has the list instructions go in,
 *                     'points' => HTML for the points where the page counts them itself, 'panel' => HTML at the end of More
 */
function stemAssignmentHead($cid, $aid, $row, $here, $o = [])
{
    global $CFG, $imasroot;
    $at = 'cid=' . (int) $cid . '&amp;aid=' . (int) $aid;
    $new = $row['ver'] > 1;
    $leave = $o['leave'] ?? '';
    $draft = $row['avail'] == 0 && $new && empty($o['taken']);
    $filled = '<%s class="%s stem-when-filled"' . (empty($o['empty']) ? '' : ' hidden') . '%s';
    $preview = ' href="' . ($new ? "$imasroot/assess2/?$at" : "$imasroot/assessment/showtest.php?cid=" . (int) $cid . '&amp;id=' . (int) $aid)
        . '"' . $leave . '>' . _('Preview as a student') . '</a>';

    // what is for the students, what is for the questions, and the pages that newer ones have taken the place of
    $students = $questions = $old = [];
    if (($row['password'] ?? '') !== '') {
        $students[] = ['assessonetime.php', _('One-time passwords')];
    }
    $students[] = ['assessendmsg.php', _('Messages at the end')];
    if ($new && $row['submitby'] == 'by_assessment') {
        $students[] = ['autoexcuse.php', _('Excuse by score')];
    }
    if ($new) {
        $questions[] = ['stemstudio.php', _('Assignment studio')];
    }
    $questions[] = ['categorize.php', _('Sort questions into categories')];
    $questions[] = ['findquestion.php', _('Find a question in this class')];
    if (empty($o['taken'])) {
        $questions[] = ['moddataset.php', _('Open advanced question editor')];
    }
    $old[] = ['addquestions.php', _('Use the old question page')];
    $old[] = [isset($CFG['GEN']['pandocserver']) || ($CFG['GEN']['pandocwasm'] ?? true) !== false ? 'printlayoutword.php' : 'printlayoutbare.php', _('Classic print layout')];
    $links = function ($tools) use ($at, $leave) {
        return implode('', array_map(function ($tool) use ($at, $leave) {
            return '<li><a href="' . $tool[0] . '?' . $at . '&amp;from=addq2"' . $leave . '>' . $tool[1] . '</a></li>';
        }, $tools));
    };

    $steps = $draft && $here !== 'results';
    $first = $settings = '';
    if ($steps && $here !== 'settings') { // no tab leads there until it is assigned
        $settings = '<li><a href="addassessment2.php?cid=' . (int) $cid . '&amp;id=' . (int) $aid . '&amp;from=addq2"' . $leave . '>' . _('Settings') . '</a></li>';
    }
    if (!empty($o['instructions'])) {
        $first .= '<li><button type="button" class="linkbutton" id="add-text-button" onclick="this.closest(\'details\').open = false; addtextsegment()">' . _('Add instructions') . '</button></li>';
    }
    $groups = ($settings === '' ? [] : [_('This assignment') => $settings]) + [
        _('Students') => sprintf($filled, 'li', 'stem-phone-only', '><a' . $preview . '</li>') . $links($students)
            // wipes students' work, so it comes last
            . (empty($o['taken']) ? '' : '<li><a class="stem-danger-link" href="addquestions2.php?' . $at . '&amp;clearattempts=ask"' . $leave . '>'
                . _('Clear every student’s answers') . '</a></li>'),
        _('Questions') => $first . $links($questions),
        _('Old tools') => $links($old),
    ];
    $out = '<div class="pagetitle stem-title-row"><h1 id="assignment-title">' . Sanitize::encodeStringForDisplay($row['name'])
        . '</h1><div class="stem-title-actions stem-beside">' . sprintf($filled, 'a', 'abutton stem-wide-only', $preview)
        . '<details class="stem-menu-button noborder"><summary>' . stemMoreDots(_('More tools for this assignment'))
        . '</summary><div class="stem-tool-panel"><nav class="stem-tool-groups" aria-label="' . _('More tools') . '">';
    foreach ($groups as $heading => $items) {
        $out .= '<div><h2>' . $heading . '</h2><ul>' . $items . '</ul></div>';
    }
    $out .= '</nav>' . ($o['panel'] ?? '') . '</div></details></div></div>';

    // the Results page says how many have finished beside its bar
    return $out . '<p class="stem-state">' . stemAssignmentState($cid, $aid, $row, $draft, $o + ['counted' => $here === 'results' && $new]) . '</p>'
        . ($steps ? stemAssignmentSteps($here === 'questions' ? 1 : 0, $cid, $aid, empty($o['empty']), $leave)
            : stemAssignmentTabs($cid, $aid, $new, $here, !$draft, $leave, !empty($o['taken'])));
}

/**
 * The three pages about an assignment, one press apart: Results first once students have started, the questions before that.
 * Results is there but asleep while no student can have any.
 */
function stemAssignmentTabs($cid, $aid, $newPlayer, $here, $results = true, $leave = '', $started = false)
{
    $at = 'cid=' . (int) $cid . '&amp;aid=' . (int) $aid;
    $tabs = [
        'questions' => [_('Questions'), 'addquestions' . ($newPlayer ? '2' : '') . '.php?' . $at],
        'settings' => [_('Settings'), 'addassessment' . ($newPlayer ? '2' : '') . '.php?cid=' . (int) $cid . '&amp;id=' . (int) $aid],
        'results' => [_('Results'), 'isolateassessgrade.php?' . $at],
    ];
    if ($started && $results) {
        $tabs = ['results' => $tabs['results']] + $tabs;
    }
    $out = '<nav class="stem-tabs" aria-label="' . _('This assignment') . '"><ul>';
    foreach ($tabs as $key => [$words, $url]) {
        $out .= $key === 'results' && !$results
            ? '<li><span aria-disabled="true" title="' . _('Opens once it is assigned') . '">' . $words . '</span></li>'
            : '<li><a href="' . $url . '"' . ($key === $here ? ' aria-current="page"' : $leave) . '>' . $words . '</a></li>';
    }
    return $out . '</ul></nav>';
}

/** The two ways to read an assignment's results; $question is the address of the page that goes by question. */
function stemResultsSwitch($cid, $aid, $question, $byQuestion = false)
{
    $ways = [
        [_('By student'), 'isolateassessgrade.php?cid=' . (int) $cid . '&amp;aid=' . (int) $aid, !$byQuestion],
        [_('By question'), $question . '?cid=' . (int) $cid . '&amp;aid=' . (int) $aid, $byQuestion],
    ];
    $out = '<nav class="stem-switch" aria-label="' . _('Show results') . '">';
    foreach ($ways as [$words, $url, $here]) {
        $out .= '<a href="' . $url . '"' . ($here ? ' aria-current="page"' : '') . '>' . $words . '</a> ';
    }
    return $out . '</nav>';
}

/** What marks work nobody has been given yet, the same on its own pages and in the class. HTML. */
function stemDraftTag()
{
    return '<span class="stem-tag stem-draft">' . _('Draft, students can’t see it yet') . '</span>';
}

/** "Open · Due Fri, Dec 25, 11:59 PM · 40 points · 4 of 8 finished · Change due date". HTML. */
function stemAssignmentState($cid, $aid, $row, $draft = false, $o = [])
{
    $now = time();
    $bits = [];
    $shown = $row['avail'] > 0;
    $dated = $row['date_by_lti'] == 0 && $row['avail'] < 2 && $row['enddate'] > 0;
    $past = false; // said once, with its date
    if (!$shown) {
        $bits[] = $draft ? stemDraftTag() : '<strong>' . _('Hidden from students') . '</strong>';
    } elseif ($row['avail'] == 1 && $row['startdate'] > $now) {
        $bits[] = '<strong>' . sprintf(_('Opens %s'), stemDate($row['startdate'])) . '</strong>';
    } elseif ($row['avail'] == 1 && $row['enddate'] <= $now) {
        $bits[] = '<strong>' . ($dated ? sprintf(_('Was due %s'), stemDate($row['enddate'])) : _('Past due')) . '</strong>';
        $past = $dated;
    } else {
        $bits[] = '<strong>' . _('Open') . '</strong>';
    }
    if ($dated && !$past) {
        $bits[] = $row['enddate'] >= 2000000000 ? _('No due date')
            : sprintf($row['enddate'] > $now ? _('Due %s') : _('Was due %s'), stemDate($row['enddate']));
    }
    if (isset($o['points'])) {
        $bits['stem-when-filled'] = $o['points'];
    } elseif ($row['ptsposs'] > 0) {
        $bits[] = $row['ptsposs'] == 1 ? _('1 point') : sprintf(_('%s points'), $row['ptsposs'] + 0);
    }
    if (!$draft && $row['ver'] > 1 && empty($o['counted'])) { // also when it was hidden after students started
        $groups = stemGroups($cid, [$aid], stemRoster($cid))[$aid] ?? null;
        if ($groups && stemGroupSize($groups) > 0) {
            $bits[] = stemFinishedWords($groups);
        }
    }
    if ($dated && ($o['change'] ?? '') !== '') {
        $bits[] = '<a class="stem-change" href="' . $o['change'] . '">' . _('Change due date') . '</a>';
    }
    return stemBits($bits, true);
}

/**
 * The three steps of a new assignment, the same on each of its pages; $now is the one the teacher is on, from 0.
 * The questions page moves it on as questions are added (stemArrange in course/addquestions2.php).
 * @param int  $aid    0 while it has not been made, when no step leads anywhere yet
 * @param bool $filled it has questions
 */
function stemAssignmentSteps($now, $cid = 0, $aid = 0, $filled = false, $leave = '')
{
    $at = 'cid=' . (int) $cid;
    $steps = [
        // The first page covers the name, type and due date. A completed step links back to the name field.
        [$now === 0 ? _('Details') : _('Name'), 'addassessment2.php?' . $at . '&amp;id=' . (int) $aid . '&amp;from=addq2'],
        [_('Questions'), 'addquestions2.php?' . $at . '&amp;aid=' . (int) $aid],
        [_('Assign'), ''], // the questions page has the form for it once there is something to assign
    ];
    $out = '<nav class="stem-steps-line" aria-label="' . _('Steps') . '"><ol class="stem-steps">';
    foreach ($steps as $i => [$words, $url]) {
        $done = $i < $now || ($i === 1 && $filled && $i !== $now);
        $out .= '<li' . ($done ? ' class="done"' : ($i === $now ? ' aria-current="step"' : '')) . '><span class="stem-step-mark" aria-hidden="true">'
            . ($i + 1) . '</span> <a' . ($aid === 0 || $i === $now || $url === '' ? '' : ' href="' . $url . '"' . $leave) . '><strong>' . $words . '</strong></a>'
            . ($i === 1 && $aid > 0 ? ' <span data-stem-picked></span>' : '') . '<span class="sr-only stem-step-is-done"' . ($done ? '' : ' hidden') . '> ' . _('done') . '</span></li>';
    }
    return $out . '</ol></nav>';
}
