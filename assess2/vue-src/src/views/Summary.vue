<template>
  <div class="home">
    <summary-header class="headerpane" ref="header" />
    <p v-if="!ready" role="status">{{ $t('loading') }}</p>
    <div class="flexpanes" v-else>
      <div class="summary-main" style="flex-grow: 1">
        <div v-if="ainfo.is_diag" class="summary-card">
          <summary-diag-info />
        </div>

        <div class="summary-card summary-score-total">
          <summary-score-total />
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
          <vue-tabs id="scoretabs">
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
              v-if="showReviewQ"
            >
              <template v-slot = "{ active }">
                <summary-reshow-questions :active="active"/>
              </template>
            </vue-tab>
          </vue-tabs>

        </div>
      </div>
      <div v-if="ainfo.hasOwnProperty('prev_attempts') && ainfo.prev_attempts.length > 0"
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
import SummaryHeader from '@/components/summary/SummaryHeader.vue';
import SummaryGbScore from '@/components/summary/SummaryGbScore.vue';
import SummaryScoreTotal from '@/components/summary/SummaryScoreTotal.vue';
import SummaryScoreList from '@/components/summary/SummaryScoreList.vue';
import SummaryDiagInfo from '@/components/summary/SummaryDiagInfo.vue';
import SummaryReshowQuestions from '@/components/summary/SummaryReshowQuestions.vue';
import SummaryCategories from '@/components/summary/SummaryCategories.vue';
import PreviousAttempts from '@/components/PreviousAttempts.vue';
import VueTabs from '@/components/widgets/VueTabs.vue';
import VueTab from '@/components/widgets/VueTab.vue';

export default {
  name: 'Summary',
  components: {
    SummaryHeader,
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
    ainfo () {
      return store.assessInfo;
    },
    showScores () {
      return (this.ainfo.showscores === 'during' || this.ainfo.showscores === 'at_end');
    },
    showReviewQ () {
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
      // A direct visit starts with assessment settings and previous attempts.
      // Neither supplies the current attempt's score or question details.
      const { questions, submitby } = this.ainfo;
      if (!Array.isArray(questions) || !questions.length) return false;
      for (const question of questions) {
        if (!Array.isArray(question?.parts)) return false;
      }
      // A withheld total (null) is a completed response. Only the progress
      // view can use a complete set of local scores in place of a total.
      return this.ainfo.hasOwnProperty('score') || (submitby === 'by_question' &&
        (this.ainfo.showscores === 'none' || questions.every(q => q.score != null)));
    }
  },
  methods: {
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
    // One request per visit. Loading and focus changes can both cause Vue
    // updates while getScores is waiting for the previous request to finish.
    if (this.hasQInfo) this.ready = true;
    else actions.getScores(() => { this.ready = true; });
  }
};
</script>

<style>
#excusedlist {
  margin-bottom: 2em;
}
</style>
