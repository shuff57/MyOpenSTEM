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
          box.placeholder = this.$t(this.qdata.autosaves || this.qdata.hasautosaves ? 'gradebook-not_in_yet' : 'gradebook-no_answer');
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
    markPicked () {
      this.$refs.thisqwrap.querySelectorAll('li > input:is([type=radio], [type=checkbox]):checked').forEach(box => {
        if (box.parentElement.querySelector('.gb-picked') === null) {
          const name = document.createElement('span');
          name.className = 'gb-picked';
          name.textContent = this.$t(this.own ? 'gradebook-your_answer' : 'gradebook-student_answer').replace(/:$/, '');
          box.parentElement.append(name);
        }
      });
    },
    // What the teacher wrote comes before the way to the answer. With several parts each keeps its own beside it.
    placeKey () {
      const keys = this.$refs.thisqwrap.querySelectorAll('.keywrap:not(.mq-math-mode *)');
      keys.forEach(key => key.querySelector('.keybtn')?.classList.add('linkbutton'));
      const place = document.getElementById('qkey' + this.qn);
      place?.replaceChildren(...(keys.length === 1 && this.qdata.feedback ? keys : []));
    },
    // Each part's answer with the one choice of that same part that is it. ans0-1 belongs to part 1 of question 0, whose
    // answer box is qnwrap1001; ans0 to the whole of question 0, qnwrap0. Another part's list can hold the same text.
    findKeys () {
      const found = [];
      this.$refs.thisqwrap.querySelectorAll('[id^=ans]').forEach(answer => {
        const [, question, part] = answer.id.match(/^ans(\d+)(?:-(\d+))?$/) || [];
        if (question === undefined || answer.innerHTML.trim() === '') {
          return;
        }
        const box = part === undefined ? question : (Number(question) + 1) * 1000 + Number(part);
        const right = [...this.$refs.thisqwrap.querySelectorAll('#qnwrap' + box + ' ul.nomark > li > label')]
          .filter(label => label.innerHTML.trim() === answer.innerHTML.trim());
        if (right.length === 1) {
          found.push([answer, right[0]]);
        }
      });
      return found;
    },
    // the right choice carries a check, so its text need not stand under the list again
    markKeys (found) {
      found.forEach(([answer, choice]) => {
        const key = answer.closest('.keywrap');
        if (key === null || key.classList.contains('gb-marked')) {
          return;
        }
        const mark = document.createElement('span');
        mark.className = 'gb-keymark';
        mark.textContent = '\u2713 ' + this.$t('gradebook-correct_answer').replace(/:$/, '');
        choice.after(mark);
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
      const keys = this.showanswer ? this.findKeys() : []; // compared as written, before the math is drawn
      setTimeout(window.drawPics, 100);
      window.rendermathnode(this.$refs.thisqwrap);
      window.initSageCell(this.$refs.thisqwrap);
      window.initlinkmarkup(this.$refs.thisqwrap);
      window.imathasAssess.init(this.qdata.jsparams, true, this.$refs.thisqwrap);
      if (this.showanswer) {
        this.showAnswers();
        this.markKeys(keys); // init has put each answer in its .keywrap by now
      }
      this.nameAnswer();
      this.markPicked();
      if (this.own) {
        this.placeKey();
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
