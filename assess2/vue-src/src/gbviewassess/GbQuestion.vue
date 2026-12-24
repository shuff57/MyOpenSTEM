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
  props: ['qdata', 'qn', 'disabled', 'showanswer', 'own'],
  data: function () {
    return {
      rendered: false
    };
  },
  methods: {
    // "Your answer: 5", where there is one box; several in a sentence say themselves what they are
    nameAnswer () {
      const boxes = this.$refs.thisqwrap.querySelectorAll('input[type=text][id^=qn]');
      boxes.forEach(box => {
        if (box.value === '') {
          box.placeholder = this.$t('gradebook-no_answer');
        }
      });
      if (boxes.length === 1 && boxes[0].offsetParent !== null) {
        const name = document.createElement('span');
        name.textContent = this.$t('gradebook-your_answer') + ' ';
        boxes[0].before(name);
      }
    },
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
      if (this.own) {
        this.nameAnswer();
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
