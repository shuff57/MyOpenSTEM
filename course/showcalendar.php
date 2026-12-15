<?php
//IMathAS:  Display the calendar by itself
//(c) 2008 David Lippman
	require_once "../init.php";
	if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) {
	   require_once "../header.php";
	   echo "You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll\n";
	   require_once "../footer.php";
	   exit;
	}

	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	if (isset($_GET['editing']) && isset($teacherid)) {
		$editingon = $_GET['editing']=='on';
		$_SESSION[$cid.'caledit'] = $editingon;
	} else if (isset($_SESSION[$cid.'caledit']) && isset($teacherid)) {
		$editingon = $_SESSION[$cid.'caledit'];
	} else {
		$editingon = false;
	}
	
	if (isset($teacherid)) {
		$stm = $DBH->prepare("SELECT iu.id,iu.LastName,iu.FirstName,istu.section,istu.latepass FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id WHERE istu.courseid=:id ORDER BY iu.LastName,iu.FirstName");
		$stm->execute(array(':id'=>$cid));
		$stunames = [];
		$stulatepasses = [];
		while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			$stunames[$row['id']] = $row['LastName'].', '.$row['FirstName'].($row['section'] != '' ? ' ('.$row['section'].')':'');
			$stulatepasses[$row['id']] = $row['latepass'];
		}
	}

	$viewcalasstu = false;
	if (!$editingon && isset($teacherid)) {
		if (isset($_GET['viewcalas'])) {
			if ($_GET['viewcalas'] == 0) {
				unset($_SESSION[$cid.'viewcalas']);
			} else {
				$userid = Sanitize::onlyInt($_GET['viewcalas']);
				if (!isset($stunames[$userid])) {
					echoSimplePage(_('Error - invalid user'), _('Error'));
					exit;
				}
				$viewcalasstu = true;
				$_SESSION[$cid.'viewcalas'] = $userid;
			}
		} else if (isset($_SESSION[$cid.'viewcalas'])) {
			$previewStudentId = $_SESSION[$cid.'viewcalas'];
			if (isset($stunames[$previewStudentId])) {
				$userid = $previewStudentId;
				$viewcalasstu = true;
			} else {
				unset($_SESSION[$cid.'viewcalas']);
			}
		}
		if ($viewcalasstu) {
			$studentid = $userid;
			unset($teacherid);
		}
	}

	require_once "../includes/exceptionfuncs.php";

	if ($viewcalasstu) {
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, true, $stulatepasses[$userid], $latepasshrs);
	} else if (isset($studentid) && !isset($_SESSION['stuview'])) {
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, true, $studentinfo['latepasses'], $latepasshrs);
	} else {
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, false);
	}

	require_once "../includes/calendardisp.php";

	if (isset($_GET['ajax'])) {
		$stm = $DBH->prepare("SELECT name,itemorder,allowunenroll,msgset,toolset FROM imas_courses WHERE id=:id");
		$stm->execute(array(':id'=>$cid));
		$line = $stm->fetch(PDO::FETCH_ASSOC);
		$msgset = $line['msgset']%5;

		showcalendar("showcalendar");
		exit;
	}
	$placeinhead = "<script type=\"text/javascript\" src=\"$staticroot/javascript/course.js?v=121515a\"></script>";
	if ($editingon) {
		$loadiconfont = true;
	}

    $pagetitle = _('Calendar');
	require_once "../header.php";
	if ($editingon) {
	?>
	<style type="text/css">
	span.calitem {
		display: inline-block;
		padding: 2px 5px;
		cursor: move;
	}
	span.calitemhighlight {
		background-color: #6cf;
	}
	span.calitem span {
		display: table-cell;
		vertical-align:middle;
	}
	span.calitemtitle {
		font-size: 80%;
	}
	span.calitem[id^=AS],span.calitem[id^=IS],span.calitem[id^=LS],span.calitem[id^=DS],span.calitem[id^=FS],span.calitem[id^=BS] {
		border-radius: 10px 0 0 10px;
	}
	span.calitem[id^=AE],span.calitem[id^=IE],span.calitem[id^=LE],span.calitem[id^=DE],span.calitem[id^=FE],span.calitem[id^=BE] {
		border-radius: 0 10px 10px 0;
	}
	.drag-over {
		background-color: #eee;
	}
	</style>
	<?php
	echo '<script src="'.$staticroot.'/javascript/calendardragndrop.js"></script>';
	} //end $editingon block
	echo '<script>function changeviewcalas(el) {
		window.location.href = "showcalendar.php?cid='.$cid.'&viewcalas="+el.value;
		}</script>';
	echo "<div class=breadcrumb>$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	echo ' &gt; '._('Calendar').'</div>';
	echo '<div id="headercalendar" class="pagetitle"><h1>'._('Calendar').'</h1></div>';

	if (isset($teacherid) || $viewcalasstu) {
		echo '<div class="cpmid flexgroup">';
	}
	if (isset($teacherid)) {
		echo '<a class="abutton" id="mcelink" href="managecalitems.php?from=cal&amp;cid='.$cid.'">'._('Manage calendar events').'</a>';
		if ($editingon) {
			echo '<a class="abutton" href="showcalendar.php?cid='.$cid.'&amp;editing=off">'._('Done editing dates').'</a> ';
		} else {
			echo '<a class="abutton" href="showcalendar.php?cid='.$cid.'&amp;editing=on">'._('Edit dates on calendar').'</a> ';
		}
	}
	if ($viewcalasstu) {
		echo '<p>'.Sanitize::encodeStringForDisplay(sprintf(_('Viewing calendar for %s'), $stunames[$userid])).'</p>';
		echo '<a class="abutton" href="showcalendar.php?cid='.$cid.'&amp;viewcalas=0">'._('Return to instructor calendar').'</a>';
	 }
	 if ((isset($teacherid) || $viewcalasstu)) {
		if (!$editingon && $stunames) {
			echo '<label>'._('Preview calendar as').' <select onchange="changeviewcalas(this)">';
			echo '<option value=0'.(!$viewcalasstu ? ' selected':'').'>'._('Instructor').'</option>';
			foreach ($stunames as $id=>$name) {
				echo '<option value='.$id.($userid == $id ? ' selected':'').'>'.Sanitize::encodeStringForDisplay($name).'</option>';
			}
			echo '</select>';
		}
		echo "</div>";
	 }
	 if ($editingon) {
		 echo '<p>'.sprintf(_('Drag an event to change its date. Use %s to edit dates with the keyboard or change times.'),
			'<a href="masschgdates.php?cid='.$cid.'">'._('Mass Change Dates').'</a>').'</p>';
		 echo '<p>'._('Item Legend:').' <span class="icon-startdate"></span>'. _('Available After date');
		 echo ', <span class="icon-enddate"></span> '. _('Available Until (Due) date');
		 echo ', <span class="icon-eye2"></span>'. _('Assessment Review date');
		 echo ', <span class="icon-forumpost"></span>'. _('Forum post-by date');
		 echo ', <span class="icon-forumreply"></span>'. _('Forum reply-by date');
		 echo '</p>';
	 }
	 if (!isset($teacherid) && !isset($tutorid) && !$inInstrStuView && isset($studentinfo)) {
	   //$query = "SELECT latepass FROM imas_students WHERE userid='$userid' AND courseid='$cid'";
	   //$result = mysql_query($query) or die("Query failed : $query " . mysql_error());
	   //$latepasses = mysql_result($result,0,0);
	   $latepasses = $studentinfo['latepasses'];
	} else {
		$latepasses = 0;
	}

	 $stm = $DBH->prepare("SELECT name,itemorder,allowunenroll,msgset,toolset FROM imas_courses WHERE id=:id");
	 $stm->execute(array(':id'=>$cid));
	 $line = $stm->fetch(PDO::FETCH_ASSOC);
	 $msgset = $line['msgset']%5;

	 showcalendar("showcalendar");

	 if ($viewcalasstu) {
		echo '<p></p><p>'._('Note: The due dates shown here are the due dates <em>for the student you are viewing as</em>, reflecting any LatePasses or exceptions that have been applied.').'</p>';		
	 } else if (isset($studentid)) {
		echo '<p></p><p>'._('Note: The due dates shown here are <em>your</em> due dates, reflecting any LatePasses or exceptions that have been applied.').'</p>';
	 }

	 require_once "../footer.php";



	 function makecolor2($stime,$etime,$now) {
	   if (!$GLOBALS['colorshift']) {
		   return "#ff0";
	   }
	   if ($etime==2000000000 && $now >= $stime) {
		   return '#0f0';
	   } else if ($stime==0) {
		   return makecolor($etime,$now);
	   }
	   if ($etime==$stime) {
		   return '#ccc';
	   }
	   $r = ($etime-$now)/($etime-$stime);  //0 = etime, 1=stime; 0:#f00, 1:#0f0, .5:#ff0
	   if ($etime<$now || $stime>$now) {
		   $color = '#ccc';
	   } else if ($r<.5) {
		   $color = '#f'.dechex(floor(32*$r)).'0';
	   } else if ($r<1) {
		   $color = '#'.dechex(floor(32*(1-$r))).'f0';
	   } else {
		   $color = '#0f0';
	   }
	    return $color;
	 }

	 function makecolor($etime,$now) {
	   if (!$GLOBALS['colorshift']) {
		   return "#ff0";
	   }
	   //$now = time();
	   if ($etime<$now) {
		   $color = "#ccc";
	   } else if ($etime-$now < 605800) {  //due within a week
		   $color = "#f".dechex(floor(16*($etime-$now)/605801))."0";
	   } else if ($etime-$now < 1211600) { //due within two weeks
		   $color = "#". dechex(floor(16*(1-($etime-$now-605800)/605801))) . "f0";
	   } else {
		   $color = "#0f0";
	   }
	   return $color;
   }
	 function formatdate($date) {
	return tzdate("D n/j/y, g:i a",$date);
		//return tzdate("M j, Y, g:i a",$date);
	   }
	function getpts($scs) {
		$tot = 0;
		foreach(explode(',',$scs) as $sc) {
			if (strpos($sc,'~')===false) {
				if ($sc>0) {
					$tot += $sc;
				}
			} else {
				$sc = explode('~',$sc);
				foreach ($sc as $s) {
					if ($s>0) {
						$tot+=$s;
					}
				}
			}
		}
		return $tot;
	   }

?>
