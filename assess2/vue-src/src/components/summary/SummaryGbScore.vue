<template>
  <div v-if="showGBScore" class="pane-header">
    <strong v-if="!waiting">{{ $t('summary-recordedscore') }}: {{ gbScore }}%</strong>
    <strong v-else-if="ainfo.scored_attempt.score > 0">{{ $t('qdetails-score_so_far') }}: {{ gbScore }}%</strong>
    <strong v-else>{{ $t('summary-recordedscore') }}: {{ $t('summary-not_graded') }}</strong>
    <br/>
    <span class="small subdued">
      {{ scoreUsed }}
    </span>
  </div>
</template>

<script>
import { store } from '@/basicstore';

export default {
  name: 'SummaryGbScore',
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    scoreUsed () {
      if (this.ainfo.scored_attempt.kept === 'override') {
        return this.$t('summary-use_override');
      } else if (this.ainfo.keepscore === 'best' &&
          this.ainfo.submitby === 'by_assessment'
      ) {
        return this.$t('setlist-keep_highest');
      } else if (this.ainfo.keepscore === 'best' &&
          this.ainfo.submitby === 'by_question'
      ) {
        return this.$t('setlist-keep_highest_q');
      } else if (this.ainfo.keepscore === 'average') {
        return this.$t('setlist-keep_average');
      } else if (this.ainfo.keepscore === 'last') {
        return this.$t('setlist-keep_last');
      } else {
        return '';
      }
    },
    showGBScore () {
      return (this.ainfo.scored_attempt?.score != null && this.ainfo.points_possible > 0 &&
        this.ainfo.showscores !== 'none'
      );
    },
    waiting () {
      return this.ainfo.scored_attempt.waiting === true;
    },
    gbScore () {
      return Math.round(1000 * this.ainfo.scored_attempt.score / this.ainfo.points_possible) / 10;
    }
  }
};
</script>
