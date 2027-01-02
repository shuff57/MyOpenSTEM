<?php

$isNewAssessment = !isset($_GET['id']);
if ($line['workcutoff'] == 0) {
    $workcutofftype = 'hr';
    $workcutoffval = 1;
} else if ($line['workcutoff'] < 120 && $line['workcutoff']%60 != 0) {
    $workcutofftype = 'min';
    $workcutoffval = $line['workcutoff'];
} else if ($line['workcutoff'] < 48*60 && $line['workcutoff']%1440 != 0) {
    $workcutofftype = 'hr';
    $workcutoffval = round($line['workcutoff']/60, 2);
} else {
    $workcutofftype = 'day';
    $workcutoffval = round($line['workcutoff']/1440, 2);
}
$vueData = array(
	'name' => $line['name'],
	'summary' => $line['summary'],
	'intro' => $line['intro'],
	'avail' => $line['avail'],
	'sdatetype' => ($startdate==0 || $isNewAssessment?'0':'sdate'),
	'startdate' => $startdate,
	'sdate' => date('Y-m-d', strtotime($sdate)),
	'stime' => date('H:i', strtotime($stime)),
	'edatetype' => ($enddate==2000000000?'2000000000':'edate'),
	'enddate' => $enddate,
	'edate' => date('Y-m-d', strtotime($edate)),
	'etime' => date('H:i', strtotime($etime)),
	'duetext' => $edate . ' ' . $etime,
	'datesbylti' => intval($line['date_by_lti']),
	'allowpractice' => $line['reviewdate']>0,
	'displaymethod' => ($line['displaymethod'] === 'drill') ? 'skip' : $line['displaymethod'],
	'subtype' => ($line['displaymethod'] === 'drill') ? 'drill' : $line['submitby'],
	'drillstyle' => $line['drilljson']['style'],
	'drilln' => $line['drilljson']['n'],
	'defregens' => $line['defregens'],
	'defregenpenalty' => $defregenpenalty,
	'defregenpenaltyaftern' => $defregenpenalty_aftern,
	'keepscore' => $line['keepscore'],
	'retakewait' => $line['retakewait'],
	'defattempts' => $line['defattempts'],
	'defattemptpenalty' => $defattemptpenalty,
	'defattemptpenaltyaftern' => $defattemptpenalty_aftern,
	'showscores' => $line['showscores'],
	'showans' => $line['showans'],
	'viewingb' => $line['viewingb'],
	'scoresingb' => $line['scoresingb'],
	'ansingb' => $line['ansingb'],
	'gbcategory' => $line['gbcategory'],
	'gbcatOptions' => $gbcats,
	'caltag' => ($line['caltag'] === 'use_name' ? '?' : $line['caltag']),
	'caltagradio' => ($line['caltag'] === 'use_name' ? 'usename' : 'usetext'),
	'shuffle' => ($line['shuffle']&(1+16+32)),
	'noprint' => ($line['noprint']&1) > 0,
    'lockforassess' => ($line['noprint']&2) > 0,
    'nodetailedsoln' => ($line['noprint']&4) > 0,
	'sameseed' => ($line['shuffle']&2) > 0,
	'samever' => ($line['shuffle']&4) > 0,
	'istutorial' => $line['istutorial'] > 0,
	'showcat' => $line['showcat'] > 0,
	'allowlate' => $line['allowlate']%10,
	'latepassafterdue' => $line['allowlate']>10,
	'dolpcutoff' => $line['LPcutoff']>0,
	'lpdate' => $lpdate,
	'lptime' => $lptime,
	'timelimit' => abs($line['timelimit'])>0 ? $timelimit : '',
	'allowovertime' => $line['overtime_grace'] > 0,
	'overtimegrace' => $line['overtime_grace'] > 0 ? round($line['overtime_grace']/60,3) : 5 ,
	'overtimepenalty' => $line['overtime_penalty'],
	'assmpassword' => $line['password'],
	'revealpw' => false,
	'showhints' => ($line['showhints']&1) > 0,
    'showwork' => ($line['showwork']&3),
    'showworktype' => ($line['showwork']&4),
	'showworkonebox' => ($line['showwork']&8),
    'doworkcutoff' => ($line['workcutoff'] > 0),
    'workcutofftype' => $workcutofftype,
    'workcutoffval' => $workcutoffval,
	'showextrefs' => ($line['showhints']&2) > 0,
    'showwrittenex' => ($line['showhints']&4) > 0,
	'msgtoinstr' => $line['msgtoinstr'] > 0,
	'doposttoforum' => $line['posttoforum'] > 0,
	'posttoforum' => $line['posttoforum']>0 ? $line['posttoforum'] :
				((count($forums)>0) ? $forums[0]['value'] : 0),
	'forumOptions' => $forums,
	'extrefs' => $extrefs,
	'showtips' => ($line['showtips']==0 || $line['showtips']==2) ? $line['showtips'] : 2,
	'cntingb' => $line['cntingb'],
	'minscore' => $line['minscore'],
	'minscoretype' => $minscoretype,
	'usedeffb' => $usedeffb,
	'deffb' => $deffb,
	'allowinstraddtutors' => (!isset($CFG['GEN']['allowinstraddtutors']) || $CFG['GEN']['allowinstraddtutors']==true),
	'tutoredit' => $line['tutoredit'],
	'exceptionpenalty' => $line['exceptionpenalty'],
	'exceptionpenaltytype' => ($line['exceptionpenaltyinterval'] > 0) ? 'increasing' : 'fixed',
	'exceptionpenaltyinterval' => ($line['exceptionpenaltyinterval'] > 0) ? $line['exceptionpenaltyinterval'] : 24,
	'earlybonus' => ($line['earlybonus'] % 100),
	'earlybonushrs' => max(1,floor($line['earlybonus'] / 100)),
	'defoutcome' => $line['defoutcome'],
	'outcomeOptions' => $outcomeOptions,
	'isgroup' => $line['isgroup'],
	'groupmax' => ($line['groupmax'] > 1) ? $line['groupmax'] : 6,
	'canchangegroup' => !($taken && $line['isgroup']>0),
	'groupsetid' => $line['groupsetid'],
	'groupOptions' => $groupOptions,
	'reqscoreshowtype' => $reqscoredisptype,
	'reqscorearr' => $line['reqscorejson'],
	'reqscoreandor' => $reqscoreandor,
	'reqscoreOptions' => $otherAssessments,
	'copyfrom' => 0,
	'taken' => $taken,
	'showDisplayDialog' => false,
	'newAssessId' => ''
);

