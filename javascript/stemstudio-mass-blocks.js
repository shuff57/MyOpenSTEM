import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {instruction,roundedMassPlan,signature} from './stemstudio-rounded-mass.js?v=11';
import {worksheetRow} from './stemstudio-cell-grading.js?v=13';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const mounted=new WeakMap();
const stale='The table, directions or source changed. Close this review and check the current questions.';
const share=cell=>cell.weight??1;
const supported=new Set(['answer','roundedSuggestion','weight']);

// A live upload has a private File identity. A reopened draft needs
// authenticated membership for the entire set. Matching headings, row
// ranges or filenames cannot establish that the cards belong together.
function blocksFor(item,questions,confirmedSource,sameSavedSource) {
    const file=confirmedSource(item),page=item.sourcePage;
    if ((!file && !sameSavedSource) || !Number.isInteger(page) || page<1 || page>9999 || !Array.isArray(item.table?.rows)) return [];
    const heading=JSON.stringify(item.table.rows[0]);
    const blocks=[];
    let examples,base;
    for (const [index,q] of questions.entries()) {
        if (q?.type!=='table' || confirmedSource(q)!==file || q.sourcePage!==page ||
            q.sourceLabel!==item.sourceLabel || JSON.stringify(q.table?.rows?.[0])!==heading) continue;
        const {rows,sourceRows:loc,roundedSource,roundedDirections}=q.table;
        const plan=roundedMassPlan(q);
        if (q.worksheetImport!==true || q.qid || q.variants || q.bestOf || !plan.length ||
            q.prompt!==item.prompt || q.prompt!==roundedDirections || signature(rows)!==signature(roundedSource) ||
            !Number.isInteger(q.points) || q.points<1 || q.points>9998 ||
            !Number.isInteger(loc?.first) || !Number.isInteger(loc.last) ||
            !Number.isInteger(loc.examples) || loc.examples<0 || loc.first<=loc.examples ||
            loc.last<loc.first || loc.last>40 || loc.last-loc.first+loc.examples+2!==rows.length) return [];
        const sample=rows.slice(0,loc.examples+1);
        if (!blocks.length) {
            if (loc.first!==loc.examples+1 || sample.flat().some(v=>typeof v!=='string')) return [];
            examples=loc.examples;
            base=JSON.stringify(sample);
        } else {
            const previous=blocks.at(-1);
            if (index!==previous.index+1 || loc.first!==previous.last+1 ||
                loc.examples!==examples || JSON.stringify(sample)!==base) return [];
        }
        const answers=rows.slice(1).flat().filter(c=>typeof c!=='string');
        if (!answers.length || answers.length>80 ||
            answers.some(c=>!c || !Number.isInteger(share(c)) || share(c)<1 || share(c)>99)) return [];
        for (const {r,mass,neutrons} of plan) {
            if (r<=examples || [mass,neutrons].some(c=>
                Object.keys(rows[r][c]).some(k=>!supported.has(k)))) return [];
        }
        blocks.push({item:q,index,plan,last:loc.last,total:answers.reduce((n,c)=>n+share(c),0)});
    }
    if (blocks.length<2 || !blocks.some(b=>b.item===item)) return [];
    if (!file && !sameSavedSource(blocks.map(b=>b.item))) return [];
    return blocks;
}

// Use local, visible row positions. An element symbol can itself be an answer.
// The original prompt and every given remain unchanged.
function directions(item,selected) {
    if (!selected.length) return item.prompt;
    const scope=(selected.length===1?'row ':'rows ')+selected.join(', ');
    const examples=item.table.sourceRows.examples;
    const count=examples?' Include the worked '+(examples===1?'example.':'examples.'):'';
    return item.prompt+'\nUse this rule only for '+scope+' of this table. Count from 1 below the column headings.'+
        count+' '+instruction;
}

