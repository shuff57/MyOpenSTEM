<template>
  <div id="assess-header" :class="{'assess-header': true, 'headerpane': true, 'practice': ainfo.in_practice, 'one-line': skip}"
    role="region" :aria-label="$t('regions-aheader')"
  >
    <a v-if="skip && exitUrl" class="assess-back" :href="exitUrl" @click="leave" :aria-label="$t('assessment-back_to_course')">
      <icons name="left" size="medium" color="currentColor" alt="" />
      <span class="assess-back-word" aria-hidden="true">{{ $t('assessment-back') }}</span>
    </a>
    <div class="assess-header-title" style="flex-grow: 1">
      <h1>{{ ainfo.name }}</h1>
      <div class="assess-header-status">
        <span v-if="isDrill" class="subdued">
          {{ drillsCompletedLabel }}
        </span> <span
          v-if="scoreShown"
          :class="{practicenotice: ainfo.in_practice, 'med-left':isDrill}"
        >
          {{ curScorePoints }}
        </span> <span v-if="!isDrill" class="med-left subdued">
          {{ standing.said }}<template v-if="standing.again">{{ standing.between }}<span class="again-says"><span class="again-dot" aria-hidden="true"></span>{{ standing.again }}</span></template>
        </span>
      </div>
      <span
        v-if="showProgress && $root.usePaperTheme"
        class="assess-progress"
        role="progressbar"
        aria-valuemin="0"
        :aria-valuemax="progressMax"
        :aria-valuenow="progressValue"
        :aria-valuetext="progressLabel"
        :aria-label="progressLabel"
      >
        <span :style="{ width: progressPercent + '%' }"></span>
        <!-- tried, and still to be put right: lighter, after what is done -->
        <span v-if="triedPercent > 0" class="assess-progress-tried" :style="{ width: triedPercent + '%' }"></span>
      </span>
    </div>

    <timer v-if="ainfo.timelimit > 0"
      class="assess-header-timer"
      :total="ainfo.timelimit"
      :end="ainfo.timelimit_local_expires"
      :grace="ainfo.timelimit_local_grace">
    </timer>

    <div class="flexgroup assess-header-actions">
      <span
        v-if = "saveStatus > 0 && saysSaved"
        v-show = "saveStatusMsg !== ''"
        class = "save-status"
        aria-live = "polite"
        aria-atomic = "true"
      >
        {{ saveStatusMsg }}
      </span>
      <button
        v-if = "saveStatus === 3 && saveFailed && saysSaved"
        class = "secondary"
        @click = "handleSaveWork"
        :disabled = "!canSubmit"
      >
        {{ $t('header-work_save') }}
      </button>
      <button
        v-if = "assessSubmitLabel !== '' && !submitInMenu"
        :class="{ primary: primarySubmit, secondary: !primarySubmit }"
        @click="handleSubmit"
        :disabled = "!canSubmit"
      >
        {{ assessSubmitLabel }}
      </button>
    </div>

    <div class="assess-header assess-header-tools">
      <dropdown
        v-if="ainfo.resources.length > 0"
        id="resource-dropdown"
        :tip = "$t('header-resources_header')"
        :label = "$t('header-resources_header')"
      >
        <template v-slot:button>
          <icons name="file" size="medium"/>
        </template>
        <resource-pane />
      </dropdown>

      <badged-icon
        v-if="ainfo.is_lti && ainfo.lti_showmsg"
        :link="msglink"
        icon = "message"
        label = "lti-msgs"
        :cnt = "ainfo.lti_msgcnt"
      />
      <badged-icon
        v-if="ainfo.is_lti && ainfo.help_features.forum > 0"
        :link="forumlink"
        icon = "forum"
        label = "lti-forum"
        :cnt = "ainfo.lti_forumcnt"
      />
      <lti-menu />
    </div>

  </div>
</template>

