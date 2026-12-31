<template>
  <div
    v-if="showModal"
    class="dialog-overlay"
    ref = "wrap"
  >
    <div
      class="dialog pane-body"
      role="alertdialog"
      aria-modal="true"
      :aria-label="$t('gradebook-clear_hdr')"
      aria-describedby="clearoptions"
      tabindex="-1"
    >
      <p v-if="mustSave" id="clearoptions">{{ $t('gradebook-save_before_clear') }}</p>
      <div v-else-if="showType === 'all'" class="clearoptions">
        <p>
          <label>
            <input type="radio" value="0" v-model="type">
            {{ $t('gradebook-clear_completely_msg') }}
          </label>
        </p>
        <p v-if="isByQuestion">
          <label>
            <input type="radio" value="1" v-model="type">
            {{ $t('gradebook-clear_all_work_msg') }}
          </label>
        </p>
      </div>
      <div v-else-if="showType === 'attempt'" class="clearoptions">
        <p>
          <label>
            <input type="radio" value="0" v-model="type">
            {{ $t('gradebook-clear_attempt_regen_msg') }}
          </label>
        </p>
        <p v-if="isLastAttempt">
          <label>
            <input type="radio" value="1" v-model="type">
            {{ $t('gradebook-clear_attempt_msg') }}
          </label>
        </p>
      </div>
      <div v-else-if="showType === 'qver'" class="clearoptions">
        <p v-if="isByQuestion">
          <label>
            <input type="radio" value="0" v-model="type">
            {{ $t('gradebook-clear_qver_regen_msg') }}
          </label>
        </p>
        <p v-else>
          <label>
            <input type="radio" value="0" v-model="type">
            {{ $t('gradebook-clear_qver_regen_msg2') }}
          </label>
        </p>
        <p v-if="isLastQAttempt">
          <label>
            <input type="radio" value="1" v-model="type">
            {{ $t('gradebook-clear_qver_msg') }}
          </label>
        </p>
      </div>
      <p v-if="!mustSave" id="clearoptions" class="noticetext">
        {{ $t('gradebook-clear_warning') }}
      </p>
      <div class="flexrow" style="justify-content: space-between;">
        <button class="primary" @click="close">
          {{ $t('confirm-cancel') }}
        </button>
        <button v-if="!mustSave" :disabled="busy" class="secondary" @click="doAction">
          {{ $t('gradebook-confirm_delete') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script>
import { store, actions, lastAttemptIndex } from './gbstore';
import A11yDialog from '../components/a11y-dialog';

export default {
  name: 'GbClearAttempts',
  props: ['mustSave', 'busy'],
  data: function () {
    return {
      type: 0,
      dialog: null
    };
  },
  computed: {
    showModal () {
      return store.clearAttempts.show;
    },
    showType () {
      return store.clearAttempts.type;
    },
    isByQuestion () {
      return (store.assessInfo.submitby === 'by_question');
    },
    isLastAttempt () {
      return store.curAver === lastAttemptIndex();
    },
    isLastQAttempt () {
      const qvercnt = store.assessInfo.assess_versions[store.curAver].questions[store.clearAttempts.qn].length - 1;
      return (store.curQver[store.clearAttempts.qn] === qvercnt);
    }
  },
  methods: {
    close () {
      store.clearAttempts.show = false;
      window.$(document).off('keyup.dialog');
      this.dialog.destroy();
      this.dialog = null;
      this.type = 0;
    },
    doAction () {
      if (!this.showModal || this.mustSave || this.busy) {
        return;
      }
      const keep = Number(this.type);
      this.close();
      actions.clearAttempt(keep);
    }
  },
  updated () {
    if (store.clearAttempts.show && !this.dialog) {
      window.$(document).on('keyup.dialog', (event) => {
        if (event.key === 'Escape') {
          this.close();
        }
      });
      this.dialog = new A11yDialog(this.$refs.wrap);
      this.dialog.show();
    }
  }
};
</script>

<style>

</style>
