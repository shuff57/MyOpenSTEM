// A small teacher-assigned weight can put a partial figure score very
// close to either endpoint. Classify the fraction before rounding points.
export function scoreStatus (question, raw) {
  if (question.exact_completion === true) {
    return raw >= 1 ? 'correct' : raw > 0 ? 'partial' : 'incorrect';
  }
  return raw > 0.99 ? 'correct' : raw < 0.01 ? 'incorrect' : 'partial';
}

// A weighted figure can earn 200/201 or 1/301 of a point. The
// gradebook keeps two decimals, but the figure is still incomplete.
export function roundedFigurePercent (question) {
  const { rawscore, score, points_possible: possible } = question;
  const rounded = question.exact_completion === true && Number.isFinite(rawscore) &&
    rawscore > 0 && rawscore < 1 && Number(possible) > 0 &&
    (score === 0 || score === Number(possible)) &&
    // The recorded fraction is rounded to four places and points to two.
    Math.abs(rawscore * possible - score) <= 0.005 + 0.00005 * possible;
  return rounded ? Math.round(rawscore * 10000) / 100 : null;
}
