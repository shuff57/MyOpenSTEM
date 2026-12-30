<template>
  <div class="answer-note" :class="{ reserve, helps: more || partTips.length, warn, wrong: showsUnreadable, kept: showsSaved }">
    <span ref="words" :style="helpShown ? { minHeight: room + 'px' } : null"><!-- one line of words, with what belongs to them -->
      <icons v-if="showsSaved" name="tick" color="currentColor" alt="" class="answer-note-tick" />
      <span role="status">{{ text }}</span>
      <!-- seen only: said aloud, it would be said again every second -->
      <span v-if="sending && slowReply && !clockByButton && waited >= 10" class="answer-waited" aria-hidden="true">{{ ' ' + $t('answer-waited', { n: waited }) }}</span>
      <span v-if="sharedHelp && hint && text !== hint" class="answer-format">{{ (text ? ' · ' : '') + hint }}</span>
      <template v-if="offerHelp">
        {{ ' ' }}<button type="button" class="linkbutton answer-more" :aria-expanded="open ? 'true' : 'false'" @click="open = !open" @keydown.esc="open = false">
          {{ $t('answer-more') }}
        </button>
      </template>
    </span>
    <button v-if="unsaved" type="button" class="secondary" @click="save">
      {{ $t('header-work_save') }}
    </button>
    <!-- the tip of the answer box, from the question itself. Once open, it and the most room the words had stay while
      the answer is typed and saved: closing or shrinking by itself, it would pull the button from under a press -->
    <div v-if="helpShown" class="answer-more-text">
      <div v-if="more" v-html="more"></div>
      <div v-for="part in partTips" :key="part.id">
        <strong>{{ part.label }}</strong>
        <div v-html="part.more"></div>
      </div>
    </div>
  </div>
</template>

<script>
// The one line under an answer: what to type, whether it is saved, and why a press sent nothing.
import { store, actions } from '@/basicstore';
import Icons from '@/components/widgets/Icons.vue';
import { comesBack } from '@/mixins/comesBack';

export default {
  name: 'AnswerNote',
  // reserve: keep the line's room when it is empty, so nothing below it moves
  // saves: say here whether the answer is saved (some screens say it elsewhere)
  // result: the line above says how the answer did, so nothing more about it is needed
  // note: why the last press sent nothing
  // more: the longer help on typing an answer, behind a link after the hint
  // sharedHelp: keep the shared typing help available while other parts are being saved or retried
  // unreadable: what the answer box says it can't read, when this line says it for the box
  // noTry: what is in the box has not used a try yet
  components: { Icons },
  props: ['qn', 'hint', 'reserve', 'saves', 'result', 'note', 'more', 'partTips', 'sharedHelp', 'unreadable', 'noTry', 'settled', 'clockByButton'],
  data: function () {
    return {
      open: false,
      room: 0,
      savedHere: false
    };
  },
  computed: {
    sending () {
      return store.turningIn || store.submittingQns.includes(this.qn);
    },
    slowReply () {
      return store.slowReply;
    },
    waited () {
      return store.waited;
    },
    otherSending () {
      // the answer to another question is still on its way: the button here waits for it, and so does saving
      if (this.sending || store.submittingQns.length !== 1 || store.assessInfo.displaymethod !== 'skip') {
        return '';
      }
      const qn = store.submittingQns[0];
      return this.$t(!store.autoSaving && comesBack(store.assessInfo.questions[qn]) ? 'answer-other_checking' : 'answer-other_sending', { n: qn + 1 });
    },
    offerHelp () {
      return (this.more || this.partTips.length > 0) && (this.sharedHelp ||
        (!this.result && (this.open || this.showsUnreadable || (this.hint && this.text === this.hint))));
    },
    helpShown () {
      return this.open && this.offerHelp;
    },
    slowText () {
      if (store.autoSaving) {
        // it has not left yet: it waits for a save that is still out
        return store.turningIn ? 'answer-slow_save_turn_in' : 'answer-slow_save';
      }
      if (store.turningIn) {
        return 'answer-slow_turn_in';
      }
      if (store.assessInfo.displaymethod !== 'skip' || store.assessInfo.questions.length < 2) {
        return 'answer-slow';
      }
      return comesBack(store.assessInfo.questions[this.qn]) ? 'answer-slow_checking' : 'answer-slow_sending';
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
        store.somethingDirty || this.waiting || this.result || this.otherSending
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
        return store.slowReply ? this.$t(this.slowText) : ''; // until then its button says so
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
      if (this.otherSending) {
        return this.otherSending;
      }
      if (this.saves) {
        // The server has already marked this answer. Clearing its old autosave can lag by a frame.
        if (this.waiting && !this.settled) {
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
      if (now) {
        this.savedHere = false;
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
    }
  }
};
</script>
