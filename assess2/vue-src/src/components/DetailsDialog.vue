<template>
  <div class="fullwrap" ref="wrap">
    <div class="dialog-overlay" tabindex="-1" @click="close">
      <div
        class="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="details_hdr"
        tabindex="-1"
        @click.stop
      >
        <h2 class="dialog-title" id="details_hdr">
          {{ $t('question_n', { n: qn + 1 }) }}: {{ $t('header-tries_points') }}
        </h2>
        <question-details-pane :qn="qn" :showheader="false" />
        <div class="flexrow flexright">
          <button type="button" class="secondary" @click="close">
            {{ $t('close') }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
// The tries and points of the question on screen, from the three-dot menu.
import A11yDialog from './a11y-dialog';
import QuestionDetailsPane from '@/components/QuestionDetailsPane.vue';

export default {
  name: 'DetailsDialog',
  props: ['qn'],
  components: { QuestionDetailsPane },
  data: function () {
    return {
      dialog: null
    };
  },
  methods: {
    close () {
      this.$emit('close');
    }
  },
  mounted () {
    this.opener = document.activeElement;
    window.$(document).on('keyup.dialog', (event) => {
      if (event.key === 'Escape') {
        this.close();
      }
    });
    this.dialog = new A11yDialog(this.$refs.wrap);
    this.dialog.show();
  },
  beforeUnmount () {
    window.$(document).off('keyup.dialog');
    this.dialog.destroy();
  },
  unmounted () {
    // back to what opened it: the "…" button when it was a line of its menu, which is closed by now
    const opener = this.opener.isConnected && this.opener !== document.body && !this.opener.closest('[role=menu]')
      ? this.opener : document.getElementById('ltimenubutton');
    opener?.focus();
  }
};
</script>
