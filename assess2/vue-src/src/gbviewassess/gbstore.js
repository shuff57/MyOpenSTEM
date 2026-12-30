import { needsGrade } from './needsGrade';
import { reactive, nextTick } from 'vue';
import { mapInterquestionTexts } from '@/mixins/maptexts';

export const store = reactive({
  assessInfo: null,
  APIbase: null,
  aid: null,
  cid: null,
  uid: null,
  stu: 0,
  queryString: '',
  exitUrl: '',
  inTransit: false,
  saving: '',
  leaving: false, // saved, and on the way to the next student
  badScores: {},
  wantsFeedback: false, // the last answer of this round got a comment, so the next one opens with the box out
  usedFeedback: false,
  scoreDirty: false,
  openingVersion: false,
  orderUnknown: false,
  unsure: false, // a save got no answer, so what it held may be on the server
  undone: 0, // counts up when every change is taken back, for the boxes to show what is saved
  errorMsg: null,
  confirmObj: null,
  curAver: 0,
  ispractice: false,
  curQver: [],
  orig_submitby: null,
  scoreOverrides: {},
  feedbacks: {},
  clearAttempts: {
    show: false,
    type: '',
    qn: 0
  }
});

// Each save from this page has a number, so the server records it once however often it is sent.
const page = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
let lastSave = null; // the last one sent: { number, body, release, go }
let request = null; // the one now on its way
let unsure = {}; // keys sent in a save that got no answer: they may be on the server, so later saves repeat them

