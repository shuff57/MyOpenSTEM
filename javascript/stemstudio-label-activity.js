import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {canMatchNumbers,numberedPins} from './stemstudio-number-markers.js?v=3';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

// Author a separate, native multipart question. Answer names stay private
// unless the teacher explicitly offers them as a bank of draggable labels.
const clean=text=>typeof text==='string'?text.trim().replace(/\s+/gu,' '):'';
const spelling=text=>clean(text).normalize('NFKC').toLowerCase();
// The native string scorer runs normalizemathunicode() before checking
// alternatives. A different spelling such as β and beta is not a distractor.
// Keep the reviewed spelling for the image and the actual grading keys.
const greek='αβγδεζηθικλμνξοπρστυφχψω';
const greekNames='alpha beta gamma delta epsilon zeta eta theta iota kappa lambda mu nu xi omicron pi rho sigma tau upsilon phi chi psi omega'.split(' ');
const symbols={'（':'(','）':')','∞':'oo','∪':'U','≤':'<=','≥':'>=','⋅':'*','·':'*','⟨':'<','⟩':'>',
    '√':'sqrt','∛':'root(3)','°':'degree','…':'...'};
// Diagram labels preserve Greek letters embedded in words or units and
// accept the raised charge signs printed on science diagrams.
export const nativeAnswer=(text,{diagram=true}={})=>(diagram?
    clean(text).replaceAll('⁺','+').replaceAll('⁻','-').replaceAll('&ZeroWidthSpace;',''):clean(text))
    .replace(/[‒–—―−]/gu,'-').replace(/[⁄∕÷]/gu,'/')
    .replace(/[（）∞∪≤≥⋅·⟨⟩√∛°…]/gu,v=>symbols[v])
    .replace(/[⁰¹²³⁴⁵⁶⁷⁸⁹]/gu,v=>'^'+'⁰¹²³⁴⁵⁶⁷⁸⁹'.indexOf(v))
    .replace(/[₀₁₂₃]/gu,v=>'_'+'₀₁₂₃'.indexOf(v))
    .replace(diagram?/(?<!\p{L})[Α-ΡΣ-Ωα-ρσ-ω](?!\p{L})/gu:/[Α-ΡΣ-Ωα-ρσ-ω]/gu,v=>{
        const name=greekNames[greek.indexOf(v.toLowerCase())];
        return v===v.toLowerCase()?name:name[0].toUpperCase()+name.slice(1);
    })
    .replace(/[‘’]/gu,"'").replace(/[“”]/gu,'"')
    .replace(/\b(?:oo|infty)\b/giu,'oo').replaceAll('&ZeroWidthSpace;','').replace(/^dne$/iu,'DNE');
const nativeText=text=>nativeAnswer(text).normalize('NFKC');
const compare=text=>nativeText(text).toLowerCase();
// Saved drafts can contain the checkbox's boolean or its native form value.
const matchCapitalization=value=>value===true || value===1 || (typeof value==='string' && value.trim()==='1');

// StringScorePart folds ASCII letters only when case is ignored.
const fold=word=>word.replace(/[a-z]/g,c=>c.toUpperCase());

// A word bank is optional. Check coverage without assuming one chip per
// answer, changing a teacher's order or exposing private keys in the notice.
export function missingBankLabels(parts,labels) {
    const words=clean(labels).split(',').map(nativeAnswer).filter(Boolean);
    if (!words.length) return [];
    const exact=new Set(words), folded=new Set(words.map(fold));
    const missing=[];
    parts.forEach((part,index)=>{
        if (part.type!=='string' || !clean(part.blankanswer)) return;
        const strict=matchCapitalization(part.casesensitive);
        const keys=[part.blankanswer,part.blankalt1,part.blankalt2];
        if (!keys.map(nativeAnswer).some(key=>strict?exact.has(key):folded.has(fold(key)))) missing.push(index+1);
    });
    return missing;
}

const validText=(s,max)=>typeof s==='string' && s.trim()!=='' && s.length<=max &&
    !/[\0-\x08\x0b\x0c\x0e-\x1f\x7f\ud800-\udfff]/u.test(s);
const nameOK=text=>validText(text,120) && /[\p{L}\p{N}]/u.test(text) &&
    !/[,\r\n<>|\p{C}]|_{2,}|\[blank\]|&ZeroWidthSpace;/iu.test(text) && !compare(text).includes('*or*');
const decimal=(n,max)=>(typeof n==='string' || typeof n==='number') &&
    /^(?:\d{1,4}(?:\.\d{1,2})?|\.\d{1,2})$/.test(String(n)) && Number(n)<=max;
const position=row=>decimal(row.x,100) && decimal(row.y,100);
const safeId=id=>typeof id==='string' && /^[a-z0-9-]{1,90}$/.test(id);
const emptyRow=()=>({name:'',alt1:'',alt2:'',matchCase:false,x:'',y:'',marker:'',markerNote:'',points:1});
const stale='The original question changed. Reopen the label tool to use the current drawing.';
const enough='Start another draft after 100 questions.';
const namesFrom=text=>text.split(/[\n,]/).map(s=>s.trim()).filter(Boolean);
const duplicate='That labeling exercise is already in the draft. Edit the existing question or choose different labels.';

