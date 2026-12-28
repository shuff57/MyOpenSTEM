<template>
  <div id="skip-question-header">
    <div class="flexrow wrap" style="flex-grow: 1">
      <div id="skip-question-select"
        role="navigation" :aria-label="$t('regions-qnav')"
      >
          <ol v-if="useSteps" class="qsteps" :class="{ sending: held }">
            <li v-for="option in navOptions" :key="option.dispqn" :title="stepMark(option) ? $t(STEP_WORDS[stepMark(option)] || 'icons-' + stepMark(option)) : null">
              <router-link
                :to="option.internallink"
                class="qstep"
                :class="{ 'qstep-answered': stepMark(option) === 'answered' }"
                :aria-current="option.dispqn === dispqn ? 'step' : null"
                :aria-disabled="held ? 'true' : null"
                @click.capture="holdWhileSending"
              >
                <span class="sr-only">{{ stepName(option) }}</span>
                <span aria-hidden="true">{{ option.dispqn === 0 ? 'i' : option.dispqn }}</span>
                <span v-if="stepMark(option) === 'again'" class="qstep-mark qstep-again" aria-hidden="true"></span>
                <span v-else-if="stepMark(option) === 'answered'" class="qstep-mark qstep-written" aria-hidden="true"></span>
                <icons v-else-if="STEP_ICONS[stepMark(option)]" :name="STEP_ICONS[stepMark(option)]" color="currentColor" alt="" class="qstep-mark" :class="'qstep-' + stepMark(option)" />
                <span v-if="stepMark(option)" class="sr-only">{{ $t(STEP_WORDS[stepMark(option)] || 'icons-' + stepMark(option)) }}</span>
              </router-link>
            </li>
          </ol>
          <menu-button id="qnav"
            v-else
            :options = "navOptions"
            :selected = "curOption"
            @change = "changeQuestion"
            searchby = "dispqn"
          >
            <template v-slot="{ option, selected }">
              <skip-question-list-item
                :showretry="anyHaveRetry"
                :showretake="anyHaveRetake"
                :option="option"
                :selected="selected"
              />
            </template>
          </menu-button>

          <router-link
            :to="'/skip/'+ (dispqn-1)"
            v-if = "showNextPrev && !useSteps"
            custom
            v-slot="{ navigate }"
          >
            <button
              type="button"
              @click="navigate"
              @keypress.enter="navigate"
              role="link"
              :disabled="qn <= firstPage"
              class="secondarybtn"
              id="qprev"
              :aria-label="$t('previous')"
              :title="$t('previous')"
            >
              <icons name="left"/>
            </button>
          </router-link>
          <router-link
            :to="'/skip/' + (dispqn+1)"
            v-if = "showNextPrev && !useSteps"
            custom
            v-slot="{ navigate }"
          >
            <button
              type="button"
              @click="navigate"
              @keypress.enter="navigate"
              role="link"
              :disabled="qn>=lastPage"
              class="secondarybtn"
              id="qnext"
              :aria-label="$t('next')"
              :title="$t('next')"
            >
              <icons name="right" />
            </button>
          </router-link>
        </div>
    </div>
    <question-header-icons
      v-if = "curQData !== null && !useSteps"
      :showscore = "showScore"
      :curQData = "curQData"
      :qn = "qn"
      :showretry = "true"
      :tries-below = "true"
    />
  </div>
</template>

<script>
import QuestionHeaderIcons from '@/components/QuestionHeaderIcons.vue';
import MenuButton from '@/components/widgets/MenuButton.vue';
import SkipQuestionListItem from '@/components/SkipQuestionListItem.vue';
import Icons from '@/components/widgets/Icons.vue';
import { attemptedMixin } from '@/mixins/attemptedMixin';
import { store } from '@/basicstore';

