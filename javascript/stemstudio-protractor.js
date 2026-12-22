// Shared by Studio and the offline book editor. A learner receives only
// the explicit public angle settings and, for measurements, a source image.
const angleInt=(value,min,max)=>Number.isInteger(value) && value>=min && value<=max;
const angleFields=(object,fields)=>Boolean(object && typeof object==='object' && !Array.isArray(object) &&
    Object.keys(object).length===fields.length && fields.every(name=>Object.hasOwn(object,name)));
export function anglePrompt(value) {
    return 'Draw '+([8,11,18].includes(value) || (value>=80 && value<=89)?'an ':'a ')+value+'° angle.';
}
const angleDescription=text=>typeof text==='string' && /[^\s\u0085]/u.test(text) && !text.includes('\0') &&
    Array.from(text).length<=500 && !/[\x01-\x08\x0b\x0c\x0e-\x1f\x7f\ud800-\udfff]/u.test(text);
// Keep in step with the server's stemStudioAngleQuestion. Activity import
// checks and removes the envelope before saving the draft.
const angleItemFields=new Set(['type','title','prompt','points','librarySection','angle','target','tolerance',
    'near','targetImage','worksheetImport','approved','sourceLabel','sourceWarning','sourcePage',
    'answerVerified','verified','verification','format']);

export function newAngleQuestion() {
    return {type:'figureangle',title:'Draw an angle',points:1,prompt:anglePrompt(60),
        angle:{mode:'draw',start:30,side:'right',scale:'double',step:1,readout:false},
        target:60,tolerance:0};
}

export function validAngle(item) {
    if (item?.type!=='figureangle' || Array.isArray(item) || Object.keys(item).some(k=>!angleItemFields.has(k)) ||
        (Object.hasOwn(item,'format') && item.format!=='figure-activity-8')) return false;
    const {angle,target,tolerance}=item;
    if (!angleFields(angle,['mode','start','side','scale','step','readout']) ||
        !['draw','measure'].includes(angle.mode) || !['right','left'].includes(angle.side) ||
        !['single','double','ticks'].includes(angle.scale) || ![1,5].includes(angle.step) ||
        typeof angle.readout!=='boolean' || !angleInt(angle.start,0,180) || angle.start%angle.step!==0 ||
        !angleInt(target,0,180) || target%angle.step!==0 ||
        !angleInt(tolerance,0,Math.max(target,180-target)-1)) return false;
    if (Object.hasOwn(item,'near')) {
        if (!angleFields(item.near,['tolerance','percent']) ||
            !angleInt(item.near.tolerance,tolerance+1,180) || !angleInt(item.near.percent,1,99)) return false;
    }
    if (angle.mode==='draw') return !Object.hasOwn(item,'targetImage');
    const image=item.targetImage;
    return angle.step===1 && angleFields(image,['id','alt']) && typeof image.id==='string' &&
        /^[a-z0-9-]{1,90}$/.test(image.id) && angleDescription(image.alt);
}

function angleResponse(text,step) {
    if (typeof text!=='string') return null;
    const match=text.match(/^\s*(0|[1-9][0-9]{0,2})\s*(?:°\s*)?$/u);
    if (!match) return null;
    const value=Number(match[1]);
    return value<=180 && value%step===0?value:null;
}

function angleShare(item,value) {
    const difference=Math.abs(item.target-value);
    if (difference<=item.tolerance) return 1;
    return item.near && difference<=item.near.tolerance ? item.near.percent/100 : 0;
}

export function angleCredit(item,text) {
    if (!validAngle(item)) return 0;
    const response=angleResponse(text,item.angle.step);
    return response===null?0:angleShare(item,response);
}

