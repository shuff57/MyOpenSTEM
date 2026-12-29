import {nativeIllustration,nativeSettings} from './stemstudio-native.js';
import {hiddenFigureDetails} from './stemstudio-figure-description.js?v=1';
import {reviewFilter,suggestFigures} from './stemstudio-review.js';
import {figureControlVisible,prepareFigureControls,prepareFigureCatalog,figureDisplayLabels,figureInput} from './stemstudio-figure-controls.js?v=6';
import {templates} from './stemstudio-templates.js';
import {openCrop} from './stemstudio-crop.js?v=1';
import {targetEditor} from './stemstudio-target.js?v=3';
import {markImage} from './stemstudio-markup.js?v=1';
import {matchesFigure, studentEdits, figurePreview, readFigureSpec, checkedFigureParams, saveFigureSpec, zoomControl} from './stemstudio-figure-preview.js?v=2';

// A teacher reference can contain prose, worked solutions or diagrams. Only split a complete
// list of spatial labels, with a unique position on each line and one short answer per label.
function diagramLabels(item) {
    if (item.type!=='essay' || !item.diagram || typeof item.referenceKey!=='string' ||
        item.parts?.length || !Number.isInteger(item.points) || item.points<1 || item.points>9998) return;
    const lines=item.referenceKey.trim().split(/\r\n?|\n/);
    if (lines.length<2 || lines.length>6) return;
    const used=new Set();
    const parts=[];
    const total=item.points*100;
    for (const [i,line] of lines.entries()) {
        const pair=line.split(':');
        if (pair.length!==2) return;
        const [position,answer]=pair.map(s=>s.trim());
        const words=position.toLowerCase().replace(/\bupper\b/g,'top').replace(/\blower\b/g,'bottom')
            .replace(/\b(?:middle|centre)\b/g,'center').split(/[ -]+/);
        if (words.length>2 || words.some(word=>!['top','bottom','left','right','center'].includes(word)) ||
            words.length===2 && (words[0]===words[1] || words.every(w=>['top','bottom'].includes(w)) ||
                words.every(w=>['left','right'].includes(w)))) return;
        // Treat aliases like "upper left" and "left-top" as the same position.
        const key=words.filter(w=>w!=='center').sort().join(' ');
        if (used.has(key) || answer.length>120 || !/^[\p{L}\p{N}][\p{L}\p{M}\p{N} ’'()‐‑–-]*$/u.test(answer) ||
            /\bor\b/i.test(answer)) return;
        used.add(key);
        const points=(Math.floor(total/lines.length)+(i<total%lines.length?1:0))/100;
        parts.push({type:'string',prompt:position+' ___',blankanswer:answer,points});
    }
    return parts;
}

export function builder({root, byId, node, field, button, state, run, api, message, invalidateDraft, renderDraft, cropSources, importMeter, navigation}) {
    const picker = byId('picker');
    const tools = root.querySelector('.studio-compose-column');
    const outline = byId('outline');
    let catalog, loading, target, paletteId=0;
    const catalogVersion = root.dataset.catalogVersion || '5';
    const contract = root.dataset.figureContract;
    function renderFigure(id, params, preview=false) {
        const body={id,params};
        if (contract) body.contract=contract;
        if (preview) body.preview=true;
        return api('renderFigure',body);
    }
    function load() {
        loading ??= fetch(root.dataset.root + '/img/studio/catalog.json?v='+catalogVersion).then(async response => {
            if (!response.ok) throw new Error('Could not open the catalog.');
            catalog = await response.json();
            if (contract && (!catalog.figureImages || catalog.vershion?.schema!==2 || catalog.vershion?.contract!==contract)) {
                throw new Error('The figure library has changed. Reload Studio to continue.');
            }
            prepareFigureCatalog(catalog.figures, catalog.figureImages);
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
        if (id.startsWith('studio-')) return '../assessment/qimages/'+id+'.png';
        return root.dataset.root+'/img/studio/'+id+'.png?v='+catalogVersion;
    };
    // Preserve old draft IDs verbatim, including pre-positioned template
    // answers. Only new picker selections use the current rendered pixels.
    const pickerImage = id => catalog.figureImages?.[id] || id;
    function changed() {
        invalidateDraft();
        renderDraft();
    }
    function append(question) {
        if (state.draft.published) state.draft = {title:'', questions:[]};
        if (state.draft.questions.length>=100) return message('Start another draft after 100 questions.', true);
        onlyFlagged=false;
        state.draft.questions.push(question);
        invalidateDraft();
        renderDraft({index:state.draft.questions.length-1});
    }
    function openTools(open) {
        byId('source-panel').hidden=true;
        tools.hidden = !open;
        outline.hidden = open;
    }
    byId('hide-tools').onclick = () => openTools(false);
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

    function select(entry, edited) {
        picker.close();
        if (entry.question) return append(structuredClone(entry.question));
        const id=entry.id && pickerImage(entry.id);
        const diagram = edited || (id ? {id,alt:entry.title} : null);
        if (!edited && id && id!==entry.id) diagram.source=entry.id;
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
    async function previewImage(id,params) {
        const {png,labels}=await renderFigure(id,params,true);
        if (!png) throw new Error('Try again after refreshing the page.');
        return {src:'data:image/png;base64,'+png,labels};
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
        }
        let matches, limit, query='', mode=item?'figures':'questions';
        const selected = {};
        // Keep the filtered tiles (and the teacher's place) behind a close-up.
        // A tap on a tile must never replace an existing diagram or its pins.
        function inspect(entry, tile) {
            const scroll=picker.scrollTop;
            const elements=[form,byId('matches'),results,byId('more')].filter(el=>!el.hidden);
            elements.forEach(el=>{el.hidden=true;});
            const view=node('div',null,picker);
            view.className='studio-figure-inspect';
            const back=button('Back to results',view,restore);
            function restore() {
                picker.removeEventListener('close',restore);
                view.remove();
                elements.forEach(el=>{el.hidden=false;});
                if (picker.open) {
                    tile.focus({preventScroll:true});
                    picker.scrollTop=scroll;
                }
            }
            picker.addEventListener('close',restore);
            node('h3',entry.title,view);
            const image=node('img');
            zoomControl(view,image,node,button);
            image.alt=entry.title;
            image.src=imageUrl(pickerImage(entry.id));
            const caption=node('p',entry.description || entry.section,view);
            const params=catalog.figures[entry.id][3];
            const hiddenParams=studentEdits(entry.id,params);
            const keys=Object.keys(hiddenParams);
            const canHide=keys.length && root.dataset.engine==='1';
            const note=node('p','',view);
            note.setAttribute('role','status');
            const actions=node('div',null,view);
            actions.className='studio-actions';
            let choice, use;
            if (canHide) {
                choice=field(view,'Hide answer labels for students',false,async checked=>{
                    note.textContent='';
                    image.src=imageUrl(pickerImage(entry.id));
                    if (!checked) return;
                    use.disabled=choice.disabled=true;
                    note.textContent='Preparing a student copy…';
                    try {
                        image.src=(await previewImage(entry.id,hiddenParams)).src;
                        note.textContent='Check the picture and its description before assigning.';
                    } catch (error) {
                        choice.checked=false;
                        note.textContent='Student copy unavailable. '+error.message+' Showing the original.';
                    } finally { use.disabled=choice.disabled=false; }
                },{type:'checkbox'});
                caption.after(choice.parentElement);
            }
            if (keys.length) note.textContent='The default figure may include answers. Check what students will see.';
            if (item?.pin || item?.parts?.some(p=>p.pin)) node('p','Replacing the figure clears answer positions. You can place them again.',view);
            use=button(item?.diagram?'Replace figure':item?'Insert figure':'Start a question',actions,async()=>{
                if (!choice?.checked) return select(entry);
                back.disabled=use.disabled=choice.disabled=true;
                note.textContent='Saving student copy…';
                try {
                    const {id}=await renderFigure(entry.id,hiddenParams);
                    if (picker.open && view.isConnected) select(entry,{id,source:entry.id,params:hiddenParams,alt:entry.title});
                } catch (error) {
                    note.textContent='Figure not added. '+error.message+' Try again or choose another figure.';
                } finally { back.disabled=use.disabled=choice.disabled=false; }
            });
            use.className='studio-primary';
            picker.scrollTop=0;
            back.focus();
        }
        function paint() {
            results.replaceChildren();
            byId('matches').textContent = matches.length ? matches.length+' results'+(item && mode==='figures'?' · Best matches for this question first':'') : 'No matches. Try another topic or clear a filter.';
            for (const entry of matches.slice(0,limit)) {
                const tile = button('',results,()=>entry.id && !entry.question ? inspect(entry,tile) : select(entry));
                const id = entry.id || entry.question?.diagram?.id;
                if (id) {
                    const img = node('img',null,tile);
                    img.alt = '';
                    img.loading = 'lazy';
                    img.src = imageUrl(entry.question ? id : pickerImage(id));
                }
                node('small',[entry.subject,entry.unit,entry.level,entry.source,entry.section].filter(Boolean).join(' · '),tile);
                node('strong',entry.title,tile);
                if (entry.id && !entry.question) {
                    const settings=catalog.figures[entry.id][3];
                    const editable=Object.keys(settings).length;
                    node('small',editable ? (root.dataset.engine==='1'?'Edit parameters':'Image only') :
                        'Edit labels and colors',tile).className='studio-figure-type';
                }
                if (entry.question) {
                    const q=entry.question;
                    node('span',q.prompt.replace('{{value}}',q.variants?.split(',')[0]??''),tile);
                } else if (!entry.objective) node('span',entry.description,tile);
            }
            byId('more').hidden = matches.length<=limit;
        }
        function filter() {
            matches = candidates.map(entry=>({entry,score:matchesFigure(entry,catalog.figures[entry.id]?.[3],query)}))
                .filter(hit=>hit.score).sort((a,b)=>b.score-a.score).map(hit=>hit.entry);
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
            field(form,mode==='figures'?'Search figures and settings':'Search topics and objectives',
                query,value=>{query=value;filter();},{type:'search'});
            filter();
        }
        byId('more').onclick = () => { limit+=18; paint(); };
        controls();
        picker.showModal();
        form.querySelector('input').focus();
    }

    async function illustrationEditor(source,figure,details,img,review,item,applyToCopy=null,prepareCopy=null) {
        const native=Object.hasOwn(nativeSettings,source);
        const values={...figure.params};
        const parse=data=>new DOMParser().parseFromString(data,'image/svg+xml').documentElement;
        let svg;
        if (native) svg=parse(nativeIllustration(source,values));
        else {
            const response=await fetch(root.dataset.root+'/img/studio/sources/'+source+'.json?v='+catalogVersion);
            if (!response.ok) throw new Error('Source illustration unavailable.');
            svg=parse(await response.json());
        }
        if (svg.localName!=='svg') throw new Error('Invalid illustration.');
        const labels=[...svg.querySelectorAll('text,tspan')].flatMap(el=>[...el.childNodes])
            .filter(n=>n.nodeType===Node.TEXT_NODE && n.textContent.trim());
        details.hidden=false;
        node('summary','Edit illustration',details);
        const reset=()=>{
            for (const k of Object.keys(values)) delete values[k];
            Object.assign(values,figure.params);
            for (const [input,key,initial] of fields) input.value=values[key]??initial;
        };
        const fields=[];
        const preview=figurePreview({details,node,button,img,reset,local:true,
            render:async params=>(await draw(params)).toDataURL()});
        const controls=node('div',null,preview.body);
        controls.className='studio-fields studio-params';
        if (native) for (const [key,title,initial,min,max] of nativeSettings[source]) {
            const input=field(controls,title,values[key]??initial,v=>{
                values[key]=Number(v);
                preview.changed(values);
            },{type:'number',min,max,step:'any'});
            input.required=true;
            fields.push([input,key,initial]);
        }
        labels.forEach((label,index)=>{
            if (native && /^-?\d+$/.test(label.textContent)) return;
            const original=label.textContent;
            const input=field(controls,'Label '+(index+1),values[index]??original,value=>{
                if (value===original) delete values[index];
                else values[index]=value;
                preview.changed(values);
            });
            input.maxLength=300;
            fields.push([input,index,original]);
        });
        const colors=[...new Set((svg.outerHTML.match(/#[a-f0-9]{6}\b/ig)||[]))];
        colors.forEach(color=>{
            const input=field(controls,'Replace '+color,values[color]||color,value=>{
                values[color]=value;
                preview.changed(values);
            },{type:'color'});
            fields.push([input,color,color]);
        });
        node('p','Clear a label to leave a blank. Place an answer field over it after applying changes.',details);
        async function draw(params) {
            // Recolor the source before inserting text. A label that contains
            // a color code must remain exactly as the teacher entered it.
            const xml=native?nativeIllustration(source,params):new XMLSerializer().serializeToString(svg);
            const edited=parse(xml.replace(/#[a-f0-9]{6}\b/ig,
                color=>/^#[a-f0-9]{6}$/i.test(params[color])?params[color]:color));
            const texts=[...edited.querySelectorAll('text,tspan')].flatMap(el=>[...el.childNodes])
                .filter(n=>n.nodeType===Node.TEXT_NODE && n.textContent.trim());
            texts.forEach((t,i)=>{ if (Object.hasOwn(params,i)) t.textContent=params[i]; });
            prepareCopy?.(edited);
            // Only decode the drawing as an image. Never mount source markup in the editor.
            // Use the same opaque raster for preview and Apply. Direct SVG
            // display can change text antialiasing on a scaled phone preview.
            const data=new XMLSerializer().serializeToString(edited);
            const image=new Image();
            image.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(data);
            await image.decode();
            if (!image.naturalWidth || !image.naturalHeight || image.naturalWidth*image.naturalHeight>16000000) {
                throw new Error('Choose an illustration up to 16 megapixels.');
            }
            const canvas=document.createElement('canvas');
            canvas.width=image.naturalWidth;
            canvas.height=image.naturalHeight;
            const context=canvas.getContext('2d');
            context.fillStyle='white';
            context.fillRect(0,0,canvas.width,canvas.height);
            context.drawImage(image,0,0);
            return canvas;
        }
        async function save() {
            const canvas=await draw(values);
            if (applyToCopy) return applyToCopy(canvas.toDataURL(),{...values},preview);
            const form=new FormData();
            form.set('file',await new Promise(resolve=>canvas.toBlob(resolve)),'illustration.png');
            const {id}=await api('saveIllustration',form);
            if (item.diagram!==figure || !state.draft.questions.includes(item)) return 'Question changed. Illustration was not replaced.';
            Object.assign(figure,{id,source,params:{...values}});
            img.src=imageUrl(id);
            preview.clear();
            details.open=false;
            review();
            invalidateDraft();
            return 'Illustration updated. Check the image description and answers.';
        }
        button('Apply illustration changes',preview.actions,()=>preview.validate() && run('Updating illustration…',async()=>{
            try { return await save(); }
            catch (error) { preview.failure(error);throw error; }
        })).className='studio-primary';
    }

    function studentDescription(panel,img,change) {
        const description=field(panel,'Image description for students',img.alt,value=>{
            img.alt=value;
            const preview=panel.querySelector('.studio-edit-preview img');
            if (preview) preview.alt=value;
            description.setCustomValidity('');
            change?.(value);
        },{rows:3});
        description.maxLength=500;
        description.className='studio-image-alt';
        return description;
    }

    function parameterEditor(source,figure,details,img,commit,dialog=null,originalLabels) {
        const params=catalog.figures[source][3];
        let values;
        try { values=checkedFigureParams(source,figure.params ?? {},params); }
        catch (error) {
            node('p',error.message+' The saved image and settings have been kept. Open a compatible file or replace the figure.',details).className='studio-error';
            button('Download original figure JSON',details,()=>saveFigureSpec(source,figure.params));
            return;
        }
        prepareFigureControls(source,values);
        const inputs=new Map();
        let apply, captions=figureDisplayLabels(params,originalLabels);
        function relabel(labels, original=false) {
            if (original) originalLabels=labels;
            captions=figureDisplayLabels(params,labels);
            for (const [key,input] of inputs) {
                const text=input.parentElement.firstChild;
                if (text?.nodeType===3) text.data=captions[key];
            }
            updateVisibility();
        }
        const preview=figurePreview({details,node,button,img,reset,render:v=>previewImage(source,v),
            onReady:ready=>{if (dialog && apply) apply.disabled=!ready;},
            onLabels:relabel, savedParams:dialog ? null : ()=>figure.params,
            initial:dialog?'File preview · not applied':'Current figure'});
        const answerNote=node('div',null,preview.body);
        answerNote.className='studio-answer-notice';
        node('span','Answer labels are enabled. Check what students will see.',answerNote);
        function editSettings(edits) {
            for (const [key,value] of Object.entries(edits)) {
                values[key]=value;
                const input=inputs.get(key);
                if (input.type==='checkbox') input.checked=value;
                else input.value=value;
            }
            updateVisibility();
            preview.changed(values);
        }
        button('Hide answers',answerNote,()=>editSettings(studentEdits(source,params,values)));
        // These guides can be givens or the very thing a student must find.
        // The renderer's student copy switches off the key, not the guides.
        // Older weak-acid/base diagrams use half=true as a fallback when
        // half_mark is 'Not marked'. Preserve that flag on unrelated edits.
        const titration=source==='titration-curve';
        const shownValue=key=>{
            const value=values[key]??params[key][3];
            return titration && key==='half_mark' && values.half && value==='Not marked'
                ? 'Dot and lines to the axes' : value;
        };
        function unmark() {
            const edits={};
            for (const key of ['equiv','half_mark']) {
                if (shownValue(key)!=='Not marked') edits[key]='Not marked';
            }
            if (values.half) edits.half=false;
            return edits;
        }
        let guideNote;
        if (titration) {
            guideNote=node('div',null,preview.body);
            guideNote.className='studio-answer-notice';
            node('span','The student copy includes marked points. Hide them if students should locate them.',guideNote);
            button('Hide marked points',guideNote,()=>editSettings(unmark()));
        }
        if (source==='molecular-structure') {
            node('p','After changing a molecule, supply the matching RDKit drawing. Check the bonds and charges before assigning.',preview.body);
        }
        const search=Object.keys(params).length>10 ?
            field(preview.body,'Find a setting','',()=>updateVisibility(),{type:'search'}):null;
        const empty=node('p','No matching settings. Try a shorter search or clear the filter.',preview.body);
        const updateVisibility=()=>{
            const terms=(search?.value || '').toLowerCase().trim().split(/\s+/);
            let count=0;
            for (const [key,input] of inputs) {
                const [title,kind,range]=params[key];
                const keywords=(key.replaceAll('_',' ')+' '+title+' '+captions[key]+' '+(kind==='choice'?range:'')).toLowerCase();
                // An invalid value must remain reachable after a filter or mode change.
                input.parentElement.hidden=input.validity?.valid!==false &&
                    (!figureControlVisible(source,key,values) || !terms.every(t=>keywords.includes(t)));
                if (!input.parentElement.hidden) count++;
            }
            empty.hidden=count>0;
            answerNote.hidden=!Object.keys(studentEdits(source,params,values)).length;
            if (guideNote) guideNote.hidden=!Object.keys(unmark()).length;
        };
        function reset() {
            for (const key of Object.keys(values)) delete values[key];
            for (const key of inputs.keys()) {
                if (Object.hasOwn(figure.params || {},key)) values[key]=figure.params[key];
            }
            prepareFigureControls(source,values);
            for (const [key,input] of inputs) {
                const value=shownValue(key);
                input.setCustomValidity?.('');
                if (input.type==='checkbox') input.checked=value;
                else input.value=value;
            }
            if (search) search.value='';
            syncDrawing();
            relabel(originalLabels);
        }
        // Surface common edits without making teachers rewrite the
        // drawing. Always rebuild from the current JSON after a raw edit.
        const quick=source==='geometry-diagram'?node('div',null,preview.body):null;
        function syncDrawing() {
            if (!quick) return;
            quick.textContent='';
            quick.className='studio-fields studio-params';
            const raw=inputs.get('diagram');
            if (!raw) return;
            let drawing;
            try {
                drawing=JSON.parse(raw.value);
                if (!drawing || typeof drawing!=='object' || Array.isArray(drawing)) throw Error();
                raw.setCustomValidity?.('');
            } catch {
                raw.setCustomValidity?.('Enter a valid diagram JSON object.');
                return;
            }
            const write=()=>{
                values.diagram=JSON.stringify(drawing);
                raw.value=values.diagram;
                preview.changed(values);
            };
            if (Array.isArray(drawing?.scales)) drawing.scales.forEach((scale,index)=>{
                if (!Number.isFinite(scale?.level)) return;
                field(quick,'Liquid level '+(index+1),scale.level,v=>{
                    if (v==='' || !Number.isFinite(Number(v))) return preview.changed(values);
                    scale.level=Number(v);
                    write();
                },{type:'number',step:'any',min:Math.min(scale.start,scale.end),max:Math.max(scale.start,scale.end)}).required=true;
            });
            if (Array.isArray(drawing?.labels)) drawing.labels.slice(0,48).forEach((label,index)=>{
                if (typeof label?.text!=='string') return;
                field(quick,'Diagram label '+(index+1),label.text,v=>{
                    label.text=v;
                    write();
                });
            });
        }
        const controls=node('div',null,preview.body);
        controls.className='studio-fields studio-params';
        for (const [key,setting] of Object.entries(params)) {
            const [,kind,,,meta]=setting;
            const numeric=['integer','number'].includes(kind);
            const options=figureInput(setting);
            const input=field(controls,captions[key],shownValue(key),v=>{
                values[key]=numeric?Number(v):v;
                if (titration && key==='half_mark' && v==='Not marked' && values.half) {
                    values.half=false;
                    inputs.get('half').checked=false;
                }
                if (kind==='text' || kind==='multiline') {
                    const limit=kind==='text'?500:24000;
                    input.setCustomValidity?.(Array.from(v).length>limit?'Enter up to '+limit+' characters.':'');
                }
                if (key==='diagram') syncDrawing();
                if (kind==='choice' || kind==='bool' || ['xmin','ymin','x_from','y_from'].includes(key)) {
                    if (key==='axes_mode') {
                        prepareFigureControls(source,values);
                        for (const [name,control] of inputs) {
                            if (/^[xy](min|max|step)$/.test(name) && Object.hasOwn(values,name)) control.value=values[name];
                        }
                    }
                    updateVisibility();
                }
                preview.changed(values);
            },options);
            if (numeric) input.required=true;
            input.setAttribute?.('data-figure-setting',key);
            if (meta.hint) {
                input.title=meta.hint;
                input.setAttribute?.('aria-description',meta.hint);
            }
            if (meta.palette?.length) {
                const palette=node('datalist',null,controls);
                palette.id='studio-palette-'+ ++paletteId;
                for (const color of meta.palette) node('option',null,palette).value=color;
                input.setAttribute?.('list',palette.id);
            }
            inputs.set(key,input);
        }
        syncDrawing();
        updateVisibility();
        const regenerate=()=>{
            if (search) { search.value='';updateVisibility(); }
            if (!preview.validate()) return;
            if (dialog) {
                const alt=dialog.querySelector('.studio-image-alt');
                alt.setCustomValidity(alt.value.trim()?'':'Enter a description for students.');
                if (!alt.reportValidity()) return;
            }
            return run('Rendering figure…',save);
        };
        async function save() {
            if (dialog && !dialog.open) return '';
            if (dialog) details.inert=true;
            const params={...values};
            let result;
            try {
                if (commit.applyToCopy) return await commit.applyToCopy(params,preview);
                result=await renderFigure(source,params);
            }
            catch (error) { preview.failure(error);throw error; }
            finally { if (dialog) details.inert=false; }
            return commit(result.id,params,preview);
        }
        apply=button('Apply figure changes',preview.actions,regenerate);
        apply.className='studio-primary';
        const download=button('Download figure JSON',preview.actions,()=>{
            if (search) { search.value='';updateVisibility(); }
            if (preview.validate(false)) saveFigureSpec(source,values);
        });
        download.title='Teacher file. The settings can contain answers even when the image hides them.';
        return regenerate;
    }

    function fileButton(actions,item,card) {
        const input=node('input',null,actions);
        input.type='file';
        input.accept='.json,application/json';
        input.hidden=true;
        // Selecting or declining a file cannot invalidate the existing answer.
        input.addEventListener('input',event=>event.stopPropagation());
        button('Open figure JSON',actions,()=>input.click());
        input.onchange=async()=>{
            const file=input.files[0];
            input.value='';
            if (!file) return;
            const original=item.diagram;
            const active=()=>state.draft.questions.includes(item) && item.diagram===original && card.isConnected;
            let dialog;
            try {
                if (file.size>1000000) throw new Error('Choose a file up to 1 MB or export just the editable figure.');
                dialog=node('dialog',null,root);
                dialog.className='studio-figure-file studio-art';
                dialog.setAttribute('aria-label','Import a figure');
                dialog.addEventListener('close',()=>dialog.remove(),{once:true});
                const heading=node('div',null,dialog);
                heading.className='studio-section-heading';
                const title=node('h2','Opening figure…',heading);
                button('Cancel',heading,()=>dialog.close());
                const note=node('p','Checking settings and preparing a preview.',dialog);
                note.setAttribute('role','status');
                dialog.showModal();
                const {id,params,hasViews}=readFigureSpec(await file.text(),(await load()).figures);
                if (!dialog.open) return;
                prepareFigureControls(id,params);
                const img=node('img');
                const result=await previewImage(id,params);
                img.src=result.src;
                if (!dialog.open) return;
                if (!active()) throw new Error('The question changed. Reopen the file on the current question.');
                img.alt=title.textContent=catalog.figures[id][0];
                note.textContent='Check the student view and answer key before assigning.'+
                    (item.pin || item.parts?.some(p=>p.pin)?' Applying clears answer positions.':'')+
                    (hasViews?' Only the current figure is imported. Book views stay in the draft file.':'');
                const alt=studentDescription(dialog,img);
                alt.required=true;
                const details=node('details',null,dialog);
                node('summary','Edit figure parameters',details);
                details.open=true;
                parameterEditor(id,{params},details,img,(rendered,values)=>{
                    if (!dialog.open) return 'Import cancelled.';
                    if (!active()) {
                        dialog.close();
                        return 'Question changed. Figure was not replaced.';
                    }
                    card.dispatchEvent(new Event('studio-edit'));
                    delete item.pin;
                    for (const part of item.parts || []) delete part.pin;
                    delete item.figure;
                    item.diagram={id:rendered,source:id,params:values,alt:alt.value.trim()};
                    dialog.close();
                    changed();
                    return 'Figure imported. Check the answer key and any answer positions.';
                },dialog,result.labels);
            } catch (error) {
                if (!dialog) return message(error.message,true);
                if (dialog.open) {
                    const note=dialog.querySelector('p');
                    note.className='studio-error';
                    note.textContent='Nothing was imported. '+error.message;
                }
            }
        };
    }

    function offerLabelFields(item,card,panel) {
        const open=button('Create label fields',panel,()=>{
            const parts=diagramLabels(item);
            if (!parts) return;
            const {diagram,referenceKey,prompt,points}=item;
            const dialog=node('dialog',null,root);
            dialog.className='studio-figure-file';
            dialog.setAttribute('aria-label','Review label fields');
            dialog.addEventListener('close',()=>dialog.remove(),{once:true});
            const heading=node('div',null,dialog);
            heading.className='studio-section-heading';
            node('h2','Review label fields',heading);
            button('Cancel',heading,()=>dialog.close());
            node('strong','Student prompt',dialog);
            node('p',prompt,dialog).style.whiteSpace='pre-wrap';
            const image=node('img',null,dialog);
            image.src=imageUrl(diagram.id);
            image.alt=diagram.alt || '';
            image.style.cssText='display:block;max-width:100%;max-height:26vh;margin:0 auto 1rem';
            node('strong','Teacher answer key · '+points+(points===1?' point':' points')+' total',dialog);
            const list=node('ol',null,dialog);
            for (const part of parts) {
                const row=node('li',part.prompt+' · ',list);
                node('strong',part.blankanswer,row);
                row.append(' · '+part.points+(part.points===1?' point':' points'));
            }
            node('p','Replace the essay and its reference key with '+parts.length+
                ' graded text fields. They start below the image. You can move them onto the image and adjust points and accepted answers. Review the new fields before assigning.',dialog);
            const apply=button('Apply label fields',dialog,()=>{
                const index=state.draft.questions.indexOf(item);
                dialog.close();
                if (!card.isConnected || index<0 || diagram!==item.diagram || item.type!=='essay' ||
                    item.referenceKey!==referenceKey || item.prompt!==prompt || item.points!==points || item.parts?.length) {
                    return message('Question changed. Review the current reference before creating labels.',true);
                }
                card.dispatchEvent(new Event('studio-edit'));
                item.type='multipart';
                item.parts=parts;
                delete item.verification;
                delete item.referenceKey;
                delete item.pin;
                changed();
                byId('draft-questions').children[index]?.querySelector('.studio-art > .studio-fields select')?.focus();
            });
            apply.className='studio-primary';
            dialog.showModal();
        });
        const refresh=()=>{open.hidden=!diagramLabels(item);};
        card.addEventListener('input',refresh);
        refresh();
    }

    function editTarget(item,card) {
        const summary=node('p','One marker · '+item.zones.length+' scoring '+(item.zones.length===1?'area':'areas')+
            ' · '+item.zones.map(z=>(z.shape==='rectangle'?'Rectangle ':'Oval ')+z.credit+'%').join(', '),card);
        const src=imageUrl(item.targetImage.id);
        const image=node('img',null,card);
        image.src=src;
        image.alt=item.targetImage.alt;
        image.style.cssText='display:block;width:min(100%,32rem);height:auto;margin-bottom:1rem';
        button('Edit target areas',card,()=>targetEditor({root,node,field,button,item,src,create:false,
            apply:next=>{
                if (!summary.isConnected || !state.draft.questions.includes(item))
                    return message('Question changed. Reopen the question to edit it.',true);
                Object.assign(item,next);
                changed();
            }
        }));
    }

    function figureEditor(item, card) {
        const figure = item.diagram;
        const actions = node('div',null,card);
        actions.className='studio-actions';
        button(figure?'Replace figure':'Insert figure',actions,()=>browse(item));
        if (root.dataset.engine==='1') fileButton(actions,item,card);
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
        if (!figure.source && /^studio-[a-f0-9]{64}$/.test(figure.id)) {
            button('Edit image',actions,()=>markImage({root,node,field,button,api,imageUrl,item,
                active:()=>card.isConnected && item.diagram===figure && state.draft.questions.includes(item),
                apply:next=>{
                    // The original canvas dimensions do not change, so answer pins stay in place.
                    review();
                    item.diagram=next;
                    changed();
                }
            }));
        }
        if (root.dataset.redraw==='1' && item.worksheetImport && !figure.source && !figure.markup && figure.id.startsWith('studio-')) {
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
        button('Grade a location…',actions,async()=>{
            if (state.draft.questions.length>=100) return message('Start another draft after 100 questions.',true);
            const original=figure.id;
            const active=()=>card.isConnected && state.draft.questions.includes(item) && item.diagram===figure &&
                original===figure.id && !state.draft.published;
            const stale=()=>message('Question changed. Reopen the draft to add a location question.',true);
            function begin(id) {
                if (!active()) return stale();
                const draft={type:'figuretarget',title:'Mark a location',points:1,prompt:'',
                    targetImage:{id,alt:figure.alt||''},zones:[{x:50,y:50,rx:10,ry:10,credit:100}]};
                targetEditor({root,node,field,button,item:draft,src:imageUrl(id),create:true,
                    apply:next=>active()?append(next):stale()});
            }
            // A catalog illustration can show a complete solution. Choose the
            // student rendering before setting positions, since its layout can change.
            if (source.startsWith('studio-') || source.startsWith('native-') || source.startsWith('shelf-'))
                return begin(original);
            const library=await load().catch(()=>null);
            if (!active()) return stale();
            const params=library?.figures[source]?.[3];
            const hide=params && studentEdits(source,params,figure.params);
            if (library && !Object.keys(hide||{}).length) return begin(original);
            const dialog=node('dialog',null,root);
            dialog.className='studio-figure-file';
            dialog.setAttribute('aria-label','Check answer labels');
            dialog.onclose=()=>dialog.remove();
            node('h2','Check answer labels',dialog);
            node('p',library?'This figure may show answers. Choose the student drawing before placing your targets. The original question stays unchanged.':
                'The catalog could not load. Check the image for answers before continuing.',dialog);
            const options=node('div',null,dialog);
            options.className='studio-actions';
            const note=node('p',null,dialog);
            note.setAttribute('role','status');
            if (hide && root.dataset.engine==='1') {
                button('Hide answers on a copy',options,async()=>{
                    options.inert=true;
                    note.textContent='Preparing a student drawing…';
                    try {
                        const {id}=await renderFigure(source,{...figure.params,...hide});
                        if (!dialog.open) return;
                        if (!/^studio-[0-9a-f]{64}$/.test(id)) throw Error('Check the figure and try again.');
                        dialog.close();
                        begin(id);
                    } catch (err) {
                        options.inert=false;
                        note.textContent='Could not prepare the student drawing. '+err.message;
                    }
                }).className='studio-primary';
            } else {
                node('p','Automatic answer hiding is unavailable. Review the current labels before using them.',dialog);
            }
            button('Use current labels',options,()=>{dialog.close();begin(original);});
            button('Cancel',options,()=>dialog.close());
            dialog.showModal();
        }).disabled=!!state.draft.published;
        button('Remove figure',actions,()=>{clear();delete item.diagram;changed();});
        const panel = node('div',null,card);
        panel.className='studio-art';
        const identity=node('strong',figure.source?'Editable figure':figure.markup?'Image with editable marks':
            item.worksheetImport && figure.id.startsWith('studio-')?'Worksheet image · edit labels or add marks':'Image',panel);
        identity.className='studio-figure-type';
        const board = node('div',null,panel);
        board.className='studio-board';
        const img=node('img',null,board);
        img.alt=figure.alt;
        img.src=imageUrl(figure.id);
        const source = figure.source || figure.id;
        const description=studentDescription(panel,img,value=>{
            figure.alt=value;
            reminder.hidden=true;
            description.removeAttribute('aria-describedby');
            invalidateDraft();
        });
        // The original description can still give away labels that were
        // removed from the picture. Keep teacher wording until they edit it.
        const reminder=node('p','Check that the description matches the picture and neither reveals an answer.',panel);
        reminder.className='studio-description-check';
        reminder.id='studio-description-check-'+state.draft.questions.indexOf(item);
        reminder.setAttribute('role','status');
        reminder.hidden=!source.startsWith('shelf-') && !figure.source;
        if (!reminder.hidden) description.setAttribute?.('aria-describedby',reminder.id);
        const reviewChange=()=>{
            review();
            reminder.hidden=false;
            description.setAttribute?.('aria-describedby',reminder.id);
            reminder.textContent='Image changed. Describe the labels, scale and positions students need. Check that the picture and description still match and neither gives away an answer.';
        };
        const details=node('details',null,panel);
        details.hidden=true;
        load().then(()=>{
            if (Object.hasOwn(nativeSettings,source) || /^shelf-[0-9a-f]{20}$/.test(source)) {
                identity.textContent='Editable illustration · labels and colors';
                return illustrationEditor(source,figure,details,img,reviewChange,item);
            }
            const params=catalog.figures[source]?.[3];
            if (!params || !Object.keys(params).length) return;
            identity.textContent=catalog.figures[source][0]+' · '+(root.dataset.engine==='1'?'Editable figure':'Image only');
            details.hidden=false;
            node('summary','Edit figure parameters',details);
            if (root.dataset.engine!=='1') {
                node('p','The verSHion renderer is unavailable. You can still position answer fields.',details);
                return;
            }
            const regenerate=parameterEditor(source,figure,details,img,(id,params,preview)=>{
                if (item.diagram!==figure || !state.draft.questions.includes(item)) return 'Question changed. Figure was not replaced.';
                // A description of the old picture can reveal an answer that
                // was just hidden. Keep its wording only as a teacher hint.
                const definitions=catalog.figures[source][3];
                const hidden=hiddenFigureDetails(studentEdits,source,definitions,figure.params,params);
                if (hidden) {
                    description.placeholder=description.value;
                    description.value=img.alt=figure.alt='';
                    description.required=true;
                }
                Object.assign(figure,{id,source,params});
                img.src=imageUrl(id);
                preview.clear();
                details.open=false;
                reviewChange();
                invalidateDraft();
                return hidden ? 'Labels hidden. Enter a fresh description for students before using this figure.' : 'Figure updated. Check the description, answer positions and key.';
            });
            if (regenerate) button('Regenerate figure',actions,regenerate);
        }).catch(()=>message('The figure controls could not load.',true));
        if (!parts.length || parts.some(p=>!['number','string','numfunc'].includes(p.type))) {
            node('p','Choose number, text or expression for each field you want on this image.',panel);
            if (item.type==='essay') {
                offerLabelFields(item,card,panel);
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
        answerPositions(board,img,parts,review,clear);
        field(panel,'Optional draggable labels, separated by commas',figure.labels,v=>{figure.labels=v;invalidateDraft();}).maxLength=400;
    }
    function answerPositions(board,img,parts,review,clear,changed=invalidateDraft) {
        const missing=()=>parts.findIndex(part=>!part.pin);
        let current=Math.max(0,missing());
        const status=node('p');
        status.className='studio-pin-status';
        status.setAttribute('role','status');
        const hint=node('p','Tap the image or enter percentages to place an answer. Drag a marker or use its arrow keys to move 1%. Hold Shift to move 5%.');
        const selectors=node('div');
        selectors.className='studio-fields';
        const partChoice=field(selectors,'Place answer',String(current),v=>select(Number(v)),
            {choices:Object.fromEntries(parts.map((p,i)=>[i,'Part '+(i+1)]))});
        // Choosing which part to edit does not change the worksheet or its verified key.
        partChoice.addEventListener('input',event=>event.stopPropagation());
        const pos=['x','y'].map((axis,i)=>{
            const input=field(selectors,i?'Top (%)':'Left (%)','',v=>{
                if (v==='') return;
                const pin=parts[current].pin || {x:50,y:50};
                move({...pin,[axis]:Number(v)});
            },{type:'number',max:100,step:0.01});
            input.addEventListener('input',event=>event.stopPropagation());
            input.addEventListener('blur',()=>{input.value=parts[current].pin?.[axis]??'';});
            return input;
        });
        const actions=node('div');
        actions.className='studio-actions';
        board.after(status,hint,selectors,actions);
        const center=button('Place at center',actions,()=>{
            move({x:50,y:50});
            markers[current].focus();
        });
        const next=button('',actions,()=>{
            select(missing());
            partChoice.focus();
        });
        const below=button('Move all answers below the image',actions,()=>{
            clear();
            select(0);
            partChoice.focus();
            changed();
        });
        if (!clear) below.hidden=true;
        const clamp=n=>Math.min(100,Math.max(0,Math.round(n*100)/100));
        function move({x,y},advance=false) {
            const pin=parts[current].pin;
            x=clamp(x);
            y=clamp(y);
            if (pin?.x===x && pin?.y===y) return;
            parts[current].pin={x,y};
            review();
            const unplaced=missing();
            select(advance && unplaced!==-1 ? unplaced : current);
            changed();
        }
        function select(index) {
            current=index;
            partChoice.value=String(index);
            const pin=parts[index].pin;
            const remaining=parts.filter(part=>!part.pin).length;
            const placed=parts.length-remaining;
            const label=parts.length===1?'Answer':'Part '+(index+1);
            const progress=parts.length===1?'':placed+' of '+parts.length+' placed · ';
            let guidance=pin?label+' selected at '+pin.x+'% left, '+pin.y+'% top.':
                parts.length===1?'Place the answer on the image.':'Place part '+(index+1)+' on the image.';
            if (!placed) guidance+=' Answers currently appear below the image.';
            else if (remaining) guidance+=' '+remaining+' remaining. Place all parts or move all below.';
            status.textContent=progress+guidance;
            center.hidden=!!pin;
            next.hidden=!pin || !remaining;
            if (!next.hidden) next.textContent='Select unplaced part '+(missing()+1);
            below.disabled=!placed;
            for (const [i,mark] of markers.entries()) {
                const at=parts[i].pin;
                mark.hidden=!at;
                if (!at) continue;
                mark.style.left=at.x+'%';
                mark.style.top=at.y+'%';
                mark.setAttribute('aria-pressed',String(index===i));
                mark.setAttribute('aria-description',at.x+'% left, '+at.y+'% top. Arrow keys move 1%. Shift and arrow keys move 5%.');
            }
            if (document.activeElement!==pos[0]) pos[0].value=pin?.x??'';
            if (document.activeElement!==pos[1]) pos[1].value=pin?.y??'';
        }
        const arrows={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};
        const markers=parts.map((part,i)=>{
            const mark=button(String(i+1),board,()=>select(i));
            mark.setAttribute('aria-label','Answer '+(i+1));
            mark.addEventListener('keydown',e=>{
                if (e.ctrlKey || e.altKey || e.metaKey || !Object.hasOwn(arrows,e.key)) return;
                e.preventDefault();
                const [dx,dy]=arrows[e.key];
                const step=e.shiftKey?5:1;
                select(i);
                move({x:part.pin.x+dx*step,y:part.pin.y+dy*step});
            });
            mark.onpointerdown=e=>{
                if (!e.isPrimary || e.button!==0) return;
                e.preventDefault();
                mark.setPointerCapture(e.pointerId);
                mark.focus({preventScroll:true});
                select(i);
                const rect=board.getBoundingClientRect();
                const origin=part.pin;
                const preview=event=>{
                    const dx=event.clientX-e.clientX, dy=event.clientY-e.clientY;
                    if (Math.hypot(dx,dy)<(e.pointerType==='touch'?6:3)) return origin;
                    return {x:clamp(origin.x+100*dx/rect.width),y:clamp(origin.y+100*dy/rect.height)};
                };
                mark.onpointermove=event=>{
                    if (event.pointerId!==e.pointerId) return;
                    const point=preview(event);
                    mark.style.left=point.x+'%';
                    mark.style.top=point.y+'%';
                };
                mark.onpointercancel=mark.onlostpointercapture=mark.onpointerup=event=>{
                    if (event.pointerId!==e.pointerId) return;
                    mark.onpointermove=mark.onpointercancel=mark.onlostpointercapture=mark.onpointerup=null;
                    select(i);
                    const point=event.type==='pointerup'?preview(event):origin;
                    if (point!==origin) move(point);
                };
            };
            return mark;
        });
        board.onclick=event=>{
            if (event.target!==img && event.target!==board) return;
            const rect=board.getBoundingClientRect();
            move({x:100*(event.clientX-rect.left)/rect.width,y:100*(event.clientY-rect.top)/rect.height},true);
        };
        select(current);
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
                navigation.go(index);
                return;
            }
        }
    };
    function summary() {
        const items=state.draft.questions;
        const imports=items.filter(q=>q.worksheetImport);
        const verified=imports.filter(q=>q.answerVerified ?? q.verified).length;
        // Review filtering owns visibility only when there are imports.
        // Otherwise it would reveal every hidden question on each keystroke.
        const {active,pending}=imports.length
            ? reviewFilter(items,onlyFlagged,byId('draft-questions').children) : {active:false,pending:0};
        onlyFlagged=active;
        toggle.hidden=!pending;
        toggle.setAttribute('aria-pressed',String(active));
        toggle.textContent=active?'Show all questions':'Needs review only ('+pending+')';
        byId('review-tools').hidden=!imports.length;
        byId('compare').hidden=!imports.length;
        byId('next-review').hidden=!pending;
        byId('review-count').textContent=imports.length?verified+' of '+imports.length+' answers checked · '+imports.filter(q=>q.verified).length+' automatically approved · '+pending+(pending===1?' question needs review':' questions need review'):'';
        navigation.update(active);
        byId('finish').hidden=!state.draft.published;
        byId('new').disabled=items.length>=100 && !state.draft.published;
    }
    // A worksheet uses these same controls on a detached snapshot. Its Apply
    // callback collects the rendered pixels without saving an assignment asset.
    const worksheetFigures={load,illustrationEditor,parameterEditor,answerPositions,studentEdits,
        previewImage:async (id,params)=>(await previewImage(id,params)).src};
    return {figureEditor,editTarget,summary,append,worksheetFigures};
}
