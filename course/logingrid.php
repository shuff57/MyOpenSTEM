<?php
//IMathAS:  Grid view of login log
//(c) 2013 David Lippman for Lumen Learning

require_once "../init.php";


$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (isset($_GET['secfilter'])) {
	$secfilter = Sanitize::onlyASCII($_GET['secfilter']);
	$_SESSION[$cid.'secfilter'] = $secfilter;
} else if (isset($_SESSION[$cid.'secfilter'])) {
	$secfilter = $_SESSION[$cid.'secfilter'];
} else {
	$secfilter = -1;
}
require_once "../includes/gbmode.php";
$gbmode = loadGbMode($cid, true, true);
$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked

$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a> &gt; ";
}
$curBreadcrumb .= "<a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Sign-in grid');

$overwriteBody = 0;
$body = "";

if (!isset($teacherid)) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = "You need to log in as a teacher to access this page";
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING
	$now = time();
	if (isset($_REQUEST['daterange'])) {
		require_once "../includes/parsedatetime.php";
		$start = parsedatetime($_REQUEST['sdate'],'12:00am');
		$end = parsedatetime($_REQUEST['edate'],'11:59pm');
		if (($end-$start)/86400>365) {
			$start = $end-365*24*60*60;
		}
	} else if (isset($_GET['start']) && is_numeric($_GET['start']) && intval($_GET['start'])+7*24*60*60<=$now) {
		$start = intval($_GET['start']);
		$end = $start + 7*24*60*60;
	} else {
		$end = $now;
		$start = 86400*ceil(($now-$tzoffset*60)/86400)+$tzoffset*60-7*24*60*60;
	}
	$starttime = stemDate($start);
	$endtime = stemDate($end);
	$sdate = tzdate("m/d/Y",$start);
    $edate = tzdate("m/d/Y",$end);
    $downloadqs = "&download=true&daterange=go&sdate=".Sanitize::encodeUrlParam($sdate)."&edate=".Sanitize::encodeUrlParam($edate);

	$logins = array();
	$stm = $DBH->prepare("SELECT userid,logintime FROM imas_login_log WHERE courseid=:courseid AND logintime>=:start AND logintime<=:end");
	$stm->execute(array(':courseid'=>$cid, ':start'=>$start, ':end'=>$end));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		if (!isset($logins[$row[0]])) { $logins[$row[0]] = array(); }
		$day = floor(($row[1] - $start)/86400);
		if (!isset($logins[$row[0]][$day])) {
			$logins[$row[0]][$day] = 1;
		} else {
			$logins[$row[0]][$day]++;
		}
	}

	$dates = array();
	for ($time=$start;$time<$end;$time+=86400) {
		$dates[] = tzdate("n/d",$time);
	}

	$stus = array();
	$query = "SELECT iu.LastName,iu.FirstName,iu.id,imas_students.locked FROM imas_users as iu JOIN imas_students ON iu.id=imas_students.userid ";
    $query .= "WHERE imas_students.courseid=:courseid ";
    $query .= "ORDER BY iu.LastName,iu.FirstName";
	$stm = $DBH->prepare($query);
    $stm->execute(array(':courseid'=>$cid));
    $haslocked = false;
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
        $stus[] = array($row[0].', '.$row[1], $row[2], $row[3]);
        if ($row[3]>0) { 
            $haslocked = true;
        }
	}
} //END DATA MANIPULATION

