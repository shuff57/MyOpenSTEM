'use strict';

import {practiceOption,practiceControl,practiceInfo,practiceNotice} from './stemstudio-worksheet-practice.js?v=1';
import {previewActivity} from './stemstudio-activity-preview.js?v=28';
import {publishedPicker,clearPublishedReview} from './stemstudio-published.js?v=1';
import {trialControls} from './stemstudio-trial.js?v=22';
import {changePlotType,describePlot,plotControls,plotProblem} from './stemstudio-plot-grading.js?v=1';
import {sketchOptions} from './stemstudio-sketch.js?v=1';
import {markFigureAnswerReview} from './stemstudio-illustration-review.js?v=2';
import {cylinderKeyCheck} from './stemstudio-cylinder.js?v=3';
import {balancePartPoints} from './stemstudio-weights.js?v=2';
import {textAnswerPrompt} from './stemstudio-part-answers.js?v=27';
import {wholePoints,partCents,validBestOf,pointProblem,checkSourcePoints,resetPointApproval,partPointSummary} from './stemstudio-credits.js?v=1';
import {optionalScoring} from './stemstudio-optional.js?v=1';
import {activityTools,isActivity} from './stemstudio-activities.js?v=37';
import {progressText,reviewMessage,holdReason,pageReference,importSummary,pageRecovery,tableCellNeedsKey,tableApproval,resetTableApproval} from './stemstudio-review.js?v=42';
import {reorderLayout,sharedBlankTool} from './stemstudio-shared-blank.js?v=37';
import {referenceTool} from './stemstudio-question-reference.js?v=34';
import {decayReview} from './stemstudio-elements.js?v=1';
import {printedNameControls} from './stemstudio-printed-names.js?v=1';
import {labelApproval} from './stemstudio-label-context.js?v=11';
import {flowerQuestionIssue} from './stemstudio-flower-sheet.js?v=1';
import {costLabels, importCounter} from './stemstudio-cost.js?v=6';
import {draftSession} from './stemstudio-session.js?v=16';
import {thermometerKeyCheck} from './stemstudio-thermometer.js?v=8';
import {builder} from './stemstudio-builder.js?v=113';
import {worksheetReview} from './stemstudio-worksheet-review.js?v=50';
import {figureScope,sourceFigureIssue} from './stemstudio-figure-context.js?v=5';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';
import {cellGrading,suggestedTableMarker,worksheetRow,tableAnswerContext,recordTableModes} from './stemstudio-cell-grading.js?v=13';
import {mountRoundedMassReview} from './stemstudio-rounded-mass.js?v=11';
import {mountMassBlocks} from './stemstudio-mass-blocks.js?v=8';
import {numericReview} from './stemstudio-numeric-review.js?v=11';
import {expressionReview} from './stemstudio-expression-review.js?v=1';
import {angleDirections} from './stemstudio-angle-directions.js?v=10';
import {numberPrecision,validTolerance} from './stemstudio-precision.js?v=13';
import {angleAnswerTool} from './stemstudio-angle-answer.js?v=10';
import {bareAngleCrop} from './stemstudio-angle-context.js?v=2';
import {angleRedrawKeyCheck} from './stemstudio-angle-redraw.js?v=13';
import {mountTableTransfer} from './stemstudio-table-transfer.js?v=4';
import {reviewFigureKeys} from './stemstudio-figure-keys.js?v=6';
import {specimenParts,specimenStarterConflict} from './stemstudio-specimen.js?v=12';
import {moleculeModels} from './stemstudio-molecule-models.js?v=1';
import {mergeImportNotes} from './stemstudio-review-notes.js?v=1';
import {appendSourceLinks,sourceMembership,sourceReconnect,sourceRequest} from './stemstudio-source-links.js?v=2';
import {balanceReview,hasCoefficientFields} from './stemstudio-balance-review.js?v=1';
import {atomicReview} from './stemstudio-atomic-review.js?v=3';
import {acceptancePanel} from './stemstudio-acceptance.js?v=2';
import {sendCorrectionPages} from './stemstudio-page-source.js?v=1';
import {fixTool} from './stemstudio-fix.js?v=4';
import {parityTool} from './stemstudio-parity.js?v=1';

