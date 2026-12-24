import {previewQueue,zoomControl} from './stemstudio-figure-preview.js?v=6';
import {angleScan} from './stemstudio-angle-scan.js?v=2';
import {angleTotals,singleAnglePrompt,angleDirectionIssue} from './stemstudio-angle-context.js?v=2';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';
import {readyWorksheetPixels} from './stemstudio-raster.js?v=3';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const studioId=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
const directions=['Right','Lower right','Down','Lower left','Left','Upper left','Up','Upper right'];
const totals=angleTotals;
const vertex='worksheetAngle';
const validLetter=value=>typeof value==='string' && /^[a-z]$/i.test(value);
const degrees=value=>Number.isFinite(value) && value>0 && value<360 && Math.round(value*10)/10===value;

// Mirror stemStudioReasonAnglePrompt. Reopen only an existing guided
// figure, leaving the written explanation and the numeric key independent.
function reasonPart(item) {
    const {parts,responseLayout:layout,diagram}=item;
    if (diagram?.source!=='geometry-diagram' || !studioId(diagram.originalCrop?.id) ||
        !Array.isArray(parts) || parts.length!==2 || parts[0]?.type!=='number' || parts[1]?.type!=='essay' ||
        layout?.owner!==0 || !Array.isArray(layout.fields) || layout.fields.length!==2 ||
        item.referenceKey || item.variants || item.qid || item.bestOf || item.figure || item.pin ||
        !parts.every((p,i)=>typeof p.prompt==='string' && !p.diagram && !p.pin &&
            layout.fields[i]?.kind===(i?'written':'value') && Array.isArray(layout.fields[i].box) && !layout.fields[i].box.length) ||
        typeof item.prompt!=='string' || !/^(?:Complete each part\.|(?:the )?(?:diagram|figure) (?:is )?not (?:drawn accurately|(?:drawn )?to scale)\.?)$/i.test(item.prompt.trim())) return;
    let [prompt,reason]=parts.map(p=>p.prompt.trim());
    for (const [a,b] of [['(i)','(ii)'],['(a)','(b)'],['a)','b)'],['a.','b.']]) {
        if (!prompt.startsWith(a)) continue;
        if (!reason.startsWith(b)) return;
        prompt=prompt.slice(a.length).trimStart();
        reason=reason.slice(b.length).trimStart();
        break;
    }
    if (!/^(?:(?:give|state|write|provide) (?:a|the) reason(?: for your answer)?|explain your answer|justify your answer)[.:]?(?:\s*(?:_{2,}|\[blank\]))?$/i.test(reason)) return;
    prompt=prompt.replace(/\bangle (?:marked|labelled|labeled) ([a-z])\b/i,'angle $1');
    if (!/\bangle\b|∠/i.test(prompt)) return;
    const task=question({...parts[0],worksheetImport:item.worksheetImport,diagram,prompt},true);
    if (!task || task.requiredKind) return;
    const basis=item.sourceCheck?.angleBasis;
    if (!basis) return task;
    const requiredKind={square:'right',line:'straight','full-turn':'point'}[basis];
    if (requiredKind) return {...task,requiredKind};
}

