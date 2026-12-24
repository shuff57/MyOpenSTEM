<?php
// What a teacher's pages about one assignment share: the Questions, Settings and Results tabs, the line that says
// how the assignment stands, and the steps of a new one.

require_once __DIR__ . '/stemprogress.php';

/**
 * The three pages about an assignment, one press apart.
 * @param string $here    'questions', 'settings' or 'results'
 * @param bool   $results false while no student can have any
 * @param string $leave   an attribute for the links, for a page that may hold unsaved work
 */
function stemAssignmentTabs($cid, $aid, $newPlayer, $here, $results = true, $leave = '')
{
    $at = 'cid=' . (int) $cid . '&amp;aid=' . (int) $aid;
    $tabs = [
        'questions' => [_('Questions'), 'addquestions' . ($newPlayer ? '2' : '') . '.php?' . $at],
        'settings' => [_('Settings'), 'addassessment' . ($newPlayer ? '2' : '') . '.php?cid=' . (int) $cid . '&amp;id=' . (int) $aid],
        'results' => [_('Results'), 'isolateassessgrade.php?' . $at],
    ];
    if (!$results) {
        unset($tabs['results']);
    }
    $out = '<nav class="stem-tabs" aria-label="' . _('This assignment') . '"><ul>';
    foreach ($tabs as $key => [$words, $url]) {
        $out .= '<li><a href="' . $url . '"' . ($key === $here ? ' aria-current="page"' : $leave) . '>' . $words . '</a></li>';
    }
    return $out . '</ul></nav>';
}

/**
 * "Open · Due Fri, Dec 25 · Change · 4 of 8 finished", without the points: the questions page counts those itself.
 * @param array  $row    avail, startdate, enddate, date_by_lti, ver
 * @param string $change where "Change" goes; '' leaves it out
 */
function stemAssignmentState($cid, $aid, $row, $change = '', $draft = false)
{
    $now = time();
    $bits = [];
    $dates = $row['date_by_lti'] == 0;
    $shown = $row['avail'] > 0;
    if (!$shown) {
        $bits[] = '<strong>' . ($draft ? _('Draft, only you can see it') : _('Hidden from students')) . '</strong>';
    } elseif ($row['avail'] == 1 && $row['startdate'] > $now) {
        $bits[] = '<strong>' . sprintf(_('Opens %s'), stemDate($row['startdate'])) . '</strong>';
    } else {
        $bits[] = '<strong>' . ($row['avail'] == 1 && $row['enddate'] <= $now ? _('Past due') : _('Open')) . '</strong>';
    }
    if ($dates && $row['avail'] < 2 && $row['enddate'] > 0) {
        $due = $row['enddate'] >= 2000000000 ? _('No due date')
            : sprintf($row['enddate'] > $now ? _('Due %s') : _('Was due %s'), stemDate($row['enddate']));
        $bits[] = $due . ($change === '' ? '' : ' · <a class="stem-change" href="' . $change . '">' . _('Change')
            . '<span class="sr-only"> ' . _('the due date') . '</span></a>');
    }
    if ($shown && $row['ver'] > 1) {
        $groups = stemGroups($cid, [$aid], stemRoster($cid))[$aid] ?? null;
        if ($groups && stemGroupSize($groups) > 0) {
            $bits[] = stemFinishedWords($groups);
        }
    }
    return implode('&nbsp;· ', array_map(function ($bit) {
        return '<span class="stem-bit">' . $bit . '</span>';
    }, $bits));
}

/** The four steps of a new assignment; $now is the step the teacher is on, from 0 */
function stemAssignmentSteps($now)
{
    $steps = [_('Name it'), _('Pick questions'), _('Check the due date'), _('Assign to students')];
    $out = '<ol class="stem-steps" aria-label="' . _('Steps') . '">';
    foreach ($steps as $i => $words) {
        $out .= '<li' . ($i < $now ? ' class="done"' : ($i === $now ? ' aria-current="step"' : '')) . '><span class="stem-step-count">'
            . sprintf(_('Step %1$d of %2$d:'), $i + 1, count($steps)) . ' </span><strong>' . $words . '</strong></li>';
    }
    return $out . '</ol>';
}
