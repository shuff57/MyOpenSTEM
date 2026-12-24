import {practiceOption} from './stemstudio-worksheet-practice.js?v=1';
import {needsReview,awaitsApproval,sharedBlank,questionReference,pageReference,tableCellNeedsKey,promptBlanks,worksheetQuestionText} from './stemstudio-review.js?v=42';
import {suggestedTableMarker,worksheetRow,tableModes,cellSuggestion} from './stemstudio-cell-grading.js?v=13';
import {missingPrintedNames} from './stemstudio-printed-names.js?v=1';
import {labelContextProblems} from './stemstudio-label-context.js?v=11';
import {decayConflict} from './stemstudio-elements.js?v=1';
import {pinHundredths} from './stemstudio-pins.js?v=8';
import {figureScope,sourceFigureIssue,activities,noDiagram} from './stemstudio-figure-context.js?v=5';
import {specimenParts,specimenStarterConflict,validTargets,validShare,incompatibleShares} from './stemstudio-specimen.js?v=12';
import {plotProblem} from './stemstudio-plot-grading.js?v=1';
import {checkSourcePoints,pointProblem} from './stemstudio-credits.js?v=1';
import {flowerQuestionIssue} from './stemstudio-flower-sheet.js?v=1';

// A map of the teacher's current settings. No question text, key, suggested
// answer, warning or source filename is copied into the map or its controls.
// Check and preview still owns compilation and native scoring checks.
const hasValue = value => Number.isFinite(value) || (typeof value==='string' &&
    !['','null','[blank]','___','[]','{}','[[]]'].includes(value.trim().toLowerCase()));
const required = {number:'number',string:'blankanswer',numfunc:'expression',chemeqn:'equation',plot:'coordinates'};
const count = (n,name) => n+' '+name+(n===1?'':'s');
const hasReference = value => hasValue(value) && !noDiagram(value);
export const missingSourceFigure=item=>!!sourceFigureIssue(item);
const decimal = text => /^[-+−]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(text.trim());
// Explicit cell rules validate every alternative independently. Keep the
// answer text itself out of the report, including when it is invalid.
const validCellKey = (text,rule) => typeof text==='string' && !!text.trim() &&
    [...text.trim()].length<=120 && !/\*or\*/i.test(text) && (rule!=='number' || decimal(text));

// This is a local preview of the prose branch of stemStudioTableCellKind.
// Never use it for scoring. Context-dependent cells await the engine check.
export function tableGradingMode(cell) {
    if (cell?.grading==='written') return 'manual';
    if (cell?.grading==='text' || cell?.grading==='number') return 'automatic';
    if (cell?.options?.length) return 'automatic';
    if (typeof cell?.answer!=='string' || !hasValue(cell.answer)) return 'unknown';
    const value=cell.answer.trim();
    if (/^[-+−]?(?:\d+(?:\.\d+)?|\.\d+)(?:\s*[a-zA-Z°%µμ\/·³²^ .]{1,12})?$/.test(value)) return 'automatic';
    if (/^[a-zA-Z]{1,3}\s*=\s*[a-zA-Z]{1,3}\s*[/×x*÷·]\s*[a-zA-Z]{1,3}$/.test(value)) return 'automatic';
    const shownWork=/\d\s*[-−+×*\/÷=]\s*\d/.test(value) && !/[A-Z][a-z]?\d*[+-]$/.test(value);
    const words=value.split(/\s+/).length;
    if (!shownWork && words<4 && !(words===3 && /[.,:]/.test(value))) return 'automatic';
    if (/\b(?:isotopes?|nuclides?|nuclear|symbol|notation)\b/i.test(cell.header || '') ||
        /[₀-₉⁺⁻]/.test(value)) return 'unknown';
    return 'manual';
}

