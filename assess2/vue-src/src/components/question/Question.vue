<template>
  <div class="questionwrap questionpane" :class="{ 'one-box': onlyBox, 'own-hint': hint !== '', 'math-keys': mathKeys }" ref="main" tabindex="-1">
    <div v-if = "!questionContentLoaded" role="status">
      {{ opensAfter || $t('loading') }}
    </div>
    <p
      v-if="questionData.withdrawn !== 0"
      class="noticetext"
    >
      <icons name="alert" color="warn" size="medium" />
      {{ $t('question-withdrawn') }}
    </p>
    <div v-if = "errorsToShow.length > 0" class="small">
      <ul>
        <li v-for = "(error,index) in errorsToShow" :key="index">
          {{ error }}
        </li>
      </ul>
    </div>
    <div
      v-if = "questionContentLoaded"
      v-html="questionData.html"
      class = "question"
      :id="'questionwrap' + qn"
      :data-readonly-question="disabled ? '' : null"
      :key="questionData.seed"
      ref = "thisqwrap"
      @focusin = "noteTypingHelp"
      @input = "noteTypingHelp"
      @mousedown.capture = "noteWrongAnswer"
      @click = "selectWrongAnswer"
    />
    <span v-if="skip && answerable" class="sr-only reply-status" role="status">{{ announcement }}</span>
    <score-result
      v-if = "showResultLine"
      :qdata = "questionData"
      :qn = "qn"
    />
    <answer-note
      v-if = "active && answerable"
      :qn = "qn"
      :hint = "showResultLine && onlyBox ? '' : hint"
      :more = "commonHint ? commonHint.longtip : ''"
      :part-tips = "partTips"
      :shared-help = "!onlyBox && buttonsOk"
      :unreadable = "unreadableSays"
      :no-try = "triesApply && (!(questionData.try > 0) || changed)"
      :reserve = "skip && !quietNote && !showResultLine"
      :saves = "skip && !quietNote"
      :result = "showResultLine"
      :settled = "singleAnswer && showResultLine && !changed"
      :clock-by-button = "!!besideButtons"
      :note = "note"
    />
    <question-helps
      v-if = "showHelps"
      :qn = "qn"
    />
    <stem-hint
      v-if="showStemHint"
      :key="questionData.seed"
      :qn="qn"
      :seed="questionData.seed"
      :parts="Object.keys(questionData.answeights || {}).length || 1"
    />

    <div v-if="showWork && questionContentLoaded">
      <button
        v-if = "getwork !== 2"
        @click = "showWorkInput = !showWorkInput"
      >
        {{ showWorkInput ? $t('work-hide') : $t('work-add') }}
      </button>
      <div v-show="getwork === 2 || showWorkInput">
        <showwork-input
          :id="'sw' + qn"
          :qn="qn"
          :value = "questionData.work"
          rows = "16"
          :active = "getwork === 2 || showWorkInput"
          @input = "updateWork"
          @blur = "workChanged"
          @focus = "workFocused"
        />
      </div>
    </div>
    <div v-if="buttons.length > 0 || showSkip || showPrevious || askHref || besideButtons" class="submitbtnwrap" data-marks-enter>
      <button
        v-for = "b in buttons"
        :key = "b.name"
        type = "button"
        :class = "[b.primary ? 'primary' : 'secondary', { 'stem-busy': b.busy, 'stem-check': b.name === 'check', 'stem-waits': b.pale }]"
        :role = "b.to ? 'link' : null"
        :data-enter = "b.enter ? '' : null"
        :aria-describedby = "b.pale ? 'scoresays' + qn : null"
        :disabled = "b.blocked || (b.waits && !canSubmit)"
        @click = "b.press"
      >
        <icons v-if="b.icon" :name="b.icon" alt="" />
        {{ b.label }}
        <span v-if="b.name === 'check'" class="sr-only">
          {{ $t('question_n', {n: qn+1}) }}
        </span>
      </button>
      <span v-if="showSkip || showPrevious || askHref" class="submit-links">
        <button v-if="showSkip" type="button" role="link" class="linkbutton submit-skip" :disabled="held" @click="goTo(qn + 1)">
          {{ $t(submitting && slowReply ? 'question-next' : 'question-skip') }}
        </button>
        <button v-if="showPrevious" type="button" role="link" class="linkbutton" :disabled="held" @click="goTo(qn - 1)">
          {{ $t('question-previous') }}
        </button>
        <a v-if="askHref" :href="askHref" target="help">{{ $t('helps-ask_about_question') }}</a>
      </span>
      <!-- Keep the space for the try count while waiting. The clock is visual only. -->
      <span v-if="besideButtons" class="submit-says">
        <span :class="{ 'not-now': submitting }">{{ besideButtons }}</span>
        <span v-if="submitting && slowReply" class="answer-waited" aria-hidden="true">{{ $t('answer-waited', { n: waited }) }}</span>
      </span>
    </div>
    <p v-if="previewGradeAppliedSeed !== null && previewGradeAppliedSeed === questionData.seed" role="status">
      Preview grade applied.
    </p>
    <stem-grade-preview
      v-if="showStemGradePreview"
      :key="stemGradePreviewKey"
      :qn="qn"
      :seed="questionData.seed"
      :parts="questionData.stem_grade_preview_parts"
      @applied="refreshPreviewScore"
    />
  </div>
</template>

