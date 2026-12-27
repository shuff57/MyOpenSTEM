<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/stemconfirm.php";
require_once "delitembyid.php";

/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = _("Delete assignment");

if (!(isset($teacherid))) {
	$overwriteBody = 1;
	$body = _("You need to sign in as a teacher to access this page");
} elseif (!(isset($_GET['cid']))) {
	$overwriteBody = 1;
	$body = _("You need to access this page from the link on the class page");
} elseif (!isset($_REQUEST['remove']) || !isset($_GET['id']) || !isset($_GET['block'])) {
	$overwriteBody = 1;
	$body = "You need to access this page from the link on the course page";
} else { // a valid delete request loaded the page
	$cid = Sanitize::courseId($_GET['cid']);
	$block = Sanitize::stripHtmlTags($_GET['block']);
	$aid = Sanitize::onlyInt($_GET['id']);
	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; "._("Delete assignment");

	if (isset($_POST['remove']) && $_POST['remove']=="really") {
		$DBH->beginTransaction();
		$stm = $DBH->prepare("SELECT id FROM imas_items WHERE typeid=:typeid AND itemtype='Assessment' AND courseid=:courseid");
		$stm->execute(array(':typeid'=>$aid, ':courseid'=>$cid));
		$itemid = $stm->fetchColumn(0);
		if ($itemid !== false) {
			delitembyid($itemid);

			removeItemFromItemorder($cid, $itemid, $block);
		}

		$DBH->commit();
		$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=".$cid.$btf . "&r=" . Sanitize::randomQueryStringParam());

		exit;
	} else {
		$stm = $DBH->prepare("SELECT name FROM imas_assessments WHERE id=:id AND courseid=:cid");
		$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
		$itemname = $stm->fetchColumn(0);
		if ($itemname === false) {
			$overwriteBody = 1;
			$body = _("Invalid ID");
		}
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
	echo stemConfirm(stemAskDelete($itemname), stemWorkGoes(stemStudentsWithWork($aid)),
		"deleteassessment.php?cid=$cid&block=" . Sanitize::encodeUrlParam($block) . "&id=$aid" . (isset($_GET['btf']) ? '&btf=' . Sanitize::encodeUrlParam($_GET['btf']) : ''),
		_('Delete'), ['remove', 'really'], "course.php?cid=$cid");
	?>

<?php
}

require_once "../footer.php";
/**** end html code ******/
//nothing after the end of html for this page
/***** cleanup code ******/
//no cleanup code for this page

?>
