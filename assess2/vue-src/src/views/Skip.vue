<template>
  <div class="home">
    <a href="#" class="sr-only" id="skipnav" @click.prevent="jumpFocus">
      {{ $t('jumptocontent') }}
    </a>
    <assess-header></assess-header>
    <div class="skip-question-card">
      <skip-question-header :qn="qn"/>
      <div
        class="scrollpane"
        role="region"
        ref="scrollpane"
        :aria-label="$t('regions-questions')"
      >
      <intro-text
        :active = "qn == -1"
        :html = "intro"
        key = "-1"
      />
      <feedback 
        :active = "qn == -1"
        qn = "general"
      />
      <router-link
          v-if = "qn == -1"
          :to="'/skip/1'"
          custom
          v-slot="{ navigate }"
      >
        <button
          type="button"
          @click="navigate"
          @keypress.enter="navigate"
          role="link"
        >
          <icons name="right" alt=""/>
          {{ $t('question-firstq') }}
        </button>
      </router-link>
      <inter-question-text-skiplist
        pos = "before"
        :qn = "qn"
      />
      <div
        v-for="curqn in questionArray"
        :key="curqn"
        :class="{inactive: curqn != qn}"
        :aria-hidden = "curqn != qn"
      >
        <h2 class="sr-only">
          {{ $t('question_n', { n: curqn + 1 }) }}
        </h2>
        <feedback
          :active = "curqn == qn"
          :qn = "curqn"
        />
        <question
          :qn="curqn"
          :active="curqn == qn"
          :getwork="1"
        />
      </div>
      <showwork-single 
        v-if = "showSingleShowwork && qn == singleworkQn"
        :showheader="false"
      />
      <inter-question-text-skiplist
        pos = "after"
        :qn = "qn"
      />
      </div>
      <div v-if = "showTurnIn" class="completion-bar turn-in-bar">
        <button
          type = "button"
          :class = "[allAnswered ? 'primary' : 'secondary', { 'stem-busy': turningIn }]"
          :disabled = "turningIn"
          @click = "submitAssess"
        >
          {{ $t(turningIn ? 'header-turning_in' : 'header-turn_in_quiz') }}
        </button>
        <span role="status" class="completion-summary">{{ turnInNote }}</span>
        <button v-if = "qn > 0" type="button" role="link" class="linkbutton" :disabled="turningIn && !slowReply" @click="$router.push('/skip/' + qn)">
          {{ $t('question-previous') }}
        </button>
      </div>
    </div>
    <details-dialog v-if="showDetails" :qn="qn" @close="closeDetails" />
  </div>
</template>

<script>
import AssessHeader from '@/components/AssessHeader.vue';
import SkipQuestionHeader from '@/components/SkipQuestionHeader.vue';
import InterQuestionTextSkiplist from '@/components/InterQuestionTextSkiplist.vue';
import Question from '@/components/question/Question.vue';
import IntroText from '@/components/IntroText.vue';
import Feedback from '@/components/Feedback.vue';
import ShowworkSingle from '@/components/ShowworkSingle.vue';
import DetailsDialog from '@/components/DetailsDialog.vue';
import Icons from '@/components/widgets/Icons.vue';

import { store, actions } from '@/basicstore';
import { attemptedMixin } from '@/mixins/attemptedMixin';

export default {
  name: 'skip',
  components: {
    SkipQuestionHeader,
    Question,
    InterQuestionTextSkiplist,
    AssessHeader,
    IntroText,
    Feedback,
    ShowworkSingle,
    DetailsDialog,
    Icons
  },
  mixins: [attemptedMixin],
  computed: {
    qn () {
      return parseInt(this.$route.params.qn) - 1;
    },
    intro () {
      return store.assessInfo.intro;
    },
    questionArray () {
      const qnArray = {};
      for (let i = 0; i < store.assessInfo.questions.length; i++) {
        qnArray[i] = i;
      }
      return qnArray;
    },
    singleworkQn () {
      return store.assessInfo.questions.length;
    },
    showSingleShowwork () {
      return ((store.assessInfo.singleshowwork & 8) &&  // single showwork
              (store.assessInfo.singleshowwork & 1));   // during
    },
    turningIn () {
      return store.turningIn;
    },
    slowReply () {
      return store.slowReply;
    },
    showDetails () {
      return store.showDetails && store.detailsQn !== null;
    },
    turnInNote () {
      if (store.autoSaving || store.submittingQns.length > 0 ||
        (Object.keys(store.autosaveQueue).length > 0 && !store.saveFailed)
      ) {
        return this.$t('header-work_saving');
      }
      if (!this.allAnswered && !store.saveFailed) {
        const tot = store.assessInfo.questions.length;
        return this.$t('header-n_answered', { n: this.qsAttempted.filter(done => done === 1).length, tot }) + '. ' + this.$t('summary-not_turned_in');
      }
      if (Object.keys(store.autosaveQueue).length === 0 && !store.somethingDirty && !store.saveFailed) {
        return this.$t('summary-all_saved', { tot: store.assessInfo.questions.length });
      }
      return this.$t(store.saveFailed ? 'header-work_unsaved' : 'summary-not_turned_in');
    },
    allAnswered () {
      return store.assessInfo.questions.every((q, i) => q.withdrawn > 0 || this.qsAttempted[i] === 1);
    },
    showTurnIn () {
      // a quiz is turned in from under its last question, or from any once all are answered.
      // Before that, "Turn in early" is in the three-dot menu
      return store.assessInfo.submitby === 'by_assessment' && !this.showSingleShowwork && this.qn >= 0 &&
        (this.allAnswered || this.qn === store.assessInfo.questions.length - 1);
    }
  },
  watch: {
    showTurnIn: {
      handler (shown) {
        store.turnInBelow = shown;
      },
      immediate: true
    }
  },
  mounted () {
    // the header's back arrow stands in for the breadcrumb and the class tabs while a question is open
    document.body.classList.toggle('assess-working', !!window.exiturl);
  },
  unmounted () {
    store.turnInBelow = false;
    document.body.classList.remove('assess-working');
  },
  methods: {
    closeDetails () {
      store.showDetails = false;
    },
    submitAssess () {
      actions.submitAssessment();
    },
    jumpFocus () {
      this.$refs.scrollpane.setAttribute("tabindex","-1");
      this.$refs.scrollpane.focus();
      this.$refs.scrollpane.removeAttribute("tabindex");
    }
  }
};
</script>

<style>

</style>
