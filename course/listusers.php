<?php
//var_dump($_GET);
//var_dump($_POST);
//IMathAS:  Main course page
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once __DIR__ . '/../includes/lefthanddevauth.php';


/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (isset($_GET['secfilter'])) {
	$secfilter = Sanitize::onlyString($_GET['secfilter']);
	$_SESSION[$cid.'secfilter'] = $secfilter;
} else if (isset($_SESSION[$cid.'secfilter'])) {
	$secfilter = $_SESSION[$cid.'secfilter'];
} else {
	$secfilter = -1;
}
if (isset($_GET['rmode'])) {
	$rmode = Sanitize::onlyInt($_GET['rmode']);
	$_SESSION[$cid.'rmode'] = $rmode;
} else if (isset($_SESSION[$cid.'rmode'])) {
	$rmode = Sanitize::onlyInt($_SESSION[$cid.'rmode']);
} else {
	$rmode = 0;
}
$showemail = (($rmode&1)==1);
$showSID = (($rmode&2)==2);
$showpics = ($rmode>>2)&3; // 0 none, 1 small, 2 big

$overwriteBody = 0;
$body = "";
$pagetitle = "";
$placeinhead = "";
$hasInclude = 0;
$istutor = isset($tutorid);
$isteacher = isset($teacherid);
if (!isset($CFG['GEN']['allowinstraddstus'])) {
	$CFG['GEN']['allowinstraddstus'] = false;
}
if (!isset($CFG['GEN']['allowinstraddtutors'])) {
	$CFG['GEN']['allowinstraddtutors'] = true;
}
$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename ?? '')."</a> &gt; ";
}
if (!isset($teacherid)) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = _('You need to sign in as a teacher to access this page');
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING

	if (isset($_POST['posted']) && $_POST['posted']=="Unenroll") {
		$_GET['action'] = "unenroll";
	}
	if (isset($_POST['posted']) && $_POST['posted']=="Lock") {
		$_GET['action'] = "lock";
	}
	if (isset($_POST['lockinstead'])) {
		$_GET['action'] = "lock";
		$_POST['tolock'] = $_POST['tounenroll'] ?? $_GET['uid'] ?? '';
	}

	if (isset($_GET['assigncode'])) {

		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Sections and codes')."\n";
		$pagetitle = _('Sections and codes');

		if (isset($_POST['submit'])) {
			$keys = array_keys($_POST['sec'] ?? []);
			foreach ($keys as $stuid) {
				if ($_POST['sec'][$stuid]=='') {
					$_POST['sec'][$stuid] = null;
			  }
				if ($_POST['code'][$stuid]=='') {
					$_POST['code'][$stuid] = null;
				}
            }
            require_once '../includes/setSectionGroups.php';
			foreach ($keys as $stuid) {
				$stm = $DBH->prepare("UPDATE imas_students SET section=:section,code=:code WHERE id=:id AND courseid=:courseid ");
                $stm->execute(array(':section'=>$_POST['sec'][$stuid], ':code'=>$_POST['code'][$stuid], ':id'=>$stuid, ':courseid'=>$cid));
                setSectionGroups($_POST['uid'][$stuid], $cid, $_POST['sec'][$stuid]);
			}
			require_once '../includes/validatesections.php';
			validateSections($cid);
			header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
			exit;

		} else {
			$query = "SELECT imas_students.id,imas_students.userid,imas_users.FirstName,imas_users.LastName,imas_students.section,imas_students.code ";
			$query .= "FROM imas_students,imas_users WHERE imas_students.courseid=:courseid AND imas_students.userid=imas_users.id ";
			$query .= "ORDER BY imas_users.LastName,imas_users.FirstName";
			$resultStudentList = $DBH->prepare($query);
			$resultStudentList->execute(array(':courseid'=>$cid));
		}
	} elseif (isset($_GET['enroll']) && ($myrights==100 || (isset($CFG['GEN']['allowinstraddbyusername']) && $CFG['GEN']['allowinstraddbyusername']==true))) {

		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Add students')."\n";
		$pagetitle = _('Add someone who has an account');

		if (isset($_POST['username'])) {
			$stm = $DBH->prepare("SELECT id FROM imas_users WHERE SID=:SID");
			$stm->execute(array(':SID'=>$_POST['username']));
			$row = $stm->fetch(PDO::FETCH_NUM);
			if ($row === false) {
				$overwriteBody = 1;
				$body = _("Error, username doesn't exist.") . " <a href=\"listusers.php?cid=$cid&enroll=student\">" . _('Try again') . "</a>\n";
				if ($CFG['GEN']['allowinstraddstus']) {
					$body .= ' ' . _('or') . " <a href=\"listusers.php?cid=$cid&newstu=new\">" . _('create and enroll a new student') . "</a>";
				}
			} else {
				$id = $row[0];
				$stm = $DBH->prepare("SELECT id FROM imas_teachers WHERE userid=:userid AND courseid=:courseid");
				$stm->execute(array(':userid'=>$id, ':courseid'=>$cid));
				if ($stm->fetch() !== false) {
					echo _("Teachers can't be enrolled as students - use Student View, or create a separate student account.");
					exit;
				}
				$stm = $DBH->prepare("SELECT id FROM imas_tutors WHERE userid=:userid AND courseid=:courseid");
				$stm->execute(array(':userid'=>$id, ':courseid'=>$cid));
				if ($stm->fetch() !== false) {
					echo _("Tutors can't be enrolled as students.");
					exit;
				}
				$stm = $DBH->prepare("SELECT id FROM imas_students WHERE userid=:userid AND courseid=:courseid");
				$stm->execute(array(':userid'=>$id, ':courseid'=>$cid));
				if ($stm->fetch() !== false) {
					echo _('This username is already enrolled in the class.');
					exit;
				}
				$stm = $DBH->prepare("SELECT deflatepass FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$cid));
				$row = $stm->fetch(PDO::FETCH_NUM);
				$deflatepass = $row[0];
				$query = "INSERT INTO imas_students (userid,courseid,latepass,section,code) ";
				$query .= "VALUES (:userid,:courseid,:latepass,:section,:code)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(":userid"=>$id,":courseid"=>$cid,":latepass"=>$deflatepass,
					":section"=>trim($_POST['section'])!=''?trim($_POST['section']):null,
					":code"=>trim($_POST['code'])!=''?trim($_POST['code']):null
					));
                require_once '../includes/setSectionGroups.php';
                setSectionGroups($id, $cid, $_POST['section']);
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
				exit;
			}

		}
	} elseif (isset($_GET['newstu']) && $CFG['GEN']['allowinstraddstus']) {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Add students')."\n";
		$pagetitle = _('Create an account for a student');
		$placeinhead = '<script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.min.js?v=122917"></script><script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.a11y.js?v=1"></script>';

		if (isset($_POST['SID'])) {
			require_once "../includes/newusercommon.php";
			$errors = checkNewUserValidation(array('SID','firstname','lastname','email','pw1'));
			if ($errors != '') {
				$overwriteBody = 1;
				$body = $errors . "<br/><a href=\"listusers.php?cid=$cid&newstu=new\">" . _('Try Again') . "</a>\n";
			} else {
				require_once "../includes/password.php";
				$pwhash = password_hash($_POST['pw1'], PASSWORD_DEFAULT);
				
				$query = "INSERT INTO imas_users (SID, password, rights, FirstName, LastName, email, msgnotify, forcepwreset) ";
				$query .= "VALUES (:SID, :password, :rights, :FirstName, :LastName, :email, :msgnotify, 1);";
				$stm = $DBH->prepare($query);
				$stm->execute(array(':SID'=>$_POST['SID'], ':password'=>$pwhash, ':rights'=>10,
					':FirstName'=>Sanitize::stripHtmlTags($_POST['firstname']),
					':LastName'=>Sanitize::stripHtmlTags($_POST['lastname']),
					':email'=>Sanitize::emailAddress($_POST['email']),
					':msgnotify'=>0));
				$newuserid = $DBH->lastInsertId();
				//$query = "INSERT INTO imas_students (userid,courseid) VALUES ($newuserid,'$cid')";
				$stm = $DBH->prepare("SELECT deflatepass FROM imas_courses WHERE id=:id");
				$stm->execute(array(':id'=>$cid));
				$row = $stm->fetch(PDO::FETCH_NUM);
				$deflatepass = $row[0];
				$query = "INSERT INTO imas_students (userid,courseid,latepass,section,code) ";
				$query .= "VALUES (:userid,:courseid,:latepass,:section,:code)";
				$stm = $DBH->prepare($query);
				$stm->execute(array(":userid"=>$newuserid,":courseid"=>$cid,":latepass"=>$deflatepass,
					":section"=>trim($_POST['section'])!=''?trim($_POST['section']):null,
					":code"=>trim($_POST['code'])!=''?trim($_POST['code']):null
					));
                require_once '../includes/setSectionGroups.php';
                setSectionGroups($newuserid, $cid, $_POST['section']);
				header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
				exit;
			}
		}
	} elseif (isset($_POST['posted']) && $_POST['posted']=="Copy Emails") {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Copy email addresses')."\n";
		$pagetitle = _('Copy email addresses');
		if (!empty($_POST['checked'])) {
			$ulist = implode(',', array_map('intval', $_POST['checked']));
			$query = "SELECT imas_users.FirstName,imas_users.LastName,imas_users.email ";
			$query .= "FROM imas_students JOIN imas_users ON imas_students.userid=imas_users.id WHERE imas_students.courseid=:courseid AND imas_users.id IN ($ulist) ";
			$query .= "ORDER BY imas_users.LastName,imas_users.FirstName";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':courseid'=>$cid));
			$stuemails = array();
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				$row[2] = str_replace('BOUNCED','',$row[2]);
				$name = $row[0] . ' ' . $row[1];
				$stuemails[] = '"'.Sanitize::encodeStringForDisplay(str_replace('"','',$name)) . '" ' . ' &lt;' . Sanitize::encodeStringForDisplay($row[2]) . '&gt;';
			}
			$stuemails = implode('; ',$stuemails);
		}

	} elseif (isset($_GET['chgstuinfo'])) {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Edit student')."\n";
		$pagetitle = _('Edit student');
		$placeinhead .= '<script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.min.js?v=122917"></script><script type="text/javascript" src="'.$staticroot.'/javascript/jquery.validate.a11y.js?v=1"></script>';
		require_once "../includes/newusercommon.php";

		$uidToUpdate = Sanitize::onlyInt($_GET['uid']);

		if (isset($_POST['timelimitmult'])) {
			$msgout = '';
			$stm = $DBH->prepare("SELECT iu.* FROM imas_users AS iu JOIN imas_students AS istu ON istu.userid=iu.id WHERE istu.courseid=? AND istu.userid=?");
			$stm->execute([$cid, $uidToUpdate]);
			$olddata = $stm->fetch(PDO::FETCH_ASSOC);
			if ($olddata === false) {
				echo _('Invalid userid');
				exit;
			}
			$jsondata = json_decode($olddata['jsondata'], true);
			if (!is_array($jsondata)) {
				$jsondata = [];
			}
			$chglog = [];
			if ($olddata['rights'] < $myrights && isset($_POST['SID']) && (
				$_POST['SID'] != $olddata['SID'] || $_POST['firstname'] != $olddata['FirstName'] || $_POST['lastname'] != $olddata['LastName'] ||
				$_POST['email'] != $olddata['email'] || isset($_POST['doresetpw'])
			)) {
				if (checkFormatAgainstRegex($_POST['SID'], $loginformat) && $_POST['SID'] != $olddata['SID']) {
					$un = $_POST['SID'];
					$stm = $DBH->prepare("SELECT id FROM imas_users WHERE SID=:SID");
					$stm->execute(array(':SID'=>$un));
					if ($stm->fetch() !== false) {
						$updateusername = false;
					} else {
						$updateusername = true;
						$chglog['oldusername'] = $olddata['SID'];
					}
				} else {
					$updateusername = false;
				}
				
				if ($updateusername) {
					$msgout .= '<p>' . sprintf(_('Username changed to %s'), '<span class="pii-username">'.Sanitize::encodeStringForDisplay($un).'</span>') . '</p>';
				} else {
					$msgout .= '<p>' . _('Username left unchanged') . '</p>';
				}
				if ($_POST['firstname'] != $olddata['FirstName'] || $_POST['lastname'] != $olddata['LastName']) {
					$chglog['oldname'] = $olddata['LastName'] . ', ' . $olddata['FirstName'];
				}
				$query = "UPDATE imas_users SET FirstName=:FirstName,LastName=:LastName";

				$qarr = array(':FirstName'=>$_POST['firstname'], ':LastName'=>$_POST['lastname']);
				if ($updateusername) {
					$query .= ",SID=:SID";
					$qarr[':SID'] = $un;
				}
				if (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4}$/',$_POST['email']) ||
					(isset($CFG['acct']['emailFormat']) && !checkFormatAgainstRegex($_POST['email'], $CFG['acct']['emailFormat']))) {
					$msgout .= '<p>' . _('Invalid email address - left unchanged') . '</p>';
				} else {
					if ($_POST['email'] != $olddata['email']) {
						$chglog['oldemail'] = $olddata['email'];
					}
					$query .= ",email=:email";
					$qarr[':email'] = $_POST['email'];
				}
				if (isset($_POST['doresetpw'])) {
					if (isset($CFG['acct']['passwordFormat']) && !checkFormatAgainstRegex($_POST['pw1'], $CFG['acct']['passwordFormat'])) {
						$msgout .= '<p>' . _('Invalid password - left unchanged') . '</p>';
					} else {
						require_once "../includes/password.php";
						$newpw = password_hash($_POST['pw1'], PASSWORD_DEFAULT);
	
						$chglog['resetpw'] = 1;
						$query .= ",password=:password,forcepwreset=1";
						$qarr[':password'] = $newpw;
						$msgout .= '<p>' . _('Password updated') . '</p>';
					}
				}
				if (!empty($chglog)) {
					$query .= ',jsondata=:jsondata';
					$chglog['by'] = $userid;
					$jsondata['chglog'][time()] = $chglog;
					$qarr['jsondata'] = json_encode($jsondata);
				}
				
				$query .= " WHERE id=:id AND rights<:rights";
				$qarr[':id'] = $uidToUpdate;
				$qarr[':rights'] = $myrights;
				$stm = $DBH->prepare($query);
				$stm->execute($qarr);

			} else {
				$msgout = '<p>' . _('Username, name, email, and password left unchanged.') . '</p>';
			}
			$code = $_POST['code'];
			$section = $_POST['section'];
			if (trim($_POST['section'])==='') {
				$section = null;
			}
			if (trim($_POST['code'])==='') {
				$code = null;
			}
			if (isset($_POST['locked'])) {
				$locked = time();
			} else {
				$locked = 0;
			}
			if (isset($_POST['hidefromcourselist'])) {
				$hide = 1;
			} else {
				$hide = 0;
			}
			$timelimitmult = floatval($_POST['timelimitmult']);
			//echo $timelimitmult;
			if ($timelimitmult <= 0) {
				$timelimitmult = '1.0';
			}
			$latepassmult = floatval($_POST['latepassmult']);
			if ($latepassmult <= 0) {
				$latepassmult = '1.0';
			}
			$latepasses = intval($_POST['latepasses']);
			//echo $timelimitmult;

			if ($locked==0) {
				$stm = $DBH->prepare("UPDATE imas_students SET code=:code,section=:section,locked=:locked,timelimitmult=:timelimitmult,latepassmult=:latepassmult,hidefromcourselist=:hidefromcourselist,latepass=:latepass WHERE userid=:userid AND courseid=:courseid");
				$stm->execute(array(':code'=>$code, ':section'=>$section, ':locked'=>$locked, ':timelimitmult'=>$timelimitmult, ':latepassmult'=>$latepassmult, ':hidefromcourselist'=>$hide, ':latepass'=>$latepasses, ':userid'=>$uidToUpdate, ':courseid'=>$cid));
			} else {
				$stm = $DBH->prepare("UPDATE imas_students SET code=:code,section=:section,timelimitmult=:timelimitmult,latepassmult=:latepassmult,hidefromcourselist=:hidefromcourselist,latepass=:latepass WHERE userid=:userid AND courseid=:courseid");
				$stm->execute(array(':code'=>$code, ':section'=>$section, ':timelimitmult'=>$timelimitmult, ':latepassmult'=>$latepassmult, ':hidefromcourselist'=>$hide, ':latepass'=>$latepasses, ':userid'=>$uidToUpdate, ':courseid'=>$cid));
				$stm = $DBH->prepare("UPDATE imas_students SET locked=:locked WHERE userid=:userid AND courseid=:courseid AND locked=0");
				$stm->execute(array(':locked'=>$locked, ':userid'=>$uidToUpdate, ':courseid'=>$cid));
            }
            require_once '../includes/setSectionGroups.php';
            setSectionGroups($uidToUpdate, $cid, $section);
			require_once '../includes/validatesections.php';
			validateSections($cid);

			require_once '../includes/userpics.php';

			// $_FILES[]['tmp_name'] is not user provided. This is safe.
			if (is_uploaded_file($_FILES['stupic']['tmp_name'])) {
				processImage($_FILES['stupic'],Sanitize::onlyInt($uidToUpdate),200,200);
				processImage($_FILES['stupic'],'sm'.Sanitize::onlyInt($uidToUpdate),40,40);
				$chguserimg = 1;
			} else if (isset($_POST['removepic'])) {
				deletecoursefile('userimg_'.Sanitize::onlyInt($uidToUpdate).'.jpg');
				deletecoursefile('userimg_sm'.Sanitize::onlyInt($uidToUpdate).'.jpg');
				$chguserimg = 0;
			} else {
				$chguserimg = -1;
			}
			if ($chguserimg != -1) {
				$stm = $DBH->prepare("UPDATE imas_users SET hasuserimg=:chguserimg WHERE id=:id");
				$stm->execute(array(':id'=>$uidToUpdate, ':chguserimg'=>$chguserimg));
			}


			require_once "../header.php";
			echo '<div class="breadcrumb">'.$curBreadcrumb.'</div>';
			echo '<div id="headerlistusers" class="pagetitle"><h1>'.$pagetitle.'</h1></div>';
			echo "<p>" . _('Saved.') . " ";
			echo $msgout;
			echo "</p><p><a href=\"listusers.php?cid=$cid\">" . _('Back to Students') . "</a></p>";
			require_once "../footer.php";

			//header('Location: ' . $urlmode  . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . "/listusers.php?cid=$cid");
			exit;
		} else {
			$query = "SELECT imas_users.*,imas_students.code,imas_students.section,imas_students.locked,imas_students.timelimitmult,imas_students.latepassmult,imas_students.hidefromcourselist,imas_students.latepass FROM imas_users,imas_students ";
			$query .= "WHERE imas_users.id=imas_students.userid AND imas_users.id=:id AND imas_students.courseid=:courseid";
			$stm = $DBH->prepare($query);
			$stm->execute(array(':id'=>$uidToUpdate, ':courseid'=>$cid));
			$lineStudent = $stm->fetch(PDO::FETCH_ASSOC);

		}

	} elseif ((isset($_POST['posted']) && ($_POST['posted']=="E-mail" || $_POST['posted']=="Message"))|| isset($_GET['masssend']))  {
		$calledfrom='lu';
		$overwriteBody = 1;
		$fileToInclude = "masssend.php";
	} elseif ((isset($_POST['posted']) && $_POST['posted']=="Make Exception") || isset($_GET['massexception'])) {
		$calledfrom='lu';
		$overwriteBody = 1;
		$fileToInclude = "massexception.php";
	} elseif (isset($_GET['action']) && $_GET['action']=="unenroll" && !isset($CFG['GEN']['noInstrUnenroll'])){
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Confirm Change')."\n";
		$pagetitle = _('Unenroll students');
		$calledfrom='lu';
		$overwriteBody = 1;
		$fileToInclude = "unenroll.php";

	} elseif (isset($_GET['action']) && $_GET['action']=="lock") {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Confirm Change')."\n";
		$pagetitle = _('Lock students out');
		$calledfrom='lu';
		$overwriteBody = 1;
		$fileToInclude = "lockstu.php";
	} elseif (isset($_POST['posted']) && $_POST['posted']=="Unlock") {
		$calledfrom='lu';
		require_once('lockstu.php');
		exit;
	} elseif (isset($_POST['action']) && $_POST['action']=="lockone" && is_numeric($_POST['uid'])) {
		$now = time();
		$stm = $DBH->prepare("UPDATE imas_students SET locked=:locked WHERE courseid=:courseid AND userid=:userid");
		$stm->execute(array(':locked'=>$now, ':courseid'=>$cid, ':userid'=>$_POST['uid']));

		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
		exit;
	} elseif (isset($_POST['action']) && $_POST['action']=="unlockone" && is_numeric($_POST['uid'])) {
		$now = time();
		$stm = $DBH->prepare("UPDATE imas_students SET locked=0 WHERE courseid=:courseid AND userid=:userid");
		$stm->execute(array(':courseid'=>$cid, ':userid'=>$_POST['uid']));

		header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
		exit;
	} else if (isset($_POST['posted']) && $_POST['posted']=='maketutor' && !empty($_POST['checked'])) {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; "._('Add as tutor')."\n";
		$pagetitle = _('Add as tutor');

		// get stu info
		$stus = array_map('intval', $_POST['checked']);
		$ph = Sanitize::generateQueryPlaceholders($stus);
		$stm = $DBH->prepare("SELECT iu.FirstName,iu.LastName,iu.id FROM imas_users AS iu 
							  JOIN imas_students AS istu ON istu.userid=iu.id
							  WHERE iu.id IN ($ph) AND istu.courseid=?");
		$stm->execute(array_merge($stus, [$cid]));
		$stusToPromote = $stm->fetchAll(PDO::FETCH_ASSOC);

		// get section info
		$isdiag = false;
		$sections = array();
		//if diagnostic, then we'll use level-2 selectors in place of sections.  level-2 selector is recorded into the
		//imas_students.section field, so filter will act the same.
		$stm = $DBH->prepare("SELECT sel2name,sel2list FROM imas_diags WHERE cid=:cid");
		$stm->execute(array(':cid'=>$cid));
		$row = $stm->fetch(PDO::FETCH_NUM);
		if ($row !== false) {
			$isdiag = true;
			list($limitname,$sel2list) = $row;
			$sel2list = str_replace('~',';',$sel2list);
			$sections = array_unique(explode(';',$sel2list));
		}

		//if not diagnostic, we'll work off the sections
		if (!$isdiag) {
			$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE courseid=:courseid AND section IS NOT NULL");
			$stm->execute(array(':courseid'=>$cid));
			while ($row = $stm->fetch(PDO::FETCH_NUM)) {
				$sections[] = $row[0];
			}
			$limitname = "Section";

		}
		sort($sections);
	} else { //DEFAULT DATA MANIPULATION HERE

		$curBreadcrumb .= " "._('Students')."\n";
		$pagetitle = _('Students');
		$stm = $DBH->prepare("SELECT DISTINCT section FROM imas_students WHERE imas_students.courseid=:courseid AND imas_students.section IS NOT NULL ORDER BY section");
		$stm->execute(array(':courseid'=>$cid));
		$sectionrows = $stm->fetchAll(PDO::FETCH_NUM);
		if (count($sectionrows)>0) {
			$hassection = true;
			$sectionselect = "<select id=\"secfiltersel\" onchange=\"chgsecfilter()\"><option value=\"-1\" " ;
			if ($secfilter==-1) {$sectionselect .= 'selected=1';}
			$sectionselect .=  '>'._('All').'</option>';
			foreach ($sectionrows as $row) {
				$sectionselect .=  "<option value=\"" . Sanitize::encodeStringForDisplay($row[0]) . "\" ";
				if ($row[0]==$secfilter) {
					$sectionselect .=  'selected=1';
				}
				$sectionselect .=  ">". Sanitize::encodeStringForDisplay($row[0]) . "</option>";
			}
			$sectionselect .=  "</select>";
		} else {
			$hassection = false;
			$secfilter = -1; // a filter kept from when there were sections would hide everyone, with no way to change it
		}
		$stm = $DBH->prepare("SELECT count(id) FROM imas_students WHERE imas_students.courseid=:courseid AND imas_students.code IS NOT NULL");
		$stm->execute(array(':courseid'=>$cid));
		if ($stm->fetchColumn(0)>0) {
			$hascode = true;
		} else {
			$hascode = false;
		}

		if ($hassection) {
			$stm = $DBH->prepare("SELECT usersort FROM imas_gbscheme WHERE courseid=:courseid");
			$stm->execute(array(':courseid'=>$cid));
			$row = $stm->fetch(PDO::FETCH_NUM);
			$sectionsort = ($row[0]==0);
		} else {
			$sectionsort = false;
		}
		$haslatepasses = false;

		$query = "SELECT imas_students.id,imas_students.userid,imas_users.FirstName,imas_users.LastName,imas_users.email,imas_users.SID,imas_students.lastaccess,";
		$query .= "imas_students.section,imas_students.code,imas_students.locked,imas_users.hasuserimg,imas_students.timelimitmult,imas_students.latepassmult,imas_students.latepass ";
		$query .= "FROM imas_students,imas_users WHERE imas_students.courseid=:courseid AND imas_students.userid=imas_users.id ";
		if ($secfilter!=-1) {
			$query .= "AND imas_students.section=:section ";
		}
		if ($sectionsort) {
			$query .= "ORDER BY imas_students.section,imas_users.LastName,imas_users.FirstName";
		} else {
			$query .= "ORDER BY imas_users.LastName,imas_users.FirstName";
		}
		$resultDefaultUserList = $DBH->prepare($query);
		if ($secfilter!=-1) {
			$resultDefaultUserList->execute(array(':courseid'=>$cid, ':section'=>$secfilter));
		} else {
			$resultDefaultUserList->execute(array(':courseid'=>$cid));
		}
		$defaultUserList = array();
		$haspics = false;
		$numunlocked = 0;
		while ($line=$resultDefaultUserList->fetch(PDO::FETCH_ASSOC)) {
			$defaultUserList[] = $line;
			$haslatepasses = $haslatepasses || $line['latepass'] > 0;
			$haspics = $haspics || $line['hasuserimg'] == 1;
			$numunlocked += $line['locked'] > 0 ? 0 : 1;
		}
		$numstu = count($defaultUserList);
		$emptyclass = $numstu == 0 && $secfilter == -1;

		require_once "../includes/stemroster.php";
		$tally = $grades = $unsettled = [];
		if ($numstu > 0) {
			// the gradebook's own table gives the grade, so the two pages cannot disagree
			require_once "../includes/gbmode.php";
			$canviewall = true;
			$catfilter = -1;
			$hidelocked = 0;
			$isdiag = false;
			require_once "gbtable2.php";
			$grades = stemRosterGrades($cid);
			$tally = stemTally($cid);
			// a grade is not low yet while some of what it counts is not finished or not graded, as in the gradebook
			$unsettled = $togradeby = [];
			foreach (stemWaiting($cid) as $stemUids) {
				$unsettled += $stemUids;
				foreach (array_keys($stemUids) as $stemUid) {
					$togradeby[$stemUid] = 1 + ($togradeby[$stemUid] ?? 0);
				}
			}
			foreach (stemUnfinished($cid) as $stemUids) {
				$unsettled += $stemUids;
			}
			$pagetitle = sprintf(_('Students (%d)'), $numunlocked);
		}
		$showwork = count($grades) > 0 || count(array_filter(array_column($tally, 'late'))) > 0;
	}
} //END DATA MANIPULATION

