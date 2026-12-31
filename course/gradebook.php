<?php
//IMathAS:  Main gradebook views (instructor & student)
//(c) 2007 David Lippman
// DONE:
//   Instructor Main view
//   Student Main view
//   Export/Email GB (gb-export.php)
//   Item Analysis (gb-itemanalysis.php)
//   New asid
//   View/Edit Assessment
//   Question/Category breakdown
//   email, message, unenroll, etc
//   stu view links
//   exceptions





require_once "../init.php";
$isteacher = isset($teacherid);
$istutor = isset($tutorid);

if (!$isteacher && !$istutor && !isset($studentid)) {
	echoSimplePage(_('Error - you are not a student, teacher, or tutor for this course'), _('Error'));
	exit;
}
if ($isteacher || $istutor) {
	$canviewall = true;
} else {
	$canviewall = false;
}

require_once "../includes/gbmode.php";
if ($canviewall) {
	$gbmode = loadGbMode($cid, true, true);
	if (isset($_GET['gbmode']) && $_GET['gbmode']!='' && isset($_GET['setgbmodeonly'])) {
		echo "DONE";
		exit;
	}
	if (isset($_COOKIE["colorize-$cid"]) && !isset($_GET['refreshdef'])) {
		$colorize = $_COOKIE["colorize-$cid"];
	} else {
		$stm = $DBH->prepare("SELECT colorize FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		$colorize = $stm->fetchColumn(0);
		setsecurecookie("colorize-$cid",$colorize, 0, false);
	}
	if (isset($_GET['catfilter'])) {
		$catfilter = $_GET['catfilter'];
		$_SESSION[$cid.'catfilter'] = $catfilter;
	} else if (isset($_SESSION[$cid.'catfilter'])) {
		$catfilter = $_SESSION[$cid.'catfilter'];
	} else {
		$catfilter = -1;
	}
	if (isset($tutorsection) && $tutorsection!='') {
		$secfilter = $tutorsection;
	} else {
		if (isset($_GET['secfilter'])) {
			$secfilter = $_GET['secfilter'];
			$_SESSION[$cid.'secfilter'] = $secfilter;
		} else if (isset($_SESSION[$cid.'secfilter'])) {
			$secfilter = $_SESSION[$cid.'secfilter'];
		} else {
			$secfilter = -1;
		}
	}
	if (isset($_GET['refreshdef']) && isset($_SESSION[$cid.'catcollapse'])) {
		unset($_SESSION[$cid.'catcollapse']);
	}
	if (isset($_SESSION[$cid.'catcollapse'])) {
		$overridecollapse = $_SESSION[$cid.'catcollapse'];
	} else {
		$overridecollapse = array();
	}
	if (isset($_GET['catcollapse']) && isset($_GET['cat'])) {
		$overridecollapse[Sanitize::onlyString($_GET['cat'])] = Sanitize::onlyInt($_GET['catcollapse']);
		$_SESSION[$cid.'catcollapse'] = $overridecollapse;
	}

	//Gbmode is a bitfield; see includes/gbmode.php for the layout
	$shortenheaders = (gbmodeGet($gbmode, 'shortenheaders')==1);
	$hidesection = (gbmodeGet($gbmode, 'hidesection')==1);
	$hidecode = (gbmodeGet($gbmode, 'hidecode')==1);
	$showpercents = gbmodeGet($gbmode, 'showpercents'); //show percents instead of points
	$showpics = gbmodeGet($gbmode, 'showpics'); //0 none, 1 small, 2 big
	$headerlockdef = gbmodeGet($gbmode, 'headerunlocked'); //0 locked, 1 unlocked (inverted from $headerslocked)
	$totonleft = gbmodeGet($gbmode, 'totonleft'); //0 right, 1 left
	$avgontop = gbmodeGet($gbmode, 'avgontop'); //0 bottom, 1 top
	$lastlogin = (gbmodeGet($gbmode, 'lastlogin')==1); //show last login column
	$links = gbmodeGet($gbmode, 'links'); //0: view/edit, 1 q breakdown
	$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked
	$includeduedate = true;
	$hidenc = gbmodeGet($gbmode, 'hidenc'); //0: show all, 1 stu visisble (cntingb not 0), 2 hide all (cntingb 1 or 2)
	$includelastchange = true;
	$availshow = gbmodeGet($gbmode, 'availshow'); //0: past, 1 past&cur, 2 all, 3 past and attempted, 4=current only
	if (isset($_GET['gbmode']) && $_GET['gbmode'] !== '') {
		$_SESSION[$cid.'gbchosen'] = true;
	}
	// Until the teacher picks a filter, the total leaves out work that is not due and not started.
	// It goes into the mode itself, so the other filters and the export use the same total.
	if ($availshow == 1 && empty($_SESSION[$cid.'gbchosen'])) {
		$availshow = 3;
		$gbmode = gbmodeSet($gbmode, 'availshow', $availshow);
		$_SESSION[$cid.'gbmode2'] = $gbmode;
	}

	$usefullwidth = false;
	$headerslocked = false;
	if ($headerlockdef == 0) {
		$headerslocked = true;
	} else {
		$headerslocked = false;
		$usefullwidth = true;
	}
	if (isset($_COOKIE["gbfullw-$cid"]) && $_COOKIE["gbfullw-$cid"]==1) {
		$usefullwidth = true;
	}
} else {
	$secfilter = -1;
	$catfilter = -1;
	$links = 0;
	$hidenc = 1;
	$availshow = 1;
	$showpics = 0;
	$totonleft = 0;
	$avgontop = 0;
	$hidelocked = 0;
	$showpercents = 0;
	$lastlogin = false;
	$includeduedate = true;
    $includelastchange = true;
    $gbmode = '';
	$headerlockdef = true;
	$usefullwidth = false;
}

if ($canviewall && !empty($_GET['stu'])) {
	$stu = Sanitize::onlyInt($_GET['stu']);
	if (!empty($_POST)) { 
		$stm = $DBH->prepare("SELECT userid FROM imas_students WHERE userid=? AND courseid=?");
		$stm->execute([$stu, $cid]);
		$stu = $stm->fetchColumn(0);
		if ($stu === false) {
			exit;
		}
	}
} else {
	$stu = 0;
}

if (!empty($CFG['assess2-use-vue-dev'])) {
	$assessGbUrl = sprintf("%s/gbviewassess.html", $CFG['assess2-use-vue-dev-address']);
	$assessUrl = $CFG['assess2-use-vue-dev-address'] . '/index.html';
} else {
	$assessGbUrl = "../assess2/gbviewassess.php";
	$assessUrl = "../assess2/";
}

$curBreadcrumb = $breadcrumbbase ?? '';
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
}
$pagetitle = _('Gradebook');

