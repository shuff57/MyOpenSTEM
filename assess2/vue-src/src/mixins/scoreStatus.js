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
      } else if (qdata.parts[i].rawscore > 0.99) {
        lasttried = i;
        correct++;
      } else {
        lasttried = i;
        if (qdata.parts[i].rawscore < 0.01) {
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
      if (qdata.rawscore > 0.99) {
        statusgeneral = 'correct';
      } else if (qdata.rawscore < 0.01) {
        statusgeneral = 'incorrect';
      } else {
        statusgeneral = 'partial';
      }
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
