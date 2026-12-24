import {openFigureQuestion,setPickerSection} from './stemstudio-place-answers.js?v=14';
import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {imageQuestionButton} from './stemstudio-image-question.js?v=14';
import {missingPartAnswers,convertibleParts,reviewPartAnswers,textAnswerPrompt} from './stemstudio-part-answers.js?v=27';
import {canPin,answerPositions} from './stemstudio-pins.js?v=8';
import {figureScope,reviewReplacement,sourceFigureIssue,textbookReference} from './stemstudio-figure-context.js?v=5';
import '../assessment/libs/figurepoints.js?v=9';
import {plottingCopy} from './stemstudio-plot-copy.js?v=8';
import {coordinatePlotPreview} from './stemstudio-coordinate-copy.js?v=7';
import '../assessment/libs/figuregrid.js?v=5';
import {gridFromDiagram,newGridQuestion} from './stemstudio-grid.js?v=1';
import {cylinderControls} from './stemstudio-cylinder.js?v=3';
import {moonControls} from './stemstudio-moon.js?v=6';
import {angleRedrawControls} from './stemstudio-angle-redraw.js?v=13';
import {graphDrawing,graphRedrawControls} from './stemstudio-graph-redraw.js?v=14';
import {offerOutline} from './stemstudio-outline.js?v=7';
import {compareThermometer,thermometerReading} from './stemstudio-thermometer.js?v=8';
import {offerLineTrace} from './stemstudio-line-trace.js?v=2';
import {labelKeyTools,wordBankGroup,missingLabelAnswer,missingLabelDescription,copiedLabelAnswer} from './stemstudio-label-key.js?v=13';
import {markFigureAnswerReview,mountFigureAnswerReview} from './stemstudio-illustration-review.js?v=2';
import {nativeIllustration,nativeSettings} from './stemstudio-native.js';
import {entries as textbookFigures} from './stemstudio-book-catalog.js?v=1';
import {readBookFile,textbookEntry,textbookId} from './stemstudio-book-recipes.js?v=2';
import {editTextbook} from './stemstudio-book-editor.js?v=11';
import {reviewFilter,suggestFigures,sharedBlank} from './stemstudio-review.js?v=42';
import {figureControlVisible,prepareFigureControls,prepareFigureCatalog} from './stemstudio-figure-controls.js?v=4';
import {templates} from './stemstudio-templates.js?v=23';
import {openCrop,sharedCropRows} from './stemstudio-crop.js?v=17';
import {canEditVector,reopenVector} from './stemstudio-vector-editor.js?v=10';
import {catalogQuery,describeTemplate,figureVariants,questionFormats,searchableEntry,templateQuery} from './stemstudio-template-discovery.js?v=9';
import {targetEditor} from './stemstudio-target.js?v=11';
import {drawingEditor} from './stemstudio-rebuild.js?v=39';
import {offerGraphCopies} from './stemstudio-share-graph.js?v=26';
import {offerGraphQuestion} from './stemstudio-graph-question.js?v=10';
import {offerGraphReasoning} from './stemstudio-graph-reasoning.js?v=7';
import {offerSeparateLabels} from './stemstudio-separate-labels.js?v=11';
import {offerRestoreLabels} from './stemstudio-restore-labels.js?v=8';
import {offerSpecimenCopies} from './stemstudio-specimen-copy.js?v=18';
import {offerFlowerDrawing} from './stemstudio-flower-redraw.js?v=5';
import {guidedFlower} from './stemstudio-flower-sheet.js?v=1';
import {offerMeasurementAnswer} from './stemstudio-measurement-answer.js?v=6';
import {offerMicroscopeTerms} from './stemstudio-microscope-labels.js?v=1';
import {offerLabelActivity,missingBankLabels} from './stemstudio-label-activity.js?v=12';
import {makeAngleMeasurement,diagramToScale} from './stemstudio-protractor-copy.js?v=6';
import {markImage} from './stemstudio-markup.js?v=5';
import {matchesFigure, studentEdits, figurePreview, readFigureSpec, saveFigureSpec, savedDotPlotOption, zoomControl} from './stemstudio-figure-preview.js?v=6';

// A numbered answer key alone does not establish that these are diagram labels.
function labelDirections(prompt,letters,count) {
    if (typeof prompt!=='string') return false;
    const text=prompt.trim().replace(/\s+/g,' ');
    if (!/\b(?:label|identify)\b[^.!?]{0,140}\b(?:diagrams?|figures?|illustrations?|images?|pictures?|drawings?|parts?|structures?|organelles?|organs?|components?|layers?|regions?|features?|sections?|cells?|flowers?|leaves|leaf|plants?|roots?)\b/i.test(text) ||
        /\b(?:choose|select|circle|multiple choice|optional|either|any|only|explain|why|describe|justify|compare|discuss|draw|sketch|calculate|functions?|purpose|reasoning|true or false|parts? of speech)\b|\d+\s*(?:pts?|points?|marks?)\b/i.test(text)) return false;
    // If the directions specify a range, a shorter consecutive key is still incomplete.
    for (const [,first,last] of text.matchAll(/\b(\d+|[A-Z])\s*(?:[-–—]|\bto\b|\bthrough\b)\s*(\d+|[A-Z])\b/g)) {
        if (first!==(letters?'A':'1') || last!==(letters?String.fromCharCode(64+count):String(count))) return false;
    }
    const quantity=text.match(/\b(\d+)\s+(?:numbered |lettered )?(?:parts|structures|organelles|labels|features|components)\b/i);
    return (!quantity || Number(quantity[1])===count) &&
        !(letters?/\bnumbered\b/i:/\blettered\b/i).test(text);
}

