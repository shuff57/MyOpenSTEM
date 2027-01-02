<?php
//IMathAS:  Add/modify blocks of items on course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/stemconfirm.php";
require_once "../includes/htmlutil.php";
require_once "../includes/TeacherAuditLog.php";
require_once "../includes/viddatautil.php";

/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = _("Questions");

$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=" . Sanitize::courseId($_GET['cid'] ?? 0) . "\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a> ";
if (isset($_GET['clearattempts']) || isset($_GET['clearqattempts']) || isset($_GET['withdraw'])) {
	$curBreadcrumb .= "&gt; <a href=\"addquestions2.php?cid=" . Sanitize::courseId($_GET['cid'] ?? 0) . "&aid=" . Sanitize::onlyInt($_GET['aid'] ?? 0) . "\">"._("Questions")."</a> &gt; Confirm\n";
	//$pagetitle = "Modify Inline Text";
} else {
	$curBreadcrumb .= "&gt; "._("Questions")."\n";
	//$pagetitle = "Add Inline Text";
}

if (!(isset($teacherid))) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = _("You need to log in as a teacher to access this page");
} elseif (!(isset($_GET['cid'])) || !(isset($_GET['aid']))) {
	$overwriteBody=1;
	$body = _("You need to access this page from the course page menu");
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING

	$cid = Sanitize::courseId($_GET['cid']);
	$aid = Sanitize::onlyInt($_GET['aid']);
	$stm = $DBH->prepare("SELECT courseid,ver,submitby,password,ptsposs,defpoints,name,intro,showhints,showwork,itemorder,displaymethod,defregens,defattempts,drilljson,avail,startdate,enddate,date_by_lti FROM imas_assessments WHERE id=?");
	$stm->execute(array($aid));
	$row = $stm->fetch(PDO::FETCH_ASSOC);
	if ($row === false || $row['courseid'] != $cid) {
		echo _("Invalid ID");
		exit;
	} else if ($row['ver'] > 1) {
		$addassess = 'addassessment2.php';
	} else {
		$addassess = 'addassessment.php';
	}
    $aver = $row['ver'];
    $submitby = $row['submitby'];
    $modquestion = ($aver > 1) ? 'modquestion2' : 'modquestion';
    $defpoints = $row['defpoints'];
    $assessmentname = $row['name'];
    $curBreadcrumb = str_replace('&gt; ' . _('Questions') . "\n", '&gt; ' . Sanitize::encodeStringForDisplay($assessmentname) . "\n", $curBreadcrumb);
    $hiddenFromStudents = (int) $row['avail'] === 0;
    $stemAssignment = $row;
    $stemDue = (int) $row['enddate'];
    $stemStart = (int) $row['startdate'];
    $stemLtiDates = $row['date_by_lti'] > 0;
    if (empty($_SESSION['stemaddtoken'])) {
        $_SESSION['stemaddtoken'] = bin2hex(random_bytes(16));
    }
    $displaymethod = $row['displaymethod'];
    $itemorder = $row['itemorder'];
	$rawintro = $row['intro'];
    $row['showwork'] = ($row['showwork'] & 3);
	$showtimewarning = ($row['defattempts'] > 1 || ($submitby=='by_question' && $row['defregens'] > 1));

	$drillDispNames = array();
	if ($displaymethod == 'drill' && !empty($row['drilljson'])) {
		$drilljson = json_decode($row['drilljson'], true);
		if (!empty($drilljson['dispnames']) && is_array($drilljson['dispnames'])) {
			foreach ($drilljson['dispnames'] as $qkey => $dispname) {
				// keys are "qn<id>", matching the pts/extracredit convention, so
				// json_encode/JS never mistake this map for a numerically-indexed array
				$drillDispNames[$qkey] = Sanitize::encodeStringForDisplay($dispname);
			}
		}
	}

	if (isset($_GET['grp'])) { $_SESSION['groupopt'.$aid] = Sanitize::onlyInt($_GET['grp']);}
	if (isset($_GET['selfrom'])) {
		$_SESSION['selfrom'.$aid] = Sanitize::stripHtmlTags($_GET['selfrom']);
	} else {
		if (!isset($_SESSION['selfrom'.$aid])) {
			$_SESSION['selfrom'.$aid] = 'lib';
		}
	}

	if (isset($teacherid) && isset($_GET['addset'])) {
		if (!isset($_POST['nchecked']) && !isset($_POST['qsetids'])) {
			$overwriteBody = 1;
			$body = _("No questions selected").".  <a href=\"addquestions2.php?cid=$cid&aid=$aid\">"._("Go back")."</a>\n";
		} else if (isset($_POST['add'])) {
			if ($aver > 1) {
				require_once "modquestiongrid2.php";
			} else {
				require_once "modquestiongrid.php";
			}
			if (isset($_GET['process'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
				exit;
			}
		} else {
			// keep only positive ints that correspond to existing questions
			$checked = array_values(array_unique(array_filter(array_map('intval', (array) $_POST['nchecked']))));
			if (count($checked) > 0) {
				$stm = $DBH->prepare('SELECT id FROM imas_questionset WHERE deleted=0 AND id IN ('.Sanitize::generateQueryPlaceholders($checked).')');
				$stm->execute($checked);
				$validids = array_flip($stm->fetchAll(PDO::FETCH_COLUMN, 0));
				$checked = array_values(array_filter($checked, function($v) use ($validids) { return isset($validids[$v]); }));
			}
			if (count($checked) == 0) {
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
				exit;
			}
			$qids = [];
			foreach ($checked as $qsetid) {
				$query = "INSERT INTO imas_questions (assessmentid,points,attempts,penalty,questionsetid,showhints) ";
				$query .= "VALUES (:assessmentid, :points, :attempts, :penalty, :questionsetid, :showhints);";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':assessmentid'=>$aid, ':points'=>9999, ':attempts'=>9999,
					':penalty'=>9999, ':questionsetid'=>$qsetid,
					':showhints' => ($aver > 1) ? -1 : 0
				));
				$qids[] = $DBH->lastInsertId();
			}
			//add to itemorder
			$stm = $DBH->prepare("SELECT itemorder,viddata,defpoints FROM imas_assessments WHERE id=:id");
			$stm->execute(array(':id'=>$aid));
			$row = $stm->fetch(PDO::FETCH_NUM);
			if ($row[0]=='') {
				$itemorder = implode(",",$qids);
			} else {
				$itemorder  = $row[0] . "," . implode(",",$qids);
			}
			$viddata = appendBlankVidSegments($row[0], count($checked), $row[1]);
			$stm = $DBH->prepare("UPDATE imas_assessments SET itemorder=:itemorder,viddata=:viddata WHERE id=:id");
			$stm->execute(array(':itemorder'=>$itemorder, ':viddata'=>$viddata, ':id'=>$aid));

			require_once "../includes/updateptsposs.php";
			updatePointsPossible($aid, $itemorder, $row[2]);

			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
			exit;
		}
	}
	if (isset($_GET['modqs'])) {
		if (!isset($_POST['checked']) && !isset($_POST['qids'])) {
			$overwriteBody = 1;
			$body = _("No questions selected").".  <a href=\"addquestions2.php?cid=$cid&aid=$aid\">"._("Go back")."</a>\n";
		} else {
			if ($aver > 1) {
				require_once "modquestiongrid2.php";
			} else {
				require_once "modquestiongrid.php";
			}
			if (isset($_GET['process'])) {
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
				exit;
			}
		}
	}
	if (isset($_REQUEST['clearattempts'])) {
		if (isset($_POST['clearattempts']) && $_POST['clearattempts']=="confirmed") {
			require_once '../includes/filehandler.php';
			deleteallaidfiles($aid);
			$grades = array();
			if ($aver > 1) {
				$stm = $DBH->prepare("SELECT userid,score FROM imas_assessment_records WHERE assessmentid=:assessmentid");
				$stm->execute(array(':assessmentid'=>$aid));
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
			    $grades[$row['userid']]=$row["score"];
                }
                // clear out time limit extensions
                $stm = $DBH->prepare("UPDATE imas_exceptions SET timeext=0 WHERE timeext<>0 AND assessmentid=? AND itemtype='A'");
                $stm->execute(array($aid));
                
				$stm = $DBH->prepare("DELETE FROM imas_assessment_records WHERE assessmentid=:assessmentid");
			} else {
				$stm = $DBH->prepare("SELECT userid,bestscores FROM imas_assessment_sessions WHERE assessmentid=:assessmentid");
        $stm->execute(array(':assessmentid'=>$aid));
        while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
          $sp = explode(';', $row['bestscores']);
          $as = str_replace(array('-1','-2','~'), array('0','0',','), $sp[0]);
          $total = array_sum(explode(',', $as));
          $grades[$row['userid']] = $total;
        }
				$stm = $DBH->prepare("DELETE FROM imas_assessment_sessions WHERE assessmentid=:assessmentid");
			}
			$stm->execute(array(':assessmentid'=>$aid));
			if ($stm->rowCount()>0) {
        TeacherAuditLog::addTracking(
          $cid,
          "Clear Attempts",
          $aid,
          array('grades'=>$grades)
        );
      }
            // clear any locks
            $stm = $DBH->prepare("UPDATE imas_students SET lockaid=0 WHERE courseid=? and lockaid=?");
            $stm->execute([$cid, $aid]);
			$stm = $DBH->prepare("DELETE FROM imas_livepoll_status WHERE assessmentid=:assessmentid");
			$stm->execute(array(':assessmentid'=>$aid));
			$stm = $DBH->prepare("UPDATE imas_questions SET withdrawn=0 WHERE assessmentid=:assessmentid");
			$stm->execute(array(':assessmentid'=>$aid));
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
			exit;
		} else {
			$overwriteBody = 1;
			$body = "<div class=breadcrumb>$curBreadcrumb</div>\n";
			$body .= stemAskClear($aid, $assessmentname, "addquestions2.php?cid=$cid&aid=$aid", "addquestions2.php?cid=$cid&aid=$aid");
		}
	}
	
	if (isset($_GET['withdraw'])) {
		if (isset($_POST['withdrawtype'])) {
			if (is_string($_GET['withdraw']) && strpos($_GET['withdraw'],'-')!==false) {
				$isingroup = true;
				$loc = explode('-',$_GET['withdraw']);
				$toremove = Sanitize::onlyInt($loc[0]);
			} else {
				$isingroup = false;
				$toremove = Sanitize::onlyInt($_GET['withdraw']);
			}
			$stm = $DBH->prepare("SELECT itemorder,defpoints FROM imas_assessments WHERE id=:id");
			$stm->execute(array(':id'=>$aid));
			list($itemorder, $defpoints) = $stm->fetch(PDO::FETCH_NUM);
			$itemorder = explode(',', $itemorder);

			$qids = array();
			if ($isingroup && $_POST['withdrawtype']!='full') { //is group remove
				$qids = explode('~',$itemorder[$toremove]);
				if (strpos($qids[0],'|')!==false) { //pop off nCr
					array_shift($qids);
				}
			} else if ($isingroup) { //is single remove from group
				$sub = explode('~',$itemorder[$toremove]);
				if (strpos($sub[0],'|')!==false) { //pop off nCr
					array_shift($sub);
				}
				$qids = array($sub[$loc[1]]);
			} else { //is regular item remove
				$qids = array($itemorder[$toremove]);
			}
			$qidlist = implode(',',array_map('intval',$qids));
			//withdraw question
			$query = "UPDATE imas_questions SET withdrawn=1";
			if ($_POST['withdrawtype']=='zero' || $_POST['withdrawtype']=='groupzero') {
				$query .= ',points=0';
			}
			$query .= " WHERE id IN ($qidlist)";
			$stm = $DBH->query($query);

			// log
			TeacherAuditLog::addTracking(
				$cid,
				"Assessment Settings Change",
				$aid,
				array(
					'withdrawquestions'=>$qids,
					'withdrawtype'=>$_POST['withdrawtype']
				)
			);

			//get possible points if needed
			if ($_POST['withdrawtype']=='full' || $_POST['withdrawtype']=='groupfull') {
				$poss = array();
				$query = "SELECT id,points FROM imas_questions WHERE id IN ($qidlist)";
				$stm = $DBH->query($query);
				while ($row = $stm->fetch(PDO::FETCH_NUM)) {
					if ($row[1]==9999) {
						$poss[$row[0]] = $defpoints;
					} else {
						$poss[$row[0]] = $row[1];
					}
				}
			}

			if ($_POST['withdrawtype']=='zero' || $_POST['withdrawtype']=='groupzero') {
				//update points possible
				require_once "../includes/updateptsposs.php";
				updatePointsPossible($aid, $itemorder, $defpoints);
			}

			//update assessment sessions
			if ($aver > 1) {
				//If settings scores to zero, need to define $poss array
				if ($_POST['withdrawtype']=='zero' || $_POST['withdrawtype']=='groupzero') {
					$poss = array();
					foreach ($qids as $qid) {
						$poss[$qid] = 0;
					}
				}
				//need to re-score assessment attempts based on withdrawal
				require_once '../assess2/AssessInfo.php';
				require_once '../assess2/AssessRecord.php';
				$assess_info = new AssessInfo($DBH, $aid, $cid, false);
				$assess_info->loadQuestionSettings();
				$DBH->beginTransaction();
				$stm = $DBH->prepare("SELECT * FROM imas_assessment_records WHERE assessmentid=? FOR UPDATE");
		    $stm->execute(array($aid));
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
					$assess_record = new AssessRecord($DBH, $assess_info, false);
					$assess_record->setRecord($row);
					$updatedScore = $assess_record->withdrawQuestions($poss);
					$assess_record->saveRecordIfNeeded();
					// also want to adjust practice attempts
					// this is sloppy, but not used often, so oh well
					$assess_record->setInPractice(true);
					$assess_record->withdrawQuestions($poss);
					$assess_record->saveRecordIfNeeded();

					if (strlen($row['lti_sourcedid'])>1) {
						//update LTI score
						require_once "../includes/ltioutcomes.php";
						calcandupdateLTIgrade($row['lti_sourcedid'], $aid, $row['userid'], $updatedScore, true, -1, false);
					}
				}
				$DBH->commit();
			} else {
				$stm = $DBH->prepare("SELECT id,questions,bestscores,lti_sourcedid,userid FROM imas_assessment_sessions WHERE assessmentid=:assessmentid");
				$stm->execute(array(':assessmentid'=>$aid));
				while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
					if (strpos($row['questions'],';')===false) {
						$qarr = explode(",",$row['questions']);
					} else {
						list($questions,$bestquestions) = explode(";",$row['questions']);
						$qarr = explode(",",$bestquestions);
					}
					if (strpos($row['bestscores'],';')===false) {
						$bestscores = explode(',',$row['bestscores']);
						$doraw = false;
					} else {
						list($bestscorelist,$bestrawscorelist,$firstscorelist) = explode(';',$row['bestscores']);
						$bestscores = explode(',', $bestscorelist);
						$bestrawscores = explode(',', $bestrawscorelist);
						$firstscores = explode(',', $firstscorelist);
						$doraw = true;
					}
					for ($i=0; $i<count($qarr); $i++) {
						if (in_array($qarr[$i],$qids)) {
							if ($_POST['withdrawtype']=='zero' || $_POST['withdrawtype']=='groupzero') {
								$bestscores[$i] = 0;
							} else if ($_POST['withdrawtype']=='full' || $_POST['withdrawtype']=='groupfull') {
								$bestscores[$i] = $poss[$qarr[$i]];
							}
						}
					}
					if ($doraw) {
						$slist = implode(',',$bestscores).';'.implode(',',$bestrawscores).';'.implode(',',$firstscores);
					} else {
						$slist = implode(',',$bestscores );
					}
					$stm2 = $DBH->prepare("UPDATE imas_assessment_sessions SET bestscores=:bestscores WHERE id=:id");
					$stm2->execute(array(':bestscores'=>$slist, ':id'=>$row['id']));

					if (strlen($row['lti_sourcedid'])>1) {
						//update LTI score
						require_once "../includes/ltioutcomes.php";
						calcandupdateLTIgrade($row['lti_sourcedid'], $aid, $row['userid'], $bestscores, true, -1, false);
					}
				}
			}
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid&r=" .Sanitize::randomQueryStringParam());
			exit;

		} else {
			if (strpos($_GET['withdraw'],'-')!==false) {
				$isingroup = true;
			} else {
				$isingroup = false;
			}
			$overwriteBody = 1;
			$body = "<div class=breadcrumb>$curBreadcrumb</div>\n";
			$body .= "<h2>"._("Withdraw Question")."</h2>";
			$body .= "<form method=post action=\"addquestions2.php?cid=$cid&aid=$aid&withdraw=".Sanitize::encodeStringForDisplay($_GET['withdraw'])."\">";
			if ($isingroup) {
				$body .= '<p><b>'._('This question is part of a group of questions').'</b>.  </p>';
				$body .= '<input type=radio name="withdrawtype" value="groupzero" > '._('Set points possible and all student scores to zero <b>for all questions in group</b>').'<br/>';
				$body .= '<input type=radio name="withdrawtype" value="groupfull" checked="1"> '._('Set all student scores to points possible <b>for all questions in group</b>').'<br/>';
				$body .= '<input type=radio name="withdrawtype" value="full" > '._('Set all student scores to points possible <b>for this question only</b>');
			} else {
				$body .= '<input type=radio name="withdrawtype" value="zero" > '._('Set points possible and all student scores to zero').'<br/>';
				$body .= '<input type=radio name="withdrawtype" value="full" checked="1"> '._('Set all student scores to points possible');
			}
			$body .= '<p>'._('This action can <b>not</b> be undone').'.</p>';
			$body .= '<p><input type=submit value="Withdraw Question">';
			$body .= "<input type=button value=\"Cancel\" class=\"secondarybtn\" onClick=\"window.location='addquestions2.php?cid=$cid&aid=$aid'\"></p>\n";

			$body .= '</form>';
		}

	}

	if ($aver > 1) {
		$query = "SELECT iar.userid FROM imas_assessment_records AS iar,imas_students WHERE ";
		$query .= "iar.assessmentid=:assessmentid AND iar.userid=imas_students.userid AND imas_students.courseid=:courseid LIMIT 1";
	} else {
		$query = "SELECT ias.id FROM imas_assessment_sessions AS ias,imas_students WHERE ";
		$query .= "ias.assessmentid=:assessmentid AND ias.userid=imas_students.userid AND imas_students.courseid=:courseid LIMIT 1";
	}
	$stm = $DBH->prepare($query);
	$stm->execute(array(':assessmentid'=>$aid, ':courseid'=>$cid));
	if ($stm->rowCount() > 0) {
		$beentaken = true;
	} else {
		$beentaken = false;
	}
	// a new assignment being put together: it shows its steps, and once it is assigned the tabs take their place
	$settingsUrl = "$addassess?id=$aid&amp;cid=$cid&amp;from=addq2";
	require_once "../includes/stemassignment.php";
	$address = $GLOBALS['basesiteurl'] . "/course/$addassess?cid=$cid&aid=$aid";
	$testqpage = ($courseUIver>1) ? 'testquestion2.php' : 'testquestion.php';
	require_once "../includes/userprefs.php";
	$qscolmask = getQsearchColMask('addq');
	$placeinhead ="<script type=\"text/javascript\">
        var previewqaddr = '$imasroot/course/$testqpage?cid=$cid';
        var qsearchaddr = '$imasroot/course/qsearch.php?cid=$cid&aid=$aid';
        var aselectaddr = '$imasroot/course/assessselect.php?cid=$cid&aid=$aid';
        var qsettingsaddr = '$imasroot/course/embedmodquestiongrid2.php?cid=$cid&aid=$aid';
		var addqaddr = '$address';
        var assessver = '$aver';
        var qscolmask = $qscolmask;
		</script>";
    $placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/addqsort2.js?v=123002\"></script>";
    if (!$beentaken && $aver > 1) {
        $placeinhead .= "<script src=\"$staticroot/javascript/quickassessmentquestion.js?v=10\"></script>";
    }
    $placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=20261230\"></script>";
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/qsearch.js?v=010205\"></script>";
    $placeinhead .= "<script src=\"$staticroot/javascript/stem-save-bar.js?v=122910\"></script>";
    $placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/junkflag.js?v=021326\"></script>";
    $placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/DatePicker.js?v=122902\"></script>";
	$placeinhead .= "<script type=\"text/javascript\">var JunkFlagsaveurl = '". $GLOBALS['basesiteurl'] . "/course/savelibassignflag.php';</script>";
    $placeinhead .= "<link rel=\"stylesheet\" href=\"$staticroot/course/addquestions2.css?v=010207\" type=\"text/css\" />";
    if (!in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true)) {
        $placeinhead .= "<link rel=\"stylesheet\" href=\"$staticroot/course/teacher-authoring.css?v=122903\" type=\"text/css\" />";
    }
    $placeinhead .= '<script>
        // with no questions yet the library comes first; once there is one, assigning comes first
        function stemArrange(items) {
            // instructions alone are not questions
            var count = items.filter(function (item) { return item[0] !== "text"; }).length;
            var form = document.querySelector("form.stem-assign"), library = document.getElementById("potential-questions");
            var current = document.getElementById("questions-in-assessment");
            if (library) {
                if (current) { current.hidden = !items.length; }
                // a refusal is said in the panel, so it stays up to say it
                if (form) { form.hidden = !count && !form.querySelector("[role=alert]"); }
            }
            document.querySelectorAll(".stem-steps li").forEach(function (li, i) {
                var done = i < (count ? 2 : 1), assign = i === 2 && li.querySelector("a");
                li.classList.toggle("done", done);
                li.querySelector(".stem-step-is-done").hidden = !done;
                if (assign && count) { assign.href = "#stem-assign"; } else if (assign) { assign.removeAttribute("href"); }
                if ((count ? 2 : 1) === i) { li.setAttribute("aria-current", "step"); } else { li.removeAttribute("aria-current"); }
            });
            if (form && library) {
                var formIsFirst = form.compareDocumentPosition(library) & Node.DOCUMENT_POSITION_FOLLOWING;
                if (count && !formIsFirst) { library.before(form); }
                if (!count && formIsFirst) { library.after(form); }
            }
            document.querySelectorAll(".stem-when-filled").forEach(function (el) { el.hidden = !count; });
            if (document.getElementById("addbar")) { stemAddbarState(); }
        }
        // "Change due date": on a page that already has the date box, it goes there
        $(document).on("click", ".stem-change", function (e) {
            var due = document.querySelector("form.stem-assign:not([hidden]) input[name=duedate]");
            if (due) { e.preventDefault(); due.focus(); due.scrollIntoView({ block: "center" }); }
        });
        $(function() {
            stemArrange(typeof itemarray === "undefined" ? [] : itemarray);
            // a refused assignment says why in the panel, which may now be far down
            var refused = document.querySelector("form.stem-assign [role=alert]");
            if (refused) { refused.scrollIntoView({ block: "center" }); }
        });
        // the ways to search somewhere else are one list with the filters
        $(function() {
            var menu = document.getElementById("searchtypemenu"), options = document.querySelector("#searchbtngrp .advsearch");
            if (!menu || !options) { return; }
            var more = document.createElement("ul");
            more.className = "stem-search-elsewhere";
            menu.querySelectorAll("li").forEach(function (li) {
                if (!/libselect/.test(li.innerHTML)) { more.appendChild(li); }
            });
            options.appendChild(more);
            menu.parentElement.hidden = true;
        });
        // what is ticked stands in the bar at the foot of the window, and leaving asks first. With nothing ticked the bar
        // says so or, while a new assignment is put together, how much it holds, with the way to the next step
        function stemPicks() { return $("#selq tbody input[type=checkbox]:checked"); }
        // Read the current selection each time. The original boxes stay in charge of selection and saving.
        function stemReviewPicks() {
            var dialog = document.getElementById("stem-picked-questions");
            var list = dialog.querySelector("ol");
            list.textContent = "";
            var counts = new Map();
            var picks = stemPicks().get().map(function (box) {
                var row = box.closest("tr"), name = row.querySelector(".stem-qname");
                var title = (name && (name.dataset.pickTitle || name.textContent).trim()) || box.getAttribute("aria-label") || _("Question") + " " + box.value;
                var key = title.replace(/\s+/g, " ");
                counts.set(key, (counts.get(key) || 0) + 1);
                return {box, row, title, key};
            });
            picks.forEach(function ({box, row, title, key}) {
                var item = document.createElement("li"), jump = document.createElement("button");
                jump.type = "button";
                jump.className = "linkbutton";
                jump.textContent = title;
                if (counts.get(key) > 1) {
                    var type = row.querySelector(".stem-qtype");
                    if (type) { jump.textContent += " · " + type.textContent.replace(/ · $/, ""); }
                    jump.textContent += " · " + _("ID") + " " + box.value;
                }
                jump.onclick = function () {
                    dialog.close();
                    box.focus({ preventScroll: true });
                    row.scrollIntoView({ block: "center" });
                };
                item.appendChild(jump);
                list.appendChild(item);
            });
            if (list.children.length) {
                dialog.showModal();
                rendermathnode(list);
                list.scrollTop = 0;
            }
        }
        function stemAddWords(n) { return n === 1 ? _("Add 1 question") : _("Add %d questions").replace("%d", n); }
        function stemTick(all, trigger) {
            var moveFocus = trigger && document.activeElement === trigger;
            $("#selq tbody input[type=checkbox]").prop("checked", all);
            stemAddbarState();
            // The control that was just pressed is now hidden. Keep the reverse action in reach.
            if (moveFocus) {
                var next = document.getElementById(all ? "stem-tick-none" : "stem-tick-first");
                if (next.hidden) { next = document.querySelector("#selq tbody input[type=checkbox]"); }
                if (next) { next.focus(); }
            }
        }
        function stemAddbarState() {
            var boxes = $("#selq tbody input[type=checkbox]"), ticked = stemPicks().length;
            var held = document.getElementById("stem-assign") && typeof assignmentTotals !== "undefined" && !ticked ? assignmentTotals : [0, 0];
            $("#addbar .splitbtn").prop("hidden", held[0] > 0);
            $("#addbar .splitbtn > button:first-child").prop("disabled", !ticked).text(ticked ? stemAddWords(ticked) : _("Add questions"));
            $("#addbar .splitbtn li:not(:has(#stem-tick-all)), #stem-tick-none").prop("hidden", !ticked);
            $("#addbar .splitbtn > .dropdown-toggle").prop("hidden", !ticked);
            var selectAll = _("Select all %d").replace("%d", boxes.length);
            $("#stem-tick-first").text(selectAll).prop("hidden", boxes.length === 0 || ticked > 0 || held[0] > 0);
            $("#stem-review-picks").prop("hidden", !ticked || !document.getElementById("stem-picked-questions").showModal);
            $("#stem-next-assign").prop("hidden", !held[0]);
            var said = ticked ? _("%d picked").replace("%d", ticked) : !held[0] ? _("No questions picked")
                : (held[0] === 1 ? _("1 question") : _("%d questions").replace("%d", held[0])) + " · " + (held[1] === 1 ? _("1 point") : _("%d points").replace("%d", held[1]));
            if ($("#stem-ticked").text() !== said) { $("#stem-ticked").text(said); }
            $("#stem-tick-all").text(selectAll).parent().prop("hidden", ticked === boxes.length);
            boxes.each(function () { this.closest("tr").classList.toggle("stem-ticked", this.checked); });
        }
        $(function() {
            if (!document.getElementById("addbar")) { return; }
            stemAddbarState();
            // one filled button in sight: while "Assign to students" is, the way to it in the bar is not needed
            var assign = document.querySelector("form.stem-assign button[type=submit]");
            if (assign && window.IntersectionObserver) {
                new IntersectionObserver(function (seen) {
                    document.getElementById("stem-next-assign").classList.toggle("stem-not-needed", seen[seen.length - 1].isIntersecting);
                }).observe(assign);
            }
            $(document).on("click change", "#selq", function() { setTimeout(stemAddbarState, 0); });
            window.stemPickGuard = stemSaveBar.guard({
                dirty: function () { return stemPicks().length > 0; },
                words: function () {
                    var n = stemPicks().length;
                    return { title: n === 1 ? _("Add the question you picked?") : _("Add the %d questions you picked?").replace("%d", n),
                        save: stemAddWords(n), stay: _("Keep picking"), leave: _("Leave them out"), careful: true };
                },
                save: function (to) {
                    addusingdefaults(false, function () { stemPickGuard.go(to); }); // else the page says what went wrong
                },
                drop: function () { stemTick(false); }
            });
            var assigning = false; // pressed twice, it is sent once
            $(window).on("pageshow", function () { assigning = false; }); // Back can bring this page as it was left
            $("form.stem-assign").on("submit", function (e) {
                var form = this;
                var assign = function () {
                    if (assigning) { return; }
                    assigning = true;
                    saveFirst(function () { form.submit(); }, function () {
                        assigning = false;
                        $("#stem-assign-hint").text(_("Not assigned, because your last change is not saved.")).prop("hidden", false);
                    });
                };
                e.preventDefault();
                if (stemPicks().length) {
                    stemPickGuard.leave(assign);
                } else {
                    assign();
                }
            });
        });
        </script>';
	$loadiconfont = true;
	$useeditor = "noinit";

	//DEFAULT LOAD PROCESSING GOES HERE
	//load filter.  Need earlier than usual header.php load
	$curdir = rtrim(dirname(__FILE__), '/\\');
	require_once "$curdir/../filter/filter.php";
    
    require_once '../includes/addquestions2util.php';
    list($jsarr, $existingq, $introconvertmsg) = getQuestionsAsJSON($cid, $aid, $row);

    if (isset($_SESSION['searchtype'.$aid])) {
        $searchtype = $_SESSION['searchtype'.$aid];
    } else {
        $searchtype = 'libs';
    }

    if (isset($_SESSION['searchin'.$aid])) {
        $searchin = $_SESSION['searchin'.$aid];
    } else if ($searchtype == 'libs') {
        if (isset($CFG['AMS']['guesslib']) && count($existingq)>0) {
            $maj = count($existingq)/2;
			$ph = Sanitize::generateQueryPlaceholders($existingq);
            $stm = $DBH->prepare("SELECT libid,COUNT(qsetid) FROM imas_library_items WHERE qsetid IN ($ph) AND deleted=0 GROUP BY libid");
			$stm->execute($existingq);
            $foundmaj = false;
            while ($row = $stm->fetch(PDO::FETCH_NUM)) {
                if ($row[1]>=$maj) {
                    $searchin = [$row[0]];
                    $foundmaj = true;
                    break;
                }
            }
            if (!$foundmaj) {
                //echo "No maj found";
                $searchin = [$userdeflib];
            }
        } else {
            $searchin = [$userdeflib];
        }
        if ($searchin == [0] || $searchin == ['0']) {
            $stm = $DBH->query('SELECT id FROM imas_libraries WHERE deleted=0 AND userights>2 ORDER BY name LIMIT 11');
            $shared = $stm->fetchAll(PDO::FETCH_COLUMN, 0);
            if (count($shared) > 0 && count($shared) <= 10) {
                $stm = $DBH->prepare('SELECT 1 FROM imas_library_items AS li JOIN imas_questionset AS iq ON iq.id=li.qsetid
                    WHERE li.libid=0 AND li.deleted=0 AND iq.deleted=0 AND iq.ownerid=? LIMIT 1');
                $stm->execute([$userid]);
                $searchin = $stm->fetchColumn() === false ? $shared : array_merge([0], $shared);
            }
        }
        $_SESSION['searchin'.$aid] = $searchin;
        $_SESSION['lastsearchlibs'.$aid] = implode(',', $searchin);
    } else {
        $searchin = [];
    }

    if (isset($_SESSION['lastsearch'.$aid])) {
        $searchterms = $_SESSION['lastsearch'.$aid];
    } else {
        $searchterms = '';
    }

    // do initial search
    require_once '../includes/questionsearch.php';
    $search_parsed = parseSearchString($searchterms);
    $search_results = searchQuestions($search_parsed, $userid, $searchtype, $searchin, [
        'existing' => $existingq,
        'includelastmod' => ($qscolmask & 32) ? 1 : 0,
        'includetext' => 1
    ]);
}


