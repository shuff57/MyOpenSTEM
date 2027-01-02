<template>
  <div class="scoredetails" v-show="!emptyForStudent" :class="{ 'gb-inline-feedback': showQuickScores && showfeedback === false }">
    <!-- a teacher reviewing scored work has the score in the question's heading; one grading an answer, right under it -->
    <Teleport defer :disabled="!inHeading" :to="'#qscore' + qn">
    <!-- the question's heading already gives a student this score -->
    <div
      v-if="showScoreRow"
      :class="{ 'gb-scorerow': canedit }"
      :inert="saving || null"
    >
      <template v-if="!canedit">{{ $t('gradebook-score') }}:</template>
      <strong v-else :class="{ 'gb-scorename': inHeading }">{{ $t('gradebook-score') }}</strong>
      <!-- an answer that waited for a grade keeps its quick scores; for one already scored they are in the menu -->
      <span v-if="showQuickScores" class="gb-quick" role="group" :aria-label="$t('gradebook-score')">
        <button
          v-for="pick in quickScores"
          :key="pick.share"
          type="button"
          :aria-pressed="gave(pick.share) ? 'true' : 'false'"
          @click="pick.give"
          @keydown.enter="pickAgain(pick.share, $event)"
        >{{ $t(pick.words) }}</button>
      </span>
      <span v-if="showQuickScores" class="gb-or-type">{{ $t('gradebook-or_type') }}</span>
      <span v-if="!canedit && ungraded">
        {{ $t(ownWork ? 'gradebook-not_graded' : 'gradebook-to_grade') }}
      </span>
      <span v-else-if="!canedit">
        {{ $score(qdata.score, qdata.points_possible) }}
      </span>
      <span v-if="canedit || partPoss.length > 1" class="gb-boxes">
        <span v-if="!canedit"> ( </span>
        <span
          v-for="(poss,i) in partPoss"
          :key="i"
        >
          <input
            v-if="canedit && !isPractice"
            type="text"
            size="4"
            :id="'scorebox' + qn + (partPoss.length > 1 ? '-' + i : '')"
            pattern="N\/A|\d*[.,]?\d*"
            inputmode="decimal"
            autocomplete="off"
            v-model="curScores[i]"
            :aria-invalid="badPart(i) || null"
            :aria-describedby="badPart(i) || aboveMaximum(i) ? 'scorehelp' + qn : null"
            :aria-label="$t('gradebook-score_for', { n: qn + 1 }) + (partPoss.length > 1 ? ' ' + $t('gradebook-part_n', {n:i+1}) : '')"
            @input="updateScore(i, $event)"
            @blur="refill(i)"
            @keyup.enter="$emit('submitform')"
          /><span v-else>{{ curScores[i] }}&nbsp;</span> {{ $t('gradebook-out_of', { n: poss }) }}
          <button
            v-if="canedit && !isPractice && qdata.rubric > 0"
            class="plain nopad"
            @click="showRubric(i)"
          >
            <icons name="clipboard" alt="icons-rubric" size="small" />
          </button>
          <button
            v-if="canedit && !isPractice && qdata.rubric > 0"
            style="display:none"
            class="plain nopad rubriclink"
            @click="showRubric(i)"
            :id="'rublink-scorebox' + qn + (partPoss.length > 1 ? '-' + i : '')"
          >
            <icons name="clipboard" alt="icons-rubric" size="small" />
          </button>
        </span>
        <span v-if="!canedit">)</span>
      </span>
      <span v-if="showQuickScores" class="gb-enter" :class="{ 'gb-not-now': !saysEnter }">
        <span aria-hidden="true">{{ $t('gradebook-enter_saves') }}</span>
        <span aria-hidden="true">{{ $t('gradebook-enter_action', { action: nextAction }) }}</span>
        <span>{{ scoreAction ? $t('gradebook-enter_action', { action: scoreAction }) : $t('gradebook-enter_saves') }}</span>
      </span>
      <strong v-if="hasBadScore" :id="'scorehelp' + qn" class="noticetext" role="alert">{{ $t('gradebook-enter_number') }}</strong>
      <span v-else-if="canedit && partPoss.some((_, i) => aboveMaximum(i))" :id="'scorehelp' + qn" class="gb-high-score" role="status">{{ $t('gradebook-above_maximum') }}</span>
    </div>
    </Teleport>
    <Teleport v-if="canedit" defer :to="'#qmenu' + qn">
      <menu-button
        :inert="saving || null"
        :options = "moreOptions"
        position = "right"
        nobutton = "true"
        noarrow = "true"
        :id = "'qmore' + qn"
      >
        <template v-slot:button>
          <span class="stem-item-options" aria-hidden="true">⋯</span>
          <span class="sr-only">{{ $t('gradebook-more_for', { n: qn + 1 }) }}</span>
        </template>
      </menu-button>
    </Teleport>
    <button
      v-if="canedit && !isPractice && showfeedback === false"
      type="button"
      class="linkbutton gb-fbadd"
      :inert="saving || null"
      @click="revealFeedback"
    >
      {{ $t('gradebook-add_feedback') }}
    </button>
    <Teleport v-if="!ownWork || (showfeedback && qdata.feedback)" :disabled="!ownWork" :to="'#qnote' + qn">
      <gb-feedback
        :class="{ 'gb-teachersaid': ownWork }"
        :inert="saving || null"
        :show="showfeedback"
        :canedit = "canedit && !isPractice"
        :useeditor = "useEditor"
        :label = "ownWork ? $t('gradebook-question_feedback', { n: qn + 1 }) : null"
        :score-note="feedbackScoreNote"
        ref = "fbbox"
        :qn = "qn"
        :value = "qdata.feedback"
        @update = "updateFeedback"
      />
    </Teleport>
    <p v-if="aiGradeStatus" ref="aiGradeStatus" role="status" tabindex="-1">{{ aiGradeStatus }}</p>
    <stem-grade-preview
      v-if="aiGradebook && qdata.stem_grade_parts?.length"
      :key="aiGradeKey"
      :qn="qn"
      :parts="qdata.stem_grade_parts"
      :gradebook="aiGradebook"
      :blocked="inTransit"
      :unsaved-grades="unsavedGrades"
      @applying="onAiGradeApplying"
      @applied="onAiGradeApplied"
    />

    <div v-if="showfull">
      <span v-if="showtimes && !ownWork && qdata.timeactive.total > 0">
        {{ $t('gradebook-time_on_version') }}:
        {{ timeSpent }}.
      </span>
      <span v-if="showtimes && !ownWork && qdata.lastchange">
        {{ $t('gradebook-lastchange') }}
        {{ qdata.lastchange }}.
      </span>
      <span v-if="qdata.showwork > 0">
        {{ $t('gradebook-workon') }}.
      </span>
      <button
        v-if="maxTry > 1"
        type="button"
        class="slim"
        @click="showAllTries = !showAllTries"
      >
        {{ $t('gradebook-show_tries') }}
      </button>
      <button
        v-if="hasPenalties"
        type="button"
        class="slim"
        @click="showPenalties = !showPenalties"
      >
        {{ $t('gradebook-show_penalties') }}
      </button>
      <button
        v-if="hasAutoSaves"
        type="button"
        class="slim"
        @click="showAutosaves = !showAutosaves"
      >
        {{ $t('gradebook-show_autosaves') }}
      </button>
    </div>
    <gb-all-tries
      v-if="showAllTries"
      :tries="qdata.other_tries"
      :times="qdata.other_tries_time"
      type="tries"
      :qn="qn"
      :partcnt="qdata.answeights.length"
    />
    <gb-penalties
      v-if="showPenalties"
      :parts="qdata.parts"
      :submitby="submitby"
    />
    <gb-all-tries
      v-if="showAutosaves"
      :tries="qdata.autosaves"
      :autosavetime="qdata.autosave_time"
      type="autosave"
      :submitby="submitby"
      :qn="qn"
      :partcnt="qdata.answeights.length"
    />
    <div v-if="showfull && qHelps.length > 0">
      {{ $t('gradebook-had_help') }}:
      <a v-for="(help,idx) in qHelps"
        :key="idx"
        :href="help.url"
        target="_blank"
      >{{ help.title }}</a>
    </div>
    <div v-if="qdata.category">
      {{ $t('qdetails-category') }}:
      {{ qdata.category }}
    </div>
    <div>
      <a :href="messageHref" target="help" v-if="showMessage">
        <icons name="message" />
        {{ $t('helps-message_instructor') }}
      </a>
      <a :href="forumHref" target="help" v-if="postToForum > 0">
        <icons name="forum" />
        {{ $t('helps-post_to_forum') }}
      </a>
    </div>
  </div>