<script>
import Timer from '@/components/Timer.vue';
// import MenuButton from '@/components/widgets/MenuButton.vue';
import Dropdown from '@/components/widgets/Dropdown.vue';
import ResourcePane from '@/components/ResourcePane.vue';
import Icons from '@/components/widgets/Icons.vue';
import LtiMenu from '@/components/LtiMenu.vue';
import BadgedIcon from '@/components/BadgedIcon.vue';

import { attemptedMixin } from '@/mixins/attemptedMixin';
import { store, actions } from '@/basicstore';
import { submitInMenu } from '@/mixins/submitInMenu';
import { mayLeave } from '@/mixins/mayLeave';

export default {
  name: 'AssessHeader',
  components: {
    Icons,
    LtiMenu,
    Dropdown,
    ResourcePane,
    Timer,
    BadgedIcon
  },
  data: function () {
    return {
      store: store,
      resourceMenuShowing: false,
      hasSaved: false
    };
  },
  mixins: [attemptedMixin],
  watch: {
    saveStatus (now) {
      if (now === 1) {
        this.hasSaved = true;
      }
    }
  },
  computed: {
    ainfo () {
      return store.assessInfo;
    },
    canSubmit () {
      return (!store.inTransit || store.autoSaving) && store.submittingQns.length === 0;
    },
    skip () {
      return this.ainfo.displaymethod === 'skip';
    },
    saysSaved () {
      // the line under an answer says whether that answer is saved; what is not saved elsewhere is said here
      const qn = this.$route.params.qn - 1;
      if (!this.skip || !this.ainfo.questions.hasOwnProperty(qn)) {
        return true;
      }
      if (store.saveFailed && store.autosaveQueue.hasOwnProperty(qn) && !store.submittingQns.includes(qn)) {
        return false; // and the button there saves everything
      }
      return store.saveFailed && (this.saveStatus === 3 || Object.keys(store.autosaveQueue).some(key => key !== String(qn)));
    },
    submitInMenu () {
      return this.skip && submitInMenu();
    },
    exitUrl () {
      return window.exiturl || '';
    },
    scoreShown () {
      // a score before a question is finished looks like a bad start
      return !this.skip || this.ainfo.in_practice || (this.ainfo.show_scores_during &&
        (this.ainfo.submitby === 'by_question' ? this.progressValue > 0 : this.ainfo.questions.some(q => q.try > 0 || q.gbscore > 0)));
    },
    primarySubmit () {
      // primary if by_assessment and all questions loaded
      return ((this.ainfo.submitby === 'by_assessment' &&
        Object.keys(store.initValues).length === this.ainfo.questions.length) ||
        (this.ainfo.submitby === 'by_question' &&
        this.qAttempted === this.ainfo.questions.length)
      );
    },
    curScorePoints () {
      let pointsPossible = 0;
      let pointsEarned = 0;
      for (const i in this.ainfo.questions) {
        if (this.ainfo.questions[i].extracredit === 0) {
          pointsPossible += this.ainfo.questions[i].points_possible * 1;
        }
        if (this.ainfo.show_scores_during) {
          if (this.ainfo.questions[i].hasOwnProperty('gbscore')) {
            pointsEarned += this.ainfo.questions[i].gbscore * 1;
          }
        }
      }
      pointsEarned = Math.round(pointsEarned * 1000) / 1000;
      pointsPossible = Math.round(pointsPossible * 1000) / 1000;
      const score = this.$score(pointsEarned, pointsPossible);
      if (this.ainfo.in_practice) {
        return this.$t('header-practicescore', { pts: pointsEarned, poss: pointsPossible, score });
      } else if (this.ainfo.show_scores_during) {
        return this.$t('header-score', { pts: pointsEarned, poss: pointsPossible, score });
      } else {
        return this.$t('header-possible', {n: pointsPossible});
      }
    },
    qAttempted () {
      let qAttempted = 0;
      for (let i = 0; i < this.qsAttempted.length; i++) {
        if (this.qsAttempted[i] === 1) {
          qAttempted++;
        }
      }
      return qAttempted;
    },
    again () {
      return this.toRetry > 0 ? this.$t('header-to_retry', { n: this.toRetry }) : '';
    },
    answered () {
      return {
        said: this.$t('header-answered', { n: this.qAttempted, tot: this.ainfo.questions.length }),
        between: ', ',
        again: this.again
      };
    },
    standing () {
      if (!this.skip) {
        return this.answered;
      }
      // homework counts what is right or out of tries, as its bar does, and a quiz what is answered
      const tot = this.ainfo.questions.length;
      if (this.ainfo.submitby === 'by_assessment') {
        return {
          said: this.qAttempted === tot && !store.turnInBelow // the bar with "Turn in" says it there
            ? this.$t('header-ready_to_turn_in', { tot })
            : this.$t('header-n_answered', { n: this.qAttempted, tot })
        };
      }
      if (!this.ainfo.show_scores_during ||
        this.ainfo.questions.some(q => q.parts && Object.values(q.parts).some(part => part.req_manual))
      ) {
        return this.answered;
      }
      return { said: this.$t('header-n_done', { n: this.progressValue, tot }), between: ' · ', again: this.again };
    },
    toRetry () {
      // answered, marked not right, and still open
      if (!this.ainfo.show_scores_during || this.ainfo.submitby !== 'by_question') {
        return 0;
      }
      return this.ainfo.questions.filter((q, i) => this.qsAttempted[i] === 1 && q.canretry_primary &&
        !(q.withdrawn > 0) && q.hasOwnProperty('rawscore') && q.rawscore < 0.999 &&
        !(q.gbscore * 1 >= q.points_possible * 1 - 0.001) &&
        !(q.parts && Object.values(q.parts).some(part => part.req_manual))
      ).length;
    },
    showProgress () {
      return (this.ainfo.displaymethod !== 'livepoll' &&
        this.ainfo.questions.length > 0);
    },
    progressValue () {
      return this.isDrill ? this.drillsCompleted : this.qAttempted - this.toRetry;
    },
    progressMax () {
      return this.ainfo.questions.length;
    },
    progressPercent () {
      if (this.progressMax <= 0) {
        return 0;
      }
      return Math.min(100, Math.round(100 * this.progressValue / this.progressMax));
    },
    triedPercent () {
      // the two together never pass the end of the bar
      return this.isDrill || this.progressMax <= 0 ? 0
        : Math.min(100 - this.progressPercent, Math.round(100 * this.toRetry / this.progressMax));
    },
    progressLabel () {
      const { said, between, again } = this.standing;
      return this.isDrill ? this.drillsCompletedLabel : again ? said + between + again : said;
    },
    isDrill () {
      return this.ainfo.displaymethod === 'drill';
    },
    drillsCompleted () {
      // count of questions with at least 1 completed drill run. Drillresults
      // is never cleared on restart, so this count doesn't drop when a
      // student retries a drill they'd already completed.
      let cnt = 0;
      for (const i in this.ainfo.questions) {
        if (this.ainfo.questions[i].drillresults &&
          this.ainfo.questions[i].drillresults.length > 0
        ) {
          for (let j=0; j<this.ainfo.questions[i].drillresults.length; j++) {
            if (this.ainfo.questions[i].drillresults[j].correct > 0) {
              cnt++;
              break;
            }
          }
        }
      }
      return cnt;
    },
    drillsCompletedLabel () {
      return this.$t('header-drills_completed', { n: this.drillsCompleted, tot: this.ainfo.questions.length });
    },
    assessSubmitLabel () {
      if (this.ainfo.submitby === 'by_assessment') {
        return this.$t('header-assess_submit');
      } else if (this.hasShowWorkAfter && !this.ainfo.in_practice) {
        return this.$t('work-add');
      } else if (this.ainfo.showscores === 'during') {
        return this.$t('header-review_progress');
      } else {
        return '';
      }
    },
    saveStatus () {
      // returns 0 if nothing to display, 1 if saving, 2 if saved, 3 if ready to save
      // if (this.ainfo.submitby === 'by_assessment') {
      // a change waiting its few seconds to be saved is already being saved, to whoever reads this
      if (store.autoSaving || store.submittingQns.length > 0 ||
        (Object.keys(store.autosaveQueue).length > 0 && !store.saveFailed)
      ) {
        return 1;
      } else if (Object.keys(store.autosaveQueue).length === 0 &&
        !store.somethingDirty
      ) {
        return 2;
      } else {
        return 3;
      }
      // } else {
      //  return 0;
      // }
    },
    saveFailed () {
      return store.saveFailed;
    },
    saveStatusMsg () {
      if (Object.keys(store.unreadable).length > 0 && this.saveStatus !== 3 && store.submittingQns.length === 0) {
        // the answer on screen cannot be read yet, so neither "Saving" nor "Progress saved" would be fair
        return this.$t('header-work_unsaved');
      } else if (this.saveStatus === 1) {
        return this.$t('header-work_saving');
      } else if (this.saveStatus === 2) {
        // before the first answer there is nothing to have saved
        return this.hasSaved || this.qAttempted > 0 ? this.$t('header-work_saved') : '';
      } else if (this.saveStatus === 3) {
        // Removed for now. This has the potential to be really annoying
        // and I don't think it's technically required
        // return this.$t('header-work_save_avail');
        // waiting a few seconds for the autosave; still typing says nothing yet
        if (store.saveFailed) {
          return this.$t('header-work_unsaved');
        }
        return '';
      } else {
        return '';
      }
    },
    hasShowWorkAfter () {
      let hasShowWorkAfter = false;
      if (store.assessInfo.hasOwnProperty('showwork_cutoff_in') && store.assessInfo.showwork_cutoff_in < 0) {
        return false;
      }
      for (let k = 0; k < store.assessInfo.questions.length; k++) {
        if (store.assessInfo.questions[k].showwork & 2) {
          hasShowWorkAfter = true;
          break;
        }
      }
      if ((store.assessInfo.singleshowwork & 8) &&  // single showwork after
          (store.assessInfo.singleshowwork & 2)) {
          hasShowWorkAfter = true;
      }
      return hasShowWorkAfter;
    },
    msglink () {
      return store.APIbase + '../msgs/msglist.php?cid=' + store.cid;
    },
    forumlink () {
      return store.APIbase + '../forums/thread.php?cid=' + store.cid + '&forum= ' + this.ainfo.help_features.forum;
    }
  },
  methods: {
    leave (event) {
      if (!mayLeave(event.currentTarget.href)) {
        event.preventDefault();
      }
    },
    handleSubmit () {
      if (this.ainfo.submitby === 'by_assessment') {
        actions.submitAssessment();
      } else {
        actions.gotoSummary();
      }
    },
    handleSaveWork () {
      if (Object.keys(store.autosaveQueue).length === 0) {
        // nothing to save, so fake it
        store.autoSaving = true;
        setTimeout(() => { store.autoSaving = false; store.somethingDirty = false; }, 300);
      } else {
        actions.submitAutosave();
      }
    }
  }
};
</script>