function shortLabel(answer) {
    return answer.length<=80 && answer.split(/\s+/).length<=6 &&
        /^[\p{L}\p{N}][\p{L}\p{M}\p{N} ’'‐‑–-]*(?: \([\p{L}\p{N} -]+\))?$/u.test(answer) &&
        /\p{L}/u.test(answer) &&
        !/\b(?:and|or|either|both|also|alternatively|accept|answers?|because|which|that|is|are|was|were|has|have|contains?|helps?|stores?|produces?|carries|transports?|controls?|protects?|absorbs?|allows?|makes?|moves?|used to|represents?|correct|incorrect|unknown|none|yes|no|true|false)\b/i.test(answer);
}

// Never infer a missing position or key. Spatial phrases retain the original six-field limit.
function diagramLabels(item) {
    if (item.type!=='essay' || Object.hasOwn(item,'sketch') || !item.diagram?.id || typeof item.referenceKey!=='string' ||
        item.parts?.length || Object.hasOwn(item,'bestOf') || !Number.isInteger(item.points) || item.points<1 || item.points>9998) return;
    // A lone row of a shared numbering exercise must be grouped with its
    // siblings first. A copied whole-page key does not make it a whole page.
    if (item.worksheetImport && /\n\s*(?:(?:Label\s+|#)?[1-9]\d?\s*[.):]\s*)?(?:\[blank\]|_{2,})\s*$/i.test(item.prompt) &&
        (item.prompt.match(/\[blank\]|_{2,}/gi)||[]).length===1) return;
    const lines=item.referenceKey.trim().split(/\r\n?|\n/).map(s=>s.trim());
    if (lines.length<2 || lines.length>26) return;
    const sequential=/^(?:\(([A-Z]|\d{1,2})\)\s+|([A-Z]|\d{1,2})\s*(:|[.)–—-](?=\s))\s*)(.+)$/;
    const first=lines[0].match(sequential);
    const letters=first && (first[1]||first[2])==='A';
    if (first ? !labelDirections(item.prompt,letters,lines.length) : lines.length>6) return;
    const used=new Set();
    const parts=[];
    const total=item.points*100;
    for (const [i,line] of lines.entries()) {
        let position,answer;
        if (first) {
            const match=line.match(sequential);
            if (!match || match[3]!==first[3]) return;
            position=match[1]||match[2];
            answer=match[4].trim();
            if (position!==(letters?String.fromCharCode(65+i):String(i+1)) || !shortLabel(answer)) return;
        } else {
            const pair=line.split(':');
            if (pair.length!==2) return;
            [position,answer]=pair.map(s=>s.trim());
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
        }
        const points=(Math.floor(total/lines.length)+(i<total%lines.length?1:0))/100;
        parts.push({type:'string',prompt:position+' ___',blankanswer:answer,points});
    }
    if (first && parts.every(p=>/^[A-Z]$/i.test(p.blankanswer))) return;
    return parts;
}

export function builder({root, byId, node, field, button, state, run, api, message, invalidateDraft, renderDraft, cropSources, importMeter, renderEngineCheck, sameSavedSource, rememberLabels, sameReviewedLabels, rememberApproved, flagExtra}) {
    const picker = byId('picker');
    const tools = root.querySelector('.studio-compose-column');
    const outline = byId('outline');
    // A declined proposal can be reopened in this tab without another model call.
    const redraws=new WeakMap();
    let catalog, loading, browseVersion=0;
    function validCatalog(data) {
        const record=value=>value && typeof value==='object' && !Array.isArray(value);
        const text=value=>typeof value==='string';
        const types={bool:'boolean',number:'number',integer:'number',choice:'string',text:'string',multiline:'string',color:'string'};
        const setting=row=>Array.isArray(row) && text(row[0]) && text(row[1]) && text(row[2]) &&
            types[row[1]]===typeof row[3];
        return record(data?.figures) && Object.keys(data.figures).length>0 &&
            Object.entries(data.figures).every(([id,row])=>/^[a-z0-9-]+$/.test(id) && Array.isArray(row) &&
                text(row[0]) && row[0].trim() && text(row[1]) && text(row[2]) &&
                record(row[3]) && Object.values(row[3]).every(setting)) &&
            Array.isArray(data.sections) && data.sections.every(row=>Array.isArray(row) &&
                text(row[0]) && text(row[1]) && text(row[2]) && Array.isArray(row[3]) && row[3].every(text) &&
                Array.isArray(row[4]) && row[4].every(id=>text(id) && Object.hasOwn(data.figures,id)));
    }
    function load(retry=false) {
        loading ??= fetch(root.dataset.root + '/img/studio/catalog.json?v=4',{
            cache:retry?'reload':'default', signal:AbortSignal.timeout?.(20000)
        }).then(async response => {
            if (!response.ok) throw new Error('Could not open the catalog.');
            const data = await response.json();
            // Do not cache a partial library or attach it to an existing question.
            if (!validCatalog(data)) throw new Error('Could not open the catalog.');
            prepareFigureCatalog(data.figures);
            for (const entry of textbookFigures) {
                const id=textbookId(entry),section=entry.figure_number.replace(/^def_/,'').split('.').slice(0,2).join('.');
                data.figures[id]=[entry.title,'Chemistry','CHEM 11 · '+section+' · Editable textbook readings and labels',{}];
                data.sections.push(['CHEM 11','Chapter '+section.split('.')[0],section+' · '+entry.title,[],[id]]);
            }
            for (const [id, name, subject] of [['wave','Wave graph','Physics'],['punnett','Blank Punnett square','Biology'],['heating','Heating curve','Chemistry']]) {
                data.figures['native-'+id]=[name,subject,'MyOpenSTEM',{}];
            }
            catalog=data;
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
        appendMany([question]);
    }
    function appendMany(questions,entry,{focusFirst=false}={}) {
        if (state.draft.published) state.draft = {title:'', questions:[]};
        if (state.draft.questions.length+questions.length>100) return message('Start another draft after 100 questions.', true);
        onlyFlagged=false;
        if (entry) setPickerSection(state.draft,entry,questions[0]);
        state.draft.questions.push(...questions);
        // A library question arrives as the teacher approved it. A copy made
        // here keeps approval only when nothing in it changed.
        if (entry?.question) for (const question of questions) rememberApproved?.(question);
        changed();
        const list=byId('draft-questions');
        const added=focusFirst?list.children[list.children.length-questions.length]:list.lastElementChild;
        if (!added) return;
        function reveal() {
            if (!added.isConnected) return;
            added.tabIndex=-1;
            added.focus({preventScroll:true});
            added.scrollIntoView({block:'start'});
        }
        // Import temporarily makes the panel inert until its status is set.
        if (added.closest('[inert]')) requestAnimationFrame(reveal);
        else reveal();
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

    function reviewChangedPicture(item,before,next) {
        // A textbook replacement already requires prompt, key and position
        // review. One confirmation covers the same change, even after a
        // teacher switches from a generated illustration to a book figure.
        if (item.removedBookFigure || next?.bookReview) delete item.figureAnswerReview;
        else if (item.figure || (before && before.id!==next?.id)) markFigureAnswerReview(item);
    }

    // Replacing artwork changes coordinates. The teacher's word bank still
    // belongs to the same answers, including fields placed below the image.
    function replaceAttachment(item,diagram,fromEditor=false) {
        if (fromEditor) delete item.removedBookFigure;
        else reviewReplacement(item,diagram);
        if (!fromEditor || diagram.bookReview) reviewChangedPicture(item,item.diagram,diagram);
        if (item.diagram?.labels) diagram.labels=item.diagram.labels;
        delete item.pin;
        for (const part of item.parts || []) delete part.pin;
        delete item.figure;
        delete item.missingImage;
        item.diagram=diagram;
    }
    function select(entry, edited, target) {
        picker.close();
        if (entry.question) return appendMany([structuredClone(entry.question)],entry);
        const diagram = edited || (entry.id ? {id:entry.id,alt:textbookEntry({id:entry.id})?.alt || entry.title} : null);
        if (target) {
            // Returning to the published version of this drawing changes
            // its readings. Offer the same answer comparison as Reset.
            const book=textbookEntry(diagram);
            if (book && book===textbookEntry(target.diagram)) {
                const card=byId('draft-questions').children[state.draft.questions.indexOf(target)];
                if (card) return openTextbook(target,card,{entry:book,params:book.params});
                return message('The question changed. Choose the figure again.',true);
            }
            replaceAttachment(target,diagram);
            if (target.worksheetImport) {
                target.verified=target.approved=target.answerVerified=false;
                delete target.answerSeal;
                delete target.sourceCheck;
                delete target.answerCheck;
            }
            changed();
            const card=byId('draft-questions').children[state.draft.questions.indexOf(target)];
            card?.querySelector('[data-review-field="figure"]')?.focus();
            return;
        }
        const question = {type:'essay', points:2,title:entry.title.slice(0,254),
            prompt:entry.objective ? 'Explain how to '+entry.objective.replace(/[.;]$/,'')+'. Give an example.' :
                'Explain one relationship shown in this figure. Use two details from the figure as evidence.',
            rubric:entry.objective ? 'Explains the method accurately | 1\nProvides a valid example | 1' :
                'Identifies a correct relationship | 1\nSupports the claim with two details | 1'};
        if (diagram) question.diagram = diagram;
        appendMany([question],entry);
    }
    async function previewImage(id,params) {
        const {png}=await api('renderFigure',{id,params,preview:true});
        if (!png) throw new Error('Try again after refreshing the page.');
        return 'data:image/png;base64,'+png;
    }
    function browse(item = null) {
        if (picker.open) return;
        const session=++browseVersion;
        const active=()=>picker.open && session===browseVersion;
        const form = byId('filter');
        const results = byId('results');
        const entries = templates().map(describeTemplate);
        const curriculum = [];
        let variants, retry, failed=false, retrying=false;
        function addLibrary() {
            variants=figureVariants(catalog.figures);
            for (const [id,[title,subject,description]] of Object.entries(catalog.figures)) {
                const fromBook=id.startsWith('shelf-') || textbookEntry({id});
                entries.push({id,title,subject,description,source:fromBook?'bookSHelf':id.startsWith('native-')?'MyOpenSTEM':'verSHion'});
            }
            for (const [course,chapter,section,objectives,ids] of catalog.sections) {
                const context = {course,chapter,section,subject:course,source:'bookSHelf'};
                for (const objective of objectives) curriculum.push({...context,title:objective,objective});
                for (const id of ids) curriculum.push({...context,id,title:catalog.figures[id][0]});
                if (!ids.length && !objectives.length) curriculum.push({...context,title:section,objective:'apply '+section});
            }
        }
        function choose(entry,edited) {
            if (!active()) return;
            if (item && !state.draft.questions.includes(item)) {
                picker.close();
                return message('The question changed. Choose the figure again.',true);
            }
            return select(entry,edited,item);
        }
        let matches, limit, reset, mode=item?'figures':'questions';
        const queries={questions:'',figures:'',course:''};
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
                if (session!==browseVersion) return;
                elements.forEach(el=>{el.hidden=false;});
                if (picker.open) {
                    tile.focus({preventScroll:true});
                    picker.scrollTop=scroll;
                }
            }
            picker.addEventListener('close',restore);
            node('h3',entry.title,view);
            if (variants.has(entry.id)) node('small',variants.get(entry.id),view);
            const image=node('img');
            zoomControl(view,image,node,button);
            const bookFigure=textbookEntry({id:entry.id});
            image.alt=bookFigure?.alt || entry.title;
            image.src=imageUrl(entry.id);
            const caption=node('p',entry.description || entry.section,view);
            const params=catalog.figures[entry.id][3];
            const hiddenParams=studentEdits(entry.id,params);
            const keys=Object.keys(hiddenParams);
            const canHide=keys.length && root.dataset.engine==='1';
            const note=node('p','',view);
            note.setAttribute('role','status');
            const actions=node('div',null,view);
            actions.className='studio-actions';
            let choice, use, place;
            function busy(value) {
                use.disabled=choice.disabled=value;
                if (place) place.disabled=value;
            }
            if (canHide) {
                choice=field(view,'Hide answer labels for students',false,async checked=>{
                    note.textContent='';
                    image.src=imageUrl(entry.id);
                    if (!checked) return;
                    busy(true);
                    note.textContent='Preparing a student copy…';
                    try {
                        image.src=await previewImage(entry.id,hiddenParams);
                        note.textContent='Check the picture and its description before assigning.';
                    } catch (error) {
                        choice.checked=false;
                        note.textContent='Student copy unavailable. '+error.message+' Showing the original.';
                    } finally { busy(false); }
                },{type:'checkbox'});
                caption.after(choice.parentElement);
            }
            if (keys.length) note.textContent='The default figure may include answers. Check what students will see.';
            if (bookFigure) note.textContent='Edit the textbook figure in your question. Students can see the printed labels and measurements. Ask them to use those details in a new calculation or explanation.';
            const resetBook=bookFigure && bookFigure===textbookEntry(item?.diagram);
            if (resetBook) note.textContent='Compare the textbook readings and your current answers before applying the change.';
            else if (item?.pin || item?.parts?.some(p=>p.pin)) node('p','Replacing the figure clears answer positions. You can place them again.',view);
            if (item?.diagram?.labels) node('p','Your draggable labels will stay with the question.',view);
            use=button(item?.diagram?'Replace figure':item?'Insert figure':'Start a question',actions,async()=>{
                if (!choice?.checked) return choose(entry);
                back.disabled=true;
                busy(true);
                note.textContent='Saving student copy…';
                try {
                    const {id}=await api('renderFigure',{id:entry.id,params:hiddenParams});
                    if (view.isConnected) choose(entry,{id,source:entry.id,params:hiddenParams,alt:entry.title});
                } catch (error) {
                    note.textContent='Figure not added. '+error.message+' Try again or choose another figure.';
                } finally { back.disabled=false; busy(false); }
            });
            use.className='studio-primary';
            if (!item) {
                place=button('Place answers on figure',actions,()=>{
                    if (!active() || !view.isConnected || use.disabled) return;
                    openFigureQuestion({root,node,button,field,state,api,entry,src:image.src,
                        alt:bookFigure?.alt || '',hide:choice?.checked?hiddenParams:null,
                        checkLabels:keys.length>0 && !choice?.checked,trigger:place,renderEngineCheck,
                        active:()=>active() && view.isConnected && !place.disabled,
                        apply:question=>choose({...entry,question})});
                });
                place.setAttribute('aria-haspopup','dialog');
            }
            picker.scrollTop=0;
            back.focus();
        }
        function status() {
            const available=mode==='questions' || variants;
            reset.hidden = !available || !!matches.length;
            retry.hidden = !failed;
            const total=matches.length;
            const count = !available ? '' : total ? total+(total===1?' result':' results')+
                (total>limit?' · '+limit+' shown':'')+
                (item && mode==='figures'?' · Best matches for this question first':'') :
                'No matches. Try another topic or clear a filter.';
            const notice = failed ? 'Figures and bookSHelf curriculum could not load.'+
                (item?'':' Ready-to-use questions are still available.') :
                !available || retrying?'Loading figures and bookSHelf curriculum…':'';
            byId('matches').textContent = [count,notice].filter(Boolean).join(' ');
        }
        function paint(start=0) {
            if (!start) results.replaceChildren();
            status();
            for (const entry of matches.slice(start,limit)) {
                const tile = button('',results,()=>{
                    if (active()) return entry.id && !entry.question ? inspect(entry,tile) : choose(entry);
                });
                const id = entry.id || entry.question?.diagram?.id || entry.question?.targetImage?.id;
                if (id) {
                    const img = node('img',null,tile);
                    img.alt = '';
                    img.loading = 'lazy';
                    img.src = imageUrl(id);
                }
                node('small',[entry.subject,entry.unit,entry.level,entry.source,entry.section].filter(Boolean).join(' · '),tile);
                node('strong',entry.title,tile);
                if (entry.id && !entry.question) {
                    const settings=catalog.figures[entry.id][3];
                    const editable=Object.keys(settings).length;
                    if (variants.has(entry.id)) node('small',variants.get(entry.id),tile);
                    node('small',textbookEntry({id:entry.id})?'Edit textbook figure':editable ? (root.dataset.engine==='1'?'Edit parameters':'Image only') :
                        'Edit labels and colors',tile).className='studio-figure-type';
                }
                if (entry.question) {
                    const q=entry.question;
                    node('small',entry.formatSummary,tile).className='studio-figure-type';
                    node('span',q.prompt.replace('{{value}}',q.variants?.split(',')[0]??''),tile);
                } else if (!entry.objective) node('span',entry.description,tile);
            }
            byId('more').hidden = matches.length<=limit;
        }
        function filter() {
            const search = mode==='questions' ? templateQuery(queries[mode]) : catalogQuery(queries[mode]);
            matches = candidates.filter(e=>!selected.format || e.formats.includes(selected.format))
                .map(entry=>({entry,score:matchesFigure(mode==='questions'?entry:searchableEntry(entry),
                    catalog?.figures[entry.id]?.[3],search)}))
                .filter(hit=>hit.score).sort((a,b)=>b.score-a.score).map(hit=>hit.entry);
            limit=18;
            paint();
        }
        let candidates;
        function controls(focus) {
            form.replaceChildren();
            form.dataset.mode=mode;
            const inputs = {};
            const modes = {questions:'Ready-to-use questions',figures:'Figures',course:'bookSHelf curriculum'};
            if (item) delete modes.questions;
            inputs.mode=field(form,'Browse',mode,value=>{
                mode=value;
                Object.keys(selected).forEach(key=>delete selected[key]);
                controls('mode');
            },{choices:modes});
            candidates = mode==='course' ? curriculum.filter(e=>!item||e.id) : entries.filter(e=>mode==='figures'?e.id:e.question);
            if (item && mode==='figures') candidates=suggestFigures(candidates,item);
            const keys = mode==='questions'?['subject','unit','topic','level']:!variants?[]:
                mode==='course'?['course','chapter','section']:['source','subject'];
            const search = () => field(form,mode==='figures'?'Search figures and settings':'Search topics and objectives',
                queries[mode],value=>{queries[mode]=value;filter();},{type:'search'});
            if (mode==='questions') {
                inputs.search=search();
                inputs.search.placeholder='Try IM1 or chemistry tables';
            }
            keys.forEach((key,i)=>{
                const choices = [...new Set(candidates.map(e=>e[key]))];
                if (key==='subject') choices.sort();
                inputs[key]=field(form,key==='level'?'Difficulty':key[0].toUpperCase()+key.slice(1),selected[key]||'',value=>{
                    selected[key]=value;
                    keys.slice(i+1).forEach(k=>delete selected[k]);
                    controls(key);
                },{choices:{'':'All',...Object.fromEntries(choices.map(label=>[label,label]))}});
                if (selected[key]) candidates=candidates.filter(e=>e[key]===selected[key]);
                // Format is independent of the cascading curriculum filters.
                if (mode==='questions' && key==='subject') {
                    field(form,'Question format',selected.format || '',value=>{
                        selected.format=value;
                        filter();
                    },{choices:questionFormats});
                }
            });
            if (mode!=='questions') inputs.search=search();
            if (!item && mode==='figures') imageQuestionButton({root,node,button,field,form,state,api,
                imageUrl,active:()=>active() && mode==='figures',apply:question=>choose({question}),renderEngineCheck});
            reset=button('Clear filters',form,()=>{
                queries[mode]='';
                Object.keys(selected).forEach(key=>delete selected[key]);
                controls('search');
            });
            retry=button('Retry catalog',form,()=>{
                if (!active() || !failed) return;
                failed=false;
                retrying=true;
                inputs.search.focus();
                status();
                requestLibrary(true);
            });
            retry.setAttribute('aria-describedby',byId('matches').id);
            filter();
            inputs[focus]?.focus({preventScroll:true});
        }
        // The bundled questions work even while the library is slow or unavailable.
        // Leave their search, focus, filters and current page intact on completion.
        function requestLibrary(reload=false) {
            load(reload).then(()=>{
                if (!active()) return;
                retrying=false;
                addLibrary();
                if (mode==='questions') return status();
                const search=form.querySelector('input');
                const focus=document.activeElement===search?'search':document.activeElement===form.querySelector('select')?'mode':null;
                controls(focus);
                if (focus==='search') form.querySelector('input').setSelectionRange(search.selectionStart,search.selectionEnd);
            },()=>{
                if (!active()) return;
                retrying=false;
                failed=true;
                status();
            });
        }
        byId('more').onclick = () => {
            const first=results.childElementCount;
            if (first>=matches.length) return;
            limit+=18;
            paint(first);
            // The button has moved past the new rows, or disappeared.
            // Continue keyboard navigation where the previous batch ended.
            const next=results.children[first];
            next.focus({preventScroll:true});
            // A pending search-field scroll in Firefox can otherwise hide
            // the focused tile. Respect a newer selection or a closed picker.
            requestAnimationFrame(()=>{
                if (picker.open && document.activeElement===next) next.scrollIntoView({block:'start'});
            });
        };
        form.hidden=results.hidden=byId('matches').hidden=false;
        if (catalog) addLibrary();
        controls();
        picker.showModal();
        form.querySelector('input').focus();
        if (!catalog) requestLibrary();
    }

    async function illustrationEditor(source,figure,details,img,review,active,item,card) {
        const {illustrationFrame,illustrationText,illustrationUrl}=await import('./stemstudio-illustration-controls.js?v=1');
        const native=Object.hasOwn(nativeSettings,source);
        const values={...figure.params};
        const parse=data=>new DOMParser().parseFromString(data,'image/svg+xml').documentElement;
        let svg,raw;
        if (native) svg=parse(nativeIllustration(source,values));
        else {
            const response=await fetch(root.dataset.root+'/img/studio/sources/'+source+'.json');
            if (!response.ok) throw new Error('Source illustration unavailable.');
            raw=await response.json();
            svg=parse(raw);
        }
        if (svg.localName!=='svg') throw new Error('Invalid illustration.');
        const labels=illustrationText(svg);
        const {hidden,colors}=await illustrationFrame(svg,source,raw,root.dataset.root);
        details.hidden=false;
        node('summary','Edit illustration',details);
        const reset=()=>{
            for (const k of Object.keys(values)) delete values[k];
            Object.assign(values,figure.params);
            for (const [input,key,initial] of fields) input.value=values[key]??initial;
        };
        const fields=[];
        const preview=figurePreview({details,node,button,img,reset,render:draw,local:true});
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
        // Preserve the original text-node indices for previously saved edits.
        labels.forEach((label,index)=>{
            if (hidden.includes(index)) return;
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
        colors.forEach(color=>{
            const input=field(controls,'Replace '+color,values[color]||color,value=>{
                values[color]=value;
                preview.changed(values);
            },{type:'color'});
            fields.push([input,color,color]);
        });
        node('p','Clear a label to leave a blank. Place an answer field over it after applying changes.',details);
        function draw(params) {
            const edited=native?parse(nativeIllustration(source,params)):svg.cloneNode(true);
            return illustrationUrl(edited,params);
        }
        async function save() {
            const stale='Question changed. Illustration was not replaced.';
            if (!active()) return stale;
            const params={...values};
            const image=new Image();
            image.src=draw(params);
            await image.decode();
            const canvas=document.createElement('canvas');
            canvas.width=image.naturalWidth;
            canvas.height=image.naturalHeight;
            canvas.getContext('2d').drawImage(image,0,0);
            const form=new FormData();
            form.set('file',await new Promise(resolve=>canvas.toBlob(resolve)),'illustration.png');
            const {id}=await api('saveIllustration',form);
            // A card can be rebuilt around the same question and diagram
            // while this upload is in flight. Leave its new edits intact.
            if (!active()) return stale;
            markFigureAnswerReview(item,{source,params});
            Object.assign(figure,{id,source,params});
            card.refreshFigureAnswers?.(true);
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

    // Segments refer to shared point names. Mutate the selected property only,
    // preserving measurements, attached labels, paths and other geometry.
    function geometryControls(parent,drawing,write,invalid) {
        const points=Object.entries(drawing.nodes || {}).filter(([name,xy])=>
            name && Array.isArray(xy) && xy.length===2 && xy.every(Number.isFinite)).slice(0,200);
        const segments=Array.isArray(drawing.segments) ? drawing.segments.filter(s=>
            typeof s?.from==='string' && typeof s.to==='string').slice(0,500) : [];
        if (!points.length && !segments.length) return;
        const box=node('div',null,parent);
        box.className='studio-geometry';
        let point=points[0]?.[0], segment=0;
        if (points.length) {
            const select=field(box,'Point',point,name=>{
                const bad=coords.find(input=>input.validity?.valid===false);
                if (bad) {
                    select.value=point;
                    bad.reportValidity();
                    return;
                }
                point=name;
                coords.forEach((input,i)=>input.value=drawing.nodes[point][i]);
                followPoint();
            },{choices:Object.fromEntries(points.map(([name])=>[name,name]))});
            select.parentElement.className='studio-geometry-choice';
            node('small','Pixels from the top left. Moving a point also moves its connected lines.',box);
            const coords=['Point X','Point Y'].map((label,i)=>{
                const input=field(box,label,drawing.nodes[point][i],value=>{
                    if (value==='' || !Number.isFinite(Number(value)) || Math.abs(Number(value))>10000) return invalid();
                    drawing.nodes[point][i]=Number(value);
                    write();
                },{type:'number',min:-10000,max:10000,step:'any'});
                input.required=true;
                return input;
            });
        }
        if (!segments.length) return;
        const select=field(box,'Segment',segment,value=>{
            segment=Number(value);
            showSegment();
        },{choices:Object.fromEntries(segments.map((s,i)=>[i,(i+1)+' · '+s.from+' → '+s.to]))});
        select.parentElement.className='studio-geometry-choice';
        const change=key=>value=>{
            segments[segment][key]=value;
            write();
        };
        const label=field(box,'Segment label','',change('label'));
        const style=field(box,'Line style','solid',change('style'),{
            choices:{solid:'Solid',dashed:'Dashed',dotted:'Dotted'}});
        const arrows=field(box,'Arrowheads','none',change('arrows'),{
            choices:{none:'None',start:'Start',end:'End',both:'Both ends'}});
        function showSegment() {
            const edge=segments[segment];
            select.value=String(segment);
            label.value=edge.label??'';
            style.value=edge.style??'solid';
            arrows.value=edge.arrows??'none';
        }
        function followPoint() {
            if (!segments.length) return;
            const connected=s=>s.from===point || s.to===point;
            if (!connected(segments[segment])) {
                const first=segments.findIndex(connected);
                if (first>=0) segment=first;
            }
            showSegment();
        }
        followPoint();
    }

    function parameterEditor(source,figure,details,img,commit,dialog=null,item=null,options={}) {
        const params=catalog.figures[source][3];
        const original=()=>Object.fromEntries(Object.entries(figure.params || {}).filter(([key])=>
            Object.hasOwn(params,key) || savedDotPlotOption(source,key,figure.params)));
        const values=original();
        prepareFigureControls(source,values);
        const inputs=new Map();
        let apply;
        const preview=figurePreview({details,node,button,img,reset,render:v=>previewImage(source,v),
            onReady:ready=>{if (dialog && apply) apply.disabled=!ready;},
            initial:options.initial || (dialog?'File preview · not applied':'Current figure')});
        const answerNote=node('div',null,preview.body);
        answerNote.className='studio-answer-notice';
        node('span',source==='dot-plot'?
            'Keep the data marks for a reading question. Hide answers removes them so students can plot their own.':
            'Answer labels are enabled. Check what students will see.',answerNote);
        button('Hide answers',answerNote,()=>{
            for (const [key,value] of Object.entries(studentEdits(source,params,values))) {
                values[key]=value;
                const input=inputs.get(key);
                if (input.type==='checkbox') input.checked=value;
                else input.value=value;
            }
            updateVisibility();
            preview.changed(values);
        });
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
                const keywords=(key.replaceAll('_',' ')+' '+title+' '+(kind==='choice'?range:'')).toLowerCase();
                // An invalid value must remain reachable after a filter or mode change.
                input.parentElement.hidden=input.validity?.valid!==false &&
                    (!figureControlVisible(source,key,values) || !terms.every(t=>keywords.includes(t)));
                if (!input.parentElement.hidden) count++;
            }
            empty.hidden=count>0;
            answerNote.hidden=!Object.keys(studentEdits(source,params,values)).length;
        };
        function reset() {
            for (const key of Object.keys(values)) delete values[key];
            Object.assign(values,original());
            prepareFigureControls(source,values);
            for (const [key,input] of inputs) {
                const value=values[key]??params[key][3];
                if (input.type==='checkbox') input.checked=value;
                else input.value=value;
            }
            if (search) search.value='';
            syncDrawing();
            updateVisibility();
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
            cylinderControls({item,drawing,parent:quick,field,node,write});
            geometryControls(quick,drawing,write,()=>preview.changed(values));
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
        for (const [key,[label,kind,range,initial]] of Object.entries(params)) {
            const numeric=['integer','number'].includes(kind);
            const [min,max]=range.split('..');
            const options=numeric?{type:'number',min,max,step:kind==='integer'?1:'any'}:
                kind==='choice'?{choices:Object.fromEntries(range.split(' | ').map(s=>[s,s]))}:
                kind==='bool'?{type:'checkbox'}:kind==='color'?{type:'color'}:kind==='multiline'?{rows:5}:{};
            const input=field(controls,label,values[key]??initial,v=>{
                values[key]=numeric?Number(v):v;
                if (source==='dot-plot' && numeric) {
                    // Keep a saved fraction only while its numeric control agrees.
                    // Retyping the same number can temporarily clear the input.
                    const notation=key+'_text';
                    if (v!=='' && savedDotPlotOption(source,notation,figure.params || {}) && values[key]===figure.params[key]) {
                        values[notation]=figure.params[notation];
                    } else delete values[notation];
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
            inputs.set(key,input);
        }
        syncDrawing();
        updateVisibility();
        const regenerate=()=>{
            if (search) { search.value='';updateVisibility(); }
            if (!preview.validate()) return;
            if (dialog) {
                const alt=dialog.querySelector('[data-drawing-alt]') || dialog.querySelector('input[required]');
                if (!alt.reportValidity()) return;
            }
            return run('Rendering figure…',save);
        };
        async function save() {
            if (dialog && !dialog.open) return '';
            if (dialog) details.inert=true;
            const params={...values};
            let result;
            try { result=await api('renderFigure',{id:source,params}); }
            catch (error) { preview.failure(error);throw error; }
            finally { if (dialog) details.inert=false; }
            return commit(result.id,params,preview);
        }
        apply=button(options.applyLabel || 'Apply figure changes',preview.actions,regenerate);
        apply.className='studio-primary';
        const download=button('Download figure JSON',preview.actions,()=>{
            if (search) { search.value='';updateVisibility(); }
            if (preview.validate(false)) saveFigureSpec(source,values);
        });
        download.title='Teacher file. The settings can contain answers even when the image hides them.';
        // A visual suggestion may preview just one public menu choice. Use
        // the normal edit path so Reset, visibility and rendering stay linked.
        const preset=options.preset;
        if (preset) {
            const input=inputs.get(preset.key);
            if (input?.tagName==='SELECT' && [...input.options].some(o=>o.value===preset.value)) {
                input.value=preset.value;
                input.dispatchEvent(new Event('change'));
            }
        }
        return regenerate;
    }

    function openTextbook(item,card,file=null) {
        const original=item.diagram;
        const active=()=>!state.draft.published && item.diagram===original && card.isConnected && state.draft.questions.includes(item);
        function attach(target,diagram,same,below) {
            if (same && !below) {
                for (const key of ['labels','allowPartialPins']) {
                    if (Object.hasOwn(original,key)) diagram[key]=original[key];
                }
                target.diagram=diagram;
            } else replaceAttachment(target,diagram,true);
        }
        const checkSize=(copy,diagram,same,below)=>{
            attach(copy,diagram,same,below);
            checkDrawingSize(new Map([[item,copy]]));
        };
        return editTextbook({root,node,field,button,api,item,active,file,checkSize,commit:(diagram,same,updated,below)=>{
            card.dispatchEvent(new Event('studio-edit'));
            attach(item,diagram,same,below);
            const index=state.draft.questions.indexOf(item);
            changed();
            const next=byId('draft-questions').children[index];
            next?.querySelector('[data-textbook-edit]')?.focus({preventScroll:true});
            message(updated?'Figure and selected answers updated together. Use Undo to restore both.':
                diagram.bookReview?'Figure saved. Check the prompt, answer key and answer positions.':'Figure saved.');
        }});
    }

    function fileButton(actions,item,card) {
        const input=node('input',null,actions);
        input.type='file';
        const engine=root.dataset.engine==='1';
        input.accept=engine?'.json,application/json,.pdf,application/pdf':'.json,application/json';
        input.hidden=true;
        // Selecting or declining a file cannot invalidate the existing answer.
        input.addEventListener('input',event=>event.stopPropagation());
        button('Open figure JSON',actions,()=>input.click());
        if (engine) {
            const bank=button('Open verSHion bank…',actions,()=>input.click());
            bank.title='Choose a bank PDF, JSON export or backup. Preview one drawing at a time.';
        }
        input.onchange=async()=>{
            const file=input.files[0];
            input.value='';
            if (!file) return;
            const original=item.diagram;
            const active=()=>!state.draft.published && state.draft.questions.includes(item) && item.diagram===original && card.isConnected;
            let dialog;
            try {
                if (file.size>(engine?44000000:1000000))
                    throw new Error(engine?'Choose a drawing up to 1 MB or a bank up to 44 MB.':'Choose a file up to 1 MB or export just the editable figure.');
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
                const pdf=engine && (/\.pdf$/i.test(file.name) || file.type==='application/pdf');
                const text=pdf?'':await file.text();
                if (!dialog.open) return;
                if (!active()) throw new Error('The question changed. Reopen the file on the current question.');
                let raw;
                if (!pdf) {
                    try {raw=JSON.parse(text);} catch {throw new Error('Choose a valid figure JSON file.');}
                }
                const bank=engine && (pdf || raw?.kind==='test-parrot-question-bank' || Array.isArray(raw));
                if (!bank && file.size>1000000) throw new Error('Choose a figure up to 1 MB or export just the editable figure.');
                if (raw?.kind==='figure' && raw.book) {
                    const loaded=readBookFile(raw);
                    dialog.close();
                    return openTextbook(item,card,loaded);
                }
                if (!engine) throw new Error('This installation can open bookSHelf CHEM 11 figure files. Other figures need the verSHion renderer.');
                const {figures}=await load();
                if (!dialog.open) return;
                if (bank) {
                    const {bankDrawings,chooseBankDrawing}=await import('./stemstudio-bank-picker.js?v=1');
                    const drawings=await bankDrawings(file,raw,figures);
                    if (!dialog.open) return;
                    if (!active()) throw new Error('The question changed. Reopen the file on the current question.');
                    chooseBankDrawing({dialog,title,note,node,field,button,bank:drawings,figures,preview});
                    return;
                }
                await preview(readFigureSpec(text,figures));

                async function preview({id,params,hasViews}) {
                    if (!dialog.open || !active()) throw new Error('The question changed. Reopen the file on the current question.');
                    prepareFigureControls(id,params);
                    const img=node('img');
                    img.src=await previewImage(id,params);
                    if (!dialog.open) return;
                    if (!active()) throw new Error('The question changed. Reopen the file on the current question.');
                    img.alt=title.textContent=catalog.figures[id][0];
                    note.textContent='Check the student view and answer key before assigning.'+
                        (item.pin || item.parts?.some(p=>p.pin)?' Applying clears answer positions.':'')+
                        (item.diagram?.labels?' Your draggable labels will stay with the question.':'')+
                        (hasViews?' Only the current figure is imported. Book views stay in the draft file.':'');
                    const pane=node('div',null,dialog);
                    const alt=field(pane,'Image description for students',img.alt,null);
                    alt.setAttribute('data-drawing-alt','');
                    alt.maxLength=500;
                    alt.required=true;
                    alt.pattern='.*\\S.*';
                    const details=node('details',null,pane);
                    node('summary','Edit figure parameters',details);
                    details.open=true;
                    parameterEditor(id,{params},details,img,(rendered,values)=>{
                        if (!dialog.open || !pane.isConnected) return 'Import cancelled.';
                        if (!active()) {
                            dialog.close();
                            return 'Question changed. Figure was not replaced.';
                        }
                        card.dispatchEvent(new Event('studio-edit'));
                        replaceAttachment(item,{id:rendered,source:id,params:values,alt:alt.value.trim()});
                        dialog.close();
                        changed();
                        return 'Figure imported. Check the answer key and any answer positions.';
                    },dialog);
                    return pane;
                }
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

    // A filename, reused drawing and complete run of numbers can span two
    // uploads. Never combine a partial local attachment with saved proof.
    function sameLabelSource(rows) {
        const file=cropSources?.get(rows[0]);
        if (rows.some(q=>cropSources?.get(q)!==file)) return false;
        if (file) return confirmedUploads.has(file);
        // Keep the existing checks for older drafts without source links.
        return !state.draft.sourceLinks?.length || sameSavedSource?.(rows);
    }

    // A label sheet may arrive as one essay per blank and one function
    // table. Its row order is NOT evidence of the marker order. Leave all
    // answers empty until the teacher identifies the numbered structures.
    function splitLabelGroup(item) {
        const questions=state.draft.questions;
        const bank=wordBankGroup(questions,item,cropSources,confirmedUploads);
        if (bank) return (sameLabelSource(bank.rows) ||
            (bank.restored && sameReviewedLabels?.(bank.rows)))?bank:undefined;
        const start=questions.indexOf(item);
        if (start<0 || !item.diagram || !item.sourcePage || !item.worksheetImport ||
            !/^label (?:the |this )?[\p{L} -]{1,60}\bcell\b[^.!?\n]{0,80}\bfunction of each [\p{L} -]+[.]?\s*\[blank\]$/iu.test(item.prompt)) return;
        const rows=[];
        const directions=item.prompt.replace(/\s*\[blank\]$/,'');
        const prefix=String(item.title).replace(/\d+$/,'');
        let points=0;
        for (const q of questions.slice(start,start+27)) {
            if (q.type!=='essay' || q.prompt!==item.prompt) break;
            if (!q.worksheetImport || q.sourcePage!==item.sourcePage || q.sourceLabel!==item.sourceLabel ||
                q.title!==prefix+(rows.length+1) || q.verified || q.answerVerified || q.approved || q.pin ||
                Object.hasOwn(q,'sketch') || q.rubric || q.parts || q.variants || q.bestOf || q.qid || q.hintNotes || q.answerSeal ||
                !Number.isInteger(q.points) || q.points<1 || (rows.length && q.diagram) ||
                (rows.length && q.referenceKey && !/^No cell diagram was supplied\b/.test(q.referenceKey))) return;
            points+=q.points;
            rows.push(q);
        }
        if (rows.length<2 || rows.length>26 || points>9998 || !item.diagram.id) return;
        const table=questions[start+rows.length];
        if (table?.type!=='table' || !table.worksheetImport || table.prompt!==directions ||
            table.sourcePage!==item.sourcePage || table.sourceLabel!==item.sourceLabel ||
            !Array.isArray(table.table?.rows) || table.table.rows.length!==rows.length+1 ||
            !sameLabelSource([...rows,table])) return;
        const terms=table.table.rows.slice(1).map(row=>row?.[0]);
        if (terms.some(term=>typeof term!=='string' || !shortLabel(term)) || new Set(terms).size!==rows.length) return;
        const lines=String(item.referenceKey||'').trim().split(/\r?\n/);
        if (lines.length!==rows.length || lines.some((line,i)=>!line.startsWith((i+1)+'. '))) return;
        const parts=rows.map((q,i)=>({type:'string',points:q.points,prompt:(i+1)+' ___',blankanswer:''}));
        return {parts,terms,points,rows,prompt:'Name each numbered structure in the cell diagram.',
            snapshot:JSON.stringify([...rows,table])};
    }

    function offerLabelFields(item,card,panel) {
        const open=button('Create label fields',panel,()=>{
            const group=splitLabelGroup(item);
            const parts=group?.parts || diagramLabels(item);
            if (!parts) return;
            const {diagram}=item;
            const {prompt,points}=group || item;
            const upload=cropSources?.get(item);
            const original=JSON.stringify(item);
            const dialog=node('dialog',null,root);
            dialog.className='studio-figure-file studio-label-review';
            dialog.setAttribute('aria-label','Review label fields');
            dialog.addEventListener('close',()=>dialog.remove(),{once:true});
            const heading=node('div',null,dialog);
            heading.className='studio-section-heading';
            node('h2','Review label fields',heading);
            button('Cancel',heading,()=>dialog.close());
            const separate=group && offerAlternate?.(dialog);
            node('strong','Student prompt',dialog);
            node('p',prompt,dialog).style.whiteSpace='pre-wrap';
            const image=node('img',null,dialog);
            image.src=imageUrl(diagram.id);
            image.alt=diagram.alt || '';
            const picture=node('div',null,dialog);
            picture.className='studio-label-picture';
            zoomControl(picture,image,node,button);
            node('strong','Teacher answer key · '+parts.length+' labels',dialog);
            let choices,description,confirmed;
            if (group?.reviewAlt) {
                description=field(dialog,'Shared image description for students',group.alt,null,{rows:2});
                description.maxLength=500;
                description.required=true;
                node('small','Describe the drawing and how the numbers are placed. Leave out the answers.',dialog);
                confirmed=field(dialog,'I checked the description for all labels',false,null,{type:'checkbox'});
                description.oninput=()=>{ image.alt=description.value; confirmed.checked=false; validate(); };
                confirmed.onchange=validate;
                image.alt=group.alt;
            }
            if (group) {
                node('p',group.restored?'The filled answers are unverified suggestions. Check each number against the original drawing, especially where two labels look alike. Edit answers and points below. A slash counts as part of one answer. Add alternatives after applying.':
                    group.numbered?'Check each printed number on the drawing. Type the answer or choose a term from the word bank. The suggestions are alphabetical.':
                    group.names?'Check each number on the drawing. Enter its letter from the word bank. The list shows the name beside each letter.':
                    'The imported reference may be wrong. Check each number on the worksheet and enter its name. The list offers terms from the table in alphabetical order.',dialog);
                node('p','Applying combines '+parts.length+' essays into one diagram question and replaces their references.'+
                    (group.names || group.numbered?' Other questions stay unchanged.':' The separate function table stays unchanged.'),dialog);
                const notes=node('details',null,dialog);
                node('summary','Inspect unverified references and warnings',notes);
                for (const row of group.rows) {
                    node('strong',row.title,notes);
                    node('p',[row.sourceWarning,row.referenceKey].filter(Boolean).join('\n'),notes).style.whiteSpace='pre-wrap';
                }
                choices=node('datalist',null,dialog);
                choices.id='studio-diagram-terms';
                for (const [i,term] of [...group.terms].sort().entries()) {
                    const option=node('option',null,choices);
                    option.value=term;
                    if (group.names) option.label=group.names[i];
                }
            } else node('p','Check each label and its points. Applying replaces the essay and its reference key with graded text fields below the image. You can then position the fields and add accepted answers.',dialog);
            const keyTools=node('div',null,dialog);
            const list=node('ol',null,dialog);
            const fields=parts.map(part=>{
                const row=node('li',null,list);
                const position=part.prompt.slice(0,-4);
                if (group?.restored) row.value=Number(position);
                const answer=field(row,'Answer for '+position,part.blankanswer,null);
                answer.required=true;
                if (choices) answer.setAttribute('list',choices.id);
                answer.maxLength=120;
                const weight=field(row,'Points',part.points,null,{type:'number',min:.01,max:9998,step:.01});
                weight.required=true;
                weight.setAttribute('aria-label','Points for '+position);
                return {answer,weight,position,row,part};
            });
            const answers=()=>JSON.stringify(fields.map(f=>[f.answer.value,f.weight.value,f.spelling?.value()]));
            const initial=answers();
            let checkedAnswers,reviewed;
            if (group?.restored) {
                reviewed=field(dialog,'I checked every answer and point value against the numbered drawing',false,null,{type:'checkbox'});
                reviewed.onchange=()=>{ checkedAnswers=reviewed.checked?answers():null; validate(); };
            }
            const footer=node('div',null,dialog);
            footer.className='studio-actions';
            const summary=node('span',null,footer);
            summary.setAttribute('role','status');
            let stale=false;
            const apply=button('Apply label fields',footer,()=>{
                if (!validate()) return;
                if (!image.complete || !image.naturalWidth) {
                    summary.textContent='Wait for the worksheet image to load before applying these labels.';
                    summary.classList.add('studio-error');
                    return;
                }
                const index=state.draft.questions.indexOf(item);
                if (!card.isConnected || index<0 || diagram!==item.diagram || state.draft.published || JSON.stringify(item)!==original ||
                    (group && (upload!==cropSources?.get(item) || group.snapshot!==splitLabelGroup(item)?.snapshot))) {
                    if (group?.numbered) {
                        // Leave the proposed answers available to copy. A changed
                        // group must be reopened before it can be replaced.
                        stale=true;
                        fields.forEach(f=>f.spelling.reset());
                        if (reviewed) reviewed.checked=false;
                        validate();
                        return;
                    }
                    dialog.close();
                    return message('Question changed. Review the current reference before creating labels.',true);
                }
                dialog.close();
                card.dispatchEvent(new Event('studio-edit'));
                if (group) {
                    state.draft.questions.splice(index+1,parts.length-1);
                    item.points=points;
                    if (description) item.diagram={...diagram,alt:description.value.trim()};
                    item.title=group.title ?? item.title+'–'+(group.last??parts.length);
                    item.prompt=prompt;
                    item.sourceWarning='Check the grouped labels, point values and diagram against the original worksheet.';
                }
                item.type='multipart';
                item.parts=parts.map((part,i)=>{
                    const text=fields[i].answer.value.trim();
                    return {...part,...fields[i].spelling.value(),
                        blankanswer:group?.names?text.toUpperCase():text,points:fields[i].weight.valueAsNumber};
                });
                delete item.verification;
                delete item.referenceKey;
                delete item.pin;
                changed();
                byId('draft-questions').children[index]?.querySelector('.studio-art > .studio-fields select')?.focus();
            });
            function validate() {
                const total=fields.reduce((sum,{weight})=>sum+Math.round(weight.valueAsNumber*100),0);
                if (reviewed && checkedAnswers!==answers()) reviewed.checked=false;
                if (separate) separate.disabled=stale || keyTools.dataset.pending==='true' ||
                    answers()!==initial || (description && description.value!==group.alt);
                const error=stale?'These questions changed. Copy any answers you want to keep, then cancel and reopen the review.':
                    keyTools.dataset.pending==='true'?'Fill label answers or discard the paste before applying.':
                    fields.some(({answer})=>missingLabelAnswer(answer.value))?'Enter an answer for every label.':
                    group?.names && fields.some(({answer})=>!group.terms.includes(answer.value.trim().toUpperCase()))?
                        'Enter one letter from the word bank for each label.':
                    fields.some(({answer})=>/\bor\b/i.test(answer.value))?'Enter one answer per label. Add alternatives after applying.':
                    description && (missingLabelDescription(description.value) || description.value.length>500)?
                        'Describe the shared drawing in up to 500 characters.':
                    description && copiedLabelAnswer(description.value,
                        fields.flatMap(({answer},i)=>[answer.value,parts[i].blankanswer]))?
                        'Remove the copied answer from the student image description.':
                    description && !confirmed.checked?'Check the shared image description before applying.':
                    reviewed && !reviewed.checked?'Check all answers and points against the drawing before applying.':
                    fields.some(({weight})=>!weight.validity.valid || Math.round(weight.valueAsNumber*100)/100!==weight.valueAsNumber)?
                        'Use positive points with up to two decimal places.':'';
                apply.disabled=!!error || total!==points*100;
                summary.textContent=error || (total/100).toFixed(2)+' of '+points.toFixed(2)+' points assigned.';
                summary.classList.toggle('studio-error',apply.disabled);
                return !apply.disabled;
            }
            labelKeyTools({host:keyTools,fields,points,node,button,validate});
            apply.className='studio-primary';
            dialog.showModal();
        });
        const refresh=()=>{
            const group=splitLabelGroup(item);
            open.textContent=group?'Review '+group.parts.length+' split labels':'Create label fields';
            open.hidden=!group && !diagramLabels(item);
        };
        card.addEventListener('input',refresh);
        refresh();
        const offerAlternate=offerSeparateLabels({root,node,button,field,zoomControl,imageUrl,item,card,panel,
            state,changed,cropSources,confirmedUploads,canCombine:splitLabelGroup,refreshCombined:refresh});
        if (!offerAlternate) {
            // Editing another member can invalidate saved source evidence.
            // The numbered-label tool already refreshes its own groups.
            const cards=card.parentElement;
            const groupChanged=event=>{
                if (state.draft.sourceLinks?.length || event.target.dataset.reviewField==='sketch') refresh();
            };
            cards?.addEventListener('change',groupChanged);
            root.addEventListener('studio-upload-linked',refresh);
            card.addEventListener('studio-remove',()=>{
                cards?.removeEventListener('change',groupChanged);
                root.removeEventListener('studio-upload-linked',refresh);
            },{once:true});
        }
    }

    function editTarget(item,card) {
        const summary=node('p','One marker · '+item.zones.length+' scoring '+(item.zones.length===1?'area':'areas')+
            ' · '+item.zones.map(z=>(z.shape==='rectangle'?'Rectangle ':'Oval ')+z.credit+'%').join(', '),card);
        const src=imageUrl(item.targetImage.id);
        const image=node('img',null,card);
        image.src=src;
        image.alt=item.targetImage.alt;
        image.style.cssText='display:block;width:min(100%,32rem);height:auto;margin-bottom:1rem';
        const active=()=>summary.isConnected && state.draft.questions.includes(item) && !state.draft.published;
        const apply=next=>{
            if (!active()) return message('Question changed. Reopen the question to edit it.',true);
            Object.assign(item,next);
            card.dispatchEvent(new Event('studio-edit'));
            changed();
        };
        button('Edit target areas',card,()=>targetEditor({root,node,field,button,item,src,create:false,apply}));
        if (root.dataset.engine!=='1') return;
        const source=item.targetImage.source || item.targetImage.id;
        load().then(({figures})=>{
            if (!active() || !Object.keys(figures[source]?.[3] || {}).length) return;
            button('Edit target drawing',card,()=>drawingEditor({
                root,node,field,button,figures,imageUrl,parameterEditor,item,active,
                review:(targetImage,accept)=>targetEditor({
                    root,node,field,button,src:imageUrl(targetImage.id),create:false,reviewArt:true,
                    item:{...item,targetImage,zones:[{x:50,y:50,rx:10,ry:10,credit:100}]},
                    saveLabel:'Apply drawing and areas',apply:next=>accept(()=>apply(next))
                })
            })).setAttribute('aria-haspopup','dialog');
        }).catch(()=>message('Drawing controls could not load. You can still edit target areas.',true));
    }

    function drawingType(source) {
        if (Object.hasOwn(nativeSettings,source) || /^shelf-[0-9a-f]{20}$/.test(source))
            return 'Editable illustration · labels and colors';
        const entry=catalog?.figures[source];
        if (!entry?.[3] || !Object.keys(entry[3]).length) return 'Image · no drawing controls';
        if (root.dataset.engine!=='1') return entry[0]+' · image only here';
        return source==='geometry-diagram'?'Editable geometry · diagram settings':entry[0]+' · editable parameters';
    }

    function compareRedraw(crop,redraw,restore,pinned,apply,manual=false) {
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Compare worksheet and redraw');
        dialog.onclose=()=>dialog.remove();
        const heading=node('h2','Compare worksheet and redraw',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        if (!apply) {
            node('p','The original flower has no numbers for these answer fields. You can compare both images here. '+
                'The numbered drawing will stay on this question.',dialog);
        } else {
            node('p','Check the numbers, scale, labels and any visible answers. '+
                (restore?'Restoring replaces the current drawing and its settings.':'The worksheet image will stay in this draft.'),dialog);
        }
        const grid=node('div',null,dialog);
        grid.className='studio-redraw-grid';
        const images=[];
        for (const [label,figure,caption] of [
            ['Worksheet image',crop,restore?'Original image':'Currently in draft'],
            [restore?'Current drawing':'Proposed redraw',redraw,drawingType(redraw.source)]
        ]) {
            const group=node('div',null,grid);
            group.className='studio-edit-preview';
            group.setAttribute('role','group');
            group.setAttribute('aria-label',label);
            node('h3',label,group);
            node('small',caption,group);
            const image=node('img');
            image.alt=figure.alt || label;
            image.src=imageUrl(figure.id);
            zoomControl(group,image,node,button);
            images.push(image);
        }
        if (apply && pinned) node('p','Switching images clears answer positions. Place the answers again after switching.',dialog);
        const reviewed=manual && field(dialog,'I checked the drawing and labels against the worksheet',false,
            ()=>{use.disabled=!ready || !reviewed.checked;},{type:'checkbox'});
        let ready=false;
        const status=node('p','Loading both images…',dialog);
        status.setAttribute('role','status');
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button(!apply?'Close':manual?'Back to settings':restore?'Keep current drawing':'Keep worksheet image',actions,()=>dialog.close());
        const use=apply && button(restore?'Restore worksheet image':'Use redraw',actions,()=>{
            if (!dialog.open || use.disabled) return;
            dialog.close();
            apply();
        });
        if (use) {
            use.className='studio-primary';
            use.disabled=true;
        }
        dialog.showModal();
        Promise.all(images.map(image=>image.decode())).then(()=>{
            ready=true;
            if (use) use.disabled=manual && !reviewed.checked;
            status.textContent='';
        }).catch(()=>{
            status.textContent='Could not display both images. The draft is unchanged. Close and try again.';
        });
    }

    function offerPlotCopy(item,actions,promptInput) {
        const active=()=>actions.isConnected && !state.draft.published && state.draft.questions.includes(item);
        const stale='The question changed. Reopen it to make a plotting copy.';
        const full='Start another draft after 100 questions.';
        const launch=button('Make a plotting copy',actions,()=>{
            const copy=plottingCopy(item);
            if (!active() || !copy) return message(stale,true);
            if (state.draft.questions.length>=100) return message(full,true);
            const original=JSON.stringify(item);
            const dialog=node('dialog',null,root);
            dialog.className='studio-figure-file studio-redraw';
            dialog.setAttribute('aria-label','Make a plotting copy');
            dialog.onclose=()=>dialog.remove();
            const heading=node('h2',copy.graph?'Check the grid and answer':'Check the printed points',dialog);
            heading.tabIndex=-1;
            heading.autofocus=true;
            node('p',copy.graph?'The copy uses the prompt’s coordinates. Check the scale and fixed point against the worksheet before approving.':
                'The copy uses a new grid and the coordinates in the prompt. The worksheet image and reference key stay with the original question.',dialog);
            const pair=node('div',null,dialog);
            pair.className='studio-redraw-grid';
            const left=node('div',null,pair);
            node('h3','Original prompt',left);
            node('p',item.prompt,left).style.whiteSpace='pre-wrap';
            if (copy.graph && item.diagram?.id) {
                left.className='studio-edit-preview';
                node('small',item.diagram.id==='coordinate-grid'?'The attached library grid may use a different scale.':'Attached figure',left);
                const img=node('img');
                img.alt=item.diagram.alt || 'Original worksheet grid';
                img.src=imageUrl(item.diagram.id);
                zoomControl(left,img,node,button);
            }
            const right=node('div',null,pair);
            if (copy.graph) {
                coordinatePlotPreview(copy,right,node);
            } else {
                node('h3','New question · 1 point',right);
                node('p',copy.prompt,right);
                node('p','Both axes run from '+copy.min+' to '+copy.max+'. Each correct labelled point earns an equal share. You can change this after adding the copy.',right);
            }
            node('p',copy.graph?'The original keeps its figure and reference. Review the new copy and remove one question to avoid grading the task twice.':
                'Both questions will be in your draft. Review the copy and remove the original if you only want to assign the new one.',dialog);
            const choices=node('div',null,dialog);
            choices.className='studio-actions';
            button('Cancel',choices,()=>dialog.close());
            button('Add plotting question',choices,()=>{
                if (!dialog.open) return;
                dialog.close();
                if (!active() || original!==JSON.stringify(item) || !plottingCopy(item)) return message(stale,true);
                if (state.draft.questions.length>=100) return message(full,true);
                if (copy.graph && state.draft.questions.some(q=>q.type==='figurepoints' && q.graph?.connect===false &&
                    q.prompt===copy.prompt && q.labels===copy.labels && q.sourcePage===copy.sourcePage))
                    return message('A plotting copy of this task is already in the draft.',true);
                if (copy.graph) {
                    const draft={...state.draft,questions:[...state.draft.questions,copy]};
                    if (!fitsDraft(draft,state.draftRev))
                        return message('Make room in this draft before adding a plotting copy.',true);
                }
                append(copy);
                message('Plot added. Review the model answer and grading. Undo removes the copy.');
            }).className='studio-primary';
            dialog.showModal();
        });
        launch.disabled=!!state.draft.published;
        const refresh=()=>{ launch.hidden=!plottingCopy(item); };
        refresh();
        promptInput?.addEventListener('input',refresh);
        actions.parentElement?.querySelector('[data-review-field="referenceKey"]')?.addEventListener('input',refresh);
    }

    function offerGridCopy(item,figure,actions,active) {
        if (!item.worksheetImport || figure.source!=='geometry-diagram') return;
        const outline=()=>gridFromDiagram(figure.params);
        const launch=button('Make a graded grid copy',actions,()=>{
            const grid=outline();
            const full='Start another draft after 100 questions.';
            const stale='The drawing changed. Reopen the question to make a grid copy.';
            if (!active() || !grid) return message(stale,true);
            if (state.draft.questions.length>=100) return message(full,true);
            const {id,params}=figure;
            const original=JSON.stringify(params);
            const copy=newGridQuestion(grid);
            const dialog=node('dialog',null,root);
            dialog.className='studio-figure-file studio-redraw';
            dialog.setAttribute('aria-label','Make a graded grid copy');
            dialog.onclose=()=>dialog.remove();
            const heading=node('h2','Make a graded grid copy',dialog);
            heading.tabIndex=-1;
            heading.autofocus=true;
            node('p','The outline snaps to a 16 × 16 grid. Lengths may change. Labels, guide lines, grading settings and the answer key stay with the original question.',dialog);
            const pair=node('div',null,dialog);
            pair.className='studio-redraw-grid';
            const left=node('div',null,pair);
            left.className='studio-edit-preview';
            node('h3','Original drawing',left);
            const img=node('img');
            img.alt=figure.alt || 'Original drawing';
            img.src=imageUrl(id);
            zoomControl(left,img,node,button);
            const right=node('div',null,pair);
            node('h3','New starting shape',right);
            // Show the learner's exact board without interactive handles or answer controls.
            const sample=node('div');
            globalThis.FigureGrid.mount(sample,grid,{locked:()=>true});
            const surface=sample.querySelector('svg');
            surface.style.pointerEvents='none';
            right.append(surface);
            node('h3','New question · 1 point',dialog);
            node('p',copy.prompt,dialog);
            node('p','A separate question will be added at the end of the draft. Review its new model answer and choose what to grade before assigning.',dialog);
            const choices=node('div',null,dialog);
            choices.className='studio-actions';
            button('Cancel',choices,()=>dialog.close());
            button('Add grid question',choices,()=>{
                if (!dialog.open) return;
                dialog.close();
                if (!active() || figure.id!==id || JSON.stringify(figure.params)!==original)
                    return message(stale,true);
                if (state.draft.questions.length>=100) return message(full,true);
                append(copy);
                message('Grid question added. The original is unchanged. Use Undo to remove the copy.');
            }).className='studio-primary';
            dialog.showModal();
        });
        const refresh=()=>{
            launch.hidden=!outline();
            launch.disabled=!!state.draft.published;
        };
        refresh();
        return refresh;
    }

    // A question may be relinked individually, and the same file input can
    // be submitted twice. Give each confirmed upload its own File identity.
    // The draft session already preserves these private references across Undo.
    const confirmedUploads=new WeakSet();
    function confirmedSource(item) {
        const source=cropSources?.get(item);
        return confirmedUploads.has(source)?source:null;
    }
    function registerCropUpload(questions) {
        const file=cropSources.get(questions[0]);
        if (!file || !questions.every(q=>cropSources.get(q)===file)) return;
        const upload=new File([file],file.name,{type:file.type,lastModified:file.lastModified});
        confirmedUploads.add(upload);
        for (const q of questions) cropSources.set(q,upload);
        root.dispatchEvent(new Event('studio-upload-linked'));
        return upload;
    }

    function checkDrawingSize(changes) {
        const questions=state.draft.questions.map(q=>changes.get(q) || q);
        const draft={...state.draft,questions};
        if (!fitsDraft(draft,state.draftRev))
            throw new Error('This drawing would exceed the draft size limit. Use a smaller area or fewer questions.');
    }

    function editCrop(item,card,figure) {
        const draft=state.draft, source=cropSources.get(item);
        if (!card.isConnected || draft.published || item.diagram!==figure || !draft.questions.includes(item))
            return message('The draft changed. Reopen the question before cropping.',true);
        const cards=byId('draft-questions').children;
        const rows=confirmedUploads.has(source) ? sharedCropRows(item,draft.questions,cropSources,source) : [];
        const targets=rows.length>1 ? rows : [{item,index:draft.questions.indexOf(item)}];
        const snapshots=targets.map(({item:q,index})=>({
            q,index,card:cards[index],diagram:q.diagram,original:JSON.stringify(q)
        }));
        openCrop({
            root,node,field,button,api,item,source,targets,checkDrawingSize,
            active:all=>state.draft===draft && !draft.published && snapshots.every(row=>{
                const {q,index,card,diagram,original}=row;
                if (!all && q!==item) return true;
                return draft.questions[index]===q && card?.isConnected && cards[index]===card &&
                    q.diagram===diagram && cropSources.get(q)===source && JSON.stringify(q)===original;
            }),
            applied:(file,count,vector=false)=>{
                // Shared crops already invalidate the worksheet review.
                // A teacher can also re-crop an authored, keyed question.
                reviewChangedPicture(item,figure,item.diagram);
                cropSources.set(item,file);
                changed();
                const index=state.draft.questions.indexOf(item);
                // Rebuilding removes the dialog's original trigger. Keep
                // keyboard navigation on the question that received the crop.
                const control=byId('draft-questions').children[index]?.querySelector(vector?'[data-vector-edit]':'[data-review-field="figure"]');
                control?.focus({preventScroll:true});
                control?.scrollIntoView({block:'center',inline:'nearest'});
                if (vector) return message('Editable PDF drawing saved'+(count>1?' on '+count+' questions':'')+
                    '. Review the answers and place answer boxes on the new drawing. Undo restores the previous images and positions.');
                message(count>1 ? 'Crop applied to '+count+' questions. Review each answer and place answer boxes again. Undo restores all affected questions.' :
                    'Crop applied. Check the answer and place any answer boxes again.');
            }
        });
    }

    function replaceDrawing(q,crop,drawing,restore) {
        const next=restore ? {...crop} : {...drawing,originalCrop:{id:crop.id,alt:crop.alt}};
        if (!restore && crop.markup) next.originalCrop.markup=structuredClone(crop.markup);
        // Only line graphs keep the PDF proposal for Restore. Other guided drawings
        // can require a plain original crop for their own validation.
        if (!restore && crop.pdfObjects && graphDrawing({...q,diagram:next})?.model)
            next.originalCrop.pdfObjects=structuredClone(crop.pdfObjects);
        if (q.diagram.labels) next.labels=q.diagram.labels;
        if (restore) {
            const saved={...drawing};
            delete saved.originalCrop;
            redraws.set(next,saved);
        }
        reviewReplacement(q,next);
        reviewChangedPicture(q,q.diagram,next);
        q.diagram=next;
        delete q.pin;
        for (const part of q.parts || []) delete part.pin;
        // Preserve unrelated source warnings. A new drawing is a new review.
        const cropNotice='This image is a source crop. Check for visible answers.';
        q.sourceWarning=(q.sourceWarning || '').replace(cropNotice,'Check for visible answers.').trim();
        const warning='Check the figure, description and answer against the worksheet.';
        if (!q.sourceWarning.includes(warning))
            q.sourceWarning=[q.sourceWarning,warning].filter(Boolean).join(' ');
    }

    function figureEditor(item, card, promptInput) {
        const figure = item.diagram;
        const actions = node('div',null,card);
        actions.className='studio-actions';
        mountFigureAnswerReview({item,card,node,button,changed,actions,
            active:()=>card.isConnected && !state.draft.published && state.draft.questions.includes(item)});
        if (item.worksheetImport && item.type==='essay') {
            offerPlotCopy(item,actions,promptInput);
            offerMeasurementAnswer({item,card,actions,state,node,button,field,changed,message,imageUrl,zoomControl});
        }
        const insert=button(figure?'Replace figure':'Insert figure',actions,()=>browse(item));
        fileButton(actions,item,card);
        const crop=button('Crop from worksheet',actions,()=>editCrop(item,card,figure));
        crop.disabled=!!state.draft.published;
        // A missing picture belongs on its original page. Take the teacher
        // there first, keeping the library and file chooser available.
        if (!figure && item.missingImage && sourceFigureIssue(item)==='required') {
            crop.dataset.reviewField='figure';
            crop.className='studio-primary';
            actions.insertBefore(crop,insert);
        } else insert.dataset.reviewField='figure';
        if (!figure) {
            if (item.removedBookFigure) {
                const notice=node('div',null,card);
                notice.className='studio-book-review';
                node('p','The textbook figure was removed. Add a replacement or check that students have all the information they need and the answers still match.',notice);
                button('Students can answer without this figure',notice,()=>{
                    if (!card.isConnected || item.diagram) return;
                    delete item.removedBookFigure;
                    card.dispatchEvent(new Event('studio-edit'));
                    changed();
                }).dataset.reviewField='bookReview';
            }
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
                replaceAttachment(item,{id,alt:''});
                changed();
                return 'Add an image description before checking the question.';
            });
            return;
        }
        const parts = item.type==='multipart' ? item.parts : [item];
        const review = () => card.dispatchEvent(new Event('studio-edit'));
        const clear = () => {
            review();
            parts.forEach(part=>delete part.pin);
            delete figure.allowPartialPins;
        };
        const bookFigure=textbookEntry(figure);
        if (bookFigure) {
            const edit=button('Edit textbook figure',actions,()=>openTextbook(item,card));
            edit.dataset.textbookEdit='';
            edit.disabled=!!state.draft.published;
        }
        if (!figure.source && !figure.bookRecipe && !figure.pdfDrawing && /^studio-[a-f0-9]{64}$/.test(figure.id)) {
            button('Edit image',actions,()=>markImage({root,node,field,button,api,imageUrl,item,
                active:()=>card.isConnected && item.diagram===figure && state.draft.questions.includes(item),
                apply:next=>{
                    // The original canvas dimensions do not change, so answer pins stay in place.
                    review();
                    reviewChangedPicture(item,figure,next);
                    item.diagram=next;
                    changed();
                }
            }));
        }
        const currentEditor=()=>card.isConnected && item.diagram===figure && state.draft.questions.includes(item);
        const active=()=>currentEditor() && !state.draft.published;
        const vector=canEditVector(figure);
        if (vector) {
            const savedFigure=result=>{
                const updated={...figure,...result};
                delete updated.pdfObjects;
                return updated;
            };
            const edit=button(figure.pdfObjects?'Check PDF drawing':'Edit PDF drawing',actions,async()=>{
                const snapshot=JSON.stringify(item);
                const valid=()=>active() && JSON.stringify(item)===snapshot;
                edit.disabled=true;
                try {
                    await reopenVector({root,node,field,button,api,imageUrl,figure,active:valid,
                        checkSize:result=>checkDrawingSize(new Map([[item,{...item,diagram:savedFigure(result)}]])),
                        pinned:parts.some(p=>p.pin),commit:result=>{
                            if (!valid()) return;
                            review();
                            const next=savedFigure(result);
                            reviewChangedPicture(item,figure,next);
                            item.diagram=next;
                            changed();
                            const index=state.draft.questions.indexOf(item);
                            byId('draft-questions').children[index]?.querySelector('[data-vector-edit]')?.focus({preventScroll:true});
                            message('Drawing updated. Check the answer boxes and key against the new picture.');
                        }});
                } catch (error) {
                    message(error.message || 'Could not reopen the PDF drawing. Your picture is unchanged.',true);
                } finally { edit.disabled=!active(); }
            });
            edit.dataset.vectorEdit='';
            edit.setAttribute('aria-haspopup','dialog');
            edit.disabled=!!state.draft.published;
        }
        offerSpecimenCopies({root,node,button,field,item,card,actions,active,state,byId,message,
            cropSources,confirmedUploads,appendMany,imageUrl,zoomControl});
        offerFlowerDrawing({root,node,button,field,item,card,actions,active,state,byId,message,
            cropSources,confirmedUploads,sameSavedSource,changed,previewImage,api,replaceDrawing,imageUrl,zoomControl,append});
        const stale='Question changed. Figure was not replaced.';
        const switchDrawing=(crop,drawing,restore,answerChange)=>{
            review();
            if (drawing) replaceDrawing(item,crop,drawing,restore);
            if (answerChange) Object.assign(item,answerChange);
            changed();
            if (answerChange) return message(drawing?
                'Drawing and answer updated. Undo restores both. Restoring only the image keeps the new answer.':
                'Answer updated. Drawing and answer position kept. Check the question before approving.');
            message(restore?'Worksheet image restored. Use Undo to return to the drawing.':
                'Redraw applied. Compare with the worksheet image at any time.');
        };
        const compare=(crop,drawing,restore)=>{
            if (restore && item.unnumberedFlowerCrop===crop.id)
                return compareRedraw(crop,drawing,true,false,null);
            const current=figure.id;
            compareRedraw(crop,drawing,restore,parts.some(part=>part.pin),()=>{
                if (!active() || current!==figure.id) return message(stale,true);
                switchDrawing(crop,drawing,restore);
            });
        };
        if (item.worksheetImport && parts.some(p=>p.type==='essay') && item.type==='multipart') {
            const convert=button('',actions,()=>reviewPartAnswers({
                root,node,button,field,zoomControl,imageUrl,item,active,apply:next=>{
                    const index=state.draft.questions.indexOf(item);
                    review();
                    item.parts=next;
                    const notice='Check the figure, each answer and grading rule before assigning.';
                    const missing='Some parts lack individual answers. Check each part and add its answer or approve manual grading before assigning.';
                    const notes=(item.sourceWarning||'').replace(notice,'');
                    const complete=next.every(p=>p.type!=='essay' || p.referenceKey?.trim());
                    item.sourceWarning=(notice+' '+(complete?notes.replace(missing,''):notes).trim()).trim();
                    changed();
                    const edited=byId('draft-questions').children[index];
                    (edited?.querySelector('.studio-pin-fields select') || edited?.querySelector('textarea'))?.focus();
                    message('Answers updated. Place fields on the image or leave them below. Check the grading rules before approving.');
                }
            }));
            convert.disabled=!!state.draft.published;
            convert.setAttribute('aria-haspopup','dialog');
            const refresh=()=>{
                convert.hidden=!convertibleParts(item);
                convert.textContent=missingPartAnswers(item)?'Set answers by part':'Convert written answers';
            };
            refresh();
            card.addEventListener('input',refresh);
            card.addEventListener('change',refresh);
        }
        const refreshGridCopy=offerGridCopy(item,figure,actions,active);
        if (root.dataset.engine==='1' && item.worksheetImport && !figure.source && !figure.bookRecipe && !figure.pdfDrawing &&
            /^studio-[a-f0-9]{64}$/.test(figure.id)) {
            button('Rebuild drawing',actions,async()=>{
                try {
                    const {figures}=await load();
                    if (!active()) return message(stale,true);
                    drawingEditor({root,node,field,button,figures,imageUrl,parameterEditor,item,active,
                        review:(drawing,accept)=>compareRedraw(figure,drawing,false,parts.some(part=>part.pin),
                            ()=>accept(()=>switchDrawing(figure,drawing,false)),true)
                    });
                } catch (error) { message(error.message,true); }
            }).setAttribute('aria-haspopup','dialog');
        }
        if (root.dataset.engine==='1' && !figure.pdfDrawing && !figure.bookRecipe) {
            const controls={root,node,field,button,api,imageUrl,item,card,actions,active,
                apply:(crop,drawing)=>switchDrawing(crop,drawing,false)};
            moonControls(controls);
            // A prompt may say only “Find x”. Keep suggested matches visible
            // and let the teacher choose a drawing type for an unlabeled crop.
            const more=node('details');
            more.className='studio-redraw-types';
            node('summary','Redraw as…',more);
            const choices=node('div',null,more);
            choices.className='studio-actions';
            for (const offer of [angleRedrawControls,graphRedrawControls]) {
                const options=offer===angleRedrawControls?
                    {...controls,apply:(crop,drawing,change)=>switchDrawing(crop,drawing,false,change)}:controls;
                if (!offer(options) && !figure.source) offer({...options,actions:choices,manual:true});
            }
            offerOutline({...controls,actions:choices});
            offerLineTrace({...controls,actions:choices});
            if (choices.childElementCount) {
                actions.append(more);
                const update=()=>{ more.hidden=![...choices.children].some(b=>!b.hidden); };
                card.addEventListener('input',update);
                update();
            }
        }
        if (root.dataset.engine==='1' && !figure.pdfDrawing && !figure.bookRecipe && thermometerReading(item)) {
            button('Build editable thermometer',actions,()=>compareThermometer({
                root,node,field,button,api,imageUrl,item,active,apply:drawing=>switchDrawing(figure,drawing,false)
            }));
        }
        const img=node('img');
        img.alt=figure.alt;
        img.src=imageUrl(figure.id);
        if (!figure.pdfDrawing && !figure.bookRecipe) offerGraphReasoning({root,node,button,field,card,actions,item,active,state,byId,message,
            changed,api,renderEngineCheck,zoomControl,imageUrl,cropSources,cropImage:img});
        if (vector && figure.pdfDrawing) {
            button('Compare with worksheet image',actions,()=>compare(figure.originalCrop,figure,true));
        } else if (figure.source && /^studio-[a-f0-9]{64}$/.test(figure.originalCrop?.id)) {
            button('Compare with worksheet image',actions,()=>compare(figure.originalCrop,figure,true));
            if (!state.draft.published)
                offerGraphQuestion({root,node,button,field,item,actions,active,append,state,byId,message});
            const shareGraph=()=>{
                const source=confirmedSource(item);
                if (!source || state.draft.published || root.dataset.engine!=='1') return;
                root.removeEventListener('studio-upload-linked',shareGraph);
                offerGraphCopies({root,node,button,field,card,actions,item,imageUrl,active,source,message,
                    draft:state.draft,sources:cropSources,applied:copies=>{
                        const cards=byId('draft-questions').children;
                        for (const {q,index,drawing} of copies) {
                            cards[index].dispatchEvent(new Event('studio-edit'));
                            replaceDrawing(q,q.diagram,drawing,false);
                        }
                        changed();
                        cards[copies[0].index]?.querySelector('[data-review-field="prompt"]')?.focus();
                        message('Graph copied. Check each updated answer. Undo restores the original images and markers.');
                    }});
            };
            // A guided graph can already be editable on the first import.
            // Cards are rendered before their private upload is registered.
            if (confirmedSource(item)) shareGraph();
            else {
                root.addEventListener('studio-upload-linked',shareGraph);
                card.addEventListener('studio-remove',()=>root.removeEventListener('studio-upload-linked',shareGraph),{once:true});
            }
        }
        if (root.dataset.engine==='1' && item.worksheetImport && !figure.source && !figure.markup && !figure.pdfDrawing && !figure.bookRecipe && item.referenceKey &&
            /\btriangular prism\b/i.test(item.prompt) && /\bvolume\b/i.test(item.prompt) &&
            /\bsurface area\b/i.test(item.prompt) && /^studio-[a-f0-9]{64}$/.test(figure.id)) {
            const make=button('Build editable prism',actions,()=>run('Checking prism measurements…',async()=>{
                if (!active()) return stale;
                const {prompt,referenceKey}=item;
                const {diagram}=await api('prismDrawing',{prompt,referenceKey});
                if (!active() || prompt!==item.prompt || referenceKey!==item.referenceKey) return stale;
                compare(figure,diagram,false);
            }));
            make.title='Use printed dimensions and both answers to propose a sketch. No AI request. Check it against the original.';
        }
        if (item.worksheetImport && !figure.source && !figure.bookRecipe && !figure.pdfDrawing && !figure.markup && (root.dataset.redraw==='1' || redraws.has(figure)) &&
            /^studio-[a-f0-9]{64}$/.test(figure.id)) {
            const redraw=button(redraws.has(figure)?'Review redraw':'Redraw crop with AI',actions,()=>{
                if (!active()) return message(stale,true);
                if (redraws.has(figure)) return compare(figure,redraws.get(figure),false);
                return run('Rebuilding and checking the figure…',requestRedraw);
            });
            function describe() {
                redraw.title=redraws.has(figure)?'Reopen the comparison without a new AI request.':
                    'Uses your configured worksheet models and adds to import costs. Available for the latest upload.';
            }
            describe();
            async function requestRedraw() {
                if (!active()) return stale;
                const meter=importMeter();
                meter.begin();
                let result;
                try { result=await api('redrawCrop',{id:figure.id}); }
                finally { meter.update(result?.usage || (await api('importCost').catch(()=>({}))).usage); }
                if (!result.diagram?.source || !/^studio-[a-f0-9]{64}$/.test(result.diagram.id))
                    return 'Could not verify the redraw. Original retained. Try Crop from worksheet or Replace figure.';
                if (!active()) return stale;
                const drawing={...result.diagram,alt:figure.alt || result.diagram.alt};
                redraws.set(figure,drawing);
                redraw.textContent='Review redraw';
                describe();
                compare(figure,drawing,false);
            }
        }
        // Prepare the final student image before choosing any answers.
        // Hiding answer labels can also change the drawing layout.
        async function gradeImage(kind,callback) {
            if (state.draft.questions.length>=100) return message('Start another draft after 100 questions.',true);
            if (kind==='measurement' && !diagramToScale(item))
                return message('This drawing is marked as not to scale. Keep the reasoning question or use the Draw an angle starter.',true);
            const original=figure.id;
            const snapshot=JSON.stringify(item);
            const active=()=>card.isConnected && state.draft.questions.includes(item) && item.diagram===figure &&
                original===figure.id && !state.draft.published && JSON.stringify(item)===snapshot;
            const stale=()=>message('Question changed. Reopen the draft to add a '+kind+' question.',true);
            function begin(id,params=figure.params) {
                if (!active()) return stale();
                if (callback) return callback(id,params,figure.source || (catalog?.figures[source] ? source : undefined));
                if (kind==='measurement') return makeAngleMeasurement({id,root,node,button,field,card,active,state,item,
                    append,byId,message,imageUrl,stale});
                const targetImage={id,alt:figure.alt || ''};
                if (params && Object.keys(catalog?.figures[source]?.[3] || {}).length) {
                    Object.assign(targetImage,{source,params:{...params}});
                }
                const draft={type:'figuretarget',title:'Mark a location',points:1,prompt:'',
                    targetImage,zones:[{x:50,y:50,rx:10,ry:10,credit:100}]};
                targetEditor({root,node,field,button,item:draft,src:imageUrl(id),create:true,
                    apply:next=>active()?append(next):stale()});
            }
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
            node('p',library?'This figure may show answers. Choose the student drawing before setting the key. The original question stays unchanged.':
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
                        const params={...figure.params,...hide};
                        const {id}=await api('renderFigure',{id:source,params});
                        if (!dialog.open) return;
                        if (!/^studio-[0-9a-f]{64}$/.test(id)) throw Error('Check the figure and try again.');
                        dialog.close();
                        begin(id,params);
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
        }
        button('Grade a location…',actions,()=>gradeImage('location')).disabled=!!state.draft.published;
        button('Measure an angle…',actions,()=>gradeImage('measurement')).disabled=!!state.draft.published;
        offerLabelActivity({root,node,button,field,item,card,actions,active,state,byId,message,imageUrl,append,
            studentImage:callback=>gradeImage('labeling',callback)});
        offerMicroscopeTerms({item,card,state,node,button,active,review,changed});
        button('Remove figure',actions,()=>{
            clear();
            if (textbookReference(figure)) item.removedBookFigure=true;
            // Legacy imports have no responseLayout to remember the image.
            if (item.worksheetImport) item.missingImage=true;
            reviewChangedPicture(item,figure,null);
            delete item.diagram;
            changed();
        });
        const panel = node('div',null,card);
        panel.className='studio-art';
        const identity=node('strong',figure.source?'Drawing · checking controls…':figure.markup?'Annotated image · edit marks or restore original':
            item.worksheetImport && figure.id.startsWith('studio-')?'Worksheet image · add labels or marks':'Image',panel);
        identity.className='studio-figure-type';
        if (vector && (figure.pdfObjects || figure.pdfDrawing).paths.some(path=>path.tableRule))
            identity.textContent=figure.pdfObjects?'Printed table · Check the values':'Printed table · Editable labels';
        else if (vector) identity.textContent=figure.pdfObjects?'Worksheet image · Check proposed lines and labels':'PDF drawing · Editable lines and labels';
        else if (figure.pdfDrawing) identity.textContent='Saved picture · Drawing settings unavailable in this version';
        else if (bookFigure) identity.textContent='bookSHelf · CHEM 11 · Editable textbook figure';
        else if (figure.bookRecipe) identity.textContent='Saved picture · Textbook settings unavailable in this version';
        if (figure.bookReview) {
            const notice=node('div',null,panel);
            notice.className='studio-book-review';
            node('p','The textbook values changed. Check the prompt, answer key and any answer positions before assigning.'+
                (bookFigure?.recipe==='molecular-prefixes'?' The compound names are typed separately. Check both names against the formulas, including the atom counts.':''),notice);
            button('I checked this figure and its answers',notice,()=>{
                if (!active()) return;
                delete figure.bookReview;
                review();
                changed();
            }).dataset.reviewField='bookReview';
        }
        const layout=item.responseLayout;
        if (figureScope(item)) {
            const scope=field(panel,'Figure applies to',layout.owner,value=>{
                if (!active() || layout!==item.responseLayout) return;
                layout.owner=Number(value);
                review();
                invalidateDraft();
            },{choices:{0:'All parts',...Object.fromEntries(parts.map((_,i)=>[i+1,'Part '+(i+1)]))}});
            scope.dataset.figureScope='true';
            scope.dataset.reviewField='figureScope';
        }
        const board = node('div',null,panel);
        board.className='studio-board';
        board.appendChild(img);
        field(panel,'Image description for students',figure.alt,value=>{img.alt=figure.alt=value;invalidateDraft();}).maxLength=500;
        const details=node('details',null,panel);
        details.hidden=true;
        const source = figure.source || figure.id;
        const flower=guidedFlower(figure);
        if (flower) identity.textContent='Flower · editable structures and numbered lines';
        const loadControls=()=>load().then(()=>{
            if (Object.hasOwn(nativeSettings,source) || /^shelf-[0-9a-f]{20}$/.test(source)) {
                identity.textContent=drawingType(source);
                return illustrationEditor(source,figure,details,img,review,currentEditor,item,card);
            }
            const params=catalog.figures[source]?.[3];
            if (figure.source || (params && Object.keys(params).length)) identity.textContent=drawingType(source);
            if (!params || !Object.keys(params).length) return;
            details.hidden=false;
            node('summary',root.dataset.engine==='1'?'Edit figure parameters':'About this drawing',details);
            if (root.dataset.engine!=='1') {
                node('p','The verSHion renderer is unavailable. You can still position answer fields.',details);
                return;
            }
            const regenerate=parameterEditor(source,figure,details,img,(id,params,preview)=>{
                if (!currentEditor()) return stale;
                markFigureAnswerReview(item,{source,params,controls:catalog.figures[source][3]});
                Object.assign(figure,{id,source,params});
                card.refreshFigureAnswers?.(true);
                refreshGridCopy?.();
                img.src=imageUrl(id);
                preview.clear();
                details.open=false;
                review();
                invalidateDraft();
                return 'Figure updated. Check the answer positions and key.';
            },null,item);
            button('Regenerate figure',actions,regenerate);
        }).catch(()=>{
            if (figure.source) identity.textContent='Image · drawing controls unavailable';
            message('The figure controls could not load.',true);
        });
        if (!bookFigure && !figure.bookRecipe && !figure.pdfDrawing) {
            if (!flower) loadControls();
            else if (!state.draft.published && root.dataset.engine==='1') {
                // A linked sheet can repeat a 190-node illustration many times.
                // Only build the full per-node geometry form on explicit request.
                const more=button('Advanced geometry',panel,async()=>{
                    if (more.disabled || !active()) return;
                    more.disabled=true;
                    await loadControls();
                    if (details.hidden) {
                        more.disabled=false;
                        return;
                    }
                    more.hidden=true;
                    node('p','Changing the underlying geometry affects only this question and can remove the guided flower controls.',details);
                    details.open=true;
                    details.querySelector('summary')?.focus();
                });
            }
        }
        if (!parts.some(canPin)) {
            node('p','Choose number, text or expression for each field you want on this image.',panel);
            if (item.type==='essay') {
                offerLabelFields(item,card,panel);
                offerRestoreLabels({root,node,button,field,zoomControl,imageUrl,item,card,panel,state,changed,
                    cropSources,confirmedUploads,message,api,rememberLabels});
                function convert(type) {
                    if (type==='string') {
                        const prompt=textAnswerPrompt(item.prompt);
                        if (prompt!==undefined && [...prompt].length>2000) {
                            promptInput?.focus();
                            return message('Shorten the prompt to leave room for a single ___ within 2,000 characters.',true);
                        }
                        if (prompt!==undefined) item.prompt=prompt;
                    } else item.number ||= '';
                    delete item.sketch;
                    item.type=type;
                    // A central pin would block the teacher's split tool.
                    if (sharedBlank(item)?.merged) delete item.pin;
                    else item.pin={x:50,y:50};
                    review();
                    changed();
                }
                button('Make this a number answer',panel,()=>convert('number'));
                button('Make this a text answer',panel,()=>convert('string'));
            }
            return;
        }
        answerPositions({root,node,field,button,board,img,item,parts,review,clear,invalidateDraft,active,api,renderEngineCheck});
        const bank=field(panel,'Optional draggable labels, separated by commas',figure.labels,v=>{figure.labels=v;invalidateDraft();});
        bank.maxLength=400;
        const coverage=node('small',null,panel);
        coverage.id='studio-bank-coverage-'+state.draft.questions.indexOf(item);
        coverage.setAttribute('role','status');
        bank.setAttribute('aria-describedby',coverage.id);
        function checkBank() {
            const missing=missingBankLabels(parts,bank.value);
            const where=item.type!=='multipart'?'this answer':(missing.length===1?'part ':'parts ')+missing.join(', ');
            const text=missing.length?'No matching draggable label for '+where+
                '. Students can still type an answer. Check spelling, capitalization and alternate answers.':'';
            if (coverage.textContent!==text) coverage.textContent=text;
            coverage.hidden=!text;
        }
        card.addEventListener('input',checkBank);
        card.addEventListener('change',checkBank);
        checkBank();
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
            const card=byId('draft-questions').children[index];
            if (card?.classList.contains('studio-flagged')) {
                lastReview=index;
                card.scrollIntoView({block:'start'});
                const check=card.querySelector('[data-review-field="bookReview"],[data-review-field="figureAnswers"]');
                if (check) {
                    check.closest('details')?.setAttribute('open','');
                    check.focus();
                } else card.querySelector('textarea')?.focus({preventScroll:true});
                return;
            }
        }
    };
    // Outline controls address the current slot, even after Undo or a
    // reorder. Edits to an answer need not recreate every drag target.
    let outlineRows=[],outlineTotal,outlinePublished;
    function buildOutline(items,published) {
        const outline=byId('order');
        outline.replaceChildren();
        outlinePublished=published;
        node('h2','Assignment outline',outline);
        outlineTotal=node('p','',outline);
        let start;
        outlineRows=items.map((_,i)=>{
            const row=button('',outline,()=>{
                const card=byId('draft-questions').children[i];
                if (!card || !row.isConnected) return;
                if (card.hidden) {onlyFlagged=false;summary();}
                card.scrollIntoView({block:'start'});
                card.querySelector('select,[data-preview-question]')?.focus({preventScroll:true});
            });
            if (published) return row;
            row.draggable=true;
            row.title='Drag to reorder or click to edit';
            row.ondragstart=e=>{ start={i,item:state.draft.questions[i]}; e.dataTransfer.setData('text/plain',String(i)); };
            row.ondragend=()=>{start=undefined; row.classList.remove('drop');};
            row.ondragover=e=>{ if (start!==undefined) {e.preventDefault();row.classList.add('drop');} };
            row.ondragleave=()=>row.classList.remove('drop');
            row.ondrop=e=>{
                if (!start) return;
                e.preventDefault();
                row.classList.remove('drop');
                const {i:from,item}=start;
                start=undefined;
                const current=state.draft.questions;
                if (from===i || !row.isConnected || state.draft.published || current[from]!==item) return;
                current.splice(i,0,current.splice(from,1)[0]);
                changed();
            };
            return row;
        });
        if (!items.length) button('Explore templates',outline,()=>browse());
    }
    function summary() {
        const items=state.draft.questions;
        const imports=items.filter(q=>q.worksheetImport);
        // The teacher's approval is a check of the answer too.
        const checked=imports.filter(q=>q.approved===true || (q.answerVerified ?? q.verified)).length;
        const base=reviewFilter(items,onlyFlagged,byId('draft-questions').children);
        const {active,pending}=flagExtra ? flagExtra(items,onlyFlagged,byId('draft-questions').children,base) : base;
        onlyFlagged=active;
        toggle.hidden=!pending;
        toggle.setAttribute('aria-pressed',String(active));
        const text=(element,value)=>{if (element.textContent!==value) element.textContent=value;};
        text(toggle,active?'Show all questions':'Needs review only ('+pending+')');
        byId('review-tools').hidden=!imports.length && !pending;
        byId('compare').hidden=!imports.length;
        byId('next-review').hidden=!pending;
        const cards=byId('draft-questions').children;
        const checks=imports.length?checked+' of '+imports.length+' answers checked · ':'';
        text(byId('review-count'),!imports.length && !pending?'':checks+pending+(pending===1?' question needs review':' questions need review'));
        const published=Boolean(state.draft.published);
        if (outlineRows.length!==items.length || outlinePublished!==published) buildOutline(items,published);
        text(outlineTotal,items.length+' questions · '+items.reduce((n,q)=>n+Number(q.points||0),0)+' points');
        items.forEach((q,i)=>text(outlineRows[i],(i+1)+'. '+(q.title||q.prompt||'Untitled question').slice(0,70)));
        byId('finish').hidden=!state.draft.published;
        byId('new').disabled=items.length>=100 && !state.draft.published;
    }
    return {figureEditor,editTarget,summary,append,appendMany,registerCropUpload,confirmedSource,imageUrl};
}
