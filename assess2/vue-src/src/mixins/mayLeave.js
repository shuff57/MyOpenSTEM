import { store } from '@/basicstore';

/**
 * Whether a link may leave the page at once; if not, the student is asked first. It sends and saves nothing.
 */
export function mayLeave (href) {
  let body;
  if (store.assessInfo.submitby === 'by_assessment' && store.assessInfo.has_active_attempt) {
    body = 'unload-unsubmitted_assessment';
  } else if (!store.inProgress && Object.keys(store.work).length > 0) {
    body = 'unload-unsubmitted_work';
  } else {
    return true;
  }
  store.confirmObj = {
    body: body,
    action: () => {
      store.prewarned = true;
      window.location = href;
    }
  };
  return false;
}