/******* begin html output ********/
//hack to prevent the page breaking on accessible mode
$_SESSION['useed'] = 1;
 require_once "../header.php";

if ($overwriteBody==1) {
	echo $body;
} else {

//var_dump($jsarr);
?>
	<script type="text/javascript">
		var curcid = <?php echo $cid ?>;
		var curaid = <?php echo $aid ?>;
		var defpoints = <?php echo (int) Sanitize::onlyInt($defpoints); ?>;
		var AHAHsaveurl = '<?php echo $GLOBALS['basesiteurl'] ?>/course/addquestionssave.php?cid=<?php echo $cid ?>&aid=<?php echo $aid ?>';
        var curlibs = '<?php echo Sanitize::encodeStringForJavascript(implode(',',$searchin)); ?>';
        var cursearchtype = '<?php echo Sanitize::simpleString($searchtype); ?>';
	</script>

	<script>document.body.classList.add('teacher-authoring-body');</script>
	<div class="teacher-authoring addquestions-page">
	<div class="breadcrumb"><?php echo $curBreadcrumb ?></div>

<?php
	$estimates = '<div class="stem-when-filled"' . (count($existingq) == 0 ? ' hidden' : '') . '><h2>' . _('Time estimates') . '</h2>'
		. '<p>' . _('Average') . ' <strong><span id="avgtimetotal">0</span> ' . _('min') . '</strong></p>'
		. '<p>' . _('95 of 100 students finish within') . ' <strong><span id="p95timetotal">0</span> ' . _('min') . '</strong></p>'
		. '<p id="avgtimemissing" style="display:none;">' . _('Not all questions have time data yet, so this estimate will be inaccurate.') . '</p>'
		. ($showtimewarning ? '<p>' . _('Students get more than one try, and this estimate is for a single try at each question.') . '</p>' : '')
		. '</div>';
	echo stemAssignmentHead($cid, $aid, $stemAssignment, 'questions', [
		'taken' => $beentaken, 'empty' => count($existingq) == 0, 'change' => $settingsUrl,
		'points' => '<span id="pttotal">0</span> ' . _('points'), 'instructions' => true, 'panel' => $estimates]);
	if (($_GET['stempoints'] ?? '') === 'saved') {
		echo '<p class="stem-done" role="status">', _('Points saved, and every score is updated.'), '</p>';
	} elseif (isset($_GET['stempoints'])) {
		echo '<p class="noticetext" role="alert">', $_GET['stempoints'] === 'wrong'
			? _('Points not saved. Each one is a whole number, 0 or more.') : _('Points not saved. Please try again.'), '</p>';
	}
?>

<?php
	if ($beentaken) {
?>
	<div class="stem-locked">
	<p><?php echo $aver > 1 ? _('Students have started, so the questions are locked.')
		: _('Students have started, so questions can’t be added or removed.'); ?></p>
	<p class="stem-locked-actions"><?php
	if ($aver > 1) {
		echo '<button type="button" class="linkbutton" id="stem-points-edit" onclick="stemEditPoints(true)">', _('Change points'), '</button> ';
		echo '<button type="button" class="primary" data-stem-points hidden onclick="stemSavePoints()">', _('Save points'), '</button> ';
		echo '<button type="button" data-stem-points hidden onclick="stemEditPoints(false)">', _('Cancel'), '</button> ';
	}
	$stm = $DBH->prepare("SELECT id FROM imas_items WHERE courseid=? AND itemtype='Assessment' AND typeid=?");
	$stm->execute([$cid, $aid]);
	if ($copyid = intval($stm->fetchColumn())) {
		// the same copy as Options > Copy on the class page, but hidden until the teacher assigns it
		echo '<button type="submit" form="stem-copy-form" class="linkbutton" id="stem-copy" name="copyid" value="', $copyid, '">', _('Make a copy to edit'), '</button>';
	}
	?>
	</p>
	</div>
	<form id="stem-copy-form" method="post" action="copyoneitem.php?cid=<?= $cid ?>"><input type="hidden" name="hidden" value="1"></form>
	<?php if ($aver > 1) { ?>
	<form id="stem-points" method="post" action="stempoints.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>" hidden>
		<input type="hidden" name="token" value="<?= $_SESSION['stemaddtoken'] ?>">
	</form>
	<?php } ?>
<?php
	}
?>
	<section class="authoring-card current-questions" id="questions-in-assessment" aria-labelledby="questions-heading">
	<h2 id="questions-heading" class="sr-only"><?php echo _('Questions in this assignment'); ?></h2>
<?php
    echo '<p id="noqs" class="no-questions"'. (count($jsarr)==0?'':' style="display:none;"') . '>';
    echo _('This assignment has no questions yet.');
    echo !$beentaken ? ' ' . _('Check questions in the library below, or write your own.') : '';
    echo '</p>';
        
?>
    <form id="curqform" method="post" action="addquestions2.php?modqs=true&aid=<?php echo $aid ?>&cid=<?php echo $cid ?>"
      <?php if (count($jsarr)==0) echo ' style="display:none;"'; ?>
    ><div class="stickyonscroll">
<?php
		if (!$beentaken) {
			/*
			Use select boxes to
		<select name=group id=group>
			<option value="0"<?php echo $grp0Selected ?>>Rearrange questions</option>
			<option value="1"<?php echo $grp1Selected ?>>Group questions</option>
		</select>
		<br/>
		*/
?>

		<?php echo _('Check:') ?> <button type="button" class="linkbutton" onclick="return chkAllNone('curqform','checked[]',true)">All</button> <button type="button" class="linkbutton" onclick="return chkAllNone('curqform','checked[]',false)"><?php echo _('None') ?></button>
		<?php
			echo '<span class="dropdown">';
			echo ' <a tabindex=0 class="dropdown-toggle arrow-down" id="dropdownMenuWithsel" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
			echo _('With selected').'</a>';
			echo '<ul class="dropdown-menu" role="menu" aria-labelledby="dropdownMenuWithsel">';
			echo ' <li><a href="#" onclick="removeSelected();return false;">', _('Remove'), "</a></li>";
			echo ' <li><a href="#" onclick="groupSelected();return false;">', _('Group'), "</a></li>";
			echo ' <li><a href="#" onclick="modsettings(); return false;">',_('Change settings'), "</a></li>";
			echo '</ul></span>';

		}
?>
		<span id="submitnotice" data-rest="<?= $beentaken ? '' : _('Changes save by themselves') ?>" data-saving="<?= _('Saving…') ?>" data-saved="✓ <?= _('Saved') ?>" data-offline="<?= _('Not saved. Check your connection, then try again.') ?>"<?= stemSignedOutWords() ?>><span class="stem-save-said"><?= $beentaken ? '' : _('Changes save by themselves') ?></span></span>
		</div>
		<div class="authoring-table-wrap"><div id="curqtbl"></div></div>

	</form>
	<?php if (!empty($introconvertmsg)) {echo $introconvertmsg;}?>
	<script>
		var itemarray = <?php echo json_encode($jsarr, JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_INVALID_UTF8_IGNORE); ?>;
		var beentaken = <?php echo ($beentaken) ? 1:0; ?>;
        var displaymethod = "<?php echo Sanitize::encodeStringForDisplay($displaymethod); ?>";
        var drillDispNames = <?php echo count($drillDispNames) ? json_encode($drillDispNames, JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_INVALID_UTF8_IGNORE) : '{}'; ?>;
        var lastitemhash = "<?php echo md5($itemorder . $rawintro); ?>";
		var useed = <?php echo Sanitize::onlyInt($_SESSION['userprefs']['useed']);?>;
		//$(refreshTable);
		refreshTable();
	</script>
<?php
	if ($displaymethod=='VideoCue' || $displaymethod == 'video_cued') {
		echo '<p class="assignment-stat-note"><input type=button value="'._('Define Video Cues').'" onClick="window.location=\'addvideotimes.php?cid='.$cid.'&from=addq2&aid='.$aid.'\'"/></p>';
	} else if ($displaymethod == 'full') {
		echo '<p class="assignment-stat-note">'._('You can break your assignment into pages with Add instructions, under the three dots at the top, and its New Page option.').'</p>';
	}
?>
	</section>

    <?php if ($hiddenFromStudents && $aver > 1) {
        $due = ($stemDue > time() && $stemDue < 2000000000) ? $stemDue : strtotime('+7 days 23:59');
        $why = $_GET['stemassign'] ?? ''; ?>
    <form class="authoring-card stem-assign nolimit" id="stem-assign" method="post" action="stemassign.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>"<?= count($jsarr) == 0 && $why === '' ? ' hidden' : '' ?>>
        <h2><?= _('Assign') ?></h2>
        <p><?= _('Students can’t see this yet.') ?></p>
        <?php if ($why === 'noquestions') { ?><p class="noticetext" role="alert"><?= _('Add at least one question first.') ?></p><?php } ?>
        <?php if ($why === 'date') { ?><p class="noticetext" role="alert"><?= _('Pick a due date and time that is still ahead.') ?></p><?php } ?>
        <input type="hidden" name="token" value="<?= $_SESSION['stemaddtoken'] ?>">
        <?php if ($stemLtiDates) { ?>
        <p><?= _('Your school’s learning system sets the due date.') ?></p>
        <?php } else { ?>
        <?php if ($why === '' && $stemDue > 0 && $stemDue <= time()) { ?><p class="noticetext"><?= _('The old due date has passed. Check the new one.') ?></p><?php } ?>
        <?php if ($stemStart > time() && $stemStart < $due) { ?><p><?= sprintf(_('Students will first see it %s.'), stemDate($stemStart)) ?></p><?php } ?>
        <label><?= _('Due date') ?> <input type="date" name="duedate" required value="<?= tzdate('Y-m-d', $due) ?>"></label>
        <label><?= _('Due time') ?> <input type="time" name="duetime" required value="<?= tzdate('H:i', $due) ?>"></label>
        <?php } ?>
        <button type="submit" class="authoring-button primary"<?= count($jsarr) == 0 ? ' disabled' : '' ?>><?= _('Assign to students') ?></button>
        <p id="stem-assign-hint"<?= count($jsarr) == 0 ? '' : ' hidden' ?>><?= _('Add at least one question first.') ?></p>
    </form>
    <?php } ?>

<?php
    // the two ways to add a question sit under the list they add to
    if (!$beentaken) {
?>

	<section class="authoring-card question-bank-card" id="potential-questions" aria-labelledby="potential-questions-heading">
	<div class="stem-library-head">
        <h2 id="potential-questions-heading"><?= sprintf(_('%s from'), '<span id="stem-library-count">' . _('Questions') . '</span>') ?></h2>
        <p class="stem-library-name"><span id="libnames" tabindex="-1"><?= $searchtype == 'all' ? _('All libraries')
            : Sanitize::encodeStringForDisplay(implode(', ', is_array($search_results) ? ($search_results['shortnames'] ?? $search_results['names'] ?? []) : [])) ?></span>
            <button type="button" class="linkbutton" id="stem-library-all" hidden onclick="this.closest('p').classList.add('stem-library-open'); this.hidden = true; document.getElementById('libnames').focus();"><?= _('View all') ?></button>
            <button type="button" class="linkbutton" id="stem-library-change" onclick="libselect()"><?= _('Change source') ?></button></p>
    </div>

<?php
    if ($aver > 1) {
        require 'quickassessmentquestionform.php';
    }
?>
<?php
	require_once('../includes/questionsearch.php');
	outputSearchUI($searchtype, $searchterms, $search_results, 'addquestions', false);
?>
<p class="stem-pick-hint"><?= _('Search for a topic across answer types. Open a title to preview or check a row to select it.') ?><?php if ($aver > 1) { ?>
    <a href="#quick-question"><?= _('Write your own question') ?></a><?php } ?></p>

<form id="selq">
	<table cellpadding="5" id="myTable" class="gb potential-question-list stem-pick" style="clear:both; position:relative;" tabindex="-1">
    </table>
    <p id="stem-result-pages" hidden><span id="searchnums"><?php echo _('Showing');?> <span id="searchnumvals"></span></span>
      <a href="#" id="searchprev" style="display:none"><?php echo _('Previous results');?></a>
      <a href="#" id="searchnext" style="display:none"><?php echo _('More results');?></a>
    </p>
</form>

<div id="addbar" data-always="1" class="stem-bottom-bar stem-save-bar"<?= stemSignedOutWords() ?>>
    <span class="stem-pick-status">
        <span class="stem-save-said" id="stem-ticked" role="status"><?= _('No questions picked') ?></span>
        <button type="button" class="linkbutton" id="stem-review-picks" aria-haspopup="dialog" onclick="stemReviewPicks()" hidden><?= _('Review picks') ?></button>
    </span>
    <div class="dropup inlinediv splitbtn">
        <button type="button" class="primary" onclick="addusingdefaults(false)" disabled><?php echo _('Add questions'); ?></button><button type="button" class="primary dropdown-toggle arrow-down" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" hidden>
            <span class="sr-only"><?php echo _('More for the selected questions'); ?></span>
        </button>
        <ul class="dropdown-menu dropdown-menu-right">
            <li><a href="#" role="button" id="stem-tick-all" onclick="stemTick(true, this); return false;"></a></li>
            <li><a href="#" role="button" onclick="addusingdefaults(true); return false;">
                <?php echo _('Add as a group'); ?>
            </a></li>
            <li><a href="#" role="button" onclick="addwithsettings(); return false;">
                <?php echo _('Add and set options'); ?>
            </a></li>
            <li><a href="#" role="button" onclick="previewsel('selq'); return false;">
                <?php echo _('Preview selected'); ?>
            </a></li>
            <li><a href="#" role="button" onclick="toggleWrongLibFlags(1); return false;">
                <?php echo _('Mark as in the wrong library'); ?>
            </a></li>
            <li><a href="#" role="button" onclick="toggleWrongLibFlags(0); return false;">
                <?php echo _('They belong in this library'); ?>
            </a></li>
        </ul>
    </div>
    <a class="abutton primary" id="stem-next-assign" href="#stem-assign" hidden><?= _('Next: assign') ?></a>
    <button type="button" class="linkbutton" id="stem-tick-first" onclick="stemTick(true, this)" hidden><?= _('Select all') ?></button>
    <button type="button" class="linkbutton" id="stem-tick-none" onclick="stemTick(false, this)" hidden><?= _('Clear') ?></button>
</div>
<dialog class="stem-ask" id="stem-picked-questions" aria-labelledby="stem-picked-heading">
    <h2 id="stem-picked-heading"><?= _('Questions you picked') ?></h2>
    <p><?= _('Choose a title to return to its row.') ?></p>
    <ol></ol>
    <button type="button" onclick="this.closest('dialog').close()" autofocus><?= _('Back to list') ?></button>
</dialog>

<script type="text/javascript">
    $(function() {
        displayQuestionList(<?php echo json_encode($search_results, JSON_HEX_TAG|JSON_INVALID_UTF8_IGNORE); ?>);
        if (cursearchtype == 'libs') { setlibhistory(); }
    });
</script>
	</div>
	</section>
<?php
    }
?>

	</div>
<?php
}

require_once "../footer.php";
