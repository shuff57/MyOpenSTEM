<template>
  <details class="stem-hint">
    <summary>AI hint</summary>
    <label v-if="parts > 1">
      Part
      <select v-model.number="part" :disabled="loading">
        <option v-for="n in parts" :key="n" :value="n - 1">{{ n }}</option>
      </select>
    </label>
    <button type="button" :disabled="loading" @click="requestHint">
      {{ loading ? 'Getting hint…' : 'Get a hint' }}
    </button>
    <p v-if="hint" role="status">{{ hint }}</p>
  </details>
</template>

<script>
export default {
  props: { qn: Number, seed: [Number, String], parts: Number },
  data () {
    return { part: 0, hint: '', loading: false };
  },
  watch: {
    part () {
      this.hint = '';
    }
  },
  methods: {
    async requestHint () {
      this.loading = true;
      this.hint = '';
      try {
        const cfg = window.stemStudioHint;
        const headers = { 'X-STEM-STUDIO': cfg.token, 'Content-Type': 'application/json' };
        if (window.CSRFP?._getAuthKey) headers['csrfp-token'] = window.CSRFP._getAuthKey();
        const res = await fetch(cfg.url, { method: 'POST',
          headers, body: JSON.stringify({ question: this.qn, part: this.part, seed: this.seed }) });
        const reply = await res.json();
        this.hint = res.ok && reply.hint ? reply.hint : reply.error || 'A hint is temporarily unavailable.';
      } catch {
        this.hint = 'A hint is temporarily unavailable.';
      } finally {
        this.loading = false;
      }
    }
  }
};
</script>

<style scoped>
.stem-hint {
  padding: .65rem .8rem;
  margin: .75rem 0;
  border: 1px solid var(--stem-border, #d6cbbb);
  border-radius: 4px;
}
.stem-hint summary { cursor: pointer; font-weight: 600; }
.stem-hint button, .stem-hint select { margin: .6rem .45rem 0 0; }
.stem-hint p { margin-bottom: 0; }
</style>