//$pagetitle = "Student List";

/******* begin html output ********/
if (empty($fileToInclude)) {

$placeinhead .= "<script type=\"text/javascript\">";
$placeinhead .= 'function chgsecfilter() { ';
$placeinhead .= '       var sec = document.getElementById("secfiltersel").value; ';
$address = $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid";
$placeinhead .= "       var toopen = '$address&secfilter=' + encodeURIComponent(sec);\n";
$placeinhead .= "  	window.location = toopen; \n";
$placeinhead .= "}\n";
$placeinhead .= "</script>";
$placeinhead .= '<script type="text/javascript">
  function postRosterForm(uid,action) {
  	$("<form>", {method: "POST", action: $("#qform").attr("action")})
	  .append($("<input>", {name:"action", value:action, type:"hidden"}))
	  .append($("<input>", {name:"uid", value:uid, type:"hidden"}))
	  .appendTo("body").submit();
  }
  function postWithSelform(val) {
	$("#qform").append($("<input>", {name:"posted", value:val, type:"hidden"})).submit();
  }
  function copyemails() {
	var ids = [];
	$("#myTable input:checkbox:checked").each(function(i) {
		ids.push(this.value);
	});
	GB_show("'._('Emails').'","viewemails.php?cid="+cid+"&ids="+ids.join("-"),500,500);
  }
  </script>';

$stemTabPage = isset($defaultUserList);
if (!empty($emptyclass)) {
	require_once "../includes/newstudents.php";
	$stemFramed = stemInFrame(); // sends headers, so before the page starts
}
require_once "../header.php";
$curdir = rtrim(dirname(__FILE__), '/\\');
}
/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	if (strlen($body)<2) {
		require_once "./$fileToInclude";
	} else {
		echo $body;
	}
} else {
?>
	<div class=breadcrumb><?php echo $curBreadcrumb ?></div>
	<?php $stemAddByName = empty($_COOKIE['fromltimenu']) && !empty($CFG['GEN']['stem_add_students_by_name']); ?>
	<div id="headerlistusers" class="pagetitle stem-title-row"><h1><?php echo $pagetitle ?></h1>
		<?php if (isset($defaultUserList) && !$emptyclass) { ?><div class="stem-title-actions">
		<?php if ($stemAddByName) { ?>
			<a class="abutton primary" href="addstudents.php?cid=<?= $cid ?>"><?= _('Add students') ?></a>
		<?php } ?>
		<?= stemRosterMore($cid, $rmode, $loginprompt, $haspics) ?></div><?php } ?>
	</div>
<?php

	if (isset($_GET['assigncode'])) {
?>
	<form method=post action="listusers.php?cid=<?php echo $cid ?>&assigncode=1">
		<table class="gb stem-roster-codes">
        <caption class="sr-only"><?php echo _('Students'); ?></caption>
			<thead>
			<tr>
				<th><?php echo _('Name'); ?></th><th><?php echo _('Section'); ?></th><th><?php echo _('Code'); ?></th>
			</tr>
			</thead>
			<tbody>
<?php
		$i = 0;
		while ($line=$resultStudentList->fetch(PDO::FETCH_ASSOC)) {
			$i++;
?>
			<tr>
                <td><span class="pii-full-name" id="n<?php echo $i;?>"><?php echo Sanitize::encodeStringForDisplay($line['LastName']) . ", " . Sanitize::encodeStringForDisplay($line['FirstName']); ?></span>
                    <input type="hidden" name="uid[<?php echo Sanitize::onlyInt($line['id']); ?>]" value="<?php echo Sanitize::encodeStringForDisplay($line['userid']); ?>" />
                </td>
				<td><input type=text name="sec[<?php echo Sanitize::onlyInt($line['id']); ?>]" value="<?php echo Sanitize::encodeStringForDisplay($line['section']); ?>" aria-labelledby="n<?php echo $i;?>"/></td>
				<td><input type=text name="code[<?php echo Sanitize::onlyInt($line['id']); ?>]" value="<?php echo Sanitize::encodeStringForDisplay($line['code']); ?>" aria-labelledby="n<?php echo $i;?>"/></td>
			</tr>
<?php
		}
?>
			</tbody>
		</table>
		<button type=submit name=submit value=submit class="primary"><?php echo _('Save'); ?></button>
	</form>
<?php
	} elseif (isset($_GET['enroll']) && ($myrights==100 || (isset($CFG['GEN']['allowinstraddbyusername']) && $CFG['GEN']['allowinstraddbyusername']==true))) {
?>
	<form method=post action="listusers.php?enroll=student&cid=<?php echo $cid ?>">
		<span class=form><?php echo _('Username'); ?></span>
		<span class=formright><input type="text" class="pii-username" name="username"></span><br class=form>
		<span class=form><?php echo _('Section (optional)'); ?></span>
		<span class=formright><input type="text" name="section"></span><br class=form>
		<span class=form><?php echo _('Code (optional)'); ?></span>
		<span class=formright><input type="text" name="code"></span><br class=form>
		<div class=submit><input type="submit" value="<?php echo _('Add to the class'); ?>"></div>
	</form>
<?php
	} elseif (isset($_GET['newstu']) && $CFG['GEN']['allowinstraddstus']) {
?>

	<form method=post id=pageform class=limitaftervalidate action="listusers.php?cid=<?php echo $cid ?>&newstu=new">
	<span class=form><label for="SID"><?php echo $loginprompt;?>:</label></span> <input class="form pii-username" type=text size=12 id=SID name=SID><BR class=form>
	<span class=form><label for="pw1"><?php echo _('Password'); ?></label></span><input class="form pii-security" type=text size=20 id=pw1 name=pw1><BR class=form>
	<span class=form><label for="firstname"><?php echo _('First name'); ?></label></span> <input class="form pii-first-name" type=text size=20 id=firstname name=firstname><BR class=form>
	<span class=form><label for="lastname"><?php echo _('Last name'); ?></label></span> <input class="form pii-last-name" type=text size=20 id=lastname name=lastname><BR class=form>
	<span class=form><label for="email"><?php echo _('Email'); ?></label></span>  <input class="form pii-email" type=text size=60 id=email name=email><BR class=form>
	<span class=form><?php echo _('Section (optional)'); ?></span>
		<span class=formright><input type="text" name="section"></span><br class=form>
	<span class=form><?php echo _('Code (optional)'); ?></span>
		<span class=formright><input type="text" name="code"></span><br class=form>
	<div class=submit><input type=submit value="<?php echo _('Create and add'); ?>"></div>
	</form>

<?php
		require_once "../includes/newusercommon.php";
		showNewUserValidation("pageform");
	} elseif (isset($_POST['posted']) && $_POST['posted']=="Copy Emails") {
		if (empty($_POST['checked'])) {
			echo _('No student selected.') . " <a href=\"listusers.php?cid=$cid\">" . _('Try again') . "</a>";
		} else {
			echo '<textarea id="emails" rows="30" cols="60">'.Sanitize::encodeStringForDisplay($stuemails).'</textarea>';
			echo '<script type="text/javascript">addLoadEvent(function(){var el=document.getElementById("emails");el.focus();el.select();})</script>';
		}

	}elseif (isset($_GET['chgstuinfo'])) {
		if ($lineStudent['rights']<$myrights) {
			$disabled = '';
		} else {
			$disabled = 'disabled';
		}
?>
		<form enctype="multipart/form-data" id=pageform method=post action="listusers.php?cid=<?php echo $cid ?>&chgstuinfo=true&uid=<?php echo Sanitize::onlyInt($_GET['uid']) ?>" class="limitaftervalidate"/>
            <span class=form><label for="SID"><?php echo _('Username'); ?></label></span>
			<input <?php echo $disabled;?> class="form pii-username" type=text size=20 id=SID name=SID value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['SID']); ?>"/><br class=form>
			<span class=form><label for="firstname"><?php echo _('First name'); ?></label></span>
			<input <?php echo $disabled;?> class="form pii-first-name" type=text size=20 id=firstname name=firstname value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['FirstName']); ?>"/><br class=form>
			<span class=form><label for="lastname"><?php echo _('Last name'); ?></label></span>
			<input <?php echo $disabled;?> class="form pii-last-name" type=text size=20 id=lastname name=lastname value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['LastName']); ?>"/><BR class=form>
			<span class=form><label for="email"><?php echo _('Email'); ?></label></span>
			<input <?php echo $disabled;?> class="form pii-email" type=text size=60 id=email name=email value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['email']); ?>"/><BR class=form>
			<span class=form><label for="stupic"><?php echo _('Picture'); ?></label></span>
			<span class="formright">
			<?php
		if ($lineStudent['hasuserimg']==1) {
			if(isset($GLOBALS['CFG']['GEN']['AWSforcoursefiles']) && $GLOBALS['CFG']['GEN']['AWSforcoursefiles'] == true) {
				echo "<img class=\"pii-image\" src=\"{$urlmode}{$GLOBALS['AWSbucket']}.s3.amazonaws.com/cfiles/userimg_" . Sanitize::onlyInt($_GET['uid']) . ".jpg\" alt=\"" . _('User picture') . "\"/> <input type=\"checkbox\" name=\"removepic\" value=\"1\" /> " . _('Remove') . " ";
			} else {
				$curdir = rtrim(dirname(__FILE__), '/\\');
				$galleryPath = "$curdir/course/files/";
				echo "<img class=\"pii-image\" src=\"$imasroot/course/files/userimg_" . Sanitize::onlyInt($_GET['uid']) . ".jpg\" alt=\"" . _('User picture') . "\"/> <input type=\"checkbox\" name=\"removepic\" value=\"1\" /> " . _('Remove') . " ";
			}
		} else {
			echo _('No picture') . " ";
		}
		?>
			<br/><input type="file" name="stupic"/></span><br class="form" />
			<span class=form><?php echo _('Section (optional)'); ?></span>
			<span class=formright><input type="text" name="section" value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['section']); ?>"/></span><br class=form>
			<span class=form><?php echo _('Code (optional)'); ?></span>
			<span class=formright><input type="text" name="code" value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['code']); ?>"/></span><br class=form>
			<span class=form><?php echo _('Time limit multiplier'); ?></span>
			<span class=formright><input type="number" min="0.01" step="0.01" name="timelimitmult" value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['timelimitmult']); ?>"/></span><br class=form>
			<span class=form><?php echo _('LatePass time multiplier'); ?></span>
			<span class=formright><input type="number" min="0.01" step="0.01" name="latepassmult" value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['latepassmult']); ?>"/></span><br class=form>
			<span class=form><?php echo _('LatePasses'); ?></span>
			<span class=formright><input type="number" min="0" name="latepasses" value="<?php echo Sanitize::encodeStringForDisplay($lineStudent['latepass']); ?>"/></span><br class=form>
			<span class=form><?php echo _('Lock out of the class'); ?></span>
			<span class=formright><input type="checkbox" name="locked" value="1" <?php if ($lineStudent['locked']>0) {echo ' checked="checked" ';} ?>/></span><br class=form>
			<span class="form"><?php echo _('The student hid this class from their list'); ?></span>
			<span class="formright"><input type="checkbox" name="hidefromcourselist" value="1" <?php if ($lineStudent['hidefromcourselist']>0) {echo ' checked="checked" ';} ?>/></span><br class=form>
			<span class=form><label for="doresetpw"><?php echo _('Reset password'); ?></label></span>
			<span class=formright>
				<input <?php echo $disabled;?> type=checkbox name="doresetpw" id="doresetpw" value="1" onclick="$('#newpwwrap').toggle(this.checked)" />
				<span id="newpwwrap" style="display:none"><label for="pw1"><?php echo _('New password for now'); ?></label>
				<input type=text size=20 name="pw1" id="pw1" /></span>
			</span><br class=form />
			<div class=submit><input type=submit value="<?php echo _('Save'); ?>"></div>
		</form>

