<template>
  <div class="home">
    <a href="#" class="sr-only" id="skipnav" @click.prevent="jumpFocus">
      {{ $t('jumptocontent') }}
    </a>
    <assess-header></assess-header>
    <p v-if="isPreviewAll" class="headerpane noticetext">
      {{ $t("header-preview_all") }}
      <button
        type="button"
        class = "secondary"
        @click="showAllAns"
      >
        {{ $t("gradebook-show_all_ans") }}
      </button>
      <button
        type="button"
        class = "secondary"
        @click="showTexts = !showTexts"
      >
        {{ textToggleLabel }}
      </button>
      <a :href="settingsLink">{{ $t("links-settings") }}</a>&nbsp;
      <a :href="questionsLink">{{ $t("links-questions") }}</a>
    </p>
    <div
      class="scrollpane fulldisp"
      role="region"
      ref="scrollpane"
      :aria-label="$t('regions-questions')"
    >
      <intro-text
        v-if = "hasIntro"
        :active = "showTexts"
        :html = "intro"
      />
      <feedback 
        :active = "showTexts"
        qn = "general"
      />

      <nav
        v-if="questionCount > 1 && $root.usePaperTheme"
        class="question-jumper"
        :aria-label="$t('regions-qnav')"
      >
        <span class="question-jumper-label">
          {{ $t('header-answered', { n: qAttempted, tot: questionCount }) }}
        </span>
        <ol class="question-jumper-list">
          <li v-for="n in questionCount" :key="'jump'+n">
            <button
              type="button"
              @click="jumpToQuestion(n)"
              :class="jumpClasses(n - 1)"
              :aria-label="$t('question_n', { n: n })"
              :title="$t('question_n', { n: n })"
            >
              {{ n }}
            </button>
          </li>
        </ol>
      </nav>

      <div
        v-for="curqn in questionArray" :key="curqn"
        class="question-card"
        :id="'question-' + (curqn + 1)"
      >
        <inter-question-text-list
          v-show="showTexts"
          pos="beforeexact"
          :qn="curqn"
          :key="'iqt'+curqn"
          :textlist = "textList"
          :lastq = "lastQ"
          :active = "showTexts"
        />
        <full-question-header :qn = "curqn" />
        <feedback
          :active = "showTexts"
          :qn = "curqn"
        />
        <question
          :qn="curqn"
          active="true"
          :key="'q'+curqn"
          :getwork="1"
        />
      </div>
      <inter-question-text-list
        v-show="showTexts"
        pos="after"
        :qn="lastQ"
        :textlist = "textList"
        :lastq = "lastQ"
        :active = "showTexts"
      />
    </div>
    <showwork-single 
      showheader="true"
      v-if="showSingleShowwork" 
    />
    <div v-if = "showSubmit" class="completion-bar">
      <span class="completion-summary">
        {{ $t('header-answered', { n: qAttempted, tot: questionCount }) }}
      </span>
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
import FullQuestionHeader from '@/components/FullQuestionHeader.vue';
import Question from '@/components/question/Question.vue';
import InterQuestionTextList from '@/components/InterQuestionTextList.vue';
import IntroText from '@/components/IntroText.vue';
import Feedback from '@/components/Feedback.vue';
import ShowworkSingle from '@/components/ShowworkSingle.vue';
import { attemptedMixin } from '@/mixins/attemptedMixin';
import { store, actions } from '@/basicstore';

export default {
  name: 'Full',
  data: function () {
    return {
      showTexts: true
    };
  },
  components: {
    Question,
    AssessHeader,
    FullQuestionHeader,
    InterQuestionTextList,
    IntroText,
    Feedback,
    ShowworkSingle
  },
  mixins: [attemptedMixin],
  computed: {
    intro () {
      return store.assessInfo.intro;
    },
    hasIntro () {
      return (store.assessInfo.intro !== '' || store.assessInfo.resources.length > 0);
    },
    isPreviewAll () {
      return !!store.assessInfo.preview_all;
    },
    questionArray () {
      const qnArray = {};
      for (let i = 0; i < store.assessInfo.questions.length; i++) {
        qnArray[i] = i;
      }
      return qnArray;
    },
    lastQ () {
      return store.assessInfo.questions.length - 1;
    },
    questionCount () {
      return store.assessInfo.questions.length;
    },
    qAttempted () {
      let count = 0;
      for (let i = 0; i < this.qsAttempted.length; i++) {
        if (this.qsAttempted[i] === 1) {
          count++;
        }
      }
      return count;
    },
    showSubmit () {
      return (store.assessInfo.submitby === 'by_assessment');
    },
    textToggleLabel () {
      return this.showTexts ? this.$t('print-hide_text') : this.$t('print-show_text');
    },
    textList () {
      if (!store.assessInfo.hasOwnProperty('interquestion_text')) {
        return [];
      } else {
        return store.assessInfo.interquestion_text;
      }
    },
    settingsLink () {
      return '../course/addassessment2.php?id=' + store.aid + '&cid=' + store.cid;
    },
    questionsLink () {
      return '../course/addquestions2.php?aid=' + store.aid + '&cid=' + store.cid;
    },
    showSingleShowwork () {
      return ((store.assessInfo.singleshowwork & 8) &&  // single showwork
              (store.assessInfo.singleshowwork & 1));   // during
    }
  },
  methods: {
    submitAssess () {
      actions.submitAssessment();
    },
    showAllAns () {
      window.$("span[id^='ans']").removeClass('hidden').toggle();
      window.$('.keybtn').attr('aria-expanded', function (i, v) { return !JSON.parse(v); });
    },
    jumpClasses (qn) {
      const q = store.assessInfo.questions[qn];
      const classes = [];
      if (q.withdrawn !== 0) {
        classes.push('withdrawn');
      }
      if (q.status === 'unattempted') {
        if (this.qsAttempted[qn] === 1) {
          classes.push('answered');
        } else if (this.qsAttempted[qn] > 0) {
          classes.push('partanswered');
        }
      } else {
        classes.push('answered');
      }
      return classes;
    },
    jumpToQuestion (number) {
      const card = document.getElementById('question-' + number);
      const heading = card?.querySelector('.full-question-header h2');
      if (heading) {
        heading.focus({ preventScroll: true });
        card.scrollIntoView({ block: 'start' });
      }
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