function keyField(item) {
    const {type}=item;
    if (type==='number' && item.variants) {
        const rows=String(item.variants).trim().split(/\r?\n/);
        const complete=rows.length>1 && rows.every(row=>hasValue(row.split(',')[1]));
        return {field:'variants', missing:!complete};
    }
    if (Object.hasOwn(required,type)) return {field:required[type],missing:!hasValue(item[required[type]])};
    if (type==='choices' || type==='multans') {
        const keys=type==='choices'?['correct']:['correct','correct2','correct3','correct4','correct5','correct6'];
        const missing=keys.filter(key=>hasValue(item[key])).length<(type==='choices'?1:2);
        if (missing) return {field:keys.find(key=>!hasValue(item[key])),missing};
        const wrong=type==='choices'?3:6;
        if (!Array.from({length:wrong},(_,i)=>item['wrong'+(i+1)]).some(hasValue))
            return {field:'wrong1',issue:'Add a distractor'};
        return {field:keys.find(key=>hasValue(item[key]))};
    }
    // stemStudioCompilePart casts scalar settings to strings before validation.
    const value=key=>item[key]===true?'1':typeof item[key]==='string' || Number.isFinite(item[key])?
        String(item[key]).trim():'';
    if (type==='matching') {
        // A sparse worksheet can use slots 2 and 4. Preserve the editor's
        // slot numbers when the compiler packs them into two selects.
        const slots=[1,2,3,4];
        const active=slots.filter(i=>value('item'+i) || value('match'+i));
        while (active.length<2) active.push(slots.find(i=>!active.includes(i)));
        const used={item:new Set(),match:new Set()};
        return {pairs:active.sort().map(pair=>{
            const issues=[];
            let missing;
            for (const side of ['item','match']) {
                const field=side+pair, text=value(field);
                if (!hasValue(text) || /^(?:\?+|_{2,})$/.test(text)) missing ||= field;
                else if ([...text].length>250) issues.push({field,label:'Shorten '+side+' to 250 characters'});
                else if (used[side].has(text)) issues.push({field,label:'Use a distinct '+side});
                else used[side].add(text);
            }
            return {pair,field:missing || 'match'+pair,missing:!!missing,issues};
        })};
    }
    if (type==='trig') {
        const axes=['gradebounds','gradeaxes'].filter(key=>value(key)==='1');
        const missing=['wave','amplitude','midline'].find(key=>!hasValue(value(key)));
        if (missing) return {field:missing,missing:true,axes};
        if (!['sin','cos'].includes(value('wave'))) return {field:'wave',issue:'Choose sin or cos',axes};
        if (!/^\+?[1-5]$/.test(value('amplitude')))
            return {field:'amplitude',issue:'Use a whole number from 1 to 5',axes};
        if (!/^[+-]?[0-5]$/.test(value('midline')))
            return {field:'midline',issue:'Use an integer from −5 to 5',axes};
        return {field:'wave',axes};
    }
    if (specimenParts(type)) {
        if (!validTargets(item)) return {field:'targets',missing:true};
        if (incompatibleShares(item) || (item.partWeights && !Object.values(item.partWeights).every(validShare)))
            return {field:'shares',issue:'Check grading shares'};
        return {field:'targets'};
    }
    if (activities.includes(type)) return {field:'prompt'};
    return null;
}