<style>
.assess-header {
  display: flex;
  flex-flow: row wrap;
  /*justify-content: space-between;*/
  align-items: center;
}
.assess-header.practice {
  border-top: 2px solid #900;
  border-bottom: 2px solid #900;
}
.assess-header > * {
  margin-right: 10px;
}
.assess-header > *:last-child {
  margin-right: 0;
}
.assess-header h1 {
  margin: .4em 0 .2em;
}

.practicenotice {
  color: #C00;
  font-style: italic;
}

/* FROM  https://scottaohara.github.io/a11y_styled_form_controls/src/toggle-button-switch/*/

.switch-toggle2__ui {
  margin-left: 2px;
  display: inline-block;
  position: relative;
  width: 27px;
  height: 16px;
  border: 1px solid #444;
  background-color: #f99;
  border-radius: 4px;
}
.switch-toggle[aria-checked="true"] .switch-toggle2__ui {
  background-color: #9f9
}
.switch-toggle2__ui:after {
  border-radius: 4px;
  height: 12px;
  font-size: 10px;
  border: 1px solid #444;
  position: absolute;
  content: "Off";
  color: #600;
  left: 0;
  background-color: #fff;
  vertical-align: -50%;
  line-height: 10px;
  padding: 1px 2px;
}
.switch-toggle[aria-checked="true"] .switch-toggle2__ui:after {
  content: "On";
  color: #040;
  right: 0;
  left: auto;
}