(() => {
    const root = document.getElementById('stem-studio');
    const byId = id => document.getElementById('studio-' + id);
    const renderWorksheetTex = window.setupKatexTexRenderer?.();
    const blankQuestion = () => ({type: 'number', title: '', prompt: '', points: 1, number: ''});
    const draftReady = root.dataset.draftReady === '1';
    const maxPdfRange = Number(root.dataset.pdfMaxRange);
    const maxPdfBytes = Number(root.dataset.pdfMaxBytes);
    const state = {
        draft: {title: '', questions: []}, draftRev: 0, settingsRev: 0, sheetRev: 0,
        sheet: null, shelf: [], shelfFigures: {}, history: [], grades: [], gradeRevision: 0, gradingEnabled: false, busy: false,
        rubricOverrides: {}, rubricEditors: null, requireWrittenRubrics: false, courseBooks: [], coursePdfs: []
    };
    let gradePoll;
    let gradeRequest = 0;
    let gradeQueueSignature = '';
    let composer = {turns: [], targets: [], originals: [], proposal: null};
    const bookBank = {data: null, running: false, paused: false, loading: false, selection: 0};
    const types = Object.fromEntries([...byId('compose').elements.type.options].slice(1)
        .map(option => [option.value, option.textContent]));
    types.plot = 'Graph or construct';
    types.table = 'Table with graded cells';
    // Source files belong to this tab only. A draft may combine several uploads.
    const cropSources = new WeakMap();
    const reviewedLabels=sourceMembership();
    let parity,mountFix;
    const editor = builder({flagExtra:(items,only,cards,base)=>parity ? parity.flag(items,only,cards,base) : base,
        root, byId, node, field, button, state, run, api, message, invalidateDraft, renderDraft, cropSources, rememberApproved,
        renderEngineCheck, importMeter:()=>counter, sameSavedSource:items=>reconnect.together(items),
        rememberLabels:groups=>reviewedLabels.remember(state.draft.questions,groups),
        sameReviewedLabels:items=>reviewedLabels.together(state.draft,items,cropSources)});
    const refreshReviewPanel=worksheetReview({byId,state,root,node,button});
    // Undo and Redo bring back a draft this page already had, approvals included.
    function restoredDraft() {
        state.draft.questions.forEach(rememberApproved);
        state.draft.questions.forEach(rememberHold);
        invalidateDraft();
    }
    const session=draftSession({state,cropSources,byId,api,message,renderDraft,invalidateDraft:restoredDraft,renderEngineCheck,
        showApprovalIssues(issues) {
            for (const {index,reason} of issues) reviewChanges.get(state.draft.questions[index])?.(reason);
            editor.summary();
            refreshWorksheetReview();
        }});
    const {guardPendingFigure}=session;
    parity=parityTool({byId,node,button,state,session,api,cropSources,openSource,summary:()=>editor.summary(),
        enabled:root.dataset.redraw==='1'});
    mountFix=fixTool({root,byId,node,button,field,state,session,api,message,cropSources,renderTex:renderWorksheetTex,
        openSource,invalidateDraft,renderDraft});
    const refreshNumeric=numericReview({byId,state,root,node,field,button,guardPendingFigure,cropSources,invalidateDraft,renderDraft,message});
    const directions=angleDirections({byId,state,root,node,field,button,guardPendingFigure,cropSources,api,
        imageUrl:editor.imageUrl,invalidateDraft,renderDraft,message});
    function refreshWorksheetReview() {
        refreshReviewPanel();
        refreshNumeric();
        directions.refresh();
    }
    const editActivity = activityTools({root,byId,node,button,field,api,run,editor,state,invalidateDraft,session,message,renderDraft});
    const fields = {
        number: {number: 'Correct number'},
        numfunc: {expression: 'Correct expression', variables: 'Variables', domainmin: 'Domain minimum', domainmax: 'Domain maximum'},
        chemeqn: {equation: 'Balanced equation'},
        string: {blankanswer: 'Correct text', blankalt1: 'Alternate answer', blankalt2: 'Alternate answer', casesensitive: 'Case sensitive'},
        choices: {correct: 'Correct option', wrong1: 'Distractor 1', wrong2: 'Distractor 2', wrong3: 'Distractor 3'},
        multans: {correct: 'Correct option', correct2: 'Correct option 2', correct3: 'Correct option 3', correct4: 'Correct option 4',
            correct5: 'Correct option 5', correct6: 'Correct option 6', wrong1: 'Distractor 1', wrong2: 'Distractor 2', wrong3: 'Distractor 3',
            wrong4: 'Distractor 4', wrong5: 'Distractor 5', wrong6: 'Distractor 6'},
        matching: {item1: 'Item 1', match1: 'Match 1', item2: 'Item 2', match2: 'Match 2', item3: 'Item 3', match3: 'Match 3', item4: 'Item 4', match4: 'Match 4'},
        trig: {wave: 'Function (sin or cos)', amplitude: 'Amplitude', midline: 'Midline', gradeaxes: 'Grade scale', gradebounds: 'Grade bounds'}
    };

    // Bind review to the saved question, independent of which UI event made
    // the change. A select can emit input before change, and a toolbar can
    // edit several fields with no input at all. Save one undo step for both
    // the edit and its invalidation, and leave navigation alone.
    const reviewChanges=new WeakMap();
    // Several tools replace a card with an edited copy, which carries the old
    // approval along. A new object keeps it only if the teacher's approval has
    // been seen on exactly this content, as after Undo.
    const approvedContent=new Set();
    const reviewState=['approved','answerVerified','verified','verification','answerSeal','answerCheck','sourceCheck'];
    const contentOf=item=>JSON.stringify(item,(key,value)=>reviewState.includes(key)?undefined:value);
    function rememberApproved(item) {
        if (item.worksheetImport && item.approved===true) approvedContent.add(contentOf(item));
    }
    function dropCarriedApproval(item) {
        if (!item.worksheetImport || item.approved!==true || approvedContent.has(contentOf(item))) return;
        item.approved=item.verified=item.answerVerified=false;
        delete item.answerSeal;
        delete item.answerCheck;
        delete item.sourceCheck;
        delete item.verification;
    }
    // A "Cannot be assigned yet" hold describes the content it was raised on.
    // Once a card is edited its notices go; checking states any problem afresh.
    const heldContent=new Set();
    const heldOf=item=>JSON.stringify(item,(key,value)=>
        [...reviewState,'compileHold','sourceWarning','title','librarySection'].includes(key)?undefined:value);
    function rememberHold(item) {
        if (item.compileHold) heldContent.add(heldOf(item));
    }
    function releaseCompileHold(item) {
        if (!item.compileHold || heldContent.has(heldOf(item))) return;
        let warning=item.sourceWarning || '';
        for (const notice of item.compileHold.notices || [])
            warning=warning.replaceAll(notice+' ','').replaceAll(notice,'');
        delete item.compileHold;
        if (warning.trim()) item.sourceWarning=warning.trim();
        else delete item.sourceWarning;
    }
    // The boxes a margin can sit on, in the order the server numbers them.
    function marginBoxes(item) {
        if (item.type==='table') return (item.table?.rows || []).flatMap((row,r)=>
            r && Array.isArray(row) ? row.filter(cell=>cell && typeof cell==='object') : []);
        return item.type==='multipart' ? item.parts || [] : [item];
    }
    const marginKey=(box,item)=>String((item.type==='table' ? box.answer :
        (box.type || item.type)==='numfunc' ? box.expression : box.number) ?? '').trim();
    // A margin belongs to one key. Editing the key, or setting another rule,
    // removes it, so typing the old key again does not bring it back.
    function dropStaleMargins(item) {
        const boxes=marginBoxes(item);
        for (const box of new Set([item,...boxes])) {
            if (!box?.roundMatch) continue;
            if (!boxes.includes(box) || box.roundMatch.key!==marginKey(box,item) || box.grading || box.sigfigs ||
                Number(box.tolerance || 0)!==0) delete box.roundMatch;
        }
    }
    function setMargin(item,index,key,choice,on) {
        const box=marginBoxes(item)[index];
        if (!box || marginKey(box,item)!==key) return false;
        const match=box.roundMatch?.key===key ? {...box.roundMatch} : {key};
        for (const [name,value] of Object.entries(choice)) {
            if (on) match[name]=value;
            else delete match[name];
        }
        if (Object.keys(match).length>1) box.roundMatch=match;
        else delete box.roundMatch;
        return true;
    }
    const marginText=match=>[match.places==null ? '' : 'answers that round to '+match.key+' also count',
        match.also?.length ? match.also.join(', ')+' also accepted' : ''].filter(Boolean).join(' · ');
    function node(tag, text, parent) {
        const el = document.createElement(tag);
        if (text != null) el.textContent = text;
        if (parent) parent.append(el);
        return el;
    }

    function button(text, parent, click) {
        const el = node('button', text, parent);
        el.type = 'button';
        el.addEventListener('click', click);
        return el;
    }

    function field(parent, label, value, change, options = {}) {
        const wrap = node('label', label, parent);
        const input = node(options.choices ? 'select' : options.rows ? 'textarea' : 'input', null, wrap);
        if (options.choices) {
            for (const [key, text] of Object.entries(options.choices)) {
                node('option', text, input).value = key;
            }
        } else if (options.rows) {
            input.rows = options.rows;
        } else {
            input.type = options.type || 'text';
            if (options.type === 'number') {
                input.min = options.min ?? 0;
                input.max = options.max ?? 9998;
                input.step = options.step || 'any';
            }
        }
        if (input.type === 'checkbox') {
            input.checked = value === true || value === 1 || (typeof value === 'string' && value.trim() === '1');
            wrap.className = 'studio-inline';
        } else {
            input.value = value ?? '';
        }
        if (change) {
            input.addEventListener(options.choices || input.type === 'checkbox' ? 'change' : 'input', () => {
                change(input.type === 'checkbox' ? input.checked : input.value);
            });
        }
        return input;
    }

    let blockedDraftRevision;
    async function api(action, body) {
        const headers = {'X-STEM-STUDIO': root.dataset.token, Accept: 'application/json'};
        if (window.CSRFP?._getAuthKey) headers['csrfp-token'] = window.CSRFP._getAuthKey();
        const request = {headers};
        if (body) {
            request.method = 'POST';
            if (body instanceof FormData) {
                request.body = body;
            } else {
                headers['Content-Type'] = 'application/json';
                request.body = sourceRequest(body,action);
            }
        }
        const res = await fetch(root.dataset.api + '&action=' + action, request);
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.error) {
            const error = new Error(data.error || 'The request could not be completed.');
            error.status = res.status;
            if (res.status===409 && (action==='autosave' || action==='saveDraft')) blockedDraftRevision=body.revision;
            throw error;
        }
        if (data.tableModes && Object.keys(data.tableModes).length) {
            const draft=data.draft?.document || data.draft || data.saved?.document || data.conversion?.draft;
            if (draft) recordTableModes(draft,data.tableModes);
            else if (action==='autosave' || action==='check') {
                const sent=action==='autosave'?body.draft:JSON.parse(request.body).draft;
                if (recordTableModes(sent,data.tableModes,state.draft)) {
                    refreshReviewPanel();
                    for (const table of root.querySelectorAll('.studio-table-editor')) {
                        table.refreshGrading?.();
                        table.closest('fieldset')?.refreshTableWarning?.();
                    }
                }
            }
        }
        return data;
    }

    function message(text, error = false, status = 'message') {
        byId(status).textContent = text;
        byId(status).classList.toggle('studio-error', error);
    }

    async function run(progress, action, status = 'message') {
        if (state.busy) return;
        state.busy = true;
        gradeRequest++;
        const panels = root.querySelectorAll('.studio-panel:not(#studio-ai), #studio-settings, #studio-grade-controls');
        panels.forEach(panel => {
            panel.inert = true;
            panel.setAttribute('aria-busy', 'true');
        });
        message(progress, false, status);
        try {
            await session.settle();
            message((await action()) || '', false, status);
        } catch (error) {
            message(error.message, true, status);
        } finally {
            state.busy = false;
            panels.forEach(panel => {
                panel.inert = false;
                panel.removeAttribute('aria-busy');
            });
            scheduleGradePoll();
        }
    }

    function invalidateDraft() {
        // Published questions are a snapshot. Only a new draft can be edited.
        if (state.draft.published) return;
        for (const item of state.draft.questions) {
            dropStaleMargins(item);
            releaseCompileHold(item);
            const review=reviewChanges.get(item);
            if (review) review();
            else dropCarriedApproval(item);
        }
        session.change();
        editor.summary();
        refreshWorksheetReview();
        byId('save-draft').disabled = state.draft.questions.length===0;
        byId('publish').textContent = 'Add checked draft to assessment';
        byId('publish').disabled = true;
        byId('save-library').disabled = true;
        byId('repair').disabled = true;
        byId('preview').replaceChildren();
        publishNote();
    }

    // Say beside the Add button why it is off.
    function publishNote(failedCheck=false, held=awaitingApproval().filter(approvalHeld)) {
        const note=byId('publish-note');
        if (!note) return;
        const waiting=awaitingApproval();
        // A held card has something to fix before approving it can help.
        const open=waiting.filter(index=>!held.includes(index));
        const off='“Add checked draft to assessment” is off';
        const text=state.draft.published || !state.draft.questions.length || !byId('publish').disabled ? '' :
            waiting.length ? off+'. '+
                (open.length ? questionList(open)+(open.length===1 ? ' still needs' : ' still need')+' your approval. ' : '')+
                (held.length ? 'Fix the problem'+(held.length===1 ? '' : 's')+' on '+questionList(held)+
                    ' and approve '+(held.length===1 ? 'it' : 'them')+'. ' : '')+
                'Then press Check and preview.' :
            failedCheck ? off+': fix the problems listed below, then press Check and preview again.' :
            off+' until you press Check and preview.';
        // A live region repeats itself if the same words are written again.
        if (note.textContent!==text) note.textContent=text;
        note.hidden=!text;
    }

    // A table keeps its layout. Given cells are text. An answer cell holds the
    // key, optional dropdown choices and accepted spellings, each graded alone.
    function editTable(item, card, wrap = node('div', null, card)) {
        if (!item.table || !Array.isArray(item.table.rows)) item.table = {rows: [['Item', 'Answer'], ['', {answer: ''}]]};
        const rows = item.table.rows;
        const answerCount = rows.slice(1).flat().filter(cell => typeof cell !== 'string').length;
        const maxAnswers = 80;
        wrap.replaceChildren();
        wrap.className = 'studio-table-editor';
        const summary = node('p', '', wrap);
        const answers = [];
        const tools = node('div', null, wrap);
        tools.className = 'studio-actions';
        if (item.worksheetImport && item.table.roundedSource) {
            mountRoundedMassReview({item,wrap,node,button,invalidateDraft,renderDraft});
            mountMassBlocks({root,byId,item,card,wrap,tools,node,button,field,state,editor,
                sameSavedSource:items=>reconnect.together(items),guardPendingFigure,invalidateDraft,renderDraft,message});
        }
        const review = node('div', null, wrap);
        review.className = 'studio-cell-review';
        review.hidden = true;
        const viewport = node('div', null, wrap);
        viewport.tabIndex = 0;
        viewport.setAttribute('role', 'region');
        viewport.setAttribute('aria-label', 'Edit table cells');
        const grid = node('table', null, viewport);
        grid.className = 'gridded';
        const grading=cellGrading({node,button,review,item,changed:()=>{
            countKeys();
            card.dispatchEvent(new Event('studio-edit'));
            invalidateDraft();
        }});
        wrap.refreshGrading=()=>{
            grading.refresh();
            if (item.table?.roundedSource) wrap.dispatchEvent(new Event('studio-table-modes'));
        };
        const changed = (r, c) => {
            const left = viewport.scrollLeft;
            card.dispatchEvent(new Event('studio-edit'));
            invalidateDraft();
            editTable(item, card, wrap);
            const next = wrap.querySelector('table');
            next.parentElement.scrollLeft = left;
            next.rows[r].cells[c].querySelector('input').focus();
        };
        rows.forEach((row, r) => {
            const tr = node('tr', null, grid);
            row.forEach((cell, c) => {
                const td = node(!r || (!c && typeof cell === 'string') ? 'th' : 'td', null, tr);
                if (td.tagName === 'TH') td.scope = r ? 'row' : 'col';
                if (!r || typeof cell === 'string') {
                    const input = node('input', null, td);
                    input.value = cell;
                    input.setAttribute('aria-label', (r ? 'Row ' + r : 'Header') + ', column ' + (c + 1));
                    input.addEventListener('input', () => { row[c] = input.value; invalidateDraft(); });
                } else {
                    const fields = node('div', null, td);
                    if (cell.label) node('strong', cell.label, fields);
                    const badge = node('small', null, td);
                    badge.hidden = !cell.weight || cell.weight===1;
                    badge.textContent = (cell.weight || 1)+' shares';
                    const index = answers.push({r, c, td, fields, cell, badge}) - 1;
                    const equation = node('small', null, fields);
                    equation.setAttribute('role', 'status');
                    const describeEquation = () => {
                        const match = /^([A-Za-z]{1,3})\s*=\s*([A-Za-z]{1,3}\s*[/×x*÷·]\s*[A-Za-z]{1,3})$/.exec(String(cell.answer ?? '').trim());
                        equation.hidden = !match || !!cell.options?.length || !!cell.grading;
                        equation.textContent = equation.hidden ? '' :
                            'Require both sides and match letter case. To give credit for '+match[2]+
                            ' alone, include it in Also accept. Check any previous alternatives.';
                    };
                    for (const [key, label] of [['answer', 'Answer'], ['options', 'Dropdown choices, comma separated'], ['accept', 'Also accept, comma separated']]) {
                        const input = node('input', null, node('label', label, fields));
                        input.dataset.reviewField=key;
                        input.addEventListener('focus', () => { active = index; });
                        input.setAttribute('aria-label', label + ', row ' + r + ', column ' + (c+1));
                        // Leave malformed saved lists intact until the teacher edits
                        // them. One invalid cell must not prevent the draft opening.
                        const saved = cell[key];
                        input.value = key === 'answer' ? (saved ?? '') : Array.isArray(saved) ?
                            saved.map(value => typeof value === 'string' ? value : JSON.stringify(value)).join(', ') :
                            typeof saved === 'string' ? saved : JSON.stringify(saved) ?? '';
                        input.addEventListener('input', () => {
                            const list = input.value.split(',').map(v => v.trim()).filter(Boolean);
                            if (key === 'answer') cell.answer = input.value;
                            else if (list.length) cell[key] = list;
                            else delete cell[key];
                            if (key === 'answer' || key === 'options') countKeys();
                            answers[index].refreshRule();
                            card.dispatchEvent(new Event('studio-edit'));
                            invalidateDraft();
                        });
                    }
                    grading.register(answers[index],index,showAnswer,describeEquation);
                }
                if (r) button(typeof cell === 'string' ? 'Make answer cell' : 'Make given text', td, () => {
                    row[c] = typeof cell === 'string' ? {answer: cell} : (cell.label || '') + (cell.answer || '');
                    changed(r,c);
                }).disabled = typeof cell === 'string' && answerCount >= maxAnswers;
            });
            if (r) button('Remove row', node('td', null, tr), () => {
                // Replacing a row can restore the old length without restoring its source.
                delete item.table.sourceRows;
                rows.splice(r, 1);
                changed(Math.min(r,rows.length-1),row.length-1);
            }).disabled = rows.length <= 2;
        });
        const actions = node('div', null, wrap);
        actions.className = 'studio-actions';
        // At the grading limit teachers can still add given data and headings.
        button('Add row', actions, () => {
            delete item.table.sourceRows;
            rows.push(rows[0].map(() => answerCount + rows[0].length <= maxAnswers ? {answer: ''} : ''));
            changed(rows.length-1,0);
        }).disabled = rows.length > 40;
        button('Add column', actions, () => {
            rows.forEach((row, r) => row.push(!r ? 'Column' : answerCount + rows.length-1 <= maxAnswers ? {answer: ''} : ''));
            changed(0,rows[0].length-1);
        }).disabled = rows[0].length >= 12;
        button('Remove last column', actions, () => {
            rows.forEach(row => row.pop());
            changed(0,rows[0].length-1);
        }).disabled = rows[0].length <= 1;
        // Move the actual fields between the grid and a single-cell editor.
        // A separate copy would leave stale keys when the draft autosaves.
        let active = 0;
        const toggle = button('Review answers', tools, () => {
            if (review.hidden) return showAnswer(active);
            const {td, fields} = answers[active];
            td.prepend(fields);
            viewport.hidden = actions.hidden = false;
            review.hidden = true;
            toggle.textContent = 'Review answers';
            fields.querySelector('input').focus();
        });
        toggle.disabled = !answers.length;
        const blank = a => tableCellNeedsKey(item,a.cell);
        const find = button('Next empty answer', tools, () => {
            const start = review.hidden ? 0 : active + 1;
            for (let i=0; i<answers.length; i++) {
                const index = (start+i)%answers.length;
                if (blank(answers[index])) return showAnswer(index);
            }
        });
        function countKeys() {
            const missing = answers.filter(blank).length;
            const placeholders = answers.some(a=>suggestedTableMarker(item,a.cell));
            const label = placeholders?'Next unresolved answer':'Next empty answer';
            if (find.textContent!==label) find.textContent=label;
            summary.textContent = answerCount + ' of ' + maxAnswers + ' answer cells. ' +
                (missing ? missing+(placeholders?' unresolved. ':' empty. ') : '') +
                (answers.some(a=>(a.cell.weight || 1)!==1) ? 'Custom scoring. ' : '') +
                (answers.length>1 ? 'Use Review answers to adjust how much each cell counts.' : '');
            find.hidden = !missing;
        }
        countKeys();
        grading.mountBlanks({item,card,tools,answers,showAnswer,renderDraft});
        const nav = node('div', null, review);
        nav.className = 'studio-actions';
        const previous = button('Previous answer', nav, () => showAnswer(active-1));
        const next = button('Next answer', nav, () => showAnswer(active+1));
        const title = node('strong', '', review);
        title.setAttribute('role','status');
        const given = node('div', '', review);
        review.append(grading.wrap);
        const slot = node('div', null, review);
        // Use a single control in review mode even for an 80-cell table.
        // Shares change the relative grade while the total points stay fixed.
        const distribution = node('div', null, review);
        distribution.hidden = answers.length<2;
        const label = node('label', 'Shares for this answer', distribution);
        const share = node('select', null, label);
        share.setAttribute('aria-label', 'Shares for this answer');
        share.style.minHeight = '44px';
        for (let n=1; n<=99; n++) share.add(new Option(String(n),String(n)));
        const fraction = node('div', null, distribution);
        fraction.setAttribute('role','status');
        function showShares() {
            const n = answers[active].cell.weight ?? 1;
            const total = answers.reduce((sum,a)=>sum+(a.cell.weight ?? 1),0);
            share.value = String(n);
            fraction.textContent = n+' of '+total+' shares · '+Number((100*n/total).toFixed(2))+
                '% of this question. Two shares count twice as much as one. Total points stay the same.';
        }
        share.onchange = () => {
            const {cell,badge} = answers[active];
            const n = Number(share.value);
            if (!Number.isInteger(n) || n<1 || n>99 || n===(cell.weight ?? 1)) return showShares();
            if (n===1) delete cell.weight;
            else cell.weight=n;
            badge.hidden = n===1;
            badge.textContent = n+' shares';
            showShares();
            countKeys();
            card.dispatchEvent(new Event('studio-edit'));
            invalidateDraft();
        };
        wrap.studioReviewAnswer=showAnswer;
        function showAnswer(index) {
            if (!answers[index]) return;
            if (!review.hidden) answers[active].td.prepend(answers[active].fields);
            active = index;
            const {r, c, fields} = answers[index];
            viewport.hidden = actions.hidden = true;
            review.hidden = false;
            toggle.textContent = 'Back to table';
            previous.disabled = !index;
            next.disabled = index === answers.length-1;
            const {heading,givens}=tableAnswerContext(item.table,r,c);
            title.textContent = 'Answer '+(index+1)+' of '+answers.length+' · '+worksheetRow(item.table,r)+' · '+heading;
            given.textContent = givens.length ? 'Given in this row · '+givens.join(' · ') : '';
            slot.append(fields);
            grading.show(answers[index]);
            showShares();
            fields.querySelector('input').focus({preventScroll:true});
            tools.scrollIntoView({block:'nearest'});
            slot.scrollIntoView({block:'nearest'});
        }
    }

    function editQuestion(item, parent, index, siblings, part = false, pooled = 0, figurePart = false, owner = null, sharedPrompt = null) {
        const card = node('fieldset', null, parent);
        const legend=node('legend', (part ? 'Part ' : 'Question ') + (index + 1), card);
        if (!part && item.worksheetImport) node('span','',legend).className='studio-review-badge';
        if (!part && item.sourceLabel) node('p', 'Reference · ' + item.sourceLabel, card);
        const controls = node('div', null, card);
        controls.className = 'studio-fields';
        const practice=!part && practiceOption(item);
        const generated=practice?.enabled;
        const line=generated && practice.line;
        let typeInput,titleInput;
        if (isActivity(item)) node('strong',item.type === 'figuremolecule' ? 'Investigate a 3D molecule' : item.type === 'plantcell' ? 'Identify plant structures' : item.type === 'flower3d' ? 'Identify flower structures' : item.type === 'figuretarget' ? 'Mark a location' : item.type === 'figurepoints' ? (item.graph?.mode==='segments'?'Select graph segments':item.graph && item.graph.connect!==false?'Plot a line graph':'Plot labelled points') : item.type === 'figuregrid' ? 'Reshape on a grid' : item.type === 'figureangle' ? (item.angle?.mode==='measure'?'Measure an angle':'Draw an angle') : item.type === 'figuretriangle' ? 'Construct a triangle' : 'Compare figures',controls);
        else if (generated) node('strong',line?'Interactive line':'Numeric answer',controls);
        else if (pooled && item.type==='number') node('strong','Numeric answer',controls);
        else typeInput=field(controls, 'Type', item.type, type => {
            if (!changePlotType(item,type)) {
                typeInput.value=item.type;
                return;
            }
            // Use the same answer space as the diagram editor. Leave
            // multiple printed responses intact for the split tool.
            if (type==='string' && item.type==='essay' && (part?owner:item)?.worksheetImport && item.prompt?.trim()) {
                const prompt=textAnswerPrompt(item.prompt);
                if (prompt!==undefined && [...prompt].length<=2000) item.prompt=prompt;
            }
            // Switching to a written response for symbolic form review must
            // keep the proposed expression private and available for marking.
            if (type==='essay' && item.type==='numfunc' && (part?owner:item)?.worksheetImport &&
                !item.referenceKey?.trim() && typeof item.expression==='string' && item.expression.trim()) {
                item.referenceKey=item.expression.trim();
            }
            delete item.bestOf;
            if (!part && type!==item.type && (type==='multipart' || item.type==='multipart'))
                delete item.responseLayout;
            item.type = type;
            if (type!=='number') delete item.exactUnit;
            if (type!=='essay') delete item.sketch;
            delete item.variants;
            delete item.pin;
            if (type === 'multipart' && !item.parts) item.parts = [blankQuestion(), blankQuestion()];
            if (type === 'table' && !item.table) item.table = {rows: [['Item', 'Answer'], ['', {answer: ''}]]};
            invalidateDraft();
            renderDraft();
        }, {choices: part ? Object.fromEntries(Object.entries(types).filter(([key]) => {
            if (['multipart','trig','plot','table'].includes(key)) return false;
            // Keep an existing type visible if a saved draft already exceeds its limit.
            return key===item.type || siblings.length<=8 || key==='string' || (siblings.length<=12 && key==='essay');
        })) : types});
        if (!part) {
            titleInput=field(controls, 'Title', item.title, value => { item.title = value; invalidateDraft(); });
            field(controls, 'Library section', item.librarySection, value => {
                item.librarySection = value;
                if (item.worksheetImport) invalidateDraft();
                else session.change();
            }).maxLength = 160;
            if (item.figure && !item.diagram) field(controls, 'Shared figure', item.figure, value => {
                if (value===item.figure) return;
                markFigureAnswerReview(item);
                item.figure = value;
                card.refreshFigureAnswers?.();
                invalidateDraft();
            }, {choices: {'': 'None', wave: 'Wave graph', heating: 'Heating curve', punnett: 'Punnett square'}});
        }
        // Number inputs reject the leading + and spaces accepted in older drafts.
        // Display a native-valid value without rewriting the saved representation.
        const validPoints=()=>part?partCents(item.points)!==null:wholePoints(item.points);
        const pointsInput=pooled?null:field(controls, 'Points', validPoints()?Number(item.points):item.points, value => {
            item.points = Number(value);
            invalidateDraft();
        }, {type: 'number', min: part ? 0.01 : 1, step: part ? 0.01 : 1});
        if (pointsInput) {
            pointsInput.dataset.reviewField='points';
            pointsInput.inputMode=part?'decimal':'numeric';
            const validate=()=>pointsInput.setAttribute('aria-invalid',String(!validPoints()));
            pointsInput.addEventListener('input',validate);
            validate();
        }
        const refreshPractice=()=>{
            invalidateDraft();
            renderDraft();
            const next=parent.children[index];
            (next?.querySelector('[data-review-field="'+practice?.key+'"]') ||
                next?.querySelector('[data-review-field="prompt"]'))?.focus({preventScroll:true});
        };
        if (practice) practiceControl({option:practice,item,card,index,node,field,
            active:()=>card.isConnected && !state.draft.published && siblings[index]===item,
            change:refreshPractice});
        else if (!part && item.worksheetImport && (item.linePractice===true || item.numericPractice===true)) {
            node('p','This question has changed. Its practice versions are unavailable.',card).className='studio-error';
            button('Turn off practice',card,()=>{
                if (state.draft.published || siblings[index]!==item) return;
                if (item.linePractice===true) item.linePractice=false;
                if (item.numericPractice===true) item.numericPractice=false;
                card.dispatchEvent(new Event('studio-edit'));
                refreshPractice();
            });
        }
        const promptInput=field(card, generated?'Original worksheet prompt':item.type === 'string' ? 'Prompt with ___ for the blank' : 'Prompt', item.prompt,
            value => { item.prompt = value; invalidateDraft(); }, {rows: 2});
        promptInput.dataset.reviewField='prompt';
        promptInput.readOnly=!!generated;
        const reviewText=()=>item.bestOf ? reviewMessage(item).replace('The current point weights count every part.',
            'Check that the number of required answers agrees with the prompt.') : practiceNotice(item,reviewMessage(item));
        const imported=!part && item.worksheetImport;
        let citation=imported && !item.approved && pageReference(item);
        // Keep the fieldset's direct children stable. Chromium can collapse
        // the following figure container when a sibling is hidden on edit.
        const warning=item.sourceWarning || imported ? node('p',reviewText(),node('div',null,card)) : null;
        if (warning) {
            warning.className='studio-error';
            warning.hidden=!warning.textContent || Boolean(item.verified && item.sourceCheck && !citation);
            if (item.type==='table') card.refreshTableWarning=()=>{
                const text=reviewText();
                if (warning.textContent!==text) warning.textContent=text;
            };
        }
        const needsReference = (!line && item.type==='essay') || (item.type==='multipart' &&
            item.parts?.some(sub => sub.type==='essay' && !sub.referenceKey));
        if (!generated && (item.referenceKey || ((item.worksheetImport || figurePart) && needsReference) ||
            (owner?.worksheetImport && !owner.diagram?.id && item.type==='essay' && Object.hasOwn(item,'referenceKey')))) {
            const reference=field(card,hasCoefficientFields(item)?'Worksheet reference for comparison only':'Teacher reference only',
                item.referenceKey,value=>{item.referenceKey=value;invalidateDraft();},{rows:2});
            reference.dataset.reviewField='referenceKey';
            if (part && item.type==='essay') reference.dataset.partKey='';
        }
        if (item.type === 'table') editTable(item, card);
        if (item.type === 'plot') plotControls({item,controls,card,pointsInput,node,field,button,change:invalidateDraft});
        if (!line && item.type === 'essay') {
            const hint=(owner || item).responseLayout?.fields?.[part?index:0]?.kind==='drawing';
            sketchOptions({item,card,hint,node,field,change:invalidateDraft});
            const rubric = field(card, part ? 'Part rubric' : 'Question rubric', item.rubric,
                value => { item.rubric = value; invalidateDraft(); }, {rows: 3});
            rubric.maxLength = 3000;
            rubric.dataset.reviewField='rubric';
        }
        // Only link the exact degree forms created by angle recovery.
        // A teacher who edits either alternate takes control of that field.
        const degreeForms=new Map();
        if (figurePart && item.type==='string' && /^Angle [1-9]\d{0,2} \(degrees\) ___$/.test(item.prompt) &&
            /^[1-9]\d{0,2}$/.test(item.blankanswer)) {
            for (const [name,suffix] of [['blankalt1','°'],['blankalt2',' °']]) {
                if (item[name]===item.blankanswer+suffix) degreeForms.set(name,{suffix});
            }
        }
        let numberInput;
        for (const [key, label] of Object.entries(fields[item.type] || {})) {
            const flag = ['casesensitive', 'gradeaxes', 'gradebounds'].includes(key);
            const input=field(controls, generated && key==='number'?'Original worksheet answer':label, item[key], value => {
                item[key] = flag ? (value ? '1' : '') : value;
                degreeForms.delete(key);
                if (key==='blankanswer' && degreeForms.size) {
                    const degrees=value.trim();
                    for (const [name,form] of degreeForms) {
                        item[name]=form.input.value=/^[1-9]\d{0,2}$/.test(degrees)?degrees+form.suffix:'';
                    }
                }
                invalidateDraft();
            }, {type: flag ? 'checkbox' : 'text'});
            input.dataset.reviewField=key;
            if (degreeForms.has(key)) degreeForms.get(key).input=input;
            if (key==='number') {
                numberInput=input;
                if (generated) input.readOnly=true;
            }
            if (part && (key==='blankanswer' || key==='number')) input.dataset.partKey='';
        }
        if (!generated && item.type==='number') numberPrecision({card,item,pooled,imported:!!(part?owner:item)?.worksheetImport,
            promptInput,sharedPrompt,node,button,field,invalidateDraft});
        if (part && item.type==='number' && item.variants) {
            // A legacy part may carry pairs the multipart scorer cannot use.
            // Keep them available to copy until the teacher clears the field.
            const warning=node('p','Randomized values need a separate question. Copy any pairs you want to keep, then clear this field and use a fixed value in this part.',card);
            warning.className='studio-error';
            field(card,'Saved value and answer pairs',item.variants,v=>{
                item.variants=v;
                warning.hidden=!v;
                invalidateDraft();
            },{rows:3}).dataset.reviewField='variants';
        }
        if (!part && !generated && item.type==='number') {
            const details=node('details',null,card);
            details.open=Boolean(item.variants) || promptInput.value.includes('{{value}}');
            node('summary','Randomize values per student',details);
            node('p','Use {{value}} in the prompt. Enter 2 to 40 different values with their answers, separated by a comma. Leave empty for one fixed version.',details);
            const pairs=field(details,'One pair per line',item.variants,v=>{item.variants=v;invalidateDraft();},{rows:4});
            pairs.dataset.reviewField='variants';
            const note=node('small',null,card);
            note.id='studio-variants-'+index;
            note.setAttribute('role','status');
            pairs.setAttribute('aria-describedby',note.id);
            // Keep a previous fixed answer for teachers switching back. Only
            // the paired answers are scored while randomization is active.
            let switched=false;
            function showGradingSource() {
                const active=!!pairs.value;
                const token=promptInput.value.includes('{{value}}');
                numberInput.disabled=numberInput.parentElement.hidden=active;
                switched ||= active || token;
                const text=active ?
                    (token?'Each value uses the answer on its own line.':'Add {{value}} to the prompt so students see their assigned value.') :
                    token?'Replace {{value}} with a fixed value and check the correct number, or add value and answer pairs.' :
                    switched?'Fixed version. Check the correct number above.':'';
                note.classList.toggle('studio-error',active!==token);
                if (note.textContent!==text) note.textContent=text;
                note.hidden=!text;
            }
            pairs.addEventListener('input',showGradingSource);
            promptInput.addEventListener('input',showGradingSource);
            showGradingSource();
        }
        if (isActivity(item)) editActivity(item,card,promptInput,pointsInput,titleInput);
        else if (line) {
            const panel=node('div',null,card);
            panel.className='studio-art';
            const title=node('strong','Original worksheet grid',panel);
            title.tabIndex=-1;
            title.dataset.reviewField='figure';
            const board=node('div',null,panel);
            board.className='studio-board';
            board.style.cursor='default';
            board.style.maxWidth='24rem';
            const img=node('img',null,board);
            img.alt=item.diagram.alt || 'Original worksheet grid';
            img.src=editor.imageUrl(item.diagram.id);
        } else if (!part && !generated) editor.figureEditor(item,card,promptInput);
        if (item.type==='multipart' && Array.isArray(item.parts) && (Object.hasOwn(item,'bestOf') ||
                (item.parts.length>=2 && item.parts.length<=6 && item.parts.every(p=>p.type==='number')))) {
            optionalScoring(item, card, {node,field,invalidateDraft,renderDraft});
            const rule=card.querySelector('.studio-best-of select');
            rule.dataset.reviewField='bestOf';
            if (Object.hasOwn(item,'bestOf') && !validBestOf(item)) {
                const choose=new Option('Choose a grading rule','',true,true);
                choose.disabled=true;
                rule.prepend(choose);
                rule.value='';
                rule.setAttribute('aria-invalid','true');
            }
        }
        let refreshNames;
        if (!part && item.worksheetImport) {
            const review=node('div',null,card);
            review.className='studio-review';
            const content=()=>JSON.stringify({...item,approved:undefined});
            let checkedContent=content();
            const approval=field(review,'I checked the source, response type and answer',item.approved,v=>{
                item.approved=v;
                if (v) checkedContent=content();
                rememberApproved(item);
                invalidateDraft();
            },{type:'checkbox'});
            approval.dataset.approval='';
            if (root.dataset.redraw==='1') {
                const actions=node('div',null,review);
                actions.className='studio-actions studio-page-check';
                const results=node('div',null,review);
                parity.mount(item,actions,results);
                mountFix(item,actions,results);
            }
            const refreshAcceptance=state.draft.published ? null :
                acceptancePanel({item,approval,node,button,api,
                    apply:(box,key,choice,on)=>{
                        if (siblings[index]!==item || !setMargin(item,box,key,choice,on)) return;
                        card.dispatchEvent(new Event('studio-edit'));
                        invalidateDraft();
                    },
                    renderCheck:(...shown)=>renderEngineCheck(...shown)});
            if (needsReference && !item.referenceKey) node('p','No suggested key. Add a reference or review this response manually.',review);
            const hold=node('p',null,review);
            hold.className='studio-error studio-hold-reason';
            approval.parentElement.before(hold);
            const showHold=()=>{
                const text=holdReason(item);
                if (hold.textContent!==text) hold.textContent=text;
                hold.hidden=!text;
            };
            showHold();
            const approvalLabel=approval.parentElement.firstChild;
            const normalLabel=approvalLabel.data+(item.sourcePointsReview===true?' and compared the points with the worksheet':'');
            let missingNotice;
            const showSourceCheck=()=>{
                const conflict=figureScope(item)?.conflict;
                const missing=conflict || sourceFigureIssue(item);
                const blocked=!!conflict || missing==='required';
                holdApproval(approval,'figure',blocked);
                if (missing && !missingNotice) {
                    missingNotice=node('p',null,review);
                    missingNotice.id='studio-missing-figure-'+index;
                    missingNotice.className='studio-error';
                    missingNotice.setAttribute('role','status');
                    approval.parentElement.before(missingNotice);
                    approval.setAttribute('aria-describedby',missingNotice.id);
                } else if (!missing && missingNotice) {
                    missingNotice.remove();
                    missingNotice=null;
                    approval.removeAttribute('aria-describedby');
                }
                if (missingNotice) {
                    const text=conflict?'Part '+conflict+' has an answer pin outside the selected figure scope. Change “Figure applies to” or remove that pin.':
                        blocked?'This question still needs the missing figure. Attach it or rewrite the prompt with all the information students need.':
                        'The source figure is missing. Attach the figure or include all the information students need in the question.';
                    if (missingNotice.textContent!==text) missingNotice.textContent=text;
                }
                if (blocked) {
                    if (conflict) item.approved=false;
                    approval.checked=false;
                    approval.parentElement.hidden=false;
                    status.hidden=true;
                }
                const label=missing==='review'?normalLabel+'. Students can answer this question without the source figure.':
                    bareAngleCrop(item)?normalLabel+'. Students can see all required angle marks and directions.':normalLabel;
                if (approvalLabel.data!==label) approvalLabel.data=label;
            };
            const status=node('strong',item.sourcePointsReview===true?'Answer checked':item.verification || 'Independently verified',review);
            status.hidden=!(item.answerVerified ?? item.verified) || Boolean(citation && item.verified);
            showSourceCheck();
            const clearReview=()=>{
                item.verified=item.answerVerified=false;
                delete item.answerSeal;
                delete item.sourceCheck;
                if (warning) {
                    warning.textContent=reviewText();
                    warning.hidden=!warning.textContent;
                }
                delete item.answerCheck;
                delete item.verification;
                status.hidden=true;
                approval.parentElement.hidden=false;
                item.approved=approval.checked=false;
                showHold();
            };
            card.addEventListener('studio-edit',clearReview);
            if (item.type==='numfunc' && !item.pin && !item.variants) expressionReview({
                state,item,card,review,node,button,promptInput,typeInput,api,clearReview,root,
            });
            balanceReview({state,item,card,review,node,button,api,apply:parts=>{
                if (siblings[index]!==item) return;
                card.dispatchEvent(new Event('studio-edit'));
                item.parts=parts;
                invalidateDraft();
                renderDraft();
                parent.children[index]?.querySelector('.studio-balance-review summary')?.focus();
            }});
            atomicReview({state,item,card,review,node,button,api,apply:rows=>{
                if (siblings[index]!==item || !item.table) return;
                card.dispatchEvent(new Event('studio-edit'));
                item.table.rows=rows;
                invalidateDraft();
                renderDraft();
                parent.children[index]?.querySelector('.studio-atomic-review summary')?.focus();
            }});
            let flowerNotice;
            const refreshFlower=()=>{
                const issue=flowerQuestionIssue(item);
                if (!issue && !flowerNotice) return;
                holdApproval(approval,'flower',!!issue);
                if (!issue) {
                    flowerNotice.remove();
                    flowerNotice=null;
                    return;
                }
                if (approval.checked || item.approved || item.verified || item.answerVerified) clearReview();
                if (!flowerNotice) {
                    flowerNotice=node('div');
                    flowerNotice.className='studio-error';
                    node('p',null,flowerNotice).setAttribute('role','status');
                    button('Review flower',flowerNotice,()=>{
                        const target=flowerQuestionIssue(item);
                        if (!target) return;
                        const part=target.part===undefined?card:card.querySelector('.studio-parts')?.children[target.part];
                        const field=part?.querySelector('[data-review-field="'+target.field+'"]') ??
                            card.querySelector('[data-review-field="drawing"]') ?? promptInput;
                        const details=field.closest('details');
                        if (details) details.open=true;
                        field.focus({preventScroll:true});
                        field.scrollIntoView({block:'center'});
                    });
                    approval.parentElement.before(flowerNotice);
                }
                const label=(issue.part===undefined?'':'Part '+(issue.part+1)+' · ')+issue.label+'.';
                if (flowerNotice.firstElementChild.textContent!==label) flowerNotice.firstElementChild.textContent=label;
            };
            refreshFlower();
            let creditNotice;
            const refreshCredit=()=>{
                if (item.type==='plot' || specimenParts(item.type)) {
                    const invalid=item.type==='plot'?!!plotProblem(item):!!specimenStarterConflict(item);
                    holdApproval(approval,item.type==='plot'?'plot':'specimen',invalid);
                    if (invalid && (item.approved || item.verified || item.answerVerified || approval.checked))
                        clearReview();
                }
                const problem=pointProblem(item);
                holdApproval(approval,'points',!!problem);
                if (warning && item.sourcePointsReview===true) {
                    const text=reviewText();
                    if (warning.textContent!==text) warning.textContent=text;
                    warning.hidden=!text;
                }
                if (!problem && !checkSourcePoints(item)) {
                    creditNotice?.remove();
                    creditNotice=null;
                    return;
                }
                approval.checked=false;
                approval.parentElement.hidden=false;
                status.hidden=true;
                if (!creditNotice) {
                    creditNotice=node('div');
                    const text=node('p',null,creditNotice);
                    text.setAttribute('role','status');
                    button('Review points',creditNotice,()=>{
                        const target=pointProblem(item);
                        const section=target?.part===undefined?card:card.querySelector('.studio-parts')?.children[target.part];
                        const field=section?.querySelector('[data-review-field="'+(target?.field || 'points')+'"]');
                        field?.focus({preventScroll:true});
                        field?.scrollIntoView({block:'center'});
                    });
                    approval.parentElement.before(creditNotice);
                }
                const text=creditNotice.firstElementChild;
                text.classList.toggle('studio-error',!!problem);
                const message=problem?.message || 'Compare the points with the original worksheet before approving.';
                if (text.textContent!==message) text.textContent=message;
            };
            refreshCredit();
            const refreshTableApproval=tableApproval({item,approval,review,node,status});
            if (['string','essay','multipart'].includes(item.type)) labelApproval({item,card,review,approval,status,node});
            const refreshReference=referenceTool({root,item,state,approval,review,promptInput,card,button,node,field,
                cropSources,clearReview,sameSavedSource:items=>reconnect.together(items),confirmedSource:editor.confirmedSource});
            const refreshDecay=['essay','multipart'].includes(item.type) ?
                decayReview({item,review,approval,node,clearReview}) : null;
            if (['multipart','string'].includes(item.type)) refreshNames=printedNameControls({
                item,card,approval,node,button,field,change:invalidateDraft,clearReview
            });
            let issueNotice;
            let held=!!item.compileHold;
            reviewChanges.set(item,reason=>{
                if (held && !item.compileHold && warning) {
                    held=false;
                    warning.textContent=reviewText();
                    warning.hidden=!warning.textContent;
                }
                if (reason) {
                    approval.checked=false;
                    approval.parentElement.hidden=false;
                    if (!issueNotice) {
                        issueNotice=node('p',null,review);
                        issueNotice.className='studio-approval-issue studio-error';
                        issueNotice.setAttribute('role','alert');
                        approval.parentElement.before(issueNotice);
                    }
                    issueNotice.hidden=false;
                    issueNotice.textContent='Question '+(index+1)+' needs review. '+reason;
                } else if (issueNotice && (item.approved || content()!==checkedContent)) {
                    issueNotice.hidden=true;
                }
                refreshTableApproval?.();
                refreshAcceptance?.();
                refreshReference();
                refreshDecay?.();
                if (warning && (refreshDecay && item.sourceWarning?.includes('decay answer') ||
                    refreshNames && item.sourceWarning?.includes('worksheet allows more than one name'))) {
                    const text=reviewText();
                    if (warning.textContent!==text) warning.textContent=text;
                    warning.hidden=!text || Boolean(item.verified && item.sourceCheck);
                }
                showSourceCheck();
                refreshNames?.();
                if ((item.approved || item.verified || item.answerVerified || item.answerSeal ||
                    item.sourceCheck || item.answerCheck || item.verification) && content()!==checkedContent)
                    card.dispatchEvent(new Event('studio-edit'));
                refreshCredit();
                refreshFlower();
                showHold();
                // A change of wording or ownership can move a citation from a
                // different page to a local figure, or make it self-contained.
                const previous=citation;
                citation=!item.approved && pageReference(item);
                if (citation || previous) {
                    const text=reviewText();
                    if (warning.textContent!==text) warning.textContent=text;
                    warning.hidden=!text || Boolean(item.verified && item.sourceCheck && !citation);
                }
            });
            sharedBlankTool({item,card,review,promptInput,approval,node,field,button,api,commit:result=>{
                if (siblings[index]!==item) return;
                card.dispatchEvent(new Event('studio-edit'));
                item.prompt=result.prompt;
                item.parts=result.parts;
                item.points=result.points;
                if (result.sharedResponses) item.sharedResponses=result.sharedResponses;
                if (result.added) delete item.responseLayout;
                invalidateDraft();
                renderDraft();
                const next=parent.children[index];
                const target=result.index<0?next:next?.querySelector('.studio-parts')?.children[result.index];
                target?.querySelector('[data-review-field="prompt"]')?.focus();
            }});
            mountTableTransfer({item,card,review,node,button,field,api,message,state,cropSources,invalidateDraft,renderDraft});
            if (!line && item.type==='essay' && item.diagram?.id) angleAnswerTool({item,card,review,node,button,field,apply:next=>{
                if (siblings[index]!==item) return;
                if (cropSources.has(item)) cropSources.set(next,cropSources.get(item));
                siblings[index]=next;
                invalidateDraft();
                renderDraft();
                parent.children[index]?.querySelector('[data-tolerance]')?.closest('details')?.setAttribute('open','');
                parent.children[index]?.querySelector('[data-tolerance]')?.focus();
            }});
            thermometerKeyCheck({card,item,review,approval,numberInput,node,button});
            cylinderKeyCheck({card,item,review,approval,numberInput,node,button});
            angleRedrawKeyCheck({card,item,review,approval,node});
        }
        if (item.type === 'multipart') {
            if (!Array.isArray(item.parts)) item.parts = [];
            const overview = node('div',null,card);
            const parts = node('div', null, card);
            parts.className='studio-parts';
            // Entirely unkeyed short written sets have their own grading wizard.
            const figurePart=item.worksheetImport && item.diagram?.id && !item.bestOf &&
                (item.referenceKey || item.parts.length>8 || item.parts.some(p=>p.type!=='essay' || p.referenceKey));
            item.parts.forEach((p, n) => editQuestion(p, parts, n, item.parts, true, item.bestOf, figurePart, item, promptInput));
            if (item.parts.length>=2 && !Object.hasOwn(item,'bestOf')) partOverview(item,card,parts,overview);
            // As studioMultipartPartLimit: a long label set may hold teacher-graded one-blank slots.
            const labels=!Object.hasOwn(item,'bestOf') && item.diagram?.id && item.parts.length && item.parts.every(p=>
                p.type==='string' || p.type==='essay' && !p.pin && typeof p.prompt==='string' &&
                    p.prompt.match(/_{2,}|\[blank\]/giu)?.length===1);
            const text=item.parts.length && item.parts.every(p=>p.type==='essay'||p.type==='string');
            const limit=item.bestOf ? 6 : labels ? 26 : text ? 12 : 8;
            if (item.parts.length>8) node('small',item.parts.length>12 ?
                'More than 12 parts require a diagram with text labels.' :
                'More than 8 parts require text or essay answers.',overview);
            const add=button('Add part', card, () => {
                if (item.parts.length>=limit) return;
                card.dispatchEvent(new Event('studio-edit'));
                delete item.responseLayout;
                // Continue a written list without copying any grading key or rubric.
                const next=labels && item.parts.some(p=>p.type==='string') ? 'string' :
                    text ? item.parts.at(-1).type : 'number';
                item.parts.push(next==='string' ? {type:'string',prompt:'___',blankanswer:'',points:1} :
                    next==='essay' ? {type:'essay',prompt:'',points:1} : blankQuestion());
                invalidateDraft();
                renderDraft();
                parent.children[index]?.querySelector('.studio-parts > fieldset:last-child textarea')?.focus();
            });
            add.dataset.reviewField='parts';
            add.disabled=item.parts.length>=limit;
        }
        refreshNames?.();
        const actions = node('div', null, card);
        actions.className = 'studio-actions';
        for (const [label, offset] of [['Move up', -1], ['Move down', 1]]) {
            const next = index + offset;
            button(label, actions, () => {
                if (owner) reorderLayout(owner,index,next);
                [siblings[index], siblings[next]] = [siblings[next], siblings[index]];
                invalidateDraft();
                renderDraft();
            }).disabled = next < 0 || next >= siblings.length;
        }
        if (!part) button('Duplicate',actions,event=>{
            if (guardPendingFigure(event,[item])) return;
            siblings.splice(index+1,0,copyQuestion(item));
            invalidateDraft();
            renderDraft();
        }).disabled=siblings.length>=100;
        const remove = button(part ? 'Remove part' : 'Remove question', actions, event => {
            if (guardPendingFigure(event,[item])) return;
            if (owner) delete owner.responseLayout;
            siblings.splice(index, 1);
            invalidateDraft();
            renderDraft();
        });
        if (part) remove.dataset.reviewField='remove-part';
        if (pooled && siblings.length<=pooled+1) {
            remove.disabled=true;
            remove.title='Lower the number of required answers or select all parts before removing a part.';
        }
    }

    // Retain printed labels, including gaps. Navigating among fields never
    // invalidates a reviewed key. Redistribution is an explicit teacher edit.
    function partOverview(item,card,parts,box) {
        box.className='studio-part-overview';
        const image=item.worksheetImport && item.diagram?.id && card.querySelector('.studio-art .studio-board img');
        if (image) {
            const keys=Array.from(parts.children,p=>p.querySelector('[data-part-key]'));
            if (keys.every(Boolean)) {
                const tools=node('div',null,box);
                tools.className='studio-actions';
                const open=button('Check answers with figure',tools,()=>{
                    reviewFigureKeys({item,card,image,keys,open,node,button});
                });
                open.setAttribute('aria-haspopup','dialog');
                const count=node('span',null,tools);
                count.setAttribute('role','status');
                function update() {
                    const empty=keys.filter(input=>!input.value.trim()).length;
                    const text=empty+' of '+keys.length+' empty';
                    if (count.textContent!==text) count.textContent=text;
                }
                card.addEventListener('input',update);
                update();
            }
        }
        const nav=node('div',null,box);
        nav.setAttribute('role','group');
        nav.setAttribute('aria-label','Go to a part');
        function jump(input) {
            input.focus({preventScroll:true});
            input.scrollIntoView({block:'center'});
        }
        const targets=item.parts.map((part,i)=>{
            const section=parts.children[i];
            const tolerance=section.querySelector('[data-tolerance]');
            const row=tolerance?node('div',null,nav):nav;
            const prompt=button('',row,()=>jump(section.querySelector('textarea')));
            if (!tolerance) return {prompt};
            row.setAttribute('role','group');
            row.setAttribute('aria-label','Part '+(i+1));
            // Jump to the original input. A second editable copy could get out
            // of sync with the draft or invalidate approval just by opening.
            const precision=button('',row,()=>{
                tolerance.closest('details').open=true;
                jump(tolerance);
            });
            const error=node('p','Enter a nonnegative absolute tolerance or leave it blank '+
                (item.worksheetImport?'for an exact answer.':'for the default.'),tolerance.closest('details'));
            error.className='studio-error';
            error.setAttribute('role','alert');
            return {prompt,precision,tolerance,error};
        });
        const status=node('p',null,box);
        status.setAttribute('role','status');
        const actions=node('div',null,box);
        actions.className='studio-actions';
        function assign(values) {
            item.parts.forEach((part,i)=>{
                part.points=values[i];
                const input=parts.children[i].querySelector('[data-review-field="points"]');
                input.value=part.points;
                input.setAttribute('aria-invalid','false');
            });
            card.dispatchEvent(new Event('studio-edit'));
            refresh();
            invalidateDraft();
        }
        const balance=button('Balance part points',actions,()=>balancePartPoints({
            root,node,button,field,item,apply:assign,
            current:()=>card.isConnected && state.draft.questions.includes(item) && !item.bestOf
        }));
        balance.dataset.reviewField='balance';
        balance.setAttribute('aria-haspopup','dialog');
        const split=button('Split points evenly',actions,()=>{
            const n=item.parts.length, cents=item.points*100;
            const values=item.parts.map((_,i)=>(Math.floor(cents/n)+(i<cents%n?1:0))/100);
            if (values.every((value,i)=>value===item.parts[i].points)) return;
            if (!window.confirm('Replace the current part weights with '+values.join(' + ')+' points?')) return;
            assign(values);
        });
        function refresh() {
            item.parts.forEach((part,i)=>{
                const prompt=(part.prompt||'').trim();
                const label=prompt.match(/^(?:\(([a-z])\)|([a-z])[.)])(?:\s|$)/i);
                const position=prompt.match(/^([A-Z]|\d{1,2}) ___$/);
                const id=position?position[1]:label?(label[1]||label[2]).toUpperCase():i+1;
                const target=targets[i];
                target.prompt.textContent=id+' · '+(types[part.type]||part.type);
                target.prompt.title=prompt;
                const value=partCents(part.points);
                const points=value===null?'Set points':value/100+(value===100?' pt':' pts');
                if (part.type==='essay' || target.precision) {
                    const name=prompt.replace(/\. Enter the number only\.$/,'').replace(/\s+/g,' ');
                    const short=name.length>38?name.slice(0,37)+'…':name;
                    const fallback=target.precision?'Number':'Written response';
                    target.prompt.textContent=(target.precision?i+1:id)+' · '+(short||fallback)+' · '+points;
                } else target.prompt.textContent+=' · '+points;
                if (target.precision) {
                    const answer=String(part.number??'').trim()||'Missing key';
                    const tol=String(part.tolerance??'');
                    const value=Number(tol);
                    const valid=validTolerance(tol);
                    target.error.hidden=valid;
                    target.tolerance.setAttribute('aria-invalid',String(!valid));
                    const rule=!valid?'invalid tolerance':part.roundMatch?'margin on':tol!==''?'±'+value:
                        item.worksheetImport?'exact value':'default tolerance';
                    const units=part.units?' '+part.units:'';
                    const digits=part.sigfigs?' · '+part.sigfigs+' sig figs · tolerance ignored':'';
                    target.precision.textContent=answer+' '+rule+units+digits+' · Edit tolerance';
                    target.precision.setAttribute('aria-label','Part '+(i+1)+' · '+target.precision.textContent);
                }
            });
            balance.disabled=split.disabled=!wholePoints(item.points);
            const problem=pointProblem(item);
            status.classList.toggle('studio-error',!!problem);
            status.textContent=problem?.message || Number(item.points)+' of '+Number(item.points)+' points assigned.';
        }
        card.addEventListener('input',refresh);
        refresh();
    }

    function copyQuestion(item) {
        const duplicate=copy(item);
        if (cropSources.has(item)) cropSources.set(duplicate,cropSources.get(item));
        return duplicate;
    }

    // An added question starts its next draft unapproved.
    function copyAdded(item) {
        const fresh=clearPublishedReview(copyQuestion(item));
        resetImportApproval(fresh);
        return fresh;
    }

    // Teacher-only snapshot. Never pass solution data to a player or merge
    // these notes into the prompt. Defer potentially long tables until opened.
    function publishedGrading(details, item) {
        const shares = n => n + (n === 1 ? ' share' : ' shares');
        const partial = item.partial ? 'Partial credit' : 'All or nothing';
        const line = text => node('p', text, details);
        if (item.type === 'table') {
            const rows = item.table.rows;
            const list = node('ol', null, details);
            rows.forEach((row, r) => row.forEach((cell, c) => {
                if (!r || !cell || typeof cell !== 'object') return;
                const position = worksheetRow(item.table, r) + ', column ' + (c + 1);
                const rule = cell.options?.length ? 'Choice' : cell.grading === 'written' ? 'Written reference' :
                    cell.grading === 'text' ? 'Case-sensitive text' :
                    cell.grading === 'number' ? 'Number ±' + cell.tolerance : 'Suggested rule';
                const accepted = Array.isArray(cell.accept) ? cell.accept.filter(v => typeof v === 'string' && v.trim()) : [];
                node('li', [position, rows[0][c], cell.label, rule, cell.answer?.trim() || 'No reference',
                    accepted.length ? 'Also accepted · ' + accepted.join(', ') : '',
                    cell.roundMatch ? 'Margin · ' + marginText(cell.roundMatch) : '', shares(cell.weight ?? 1)]
                    .filter(Boolean).join(' · '), list);
            }));
        } else if (item.type === 'figurepoints' && item.graph?.mode === 'segments') {
            line(item.graph.pick === 'one' ? 'Select one segment' : 'Select all matching segments');
            line(item.scoring === 'segment' ? 'By segment · An incorrect selection earns zero.' : 'All or nothing');
            for (const [index,weight] of item.targets) {
                const label = item.labels.slice(index-1,index+1);
                line(label + (item.scoring === 'segment' ? ' · ' + shares(weight) : ''));
            }
        } else if (item.type === 'figurepoints') {
            line(item.scoring === 'all' ? 'All or nothing' : item.scoring === 'axis' ? 'By coordinate' : 'By point');
            item.targets.forEach(([x,y,weight],i) => {
                const [fixedX,fixedY] = item.graph?.locks[i] ?? [null,null];
                const fixed = fixedX !== null && fixedY !== null;
                const rule = fixed ? 'Given point' : fixedX !== null ? 'Enter y' : fixedY !== null ? 'Enter x' : 'Enter x and y';
                line(item.labels[i] + ' (' + x + ', ' + y + ') · ' + rule +
                    (fixed || item.scoring === 'all' ? '' : ' · ' + shares(weight)));
            });
        } else if (item.type === 'figuremolecule') {
            const model=moleculeModels.find(m=>m.name===item.molecule);
            if (!model || !Array.isArray(item.criteria)) return line('Check the molecule and grading rules.');
            line(model.name+' · '+partial+' · Rotation never affects the score.');
            for (const rule of item.criteria) {
                const {check,weight,target,tolerance}=rule;
                const answers={
                    shape:'Molecular shape · '+model.shape,
                    geometry:'Electron geometry · '+model.geometry,
                    lone:'Lone pairs on the central atom · '+model.lone.length,
                    angle:'Any pair · angle within ±'+tolerance+'° of the model',
                    pair:'Any pair that forms '+target+'°'
                };
                line(answers[check]+(item.partial?' · '+shares(weight):''));
                if (check==='angle' || check==='pair') {
                    for (const angle of new Set(model.pairs.map(row=>row[2]))) {
                        if (check==='pair' && angle!==target) continue;
                        const pairs=model.pairs.filter(row=>row[2]===angle).map(([a,b])=>a+'–'+b);
                        line(angle+'° · '+pairs.join(', '));
                    }
                }
            }
        } else if (item.type === 'figuregrid' || item.type === 'figuretriangle') {
            const grid = item.type === 'figuregrid';
            const example = grid ? 'side positions ' + item.solution.join(', ') :
                'offset ' + item.solution.offset + ', height ' + item.solution.height;
            line('Example solution · ' + example);
            line(partial + ' · Only the selected measurements count.');
            for (const rule of item.criteria) {
                line(rule.measure + ' ±' + rule.tolerance + (item.partial ? ' · ' + shares(rule.weight) : ''));
            }
        } else if (item.type === 'figureangle') {
            line('Full credit · ' + item.target + '° ±' + item.tolerance + '°');
            if (item.near) line(item.near.percent + '% credit for other answers within ' + item.near.tolerance +
                '° of ' + item.target + '°.');
        } else if (item.type === 'figuretarget') {
            for (const zone of item.zones) {
                line((zone.shape === 'rectangle' ? 'Rectangle' : 'Ellipse') +
                    ' · Center ' + zone.x + '% across, ' + zone.y + '% down · Width ' + (2*zone.rx) +
                    '%, height ' + (2*zone.ry) + '% · ' + zone.credit + '% credit');
            }
        } else if (item.type === 'figureviews') {
            item.views.forEach((view,i) => line('Figure ' + (i + 1) + ' · ' + view.alt + ' · ' + view.credit + '% credit'));
        } else if (specimenParts(item.type)) {
            const parts = specimenParts(item.type);
            line(partial);
            for (const target of item.targets) {
                line(parts[target] + (item.partial ? ' · ' + shares(item.partWeights?.[target] ?? 1) : ''));
            }
        }
    }

    // Never mount an editor for an already added question. Besides ordinary
    // inputs, a marker drag or an asynchronous redraw can also change a card.
    function publishedQuestion(item, parent, index) {
        const card = node('fieldset', null, parent);
        node('legend', 'Question ' + (index + 1) + ' · ' + item.points +
            (Number(item.points) === 1 ? ' point' : ' points'), card);
        node('strong', item.title || item.prompt, card);
        if (item.diagram?.alt) node('p', item.diagram.alt, card);
        const actions = node('div', null, card);
        actions.className = 'studio-actions';
        const preview = button('Preview question', actions, () => {
            // Focusing the card selects it in the normal live preview, even
            // where a pointer click does not focus a button automatically.
            preview.focus({preventScroll:true});
            byId('hide-tools').click();
            const toggle = byId('live-toggle');
            if (!toggle.checked) toggle.click();
            const live = byId('live');
            live.tabIndex = -1;
            live.focus({preventScroll:true});
            live.scrollIntoView({block:'nearest'});
        });
        preview.dataset.previewQuestion = '';
        button('Copy to new draft', actions, () => {
            if (!state.draft.published || state.draft.questions[index] !== item) return;
            const others=state.draft.questions.length>1;
            editor.append(copyAdded(item));
            parent.firstElementChild?.querySelector('textarea,select')?.focus({preventScroll:true});
            message('Question ' + (index + 1) + ' copied to a new draft. The assessment is unchanged.' +
                (others ? ' To copy another, use Reuse assigned questions.' : ''));
        });
        const details = questionDetails(card, item);
        if (item.referenceKey) node('p', (hasCoefficientFields(item)?'Worksheet reference for comparison only · ':
            'Teacher reference · ') + item.referenceKey, details);
        if (item.type === 'table' || isActivity(item)) {
            details.addEventListener('toggle', function showGrading() {
                if (!details.open) return;
                details.removeEventListener('toggle', showGrading);
                publishedGrading(details, item);
            });
        }
    }

    function renderDraft() {
        const published = Boolean(state.draft.published);
        byId('your-draft').textContent = published ? 'Added questions' : 'Your draft';
        byId('published-note').hidden = byId('copy-all').hidden = !published;
        byId('draft-title').readOnly = published;
        byId('draft-title').value = state.draft.title ?? '';
        for (const field of byId('library-form').querySelectorAll('input')) {
            field.value = state.draft.library?.[field.name] ?? '';
        }
        const source = byId('draft-source-note');
        source.textContent = [state.draft.sourceLabel, state.draft.reviewNotes].filter(Boolean).join('\n');
        source.hidden = !source.textContent;
        for (const card of byId('draft-questions').children) card.dispatchEvent(new Event('studio-remove'));
        byId('draft-questions').replaceChildren();
        const items = state.draft.questions;
        byId('draft-empty').hidden = items.length > 0;
        byId('draft-content').hidden = items.length === 0;
        const renderQuestion = published ? publishedQuestion : editQuestion;
        items.forEach((item, index) => renderQuestion(item, byId('draft-questions'), index, items));
        items.forEach(rememberApproved);
        items.forEach(rememberHold);
        editor.summary();
        refreshSource();
        refreshWorksheetReview();
        byId('add-draft').disabled = items.length >= 100 && !state.draft.published;
        if (byId('reuse')) byId('reuse').disabled=byId('add-draft').disabled;
        byId('check').disabled = byId('save-draft').disabled = items.length === 0;
        byId('publish').disabled = true;
        byId('save-library').disabled = true;
        byId('repair').disabled = true;
        byId('save-draft').disabled ||= Boolean(state.draft.published);
        if (state.draft.published) byId('publish').textContent = 'Draft added';
        else byId('publish').textContent = 'Add checked draft to assessment';
        publishNote();
        renderComposer();
    }

    function renderEngineCheck(card, item, source) {
        if (item.error) {
            node('p', item.error, card).className = 'studio-error';
            return;
        }
        if (source && (source.removedBookFigure || source.diagram?.bookReview || Object.hasOwn(source,'figureAnswerReview'))) {
            node('p','Trial scores use the current answer key. Check it against the changed figure before assigning.',card)
                .className='studio-book-review';
        }
        node('p', worksheetPoints(item) + ' · rendered at seeds ' + item.seeds.join(', ') +
            (item.scoredParts ? ' · ' + item.scoredParts + ' auto-scored parts checked' : ''), card);
        if (item.note) node('p', item.note, card);
        const practice=practiceOption(source);
        if (practice?.enabled) node('p','Previewing one of '+practice.versions.count+' automatically graded versions.',card);
        const breakdown=source && partPointSummary(source);
        if (breakdown) node('p',breakdown,card);
        const rendered = node('div', null, card);
        rendered.className = 'studio-question-preview';
        rendered.innerHTML = item.html;
        // The native engine renders each preview as a standalone question 1.
        // A live or pin preview also returns index 0. Resolve the actual card
        // first and keep the renderer's localized prefix and part descriptions.
        const position = state.draft.questions.indexOf(source);
        const index = position < 0 ? item.index : position;
        const region = rendered.querySelector('.question[role="region"][aria-label]');
        const prefix = region?.getAttribute('aria-label');
        if (Number.isInteger(index) && index > 0 && prefix?.endsWith(' 1')) {
            const label = prefix.slice(0, -1) + (index + 1);
            region.setAttribute('aria-label', label);
            for (const field of region.querySelectorAll(':is(input,select,textarea,[role="group"],[role="radiogroup"])[aria-label]')) {
                const name = field.getAttribute('aria-label');
                if (name === prefix || name.startsWith(prefix + ' ')) {
                    field.setAttribute('aria-label', label + name.slice(prefix.length));
                }
            }
        }
        renderWorksheetTex?.(rendered);
        window.rendermathnode?.(rendered);
        previewActivity(rendered,source);
        trialControls({card,rendered,source,api,node,button,root,aiCheck:item.aiCheck});
    }

    const questionList=numbers=>(numbers.length===1?'Question ':'Questions ')+numbers.map(i=>i+1).join(', ');

    // Publishing and the library need the teacher's approval of every imported card.
    function awaitingApproval() {
        return state.draft.questions.flatMap((item,index)=>item.worksheetImport && item.approved!==true ? [index] : []);
    }

    const approvalHeld=index=>byId('draft-questions').children[index]?.querySelector('[data-approval]')?.disabled===true;

    function editorField(index,at) {
        const card=byId('draft-questions').children[index];
        if (at.row!==undefined) return card?.querySelector('.studio-table-editor table')
            ?.rows[at.row]?.cells[at.col]?.querySelector('input');
        const section=at.part===undefined?card:card?.querySelector('.studio-parts')?.children[at.part];
        return section?.querySelector('[data-review-field="'+at.field+'"]');
    }

    // Point at the empty field itself, not only at the message about it.
    function markField(index,at,parent) {
        const target=editorField(index,at);
        if (!target) return;
        target.setAttribute('aria-invalid','true');
        target.addEventListener('input',()=>target.removeAttribute('aria-invalid'),{once:true});
        button('Go to the field',parent,()=>{
            const details=target.closest('details');
            if (details) details.open=true;
            target.focus({preventScroll:true});
            target.scrollIntoView({block:'center'});
        });
    }

    function showChecks(checks, requireWrittenRubrics = false) {
        state.requireWrittenRubrics = requireWrittenRubrics;
        const preview = byId('preview');
        preview.replaceChildren();
        // A successful answer check cannot resolve an imported credit discrepancy.
        if (!state.draft.published) checks=checks.map(check=>{
            const source=state.draft.questions[check.index];
            if (!source?.worksheetImport) return check;
            const error=pointProblem(source)?.message || (!check.error && checkSourcePoints(source) &&
                'Check the points against the worksheet and approve the question.');
            return error ? {...check,error} : check;
        });
        const hasErrors = checks.some(item => item.error);
        const manualReview = checks.some(check => {
            const item = state.draft.questions[check.index];
            return check.error && item && (isActivity(item) || item.worksheetImport || item.diagram || Object.hasOwn(item,'figureAnswerReview') || item.variants || item.type === 'plot');
        });
        byId('repair').disabled = Boolean(state.draft.published) || !draftReady || !hasErrors || manualReview || state.draft.questions.length > 10;
        const waiting=awaitingApproval();
        byId('publish').disabled = hasErrors || waiting.length>0 || Boolean(state.draft.published);
        byId('save-library').disabled = hasErrors || waiting.length>0;
        // A card with another problem cannot be fixed by approving it.
        const held=waiting.filter(index=>approvalHeld(index) || checks.some(check=>
            check.index===index && check.error && !/approve it/.test(check.error)));
        publishNote(hasErrors,held);
        if (waiting.length) {
            const notice=node('div',null,preview);
            notice.className='studio-approval-needed';
            const open=waiting.filter(index=>!held.includes(index));
            if (state.draft.published) node('p',questionList(waiting)+': not approved. Copy to a new draft and approve before saving to your library.',notice);
            else {
                if (open.length) node('p',questionList(open)+': approve before adding to the assessment or your library.',notice);
                if (held.length) node('p',questionList(held)+': fix the problem shown below first, then approve.',notice);
            }
        }
        node('h3', 'Native engine preview', preview);
        for (const item of checks) {
            const card = node('article', null, preview);
            node('h4', 'Question ' + (item.index + 1), card);
            const source=state.draft.questions[item.index];
            // An approval box that is off cannot be what the teacher is asked to use.
            const shown=item.error && source?.worksheetImport && approvalHeld(item.index) && /approve it/.test(item.error) ?
                {...item,error:'Fix the problem shown on this question’s card first. The approval box is off until then.'} : item;
            renderEngineCheck(card,shown,source);
            if (item.at && !state.draft.published) markField(item.index,item.at,card);
            if (!item.error && source?.type==='plot' && source.plotGrading)
                describePlot(source,card,node,true);
        }
    }

    function composerTargetsCurrent() {
        return composer.targets.every((item, index) =>
            state.draft.questions.includes(item) && JSON.stringify(item) === composer.originals[index]);
    }

    const referenceKey = book => book.url ?? 'pdf:' + book.id;
    const courseReferences = () => [...state.courseBooks, ...state.coursePdfs];

    function selectedCourseReference() {
        const {referenceBook} = byId('compose').elements;
        return courseReferences().find(book => referenceKey(book) === referenceBook.value);
    }

    function lockReferenceControls() {
        const {referenceBook, reference, pdfChapter, firstPage, lastPage} = byId('compose').elements;
        referenceBook.disabled = !draftReady || composer.turns.length > 0;
        reference.disabled = referenceBook.disabled || byId('compose-reference-location').hidden;
        pdfChapter.disabled = referenceBook.disabled || byId('compose-pdf-chapters').hidden;
        firstPage.disabled = lastPage.disabled = referenceBook.disabled || byId('compose-pdf-pages').hidden;
    }

    function showPdfLocation(book) {
        const {pdfChapter, firstPage} = byId('compose').elements;
        const hasChapters = Boolean(book?.chapters?.length);
        const usePages = Boolean(book) && (!hasChapters || pdfChapter.value === 'pages');
        byId('compose-pdf-chapters').hidden = !hasChapters;
        byId('compose-pdf-pages').hidden = !usePages;
        pdfChapter.required = hasChapters;
        firstPage.required = usePages;
        const status = byId('compose-pdf-chapter-status');
        status.textContent = book?.detectingChapters ? 'Looking for PDF chapters…'
            : book && !hasChapters && Array.isArray(book.chapters) ? 'No chapters detected. You can enter a page range.' : '';
        status.hidden = !status.textContent;
        lockReferenceControls();
    }

    function showCourseBookLocations(previous = {}) {
        const {reference, pdfChapter, firstPage, lastPage} = byId('compose').elements;
        const book = selectedCourseReference();
        const pdf = book?.pages > 0;
        byId('compose-reference-location').hidden = !book || pdf;
        byId('compose-pdf-location').hidden = !pdf;
        byId('compose-pdf-page-count').textContent = pdf ? book.pages + (Number(book.pages) === 1 ? ' PDF page' : ' PDF pages') : '';
        reference.required = Boolean(book) && !pdf;
        firstPage.max = lastPage.max = pdf ? book.pages : '';
        firstPage.value = pdf ? previous.firstPage ?? '' : '';
        lastPage.value = pdf ? previous.lastPage ?? '' : '';
        reference.replaceChildren(reference.options[0]);
        if (book && !pdf) {
            for (const chapter of book.chapters) {
                const group = node('optgroup', null, reference);
                group.label = chapter.number + ' · ' + chapter.title;
                if (chapter.wholeChapter) node('option', 'Whole chapter ' + chapter.number, group).value = chapter.number;
                for (const section of chapter.sections) {
                    node('option', section.number + ' · ' + section.title, group).value = chapter.number + '/' + section.number;
                }
            }
        }
        reference.value = [...reference.options].some(option => option.value === previous.reference) ? previous.reference : '';
        const placeholder = pdfChapter.options[0];
        const pageRange = pdfChapter.querySelector('option[value="pages"]');
        pdfChapter.replaceChildren(placeholder, pageRange);
        if (pdf && book.chapters?.length) {
            for (const chapter of book.chapters) {
                const option = node('option', chapter.title);
                option.value = chapter.firstPage;
                pdfChapter.insertBefore(option, pageRange);
            }
        }
        pdfChapter.value = [...pdfChapter.options].some(option => option.value === previous.pdfChapter) ? previous.pdfChapter : '';
        showPdfLocation(pdf ? book : null);
    }

    async function detectSavedPdfChapters() {
        const book = selectedCourseReference();
        if (!book || book.url || book.chapters !== null || book.detectingChapters) return;
        book.detectingChapters = true;
        showPdfLocation(book);
        try {
            book.chapters = (await api('detectCoursePdfChapters', {pdfId: Number(book.id)})).chapters;
        } catch {
            book.chapters = [];
        } finally {
            book.detectingChapters = false;
            const current = state.coursePdfs.find(pdf => pdf.id === book.id);
            if (current) current.chapters = book.chapters;
            if (current && selectedCourseReference() === current) {
                const {firstPage, lastPage} = byId('compose').elements;
                showCourseBookLocations({pdfChapter: firstPage.value ? 'pages' : '', firstPage: firstPage.value, lastPage: lastPage.value});
            }
        }
    }

    function showCourseBooks() {
        const books = courseReferences();
        byId('compose-reference').hidden = !books.length;
        const {referenceBook, reference, pdfChapter, firstPage, lastPage} = byId('compose').elements;
        const selection = referenceBook.value;
        const location = {reference: reference.value, pdfChapter: pdfChapter.value, firstPage: firstPage.value, lastPage: lastPage.value};
        referenceBook.replaceChildren(referenceBook.options[0]);
        const list = byId('course-books');
        list.hidden = !books.length;
        list.replaceChildren();
        for (const book of books) {
            const label = book.url ? book.title : book.title + ' (PDF)';
            node('option', label, referenceBook).value = referenceKey(book);
            const item = node('li', null, list);
            node('span', book.url ? label : label + ' · ' + book.pages + (Number(book.pages) === 1 ? ' page' : ' pages'), item);
            const actions = node('div', null, item);
            actions.className = 'studio-book-actions';
            if (draftReady) {
                const use = button('Use in composer', actions, () => {
                    if (referenceBook.disabled) {
                        message('Start a new conversation in the composer to choose a different reference.', true, 'course-book-message');
                        byId('compose-reset').focus();
                        return;
                    }
                    referenceBook.value = referenceKey(book);
                    referenceBook.dispatchEvent(new Event('change', {bubbles: true}));
                    const next = book.url ? reference : pdfChapter.disabled ? firstPage : pdfChapter;
                    next.focus();
                });
                use.setAttribute('aria-label', 'Use ' + book.title + ' in composer');
            }
            const remove = button('Remove', actions, async () => {
                await run('Removing course book…', async () => {
                    if (book.url) {
                        state.courseBooks = (await api('removeCourseBook', {bookUrl: book.url})).courseBooks;
                    } else {
                        state.coursePdfs = (await api('removeCoursePdf', {pdfId: Number(book.id)})).coursePdfs;
                    }
                    showCourseBooks();
                    return 'Removed ' + book.title + ' from the course.';
                }, 'course-book-message');
                (remove.isConnected ? remove : book.url ? byId('course-book').elements.bookUrl : byId('course-pdf').elements.pdfTitle).focus();
            });
            remove.setAttribute('aria-label', 'Remove ' + book.title);
        }
        referenceBook.value = books.some(book => referenceKey(book) === selection) ? selection : '';
        showCourseBookLocations(referenceBook.value ? location : {});
        refreshBookBankChoices(books);
    }

    function renderComposer() {
        const {target, count} = byId('compose').elements;
        const continuing = composer.turns.length > 0;
        const previousSelection = target.value;
        target.replaceChildren();
        if (continuing) {
            const label = composer.targets.length === 1
                ? composer.targets[0].title || 'Selected question'
                : composer.targets.length > 1 ? 'Questions from this conversation' : 'New questions';
            node('option', label, target);
        } else {
            node('option', 'New questions', target).value = '';
            state.draft.questions.forEach((item, index) => {
                const label = 'Question ' + (index + 1) + (item.title ? ' · ' + item.title : '');
                node('option', label + (state.draft.published ? ' (revise a copy)' : ''), target).value = index;
            });
            if ([...target.options].some(option => option.value === previousSelection)) target.value = previousSelection;
        }
        target.disabled = !draftReady || continuing;
        lockReferenceControls();
        const setup = byId('compose-setup');
        setup.hidden = continuing ? Boolean(composer.targets.length || composer.proposal) : target.value !== '';
        count.disabled = !draftReady || setup.hidden;
        byId('compose-count').hidden = setup.hidden;
        byId('compose-count').parentElement.classList.toggle('studio-compose-locked', setup.hidden);
        for (const field of setup.querySelectorAll('input, select')) field.disabled = !draftReady || setup.hidden;
        byId('compose-options').hidden = setup.hidden;
        byId('compose-reset').hidden = !continuing;

        const chat = byId('conversation');
        chat.hidden = !continuing;
        chat.replaceChildren();
        for (const {request, reply} of composer.turns) {
            const teacher = node('li', null, chat);
            teacher.className = 'studio-teacher-message';
            node('strong', 'You', teacher);
            node('p', request, teacher);
            const assistant = node('li', null, chat);
            node('strong', 'AI', assistant);
            node('p', reply, assistant);
        }
        chat.scrollTop = chat.scrollHeight;

        const preview = byId('compose-proposal');
        preview.replaceChildren();
        preview.hidden = !composer.proposal;
        if (!composer.proposal) return;
        const {draft, checks, sourceLabel} = composer.proposal;
        node('h3', 'Proposed questions', preview);
        if (sourceLabel) node('p', 'Reference · ' + sourceLabel, preview);
        renderDraftReview(preview, draft, checks);
        const actions = node('div', null, preview);
        actions.className = 'studio-actions';
        const label = composer.targets.length && !state.draft.published ? 'Use revision in draft' : 'Add to draft';
        button(label, actions, applyComposerProposal).className = 'studio-primary';
        button('Discard proposal', actions, () => {
            composer.proposal = null;
            renderComposer();
            message('Proposal discarded.', false, 'compose-message');
            byId('compose').elements.brief.focus();
        });
    }

    function renderDraftReview(preview, draft, checks) {
        draft.questions.forEach((item, index) => {
            const card = node('article', null, preview);
            node('h4', item.title || 'Question ' + (index + 1), card);
            renderEngineCheck(card, checks[index], item);
            questionDetails(card, item);
        });
    }

    function questionDetails(card, item) {
        const parts = item.type === 'multipart' && Array.isArray(item.parts) ? item.parts : [item];
        const details = node('details', null, card);
        const practice=practiceOption(item);
        node('summary', practice?.enabled?'Original question and practice versions':'Prompt, answers and rubric', details);
        if (practice?.enabled) practiceInfo(details,practice,node);
        if (item.type === 'multipart') node('p', item.prompt, details);
        parts.forEach((part, partIndex) => {
            if (parts.length > 1) node('h5', 'Part ' + (partIndex + 1) + ' · ' + part.points + ' points', details);
            node('p', part.prompt, details);
            if (part.type==='plot') describePlot(part,details,node);
            // A question with paired values can retain an inactive fixed
            // number so the teacher can switch back to a single version.
            if (part.type === 'number' && typeof part.variants === 'string' && part.variants.trim()) {
                node('p', 'Randomized value → answer', details);
                const pairs = node('ul', null, details);
                for (const row of part.variants.trim().split(/\r\n|[\r\n\v\f\u0085\u2028\u2029]/)) {
                    node('li', row.split(',').map(value => value.trim()).join(' → '), pairs);
                }
            } else {
                for (const [key, label] of Object.entries(fields[part.type] || {})) {
                    if (part[key] !== undefined && part[key] !== '') node('p', (practice?.enabled && key==='number'?'Original worksheet answer':label) + ' · ' + part[key], details);
                }
            }
            if (part.type === 'number') {
                for (const [key, label] of [['units','Required units'],['tolerance','Absolute tolerance'],['sigfigs','Significant figures']]) {
                    if (part[key] != null && part[key] !== '') node('p', label + ' · ' + part[key], details);
                }
                if (part.exactUnit) node('p','Use the exact unit symbol and capitalization.',details);
                if ([part.tolerance, part.sigfigs].every(value => value != null && value !== '')) {
                    node('p', 'Significant figures determine the grade. The absolute tolerance is ignored.', details);
                }
            }
            if (part.roundMatch) node('p', 'Margin · ' + marginText(part.roundMatch), details);
            if (part.rubric) node('p', part.rubric, details).className = 'studio-composer-answer';
        });
        return details;
    }

    function refreshBookBankChoices(books) {
        const select = byId('book-bank-form').elements.book;
        const selected = select.value;
        select.replaceChildren(select.options[0]);
        for (const book of books) {
            node('option', book.title + (book.url ? '' : ' (PDF)'), select).value = referenceKey(book);
        }
        select.value = books.some(book => referenceKey(book) === selected) ? selected : '';
        byId('book-bank').hidden = !books.length;
        if (selected && !select.value) loadBookBank();
        else renderBookBank();
    }

    function renderBookBank() {
        const form = byId('book-bank-form');
        const chapters = bookBank.data?.chapters ?? [];
        const pending = chapters.some(chapter => !chapter.questionCount && !chapter.error);
        const failed = chapters.some(chapter => chapter.error);
        const ready = chapters.filter(chapter => chapter.questionCount);
        const unavailable = bookBank.loading || bookBank.running;
        form.elements.book.disabled = bookBank.running;
        form.elements.count.disabled = unavailable || Boolean(bookBank.data);
        if (bookBank.data) form.elements.count.value = bookBank.data.count;
        const submit = form.querySelector('button[type=submit]');
        submit.textContent = bookBank.data ? (pending ? 'Continue drafting' : failed ? 'Retry failed chapters' : 'Drafting complete') : 'Draft question bank';
        submit.disabled = !draftReady || !form.elements.book.value || unavailable || (Boolean(bookBank.data) && !pending && !failed);
        byId('pause-book-bank').hidden = !bookBank.running;
        byId('pause-book-bank').disabled = bookBank.paused;
        byId('save-book-bank').hidden = !ready.some(chapter => chapter.checked);
        byId('save-book-bank').disabled = unavailable;

        const list = byId('book-bank-chapters');
        list.hidden = !chapters.length;
        list.replaceChildren();
        for (const chapter of chapters) {
            const row = node('li', null, list);
            node('strong', chapter.title, row);
            const status = chapter.questionCount ? chapter.questionCount + ' drafted' + (chapter.checked ? '' : ' · Needs edits')
                : chapter.error ?? (chapter.running ? 'Drafting' : 'Waiting');
            node('p', status, row);
            if (chapter.questionCount) {
                button('Review ' + chapter.title, row, () => reviewBookBankChapter(chapter.key)).disabled = unavailable;
            }
        }
    }

    async function loadBookBank() {
        const book = byId('book-bank-form').elements.book.value;
        const selection = ++bookBank.selection;
        bookBank.data = null;
        bookBank.loading = Boolean(book);
        byId('book-bank-review').hidden = true;
        message(book ? 'Loading book drafts…' : '', false, 'book-bank-message');
        renderBookBank();
        if (!book) return;
        try {
            const {bank} = await api('loadCourseBookDrafts', {book});
            if (selection !== bookBank.selection) return;
            bookBank.data = bank;
            message('', false, 'book-bank-message');
        } catch (error) {
            if (selection === bookBank.selection) message(error.message, true, 'book-bank-message');
        } finally {
            if (selection === bookBank.selection) {
                bookBank.loading = false;
                renderBookBank();
            }
        }
    }

    async function reviewBookBankChapter(chapter) {
        const book = byId('book-bank-form').elements.book.value;
        const review = byId('book-bank-review');
        await run('Loading chapter draft…', async () => {
            const {draft, checks} = await api('reviewBookChapter', {book, chapter});
            review.hidden = false;
            review.replaceChildren();
            node('h3', draft.title, review);
            node('p', draft.sourceLabel, review);
            renderDraftReview(review, draft, checks);
            button('Copy chapter to Your draft', review, () => {
                if (state.draft.questions.length) {
                    message('Your draft already has questions. Review this chapter here or open an empty assessment draft to edit a copy.', true, 'book-bank-message');
                    return;
                }
                state.draft = copy(draft);
                session.change();
                renderDraft();
                showChecks(checks, true);
                byId('draft-title').focus();
            });
        }, 'book-bank-message');
    }

    function applyComposerProposal(event) {
        if (guardPendingFigure(event,composer.targets)) return;
        if (!composerTargetsCurrent()) {
            message('The draft question changed. Start a new conversation to revise its current version.', true, 'compose-message');
            return;
        }
        const {draft} = composer.proposal;
        const questions = draft.questions.map((item, index) => {
            const original = composer.targets[index];
            const revised = {...item};
            if (original?.librarySection) revised.librarySection = original.librarySection;
            // A revised import is still an import, and the revision is unchecked.
            if (original?.worksheetImport) Object.assign(revised,{worksheetImport:true,approved:false});
            if (!revised.sourceLabel && original?.sourceLabel) revised.sourceLabel = original.sourceLabel;
            return revised;
        });
        if (state.draft.published) {
            state.draft = {title: draft.title, questions};
        } else if (composer.targets.length) {
            composer.targets.forEach((item, index) => {
                state.draft.questions[state.draft.questions.indexOf(item)] = questions[index];
            });
        } else {
            if (state.draft.questions.length + questions.length > 100) {
                message('A draft can have up to 100 questions. Make room before adding these.', true, 'compose-message');
                return;
            }
            state.draft.title ||= draft.title;
            state.draft.questions.push(...questions);
        }
        composer.targets = questions;
        composer.originals = questions.map(item => JSON.stringify(item));
        composer.proposal = null;
        invalidateDraft();
        renderDraft();
        message('Changes are in your draft. Use Check and preview before adding them to the assessment.', false, 'compose-message');
        byId('compose').elements.brief.focus();
    }

    function copy(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function layoutChange(change) {
        state.history.push(copy(state.sheet));
        if (state.history.length > 25) state.history.shift();
        change();
        renderSheet();
    }

    function freshId() {
        return Array.from(crypto.getRandomValues(new Uint8Array(8)), value => value.toString(16).padStart(2, '0')).join('');
    }

    function placeQuestion(origin, id, before) {
        if (!state.sheet || id === before) return;
        const items = state.sheet.questions;
        if (origin === 'shelf') {
            const source = state.shelf.find(item => item.id === id);
            if (source && items.length < 150) {
                layoutChange(() => {
                    // Each refresh can use different seeds. Keep the exact figures
                    // belonging to this copy without replacing earlier diagrams.
                    for (const [, key] of source.html.matchAll(/#stem-worksheet-figure-([a-f0-9]{64})\b/g)) {
                        if (state.shelfFigures[key]) {
                            // Older saves serialized an emptied PHP map as [].
                            // JSON drops string properties on a JavaScript array.
                            if (!state.sheet.figures || Array.isArray(state.sheet.figures)) state.sheet.figures = {};
                            state.sheet.figures[key] = state.shelfFigures[key];
                        }
                    }
                    const index = items.findIndex(item => item.id === before);
                    items.splice(index < 0 ? items.length : index, 0, {...copy(source), id: freshId()});
                });
            }
        } else if (origin === 'sheet') {
            const index = items.findIndex(item => item.id === id);
            if (index >= 0) {
                layoutChange(() => {
                    const [item] = items.splice(index, 1);
                    const dest = items.findIndex(item => item.id === before);
                    items.splice(dest < 0 ? items.length : dest, 0, item);
                });
            }
        }
    }

    function draggable(el, origin, id) {
        el.draggable = true;
        el.addEventListener('dragstart', event => {
            event.dataTransfer.setData('application/x-myopenstem-question', origin + '/' + id);
            event.dataTransfer.effectAllowed = origin === 'shelf' ? 'copy' : 'move';
        });
    }

    function droppable(el, before) {
        el.ondragover = event => {
            if (event.dataTransfer.types.includes('application/x-myopenstem-question')) {
                event.preventDefault();
                event.stopPropagation();
                el.classList.add('studio-drag-over');
            }
        };
        el.ondragleave = event => {
            if (!el.contains(event.relatedTarget)) el.classList.remove('studio-drag-over');
        };
        el.ondrop = event => {
            el.classList.remove('studio-drag-over');
            const [origin, id] = event.dataTransfer.getData('application/x-myopenstem-question').split('/');
            if (id) {
                event.preventDefault();
                event.stopPropagation();
                placeQuestion(origin, id, before);
            }
        };
    }

    function worksheetContent(element, html, figures) {
        const template = element.ownerDocument.createElement('template');
        template.innerHTML = html;
        for (const img of template.content.querySelectorAll('img')) {
            const id = /^#stem-worksheet-figure-([a-f0-9]{64})$/.exec(img.getAttribute('src'))?.[1];
            if (id) {
                const figure = figures?.[id];
                if (!figure) {
                    img.replaceWith(element.ownerDocument.createTextNode(img.alt || 'Missing figure'));
                    continue;
                }
                img.dataset.worksheetFigure = id;
                img.src = 'data:' + figure.mimeType + ';base64,' + figure.data;
            }
        }
        element.replaceChildren(template.content);
    }

    function renderWorksheetPreview(element, html) {
        worksheetContent(element, html, state.sheet.figures);
        renderWorksheetTex?.(element);
        window.rendermathnode?.(element);
    }

    function worksheetPoints(item) {
        return item.points + (Number(item.points) === 1 ? ' point' : ' points');
    }

    function worksheetParts(item) {
        if (item.parts.length > 6 && item.parts.every(points => points === item.parts[0])) {
            return item.parts.length + ' equally weighted parts';
        }
        return item.parts.map((points, i) => 'Part ' + (i + 1) + ' · ' + worksheetPoints({points})).join(' | ');
    }

    function renderSheet() {
        const shelf = byId('shelf');
        const list = byId('sheet-items');
        shelf.replaceChildren();
        list.replaceChildren();
        byId('desk').hidden = byId('worksheet-tools').hidden = !state.sheet;
        byId('sheet-empty').hidden = Boolean(state.sheet);
        for (const action of ['save-sheet', 'download', 'print', 'key', 'docx']) byId(action).disabled = !state.sheet;
        byId('vershion').disabled = !state.sheet?.questions.length;
        byId('undo').disabled = state.history.length === 0;
        byId('sheet-title').disabled = byId('sheet-directions').disabled = !state.sheet;
        if (!state.sheet) return;
        byId('sheet-title').value = state.sheet.title;
        byId('sheet-directions').value = state.sheet.directions;
        droppable(list);
        for (const [index, item] of state.shelf.entries()) {
            const entry = node('div', null, shelf);
            entry.className = 'studio-shelf-item';
            const preview = document.createElement('template');
            preview.innerHTML = item.html;
            const text = preview.content.textContent.replace(/\s+/g,' ').trim();
            const label = 'Question ' + (index + 1);
            node('span', label + (text ? ' · ' + (text.length > 64 ? text.slice(0,63) + '…' : text) : ''), entry);
            draggable(entry, 'shelf', item.id);
            button('Add', entry, () => placeQuestion('shelf', item.id)).setAttribute('aria-label', 'Add ' + label);
        }
        const items = state.sheet.questions;
        items.forEach((item, index) => {
            const row = node('li', null, list);
            droppable(row, item.id);
            const bar = node('div', null, row);
            bar.className = 'studio-actions';
            const handle = node('strong', 'Drag to move', bar);
            handle.className = 'studio-handle';
            draggable(handle, 'sheet', item.id);
            button('Move up', bar, () => placeQuestion('sheet', item.id, items[index - 1].id)).disabled = index === 0;
            button('Move down', bar, () => placeQuestion('sheet', item.id, items[index + 2]?.id)).disabled = index === items.length - 1;
            button('Remove', bar, () => layoutChange(() => items.splice(index, 1)));
            field(row, 'Printed heading (optional)', item.title, value => { item.title = value; }).maxLength = 254;
            node('p', worksheetPoints(item) + (item.parts.length ? ' · ' + worksheetParts(item) : ''), row);
            const content = node('div', null, row);
            content.className = 'studio-question-html';
            renderWorksheetPreview(content, item.html);
            const editing = node('details', null, row);
            node('summary', 'Edit question text and answer key', editing);
            const editable = node('div', null, editing);
            editable.className = 'studio-editable';
            editable.setAttribute('contenteditable', 'true');
            editable.setAttribute('role', 'textbox');
            editable.setAttribute('aria-label', 'Question text');
            editable.setAttribute('aria-multiline', 'true');
            worksheetContent(editable, item.html, state.sheet.figures);
            editable.addEventListener('paste', event => {
                event.preventDefault();
                document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
            });
            editable.addEventListener('drop', event => event.preventDefault());
            editable.addEventListener('input', () => {
                const copy = editable.cloneNode(true);
                for (const img of copy.querySelectorAll('img[data-worksheet-figure]')) {
                    img.setAttribute('src', '#stem-worksheet-figure-' + img.dataset.worksheetFigure);
                    delete img.dataset.worksheetFigure;
                }
                item.html = copy.innerHTML;
                renderWorksheetPreview(content, item.html);
            });
            field(editing, 'Answer key', item.key, value => { item.key = value; }, {rows: 2});
            field(row, 'Work lines', item.lines, value => { item.lines = Number(value); }, {type: 'number', max: 20, step: '1'});
            field(row, 'Start on a new page', item.pageBreak, value => { item.pageBreak = value; }, {type: 'checkbox'});
        });
        const end = node('li', 'Drop questions here to move them to the end', list);
        end.className = 'studio-drop';
    }

    function download(blob, name) {
        const url = URL.createObjectURL(blob);
        const link = node('a', null, document.body);
        link.href = url;
        link.download = name;
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 5000);
    }

    function worksheetFile(record) {
        // Match the openWorksheet request limit in bytes, including the
        // envelope and UTF-8 math symbols. Indentation can push a valid
        // large table over the limit when the teacher opens the file.
        return new Blob([JSON.stringify(record)], {type: 'application/json'});
    }

    function worksheetDocument(sheet, answerKey, print) {
        const doc = document.implementation.createHTMLDocument(sheet.title);
        const body = doc.body;
        node('h1', sheet.title + (answerKey ? ' · Answer key' : ''), body);
        if (sheet.directions) node('p', sheet.directions, body).className = 'worksheet-directions';
        if (!answerKey) node('p', 'Name _________________________    Date ______________', body);
        sheet.questions.forEach((item, index) => {
            const section = node('div', null, body);
            section.className = 'worksheet-question';
            if (item.pageBreak && index > 0) section.classList.add('worksheet-page-break');
            const title = item.title.trim() ? (index + 1) + '. ' + item.title : 'Question ' + (index + 1);
            node('h2', title + ' (' + worksheetPoints(item) + ')', section);
            if (item.parts.length) {
                node('p', worksheetParts(item), section);
            }
            worksheetContent(node('div', null, section), item.html, sheet.figures);
            if (answerKey) node('p', item.key || 'Teacher-scored response', section).className = 'worksheet-answer';
            else for (let line = 0; line < item.lines; line++) node('p', '____________________________________________________________', section);
        });
        body.querySelectorAll('img').forEach(img => {
            // The print document has a separate URL.
            img.src = new URL(img.getAttribute('src'), location.href).href;
        });
        if (print) {
            node('style', `
                @page { margin: .6in; }
                body { max-width: 49rem; margin: 2rem auto; padding: 0 1.5rem; font: 12pt/1.4 Georgia, serif; color: #25231f; overflow-wrap: anywhere; }
                h1, h2 { line-height: 1.18; break-after: avoid; }
                h2 { font-size: 14pt; }
                .worksheet-question { margin-block: 1.4rem; }
                img, svg { max-width: 100%; object-fit: contain; }
                .worksheet-directions, .worksheet-answer { white-space: pre-wrap; }
                .worksheet-answer { orphans: 2; widows: 2; }
                .worksheet-page-break { break-before: page; }
                .worksheet-print-controls { display:flex; gap:.5rem; flex-wrap:wrap; }
                .worksheet-print-controls button { padding:.55rem .8rem; min-height:44px; font:1rem system-ui; }
                :is(.studio-paper-table, .studio-paper-grid > table.gridded) { border-collapse:collapse; width:100%; }
                :is(.studio-paper-table, .studio-paper-grid > table.gridded) :is(th,td) { border:1px solid #555; padding:.24em; text-align:left; vertical-align:top; }
                .studio-paper-table ol { margin:0; padding-inline-start:1.4em; }
                .studio-paper-part { display:block; font:bold 8pt system-ui; color:#444; }
                .studio-paper-line { display:block; white-space:nowrap; }
                @media print {
                    body { margin:0; padding:0; }
                    .worksheet-print-controls, button { display:none; }
                    .worksheet-version + .worksheet-version { break-before:page; }
                    body[data-print="student"] .worksheet-key, body[data-print="key"] .worksheet-student { display:none; }
                    body[data-print="key"] .worksheet-student + .worksheet-key { break-before:auto; }
                    .worksheet-question { break-inside:avoid; }
                    .worksheet-question img { max-height:2.75in; width:auto; }
                    .studio-diagram img { max-height:none; }
                    .studio-paper-grid { overflow:visible !important; }
                    :is(.studio-paper-table, .studio-paper-grid > table.gridded) { table-layout:fixed; font:10pt/1.24 Georgia, serif; }
                    :is(.studio-paper-table, .studio-paper-grid > table.gridded) :is(th,td) { position:static !important; min-width:0 !important; max-width:none !important;
                        white-space:normal !important; overflow-wrap:anywhere; }
                    :is(.studio-paper-table, .studio-paper-grid > table.gridded) tr { break-inside:avoid; }
                    .studio-paper-table .studio-paper-line { font:7pt/2 Arial,sans-serif; letter-spacing:-.10em; }
                    :is(.studio-paper-table, .studio-paper-grid > table.gridded):has(tr > :nth-child(8)) { font-size:9pt; }
                    .studio-paper-table:has(tr > :nth-child(8)) ol { font-size:8pt; }
                    .worksheet-question:has(.studio-paper-table):has(.worksheet-answer) { break-inside:auto; }
                    .worksheet-question:has(.studio-paper-table) .worksheet-answer {
                        columns:2; column-gap:2em; font:10pt/1.25 Georgia,serif;
                    }
                }
            `, doc.head);
            const katexStyle = node('link', null, doc.head);
            katexStyle.rel = 'stylesheet';
            katexStyle.href = root.dataset.root + '/katex/katex.min.css';
            const scripts = ['javascript/mathjaxconfig.js', 'javascript/mathjax4/startup.js',
                'katex/katex.min.js', 'katex/auto-render.js?v=121426'];
            node('script', 'var mathjaxdisp=9; var uselocaljs=true; var staticroot=' + JSON.stringify(root.dataset.root) +
                '; function sendLTIresizemsg() {}' +
                ' document.addEventListener("DOMContentLoaded", function () { setupKatexTexRenderer()(document.body); });', doc.head);
            for (const name of scripts) {
                const script = node('script', null, doc.head);
                if (name.includes('/mathjax4/')) {
                    script.type = 'module';
                    script.id = 'MathJax-script';
                }
                if (name.startsWith('katex/')) script.defer = true;
                script.src = root.dataset.root + '/' + name;
            }
        }
        return doc;
    }

    function printControls(doc, versions = false) {
        const bar = node('div', null);
        bar.className = 'worksheet-print-controls';
        const targets = versions ? [['student','Print student copies'],['key','Print answer keys'],
            ['all','Print copies and keys']] : [['all','Print or save as PDF']];
        for (const [target,label] of targets) {
            const print = node('button', label, bar);
            print.type = 'button';
            print.dataset.print = target;
            if (target === 'all') print.id = 'stem-worksheet-print';
        }
        doc.body.prepend(bar);
        // Browser print shortcuts in the teacher's combined window default to student copies.
        doc.body.dataset.print = versions ? 'student' : 'all';
        node('script', `
            document.querySelector('.worksheet-print-controls').addEventListener('click', event => {
                const target = event.target.dataset.print;
                if (!target) return;
                document.body.dataset.print = target;
                window.print();
            });
            window.addEventListener('afterprint', () => { document.body.dataset.print = 'student'; });
        `, doc.body);
    }

    async function exportSheet(output, printWindow) {
        try {
            const {worksheet} = await api('checkWorksheet', {worksheet: state.sheet, output});
            const name = worksheet.title.replace(/[^\p{L}\p{N} -]/gu, '').trim() || 'Worksheet';
            if (output === 'json') {
                const file = worksheetFile({format: 'myopenstem/worksheet', version: 1, worksheet});
                if (file.size > 2500000) throw new Error('This worksheet is too large to reopen. Download it in smaller sections.');
                download(file, name + '.worksheet.json');
                return 'Editable worksheet downloaded.';
            }
            if (output === 'vershion') {
                const {vershionPackage} = await import('./stemstudio-vershion.js?v=5');
                const {file, notes} = await vershionPackage(worksheet, root.dataset.worksheetPartLabel);
                const blob = worksheetFile(file);
                const media = file.questionBanks[0].record.media;
                if (blob.size > 2500000 || media.length > 150 || media.reduce((n, m) => n + m.data.length, 0) > 2000000) {
                    notes.unshift('To reopen this package in MyOpenSTEM, export it in smaller sections.');
                }
                download(blob, name + '.parrot.json');
                return ['verSHion package downloaded. Keep the key private. Grade interactive figures in MyOpenSTEM.', ...notes].join(' ');
            }
            const doc = worksheetDocument(worksheet, output === 'key', !!printWindow);
            if (printWindow) {
                printControls(doc);
                printWindow.document.open();
                printWindow.document.write('<!doctype html>' + doc.documentElement.outerHTML);
                printWindow.document.close();
                return 'Print preview opened.';
            }
            const media = {};
            let count = 0;
            for (const img of doc.images) {
                const url = new URL(img.src);
                const embedded = worksheet.figures?.[img.dataset.worksheetFigure];
                if (!embedded && url.origin !== location.origin) {
                    img.replaceWith(doc.createTextNode(img.alt || 'External figure'));
                    continue;
                }
                const response = await fetch(url);
                if (!response.ok) throw new Error('Unable to include the figure ' + (img.alt || url.pathname) + '.');
                const extension = embedded ? (embedded.mimeType === 'image/jpeg' ? 'jpg' : 'png') :
                    /\.(png|jpg|jpeg|gif|svg|webp)$/i.exec(url.pathname)?.[1] || 'png';
                const path = 'media/figure-' + (++count) + '.' + extension;
                const figure = await response.blob();
                media[path] = new Uint8Array(await figure.arrayBuffer());
                const figureUrl = URL.createObjectURL(figure);
                try {
                    const image = new Image();
                    image.src = figureUrl;
                    await image.decode();
                    // Limit the printed figure to 5.5 by 2.75 inches at 96 pixels per inch.
                    const scale = Math.min(1, 528 / image.naturalWidth, 264 / image.naturalHeight);
                    img.width = Math.max(1, Math.round(image.naturalWidth * scale));
                    img.height = Math.max(1, Math.round(image.naturalHeight * scale));
                } catch {
                    // Leave sizing to the DOCX converter for figures the browser cannot decode.
                } finally {
                    URL.revokeObjectURL(figureUrl);
                }
                img.setAttribute('src', path);
            }
            const base = root.dataset.root + '/javascript/weavon/';
            const {createWeavon} = await import(base + 'weavon.js');
            const weavon = await createWeavon(fetch(base + 'weavon_wasm.wasm'));
            doc.querySelector('title').remove();
            const ast = JSON.parse(weavon.convert({input: doc.documentElement.outerHTML, from: 'html+tex_math_single_backslash', to: 'json'}));
            const pageHeadings = Array.from(doc.body.querySelectorAll(':scope > .worksheet-page-break > h2'));
            ast.blocks = ast.blocks.flatMap(block => {
                if (block.t === 'Div' && block.c[0][1].includes('worksheet-page-break')) {
                    // A separate break paragraph can create a blank page when the previous question fills its page.
                    const title = pageHeadings.shift().textContent.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '')
                        .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
                    const heading = '<w:p><w:pPr><w:pStyle w:val="Heading2"/><w:pageBreakBefore/></w:pPr>' +
                        '<w:r><w:t xml:space="preserve">' + title + '</w:t></w:r></w:p>';
                    return [{t: 'RawBlock', c: ['openxml', heading]}, ...block.c[1].slice(1)];
                }
                return [block];
            });
            const result = weavon.convertBytesWithLog({input: JSON.stringify(ast), from: 'json', to: 'docx', media});
            download(new Blob([result.output], {type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'}), name + '.docx');
            return 'Student DOCX downloaded.';
        } catch (error) {
            if (printWindow) printWindow.close();
            throw error;
        }
    }

    function validGrade({points, maxPoints, feedback}) {
        return points !== '' && Number.isFinite(Number(points)) && Number(points) >= 0 && Number(points) <= maxPoints &&
            feedback.trim() !== '' && feedback.length <= 2000;
    }

    function updateGradeSelection() {
        const suggestions = state.grades.filter(item => item.suggestion);
        const selected = suggestions.filter(item => item.selected);
        byId('apply-grades').disabled = selected.length === 0 || selected.some(item => !validGrade(item.suggestion));
        byId('grade-select').hidden = suggestions.length === 0;
        byId('select-grades').checked = selected.length > 0 && selected.length === suggestions.length;
        byId('select-grades').indeterminate = selected.length > 0 && selected.length < suggestions.length;
    }

    function renderRubricQuestions(questions, overridesByQuestion = state.rubricOverrides) {
        const list = byId('rubric-questions');
        list.replaceChildren();
        if (!questions.length) node('p', 'Add a written question to set a question or part rubric.', list);
        state.rubricEditors = questions.map(({qid, questionSetId, label, parts}) => {
            const stored = overridesByQuestion[qid];
            const overrides = stored?.questionSetId === questionSetId ? stored : {};
            const row = node('details', null, list);
            row.className = 'studio-rubric-question';
            node('summary', label, row);
            const controls = node('div', null, row);
            const editor = (label, value) => {
                const input = field(row, label, value, null, {rows: 3});
                input.maxLength = 3000;
                return input;
            };
            const rubric = editor('Question rubric', overrides.rubric);
            const partEditors = parts.map(part => [part, editor(`Part ${part + 1} rubric`, overrides.parts?.[part])]);
            const targets = parts.length ? new Map(partEditors) : new Map([[0, rubric]]);
            addRubricDraftTools(controls, qid, questionSetId, targets, parts.length > 0);
            return {qid, questionSetId, rubric, partEditors};
        });
    }

    function addRubricDraftTools(controls, qid, questionSetId, targets, byPart) {
        const actions = node('div', null, controls);
        actions.className = 'studio-actions';
        const status = node('p', null, controls);
        status.className = 'studio-rubric-draft-status';
        status.id = `studio-rubric-draft-status-${qid}`;
        status.setAttribute('role', 'status');
        const suggestions = node('div', null, controls);
        const draftButton = button(root.dataset.rubricDraftLabel, actions, () => run('Drafting rubrics…', async () => {
            const {rubrics} = await api('draftRubrics', {qid, questionSetId});
            if (!Array.isArray(rubrics) || rubrics.length !== targets.size || rubrics.some(draft => !targets.has(draft.part))) {
                throw new Error('The written parts changed. Reload the assignment to draft rubrics for the current parts.');
            }
            suggestions.replaceChildren();
            for (const {part, text} of rubrics) {
                const label = byPart ? `Part ${part + 1}` : 'Question';
                const draft = node('div', null, suggestions);
                draft.className = 'studio-rubric-draft';
                node('strong', `${label} draft`, draft);
                node('pre', text, draft);
                button(`Use ${label.toLowerCase()} draft`, draft, () => {
                    targets.get(part).value = text;
                    draft.remove();
                    status.textContent = `${label} draft added to the editor. Save AI settings when you are ready.`;
                    targets.get(part).focus();
                });
            }
            return 'Review the drafts and choose which ones to use.';
        }, `rubric-draft-status-${qid}`));
        draftButton.disabled = root.dataset.draftReady !== '1';
    }

    function readRubricOverrides(base = {}) {
        const overrides = {...base};
        for (const {qid, questionSetId, rubric, partEditors} of state.rubricEditors) {
            const text = rubric.value.trim();
            const parts = Object.fromEntries(partEditors.map(([part, input]) => [part, input.value.trim()]).filter(([, value]) => value));
            if (text || Object.keys(parts).length) overrides[qid] = {questionSetId, rubric: text, parts};
            else delete overrides[qid];
        }
        return overrides;
    }

    async function loadGradeItems() {
        const {items, revision, queue} = await api('gradeList', {});
        const prior = new Map(state.grades.map(item => [gradeKey(item), item]));
        state.gradeRevision = revision;
        state.grades = items.map(item => {
            const old = prior.get(gradeKey(item));
            return old?.suggestion && old.responseHash === item.responseHash ?
                {...item, suggestion: old.suggestion, selected: old.selected} : item;
        });
        mergeGradeQueue(queue);
    }

    function gradeKey(item) {
        return `${item.uid}:${item.question}:${item.part}`;
    }

    function gradeInProgress(item) {
        return ['queued', 'running', 'stopping'].includes(item.queueState);
    }

    function mergeGradeQueue(queue) {
        gradeQueueSignature = JSON.stringify(queue);
        const jobs = new Map(queue.map(job => [gradeKey(job), job]));
        for (const item of state.grades) {
            const job = jobs.get(gradeKey(item));
            const current = job?.responseHash === item.responseHash ? job : undefined;
            item.queueState = current?.state;
            item.retryAt = current?.retryAt;
            item.error = current?.state === 'failed' ? current.error : '';
            if (item.suggestion?.token !== current?.suggestion?.token) {
                item.suggestion = current?.suggestion;
                item.selected = false;
            }
        }
        renderGrades();
    }

    function updateGradeProgress() {
        const counts = [
            [state.grades.filter(item => item.suggestion).length, 'ready to review'],
            [state.grades.filter(gradeInProgress).length, 'in progress'],
            [state.grades.filter(item => item.queueState === 'paused').length, 'paused'],
            [state.grades.filter(item => item.queueState === 'failed').length, 'need attention']
        ];
        const progress = counts.filter(([count]) => count > 0).map(([count, label]) => `${count} ${label}`);
        const retries = state.grades.map(item => item.retryAt).filter(Boolean);
        if (retries.length) {
            const next = new Date(Math.min(...retries) * 1000).toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'});
            progress.push(`Retry scheduled for ${next}`);
        }
        const progressText = progress.join(' · ');
        if (byId('grade-progress').textContent !== progressText) byId('grade-progress').textContent = progressText;
        byId('suggest-grades').disabled = !state.gradingEnabled || byId('settings').elements.grading.disabled || counts[1][0] > 0;
        byId('stop-grades').hidden = !state.grades.some(item => ['queued', 'running'].includes(item.queueState));
    }

    function scheduleGradePoll() {
        clearTimeout(gradePoll);
        if (byId('ai').hidden || !state.grades.some(gradeInProgress)) return;
        gradePoll = setTimeout(async () => {
            const active = document.activeElement;
            if (!state.busy && !(byId('grade-items').contains(active) && active.matches('input, textarea'))) {
                const request = gradeRequest;
                try {
                    const {queue, revision} = await api('gradeQueueStatus');
                    if (request === gradeRequest && !state.busy) {
                        if (revision !== state.gradeRevision) {
                            mergeGradeQueue([]);
                            message('The rubric changed. Load ungraded responses to continue.', true, 'grade-message');
                        } else if (gradeQueueSignature !== JSON.stringify(queue)) {
                            mergeGradeQueue(queue);
                        }
                    }
                } catch (error) {
                    message(error.message, true, 'grade-message');
                }
            }
            scheduleGradePoll();
        }, 3000);
    }

    function renderGrades() {
        const list = byId('grade-items');
        list.replaceChildren();
        if (!state.grades.length) node('p', 'No eligible ungraded text responses.', list);
        for (const item of state.grades) {
            const card = node('article', null, list);
            node('h3', item.name + ' · Question ' + (item.question + 1) + ', part ' + (item.part + 1), card);
            node('blockquote', item.response, card);
            const label = gradeInProgress(item) ? (item.queueState === 'queued' ? 'Queued' : 'Generating…') :
                (item.suggestion ? 'Refresh suggestion' : 'Suggest grade');
            button(label, card, () => run('Queueing a suggestion…', async () => {
                const {uid, question, part, responseHash} = item;
                const {queue} = await api('startGradeQueue', {revision: state.gradeRevision, target: {uid, question, part, responseHash}});
                mergeGradeQueue(queue);
            }, 'grade-message')).disabled = byId('settings').elements.grading.disabled || gradeInProgress(item);
            if (item.error) node('p', item.error, card).className = 'studio-error';
            if (!item.suggestion) continue;
            const proposed = item.suggestion;
            if (proposed.rubricSource) node('p', proposed.rubricSource, card);
            const criteria = node('ul', null, card);
            for (const criterion of proposed.criteria) {
                node('li', criterion.criterion + ' (' + criterion.score + '/' + criterion.max + ') · ' + criterion.evidence, criteria);
            }
            field(card, 'Awarded points (maximum ' + item.points + ')', proposed.points,
                value => { proposed.points = value; updateGradeSelection(); }, {type: 'number', max: item.points});
            const feedback = field(card, 'Feedback for student', proposed.feedback,
                value => { proposed.feedback = value; updateGradeSelection(); }, {rows: 3});
            feedback.maxLength = 2000;
            const checkbox = field(card, 'Select this score to apply', item.selected, value => {
                item.selected = value;
                updateGradeSelection();
            }, {type: 'checkbox'});
            checkbox.dataset.gradeSelection = '';
        }
        updateGradeSelection();
        updateGradeProgress();
    }

    function showTab(tab) {
        root.querySelectorAll('[data-tab]').forEach(other => other.setAttribute('aria-current', other === tab ? 'page' : 'false'));
        root.querySelectorAll('.studio-panel').forEach(panel => { panel.hidden = panel !== byId(tab.dataset.tab); });
    }
    root.querySelectorAll('[data-tab]').forEach(tab => tab.addEventListener('click', () => {
        showTab(tab);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab.dataset.tab);
        url.hash = '';
        history.replaceState(null, '', url);
        if (tab.dataset.tab === 'ai' && state.gradingEnabled) {
            run('Loading grade review…', loadGradeItems, 'grade-message');
        } else {
            scheduleGradePoll();
        }
    }));
    const requestedTab = new URLSearchParams(window.location.search).get('tab');
    const initialTab = [...root.querySelectorAll('[data-tab]')].find(tab => tab.dataset.tab === requestedTab);
    const openGradeReview = requestedTab === 'ai';
    showTab(initialTab || root.querySelector('[data-tab="draft"]'));
    if (window.matchMedia('(max-width: 700px)').matches) byId('compose-options').open = false;
    byId('find-sources').onclick = () => {
        byId('source-materials').open = true;
        byId('source-heading').focus();
    };
    byId('draft-title').oninput = event => {
        if (state.draft.published) return;
        state.draft.title = event.target.value;
        invalidateDraft();
    };
    if (byId('reuse')) byId('reuse').onclick=()=>publishedPicker({root,state,node,field,button,api,
        check:checkImportDestination,append:question=>{
            resetImportApproval(question);
            editor.append(question);
            message('Question copied. Check the answers and grading before assigning. The original is unchanged.');
        }});
    byId('copy-all').onclick=()=>{
        if (!state.draft.published) return;
        const {published,sourceLinks,questions,...kept}=state.draft;
        state.draft={...kept,questions:questions.map(copyAdded)};
        invalidateDraft();
        renderDraft();
        byId('draft-title').focus();
        message((questions.length===1 ? '1 question' : questions.length+' questions') +
            ' copied to a new draft. The assessment is unchanged.');
    };
    byId('add-draft').onclick = () => {
        editor.append(blankQuestion());
        byId('draft-questions').lastElementChild.querySelector('textarea')?.focus();
    };
    function showGeneratedDraft({draft, checks}) {
        state.draft = draft;
        session.change();
        renderDraft();
        showChecks(checks, true);
        return 'Draft ready to review.';
    }
    byId('compose').elements.target.onchange = renderComposer;
    byId('compose').elements.referenceBook.onchange = () => {
        showCourseBookLocations();
        detectSavedPdfChapters();
    };
    byId('compose').elements.pdfChapter.onchange = () => showPdfLocation(selectedCourseReference());
    byId('compose-reset').onclick = () => {
        composer = {turns: [], targets: [], originals: [], proposal: null};
        byId('compose').reset();
        showCourseBookLocations();
        renderComposer();
        message('', false, 'compose-message');
        byId('compose').elements.brief.focus();
    };
    byId('compose').onsubmit = async event => {
        event.preventDefault();
        if (!draftReady || state.busy) return;
        const {brief, count, target, type, difficulty, figure, reference, pdfChapter, firstPage, lastPage} = event.target.elements;
        const request = brief.value.trim();
        if (!request) return;
        if (!composer.turns.length && target.value !== '') {
            const item = state.draft.questions[Number(target.value)];
            if (isActivity(item) || item.diagram || item.worksheetImport || Object.hasOwn(item,'figureAnswerReview') || item.variants || item.type==='plot') {
                message('Edit this question directly to preserve its figure, review state and versions.',true,'compose-message');
                return;
            }
            composer.targets = [item];
            composer.originals = [JSON.stringify(item)];
        } else if (!composer.turns.length) {
            composer.targets = [];
            composer.originals = [];
        }
        if (!composerTargetsCurrent()) {
            message('The draft question changed. Start a new conversation to revise its current version.', true, 'compose-message');
            return;
        }
        const context = composer.proposal?.draft || (composer.targets.length ?
            {title: state.draft.title, questions: composer.targets} : null);
        let bookReference = composer.bookReference;
        const book = selectedCourseReference();
        if (!composer.turns.length && book) {
            if (book.url) {
                const [chapter, section] = reference.value.split('/');
                bookReference = {url: book.url, chapter, section};
            } else if (pdfChapter.value && pdfChapter.value !== 'pages') {
                bookReference = {pdfId: Number(book.id), pdfChapter: Number(pdfChapter.value)};
            } else {
                const first = Number(firstPage.value);
                const last = lastPage.value === '' ? first : Number(lastPage.value);
                if (last < first || last - first >= maxPdfRange) {
                    message('Choose up to ' + maxPdfRange + ' pages, with the last page on or after the first.', true, 'compose-message');
                    lastPage.focus();
                    return;
                }
                bookReference = {pdfId: Number(book.id), firstPage: first, lastPage: last};
            }
        }
        await run('Waiting for an AI reply…', async () => {
            const result = await api('compose', {brief: request, count: Number(count.value), draft: context,
                setup: context ? undefined : {type: type.value, difficulty: difficulty.value, figure: figure.value},
                history: composer.turns.slice(-4), bookReference});
            composer.bookReference = bookReference;
            composer.turns.push({request, reply: result.reply});
            if (composer.turns.length > 12) composer.turns.shift();
            if (result.draft) composer.proposal = result;
            brief.value = '';
            renderComposer();
            return result.draft ? 'Review the proposal, or ask for a change.' : 'AI replied.';
        }, 'compose-message');
        brief.focus();
    };
    byId('course-book').onsubmit = async event => {
        event.preventDefault();
        const field = event.target.elements.bookUrl;
        await run('Reading the book contents…', async () => {
            state.courseBooks = (await api('saveCourseBook', {bookUrl: field.value.trim()})).courseBooks;
            showCourseBooks();
            field.value = '';
            return 'Course book saved. Choose a reference book in the AI composer.';
        }, 'course-book-message');
        field.focus();
    };
    const coursePdfForm = byId('course-pdf');
    coursePdfForm.elements.bookPdf.onchange = () => {
        const file = coursePdfForm.elements.bookPdf.files[0];
        const title = coursePdfForm.elements.pdfTitle;
        if (file && !title.value.trim()) title.value = file.name.replace(/\.pdf$/i, '').slice(0, title.maxLength);
    };
    coursePdfForm.onsubmit = async event => {
        event.preventDefault();
        const file = coursePdfForm.elements.bookPdf.files[0];
        if (!file?.size || file.size > maxPdfBytes) {
            message('Choose a PDF of up to 20 MB.', true, 'course-book-message');
            return;
        }
        await run('Uploading course PDF…', async () => {
            state.coursePdfs = (await api('uploadCoursePdf', new FormData(coursePdfForm))).coursePdfs;
            showCourseBooks();
            coursePdfForm.reset();
            return 'Course PDF saved. Choose it as a reference in the AI composer.';
        }, 'course-book-message');
        coursePdfForm.elements.pdfTitle.focus();
    };
    byId('chapter-source').onsubmit = event => {
        event.preventDefault();
        const form = new FormData(event.target);
        run('Reading the book chapter and drafting questions…', async () => showGeneratedDraft(await api('generateFromChapter', {
            url: form.get('url').trim(), chapter: form.get('chapter'), count: Number(form.get('count')),
        })));
    };
    const bookBankForm = byId('book-bank-form');
    bookBankForm.elements.book.onchange = loadBookBank;
    bookBankForm.onsubmit = async event => {
        event.preventDefault();
        if (bookBank.running || bookBank.loading || !draftReady) return;
        const book = bookBankForm.elements.book.value;
        const count = Number(bookBankForm.elements.count.value);
        if (!book) return;
        bookBank.running = true;
        bookBank.paused = false;
        renderBookBank();
        try {
            if (!bookBank.data) bookBank.data = (await api('startCourseBookDrafts', {book, count})).bank;
            const hasPending = chapter => !chapter.questionCount && !chapter.error;
            const retries = bookBank.data.chapters.some(hasPending) ? [] : bookBank.data.chapters.filter(chapter => chapter.error);
            const isActive = () => !bookBank.paused && bookBankForm.elements.book.value === book;
            const draftChapter = async (chapter, retry) => {
                message('Drafting ' + chapter.title + '…', false, 'book-bank-message');
                bookBank.data = (await api('draftNextBookChapter', {book, retry})).bank;
                renderBookBank();
            };
            let next = bookBank.data.chapters.find(hasPending);
            while (isActive() && next) {
                await draftChapter(next);
                next = bookBank.data.chapters.find(hasPending);
            }
            for (const chapter of retries) {
                if (!isActive()) break;
                await draftChapter(chapter, chapter.key);
            }
            if (bookBankForm.elements.book.value !== book) {
                bookBank.data = null;
                return;
            }
            const complete = bookBank.data.chapters.filter(chapter => chapter.questionCount).length;
            const prefix = bookBank.paused ? 'Paused. ' : '';
            message(prefix + complete + ' of ' + bookBank.data.chapters.length + ' chapters drafted.', false, 'book-bank-message');
        } catch (error) {
            message(error.message, true, 'book-bank-message');
        } finally {
            bookBank.running = false;
            renderBookBank();
        }
    };
    byId('pause-book-bank').onclick = () => {
        bookBank.paused = true;
        byId('pause-book-bank').disabled = true;
        message('Finishing this chapter before pausing…', false, 'book-bank-message');
    };
    byId('save-book-bank').onclick = () => run('Saving checked questions to My Book Libraries…', async () => {
        const book = bookBankForm.elements.book.value;
        const {added, existing} = await api('saveCourseBookDraftsToLibrary', {book});
        return added + ' questions added to My Book Libraries.' + (existing ? ' ' + existing + ' already saved.' : '');
    }, 'book-bank-message');
    function resetImportApproval(item) {
        resetTableApproval(item);
        resetPointApproval(item);
    }
    function checkImportDestination(count=1) {
        if (state.draftRev===blockedDraftRevision) throw new Error('Your draft changed in another tab. Keep any unsaved edits and use the tab with the current draft.');
        const current=state.draft.published?0:state.draft.questions.length;
        if (current>=100) throw new Error('This draft already has 100 questions. Make room before importing a worksheet.');
        if (current+count>100) throw new Error('These questions exceed the 100-question draft limit. Your draft is unchanged.');
    }
    async function confirmImportDestination(importRevision,count) {
        checkImportDestination(count);
        // A previous server may not have sent a revision. For versioned
        // imports, recheck both slots after the response reaches this tab.
        if (importRevision===undefined) return;
        if (Number.isInteger(importRevision) && importRevision>0) {
            try {
                const result=await api('confirmImportAppend',{revision:importRevision,draftRevision:state.draftRev});
                if (result.confirmed===true) return;
            } catch (error) {
                if (error.status===409) throw error;
            }
        }
        throw new Error('Could not confirm the saved worksheet. Use Check latest import before trying again.');
    }
    function mergeImport(draft,recovery) {
        checkImportDestination(draft.questions.length);
        if (state.draft.published) state.draft={title:'',questions:[]};
        // Match draft reload before the editor records its baseline. A hold
        // invalidates stale approval without discarding the source evidence.
        draft.questions.forEach(resetImportApproval);
        // Recorded before the first edit check, so a new import keeps its holds.
        draft.questions.forEach(rememberHold);
        // Nobody has approved a question that has only just been imported.
        for (const item of draft.questions) if (item.worksheetImport && item.approved) item.approved=false;
        state.draft.title ||= draft.title;
        state.draft.reviewNotes=mergeImportNotes(state.draft,draft,recovery);
        state.draft.sourceLabel=draft.sourceLabel || draft.title || state.draft.sourceLabel || 'Worksheet';
        state.draft.questions.push(...draft.questions);
        appendSourceLinks(state.draft,draft.sourceLinks);
        invalidateDraft();
        renderDraft();
    }
    const counter = importCounter(() => api('importCost'), (usage, reused, progress, unavailable=false) => {
        byId('progress').hidden=!progress && !unavailable;
        const bar=byId('progress').querySelector('progress');
        bar.hidden=unavailable;
        if (unavailable) {
            byId('progress-label').textContent='Progress updates are unavailable. Use Check latest import before trying again.';
            return;
        }
        const pages=progress?.stage==='inventory' && pageRecovery(progress.partialPages);
        if (pages) {
            bar.setAttribute('aria-label','Selected pages read');
            bar.max=pages.total;
            bar.value=pages.read;
        } else {
            bar.setAttribute('aria-label','Worksheet import');
            bar.removeAttribute('value');
        }
        byId('progress-label').textContent=progressText(progress);
        byId('import-cost').hidden = byId('cost-inline').hidden = !usage;
        if (!usage) return;
        const {total, detail} = costLabels(usage, reused);
        byId('cost-total').textContent = total;
        byId('cost-latest').textContent = detail;
        byId('cost-inline').textContent = ['Your tracked imports for this assignment · ' + total + ' USD', detail,
            'Based on reported API usage at standard rates.'].filter(Boolean).join(' — ');
    });
    byId('last-import').onclick=()=>run('Looking up the latest import…',async()=>{
        const {conversion,usage,progress,summary,tableModes,importRevision,sourceGroups}=await api('lastImport');
        counter.update(usage,false,progress);
        const status=byId('import-status');
        status.replaceChildren();
        if (!conversion) return 'No worksheets have been imported for this assessment.';
        if (conversion.state==='running') return 'Conversion is still running. Check again shortly.';
        const partial=conversion.state!=='ready';
        if (!conversion.draft?.questions?.length) return 'No questions were saved. Try a smaller document.';
        const pages=partial && pageRecovery(conversion.partialPages);
        const interrupted=conversion.interruptedUpload;
        const uploadName=(title,selection)=>{
            if (!selection) return title;
            const {first,last}=selection;
            return title+(first===last?' (page '+first+')':' (pages '+first+'–'+last+')');
        };
        if (Number.isInteger(interrupted?.through)) node('p','The latest attempt at '+uploadName(interrupted.title,interrupted.selection)+
            ' stopped after page '+interrupted.through+'. Your earlier copy covers more pages, so it is available below.',status);
        else if (interrupted) node('p','No questions were saved from '+uploadName(interrupted.title,interrupted.selection)+
            '. The '+(partial?'unfinished':'completed')+' copy below is from your previous upload.',status);
        if (partial) node('p',pages?.saved
            ? 'Import interrupted. This copy covers only '+pages.saved+'. Still needed · '+pages.remaining+'. Review all recovered questions.'
            : 'Import interrupted. Check the recovered questions against the original before assigning.',status);
        const draft=conversion.draft;
        const source=interrupted?uploadName(conversion.title||draft.title,conversion.selection||conversion.partialPages):draft.title;
        node('p',source+' · '+importSummary(draft.questions.length,summary),status);
        const action=interrupted?(partial?'Recover previous unfinished questions':'Append previous upload to this draft'):
            (partial?'Recover unfinished questions':'Append a copy to this draft');
        button(action,status,()=>run('Checking the saved import…',async()=>{
            await confirmImportDestination(importRevision,draft.questions.length);
            const restored=copy(draft);
            recordTableModes(restored,tableModes);
            if (!partial) reconnect.remember(restored.questions,sourceGroups);
            mergeImport(restored,{partial,pages});
            status.replaceChildren();
            if (pages?.saved) {
                node('p','Recovered '+pages.saved+'. Use '+(interrupted?draft.title:'the same document')+' to finish the selection.',status);
                button('Select remaining '+pages.remaining,status,()=>{
                    const form=byId('worksheet-source');
                    const first=form.elements.namedItem('firstPage');
                    first.closest('details').open=true;
                    first.value=pages.next;
                    form.elements.namedItem('lastPage').value=pages.last;
                    first.focus();
                    message('Selected '+pages.remaining+'. Check the file before starting the next import.');
                });
            }
            focusedQuestion=restored.questions[0];
            if (pages?.saved) refreshSource();
            else compare(true);
            return (interrupted?'Restored questions from '+source+'.':'Imported questions restored.')+' Compare them with your original file.';
        }));
        if (interrupted) return 'The latest upload was interrupted. A previous copy is available.';
        return partial?'An unfinished import is available.':'Latest import found.';
    });
    let originalUrl,displayUrl,displaySource,focusedQuestion,focusedIndex;
    const originals=new WeakMap();
    const canCompare=q=>q?.worksheetImport || cropSources.has(q);
    const sourceStatus=node('p');
    sourceStatus.id='studio-source-attachment';
    sourceStatus.setAttribute('role','status');
    byId('original').before(sourceStatus);
    byId('compare-file').setAttribute('aria-describedby',sourceStatus.id);
    const reconnect=sourceReconnect({node,button,state,status:sourceStatus,sources:cropSources,
        selected:()=>focusedQuestion,attach(file,questions) {
            linkUpload(file,questions);
            refreshSource();
        }});
    function linkUpload(file,questions) {
        for (const question of questions) cropSources.set(question,file);
        // Each verified selection gets its own identity, even for uploads
        // that share a filename. A single-question comparison never does.
        directions.register(editor.registerCropUpload(questions),questions);
        editor.summary();
    }
    function attachUpload(file,pdf,questions) {
        let source=file;
        if (pdf) {
            const bytes=Uint8Array.from(atob(pdf),c=>c.charCodeAt(0));
            source=new File([bytes],file.name.replace(/\.docx$/i,'.pdf'),{type:'application/pdf'});
        }
        linkUpload(source,questions);
        focusedQuestion=questions[0];
        if (pdf) originals.set(cropSources.get(focusedQuestion),file);
        compare(true);
    }
    function showSource(source) {
        if (originalUrl) URL.revokeObjectURL(originalUrl);
        if (displayUrl && displayUrl!==originalUrl) URL.revokeObjectURL(displayUrl);
        const original=byId('original');
        original.replaceChildren();
        originalUrl=displayUrl=null;
        displaySource=source;
        if (!source) return;
        const file=originals.get(source) || source;
        originalUrl=URL.createObjectURL(file);
        displayUrl=file===source ? originalUrl : URL.createObjectURL(source);
        const mime=source.type;
        if (['application/pdf','image/png','image/jpeg','image/webp'].includes(mime)) {
            const view=node(mime==='application/pdf'?'iframe':'img',null,original);
            view.title=view.alt='Original worksheet';
            view.src=displayUrl;
        }
        const link=node('a','Download original worksheet',original);
        link.download=file.name;
        link.href=originalUrl;
        link.target='_blank';
        link.rel='noopener';
    }
    function refreshSource() {
        const questions=state.draft.questions;
        if (!questions.includes(focusedQuestion)) {
            // Save and Undo rebuild the cards. Retain the selected slot only
            // when the draft session kept its actual File association.
            const prior=cropSources.get(focusedQuestion);
            const saved=questions[focusedIndex];
            focusedQuestion=prior && cropSources.get(saved)===prior ? saved : questions.find(canCompare);
        }
        focusedIndex=questions.indexOf(focusedQuestion);
        const current=canCompare(focusedQuestion) && focusedQuestion;
        const source=current ? cropSources.get(current) : undefined;
        const canReconnect=reconnect.refresh(!byId('source-panel').hidden && !!current);
        if (byId('source-panel').hidden) {
            if (displaySource && source!==displaySource) showSource();
            return;
        }
        if (source!==displaySource) showSource(source);
        const page=current?.sourcePage;
        const hasPage=Number.isInteger(page) && page>0 && page<=9999;
        byId('compare-file').disabled=!current;
        sourceStatus.textContent=current
            ? 'Question '+(focusedIndex+1)+(hasPage?' · Page '+page:'')+' · '+
                (source?source.name+'. Replacing this file affects only this question.':
                    canReconnect?'Reconnect the worksheet or compare this question only.':'Choose a file for this question only.')
            : 'Select an imported question to compare its worksheet.';
        const pdf=byId('original').querySelector('iframe');
        const targetPage=hasPage ? page : 1;
        if (pdf && pdf.dataset.page!==String(targetPage)) {
            pdf.dataset.page=targetPage;
            pdf.src=displayUrl+'#page='+targetPage;
        }
    }
    // Reconnect a worksheet, or choose a file for this one question.
    function openSource(item) {
        focusedQuestion=item;
        compare(true);
        byId('compare-file').focus();
        byId('source-panel').scrollIntoView({block:'nearest'});
    }
    function compare(open) {
        byId('source-panel').hidden=!open;
        byId('outline').hidden=open;
        root.querySelector('.studio-compose-column').hidden=true;
        if (open) refreshSource();
        else reconnect.refresh(false);
    }
    byId('compare').onclick=()=>compare(true);
    byId('close-compare').onclick=()=>compare(false);
    byId('compare-file').onchange=event=>{
        const file=event.target.files[0];
        if (!file) return;
        event.target.value='';
        // A saved title cannot prove common ownership. Keep even two files
        // with identical names independent, including on an explicit relink.
        if (!canCompare(focusedQuestion) || !state.draft.questions.includes(focusedQuestion)) return;
        cropSources.set(focusedQuestion,file);
        root.dispatchEvent(new Event('studio-upload-linked'));
        editor.summary();
        compare(true);
    };
    function selectSource(event) {
        const index=[...byId('draft-questions').children].findIndex(card=>card.contains(event.target));
        const current=state.draft.questions[index];
        if (!current || current===focusedQuestion) return;
        focusedQuestion=current;
        refreshSource();
    }
    byId('draft-questions').addEventListener('focusin',selectSource);
    // Some browsers do not focus a button when it is tapped.
    byId('draft-questions').addEventListener('click',selectSource,true);

    byId('worksheet-source').onsubmit = event => {
        event.preventDefault();
        const form = new FormData(event.target);
        run('Reading the document and rebuilding figures…', async () => {
            checkImportDestination();
            form.set('draftRevision',String(state.draftRev));
            const file = form.get('file');
            if (!(file instanceof File) || !file.size || file.size > 20971520) throw new Error('Choose a file up to 20 MB.');
            byId('import-status').replaceChildren();
            let draft,previewPdf,usage,reused,summary,importRevision;
            byId('progress').hidden=false;
            byId('progress').querySelector('progress').hidden=false;
            byId('progress-label').textContent='Preparing worksheet…';
            counter.begin();
            try { ({draft,previewPdf,usage,reused,summary,importRevision}=await api('convertWorksheet',form)); }
            catch (error) {
                const latest = await api('importCost').catch(() => ({}));
                counter.update(latest.usage,false,latest.progress);
                if (error.status===409) throw error;
                throw new Error(error.message+' Use Check latest import before retrying a timed-out request.');
            }
            counter.update(usage, reused);
            await confirmImportDestination(importRevision,draft.questions.length);
            mergeImport(draft);
            attachUpload(file,previewPdf,draft.questions);
            byId('your-draft').scrollIntoView({block:'start'});
            return (reused ? 'Reused the latest import at no additional cost. ' : '')+
                importSummary(draft.questions.length,summary,true)+'. Compare the source and review flagged answers.';
        });
    };
    byId('versions').onclick=()=>{
        const count=Number(byId('version-count').value);
        if (!Number.isInteger(count)||count<2||count>8) return message('Choose 2 to 8 versions.',true);
        const tab=window.open('','_blank');
        if (!tab) return message('Allow print previews in your browser.',true);
        run('Preparing student copies and matching keys…',async()=>{
            try {
                const sheets=[];
                for (let i=0;i<count;i++) {
                    const {worksheet}=await api('worksheetSource',{version:i});
                    worksheet.title+=' · Version '+String.fromCharCode(65+i);
                    sheets.push(worksheet);
                }
                const doc=worksheetDocument(sheets[0],false,true);
                const first = node('section',null);
                first.className='worksheet-version worksheet-student';
                first.append(...doc.body.children);
                doc.body.append(first);
                for (const key of [false,true]) for (const sheet of sheets) {
                    if (!key && sheet===sheets[0]) continue;
                    const page=worksheetDocument(sheet,key,false);
                    const edition=node('section',null,doc.body);
                    edition.className='worksheet-version '+(key?'worksheet-key':'worksheet-student');
                    edition.append(...page.body.children);
                }
                printControls(doc,true);
                tab.document.open();
                tab.document.write('<!doctype html>'+doc.documentElement.outerHTML);
                tab.document.close();
                return 'Student copies first, then answer keys. Fixed questions stay the same. Check versions before printing.';
            } catch(error) { tab.close(); throw error; }
        });
    };
    byId('check').onclick = () => run('Checking the draft…', async () => {
        showChecks((await api('check', {draft: state.draft})).checks);
        return 'Review the engine checks below.';
    });
    byId('library-form').oninput = event => {
        // A library destination can be chosen after publication, but saving
        // that edit as a draft would remove the publication record on reload.
        if (state.draft.published) return;
        state.draft.library ??= {};
        state.draft.library[event.target.name] = event.target.value;
        session.change();
    };
    for (const id of ['check','publish','save-draft','undo-draft','redo-draft','repair'])
        byId(id).addEventListener('click',guardPendingFigure,true);
    for (const id of ['library-form','chapter-source']) byId(id).addEventListener('submit',guardPendingFigure,true);
    byId('library-form').onsubmit = event => {
        event.preventDefault();
        const draft = state.draft.published ?
            {...state.draft, library:Object.fromEntries(new FormData(event.currentTarget))} : state.draft;
        run('Saving to your book library…', async () => {
            const {added, existing} = await api('saveLibrary', {draft});
            const saved = added === 1 ? '1 question saved.' : `${added} questions saved.`;
            const retained = existing === 1 ? '1 question was already in this library.' : `${existing} questions were already in this library.`;
            return [added ? saved : '', existing ? retained : ''].filter(Boolean).join(' ');
        }, 'library-message');
    };
    byId('repair').onclick = () => run('Repairing flagged questions…', async () => {
        const {draft, checks} = await api('repair', {draft: state.draft, requireWrittenRubrics: state.requireWrittenRubrics});
        session.adoptCheckedDraft(draft);
        session.change();
        renderDraft();
        showChecks(checks, state.requireWrittenRubrics);
        return 'Review the revised questions and engine checks.';
    });
    byId('save-draft').onclick = () => run('Saving and checking the draft…', async () => {
        const {saved, checks} = await api('saveDraft', {draft: state.draft, revision: state.draftRev});
        session.adoptCheckedDraft(saved.document);
        state.draftRev = saved.revision;
        if (state.draft.published) session.reset(); else session.acknowledge();
        renderDraft();
        showChecks(checks);
        byId('publish').textContent = 'Add checked draft to assessment';
        if (!byId('publish').disabled) return 'Checked draft saved.';
        return checks.some(check=>check.error) ? 'Draft saved. Correct the highlighted questions before adding them.' :
            'Draft saved. Approve every imported question, then check again before adding them.';
    });
    byId('publish').onclick = () => run('Adding questions to the assessment…', async () => {
        const files=state.draft.questions.map(item=>cropSources.get(item));
        const {saved, settings, questionsWithRubrics, corrections} = await api('publish', {revision: state.draftRev, draft: state.draft});
        sendCorrectionPages(api,corrections,files);
        session.adoptCheckedDraft(saved.document);
        state.draftRev = saved.revision;
        if (state.draft.published) session.reset(); else session.acknowledge();
        renderDraft();
        byId('finish').scrollIntoView({block:'center'});
        const total = saved.document.published.length;
        const summary = `${total} ${total === 1 ? 'question' : 'questions'} added to the assessment.` +
            (questionsWithRubrics ? ` Rubrics saved for ${questionsWithRubrics} ${questionsWithRubrics === 1 ? 'question' : 'questions'}.` : '');
        if (settings && settings.revision === state.settingsRev + 1) {
            if (state.rubricEditors !== null) {
                try {
                    const {questions} = await api('rubricQuestions');
                    renderRubricQuestions(questions, readRubricOverrides(settings.document.rubricOverrides));
                } catch (error) {
                    return `${summary} Reload AI settings to see the new rubrics.`;
                }
            }
            state.settingsRev = settings.revision;
            state.gradeRevision = settings.revision;
            state.rubricOverrides = settings.document.rubricOverrides;
        }
        return summary;
    });
    byId('load-sheet').onclick = () => run('Rendering the assignment questions…', async () => {
        const {worksheet} = await api('worksheetSource', {});
        const isNew = !state.sheet;
        state.shelf = worksheet.questions;
        state.shelfFigures = worksheet.figures ?? {};
        if (isNew) state.sheet = copy(worksheet);
        renderSheet();
        return isNew ? 'Worksheet started with the assessment questions.' : 'Question shelf refreshed. Your worksheet is ready to edit.';
    });
    byId('sheet-title').oninput = event => { state.sheet.title = event.target.value; };
    byId('sheet-directions').oninput = event => { state.sheet.directions = event.target.value; };
    byId('undo').onclick = () => {
        state.sheet = state.history.pop();
        renderSheet();
    };
    byId('save-sheet').onclick = () => run('Saving the editable worksheet…', async () => {
        const {saved} = await api('saveWorksheet', {worksheet: state.sheet, revision: state.sheetRev});
        state.sheet = saved.document;
        state.sheetRev = saved.revision;
        renderSheet();
        return 'Editable worksheet saved.';
    });
    byId('import').onchange = event => {
        const [file] = event.target.files;
        event.target.value = '';
        if (!file) return;
        run('Opening worksheet…', async () => {
            if (file.size > 2500000) throw new Error('The worksheet exceeds the file size limit.');
            const data = JSON.parse(await file.text());
            const {worksheet} = await api('openWorksheet', data);
            layoutChange(() => { state.sheet = worksheet; });
            return 'Worksheet opened. Save it to keep your edits here.';
        });
    };
    for (const [id, output] of [['download', 'json'], ['docx', 'docx'], ['vershion', 'vershion']]) {
        byId(id).onclick = () => run('Preparing worksheet download…', () => exportSheet(output));
    }
    for (const output of ['print', 'key']) {
        byId(output).onclick = () => {
            if (state.busy) return;
            const popup = window.open('', '_blank');
            if (!popup) {
                message('Allow popups for this site to open the print view.', true);
                return;
            }
            popup.opener = null;
            run('Preparing the print view…', () => exportSheet(output, popup));
        };
    }
    byId('rubric-overrides').ontoggle = event => {
        if (event.target.open && state.rubricEditors === null) {
            run('Loading written questions…', async () => {
                const {questions} = await api('rubricQuestions');
                renderRubricQuestions(questions);
            });
        }
    };
    byId('settings').onsubmit = event => {
        event.preventDefault();
        const form = new FormData(event.target);
        run('Saving AI settings…', async () => {
            const request = {revision: state.settingsRev, hints: form.get('hints'), grading: form.has('grading'),
                rubric: form.get('rubric'), hintNotes: form.get('hintNotes')};
            if (state.rubricEditors !== null) request.rubricOverrides = readRubricOverrides();
            const {saved} = await api('settings', request);
            state.settingsRev = saved.revision;
            state.gradeRevision = saved.revision;
            state.gradingEnabled = saved.document.grading;
            state.rubricOverrides = saved.document.rubricOverrides;
            event.target.elements.rubric.value = saved.document.rubric;
            for (const {qid, rubric, partEditors} of state.rubricEditors ?? []) {
                const stored = state.rubricOverrides[qid];
                rubric.value = stored?.rubric ?? '';
                for (const [part, input] of partEditors) input.value = stored?.parts?.[part] ?? '';
            }
            state.grades = [];
            byId('grade-items').replaceChildren();
            updateGradeSelection();
            updateGradeProgress();
            return 'AI settings saved.';
        });
    };
    byId('load-grades').onclick = () => run('Loading ungraded responses…', loadGradeItems, 'grade-message');
    byId('stop-grades').onclick = () => run('Pausing generation…', async () => {
        const {queue} = await api('pauseGradeQueue', {});
        mergeGradeQueue(queue);
    }, 'grade-message');
    byId('suggest-grades').onclick = () => run('Queueing suggestions…', async () => {
        await api('startGradeQueue', {revision: state.gradeRevision});
        await loadGradeItems();
    }, 'grade-message');
    byId('select-grades').onchange = event => {
        const checked = event.target.checked;
        for (const item of state.grades) {
            if (item.suggestion) item.selected = checked;
        }
        byId('grade-items').querySelectorAll('[data-grade-selection]').forEach(input => { input.checked = checked; });
        updateGradeSelection();
    };
    byId('apply-grades').onclick = () => run('Applying selected scores to the gradebook…', async () => {
        let applied = 0;
        const skipped = [];
        for (const item of state.grades.filter(item => item.selected && item.suggestion)) {
            const {token, points, feedback} = item.suggestion;
            try {
                if (!validGrade(item.suggestion)) throw new Error('Enter valid points and feedback.');
                await api('applyQueuedGrade', {token, points: Number(points), feedback});
                state.grades.splice(state.grades.indexOf(item), 1);
                applied++;
            } catch (error) {
                item.error = error.message;
                skipped.push(item.name + ', question ' + (item.question + 1) + ': ' + error.message);
            }
        }
        renderGrades();
        return applied + ' scores applied.' + (skipped.length ? ' ' + skipped.join(' ') : '');
    }, 'grade-message');
    run('Loading assessment studio…', async () => {
        const {draft, worksheet, settings, courseBooks, coursePdfs, usage, progress, sourceGroups, reviewedLabelGroups} = await api('load');
        counter.update(usage, false, progress);
        state.courseBooks = courseBooks;
        state.coursePdfs = coursePdfs;
        showCourseBooks();
        if (draft.document) state.draft = draft.document;
        if (!state.draft.published) state.draft.questions.forEach(resetImportApproval);
        reconnect.remember(state.draft.questions,sourceGroups);
        reviewedLabels.remember(state.draft.questions,reviewedLabelGroups);
        state.draftRev = draft.revision;
        session.reset();
        state.sheet = worksheet.document;
        state.sheetRev = worksheet.revision;
        state.settingsRev = settings.revision;
        state.gradeRevision = settings.revision;
        state.gradingEnabled = settings.document.grading;
        state.rubricOverrides = settings.document.rubricOverrides;
        const form = byId('settings').elements;
        form.hints.value = settings.document.hints;
        form.grading.checked = settings.document.grading;
        form.rubric.value = settings.document.rubric;
        form.hintNotes.value = settings.document.hintNotes;
        renderDraft();
        renderSheet();
        updateGradeProgress();
        if (!byId('ai').hidden && state.gradingEnabled) await loadGradeItems();
        if (openGradeReview && window.location.hash === '#studio-grade-review') byId('grade-review').scrollIntoView();
    });
})();
