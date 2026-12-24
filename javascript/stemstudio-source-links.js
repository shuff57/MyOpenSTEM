// Files stay in this tab. Only an authenticated response tells us which
// saved cards still belong to the same complete upload.
const batchId = s=>typeof s==='string' && /^[a-f0-9]{32}$/.test(s);
const digest = s=>typeof s==='string' && /^[a-f0-9]{64}$/.test(s);

export function appendSourceLinks(draft, incoming) {
    if (!Array.isArray(incoming) || !incoming.length) return;
    const batches=new Map();
    let rows=0;
    for (const link of [...(Array.isArray(draft.sourceLinks)?draft.sourceLinks:[]),...incoming]) {
        if (!batchId(link?.batch) || !digest(link.match) || !Array.isArray(link.rows) ||
            !link.rows.length || link.rows.length>100 || !link.rows.every(digest) || batches.has(link.batch)) continue;
        const {batch,match}=link;
        batches.set(batch,{batch,match,rows:[...link.rows]});
        rows+=link.rows.length;
        while (rows>200 || batches.size>100) {
            const first=batches.keys().next().value;
            rows-=batches.get(first).rows.length;
            batches.delete(first);
        }
    }
    if (batches.size) draft.sourceLinks=[...batches.values()];
}

// Metadata is optional. Never prevent an otherwise valid autosave, check
// or publication when a worksheet is near the request size limit.
export function sourceRequest(body,action) {
    if (!body?.draft?.sourceLinks) return JSON.stringify(body);
    const {sourceLinks,...draft}=body.draft;
    if (!['autosave','saveDraft','repair'].includes(action)) return JSON.stringify({...body,draft});
    const keep=JSON.stringify(body);
    if (new TextEncoder().encode(keep).length>2500000) return JSON.stringify({...body,draft});
    return keep;
}

function stamp(item) {
    if (!item?.worksheetImport || item.sourceDetached || !Number.isInteger(item.sourcePage)) return;
    const copy={...item};
    for (const key of ['verified','approved','answerVerified','verification','answerSeal','answerCheck','sourceWarning'])
        delete copy[key];
    if (typeof copy.sourceLabel==='string') copy.sourceLabel=copy.sourceLabel.trim();
    return JSON.stringify(copy,(_,v)=>{
        if (!v || typeof v!=='object' || Array.isArray(v)) return v;
        return Object.fromEntries(Object.keys(v).sort().map(k=>[k,v[k]]));
    });
}

export function sourceMembership() {
    const cards=new Map();
    function remember(items,groups) {
        if (!Array.isArray(groups)) return;
        for (const group of groups) {
            if (!batchId(group?.batch) || !digest(group.match) || !Array.isArray(group.indices)) continue;
            for (const i of group.indices) {
                if (!Number.isInteger(i) || i<0 || i>=items.length) continue;
                const id=stamp(items[i]);
                if (!id) continue;
                // A copy in a different upload must never join this group.
                const old=cards.get(id);
                cards.set(id,old===undefined || old?.batch===group.batch ? group : null);
            }
        }
    }
    function find(draft,selected,sources) {
        if (draft.published || !cards.size || sources.has(selected)) return;
        const group=cards.get(stamp(selected));
        if (!group || !draft.sourceLinks?.some(link=>link.batch===group.batch && link.match===group.match)) return;
        const unique=new Map();
        for (const [index,item] of draft.questions.entries()) {
            const id=stamp(item);
            if (cards.get(id)?.batch!==group.batch) continue;
            unique.set(id,unique.has(id) ? null : {index,item});
        }
        const rows=[...unique.values()].filter(row=>row && !sources.has(row.item));
        if (rows.some(row=>row.item===selected)) return {group,rows};
    }
    // A review of saved content needs no local file. Each participating
    // card must still be an unambiguous member of the same saved upload.
    function together(draft,items,sources) {
        if (!items.length || new Set(items).size!==items.length) return false;
        const match=find(draft,items[0],sources);
        if (!match) return false;
        const members=new Set(match.rows.map(row=>row.item));
        return items.every(item=>members.has(item));
    }
    return {remember,find,together};
}

async function fileProof(file,batch) {
    // The comparison is local, without sending even the file digest.
    if (!file.size || file.size>20971520) throw Error('Choose a PDF or image up to 20 MB.');
    const hex=async bytes=>[...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))]
        .map(v=>v.toString(16).padStart(2,'0')).join('');
    const bytes=await file.arrayBuffer();
    const match=await hex(new TextEncoder().encode('studio-source-v1:'+batch+':'+await hex(bytes)));
    return {match,bytes};
}

