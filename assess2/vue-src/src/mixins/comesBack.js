import { store } from '@/basicstore';

/**
 * Whether a right or wrong comes back at once when this question is sent, so that sending it is "checking" it.
 * A written answer is sent to the teacher.
 */
export function comesBack (question) {
  if (store.assessInfo.showscores !== 'during') {
    return false;
  }
  return store.assessInfo.submitby !== 'by_question' || (store.assessInfo.displaymethod !== 'livepoll' &&
    !Object.values(question.parts || {}).some((part) => part.req_manual) &&
    !/<textarea|type=["']?file/.test(question.html || ''));
}
