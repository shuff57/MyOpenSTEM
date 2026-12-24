<template>
  <div class="scoredetails" v-show="!emptyForStudent">
    <menu-button
      v-if="canedit"
      class = "floatright"
      :options = "moreOptions"
      position = "right"
      nobutton = "true"
      noarrow = "true"
      :id = "'qmore' + qn"
    >
      <template v-slot:button>
        <icons name="more" size="medium"/>
      </template>
    </menu-button>
    <gb-ai-suggestions
      v-if="!isPractice"
      :qdata="qdata"
      :qn="qn"
      :canedit="canedit"
      :possible="partPoss"
    />
    <!-- the question's heading already gives a student this score -->
    <div :class="{ 'gb-scorerow': canedit }" v-if="canedit || (qdata.hasOwnProperty('score') && qdata.score !== 'N/A' && (!ownWork || partPoss.length > 1))">
      {{ $t('gradebook-score') }}:
      <span v-if="!canedit && ungraded">
        {{ $t('gradebook-not_graded') }}
      </span>
      <span v-else-if="!canedit">
        {{ qdata.score }}/{{ qdata.points_possible }}
      </span>
      <span v-if="canedit || partPoss.length > 1">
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
            pattern="N\/A|\d*\.?\d*"
            v-model="curScores[i]"
            :aria-label="$t('gradebook-score') + ' ' + $t('question_n', {n:Number(qn)+1}) +
              (partPoss.length > 1 ? ' ' + $t('gradebook-part_n', {n:i+1}) : '')"
            @input="updateScore(i, $event)"
            @keyup.enter="$emit('submitform')"
          /><span v-else>{{ curScores[i] }}</span>/{{ poss }}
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
      <strong v-if="hasBadScore" class="noticetext" role="alert">{{ $t('gradebook-enter_number') }}</strong>
      <button
        v-if="canedit && !isPractice"
        type="button"
        @click="allFull"
        class="slim"
      >
        {{ fullCreditLabel }}
      </button>
      <button
        v-if="canedit && hasManual && !isPractice"
        type="button"
        @click="manualFull"
        class="slim"
      >
        {{ $t('gradebook-full_manual_parts') }}
      </button>
      <button
        v-if="canedit && !isPractice && showfeedback === false"
        type="button"
        class="slim"
        @click="revealFeedback"
      >
        {{ $t('gradebook-add_feedback') }}
      </button>
    </div>
    <gb-feedback
      :show="showfeedback"
      :canedit = "canedit"
      :useeditor = "useEditor"
      :label = "ownWork ? $t('gradebook-teacher_comment') : null"
      ref = "fbbox"
      :qn = "qn"
      :value = "qdata.feedback"
      @update = "updateFeedback"
    />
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
import { store, actions } from './gbstore';
import { needsGrade, partWaiting, pendingCheck } from './needsGrade';
import GbAiSuggestions from '@/gbviewassess/GbAiSuggestions.vue';
import GbAllTries from '@/gbviewassess/GbAllTries.vue';
import GbPenalties from '@/gbviewassess/GbPenalties.vue';
import Icons from '@/components/widgets/Icons.vue';
import MenuButton from '@/components/widgets/MenuButton.vue';
import GbFeedback from '@/gbviewassess/GbFeedback.vue';
import StemGradePreview from '@/components/question/StemGradePreview.vue';