// A multipart text answer is already a teacher-authored mapping. A reference
// essay, a numbered list or a word bank, by itself, is not. Never reuse pins
// after a new student rendering which could change the layout.
export function savedLabelRows(item,id) {
    if (!item?.diagram?.id || item.type!=='multipart' || Object.hasOwn(item,'bestOf') ||
        item.variants || !Array.isArray(item.parts) || item.parts.length<2 || item.parts.length>26) return;
    const rows=[];
    for (const p of item.parts) {
        if (p?.type!=='string' || !nameOK(p.blankanswer) || p.rubric ||
            [p.blankalt1,p.blankalt2].some(v=>v!=null && v!=='' && !nameOK(v))) return;
        const marker=id===item.diagram.id ?
            clean(p.prompt).match(/^(?:(?:label|marker|part)\s+)?([A-Z]|\d{1,3})[.:)]?\s+___$/i)?.[1] || '' : '';
        const row={...emptyRow(),name:clean(p.blankanswer),alt1:clean(p.blankalt1),alt2:clean(p.blankalt2),
            marker,matchCase:matchCapitalization(p.casesensitive),points:p.points??1};
        if (id===item.diagram.id && p.pin && position(p.pin)) {
            row.x=Number(p.pin.x);
            row.y=Number(p.pin.y);
            if (decimal(p.pin.width,60) && Number(p.pin.width)>=12) row.width=Number(p.pin.width);
        }
        rows.push(row);
    }
    return rows;
}

// Mix every word independently of the key mapping. With two labels either
// order must be possible. Preserve it once reviewed, including on reopen.
export function mixLabelTerms(names,extra,random=Math.random) {
    const words=[...names,...extra].sort();
    for (let i=words.length-1;i>0;i--) {
        const j=Math.floor(random()*(i+1));
        [words[i],words[j]]=[words[j],words[i]];
    }
    return words;
}

const fail=(error,index,field)=>({error,index,field});

// Co and CO can be different answers only when both fields grade case.
function distinct(seen,value,strict,slot) {
    const normalized=nativeAnswer(value),graded=strict?normalized:fold(normalized);
    const exact=normalized.normalize('NFKC'),folded=exact.toLowerCase();
    // A teacher may accept both µm and μm in one answer. Keep lookalikes
    // out of different pins and distractors, which have no slot number.
    if (seen.some(other=>slot!==undefined && other.slot===slot ?
        other.graded===graded :
        other.folded===folded && (!strict || !other.strict || other.exact===exact))) return false;
    seen.push({exact,folded,strict,slot,graded});
    return true;
}

function answersFor(rows) {
    const seen=[], parts=[];
    for (const [i,row] of rows.entries()) {
        const issue=(text,field='name')=>fail('Label '+(i+1)+' · '+text,i,field);
        if (!nameOK(row?.name)) return issue('Enter a name of up to 120 characters without commas.');
        const part={type:'string',prompt:'___',blankanswer:clean(row.name)};
        for (const [field,key] of [['name','blankanswer'],['alt1','blankalt1'],['alt2','blankalt2']]) {
            const value=row[field];
            if (!clean(value)) continue;
            if (!nameOK(value)) return issue('Enter one accepted name per field, up to 120 characters.',field);
            if (!distinct(seen,value,row.matchCase,i))
                return issue('This is already an answer or an alternative. For case differences, turn on Match capitalization for both labels.',field);
            part[key]=clean(value);
        }
        parts.push(part);
    }
    return {parts,seen};
}

// Allow teachers to review the actual bank while they are still placing
// labels and writing the accessible description of the student image.
function bankFor(answers,extra,order) {
    if (answers.error) return answers;
    const names=answers.parts.map(part=>part.blankanswer);
    const seen=[...answers.seen],distractors=new Set();
    if (typeof extra!=='string' || extra.length>400) return fail('Use a shorter list of distractors.');
    const more=namesFrom(extra);
    for (const word of more) {
        if (!nameOK(word)) return fail('Enter each distractor separately, up to 120 characters.');
        if (!distinct(seen,word,true) || distractors.has(compare(word)))
            return fail('A distractor repeats a label, another distractor or an accepted name.');
        distractors.add(compare(word));
    }
    const terms=[...names,...more];
    if (terms.join(', ').length>400) return fail('Keep the word bank within 400 characters, or use typed answers only.');
    // Only a permutation of the reviewed, public words can be reused.
    const useOrder=Array.isArray(order) && order.length===terms.length &&
        new Set(order).size===terms.length && terms.every(word=>order.includes(word));
    return {order:useOrder?order:mixLabelTerms(names,more)};
}

function labelParts(rows) {
    if (!Array.isArray(rows) || rows.length<2 || rows.length>26) return fail('Use 2 to 26 labels.');
    const answers=answersFor(rows);
    if (answers.error) return answers;
    const {parts}=answers;
    const positions=new Set(), printed=new Set();
    let cents=0;
    for (const [i,row] of rows.entries()) {
        const part=parts[i];
        const issue=(text,field)=>fail('Label '+(i+1)+' · '+text,i,field);
        if (row.matchCase) part.casesensitive='1';
        const marker=clean(row.marker);
        if (marker) {
            if (!/^(?:[A-Za-z]|\d{1,3})$/.test(marker)) return issue('Use a printed letter or a number from 0 to 999.','marker');
            if (printed.has(compare(marker))) return issue('This printed marker is already in use.','marker');
            printed.add(compare(marker));
            part.prompt=marker+' ___';
        }
        if (!decimal(row.points,9998) || Number(row.points)<=0) return issue('Use positive points with up to two decimal places.','points');
        part.points=Number(row.points);
        cents+=Math.round(part.points*100);
        if (!position(row)) return issue('Tap the image or set left and top percentages from 0 to 100.',decimal(row.x,100)?'y':'x');
        const x=Number(row.x),y=Number(row.y),pair=x+','+y;
        if (positions.has(pair)) return issue('Two pins share this position. Move one to a different location.','x');
        positions.add(pair);
        part.pin={x,y};
        if (row.width!==undefined && decimal(row.width,60) && Number(row.width)>=12) part.pin.width=Number(row.width);
    }
    if (cents%100 || cents<100 || cents>999800) return fail('Adjust points to a whole-number total from 1 to 9998.');
    return {...answers,cents,printed};
}