// Restrict discovery to a single named angle. A bare "Find x" with only a
// numeric key also occurs in algebra, so require a deliberate manual choice.
// Neither the prompt nor the key ever chooses a relationship or a given.
function question(item,manual) {
    if (item?.type==='multipart') return reasonPart(item);
    if (!item?.worksheetImport || !['essay','number'].includes(item.type) || item.parts ||
        item.qid || item.variants || item.figure || item.diagram?.markup || item.diagram?.labels ||
        typeof item.prompt!=='string' || item.prompt.length>2000) return;
    const task=singleAnglePrompt(item.prompt);
    if (!task) return;
    const {variable}=task;
    let key=null;
    if (item.type==='number') {
        const value=item.number;
        if (item.units!=null && (typeof item.units!=='string' || item.units.trim())) return;
        if (value!=null && !(typeof value==='string' && !value.trim())) {
            if (!['string','number'].includes(typeof value) || !/^\d{1,3}(?:\.\d+)?$/.test(String(value).trim())) return;
            key=Number(value);
        }
    }
    if (item.referenceKey!=null && typeof item.referenceKey!=='string') return;
    if (item.referenceKey?.trim()) {
        const ref=item.referenceKey.trim().match(/^(?:([a-z])\s*=\s*)?(\d{1,3}(?:\.\d+)?)\s*(?:°|degrees?)\.?$/i);
        if (!ref || ref[1] && ref[1]!==variable || item.type==='number' && Number(ref[2])!==key) return;
        key=Number(ref[2]);
    } else if (!manual && !task.requiredKind && !/\b(?:angle|degrees)\b|∠/i.test(item.prompt)) return;
    if (key!==null && !degrees(key)) return;
    return {...task,key};
}

// This patch stays private to the teacher. Do not overwrite a rubric, a
// different unknown, or a grading rule that needs its own editor.
export function angleAnswerChange(item,value) {
    if (item?.type==='multipart') return; // Never replace one part without reviewing the reason.
    const task=question(item,true);
    if (!task || !degrees(value) || task.key===value || Object.hasOwn(item,'sketch') ||
        item.rubric && (typeof item.rubric!=='string' || item.rubric.trim()) ||
        item.hintNotes || item.sigfigs || item.exactUnit || item.fractionOrDecimal) return;
    const change=item.type==='number'?{number:String(value)}:{};
    if (item.type==='essay' || item.referenceKey?.trim()) change.referenceKey=task.variable+' = '+value+'°';
    return change;
}

