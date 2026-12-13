<template>
  <div class="home">
    <a href="#" class="sr-only" id="skipnav" @click.prevent="jumpFocus">
      {{ $t('jumptocontent') }}
    </a>
    <assess-header />
    <full-paged-nav :page="page" />
    <div
      class="scrollpane"
      role="region"
      ref="scrollpane"
      :aria-label="$t('regions-questions')"
    >
      <intro-text
        :active = "page === -1 && hasIntro"
        :html = "intro"
      />
      <feedback 
        :active = "page === -1"
        qn = "general"
      />
      <div
        v-for = "(pageData,pagenum) in allPages"
        :key = "pagenum"
        :class="{inactive: pagenum !== page}"
        :aria-hidden = "pagenum !== page"
      >
        <div v-if = "pageData[0].hasOwnProperty('showworksingle')">
          <showwork-single showheader="true" />
        </div>
        <div v-else-if = "pageData[0].questions.length === 0" class="noqtext">
          <inter-question-text-list
            pos="all"
            :textlist = "pageData"
            :lastq = "lastQ[pagenum]"
            :active = "pagenum === page"
            :key="'iqtp'+pagenum"
          />
        </div>
        <div v-else>
          <div
            v-for="curqn in pageData[0].questions" :key="curqn"
            class="fullpaged question-card"
            :id="'question-' + (curqn + 1)"
          >
            <inter-question-text-list
              pos="beforeexact"
              :qn="curqn"
              :key="'iqt'+curqn"
              :textlist = "pageData"
              :lastq = "lastQ[pagenum]"
              :active = "pagenum === page"
            />
            <div>
              <full-question-header :qn = "curqn" />
              <feedback 
                :active = "pagenum === page"
                :qn = "curqn"
              />
              <question
                :qn="curqn"
                :active = "pagenum === page"
                :key="'q'+curqn"
                :getwork="1"
              />
            </div>
          </div>

          <inter-question-text-list
            id="aftertext"
            pos="after"
            :qn="pageData[0].questions[pageData[0].questions.length - 1]"
            :key="'iqte'+pagenum"
            :textlist = "pageData"
            :lastq = "lastQ[pagenum]"
            :active = "pagenum === page"
          />
        </div>
      </div>
      <div v-if = "page < allPages.length - 1" class="completion-bar">
        <span class="completion-summary">
          {{ $t('header-answered', { n: qAttempted, tot: questionCount }) }}
        </span>
        <router-link
          class="page-next-link"
          :to="'/full/page/'+ (page+2)"
        >
          {{ $t('pages-next') }}
          <icons name="right" alt="" />
        </router-link>
      </div>
      <div v-else-if = "showSubmit" class="completion-bar">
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
  </div>
</template>

<script>
import AssessHeader from '@/components/AssessHeader.vue';
import FullPagedNav from '@/components/FullPagedNav.vue';
import FullQuestionHeader from '@/components/FullQuestionHeader.vue';
import Question from '@/components/question/Question.vue';
import InterQuestionTextList from '@/components/InterQuestionTextList.vue';
import IntroText from '@/components/IntroText.vue';
import Feedback from '@/components/Feedback.vue';
import ShowworkSingle from '@/components/ShowworkSingle.vue';
import Icons from '@/components/widgets/Icons.vue';
import { attemptedMixin } from '@/mixins/attemptedMixin';
import { store, actions } from '@/basicstore';

export default {
  name: 'FullPaged',
  components: {
    Question,
    AssessHeader,
    FullPagedNav,
    FullQuestionHeader,
    InterQuestionTextList,
    IntroText,
    Feedback,
    ShowworkSingle,
    Icons
  },
  mixins: [attemptedMixin],
  computed: {
    page () {
      return parseInt(this.$route.params.page) - 1;
    },
    allPages () {
      if (this.showSingleShowwork) {
        return [...store.assessInfo.interquestion_pages, [{questions:[], showworksingle: 1}]];
      } else {
        return store.assessInfo.interquestion_pages;
      }
    },
    intro () {
      return store.assessInfo.intro;
    },
    hasIntro () {
      return (store.assessInfo.intro !== '' || store.assessInfo.resources.length > 0);
    },
    showSubmit () {
      return (store.assessInfo.submitby === 'by_assessment');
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
    lastQ () {
      const out = [];
      let qlist;
      for (const i in this.allPages) {
        qlist = this.allPages[i][0].questions;
        out[i] = qlist[qlist.length - 1];
      }
      return out;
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
