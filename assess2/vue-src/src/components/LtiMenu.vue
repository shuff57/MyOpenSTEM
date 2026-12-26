<template>
  <menu-button
    :options = "LtiOptions"
    position = "right"
    nobutton = "true"
    noarrow = "true"
    searchby = "label"
    id="ltimenubutton"
    :header = "$t('lti-more')"
  >
    <template v-slot:button>
      <span class="stem-item-options" aria-hidden="true">⋯</span>
      <span class="sr-only">{{ $t('lti-more') }}</span>
    </template>
  </menu-button>
</template>

<script>
import MenuButton from '@/components/widgets/MenuButton.vue';
import { store, actions } from '@/basicstore';
import { submitInMenu } from '@/mixins/submitInMenu';

/*
 Dropdown menu for LTI users
 Needs to show:
  x Link to set userprefs
    GB_show('"._('User Preferences')."','$imasroot/admin/ltiuserprefs.php?cid=$cid&greybox=true',800,'auto')
    Need to figure a better way to enact changes
  x Link to messages, when settings allow
    x Need to generate 'lti_showmsg' in loadassess
      $coursemsgset < 4 && msgtoinstr enabled
    x Need to genereate 'lti_msgcnt' in loadassess, maybe on load/score question too?
  Link to view scored when in review mode
    When in practice and ['prev_attempts'].length > 0
  Link to redeem latepass
    ref ainfo['can_use_latepass']
 */
export default {
  name: 'LtiMenu',
  components: {
    MenuButton
  },
  computed: {
    LtiOptions () {
      const out = [];
      if (store.inProgress && !store.inPrintView && submitInMenu()) {
        // off at the same moments as the header's button that it stands in for
        const disabled = (store.inTransit && !store.autoSaving) || store.submittingQns.length > 0;
        if (store.assessInfo.submitby === 'by_question') {
          out.push({ label: this.$t('header-see_all'), disabled, onclick: () => actions.gotoSummary() });
        } else if (!store.turnInBelow) {
          out.push({ label: this.$t('header-turn_in_early'), disabled, onclick: () => actions.submitAssessment() });
        }
      }
      if (store.detailsQn !== null) {
        out.push({ label: this.$t('header-tries_points'), onclick: () => { store.showDetails = true; } });
      }
      out.push({
        label: this.$t(store.enableMQ ? 'header-disable_mq' : 'header-enable_mq'),
        onclick: () => (store.enableMQ ? actions.disableMQ() : actions.enableMQ())
      });
      if (store.assessInfo.noprint !== 1) {
        out.push({
          label: this.$t('print-print_version'),
          link: window.location.pathname + window.location.search + '#/print',
          target: '_blank'
        });
      }
      out.push({
        label: this.$t('lti-userprefs'),
        onclick: () => {
          window.GB_show(
            this.$t('lti-userprefs'),
            store.APIbase + '../admin/ltiuserprefs.php?cid=' + store.cid + '&greybox=true',
            800, 'auto', true, 0, 0,
            { label: 'Update Info', func: 'doSubmit' }
          );
        }
      });
      /*
      Moved to separate msgs icon
      if (store.assessInfo['lti_showmsg']) {
        out.push({
          label: this.$t('lti-msgs', {n: store.assessInfo}['lti_msgcnt']),
          link: store.APIbase + '../msgs/msglist.php?cid=' + store.cid,
          target: '_self'
        });
      } */
      // view scored assessment link
      if (store.assessInfo.in_practice &&
          store.assessInfo.prev_attempts.length > 0
      ) {
        out.push({
          label: this.$t('closed-view_scored'),
          link: store.APIbase + 'gbviewassess.php?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + store.uid,
          target: '_self'
        });
      }
      if (store.assessInfo.can_use_latepass) {
        out.push({
          label: this.$t('lti-use_latepass'),
          link: store.APIbase + '../course/redeemlatepass.php?cid=' + store.cid + '&aid=' + store.aid,
          target: '_self'
        });
      }
      return out;
    }
  }
};
</script>