// Optional descriptions are ordinary student-facing question text. They
// travel through earlier book readers and printable assignments as written.
// Only the exact generated suffix is editable by marker. Keep any freeform
// instructions, including multiline prose or an unfamiliar block, intact.
const notesHeading='\n\nPrinted marker descriptions\n';
function withMarkerNotes(prompt,rows) {
    const lines=[];
    for (const [index,row] of rows.entries()) {
        if (row.markerNote!=null && typeof row.markerNote!=='string')
            return fail('Label '+(index+1)+' · Enter a text description.',index,'markerNote');
        const note=row.markerNote?.trim();
        if (!note) continue;
        const marker=clean(row.marker);
        if (!marker) return fail('Label '+(index+1)+' · Add the printed marker under Alternatives and printed marker, or remove its description.',
            index,'marker');
        if (!validText(note,2000) || /[\r\n\u2028\u2029]/u.test(row.markerNote))
            return fail('Label '+(index+1)+' · Describe the position on one line.',index,'markerNote');
        lines.push({index:row.noteOrder??(26+index),line:'Marker '+marker+' — '+note});
    }
    if (!lines.length) return {prompt};
    // A host can reorder the questions without changing the printed legend.
    lines.sort((a,b)=>a.index-b.index);
    const combined=prompt.trim()+notesHeading+lines.map(entry=>entry.line).join('\n');
    if (combined.length>2000) return fail('Keep the question and marker descriptions within 2,000 characters. Shorten the question or a description.');
    return {prompt:combined};
}

function editMarkerNotes(restored) {
    const {prompt,rows}=restored;
    const start=prompt.lastIndexOf(notesHeading);
    if (start<1) return restored;
    const found=new Map();
    for (const line of prompt.slice(start+notesHeading.length).split('\n')) {
        const match=/^Marker ([A-Za-z]|\d{1,3}) — (.+)$/u.exec(line);
        if (!match || found.has(match[1])) return restored;
        found.set(match[1],{markerNote:match[2],noteOrder:found.size});
    }
    const base=prompt.slice(0,start);
    const next=rows.map(row=>found.has(row.marker)?{...row,...found.get(row.marker)}:row);
    if (withMarkerNotes(base,next).prompt!==prompt) return restored;
    return {...restored,prompt:base,rows:next};
}

// Never copy the original title, prompt, alt, grading metadata, reference,
// drawing parameters or teacher annotations into student-facing text.
export function labelQuestion({id,prompt,alt,rows,bank=false,extra='',order}) {
    if (!safeId(id)) return fail('Choose an available student image.');
    const answers=labelParts(rows);
    if (answers.error) return answers;
    const {parts,cents,printed}=answers;
    if (!validText(prompt,2000)) return fail('Enter the question for students in up to 2,000 characters.');
    if (!validText(alt,500)) return fail('Describe the image and marker positions in up to 500 characters.');
    const notes=withMarkerNotes(prompt,rows);
    if (notes.error) return notes;
    prompt=notes.prompt;
    // Reject a copied key even if punctuation or capitalization has changed.
    const words=s=>' '+s.replace(/[^\p{L}\p{N}\p{M}]+/gu,' ').trim()+' ';
    const versions=text=>[compare(text),spelling(text)];
    const visible=[alt,prompt].flatMap(versions).map(words);
    const keys=rows.flatMap(row=>[row.name,row.alt1,row.alt2]).filter(clean).flatMap(versions);
    for (const key of keys) {
        if (printed.has(key) || visible.some(text=>text.includes(words(key))))
            return fail('Remove answer names from the question, printed markers and image description.');
    }
    const question={type:'multipart',points:cents/100,title:'Label the diagram',prompt:prompt.trim(),
        diagram:{id,alt:alt.trim()},parts};
    if (bank) {
        const prepared=bankFor(answers,extra,order);
        if (prepared.error) return prepared;
        order=prepared.order;
        question.diagram.labels=order.join(', ');
    }
    return {question,order:bank?order:undefined};
}

function duplicateCopy(questions,next) {
    const signature=q=>q.parts.map(p=>[matchCapitalization(p?.casesensitive)?nativeText(p.blankanswer):compare(p?.blankanswer),
        Number(p?.pin?.x),Number(p?.pin?.y)])
        .sort((a,b)=>a[0].localeCompare(b[0]));
    const terms=q=>JSON.stringify(namesFrom(clean(q.diagram.labels)).map(compare).sort());
    const key=JSON.stringify(signature(next));
    return questions.some(q=>q?.diagram?.id===next.diagram.id && q.type==='multipart' &&
        Array.isArray(q.parts) && q.parts.length===next.parts.length && JSON.stringify(signature(q))===key &&
        compare(q.prompt)===compare(next.prompt) && terms(q)===terms(next));
}

function sameShape(a,b) {
    if (a===b) return true;
    if (!a || !b || typeof a!=='object' || typeof b!=='object' || Array.isArray(a)!==Array.isArray(b)) return false;
    const keys=Object.keys(a);
    return keys.length===Object.keys(b).length && keys.every(key=>Object.hasOwn(b,key) && sameShape(a[key],b[key]));
}

function savedExercise(item) {
    const id=item?.diagram?.id;
    if (!safeId(id)) return;
    const rows=savedLabelRows(item,id);
    if (!rows) return;
    const bank=Object.hasOwn(item.diagram,'labels');
    if (bank && typeof item.diagram.labels!=='string') return;
    const order=bank?namesFrom(item.diagram.labels):undefined;
    const extra=(order||[]).filter(word=>!rows.some(row=>row.name===word)).join('\n');
    const restored={id,rows,bank,order,extra,prompt:item.prompt,alt:item.diagram.alt};
    if (sameShape(labelQuestion(restored).question,item)) return editMarkerNotes(restored);
}

export function validateLabelActivity(item) {
    return !!savedExercise(item);
}

