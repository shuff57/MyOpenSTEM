// Shared by the offline editor and Studio. Only moleculeConfig crosses
// the student boundary. The model catalog is supplied by the host.
const moleculeFields=['type','title','prompt','points','molecule','showLonePairs','partial','criteria'];
const moleculeWorkflow=['librarySection','worksheetImport','approved','sourceLabel','sourceWarning',
    'sourcePage','answerVerified','verified','verification'];
const moleculeNames={shape:'Molecular shape',geometry:'Electron geometry',lone:'Lone pairs on the central atom',
    angle:'Bond angle',pair:'Atom pair'};
const moleculeInt=(n,a,b)=>Number.isInteger(n) && n>=a && n<=b;
const moleculeObject=x=>x!==null && typeof x==='object' && !Array.isArray(x);
const moleculeDecimal=(n,upper)=>Number.isFinite(n) && n>=0 && n<=upper && Number.isInteger(n*10);
const moleculeVector=(v,n)=>Array.isArray(v) && v.length===n && Array.from(v).every(Number.isFinite);
const moleculeAngles=m=>[...new Set(m.pairs.map(p=>p[2]))].sort((a,b)=>a-b);

export function newMoleculeQuestion() {
    return {type:'figuremolecule',title:'Molecular geometry',points:1,
        prompt:'Rotate the model and answer the questions.',molecule:'NH3',showLonePairs:false,partial:true,
        criteria:[{check:'shape',weight:2},{check:'geometry',weight:1},{check:'lone',weight:1},
            {check:'angle',weight:2,tolerance:1}]};
}

function moleculeModel(models,name) {
    const matches=Array.isArray(models)?models.filter(m=>m?.name===name):[];
    if (typeof name!=='string' || !name || matches.length!==1) throw Error('Choose a molecule from the catalog.');
    const m=matches[0], count=m.atoms?.length-1;
    const invalid='The model is incomplete. Reload the molecule catalog.';
    const player=globalThis.FigureMolecule;
    if (!moleculeVector(m.open,2) || !Array.isArray(m.atoms) || !moleculeInt(count,2,6) ||
        !Array.from(m.atoms).every(a=>typeof a?.sym==='string' && a.sym && moleculeVector(a.pos,3)) ||
        !Array.isArray(m.lone) || m.lone.length>4 || !Array.from(m.lone).every(v=>moleculeVector(v,3)) ||
        typeof m.geometry!=='string' || !m.geometry || typeof m.shape!=='string' || !m.shape ||
        (player && (!player.shapes.includes(m.shape) || !player.geometries.includes(m.geometry))) ||
        !Array.isArray(m.pairs) || m.pairs.length!==count*(count-1)/2) throw Error(invalid);
    const seen=new Set();
    for (const pair of m.pairs) {
        if (!Array.isArray(pair) || pair.length!==3) throw Error(invalid);
        const [a,b,value]=pair, key=Math.min(a,b)+','+Math.max(a,b);
        if (!moleculeInt(a,1,count) || !moleculeInt(b,1,count) || a===b || !moleculeDecimal(value,180) ||
            seen.has(key)) throw Error(invalid);
        seen.add(key);
    }
    return m;
}

function moleculeRules(item,m) {
    if (typeof item.showLonePairs!=='boolean' || typeof item.partial!=='boolean')
        throw Error('Choose how to show lone pairs and award credit.');
    const rules=[], seen=new Set();
    if (!Array.isArray(item.criteria) || !moleculeInt(item.criteria.length,1,4))
        throw Error('Choose one to four answers to grade.');
    for (const c of item.criteria) {
        if (!moleculeObject(c) || typeof c.check!=='string' || !Object.hasOwn(moleculeNames,c.check) || seen.has(c.check))
            throw Error('Choose each answer type at most once.');
        const {check,weight}=c;
        seen.add(check);
        const keys=check==='angle'?['check','weight','tolerance']:check==='pair'?['check','weight','target']:['check','weight'];
        if (!keys.every(k=>Object.hasOwn(c,k)) || Object.keys(c).length!==keys.length)
            throw Error('Check the grading settings for '+moleculeNames[check].toLowerCase()+'.');
        if (!moleculeInt(weight,1,100)) throw Error('Use whole weights from 1 to 100.');
        const rule={check,weight};
        if (check==='angle') {
            if (!moleculeDecimal(c.tolerance,10)) throw Error('Use an angle tolerance from 0° to 10° in tenths.');
            rule.tolerance=c.tolerance;
        }
        if (check==='pair') {
            const angles=moleculeAngles(m);
            if (angles.length<2 || !angles.includes(c.target))
                throw Error('Choose a supported angle on a model with at least two different bond angles.');
            rule.target=c.target;
        }
        rules.push(rule);
    }
    if (seen.has('angle') && seen.has('pair')) throw Error('Choose one bond angle task.');
    return rules;
}

