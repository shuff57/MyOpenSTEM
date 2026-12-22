// True while a question waits for the teacher: an answer that only a person can score, with no score or
// comment on it yet. The same rule as stemUngraded in includes/stemprogress.php.
export function needsGrade (qdata) {
  // a single-score question keeps one number as its override, which the parts don't reflect
  if (!qdata || !qdata.parts || qdata.feedback || typeof qdata.scoreoverride === 'number') {
    return false;
  }
  return qdata.parts.some(part => part && part.req_manual === true);
}
