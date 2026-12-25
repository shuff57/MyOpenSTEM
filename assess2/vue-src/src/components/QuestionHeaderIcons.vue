<template>
  <div class="headericons">
    <tooltip-span
      v-if="scoreDisplay !== '' && !brief"
      :tip="scoreTip"
      tabindex="0"
    >
      {{ scoreDisplay }}
    </tooltip-span>
    <tooltip-span
      v-if="qn >= 0 && curQData.canretry && showretry !== false && !inPractice && !onlyOneTry && !saidBelow"
      :tip="retryInfo.msg"
      tabindex="0"
    >
      <icons v-if="!brief" name="retry"/>
      {{ retryInfo.cnt }}
    </tooltip-span>
    <tooltip-span
      v-if="qn >= 0 && curQData.canregen && showretry !== false"
      :tip="$t('qinfo-regens_remaining', {n: curQData.regens_remaining})"
      tabindex="0"
    >
      <icons name="retake"/>
      {{ curQData.regens_remaining }}
    </tooltip-span>
    <dropdown
      :id="'qd-dd-'+qn"
      :class="{ 'question-details': true, 'plain-link': brief }"
      v-if="showDetails"
      :label="$t('header-tries_points')"
    >
      <template v-slot:button>
        <icons v-if="!brief" name="info" size="medium"/>
        {{ $t('header-tries_points') }}
      </template>
      <question-details-pane :qn="qn" />
    </dropdown>
  </div>
</template>

<script>
import QuestionDetailsPane from '@/components/QuestionDetailsPane.vue';
import Dropdown from '@/components/widgets/Dropdown.vue';
import TooltipSpan from '@/components/widgets/TooltipSpan.vue';
import Icons from '@/components/widgets/Icons.vue';
import { store } from '@/basicstore';

export default {
  name: 'QuestionHeaderIcons',
  // brief: tries and a link to the details, which hold the points
  props: ['showscore', 'curQData', 'qn', 'showretry', 'brief'],
  components: {
    Dropdown,
    Icons,
    QuestionDetailsPane,
    TooltipSpan
  },
  computed: {
    onlyOneTry () {
      // on a quiz with one try at each question, "1 try left" sounds like the last chance after a mistake
      return store.assessInfo.submitby === 'by_assessment' && this.curQData.tries_max === 1;
    },
    saidBelow () {
      // the line about a wrong answer says how many tries are left
      return this.brief && store.triesSaid === this.qn;
    },
    inPractice () {
      return store.assessInfo.in_practice;
    },
    dispqn () {
      return parseInt(this.qn) + 1;
    },
    scoreDisplay () {
      if (this.dispqn === 0) {
        return '';
      } else if (this.showscore && this.curQData.hasOwnProperty('gbscore') && this.curQData.tries_max > 1) {
        return this.$points(this.curQData.gbscore, this.$t('header-pts', {n: this.curQData.points_possible}));
      } else {
        return this.$t('header-pts', {n: this.curQData.points_possible});
      }
    },
    scoreTip () {
      if (this.showscore && this.curQData.hasOwnProperty('gbscore') && this.curQData.tries_max > 1) {
        return this.$t('qdetails-gbscore');
      } else {
        return this.$t('header-possible', {n: this.curQData.points_possible});
      }
    },
    retryInfo () {
      if (this.qn < 0) {
        return {};
      }
      let trymsg;
      let trycnt;
      if (this.curQData.hasOwnProperty('tries_remaining_range')) {
        const range = this.curQData.tries_remaining_range;
        trymsg = this.$t('qinfo-tries_remaining_range', {
          min: range[0],
          max: range[1]
        });
        trycnt = this.$t('header-tries_left_range', { min: range[0], max: range[1] });
      } else {
        trymsg = this.$t('qinfo-tries_remaining', {n: this.curQData.tries_remaining});
        trycnt = this.$t('header-tries_left', { n: this.curQData.tries_remaining });
      }
      return {
        msg: trymsg,
        cnt: trycnt
      };
    },
    showDetails () {
      if (this.qn < 0) {
        return false;
      }
      const hasCategory = this.curQData.hasOwnProperty('category') &&
        this.curQData.category !== '';
      return (this.brief || this.curQData.has_details ||
        hasCategory ||
        this.curQData.hasOwnProperty('gbscore')
      );
    }
  }
};
</script>
