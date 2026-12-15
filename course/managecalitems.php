<?php
//IMathAS:  Manage Calendar Items
//(c) 2008 David Lippman

/*** master php includes *******/
require_once "../init.php";

if (!isset($teacherid)) {
	echo _("You must be a teacher to access this page");
	exit;
}

$cid = Sanitize::courseId($_GET['cid']);
if (isset($_GET['from']) && $_GET['from']=='cal') {
	$from = 'cal';
} else {
	$from = 'cp';
}

//form processing
if (isset($_POST['submit'])) {
	//delete any marked for deletion
	if (isset($_POST['del']) && count($_POST['del'])>0) {
		foreach ($_POST['del'] as $id=>$val) {
			$stm = $DBH->prepare("DELETE FROM imas_calitems WHERE id=:id AND courseid=:courseid");
			$stm->execute(array(':id'=>$id, ':courseid'=>$cid));
		}
	}
	$err = '';
	//update the rest
	if (isset($_POST['tag']) && count($_POST['tag'])>0) {
		foreach ($_POST['tag'] as $id=>$tag) {
			$date = $_POST['date'.$id];
			if (preg_match('/(\d+)\s*\/(\d+)\s*\/(\d+)/',$date,$dmatches)) {
				$date = mktime(12,0,0,$dmatches[1],$dmatches[2],$dmatches[3]);
				$stm = $DBH->prepare("UPDATE imas_calitems SET date=:date,tag=:tag,title=:title WHERE id=:id AND courseid=:courseid");
				$stm->execute(array(':date'=>$date, ':tag'=>Sanitize::stripHtmlTags($tag),
					':title'=>Sanitize::stripHtmlTags($_POST['txt'][$id]), ':id'=>$id, ':courseid'=>$cid));
			} else {
				$err .= sprintf(_('Error parsing date "%s"; no change made. '), Sanitize::encodeStringForDisplay($date));
			}
		}
	}

	//add new
	$newcnt = 0;
	while (isset($_POST['datenew-'.$newcnt])) {
		if (trim($_POST['tagnew-'.$newcnt])!='' && (trim($_POST['txtnew-'.$newcnt])!='' || $_POST['tagnew-'.$newcnt] != '!')) {
			$date = $_POST['datenew-'.$newcnt];
			if (preg_match('/(\d+)\s*\/(\d+)\s*\/(\d+)/',$date,$dmatches)) {
				$datenew = mktime(12,0,0,$dmatches[1],$dmatches[2],$dmatches[3]);
				$dayofweek = date('w', $datenew);
				$tag = Sanitize::stripHtmlTags($_POST['tagnew-'.$newcnt]);
				$title = Sanitize::stripHtmlTags($_POST['txtnew-'.$newcnt]);
				$qarr = [$cid, $datenew, $tag, $title];
				$repeatvalid = true;
				if (!empty($_POST['repeat'.$newcnt]) && is_array($_POST['repeat'.$newcnt])) {
					if (!isset($_POST['repeatN'.$newcnt]) || !is_numeric($_POST['repeatN'.$newcnt])) {
						$err .= _('Invalid repeat count; new item skipped. ');
						$repeatvalid = false;
					} else {
						$repeatN = intval($_POST['repeatN'.$newcnt]);
						foreach ($_POST['repeat'.$newcnt] as $daytorepeat) {
							if (!is_numeric($daytorepeat)) {
								$err .= _('Invalid repeat day; new item skipped. ');
								$repeatvalid = false;
								break;
							}
							$dayoffset = (intval($daytorepeat) - $dayofweek + 7)%7;
							for ($i=($dayoffset==0)?1:0;$i<$repeatN;$i++) {
								$date = strtotime("+$dayoffset days +$i weeks", $datenew);
								array_push($qarr, $cid, $date, $tag, $title);
							}
						}
					}
				}
				if ($repeatvalid) {
					$ph = Sanitize::generateQueryPlaceholdersGrouped($qarr, 4);
					$stm = $DBH->prepare("INSERT INTO imas_calitems (courseid,date,tag,title) VALUES $ph");
					$stm->execute($qarr);
				}
			}  else {
				$err .= sprintf(_('Error parsing date "%s"; new item skipped. '), Sanitize::encodeStringForDisplay($date));
			}
		}
		$newcnt++;
	}
	if ($err !== '') {
		require_once '../header.php';
		echo '<p>'.$err.'</p>';
		echo '<p><a href="managecalitems.php?cid='.$cid.'">Back</a></p>';
		require_once '../footer.php';
		exit;
	}
	if ($_POST['submit']=='Save') {
		if ($from=='cp') {
			$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf" . "&r=" . Sanitize::randomQueryStringParam());
		} else {
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/showcalendar.php?cid=$cid" . "&r=" . Sanitize::randomQueryStringParam());
		}
		exit;
	}
}