export default {
  name: 'SkipQuestionHeader',
  props: ['qn'],
  components: {
    QuestionHeaderIcons,
    Icons,
    MenuButton,
    SkipQuestionListItem
  },
  mixins: [attemptedMixin],
  data: function () {
    return {
      // on a number button a mark is small and quiet; the question itself says right or wrong in colour. The tick is
      // for a right answer only; one with no right or wrong to show fills its button and has a dot in the lower corner
      STEP_ICONS: { correct: 'tick', incorrect: 'cross', partial: 'partial', partattempted: 'partattempted', waiting: 'timer' },
      STEP_WORDS: { answered: 'qdetails-answered', waiting: 'qdetails-awaiting_grade', again: 'question-try_again' }
    };
  },
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    curQData () {
      if (!store.assessInfo.questions.hasOwnProperty(this.qn)) {
        return null;
      }
      return store.assessInfo.questions[this.qn];
    },
    held () {
      // as with "Skip for now": until the page says that the connection is slow
      return store.submittingQns.length > 0 && !store.slowReply;
    },
    dispqn () {
      return parseInt(this.qn) + 1;
    },
    hasIntro () {
      return (store.assessInfo.intro !== '' || 
        store.assessInfo.resources.length > 0 ||
        !!store.assessInfo?.feedback
      );
    },
    navOptions () {
      var out = [];
      if (this.hasIntro) {
        out.push({
          internallink: '/skip/0',
          dispqn: 0,
          withdrawn: 0
        });
      }
      for (const qn in store.assessInfo.questions) {
        const dispqn = parseInt(qn) + 1;
        const thisoption = {
          internallink: '/skip/' + dispqn,
          dispqn: dispqn
        };
        for (const i in store.assessInfo.questions[qn]) {
          thisoption[i] = store.assessInfo.questions[qn][i];
        }
        if (thisoption.status === 'unattempted') {
          if (this.qsAttempted[qn] === 1) {
            thisoption.status = 'attempted';
          } else if (this.qsAttempted[qn] > 0) {
            thisoption.status = 'partattempted';
          }
        }
        out.push(thisoption);
      }
      if (this.showSingleShowwork) {
        const dispqn = store.assessInfo.questions.length + 1;
        out.push({
          dispqn: dispqn,
          internallink: '/skip/' + dispqn,
          withdrawn: 0,
          title: this.$t('work-add'),
        });
      }
      return out;
    },
    showScore () {
      if (this.qn > -1) {
        return store.assessInfo.questions[this.qn].hasOwnProperty('gbscore');
      } else {
        return false;
      }
    },
    anyHaveRetry () {
      for (const qn in store.assessInfo.questions) {
        if (store.assessInfo.questions[qn].canretry) {
          return true;
        }
      }
      return false;
    },
    anyHaveRetake () {
      for (const qn in store.assessInfo.questions) {
        if (store.assessInfo.questions[qn].regens_remaining) {
          return true;
        }
      }
      return false;
    },
    curOption () {
      if (this.hasIntro) {
        return this.dispqn;
      } else {
        return this.dispqn - 1;
      }
    },
    useSteps () {
      return !this.showSingleShowwork && this.navOptions.length <= 12 && !this.anyHaveRetake &&
        !this.navOptions.some(option => option.withdrawn > 0 || option.extracredit);
    },
    detailsQn () {
      // with numbers to press, the three-dot menu has the tries and points of the question
      return this.useSteps && this.curQData !== null ? this.qn : null;
    },
    showNextPrev () {
      return (Object.keys(this.navOptions).length > 1);
    },
    firstPage () {
      return Math.min(...this.navOptions.map(obj => obj.dispqn)) - 1;
    },
    lastPage () {
      return Math.max(...this.navOptions.map(obj => obj.dispqn)) - 1;
    },
    showSingleShowwork () {
      return ((store.assessInfo.singleshowwork & 8) &&  // single showwork
              (store.assessInfo.singleshowwork & 1));   // during
    }
  },
  methods: {
    holdWhileSending (event) {
      if (this.held) {
        event.preventDefault();
        event.stopPropagation();
      }
    },
    stepMark (option) {
      // the same marks as the list, and none on a question not yet touched
      if (!option.status || option.status === 'unattempted') {
        return '';
      }
      const manual = Boolean(option.parts?.some(part => part.req_manual));
      if (manual && option.status !== 'partattempted') {
        return 'waiting'; // handed in for the teacher to score, with no part still to be tried
      }
      if (option.status === 'attempted') {
        return 'answered';
      }
      // not right, and still open: the header counts these as "to try again"
      return ['incorrect', 'partial'].includes(option.status) && option.canretry_primary ? 'again' : option.status;
    },
    stepName (option) {
      return option.dispqn === 0 ? this.$t('intro') : this.$t('question_n', { n: option.dispqn });
    },
    changeQuestion (newqn) {
      // this.$router.push({ path: '/skip/' + newqn});
    }
  },
  watch: {
    detailsQn: {
      handler (now) {
        store.detailsQn = now;
      },
      immediate: true
    }
  },
  unmounted () {
    store.detailsQn = null;
    store.showDetails = false;
  }
};
</script>