export const actions = {
  loadGbAssessData (loadtexts, callback, keepversion) {
    if (store.inTransit) {
      window.setTimeout(() => this.loadGbAssessData(loadtexts, callback, keepversion), 20);
      return;
    }
    if (store.assessInfo === null && window.gbAssessData) {
      store.assessInfo = window.gbAssessData;
      if (typeof callback !== 'undefined') {
        callback();
      }
    } else {
      store.inTransit = true;
      store.errorMsg = null;
      window.$.ajax({
        url: store.APIbase + 'gbloadassess.php' + store.queryString,
        dataType: 'json',
        data: { loadtexts: (loadtexts ? 1 : 0) },
        xhrFields: {
          withCredentials: true
        },
        crossDomain: true
      })
        .done(response => {
          if (response.hasOwnProperty('error')) {
            this.handleError(response.error);
            return;
          }
          // reset store
          store.assessInfo = response;
          store.badScores = {};
          // set current versions to scored versions
          store.curAver = response.scored_version;
          this.setQverAsScored(response.scored_version);

          if (typeof callback !== 'undefined') {
            callback();
          }
          // initialize editor and answerbox highlighting
          nextTick(() => {
            window.initAnswerboxHighlights();
            if (window.location.hash) {
              const el = document.getElementById(window.location.hash.substring(1).replace(/\//, ''));
              if (el) {
                el.scrollIntoView();
              }
            }
          });
        })
        .fail((xhr, textStatus, errorThrown) => {
          this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
        })
        .always(response => {
          store.inTransit = false;
        });
    }
  },
  loadGbAssessVersion (ver, practice, beforeSet) {
    if (store.inTransit) {
      window.setTimeout(() => this.loadGbAssessVersion(ver, practice, beforeSet), 20);
      return;
    }
    const qs = store.queryString + '&ver=' + ver + '&practice=' + (practice ? 1 : 0);
    store.inTransit = true;
    store.openingVersion = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'gbloadassessver.php' + qs,
      timeout: 30000,
      dataType: 'json',
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }

        // A failed load must leave the current attempt and its edits intact.
        if (beforeSet) {
          beforeSet();
        }
        if (practice) {
          // practice gets scored as last ver
          ver = store.assessInfo.assess_versions.length - 1;
        }
        // set into store
        delete store.assessInfo.interquestion_text;
        delete store.assessInfo.intro;

        store.assessInfo.assess_versions[ver] = response;

        // set current versions to scored versions
        store.curAver = ver;
        this.setQverAsScored(ver);
        store.ispractice = practice;
        if (practice) {
          if (store.orig_submitby === null) {
            store.orig_submitby = store.assessInfo.submitby;
          }
          store.assessInfo.submitby = 'by_question';
        } else if (store.orig_submitby !== null) {
          store.assessInfo.submitby = store.orig_submitby;
        }

        // initialize editor and answerbox highlighting
        nextTick(() => {
          window.initAnswerboxHighlights();
        });
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.openingVersion = false;
        store.inTransit = false;
      });
  },
  loadGbTexts (callback) {
    if (store.inTransit) {
      window.setTimeout(() => this.loadGbTexts(callback), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'gbloadtexts.php' + store.queryString,
      dataType: 'json',
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        const qs = [];
        for (let i = 0; i < store.assessInfo.assess_versions[store.curAver].questions.length; i++) {
          qs[i] = {};
          if (store.assessInfo.assess_versions[store.curAver].questions[i][store.curQver[i]].hasOwnProperty('text')) {
            qs[i] = { text: store.assessInfo.assess_versions[store.curAver].questions[i][store.curQver[i]].text.slice() };
          }
        }
        if (response.hasOwnProperty('interquestion_text')) {
          mapInterquestionTexts(response, qs);
        }

        store.assessInfo.intro = response.intro;
        store.assessInfo.interquestion_text = response.interquestion_text;
        store.assessInfo.resources = response.resources;
        if (callback) {
          nextTick(() => {
            callback();
          });
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  loadGbQuestionVersion (qn, ver, forceload, beforeSet) {
    if (store.inTransit) {
      window.setTimeout(() => this.loadGbQuestionVersion(qn, ver, forceload, beforeSet), 20);
      return;
    }
    let qs = store.queryString + '&ver=' + ver + '&qn=' + qn;
    qs += '&practice=' + (store.ispractice ? 1 : 0);
    if (store.assessInfo.assess_versions[store.curAver].questions[qn][ver].html !== null &&
      forceload !== true
    ) {
      // already have html loaded - just switch displayed version
      if (beforeSet) {
        beforeSet();
      }
      store.curQver[qn] = ver;
      return;
    }
    store.inTransit = true;
    store.openingVersion = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'gbloadquestionver.php' + qs,
      timeout: 30000,
      dataType: 'json',
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        if (beforeSet) {
          beforeSet();
        }
        store.assessInfo.assess_versions[store.curAver].questions[qn][ver] =
          Object.assign(store.assessInfo.assess_versions[store.curAver].questions[qn][ver], response);
        // set current versions to this version
        store.curQver[qn] = ver;

        // initialize answerbox highlighting
        nextTick(() => {
          window.initAnswerboxHighlights();
        });
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.openingVersion = false;
        store.inTransit = false;
      });
  },
  saveChanges (exit, nextstu, releaseonsave) {
    if (store.inTransit) {
      window.setTimeout(() => this.saveChanges(exit, nextstu, releaseonsave), 20);
      return;
    }
    let nextstuurl = '';
    if (typeof nextstu === 'string') {
      nextstuurl = nextstu;
    } else if (nextstu) {
      nextstuurl = 'gbviewassess.php?cid=' + store.cid + '&aid=' + store.aid + '&uid=' + store.assessInfo.nextstu;
      if (window.location.search.match(/from=/)) {
        nextstuurl += '&from=' + window.location.search.replace(/^.*from=(\w+).*$/, '$1');
      }
    }
    if (Object.keys(store.scoreOverrides).length === 0 &&
      Object.keys(store.feedbacks).length === 0 &&
      !releaseonsave
    ) {
      store.scoreDirty = false;
      if (exit || nextstu) {
        store.leaving = true;
        window.location = exit ? window.exiturl : nextstuurl;
      }
      return;
    }
    const body = {
      scores: JSON.stringify(store.scoreOverrides),
      feedback: JSON.stringify(store.feedbacks),
      practice: store.ispractice ? 1 : 0
    };
    if (releaseonsave) {
      body.releasescore = 1;
    }
    // the same scores after a failed save are that save again; anything else is a new one
    const again = store.saving === 'save_fail' && lastSave !== null &&
      Object.keys(body).length === Object.keys(lastSave.body).length &&
      Object.keys(body).every(key => body[key] === lastSave.body[key]);
    lastSave = {
      number: lastSave === null ? 1 : lastSave.number + (again ? 0 : 1),
      body: body,
      release: releaseonsave,
      go: exit ? window.exiturl : nextstuurl
    };
    this.sendSave();
  },
  // Stop waiting for the save on its way and send the same one again
  resendSave () {
    if (request !== null) {
      const waiting = request;
      request = null; // its answer no longer matters
      waiting.abort();
      this.sendSave();
    }
  },
  sendSave () {
    const releaseonsave = lastSave.release;
    store.inTransit = true;
    store.saving = 'saving';
    store.errorMsg = null;
    const data = new FormData();
    for (const key in lastSave.body) {
      data.append(key, lastSave.body[key]);
    }
    data.append('save', page + '-' + lastSave.number);
    const sent = window.$.ajax({
      url: store.APIbase + 'gbsave.php' + store.queryString,
      type: 'POST',
      dataType: 'json',
      data: data,
      processData: false,
      contentType: false,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    });
    request = sent;
    sent
      .done(response => {
        if (request !== sent) {
          return;
        }
        if (response.hasOwnProperty('error')) {
          store.saving = 'save_fail';
          this.handleError(response.error);
          return;
        }
        store.scoreDirty = false;
        unsure = {};
        store.unsure = false;

        if (lastSave.go) {
          store.scoreOverrides = {};
          store.feedbacks = {};
          store.leaving = true;
          window.location = lastSave.go;
          return;
        }
        store.saving = 'saved';

        // update store.assessInfo with the new scores so it
        // can tell if we change anything
        for (const key in store.scoreOverrides) {
          if (key === 'gen') {
            if (String(store.scoreOverrides.gen).trim().toLowerCase() === 'x') {
              // "x" excuses the assessment rather than setting an override
              continue;
            }
            if (store.scoreOverrides.gen === '') {
              delete store.assessInfo.scoreoverride;
            } else {
              store.assessInfo.gbscore = store.scoreOverrides.gen;
              store.assessInfo.scoreoverride = store.scoreOverrides.gen;
            }
            continue;
          }
          // Update part score
          const pts = key.split(/-/);
          const qdata = store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]];
          if (qdata.hasOwnProperty('scoreoverride') && store.scoreOverrides[key] === '') {
            if (typeof qdata.scoreoverride === 'number') {
              delete qdata.scoreoverride;
            } else {
              delete qdata.scoreoverride[pts[3]];
            }
          }
          if (store.scoreOverrides.hasOwnProperty(key) && store.scoreOverrides[key] !== '') { // set or re-set scoreoverride on question part
            if (qdata.singlescore) {
              qdata.scoreoverride = store.scoreOverrides[key];
              continue;
            }
            if (!qdata.hasOwnProperty('scoreoverride') || typeof qdata.scoreoverride !== 'object') {
              store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]].scoreoverride = {};
            }
            store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]].scoreoverride[pts[3]] =
              store.scoreOverrides[key];
          }
        }
        // update question scores
        for (const key in response.newscores) {
          const pts = key.split(/-/);
          store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]].score =
            response.newscores[key][0];
          // the question heading shows gbscore
          const saved = store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]];
          if (saved.hasOwnProperty('gbscore') && saved.gbscore !== 'N/A') {
            saved.gbscore = response.newscores[key][0];
          }
          // update part info
          for (let i = 0; i < response.newscores[key][1].length; i++) {
            store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]].parts[i] =
              response.newscores[key][1][i];
          }
        }
        // update feedbacks in store
        for (const key in store.feedbacks) {
          const pts = key.split(/-/);
          if (pts[1] === 'g') { // general feedback
            store.assessInfo.assess_versions[pts[0]].feedback =
              store.feedbacks[key];
          } else { // question feedback
            store.assessInfo.assess_versions[pts[0]].questions[pts[1]][pts[2]].feedback =
              store.feedbacks[key];
          }
        }

        if (response.hasOwnProperty('assess_excused')) {
          store.assessInfo.assess_excused = response.assess_excused;
        }
        store.assessInfo.gbscore = response.gbscore;
        store.assessInfo.scored_version = response.scored_version;
        // Update question scored version
        for (let an = 0; an < response.assess_info.length; an++) {
          store.assessInfo.assess_versions[an].score = response.assess_info[an].score;
          for (let qn = 0; qn < response.assess_info[an].scoredvers.length; qn++) {
            if (!store.assessInfo.assess_versions[an].hasOwnProperty('questions')) {
              continue; // questions not loaded for this version
            }
            const qvers = store.assessInfo.assess_versions[an].questions[qn];
            for (let qv = 0; qv < qvers.length; qv++) {
              if (qv === response.assess_info[an].scoredvers[qn]) {
                qvers[qv].scored = true;
              } else if (qvers[qv].scored) {
                delete qvers[qv].scored;
              }
            }
          }
        }
        // Update assessment scores
        store.scoreOverrides = {};
        store.feedbacks = {};
        if (releaseonsave) {
          store.assessInfo.manual_released = 1;
        }
      })
      .fail(response => {
        if (request === sent) {
          store.saving = 'save_fail';
          for (const key of Object.keys(store.scoreOverrides).concat(Object.keys(store.feedbacks))) {
            unsure[key] = true;
          }
          store.unsure = true;
        }
      })
      .always(response => {
        if (request === sent) {
          request = null;
          store.inTransit = false;
        }
      });
  },
  clearLPblock () {
    store.clearAttempts.type = 'practiceview';
    this.clearAttempt(true);
  },
  unexcuse () {
    if (store.inTransit) {
      window.setTimeout(() => this.unexcuse(), 20);
      return;
    }
    const qs = store.queryString;
    store.inTransit = true;
    store.saving = 'saving';
    store.errorMsg = null;
    const data = new FormData();
    data.append('scores', '{}');
    data.append('feedback', '{}');
    data.append('practice', 0);
    data.append('unexcuse', 1);
    window.$.ajax({
      url: store.APIbase + 'gbsave.php' + qs,
      type: 'POST',
      dataType: 'json',
      data: data,
      processData: false,
      contentType: false,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        store.saving = 'saved';
        store.assessInfo.assess_excused = 0;
      })
      .fail(response => {
        this.handleError('send_fail');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  setManualRelease (val) {
    if (store.inTransit) {
      window.setTimeout(() => this.setManualRelease(val), 20);
      return;
    }
    const qs = store.queryString;
    store.inTransit = true;
    store.saving = 'saving';
    store.errorMsg = null;
    const data = new FormData();
    data.append('scores', '{}');
    data.append('feedback', '{}');
    data.append('practice', 0);
    data.append('releasescore', val);
    window.$.ajax({
      url: store.APIbase + 'gbsave.php' + qs,
      type: 'POST',
      dataType: 'json',
      data: data,
      processData: false,
      contentType: false,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        store.saving = 'saved';
        store.scoreDirty = false;
        store.assessInfo.manual_released = val;
      })
      .fail(response => {
        this.handleError('send_fail');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  setVerAsLast () {
    // Saves address attempts by position. Don't queue a move behind a save or
    // let the teacher edit an attempt while its position is changing.
    if (store.inTransit || store.orderUnknown || store.unsure) {
      return;
    }
    store.inTransit = true;
    store.openingVersion = true;
    window.$.ajax({
      url: store.APIbase + 'gbsetlast.php' + store.queryString,
      timeout: 30000,
      type: 'POST',
      dataType: 'json',
      data: { aver: store.curAver },
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response?.error) {
          this.handleError(response.error);
          return;
        }
        if (!response || !response.hasOwnProperty('scored_version') || !response.hasOwnProperty('gbscore')) {
          store.orderUnknown = true;
          return;
        }
        // move attempt in local store
        const vertomove = store.assessInfo.assess_versions[store.curAver];
        store.assessInfo.assess_versions.splice(store.curAver, 1);
        store.assessInfo.assess_versions.push(vertomove);
        store.curAver = store.assessInfo.assess_versions.length - 1;
        // update score details
        store.assessInfo.gbscore = response.gbscore;
        store.assessInfo.scored_version = response.scored_version;
        nextTick(() => document.getElementById('assess_select')?.focus());
      })
      .fail(() => {
        // The server may have moved it. Don't edit or repeat a move by the
        // old position until a fresh read establishes which attempt is which.
        store.orderUnknown = true;
      })
      .always(response => {
        store.openingVersion = false;
        store.inTransit = false;
      });
  },
  clearAttempt (keepver) {
    const data = {
      type: store.clearAttempts.type,
      keepver: keepver
    };
    if (store.clearAttempts.type === 'attempt' ||
        store.clearAttempts.type === 'qver'
    ) {
      data.aver = store.curAver;
    }
    if (store.clearAttempts.type === 'qver') {
      data.qn = store.clearAttempts.qn;
      data.qver = store.curQver[data.qn];
    }
    window.$.ajax({
      url: store.APIbase + 'gbclearattempt.php' + store.queryString,
      type: 'POST',
      dataType: 'json',
      data: data,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        // TODO: update displayed data rather than just exiting
        if (store.clearAttempts.type === 'all' && data.keepver === 0) {
          // cleared all - exit
          window.location = window.exiturl;
        } else if (store.clearAttempts.type === 'all') {
          // reload whole mess
          actions.loadGbAssessData();
        } else if (store.clearAttempts.type === 'practiceview') {
          store.assessInfo.latepass_status = data.latepass_status;
        } else {
          store.assessInfo.gbscore = response.gbscore;
          store.assessInfo.scored_version = response.scored_version;
          if (store.clearAttempts.type === 'attempt') {
            // clear out any score overrides associated with this version
            const regex = new RegExp('^' + data.aver + '-');
            for (const key in store.scoreOverrides) {
              if (key.match(regex)) {
                delete store.scoreOverrides[key];
              }
            }
            if (response.hasOwnProperty('newver')) {
              // replace assessment attempt
              store.assessInfo.assess_versions[data.aver] = response.newver;
            } else {
              // delete version
              store.assessInfo.assess_versions.splice(data.aver, 1);
              actions.loadGbAssessVersion(response.scored_version, false);
            }
            if (data.aver > 0) {
              store.curAver = data.aver - 1;
            }
          } else if (store.clearAttempts.type === 'qver') {
            // clear out any score overrides associated with this version
            const regex = new RegExp('^' + data.aver + '-' + data.qn + '-' + data.qver + '-');
            for (const key in store.scoreOverrides) {
              if (key.match(regex)) {
                delete store.scoreOverrides[key];
              }
            }
            store.assessInfo.assess_versions[data.aver].score = response.assessinfo.score;
            store.assessInfo.assess_versions[data.aver].status = response.assessinfo.status;
            if (response.hasOwnProperty('newver')) {
              // replace assessment attempt
              store.assessInfo.assess_versions[data.aver].questions[data.qn][data.qver] = response.newver;
              // set scored
              store.assessInfo.assess_versions[data.aver].questions[data.qn][response.qinfo.scored_version].scored = true;
            } else {
              // update curQver to new scored version, and set that version as scored
              // use callback to delete this version on response
              actions.loadGbQuestionVersion(data.qn, response.qinfo.scored_version, true,
                () => {
                  store.assessInfo.assess_versions[data.aver].questions[data.qn].splice(data.qver, 1);
                  store.assessInfo.assess_versions[data.aver].questions[data.qn][response.qinfo.scored_version].scored = true;
                }
              );
            }
          }
        }
        // clear out any affected score overrides
      })
      .fail(response => {
        this.handleError('send_fail');
      })
      .always(response => {
        store.inTransit = false;
        store.clearAttempts.show = false;
      });
  },
  endAssess () {
    if (store.inTransit) {
      window.setTimeout(() => this.endAssess(), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'endassess.php' + store.queryString,
      dataType: 'json',
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error')) {
          this.handleError(response.error);
          return;
        }
        // TODO: be more surgical.  For now, we'll just reload everything
        store.assessInfo = null;
        actions.loadGbAssessData();
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  setQverAsScored (aver) {
    const qdata = store.assessInfo.assess_versions[aver].questions;
    let qv;
    qloop: for (let i = 0; i < qdata.length; i++) {
      for (qv = 0; qv < qdata[i].length; qv++) {
        if (qdata[i][qv].hasOwnProperty('scored')) {
          store.curQver[i] = qv;
          continue qloop;
        }
        // if no scored found, show last
        store.curQver[i] = qdata[i].length - 1;
      }
    }
  },
  setScoreOverride (qn, pn, score) {
    // get current assess and question versions
    const av = store.curAver;
    const qv = store.curQver[qn];

    // compare new score against existing value
    const qdata = store.assessInfo.assess_versions[av].questions[qn][qv];
    const key = av + '-' + qn + '-' + qv + '-' + pn;
    if (score === '') {
      // an empty box takes a score the teacher gave away again; where there is none it is nothing to save, and never a 0
      const given = qdata.scoreoverride;
      if (unsure[key] || typeof given === 'number' || (given && given.hasOwnProperty(pn))) {
        store.scoreOverrides[key] = '';
      } else {
        delete store.scoreOverrides[key];
      }
    } else {
      let scoreChanged = true;
      if (qdata.singlescore) {
        scoreChanged = (Math.abs(score - qdata.score / qdata.points_possible) > 0.001);
      } else if (qdata.parts[pn]) {
        scoreChanged = (Math.abs(score - qdata.parts[pn].score / qdata.parts[pn].points_possible) > 0.001);
      }
      // an answer waiting for a grade shows as empty, so typing 0 is a new score
      const waiting = qdata.singlescore ? needsGrade(qdata) : qdata.parts[pn]?.req_manual;
      if (qdata.parts[pn] && qdata.parts[pn].try > 0 && !waiting && !unsure[key] &&
        (score === '' || !scoreChanged)
      ) {
        // same as existing - don't submit as an override
        delete store.scoreOverrides[key];
      } else {
        // different score - submit as override. Save raw score (0-1)?.
        store.scoreOverrides[key] = Math.round(10000 * score) / 10000;
      }
    }
    store.saving = '';
    store.scoreDirty = true;
  },
  // forget a typed score that isn't a number, so it is never saved
  dropScoreOverride (qn, pn) {
    delete store.scoreOverrides[store.curAver + '-' + qn + '-' + store.curQver[qn] + '-' + pn];
    store.saving = '';
  },
  // A confirmed question switch discards only this question's pending edits.
  discardQuestion (qn) {
    const prefix = store.curAver + '-' + qn + '-';
    for (const edits of [store.scoreOverrides, store.feedbacks]) {
      for (const key of Object.keys(edits)) {
        if (key.startsWith(prefix)) { delete edits[key]; }
      }
    }
    for (const key of Object.keys(store.badScores)) {
      if (key.startsWith(qn + '-')) { delete store.badScores[key]; }
    }
    store.scoreDirty = Object.keys(store.scoreOverrides).length > 0;
    store.saving = '';
  },
  // take back everything that is not saved yet
  undoChanges () {
    store.scoreOverrides = {};
    store.feedbacks = {};
    store.badScores = {};
    store.scoreDirty = false;
    store.saving = '';
    store.undone++;
  },
  setFeedback (qn, feedback) {
    // get current assess and question versions
    const av = store.curAver;
    let key = av;
    let saved;
    if (qn === null) {
      // assessment-level feedback
      key += '-g';
      saved = store.assessInfo.assess_versions[store.curAver].feedback;
    } else {
      const qv = store.curQver[qn];
      key += '-' + qn + '-' + qv;
      saved = store.assessInfo.assess_versions[store.curAver].questions[qn][qv].feedback;
    }
    const isNew = feedback !== saved;
    // a comment box opened and left empty is no change
    if ((isNew && (feedback || saved)) || unsure[key]) {
      store.feedbacks[key] = feedback;
    } else {
      delete store.feedbacks[key];
    }
    store.saving = '';
  },
  handleError (error) {
    store.errorMsg = error;
  }
};
