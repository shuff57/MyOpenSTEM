import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {missingLabelDescription,readLabelKey,restoredAnswer,validLabelPositions} from './stemstudio-label-key.js?v=13';

// Legacy imports may have kept the printed titles but lost both page and
// source metadata. Only the original upload object can link those rows.
const fields=new Set(['type','title','prompt','points','worksheetImport','diagram','referenceKey',
    'sourceWarning','approved','verified','answerVerified','verification','librarySection','index']);
const missing='No answer was supplied. Verify the prompt and add a key or use manual grading.';
const marker='Shared diagram restored by printed number.';
const normalized=value=>value.normalize('NFKC').toLowerCase().replace(/\s+/g,' ').trim();
const identity=(q,sources,confirmed)=>{
    if (!(sources instanceof WeakMap) || !(confirmed instanceof WeakSet)) return;
    const token=sources.get(q);
    if (token && confirmed.has(token)) return token;
};
function titleOf(q) {
    const m=typeof q?.title==='string' && q.title.match(/^Page ([1-9]\d{0,3}) · ([1-9]\d?)$/);
    if (m) return {page:Number(m[1]),number:Number(m[2])};
}
function directions(text) {
    if (typeof text!=='string' || text.length>1970 ||
        !/\r?\n[ \t]*(?:\[blank\]|___)\s*$/i.test(text) ||
        text.match(/\[blank\]|_{2,}/gi)?.length!==1) return;
    const stem=text.replace(/\r?\n[ \t]*(?:\[blank\]|___)\s*$/i,'').trimEnd();
    if (!stem || /\b(?:choose|optional|bonus|either|any|only|skip|except|extra credit|points?|marks?|justify|explain|functions?|describe|reason|prove|write a sentence|compare|calculate|complete the table|lettered|answer key|teacher|solution|trace|circle|measure)\b/i.test(stem) ||
        /\b(?:label|arrow|part|number|line|position|structure|region)\s*#?\s*\d+\b|[<>|{}]/i.test(stem)) return;
    const numbered=/\b(?:labels?|labelled|labeled|numbered)\b/i.test(stem) &&
        /\b(?:name|identify|label)\b/i.test(stem) &&
        /\b(?:each|every|numbered|labelled|labeled)[ \t]+(?:of[ \t]+the[ \t]+)?(?:part|structure|feature|component|organ|label|region)s?\b/i.test(stem);
    const bank=stem.match(/(?:^|\n)Word (?:bank|list):[ \t]+([^\r\n]+)$/i);
    if (/\bword\s+(?:bank|list)\b/i.test(stem)) {
        if (!bank || !/\b(?:label|identify|name)\b/i.test(stem) ||
            !/\b(?:diagram|figure|drawing|illustration|picture)\b/i.test(stem)) return;
    } else if (!numbered || /\bletters?\b/i.test(stem)) return;
    return {stem,bank:bank?.[1].split(',').map(normalized)};
}

function numberedKeys(key,count,stem,bank) {
    if (typeof key!=='string' || key.length>2000 || count<2 || count>26) return;
    const gap=stem.match(/\bthere is no[ \t]*#[ \t]*([1-9]\d?)(?=[.\s]|$)/i);
    if ((stem.match(/#/g)||[]).length!==(gap?1:0) || /\bthere is no\b/i.test(stem)!==Boolean(gap)) return;
    // A printed key that also leaked into the directions is not a clean
    // student prompt, even when every private reference matches it.
    const directions=gap?stem.replace(gap[0],''):stem;
    if (/(?:^|\s)\d+\s*(?:[.)=:–—-]|is)\s*\p{L}/iu.test(directions)) return;
    const skip=Number(gap?.[1]);
    if (gap && (skip<2 || skip>count)) return;
    const labels=Array.from({length:count},(_,i)=>String(i+1+(i+1>=skip?1:0)));
    // The original upload identifies a group, but it cannot resolve a
    // conflicting question count or turn a missing-answer notice into a key.
    if (!validLabelPositions(stem,labels)) return;
    const lines=key.trim().split(/\r?\n/);
    if (lines.length!==count || !lines.every(line=>/^[1-9]\d?\.[ \t]+\S/.test(line))) return;
    let answers;
    try { answers=readLabelKey(key,labels); } catch { return; }
    if (!answers.every((value,i)=>restoredAnswer(value,labels[i])===value &&
        /^[\p{L}\p{N}][\p{L}\p{N}\p{M} ’'‐–-]*(?:\([\p{L}\p{N}\p{M} ’'‐–-]+\))?$/u.test(value) &&
        !/^(?:none|unknown|blank|undefined|null|missing|answer|n\/a)$/i.test(value))) return;
    const terms=new Set(answers.map(normalized));
    if (terms.size!==count || (bank && (bank.length!==count || new Set(bank).size!==count ||
        bank.some(term=>!terms.has(term))))) return;
    return new Map(labels.map((label,i)=>[Number(label),answers[i]]));
}

function editable(q,saved,carrier) {
    return q.worksheetImport===true && q.type==='essay' && !q.approved &&
        ((saved && carrier) || (!q.verified && !q.answerVerified && !q.verification)) &&
        Number.isInteger(q.points) && q.points>0 && q.points<=9998 &&
        typeof (q.sourceWarning??'')==='string' && !q.sourceWarning?.includes(marker) &&
        Object.keys(q).every(key=>fields.has(key) || (saved && (['sourcePage','sourceLabel','sourceCheck'].includes(key) ||
            (carrier && ['answerSeal','answerCheck'].includes(key)))));
}

export function restoredLabelGroup(questions,item,cropSources,confirmedUploads) {
    return labelGroup(questions,item,cropSources,confirmedUploads,false);
}

// This separate path never fabricates a live upload or relies on matching
// filenames. It only offers a review, pending a check of the stored group.
export function savedLabelGroup(questions,item,cropSources) {
    return labelGroup(questions,item,cropSources,null,true);
}

function labelGroup(questions,item,cropSources,confirmedUploads,saved) {
    const source=saved?undefined:identity(item,cropSources,confirmedUploads);
    const title=titleOf(item);
    const task=directions(item?.prompt);
    const diagram=item?.diagram;
    if ((!source && !saved) || !title || !task || !Array.isArray(questions) || questions.length>100 ||
        typeof diagram?.id!=='string' || !/^[a-z0-9-]{1,90}$/.test(diagram.id) ||
        typeof (diagram.alt??'')!=='string' || (diagram.kind??'static-image')!=='static-image' ||
        Object.keys(diagram).some(k=>!['id','alt','kind','pdfObjects'].includes(k))) return;
    if (saved && (!(cropSources instanceof WeakMap) || title.page!==item.sourcePage ||
        typeof item.sourceLabel!=='string' || !item.sourceLabel.trim() || task.bank ||
        !/^studio-[0-9a-f]{64}$/.test(diagram.id) || Object.hasOwn(diagram,'pdfObjects'))) return;
    let hash;
    const rows=[];
    const otherNumbers=new Set();
    const numbers=new Set();
    const exact=normalized(item.prompt);
    let total=0;
    for (const [index,q] of questions.entries()) {
        if (saved) {
            if (q?.sourcePage!==item.sourcePage || q.sourceLabel!==item.sourceLabel) {
                if (q?.prompt===item.prompt) return;
                continue;
            }
            if (Object.hasOwn(q,'sourceCheck')) {
                const check=q.sourceCheck;
                if (check?.version!==1 || typeof check.pageHash!=='string' ||
                    !/^[a-f0-9]{64}$/.test(check.pageHash) || (hash && check.pageHash!==hash)) return;
                hash=check.pageHash;
            }
            if (q.prompt===item.prompt && (cropSources.has(q) || (!rows.length && q!==item))) return;
        } else if (cropSources.get(q)!==source) continue;
        const slot=titleOf(q);
        if (q.prompt!==item.prompt) {
            if (typeof q.prompt==='string' && (normalized(q.prompt)===exact ||
                normalized(directions(q.prompt)?.stem || '')===normalized(task.stem))) return;
            if (slot?.page===title.page) otherNumbers.add(slot.number);
            continue;
        }
        if (!slot || slot.page!==title.page || numbers.has(slot.number) || !editable(q,saved,q===item) ||
            (rows.length && rows.at(-1).index!==index-1) ||
            (q!==item && (Object.hasOwn(q,'diagram') || Object.hasOwn(q,'referenceKey')))) return;
        numbers.add(slot.number);
        total+=q.points;
        rows.push({q,index,number:slot.number});
    }
    if (!rows.some(row=>row.q===item) || total>9998) return;
    const keys=numberedKeys(item.referenceKey,rows.length,task.stem,task.bank);
    if (!keys || rows.some(r=>!keys.has(r.number) || otherNumbers.has(r.number))) return;
    rows.sort((a,b)=>a.number-b.number);
    for (const row of rows) row.answer=keys.get(row.number);
    return {rows,source,page:title.page,stem:task.stem,diagram};
}

// A downstream tool can ask for the group using the same two live upload
// collections as separateLabelGroup. The cache contains no file names or
// fabricated metadata and cannot survive a reload. A same-session undo/redo
// may recreate objects, so validate the entire snapshot plus upload token.
const reviewed=new WeakMap();
function remember(group) {
    const sets=reviewed.get(group.source) || new Map();
    const rows=group.rows.map(({q,index,number})=>({index,number,snapshot:JSON.stringify(q)}));
    sets.set(group.page,{rows,stem:group.stem});
    reviewed.set(group.source,sets);
}

export function confirmedLabelGroup(questions,item,cropSources,confirmedUploads) {
    const source=identity(item,cropSources,confirmedUploads);
    const title=titleOf(item);
    const saved=source && title && reviewed.get(source)?.get(title.page);
    if (!saved || !Array.isArray(questions) || questions.length>100 ||
        questions[Math.min(...saved.rows.map(row=>row.index))]!==item) return;
    const rows=[];
    for (const {index,number,snapshot} of saved.rows) {
        const q=questions[index];
        if (cropSources.get(q)!==source || JSON.stringify(q)!==snapshot) return;
        rows.push({q,index,number,reason:'',eligible:true});
    }
    for (const [i,q] of questions.entries()) {
        if (cropSources.get(q)!==source || rows.some(row=>row.index===i)) continue;
        const slot=titleOf(q);
        if (slot?.page===title.page && (rows.some(row=>row.number===slot.number) ||
            q.prompt?.startsWith?.(saved.stem+'\n'))) return;
    }
    return {rows,source,stem:saved.stem};
}

function descriptionIssue(value,rows) {
    if (!value || missingLabelDescription(value) || value.length>500 || /[<>|]|\[blank\]|_{2,}/i.test(value))
        return 'Describe the shared drawing and its numbered markers for students.';
    const words=s=>' '+normalized(s).replace(/[^\p{L}\p{N}]+/gu,' ').trim()+' ';
    const content=words(value);
    for (const {answer} of rows) {
        const key=words(answer), base=words(answer.split('(')[0]);
        if (content===key || (base.length>=5 && content.includes(base)) ||
            (base.length<5 && /\d+\s*(?:[.:=–—-]|is)\s*\p{L}/iu.test(value)))
            return 'Leave the private answers out of the image description.';
    }
    return '';
}

// Update only the exact signatures the server matched. The other rows
// of this upload, and other files in the same draft, stay as they are.
export function reviewedLabelUpdate(links,indices,proof) {
    if (!Array.isArray(links) || !Array.isArray(indices) || !Array.isArray(proof?.changes) ||
        proof.changes.length!==indices.length || indices.length<2 || indices.length>26 ||
        indices.some((id,i)=>!Number.isInteger(id) || id<0 || id!==indices[0]+i)) return;
    const {batch,match,changes}=proof;
    if (!/^[a-f0-9]{32}$/.test(batch) || !/^[a-f0-9]{64}$/.test(match)) return;
    const index=links.findIndex(link=>link?.batch===batch && link.match===match);
    const original=links[index]?.rows;
    if (!Array.isArray(original)) return;
    const rows=original.slice();
    for (const change of changes) {
        if (!change || typeof change.from!=='string' || !/^[a-f0-9]{64}$/.test(change.from)) return;
        const {from,to}=change;
        const position=original.indexOf(from);
        if (position<0 || original.lastIndexOf(from)!==position || rows[position]!==from ||
            typeof to!=='string' || !/^[a-f0-9]{64}$/.test(to) || original.includes(to) || rows.includes(to)) return;
        rows[position]=to;
    }
    return {index,link:{batch,match,rows},group:{batch,match,indices}};
}

const stale='The questions or upload changed. Close this review and check the current set.';
const title='Restore printed labels';

export function offerRestoreLabels({root,node,button,field,zoomControl,imageUrl,item,card,panel,state,changed,
        cropSources,confirmedUploads,message,api,rememberLabels}) {
    if (!item?.diagram?.id || !titleOf(item) || !directions(item.prompt) || !item.referenceKey) return;
    const saved=Object.hasOwn(item,'sourcePage') || Object.hasOwn(item,'sourceLabel');
    const cards=root.querySelector('#studio-draft-questions');
    const group=()=>!state.draft?.published && (saved?
        savedLabelGroup(state.draft?.questions,item,cropSources):
        restoredLabelGroup(state.draft?.questions,item,cropSources,confirmedUploads));
    let pending;
    const launch=button(title,panel,open);
    launch.setAttribute('aria-haspopup','dialog');
    function refresh() { launch.hidden=!group(); }
    root.addEventListener('studio-upload-linked',refresh);
    cards?.addEventListener('input',refresh);
    cards?.addEventListener('change',refresh);
    card.addEventListener('studio-remove',()=>{
        root.removeEventListener('studio-upload-linked',refresh);
        cards?.removeEventListener('input',refresh);
        cards?.removeEventListener('change',refresh);
        pending?.close();
    },{once:true});
    refresh();
    return launch;

    function open() {
        if (pending?.open) return;
        const batch=group();
        if (!batch || !card.isConnected || !cards || state.busy) return message(stale,true);
        const {rows,source,page,diagram,stem}=batch;
        const draft=state.draft,revision=state.draftRev;
        const links=saved && JSON.stringify(draft.sourceLinks);
        let update;
        async function confirmSaved(apply=false) {
            if (!current() || !Number.isInteger(revision) || revision<1) return false;
            const map=rows.slice().sort((a,b)=>a.index-b.index);
            const grouping=apply && !!draft.sourceLinks?.length;
            const result=await api('confirmPrintedLabels',{revision,start:map[0].index,grouping,
                rows:map.map(({q,number,answer})=>({question:q,number,answer}))});
            if (result.confirmed!==true || !current()) return false;
            if (!grouping) return true;
            update=reviewedLabelUpdate(draft.sourceLinks,map.map(row=>row.index),result.labelLink);
            return !!update;
        }
        const snapshots=rows.map(({q,index})=>({json:JSON.stringify(q),card:cards.children[index]}));
        function current() {
            const now=group();
            return !state.busy && draft===state.draft &&
                (!saved || (revision===state.draftRev && links===JSON.stringify(draft.sourceLinks))) &&
                now && now.source===source && rows.length===now.rows.length &&
                now.rows.every(({q,index},i)=>q===rows[i].q && index===rows[i].index &&
                    snapshots[i].card?.isConnected && cards.children[index]===snapshots[i].card &&
                    JSON.stringify(q)===snapshots[i].json);
        }
        const dialog=pending=node('dialog',null,root);
        dialog.className='studio-figure-file studio-label-review studio-redraw';
        dialog.style.width='min(96vw,58rem)';
        dialog.setAttribute('aria-label',title);
        const heading=node('h2',title,dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Check the original page and printed numbers. Each label keeps its own written question and points. You can undo this change.',dialog);
        const media=node('div',null,dialog);
        media.className='studio-redraw-grid';
        if (saved) media.style.gridTemplateColumns='minmax(0,1fr)';
        function preview(label) {
            const panel=node('section',null,media);
            panel.className='studio-label-picture';
            panel.style.position='static';
            panel.style.minWidth='0';
            node('h3',label,panel);
            const image=node('img');
            image.alt=label;
            zoomControl(panel,image,node,button);
            panel.querySelector('[role=region]').setAttribute('aria-label',label);
            const zoom=panel.querySelector('button');
            const name=()=>zoom.setAttribute('aria-label',zoom.textContent+' · '+label);
            zoom.addEventListener('click',name);
            name();
            return image;
        }
        const original=saved?null:preview('Original upload · Page '+page);
        const crop=preview('Shared diagram');
        if (saved) node('p','Only the saved diagram is shown. Compare page '+page+' of your worksheet. '+
            'This adds the diagram to '+(rows.length-1)+(rows.length===2?' question':' questions')+
            ' and splits the reference by number. All '+rows.length+' questions will need review.',dialog);
        const status=node('p',saved?'Checking the saved draft…':'Opening the original and diagram…',dialog);
        status.setAttribute('role','status');
        node('strong','Directions for students',dialog);
        node('p',stem,dialog).style.whiteSpace='pre-wrap';
        const notices=[...new Set(rows.map(({q})=>(q.sourceWarning||'').replace(missing,'').trim()).filter(Boolean))];
        for (const notice of notices) node('p',notice,dialog).className='studio-error';
        function check(text) {
            const input=field(dialog,text,false,null,{type:'checkbox'});
            input.parentElement.prepend(input);
            input.parentElement.style.minHeight='44px';
            return input;
        }
        const same=check('I checked the original page, diagram and directions for all '+rows.length+' questions.');
        same.disabled=true;
        const alt=field(dialog,'Shared image description for students',saved?diagram.alt||'':'',null,{rows:2});
        node('small','Describe the drawing and where the numbers appear. Leave out the answers.',dialog);
        const table=node('table',null,dialog);
        table.hidden=saved;
        table.style.cssText='width:100%;table-layout:fixed;overflow-wrap:anywhere;text-align:left;margin-top:.7rem';
        node('caption','Private references by printed number',table);
        const header=node('tr',null,node('thead',null,table));
        node('th',saved?'Student field':'Printed label',header).scope='col';
        node('th','Suggested answer',header).scope='col';
        const body=node('tbody',null,table);
        for (const row of rows) {
            const tr=node('tr',null,body);
            const position=node('th','Label '+row.number+(saved?': ___':''),tr);
            position.scope='row';
            const link=node('small','Question '+(row.index+1)+' · '+row.q.points+' pt'+(row.q.points===1?'':'s'),position);
            link.style.display='block';
            node('td',row.answer,tr);
        }
        const checked=check('I checked every printed number, its private reference and the image description.');
        const problem=node('p',null,dialog);
        problem.setAttribute('role','alert');
        const controls=node('div',null,dialog);
        controls.className='studio-actions';
        button('Cancel',controls,()=>dialog.close());
        const apply=button('Restore '+rows.length+' labels',controls,submit);
        apply.className='studio-primary';
        let ready=false,saving=false,url,reviewedAlt;
        const unavailable='Could not confirm this set in the saved draft. Check the source, save your work and reopen the draft. No labels changed.';
        function validate() {
            const issue=descriptionIssue(alt.value.trim(),rows);
            problem.textContent=alt.value?issue:'';
            checked.disabled=!ready || Boolean(issue);
            apply.disabled=saving || !ready || !same.checked || !checked.checked || Boolean(issue) || reviewedAlt!==alt.value;
        }
        alt.oninput=()=>{checked.checked=false;validate();};
        checked.onchange=()=>{reviewedAlt=checked.checked?alt.value:null;validate();};
        same.onchange=validate;
        async function submit() {
            if (!dialog.open || pending!==dialog) return;
            validate();
            if (apply.disabled) return;
            if (saved) {
                saving=true;
                validate();
                status.textContent='Checking the saved draft…';
                const confirmed=await confirmSaved(true).catch(()=>false);
                if (!dialog.open || pending!==dialog) return;
                status.textContent=confirmed?'':unavailable;
                saving=false;
                ready=confirmed;
                validate();
                if (apply.disabled) return;
            }
            if (!current()) {
                problem.textContent=stale;
                ready=false;
                apply.disabled=true;
                return;
            }
            const notice=marker+' Labels: '+rows.map(row=>row.number).join(', ')+'. Check each private reference before assigning.';
            const description=alt.value.trim();
            // Share the visible crop. A proposal belongs only to the
            // response whose source rectangle was checked at import.
            const shared={...diagram,alt:description};
            delete shared.pdfObjects;
            const changes=new Map(rows.map(({q,number,answer})=>[q,{
                prompt:stem+'\nLabel '+number+': ___',
                diagram:q===item?{...diagram,alt:description}:{...shared},referenceKey:answer,
                approved:false,verified:false,answerVerified:false,
                sourceWarning:((q.sourceWarning||'').replace(missing,'').trim()+' '+notice).trim(),
            }]));
            const proposal={...draft,questions:draft.questions.map(q=>changes.has(q)?
                {...q,...changes.get(q),verification:undefined}:q)};
            if (!fitsDraft(proposal,state.draftRev)) {
                problem.textContent='These labels would exceed the draft size limit. Shorten the description or use a smaller draft.';
                return;
            }
            dialog.close();
            for (const [i,{q}] of rows.entries()) {
                snapshots[i].card.dispatchEvent(new Event('studio-edit'));
                Object.assign(q,changes.get(q));
                for (const key of ['sourceCheck','answerCheck','answerSeal','verification']) delete q[key];
            }
            if (update) {
                draft.sourceLinks[update.index]=update.link;
                rememberLabels?.([update.group]);
            }
            if (!saved) remember(batch);
            changed();
            const next=cards.children[Math.min(...rows.map(row=>row.index))];
            next?.querySelector('[data-review-field=referenceKey]')?.focus();
            message('Restored '+rows.length+' written labels. Review each answer before assigning.');
        }
        dialog.onclose=()=>{
            if (url) URL.revokeObjectURL(url);
            if (pending===dialog) pending=null;
            dialog.remove();
        };
        validate();
        dialog.showModal();
        load();
        async function load() {
            try {
                if (saved) {
                    const confirmed=await confirmSaved().catch(()=>false);
                    if (!dialog.open || pending!==dialog) return;
                    if (!confirmed) {
                        status.textContent=unavailable;
                        return;
                    }
                } else if (!(source instanceof File) || !source.size || source.size>20971520) throw Error();
                crop.src=imageUrl(diagram.id);
                if (!saved && source.type==='application/pdf') {
                    const data=new FormData();
                    data.set('file',source);
                    data.set('page',page);
                    const result=await api('cropPreview',data);
                    if (!dialog.open || pending!==dialog) return;
                    if (!Number.isInteger(result.pages) || page>result.pages || typeof result.png!=='string' ||
                        !result.png.startsWith('iVBORw0KGgo') || result.png.length>18000000) throw Error();
                    original.src='data:image/png;base64,'+result.png;
                } else if (!saved) {
                    if (page!==1 || !['image/jpeg','image/png','image/webp'].includes(source.type)) throw Error();
                    original.src=url=URL.createObjectURL(source);
                }
                const images=saved?[crop]:[original,crop];
                await Promise.all(images.map(img=>img.decode()));
                if (!dialog.open || pending!==dialog) return;
                if (!images.every(img=>img.naturalWidth && img.naturalHeight &&
                    img.naturalWidth*img.naturalHeight<=16000000)) throw Error();
                ready=true;
                table.hidden=false;
                same.disabled=false;
                status.textContent='';
                validate();
            } catch {
                if (dialog.open && pending===dialog)
                    status.textContent='The original page or diagram could not be displayed. No labels changed.';
            }
        }
    }
}