// Solve in integer tenths. The key is used only for the teacher's comparison.
// A bound verSHion angle keeps its label inside the sector as the rays move.
export function angleRedrawSpec({kind,givens,variable,position,start,clockwise}) {
    if (typeof kind!=='string' || !Object.hasOwn(totals,kind)) throw Error('Choose the relationship shown on the worksheet.');
    if (!validLetter(variable) || !Array.isArray(givens) || givens.length<1 || givens.length>3 ||
        !Number.isInteger(position) || position<0 || position>givens.length ||
        !Number.isInteger(start) || start<0 || start>=directions.length || typeof clockwise!=='boolean')
        throw Error('Check the starting ray, order and number of printed angles.');
    if (kind==='right' && givens.includes('square'))
        throw Error('A single square already fills a right angle. Check the outer angle and the printed values.');
    if (!Array.from(givens).every(value=>value==='square' || degrees(value)))
        throw Error('Enter each printed angle in degrees, using at most one decimal place.');
    const tenths=value=>value==='square'?900:Math.round(value*10);
    const missing=(totals[kind]*10-givens.reduce((sum,value)=>sum+tenths(value),0))/10;
    if (missing<=0) throw Error('The printed angles must add up to less than '+totals[kind]+'°.');
    const spans=givens.slice();
    spans.splice(position,0,missing);
    if (spans.includes(180)) throw Error('For a half turn at a point, keep the worksheet image. The side of a 180° arc is ambiguous.');
    const labels=spans.map((value,i)=>value==='square'?'a right angle marked with a square':(i===position?variable:value)+'°');
    const ink='#20364b',accent='#0a5c9c';
    const point=deg=>[Math.cos(deg*Math.PI/180),Math.sin(deg*Math.PI/180)];
    const angles=[],rays=[],bounds=[[0,0]];
    const sign=clockwise?1:-1;
    let bearing=start*45,length=228;
    for (const [i,span] of spans.entries()) {
        const from=point(bearing);
        rays.push(from);
        const close=kind==='point' && i===givens.length;
        const sector={vertex,from:'ray'+i,to:'ray'+(close?0:i+1)};
        // The symbol is itself a printed given. Keep a literal 90° label
        // distinct, and never use the square to mark the unknown.
        if (span==='square') {
            angles.push({...sector,right:true,radius:23,color:ink});
            bearing+=sign*90;
            continue;
        }
        const to=point(bearing+sign*span),middle=point(bearing+sign*span/2);
        // Leave space for the whole text box against both rays. Include
        // label extents in the crop, especially for diagonal and reflex angles.
        const label=labels[i],size=label.length>4?24:27;
        const w=size*0.35*label.length+3,h=size*0.75;
        const clearance=([x,y])=>Math.abs(y)*w+Math.abs(x)*h+5;
        const radius=span>=180?122:Math.max(122,Math.ceil(Math.max(clearance(from),clearance(to))/Math.sin(span*Math.PI/360)));
        if (radius>400) throw Error('This angle is too narrow for a readable label. Keep the worksheet image.');
        length=Math.max(length,radius+48);
        const [x,y]=middle.map(v=>v*radius);
        bounds.push([x-w,y-h],[x+w,y+h]);
        if (i===position) {
            for (let j=0;j<=16;j++) bounds.push(point(bearing+sign*span*j/16).map(v=>v*64));
        }
        angles.push({...sector,arcs:i===position?1:0,
            radius:64,reflex:span>180,color:accent,label,label_size:size,label_radius:radius,
            label_color:i===position?accent:ink});
        bearing+=sign*span;
    }
    if (kind!=='point') rays.push(point(bearing));
    if (kind==='right') angles.push({vertex,from:'ray0',to:'ray'+spans.length,right:true,radius:23,color:ink});
    const ends=rays.map(ray=>ray.map(v=>v*length));
    bounds.push(...ends);
    const range=[0,1].map(i=>bounds.map(pair=>pair[i]));
    const origin=range.map(values=>22-Math.floor(Math.min(...values)+1e-6));
    const [width,height]=range.map((values,i)=>origin[i]+Math.ceil(Math.max(...values)-1e-6)+22);
    const nodes={[vertex]:origin},segments=[];
    for (const [i,end] of ends.entries()) {
        nodes['ray'+i]=end.map((v,k)=>Number((origin[k]+v).toFixed(4)));
        segments.push({from:vertex,to:'ray'+i,color:ink,width:3});
    }
    const description={right:'A right angle marked with a square',straight:'A straight line',point:'A full turn around a point'};
    const alt=description[kind]+'. Starting with the ray pointing '+directions[start].toLowerCase()+
        ' and moving '+(clockwise?'clockwise':'counterclockwise')+', the adjacent angles are '+labels.join(', ')+'.';
    return {missing,spec:{source:'geometry-diagram',alt,
        params:{width,height,font:'Sans',diagram:JSON.stringify({nodes,segments,angles})}}};
}

// Recover the controls from the actual geometry. Never save a second copy
// of the answer, or regenerate over freehand changes to a teacher's figure.
function recover(figure,checkOnly=false) {
    const params=figure?.params;
    if (figure?.source!=='geometry-diagram' || typeof params?.diagram!=='string' ||
        !params.diagram.includes(vertex)) return;
    try {
        const drawing=JSON.parse(params.diagram);
        const {angles,nodes}=drawing;
        if (!Array.isArray(angles) || angles.length<2 || angles.length>5) return;
        const last=angles.at(-1);
        const kind=last?.right && last.from==='ray0'?'right':last?.to==='ray0'?'point':'straight';
        const labels=angles.slice(0,kind==='right'?-1:angles.length)
            .map(angle=>angle.right?'square':angle.label.slice(0,-1));
        const position=labels.findIndex(validLetter);
        const variable=labels.splice(position,1)[0],givens=labels.map(label=>label==='square'?label:Number(label));
        const [x,y]=nodes[vertex];
        const start=(Math.round(Math.atan2(nodes.ray0[1]-y,nodes.ray0[0]-x)*4/Math.PI)+8)%8;
        for (const clockwise of [false,true]) {
            const settings={kind,givens,variable,position,start,clockwise};
            const {spec,missing}=angleRedrawSpec(settings);
            if (spec.params.width!==Number(params.width) || spec.params.height!==Number(params.height)) continue;
            if (spec.params.diagram===params.diagram && params.font===spec.params.font)
                return {settings,spec,missing};
            // A line style or font change in the regular geometry editor
            // leaves the math intact. Keep it out of guided regeneration.
            if (checkOnly) {
                const geometry=raw=>JSON.stringify(raw,(key,value)=>
                    ['color','label_color','style','width','arrows'].includes(key)?undefined:value);
                if (geometry(drawing)===geometry(JSON.parse(spec.params.diagram))) return {settings,spec,missing};
            }
        }
    } catch { /* Unsupported edits remain in the regular geometry editor. */ }
}