//HANDLE ANY POSTS
if ($isteacher) {
	if (isset($_GET['togglenewflag'])) {
		//recording a toggle.  Called via AHAH
		$stm = $DBH->prepare("SELECT newflag FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$newflag = $stm->fetchColumn(0);
		$newflag = $newflag ^ 1;  //XOR
		$stm = $DBH->prepare("UPDATE imas_courses SET newflag=:newflag WHERE id=:id");
		$stm->execute(array(':newflag'=>$newflag, ':id'=>$cid));
		if (($newflag&1)==1) {
			echo 'New';
		}
		exit;
	}
	if (isset($_POST['lockinstead'])) {
		$_GET['action'] = "lock";
		$_POST['tolock'] = $_POST['tounenroll'];
	}
	if ((isset($_POST['posted']) && ($_POST['posted']=="E-mail" || $_POST['posted']=="Message"))|| isset($_GET['masssend']))  {
		$calledfrom='gb';
		require_once "masssend.php";
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Make Exception") || isset($_GET['massexception'])) {
		$calledfrom='gb';
		require_once "massexception.php";
	}
	if (isset($_POST['posted']) && $_POST['posted']==_("Excuse Grade")) {
		$calledfrom='gb';
		require_once "gb-excuse.php";
	}
	if (isset($_POST['posted']) && $_POST['posted']==_("Un-excuse Grade")) {
		$calledfrom='gb';
		require_once "gb-excuse.php";
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Unenroll") || (isset($_GET['action']) && $_GET['action']=="unenroll" )) {
		$calledfrom='gb';
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid\">Gradebook</a> &gt; Confirm Change";
		$pagetitle = _('Unenroll Students');
		require_once "unenroll.php";
		require_once "../footer.php";
		exit;
	}
	if ((isset($_POST['posted']) && $_POST['posted']=="Lock") || (isset($_GET['action']) && $_GET['action']=="lock" )) {
		$calledfrom='gb';
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid\">Gradebook</a> &gt; Confirm Change";
		$pagetitle = _('Lock Students');
		require_once "lockstu.php";
		require_once "../footer.php";
		exit;
	} elseif (isset($_POST['posted']) && $_POST['posted']=="Unlock") {
		$calledfrom='gb';
		require_once('lockstu.php');
		exit;
	} 
	if (isset($_POST['posted']) && $_POST['posted']=='Print Report') {
		//based on a contribution by Cam Joyce
		require_once "gbtable2.php";

		$placeinhead = '<style type="text/css" >@media print { .noPrint  { display:none; } }</style>';
		$placeinhead .= '<script type="text/javascript">addLoadEvent(print);</script>';
		$flexwidth = true;
		require_once "../header.php";

		echo '<div class="noPrint"><button type="button" class="linkbutton" onclick="window.print(); return false;">Print Reports</button> ';
		echo '<a href="gradebook.php?'.Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING']).'">', _('Back to Gradebook'), '</a></div>';
		if( isset($_POST['checked']) ) {
			echo "<div id=\"tbl-container\">";
			echo '<div id="bigcontmyTable"><div id="tblcontmyTable">';
			$stemPrinting = true;
			$value = $_POST['checked'];
			$last = count($value)-1;
			for($i = 0; $i < $last; $i++){
				gbstudisp(Sanitize::onlyInt($value[$i]));
				echo "<div style=\"page-break-after:always\"></div>";
			}
			gbstudisp(Sanitize::onlyInt($value[$last]));//no page break after last report

			echo "</div></div></div>";
		}
		require_once "../footer.php";
		exit;

	}
	if (isset($_POST['usrcomments']) && $stu>0) {
		$stm = $DBH->prepare("UPDATE imas_students SET gbcomment=:gbcomment,gbinstrcomment=:gbinstrcomment WHERE userid=:userid AND courseid=:courseid");
		$stm->execute(array(':gbcomment'=>$_POST['usrcomments'], ':gbinstrcomment'=>$_POST['instrnote'], ':userid'=>$stu, ':courseid'=>$cid));
		//echo "<p>Comment Updated</p>";
	}
	if ($stu > 0 && (isset($_POST['score']) || isset($_POST['newscore']))) {
		$stm = $DBH->prepare("SELECT id FROM imas_gbitems WHERE courseid=?");
		$stm->execute([$cid]);
		$allgbitems = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
	}
	if (isset($_POST['score']) && $stu>0) {
		foreach ($_POST['score'] as $id=>$val) {
			if (!in_array($id, $allgbitems)) { continue; }
			if (trim($val)=='') {
				$stm = $DBH->prepare("DELETE FROM imas_grades WHERE userid=:userid AND gradetypeid=:gradetypeid AND gradetype='offline'");
				$stm->execute(array(':userid'=>$stu, ':gradetypeid'=>$id));
			} else {
				$stm = $DBH->prepare("UPDATE imas_grades SET score=:score WHERE userid=:userid AND gradetypeid=:gradetypeid AND gradetype='offline'");
				$stm->execute(array(':score'=>$val, ':userid'=>$stu, ':gradetypeid'=>$id));
			}

		}
	}
	if (isset($_POST['newscore']) && $stu>0) {
		$toins = array();
		$qarr = array();
		foreach ($_POST['newscore'] as $id=>$val) {
			if (!in_array($id, $allgbitems)) { continue; }
			if (trim($val)=="") {continue;}
			$toins[] = "(?,?,?,?)";
			array_push($qarr, $id, 'offline', $stu, $val);
		}
		if (count($toins)>0) {
			$query = "INSERT INTO imas_grades (gradetypeid,gradetype,userid,score) VALUES ".implode(',',$toins)." ON DUPLICATE KEY UPDATE score=VALUES(score)";
			$stm = $DBH->prepare($query);
			$stm->execute($qarr);
		}
	}
	if (isset($_POST['usrcomments']) || isset($_POST['score']) || isset($_POST['newscore'])) {
		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/gradebook.php?".Sanitize::fullQueryString($_SERVER['QUERY_STRING']) . "&r=" . Sanitize::randomQueryStringParam());
		exit;
	}
}



//DISPLAY
require_once "gbtable2.php";
require_once "../includes/htmlutil.php";

$placeinhead = '<script type="text/javascript">
var cid = '.Sanitize::onlyInt($cid).';
var stu = '.Sanitize::onlyInt($stu).';
var basesite = "'.$GLOBALS['basesiteurl'] . '/course/gradebook.php";
var gbmodebase = '.Sanitize::onlyInt($gbmode).';
var gbfields = '.json_encode(gbmodeJsFields()).';
var gbmod = {
	"hidenc": '.Sanitize::onlyInt($hidenc).',
	"availshow": '.Sanitize::onlyInt($availshow).',
	"hidelocked": '.Sanitize::onlyInt($hidelocked).',
	"links": '.Sanitize::onlyInt($links).',
	"pts": '.Sanitize::onlyInt($showpercents).',
	"fullwidth": '.($usefullwidth ? 1 : 0).',
	"headerlockdef": '.Sanitize::onlyInt($headerlockdef).',
	"showpics": '.Sanitize::onlyInt($showpics).'};
</script>';
$placeinhead .= '<style>
 dl.inlinedl dt,dl.inlinedl dd {
	 display: inline; margin: 0;
 }
 dl.inlinedl dt {
	font-weight: bold;
 }
 ul.inlineul {
	 display: inline; list-style: none; padding: 0px;
 }
 ul.inlineul li {
	 display: inline;
 }
 ul.inlineul li::after { content: ", "; }
 ul.inlineul li:last-child::after { content: ""; }
 button.prevnext { margin: 0; padding: 2px 6px;}
 </style>';	
if ($canviewall) {
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/stemwords.js?v=20261224"></script>';
	$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/gradebook.js?v=123001"></script>';
}

if (isset($studentid) || $stu!=0) { //show student view
	if (isset($studentid)) {
		$stu = $userid;
		$includetimelimit = true;
		$includeduedate = true;
	}
	$pagetitle = _('Gradebook');
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=20261230\"></script>\n";
	$placeinhead .= '<script type="text/javascript">
		function showfb(id,type,uid,link) {
			if (type=="all") {
				GB_show(_("Feedback"), "showfeedbackall.php?cid="+cid+"&stu="+id, 600, 600);
			} else if (type=="F") {
				GB_show(_("Feedback"), "viewforumgrade.php?embed=true&cid="+cid+"&uid="+uid+"&fid="+id, 600, 600);
			} else if (type=="A2") {
				GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+id+"&uid="+uid+"&link="+link, 600, 600);
			} else {
				GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+id, 600, 600);
			}
			return false;
		}
	</script>';
	// reflow the student detail table into one card per item on narrow screens
	$placeinhead .= '<style>
	@media screen and (max-width: 600px) {
		table.gbstu, table.gbstu tbody, table.gbstu thead, table.gbstu thead tr {
			display: block;
		}
		table.gbstu thead th {
			display: none;
		}
		table.gbstu tbody tr {
			display: flex;
			flex-wrap: wrap;
			align-items: baseline;
			column-gap: .75em;
			margin-top: 4px;
			padding-bottom: 2px;
			border: 1px solid currentColor;
		}
		table.gbstu tbody tr > * {
			border: 0;
		}
		table.gbstu tbody th[scope=row] {
			flex: 1 1 calc(100% - 3em);
			box-sizing: border-box;
			font-weight: bold;
		}
		/* instructor view: checkbox cell sits on the same line as the item name */
		table.gbstu:not(.gbtot) tbody td:first-child {
			flex: 0 0 2em;
			box-sizing: border-box;
			padding: 0;
			text-align: center;
		}
		table.gbstu tbody th[scope=row]:first-child, table.gbtot tbody tr > :first-child {
			flex-basis: 100%;
			font-weight: bold;
		}
		table.gbstu tbody td:empty {
			display: none;
		}
		table.gbstu td[data-label]::before {
			content: attr(data-label) ": ";
			font-weight: bold;
		}
	}
	</style>
	<script>
	// label each cell with its column header text, for the narrow-screen layout
	document.addEventListener("DOMContentLoaded", function() {
		document.querySelectorAll("table.gbstu").forEach(labelTableCells);
	});
	</script>';

	$stemTabPage = !$isteacher && !$istutor;
	require_once "../header.php";
	$stemStuName = $stemFirstName = '';
	if ($isteacher || $istutor) {
		$stm = $DBH->prepare('SELECT u.FirstName, u.LastName FROM imas_users AS u JOIN imas_students AS s ON s.userid = u.id WHERE u.id = ? AND s.courseid = ?');
		$stm->execute([$stu, $cid]);
		if ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$stemStuName = $row[0] . ' ' . $row[1];
			$stemFirstName = $row[0];
		}
	}
	if (isset($_GET['from']) && $_GET['from']=="listusers") {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo " <a href=\"listusers.php?cid=$cid\">Students</a> &gt; ", Sanitize::encodeStringForDisplay($stemStuName !== '' ? $stemStuName : _('Student Grade Detail')), "</div>\n";
	} else if (($_GET['from'] ?? '') === 'course' && ($isteacher || $istutor)) { // the list on the class page
		echo '<div class=breadcrumb>', $curBreadcrumb, ' &gt; ', Sanitize::encodeStringForDisplay($stemStuName !== '' ? $stemStuName : _('Student Detail')), '</div>';
	} else if ($isteacher || $istutor) {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo " <a href=\"gradebook.php?stu=0&cid=$cid\">Gradebook</a> &gt; ", Sanitize::encodeStringForDisplay($stemStuName !== '' ? $stemStuName : _('Student Detail')), "</div>";
	} else {
        echo "<div class=breadcrumb>";
        echo $curBreadcrumb;
		echo _('Grades'), "</div>";
	}
	if ($stu==-1) {
		echo '<div id="headergradebook" class="pagetitle"><h1>', _('Class averages'), ' </h1></div>';
	} else {
		$stemHelpRow = null;
		if ($isteacher) {
			require_once "../includes/stemprogress.php";
			foreach (stemNeedsHelp($cid) as $row) {
				if ($row['uid'] == $stu) {
					$stemHelpRow = $row;
				}
			}
		} else if (!$istutor) { // the teacher's title stands on one line with the way to the next student
			echo '<div id="headergradebook" class="pagetitle stem-title-row"><h1>', _('Your grades'), '</h1></div>';
		}
	}
	ob_start();
	if ($canviewall) {
		echo '<details class="noborder stem-gb-display"><summary>', $catfilter == -1 ? _('Filter') : _('Filter (on)'), '</summary><div class="stem-gradebook-filters">';
		echo '<span class="sr-only">Note changing these filters will reload the page</span>';
		echo '<label>',_('Category'), ' <select id="filtersel" onchange="chgfilter()">';
		echo '<option value="-1" ';
		if ($catfilter==-1) {echo "selected=1";}
		echo '>', _('All'), '</option>';
		echo '<option value="0" ';
		if ($catfilter==0) { echo "selected=1";}
		echo '>', _('Default'), '</option>';
		$stm = $DBH->prepare("SELECT id,name FROM imas_gbcats WHERE courseid=:courseid ORDER BY name");
		$stm->execute(array(':courseid'=>$cid));
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
			if ($catfilter==$row[0]) {echo "selected=1";}
			echo '>'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
		}
		echo '<option value="-2" ';
		if ($catfilter==-2) {echo "selected=1";}
		echo '>', _('Category Totals'), '</option>';
		echo '</select></label>';
		echo '<label>', _('Assignments outside totals'), " <select id=\"hidenc\" onchange=\"chggbfilters()\">";
		echo "<option value=0 "; writeHtmlSelected($hidenc,0); echo ">", _('Show all'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($hidenc,1); echo ">", _('Show student-visible assignments'), "</option>";
		echo "<option value=2 "; writeHtmlSelected($hidenc,2); echo ">", _('Hide all'), "</option>";
		echo "</select></label>";
		echo '<label>', _('Which assignments'), " <select id=\"availshow\" onchange=\"chggbfilters()\">";
		echo "<option value=0 "; writeHtmlSelected($availshow,0); echo ">", _('Past due'), "</option>";
		echo "<option value=3 "; writeHtmlSelected($availshow,3); echo ">", _('Past &amp; Attempted'), "</option>";
		echo "<option value=4 "; writeHtmlSelected($availshow,4); echo ">", _('Available Only'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($availshow,1); echo ">", _('Past &amp; Available'), "</option>";
		echo "<option value=2 "; writeHtmlSelected($availshow,2); echo ">", _('All'), "</option></select></label>";
		echo '<label>', _('Links'), " <select id=\"linktoggle\" onchange=\"chglinktoggle()\">";
		echo "<option value=0 "; writeHtmlSelected($links,0); echo ">", _('View/Edit'), "</option>";
		echo "<option value=1 "; writeHtmlSelected($links,1); echo ">", _('Scores'), "</option></select></label>";
		echo '<input type="hidden" id="toggle4" value="'.$showpics.'" />';
		echo '<input type="hidden" id="toggle5" value="'.$hidelocked.'" />';
		echo "</div></details>";
	}
	$stemFilters = ob_get_clean();
	gbstudisp($stu); // the filters are in its "More"
	echo $stemStuTools ?? '';
	if ($stu == -1) {
		echo $stemFilters;
	}
	if ($canviewall) {
		echo '<script>stemStudentGrades();</script>';
	}
	require_once "../footer.php";

} else { //show instructor view
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=20261230\"></script>\n";
	
	$showwidthtoggle = (strpos($coursetheme, '_fw')!==false);

	$placeinhead .= "<style type=\"text/css\"> table.gb { margin: 0px; } div.trld {display:table-cell;vertical-align:middle;white-space: nowrap;} </style>";
	$placeinhead .= '<style type="text/css"> .dropdown-header, .dropdown-group {  font-size: inherit;  padding: 3px 10px;}</style>';
	$stemTabPage = true;

	require_once "../header.php";
    echo "<div class=breadcrumb>";
    echo $curBreadcrumb;
    echo _('Gradebook'), "</div>";
	echo "<form id=\"qform\" method=post action=\"gradebook.php?cid=$cid\">";

	echo '<div id="headergradebook" class="pagetitle stem-title-row"><h1>', _('Gradebook'), ' <span class="noticetext" id="newflag" style="font-size: 70%" >';
	if (($coursenewflag&1)==1) {
		echo _('New');
	}
	echo '</span></h1>';
	$stemHelp = [];
	$stemUngradedNow = null;
	if ($isteacher) {
		require_once "../includes/stemprogress.php";
		$stemUngradedNow = stemWaiting($cid); // decoded once, used for the count, the list and the table
		foreach (stemNeedsHelp($cid, $stemUngradedNow) as $row) {
			$stemHelp[$row['uid']] = $row;
		}
	}
	echo '<div class="stem-title-actions">';
	if ($isteacher) {
		echo stemGradeButton(stemWaitingList($cid, $stemUngradedNow), $cid, '../');
	}
	// each choice in here takes effect at once
	echo '<details class="stem-menu-button noborder" id="stem-gb-filter"><summary>', $catfilter == -1 ? _('Filter') : _('Filter (on)'), '</summary>';
	echo '<div class="stem-tool-panel stem-gradebook-filters" role="group" aria-label="'._('Gradebook filters').'">';
	if (count($stemHelp) > 0) {
		echo '<label>', _('Students'), ' <select id="stem-gb-help"><option value="">', _('All students'), '</option><option value="help">',
			stemHelpCount(count($stemHelp)), '</option></select></label>';
	}
    if ($isteacher) {
		echo '<label>', _('Score colors'), ' <select id="colorsel" onchange="updateColors(this)">';
		echo '<option value="0">', _('None'), '</option>';
		for ($j=50;$j<90;$j+=($j<70?10:5)) {
			for ($k=$j+($j<70?10:5);$k<100;$k+=($k<70?10:5)) {
				echo "<option value=\"$j:$k\" ";
				if ("$j:$k"==$colorize) {
					echo 'selected="selected" ';
				}
				echo ">$j/$k</option>";
			}
		}
		echo '<option value="-1:-1" ';
		if ($colorize == "-1:-1") { echo 'selected="selected" ';}
		echo '>', _('Active'), '</option>';
        echo '<option value="-2:-2" ';
		if ($colorize == "-2:-2") { echo 'selected="selected" ';}
		echo '>', _('NC'), '</option>';
		echo '</select></label>';

	}
	echo '<span class="sr-only">Note changing these filters will reload the page</span>';
	echo '<label>', _('Category'), ' <select id="filtersel" onchange="chgfilter()">';
	echo '<option value="-1" ';
	if ($catfilter==-1) {echo "selected=1";}
	echo '>', _('All'), '</option>';
	echo '<option value="0" ';
	if ($catfilter==0) { echo "selected=1";}
	echo '>', _('Default'), '</option>';
	$stm = $DBH->prepare("SELECT id,name FROM imas_gbcats WHERE courseid=:courseid ORDER BY name");
	$stm->execute(array(':courseid'=>$cid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
		if ($catfilter==$row[0]) {echo "selected=1";}
		echo '>'.Sanitize::encodeStringForDisplay($row[1]).'</option>';
	}
	echo '<option value="-2" ';
	if ($catfilter==-2) {echo "selected=1";}
	echo '>', ('Category Totals'), '</option>';
	echo '</select></label>';
	echo '<label>', _('Assignments outside totals'), " <select id=\"hidenc\" onchange=\"chggbfilters()\">";
	echo "<option value=0 "; writeHtmlSelected($hidenc,0); echo ">", _('Show all'), "</option>";
	echo "<option value=1 "; writeHtmlSelected($hidenc,1); echo ">", _('Show student-visible assignments'), "</option>";
	echo "<option value=2 "; writeHtmlSelected($hidenc,2); echo ">", _('Hide all'), "</option>";
	echo "</select></label>";
	echo '<label>', _('Which assignments'), " <select id=\"availshow\" onchange=\"chggbfilters()\">";
	echo "<option value=0 "; writeHtmlSelected($availshow,0); echo ">", _('Past due'), "</option>";
	echo "<option value=3 "; writeHtmlSelected($availshow,3); echo ">", _('Past &amp; Attempted'), "</option>";
	echo "<option value=4 "; writeHtmlSelected($availshow,4); echo ">", _('Available Only'), "</option>";
	echo "<option value=1 "; writeHtmlSelected($availshow,1); echo ">", _('Past &amp; Available'), "</option>";
	echo "<option value=2 "; writeHtmlSelected($availshow,2); echo ">", _('All'), "</option></select></label>";

	echo '<label>', _('Locked-out students'), ' <select id="lockedtoggle" onchange="chglockedtoggle()">';
	echo '<option value=0 ', ($hidelocked==0?'selected':''), '>', _('Show'), '</option>';
	echo '<option value=1 ', ($hidelocked==1?'selected':''), '>', _('Hide'), '</option></select></label>';
	$togglehtml = '<details class="noborder stem-gb-display"><summary>' . _('Display options') . '</summary><div class="gbtoggle" id="gb-display-options">';
	$togglehtml .= '<div role=radiogroup aria-labelledby=toghdrlbl>';
	$togglehtml .= '<div id=toghdrlbl class="dropdown-header">'._('Headers').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="hdrs" value=1>'._('Locked').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="hdrs" value=0>'._('Unlocked').'</label>';
	$togglehtml .= '</div></div>';

	if ($showwidthtoggle) {
		$togglehtml .= '<div role=radiogroup aria-labelledby=togpgwlbl id=pgwgroup>';
		$togglehtml .= '<div id=togpgwlbl class="dropdown-header">'._('Width').'</div><div class="dropdown-group">';
		$togglehtml .= '<label><input type=radio name="pgw" value=0>'._('Fixed').'</label><br/>';
		$togglehtml .= '<label><input type=radio name="pgw" value=1>'._('Full').'</label>';
		$togglehtml .= '</div></div>';
	}

	$togglehtml .= '<div role=radiogroup aria-labelledby=togptslbl>';
	$togglehtml .= '<div id=togptslbl class="dropdown-header">'._('Scores').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="pts" value=0>'._('Points').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pts" value=1>'._('Percent').'</label>';
	$togglehtml .= '</div></div>';

	$togglehtml .= '<div role=radiogroup aria-labelledby=toglinkslbl>';
	$togglehtml .= '<div id=toglinkslbl class="dropdown-header">'._('Links').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="links" value=0>'._('View/Edit').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="links" value=1>'._('Summary').'</label>';
	$togglehtml .= '</div></div>';

	$togglehtml .= '<div role=radiogroup aria-labelledby=togpicslbl>';
	$togglehtml .= '<div id=togpicslbl class="dropdown-header">'._('Pictures').'</div><div class="dropdown-group">';
	$togglehtml .= '<label><input type=radio name="pics" value=0>'._('None').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pics" value=1>'._('Small').'</label><br/>';
	$togglehtml .= '<label><input type=radio name="pics" value=2>'._('Large').'</label>';
	$togglehtml .= '</div></div>';

	if ($isteacher) {
		$togglehtml .= '<div role=radiogroup aria-labelledby=tognewflaglbl>';
		$togglehtml .= '<div id=tognewflaglbl class="dropdown-header">'._('New Flag').'</div><div class="dropdown-group">';
		$togglehtml .= '<label><input type=radio name="newflag" value=0>'._('Off').'</label><br/>';
		$togglehtml .= '<label><input type=radio name="newflag" value=1>'._('On').'</label>';
		$togglehtml .= '</div></div>';
	}
	echo $togglehtml, '</div></details></div></details>';
	if ($isteacher) {
		$stemMore = [
			['report-ungraded.php?cid=' . $cid, _('Grade work')],
			['addgrades.php?cid=' . $cid . '&gbitem=new&grades=all', _('Add scores from paper')],
			['chgoffline.php?cid=' . $cid, _('Scores from paper')],
			['gbcomments.php?cid=' . $cid . '&stu=0', _('Overall feedback')],
			['gb-export.php?cid=' . $cid . '&export=true', _('Export grades')],
			['gbsettings.php?cid=' . $cid, _('Gradebook settings')],
		];
		if (strlen(getenv('IMATHAS_BOOKSHELF_FEEDBACK_SECRET') ?: '') >= 32) {
			$stemMore[] = ['https://oerbookshelf.app/class-learning-profiles?course=' . (int) $cid, _('Student learning profiles')];
		}
		$stemMore[] = ['#stem-gb-bulk', _('Select students')];
		require_once "../includes/stemclasstools.php";
		$stemMore['stem-phone-only'] = ['#stem-gb-filter', _('Filter')];
		echo stemToolPanel(_('More for this gradebook'), [$stemMore]);
	}
	echo '</div></div>';
	if ($isdiag) {
		echo "<a href=\"gb-testing.php?cid=$cid\">", _('View diagnostic gradebook'), "</a>";
	}
	echo '<script type="text/javascript">
	$(function() {
		$("input[name=hdrs][value='.($headerslocked?1:0).']").prop("checked", true);
		$("input[name=pts][value='.($showpercents?1:0).']").prop("checked", true);
		$("input[name=links][value='.Sanitize::onlyInt($links).']").prop("checked", true);
		$("input[name=pics][value='.Sanitize::onlyInt($showpics).']").prop("checked", true);
		$("input[name=newflag][value='.(($coursenewflag&1)==1?1:0).']").prop("checked", true);
		$("input[name=pgw][value='.(empty($_COOKIE["gbfullw-$cid"])?0:1).']").prop("checked", true);
		setupGBpercents();';
		if ($isteacher && $colorize != '0' && $colorize != null) {
			echo '$("#myTable").hide();';
			echo 'updateColors(document.getElementById("colorsel"));';
			echo '$("#myTable").show();';
		}
		echo '
	});
	</script>';

	$includelastchange = false;  //don't need it for instructor view
	gbinstrdisp();
	if ($isteacher) {
		echo '<div class="cpmid gradebook-toolbar stem-gb-bulk" id="stem-gb-bulk" hidden>';
		echo '<strong><span class="stem-ticked">0</span> ', _('selected'), '</strong> <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'checked[]\',true)">', _('Select all'), '</button> <button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'checked[]\',false)">', _('Clear'), '</button> ';
		echo '<span class="dropdown">';
		echo ' <button type="button" class="dropdown-toggle arrow-down stem-needs-tick" id="dropdownMenuWithsel" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
		echo _('Actions'), '</button>';
		echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenuWithsel">';
		echo ' <li><a href="#" onclick="postGBform(\'Message\');return false;" title="',_("Send a message to the selected students"),'">', _('Message'), "</a></li>";
		if (!isset($CFG['GEN']['noEmailButton'])) {
			echo ' <li><a href="#" onclick="postGBform(\'E-mail\');return false;" title="',_("Send e-mail to the selected students"),'">', _('E-mail'), "</a></li>";
		}
		echo ' <li><a href="#" onclick="copyemails();return false;" title="',_("Copy e-mail addresses of the selected students"),'">', _('Copy E-mails'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Make Exception\');return false;" title="',_("Give the selected students more time"),'">',_('Give more time'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Print report\');return false;" title="',_("Generate printable grade reports"),'">', _('Print report'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Lock\');return false;" title="',_("Lock selected students out of the course"),'">', _('Lock'), "</a></li>";
		echo ' <li><a href="#" onclick="postGBform(\'Unlock\');return false;" title="',_("Un-Lock selected students from the course"),'">', _('Un-Lock'), "</a></li>";
		if (!isset($CFG['GEN']['noInstrUnenroll'])) {
			echo '<li role="separator" class="divider"></li>';
			echo ' <li><a href="#" onclick="postGBform(\'Unenroll\');return false;" title="',_("Unenroll the selected students"),'">', _('Unenroll'), "</a></li>";
		}

		echo '</ul></span> <button type="button" class="stem-gb-done">', _('Done'), '</button></div>';

		/*echo _('With Selected:'), '  <button type="submit" name="posted" value="Print Report" title="',_("Generate printable grade reports"),'">',_('Print Report'),'</button> ';
		if (!isset($CFG['GEN']['noEmailButton'])) {
			echo '<button type="submit" name="posted" value="E-mail" title="',_("Send e-mail to the selected students"),'">',_('E-mail'),'</button> ';
		}
		echo '<button type="button" name="posted" value="Copy E-mails" title="',_("Copy e-mail addresses of the selected students"),'" onclick="copyemails()">',_('Copy E-mails'),'</button> ';
		echo '<button type="submit" name="posted" value="Message" title="',_("Send a message to the selected students"),'">',_('Message'),'</button> ';

		if (!isset($CFG['GEN']['noInstrUnenroll'])) {
			echo '<button type="submit" name="posted" value="Unenroll" title="',_("Unenroll the selected students"),'">',_('Unenroll'),'</button> ';
		}
		echo '<button type="submit" name="posted" value="Lock" title="',_("Lock selected students out of the course"),'">',_('Lock'),'</button> ';
		echo '<button type="submit" name="posted" value="Make Exception" title="',_("Give the selected students more time"),'">',_('Give more time'),'</button> ';
		*/
	}
	echo "</form>";
	echo '<script>stemGradebook();</script>';
	echo "</div>";
	require_once "../footer.php";

	/*if ($isteacher) {
		echo "<div class=cp>";
		echo "<a href=\"addgrades.php?cid=$cid&gbitem=new&grades=all\">Add scores from paper</a><br/>";
		echo "<a href=\"gradebook.php?stu=$stu&cid=$cid&export=true\">Export Gradebook</a><br/>";
		echo "Email gradebook to <a href=\"gradebook.php?stu=$stu&cid=$cid&emailgb=me\">Me</a> or <a href=\"gradebook.php?stu=$stu&cid=$cid&emailgb=ask\">to another address</a><br/>";
		echo "<a href=\"gbsettings.php?cid=$cid\">Gradebook Settings</a>";
		echo "<div class=clear></div></div>";
	}
	*/
}

// What sets an assignment apart: not counted, extra credit, practice
function stemColumnNote($col) {
	$notes = [];
	if ($col[4]==0 || $col[4]==3) {
		$notes[] = _('not counted');
	} else if ($col[4]==2) {
		$notes[] = _('extra credit');
	}
	if ($col[5]==1 && $col[6]==0) {
		$notes[] = _('practice');
	}
	return $notes ? stemNote(implode(', ', $notes)) : '';
}

// Whether past-due work with no score is a 0 in the total: not when it is dropped, or in a part that adds nothing
function stemCountsAsZero($gbt, $i, $row = 1, $mode = 0) {
	$col = $gbt[0][1][$i];
	if ($col[4] != 1 || $col[2] <= 0 || (($gbt[$row][1][$i][5] ?? 0) & (1 << $mode))) {
		return false;
	}
	if ($gbt[0][4][0] == 1) { // weighted
		foreach ($gbt[0][2] as $cat) {
			if ($cat[1] == $col[1]) {
				return ($cat[11] ?? 0) > 0;
			}
		}
	}
	return true;
}

// "10 points"
function stemPossible($col) {
	return $col[2] . '&nbsp;' . ($col[2]==1 ? _('point') : _('points'));
}

// A total: "40 of 50 (80%)", or the percent alone where points don't add up to it
function stemTotalCell($got, $possible, $points) {
	if ($possible <= 0) {
		return _('Nothing yet');
	}
	return $points ? stemScore($got, $possible) : stemPercent($got, $possible);
}

function gbstudisp($stu) {
	global $DBH,$CFG,$hidenc,$cid,$gbmode,$availshow,$isteacher,$istutor,$catfilter,$imasroot,$canviewall,$urlmode;
	global $includeduedate, $includelastchange,$latepasshrs,$latepasses,$hidelocked,$exceptionfuncs,$stemPrinting;
	global $assessGbUrl, $assessUrl,$staticroot,$stemStuName,$stemFirstName,$stemHelpRow,$stemFilters;

	// one student's grades as a teacher or tutor reads them on screen: a name, a score, a date
	$stemStaff = $stu>0 && ($isteacher || $istutor) && empty($stemPrinting);
	if ($availshow==4) {
		$availshow=1;
		$hidepast = true;
	} else {
        $hidepast = false;
    }
	$equivavailshow = $availshow;
	if ($availshow == 3) {
		$equivavailshow = 1; // treat past & attempted like past & available
	}

	$now = time();
	$hasoutcomes = false;
	if ($stu>0) {
		$stm = $DBH->prepare("SELECT showlatepass,latepasshrs,outcomes FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		list($showlatepass,$latepasshrs,$outcomedata) = $stm->fetch(PDO::FETCH_NUM);
		if ($outcomedata!='') {
			$outcomes = unserialize($outcomedata);
			if (is_array($outcomes) && count($outcomes)>0) {
				$hasoutcomes = true;
			}
		}
		$query = "SELECT imas_students.gbcomment,imas_students.gbinstrcomment,imas_users.email,imas_students.latepass,imas_students.section,imas_students.lastaccess,imas_students.latepassmult FROM imas_students,imas_users WHERE ";
		$query .= "imas_students.userid=imas_users.id AND imas_users.id=:id AND imas_students.courseid=:courseid";
		$stm = $DBH->prepare($query);
		$stm->execute(array(':id'=>$stu, ':courseid'=>$_GET['cid']));
		if ($stm->rowCount()==0) { //shouldn't happen
			echo 'Invalid student id';
			require_once "../footer.php";
			exit;
		}
		list($gbcomment,$gbinstrcomment,$stuemail,$latepasses,$stusection,$lastaccess,$latepassmult) = $stm->fetch(PDO::FETCH_NUM);
		$latepasshrs = $latepasshrs * $latepassmult;
	}
	$curdir = rtrim(dirname(__FILE__), '/\\');

	$gbt = gbtable($stu);
	$stemWaiting = $stemUnfinished = [];
	if ($stu > 0) {
		require_once "../includes/stemprogress.php";
		$stemWaiting = stemWaiting($cid, $stu);
		$stemUnfinished = stemUnfinished($cid, $stu);
	}

    if ($GLOBALS['myrights'] === 100 && !empty($_GET['showgbt'])) {
        print_r($gbt);
    }

	if ($stu>0) {
		$stemPicture = '';
		if ($stemStaff) {
			ob_start(); // goes on the title's line
		}
		echo '<div class="stem-stu-switch">';
		if ($isteacher || $istutor) {
			if ($gbt[1][0][1] != '') {
				$stm = $DBH->prepare("SELECT usersort FROM imas_gbscheme WHERE courseid=:courseid");
				$stm->execute(array(':courseid'=>$cid));
				$usersort = $stm->fetchColumn(0);
			} else {
				$usersort = 1;
			}

			if ($gbt[1][4][2]==1) {
				if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
					$stemPicture = "<img class=\"pii-image\" src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles/userimg_sm{$gbt[1][4][0]}.jpg\" onclick=\"togglepic(this)\" class=\"mida\" alt=\"User picture\"/> ";
				} else {
					$stemPicture = "<img class=\"pii-image\" src=\"$imasroot/course/files/userimg_sm{$gbt[1][4][0]}.jpg\" style=\"float: left; padding-right:5px;\" onclick=\"togglepic(this)\" class=\"mida\" alt=\"User picture\"/>";
				}
				if (!$stemStaff) {
					echo $stemPicture;
				}
			}
			$query = "SELECT iu.id,iu.FirstName,iu.LastName,istu.section FROM imas_users AS iu JOIN imas_students as istu ON iu.id=istu.userid WHERE istu.courseid=:courseid ";
			if ($hidelocked) {
				$query .= "AND (istu.locked=0 OR iu.id=:uid) ";
			}
			if ($usersort==0) {
				$query .= "ORDER BY istu.section,iu.LastName,iu.FirstName";
			} else {
				$query .= "ORDER BY iu.LastName,iu.FirstName";
			}
			$query .= " LIMIT 200";
			$stm = $DBH->prepare($query);
			if ($hidelocked) {
				$stm->execute(array(':courseid'=>$cid, ':uid'=>$stu));
			} else {
				$stm->execute(array(':courseid'=>$cid));
			}

			$stulist = $stm->fetchAll(PDO::FETCH_NUM);
			if (count($stulist) >= 200 || !empty($stemPrinting)) {
				// too many students for a select, or a printed report: just show the name
				echo '<strong class="pii-full-name">'.Sanitize::encodeStringForDisplay($gbt[1][0][0]).'</strong>';
			} else {
			$stuidx = array_search($stu, array_column($stulist, 0));
			echo '<button type="button" class="prevnext" id="prevstu"'.($stuidx===0?' disabled':'').' onclick="stepstu(-1)" title="'._('Previous student').'"><span aria-hidden="true">&#8249;</span> <span class="stem-stu-word">'._('Previous').'<span class="sr-only"> '._('student').'</span></span></button> ';
			// the title already says who this is, so the list of students shows how far along it is
			echo '<span class="stem-stu-pick">', $stemStaff && $stuidx !== false ? '<span aria-hidden="true">' . sprintf(_('%1$d of %2$d'), $stuidx + 1, count($stulist)) . '</span>' : '', '<select id="userselect" class="pii-full-name" onchange="chgstu(this)" aria-label="'._('Student to display. Will reload the page.') .'">';
			$lastsec = '';
			foreach ($stulist as $row) {
				if ($row[3]!='' && $row[3]!=$lastsec && $usersort==0) {
					if ($lastsec=='') {echo '</optgroup>';}
					echo '<optgroup label="Section '.Sanitize::encodeStringForDisplay($row[3]).'">';
					$lastsec = $row[3];
				}
				echo '<option value="'.Sanitize::encodeStringForDisplay($row[0]).'"';
				if ($row[0]==$stu) {
					echo ' selected="selected"';
				}
				echo '>'.Sanitize::encodeStringForDisplay($row[1].' '.$row[2]).'</option>';
			}
			if ($lastsec!='') {echo '</optgroup>';}
			echo '</select></span>';
			echo ' <button type="button" class="prevnext" id="nextstu"'.($stuidx===count($stulist)-1?' disabled':'').' onclick="stepstu(1)" title="'._('Next student').'"><span class="stem-stu-word">'._('Next').'<span class="sr-only"> '._('student').'</span></span> <span aria-hidden="true">&#8250;</span></button>';
			}
			echo '<img id="updatingicon" style="display:none" src="'.$staticroot.'/img/updating.gif" alt="Updating..."/>';
		} else {
			$now = time();
		}

		if (!$stemStaff && $stusection!='') {
			echo ' <span class="small">Section: '.Sanitize::encodeStringForDisplay($stusection).'.</span>';
		}
		echo '</div>';
		if ($stemStaff) {
			echo stemStudentMore($stu, $stuemail, in_array(1, array_column($gbt[0][1], 6)));
			$stemSwitch = ob_get_clean();
			echo '<div id="headergradebook" class="pagetitle stem-title-row"><h1>', Sanitize::encodeStringForDisplay($stemStuName !== '' ? $stemStuName : _('Student grades')), '</h1>';
			echo '<div class="stem-title-actions">', $stemSwitch, '</div></div>';
			echo '<div class="stem-standing', $stemHelpRow ? ' stem-why' : '', '">', $stemPicture, '<div>';
			if (!$hidepast) {
				$stemRules = stemGradeSoFar($gbt, $stemWaiting, $canviewall);
			}
			if ($stemHelpRow) {
				echo '<p>', Sanitize::encodeStringForDisplay(implode(', ', stemHelpWhy($stemHelpRow))), '</p>';
			}
			if ($stusection != '') {
				echo '<p>', sprintf(_('Section %s'), Sanitize::encodeStringForDisplay($stusection)), '</p>';
			}
			echo '</div>';
			if ($isteacher) {
				echo '<div class="stem-help-do"><button type="button"', $stemHelpRow ? ' class="primary"' : '', ' onclick="GB_show(\'', _('Send message'), "','$imasroot/course/sendmsgmodal.php?to=", Sanitize::onlyInt($stu), '&amp;sendtype=msg&amp;cid=', Sanitize::courseId($cid),
					"',800,'auto',true,'',null,{label:'", _('Send message'), '\',func:\'sendmsg\'})">', Sanitize::encodeStringForDisplay(sprintf(_('Message %s'), $stemFirstName)), '</button>';
				echo stemHelpActions($cid, ['uid' => $stu, 'name' => '', 'late' => $stemHelpRow['late'] ?? []], false, empty($stemHelpRow['late']) ? "gradebook.php?cid=$cid&massexception=1&uid=" . Sanitize::onlyInt($stu) : ''), '</div>';
			}
			echo '</div>';
			ob_start(); // shown after the tables
			echo '<details class="stem-gb-options" id="stem-stu-notes"', (trim($gbcomment) != '' ? ' open' : ''), '><summary>',
				$isteacher ? _('Overall feedback and notes') : _('Overall feedback'), '</summary>';
			echo '<p class="small">', _('Username: '), Sanitize::encodeStringForDisplay($gbt[1][0][1]), '. ', _('Last sign-in: '),
				($lastaccess>0) ? stemDate($lastaccess) : _('Never'), '.</p>';
		}

		if (trim($gbcomment)!='' || $isteacher) {
			if ($isteacher) {
				echo "<form method=post action=\"gradebook.php?".Sanitize::encodeStringForDisplay($_SERVER['QUERY_STRING'])."\">";
				echo '<label for="usrcomments">'._('Overall feedback, shown with their grades').'</label>: '.  "<input type=submit value=\"", _('Save feedback'), "\"> ";
				echo '<button type=button aria-controls=instrcommentwrap class=togglecontrol>';
				if ($gbinstrcomment=='') {
					echo _('Add teacher note');
				} else {
					echo _('View teacher note');
				}
				echo '</button> <br/>';
				echo "<textarea name=\"usrcomments\" id=\"usrcomments\" rows=3 cols=60>" . Sanitize::encodeStringForDisplay($gbcomment, true) . "</textarea>";
				echo '<div id=instrcommentwrap style="display:none;"><label for=instrnote>'._('Teacher note, not shown to the student').'</label> <button type=submit>'. _('Update note') .'</button><br>';
				echo "<textarea name=\"instrnote\" id=\"instrnote\" rows=3 cols=60>" . Sanitize::encodeStringForDisplay($gbinstrcomment, true) . "</textarea>";
				echo '</div>';
				echo '</form>';
			} else {
				echo "<div style=\"clear:both;\" class=\"tabpanel\">" . Sanitize::encodeStringForDisplay($gbcomment) . "</div><br/>";
			}
		}
		$lpmsg = '';
		if ($showlatepass==1) {
			if ($latepasses==0) {
				$lpmsg = _('No LatePasses available');
			} else if ($latepasses>1) {
				$lpmsg = sprintf(_('%d LatePasses available'), $latepasses);
			} else {
				$lpmsg = _('One LatePass available');
			}
		}
		if ($stemStaff) {
			echo '</details>';
			$GLOBALS['stemStuTools'] = ob_get_clean();
		}
		if (!$isteacher && !$istutor) {
			echo Sanitize::encodeStringForDisplay($lpmsg);
		}
		// not on a report that may be handed out
		if (!$hidepast && empty($stemPrinting) && !$stemStaff) {
			echo '<div class="stem-sofar-box">';
			$stemRules = stemGradeSoFar($gbt, $stemWaiting, $canviewall);
			$stemFold = true; // how it adds up goes in the same box, so the list below is held back until that is written
			ob_start();
		}

	}
	echo "<form method=\"post\" id=\"qform\" action=\"gradebook.php?".Sanitize::fullQueryString($_SERVER['QUERY_STRING'])."&uid=" . Sanitize::onlyInt($stu) . "\">";
	//echo "<input type='button' onclick='conditionalColor(\"myTable\",1,50,80);' value='Color'/>";
	// a student reading their own grades gets the narrower student column
	$stemHasComments = false;
	for ($i=0; $stu>0 && $i<count($gbt[0][1]); $i++) {
		$stemHasComments = $stemHasComments || !empty($gbt[1][1][$i][1]);
	}
	if ($stemHasComments && ($isteacher || $istutor)) { // a student has it on each row
		echo '<p class="stem-read-comments"><button type="button" class="linkbutton feedbacksh pointer" onclick="return showfb('.Sanitize::onlyInt($stu).',\'all\')">', _('Read all feedback'), '</button></p>';
	}
	// a student's own past-due work that can still be opened for practice: assignment id => address;
	// and what is still to do, with the button it has on the class page
	$stemPractice = $stemOpen = $stemKinds = $stemClassDue = $stemLateQuizzes = [];
	if ($stu>0 && !$isteacher && !$istutor) {
		require_once '../includes/stemstatus.php';
		$stemMissed = [];
		$stemSkip = null;
		$stemOpen = array_column(stemOpenWork($cid, $stu, isset($_SESSION['stuview']), $stemMissed, $stemSkip, 3650), null, 'aid');
		foreach ($stemMissed as $m) {
			if (!empty($m['pending'])) {
				$stemLateQuizzes[$m['aid']] = $m;
			}
			if (!empty($m['practice'])) {
				$stemPractice[$m['aid']] = $m['url'];
			}
		}
	}
	echo '<table id="myTable" class="gb gbstu', (!$isteacher && !$istutor) ? ' stem-own' : ($stemStaff ? ' stem-stu' : ''), '" style="position:relative;">';
	echo '<thead><tr>';
	$sarr = array();
	if ($stu>0 && $isteacher) {
		echo '<th class="nolabel stem-tick"', $stemStaff ? ' hidden' : '', '><span class="sr-only">'._('Select'). '</span></th>';
	}
	$stemOwn = !$isteacher && !$istutor;
	if ($stu > 0 && $includeduedate) {
		// Students also see types on closed work. In either view compare an individual date with the class date.
		$stemIds = [];
		foreach ($gbt[0][1] as $colnum => $col) {
			if ($col[6] == 0 && (($stemOwn && $col[15] > 1) || ($gbt[1][1][$colnum][6] ?? null) == 1)) {
				$stemIds[] = $col[7];
			}
		}
		if ($stemIds) {
			$ph = Sanitize::generateQueryPlaceholders($stemIds);
			$stm = $DBH->prepare("SELECT id,ver,submitby,displaymethod,enddate FROM imas_assessments WHERE courseid=? AND id IN ($ph)");
			$stm->execute(array_merge([$cid], $stemIds));
			while ($assignment = $stm->fetch(PDO::FETCH_ASSOC)) {
				$stemClassDue[$assignment['id']] = $assignment['enddate'];
				if ($stemOwn && $assignment['ver'] > 1) {
					$stemKinds[$assignment['id']] = stemWorkKind($assignment);
				}
			}
		}
	}
	echo '<th>', _('Assignment'), '</th><th class="stem-num">', _('Score'), '</th>';
	if ($stemStaff) { // the time and the last change are in the row's menu
		$sarr = $isteacher ? "false,'S','N'" : "'S','N'";
	} else if ($stu>0 && $isteacher) {
		echo '<th>', _('Time on questions'), '</th>';
		$sarr = "false,'S','N','N'";
	} else if ($stu==-1) {
		echo '<th>', _('Time on questions'), '</th>';
		$sarr = "'S','N','N'";
	} else {
		$sarr = "'S','N'";
	}
	if ($stu>0) {
		if ($includelastchange && ($isteacher || $istutor) && !$stemStaff) {
			echo '<th>'._('Last change').'</th>';
			$sarr .= ",'D'";
		}
		if ($includeduedate) {
			echo '<th>', $stemOwn && array_filter($stemKinds) ? _('Type and due date') : _('Due'), '</th>';
			$sarr .= ",'D'";
		}
		if (!$stemStaff || $stemHasComments) {
			echo '<th class="nolabel">', $stemOwn ? _('Next step') : _('Feedback'), '</th>';
			$sarr .= ",'N'";
		}
		if ($stemStaff && $isteacher) {
			echo '<th class="nolabel"><span class="sr-only">', _('Options'), '</span></th>';
			$sarr .= ',false';
		}
	}
	echo '</tr></thead><tbody>';
	$stemHasShading = false;
	$stemOrder = []; // one student's rows, held back to go in the order of what there is to do about them
	if ($catfilter>-2) {
		for ($i=0;$i<count($gbt[0][1]);$i++) { //assessment headers
			if (!$isteacher && !$istutor && $gbt[0][1][$i][4]==0) { //skip if hidden
				continue;
			}
			if ($hidenc==1 && $gbt[0][1][$i][4]==0) { //skip NC
				continue;
			} else if ($hidenc==2 && ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3)) {//skip all NC
				continue;
			}
			if ($gbt[0][1][$i][3]>$equivavailshow) {
				continue;
			}
			if ($hidepast && $gbt[0][1][$i][3]==0) {
				continue;
            }
            if (isset($gbt[0][1][$i][17]) && !in_array(strtolower($stusection ?? ''), $gbt[0][1][$i][17])) {
                // is section limited, and this student isn't in the section
                continue;
            }

			ob_start();
			echo '<tr class="grid">';
			if ($stu>0 && $isteacher) {
				if ($gbt[0][1][$i][6]==0) {
					echo '<td class="stem-tick"', $stemStaff ? ' hidden' : '', '><input type="checkbox" name="assesschk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" aria-label="'.Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]).'" /></td>';
				} else if ($gbt[0][1][$i][6]==1) {
					echo '<td class="stem-tick"', $stemStaff ? ' hidden' : '', '><input type="checkbox" name="offlinechk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" aria-label="'.Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]).'" /></td>';
				} else if ($gbt[0][1][$i][6]==2) {
					echo '<td class="stem-tick"', $stemStaff ? ' hidden' : '', '><input type="checkbox" name="discusschk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" aria-label="'.Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]).'" /></td>';
				} else if ($gbt[0][1][$i][6]==3) {
					echo '<td class="stem-tick"', $stemStaff ? ' hidden' : '', '><input type="checkbox" name="exttoolchk[]" value="'.$gbt[0][1][$i][7] .'" id="chkbx'.$i.'" aria-label="'.Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]).'" /></td>';
				} else {
					echo '<td></td>';
				}
			}
			echo '<th class="cat'.Sanitize::onlyInt(($gbt[0][1][$i][1]%10)).'" scope="row">';
			// the name opens the same work the score does; a student who could still use a LatePass gets no shortcut past its warning
			$stemWork = $stu>0 && $gbt[0][1][$i][6]==0 && $gbt[0][1][$i][15]>1 && isset($gbt[1][1][$i][0]) && ($isteacher || $istutor ||
				(!empty($gbt[1][1][$i][2]) && ($latepasses==0 || time()<$gbt[0][1][$i][11])));
			$stemHref = $stemStaff ? stemWorkUrl($gbt, $i, $stu) : '';
			$stemLabel = !$stemWork && $stemHref === '' && $stu>0 && $isteacher && $gbt[0][1][$i][6] >= 0 && $gbt[0][1][$i][6] < 4;
			if ($stemLabel) {
				echo '<label for="chkbx'.$i.'">';
			}

			$showlink = false;
			if ($stemHref !== '') {
				echo '<a href="', Sanitize::encodeStringForDisplay($stemHref), '">';
				$stemWork = true;
			} else if ($stu > 0 && $gbt[0][1][$i][6]==0 && $gbt[0][1][$i][3]==1 && $gbt[1][1][$i][13]==1 && !$isteacher && !$istutor) {
				$showlink = true;
				if ($gbt[0][1][$i][15] > 1) {
					echo '<a href="'.$assessUrl.'?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'"';
				} else {
					echo '<a href="../assessment/showtest.php?cid='.$cid.'&id='.$gbt[0][1][$i][7].'"';
				}
				if (abs($gbt[0][1][$i][13])>0 && $gbt[0][1][$i][15]==1) {
					$tlwrds = '';
					$timelimit = abs($gbt[0][1][$i][13])*$gbt[1][4][4];
					if ($timelimit>3600) {
						$tlhrs = floor($timelimit/3600);
						$tlrem = $timelimit % 3600;
						$tlmin = floor($tlrem/60);
						$tlsec = $tlrem % 60;
						$tlwrds = "$tlhrs " . _('hour');
						if ($tlhrs > 1) { $tlwrds .= "s";}
						if ($tlmin > 0) { $tlwrds .= ", $tlmin " . _('minute');}
						if ($tlmin > 1) { $tlwrds .= "s";}
						if ($tlsec > 0) { $tlwrds .= ", $tlsec " . _('second');}
						if ($tlsec > 1) { $tlwrds .= "s";}
					} else if ($timelimit>60) {
						$tlmin = floor($timelimit/60);
						$tlsec = $timelimit % 60;
						$tlwrds = "$tlmin " . _('minute');
						if ($tlmin > 1) { $tlwrds .= "s";}
						if ($tlsec > 0) { $tlwrds .= ", $tlsec " . _('second');}
						if ($tlsec > 1) { $tlwrds .= "s";}
					} else {
						$tlwrds = $timelimit . _(' second(s)');
					}
					if ($timelimit > $gbt[0][1][$i][11] - $now) {
						echo " onclick='return confirm(\"", sprintf(_('This assessment has a time limit of %s, but that will be restricted by the upcoming due date. Click OK to start or continue working on the assessment.'), $tlwrds), "\")' ";
					} else {
						echo " onclick='return confirm(\"", sprintf(_('This assessment has a time limit of %s.  Click OK to start or continue working on the assessment.'), $tlwrds), "\")' ";
					}
				}
				echo '>';
			} else if ($stemWork) {
				echo '<a href="'.$assessGbUrl.'?'.Sanitize::generateQueryStringFromMap(array('stu'=>$stu, 'cid'=>$cid,
					'aid'=>$gbt[0][1][$i][7], 'uid'=>$gbt[1][4][0])).'">';
			}
			if (!$isteacher && !$istutor && $latepasses>0 && !isset($gbt[1][1][$i][10])) {
				//not started, so no canuselatepass record
				$gbt[1][1][$i][10] = $exceptionfuncs->getCanUseAssessLatePass(array('id'=>$gbt[0][1][$i][7], 'enddate'=>$gbt[0][1][$i][11], 'allowlate'=>$gbt[0][1][$i][12], 'LPcutoff'=>$gbt[0][1][$i][14]));
			}
			$stemPracticeUrl = !$showlink && !$stemWork && $gbt[0][1][$i][6]==0 ? ($stemPractice[$gbt[0][1][$i][7]] ?? '') : '';
			// the name opens that, unless it would end the chance to use a LatePass
			$stemPracticeName = $stemPracticeUrl !== '' && ($latepasses==0 || empty($gbt[1][1][$i][10]));
			if ($stemPracticeName) {
				echo '<a href="../', Sanitize::encodeStringForDisplay($stemPracticeUrl), '">';
			}
			echo $stemOwn && $stu > 0 ? '<!--done-->' : '', Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]);
			if ($showlink || $stemWork || $stemPracticeName) {
				echo '</a>';
			}
			if ($stemLabel) {
				echo '</label>';
			}
			$afterduelatepass = false;
			/*if (!$isteacher && !$istutor && $latepasses>0  &&	(
				(isset($gbt[1][1][$i][10]) && $gbt[1][1][$i][10]>0 && !in_array($gbt[0][1][$i][7],$viewedassess)) ||  //started, and already figured it's ok
				(!isset($gbt[1][1][$i][10]) && $now<$gbt[0][1][$i][11]) || //not started, before due date
				(!isset($gbt[1][1][$i][10]) && $gbt[0][1][$i][12]>10 && $now-$gbt[0][1][$i][11]<$latepasshrs*3600 && !in_array($gbt[0][1][$i][7],$viewedassess)) //not started, within one latepass
			    )) {*/
			if (!$isteacher && !$istutor && $latepasses>0 && $gbt[1][1][$i][10]==true) { //if canuselatepass
				echo ' <span class="small"><a href="redeemlatepass.php?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'&from=gb">[';
				echo _('Use LatePass').']</a></span>';
				if ($now>$gbt[0][1][$i][11]) {
					$afterduelatepass = true;
				}
			}
			if (!$isteacher && !$istutor && !empty($gbt[1][1][$i][16])) {
				echo ' <span class="small"><a href="'.$assessUrl.'?cid='.$cid.'&aid='.$gbt[0][1][$i][7].'#/showwork">[';
				echo _('Attach Work') .']</a></span>';
			}

			echo '</th>';

			//an answer nobody has scored yet would otherwise read as a zero
			$stemUnscored = $gbt[0][1][$i][6] == 0 && empty($gbt[1][1][$i][14]) // 14: excused
				&& isset($stemWaiting[$gbt[0][1][$i][7]][$gbt[1][4][0]]);
			$stemScored = isset($gbt[1][1][$i][0]) && is_numeric($gbt[1][1][$i][0]) && !($stemUnscored && $gbt[1][1][$i][0]==0);
			// the gradebook's fill for finished work under 60%, or missing
			$stemLow = $stemStaff && $gbt[0][1][$i][2]>0 && empty($gbt[1][1][$i][14]) && ($stemScored
				? !$stemUnscored && $gbt[1][1][$i][0] < .6*$gbt[0][1][$i][2] && ($gbt[0][1][$i][6]!=0
					|| (($gbt[1][1][$i][3] ?? 0) % 10 != 2 && !isset($stemUnfinished[$gbt[0][1][$i][7]][$gbt[1][4][0]])))
				: !isset($gbt[1][1][$i][0]) && $gbt[0][1][$i][6]==0 && $gbt[0][1][$i][3]==0);
			$stemHasShading = $stemHasShading || $stemLow;
			echo '<td', $stemLow ? ' class="stem-low"' : '', $stemScored && $gbt[0][1][$i][2]>0 ? ' data-sort="'.(100*$gbt[1][1][$i][0]/$gbt[0][1][$i][2]).'"' : '', '>';

			$haslink = false;

			// the name opens the work; an offline score keeps its own link, which "Change scores from paper" turns into a box
			// a student's own row has one link to the work, its name
			$stemSeen = $stemOwn && $stu > 0 && $gbt[0][1][$i][6]==0 && !empty($gbt[1][1][$i][2]) && isset($gbt[1][1][$i][0]);
			if (($isteacher || $istutor || !empty($gbt[1][1][$i][2])) && ($stemHref === '' || $gbt[0][1][$i][6]==1) && !($stemSeen && ($stemWork || $showlink))) { //show link
				if ($gbt[0][1][$i][6]==0) {//online
					if ($stu==-1) { //in averages
						if (isset($gbt[1][1][$i][0])) { //has score
							if ($gbt[0][1][$i][15] > 1) {
								echo "<a href=\"gb-itemanalysis2.php?stu=$stu&cid=$cid&aid={$gbt[0][1][$i][7]}\">";
							} else {
								echo "<a href=\"gb-itemanalysis.php?stu=$stu&cid=$cid&aid={$gbt[0][1][$i][7]}\">";
							}
							$haslink = true;
						}
					} else {
						if (isset($gbt[1][1][$i][0])) { //has score
							if ($gbt[0][1][$i][15] > 1) { // assess2
								$querymap = array(
	                                'stu' => $stu,
	                                'cid' => $cid,
	                                'aid' => $gbt[0][1][$i][7],
	                                'uid' => $gbt[1][4][0]
	                            );

								echo '<a href="'.$assessGbUrl.'?' . Sanitize::generateQueryStringFromMap($querymap) . "\"";
							} else {
								$querymap = array(
	                                'stu' => $stu,
	                                'cid' => $cid,
	                                'asid' => $gbt[1][1][$i][4],
	                                'uid' => $gbt[1][4][0]
	                            );

								echo '<a href="gb-viewasid.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\"";
							}
							if ($afterduelatepass) {
								echo ' onclick="return confirm(\''._('If you view this assignment, you will not be able to use a LatePass on it').'\');"';
							}
							echo ">";
							$haslink = true;
						} else if ($isteacher) {
							if ($gbt[0][1][$i][15] > 1) { // assess2
								$querymap = array(
                    'stu' => $stu,
                    'cid' => $cid,
                    'aid' => $gbt[0][1][$i][7],
                    'uid' => $gbt[1][4][0]
                );

								echo '<a href="'.$assessGbUrl.'?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							} else {
                $querymap = array(
                    'stu' => $stu,
                    'cid' => $cid,
                    'aid' => $gbt[0][1][$i][7],
                    'uid' => $gbt[1][4][0],
                    'asid' => 'new'
                );

                echo '<a href="gb-viewasid.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							}
							$haslink = true;
						}
					}
				} else if ($gbt[0][1][$i][6]==1) {//offline
					if ($isteacher || ($istutor && $gbt[0][1][$i][8]==1)) {
						if ($stu==-1) {
							if (isset($gbt[1][1][$i][0])) { //has score
                                $querymap = array(
                                    'stu' => $stu,
                                    'cid' => $cid,
                                    'grades' => 'all',
                                    'gbitem' => $gbt[0][1][$i][7]
                                );

                                echo '<a href="addgrades.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
								$haslink = true;
							}
						} else {
                            $querymap = array(
                                'stu' => $stu,
                                'cid' => $cid,
                                'grades' => $gbt[1][4][0],
                                'gbitem' => $gbt[0][1][$i][7]
                            );

                            echo '<a href="addgrades.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
							$haslink = true;
						}
					}
				} else if ($gbt[0][1][$i][6]==2) {//discuss
					if ($stu != -1) {
                        $querymap = array(
                            'cid' => $cid,
                            'stu' => $stu,
                            'uid' => $gbt[1][4][0],
                            'fid' => $gbt[0][1][$i][7]
                        );

                        echo '<a href="viewforumgrade.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
						$haslink = true;
					}
				} else if ($gbt[0][1][$i][6]==3) {//exttool
					if ($isteacher || ($istutor && $gbt[0][1][$i][8]==1)) {
					    $querymap = array(
					        'cid' => $cid,
                            'stu' => $stu,
                            'grades' => $gbt[1][4][0],
                            'lid' => $gbt[0][1][$i][7]
                        );

					    echo '<a href="edittoolscores.php?' . Sanitize::generateQueryStringFromMap($querymap) . "\">";
						$haslink = true;
					}
				}
			}
			$stemNotes = '';
			$stemShowsOutOf = false;
			$stemMissing = $stemBegun = false;
			$lateQuiz = $gbt[0][1][$i][6] == 0 && empty($gbt[1][1][$i][14])
				? ($stemLateQuizzes[$gbt[0][1][$i][7]] ?? null) : null;
			if (isset($gbt[1][1][$i][0])) {
				$stemState = ($gbt[1][1][$i][3] ?? 0) % 10; // 10 more when it is still open
				$stemPart = $stu > 0 && $gbt[0][1][$i][6] == 0 && empty($gbt[1][1][$i][14])
					? ($stemUnfinished[$gbt[0][1][$i][7]][$gbt[1][4][0]] ?? '') : '';
				// A saved quiz needs turning in even when every answer is present or scores are hidden.
				$attempt = $stemOwn && $gbt[0][1][$i][6] == 0 && empty($gbt[1][1][$i][14])
					? ($stemOpen[$gbt[0][1][$i][7]]['status'] ?? $lateQuiz['pending'] ?? []) : [];
				$pendingQuiz = $attempt && stemQuizPending($attempt);
				if (!empty($attempt['canReopen'])) {
					$stemPart = stemStatusWords($attempt);
					if ($stemState == 2) {
						$stemState = 0;
					}
				} else if ($pendingQuiz && !empty($attempt['total'])) {
					$stemPart = sprintf(_('%1$d of %2$d answered'), $attempt['answered'], $attempt['total']);
				}
				$stemBegun = $stemPart !== '';
				$stemZero = is_numeric($gbt[1][1][$i][0]) && $gbt[1][1][$i][0] == 0;
				if ($pendingQuiz && ($stemZero || $gbt[1][1][$i][0] === 'N/A')) {
					echo _('Not turned in');
					$stemState = 0;
				} else if ($stemUnscored && $stemZero) {
					echo '<span class="stem-to-grade">', $stemOwn ? _('Not graded yet') : _('To grade'), '</span>';
				} else if ($stemOwn && $stu > 0 && $stemState == 2 && $stemZero && $stemPart !== '') {
					echo _('Started'); // and how far, in the note after it
					$stemState = 0;
				} else if ($stemState == 2 && $stemZero && $stemPart !== '') {
					echo $stemPart; // nothing is scored yet, so how far it got says more than the 0
					$stemPart = '';
					$stemState = 0;
				} else if ($gbt[1][1][$i][0] === 'NC') {
					echo _('No credit');
					$stemState = $pendingQuiz ? 5 : 0;
				} else if ($gbt[1][1][$i][0] === 'N/A') {
					echo _('Not shown yet');
				} else {
					echo stemScore($gbt[1][1][$i][0], $gbt[0][1][$i][2]);
					$stemShowsOutOf = $gbt[0][1][$i][2] > 0;
					if ($pendingQuiz) {
						$stemState = 5; // retain a released score and mark the attempt as not turned in
					}
				}
				$stemNotes = stemScoreNote($stemState, $stemPart);
				if ($stemUnscored && !$stemZero) {
					$stemNotes .= stemNote($stemOwn ? _('some not graded yet') : _('some to grade'));
				}
			} else if (!empty($gbt[1][1][$i][14])) {
				echo _('Excused');
			} else if ($stu > 0 && $gbt[0][1][$i][6] == 0 && $gbt[0][1][$i][3] == 0) {
				echo '<span class="stem-missing">', _('Missing'), '</span>';
				$stemMissing = stemCountsAsZero($gbt, $i);
			} else if ($stu > 0 && $gbt[0][1][$i][6] == 0) {
				echo _('Not started');
			} else {
				echo $stu > 0 ? _('No score yet') : _('No scores yet');
			}
			if ($haslink) { //show link
				echo '</a>';
			}
			// More time on the clock alone does not give the student a different due date.
			$exception = $gbt[1][1][$i][6] ?? null;
			$classDue = $gbt[0][1][$i][6] == 0 ? ($stemClassDue[$gbt[0][1][$i][7]] ?? null) : null;
			$exceptionnote = $exception !== null && !($exception == 1 && $classDue !== null && $classDue == $gbt[0][1][$i][11])
				? stemExceptionNote($exception) : '';
			echo $stemNotes;
			if (!($stu > 0 && $includeduedate)) {
				echo $exceptionnote;
			}
			if (!empty($gbt[1][1][$i][14]) && isset($gbt[1][1][$i][0])) {
				echo stemNote(_('excused'));
			}
			if (isset($gbt[1][1][$i][5]) && ($gbt[1][1][$i][5]&(1<<$availshow)) && !$hidepast) {
				echo stemNote(_('dropped'));
			}
			// what it is worth, unless the score has just said so
			if ($stemMissing) {
				echo stemNote(sprintf(_('counts as 0 of %s'), $gbt[0][1][$i][2]));
			} else {
				echo $stemShowsOutOf ? stemColumnNote($gbt[0][1][$i]) : stemNote(stemPossible($gbt[0][1][$i]));
			}
			echo '</td>';

			if ($stu>0 && $isteacher && !$stemStaff) {
				if (isset($gbt[1][1][$i][7]) && $gbt[1][1][$i][7] > -1) {
					$onScreen = $gbt[1][1][$i][8] ?? null; // "N/A" when not recorded
					$minutes = is_numeric($onScreen) && $onScreen > 0 ? $onScreen : $gbt[1][1][$i][7];
					echo '<td>' . ($minutes < 1 ? _('under 1 min') : round($minutes) . ' min') . '</td>';
				} else {
					echo '<td></td>';
				}
				
			} else if ($stu==-1) {
				if (isset($gbt[1][1][$i][7]) && $gbt[1][1][$i][7]>-1) {
					$onScreen = $gbt[1][1][$i][8] ?? null; // "N/A" when not recorded
					$minutes = is_numeric($onScreen) && $onScreen > 0 ? $onScreen : $gbt[1][1][$i][7];
					echo '<td>' . ($minutes < 1 ? _('under 1 min') : round($minutes) . ' min') . '</td>';
				} else {
					echo '<td></td>';
				}
			}
			if ($stu>0) {
				if ($includelastchange && ($isteacher || $istutor) && !$stemStaff) {
					if (!empty($gbt[1][1][$i][9]) && $gbt[1][1][$i][9]>0) {
						echo '<td data-sort="'.Sanitize::onlyInt($gbt[1][1][$i][9]).'">'.stemDate($gbt[1][1][$i][9]).'</td>';
					} else {
						echo '<td></td>';
					}
				}
				if ($includeduedate) {
					$kind = $stemOwn && $gbt[0][1][$i][6] == 0 ? ($stemKinds[$gbt[0][1][$i][7]] ?? '') : '';
					if ($gbt[0][1][$i][6]!=1 &&  //skip offline
						$gbt[0][1][$i][11]<2000000000 && $gbt[0][1][$i][11]>0) {
						$when = $gbt[0][1][$i][11];
						echo '<td class="stem-grade-date" data-sort="', Sanitize::onlyInt($when), '">';
						$prefix = $stemStaff || $stemOwn ? '<span class="stem-stu-due">' . ($when > $now ? _('Due') : _('Was due')) . ' </span>' : '';
						$shownDate = $prefix . ($stemOwn ? stemDateSoon($when) : stemDate($when));
					} else {
						echo '<td class="stem-grade-date">';
						$shownDate = _('No due date');
					}
					echo $kind === '' ? $shownDate : stemBits(['stem-gb-kind' => Sanitize::encodeStringForDisplay($kind), $shownDate], true);
					echo $exceptionnote;
					echo '</td>';
				}
				$stemHasFeedback = !empty($gbt[1][1][$i][1]) && !(isset($gbt[1][1][$i][0]) && $gbt[1][1][$i][0]==='N/A');
				if ($stemOwn) {
					$stemSteps = []; // [address or a button's onclick, words], the likeliest first
					$stemToDo = $gbt[0][1][$i][6]==0 ? ($stemOpen[$gbt[0][1][$i][7]] ?? null) : null;
					if ($stemToDo) {
						$stemSteps[] = ['../' . $stemToDo['url'], $stemToDo['status']['state'] === 'none' ? _('Start') : _('Continue'), !empty($stemToDo['timed'])];
					} else if ($lateQuiz) {
						$stemSteps[] = ['../' . $lateQuiz['url'], $lateQuiz['practice'] ? _('Open quiz before practice') : _('Open quiz')];
					} else if ($stemMissing && ($stemAsk = stemAskUrl($cid, $gbt[0][1][$i][0], '../')) !== '') {
						$stemSteps[] = [$stemAsk, _('Ask for more time')];
					}
					// the page with their answers, where the feedback stands too; not while opening it would cost a LatePass
					$stemAnswers = $stemSeen && $gbt[0][1][$i][15]>1 && ($latepasses==0 || $now<$gbt[0][1][$i][11]);
					if ($stemAnswers) {
						$stemSteps[] = [$assessGbUrl . '?' . Sanitize::generateQueryStringFromMap(['stu' => $stu, 'cid' => $cid,
							'aid' => $gbt[0][1][$i][7], 'uid' => $gbt[1][4][0]]), $stemHasFeedback ? _('Read feedback') : _('See your answers')];
					} else if ($stemHasFeedback) {
						// each kind of item keeps the number of its feedback in a place of its own
						$stemSteps[] = ['return showfb(' . match ((int) $gbt[0][1][$i][6]) {
							0 => $gbt[0][1][$i][15]>1 ? Sanitize::onlyInt($gbt[0][1][$i][7]) . ",'A2'," . Sanitize::onlyInt($gbt[1][4][0]) . ',' . ($haslink ? 1 : 0)
								: Sanitize::onlyInt($gbt[1][1][$i][4]) . ",'A'",
							1 => Sanitize::onlyInt($gbt[1][1][$i][2]) . ",'O'",
							2 => Sanitize::onlyInt($gbt[0][1][$i][7]) . ",'F'," . Sanitize::onlyInt($gbt[1][4][0]),
							3 => Sanitize::onlyInt($gbt[1][1][$i][2]) . ",'E'",
						} . ')', _('Read feedback')];
					}
					if ($stemPracticeUrl !== '' && !$lateQuiz) {
						$stemSteps[] = ['../' . $stemPracticeUrl, _('Practice')];
					}
					echo $stemSteps ? '<td class="stem-next">' : '<td>';
					foreach ($stemSteps as $n => $step) {
						// Start and Continue look as they do on the class page; the first of them is the thing to do next
						$look = $stemToDo && $n === 0 ? 'stem-todo-go' : 'stem-practice';
						$onclick = strpos($step[0], 'return ') === 0;
						echo $onclick ? '<button type="button" class="' . $look . '" onclick="' . $step[0] . '">'
							: '<a class="' . $look . '" href="' . Sanitize::encodeStringForDisplay($step[0]) . '"' . (empty($step[2]) ? '' : ' onclick="return confirm(\''
								. Sanitize::encodeStringForJavascript(_('This assignment has a time limit. Choose OK to start or continue.')) . '\')"') . '>',
							$step[1], '<span class="sr-only"> ', Sanitize::encodeStringForDisplay($gbt[0][1][$i][0]), '</span>', $onclick ? '</button> ' : '</a> ';
					}
					if ($lateQuiz && $lateQuiz['practice']) {
						echo '<span class="stem-practice-rule">', _('Turn it in first.'), '</span>';
					}
					if ($stemPracticeUrl !== '' || ($lateQuiz && $lateQuiz['practice'])) {
						echo '<span class="stem-practice-rule">', _('Practice doesn’t change your grade.'), '</span>';
					}
					echo '</td>';
				} else if ((empty($gbt[1][1][$i][1])) || (isset($gbt[1][1][$i][0]) && $gbt[1][1][$i][0]==='N/A')) { //no feedback
					echo $stemStaff && !$stemHasComments ? '' : '<td></td>';
				} else if ($gbt[0][1][$i][6]==0) { //online
					if ($gbt[0][1][$i][15]>1) { //assess2
						echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[0][1][$i][7]).',\'A2\','.Sanitize::onlyInt($gbt[1][4][0]).','.($haslink?1:0).')">', stemFeedbackSign(''), _('Read feedback'), '</button></td>';
					} else {
						echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][4]).',\'A\')">', stemFeedbackSign(''), _('Read feedback'), '</button></td>';
					}
				} else if ($gbt[0][1][$i][6]==1) { //offline
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][2]).',\'O\')">', stemFeedbackSign(''), _('Read feedback'), '</button></td>';
				} else if ($gbt[0][1][$i][6]==3) { //exttool
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[1][1][$i][2]).',\'E\')">', stemFeedbackSign(''), _('Read feedback'), '</button></td>';
				} else if ($gbt[0][1][$i][6]==2) { //forum
					echo '<td><button type="button" class="linkbutton" onclick="return showfb('.Sanitize::onlyInt($gbt[0][1][$i][7]).',\'F\','.Sanitize::onlyInt($gbt[1][4][0]).')">', stemFeedbackSign(''), _('Read feedback'), '</button></td>';
				}
				if ($stemStaff && $isteacher) {
					echo '<td class="stem-row-act">', stemStudentRowMenu($gbt, $i, $stu), '</td>';
				}
			}
			echo '</tr>';
			if ($stemOwn && $stu > 0) {
				$stemDue = (int) ($gbt[0][1][$i][11] ?? 0);
				$stemToDo = $gbt[0][1][$i][6]==0 && (isset($stemOpen[$gbt[0][1][$i][7]])
					|| ($gbt[0][1][$i][3]==1 && !isset($gbt[1][1][$i][0]) && empty($gbt[1][1][$i][14])));
				// to do with the next due first, then missing with the latest first, as on the class page, then what was begun and not turned in, then what is done, then what has no score
				$stemOrder[] = [($stemMissing || $lateQuiz) ? [1, -$stemDue, $i] : ($stemToDo ? [0, $stemDue, $i] : [!isset($gbt[1][1][$i][0]) ? 4 : ($stemBegun ? 2 : 3), 0, $i]), ob_get_clean()];
			} else if ($stemStaff) {
				// missing, then the low scores with the lowest first, then what waits for a grade, then the rest as the class has it
				$stemOrder[] = [!$stemLow ? [$stemUnscored ? 2 : 3, 0, $i] : (!$stemScored ? [0, 0, $i] : [1, $gbt[1][1][$i][0] / $gbt[0][1][$i][2], $i]), ob_get_clean()];
			} else {
				ob_end_flush();
			}
		}
	}
	sort($stemOrder);
	$stemGroupNames = $stemStaff ? [_('Missing'), _('Low scores'), _('To grade'), _('Everything else')] : [_('To do'), _('Missing'), _('Not finished'), _('Done'), _('No score')];
	$stemGrouped = count(array_unique(array_map(fn($row) => $row[0][0], $stemOrder))) > 1;
	$stemGroup = -1;
	foreach ($stemOrder as [$key, $row]) {
		if ($stemGrouped && $key[0] !== $stemGroup) { // tablesorter.js takes these out once a column is sorted
			$stemGroup = $key[0];
			echo '<tr class="stem-group"><th colspan="', substr_count($sarr, ',') + 1, '" scope="colgroup">', $stemGroupNames[$stemGroup], '</th></tr>';
		}
		echo str_replace('<!--done-->', !$stemStaff && $key[0] === 3 ? stemDoneMark() : '', $row);
	}
	echo '</tbody></table>', $stemStaff ? '' : '<br/>';
	if ($isteacher && $stu>0) {
		echo '<button type="submit" value="Save Changes" style="display:none"; id="savechgbtn">', _('Save'), '</button> ';
		echo '<div class="stem-gb-bulk" id="stem-gb-bulk" hidden><strong><span class="stem-ticked">0</span> ', _('selected'), '</strong> ';
		echo '<button type="button" class="linkbutton" onclick="return chkAllNone(\'qform\',\'assesschk[]\',true)">', _('Select all'), '</button> ';
		echo ' <button type="submit" value="Make Exception" name="posted" class="stem-needs-tick">',_('Give more time'),'</button> ';
		echo ' <button type="submit" value="Excuse Grade" name="posted" class="stem-needs-tick" onclick="return confirm(\'Are you sure you want to excuse these grades?\')">',_('Excuse'),'</button> ';
		echo ' <button type="submit" value="Un-excuse Grade" name="posted" class="stem-needs-tick" onclick="return confirm(\'Are you sure you want to un-excuse these grades?\')">',_('Un-excuse'),'</button> '.Sanitize::encodeStringForDisplay($lpmsg);
		echo ' <button type="button" class="stem-gb-done">', _('Done'), '</button></div>';
	}
	if ($stemHasShading && empty($stemPrinting)) {
		echo stemScoreKey(_('missing, or a final score below 60%'));
	}
	$stemRows = isset($stemFold) ? ob_get_clean() : '';
	if ($stemStaff && $isteacher) {
		echo stemTroubleList(stemMissedQuestions($cid, $stu), $assessGbUrl . '?' . Sanitize::generateQueryStringFromMap(['stu' => $stu, 'cid' => $cid, 'uid' => $gbt[1][4][0]]));
	}
	if (!$hidepast) {
		$stm = $DBH->prepare("SELECT stugbmode FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>Sanitize::courseId($cid)));
		$show = $stm->fetchColumn(0);
		//echo '</tbody></table><br/>';
		if (($show&15)>0 || $canviewall) { // at least one
		if (empty($stemPrinting)) {
			echo '<details class="stem-gb-options"><summary>', $stemOwn && $stu > 0 ? _('How this adds up') : _('How the grade adds up'), '</summary>',
				empty($stemRules) ? '' : '<p>' . $stemRules . '</p>';
		}
		echo '<table class="gb gbstu gbtot"><thead>';
		echo '<tr>';
		echo '<th class="nolabel">', _('Totals'), '</th>';
		$instronlynote = '<br><span class=small><i>'._('Not shown to students').'</i></span>';
		if (($show&1)==1 || ($canviewall && $availshow == 0)) {
			echo '<th>', _('Past due');
			if (($show&1)!=1) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&2)==2 || ($canviewall && $availshow == 3)) {
			echo '<th>', _('Past due and attempted');
			if (($show&2)!=2) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&4)==4 || ($canviewall && $availshow == 1)) {
			echo '<th>', _('Past due and available');
			if (($show&4)!=4) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		if (($show&8)==8 || ($canviewall && $availshow == 2)) {
			echo '<th>', _('All');
			if (($show&8)!=8) { 
				echo $instronlynote;
			}
			echo '</th>';
		}
		echo '</tr>';
		echo '</thead><tbody>';
		
        
		if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
			//$donedbltop = false;
			for ($i=0;$i<count($gbt[0][2]);$i++) { //category headers
				if ($equivavailshow<2 && $gbt[0][2][$i][2]>1) {
					continue;
				} else if ($availshow==2 && $gbt[0][2][$i][2]==3) {
					continue;
				}
				//if (!$donedbltop) {
				//	echo '<tr class="grid dbltop">';
				//	$donedbltop = true;
				//} else {
					echo '<tr class="grid">';
				//}
				echo '<th scope=row class="cat'.Sanitize::onlyFloat($gbt[0][2][$i][1]%10).'"><span class="cattothdr">'.Sanitize::encodeStringForDisplay($gbt[0][2][$i][0]);
                if ($gbt[0][2][$i][13]==1) { //averaged percents
                    echo stemNote(_('average of the percents'));
                }
                echo '</span>';
				if (isset($gbt[0][2][$i][11])) {  //category weight
					echo ' ('.Sanitize::onlyFloat($gbt[0][2][$i][11]).'%)';
				}
				echo '</th>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) { //past
					echo '<td>';
					//show points in points-based mode
					echo stemTotalCell($gbt[1][2][$i][0], $gbt[1][2][$i][4], $gbt[0][4][0]==0 || $gbt[0][2][$i][13]==0);
					echo '</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) { //past and attempted
					echo '<td>';
					//show points in points-based mode
					echo stemTotalCell($gbt[1][2][$i][3], $gbt[1][2][$i][7], $gbt[0][4][0]==0 || $gbt[0][2][$i][13]==0);
					echo '</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) { //past and avail
					echo '<td>';
					echo stemTotalCell($gbt[1][2][$i][1], $gbt[1][2][$i][5], $gbt[0][4][0]==0 || $gbt[0][2][$i][13]==0);
					echo '</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) { //all
					echo '<td>';
					echo stemTotalCell($gbt[1][2][$i][2], $gbt[1][2][$i][6], $gbt[0][4][0]==0 || $gbt[0][2][$i][13]==0);
					echo '</td>';
				}

				echo '</tr>';
			}
		}
		//Totals
		if ($catfilter<0 && isset($gbt[1][3]) && (($show&16)==0 || $canviewall)) {
			echo '<tr class="grid">';
			if ($gbt[0][4][0]==0) { //using points based
				echo '<td>', _('Total'), '</td>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) {
					echo '<td>'.stemTotalCell($gbt[1][3][0], $gbt[1][3][4], true).'</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) {
					echo '<td>'.stemTotalCell($gbt[1][3][3], $gbt[1][3][7], true).'</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) {
					echo '<td>'.stemTotalCell($gbt[1][3][1], $gbt[1][3][5], true).'</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) {
					echo '<td>'.stemTotalCell($gbt[1][3][2], $gbt[1][3][6], true).'</td>';
				}

			} else {
				echo '<td>', _('Weighted Total'), '</td>';
				if (($show&1)==1 || ($canviewall && $availshow == 0)) {
					echo '<td>'.stemPercent($gbt[1][3][0], $gbt[1][3][4]).'</td>';
				}
				if (($show&2)==2 || ($canviewall && $availshow == 3)) {
					echo '<td>'.stemPercent($gbt[1][3][3], $gbt[1][3][7]).'</td>';
				}
				if (($show&4)==4 || ($canviewall && $availshow == 1)) {
					echo '<td>'.stemPercent($gbt[1][3][1], $gbt[1][3][5]).'</td>';
				}
				if (($show&8)==8 || ($canviewall && $availshow == 2)) {
					echo '<td>'.stemPercent($gbt[1][3][2], $gbt[1][3][6]).'</td>';
				}
			}
			echo '</tr>';

		}
		echo '</tbody></table><br/>';
		echo '<dl class="inlinedl">';
		$outcometype = 0;
		if (($show&1)==1) {
			echo _('<dt>Past due:</dt> <dd>total only includes assignments whose due date has passed.  Current assignments are not counted in this total.'), '<br/></dd>';
		}
		if (($show&2)==2) {
			echo _('<dt>Past due and attempted:</dt> <dd> total includes assignments whose due date has passed, as well as currently available assignments you have started working on.'), '<br/></dd>';
			$outcometype = 1;
		}
		if (($show&4)==4 || true) {
			echo _('<dt>Past due and available:</dt> <dd> total includes assignments whose due date has passed as well as currently available assignments, even if you haven\'t started working on them yet.'), '<br/></dd>';
		}
		if (($show&8)==8) {
			echo _('<dt>All:</dt> <dd> total includes all assignments: past, current and future.'), '<br/></dd>';
		}
		echo '</dl>', empty($stemPrinting) ? '</details>' : '';
		}
		if (isset($stemFold)) {
			echo '</div>', $stemRows;
		}
		if ($hasoutcomes) {
			echo '<p>';
			echo '<a href="outcomereport.php?' . Sanitize::generateQueryStringFromMap(array('stu' => $stu,
					'report' => 'outstu', 'cid' => $cid, 'type' => $outcometype ?? 0)) . '">';
			echo _('View Outcome Report');
			echo '</a>';
			echo '</p>';
		}
	}

	if ($hidepast && $isteacher && $stu>0) {
		echo '<p><button type="submit" value="Save Changes" style="display:none"; id="savechgbtn">', _('Save'), '</button>';
		echo '<button type="submit" value="Make Exception" name="massexception" >', _('Give more time'), '</button> ', _('on the selected assignments'), '</p>';
	}

	echo "</form>";

	echo "<script>initSortTable('myTable',Array($sarr),false);</script>\n";

}

