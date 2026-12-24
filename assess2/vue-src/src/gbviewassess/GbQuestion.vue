<template>
  <div class="questionwrap questionpane">
    <div
      v-html="qdata.html"
      class = "question"
      :id="'questionwrap' + qn"
      ref = "thisqwrap"
    />
    <template v-if="!disabled && drawings.length">
      <button
        v-for="drawing in drawings" :key="drawing.id"
        class="secondary" type="button" aria-haspopup="dialog"
        style="min-height:44px;max-width:100%;white-space:normal"
        @click="openCopy(drawing, $event.currentTarget)"
      >
        {{ $t('gradebook-try_copy') }}
        <span :class="{ 'sr-only': drawings.length === 1 }">{{ drawing.getAttribute('aria-label') }}</span>
      </button>
      <dialog
        ref="dialog" :aria-label="copyTitle" :aria-describedby="'copy-note-' + qn"
        style="width:29rem;max-width:calc(100% - 1rem);max-height:92vh;box-sizing:border-box;border:1px solid #74868d;border-radius:.75rem;padding:1rem"
        @close="discardCopy" @input.stop @change.stop @keydown.stop
      >
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
          <strong>{{ copyTitle }}</strong>
          <button type="button" class="secondary" style="min-height:44px" @click="$refs.dialog.close()">
            {{ $t('icons-close') }}
          </button>
        </div>
        <p :id="'copy-note-' + qn">{{ $t('gradebook-copy_note') }}</p>
        <div ref="pad"></div>
        <button v-if="copy" type="button" class="secondary" style="min-height:44px" @click="resetCopy">
          {{ $t('gradebook-copy_reset') }}
        </button>
        <p v-else role="alert">{{ $t('gradebook-copy_error') }}</p>
      </dialog>
    </template>
  </div>
</template>

<script>
export default {
  name: 'GbQuestion',
  props: ['qdata', 'qn', 'disabled'],
  data: function () {
    return {
      rendered: false,
      drawings: [],
      copy: null,
      copyTitle: ''
    };
  },
  methods: {
    openCopy (original, trigger) {
      if (this.disabled || !this.$refs.thisqwrap.contains(original)) return;
      // Start with a nameless input. The scratch board must never register
      // as an answer or dispatch changes to the grading form.
      const field = document.createElement('input');
      field.type = 'hidden';
      Object.assign(field.dataset, original.dataset);
      field.value = original.value;
      this.copyTitle = this.$t('gradebook-copy_title', { label: original.getAttribute('aria-label') });
      field.setAttribute('aria-label', this.copyTitle);
      const pad = this.$refs.pad;
      pad.dataset.studioSketchRoot = field.dataset.studioSketch;
      pad.replaceChildren(field);
      try {
        const board = window.imathasStudioSketch.mountSketch(field, { trial: true });
        if (board) this.copy = { board, field, value: field.value };
      } catch {
        // An unreadable response must never be replaced with a blank drawing.
        pad.replaceChildren();
      }
      trigger.focus();
      this.$nextTick(() => this.$refs.dialog?.showModal());
    },
    resetCopy () {
      this.copy.field.value = this.copy.value;
      this.copy.board.restore(true);
    },
    discardCopy () {
      this.$refs.pad?.replaceChildren();
      this.copy = null;
      this.copyTitle = '';
    },
    renderInit () {
      if (this.rendered) {
        return;
      }
      // A teacher can change scores and feedback, never the submitted ink.
      const sketches = this.$refs.thisqwrap.querySelectorAll('input[data-studio-sketch]');
      for (const field of sketches) field.readOnly = true;
      if (window.imathasStudioSketch?.mountSketch && window.HTMLDialogElement?.prototype.showModal) {
        this.drawings = Array.from(sketches).filter(field => field.value);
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
      this.rendered = true;
      this.$emit('qloaded', this.$refs.thisqwrap);
    }
  },
  mounted () {
    this.renderInit();
  },
  watch: {
    qdata: function (newVal, oldVal) {
      this.$refs.dialog?.close();
      this.discardCopy();
      if (newVal !== null) {
        this.rendered = false;
        this.$nextTick(this.renderInit);
      }
    }
  }
};
</script>
