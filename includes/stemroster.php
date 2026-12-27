<?php
// The pieces of the class roster, course/listusers.php: what each student is missing, their grade and their menu.

require_once __DIR__ . '/stemprogress.php';
require_once __DIR__ . '/stemclasstools.php';

/**
 * Each student's total, by the same sums and the same "what counts" choice as the gradebook's total column.
 * course/gbtable2.php must be loaded, and $catfilter, $secfilter, $hidelocked and $canviewall set.
 * @return array uid => percent, not rounded; a student with nothing to total is left out
 */
function stemRosterGrades($cid)
{
    $show = gbmodeGet(loadGbMode($cid), 'availshow');
    if ($show == 1 && empty($_SESSION[$cid . 'gbchosen'])) {
        $show = 3; // the gradebook's own start: work not due and not started is left out
    } else if ($show == 4) {
        $show = 1;
    }
    $grades = [];
    foreach (array_slice(gbtable(), 1) as $row) {
        $uid = $row[4][0] ?? 0;
        if ($uid > 0 && ($row[3][4 + $show] ?? 0) > 0) {
            $grades[$uid] = [$row[3][$show], $row[3][4 + $show]];
        }
    }
    return $grades;
}

/** "More" on the title row: the roster's own tools, the other ways to add students, and what the list shows */
function stemRosterMore($cid, $rmode, $loginprompt, $hasPictures)
{
    global $CFG, $myrights, $imasroot;
    $q = '?cid=' . intval($cid);
    $tools = [];
    if (LeftHandDevAuth::accessRequestsEnabled($CFG)) {
        $tools[] = ['studentaccess.php' . $q, _('Student access requests')];
    }
    $tools[] = ['logingrid.php' . $q, _('Sign-in grid')];
    $tools[] = ['listusers.php' . $q . '&assigncode=1', _('Sections and codes')];
    $tools[] = ['latepasses.php' . $q, _('Manage LatePasses')];
    if (!empty($CFG['GEN']['allowinstraddtutors'])) {
        $tools[] = ['managetutors.php' . $q, _('Manage tutors')];
    }
    $tools['stem-phone-only stem-roster-pick'] = ['#myTable', _('Select students')]; // a wider screen has the tick boxes
    $groups = [_('Student tools') => $tools];
    if (empty($_COOKIE['fromltimenu'])) {
        $groups[!empty($CFG['GEN']['stem_add_students_by_name']) ? _('Other ways to add') : _('Add students')] = stemOtherWaysToAdd($cid);
    }
    $see = [
        ['listusers.php' . $q . '&rmode=' . ($rmode ^ 1), $rmode & 1 ? _('Hide email addresses') : _('Show email addresses')],
        ['listusers.php' . $q . '&rmode=' . ($rmode ^ 2),
            Sanitize::encodeStringForDisplay(sprintf($rmode & 2 ? _('Hide %s') : _('Show %s'), mb_strtolower($loginprompt)))],
    ];
    if ($hasPictures) {
        $size = ($rmode >> 2) & 3;
        foreach ([0 => _('Hide pictures'), 1 => _('Small pictures'), 2 => _('Big pictures')] as $pick => $label) {
            if ($pick !== $size) {
                $see[] = ['listusers.php' . $q . '&rmode=' . (($rmode & 3) | ($pick << 2)), $label];
            }
        }
    }
    $groups[_('In the list')] = $see;
    return stemToolPanel(_('More for these students'), $groups, 'stem-class-tools stem-roster-more');
}

/** [[href, label], ...] for the ways to add students besides typing their names */
function stemOtherWaysToAdd($cid)
{
    global $CFG, $myrights, $imasroot;
    $q = '?cid=' . intval($cid);
    $ways = [];
    if (!empty($CFG['GEN']['stem_add_students_by_name'])) {
        $ways[] = ['addstudents.php' . $q . '#join', _('Let students join with a link')];
    }
    if ($myrights == 100 || !empty($CFG['GEN']['allowinstraddbyusername'])) {
        $ways[] = ['listusers.php' . $q . '&enroll=student', _('Add by username')];
    }
    $ways[] = ['enrollfromothercourse.php' . $q, _('Add students you teach in another class')];
    if (!empty($CFG['GEN']['allowinstraddstus'])) {
        $ways[] = [$imasroot . '/admin/importstu.php' . $q, _('Import students from a file')];
        $ways[] = ['listusers.php' . $q . '&newstu=new', _('Create an account for a student')];
    }
    return $ways;
}

/** The whole page of a class nobody is in yet. $framed: it is inside another site's page. */
function stemEmptyRoster($cid, $framed)
{
    global $CFG;
    $byName = !empty($CFG['GEN']['stem_add_students_by_name']) && empty($_COOKIE['fromltimenu']);
    $ways = empty($_COOKIE['fromltimenu']) ? stemOtherWaysToAdd($cid) : [];
    if ($byName && !$framed) { // the page is the form of course/addstudents.php, in the same place
        $link = array_shift($ways);
        $out = stemNamesForm($cid) . '<p class="stem-join-instead"><a href="' . Sanitize::encodeStringForDisplay($link[0]) . '">'
            . _('Let students join with a link instead') . '</a></p>';
    } else {
        $out = '<section class="stem-roster-empty"><h2>' . _('No students yet') . '</h2>'
            // from a frame the names are typed in a tab of their own, which addstudents.php opens
            . (!$byName ? '' : '<p><a class="abutton primary" href="addstudents.php?cid=' . intval($cid) . '">' . _('Add students') . '</a></p>') . '</section>';
    }
    if (LeftHandDevAuth::accessRequestsEnabled($CFG)) {
        $ways[] = ['studentaccess.php?cid=' . intval($cid), _('Student access requests')];
    }
    $ways = stemWaysHtml($ways);
    if ($ways === '') {
        return $out;
    }
    return $out . ($byName ? '<details class="stem-other-ways"><summary><h2>' . _('Other ways to add students') . '</h2></summary>' . $ways . '</details>'
        : '<section class="stem-other-ways"><h2>' . _('Ways to add students') . '</h2>' . $ways . '</section>');
}