/** Where a teacher or tutor opens one student's work or score; '' when there is nothing to open */
function stemWorkUrl($gbt, $i, $stu) {
	global $cid, $isteacher, $istutor, $assessGbUrl;
	$col = $gbt[0][1][$i];
	$uid = $gbt[1][4][0];
	$mayEdit = $isteacher || ($istutor && $col[8] == 1);
	if ($col[6] == 0 && ($isteacher || isset($gbt[1][1][$i][0]))) {
		return $col[15] > 1 ? $assessGbUrl . '?' . Sanitize::generateQueryStringFromMap(['stu' => $stu, 'cid' => $cid, 'aid' => $col[7], 'uid' => $uid])
			: 'gb-viewasid.php?' . Sanitize::generateQueryStringFromMap(['stu' => $stu, 'cid' => $cid, 'aid' => $col[7], 'uid' => $uid,
				'asid' => isset($gbt[1][1][$i][0]) ? $gbt[1][1][$i][4] : 'new']);
	} else if ($col[6] == 1 && $mayEdit) {
		return 'addgrades.php?' . Sanitize::generateQueryStringFromMap(['stu' => $stu, 'cid' => $cid, 'grades' => $uid, 'gbitem' => $col[7]]);
	} else if ($col[6] == 2) {
		return 'viewforumgrade.php?' . Sanitize::generateQueryStringFromMap(['cid' => $cid, 'stu' => $stu, 'uid' => $uid, 'fid' => $col[7]]);
	} else if ($col[6] == 3 && $mayEdit) {
		return 'edittoolscores.php?' . Sanitize::generateQueryStringFromMap(['cid' => $cid, 'stu' => $stu, 'uid' => $uid, 'lid' => $col[7]]);
	}
	return '';
}

