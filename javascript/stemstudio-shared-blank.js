import {sharedBlank,promptBlanks,worksheetQuestionText} from './stemstudio-review.js?v=42';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';
import {partCents,partPointSummary,pointProblem} from './stemstudio-credits.js?v=1';
import {angleStatements,requestPartsTool,trailingPartsTool} from './stemstudio-request-parts.js?v=17';

// The original boxes describe specific printed responses. Only a permutation
// can retain every corresponding address. A new or removed response requires
// a fresh teacher check and must never inherit another part's layout.
export function reorderLayout(item,from,to) {
    const layout=item?.responseLayout;
    if (!layout) return;
    const fields=layout.fields;
    const valid=i=>Number.isInteger(i) && i>=0 && i<fields.length;
    if (!Array.isArray(fields) || fields.length!==item.parts?.length ||
        !Number.isInteger(layout.owner) || layout.owner<0 || layout.owner>fields.length ||
        !valid(from) || !valid(to)) {
        delete item.responseLayout;
        return;
    }
    [fields[from],fields[to]]=[fields[to],fields[from]];
    if (layout.owner===from+1) layout.owner=to+1;
    else if (layout.owner===to+1) layout.owner=from+1;
}

const existing=/^Response [A-Z]\. /;
let pointsPreviewId=0;
function nextName(item) {
    const broken=sharedBlank(item);
    if (broken?.name && !broken.duplicate) return broken.name;
    const used=[item.prompt,...item.parts.map(p=>p.prompt),
        ...(Array.isArray(item.sharedResponses)?item.sharedResponses:[])].join('\n').toLowerCase();
    return Array.from('ABCDEFGHIJKLMNOPQRSTUVWXYZ',letter=>'Response '+letter)
        .find(name=>!used.includes(name.toLowerCase()));
}
function choices(item) {
    const options={};
    if (nextName(item)) {
        const n=item.parts.length;
        if (!item.bestOf) {
            if (n<8 || n<12 && item.parts.every(p=>['string','essay'].includes(p.type)))
                options.essay='Add a written response';
            if (n<8) options.number='Add a number field';
            if (options.essay || (n<26 && item.diagram?.id && item.parts.every(p=>p.type==='string')))
                options.string='Add a text field';
        }
        item.parts.forEach((part,i)=>{
            if (!existing.test(part.prompt) && typeof part.prompt==='string' && part.prompt.trim())
                options['part'+i]='Link to Part '+(i+1);
        });
    }
    options.workspace='Mark as ungraded workspace';
    return options;
}

// Use a visible, stable name in both places. A teacher can sort parts without
// leaving a number in the stem pointing at a different response.
export function resolveBlank(item,action,allocation='preserve') {
    if (item.type!=='multipart') return;
    if (action?.startsWith('all-')) return resolveSet(item,action.slice(4),allocation);
    const blank=sharedBlank(item);
    if (!blank || blank.merged || blank.repair || !Array.isArray(item.parts) || !Object.hasOwn(choices(item),action)) return;
    const workspace=action==='workspace';
    const name=nextName(item);
    const replacement=workspace?'(ungraded workspace)':'('+name+')';
    const source=blank.part===undefined?item:item.parts[blank.part];
    const prompt=source.prompt.slice(0,blank.start)+replacement+source.prompt.slice(blank.start+blank.length);
    if (prompt.length>2000) throw Error('Shorten the prompt before linking this blank.');
    const result={prompt:item.prompt,parts:[...item.parts],index:blank.part??-1,added:false,points:item.points};
    if (blank.part===undefined) result.prompt=prompt;
    else result.parts[blank.part]={...source,prompt};
    if (workspace) return result;
    result.sharedResponses=[...new Set([...(Array.isArray(item.sharedResponses)?item.sharedResponses:[]),name])];
    if (action.startsWith('part')) {
        const index=Number(action.slice(4));
        const part=result.parts[index];
        const text=name+'. '+part.prompt;
        if (text.length>2000) throw Error('Shorten the prompt for Part '+(index+1)+' before linking it.');
        result.index=index;
        result.parts[index]={...part,prompt:text};
    } else {
        const part={type:action,points:1,prompt:name+'. Enter the missing value.'};
        if (action==='number') part.number='';
        if (action==='string') Object.assign(part,{prompt:name+'. ___',blankanswer:''});
        if (action==='essay') part.prompt=name+'. Write your response.';
        result.index=result.parts.length;
        result.added=true;
        result.parts.push(part);
        const total=Number(item.points),n=result.parts.length;
        if (!Number.isInteger(total) || total<1 || total>9998)
            throw Error('Enter a whole number of points for this question first.');
        if (allocation==='equal') {
            const base=Math.floor(total*100/n),extra=total*100-base*n;
            result.parts=result.parts.map((row,i)=>({...row,points:(base+(i<extra?1:0))/100}));
        } else {
            const used=item.parts.reduce((sum,p)=>sum+Math.round(Number(p.points)*100),0);
            const nextTotal=Math.max(total,Math.floor(used/100)+1);
            if (!Number.isSafeInteger(used) || used<0 || nextTotal>9998)
                throw Error('Check the existing part points or divide the current total evenly.');
            part.points=(nextTotal*100-used)/100;
            result.points=nextTotal;
        }
    }
    return result;
}

