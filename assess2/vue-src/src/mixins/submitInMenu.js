import { store } from '@/basicstore';

/** Whether there is work to add once the questions are done. */
export function workAfter (info) {
  return info.questions.some(q => q.showwork & 2) || Boolean((info.singleshowwork & 8) && (info.singleshowwork & 2));
}

/**
 * One question at a time, the header's button moves into the three-dot menu: turning a quiz in stands under the
 * question once all are answered, and "See all questions" is only a look. It stays in the header where there is
 * work to add, which has no other way in.
 */
export function submitInMenu () {
  const info = store.assessInfo;
  if (info.displaymethod !== 'skip') {
    return false;
  }
  const during = (info.singleshowwork & 8) && (info.singleshowwork & 1);
  return info.submitby === 'by_assessment' ? !during : info.showscores === 'during' && (!workAfter(info) || info.in_practice);
}
