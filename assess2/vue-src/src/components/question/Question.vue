<template>
  <div class = "questionwrap questionpane" ref="main" tabindex="-1">
    <div v-if = "!questionContentLoaded">
      {{ $t('loading') }}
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
      @mousedown.capture = "noteWrongAnswer"
      @click = "selectWrongAnswer"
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
    <div v-if="showSubmit" class="submitbtnwrap">
      <button
        type = "button"
        @click = "submitQuestion"
        :class = "[submitClass, { 'stem-busy': submitting }]"
        :disabled = "!canSubmit"
      >
        {{ submitLabel }}
        <span class="sr-only">
          {{ $t('question_n', {n: qn+1}) }}
        </span>
      </button>
      <button
        v-if = "canJumpToAnswer"
        type = "button"
        @click = "jumpToAnswer"
        class = "secondary"
        :disabled = "!canSubmit"
      >
        {{ $t('question-jump_to_answer') }}
      </button>
    </div>
    <div v-else-if="showNext"  class="submitbtnwrap">
      <router-link
        :to="'/skip/'+ (this.qn + 2)"
        custom
        v-slot="{ navigate }"
      >
        <button
          type="button"
          @click="navigate"
          @keypress.enter="navigate"
          role="link"
          :class="quiz ? 'primary' : 'secondarybtn'"
          :disabled = "!canSubmit"
        >
          <icons name="right" />
          {{ $t('question-next') }}
        </button>
      </router-link>
    </div>
    <p v-if="slow && submitting" class="stem-slow" role="status">
      {{ $t('question-slow') }}
    </p>
    <score-result
      v-if = "showScore && showResults"
      :qdata = "questionData"
      :qn = "qn"
    />
    <div v-else-if = "showScore && questionData.canregen"
      class="scoreresult neutral"
      tabindex = "-1"
    >
      <button
        type = "button"
        @click = "trySimilar"
      >
        <icons name="retake" alt="" />
        {{ $t('scoreresult-trysimilar') }}
      </button>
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
import StemHint from '@/components/question/StemHint.vue';
import StemGradePreview from '@/components/question/StemGradePreview.vue';
import ShowworkInput from '@/components/ShowworkInput.vue';
import { pauseVideos } from '@/components/pauseVideos';

export default {
  name: 'Question',
  props: ['qn', 'active', 'state', 'seed', 'disabled', 'getwork'],
  components: {
    ScoreResult,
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
      slow: false,
      previewGradeAppliedSeed: null,
      mathrendered: false
    };
  },
  computed: {
    questionData () {
      return store.assessInfo.questions[this.qn];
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
    submitClass () {
      return (store.assessInfo.submitby === 'by_assessment' || !this.questionData.canretry_primary)
        ? 'secondary'
        : 'primary';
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
      return store.submittingQns.includes(this.qn);
    },
    submitLabel () {
      let label = 'question-';
      if (store.assessInfo.submitby === 'by_question') {
        // "Check" only when a result comes back at once; a written answer is sent to the teacher
        const manual = Object.values(this.questionData.parts || {}).some((part) => part.req_manual) ||
          /<textarea|type=["']?file/.test(this.questionData.html || '');
        label += (store.assessInfo.showscores === 'during' && !manual &&
          store.assessInfo.displaymethod !== 'livepoll') ? 'submit' : 'send';
      } else if (store.assessInfo.showscores === 'during') {
        // by assessment, show scores
        label += 'checkans';
      } else {
        // by assessment, with one try
        label += 'saveans';
      }
      if (store.submittingQns.includes(this.qn)) {
        return this.$t(/submit$|checkans$/.test(label) ? 'question-checking' : 'question-sending');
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
    noteUnreadable () {
      const bad = this.active && this.$refs.main &&
        this.$refs.main.querySelector('[id^=p] .noticetext, .mqfillin-err .noticetext');
      if (bad) {
        store.unreadable[this.qn] = true;
      } else {
        delete store.unreadable[this.qn];
      }
    },
    noteWrongAnswer (event) {
      // only the click that arrives there; a second one places the cursor
      const el = event.target.closest('input[type=text], [id^=mqinput-]');
      this.enteringWrong = el && /ans(red|yel|org)/.test(el.className) &&
        !el.contains(document.activeElement) ? el : null;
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
      if (actions.submitQuestion(this.qn, false) === false) return;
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
      // Figure controls can change the answer repeatedly without ever
      // focusing it. Compare with the last change, including clears and undo.
      const root = this.$refs.thisqwrap;
      const previous = new WeakMap();
      const locked = el => root.hasAttribute('data-readonly-question') || el.readOnly || el.matches(':disabled');
      const value = el => {
        const raw = window.$(el).val();
        return Array.isArray(raw) ? JSON.stringify(raw) : (raw ?? '').trim();
      };
      window.$(root).find('input[name],select[name],textarea[name]')
        .off('.dirtytrack')
        .each(function () {
          previous.set(this, value(this));
        })
        .on('input.dirtytrack', function () {
          if (!locked(this)) store.somethingDirty = true;
        })
        .on('change.dirtytrack', function () {
          if (locked(this)) return;
          // The value of a checkbox or radio does not describe its checked
          // state, and different files can have the same name.
          const val = value(this);
          if (['radio', 'checkbox', 'file'].includes(this.type) || val !== previous.get(this)) {
            previous.set(this, val);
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
      
      window.imathasAssess.init(this.questionData.jsparams, store.enableMQ, this.$refs.thisqwrap);
      setTimeout(window.sendLTIresizemsg, 100);
      actions.setRendered(this.qn, true);
      if (store.assessInfo.displaymethod === 'drill' && !store.assessInfo.drawalt) {
        this.focusFirstInput();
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
                !qData.parts[pn].req_manual && // not graded yet is not wrong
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
    if (this.questionContentLoaded) {
      this.disableOutOfTries();
      this.renderAndTrack();
      this.setSeqNextResult();
    }
  },
  beforeUnmount () {
    this.readWatcher.disconnect();
    delete store.unreadable[this.qn];
    actions.setRendered(this.qn, false);
  },
  watch: {
    submitting: function (now) {
      window.clearTimeout(this.slowTimer);
      this.slow = false;
      if (now) {
        this.slowTimer = window.setTimeout(() => { this.slow = true; }, 5000);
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
      actions.setRendered(oldVal, false);
    },
    seed: function (newVal, oldVal) {
      actions.loadQuestion(this.qn, false, false);
    }
  }
};
</script>
<style>
  .seqscoreresult {
    padding: 8px;
    margin-top: 12px;
    background-color: #f3f3f3;
  }
  .seqscoreresult.partial {
    background-color: #fff9dd;
  }
</style>