function moleculeText(text,limit,required,label) {
    if (typeof text!=='string' || (required && !/[^\s\u0085]/u.test(text)) || Array.from(text).length>limit ||
        /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f\ud800-\udfff]/u.test(text))
        throw Error('Check the '+label+'. Use '+limit+' characters or fewer.');
    return text.trim();
}

export function moleculeQuestion(item,models) {
    if (!moleculeObject(item) || item.type!=='figuremolecule') throw Error('Choose a molecular geometry question.');
    const file=Object.hasOwn(item,'format');
    const allowed=[...moleculeFields,...(file?['format']:moleculeWorkflow)];
    if (Object.keys(item).some(k=>!allowed.includes(k)) ||
        !moleculeFields.every(k=>(!file && k==='title') || Object.hasOwn(item,k)))
        throw Error('This molecule question has missing or unsupported fields.');
    if (file && (item.format!=='figure-activity-12' || item.points!==1))
        throw Error('Choose a one-point molecular geometry activity exported by Figure Studio.');
    if (!moleculeInt(item.points,1,9998)) throw Error('Use a whole point value from 1 to 9,998.');
    const title=moleculeText(Object.hasOwn(item,'title')?item.title:'',254,file,'title');
    const prompt=moleculeText(item.prompt,2000,true,'student instructions');
    const model=moleculeModel(models,item.molecule);
    return {type:'figuremolecule',title,prompt,points:item.points,molecule:model.name,
        showLonePairs:item.showLonePairs,partial:item.partial,criteria:moleculeRules(item,model)};
}

function moleculePublic(q,m) {
    const model={name:m.name,open:[...m.open],atoms:m.atoms.map(a=>({sym:a.sym,pos:[...a.pos]})),
        lone:q.showLonePairs?m.lone.map(v=>[...v]):[]};
    const config={model,checks:q.criteria.map(c=>c.check)};
    const pair=q.criteria.find(c=>c.check==='pair');
    if (pair) config.target=pair.target;
    return config;
}

export function moleculeConfig(item,models) {
    const q=moleculeQuestion(item,models);
    return moleculePublic(q,moleculeModel(models,q.molecule));
}

// Parse through the actual learner player. The private rubric and its
// explanations stay here, including when the public player is in a dialog.
function moleculeResult(q,text,models) {
    const m=moleculeModel(models,q.molecule), player=globalThis.FigureMolecule;
    const parsed=player?.parse(text,moleculePublic(q,m));
    if (!parsed) return null;
    const [shape,geometry,lone,a,b,degrees]=parsed;
    const angle=m.pairs.find(([i,j])=>i===a && j===b || i===b && j===a)?.[2];
    const total=q.criteria.reduce((sum,c)=>sum+c.weight,0);
    let earned=0;
    const rows=q.criteria.map(c=>{
        let correct=false, detail;
        if (c.check==='angle') {
            if (angle===undefined) detail='Choose two outer atoms and enter their angle.';
            else {
                // Use thousandths to include both boundaries of the interval.
                correct=degrees!==null && Math.abs(Math.round(degrees*1000)-Math.round(angle*1000))<=Math.round(c.tolerance*1000);
                detail='The selected atoms form '+angle+'°.'+(c.tolerance?' Allow ±'+c.tolerance+'°.':' An exact value is required.');
            }
        } else if (c.check==='pair') {
            correct=angle===c.target;
            detail=(angle===undefined?'Select two outer atoms.':'The selected atoms form '+angle+'°.')+
                ' Any pair forming '+c.target+'° counts.';
        } else {
            const key=c.check==='shape'?m.shape:c.check==='geometry'?m.geometry:m.lone.length;
            const given=c.check==='shape'?player.shapes[shape-1]:c.check==='geometry'?player.geometries[geometry-1]:lone;
            correct=given===key;
            detail='Expected '+key+'.';
        }
        if (correct) earned+=c.weight;
        return {check:c.check,weight:c.weight,correct,detail};
    });
    return {rows,total,earned,credit:q.partial?earned/total:Number(earned===total)};
}

