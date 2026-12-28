<?php
//IMathAS:  Save changes to addquestions submitted through AHAH
//(c) 2007 IMathAS/WAMAP Project
	require_once "../init.php";
	require_once "../includes/viddatautil.php";
	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
	$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
	if (!isset($teacherid)) {
        echo "error: validation";
        exit;
    }
    
	$stm = $DBH->prepare("SELECT itemorder,viddata,intro,defpoints,courseid,ver,showhints,showwork,drilljson,displaymethod FROM imas_assessments WHERE id=:id");
	$stm->execute(array(':id'=>$aid));
	$assessrow = $stm->fetch(PDO::FETCH_NUM);
	if ($assessrow === false || $assessrow[4] != $cid) {
		echo "error: invalid ID";
		exit;
    }
	list($rawitemorder, $viddata,$current_intro_json, $defpoints,$assesscourseid,$aver,$showhints,$showwork,$rawdrilljson,$assessdisplaymethod) = $assessrow;
    
    $showwork = ($showwork & 3);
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

    if (isset($_POST['addnewdef']) || isset($_POST['quickquestion'])) {
        header('Content-Type: application/json; charset=utf-8');
        $quickQuestion = isset($_POST['quickquestion']);
        if ($quickQuestion && (!is_array($_POST['quickquestion']) || !is_string($_POST['quicktoken'] ?? null) ||
            empty($_SESSION['quick_question_token']) || !hash_equals($_SESSION['quick_question_token'], $_POST['quicktoken']))) {
            echo json_encode(['error' => _('Reload the assignment questions page and try again.')]);
            exit;
        }
        if (!$quickQuestion && !is_array($_POST['addnewdef'])) {
            echo json_encode(['error' => _('Select questions to add.')]);
            exit;
        }
        if ($beentaken) {
            echo json_encode(['error' => _('Students have started the assignment. Reload the page to see its current questions.')]);
            exit;
        }
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $storedFigure = null;
        try {
            $DBH->beginTransaction();
            $stm = $DBH->prepare('SELECT itemorder, intro, viddata, defpoints, ver, submitby, displaymethod, showwork, showhints
                FROM imas_assessments WHERE id=? AND courseid=? FOR UPDATE');
            $stm->execute([$aid, $cid]);
            $locked = $stm->fetch(PDO::FETCH_ASSOC);
            if (!$locked || md5($locked['itemorder'] . $locked['intro']) !== ($_POST['lastitemhash'] ?? '')) {
                throw new InvalidArgumentException(_('The assignment questions changed. Reload the page and try again.'));
            }
            $rawitemorder = (string) $locked['itemorder'];
            $current_intro_json = $locked['intro'];
            $defpoints = $locked['defpoints'];
            $aver = $locked['ver'];
            $questionPoints = 9999;
            if ($quickQuestion) {
                if ($aver < 2) {
                    throw new InvalidArgumentException(_('Quick question creation is available in the current assignment player.'));
                }
                $stm = $DBH->prepare('SELECT 1 FROM imas_assessment_records iar JOIN imas_students s ON s.userid=iar.userid
                    WHERE iar.assessmentid=? AND s.courseid=? LIMIT 1');
                $stm->execute([$aid, $cid]);
                if ($stm->fetchColumn()) {
                    throw new InvalidArgumentException(_('Students have started the assignment. Reload the page to see its current questions.'));
                }
                require_once '../includes/quickassessmentquestions.php';
                $question = buildQuickAssessmentQuestion($_POST['quickquestion'],
                    $locked['submitby'] === 'by_question' && $locked['displaymethod'] !== 'drill');
                $questionPoints = $question['points'] ?? $questionPoints;
                $figureAlt = validateQuickQuestionFigure($_FILES['quickfigure'] ?? [], $_POST['quickquestion']['figurealt'] ?? '');
                if ($figureAlt !== null) {
                    $question['text'] = '$figure' . "\n\n" . $question['text'];
                }
                $questionSetId = insertQuickAssessmentQuestion($DBH, $userid, $question);
                if ($figureAlt !== null) {
                    require_once '../includes/filehandler.php';
                    $filename = storeuploadedqimage('quickfigure', 'figure_' . bin2hex(random_bytes(16)) . '.png');
                    if ($filename === false) {
                        throw new RuntimeException('Could not store the imported PNG');
                    }
                    $storedFigure = $filename;
                    $stm = $DBH->prepare("INSERT INTO imas_qimages (qsetid, var, filename, alttext) VALUES (?, 'figure', ?, ?)");
                    $stm->execute([$questionSetId, $storedFigure, $figureAlt]);
                    $stm = $DBH->prepare('UPDATE imas_questionset SET hasimg=1 WHERE id=?');
                    $stm->execute([$questionSetId]);
                }
                $newqs = [$questionSetId];
            } else {
                $newqs = array_filter(array_map('intval', $_POST['addnewdef']));
            }
            if (!$newqs) {
                throw new InvalidArgumentException(_('Select questions to add.'));
            }
            $libraryDefaults = [];
            if (!$quickQuestion) {
                require_once '../includes/stemstudiolibrary.php';
                $libraryDefaults = stemStudioLibraryQuestionDefaults($DBH, $newqs, (int)$userid,
                    $aver > 1 && $locked['submitby'] === 'by_question' && $locked['displaymethod'] !== 'drill');
            }
            $stmt = $DBH->prepare('INSERT INTO imas_questions (assessmentid,points,attempts,penalty,questionsetid,showhints)
                VALUES (?,?,9999,9999,?,?)');
            $qids = [];
            $rubrics = [];
            foreach ($newqs as $qsetid) {
                $defaults = $libraryDefaults[$qsetid] ?? [];
                $stmt->execute([$aid, $defaults['points'] ?? $questionPoints, $qsetid, $aver > 1 ? -1 : 0]);
                $qid = $DBH->lastInsertId();
                $qids[] = $qid;
                if ($aver > 1 && !empty($defaults['rubrics'])) {
                    $rubrics[$qid] = ['questionSetId' => $qsetid] + $defaults['rubrics'];
                }
            }
            if ($rubrics) {
                stemStudioSaveQuestionRubrics($DBH, (int)$aid, $rubrics);
            }
            $asGroup = !$quickQuestion && ($_POST['asgroup'] ?? 0) == 1;
            $newitems = $asGroup ? '1|0~' . implode('~', $qids) : implode(',', $qids);
            $itemorder = $rawitemorder === '' ? $newitems : $rawitemorder . ',' . $newitems;
            $viddata = appendBlankVidSegments($rawitemorder, $asGroup ? 1 : count($qids), $locked['viddata']);
            $stm = $DBH->prepare('UPDATE imas_assessments SET itemorder=?,viddata=? WHERE id=?');
            $stm->execute([$itemorder, $viddata, $aid]);

            require_once '../includes/updateptsposs.php';
            updatePointsPossible($aid, $itemorder, $defpoints);
            $DBH->commit();
        } catch (Throwable $e) {
            if ($DBH->inTransaction()) {
                $DBH->rollBack();
                if ($storedFigure !== null && !deleteqimage($storedFigure)) {
                    error_log('Could not remove rolled-back question image ' . $storedFigure);
                }
            }
            if ($e instanceof InvalidArgumentException) {
                echo json_encode(['error' => $e->getMessage()]);
            } else {
                error_log('Adding assessment questions: ' . $e->getMessage());
                echo json_encode(['error' => _('Could not add the questions. Reload the page and try again.')]);
            }
            exit;
        }

        require_once '../includes/addquestions2util.php';
        list($jsarr, $existingqs, $introconvertmsg) = getQuestionsAsJSON($cid, $aid, [
            'intro' => $current_intro_json,
            'itemorder' => $itemorder,
            'showwork' => $locked['showwork'] & 3,
            'showhints' => $locked['showhints']
        ]);
        
        echo json_encode(['itemarray'=>$jsarr, 'lastitemhash'=>md5($itemorder . $current_intro_json)], 
            JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_INVALID_UTF8_IGNORE);
        exit;
    } else if (isset($_POST['addnew'])) {

    } 

	function removeGrpNames($order) {
		return preg_replace('/(\d+\|\d+)\|.*?~/', '$1~', $order);
	}

	if (!isset($_POST['order']) || !isset($_POST['text_order']) || !isset($_POST['lastitemhash'])) {
		echo "error: missing required values";
		exit;
    }
    if ($beentaken && removeGrpNames($rawitemorder) != removeGrpNames($_REQUEST['order'])) {
        echo 'error: '._('Students have started the assignment, and you cannot change questions or order after students have started; reload the page');
        exit;
    }
	$itemorder = str_replace('~',',',$rawitemorder);
	$curitems = array();
	foreach (explode(',',$itemorder) as $qid) {
		if (strpos($qid,'|')===false) {
			$curitems[] = $qid;
		}
	}

	if (($intro=json_decode($current_intro_json,true))!==null) { //is json intro
		$current_intro = $intro[0];
	} else {
		$current_intro = $current_intro_json; //it actually isn't JSON
	}
	$new_text_segments_json = json_decode($_REQUEST['text_order'],true);
	if ($new_text_segments_json === null) {
		echo 'Error: error in text segments.';
		exit;
	}
	if (count($new_text_segments_json)>0) {
		require_once "../includes/htmLawed.php";
		foreach ($new_text_segments_json as $k=>$seg) {
			$new_text_segments_json[$k]['text'] = myhtmlawed($seg['text']);
			if (isset($new_text_segments_json[$k]['pagetitle'])) {
				$new_text_segments_json[$k]['pagetitle'] = strip_tags($seg['pagetitle']);
			}
		}
		array_unshift($new_text_segments_json, $current_intro);
		$new_intro = json_encode($new_text_segments_json, JSON_INVALID_UTF8_IGNORE);
	} else {
		$new_intro = $current_intro;
	}

	// the same list sent again, because the answer to the first time was lost on the way, is no change by somebody else
	if (md5($rawitemorder . $current_intro_json) !== $_POST['lastitemhash'] &&
		((string) $rawitemorder !== (string) $_POST['order'] || (string) $current_intro_json !== (string) $new_intro)) {
		echo 'error: ', _('The questions were changed in another window. Reload the page and try again.');
		exit;
	}

	$submitted = $_REQUEST['order'];
	$submitted = str_replace('~',',',$submitted);
	$newitems = array();
	if ($submitted !== '') {
		foreach (explode(',',$submitted) as $qid) {
			if (strpos($qid,'|')===false) {
				$newitems[] = Sanitize::onlyInt($qid);
			}
		}
	}
	$toremove = array_diff($curitems,$newitems);
	if (!empty(array_diff($newitems, $curitems))) {
		// this would mean there's a qid in the itemorder that didn't previously exist
		echo "error: invalid item in order";
        exit;
	}

	if ($viddata != '') {
		$viddata = remapVidData($rawitemorder, $_REQUEST['order'], $viddata);
	}

	$DBH->beginTransaction();

	//update question point values
	$ptschanged = false;
	$stored = true;
	if (isset($_POST['pts'])) {
		$newpts = json_decode(Sanitize::onlyString($_POST['pts']), true);
        $newextracredit = json_decode(Sanitize::onlyString($_POST['extracredit'] ?? ''), true);
        if (is_array($newpts) && is_array($newextracredit)) {
			$upd_pts = $DBH->prepare("UPDATE imas_questions SET points=?,extracredit=? WHERE id=?");
			$stm = $DBH->prepare("SELECT id,points,extracredit FROM imas_questions WHERE assessmentid=?");
			$stm->execute(array($aid));
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				if (!isset($newpts['qn'.$row['id']]) || !isset($newextracredit['qn'.$row['id']])) {
					continue;  //shouldn't happen
				}
				if ($row['points'] != $newpts['qn'.$row['id']] || $row['extracredit'] != $newextracredit['qn'.$row['id']]) {
					$stored = $upd_pts->execute(array($newpts['qn'.$row['id']], $newextracredit['qn'.$row['id']], $row['id'])) && $stored;
					$ptschanged = true;
				}
			}
        }
	} else if (isset($_POST['extracredit'])) {
        $newextracredit = json_decode(Sanitize::onlyString($_POST['extracredit']), true);
        if (is_array($newextracredit)) {
			$upd_pts = $DBH->prepare("UPDATE imas_questions SET extracredit=? WHERE id=?");
			$stm = $DBH->prepare("SELECT id,extracredit FROM imas_questions WHERE assessmentid=?");
			$stm->execute(array($aid));
			while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
				if (!isset($newextracredit['qn'.$row['id']])) {
					continue;
				}
				if ($row['extracredit'] != $newextracredit['qn'.$row['id']]) {
					$stored = $upd_pts->execute(array($newextracredit['qn'.$row['id']], $row['id'])) && $stored;
					$ptschanged = true;
				}
			}
        }
    }

	//update drill display names
	if ($assessdisplaymethod == 'drill' && isset($_POST['dispnames'])) {
		$newdispnames = json_decode(Sanitize::onlyString($_POST['dispnames']), true);
		if (is_array($newdispnames)) {
			$drilljson = ($rawdrilljson != '') ? json_decode($rawdrilljson, true) : array();
			if (!is_array($drilljson)) { $drilljson = array(); }
			$dispnames = array();
			$stm = $DBH->prepare("SELECT id FROM imas_questions WHERE assessmentid=?");
			$stm->execute(array($aid));
			while ($qrow = $stm->fetch(PDO::FETCH_ASSOC)) {
				$qkey = 'qn' . $qrow['id'];
				if (!empty($newdispnames[$qkey])) {
					$dispnames[$qkey] = Sanitize::stripHtmlTags($newdispnames[$qkey]);
				}
			}
			$drilljson['dispnames'] = $dispnames;
			$upd_drilljson = $DBH->prepare("UPDATE imas_assessments SET drilljson=? WHERE id=? AND courseid=?");
			$stored = $upd_drilljson->execute(array(json_encode($drilljson), $aid, $cid)) && $stored;
		}
	}

	$qarr = array(':itemorder'=>$_REQUEST['order'], ':viddata'=>$viddata, ':intro'=>$new_intro, ':id'=>$aid, ':courseid'=>$cid);
	$query = "UPDATE imas_assessments SET itemorder=:itemorder,viddata=:viddata,intro=:intro";
	if (isset($_POST['defpts'])) {
		$defpoints = Sanitize::onlyInt($_POST['defpts']);
		$query .= ",defpoints=:defpts";
		$qarr[':defpts'] = $defpoints;
	}
	$query .= " WHERE id=:id AND courseid=:courseid";
	//store new itemorder
	$stm = $DBH->prepare($query);
	$stored = $stm->execute($qarr) && $stored;
	if ($stored && ($stm->rowCount()>0 || $ptschanged)) {
		//delete any removed questions
		if (count($toremove)>0) {
			$toremove = implode(',', array_map('intval', $toremove));
			$stm = $DBH->query("DELETE FROM imas_questions WHERE id IN ($toremove)");
		}
		//update points possible
		require_once "../includes/updateptsposs.php";
		updatePointsPossible($aid, $_REQUEST['order'], $defpoints);

		// Delete any teacher or tutor attempts on this assessment
		$query = 'DELETE iar FROM imas_assessment_records AS iar JOIN
			imas_teachers AS usr ON usr.userid=iar.userid AND usr.courseid=?
			WHERE iar.assessmentid=?';
		$stm = $DBH->prepare($query);
		$stm->execute(array($cid, $aid));
		$query = 'DELETE iar FROM imas_assessment_records AS iar JOIN
			imas_tutors AS usr ON usr.userid=iar.userid AND usr.courseid=?
			WHERE iar.assessmentid=?';
		$stm = $DBH->prepare($query);
		$stm->execute(array($cid, $aid));

        echo md5($_REQUEST['order'] . $new_intro);
		//echo "OK";
	} else if ($stored) {
		// only the drill display names changed, or everything was there already
		echo md5($_REQUEST['order'] . $new_intro);
	} else {
		$DBH->rollBack(); // all of it or nothing, so it can be sent again
		echo "error: not saved";
		exit;
	}
	$DBH->commit();

?>