export default {
  name: 'GbScoreDetails',
  props: ['qdata', 'qn', 'canedit', 'showfull', 'showtimes'],
  components: {
    GbAllTries,
    GbPenalties,
    MenuButton,
    Icons,
    GbFeedback,
    StemGradePreview,
    GbAiSuggestions
  },
  data: function () {
    return {
      curScores: [],
      showfeedback: false,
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
      if (this.canedit || this.showfeedback || this.aiGradeStatus || this.showMessage ||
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
    hasBadScore () {
      return Object.keys(store.badScores).some(key => key.startsWith(this.qn + '-'));
    },
    ungraded () {
      return !store.assessInfo.hasOwnProperty('scoreoverride') && needsGrade(this.qdata);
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
      let avercnt = store.assessInfo.assess_versions.length - 1;
      if (store.assessInfo.has_practice) {
        avercnt--;
      }
      return (store.curAver === avercnt);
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
      const out = [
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
      ];
      if (store.assessInfo?.can_message) {
        out.unshift({
          label: this.$t('gradebook-use_in_msg'),
          link: this.useInMsg,
          popup: true,
          popupwidth: 600,
          popupheight: 'auto'
        });
      }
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
    revealFeedback () {
      this.showfeedback = true;
      this.$nextTick(() => this.$refs.fbbox.focus());
    },
    updateFeedback (val) {
      actions.setFeedback(this.qn, val);
    },
    allFull () {
      for (let i = 0; i < this.answeights.length; i++) {
        if (this.curScores[i] === 'N/A' || this.curScores[i] < this.partPoss[i]) {
          this.curScores[i] = this.partPoss[i];
          actions.setScoreOverride(this.qn, i, this.curScores[i] / this.partPoss[i]);
        }
      }
    },
    manualFull () {
      for (let i = 0; i < this.answeights.length; i++) {
        if (this.qdata.parts[i] && this.qdata.parts[i].hasOwnProperty('req_manual') &&
          this.qdata.parts[i].req_manual === true &&
          (this.curScores[i] === 'N/A' || this.curScores[i] < this.partPoss[i])
        ) {
          this.curScores[i] = this.partPoss[i];
          actions.setScoreOverride(this.qn, i, this.curScores[i] / this.partPoss[i]);
        }
      }
    },
    clearWork () {
      store.clearAttempts.type = 'qver';
      store.clearAttempts.qn = this.qn;
      store.clearAttempts.show = true;
    },
    initCurScores () {
      // a reload of the same version, as after approving an AI suggestion,
      // must not wipe what the teacher has typed but not saved
      const shown = store.curAver + '-' + this.qn + '-' + store.curQver[this.qn];
      const reload = shown === this.shownVersion;
      this.shownVersion = shown;
      if (!reload) {
        for (const key in store.badScores) {
          if (key.startsWith(this.qn + '-')) {
            delete store.badScores[key];
          }
        }
      }
      var out = [];
      for (let i = 0; i < this.answeights.length; i++) {
        if (this.qdata.singlescore) {
          out.push(this.ungraded ? (this.canedit ? '' : '-') : this.qdata.score);
        } else if (this.qdata.scoreoverride && typeof this.qdata.scoreoverride !== 'object') {
          // handle the case of a single override
          let partscore = this.qdata.scoreoverride * this.answeights[i] * this.qdata.points_possible;
          partscore = Math.round(1000 * partscore) / 1000;
          out.push(partscore);
        } else if (this.qdata.scoreoverride && this.qdata.scoreoverride.hasOwnProperty(i)) {
          if (this.qdata.parts[i] && this.qdata.parts[i].points_possible) {
            out.push(Math.round(1000 * this.qdata.scoreoverride[i] * this.qdata.parts[i].points_possible) / 1000);
          } else {
            out.push(Math.round(1000 * this.qdata.scoreoverride[i] * this.answeights[i] * this.qdata.points_possible) / 1000);
          }
        } else if (this.maxTry === 0 || !this.qdata.parts[i].hasOwnProperty('score')) { // not attempted or not showing
          out.push('N/A');
        } else if (this.ungraded && partWaiting(this.qdata, i) &&
          !(pendingCheck(this.qdata, i) && this.qdata.parts[i].score > 0)
        ) {
          out.push(this.canedit ? '' : '-');
        } else {
          out.push(this.qdata.parts[i].score);
        }
      }
      for (let i = 0; i < out.length; i++) {
        const unsaved = store.scoreOverrides[shown + '-' + i];
        if (reload && (unsaved !== undefined || store.badScores[this.qn + '-' + i])) {
          out[i] = this.curScores[i];
        } else if (unsaved !== undefined) {
          out[i] = unsaved === '' ? '' : Math.round(1000 * unsaved * this.partPoss[i]) / 1000;
        }
      }
      this.curScores = out;
      this.showfeedback = (reload && this.showfeedback) || store.feedbacks[shown] !== undefined ||
        (this.qdata.hasOwnProperty('feedback') && this.qdata.feedback.length > 0) ||
        (this.canedit && this.ungraded);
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