// skipmathrender class is needed to prevent katex parser from mangling
// Vue template
?>
<div id="app" class="skipmathrender" v-cloak>
	<?php
	// a new assignment starts with its name; one that is there already is opened to move its due date or to change who sees it
	ob_start(); ?>
	<label for=name class=form><?php echo _('Assignment name'); ?></label>
	<span class=formright>
		<input type=text size=30 name=name id=name v-model="name" required<?= $isNewAssessment ? ' placeholder="' . _('Week 1 practice') . '"' : '' ?>>
	</span><br class=form />
	<?php $nameField = ob_get_clean();
	ob_start();
	// each date with one tick box for having none: the boxes are blank while it is ticked, and filling one in unticks it
	?>
	<div class="stem-dates" v-show="datesbylti==0"<?= $isNewAssessment ? ' hidden' : '' ?>>
		<div role="group" aria-labelledby="untillabel">
			<span class=form><span id=untillabel><?php echo _('Due');?></span> <span class="stem-weekday" data-stem-weekday="edate"></span></span>
			<input type=hidden name="edatetype" :value="edatetype">
			<div class="stem-date-time">
				<input type=date name="edate" :value="edatetype=='edate' ? edate : ''" @input="pickDate('e', 'date', $event)" :required="edatetype=='edate' && datesbylti==0" aria-label="<?php echo _('Due date');?>">
				<input type=time name=etime :value="edatetype=='edate' ? etime : ''" @input="pickDate('e', 'time', $event)" :required="edatetype=='edate' && datesbylti==0" aria-label="<?php echo _('Due time');?>">
			</div>
			<label class="stem-choice"><input type=checkbox v-model="edatetype" true-value="2000000000" false-value="edate" /> <?php echo _('No due date');?></label>
		</div>
	</div>
	<div v-show="datesbylti>0">
		<span class=form><?php echo _('Due date');?></span>
		<span class=formright>
			<?php echo _('The course setting is enabled for dates to be set via LTI');?>.<br/>
			<span v-if="datesbylti==1">
				<?php echo _('Waiting for the LMS to send a date');?>
			</span>
			<span v-else-if="enddate == 2000000000">
				<?php echo _('Default due date set by LMS: No due date (individual student due dates may vary)');?>
			</span>
			<span v-else>
				<?php echo _('Default due date set by LMS');?>: {{ duetext }}
				<?php echo _('(individual student due dates may vary)');?>
			</span>
		</span><br class=form />
	</div>

	<label class="stem-choice" v-show="edatetype=='edate' || datesbylti>0">
		<input type=checkbox name="allowpractice" value="true" v-model="allowpractice"/>
		<?php echo _('Keep it open for practice after the due date. Practice doesn’t change grades.');?>
	</label>
	<?php if (!empty($taken)) { ?>
	<span class="stem-field-note" v-show="datesbylti==0"><?= _('Students have started. Their work and scores are kept when you move the dates.') ?></span>
	<?php } ?>
	<?php $dueField = ob_get_clean();
	ob_start(); ?>
	<div class="stem-dates" v-show="datesbylti==0">
		<div role="group" aria-labelledby="afterlabel">
			<span class=form><span id=afterlabel><?php echo _('Opens');?></span> <span class="stem-weekday" data-stem-weekday="sdate"></span></span>
			<input type=hidden name="sdatetype" :value="sdatetype">
			<div class="stem-date-time">
				<input type=date name="sdate" :value="sdatetype=='0' ? '' : sdate" @input="pickDate('s', 'date', $event)" :required="sdatetype!='0' && datesbylti==0" aria-label="<?php echo _('Opening date');?>">
				<input type=time name=stime :value="sdatetype=='0' ? '' : stime" @input="pickDate('s', 'time', $event)" :required="sdatetype!='0' && datesbylti==0" aria-label="<?php echo _('Opening time');?>">
			</div>
			<label class="stem-choice"><input type=checkbox v-model="sdatetype" true-value="0" false-value="sdate" /> <?php echo _('Right away');?></label>
		</div>
	</div>
	<?php $opensField = ob_get_clean();
	echo $nameField, $isNewAssessment ? '' : $dueField . $opensField;
	?>

    <?php ob_start(); ?>
    <div v-show="copyfrom == 0">
			<label class="form" for="gbcategory">
				<?php echo _('Gradebook category');?>
			</label>
			<span class="formright">
				<select name="gbcategory" id="gbcategory" v-model="gbcategory">
					<option v-for="option in gbcatOptions" :value="option.value" :key="option.value">
						{{ option.text }}
					</option>
				</select>
			</span><br class=form />
    </div>
    <?php $gradeCategoryField = ob_get_clean(); ?>

	<?php if ($isNewAssessment) { ?>
	<div v-if="copyfrom == 0" class="stem-types" role="radiogroup" aria-labelledby="quick-type-label">
		<span class="form" id="quick-type-label"><?php echo _('Type'); ?></span>
		<label v-for="type in types" :key="type.value"><input type="radio" v-model="subtype" :value="type.value">
			<span><strong>{{ type.name }}</strong> <span class="stem-type-note">{{ type.note }}</span> <span class="stem-type-note" v-if="type.more">{{ type.more }}</span></span></label>
	</div>
	<div role="status">
		<p v-if="copyfrom > 0" class="stem-field-note">
			<?= _('Type and grading settings come from') ?> <strong><bdi>{{ assessmentName(copyfrom) }}</bdi></strong>.
			<?= _('Change the source in More settings.') ?>
		</p>
	</div>
	<?= $gradeCategoryField ?>
	<div class="stem-takes" v-if="takesHere">
		<label class="form" for="defregens"><?php echo _('Times they can take it'); ?></label>
		<span class="formright"><input type="number" min="1" max="999" required id="defregens" name="defregens" v-model.number="defregens"></span><br class="form">
	</div>
	<?php if (!$vueData['datesbylti']) { ?>
	<span class="form"><label for="duedate"><?php echo _('Due'); ?></label> <span class="stem-weekday" data-stem-weekday="duedate" aria-live="polite"></span></span>
	<span class="formright stem-date-time">
		<input type="date" id="duedate" name="duedate" value="<?php echo date('Y-m-d', strtotime($edate)); ?>">
		<label for="duetime" class="sr-only"><?php echo _('Due time'); ?></label>
		<input type="time" id="duetime" name="duetime" value="<?php echo date('H:i', strtotime($etime)); ?>">
	</span><br class="form">
	<?php } ?>
    <details class="stem-assessment-advanced">
        <summary><?= _('More settings') ?></summary>
        <ul v-if="copyfrom == 0" class="stem-type-facts" aria-live="polite"><li v-for="fact in facts" :key="fact">{{ fact }}</li></ul>
        <p><button type="submit" name="quickdraft" value="studio" onclick="showinvalid(event)"><?php echo _('Create in assignment studio'); ?></button></p>
	<?php } ?>

	<?php if ($isNewAssessment) { echo $dueField, $opensField; } ?>

	<div<?= $isNewAssessment ? ' hidden' : '' ?>>
	<span class=form id=showlabel><?php echo _('Who can see it');?></span>
	<div class="formright stem-choices" role=radiogroup aria-labelledby=showlabel>
		<label><input type=radio name="avail" value="0" v-model="avail" @change="showVisibilityNote" /> <?php echo _('Only me');?></label>
		<label><input type=radio name="avail" value="1" v-model="avail" @change="showVisibilityNote" /> <?php echo _('Students, on these dates');?></label>
	</div>
	<?php if (!empty($taken)) { ?>
	<div aria-live="polite"><p v-if="avail == 0" ref="visibilityNote"<?= $line['avail'] > 0 ? ' id="stem-hiding" class="stem-why"' : '' ?>><?= $line['avail'] > 0
		? stemHidingWords($cid, (int) $_GET['id']) : _('Students have started. Their work and scores are kept, but they can’t open it.') ?></p>
	<?php if ($line['avail'] == 0) { ?>
		<p v-else-if="avail == 1" ref="visibilityNote" id="stem-showing" class="stem-why"><?= _('Saving shows the assignment again. Dates and access rules still apply.') ?></p>
	<?php } ?>
	</div>
	<?php } ?>
	</div>

	<?= $isNewAssessment ? '<div class="stem-assessment-rest">' : '<details class="stem-assessment-rest"><summary>' . _('More settings') . '</summary>' ?>
    <details class="stem-assessment-description">
        <summary><?= _('Summary and student instructions') ?></summary>
	<label for=summary><?php echo _('Summary');?></label><br/>
	<div class=editor>
		<textarea cols=50 rows=15 id=summary name=summary v-model="summary" style="width: 100%"></textarea>
	</div><br class=form />

	<label for=intro><?php echo _('Intro/Instructions');?></label><br/>
	<?php if (isset($introconvertmsg)) {echo $introconvertmsg;} ?>
	<div class=editor>
		<textarea cols=50 rows=20 id=intro name=intro v-model="intro" style="width: 100%"></textarea>
	</div><br class=form />
    </details>


	<?php if (!empty($taken)) { ?>
	<p><?= _('Because students have started, the choices here that would spoil their work are turned off. Clearing all student attempts turns them back on, and deletes what students have done.') ?></p>
	<p><a class="abutton stem-danger" href="addassessment2.php?cid=<?= $cid ?>&amp;id=<?= Sanitize::onlyInt($_GET['id']) ?>&amp;clearattempts=ask"><?= _('Clear all student attempts') ?></a></p>
	<?php } ?>
	<fieldset>
		<legend class="sr-only"><?php echo _('Assignment options');?></legend>
		<div v-if="reqscoreOptions.length > 0">
			<label class=form for="copyfrom">
				<?php echo _('Copy options from');?>
			</label>
			<span class=formright>
				<select name="copyfrom" id="copyfrom" v-model="copyfrom">
					<option value="0"><?php echo _('None - use settings below');?></option>
					<option v-for="option in reqscoreOptions" :value="option.value" :key="option.value">
						{{ option.text }}
					</option>
				</select>
				<span v-if="taken && copyfrom > 0" class="noticetext">
					<br/>
					<?php echo _('Warning: Changing settings after students have started may require converting their data, and lead to loss of data on earlier attempts. This will occur if converting between Homework-style and Quiz-style.');?>
				</span>
			</span><br class=form />
		</div>
		<div v-show="copyfrom > 0">
			<span class=form id=alsocopylabel>Also copy</span>
			<span class=formright role=group aria-labelledby=alsocopylabel>
				<label><input type=checkbox name="copysummary" value=1 /> <?php echo _('Summary');?></label><br/>
				<label><input type=checkbox name="copyinstr" value=1 /> <?php echo _('Intro/Instructions');?></label><br/>
				<label><input type=checkbox name="copydates" value=1 /> <?php echo _('Dates');?></label> <br/>
				<label><input type=checkbox name="copyendmsg" value=1 /> <?php echo _('Messages at the end');?></label>
			</span><br class=form />
		</div>
		<hr v-if="reqscoreOptions.length > 0" v-show="copyfrom == 0" />
		<?php // disabled while copying: nothing in it is read then, and a put-away field must not stop Save ?>
		<?php // except this one: copying group work that has no group set makes one only if a group set is sent ?>
		<input type="hidden" name="groupsetid" value="0" v-if="copyfrom > 0 && canchangegroup">
		<fieldset v-show="copyfrom == 0" :disabled="copyfrom > 0" style="border:0;background:none;margin:0;padding:0">
		<div>
			<button type="button" class="linkbutton" onclick="setAssessmentSections(true)"><?php echo _('Open all');?></button>&nbsp;
			<button type="button" class="linkbutton" onclick="setAssessmentSections(false)"><?php echo _('Close all');?></button>
		</div>
		<details class="stem-assessment-option"<?= $isNewAssessment ? ' open' : '' ?>>
			<summary><?= _('Display and attempts') ?></summary>
			<div class="stem-assessment-option-fields">
			<div v-show="subtype != 'drill'">
				<label class=form for="displaymethod"><?php echo _('Display style');?></label>
				<span class=formright>
					<select name="displaymethod" id=displaymethod v-model="displaymethod">
						<option value="skip"><?php echo _('One question at a time');?></option>
						<option value="full"><?php echo _('All questions at once, or in pages');?></option>
						<option value="video_cued"><?php echo _('Video Cued');?></option>
						<?php if (isset($CFG['GEN']['livepollserver'])) {
							echo '<option value="livepoll">',_('Live Poll'),'</option>';
						}?>
					</select>
					<a href="#" id="dispdetails" @click.prevent="doShowDisplayDialog"><?php echo _('Details');?></a>
				</span><br class=form />
			</div>

			<label class="form" for="subtype"><?php echo _('Submission type');?></label>
			<span class="formright">
				<select name="subtype" id="subtype" v-model="subtype">
					<option value="by_question"><?php echo _('Homework-style: new versions of individual questions');?></option>
					<option value="by_assessment"><?php echo _('Quiz-style: retake whole assessment with new versions');?></option>
					<option value="drill"><?php echo _('Drill style: practice questions until a goal is met');?></option>
				</select>
				<span v-if="taken" class="noticetext">
					<br/>
					<?php echo _('Warning: Changing this after students have started will require converting their data, and lead to loss of data on earlier attempts.');?>
				</span>
			</span><br class=form />

			<div v-if="subtype == 'drill'">
				<label class=form for="drillstyle"><?php echo _('Drill style');?></label>
				<span class=formright>
					<select name="drillstyle" id="drillstyle" v-model="drillstyle">
						<option value="time_maxcorrect"><?php echo _('Do as many correct as possible in N seconds');?></option>
						<option value="count_time"><?php echo _('Do N questions then stop. Record time');?></option>
						<option value="count_correct_time"><?php echo _('Do N questions correctly then stop. Record time');?></option>
						<option value="count_correct_attempts"><?php echo _('Do N questions correctly then stop. Record total attempts');?></option>
						<option value="streak_time"><?php echo _('Do N questions correctly in a row. Record time');?></option>
						<option value="streak_attempts"><?php echo _('Do N questions correctly in a row. Record total attempts');?></option>
					</select>
				</span><br class=form />

				<label class=form for="drilln">N=</label>
				<span class=formright>
					<input type=number min=1 max=1000 size=4 id="drilln"
						name="drilln" v-model.number="drilln" />
				</span><br class=form />
			</div>

			<div v-show="subtype != 'drill' && !(takesHere && defregens <= 1)">
				<span class=form><?php echo _('Versions');?></span>
				<span class=formright>

					<template v-if="!takesHere">
					<label for="defregens" v-show="subtype == 'by_question'">
						<?php echo _('Number of versions for each question');?>
					</label>
					<label for="defregens" v-show="subtype == 'by_assessment'">
						<?php echo _('Number of times assessment can be taken');?>:
					</label>
					<input type=number :min="subtype != 'drill' ? 1 : 0" max=999 size=3 id="defregens"
						name="defregens" v-model.number="defregens" :required="subtype != 'drill'" />
					</template>
					<span v-if="defregens > 1">
						<br v-if="!takesHere"/>
						<?php echo _('With a penalty of');?>
						<label><input type=number min=0 max=100 size=3 id="defregenpenalty"
							name="defregenpenalty" v-model.number="defregenpenalty" />%
						<?php echo _('per version');?></label>
						<span v-show="defregenpenalty>0">
							<?php echo _('after');?>
							<label><input type=number min=1 :max="Math.min(defregens,9)" size=3 id="defregenpenaltyaftern"
								name="defregenpenaltyaftern" v-model.number="defregenpenaltyaftern" />
							<?php echo _('full-credit versions');?></label>
						</span>
						<br/>
						<span v-if="subtype == 'by_assessment'">
							<label for="keepscore">
								<?php echo _('Score to keep');?>:
							</label>
							<select id="keepscore" name="keepscore" v-model="keepscore">
								<option value="best"><?php echo _('Best');?></option>
								<option value="last"><?php echo _('Last');?></option>
								<option value="average"><?php echo _('Average');?></option>
							</select>
							<br/>
							<label>
								<?php echo _('Require wait between retakes');?>:
								<input type=text id="retakewait" name="retakewait" v-model="retakewait" size="5" />
								<?php echo _('hours'); ?>
							</label>
						</span>
					</span>
				</span><br class=form />
			</div>


			<span class=form><?php echo _('Tries');?></span>
			<span class=formright>
				<label for="defattempts">
					<?php echo _('Number of tries on each version of a question');?>
				</label>
				<input type=number min=1 max=100 size=3 id="defattempts"
					name="defattempts" v-model.number="defattempts" required />
				<span v-if="defattempts>1">
					<br/>
					<?php echo _('With a penalty of');?>
					<label><input type=number min=0 max=100 size=3 id="defattemptpenalty"
						name="defattemptpenalty" v-model.number="defattemptpenalty" />%
					<?php echo _('per try');?></label>
					<span v-show="defattemptpenalty>0">
						<?php echo _('after');?>
						<label><input type=number min=1 :max="defattemptpenalty>0 ? Math.min(defattempts,9) : 9" size=3 id="defattemptpenaltyaftern"
							name="defattemptpenaltyaftern" v-model.number="defattemptpenaltyaftern" />
						<?php echo _('full-credit tries');?></label>
					</span>
				</span>
			</span><br class=form />

			<label class="form" for="showscores">
				<?php echo _('During assessment, show scores');?>
			</label>
			<span class="formright">
				<select name="showscores" id="showscores" v-model="showscores">
					<option v-for="option in showscoresOptions" :value="option.value" :key="option.value">
						{{ option.text }}
					</option>
				</select>
			</span><br class=form />

			<div v-show="showansOptions.length > 0">
				<label class="form" for="showans">
					<?php echo _('During assessment, show answers');?>
				</label>
				<span class="formright">
					<select name="showans" id="showans" v-model="showans">
						<option v-for="option in showansOptions" :value="option.value">
							{{ option.text }}
						</option>
					</select>
				</span><br class=form />
			</div>

			<label class="form" for="viewingb">
				<?php echo _('Students can view their work in the gradebook');?>
			</label>
			<span class="formright">
				<select name="viewingb" id="viewingb" v-model="viewingb">
					<option v-for="option in viewInGbOptions" :value="option.value" :key="option.value">
						{{ option.text }}
					</option>
				</select>
			</span><br class=form />

			<div v-show="scoresInGbOptions.length > 0">
				<label class="form" for="scoresingb">
					<?php echo _('Students can view their scores in the gradebook');?>
				</label>
				<span class="formright">
					<select name="scoresingb" id="scoresingb" v-model="scoresingb">
						<option v-for="option in scoresInGbOptions" :value="option.value" :key="option.value">
							{{ option.text }}
						</option>
					</select>
				</span><br class=form />
			</div>

			<div v-show="ansInGbOptions.length > 0">
				<label class="form" for="ansingb">
					<?php echo _('Students can view correct answers in the gradebook');?>
				</label>
				<span class="formright">
					<select name="ansingb" id="ansingb" v-model="ansingb">
						<option v-for="option in ansInGbOptions" :value="option.value" :key="option.value">
							{{ option.text }}
						</option>
					</select>
				</span><br class=form />
			</div>

			<?php if (!$isNewAssessment) { echo $gradeCategoryField; } ?>

		</div>
		</details>

		<details class="stem-assessment-option">
			<summary><?= _('Calendar, question order and printing') ?></summary>
			<div class="stem-assessment-option-fields">
			<label class="form" for="caltag"><?php echo _('Calendar icon');?></label>
			<span class="formright">
                <label><input name="caltagradio" type="radio" value="usetext" v-model="caltagradio"><?php echo _('Use text');?></label>
                 <input aria-label="<?php echo _('Calendar icon text');?>" v-show="caltagradio=='usetext'" name="caltag" id="caltag" v-model="caltag" type=text size=8  /> <br />
				<label><input name="caltagradio" type="radio" value="usename" v-model="caltagradio"><?php echo _('Use the assignment’s name');?></label>
			</span><br class="form" />

			<label class=form for="shuffle"><?php echo _('Shuffle item order');?></label>
			<span class=formright>
				<select name="shuffle" id="shuffle" v-model="shuffle">
					<option value="0"><?php echo _('No');?></option>
					<option value="1"><?php echo _('All');?></option>
                    <option value="16"><?php echo _('All but first');?></option>
                    <option value="32"><?php echo _('All but last');?></option>
                    <option value="48"><?php echo _('All but first and last');?></option>
				</select>
			</span><br class=form />

			<label class=form for="showwork"><?php echo _('Provide "show work" boxes');?></label>
			<span class=formright>
				<select name="showwork" id="showwork" v-model="showwork">
					<option value="0"><?php echo _('No');?></option>
					<option value="1"><?php echo _('During assessment');?></option>
					<option value="2"><?php echo _('After assessment');?></option>
					<option value="3"><?php echo _('During or after assessment');?></option>
                </select>
				<span>
                    <br>
                    <label for="showworktype"><?php echo _('Work entry type');?></label>
                    <select name="showworktype" id="showworktype" v-model="showworktype">
                        <option value="0"><?php echo _('Essay');?></option>
                        <option value="4"><?php echo _('File upload');?></option>
                    </select>
                </span>
				<span v-if="showwork > 0">
                    <br>
                    <label for="showworktype"><?php echo _('Work entry format');?></label>
                    <select name="showworkonebox" id="showworkonebox" v-model="showworkonebox">
                        <option value="0"><?php echo _('Separate entry for each question');?></option>
                        <option value="8"><?php echo _('One entry for the whole assessment');?></option>
                    </select>
                </span>
                <span>
                    <br>
                    <input type="checkbox" v-model="doworkcutoff" name="doworkcutoff" id="doworkcutoff" value="1"> 
                    <label for="doworkcutoff"><?php echo _('Add work cutoff') . '. ';  ?></label>
					<span v-if="showwork < 2" class="small"><?php echo _('(Only applies to individual questions with "show work after" enabled)');?></span>
                    <span v-if="doworkcutoff">
						<br/>
						<label for="workcutoffval"><?php echo _('Work must be added within:') . ' '; ?></label>
                        <input name="workcutoffval" id="workcutoffval" v-model="workcutoffval" style="width:5.5ch" 
                            type="number" min="0" :max="workcutofftype=='day'?45:1000"/>
                        <select name="workcutofftype" id="workcutofftype" v-model="workcutofftype" aria-label="<?php echo _('units for work added within time');?>">
                            <option value="min"><?php echo _('minutes');?></option>
                            <option value="hr"><?php echo _('hours');?></option>
                            <option value="day"><?php echo _('days');?></option>
                        </select>
                    </span>
                </span>
            </span><br class=form />

			<span class=form><?php echo _('Options');?></span>
			<span class=formright>
                <label v-if="subtype == 'by_assessment'">
					<input type="checkbox" value="2" name="lockforassess" v-model="lockforassess" />
					<?php echo _('Lock student out of the rest of the course until submitted');?>
                    <br/>
				</label>
				<label>
					<input type="checkbox" value="1" name="noprint" v-model="noprint" />
					<?php echo _('Make hard to print');?>
				</label>
				<br/>
				<label>
					<input type="checkbox" value="4" name="nodetailedsoln" v-model="nodetailedsoln" />
					<?php echo _('Don\'t show detailed solutions with answers during assessment');?>
				</label>
				<label v-show="subtype != 'by_question' || defregens==1">
					<br/>
					<input type="checkbox" value="2" name="sameseed" v-model="sameseed" />
					<?php echo _('All items same random seed');?>
				</label>
				<br/>
				<label>
					<input type="checkbox" value="4" name="samever" v-model="samever" />
					<?php echo _('All students same version of questions');?>
				</label>
				<br/>
				<label>
					<input type="checkbox" value="1" name="istutorial" v-model="istutorial" />
					<?php echo _('Suppress default score result display');?>
				</label>
				<br/>
				<label>
					<input type="checkbox" value="1" name="showcat" v-model="showcat" />
					<?php echo _('Show question categories in Question Details (if defined)');?>
				</label>
			</span><br class=form />
		</div>
		</details>

		<details class="stem-assessment-option">
			<summary><?= _('Time limits and access') ?></summary>
			<div class="stem-assessment-option-fields">
			<label for="allowlate" class=form><?php echo _('Allow use of LatePasses?');?></label>
			<span class=formright>
				<select name="allowlate" id="allowlate" v-model="allowlate">
					<option value="0"><?php echo _('None');?></option>
					<option value="1"><?php echo _('Unlimited');?></option>
					<option value="2"><?php echo _('Up to 1');?></option>
					<option value="3"><?php echo _('Up to 2');?></option>
					<option value="4"><?php echo _('Up to 3');?></option>
					<option value="5"><?php echo _('Up to 4');?></option>
					<option value="6"><?php echo _('Up to 5');?></option>
					<option value="7"><?php echo _('Up to 6');?></option>
					<option value="8"><?php echo _('Up to 7');?></option>
					<option value="9"><?php echo _('Up to 8');?></option>
				</select>
				<span v-show="allowlate > 0">
					<label>
						<input type="checkbox" name="latepassafterdue" v-model="latepassafterdue">
						<?php echo _('Allow LatePasses after due date');?>
					</label>
					<br/>
					<label>
						<input type="checkbox" name="dolpcutoff" value="1" v-model="dolpcutoff" />
						<?php echo _('Restrict by date');?>.
					</label>
					<span v-show="dolpcutoff">
						<?php echo _('No extensions past');?>
						<input type=text class=dateinput name="lpdate" v-model="lpdate" aria-label="<?php echo _('latepass cutoff date');?>">
						<button type="button" class="linkbutton" onClick="displayDatePicker('lpdate', this); return false"><img src="<?php echo $staticroot;?>/img/cal.svg" alt="Calendar"/></button>
						at <input type=text class=timeinput name=lptime v-model="lptime" aria-label="<?php echo _('latepass cutoff time');?>">
					</span>
				</span>
			</span><br class=form />

			<label for=timelimit class=form><?php echo _('Time limit');?></label>
			<span class=formright>
				<input type=text size=4 name=timelimit id=timelimit v-model="timelimit">
				<?php echo _('minutes (blank or 0 for none)');?>
				<span v-if="timelimit !== '' && timelimit > 0">
					<br/>
					<label>
						<input type="checkbox" name="allowovertime" v-model="allowovertime" />
						<?php echo _('Allow student to work past time limit');?>.
					</label>
					<span v-if="allowovertime">
						<?php echo _('Grace period of');?>
						<input type="text" size="3" name="overtimegrace" v-model="overtimegrace" />
						<?php echo _('minutes with a penalty of');?>
						<input type="text" size="2" name="overtimepenalty" v-model="overtimepenalty" />%
					</span>
				</span>
			</span><br class=form />

			<label class=form for=assmpassword><?php echo _('Require password (blank for none)');?></label>
			<span class=formright>
				<input :type="revealpw?'text':'password'" name="assmpassword"
					id="assmpassword" v-model="assmpassword" autocomplete="new-password">
				<a v-if="assmpassword != ''" href="#" @click.prevent="revealpw = !revealpw">
					{{ revealpw ? '<?php echo _('Hidden from students');?>' : '<?php echo _('Show');?>' }}
				</a>
			</span><br class=form />

			<label for="reqscoreshowtype" class=form><?php echo _('Show based on another assessment');?></label>
			<span class=formright>
				<select id="reqscoreshowtype" name="reqscoreshowtype" v-model="reqscoreshowtype">
					<option value="-1"><?php echo _('No prerequisite');?></option>
					<option value="0"><?php echo _('Show only after');?></option>
					<option value="1"><?php echo _('Show greyed until');?></option>
				</select>
				<span v-show="reqscoreshowtype > -1">
					<select id="reqscoreandor" name="reqscoreandor" v-model="reqscoreandor" aria-label="<?php echo _('prerequisite require all or one'); ?>">
						<option value="0"><?php echo _('All of these');?></option>
						<option value="1"><?php echo _('Any one of these');?></option>
					</select>
					<ul class="nomark">
						<li v-for="(ritem,index) in reqscorearr" :key="index">
							<input type="hidden" name="reqscoreaid[]" v-model="ritem[0]"/>
							<label>
								{{ assessmentName(ritem[0]) }}:
								<?php echo _('Score of');?>
								<input size=3 type="number" name="reqscore[]" v-model="ritem[1]" min="0" max="9999"/>
							</label>
							<select name="reqscorecalctype[]" v-model="ritem[2]" aria-label="<?php echo _('prerequisite score format');?>">
								<option value="0"><?php echo _('points');?></option>
								<option value="1"><?php echo _('percent');?></option>
							</select>
							<button class="slim" type="button" @click="reqscorearr.splice(index, 1)"><?php echo _('Remove');?></button>
						</li>
						<li>
							<select v-model="newAssessId" id="newAssessId">
								<option value=""><?php echo _('Add prerequisite');?>…</option>
								<option v-for="a in availableAssessmentsForPrereqs" :key="a.value" :value="a.value">
									{{ a.text }}
								</option>
							</select>
							<button type="button" 
								@click="reqscorearr.push([newAssessId, 1, 0]); newAssessId = ''" 
								:disabled="!newAssessId">
								<?php echo _('Add');?>
							</button>
						</li>
					</ul>
				</span>
			</span><br class=form />
		</div>
		</details>

		<details class="stem-assessment-option">
			<summary><?= _('Hints and student help') ?></summary>
			<div class="stem-assessment-option-fields">
			<span class=form><?php echo _('Hints and Videos');?></span>
			<span class=formright>
				<label>
					<input type="checkbox" name="showhints" value="1" v-model="showhints" />
					<?php echo _('Show hints when available?');?>
				</label>
				<br/>
				<label>
					<input type="checkbox" name="showextrefs" value="2" v-model="showextrefs" />
					<?php echo _('Show video/text buttons when available?');?>
				</label>
                <br/>
				<label>
					<input type="checkbox" name="showwrittenex" value="4" v-model="showwrittenex" />
					<?php echo _('Show written example buttons when available?');?>
				</label>
			</span><br class=form />

			<span class=form><?php echo _('"Ask question" links');?></span>
			<span class=formright>
				<label>
					<input type="checkbox" name="msgtoinstr" v-model="msgtoinstr"/>
					<?php echo _('Show "Message teacher about this question" links');?>
				</label>
				<br/>
				<label>
                    <input type="checkbox" name="doposttoforum" v-model="doposttoforum" 
                        :disabled="forumOptions.length == 0"/>
                    <?php echo _('Show "Post this question to forum" links');?>
                    <span v-if="forumOptions.length == 0" class="small">
                        <?php echo _('(Create a forum first to enable this)'); ?>
                    </span>
				</label>
			 	<span v-show="doposttoforum">
					<label for=posttoforum><?php echo _('to forum');?></label>
					<select name="posttoforum" id="posttoforum" v-model="posttoforum">
						<option v-for="option in forumOptions" :value="option.value" :key="option.value">
							{{ option.text }}
						</option>
					</select>
				</span>
			</span><br class=form>

			<span class=form><?php echo _('Assessment resource links');?></span>
			<span class=formright>
				<span v-for="(extref,index) in extrefs" :key="index">
					<label>
						<?php echo _('Label');?>:
						<input name="extreflabels[]" v-model="extref.label" size="10" />
					</label>
					<label>
						<?php echo _('Link');?>:
						<input type="url" name="extreflinks[]" v-model="extref.link" size="28" />
					</label>
					<button type="button" @click="extrefs.splice(index,1)">
						<?php echo _('Remove');?>
					</button>
					<br/>
				</span>
				<button type="button" @click="addExtref">
					<?php echo _('Add resource');?>
				</button>
			</span><br class=form>

			<label for="showtips" class=form><?php echo _('Show answer entry tips?');?></label>
			<span class=formright>
				<select name="showtips" id="showtips" v-model="showtips">
					<option value="0"><?php echo _('No');?></option>
					<option value="2"><?php echo _('Yes, under answerbox (strongly recommended)');?></option>
				</select>
			</span><br class=form />

		</div>
		</details>

		<details class="stem-assessment-option">
			<summary><?= _('Grading and feedback') ?></summary>
			<div class="stem-assessment-option-fields">
			<label for="cntingb" class=form><?php echo _('Count');?></label>
			<span class=formright>
				<select name="cntingb" id="cntingb" v-model="cntingb">
					<option value="1"><?php echo _('Count in Gradebook');?></option>
					<option value="0"><?php echo _('Don\'t count in grade total and hide from students');?></option>
					<option value="3"><?php echo _('Don\'t count in grade total');?></option>
					<option value="2"><?php echo _('Count as Extra Credit');?></option>
				</select>
			</span><br class=form />

			<label for="minscore" class=form><?php echo _('Minimum score to receive credit');?></label>
			<span class=formright>
				<input type=text size=4 name=minscore id=minscore v-model="minscore">
				<select name="minscoretype" v-model="minscoretype" aria-label="<?php echo _('Minimum score type');?>">
					<option value="0"><?php echo _('Points');?></option>
					<option value="1"><?php echo _('Percent');?></option>
				</select>
			</span><br class=form />

			<span class="form"><?php echo _('Default feedback text');?></span>
			<span class="formright">
				<label>
					<input type="checkbox" name="usedeffb" v-model="usedeffb">
					<?php echo _('Use default feedback text');?>
				</label>
				<span v-show="usedeffb">
					<br/>
					<label for=deffb><?php echo _('Text');?></label>:
					<textarea name="deffb" id="deffb" v-model="deffb" rows="4" cols="60"></textarea>
				</span>
			</span><br class="form" />

			<div v-if="allowinstraddtutors">
				<label for="tutoredit" class="form"><?php echo _('Tutors can');?></label>
				<span class="formright">
					<select name="tutoredit" id="tutoredit" v-model="tutoredit">
						<option value="2"><?php echo _('No Access');?></option>
						<option value="0"><?php echo _('View scores');?></option>
						<option value="1"><?php echo _('View and Edit Scores');?></option>
                        <option value="3"><?php echo _('See and change scores, and give more time');?></option>
					</select>
				</span><br class="form" />
			</div>

			<label for="exceptionpenaltytype" class=form>
				<?php echo _('Penalty for questions done while in exception/LatePass');?>
			</label>
			<span class=formright>
				<select name="exceptionpenaltytype" id="exceptionpenaltytype" v-model="exceptionpenaltytype">
					<option value="fixed"><?php echo _('Fixed');?></option>
					<option value="increasing"><?php echo _('Increasing');?></option>
				</select>
				<input type=number size=3 name="exceptionpenalty" id="exceptionpenalty" min=0 max=99
				 	v-model="exceptionpenalty" aria-label="<?php echo _('exception penalty percent');?>">%
				<span v-if="exceptionpenaltytype=='increasing'">
					<?php echo _('per');?>
					<input type=number size=3 name="exceptionpenaltyinterval" id="exceptionpenaltyinterval" min=1 max=9999
					 	v-model="exceptionpenaltyinterval"
						aria-label="<?php echo _('exception penalty hours per increment');?>"
					> <?php echo _('hours');?>
				</span>
			</span><br class=form />

			<label for="earlybonus" class=form>
				<?php echo _('Bonus for questions done early');?>
			</label>
			<span class=formright>
				<input type=number size=3 name="earlybonus" id="earlybonus" min=0 max=99
				 	v-model="earlybonus">% <label><?php echo _('for work done');?>
				<input type=number size=3 name="earlybonushrs" id="earlybonushrs" min=1 max=654
					v-model="earlybonushrs"> <?php echo _('hours before the due date'); ?></label>
			</span><br class=form />

			<label for="defoutcome" class="form"><?php echo _('Default outcome');?></label>
			<span class="formright">
				<select name="defoutcome" id="defoutcome" v-model="defoutcome">
					<option value="0"><?php echo _('No default outcome selected');?></option>
					<option v-for="option in outcomeOptions"
						:key="option.value"
						:value="option.value"
						:disabled="option.isgroup"
					>
						{{ option.text }}
					</option>
				</select>
			</span><br class=form />
		</div>
		</details>

		<details class="stem-assessment-option">
			<summary><?= _('Group work') ?></summary>
			<div class="stem-assessment-option-fields">

			<label for="isgroup" class=form><?php echo _('Group assessment');?></label>
			<span class=formright>
				<select id="isgroup" name="isgroup" v-model="isgroup">
					<option value="0"><?php echo _('Not a group assessment');?></option>
					<option value="2"><?php echo _('Students create their own groups');?></option>
					<option value="4"><?php echo _('Students create their own groups, same section');?></option>
					<option value="3"><?php echo _('Teacher created groups');?></option>
				</select>
			</span><br class="form" />

			<div v-show="isgroup>0">
				<label for="groupmax" class=form><?php echo _('Max group members');?></label>
				<span class=formright>
					<input type="number" size=3 min=2 max=999
					 	name="groupmax" id="groupmax" v-model="groupmax"/>
				</span><br class="form" />

				<label for="groupsetid" class="form"><?php echo _('Use group set');?></label>
				<span class=formright>
					<span v-if="!canchangegroup">
						<?php echo _('Cannot change group set after the assessment has started');?>
						<br/>
					</span>
					<select id="groupsetid" name="groupsetid" v-model="groupsetid"
						:disabled="!canchangegroup"
					>
						<option v-for="option in groupOptions"
						:value="option.value"
						:key="option.value"
						>
							{{ option.text }}
						</option>
					</select>
				</span><br class="form" />
			</div>
		</div>
		</details>
		</fieldset>
	</fieldset>
	<?= $isNewAssessment ? '</div>' : '</details>' ?>

	<?php if ($isNewAssessment) { ?>
    </details>
    <div class="stem-assessment-start stem-bottom-bar">
        <p><?= _('Only you can see this until you assign it.') ?></p>
        <button type="submit" name="quickdraft" value="1" class="primary" onclick="showinvalid(event)"><?= _('Next: pick questions') ?></button>
        <a class="stem-cancel" href="course.php?cid=<?= $cid ?>&amp;folder=0"><?= _('Cancel') ?></a>
    </div>
    <?php } ?>
	<div v-if="showDisplayDialog" class="fullwrap">
		<div class="dialog-overlay">
			<div class="dialog" role="dialog" aria-modal="true" aria-labelledby="dialoghdr">
	      <div class="pane-header flexrow">
	        <div style="flex-grow: 1" id="dialoghdr">
	          <?php echo _('Display Styles');?>
	        </div>
	        <button
	          type = "button"
	          class = "plain slim"
	          aria-label = "Close"
	          @click = "closeDisplayDialog"
						@keydown.tab.prevent
	        >
	          X
	        </button>
	      </div>
	      <div class="pane-body">
					<p><strong><?php echo _('One question at a time');?></strong>: <?php echo _('Students will see one question at a time, and can jump between them in any order'); ?></p>
					<p><strong><?php echo _('All questions at once, or in pages');?></strong>: <?php echo _('In this style,	students will typically see all the questions on the screen at once. If desired, you can break the questions into pages on the Questions page by clicking the +Text button and selecting the New Page option.'); ?></p>
					<p><strong><?php echo _('Video Cued');?></strong>: <?php echo _('In this style, the questions pop up automatically at specified times while watching a YouTube video. On the Questions page, after adding the questions to the assessment, click Define Video Cues to specify the video and times to display the	questions.'); ?></p>
					<?php if (isset($CFG['GEN']['livepollserver'])) { ?>
					<strong><?php echo _('LivePoll'); ?></strong>: <?php echo _('This is a clicker-style display, requiring students to be in the assessment at the same time as the teacher. The teacher opens a question for students to answer, and results can be viewed live as they are submitted.'); ?>
					</p>
					<?php } ?>
	      </div>
			</div>
    </div>
	</div>
