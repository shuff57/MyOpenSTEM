<template>
  <div>
    <p v-if="showTotal">
      <strong v-if="notGradedYet" class="larger">
        {{ $t("summary-score") }}: {{ $t("summary-not_graded") }}
      </strong>
      <template v-else>
        <strong class="larger">
          {{ $t(waiting ? "qdetails-score_so_far" : "summary-score") }}:
          {{ scoreTotalPercent }}%
        </strong>
        <br/>
        {{ $t("summary-scorepts",
          {pts: scoreTotal, poss: ainfo.points_possible}) }}
        <span v-if="rightCount !== null">
          <br/>
          {{ $t('summary-right_count', { n: rightCount, tot: ainfo.questions.length }) }}
        </span>
      </template>
      <span v-if="waiting">
        <br/>
        {{ $t("summary-still_waiting") }}
      </span>
      <span v-if="ainfo.submitby === 'by_assessment' && !ainfo.can_view_all && !ainfo.is_diag">
        <br/>
        {{ $t("summary-teacher_has_it") }}
      </span>
      <span v-if="retakePenalty > 0">
        <br/>
        {{ $t("summary-retake_penalty", {n: retakePenalty}) }}
      </span>
      <span v-if="latePenalty > 0">
        <br/>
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
      return this.ainfo.showscores !== 'none' && this.scoreTotal != null && this.ainfo.points_possible > 0;
    },
    scoreTotal () {
      if (this.ainfo.hasOwnProperty('score')) {
        return this.ainfo.score;
      } else {
        let score = 0;
        for (const i in this.ainfo.questions) {
          const value = this.ainfo.questions[i].score;
          if (value == null || !Number.isFinite(Number(value))) return null;
          score += Number(value);
        }
        return score;
      }
    },
    // answers only the teacher can score are not zeroes
    waiting () {
      if (this.ainfo.scored_attempt?.kept === 'override') {
        return false;
      }
      const questions = Object.values(this.ainfo.questions || {});
      if (questions.length && questions.every(q => q.parts)) {
        return questions.some(q => q.parts.some(part => part.req_manual));
      }
      return this.ainfo.scored_attempt?.waiting === true;
    },
    notGradedYet () {
      return this.waiting && !(this.scoreTotal > 0);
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
    rightCount () {
      // only when every question was scored by the computer and its score is shown
      const questions = this.ainfo.questions;
      if (this.ainfo.submitby !== 'by_assessment' || !questions || questions.length === 0 ||
        !questions.every(q => q.hasOwnProperty('rawscore') && q.points_possible > 0 &&
          !(q.withdrawn > 0) && !(q.parts && Object.values(q.parts).some(part => part.req_manual)))
      ) {
        return null;
      }
      return questions.filter(q => q.rawscore * 1 >= 0.999).length;
    },
    scoreTotalPercent () {
      return Math.round(1000 * this.scoreTotal / this.ainfo.points_possible) / 10;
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
</style>