//HTML output
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
$placeinhead .= '<script type="text/javascript">
	$(document).on("change","#calendar-event-form input",txtchg);
	$(document).on("submit","#calendar-event-form",function() {
		window.onbeforeunload = null;
		return true;
	});
	function togglerepeat(el) {
		let newstate = (el.getAttribute("aria-expanded") == "false");
		$(el).next().toggle(newstate);
		el.setAttribute("aria-expanded", newstate);
	}
	var nextnewcnt = 0;
	function addnewevent(date) {
		var html = "<tr role=\"row\"><td role=\"cell\"><span class=\"stem-event-cell-label\" aria-hidden=\"true\">'. _('Date') .'</span><span id=\"ne"+nextnewcnt+"\" class=\"sr-only\">New event "+(nextnewcnt+1)+"</span>";
		html += "<input type=text class=dateinput id=\"datenew-"+nextnewcnt+"\" name=\"datenew-"+nextnewcnt+"\" aria-labelledby=\"new-event-date ne"+nextnewcnt+"\"> ";
		html += "<button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker(\'datenew-"+nextnewcnt+"\', this); return false\"><img src=\"'.$staticroot.'/img/cal.svg\" alt=\"Calendar\"/></button></td>";
		html += "<td role=\"cell\"><span class=\"stem-event-cell-label\" aria-hidden=\"true\">'. _('Calendar tag') .'</span><input name=\"tagnew-"+nextnewcnt+"\" id=\"tagnew-"+nextnewcnt+"\" type=text size=8  aria-labelledby=\"new-event-tag ne"+nextnewcnt+"\"/></td>";
        html += "<td class=\"stem-event-details-cell\" role=\"cell\"><span class=\"stem-event-cell-label\" aria-hidden=\"true\">'. _('Event details') .'</span><input name=\"txtnew-"+nextnewcnt+"\" id=\"txtnew-"+nextnewcnt+"\" type=text size=80  aria-labelledby=\"new-event-details ne"+nextnewcnt+"\"/>";
        html += "<button type=\"button\" onclick=\"togglerepeat(this)\" aria-controls=\"repeat"+nextnewcnt+"\" aria-expanded=\"false\">'._('Repeat').'</button>";
        html += "<span id=\"repeat"+nextnewcnt+"\" style=\"display:none\"><br/>'._('Repeat every').'"
          + "<input type=\"checkbox\" value=\"1\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Monday').'\">'._('M').' "
          + "<input type=\"checkbox\" value=\"2\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Tuesday').'\">'._('T').' "
          + "<input type=\"checkbox\" value=\"3\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Wednesday').'\">'._('W').' "
          + "<input type=\"checkbox\" value=\"4\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Thursday').'\">'._('Th').' "
          + "<input type=\"checkbox\" value=\"5\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Friday').'\">'._('F').' "
          + "<input type=\"checkbox\" value=\"6\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Saturday').'\">'._('Sa').' "
          + "<input type=\"checkbox\" value=\"0\" name=\"repeat"+nextnewcnt+"[]\" aria-label=\"'._('Sunday').'\">'._('Su').' "
          + "'._('for').' <label><input size=2 name=\"repeatN"+nextnewcnt+"\" value=1> '._('weeks').'</label></span></td></tr>";
        $("#newEventsTable tbody").append(html);
        if (typeof date != "undefined") {
            $("#datenew-"+nextnewcnt).val(date);
            $("#tagnew-"+nextnewcnt).val("!");
        } else {
            $("#datenew-"+nextnewcnt).val($("#datenew-"+(nextnewcnt-1)).val());
            $("#tagnew-"+nextnewcnt).val($("#tagnew-"+(nextnewcnt-1)).val());
            $("#txtnew-"+nextnewcnt).val($("#txtnew-"+(nextnewcnt-1)).val());
			$("#datenew-"+nextnewcnt).focus();
			txtchg();
        }
		nextnewcnt++;
	}
	var unsavedmsg = "'._("You have unrecorded changes.  Are you sure you want to abandon your changes?").'";
	var haschanged = false;
	function txtchg() {
		if (!haschanged) {
			haschanged = true;
			window.onbeforeunload = function() {return unsavedmsg;}
		}
	}
    </script>';
$pagetitle = _('Manage calendar events');
require_once "../header.php";

echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
if ($from=="cal") {
	echo "&gt; <a href=\"showcalendar.php?cid=$cid\">Calendar</a> ";
}
echo "&gt; ".$pagetitle."</div>\n";
echo '<div id="headermanagecalitems" class="pagetitle"><h1>'.$pagetitle.'</h1></div>';
echo '<p>'._('Course assignments appear on the calendar automatically. Add events here for other dates you want students to see.').'</p>';
$stm = $DBH->prepare("SELECT id,date,title,tag FROM imas_calitems WHERE courseid=:courseid ORDER BY date");
$stm->execute(array(':courseid'=>$cid));

