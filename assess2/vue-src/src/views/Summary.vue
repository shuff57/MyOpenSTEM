<template>
  <div class="home">
    <summary-header class="headerpane" ref="header" />
    <div class="flexpanes" v-show="ready">
      <div class="summary-main" style="flex-grow: 1">
        <div v-if="ainfo.is_diag" class="summary-card">
          <summary-diag-info />
        </div>

        <div class="summary-card summary-score-total">
          <summary-score-total />
          <p v-if="inGrades || teacherHasIt">
            <a v-if="inGrades && gradesUrl" :href="gradesUrl" class="saved-in-grades">
              {{ $t('summary-saved_in_grades') }} <icons name="right" color="currentColor" alt="" />
            </a>
            <template v-else>{{ $t(inGrades ? 'summary-saved_in_grades' : 'summary-teacher_has_it') }}</template>
          </p>
          <p v-if="ainfo.submitby === 'by_question' && !ainfo.is_lti">
            {{ $t(allAnswered ? 'summary-all_answered' : 'summary-nothing_to_turn_in') }}
          </p>
          <div class="summary-onward">
            <a v-if="nextDue" class="abutton primary" :href="nextDue.url">{{ $t('summary-next_due', { name: nextDue.name }) }}</a>
            <a v-else-if="exitUrl" :href="exitUrl" class="abutton primary">{{ $t(ainfo.is_diag ? 'closed-exit' : 'assessment-back_to_course') }}</a>
            <previous-attempts v-if="!manyAttempts && hasAttempts" :links-only="true" />
            <span v-if="nextDue" class="next-due-when">{{ nextDue.due }}</span>
          </div>
        </div>

        <div
          v-if="ainfo.hasOwnProperty('endmsg') && ainfo.endmsg != ''"
          v-html = "ainfo.endmsg"
          class = "summary-endmsg introtext"
        />

        <div
          v-if="ainfo.hasOwnProperty('newexcused') && Object.keys(ainfo.newexcused).length > 0"
        >
          <p>{{ $t('summary-new_excused') }}</p>
          <ul id="excusedlist">
            <li v-for="(name,index) in ainfo.newexcused" :key="index">
              {{ name }}
            </li>
          </ul>
        </div>
        <div v-if = "showScores">
          <template v-if="!showReviewQ">
            <template v-if="allRight && canReview" /><!-- the review above has every question and its score -->
            <details v-else-if="allRight" class="score-fold">
              <summary>{{ $t('summary-each_score') }}</summary>
              <summary-score-list />
            </details>
            <summary-score-list v-else />
            <summary-categories
              v-if="hasCategories"
              :data = "ainfo.questions"
            />
          </template>
          <vue-tabs id="scoretabs" v-else>
            <vue-tab :name="$t('summary-scorelist')">
              <summary-score-list />
              <p>&nbsp;</p>
              <summary-categories
                v-if="hasCategories"
                :data = "ainfo.questions"
              />
            </vue-tab>
            <vue-tab
              :name="$t('summary-reshowquestions')"
            >
              <template v-slot = "{ active }">
                <summary-reshow-questions :active="active"/>
              </template>
            </vue-tab>
          </vue-tabs>

        </div>
      </div>
      <div v-if="manyAttempts && hasAttempts"
        class="summary-sidebar"
      >
        <summary-gb-score />
        <previous-attempts :caption = "$t('prev-all_attempts')" />
      </div>
    </div>
  </div>
</template>

<script>
import { store, actions } from '@/basicstore';
import { creditStatus } from '@/mixins/scoreStatus';
import SummaryHeader from '@/components/summary/SummaryHeader.vue';
import SummaryGbScore from '@/components/summary/SummaryGbScore.vue';
import SummaryScoreTotal from '@/components/summary/SummaryScoreTotal.vue';
import SummaryScoreList from '@/components/summary/SummaryScoreList.vue';
import SummaryDiagInfo from '@/components/summary/SummaryDiagInfo.vue';
import SummaryReshowQuestions from '@/components/summary/SummaryReshowQuestions.vue';
import SummaryCategories from '@/components/summary/SummaryCategories.vue';
import PreviousAttempts from '@/components/PreviousAttempts.vue';
import VueTabs from '@/components/widgets/VueTabs.vue';
import Icons from '@/components/widgets/Icons.vue';
import VueTab from '@/components/widgets/VueTab.vue';