function angleStyles() {
    if (document.querySelector('style[data-angle-editor]')) return;
    const style=document.createElement('style');
    style.dataset.angleEditor='';
    style.textContent=[
        '.studio-angle-editor{min-width:0;line-height:1.45;overflow-wrap:anywhere;margin:1rem 0}',
        '.studio-angle-editor [hidden]{display:none!important}',
        '.studio-angle-editor .ae-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,20rem),1fr));gap:.8rem;align-items:start}',
        '.studio-angle-editor .ae-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,max(12rem,45%)),1fr));gap:.65rem;margin:.55rem 0;align-items:end}',
        '.studio-angle-editor :is(.ae-settings,.studio-angle-trial,.ae-fields>label){min-width:0}',
        '.studio-angle-editor .ae-settings>fieldset{margin:.7rem 0;padding:.75rem;border:1px solid var(--stem-border,#b3bfc6);border-radius:.65rem;min-width:0}',
        '.studio-angle-editor .ae-settings legend{font-weight:700;padding:0 .35rem}',
        '.studio-angle-editor .ae-settings label,.studio-angle-editor .ae-response label{display:block;margin:0;font-weight:600}',
        '.studio-angle-editor :is(.ae-settings,.ae-response) :is(input:not([type=checkbox]),select,textarea){display:block;min-width:0;width:100%;max-width:100%;min-height:44px;margin:.25rem 0 0;padding:.45rem;box-sizing:border-box;font:inherit}',
        '.studio-angle-editor .ae-settings label.ae-toggle{display:flex;align-items:center;gap:.6rem;min-height:44px;cursor:pointer}',
        '.studio-angle-editor .ae-toggle input{flex:0 0 auto;min-height:1.1rem;min-width:1.1rem}',
        '.studio-angle-editor .ae-actions{display:flex;gap:.45rem;flex-wrap:wrap;margin:.4rem 0}',
        '.studio-angle-editor .ae-actions button{flex:1 1 12rem;min-height:44px;max-width:100%;white-space:normal}',
        '.studio-angle-editor .ae-response{margin-top:.65rem}',
        '.studio-angle-editor button.ae-jump{display:none;min-height:44px;white-space:normal;width:100%}',
        '.studio-angle-editor.ae-stacked button.ae-jump{display:block}',
        '.studio-angle-editor [aria-invalid=true]{outline:2px solid #b1251d;outline-offset:1px}',
        '.studio-angle-editor .ae-warning:not(:empty){background:#fff1da;color:#6f3403;border-radius:.4rem;padding:.5rem;margin:.4rem 0}',
        '.studio-angle-editor .ae-error:not(:empty){background:#fce9e9;color:#891a16;padding:.6rem;border-radius:.4rem}',
        '.studio-angle-editor .ae-band{position:relative;display:flex;height:.8rem;border-radius:.4rem;background:#d7dfe3;margin:.9rem 0 .35rem}',
        '.studio-angle-editor .ae-band>span{position:absolute;inset-block:0;min-width:3px;border-radius:.3rem}',
        '.studio-angle-editor .ae-axis{display:flex;justify-content:space-between;font-size:.85em}',
        '.studio-angle-editor .ae-score{font-weight:600;min-height:1.5rem;padding:.45rem 0}',
        '.studio-angle-editor .ae-key{font-weight:600;margin:.4rem 0}',
        '.studio-angle-editor .ae-help{display:block;margin:.4rem 0;font-size:.92em}',
        '.studio-angle-editor :focus-visible{outline:3px solid var(--stem-action,#2457a7);outline-offset:2px}'
    ].join('\n');
    document.head.append(style);
}

