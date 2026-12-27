<?php
// The one page that asks before something is deleted or cleared: what goes, what goes with it, one filled button.

/**
 * Whose work goes: a delete takes everybody's, but only the people on the class list are its students.
 * @param array $from table => [the column with the thing's number, the numbers]
 * @param string $and more of the test, the same for every table
 * @return int[] [students of this class, anybody else, such as a teacher who tried it or someone who has left]
 */
function stemWhoseWork($from, $and = '')
{
    global $DBH, $cid;
    $asks = $args = [];
    foreach ($from as $table => list($column, $ids)) {
        if (count($ids) > 0) {
            $asks[] = "SELECT userid FROM $table WHERE $column IN (" . Sanitize::generateQueryPlaceholders($ids) . ")$and";
            array_push($args, ...array_map('intval', array_values($ids)));
        }
    }
    if (count($asks) == 0) {
        return [0, 0];
    }
    $stm = $DBH->prepare('SELECT COUNT(DISTINCT s.userid),COUNT(DISTINCT w.userid) FROM (' . implode(' UNION ', $asks) . ') AS w
        LEFT JOIN imas_students AS s ON s.userid=w.userid AND s.courseid=?');
    $stm->execute(array_merge($args, [$cid]));
    list($students, $all) = array_map('intval', $stm->fetch(PDO::FETCH_NUM));
    return [$students, $all - $students];
}

/** Whose work is in these assignments and drills: [students, anybody else]. */
function stemStudentsWithWork($aids, $drills = [])
{
    return stemWhoseWork(['imas_assessment_records' => ['assessmentid', (array) $aids], 'imas_assessment_sessions' => ['assessmentid', (array) $aids],
        'imas_drillassess_sessions' => ['drillassessid', (array) $drills]]);
}

/** "5 students’ answers and scores go with it.", or that nobody has any. */
function stemWorkGoes($whose)
{
    list($n, $others) = $whose;
    $says = $n == 0 ? _('No student has any work in it.')
        : ($n == 1 ? _('1 student’s answers and scores go with it.') : sprintf(_('%d students’ answers and scores go with it.'), $n));
    return $says . ($others > 0 ? ' ' . stemOthersGo() : '');
}

/** The rest of what goes: a teacher's own try, or somebody's who has left the class. */
function stemOthersGo()
{
    return _('Answers from people who are not students in this class, such as a teacher trying it out, go too.');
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

/** How many posts are in these forums. */
function stemPosts($forumids)
{
    global $DBH;
    if (count($forumids) == 0) {
        return 0;
    }
    $stm = $DBH->prepare('SELECT COUNT(*) FROM imas_forum_posts WHERE forumid IN (' . Sanitize::generateQueryPlaceholders($forumids) . ')');
    $stm->execute($forumids);
    return (int) $stm->fetchColumn(0);
}

/** What goes with a forum: its posts, and the scores given for them. */
function stemPostsGo($forumid)
{
    $n = stemPosts([$forumid]);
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

/** What goes with columns of scores: those from paper, or those another tool sent. */
function stemScoresGo($ids, $type = 'offline')
{
    list($n, $others) = stemWhoseWork(['imas_grades' => ['gradetypeid', (array) $ids]], " AND gradetype='$type'");
    $says = $n == 0 ? _('No student has a score in it.')
        : ($n == 1 ? _('1 student’s score goes with it.') : sprintf(_('%d students’ scores go with it.'), $n));
    return $says . ($others > 0 ? ' ' . _('Scores of people who are not students in this class now go too.') : '');
}

/** What goes if a folder's things are deleted with it, by kind: ['Assessment' => numbers, 'Forum' => ...]. */
function stemFolderGoes($inside)
{
    list($n, $others) = stemStudentsWithWork($inside['Assessment'] ?? [], $inside['Drill'] ?? []);
    $goes = [];
    if ($n > 0) {
        $goes[] = $n == 1 ? _('1 student’s answers and scores') : sprintf(_('%d students’ answers and scores'), $n);
    }
    if ($others > 0) {
        $goes[] = _('answers from people who are not students in this class, such as a teacher trying it out');
    }
    $posts = stemPosts($inside['Forum'] ?? []);
    if ($posts > 0) {
        $goes[] = $posts == 1 ? _('1 forum post') : sprintf(_('%d forum posts'), $posts);
    }
    if (count($inside['Wiki'] ?? []) > 0) {
        $goes[] = _('every page written in its wikis');
    }
    if (array_sum(stemWhoseWork(['imas_grades' => ['gradetypeid', $inside['LinkedText'] ?? []]], " AND gradetype='exttool'")) > 0) {
        $goes[] = _('scores sent by its outside tools');
    }
    return ($n == 0 ? _('No student has any answers in it.') . ' ' : '')
        . (count($goes) > 0 ? sprintf(_('If you delete what is in it, this goes too: %s.'), implode('; ', $goes)) : '');
}
