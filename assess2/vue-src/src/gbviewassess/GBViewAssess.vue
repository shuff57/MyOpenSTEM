<template>
  <div id="app" role="main">
    <div v-if="!assessInfoLoaded">
      {{ $t('loading') }}
    </div>
    <div v-else-if="orderUnknown" role="alert">
      <p>{{ $t('gradebook-order_unknown') }}</p>
      <a ref="refreshAttempts" class="abutton primary" :href="attemptsUrl">{{ $t('gradebook-refresh_attempts') }}</a>
    </div>
    <div v-else :class="['gbmainview', { 'gb-top': !ownWork }]" :inert="openingVersion || null" @keydown.enter.capture="saveFromFeedback">
      <template v-if="!ownWork">
        <div class="pagetitle stem-title-row gb-head">
          <h1 tabindex="-1"><span class="pii-full-name">{{ aData.userfullname }}</span></h1>
          <div v-if="(canEdit && waitingTotal > 1) || stepsStudents" class="stem-title-actions">
            <p v-if="canEdit && waitingTotal > 1" class="gb-left">
              <span>{{ $t('gradebook-position', { done: waitingDone, total: waitingTotal }) }}</span>
              <span class="stem-bar" aria-hidden="true"><span :style="{ inlineSize: (100 * waitingDone / waitingTotal) + '%' }"></span></span>
              <a
                v-if="nextWaiting && stillWaiting.length"
                class="gb-choose"
                :href="canSkip ? waitingUrl : null"
                :role="canSkip ? null : 'link'"
                :aria-disabled="canSkip ? null : 'true'"
              >{{ $t('gradebook-choose_student') }}</a>
            </p>
            <div v-else class="stem-stu-switch">
              <component :is="aData.prevstu ? 'a' : 'button'" class="abutton secondary" v-bind="stepTo(aData.prevstu)">
                <span aria-hidden="true">‹</span> {{ $t('gradebook-previous') }}<span class="sr-only">{{ ' ' + $t('gradebook-student') }}</span>
              </component>
              <span v-if="aData.stuplace" class="gb-stuplace">
                {{ $t('gradebook-place_of', { n: aData.stuplace, total: aData.stucount }) }}
                <small>{{ $t('gradebook-with_work') }}</small>
              </span>
              <component :is="aData.nextstu ? 'a' : 'button'" class="abutton secondary" v-bind="stepTo(aData.nextstu)">
                {{ $t('gradebook-next_short') }} <span aria-hidden="true">›</span><span class="sr-only">{{ ' ' + $t('gradebook-student') }}</span>
              </component>
            </div>
          </div>
        </div>
      </template>
      <template v-else>
        <!-- a student reading their own work: what it was, how they did, what the teacher said -->
        <h1>{{ aData.name }}</h1>
        <p class="gb-summary gb-yourscore">
          <span v-if="isPractice">{{ $t('gradebook-gb_score') }}: </span>
          <strong v-if="aData.gbscore === 'N/A'">{{ $t('gradebook-avail_' + aData.scoresingb) }}</strong>
          <strong v-else-if="!gradePending || Number(aData.gbscore) > 0">
            {{ gradePending ? $t('gradebook-score_so_far', { score: $score(aData.gbscore, aData.points_possible) })
              : $score(aData.gbscore, aData.points_possible) }}
          </strong>
          <strong v-if="gradePending" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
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
          :label="$t('gradebook-assignment_feedback')"
          :show="true"
          :canedit="false"
          :value="assessFeedback"
        />
      </template>

      <template v-if="!ownWork">
        <p class="gb-summary gb-facts">
          <strong>{{ aData.name }}</strong>
          <span v-if="!isPractice && !oneScore && (ungradedCount === 0 || Number(aData.gbscore) > 0)" class="gb-total">
            <strong>{{ $score(aData.gbscore, aData.points_possible) }}</strong>
          </span>
          <span v-if="!isPractice">{{ turnedIn }}</span>
          <span v-if="aData.assess_excused">{{ $t('gradebook-assess_excused') }}</span>
          <!-- with one question, its own heading already says so -->
          <strong v-if="!isPractice && ungradedCount > 0 && curQuestions.length > 1" class="gb-todo">{{ $t('gradebook-to_grade') }}</strong>
        </p>
        <!-- which questions to look at, and why -->
        <p v-if="rightCount !== null && rightCount === curQuestions.length" class="gb-sorts">{{ $t('gradebook-all_right', { n: rightCount }) }}</p>
        <p v-else-if="rightCount !== null" class="gb-sorts">
          <span v-for="sort in lookAt" :key="sort.words" role="group" :aria-label="$t(sort.words)">
            <span>{{ $t(sort.words) }}:</span>
            <a v-for="n in sort.questions" :key="n" :href="'#qwrap' + n" :aria-label="$t('gradebook-see_question', { n: n })">{{ n }}</a>
          </span>
        </p>
      </template>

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
        <button v-if="nextUrl && dirty" type="button" class="linkbutton" :disabled="!canSave" @click="saveAndStay">
          {{ $t('gradebook-save_stay') }}
        </button>
        <button v-if="aData.can_message" type="button" class="linkbutton" @click="msgStu">
          {{ $t('gradebook-msg_student') }}
        </button>
        <button v-if="viewFull" type="button" class="linkbutton" @click="revealGeneral">
          {{ $t('gradebook-add_general') }}
        </button>
      </div>
      <!-- nobody passed over is out of reach -->
      <div v-if="canEdit && nextWaiting && stillWaiting.length > 1" class="gb-more-links">
        <strong>{{ $t('gradebook-still_to_grade') }}</strong>
        <template v-for="work in stillWaiting.slice(0, 12)" :key="work.url">
          <span v-if="work.here" aria-current="page">{{ work.name }}</span>
          <a v-else :href="work.url + '&of=' + waitingTotal">{{ work.name }}<template v-if="work.assignment">, {{ work.assignment }}</template></a>
        </template>
        <a v-if="stillWaiting.length > 12 || !hasCrumb" :href="waitingUrl">{{ $t('gradebook-see_all', { n: stillWaiting.length }) }}</a>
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
              :key = "'override' + undone"
              :value = "aData.scoreoverride"
              @input = "setScoreOverride"
              @keyup.enter="submitForm"
            /> {{ $t('gradebook-out_of', { n: aData.points_possible }) }}
          </span>
          <span v-else-if="canEdit && gradePending && !(Number(aData.gbscore) > 0)">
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
        <strong v-if="!canEdit && gradePending" class="gb-todo">{{ $t(ownWork ? 'gradebook-not_graded' : 'gradebook-to_grade') }}</strong>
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
      <div v-else class="gbmainview" @focusin="fitReview" @input="fitReview">
        <div>
          <span v-if="isPractice">{{ $t(ownWork ? 'gradebook-practice_note' : 'gradebook-practice_review') }}</span>
          <span v-else-if="aData.assess_versions.length > 1">{{ scoreCalc }}</span>
          <div>
            <gb-assess-select
              style = "display: inline-block"
              :inert="isSaving || null"
              v-if = "(viewFull || aData.submitby === 'by_assessment') && aData.assess_versions.length > 1"
              :versions = "aData.assess_versions"
              :submitby = "submissionMode"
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
            <template v-if="!isByQuestion && canEdit && aData.keepscore === 'last' && curAver < lastAttempt">
              <button
                type="button"
                :disabled="mustSaveBeforeMove || !canSubmit || isSaving"
                :aria-describedby="mustSaveBeforeMove ? 'gb-before-move' : null"
                @click="setVerAsLast"
              >
                {{ $t('gradebook-set_as_last') }}
              </button>
              <span v-if="mustSaveBeforeMove" id="gb-before-move">{{ $t('gradebook-save_before_move') }}</span>
            </template>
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

        <!-- while a save is on its way the score boxes wait (GbScoreDetails); the student's work can still be read -->
        <div v-if="viewFull" :class="['gb-questions', { 'gb-teacher': canEdit }]">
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
          <template v-for = "{ qn, qdata, group } in questionOrder" :key = "qn">
          <!-- a student with something wrong meets that first; what is right waits in one line under it -->
          <h2 v-if="group === 'again'" class="gb-group">{{ $t('gradebook-look_again', { n: again.length }) }}</h2>
          <h2 v-else-if="group === 'right'" class="gb-group">
            <button
              type="button"
              class="linkbutton gb-rightall"
              :aria-expanded="rightOpen ? 'true' : 'false'"
              @click="rightOpen = !rightOpen"
            ><span class="gb-tick" aria-hidden="true"></span> {{ $t('gradebook-right_group', { n: curQuestions.length - again.length }) }}</button>
          </h2>
          <div
            :id = "'qwrap' + (qn+1)"
            :class = "{ 'gb-put-away': grouped && !rightOpen && !again.includes(qn) }"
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
                <strong>
                  {{ $t('question_n', {n: qn+1}) }}
                </strong>
                <span v-if="wentHow(qn) !== null" :class="['gb-verdict', wentHow(qn).look]">
                  <span v-if="wentHow(qn).mark" :class="wentHow(qn).mark" aria-hidden="true"></span>
                  {{ $t(wentHow(qn).words) }}
                </span>
                <em v-if="qdata[curQver[qn]].extracredit" class="small subdued">
                  {{ $t('extracredit') }}
                </em>

                <gb-question-select
                  v-if = "aData.submitby === 'by_question' && qdata.length > 1"
                  :inert = "isSaving || null"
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
                <strong v-if="!isPractice && isUngraded(qdata[curQver[qn]])" class="gb-todo">{{ $t(ownWork ? 'gradebook-not_graded' : 'gradebook-to_grade') }}</strong>
                <span v-if="qdata[curQver[qn]].useda11yalt"> ({{ $t('gradebook-a11yalt') }})</span>
                <button
                  v-if="canFold(qn)"
                  type="button"
                  class="linkbutton gb-unfold"
                  :aria-expanded="isFolded(qn) ? 'false' : 'true'"
                  :aria-label="$t(isFolded(qn) ? 'gradebook-show_question' : 'gradebook-hide_question', { n: qn + 1 })"
                  @click="unfolded[qn] = !unfolded[qn]"
                ></button>
                <!-- the score box and the question's menu come here from GbScoreDetails -->
                <div v-if="canEdit" :id="'qscore' + qn" class="gb-headbox"></div>
                <span v-if="canEdit && !grading && dirty && canSave && !isFailed" class="gb-enter">{{ $t('gradebook-enter_saves') }}</span>
                <div v-if="canEdit" :id="'qmenu' + qn" class="gb-headmenu"></div>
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
              <!-- Let a student read a note on this question before scrolling through the answer choices. -->
              <div v-if="ownWork" :id="'qnote' + qn" class="scoredetails gb-note-top"></div>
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
                :floating = "op_floatingSB"
                :qdata = "qdata[curQver[qn]]"
                :qn = "qn"
                :says-enter = "saysEnter"
                :score-action = "needsScore ? '' : scoreAction"
                :next-action = "nextAction"
                :score-blank="canEdit && blanks.includes(qn)"
                @submitform = "submitForm"
              />
              <p v-if="practises(qn)" class="gb-practice">
                <a :class="['abutton', { primary: qn === firstToPractise }]" :href="practiceUrl + '&q=' + (qn + 1)">{{ $t('gradebook-practice_question', { n: qn + 1 }) }}</a>
                <span v-if="qn === firstToPractise">{{ $t('gradebook-practice_note') }}</span>
              </p>
              <!-- With feedback, offer practice before revealing the solution. -->
              <div v-if="ownWork" :id="'qkey' + qn" class="gb-key"></div>
            </div>
          </div>
          </template>
          <inter-question-text-list
            pos="after"
            :qn="lastQ"
            :active = "!hidetexts"
            v-show = "!hidetexts"
            :lastq = "lastQ"
            :textlist = "textList"
          />
        </div>
        <div v-if="canEdit && !isPractice && (attemptScoreDiffers || (ungradedCount > 0 && curQuestions.length > 1))">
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
        <!-- the shared save bar: the button, then what it saves. It is there from the start and keeps the same room whatever
             it says, so nothing under a finger moves. -->
        <div
          v-if="canEdit && !(openingVersion && isSaving)"
          ref="saveBar"
          class="stem-bottom-bar stem-save-bar gb-savebar"
          :class="{ 'gb-review-bar': !grading, 'gb-save-failed': isFailed }"
        >
          <button
            v-if="mainDo"
            ref="mainDo"
            type="button"
            :class="['primary', { 'stem-busy': mainDo.busy }]"
            :style="{ minInlineSize: isSaving ? mainWidth : null }"
            :disabled="mainDo.busy || mainDo.off || null"
            :aria-label="mainDo.name ? mainDo.words + ': ' + mainDo.name : null"
            @click="mainDo.act"
          ><span>{{ mainDo.words }}
              <small v-if="mainDo.hint">{{ mainDo.hint }}</small>
              <small v-else-if="isSaving && retryIn" aria-hidden="true">{{ $t('gradebook-retry_here') }}</small>
            </span></button>
          <a
            v-if="hasSkip"
            :href="canSkip ? nextUrl : null"
            :role="canSkip ? null : 'link'"
            :aria-disabled="canSkip ? null : 'true'"
            class="gb-skip"
          >{{ $t('gradebook-skip') }}<span class="sr-only">{{ ' ' + nextName }}</span></a>
          <span role="status" class="stem-save-said gb-saved">
            <template v-if="saysGraded">
              <span class="stem-done-mark gb-tick" aria-hidden="true"></span>
              <span id="gb-last-save">{{ $t('gradebook-saved_was', { name: justGraded.name, score: $points(justGraded.score, justGraded.points) }) }}</span>
              <a :href="gradedUrl" class="gb-change" aria-describedby="gb-last-save">{{ $t('gradebook-change_score') }}</a>
            </template>
            <template v-else>
              <span v-if="justSaved && !dirty" class="stem-done-mark gb-tick" aria-hidden="true"></span>
              <span>{{ barSays }}
                <span v-if="isSaving && retryIn" class="sr-only">{{ $t('gradebook-retry_soon', { n: retryIn + savingFor }) }}</span>
                <span v-if="isSaving && savingFor >= 5" class="gb-wait-time" aria-hidden="true">
                  {{ $t('gradebook-waited', { n: savingFor }) }}
                  <template v-if="retryIn">{{ $t('gradebook-retry_in', { n: retryIn }) }}</template>
                </span>
              </span>
            </template>
          </span>
          <span v-if="mainDo?.name" class="gb-nextname" aria-hidden="true">{{ $t('gradebook-grade_next', { name: mainDo.name }) }}</span>
          <button v-if="canUndo" type="button" class="linkbutton" @click="undo">{{ $t('gradebook-undo') }}</button>
          <a v-if="!grading && justSaved && !dirty && goesToNextStudent" class="abutton secondary" v-bind="stepTo(aData.nextstu)">{{ $t('gradebook-next_student') }}</a>
        </div>
        <div v-if="ownWork" id="gb-more-last"></div>
        <p v-if="canPractice && !someToPractise" class="gb-practice-note">{{ $t('gradebook-practice_note') }}</p>
        <div v-if="!canEdit" class="gb-after">
          <a v-if="canPractice" :class="someToPractise ? null : 'abutton primary'" :href="practiceUrl">{{ $t('gradebook-practice_again') }}</a>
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
        <gb-clear-attempts :must-save="mustSaveBeforeMove" :busy="!canSubmit || isSaving" />
      </div>
    </div>
    <p v-if="openingVersion" role="status" class="gb-loading-version">{{ $t('loading') }}</p>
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
import { store, actions, lastAttemptIndex, freshAttemptsUrl } from './gbstore';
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