// Only new fields belong in a batch. A lost link, nested instruction or
// workspace decision still needs an individual choice. Simulate every step
// before offering the action so a capacity limit never gives a partial edit.
const types={essay:'written responses',number:'number fields',string:'text fields'};
function resolveSet(item,type,allocation) {
    if (!Object.hasOwn(types,type) || !Array.isArray(item.parts)) return;
    let draft=item,result;
    const excerpts=[];
    for (let blank=sharedBlank(draft);blank;blank=sharedBlank(draft)) {
        if (blank.name || blank.part!==undefined || draft.parts.length>=26) return;
        const {prompt}=draft,{start,length}=blank;
        result=resolveBlank(draft,type,'equal');
        if (!result?.added) return;
        excerpts.push({prompt,start,length,name:nextName(draft)});
        draft={...draft,...result};
    }
    if (excerpts.length<2) return;
    const index=item.parts.length;
    if (allocation==='preserve') {
        // Divide any unused credit among the new fields instead of giving
        // the entire remainder to the first one.
        const used=item.parts.reduce((sum,p)=>sum+Math.round(Number(p.points)*100),0);
        if (result.points*100-used<excerpts.length)
            result.points=Math.ceil(used/100)+excerpts.length;
        if (!Number.isSafeInteger(used) || used<0 || result.points>9998)
            throw Error('Check the existing part points or divide the current total evenly.');
        const cents=Math.round(result.points*100)-used;
        const base=Math.floor(cents/excerpts.length),extra=cents%excerpts.length;
        result.parts=result.parts.map((part,i)=>i<index?item.parts[i]:
            {...part,points:(base+(i-index<extra?1:0))/100});
    }
    return {...result,index,excerpts};
}

// An underline may already belong to a part, be an extra task or be
// workspace. Compare the printed locations with the existing prompts without
// suggesting a match from their order. Keep special layouts on their own path.
function reviewSlots(item,blank) {
    if (!blank || blank.name || blank.part!==undefined || blank.merged || item.type!=='multipart' ||
        !Array.isArray(item.parts) || item.parts.length>12 || Object.hasOwn(item,'bestOf') ||
        item.responseLayout || item.qid || item.pin || item.variants || pointProblem(item) ||
        item.parts.some(p=>p.pin || p.qid || p.variants || typeof p.prompt!=='string') ||
        worksheetQuestionText(item.prompt)!==item.prompt) return;
    const slots=[...promptBlanks(item.prompt)];
    if (slots.length>=2 && slots.length<=8 && slots[0].start===blank.start) return slots;
}

