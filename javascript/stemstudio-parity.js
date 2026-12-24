// "Check against page": on demand, compare what a student sees with the page.
// Results live in this tab, tied to the card's content and its worksheet file,
// so an edit or another file makes them stale. They never approve anything.
import {cardContent,pageSource,pageForm,costText} from './stemstudio-page-source.js?v=1';

const BATCH=6;

export function parityTool({byId,node,button,state,session,api,cropSources,openSource,summary,enabled}) {
    const results=new Map(), seen=new WeakMap();
    let running=false, stopping=false;
    const tools=byId('review-tools');
    const all=button('Check all against page',tools,()=>check(state.draft.questions.filter(
        item=>item.worksheetImport && !['match','differs'].includes(lookup(item)?.status)),true));
    all.hidden=true;
    const stop=button('Stop checking',tools,()=>{
        stopping=true;
        stop.disabled=true;
    });
    stop.hidden=true;
    const status=node('p');
    status.setAttribute('role','status');
    tools.after(status);

    // The stored result, only while both the card and its file are unchanged.
    function lookup(item) {
        const entry=results.get(cardContent(item));
        return entry && entry.file===cropSources.get(item) ? entry.result : null;
    }
    function record(item,content,file,result) {
        results.set(content,{file,result});
        seen.set(item,result.status);
    }

    async function check(items,bulk=false) {
        if (running) return;
        if (!items.length) {
            status.textContent='Every imported question already has a result. Edited questions can be checked again.';
            return;
        }
        running=true;
        stopping=false;
        stop.hidden=!bulk;
        stop.disabled=false;
        const groups=new Map();
        for (const item of items) {
            const source=pageSource(item,cropSources);
            if (source.problem) {
                record(item,cardContent(item),source.file,{status:'unchecked',reason:source.problem,
                    reconnect:source.reconnect,differences:[]});
                continue;
            }
            const pages=groups.get(source.file) || new Map();
            groups.set(source.file,pages);
            if (!pages.has(source.page)) pages.set(source.page,[]);
            pages.get(source.page).push(item);
        }
        const batches=[];
        for (const [file,pages] of groups) {
            for (const [page,list] of pages) {
                for (let i=0;i<list.length;i+=BATCH) batches.push({file,page,list:list.slice(i,i+BATCH)});
            }
        }
        summary();
        let nano=0, done=0;
        for (const {file,page,list} of batches) {
            if (stopping) break;
            status.textContent='Checking page '+page+' ('+(++done)+' of '+batches.length+')…';
            let sent=[];
            try {
                await session.flush();
                sent=list.map(item=>({item,index:state.draft.questions.indexOf(item),content:cardContent(item)}))
                    .filter(row=>row.index>=0);
                if (!sent.length) continue;
                const reply=await api('parityCheck',pageForm({revision:state.draftRev,page,
                    indices:JSON.stringify(sent.map(row=>row.index))},file));
                nano+=reply.cost?.nano || 0;
                for (const row of sent) {
                    const result=reply.results?.find(r=>r.index===row.index);
                    record(row.item,row.content,file,result && ['match','differs'].includes(result.status) ?
                        {...result,page} : {status:'unchecked',differences:[],
                            reason:result?.reason || 'No result came back for this question.'});
                }
            } catch (failure) {
                for (const item of sent.length ? sent.map(row=>row.item) : list) {
                    record(item,cardContent(item),file,{status:'unchecked',differences:[],reason:failure.message});
                }
                if (failure.status===429) stopping=true;
            }
            summary();
        }
        running=false;
        stop.hidden=true;
        const count=name=>items.filter(item=>(lookup(item)?.status ?? 'unchecked')===name).length;
        const matched=count('match'), differ=count('differs');
        status.textContent=[bulk ? 'Page check finished' : 'Question '+(state.draft.questions.indexOf(items[0])+1)+' checked',
            matched+' match',differ+' differ',(items.length-matched-differ)+' not checked',costText(nano)]
            .filter(Boolean).join(' · ');
        summary();
    }

    // Draw one card's result. Unchanged text is left alone.
    function render(box,item) {
        const result=lookup(item);
        const stale=!result && ['match','differs'].includes(seen.get(item));
        // A request to reconnect is over once the card has its file again.
        const linked=cropSources.has(item);
        const signature=JSON.stringify([result,stale,!!result?.reconnect && linked]);
        if (box.dataset.signature===signature) return;
        box.dataset.signature=signature;
        box.replaceChildren();
        box.className='studio-parity studio-parity-'+(result?.status || 'unchecked');
        if (stale) node('p','Page check: not checked. The question or file changed since the last check.',box);
        if (!result || result.reconnect && linked) return;
        if (result.status==='match') {
            node('p','Page check: matches page '+result.page+'. This does not check the answer key.',box);
        } else if (result.status==='differs') {
            node('p','Page check: differs from page '+result.page+'.',box).className='studio-parity-head';
            const list=node('ul',null,box);
            for (const difference of result.differences) {
                node('li',difference.note || [difference.field,'Page: “'+difference.page+'”',
                    'Question: “'+difference.question+'”'].filter(Boolean).join(' · '),list);
            }
        } else {
            node('p','Page check: not checked. '+result.reason,box);
            if (result.reconnect) button('Choose the worksheet file',box,()=>openSource(item));
        }
        for (const note of result.notes || []) node('p',note,box);
    }

    return {
        mount(item,actions,parent) {
            const run=button('Check against page',actions,event=>{
                if (!session.guardPendingFigure(event,[item])) check([item]);
            });
            run.dataset.parityRun='';
            const box=node('div',null,parent);
            box.dataset.parity='';
            render(box,item);
        },
        // Runs after the review filter: a card that differs from its page is
        // flagged too, whatever its approval.
        flag(items,only,cards,base) {
            const published=Boolean(state.draft.published);
            all.hidden=!enabled || published || !items.some(item=>item.worksheetImport);
            all.disabled=running;
            items.forEach((item,i)=>{
                const card=cards[i];
                if (!card) return;
                for (const run of card.querySelectorAll('[data-parity-run]')) run.disabled=running;
                const box=card.querySelector('[data-parity]');
                if (box) render(box,item);
                const missing=cropSources.has(item) && card.querySelector('[data-source-problem]');
                if (missing) {
                    missing.firstChild.textContent='';
                    missing.lastChild.hidden=true;
                }
            });
            const extra=items.map((item,i)=>!published && lookup(item)?.status==='differs' &&
                !cards[i]?.classList.contains('studio-flagged'));
            const added=extra.filter(Boolean).length;
            if (!added) return base;
            const pending=base.pending+added;
            const active=only && pending>0;
            items.forEach((_,i)=>{
                const card=cards[i];
                if (!card) return;
                const flagged=extra[i] || card.classList.contains('studio-flagged');
                card.hidden=active && !flagged;
                card.classList.toggle('studio-flagged',flagged);
                const badge=card.querySelector('.studio-review-badge');
                if (badge && extra[i]) badge.textContent='Needs review';
            });
            return {active,pending};
        }
    };
}