export function mountMassBlocks({root,byId,item,card,wrap,tools,node,button,field,state,editor,sameSavedSource,
        guardPendingFigure,invalidateDraft,renderDraft,message}) {
    mounted.get(wrap)?.abort();
    const controller=new AbortController();
    mounted.set(wrap,controller);
    const {signal}=controller;
    const name='Review mass and neutron pairs';
    const launch=button(name,tools,open);
    launch.setAttribute('aria-haspopup','dialog');
    launch.style.whiteSpace='normal';
    const cards=byId('draft-questions');
    let pending;
    const group=()=>state.draft.published?[]:blocksFor(item,state.draft.questions,editor.confirmedSource,sameSavedSource);
    function refresh() {
        const blocks=group();
        launch.hidden=!blocks.length;
        if (!launch.hidden) {
            const count=blocks.reduce((n,b)=>n+b.plan.length,0);
            const text=name+' ('+count+' rows)';
            if (launch.textContent!==text) launch.textContent=text;
        }
    }
    // Import registers the original File after rendering its question cards.
    root.addEventListener('studio-upload-linked',refresh,{signal});
    wrap.addEventListener('studio-table-modes',refresh,{signal});
    for (const event of ['input','change']) cards.addEventListener(event,refresh,{signal});
    card.addEventListener('studio-remove',()=>controller.abort(),{once:true,signal});
    signal.addEventListener('abort',()=>pending?.close(),{once:true});
    refresh();

    function open(event) {
        if (pending?.open || state.busy || guardPendingFigure(event)) return;
        const blocks=group();
        if (!blocks.length || !launch.isConnected) return message(stale,true);
        const draft=state.draft,file=editor.confirmedSource(item);
        const snapshot=JSON.stringify(blocks.map(b=>b.item));
        function current() {
            if (draft!==state.draft || !launch.isConnected || editor.confirmedSource(item)!==file) return false;
            const now=group();
            return now.length===blocks.length && now.every((b,i)=>b.index===blocks[i].index &&
                b.item===blocks[i].item && cards.children[b.index]?.isConnected) &&
                JSON.stringify(now.map(b=>b.item))===snapshot;
        }

        const dialog=pending=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-numeric-review';
        dialog.style.cssText='max-width:min(94vw,48rem);padding-bottom:0;scroll-padding-bottom:7rem';
        dialog.setAttribute('aria-label',name);
        dialog.addEventListener('close',()=>dialog.remove(),{once:true});
        for (const type of ['input','change']) dialog.addEventListener(type,e=>e.stopPropagation());
        const title=node('h2',name,dialog);
        title.tabIndex=-1;
        title.autofocus=true;
        node('p','Questions '+(blocks[0].index+1)+'–'+(blocks.at(-1).index+1)+' · Worksheet page '+item.sourcePage,dialog);
        node('p','Standard atomic weights are averages. Rounding gives a classroom estimate and cannot identify a unique isotope.',dialog);
        node('p','Check a row to grade both estimates automatically. Unchecked rows become written responses for you to grade. Other answers and all point values stay the same.',dialog);
        const count=blocks.reduce((sum,b)=>sum+b.plan.length,0);
        const all=checkbox(dialog,'Use rounded estimates for all '+count+' rows',value=>{
            for (const {choices} of blocks) for (const row of choices) row.box.checked=value;
            refreshChoices();
        });
        function checkbox(parent,text,action) {
            const box=field(parent,text,false,action,{type:'checkbox'});
            box.parentElement.prepend(box);
            box.parentElement.style.minHeight='44px';
            return box;
        }
        for (const block of blocks) {
            const section=node('section',null,dialog);
            const q=block.item,table=q.table;
            node('h3','Question '+(block.index+1)+' · '+q.points+(q.points===1?' point':' points')+
                ' · '+block.total+' shares',section);
            block.choices=block.plan.map(({r,element,mass,neutrons,m,n})=>{
                const row=node('div',null,section);
                row.style.cssText='border-bottom:1px solid var(--stem-border,#d6cbbb);padding:.25rem 0 .5rem';
                const local=worksheetRow(table,r);
                const box=checkbox(row,local+' · '+element+' · Table row '+r,refreshChoices);
                const value=(v,c)=>v+' ('+share(table.rows[r][c])+' of '+block.total+' shares)';
                node('div','Mass number '+value(m,mass)+' · Neutrons '+value(n,neutrons),row);
                return {r,mass,neutrons,box};
            });
            node('strong','Student directions for question '+(block.index+1),section);
            block.prompt=node('p',null,section);
            block.prompt.style.whiteSpace='pre-wrap';
        }

        const status=node('p',null,dialog);
        status.setAttribute('role','status');
        const confirm=checkbox(dialog,'I checked the estimates, written rows and student directions.',value=>{
            confirmed=value?selection():null;
            update();
        });
        const notice=node('p',null,dialog);
        notice.setAttribute('role','alert');
        notice.tabIndex=-1;
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        footer.style.cssText='position:sticky;bottom:0;z-index:2;padding:.55rem 0;background:var(--stem-paper,#fff);border-top:1px solid var(--stem-border,#d6cbbb)';
        button('Cancel',footer,()=>dialog.close());
        const apply=button('Apply grading',footer,commit);
        apply.className='studio-primary';
        let confirmed=null;
        const selected=block=>block.choices.filter(c=>c.box.checked).map(c=>c.r);
        const selection=()=>JSON.stringify(blocks.map(selected));
        protectDialogChanges(dialog,()=>confirm.checked || blocks.some(b=>selected(b).length),notice);
        function refreshChoices() {
            confirm.checked=false;
            confirmed=null;
            update();
        }
        function update() {
            let n=0,tooLong=false;
            for (const block of blocks) {
                const chosen=selected(block);
                n+=chosen.length;
                const prompt=directions(block.item,chosen);
                block.prompt.textContent=prompt;
                if ([...prompt].length>2000) tooLong=true;
            }
            all.checked=n===count;
            all.indeterminate=n>0 && n<count;
            status.textContent=(n*2)+' automatic estimates · '+((count-n)*2)+' written answers. Check both cells on every row before approving.';
            notice.textContent=!current()?stale:tooLong?'These directions would exceed 2,000 characters. Reduce the selected rows or keep them written.':'';
            notice.className=notice.textContent?'studio-error':'';
            apply.disabled=!!notice.textContent || !confirm.checked || confirmed!==selection();
        }

        function commit() {
            if (!dialog.open || apply.disabled) return;
            update();
            if (apply.disabled) return notice.focus();
            if (state.busy) {
                notice.textContent='Wait for the current save to finish, then try again.';
                return;
            }
            const questions=draft.questions.slice();
            for (const block of blocks) {
                const copy=structuredClone(block.item);
                const {table}=copy;
                for (const {r,mass,neutrons,box} of block.choices) {
                    for (const c of [mass,neutrons]) {
                        const cell=table.rows[r][c];
                        if (box.checked) cell.answer=cell.roundedSuggestion;
                        else cell.grading='written';
                        delete cell.roundedSuggestion;
                    }
                }
                delete table.roundedSource;
                delete table.roundedDirections;
                copy.prompt=directions(block.item,selected(block));
                copy.approved=copy.verified=copy.answerVerified=false;
                copy.verification='';
                for (const k of ['sourceCheck','answerSeal','answerCheck']) delete copy[k];
                questions[block.index]=copy;
            }
            if (!fitsDraft({...draft,questions},state.draftRev)) {
                notice.textContent='These changes would exceed the draft size limit. Make room in the draft first.';
                return;
            }
            apply.disabled=true;
            dialog.close();
            launch.focus({preventScroll:true});
            // Keep each card's in-memory source association. One draft
            // change records the grading, directions and approval reset.
            for (const block of blocks) {
                cards.children[block.index].dispatchEvent(new Event('studio-edit'));
                Object.assign(block.item,questions[block.index]);
            }
            invalidateDraft();
            renderDraft();
            const first=blocks[0];
            cards.children[first.index]?.querySelector('[data-review-field="prompt"]')?.focus();
            message('Updated '+blocks.length+' table questions. Review each before approving. Undo restores the previous grading and directions.');
        }
        refreshChoices();
        dialog.showModal();
    }
}
