<template>
  <div
    :id="computedId"
    ref="inbox"
    class="fbbox skipmathrender"
    role="textbox"
    :rows="rows"
  ></div>
</template>

<script>

// based on Project: https://github.com/m3esma/vue-easy-tinymce
// Copyright (c) 2018-present Mehdi Esmaeili (@m3esma)
// Released under the MIT License.

export default {
  name: 'TinymceInput',
  props: {
    id: { default: null },
    value: { default: '' },
    rows: { default: 2 },
    toolbarLocation: { default: null }
  },
  emits: ['input', 'blur', 'focus'],
  data: function () {
    return {
      objTinymce: null,
      removing: false,
      lastEmitted: null
    };
  },
  computed: {
    computedId: function () {
      if (this.id === 'editor' || this.id === '' || this.id === null) {
        return 'editor-' + this.guidGenerator(); // put default value on computedId
      } else {
        return this.id;
      }
    }
  },
  mounted: function () {
    this.$refs.inbox.innerHTML = this.value;
    this.initEditor();
  },
  beforeUnmount: function () {
    // remove() can fire change for a formula drawn after initialization.
    // The parent may already be displaying another version of the answer.
    this.removing = true;
    // Removing TinyMCE restores the original attributes. Keep the editor alive
    // when Vue updates the feedback hint, or the new description disappears.
    const editor = window.tinymce.get(this.computedId);
    if (editor && editor.getElement() === this.$refs.inbox) {
      editor.remove();
    }
  },
  methods: {
    guidGenerator: function () {
      function s4 () {
        return Math.random().toString(36).substr(2, 9);
      }
      return 'ed-' + s4() + '-' + s4();
    },
    initEditor () {
      var component = this;
      window.initeditor('exact', this.computedId, null, true, function (ed) {
        ed.on('input change keyup undo redo', function (e) {
          if (component.removing) { return; }
          component.updateValue(ed.getContent());
        }).on('blur', function (e) {
          component.$emit('blur', true);
        }).on('focus', function (e) {
          component.$emit('focus', true);
          if (component.toolbarLocation === 'bottom') {
            // a toolbar under the box needs room, or it lands on what is being typed
            setTimeout(() => {
              if (component.removing) { return; }
              const box = ed.getElement();
              const rect = box.getBoundingClientRect();
              // a comment too tall to fit is left where the teacher clicked it
              if (rect.bottom > window.innerHeight - 180 && rect.height < window.innerHeight - 180) {
                box.scrollIntoView({ block: 'center' });
              }
            }, 200);
          }
        });
        component.objTinymce = ed;
      }, component.toolbarLocation ? { toolbar_location: component.toolbarLocation } : null);
    },
    updateValue: function (value) {
      if (value === this.lastEmitted) { return; }
      this.lastEmitted = value;
      this.$emit('input', value);
    },
    focus: function () {
      this.objTinymce.focus();
    }
  },
  watch: {
    value: function (newValue, oldValue) {
      if (typeof newValue !== 'string') {
        // handle null and undefined
        newValue = '';
      }
      // if v-model content change programmability
      if (newValue !== this.objTinymce.getContent()) {
        this.objTinymce.setContent(newValue);
        this.lastEmitted = this.objTinymce.getContent();
      }
    }
  }
};
</script>
