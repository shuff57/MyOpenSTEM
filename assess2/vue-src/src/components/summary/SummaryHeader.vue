<template>
  <div class="assess-header summary-header headerpane">
    <h1 ref="heading" tabindex="-1" style="flex-grow: 1">
      <template v-if="ainfo.submitby === 'by_question'">{{ $t('summary-progress_title', { name: ainfo.name }) }}</template>
      <template v-else>
        <icons name="correct" size="medium" alt="" class="turned-in-mark" />
        {{ $t('summary-turned_in') }}
        <span class="turned-in-name">{{ ainfo.name }}</span>
      </template>
    </h1>
    <div v-if="retakeLabel !== '' || hasExit" class="summary-header-actions">
      <button
        v-if="retakeLabel != ''"
        @click = "retake"
      >
        {{ retakeLabel }}
      </button>
      <button
        v-if="hasExit"
        class="primary"
        @click = "exit"
      >
        {{ $t('assessment-back_to_course') }}
      </button>
    </div>
  </div>
</template>

<script>
import { store } from '@/basicstore';
import Icons from '@/components/widgets/Icons.vue';

export default {
  name: 'SummaryHeader',
  components: { Icons },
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
    hasExit () {
      // after turning in, the way back stands below the score
      return (window.exiturl && window.exiturl !== '' && !this.ainfo.is_lti && this.ainfo.submitby === 'by_question');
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
