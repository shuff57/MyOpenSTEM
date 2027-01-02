'use strict';

import {worksheetStudio} from './stemworksheet.js?v=33';
import {optionalScoring} from './stemstudio-optional.js?v=1';
import {activityTools,isActivity,reviewActivityPictures,startActivityPreview} from './stemstudio-activities.js?v=10';
import {awaitsApproval,choiceFields,clearWorksheetCheck,partLimit,progressText,reviewMessage,reviewSummary} from './stemstudio-review.js?v=3';
import {costLabels, importCounter} from './stemstudio-cost.js?v=4';
import {draftSession} from './stemstudio-session.js?v=16';
import {draftRecovery} from './stemstudio-recovery.js?v=5';
import {builder} from './stemstudio-builder.js?v=50';
import {draftChecks} from './stemstudio-checks.js?v=4';
import {draftNavigation} from './stemstudio-navigation.js?v=6';

(() => {
    const root = document.getElementById('stem-studio');
    const byId = id => document.getElementById('studio-' + id);
    const renderWorksheetTex = window.setupKatexTexRenderer?.();
    const blankQuestion = () => ({type: 'number', title: '', prompt: '', points: 1, number: ''});
    const draftReady = root.dataset.draftReady === '1';
    const maxPdfRange = Number(root.dataset.pdfMaxRange);
    const maxPdfBytes = Number(root.dataset.pdfMaxBytes);
    const state = {
        draft: {title: '', questions: []}, draftRev: 0, settingsRev: 0,
        grades: [], gradeRevision: 0, gradingEnabled: false, busy: false,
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
    const navigation = draftNavigation({root, byId, state, preview:()=>session.preview(), reorder:(from,to)=>{
        const items = state.draft.questions;
        items.splice(to,0,items.splice(from,1)[0]);
        invalidateDraft();
        editAt({index:to});
    }});
    const editor = builder({root, byId, navigation, node, field, button, state, run, api, message, invalidateDraft, renderDraft:editAt, cropSources, importMeter:()=>counter});
    const editActivity = activityTools({byId,node,button,field,api,run,editor,state,invalidateDraft,refreshPreview:()=>session.preview()});
    const session=draftSession({state,navigation,cropSources,byId,node,button,api,renderDraft:editAt,invalidateDraft,renderEngineCheck,triangleSettingsValid,
        onApprovalIssues:showApprovalIssues,
        onSaveIssue:error=>{
            reportSaveIssue(error);
            if (error) checked.clear();
        }});
    const checked = draftChecks({byId, state, navigation, node, renderEngineCheck});
    const reportSaveIssue=draftRecovery({byId,api,state,session,navigation,renderDraft,invalidateDraft});
    const fields = {
        number: {number: 'Correct number'},
        numfunc: {expression: 'Correct expression', variables: 'Variables', domainmin: 'Domain minimum', domainmax: 'Domain maximum'},
        chemeqn: {equation: 'Balanced equation'},
        string: {blankanswer: 'Correct text', blankalt1: 'Alternate answer', blankalt2: 'Alternate answer', casesensitive: 'Case sensitive'},
        choices: {correct: 'Correct option', correctAlt: 'Also accepted', wrong1: 'Distractor 1', wrong2: 'Distractor 2', wrong3: 'Distractor 3'},
        multans: {correct: 'Correct option', correct2: 'Correct option 2', correct3: 'Correct option 3', correct4: 'Correct option 4',
            correct5: 'Correct option 5', correct6: 'Correct option 6', wrong1: 'Distractor 1', wrong2: 'Distractor 2', wrong3: 'Distractor 3',
            wrong4: 'Distractor 4', wrong5: 'Distractor 5', wrong6: 'Distractor 6'},
        matching: {item1: 'Item 1', match1: 'Match 1', item2: 'Item 2', match2: 'Match 2', item3: 'Item 3', match3: 'Match 3', item4: 'Item 4', match4: 'Match 4'},
        trig: {wave: 'Function (sin or cos)', amplitude: 'Amplitude', midline: 'Midline', gradeaxes: 'Grade scale', gradebounds: 'Grade bounds'}
    };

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
            // A Map keeps mixed numeric and text figure options in schema order.
            const choices = options.choices instanceof Map ? options.choices : Object.entries(options.choices);
            for (const [key, text] of choices) {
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
            input.checked = value === true || value === '1';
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
                request.body = JSON.stringify(body);
            }
        }
        const res = await fetch(root.dataset.api + '&action=' + action, request);
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.error) {
            const error=Object.assign(new Error(data.error || 'The request could not be completed.'), {status:res.status});
            // A replaced import can simply be looked up again. A changed
            // destination draft needs the same recovery as a failed autosave.
            if (res.status===409 && data.draftConflict===true) session.failed(error);
            throw error;
        }
        return data;
    }

    function message(text, error = false, status = 'message') {
        const target = byId(status);
        target.textContent = text;
        target.classList.toggle('studio-error', error);
        if (status === 'sheet-feedback') {
            // The visible toolbar is inert during a request. Announce the
            // same result outside the panels while the controls are locked.
            byId('sheet-update').textContent = text;
            if (text && getComputedStyle(byId('sheet-bar')).position === 'static') {
                target.scrollIntoView({block: 'nearest'});
            }
        }
    }

    async function run(progress, action, status = 'message') {
        if (state.busy) return;
        state.busy = true;
        gradeRequest++;
        const source = status === 'sheet-feedback' ? document.activeElement : null;
        const panels = root.querySelectorAll('.studio-panel:not(#studio-ai), #studio-settings, #studio-grade-controls, #studio-grade-presets');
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
            if (source?.isConnected && document.activeElement === document.body) source.focus({preventScroll: true});
            scheduleGradePoll();
        }
    }

    // A toolbar can change several answer fields without firing an input
    // event. Invalidate the decision together with the edit, before undo or
    // autosave snapshots it. Navigation alone never changes an approval.
    const worksheetReviews = new WeakMap();
    function showApprovalIssues(issues) {
        for (const {index,reason} of issues) {
            const item=state.draft.questions[index];
            worksheetReviews.get(item)?.reject(reason);
        }
        editor.summary();
        checked.clear();
    }

    function invalidateDraft() {
        for (const item of state.draft.questions) worksheetReviews.get(item)?.edited();
        delete state.draft.published;
        session.change();
        editor.summary();
        byId('save-draft').disabled = session.conflict() || state.draft.questions.length===0;
        byId('publish').textContent = 'Add checked draft to assignment';
        checked.clear();
    }

    function editAnswerCell(cell, td, r, c, imported) {
        const location=', row '+r+', column '+(c+1);
        const inputs={};
        for (const [key,label] of [['answer','Answer'],['options','Dropdown choices, comma separated'],['accept','Also accept, comma separated']]) {
            const value=key==='answer' ? (cell.answer??'') : (cell[key]||[]).join(', ');
            inputs[key]=field(td,label,value,text=>{
                if (key==='answer') cell.answer=text;
                else {
                    const values=text.split(',').map(v=>v.trim()).filter(Boolean);
                    if (values.length) cell[key]=values;
                    else delete cell[key];
                }
                refresh();
                invalidateDraft();
            });
            inputs[key].setAttribute('aria-label',label+location);
        }
        const mode=field(td,'Grade as',cell.grading||'',value=>{
            if (value) cell.grading=value;
            else delete cell.grading;
            if (value==='number') cell.tolerance??='0';
            else delete cell.tolerance;
            tolerance.value=cell.tolerance??'';
            refresh();
            invalidateDraft();
        },{choices:{'':'Suggested rule',text:'Case-sensitive text',number:'Number with tolerance',written:'Written response'}});
        mode.setAttribute('aria-label','Grade as'+location);
        const tolerance=field(td,'Absolute tolerance',cell.tolerance,value=>{
            cell.tolerance=value;
            refresh();
            invalidateDraft();
        });
        tolerance.inputMode='decimal';
        tolerance.setAttribute('aria-label','Absolute tolerance'+location);
        const note=node('small','',td);
        note.setAttribute('role','status');
        function refresh() {
            const dropdown=!!cell.options?.length, alternatives=!!cell.accept?.length;
            const written=mode.value==='written', numeric=mode.value==='number';
            const name=written?'Teacher reference (optional)':'Answer';
            inputs.answer.parentElement.firstChild.textContent=name;
            inputs.answer.setAttribute('aria-label',name+location);
            // A saved conflict must remain editable. Never discard a teacher's
            // alternatives or dropdown to make another rule available.
            inputs.options.parentElement.hidden=!!mode.value && !dropdown;
            inputs.accept.parentElement.hidden=(written || dropdown) && !alternatives;
            for (const option of mode.options) {
                option.disabled=option.value!==mode.value &&
                    ((!!option.value && dropdown) || (option.value==='written' && alternatives));
            }
            tolerance.parentElement.hidden=!numeric;
            const unresolved=imported && !mode.value && !dropdown &&
                /^(?:review|unknown|undetermined|unresolved|unreadable|not enough information|null|\?+|_{2,}|\[blank\]|\[\]|\{\}|\[\[\]\])?$/i.test(inputs.answer.value.trim());
            const issue=dropdown && mode.value ? 'Clear the dropdown choices or use the suggested rule.' :
                written && alternatives ? 'Clear Also accept to use a written response.' :
                numeric && (!tolerance.value.trim() || !Number.isFinite(Number(tolerance.value)) || Number(tolerance.value)<0)
                    ? 'Enter a tolerance of zero or more.' :
                unresolved ? 'Enter a key, choose text to confirm a classification, or choose written grading.' : '';
            note.classList.toggle('studio-error',!!issue);
            note.textContent=issue || (dropdown ? 'Clear the dropdown choices to change grading.' :
                written ? 'You grade this response. The reference stays private.' :
                numeric ? 'Use 0 for an exact number. Put units in the heading.' :
                mode.value==='text' ? 'Match the listed spellings and capitalization.' : '')+
                (alternatives && !written && !dropdown ? ' Clear Also accept to choose written grading.' : '');
        }
        refresh();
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
        node('p', answerCount + ' of ' + maxAnswers + ' answer cells. Scroll across to edit more columns.', wrap);
        const viewport = node('div', null, wrap);
        viewport.tabIndex = 0;
        viewport.setAttribute('role', 'region');
        viewport.setAttribute('aria-label', 'Edit table cells');
        const grid = node('table', null, viewport);
        grid.className = 'gridded';
        const changed = (r, c) => {
            const left = viewport.scrollLeft;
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
                    editAnswerCell(cell,td,r,c,item.worksheetImport);
                }
                if (r) button(typeof cell === 'string' ? 'Make answer cell' : 'Make given text', td, () => {
                    row[c] = typeof cell === 'string' ? {answer: cell} : (cell.answer || '');
                    changed(r,c);
                }).disabled = typeof cell === 'string' && answerCount >= maxAnswers;
            });
            if (r) button('Remove row', node('td', null, tr), () => { rows.splice(r, 1); changed(Math.min(r,rows.length-1),row.length-1); }).disabled = rows.length <= 2;
        });
        const actions = node('div', null, wrap);
        actions.className = 'studio-actions';
        // At the grading limit teachers can still add given data and headings.
        button('Add row', actions, () => {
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
    }

    // Charts the server draws from these values; it checks them when the draft is checked.
    const chartable = ['number', 'numfunc', 'string', 'choices', 'multans', 'matching', 'essay', 'multipart'];
    const chartTypes = {histogram: 'Histogram', bar: 'Bar graph', pie: 'Pie chart', box: 'Box plot', dot: 'Dot plot', stem: 'Stem-and-leaf plot'};

    function editChart(item, controls) {
        const set = key => value => { item[key] = value; invalidateDraft(); };
        field(controls, 'Chart', item.chart || '', value => {
            if (value) item.chart = value;
            else for (const key of ['chart', 'chartdata', 'chartlabels', 'charttitle', 'chartstart', 'chartwidth']) delete item[key];
            invalidateDraft();
            editAt({...navigation.position(), control:'[data-chart-type]'});
        }, {choices: {'': 'None', ...chartTypes}}).dataset.chartType = '';
        if (!item.chart) return;
        const counted = ['bar', 'pie'].includes(item.chart);
        if (counted) field(controls, 'Chart labels, separated by |', item.chartlabels, set('chartlabels'));
        field(controls, counted ? 'Counts, separated by commas' : 'Data values, separated by commas', item.chartdata, set('chartdata'), {rows: 2});
        if (item.chart !== 'pie') field(controls, 'Axis label', item.charttitle, set('charttitle')).maxLength = 40;
        if (item.chart === 'histogram') field(controls, 'First class starts at', item.chartstart, set('chartstart'));
        if (['histogram', 'dot'].includes(item.chart)) {
            field(controls, item.chart === 'dot' ? 'Step between dots (default 1)' : 'Class width', item.chartwidth, set('chartwidth'));
        }
    }

    function editQuestion(item, parent, index, siblings, part = false, pooled = 0) {
        const card = node('fieldset', null, parent);
        const legend=node('legend', (part ? 'Part ' : 'Question ') + (index + 1), card);
        if (!part && item.worksheetImport) node('span','',legend).className='studio-review-badge';
        if (!part && item.sourceLabel) node('p', 'Reference · ' + item.sourceLabel, card);
        const destination = n => part ? {index:Array.from(byId('draft-questions').children).indexOf(parent.closest('fieldset')),part:n} : {index:n};
        const title = node('div', null, card);
        title.className = 'studio-question-title';
        if (!part) field(title, 'Title', item.title, value => { item.title = value; invalidateDraft(); }).maxLength = 254;
        if (!pooled) field(title, 'Points', item.points, value => { item.points = Number(value); invalidateDraft(); },
            {type: 'number', min: part ? 0.01 : 1, step: part ? 0.01 : 1}).dataset.points = '';
        const prompt = field(card, item.type === 'string' ? 'Prompt with ___ for the blank' : 'Prompt', item.prompt,
            value => { item.prompt = value; invalidateDraft(); }, {rows: 2});
        prompt.dataset.prompt = '';
        const math = node('div', null, card);
        math.className = 'studio-math skipmathrender';
        button('Insert math', math, () => {
            const start = prompt.selectionStart;
            const end = prompt.selectionEnd;
            const value = prompt.value.slice(start, end);
            prompt.focus({preventScroll:true});
            // Leave the selection intact when it is already inside a math span.
            if (value.includes('`') || prompt.value.slice(0,start).split('`').length % 2 === 0) return;
            prompt.setRangeText('`'+value+'`', start, end);
            prompt.setSelectionRange(start+1, end+1);
            prompt.dispatchEvent(new Event('input', {bubbles:true}));
        });
        const example = node('span', 'Use backticks for math, like ', math);
        node('code', '`x^2`', example);
        example.append('.');
        const controls = node('div', null, card);
        controls.className = 'studio-fields studio-question-fields';
        const drawingKeys=['sketch','scatterGraph','regionGraph','plotGrading'];
        function changeType(type) {
            const target=destination(index);
            const owner=part ? state.draft.questions[target.index] : item;
            // A scatter plot with a line of fit has its graph policy on
            // the parent, even when the teacher changes just one response.
            if (owner && (Object.hasOwn(owner,'scatterGraph') || Object.hasOwn(owner,'regionGraph'))) {
                delete owner.scatterGraph;
                delete owner.regionGraph;
                delete owner.responseLayout;
            }
            if (owner && (Object.hasOwn(item,'sketch') || (type!==item.type && (type==='multipart' || item.type==='multipart')))) {
                delete owner.responseLayout;
            }
            for (const key of drawingKeys) delete item[key];
            if (type!=='number') delete item.exactUnit;
            if (type!==item.type) {
                delete item.linePractice;
                delete item.numericPractice;
            }
            delete item.bestOf;
            item.type = type;
            delete item.variants;
            delete item.pin;
            if (type === 'multipart' && !item.parts) item.parts = [blankQuestion(), blankQuestion()];
            if (type === 'table' && !item.table) item.table = {rows: [['Item', 'Answer'], ['', {answer: ''}]]};
            invalidateDraft();
            editAt({...target, control:'[data-question-type]'});
        }
        if (isActivity(item)) node('strong',item.type === 'plantcell' ? 'Identify plant structures' : item.type === 'figuretarget' ? 'Mark a location' : item.type === 'figuregrid' ? 'Make a shape on a grid' : item.type === 'figuretriangle' ? 'Construct a triangle' : 'Compare figures',controls);
        else if (pooled && item.type==='number') node('strong','Numeric answer',controls);
        else field(controls, 'Type', item.type, changeType, {choices: part ?
            Object.fromEntries(Object.entries(types).filter(([key]) => !['multipart', 'trig', 'plot', 'table'].includes(key))) : types}).dataset.questionType = '';
        if (drawingKeys.some(key=>Object.hasOwn(item,key))) {
            node('p',item.sketch ? 'Students can draw their answer. You grade the drawing.' :
                'The graph has automatic grading. Switch to written responses to grade it yourself.',card);
            button('Use a written response',card,()=>changeType(item.type==='multipart'?'multipart':'essay'));
        }
        const reviewText=()=>item.bestOf ? reviewMessage(item).replace('The current point weights count every part.',
            'Check that the number of required answers agrees with the prompt.') : reviewMessage(item);
        const warning=item.sourceWarning ? node('p',reviewText(),card) : null;
        if (warning) {
            warning.className='studio-error';
            warning.hidden=Boolean(item.verified && item.sourceCheck);
        }
        const needsReference = item.type==='essay' || (item.type==='multipart' &&
            item.parts?.some(sub => sub.type==='essay' && !sub.referenceKey));
        if (item.referenceKey || (item.worksheetImport && needsReference)) field(card,'Teacher reference only',item.referenceKey,value=>{item.referenceKey=value;invalidateDraft();},{rows:2});
        if (item.type === 'table') editTable(item, card);
        if (item.type === 'plot') {
            field(controls,'Drawing tool',item.plotMode || 'dot',v=>{item.plotMode=v;invalidateDraft();},
                {choices:{dot:'Point',line:'Line',lineseg:'Segment',vector:'Vector'}});
            field(card,'Coordinates · x,y or x1,y1,x2,y2 · separate objects with ;',item.coordinates,v=>{item.coordinates=v;invalidateDraft();});
        }
        if (item.type === 'essay') {
            const rubric = field(card, part ? 'Part rubric' : 'Question rubric', item.rubric,
                value => { item.rubric = value; invalidateDraft(); }, {rows: 3});
            rubric.maxLength = 3000;
        }
        for (const [key, label] of Object.entries(choiceFields(item,fields))) {
            const flag = ['casesensitive', 'gradeaxes', 'gradebounds'].includes(key);
            field(controls, label, item[key], value => {
                item[key] = flag ? (value ? '1' : '') : value;
                invalidateDraft();
            }, {type: flag ? 'checkbox' : 'text'});
        }
        if (item.type==='number') {
            const rules=node('details',null,card);
            node('summary',pooled?'Precision':'Units and precision',rules);
            const inputs=node('div',null,rules);
            inputs.className='studio-fields';
            for (const [name,label] of [['units','Required units'],['tolerance','Absolute tolerance'],['sigfigs','Significant figures']]) {
                if (pooled && name!=='tolerance' && !item[name]) continue;
                field(inputs,label,item[name],value=>{item[name]=value;invalidateDraft();});
            }
        }
        if (!part && item.type==='number') {
            const details=node('details',null,card);
            details.open=Boolean(item.variants);
            node('summary','Randomize values per student',details);
            node('p','Use {{value}} in the prompt and list value,answer pairs below. Leave empty for one fixed version.',details);
            field(details,'One pair per line',item.variants,v=>{item.variants=v;invalidateDraft();},{rows:4});
        }
        if (!part) {
            const details = node('details', null, card);
            details.className = 'studio-options';
            details.open = Boolean(item.chart || item.figure || item.librarySection);
            node('summary', item.diagram || isActivity(item) ? 'Library section' : 'Chart and library section', details);
            const options = node('div', null, details);
            options.className = 'studio-fields';
            field(options, 'Library section', item.librarySection, value => { item.librarySection = value; session.change(); }).maxLength = 160;
            if (item.figure && !item.diagram) field(options, 'Shared figure', item.figure || '', value => { item.figure = value; invalidateDraft(); },
                {choices: {'': 'None', wave: 'Wave graph', heating: 'Heating curve', punnett: 'Punnett square'}});
            if (!item.figure && !item.diagram && !item.bestOf && chartable.includes(item.type)) editChart(item, options);
        }
        if (isActivity(item)) editActivity(item,card,prompt);
        else if (!part) editor.figureEditor(item,card);
        if (item.type==='multipart' && (item.bestOf || (item.parts?.length>=2 && item.parts.length<=6 && item.parts.every(p=>p.type==='number')))) {
            optionalScoring(item, card, {node,field,invalidateDraft,renderDraft});
        }
        if (!part && item.worksheetImport) {
            const review=node('div',null,card);
            review.className='studio-review';
            if (needsReference && !item.referenceKey) node('p','No suggested key. Add a reference or review this response manually.',review);
            const status=node('strong',item.verification || 'Independently verified',review);
            status.hidden=!(item.answerVerified ?? item.verified);
            const issue=node('p','',review);
            issue.className='studio-error';
            issue.setAttribute('role','alert');
            issue.hidden=true;
            const approval=field(review,'I checked the source, response type and answer',item.approved===true,v=>{
                item.approved=v;
                issue.hidden=true;
                invalidateDraft();
                // In the unapproved filter this card just disappeared. Put
                // keyboard focus on the next question that still needs work.
                if (v && card.hidden) {
                    const next=siblings.findIndex((q,i)=>i>index && awaitsApproval(q));
                    const target=next<0 ? siblings.findIndex(awaitsApproval) : next;
                    if (target>=0) navigation.go(target);
                }
            },{type:'checkbox'});
            const content=()=>JSON.stringify({...item,approved:undefined});
            let original=content();
            function reject(reason) {
                clearWorksheetCheck(item);
                approval.checked=false;
                status.hidden=true;
                issue.textContent=reason;
                issue.hidden=!reason;
                if (warning) {
                    warning.textContent=reviewText();
                    warning.hidden=!warning.textContent;
                }
                original=content();
            }
            worksheetReviews.set(item,{reject,edited() {
                if (original!==content()) reject('');
            }});
        }
        if (item.type === 'multipart') {
            if (!Array.isArray(item.parts)) item.parts = [];
            const overview = node('div',null,card);
            const parts = node('div', null, card);
            item.parts.forEach((p, n) => editQuestion(p, parts, n, item.parts, true, item.bestOf));
            if (item.parts.length>=2 && !item.bestOf) partOverview(item,card,parts,overview);
            button('Add part', card, () => {
                card.dispatchEvent(new Event('studio-edit'));
                item.parts.push(item.parts.length>=8
                    ? {type:'string',prompt:'___',blankanswer:'',points:1}
                    : blankQuestion());
                invalidateDraft();
                editAt({index, part:item.parts.length-1});
            }).disabled = item.parts.length >= partLimit(item);
        }
        const actions = node('div', null, card);
        actions.className = 'studio-actions studio-structure';
        for (const [label, offset] of [['Move up', -1], ['Move down', 1]]) {
            const next = index + offset;
            button(label, actions, () => {
                [siblings[index], siblings[next]] = [siblings[next], siblings[index]];
                invalidateDraft();
                editAt(destination(next));
            }).disabled = next < 0 || next >= siblings.length;
        }
        if (!part && siblings.length>2) {
            const move = button('Move to…', actions, () => navigation.openMove(index));
            move.dataset.moveQuestion = '';
            move.setAttribute('aria-haspopup','dialog');
        }
        if (!part) button('Duplicate',actions,()=>{
            if (!triangleSettingsValid(card)) return;
            const duplicate=copy(item);
            if (duplicate.worksheetImport) duplicate.approved=false;
            if (cropSources.has(item)) cropSources.set(duplicate,cropSources.get(item));
            siblings.splice(index+1,0,duplicate);
            invalidateDraft();
            editAt({index:index+1});
        }).disabled=siblings.length>=100;
        const remove = button(part ? 'Remove part' : 'Remove question', actions, () => {
            if (!triangleSettingsValid(card)) return;
            siblings.splice(index, 1);
            invalidateDraft();
            editAt(destination(Math.min(index, siblings.length-1)));
        });
        if (pooled && siblings.length<=pooled+1) {
            remove.disabled=true;
            remove.title='Lower the number of required answers or select all parts before removing a part.';
        }
    }

    // Retain printed labels, including gaps. Navigating among fields never
    // invalidates a reviewed key. Redistribution is an explicit teacher edit.
    function partOverview(item,card,parts,box) {
        box.className='studio-part-overview';
        const nav=node('div',null,box);
        nav.setAttribute('role','group');
        nav.setAttribute('aria-label','Go to a part');
        const targets=item.parts.map((part,i)=>button('',nav,()=>{
            const field=parts.children[i].querySelector('textarea');
            field?.focus({preventScroll:true});
            field?.scrollIntoView({block:'center'});
        }));
        const status=node('p',null,box);
        status.setAttribute('role','status');
        const split=button('Split points evenly',box,()=>{
            const n=item.parts.length, cents=item.points*100;
            const values=item.parts.map((_,i)=>(Math.floor(cents/n)+(i<cents%n?1:0))/100);
            if (values.every((value,i)=>value===item.parts[i].points)) return;
            if (!window.confirm('Replace the current part weights with '+values.join(' + ')+' points?')) return;
            item.parts.forEach((part,i)=>{
                part.points=values[i];
                parts.children[i].querySelector('input[type=number]').value=part.points;
            });
            card.dispatchEvent(new Event('studio-edit'));
            refresh();
            invalidateDraft();
        });
        function refresh() {
            let total=0, invalid=false;
            item.parts.forEach((part,i)=>{
                const prompt=(part.prompt||'').trim();
                const label=prompt.match(/^(?:\(([a-z])\)|([a-z])[.)])(?:\s|$)/i);
                const id=label?(label[1]||label[2]).toUpperCase():i+1;
                targets[i].textContent=id+' · '+(types[part.type]||part.type);
                targets[i].title=prompt;
                const value=Number(part.points);
                if (!Number.isFinite(value) || value<=0 || Math.round(value*100)/100!==value) invalid=true;
                total+=Math.round(value*100);
            });
            split.disabled=!Number.isInteger(item.points) || item.points<1 || item.points>9998;
            const mismatch=total!==item.points*100;
            status.classList.toggle('studio-error',invalid || mismatch || split.disabled);
            status.textContent=split.disabled?'Enter a whole-number total from 1 to 9998.':
                invalid?'Each part needs positive points with up to two decimal places.':
                total/100+' of '+item.points+' points assigned.'+(mismatch?' Adjust the parts or split the total evenly.':'');
        }
        card.addEventListener('input',refresh);
        refresh();
    }

    function renderDraft() {
        byId('draft-title').value = state.draft.title ?? '';
        for (const field of byId('library-form').querySelectorAll('input')) {
            field.value = state.draft.library?.[field.name] ?? '';
        }
        const source = byId('draft-source-note');
        source.textContent = [state.draft.sourceLabel, state.draft.reviewNotes].filter(Boolean).join(' · ');
        source.hidden = !source.textContent;
        byId('draft-questions').replaceChildren();
        const items = state.draft.questions;
        byId('draft-empty').hidden = items.length > 0;
        byId('draft-content').hidden = items.length === 0;
        items.forEach((item, index) => editQuestion(item, byId('draft-questions'), index, items));
        editor.summary();
        byId('check').disabled = byId('save-draft').disabled = session.conflict() || items.length === 0;
        checked.clear();
        byId('save-draft').disabled ||= Boolean(state.draft.published);
        if (state.draft.published) byId('publish').textContent = 'Draft added';
        else byId('publish').textContent = 'Add checked draft to assignment';
        renderComposer();
    }

    function editAt(place) {
        renderDraft();
        if (place) navigation.go(place.index, place.part, place.control);
    }

    function renderEngineCheck(card, item, {student=false, index=item.index}={}) {
        if (item.error) {
            node('p', item.error, card).className = 'studio-error';
            return;
        }
        if (!student) node('p', item.points + ' points · rendered at seeds ' + item.seeds.join(', ') +
            (item.scoredParts ? ' · ' + item.scoredParts + ' auto-scored parts checked' : ''), card);
        const rendered = node('div', null, card);
        rendered.className = 'studio-question-preview';
        rendered.innerHTML = item.html;
        if (Number.isInteger(index)) rendered.querySelector('.question[role="region"]')?.setAttribute('aria-label','Question '+(index+1));
        renderWorksheetTex?.(rendered);
        window.rendermathnode?.(rendered);
        // The live view and the checked draft each need their own answer field.
        const source = student && state.draft.questions[index];
        if (['figuregrid','figuretriangle'].includes(source?.type)) {
            startActivityPreview(rendered, source).catch(() => {
                node('p', 'Static preview. Choose Try as a student in the activity editor to practice.', card);
            });
        }
        // Graph scripts draw on page load; these were added afterwards, once the card is on the page.
        requestAnimationFrame(() => {
            window.drawPics?.(rendered);
            // A preview column can be narrower than the chart: scale the drawing down to fit.
            for (const svg of rendered.querySelectorAll('.studio-chart svg')) {
                const width = parseFloat(svg.getAttribute('width')), height = parseFloat(svg.getAttribute('height'));
                if (!width || !height) continue;
                svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
                Object.assign(svg.style, {width: '100%', maxWidth: width + 'px', height: 'auto'});
            }
        });
    }

    function showChecks(checks, requireWrittenRubrics = false) {
        state.requireWrittenRubrics = requireWrittenRubrics;
        checked.show(checks);
        const hasErrors = checks.some(item => item.error);
        const manualReview = checks.some(check => {
            const item = state.draft.questions[check.index];
            return check.error && item && (isActivity(item) || item.worksheetImport || item.diagram || item.variants || item.type === 'plot');
        });
        byId('repair').disabled = !draftReady || !hasErrors || manualReview || state.draft.questions.length > 10;
        const waiting = state.draft.questions.some(awaitsApproval);
        byId('publish').disabled = hasErrors || waiting || Boolean(state.draft.published) || session.conflict();
        byId('save-library').disabled = hasErrors || waiting;
        if (waiting && !hasErrors) byId('check-note').textContent += ' Approve the imported questions before adding or sharing them.';
        if (!hasErrors && !waiting) reviewActivityPictures({questions:state.draft.questions,
            tools:editor.worksheetFigures,root,byId,node,field,conflict:session.conflict});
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
            renderEngineCheck(card, checks[index]);
            const parts = item.type === 'multipart' && Array.isArray(item.parts) ? item.parts : [item];
            const details = node('details', null, card);
            node('summary', 'Prompt, answers and rubric', details);
            if (item.type === 'multipart') node('p', item.prompt, details);
            parts.forEach((part, partIndex) => {
                if (parts.length > 1) node('h5', 'Part ' + (partIndex + 1) + ' · ' + part.points + ' points', details);
                node('p', part.prompt, details);
                const answers = Object.entries(choiceFields(part,fields)).filter(([key]) => part[key] !== undefined && part[key] !== '');
                for (const [key, label] of answers) {
                    node('p', label + ' · ' + part[key], details);
                }
                if (part.rubric) node('p', part.rubric, details).className = 'studio-composer-answer';
            });
        });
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

    function applyComposerProposal() {
        if (!composerTargetsCurrent()) {
            message('The draft question changed. Start a new conversation to revise its current version.', true, 'compose-message');
            return;
        }
        const {draft} = composer.proposal;
        const questions = draft.questions.map((item, index) => {
            const original = composer.targets[index];
            const revised = {...item};
            if (original?.librarySection) revised.librarySection = original.librarySection;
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
        message('Changes are in your draft. Use Check draft before adding them to the assignment.', false, 'compose-message');
        byId('compose').elements.brief.focus();
    }

    function copy(value) {
        return JSON.parse(JSON.stringify(value));
    }

    const worksheets = worksheetStudio({root, byId, node, button, field, run, api, message, figureTools: editor.worksheetFigures,
        getDraft: () => state.draft, busy: () => state.busy});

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
        state.rubricEditors = questions.map(({qid, questionSetId, label, parts, responseParts = []}) => {
            const stored = overridesByQuestion[qid];
            const overrides = stored?.questionSetId === questionSetId ? stored : {};
            const row = node('details', null, list);
            row.className = 'studio-rubric-question';
            node('summary', label, row);
            const controls = node('div', null, row);
            if (responseParts.length) {
                const here = new URL(window.location.href);
                const setup = new URL('modquestion2.php', here);
                setup.search = new URLSearchParams({
                    cid: here.searchParams.get('cid'), aid: here.searchParams.get('aid'), id: qid, from: 'addq2'
                });
                setup.hash = 'studio-frq-settings';
                const link = node('a', 'Grading strictness in Question Settings', controls);
                link.href = setup.href;
            }
            const editor = (label, value, limit = 3000) => {
                const input = field(row, label, value, null, {rows: 3});
                input.maxLength = limit;
                return input;
            };
            const rubric = editor('Question rubric', overrides.rubric);
            const checklist = responseParts.length
                ? editor('Student checklist', overrides.checklist, 1200) : null;
            const partEditors = [];
            const partChecklists = [];
            for (const part of parts) {
                partEditors.push([part, editor(`Part ${part + 1} rubric`, overrides.parts?.[part])]);
                if (responseParts.includes(part)) {
                    partChecklists.push([part, editor(`Part ${part + 1} student checklist`, overrides.partChecklists?.[part], 1200)]);
                }
            }
            const targets = parts.length ? new Map(partEditors) : new Map([[0, rubric]]);
            const checklistTargets = new Map(parts.length ? partChecklists : (checklist ? [[0, checklist]] : []));
            addRubricDraftTools(controls, qid, questionSetId, targets, checklistTargets, parts.length > 0);
            return {qid, questionSetId, rubric, partEditors, checklist, partChecklists};
        });
    }

    function addRubricDraftTools(controls, qid, questionSetId, targets, checklistTargets, byPart) {
        const actions = node('div', null, controls);
        actions.className = 'studio-actions';
        const status = node('p', null, controls);
        status.className = 'studio-rubric-draft-status';
        status.id = `studio-rubric-draft-status-${qid}`;
        status.setAttribute('role', 'status');
        const suggestions = node('div', null, controls);
        const draftButton = button(checklistTargets.size ? 'Draft rubrics and checklists' : root.dataset.rubricDraftLabel,
            actions, () => run('Drafting rubrics…', async () => {
            const {rubrics} = await api('draftRubrics', {qid, questionSetId});
            if (!Array.isArray(rubrics) || rubrics.length !== targets.size || rubrics.some(draft => !targets.has(draft.part))) {
                throw new Error('The written parts changed. Reload the assignment to draft rubrics for the current parts.');
            }
            suggestions.replaceChildren();
            for (const {part, text, checklist} of rubrics) {
                const label = byPart ? `Part ${part + 1}` : 'Question';
                const draft = node('div', null, suggestions);
                draft.className = 'studio-rubric-draft';
                node('strong', `${label} draft`, draft);
                node('pre', text, draft);
                button(`Use ${label.toLowerCase()} draft`, draft, () => {
                    targets.get(part).value = text;
                    draft.hidden = true;
                    status.textContent = `${label} draft added to the editor. Save AI settings when you are ready.`;
                    targets.get(part).focus();
                });
                if (checklist && checklistTargets.has(part)) {
                    const studentDraft = node('div', null, suggestions);
                    studentDraft.className = 'studio-rubric-draft';
                    node('strong', `${label} student checklist draft`, studentDraft);
                    node('pre', checklist, studentDraft);
                    button('Use student checklist', studentDraft, () => {
                        const editor = checklistTargets.get(part);
                        editor.value = checklist;
                        studentDraft.remove();
                        status.textContent = 'Checklist added to the editor. Review it before saving.';
                        editor.focus();
                    });
                }
            }
            return 'Review the drafts and choose which ones to use.';
        }, `rubric-draft-status-${qid}`));
        draftButton.disabled = root.dataset.draftReady !== '1';
    }

    function readRubricOverrides(base = {}) {
        const overrides = {...base};
        for (const {qid, questionSetId, rubric, partEditors, checklist, partChecklists} of state.rubricEditors) {
            const stored = base[qid] ?? state.rubricOverrides[qid];
            const existing = stored?.questionSetId === questionSetId ? stored : {};
            const {strictness, gradingGuidance} = existing;
            const text = rubric.value.trim();
            const parts = Object.fromEntries(partEditors.map(([part, input]) => [part, input.value.trim()]).filter(([, value]) => value));
            const questionChecklist = checklist?.value.trim() ?? '';
            const partGuidance = Object.fromEntries(partChecklists.map(([part, input]) => [part, input.value.trim()]).filter(([, value]) => value));
            if (text || Object.keys(parts).length || questionChecklist || Object.keys(partGuidance).length || strictness || gradingGuidance) {
                overrides[qid] = {questionSetId, rubric: text, parts, checklist: questionChecklist,
                    partChecklists: partGuidance, strictness, gradingGuidance};
            } else {
                delete overrides[qid];
            }
        }
        return overrides;
    }

    const consistencyPages = new Map();
    async function loadGradeItems() {
        const {items, revision, queue} = await api('gradeList', {});
        const prior = new Map(state.grades.map(item => [gradeKey(item), item]));
        if (state.gradeRevision !== revision) consistencyPages.clear();
        state.gradeRevision = revision;
        state.grades = items.map(item => {
            const old = prior.get(gradeKey(item));
            return old?.suggestion && old.responseHash === item.responseHash ?
                {...item, suggestion: old.suggestion, originalSuggestion: old.originalSuggestion, selected: old.selected} : item;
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
                delete item.originalSuggestion;
                item.selected = false;
            } else if (item.suggestion) {
                item.suggestion.consistency = current.suggestion.consistency;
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
        const ready = new Map();
        for (const item of state.grades) {
            if (!item.suggestion) continue;
            const group = `${item.question}:${item.part}`;
            ready.set(group, (ready.get(group) ?? 0) + 1);
        }
        const consistencyButtons = new Set();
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
            const group = `${item.question}:${item.part}`;
            if (ready.get(group) >= 5 && !consistencyButtons.has(group)) {
                consistencyButtons.add(group);
                const after = consistencyPages.get(group) ?? 0;
                button(after ? 'Compare next set of scores' : 'Check consistency for this part', card, () =>
                    run('Comparing grade suggestions…', async () => {
                        const {checked, suggestions, next, queue} = await api('reviewGradeConsistency', {
                            revision: state.gradeRevision, question: item.question, part: item.part, after
                        });
                        if (next === null) consistencyPages.delete(group);
                        else consistencyPages.set(group, next);
                        mergeGradeQueue(queue);
                        if (!checked) return 'A consistency check needs five ready suggestions using the same rubric.';
                        return `Compared ${checked} suggestions. ${suggestions} second ${suggestions === 1 ? 'opinion' : 'opinions'} to review.`;
                    }, 'grade-message')).disabled = byId('settings').elements.grading.disabled || state.grades.some(gradeInProgress);
            }
            const proposed = item.suggestion;
            const second = proposed.consistency;
            if (second) {
                node('p', `Second opinion: ${second.points} of ${second.maxPoints}. ${second.reason}`, card);
                button(item.originalSuggestion ? 'Return to first suggestion' : 'Use second opinion', card, () => {
                    if (item.originalSuggestion) {
                        Object.assign(proposed, item.originalSuggestion);
                        delete item.originalSuggestion;
                    } else {
                        item.originalSuggestion = {points: proposed.points, feedback: proposed.feedback, criteria: proposed.criteria};
                        Object.assign(proposed, {points: second.points, feedback: second.feedback, criteria: second.criteria});
                    }
                    item.selected = false;
                    renderGrades();
                });
            }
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
        const returning = tab.dataset.tab === 'draft' && byId('draft').hidden;
        showTab(tab);
        if (returning) navigation.resume();
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab.dataset.tab);
        url.hash = '';
        history.replaceState(history.state, '', url);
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
    byId('draft-title').oninput = event => { state.draft.title = event.target.value; invalidateDraft(); };
    byId('new').onclick = () => editor.append(blankQuestion());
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
            if (isActivity(item) || item.diagram || item.worksheetImport || item.variants || item.type==='plot') {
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
    function checkImportDestination(count=1) {
        if (session.conflict()) throw new Error('Your draft changed in another tab. Review the current draft before importing.');
        const current=state.draft.published?0:state.draft.questions.length;
        if (current>=100) throw new Error('This draft already has 100 questions. Make room before importing a worksheet.');
        if (current+count>100) throw new Error('These questions exceed the 100-question draft limit. Your draft is unchanged.');
    }
    function mergeImport(draft) {
        checkImportDestination(draft.questions.length);
        if (state.draft.published) state.draft={title:'',questions:[]};
        state.draft.title ||= draft.title;
        state.draft.sourceLabel=draft.sourceLabel;
        state.draft.reviewNotes=[state.draft.reviewNotes,draft.reviewNotes].filter(Boolean).join(' · ').slice(0,2000);
        for (const item of draft.questions) if (item.worksheetImport) item.approved=false;
        state.draft.questions.push(...draft.questions);
        byId('show-all').checked = true;
        invalidateDraft();
        renderDraft();
    }
    const counter = importCounter(() => api('importCost'), (usage, reused, progress) => {
        byId('progress').hidden=!progress;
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
        const {conversion,usage,progress,importRevision}=await api('lastImport');
        counter.update(usage,false,progress);
        const status=byId('import-status');
        status.replaceChildren();
        if (!conversion) return 'No worksheets have been imported for this assessment.';
        if (conversion.state==='running') return 'Conversion is still running. Check again shortly.';
        const partial=conversion.state!=='ready';
        if (!conversion.draft?.questions?.length) return 'No questions were saved. Try a smaller document.';
        const draft=conversion.draft;
        const interrupted=conversion.interruptedUpload;
        const uploadName=(title,selection)=>{
            const {first,last}=selection||{};
            if (!Number.isInteger(first) || !Number.isInteger(last)) return title;
            return title+(first===last?' (page '+first+')':' (pages '+first+'–'+last+')');
        };
        if (interrupted) {
            const latest=uploadName(interrupted.title||'the latest upload',interrupted.selection);
            node('p',Number.isInteger(interrupted.through)
                ? latest+' stopped after page '+interrupted.through+'. The previous copy covers more pages.'
                : 'No questions were saved from '+latest+'. The copy below is from your previous upload.',status);
        }
        const range=conversion.partialPages;
        if (partial) node('p',range && Number.isInteger(range.through)
            ? 'This copy stops at page '+range.through+'. Check the recovered questions before assigning.'
            : 'Import interrupted. Check the recovered questions against the original before assigning.',status);
        const source=uploadName(conversion.title||draft.title||'Worksheet',conversion.selection||range);
        node('p',source+' · '+draft.questions.length+(draft.questions.length===1?' question':' questions'),status);
        const action=interrupted?(partial?'Recover previous unfinished questions':'Append previous upload to this draft'):
            (partial?'Recover unfinished questions':'Append a copy to this draft');
        button(action,status,()=>run('Checking the saved import…',async()=>{
            checkImportDestination(draft.questions.length);
            const result=await api('confirmImportAppend',{revision:importRevision,draftRevision:state.draftRev});
            if (result.confirmed!==true) throw new Error('Check the latest import again before appending it.');
            mergeImport(copy(draft));
            status.replaceChildren();
            displaySource=null;
            byId('original').replaceChildren();
            compare(true);
            return 'Restored questions from '+source+'. Compare them with your original file.';
        }));
        if (interrupted) return 'The latest upload was interrupted. A previous copy is available.';
        return partial?'An unfinished import is available.':'Latest import found.';
    });
    let originalUrl,displayUrl,displaySource;
    function showSource(file,pdf,questions=[]) {
        if (originalUrl) URL.revokeObjectURL(originalUrl);
        if (displayUrl && displayUrl!==originalUrl) URL.revokeObjectURL(displayUrl);
        const original=byId('original');
        original.replaceChildren();
        originalUrl=URL.createObjectURL(file);
        displayUrl=originalUrl;
        let source=file, mime=file.type;
        if (pdf) {
            const bytes=Uint8Array.from(atob(pdf),c=>c.charCodeAt(0));
            mime='application/pdf';
            source=new File([bytes],file.name.replace(/\.docx$/i,'.pdf'),{type:mime});
            displayUrl=URL.createObjectURL(source);
        }
        displaySource=source;
        for (const question of questions) cropSources.set(question,source);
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
        byId('compare').hidden=false;
        compare(true);
    }
    function compare(open) {
        byId('source-panel').hidden=!open;
        byId('outline').hidden=open;
        root.querySelector('.studio-compose-column').hidden=true;
    }
    byId('compare').onclick=()=>compare(true);
    byId('close-compare').onclick=()=>compare(false);
    let focusedQuestion;
    byId('compare-file').onchange=event=>{
        const file=event.target.files[0];
        if (!file) return;
        // A recovered draft can contain several uploads. Link only the
        // question the teacher is comparing when the source is ambiguous.
        const missing=state.draft.questions.filter(q=>q.worksheetImport && !cropSources.has(q));
        const titles=new Set(missing.map(q=>q.sourceLabel?.split(' · ')[0]));
        const link=titles.size===1 && !titles.has(undefined) ? missing : missing.filter(q=>q===focusedQuestion);
        showSource(file,null,link);
        event.target.value='';
    };
    byId('draft-questions').addEventListener('focusin',event=>{
        const index=[...byId('draft-questions').children].findIndex(card=>card.contains(event.target));
        const current=state.draft.questions[index];
        focusedQuestion=current;
        const page=current?.sourcePage;
        const source=cropSources.get(current);
        if (!byId('source-panel').hidden && source && source!==displaySource) showSource(source,null);
        const pdf=byId('original').querySelector('iframe');
        if (pdf && Number.isInteger(page) && page>0 && page<=9999 && pdf.dataset.page!==String(page)) {
            pdf.dataset.page=page;
            pdf.src=displayUrl+'#page='+page;
        }
    });

    byId('worksheet-source').onsubmit = event => {
        event.preventDefault();
        const form = new FormData(event.target);
        run('Reading the document and rebuilding figures…', async () => {
            // run() waits for an in-flight save before reading its revision.
            checkImportDestination();
            form.set('draftRevision',String(state.draftRev));
            const file = form.get('file');
            if (!(file instanceof File) || !file.size || file.size > 20971520) throw new Error('Choose a file up to 20 MB.');
            byId('import-status').replaceChildren();
            let draft,previewPdf,usage,reused;
            byId('progress').hidden=false;
            byId('progress-label').textContent='Preparing worksheet…';
            counter.begin();
            try { ({draft,previewPdf,usage,reused}=await api('convertWorksheet',form)); }
            catch (error) {
                const latest = await api('importCost').catch(() => ({}));
                counter.update(latest.usage,false,latest.progress);
                if (error.status===409) throw error;
                throw new Error(error.message+' Use Check latest import before retrying a timed-out request.');
            }
            counter.update(usage, reused);
            mergeImport(draft);
            showSource(file,previewPdf,draft.questions);
            byId('your-draft').scrollIntoView({block:'start'});
            return (reused ? 'Reused the latest verified import at no additional cost. ' : '')+draft.questions.length+(draft.questions.length===1?' question imported. ':' questions imported. ')+reviewSummary(draft.questions);
        });
    };
    function triangleSettingsValid(container=byId('draft-questions')) {
        const invalid=container.querySelector('.studio-triangle-editor[data-unsaved-settings] [aria-invalid=true]');
        if (!invalid) return true;
        invalid.focus();
        invalid.reportValidity();
        return false;
    }

    async function checkDraft(save, field) {
        if (!triangleSettingsValid()) return;
        if (state.busy) return;
        const origin = byId(save ? 'save-draft' : 'check');
        checked.clear();
        await run(save ? 'Saving and checking the draft…' : 'Checking the draft…', async () => {
            if (session.conflict()) return;
            if (!save) {
                try {
                    const result=await api('check', {draft:state.draft});
                    if (result.approvalIssues?.length) showApprovalIssues(result.approvalIssues);
                    showChecks(result.checks);
                } catch (error) {
                    if (error instanceof TypeError) throw new Error('Couldn’t check the draft. Check your connection and try again.');
                    throw error;
                }
                return;
            }
            let result;
            try {
                result = await api('saveDraft', {draft:state.draft, revision:state.draftRev});
                const saved = result.saved;
                if (saved?.revision!==state.draftRev+1 || !Array.isArray(saved.document?.questions) ||
                    saved.document.questions.length!==state.draft.questions.length) throw new Error('Save not confirmed.');
            } catch (error) {
                session.failed(error);
                return;
            }
            const {document:saved, revision} = result.saved;
            // Keep focus, text selections, open tools and local files when the
            // server accepts the existing document without normalizing it.
            const normalized = JSON.stringify(saved)!==JSON.stringify(state.draft);
            if (normalized) {
                saved.questions.forEach((item,i) => {
                    const previous = state.draft.questions[i];
                    if (cropSources.has(previous)) cropSources.set(item,cropSources.get(previous));
                });
                state.draft = saved;
            }
            state.draftRev = revision;
            session.acknowledge();
            if (normalized) renderDraft();
            if (result.approvalIssues?.length) showApprovalIssues(result.approvalIssues);
            showChecks(result.checks);
        }, 'check-progress');
        if (byId('draft').hidden) return;
        if (!byId('save-warning').hidden) {
            byId(session.conflict() ? 'review-draft' : 'retry-draft').focus({preventScroll:true});
        } else checked.focus(field?.isConnected ? field : origin);
    }
    byId('check').onclick = () => checkDraft(false);
    byId('save-draft').onclick = () => checkDraft(true);
    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.isComposing || event.altKey || event.shiftKey ||
            !(event.metaKey || event.ctrlKey) || event.key.toLowerCase()!=='s' || byId('draft').hidden ||
            root.querySelector('dialog[open]') || !state.draft.questions.length) return;
        event.preventDefault();
        if (session.conflict()) byId('review-draft').focus();
        else if (!byId('save-draft').disabled) checkDraft(true, event.target.closest('#studio-draft-questions :is(input, textarea, select)'));
    });
    byId('library-form').oninput = event => {
        state.draft.library ??= {};
        state.draft.library[event.target.name] = event.target.value;
        session.change();
    };
    byId('library-form').onsubmit = event => {
        event.preventDefault();
        if (byId('save-library').disabled || !triangleSettingsValid()) return;
        run('Saving to your book library…', async () => {
            const {added, existing} = await api('saveLibrary', {draft: state.draft,
                picturesReviewed:byId('activity-pictures-checked')?.checked});
            const saved = added === 1 ? '1 question saved.' : `${added} questions saved.`;
            const retained = existing === 1 ? '1 question was already in this library.' : `${existing} questions were already in this library.`;
            return [added ? saved : '', existing ? retained : ''].filter(Boolean).join(' ');
        }, 'library-message');
    };
    byId('repair').onclick = () => run('Repairing flagged questions…', async () => {
        const {draft, checks} = await api('repair', {draft: state.draft, requireWrittenRubrics: state.requireWrittenRubrics});
        state.draft = draft;
        session.change();
        renderDraft();
        showChecks(checks, state.requireWrittenRubrics);
        return 'Review the revised questions.';
    });
    byId('publish').onclick = () => triangleSettingsValid() && run('Adding questions to the assessment…', async () => {
        const {saved, settings, questionsWithRubrics} = await api('publish', {revision: state.draftRev, draft: state.draft,
            picturesReviewed:byId('activity-pictures-checked')?.checked});
        state.draft = saved.document;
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
    byId('rubric-overrides').ontoggle = event => {
        if (event.target.open && state.rubricEditors === null) {
            run('Loading written questions…', async () => {
                const {questions} = await api('rubricQuestions');
                renderRubricQuestions(questions);
            });
        }
    };
    const gradeSettings = byId('settings').elements;
    if (gradeSettings.autoGradeLabReports) {
        gradeSettings.autoGradeLabReports.onchange = () => {
            if (gradeSettings.autoGradeLabReports.checked) gradeSettings.grading.checked = true;
        };
        gradeSettings.grading.onchange = () => {
            if (!gradeSettings.grading.checked) gradeSettings.autoGradeLabReports.checked = false;
        };
    }
    const gradePresetForm = byId('grade-presets');
    const gradePresetFields = gradePresetForm.elements;
    const useGradePreset = byId('use-grade-preset');
    const assignmentGradeCategory = gradePresetForm.dataset.category;
    let courseGradePresets;

    function showGradePreset() {
        const preset = courseGradePresets.document[gradePresetFields.category.value];
        gradePresetFields.mode.value = preset?.mode ?? 'none';
        gradePresetFields.rubric.value = preset?.rubric ?? '';
        gradePresetFields.attemptFloor.checked = preset?.attemptFloor === true;
        const assignmentPreset = courseGradePresets.document[assignmentGradeCategory];
        useGradePreset.disabled = !assignmentPreset || (gradeSettings.grading.disabled && assignmentPreset.mode !== 'off');
    }

    gradePresetFields.category.onchange = () => {
        if (courseGradePresets) showGradePreset();
    };
    gradePresetForm.onsubmit = event => {
        event.preventDefault();
        if (!courseGradePresets) return;
        const request = {
            revision: courseGradePresets.revision,
            category: Number(gradePresetFields.category.value),
            mode: gradePresetFields.mode.value,
            rubric: gradePresetFields.rubric.value,
            attemptFloor: gradePresetFields.attemptFloor.checked
        };
        run('Saving course preset…', async () => {
            const {gradePresets} = await api('saveGradePreset', request);
            courseGradePresets = gradePresets;
            showGradePreset();
            return 'Course preset saved.';
        }, 'grade-preset-message');
    };
    useGradePreset.onclick = () => {
        const preset = courseGradePresets.document[assignmentGradeCategory];
        gradeSettings.grading.checked = preset.mode !== 'off';
        gradeSettings.autoGradeLabReports.checked = preset.mode === 'automatic' && useGradePreset.dataset.auto === '1';
        gradeSettings.attemptFloor.checked = preset.attemptFloor;
        if (preset.rubric !== '') gradeSettings.rubric.value = preset.rubric;
        message('Preset loaded into AI settings. Review it and save to apply it to this assignment.', false, 'grade-preset-message');
        gradeSettings.grading.focus();
    };
    byId('settings').onsubmit = event => {
        event.preventDefault();
        const form = new FormData(event.target);
        run('Saving AI settings…', async () => {
            const request = {revision: state.settingsRev, hints: form.get('hints'), grading: form.has('grading'),
                attemptFloor: form.has('attemptFloor'), rubric: form.get('rubric'), hintNotes: form.get('hintNotes'),
                gradingExamples: form.get('gradingExamples')};
            if (event.target.elements.autoGradeLabReports) {
                request.autoGradeLabReports = form.has('autoGradeLabReports');
            }
            if (state.rubricEditors !== null) request.rubricOverrides = readRubricOverrides();
            const {saved} = await api('settings', request);
            state.settingsRev = saved.revision;
            state.gradeRevision = saved.revision;
            state.gradingEnabled = saved.document.grading;
            if (event.target.elements.autoGradeLabReports) {
                event.target.elements.autoGradeLabReports.checked = saved.document.autoGradeLabReports === true;
            }
            state.rubricOverrides = saved.document.rubricOverrides;
            event.target.elements.rubric.value = saved.document.rubric;
            for (const {qid, rubric, partEditors, checklist, partChecklists} of state.rubricEditors ?? []) {
                const stored = state.rubricOverrides[qid];
                rubric.value = stored?.rubric ?? '';
                for (const [part, input] of partEditors) input.value = stored?.parts?.[part] ?? '';
                if (checklist) checklist.value = stored?.checklist ?? '';
                for (const [part, input] of partChecklists) input.value = stored?.partChecklists?.[part] ?? '';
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
    let draftLoaded = false;
    byId('reload').onclick = () => location.reload();
    run('Loading assessment studio…', async () => {
        const {draft, worksheet, settings, courseBooks, coursePdfs, usage, gradePresets} = await api('load');
        if (!Number.isInteger(draft?.revision) || (draft.document!==null && !Array.isArray(draft.document?.questions))) {
            throw new Error('Couldn’t open the draft.');
        }
        counter.update(usage);
        state.courseBooks = courseBooks;
        state.coursePdfs = coursePdfs;
        showCourseBooks();
        if (draft.document) state.draft = draft.document;
        // Keep imported review warnings and activity comparisons visible together.
        byId('show-all').checked = state.draft.questions.some(q=>q.worksheetImport || isActivity(q));
        state.draftRev = draft.revision;
        session.reset();
        worksheets.restore(worksheet);
        state.settingsRev = settings.revision;
        state.gradeRevision = settings.revision;
        state.gradingEnabled = settings.document.grading;
        state.rubricOverrides = settings.document.rubricOverrides;
        const form = byId('settings').elements;
        form.hints.value = settings.document.hints;
        form.grading.checked = settings.document.grading;
        if (form.autoGradeLabReports) {
            form.autoGradeLabReports.checked = settings.document.autoGradeLabReports === true;
        }
        form.attemptFloor.checked = settings.document.attemptFloor;
        form.gradingExamples.value = settings.document.gradingExamples;
        form.rubric.value = settings.document.rubric;
        form.hintNotes.value = settings.document.hintNotes;
        courseGradePresets = gradePresets;
        gradePresetFields.category.value = assignmentGradeCategory;
        if (gradePresetFields.category.selectedIndex < 0) gradePresetFields.category.selectedIndex = 0;
        showGradePreset();
        gradePresetForm.querySelector('[type="submit"]').disabled = false;
        renderDraft();
        draftLoaded = true;
        updateGradeProgress();
        if (!byId('ai').hidden && state.gradingEnabled) await loadGradeItems();
        if (openGradeReview && window.location.hash === '#studio-grade-review') byId('grade-review').scrollIntoView();
    }).then(() => {
        // A failed load must never turn into an editable, untracked empty draft.
        if (!draftLoaded) byId('draft').dataset.unavailable = 'true';
        byId('load-issue').hidden = draftLoaded;
    });
})();