// Reuse the individual repairs. All decisions must still apply to exactly
// the same original blanks, without assigning a part twice or leaving a
// partial repair if another validation rule intervenes.
export function reviewSharedBlanks(item,actions) {
    const slots=reviewSlots(item,sharedBlank(item));
    if (!slots || !Array.isArray(actions) || actions.length!==slots.length) return;
    let draft=item,result,index=-1;
    for (const [i,action] of actions.entries()) {
        if (action!=='essay' && action!=='workspace' &&
            (typeof action!=='string' || !/^part\d+$/.test(action) ||
            Number(action.slice(4))>=item.parts.length || actions.indexOf(action)!==i)) return;
        const blank=sharedBlank(draft);
        if (!blank || blank.name || blank.part!==undefined ||
            blank.start!==slots[i].start+draft.prompt.length-item.prompt.length) return;
        result=resolveBlank(draft,action,'equal');
        if (!result) return;
        if (index<0) index=result.index;
        draft={...draft,...result};
    }
    if (sharedBlank(draft) || pointProblem(draft)) return;
    const added=draft.parts.length>item.parts.length;
    return {...result,sharedResponses:draft.sharedResponses,added,index:added?item.parts.length:index};
}

function highlight(target,{prompt,start,length},node) {
    const left=prompt.slice(0,start),right=prompt.slice(start+length);
    target.replaceChildren();
    node('span',(left.length>75?'…':'')+left.slice(-75),target);
    node('mark',prompt.slice(start,start+length),target);
    node('span',right.slice(0,75)+(right.length>75?'…':''),target);
}

// Reuse the shared-prompt links and point allocation. Never guess which
// printed space owns the old answer or copy it into every new field.
const scalarFields={number:['number','units','tolerance','sigfigs'],
    string:['blankanswer','blankalt1','blankalt2','casesensitive'],
    numfunc:['expression','variables','domainmin','domainmax']};
export function splitTypedBlanks(item,owner) {
    const blank=sharedBlank(item);
    if (!blank?.merged || blank.merged>26 || item.pin || item.qid || Object.hasOwn(item,'bestOf') ||
        item.variants || item.rubric || item.table) return;
    const nested=blank.part!==undefined;
    const source=nested?item.parts[blank.part]:item;
    if (source.parts || source.pin || source.sharedResponses || source.qid || source.variants ||
        source.prompt.includes('{{value}}') || source.rubric || source.table) return;
    const fields=nested?item.parts:[item];
    const limit=item.diagram?.id && fields.every(p=>p.type==='string')?26:
        fields.every(p=>p.type==='string' || p.type==='essay')?12:8;
    if (fields.length+blank.merged-1>limit) return;
    // Keep unrelated part weights and keys intact. Never repurpose a diagram
    // assigned to a single part, a linked response, or an optional score.
    if (nested && (pointProblem(item) || /_{2,}|\[blank\]/i.test(item.prompt) ||
        partCents(source.points)<blank.merged || item.responseLayout?.owner ||
        typeof item.prompt!=='string' || /Parts \d+–\d+/.test(item.prompt) ||
        /\bResponse [A-Z]\b/i.test(source.prompt) ||
        (item.sharedResponses!==undefined && !Array.isArray(item.sharedResponses)))) return;
    const reserved=nested?[item.prompt,...item.parts.map(p=>p.prompt),...(item.sharedResponses||[])]
        .join('\n').match(/\bResponse [A-Z]\b/ig)||[]:[];
    const result=resolveSet({...source,worksheetImport:true,type:'multipart',parts:[],diagram:item.diagram,
        sharedResponses:reserved,points:nested?1:item.points},source.type==='string'?'string':'number','equal');
    if (result?.parts.length!==blank.merged) return;
    if (source.type==='numfunc') {
        result.parts=result.parts.map(({points},i)=>({type:'numfunc',points,
            prompt:result.excerpts[i].name+'. Enter the missing expression.',expression:''}));
    }
    if (owner!==undefined) {
        const part=result.parts.find((_,i)=>result.excerpts[i].name===owner);
        if (!part) return;
        if (nested) Object.assign(part,{...source,prompt:part.prompt});
        else for (const key of scalarFields[source.type]) if (Object.hasOwn(source,key)) part[key]=source[key];
        result.index=part===result.parts[0]?1:0;
    }
    if (nested) {
        // Keep the given tied to this block of response markers. Ranges based
        // on part numbers would describe the wrong answers after reordering.
        const sentences=worksheetQuestionText(source.prompt).replace(/([.!?])\s+/gu,'$1\n');
        const local=angleStatements(sentences).length ?
            'Use these directions only for the responses marked here.\n'+result.prompt : result.prompt;
        result.prompt=[item.prompt,local].filter(Boolean).join('\n\n');
        if (result.prompt.length>2000) return;
        const cents=partCents(source.points);
        result.parts.forEach((row,i)=>{
            row.points=(Math.floor(cents/blank.merged)+(i<cents%blank.merged?1:0))/100;
        });
        const parts=item.parts.slice();
        parts.splice(blank.part,1,...result.parts);
        result.parts=parts;
        result.index+=blank.part;
        result.points=item.points;
        result.sharedResponses=[...(item.sharedResponses||[]),...result.excerpts.map(x=>x.name)];
    }
    return result;
}

