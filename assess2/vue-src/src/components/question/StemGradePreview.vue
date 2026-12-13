<template>
  <details class="stem-grade-preview">
    <summary>AI grading preview</summary>
    <label v-if="parts.length > 1">
      Part
      <select v-model.number="selected" :disabled="loading">
        <option v-for="item in parts" :key="item.part" :value="item.part">{{ item.part + 1 }}</option>
      </select>
    </label>
    <button type="button" :disabled="loading" @click="requestPreview">
      {{ loading ? 'Getting suggestion…' : 'Preview AI grade' }}
    </button>
    <div role="status">
      <p v-if="error">{{ error }}</p>
      <template v-if="suggestion">
        <p><strong>Suggested preview score</strong> {{ suggestion.points }} of {{ suggestion.maxPoints }} points</p>
        <ul>
          <li v-for="(item, index) in suggestion.criteria" :key="index">
            <strong>{{ item.criterion }} ({{ item.score }}/{{ item.max }})</strong> {{ item.evidence }}
          </li>
        </ul>
        <p>{{ suggestion.feedback }}</p>
      </template>
    </div>
  </details>
</template>

<script>
export default {
  props: { qn: Number, seed: [Number, String], parts: Array },
  data () {
    return { selected: this.parts[0].part, loading: false, suggestion: null, error: '' };
  },
  watch: {
    selected () {
      this.suggestion = null;
      this.error = '';
    }
  },
  methods: {
    async requestPreview () {
      this.loading = true;
      this.suggestion = null;
      this.error = '';
      try {
        const config = window.stemStudioGradePreview;
        const headers = { 'X-STEM-STUDIO': config.token, 'Content-Type': 'application/json' };
        if (window.CSRFP?._getAuthKey) headers['csrfp-token'] = window.CSRFP._getAuthKey();
        const { part, tries } = this.parts.find(item => item.part === this.selected);
        const response = await fetch(config.url, { method: 'POST', headers,
          body: JSON.stringify({ question: this.qn, part, seed: this.seed, tries }) });
        const result = await response.json();
        if (!response.ok || !result.suggestion) throw new Error(result.error || 'The grading preview is temporarily unavailable.');
        this.suggestion = result.suggestion;
      } catch (error) {
        this.error = error instanceof SyntaxError ? 'The grading preview is temporarily unavailable.' : error.message;
      } finally {
        this.loading = false;
      }
    }
  }
};
</script>

<style scoped>
.stem-grade-preview {
  padding: .65rem .8rem;
  margin: .75rem 0;
  border: 1px solid var(--stem-border, #d6cbbb);
  border-radius: 4px;
}
.stem-grade-preview summary { cursor: pointer; font-weight: 600; }
.stem-grade-preview button, .stem-grade-preview select { margin: .6rem .45rem 0 0; }
.stem-grade-preview p { margin-bottom: 0; }
</style>