/** A row's own menu: when it was last worked on, more time for it, and leaving it out of the grade */
function stemStudentRowMenu($gbt, $i, $stu) {
	global $cid;
	$col = $gbt[0][1][$i];
	$cell = $gbt[1][1][$i];
	$name = Sanitize::encodeStringForDisplay($col[0]);
	$facts = [];
	if (!empty($cell[9]) && $cell[9] > 0) {
		$facts[] = sprintf(_('Last change %s'), stemDate($cell[9]));
	}
	if (isset($cell[7]) && $cell[7] > -1) {
		$onScreen = $cell[8] ?? null; // "N/A" when not recorded
		$minutes = is_numeric($onScreen) && $onScreen > 0 ? $onScreen : $cell[7];
		$facts[] = sprintf(_('%s on the questions'), $minutes < 1 ? _('under 1 min') : round($minutes) . ' min');
	}
	$out = '<details class="stem-menu-button noborder"><summary>' . stemMoreDots(sprintf(_('More for %s'), $name)) . '</summary><div class="stem-tool-panel">';
	if ($facts) {
		$out .= '<p>' . stemBits($facts) . '</p>';
	}
	$out .= '<ul>';
	if ($col[6] == 0) {
		$out .= '<li><a href="gradebook.php?cid=' . $cid . '&amp;massexception=1&amp;uid=' . (int) $stu . '&amp;late=' . (int) $col[7] . '">' . _('Give more time') . '</a></li>';
	}
	$excused = !empty($cell[14]);
	// sent by script: as a submit button the first row's would be what Enter in a score box presses
	return $out . '<li><button type="button" class="linkbutton" value="' . ($excused ? 'Un-excuse Grade' : 'Excuse Grade') . '" data-confirm="'
		. sprintf($excused ? _('Count %s in the grade again?') : _('Excuse %s? It will not count in the grade.'), $name) . '">'
		. ($excused ? _('Un-excuse') : _('Excuse')) . '</button></li></ul></div></details>';
}

