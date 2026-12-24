<template>
  <div id="app" role="main">
    <div v-if="!assessInfoLoaded">
      {{ $t('loading') }}
    </div>
    <div v-else class="gbmainview">
      <template v-if="!ownWork">
        <h1>{{ $t(canEdit ? 'gradebook-grade_title' : 'gradebook-detail_title') }}</h1>
        <h2><span class="pii-full-name">{{ aData.userfullname }}</span></h2>
        <h3>{{ aData.name }}</h3>
        <p v-if="canEdit && waitingTotal > 1" class="gb-left">
          {{ $t('gradebook-position', { done: waitingDone, total: waitingTotal }) }}
          <progress :value="waitingDone" :max="waitingTotal" aria-hidden="true"></progress>
        </p>
      </template>
      <template v-else>
        <!-- a student reading their own work: what it was, how they did, what the teacher said -->
        <h1>{{ aData.name }}</h1>
        <p class="gb-summary gb-yourscore">
          <strong v-if="aData.gbscore === 'N/A'">{{ $t('gradebook-avail_' + aData.scoresingb) }}</strong>
          <strong v-else-if="ungradedCount === 0 || Number(aData.gbscore) > 0">
            {{ $t(ungradedCount > 0 ? 'gradebook-score_so_far' : 'gradebook-your_score',
              { score: aData.gbscore + '/' + aData.points_possible }) }}
          </strong>
          <strong v-if="ungradedCount > 0" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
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
        <!-- with one question, its own heading already says so; it can't say what waits in another attempt -->
        <strong v-if="curQuestions.length > 1 ? ungradedCount > 0 || pendingItems.length > 0
          : pendingItems.length > 0 && ungradedCount === 0" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
        <span>{{ $t('gradebook-lastchange') }}: {{ lastchangeString }}</span>
        <span>{{ $t('gradebook-due') }}: {{ aData.enddate_disp }}</span>
        <span v-if="!oneScore && (ungradedCount === 0 || Number(aData.gbscore) > 0)">
          {{ $t('gradebook-gb_score') }}: <strong>{{ aData.gbscore }}/{{ aData.points_possible }}</strong>
        </span>
      </p>

      <nav v-if="pendingItems.length > 0" class="gb-ai-list" :aria-label="$t('gradebook-ai_list_label')">
        <p v-if="suggestedCount > 0"><strong>{{ $t('gradebook-ai_waiting', { n: suggestedCount }) }}</strong></p>
        <p v-if="failedCount > 0"><strong>{{ $t('gradebook-ai_failed_count', { n: failedCount }) }}</strong></p>
        <p class="gb-ai-places">
          <button
            v-for="place in pendingPlaces"
            :key="place.av + '-' + place.qn + '-' + place.qv"
            type="button"
            class="slim"
            @click="goToPending(place)"
          >
            {{ placeLabel(place) }}
          </button>
        </p>
      </nav>

      <details
        class="gb-more"
        :open="openExtras || null"
        @toggle="showExtras = $event.target.open"
      >
      <summary>{{ $t(canEdit ? 'gradebook-more' : 'gradebook-details') }}</summary>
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
      <div>
        <strong>
          {{ $t('gradebook-gb_score') }}:
          <span v-if="aData.hasOwnProperty('scoreoverride') && canEdit">
            <input id="assessoverride" size=4
              :aria-label="$t('gradebook-override')"
              :value = "aData.scoreoverride"
              @input = "setScoreOverride"
              @keyup.enter="submitForm"
            />/{{ aData.points_possible }}
          </span>
          <span v-else-if="canEdit && ungradedCount > 0 && !(Number(aData.gbscore) > 0)">
            {{ $t('gradebook-not_graded') }}
          </span>
          <span v-else>
            <span v-if="!canEdit && aData.gbscore === 'N/A'">
              {{ $t('gradebook-avail_' + aData.scoresingb) }}
            </span>
            <span v-else>
              {{ aData.gbscore }}/{{ aData.points_possible }}
            </span>
          </span>
        </strong>
        <strong v-if="!canEdit && ungradedCount > 0" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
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
      <div v-if="aData.assess_excused">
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
      <div v-if="canEdit && aData.scoresingb === 'manual'">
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
      </details>

      <div v-if="aData.assess_versions.length == 0">
        {{ $t('gradebook-no_versions') }}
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
        <div v-else-if="viewFull">
          <button @click="hidetexts = !hidetexts; loadTexts()">
            {{ $t(textsLabel) }}
          </button>
          <p v-if="!ownWork" class="subdued">
            {{ $t('gradebook-no_edit') }}
          </p>
        </div>

        <div v-if="viewFull">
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
            v-if = "aData.hasOwnProperty('intro') && aData.intro !== ''"
            v-show = "!hidetexts"
            :active = "!hidetexts"
            :textobj = "{html: aData.intro}"
            class = "questionpane introtext"
          />
          <div v-if = "!hidetexts && aData.hasOwnProperty('resources') && aData.resources.length > 0"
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
            <div class = "bigquestionwrap" v-show="showQuestion[qn] && (!op_oneatatime || curqn === qn)">
              <div class="headerpane">
                <strong>
                  {{ $t('question_n', {n: qn+1}) }}.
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
                <span v-else-if = "!isUngraded(qdata[curQver[qn]]) && qdata[curQver[qn]].hasOwnProperty('gbscore') && qdata[curQver[qn]].gbscore !== 'N/A'">
                  {{ $t('gradebook-score') }}:
                  <strong>
                    {{ qdata[curQver[qn]].gbscore }}/{{ qdata[curQver[qn]].points_possible }}
                  </strong>
                </span>
                <span v-if="roundedFigurePercent(qdata[curQver[qn]]) && qdata[curQver[qn]].gbscore !== 'N/A'">
                  {{ $t('scoreresult-figure_fraction', { percent: roundedFigurePercent(qdata[curQver[qn]]) }) }}
                </span>
                <strong v-if="isUngraded(qdata[curQver[qn]])" class="gb-todo">{{ $t('gradebook-not_graded') }}</strong>
                <span v-if="qdata[curQver[qn]].useda11yalt"> ({{ $t('gradebook-a11yalt') }})</span>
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
                    :disabled = "!canEdit"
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
        <div v-if="canEdit">
          <strong v-if="!oneScore && (ungradedCount === 0 || Number(aData.assess_versions[curAver].score) > 0)">
            {{ $t('gradebook-attempt_score') }}: {{ curAttemptScore }}.
          </strong>
          <span v-if="ungradedCount > 0 && curQuestions.length > 1"> {{ $t('gradebook-graded_of',
            { done: curQuestions.length - ungradedCount, total: curQuestions.length }) }}</span>
          <span v-if="scoreDirty && !isSaving">{{ ' ' + $t('gradebook-scoredirty') }}.</span>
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
        <p v-if = "canEdit && aData.scoresingb === 'manual' && aData.manual_released == 0">
          <label>
            <input type="checkbox" v-model="releaseOnSave" />
            {{ $t('gradebook-release_on_save') }}
          </label>
        </p>
        <div :class="{'gb-savebar': canEdit, 'gb-savebar-dirty': hasChanges || justSaved}">
          <button
            v-if = "canEdit && nextWaiting"
            type = "button"
            :disabled = "!canSave"
            class = "primary"
            @click = "submitChanges(false, nextWaiting.url + '&of=' + waitingTotal)"
          >
            {{ $t(nothingToSave ? 'gradebook-grade_next' : 'gradebook-save_grade_next', { name: nextWaiting.name }) }}
          </button>
          <button
            v-if = "canEdit"
            type = "button"
            :disabled = "!canSave || nothingToSave"
            :class = "nextWaiting || (justSaved && aData.nextstu && !fromWaiting) ? 'secondary' : 'primary'"
            @click = "submitChanges(false)"
          >
            {{ $t(nothingToSave ? 'gradebook-saved' : 'gradebook-save') }}
          </button>
          <button
            v-if = "canEdit && !nextWaiting && aData.nextstu && !fromWaiting"
            type = "button"
            :disabled = "!canSave"
            :class = "justSaved ? 'primary' : 'secondary'"
            @click = "submitChanges(false,true)"
          >
            {{ $t(nothingToSave ? 'gradebook-next_student' : 'gradebook-savenext') }}
          </button>
          <span role="status" :class="['gb-saved', { 'stem-busy': isSaving }]">{{ savedMsg }}</span>
        </div>
        <p v-if="canEdit && viewFull && !showGeneral && assessFeedback === '' && (!op_oneatatime || nextVisible === -1)">
          <button type="button" class="slim" @click="showGeneral = true">{{ $t('gradebook-add_general') }}</button>
        </p>
        <gb-feedback
          qn="gen"
          :username="aData.userfullname"
          :show="viewFull && !ownWork && ((canEdit && showGeneral) || assessFeedback !== '') && (!op_oneatatime || nextVisible === -1)"
          :canedit = "canEdit"
          :useeditor = "useEditor"
          :value = "assessFeedback"
          @update = "updateFeedback"
        />
        <div class="gb-after">
          <button
            v-if="hasExit"
            type = "button"
            class = "secondary"
            :disabled = "!canSubmit"
            @click = "exit"
          >
            {{ $t(fromWaiting ? 'gradebook-back_waiting' : (ownWork ? 'gradebook-back_grades' : 'gradebook-return')) }}
          </button>
          <a
            v-if="canEdit && aData?.can_message"
            href="#"
            @click.prevent="msgStu"
            target="_blank"
          >
            {{  $t('gradebook-msg_student') }}
          </a>
        </div>
        <summary-categories
          v-if = "showCategories"
          :data = "curQuestionVers"
        />
        <gb-clear-attempts />
        <div style="margin-bottom:100px"></div>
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
import { roundedFigurePercent } from '@/scoreStatus';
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
      savedFilters: false,
      jumpTo: null,
      jumpedQn: null,
      slowSave: false,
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
    // undecided AI checks in any attempt or question version
    pendingItems () {
      return (this.canEdit && !store.ispractice && this.aData.ai_pending?.items) || [];
    },
    suggestedCount () {
      return this.pendingItems.filter(item => item.state === 'suggested').length;
    },
    failedCount () {
      return this.pendingItems.length - this.suggestedCount;
    },
    pendingPlaces () {
      const places = {};
      for (const { av, qn, qv } of this.pendingItems) {
        places[av + '-' + qn + '-' + qv] = { av, qn, qv };
      }
      return Object.values(places).sort((a, b) => a.qn - b.qn || a.av - b.av || a.qv - b.qv);
    },
    shownPlace () {
      const place = this.jumpTo;
      return place !== null && place.av === store.curAver && store.curQver[place.qn] === place.qv;
    },
    canSubmit () {
      return (!store.inTransit);
    },
    canSave () {
      return this.canSubmit && Object.keys(store.badScores).length === 0;
    },
    textsLabel () {
      if (this.ownWork) {
        return this.hidetexts ? 'gradebook-show_instructions' : 'gradebook-hide_instructions';
      }
      return this.hidetexts ? 'print-show_text' : 'print-hide_text';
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
        const exact = qdata.exact_completion === true;
        const raw = Math.abs(qdata.rawscore);
        // Display points can round up to 100% even with a missing criterion.
        const full = exact ? raw >= 1 && Number(qdata.score) >= Number(qdata.points_possible)
          : qdata.score > qdata.points_possible - 0.002;
        let showit = true;
        if (this.hide100 && full) {
          showit = false;
        } else if (this.hidePerfect && (exact ? raw >= 1 : raw > 0.998)) {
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
        // a question jumped to from the waiting list shows despite the filters
        out[i] = showit || this.jumpedQn === i;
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
      if (store.saving === '') {
        return '';
      } else if (store.saving === 'saving' && this.slowSave) {
        return this.$t('gradebook-still_saving');
      } else if (store.saving === 'saved' && this.canEdit && this.nextWaiting) {
        // the same count as at the top of the page
        return this.$t('gradebook-saved_position',
          { done: this.waitingDone, total: this.waitingTotal, left: this.waitingTotal - this.waitingDone });
      } else if (store.saving === 'saved' && this.canEdit && this.aData.gbscore !== 'N/A' &&
        (this.ungradedCount === 0 || Number(this.aData.gbscore) > 0)
      ) {
        const saved = this.$t('gradebook-saved_score', { score: this.aData.gbscore + '/' + this.aData.points_possible });
        return this.fromWaiting && this.ungradedCount === 0 && this.pendingItems.length === 0 ? saved + '. ' + this.$t('gradebook-all_graded') : saved;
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
      return this.waitingTotal - left - (this.ungradedCount > 0 || this.pendingItems.length > 0 ? 1 : 0);
    },
    isSaving () {
      return store.saving === 'saving';
    },
    nothingToSave () {
      return this.justSaved && !this.hasChanges && !this.releaseOnSave &&
        !(this.showOverride && this.assessOverride !== '');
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
      return aver.score + '/' + this.aData.points_possible;
    },
    scoreDirty () {
      return store.scoreDirty;
    }
  },
  methods: {
    roundedFigurePercent,
    changeAssessVersion (val) {
      if (val === store.curAver) {
        return; // not a change - abort
      }
      if (Object.keys(store.scoreOverrides).length > 0 ||
        Object.keys(store.feedbacks).length > 0
      ) {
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
      var doexit = (exit === true && Boolean(this.hasExit));
      var donextstu = typeof nextstu === 'string' ? nextstu : (nextstu === true);
      actions.saveChanges(doexit, donextstu, this.releaseOnSave);
    },
    submitForm () {
      if (!this.canSave) {
        return;
      }
      this.submitChanges(false);
    },
    placeLabel ({ av, qn, qv }) {
      let label = this.$t('question_n', { n: qn + 1 });
      if (this.isByQuestion && this.curQuestions[qn]?.length > 1) {
        label += ', ' + this.$t('gradebook-version_n', { n: qv + 1 });
      } else if (!this.isByQuestion && this.aData.assess_versions.length > 1) {
        label += ', ' + this.$t('gradebook-attempt_n', { n: av + 1 });
      }
      return label;
    },
    // show the attempt or version with an undecided AI check, then scroll to it
    goToPending (place) {
      this.jumpTo = place;
      this.jumpedQn = place.qn;
      if (place.av !== store.curAver) {
        this.changeAssessVersion(place.av);
      } else if (place.qv !== store.curQver[place.qn]) {
        this.changeQuestionVersion(place.qn, place.qv);
      } else {
        this.scrollToPending();
      }
    },
    scrollToPending () {
      const qn = this.jumpTo.qn;
      this.jumpTo = null;
      this.curqn = qn;
      this.$nextTick(() => {
        const wrap = document.getElementById('qwrap' + (qn + 1));
        if (wrap) {
          (wrap.querySelector('.gb-ai-pending') || wrap).scrollIntoView({ block: 'center' });
          wrap.querySelector('.gb-ai-pending button')?.focus({ preventScroll: true });
        }
      });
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
      if (Object.keys(store.scoreOverrides).length > 0 ||
        Object.keys(store.feedbacks).length > 0
      ) {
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
      let url = store.APIbase + '../course/sendmsgmodal.php?add=new&sendtype=msg';
      url += '&cid=' + store.cid + '&to=' + store.uid;
      url += '&title=' + encodeURIComponent(this.aData.name);
      window.GB_show(this.$t('gradebook-msg_student'), url, 600, 'auto', false);
    }
  },
  created () {
    window.$(window).on('beforeunload', this.beforeUnload);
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
      actions.loadGbAssessData(this.hidetexts === false, () => {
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
    shownPlace (shown) {
      if (shown) {
        this.scrollToPending();
      }
    },
    isSaving (saving) {
      window.clearTimeout(this.slowTimer);
      this.slowSave = false;
      if (saving) {
        this.slowTimer = window.setTimeout(() => { this.slowSave = true; }, 4000);
      }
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
  border: 1px solid var(--stem-warm, #9a4a20);
  border-radius: 10px;
  color: var(--stem-warm, #9a4a20);
  font-size: .9em;
}
.gb-summary .gb-todo {
  margin-left: 0;
}
.gb-yourscore strong:first-child {
  font-size: 1.3em;
}
.gb-ai-list {
  border-left: 4px solid var(--stem-warm, #9a4a20);
  padding: 4px 12px;
}
.gb-ai-list p {
  margin: 4px 0;
}
.gb-ai-places {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.gb-ai-places button {
  margin: 0;
  min-height: 44px;
}
.gb-teachersaid {
  border-left: 4px solid var(--stem-action, #274c73);
  padding: 4px 12px;
  max-width: 45em;
}
.gb-teachersaid > span {
  font-weight: bold;
}
.gb-more > summary {
  cursor: pointer;
  padding: 6px 0;
}
.gb-savebar-dirty {
  position: sticky;
  top: 0;
  bottom: 0;
  z-index: 20;
  /* reads as a bar floating over the page, not as part of what is under it */
  box-shadow: 0 -6px 10px -6px rgba(0, 0, 0, .35);
  /* only the shadow above it shows, so its sides have no loose ends */
  clip-path: inset(-12px -6px -6px);
}
.gbmainview :is(button.slim, .gb-savebar button, .gb-after button, .scoredetails input[type=text]) {
  min-height: 2.5rem;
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
  gap: .4rem;
}
.gbmainview .gb-scorerow button {
  margin-block: 0;
}
/* a long comment grows down the screen, so the save bar waits in its place while one is being typed */
.gbmainview:has(.gb-fbedit.mce-edit-focus) .gb-savebar-dirty {
  position: static;
}
.gbmainview .scoredetails .fbbox {
  min-height: 2.75rem;
  margin-inline: 0;
  border-color: #767b85;
}
/* a comment being read is a note, not a box to type in */
.gbmainview div.fbbox:not([contenteditable]):not(.mce-content-body) {
  min-height: 0;
  border: 0;
  background: #eaf0f6;
  padding: 8px 12px;
}
/* the whole-assignment comment already sits beside a bar */
.gbmainview .scoredetails div.fbbox:not([contenteditable]):not(.mce-content-body) {
  border-inline-start: 4px solid var(--stem-action, #274c73);
}
.gbmainview div.fbbox:not([contenteditable]) > p:last-child {
  margin-bottom: 0;
}
/* a focused field scrolls clear of the floating save bar */
html:has(.gb-savebar-dirty) {
  scroll-padding-block-end: 7rem;
}
.gb-left progress {
  display: block;
  width: min(100%, 240px);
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
.gb-after {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin-top: 8px;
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
  border-radius: 4px;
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
