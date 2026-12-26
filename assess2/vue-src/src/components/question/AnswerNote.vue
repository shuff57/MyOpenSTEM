<template>
  <div class="answer-note" :class="{ reserve, warn, wrong: showsUnreadable, kept: showsSaved }">
    <span ref="words" :style="helpShown ? { minHeight: room + 'px' } : null"><!-- one line of words, with what belongs to them -->
      <icons v-if="showsSaved" name="tick" color="currentColor" alt="" class="answer-note-tick" />
      <span role="status">{{ text }}</span>
      <template v-if="more && (open || text === hint) && !result && hint">
        {{ ' ' }}<button type="button" class="linkbutton answer-more" :aria-expanded="open ? 'true' : 'false'" @click="open = !open">
          {{ $t('answer-more') }}
        </button>
      </template>
    </span>
    <button v-if="unsaved" type="button" class="secondary" @click="save">
      {{ $t('header-work_save') }}
    </button>
    <button v-if="slow && canResend" type="button" class="secondary" @click="sendAgain">
      {{ $t('answer-send_again') }}
    </button>
    <!-- the tip of the answer box, from the question itself. Once open, it and the most room the words had stay while
      the answer is typed and saved: closing or shrinking by itself, it would pull the button from under a press -->
    <div v-if="helpShown" class="answer-more-text" v-html="more"></div>
  </div>
</template>

<script>
// The one line under an answer: what to type, whether it is saved, and why a press sent nothing.
import { store, actions } from '@/basicstore';
import Icons from '@/components/widgets/Icons.vue';

const SLOW_AFTER = 5000;

export default {
  name: 'AnswerNote',
  // reserve: keep the line's room when it is empty, so nothing below it moves
  // saves: say here whether the answer is saved (some screens say it elsewhere)
  // result: the line above says how the answer did, so nothing more about it is needed
  // note: why the last press sent nothing
  // more: the longer help on typing an answer, behind a link after the hint
  // unreadable: what the answer box says it can't read, when this line says it for the box
  // noTry: what is in the box has not used a try yet
  components: { Icons },
  props: ['qn', 'hint', 'reserve', 'saves', 'result', 'note', 'more', 'unreadable', 'noTry'],
  data: function () {
    return {
      slow: false,
      open: false,
      room: 0,
      savedHere: false
    };
  },
  computed: {
    sending () {
      return store.submittingQns.includes(this.qn);
    },
    helpShown () {
      return !!this.more && this.open && !this.result;
    },
    canResend () {
      return store.canResend;
    },
    slowText () {
      if (store.autoSaving) {
        // it has not left yet: it waits for a save that is still out
        return store.turningIn ? 'answer-slow_save_turn_in' : 'answer-slow_save';
      }
      return store.turningIn ? 'answer-slow_turn_in' : this.canResend ? 'answer-slow_resend' : 'answer-slow';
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
    showsUnreadable () {
      return !this.sending && !!this.unreadable;
    },
    savedText () {
      if (!this.saves || this.sending || this.note !== null || this.unsaved || store.unreadable[this.qn] ||
        this.waiting || this.result
      ) {
        return '';
      }
      if (this.savedHere) {
        return this.$t('header-work_saved');
      }
      return this.savedBefore
        ? this.$t(store.assessInfo.submitby === 'by_assessment' ? 'answer-kept_quiz' : 'answer-kept') : '';
    },
    showsSaved () {
      return this.savedText !== '';
    },
    text () {
      if (this.sending) {
        return this.slow ? this.$t(this.slowText) : ''; // until then its button says so
      }
      if (this.note !== null) {
        return (this.unreadable ? this.unreadable + ' ' : '') + this.$t('answer-' + this.note.kind) +
          (this.unsaved ? ' ' + this.$t('header-work_unsaved') : '');
      }
      if (this.unreadable) {
        return this.unreadable + (this.noTry ? ' ' + this.$t('answer-no_try') : '') +
          (this.unsaved ? ' ' + this.$t('header-work_unsaved') : '');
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
        if (this.result || this.showsSaved) {
          return this.savedText;
        }
      }
      return this.hint || '';
    }
  },
  watch: {
    sending (now) {
      window.clearTimeout(this.clock);
      this.slow = false;
      if (now) {
        this.savedHere = false;
        this.clock = window.setTimeout(() => { this.slow = true; }, SLOW_AFTER);
      }
    },
    waiting (now) {
      // it left the queue because the server has it, not because it was sent to be checked
      this.savedHere = !now && !store.saveFailed && !this.sending;
    }
  },
  updated () {
    this.room = this.helpShown ? Math.max(this.room, this.$refs.words.offsetHeight) : 0;
  },
  methods: {
    save () {
      actions.submitAutosave(true);
    },
    sendAgain () {
      actions.resendAnswer();
    }
  },
  beforeUnmount () {
    window.clearTimeout(this.clock);
  }
};
</script>