export function angleDrawing(item,manual=false) {
    const figure=item?.diagram;
    if (!studioId(figure?.id)) return;
    const task=question(item,manual || !!figure.source);
    if (!task) return;
    if (!figure.source) {
        if (!figure.originalCrop && !figure.params) return {...task,crop:figure};
        return;
    }
    const saved=recover(figure);
    if (saved && studioId(figure.originalCrop?.id) && figure.alt===saved.spec.alt &&
        saved.settings.variable===task.variable) return {...task,crop:figure.originalCrop,...saved};
}

function conditionConflict(task,kind,sectors) {
    if (task.requiredKind && kind && task.requiredKind!==kind)
        return 'The outer angle conflicts with the student prompt. Check the directions before applying.';
    if (task.requiredCount && task.requiredCount!==sectors)
        return 'The student prompt specifies '+task.requiredCount+' angles, including the unknown. Check Printed values.';
    return '';
}

function discrepancy(value,key,variable) {
    if (key===null) return 'The drawing gives '+variable+' = '+value+'°. There is no answer yet.';
    return value===key?'':'The drawing gives '+variable+' = '+value+'°. The current answer is '+key+'°. Check the givens or correct the answer.';
}

export function angleRedrawKeyCheck({card,item,review,approval,node}) {
    if (!item.diagram || (item.diagram.source && item.diagram.source!=='geometry-diagram')) return;
    const note=node('span',null,review);
    note.setAttribute('role','status');
    function check() {
        if (!item.diagram?.source) {
            const issue=angleDirectionIssue(item);
            holdApproval(approval,'angle',!!issue);
            note.hidden=!issue;
            note.textContent=issue;
            return;
        }
        const raw=item.diagram?.params?.diagram;
        note.hidden=true;
        if (typeof raw!=='string' || !raw.includes(vertex)) return;
        try {
            if (!Object.hasOwn(JSON.parse(raw)?.nodes??{},vertex)) return;
        } catch { /* An incomplete drawing still needs review. */ }
        const saved=recover(item.diagram,true),task=question(item,true);
        const issue=!saved?'The angle drawing changed. Restore the worksheet image to rebuild the angles.':
            !task || saved.settings.variable!==task.variable?'Check the angle letter, prompt and answer. Use one angle in degrees without variants or required units.':
            conditionConflict(task,saved.settings.kind,saved.settings.givens.length+1) || discrepancy(saved.missing,task.key,task.variable);
        holdApproval(approval,'angle',!!issue);
        note.hidden=!issue;
        note.textContent=issue;
    }
    card.addEventListener('input',check);
    card.addEventListener('studio-edit',check);
    check();
}

