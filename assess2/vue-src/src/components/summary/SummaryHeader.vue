<template>
  <div class="assess-header summary-header headerpane">
    <h1 ref="heading" tabindex="-1" style="flex-grow: 1">
      {{ $t(ainfo.submitby === 'by_question' ? 'summary-progress_title' : 'summary-results_title', { name: ainfo.name }) }}
    </h1>
    <div class="summary-header-actions">
      <button
        v-if="retakeLabel != ''"
        @click = "retake"
      >
        {{ retakeLabel }}
      </button>
      <button
        v-if="hasExit"
        :class="nextDue ? 'linkbutton' : 'primary'"
        @click = "exit"
      >
        {{ $t(ainfo.is_diag ? 'closed-exit' : 'assessment-back_to_course') }}
      </button>
    </div>
  </div>
</template>

<script>
import { store } from '@/basicstore';

export default {
  name: 'SummaryHeader',
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    retakeLabel () {
      if (this.ainfo.submitby === 'by_assessment' &&
        this.ainfo.prev_attempts.length < this.ainfo.allowed_attempts
      ) {
        return this.$t('launch-retake_assess');
      } else if (this.ainfo.submitby === 'by_question' &&
        store.inAssess &&
        this.ainfo.has_active_attempt
      ) {
        return this.$t('launch-continue_assess');
      } else {
        return '';
      }
    },
    nextDue () {
      return this.ainfo.submitby === 'by_assessment' && Boolean(window.stemNextDue);
    },
    hasExit () {
      return (window.exiturl && window.exiturl !== '' && !this.ainfo.is_lti);
    }
  },
  methods: {
    exit () {
      window.location = window.exiturl;
    },
    retake () {
      store.assessInfo = null;
      this.$router.push('/');
    }
  }
};
</script>
