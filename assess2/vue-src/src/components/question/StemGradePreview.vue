<template>
  <details class="stem-grade-preview">
    <summary>{{ gradebook ? 'AI grading' : 'AI grading preview' }}</summary>
    <p v-if="gradebook">Requesting a suggestion sends the written response and rubric to the configured AI model.</p>
    <label v-if="parts.length > 1">
      Part
      <select v-model.number="selected" :disabled="!!loading">
        <option v-for="item in parts" :key="item.part" :value="item.part">{{ item.part + 1 }}</option>
      </select>
    </label>
    <button type="button" :disabled="!!loading" @click="requestPreview">
      {{ loading === 'suggest' ? 'Getting suggestion…' : (gradebook ? 'Suggest grade' : 'Preview AI grade') }}
    </button>
    <div role="status">
      <p v-if="error">{{ error }}</p>
      <template v-if="suggestion">
        <p><strong>{{ gradebook ? 'Suggested score' : 'Suggested preview score' }}</strong> {{ suggestion.points }} of {{ suggestion.maxPoints }} points</p>
        <p v-if="suggestion.rubricSource">{{ suggestion.rubricSource }}</p>
        <ul>
          <li v-for="(item, index) in suggestion.criteria" :key="index">
            <strong>{{ item.criterion }} ({{ item.score }}/{{ item.max }})</strong> {{ item.evidence }}
          </li>
        </ul>
        <p v-if="!approval">{{ suggestion.feedback }}</p>
      </template>
    </div>
    <div v-if="approval" class="preview-grade-edits">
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
      <p v-if="unsavedGrades">Save your other gradebook changes before applying this score.</p>
      <button type="button" :disabled="!!loading || blocked || unsavedGrades || !canApply" @click="applyGrade">
        {{ loading === 'apply' ? 'Applying…' : (gradebook ? 'Apply to gradebook' : 'Apply to preview') }}
      </button>
    </div>
  </details>
</template>

<script>
export default {
  props: {
    qn: Number,
    seed: [Number, String],
    parts: Array,
    gradebook: Object,
    blocked: Boolean,
    unsavedGrades: Boolean
  },
  emits: ['applied', 'applying'],
  data () {
    return { selected: this.parts[0].part, loading: '', suggestion: null, points: '', feedback: '', error: '' };
  },
  computed: {
    approval () {
      return this.gradebook ? this.suggestion?.token : this.suggestion?.approval;
    },
    canApply () {
      return !!this.approval && Number.isFinite(this.points) && this.points >= 0 &&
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
    async request (body, action) {
      const config = this.gradebook || window.stemStudioGradePreview;
      const url = this.gradebook ? `${config.url}&action=${action}` : config.url;
      const headers = { 'X-STEM-STUDIO': config.token, 'Content-Type': 'application/json' };
      if (window.CSRFP?._getAuthKey) headers['csrfp-token'] = window.CSRFP._getAuthKey();
      const response = await fetch(url, { method: 'POST', headers, body: JSON.stringify(body) });
      const result = await response.json();
      if (!response.ok || result.error) throw new Error(result.error || 'The grading preview is temporarily unavailable.');
      return result;
    },
    async requestPreview () {
      this.loading = 'suggest';
      this.suggestion = null;
      this.error = '';
      try {
        const { part, tries, responseHash } = this.parts.find(item => item.part === this.selected);
        const response = this.gradebook ? { uid: this.gradebook.uid, responseHash } : { seed: this.seed, tries };
        const result = await this.request({ question: this.qn, part, ...response }, 'suggest');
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
    async applyGrade () {
      if (this.loading || this.blocked || this.unsavedGrades || !this.canApply) return;
      this.loading = 'apply';
      this.error = '';
      this.$emit('applying', true);
      const failureMessage = this.gradebook ? 'The grade could not be applied.' : 'The preview grade could not be applied.';
      try {
        const approval = this.gradebook ? { token: this.approval } : { action: 'apply', approval: this.approval };
        const result = await this.request({ ...approval, points: this.points, feedback: this.feedback }, 'applyGrade');
        if (!result.applied) throw new Error(failureMessage);
        this.suggestion = null;
      } catch (error) {
        this.error = error instanceof SyntaxError ? failureMessage : error.message;
        return;
      } finally {
        this.loading = '';
        this.$emit('applying', false);
      }
      this.$emit('applied', this.seed);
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