// Book editor hook. The host owns the image bytes and saves the reviewed
// question. It supplies no worksheet, draft, approval state or server access.
export function openLabelActivity({root,node,button,field,id,src,saved,drawingRows,apply,active=()=>true,close=()=>{}}) {
    if (!safeId(id) || typeof src!=='string' || !src) throw Error('Check the student image.');
    const previous=saved==null?null:savedExercise(saved);
    if (saved!=null && (!previous || previous.id!==id)) throw Error('Check the saved label positions and student image.');
    // A freshly rendered diagram can suggest markers in the private editor.
    // These are new, unreviewed answers. Never replace a saved exercise or
    // import instructions, approval, a visible bank or a grading policy.
    let existing;
    if (!previous && Array.isArray(drawingRows) && drawingRows.length>=2 && drawingRows.length<=26) {
        const rows=drawingRows.map(row=>({...emptyRow(),name:clean(row?.name),alt1:clean(row?.alt1),
            alt2:clean(row?.alt2),marker:clean(row?.marker),x:row?.x,y:row?.y}));
        if (rows.every(row=>row.marker) && !labelParts(rows).error) existing=rows;
    }
    return labelEditor({root,node,button,field,id,src,previous,existing,apply,current:active,onClose:close});
}

export function offerLabelActivity({root,node,button,field,item,card,actions,active,state,byId,message,
        imageUrl,append,studentImage}) {
    if (!item?.diagram?.id) return;
    const launch=button('Make a diagram labeling copy…',actions,start);
    launch.disabled=!!state.draft.published;
    launch.setAttribute('aria-haspopup','dialog');
    let pending,request=0;
    function start() {
        if (pending?.open) return;
        const draft=state.draft;
        const index=draft.questions.indexOf(item),image=item.diagram;
        const before=JSON.stringify(item),token=++request;
        const current=()=>active() && token===request && card.isConnected && draft===state.draft &&
            !draft.published && index>=0 && draft.questions[index]===item && image===item.diagram &&
            before===JSON.stringify(item);
        if (!current()) return message(stale,true);
        if (draft.questions.length>=100) return message(enough,true);
        studentImage((id,params,source)=>{
            if (pending?.open) return;
            // A different image must come with the student render's settings.
            // Leave the actual PNG and hidden-answer checks to the compiler.
            if (!current() || !safeId(id)) return message(stale,true);
            const rendered=/^studio-[a-f0-9]{64}$/.test(id);
            if (id!==image.id && (!rendered || !params)) return message(stale,true);
            if (params!=null && (typeof params!=='object' || !safeId(source) || source!==(image.source || image.id) ||
                (!rendered && id!==source && id!=='starter-'+source))) return message(stale,true);
            const settings=params==null?null:{source,params:structuredClone(params)};
            const existing=savedLabelRows(item,id);
            const blocked=q=>draft.questions.length>=100?enough:duplicateCopy(draft.questions,q)?duplicate:'';
            pending=labelEditor({root,node,button,field,id,src:imageUrl(id),current,existing,card,blocked,
                onClose:submitted=>{if (!submitted && launch.isConnected) launch.focus({preventScroll:true});},
                apply:question=>{
                    if (!current()) return stale;
                    // The new question owns its description, word bank and key.
                    if (id===image.id && image.pdfDrawing && image.originalCrop) {
                        question.diagram.pdfDrawing=structuredClone(image.pdfDrawing);
                        question.diagram.originalCrop=structuredClone(image.originalCrop);
                    } else if (settings) Object.assign(question.diagram,settings);
                    if (item.worksheetImport) {
                        question.worksheetImport=true;
                        question.approved=false;
                        question.sourceWarning='Check the student image, each answer position and the new key against the original.';
                        if (typeof item.sourceLabel==='string' && item.sourceLabel.trim())
                            question.sourceLabel=Array.from(item.sourceLabel.trim()).slice(0,254).join('');
                        if (Number.isSafeInteger(item.sourcePage) && item.sourcePage>0) question.sourcePage=item.sourcePage;
                    }
                    const next={...draft,questions:[...draft.questions,question]};
                    if (!fitsDraft(next,state.draftRev))
                        return 'This would exceed the draft size limit. Make room or choose fewer labels.';
                    append(question);
                    const added=byId('draft-questions').lastElementChild;
                    added?.querySelector('[data-review-field="prompt"]')?.focus({preventScroll:true});
                    added?.scrollIntoView({block:'start'});
                    message('Added a separate labeling question. Preview the fields and check the original for duplicate credit or answer clues.');
                }});
        });
    }
    return launch;
}

