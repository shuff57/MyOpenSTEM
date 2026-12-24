<template>
  <section v-if="rows.length" class="gb-ai" :aria-label="$t('gradebook-ai_heading')">
    <div
      v-for="row in rows"
      :key="row.part"
      :class="['gb-ai-part', { 'gb-ai-pending': row.pending }]"
      :data-part="row.part + 1"
    >
      <p v-if="!row.pending" class="gb-ai-done">
        <strong v-if="multi">{{ $t('gradebook-part_n', {n: row.part + 1}) }}: </strong>{{ row.decided }}
      </p>
      <template v-else>
        <p>
          <strong v-if="multi">{{ $t('gradebook-part_n', {n: row.part + 1}) }}: </strong>
          <strong>{{ $t(row.state === 'suggested' ? 'gradebook-ai_suggests'
            : (canedit ? 'gradebook-ai_needs_you' : 'gradebook-ai_needs_teacher')) }}</strong>
        </p>
        <p v-if="row.answer !== null" class="gb-ai-answer">
          {{ $t('gradebook-ai_answered') }} <span class="gb-ai-quote" v-html="row.answer"></span>
        </p>
        <p v-if="!canedit">{{ $t('gradebook-ai_view_only') }}</p>
        <p v-else>
          {{ row.state === 'failed'
            ? $t('gradebook-ai_failed_note', {possible: row.possible})
            : $t('gradebook-ai_suggest_note', {points: row.points, possible: row.possible}) }}
        </p>
        <p v-if="canedit" class="gb-ai-actions">
          <template v-if="row.state === 'suggested'">
            <button
              type="button"
              class="primary"
              :disabled="inTransit"
              :aria-label="label('gradebook-ai_approve_label', row, row.points)"
              @click="decide(row, row.value)"
            >
              {{ $t('gradebook-ai_approve', {points: row.points}) }}
            </button>
            <button
              type="button"
              class="secondary"
              :disabled="inTransit"
              :aria-label="label('gradebook-ai_decline_label', row, 0)"
              @click="decide(row, 0)"
            >
              {{ $t('gradebook-ai_decline', {points: 0}) }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="secondary"
            :aria-label="label('gradebook-ai_type_label', row, 0)"
            @click="focusBox(row.part)"
          >
            {{ $t('gradebook-ai_type') }}
          </button>
        </p>
      </template>
    </div>
    <p ref="status" role="status" tabindex="-1" class="gb-ai-status">{{ status }}</p>
  </section>
</template>

<script>
import { store, actions } from './gbstore';

const round = value => Math.round(1000 * value) / 1000;

export default {
  name: 'GbAiSuggestions',
  props: ['qdata', 'qn', 'canedit', 'possible'],
  data: function () {
    return {
      status: ''
    };
  },
  computed: {
    inTransit () {
      return store.inTransit;
    },
    multi () {
      return this.possible.length > 1;
    },
    rows () {
      const out = [];
      for (const check of (this.qdata.ai_checks || [])) {
        // a score set for the whole assignment leaves nothing to decide
        if (!check.pending && check.override === null) {
          continue;
        }
        const possible = this.qdata.parts?.[check.part]?.points_possible ?? this.possible[check.part];
        const answer = this.qdata.other_tries?.[check.part]?.[check.try];
        const row = {
          part: check.part,
          state: check.state,
          pending: check.pending,
          value: check.value,
          possible: possible,
          points: round(check.value * possible),
          answer: typeof answer === 'string' ? answer : null
        };
        if (!check.pending) {
          let key = 'gradebook-ai_scored';
          if (check.state === 'suggested' && check.override === 0) {
            key = 'gradebook-ai_declined';
          } else if (check.state === 'suggested' && Math.abs(check.override - check.value) < 1e-4) {
            key = 'gradebook-ai_approved';
          }
          row.decided = this.$t(key, { points: round(check.override * possible), possible: possible });
        }
        out.push(row);
      }
      return out;
    }
  },
  methods: {
    label (key, row, points) {
      return this.$t(key, { points: points, question: Number(this.qn) + 1, part: row.part + 1 });
    },
    decide (row, score) {
      this.status = this.$t('gradebook-saving');
      actions.decideSuggestion(this.qn, row.part, score, ok => {
        if (!ok) {
          this.status = this.$t('gradebook-ai_save_fail');
        } else {
          const unsaved = Object.keys(store.scoreOverrides).length > 0 || Object.keys(store.feedbacks).length > 0;
          this.status = this.$t(score > 0 ? 'gradebook-ai_approved' : 'gradebook-ai_declined',
            { points: round(score * row.possible), possible: row.possible }) +
            (unsaved ? ' ' + this.$t('gradebook-ai_still_unsaved') : '');
        }
        this.$nextTick(() => this.$refs.status?.focus());
      });
    },
    focusBox (part) {
      document.getElementById('scorebox' + this.qn + (this.multi ? '-' + part : ''))?.focus();
    }
  },
  watch: {
    qdata () {
      this.status = '';
    }
  }
};
</script>

<style>
.gb-ai {
  display: flow-root; /* sit beside the floated question menu, not under it */
}
.gb-ai-part {
  overflow-wrap: anywhere;
}
.gb-ai-part p {
  margin: 4px 0;
}
.gb-ai-pending {
  border: 1px solid var(--stem-warm, #9a4a20);
  border-left-width: 4px;
  border-radius: 4px;
  padding: 8px 12px;
  margin-bottom: 8px;
  max-width: 45em;
}
.gb-ai-answer .gb-ai-quote {
  font-weight: bold;
  white-space: pre-wrap;
}
.gb-ai-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
#app .gb-ai-actions button {
  margin: 0;
  min-height: 44px;
}
.gb-ai-status {
  font-weight: bold;
}
.gb-ai-status:empty {
  margin: 0;
}
</style>