/** The page's menu beside a student's name */
function stemStudentMore($stu, $email, $hasOffline) {
	global $CFG, $cid, $imasroot, $isteacher, $stemFilters;
	$stu = Sanitize::onlyInt($stu);
	$items = [];
	if ($isteacher) {
		if (!isset($CFG['GEN']['noEmailButton'])) {
			$items[] = '<button type="button" class="linkbutton" onclick="GB_show(\'' . _('Send Email') . "','$imasroot/course/sendmsgmodal.php?to=$stu&amp;sendtype=email&amp;cid=$cid',800,'auto')\">" . _('Email') . '</button>';
		} else if ($email != '' && $email != 'none@none.com' && substr($email, 0, 7) !== 'BOUNCED' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$items[] = '<a href="mailto:' . Sanitize::emailAddress($email) . '">' . _('Email') . '</a>';
		}
		$items[] = '<a href="listusers.php?cid=' . $cid . '&amp;chgstuinfo=true&amp;uid=' . $stu . '">' . _('Change account info') . '</a>';
	}
	$items[] = '<a href="viewloginlog.php?cid=' . $cid . '&amp;uid=' . $stu . '&amp;from=gb">' . _('Sign-in log') . '</a>';
	$items[] = '<a href="viewactionlog.php?cid=' . $cid . '&amp;uid=' . $stu . '&amp;from=gb">' . _('Activity log') . '</a>';
	if ($isteacher && $hasOffline) {
		$items[] = '<button type="button" class="linkbutton" onclick="makeofflineeditable(this)">' . _('Change scores from paper') . '</button>';
	}
	if ($isteacher) {
		$items[] = '<a href="#stem-gb-bulk">' . _('Select several assignments') . '</a>';
	}
	return '<details class="stem-menu-button noborder stem-class-tools"><summary>' . stemMoreDots(_('More for this student'))
		. '</summary><div class="stem-tool-panel"><ul><li>' . implode('</li><li>', $items) . '</li></ul>' . $stemFilters . '</div></details>';
}

