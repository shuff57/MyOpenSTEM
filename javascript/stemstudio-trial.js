import {linePlayer} from './stemstudio-worksheet-practice.js?v=1';
import {worksheetRow} from './stemstudio-cell-grading.js?v=13';
import {mountTrialPlot} from './stemstudio-trial-plot.js?v=4';
import {mountSketch} from './stemstudio-sketch-board.js?v=2';

// Grade the response in this preview only. The PHP scorer owns all rules,
// answer keys, randomization and weights, including the figure activities.
const activities=new Set(['figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule','figuretarget','figureviews','plantcell','flower3d']);
const supported=new Set(['number','string','numfunc','chemeqn','choices','multans','matching','essay']);
let instance=0;

function parts(source) {
    if (!source || source.qid) return;
    if (Object.hasOwn(source,'bestOf') && (source.type!=='multipart' || !Array.isArray(source.parts) ||
        !Number.isInteger(source.bestOf) || source.bestOf<1 || source.bestOf>=source.parts.length ||
        source.parts.length>6 || source.variants ||
        source.parts.some(p=>p?.type!=='number' || p.units || p.sigfigs || p.variants))) return;
    if (source.type==='multipart') {
        if (!Array.isArray(source.parts) || source.parts.length>26 || source.parts.some(p=>!supported.has(p?.type))) return;
        return source.parts.map(({type,sketch},i)=>({key:'qn'+(1000+i),name:'Part '+(i+1),type,sketch}));
    }
    if (source.type==='table') {
        const rows=source.table?.rows;
        if (!Array.isArray(rows) || !rows.every(Array.isArray)) return;
        const cells=[];
        rows.forEach((row,r)=>row.forEach((cell,c)=>{
            if (!r || !cell || typeof cell!=='object' || !Object.hasOwn(cell,'answer')) return;
            const header=String(rows[0]?.[c]??'').trim();
            const name=worksheetRow(source.table,r)+', '+(header || 'column '+(c+1));
            cells.push({key:'qn'+(1000+cells.length),name,type:'cell'});
        }));
        return cells;
    }
    if (linePlayer(source)) return [{key:'qn0',name:'Line',type:'figurepoints'}];
    if (source.type==='plot' && !source.sketch && ['dot','line','lineseg','vector'].includes(source.plotMode??'dot'))
        return [{key:'qn0',name:'Plot',type:'plot'}];
    if (supported.has(source.type) || activities.has(source.type))
        return [{key:'qn0',name:'Answer',type:source.type,sketch:source.sketch}];
}

const fieldName=box=>box.dataset.trialField || box.name;
const unavailable=box=>box.disabled || box.readOnly || box.matches?.(':disabled');