const RETRY_AFTER_S = 10;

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
      rightOpen: false, // the group of them
      savedFilters: false,
      savingFor: 0,
      wentTo: false, // where the last save was to go on to
      mainWidth: null, // the main button keeps its width while it says "Saving"
      gradingRun: false, // keep the teacher's place when they open practice in the middle of grading
      pendingBeforePractice: false,
      sayGraded: false,
      shown: {}, // which version of each question is on screen
      rightAtFirst: {}, // questions that were right when they came on screen: these fold for a teacher
      justGraded: window.stemJustGraded || null,
      gradedAttempt: '',
      // a score looked up to be changed is a review, even while other work waits
      nextWaiting: window.stemNextWaiting && (/[?&]of=\d/.test(window.location.search) || window.stemNextWaiting.waiting.some(work => work.here)) ?
        window.stemNextWaiting : null,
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
    isPractice () {
      return store.ispractice;
    },
    submissionMode () {
      // Practice works one question at a time. Keep the quiz attempts numbered in the menu.
      return store.orig_submitby || this.aData.submitby;
    },
    gradePending () {
      // The queue and the gradebook refer to submitted work, even while looking at practice.
      return this.isPractice ? this.pendingBeforePractice && !this.aData.hasOwnProperty('scoreoverride') : this.ungradedCount > 0;
    },
    grading () {
      return this.gradingRun && !this.isPractice;
    },
    canSubmit () {
      return (!store.inTransit);
    },
    openingVersion () {
      return store.openingVersion;
    },
    lastAttempt () {
      return lastAttemptIndex();
    },
    mustSaveBeforeMove () {
      return this.dirty || this.isFailed || store.unsure;
    },
    orderUnknown () {
      return store.orderUnknown;
    },
    attemptsUrl () {
      return freshAttemptsUrl().href;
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
        this.countedVers.every(q => q.hasOwnProperty('gbscore') && q.gbscore !== 'N/A');
      return known ? this.curQuestions.length - this.notRight.length : null;
    },
    notRight () {
      return this.curQuestions.map((q, qn) => qn + 1).filter(n => !this.fullScore(this.countedVers[n - 1]));
    },
    // what a student has to look at: not right, or with a note from the teacher
    again () {
      return this.curQuestions.map((q, qn) => qn).filter(qn => !this.fullScore(this.countedVers[qn]) || this.countedVers[qn].feedback);
    },
    // text written between the questions only makes sense in their own order
    grouped () {
      return Boolean(this.ownWork) && this.rightCount !== null && this.notRight.length > 0 && this.again.length < this.curQuestions.length &&
        (this.hidetexts || this.textList.length === 0);
    },
    questionOrder () {
      const all = this.curQuestions.map((qdata, qn) => ({ qn, qdata, group: '' }));
      if (!this.grouped) {
        return all;
      }
      const again = all.filter(q => this.again.includes(q.qn));
      const right = all.filter(q => !this.again.includes(q.qn));
      again[0].group = 'again';
      right[0].group = 'right';
      return again.concat(right);
    },
    firstToPractise () {
      return this.questionOrder.map(q => q.qn).find(qn => this.practises(qn));
    },
    someToPractise () {
      return this.firstToPractise !== undefined;
    },
    // the line over the title is a way back already
    hasCrumb () {
      return document.getElementById('stem-crumb') !== null;
    },
    waitingUrl () {
      // Choosing Save in the leave dialog can shrink the list after this URL is read.
      const round = this.nextWaiting ? '&of=' + this.waitingTotal : '';
      return store.APIbase + '../course/report-ungraded.php?cid=' + store.cid + round;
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
    // how many things a save would keep, or undo take back
    changeCount () {
      const scores = Object.keys(store.scoreOverrides).filter(key => key !== 'gen').map(key => key.split('-')[1])
        .concat(Object.keys(store.badScores).map(key => key.split('-')[0]));
      const whole = store.scoreOverrides.hasOwnProperty('gen') || (this.showOverride && this.assessOverride !== '');
      return new Set(scores).size + Object.keys(store.feedbacks).length + (whole ? 1 : 0) + (this.releaseOnSave ? 1 : 0);
    },
    // questions on screen that wait for a grade and have no score typed in yet
    blanks () {
      if (this.isPractice || this.ungradedCount === 0 || String(store.scoreOverrides.gen || this.assessOverride || '') !== '') {
        return [];
      }
      return this.curQuestions.map((q, qn) => qn).filter(qn => {
        const qdata = this.curQuestions[qn][this.curQver[qn]];
        const typed = pn => String(store.scoreOverrides[[store.curAver, qn, this.curQver[qn], pn].join('-')] ?? '') !== '';
        return needsGrade(qdata) && !(qdata.singlescore ? typed(0) :
          qdata.parts.every((part, pn) => !part || part.req_manual !== true || typed(pn)));
      });
    },
    // nothing here to save yet, or a typo where the score goes. A comment, or a score on another question, can be saved
    // while an answer has no score: the button then saves and stays, and does not go on past it.
    needsScore () {
      return this.blanks.length > 0 && (!this.dirty || this.badScore);
    },
    // while grading, the main button goes on to here
    nextUrl () {
      if (!this.grading) {
        return '';
      } else if (this.nextWaiting) {
        return this.nextWaiting.url + '&of=' + this.waitingTotal;
      }
      return this.goesToNextStudent ? this.stepTo(this.aData.nextstu).href : '';
    },
    nextName () {
      return this.nextWaiting ? this.nextWaiting.name : '';
    },
    retryIn () {
      return !store.leaving && this.savingFor >= 5 ? Math.max(0, RETRY_AFTER_S - this.savingFor) : 0;
    },
    nextAction () {
      const saveNext = this.nextWaiting ? 'gradebook-save_next' : 'gradebook-savenext';
      return this.$t(this.nextUrl ? saveNext : 'gradebook-save');
    },
    scoreAction () {
      return this.needsScore || !this.blanks.length ? this.nextAction : this.$t('gradebook-save');
    },
    // the bar's filled button; Enter in a score box does the same
    mainDo () {
      const rest = { words: this.$t('gradebook-save'), off: true }; // nothing to save
      if (this.isSaving) {
        return this.savingFor >= RETRY_AFTER_S && !store.leaving ? { words: this.$t('gradebook-try_again'), act: this.trySaveAgain } :
          {
            words: this.$t('gradebook-saving'),
            busy: true
          };
      } else if (this.isFailed) {
        return { words: this.$t('gradebook-try_again'), act: () => this.submitChanges(false, this.wentTo), off: !this.canSave };
      } else if (!this.grading) {
        return this.dirty ? { words: this.$t('gradebook-save'), act: () => this.submitChanges(false), off: !this.canSave } : rest;
      } else if (this.needsScore) {
        return {
          words: this.scoreAction,
          off: true,
          hint: this.saysGraded ? this.$t('gradebook-give_score') : ''
        };
      } else if (this.blanks.length > 0) {
        return { words: this.$t('gradebook-save'), act: () => this.submitChanges(false), off: !this.canSave };
      } else if (this.dirty) {
        return this.nextUrl ?
          { words: this.scoreAction, name: this.nextName, act: () => this.submitChanges(false, this.nextUrl), off: !this.canSave } :
          { words: this.$t('gradebook-save'), act: () => this.submitChanges(false), off: !this.canSave };
      } else if (this.nextUrl) {
        return { words: this.nextName ? this.$t('gradebook-grade_next', { name: this.nextName }) : this.$t('gradebook-next_student'), act: () => { window.location = this.nextUrl; }, off: !this.canSubmit };
      }
      return this.fromWaiting && this.hasExit ? { words: this.$t('gradebook-back_waiting'), act: this.exit } : rest;
    },
    // the key that does it too, while a score is what the page waits for; a phone has no use for it
    saysEnter () {
      return this.grading && (this.blanks.length > 0 || this.dirty) && !this.isSaving && !this.isFailed && !this.badScore && !this.saysGraded;
    },
    canUndo () {
      // after a save that got no answer nobody can say what undoing would bring back
      return !this.grading && this.dirty && !this.isSaving && !this.isFailed && !store.unsure;
    },
    // the way past an answer keeps its place from the first look at it until its score is saved
    hasSkip () {
      return this.nextUrl !== '' && (this.blanks.length > 0 || this.dirty || this.isSaving || this.isFailed);
    },
    canSkip () {
      return !this.isSaving && !this.isFailed;
    },
    // on the page after a save: whose score it was, and the way back to it, until something is changed here
    saysGraded () {
      return this.sayGraded && !this.dirty && !this.isSaving && !this.isFailed && !this.justSaved && !this.badScore;
    },
    whatIsSaved () {
      const name = this.aData.userfullname;
      const scores = Object.keys(store.scoreOverrides).length;
      return scores === 0 ? this.$t('gradebook-saving_changes', { name }) : this.$t('gradebook-saving_score', { n: scores, name });
    },
    barSays () {
      if (store.leaving) {
        return this.$t('gradebook-opening_next');
      } else if (this.isSaving) {
        return this.savingFor >= 5 ? this.$t('gradebook-slow') : this.whatIsSaved;
      } else if (this.isFailed) {
        return this.$t('gradebook-save_fail');
      } else if (this.badScore) {
        return this.$t('gradebook-not_a_number');
      } else if (this.grading && this.blanks.length > 0) {
        return this.needsScore ? this.$t('gradebook-give_score') : this.$t('gradebook-n_blank', { n: this.blanks.length });
      } else if (this.dirty) {
        return this.grading ? '' : this.$t('gradebook-n_not_saved', { n: this.changeCount });
      } else if (!this.justSaved) {
        return this.grading ? '' : this.$t('gradebook-no_changes');
      } else if (this.isPractice) {
        return this.$t('gradebook-saved');
      } else if (this.fromWaiting && !window.stemNextWaiting) {
        return this.$t('gradebook-saved') + '. ' + this.$t('gradebook-all_graded');
      } else if (!this.nextWaiting && this.aData.gbscore !== 'N/A' && (this.ungradedCount === 0 || Number(this.aData.gbscore) > 0)) {
        return this.$t('gradebook-saved_score', { score: this.$score(this.aData.gbscore, this.aData.points_possible) });
      }
      return this.$t('gradebook-saved');
    },
    gradedUrl () {
      const from = window.location.search.match(/[?&](from=\w+)/);
      return 'gbviewassess.php?cid=' + store.cid + '&aid=' + this.justGraded.aid + '&uid=' + this.justGraded.uid + (from ? '&' + from[1] : '') +
        this.gradedAttempt + (this.nextWaiting ? '&of=' + this.waitingTotal : '');
    },
    // questions without full credit, by what went wrong
    lookAt () {
      const sorts = ['wrong', 'partly', 'answered', 'not_turned_in', 'unanswered'].map(sort => ['gradebook-' + sort, []]);
      this.notRight.forEach(n => {
        const qdata = this.curQuestionVers[n - 1];
        const words = Number(qdata.gbscore) > 0.002 ? 'gradebook-partly' : (this.wasTried(qdata) ? 'gradebook-wrong' : this.notTried(qdata));
        sorts.find(sort => sort[0] === words)[1].push(n);
      });
      return sorts.filter(sort => sort[1].length > 0).map(([words, questions]) => ({ words, questions }));
    },
    // the questions on screen, by version: another one starts as its own page does
    onScreen () {
      return store.assessInfo === null || !this.viewFull || !this.aData.assess_versions.length ? '' : store.curAver + ':' + store.curQver.join('-');
    },
    waitsHere () {
      return store.assessInfo !== null && Boolean(this.canEdit) && !this.isPractice && this.ungradedCount > 0;
    },
    undone () {
      return store.undone;
    },
    goesToNextStudent () {
      return !this.nextWaiting && !this.fromWaiting && Boolean(this.aData.nextstu);
    },
    stillWaiting () {
      return this.nextWaiting.waiting.filter(work => !work.here || this.gradePending);
    },
    turnedIn () {
      if (!(this.aData.lastchange > 0)) {
        return this.$t('gradebook-not_submitted') + '. ' + this.$t('gradebook-due') + ': ' + this.aData.enddate_disp;
      }
      const all = this.viewFull && !this.isUnsubmitted && this.aData.assess_versions.length > 0 &&
        this.curQuestions.every((q, qn) => q[this.curQver[qn]].parts.some(part => part && part.try > 0));
      if (!all) {
        return this.lastchangeLine + '. ' + this.$t('gradebook-due') + ': ' + this.aData.enddate_disp;
      }
      // the time it came in is in the page's menu
      return this.aData.lastchange > this.aData.enddate ? this.$t('gradebook-turned_in_late', { date: this.aData.lastchange_disp }) :
        this.$t('gradebook-turned_in');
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
    // the try each question's score comes from. A student who opens another try is still told how they did, and the
    // questions stay where they are; a teacher grades the try on screen, so there it is that one.
    countedVers () {
      return !this.ownWork ? this.curQuestionVers : this.curQuestions.map(tries => tries.find(q => q.scored) || tries[tries.length - 1]);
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
        const exact = qdata.exact_completion === true;
        const raw = Math.abs(qdata.rawscore);
        let showit = true;
        if (this.hide100 && qdata.score > qdata.points_possible - 0.002) {
          showit = false;
        } else if (this.hidePerfect && (exact ? raw === 1 : raw > 0.998)) {
          showit = false;
        } else if (this.hideUnanswered && qdata.parts.reduce((a, c) => Math.max(a, c.try), 0) === 0) {
          showit = false;
        } else if (this.hideZero && (exact ? raw === 0 : raw < 0.002)) {
          showit = false;
        } else if (this.hideNonzero && (exact ? raw > 0 && raw < 1 : raw > 0.002 && raw < 0.998)) {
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
      return this.waitingTotal - left - (this.gradePending ? 1 : 0);
    },
    isSaving () {
      return store.saving === 'saving' || store.leaving;
    },
    isFailed () {
      return store.saving === 'save_fail';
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
      return this.countedVers.filter(needsGrade).length;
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
    // A phone keyboard may shrink just the visible part of the page. Keep the same sticky
    // bar above it, and leave the score (or the line being typed) clear of the bar.
    fitReview (event) {
      const bar = this.$refs.saveBar;
      if (!bar || this.grading) { return; }
      const view = window.visualViewport;
      const inset = view?.scale === 1 ? Math.max(0, window.innerHeight - view.offsetTop - view.height) : 0;
      bar.style.insetBlockEnd = inset ? inset + 'px' : '';
      if (event.type === 'scroll') { return; } // let the teacher pan away from the box
      const box = document.activeElement;
      if (!box?.matches('.gb-scorerow input, .fbbox')) { return; }
      const top = (view?.scale === 1 ? view.offsetTop : 0) + 8;
      const room = window.innerHeight - inset - bar.offsetHeight - 8;
      const rect = box.getBoundingClientRect();
      let start = rect.top;
      let edge = rect.bottom;
      if (box.isContentEditable) {
        // The inline feedback toolbar sits in the margin below the editor. For a comment
        // taller than the screen, follow the caret instead of jumping to the last line.
        const toolbar = parseFloat(getComputedStyle(box).marginBottom);
        if (rect.height + toolbar > room - top) {
          const selection = window.getSelection();
          if (!selection?.rangeCount || !box.contains(selection.focusNode)) { return; }
          const caret = selection.getRangeAt(0).getBoundingClientRect();
          if (caret.height) {
            start = caret.top;
            edge = Math.min(rect.bottom, caret.bottom + 24);
          } else {
            start = top; // no caret bounds on an empty line
          }
        }
        edge += toolbar;
      }
      if (start < top) {
        window.scrollBy(0, start - top);
      } else if (edge > room) {
        window.scrollBy(0, edge - room);
      }
    },
    confirmSwitch (body, action) {
      if (store.unsure) {
        // The server may already have this edit. Discarding it locally could misstate the grade.
        store.confirmObj = {
          body: this.badScore ? 'gradebook-switch_fix' : 'gradebook-switch_retry',
          ok: this.badScore ? 'gradebook-leave_fix' : 'gradebook-save_stay',
          action: () => {
            if (this.badScore) {
              // Let the dialog restore its opener first.
              window.requestAnimationFrame(() => document.querySelector('.gbmainview input[aria-invalid="true"]')?.focus());
            } else {
              this.submitChanges(false);
            }
          }
        };
        return;
      }
      store.confirmObj = { body, ok: 'gradebook-discard_switch', action };
    },
    // Put focus back on the button before its menu closes. If the new version
    // has to load, that button becomes inert until the response arrives.
    switchFrom (id, warning, load) {
      const button = document.getElementById(id);
      button?.focus({ preventScroll: true });
      const open = () => {
        load();
        if (store.openingVersion) {
          this.versionButton = button;
        }
      };
      if (warning) {
        this.confirmSwitch(warning, open);
      } else {
        open();
      }
    },
    changeAssessVersion (val) {
      if (val === store.curAver) {
        return; // not a change - abort
      }
      const discard = this.dirty;
      this.switchFrom('assess_select', discard && 'gradebook-unsaved_warn',
        () => this.doChangeAssessVersion(val, discard ? this.discardAll : null));
    },
    doChangeAssessVersion (val, beforeSet) {
      if (val !== store.curAver) {
        this.hidetexts = true;
        if (this.aData.assess_versions[val].status === 3) {
          this.pendingBeforePractice = this.ungradedCount > 0;
          actions.loadGbAssessVersion(0, true, beforeSet);
        } else {
          actions.loadGbAssessVersion(val, false, beforeSet);
        }
      }
    },
    changeQuestionVersion (qn, val) {
      if (val === store.curQver[qn]) {
        return; // same value - abort
      }
      if (this.ownWork) {
        this.unfolded[qn] = true; // a try they chose to read does not fold away for being right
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
      this.switchFrom('qselect' + qn, hasUnsaved && 'gradebook-unsaved_question',
        () => actions.loadGbQuestionVersion(qn, val, false, hasUnsaved ? () => actions.discardQuestion(qn) : null));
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
      this.wentTo = typeof nextstu === 'string' ? nextstu : false;
      let go = this.wentTo;
      if (go !== false && go === this.nextUrl) {
        // the next page says whose score was saved, and a teacher who writes comments gets the box again
        go += '&was=' + [store.aid, store.uid, store.curAver, ...store.curQver].join('-') + (store.usedFeedback ? '&fb=1' : '');
      }
      actions.saveChanges(exit === true, go, this.releaseOnSave);
    },
    saveAndStay () {
      this.$refs.more.open = false;
      this.submitChanges(false);
    },
    // A line break belongs in the comment. The explicit shortcut saves on this same student.
    saveFromFeedback (event) {
      if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.isComposing ||
          event.defaultPrevented || !event.target.matches('.gb-comment-field textarea.fbbox, .gb-comment-field .fbbox[contenteditable="true"]')) {
        return;
      }
      // Handle just the shortcut before the rich editor can turn it into a paragraph.
      event.preventDefault();
      event.stopPropagation();
      if (!event.repeat && this.canEdit && this.dirty && this.canSave && !this.isSaving && !this.isFailed) {
        this.submitChanges(false);
      }
    },
    discardAll () {
      this.showOverride = false;
      this.assessOverride = '';
      this.releaseOnSave = false;
      actions.undoChanges();
    },
    undo () {
      const back = () => {
        this.discardAll();
        this.$nextTick(() => document.querySelector('.gb-head h1')?.focus({ preventScroll: true }));
      };
      // one score is typed again in a moment; more than that, or a comment, is not
      if (this.changeCount > 1 || Object.keys(store.feedbacks).length > 0) {
        store.confirmObj = { body: 'gradebook-undo_ask', params: { n: this.changeCount }, ok: 'gradebook-undo', action: back };
      } else {
        back();
      }
    },
    focusBlank (scroll) {
      const qn = this.blanks[0];
      if (qn !== undefined) {
        [...document.querySelectorAll('#scorebox' + qn + ', [id^="scorebox' + qn + '-"]')].find(box => box.value === '')?.focus({ preventScroll: !scroll });
      }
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
    // Enter does what the filled button does
    submitForm () {
      if (this.mainDo && !this.mainDo.busy && !this.mainDo.off) {
        this.mainDo.act();
      }
    },
    // homework is scored on the best version, but a later one may be waiting for a grade, or be the one asked for
    showWaitingVersions () {
      if (!this.canEdit || !this.isByQuestion) {
        return;
      }
      const query = window.location.search.match(/[?&]qv=([\d-]+)/);
      const asked = query === null ? [] : query[1].split('-').map(Number);
      this.curQuestions.forEach((versions, qn) => {
        const last = versions.length - 1;
        const show = asked[qn] <= last ? asked[qn] : (this.isUngraded(versions[last]) ? last : store.curQver[qn]);
        if (store.curQver[qn] !== show) {
          actions.loadGbQuestionVersion(qn, show);
        }
      });
    },
    isUngraded (qdata) {
      return !this.aData.hasOwnProperty('scoreoverride') && needsGrade(qdata);
    },
    hasScore (q) {
      return q.points_possible > 0 && q.hasOwnProperty('gbscore') && q.gbscore !== 'N/A' && !this.isUngraded(q);
    },
    fullScore (q) {
      return this.hasScore(q) && Number(q.gbscore) > q.points_possible - 0.002;
    },
    isFull (qn) {
      return this.fullScore(this.curQuestionVers[qn]);
    },
    isRight (qn) {
      return (this.ownWork || this.canFold(qn)) && this.isFull(qn);
    },
    // what the heading of a scored question says about it; the student and the teacher get the same words
    wentHow (qn) {
      const q = this.curQuestionVers[qn];
      if (!this.hasScore(q)) {
        return null;
      } else if (this.isFull(qn)) {
        return { words: 'gradebook-right', mark: 'gb-tick', look: 'gb-rightword' };
      } else if (Number(q.gbscore) > 0.002) {
        return { words: 'gradebook-partly' };
      }
      return this.wasTried(q) ? { words: 'gradebook-wrong', mark: 'gb-cross', look: 'gb-wrongword' } : { words: this.notTried(q) };
    },
    // an answer saved in a quiz still being taken counts as answered, as in the gradebook; in homework each answer has to be
    // turned in. A student's page is told that an answer is saved, a teacher's also what it is.
    notTried (qdata) {
      if (!qdata.autosaves && !qdata.hasautosaves) {
        return 'gradebook-unanswered';
      }
      return this.aData.submitby === 'by_assessment' ? 'gradebook-answered' : 'gradebook-not_turned_in';
    },
    wasTried (qdata) {
      return qdata.parts.some(part => part && part.try > 0);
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
    // a right answer takes one line, unless the teacher wrote something on it. For a teacher that is settled when the page
    // opens, so nothing folds or unfolds under the score being changed.
    canFold (qn) {
      const qdata = this.curQuestionVers[qn];
      return this.curQuestions.length > 1 && !qdata.feedback &&
        (this.ownWork ? this.isFull(qn) : Boolean(this.rightAtFirst[qn]) && qdata.parts.some(part => part && part.try > 0));
    },
    isFolded (qn) {
      return this.canFold(qn) && !this.unfolded[qn];
    },
    exit () {
      this.leave(window.exiturl);
    },
    leave (url) {
      this.guard.leave(url);
    },
    clearAttempts (type) {
      store.clearAttempts.type = type;
      store.clearAttempts.show = true;
    },
    setVerAsLast () {
      store.confirmObj = {
        body: 'gradebook-setaslast_warn',
        action: () => {
          if (!this.mustSaveBeforeMove && this.canSubmit && !this.isSaving) {
            actions.setVerAsLast();
          }
        }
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
      this.leave(url);
    },
    // what leaving with something not saved asks
    leaveWords () {
      const say = key => this.$t('gradebook-' + key);
      if (this.isSaving) {
        return { title: say('leave_saving'), body: say('leave_saving_body'), stay: say('leave_wait'), leave: say('leave_anyway') };
      } else if (this.badScore) {
        return { title: say('leave_bad'), body: say('leave_bad_body'), stay: say('leave_fix'), leave: say('leave_drop') };
      }
      return { title: say('leave_ask'), body: this.$t('gradebook-n_not_saved', { n: this.changeCount }) + '.',
        save: say('save'), stay: say('leave_stay'), leave: say('leave_drop') };
    },
    clearError () {
      store.errorMsg = null;
      this.restoreVersionFocus();
    },
    restoreVersionFocus () {
      const button = this.versionButton;
      this.versionButton = null;
      this.$nextTick(() => {
        if (document.activeElement === document.body && button?.isConnected) {
          button.focus();
        }
      });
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
    this.guard = window.stemSaveBar.guard({
      // on the way to the next student everything is saved
      dirty: () => store.assessInfo !== null && this.dirty && !store.leaving,
      words: this.leaveWords,
      save: url => this.submitChanges(false, url)
    });
    store.wantsFeedback = /[?&]fb=1/.test(window.location.search);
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
      // "Saved" is news once, not each time the page is loaded again
      if (this.justGraded || store.wantsFeedback) {
        // the attempt, and the version of each question, that was on screen when it was saved
        const was = window.location.search.match(/[?&]was=\d+-\d+-(\d+)-([\d-]+)/);
        this.gradedAttempt = was ? '&av=' + was[1] + '&qv=' + was[2] : '';
        window.history.replaceState(window.history.state, '', window.location.href.replace(/&(was=[\d-]+|fb=1)/g, ''));
      }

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
          if (av !== null && av !== store.curAver && av < store.assessInfo.assess_versions.length) {
            this.doChangeAssessVersion(av);
          }
          this.showWaitingVersions();
        });
      });
    }
  },
  mounted () {
    window.visualViewport?.addEventListener('resize', this.fitReview);
    window.visualViewport?.addEventListener('scroll', this.fitReview);
    const filtercookie = window.readCookie('gvaf' + store.aid);
    if (filtercookie !== null && filtercookie.length > 0) {
      const cookieparts = filtercookie.split(',');
      if (cookieparts.indexOf('op_floatingSB') !== -1) {
        window.toggleScrollingScoreboxState(true);
      }
      this.$nextTick(window.sendLTIresizemsg);
    }
  },
  beforeUnmount () {
    window.visualViewport?.removeEventListener('resize', this.fitReview);
    window.visualViewport?.removeEventListener('scroll', this.fitReview);
  },
  updated () {
    this.$nextTick(window.sendLTIresizemsg);
  },
  watch: {
    dirty (changed) {
      // The first answer has no round size in its URL. Once editing starts, either
      // return link can save that answer, shrinking the list before it loads.
      if (changed && this.nextWaiting) {
        const list = document.getElementById('gb-waiting-list');
        if (list) {
          list.href = this.waitingUrl;
        }
        if (this.fromWaiting && this.hasExit) {
          window.exiturl = this.waitingUrl;
        }
      }
    },
    orderUnknown (unknown) {
      if (unknown) {
        this.$nextTick(() => this.$refs.refreshAttempts?.focus());
      }
    },
    openingVersion (loading) {
      if (!loading && this.versionButton && !this.hasError) {
        this.restoreVersionFocus();
        return;
      }
      // An automatic question load on the next student's page can temporarily
      // make the first empty score inert. Keep the keyboard there after it loads.
      if (!loading && this.saysGraded && !this.hasError && window.matchMedia('(hover: hover)').matches) {
        this.$nextTick(() => {
          if (document.activeElement === document.body) {
            this.focusBlank(false);
          }
        });
      }
    },
    // another version of a question, or a score taken away again, can be the first thing here that waits
    waitsHere (waits) {
      this.gradingRun = this.gradingRun || waits;
    },
    onScreen (now) {
      if (now === '' || this.ownWork || !this.canEdit) {
        return;
      }
      this.curQuestions.forEach((q, qn) => {
        const version = store.curAver + '-' + store.curQver[qn];
        if (this.shown[qn] !== version) {
          this.shown[qn] = version;
          this.unfolded[qn] = false;
          this.rightAtFirst[qn] = this.isFull(qn);
        }
      });
    },
    isSaving (saving) {
      if (saving) {
        this.mainWidth = this.$refs.mainDo ? this.$refs.mainDo.getBoundingClientRect().width + 'px' : null;
        this.focusBefore = document.activeElement;
        this.timeSave();
        return;
      }
      window.clearInterval(this.saveTimer);
      // what had the focus was switched off during the save
      this.$nextTick(() => {
        if (this.justSaved && this.blanks.length > 0) {
          this.focusBlank(true); // the next answer of this student
        } else if (document.activeElement === document.body) {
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
      if (loaded && this.canEdit) {
        this.gradingRun = this.waitsHere || Boolean(this.nextWaiting);
        if (this.justGraded) {
          this.$nextTick(() => {
            this.sayGraded = true; // after the box it stands in, so it is read out
            // on to the next score with the keyboard; on a touch screen this would open the keys over the answer
            if (window.matchMedia('(hover: hover)').matches) {
              this.focusBlank(false);
            }
          });
        }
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
  background: var(--stem-tint, #e6edf4);
  border-radius: var(--stem-radius, 6px);
  color: var(--stem-action, #234a72);
  font-size: .9em;
}
.gb-stuplace {
  text-align: center;
  line-height: 1.25;
}
.gb-stuplace > small {
  display: block;
  color: var(--stem-quiet, #3d3d3a);
  font-size: .875rem;
}
.gb-summary .gb-todo {
  margin-left: 0;
}
/* what it is, how it went and when it came in, on one line */
.gb-facts {
  display: block;
}
.gb-facts > :not(:first-child, .gb-todo)::before {
  content: "\B7";
  margin-inline: .4em;
  font-weight: 400;
}
.gb-facts strong {
  white-space: nowrap;
}
.gb-facts > strong:first-child {
  white-space: normal;
}
@media (max-width: 480px) {
  /* Keep the title together above the score and submission time. */
  .gb-facts > strong:first-child:has(+ .gb-total) {
    display: block;
  }
  .gb-facts > .gb-total::before {
    content: none;
  }
}
/* the numbers go to their questions, a finger wide each */
.gb-sorts, .gb-sorts > span {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: .5rem;
}
.gb-sorts > span + span {
  margin-inline-start: 1rem;
}
.gb-sorts a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
  border: 1px solid var(--stem-control-border, #8a857a);
  border-radius: var(--stem-radius, 6px);
  background: var(--stem-surface, #fff);
  font-weight: 600;
}
.stem-paper-shell .midwrapper .gbmainview .gb-sorts a:any-link {
  text-decoration: none;
}
.gb-yourscore strong:first-child {
  font-size: 1.3em;
}
.gb-yourscore > .gb-rightcount {
  flex: 1 1 auto;
}
.gb-rightcount a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-block-size: 2.75rem;
}
.gb-rightcount a[aria-label] {
  min-inline-size: 2.75rem;
}
.gb-teachersaid > span {
  font-weight: bold;
}
/* a right answer folds to its heading; it is drawn all the same, so opening it, and paper, show it whole */
.gb-questions:not(.gb-teacher) .bigquestionwrap > .headerpane:has(> .gb-unfold) {
  box-sizing: border-box;
  min-block-size: 3rem;
  padding-block: .7rem;
  position: relative;
  padding-inline-end: 3rem; /* the button's own room, however far the words before it wrap */
}
/* the whole bar opens the question */
.bigquestionwrap > .headerpane > .gb-unfold::before {
  content: "";
  position: absolute;
  inset: 0 -1rem 0 -80rem;
}
.gb-teacher .bigquestionwrap > .headerpane > .gb-unfold::before {
  inset: 0;
}
.gb-questions:not(.gb-teacher) .bigquestionwrap:has(.gb-unfold) {
  overflow: hidden;
}
/* the list of tries reaches past a folded question while it is open */
.gb-questions:not(.gb-teacher) .bigquestionwrap:has(> .headerpane .menubutton [aria-expanded="true"]) {
  overflow: visible;
}
.gb-questions:not(.gb-teacher) .bigquestionwrap > .headerpane:has(.menubutton [aria-expanded="true"]) > .gb-unfold::before {
  display: none;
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
/* pressed itself, not the bar it stands on */
.bigquestionwrap > .headerpane > :not(.gb-headmenu):has(> .menubutton) {
  position: relative;
  z-index: 1;
}
.bigquestionwrap > .headerpane > :not(.gb-headmenu):has(> .menubutton [aria-expanded="true"]) {
  z-index: 2;
}
.gb-teacher .bigquestionwrap > .headerpane > .gb-unfold {
  order: 1;
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
  padding: 0;
  text-align: center;
}
.gb-questions:not(.gb-teacher) .bigquestionwrap > .headerpane > .gb-unfold {
  position: absolute;
  inset-block-start: 0;
  inset-inline-end: 1rem;
  block-size: 100%;
  max-block-size: 3rem;
  min-inline-size: 2.75rem;
  padding-inline: 0;
  text-align: end;
}
.gb-verdict {
  margin-inline-start: .5rem;
  white-space: nowrap;
}
.gb-questions .headerpane > .gb-headscore {
  margin-inline-start: .75rem;
}
.gb-wrongword {
  color: var(--stem-danger, #a12b2b);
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
.stem-paper-shell .midwrapper .gb-group {
  margin: 1.5rem 0 .75rem;
  font-size: 1.25rem;
}
/* the strip every fold has: its words at the left, a chevron at the right */
body.stem-paper-shell .mainbody .gb-group > button.gb-rightall {
  display: flex;
  align-items: center;
  gap: .5rem;
  box-sizing: border-box;
  inline-size: 100%;
  min-block-size: 3rem;
  margin: 0;
  padding: .5rem 1rem;
  border: 1px solid var(--stem-border, #ccc);
  border-radius: var(--stem-panel-radius, 8px);
  background: var(--stem-surface, #fff);
  color: var(--stem-action, inherit);
  font: 600 1rem/1.4 var(--stem-ui-font, inherit);
  text-align: start;
  text-decoration: none;
}
.gb-rightall > .gb-tick {
  color: var(--stem-ok, #2b6b3f);
}
.gb-rightall::after {
  content: "";
  flex: none;
  inline-size: .5rem;
  block-size: .5rem;
  margin-inline: auto .25rem;
  border: solid currentColor;
  border-width: 0 2px 2px 0;
  transform: translateY(-.15rem) rotate(45deg);
}
.gb-rightall[aria-expanded="true"]::after {
  transform: translateY(.1rem) rotate(225deg);
}
@media (hover: hover) {
  body.stem-paper-shell .mainbody .gb-group > button.gb-rightall:hover {
    background: var(--stem-tint, #e6edf4);
  }
}
.gb-questions .gb-key {
  padding: 0 1rem .75rem;
}
.gb-questions .gb-key:empty {
  display: none;
}
@media screen {
  /* drawn all the same, so opening the group, and paper, show them whole */
  .gb-put-away {
    block-size: 0;
    overflow: hidden;
    visibility: hidden;
  }
  .gb-folded > :not(.headerpane:first-child) {
    block-size: 0;
    padding-block: 0;
    border: 0;
    overflow: hidden;
    visibility: hidden;
  }
  .gb-folded > .scoredetails {
    box-sizing: border-box;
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
  color: inherit;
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
/* the right choice, on a teacher's screen, and the one that was picked: each says so right after its own words */
.gb-questions .gb-keymark {
  color: var(--stem-ok, #2b6b3f);
}
#app .gb-questions .question li:has(> :is(.gb-picked, .gb-keymark)) > label {
  flex: 0 1 auto;
}
#gb-before-move {
  display: block;
  margin-block: .375rem;
  color: var(--stem-quiet, #3d3d3a);
}
.gb-loading-version {
  position: fixed;
  inset: auto 0 1rem;
  margin: 0 auto;
  inline-size: fit-content;
  padding: .625rem 1rem;
  background: var(--stem-ink, #16243b);
  color: white;
  border-radius: var(--stem-radius, 6px);
  z-index: 1001;
}
.gb-answername {
  font-weight: 400;
}
.gb-questions .toppad > div.gb-answername {
  margin-block-start: 1rem;
}
.gb-questions .question .toppad > .introtext {
  margin-block-start: .25rem;
  color: var(--stem-ink, #182438);
  background: var(--stem-tint, #e6edf4);
}
/* The choice and its label go together on a review page. */
/* Saved choices use the existing labels, math and verdicts as a static list. */
#app .gb-questions .question ul.nomark.stem-cards:not(.stem-pictures, .stem-chips):has(> li > input:disabled) {
  gap: .125rem;
}
#app .gb-questions .question ul.nomark.stem-cards:not(.stem-pictures, .stem-chips) > li:has(> input:is([type=radio], [type=checkbox]):disabled + label) {
  min-block-size: 2.25rem;
  padding: .375rem .75rem;
  border: 0;
  border-radius: var(--stem-radius, 6px);
  box-shadow: none;
  background: transparent;
  cursor: default;
}
#app .gb-questions .question ul.nomark.stem-cards:not(.stem-pictures, .stem-chips) > li:has(> input:is([type=radio], [type=checkbox]):disabled:checked + label) {
  color: var(--stem-ink, #182438);
  background: var(--stem-tint, #e6edf4);
}
#app .gb-questions .question ul.nomark.stem-cards:not(.stem-pictures, .stem-chips) > li > input:is([type=radio], [type=checkbox]):disabled:has(+ label) {
  display: none;
}
#app .gb-questions .question ul.nomark > li > input:disabled + label {
  cursor: default;
}
.gb-questions :is(.gb-picked, .gb-keymark) {
  flex: none;
  margin-inline-start: .75rem;
  font-size: .9375rem;
  font-weight: 600;
}
.gb-questions .question li > input:is([type=radio], [type=checkbox]):disabled:checked {
  appearance: none;
  box-sizing: border-box;
  inline-size: 1rem;
  block-size: 1rem;
  border: 2px solid var(--stem-action, #234a72);
  border-radius: 50%;
  background: radial-gradient(circle, var(--stem-action, #234a72) 0 .25rem, transparent .3rem);
}
.gb-questions .question li > input[type=checkbox]:disabled:checked {
  border-radius: 3px;
  background: linear-gradient(var(--stem-action, #234a72) 0 0) center / .5rem .5rem no-repeat;
}
#app .gb-questions .question li:has(> input:checked, > label input:checked) {
  border-radius: var(--stem-radius, 6px);
  color: var(--stem-ink, #182438);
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
.gb-left > .stem-bar {
  flex: 1 1 auto;
  inline-size: 4.5rem;
  min-inline-size: 2rem;
}
#app .gb-left .gb-choose,
#app .gb-savebar > .gb-skip {
  display: inline-flex;
  align-items: center;
  min-block-size: 2.75rem;
  box-sizing: border-box;
  padding: 0 .625rem;
  color: var(--stem-action);
  border: 1px solid var(--stem-field-border);
  border-radius: var(--stem-radius);
  background: var(--stem-surface);
  font-weight: 600;
  text-decoration: none;
  line-height: 1.2;
}
#app :is(.gb-left .gb-choose, .gb-savebar > .gb-skip)[href]:hover {
  background: var(--stem-tint);
  text-decoration: underline;
}
#app :is(.gb-left .gb-choose, .gb-savebar > .gb-skip)[aria-disabled] {
  border-color: var(--stem-border);
  color: var(--stem-muted);
  cursor: default;
}
.gbmainview .gb-left {
  display: flex;
  align-items: center;
  gap: .75rem;
  min-block-size: 2.75rem;
  margin: 0;
  padding: 0;
}
/* The editor's toolbar opens under the box, two rows tall: once a box has been used its room stays free, or the
   toolbar would cover the button below. It stays after the box is left, so that button never moves under a click. */
.gbmainview .gb-fbopen .gb-fbedit {
  margin-bottom: 4.5rem;
}
.gbmainview .gb-scorerow input[type=text] {
  inline-size: 4.5rem;
  margin-inline-end: .4rem;
}
/* the score, its points and the buttons share one middle line */
.gbmainview .gb-scorerow, .gbmainview .gb-boxes, .gbmainview .gb-boxes > span {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
}
.gbmainview .gb-scorerow {
  gap: .5rem .75rem;
}
/* one part's score box keeps clear of the part before it */
.gbmainview .gb-boxes {
  gap: .4rem 1.25rem;
}
.gbmainview .gb-scorerow button {
  margin: 0;
}
.gbmainview .gb-high-score,
.gbmainview .gb-feedback-note {
  box-sizing: border-box;
  border-inline-start: 3px solid var(--stem-care-edge, #dcbd77);
  background: var(--stem-care-fill, #fcf4e2);
  padding: .125rem .375rem;
  font-size: .9375rem;
  font-weight: 600;
  line-height: 1.25;
}
/* three scores, joined, of which one is picked */
.gbmainview .gb-quick {
  display: inline-flex;
}
#app .gbmainview .gb-quick button {
  position: relative;
  border-radius: 0;
}
#app .gbmainview .gb-quick button + button {
  margin-inline-start: -1px;
}
#app .gbmainview .gb-quick button:first-child {
  border-start-start-radius: var(--stem-radius, 6px);
  border-end-start-radius: var(--stem-radius, 6px);
}
#app .gbmainview .gb-quick button:last-child {
  border-start-end-radius: var(--stem-radius, 6px);
  border-end-end-radius: var(--stem-radius, 6px);
}
#app .gbmainview .gb-quick button[aria-pressed="true"] {
  z-index: 1;
  border-color: var(--stem-action, #234a72);
  background: var(--stem-tint, #e6edf4);
  box-shadow: inset 0 0 0 1px var(--stem-action, #234a72);
}
#app .gbmainview .gb-quick button:focus-visible {
  z-index: 2;
}
/* a question's heading for a teacher: its name, then the score box and the question's menu at the end */
.gb-teacher .bigquestionwrap > .headerpane:first-child {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 .5rem;
  box-sizing: border-box;
  min-block-size: 3.75rem;
  padding-block: .5rem;
  padding-inline-end: .25rem;
}
/* the score follows what the heading says, at one place in every question; the menu, or the fold, ends the line */
.gb-teacher .gb-verdict {
  min-inline-size: 7rem;
}
.gb-headbox {
  position: relative;
  z-index: 1;
}
.gb-headmenu, .gb-folded > .headerpane > .gb-unfold {
  margin-inline-start: auto;
}
.gb-headmenu .menubutton button {
  justify-content: center;
  min-inline-size: 2.75rem;
  min-block-size: 2.75rem;
  margin: 0;
}
#app .gb-headmenu .menubutton button[aria-haspopup] {
  border: 1px solid var(--stem-control-border, #8a857a);
  border-radius: var(--stem-radius, 6px);
  background: var(--stem-surface, #fffcf7);
}
.gb-headmenu {
  position: relative;
  z-index: 2;
}
/* an open menu lies over the next questions' dots, and over the save bar */
.gb-headmenu:has([aria-expanded="true"]) {
  z-index: 31;
}
.gb-folded .gb-headmenu {
  display: none;
}
.gb-rightword {
  color: var(--stem-ok, #2b6b3f);
}
.gb-teacher .headerpane > :is(.med-left, select, .gb-select) {
  position: relative;
  z-index: 1;
}
/* while a save is on its way only what it is about waits: the student's work stays as it was, to be read */
.gb-teacher .gb-scorerow[inert] {
  opacity: .6;
  transition: opacity .2s .4s;
}
.gbmainview .gb-fbadd {
  min-block-size: 2.75rem;
}
/* on a phone the quick scores fill a line */
@media (max-width: 640px) {
  .gbmainview .gb-scorerow input[type=text] {
    inline-size: 3.75rem;
    margin-inline-end: .3rem;
  }
  /* Keep all three decimal places in view on a weighted part. */
  #app .gb-scorerow input[type=text] {
    padding-inline: .25rem;
  }
  /* how it went stands under the question's name, so the score keeps its whole label beside them */
  .gb-teacher .bigquestionwrap > .headerpane:first-child:has(> .gb-verdict) {
    display: grid;
    grid-template: auto auto / minmax(min-content, 1fr) auto auto;
    column-gap: .5rem;
    padding-inline-end: .5rem;
  }
  .gb-teacher .headerpane:has(> .gb-verdict) > :not(strong:first-child, .gb-verdict, .gb-headbox, .gb-headmenu, .gb-unfold) {
    grid-column: 1 / -1;
  }
  .gb-teacher .headerpane:has(> .gb-verdict) > strong:first-child {
    grid-area: 1 / 1;
    align-self: end;
  }
  .gb-teacher .headerpane > .gb-verdict {
    grid-area: 2 / 1;
    align-self: start;
    min-inline-size: 0;
    margin-inline: 0;
    line-height: 1.25;
  }
  .gb-teacher .headerpane:has(> .gb-verdict) > .gb-headbox {
    grid-area: 1 / 2 / 3 / auto;
  }
  /* Give scores for several parts a row of their own, keeping the question number with its heading. */
  .gb-teacher .headerpane:has(> .gb-verdict) > .gb-headbox:has(.gb-boxes > span + span) {
    grid-area: 3 / 1 / 4 / -1;
    margin-block-start: .5rem;
  }
  .gb-headbox .gb-boxes:has(> span + span) {
    flex: 1 1 10rem;
    column-gap: .75rem;
  }
  .gb-headbox .gb-boxes:has(> span + span) ~ :is(.gb-high-score, [role="alert"]) {
    flex-basis: 100%;
  }
  .gb-teacher .headerpane:has(> .gb-verdict) > :is(.gb-headmenu, .gb-unfold) {
    grid-area: 1 / 3 / 3 / auto;
  }
  /* folding again: the whole bar takes the press, so the arrow needs only its own width */
  .gb-teacher .bigquestionwrap > .headerpane > .gb-unfold[aria-expanded="true"] {
    min-inline-size: 1.25rem;
    margin-inline-start: auto;
  }
  .gb-unfold[aria-expanded="true"] ~ .gb-headmenu {
    margin-inline-start: 0;
  }
  /* the box's name stands before it, as on a laptop, so what is around it comes closer */
  .gbmainview .gb-headbox .gb-scorerow {
    gap: .3rem;
  }
  /* Size a single score by its label and box. A warning wraps underneath
     without moving the box or splitting the question heading. */
  .gbmainview .gb-headbox .gb-scorerow:has(> .gb-boxes > span:only-child) {
    display: grid;
    grid-template-columns: auto auto;
  }
  .gbmainview .gb-headbox .gb-scorerow:has(> .gb-boxes > span:only-child) > :is(.gb-high-score, [role="alert"]) {
    grid-column: 1 / -1;
    contain: inline-size;
    font-size: .9375rem;
    line-height: 1.2;
  }
  .gbmainview .gb-headbox .gb-scorerow input[type=text] {
    inline-size: 3.5rem;
  }
  .gbmainview .gb-quick {
    flex: 1 1 100%;
    order: -1;
  }
  /* Label the number box with Score. Keep Add feedback beside it where both fit. */
  .gbmainview .gb-or-type {
    display: none;
  }
  /* Keep a warning beside the number, clear of the sticky Save bar. */
  .gbmainview .gb-quick ~ :is(.gb-high-score, [role="alert"]) {
    flex: 1 1 6rem;
    max-inline-size: max-content;
    font-size: .9375rem;
    line-height: 1.2;
  }
  .gbmainview .gb-inline-feedback {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
  }
  .gbmainview .gb-inline-feedback > .gb-scorerow {
    display: contents;
  }
  .gbmainview .gb-inline-feedback > .gb-fbadd {
    margin-inline-start: auto;
  }
  .gbmainview .gb-inline-feedback > :not(.gb-scorerow, .gb-fbadd) {
    flex-basis: 100%;
  }
  .gbmainview .gb-inline-feedback > .gb-scorerow[inert] > *,
  .gbmainview .gb-inline-feedback > .gb-fbadd[inert] {
    opacity: .6;
    transition: opacity .2s .4s;
  }
  #app .gbmainview .gb-quick button {
    flex: 1;
    padding-inline: .25rem;
    white-space: nowrap;
  }
  /* Longer translated labels can use two lines instead of widening the page. */
  #app .gbmainview .gb-quick button:lang(de) {
    min-inline-size: 0;
    white-space: normal;
    overflow-wrap: anywhere;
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
}
/* the student's answer is there to be read, not changed */
.gbmainview .question :is(input, select, textarea):disabled {
  opacity: 1;
  color: var(--stem-ink, #182438);
  -webkit-text-fill-color: currentColor;
  background-color: var(--stem-tint, #f3f3f9);
  cursor: default;
}
/* the right answer reads like the student's: its name plain, itself bold */
.gbmainview .keywrap[data-label]:has(> [id^=ans]:not(.hidden))::before {
  content: attr(data-label) " ";
}
.gb-questions .keywrap[data-label] > [id^=ans] {
  font-weight: 600;
}
.gbmainview .keywrap[data-label]:has(> [id^=ans]:not(.hidden)) > button {
  display: none;
}
/* In the grading queue a long comment still grows down to the bar. On a review the
   bar stays in reach, above the inline editor toolbar even when scrolling past it. */
.gbmainview:has(.gb-fbedit.mce-edit-focus) .gb-savebar:not(.gb-review-bar) {
  position: relative; /* what stands in it keeps to it */
  inset: auto;
}
.gbmainview:has(.gb-fbedit.mce-edit-focus) .gb-review-bar {
  z-index: 31;
}
.stem-paper-shell .midwrapper .gb-review-bar.gb-save-failed > .gb-saved {
  color: var(--stem-danger);
}
.gbmainview .scoredetails > div:not(.gb-scorerow, :first-child) {
  margin-block-start: .75rem;
}
.gbmainview .scoredetails > div:empty {
  margin: 0;
}
.gbmainview :is(.fbbox, .gb-fbedit) {
  box-sizing: border-box; /* as wide as the answer over it */
  max-inline-size: 700px;
}
.gbmainview :is(textarea.fbbox, .gb-fbedit) {
  min-height: 5.5rem;
}
.gbmainview .gb-comment-field textarea.fbbox {
  inline-size: 100%;
}
.gbmainview .gb-feedback-note {
  display: block;
  inline-size: fit-content;
  max-inline-size: 100%;
  margin-block: .25rem;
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
.gbmainview .gb-note-top:empty {
  display: none;
}
.gbmainview .gb-note-top:not(:has(> .gb-teachersaid)) {
  display: none;
}
/* A question note has the same room over it as under it. */
.gb-questions:not(.gb-teacher) .scoredetails:has(> .gb-teachersaid) {
  padding-block: 1rem;
}
.gbmainview .scoredetails > .gb-teachersaid {
  margin-block: 0;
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
.gb-nextname {
  color: var(--stem-quiet, inherit);
}
/* beside the box it is about, with its room kept while it does not hold */
.gb-enter, .gb-comment-key {
  font-size: .9375rem;
}
/* Let both labels size the same cell so entering a score cannot move Add feedback. */
.gb-scorerow > .gb-enter {
  display: grid;
}
.gb-scorerow > .gb-enter > span {
  grid-area: 1 / 1;
}
.gb-enter [aria-hidden="true"] {
  visibility: hidden;
}
.stem-paper-shell :is(.gb-enter, .gb-comment-key) {
  color: var(--stem-quiet);
}
.gb-enter.gb-not-now,
.gb-comment-key.gb-not-now,
.gb-comment-field:not(:focus-within) > .gb-comment-key,
.gbmainview:has(.gb-comment-field .fbbox:focus) .gb-enter {
  visibility: hidden;
}
.gb-comment-key {
  margin-inline-start: .75rem;
}
.gb-headbox + .gb-enter {
  display: none;
}
@media (min-width: 55rem) and (hover: hover) {
  .gb-headbox:has(input:focus) + .gb-enter {
    display: inline;
  }
}
@media (max-width: 640px), (hover: none) {
  .gb-enter, .gb-scorerow > .gb-enter, .gb-comment-key {
    display: none;
  }
}
.stem-paper-shell .midwrapper .gb-savebar > .gb-skip {
  min-inline-size: 2.75rem;
}
.gb-savebar .stem-done-mark {
  flex: none;
  margin-inline-end: .5rem;
}
.gb-savebar .gb-change {
  margin-inline-start: .5rem;
}
/* Keep the previous student's receipt inside the same gutter as the current work. */
#app .gb-savebar > .gb-saved:has(.gb-change) {
  box-sizing: border-box;
  padding-inline: .5rem;
  background: var(--stem-tint);
  color: var(--stem-ink);
  border-radius: var(--stem-radius);
  box-shadow: inset .2rem 0 #297343;
}
#app .gb-savebar .gb-change,
#app .gb-savebar > .linkbutton {
  color: var(--stem-action);
}
.gb-wait-time {
  display: block;
  font-weight: 400;
  font-variant-numeric: tabular-nums;
}
/* the next one's name takes the words' place, which hold nothing then */
.gb-savebar:has(> .gb-nextname) > .gb-saved:not(:has(> .gb-change)) {
  min-inline-size: 0;
  margin: 0;
}
.gb-savebar > .primary {
  min-inline-size: 9rem;
}
#app .gb-savebar > .primary:has(small) {
  padding: 0 .5rem;
  line-height: 1.25;
}
.gb-savebar > .primary small {
  display: block;
  font-size: .875rem;
  font-weight: 400;
}
/* the note about the last save breaks beside the buttons rather than taking a line under them */
@media (min-width: 641px) {
  #app .gb-savebar > .gb-saved:has(.gb-change) {
    min-block-size: 2.75rem;
  }
  #app .gb-savebar .gb-change {
    min-inline-size: min-content;
    overflow-wrap: normal;
  }
  #app .gb-savebar > .primary:lang(de) {
    min-inline-size: 12rem;
  }
  /* Keep the action the same width during a save. */
  .gb-savebar > .primary {
    min-inline-size: 10rem;
  }
  .stem-paper-shell .midwrapper .gb-savebar > .gb-saved:has(> .gb-change) {
    display: flex;
    align-items: center;
    flex: 1 1 0;
    min-inline-size: 0;
    line-height: 1.35;
  }
  /* so do the words about a slow save, and the buttons keep their width */
  .stem-paper-shell .midwrapper .gb-savebar.gb-savebar {
    flex-wrap: nowrap;
  }
  .stem-paper-shell .midwrapper .gb-savebar.gb-savebar > :is(button, a) {
    flex: none;
  }
  .stem-paper-shell .midwrapper .gb-savebar.gb-savebar > .gb-saved:not(:has(> .gb-change)) {
    flex: 0 1 auto;
    min-inline-size: 0;
    line-height: 1.35;
  }
}
@media (max-width: 640px) {
  /* the words have room for two lines from the start, so the buttons under them stay where they are */
  .stem-paper-shell .midwrapper .gb-savebar > .gb-saved {
    display: flex;
    align-items: center;
    min-block-size: 2.75rem;
    line-height: 1.35;
  }
  /* This link already has a full touch target. Extra padding on phone links would move both buttons. */
  #app .gb-savebar .gb-change {
    display: inline-flex;
    flex: none;
    align-items: center;
    min-block-size: 2.75rem;
    max-inline-size: max(5rem, 100% - 13.5rem);
    margin-inline-start: auto;
    padding: 0;
    padding-inline-start: .5rem;
    text-align: center;
  }

  .gb-savebar .gb-saved:has(> .gb-change) {
    font-size: .9375rem;
    line-height: 1.2;
  }
  .stem-paper-shell .midwrapper .gb-savebar > .gb-nextname {
    display: flex;
    align-items: center;
    position: absolute;
    inset-block-start: .5rem;
    inset-inline: var(--stem-gutter);
    block-size: 2.75rem;
    margin: 0;
  }
  .stem-paper-shell .midwrapper .gb-savebar:has(.gb-change) > .gb-nextname {
    display: none;
  }
  body.stem-paper-shell .midwrapper .gb-savebar.gb-savebar > :is(.primary, .secondary) {
    flex: 1 1 0;
    margin: 0;
  }
  .stem-paper-shell .midwrapper .gb-savebar > .gb-skip {
    margin: 0;
  }
  #app .gb-savebar:not(.gb-review-bar) {
    row-gap: .75rem;
    padding-block: .25rem;
  }
}
.gb-after {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin-top: 8px;
}
.gb-after > a:not(.abutton) {
  display: inline-flex;
  align-items: center;
  min-block-size: 2rem;
}
@media (max-width: 640px) {
  .gb-after > a:not(.abutton) {
    min-block-size: 2.75rem;
  }
  .stem-paper-shell .midwrapper .gb-head > .stem-title-actions {
    margin-block: 0;
  }
  .gbmainview .gb-left {
    inline-size: 100%;
    min-block-size: 0;
    gap: .5rem;
    font-size: .9375rem;
  }
  .gb-left > .stem-bar {
    inline-size: 2rem;
  }
  /* Let the link use the space below the name, clear of the menu on the right. */
  #app .gbmainview .gb-left .gb-choose {
    order: -1;
    margin-block: -.5rem -.25rem;
  }
  .gb-top > .gb-facts {
    padding-block-end: 0;
  }
  .gb-teacher .scrollpane .questionwrap {
    margin: .75rem;
  }
  /* Allow room for the outlined student picker and the full score warning. */
  .gb-teacher .bigquestionwrap:has(.gb-quick) .scrollpane .questionwrap {
    margin-block: .375rem;
  }
  .gb-questions.gb-teacher .bigquestionwrap:has(.gb-quick) .questionpane > .question {
    margin-block: .5rem;
  }
  .gb-questions.gb-teacher .bigquestionwrap:has(.gb-quick) .scoredetails {
    padding-block-start: .25rem;
  }
  .gb-teacher .question .toppad > div.gb-answername {
    margin-block-start: .5rem;
  }
  .gb-teacher .bigquestionwrap:has(.gb-quick) .question .toppad > div.gb-answername {
    margin-block-start: .25rem;
  }
  .gb-teacher .question .toppad > .introtext {
    padding: .5rem .75rem;
  }
  .stem-paper-shell .midwrapper .gb-savebar > .gb-saved:has(.gb-wait-time) {
    font-size: .9375rem;
    line-height: 1.2;
  }
  .gb-wait-time {
    font-size: .875rem;
  }
}
@media (min-width: 641px) and (max-width: 850px) {
  .gb-savebar .gb-saved:has(.gb-wait-time) {
    font-size: .9375rem;
  }
  .gb-savebar .gb-wait-time {
    display: inline;
    font-size: .875rem;
  }
}
@media (min-width: 641px) and (max-width: 850px) {
  #app .gb-savebar > .gb-saved:lang(de),
  #app .gb-savebar > .gb-saved:lang(de):has(.gb-change) {
    min-block-size: 5.5rem;
    align-content: center;
  }
}
@media (min-width: 641px) and (max-width: 767px) {
  #app .gb-savebar > .gb-saved,
  #app .gb-savebar > .gb-saved:has(.gb-change) {
    min-block-size: 3.875rem;
    align-content: center;
  }
}
@media (min-width: 360px) and (max-width: 640px) {
  /* Keep the score example above the bar, even when it wraps to three lines. */
  #app .gb-savebar.gb-review-bar {
    row-gap: .25rem;
    padding-block-start: .25rem;
  }
  #app .gb-savebar > .gb-nextname {
    inset-block-start: .25rem;
  }
  .stem-paper-shell .midwrapper .gb-savebar > .gb-saved,
  .stem-paper-shell .midwrapper .gb-savebar > .gb-nextname {
    min-block-size: 3.375rem;
  }
}
.gb-questions .bigquestionwrap :is(.headerpane, .questionpane > .question, .scoredetails) {
  padding-inline: 1rem;
}
/* At 360px a longer status can push the maximum below the score input.
   Match the end padding until there is room for the usual inset. */
@media (min-width: 360px) and (max-width: 374px) {
  .gb-teacher .bigquestionwrap > .headerpane:first-child:has(> .gb-verdict) {
    padding-inline-start: .5rem;
  }
  .gbmainview .gb-inline-feedback {
    gap: .375rem;
  }
}
@media (max-width: 359px) {
  .gb-top > .gb-facts {
    line-height: 1.375;
    padding-block-start: .25rem;
  }
  .gb-top > .gbmainview > div:first-child {
    margin-block-end: .5rem;
  }
  /* Reserve three lines for the slow save message, even when the page is
     short enough for the bar to sit directly beneath the response. */
  .stem-paper-shell .midwrapper .gb-savebar > .gb-saved,
  .stem-paper-shell .midwrapper .gb-savebar > .gb-nextname {
    min-block-size: 3.375rem;
    font-size: .9375rem;
    line-height: 1.2;
    text-wrap: balance;
  }
  /* Keep room for the score's focus ring and the full input example. */
  .gbmainview .gb-inline-feedback {
    gap: .375rem;
  }
  .gbmainview .gb-quick ~ [role="alert"] {
    font-weight: 600;
  }
  .gb-teacher .headerpane:has(> .gb-verdict) > .gb-headbox:has(.gb-boxes) {
    grid-area: 3 / 1 / 4 / -1;
    margin-block-start: .5rem;
  }
  .gb-teacher .scrollpane .questionwrap {
    margin: .5rem;
  }
  .gb-teacher .question .toppad > div.gb-answername {
    margin-block-start: .25rem;
  }
  .gb-teacher .question .toppad > .introtext {
    padding: .375rem .5rem;
  }
  .stem-paper-shell .midwrapper .gb-head .stem-stu-switch {
    padding-block-start: .375rem;
  }
  .stem-paper-shell .midwrapper .gb-head .stem-stu-switch > .abutton {
    padding-inline: .375rem;
  }
  .gb-questions.gb-teacher .bigquestionwrap > .headerpane:first-child {
    padding-block: .25rem;
    padding-inline-start: .625rem;
  }
  .gb-questions.gb-teacher .bigquestionwrap .questionpane > .question {
    margin-block: .5rem;
    padding-inline: .625rem;
  }
  .gb-questions.gb-teacher .questionpane > .question > .question {
    line-height: 1.375;
  }
  .gb-questions.gb-teacher .bigquestionwrap .scoredetails {
    padding-block-start: .25rem;
    padding-inline: .625rem;
  }
}
.gb-tick::before {
  content: "\2713";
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
