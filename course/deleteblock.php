<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/stemconfirm.php";


/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = "Delete folder";
$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=".$cid."\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; Delete folder";


if (!(isset($_GET['cid'])) || !isset($_REQUEST['bid']) || !isset($_GET['id']) || !is_string($_GET['id'])) { //if the cid is missing go back to the index page
	$overwriteBody = 1;
	$body = "You need to access this page from the link on the course page";
} elseif (!(isset($teacherid))) {  //there is a cid but the user isn't a teacher
	$overwriteBody = 1;
	$body = "You need to log in as a teacher to access this page";
} elseif (!isset($_REQUEST['remove'])) {
    $overwriteBody = 1;
	$body = "Invalid request";
} else {// a valid delete request loaded the page
	if (isset($_POST['remove']) && $_POST['remove']=="really") { // the request has been confirmed, delete the block
		$blocktree = explode('-',$_GET['id']);
		$blockid = Sanitize::onlyInt(array_pop($blocktree)) - 1; //-1 adjust for 1-index

		//mysql_query("START TRANSACTION") or die("Query failed :$query " . mysql_error());
		$DBH->beginTransaction();
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));
		$sub =& $items;
		if (count($blocktree)>1) {
			for ($i=1;$i<count($blocktree);$i++) {
				$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
				if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) {
					echo _('Uh oh, something changed.  Please go back and try again');
                	exit;
				}
				$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
			}
		}
		if (isset($sub[$blockid]) && is_array($sub[$blockid])) { //make sure it's really a block
			$blockitems = (isset($sub[$blockid]['items']) && is_array($sub[$blockid]['items'])) ? $sub[$blockid]['items'] : array();
            $obid = $sub[$blockid]['id'] ?? null;
            if ($obid != $_POST['bid']) {
                echo _('Uh oh, something changed.  Please go back and try again');
                exit;
            }
			if (count($blockitems)>0) {
				if (isset($_POST['delcontents']) && $_POST['delcontents']==1) { //clear out contents of block
					require_once "delitembyid.php";
					delrecurse($blockitems);
					array_splice($sub,$blockid,1); //remove block and contained items from itemorder
				} else {
					array_splice($sub,$blockid,1,$blockitems); //remove block, replace with items in block
				}
			} else {
				array_splice($sub,$blockid,1); //empty block; just remove block
			}
		}
		$itemlist = serialize($items);
		$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder WHERE id=:id");
		$stm->execute(array(':itemorder'=>$itemlist, ':id'=>$cid));
		$DBH->commit();

		$obarr = explode(',',$_COOKIE['openblocks-'.$cid] ?? '');
		$obloc = array_search($obid,$obarr);
		if ($obloc !== false) {
			array_splice($obarr,$obloc,1);
			setsecurecookie('openblocks-'.$cid,implode(',',array_map('Sanitize::onlyInt',$obarr)), 0, false);
		}
		$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=". $cid.$btf . "&r=" . Sanitize::randomQueryStringParam());
        exit;
	} else {
		$blocktree = explode('-',$_GET['id']);
		$blockid = Sanitize::onlyInt(array_pop($blocktree)) - 1; //-1 adjust for 1-index
		$stm = $DBH->prepare("SELECT itemorder FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$items = unserialize($stm->fetchColumn(0));
		$sub =& $items;
		if (count($blocktree)>1) {
			for ($i=1;$i<count($blocktree);$i++) {
				$bidx = Sanitize::onlyInt($blocktree[$i]) - 1;
                if (!isset($sub[$bidx]) || !is_array($sub[$bidx]) || !isset($sub[$bidx]['items']) || !is_array($sub[$bidx]['items'])) { echo 'Error'; exit; }
				$sub =& $sub[$bidx]['items']; //-1 to adjust for 1-indexing
			}
		}
        if (!isset($sub[$blockid]) || !is_array($sub[$blockid])) { echo 'Error'; exit; }
		$itemname =  $sub[$blockid]['name'];
	}
}
/******* begin html output ********/
require_once "../header.php";

/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	echo $body;
} else {
?>
	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<?php
	$inside = $sub[$blockid]['items'] ?? [];
	$ids = [];
	array_walk_recursive($inside, function ($v, $k) use (&$ids) {
		if (is_int($k) && intval($v) > 0) { // the rest are a folder's own settings
			$ids[] = intval($v);
		}
	});
	$aids = [];
	if (count($ids) > 0) {
		$stm = $DBH->prepare("SELECT typeid FROM imas_items WHERE courseid=? AND itemtype='Assessment' AND id IN (" . Sanitize::generateQueryPlaceholders($ids) . ")");
		$stm->execute(array_merge([$cid], $ids));
		$aids = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	}
	$n = stemStudentsWithWork($aids);
	$choices = '<input type="hidden" name="bid" value="' . intval($_GET['bid']) . '">';
	if (count($inside) > 0) {
		$choices .= '<fieldset><legend>' . _('What happens to the things in it?') . '</legend>'
			. '<p><label><input type="radio" name="delcontents" value="1" checked> ' . _('Delete them too') . '</label><br>'
			. '<label><input type="radio" name="delcontents" value="0"> ' . _('Keep them, and move them out of the folder') . '</label></p></fieldset>';
	}
	echo stemConfirm(stemAskDelete($itemname), count($inside) == 0 ? _('Nothing is in it.')
			: ($n == 0 ? _('No student has any work in it.') : ($n == 1 ? _('If you delete what is in it, 1 student’s answers and scores go too.')
				: sprintf(_('If you delete what is in it, %d students’ answers and scores go too.'), $n))),
		"deleteblock.php?cid=$cid&id=" . Sanitize::encodeUrlParam($_GET['id']) . (isset($_GET['btf']) ? '&btf=' . Sanitize::encodeUrlParam($_GET['btf']) : ''),
		_('Delete'), ['remove', 'really'], "course.php?cid=$cid", $choices);
	?>
<?php
}

require_once "../footer.php";
/**** end html code ******/
//nothing after the end of html for this page
/***** cleanup code ******/
//no cleanup code for this page

?>