// Print-format preview HTML repeats qn0 and omits the original input IDs.
// Restore each choice's label and give each preview its own radio groups.
// Do not collect other controls, including the player's sliders and zoom.
function bind(rendered,list,prefix) {
    const boxes=[...rendered.querySelectorAll('input,select,textarea')];
    const groups=new Map(list.map(p=>[p.key,[]]));
    for (const box of boxes) {
        const raw=fieldName(box);
        if (!raw) continue;
        const match=/^(qn\d+)(?:\[\d+\]|-\d+)?$/.exec(raw);
        if (!match || !groups.has(match[1]) || unavailable(box)) return;
        groups.get(match[1]).push(box);
    }
    for (const part of list) {
        const fields=groups.get(part.key);
        const kind=fields[0]?.type;
        if (!kind || fields.some(f=>f.type!==kind)) return;
        const drawing=part.type==='essay' && part.sketch;
        if (drawing && fields[0].dataset.studioSketch!==drawing.mode) return;
        const allowed=drawing || part.type==='plot'?['hidden']:part.type==='matching'?['select-one']:part.type==='multans'?['checkbox']:part.type==='choices'?['radio','select-one']:
            part.type==='cell'?['text','textarea','radio','select-one']:part.type==='essay'?['textarea']:['text'];
        if (!allowed.includes(kind)) return;
        if (part.type==='matching') {
            // One scored group has a select per displayed row. The same
            // compact option list appears in each, even with sparse slots.
            if (fields.length<2 || fields.length>4 || fields.some((box,i)=>
                fieldName(box)!==part.key+'-'+i || box.options.length!==fields.length+1 ||
                [...box.options].some((o,j)=>o.value!==(j?String(j-1):'-')))) return;
        } else if (kind==='radio' || kind==='checkbox') {
            if (fields.length<2 || fields.length>12 || fields.some((box,i)=>box.value!==String(i) ||
                fieldName(box)!==(kind==='checkbox'?part.key+'['+i+']':part.key))) return;
        } else if (fields.length!==1 || fieldName(fields[0])!==part.key) return;
        part.fields=fields;
        part.kind=kind;
        part.manual=kind==='textarea' || !!drawing;
        if (part.type==='number') {
            const box=fields[0], label=box.closest('.studio-coefficient-line label[title]');
            if (label?.title) {
                part.name=label.title;
                box.setAttribute('aria-label',part.name);
                box.inputMode='decimal';
                // The author form normally stacks full-width fields. Keep
                // each coefficient alongside its formula in this preview.
                label.style.cssText='display:inline-flex;align-items:center;gap:.3rem;margin:0;vertical-align:middle';
                box.style.cssText='width:4.5rem;min-height:44px;margin:0';
            }
        }
    }
    for (const {key,kind,fields,type} of list) fields.forEach((box,i)=>{
        box.dataset.trialField=fieldName(box);
        box.removeAttribute('name');
        // Never let a trial response submit with a surrounding author form.
        box.setAttribute('form',prefix+'-detached');
        if (type==='numfunc' || type==='chemeqn') {
            // The print renderer leaves a Preview button without its native
            // script. Only remove the button belonging to this text box.
            let preview=box.nextElementSibling;
            if (preview?.matches('span.afterquestion')) preview=preview.nextElementSibling;
            if (preview?.matches('button.btn[type="button"]') && preview.querySelector('span.sr-only')) preview.remove();
        }
        if (kind==='radio' || kind==='checkbox' || type==='matching') {
            if (kind==='radio') box.name=prefix+'-'+key;
            box.id=prefix+'-'+key+'-'+i;
            const label=box.nextElementSibling;
            if (label?.tagName==='LABEL') {
                label.htmlFor=box.id;
                label.style.cssText='display:inline-block;vertical-align:middle;max-width:calc(100% - 2rem);cursor:pointer;padding:.65rem .15rem;margin:0';
            }
        }
        if (kind!=='radio' && kind!=='checkbox') {
            box.style.boxSizing='border-box';
            box.style.maxWidth='100%';
        }
    });
    return true;
}

function responses(list) {
    const values={};
    for (const {key,kind,fields,type} of list) {
        if (type==='matching') fields.forEach((f,i)=>{values[key+'-'+i]=f.value;});
        else if (kind==='checkbox') values[key]=fields.filter(f=>f.checked).map(f=>f.value);
        else if (kind==='radio') values[key]=fields.find(f=>f.checked)?.value ?? '';
        else values[key]=fields[0].value;
    }
    return values;
}

// A low-weight answer in a large table can be worth less than 0.001.
const normal=new Intl.NumberFormat('en',{maximumFractionDigits:3});
const small=new Intl.NumberFormat('en',{maximumSignificantDigits:3});
const format=n=>(n>0 && n<0.01?small:normal).format(n);
const points=n=>format(n)+(format(n)==='1'?' point':' points');
// Keep the server's full credit fraction through multiplication, just as
// AssessRecord does for a single graded figure. Never round a question to
// tenths in isolation or predict an adjusted course grade.
function figureRounding(source,earned,total) {
    if (!(activities.has(source.type) || (source.type==='plot' && source.plotGrading)) ||
        earned<=0 || earned>=total) return '';
    const cents=Math.round((earned+1e-8)*100);
    if (cents===0 || Math.abs(cents/100-total)<1e-9)
        return ' This partial answer rounds to '+points(cents/100)+
            ' before penalties. Adjust the points or weights to keep partial credit distinct.';
    const question=Math.abs(cents/100-earned)>1e-9 ?
        ' Question credit rounds to '+points(cents/100)+' before penalties.':'';
    return question+(cents%10?' The assignment total rounds to tenths after adding the question scores.':'');
}
function resultText(earned,total) {
    const percent=earned/total*100;
    const partial=earned>0 && earned<total;
    const ratio=(partial && format(percent)==='100'?'>99.999':format(percent))+'%';
    if (partial && format(earned)===format(total)) return 'Partial credit ('+ratio+')';
    return format(earned)+' of '+points(total)+' ('+ratio+')';
}