/** A short list of links to the ways to add students */
function stemWaysHtml($ways)
{
    $out = '';
    foreach ($ways as [$href, $label]) {
        $out .= '<li><a href="' . Sanitize::encodeStringForDisplay($href) . '">' . $label . '</a></li>';
    }
    return $out === '' ? '' : '<ul>' . $out . '</ul>';
}

/** The ⋯ menu at the end of a student's row */
function stemRosterMenu($cid, $line, $canMessage, $late)
{
    global $CFG;
    $uid = intval($line['userid']);
    $q = '?cid=' . intval($cid) . '&amp;uid=' . $uid;
    $list = 'listusers.php?cid=' . intval($cid) . '&amp;';
    $items = ['<a href="gradebook.php?cid=' . intval($cid) . '&amp;stu=' . $uid . '&amp;from=listusers">' . _('Grades') . '</a>'];
    if ($canMessage) {
        $items[] = '<a href="../msgs/msglist.php?cid=' . intval($cid) . '&amp;add=new&amp;to=' . $uid . '">' . _('Message') . '</a>';
    }
    $items[] = '<a href="' . $list . 'massexception=1&amp;uid=' . $uid
        . (count($late) > 0 ? '&amp;late=' . implode('-', array_map('intval', $late)) : '') . '">' . _('Give more time') . '</a>';
    $items[] = '<a href="' . $list . 'chgstuinfo=true&amp;uid=' . $uid . '">' . _('Reset password or edit details') . '</a>';
    $items[] = '<a href="viewloginlog.php' . $q . '">' . _('Sign-in log') . '</a>';
    $items[] = '<a href="viewactionlog.php' . $q . '">' . _('Activity log') . '</a>';
    $items[] = $line['locked'] > 0
        ? '<button class="linkbutton" type="button" onclick="postRosterForm(' . $uid . ', \'unlockone\')">' . _('Let back in to the class') . '</button>'
        : '<button class="linkbutton" type="button" onclick="postRosterForm(' . $uid . ', \'lockone\')">' . _('Lock out of the class') . '</button>';
    if (!isset($CFG['GEN']['noInstrUnenroll'])) {
        $items[] = '<a href="' . $list . 'action=unenroll&amp;uid=' . $uid . '">' . _('Unenroll') . '</a>';
    }
    return '<details class="stem-roster-row-actions stem-menu-button noborder"><summary>'
        . stemMoreDots(sprintf(_('More for %s'), $line['FirstName'] . ' ' . $line['LastName'])) . '</summary><ul><li>'
        . implode('</li><li>', $items) . '</li></ul></details>';
}

/** The bar that comes up once someone is ticked: what to do with the ticked students */
function stemRosterBar($cid, $canMessage, $anyLocked)
{
    global $CFG;
    $post = function ($value, $label) {
        return '<li><a href="#" onclick="postWithSelform(\'' . $value . '\');return false;">' . $label . '</a></li>';
    };
    $out = '<div class="stem-gb-bulk stem-roster-bar" role="group" aria-label="' . _('For the ticked students') . '" hidden>'
        . '<strong role="status"><span class="stem-ticked">0</span> ' . _('selected') . '</strong>';
    if ($canMessage) {
        $out .= '<button type="button" onclick="postWithSelform(\'Message\')">' . _('Message') . '</button>';
    }
    // a phone has room for two; there this one is the first in the menu
    $out .= '<button type="button" class="stem-wide-only" onclick="postWithSelform(\'Make Exception\')">' . _('Give more time') . '</button><button type="submit" formaction="newsignins.php?cid=' . intval($cid) . '">' . _('New sign-in cards') . '</button>'
        . '<span class="dropdown"><button type="button" class="dropdown-toggle" id="dropdownMenuWithsel" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">'
        . stemMoreDots(_('More for the ticked students')) . '</button>'
        . '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenuWithsel">';
    $out .= str_replace('<li>', '<li class="stem-phone-only">', $post('Make Exception', _('Give more time')));
    if (!isset($CFG['GEN']['noEmailButton'])) {
        $out .= $post('E-mail', _('Email'));
    }
    $out .= '<li><a href="#" onclick="copyemails();return false;">' . _('Copy email addresses') . '</a></li>'
        . $post('Lock', _('Lock out of the class'))
        . ($anyLocked ? $post('Unlock', _('Let back in to the class'))
            . '<li><a href="#" onclick="return chkAllNone(\'qform\',\'checked[]\',true,\'locked\')">' . _('Select all but locked-out') . '</a></li>' : '');
    if (!isset($CFG['GEN']['allowinstraddtutors']) || $CFG['GEN']['allowinstraddtutors'] == true) {
        $out .= $post('maketutor', _('Add as tutor'));
    }
    if (!isset($CFG['GEN']['noInstrUnenroll'])) {
        $out .= '<li role="separator" class="divider"></li>' . $post('Unenroll', _('Unenroll'));
    }
    $out .= '</ul></span>';
    return $out . '<button type="button" class="linkbutton stem-roster-clear" onclick="return chkAllNone(\'qform\',\'checked[]\',false)">'
        . _('Clear') . '</button><button type="button" class="linkbutton stem-roster-done stem-phone-only">' . _('Done') . '</button></div>';
}