// Use the exact bytes we verified. A renamed image may have lost its
// content type or picked up a PDF extension that would open the wrong tool.
function localCopy(file,bytes) {
    const header=new Uint8Array(bytes,0,Math.min(12,bytes.byteLength));
    const sig=String.fromCharCode(...header);
    let type,ext;
    if (sig.startsWith('%PDF-')) [type,ext]=['application/pdf','pdf'];
    else if (sig.startsWith('\x89PNG\r\n\x1a\n')) [type,ext]=['image/png','png'];
    else if (sig.startsWith('\xff\xd8\xff')) [type,ext]=['image/jpeg','jpg'];
    else if (sig.startsWith('RIFF') && sig.slice(8)==='WEBP') [type,ext]=['image/webp','webp'];
    else throw Error('Choose a supported original.');
    const name=file.name.toLowerCase().endsWith('.'+ext) || ext==='jpg' && /\.jpeg$/i.test(file.name)
        ? file.name : file.name+'.'+ext;
    return new File([bytes],name,{type});
}

function numbers(rows) {
    const ranges=[];
    for (const {index} of rows) {
        const last=ranges[ranges.length-1];
        if (last && last[1]===index) last[1]++;
        else ranges.push([index+1,index+1]);
    }
    return ranges.map(([a,b])=>a===b ? String(a) : a+'–'+b).join(', ');
}

export function sourceReconnect({node,button,state,status,sources,selected,attach}) {
    const membership=sourceMembership();
    const section=node('section');
    section.hidden=true;
    section.id='studio-reconnect';
    status.after(section);
    const title=node('strong','Reconnect original worksheet',section);
    title.id='studio-reconnect-title';
    section.setAttribute('aria-labelledby',title.id);
    const info=node('p','',section);
    info.id='studio-reconnect-info';
    const label=node('label','Check the original PDF or image',section);
    const picker=node('input',null,label);
    picker.type='file';
    picker.accept='.png,.jpg,.jpeg,.webp,.pdf';
    picker.setAttribute('aria-describedby',info.id);
    const note=node('p','',section);
    note.setAttribute('role','status');
    const apply=button('Reconnect',section,commit);
    apply.hidden=true;
    let selection,ready,version=0;

    const current=()=>membership.find(state.draft,selected(),sources);
    function same(a,b) {
        return a?.group===b?.group && a?.rows.length===b?.rows.length &&
            (!a || a.rows.every((row,i)=>row.item===b.rows[i].item && row.index===b.rows[i].index));
    }
    function clear() {
        ++version;
        picker.value='';
        ready=undefined;
        apply.hidden=true;
        note.textContent='';
    }
    function refresh(open) {
        const next=open && globalThis.crypto?.subtle && typeof File.prototype.arrayBuffer==='function' ? current() : undefined;
        if (!same(next,selection) || next && selection?.focus!==selected()) clear();
        selection=next;
        section.hidden=!next;
        if (!next) return false;
        selection.focus=selected();
        const count=next.rows.length;
        info.textContent='Check the file on this device to reconnect '+count+' unchanged '+
            (count===1?'question':'questions')+'. No upload or AI call. Your answers and approvals stay as they are.';
        apply.textContent='Reconnect '+count+(count===1?' question':' questions');
        return true;
    }
    function valid(snapshot) {
        return !state.busy && snapshot && snapshot.focus===selected() && same(snapshot,current());
    }
    picker.addEventListener('change',async()=>{
        const file=picker.files[0], snapshot=selection;
        clear();
        if (!file || !valid(snapshot)) return;
        const token=version;
        note.textContent='Checking the file on this device…';
        try {
            const {match,bytes}=await fileProof(file,snapshot.group.batch);
            if (token!==version) return;
            if (!valid(snapshot)) {
                note.textContent='The draft changed. Select the question and check the file again.';
            } else if (match!==snapshot.group.match) {
                note.textContent='This file differs from the original. Choose the original or compare this question only.';
            } else {
                ready={file:localCopy(file,bytes),snapshot};
                note.textContent='File matches. '+(snapshot.rows.length===1?'Question ':'Questions ')+numbers(snapshot.rows)+'.';
                apply.hidden=false;
            }
        } catch {
            if (token===version) note.textContent='Could not check this file. Select a PDF or image up to 20 MB.';
        }
    });
    function commit() {
        const pending=ready;
        clear();
        if (!pending || !valid(pending.snapshot)) {
            note.textContent='The draft changed. Check the file again.';
            return;
        }
        const items=pending.snapshot.rows.map(row=>row.item);
        attach(pending.file,items);
        status.textContent+=' Reconnected '+items.length+(items.length===1?' question.':' questions.');
        status.tabIndex=-1;
        status.focus({preventScroll:true});
    }
    return {refresh,remember:membership.remember,together:items=>membership.together(state.draft,items,sources)};
}
