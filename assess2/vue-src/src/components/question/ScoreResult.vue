<template>
  <transition name="fade">
    <div
      :class="['scoreresult', status.general]"
      :id="'scoresays' + qn"
      tabindex = "-1"
      v-if="expanded"
    >
      <p v-if="showScores">
        <icons v-if="verdict && !(wrong && status.partcount === 1)" :name="wrong ? 'incorrect' : status.general" alt="" class="scoreresult-mark" />
        <strong v-if="verdict">{{ verdict }}.</strong>{{ ' ' }}
        <template v-if="!wrong">
          {{ $t(hasManualScore ? 'scoreresult-score_so_far' : 'scoreresult-scorelast') }}
          <strong>
            {{ $t('scoreresult-scorepts',
              {pts: qdata.score, poss: qdata.points_possible, score: $score(qdata.score, qdata.points_possible) }) }}.
          </strong>
        </template>
        <span v-if="verdict && status.general !== 'correct' && triesLeft !== ''" :class="{ 'not-now': checking }">{{ triesLeft + '. ' + $t('scoreresult-retryq') }}</span>
        <button v-if="!verdict && detailsInMenu" type="button" class="linkbutton" @click="openDetails">{{ $t('scoreresult-see_details') }}</button>
        {{ verdict || detailsInMenu ? '' : $t('scoreresult-see_details') }}
      </p>
      <p v-else>
        {{ $t('scoreresult-submitted') }}
      </p>
      <p v-if="hasManualScore">
        <icons name="info"/>
        {{ $t('scoreresult-manual_grade') }}
      </p>
      <p v-if="showScores && showRetryButtons && status.general !== 'correct' && status.partcount > 1 && (status.firstincorrect > -1 || status.untried > 0)">
        {{ partStatusMessage }}
        <a v-if="status.firstincorrect > -1" class="sr-only showonfocus"
          href="#" @click.prevent="jumpBeforeIncorrect">
          {{ $t('scoreresult-jumptoincorrectstart') }}.
        </a>
        <a v-if="status.firstincorrect > -1"
          href="#" @click.prevent="jumpToIncorrect">
          {{ $t('scoreresult-jumptoincorrect') }}.
        </a>
        <a v-if="status.untried > 0 && status.lasttried > -1" href="#" @click.prevent="jumpToLastTried">
          {{ $t('scoreresult-jumptolast') }}.
        </a>
      </p>
    </div>
  </transition>
</template>

<script>
import { store } from '@/basicstore';
import { mayShowScore, scoreStatus } from '@/mixins/scoreStatus';
import Icons from '@/components/widgets/Icons.vue';

