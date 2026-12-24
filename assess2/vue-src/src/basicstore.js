import { reactive, nextTick } from 'vue';
import Router from './router';
import { mapInterquestionTexts, mapInterquestionPages } from '@/mixins/maptexts';

export const store = reactive({
  assessInfo: null,
  APIbase: null,
  aid: null,
  cid: null,
  uid: null,
  queryString: '',
  inAssess: false,
  inTransit: false,
  autoSaving: false,
  saveFailed: false,
  submittingQns: [],
  turningIn: false, // what is being submitted is the whole assignment
  canResend: false, // an answer is on its way, and a second copy of it could never count twice
  copies: {}, // by question: grows when its new copy reads the same as the one on the page
  unreadable: {}, // questions on screen whose answer box says it can't be read
  answerNotes: {}, // by question: why a press on its button sent nothing, or what came of it
  errorMsg: null,
  confirmObj: null,
  inProgress: false,
  autosaveQueue: {},
  autosaveTimeactive: {},
  timeActive: {},
  timeActivated: {},
  initValues: {},
  initTimes: {},
  work: {},
  somethingDirty: false,
  turnInBelow: false,
  noUnload: false,
  prewarned: false, // the student has already said yes to leaving
  timelimit_expired: false,
  timelimit_grace_expired: false,
  timelimit_restricted: 0,
  showwork_expired: false,
  show_enddate_dialog: false,
  inPrintView: false,
  enableMQ: true,
  lastPos: null,
  livepollServer: '',
  livepollSettings: {
    showQuestionDefault: true,
    showResultsLiveDefault: false,
    showResultsAfter: true,
    showAnswersAfter: true,
    useTimer: false,
    questionTimelimit: 60
  },
  livepollStuCnt: 0,
  livepollResults: {},
  claimOffline: false, // heartbeat failing; cover the questions
  claimLost: false // another session took over this attempt
});

// non-reactive state: nothing renders or watches these
let autosaveTimer = null;
let timelimitTimer = null;
let enddateTimer = null;
let showworkTimer = null;
const lastLoadedTimes = [];
let pendingCheck = null; // the answer on its way to be checked
let unqueued = 0; // changes that wait for a request to end before they join the queue
const unsureSends = {}; // by question, what was sent with no reply, so any one of them may have arrived
const landings = {}; // by question, what was on the screen when a reply brought a new copy of it
const landed = {}; // by question, how many copies have come
const workSent = {}; // by question, the shown work a background save last carried

// single-session heartbeat state
let heartbeatTimer = null;
let heartbeatCheckTimer = null;
let heartbeatVisHandler = null;
let heartbeatAjaxHandler = null;
let heartbeatLeaveHandler = null;