// The one number a student or teacher is looking for, above the detail it comes from. It gives back the rules, which
// stand in the fold that says how the grade adds up.
function stemGradeSoFar($gbt, $waiting, $canviewall) {
	global $DBH, $cid, $catfilter;
	if ($catfilter >= 0) { // the totals are for one category only
		return;
	}
	$stm = $DBH->prepare("SELECT stugbmode FROM imas_gbscheme WHERE courseid=:courseid");
	$stm->execute([':courseid' => $cid]);
	$show = (int) $stm->fetchColumn(0);
	if (!isset($gbt[1][3]) || (($show & 16) != 0 && !$canviewall)) {
		return;
	}
	if (($show & 2) || $canviewall) {
		list($got, $poss) = [$gbt[1][3][3], $gbt[1][3][7]];
		$of = _('Work not due or started yet is left out. Missing work counts as 0.');
	} else if ($show & 1) {
		list($got, $poss) = [$gbt[1][3][0], $gbt[1][3][4]];
		$of = _('Only past-due work is counted. Missing work counts as 0.');
	} else if ($show & 4) {
		list($got, $poss) = [$gbt[1][3][1], $gbt[1][3][5]];
		$of = _('Open and past-due work is counted. Work not turned in counts as 0.');
	} else {
		return;
	}
	if ($poss <= 0) {
		return;
	}
	$points = $gbt[0][4][0] == 0;
	echo '<p class="stem-sofar"><strong>', sprintf(_('%s so far'), stemPercent($got, $poss)), '</strong>',
		$points ? ' <span>' . sprintf(_('%1$s of %2$s points'), 0 + $got, 0 + $poss) . '</span>' : '',
		empty($waiting) ? '' : ' <span>' . _('Work not graded yet counts as 0 for now.') . '</span>', '</p>';
	return ($points ? '' : _('Weighted by category.') . ' ') . $of;
}

/** The small second line of a column's heading */
function stemHeadLine($words) {
	return $words === '' ? '' : '<small class="stem-gb-sub">' . $words . '</small>';
}

/** The heading over the overall grade, which stands right after the name; '' where a category is shown alone */
function stemTotalHead($gbt) {
	global $catfilter, $availshow;
	if ($catfilter >= 0) {
		return '';
	}
	$counts = $availshow == 3 ? _('Work due or started') : ($gbt[0][4][0] == 0 ? sprintf(_('of %s pts'), $gbt[0][3][$availshow]) : '');
	return '<th class="stem-gb-total"' . ($counts === '' ? '' : ' title="' . $counts . '"') . '><div><span class="cattothdr">'
		. _('Grade') . '</span>' . ($availshow == 2 ? '' : stemHeadLine(_('so far'))) . '</div></th>';
}

function gbInstrCatHdrs(&$gbt, &$collapsegbcat, &$row1) {
	global $catfilter, $availshow, $cid;

	$n = 0;
	if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
		for ($i=0;$i<count($gbt[0][2]);$i++) { //category headers
			if (($availshow<2 || $availshow==3) && $gbt[0][2][$i][2]>1) {
				continue;
			} else if ($availshow==2 && $gbt[0][2][$i][2]==3) { //don't show future in cur view
				continue;
			} else if ($availshow==0 && $gbt[0][2][$i][2]==1) { //don't show cur in past view
				continue;
			}
			$th = '<th class="cat'.($gbt[0][2][$i][1]%10).'"';
			if ($gbt[0][4][0]==0) { //using points based
				$th .= ' data-pts="'.$gbt[0][2][$i][3+$availshow].'"';
			}
			$th .= '><div><span class="cattothdr">';
			$th .= formatHeaderText($gbt[0][2][$i][0]) . '</span>';
			$d2 = '';
			if ($availshow<3) {
				if ($gbt[0][4][0]==0) { //using points based
					$d2 .= $gbt[0][2][$i][3+$availshow].'&nbsp;'. _('points');
				} else {
					$d2 .= $gbt[0][2][$i][11].'%';
				}
			} else if ($availshow==3) { //past and attempted
				if (isset($gbt[0][2][$i][11])) {
					$d2 .= $gbt[0][2][$i][11].'%';
				}
			}
			if ($d2 != '') { $d2 .= ' '; }
			if (isset($collapsegbcat[$gbt[0][2][$i][1]]) && $collapsegbcat[$gbt[0][2][$i][1]]==0) {
				$d2 .= "<a class=small href=\"gradebook.php?cid=$cid&amp;cat={$gbt[0][2][$i][10]}&amp;catcollapse=2\">". _('Collapse'). "</a>";
			} else {
				$d2 .= "<a class=small href=\"gradebook.php?cid=$cid&amp;cat={$gbt[0][2][$i][10]}&amp;catcollapse=0\">". _('Expand'). "</a>";
			}
			$row1 .= $th . stemHeadLine($d2) . '</div></th>';
			$n++;
		}
	}
	return $n;
}
/** A student's overall grade, or the class's. One with work to grade says so; one that some work still waits for is not shaded as low. */
function stemOverallCell($row, $total, $toGrade, $open, $byPoints) {
	global $catfilter, $availshow, $showpercents;
	if ($catfilter >= 0) {
		return '';
	}
	$got = $row[3][$availshow] ?? 0;
	$possible = $row[3][4+$availshow] ?? 0;
	$average = $row[0][0] == 'Averages';
	if ($possible <= 0) {
		return '<td class="r stem-gb-total"><div>0%</div></td>';
	}
	$tip = $average && isset($total[3+$availshow]) ? ' data-tip="' . _('5-number summary:') . ' ' . $total[3+$availshow] . '"' : '';
	// a class that counts points says them too, unless the display options ask for percents
	$points = $byPoints && !$average ? '<span class="stem-gb-points"' . ($showpercents ? ' hidden' : '') . '>'
		. sprintf(_('%1$s of %2$s'), round((float) $got, 3), round((float) $possible, 3)) . '</span>' : '';
	$stands = $toGrade > 0 ? sprintf(_('%d to grade'), $toGrade) : '';
	return '<td class="r stem-gb-total' . (!$average && !$open && $got < .6*$possible ? ' stem-low' : '') . '" data-sort="' . (100*$got/$possible)
		. '"><div><span' . $tip . '>' . stemPercent($got, $possible) . '</span>'
		. ($points . $stands === '' ? '' : '<small class="stem-gb-sub">' . $points . ($stands === '' ? '' : '<span>' . $stands . '</span>') . '</small>') . '</div></td>';
}

function gbInstrCatCols(&$gbt, $i, $insdiv, $enddiv) {
	global $catfilter, $availshow;

	//category totals
	if (count($gbt[0][2])>1 || $catfilter!=-1) { //want to show cat headers?
		for ($j=0;$j<count($gbt[0][2]);$j++) { //category headers
			if (($availshow<2 || $availshow==3) && $gbt[0][2][$j][2]>1) {
				continue;
			} else if ($availshow==2 && $gbt[0][2][$j][2]==3) {
				continue;
			} else if ($availshow==0 && $gbt[0][2][$j][2]==1) { //don't show cur in past view
				continue;
			}
			if ($gbt[$i][2][$j][4+$availshow]>0) {
				$stemPct = 100*$gbt[$i][2][$j][$availshow]/$gbt[$i][2][$j][4+$availshow];
			} else {
				$stemPct = $gbt[$i][2][$j][$availshow];
			}
			$pct = stemPercent((float) $stemPct);
			$stemByPoints = $gbt[$i][2][$j][4+$availshow]>0 && ($catfilter!=-1 || $availshow==3 || ($gbt[0][4][0]==0 && $gbt[0][2][$j][13]==0));
			echo '<td class="r"'.($stemByPoints && $catfilter==-1 ? '' : ' data-sort="'.(float) $stemPct.'"').'>'.$insdiv;
			if ($gbt[$i][0][0]=='Averages' && $gbt[0][2][$j][6+$availshow]!='') {
				echo "<span data-tip=\"", _('5-number summary:'), " {$gbt[0][2][$j][6+$availshow]}\">";
			}
			if ($catfilter!=-1) { //single category view

				if ($gbt[$i][0][0]=='Averages') {
					if ($gbt[$i][2][$j][4+$availshow] == 0) {
						echo $pct;
					} else {
						echo $gbt[$i][2][$j][$availshow];
					}
				} else if ($gbt[$i][2][$j][4+$availshow]>0) { //category total has points poss listed
					echo stemScore($gbt[$i][2][$j][$availshow], $gbt[$i][2][$j][4+$availshow]);
				} else {
					echo $pct;
				}

			} else {
				if ($availshow==3 || ($gbt[0][4][0]==0 && $gbt[0][2][$j][13]==0)) {  //attempted or points based w/o percent scaling
					if ($gbt[$i][0][0]=='Averages') {
						if ($gbt[$i][2][$j][4+$availshow] == 0) {
							echo $pct;
						} else {
							echo $gbt[$i][2][$j][$availshow];
						}
					} else if ($gbt[0][2][$j][14]==true || $availshow==3) { //if has drops/excused or attempted
						echo stemOneLine(sprintf(_('%1$s of %2$s'), $gbt[$i][2][$j][$availshow], $gbt[$i][2][$j][4+$availshow]));
					} else {
						echo $gbt[$i][2][$j][$availshow];
					}
				} else {
					echo $pct;
				}
			}
			if ($gbt[$i][0][0]=='Averages' && $availshow!=3 && $gbt[0][2][$j][6+$availshow]!='') {
				echo '</span>';
			}
			echo $enddiv .'</td>';
		}
	}
}

function formatHeaderText($text) {
	global $shortenheaders;
	$text = trim($text);
	$base = $text;
	$sub = '';
	if ($shortenheaders) {
		if (($p = strpos($text, ':')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+1));
		} else if (($p = strpos($text, ' - ')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+3));
		} else if ($text[strlen($text)-1]==')' && ($p = strpos($text, '(')) !== false) {
			$base = trim(substr($text,0,$p));
			$sub = trim(substr($text,$p+1,-1));
		}
	}
	if ($sub !== '') {
		return '<span title="'.Sanitize::encodeStringForDisplay($sub).'">'.Sanitize::encodeStringForDisplay($base).'</span>';
	} else {
		return Sanitize::encodeStringForDisplay($text);
	}
}

/**
 * What stands over the scores: which section, where a class has them, which assignment to list, and in what order.
 * @param string $section the select for the section, or ''
 * @param array  $picks   column number => ['name' => of the assignment, 'links' => what its heading leads to, word => address]
 */
function stemGradebookPicks($section, $picks) {
	// work students can still do is what a teacher asks about first
	uasort($picks, function ($a, $b) { return $b['open'] <=> $a['open']; });
	echo '<div class="stem-gb-picks">';
	if ($section !== '') {
		echo '<label class="stem-gb-section">', _('Section'), ' ', $section, '</label>';
	}
	echo '<label><span>', _('Assignment'), '</span> <select id="stem-gb-pick"><option value="">', _('All assignments'), '</option>';
	foreach ($picks as $col => $pick) {
		echo '<option value="', (int) $col, '">', Sanitize::encodeStringForDisplay($pick['name']), '</option>';
	}
	echo '</select></label><label><span>', _('Sort students'), '</span> <select id="stem-gb-sort"><option value="name">', _('By name'),
		'</option><option value="low">', _('Lowest first'), '</option><option value="" hidden>', _('By a column'), '</option></select></label>';
	// a phone does not show the headings, so the chosen one's links stand under the choice
	foreach ($picks as $col => $pick) {
		if ($pick['links']) {
			echo '<p class="stem-gb-ways" data-col="', (int) $col, '" hidden>';
			if (!empty($pick['finished'])) {
				echo '<span>', $pick['finished'], '</span>';
			}
			foreach ($pick['links'] as $word => $url) {
				echo '<a class="abutton" href="', $url, '">', $word, '</a> ';
			}
			echo '</p>';
		}
	}
	echo '</div>';
}

/** Count only work in this view, with the same eligibility and excused students as the column headings.
 * In a mixed gradebook also say which columns have progress tracking. */
