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
    </div>
    <div v-if = "showTurnIn" class="completion-bar turn-in-bar">
      <span role="status" class="completion-summary">{{ turnInNote }}</span>
      <button
        type = "button"
        class = "primary"
        @click = "submitAssess"
      >
        {{ $t('header-assess_submit') }}
      </button>
    </div>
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
import Icons from '@/components/widgets/Icons.vue';

import { store, actions } from '@/basicstore';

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
    Icons
  },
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
    turnInNote () {
      if (store.autoSaving || store.submittingQns.length > 0 ||
        (Object.keys(store.autosaveQueue).length > 0 && !store.saveFailed)
      ) {
        return this.$t('header-work_saving');
      }
      if (Object.keys(store.autosaveQueue).length === 0 && !store.somethingDirty && !store.saveFailed) {
        return this.$t('summary-saved_not_turned_in');
      }
      return this.$t(store.saveFailed ? 'header-work_unsaved' : 'summary-not_turned_in');
    },
    showTurnIn () {
      // a quiz can be turned in from under its last question, unless the result
      // box there is already showing the button
      if (store.assessInfo.submitby !== 'by_assessment' ||
        this.qn !== store.assessInfo.questions.length - 1 ||
        this.showSingleShowwork
      ) {
        return false;
      }
      const q = store.assessInfo.questions[this.qn];
      return !(store.assessInfo.show_results &&
        (q.hasOwnProperty('score') || q.status === 'attempted') &&
        (q.try > 0 || q.hasOwnProperty('tries_remaining_range')) &&
        q.withdrawn === 0);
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
  unmounted () {
    store.turnInBelow = false;
  },
  methods: {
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