// Field counts follow authored answer boxes. A table's given cells aren't
// responses, several targets can share one widget and best-of parts share a score.
export function worksheetQuestion(item,index,{editable=false,unavailable=false,labelIssue=null}={}) {
    const fields=[],issues=[];
    const practice=practiceOption(item);
    const issue=(kind,label,target)=>issues.push({kind,label,...target});
    const parts=item.type==='multipart' ? (item.parts || []) : [item];
    for (const {i,field} of missingPrintedNames(item)) {
        issue('key','Check accepted names',{field,approvalHold:true,
            ...(item.type==='multipart'?{part:i,name:'Part '+(i+1)}:{})});
    }
    const credit=pointProblem(item);
    if (credit) issue('structure',credit.label,{...credit,approvalHold:true});
    else if (checkSourcePoints(item)) issue('structure','Check printed points',{field:'points'});
    let figure='';
    if (item.removedBookFigure || item.diagram?.bookReview)
        issue('figure',item.removedBookFigure?'Check the missing textbook figure':'Check the changed figure and answers',
            {field:'bookReview',approvalHold:true});
    if (specimenStarterConflict(item))
        issue('prompt','Match the 3D starter prompt to the answer key',{field:'prompt',approvalHold:true});
    else if (Object.hasOwn(item,'figureAnswerReview'))
        issue('figure',item.diagram || item.figure?'Check the changed figure and answers':'Check the answers after removing the figure',
            {field:'figureAnswers',approvalHold:true});
    if (item.diagram) {
        figure=practice?.enabled && practice.line?'Interactive line':editable ? (item.diagram.pdfObjects?'Check PDF drawing':'Editable drawing') :
            item.diagram.markup?'Annotated image':'Static image';
        if (!item.diagram.id || unavailable) {
            figure='Image unavailable';
            issue('figure','Check image',{field:'figure'});
        }
        if (!item.diagram.alt?.trim()) issue('description','Add image description',{field:'description'});
        const flower=flowerQuestionIssue(item);
        if (flower) issue('figure',flower.label,{...flower,approvalHold:true});
        const occupied=new Map();
        parts.forEach(({pin},part)=>{
            if (!pin) return;
            const x=pinHundredths(pin.x), y=pinHundredths(pin.y);
            if (x===null || y===null) return;
            const anchor=x+','+y;
            if (occupied.has(anchor)) {
                issue('figure','Move this answer pin away from part '+occupied.get(anchor),
                    {field:'pin',part,name:'Part '+(part+1)});
            } else occupied.set(anchor,part+1);
        });
    } else if (item.figure) figure='Static image';
    else if (activities.includes(item.type)) figure='Interactive figure';
    else if (labelIssue==='figure' || parts.some(p=>p.pin) || missingSourceFigure(item)) {
        figure='Missing figure';
        const blocked=sourceFigureIssue(item)==='required';
        issue('figure',labelIssue==='figure'?'Attach the labeled drawing':blocked?'Restore the required figure':'Add figure',
            blocked?{field:'figure',approvalHold:true}:{field:'figure'});
    }
    if (labelIssue==='prompt') issue('prompt','Put the label number in the student prompt',{field:'prompt'});
    if (labelIssue?.part!==undefined) issue('prompt',
        'Check the printed label repeated in parts '+(labelIssue.first+1)+' and '+(labelIssue.part+1),{field:'prompt',part:labelIssue.part});
    else if (labelIssue?.field) issue(labelIssue.field==='pin'?'figure':'prompt',
        'Check the position also used in question '+(labelIssue.other+1),{field:labelIssue.field});
    const dependency=questionReference(item);
    if (dependency) issue('prompt','Replace the reference to another question',{field:'prompt',...dependency});
    const page=!item.approved && pageReference(item);
    if (page) issue('prompt',page.local?'Check the referenced figure or data':'Check the reference to another page',{field:'prompt',...page,
        ...(page.part===undefined?{}:{name:'Part '+(page.part+1)})});
    const scope=figureScope(item);
    if (scope?.conflict) issue('figure','Include the answer pin for Part '+scope.conflict+' or remove it',
        {field:'figureScope',approvalHold:true});
    else if (scope?.owner && page?.local) issue('figure','Check which parts use this figure',{field:'figureScope'});
    const decay=decayConflict(item);
    if (decay) issue('structure','Check the atomic number and symbol',{...decay,approvalHold:true,
        name:decay.part===undefined?'Teacher reference':'Part '+(decay.part+1)});
    const orphan=sharedBlank(item);
    if (orphan?.merged) issue('prompt','Separate the printed blanks',{field:'prompt',start:orphan.start,length:orphan.length,
        ...(orphan.part===undefined?{}:{part:orphan.part,name:'Part '+(orphan.part+1)})});
    else if (orphan?.repair) issue('prompt','Check the link for '+orphan.name,
        {field:'prompt',start:orphan.start,length:orphan.length,approvalHold:true,
            ...(orphan.part===undefined?{}:{part:orphan.part,name:'Part '+(orphan.part+1)})});
    else if (orphan) issue('prompt',orphan.part===undefined?'Move shared blank into a part':
        'Resolve the blank before Part '+(orphan.part+1),{field:'prompt',approvalHold:true});
    if (item.type==='table') {
        const modes=tableModes(item);
        (item.table?.rows || []).forEach((row,r)=>{
            if (!r) return;
            const rowName=worksheetRow(item.table,r);
            row.forEach((cell,c)=>{
                if (typeof cell==='string') return;
                const answer=fields.length;
                const name=rowName+', column '+(c+1);
                const rule=cell?.grading;
                const written=rule==='written';
                const suggestion=!rule && !cell?.options?.length && cellSuggestion(modes,r,c);
                const mode=suggestion?.mode || tableGradingMode({...cell,header:item.table.rows[0][c]});
                // An explicit literal such as "null" can itself be the intended answer.
                const unconfirmed=suggestedTableMarker(item,cell);
                const missing=tableCellNeedsKey(item,cell);
                const target={name,answer,field:'answer'};
                const note=written?(typeof cell.answer==='string' && cell.answer.trim()?'Reference':'No reference'):
                    rule==='number'?'Number':rule==='text'?'Case-sensitive text':suggestion?.note || '';
                fields.push({...target,mode,missing,note,inferred:!suggestion && !rule && !cell?.options?.length && !missing});
                if (missing) issue('key',unconfirmed?'Check suggested key':'Add key',{...target,approvalHold:true});
                if (rule && (cell.options || (written && cell.accept?.length) ||
                    !['text','number','written'].includes(rule)) || rule!=='number' && cell?.tolerance!==undefined) {
                    issue('options','Check grading rule',{...target,field:'grading'});
                } else if (rule==='number' || rule==='text') {
                    if (!missing && !validCellKey(cell.answer,rule))
                        issue(rule==='number'?'number':'options',rule==='number'?'Check number':'Check text',target);
                    if (cell.accept && (!Array.isArray(cell.accept) || cell.accept.length>8 ||
                        cell.accept.some(text=>!validCellKey(text,rule))))
                        issue('options','Check alternatives',{...target,field:'accept'});
                    if (rule==='number') {
                        const tolerance=String(cell.tolerance??'').trim();
                        if (!/^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(tolerance) ||
                            !Number.isFinite(Number(tolerance)) || Number(tolerance)<0)
                            issue('tolerance','Check tolerance',{...target,field:'tolerance'});
                    }
                } else if (written && (typeof cell.answer!=='string' || [...cell.answer.trim()].length>120)) {
                    issue('options','Check reference',target);
                } else if (!missing && cell?.options && (!cell.options.includes(cell.answer.trim()) || cell.options.length<2 ||
                    cell.options.length>6 || new Set(cell.options).size!==cell.options.length)) {
                    issue('options','Check choices',{...target,field:'options'});
                }
            });
        });
        if (!fields.length) issue('structure','Add an answer cell',{field:'table'});
    } else {
        if (item.type==='multipart' && parts.length<2 && credit?.field!=='parts') issue('structure','Add a part',{field:'parts'});
        parts.forEach((part,i)=>{
            const location=item.type==='multipart'?{part:i,name:'Part '+(i+1)}:{name:''};
            if (part.type!=='trig') {
                if (!part.prompt?.trim()) issue('prompt','Add prompt',{...location,field:'prompt'});
                else if (part.type==='string' && !(orphan?.merged && orphan.part===location.part) &&
                        (item.worksheetImport ? [...promptBlanks(worksheetQuestionText(part.prompt))].filter(s=>s.length===3).length :
                            part.prompt.match(/(?<!_)___(?!_)/g)?.length)!==1)
                    issue('prompt','Use one ___',{...location,field:'prompt'});
                else if (part.type==='number' && item.type==='multipart' && part.variants)
                    issue('structure','Move pairs to a separate question',{...location,field:'variants'});
                else if (part.type==='number' && part.variants && !part.prompt.includes('{{value}}'))
                    issue('prompt','Add {{value}}',{...location,field:'prompt'});
                else if (part.type==='number' && !part.variants && part.prompt.includes('{{value}}'))
                    issue('prompt',item.type==='multipart'?'Use a fixed value':'Replace {{value}} or add pairs',{...location,field:'prompt'});
            }
            if (practice?.enabled && practice.line) {
                fields.push({...location,mode:'automatic',field:practice.key,note:'Two points · '+practice.versions.count+' versions'});
                return;
            }
            if (part.type==='essay') {
                const shared=!hasValue(part.rubric) && !hasReference(part.referenceKey) && hasReference(item.referenceKey);
                const note=hasValue(part.rubric)?'Rubric':hasReference(part.referenceKey)?'Reference':
                    shared?'Shared reference':'No reference or rubric';
                fields.push({...location,shared,mode:'manual',field:hasValue(part.rubric)?'rubric':'referenceKey',note});
                return;
            }
            const key=keyField(part);
            if (!key) {
                issue('structure','Check response type',{...location,field:'prompt'});
                fields.push({...location,mode:'unknown',field:'prompt'});
                return;
            }
            if (key.pairs) {
                for (const {pair,field,missing,issues} of key.pairs) {
                    const name=location.name?location.name+', pair '+pair:'Pair '+pair;
                    const target={...location,name,pair,field};
                    fields.push({...target,mode:'automatic',missing});
                    if (missing) issue('key',field.startsWith('item')?'Add item':'Add match',target);
                    for (const problem of issues) issue('options',problem.label,{...target,field:problem.field});
                }
                return;
            }
            const target={...location,field:key.field};
            if (key.axes) {
                if (item.type==='multipart') {
                    issue('structure','Move graph to a separate question',target);
                    fields.push({...target,mode:'unknown'});
                    return;
                }
                // Native axis choices precede the drawing, in bounds/spacing order.
                for (const field of key.axes) {
                    const setting=field==='gradebounds'?'bounds':'spacing';
                    for (const axis of ['Horizontal','Vertical'])
                        fields.push({mode:'automatic',name:axis+' '+setting,field});
                }
                target.name='Drawing';
            }
            if (practice?.enabled && !key.missing) {
                target.field=practice.key;
                target.note=practice.versions.count+' versions';
            }
            fields.push({...target,mode:'automatic',missing:!!key.missing});
            const plot=plotProblem(part);
            if (plot) issue('structure','Check plot grading',{...target,field:plot,approvalHold:true});
            else if (key.missing) issue('key',key.field==='targets'?'Choose correct structures':'Add key',target);
            else if (key.issue) issue('options',key.issue,target);
        });
    }
    const pending=labelIssue || orphan || decay || needsReview(item) || awaitsApproval(item);
    if (pending) issue('review','Review question',{field:'prompt',...(labelIssue?{labelHold:true}:{})});
    return {index, page:Number.isInteger(item.sourcePage)?item.sourcePage:null,
        status:pending?'Needs review':item.verified && !item.worksheetImport?'Automatically approved':'Teacher approved',
        figure,fields,issues,required:Number.isInteger(item.bestOf)?item.bestOf:null,
        automatic:fields.filter(f=>f.mode==='automatic').length,manual:fields.filter(f=>f.mode==='manual').length,
        unknown:fields.filter(f=>f.mode==='unknown').length};
}