/******* begin html output ********/
if (isset($_GET['download'])) {
	header('Content-type: text/csv');
	header("Content-Disposition: attachment; filename=\"logingrid-$cid.csv\"");
	header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
	header('Pragma: public');

	echo _('Name');
	foreach ($dates as $date) {
		echo ','.$date;
	}
	echo "\n";
	$n = count($dates);
	foreach ($stus as $stu) {
		echo '"'.str_replace('"', '""', strip_tags($stu[0])).'"';
		for ($i=0;$i<$n;$i++) {
			echo ',';
			if (isset($logins[$stu[1]][$i])) {
				echo $logins[$stu[1]][$i];
			} else {
				echo 0;
			}
		}
		echo "\n";
	}
	exit;
}
$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js\"></script>";
$placeinhead .= '<style type="text/css"> table.logingrid td {text-align: center; border-right:1px solid #ccc;} table.logingrid td.left {text-align: left;}</style>';
require_once "../header.php";
if ($overwriteBody==1) {
	echo $body;
} else {
?>
	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<div id="headerlogingrid" class="pagetitle"><h1><?= _('Sign-in grid') ?></h1></div>

	<div class="cpmid">
		<a href="logingrid.php?cid=<?php echo $cid . $downloadqs;?>">Download as CSV</a>
	</div>

	<form method="post" action="logingrid.php?cid=<?php echo $cid;?>">
	<p><?= sprintf(_('How many times each student signed in, %s to %s.'), $starttime, $endtime) ?></p>
	<p>
<?php
	echo '<a href="logingrid.php?cid='.$cid.'&start='.($start-7*24*60*60).'">'._('Previous week').'</a> ';
	if ($end<$now) {
		echo '<a href="logingrid.php?cid='.$cid.'&start='.($start+7*24*60*60).'">'._('Next week').'</a> ';
	}
?>
	</p>
	<p class="stem-dates"><?= _('From') ?> <input type="text" class="dateinput" name="sdate" value="<?php echo $sdate;?>" aria-label="Start date">
	<button type="button" class="linkbutton" onClick="displayDatePicker('sdate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button><?= ' '._('to') ?>
	<input type="text" class="dateinput" name="edate" value="<?php echo $edate;?>" aria-label="End date">
	<button type="button" class="linkbutton" onClick="displayDatePicker('edate', this, 'sdate', 'start date'); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
	<button type="submit" name="daterange" value="go"><?= _('Show') ?></button></p>
    </form>
<?php
if ($haslocked) {
    echo '<p>';
    if ($hidelocked) {
        $newgbmode = gbmodeSet($gbmode, 'hidelocked', 0);
        echo '<a href="logingrid.php?cid='.$cid.'&gbmode='.$newgbmode.'">'._('Show locked students').'</a>';
    } else {
        $newgbmode = gbmodeSet($gbmode, 'hidelocked', 1);
        echo '<a href="logingrid.php?cid='.$cid.'&gbmode='.$newgbmode.'">'._('Hide locked students').'</a>';
    }
    echo '</p>';
}
?>

	<div class="report-scroll" role="region" tabindex="0" aria-label="<?= _('Sign-in grid') ?>">
	<table class="gb logingrid" id="myTable">
	<thead>
	<tr>
	<th><?= _('Name') ?></th>
<?php
	foreach ($dates as $date) {
		echo '<th>'.$date.'</th>';
	}
?>
	</tr></thead>
	<tbody>
<?php
	$alt = 0;
	$n = count($dates);
	foreach ($stus as $stu) {
        if ($hidelocked && $stu[2] > 0) { continue;}
		if ($alt==0) {echo '<tr class="even">'; $alt=1;} else {echo '<tr class="odd">'; $alt=0;}
        echo '<td class="left"><a href="viewloginlog.php?cid='.$cid.'&uid='.Sanitize::onlyInt($stu[1]).'">';
        if ($stu[2] > 0) {
            echo '<span class="greystrike pii-full-name">'.Sanitize::encodeStringForDisplay($stu[0]).'</span>';
        } else {
            echo '<span class="pii-full-name">'.Sanitize::encodeStringForDisplay($stu[0]).'</span>';
        }
        echo '</a></td>';
		for ($i=0;$i<$n;$i++) {
            echo '<td>';
			if (isset($logins[$stu[1]][$i])) {
				echo $logins[$stu[1]][$i];
			} else {
				echo ' ';
            }
			echo '</td>';
		}
		echo '<tr/>';
	}
?>
	</tbody>
	</table>
	</div>
	<p><?= _('A sign-in lasts 24 hours, so one can cover two days.') ?> <?= _('Choose a name to see that student’s sign-in log.') ?></p>
<?php
}
require_once "../footer.php";
?>
