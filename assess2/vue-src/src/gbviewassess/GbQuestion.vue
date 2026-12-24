<template>
  <div class="questionwrap questionpane">
    <div
      v-html="qdata.html"
      class = "question"
      :id="'questionwrap' + qn"
      ref = "thisqwrap"
    />
  </div>
</template>

<script>
export default {
  name: 'GbQuestion',
  props: ['qdata', 'qn', 'disabled', 'showanswer'],
  data: function () {
    return {
      rendered: false
    };
  },
  methods: {
    renderInit () {
      if (this.rendered) {
        return;
      }
      if (this.disabled) {
        window.$(this.$refs.thisqwrap).find('input,select,textarea').each(function (i, el) {
          if (el.name.match(/^(qn|tc|qs)/)) {
            el.disabled = true;
          }
        });
      }
      setTimeout(window.drawPics, 100);
      window.rendermathnode(this.$refs.thisqwrap);
      window.initSageCell(this.$refs.thisqwrap);
      window.initlinkmarkup(this.$refs.thisqwrap);
      window.imathasAssess.init(this.qdata.jsparams, true, this.$refs.thisqwrap);
      if (this.showanswer) {
        this.showAnswers();
      }
      this.rendered = true;
      this.$emit('qloaded', this.$refs.thisqwrap);
    },
    // a teacher reads the right answer beside a wrong one, with no button to press first
    showAnswers () {
      this.$refs.thisqwrap.querySelectorAll('.keywrap').forEach(key => {
        const answer = key.querySelector('span[id^=ans]');
        if (answer !== null && answer.childNodes.length > 0) {
          answer.classList.remove('hidden');
          key.querySelector('button')?.setAttribute('aria-expanded', 'true');
          key.dataset.label = this.$t('gradebook-correct_answer');
        }
      });
    }
  },
  mounted () {
    this.renderInit();
  },
  watch: {
    qdata: function (newVal, oldVal) {
      if (newVal !== null) {
        this.rendered = false;
        this.$nextTick(this.renderInit);
      }
    }
  }
};
</script>