const totals = (rows,overview=false) => {
    const sum = key => rows.reduce((n,row)=>n+row[key],0);
    const issues=rows.flatMap(row=>row.issues);
    const flags=kind=>issues.filter(issue=>issue.kind===kind).length;
    const inferred=rows.some(row=>row.fields.some(field=>field.inferred && field.mode!=='unknown'));
    const unknown=rows.reduce((n,row)=>n+row.fields.filter(f=>f.mode==='unknown' && !f.missing).length,0);
    const settings=issues.filter(issue=>['number','tolerance','options','structure'].includes(issue.kind)).length;
    return [inferred && 'Estimated',sum('automatic')+' automatic',sum('manual')+' manual',unknown && unknown+' to classify',
        flags('key') && count(flags('key'),'missing key'),flags('prompt') && count(flags('prompt'),'prompt')+' to check',
        overview && flags('figure') && count(flags('figure'),'figure')+' to check',
        flags('description') && count(flags('description'),'image description')+' needed',
        settings && count(settings,'setting')+' to check'].filter(Boolean).join(' · ');
};
const location = target => target.name ? target.name+' · ' : '';
const modes = {automatic:'Automatic',manual:'Manual',unknown:'Check type'};
const fieldLabel = field => [modes[field.mode]+(field.inferred && field.mode!=='unknown'?' (estimated)':''),
    field.note].filter(Boolean).join(' · ');
