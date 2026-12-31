<template>
  <div>
    <p v-if="showTotal">
      <strong class="larger">
        {{ praiseName === '' ? $t("summary-score") + ': ' : '' }}{{ $score(scoreTotal, ainfo.points_possible) }}
      </strong>
      <span v-if="praiseName !== '' || rightCount !== null" class="score-line">
        {{ praiseName === '' ? '' : $t('summary-nice_work', { name: praiseName }) }}
        {{ rightCount === null ? '' : $t(praiseName !== '' && rightCount === ainfo.questions.length ? 'summary-all_right' : 'summary-right_count', { n: rightCount, tot: ainfo.questions.length }) }}
      </span>
      <span v-if="retakePenalty > 0" class="score-line">
        {{ $t("summary-retake_penalty", {n: retakePenalty}) }}
      </span>
      <span v-if="latePenalty > 0" class="score-line">
        {{ $t("summary-late_penalty", {n: latePenalty}) }}
      </span>
    </p>
    <p v-else>
      {{ $t("summary-no_total") }}
      {{ $t("summary-viewwork_" + viewWorkType) }}
    </p>
  </div>
</template>

<script>
import { store } from '@/basicstore';

export default {
  name: 'SummaryScoreTotal',
  components: {

  },
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    showTotal () {
      return (this.ainfo.showscores !== 'none');
    },
    scoreTotal () {
      if (this.ainfo.hasOwnProperty('score')) {
        return this.ainfo.score;
      } else {
        let score = 0;
        for (const i in this.ainfo.questions) {
          score += this.ainfo.questions[i].score;
        }
        return score;
      }
    },
    retakePenalty () {
      if (this.ainfo.submitby === 'by_question') {
        return 0;
      }
      const curAttempt = this.ainfo.prev_attempts.length;
      if (curAttempt > this.ainfo.retake_penalty.n) {
        return this.ainfo.retake_penalty.penalty * (curAttempt - this.ainfo.retake_penalty.n);
      }
      return 0;
    },
    latePenalty () {
      if (this.ainfo.submitby === 'by_question') {
        return 0;
      }
      let hasLate = 0;
      for (const i in this.ainfo.questions) {
        const parts = this.ainfo.questions[i].parts;
        for (let pn = 0; pn < parts.length; pn++) {
          if (parts[pn].hasOwnProperty('penalties') && parts[pn].penalties.hasOwnProperty('late')) {
            hasLate += parts[pn].penalties.late;
          } else if (hasLate > 0) {
            // if one is not late, we won't report late here
            return 0;
          }
        }
      }
      return hasLate;
    },
    praiseName () {
      // a perfect score reads like one
      if (this.ainfo.submitby !== 'by_assessment' || this.ainfo.can_view_all ||
        !(this.ainfo.points_possible > 0) || this.scoreTotal * 1 < this.ainfo.points_possible * 1
      ) {
        return '';
      }
      return (this.ainfo.userfullname || '').trim().split(' ')[0];
    },
    rightCount () {
      // only when every question was scored by the computer and its score is shown
      const questions = this.ainfo.questions;
      if (this.ainfo.submitby !== 'by_assessment' || !questions || questions.length === 0 ||
        !questions.every(q => q.hasOwnProperty('rawscore') && q.points_possible > 0 &&
          !(q.withdrawn > 0) && !(q.parts && Object.values(q.parts).some(part => part.req_manual)))
      ) {
        return null;
      }
      return questions.filter(q => q.rawscore * 1 >= (q.exact_completion === true ? 1 : 0.999)).length;
    },
    viewWorkType () {
      if (this.ainfo.viewingb === 'never') {
        return 'never';
      } else if (this.ainfo.viewingb === 'after_due') {
        if (this.ainfo.scoresingb === 'never' || this.ainfo.scoresingb === 'manual') {
          return 'work_after';
        } else {
          return 'after_due';
        }
      } else if (this.ainfo.viewingb === 'after_lp') {
        if (this.ainfo.scoresingb === 'never' || this.ainfo.scoresingb === 'manual') {
          return 'work_after_lp';
        } else {
          return 'after_lp';
        }
      } else { // after_take or immediately
        if (this.ainfo.scoresingb === 'never' || this.ainfo.scoresingb === 'manual') {
          return 'work';
        } else if (this.ainfo.scoresingb === 'after_due') {
          return 'work_scores_after';
        } else {
          return 'immediately';
        }
      }
    }
  }
};
</script>

<style>
.larger {
  font-size: 130%;
}
.score-line {
  display: block;
}
</style>
