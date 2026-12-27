<?php
// The one page that asks before something is deleted or cleared: what goes, what goes with it, one filled button.

/** How many students have work in these assignments. */
function stemStudentsWithWork($aids)
{
    global $DBH;
    $aids = array_values(array_unique(array_map('intval', (array) $aids)));
    if (count($aids) == 0) {
        return 0;
    }
    $ph = Sanitize::generateQueryPlaceholders($aids);
    $stm = $DBH->prepare("SELECT COUNT(*) FROM (SELECT userid FROM imas_assessment_records WHERE assessmentid IN ($ph)
        UNION SELECT userid FROM imas_assessment_sessions WHERE assessmentid IN ($ph)) AS w");
    $stm->execute(array_merge($aids, $aids));
    return (int) $stm->fetchColumn(0);
}

/** "5 students’ answers and scores go with it.", or that nobody has any. */
function stemWorkGoes($n, $none = null)
{
    if ($n == 0) {
        return $none ?? _('No student has any work in it.');
    }
    return $n == 1 ? _('1 student’s answers and scores go with it.') : sprintf(_('%d students’ answers and scores go with it.'), $n);
}

/**
 * The question itself, under the page's breadcrumb. HTML.
 * @param string $ask     "Delete “Graphing lines”?", as plain words
 * @param string $goes    what goes with it, as plain words
 * @param string $action  where the form posts, not yet escaped
 * @param string $button  the pressed button's words: Delete or Clear
 * @param array  $press   [name, value] the page knows the press by
 * @param string $back    where Cancel goes, not yet escaped
 * @param string $choices more of the form, as HTML
 */
function stemConfirm($ask, $goes, $action, $button, $press, $back, $choices = '')
{
    $safe = function ($words) {
        return Sanitize::encodeStringForDisplay($words);
    };
    return '<div class="pagetitle"><h1>' . $safe($ask) . '</h1></div>'
        . '<form method="post" class="stem-confirm" action="' . $safe($action) . '">'
        . '<p>' . $safe(trim($goes . ' ' . _('This cannot be undone.'))) . '</p>' . $choices
        . '<p class="stem-stack"><button type="submit" class="primary stem-danger" name="' . $safe($press[0]) . '" value="' . $safe($press[1]) . '">'
        . $safe($button) . '</button> <a class="abutton" href="' . $safe($back) . '">' . _('Cancel') . '</a></p></form>';
}

/** Delete “Graphing lines”? */
function stemAskDelete($name)
{
    return sprintf(_('Delete “%s”?'), $name);
}

/** How many students' results go with a thing, counted by one query on its number. */
function stemCountGoes($query, $id)
{
    global $DBH;
    $stm = $DBH->prepare($query);
    $stm->execute([$id]);
    return stemWorkGoes((int) $stm->fetchColumn(0));
}

/** What goes with a forum: its posts, and the scores given for them. */
function stemPostsGo($forumid)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT COUNT(*) FROM imas_forum_posts WHERE forumid=?');
    $stm->execute([$forumid]);
    $n = (int) $stm->fetchColumn(0);
    if ($n == 0) {
        return _('Nobody has posted in it.');
    }
    return $n == 1 ? _('1 post and its scores go with it.') : sprintf(_('%d posts and their scores go with it.'), $n);
}

/** Clear every answer to “Slope quiz”? */
function stemAskClear($aid, $name, $page, $back)
{
    return stemConfirm(sprintf(_('Clear every answer to “%s”?'), $name), stemWorkGoes(stemStudentsWithWork($aid)),
        $page, _('Clear'), ['clearattempts', 'confirmed'], $back);
}

/** What goes with scores a teacher typed in. */
function stemScoresGo($n)
{
    if ($n == 0) {
        return _('No student has a score in it.');
    }
    return $n == 1 ? _('1 student’s score goes with it.') : sprintf(_('%d students’ scores go with it.'), $n);
}
