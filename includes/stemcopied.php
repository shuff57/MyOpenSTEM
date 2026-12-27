<?php
// Said once on the class page after something in it was copied: its name, whether students see it, and the way back.

/**
 * @param array $made copyoneitem.php's note: the new thing's item number, or the folder's number, and its place
 */
function stemCopiedSays($made, $cid)
{
    global $DBH;
    $cid = (int) $cid;
    $safe = function ($words) {
        return Sanitize::encodeStringForDisplay($words);
    };
    if (isset($made['block'])) {
        $stm = $DBH->prepare('SELECT itemorder FROM imas_courses WHERE id=?');
        $stm->execute([$cid]);
        $line = stemFindFolder(unserialize($stm->fetchColumn(0)), $made['block']);
        if ($line === null) {
            return '';
        }
        $open = "course.php?cid=$cid&folder=" . Sanitize::encodeUrlParam($made['loc']);
        $delete = "deleteblock.php?cid=$cid&id=" . Sanitize::encodeUrlParam($made['loc']) . '&bid=' . intval($made['block']) . '&remove=ask';
    } else {
        $kinds = [ // where its name is, its page, and the address that deletes it
            'Assessment' => ['imas_assessments', 'name', 'addquestions2.php?cid=%1$d&aid=%2$d', 'deleteassessment'],
            'InlineText' => ['imas_inlinetext', 'title', 'addinlinetext.php?cid=%1$d&id=%2$d&block=%3$s', 'deleteinlinetext'],
            'LinkedText' => ['imas_linkedtext', 'title', 'addlinkedtext.php?cid=%1$d&id=%2$d&block=%3$s', 'deletelinkedtext'],
            'Forum' => ['imas_forums', 'name', 'addforum.php?cid=%1$d&id=%2$d&block=%3$s', 'deleteforum'],
            'Wiki' => ['imas_wikis', 'name', 'addwiki.php?cid=%1$d&id=%2$d&block=%3$s', 'deletewiki'],
            'Drill' => ['imas_drillassess', 'name', 'adddrillassess.php?cid=%1$d&daid=%2$d&block=%3$s', 'deletedrillassess'],
        ];
        $stm = $DBH->prepare('SELECT itemtype,typeid FROM imas_items WHERE id=? AND courseid=?');
        $stm->execute([$made['item'], $cid]);
        list($type, $typeid) = $stm->fetch(PDO::FETCH_NUM) ?: [null, null];
        if (!isset($kinds[$type])) {
            return '<p class="stem-done stem-copied" role="status">' . _('Copied.') . '</p>';
        }
        list($table, $title, $page, $remove) = $kinds[$type];
        $stm = $DBH->prepare("SELECT $title AS name,avail,startdate,enddate FROM $table WHERE id=?");
        $stm->execute([$typeid]);
        $line = $stm->fetch(PDO::FETCH_ASSOC);
        $loc = Sanitize::encodeUrlParam($made['loc']);
        $open = sprintf($page, $cid, $typeid, $loc);
        $delete = "$remove.php?cid=$cid&id=" . intval($typeid) . "&block=$loc&remove=ask";
    }
    $now = time();
    if ($line['avail'] == 0) {
        $says = isset($made['item']) && $type === 'Assessment' ? _('Copied. %s is hidden from students until you assign it.')
            : _('Copied. %s is hidden from students until you show it.');
    } else if ($line['avail'] == 2 || ($line['startdate'] < $now && $line['enddate'] > $now)) {
        $says = _('Copied. Students can see %s now.');
    } else if ($line['startdate'] >= $now) {
        $says = sprintf(_('Copied. Students can see %%s from %s.'), str_replace('%', '%%', stemDate($line['startdate'])));
    } else {
        $says = _('Copied. %s has the old dates, so students can’t see it yet.');
    }
    return '<p class="stem-done stem-copied" role="status">'
        . sprintf($says, '<a href="' . $safe($open) . '">“' . $safe($line['name']) . '”</a>')
        . ' <a href="' . $safe($delete) . '">' . _('Delete the copy') . '</a></p>';
}

/** The folder with this number, anywhere in the class. */
function stemFindFolder($items, $blockid)
{
    foreach ($items as $item) {
        if (is_array($item)) {
            if ($item['id'] == $blockid) {
                return $item;
            }
            $found = stemFindFolder($item['items'] ?? [], $blockid);
            if ($found !== null) {
                return $found;
            }
        }
    }
    return null;
}