export function angleEditor({item,card,node,button,field,changed,imageUrl,promptInput,pointsInput,
        pendingChanged=()=>{},drawOnly=false}) {
    if (!validAngle(item) || (drawOnly && item.angle.mode!=='draw')) throw Error('Check the protractor settings before editing.');
    angleStyles();
    const draw=item.angle.mode==='draw';
    const add=(tag,parent,text,style)=>{
        const el=node(tag,text??null,parent);
        if (style) el.className=style;
        return el;
    };
    const root=add('div',card,null,'studio-angle-editor');
    const grid=add('div',root,null,'ae-grid');
    const settings=add('div',grid,null,'ae-settings');
    const trial=add('div',grid,null,'studio-angle-trial');
    function jump(parent,label,section) {
        // A narrow card stacks the full grading pane above the instrument.
        // Move keyboard focus too, without summoning the phone keyboard.
        section.tabIndex=-1;
        section.setAttribute('role','group');
        section.setAttribute('aria-label',section===settings?'Protractor settings':'Protractor trial');
        const control=button(label,parent,()=>{
            const focus=section===settings?(invalid||settings):trial;
            focus.focus({preventScroll:true});
            focus.scrollIntoView({block:'start'});
        });
        control.classList.add('ae-jump');
    }
    jump(settings,'Go to trial',trial);
    const section=text=>{
        const block=add('fieldset',settings);
        add('legend',block,text);
        return block;
    };
    const fields=parent=>add('div',parent,null,'ae-fields');
    const whole=(parent,label,min,max)=>field(parent,label,'',null,{type:'number',min,max,step:1});
    const option=(parent,label,choices)=>field(parent,label,'',null,{choices});
    const toggle=(parent,label)=>{
        const box=field(parent,label,false,null,{type:'checkbox'});
        box.parentElement.prepend(box);
        box.parentElement.classList.add('ae-toggle');
        return box;
    };
    const setup=section('Student protractor');
    const display=fields(setup);
    const start=whole(display,'Starting angle in degrees',0,180);
    const side=option(display,'Baseline',{right:'From the right',left:'From the left'});
    const scale=option(display,'Scale markings',{single:'One direction',double:'Both directions',ticks:'Ticks only'});
    const step=draw?option(display,'Snap step in degrees',{1:'Every 1°',5:'Every 5°'}):null;
    const readout=toggle(setup,'Show angle reading');
    const help=add('small',setup,null,'ae-help');
    const alt=draw?null:field(setup,'Student image description',item.targetImage.alt,null,{rows:2});
    if (alt) add('small',setup,'Describe the diagram without stating the answer.','ae-help');

    const grading=section('Teacher answer and credit');
    const correct=fields(grading);
    const target=whole(correct,'Correct angle in degrees',0,180);
    const tolerance=whole(correct,'Full-credit tolerance in degrees',0,179);
    const partial=toggle(grading,'Give partial credit for close answers');
    const secondary=fields(grading);
    const outer=whole(secondary,'Near-credit tolerance in degrees',1,180);
    const percent=whole(secondary,'Near credit percent',1,99);
    const error=add('div',grading,null,'ae-error');
    error.setAttribute('role','alert');
    const fix=add('div',grading,null,'ae-actions');
    button('Restore saved settings',fix,refresh);
    const summary=add('div',grading);
    const band=add('div',summary,null,'ae-band');
    band.setAttribute('aria-hidden','true');
    const axis=add('div',summary,null,'ae-axis');
    axis.setAttribute('aria-hidden','true');
    for (const value of [0,90,180]) add('span',axis,value+'°');
    const full=add('div',summary,null,'ae-key');
    const close=add('div',summary);
    const advice=add('div',summary,null,'ae-warning');

    add('strong',trial,'Try an answer');
    const instructions=add('small',trial,null,'ae-help');
    const host=add('div',trial);
    const response=add('div',trial,null,'ae-response');
    const box=field(response,'Trial answer in degrees','',null);
    box.inputMode='numeric';
    box.autocomplete='off';
    const score=add('div',trial,null,'ae-score');
    score.setAttribute('role','status');
    score.setAttribute('aria-atomic','true');
    const actions=add('div',trial,null,'ae-actions');
    const keyButton=button('Use trial as correct angle',actions,()=>capture(target));
    const startButton=button('Use trial as starting angle',actions,()=>capture(start));
    const show=button(draw?'Show correct angle':'Fill correct answer',actions,()=>put(String(item.target)));
    button('Reset trial',actions,()=>put(''));
    jump(trial,'Back to settings',settings);
    // Observe the actual grid layout. Its width depends on the host card.
    let layoutFrame=0;
    const resize=typeof ResizeObserver==='function'?new ResizeObserver(()=>{
        if (layoutFrame || destroyed) return;
        layoutFrame=requestAnimationFrame(()=>{
            layoutFrame=0;
            if (destroyed || !root.isConnected) return;
            const stacked=settings.offsetLeft===trial.offsetLeft;
            if (root.classList.contains('ae-stacked')!==stacked) root.classList.toggle('ae-stacked',stacked);
        });
    }):null;
    resize?.observe(grid);
    let player,signature,invalid=null,destroyed=false,reviewPrompt;
    const pending=()=>Boolean(invalid);
    const keyStep=()=>step?Number(step.value):1;
    const controls=[start,side,scale,step,readout,alt,target,tolerance,partial,outer,percent].filter(Boolean);

    function preview() {
        // Never pass an item, a key, or a scoring band to the student player.
        const {mode,start,side,scale,step,readout}=item.angle;
        const config={angle:{mode,start,side,scale,step,readout}};
        if (!draw) config.image={src:imageUrl(item.targetImage.id),alt:item.targetImage.alt.trim()};
        const current=JSON.stringify([config.angle,config.image?.src]);
        if (player && signature===current) {
            // Editing accessible text must not disturb an aligned instrument.
            const img=host.querySelector('img');
            if (img && config.image && img.alt!==config.image.alt) img.alt=config.image.alt;
            return;
        }
        const raw=box.value;
        player?.destroy();
        player=null;
        host.replaceChildren();
        if (typeof globalThis.FigureAngle?.mount==='function') {
            player=globalThis.FigureAngle.mount(host,config,box);
            signature=current;
            box.value=raw;
            if (raw) player?.restore(raw);
        } else {
            add('p',host,'The protractor could not load. You can still test a typed answer.','ae-warning');
        }
    }

    function describeCredit() {
        const segments=[];
        const step=item.angle.step;
        for (let value=0;value<=180;value+=step) {
            const credit=angleShare(item,value);
            if (segments.at(-1)?.credit===credit) segments.at(-1).end=value;
            else segments.push({credit,start:value,end:value});
        }
        const ranges=segments.filter(segment=>segment.credit>0);
        band.replaceChildren();
        for (const segment of ranges) {
            const fill=add('span',band);
            const from=Math.max(0,segment.start-step/2);
            const to=Math.min(180,segment.end+step/2);
            fill.style.left='min(calc(100% - 3px),'+(100*from/180)+'%)';
            fill.style.width=(100*(to-from)/180)+'%';
            fill.style.background=segment.credit===1?'#13745c':'#c17a08';
        }
        const range=({start,end})=>start===end?start+'°':start+'° to '+end+'°';
        full.textContent='Full credit · '+range(ranges.find(part=>part.credit===1));
        const others=ranges.filter(part=>part.credit<1);
        close.hidden=!item.near;
        close.textContent=item.near?item.near.percent+'% credit · '+(others.map(range).join(' or ') ||
            'No other angle falls within this tolerance at the current step.'):'';
        const notes=[];
        if (draw && angleShare(item,item.angle.start)>0)
            notes.push('The starting ray is already in a credit range. Students still need to submit an answer.');
        if (draw && item.prompt!==anglePrompt(item.target) &&
                ((reviewPrompt!==undefined && reviewPrompt===item.prompt) || /^Draw an? \d+° angle\.$/.test(item.prompt)))
            notes.push('Check that the prompt matches the new correct angle.');
        if (item.near && ranges.length===segments.length) notes.push('Every valid response earns some credit.');
        advice.textContent=notes.join(' ');
        help.textContent=draw ? (item.angle.readout?'The movable ray shows its angle.':'Students read the scale themselves.') :
            (item.angle.readout?'Students can read the tool and use its measurement.':'Students measure on the image and type the angle themselves.');
        instructions.textContent=(draw?'Move the ray or enter a trial angle.':
            item.angle.readout?'Align the arms, then choose Use measurement or enter a trial angle.':
                'Align the arms and type your reading below.')+' Your answer key stays unchanged until you choose to update it.';
    }

    function report() {
        if (destroyed) return;
        const value=angleResponse(box.value,item.angle.step);
        keyButton.disabled=invalid!==null || value===null || value===item.target;
        startButton.disabled=invalid!==null || value===null || value===item.angle.start;
        show.disabled=invalid!==null;
        if (invalid) score.textContent='Finish the highlighted settings to check this response.';
        else if (!box.value.trim()) score.textContent='Enter an answer to see its score.';
        else if (value===null) score.textContent='Use a whole angle from 0° to 180°'+(item.angle.step===5?' in 5° steps.':'.');
        else {
            const share=angleShare(item,value);
            const label=share===1?'Full credit':share===0?'No credit':item.near.percent+'% credit';
            const points=Number(item.points);
            const text=points>0 && Number.isFinite(points)?' · '+Number((share*points).toFixed(4))+
                ' of '+points+(points===1?' point':' points'):'';
            score.textContent=value+'° · '+label+text;
        }
    }
    function put(value) {
        if (destroyed) return;
        if (value==='') player?.reset();
        else player?.restore(value);
        box.value=value;
        report();
    }
    function capture(input) {
        const value=angleResponse(box.value,item.angle.step);
        if (destroyed || pending() || value===null) return;
        input.value=String(value);
        edit();
    }

    function edit(event) {
        if (destroyed) return;
        const previous=pending();
        invalid=null;
        for (const input of controls) {
            input.removeAttribute('aria-invalid');
            input.setCustomValidity('');
        }
        function reject(input,text) {
            if (!invalid) { invalid=input; error.textContent=text; }
            input.setAttribute('aria-invalid','true');
            input.setCustomValidity(text);
        }
        function number(input,max,label,min=0) {
            const value=Number(input.value);
            if (!/^(?:0|[1-9]\d{0,2})$/.test(input.value) || !angleInt(value,min,max))
                reject(input,label+' must be a whole number from '+min+' to '+max+'.');
            return value;
        }
        const increment=keyStep();
        if (![1,5].includes(increment)) reject(step,'Use 1° or 5° steps.');
        const initial=number(start,180,'The starting angle');
        const answer=number(target,180,'The correct angle');
        const limit=number(tolerance,179,'The full-credit tolerance');
        if (initial%increment) reject(start,'Place the starting ray on a '+increment+'° step.');
        if (answer%increment) reject(target,'Place the correct ray on a '+increment+'° step.');
        if (limit>=Math.max(answer,180-answer)) reject(tolerance,'Reduce the tolerance so at least one angle earns less than full credit.');
        secondary.hidden=!partial.checked;
        if (alt && !angleDescription(alt.value)) reject(alt,'Describe the figure in 1 to 500 characters.');
        let near;
        if (partial.checked) {
            // The full-credit range may have changed while this option was off.
            if (event?.target===partial && !invalid && Number(outer.value)<=limit)
                outer.value=String(Math.min(180,limit+5));
            near={tolerance:number(outer,180,'The near-credit tolerance',1),percent:number(percent,99,'Near credit',1)};
            if (near.tolerance<=limit) reject(outer,'The near-credit tolerance must exceed the full-credit tolerance.');
        }
        const angle={mode:item.angle.mode,start:initial,side:side.value,scale:scale.value,
            step:increment,readout:readout.checked};
        const next={...item,target:answer,angle,tolerance:limit};
        if (near) next.near=near;
        else delete next.near;
        if (alt) next.targetImage={id:item.targetImage.id,alt:alt.value.trim()};
        if (!invalid && !validAngle(next)) reject(side,'Check the protractor settings.');
        fix.hidden=!invalid;
        summary.hidden=Boolean(invalid);
        if (!invalid) {
            error.textContent='';
            const changedKey=item.target!==answer;
            const different=changedKey || item.tolerance!==limit ||
                Object.keys(angle).some(k=>item.angle[k]!==angle[k]) ||
                item.near?.tolerance!==near?.tolerance || item.near?.percent!==near?.percent ||
                (alt && item.targetImage.alt!==next.targetImage.alt);
            if (different) {
                if (draw && changedKey && item.prompt===anglePrompt(item.target) &&
                    (!promptInput || promptInput.value===item.prompt)) {
                    item.prompt=anglePrompt(answer);
                    if (promptInput) promptInput.value=item.prompt;
                } else if (draw && changedKey) reviewPrompt=item.prompt;
                item.angle=angle;
                item.target=answer;
                item.tolerance=limit;
                if (near) item.near=near;
                else delete item.near;
                if (alt) item.targetImage=next.targetImage;
                if (previous) pendingChanged(false);
                changed();
                preview();
                describeCredit();
                report();
                return;
            }
        }
        if (previous!==pending()) pendingChanged(pending());
        report();
    }

    function refresh() {
        if (destroyed) return;
        const previous=pending();
        invalid=null;
        for (const input of controls) {
            input.removeAttribute('aria-invalid');
            input.setCustomValidity('');
        }
        start.value=String(item.angle.start);
        target.value=String(item.target);
        side.value=item.angle.side;
        scale.value=item.angle.scale;
        if (step) step.value=String(item.angle.step);
        if (alt) alt.value=item.targetImage.alt;
        readout.checked=item.angle.readout;
        tolerance.value=String(item.tolerance);
        partial.checked=Boolean(item.near);
        secondary.hidden=!item.near;
        outer.value=String(item.near?.tolerance??Math.min(180,item.tolerance+5));
        percent.value=String(item.near?.percent??50);
        fix.hidden=true;
        summary.hidden=false;
        error.textContent='';
        if (previous) pendingChanged(false);
        preview();
        describeCredit();
        report();
    }

    for (const input of controls) {
        const change=input.type==='checkbox' || input.tagName==='SELECT'?'change':'input';
        input.addEventListener(change,edit);
    }
    for (const event of ['input','change']) {
        box.addEventListener(event,report);
        trial.addEventListener(event,e=>e.stopPropagation());
    }
    function check() {
        if (destroyed) return false;
        if (invalid) {
            invalid.focus();
            invalid.reportValidity();
            return false;
        }
        return validAngle(item);
    }
    function checkPrompt() {
        if (!destroyed && draw && !pending()) describeCredit();
    }
    function bind(nextPromptInput,nextPointsInput) {
        if (destroyed) return;
        promptInput?.removeEventListener('input',checkPrompt);
        pointsInput?.removeEventListener('input',report);
        promptInput=nextPromptInput;
        pointsInput=nextPointsInput;
        promptInput?.addEventListener('input',checkPrompt);
        pointsInput?.addEventListener('input',report);
        report();
    }
    function setTarget(degrees) {
        if (destroyed || pending() || !validAngle({...item,target:degrees})) return false;
        target.value=String(degrees);
        edit();
        return !pending() && item.target===degrees;
    }
    function destroy() {
        if (destroyed) return;
        destroyed=true;
        resize?.disconnect();
        if (layoutFrame) cancelAnimationFrame(layoutFrame);
        promptInput?.removeEventListener('input',checkPrompt);
        pointsInput?.removeEventListener('input',report);
        player?.destroy();
        if (pending()) pendingChanged(false);
        root.remove();
    }
    bind(promptInput,pointsInput);
    refresh();
    return {root,angle:true,refresh,bind,setTarget,check,pending,valid:()=>!destroyed && !pending() && validAngle(item),destroy};
}