const filters = {
    all:['All imports'],
    pending:['Needs review',['review']],
    key:['Missing keys',['key']],
    prompt:['Check prompts',['prompt']],
    figure:['Check figures',['figure','description']],
    settings:['Check settings',['number','tolerance','options','structure']],
    automatic:['Automatic grading'],
    manual:['Manual grading']
};

export function worksheetReview({byId,state,node,button}) {
    const cards=byId('draft-questions');
    const panel=node('details');
    panel.id='studio-worksheet-review';
    panel.hidden=true;
    const summary=node('summary',null,panel);
    const title=node('strong','',summary);
    const stats=node('span','',summary);
    const tools=node('div',null,panel);
    const select=node('select',null,tools);
    select.setAttribute('aria-label','Show imported questions');
    for (const [value,[name]] of Object.entries(filters)) node('option',name,select).value=value;
    const start=button('Review first issue',tools,()=>jump(queue[0]));
    node('p','Counts show how each field is graded. Table estimates use the current answers. Run Check and preview to test the draft.',panel);
    node('p','While reviewing a question, press Ctrl+Enter or ⌘+Enter to reach the review controls. From there, press Escape to resume editing.',panel);
    const list=node('div',null,panel);
    list.className='worksheet-review-list';
    const empty=node('p','No matching questions. Choose another group.',panel);
    empty.setAttribute('role','status');
    // Keep navigation outside question fieldsets. A click in a nested part
    // can otherwise be treated as a teacher edit and revoke source approval.
    const bar=node('div');
    bar.id='studio-worksheet-navigation';
    bar.setAttribute('role','group');
    bar.setAttribute('aria-label','Worksheet review navigation');
    bar.hidden=true;
    bar.setAttribute('aria-keyshortcuts','Control+Enter Meta+Enter');
    const info=node('span',null,bar);
    const position=node('strong',null,info);
    position.setAttribute('role','status');
    node('small','Ctrl+Enter or ⌘+Enter for controls',info);
    const back=button('Back to list',bar,()=>leave(true));
    const next=button('Next issue',bar,()=>jump(following()));
    byId('review-tools').after(panel,bar);

    let rows=[],queue=[],current=null;
    const selectedField=new WeakMap();
    let frame;
    function refreshImages() {
        frame ||= requestAnimationFrame(()=>{ frame=null; refresh(); });
    }
    const observer=new MutationObserver(refreshImages);
    const questions=()=>state.draft.questions;
    const label=row=>'Question '+(row.index+1);
    function leave(restore) {
        const selected=current?.question;
        current=null;
        bar.hidden=true;
        if (!restore) return;
        panel.open=true;
        const target=rows.find(row=>row.question===selected)?.element;
        const control=target && !target.hidden ? target.querySelector('summary') : select;
        control.focus({preventScroll:true});
        control.scrollIntoView({block:'center'});
    }
    function sameIssue(target) {
        return target.kind===current.target.kind && target.part===current.target.part &&
            target.answer===current.target.answer && target.field===current.target.field;
    }
    function following() {
        if (!current || !queue.length) return queue[0];
        const index=questions().indexOf(current.question);
        const here=queue.findIndex(entry=>entry.row.index===index && sameIssue(entry.target));
        if (here>=0) return queue.length>1 ? queue[(here+1)%queue.length] : null;
        // Continue past a key that disappeared from the list while typing.
        const offset=target=>target.answer ?? target.part ?? (target.kind==='review'?Infinity:-1);
        return queue.find(entry=>entry.row.index>index ||
            (entry.row.index===index && offset(entry.target)>=offset(current.target))) || queue[0];
    }
    function updateBar() {
        if (!current) return;
        const index=questions().indexOf(current.question);
        if (index<0) return leave(false);
        const row=rows.find(value=>value.index===index);
        if (!row || current.type!==current.question.type) return leave(false);
        const {target,question}=current;
        // Keep an open review attached to the same part through moves. A
        // deleted cell or a converted question must never retarget a stale jump.
        if (current.part) {
            const part=question.parts?.indexOf(current.part);
            if (question.type!=='multipart' || !(part>=0)) return leave(false);
            target.part=part;
            target.name='Part '+(part+1)+(target.pair?', pair '+target.pair:'');
        }
        if (current.cell && tableCell(question,target.answer)!==current.cell) return leave(false);
        const issue=target.kind && row.issues.find(sameIssue);
        const changed=target.kind && !issue;
        const field=target.mode && row.fields.find(f=>f.part===target.part && f.answer===target.answer &&
            (target.answer!==undefined || f.field===target.field));
        const text='Q'+(index+1)+' · '+location(target)+(changed?'Updated':field?fieldLabel(field):issue?.label || target.label);
        if (position.textContent!==text) position.textContent=text;
        const finished=!following();
        if (next.disabled!==finished) next.disabled=finished;
        bar.hidden=false;
    }
    function tableCell(question,answer) {
        if (question.type!=='table' || answer===undefined) return;
        return question.table.rows.slice(1).flat().filter(cell=>typeof cell!=='string')[answer];
    }
    function jump(entry) {
        if (!entry) return;
        const {row,target}=entry;
        const {index,question}=row;
        if (questions()[index]!==question || !row.element.isConnected) return;
        const card=cards.children[index];
        // Use the outline's normal reveal path, including its filter reset.
        if (card?.hidden) byId('order').querySelectorAll('button')[index]?.click();
        if (!card || card.hidden) return;
        const part=target.part===undefined || target.shared ? card:card.querySelector('.studio-parts')?.children[target.part];
        if (!part) return;
        let focus=part.querySelector('[data-review-field="'+target.field+'"]');
        if (target.answer!==undefined) {
            const table=card.querySelector('.studio-table-editor');
            table?.studioReviewAnswer?.(target.answer);
            focus=table?.querySelector('.studio-cell-review [data-review-field="'+target.field+'"]');
        } else if (target.field==='pin') {
            // Select the affected part without editing the answer or firing
            // a worksheet change. Its marker may be hidden by another pin.
            const controls=card.querySelector('.studio-art .studio-pin-fields');
            const choice=controls?.querySelector('select');
            const index=target.part??0;
            if (choice?.querySelector('option[value="'+index+'"]')) {
                choice.value=String(index);
                choice.dispatchEvent(new Event('change'));
                focus=controls.querySelector('input[type=number]') || choice;
            }
        } else if (target.field==='shares') focus=part.querySelector('[data-review-field="shares"][aria-invalid=true]') || focus;
        else if (target.field==='description') focus=card.querySelector('.studio-art > label > input');
        else if (target.field==='drawing') focus=card.querySelector('[data-vector-edit],[data-textbook-edit]') ||
            card.querySelector('.studio-specimen > summary,.studio-art > details:not([hidden]) > summary') ||
            card.querySelector('[data-review-field="targets"],[data-review-field="shares"]') ||
            card.querySelector('.studio-art > label > input,[data-review-field="figure"]');
        else if (target.field==='parts') focus=card.querySelector('.studio-parts + button');
        // The first printed column uses a row header. On a one-column
        // table the only td button is Remove row, even when it is enabled.
        else if (target.field==='table')
            focus=card.querySelector('.studio-table-editor table')?.rows[1]?.cells[0]?.querySelector('button');
        else if (target.field==='approval') focus=card.querySelector('.studio-review input[type=checkbox]');
        else if (target.field==='referenceKey' && !focus) focus=part.querySelector('[data-review-field="rubric"]');
        focus ||= part.querySelector('[data-review-field="prompt"]');
        if (!focus || focus.disabled) return;
        const details=focus.closest('details');
        if (details && focus.tagName!=='SUMMARY') details.open=true;
        current={question,type:question.type,target:{...target},part:question.parts?.[target.part],
            cell:tableCell(question,target.answer),returnTarget:focus};
        updateBar();
        focus.focus({preventScroll:true});
        if (target.start!==undefined && focus.setSelectionRange)
            focus.setSelectionRange(target.start,target.start+target.length);
        focus.scrollIntoView({block:'center',inline:'nearest'});
    }
    function renderActions(row) {
        const actions=node('div',null,row.element);
        const action=(target,text=location(target)+target.label)=>{
            const control=button(text,actions,()=>jump({row,target}));
            control.setAttribute('aria-label',label(row)+' · '+text);
        };
        action({label:'Review question',field:'prompt'});
        if (row.issues.some(issue=>issue.kind==='review') && !row.issues.some(issue=>issue.start!==undefined || issue.labelHold || issue.approvalHold))
            action({label:'Go to approval',field:'approval'});
        if (row.figure && !row.issues.some(issue=>issue.kind==='figure')) action({label:row.figure,field:'drawing'});
        const targets=row.issues.filter(issue=>issue.kind!=='review');
        for (const field of row.fields) {
            if (field.missing) continue;
            targets.push({...field,label:fieldLabel(field)});
        }
        if (targets.length<=8) return targets.forEach(target=>action(target));
        // An 80-cell table should never place 80 buttons in the tab order.
        const field=node('select',null,actions);
        field.setAttribute('aria-label','Choose a field in '+label(row));
        targets.forEach((target,i)=>node('option',location(target)+target.label,field).value=String(i));
        const previous=selectedField.get(row.question);
        const selected=targets.findIndex(target=>target.answer===previous?.answer &&
            target.part===previous?.part && target.field===previous?.field);
        field.selectedIndex=Math.max(0,selected);
        field.onchange=()=>selectedField.set(row.question,targets[field.selectedIndex]);
        const go=button('Go to field',actions,()=>{
            field.onchange();
            jump({row,target:targets[field.selectedIndex]});
        });
        go.setAttribute('aria-label','Go to field in '+label(row));
    }
    function renderRow(row,old) {
        // A drawing can load between a summary click and the browser's
        // asynchronous toggle event. Keep the actual details and summary,
        // including their live open state and in-progress key activation.
        const details=old?.element || node('details');
        row.element=details;
        const head=details.firstElementChild || node('summary',null,details);
        const focused=details.contains(document.activeElement) && document.activeElement!==head &&
            document.activeElement.getAttribute('aria-label');
        head.replaceChildren();
        details.children[1]?.remove();
        node('strong',[label(row),row.page && 'Page '+row.page,row.status].filter(Boolean).join(' · '),head);
        node('span',[totals([row]),row.required && row.required+' correct for full credit',row.figure].filter(Boolean).join(' · '),head);
        function update() {
            if (details.open && details.childElementCount===1) renderActions(row);
        }
        details.ontoggle=update;
        update();
        if (focused) {
            const control=Array.from(details.querySelectorAll('[aria-label]')).find(c=>c.getAttribute('aria-label')===focused);
            (control || head).focus({preventScroll:true});
        }
        return details;
    }
    function filter() {
        const kinds=filters[select.value][1];
        queue=[];
        for (const row of rows) {
            const issues=kinds ? row.issues.filter(issue=>kinds.includes(issue.kind)) : row.issues;
            row.element.hidden=kinds ? !issues.length : select.value!=='all' && !row[select.value];
            if (!row.element.hidden) for (const target of issues) queue.push({row,target});
        }
        start.hidden=!queue.length;
        empty.hidden=rows.some(row=>!row.element.hidden);
        updateBar();
    }
    select.onchange=filter;
    // Parameter and illustration controls arrive asynchronously. Derive
    // editability from the controls that actually loaded on this installation.
    function refresh() {
        observer.disconnect();
        const prior=rows;
        const previous=new Map(rows.map(row=>[row.question,row]));
        rows=[];
        const items=state.draft.published ? [] : questions();
        const contexts=labelContextProblems(items);
        items.forEach((question,index)=>{
            if (!question.worksheetImport) return;
            const art=question.diagram && cards.children[index]?.querySelector('.studio-art');
            const controls=art?.querySelector('details');
            if (controls) observer.observe(controls,{childList:true});
            const image=art?.querySelector('.studio-board img');
            const result=worksheetQuestion(question,index,{
                labelIssue:contexts.get(index),
                editable:!!controls?.querySelector('.studio-edit-controls') ||
                    !!cards.children[index]?.querySelector('[data-vector-edit], [data-textbook-edit]'),
                unavailable:!!image?.complete && !image.naturalWidth
            });
            const signature=JSON.stringify(result);
            const old=previous.get(question);
            const row=old?.signature===signature ? old : {...result,question,signature};
            if (!row.element) renderRow(row,old);
            rows.push(row);
        });
        // If no row's visible state changed, preserve the existing controls
        // and scroll position. A removed or moved part may still end a jump.
        if (prior.length===rows.length && rows.every((row,i)=>row===prior[i])) return updateBar();
        panel.hidden=!rows.length;
        if (!rows.length) {
            panel.open=false;
            select.value='all';
            list.replaceChildren();
            queue=[];
            return leave(false);
        }
        title.textContent='Worksheet review · '+count(rows.length,'question');
        stats.textContent=totals(rows,true);
        // Reuse rows and their open state during edits and background image loads.
        rows.forEach((row,i)=>{
            if (list.children[i]!==row.element) list.insertBefore(row.element,list.children[i] || null);
        });
        while (list.childElementCount>rows.length) list.lastElementChild.remove();
        filter();
    }
    const imageReady=event=>{
        if (event.target.matches?.('.studio-art > .studio-board > img')) refreshImages();
    };
    const onCurrentCard=target=>cards.children[questions().indexOf(current?.question)]?.contains(target);
    // A normal Tab eventually enters a different question and dismisses
    // the toolbar. Give the current card a direct route without trapping
    // Tab or handling Escape in an answer field or a dialog.
    cards.addEventListener('keydown',event=>{
        if (event.key!=='Enter' || (!event.ctrlKey && !event.metaKey) || event.shiftKey || event.altKey ||
            event.defaultPrevented || event.isComposing || !current || !onCurrentCard(event.target) ||
            event.target.closest('dialog,[role=dialog],[role=combobox],[aria-autocomplete],input[list]')) return;
        event.preventDefault();
        current.returnTarget=event.target;
        const control=next.disabled?back:next;
        control.focus({preventScroll:true});
        const rect=control.getBoundingClientRect();
        if (rect.top<0 || rect.bottom>innerHeight) control.scrollIntoView({block:'center'});
    });
    bar.addEventListener('keydown',event=>{
        const field=current?.returnTarget;
        if (event.key!=='Escape' || event.defaultPrevented || event.isComposing || !field ||
            !onCurrentCard(field) || field.disabled) return;
        event.preventDefault();
        field.focus({preventScroll:true});
        field.scrollIntoView({block:'center',inline:'nearest'});
    });
    // A touch tap can synthesize mousedown -> focusin -> mouseup. Collapsing
    // the sticky bar on focusin moves the button out from under the finger.
    // Keep it in place through release, including for a long press or drag.
    let press=null;
    cards.addEventListener('mousedown',event=>{
        if (!current || event.button!==0 || onCurrentCard(event.target)) return;
        const controller=new AbortController();
        press={};
        const release=()=>{
            controller.abort();
            const previous=press.departing;
            press=null;
            if (previous) setTimeout(()=>{
                if (previous===current && !onCurrentCard(document.activeElement)) leave(false);
            },0);
        };
        for (const type of ['mouseup','mousedown','keydown','pointercancel','blur']) {
            window.addEventListener(type,release,{capture:type!=='blur',signal:controller.signal});
        }
    },true);
    cards.addEventListener('focusin',event=>{
        if (!current || onCurrentCard(event.target)) return;
        if (press) press.departing=current;
        else leave(false);
    });
    cards.addEventListener('load',imageReady,true);
    cards.addEventListener('error',imageReady,true);
    return refresh;
}
