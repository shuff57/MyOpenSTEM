<template>
  <div class="questionwrap questionpane">
    <div v-if="showheader" class="full-question-header">
      <h2 class="inlineheader" style="margin: 0">{{ $t('work-add') }}</h2>
    </div>
    <p>{{ $t('work-all') }}</p>
    <showwork-input
      id="swgen"
      qn="gen"
      :value = "genwork"
      rows = "26"
      @input = "updateWork"
      @blur = "workLeft"
    />
    <div>
      <button @click = "save" :class="submitClass">
        {{ $t('work-save') }}
      </button>
    </div>
    <div style="margin-top:20px">
      <button
        v-if = "showSubmit"
        type = "button"
        class = "primary"
        @click = "submitAssess"
      >
        {{ $t('header-assess_submit') }}
      </button>
    </div>
  </div>
</template>

<script>
import { store, actions } from '@/basicstore';
import ShowworkInput from '@/components/ShowworkInput.vue';

export default {
  name: 'ShowworkSingle',
  components: {
    ShowworkInput,
  },
  props: ['showheader'],
  computed: {
    submitClass () {
      return (store.assessInfo.submitby === 'by_assessment')
        ? 'secondary'
        : 'primary';
    },
    genwork () {
      return actions.workNow('gen');
    },
    showSubmit () {
      return store.assessInfo.displaymethod === 'skip' &&
            store.assessInfo.submitby === 'by_assessment' &&
            !['', '<p></p>'].includes(this.genwork);
    }
  },
  methods: {
    updateWork (val) {
      actions.setWork('gen', val);
    },
    workLeft () {
      // this component is only used "during", so it is saved by itself
      actions.queueWork('gen', 0);
    },
    save () {
      // since autosave records work, just use autosave to get in-progress notes
      actions.doAutosave('gen', 'sw', 0);
      actions.submitAutosave(true);
    },
    submitAssess () {
      actions.submitAssessment();
    },
  }
};
</script>

<style>
</style>
