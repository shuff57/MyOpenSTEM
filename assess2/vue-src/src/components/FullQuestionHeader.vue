<template>
  <div class="full-question-header">
    <div style="flex-grow: 1">
      <icons :name="awaitingGrade ? 'timer' : statusIcon"
        :alt="awaitingGrade ? 'qdetails-awaiting_grade' : undefined" class="qstatusicon" />
      <h2
        tabindex="-1"
        :class="{inlineheader: true, greystrike: curQData.withdrawn !==0}"
      >
        {{ $t('question_n', { n: dispqn }) }}
        <em v-if="curQData.extracredit" class="small subdued">
          {{ $t('extracredit') }}
        </em>
      </h2>
    </div>
    <question-header-icons
      :showscore = "true"
      :curQData = "curQData"
      :qn = "qn"
      :showretry = "showretry"
    />
  </div>
</template>

<script>
import QuestionHeaderIcons from '@/components/QuestionHeaderIcons.vue';
import Icons from '@/components/widgets/Icons.vue';
import { attemptedMixin } from '@/mixins/attemptedMixin';
import { store } from '@/basicstore';

export default {
  name: 'SkipQuestionHeader',
  props: ['qn', 'showretry'],
  components: {
    QuestionHeaderIcons,
    Icons
  },
  mixins: [attemptedMixin],
  data: function () {
    return {

    };
  },
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    curQData () {
      return store.assessInfo.questions[this.qn];
    },
    dispqn () {
      return parseInt(this.qn) + 1;
    },
    awaitingGrade () {
      return Object.values(this.curQData.parts || {}).some(part => part.req_manual);
    },
    statusIcon () {
      if (this.dispqn === 0) {
        return 'none';
      } else {
        if (this.curQData.status === 'unattempted') {
          if (this.qsAttempted[this.qn] === 1) {
            return 'attempted';
          } else if (this.qsAttempted[this.qn] > 0) {
            return 'partattempted';
          }
        }
        return this.curQData.status;
      }
    },
    nameHover () {
      if (this.curQData.withdrawn !== 0) {
        return this.$t('header-withdrawn');
      } else {
        return '';
      }
    }
  }
};
</script>

<style>
.full-question-header {
  display: flex;
  flex-flow: row wrap;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid #ccc;
  border-top: 1px solid #ccc;
  padding: 8px 0;
  max-width: 726px;
}
.fulldisp > div > div:first-of-type {
  margin-top: 32px;
}
.fulldisp > div:first-of-type > div:first-of-type {
  margin-top: 16px;
}
.fulldisp > div:first-of-type > div:first-of-type.full-question-header {
  border-top: 0;
}
.fullpaged > div:first-of-type {
  margin-top: 32px;
}
.fullpaged:first-of-type > div:first-of-type {
  margin-top: 15px;
}
.full-question-header > * {
  margin-right: 10px;
}
.bigicon {
  font-size: 130%;
}
.headericons > * {
  margin-left: 8px;
}
</style>