export default {
  name: 'Summary',
  components: {
    SummaryHeader,
    Icons,
    SummaryScoreTotal,
    SummaryGbScore,
    SummaryScoreList,
    SummaryCategories,
    SummaryReshowQuestions,
    SummaryDiagInfo,
    PreviousAttempts,
    VueTabs,
    VueTab
  },
  data: function () {
    return {
      activeTab: 0,
      ready: false,
      focusPending: false
    };
  },
  beforeRouteEnter (to, from, next) {
    // when arriving from another view (e.g. after submitting), the previously
    // focused element has been unmounted, so move focus to the heading.
    // On initial page load (no matched "from" route), leave focus alone.
    next(vm => {
      if (from.matched.length > 0) {
        vm.focusPending = true;
        vm.focusHeadingIfReady();
      }
    });
  },
  watch: {
    ready () {
      this.focusHeadingIfReady();
    }
  },
  computed: {
    allAnswered () {
      const questions = store.assessInfo.questions || [];
      return questions.length > 0 && questions.every(q => q.try > 0 || q.status === 'attempted');
    },
    inGrades () {
      return !this.ainfo.is_lti && !this.ainfo.is_diag && !this.ainfo.in_practice &&
        this.ainfo.showscores !== 'none' && Number(this.ainfo.cntingb) !== 0;
    },
    gradesUrl () {
      return window.stemGradesUrl || '';
    },
    teacherHasIt () {
      return this.ainfo.submitby === 'by_assessment' && !this.ainfo.can_view_all && !this.ainfo.is_diag;
    },
    allRight () {
      // four rows of full marks say nothing the score above did not
      return this.ainfo.submitby === 'by_assessment' &&
        this.ainfo.questions.every(q => creditStatus(q, q.rawscore) === 'correct' &&
          !(q.parts && Object.values(q.parts).some(part => part.req_manual)));
    },
    exitUrl () {
      return this.ainfo.submitby === 'by_assessment' && !this.ainfo.is_lti ? (window.exiturl || '') : '';
    },
    nextDue () {
      return store.assessInfo.submitby === 'by_assessment' ? (window.stemNextDue || null) : null;
    },
    ainfo () {
      return store.assessInfo;
    },
    hasScore () {
      return store.assessInfo.hasOwnProperty('score');
    },
    showTotal () {
      return (this.ainfo.showscores !== 'none');
    },
    showScores () {
      return (this.ainfo.showscores === 'during' || this.ainfo.showscores === 'at_end');
    },
    hasAttempts () {
      return this.ainfo.hasOwnProperty('prev_attempts') && this.ainfo.prev_attempts.length > 0;
    },
    // with one try there is one score, already shown; a table of attempts repeats it
    manyAttempts () {
      // an override is shown with the recorded score, so keep that panel for it
      return this.ainfo.submitby !== 'by_assessment' || this.ainfo.allowed_attempts > 1 ||
        (this.ainfo.scored_attempt && this.ainfo.scored_attempt.kept === 'override') ||
        (this.hasAttempts && this.ainfo.prev_attempts.length > 1);
    },
    canReview () {
      // the "Review your work" link above already leads to every question
      const viewingb = this.ainfo.viewingb;
      return !this.manyAttempts && this.hasAttempts && !this.ainfo.can_view_all &&
        (viewingb === 'immediately' || viewingb === 'after_take');
    },
    showReviewQ () {
      if (this.canReview) {
        return false;
      }
      if (this.ainfo.questions) {
        for (const i in this.ainfo.questions) {
          if (this.ainfo.questions[i].html === null) {
            return false;
          }
        }
      } else {
        return false;
      }
      return true;
      //return (this.ainfo.questions && this.ainfo.questions[0].html !== null);
    },
    hasCategories () {
      let hascat = false;
      if (!this.showScores) {
        return false;
      }
      for (const i in this.ainfo.questions) {
        if (this.ainfo.questions[i].hasOwnProperty('category') &&
          this.ainfo.questions[i].category !== '' &&
          this.ainfo.questions[i].category !== null
        ) {
          hascat = true;
          break;
        }
      }
      return hascat;
    },
    hasQInfo () {
      for (const i in this.ainfo.questions) {
        if (!this.ainfo.questions[i].hasOwnProperty('parts')) {
          return false;
        }
      }
      return true;
    }
  },
  methods: {
    loadScoresIfNeeded () {
      if (!this.hasQInfo) {
        actions.getScores(() => this.ready = true);
      } else {
        this.ready = true;
      }
    },
    focusHeadingIfReady () {
      if (!this.focusPending || !this.ready) {
        return;
      }
      this.focusPending = false;
      this.$nextTick(() => {
        const heading = this.$refs.header && this.$refs.header.$refs.heading;
        if (heading) {
          heading.focus();
        }
      });
    }
  },
  created () {
    this.loadScoresIfNeeded();
  },
  updated () {
    this.loadScoresIfNeeded();
  }
};
</script>

<style>
#excusedlist {
  margin-bottom: 2em;
}
</style>