</template>

<script>
import { store, actions, lastAttemptIndex } from './gbstore';
import { needsGrade } from './needsGrade';
import GbAllTries from '@/gbviewassess/GbAllTries.vue';
import GbPenalties from '@/gbviewassess/GbPenalties.vue';
import Icons from '@/components/widgets/Icons.vue';
import MenuButton from '@/components/widgets/MenuButton.vue';
import GbFeedback from '@/gbviewassess/GbFeedback.vue';
import StemGradePreview from '@/components/question/StemGradePreview.vue';

export default {
  name: 'GbScoreDetails',
  props: ['qdata', 'qn', 'canedit', 'showfull', 'showtimes', 'floating', 'saysEnter', 'scoreAction', 'nextAction', 'scoreBlank'],
  components: {
    GbAllTries,
    GbPenalties,
    MenuButton,
    Icons,
    GbFeedback,
    StemGradePreview
  },
  data: function () {
    return {
      curScores: [],
      showfeedback: false,
      version: '', // which version of the question is on screen
      waited: false, // this version was waiting for a grade when it came on screen
      showAllTries: false,
      showPenalties: false,
      showAutosaves: false,
      aiGradeStatus: ''
    };
  },
  computed: {
    ownWork () {
      return Boolean(window.stemOwnWork);
    },
    emptyForStudent () {
      // a student's view of an unremarked question has nothing under it: draw no empty strip
      if (this.canedit || (!this.ownWork && this.showfeedback) || this.aiGradeStatus || this.showMessage ||
        this.postToForum > 0 || this.qdata.category
      ) {
        return false;
      }
      const scoreRow = this.qdata.hasOwnProperty('score') && this.qdata.score !== 'N/A' &&
        (!this.ownWork || this.partPoss.length > 1);
      const more = this.showfull && (this.qdata.showwork > 0 || this.maxTry > 1 || this.hasPenalties ||
        this.hasAutoSaves || this.qHelps.length > 0 || (!this.ownWork && this.showtimes));
      return !scoreRow && !more;
    },
    // while a save is on its way nothing can be typed that it would miss
    saving () {
      return store.saving === 'saving' || store.leaving;
    },
    undone () {
      return store.undone;
    },
    // score boxes that float along the foot of the window stay in one piece
    inHeading () {
      return Boolean(this.canedit) && !this.waited && !this.floating;
    },
    showQuickScores () {
      return this.canedit && !this.isPractice && this.waited;
    },
    quickScores () {
      return [
        { share: 0, words: 'gradebook-no_credit', give: () => this.giveCredit(0) },
        { share: 0.5, words: 'gradebook-half_credit', give: () => this.giveCredit(0.5) },
        this.hasManual ? { share: 1, words: 'gradebook-full_manual_parts', give: () => this.manualFull() } :
          { share: 1, words: 'gradebook-full_credit', give: () => this.allFull() }
      ];
    },
    hasBadScore () {
      return Object.keys(store.badScores).some(key => key.startsWith(this.qn + '-'));
    },
    ungraded () {
      return !store.assessInfo.hasOwnProperty('scoreoverride') && needsGrade(this.qdata);
    },
    showScoreRow () {
      // A single practice score is already in the heading. Keep the breakdown of multi-part answers.
      if (this.isPractice && (this.ungraded || (this.partPoss.length === 1 && this.qdata.hasOwnProperty('gbscore') && this.qdata.gbscore !== 'N/A'))) {
        return false;
      }
      return this.canedit || (this.qdata.hasOwnProperty('score') && this.qdata.score !== 'N/A' && (!this.ownWork || this.partPoss.length > 1));
    },
    // Feedback takes the question out of the grading queue even without a score override.
    feedbackScoreNote () {
      if (!this.showfeedback || !this.scoreBlank || this.isPractice || this.hasBadScore) {
        return '';
      }
      const score = this.qdata.score;
      if (this.partPoss.length === 1 && score != null && score !== '' && Number.isFinite(Number(score))) {
        return this.$t('gradebook-feedback_score', { n: Number(score) });
      }
      return this.$t('gradebook-feedback_parts');
    },
    aiGradebook () {
      return this.canedit && !this.isPractice && store.curAver === store.assessInfo.scored_version ?
        store.assessInfo.stem_gradebook : null;
    },
    aiGradeKey () {
      return this.qdata.stem_grade_parts.map(item => item.responseHash).join(':');
    },
    inTransit () {
      return store.inTransit;
    },
    unsavedGrades () {
      return Object.keys(store.scoreOverrides).length > 0 || Object.keys(store.feedbacks).length > 0;
    },
    answeights () {
      if (!this.qdata.answeights || this.qdata.singlescore) { // if answeights not generated yet
        return [1];
      } else {
        const answeights = [];
        for (const x in this.qdata.answeights) {
          answeights[x] = parseFloat(this.qdata.answeights[x]);
        }
        const answeightTot = answeights.reduce((a, c) => a + c);
        return answeights.map(x => x / answeightTot);
      }
    },
    partPoss () {
      var out = [];
      for (let i = 0; i < this.answeights.length; i++) {
        out[i] = Math.round(1000 * this.qdata.points_possible * this.answeights[i]) / 1000;
      }
      return out;
    },
    fullCreditLabel () {
      if (this.answeights.length > 1) {
        return this.$t('gradebook-full_credit_parts');
      } else {
        return this.$t('gradebook-full_credit');
      }
    },
    timeSpent () {
      const out = Math.round(10 * this.qdata.timeactive.total / 60) / 10 + ' ' + this.$t('gradebook-minutes');
      // TODO: Add per-try average?
      return out;
    },
    useEditor () {
      return (typeof window.tinyMCE !== 'undefined');
    },
    isPractice () {
      return store.ispractice;
    },
    isLastVersion () {
      return store.curAver === lastAttemptIndex();
    },
    maxTry () {
      let maxtry = 0;
      for (let i = 0; i < this.qdata.parts.length; i++) {
        if (this.qdata.parts[i] && this.qdata.parts[i].try) {
          if (this.qdata.parts[i].try > maxtry) {
            maxtry = this.qdata.parts[i].try;
          }
        }
      }
      return maxtry;
    },
    questionEditUrl () {
      let qs = 'id=' + this.qdata.qsetid + '&cid=' + store.cid;
      qs += '&aid=' + store.aid + '&qid=' + this.qdata.qid;
      return store.APIbase + '../course/moddataset.php?' + qs;
    },
    questionErrorUrl () {
      if (store.assessInfo.qerror_cid) {
        const quoteq = '0-' + this.qdata.qsetid + '-' + this.qdata.seed +
          '-reperr-' + store.assessInfo.ver;
        const qs = 'add=new&sendtype=msg&cid=' + store.assessInfo.qerror_cid +
          '&quoteq=' + quoteq + '&to=' + this.qdata.qowner +
          '&title=Problem%20with%20question%20id%20' +
          this.qdata.qsetid;
        return store.APIbase + '../course/sendmsgmodal.php?' + qs;
      } else {
        return '';
      }
    },
    useInMsg () {
      const quoteq = this.qn + '-' + this.qdata.qsetid + '-' + this.qdata.seed +
        '-' + store.aid + '-' + store.assessInfo.ver;
      const qs = 'add=new&sendtype=msg&cid=' + store.cid +
        '&quoteq=' + quoteq + '&to=' + store.uid;
      return store.APIbase + '../course/sendmsgmodal.php?' + qs;
    },
    moreOptions () {
      const out = [];
      if (!this.isPractice && !this.waited) {
        out.push({ label: this.fullCreditLabel, onclick: () => this.allFull() });
        if (this.hasManual) {
          out.push({ label: this.$t('gradebook-full_manual_parts'), onclick: () => this.manualFull() });
        }
        out.push({ label: this.$t('gradebook-half_credit'), onclick: () => this.giveCredit(0.5) },
          { label: this.$t('gradebook-no_credit'), onclick: () => this.giveCredit(0) });
      } else if (!this.isPractice && this.hasManual) {
        out.push({ label: this.fullCreditLabel, onclick: () => this.allFull() });
      }
      if (store.assessInfo?.can_message) {
        out.push({
          label: this.$t('gradebook-use_in_msg'),
          link: this.useInMsg,
          popup: true,
          popupwidth: 600,
          popupheight: 'auto'
        });
      }
      out.push(
        {
          label: this.$t('gradebook-view_edit') + ' ID ' + this.qdata.qsetid + ' Seed ' + this.qdata.seed,
          link: this.questionEditUrl
        },
        {
          label: (store.assessInfo.hasOwnProperty('qerrortitle')
            ? store.assessInfo.qerrortitle
            : this.$t('gradebook-msg_owner')),
          link: this.questionErrorUrl,
          popup: true,
          popupwidth: 600,
          popupheight: 'auto'
        }
      );
      if (!this.isPractice && this.isLastVersion) {
        out.push({
          label: this.$t('gradebook-clear_qwork'),
          onclick: () => this.clearWork()
        });
      }
      return out;
    },
    hasPenalties () {
      for (let pn = 0; pn < this.qdata.parts.length; pn++) {
        if (this.qdata.parts[pn].hasOwnProperty('penalties') &&
          this.qdata.parts[pn].penalties.length > 0
        ) {
          return true;
        }
      }
      return false;
    },
    hasManual () {
      if (this.qdata.parts.length === 1) {
        return false;
      }
      for (let pn = 0; pn < this.qdata.parts.length; pn++) {
        if (this.qdata.parts[pn].hasOwnProperty('req_manual') &&
          this.qdata.parts[pn].req_manual === true
        ) {
          return true;
        }
      }
      return false;
    },
    hasAutoSaves () {
      return this.qdata.hasOwnProperty('autosaves');
    },
    submitby () {
      return store.assessInfo.submitby;
    },
    qHelps () {
      if (this.qdata.jsparams) {
        const helps = this.qdata.jsparams.helps;
        for (const i in helps) {
          if (helps[i].label === 'video') {
            helps[i].icon = 'video';
            helps[i].title = this.$t('helps-video');
          } else if (helps[i].label === 'read') {
            helps[i].icon = 'file';
            helps[i].title = this.$t('helps-read');
          } else if (helps[i].label === 'ex') {
            helps[i].icon = 'file';
            helps[i].title = this.$t('helps-written_example');
          } else {
            helps[i].icon = 'file';
            helps[i].title = helps[i].label;
          }
        }
        return helps;
      } else {
        return [];
      }
    },
    showMessage () {
      return (store.assessInfo.hasOwnProperty('help_features') &&
        store.assessInfo.help_features.message === true &&
        !store.assessInfo.can_edit_scores
      );
    },
    postToForum () {
      return (store.assessInfo.hasOwnProperty('help_features') &&
        store.assessInfo.help_features.forum
      );
    },
    quoteQ () {
      const qsid = this.qdata.questionsetid;
      const seed = this.qdata.seed;
      const ver = 2; // TODO: send from backend
      return this.qn + '-' + qsid + '-' + seed + '-' + store.aid + '-' + ver;
    },
    messageHref () {
      let href = window.imasroot + '/msgs/msglist.php?';
      href += window.$.param({
        cid: store.cid,
        add: 'new',
        quoteq: this.quoteQ,
        to: 'instr'
      });
      return href;
    },
    forumHref () {
      let href = window.imasroot + '/forums/thread.php?';
      href += window.$.param({
        cid: store.cid,
        forum: store.assessInfo.help_features.forum,
        modify: 'new',
        quoteq: this.quoteQ
      });
      return href;
    }
  },
  methods: {
    onAiGradeApplying (applying) {
      store.inTransit = applying;
    },
    onAiGradeApplied () {
      this.aiGradeStatus = this.unsavedGrades ?
        'AI grade saved. Save your other changes, then refresh to see the updated score.' :
        'AI grade saved to the gradebook.';
      this.$nextTick(() => this.$refs.aiGradeStatus?.focus());
      if (!this.unsavedGrades) {
        actions.loadGbAssessData(!!store.assessInfo.interquestion_text);
      }
    },
    badPart (pn) {
      return !!store.badScores[this.qn + '-' + pn];
    },
    // Extra credit is allowed. Flag an unusually high edit without changing what the teacher entered.
    aboveMaximum (pn) {
      // Compare with the displayed maximum. The saved fraction uses different rounding.
      const entered = Number(String(this.curScores[pn]).replace(',', '.'));
      return !this.hasBadScore && this.partPoss[pn] > 0 && entered > this.partPoss[pn] &&
        entered !== Number(this.savedScore(pn));
    },
    updateScore (pn, evt) {
      const typed = this.curScores[pn].trim();
      const number = typed.replace(',', '.');
      const bad = typed !== '' && typed !== 'N/A' && !/^(\d+\.?\d*|\.\d+)$/.test(number);
      if (bad) {
        store.badScores[this.qn + '-' + pn] = true;
      } else {
        delete store.badScores[this.qn + '-' + pn];
      }
      if (bad || typed === 'N/A') {
        actions.dropScoreOverride(this.qn, pn);
      } else if (typed === '') {
        actions.setScoreOverride(this.qn, pn, '');
      } else {
        const partposs = this.qdata.points_possible * this.answeights[pn];
        actions.setScoreOverride(this.qn, pn, number / partposs);
      }
    },
    // an emptied box whose score was not the teacher's own shows that score again
    refill (pn) {
      const key = store.curAver + '-' + this.qn + '-' + store.curQver[this.qn] + '-' + pn;
      if (String(this.curScores[pn]).trim() === '' && !store.scoreOverrides.hasOwnProperty(key)) {
        this.curScores[pn] = this.savedScore(pn);
      }
    },
    // Enter on the score that is already picked does what Enter in the box does
    pickAgain (share, event) {
      if (this.gave(share)) {
        event.preventDefault();
        if (!event.repeat) {
          this.$emit('submitform');
        }
      }
    },
    revealFeedback () {
      this.showfeedback = true;
      store.usedFeedback = true;
      this.$nextTick(() => this.$refs.fbbox.focus());
    },
    updateFeedback (val) {
      store.usedFeedback = true;
      actions.setFeedback(this.qn, val);
    },
    // a button's score takes the place of whatever is in the box, a typing mistake too
    putScore (i, score) {
      this.curScores[i] = score;
      delete store.badScores[this.qn + '-' + i];
      actions.setScoreOverride(this.qn, i, score / this.partPoss[i]);
    },
    isManual (i) {
      return this.qdata.parts[i]?.req_manual === true;
    },
    allFull () {
      for (let i = 0; i < this.answeights.length; i++) {
        // more than full credit stays
        if (this.partPoss[i] > 0 && !(this.curScores[i] >= this.partPoss[i])) {
          this.putScore(i, this.partPoss[i]);
        }
      }
    },
    manualFull () {
      for (let i = 0; i < this.answeights.length; i++) {
        if (this.partPoss[i] > 0 && this.isManual(i) && !(this.curScores[i] >= this.partPoss[i])) {
          this.putScore(i, this.partPoss[i]);
        }
      }
    },
    // the button whose score is in the box now
    gave (share) {
      return this.partPoss.every((poss, i) => (this.hasManual && !this.isManual(i)) ||
        (String(this.curScores[i] ?? '').trim() !== '' && Math.abs(this.curScores[i] - share * poss) < 0.002));
    },
    // the same share of every part; with parts the computer scored, only of those a person scores
    giveCredit (share) {
      for (let i = 0; i < this.answeights.length; i++) {
        if (this.partPoss[i] > 0 && (!this.hasManual || this.isManual(i))) {
          this.putScore(i, Math.round(1000 * share * this.partPoss[i]) / 1000);
        }
      }
    },
    clearWork () {
      store.clearAttempts.type = 'qver';
      store.clearAttempts.qn = this.qn;
      store.clearAttempts.show = true;
    },
    // what the box of one part shows while nothing is typed in it: empty for an answer that waits for a grade
    savedScore (i) {
      const qdata = this.qdata;
      if (qdata.singlescore) {
        return this.ungraded ? (this.canedit ? '' : '-') : qdata.score;
      } else if (qdata.scoreoverride && typeof qdata.scoreoverride !== 'object') {
        // handle the case of a single override
        return Math.round(1000 * qdata.scoreoverride * this.answeights[i] * qdata.points_possible) / 1000;
      } else if (qdata.scoreoverride && qdata.scoreoverride.hasOwnProperty(i)) {
        const poss = qdata.parts[i]?.points_possible || this.answeights[i] * qdata.points_possible;
        return Math.round(1000 * qdata.scoreoverride[i] * poss) / 1000;
      } else if (this.maxTry === 0 || !qdata.parts[i].hasOwnProperty('score')) { // not attempted or not showing
        return 'N/A';
      } else if (this.ungraded && qdata.parts[i].req_manual) {
        return this.canedit ? '' : '-';
      }
      return qdata.parts[i].score;
    },
    initCurScores () {
      for (const key in store.badScores) {
        if (key.startsWith(this.qn + '-')) {
          delete store.badScores[key];
        }
      }
      this.curScores = this.answeights.map((weight, i) => this.savedScore(i));
      const version = store.curAver + '-' + store.curQver[this.qn] + '-' + store.ispractice;
      const same = version === this.version;
      this.version = version;
      this.waited = this.canedit && !this.isPractice && (this.ungraded || (same && this.waited));
      // once open the box stays open after a save, so nothing on the page moves
      this.showfeedback = (this.qdata.hasOwnProperty('feedback') && this.qdata.feedback.length > 0) ||
        (this.waited && store.wantsFeedback) || (same && this.showfeedback);
    },
    showRubric (pn) {
      if (!window.imasrubrics) {
        window.imasrubrics = store.assessInfo.rubrics;
      }
      this.showfeedback = true;
      window.imasrubric_show(
        this.qdata.rubric,
        this.partPoss[pn],
        'scorebox' + this.qn + (this.partPoss.length > 1 ? '-' + pn : ''),
        'fb' + this.qn,
        (this.qn + 1) + (this.partPoss.length > 1 ? ' part ' + (pn + 1) : ''),
        600
      );
    }
  },
  mounted () {
    this.initCurScores();
  },
  watch: {
    undone () {
      this.initCurScores();
    },
    qdata: {
      handler: function (newVal, oldVal) {
        this.initCurScores();
      },
      deep: true
    }
  }
};
</script>

<style>
.scoredetails {
  border-top: 1px solid #ccc;
  padding: 8px;
}
</style>
