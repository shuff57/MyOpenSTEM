<template>
  <div v-show="show" :class="{ 'gb-fbopen': opened, 'gb-comment-field': canedit }" @focusin="opened = canedit">
    <span :id="'fblbl'+qn">{{ label || (!username ?
      $t('gradebook-feedback') :
      $t('gradebook-feedback_for', {name: username}))
    }}</span><span v-if="!canedit">:</span>
    <span v-else class="gb-comment-key" :class="{ 'gb-not-now': !shortcut }">{{ $t('gradebook-save_comment') }}</span><br/>
    <span v-if="scoreNote" :id="'fbnote' + qn" class="gb-feedback-note">{{ scoreNote }}</span>
    <textarea
      v-if="canedit && !useeditor"
      :key="'plain-' + editorKey"
      class="fbbox"
      :aria-keyshortcuts="shortcut"
      :id="'fb' + qn"
      :aria-labelledby="'fblbl'+qn"
      :aria-describedby="scoreNote ? 'fbnote' + qn : null"
      ref = "fbbox"
      rows="2"
      cols="60"
      :value="draft"
      @input="updateFeedback"
    ></textarea>
    <tinymce-input
      v-else-if="canedit"
      :key="editorKey"
      class="gb-fbedit"
      aria-multiline="true"
      :aria-keyshortcuts="shortcut"
      ref = "fbbox"
      :id="'fb' + qn"
      toolbar-location="bottom"
      :value = "value"
      @input = "updateFeedback"
      :aria-labelledby="'fblbl'+qn"
      :aria-describedby="scoreNote ? 'fbnote' + qn : null"
    ></tinymce-input>
    <div
      v-else
      class="fbbox"
      ref = "fbbox"
      v-html="value"
    />
  </div>
</template>

<script>
import { store } from './gbstore';
import TinymceInput from '@/components/TinymceInput.vue';

export default {
  name: 'GbFeedback',
  props: ['show', 'canedit', 'useeditor', 'value', 'qn', 'username', 'label', 'scoreNote'],
  components: {
    TinymceInput
  },
  data: function () {
    return {
      rendered: false,
      opened: false
    };
  },
  methods: {
    updateFeedback (evt) {
      let content;
      if (this.useeditor && typeof evt === 'string') {
        content = evt;
      } else {
        content = evt.target.value;
      }
      this.$emit('update', content);
    },
    renderInit () {
      if (this.rendered || this.canedit) {
        // only need to render for student viewers
        return;
      }
      setTimeout(window.drawPics, 100);
      window.rendermathnode(this.$refs.fbbox);
    },
    focus () {
      const box = this.$refs.fbbox;
      box.focus();
      // The rich editor handles its toolbar. A newly revealed plain field can be
      // technically on screen while the sticky Save bar covers the whole box.
      if (!this.useeditor) {
        const bar = this.$el.closest('.gbmainview')?.querySelector('.gb-savebar');
        if (bar && box.getBoundingClientRect().bottom > bar.getBoundingClientRect().top) {
          box.scrollIntoView({ block: 'center' });
        }
      }
    },
    // show the saved comment again, in place of what was typed
    reset () {
      if (!this.canedit) {
        return;
      }
      const box = this.$refs.fbbox;
      if (!this.useeditor) {
        box.value = this.value || '';
      } else if (box.objTinymce) {
        box.objTinymce.setContent(this.value || '');
        box.lastEmitted = box.objTinymce.getContent();
      }
    }
  },
  computed: {
    shortcut () {
      return !store.inTransit && store.saving !== 'save_fail' && !Object.keys(store.badScores).length
        ? 'Control+Enter Meta+Enter' : null;
    },
    // Vue reapplies the textarea's value when the score hint changes. Display
    // exactly what Save will send, even if the teacher has erased the old note.
    draft () {
      const suffix = this.qn === 'gen' ? 'g' : this.qn + '-' + store.curQver[this.qn];
      return store.feedbacks[store.curAver + '-' + suffix] ?? this.value;
    },
    // Start with fresh content and undo history when switching attempts.
    editorKey () {
      return [store.uid, store.curAver, store.ispractice, this.qn, store.curQver[this.qn]].join('-');
    },
    undone () {
      return store.undone;
    }
  },
  mounted () {
    this.renderInit();
  },
  watch: {
    undone () {
      this.reset();
    },
    value: function (newVal, oldVal) {
      this.rendered = false;
      this.$nextTick(this.renderInit);
    },
    show: function (newVal, oldVal) {
      this.$nextTick()
        .then(() => { return this.$nextTick(); })
        .then(() => window.sendLTIresizemsg());
    }
  }
};
</script>