export function moleculeCredit(item,answer,models) {
    try {
        return moleculeResult(moleculeQuestion(item,models),answer,models)?.credit ?? 0;
    } catch {
        return 0;
    }
}

const moleculeStyles=
    '.smm{min-width:0;box-sizing:border-box;max-width:100%;font:normal 1rem/1.45 system-ui,sans-serif;'+
    'margin:.7rem 0;padding:clamp(.55rem,2vw,1rem);background:#f6faf9;color:#17373d;border:1px solid #c1d8d4;'+
    'border-radius:.8rem;overflow-wrap:anywhere;display:grid;gap:.65rem;grid-template-columns:minmax(0,1fr)}'+
    '.smm [hidden]{display:none!important}.smm .smm-choices,.smm .smm-row,.smm .smm-head{display:flex;align-items:center;'+
    'flex-wrap:wrap;gap:.35rem .75rem;min-width:0}.smm .smm-head{justify-content:space-between}'+
    '.smm .smm-row{padding:.45rem 0;border-top:1px solid #d7e5e3}.smm .smm-row:first-of-type{border-top:0}'+
    '.smm .smm-choices{border:0;padding:0;margin:0}.smm .smm-legend{color:#315860;font-weight:700;font-size:.89rem;padding:0}'+
    '.smm .smm-rules{background:white;border:1px solid #c1d8d4;border-radius:.5rem;padding:.25rem .7rem;min-width:0;margin:0}'+
    '.smm .smm-pick,.smm .smm-field{font:inherit;display:flex;align-items:center;gap:.4rem;cursor:pointer;min-height:44px;'+
    'margin:0;padding:0;border:0;min-width:0;max-width:100%;overflow-wrap:anywhere;color:inherit}'+
    '.smm .smm-grow{flex:1 1 11rem}.smm label.smm-pick input{flex:none;width:1.25rem;height:1.25rem;min-height:0;'+
    'margin:0;padding:0;accent-color:#14605e}.smm .smm-field{font-size:.88rem;font-weight:650;flex-wrap:wrap}'+
    '.smm label.smm-field select,.smm .smm-action{box-sizing:border-box;max-width:100%;min-width:0;min-height:44px;'+
    'font:500 1rem/1.3 system-ui,sans-serif;border-radius:.47rem;border:1px solid #84a5aa;padding:.45rem .55rem;'+
    'color:#17373d;background:#fff;cursor:pointer;margin:0}.smm label.smm-field select{flex:1 1 5rem;width:auto}'+
    '.smm .smm-row .smm-grow select{min-width:min(100%,12rem)}'+
    '.smm label.smm-weight select{flex:none;width:4.7rem}.smm .smm-share{min-width:3.8rem;font-size:.9rem;text-align:end;'+
    'font-variant-numeric:tabular-nums;color:#126563}.smm .smm-hint{font-size:.9rem;line-height:1.45;color:#415e64;margin:0}'+
    '.smm .smm-action{font-weight:650;padding:.55rem .9rem;white-space:normal}'+
    '.smm .smm-main,.smm .smm-main:hover:enabled{background:#105957;border-color:#105957;color:white}'+
    '.smm .smm-action:disabled{opacity:.62;cursor:default}'+
    '.smm .smm-action:not(:disabled):hover{box-shadow:inset 0 0 0 2px #74b3ae}'+
    '.smm .smm-action:focus-visible,.smm select:focus-visible,.smm .smm-pick input:focus-visible{outline:3px solid #14739a;outline-offset:3px}'+
    '.smm .smm-guide summary{font-weight:650;color:#105957;line-height:1.5;padding:.625rem 0;cursor:pointer}'+
    '.smm .smm-guide summary:focus-visible{outline:3px solid #14739a;outline-offset:2px}'+
    '.smm .smm-guide ul{margin:.1rem 0 .6rem;padding-inline-start:1.25rem}.smm .smm-guide li+li{margin-top:.25rem}'+
    '.smm .smm-footer{margin-top:.75rem}'+
    '.smm .smm-notice{margin:0;color:#873719;font-weight:550}.smm .smm-notice:empty{display:none}'+
    '.smm .smm-dialog{padding:clamp(.55rem,2vw,1rem);background:white;color:#17373d;width:min(29rem,calc(100vw - 1rem));'+
    'max-width:none;max-height:calc(100dvh - 1rem);overflow:auto;overscroll-behavior:contain;border:1px solid #84a5aa;'+
    'border-radius:.85rem;box-sizing:border-box;margin:auto;line-height:1.45;overflow-wrap:anywhere}'+
    '.smm .smm-dialog.smm-trial{width:min(56rem,calc(100vw - 1rem))}'+
    '.smm .smm-dialog:not([open]){display:none}.smm .smm-dialog::backdrop{background:#0c252bb0}'+
    '.smm .smm-title{font-size:1.12rem;margin:0;color:#17373d}.smm .smm-prompt{margin:.65rem 0;white-space:pre-wrap}'+
    '.smm .smm-results{color:#17373d;margin:.6rem 0 0;padding:.55rem .65rem;background:#eff7f5;border-radius:.5rem}'+
    '.smm .smm-results ul{margin:.45rem 0 0;padding-inline-start:1.25rem}.smm .smm-results li+li{margin-top:.5rem}';

