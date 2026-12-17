import {nativeIllustration,nativeSettings} from './stemstudio-native.js';
import {reviewFilter,suggestFigures} from './stemstudio-review.js';
import {figureControlVisible,prepareFigureControls} from './stemstudio-figure-controls.js?v=3';
import {templates} from './stemstudio-templates.js';
import {openCrop} from './stemstudio-crop.js?v=1';

export function builder({root, byId, node, field, button, state, run, api, message, invalidateDraft, renderDraft, cropSources, importMeter}) {
    const picker = byId('picker');
    const tools = root.querySelector('.studio-compose-column');
    const outline = byId('outline');
    let catalog, loading, target;
    function load() {
        loading ??= fetch(root.dataset.root + '/img/studio/catalog.json?v=4').then(async response => {
            if (!response.ok) throw new Error('Could not open the catalog.');
            catalog = await response.json();
            for (const [id, name, subject] of [['wave','Wave graph','Physics'],['punnett','Blank Punnett square','Biology'],['heating','Heating curve','Chemistry']]) {
                catalog.figures['native-'+id]=[name,subject,'MyOpenSTEM',{}];
            }
            return catalog;
        }).catch(error => { loading = null; throw error; });
        return loading;
    }
    const imageUrl = id => {
        if (id.startsWith('native-')) return root.dataset.root+'/img/quickscience/'+
            ({'native-wave':'waves','native-punnett':'punnett-square','native-heating':'heating-curve'})[id]+'.png';
        if (!/^[a-z0-9-]+$/.test(id)) return '';
        return (id.startsWith('studio-') ? '../assessment/qimages/' :
            root.dataset.root+'/img/studio/') + id + '.png';
    };
    function changed() {
        invalidateDraft();
        renderDraft();
    }
    function append(question) {
        if (state.draft.published) state.draft = {title:'', questions:[]};
        if (state.draft.questions.length>=100) return message('Start another draft after 100 questions.', true);
        onlyFlagged=false;
        state.draft.questions.push(question);
        changed();
        byId('draft-questions').lastElementChild.scrollIntoView({block:'start'});
    }
    function openTools(open) {
        byId('source-panel').hidden=true;
        tools.hidden = !open;
        outline.hidden = open;
    }
    byId('hide-tools').onclick = () => openTools(false);
    byId('new').onclick = () => byId('add-draft').click();
    byId('ask').onclick = () => {
        openTools(true);
        byId('compose').elements.brief.focus();
    };
    byId('upload').onclick = () => {
        openTools(true);
        byId('source-materials').open = true;
        byId('worksheet-source').scrollIntoView({block:'center'});
        byId('worksheet-source').elements.file.focus();
    };
    byId('browse').onclick = () => browse();
    byId('close-picker').onclick = () => picker.close();

    function select(entry) {
        picker.close();
        if (entry.question) return append(structuredClone(entry.question));
        const diagram = entry.id ? {id:entry.id,alt:entry.title} : null;
        if (target) {
            delete target.pin;
            for (const part of target.parts || []) delete part.pin;
            target.diagram = diagram;
            if (target.worksheetImport) {
                target.verified=target.approved=target.answerVerified=false;
                delete target.answerSeal;
                delete target.sourceCheck;
                delete target.answerCheck;
            }
            delete target.figure;
            return changed();
        }
        const question = {type:'essay', points:2,title:entry.title.slice(0,254),
            prompt:entry.objective ? 'Explain how to '+entry.objective.replace(/[.;]$/,'')+'. Give an example.' :
                'Explain one relationship shown in this figure. Use two details from the figure as evidence.',
            rubric:entry.objective ? 'Explains the method accurately | 1\nProvides a valid example | 1' :
                'Identifies a correct relationship | 1\nSupports the claim with two details | 1'};
        if (diagram) question.diagram = diagram;
        if (entry.section) {
            question.librarySection = entry.section.slice(0,160);
            question.sourceLabel = (entry.course + ' · ' + entry.section).slice(0,254);
            if (!state.draft.questions.length) state.draft.library = {book:entry.course,chapter:entry.chapter,section:question.librarySection};
        }
        append(question);
    }
    async function browse(item = null) {
        target = item;
        try { await load(); } catch (error) { return message(error.message,true); }
        const form = byId('filter');
        const results = byId('results');
        const entries = templates();
        for (const [id,[title,subject,description]] of Object.entries(catalog.figures)) {
            entries.push({id,title,subject,description,source:id.startsWith('shelf-')?'bookSHelf':id.startsWith('native-')?'MyOpenSTEM':'verSHion'});
        }
        const curriculum = [];
        for (const [course,chapter,section,objectives,ids] of catalog.sections) {
            const context = {course,chapter,section,subject:course,source:'bookSHelf'};
            for (const objective of objectives) curriculum.push({...context,title:objective,objective});
            for (const id of ids) curriculum.push({...context,id,title:catalog.figures[id][0]});
            if (!ids.length && !objectives.length) curriculum.push({...context,title:section,objective:'apply '+section});
        }
        let matches, limit, query='', mode=item?'figures':'questions';
        const selected = {};
        function paint() {
            results.replaceChildren();
            byId('matches').textContent = matches.length ? matches.length+' results'+(item && mode==='figures'?' · Best matches for this question first':'') : 'No matches. Try another topic or clear a filter.';
            for (const entry of matches.slice(0,limit)) {
                const tile = button('',results,()=>select(entry));
                const id = entry.id || entry.question?.diagram?.id;
                if (id) {
                    const img = node('img',null,tile);
                    img.alt = '';
                    img.loading = 'lazy';
                    img.src = imageUrl(id);
                }
                node('small',[entry.subject,entry.unit,entry.level,entry.source,entry.section].filter(Boolean).join(' · '),tile);
                node('strong',entry.title,tile);
                if (entry.question) {
                    const q=entry.question;
                    node('span',q.prompt.replace('{{value}}',q.variants?.split(',')[0]??''),tile);
                } else if (!entry.objective) node('span',entry.description,tile);
            }
            byId('more').hidden = matches.length<=limit;
        }
        function filter() {
            const terms = query.toLowerCase().trim().split(/\s+/);
            matches = candidates.filter(e=>terms.every(term=>[e.title,e.subject,e.unit,e.topic,e.level,e.objective,e.section,e.chapter,e.description,e.question?.prompt]
                .join(' ').toLowerCase().includes(term)));
            limit=18;
            paint();
        }
        let candidates;
        function controls() {
            form.replaceChildren();
            const modes = {questions:'Ready-to-use questions',figures:'Figures',course:'bookSHelf curriculum'};
            if (item) delete modes.questions;
            field(form,'Browse',mode,value=>{
                mode=value;
                Object.keys(selected).forEach(key=>delete selected[key]);
                controls();
            },{choices:modes});
            candidates = mode==='course' ? curriculum.filter(e=>!item||e.id) : entries.filter(e=>mode==='figures'?e.id:e.question);
            if (item && mode==='figures') candidates=suggestFigures(candidates,item);
            const keys = mode==='course'?['course','chapter','section']:mode==='figures'?['source','subject']:['subject','unit','topic','level'];
            keys.forEach((key,i)=>{
                const choices = [...new Set(candidates.map(e=>e[key]))];
                if (key==='subject') choices.sort();
                field(form,key==='level'?'Difficulty':key[0].toUpperCase()+key.slice(1),selected[key]||'',value=>{
                    selected[key]=value;
                    keys.slice(i+1).forEach(k=>delete selected[k]);
                    controls();
                },{choices:{'':'All',...Object.fromEntries(choices.map(label=>[label,label]))}});
                if (selected[key]) candidates=candidates.filter(e=>e[key]===selected[key]);
            });
            field(form,'Search topics and objectives',query,value=>{query=value;filter();},{type:'search'});
            filter();
        }
        byId('more').onclick = () => { limit+=18; paint(); };
        controls();
        picker.showModal();
        form.querySelector('input').focus();
    }

    async function illustrationEditor(source,figure,details,img,review,item) {
        const native=Object.hasOwn(nativeSettings,source);
        const values={...figure.params};
        const parse=data=>new DOMParser().parseFromString(data,'image/svg+xml').documentElement;
        let svg;
        if (native) svg=parse(nativeIllustration(source,values));
        else {
            const response=await fetch(root.dataset.root+'/img/studio/sources/'+source+'.json');
            if (!response.ok) throw new Error('Source illustration unavailable.');
            svg=parse(await response.json());
        }
        if (svg.localName!=='svg') throw new Error('Invalid illustration.');
        const labels=[...svg.querySelectorAll('text,tspan')].flatMap(el=>[...el.childNodes])
            .filter(n=>n.nodeType===Node.TEXT_NODE && n.textContent.trim());
        details.hidden=false;
        node('summary','Edit illustration',details);
        const controls=node('div',null,details);
        controls.className='studio-fields studio-params';
        if (native) for (const [key,title,initial,min,max] of nativeSettings[source]) {
            field(controls,title,values[key]??initial,v=>{values[key]=Number(v);},{type:'number',min,max,step:'any'});
        }
        labels.forEach((label,index)=>{
            if (native && /^-?\d+$/.test(label.textContent)) return;
            const original=label.textContent;
            field(controls,'Label '+(index+1),values[index]??original,value=>{
                if (value===original) delete values[index];
                else values[index]=value;
            }).maxLength=300;
        });
        const colors=[...new Set((svg.outerHTML.match(/#[a-f0-9]{6}\b/ig)||[]))];
        colors.forEach(color=>field(controls,'Replace '+color,values[color]||color,value=>{values[color]=value;},{type:'color'}));
        node('p','Clear a label to leave a blank. Place an answer field over it after applying changes.',details);
        button('Apply illustration changes',details,()=>run('Updating illustration…',async()=>{
            const edited=native?parse(nativeIllustration(source,values)):svg.cloneNode(true);
            const texts=[...edited.querySelectorAll('text,tspan')].flatMap(el=>[...el.childNodes])
                .filter(n=>n.nodeType===Node.TEXT_NODE && n.textContent.trim());
            texts.forEach((t,i)=>{ if (Object.hasOwn(values,i)) t.textContent=values[i]; });
            // Only decode the drawing as an image. Never mount source markup in the editor.
            const data=new XMLSerializer().serializeToString(edited).replace(/#[a-f0-9]{6}\b/ig,
                color=>/^#[a-f0-9]{6}$/i.test(values[color])?values[color]:color);
            const image=new Image();
            image.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(data);
            await image.decode();
            const canvas=document.createElement('canvas');
            canvas.width=image.naturalWidth;
            canvas.height=image.naturalHeight;
            canvas.getContext('2d').drawImage(image,0,0);
            const form=new FormData();
            form.set('file',await new Promise(resolve=>canvas.toBlob(resolve)),'illustration.png');
            const {id}=await api('saveIllustration',form);
            if (item.diagram!==figure || !state.draft.questions.includes(item)) return 'Question changed. Illustration was not replaced.';
            Object.assign(figure,{id,source,params:{...values}});
            img.src=imageUrl(id);
            details.open=false;
            review();
            invalidateDraft();
            return 'Illustration updated. Check the image description and answers.';
        }));
    }

    function figureEditor(item, card) {
        const figure = item.diagram;
        const actions = node('div',null,card);
        actions.className='studio-actions';
        button(figure?'Replace figure':'Insert figure',actions,()=>browse(item));
        button('Crop from worksheet',actions,()=>openCrop({
            root, node, field, button, api, item, source:cropSources.get(item),
            active:()=>state.draft.questions.includes(item) && item.diagram===figure,
            applied:file=>{
                cropSources.set(item,file);
                changed();
                const index=state.draft.questions.indexOf(item);
                byId('draft-questions').children[index]?.scrollIntoView({block:'nearest'});
                message('Crop applied. Check the answer and place any answer boxes again.');
            }
        }));
        if (!figure) {
            const upload = field(actions,'Use your own PNG, JPEG or WebP','',null,{type:'file'});
            upload.accept='image/png,image/jpeg,image/webp';
            upload.onchange=()=>run('Saving illustration…',async()=>{
                const file=upload.files[0];
                if (!file) return '';
                if (file.size>4000000) throw new Error('Choose an image up to 4 MB.');
                const form=new FormData();
                form.set('file',file);
                const {id}=await api('saveIllustration',form);
                if (!state.draft.questions.includes(item) || item.diagram) return 'Question changed. Please select the image again.';
                card.dispatchEvent(new Event('studio-edit'));
                item.diagram={id,alt:''};
                delete item.figure;
                changed();
                return 'Add an image description before checking the question.';
            });
            return;
        }
        const parts = item.type==='multipart' ? item.parts : [item];
        const review = () => card.dispatchEvent(new Event('studio-edit'));
        const clear = () => { review(); parts.forEach(part=>delete part.pin); };
        if (root.dataset.redraw==='1' && item.worksheetImport && !figure.source && figure.id.startsWith('studio-')) {
            const redraw=button('Redraw crop with AI',actions,()=>run('Rebuilding and checking the figure…',async()=>{
                const meter=importMeter();
                meter.begin();
                let result;
                try { result=await api('redrawCrop',{id:figure.id}); }
                finally { meter.update(result?.usage || (await api('importCost').catch(()=>({}))).usage); }
                if (!result.diagram) return 'Could not verify the redraw. Original retained. Try Crop from worksheet or Replace figure.';
                if (item.diagram!==figure || !state.draft.questions.includes(item)) return 'Question changed. Figure was not replaced.';
                clear();
                item.diagram=result.diagram;
                item.sourceWarning='Check the new figure, description and answer against the worksheet.';
                changed();
                return 'Redraw added. Use Undo to restore the original crop.';
            }));
            redraw.title='Uses your configured worksheet models and adds to import costs. Available for the latest upload.';
        }
        button('Remove figure',actions,()=>{clear();delete item.diagram;changed();});
        const panel = node('div',null,card);
        panel.className='studio-art';
        const board = node('div',null,panel);
        board.className='studio-board';
        const img=node('img',null,board);
        img.alt=figure.alt;
        img.src=imageUrl(figure.id);
        field(panel,'Image description for students',figure.alt,value=>{img.alt=figure.alt=value;invalidateDraft();}).maxLength=500;
        const details=node('details',null,panel);
        details.hidden=true;
        const source = figure.source || figure.id;
        load().then(()=>{
            if (Object.hasOwn(nativeSettings,source) || /^shelf-[0-9a-f]{20}$/.test(source)) return illustrationEditor(source,figure,details,img,review,item);
            const params=catalog.figures[source]?.[3];
            if (!params || !Object.keys(params).length) return;
            details.hidden=false;
            node('summary','Edit figure parameters',details);
            if (root.dataset.engine!=='1') {
                node('p','The verSHion renderer is unavailable. You can still position answer fields.',details);
                return;
            }
            const values=Object.fromEntries(Object.entries(figure.params || {}).filter(([key])=>Object.hasOwn(params,key)));
            prepareFigureControls(source,values);
            const inputs=new Map();
            const updateVisibility=()=>{
                for (const [key,input] of inputs) {
                    input.parentElement.hidden=!figureControlVisible(source,key,values);
                }
            };
            // Surface common edits without making teachers rewrite the
            // drawing. Always rebuild from the current JSON after a raw edit.
            const quick=source==='geometry-diagram'?node('div',null,details):null;
            function syncDrawing() {
                if (!quick) return;
                quick.textContent='';
                quick.className='studio-fields studio-params';
                const raw=inputs.get('diagram');
                if (!raw) return;
                let drawing;
                try { drawing=JSON.parse(raw.value); } catch { return; }
                const write=()=>{
                    values.diagram=JSON.stringify(drawing);
                    raw.value=values.diagram;
                };
                if (Array.isArray(drawing?.scales)) drawing.scales.forEach((scale,index)=>{
                    if (!Number.isFinite(scale?.level)) return;
                    field(quick,'Liquid level '+(index+1),scale.level,v=>{
                        if (v==='' || !Number.isFinite(Number(v))) return;
                        scale.level=Number(v);
                        write();
                    },{type:'number',step:'any',min:Math.min(scale.start,scale.end),max:Math.max(scale.start,scale.end)});
                });
                if (Array.isArray(drawing?.labels)) drawing.labels.slice(0,48).forEach((label,index)=>{
                    if (typeof label?.text!=='string') return;
                    field(quick,'Diagram label '+(index+1),label.text,v=>{
                        label.text=v;
                        write();
                    });
                });
            }
            const controls=node('div',null,details);
            controls.className='studio-fields studio-params';
            for (const [key,[label,kind,range,initial]] of Object.entries(params)) {
                const numeric=['integer','number'].includes(kind);
                const [min,max]=range.split('..');
                const options=numeric?{type:'number',min,max,step:kind==='integer'?1:'any'}:
                    kind==='choice'?{choices:Object.fromEntries(range.split(' | ').map(s=>[s,s]))}:
                    kind==='bool'?{type:'checkbox'}:kind==='color'?{type:'color'}:kind==='multiline'?{rows:5}:{};
                const input=field(controls,label,values[key]??initial,v=>{
                    values[key]=numeric?Number(v):v;
                    if (key==='diagram') syncDrawing();
                    if (['instrument','model','axes_mode','picture','shape_shade','axis_style','xmin','ymin','x_from','y_from'].includes(key)) {
                        if (key==='axes_mode') {
                            prepareFigureControls(source,values);
                            for (const [name,control] of inputs) {
                                if (/^[xy](min|max|step)$/.test(name) && Object.hasOwn(values,name)) control.value=values[name];
                            }
                        }
                        updateVisibility();
                    }
                },options);
                inputs.set(key,input);
            }
            syncDrawing();
            updateVisibility();
            const regenerate=()=>run('Rendering figure…',async()=>{
                const {id}=await api('renderFigure',{id:source,params:values});
                if (item.diagram!==figure || !state.draft.questions.includes(item)) return 'Question changed. Figure was not replaced.';
                Object.assign(figure,{id,source,params:{...values}});
                img.src=imageUrl(id);
                details.open=false;
                review();
                invalidateDraft();
                return 'Figure updated. Check the answer positions and key.';
            });
            button('Apply figure changes',details,regenerate);
            button('Regenerate figure',actions,regenerate);
        }).catch(()=>message('The figure controls could not load.',true));
        if (!parts.length || parts.some(p=>!['number','string','numfunc'].includes(p.type))) {
            node('p','Choose number, text or expression for each field you want on this image.',panel);
            if (item.type==='essay') {
                button('Make this a number answer',panel,()=>{
                    item.type='number';
                    item.number ||= '';
                    item.pin={x:50,y:50};
                    review();
                    changed();
                });
                button('Make this a text answer',panel,()=>{
                    item.type='string';
                    if (!item.prompt.includes('___')) item.prompt+=' ___';
                    item.pin={x:50,y:50};
                    review();
                    changed();
                });
            }
            return;
        }
        let current=0;
        const selectors=node('div',null,panel);
        selectors.className='studio-fields';
        const partChoice=field(selectors,'Place answer','0',v=>{current=Number(v);positions();},
            {choices:Object.fromEntries(parts.map((p,i)=>[i,'Part '+(i+1)]))});
        const move=(x,y)=>{
            review();
            parts[current].pin={x:Math.min(100,Math.max(0,x)),y:Math.min(100,Math.max(0,y))};
            positions();
            invalidateDraft();
        };
        const pos=['x','y'].map((axis,i)=>field(selectors,i?'Top (%)':'Left (%)','',v=>{
            const pin=parts[current].pin || {x:50,y:50};
            move(i?pin.x:Number(v),i?Number(v):pin.y);
        },{type:'number',max:100}));
        function positions() {
            board.querySelectorAll('span').forEach(n=>n.remove());
            parts.forEach((part,i)=>{
                if (!part.pin) return;
                const mark=node('span',String(i+1),board);
                mark.onpointerdown=e=>{
                    e.stopPropagation();
                    mark.setPointerCapture(e.pointerId);
                    const rect=board.getBoundingClientRect();
                    current=i;
                    partChoice.value=String(i);
                    const coords=event=>[Math.round(100*(event.clientX-rect.left)/rect.width),Math.round(100*(event.clientY-rect.top)/rect.height)];
                    mark.onpointermove=event=>{
                        const [x,y]=coords(event);
                        mark.style.left=x+'%';
                        mark.style.top=y+'%';
                    };
                    mark.onpointercancel=positions;
                    mark.onpointerup=event=>{ move(...coords(event)); };
                };
                mark.style.left=part.pin.x+'%';
                mark.style.top=part.pin.y+'%';
                if (i===current) mark.className='active';
            });
            pos[0].value=parts[current].pin?.x??'';
            pos[1].value=parts[current].pin?.y??'';
        }
        board.onclick=event=>{
            if (event.target!==img && event.target!==board) return;
            const rect=board.getBoundingClientRect();
            move(Math.round(100*(event.clientX-rect.left)/rect.width),Math.round(100*(event.clientY-rect.top)/rect.height));
            current=(current+1)%parts.length;
            partChoice.value=String(current);
            positions();
        };
        positions();
        node('p','Click the image or set both percentages. For multiple parts, place each answer in order.',panel);
        button('Move all answers below the image',panel,()=>{clear();positions();invalidateDraft();});
        field(panel,'Optional draggable labels, separated by commas',figure.labels,v=>{figure.labels=v;invalidateDraft();}).maxLength=400;
    }
    let lastReview=-1,onlyFlagged=false;
    const toggle=byId('filter-review');
    toggle.onclick=()=>{
        onlyFlagged=!onlyFlagged;
        summary();
        if (onlyFlagged) byId('next-review').click();
    };
    byId('next-review').onclick=()=>{
        const items=state.draft.questions;
        for (let i=1;i<=items.length;i++) {
            const index=(lastReview+i)%items.length;
            const q=items[index];
            if (q.worksheetImport && !q.verified && !q.approved) {
                lastReview=index;
                const card=byId('draft-questions').children[index];
                card.scrollIntoView({block:'start'});
                card.querySelector('textarea')?.focus({preventScroll:true});
                return;
            }
        }
    };
    function summary() {
        const outline=byId('order');
        outline.replaceChildren();
        const items=state.draft.questions;
        const imports=items.filter(q=>q.worksheetImport);
        const verified=imports.filter(q=>q.answerVerified ?? q.verified).length;
        const {active,pending}=reviewFilter(items,onlyFlagged,byId('draft-questions').children);
        onlyFlagged=active;
        toggle.hidden=!pending;
        toggle.setAttribute('aria-pressed',String(active));
        toggle.textContent=active?'Show all questions':'Needs review only ('+pending+')';
        byId('review-tools').hidden=!imports.length;
        byId('compare').hidden=!imports.length;
        byId('next-review').hidden=!pending;
        byId('review-count').textContent=imports.length?verified+' of '+imports.length+' answers checked · '+imports.filter(q=>q.verified).length+' automatically approved · '+pending+(pending===1?' question needs review':' questions need review'):'';
        node('h2','Assignment outline',outline);
        node('p',items.length+' questions · '+items.reduce((n,q)=>n+Number(q.points||0),0)+' points',outline);
        items.forEach((q,i)=>button((i+1)+'. '+(q.title||q.prompt||'Untitled question').slice(0,70),outline,()=>{
            const card=byId('draft-questions').children[i];
            if (card.hidden) {onlyFlagged=false;summary();}
            card.scrollIntoView({block:'start'});
            card.querySelector('select')?.focus({preventScroll:true});
        }));
        let start;
        [...outline.querySelectorAll('button')].forEach((row,i)=>{
            row.draggable=true;
            row.title='Drag to reorder or click to edit';
            row.ondragstart=e=>{ start=i; e.dataTransfer.setData('text/plain',String(i)); };
            row.ondragend=()=>{start=undefined; row.classList.remove('drop');};
            row.ondragover=e=>{ if (start!==undefined) {e.preventDefault();row.classList.add('drop');} };
            row.ondragleave=()=>row.classList.remove('drop');
            row.ondrop=e=>{
                if (start===undefined) return;
                e.preventDefault();
                row.classList.remove('drop');
                if (start!==i) {
                    items.splice(i,0,items.splice(start,1)[0]);
                    changed();
                }
            };
        });
        if (!items.length) button('Explore templates',outline,()=>browse());
        byId('finish').hidden=!state.draft.published;
        byId('new').disabled=items.length>=100 && !state.draft.published;
    }
    return {figureEditor,summary,append};
}
