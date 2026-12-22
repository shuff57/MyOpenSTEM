// Work with the player's native inputs, including questions loaded after navigation.
(() => {
    if (window.FigureLabels) return;
    function describeMarkers(diagram,prompt) {
        const heading='\n\nPrinted marker descriptions\n';
        const start=prompt.lastIndexOf(heading);
        if (start>0) diagram.dataset.markerNotes=prompt.slice(start+heading.length);
    }
    window.FigureLabels={ready:true,describeMarkers};
    // Switch layout without replacing any of the assessment's native inputs.
    const style = document.createElement('style');
    style.textContent = `
        @media screen {
            /* The table already scrolls. Inheriting "anywhere" from a
               narrow preview can reduce chemical names to one letter per
               line. The fixed heading on wide tables has its own limit. */
            [role="region"][aria-label="Table responses"] > table.gridded { overflow-wrap:normal }
            .studio-reference { min-width:0; box-sizing:border-box }
            .studio-reference-actions { display:flex; flex-wrap:wrap; gap:6px; margin:6px 0 }
            .studio-reference-actions button { min-height:44px; max-width:100%; white-space:normal;
                overflow-wrap:anywhere; touch-action:manipulation }
            .studio-reference-actions button:focus-visible, .studio-reference-scroll:focus-visible {
                outline:3px solid #bd640a; outline-offset:-3px }
            .studio-reference-text, .studio-reference-tip { overflow-wrap:anywhere; line-height:1.45; margin:.5em 0 }
            .studio-reference-text { padding-inline-start:.75em; border-inline-start:3px solid currentColor }
            .studio-reference-scroll { width:100%; min-width:0; max-width:100% }
            .studio-reference-scroll.studio-reference-expanded { overflow:auto; max-height:70vh; overscroll-behavior-x:contain }
            .studio-reference-expanded > img { width:max(200%,var(--studio-reading-width,960px))!important;
                max-width:none!important; height:auto!important; max-height:none!important }
            .studio-diagram .studio-label { min-width:44px; min-height:44px; max-width:calc(100% - 6px);
                margin:3px; white-space:normal; overflow-wrap:anywhere; touch-action:manipulation }
            .studio-diagram .studio-label[aria-pressed=true] { outline:3px solid currentColor }
            .studio-label-actions { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,7rem),1fr));
                gap:4px; margin:6px 0; max-width:40rem }
            .studio-label-actions[hidden] { display:none }
            .studio-label-actions button { min-height:44px; min-width:44px; max-width:100%; white-space:normal }
            .studio-label-actions button:focus-visible, .studio-diagram .studio-label:focus-visible {
                outline:3px solid #b14e08; outline-offset:2px }
            .studio-label-other input[type=text] { min-height:44px; max-width:100%; box-sizing:border-box }
            .studio-label-status { display:block; min-height:2.8em; line-height:1.4; overflow-wrap:anywhere }
            .studio-diagram .studio-answer-layout { display:block!important; min-height:44px; margin:8px 0 }
            .studio-answer-pin:focus-within { z-index:1; outline:2px solid currentColor; outline-offset:1px }
            .studio-answer-pin.studio-pin-sized { display:flex; min-width:80px; align-items:center;
                gap:3px; flex-wrap:wrap; white-space:normal!important }
            .studio-answer-pin.studio-pin-sized input { flex:1 1 0; min-width:2.6em; margin:0; box-sizing:border-box }
            .studio-answer-pin.studio-pin-sized .btn { max-width:100%; white-space:normal }
            .studio-diagram .studio-answer-list, .studio-diagram .studio-pin-inline { min-width:0!important }
            .studio-pin-surface { position:relative }
            .studio-answer-pin .studio-marker-description { display:none }
            .studio-answer-list .studio-answer-pin:has(> .studio-marker-description) { flex-wrap:wrap; gap:3px 8px }
            .studio-answer-list .studio-marker-description { display:block; flex:1 1 100%; min-width:0; max-width:100%;
                white-space:normal; overflow-wrap:anywhere; font-size:1em; line-height:1.4; margin-bottom:.5rem }
            .studio-answer-list .studio-answer-pin { position:static!important; transform:none!important;
                display:flex; width:auto!important; align-items:center; gap:8px; min-height:48px }
            .studio-answer-list .studio-answer-pin input { flex:1; min-width:0; min-height:44px }
            .studio-diagram .studio-pin-number { position:absolute; background:white; color:#143835;
                font:bold 15px/40px system-ui,sans-serif; border:2px solid; padding:0; margin:0;
                text-align:center; box-sizing:border-box; width:44px; min-width:44px; height:44px; border-radius:50% }
            .studio-diagram button.studio-pin-number { cursor:pointer }
            .studio-pin-overview .studio-pin-number { visibility:hidden }
            .studio-pin-overview .studio-pin-number::after {
                content:""; visibility:visible; position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
                pointer-events:none; width:6px; height:6px; border-radius:50%; border:1px solid #173c37; background:white }
            .studio-pin-overview .studio-pin-number.filled::after { background:#164f46; border-color:white }
            .studio-diagram button.studio-pin-lens[hidden] { display:none!important }
            .studio-diagram button.studio-pin-lens:not([hidden]) { display:block; position:absolute;
                inset:0; min-width:0; width:100%; height:100%; margin:0; padding:0; box-sizing:border-box;
                border:0; box-shadow:none; background:transparent; cursor:zoom-in; touch-action:manipulation }
            .studio-diagram button.studio-pin-lens:focus-visible { outline:3px solid #b14e08; outline-offset:-3px }
            .studio-diagram button.studio-pin-number.filled { background:#164f46; color:white }
            .studio-diagram button.studio-pin-number:focus-visible,
            .studio-diagram button.studio-pin-number.current { z-index:1; outline:3px solid #bd640a; outline-offset:1px }
            .studio-answer-list .studio-answer-pin:focus-within { outline:2px solid currentColor; outline-offset:-2px }
            .studio-diagram .studio-pin-tip { flex:1 1 8rem; align-self:center; line-height:1.35 }
            .studio-pin-actions { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:8px }
            .studio-pin-actions button, .studio-pin-choices button { min-height:44px; min-width:44px }
            .studio-pin-scroll.studio-pin-expanded, .studio-diagram .studio-pin-inline {
                overflow:auto; max-height:55vh; overscroll-behavior:contain; scroll-padding:5px;
                outline:1px solid #8ba39c; outline-offset:-1px }
            .studio-pin-scroll.studio-pin-expanded .studio-pin-map, .studio-pin-inline > .studio-pin-surface {
                width:var(--pin-zoom,100%) }
            .studio-pin-inline .studio-answer-pin { box-sizing:border-box; display:flex; gap:3px; align-items:center;
                flex-wrap:wrap; width:clamp(5rem,var(--pin-width),7rem)!important }
            .studio-pin-inline .studio-answer-pin input { box-sizing:border-box; min-height:44px; flex:1 1 0;
                min-width:2.6em; max-width:100%; margin:0 }
            .studio-pin-actions button:focus-visible, .studio-pin-scroll:focus-visible, .studio-pin-inline:focus-visible {
                outline:3px solid #bd640a; outline-offset:-3px }
            .studio-pin-choices { max-width:min(22rem,78vw); max-height:70vh; border-radius:10px; padding:1rem }
            .studio-pin-choices::backdrop { background:#0006 }
            .studio-pin-choices button { margin:3px }
        }
        @media print { .studio-reference-actions,.studio-reference-text,.studio-reference-tip,.studio-pin-lens,
            .studio-diagram .studio-answer-layout,.studio-pin-number,.studio-pin-tip,.studio-pin-actions,
            .studio-pin-choices,.studio-label-actions,.studio-label-status,.studio-marker-description { display:none!important } }`;
    document.head.append(style);
    function action(parent, text, handler) {
        const button=document.createElement('button');
        button.type='button';
        button.textContent=text;
        button.onclick=handler;
        parent.append(button);
        return button;
    }
    // Unpinned drawings can contain fine scales. Enlarge the existing
    // image in place and leave the native answer controls where they are.
    const referenceImages=new WeakSet();
    const references='.studio-reference, .question div[style*="max-width:640px"]';
    function prepareReference(frame) {
        const image=frame.querySelector(':scope > img, :scope > .studio-reference-scroll > img');
        if (!image || referenceImages.has(image) || frame.querySelector('input,select,textarea,.studio-answer-pin')) return;
        if (!frame.classList.contains('studio-reference')) {
            // Previously assigned Studio images have the original frame
            // but no class. Leave other images and interactive players alone.
            if (frame.childElementCount!==1 || frame.style.position!=='relative' ||
                frame.style.width!=='100%' || frame.style.maxWidth!=='640px' || frame.style.minWidth ||
                !/\/(?:img\/(?:studio|quickscience)|assessment\/qimages)\/[a-z0-9-]+\.png$/.test(image.src)) return;
            frame.classList.add('studio-reference');
        }
        referenceImages.add(image);
        // A player may restore a copy of a previously enhanced question.
        // Bind the new DOM without adding a second set of controls.
        frame.querySelectorAll(':scope > :is(.studio-reference-actions,.studio-reference-text,.studio-reference-tip)')
            .forEach(node=>node.remove());
        const view=image.parentElement===frame?document.createElement('div'):image.parentElement;
        view.className='studio-reference-scroll';
        if (image.parentElement===frame) {
            image.replaceWith(view);
            view.append(image);
        }
        const controls=document.createElement('div');
        controls.className='studio-reference-actions';
        const tip=document.createElement('p');
        tip.className='studio-reference-tip';
        tip.textContent='Scroll or use the arrow keys to move around the figure.';
        view.before(controls,tip);
        const zoom=action(controls,'Enlarge figure',()=>expand(tip.hidden));
        function expand(on) {
            zoom.textContent=on?'Fit figure':'Enlarge figure';
            zoom.setAttribute('aria-expanded',String(on));
            tip.hidden=!on;
            view.classList.toggle('studio-reference-expanded',on);
            if (on) {
                view.tabIndex=0;
                view.setAttribute('role','region');
                view.setAttribute('aria-label','Enlarged figure. Use the arrow keys to scroll.');
            } else {
                for (const attr of ['tabindex','role','aria-label']) view.removeAttribute(attr);
                view.scrollLeft=view.scrollTop=0;
            }
        }
        function size() {
            view.style.setProperty('--studio-reading-width',Math.max(960,Math.min(1920,image.naturalWidth))+'px');
        }
        size();
        if (!image.complete) image.addEventListener('load',size,{once:true});
        expand(false);
        view.addEventListener('keydown',event=>{
            if (event.key==='Escape' && !tip.hidden) {
                event.stopPropagation();
                event.preventDefault();
                expand(false);
                zoom.focus();
            }
        });
        offerDescription(image,controls);
    }
    let serial=0;
    function uniqueId() {
        let id;
        do { id='studio-description-'+(++serial); } while (document.getElementById(id));
        return id;
    }
    function offerDescription(image,controls,label='description') {
        if (image.alt.trim()) {
            const text=document.createElement('p');
            text.className='studio-reference-text';
            text.id=uniqueId();
            text.style.whiteSpace='pre-wrap';
            text.textContent=image.alt;
            text.hidden=true;
            controls.after(text);
            const toggle=action(controls,'Show '+label,()=>{
                text.hidden=!text.hidden;
                toggle.textContent=(text.hidden?'Show ':'Hide ')+label;
                toggle.setAttribute('aria-expanded',String(!text.hidden));
            });
            toggle.setAttribute('aria-expanded','false');
            toggle.setAttribute('aria-controls',text.id);
        }
    }
    // Bind only the explicitly printed marker, never part order or the key.
    // If a marker is missing, repeated or changed in another editor, keep
    // the teacher's public text intact but do not guess its destination.
    function describePins(frame,pins) {
        const lines=frame.closest('.studio-diagram')?.dataset.markerNotes;
        if (!lines || lines.length>2000) return;
        const notes=new Map();
        for (const line of lines.split('\n')) {
            const m=/^Marker ([A-Za-z]|\d{1,3}) — (.+)$/u.exec(line);
            if (!m || notes.has(m[1].toUpperCase()) || !m[2].trim()) return;
            notes.set(m[1].toUpperCase(),{marker:m[1],line});
        }
        const markers=new Map();
        for (const pin of pins) {
            const marker=pin.dataset.printedMarker;
            if (!marker) continue;
            const key=marker.toUpperCase();
            if (markers.has(key)) return;
            markers.set(key,pin);
        }
        for (const [key,{marker,line}] of notes) {
            const pin=markers.get(key);
            if (pin?.dataset.printedMarker!==marker) continue;
            const input=pin.querySelector('input[type=text]');
            if (!input) continue;
            const cue=document.createElement('small');
            cue.className='studio-marker-description';
            cue.id=uniqueId();
            cue.textContent=line;
            pin.append(cue);
            const before=input.getAttribute('aria-describedby');
            input.setAttribute('aria-describedby',before?before+' '+cue.id:cue.id);
        }
    }
    // A question may have other text, numeric and expression inputs. Only
    // use the fields explicitly associated with this figure by the renderer.
    const banks=new WeakMap(), inputMarkers=new WeakMap(), markerInputs=new WeakMap();
    const fieldSelector='.studio-answer-pin input, .studio-label-other input';
    const chipSelector='.studio-diagram .studio-label';
    let selected=null, dragged=null;
    function bankFor(node) {
        const diagram=node?.closest?.('.studio-diagram') ||
            node?.closest?.('.studio-label-other')?.closest('.studio-label-scope')?.querySelector(':scope > .studio-diagram');
        return banks.get(diagram);
    }
    function locked(input) {
        return !input?.isConnected || input.readOnly || input.matches(':disabled') ||
            Boolean(input.closest('[data-readonly-question]'));
    }
    // MathQuill swaps a native input for a sibling editor, preserving the
    // original input for saving and scoring. Follow the current editor in
    // this pin, even when users switch to plain typing after the map opens.
    function mathEditor(input) {
        if (input?.type!=='hidden' || !input.id || !input.hasAttribute('data-mq')) return;
        const field=input.nextElementSibling;
        if (field?.id==='mqinput-'+input.id && field.matches('.mq-editable-field'))
            return field;
    }
    function focusAnswer(input) {
        if (locked(input)) return;
        const editor=mathEditor(input);
        const target=editor?.querySelector('.mq-textarea > [tabindex="0"]') || input;
        target.focus();
    }
    function belongs(bank,input) {
        return bank && input?.type==='text' && input.matches(fieldSelector) && bankFor(input)===bank;
    }
    function fields(bank) {
        return Array.from(bank.scope.querySelectorAll(fieldSelector)).filter(input=>belongs(bank,input));
    }
    function numberOf(input) {
        return input.closest('.studio-answer-pin,.studio-label-other')?.querySelector('strong')
            ?.textContent.match(/[0-9]+/)?.[0] || '';
    }
    function answerName(input) {
        const n=numberOf(input);
        return n?'answer '+n:'the answer';
    }
    function select(chip,announce=true) {
        const previous=bankFor(selected);
        selected?.setAttribute('aria-pressed','false');
        selected=chip;
        const bank=bankFor(chip);
        if (previous && previous!==bank && announce) previous.status.textContent='Selection cleared.';
        if (!bank) return;
        chip.setAttribute('aria-pressed','true');
        bank.status.textContent='Selected '+chip.textContent+'. Choose an answer or press Escape to cancel.';
    }
    function available(bank,input) {
        return belongs(bank,input) && !locked(input);
    }
    function refresh(bank,message) {
        const inputs=fields(bank);
        const writable=inputs.filter(input=>!locked(input));
        const count=writable.filter(input=>bank.clearAll?input.value:bank.labels.has(input.value)).length;
        if (!writable.length && bankFor(selected)===bank) select(null);
        for (const chip of bank.chips) {
            const disabled=!writable.length;
            if (chip.disabled!==disabled) chip.disabled=disabled;
            if (chip.draggable===disabled) chip.draggable=!disabled;
        }
        const focused=document.activeElement;
        bank.undo.disabled=!bank.past.length;
        bank.redo.disabled=!bank.future.length;
        bank.clear.disabled=!available(bank,bank.current) || !bank.current.value;
        const label=bank.current?'Clear '+answerName(bank.current):'Clear answer';
        if (bank.clear.textContent!==label) bank.clear.textContent=label;
        bank.all.disabled=!count;
        bank.actions.hidden=!writable.length;
        if (!writable.length) message='Answers are locked.';
        if (message) {
            const progress=inputs.length>1?' '+inputs.filter(input=>input.value.trim()).length+' of '+inputs.length+' filled.':'';
            bank.status.textContent=message+progress;
        }
        if (focused?.disabled && bank.actions.contains(focused)) {
            const next=bank.actions.querySelector('button:enabled');
            next?.focus({preventScroll:true});
        }
    }
    // Manual edits and locks take precedence, including after a bulk clear.
    // Drop only the affected field from the per-figure undo and redo stacks.
    function forget(bank,input) {
        for (const name of ['past','future'])
            bank[name]=bank[name].map(changes=>changes.filter(c=>c.input!==input)).filter(c=>c.length);
    }
    function write(bank,changes,back=false) {
        const written=[];
        bank.writing=true;
        try {
            for (const change of changes) {
                const {input,before,after}=change;
                if (!available(bank,input) || input.value!==(back?after:before) || before===after) continue;
                input.value=back?before:after;
                // The native student autosaver and Studio preview both listen
                // to these events. Keep the original input and post name.
                for (const type of ['input','change']) input.dispatchEvent(new Event(type,{bubbles:true}));
                written.push(change);
            }
        } finally {
            bank.writing=false;
        }
        if (written.length===1) bank.current=written[0].input;
        return written;
    }
    function record(bank,changes,message) {
        select(null,false);
        const written=write(bank,changes);
        if (written.length) {
            bank.past.push(written);
            if (bank.past.length>60) bank.past.shift();
            bank.future=[];
        }
        refresh(bank,message);
    }
    function travel(bank,back) {
        select(null,false);
        const from=back?bank.past:bank.future;
        const to=back?bank.future:bank.past;
        const written=write(bank,from.pop() || [],back);
        if (written.length) to.push(written);
        const what=written.length===1?answerName(written[0].input):written.length+' answers';
        refresh(bank,written.length?(back?'Undid the change to ':'Redid the change to ')+what+'.':'No change available.');
    }
    function apply(input,chip) {
        const bank=bankFor(chip);
        if (!available(bank,input) || !bank.chips.includes(chip) || chip.disabled || !chip.isConnected) return;
        const after=chip.textContent;
        bank.current=input;
        record(bank,[{input,before:input.value,after}], 'Placed '+after+' in '+answerName(input)+'.');
    }
    function erase(bank,input) {
        if (!available(bank,input) || !input.value) return;
        record(bank,[{input,before:input.value,after:''}],'Cleared '+answerName(input)+'.');
    }
    function prepareBank(diagram) {
        if (banks.get(diagram)?.actions.parentElement===diagram) return;
        const chips=Array.from(diagram.querySelectorAll('.studio-label'));
        if (!chips.length) return;
        const scope=diagram.closest('.studio-label-scope') || diagram;
        // An offline book can await image decoding between building the
        // word bank and adding the fields. Wait for an actual destination.
        if (!scope.querySelector(fieldSelector)) {
            for (const chip of chips) {chip.disabled=true; chip.draggable=false;}
            return;
        }
        const actions=document.createElement('div');
        actions.className='studio-label-actions';
        actions.setAttribute('role','group');
        actions.setAttribute('aria-label','Label controls');
        const status=document.createElement('span');
        status.className='studio-label-status';
        status.setAttribute('role','status');
        status.setAttribute('aria-atomic','true');
        // Keep the words close to their destinations on a small screen.
        // Put editing actions after the figure, leaving the layout switch
        // immediately next to the frame it controls.
        chips.at(-1).after(status);
        diagram.append(actions);
        const clearAll=diagram.dataset.labelReset==='all';
        const bank={scope,chips,actions,status,clearAll,labels:new Set(chips.map(chip=>chip.textContent)),past:[],future:[]};
        banks.set(diagram,bank);
        bank.undo=action(actions,'Undo label',()=>travel(bank,true));
        bank.redo=action(actions,'Redo label',()=>travel(bank,false));
        bank.clear=action(actions,'Clear answer',()=>erase(bank,bank.current));
        bank.all=action(actions,clearAll?'Start over':'Clear labels',()=>{
            const changes=fields(bank).filter(input=>!locked(input) && (clearAll?input.value:bank.labels.has(input.value)))
                .map(input=>({input,before:input.value,after:''}));
            if (changes.length) record(bank,changes,clearAll?'Answers cleared. Choose Undo label to restore them.':
                'Cleared '+changes.length+(changes.length===1?' label.':' labels.')+
                ' Other answers were kept.');
        });
        bank.undo.setAttribute('aria-keyshortcuts','Control+z Meta+z');
        bank.redo.setAttribute('aria-keyshortcuts','Control+Shift+z Meta+Shift+z Control+y');
        bank.all.title=clearAll?'Clear all answers in this practice.':'Clear answers that match a label in this word bank.';
        bank.all.setAttribute('aria-description',bank.all.title);
        refresh(bank,'Choose a word and its place, or type directly.');
    }
    function rebase(diagram) {
        const bank=banks.get(diagram);
        for (const input of diagram.querySelectorAll(fieldSelector)) {
            const marker=inputMarkers.get(input);
            if (marker?.isConnected) answerState(marker,input);
        }
        if (!bank) return;
        if (bankFor(selected)===bank) select(null,false);
        bank.past=[];
        bank.future=[];
        bank.current=null;
        refresh(bank,'Choose a word and its place, or type directly.');
    }
    document.addEventListener('studio-label-reset',event=>{
        const diagram=event.target.closest?.('.studio-diagram');
        if (diagram) rebase(diagram);
    });
    document.addEventListener('reset',event=>{
        // Native form reset takes effect after the cancellable DOM event.
        requestAnimationFrame(()=>{
            if (!event.defaultPrevented) event.target.querySelectorAll('.studio-diagram').forEach(rebase);
        });
    },true);
    function numberDialog(owner, message, candidates, target) {
        const dialog=document.createElement('dialog');
        dialog.className='studio-pin-choices';
        dialog.setAttribute('aria-label','Choose an answer number');
        const title=document.createElement('p');
        title.textContent=message;
        dialog.append(title);
        for (const el of candidates) action(dialog,(el.querySelector('strong') || el).textContent,()=>{
            dialog.close();
            target(el);
        });
        action(dialog,'Cancel',()=>{ select(null); dialog.close(); });
        dialog.onclose=()=>dialog.remove();
        owner.closest('.studio-diagram').append(dialog);
        dialog.showModal();
    }
    // A small screen can put several numbers under one tap. Never apply
    // the selected label to the topmost field by accident.
    function choose(event, marker, destinations) {
        const chip=selected;
        const target=number=>{
            const input=destinations.get(number);
            if (locked(input)) return;
            if (chip && bankFor(chip)===bankFor(input)) {
                apply(input,chip);
                number.focus({preventScroll:true});
            } else focusAnswer(input);
        };
        const pointer=event.type==='drop' || event.detail>0;
        const hits=pointer ? document.elementsFromPoint(event.clientX,event.clientY) : [marker];
        const candidates=Array.from(destinations.keys()).filter(el=>!locked(destinations.get(el)) && hits.includes(el));
        if (candidates.length<2) return target(marker);
        numberDialog(marker,'Several numbers overlap here. Which one do you want?',candidates,target);
    }
    // Keep the printed percentage anchors and the native controls fixed in
    // size. A pair clears as soon as either axis leaves room for both boxes.
    // Measure the actual edges since the compiler shifts edge pins inward.
    function spacing(image, elements) {
        const area=image.getBoundingClientRect();
        const boxes=Array.from(elements,el=>({rect:el.getBoundingClientRect(),
            x:parseFloat(el.style.left)*area.width/100,y:parseFloat(el.style.top)*area.height/100}));
        let scale=1, overlap=false, coincident=false;
        for (let i=0;i<boxes.length;i++) {
            const a=boxes[i];
            for (let j=0;j<i;j++) {
                const b=boxes[j];
                const x=a.x>b.x?b.rect.right-a.rect.left:a.rect.right-b.rect.left;
                const y=a.y>b.y?b.rect.bottom-a.rect.top:a.rect.bottom-b.rect.top;
                if (x<=0 || y<=0) continue;
                overlap=true;
                if (a.x===b.x && a.y===b.y) {
                    coincident=true;
                    continue;
                }
                scale=Math.max(scale,1+Math.min((x+8)/Math.abs(a.x-b.x),(y+8)/Math.abs(a.y-b.y)));
            }
        }
        return {overlap,coincident,scale,width:Math.ceil(area.width*scale)};
    }
    const lastField=new WeakMap(), updateMaps=new WeakMap();
    // Scroll only the map. Focusing a list input must not pull the learner
    // away from the input, even when its number is offscreen.
    function revealPin(view, pin, center=false) {
        if (!pin) return;
        const area=view.getBoundingClientRect(), rect=pin.getBoundingClientRect();
        if (!center && rect.left>=area.left && rect.right<=area.left+view.clientWidth &&
            rect.top>=area.top && rect.bottom<=area.top+view.clientHeight) return;
        view.scrollLeft+=rect.left-area.left+(rect.width-view.clientWidth)/2;
        view.scrollTop+=rect.top-area.top+(rect.height-view.clientHeight)/2;
    }
    function answerState(marker,input) {
        const filled=!!input.value.trim();
        const control=mathEditor(input) || input;
        if (control.id && marker.getAttribute('aria-controls')!==control.id)
            marker.setAttribute('aria-controls',control.id);
        if (marker.disabled!==locked(input)) marker.disabled=locked(input);
        marker.classList.toggle('filled',filled);
        const cue=input.closest('.studio-answer-pin')?.querySelector('.studio-marker-description');
        const state=filled?'Answer entered':'No answer yet';
        marker.setAttribute('aria-description',cue?state+'. '+cue.textContent:state);
    }
    function mapInstructions(frame) {
        const tip=frame.querySelector('.studio-pin-tip');
        if (!tip) return;
        const editable=Array.from(frame.querySelectorAll('.studio-answer-pin input')).some(input=>!locked(input));
        const jump=frame.querySelector('.studio-pin-jump');
        if (jump) jump.disabled=!editable;
        const instruction=!editable?'Inspect the numbered diagram.':
            bankFor(frame)?'Select a number to fill it.':'Choose a number to go to its field.';
        tip.textContent=frame.querySelector('.studio-pin-overview') ?
            'Whole diagram. Tap an area to zoom in. Dots show answer locations.':instruction+(tip.dataset.guide || '');
    }
    function layout(button,reason='') {
        const frame = button.nextElementSibling;
        if (!frame) return;
        const below = frame.classList.toggle('studio-answer-list');
        if (reason && button.closest('.studio-pin-preview')) {
            const notice=document.createElement('p');
            notice.setAttribute('role','status');
            notice.textContent=reason;
            button.before(notice);
        }
        button.textContent = below ? 'Move answer fields onto the image' : 'Move answer fields below the image';
        const image = frame.querySelector('img');
        if (!below) {
            const wrap = frame.querySelector('.studio-pin-scroll');
            if (wrap) wrap.replaceWith(image);
            frame.querySelector('.studio-pin-actions')?.remove();
            updateMaps.delete(frame);
            return fit(button);
        }
        if (frame.classList.contains('studio-pin-inline')) {
            frame.classList.remove('studio-pin-inline');
            if (button.previousElementSibling?.classList.contains('studio-pin-inline-tools')) button.previousElementSibling.remove();
            frame.removeAttribute('tabindex');
            frame.removeAttribute('role');
            frame.removeAttribute('aria-label');
        }
        const wrap = document.createElement('div');
        wrap.className = 'studio-pin-map';
        wrap.style.position = 'relative';
        const scroll=document.createElement('div');
        scroll.className='studio-pin-scroll';
        const controls=document.createElement('div');
        controls.className='studio-pin-actions';
        image.replaceWith(controls,scroll);
        scroll.append(wrap);
        wrap.append(image);
        const tip=document.createElement('span');
        tip.className='studio-pin-tip';
        controls.append(tip);
        const destinations=new Map();
        let expanded;
        const zoom=action(controls,'Zoom in',()=>{
            expanded=!scroll.classList.contains('studio-pin-expanded');
            update();
        });
        scroll.setAttribute('role','group');
        scroll.setAttribute('aria-label','Numbered diagram');
        if (frame.querySelectorAll('.studio-answer-pin input').length>6)
            action(controls,'Jump to answer fields',()=>focusAnswer(Array.from(frame.querySelectorAll('.studio-answer-pin input'))
                .find(input=>!locked(input)))).className='studio-pin-jump';
        mapInstructions(frame);
        for (const pin of frame.querySelectorAll('.studio-answer-pin')) {
            const input=pin.querySelector('input');
            const marker = document.createElement(input?'button':'span');
            marker.className = 'studio-pin-number';
            marker.textContent = pin.querySelector('strong').textContent;
            if (input) {
                destinations.set(marker,input);
                marker.type='button';
                markerInputs.set(marker,input);
                inputMarkers.set(input,marker);
                marker.setAttribute('aria-label','Go to answer '+marker.textContent);
                if (bankFor(input)) marker.setAttribute('aria-keyshortcuts','Backspace Delete');
                answerState(marker,input);
                for (const type of ['dragover','drop']) marker.addEventListener(type,event=>{
                    if (selected && selected.closest('.studio-diagram')===pin.closest('.studio-diagram')) {
                        event.preventDefault();
                        if (type==='drop') choose(event,marker,destinations);
                    }
                });
                marker.onclick=event=>choose(event,marker,destinations);
            } else marker.setAttribute('aria-hidden','true');
            for (const key of ['left','top','transform']) marker.style[key] = pin.style[key];
            wrap.append(marker);
        }
        // A crowded overview is for navigation only. Never apply a word or
        // focus a response while enlarging the region the student chose.
        const lens=action(wrap,'',event=>{
            const area=image.getBoundingClientRect();
            const x=(event.clientX-area.left)/area.width, y=(event.clientY-area.top)/area.height;
            expanded=true;
            update();
            if (event.detail) {
                scroll.scrollLeft=x*image.clientWidth-scroll.clientWidth/2;
                scroll.scrollTop=y*image.clientHeight-scroll.clientHeight/2;
            }
            scroll.focus({preventScroll:true});
            scroll.scrollIntoView({block:'nearest',inline:'nearest'});
        });
        lens.hidden=true;
        lens.className='studio-pin-lens';
        lens.setAttribute('aria-label','Enlarge this diagram');
        function update() {
            if (!image.naturalWidth || !frame.clientWidth) return;
            scroll.classList.remove('studio-pin-expanded');
            const pins=wrap.querySelectorAll('.studio-pin-number');
            const measured=spacing(image,pins);
            // Start with separated numbers when modest enlargement suffices.
            const resolvable=measured.overlap && !measured.coincident && measured.scale<=8 && measured.width<=1280;
            const enlarge=expanded ?? (resolvable && measured.scale<=4);
            // Keep the original chooser when even an enlarged map would
            // overlap. On a crowded but resolvable map, show the whole
            // picture first and keep the small dots out of the tab order.
            const overview=!enlarge && resolvable && measured.scale>4;
            const focused=document.activeElement;
            scroll.classList.toggle('studio-pin-overview',overview);
            lens.hidden=!overview;
            for (const pin of pins) pin.inert=overview;
            if (enlarge) {
                const width=image.getBoundingClientRect().width;
                const size=Math.min(width*8,Math.max(expanded?width*2:width,measured.width));
                wrap.style.setProperty('--pin-zoom',Math.ceil(size)+'px');
                scroll.classList.add('studio-pin-expanded');
                scroll.tabIndex=0;
                revealPin(scroll,inputMarkers.get(lastField.get(frame)) || pins[0],true);
                zoom.textContent='Fit to width';
                tip.dataset.guide=measured.coincident || size<measured.width?
                    ' Tap overlapping numbers to choose one.':' Scroll or use the arrow keys. Fit to width shows the whole diagram.';
            } else {
                scroll.removeAttribute('tabindex');
                zoom.textContent='Zoom in';
                tip.dataset.guide=measured.overlap?' Numbers overlap. Zoom in or tap a group to choose one.':'';
            }
            mapInstructions(frame);
            // Hiding a focused control can defer the blur until after this
            // resize callback. Move focus before it falls back to the page.
            if (overview && scroll.contains(focused) && focused!==lens) lens.focus();
            if (!overview && (focused===lens || (!enlarge && focused===scroll)))
                (enlarge?scroll:zoom).focus();
        }
        updateMaps.set(frame,update);
        update();
    }
    // Keep the player's original fields (and any in-progress answers) in
    // place. Long diagrams initially show a numbered map and a readable list.
    const initialized = new WeakSet();
    const manual = new WeakSet();
    // Scoring or retrying a question can replace all its HTML. Remember a
    // student's explicit layout choice for the current assessment page only.
    // A new picture, different field positions or another question starts
    // with automatic fitting. No values or diagram bytes enter this map.
    const preferences=new Map();
    function layoutKey(button) {
        const scope=button.closest('.question[class*="qscope"]')?.className.match(/\bqscope\d+\b/)?.[0];
        const frame=button.nextElementSibling;
        const image=frame?.querySelector('img')?.getAttribute('src')?.split(/[?#]/,1)[0];
        if (!scope || !image || image.length>512 || !/\/[a-z0-9._-]+\.(?:png|svg)$/i.test(image)) return;
        const pins=Array.from(frame.querySelectorAll('.studio-answer-pin'));
        if (!pins.length || pins.length>26) return;
        return JSON.stringify([scope,image,pins.map(pin=>[pin.querySelector('input')?.name,
            pin.style.left,pin.style.top,pin.style.width])]);
    }
    // Compare real student fields after the image loads. Two fields may fit
    // on a laptop but overlap on a phone, even with distinct coordinates.
    // Once a student has chosen a layout, never switch it behind their back.
    function fit(button) {
        const frame=button.nextElementSibling;
        if (!frame) return;
        if (frame.classList.contains('studio-answer-list')) return updateMaps.get(frame)?.();
        if (frame.classList.contains('studio-pin-inline')) return;
        const image=frame.querySelector('img');
        if (!image?.complete) return;
        if (!image.naturalWidth) return layout(button,'This image did not load. Check it before assigning.');
        const area=image.getBoundingClientRect();
        if (!area.width || !area.height) return;
        const boxes=[];
        for (const pin of frame.querySelectorAll('.studio-answer-pin')) {
            const rect=pin.getBoundingClientRect();
            if (rect.left<area.left-1 || rect.right>area.right+1 || rect.top<area.top-1 || rect.bottom>area.bottom+1 ||
                boxes.some(b=>b.left<rect.right && b.right>rect.left && b.top<rect.bottom && b.bottom>rect.top)) {
                if (manual.has(button)) return expandInline(button,frame,image);
                layout(button,'Some fields overlap or extend outside the figure at this width. Students start with a numbered list. Move or narrow the fields to fit them on the image.');
                return;
            }
            boxes.push(rect);
        }
    }
    function inlineOptions(frame) {
        return Array.from(frame.querySelectorAll('.studio-answer-pin')).filter(pin=>!locked(pin.querySelector('input')));
    }
    function chooseInline(frame,options,chip) {
        numberDialog(frame,'Choose an answer field on the image.',options,pin=>{
            const input=pin.querySelector('input');
            if (locked(input)) return;
            focusAnswer(input);
            if (chip && bankFor(chip)===bankFor(input)) apply(input,chip);
        });
    }
    function placeLabel(event,chip) {
        const input=event.target;
        const frame=input.closest('.studio-pin-inline');
        if (frame && (event.type==='drop' || event.detail>0) && available(bankFor(chip),input)) {
            const hit=document.elementsFromPoint(event.clientX,event.clientY);
            const options=inlineOptions(frame).filter(pin=>hit.includes(pin));
            if (options.length>1) return chooseInline(frame,options,chip);
        }
        apply(input,chip);
    }
    function expandInline(button,frame,image) {
        const pins=Array.from(frame.querySelectorAll('.studio-answer-pin'));
        for (const pin of pins) pin.style.setProperty('--pin-width',pin.getBoundingClientRect().width+'px');
        frame.style.removeProperty('--pin-zoom');
        frame.classList.add('studio-pin-inline');
        frame.tabIndex=0;
        frame.setAttribute('role','group');
        frame.setAttribute('aria-label','Answer fields on diagram');
        const measured=spacing(image,pins);
        const width=Math.min(measured.width,frame.clientWidth*8,2560);
        frame.style.setProperty('--pin-zoom',width+'px');
        const controls=document.createElement('div');
        controls.className='studio-pin-actions studio-pin-inline-tools';
        const tip=document.createElement('span');
        tip.className='studio-pin-tip';
        tip.textContent=measured.coincident || width<measured.width?'Some fields overlap. Choose a number to bring its field forward.':
            'Scroll or use Tab to move between fields on the enlarged image.';
        controls.append(tip);
        const jump=action(controls,'Go to an answer',()=>chooseInline(frame,inlineOptions(frame),selected));
        jump.disabled=!inlineOptions(frame).length;
        updateMaps.set(frame,()=>{jump.disabled=!inlineOptions(frame).length;});
        button.before(controls);
        revealPin(frame,lastField.get(frame)?.closest('.studio-answer-pin') || pins[0],true);
    }
    function prepare(button) {
        if (initialized.has(button)) return;
        const frame=button.nextElementSibling;
        const pins=frame?.querySelectorAll('.studio-answer-pin');
        if (!pins?.length || !frame.querySelector('img')) return;
        initialized.add(button);
        for (const pin of pins) {
            const input=pin.querySelector('input');
            if (input && !input.hasAttribute('aria-label') && !input.hasAttribute('aria-labelledby') && !input.labels?.length)
                input.setAttribute('aria-label','Answer '+pin.querySelector('strong').textContent);
        }
        // The surface preserves percentage positions in both layouts. Keep
        // the original controls together through zoom and layout switches.
        const surface=document.createElement('div');
        surface.className='studio-pin-surface';
        surface.append(...frame.childNodes);
        frame.append(surface);
        const image=frame.querySelector('img');
        if (image.alt.trim()) {
            const controls=document.createElement('div');
            controls.className='studio-pin-actions';
            button.before(controls);
            offerDescription(image,controls,'image description');
        }
        describePins(frame,pins);
        if (!image.complete) for (const event of ['load','error']) image.addEventListener(event,()=>fit(button),{once:true});
        const below=preferences.get(layoutKey(button));
        if (below!==undefined) manual.add(button);
        if (below && !frame.classList.contains('studio-answer-list')) layout(button);
        else if (below===undefined && pins.length>6 && !frame.classList.contains('studio-answer-list'))
            layout(button,'With more than six fields, students start with a numbered list. They can switch to typing on the image.');
        else if (image.complete) fit(button);
    }
    const selector='.studio-diagram .studio-answer-layout';
    document.querySelectorAll(references).forEach(prepareReference);
    document.querySelectorAll('.studio-diagram').forEach(prepareBank);
    document.querySelectorAll(selector).forEach(prepare);
    let resizeFrame;
    window.addEventListener('resize',()=>{
        cancelAnimationFrame(resizeFrame);
        resizeFrame=requestAnimationFrame(()=>document.querySelectorAll(selector).forEach(fit));
    });
    new MutationObserver(records=>{
        const mathChanges=new Set();
        for (const record of records) {
            if (record.type==='attributes') {
                const node=record.target;
                if (record.attributeName!=='data-readonly-question' && !node.matches('input,fieldset')) continue;
                const inputs=node.matches(fieldSelector)?[node]:node.querySelectorAll(fieldSelector);
                const affected=new Set(), maps=new Set();
                for (const input of inputs) {
                    const marker=inputMarkers.get(input);
                    if (marker?.isConnected) {
                        answerState(marker,input);
                        maps.add(marker.closest('.studio-answer-list'));
                    }
                    const inline=input.closest('.studio-pin-inline');
                    if (inline) updateMaps.get(inline)?.();
                    const bank=bankFor(input);
                    if (!bank) continue;
                    if (locked(input)) forget(bank,input);
                    affected.add(bank);
                }
                for (const frame of maps) if (frame) mapInstructions(frame);
                for (const bank of affected) refresh(bank,'Choose a label or type your answer.');
                continue;
            }
            // The editor writes the answer with jQuery. Its input event
            // does not bubble as a native event. Read the saved value once
            // per changed pin after the editor finishes updating its DOM.
            const pin=record.target.closest?.('.studio-answer-pin');
            if (pin) mathChanges.add(pin);
            const owner=record.target.closest?.('.studio-diagram') ||
                record.target.closest?.('.studio-label-scope')?.querySelector(':scope > .studio-diagram');
            if (owner) {
                prepareBank(owner);
                owner.querySelectorAll('.studio-answer-layout').forEach(prepare);
                const bank=banks.get(owner);
                if (bank && [...record.addedNodes,...record.removedNodes].some(node=>node.nodeType===1 &&
                    (node.matches('input,.studio-answer-pin,.studio-label-other') || node.querySelector(fieldSelector))))
                    rebase(owner);
            }
            for (const added of record.addedNodes) {
                if (added.nodeType!==1) continue;
                if (added.matches(references)) prepareReference(added);
                if (added.matches('img') && added.parentElement?.matches(references)) prepareReference(added.parentElement);
                added.querySelectorAll(references).forEach(prepareReference);
                if (owner) continue;
                if (added.matches('.studio-diagram')) prepareBank(added);
                added.querySelectorAll('.studio-diagram').forEach(prepareBank);
                if (added.matches(selector)) prepare(added);
                added.querySelectorAll(selector).forEach(prepare);
            }
        }
        for (const pin of mathChanges) {
            const input=pin.querySelector('input[type="hidden"][data-mq]');
            const marker=inputMarkers.get(input);
            if (marker?.isConnected && mathEditor(input)) answerState(marker,input);
        }
        if (selected && !selected.isConnected) select(null);
        if (dragged && !dragged.isConnected) dragged=null;
    }).observe(document.body || document.documentElement,{childList:true,subtree:true,
        attributes:true,attributeFilter:['disabled','readonly','type','data-readonly-question']});
    // Browser focus scrolling can leave a field behind the pinned row name
    // or clipped on the other edge, especially after a long Tab jump.
    document.addEventListener('focusin',event=>{
        const input=event.target;
        if (!input.matches?.('input,select,textarea')) return;
        const viewport=input.closest('[role="region"][aria-label="Table responses"]');
        if (!viewport || viewport.scrollWidth<=viewport.clientWidth) return;
        const row=input.closest('tr')?.querySelector('th[scope=row]');
        function reveal() {
            if (document.activeElement!==input) return;
            const frame=viewport.getBoundingClientRect();
            const rect=input.getBoundingClientRect();
            let left=frame.left+viewport.clientLeft+4, right=left+viewport.clientWidth-8;
            if (row && getComputedStyle(row).position==='sticky') {
                const sticky=row.getBoundingClientRect();
                if (getComputedStyle(viewport).direction==='rtl') right=Math.min(right,sticky.left-4);
                else left=Math.max(left,sticky.right+4);
            }
            if (rect.left<left || rect.right>right) {
                viewport.scrollLeft+=rect.left-left-Math.max(0,(right-left-rect.width)/2);
            }
        }
        reveal();
        // Safari also performs a deferred scroll after focusin.
        requestAnimationFrame(reveal);
    });
    for (const type of ['input','change','focusin','focusout']) document.addEventListener(type,event=>{
        const editor=event.target.closest?.('.studio-answer-pin .mq-editable-field');
        const input=editor && mathEditor(editor.previousElementSibling)===editor ?
            editor.previousElementSibling : markerInputs.get(event.target) || event.target;
        if (!input.matches?.(fieldSelector)) return;
        const marker=inputMarkers.get(input);
        if (type==='focusin') {
            const frame=input.closest('.studio-pin-surface')?.parentElement;
            if (frame) {
                lastField.set(frame,input);
                const inline=frame.classList.contains('studio-pin-inline');
                const view=inline?frame:marker?.closest('.studio-pin-expanded');
                if (view) {
                    const pin=inline?input.closest('.studio-answer-pin'):marker;
                    revealPin(view,pin);
                    // Native keyboard scrolling can run after focusin, leaving
                    // part of the field behind the bottom scrollbar.
                    requestAnimationFrame(()=>{
                        if (document.activeElement===event.target && view.contains(pin)) revealPin(view,pin);
                    });
                }
            }
        }
        if (marker?.isConnected) {
            answerState(marker,input);
            if (type.startsWith('focus')) marker.classList.toggle('current',type==='focusin');
        }
        const bank=bankFor(input);
        if (!bank || bank.writing || type==='focusout') return;
        bank.current=input;
        if (type==='input' || type==='change') {
            forget(bank,input);
            if (bankFor(selected)===bank) select(null);
        }
        refresh(bank,type==='change'?'Response updated.':'');
    },true);
    document.addEventListener('click', event => {
        const toggle = event.target.closest('.studio-diagram .studio-answer-layout');
        if (toggle) {
            manual.add(toggle);
            const key=layoutKey(toggle);
            layout(toggle);
            if (key) {
                preferences.set(key,toggle.nextElementSibling.classList.contains('studio-answer-list'));
                if (preferences.size>100) preferences.delete(preferences.keys().next().value);
            }
            return;
        }
        const chip=event.target.closest(chipSelector);
        if (chip && !chip.disabled) select(chip===selected?null:chip);
        else if (selected && event.target.matches(fieldSelector)) placeLabel(event,selected);
    });
    document.addEventListener('keydown', event => {
        if (event.key==='Escape') select(null);
        if (event.isComposing || event.defaultPrevented) return;
        const bank=bankFor(event.target);
        if (!bank) return;
        if (selected && event.key==='Enter' && available(bank,event.target) && bankFor(selected)===bank) {
            event.preventDefault();
            apply(event.target,selected);
            return;
        }
        const input=markerInputs.get(event.target);
        const key=event.key.toLowerCase();
        if (input && (key==='delete' || key==='backspace')) {
            event.preventDefault();
            erase(bank,input);
        } else if ((event.ctrlKey || event.metaKey) && !event.altKey && (key==='z' || key==='y')) {
            const back=key==='z' && !event.shiftKey;
            const changes=(back?bank.past:bank.future).at(-1);
            // Leave native typing undo alone. A programmatic placement has
            // no native undo record and may still have focus in the field.
            if (!changes || (!event.target.matches('button') && !changes.some(c=>c.input===event.target &&
                c.input.value===(back?c.after:c.before)))) return;
            event.preventDefault();
            travel(bank,back);
        }
    });
    document.addEventListener('dragstart', event => {
        const chip=event.target.closest(chipSelector);
        if (chip && !chip.disabled) {
            dragged=chip;
            select(chip);
            event.dataTransfer?.setData('text/plain',chip.textContent);
        }
    });
    document.addEventListener('dragend', event => {
        dragged=null;
        if (event.target === selected) select(null);
    });
    for (const type of ['dragover','drop']) document.addEventListener(type,event=>{
        if (dragged && event.target.matches('input,textarea,[contenteditable]')) {
            event.preventDefault();
            if (type==='drop' && selected===dragged) placeLabel(event,dragged);
        }
    });
})();
