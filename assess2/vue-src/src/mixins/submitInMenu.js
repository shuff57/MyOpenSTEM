import { store } from '@/basicstore';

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
  const after = info.questions.some(q => q.showwork & 2) || ((info.singleshowwork & 8) && (info.singleshowwork & 2));
  return info.submitby === 'by_assessment' ? !during : info.showscores === 'during' && (!after || info.in_practice);
}
