// A lightly weighted mark can put a partial score close to either endpoint.
// Only questions whose scorer opts in use exact completion.
export function creditStatus (qdata, raw) {
  if (qdata.exact_completion === true) {
    return Number(raw) === 1 ? 'correct' : raw <= 0 ? 'incorrect' : 'partial';
  }
  return raw > 0.99 ? 'correct' : raw < 0.01 ? 'incorrect' : 'partial';
}

export function firstOpenHomework (questions) {
  return questions.findIndex(q => !(q.withdrawn > 0 || (q.try > 0 && (!q.canretry_primary ||
    creditStatus(q, q.rawscore) === 'correct' || Object.values(q.parts || {}).some(part => part.req_manual)))));
}

/**
 * What a question's last score comes to: 'correct', 'incorrect', 'partial' or 'neutral' (nothing to say yet), and
 * which of its parts to go back to.
 */
export function scoreStatus (qdata, showScores) {
  let lasttried = -1;
  let firstincorrect = -2;
  let untried = 0;
  let partcount = 0;
  if (qdata.hasOwnProperty('parts')) {
    partcount = qdata.parts.length;
  }
  let statusgeneral;
  if (!showScores || !qdata.hasOwnProperty('parts') ||
    (qdata.parts.length === 1 && qdata.parts[0].req_manual)
  ) {
    statusgeneral = 'neutral';
  } else {
    let correct = 0;
    let incorrect = 0;
    let zeroweight = 0;
    let pending = 0;
    for (let i = 0; i < qdata.parts.length; i++) {
      if (parseFloat(qdata.answeights[i]) === 0) {
        zeroweight++;
      } else if (!qdata.parts[i].hasOwnProperty('rawscore')) {
        untried++;
      } else if (qdata.parts[i].req_manual) {
        lasttried = i;
        pending++;
      } else if (creditStatus(qdata, qdata.parts[i].rawscore) === 'correct') {
        lasttried = i;
        correct++;
      } else {
        lasttried = i;
        if (creditStatus(qdata, qdata.parts[i].rawscore) === 'incorrect') {
          incorrect++; // only count as totally incorrect if 0
        }
        if (firstincorrect < 0) {
          firstincorrect = -1;
          if (qdata.parts[i].try < qdata.tries_max) {
            firstincorrect = i;
          }
        }
      }
    }

    if (pending > 0 && correct + pending === partcount - zeroweight) {
      statusgeneral = 'neutral';
    } else if (qdata.singlescore && pending === 0) {
      statusgeneral = creditStatus(qdata, qdata.rawscore);
    } else {
      statusgeneral = 'partial';
      if (correct === qdata.parts.length - zeroweight) {
        statusgeneral = 'correct';
      } else if (incorrect === qdata.parts.length - zeroweight) {
        statusgeneral = 'incorrect';
      }
    }
  }
  return {
    general: statusgeneral,
    firstincorrect: firstincorrect,
    lasttried: lasttried,
    untried: untried,
    partcount: partcount
  };
}

/** Whether right or wrong may be shown for this question; a single part a teacher scores has neither. */
export function mayShowScore (qdata, assessInfo) {
  if (qdata.hasOwnProperty('parts') && qdata.parts.length === 1 && qdata.parts[0].req_manual) {
    return false;
  }
  return assessInfo.showscores === 'during';
}