export default {
  name: 'ScoreResult',
  props: ['qdata', 'qn'],
  data: function () {
    return {
      expanded: true
    };
  },
  watch: {
    qdata: function (val) {
      this.expanded = true;
    }
  },
  components: {
    Icons
  },
  computed: {
    showScores () {
      return mayShowScore(this.qdata, store.assessInfo);
    },
    status () {
      return scoreStatus(this.qdata, this.showScores);
    },
    partStatusMessage () {
      // if multipart and should show details;
      if (this.status.partcount > 1) {
        if (this.status.firstincorrect === -2) {
          return this.$t('scoreresult-allpartscorrect');
        } else {
          return this.$t('scoreresult-onepartincorrect');
        }
      }
      return '';
    },
    verdict () {
      // right or wrong in words, when the whole question has been machine scored
      if (this.hasManualScore || this.status.general === 'neutral') {
        return '';
      }
      return this.$t('scoreresult-' + (this.wrong ? (this.triesLeft === '' ? 'incorrect' : 'not_yet') : this.status.general));
    },
    wrong () {
      // a part not tried yet must not turn a score of nothing into "partially"
      return this.showScores && !this.hasManualScore && !(this.qdata.score > 0) &&
        ['incorrect', 'partial'].includes(this.status.general);
    },
    detailsInMenu () {
      return store.detailsQn === this.qn;
    },
    triesLeft () {
      // practice allows any number of tries
      if (!this.qdata.canretry_primary || !this.showRetryButtons || store.assessInfo.in_practice) {
        return '';
      }
      if (this.qdata.hasOwnProperty('tries_remaining_range')) {
        const range = this.qdata.tries_remaining_range;
        return this.$t('header-tries_left_range', { min: range[0], max: range[1] });
      }
      return this.$t('header-tries_left', { n: this.qdata.tries_remaining });
    },
    hasManualScore () {
      if (store.assessInfo.showscores !== 'during' ||
        !this.qdata.hasOwnProperty('parts')
      ) {
        return false;
      }
      for (let i = 0; i < this.qdata.parts.length; i++) {
        if (this.qdata.parts[i].hasOwnProperty('req_manual') &&
          this.qdata.parts[i].req_manual
        ) {
          return true;
        }
      }
      return false;
    },
    checking () {
      // a new answer is on its way, so what was left after the last one no longer holds
      return store.turningIn || store.submittingQns.includes(this.qn);
    },
    showRetryButtons () {
      return (store.assessInfo.displaymethod !== 'livepoll');
    }
  },
  methods: {
    openDetails () {
      store.showDetails = true;
    },
    jumpToIncorrect () {
      this.focusOnPart(this.status.firstincorrect, "onel");
    },
    jumpBeforeIncorrect () {
      this.focusOnPart(this.status.firstincorrect, "afterprevel");
    },
    jumpToLastTried () {
      this.focusOnPart(this.status.lasttried, "afterel");
    },
    getQuestionEl (pn) {
      /*
      look to see if there is qnwrap+qref element; give tabindex=-1 and focus.
        this is for draw, a11ydraw, matrix, calcmatrix
      look for $("input[id^=mqinput-qn"+qref+"]").  If found, focus first
      Look for $('input[name^=qn' + qref + '],select[name^=qn' + qref + ']'. If found, focus first
      */
      const qref = (parseInt(this.qn) + 1) * 1000 + pn;
      const containers = window.$('#qnwrap' + qref);
      if (containers.length > 0) {
        return [containers.attr('tabindex', '-1')[0], false];
      }
      const mqs = window.$('[id^=mqinput-qn' + qref + ']');
      if (window.MQ && mqs.length > 0) {
        return [mqs[0], true];
      }
      const reg = window.$('input[name^=qn' + qref + '],select[name^=qn' + qref + '],textarea[name^=qn' + qref + ']');
      if (reg.length > 0) {
        return [reg[0], false];
      }
    },
    focusOnPart (pn, type) {
      //type: "onel", "afterel", or "afterprevel"
      const tofocus = this.getQuestionEl(pn);
      if (!tofocus) {
        return;
      }
      if (type === "afterel") {
        const after = window.$(tofocus[0]).nextAll('.afterquestion').first().attr('tabindex', '-1')[0];
        (after || tofocus[0]).focus();
      } else if (type === "afterprevel") {
        const prev = this.closestPreceding(tofocus[0], '.afterquestion,div[id^=questionwrap]');
        (prev.attr('tabindex', '-1')[0] || tofocus[0]).focus();
      } else {
        if (tofocus[1]) { // if MQ
          window.MQ(tofocus[0]).focus();
        } else {
          tofocus[0].focus();
        }
      }
    },
    closestPreceding (el, selector) {
      let $result = window.$();
      const $target = window.$(el);

      if ($target.is(selector)) {
        return $target;
      }

      // 1. Walk backwards through preceding siblings and their descendants
      $target.prevAll().each(function () {
        const $sib = window.$(this);

        // Check the sibling itself
        if ($sib.is(selector)) {
          $result = $sib;
          return false; // break
        }

        // Check its descendants — last in DOM order = closest to $target
        const $found = $sib.find(selector);
        if ($found.length) {
          $result = $found.last();
          return false; // break
        }
      });

      // 2. If nothing found among siblings, climb to the parent and repeat
      if (!$result.length) {
        const $parent = $target.parent();
        if ($parent.length && !$parent.is('body')) {
          $result = this.closestPreceding($parent, selector);
        }
      }

      return $result;
    }
  }
};
</script>

<style>
.scoreresult {
  padding: 8px 16px;
  margin-bottom: 16px;
}
.scoreresult.correct {
  background-color: #f3fff3;
  border-top: 2px solid #9f9;
}
.scoreresult.incorrect {
  background-color: #fff3f3;
  border-top: 2px solid #f99;
}
.scoreresult.partial {
  background-color: #fff9dd;
  border-top: 2px solid #fa3;
}
.scoreresult.neutral {
  background-color: #f3f3f3;
  border-top: 2px solid #ddd;
}
</style>
