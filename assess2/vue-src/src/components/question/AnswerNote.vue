<template>
  <div class="answer-note" :class="{ reserve, warn }">
    <span role="status" :class="{ 'sr-only': slow }">{{ slow ? (verySlow ? $t('answer-very_slow') + ' ' : '') + $t(slowText) : text }}</span>
    <!-- the seconds are to be seen, not read out one by one -->
    <span v-if="slow" aria-hidden="true">{{ $t(waitText, { n: seconds }) }} {{ verySlow ? $t('answer-very_slow') + ' ' : '' }}{{ $t(slowText) }}</span>
    <button v-if="unsaved" type="button" class="secondary" @click="save">
      {{ $t('header-work_save') }}
    </button>
  </div>
</template>

<script>
// The one line under an answer: what to type, whether it is saved, and why a press sent nothing.
import { store, actions } from '@/basicstore';

const SLOW_AFTER = 5;
const VERY_SLOW_AFTER = 15;

export default {
  name: 'AnswerNote',
  // reserve: keep the line's room when it is empty, so nothing below it moves
  // saves: say here whether the answer is saved (some screens say it elsewhere)
  // result: the line above says how the answer did, so nothing more about it is needed
  // note: why the last press sent nothing
  // checks: a right or wrong comes back, so its button says "Checking"
  props: ['qn', 'hint', 'reserve', 'saves', 'result', 'note', 'checks'],
  data: function () {
    return {
      seconds: 0,
      savedHere: false
    };
  },
  computed: {
    sending () {
      return store.submittingQns.includes(this.qn);
    },
    slow () {
      return this.sending && this.seconds >= SLOW_AFTER;
    },
    verySlow () {
      return this.sending && this.seconds >= VERY_SLOW_AFTER;
    },
    waitText () {
      // the same word as on the button
      return this.saving ? 'answer-waiting'
        : !this.turningIn && this.checks ? 'answer-checking' : 'answer-sending';
    },
    turningIn () {
      return store.submittingQns.length > 1; // only the whole assignment is sent together
    },
    saving () {
      // it has not left yet: it waits for a save that is still out
      return store.autoSaving;
    },
    slowText () {
      if (this.saving) {
        return this.turningIn ? 'answer-slow_save_turn_in' : 'answer-slow_save';
      }
      return this.turningIn ? 'answer-slow_turn_in' : 'answer-slow';
    },
    waiting () {
      return store.autosaveQueue.hasOwnProperty(this.qn);
    },
    unsaved () {
      return store.saveFailed && this.waiting && !this.sending;
    },
    warn () {
      return !this.sending && (this.note !== null || this.unsaved);
    },
    savedBefore () {
      return store.assessInfo.questions[this.qn]?.usedautosave?.length > 0;
    },
    text () {
      if (this.sending) {
        return ''; // its button says so
      }
      if (this.note !== null) {
        return this.$t('answer-' + this.note.kind) + (this.unsaved ? ' ' + this.$t('header-work_unsaved') : '');
      }
      if (this.unsaved) {
        return this.$t('header-work_unsaved');
      }
      if (store.unreadable[this.qn]) {
        return ''; // the box says what is wrong
      }
      if (this.saves) {
        if (this.waiting) {
          return this.$t('header-work_saving');
        }
        if (this.result) {
          return '';
        }
        if (this.savedHere) {
          return this.$t('header-work_saved');
        }
        if (this.savedBefore) {
          return this.$t(store.assessInfo.submitby === 'by_assessment' ? 'answer-kept_quiz' : 'answer-kept');
        }
      }
      return this.hint || '';
    }
  },
  watch: {
    sending (now) {
      window.clearInterval(this.clock);
      this.seconds = 0;
      if (now) {
        this.savedHere = false;
        this.clock = window.setInterval(() => { this.seconds++; }, 1000);
      }
    },
    waiting (now) {
      // it left the queue because the server has it, not because it was sent to be checked
      this.savedHere = !now && !store.saveFailed && !this.sending;
    }
  },
  methods: {
    save () {
      actions.submitAutosave(true);
    }
  },
  beforeUnmount () {
    window.clearInterval(this.clock);
  }
};
</script>