.switch-toggle {
  display: inline-block;
  position: relative;
  padding-right: 0px;
  padding-left: 4px;
}

/* negate 'flash' of text color when pressing a button in some browsers */
.switch-toggle:active {
  color: inherit;
}

.switch-toggle__ui {
  position: relative;
  display: inline-block;
  width: 2em;
  height: 1em;
}
/* using the before/after pseudo elements of the span to create the "switch" */
.switch-toggle__ui:before,
.switch-toggle__ui:after {
  border: 1px solid #565656;
  content: "";
  position: absolute;
  top: 0;
}

/* styling specific to the knob of the switch */
.switch-toggle__ui:after {
  background: #fff;
  border-radius: 100%;
  height: 1em;
  right: .75em;
  transition: right .1s ease-in-out;
  width: 1em;
  box-shadow: 1px 2px 2px 0px rgba(0,0,0,0.25);
}

/* styling specific to the knob "container" */
.switch-toggle__ui:before {
  background: #baa;
  border-radius: 1em;
  height: .5em;
  top: .25em;
  right: 0em;
  transition: background .1s ease-in-out;
  width: 1.75em;
}

.switch-toggle span {
  pointer-events: none;
}

/* change the position of the knob to indicate it has been checked*/
.switch-toggle[aria-checked="true"] .switch-toggle__ui:after {
  right: 0em;
}