</div>
<script type="text/javascript">
const { createApp } = Vue;
createApp({
  data: function() { return <?php echo json_encode($vueData, JSON_INVALID_UTF8_IGNORE); ?>;},
  computed: {
		// a new quiz has how often it can be taken right under its type, not in More settings
		takesHere: function() {
			return <?= $isNewAssessment ? 'true' : 'false' ?> && this.subtype == 'by_assessment' && this.copyfrom == 0;
		},
		// what a student does in each type; the numbers stand in More settings (facts). Drill practice is chosen there
		types: function() {
			// homework that gives new versions always shows scores as it goes (showscoresOptions)
			var checks = this.defregens > 1 || this.showscores != 'none';
			var tries = this.defattempts == 1 ? '<?php echo _('One try for each question.'); ?>'
				: '<?php echo _('%d tries for each question.'); ?>'.replace('%d', this.defattempts);
			var takes = this.defregens == 1 ? '<?php echo _('They can take it once.'); ?>'
				: '<?php echo _('They can take it up to %d times.'); ?>'.replace('%d', this.defregens);
			// The score to keep lives in More settings. Show the actual choice before the teacher picks a quiz.
			if (this.defregens > 1) {
				takes += ' ' + (this.keepscore === 'best' ? <?= json_encode(_('The best score counts.')) ?>
					: this.keepscore === 'average' ? <?= json_encode(_('The average score counts.')) ?>
					: <?= json_encode(_('The last score counts.')) ?>);
			}
			var types = [
				{ value: 'by_question', name: '<?php echo _('Homework'); ?>', note: checks ? '<?php echo _('Students check each answer as they go.'); ?>'
					: '<?php echo _('Students send in each answer as they go. They see no scores.'); ?>', more: tries },
				{ value: 'by_assessment', name: '<?php echo _('Quiz'); ?>', note: '<?php echo _('Students answer everything, then turn it in.'); ?>', more: takes },
			];
			if (this.subtype == 'drill') {
				types.push({ value: 'drill', name: '<?php echo _('Drill'); ?>', note: '<?php echo _('Questions keep coming until the student reaches the goal.'); ?>' });
			}
			return types;
		},
		// the numbers of the type that is picked, read from the settings it would be saved with
		facts: function() {
			if (this.subtype == 'drill') { return []; }
			var out = ['<?php echo _('Tries for each question:'); ?> ' + this.defattempts];
			if (this.subtype == 'by_assessment') {
				out.push('<?php echo _('Times they can take it:'); ?> ' + this.defregens);
			} else if (this.defregens > 1) {
				out.push('<?php echo _('New versions of each question:'); ?> ' + this.defregens);
			}
			out.push('<?php echo _('Scores shown:'); ?> ' + {
				during: '<?php echo _('after each try'); ?>',
				at_end: '<?php echo _('once they turn it in'); ?>',
				total: '<?php echo _('only a total, once they turn it in'); ?>',
				none: '<?php echo _('never'); ?>'
			}[this.showscores]);
			var asked = /^after_(\d+)$/.exec(this.showans);
			out.push('<?php echo _('Correct answer shown:'); ?> ' + (asked ? '<?php echo _('after try %d'); ?>'.replace('%d', asked[1]) : {
				never: '<?php echo _('never'); ?>',
				jump_to_answer: '<?php echo _('after the last try, or when they ask for it'); ?>',
				after_take: '<?php echo _('once they turn it in'); ?>'
			}[this.showans] || '<?php echo _('after the last try'); ?>'));
			return out;
		},
		showscoresOptions: function() {
			var during = {
				'value': 'during',
				'text': '<?php echo _('On each question immediately');?>'
			};
			var at_end = {
				'value': 'at_end',
				'text': '<?php echo _('At the end of the assessment');?>'
			};
			var total = {
				'value': 'total',
				'text': '<?php echo _('Total score only at the end');?>'
			};
			var none = {
				'value': 'none',
				'text': '<?php echo _('No scores at all');?>'
			};

			var out = [];
			if (this.defattempts == 1 && this.subtype != 'by_question') {
				// if we only have 1 try, and not HW mode, show all options
				out = [during, at_end, total, none];
			} else if ((this.subtype == 'by_question' && this.defregens>1) ||
			 	(this.defattempts > 1 && this.subtype != 'by_question')
			) {
				// if we're in HW mode, and allowing multiple versions, must show score immediately
				// likewise if in quiz mode and allow multiple tries
				out = [during];
			} else {
				// otherwise, give option of immediately (typical) or no scores shown
				out = [during, none];
			}
			if (!this.valueInOptions(out, this.showscores)) {
				this.showscores = out[0].value;
			}
			return out;
		},
		showansOptions: function() {
			//TODO: revisit after_take vs with_score

			var never = {
				'value': 'never',
				'text': '<?php echo _('Never');?>'
			};
			var with_score = {
				'value': 'with_score',
				'text': '<?php echo _('After the last try on a question');?>'
			};

			var out = [];
			if (this.showscores == 'during' && this.defattempts == 1) {
				// when showing scores immediately and 1 try
				out = [with_score, never];
			} else if (this.showscores == 'during' && this.defattempts > 1) {
				// when showing scores immediately and n tries
				out = [
					{
						'value': 'after_lastattempt',
						'text': '<?php echo _('After the last try on a question');?>'
					},
					{
						'value': 'jump_to_answer',
						'text': '<?php echo _('After the last try, or after pressing Show the answer');?>'
					},
					never
				];
				for (var i=1; i<Math.min(9,this.defattempts);i++) {
					out.push({
						'value': 'after_'+i,
						'text': i>1 ? '<?php echo _('After %d tries');?>'.replace(/%d/, i) :
													'<?php echo _('After 1 try');?>'
					});
				}
			} else if (this.showscores == 'at_end') {
				// for showing scores at end: after_attempt or never
				out = [
					{
						'value': 'after_take',
						'text': '<?php echo _('After the assessment version is submitted');?>'
					},
					never
				];
			}
			if (out.length === 0) {
				this.showans = 'never';
			} else if (!this.valueInOptions(out, this.showans)) {
				this.showans = out[0].value;
			}
			return out;
		},
		viewInGbOptions: function() {
			/*
			‘immediately’: Immediately - can always view it
			‘after_take’: After an assessment version is done
			‘after_due’: After it’s due
			‘never’: Never
			 */
			var out = [
				{
					'value': 'after_due',
					'text': '<?php echo _('After the due date');?>'
				},
                {
                    'value': 'after_lp',
                    'text': '<?php echo _('After Latepass period');?>'
                },
				{
					'value': 'immediately',
					'text': '<?php echo _('Immediately - they can always view it');?>'
				},
				{
					'value': 'never',
					'text': '<?php echo _('Never');?>'
				}
			];
			if (this.subtype == 'by_assessment') {
				out.unshift({
					'value': 'after_take',
					'text': '<?php echo _('After the assessment version is submitted');?>'
				})
			}
			if (!this.valueInOptions(out, this.viewingb)) {
				this.viewingb = out[0].value;
			}
			return out;
		},
		scoresInGbOptions: function() {
			/*
			‘immediately’: Immediately - can always view it
			‘after_take’: After an assessment version is done
			‘after_due’: After the due date
			‘never’: Never
			'manual': After manual release by instructor
			 */

			/*
			If showscores = 'during', then scores should show in GB immediately
				Unless Quiz-style, then after-take
			If showscores = 'at_end', then scores should show in GB after_take
			If showscores = 'total', then select 'after_take', 'after_due', or 'never' (?)
				What if we want to only allow viewing total, and NEVER see score details?
				Then GB would need to look at showscores as well as scoresingb
			If showscores = 'never', then select 'after_take', 'after_due', or 'never'
			 */

			var out = [
				{
					'value': 'after_due',
					'text': '<?php echo _('After the due date');?>'
				},
                {
                    'value': 'after_lp',
                    'text': '<?php echo _('After Latepass period');?>'
                },
				{
                    'value': 'manual',
                    'text': '<?php echo _('After manually released');?>'
                },
				{
					'value': 'never',
					'text': '<?php echo _('Never');?>'
				}
			];
			if (this.showscores !== 'during' && this.showscores !== 'at_end' &&
					this.subtype == 'by_assessment'
			) {
				out.unshift({
					'value': 'after_take',
					'text': '<?php echo _('After the assessment version is submitted');?>'
				});
			}

			if (this.showscores == 'during' && this.subtype == 'by_question') {
				out = [{
					'value': 'immediately',
					'text': '<?php echo _('Immediately');?>'
				}];
			} else if (this.showscores == 'at_end' ||
					(this.showscores == 'during' && this.subtype == 'by_assessment')
			) {
				out = [{
					'value': 'after_take',
					'text': '<?php echo _('After the assessment version is submitted');?>'
				}];
			}
			if (!this.valueInOptions(out, this.scoresingb)) {
				this.scoresingb = out[0].value;
			}
			return out;

		},
		ansInGbOptions: function() {
			/*
			‘after_attempt’: After an assessment version is done
			‘after_due’: After it’s due
			‘never’: Never
			 */
			if (this.viewingb == 'never') {
				this.ansingb = 'never';
 				return [];
 			} else {
 				var out = [
                    {
 						'value': 'after_lp',
 						'text': '<?php echo _('After Latepass period');?>'
 					},
 					{
 						'value': 'never',
 						'text': '<?php echo _('Never');?>'
 					}
 				];
				if (this.scoresingb === 'manual') {
					out.splice(1,0,{
 						'value': 'manual',
 						'text': '<?php echo _('After scores manually released');?>'
 					});
				}
                if (this.viewingb !== 'after_lp' && this.scoresingb !== 'after_lp') {
                    out.unshift({
 						'value': 'after_due',
 						'text': '<?php echo _('After the due date');?>'
 					});
                }
                 if ((this.viewingb === 'after_take' || this.viewingb === 'immediately') && 
                    this.subtype == 'by_assessment'
                 ) {
 					out.unshift({
 						'value': 'after_take',
 						'text': '<?php echo _('After the assessment version is submitted');?>'
 					});
 				}
				if (!this.valueInOptions(out, this.ansingb)) {
					this.ansingb = out[0].value;
				}
				return out;
 			}
		},
		availableAssessmentsForPrereqs() {
			const used = new Set(this.reqscorearr.map(p => p[0]));
			return this.reqscoreOptions.filter(a => !used.has(a.value));
		},
	},
	methods: {
		// Keep the change in student access visible above the save bar.
		showVisibilityNote: function() {
			this.$nextTick(() => {
				const note = this.$refs.visibilityNote;
				if (note) { note.scrollIntoView({ block: 'nearest' }); }
			});
		},
		// filling in a date or time means there is one, whatever the tick box said
		pickDate: function(which, part, e) {
			var blank = this[which + 'datetype'] != which + 'date';
			if (blank && e.target.value === '') { return; }
			this[which + 'datetype'] = which + 'date';
			this[which + part] = e.target.value;
		},
		valueInOptions: function(optArr, value) {
			var i;
			for (i in optArr) {
				if (optArr[i].value == value) {
					return true;
				}
			}
			return false;
		},
		addExtref: function() {
			this.extrefs.push({'label':'', 'link':''});
			this.extrefs = this.extrefs.slice();
		},
		doShowDisplayDialog: function() {
			this.showDisplayDialog = true;
			this.$nextTick(function() {
				$(".dialog .pane-header button").focus();
			});
			var self = this;
			$(document).on('keyup', function(e) {
				if (e.key == 'Escape') {
					self.closeDisplayDialog();
				}
			})
		},
		closeDisplayDialog: function() {
			this.showDisplayDialog = false;
			$("#dispdetails").focus();
		}, 
		assessmentName(id) {
			return this.reqscoreOptions.find(a => a.value == id)?.text ?? id;
		},
	}
}).mount('#app');
</script>