// A worksheet may ask about an example that itself contains a printed
// blank. Never infer which blanks are examples at import time. Offer a
// complete preview of both texts for a teacher's explicit decision.
export function referenceExamples(item) {
    const blank=sharedBlank(item);
    if (!blank?.merged || item.qid || item.variants || item.bestOf || item.sharedResponses) return [];
    const source=blank.part===undefined?item:item.parts[blank.part];
    if (source.pin || source.qid || source.variants || source.prompt.includes('{{value}}')) return [];
    const text=source.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/g,'\n');
    if (text!==worksheetQuestionText(text) || text.includes('|') || /\n\nQuestion\n/i.test(text)) return [];
    const slots=[...promptBlanks(text)];
    const last=slots.at(-1), previous=slots.at(-2);
    const results=[];
    for (const match of text.matchAll(/(?:[.!?]["”’']?[ \t]+|\n+)[ \t]*(?=\S)/gu)) {
        const start=match.index+match[0].length;
        if (start<previous.start+previous.length || start>=last.start) continue;
        const example=text.slice(0,start).trimEnd();
        if (!/\b(?:example|sample|placeholder|quotation)\b|["“][^"”\n]*(?:_{2,}|\[blank\])[^"”\n]*["”]/iu.test(example)) continue;
        const task=text.slice(start);
        if (!/[\p{L}\p{N}]/u.test(task.replace(/_{2,}|\[blank\]/i,''))) continue;
        const question=source.type==='string'?task.replace(/_{2,}|\[blank\]/i,'___'):task;
        const prompt='Context (for reference only)\n'+example+'\n\nQuestion\n'+question;
        if ([...prompt].length<=2000) results.push({example,question,prompt});
    }
    return results;
}

function offerReferenceExample({item,blank,panel,node,field,button,commit,refresh}) {
    const choices=referenceExamples(item);
    if (!choices.length) return;
    const original=JSON.stringify(item);
    const details=node('details',null,panel);
    node('summary','Keep an example for reference',details);
    node('p','Only the last blank will use this key and its points. Students will see the example above the question.',details);
    let selection=0;
    if (choices.length>1) field(details,'Start of the graded question','0',value=>{
        selection=Number(value);
        show();
    },{choices:choices.map(({question},i)=>(i+1)+'. '+question.slice(0,60))});
    node('strong','For reference only',details);
    const example=node('p',null,details);
    node('strong','Graded question',details);
    const task=node('p',null,details);
    task.style.whiteSpace=example.style.whiteSpace='pre-wrap';
    const confirm=field(details,'I checked that the example needs no answers',false,
        checked=>apply.disabled=!checked,{type:'checkbox'});
    const apply=button('Keep one graded blank',details,()=>{
        if (apply.disabled || !confirm.checked || !details.isConnected) return;
        if (original!==JSON.stringify(item)) return refresh();
        const {prompt}=choices[selection];
        const result={prompt,points:item.points,index:-1,added:false};
        if (blank.part!==undefined) {
            result.prompt=item.prompt;
            result.parts=[...item.parts];
            result.index=blank.part;
            result.parts[result.index]={...result.parts[result.index],prompt};
        }
        commit(result);
    });
    function show() {
        example.textContent=choices[selection].example;
        task.textContent=choices[selection].question;
        confirm.checked=false;
        apply.disabled=true;
    }
    show();
}

function typedBlankTool({item,card,review,promptInput,approval,node,field,button,commit}) {
    let group;
    function refresh() {
        group?.remove();
        const blank=sharedBlank(item);
        holdApproval(approval,'merged',!!blank?.merged);
        if (!blank?.merged) return;
        const nested=blank.part!==undefined;
        approval.checked=false;
        approval.parentElement.hidden=false;
        const status=review.querySelector(':scope > strong');
        if (status) status.hidden=true;
        const panel=group=node('div',null);
        panel.className='studio-shared-blank';
        panel.setAttribute('role','group');
        panel.setAttribute('aria-label','Separate printed blanks');
        promptInput.parentElement.after(panel);
        node('strong',(nested?'Part '+(blank.part+1)+' · ':'')+blank.merged+' printed blanks share one graded field.',panel);
        node('p','If only one value is needed, edit the prompt. For manual grading, change Type to a written response.',panel);
        button('Edit the second blank',panel,()=>{
            const input=nested?card.querySelector('.studio-parts')?.children[blank.part]
                ?.querySelector('[data-review-field="prompt"]'):promptInput;
            input?.focus();
            input?.setSelectionRange(blank.start,blank.start+blank.length);
        });
        offerReferenceExample({item,blank,panel,node,field,button,commit,refresh});
        try {
            const preview=splitTypedBlanks(item);
            if (!preview) {
                node('p',nested?'Check the part, its points and the available space for additional fields. Add each missing answer as a separate part.':
                    'For separate answers, change Type to multipart and check each part against the original.',panel);
                return;
            }
            const points=nested?item.parts[blank.part].points:item.points;
            node('p',(nested?'Move this text into the shared prompt. ':'')+'Split into '+blank.merged+
                ' parts and divide the current '+points+(Number(points)===1?' point':' points')+
                ' among them. Enter new keys for the other parts.',panel);
            const list=node('ol',null,panel);
            const choices={'':'Choose a blank…'};
            preview.excerpts.forEach((row,i)=>{
                choices[row.name]=row.name;
                const entry=node('li',null,list);
                const points=preview.parts[(blank.part??0)+i].points;
                node('strong',row.name+' · '+points+(points===1?' point':' points'),entry);
                highlight(node('p',null,entry),row,node);
            });
            const owner=field(panel,'Keep the current key and settings for','',
                name=>apply.disabled=!name,{choices});
            const snapshot=JSON.stringify(item);
            const apply=button('Split into separate answers',panel,()=>{
                if (apply.disabled || !panel.isConnected || !card.contains(review)) return;
                if (snapshot!==JSON.stringify(item)) return refresh();
                const result=splitTypedBlanks(item,owner.value);
                if (!result) return;
                if (!nested) for (const key of scalarFields[item.type]) delete item[key];
                item.type='multipart';
                commit(result);
            });
            apply.disabled=true;
        } catch (error) {
            node('p',error.message,panel);
        }
    }
    card.addEventListener('input',event=>{
        if (event.target.dataset.reviewField==='prompt' || (group?.isConnected && !group.contains(event.target))) refresh();
    });
    refresh();
}

export function sharedBlankTool({item,card,review,promptInput,approval,node,field,button,api,commit}) {
    if (!item.worksheetImport) return;
    if (item.type==='essay') {
        requestPartsTool({item,card,review,approval,api,node,button,commit});
        return;
    }
    if (Object.hasOwn(scalarFields,item.type) || item.type==='multipart')
        typedBlankTool({item,card,review,promptInput,approval,node,field,button,commit});
    if (item.type!=='multipart' || !Array.isArray(item.parts)) return;
    trailingPartsTool({item,card,review,approval,node,button,field,commit});
    const group=node('div',null);
    group.className='studio-shared-blank';
    group.setAttribute('role','group');
    group.setAttribute('aria-label','Resolve a shared blank');
    const heading=node('strong',null,group);
    const excerpt=node('p',null,group);
    excerpt.style.whiteSpace='pre-wrap';
    const guidance=node('small','Choose how to handle each blank. Check the points, prompt and answers before approving.',group);
    const edit=button('Edit the response link',group,()=>{
        const blank=sharedBlank(item);
        if (!blank?.repair || !group.isConnected) return;
        const input=blank.part===undefined?promptInput:card.querySelector('.studio-parts')?.children[blank.part]
            ?.querySelector('[data-review-field="prompt"]');
        input?.focus();
        input?.setSelectionRange(blank.start,blank.start+blank.length);
    });
    const select=field(group,'Response for this blank','',describe,{choices:{'':'Choose a response…'}});
    const allocation=field(group,'Points for the new response','preserve',()=>describe(select.value),
        {choices:{preserve:'Keep existing part points',equal:'Divide the current total evenly'}});
    const compare=node('div',null,group);
    let reviewPlan;
    const message=node('p',null,group);
    message.setAttribute('role','status');
    const examples=node('ol',null,group);
    examples.hidden=true;
    const apply=button('Apply to this blank',group,()=>{
        if (!group.isConnected || group.hidden || apply.disabled || !card.contains(review)) return;
        try {
            if (select.value==='review') {
                const result=reviewPlan?.();
                if (!result) return refresh();
                if (result.added) item.sourcePointsReview=true;
                commit(result);
                return;
            }
            const result=resolveBlank(item,select.value,allocation.value);
            if (result) commit(result);
        } catch (error) {
            message.textContent=error.message;
        }
    });
    function compareBlanks() {
        apply.disabled=true;
        apply.textContent='Use reviewed responses';
        excerpt.hidden=true;
        const slots=reviewSlots(item,sharedBlank(item));
        if (!slots) return refresh();
        const snapshot=JSON.stringify(item);
        node('strong','Existing parts',compare);
        const parts=node('ol',null,compare);
        for (const p of item.parts) node('li',p.prompt,parts).style.whiteSpace='pre-wrap';
        node('p','Link answers that an existing part already requests. Add written responses only for extra tasks. '+
            'Workspace replaces the blank with “(ungraded workspace)”.',compare);
        const options={'':'Choose a response…'};
        for (const [key,label] of Object.entries(choices(item)))
            if (key==='essay' || key==='workspace' || key.startsWith('part')) options[key]=label;
        const fields=slots.map((slot,i)=>{
            highlight(node('p',null,compare),{prompt:item.prompt,...slot},node);
            return field(compare,'Blank '+(i+1),'',preview,{choices:options});
        });
        const changes=node('div',null,compare);
        changes.id='studio-blank-points-'+(++pointsPreviewId);
        node('strong','Proposed part points',changes);
        const rows=node('ul',null,changes);
        const confirm=field(compare,'Divide the total evenly across all parts and grade the new responses manually',
            false,()=>preview(false),{type:'checkbox'});
        confirm.setAttribute('aria-describedby',changes.id);
        function plan() {
            if (snapshot!==JSON.stringify(item)) return;
            return reviewSharedBlanks(item,fields.map(f=>f.value));
        }
        function preview(reset=true) {
            if (reset) confirm.checked=false;
            apply.disabled=true;
            confirm.parentElement.hidden=true;
            changes.hidden=true;
            rows.replaceChildren();
            if (fields.some(f=>!f.value)) {
                message.textContent='Choose a response for each blank.';
                return;
            }
            const links=fields.map(f=>f.value).filter(v=>v.startsWith('part'));
            if (new Set(links).size!==links.length) {
                message.textContent='Link each existing part only once.';
                return;
            }
            try {
                const result=plan();
                if (!result) {
                    message.textContent='Check the existing parts and available space or resolve the blanks individually.';
                    return;
                }
                message.textContent='Question total · '+result.points+'. '+partPointSummary({...item,...result});
                if (result.added) {
                    const labels=new Map();
                    let next=item.parts.length;
                    fields.forEach(({value},i)=>{
                        if (value==='workspace') return;
                        const index=value==='essay'?next++:Number(value.slice(4));
                        const name=result.parts[index].prompt.split('.',1)[0];
                        labels.set(index,' · Blank '+(i+1)+' · '+name);
                    });
                    result.parts.forEach(({points},i)=>{
                        const before=item.parts[i];
                        const value=points+(points===1?' point':' points');
                        const change=!before?'New written response, '+value:
                            Number(before.points)===points?value+' (unchanged)':before.points+' to '+value;
                        node('li','Part '+(i+1)+(labels.get(i)||'')+' · '+change,rows);
                    });
                    changes.hidden=false;
                }
                confirm.parentElement.hidden=!result.added;
                apply.disabled=result.added && !confirm.checked;
            } catch (error) {
                message.textContent=error.message;
            }
        }
        reviewPlan=()=>{
            const result=plan();
            if (result && (!result.added || confirm.checked)) return result;
        };
        preview();
    }
    function describe(action) {
        reviewPlan=undefined;
        compare.replaceChildren();
        compare.hidden=action!=='review';
        apply.disabled=!action;
        const batch=action.startsWith('all-');
        apply.textContent=batch?'Apply to all shared blanks':'Apply to this blank';
        allocation.parentElement.hidden=!batch && !Object.hasOwn(types,action);
        examples.hidden=true;
        examples.replaceChildren();
        excerpt.hidden=false;
        if (action==='review') return compareBlanks();
        if (!action) message.textContent='';
        else if (action==='workspace') message.textContent='Students will see “ungraded workspace” here. No answer field or points will be added.';
        else if (action.startsWith('part')) message.textContent='The shared prompt and Part '+(Number(action.slice(4))+1)+
            ' will both show “'+nextName(item)+'”. The current answer and points stay in that part.';
        else {
            try {
                const result=resolveBlank(item,action,allocation.value);
                if (!result) { apply.disabled=true; return; }
                if (batch) {
                    message.textContent='Add '+result.excerpts.length+' '+types[action.slice(4)]+'. '+
                        'Question total · '+item.points+' → '+result.points+'. '+
                        (action==='all-essay'?'You will grade these responses.':'Enter a key for every new field.')+
                        (reviewSlots(item,sharedBlank(item))?' Check for matching parts first to avoid grading the same work twice.':'');
                    result.excerpts.forEach((row,i)=>{
                        const entry=node('li',null,examples);
                        const points=result.parts[result.index+i].points;
                        node('strong',row.name+' · '+points+(points===1?' point':' points'),entry);
                        highlight(node('p',null,entry),row,node);
                    });
                    examples.hidden=false;
                    excerpt.hidden=true;
                    return;
                }
                message.textContent='Students will see “'+nextName(item)+'” here and a new part below. '+
                    'New part · '+result.parts.at(-1).points+' points. Question total · '+item.points+' → '+result.points+'.';
            } catch (error) {
                message.textContent=error.message;
                apply.disabled=true;
            }
        }
    }
    function refresh() {
        const blank=sharedBlank(item);
        if (!blank || blank.merged) {
            if (!group.parentElement) return;
            group.remove();
            holdApproval(approval,'blank',false);
            return;
        }
        if (!group.parentElement) promptInput.parentElement.after(group);
        holdApproval(approval,'blank',true);
        approval.checked=false;
        const {start,length}=blank;
        const prompt=blank.part===undefined?item.prompt:item.parts[blank.part].prompt;
        highlight(excerpt,{prompt,start,length},node);
        edit.hidden=!blank.repair;
        guidance.hidden=select.parentElement.hidden=apply.hidden=!!blank.repair;
        if (blank.repair) {
            heading.textContent=blank.repair;
            select.value='';
            describe('');
            return;
        }
        heading.textContent=blank.name?'This response no longer has a matching part. Choose where it belongs.':
            blank.part===undefined?'A blank in the shared prompt has no answer field.':
            'Check the blank before the question in Part '+(blank.part+1)+'. The existing answer may belong to a different line.';
        select.replaceChildren(new Option('Choose a response…',''));
        const slots=reviewSlots(item,blank);
        if (slots) select.add(new Option('Review '+slots.length+' shared blanks together','review'));
        for (const [key,label] of Object.entries(choices(item))) select.add(new Option(label,key));
        for (const [type,label] of Object.entries(types)) {
            try {
                const result=resolveSet(item,type,'equal');
                if (result) select.add(new Option('All '+result.excerpts.length+' · Add '+label,'all-'+type));
            } catch {
                // The one-at-a-time control still reports invalid points
                // or a long prompt and lets the teacher repair the source.
            }
        }
        describe('');
    }
    card.addEventListener('input',event=>{
        if (group.contains(event.target)) return;
        if (event.target.dataset.reviewField==='prompt' || reviewPlan) refresh();
        else if (group.isConnected && event.target.type==='number') describe(select.value);
    });
    refresh();
}
