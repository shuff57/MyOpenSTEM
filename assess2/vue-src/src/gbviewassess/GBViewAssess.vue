<template>
  <div id="app" role="main">
    <div v-if="!assessInfoLoaded">
      {{ $t('loading') }}
    </div>
    <div v-else :class="['gbmainview', { 'gb-top': !ownWork }]">
      <template v-if="!ownWork">
        <div class="pagetitle stem-title-row gb-head">
          <h1><span class="pii-full-name">{{ aData.userfullname }}</span></h1>
          <div v-if="(canEdit && waitingTotal > 1) || stepsStudents" class="stem-title-actions">
            <p v-if="canEdit && waitingTotal > 1" class="gb-left">
              {{ $t('gradebook-position', { done: waitingDone, total: waitingTotal }) }}
              <a v-if="nextWaiting" :href="waitingUrl">{{ $t('gradebook-see_all', { n: stillWaiting.length }) }}</a>
            </p>
            <div v-else class="stem-stu-switch">
              <component :is="aData.prevstu ? 'a' : 'button'" class="abutton secondary" v-bind="stepTo(aData.prevstu)">
                <span aria-hidden="true">‹</span> {{ $t('gradebook-previous') }}<span class="sr-only">{{ ' ' + $t('gradebook-student') }}</span>
              </component>
              <component :is="aData.nextstu ? 'a' : 'button'" class="abutton secondary" v-bind="stepTo(aData.nextstu)">
                {{ $t('gradebook-next_short') }}<span class="sr-only">{{ ' ' + $t('gradebook-student') }}</span> <span aria-hidden="true">›</span>
              </component>
            </div>
          </div>
        </div>
      </template>
      <template v-else>
        <!-- a student reading their own work: what it was, how they did, what the teacher said -->
        <h1>{{ aData.name }}</h1>
        <p class="gb-summary gb-yourscore">
          <strong v-if="aData.gbscore === 'N/A'">{{ $t('gradebook-avail_' + aData.scoresingb) }}</strong>
          <strong v-else-if="ungradedCount === 0 || Number(aData.gbscore) > 0">
            {{ $t(ungradedCount > 0 ? 'gradebook-score_so_far' : 'gradebook-your_score',
              { score: $score(aData.gbscore, aData.points_possible) }) }}
          </strong>
          <strong v-if="ungradedCount > 0" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
          <span v-if="rightCount !== null" class="gb-rightcount">
            {{ $t('gradebook-n_right', { n: rightCount, total: curQuestions.length }) }}.
            <a v-if="notRight.length === 1" :href="'#qwrap' + notRight[0]">{{ $t('gradebook-see_question', { n: notRight[0] }) }}</a>
            <template v-else-if="notRight.length > 1">
              {{ $t('gradebook-see_questions') }}
              <a v-for="n in notRight" :key="n" :href="'#qwrap' + n" :aria-label="$t('gradebook-see_question', { n: n })">{{ n }}</a>
            </template>
          </span>
        </p>
        <p v-if="aData.assess_excused" class="gb-summary">
          <strong>{{ $t('gradebook-assess_excused') }}</strong>
        </p>
        <gb-feedback
          v-if="assessFeedback !== ''"
          class="gb-teachersaid"
          qn="top"
          :label="$t('gradebook-teacher_said')"
          :show="true"
          :canedit="false"
          :value="assessFeedback"
        />
      </template>

      <p v-if="!ownWork" class="gb-summary">
        <strong>{{ aData.name }}</strong>
        <!-- with one question, its own heading already says so -->
        <strong v-if="ungradedCount > 0 && curQuestions.length > 1" class="gb-todo">{{ $t('gradebook-to_grade') }}</strong>
        <span>{{ turnedIn }}</span>
        <span v-if="!oneScore && (ungradedCount === 0 || Number(aData.gbscore) > 0)">
          <strong>{{ $score(aData.gbscore, aData.points_possible) }}</strong>
        </span>
        <span v-if="aData.assess_excused">{{ $t('gradebook-assess_excused') }}</span>
        <span v-if="rightCount !== null" class="gb-rightcount">
          {{ $t('gradebook-n_right', { n: rightCount, total: curQuestions.length }) }}.
          <a v-if="notRight.length === 1" :href="'#qwrap' + notRight[0]">{{ $t('gradebook-see_question', { n: notRight[0] }) }}</a>
          <template v-else-if="notRight.length > 1">
            {{ $t('gradebook-see_questions') }}
            <a v-for="n in notRight" :key="n" :href="'#qwrap' + n" :aria-label="$t('gradebook-see_question', { n: n })">{{ n }}</a>
          </template>
        </span>
      </p>

      <!-- a student reads their work first, so there this stands under the questions -->
      <Teleport defer :disabled="!ownWork" to="#gb-more-last">
      <details
        :class="['gb-more', { 'gb-more-top': !ownWork }]"
        ref="more"
        :open="openExtras || null"
        @toggle="showExtras = $event.target.open && !ownWork"
      >
      <summary v-if="ownWork">{{ $t('gradebook-details') }}</summary>
      <summary v-else><span class="stem-item-options" aria-hidden="true">⋯</span><span class="sr-only">{{ $t('gradebook-more') }}</span></summary>
      <div v-if="canEdit" class="gb-more-links">
        <button v-if="hasExit" type="button" class="linkbutton" @click="exit">
          {{ $t(fromWaiting ? 'gradebook-back_waiting' : 'gradebook-return') }}
        </button>
        <button v-if="aData.can_message" type="button" class="linkbutton" @click="msgStu">
          {{ $t('gradebook-msg_student') }}
        </button>
        <button v-if="viewFull" type="button" class="linkbutton" @click="revealGeneral">
          {{ $t('gradebook-add_general') }}
        </button>
      </div>
      <div>
        {{ $t('gradebook-started') }}: {{ startedString }}<br/>
        {{ $t('gradebook-lastchange') }}: {{ lastchangeString }}
        <span v-if="aData.timeontask > 0">
          <br/>
          {{ $t('gradebook-time_onscreen', {n: attemptCount}) }}:
          {{ totalTimeOnTask }}
        </span>
        <span v-if="aData.hasOwnProperty('timelimit_ext')">
          <br/>
          {{ $t('gradebook-'+ (aData.timelimit_ext > 0 ? 'has_timeext' : 'used_timeext'),
            {n: Math.abs(aData.timelimit_ext)}) }}
        </span>
        <span v-if="aData.multi_ip" class="noticetext">
          <br/>
          {{ $t('gradebook-multi_ip') }}
          <span v-if="aData.multi_ip.blocked > 0">
            {{ $t('gradebook-multi_ip_blocked', { n: aData.multi_ip.blocked }) }}
          </span>
        </span>
      </div>

      <div>
        {{ $t('gradebook-due')}}: {{ aData.enddate_disp }}
          <button
            v-if = "canEdit && aData.can_make_exception"
            type="button"
            class="slim"
            @click = "makeException"
          >
            {{ exceptionActionLabel }}
          </button>
        <span v-if="aData.hasOwnProperty('original_enddate')">
          <br/>
          {{ $t('gradebook-originally_due') }}:
            {{ aData.original_enddate_disp }}.
          {{ extensionString }}
        </span>
        <span v-if="aData.hasOwnProperty('attemptext')">
          <br/>
          {{ $t('gradebook-attemptext', {n: aData.attemptext}) }}
        </span>
      </div>

      <div v-if="canEdit && aData.latepass_status > 1">
        {{ latepassBlockMsg }}
        <button
          v-if="aData.latepass_status > 6"
          type="button"
          @click="clearLPblock"
        >
          {{ $t('gradebook-clear_latepass_block' )}}
        </button>
      </div>
      <!-- these change the score too, so they wait for a save on its way like the questions do -->
      <div :inert="isSaving || null">
        <strong>
          {{ $t('gradebook-gb_score') }}:
          <span v-if="aData.hasOwnProperty('scoreoverride') && canEdit">
            <input id="assessoverride" size=4
              :value = "aData.scoreoverride"
              @input = "setScoreOverride"
              @keyup.enter="submitForm"
            /> {{ $t('gradebook-out_of', { n: aData.points_possible }) }}
          </span>
          <span v-else-if="canEdit && ungradedCount > 0 && !(Number(aData.gbscore) > 0)">
            {{ $t('gradebook-to_grade') }}
          </span>
          <span v-else>
            <span v-if="!canEdit && aData.gbscore === 'N/A'">
              {{ $t('gradebook-avail_' + aData.scoresingb) }}
            </span>
            <span v-else>
              {{ $score(aData.gbscore, aData.points_possible) }}
            </span>
          </span>
        </strong>
        <strong v-if="!canEdit && ungradedCount > 0" class="gb-todo">{{ $t(ownWork ? 'gradebook-not_graded' : 'gradebook-to_grade') }}</strong>
        <span v-if="aData.hasOwnProperty('scoreoverride')">
          ({{ $t('gradebook-overridden') }})
        </span>
        <span v-else-if="canEdit">
          <button
            class = "slim"
            type="button"
            @click="showOverride = !showOverride"
          >
            {{ $t('gradebook-override') }}
          </button>
          <span v-if="showOverride">
            <label for="assessoverride">{{ $t('gradebook-override') }}</label>:
            <input id="assessoverride" size=4 v-model="assessOverride" @keyup.enter="submitForm" />
          </span>
        </span>
        <button
          v-if="canEdit"
          type="button"
          class="slim"
          @click="clearAttempts('all')"
        >
          {{ $t('gradebook-clear_all') }}
        </button>
        <button
          v-if="aData.hasOwnProperty('excused')"
          type="button"
          class="slim"
          @click="showExcused = !showExcused"
        >
          {{ $t('gradebook-' + (showExcused ? 'hide' : 'show') + '_excused') }}
        </button>
      </div>
      <div v-if="aData.assess_excused" :inert="isSaving || null">
        {{ $t('gradebook-assess_excused') }}
        <button
          v-if="canEdit"
          type="button"
          class="slim"
          @click="unexcuse"
        >
          {{ $t('gradebook-unexcuse') }}
        </button>
      </div>
      <div v-if="canEdit && aData.scoresingb === 'manual'" :inert="isSaving || null">
        {{ $t('gradebook-manualstatus' + aData.manual_released) }}
        <button
          type="button"
          class="slim"
          :disabled = "!canSubmit"
          @click="setManualRelease"
        >
          {{ $t('gradebook-manualbutton' + aData.manual_released) }}
        </button>
      </div>

      <div v-if="showExcused" class="introtext">
        {{ $t('gradebook-excused_list') }}
        <ul>
          <li v-for="name in aData.excused" :key="name">
            {{ name }}
          </li>
        </ul>
      </div>

      <div v-if="canEdit">
        <a v-if="showViewAsStu" :href="viewAsStuUrl">
          {{ $t('gradebook-view_as_stu') }}
        </a>
        <span v-if="showViewAsStu"> | </span>
        <a :href="viewAsStuUrl + '#/print'">
          {{ $t('gradebook-print') }}
        </a> |
        <a :href="activityLogUrl" target="_blank">
          {{ $t('gradebook-activitylog') }}
        </a>
      </div>
      <inter-question-text
        v-if="ownWork && aData.intro"
        :active="true"
        :textobj="{html: aData.intro}"
        class="introtext"
      />
      <ul v-if="ownWork && aData.resources?.length > 0" class="nomark">
        <li v-for="(curResource,index) in aData.resources" :key="index">
          <a :href="curResource.link" target="_blank">{{ curResource.label }}</a>
        </li>
      </ul>
      </details>
      </Teleport>

      <div v-if="aData.assess_versions.length == 0">
        {{ $t('gradebook-no_versions') }}
        <div v-if="ownWork" id="gb-more-last"></div><!-- Details goes here too when there is nothing to show -->
      </div>
      <div v-else class="gbmainview">
        <div>
          <span v-if="aData.assess_versions.length > 1">{{ scoreCalc }}</span>
          <div>
            <gb-assess-select
              style = "display: inline-block"
              v-if = "(viewFull || aData.submitby === 'by_assessment') && aData.assess_versions.length > 1"
              :versions = "aData.assess_versions"
              :submitby = "aData.submitby"
              :haspractice = "aData.has_practice"
              :selected = "curAver"
              @setversion = "changeAssessVersion"
            />
            <button
              v-if = "!isByQuestion && canEdit && showExtras && aData.assess_versions[curAver].status != -1"
              type="button"
              @click="clearAttempts('attempt')"
            >
              {{ $t('gradebook-clear_attempt') }}
            </button>
            <button
              v-if = "!isByQuestion && canEdit && aData.keepscore === 'last' && curAver < aData.assess_versions.length - 1"
              type="button"
              @click="setVerAsLast"
            >
              {{ $t('gradebook-set_as_last') }}
            </button>
          </div>
          <div v-if="canEdit && hasUnscoredAutosaves">
            {{ $t('gradebook-has_autosaves') }}
            <button
              type="button"
              @click="submitVersion"
            >
              {{ $t('gradebook-score_autosaves') }}
            </button>
          </div>
          <div v-if="isUnsubmitted">
            {{ $t('gradebook-unsubmitted') }}
            <button
              type="button"
              @click="submitVersion"
            >
              {{ $t('closed-submit_now') }}
            </button>
            <button
              v-if="!canEdit && aData.can_use_latepass"
              type = "button"
              @click = "redeemLatePass"
            >
              {{ $t('lti-use_latepass') }}
            </button>
          </div>
        </div>

        <div v-if = "curEndmsg !== ''">
          <button
            v-if = "viewFull"
            type="button"
            @click = "showEndmsg = !showEndmsg"
          >
            {{ $t('gradebook-' + (showEndmsg ? 'hide' : 'show') + '_endmsg') }}
          </button>
          <div
            class="introtext"
            v-if="showEndmsg || !viewFull"
            v-html="curEndmsg"
          />
        </div>

        <div v-if="canEdit && viewFull" v-show="showExtras">
          <button @click = "showFilters = !showFilters">
            {{ $t('gradebook-filters') }}
          </button>
          <div v-if = "showFilters" class="tabpanel" @change="storeFilters">
            <p>{{ $t('gradebook-hide') }}:</p>
            <ul style="list-style-type: none; margin:0; padding-left: 15px;">
              <li>
                <label>
                  <input type=checkbox v-model="hideUnanswered">
                  {{ $t('gradebook-hide_unans') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hideZero">
                  {{ $t('gradebook-hide_zero') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hideNonzero">
                  {{ $t('gradebook-hide_nonzero') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hidePerfect">
                  {{ $t('gradebook-hide_perfect') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hide100">
                  {{ $t('gradebook-hide_100') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hideFeedback">
                  {{ $t('gradebook-hide_fb') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hideNowork">
                  {{ $t('gradebook-hide_nowork') }}
                </label>
              </li>
              <li>
                <label>
                  <input type=checkbox v-model="hidetexts" @change="loadTexts">
                  {{ $t('gradebook-introtexts') }}
                </label>
              </li>
            </ul>
            <p id="showopts">
              <label>
                <input
                  type="checkbox"
                  v-model="op_showans"
                  @change = "showAllAns"
                />{{ $t('gradebook-show_all_ans') }}
              </label>
              <label>
                <input
                  type="checkbox"
                  v-model="showAllWork"
                />{{ $t('gradebook-show_all_work') }}
              </label>
              <label>
                <input
                  type="checkbox"
                  v-model="op_previewFiles"
                  @change = "previewFiles"
                />{{ $t('gradebook-preview_files') }}
              </label>
              <label>
                <input
                  type="checkbox"
                  v-model="op_floatingSB"
                  @change = "toggleFloatingScoreboxes"
                />{{ $t('gradebook-floating_scoreboxes') }}
              </label>
              <label>
                <input
                  type="checkbox"
                  v-model="sidebysideon"
                  @change = "sidebysideAction"
                />{{ $t('gradebook-sidebyside') }}
              </label>
              <label>
                <input
                  type="checkbox"
                  v-model="op_oneatatime"
                />{{ $t('gradebook-oneatatime') }}
              </label>
            </p>
          </div>
        </div>
        <div v-else-if="viewFull && (!ownWork || textList.length > 0)">
          <button @click="hidetexts = !hidetexts; loadTexts()">
            {{ $t(textsLabel) }}
          </button>
          <p v-if="!ownWork" class="subdued">
            {{ $t('gradebook-no_edit') }}
          </p>
        </div>

        <!-- while a save is on its way nothing can be typed that it would miss -->
        <div v-if="viewFull" :inert="isSaving || null" class="gb-questions">
          <div v-if="hasSingleShowwork" class="bigquestionwrap">
            <div class="headerpane">
              <strong>{{ $t('work-gbtitle') }}</strong>
            </div>
            <gb-showwork
              :work = "aData.assess_versions[curAver].swgen"
              :worktime = "aData.assess_versions[curAver].swgentime"
              :showwork = "1"
              :showall = "showAllWork"
              :previewfiles = "op_previewFiles"
            />
          </div>

          <inter-question-text
            v-if = "!ownWork && aData.hasOwnProperty('intro') && aData.intro !== ''"
            v-show = "!hidetexts"
            :active = "!hidetexts"
            :textobj = "{html: aData.intro}"
            class = "questionpane introtext"
          />
          <div v-if = "!ownWork && !hidetexts && aData.hasOwnProperty('resources') && aData.resources.length > 0"
            class = "questionpane introtext"  
          >
            <b>{{ $t('header-resources_header') }}</b>
            <ul class = "nomark">
              <li v-for="(curResource,index) in aData.resources" :key="index">
                <a :href="curResource.link" target="_blank">
                  {{ curResource.label }}
                </a>
              </li>
            </ul>
          </div>
          <div v-if="isDrill" class="questionpane introtext">
            {{ drillGoalLabel(aData.drillsettings) }}
          </div>
          <div
            v-for = "(qdata,qn) in curQuestions"
            :key = "qn"
            :id = "'qwrap' + (qn+1)"
          >
            <inter-question-text-list
              pos="beforeexact"
              :qn="qn"
              :key="'iqt'+qn"
              v-show = "!hidetexts && showQuestion[qn] && (!op_oneatatime || curqn === qn)"
              :active = "!hidetexts"
              :lastq = "lastQ"
              :textlist = "textList"
            />
            <div
              :class = "['bigquestionwrap', { 'gb-right': isRight(qn), 'gb-full': isFull(qn), 'gb-folded': isFolded(qn) }]"
              v-show="showQuestion[qn] && (!op_oneatatime || curqn === qn)"
            >
              <div class="headerpane">
                <span v-if="isRight(qn)" class="gb-tick" aria-hidden="true"></span>
                <span v-else-if="isWrong(qn)" class="gb-cross" aria-hidden="true"></span>
                <strong>
                  {{ $t('question_n', {n: qn+1}) }}
                </strong>
                <em v-if="qdata[curQver[qn]].extracredit" class="small subdued">
                  {{ $t('extracredit') }}
                </em>

                <gb-question-select
                  v-if = "aData.submitby === 'by_question' && qdata.length > 1"
                  :versions="qdata"
                  :selected="curQver[qn]"
                  :qn="qn"
                  @setversion = "changeQuestionVersion"
                  class = "med-left"
                />
                <span v-else-if = "!scoreInBox(qdata[curQver[qn]]) && !isUngraded(qdata[curQver[qn]]) && qdata[curQver[qn]].hasOwnProperty('gbscore') && qdata[curQver[qn]].gbscore !== 'N/A'" class="gb-headscore">
                  <strong>
                    {{ $points(qdata[curQver[qn]].gbscore, qdata[curQver[qn]].points_possible) }}
                  </strong>
                </span>
                <strong v-if="isUngraded(qdata[curQver[qn]])" class="gb-todo">{{ $t(ownWork ? 'gradebook-not_graded' : 'gradebook-to_grade') }}</strong>
                <span v-if="qdata[curQver[qn]].useda11yalt"> ({{ $t('gradebook-a11yalt') }})</span>
                <button
                  v-if="canFold(qn)"
                  type="button"
                  class="linkbutton gb-unfold"
                  :aria-expanded="isFolded(qn) ? 'false' : 'true'"
                  :aria-label="$t(isFolded(qn) ? 'gradebook-show_question' : 'gradebook-hide_question', { n: qn + 1 })"
                  @click="unfolded[qn] = !unfolded[qn]"
                ></button>
              </div>
              <div
                v-if="isDrill && curDrillData[qn] && curDrillData[qn].drillresults.length > 0"
                class="drill-history headerpane"
              >
                <strong>{{ $t('drill-history_title') }}</strong>
                <ul>
                  <li v-for="(r, idx) in curDrillData[qn].drillresults" :key="idx">
                    {{ r.completed_disp }}: {{ drillResultLabel(r) }}
                  </li>
                </ul>
              </div>
              <div class="sidebyside" :class="{sidebysideon:sidebysideon}">
                <div class="scrollpane">
                  <gb-question
                    :class = "{'inactive':!showQuestion[qn]}"
                    :qdata = "qdata[curQver[qn]]"
                    :qn = "qn"
                    :disabled = "true"
                    :own = "ownWork"
                    :showanswer = "canEdit && !(Number(qdata[curQver[qn]].score) >= qdata[curQver[qn]].points_possible)"
                    @qloaded = "questionLoaded"
                  />
                  <gb-showwork
                    v-if="!sidebysideon"
                    :work = "qdata[curQver[qn]].work"
                    :worktime = "qdata[curQver[qn]].worktime"
                    :showwork = "qdata[curQver[qn]].showwork"
                    :showall = "showAllWork"
                    :previewfiles = "op_previewFiles"
                  />
                </div>
                <div class="sidepreview">
                  <div class="sidepreviewtarget">
                  </div>
                  <gb-showwork
                    v-if="sidebysideon"
                    :work = "qdata[curQver[qn]].work"
                    :worktime = "qdata[curQver[qn]].worktime"
                    :showwork = "qdata[curQver[qn]].showwork"
                    :showall = "showAllWork"
                    :previewfiles = "op_previewFiles"
                  />
                </div>
              </div>
              <gb-score-details
                :showfull = "showQuestion[qn]"
                :showtimes = "showExtras"
                :canedit = "canEdit"
                :qdata = "qdata[curQver[qn]]"
                :qn = "qn"
                @submitform = "submitForm"
              />
              <p v-if="practises(qn)" class="gb-practice">
                <a class="abutton" :href="practiceUrl + '&q=' + (qn + 1)">{{ $t('gradebook-practice_question', { n: qn + 1 }) }}</a>
                <span>{{ $t('gradebook-practice_note') }}</span>
              </p>
            </div>
          </div>
          <inter-question-text-list
            pos="after"
            :qn="lastQ"
            :active = "!hidetexts"
            v-show = "!hidetexts"
            :lastq = "lastQ"
            :textlist = "textList"
          />
        </div>
        <div v-if="canEdit && (attemptScoreDiffers || (ungradedCount > 0 && curQuestions.length > 1))">
          <strong v-if="attemptScoreDiffers">
            {{ $t('gradebook-attempt_score') }}: {{ curAttemptScore }}.
          </strong>
          <span v-if="ungradedCount > 0 && curQuestions.length > 1"> {{ $t('gradebook-graded_of',
            { done: curQuestions.length - ungradedCount, total: curQuestions.length }) }}</span>
          <span v-if="attemptScoreDiffers && scoreDirty && !isSaving">{{ ' ' + $t('gradebook-scoredirty') }}.</span>
        </div>
        <div v-if="op_oneatatime">
          <button
            :disabled = "prevVisible === -1"
            type = "button"
            class = "secondary"
            @click = "setCurqn(prevVisible)"
          >
            {{ $t('gradebook-prevq') }}
          </button>
          <button
            :disabled = "nextVisible === -1"
            type = "button"
            class = "secondary"
            @click = "setCurqn(nextVisible)"
          >
            {{ $t('gradebook-nextq') }}
          </button>
        </div>
        <p v-if = "canEdit && aData.scoresingb === 'manual' && aData.manual_released == 0" :inert="isSaving || null">
          <label>
            <input type="checkbox" v-model="releaseOnSave" />
            {{ $t('gradebook-release_on_save') }}
          </label>
        </p>
        <gb-feedback
          qn="gen"
          ref="general"
          :inert="isSaving || null"
          :username="aData.userfullname"
          :show="viewFull && !ownWork && ((canEdit && showGeneral) || assessFeedback !== '') && (!op_oneatatime || nextVisible === -1)"
          :canedit = "canEdit"
          :useeditor = "useEditor"
          :value = "assessFeedback"
          @update = "updateFeedback"
        />
        <!-- the main way on comes first; the bar stays in sight once there is something to save or a save to read about -->
        <div
          v-if="canEdit && showBar"
          class="gb-savebar"
        >
          <button v-if="isSaving && savingFor >= 15 && !leaving" type="button" class="primary" @click="trySaveAgain">
            {{ $t('gradebook-try_again') }}
          </button>
          <button v-else-if="isSaving" type="button" class="primary stem-busy" disabled>{{ $t('gradebook-saving') }}</button>
          <button v-else-if="isFailed" type="button" class="primary" :disabled="!canSave" @click="submitChanges(false, wentTo)">
            {{ $t('gradebook-try_again') }}
          </button>
          <template v-else>
            <button
              v-if = "nextWaiting"
              type = "button"
              :disabled = "!canSave"
              class = "primary"
              @click = "submitChanges(false, nextWaiting.url + '&of=' + waitingTotal)"
            >
              {{ $t(nothingToSave ? 'gradebook-grade_next' : 'gradebook-save_grade_next', { name: nextWaiting.name }) }}
            </button>
            <button
              v-else-if = "goesToNextStudent"
              type = "button"
              :disabled = "!canSave"
              :class = "dirty || justSaved ? 'primary' : 'secondary'"
              @click = "submitChanges(false, true)"
            >
              {{ $t(dirty ? 'gradebook-savenext' : 'gradebook-next_student') }}
            </button>
            <button
              v-else-if = "justSaved && !dirty && hasExit"
              type = "button"
              :class = "fromWaiting ? 'primary' : 'secondary'"
              @click = "exit"
            >
              {{ $t(fromWaiting ? 'gradebook-back_waiting' : 'gradebook-return') }}
            </button>
            <button
              v-if = "dirty || !justSaved"
              type = "button"
              :disabled = "!canSave || !(dirty || ungradedCount > 0)"
              :class = "nextWaiting || goesToNextStudent ? 'secondary gb-saveonly' : 'primary'"
              @click = "submitChanges(false)"
            >
              {{ $t('gradebook-save') }}
            </button>
          </template>
          <span role="status" class="gb-saved">
            <span v-if="justSaved && !dirty" class="stem-done-mark gb-tick" aria-hidden="true"></span>
            <!-- the seconds are for the eye: read out, they would never stop -->
            <span v-if="stillSaving" aria-hidden="true">{{ $t('gradebook-still_saving_n', { n: savingFor }) }}</span>
            <span :class="{ 'sr-only': stillSaving }">{{ savedMsg }}</span>
          </span>
        </div>
        <div v-if="ownWork" id="gb-more-last"></div>
        <p v-if="canPractice && !someToPractise" class="gb-practice-note">{{ $t('gradebook-practice_note') }}</p>
        <div v-if="!canEdit" class="gb-after">
          <a v-if="canPractice" :class="['abutton', someToPractise ? 'secondary' : 'primary']" :href="practiceUrl">{{ $t('gradebook-practice_again') }}</a>
          <button
            v-if="hasExit && !(ownWork && hasCrumb)"
            type = "button"
            class = "secondary"
            :disabled = "!canSubmit"
            @click = "exit"
          >
            {{ $t(fromWaiting ? 'gradebook-back_waiting' : (ownWork ? 'gradebook-back_grades' : 'gradebook-return')) }}
          </button>
        </div>
        <summary-categories
          v-if = "showCategories"
          :data = "curQuestionVers"
        />
        <gb-clear-attempts />
      </div>
    </div>
    <error-dialog
      v-if="hasError"
      :errormsg="errorMsg"
      @clearerror="clearError"
    />
    <confirm-dialog
      v-if="confirmObj !== null"
      :data="confirmObj"
      @close="closeConfirm"
    />
  </div>
</template>

<script>
import { store, actions } from './gbstore';
import { needsGrade } from './needsGrade';
import GbQuestion from '@/gbviewassess/GbQuestion.vue';
import GbShowwork from '@/gbviewassess/GbShowwork.vue';
import GbAssessSelect from '@/gbviewassess/GbAssessSelect.vue';
import GbQuestionSelect from '@/gbviewassess/GbQuestionSelect.vue';
import GbScoreDetails from '@/gbviewassess/GbScoreDetails.vue';
import GbClearAttempts from '@/gbviewassess/GbClearAttempts.vue';
import SummaryCategories from '@/components/summary/SummaryCategories.vue';
import ErrorDialog from '@/components/ErrorDialog.vue';
import GbFeedback from '@/gbviewassess/GbFeedback.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InterQuestionTextList from '@/components/InterQuestionTextList.vue';
import InterQuestionText from '@/components/InterQuestionText.vue';
import { drillGoalMixin } from '@/mixins/drillGoalMixin';

import '../assess2.css';

export default {
  components: {
    GbQuestion,
    GbShowwork,
    GbAssessSelect,
    GbQuestionSelect,
    GbScoreDetails,
    GbClearAttempts,
    SummaryCategories,
    ErrorDialog,
    GbFeedback,
    ConfirmDialog,
    InterQuestionTextList,
    InterQuestionText
  },
  mixins: [drillGoalMixin],
  data: function () {
    return {
      showOverride: false,
      assessOverride: '',
      hide100: false,
      hidePerfect: false,
      hideNonzero: false,
      hideZero: false,
      hideUnanswered: false,
      hideFeedback: false,
      hideNowork: false,
      showFilters: false,
      showEndmsg: false,
      showExcused: false,
      showAllWork: false,
      hidetexts: true,
      op_previewFiles: false,
      op_floatingSB: false,
      op_showans: false,
      sidebysideon: false,
      op_oneatatime: false,
      releaseOnSave: false,
      curqn: 0,
      showExtras: false,
      showGeneral: false,
      unfolded: {}, // right questions the student opened
      savedFilters: false,
      savingFor: 0,
      wentTo: false, // where the last save was to go on to
      nextWaiting: window.stemNextWaiting || null,
      ownWork: Boolean(window.stemOwnWork)
    };
  },
  computed: {
    assessInfoLoaded () {
      return (store.assessInfo !== null);
    },
    aData () {
      return store.assessInfo;
    },
    viewFull () {
      return this.aData.viewfull;
    },
    canEdit () {
      return store.assessInfo.can_edit_scores && this.viewFull;
    },
    canSubmit () {
      return (!store.inTransit);
    },
    canSave () {
      return this.canSubmit && Object.keys(store.badScores).length === 0;
    },
    textsLabel () {
      if (this.ownWork) {
        return this.hidetexts ? 'gradebook-show_between' : 'gradebook-hide_between';
      }
      return this.hidetexts ? 'print-show_text' : 'print-hide_text';
    },
    // questions with full credit, or null while some score is hidden or missing
    rightCount () {
      const known = (this.ownWork || this.aData.lastchange > 0) && !this.isDrill && this.viewFull && this.curQuestions.length > 1 && this.ungradedCount === 0 &&
        this.curQuestionVers.every(q => q.hasOwnProperty('gbscore') && q.gbscore !== 'N/A');
      return known ? this.curQuestions.length - this.notRight.length : null;
    },
    notRight () {
      return this.curQuestions.map((q, qn) => qn + 1).filter(n => !this.isFull(n - 1));
    },
    someToPractise () {
      return this.curQuestions.some((q, qn) => this.practises(qn));
    },
    // the line over the title is a way back already
    hasCrumb () {
      return document.getElementById('stem-crumb') !== null;
    },
    waitingUrl () {
      return store.APIbase + '../course/report-ungraded.php?cid=' + store.cid;
    },
    // from one student's work on this assignment to the next one's; grading has its own order
    stepsStudents () {
      return !this.ownWork && !this.nextWaiting && !this.fromWaiting && Boolean(this.aData.prevstu || this.aData.nextstu);
    },
    canPractice () {
      return this.ownWork && this.aData.available === 'practice';
    },
    practiceUrl () {
      return 'index.php?cid=' + store.cid + '&aid=' + store.aid;
    },
    badScore () {
      return Object.keys(store.badScores).length > 0;
    },
    dirty () {
      return this.hasChanges || this.badScore || this.releaseOnSave ||
        (this.showOverride && this.assessOverride !== '');
    },
    showBar () {
      return !store.ispractice || this.dirty || this.isSaving || store.saving !== '' || this.ungradedCount > 0 || Boolean(this.nextWaiting) ||
        this.goesToNextStudent;
    },
    goesToNextStudent () {
      return !this.nextWaiting && !this.fromWaiting && Boolean(this.aData.nextstu);
    },
    stillWaiting () {
      return this.nextWaiting.waiting.filter(work => !work.here || this.ungradedCount > 0);
    },
    turnedIn () {
      if (!(this.aData.lastchange > 0)) {
        return this.$t('gradebook-not_submitted') + '. ' + this.$t('gradebook-due') + ': ' + this.aData.enddate_disp;
      }
      const all = this.viewFull && !this.isUnsubmitted &&
        this.curQuestions.every((q, qn) => q[this.curQver[qn]].parts.some(part => part && part.try > 0));
      if (!all) {
        return this.lastchangeLine + '. ' + this.$t('gradebook-due') + ': ' + this.aData.enddate_disp;
      }
      return this.$t(this.aData.lastchange > this.aData.enddate ? 'gradebook-turned_in_late' : 'gradebook-turned_in',
        { date: this.aData.lastchange_disp });
    },
    lastchangeLine () {
      return this.$t('gradebook-lastchange') + ': ' + this.lastchangeString;
    },
    attemptScoreDiffers () {
      const score = this.aData.assess_versions[store.curAver].score;
      return !this.oneScore && (this.ungradedCount === 0 || Number(score) > 0) &&
        (this.aData.assess_versions.length > 1 || Number(score) !== Number(this.aData.gbscore));
    },
    hasChanges () {
      return Object.keys(store.scoreOverrides).length > 0 || Object.keys(store.feedbacks).length > 0;
    },
    useEditor () {
      return (typeof window.tinyMCE !== 'undefined');
    },
    isByQuestion () {
      return (this.aData.submitby === 'by_question');
    },
    startedString () {
      if (this.aData.starttime === 0) {
        return this.$t('gradebook-not_started');
      } else {
        return this.aData.starttime_disp;
      }
    },
    lastchangeString () {
      if (this.aData.lastchange === 0) {
        return this.$t('gradebook-not_submitted');
      } else {
        return this.aData.lastchange_disp;
      }
    },
    totalTimeOnTask () {
      return Math.round(10 * this.aData.timeontask / 60) / 10 + ' ' + this.$t('gradebook-minutes');
    },
    attemptCount () {
      let cnt = 0;
      for (let i = 0; i < this.aData.assess_versions.length; i++) {
        if (this.aData.assess_versions[i].status < 3) {
          cnt++;
        }
      }
      return cnt;
    },
    extensionString () {
      if (this.aData.extended_with.type === 'latepass') {
        return this.$t('setlist-latepass_used', {n: this.aData.extended_with.n});
      } else {
        return this.$t('setlist-extension');
      }
    },
    curQuestions () {
      if (store.assessInfo === null) {
        return [];
      }
      return this.aData.assess_versions[store.curAver].questions;
    },
    isDrill () {
      return this.aData.displaymethod === 'drill';
    },
    curDrillData () {
      if (!this.isDrill) {
        return {};
      }
      return this.aData.assess_versions[store.curAver].drilldata || {};
    },
    curAver () {
      return store.curAver;
    },
    curQver () {
      return store.curQver;
    },
    curQuestionVers () {
      const out = [];
      for (let qn = 0; qn < this.curQuestions.length; qn++) {
        out[qn] = this.curQuestions[qn][this.curQver[qn]];
      }
      return out;
    },
    curEndmsg () {
      return this.aData.assess_versions[store.curAver].endmsg || '';
    },
    showCategories () {
      let hascat = false;
      for (const i in this.curQuestionVers) {
        if (this.curQuestionVers[i].hasOwnProperty('category') &&
          this.curQuestionVers[i].category !== '' &&
          this.curQuestionVers[i].category !== null
        ) {
          hascat = true;
          break;
        }
      }
      const hasScores = this.curQuestionVers[0].hasOwnProperty('score') &&
        !isNaN(Number(this.curQuestionVers[0].score));
      return hascat && hasScores;
    },
    scoreCalc () {
      if (this.aData.submitby === 'by_question') {
        return this.$t('gradebook-best_on_question');
      } else if (this.aData.keepscore === 'best') {
        let out = this.$t('gradebook-keep_best');
        if (typeof this.aData.gbscore === 'number') {
          out += ' (' + this.$t('gradebook-attempt_n', {n: this.aData.scored_version + 1}) + ')';
        }
        return out;
      } else if (this.aData.keepscore === 'average') {
        return this.$t('gradebook-keep_avg');
      } else if (this.aData.keepscore === 'last') {
        return this.$t('gradebook-keep_last');
      } else {
        return '';
      }
    },
    showViewAsStu () {
      // show if there's an active attempt, or if there's only an instructor-generated
      // non-started assessment version
      return (this.aData.has_active_attempt ||
        (this.aData.scored_version === 0 && this.aData.assess_versions[0].status === -1)
      );
    },
    viewAsStuUrl () {
      return 'index.php?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + store.uid;
    },
    activityLogUrl () {
      return '../course/viewactionlog.php?cid=' + store.cid + '&uid=' + store.uid;
    },
    showQuestion () {
      const out = {};
      for (let i = 0; i < this.curQuestions.length; i++) {
        const qdata = this.curQuestions[i][this.curQver[i]];
        let showit = true;
        if (this.hide100 && qdata.score > qdata.points_possible - 0.002) {
          showit = false;
        } else if (this.hidePerfect && Math.abs(qdata.rawscore) > 0.998) {
          showit = false;
        } else if (this.hideUnanswered && qdata.parts.reduce((a, c) => Math.max(a, c.try), 0) === 0) {
          showit = false;
        } else if (this.hideZero && Math.abs(qdata.rawscore) < 0.002) {
          showit = false;
        } else if (this.hideNonzero && Math.abs(qdata.rawscore) > 0.002 && Math.abs(qdata.rawscore) < 0.998) {
          showit = false;
        } else if (this.hideFeedback && qdata.feedback !== null && qdata.feedback !== '') {
          showit = false;
        } else if (this.hideNowork && (!qdata.hasOwnProperty('work') || qdata.work === null || qdata.work === '')) {
          showit = false;
        }
        out[i] = showit;
      }
      return out;
    },
    nextVisible () {
      for (let i = this.curqn + 1; i < this.curQuestions.length; i++) {
        if (this.showQuestion[i]) {
          return i;
        }
      }
      return -1;
    },
    prevVisible () {
      for (let i = this.curqn - 1; i >= 0; i--) {
        if (this.showQuestion[i]) {
          return i;
        }
      }
      return -1;
    },
    exceptionActionLabel () {
      if (this.aData.hasexception) {
        return this.$t('gradebook-edit_exception');
      } else {
        return this.$t('gradebook-make_exception');
      }
    },
    assessFeedback () {
      return this.aData.assess_versions[store.curAver]?.feedback || '';
    },
    savedMsg () {
      if (this.dirty && store.saving === '') {
        const scores = new Set(Object.keys(store.scoreOverrides).map(key => key.split('-').slice(0, 3).join('-'))).size;
        return this.badScore ? '' : this.$t(scores > 0 ? 'gradebook-scores_changed' : 'gradebook-not_saved_yet', { n: scores });
      } else if (store.leaving) {
        return this.$t('gradebook-opening_next');
      } else if (store.saving === '') {
        return '';
      } else if (store.saving === 'saving') {
        return this.stillSaving ? this.$t('gradebook-still_saving') : '';
      } else if (store.saving === 'saved' && this.canEdit && this.nextWaiting) {
        // the same count as at the top of the page
        return this.$t('gradebook-saved_position',
          { done: this.waitingDone, total: this.waitingTotal, left: this.waitingTotal - this.waitingDone });
      } else if (store.saving === 'saved' && this.canEdit && this.aData.gbscore !== 'N/A' &&
        (this.ungradedCount === 0 || Number(this.aData.gbscore) > 0)
      ) {
        const saved = this.$t('gradebook-saved_score', { score: this.$score(this.aData.gbscore, this.aData.points_possible) });
        return this.fromWaiting && this.ungradedCount === 0 ? saved + '. ' + this.$t('gradebook-all_graded') : saved;
      } else {
        return this.$t('gradebook-' + store.saving);
      }
    },
    oneScore () {
      // one question whose score is the whole score: its score box says it, so nothing else needs to
      if (!this.canEdit || this.curQuestions.length !== 1 || this.aData.assess_versions.length > 1 ||
        this.curQuestions[0].length > 1 || this.aData.hasOwnProperty('scoreoverride') ||
        (this.curQuestions[0][0].answeights || []).length > 1
      ) {
        return false;
      }
      return this.ungradedCount > 0 || Number(this.aData.gbscore) === Number(this.curQuestions[0][0].gbscore);
    },
    justSaved () {
      return store.saving === 'saved';
    },
    waitingTotal () {
      // how many were waiting when this round started, carried along in the address
      const started = parseInt(new URLSearchParams(window.location.search).get('of') || '0', 10) || 0;
      return Math.max(started, 1 + (this.nextWaiting ? this.nextWaiting.left : 0));
    },
    waitingDone () {
      // skipped work stays in the list, so the count only moves when something was graded
      const left = this.nextWaiting ? this.nextWaiting.left : 0;
      return this.waitingTotal - left - (this.ungradedCount > 0 ? 1 : 0);
    },
    isSaving () {
      return store.saving === 'saving' || store.leaving;
    },
    leaving () {
      return store.leaving;
    },
    stillSaving () {
      return store.saving === 'saving' && !store.leaving && this.savingFor >= 4;
    },
    isFailed () {
      return store.saving === 'save_fail';
    },
    nothingToSave () {
      return this.justSaved && !this.dirty;
    },
    fromWaiting () {
      return /[?&]from=waiting/.test(window.location.search);
    },
    openExtras () {
      // controls that change what the question scores mean stay in view
      return this.canEdit && (this.aData.hasOwnProperty('scoreoverride') || Boolean(this.aData.assess_excused) ||
        this.aData.scoresingb === 'manual' || this.savedFilters);
    },
    ungradedCount () {
      if (!this.viewFull || this.aData.hasOwnProperty('scoreoverride') || !this.aData.assess_versions[store.curAver]) {
        return 0;
      }
      return this.curQuestions.filter((q, qn) => needsGrade(q[this.curQver[qn]])).length;
    },
    latepassBlockMsg () {
      var m;
      switch (this.aData.latepass_status) {
        case 7: m = 'practice'; break;
        case 8: m = 'gb'; break;
        case 2: m = 'lpcutoff'; break;
        case 3: m = 'courseend'; break;
        case 4: m = 'pastdue'; break;
        case 5: m = 'toolate'; break;
        case 6: m = 'toofew'; break;
      }
      return this.$t('gradebook-latepass_blocked_' + m);
    },
    isUnsubmitted () {
      return (this.aData.submitby === 'by_assessment' &&
        this.aData.assess_versions[store.curAver].status === 0);
    },
    hasUnscoredAutosaves () {
      // by_question only; the server only sends autosaves to teachers,
      // and only for the last version
      if (!this.canEdit || this.aData.submitby !== 'by_question' || store.curAver !== 0) {
        return false;
      }
      const qs = this.aData?.assess_versions?.[store.curAver]?.questions;
      if (!qs) {
        return false;
      }
      return qs.some(qvers => qvers.some(qv => qv.hasOwnProperty('autosaves')));
    },
    hasError () {
      return (store.errorMsg !== null);
    },
    errorMsg () {
      return store.errorMsg;
    },
    confirmObj () {
      return store.confirmObj;
    },
    lastQ () {
      return this.aData.assess_versions[store.curAver].questions.length - 1;
    },
    textList () {
      if (!store.assessInfo.hasOwnProperty('interquestion_text')) {
        return [];
      } else {
        return store.assessInfo.interquestion_text;
      }
    },
    hasExit () {
      return (window.exiturl && window.exiturl !== '');
    },
    hasSingleShowwork () {
      return (this.aData.assess_versions[store.curAver].hasOwnProperty('swgen'));   // during
    },
    curAttemptScore () {
      const aver = this.aData.assess_versions[store.curAver];
      return this.$score(aver.score, this.aData.points_possible);
    },
    scoreDirty () {
      return store.scoreDirty;
    }
  },
  methods: {
    changeAssessVersion (val) {
      if (val === store.curAver) {
        return; // not a change - abort
      }
      if (this.dirty) {
        store.confirmObj = {
          body: 'gradebook-unsaved_warn',
          action: () => this.doChangeAssessVersion(val)
        };
      } else {
        this.doChangeAssessVersion(val);
      }
    },
    doChangeAssessVersion (val) {
      if (val !== store.curAver) {
        this.hidetexts = true;
        if (this.aData.assess_versions[val].status === 3) {
          // requesting the practice version
          actions.loadGbAssessVersion(0, true);
        } else {
          actions.loadGbAssessVersion(val, false);
        }
      }
    },
    changeQuestionVersion (qn, val) {
      if (val === store.curQver[qn]) {
        return; // same value - abort
      }
      let hasUnsaved = false;
      const regex = new RegExp('^' + store.curAver + '-' + qn + '-');
      for (const k in store.scoreOverrides) {
        if (regex.test(k)) {
          hasUnsaved = true;
        }
      }
      for (const k in store.feedbacks) {
        if (regex.test(k)) {
          hasUnsaved = true;
        }
      }
      if (Object.keys(store.badScores).some(key => key.startsWith(qn + '-'))) {
        hasUnsaved = true;
      }
      if (hasUnsaved) {
        store.confirmObj = {
          body: 'gradebook-unsaved_warn',
          action: () => actions.loadGbQuestionVersion(qn, val)
        };
      } else {
        actions.loadGbQuestionVersion(qn, val);
      }
    },
    updateFeedback (val) {
      actions.setFeedback(null, val);
    },
    setScoreOverride (evt) {
      const val = evt.target.value.trim();
      if (val !== this.aData.scoreoverride) {
        store.scoreOverrides.gen = val;
        this.assessOverride = '';
      }
      store.saving = '';
    },
    submitChanges (exit, nextstu) {
      if (!this.aData.hasOwnProperty('scoreoverride') && this.showOverride) {
        if (this.assessOverride !== '') {
          store.scoreOverrides.gen = this.assessOverride;
        }
        this.showOverride = false;
      }
      var doexit = (exit === true);
      var donextstu = typeof nextstu === 'string' ? nextstu : (nextstu === true);
      this.wentTo = donextstu;
      actions.saveChanges(doexit, donextstu, this.releaseOnSave);
    },
    trySaveAgain () {
      this.timeSave();
      actions.resendSave();
    },
    // count the seconds a save takes, so a slow one says so and can be sent again
    timeSave () {
      window.clearInterval(this.saveTimer);
      this.savingFor = 0;
      this.saveTimer = window.setInterval(() => { this.savingFor++; }, 1000);
    },
    // the question's own score box already says this score
    scoreInBox (qdata) {
      return this.canEdit && !store.ispractice && this.curQuestions.length > 1 &&
        (qdata.singlescore || (qdata.answeights || []).length < 2);
    },
    revealGeneral () {
      this.showGeneral = true;
      this.$refs.more.open = false;
      this.$nextTick(() => this.$refs.general.focus());
    },
    submitForm () {
      if (!this.canSave) {
        return;
      }
      this.submitChanges(false);
    },
    // homework is scored on the best version, but a later one may be waiting for a grade
    showWaitingVersions () {
      if (!this.canEdit || !this.isByQuestion) {
        return;
      }
      this.curQuestions.forEach((versions, qn) => {
        const last = versions.length - 1;
        if (store.curQver[qn] !== last && this.isUngraded(versions[last])) {
          actions.loadGbQuestionVersion(qn, last);
        }
      });
    },
    isUngraded (qdata) {
      return !this.aData.hasOwnProperty('scoreoverride') && needsGrade(qdata);
    },
    hasScore (q) {
      return q.points_possible > 0 && q.hasOwnProperty('gbscore') && q.gbscore !== 'N/A' && !this.isUngraded(q);
    },
    isFull (qn) {
      const q = this.curQuestionVers[qn];
      return this.hasScore(q) && Number(q.gbscore) > q.points_possible - 0.002;
    },
    isRight (qn) {
      return this.ownWork && this.isFull(qn);
    },
    isWrong (qn) {
      const q = this.curQuestionVers[qn];
      return this.ownWork && this.hasScore(q) && Number(q.gbscore) < 0.002;
    },
    practises (qn) {
      return this.canPractice && this.curQuestions.length > 1 && this.hasScore(this.curQuestionVers[qn]) && !this.isFull(qn);
    },
    stepTo (uid) {
      if (!uid) {
        return { type: 'button', disabled: true };
      }
      const from = window.location.search.match(/[?&](from=\w+)/);
      return { href: 'gbviewassess.php?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + uid + (from ? '&' + from[1] : '') };
    },
    // a right answer takes one line, unless the teacher wrote something on it
    canFold (qn) {
      return this.curQuestions.length > 1 && this.isRight(qn) && !this.curQuestionVers[qn].feedback;
    },
    isFolded (qn) {
      return this.canFold(qn) && !this.unfolded[qn];
    },
    exit () {
      window.location = window.exiturl;
    },
    clearAttempts (type) {
      store.clearAttempts.type = type;
      store.clearAttempts.show = true;
    },
    setVerAsLast () {
      store.confirmObj = {
        body: 'gradebook-setaslast_warn',
        action: () => actions.setVerAsLast()
      };
    },
    setManualRelease () {
      // toggle value
      this.releaseOnSave = false;
      actions.setManualRelease(1 - this.aData.manual_released);
    },
    clearLPblock () {
      actions.clearLPblock();
    },
    unexcuse () {
      actions.unexcuse();
    },
    submitVersion () {
      actions.endAssess();
    },
    redeemLatePass () {
      window.location = this.APIbase + '../course/redeemlatepass.php?cid=' + store.cid + '&aid=' + store.aid;
    },
    makeException () {
      let url = store.APIbase + '../course/exception.php';
      url += '?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + store.uid;
      url += '&from=gb';
      window.location = url;
    },
    beforeUnload (evt) {
      // on the way to the next student everything is saved
      if (this.dirty && !store.leaving) {
        evt.preventDefault();
        evt.returnValue = 'You have unsaved changes';
        return 'You have unsaved changes';
      }
    },
    clearError () {
      store.errorMsg = null;
    },
    closeConfirm () {
      store.confirmObj = null;
    },
    showAllAns () {
      window.toggleshowallans(this.op_showans);
    },
    previewFiles () {
      window.togglepreviewallfiles(this.op_previewFiles);
    },
    toggleFloatingScoreboxes () {
      window.toggleScrollingScoreboxState(this.op_floatingSB);
    },
    sidebysideAction () {
      window.sidebysidemoveels(this.sidebysideon);
    },
    loadTexts () {
      if (!store.assessInfo.hasOwnProperty('intro')) {
        actions.loadGbTexts();
      }
    },
    storeFilters () {
      const tocheck = ['hide100', 'hidePerfect', 'hideNonzero', 'hideZero', 'hideUnanswered',
        'hideFeedback', 'hideNowork', 'showEndmsg', 'showExcused', 'showAllWork',
        'hidetexts', 'op_previewFiles', 'op_floatingSB', 'op_showans', 'sidebysideon', 'op_oneatatime'];
      const out = [];
      for (const v of tocheck) {
        if ((v === 'hidetexts' && this[v] === false) || (v !== 'hidetexts' && this[v] === true)) {
          out.push(v);
        }
      }
      window.setCookie('gvaf' + store.aid, out.join(','));
    },
    questionLoaded (base) {
      if (this.op_previewFiles) {
        window.togglepreviewallfiles(true, base);
      }
      if (this.op_showans) {
        window.toggleshowallans(true, base);
      }
      if (this.sidebysideon) {
        window.sidebysidemoveels(true, base);
      }
      this.$nextTick(window.sendLTIresizemsg);
    },
    setCurqn (val) {
      this.curqn = val;
      this.$nextTick(() => window.document.getElementById('qwrap' + (val + 1)).scrollIntoView());
    },
    msgStu () {
      this.$refs.more.open = false;
      let url = store.APIbase + '../course/sendmsgmodal.php?add=new&sendtype=msg';
      url += '&cid=' + store.cid + '&to=' + store.uid;
      url += '&title=' + encodeURIComponent(this.aData.name);
      window.GB_show(this.$t('gradebook-msg_student'), url, 600, 'auto', false);
    }
  },
  created () {
    window.$(window).on('beforeunload', this.beforeUnload);
    window.addEventListener('pageshow', event => {
      // Back can bring this page as it was left, in the middle of going on to the next student
      if (event.persisted && store.leaving) {
        window.location.reload();
      }
    });
    if (typeof window.APIbase !== 'undefined') {
      store.APIbase = window.APIbase;
    } else {
      store.APIbase = process.env.BASE_URL;
    }

    // if no assessinfo, or if cid/aid has changed, load data
    const querycid = window.location.search.replace(/^.*cid=(\d+).*$/, '$1');
    const queryaid = window.location.search.replace(/^.*aid=(\d+).*$/, '$1');
    const queryuid = window.location.search.replace(/^.*uid=(\d+).*$/, '$1');
    const querystu = window.location.search.replace(/^.*stu=(\d+).*$/, '$1');
    if (store.assessInfo === null ||
      store.cid !== querycid ||
      store.aid !== queryaid ||
      store.uid !== queryuid
    ) {
      store.cid = querycid;
      window.cid = querycid; // some other functions need this in global scope
      store.aid = queryaid;
      store.uid = queryuid;
      store.stu = querystu;
      store.queryString = '?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + store.uid;

      const filtercookie = window.readCookie('gvaf' + store.aid);
      if (filtercookie !== null && filtercookie.length > 0) {
        this.showFilters = true;
        // a saved filter can hide questions, so show where it is set
        this.savedFilters = true;
        const cookieparts = filtercookie.split(',');
        for (const v of cookieparts) {
          if (v === 'hidetexts') {
            this[v] = false;
          } else {
            this[v] = true;
          }
        }
      }

      const queryav = window.location.search.match(/[?&]av=(\d+)/);
      actions.loadGbAssessData(this.ownWork || this.hidetexts === false, () => {
        const av = queryav === null ? null : Number(queryav[1]);
        this.$nextTick(() => {
          if (av !== null && av < store.assessInfo.assess_versions.length) {
            this.doChangeAssessVersion(av);
          }
          this.showWaitingVersions();
        });
      });
    }
  },
  mounted () {
    const filtercookie = window.readCookie('gvaf' + store.aid);
    if (filtercookie !== null && filtercookie.length > 0) {
      const cookieparts = filtercookie.split(',');
      if (cookieparts.indexOf('op_floatingSB') !== -1) {
        window.toggleScrollingScoreboxState(true);
      }
      this.$nextTick(window.sendLTIresizemsg);
    }
  },
  updated () {
    this.$nextTick(window.sendLTIresizemsg);
  },
  watch: {
    isSaving (saving) {
      if (saving) {
        this.focusBefore = document.activeElement;
        this.timeSave();
        return;
      }
      window.clearInterval(this.saveTimer);
      // what had the focus was switched off during the save
      this.$nextTick(() => {
        if (document.activeElement === document.body) {
          const back = this.focusBefore?.isConnected && this.focusBefore !== document.body ?
            this.focusBefore : document.querySelector('.gb-savebar button:not(:disabled)');
          back?.focus({ preventScroll: true });
        }
      });
    },
    assessInfoLoaded (loaded) {
      // the breadcrumb ends with what this page is about, once the server has said this viewer may see it
      const crumb = document.getElementById('stem-crumb');
      const name = loaded && (this.ownWork ? this.aData.name : this.aData.userfullname);
      if (crumb && name) {
        crumb.textContent = name;
      }
    },
    justSaved (saved) {
      // the release went out with that save, and its checkbox is gone
      if (saved) {
        this.releaseOnSave = false;
      }
    },
    showQuestion: {
      handler (newVal) {
        if (this.op_oneatatime && !newVal[this.curqn]) {
          if (newVal[this.nextVisible]) {
            this.curqn = this.nextVisible;
          } else if (newVal[this.prevVisible]) {
            this.curqn = this.prevVisible;
          }
        }
      },
      deep: true
    }
  }
};
</script>

<style>
.med-pad-below {
  padding-bottom: 16px;
}
.gbmainview > div {
  margin-bottom: 16px;
}
.gbmainview > div:empty {
  margin: 0;
}
.gb-summary {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 20px;
}
.gb-todo {
  display: inline-block;
  padding: 1px 8px;
  margin-left: 8px;
  border: 1px solid var(--stem-action, #234a72);
  border-radius: 10px;
  color: var(--stem-action, #234a72);
  font-size: .9em;
}
.gb-summary .gb-todo {
  margin-left: 0;
}
.gb-yourscore strong:first-child {
  font-size: 1.3em;
}
.gb-yourscore > .gb-rightcount {
  flex: 1 1 100%;
}
.gb-rightcount a, .gb-left a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-block-size: 2.75rem;
}
.gb-rightcount a[aria-label] {
  min-inline-size: 2rem;
}
.gb-teachersaid > span {
  font-weight: bold;
}
/* a right answer folds to its heading; it is drawn all the same, so opening it, and paper, show it whole */
.gb-questions .bigquestionwrap > .headerpane:has(> .gb-unfold) {
  position: relative;
  padding-inline-end: 3rem; /* the button's own room, however far the words before it wrap */
}
/* the whole bar opens the question */
.bigquestionwrap > .headerpane > .gb-unfold::before {
  content: "";
  position: absolute;
  inset: 0 -1rem 0 -80rem;
}
.gb-questions .bigquestionwrap:has(.gb-unfold) {
  overflow: hidden;
}
.bigquestionwrap > .headerpane > .gb-unfold::after {
  content: "";
  display: inline-block;
  inline-size: .5rem;
  block-size: .5rem;
  margin-inline-end: .25rem;
  border: solid var(--stem-action, currentColor);
  border-width: 0 2px 2px 0;
  transform: translateY(-.15rem) rotate(45deg);
}
.bigquestionwrap > .headerpane > .gb-unfold[aria-expanded="true"]::after {
  transform: translateY(.1rem) rotate(225deg);
}
.bigquestionwrap > .headerpane > .menubutton {
  z-index: 1;
}
.bigquestionwrap > .headerpane > .gb-unfold {
  position: absolute;
  inset-block-start: 0;
  inset-inline-end: 1rem;
  block-size: 100%;
  max-block-size: 3rem;
  min-inline-size: 2.75rem;
  padding-inline: 0;
  text-align: end;
}
.gb-questions .headerpane > :is(.gb-tick, .gb-cross) {
  margin-inline-end: .25em;
  color: var(--stem-ok, #2b6b3f);
  font-weight: bold;
}
.gb-questions .headerpane > .gb-headscore {
  margin-inline-start: .75rem;
}
.gb-questions .headerpane > .gb-cross {
  color: #a12b2b;
}
.gb-cross::before {
  content: "\2717";
}
.gbmainview .gb-practice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .25rem 1rem;
  margin: 0;
  padding: 0 1rem 1rem;
}
@media screen {
  .gb-folded > :not(.headerpane:first-child) {
    block-size: 0;
    overflow: hidden;
    visibility: hidden;
  }
  .stem-paper-shell .gb-folded > .headerpane:first-child {
    border-block-end: 0;
  }
}
/* the answer that was given reads as words, not as a box to fill in */
#app .gb-full .keywrap {
  display: none;
}
#app .gb-questions .question input[type=text]:disabled {
  field-sizing: content;
  inline-size: auto !important; /* the question sets a width on the box itself */
  min-inline-size: 3.5em;
  padding-inline: 1.4rem .25rem;
  border-color: transparent !important; /* over the green or red edge of .ansgrn and .ansred */
  background-color: transparent;
  background-position: left center; /* the check or cross comes first */
  font-size: 1rem;
  font-weight: 600;
}
#app .gb-questions .question input[type=text]:disabled:not(.ansgrn, .ansred, .ansyel, .ansorg) {
  padding-inline-start: .25rem;
}
/* the choices start where the question's words do */
.gb-questions .question ul.nomark:has(> li > input) {
  padding-inline-start: 0;
}
.gb-questions .question ul.nomark > li:has(> input) {
  padding: .2rem .5rem .2rem 1.6rem;
}
/* the right choice, on a teacher's screen */
.gb-keymark {
  color: var(--stem-ok, #2b6b3f);
  font-weight: bold;
}
.gb-answername {
  font-weight: 400;
}
.gb-questions .toppad > div.gb-answername {
  margin-block-start: 1rem;
}
.gb-questions .question .toppad > .introtext {
  margin-block-start: .25rem;
  background: var(--stem-tint, #e6edf4);
}
#app .gb-questions .question li:has(> input:checked, > label input:checked) {
  border-radius: var(--stem-radius, 6px);
  background: var(--stem-tint, #e6edf4);
}
.gb-practice-note {
  margin: 0;
}
/* the student's name, how far along the grading is, and the page's dots on one line */
.gb-top {
  position: relative;
}
.gbmainview .gb-head {
  padding-inline-end: 3.25rem;
}
#app .gbmainview .gb-more-top > summary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin: 0;
  position: absolute;
  inset-block-start: calc(var(--stem-title-top, 2rem) + (var(--stem-title-size, 2rem) * 1.2 - 2.75rem) / 2);
  inset-inline-end: 0;
  box-sizing: border-box;
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
  padding: 0;
  border: 1px solid var(--stem-control-border, #767b85);
  border-radius: var(--stem-radius, 6px);
  background: var(--stem-surface, #fff);
  color: var(--stem-action, inherit);
  cursor: pointer;
  list-style: none;
}
#app .gbmainview .gb-more-top {
  margin: 0;
  padding: 0;
  border: 0;
}
#app .gbmainview .gb-more-top[open] {
  margin-block-end: 1rem;
  padding: .75rem 1rem;
  border: 1px solid var(--stem-border, #ccc);
  border-radius: var(--stem-panel-radius, 8px);
  background: var(--stem-surface, #fff);
}
.gb-more-top > div {
  margin-block-end: .5rem;
}
.gb-more-links {
  display: flex;
  flex-wrap: wrap;
  gap: 0 1.5rem;
}
.gbmainview .gb-left {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 1rem;
  min-block-size: 2.75rem;
  margin: 0;
  padding: 0;
}
.gb-savebar {
  position: sticky;
  bottom: 0;
  z-index: 20;
}
/* The editor's toolbar opens under the box, two rows tall: once a box has been used its room stays free, or the
   toolbar would cover the button below. It stays after the box is left, so that button never moves under a click. */
.gbmainview .gb-fbopen .gb-fbedit {
  margin-bottom: 4.5rem;
}
.gbmainview .scoredetails input[type=text] {
  margin-inline-end: .4rem;
}
/* the score, its points and the buttons share one middle line */
.gbmainview .gb-scorerow, .gbmainview .gb-scorerow > span, .gbmainview .gb-scorerow > span > span {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
}
.gbmainview .gb-scorerow {
  gap: .5rem;
}
/* one part's score box keeps clear of the part before it */
.gbmainview .gb-scorerow > span:not(.gb-quick) {
  gap: .4rem 1.25rem;
}
.gbmainview .gb-scorerow button {
  margin: 0;
}
.gbmainview .gb-quick {
  gap: .5rem;
}
.gb-enter {
  color: var(--stem-quiet, inherit);
}
/* the question's own menu stands at the end of its heading */
.bigquestionwrap:has(.gb-scorerow) {
  position: relative;
}
.bigquestionwrap:has(.gb-scorerow) > .headerpane:first-child {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 .5rem;
  box-sizing: border-box;
  min-block-size: 3.25rem;
  padding-block: .25rem;
  padding-inline-end: 4rem;
}
.gb-questions .bigquestionwrap > .headerpane:has(> .gb-unfold) {
  box-sizing: border-box;
  min-block-size: 3rem;
  padding-block: .7rem;
}
.gbmainview .gb-scorerow .menubutton {
  position: absolute;
  inset-block-start: .25rem;
  inset-inline-end: .25rem;
  margin: 0;
}
.gbmainview .gb-scorerow .menubutton button {
  justify-content: center;
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
  margin: 0;
}
#app .gbmainview .gb-quick button[aria-pressed="true"] {
  border-color: var(--stem-action, #234a72);
  background: var(--stem-tint, #e6edf4);
}
/* nothing in here can be changed while a save is on its way */
.gb-questions[inert] {
  opacity: .55;
  transition: opacity .2s .4s;
}
@media (hover: none) {
  .gb-enter {
    display: none;
  }
}
/* on a phone the box, the comment and the menu share a line, and the quick scores fill the next */
@media (max-width: 640px) {
  .gbmainview .gb-scorerow input[type=text] {
    inline-size: 3.75rem;
    margin-inline-end: .3rem;
    padding-inline: .5rem;
  }
  #app .gbmainview .gb-fbadd {
    padding-inline: .5rem;
    margin-inline-start: auto;
  }
  .gbmainview .gb-quick {
    order: 1;
    flex: 1 1 100%;
    flex-wrap: nowrap;
  }
  #app .gbmainview .gb-quick button {
    flex: 1;
    padding-inline: .25rem;
    white-space: nowrap;
  }
  /* the dots stand beside the name; the count, or the steps between students, take the next line */
  .stem-paper-shell .gbmainview .gb-head {
    padding-inline-end: 0;
  }
  .stem-paper-shell .gbmainview .gb-head > h1 {
    flex: 1 1 100%;
    padding-inline-end: 3.25rem;
  }
  .stem-paper-shell .midwrapper .gb-head > .stem-title-actions {
    flex: 1 1 100%;
    margin-block: 0 .75rem;
  }
  .gb-enter {
    display: none;
  }
}
/* the student's answer is there to be read, not changed */
.gbmainview .question :is(input, select, textarea):disabled {
  opacity: 1;
  color: inherit;
  -webkit-text-fill-color: currentColor;
  background-color: var(--stem-tint, #f3f3f9);
  cursor: default;
}
.gbmainview .keywrap[data-label]:has(> [id^=ans]:not(.hidden))::before {
  content: attr(data-label) " ";
  font-weight: 600;
}
.gbmainview .keywrap[data-label]:has(> [id^=ans]:not(.hidden)) > button {
  display: none;
}
/* a long comment grows down the screen, so the save bar waits in its place while one is being typed */
.gbmainview:has(.gb-fbedit.mce-edit-focus) .gb-savebar {
  position: static;
}
.gbmainview .scoredetails > div:not(.gb-scorerow) {
  margin-block-start: .75rem;
}
.gbmainview .scoredetails > div:empty {
  margin: 0;
}
.gbmainview :is(.fbbox, .gb-fbedit) {
  max-inline-size: 700px;
}
.gbmainview :is(textarea.fbbox, .gb-fbedit) {
  min-height: 5.5rem;
}
.gbmainview .scoredetails .fbbox {
  margin-inline: 0;
  border-color: #767b85;
}
/* a comment being read is a notice, not a box to type in */
.gbmainview div.fbbox:not([contenteditable]):not(.mce-content-body) {
  min-height: 0;
  margin-block: .25rem 0;
  border: 1px solid var(--stem-info-edge, #b3c5d6);
  border-radius: var(--stem-panel-radius, 12px);
  background: var(--stem-info-fill, #edf2f7);
  padding: 1rem;
}
/* a student's comment stands in one with its label */
.gbmainview .gb-teachersaid {
  box-sizing: border-box;
  margin-block-end: 1rem;
  border: 1px solid var(--stem-info-edge, #b3c5d6);
  border-radius: var(--stem-panel-radius, 12px);
  background: var(--stem-info-fill, #edf2f7);
  padding: 1rem;
}
.gbmainview .gb-teachersaid div.fbbox:not([contenteditable]):not(.mce-content-body) {
  margin-inline: 0;
  border: 0;
  background: none;
  padding: 0;
}
.gbmainview div.fbbox:not([contenteditable]) > p:last-child {
  margin-bottom: 0;
}
/* a focused field scrolls clear of the floating save bar */
html:has(.gb-savebar) {
  scroll-padding-block-end: 7rem;
}
.gb-savebar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  padding: 10px 0;
  background: var(--stem-paper, #fff);
  border-top: 1px solid var(--stem-border, #ccc);
}
.gb-savebar button {
  margin: 0;
}
body.stem-paper-shell .midwrapper .gb-savebar > button.primary.stem-busy:disabled {
  border-color: var(--stem-action, #234a72);
  background: var(--stem-action, #234a72);
  color: #fff;
}
.stem-paper-shell .midwrapper .gb-savebar > .gb-saveonly {
  padding-inline: .5rem;
  border-color: transparent;
  background: none;
  text-decoration: underline;
}
body.stem-paper-shell .midwrapper .gb-savebar > button.gb-saveonly:disabled {
  border-color: transparent;
  background: none;
  color: var(--stem-quiet, #555);
  text-decoration: none;
}
@media (max-width: 640px) {
  .gb-savebar {
    gap: 4px;
  }
  .stem-paper-shell .midwrapper .gb-savebar > button:first-child {
    flex: 1 1 0;
    padding-inline: .5rem;
  }
  /* what was saved, or is being saved, on a line of its own over the button */
  .gb-savebar > .gb-saved:not(:empty) {
    flex: 1 1 100%;
    order: -1;
  }
}
.gb-after {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin-top: 8px;
}
.gb-tick::before {
  content: "\2713";
}
.gb-saved {
  font-weight: bold;
}
.floatrightbutton {
  position: fixed;
  right: 10px;
  bottom: 10px;
  text-align: center;
  z-index: 10;
}
.bigquestionwrap {
  border: 1px solid #ccc;
  margin-bottom: 16px;
  border-radius: var(--stem-panel-radius, 4px);
}
.gb-questions .bigquestionwrap > .headerpane:first-child {
  border-start-start-radius: inherit;
  border-start-end-radius: inherit;
}
.gb-questions .bigquestionwrap > .headerpane:first-child:has(> .gb-unfold[aria-expanded="false"]) {
  border-radius: inherit;
}
.gb-questions .bigquestionwrap :is(.headerpane, .questionpane > .question, .scoredetails) {
  padding-inline: 1rem;
}
.gb-questions .bigquestionwrap .questionpane {
  margin-inline: 0;
}
.bigquestionwrap .headerpane {
  padding: 8px;
  background-color: #eee;
}
.bigquestionwrap .drill-history {
  background-color: #fff;
}
.drill-history ul {
  list-style-type: none;
  padding-left:10px;
}
.hoverbox {
  background-color: #fff; z-index: 9; box-shadow: 0px -3px 5px 0px rgb(0 0 0 / 75%);
}
#showopts label {
  margin-right: 8px;
  user-select: none;
}
.sidebyside {
  display:flex;
  flex-wrap:nowrap;
}
.scrollpane {
  width: 100%;
}
.sidepreview {
  width: 0%;
}
.sidebysideon .sidepreview {
  border-left: 1px solid #ccc;
  padding: 10px;
}
.sidebysideon > div {
  width: 50%;
}
.sidepreview .viewworkwrap {
  margin: 15px 0;
}
</style>