/* update the color of the "container" to further visually indicate state */
.switch-toggle[aria-checked="true"] .switch-toggle__ui:before {
  background: var(--stem-action, #274c73);
}
.switch-toggle[aria-checked="true"] .switch-toggle__ui:after {
  background: var(--stem-action, #274c73);
}

/* the breadcrumb is the way back, except on a phone while a question is open */
.assess-back {
  display: none;
}

/* On narrow screens the title, progress, timer, submit controls, and tool
   icons would otherwise interleave as they wrap. Stack them in a clear order:
   title and progress, then timer and actions, then the tool icons. */
@media only screen and (max-width: 700px) {
  #assess-header {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    column-gap: 12px;
    row-gap: 6px;
    align-items: center;
  }
  #assess-header > * {
    margin-right: 0;
  }
  #assess-header .assess-header-title {
    grid-column: 1 / -1;
    min-width: 0;
  }
  body:not(.stem-paper-shell) #assess-header h1 {
    margin: .1em 0 .2em;
    font-size: 1.2em;
    line-height: 1.3;
    overflow-wrap: break-word;
  }
  #assess-header .assess-header-status {
    display: flex;
    flex-flow: row wrap;
    align-items: baseline;
    gap: 2px 14px;
    font-size: .95em;
  }
  #assess-header .assess-header-status .med-left {
    margin-left: 0;
  }
  #assess-header .assess-header-timer {
    grid-column: 1;
    grid-row: 2;
    justify-self: start;
  }
  #assess-header .assess-header-actions {
    grid-column: 2;
    grid-row: 2;
    justify-content: flex-end;
    min-width: 0;
  }
  #assess-header .assess-header-tools {
    grid-column: 1 / -1;
    grid-row: 3;
    justify-content: flex-start;
    padding-top: 4px;
    border-top: 1px solid #eee;
  }
}
</style>