export const actions = {
  loadAssessData (callback, doreset) {
    let qs = store.queryString;
    if (doreset === true) {
      qs += '&reset=1';
    }
    if (store.inTransit) {
      window.setTimeout(() => this.loadAssessData(callback, doreset), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    store.inAssess = false;
    window.$.ajax({
      url: store.APIbase + 'loadassess.php' + qs,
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
        // reset store
        store.inProgress = false;
        store.timelimit_expired = false;
        clearTimeout(timelimitTimer);
        // parse response
        response = this.processSettings(response);
        store.assessInfo = response;
        if (typeof callback !== 'undefined' && callback !== null) {
          callback();
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  startAssess (dopractice, password, newGroupMembers, callback, previewAll) {
    if (store.inTransit) {
      window.setTimeout(() => this.startAssess(dopractice, password, newGroupMembers, callback), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'startassess.php' + store.queryString,
      type: 'POST',
      dataType: 'json',
      data: {
        practice: dopractice,
        preview_all: previewAll ? 1 : 0,
        password: password,
        in_print: store.inPrintView ? 1 : 0,
        new_group_members: newGroupMembers.join(','),
        cur_group: store.assessInfo.stugroupid,
        has_ltisourcedid: (store.assessInfo.is_lti && store.assessInfo.has_ltisourcedid) ? 1 : 0
      },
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
        // reset drawing handler
        window.imathasDraw.reset();

        // overwrite properties with those from response
        response = this.processSettings(response);
        store.assessInfo = Object.assign({}, store.assessInfo, response);
        // clear out trackers, in case we're retaking
        store.autosaveQueue = {};
        store.autosaveTimeactive = {};
        store.initValues = {};
        store.initTimes = {};
        store.timeActive = {};
        store.timeActivated = {};
        Object.keys(store.work).forEach(qn => this.forgetWork(qn));
        store.inAssess = true;
        if (response.claim_heartbeat) {
          this.startHeartbeat(response.claim_heartbeat, response.claim_overlay);
        }
        // route to correct display
        if (response.error) {
          this.handleError(response.error);
        } else if (store.assessInfo.has_active_attempt) {
          store.inProgress = true;
          if (typeof callback !== 'undefined' && callback !== null) {
            callback();
            return;
          }
          if (store.assessInfo.displaymethod === 'skip') {
            if (store.assessInfo.intro !== '' || 
              store.assessInfo.resources.length > 0 ||
              !!store.assessInfo?.feedback
            ) {
              Router.push('/skip/0');
            } else {
              Router.push('/skip/1');
            }
          } else if (store.assessInfo.displaymethod === 'full') {
            if (store.assessInfo.hasOwnProperty('interquestion_pages')) {
              if (store.assessInfo.intro !== '' || 
                store.assessInfo.resources.length > 0 ||
                !!store.assessInfo?.feedback
              ) {
                Router.push('/full/page/0');
              } else {
                Router.push('/full/page/1');
              }
            } else {
              Router.push('/full');
            }
          } else if (store.assessInfo.displaymethod === 'video_cued') {
            Router.push('/videocued');
          } else if (store.assessInfo.displaymethod === 'livepoll') {
            Router.push('/livepoll');
          } else if (store.assessInfo.displaymethod === 'drill') {
            if (store.assessInfo.intro !== '' ||
              store.assessInfo.resources.length > 0 ||
              !!store.assessInfo?.feedback
            ) {
              Router.push('/drill/0');
            } else {
              Router.push('/drill/1');
            }
          }
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  // drillaction (optional): one of 'start'/'stop'/'next', for drill mode's
  // own question-version transitions. When set, this skips prepForSave and
  // any pending autosave data - drill's start/stop/next don't submit or
  // score anything, so there's nothing of the caller's to flush - and callers
  // should pass skipdirtycheck too, since drill's nav dropdown fires stop
  // without waiting on the user's typing to settle.
  loadQuestion (qn, regen, jumptoans, skipdirtycheck, drillaction) {
    if (!drillaction) {
      this.prepForSave('all');
    }
    if (store.inTransit) {
      window.setTimeout(() => this.loadQuestion(qn, regen, jumptoans, skipdirtycheck, drillaction), 20);
      return;
    } else if (store.somethingDirty && skipdirtycheck == null) {
      // if somethingDirty, wait a bit for change event to add to autosavequeue first
      window.setTimeout(() => this.loadQuestion(qn, regen, jumptoans, true, drillaction), 50);
      return;
    }
    store.inTransit = true;
    if (regen) {
      this.clearInitValue(qn);
      if (store.assessInfo.hasOwnProperty('scoreerrors') &&
        store.assessInfo.scoreerrors.hasOwnProperty(qn)
      ) {
        delete store.assessInfo.scoreerrors[qn];
      }
    }
    const data = new FormData();
    data.append('qn', qn);
    data.append('practice', store.assessInfo.in_practice);
    data.append('regen', regen ? 1 : 0);
    data.append('jumptoans', jumptoans ? 1 : 0);
    if (drillaction) {
      data.append('drillaction', drillaction);
    }
    if (store.assessInfo.preview_all) {
      data.append('preview_all', true);
    }

    if (!drillaction && Object.keys(store.autosaveQueue).length > 0) {
      actions.clearAutosaveTimer();
      this.addAutosaveData(data);
    }

    window.$.ajax({
      url: store.APIbase + 'loadquestion.php' + store.queryString,
      type: 'POST',
      dataType: 'text',
      data: data,
      processData: false,
      contentType: false,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        try {
          var data = JSON.parse(response.trim().replace(/^\uFEFF/, ''));
          if (data.hasOwnProperty('error')) {
            this.handleError(data.error);
            return;
          } else if (data.hasOwnProperty('warning')) {
            this.handleError(data.warning);
          }
          if (data.saved_autosaves) {
            this.markAutosavesDone();
          }
          delete data.saved_autosaves;
          if (regen && store.assessInfo.questions[qn].jsparams) {
            // clear out before overwriting
            window.imathasAssess.clearparams(store.assessInfo.questions[qn].jsparams);
          }
          data = this.processSettings(data);
          this.copySettings(data);
        } catch (e) {
          console.log('Response text:', response);
          this.handleError('parseerror');
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        if (textStatus === 'parsererror') {
          console.log('Response text:', xhr.responseText);
        }
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  startDrill (qn) {
    this.loadQuestion(qn, false, false, true, 'start');
  },
  stopDrill (qn) {
    this.loadQuestion(qn, false, false, true, 'stop');
  },
  advanceDrill (qn) {
    this.loadQuestion(qn, false, false, true, 'next');
  },
  handleDrillTimeout (qn) {
    // go through the normal submit flow (not loadquestion.php) so the usual
    // submit-time cleanup (MQeditor.resetEditor/imathasAssess.clearTips)
    // runs and the question closes out properly; force=true since there may
    // be nothing new to submit (e.g. timer ran out on a blank try) -
    // scorequestion.php checks the active drill question's timeout
    // regardless of whether anything was actually submitted for it
    this.submitQuestion([qn], false, true);
  },
  prepForSave (qns) { // qns is array of ids, or 'all' to callback on all
    for (let k in window.callbackstack) {
      k = parseInt(k);
      if (qns === 'all' || qns.indexOf(k < 1000 ? k : (Math.floor(k / 1000) - 1)) > -1) {
        window.callbackstack[k](k);
      }
    }
    if (typeof window.tinyMCE !== 'undefined') { window.tinyMCE.triggerSave(); }
  },
  submitAssessment () {
    let warnMsg;
    if (store.assessInfo.submitby === 'by_assessment') {
      const missing = [];
      const changedQuestions = this.getChangedQuestions();
      // only what was really typed or picked, not the blanks that are submitted anyway
      const typed = this.getChangedQuestions(undefined, { forSubmission: false });
      for (const i in store.assessInfo.questions) {
        if (store.assessInfo.questions[i].withdrawn > 0 ||
          store.assessInfo.questions[i].try > 0 ||
          (store.assessInfo.questions[i].hasOwnProperty('parts_entered') &&
          store.assessInfo.questions[i].hasOwnProperty('answeights') &&
          store.assessInfo.questions[i].parts_entered.length >=
          store.assessInfo.questions[i].answeights.length
          ) ||
          changedQuestions.hasOwnProperty(i)
        ) {
          continue;
        }
        missing.push(parseInt(i) + 1);
      }
      if (missing.length > 0) {
        warnMsg = 'header-confirm_assess_unattempted_submit';
      } else if ((store.assessInfo.singleshowwork & 8) &&  // single showwork, during only
          (store.assessInfo.singleshowwork & 3)==1 &&
          ['', '<p></p>'].includes(this.workNow('gen'))
      ) {
        warnMsg = 'header-confirm_assess_nowork_submit';
      } else if (store.assessInfo.questions.every((q, i) => q.withdrawn > 0 || q.try > 0 ||
          (q.hasOwnProperty('parts_entered') && q.hasOwnProperty('answeights') &&
          q.parts_entered.length >= q.answeights.length) ||
          // a one-part answer that is still on its way to the server counts
          (typed[i] && typed[i].length > 0 && (!q.answeights || q.answeights.length === 1)))
      ) {
        // only claim it when every part of every question is in
        warnMsg = 'header-confirm_assess_all_answered';
      } else {
        warnMsg = 'header-confirm_assess_submit';
      }
      if (Object.keys(store.autosaveQueue).length > 0) {
        this.submitAutosave(true);
      }
      store.confirmObj = {
        title: 'header-confirm_assess_title',
        body: warnMsg,
        params: { name: store.assessInfo.name, n: missing.length, list: missing.join(', '),
          tot: store.assessInfo.questions.filter(q => !(q.withdrawn > 0)).length },
        ok: 'header-assess_submit',
        cancel: 'header-keep_working',
        action: () => {
          /*
          // TODO: Check if we should always submit all

          if (store.assessInfo.showscores === 'during') {
            // check for dirty questions and submit them
            this.submitQuestion(Object.keys(changedQuestions), true);
          } else {
          */
          // submit them all
          var qns = [];
          for (let k = 0; k < store.assessInfo.questions.length; k++) {
            qns.push(k);
          }
          this.submitQuestion(qns, true);
          // }
        }
      };
    }
  },
  submitWork () {
    if (store.inTransit) {
      window.setTimeout(() => this.submitWork(), 20);
      return;
    }
    if (typeof window.tinyMCE !== 'undefined') { window.tinyMCE.triggerSave(); }
    store.inTransit = true;
    const data = {};
    // get values again, in case event trigger didn't happen
    window.$('.swbox').each(function () {
      if (this.id === 'swgen') {
        if (!store.assessInfo.hasOwnProperty('swgen') ||
          this.value !== store.assessInfo.swgen
        ) {
          store.work['gen'] = this.value;
        }
      } else {
        const qn = parseInt(this.id.substr(2));
        if (!store.assessInfo.questions[qn].hasOwnProperty('work') ||
          this.value !== store.assessInfo.questions[qn].work
        ) {
          store.work[qn] = this.value;
        }
      }
    });
    for (const qn in store.work) {
      data[qn] = store.work[qn];
    }
    if (Object.keys(data).length === 0) { // nothing to submit
      store.inTransit = false;
      store.errorMsg = null;
      if (store.inAssess) {
        Router.push('/summary');
      } else if (store.assessInfo.available === 'yes') {
        Router.push('/');
      } else {
        window.location = window.exiturl;
      }
      return;
    }
    window.$.ajax({
      url: store.APIbase + 'savework.php' + store.queryString,
      type: 'POST',
      dataType: 'json',
      data: { work: data },
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        if (response.hasOwnProperty('error') && response.error !== 'workafter_expired') {
          this.handleError(response.error);
          if (response.error === 'already_submitted') {
            response = this.processSettings(response);
            this.copySettings(response);
          }
          return;
        } else {
          store.errorMsg = null;
        }
        // copy into questions for reload later if needed
        for (const qn in data) {
          if (qn === 'gen') {
            store.assessInfo.swgen = data.gen;
          } else {
            store.assessInfo.questions[parseInt(qn)].work = data[qn];
          }
          if (store.work[qn] === data[qn]) { // otherwise more was written since
            this.forgetWork(qn);
          }
        }

        if (store.inAssess) {
          Router.push('/summary');
        } else if (store.assessInfo.available === 'yes') {
          Router.push('/');
        } else {
          window.location = window.exiturl;
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  submitQuestion (qns, endattempt, force, pressed = null) {
    if (pressed === null) {
      store.somethingDirty = false;
    }
    this.clearAutosaveTimer();
    if (typeof qns !== 'object') {
      qns = [qns];
    }
    // set before waiting on an autosave, so the button cannot be pressed twice
    store.submittingQns = qns.map((qn) => parseInt(qn));
    store.turningIn = !!endattempt;
    // one answer is taken as it was at the press: what is typed while it waits is a newer one, not sent yet
    const takeNow = qns.length === 1 && !endattempt &&
      !['drill', 'livepoll'].includes(store.assessInfo.displaymethod);
    // a box emptied during a save is told to the server only by the queue, so turning in lets that fill first
    const wait = store.inTransit || (!!endattempt && unqueued > 0);
    if (!wait) {
      store.inTransit = true;
    }
    if (pressed === null && (takeNow || !wait)) {
      pressed = this.takeAnswers(qns, endattempt, force);
      if (pressed === null) {
        // nothing to send
        store.submittingQns = [];
        if (!wait) {
          store.inTransit = false;
          this.ensureAutosave();
        }
        return;
      }
    }
    if (wait) {
      // never past a save that is still out: it could arrive after the answer and put back older text
      window.setTimeout(() => this.submitQuestion(qns, endattempt, force, pressed), 20);
      return;
    }
    const { data, changedQuestions, sent } = pressed;
    const verification = JSON.stringify(this.getVerificationData(changedQuestions));
    if (verification !== pressed.verification) {
      // that save brought the result of an earlier answer. The page says so, and that this one is not sent
      store.inTransit = false;
      store.submittingQns = [];
      this.ensureAutosave();
      return;
    }
    if (!endattempt) {
      delete store.answerNotes[qns[0]];
    }

    const sentTimer = window.setTimeout(() => this.clearAutosave(qns), 100);

    data.append('verification', verification);
    this.addAutosaveData(data, Object.keys(changedQuestions));
    const queued = qns.map(qn => [qn, store.autosaveQueue[qn] || []]);

    const done = (response) => {
      window.clearTimeout(sentTimer);
      this.clearAutosave(qns);
      const unsure = unsureSends[qns[0]] || [];
      const arrived = !endattempt && response.error === 'already_submitted' &&
        (check.resent || unsure.length > 0);
      if (arrived) {
        // the server scored an earlier send of this same try, and has answered with its result
        if (!check.resent) {
          this.noteAnswer(qns[0], 'arrived');
        }
        delete response.error;
      }
      const answers = arrived ? [...unsure, ...(check.resent ? [sent] : [])] : [sent];
      const sends = endattempt ? {} : { [qns[0]]: { answers: answers, sure: !arrived } };
      if (response.hasOwnProperty('error')) {
        // nothing below was stored: do not let the page call it saved
        store.saveFailed = response.error !== 'already_submitted';
        this.handleError(response.error);
        if (response.error === 'already_submitted') {
          response = this.processSettings(response);
          this.copySettings(response);
          for (const qn in changedQuestions) {
            if (!this.hasLanding(qn)) {
              this.forgetInitValues({ [qn]: true });
            }
          }
        }
        return;
      } else {
        store.errorMsg = null;
        store.saveFailed = false;
      }
      if (response.saved_autosaves) {
        this.markAutosavesDone();
      }
      delete response.saved_autosaves;
      // clear out initValues for this question so they get re-set
      for (const qn in changedQuestions) {
        if (store.assessInfo.hasOwnProperty('scoreerrors') &&
          store.assessInfo.scoreerrors.hasOwnProperty(qn)
        ) {
          delete store.assessInfo.scoreerrors[qn];
        }
      }

      response = this.processSettings(response);
      this.copySettings(response, sends);
      for (const qn in changedQuestions) {
        if (!this.hasLanding(qn)) {
          this.forgetInitValues({ [qn]: true });
          this.forgetWork(qn);
        }
      }

      // update tree reader with score
      if (!store.assessInfo.in_practice && window.inTreeReader) {
        this.updateTreeReader();
      }

      const hasShowWorkAfter = this.getHasShowworkAfter();

      if (endattempt) {
        store.inProgress = false;
        if (hasShowWorkAfter && !store.assessInfo.in_practice) {
          Router.push('/showwork');
        } else {
          Router.push('/summary');
        }
      } else if (qns.length === 1 && store.assessInfo.displaymethod !== 'drill') {
        // get new value
        const hasSeqNext = (qns.length === 1 && store.assessInfo.questions[qns[0]].jsparams &&
          store.assessInfo.questions[qns[0]].jsparams.hasseqnext);
        // scroll to score result
        nextTick(() => {
          var el;
          if (document.activeElement?.closest('.showworkwrap')) {
            return; // still writing there
          }
          if (!hasSeqNext) {
            const wrapper = document.getElementById('questionwrap' + qns[0]);
            if (!wrapper) {
              return;
            }
            el = wrapper.parentNode.parentNode;
            window.$(el).find('.scoreresult').focus();
          } else {
            el = window.$('#questionwrap' + qns[0]).find('.seqsepwrap').last();
            el.focus();
            el = el[0];
          }
          if (!el) {
            return;
          }
          var bounding = el.getBoundingClientRect();
          if (bounding.top < 0 || bounding.bottom > document.documentElement.clientHeight) {
            el.scrollIntoView();
          }
        });
      }
    };
    const fail = (xhr, textStatus) => {
      // the answer may or may not have arrived. Keep it waiting to be saved, and let it be sent again:
      // the try count sent with it lets the server score it only once
      window.clearTimeout(sentTimer);
      const typed = this.getChangedQuestions(qns, { forSubmission: false });
      for (const qn in typed) {
        const work = data.has('sw' + qn) ? ['sw'] : [];
        store.autosaveQueue[qn] = [...new Set([...(store.autosaveQueue[qn] || []), ...typed[qn], ...work])];
      }
      for (const [qn, parts] of queued) { // an emptied box is not sent, only saved
        if (parts.length > 0) {
          store.autosaveQueue[qn] = [...new Set([...(store.autosaveQueue[qn] || []), ...parts])];
        }
      }
      if (!endattempt) {
        unsureSends[qns[0]] = [...(unsureSends[qns[0]] || []), sent];
      }
      store.saveFailed = true;
      if (qns.length === 1 && !endattempt && textStatus !== 'parsererror') {
        this.noteAnswer(qns[0], 'notsent');
      } else {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      }
    };
    const always = () => {
      pendingCheck = null;
      store.canResend = false;
      store.turningIn = false;
      store.inTransit = false;
      store.submittingQns = [];
      // the 100ms timer has cleared what was just sent; send anything still waiting
      if (!store.saveFailed) {
        this.ensureAutosave();
      }
    };
    const check = { resent: false };
    check.send = () => {
      const xhr = window.$.ajax({
        url: store.APIbase + 'scorequestion.php' + store.queryString,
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
      check.xhr = xhr;
      // a send given up for a second one has nothing more to say
      const latest = (handler) => (...args) => {
        if (check.xhr === xhr) {
          handler(...args);
        }
      };
      xhr.done(latest(done)).fail(latest(fail)).always(latest(always));
    };
    pendingCheck = check;
    check.send();
    // the server tells a second copy by the try count, so there has to be a part that uses a try
    const qdata = store.assessInfo.questions[qns[0]];
    store.canResend = !endattempt && (changedQuestions[qns[0]] || []).some(pn =>
      (qdata.parts?.[pn]?.try || 0) < qdata.tries_max);
  },
  takeAnswers (qns, endattempt, force) {
    // what is in the boxes, ready to be sent. Null when there is nothing to send
    this.prepForSave(qns);

    // figure out non-blank questions to submit
    const lastLoaded = [];
    const changedQuestions = this.getChangedQuestions(qns);
    let changedWork = false;
    for (let k = 0; k < qns.length; k++) {
      const qn = parseInt(qns[k]);
      if (this.workChanged(qn)) {
        changedWork = true;
      }
    }
    if (Object.keys(changedQuestions).length === 0 && !changedWork && !endattempt && !force) {
      if (qns.length === 1) {
        this.noteAnswer(qns[0], store.assessInfo.questions[qns[0]].try > 0 ? 'nochange' : 'noanswer');
      } else {
        store.errorMsg = 'nochange';
      }
      return null;
    }

    if (qns.length === 1 && !endattempt && !force && this.holdUnreadable(qns[0], changedQuestions[qns[0]])) {
      return null;
    }

    window.MQeditor.resetEditor();
    window.imathasAssess.clearTips();

    const data = new FormData();

    let valstr;
    const timeactive = [];
    for (const qn in changedQuestions) {
      // get timeactive values
      if (store.assessInfo.displaymethod !== 'full') { // don't store time active when full-test
        if (store.timeActivated.hasOwnProperty(qn)) {
          const now = new Date();
          store.timeActive[qn] += (now - store.timeActivated[qn]);
        }
        timeactive.push(store.timeActive[qn]);
      }
      // run any pre-submit routines.  The question type wants to return a value,
      // it will get returned here.
      if (changedQuestions[qn].length === 1 && changedQuestions[qn][0] === 0) {
        // one part, might be single part
        valstr = window.imathasAssess.preSubmit(qn);
        if (valstr !== false) {
          data.append('qn' + qn + '-val', valstr);
        }
      }
      // get presubmit for multipart parts
      let subqn;
      for (let k = 0; k < changedQuestions[qn].length; k++) {
        subqn = (parseInt(qn) + 1) * 1000 + changedQuestions[qn][k];
        valstr = window.imathasAssess.preSubmit(subqn);
        if (valstr !== false) {
          data.append('qn' + subqn + '-val', valstr);
        }
      }
    }

    for (let k = 0; k < qns.length; k++) {
      const qn = parseInt(qns[k]);

      // add in regular input fields.
      var regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn + 1) + '\\d{3})');
      window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
        if (el.name.match(regex)) {
          if ((el.type !== 'radio' && el.type !== 'checkbox') || el.checked) {
            if (el.type === 'file' && el.files.length > 0) {
              data.append(el.name, el.files[0]);
            } else if (el.type === 'file') {
              if (document.getElementById(el.name + '-autosave')) {
                data.append(el.name, 'file-autosave');
              }
            } else {
              data.append(el.name, window.imathasAssess.preSubmitString(el.name, el.value));
            }
          }
        }
      });
      if (this.workChanged(qn)) {
        data.append('sw' + qn, store.work[qn]);
      }
      lastLoaded[k] = lastLoadedTimes[qn].getTime();
    }
    data.append('toscoreqn', JSON.stringify(changedQuestions));
    data.append('timeactive', timeactive.join(','));
    data.append('lastloaded', lastLoaded.join(','));
    if (endattempt) {
      data.append('endattempt', endattempt);
    }
    if (store.assessInfo.in_practice) {
      data.append('practice', true);
    }
    if (store.assessInfo.preview_all) {
      data.append('preview_all', true);
    }
    return {
      data: data,
      changedQuestions: changedQuestions,
      verification: JSON.stringify(this.getVerificationData(changedQuestions)),
      sent: endattempt ? null : {
        ...this.onScreen(qns[0]),
        scored: changedQuestions[qns[0]] || [],
        work: this.workChanged(qns[0]) ? store.work[qns[0]] : undefined
      }
    };
  },
  resendCheck () {
    // the same answer with the same try count: if the first one arrives too, the server scores one of them and
    // answers the other with that result
    const check = pendingCheck;
    if (check === null || !store.canResend) {
      return;
    }
    const first = check.xhr;
    check.resent = true;
    check.send();
    first.abort();
  },
  onScreen (qn, fresh) {
    // everything the boxes of a question show, by answer part. A part is one unit: a group of ticks or the cells of
    // a matrix belong together, and what is unticked or emptied counts as much as what is filled
    if (!fresh) { // a fresh copy is not set up yet; the drawing tools still hold the old one
      this.prepForSave([parseInt(qn)]);
    }
    const parts = {};
    const names = [];
    let plain = true;
    window.$('#questionwrap' + qn).find('input,select,textarea').each((i, el) => {
      const m = el.name.match(/^(?:qn|tc|qs)(\d+)/);
      if (m === null) {
        return;
      }
      const pn = parseInt(m[1]) >= 1000 ? parseInt(m[1]) % 1000 : 0;
      const field = { name: el.name, el: el };
      if (el.type === 'radio' || el.type === 'checkbox') {
        field.value = el.checked ? el.value : '';
        plain = plain && !el.checked;
      } else if (el.type === 'file') {
        field.value = '';
        field.files = [...el.files];
        plain = plain && el.files.length === 0;
      } else {
        field.value = el.value.trim();
        if (field.value !== '') {
          names.push(field.value);
          plain = plain && el.tagName === 'INPUT' && (el.type === 'text' || el.hasAttribute('data-mq'));
        }
      }
      (parts[pn] = parts[pn] || []).push(field);
    });
    // how to name this answer to the student, when it is short enough to be said in words
    const named = plain && names.length > 0 && names.join(', ').length <= 40 ? names.join(', ') : '';
    return { parts: parts, named: named };
  },
  sameValue (a, b) {
    return a === b || this.htmlEquivalent(a, b);
  },
  samePart (a, b) {
    return !!a && !!b && a.length === b.length && a.every((field, i) => field.name === b[i].name &&
      this.sameValue(field.value, b[i].value) &&
      (field.files || []).length === (b[i].files || []).length &&
      (field.files || []).every((file, k) => file.name === b[i].files[k].name && file.size === b[i].files[k].size &&
        file.lastModified === b[i].files[k].lastModified));
  },
  untouched (qn, part) {
    // whether a part still shows what the server sent last
    const init = store.initValues[qn] || {};
    return part.every(field => {
      const before = init[field.name] ?? '';
      if (/^(radio|checkbox)$/.test(field.el.type)) {
        return (field.value !== '') === (before === field.el.value);
      }
      return (field.files || []).length === 0 && this.sameValue(field.value, before.trim());
    });
  },
  rebase (qn, part) {
    // what a part shows becomes the answer to compare with
    const init = store.initValues[qn] = store.initValues[qn] || {};
    part.forEach(field => { delete init[field.name]; });
    part.forEach(field => {
      if (field.value !== '' || !/^(radio|checkbox)$/.test(field.el.type)) {
        init[field.name] = field.value;
      }
    });
  },
  noteLanding (qn, question, sends) {
    // A reply is about to replace a question on the page. Whatever is on the screen at this moment is the student's,
    // so all of it is noted here, and settle() puts it back once the new copy is there
    const old = store.assessInfo.questions?.[qn];
    if (!store.inProgress || !old || typeof old.html !== 'string' || typeof question.html !== 'string' ||
      !document.getElementById('questionwrap' + qn) ||
      ['drill', 'livepoll'].includes(store.assessInfo.displaymethod)
    ) {
      return;
    }
    if (old.seed !== question.seed || old.regen !== question.regen) {
      // another version of the question: nothing on the screen belongs to it
      delete landings[qn];
      this.forgetWork(qn);
    } else {
      const { parts } = this.onScreen(qn);
      const untouched = Object.keys(parts).filter(pn => this.untouched(qn, parts[pn]));
      landings[qn] = {
        parts: parts,
        untouched: untouched,
        sends: sends,
        focus: document.activeElement?.closest('[id^=mqinput-], [id^=qn]')?.id
      };
      if (old.html === question.html) {
        // Vue would leave the boxes as they are, so there would be no new copy to compare with
        store.copies[qn] = (store.copies[qn] || 0) + 1;
      }
    }
    // settle() queues what is still to be saved, so a change waiting for its turn is out of date
    landed[qn] = (landed[qn] || 0) + 1;
    this.forgetInitValues({ [qn]: true });
  },
  hasLanding (qn) {
    return landings.hasOwnProperty(qn);
  },
  settle (qn) {
    // The new copy is on the page. Each part goes back to what was on the screen, whole, unless the server takes no
    // more answers to it. Returns which boxes hold something the server has not checked, and what is to be saved
    const { parts, untouched, sends, focus } = landings[qn];
    delete landings[qn];
    const qdata = store.assessInfo.questions[qn];
    const fresh = this.onScreen(qn, true).parts;
    const blank = (part) => part.every(field => field.value === '' && (field.files || []).length === 0);
    // which of the answers sent is the one the server checked
    const found = sends.answers.find(sent => sent.scored.every(pn => this.samePart(sent.parts[pn], fresh[pn])));
    const checked = found || sends.answers[0];
    const known = sends.sure || !!found;
    const locked = (pn) => {
      const part = (qdata.parts || [])[pn];
      return !qdata.canretry_primary || qdata.withdrawn !== 0 || !!qdata.did_jump_to_ans ||
        (!!part && (part.try >= qdata.tries_max || (part.rawscore > 0.99 && !part.req_manual)));
    };

    const kept = { names: [], parts: [], focus: focus };
    let newer = false;
    let late = false;
    for (const key in parts) {
      const pn = parseInt(key);
      const part = parts[pn];
      const now = fresh[pn];
      if (!now || now.length !== part.length || now.some((field, i) => field.name !== part[i].name) ||
        this.samePart(part, now)
      ) {
        continue; // these boxes are gone, or show the same
      }
      const asSent = !!checked && this.samePart(part, checked.parts[pn]);
      const wasSent = asSent && known && checked.scored.includes(pn);
      // back to how it started is a change too, once something else was sent or saved
      const asBefore = untouched.includes(key) && (!checked || asSent) && !(qdata.usedautosave || []).includes(pn);
      if (locked(pn)) {
        late = late || (!asSent && !asBefore && !blank(part));
        continue;
      }
      if (wasSent && part.some(field => field.files?.length > 0)) {
        continue; // the server has the file, and the new copy links to it
      }
      part.forEach((field, i) => {
        const el = now[i].el;
        if (el.type === 'radio' || el.type === 'checkbox') {
          el.checked = field.value !== '';
        } else if (el.type === 'file') {
          const files = new DataTransfer();
          field.files.forEach(file => files.items.add(file));
          el.files = files.files;
        } else {
          el.value = field.value;
        }
      });
      if (wasSent || asBefore) {
        // the same answer, written a little differently by the server
        this.rebase(qn, this.onScreen(qn, true).parts[pn]);
      } else {
        kept.names.push(...part.map(field => field.name));
        kept.parts.push(pn);
        newer = newer || !asSent;
      }
    }

    // shown work is not part of the copy: it stays in store.work until the server has it
    delete workSent[qn];
    if (this.workChanged(qn) && !(sends.sure && store.work[qn] === checked.work)) {
      kept.parts.push('sw');
    } else {
      this.forgetWork(qn);
    }

    if (checked && newer) {
      const wrong = (qdata.parts || []).length === 1 && qdata.parts[0].rawscore < 0.01 && !qdata.parts[0].req_manual;
      const sendable = kept.parts.some(pn => pn !== 'sw' && !blank(parts[pn]));
      this.noteAnswer(qn, !sendable ? 'cleared' : (wrong ? 'newer_wrong' : 'newer'), checked.named);
    } else if (checked && late) {
      this.noteAnswer(qn, 'late', checked.named);
    } else if (kept.parts.includes('sw') && store.answerNotes[qn]?.kind === 'arrived') {
      this.noteAnswer(qn, 'arrived_work');
    }
    return kept;
  },
  // Shown work has one place: store.work holds what the editor shows once it was edited, and what the server sent
  // counts until then. The editor, the saves, the submissions and the warning on leaving all read it from here
  savedWork (qn) {
    return (qn === 'gen' ? store.assessInfo.swgen : store.assessInfo.questions?.[qn]?.work) ?? '';
  },
  workNow (qn) {
    return store.work[qn] ?? this.savedWork(qn);
  },
  setWork (qn, value) {
    if (value !== this.workNow(qn)) {
      store.work[qn] = value;
    }
  },
  workUnsaved () {
    return Object.keys(store.work).some(qn => this.workChanged(qn));
  },
  workChanged (qn) {
    // also when it was changed back after a save took the change along
    return store.work.hasOwnProperty(qn) && (!this.sameValue(store.work[qn], this.savedWork(qn)) ||
      !this.sameValue(store.work[qn], workSent[qn] ?? this.savedWork(qn)));
  },
  queueWork (qn, timeactive) {
    // called when the editor is left: what it shows is saved, unless it already is
    if (!this.sameValue(this.workNow(qn), workSent[qn] ?? this.savedWork(qn))) {
      this.doAutosave(qn, 'sw', timeactive);
    }
  },
  forgetWork (qn) {
    delete store.work[qn];
    delete workSent[qn];
  },
  forgetInitValues (questions) {
    // so that what the server now holds becomes the answer to compare with
    for (const qn in questions) {
      delete store.initValues[qn];
      delete unsureSends[qn];
    }
  },
  noteAnswer (qn, kind, answer = '') {
    store.answerNotes[qn] = { kind: kind, at: Date.now(), answer: answer };
  },
  holdUnreadable (qn, parts) {
    // the first press on an answer the page can't read is not sent, so it uses no try. The reader may be wrong,
    // so a second press sends it as it is
    if (['drill', 'livepoll'].includes(store.assessInfo.displaymethod)) {
      return false;
    }
    const held = store.answerNotes[qn];
    if (held && held.kind === 'held' && Date.now() - held.at > 1000) {
      return false;
    }
    const refs = [];
    for (const pn of parts || []) {
      if (pn === 0) {
        refs.push(qn);
      }
      refs.push((parseInt(qn) + 1) * 1000 + pn);
    }
    const bad = refs.find((ref) => document.getElementById('qn' + ref) && window.imathasAssess.unreadable(ref));
    if (bad === undefined) {
      return false;
    }
    this.noteAnswer(qn, 'held');
    const mathbox = document.getElementById('mqinput-qn' + bad);
    if (mathbox && window.MQ) {
      window.MQ(mathbox).focus();
    } else {
      document.getElementById('qn' + bad).focus();
    }
    return true;
  },
  mayLeave (href) {
    // whether a link may leave the page at once; if not, the student is asked first
    let body;
    if (store.assessInfo.submitby === 'by_assessment' && store.assessInfo.has_active_attempt) {
      body = 'unload-unsubmitted_assessment';
    } else if (!store.inProgress && this.workUnsaved()) {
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
  },
  gotoSummary () {
    const hasShowWorkAfter = this.getHasShowworkAfter();

    if (store.assessInfo.submitby === 'by_question') {
      if (hasShowWorkAfter && !store.assessInfo.in_practice) {
        Router.push('/showwork');
      } else {
        Router.push('/summary');
      }
    }
  },
  doAutosave (qn, partnum, timeactive, since = landed[qn]) {
    if (since !== landed[qn]) {
      return; // a new copy of the question came meanwhile, and what it still had to save is in line
    }
    if (store.inTransit) {
      // wait until not in transit; don't want to add to autosavequeue then
      // have queue cleared when intransit returns
      unqueued++;
      window.setTimeout(() => {
        unqueued--;
        this.doAutosave(qn, partnum, timeactive, since);
      }, 20);
      return;
    }
    store.somethingDirty = false;
    // this.clearAutosaveTimer()
    if (!store.autosaveQueue.hasOwnProperty(qn)) {
      store.autosaveQueue[qn] = [];
    }
    if (store.autosaveQueue[qn].indexOf(partnum) === -1) {
      store.autosaveQueue[qn].push(partnum);
    }
    store.autosaveTimeactive[qn] = timeactive;
    this.ensureAutosave();
  },
  ensureAutosave () {
    // save soon after a change, so nothing typed or picked sits unsaved
    if (autosaveTimer === null && Object.keys(store.autosaveQueue).length > 0) {
      autosaveTimer = window.setTimeout(() => { this.submitAutosave(true); }, 3000);
    }
  },
  clearAutosave (qns) {
    for (const i in qns) {
      if (store.autosaveQueue.hasOwnProperty(qns[i])) {
        delete store.autosaveQueue[qns[i]];
      }
    }
    if (Object.keys(store.autosaveQueue).length === 0) {
      this.clearAutosaveTimer();
    }
  },
  clearAutosaveTimer () {
    window.clearTimeout(autosaveTimer);
    autosaveTimer = null;
  },
  addAutosaveData (data, skip) {
    skip = skip || [];
    // adds autosave data to existing FormData
    const lastLoaded = {};
    const tosaveqn = {};
    let valstr;
    for (const qn in store.autosaveQueue) {
      if (skip.indexOf(qn) !== -1) {
        continue; // skip it
      }
      tosaveqn[qn] = store.autosaveQueue[qn];
      if (qn !== 'gen' && store.autosaveQueue[qn].length === 1 && store.autosaveQueue[qn][0] === 0) {
        // one part, might be single part
        valstr = window.imathasAssess.preSubmit(qn);
        if (valstr !== false) {
          data.append('qn' + qn + '-val', valstr);
        }
      }
      // build up regex to match the inputs for all the parts we want to save
      const regexpts = [];
      let subqn;
      for (const k in store.autosaveQueue[qn]) {
        const pn = store.autosaveQueue[qn][k];
        if (pn === 'sw') {
          workSent[qn] = this.workNow(qn);
          data.append('sw' + qn, workSent[qn]);
          continue;
        }
        if (pn === 0) {
          regexpts.push(qn);
        }
        subqn = (qn * 1 + 1) * 1000 + pn * 1;
        regexpts.push(subqn);
        valstr = window.imathasAssess.preSubmit(subqn);
        if (valstr !== false) {
          data.append('qn' + subqn + '-val', valstr);
        }
      }
      if (qn !== 'gen') {
        var regex = new RegExp('^(qn|tc|qs)(' + regexpts.join('\\b|') + '\\b)');
        window.$('#questionwrap' + qn).find('input,select,textarea').each(function (i, el) {
          if (el.name.match(regex)) {
            if ((el.type !== 'radio' && el.type !== 'checkbox') || el.checked) {
              if (el.type === 'file') {
                if (el.files.length === 0) {
                  data.append(el.name, '');
                } else {
                  data.append(el.name, el.files[0]);
                }
              } else {
                data.append(el.name, window.imathasAssess.preSubmitString(el.name, el.value));
              }
            }
          }
        });
        lastLoaded[qn] = lastLoadedTimes[qn].getTime();
      }
    }
    data.append('autosave-tosaveqn', JSON.stringify(tosaveqn));
    data.append('autosave-lastloaded', JSON.stringify(lastLoaded));
    data.append('autosave-verification', JSON.stringify(this.getVerificationData(tosaveqn)));
    if (store.assessInfo.displaymethod === 'full') {
      data.append('autosave-timeactive', '');
    } else {
      data.append('autosave-timeactive', JSON.stringify(store.autosaveTimeactive));
    }
  },
  markAutosavesDone () {
    for (const qn in store.autosaveQueue) {
      if (qn === 'gen') { 
        store.assessInfo.swgen = workSent.gen; // what was saved; more may have been written since
        if (store.work.gen === workSent.gen) {
          delete store.work.gen;
        }
        delete workSent.gen;
        continue;
      }
      for (const k in store.autosaveQueue[qn]) {
        if (store.assessInfo.questions[parseInt(qn)].hasOwnProperty('parts_entered')) {
          if (store.assessInfo.questions[parseInt(qn)].parts_entered.indexOf(store.autosaveQueue[qn][k]) === -1) {
            store.assessInfo.questions[parseInt(qn)].parts_entered.push(store.autosaveQueue[qn][k]);
          }
        }
      }
    }

    // clear autosave queue
    store.autosaveQueue = {};
  },
  submitAutosave (async) {
    store.somethingDirty = false;
    this.clearAutosaveTimer();
    if (Object.keys(store.autosaveQueue).length === 0) {
      return;
    }
    if (store.inTransit) {
      window.setTimeout(() => this.submitAutosave(async), 20);
      return;
    }
    store.inTransit = true;
    store.autoSaving = true;

    this.prepForSave(Object.keys(store.autosaveQueue));

    const data = new FormData();
    this.addAutosaveData(data);

    if (store.assessInfo.in_practice) {
      data.append('practice', true);
    }
    if (store.assessInfo.preview_all) {
      data.append('preview_all', true);
    }
    if (async === false && navigator.sendBeacon) {
      navigator.sendBeacon(
        store.APIbase + 'autosave.php' + store.queryString,
        data
      );
      store.inTransit = false;
      store.autoSaving = false;
      store.autosaveQueue = {};
      return;
    }
    window.$.ajax({
      url: store.APIbase + 'autosave.php' + store.queryString,
      type: 'POST',
      dataType: 'json',
      data: data,
      async: async,
      processData: false,
      contentType: false,
      xhrFields: {
        withCredentials: true
      },
      crossDomain: true
    })
      .done(response => {
        store.saveFailed = response.hasOwnProperty('error');
        if (response.hasOwnProperty('error')) {
          const arrived = Object.keys(store.autosaveQueue).filter((qn) => unsureSends[qn]);
          const sends = {};
          if (response.error === 'already_submitted' && arrived.length > 0) {
            // an answer that seemed not to have been sent was scored; show that result, and save the others next
            store.saveFailed = false;
            arrived.forEach((qn) => {
              this.noteAnswer(qn, 'arrived');
              sends[qn] = { answers: unsureSends[qn], sure: false };
            });
            this.clearAutosave(arrived);
            for (const qn in response.questions) {
              if (!arrived.includes(qn)) {
                delete response.questions[qn];
              }
            }
          } else {
            this.handleError(response.error);
          }
          if (response.error === 'already_submitted') {
            delete response.error;
            response = this.processSettings(response);
            this.copySettings(response, sends);
          }
          return;
        } else if (response.hasOwnProperty('warning')) {
          this.handleError(response.warning);
        }
        if (response.autosave === 'done') {
          this.markAutosavesDone();
          delete response.autosave;
        }
        response = this.processSettings(response);
        this.copySettings(response);
      })
      .fail((xhr, textStatus, errorThrown) => {
        store.saveFailed = true;
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
        store.autoSaving = false;
        if (!store.saveFailed) {
          this.ensureAutosave();
        }
      });
  },
  handleTimelimitUp () {
    if (store.assessInfo.has_active_attempt) {
      // submit dirty questions and end attempt
      store.errorMsg = 'timesup_submitting';
      this.prepForSave('all');
      setTimeout(() => {
        const tosub = Object.keys(this.getChangedQuestions());
        this.submitQuestion(tosub, true);
      }, 1000);
    }
    // store.timelimit_expired = true;
  },
  handleShowworklimitUp () {
    if (typeof window.tinyMCE !== 'undefined') { window.tinyMCE.triggerSave(); }
    store.errorMsg = 'workafter_submitting';
    store.showwork_expired = true;
    setTimeout(() => {
      this.submitWork();
    }, 1000);
  },
  handleDueDate () { // due date has hit
    actions.submitAutosave();
    store.show_enddate_dialog = true;
  },
  endAssess (callback) {
    store.somethingDirty = false;
    this.clearAutosaveTimer();
    window.MQeditor.resetEditor();
    window.imathasAssess.clearTips();
    if (store.inTransit) {
      window.setTimeout(() => this.endAssess(callback), 20);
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
        response = this.processSettings(response);
        this.copySettings(response);
        store.inProgress = false;
        if (typeof callback === 'function') {
          callback();
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  getScores (callback) {
    if (store.inTransit) {
      window.setTimeout(() => this.getScores(callback), 20);
      return;
    }
    store.inTransit = true;
    window.$.ajax({
      url: store.APIbase + 'getscores.php' + store.queryString,
      type: 'GET',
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
        response = this.processSettings(response);
        this.copySettings(response);
        if (typeof callback === 'function') {
          callback();
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  getQuestions () {
    if (store.inTransit) {
      window.setTimeout(() => this.getQuestions(), 20);
      return;
    }
    store.inTransit = true;
    window.$.ajax({
      url: store.APIbase + 'getquestions.php' + store.queryString,
      type: 'GET',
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
        response = this.processSettings(response);
        this.copySettings(response);
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  redeemLatePass (callback) {
    if (store.inTransit) {
      window.setTimeout(() => this.redeemLatePass(callback), 20);
      return;
    }
    store.inTransit = true;
    window.$.ajax({
      url: store.APIbase + 'uselatepass.php' + store.queryString,
      type: 'POST',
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
        response = this.processSettings(response);
        this.copySettings(response);
        if (typeof callback === 'function') {
          callback();
        } else {
          Router.push('/');
        }
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  routeToStart () {
    Router.push('/');
  },
  setLivepollStatus (data) {
    if (store.inTransit) {
      window.setTimeout(() => this.setLivepollStatus(data), 20);
      return;
    }
    store.inTransit = true;
    store.errorMsg = null;
    window.$.ajax({
      url: store.APIbase + 'livepollstatus.php' + store.queryString,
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
        response = this.processSettings(response);
        this.copySettings(response);
      })
      .fail((xhr, textStatus, errorThrown) => {
        this.handleError(textStatus === 'parsererror' ? 'parseerror' : 'noserver');
      })
      .always(response => {
        store.inTransit = false;
      });
  },
  getVerificationData (qns) {
    const out = {};
    const byQuestion = (store.assessInfo.submitby === 'by_question');
    const assessRegen = store.assessInfo.prev_attempts.length;
    for (const qn in qns) {
      if (qn === 'gen') { continue; }
      const parttries = [];
      const qdata = store.assessInfo.questions[qn];
      // before the first try the server lists only part 1. Count every part, so that an answer to a later part
      // sent twice is told apart from a second try at it
      const parts = Math.max(qdata.parts.length, qdata.answeights ? qdata.answeights.length : 0);
      for (let pn = 0; pn < parts; pn++) {
        parttries[pn] = qdata.parts[pn] ? qdata.parts[pn].try : 0;
      }
      out[qn] = {
        tries: parttries,
        regen: byQuestion ? qdata.regen : assessRegen
      };
    }
    return out;
  },
  getHasShowworkAfter () {
    let hasShowWorkAfter = false;
    for (let k = 0; k < store.assessInfo.questions.length; k++) {
      if (store.assessInfo.questions[k].showwork & 2) {
        hasShowWorkAfter = true;
        store.assessInfo.showwork_after = true;
        break;
      }
    }
    if ((store.assessInfo.singleshowwork & 8) &&  // single showwork after
        (store.assessInfo.singleshowwork & 2)) {
        hasShowWorkAfter = true;
    }
    return hasShowWorkAfter;
  },
  setInitValue (qn, fieldname, val) {
    if (!store.initValues.hasOwnProperty(qn)) {
      store.initValues[qn] = {};
    }
    // only record initvalue if we don't already have one
    let pn = 0;
    const m = fieldname.match(/^(qs|qn|tc)(\d+)/);
    const qref = m[2];
    if (qref > 1000) {
      pn = qref % 1000;
    }
    // for draw questions, overwrite blank to the expected blank format
    if (store.assessInfo.questions[qn].jsparams[qref].qtype === 'draw' && val === '') {
      val = ';;;;;;;;';
    }
    if (store.assessInfo.questions[qn].hasOwnProperty('usedautosave') &&
      store.assessInfo.questions[qn].usedautosave.indexOf(pn) !== -1
    ) {
      // was loaded from autosave, so don't record as init initValue
      return;
    }

    if (!store.initValues[qn].hasOwnProperty(fieldname)) {
      store.initValues[qn][fieldname] = val;
    }
  },
  getInitValue (qn, fieldname) {
    if (!store.initValues.hasOwnProperty(qn)) {
      return '';
    } else if (!store.initValues[qn].hasOwnProperty(fieldname)) {
      return '';
    } else {
      return store.initValues[qn][fieldname];
    }
  },
  /*
   * Compare two HTML strings by parsed DOM, so differences in entity
   * encoding (&amp;), attribute order, and self-closing slashes are ignored.
   */
  htmlEquivalent (a, b) {
    if (typeof a !== 'string' || typeof b !== 'string' ||
      a.indexOf('<') === -1 || b.indexOf('<') === -1
    ) {
      return false;
    }
    // DOMParser gives an inert document: no scripts run, no resources load
    const parser = new DOMParser();
    const d1 = parser.parseFromString(a.trim(), 'text/html').body;
    const d2 = parser.parseFromString(b.trim(), 'text/html').body;
    d1.normalize();
    d2.normalize();
    return d1.isEqualNode(d2);
  },
  clearInitValue (qn) {
    store.initValues[qn] = {};
  },
  getInitTimeactive (qn) {
    if (store.assessInfo.questions[qn].hasOwnProperty('autosave_timeactive')) {
      var timeactive = store.assessInfo.questions[qn].autosave_timeactive;
      // set to 0 to indicate it's used
      store.assessInfo.questions[qn].autosave_timeactive = 0;
      return timeactive;
    }
    return 0;
  },
  setRendered (qn, value) {
    if (store.assessInfo) {
      store.assessInfo.questions[qn].rendered = value;
    }
  },
  getChangedQuestions (qns, { forSubmission = true } = {}) {
    if (typeof qns !== 'object') {
      if (!store.assessInfo.hasOwnProperty('questions')) {
        return {};
      }
      qns = [];
      for (let qn = 0; qn < store.assessInfo.questions.length; qn++) {
        qns.push(qn);
      }
    }
    const changed = {};
    let m;
    for (let k = 0; k < qns.length; k++) {
      const qn = qns[k];

      if (store.assessInfo.questions[qn].showwork && this.workChanged(qn)) {
        changed[qn] = [];
      }
      var regex = new RegExp('^(qn|tc|qs)(' + qn + '\\b|' + (qn * 1 + 1) + '\\d{3})');
      const cleared = [];
      const filled = [];
      const questionSelector = '#questionwrap' + qn + (forSubmission ? '' : ':not([data-readonly-question])');
      window.$(questionSelector).find('input,select,textarea').each(function (i, el) {
        if ((m = el.name.match(regex)) !== null) {
          let thisChanged = false;
          if (el.type === 'radio' || el.type === 'checkbox') {
            if (el.checked && el.value !== actions.getInitValue(qn, el.name)) {
              thisChanged = true;
            } else if (!el.checked && el.value === actions.getInitValue(qn, el.name)) {
              thisChanged = true;
            }
          } else if (el.type === 'file' && document.getElementById(el.name + '-autosave') !== null) {
            thisChanged = true; // file with autosave input
          } else {
            const curVal = el.value.trim();
            if (curVal === '' && actions.getInitValue(qn, el.name) !== '') {
              cleared.push(m[2]); // with the other cells of its answer still filled, that is another answer
            } else if (curVal !== '') {
              filled.push(m[2]);
            }
            if (curVal !== '' && curVal !== actions.getInitValue(qn, el.name) &&
              !(el.tagName === 'TEXTAREA' && actions.htmlEquivalent(curVal, actions.getInitValue(qn, el.name)))
            ) {
              thisChanged = true;
            }
          }
          if (thisChanged) {
            if (!changed.hasOwnProperty(qn)) {
              changed[qn] = [];
            }
            let pn = 0;
            const qidnum = parseInt(m[2]);
            if (qidnum > 1000) {
              pn = qidnum % 1000;
            }
            if (changed[qn].indexOf(pn) === -1) {
              changed[qn].push(pn);
            }
          }
        }
      });
      for (const ref of cleared) {
        const pn = parseInt(ref) > 1000 ? parseInt(ref) % 1000 : 0;
        if (filled.includes(ref) && !changed[qn]?.includes(pn)) {
          changed[qn] = [...(changed[qn] || []), pn];
        }
      }
      // look to see if any have submitblank set
      if (forSubmission && store.assessInfo.questions[qn].hasOwnProperty('jsparams')) {
        const curqparams = store.assessInfo.questions[qn].jsparams;
        for (const qref in curqparams) {
          if (curqparams.submitall ||
            (qref.match(/\d/) && curqparams[qref].hasOwnProperty('submitblank'))
          ) {
            let pn = 0;
            if (qref > 1000) {
              pn = qref % 1000;
            }
            if (!changed.hasOwnProperty(qn)) {
              changed[qn] = [];
            }
            if (changed[qn].indexOf(pn) === -1) {
              changed[qn].push(pn);
            }
          }
        }
      }
    }
    return changed;
  },
  // Timed/passworded assessments: only one session may own the attempt. The
  // server refuses other sessions once they've taken over, but the page would
  // keep showing the questions, so we ping regularly and cover the page if
  // the pings fail or the attempt has been claimed elsewhere. The overlay delay
  // is shorter than the server's stale time, so the questions are always
  // covered before another session can take over.
  startHeartbeat (interval, overlayAfter) {
    this.stopHeartbeat();
    store.claimOffline = false;
    store.claimLost = false;
    // monotonic clock, so changing the system clock doesn't help
    let lastOk = performance.now();
    const check = () => {
      if (!store.inProgress) {
        this.stopHeartbeat();
        return;
      }
      store.claimOffline = (performance.now() - lastOk > overlayAfter * 1000);
    };
    const beat = () => {
      if (!store.inProgress) {
        this.stopHeartbeat();
        return;
      }
      window.$.ajax({
        url: store.APIbase + 'heartbeat.php' + store.queryString,
        dataType: 'json',
        xhrFields: {
          withCredentials: true
        },
        crossDomain: true
      })
        .done(response => {
          if (response.hasOwnProperty('error')) {
            if (response.error === 'attempt_in_use') {
              this.handleError(response.error);
            } else if (response.error === 'no_session') {
              store.errorMsg = null;
              this.handleError(response.error);
            }
            return;
          }
          lastOk = performance.now();
          store.claimOffline = false;
        })
        .always(() => {
          check();
          schedule(); // retry after failures too
        });
    };
    // (re)start the countdown to the next ping
    const schedule = () => {
      if (heartbeatAjaxHandler === null) {
        return; // stopped
      }
      window.clearTimeout(heartbeatTimer);
      heartbeatTimer = window.setTimeout(beat, interval * 1000);
    };
    // Successful requests to endpoints that verify the claim (common_start.php)
    // refresh it server-side, so they count as a heartbeat and push back the
    // next ping.
    heartbeatAjaxHandler = (event, xhr, settings, data) => {
      const url = settings.url || '';
      if (url.indexOf(store.APIbase) === 0 &&
        url.indexOf('loadassess.php') === -1 && // doesn't check the claim
        data && typeof data === 'object' && !data.hasOwnProperty('error')
      ) {
        lastOk = performance.now();
        store.claimOffline = false;
        schedule();
      }
    };
    window.$(document).on('ajaxSuccess', heartbeatAjaxHandler);
    schedule();
    heartbeatCheckTimer = window.setInterval(check, 5000);
    // background tabs throttle timers, and sleeping devices stop them
    heartbeatVisHandler = () => {
      if (document.visibilityState === 'visible') {
        check();
        beat();
      }
    };
    document.addEventListener('visibilitychange', heartbeatVisHandler);
    // release the claim when leaving the page, so the student can pick the
    // assessment back up elsewhere without waiting for it to go stale
    heartbeatLeaveHandler = () => {
      if (navigator.sendBeacon) {
        navigator.sendBeacon(store.APIbase + 'releaseclaim.php' + store.queryString);
      }
    };
    window.addEventListener('pagehide', heartbeatLeaveHandler);
  },
  stopHeartbeat () {
    window.clearTimeout(heartbeatTimer);
    window.clearInterval(heartbeatCheckTimer);
    heartbeatTimer = null;
    heartbeatCheckTimer = null;
    if (heartbeatAjaxHandler !== null) {
      window.$(document).off('ajaxSuccess', heartbeatAjaxHandler);
      heartbeatAjaxHandler = null;
    }
    if (heartbeatVisHandler !== null) {
      document.removeEventListener('visibilitychange', heartbeatVisHandler);
      heartbeatVisHandler = null;
    }
    if (heartbeatLeaveHandler !== null) {
      window.removeEventListener('pagehide', heartbeatLeaveHandler);
      heartbeatLeaveHandler = null;
    }
    store.claimOffline = false;
  },
  handleError (error) {
    if (error === 'attempt_in_use' && store.inProgress) {
      // lost the attempt mid-way; permanent overlay, not a dismissable dialog
      this.stopHeartbeat();
      store.claimLost = true;
      return;
    }
    if (store.assessInfo?.is_lti &&
      error === 'no_session'
    ) {
      error = 'lti_no_session';
    }
    store.errorMsg = error;
  },
  updateTreeReader () {
    let qAttempted = 0;
    for (const i in store.assessInfo.questions) {
      if (store.assessInfo.questions[i].try > 0) {
        qAttempted++;
      }
    }
    let status = 0;
    if (qAttempted === store.assessInfo.questions.length) {
      status = 2;
    } else if (qAttempted > 0) {
      status = 1;
    }
    try {
      top.updateTRunans(store.aid, status);
    } catch (e) {
      // empty
    }
  },
  enableMQ () {
    store.enableMQ = true;
    window.imathasAssess.clearLivePreviewTimeouts();
    window.$('input[type=button][id^=pbtn],button[id^=pbtn]').hide();
    window.$('span[id^=p] span[id^=lpbuf]').empty();
    window.MQeditor.toggleMQAll('input[data-mq]', true);
    window.imathasAssess.toggleMQfillins(true);
  },
  disableMQ () {
    store.enableMQ = false;
    window.$('input[type=button][id^=pbtn],button[id^=pbtn]').show().trigger('click');
    window.MQeditor.toggleMQAll('input[data-mq]', false);
    window.imathasAssess.toggleMQfillins(false);
  },
  copySettings (response, sends = {}) {
    // sends: by question, the answers of which this may be the result, and whether it surely is
    // overwrite existing questions with new data
    if (response.hasOwnProperty('questions')) {
      if (!store.assessInfo.hasOwnProperty('questions')) {
        store.assessInfo.questions = [];
      }
      for (const i in response.questions) {
        const iint = parseInt(i);
        if (response.questions[i].category === null &&
          store.assessInfo.questions.hasOwnProperty(iint) &&
          store.assessInfo.questions[iint].hasOwnProperty('category')
        ) {
          response.questions[i].category = store.assessInfo.questions[iint].category;
        }
        if (response.has_active_attempt !== false) { // otherwise it was all turned in
          this.noteLanding(iint, response.questions[i], sends[iint] || { answers: [], sure: false });
        }
        store.assessInfo.questions[iint] = response.questions[i];
      }
      delete response.questions;
    }
    // copy other settings from response to store
    store.assessInfo = Object.assign({}, store.assessInfo, response);
  },
  processSettings (data) {
    if (data.hasOwnProperty('questions')) {
      for (const i in data.questions) {
        const thisq = data.questions[i];

        data.questions[i].canretry = (thisq.try < thisq.tries_max);
        data.questions[i].canretry_primary = data.questions[i].canretry;
        data.questions[i].tries_remaining = thisq.tries_max - thisq.try;
        if (!data.questions[i].did_jump_to_ans && thisq.hasOwnProperty('parts')) {
          let trymin = 1e10;
          let trymax = 0;
          let canretrydet = false;
          for (const pn in thisq.parts) {
            const remaining = thisq.tries_max - thisq.parts[pn].try;
            const parthasnoval = (thisq.hasOwnProperty('answeights') &&
             parseFloat(thisq.answeights[pn]) === 0) ||
              (thisq.parts[pn].hasOwnProperty('points_possible') &&
              parseFloat(thisq.parts[pn].points_possible) === 0);
            // fixed for if answeights[0] = 0 on first load
            if (remaining < trymin && (!parthasnoval || (parseInt(pn) === 0 && parseInt(thisq.try) === 0))) {
              trymin = remaining;
            }
            if (remaining > trymax && (!parthasnoval || (parseInt(pn) === 0 && parseInt(thisq.try) === 0))) {
              trymax = remaining;
            }
            if (remaining > 0 &&
              (!thisq.parts[pn].hasOwnProperty('rawscore') ||
                thisq.parts[pn].rawscore < 1 ||
                thisq.parts[pn].req_manual
              )
            ) {
              canretrydet = true;
            }
          }
          data.questions[i].canretry_primary = canretrydet;
          if (trymin !== trymax) {
            data.questions[i].tries_remaining_range = [trymin, trymax];
          }
        }
        if (thisq.hasOwnProperty('regens_max') !== 'undefined' && thisq.regen < thisq.regens_max - 1) {
          data.questions[i].canregen = true;
          data.questions[i].regens_remaining = thisq.regens_max - thisq.regen - 1; // -1 to adjust to current version
        } else {
          data.questions[i].canregen = false;
          data.questions[i].regens_remaining = 0;
        }
        data.questions[i].has_details = (thisq.hasOwnProperty('parts') && (
          thisq.parts.length > 1 || (
            thisq.parts[0].hasOwnProperty('penalties') &&
            thisq.parts[0].penalties.length > 0
          ))
        );
        if (data.questions[i].withdrawn !== 0) {
          data.questions[i].canretry = false;
          data.questions[i].tries_remaining = 0;
          data.questions[i].canregen = false;
          data.questions[i].regens_remaining = 0;
        }
        // if conditional and out of tries, set hasseqnext to false
        if (data.questions[i].jsparams && 
            data.questions[i].jsparams.hasseqnext &&
            data.questions[i].jsparams.submitall &&
            data.questions[i].try == data.questions[i].tries_max
        ) {
          data.questions[i].jsparams.hasseqnext = false;
        }

        lastLoadedTimes[i] = new Date();
      }
    }
    if (data.hasOwnProperty('showscores')) {
      data.show_scores_during = (data.showscores === 'during');
    }
    if (data.hasOwnProperty('regen')) {
      data.regens_remaining = (data.regens_max - data.regen - 1);
    }
    if (data.hasOwnProperty('enableMQ')) {
      store.enableMQ = data.enableMQ;
    }
    if (data.hasOwnProperty('enddate_in') && data.enddate_in > 0 &&
      timelimitTimer === null &&
      data.enddate_in < 20 * 24 * 60 * 60 // over 20 days causes int overlow
    ) {
      window.clearTimeout(enddateTimer);
      const now = new Date().getTime();
      const dueat = data.enddate_in * 1000;
      data.enddate_local = now + dueat;
      enddateTimer = setTimeout(() => { this.handleDueDate(); }, dueat);
    }
    if (data.hasOwnProperty('showwork_cutoff_in')) {
      window.clearTimeout(showworkTimer);
      const now = new Date().getTime();
      const expires = data.showwork_cutoff_in * 1000;
      data.showwork_local_cutoff_expires = now + expires;
      if (expires > 0) {
        showworkTimer = setTimeout(() => { this.handleShowworklimitUp(); }, expires);
        store.showwork_expired = false;
      } else {
        store.showwork_expired = true;
      }
    }
    if (data.hasOwnProperty('timelimit_expiresin')) {
      window.clearTimeout(timelimitTimer);
      window.clearTimeout(enddateTimer); // no need for it w timelimit timer
      const now = new Date().getTime();
      if (data.hasOwnProperty('timelimit_expires')) {
        if (data.timelimit_expires === data.enddate) {
          store.timelimit_restricted = 1;
        } else if (data.timelimit_grace === data.enddate) {
          store.timelimit_restricted = 2;
        }
      }
      const expires = data.timelimit_expiresin * 1000;
      const grace = data.timelimit_gracein * 1000;

      data.timelimit_local_expires = now + expires;
      if (grace > 0) {
        data.timelimit_local_grace = now + grace;
      } else {
        data.timelimit_local_grace = 0;
      }
      if (expires > 0) {
        if (data.timelimit_gracein > 0) {
          timelimitTimer = setTimeout(() => { this.handleTimelimitUp(); }, grace);
        } else {
          timelimitTimer = setTimeout(() => { this.handleTimelimitUp(); }, expires);
        }
        store.timelimit_expired = false;
        store.timelimit_grace_expired = false;
      } else {
        store.timelimit_expired = true;
        store.timelimit_grace_expired = true;
        if (data.timelimit_gracein > 0) {
          if (grace > 0) {
            timelimitTimer = setTimeout(() => { this.handleTimelimitUp(); }, grace);
            store.timelimit_grace_expired = false;
          }
        }
      }
    } else if (data.timelimit > 0) { // haven't started timed assessment yet
      if (data.enddate_in < data.timelimit) {
        store.timelimit_restricted = 1;
      } else if (data.enddate_in < data.timelimit + data.overtime_grace) {
        store.timelimit_restricted = 2;
      } else {
        store.timelimit_restricted = 0;
      }
    }
    if (data.hasOwnProperty('questions') && data.hasOwnProperty('interquestion_text')) {
      // map and override previous interquestion_text, if map defined
      mapInterquestionTexts(data, data.questions);
    }
    if (data.hasOwnProperty('interquestion_text')) {
      mapInterquestionPages(data, data.questions);
    }
    if (data.hasOwnProperty('noprint') && data.noprint === 1) {
      // want to block printing - inject print styles
      const styleEl = document.createElement('style');
      styleEl.type = 'text/css';
      styleEl.media = 'print';
      styleEl.innerText = 'body { display: none;}';
      document.head.appendChild(styleEl);
    }
    if (data.hasOwnProperty('livepoll_server') && store.livepollServer === '') {
      // inject socket script.
      const scriptEl = document.createElement('script');
      scriptEl.src = 'https://' + data.livepoll_server + '/socket.io/socket.io.js';
      document.head.appendChild(scriptEl);
      // save for later
      store.livepollServer = data.livepoll_server;
    }
    if (data.hasOwnProperty('useMQ')) {
      if (data.useMQ === true && !store.enableMQ) {
        this.enableMQ();
      } else if (data.useMQ === false && store.enableMQ) {
        this.disableMQ();
      }
    }
    if (data.hasOwnProperty('name')) {
      window.document.title = data.name;
    }
    return data;
  }
};
