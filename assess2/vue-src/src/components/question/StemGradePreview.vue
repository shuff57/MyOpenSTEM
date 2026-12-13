<template>
  <details class="stem-grade-preview">
    <summary>AI grading preview</summary>
    <label v-if="parts.length > 1">
      Part
      <select v-model.number="selected" :disabled="!!loading">
        <option v-for="item in parts" :key="item.part" :value="item.part">{{ item.part + 1 }}</option>
      </select>
    </label>
    <button type="button" :disabled="!!loading" @click="requestPreview">
      {{ loading === 'suggest' ? 'Getting suggestion…' : 'Preview AI grade' }}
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
        <p v-if="!suggestion.approval">{{ suggestion.feedback }}</p>
      </template>
    </div>
    <div v-if="suggestion?.approval" class="preview-grade-edits">
      <label>
        Awarded points (maximum {{ suggestion.maxPoints }})
        <input
          v-model.number="points"
          type="number"
          min="0"
          :max="suggestion.maxPoints"
          step="any"
          :disabled="!!loading"
          required
        >
      </label>
      <label>
        Feedback
        <textarea v-model="feedback" rows="3" maxlength="2000" :disabled="!!loading" required />
      </label>
      <button type="button" :disabled="!!loading || !canApply" @click="applyPreview">
        {{ loading === 'apply' ? 'Applying…' : 'Apply to preview' }}
      </button>
    </div>
  </details>
</template>

<script>
export default {
  props: { qn: Number, seed: [Number, String], parts: Array },
  emits: ['applied'],
  data () {
    return { selected: this.parts[0].part, loading: '', suggestion: null, points: '', feedback: '', error: '' };
  },
  computed: {
    canApply () {
      return !!this.suggestion?.approval && Number.isFinite(this.points) && this.points >= 0 &&
        this.points <= this.suggestion.maxPoints && this.feedback.trim() !== '';
    }
  },
  watch: {
    selected () {
      this.suggestion = null;
      this.error = '';
    }
  },
  methods: {
    async request (body) {
      const config = window.stemStudioGradePreview;
      const headers = { 'X-STEM-STUDIO': config.token, 'Content-Type': 'application/json' };
      if (window.CSRFP?._getAuthKey) headers['csrfp-token'] = window.CSRFP._getAuthKey();
      const response = await fetch(config.url, { method: 'POST', headers, body: JSON.stringify(body) });
      const result = await response.json();
      if (!response.ok || result.error) throw new Error(result.error || 'The grading preview is temporarily unavailable.');
      return result;
    },
    async requestPreview () {
      this.loading = 'suggest';
      this.suggestion = null;
      this.error = '';
      try {
        const { part, tries } = this.parts.find(item => item.part === this.selected);
        const result = await this.request({ question: this.qn, part, seed: this.seed, tries });
        if (!result.suggestion) throw new Error('The grading preview is temporarily unavailable.');
        this.suggestion = result.suggestion;
        this.points = this.suggestion.points;
        this.feedback = this.suggestion.feedback;
      } catch (error) {
        this.error = error instanceof SyntaxError ? 'The grading preview is temporarily unavailable.' : error.message;
      } finally {
        this.loading = '';
      }
    },
    async applyPreview () {
      this.loading = 'apply';
      this.error = '';
      try {
        const result = await this.request({ action: 'apply', approval: this.suggestion.approval,
          points: this.points, feedback: this.feedback });
        if (!result.applied) throw new Error('The preview grade could not be applied.');
        this.suggestion = null;
        this.$emit('applied', this.seed);
      } catch (error) {
        this.error = error instanceof SyntaxError ? 'The preview grade could not be applied.' : error.message;
      } finally {
        this.loading = '';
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
.preview-grade-edits label { display: block; margin-top: .75rem; }
.preview-grade-edits input, .preview-grade-edits textarea {
  box-sizing: border-box;
  display: block;
  width: 100%;
  margin-top: .3rem;
  font: inherit;
}
.preview-grade-edits input { max-width: 8rem; }
</style>