<?php
		$requiredrules = array(
            'pw1'=>'{depends: function(element) {return $("#doresetpw").is(":checked")}}',
            'email' => 'function(el) { return $("#SID").val().substring(0,4) != "lti-" }'
        );
		require_once "../includes/newusercommon.php";
		showNewUserValidation("pageform", array(), $requiredrules, array('originalSID'=>$lineStudent['SID']));
	} else if (isset($_POST['posted']) && $_POST['posted']=='maketutor' && count($_POST['checked'])> 0) {
		echo '<form enctype="multipart/form-data" id=pageform method=post action="managetutors.php?cid='.$cid.'">';

		echo '<p class=noticetext style="font-size:150%">'._('Warning').'</p>';
		echo '<p>'._('A tutor is not a student in the same class. Making these students tutors ');
		echo '<span class="noticetext">'._('deletes all their work in it').'</span>'._(', with their scores. ');
		echo _('Check each student you still want to add.').'</p>';
		echo '<p>'._('Delete their work and make them tutors:').'</p>';

		echo '<table class="gb">
    		<caption class="sr-only">'._('Students to make tutors').'</caption>
			<thead>
				<tr>
					<th>'._('Add as tutor?').'</th>
					<th>'._('Name').'</th>
					<th>'._('Limit to').' '. Sanitize::encodeStringForDisplay($limitname). '</th>
				</tr>
			</thead>
			<tbody>';

		foreach ($stusToPromote as $k=>$u) {
			echo '<tr>';
			echo '<td><input type=checkbox name="promotetotutor[]" value="'.intval($u['id']).'" id="cb'.intval($k).'"></td>';
			echo '<td class="pii-full-name"><label id="n'.intval($k).'" for="cb'.intval($k).'">';
			echo Sanitize::encodeStringForDisplay($u['LastName'] . ', ' . $u['FirstName']);
			echo '</label></td>';
			echo '<td>';
			echo '<select name="section['.Sanitize::encodeStringForDisplay($u['id']).']" aria-labelledby="n'.intval($k).'">';
			echo '<option value="">'._('All').'</option>';
			foreach ($sections as $sec) {
				echo '<option value="'.Sanitize::encodeStringForDisplay($sec).'">'.Sanitize::encodeStringForDisplay($sec).'</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';

		echo '<p><button type=submit name=submit value=submit>'._('Add as tutor').'</button></p>';
		echo '</form>';
	} elseif ($emptyclass) {
		echo stemEmptyRoster($cid, $stemFramed);
	} else {
		$canMessage = stemMessageSetting($cid) < 4;
		// [heading, how it sorts, class, its name in a phone's Sort list, which end comes first there];
		// the row below follows the same order
		$columns = [];
		if ($showpics && $haspics) {
			$columns[] = ['<span class="sr-only">'._('Images').'</span>', 'false', 'stem-userimg'];
		}
		if ($hassection) {
			$columns[] = [_('Section'), '"S"', ''];
		}
		if ($hascode) {
			$columns[] = [_('Code'), '"S"', ''];
		}
		$columns[] = [_('Name').'<small class="stem-gb-sub">'._('by last name').'</small>', '"S"', 'stem-roster-name', _('Last name')];
		if ($showSID) {
			$columns[] = [Sanitize::encodeStringForDisplay($loginprompt), '"S"', ''];
		}
		if ($showemail) {
			$columns[] = [_('Email'), '"S"', ''];
		}
		if ($showwork) {
			$columns[] = [_('Grade').'<small class="stem-gb-sub">'._('so far').'</small>', '"N"', 'c', _('Lowest grade')];
			$columns[] = [_('Missing').'<small class="stem-gb-sub">'._('or unfinished').'</small>', '"N"', '', _('Most missing'), 'descending'];
		}
		$columns[] = [_('Last visit'), '"D"', '', _('Longest away')];
		if ($haslatepasses) {
			$columns[] = [_('LatePasses'), '"N"', 'c'];
		}
		if ($numstu != $numunlocked) {
			echo '<p class="stem-roster-locked">', sprintf(ngettext('and %d locked out of the class', 'and %d locked out of the class', $numstu - $numunlocked), $numstu - $numunlocked), '</p>';
		}
?>
	<script type="text/javascript" src="<?php echo $staticroot ?>/javascript/tablesorter.js?v=20261230"></script>
	<form id="qform" method=post action="listusers.php?cid=<?php echo $cid ?>">
		<div class="stem-roster-tools">
<?php
		if ($hassection) {
			echo '<label>'._('Section').' '.$sectionselect.'</label>';
		}
		// the same students, and the same words, as on the class page and the gradebook
		$help = $showwork ? array_column(stemNeedsHelp($cid), null, 'uid') : [];
		$help = array_intersect_key($help, array_column($defaultUserList, null, 'userid'));
		if (count($help) > 0) {
			echo '<label>'._('Show').' <select id="stem-roster-show"><option value="">'._('All students').'</option><option value="help">'
				.stemHelpCount(count($help)).'</option></select></label>';
		}
		if ($numstu > 0) {
			// on a phone the column headings are not shown: this list sorts, and the tick boxes wait behind "Select students" in More
			echo '<label class="stem-roster-phone">'._('Sort').' <select id="stem-roster-sort"></select></label>';
			echo '<button type="button" class="linkbutton stem-select-all" onclick="return chkAllNone(\'qform\',\'checked[]\',true)">'._('Select all students').'</button>';
		}
?>
		</div>
<?php
		if ($numstu == 0) {
			echo '<p>', _('No students match this section.'), '</p>';
		} else {
?>
	<?php if ($showwork) { ?>
	<p class="stem-roster-word stem-roster-context"><?= _('Grades so far') ?></p>
	<?php } ?>
	<div class="report-scroll stem-roster-table" role="region" tabindex="0" aria-label="<?= _('Students table') ?>">
	<table class="gb stem-roster" id=myTable>
	<caption class="sr-only"><?php echo _('Students'); ?></caption>
		<thead>
		<tr>
			<th class="stem-roster-tick"><input type="checkbox" id="stemtickall" aria-label="<?= _('Select all students') ?>" onclick="chkAllNone('qform','checked[]',this.checked)"></th>
<?php
			foreach ($columns as $column) {
				echo '<th', $column[2] === '' ? '' : ' class="'.$column[2].'"', isset($column[3]) ? ' data-sort-name="'.$column[3].'"' : '',
					isset($column[4]) ? ' data-sort-first="'.$column[4].'"' : '',
					!$hassection && $column[2] === 'stem-roster-name' ? ' aria-sort="ascending"' : '', '>', $column[0], '</th>';
			}
?>
			<th class="stem-roster-act"><span class="sr-only"><?= _('More') ?></span></th>
		</tr>
		</thead>
		<tbody>
<?php
			$phone = function ($words) { return '<span class="stem-roster-word">'.$words.'</span>'; }; // the headings are gone there
			$hasLowGrade = false;
			foreach ($defaultUserList as $line) {
				$uid = Sanitize::onlyInt($line['userid']);
				$fullname = Sanitize::encodeStringForDisplay($line['FirstName'].' '.$line['LastName']);
				$islocked = $line['locked'] > 0;
				$icons = '';
				if ($islocked) {
					$icons .= '<img src="'.$staticroot.'/img/lock.svg" width="12" height="12" alt="'._('Locked').'" title="'._('Locked').'" class="mida"/>';
				}
				if ($line['timelimitmult']!=1 || $line['latepassmult']!=1) {
					$t = _('Has a time limit or LatePass length of their own');
					$icons .= '<img src="'.$staticroot.'/img/time.svg" width="12" height="12" alt="'.$t.'" title="'.$t.'" class="mida"/>';
				}
				if ($icons != '') {
					$icons = ' <a href="listusers.php?cid='.$cid.'&amp;chgstuinfo=true&amp;uid='.$uid.'">'.$icons.'</a>';
				}
				echo '<tr', $islocked ? ' class="stem-roster-out"' : '', '>';
				echo '<td class="stem-roster-tick"><label><input type=checkbox name="checked[]" id="userchk', $uid, '" value="', $uid, '" aria-label="',
					sprintf(_('Select %s'), $fullname), '"', $islocked ? ' class="locked"' : '', '></label></td>';
				if ($showpics && $haspics) {
					echo '<td class="stem-userimg">';
					if ($line['hasuserimg'] == 1) {
						$folder = !empty($CFG['GEN']['AWSforcoursefiles'])
							? $urlmode.$GLOBALS['AWSbucket'].'.s3.amazonaws.com/cfiles/' : $imasroot.'/course/files/';
						echo '<img class="pii-image" loading="lazy" src="', $folder, $showpics == 2 ? 'userimg_' : 'userimg_sm', $uid, '.jpg" alt="', _('User picture'), '">';
					}
					echo '</td>';
				}
				if ($hassection) {
					echo '<td>', Sanitize::encodeStringForDisplay($line['section'] ?? ''), '</td>';
				}
				if ($hascode) {
					echo '<td>', Sanitize::encodeStringForDisplay($line['code'] ?? ''), '</td>';
				}
				echo '<th scope=row class="stem-roster-name" data-sort="', Sanitize::encodeStringForDisplay($line['LastName'].', '.$line['FirstName']), '"><a href="gradebook.php?cid=', $cid, '&amp;stu=', $uid, '&amp;from=listusers">',
					stemNameByLast($line['LastName'].', '.$line['FirstName']), '</a>', $icons, isset($help[$uid]) ? ' <span class="stem-help-mark">'._('may need help').'</span>' : '', '</th>';
				if ($showSID) {
					echo '<td><span class="pii-username">', Sanitize::encodeStringForDisplay($line['SID']), '</span></td>';
				}
				if ($showemail) {
					echo '<td><span class="pii-email">', Sanitize::encodeStringForDisplay(str_replace('BOUNCED', '', $line['email'])), '</span></td>';
				}
				$late = $tally[$uid]['late'] ?? [];
				if ($showwork) {
					// "Missing" means what it does in "may need help" and the gradebook: past due with nothing turned in
					$begun = $tally[$uid]['begun'] ?? 0;
					$missing = count($late) - $begun;
					$words = [];
					if ($missing > 0) {
						$words[] = '<strong class="stem-missing">'.sprintf(_('%d missing'), $missing).'</strong>';
					}
					if ($begun > 0) {
						$words[] = sprintf(_('%d not finished'), $begun);
					}
					$grade = $grades[$uid] ?? null;
					$low = $grade !== null && $grade[0] < .6 * $grade[1] && empty($unsettled[$uid]);
					$hasLowGrade = $hasLowGrade || $low;
					echo '<td class="c stem-roster-grade', $grade === null ? ' stem-roster-none' : ($low ? ' stem-low' : ''), '" data-sort="', $grade === null ? -1 : 100 * $grade[0] / $grade[1], '">',
						$grade === null ? '–' : stemPercent($grade[0], $grade[1]).(!empty($togradeby[$uid]) ? ' <small class="stem-note">'.sprintf(_('%d to grade'), $togradeby[$uid]).'</small>' : ''), '</td>';
					echo '<td class="', $words ? '' : 'stem-roster-none', '" data-sort="', $missing + $begun / 100, '">',
						$words ? implode(', ', $words) : ($islocked ? '–<span class="sr-only"> '._('locked out').'</span>' : _('None')), '</td>';
				}
				echo '<td data-sort="', Sanitize::onlyInt($line['lastaccess']), '">';
				echo $phone(_('Visited').' '), $line['lastaccess'] > 0 ? stemDaysAgo($line['lastaccess']) : _('never');
				echo '</td>';
				if ($haslatepasses) {
					echo '<td class="c">', Sanitize::onlyInt($line['latepass']), $phone(' '._('LatePasses')), '</td>';
				}
				echo '<td class="stem-roster-act">', stemRosterMenu($cid, $line, $canMessage, $late), '</td></tr>', "\n";
			}
?>
		</tbody>
	</table>
	</div>
	<?= $showwork && !empty($hasLowGrade) ? stemScoreKey(_('below 60% with no work in progress or waiting for a grade')) : '' ?>
	<p class="stem-quiet stem-card-replacement">
		<span class="stem-wide-only"><?= _('For new sign-in cards, select students using the checkboxes beside their names.') ?></span>
		<span class="stem-phone-only"><?= _('For new sign-in cards, choose Select students in the page menu (⋯), then select names.') ?></span>
	</p>
	<?= stemRosterBar($cid, $canMessage, $numstu != $numunlocked) ?>
	<script type="text/javascript">
		initSortTable('myTable',Array(false,<?= implode(',', array_column($columns, 1)) ?>,false),false);
	</script>
	<script type="text/javascript" src="<?= $staticroot ?>/javascript/stem-roster.js?v=6"></script>
<?php
		}
?>
	</form>
<?php
	}
}

require_once "../footer.php";
?>