<style>
#skip-question-header {
  display: flex;
  flex-flow: row wrap;
  justify-content: space-between;
  align-items: center;
  border-bottom: 1px solid #ccc;
  padding: 0;
}
#skip-question-header > * {
  margin: 4px 0;
}
#skip-question-select {
  display: flex;
  flex-flow: row nowrap;
  align-items: stretch;
}
.qsteps {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  list-style: none;
  margin: 0;
  padding: 0;
}
#app .qsteps .qstep {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  min-width: 44px;
  height: 44px;
  padding: 0 6px;
  border: 1px solid var(--stem-control-border, #8a857a);
  border-radius: 6px;
  color: inherit;
  text-decoration: none;
}
#app .qsteps .qstep[aria-current="step"] {
  border: 2px solid var(--stem-action, #274c73);
  font-weight: bold;
}
.qstep-mark {
  color: var(--stem-action, #274c73);
}
.qstep-incorrect {
  color: var(--stem-danger, #a32121);
}
/* answered, with no right or wrong to show */
#app .qsteps .qstep.qstep-answered {
  box-shadow: inset 0 -5px currentColor;
}
#app.assess-player .qsteps .qstep.qstep-answered {
  border-color: var(--stem-action);
  background: var(--stem-tint-pressed);
  box-shadow: none;
}
/* not right yet, and still open */
.qstep .qstep-again {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--stem-warm, #a24b23);
}
/* in the corner, so the number stays in the middle */
.qstep .qstep-mark {
  position: absolute;
  top: 3px;
  right: 3px;
  line-height: 0;
}
.qstep .qstep-mark svg {
  width: 13px;
  height: 13px;
  margin: 0;
  stroke-width: 3;
}
/* answered, and nobody has said yet whether it is right: a dot in the lower corner, away from where the other marks are */
.qstep .qstep-written {
  top: auto;
  bottom: 4px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: currentColor;
}
@media (forced-colors: active) {
  .qstep :is(.qstep-again, .qstep-written) {
    forced-color-adjust: none;
    background: LinkText;
  }
}
#app .qsteps.sending .qstep {
  opacity: .5;
  cursor: default;
}
.bigicon {
  font-size: 130%;
}

#skip-question-select #qprev, #skip-question-select #qnext {
  margin: 0;
}
#qprev, #qnext {
  padding: 0px 8px;
}
#qprev, #skip-question-select #qprev {
  border-top-right-radius: 0;
  border-bottom-right-radius: 0;
  margin-left: 8px;
}
#qnext {
  border-top-left-radius: 0;
  border-bottom-left-radius: 0;
}
#skip-question-select #qnext {
  margin-right: 12px;
}
.headericons > * {
  margin-left: 8px;
}

</style>
