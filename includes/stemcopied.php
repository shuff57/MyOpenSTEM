<?php
// Said once on the class page after something in it was copied: its name, what is sure about it, and the way back.
// Whether students see it hangs on more than the thing itself (its folder, sections, what comes first, LatePasses), so
// the only word about that is "hidden", which nothing around it can change.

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
        $at = 'blockhead' . intval($made['block']);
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
        $stm = $DBH->prepare("SELECT $title AS name,avail" . ($type === 'InlineText' ? ',text' : '') . " FROM $table WHERE id=?");
        $stm->execute([$typeid]);
        $line = $stm->fetch(PDO::FETCH_ASSOC);
        $line['name'] = stemTextName($line['name'], $line['text'] ?? '');
        $at = $type === 'InlineText' ? 'inline' . intval($typeid) : (int) $made['item'];
        $loc = Sanitize::encodeUrlParam($made['loc']);
        $open = sprintf($page, $cid, $typeid, $loc);
        $delete = "$remove.php?cid=$cid&id=" . intval($typeid) . "&block=$loc&remove=ask";
    }
    if ($line['avail'] == 0) {
        $says = _('Copied. %s is hidden from students.');
    } else if ($line['avail'] == 2) { // always shown: dates mean nothing to it
        $says = _('Copied. %s is right after the first one.');
    } else {
        $says = _('Copied. %s is right after the first one and has the same dates.');
    }
    return '<p class="stem-done stem-copied" role="status" data-at="' . $at . '">'
        . sprintf($says, '<a href="' . $safe($open) . '">“' . $safe($line['name']) . '”</a>')
        . ' <a href="' . $safe($delete) . '">' . _('Delete the copy') . '</a></p>'
        // the page comes back to where the copy is, and the note stands there
        . '<script>document.addEventListener("DOMContentLoaded", function () {
            var note = document.querySelector(".stem-copied"), at = document.getElementById(note.dataset.at);
            if (at === null) { // a folder that opens on a page of its own is known by its link
                at = document.querySelector(".block a[href$=\"" + note.querySelector("a").getAttribute("href").replace(/^.*[?&]cid/, "cid") + "\"]");
                at = at && at.closest(".block");
            } else if (at.classList.contains("block")) {
                at = at.closest(".blockwrap") || at;
            }
            if (at !== null && at.tagName !== "LI") {
                at.before(note);
                note.scrollIntoView({ block: "center" });
            }
        });</script>';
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