export function trialControls({card,rendered,source,api,node,button,root,aiCheck}) {
    const list=parts(source);
    if (!list?.length || list.length>80 || rendered.dataset.studioTrial) return;
    const pooled=Object.hasOwn(source,'bestOf');
    const prefix='studio-trial-'+(++instance);
    if (!bind(rendered,list,prefix)) return;
    for (const part of list) {
        if (part.type!=='plot' && (part.type!=='essay' || !part.sketch)) continue;
        try {
            part.board=part.type==='plot'?mountTrialPlot(part.fields[0],source.plotMode??'dot'):
                mountSketch(part.fields[0],{trial:true});
        } catch { /* Never score a preview whose answer area could not load. */ }
        if (!part.board) {
            node('p','This drawing could not open. Check the answer area before assigning.',card).className='studio-error';
            return;
        }
    }
    rendered.dataset.studioTrial=prefix;
    const original=JSON.stringify(source);
    const fields=list.flatMap(p=>p.fields);
    const first=fields.map(f=>({value:f.value,checked:f.checked}));
    const initial=JSON.stringify(responses(list));
    const zone=node('div',null,card);
    zone.className='studio-trial';
    zone.style.cssText='margin-top:.7rem;border-top:1px solid var(--stem-border,#d6cbbb);overflow-wrap:anywhere';
    if (source.worksheetImport && !source.approved && !source.verified &&
        source.diagram?.originalCrop && list.some(p=>p.type==='number')) {
        node('p','Trial scores use the existing answer key. Check it against the new figure before approving.',zone)
            .className='studio-review';
    }
    const controls=node('div',null,zone);
    controls.className='studio-actions';
    const manual=list.every(p=>p.manual);
    const check=manual?null:button('Check trial score',controls,score);
    const reset=button('Reset response',controls,clear);
    reset.disabled=true;
    const notice=manual?'A teacher reviews this response.':'Try the student grading rules. This does not change the draft or record a grade.';
    const status=node('p',notice,zone);
    status.id=prefix+'-status';
    status.setAttribute('role','status');
    status.setAttribute('aria-atomic','true');
    if (check) check.setAttribute('aria-describedby',status.id);
    if (pooled) node('small','Get any '+source.bestOf+' of '+list.length+' correct for full credit. The gradebook records one score for the whole question.',zone);
    if ((source.type==='table' || aiCheck) && check) node('small','Trial scoring skips optional AI checks for equivalent wording.',zone);
    const breakdown=node('details',null,zone);
    breakdown.hidden=true;
    let revision=0, used=false, resetting=false, lastResponse=initial, pendingAngle=false;
    const invalidAngle=()=>source.type==='figuremolecule' &&
        rendered.querySelector('.fmolecule [aria-invalid="true"]');
    const angleWarning='Finish the angle or clear it before checking the trial score.';

    function current() {
        return rendered.isConnected && card.contains(rendered) && card.contains(zone) &&
            (!root || root.contains(card)) && fields.every(f=>rendered.contains(f) && !unavailable(f)) && JSON.stringify(source)===original;
    }
    function changed(e) {
        e.stopPropagation();
        if (resetting || (!fields.includes(e.target) &&
            !(source.type==='figuremolecule' && e.target.closest?.('.fmolecule')))) return;
        // A text box dispatches change on blur after input. A teacher may
        // already have checked that exact response with Enter.
        const next=JSON.stringify(responses(list));
        // An invalid angle can follow a blank without changing the saved
        // response. Invalidate any old (or still pending) score either way.
        const invalid=!!invalidAngle();
        if (next===lastResponse && pendingAngle===invalid) return;
        pendingAngle=invalid;
        lastResponse=next;
        revision++;
        reset.disabled=!used && initial===next && !pendingAngle;
        if (check) check.disabled=false;
        breakdown.hidden=true;
        status.classList.remove('studio-error');
        status.textContent=pendingAngle?angleWarning:used?'Response changed. Check the trial score again.':notice;
    }
    for (const type of ['input','change']) rendered.addEventListener(type,changed);
    // Undo and Clear can remove only an unfinished edit.
    if (source.type==='figuremolecule') rendered.addEventListener('click',event=>{
        if (event.target.closest?.('.fmolecule') && !!invalidAngle()!==pendingAngle) changed(event);
    });
    const pendingSketch=()=>list.find(part=>part.board?.pending());
    const pendingText=part=>part.board.message?.() || 'Finish the drawing in '+part.name+' before checking your response.';
    rendered.addEventListener('studio-sketch:pending',event=>{
        if (resetting || !fields.includes(event.target)) return;
        revision++;
        breakdown.hidden=true;
        const pending=pendingSketch();
        reset.disabled=!pending && !used && initial===JSON.stringify(responses(list));
        if (check) check.disabled=false;
        status.textContent=pending?pendingText(pending):notice;
    });
    rendered.addEventListener('keydown',e=>{
        if (e.key==='Enter' && !e.isComposing && e.target.type==='text' && fields.includes(e.target)) {
            e.preventDefault();
            check?.click();
        }
    });
    function clear() {
        if (!current()) return;
        revision++;
        resetting=true;
        fields.forEach((box,i)=>{
            if (box.type==='radio' || box.type==='checkbox') box.checked=first[i].checked;
            else box.value=first[i].value;
            // Update the figure player through its usual answer box listener.
            for (const type of ['input','change']) box.dispatchEvent(new Event(type,{bubbles:true}));
            // A deliberate reset also ends the previous attempt's Undo
            // history, even if the field was already back at its initial value.
            box.dispatchEvent(new Event('stemstudio:trialreset'));
        });
        resetting=used=pendingAngle=false;
        lastResponse=initial;
        if (check) check.disabled=false;
        reset.disabled=breakdown.hidden=true;
        status.classList.remove('studio-error');
        status.textContent='Trial response reset. '+notice;
        if (source.type==='figuremolecule') (rendered.querySelector('.fmolecule select, .fmolecule [tabindex="0"]') || fields[0]).focus();
        else if (list[0].board) list[0].board.focus();
        else fields[0].focus();
    }
    function report(parts) {
        const mismatch='Could not match this score to the preview. Refresh the question and try again.';
        if (!Array.isArray(parts) || parts.length!==(pooled?1:list.length) || parts.some((p,i)=>!Number.isFinite(p?.points) ||
            p.points<=0 || (list[i].manual?p.credit!==null:!Number.isFinite(p.credit) || p.credit<0 || p.credit>1)))
            throw Error(mismatch);
        let earned=0,automatic=0,written=0;
        for (const {credit,points} of parts) {
            if (credit===null) written+=points;
            else { automatic+=points; earned+=credit*points; }
        }
        if (!Number.isFinite(automatic+written) || Math.abs(automatic+written-Number(source.points))>1e-6)
            throw Error(mismatch);
        if (source.type==='plot' && source.plotGrading && parts[0].plot) {
            // The classroom scorer determines which targets matched. The
            // private preview only names them using the teacher's own draft.
            const {matched,submitted,extra}=parts[0].plot;
            const targets=source.coordinates.split(';').map(t=>t.split(',').map(n=>n.trim()));
            const {scoring,weights}=source.plotGrading;
            if (!Array.isArray(matched) || matched.length!==targets.length ||
                matched.some(v=>typeof v!=='boolean') || !Number.isInteger(submitted) ||
                submitted<matched.filter(Boolean).length || extra!==Math.max(0,submitted-targets.length) ||
                (weights && (!Array.isArray(weights) || weights.length!==targets.length))) throw Error(mismatch);
            breakdown.replaceChildren();
            const hits=matched.filter(Boolean).length;
            node('summary',hits+' of '+matched.length+' marks matched',breakdown);
            const rows=node('ol',null,breakdown);
            for (const [i,coords] of targets.entries()) {
                const [x,y,u,v]=coords;
                const second=coords.length===4?(source.plotMode==='vector'?' → ':' and ')+'('+u+', '+v+')':'';
                const name='('+x+', '+y+')'+second;
                const share=weights?' · '+weights[i]+(weights[i]===1?' share':' shares'):'';
                const row=node('li',(matched[i]?'Matched ':'Missed ')+name+share,rows);
                row.style.overflowWrap='anywhere';
            }
            if (extra) {
                const penalty=scoring==='all'?'All marks must match, with no extras.':
                    'Multiply the matched credit by '+targets.length+'/'+submitted+'.';
                node('p',extra+(extra===1?' extra mark. ':' extra marks. ')+penalty,breakdown);
            } else if (scoring==='all' && hits<matched.length) {
                node('p','All marks must match for credit.',breakdown);
            }
            breakdown.open=targets.length<=5;
            breakdown.hidden=false;
        }
        status.textContent=(written?'Trial score for automatic parts · ':'Trial score ')+resultText(earned,automatic)+'.'+
            (written?' A teacher reviews '+points(written)+'.':figureRounding(source,earned,automatic));
        if (parts.length===1) return;
        breakdown.replaceChildren();
        node('summary',source.type==='table'?'Scores by cell':'Scores by part',breakdown);
        for (const [i,{credit,points:max}] of parts.entries()) {
            const {name,fields,type}=list[i];
            const row=node('div',null,breakdown);
            row.className='studio-actions';
            const go=button(name,row,()=>{
                if (list[i].board) return list[i].board.focus();
                const target=fields.find(f=>type==='matching'?(f.value==='-' || f.value===''):f.checked) || fields[0];
                target.focus({preventScroll:true});
                target.scrollIntoView({block:'center',inline:'nearest'});
            });
            go.style.cssText='max-width:100%;white-space:normal;overflow-wrap:anywhere';
            go.setAttribute('aria-label','Go to '+name);
            node('span',credit===null?'Teacher review · '+points(max):resultText(credit*max,max),row);
        }
        breakdown.open=parts.length<=5;
        breakdown.hidden=false;
    }
    async function score() {
        if (!check || check.disabled) return;
        const stale='Question changed. Refresh the preview before checking a response.';
        if (!current()) { breakdown.hidden=true; status.textContent=stale; return; }
        const invalid=invalidAngle();
        if (invalid) {
            status.textContent=angleWarning;
            breakdown.hidden=true;
            invalid.focus();
            return;
        }
        for (const part of list) part.board?.prepare?.();
        const pending=pendingSketch();
        if (pending) {
            status.textContent=pendingText(pending);
            pending.board.focus();
            return;
        }
        const attempt=responses(list);
        const snapshot=JSON.stringify(attempt);
        lastResponse=snapshot;
        const ticket=++revision;
        used=true;
        check.disabled=breakdown.hidden=true;
        reset.disabled=false;
        status.classList.remove('studio-error');
        status.textContent='Checking this response…';
        try {
            const encoder=new TextEncoder();
            let size=0;
            for (const {name,board,fields,type} of list) {
                for (const field of fields) {
                    if ((field.type==='radio' || field.type==='checkbox') && !field.checked) continue;
                    const length=encoder.encode(field.value).length;
                    if (board && type!=='plot') {
                        if (length>Number(field.dataset.sketchBytes)) throw Error(name+' is too large. Simplify your drawing.');
                    } else if (length>4000) throw Error(name+' is too long. Use up to 4,000 bytes per trial response.');
                    size+=length;
                }
            }
            if (size>65536) throw Error('Shorten the trial responses to 64 KiB in total.');
            const {parts}=await api('trialItem',{item:source,responses:attempt});
            if (ticket!==revision) return;
            if (!current()) { status.textContent=stale; return; }
            if (invalidAngle()) { status.textContent=angleWarning; return; }
            if (snapshot!==JSON.stringify(responses(list))) {
                status.textContent='Response changed. Check the trial score again.';
                return;
            }
            report(parts);
        } catch (error) {
            if (ticket===revision && zone.isConnected) {
                status.textContent=current()?(error.message || 'Could not check this response. Please try again.'):stale;
                status.classList.add('studio-error');
            }
        } finally {
            if (ticket===revision) check.disabled=false;
        }
    }
}
