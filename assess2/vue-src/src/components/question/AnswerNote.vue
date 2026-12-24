<template>
  <div class="answer-note" :class="{ reserve, warn }">
    <span role="status" :class="{ 'sr-only': slow }">{{ slow ? $t(slowText) : text }}</span>
    <!-- the seconds are to be seen, not read out one by one -->
    <span v-if="slow" aria-hidden="true">{{ $t(saving ? 'answer-waiting' : 'answer-sending', { n: seconds }) }} {{ $t(slowText) }}</span>
    <button v-if="canResend" type="button" class="secondary" @click="resend">
      {{ $t('answer-send_again') }}
    </button>
    <button v-else-if="unsaved" type="button" class="secondary" @click="save">
      {{ $t('header-work_save') }}
    </button>
  </div>
</template>

<script>
// The one line under an answer: what to type, whether it is saved, and what happened to a check.
import { store, actions } from '@/basicstore';

const SLOW_AFTER = 5;
const RESEND_AFTER = 15;

export default {
  name: 'AnswerNote',
  // reserve: keep the line's room when it is empty, so nothing below it moves
  // saves: say here whether the answer is saved (some screens say it elsewhere)
  // result: the line above says how the answer did, so nothing more about it is needed
  props: ['qn', 'hint', 'reserve', 'saves', 'result'],
  data: function () {
    return {
      seconds: 0,
      sentAt: 0,
      savedHere: false
    };
  },
  computed: {
    sending () {
      return store.submittingQns.includes(this.qn) || store.turningIn;
    },
    slow () {
      return this.sending && this.seconds >= SLOW_AFTER;
    },
    turningIn () {
      return store.turningIn;
    },
    saving () {
      // it has not left yet. It never goes past a save: the save could arrive last and put back older text
      return store.autoSaving;
    },
    slowText () {
      if (this.saving) {
        return this.turningIn ? 'answer-slow_save_turn_in' : 'answer-slow_save';
      }
      return this.turningIn ? 'answer-slow_turn_in' : 'answer-slow';
    },
    onItsWay () {
      return this.sending && store.canResend;
    },
    canResend () {
      return this.slow && this.onItsWay && this.seconds - this.sentAt >= RESEND_AFTER;
    },
    waiting () {
      return store.autosaveQueue.hasOwnProperty(this.qn);
    },
    unsaved () {
      return store.saveFailed && this.waiting && !this.sending;
    },
    note () {
      return store.answerNotes[this.qn];
    },
    warn () {
      return !this.sending && (this.note !== undefined || this.unsaved);
    },
    savedBefore () {
      return store.assessInfo.questions[this.qn]?.usedautosave?.length > 0;
    },
    text () {
      if (this.sending) {
        return ''; // its button says so
      }
      if (this.note !== undefined) {
        const said = this.$t('answer-' + this.note.kind, {
          answer: this.note.answer, named: this.note.answer ? 'yes' : 'no'
        });
        if (this.note.kind !== 'arrived_work') {
          return said;
        }
        return said + ' ' + this.$t(this.unsaved ? 'answer-work_unsaved' : (this.waiting ? 'answer-work_saving' : 'answer-work_saved'));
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
          return this.$t('answer-kept');
        }
      }
      return this.hint || '';
    }
  },
  watch: {
    sending (now) {
      window.clearInterval(this.clock);
      this.seconds = this.sentAt = 0;
      if (now) {
        this.savedHere = false;
        this.clock = window.setInterval(() => { this.seconds++; }, 1000);
      }
    },
    onItsWay () {
      this.sentAt = this.seconds;
    },
    waiting (now) {
      // it left the queue because the server has it, not because it was sent to be checked
      this.savedHere = !now && !store.saveFailed && !this.sending;
    }
  },
  methods: {
    resend () {
      this.sentAt = this.seconds;
      actions.resendCheck();
    },
    save () {
      actions.submitAutosave(true);
    }
  },
  beforeUnmount () {
    window.clearInterval(this.clock);
  }
};
</script>