?>
<form method="post" id="calendar-event-form" action="managecalitems.php?cid=<?php echo $cid.'&amp;from='.$from;?>">
<h2 id="calendar-existing"><?= _('Existing events') ?></h2>
<?php
$events = $stm->fetchAll(PDO::FETCH_NUM);
if (!$events) {
	echo '<p>'._('No custom events have been added.').'</p>';
} else {
?>
<div class="report-scroll stem-calendar-event-fields" role="region" tabindex="0" aria-labelledby="calendar-existing">
<table class="gb" role="table">
<thead role="rowgroup">
<tr role="row"><th scope="col" role="columnheader" id="event-date"><?= _('Date') ?></th><th scope="col" role="columnheader" id="event-tag"><?= _('Calendar tag') ?></th><th scope="col" role="columnheader" id="event-details"><?= _('Event details') ?></th><th scope="col" role="columnheader" id="event-delete"><?= _('Delete') ?></th></tr>
</thead>
<tbody role="rowgroup">
<?php
$cnt = 0;
foreach ($events as $row) {
	$cnt++;
	echo '<tr role="row">';
	$date = tzdate("m/d/Y",$row[1]);
	echo '<td role="cell"><span class="stem-event-cell-label" aria-hidden="true">'._('Date').'</span>';
	echo "<span id=\"ee$cnt\" class=\"sr-only\">".sprintf('Event %d', $cnt).'</span>';
	echo "<input type=text class=dateinput id=\"date" . Sanitize::onlyInt($row[0]) . "\" name=\"date".Sanitize::onlyInt($row[0])."\" value=\"";
	echo Sanitize::encodeStringForDisplay($date) . "\" oninput=\"txtchg()\" aria-labelledby=\"event-date ee". $cnt . "\" /> ";
	echo "<button type=\"button\" class=\"linkbutton\" onClick=\"displayDatePicker('date".Sanitize::onlyInt($row[0])."', this); return false\"><img src=\"$staticroot/img/cal.svg\" alt=\"Calendar\"/></button></td>";
	echo '<td role="cell"><span class="stem-event-cell-label" aria-hidden="true">'._('Calendar tag').'</span><input name="tag['.Sanitize::onlyInt($row[0]).']" type=text size=8 value="'.Sanitize::encodeStringForDisplay($row[3]).'" oninput="txtchg()" aria-labelledby="event-tag ee'.$cnt.'"/></td>';
	echo '<td class="stem-event-details-cell" role="cell"><span class="stem-event-cell-label" aria-hidden="true">'._('Event details').'</span><input name="txt['.Sanitize::onlyInt($row[0]).']" type=text size=80 value="'.Sanitize::encodeStringForDisplay($row[2]).'" oninput="txtchg()" aria-labelledby="event-details ee'.$cnt.'"/></td>';
	echo '<td role="cell"><span class="stem-event-cell-label" aria-hidden="true">'._('Delete').'</span><input type=checkbox name="del['.Sanitize::onlyInt($row[0]).']" aria-labelledby="event-delete ee'.$cnt.'"/></td>';
	echo '</tr>';
}
echo '</tbody></table></div>';
}
echo '<h2 id="calendar-new">'._('Add events').'</h2>';
echo '<div class="report-scroll stem-calendar-event-fields" role="region" tabindex="0" aria-labelledby="calendar-new">';
echo '<table class="gb" role="table" id="newEventsTable">
<thead role="rowgroup">
<tr role="row"><th scope="col" role="columnheader" id="new-event-date">'._('Date').'</th><th scope="col" role="columnheader" id="new-event-tag">'._('Calendar tag').'</th><th scope="col" role="columnheader" id="new-event-details">'._('Event details').'</th></tr>
</thead>
<tbody role="rowgroup">';
$now = time();
if (isset($_GET['addto']) && is_numeric($_GET['addto'])) {
	$date = tzdate("m/d/Y",intval($_GET['addto']));
} else if (isset($datenew)) {
	$date = tzdate("m/d/Y",$datenew);
} else  {
	$date = tzdate("m/d/Y",$now);
}
echo '<script>$(function() { addnewevent("'.Sanitize::encodeStringForDisplay($date).'");});</script>';
?>
</tbody>
</table>
</div>
<div class="stem-tool-group">
	<button type="button" onclick="addnewevent()"><?= _('Add another event') ?></button>
	<button type="submit" class="primary" name="submit" value="Save"><?= _('Save calendar events') ?></button>
</div>
</form>

<?php
require_once "../footer.php";
?>