let moleculeInstance=0;
const moleculeFormula=name=>name.replace(/[0-9]/g,d=>'₀₁₂₃₄₅₆₇₈₉'[d]);
const moleculePercent=n=>Math.round(n*1000)/10+'%';

export function moleculeEditor({root,item,models,change}) {
    const doc=root.ownerDocument, uid='smm-'+(++moleculeInstance);
    const el=(tag,parent,text,cls)=>{
        const node=doc.createElement(tag);
        if (text) node.textContent=text;
        if (cls) node.className=cls;
        parent.append(node);
        return node;
    };
    const button=(parent,text,run,main=false)=>{
        const control=el('button',parent,text,'smm-action'+(main?' smm-main':''));
        control.type='button';
        control.addEventListener('click',run);
        return control;
    };
    const pick=(parent,text,type='checkbox')=>{
        const label=el('label',parent,null,'smm-pick');
        const input=el('input',label);
        input.type=type;
        if (type==='radio') input.name=uid+'-credit';
        el('span',label,text);
        return input;
    };
    const choose=(parent,label,choices)=>{
        const row=el('label',parent,null,'smm-field');
        el('span',row,label);
        const select=el('select',row);
        for (const [value,text] of choices) el('option',select,text).value=value;
        return select;
    };
    const panel=el('section',root,null,'smm');
    panel.setAttribute('aria-label','Molecular geometry settings');
    // The host listens for accepted edits through change(). A trial answer,
    // canceled model switch or rejected edit must not invalidate approval.
    for (const type of ['input','change']) panel.addEventListener(type,e=>e.stopPropagation());
    el('style',panel,moleculeStyles);
    // A damaged saved question must not prevent later cards from opening.
    // Leave the original key intact for recovery from a known-good copy.
    try {
        moleculeRules(item,moleculeModel(models,item.molecule));
    } catch (error) {
        const warning=el('p',panel,error.message+' Reimport the original activity or replace this question.','smm-notice');
        warning.setAttribute('role','alert');
        return {refresh(){},destroy(){panel.remove();}};
    }
    const modelRow=el('div',panel,null,'smm-choices');
    const model=choose(modelRow,'Molecule',models.map(m=>[m.name,moleculeFormula(m.name)]));
    model.parentElement.classList.add('smm-grow');
    const trial=button(modelRow,'Try as student',tryStudent,true);
    trial.setAttribute('aria-haspopup','dialog');
    const visibility=el('div',panel,null,'smm-choices');
    const lone=pick(visibility,'Show lone pairs');
    const help=el('p',visibility,null,'smm-hint smm-grow');
    help.id=uid+'-pairs';
    lone.setAttribute('aria-describedby',help.id);
    const policy=el('fieldset',panel,null,'smm-choices');
    el('legend',policy,'Scoring','smm-legend');
    const partial=pick(policy,'Partial credit','radio'), all=pick(policy,'All or nothing','radio');
    const rules=el('fieldset',panel,null,'smm-rules');
    el('legend',rules,'What earns credit','smm-legend');
    const rows={}, remembered=new Map();
    for (const key of ['shape','geometry','lone','angle']) {
        const group=el('div',rules,null,'smm-row');
        const control=key==='angle' ? choose(group,'Bond angle task',[
            ['none','No angle question'],['angle','Enter a bond angle'],['pair','Find a pair of atoms']
        ]) : pick(group,moleculeNames[key]);
        control.parentElement.classList.add('smm-grow');
        const weight=choose(group,'Weight',Array.from({length:100},(_,i)=>[i+1,String(i+1)]));
        weight.parentElement.classList.add('smm-weight');
        const share=el('span',group,null,'smm-share');
        rows[key]={control,weight,share};
        if (key!=='angle') control.onchange=()=>{
            const next=item.criteria.filter(c=>c.check!==key);
            if (control.checked) next.push(remembered.get(key) || {check:key,weight:1});
            setRules(next);
        };
        weight.onchange=()=>editRule(key==='angle'?bond()?.check:key,{weight:Number(weight.value)});
    }
    const angle=rows.angle.control, pairOption=angle.querySelector('[value=pair]');
    const bondRow=el('div',rules,null,'smm-choices');
    const tolerance=choose(bondRow,'Angle tolerance',Array.from({length:101},(_,i)=>[i/10,i?'±'+(i/10)+'°':'Exact']));
    const target=choose(bondRow,'Requested angle',[]);
    const task=el('p',rules,null,'smm-hint');
    task.id=uid+'-bond';
    angle.setAttribute('aria-describedby',task.id);
    const guide=el('details',rules,null,'smm-guide');
    el('summary',guide,'Teacher answer guide');
    const answers=el('ul',guide);
    const summary=el('p',panel,null,'smm-hint');
    const notice=el('p',panel,null,'smm-notice');
    notice.setAttribute('role','status');
    const bond=()=>item.criteria.find(c=>c.check==='pair' || c.check==='angle');
    const modelInfo=()=>moleculeModel(models,item.molecule);
    const signature=()=>JSON.stringify([item.molecule,item.showLonePairs,item.partial,item.criteria]);
    let dialog=null, dead=false;

    function commit(patch) {
        if (dead) return;
        const next={...item,...patch};
        moleculeRules(next,moleculeModel(models,next.molecule));
        Object.assign(item,patch);
        refresh();
        change();
    }
    function setRules(criteria) {
        if (!criteria.length) {
            refresh();
            notice.textContent='Keep at least one answer selected. Add another before removing this one.';
        } else commit({criteria});
    }
    function editRule(key,patch) {
        setRules(item.criteria.map(c=>c.check===key?{...c,...patch}:c));
    }
    function bondRules(check,requested) {
        const old=bond();
        const weight=old?.weight ?? remembered.get(check)?.weight ?? 1;
        const next=check==='pair'?{check,weight,target:requested}:
            {check,weight,tolerance:remembered.get('angle')?.tolerance ?? 1};
        return old?item.criteria.map(c=>c===old?next:c):[...item.criteria,next];
    }
    angle.onchange=()=>{
        if (angle.value==='none') return setRules(item.criteria.filter(c=>c!==bond()));
        const values=moleculeAngles(modelInfo()), prior=remembered.get('pair')?.target;
        setRules(bondRules(angle.value,values.includes(prior)?prior:values[0]));
    };
    tolerance.onchange=()=>editRule('angle',{tolerance:Number(tolerance.value)});
    target.onchange=()=>editRule('pair',{target:Number(target.value)});
    lone.onchange=()=>commit({showLonePairs:lone.checked});
    partial.onchange=all.onchange=()=>commit({partial:partial.checked});

    // A model switch must not silently substitute another question or key.
    model.onchange=()=>{
        if (dead) return;
        const next=moleculeModel(models,model.value), values=moleculeAngles(next), old=bond();
        if (old?.check!=='pair' || (values.length>1 && values.includes(old.target)))
            return commit({molecule:next.name});
        model.value=item.molecule;
        const popup=openDialog('Change to '+moleculeFormula(next.name)+'?',model);
        el('p',popup.node,values.length<2?'This model has only one bond angle. Choose another task to use it.':
            'This model has no '+old.target+'° angle. Choose a replacement for this question.');
        const actions=el('div',popup.node,null,'smm-choices');
        const use=(check,value)=>{
            if (dead || dialog!==popup || popup.key!==signature()) return;
            closeDialog();
            commit({molecule:next.name,criteria:bondRules(check,value)});
        };
        if (values.length>1) for (const value of values)
            button(actions,'Find a '+value+'° pair',()=>use('pair',value));
        button(actions,'Enter a bond angle',()=>use('angle'));
        button(actions,'Cancel',closeDialog);
        popup.node.showModal();
    };

    function openDialog(title,opener) {
        closeDialog();
        const node=el('dialog',panel,null,'smm-dialog');
        node.setAttribute('aria-label',title);
        const head=el('div',node,null,'smm-head');
        el('h3',head,title,'smm-title');
        const view=dialog={node,head,opener,key:signature()};
        node.addEventListener('cancel',e=>{e.preventDefault();closeDialog();});
        node.addEventListener('close',()=>{if (dialog===view) closeDialog();});
        return view;
    }
    function closeDialog() {
        if (!dialog) return;
        const view=dialog;
        dialog=null;
        view.mount?.destroy();
        if (view.node.open) view.node.close();
        view.node.remove();
        if (!dead && view.opener.isConnected) view.opener.focus({preventScroll:true});
    }

    function tryStudent() {
        if (dead) return;
        const popup=openDialog('Try as student',trial);
        popup.node.classList.add('smm-trial');
        button(popup.head,'Back to settings',closeDialog);
        const prompt=el('p',popup.node,item.prompt,'smm-prompt');
        const host=el('div',popup.node);
        const answer=el('input',popup.node);
        answer.type='text';
        answer.hidden=true;
        const footer=el('div',popup.node,null,'smm-choices smm-footer');
        const score=button(footer,'Check trial score',review,true);
        button(footer,'Done',closeDialog);
        const results=el('div',popup.node,null,'smm-results');
        results.setAttribute('role','status');
        results.setAttribute('aria-atomic','true');
        results.hidden=true;
        let checked=false;
        function review() {
            if (dialog!==popup || dead || !popup.node.open) return;
            if (popup.key!==signature()) return closeDialog();
            checked=false;
            results.hidden=false;
            results.replaceChildren();
            const invalid=host.querySelector('[aria-invalid=true]');
            if (invalid) {
                results.textContent='Correct the angle before checking your trial score.';
                invalid.focus();
                return;
            }
            const result=moleculeResult(item,answer.value,models);
            if (!result) {
                results.textContent='Check the response format and try again.';
                return;
            }
            checked=true;
            const points=Number((result.credit*item.points).toFixed(3));
            el('strong',results,points+' of '+item.points+(item.points===1?' point':' points')+
                ' ('+moleculePercent(result.credit)+')');
            el('div',results,item.partial?result.earned+' of '+result.total+' shares earned.':
                'Full credit requires every answer to be correct.');
            const list=el('ul',results);
            for (const row of result.rows) {
                const li=el('li',list);
                el('strong',li,moleculeNames[row.check]+(row.correct?' · Correct':' · No credit'));
                if (item.partial) li.append(' ('+row.weight+(row.weight===1?' share':' shares')+')');
                li.append('. '+row.detail);
            }
            results.scrollIntoView({block:'nearest'});
        }
        function invalidateScore() {
            if (!results.hidden) results.textContent='Response changed. Check the trial score again.';
            checked=false;
        }
        answer.addEventListener('input',invalidateScore);
        host.addEventListener('input',invalidateScore);
        host.addEventListener('keydown',e=>{
            if (!e.isComposing && e.key==='Enter' && e.target.matches('input[type=text]')) {
                e.preventDefault();
                e.stopPropagation();
                review();
            }
        });
        popup.refresh=()=>{
            prompt.textContent=item.prompt;
            if (checked) review();
        };
        popup.node.showModal();
        try {
            popup.mount=globalThis.FigureMolecule.mount(host,moleculeConfig(item,models),answer);
            if (!popup.mount) throw Error();
        } catch {
            score.disabled=true;
            results.hidden=false;
            results.textContent='The 3D model could not open. Reload the editor and try again.';
        }
    }

    function refresh() {
        if (dead) return;
        if (dialog && dialog.key!==signature()) closeDialog();
        notice.textContent='';
        const m=modelInfo(), values=moleculeAngles(m);
        model.value=m.name;
        lone.checked=item.showLonePairs;
        help.textContent=!m.lone.length?'There are no lone pairs on this central atom.':
            lone.checked?'Students can count the visible lone pairs.':'Lone pairs stay hidden in the student model.';
        partial.checked=item.partial;
        all.checked=!item.partial;
        const current=moleculeRules(item,m), total=current.reduce((n,c)=>n+c.weight,0);
        for (const c of current) remembered.set(c.check,c);
        const weights=item.partial && current.length>1;
        const active=bond();
        for (const [key,{control,weight,share}] of Object.entries(rows)) {
            const rule=key==='angle'?active:current.find(c=>c.check===key);
            if (key==='angle') control.value=rule?.check ?? 'none';
            else control.checked=!!rule;
            weight.parentElement.hidden=share.hidden=!rule || !weights;
            if (rule) {
                weight.setAttribute('aria-label',moleculeNames[rule.check]+' weight');
                weight.value=String(rule.weight);
                share.textContent=moleculePercent(rule.weight/total);
            }
        }
        pairOption.disabled=values.length<2;
        tolerance.parentElement.hidden=active?.check!=='angle';
        target.parentElement.hidden=active?.check!=='pair';
        if (active?.check==='angle') tolerance.value=String(active.tolerance);
        if (active?.check==='pair') {
            target.replaceChildren();
            for (const value of values) el('option',target,value+'°').value=String(value);
            target.value=String(active.target);
        }
        task.textContent=active?.check==='pair'?'Any two outer atoms forming '+active.target+'° at the center earn credit.':
            (active?'Students choose two outer atoms and enter the angle at the center. '+
                (active.tolerance?'Both limits count. ':'Use the exact angle. '):'')+
            (pairOption.disabled?'Finding a pair needs a molecule with two different angles.':'');
        task.hidden=!task.textContent;
        answers.replaceChildren();
        for (const rule of current) {
            const li=el('li',answers);
            el('strong',li,moleculeNames[rule.check]+' · ');
            if (rule.check==='angle') {
                const tolerance=rule.tolerance;
                const degree=n=>Math.round(n*10)/10+'°';
                li.append(values.map(v=>tolerance ? degree(v)+' ('+degree(Math.max(0,v-tolerance))+' to '+
                    degree(Math.min(180,v+tolerance))+')' : degree(v)).join(', '));
            } else if (rule.check==='pair') {
                const count=m.pairs.filter(p=>p[2]===rule.target).length;
                li.append(count+(count===1?' valid pair':' valid pairs')+' at '+rule.target+'°');
            } else li.append(String(rule.check==='lone'?m.lone.length:m[rule.check]));
        }
        summary.textContent=(weights?total+' shares. Each correct answer counts. ':
            current.length===1?'One answer earns full credit. ':'All answers must be correct. ')+'Rotation never affects the score.';
        trial.disabled=false;
        try {
            moleculeQuestion(item,models);
            dialog?.refresh?.();
        } catch (e) {
            closeDialog();
            notice.textContent=e.message;
            trial.disabled=true;
        }
    }
    refresh();
    return {refresh,destroy() {
        dead=true;
        closeDialog();
        panel.remove();
    }};
}