export function angleRedrawControls({root,node,field,button,api,imageUrl,item,card,actions,active,apply,manual=false}) {
    // A malformed answer may be corrected in the card without a redraw of
    // the editor. Keep listening for that edit but never act on a substitute.
    const initial=angleDrawing(item,manual) || angleDrawing({...item,referenceKey:'',number:''},manual);
    if (!initial) return;
    const launch=button(initial.settings?'Edit angles':'Build editable angles',actions,()=>{
        const current=angleDrawing(item,manual);
        if (!active() || !current) return;
        const {crop,settings,variable,key}=current;
        const original=JSON.stringify(item);
        const valid=()=>active() && JSON.stringify(item)===original;
        const stale='Question changed. Close and reopen the comparison.';
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Match the angles');
        const top=node('div',null,dialog);
        top.className='studio-section-heading';
        const title=node('h2','Match angles',top);
        title.tabIndex=-1;
        title.autofocus=true;
        button('Cancel',top,()=>dialog.close());
        const warning=node('div',null,dialog);
        warning.setAttribute('aria-live','polite');
        node('p','Adjacent angles only. Verify 90° from a square mark or written directions.',dialog).style.marginBlock='.35rem';
        if (current.requiredKind) node('p',item.prompt,dialog);
        const grid=node('div',null,dialog);
        grid.className='studio-redraw-grid';
        // Keep both drawings in view on phones. Enlarging either gives
        // it a full row for panning with a finger or the arrow keys.
        grid.style.gridTemplateColumns='repeat(2,minmax(0,1fr))';
        const [source,placeholderImage]=['Worksheet image','Student drawing'].map((label,i)=>{
            const group=node('div',null,grid);
            group.className='studio-edit-preview';
            group.setAttribute('role','group');
            group.setAttribute('aria-label',label);
            node('h3',i?'Student':'Worksheet',group);
            const image=node('img');
            image.alt=label;
            zoomControl(group,image,node,button);
            const viewport=image.parentElement;
            const fit=()=>{
                const enlarged=viewport.classList.contains('studio-enlarged');
                group.style.gridColumn=enlarged?'1 / -1':'';
                viewport.querySelector('img').style.height=enlarged?'':'min(40vw,27dvh,18rem)';
            };
            group.querySelector('.studio-zoom').addEventListener('click',fit);
            fit();
            return image;
        });
        let preview=placeholderImage;
        source.alt=crop.alt || 'Worksheet image';
        source.src=imageUrl(crop.id);
        const panel=preview.parentElement.parentElement;
        const zoom=panel.querySelector('.studio-zoom');
        const placeholder=node('p',null,panel);
        const controls=node('div',null,dialog);
        const setup=node('div',null,controls);
        setup.className='studio-fields';
        setup.style.gridTemplateColumns='repeat(auto-fit,minmax(min(calc(50% - .5rem),7.3rem),1fr))';
        const kind=field(setup,'Outer angle',settings?.kind??'',resize,{choices:{
            '':'Choose relationship',right:'Right angle · 90°',straight:'Straight line · 180°',point:'Around a point · 360°'
        }});
        kind.parentElement.style.gridColumn='span 2';
        const count=field(setup,'Printed values',settings?.givens.length??((current.requiredCount??2)-1),resize,
            {choices:{1:'One',2:'Two',3:'Three'}});
        const entries=[0,1,2].map(i=>{
            const group=node('div',null,setup);
            group.style.minWidth='0';
            const name='Given '+(i+1);
            const value=settings?.givens[i];
            const input=field(group,name+' (°)',value==='square'?90:value??'',update,
                {type:'number',min:0.1,max:359.9,step:0.1});
            input.parentElement.style.marginBlock='0';
            input.setAttribute('aria-label',name+' (degrees)');
            input.inputMode='decimal';
            let previous='';
            const square=field(group,'Square mark',value==='square',checked=>{
                if (checked) previous=input.value;
                input.value=checked?'90':previous;
                resize();
            },{type:'checkbox'});
            square.setAttribute('aria-label','Square mark for '+name);
            square.parentElement.prepend(square);
            square.parentElement.style.marginBlock='0';
            square.parentElement.style.minHeight='44px';
            return {group,input,square};
        });
        const visible=()=>entries.slice(0,Number(count.value));
        const hasSquare=()=>visible().some(entry=>entry.square.checked);
        const squareHelp=node('p',null,controls);
        squareHelp.style.marginBlock='.35rem';
        for (const label of setup.children) label.style.marginBlock='.35rem';
        let more=controls;
        if (window.matchMedia('(max-width: 48rem)').matches) {
            more=node('details',null,controls);
            const summary=node('summary','Match direction and position of '+variable,more);
            summary.style.cursor='pointer';
            summary.style.paddingBlock='.55rem';
        }
        const orientation=node('div',null,more);
        orientation.className='studio-fields';
        orientation.style.alignItems='end';
        const start=field(orientation,'First ray',settings?.start??0,update,{choices:directions});
        const order=field(orientation,'Read angles',settings?.clockwise?'cw':'ccw',update,
            {choices:{ccw:'Counterclockwise',cw:'Clockwise'}});
        const position=field(orientation,'Position of '+variable,settings?.position??1,update,
            {choices:['First','Second','Third','Fourth']});
        // Keep the observed count outside the collapsible orientation controls.
        // A noisy scan is advisory. Only the teacher decides which marks are rays.
        const observed=node('p',null,controls);
        observed.setAttribute('aria-live','polite');
        observed.style.marginBlock='.5rem';
        let detection;
        async function inspectSource() {
            if (detection===undefined && dialog.open && source.complete && source.naturalWidth) {
                const pixels=await readyWorksheetPixels(source);
                if (!dialog.open || detection!==undefined || !pixels) return detection;
                detection=angleScan(pixels) || null;
                reviewChecks();
            }
            return detection;
        }
        function drawnRays() {
            return Number(count.value)+(kind.value==='point'?1:2);
        }
        function countMismatch() {
            return !!(kind.value && detection && detection.rays.length!==drawnRays());
        }
        function needsEvidence() {
            return kind.value==='right' && current.requiredKind!=='right';
        }
        // This reads the already displayed crop locally. A suggestion
        // cannot set the outer angle, label order, givens or answer.
        let suggestion,scanRevision=0;
        const match=button('Match orientation',orientation,async()=>{
            const revision=++scanRevision;
            match.disabled=true;
            scanNote.hidden=false;
            suggestion=null;
            accept.hidden=true;
            scanNote.textContent='Checking the worksheet image…';
            try { await source.decode(); } catch { /* Manual controls still work. */ }
            const result=await inspectSource();
            if (revision!==scanRevision || !dialog.open) return;
            match.disabled=false;
            if (!valid()) { scanNote.textContent=stale; return; }
            suggestion=result;
            if (!suggestion) {
                scanNote.textContent='No clear set of adjacent rays found. Set the first ray and direction by hand.';
                return;
            }
            const {start,clockwise}=suggestion;
            scanNote.textContent='Start at the ray pointing '+directions[start].toLowerCase()+
                ' and read '+(clockwise?'clockwise':'counterclockwise')+'. Check the order and marks on the worksheet.';
            accept.hidden=false;
        });
        match.style.marginBottom='.65rem';
        const scanNote=node('p',null,more);
        scanNote.setAttribute('aria-live','polite');
        scanNote.hidden=true;
        const accept=button('Use suggested orientation',more,()=>{
            if (!suggestion || !dialog.open || !valid()) return;
            start.value=suggestion.start;
            order.value=suggestion.clockwise?'cw':'ccw';
            update();
            start.focus();
        });
        accept.hidden=true;
        const status=node('p',null,dialog);
        status.setAttribute('role','status');
        status.style.marginBlock='.5rem';
        if (item.pin) node('p','Changing the drawing clears the answer position.',dialog);
        const checks=node('div',null,dialog);
        function confirmation(text) {
            const input=field(checks,text,false,reviewChecks,{type:'checkbox'});
            input.parentElement.prepend(input);
            return input;
        }
        const correction=confirmation('Use calculated answer');
        const valueLabel=node('span','',correction.parentElement);
        const evidence=confirmation('I verified a square mark or written directions for 90°.');
        const squareEvidence=confirmation('I checked that each square marks one given angle between neighboring rays.');
        const override=confirmation('I checked the original and my ray count is correct despite the scan.');
        const confirm=confirmation('I checked the rays, labels and angle marks.');
        function reviewed() {
            return ready && (!ready.change || correction.checked) && confirm.checked && (!needsEvidence() || evidence.checked) && (!hasSquare() || squareEvidence.checked) &&
                (!countMismatch() || override.checked);
        }
        function reviewChecks() {
            const mismatch=countMismatch();
            observed.hidden=!detection;
            if (detection) {
                const message='Found '+detection.rays.length+' rays in the image.'+
                    (mismatch?' Your drawing has '+drawnRays()+'. Check Printed values and the unknown before continuing.':'');
                if (observed.textContent!==message) observed.textContent=message;
            }
            evidence.parentElement.hidden=!needsEvidence();
            squareEvidence.parentElement.hidden=!hasSquare();
            override.parentElement.hidden=!mismatch;
            correction.disabled=correction.parentElement.hidden=!ready?.change;
            const enabled=ready && (!ready.change || correction.checked);
            for (const input of [evidence,squareEvidence,override,confirm]) {
                input.disabled=!enabled || input.parentElement.hidden;
                if (input.disabled) input.checked=false;
            }
            use.textContent=ready?.answerOnly?'Apply answer only':'Apply angle drawing';
            use.disabled=!reviewed();
        }
        const buttons=node('div',null,dialog);
        buttons.className='studio-actions';
        button('Cancel',buttons,()=>dialog.close());
        const retry=button('Retry preview',buttons,update);
        let ready;
        const use=button('Apply angle drawing',buttons,async()=>{
            if (!reviewed() || use.disabled || !dialog.open) return;
            if (!valid()) { status.textContent=stale; return; }
            const proposal=ready;
            const {spec,change,answerOnly}=proposal;
            controls.inert=checks.inert=use.disabled=true;
            status.textContent=answerOnly?'Checking the saved drawing…':'Saving drawing…';
            try {
                const {id}=await api('renderFigure',{id:spec.source,params:spec.params});
                if (!dialog.open || ready!==proposal) return;
                if (!valid()) { status.textContent=stale; return; }
                if (!studioId(id)) throw Error('Could not save the drawing. Try again.');
                if (answerOnly && item.diagram.id!==id)
                    throw Error('The saved image no longer matches the drawing. Restore the worksheet image and rebuild the angles.');
                dialog.close();
                apply(crop,answerOnly?null:{...spec,id},change);
            } catch (error) {
                if (!dialog.open || ready!==proposal) return;
                controls.inert=checks.inert=false;
                reviewChecks();
                status.textContent=error.message;
            }
        });
        use.className='studio-primary';
        const queue=previewQueue(async proposal=>{
            const {spec}=proposal;
            const {png}=await api('renderFigure',{id:spec.source,params:spec.params,preview:true});
            if (!dialog.open) return;
            if (!source.naturalWidth && source.complete) source.src=imageUrl(crop.id);
            // Firefox can reject decode() when an earlier image URL is
            // restored on the same element. Decode separately and swap
            // only the latest finished preview into the zoomable viewport.
            const image=node('img');
            image.src='data:image/png;base64,'+png;
            image.alt=spec.alt;
            await Promise.all([source.decode(),image.decode()]);
            if (dialog.open) await inspectSource();
            return {...proposal,image};
        },proposal=>{
            if (!dialog.open || !proposal) return;
            const {spec,missing,image}=proposal;
            image.style.height=preview.style.height;
            preview.replaceWith(image);
            preview=image;
            zoom.hidden=preview.parentElement.hidden=false;
            placeholder.hidden=true;
            const issue=discrepancy(missing,key,variable);
            const unchanged=spec.params.diagram===current.spec?.params.diagram;
            status.textContent=issue || (unchanged?'Current drawing. Change a setting to edit.':
                'Answer matches. Original and grading kept.');
            const change=issue && angleAnswerChange(item,missing);
            if (change) {
                valueLabel.textContent=' '+variable+' = '+missing+'°';
                ready={spec,change,answerOnly:unchanged};
            } else if (!issue && !unchanged) ready={spec};
            reviewChecks();
        },()=>{
            status.textContent='Could not display both images. Check the values or keep the worksheet image.';
            placeholder.textContent='Preview unavailable.';
            retry.hidden=false;
        },200);
        function resize() {
            const n=Number(count.value);
            const allowSquare=kind.value==='straight' || kind.value==='point';
            for (const [i,{group,input,square}] of entries.entries()) {
                group.hidden=i>=n;
                square.parentElement.hidden=!allowSquare && !square.checked;
                square.disabled=group.hidden || square.parentElement.hidden;
                input.disabled=group.hidden || square.checked;
                input.required=!input.disabled;
            }
            squareHelp.hidden=!allowSquare && !hasSquare();
            if (Number(position.value)>n) position.value=n;
            for (const option of position.options) option.hidden=option.disabled=Number(option.value)>n;
            update();
        }
        function update() {
            warning.textContent='';
            queue.cancel();
            scanRevision++;
            match.disabled=false;
            suggestion=null;
            scanNote.hidden=accept.hidden=true;
            match.hidden=kind.value==='point';
            ready=null;
            correction.checked=evidence.checked=squareEvidence.checked=override.checked=confirm.checked=false;
            squareHelp.textContent=(visible().some(({input,square})=>!square.checked && input.valueAsNumber===90)
                ? 'A typed 90° prints a number. Choose Square mark for the symbol.'
                : 'Count each square as one printed value.')+' Keep the worksheet image if a square spans several angles or any given is missing.';
            reviewChecks();
            retry.hidden=true;
            zoom.hidden=preview.parentElement.hidden=true;
            placeholder.hidden=false;
            placeholder.textContent='Enter the printed angles below.';
            const conflict=conditionConflict(current,kind.value,Number(count.value)+1);
            if (conflict) {
                status.textContent=conflict;
                placeholder.textContent='Check the student prompt.';
                return;
            }
            let proposal;
            try {
                proposal=angleRedrawSpec({variable,kind:kind.value,start:Number(start.value),
                    clockwise:order.value==='cw',position:Number(position.value),
                    givens:visible().map(({input,square})=>square.checked?'square':input.valueAsNumber)});
            } catch (error) { status.textContent=error.message; return; }
            status.textContent=placeholder.textContent='Drawing angles…';
            queue.schedule(proposal);
        }
        dialog.onclose=()=>{ queue.cancel(); dialog.remove(); };
        dialog.showModal();
        resize();
        source.decode().then(()=>{ if (dialog.open) inspectSource(); },()=>{ /* Missing crops block preview. */ });
        // Protect a key-only edit too. Reviewing the rays alone is a no-op.
        const signature=()=>JSON.stringify([kind.value,start.value,order.value,position.value,correction.checked,
            visible().map(({input,square})=>square.checked?'square':input.validity.badInput ? null :
                input.value==='' ? '' : input.valueAsNumber)]);
        const opened=signature();
        protectDialogChanges(dialog,()=>signature()!==opened,warning);
    });
    launch.setAttribute('aria-haspopup','dialog');
    const refresh=()=>{ launch.hidden=!angleDrawing(item,manual); };
    card.addEventListener('input',refresh);
    card.addEventListener('studio-edit',refresh);
    refresh();
    return launch;
}
