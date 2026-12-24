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
      const written = this.$refs.thisqwrap.querySelectorAll('.introtext[id^=qnwrap]');
      const answer = boxes.length + written.length === 1 ? (boxes[0] || written[0]) : null;
      if (answer === null || answer.previousElementSibling?.classList.contains('gb-answername') ||
        (answer.offsetParent === null && !this.own)
      ) {
        return;
      }
      const name = document.createElement(written.length === 1 ? 'div' : 'span');
      name.className = 'gb-answername';
      name.textContent = this.$t(this.own ? 'gradebook-your_answer' : 'gradebook-student_answer') + ' ';
      answer.before(name);
    },
    // the right choice carries a check, so its text need not stand under the list again
    markKey () {
      this.$refs.thisqwrap.querySelectorAll('.keywrap').forEach(key => {
        const answer = key.querySelector('span[id^=ans]')?.innerHTML.trim();
        const labels = [...(key.parentNode.querySelectorAll('ul.nomark > li > label') || [])];
        const right = labels.filter(label => label.innerHTML.trim() === answer);
        if (!answer || right.length !== 1 || key.classList.contains('gb-marked')) {
          return;
        }
        const mark = document.createElement('span');
        mark.className = 'gb-keymark';
        mark.innerHTML = ' &#10003;<span class="sr-only"></span>';
        mark.lastChild.textContent = ' ' + this.$t('gradebook-correct_answer').replace(/:$/, '');
        right[0].after(mark);
        key.classList.add('gb-marked', 'hidden');
      });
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
      if (this.showanswer) {
        this.markKey(); // compared as written, before the math is drawn
      }
      setTimeout(window.drawPics, 100);
      window.rendermathnode(this.$refs.thisqwrap);
      window.initSageCell(this.$refs.thisqwrap);
      window.initlinkmarkup(this.$refs.thisqwrap);
      window.imathasAssess.init(this.qdata.jsparams, true, this.$refs.thisqwrap);
      if (this.showanswer) {
        this.showAnswers();
      }
      this.nameAnswer();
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
