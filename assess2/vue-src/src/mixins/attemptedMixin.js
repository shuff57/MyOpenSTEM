import { store } from '@/basicstore';

export const attemptedMixin = {
  computed: {
    qsAttempted () {
      const qAttempted = [];
      for (const i in store.assessInfo.questions) {
        qAttempted[i] = 0;
        if (store.assessInfo.submitby === 'by_assessment' &&
          store.assessInfo.questions[i].tries_max === 1 &&
          store.assessInfo.questions[i].hasOwnProperty('parts_entered') &&
          store.assessInfo.questions[i].hasOwnProperty('answeights')
        ) {
          // a choice counts as soon as it is picked, before the save comes back
          const entered = new Set(store.assessInfo.questions[i].parts_entered);
          for (const pn of store.autosaveQueue[i] || []) {
            entered.add(pn);
          }
          entered.delete('sw'); // shown work is not an answer
          if (entered.size >= store.assessInfo.questions[i].answeights.length) {
            qAttempted[i] = 1;
          } else if (entered.size > 0) {
            qAttempted[i] = 0.5;
          }
        } else if (store.assessInfo.questions[i].try > 0) {
          qAttempted[i] = 1;
        }
      }
      return qAttempted;
    }
  }
};
