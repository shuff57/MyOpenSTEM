// The AI check of one part that the teacher has not decided yet, or null. Only
// teachers are sent these notes.
export function pendingCheck (qdata, pn) {
  return (qdata?.ai_checks || []).find(check => check.part === Number(pn) && check.pending) || null;
}

// True while one part waits for the teacher: hand grading, or an undecided AI check.
export function partWaiting (qdata, pn) {
  return qdata?.parts?.[pn]?.req_manual === true || pendingCheck(qdata, pn) !== null;
}

// True while a question waits for the teacher: an answer that only a person can score, with no score
// on it yet. A comment is not a score. The same rule as stemUngraded in includes/stemprogress.php.
export function needsGrade (qdata) {
  // an AI check stays undecided until a score is saved
  if ((qdata?.ai_checks || []).some(check => check.pending)) {
    return true;
  }
  // a single-score question keeps one number as its override, which the parts don't reflect
  if (!qdata || !qdata.parts || typeof qdata.scoreoverride === 'number') {
    return false;
  }
  return qdata.parts.some(part => part && part.req_manual === true);
}