function stemGradebookCompletions($picks, $groups) {
	$counts = [];
	$mixed = false;
	foreach ($picks as $pick) {
		if (!isset($pick['aid'])) {
			$mixed = true;
			continue;
		}
		foreach (['finished', 'started', 'none'] as $state) {
			foreach ($groups[$pick['aid']][$state] as $uid) {
				$counts[$uid] ??= [0, 0];
				if ($state === 'finished') {
					$counts[$uid][0]++;
				}
				$counts[$uid][1]++;
			}
		}
	}
	return [$counts, $mixed];
}

/** The same points and maximum for each kind of work, including a grade entered on paper.
 * The display switch reads this format. Excused scores, text and work without a maximum stay as they are. */
function stemGradebookScore($cell, $possible, $average) {
	$earned = $cell[0];
	if (!is_numeric($earned) || !is_numeric($possible) || $possible <= 0 || !empty($cell[14])) {
		return $earned;
	}
	return $average ? stemPercent($earned, $possible) : sprintf(_('%1$s of %2$s'), 0 + $earned, 0 + $possible);
}

/** Which assignment stands first, as the gradebook's settings have it */
function stemColumnOrder() {
	global $DBH, $cid;
	$stm = $DBH->prepare("SELECT orderby FROM imas_gbscheme WHERE courseid=?");
	$stm->execute([$cid]);
	$orderby = (int) $stm->fetchColumn(0);
	$how = [0 => _('by due date'), 4 => _('by due date, last one first'), 6 => _('by the date they open'), 8 => _('by the date they open, last one first'),
		2 => _('by name'), 10 => _('as on the class page'), 12 => _('as on the class page, last one first')][$orderby & ~1] ?? '';
	return $how === '' ? '' : sprintf($orderby & 1 ? _('Assignments by category, then %s') : _('Assignments %s'), $how);
}

/** In place of the scores while nobody is in the class, or in the section chosen here. @param string $section the select for it, or '' */
function stemGradebookEmpty($section) {
	global $DBH, $cid, $isteacher, $stemSkipKey;
	$stm = $DBH->prepare("SELECT 1 FROM imas_students WHERE courseid=? LIMIT 1");
	$stm->execute([$cid]);
	if ($stm->fetchColumn(0)) { // they are in another section, or locked and out of this view
		if ($section !== '') {
			echo '<div class="stem-gb-picks"><label class="stem-gb-section">', _('Section'), ' ', $section, '</label></div>';
		}
		echo '<p>', _('No students to show in this view.'), '</p>';
		return;
	}
	echo '<p>', _('No students yet.'), '</p>';
	if ($isteacher) {
		echo '<p><a class="abutton primary" href="addstudents.php?cid=', $cid, '">', _('Add students'), '</a></p>';
	}
}

