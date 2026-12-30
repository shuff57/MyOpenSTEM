<?php
//IMathAS:  Display grade list for one online assessment
//(c) 2007 David Lippman
	require_once "../init.php";

	$isteacher = isset($teacherid);
	$istutor = isset($tutorid);

	//TODO:  make tutor friendly by adding section filter
	if (!$isteacher && !$istutor) {
		require_once "../header.php";
		echo "You need to log in as a teacher to access this page";
		require_once "../footer.php";
		exit;
	}
	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
    $now = time();
    require_once "../assess2/AssessClaim.php";

    $stm = $DBH->prepare("SELECT minscore,timelimit,overtime_grace,deffeedback,startdate,enddate,LPcutoff,allowlate,name,itemorder,ver,deffeedbacktext,tutoredit,ptsposs,scoresingb,submitby,showscores,password FROM imas_assessments WHERE id=:id AND courseid=:cid");
	$stm->execute(array(':id'=>$aid, ':cid'=>$cid));
	$res = $stm->fetch(PDO::FETCH_NUM);
	if ($res === false) {
		echoSimplePage(_('Invalid ID'), _('Error'));
		exit;
	}
	list($minscore,$timelimit,$overtime_grace,$deffeedback,$startdate,$enddate,$LPcutoff,$allowlate,$name,$itemorder,$aver,$deffeedbacktext,$tutoredit,$totalpossible,$scoresingb,$submitby,$showscores,$assesspw) = $res;
    $canShowInProgress = ($aver > 1 && $submitby == 'by_assessment' && $showscores == 'during');
    $showInProgress = false;
    if ($canShowInProgress) {
        if (isset($_GET['scoretype'])) {
            $_SESSION[$cid.'scoretype'.$aid] = ($_GET['scoretype'] == 'inprogress') ? 'inprogress' : 'gb';
        }
        $showInProgress = (($_SESSION[$cid.'scoretype'.$aid] ?? 'gb') == 'inprogress');
    }
    if ($istutor && $tutoredit == 2) {  // tutor, no access to view grades
        echo 'No access';
        exit;
    }

	if ($isteacher || ($istutor && ($tutoredit&1) == 1 )) {
		if (isset($_POST['posted']) && $_POST['posted']=="Excuse Grade") {
			$calledfrom='isolateassess';
			require_once "gb-excuse.php";
		}
		if (isset($_POST['posted']) && $_POST['posted']=="Un-excuse Grade") {
			$calledfrom='isolateassess';
			require_once "gb-excuse.php";
        }
        if (isset($_POST['submitua'])) {
			require_once '../assess2/AssessHelpers.php';
			AssessHelpers::submitAllUnsumitted($cid, $aid);
			header(sprintf('Location: %s/course/isolateassessgrade.php?cid=%s&aid=%s&r=%s',
				$GLOBALS['basesiteurl'], $cid, $aid, Sanitize::randomQueryStringParam()));
			exit;
        }
		if (isset($_POST['posted']) && $_POST['posted']=="manualrelease") {
			$stus = is_array($_POST['stus'] ?? null) ? $_POST['stus'] : [];
			require_once '../assess2/AssessHelpers.php';
			AssessHelpers::manuallyReleaseAll($cid, $aid, $stus, true);
			header(sprintf('Location: %s/course/isolateassessgrade.php?cid=%s&aid=%s&r=%s',
				$GLOBALS['basesiteurl'], $cid, $aid, Sanitize::randomQueryStringParam()));
			exit;
		} else if (isset($_POST['posted']) && $_POST['posted']=="manualunrelease") {
			$stus = is_array($_POST['stus'] ?? null) ? $_POST['stus'] : [];
			require_once '../assess2/AssessHelpers.php';
			AssessHelpers::manuallyReleaseAll($cid, $aid, $stus, false);
			header(sprintf('Location: %s/course/isolateassessgrade.php?cid=%s&aid=%s&r=%s',
				$GLOBALS['basesiteurl'], $cid, $aid, Sanitize::randomQueryStringParam()));
			exit;
		}
    }
    if ($isteacher || ($istutor && $tutoredit == 3)) {
        if ((isset($_POST['posted']) && $_POST['posted']=="Make Exception") || isset($_GET['massexception'])) {
            $calledfrom='isolateassess';
            $_POST['checked'] = is_array($_POST['stus'] ?? null) ? $_POST['stus'] : [];
            $_POST['assesschk'] = array($aid);
			require_once "massexception.php";
        }
        if (isset($_GET['masssend'])) {
            $calledfrom='isolateassess';
            require_once 'masssend.php';
        }
	}

	require_once "../includes/gbmode.php";
	$gbmode = loadGbMode($cid, true, false);
	$hidesection = (gbmodeGet($gbmode, 'hidesection')==1);
	$hidecode = (gbmodeGet($gbmode, 'hidecode')==1);
	$hidelocked = gbmodeGet($gbmode, 'hidelocked'); //0: show locked, 1: hide locked
	$includeduedate = true; //(((floor($gbmode/100)%10)&4)==4); //0: hide due date, 4: show due date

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

	$placeinhead = '<script type="text/javascript">
		function showfb(id,type) {
			GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+id, 500, 500);
			return false;
		}
		function showfb2(aid,uid,type) {
			GB_show(_("Feedback"), "showfeedback.php?cid="+cid+"&type="+type+"&id="+aid+"&uid="+uid, 500, 500);
			return false;
		}
        $(function() {
            $("a[href*=gbviewassess]").each(function() {
                var uid = $(this).closest("tr").find("input").val();
                $(this).attr("data-gtg", uid);
                $(this).closest("tr").find(".pii-full-name").attr("data-gtu", uid);
            });
        });
		function postWithSelform(val) {
			$("#sform").append($("<input>", {name:"posted", value:val, type:"hidden"})).submit();
		}
		</script>';
	require_once "../header.php";
    echo "<div class=breadcrumb>$breadcrumbbase ";
    if (empty($_COOKIE['fromltimenu'])) {
        echo " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
    }
    echo Sanitize::encodeStringForDisplay($name).'</div>';

	/*$query = "SELECT COUNT(imas_users.id) FROM imas_users,imas_students WHERE imas_users.id=imas_students.userid ";
	$query .= "AND imas_students.courseid=:courseid AND imas_students.section IS NOT NULL";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':courseid'=>$cid));
	if ($stm->fetchColumn(0)>0) {
		$hassection = true;
	} else {
		$hassection = false;
	}
	*/
	$stm = $DBH->prepare("SELECT COUNT(DISTINCT section), COUNT(DISTINCT code) FROM imas_students WHERE courseid=:courseid");
	$stm->execute(array(':courseid'=>$cid));
	$seccodecnt = $stm->fetch(PDO::FETCH_NUM);
	$hassection = ($seccodecnt[0]>0);
	$hascodes = ($seccodecnt[1]>0);

	if ($hassection) {
		$stm = $DBH->prepare("SELECT usersort FROM imas_gbscheme WHERE courseid=:courseid");
		$stm->execute(array(':courseid'=>$cid));
		if ($stm->fetchColumn(0)==0) {
			$sortorder = "sec";
		} else {
			$sortorder = "name";
		}
        if (empty($tutorsection)) {
            $stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid AND section IS NOT NULL AND section<>'' ORDER BY section");
			$stm->execute(array(':courseid'=>$cid));
            $sectionnames = $stm->fetchAll(PDO::FETCH_COLUMN,0);
        }
	} else {
		$sortorder = "name";
	}

	$deffeedback = explode('-',$deffeedback);
	$assessmenttype = $deffeedback[0];

	$aitems = explode(',',$itemorder);
	foreach ($aitems as $k=>$v) {
		if (strpos($v,'~')!==FALSE) {
			$sub = explode('~',$v);
			if (strpos($sub[0],'|')===false) { //backwards compat
				$aitems[$k] = $sub[0];
				$aitemcnt[$k] = 1;

			} else {
				$grpparts = explode('|',$sub[0]);
				$aitems[$k] = $sub[1];
				$aitemcnt[$k] = $grpparts[0];
			}
		} else {
			$aitemcnt[$k] = 1;
		}
	}
	
	$itemAnalysisPage = $aver > 1 ? 'gb-itemanalysis2.php' : 'gb-itemanalysis.php';
	require_once '../includes/stemassignment.php';
	$stemByQuestion = stemResultsSwitch($cid, $aid, $itemAnalysisPage);
	if ($isteacher) {
		$stm = $DBH->prepare("SELECT name,avail,startdate,enddate,date_by_lti,ver,submitby,password,ptsposs,itemorder,
			EXISTS(SELECT 1 FROM imas_assessment_records AS r JOIN imas_students AS s ON s.userid=r.userid AND s.courseid=a.courseid WHERE r.assessmentid=a.id)
			OR EXISTS(SELECT 1 FROM imas_assessment_sessions AS o JOIN imas_students AS s ON s.userid=o.userid AND s.courseid=a.courseid WHERE o.assessmentid=a.id) AS taken
			FROM imas_assessments AS a WHERE id=?");
		$stm->execute([$aid]);
		$stemRow = $stm->fetch(PDO::FETCH_ASSOC);
		echo stemAssignmentHead($cid, $aid, $stemRow, 'results', ['taken' => $stemRow['taken'], 'empty' => $stemRow['itemorder'] === '']);
	} else {
		echo '<div id="headerisolateassessgrade" class="pagetitle"><h1>', Sanitize::encodeStringForDisplay($name), '</h1></div>';
	}
	if ($aver <= 1) { // the old player has no line of its own to put it on
		echo '<div class="stem-who-sum">', $stemByQuestion, '</div>';
	}

	ob_start(); // shown under the scores: who has finished comes first
	require_once '../includes/stemprogress.php';
	// suggests scores for written answers, so only where there can be some
	if ($aver > 1 && isset($teacherid) && !isset($_SESSION['stuview']) && in_array($aid, stemHandGradedAids($cid))) {
	    echo '<div class="cpmid stem-tool-group" role="group" aria-label="'._('Assessment grade tools').'">';
	    echo '<a class="abutton stem-grade-review-link" href="stemstudio.php?cid='.$cid.'&amp;aid='.$aid.'&amp;tab=ai#studio-grade-review">'
	        ._('AI grade review').'</a>';
	    echo '<p>'._('AI grade review suggests scores for written answers. You choose which to apply.').'</p>';
	    echo '</div>';
	}
	$stemGradeTools = ob_get_clean();

	// the head already says this to a teacher; a tutor has no head
	$stemFacts = $isteacher ? [] : [$totalpossible . ' ' . ($totalpossible == 1 ? _('point') : _('points'))];
	if (!$isteacher && $enddate > 0 && $enddate < 2000000000) {
		$stemFacts[] = sprintf($enddate > $now ? _('Due %s') : _('Was due %s'), stemDate($enddate));
	}
	// one line: who has finished, then these. The old player has no list of names to say it over
	$stemPicks = $canShowInProgress || ($hassection && empty($tutorsection));
	if ($stemPicks || $aver <= 1) {
		echo '<p>', $aver > 1 || !$stemFacts ? '' : stemBits($stemFacts) . ' ';
	}
	// the pass mark in percent, which a rounded percent must not seem to reach
	$stemMarks = [];
	if ($minscore > 10000) {
		$stemMarks[] = $minscore - 10000;
	} else if ($minscore > 0 && $totalpossible > 0) {
		$stemMarks[] = 100 * $minscore / $totalpossible;
	}
    if ($hassection && empty($tutorsection)) {
        echo '<label for="secfiltersel">'._('Section').'</label> ';
        echo '<select id="secfiltersel" onchange="chgsecfilter(this)">';
        echo '<option value="-1"' . ($secfilter == -1 ? ' selected' : '') . '>';
        echo _('All') . '</option>';
        foreach ($sectionnames as $secname) {
            echo  '<option value="' . Sanitize::encodeStringForDisplay($secname) . '"';
            if ($secname==$secfilter) {
                echo  ' selected';
            }
            echo  '>' . Sanitize::encodeStringForDisplay($secname) . '</option>';
        }
        echo '</select> ';
    }
    if ($canShowInProgress) {
        echo '<label for="scoretypesel">' . _('Score to show') . ':</label> ';
        echo '<select id="scoretypesel" onchange="chgscoretype()">';
        echo '<option value="gb"' . ($showInProgress ? '' : ' selected') . '>' . _('Gradebook score') . '</option>';
        echo '<option value="inprogress"' . ($showInProgress ? ' selected' : '') . '>' . _('In-progress score') . '</option>';
        echo '</select>';
    }
    if ($canShowInProgress || ($hassection && empty($tutorsection))) {
        echo '<script type="text/javascript">
        function chgsecfilter(el) {
            chgscoretype();
        }
        function chgscoretype() {
            var toopen = "isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'";
            var secsel = document.getElementById("secfiltersel");
            if (secsel) {
                toopen += "&secfilter=" + encodeURIComponent(secsel.value);
            }
            var typesel = document.getElementById("scoretypesel");
            if (typesel) {
                toopen += "&scoretype=" + encodeURIComponent(typesel.value);
            }
            window.location = toopen;
        }
        </script>';
    }
	if ($stemPicks || $aver <= 1) {
		echo '</p>';
	}

	

//	$query = "SELECT iu.LastName,iu.FirstName,istu.section,istu.timelimitmult,";
//	$query .= "ias.id,ias.userid,ias.bestscores,ias.starttime,ias.endtime,ias.feedback FROM imas_assessment_sessions AS ias,imas_users AS iu,imas_students AS istu ";
//	$query .= "WHERE iu.id = istu.userid AND istu.courseid='$cid' AND iu.id=ias.userid AND ias.assessmentid='$aid'";

	//get exceptions
	$stm = $DBH->prepare("SELECT userid,startdate,enddate,islatepass,is_lti FROM imas_exceptions WHERE assessmentid=:assessmentid AND itemtype='A'");
	$stm->execute(array(':assessmentid'=>$aid));
	$exceptions = array();
	while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
		$exceptions[$row['userid']] = $row;
	}
	if (count($exceptions)>0) {
		require_once "../includes/exceptionfuncs.php";
		$exceptionfuncs = new ExceptionFuncs($userid, $cid, !$isteacher && !$istutor);
	}
	//get excusals
	$stm = $DBH->prepare("SELECT userid FROM imas_excused WHERE type='A' AND typeid=:assessmentid");
	$stm->execute(array(':assessmentid'=>$aid));
	$excused = array();
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$excused[$row[0]] = 1;
	}
	if ($aver>1) {
		$query = "SELECT iu.LastName,iu.FirstName,istu.section,istu.code,istu.timelimitmult,";
		$query .= "IF((iar.status&1)=1,iar.scoreddata,'') AS scoreddata,";
		$query .= "istu.userid,iar.score,iar.starttime,iar.lastchange,iar.timeontask,iar.status,iar.status2,iar.timelimitexp,istu.locked FROM imas_users AS iu JOIN imas_students AS istu ON iu.id = istu.userid AND istu.courseid=:courseid ";
		$query .= "LEFT JOIN imas_assessment_records AS iar ON iu.id=iar.userid AND iar.assessmentid=:assessmentid WHERE istu.courseid=:courseid2 ";
	} else {
		$query = "SELECT iu.LastName,iu.FirstName,istu.section,istu.code,istu.timelimitmult,";
		$query .= "ias.id,istu.userid,ias.bestscores,ias.starttime,ias.endtime,ias.timeontask,ias.feedback,istu.locked FROM imas_users AS iu JOIN imas_students AS istu ON iu.id = istu.userid AND istu.courseid=:courseid ";
		$query .= "LEFT JOIN imas_assessment_sessions AS ias ON iu.id=ias.userid AND ias.assessmentid=:assessmentid WHERE istu.courseid=:courseid2 ";
	}
	if ($secfilter != -1) {
		$query .= " AND istu.section=:section ";
	}
	if ($hidelocked) {
		$query .= ' AND istu.locked=0 ';
	}
	if ($hassection && $sortorder=="sec") {
		 $query .= " ORDER BY istu.section,iu.LastName,iu.FirstName";
	} else {
		 $query .= " ORDER BY iu.LastName,iu.FirstName";
	}
	$stm = $DBH->prepare($query);
	if ($secfilter != -1) {
		$stm->execute(array(':courseid'=>$cid, ':assessmentid'=>$aid, ':courseid2'=>$cid, ':section'=>$secfilter));
	} else {
		$stm->execute(array(':courseid'=>$cid, ':assessmentid'=>$aid, ':courseid2'=>$cid));
	}
	$lines = array();
	$hasUA = 0;
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		$line['useexception'] = false;
		if (isset($exceptions[$line['userid']])) {
			$line['useexception'] = $exceptionfuncs->getCanUseAssessException($exceptions[$line['userid']], array('startdate'=>$startdate, 'enddate'=>$enddate, 'allowlate'=>$allowlate, 'LPcutoff'=>$LPcutoff), true);
			if ($line['useexception']) {
				$line['thisenddate'] = $exceptions[$line['userid']]['enddate'];
			} else {
                $line['thisenddate'] = $enddate;
            }
		} else {
			$line['thisenddate'] = $enddate;
		}
		$lines[] = $line;
		if ($aver > 1 && ($line['status']&1)>0) {
			// identify as unsubmitted if past due, or time limit is expired
			$data = json_decode(Sanitize::gzexpand($line['scoreddata']), true);
            if (abs($timelimit) > 0) {
			    $time_exp = $data['assess_versions'][count($data['assess_versions'])-1]['timelimit_end'] ?? $now;
            }
			if ($now > $line['thisenddate'] ||
				(abs($timelimit) > 0 && $now > $time_exp + $overtime_grace * $line['timelimitmult'])
			) {
				$hasUA++;
			}
		}
	}

	$multiIP = [];
	if (abs($timelimit) > 0 || $assesspw != '') {
		$multiIP = AssessClaim::getMultiIPUsers($cid, $aid);
	}

	//names by how far they've got, above the score table
	$stemNeedsGrading = $stemStarted = $stemNoDate = [];
	require_once '../includes/stemprogress.php';
	// For current assignments stemGroups already limits the roster to the right sections.
	$legacyCanMiss = $aver <= 1 && !isset(stemSectionLimits($cid)[$aid]);
	if ($aver > 1) {
		$stemWork = stemProgressWork($cid, $now, $aid)[$aid] ?? null;
		$stemMissing = [];
		$roster = $names = [];
		foreach ($lines as $line) {
			if ($line['locked'] > 0) { continue; }
			$roster[$line['userid']] = ['section' => $line['section']];
			$names[$line['userid']] = $line['FirstName'] . ' ' . $line['LastName'];
		}
		$groups = stemGroups($cid, [$aid], $roster)[$aid];
		$stemNeedsGrading = array_flip($groups['grade']);
		$stemStarted = array_flip($groups['started']);
		$detail = [];
		$stemScores = $stemWhen = [];
		foreach ($groups['started'] as $uid) {
			$state = stemRecordStates([$aid], $uid)[$aid] ?? null;
			if ($state !== null && $state['total'] !== null) {
				$detail[$uid] = sprintf(_('%1$d of %2$d answered'), $state['answered'], $state['total']);
			}
		}
		foreach ($lines as $line) {
			$stemWhen[$line['userid']] = (int) $line['lastchange'];
			if (in_array($line['userid'], $groups['none'])
				&& stemProgressLate($stemWork, $now, $exceptions[$line['userid']]['enddate'] ?? 0)) {
				$stemMissing[$line['userid']] = true;
				$stemNoDate[$line['userid']] = $detail[$line['userid']] = _('Missing');
			}
			if (!$line['lastchange'] && in_array($line['userid'], $groups['finished'])) {
				$stemNoDate[$line['userid']] = _('Score entered');
			}
			if (in_array($line['userid'], $groups['finished']) && $totalpossible > 0 && !isset($stemNeedsGrading[$line['userid']])) {
				$stemScores[$line['userid']] = 100 * $line['score'] / $totalpossible;
				$detail[$line['userid']] = stemScore($line['score'], $totalpossible, $stemMarks);
			}
		}
		$stemMay = ['open' => $isteacher, 'link' => $stemByQuestion];
		if ($isteacher) {
			$here = "isolateassessgrade.php?cid=$cid&aid=$aid";
			$stemMay['message'] = stemMessageSetting($cid) < 4;
			$stemMay['messageAll'] = $stemMay['message'] ? $here . '&masssend=Message&nolimit=true' : '';
			$stemMay['time'] = $here . '&massexception=1';
			$stemMay['grade'] = count($groups['grade']) == 0 ? '' : stemGradeButton(array_filter(stemWaitingList($cid), function ($item) use ($aid, $names) {
				return $item['aid'] == $aid && isset($names[$item['uid']]);
			}), $cid, '../', 'abutton primary');
		}
		echo stemGroupList($groups, $names, $detail, $stemWhen, "../assess2/gbviewassess.php?cid=$cid&aid=$aid&from=isolate", $stemScores, $stemFacts, $stemMay);
		//opened already when the teacher has just changed what the table shows, or there's work to submit
		$stemTableOpen = $hasUA > 0 || isset($_GET['secfilter']) || isset($_GET['scoretype']);
		echo '<details class="stem-scores"' . ($stemTableOpen ? ' open' : '') . '><summary>'
			. ($isteacher || ($istutor && ($tutoredit&1) == 1) ? _('Scores and grading options') : _('All scores')) . '</summary>';
	}

	if ($hasUA > 0) {
		// a form of its own, or Enter on a tick box would press this
		echo '<form method="post" action="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'"><p>',_('One or more students have work that is not turned in.');
		echo ' <button type="submit" name="submitua" value="submitua">',_('Turn it in now'),'</button>';
		echo '<br/><span class=small>',_('This only turns in work that is past due or out of time.');
		echo '</span></p></form>';
	}
	echo '<form method="post" id="sform" action="isolateassessgrade.php?cid='.$cid.'&aid='.$aid.'">';

    echo "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=20261230\"></script>\n";
    
    
    if ($isteacher || ($istutor && ($tutoredit&1) == 1)) {
        echo '<div>'._('Check').': <button type="button" class="linkbutton" onclick="return chkAllNone(\'sform\',\'stus[]\',true)">'._('All').'</button> ';
        echo '<button type="button" class="linkbutton" onclick="return chkAllNone(\'sform\',\'stus[]\',false)">'.('None').'</button>. ';
        echo '<span class="dropdown">';
		echo ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenuWithsel" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
		echo _('With selected').'</a>';
		echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenuWithsel">';
		echo ' <li><a href="#" onclick="if (confirm(\'' . Sanitize::encodeStringForJavascript(_('Are you sure you want to excuse these grades?')) . '\')) { postWithSelform(\'Excuse Grade\'); } return false;">', _('Excuse Grade'), "</a></li>";
		echo ' <li><a href="#" onclick="if (confirm(\'' . Sanitize::encodeStringForJavascript(_('Are you sure you want to un-excuse these grades?')) . '\')) { postWithSelform(\'Un-excuse Grade\'); } return false;">', _('Un-excuse Grade'), "</a></li>";
		if ($isteacher || ($istutor && $tutoredit == 3)) {
			echo ' <li><a href="#" onclick="postWithSelform(\'Make Exception\');return false;" title="',_("Give the selected students more time"),'">',_('Give more time'), "</a></li>";
		}
		if ($scoresingb === 'manual') {
			echo ' <li><a href="#" onclick="if (confirm(\'' . Sanitize::encodeStringForJavascript(_('Are you sure you want to release these grades?')) . '\')) { postWithSelform(\'manualrelease\'); } return false;">',_('Release Grades to Students'), "</a></li>";
			echo ' <li><a href="#" onclick="if (confirm(\'' . Sanitize::encodeStringForJavascript(_('Are you sure you want to un-release these grades?')) . '\')) { postWithSelform(\'manualunrelease\'); } return false;">',_('Un-Release Grades to Students'), "</a></li>";
		}
		echo '</ul></span>';
        echo '</div>';
    }

	echo '<div class="report-scroll" role="region" tabindex="0" aria-label="'._('Assessment scores').'">';
	echo "<table id=myTable class=gb><thead><tr><th>" . _('Name') . "</th>";
	if ($hassection && !$hidesection) {
		echo '<th>' . _('Section') . '</th>';
	}
	if ($hascodes && !$hidecode) {
		echo '<th>' . _('Code') . '</th>';
	}
	echo '<th>' . _('Points') . '</th>';
	echo '<th>' . _('Percent') . '</th><th>' . _('Last change') . '</th>';
	if ($includeduedate) {
		echo '<th>' . _('Due') . '</th>';
	}
	echo '<th>' . _('Time on questions') . '</th><th>' . _('Feedback') . '</th></tr></thead><tbody>';

	if (!empty($CFG['assess2-use-vue-dev'])) {
		$assessGbUrl = sprintf("%s/gbviewassess.html?", $CFG['assess2-use-vue-dev-address']);
	} else {
		$assessGbUrl = "../assess2/gbviewassess.php?";
	}

	$lc = 1;
	$n = 0;
	$ntime = 0;
	$tot = 0;
	$tottime = 0;
	foreach ($lines as $line) {
		if ($aver==1) {
			$line['lastchange'] = $line['endtime'];
		}
		if ($lc%2!=0) {
			echo "<tr class=even onMouseOver=\"this.className='highlight'\" onMouseOut=\"this.className='even'\">";
		} else {
			echo "<tr class=odd onMouseOver=\"this.className='highlight'\" onMouseOut=\"this.className='odd'\">";
		}
		$lc++;
		echo '<td data-sort="', Sanitize::encodeStringForDisplay($line['LastName'] . ', ' . $line['FirstName']), '"><label><input type=checkbox name="stus[]" value="'.Sanitize::onlyInt($line['userid']).'"> ';
		if ($line['locked']>0) {
			echo '<span style="text-decoration: line-through;">';
			printf("<span class='pii-full-name'>%s %s</span></span>",
				Sanitize::encodeStringForDisplay($line['FirstName']),
				Sanitize::encodeStringForDisplay($line['LastName']));
		} else {
			printf("<span class='pii-full-name'>%s %s</span>",
				Sanitize::encodeStringForDisplay($line['FirstName']),
				Sanitize::encodeStringForDisplay($line['LastName']));
		}
		echo '</label></td>';
		if ($hassection && !$hidesection) {
			printf("<td>%s</td>", Sanitize::encodeStringForDisplay($line['section']));
		}
		if ($hascodes && !$hidecode) {
			if ($line['code']==null) {$line['code']='';}
			printf("<td>%s</td>", Sanitize::encodeStringForDisplay($line['code']));
		}
		if ($aver>1) {
			$total = $line['score'];
			if ($showInProgress && ($line['status']&1)>0) {
				$ipdata = json_decode(Sanitize::gzexpand($line['scoreddata']), true);
				if (!empty($ipdata['assess_versions'])) {
					$lastver = end($ipdata['assess_versions']);
					if (isset($lastver['score'])) {
						$total = $lastver['score'];
					}
				}
			}
			$timeused = $line['lastchange'] - $line['starttime'];
			$timeontask = round($line['timeontask']/60,1);
            // don't display OT marker anymore for new assess
            //$isOvertime = ($line['status']&4) == 4;
            $IP = 0;
            $UA = 0;
            if (($line['status']&1)>0 && ($line['thisenddate']<$now ||  //unsubmitted by-assess, and due date passed
                ($line['timelimitexp']>0 && $line['timelimitexp']<$now)) // or time limit expired on last att
            ) {
                $UA=1;
            } else if (($line['status']&3)>0 && $line['thisenddate']>$now && // unsubmitted attempt any mode and before due date
                ($line['timelimitexp']==0 || $line['timelimitexp']>$now) // and time limit not expired
            ) {
                $IP=1;
            }
			$manuallyreleased = (($line['status2']&1)==1);
			//$IP = ($line['status']&3)>0;
			//$UA = ($line['status']&1)>0;
		} else if ($line['starttime']!==null) {
			$total = 0;
			$sp = explode(';',$line['bestscores']);
			$scores = explode(",",$sp[0]);
			if (in_array(-1,$scores)) { $IP=1;} else {$IP=0;}
			for ($i=0;$i<count($scores);$i++) {
				$total += getpts($scores[$i]);
			}
			$timeused = $line['endtime']-$line['starttime'];
			$timeontask = round(array_sum(array_map('floatval', explode(',',str_replace('~',',',$line['timeontask']))))/60,1);
			$isOvertime = ($timelimit>0) && ($timeused > $timelimit*$line['timelimitmult']);
			$UA = 0;
			$manuallyreleased = false;
		}

		if ($line['starttime']===null) {
			if (!empty($excused[$line['userid']])) {
				$stemNone = _('Excused');
			} else if ($aver > 1 ? isset($stemMissing[$line['userid']]) : ($legacyCanMiss && $line['thisenddate'] < $now)) {
				$stemNone = '<span class="stem-missing">' . _('Missing') . '</span>';
			} else {
				$stemNone = _('Not started');
			}
			if ($aver > 1) {
				$querymap = array(
					'gbmode' => $gbmode,
					'cid' => $cid,
					'uid' => $line['userid'],
					'from' => 'isolate',
					'aid' => $aid
				);

				echo '<td><a href="' . $assessGbUrl . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($querymap)) . '">', $stemNone, '</a>';
			} else {
				$querymap = array(
					'gbmode' => $gbmode,
					'cid' => $cid,
					'asid' => 'new',
					'uid' => $line['userid'],
					'from' => 'isolate',
					'aid' => $aid
				);

				echo '<td><a href="gb-viewasid.php?' . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($querymap)) . '">', $stemNone, '</a>';
			}
			if ($line['useexception']) {
				echo stemExceptionNote($exceptions[$line['userid']]['islatepass'] + 1);
			}
			echo "</td><td></td><td></td>";
			if ($includeduedate) {
				echo '<td data-sort="'.Sanitize::onlyInt($line['thisenddate']).'">'.stemDate($line['thisenddate']).'</td>';
			}
			echo "<td></td><td></td>";
		} else {
			if ($aver > 1) {
				$querymap = array(
					'gbmode' => $gbmode,
					'cid' => $cid,
					'uid' => $line['userid'],
					'from' => 'isolate',
					'aid' => $aid
				);

				echo '<td><a href="' . $assessGbUrl . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($querymap)) . '">';
			} else {
				$querymap = array(
					'gbmode' => $gbmode,
					'cid' => $cid,
					'asid' => $line['id'],
					'uid' => $line['userid'],
					'from' => 'isolate',
					'aid' => $aid
				);

				echo '<td><a href="gb-viewasid.php?' . Sanitize::encodeStringForDisplay(Sanitize::generateQueryStringFromMap($querymap)) . '">';
			}
			if (isset($stemNeedsGrading[$line['userid']])) {
				//a zero here would read as a grade the student earned
				echo $total > 0 ? Sanitize::onlyFloat($total) . stemNote(_('some to grade')) : _('To grade');
			} else {
				echo Sanitize::onlyFloat($total);
			}
			//if ($total<$minscore) {
			if (($minscore<10000 && $total<$minscore) || ($minscore>10000 && $total<($minscore-10000)/100*$totalpossible)) {
				echo stemScoreNote(1);
			} else 	if ($IP==1) {
				echo stemNote($aver > 1 && ($line['status']&64) ? _('new try not finished') : _('not finished'));
			} else 	if ($UA==1) {
				echo stemScoreNote(5);
			} else	if (!empty($isOvertime)) {
				echo stemNote(_('over the time limit'));
			} else if ($assessmenttype=="Practice") {
				echo stemScoreNote(4);
			} else if (!isset($stemNeedsGrading[$line['userid']]) || $total > 0) { //unscored work isn't a zero
				if (isset($stemStarted[$line['userid']])) {
					echo stemNote(_('not finished'));
				}
				$tot += $total;
				$n++;
			}
			if ($scoresingb == 'manual' && !$manuallyreleased) {
				echo stemScoreNote(7);
			}
			echo '</a>';
			if ($line['useexception']) {
				echo stemExceptionNote($exceptions[$line['userid']]['islatepass'] + 1);
			}
			if (!empty($excused[$line['userid']])) {
				echo stemNote(_('excused'));
			}
			if (isset($multiIP[$line['userid']])) {
				echo stemNote(_('more than one network'));
			}
			echo '</td>';
			if (isset($stemNeedsGrading[$line['userid']]) && $total == 0) {
				echo '<td></td>';
			} else if ($totalpossible>0) {
				echo '<td data-sort="'.(100*$total/$totalpossible).'">'.stemPercent($total, $totalpossible, $stemMarks).'</td>';
			} else {
				echo '<td>&nbsp;</td>';
			}
			if ($line['lastchange']==0) {
				// A record can exist even when nothing was submitted online. Match the progress list above.
				if (isset($stemNoDate[$line['userid']])) {
					echo '<td>', $stemNoDate[$line['userid']], '</td>';
				} else if ($line['starttime']==0) {
					echo '<td>', _('Never started'), '</td>';
				} else {
					echo '<td>', _('Never turned in'), '</td>';
				}
			} else {
				echo '<td data-sort="'.Sanitize::onlyInt($line['lastchange']).'">'.stemDate($line['lastchange']).'</td>';
			}
			if ($includeduedate) {
				echo '<td data-sort="'.Sanitize::onlyInt($line['thisenddate']).'">'.stemDate($line['thisenddate']).'</td>';
			}
			if ($line['lastchange']==0 || $line['starttime']==0) {
				echo '<td>&nbsp;</td>';
			} else {
				//one number: the time the questions were on screen, or start to finish when that wasn't recorded
				$minutes = $timeontask>0 ? $timeontask : $timeused/60;
				echo '<td>' . ($minutes < 1 ? _('under 1 min') : round($minutes) . ' min') . '</td>';
				$tottime += $minutes;
				$ntime++;
			}
			if ($aver > 1 ) {
				$hasfeedback = (($line['status']&8) == 8 || $deffeedbacktext !== '');
			} else {
				$feedback = json_decode($line['feedback']);
				if ($feedback===null) {
					$hasfeedback = ($line['feedback'] != '');
				} else {
					$hasfeedback = false;
					foreach ($feedback as $k=>$v) {
						if ($v != '' && $v != '<p></p>') {
							$hasfeedback = true;
							break;
						}
					}
				}
			}
			//TODO: FINISH CHANGES
			if ($hasfeedback) {
				if ($aver > 1 ) {
					echo '<td><button type="button" class="linkbutton small feedbacksh pointer" ';
					echo 'onclick="return showfb2('.$aid.','.Sanitize::onlyInt($line['userid']).',\'A2\')">';
					echo stemFeedbackSign(''), _('Read feedback'), '</button></td>';
				} else {
					echo '<td><button type="button" class="linkbutton small feedbacksh pointer" ';
					echo 'onclick="return showfb('.Sanitize::onlyInt($line['id']).',\'A\')">';
					echo stemFeedbackSign(''), _('Read feedback'), '</button></td>';
				}
			} else {
				echo '<td></td>';
			}
		}
		echo "</tr>";
	}
	echo '<tr><td>Average</td>';
	if ($hassection && !$hidesection) {
		echo '<td></td>';
	}
	if ($aver > 1 ) {
		echo "<td><a href=\"gb-itemanalysis2.php?cid=$cid&aid=$aid&from=isolate\">";
	} else {
		echo "<td><a href=\"gb-itemanalysis.php?cid=$cid&aid=$aid&from=isolate\">";
	}
	if ($n>0) {
		echo round($tot/$n,1);
	} else {
		echo _('No scores yet');
	}
	if ($totalpossible > 0 && $n>0) {
		$pct = stemPercent($tot/$n, $totalpossible, $stemMarks);
	} else {
		$pct = '';
	}
	if ($ntime>0) {
		$minutes = $tottime/$ntime;
		$timeavg = $minutes < 1 ? _('under 1 min') : round($minutes) . ' min';
	} else {
		$timeavg = '';
	}
	echo "</a></td><td>$pct</td><td></td>";
    if ($includeduedate) {
        echo '<td></td>';
    }
    echo "<td>$timeavg</td><td></td></tr>";
	echo "</tbody></table></div>";
	
	if ($includeduedate) {
        $duedatesort = ",'D'";
    } else {
        $duedatesort = '';
    }
	if ($hassection && !$hidesection && $hascodes && !$hidecode) {
		echo "<script> initSortTable('myTable',Array('S','S','S','N','P','D'$duedatesort,'N','S'),true,false);</script>";
	} else if ($hassection && !$hidesection) {
		echo "<script> initSortTable('myTable',Array('S','S','N','P','D'$duedatesort,'N','S'),true,false);</script>";
	} else {
		echo "<script> initSortTable('myTable',Array('S','N','P','D'$duedatesort,'N','S'),true,false);</script>";
	}
	if (count($multiIP) > 0) {
		echo '<p>', _('“More than one network” means the student opened this assignment from more than one internet address, which could be a sign of the assignment being shared. It can also happen innocently, such as when switching between wifi and mobile data.'), "</p>\n";
	}
	echo '</form>';
	if ($aver > 1) {
		echo '</details>';
	}
	echo $stemGradeTools;
	require_once "../footer.php";


	function getpts($sc) {
		if (strpos($sc,'~')===false) {
			if ($sc>0) {
				return $sc;
			} else {
				return 0;
			}
		} else {
			$sc = explode('~',$sc);
			$tot = 0;
			foreach ($sc as $s) {
				if ($s>0) {
					$tot+=$s;
				}
			}
			return round($tot,1);
		}
	}
?>