function labelEditor({root,node,button,field,id,src,current,apply,onClose,existing,card,previous:restored,blocked=()=>''}) {
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-redraw studio-label-activity';
    dialog.setAttribute('aria-label','Label this diagram');
    for (const type of ['input','change']) dialog.addEventListener(type,e=>e.stopPropagation());
    const group=(parent,cls)=>{
        const el=node('div',null,parent);
        el.className=cls;
        return el;
    };
    const heading=group(dialog,'studio-section-heading');
    const title=node('h2','Label this diagram',heading);
    title.tabIndex=-1;
    title.autofocus=true;
    button('Cancel',heading,()=>dialog.close());
    node('p',card?'Create a separate graded question. The original stays in the draft. Type each name and tap its position on the student image.':
        'Type a name and tap its position. Changes apply to this exercise only.',dialog);
    const initial=group(dialog,'sla-nav');
    let rows=restored?.rows || [emptyRow(),emptyRow()],selected=0,loaded=false,submitted=false;
    let order=restored?.order,confirmed,drag,zoom=1,grouped,markers=[],proposed;
    const past=[],future=[];
    const useSaved=existing?button('Use '+existing.length+(card?' saved answers':' drawing labels'),initial,()=>{
        if (!untouched()) return;
        remember();
        rows=structuredClone(existing);
        selected=Math.max(0,rows.findIndex(row=>!position(row)));
        redraw();
        focusBoard();
    }):null;
    if (existing && !card) {
        node('small','These names and pins come from the student drawing and its key. Check each pin and accepted spelling. Each label starts at 1 point. You can move it, remove it or change its points.',dialog);
    } else if (existing) {
        const count=existing.filter(position).length;
        const info=count?count+' saved position'+(count===1?'':'s')+' on this same image.':
            'Place every label on this student image.';
        node('small','Reuse the text answers, alternatives and points as a starting key. '+info+
            ' Review it before adding the exercise.',dialog);
    }
    const bulk=node('details',null,dialog);
    node('summary','Paste a list of names',bulk);
    node('p','Enter the correct names, one per line or separated by commas. Place each one on the image yourself.',bulk);
    const paste=field(bulk,'Names to place','',null,{rows:3});
    const pasteNote=node('div',null,bulk);
    pasteNote.setAttribute('role','status');
    const pasteActions=group(bulk,'sla-nav');
    const fill=button('Use these names',pasteActions,()=>{
        if (fill.disabled) return;
        const words=namesFrom(paste.value);
        remember();
        if (untouched()) rows=[];
        selected=rows.length;
        rows.push(...words.map(name=>({...emptyRow(),name})));
        paste.value='';
        bulk.open=false;
        redraw();
        focusBoard();
    });
    button('Discard paste',pasteActions,()=>{paste.value='';bulk.open=false;update();});
    const grid=group(dialog,'sla-grid');
    const view=group(grid,'sla-image');
    const toolbar=group(view,'sla-nav');
    const magnify=button('Zoom in',toolbar,()=>scale(zoom+1));
    const zoomPins=button('Zoom to pins',toolbar,()=>{
        scale(detailZoom);
        focusBoard();
    });
    const fit=button('Fit image',toolbar,()=>scale(1));
    const undo=button('Undo',toolbar,()=>travel(past,future));
    const redo=button('Redo',toolbar,()=>travel(future,past));
    const printedIds=()=>rows.map(row=>clean(row.marker));
    const unplacedSet=()=>rows.every(row=>row.x==='' && row.y==='') && canMatchNumbers(printedIds());
    const suggest=button('Suggest pins from printed numbers',toolbar,()=>{
        if (!loaded || drag || !unplacedSet() || !current() || !dialog.open) return;
        // Only the public marker numbers and the displayed image enter the
        // matcher. A partial scan never replaces the teacher's positions.
        const pins=numberedPins(image,printedIds());
        if (!pins) {
            scanNote.textContent='Could not match every number clearly. Tap the image to place each label.';
            return;
        }
        remember();
        rows.forEach((row,i)=>Object.assign(row,pins[i]));
        redraw();
        scanNote.textContent='Suggested '+rows.length+' pins. Compare each one with the printed number. Check for repeated or rotated numbers, especially 6 and 9. Move any pin or use Undo.';
        focusBoard();
    });
    let original=false;
    const compareImage=button('Hide pins',toolbar,()=>{
        if (drag) return;
        original=!original;
        update();
    });
    const scanNote=node('p',null,view);
    scanNote.setAttribute('role','status');
    const denseNote=node('p',null,view);
    denseNote.className='sla-close-hint';
    const viewport=group(view,'sla-scroll');
    viewport.setAttribute('role','region');
    viewport.setAttribute('aria-label','Student image and label positions');
    viewport.tabIndex=0;
    const board=group(viewport,'sla-board');
    const image=node('img',null,board);
    image.alt='Student copy to check before assigning';
    image.draggable=false;
    const progress=node('p',null,view);
    progress.setAttribute('role','status');
    const hint=node('small','Tap empty space to place a label. Drag a pin or use arrow keys to move it 1%. Hold Shift for 5%. Zoom in for close labels.',view);
    const pane=group(grid,'sla-editor');
    const choice=field(pane,'Edit label','',null,{choices:{}});
    const nav=group(pane,'sla-nav');
    const previous=button('Previous',nav,()=>select(selected-1));
    const next=button('Next',nav,()=>select(selected+1));
    const unplaced=button('Next unplaced',nav,()=>{
        for (let i=1;i<=rows.length;i++) {
            const index=(selected+i)%rows.length;
            if (!position(rows[index])) return select(index);
        }
    });
    const controls={};
    const answers=group(pane,'sla-fields');
    const name=controls.name=field(answers,'Correct name','',null);
    name.maxLength=120;
    name.autocomplete='off';
    controls.points=field(answers,'Points for this label',1,null,{type:'number',min:.01,step:.01});
    const details=node('details',null,pane);
    node('summary','Alternatives and printed marker',details);
    for (const key of ['alt1','alt2']) {
        controls[key]=field(details,'Also accept '+key.at(-1),'',null);
        controls[key].maxLength=120;
    }
    controls.matchCase=field(details,'Match capitalization',false,null,{type:'checkbox'});
    controls.marker=field(details,'Printed marker (optional)','',null);
    controls.marker.maxLength=3;
    node('small','Use a letter or number already printed on the image. Alternative answers are private.',details);
    const notePanel=node('details',null,pane);
    node('summary','Describe this marker for students (optional)',notePanel);
    controls.markerNote=field(notePanel,'Position description','',null);
    controls.markerNote.maxLength=2000;
    node('small','Describe what the pointer touches without naming the answer. Use the printed letter or number above. This text appears in the question and describes the matching answer field to screen readers.',notePanel);
    const numeric=group(pane,'sla-fields');
    controls.x=field(numeric,'Left (%)','',null,{type:'number',max:100,step:.01});
    controls.y=field(numeric,'Top (%)','',null,{type:'number',max:100,step:.01});
    const positionActions=group(pane,'sla-nav');
    const center=button('Place at center',positionActions,()=>{
        if (!loaded) return;
        place(selected,50,50);
        focusBoard();
    });
    const add=button('Add label',positionActions,()=>{
        if (rows.length>=26) return;
        remember();
        selected=rows.push(emptyRow())-1;
        redraw();
        name.focus();
    });
    const remove=button('Remove label',positionActions,()=>{
        if (rows.length<=2) return;
        remember();
        rows.splice(selected,1);
        selected=Math.min(selected,rows.length-1);
        redraw();
        choice.focus();
    });
    const review=node('details',null,dialog);
    const overview=node('summary',null,review);
    const list=node('ol',null,review);
    const bank=field(dialog,'Offer a draggable word bank to students',false,null,{type:'checkbox'});
    const bankPanel=group(dialog,'sla-bank');
    node('small','The bank shows each correct name plus any distractors in mixed order. Students can also type. The key and accepted alternatives stay private.',bankPanel);
    const extra=field(bankPanel,'Distractors (optional)','',null,{rows:2});
    extra.placeholder='One per line or separated by commas';
    const shuffle=button('Mix again',bankPanel,()=>{
        if (!order || shuffle.disabled) return;
        remember();
        const next=mixLabelTerms(order,[]);
        if (next.every((name,i)=>name===order[i])) next.push(next.shift());
        order=next;
        edited();
    });
    const terms=group(bankPanel,'sla-terms');
    terms.setAttribute('role','group');
    terms.setAttribute('aria-label','Word bank for students');
    node('h3','Student instructions',dialog);
    const prompt=field(dialog,'Question for students','Name each numbered part of the diagram.',null,{rows:2});
    prompt.maxLength=2000;
    const alt=field(dialog,'Image description for students','',null,{rows:2});
    alt.maxLength=500;
    node('small','Describe the diagram and how the markers are arranged. Keep the answer names out of both fields.',dialog);
    const check=field(dialog,'I checked each pin, the names and points, and the student image and text for answer clues.',
        false,null,{type:'checkbox'});
    const status=node('p',null,dialog);
    status.setAttribute('role','status');
    status.tabIndex=-1;
    let issue;
    const repair=button('Review label',dialog,()=>{
        if (!issue) return;
        const {index,field}=issue;
        select(index);
        if (details.contains(controls[field])) details.open=true;
        if (notePanel.contains(controls[field])) notePanel.open=true;
        controls[field].focus();
    });
    const submit=button(card?'Add labeling question':'Save label exercise',dialog,save);
    submit.className='studio-primary';
    if (restored) {
        alt.value=restored.alt;
        prompt.value=restored.prompt;
        bank.checked=restored.bank;
        extra.value=restored.extra;
    }
    const initialPrompt=prompt.value;
    const snapshot=()=>({rows:structuredClone(rows),selected,order:order?.slice()});
    const untouched=()=>rows.length===2 && rows.every(row=>JSON.stringify(row)===JSON.stringify(emptyRow()));
    function remember(key=null) {
        if (grouped!==key || !key) {
            past.push(snapshot());
            if (past.length>60) past.shift();
        }
        grouped=key;
        future.length=0;
    }
    function travel(from,to) {
        if (!from.length || drag) return;
        to.push(snapshot());
        ({rows,selected,order}=from.pop());
        grouped=null;
        redraw();
    }
    // Large drag targets can hide a whole column of labels on a phone.
    // Fit the paper first. In the overview a tap only enlarges that area.
    // For positions too close even at maximum zoom, keep the selected pin
    // draggable and offer every label in the adjacent chooser.
    let crowded=false,detailZoom=1;
    function overlaps(width,height) {
        const positions=[];
        const center=(percent,length)=>Math.max(22,Math.min(length-22,percent*length/100));
        for (const row of rows) {
            if (!position(row)) continue;
            const x=center(row.x,width),y=center(row.y,height);
            if (positions.some(p=>Math.abs(p.x-x)<46 && Math.abs(p.y-y)<46)) return true;
            positions.push({x,y});
        }
        return false;
    }
    function spacing() {
        if (drag || !dialog.open) return;
        const w=board.clientWidth,h=board.clientHeight;
        crowded=loaded && !original && w>0 && h>0 && overlaps(w,h);
        detailZoom=zoom;
        while (crowded && detailZoom<8 && overlaps(w*detailZoom/zoom,h*detailZoom/zoom)) detailZoom++;
        board.classList.toggle('sla-compact',crowded);
        board.classList.toggle('sla-overview',detailZoom>zoom);
        zoomPins.hidden=detailZoom<=zoom;
        denseNote.hidden=!crowded;
        denseNote.textContent=!crowded?'':detailZoom>zoom?
            'Dots show nearby pins. Tap an area to zoom in. Then place or move a pin.':
            'These pins are very close. Choose a label below to move just that pin.';
        hint.hidden=crowded || original;
    }
    function scale(factor,at) {
        if (!loaded || drag || factor<1 || factor>8) return;
        const row=rows[selected];
        const x=at?at[0]:position(row)?row.x/100:(viewport.scrollLeft+viewport.clientWidth/2)/board.clientWidth;
        const y=at?at[1]:position(row)?row.y/100:(viewport.scrollTop+viewport.clientHeight/2)/board.clientHeight;
        zoom=factor;
        board.style.width=100*zoom+'%';
        viewport.scrollLeft=x*board.clientWidth-viewport.clientWidth/2;
        viewport.scrollTop=y*board.clientHeight-viewport.clientHeight/2;
        magnify.textContent=zoom===8?'Zoomed 8×':zoom===1?'Zoom in':'Zoom in to '+(zoom+1)+'×';
        magnify.disabled=zoom===8;
        fit.disabled=zoom===1;
        spacing();
    }
    function focusBoard() {
        const pin=markers[selected];
        const target=pin && !pin.hidden?pin:viewport;
        target.focus({preventScroll:true});
        target.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    function select(index,reveal=true) {
        if (index<0 || index>=rows.length) return;
        grouped=null;
        selected=index;
        loadFields();
        update();
        if (reveal && position(rows[selected]))
            markers[selected].scrollIntoView({block:'nearest',inline:'nearest'});
    }
    function loadFields() {
        const row=rows[selected];
        for (const [key,input] of Object.entries(controls)) {
            if (input.type==='checkbox') input.checked=!!row[key];
            else input.value=row[key]??'';
        }
    }
    function place(i,x,y,advance=false) {
        const row=rows[i];
        const missing=!position(row);
        if (Number(row.x)===x && Number(row.y)===y && !missing) return;
        remember();
        Object.assign(row,{x,y});
        if (advance && missing && nameOK(row.name)) {
            const target=rows.findIndex(candidate=>!position(candidate));
            if (target>=0) selected=target;
        }
        loadFields();
        edited();
    }
    function locate(el,x,y) {
        // Keep the whole 44 px target reachable at all four image edges.
        el.style.left='clamp(22px,'+x+'%,calc(100% - 22px))';
        el.style.top='clamp(22px,'+y+'%,calc(100% - 22px))';
        el.nextElementSibling.style.left='clamp(6px,'+x+'%,calc(100% - 6px))';
        el.nextElementSibling.style.top='clamp(6px,'+y+'%,calc(100% - 6px))';
    }

    const pct=n=>Math.max(0,Math.min(100,Math.round(n*100)/100));
    const arrows={ArrowUp:[0,-1],ArrowDown:[0,1],ArrowLeft:[-1,0],ArrowRight:[1,0]};
    function marker(row,i) {
        const mark=button(String(i+1),board,()=>{
            select(i,false);
            if (detailZoom>zoom) scale(detailZoom);
        });
        mark.className='sla-pin';
        const dot=node('span',null,board);
        dot.className='sla-dot';
        dot.setAttribute('aria-hidden','true');
        mark.setAttribute('aria-label','Move label '+(i+1));
        mark.onkeydown=e=>{
            if (e.ctrlKey || e.altKey || e.metaKey || !Object.hasOwn(arrows,e.key) || drag) return;
            e.preventDefault();
            select(i,false);
            const [dx,dy]=arrows[e.key],step=e.shiftKey?5:1;
            place(i,pct(Number(row.x)+step*dx),pct(Number(row.y)+step*dy));
            mark.scrollIntoView({block:'nearest',inline:'nearest'});
        };
        mark.onpointerdown=e=>{
            if (!loaded || drag || !e.isPrimary || e.button!==0 || detailZoom>zoom) return;
            e.preventDefault();
            mark.setPointerCapture(e.pointerId);
            mark.focus({preventScroll:true});
            select(i,false);
            const bounds=board.getBoundingClientRect();
            if (!bounds.width || !bounds.height) return;
            drag={id:e.pointerId};
            const point=ev=>{
                const dx=ev.clientX-e.clientX,dy=ev.clientY-e.clientY;
                if (Math.hypot(dx,dy)<(e.pointerType==='touch'?5:2)) return;
                return [pct(Number(row.x)+dx*100/bounds.width),pct(Number(row.y)+dy*100/bounds.height)];
            };
            mark.onpointermove=ev=>{
                if (drag?.id!==ev.pointerId) return;
                locate(mark,...(point(ev)||[row.x,row.y]));
            };
            mark.onpointerup=mark.onpointercancel=mark.onlostpointercapture=ev=>{
                if (drag?.id!==ev.pointerId) return;
                drag=null;
                mark.onpointermove=mark.onpointercancel=mark.onlostpointercapture=mark.onpointerup=null;
                const at=ev.type==='pointerup' && point(ev);
                if (at) place(i,...at);
                else locate(mark,row.x,row.y);
            };
        };
        return mark;
    }
    // A click produced by releasing a drag outside the marker is not a
    // request to place the label again on the image.
    let startedOnMarker=false;
    board.addEventListener('pointerdown',e=>{
        if (e.isPrimary) startedOnMarker=!!e.target.closest('button');
    },true);
    board.onclick=e=>{
        if (startedOnMarker && e.detail) return;
        if (!loaded || drag || original || (e.target!==image && e.target!==board)) return;
        const box=board.getBoundingClientRect();
        if (!box.width || !box.height) return;
        const x=(e.clientX-box.left)/box.width,y=(e.clientY-box.top)/box.height;
        if (detailZoom>zoom) {
            scale(detailZoom,[x,y]);
            viewport.focus({preventScroll:true});
            return;
        }
        place(selected,pct(x*100),pct(y*100),true);
    };
    function redraw() {
        markers.forEach(mark=>{mark.nextElementSibling.remove(); mark.remove();});
        markers=rows.map(marker);
        choice.replaceChildren(...rows.map((_,i)=>new Option('',String(i))));
        loadFields();
        edited();
    }
    function edited() {
        confirmed=null;
        check.checked=false;
        original=false;
        scanNote.textContent='';
        update();
    }
    function checkBulk() {
        const pending=paste.value.trim();
        const words=namesFrom(paste.value);
        const initial=untouched()?[]:rows;
        const keys=new Set(initial.flatMap(row=>[row.name,row.alt1,row.alt2]).filter(Boolean).map(compare));
        let reason='';
        if (initial.length+words.length>26 || initial.length+words.length<2) reason='Use 2 to 26 names in total.';
        else for (const value of words) {
            if (!nameOK(value)) {reason='Use a name of up to 120 characters on each line.';break;}
            if (keys.has(compare(value))) {reason='Remove repeated names. Add case-sensitive labels individually.';break;}
            keys.add(compare(value));
        }
        fill.disabled=!pending || !words.length || !!reason;
        pasteNote.textContent=pending?reason || words.length+' names to place.':'';
        return !!pending;
    }
    function update() {
        const placed=rows.filter(position).length;
        suggest.hidden=!unplacedSet();
        suggest.disabled=!loaded || !!paste.value.trim();
        compareImage.hidden=!placed;
        compareImage.textContent=original?'Show pins':'Hide pins';
        const total=rows.reduce((sum,row)=>sum+(decimal(row.points,9998)?Math.round(row.points*100):0),0);
        const guiding=clean(rows[selected].name);
        progress.textContent=loaded?'Label '+(selected+1)+' of '+rows.length+(guiding?' · '+guiding:'')+
            ' · '+placed+' placed · '+total/100+' points':
            'Loading the image…';
        overview.textContent='Review all '+rows.length+' labels and points';
        list.replaceChildren();
        rows.forEach((row,i)=>{
            const mark=markers[i],placed=position(row);
            mark.hidden=original || !loaded || !placed;
            if (placed) locate(mark,row.x,row.y);
            mark.setAttribute('aria-pressed',String(i===selected));
            mark.setAttribute('aria-description',clean(row.name)+(placed?' · '+row.x+'% left, '+row.y+'% top.':'')+
                ' Arrow keys move the pin.');
            const label=clean(row.name)||'Name needed';
            const printed=clean(row.marker);
            choice.options[i].textContent=(i+1)+' · '+label+(printed?' · printed '+printed:'')+(placed?'':' · unplaced');
            const entry=node('li',null,list);
            button(label+' · '+(row.points||'?')+' pts · '+(placed?row.x+'%, '+row.y+'%':'unplaced'),entry,()=>{
                select(i);
                name.focus();
            });
        });
        spacing();
        choice.value=String(selected);
        if (useSaved) useSaved.disabled=!untouched() || !!paste.value.trim();
        undo.disabled=!past.length;
        redo.disabled=!future.length;
        previous.disabled=selected===0;
        next.disabled=selected===rows.length-1;
        unplaced.disabled=placed===rows.length;
        remove.disabled=rows.length===2;
        add.disabled=rows.length>=26;
        center.disabled=!loaded;
        fit.disabled=!loaded || zoom===1;
        magnify.disabled=!loaded || zoom===4;
        bankPanel.hidden=!bank.checked;
        const pendingPaste=checkBulk();
        // A textarea normalizes CRLF. Preserve an untouched question when
        // changing only its markers, descriptions or grading settings.
        const question=restored && prompt.value===initialPrompt?restored.prompt:prompt.value;
        const result=labelQuestion({id,prompt:question,alt:alt.value,rows,bank:bank.checked,
            extra:extra.value,order});
        proposed=result.question;
        const preview=bank.checked && !result.order?bankFor(answersFor(rows),extra.value,order):result;
        if (preview.order) order=preview.order;
        terms.replaceChildren();
        shuffle.disabled=!preview.order;
        if (bank.checked && preview.error) node('small',preview.error,terms);
        for (const word of preview.order || []) node('span',word,terms);
        const error=!current()?stale:
            !loaded?(image.complete?'Check that the student image loads before adding the question.':'Waiting for the student image.'):
            pendingPaste?'Apply the pasted names or discard the paste.':result.error ||
            blocked(proposed);
        issue=error===result.error && result.field?result:null;
        repair.hidden=!issue;
        if (issue) repair.textContent='Review label '+(issue.index+1);
        check.disabled=!!error;
        submit.disabled=submitted || !!error || !check.checked || confirmed!==JSON.stringify(proposed);
        status.textContent=error || (check.checked?'Ready to add '+rows.length+' labels for '+proposed.points+' points.':
            'Review the image, names and points, then confirm the new exercise.');
    }
    function save() {
        if (!dialog.open || submitted || drag) return;
        update();
        if (submit.disabled) return status.focus();
        submitted=submit.disabled=true;
        const result=apply(structuredClone(proposed));
        if (result===false || typeof result==='string') {
            submitted=submit.disabled=false;
            status.textContent=result || 'The exercise could not be saved. Check the current image.';
            return status.focus();
        }
        dialog.close();
    }
    choice.onchange=()=>select(Number(choice.value));
    for (const [key,input] of Object.entries(controls)) {
        input.addEventListener(input.type==='checkbox'?'change':'input',()=>{
            remember(input);
            rows[selected][key]=input.type==='checkbox'?input.checked:input.value;
            edited();
        });
        input.onblur=()=>{grouped=null;};
    }
    paste.oninput=extra.oninput=prompt.oninput=alt.oninput=bank.onchange=edited;
    check.onchange=()=>{
        confirmed=check.checked?JSON.stringify(proposed):null;
        update();
    };
    const close=()=>dialog.close();
    const observer=new ResizeObserver(spacing);
    observer.observe(board);
    card?.addEventListener('studio-remove',close);
    dialog.onclose=()=>{
        observer.disconnect();
        card?.removeEventListener('studio-remove',close);
        image.onload=image.onerror=null;
        dialog.remove();
        onClose(submitted);
    };
    image.onload=()=>{
        loaded=image.naturalWidth>0 && image.naturalHeight>0;
        update();
    };
    image.onerror=()=>{loaded=false;edited();};
    image.src=src;
    dialog.showModal();
    redraw();
    // Include unfinished text and the teacher's word-bank ordering, but
    // leave navigation, zoom and the current selection out of the comparison.
    const signature=()=>JSON.stringify([rows,paste.value,bank.checked,bank.checked?order:null,
        extra.value,prompt.value,alt.value]);
    const initialSignature=signature();
    protectDialogChanges(dialog,()=>signature()!==initialSignature,status);
    return dialog;
}