function gbinstrdisp() {
	global $DBH,$hidenc,$showpics,$isteacher,$istutor,$cid,$gbmode,$stu,$availshow,$catfilter,$secfilter,$totonleft,$imasroot,$isdiag,$tutorsection;
	global $avgontop,$hidelocked,$colorize,$urlmode,$overridecollapse,$includeduedate,$lastlogin,$hidesection,$hidecode,$showpercents,$headerslocked;
	global $assessGbUrl,$stemHelp,$stemUngradedNow;

	$curdir = rtrim(dirname(__FILE__), '/\\');
	if ($availshow==4) {
		$availshow=1;
		$hidepast = true;
	} else {
        $hidepast = false;
    }
	$equivavailshow = $availshow;
	if ($availshow == 3) {
		$equivavailshow = 1; // treat past & attempted like past & available
	}
	$gbt = gbtable();
	require_once "../includes/stemprogress.php";
	$stemWaiting = $stemUngradedNow ?? stemWaiting($cid);
	$stemUnfinished = stemUnfinished($cid);
	$stemCounted = stemRoster($cid);

	if ($avgontop) {
		$avgrow = array_pop($gbt);
		array_splice($gbt,1,0,array($avgrow));
	}
	//print_r($gbt);
	//echo "<script type=\"text/javascript\" src=\"$imasroot/javascript/tablesorter.js?v=20261230\"></script>\n"; in placeinhead
	echo "<div id=\"tbl-container\" class=\"stem-wide-table\">";
	$row1 = '';
	$stemSectionPick = '';
	$stemPicks = []; // column number => assignment, for the list a phone shows
	$stemWaitingHere = false;
	$sortarr = array();
	// a class with sections may come by section first
	$stemNames = array_diff(array_column(array_column(array_slice($gbt, 1), 0), 0), ['Averages']);
	$stemByName = $stemNames;
	usort($stemByName, 'strcasecmp');
	$stemByName = $stemByName === array_values($stemNames);
	for ($i=0;$i<count($gbt[0][0]);$i++) { //biographical headers
		if ($i==1) {
			$row1 .= '<th><div>&nbsp;<span class="sr-only">'. _('Pictures'). '</span></div></th>';
			$sortarr[] = 'false';
		} //for pics
		if ($i==1 && $gbt[0][0][1]!='ID') { continue;}
		if ($gbt[0][0][$i]=='Section' || $gbt[0][0][$i]=='Code' || $gbt[0][0][$i]=='Last Login') {
			$th = '<th class="nocolorize"><div>';
		} else {
			$th = '<th'.($gbt[0][0][$i]=='Name' && $stemByName ? ' aria-sort="ascending"' : '').'><div>';
		}
		$th .= $gbt[0][0][$i]=='Last Login' ? _('Last sign-in') : $gbt[0][0][$i];
		$d2 = '';
		if (($gbt[0][0][$i]=='Section' || ($isdiag && $i==4)) && (!$istutor || $tutorsection=='')) {
			$d2 .= "<select id=\"secfiltersel\" onchange=\"chgsecfilter()\" aria-label=\"Section\"><option value=\"-1\" ";
			if ($secfilter==-1) {$d2 .= 'selected=1';}
			$d2 .= '>'. _('All'). '</option>';
			$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid ORDER BY section");
			$stm->execute(array(':courseid'=>$cid));
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				if ($row[0]=='') { continue;}
				$d2 .= "<option value=\"" . Sanitize::encodeStringForDisplay($row[0]) . "\" ";
				if ($row[0]==$secfilter) {
					$d2 .= 'selected=1';
				}
				$d2 .= ">" . Sanitize::encodeStringForDisplay($row[0]) . "</option>";
			}
			$d2 .= "</select>";
			if ($gbt[0][0][$i]=='Section') { // over the table, so a phone has it too
				$stemSectionPick = str_replace('aria-label="Section"', '', $d2);
				$d2 = '';
			}
		} else if ($gbt[0][0][$i]=='Name') {
			$d2 .= stemHeadLine(_('by last name'));
		}
		$row1 .= $th . $d2 . '</div></th>';
		if ($gbt[0][0][$i]=='Last Login') {
			$sortarr[] = "'D'";
		} else if ($i != 1) {
			$sortarr[] = "'S'";
		}
	}
	$n=0;

	//get collapsed gb cat info
	if (count($gbt[0][2])>1) {

		$collapsegbcat = array();
		for ($i=0;$i<count($gbt[0][2]);$i++) {

			if (isset($overridecollapse[$gbt[0][2][$i][10]])) {
				$collapsegbcat[$gbt[0][2][$i][1]] = $overridecollapse[$gbt[0][2][$i][10]];
			} else {
				$collapsegbcat[$gbt[0][2][$i][1]] = $gbt[0][2][$i][12];
			}
		}
	}

	if (!$hidepast && ($stemTotal = stemTotalHead($gbt)) !== '') {
		$row1 .= $stemTotal;
		$n++;
	}
	if ($totonleft && !$hidepast) {
		$n += gbInstrCatHdrs($gbt, $collapsegbcat, $row1);
	}
	// how many have finished each one: what its title opens. Only the students in this table are counted.
	$stemRows = [];
	foreach ($gbt as $rowIndex => $row) {
		if ($rowIndex > 0 && ($row[4][0] ?? 0) > 0) {
			$stemRows[$row[4][0]] = $rowIndex;
		}
	}
	$stemDone = stemGroups($cid, array_column(array_filter($gbt[0][1], function ($col) { return $col[6]==0 && $col[15]>1; }), 7),
		array_intersect_key($stemCounted, $stemRows), $stemWaiting);
	// The total can include work in a collapsed category. Only explain zeros that count.
	if ($catfilter < 0 && !$hidepast && $availshow == 3) {
		foreach ($gbt[0][1] as $j => $col) {
			if ($col[6] != 0 || $col[3] > $equivavailshow) {
				continue;
			}
			foreach ($stemDone[$col[7]]['grade'] ?? [] as $uid) {
				if (stemCountsAsZero($gbt, $j, $stemRows[$uid], $availshow)) {
					$stemWaitingHere = true;
					break 2;
				}
			}
		}
	}
	if ($catfilter>-2) {
		for ($i=0;$i<count($gbt[0][1]);$i++) { //assessment headers
			if (!$isteacher && !$istutor && $gbt[0][1][$i][4]==0) { //skip if hidden
				continue;
			}
			if ($hidenc==1 && $gbt[0][1][$i][4]==0) { //skip NC
				continue;
			} else if ($hidenc==2 && ($gbt[0][1][$i][4]==0 || $gbt[0][1][$i][4]==3)) {//skip all NC
				continue;
			}
			if ($gbt[0][1][$i][3]>$equivavailshow) {
				continue;
			}
			if ($hidepast && $gbt[0][1][$i][3]==0) {
				continue;
			}
			if (isset($collapsegbcat[$gbt[0][1][$i][1]]) && $collapsegbcat[$gbt[0][1][$i][1]]==2) {
				continue;
			}
			//name
			$thc = 'cat'.($gbt[0][1][$i][1]%10);
			$stemPicks[substr_count($row1, '<th')] = ['name' => $gbt[0][1][$i][0], 'open' => $gbt[0][1][$i][3]==1];
			$row1 .= '<th class="'.$thc.'" data-pts="'.$gbt[0][1][$i][2].'">';
			$stemTitle = formatHeaderText($gbt[0][1][$i][0]);
			// the title opens everyone's grades; the settings are one press further on
			$stemAll = '';
			if ($gbt[0][1][$i][6]==0) {
				$stemAll = 'isolateassessgrade.php?cid='.$cid.'&amp;aid='.$gbt[0][1][$i][7];
			} else if ($gbt[0][1][$i][6]==1 && ($isteacher || ($istutor && $gbt[0][1][$i][8]==1))) {
				$stemAll = "addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$i][7]}&amp;isolate=true";
			} else if ($gbt[0][1][$i][6]==3 && $isteacher) {
				$stemAll = "edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$i][7]}&amp;isolate=true";
			}
			$stemFinished = '';
			if ($gbt[0][1][$i][6]==0 && isset($stemDone[$gbt[0][1][$i][7]])) {
				$stemAid = $gbt[0][1][$i][7];
				$stemPicks[array_key_last($stemPicks)]['aid'] = $stemAid;
				if (stemGroupSize($stemDone[$stemAid]) > 0) {
					$stemFinished = stemFinishedWords($stemDone[$stemAid]);
					$stemPicks[array_key_last($stemPicks)]['finished'] = $stemFinished;
				}
			}
			if ($stemAll !== '') {
				$stemTitle = '<a class="stem-gb-title" aria-label="'.Sanitize::encodeStringForDisplay(sprintf(_('Results for %s'), $gbt[0][1][$i][0])
					.($stemFinished === '' ? '' : ', '.$stemFinished)).'" href="'.$stemAll.'"><span>'.$stemTitle.'</span>'.($stemFinished === '' ? '' : '<span class="stem-gb-done">'.$stemFinished.'</span>').'</a>';
			}
			$stemWays = $stemAll === '' ? [] : [$gbt[0][1][$i][6]==0 ? _('Who has finished') : _('Everyone\'s scores') => $stemAll];
			//points, due date, links
			$stemPts = sprintf(ngettext('%s pt', '%s pts', (int) ceil($gbt[0][1][$i][2])), $gbt[0][1][$i][2]);
			$d2 = [stemOneLine($stemPts)];
			// an offline grade has no due date: its date is when students get to see it
			if ($includeduedate && $gbt[0][1][$i][6]!=1 && $gbt[0][1][$i][11]<2000000000 && $gbt[0][1][$i][11]>0) {
				// one line under the name: what it is out of comes with the pointer, and stands on the page the name opens
				$d2 = ['<span title="'.stemDate($gbt[0][1][$i][11]).', '.$stemPts.'">'.stemOneLine(sprintf(_('Due %s'), stemDayNarrow($gbt[0][1][$i][11]))).'</span>'];
			}
			$d2 = '<span>' . implode('</span><span>', $d2) . '</span>' . stemColumnNote($gbt[0][1][$i]);
			//links
			$stemMore = [];
			if ($gbt[0][1][$i][6]==0 ) { //online
				if ($isteacher && $gbt[0][1][$i][10]==true) {
					$stemMore = [_('Results by group') => "isolateassessbygroup.php?cid=$cid&amp;aid={$gbt[0][1][$i][7]}"];
				}
			} else if ($gbt[0][1][$i][6]==1 && $isteacher) { //offline
				$stemMore = [_('Settings') => "addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$i][7]}"];
			} else if ($gbt[0][1][$i][6]==2  && $isteacher) { //discussion
				$stemMore = [_('Settings') => "addforum.php?id={$gbt[0][1][$i][7]}&amp;cid=$cid&amp;from=gb"];
			} else if ($gbt[0][1][$i][6]==3  && $isteacher) { //exttool
				$stemMore = [_('Settings') => "addlinkedtext.php?id={$gbt[0][1][$i][7]}&amp;cid=$cid&amp;from=gb"];
			}
			foreach ($stemMore as $word => $url) {
				$d2 .= ' <a href="'.$url.'">'.$word.'</a>';
			}
			$stemPicks[array_key_last($stemPicks)]['links'] = $stemWays + $stemMore;
			$row1 .= '<div>'.$stemTitle.stemHeadLine($d2).'</div></th>';
			$n++;
		}
	}
	if (!$totonleft && !$hidepast) {
		$n += gbInstrCatHdrs($gbt, $collapsegbcat, $row1);
	}
	[$stemCompleted, $stemMixed] = stemGradebookCompletions($stemPicks, $stemDone);
	$stemEmpty = !$stemRows;
	if (!$stemEmpty) {
		stemGradebookPicks($stemSectionPick, $stemPicks);
		$stemColumns = count($stemPicks) > 1 && $catfilter > -2 ? stemColumnOrder() : '';
		echo '<div class="stem-gb-context">';
		echo $stemColumns === '' ? '' : '<p class="stem-gb-order">' . $stemColumns . '</p>';
		if ($catfilter < 0 && !$hidepast && $availshow == 3) {
			echo '<p class="stem-gb-counts">', _('Grade so far includes work due or started.'),
				$stemWaitingHere ? ' ' . _('Ungraded answers count as 0 for now.') : '', '</p>';
		}
		if ($stemMixed && $stemCompleted) {
			echo '<p class="stem-gb-mixed">', _('Finished counts cover only assignments that track progress.'), '</p>';
		}
		echo '</div>';
	} else {
		stemGradebookEmpty($stemSectionPick);
	}
	echo '<div id="bigcontmyTable">';
	if ($headerslocked) {
		echo '<div id="tblcontmyTable" class="sticky-table" role="region" tabindex="0" aria-label="'._('Gradebook scores').'">';
	} else {
		echo '<div id="tblcontmyTable" role="region" tabindex="0" aria-label="'._('Gradebook scores').'">';
	}

	//echo '<div id="gbloading">'._('Loading...').'</div>';
	echo '<table class="gb stem-gb-all', $stemEmpty ? ' stem-gb-empty' : '', '" id="myTable"><thead>';

	echo '<tr>'.$row1.'</tr></thead><tbody>';
	//create student rows
	if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
		$userimgbase = $urlmode."{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles";
	} else {
		$userimgbase = "$imasroot/course/files";
	}
	$stemSigns = false;
	for ($i=1;$i<count($gbt);$i++) {
		if ($stemEmpty) { // no average of nobody
			break;
		}
		if ($i==1) {$insdiv = "<div>";  $enddiv = "</div>";} else {$insdiv = ''; $enddiv = '';}
		if ($gbt[$i][0][0]=='Averages') {
			echo '<tr class="stem-gb-average">';
		} else if ($i%2!=0) {
			echo "<tr class=even onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\">";
		} else {
			echo "<tr class=odd onMouseOver=\"highlightrow(this)\" onMouseOut=\"unhighlightrow(this)\">";
		}
		$stemUid = $gbt[$i][4][0] ?? 0;
		$stemOpen = false; // some of what the total counts is not finished or not graded, so it is not a low score yet
		$stemToGrade = 0;
		foreach ($gbt[$i][0][0]=='Averages' ? [] : $gbt[0][1] as $j => $col) {
			$stemCounts = $col[6]==0 && $col[4]>0 && empty($gbt[$i][1][$j][14]);
			$stemToGrade += $stemCounts && isset($stemWaiting[$col[7]][$stemUid]) ? 1 : 0;
			$stemOpen = $stemOpen || ($stemCounts && (isset($stemWaiting[$col[7]][$stemUid]) || isset($stemUnfinished[$col[7]][$stemUid])));
		}
		echo '<th class="locked" scope="row" data-sort="', Sanitize::encodeStringForDisplay($gbt[$i][0][0]), '"><div class="trld">';
		if ($gbt[$i][0][0]!="Averages" && $isteacher) {
			echo "<input type=\"checkbox\" name='checked[]' id='chkbx$i' value='{$gbt[$i][4][0]}' />";
		}
		echo '<label for="chkbx'.$i.'"';
		if (!empty($gbt[$i][4][1]) && $gbt[$i][4][1]>0) {
			echo ' class="greystrike"';
		}
		echo '>'."<a href=\"gradebook.php?cid=$cid&amp;stu={$gbt[$i][4][0]}\">";
		echo $gbt[$i][0][0]=='Averages' ? _('Class average') : stemNameByLast($gbt[$i][0][0]);
		if (!empty($gbt[$i][4][3]) && $gbt[$i][4][3]==1) {
			$stemSigns = true;
			echo stemFeedbackSign(_('Has overall feedback'));
		}
		echo '</a></label>';
		// Before the first due date there can be progress to show but no points to divide by.
		$stemHasTotal = $catfilter < 0 && !$hidepast && !empty($gbt[$i][3][4+$availshow]);
		if ($stemHasTotal || isset($stemCompleted[$stemUid])) {
			echo ' <span class="stem-row-grade" hidden>';
			if ($stemHasTotal) {
				$low = $stemUid > 0 && !$stemOpen && $gbt[$i][3][$availshow] < .6*$gbt[$i][3][4+$availshow];
				echo '<span class="stem-row-total', $low ? ' stem-low' : '', '">', stemPercent($gbt[$i][3][$availshow], $gbt[$i][3][4+$availshow]), '</span>';
			}
			if (isset($stemCompleted[$stemUid])) {
				echo '<small>', sprintf(_('%1$d of %2$d finished'), ...$stemCompleted[$stemUid]), '</small>';
			}
			echo '</span>';
		}
		if (isset($stemHelp[$gbt[$i][4][0]])) {
			echo ' <span class="stem-help-mark">', _('may need help'), '</span>';
		}
		ob_start(); // what is missing or waiting is counted in the cells, then said by the name
		echo '</div></th>';
		if ($showpics==1 && !empty($gbt[$i][4][2])) { //file_exists("$curdir//files/userimg_sm{$gbt[$i][4][0]}.jpg")) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_sm{$gbt[$i][4][0]}.jpg\" alt=\"User picture\"/></div></td>";
		} else if ($showpics==2 && !empty($gbt[$i][4][2])) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_{$gbt[$i][4][0]}.jpg\" alt=\"User picture\"/></div></td>";
		} else if (!empty($gbt[$i][4][2])) {
			echo "<td><div class=\"trld\"><img class=\"pii-image\" src=\"$userimgbase/userimg_{$gbt[$i][4][0]}.jpg\" alt=\"User picture\" style=\"display:none\"/></div></td>";
		} else {
			echo "<td><div class=\"trld\"></div></td>";
		}
		for ($j=($gbt[0][0][1]=='ID'?1:2);$j<count($gbt[0][0]);$j++) {
			if ($gbt[0][0][$j]=='Last Login' && !empty($gbt[$i][4][5])) {
				echo '<td data-sort="'.Sanitize::onlyInt($gbt[$i][4][5]).'">'.$insdiv.stemDay($gbt[$i][4][5]).$enddiv.'</td>';
			} else if (isset($gbt[$i][0][$j])) {
                echo '<td>'.$insdiv.$gbt[$i][0][$j].$enddiv .'</td>';
            } else {
                echo '<td>'.$insdiv.$enddiv .'</td>';
            }
		}

		if (!$hidepast) {
			echo stemOverallCell($gbt[$i], $gbt[0][3], $stemToGrade, $stemOpen, $gbt[0][4][0]==0);
		}
		if ($totonleft && !$hidepast) {
			gbInstrCatCols($gbt, $i, $insdiv, $enddiv);
		}
		//assessment values
		if ($catfilter>-2) {
			for ($j=0;$j<count($gbt[0][1]);$j++) {
				if (!$isteacher && !$istutor && $gbt[0][1][$j][4]==0) { //skip if hidden
					continue;
				}
				if ($hidenc==1 && $gbt[0][1][$j][4]==0) { //skip NC
					continue;
				} else if ($hidenc==2 && ($gbt[0][1][$j][4]==0 || $gbt[0][1][$j][4]==3)) {//skip all NC
					continue;
				}
				if ($gbt[0][1][$j][3]>$equivavailshow) {
					continue;
				}
				if ($hidepast && $gbt[0][1][$j][3]==0) {
					continue;
				}
				if (isset($collapsegbcat[$gbt[0][1][$j][1]]) && $collapsegbcat[$gbt[0][1][$j][1]]==2) {
					continue;
				}
				//if online, not average, and either score exists and active, or score doesn't exist and assess is current,
                if (isset($gbt[$i][1][$j][4]) && $gbt[$i][1][$j][4]!='average' && 
                    $gbt[0][1][$j][6]==0 && 
                    ((isset($gbt[$i][1][$j][3]) && $gbt[$i][1][$j][3]>9) || 
                    (!isset($gbt[$i][1][$j][3]) && $gbt[0][1][$j][3]==1))
                ) {
					$stemActive = ' isact';
				} else {
					$stemActive = '';
				}
				// sorted by the score, not by words such as "4 of 5 answered" that stand for a 0 so far
				$stemSortBy = '';
				if ($gbt[0][1][$j][6]==0 && is_numeric($gbt[$i][1][$j][0] ?? null)
					&& ($gbt[$i][1][$j][0] != 0 || !isset($stemWaiting[$gbt[0][1][$j][7]][$gbt[$i][4][0] ?? 0]))
				) {
					$stemSortBy = ' data-sort="'.(float) $gbt[$i][1][$j][0].'"';
				}
				// a finished score under 60%, the same line as "may need help"
				if ($gbt[$i][0][0]!='Averages' && $gbt[0][1][$j][2]>0 && is_numeric($gbt[$i][1][$j][0] ?? null)
					&& $gbt[$i][1][$j][0] < .6*$gbt[0][1][$j][2] && empty($gbt[$i][1][$j][14])
					&& ($gbt[0][1][$j][6]!=0 || (($gbt[$i][1][$j][3] ?? 0) % 10 != 2
						&& !isset($stemWaiting[$gbt[0][1][$j][7]][$gbt[$i][4][0]]) && !isset($stemUnfinished[$gbt[0][1][$j][7]][$gbt[$i][4][0]])))
				) {
					$stemActive .= ' stem-low';
				}
				$stemSections = $gbt[0][1][$j][17] ?? null; // the sections it is limited to
				// not when it is hidden from the gradebook, with a date of the student's own, or for some sections only:
				// whether it is missing is not certain here
				$stemIsMissing = $gbt[$i][0][0]!='Averages' && $gbt[0][1][$j][6]==0 && !isset($gbt[$i][1][$j][0]) && empty($gbt[$i][1][$j][14])
					&& $gbt[0][1][$j][3]==0 && $gbt[0][1][$j][4]!=0 && empty($gbt[$i][1][$j][6]) && $stemSections === null;
				if ($stemIsMissing) {
					$stemActive .= ' stem-low';
				}
				$stemDropped = !empty($gbt[$i][1][$j][5]) && ($gbt[$i][1][$j][5] & (1 << $availshow)) && !$hidepast;
				echo '<td class="r'.$stemActive.'"'.$stemSortBy.'><div', $stemDropped ? ' class="stem-dropped"' : '', '>';
				if ($gbt[0][1][$j][6]==0) {//online
					if (isset($gbt[$i][1][$j][0])) {
						// an average that would count answers still to grade as 0 waits until they are graded
						// only for answers of students the average counts: in this view, not locked, not excused
						$stemAvgWaits = false;
						if ($gbt[$i][1][$j][4]=='average' && !empty($stemWaiting[$gbt[0][1][$j][7]])) {
							foreach ($gbt as $stemRow) {
								$stemUid = $stemRow[4][0] ?? 0;
								if (isset($stemWaiting[$gbt[0][1][$j][7]][$stemUid], $stemCounted[$stemUid]) && empty($stemRow[1][$j][14])) {
									$stemAvgWaits = true;
									break;
								}
							}
						}
						if ($gbt[$i][1][$j][4]=='average') {
							if ($stemAvgWaits) {
								$avgtip = '';
							} else if ($gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.sprintf(_('%1$s of %2$s'), $gbt[$i][1][$j][0], $gbt[0][1][$j][2])."\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= $stemAvgWaits ? _('Some answers are still to grade') : _('5-number summary:').' '.$gbt[0][1][$j][9];
							if ($gbt[0][1][$j][15] > 1) {
								echo "<a href=\"gb-itemanalysis2.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;aid={$gbt[0][1][$j][7]}\" ";
							} else {
								echo "<a href=\"gb-itemanalysis.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;aid={$gbt[0][1][$j][7]}\" ";
							}
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							if ($gbt[0][1][$j][15] > 1) { // assess2
								echo "<a href=\"$assessGbUrl?stu=$stu&amp;cid=$cid&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">";
							} else {
								echo "<a href=\"gb-viewasid.php?stu=$stu&amp;cid=$cid&amp;asid={$gbt[$i][1][$j][4]}&amp;uid={$gbt[$i][4][0]}\">";
							}
						}
                        
						$stemUnscored = $gbt[$i][1][$j][4] !== 'average' && empty($gbt[$i][1][$j][14]) // 14: excused
							&& isset($stemWaiting[$gbt[0][1][$j][7]][$gbt[$i][4][0]]) && is_numeric($gbt[$i][1][$j][0]);
						//a score for part of the work says how much of it that is
						$stemPart = $gbt[0][1][$j][6] == 0 && $gbt[$i][1][$j][4] !== 'average' && empty($gbt[$i][1][$j][14])
							? ($stemUnfinished[$gbt[0][1][$j][7]][$gbt[$i][4][0]] ?? '') : '';
						$stemState = ($gbt[$i][1][$j][3] ?? 0) % 10; // 10 more when it is still open
						$stemZero = is_numeric($gbt[$i][1][$j][0]) && $gbt[$i][1][$j][0] == 0;
						if ($stemUnscored && $stemZero) {
							echo '<span class="stem-to-grade">', _('To grade'), '</span>';
						} else if ($stemState == 2 && $stemZero && $stemPart !== '') {
							// nothing is scored yet, so how far it got says more than the 0
							echo '<span class="stem-zero">', $stemPart, '</span>';
							$stemPart = '';
							$stemState = 0;
						} else if ($stemAvgWaits) {
							echo '–<span class="sr-only"> ', _('after grading'), '</span>';
						} else {
							echo stemGradebookScore($gbt[$i][1][$j], $gbt[0][1][$j][2], $gbt[$i][1][$j][4]=='average');
						}

						echo '</a>';
						//outside the link, so the points/percent switch still finds the number
						echo stemScoreNote($stemState, $stemPart);
						if ($stemUnscored && !$stemZero) {
							echo '<span class="stem-to-grade">', stemNote(_('some to grade')), '</span>';
						}
						if (!empty($gbt[$i][1][$j][1])) {
							echo stemFeedbackSign();
						}

					} else { //no score
						if ($gbt[$i][0][0]=='Averages') {
							echo '<span class="stem-none" title="', _('No scores yet'), '">–<span class="sr-only"> ', _('No scores yet'), '</span></span>';
						} else {
							if (!empty($gbt[$i][1][$j][14])) {
								$stemNone = _('Excused');
							} else if ($stemSections !== null && !in_array(strtolower($stemCounted[$gbt[$i][4][0]]['section'] ?? ''), $stemSections)) {
								$stemNone = _('Not assigned');
							} else if ($stemIsMissing) {
								$stemNone = '<span class="stem-missing">'._('Missing').'</span>';
							} else {
								$stemNone = '<span class="stem-none">'._('Not started').'</span>';
							}
							if ($gbt[0][1][$j][15] > 1) { // assess2
								echo "<a href=\"$assessGbUrl?stu=$stu&amp;cid=$cid&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">$stemNone</a>";
							} else {
								echo "<a href=\"gb-viewasid.php?stu=$stu&amp;cid=$cid&amp;asid=new&amp;aid={$gbt[0][1][$j][7]}&amp;uid={$gbt[$i][4][0]}\">$stemNone</a>";
							}
						}
					}
					if (isset($gbt[$i][1][$j][6]) ) {
						echo stemExceptionNote($gbt[$i][1][$j][6]);
					}
				} else if ($gbt[0][1][$j][6]==1) { //offline
					if ($isteacher) {
						if ($gbt[$i][0][0]=='Averages') {
							if (!empty($gbt[0][1][$j][2]) && $gbt[0][1][$j][2]>0 && isset($gbt[$i][1][$j][0])) {
								$avgtip = _('Mean:').' '.stemPercent($gbt[$i][1][$j][0], $gbt[0][1][$j][2])."\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];

							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$j][7]}\" ";
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades={$gbt[$i][4][0]}&amp;gbitem={$gbt[0][1][$j][7]}\">";
						}
					} else if ($istutor && $gbt[0][1][$j][8]==1) {
						if ($gbt[$i][0][0]=='Averages') {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades=all&amp;gbitem={$gbt[0][1][$j][7]}\">";
						} else {
							echo "<a href=\"addgrades.php?stu=$stu&amp;cid=$cid&amp;grades={$gbt[$i][4][0]}&amp;gbitem={$gbt[0][1][$j][7]}\">";
						}
					}
					if (isset($gbt[$i][1][$j][0])) {
						echo stemGradebookScore($gbt[$i][1][$j], $gbt[0][1][$j][2], $gbt[$i][0][0]=='Averages');

						if (isset($gbt[$i][1][$j][3]) && $gbt[$i][1][$j][3]==1) {
							echo stemScoreNote(1);
						}
					} else {
						echo '<span class="stem-none">', _('No score yet'), '</span>';
					}
					if ($isteacher || ($istutor && $gbt[0][1][$j][8]==1)) {
						echo '</a>';
					}
					if (!empty($gbt[$i][1][$j][1])) {
						echo stemFeedbackSign();
					}
				} else if ($gbt[0][1][$j][6]==2) { //discuss
					if (isset($gbt[$i][1][$j][0])) {
						if ( $gbt[$i][0][0]!='Averages') {
							echo "<a href=\"viewforumgrade.php?cid=$cid&amp;stu=$stu&amp;uid={$gbt[$i][4][0]}&amp;fid={$gbt[0][1][$j][7]}\">";
							echo stemGradebookScore($gbt[$i][1][$j], $gbt[0][1][$j][2], $gbt[$i][0][0]=='Averages');
							echo '</a>';
						} else {
							if ($gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.stemPercent($gbt[$i][1][$j][0], $gbt[0][1][$j][2])."\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];
							echo "<span data-tip=\"".Sanitize::encodeStringForDisplay($avgtip)."\"> ";
							echo stemGradebookScore($gbt[$i][1][$j], $gbt[0][1][$j][2], $gbt[$i][0][0]=='Averages');

							echo '</span>';
						}
						if (!empty($gbt[$i][1][$j][1])) {
							echo stemFeedbackSign();
						}
					} else {
						if ($isteacher && $gbt[$i][0][0]!='Averages') {
							echo "<a href=\"viewforumgrade.php?cid=$cid&amp;stu=$stu&amp;uid={$gbt[$i][4][0]}&amp;fid={$gbt[0][1][$j][7]}\"><span class=\"stem-none\">", _('No score yet'), "</span></a>";
						} else {
							echo '<span class="stem-none">', _('No score yet'), '</span>';
						}
					}

				} else if ($gbt[0][1][$j][6]==3) { //exttool
					if ($isteacher) {
						if ($gbt[$i][0][0]=='Averages') {
							if (isset($gbt[$i][1][$j][0]) && $gbt[0][1][$j][2]>0) {
								$avgtip = _('Mean:').' '.stemPercent($gbt[$i][1][$j][0], $gbt[0][1][$j][2])."\n";
							} else {
								$avgtip = '';
							}
							$avgtip .= _('5-number summary:').' '.$gbt[0][1][$j][9];
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$j][7]}\" ";
							echo 'data-tip="'.Sanitize::encodeStringForDisplay($avgtip).'" ';
							echo ">";
						} else {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid={$gbt[$i][4][0]}&amp;lid={$gbt[0][1][$j][7]}\">";
						}
					} else if ($istutor && $gbt[0][1][$j][8]==1) {
						if ($gbt[$i][0][0]=='Averages') {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid=all&amp;lid={$gbt[0][1][$j][7]}\">";
						} else {
							echo "<a href=\"edittoolscores.php?stu=$stu&amp;cid=$cid&amp;uid={$gbt[$i][4][0]}&amp;lid={$gbt[0][1][$j][7]}\">";
						}
					}
					if (isset($gbt[$i][1][$j][0])) {
						echo stemGradebookScore($gbt[$i][1][$j], $gbt[0][1][$j][2], $gbt[$i][0][0]=='Averages');

						if ($gbt[$i][1][$j][3]==1) {
							echo stemScoreNote(1);
						}
					} else {
						echo '<span class="stem-none">', _('No score yet'), '</span>';
					}
					if ($isteacher || ($istutor && $gbt[0][1][$j][8]==1)) {
						echo '</a>';
					}
					if (!empty($gbt[$i][1][$j][1])) {
						echo stemFeedbackSign();
					}
				}
				if (!empty($gbt[$i][1][$j][14]) && (isset($gbt[$i][1][$j][0]) || $gbt[0][1][$j][6]!=0)) {
					echo stemNote(_('excused'));
				}
				if ($stemDropped) {
					echo stemNote(_('dropped'));
				}
				echo '</div></td>';
			}
		}
		if (!$totonleft && !$hidepast) {
			gbInstrCatCols($gbt, $i, $insdiv, $enddiv);
		}
		$stemCells = ob_get_clean();
		$stemSigns = $stemSigns || strpos($stemCells, 'stem-feedback-sign') !== false;
		$stemFacts = [];
		if ($missing = substr_count($stemCells, 'class="stem-missing"')) {
			$stemFacts[] = '<strong class="stem-missing">' . sprintf(_('%d missing'), $missing) . '</strong>';
		}
		if ($toGrade = substr_count($stemCells, 'class="stem-to-grade"')) {
			$stemFacts[] = sprintf(_('%d to grade'), $toGrade);
		}
		if (isset($stemHelp[$gbt[$i][4][0]])) {
			array_unshift($stemFacts, '<span class="stem-help-fact">' . _('may need help') . '</span>');
		}
		if ($stemFacts) {
			echo ' <span class="stem-row-facts" hidden>', stemBits($stemFacts, true), '</span>';
		}
		echo $stemCells, '</tr>';
	}
	echo "</tbody></table></div></div>";
	echo $stemEmpty ? '' : stemScoreKey(_('missing, or a final score below 60%'), $stemSigns);
	if ($n>0) {
		$sarr = array_merge($sortarr, array_fill(0,$n,"'N'"));
	} else {
		$sarr = $sortarr;
	}

	$sarr = implode(",",$sarr);
	if (count($gbt)<500) {
		if ($avgontop) {
			echo "<script>initSortTable('myTable',Array($sarr),true,true,false);</script>\n";
		} else {
			echo "<script>initSortTable('myTable',Array($sarr),true,false);</script>\n";
		}
	}
	echo "<script>gbSetHdrOffset();</script>\n";

}

?>