<script>
import { store, actions } from '@/basicstore';
import ScoreResult from '@/components/question/ScoreResult.vue';
import Icons from '@/components/widgets/Icons.vue';
import QuestionHelps from '@/components/question/QuestionHelps.vue';
import AnswerNote from '@/components/question/AnswerNote.vue';
import StemHint from '@/components/question/StemHint.vue';
import StemGradePreview from '@/components/question/StemGradePreview.vue';
import ShowworkInput from '@/components/ShowworkInput.vue';
import { pauseVideos } from '@/components/pauseVideos';
import { firstOpenHomework, mayShowScore, scoreStatus } from '@/mixins/scoreStatus';
import { workAfter } from '@/mixins/submitInMenu';
import { comesBack } from '@/mixins/comesBack';

// what is in the boxes of a question whose answer is still on its way, for a student who leaves and comes back
const sentBoxes = {};

export default {
  name: 'Question',
  props: ['qn', 'active', 'state', 'seed', 'disabled', 'getwork'],
  components: {
    ScoreResult,
    AnswerNote,
    QuestionHelps,
    StemHint,
    StemGradePreview,
    ShowworkInput,
    Icons
  },
  data: function () {
    return {
      work: '',
      lastWorkVal: '',
      showWorkInput: false,
      loadingAttempted: false,
      changed: false,
      typingPart: null,
      visitedParts: [],
      announcement: '',
      note: null, // why a press on the button sent nothing
      unreadableSays: '', // what the only answer box can't read, said on the line under it
      previewGradeAppliedSeed: null,
      mathrendered: false
    };
  },
  computed: {
    questionData () {
      return store.assessInfo.questions[this.qn];
    },
    errorMsg () {
      return store.errorMsg;
    },
    canSubmit () {
      // an autosave runs every few seconds and must not swallow a press; submits wait for it
      return (!store.inTransit || store.autoSaving) && store.submittingQns.length === 0;
    },
    canJumpToAnswer () {
      return (this.questionData.jump_to_answer);
    },
    questionContentLoaded () {
      return (this.questionData.html !== null);
    },
    showStemHint () {
      return !!window.stemStudioHint && store.inProgress && !store.inPrintView &&
        !this.disabled && this.questionContentLoaded && this.questionData.withdrawn === 0;
    },
    showStemGradePreview () {
      return !!window.stemStudioGradePreview && store.inProgress && !store.inPrintView &&
        !this.disabled && this.questionContentLoaded && this.questionData.withdrawn === 0 &&
        this.questionData.stem_grade_preview_parts?.length > 0;
    },
    stemGradePreviewKey () {
      return JSON.stringify([this.questionData.seed, this.questionData.stem_grade_preview_parts]);
    },
    hasSeqNext () {
      return (this.questionData.jsparams &&
        this.questionData.jsparams.hasseqnext);
    },
    hasSubmitAll () {
      return (this.questionData.jsparams &&
        this.questionData.jsparams.submitall === 1);
    },
    buttonsOk () {
      return (store.inProgress &&
        this.questionContentLoaded &&
        !store.inPrintView &&
        !this.disabled &&
        this.questionData.withdrawn === 0 &&
        this.questionData.canretry);
    },
    showSubmit () {
      // A check already accepted as right has nothing new to send. Editing the answer brings the button back.
      if (this.singleAnswer && this.checked && this.result === 'correct' && !this.changed && !this.submitting) {
        return false;
      }
      return (this.buttonsOk && (
        store.assessInfo.submitby === 'by_question' ||
          store.assessInfo.showscores === 'during' ||
          this.hasSeqNext
      ) && (
      // if livepoll, only show if state is 2
        store.assessInfo.displaymethod !== 'livepoll' ||
          this.state === 2
      )
      );
    },
    showNext () {
      return (this.buttonsOk && !this.showSubmit &&
        store.assessInfo.displaymethod === 'skip' &&
        this.qn < store.assessInfo.questions.length - 1);
    },
    skip () {
      return store.assessInfo.displaymethod === 'skip';
    },
    answerable () {
      return store.inProgress && !store.inPrintView && !this.disabled && this.questionContentLoaded &&
        this.questionData.withdrawn === 0;
    },
    quietNote () {
      // the bar with "Turn in" says whether the answers are saved
      return store.turnInBelow;
    },
    status () {
      return scoreStatus(this.questionData, mayShowScore(this.questionData, store.assessInfo));
    },
    result () {
      return this.status.general;
    },
    mathKeys () {
      return this.skip && ['calculated', 'numfunc'].includes(this.onlyBox?.qtype);
    },
    singleAnswer () {
      // Only inputs that report edits (including the math keypad). Separate work and parts can still need resubmission.
      return this.skip && this.homework && !this.hasSeqNext && !this.hasSubmitAll && !this.canJumpToAnswer &&
        !Number(this.questionData.showwork) && this.questionData.parts?.length === 1 &&
        !!this.questionData.parts[0] && !this.questionData.parts[0].req_manual &&
        (this.mathKeys || ['number', 'string', 'choices', 'multans'].includes(this.onlyBox?.qtype));
    },
    revising () {
      return this.singleAnswer && this.checked && this.changed && this.result === 'correct' && this.buttonsOk;
    },
    showResultLine () {
      // once the only answer is changed, what was said about the old one no longer holds
      return this.showScore && this.showResults && !this.revising &&
        !(this.changed && this.questionData.parts.length === 1 &&
          (this.result === 'incorrect' || (this.singleAnswer && this.result === 'partial')));
    },
    checked () {
      return this.showScore && this.showResults && store.assessInfo.displaymethod !== 'livepoll';
    },
    finished () {
      // nothing more to do here: right, handed to the teacher, or out of tries
      return this.checked && (['correct', 'neutral'].includes(this.result) || !this.questionData.canretry_primary);
    },
    isLast () {
      return this.qn >= store.assessInfo.questions.length - 1;
    },
    showSkip () {
      return this.showSubmit && this.skip && !this.isLast && !this.finished;
    },
    showPrevious () {
      // the bar with "Turn in" has it at its other end
      return this.skip && this.active && this.answerable && this.qn > 0 && !store.turnInBelow;
    },
    homework () {
      // each question is handed in by its own button, right or wrong comes back, and nothing is turned in at the end
      return store.assessInfo.submitby === 'by_question' && store.assessInfo.showscores === 'during' &&
        !store.assessInfo.in_practice;
    },
    firstOpen () {
      // the first question that is neither right, nor with the teacher, nor out of tries; -1 when there is none
      return firstOpenHomework(store.assessInfo.questions);
    },
    allFinished () {
      return this.homework && this.firstOpen === -1;
    },
    triesApply () {
      // on a quiz with one try at each question, "1 try left" sounds like the last chance after a mistake
      return this.showSubmit && !store.assessInfo.in_practice && store.assessInfo.displaymethod !== 'livepoll' &&
        !(this.quiz && this.questionData.tries_max === 1);
    },
    triesLeft () {
      if (!this.triesApply || (!this.questionData.canretry_primary && !this.revising)) {
        return '';
      }
      const range = this.questionData.tries_remaining_range;
      return (range
        ? this.$t('header-tries_left_range', { min: range[0], max: range[1] })
        : this.$t('header-tries_left', { n: this.questionData.tries_remaining })) + '.';
    },
    besideButtons () {
      // what a press does, where it is pressed
      if (!this.skip || !this.active || !this.answerable) {
        return '';
      }
      // Editing a correct answer does not withdraw its score or take away the next step.
      if (this.revising) {
        return [this.$t('question-unchecked_edit'), this.triesLeft].filter(Boolean).join(' ');
      }
      if (this.finished) {
        // homework ends without a "Turn in", so its last question says that this was all
        if (!this.homework || !(this.allFinished || this.isLast) || workAfter(store.assessInfo)) {
          return '';
        }
        return this.allFinished ? this.$t('question-all_saved') : this.$t('question-saved_some_open');
      }
      if (this.showResultLine && ['incorrect', 'partial'].includes(this.result)) {
        return ''; // the line above says how many tries are left
      }
      return [
        this.triesLeft,
        this.homework && this.sendLabel === 'question-submit' && !(this.questionData.try > 0) ? this.$t('question-uses_try') : ''
      ].filter(Boolean).join(' ');
    },
    waitsForChange () {
      // Another press on the same answer would send nothing and say why.
      return this.showResultLine && (this.result === 'incorrect' || (this.singleAnswer && this.result === 'partial')) &&
        !!this.questionData.canretry_primary &&
        this.questionData.parts.length === 1 && !this.submitting &&
        ['number', 'calculated', 'choices', 'multans', 'numfunc', 'string'].includes(this.onlyBox?.qtype);
    },
    buttons () {
      const out = [];
      const check = {
        name: 'check',
        label: this.submitLabel,
        pale: this.waitsForChange,
        primary: this.revising || (!this.quiz && this.questionData.canretry_primary && !this.finished),
        enter: this.revising || (!this.quiz && this.questionData.canretry_primary),
        busy: this.submitting && !store.turningIn,
        waits: true,
        press: this.submitQuestion
      };
      if (this.finished && this.skip) {
        if (this.allFinished) {
          out.push({
            name: 'finish',
            label: this.$t('question-finish'),
            primary: !this.revising,
            blocked: this.submitting,
            press: () => actions.gotoSummary()
          });
        }
        if (!this.isLast) {
          out.push({
            name: 'next',
            label: this.$t('question-next'),
            primary: !this.revising && !this.allFinished && !store.turnInBelow,
            blocked: this.held,
            to: true,
            press: () => this.goTo(this.qn + 1)
          });
        } else if (this.homework && this.firstOpen > -1) {
          out.push({
            name: 'open',
            label: this.$t('question-go_to', { n: this.firstOpen + 1 }),
            primary: !this.revising,
            blocked: this.held,
            to: true,
            press: () => this.goTo(this.firstOpen)
          });
        }
      }
      if (this.showSubmit) {
        if (this.revising) {
          out.unshift(check);
        } else {
          out.push(check);
        }
        if (this.canJumpToAnswer) {
          out.push({ name: 'jump', label: this.$t('question-jump_to_answer'), waits: true, press: this.jumpToAnswer });
        }
      } else if (this.showNext && !out.some(b => b.name === 'next')) {
        out.push({
          name: 'next',
          label: this.$t('question-next'),
          primary: this.quiz && !store.turnInBelow,
          enter: this.quiz,
          waits: true,
          to: true,
          press: () => this.goTo(this.qn + 1)
        });
      }
      if (this.showScore && this.questionData.canregen && store.assessInfo.displaymethod !== 'livepoll') {
        out.push({ name: 'similar', label: this.$t('scoreresult-trysimilar'), icon: 'retake', press: this.trySimilar });
      }
      if (this.checked && this.quiz && !this.skip && this.isLast &&
        !((store.assessInfo.singleshowwork & 8) && (store.assessInfo.singleshowwork & 1)) // single showwork, during
      ) {
        out.push({
          name: 'turnin',
          label: this.$t('header-assess_submit'),
          primary: true,
          press: () => actions.submitAssessment()
        });
      }
      return out;
    },
    askHref () {
      // where the teacher takes questions about a problem, "Question Help" above already has that link
      if (!this.checked || !this.active || ['correct', 'neutral'].includes(this.result) ||
        store.assessInfo.help_features?.message === true
      ) {
        return '';
      }
      if (!window.stemAskTeacher) {
        return '';
      }
      const title = this.$t('question_n', { n: this.qn + 1 }) + ', ' + store.assessInfo.name;
      return window.stemAskTeacher + '&title=' + encodeURIComponent(title.replace(/[\u2068\u2069]/g, ''));
    },
    answerBoxes () {
      const params = this.questionData.jsparams || {};
      return Object.keys(params).filter(key => /^\d+$/.test(key)).map(key => params[key]);
    },
    onlyBox () {
      return this.answerBoxes.length === 1 ? this.answerBoxes[0] : null;
    },
    commonHint () {
      // Put matching number tips below the answers. A popover on one
      // part can cover the label of the next.
      const first = this.answerBoxes[0];
      if (first?.qtype !== 'number' || !first.tip) {
        return null;
      }
      return this.answerBoxes.every(box => box?.qtype === 'number' && box.tip === first.tip &&
        box.longtip === first.longtip && box.calcformat === first.calcformat) ? first : null;
    },
    partTips () {
      // Tabbing to the help button may pass through other fields.
      // Keep the instructions for each visited part, in question order.
      return this.visitedParts.slice().sort((a, b) => a - b).map(id => ({
        id,
        label: this.partLabel(id),
        more: this.questionData.jsparams?.[id]?.longtip
      })).filter(part => part.more);
    },
    hintBox () {
      if (!this.onlyBox && !(this.active && this.answerable)) {
        return null;
      }
      return this.commonHint || (this.typingPart && this.questionData.jsparams?.[this.typingPart]);
    },
    hint () {
      const box = this.hintBox;
      if (!box) {
        return '';
      }
      if (!this.commonHint) {
        return this.partLabel(this.typingPart) + ' · ' + box.tip.replace(/<br *\/?>/gi, ' ');
      }
      const plain = (String(box.longtip).match(/<br/g) || []).length === 1; // no rounding or units to mention
      if (plain && !box.calcformat) {
        return this.$t('answer-hint_number');
      }
      return plain && box.calcformat === 'integer' ? this.$t('answer-hint_whole') : box.tip.replace(/\.*\s*$/, '.');
    },
    showScore () {
      return (store.inProgress &&
        !store.inPrintView &&
        !this.disabled &&
        store.assessInfo.displaymethod !== 'drill' &&
        this.hasSeqNext !== true &&
        (this.questionData.hasOwnProperty('score') ||
         this.questionData.status === 'attempted'
        ) &&
        (this.questionData.try > 0 ||
          this.questionData.hasOwnProperty('tries_remaining_range')) &&
        this.questionData.withdrawn === 0
      );
    },
    showResults () {
      return store.assessInfo.show_results;
    },
    quiz () {
      return store.assessInfo.submitby === 'by_assessment';
    },
    submitting () {
      return store.turningIn || store.submittingQns.includes(this.qn);
    },
    slowReply () {
      return store.slowReply;
    },
    waited () {
      return store.waited;
    },
    held () {
      // the student waits for the result, but not for ever: over a slow connection they may go on
      return store.submittingQns.length > 0 && !store.slowReply;
    },
    opensAfter () {
      // this question can't load before the reply to the answer that is on its way
      if (!this.active || store.submittingQns.length === 0 || store.assessInfo.displaymethod !== 'skip') {
        return '';
      }
      if (store.turningIn) {
        return this.$t('answer-slow_turn_in');
      }
      const qn = store.submittingQns[0];
      return this.$t(!store.autoSaving && comesBack(store.assessInfo.questions[qn]) ? 'question-opens_after_check' : 'question-opens_after_send', { n: qn + 1 });
    },
    sendLabel () {
      const checks = comesBack(this.questionData);
      if (this.quiz) {
        return checks ? 'question-checkans' : 'question-saveans';
      }
      return checks ? 'question-submit' : 'question-send';
    },
    submitLabel () {
      let label = this.sendLabel;
      const checks = /submit$|checkans$/.test(label);
      if (this.submitting && !store.turningIn) {
        return this.$t(checks ? 'question-checking' : 'question-sending');
      }
      if (checks && !this.singleAnswer && this.checked && this.questionData.canretry_primary && !this.hasSeqNext && !this.hasSubmitAll &&
        (this.result === 'incorrect' || (this.result === 'partial' && this.status.untried === 0))
      ) {
        return this.$t('question-try_again');
      }
      if (this.hasSeqNext) {
        label += '_seqnext';
      } else if (this.hasSubmitAll) {
        label += '_submitall';
      }
      return this.$t(label);
    },
    showHelps () {
      return ((store.assessInfo.hasOwnProperty('help_features') && (
        store.assessInfo.help_features.message === true ||
        store.assessInfo.help_features.forum > 0)) ||
        (this.questionData.jsparams && this.questionData.jsparams.helps.length > 0));
    },
    errorsToShow () {
      let errors = [];
      if (store.assessInfo.hasOwnProperty('scoreerrors') &&
        store.assessInfo.scoreerrors.hasOwnProperty(this.qn)
      ) {
        errors = errors.concat(store.assessInfo.scoreerrors[this.qn]);
      }
      if (this.questionData.hasOwnProperty('errors')) {
        errors = errors.concat(this.questionData.errors);
      }
      return errors;
    },
    showWork () {
      return ((this.getwork === 1 && store.assessInfo.questions[this.qn].showwork & 1) ||
        (this.getwork === 2 && store.assessInfo.questions[this.qn].showwork & 2));
    }
  },
  methods: {
    focusEmptyBox () {
      // with a mouse and a keyboard, an unanswered question is ready to be typed into. Not on a phone, where the
      // keyboard would cover the question, and not when something else has the focus
      const box = this.skip && this.active && this.answerable && !this.showScore && this.onlyBox &&
        this.$refs.thisqwrap?.querySelector('input[type=text][id^=qn], span[id^="mqinput-"]');
      if (!box || document.activeElement !== document.body || this.lastAnswer.replace(/\|/g, '') !== '' ||
        !window.matchMedia('(hover: hover) and (pointer: fine)').matches
      ) {
        return;
      }
      if (box.tagName === 'INPUT') {
        box.focus({ preventScroll: true });
      } else if (window.MQ && window.MQ(box)) {
        window.MQ(box).focus();
      }
    },
    goTo (qn) {
      this.$router.push('/skip/' + (qn + 1));
    },
    answerNow () {
      return Array.from(this.$refs.thisqwrap.querySelectorAll('input,select,textarea'),
        el => el.type === 'radio' || el.type === 'checkbox' ? el.checked : el.value).join('|');
    },
    answerChanged () {
      return (actions.getChangedQuestions([this.qn])[this.qn] || []).length > 0; // added work is not an answer
    },
    noteChange () {
      // after the answer box has had its own say
      window.setTimeout(() => {
        const wrap = this.$refs.thisqwrap;
        if (!wrap || !this.active || !this.answerable) {
          return;
        }
        const now = this.answerNow();
        if (now !== this.lastAnswer) {
          this.lastAnswer = now;
          this.note = null;
          this.announcement = '';
          // An empty box isn't a submission, but the earlier verdict no longer describes it.
          this.changed = this.answerChanged() || (this.singleAnswer && this.checked &&
            wrap.querySelector('input:is([type=text],[type=hidden])[id^=qn][name^=qn],textarea[name^=qn]')?.value.trim() === '');
        }
      }, 0);
    },
    noteUnreadable () {
      const bad = this.active && this.$refs.main &&
        this.$refs.main.querySelector('[id^=p] .noticetext, .mqfillin-err .noticetext');
      if (!bad) {
        delete store.unreadable[this.qn];
        this.unreadableSays = '';
        return;
      }
      store.unreadable[this.qn] = true;
      if (this.onlyBox && bad.closest('[id^=p]') && bad.textContent !== '') {
        // said on the line under the box, in the place of the hint, so the button below stays where it is
        this.unreadableSays = bad.textContent.trim();
        bad.textContent = '';
      }
    },
    resetTypingHelp () {
      this.typingPart = null;
      this.visitedParts = [];
    },
    partLabel (id) {
      return this.$t('gradebook-part_n', { n: Number(id) % 1000 + 1 });
    },
    noteTypingHelp (event) {
      // When the parts need different instructions, identify the one
      // being edited. Keep its help available as focus moves to More.
      if (!this.active || !this.answerable || this.onlyBox) {
        return;
      }
      // A step button beside an input belongs to that same part.
      const entry = event.target.closest('input[id^="qn"], [id^="mqinput-qn"]') ||
        event.target.closest('.stem-entry[data-stem]')?.querySelector('input[id^="qn"]');
      const id = entry?.id.match(/^(?:mqinput-)?qn(\d+)$/)?.[1];
      const box = this.questionData.jsparams?.[id];
      this.typingPart = box?.tip && box.longtip && ['number', 'calculated'].includes(box.qtype) ? id : null;
      if (this.typingPart && !this.commonHint && !this.visitedParts.includes(id)) {
        this.visitedParts.push(id);
      }
      // The legacy dropdown otherwise reappears for 250 ms on blur.
      if (this.typingPart && window.curehdd === entry.id) {
        window.hideAllEhTips();
      }
    },
    noteWrongAnswer (event) {
      // only the click that arrives there; a second one places the cursor
      const el = event.target.closest('input[type=text], [id^=mqinput-]');
      this.enteringWrong = el && /ans(red|yel|org)/.test(el.className) &&
        !el.contains(document.activeElement) ? el : null;
    },
    readyForCorrection () {
      // Follow the normal result focus only. Leave the phone keyboard closed and respect a move elsewhere.
      const score = this.$refs.main?.querySelector('.scoreresult');
      if (score && this.active && this.skip && document.activeElement !== document.body &&
        !this.$refs.main.contains(document.activeElement)
      ) {
        // The student moved away while waiting. Read the reply without bringing focus back.
        this.announcement = score.innerText;
      }
      if (!this.active || !this.singleAnswer || !this.waitsForChange ||
        !window.matchMedia('(hover: hover) and (pointer: fine)').matches ||
        !score || document.activeElement !== score
      ) {
        return;
      }
      const field = this.$refs.thisqwrap?.querySelector('input[type=text][id^=qn]:enabled');
      if (field && field.getClientRects().length && field.getBoundingClientRect().bottom > 0 &&
        field.getBoundingClientRect().top < window.innerHeight) {
        // Announce the verdict and remaining tries with the selected answer, until the student edits it.
        const describedBy = field.getAttribute('aria-describedby') || '';
        field.setAttribute('aria-describedby', (describedBy + ' ' + score.id).trim());
        field.addEventListener('input', () => {
          const rest = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id !== score.id);
          if (rest.join(' ')) {
            field.setAttribute('aria-describedby', rest.join(' '));
          } else {
            field.removeAttribute('aria-describedby');
          }
        }, { once: true });
        field.focus({ preventScroll: true });
        field.select();
      }
    },
    selectWrongAnswer () {
      const el = this.enteringWrong;
      this.enteringWrong = null;
      if (!el) {
        return;
      }
      if (el.tagName === 'INPUT') {
        el.select();
      } else if (window.MQ && window.MQ(el)) {
        window.MQ(el).select();
      }
    },
    noteAnswer (kind) {
      this.note = { kind: kind, at: Date.now() };
    },
    holdUnreadable () {
      // the first press on an answer the page can't read goes no further, so it uses no try. The reader may be wrong,
      // so a second press sends it as it is. This only reads the boxes
      if (['drill', 'livepoll'].includes(store.assessInfo.displaymethod) ||
        (this.note?.kind === 'held' && Date.now() - this.note.at > 1000)
      ) {
        return false;
      }
      const refs = [];
      for (const pn of actions.getChangedQuestions([this.qn])[this.qn] || []) {
        if (pn === 0) {
          refs.push(this.qn);
        }
        refs.push((this.qn + 1) * 1000 + pn);
      }
      const bad = refs.find((ref) => document.getElementById('qn' + ref) && window.imathasAssess.unreadable(ref));
      if (bad === undefined) {
        return false;
      }
      this.noteAnswer('held');
      const mathbox = document.getElementById('mqinput-qn' + bad);
      if (mathbox && window.MQ) {
        window.MQ(mathbox).focus();
      } else {
        document.getElementById('qn' + bad).focus();
      }
      return true;
    },
    refreshPreviewScore (seed) {
      this.previewGradeAppliedSeed = seed;
      actions.loadQuestion(this.qn, false, false);
    },
    loadQuestionIfNeeded (skiprender) {
      if (this.questionContentLoaded && !this.loadingAttempted) {
        // if question content is loaded, mark it as loading attempted
        this.loadingAttempted = this.questionContentLoaded;
      }
      if (!this.questionContentLoaded && !this.loadingAttempted &&
        this.active && store.errorMsg === null
      ) {
        this.loadingAttempted = true;
        actions.loadQuestion(this.qn, false, false);
      } else if (this.questionContentLoaded && this.active &&
        !this.questionData.rendered && skiprender !== true) {
        this.renderAndTrack();
      }
    },
    submitQuestion () {
      if (this.holdUnreadable()) {
        return;
      }
      this.note = null;
      this.pressed = true;
      this.announcement = '';
      this.previousTry = Number(this.questionData.try || 0);
      this.focusBack = null;
      const typing = document.activeElement;
      if (this.$refs.thisqwrap.contains(typing) && this.answerChanged()) {
        // the same as a press with the mouse; the boxes are locked while the answer is on its way
        typing.blur();
        this.focusBack = typing;
      }
      actions.submitQuestion(this.qn, false);
      // reset timeactive counter
      store.timeActive[this.qn] = 0;
      store.timeActivated[this.qn] = new Date();
    },
    jumpToAnswer () {
      store.confirmObj = {
        body: 'question-jump_warn',
        action: () => actions.loadQuestion(this.qn, false, true)
      };
    },
    updateTime (goingActive) {
      if (!store.timeActivated.hasOwnProperty(this.qn) || goingActive) {
        store.timeActivated[this.qn] = new Date();
      } else if (store.timeActivated.hasOwnProperty(this.qn)) {
        const now = new Date();
        store.timeActive[this.qn] += (now - store.timeActivated[this.qn]);
        delete store.timeActivated[this.qn]; // so it doesn't add more on submitall
      }
    },
    addDirtyTrackers () {
      window.$(this.$refs.thisqwrap).find('input[name],select[name],textarea[name]')
        .off('focus.dirtytrack').off('change.dirtytrack').off('input.dirtytrack')
        .on('focus.dirtytrack', function () {
          if (this.type === 'radio' || this.type === 'checkbox') {
            // focus doesn't make sense here
          } else {
            window.$(this).attr('data-lastval', window.$(this).val());
          }
          // actions.clearAutosaveTimer();
        })
        .on('input.dirtytrack', function () {
          store.somethingDirty = true;
        })
        .on('change.dirtytrack', function () {
          const val = window.$(this).val().trim();
          let changed = false;
          if (this.type === 'radio' || this.type === 'checkbox') {
            changed = true;
          } else if (val !== window.$(this).attr('data-lastval') &&
            (val !== '' || window.$(this).attr('data-lastval').trim() !== '')
          ) {
            changed = true;
          }
          if (changed) {
            store.somethingDirty = true;
            const name = window.$(this).attr('name');
            const m = name.match(/^(qs|qn|tc)(\d+)/);
            if (m !== null) {
              var qn = m[2] * 1;
              var pn = 0;
              if (qn >= 1000) {
                pn = qn % 1000;
                qn = Math.floor(qn / 1000 + 0.001) - 1;
              }

              // autosave value
              const now = new Date();
              const timeactive = store.timeActive[qn] + (now - store.timeActivated[qn]);
              actions.doAutosave(qn, pn, timeactive);
            }
          }
        });
    },
    disableOutOfTries () {
      const trymax = this.questionData.tries_max;
      let qpartcount = 0;
      for (const pkey in this.questionData.jsparams) {
        if (pkey.match(/^\d+$/)) {
          qpartcount++;
        }
      }
      for (const pn in this.questionData.parts) {
        var regex;
        if (this.questionData.parts[pn].try >= trymax && this.questionData.answeights[pn] > 0) {
          // out of tries - disable inputs
          if (Object.keys(this.questionData.parts).length === 1 && qpartcount > 1) {
            // Only one "part" listed, but multiple input boxes.
            // Probably conditional. Disable all boxes
            regex = new RegExp('^(qn|tc|qs)(' + (this.qn) + '\\b|' + (this.qn + 1) + '\\d{3}\\b)');
          } else if (parseInt(pn) === 0) {
            regex = new RegExp('^(qn|tc|qs)(' + (this.qn) + '\\b|' + ((this.qn + 1) * 1000 + pn * 1) + '\\b)');
          } else {
            regex = new RegExp('^(qn|tc|qs)' + ((this.qn + 1) * 1000 + pn * 1) + '\\b');
          }
          window.$(this.$refs.thisqwrap).find('input,select,textarea').each(function (i, el) {
            if (el.name.match(regex)) {
              el.disabled = true;
            }
          });
        }
      }
    },
    renderAndTrack () {
      if (this.questionData.rendered || !this.active) {
        return;
      }
      this.mathrendered = false;
      setTimeout(window.drawPics, 100);
      window.initlinkmarkup(this.$refs.thisqwrap);
      window.rendermathnode(this.$refs.thisqwrap, ()=>this.mathrendered=true);
      window.initSageCell(this.$refs.thisqwrap);
      window.setupSeqPartToggles(this.$refs.thisqwrap);
      this.updateTime(true);
      this.setInitValues();
      // Over a saved edit, compare with the checked answer, so that putting it back is no change.
      if (this.questionData.checked_boxes) {
        actions.setCheckedValues(this.qn, this.questionData.checked_boxes);
      }
      const comesBackTo = this.submitting && sentBoxes[this.qn];
      if (comesBackTo) {
        this.fillBoxes(comesBackTo);
      }
      // add in timeactive from autosave, if exists
      store.timeActive[this.qn] += actions.getInitTimeactive(this.qn);
      this.addDirtyTrackers();
      // set work
      this.work = this.questionData.work;
      window.$(this.$refs.thisqwrap).find('.seqsep')
        .attr('aria-level', store.assessInfo.displaymethod === 'full' ? 3 : 2);
      if (this.disabled) {
        window.$(this.$refs.thisqwrap).find('input,select,textarea').each(function (i, el) {
          if (el.name.match(/^(qn|tc|qs)\d/)) {
            el.disabled = true;
          }
        });
      }
      
      if (this.onlyBox && this.hint !== '') {
        this.onlyBox.tip = this.hint; // the tip on the box says the same as the line it covers
      }
      window.imathasAssess.init(this.questionData.jsparams, store.enableMQ, this.$refs.thisqwrap);
      setTimeout(window.sendLTIresizemsg, 100);
      this.lastAnswer = this.answerNow();
      if (comesBackTo) {
        this.changed = this.answerChanged();
        this.lockBoxes();
      } else if (this.singleAnswer && this.checked) {
        // The server can restore an edit over a previously checked answer.
        this.changed = Array.isArray(this.questionData.usedautosave) && this.questionData.usedautosave.includes(0);
      }
      actions.setRendered(this.qn, true);
      if (store.assessInfo.displaymethod === 'drill' && !store.assessInfo.drawalt) {
        this.focusFirstInput();
      }
      this.focusEmptyBox();
    },
    fillBoxes (boxes) {
      for (const el of this.$refs.thisqwrap.querySelectorAll('input,select,textarea')) {
        const box = boxes.find(b => b.name === el.name && (b.checked === undefined || b.value === el.value));
        if (box && el.type !== 'file') {
          if (box.checked === undefined) {
            el.value = box.value;
          } else {
            el.checked = box.checked;
          }
        }
      }
    },
    lockBoxes () {
      // a change made while the answer is on its way would be lost when the reply comes. Someone still typing when
      // the time ran out is not thrown out of the box
      const wrap = this.$refs.thisqwrap;
      if (wrap) {
        wrap.inert = this.submitting && !wrap.contains(document.activeElement);
      }
    },
    focusFirstInput () {
      if (!this.mathrendered) {
        setTimeout(this.focusFirstInput, 50);
        return; 
      }
      const container = this.$refs.thisqwrap;
      if (!container) {
        return;
      }
      const mqel = container.querySelector('span[id^="mqinput-"]');
      if (mqel) {
        window.MQ(mqel).focus();
        window.MQ(mqel).select();
      } else {
        const inputEl = container.querySelector('input[id^="qn"],select[id^="qn"],textarea[id^="qn"]');
        if (inputEl) {
          inputEl.focus();
          if (typeof inputEl.select === 'function') {
            inputEl.select();
          }
        }
      }
    },
    setSeqNextResult () {
      if (this.hasSeqNext && !this.questionData.jsparams.submitall) {
        let regex = /^(qn|tc|qs)(\d+)/;
        let hasuntried = false;
        let hasincorrect = false;
        let hasok = false;
        let qData = this.questionData;
        let seqStep = window.$(this.$refs.thisqwrap).find('.seqsep').length;

        // look in div following last seqsep for current question part
        window.$(this.$refs.thisqwrap).find('.seqsep').last().next().find('input,select,textarea')
          .each(function (index, el) {
            let match;
            if ((match = el.name.match(regex))) {
              const pn = match[2] % 1000;
              if (!qData.parts.hasOwnProperty(pn) || qData.parts[pn].try === 0) {
                hasuntried = true;
              } else if (qData.parts[pn].try < qData.tries_max &&
                qData.parts[pn].hasOwnProperty('rawscore') &&
                qData.parts[pn].rawscore < 1
              ) {
                hasincorrect = true;
              } else {
                hasok = true;
              }
            }
        });
        let seqresult = '';
        if (hasincorrect) {
          seqresult += this.$t('seqresult-incorrect') + '. ';
        }
        if (hasincorrect || (hasuntried && hasok)) {
          seqresult += this.$t('seqresult-continue') + '. ';
        }
        if (seqresult === '' && seqStep > 1) {
          seqresult += this.$t('seqresult-next') + '. ';
        }
        if (seqresult !== '') {
          const target = window.$(this.$refs.thisqwrap).find('.seqscoreresult').last();
          if (hasincorrect) {
            target.addClass('partial');
          }
          target.text(seqresult).show();
        }
      }
    }, 
    setInitValues () {
      var regex = /^(qn|tc|qs)\d/;
      var thisqn = this.qn;
      window.$(this.$refs.thisqwrap).find('input,select,textarea')
        .each(function (index, el) {
          if (el.name.match(regex)) {
            if (el.type === 'radio' || el.type === 'checkbox') {
              if (el.checked) {
                actions.setInitValue(thisqn, el.name, el.value);
              }
            } else {
              actions.setInitValue(thisqn, el.name, window.$(el).val());
            }
          }
        });
      if (this.showWork) {
        actions.setInitValue(thisqn, 'sw' + this.qn, this.questionData.work);
        this.work = this.questionData.work;
      }
    },
    updateWork (val) {
      this.work = val;
    },
    workChanged () {
      // changed - cue for autosave
      if (this.work !== this.lastWorkVal) {
        store.work[this.qn] = this.work;
        // autosave value
        if (this.getwork === 1) {
          const now = new Date();
          const timeactive = store.timeActive[this.qn] + (now - store.timeActivated[this.qn]);
          actions.doAutosave(this.qn, 'sw', timeactive);
        } else if (this.getwork === 2) {
          this.$emit('workchanged', this.work);
        }
      }
    },
    workFocused () {
      this.lastWorkVal = this.work;
    },
    trySimilar () {
      actions.loadQuestion(this.qn, true);
    }
  },
  updated () {
    if (this.inTransit) { return; } // avoid update triggered by intransit
    if (this.questionContentLoaded) {
      this.disableOutOfTries();
      this.renderAndTrack();
      this.setSeqNextResult();
    } else {
      this.loadQuestionIfNeeded();
    }
  },
  created () {
    this.loadQuestionIfNeeded(true);
    if (!store.timeActive.hasOwnProperty(this.qn)) {
      store.timeActive[this.qn] = 0;
    }
  },
  mounted () {
    // the answer preview, outside this app, says when an answer can't be read
    this.readWatcher = new MutationObserver(() => this.noteUnreadable());
    this.readWatcher.observe(this.$refs.main, { childList: true, subtree: true });
    for (const type of ['input', 'change', 'keyup', 'click', 'focusout']) {
      this.$refs.main.addEventListener(type, this.noteChange, true);
    }
    // the math keypad is outside the question, and tells only jQuery what it typed
    window.$(this.$refs.main).on('input.notechange change.notechange', this.noteChange);
    if (this.questionContentLoaded) {
      this.disableOutOfTries();
      this.renderAndTrack();
      this.setSeqNextResult();
    }
  },
  beforeUnmount () {
    this.readWatcher.disconnect();
    window.$(this.$refs.main).off('.notechange');
    delete store.unreadable[this.qn];
    delete sentBoxes[this.qn];
    if (this.submitting && this.$refs.thisqwrap) {
      sentBoxes[this.qn] = Array.from(this.$refs.thisqwrap.querySelectorAll('input[name],select[name],textarea[name]'), el => ({
        name: el.name,
        value: el.value,
        checked: el.type === 'radio' || el.type === 'checkbox' ? el.checked : undefined
      }));
    }
    actions.setRendered(this.qn, false);
  },
  watch: {
    // A scored retry has new HTML for the same question. Its instructions
    // still apply, even before the student goes back to an answer field.
    'questionData.seed': 'resetTypingHelp',
    'questionData.html': function () {
      this.changed = false;
    },
    errorMsg: {
      handler: function (msg) {
        // said under the answer instead of in a dialog over it
        if (msg === 'nochange' && this.pressed) {
          this.pressed = false;
          store.errorMsg = null;
          this.noteAnswer(this.questionData.try > 0 ? 'nochange' : 'noanswer');
        }
      },
      flush: 'sync' // before the dialog opens
    },
    submitting: function (now) {
      this.lockBoxes();
      if (!now) {
        delete sentBoxes[this.qn];
        if (this.pressed && !store.saveFailed && this.questionData.try > this.previousTry) {
          this.$nextTick(this.readyForCorrection);
        }
        this.pressed = false;
        if (this.focusBack && store.saveFailed) {
          this.focusBack.focus({ preventScroll: true }); // nothing came back, so go on where it was
        }
        this.focusBack = null;
      }
    },
    note: function (note) {
      // it is about the answer as it is now, also when a box took its last change only as it was sent
      if (note && this.$refs.thisqwrap) {
        this.lastAnswer = this.answerNow();
      }
    },
    active: function (newVal, oldVal) {
      this.loadQuestionIfNeeded();
      this.updateTime(newVal);
      this.noteUnreadable();
      if (newVal === false) {
        pauseVideos(this.$refs.main);
      }
    },
    state: function (newVal, oldVal) {
      if ((newVal > 1 && oldVal <= 1) ||
          (newVal === 4 && oldVal < 4) ||
          (newVal === 3 && oldVal === 4)
      ) {
        // force reload
        actions.loadQuestion(this.qn, false, false);
      }
    },
    qn: function (newVal, oldVal) {
      this.resetTypingHelp();
      actions.setRendered(oldVal, false);
    },
    seed: function (newVal, oldVal) {
      actions.loadQuestion(this.qn, false, false);
    }
  }
};
</script>
<style>
  .submit-links {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 0 20px;
    margin-inline-start: 8px;
  }
  .seqscoreresult {
    padding: 8px;
    margin-top: 12px;
    background-color: #f3f3f3;
  }
  .seqscoreresult.partial {
    background-color: #fff9dd;
  }
</style>
