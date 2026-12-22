import {guidedFlower,matchesFlowerLabels,rawCrop} from './stemstudio-flower-sheet.js?v=1';

export const missingLabelAnswer=value=>/^(?:\[blank\]|_+|\?+)?$/i.test(value.trim());

// A parenthesis is literal in a native string answer. The two names
// may be synonyms, or the second may just qualify the first. Only the
// teacher can decide which names stand on their own.
function labelNames(text) {
    if (typeof text!=='string' || text.length>120) return [];
    const match=text.trim().match(/^(\p{L}[\p{L}\p{M} ’'-]*\p{L}) +\((\p{L}[\p{L}\p{M} ’'-]*\p{L})\)$/u);
    if (!match || /^(?:[ivxlcdm]+|aq)$/i.test(match[2]) ||
        /\b(?:and|or|either|unknown|none|except|only|not)\b/i.test(text)) return [];
    return match.slice(1);
}

export const shortLabelName=text=>labelNames(text)[0];

// A checked option belongs to one exact answer and its two alternate
// slots in this dialog. Never write into the draft until the teacher applies.
export function labelSpellingChoice({host,position,node,answer,alternates,exact=()=>false,changed}) {
    const box=node('div',null,host);
    box.style.cssText='grid-column:1/-1;min-width:0;overflow-wrap:anywhere';
    let snapshot,extra;
    function refresh(reset=false) {
        const values=alternates();
        const current=JSON.stringify([answer.value,...values,exact()]);
        if (current===snapshot && !reset) return;
        snapshot=current;
        extra=undefined;
        box.replaceChildren();
        box.hidden=!/[()]/.test(answer.value);
        if (box.hidden) return;
        const names=labelNames(answer.value);
        const slots=values.flatMap((v,i)=>v?.trim()?[]:['blankalt'+(i+1)]);
        const form=v=>{
            const text=v.normalize().trim().replace(/\s+/g,' ');
            return exact()?text:text.toLowerCase();
        };
        const note=node('small','The scorer treats the parentheses as part of the answer. Select only names that identify this part on their own.',box);
        if (!names.length) return;
        const seen=new Set(values.filter(Boolean).map(form));
        const candidates=[];
        for (const name of names) {
            if (seen.has(form(name))) {
                if (values.some(v=>v && form(v)===form(name))) node('small','“'+name+'” is already an alternate spelling.',box);
                continue;
            }
            seen.add(form(name));
            candidates.push(name);
        }
        if (!slots.length) {
            node('small','Both alternate spellings are in use.',box);
            return;
        }
        if (slots.length<candidates.length) node('small','One alternate spelling is available. Choose up to one name.',box);
        const choices=candidates.map(name=>{
            const label=node('label',null,box);
            label.className='studio-inline';
            label.style.minHeight='44px';
            const choice=node('input',null,label);
            choice.type='checkbox';
            choice.style.cssText='width:auto;min-height:0;flex:none';
            choice.setAttribute('aria-description',note.textContent);
            node('span','Also accept “'+name+'” for label '+position,label);
            choice.onchange=()=>{
                if (!box.contains(choice)) return;
                const selected=candidates.filter((_,i)=>choices[i].checked);
                for (const input of choices) input.disabled=!input.checked && selected.length>=slots.length;
                extra=selected.length?Object.fromEntries(selected.map((value,i)=>[slots[i],value])):undefined;
                changed();
            };
            return choice;
        });
    }
    refresh();
    return {reset:()=>refresh(true),value:()=>{ refresh(); return extra; }};
}

// Parse only teacher-supplied keys with explicit positions. Never use the
// order of a word bank, a table or the lines on the clipboard as evidence.
export function readLabelKey(text,positions) {
    const answers=new Map();
    for (const [i,line] of text.split(/\r\n?|\n/).entries()) {
        if (!line.trim()) continue;
        const match=line.trim().match(/^(?:\(([A-Z]|[1-9]\d{0,2})\) *|([A-Z]|[1-9]\d{0,2}) *(?:[.):–—-]|\t) *)(.+)$/);
        if (!match) throw Error('Line '+(i+1)+' needs a position and one answer.');
        const label=match[1]||match[2];
        const answer=match[3].trim();
        if (!positions.includes(label)) throw Error('Position '+label+' is not in this diagram.');
        if (answers.has(label)) throw Error('Position '+label+' appears twice.');
        if (missingLabelAnswer(answer) || answer.length>120 || /\bor\b|[\t|<>]/i.test(answer) ||
            /(?:^|\s)\d{1,2}[.):]\s|\s[A-Z][.):]\s/.test(answer))
            throw Error('Use one short answer for '+label+'. Add alternatives after applying.');
        answers.set(label,answer);
    }
    const missing=positions.filter(label=>!answers.has(label));
    if (missing.length) throw Error('Missing positions · '+missing.join(', '));
    return positions.map(label=>answers.get(label));
}

export function labelKeyTools({host,fields,points,node,button,validate}) {
    const positions=fields.map(f=>f.position);
    const summary=node('p',null,host);
    const tools=node('div',null,host);
    tools.className='studio-actions';
    let previous;
    const status=node('p',null,host);
    status.setAttribute('role','status');
    function snapshot() {
        previous=fields.map(f=>[f.answer.value,f.weight.value]);
        undo.disabled=false;
    }
    function refresh() {
        const missing=fields.filter(f=>missingLabelAnswer(f.answer.value)).map(f=>f.position);
        summary.textContent=(fields.length-missing.length)+' of '+fields.length+' labels filled'+
            (missing.length && missing.length<fields.length?' · Missing '+missing.join(', '):'');
        validate();
    }
    function edited() {
        // Do not silently undo subsequent manual changes.
        previous=null;
        undo.disabled=true;
        status.textContent='';
        refresh();
    }
    button('Divide points evenly',tools,()=>{
        snapshot();
        const cents=Math.round(points*100);
        fields.forEach(({weight},i)=>{
            weight.value=(Math.floor(cents/fields.length)+(i<cents%fields.length?1:0))/100;
        });
        status.textContent='Shared '+points+' points across all labels. Any extra cents go to the first labels.';
        refresh();
    });
    const undo=button('Undo bulk edit',tools,()=>{
        if (!previous) return;
        fields.forEach(({answer,weight,spelling},i)=>{
            [answer.value,weight.value]=previous[i];
            spelling.reset();
        });
        edited();
    });
    for (const f of fields) {
        const {answer,weight,position,row,part}=f;
        f.spelling=labelSpellingChoice({host:row,position,node,answer,exact:()=>part.casesensitive==='1',
            alternates:()=>[part.blankalt1,part.blankalt2],changed:edited});
        answer.addEventListener('input',()=>{ f.spelling.reset(); edited(); });
        weight.addEventListener('input',edited);
    }
    edited();
    if (positions.some(s=>!/^(?:[1-9]\d{0,2}|[A-Z])$/.test(s))) return;
    const details=node('details',null,host);
    node('summary','Paste my answer key',details);
    node('p','Include each position once, in any order. Use one line per answer or paste two spreadsheet columns. This replaces answers only. Check them against the drawing before applying.',details);
    const text=node('textarea',null,details);
    text.setAttribute('aria-label','Teacher label key');
    text.placeholder=positions[0]+'. First answer\n'+positions[1]+'. Second answer';
    text.rows=5;
    text.style.cssText='display:block;width:100%;box-sizing:border-box;margin:.5rem 0';
    const error=node('p',null,details);
    error.setAttribute('role','alert');
    error.className='studio-error';
    text.oninput=()=>{
        error.textContent='';
        host.dataset.pending=String(Boolean(text.value.trim()));
        validate();
    };
    button('Fill label answers',details,()=>{
        let answers;
        try { answers=readLabelKey(text.value,positions); }
        catch(e) { error.textContent=e.message; return; }
        snapshot();
        fields.forEach((f,i)=>{ f.answer.value=answers[i]; f.spelling.reset(); });
        text.value='';
        text.oninput();
        details.open=false;
        status.textContent='Filled '+answers.length+' answers. Check every position before applying.';
        refresh();
        fields[0].answer.focus();
    });
    button('Discard paste',details,()=>{
        text.value='';
        text.oninput();
        details.open=false;
    });
}

// The importer can restore the printed position from the title even when
// the diagram was read out of order. Only combine a complete, contiguous
// group. Unknown fields may hold teacher settings that merging would lose.
const printedBankFields=new Set(['type','prompt','title','diagram','points','index','worksheetImport',
    'sourceLabel','sourcePage','sourceWarning','referenceKey','approved','verified','answerVerified','verification']);

// A row number or the importer's generic image name does not describe the
// shared drawing. Let the teacher describe it without guessing the subject.
export function missingLabelDescription(text) {
    return !/\p{L}/u.test(text.replace(/\b(?:worksheet|figures?|diagrams?|images?|pictures?|labels?|numbers?|numbered|markers?|through|to|and|with)\b/gi,''));
}

// A teacher still reviews subtle clues. Block direct copies of private
// answers, including when preceded by a printed number in the description.
export function copiedLabelAnswer(alt,values) {
    const normalize=text=>text.normalize().toLowerCase().replace(/\s+/g,' ').trim().replace(/[.!]+$/,'');
    const answers=new Set(values.filter(text=>typeof text==='string' && text.trim())
        .flatMap(text=>[text,...labelNames(text)].map(normalize)));
    if (answers.has(normalize(alt))) return true;
    for (const match of alt.matchAll(/(?:^|[\s#])\d{1,3}\s*(?:[.=:–—-]|\bis\b)\s*([^.,;\n]+)/gi)) {
        if (answers.has(normalize(match[1]))) return true;
    }
    return false;
}

// The drawing may describe a different numbered callout for each essay.
// Change only a numbered marker that varies exactly with the printed label.
function sharedDescription(rows) {
    const first=rows[0].diagram.alt;
    if (rows.every((q,i)=>q.diagram.alt==='Worksheet figure · '+(i+1))) return {alt:'',reviewAlt:true};
    if (rows.every(q=>q.diagram.alt===first))
        return missingLabelDescription(first??'') ? {alt:'',reviewAlt:true} : {alt:first};
    if (typeof first!=='string') return;
    for (const match of first.matchAll(/\b(label|marker|position|arrow|callout|number) #?1\b/gi)) {
        const end=match.index+match[0].length;
        const before=first.slice(0,end-1),after=first.slice(end);
        if (rows.every((q,i)=>q.diagram.alt===before+(i+1)+after))
            return {alt:first.slice(0,match.index)+match[1]+'s 1–'+rows.length+after,reviewAlt:true};
    }
}

// Recovery preserves the actual printed numbers, including intentional gaps.
// A warning alone is never enough to merge rows or approve a proposed answer.
export const restoredMarker='Shared diagram restored by printed number.';
export function restoredLabels(q) {
    if (typeof q?.sourceWarning!=='string' || q.sourceWarning.split(restoredMarker).length!==2) return;
    return q.sourceWarning.split(restoredMarker)[1].match(/^ Labels: ([1-9]\d{0,2}(?:, [1-9]\d{0,2}){1,25})\.(?:\s|$)/)?.[1];
}

export function restoredAnswer(raw,position,bank=false) {
    if (typeof (raw??'')!=='string' || /[\r\n\t|<>]/.test(raw??'')) return;
    let answer=(raw??'').trim();
    // A fresh solve can echo the field number. Strip it for the proposal
    // only when it matches this row. The reference stays in the review notes.
    if (!bank) {
        const label=answer.match(/^(?:\(([1-9]\d?)\)|([1-9]\d?)[.):])(?:\s+(.+))?$/);
        if (label) {
            if ((label[1]||label[2])!==position) return;
            answer=(label[3]??'').trim();
        }
        if (missingLabelAnswer(answer)) return '';
        if (/^null$|;|(?:^|[\s,])#?\(?\d+(?:[.):](?!\d)|\s+[-–—])/i.test(answer) ||
            /\b(?:unknown|not visible|not shown|no answer|cannot determine|not enough information|no (?:\w+ )?(?:diagram|drawing|figure|image) was (?:supplied|provided))\b/i.test(answer)) return;
    }
    if (!/\p{L}/u.test(answer) || /\bor\b|_{2,}|\[blank\]/i.test(answer) || answer.length>120) return;
    return answer;
}

// The same source instructions and numbering govern both combining rows
// into a diagram and giving individual rows their own graded answer.
export function validLabelPositions(prompt,positions) {
    const bank=/\bword\s+(?:bank|list)\b/i.test(prompt);
    const numberedDrawing=/\b(?:numbered|labelled|labeled|diagram|drawing|figure|illustration|image|picture)\b/i.test(prompt) &&
        /\b(?:name|identify|label)\b/i.test(prompt) &&
        /\b(?:each|every|numbered|labelled|labeled)\s+(?:of\s+the\s+)?(?:part|structure|feature|component|organ|label|region)s?\b/i.test(prompt) &&
        !/\b(?:choose|select|optional|bonus|either|any|only|except|skip|letter|points?|marks?|extra credit|speech|sentence|equation|paragraph|functions?|purposes?|explain|describe|compare|justify|discuss|why|draw|sketch|calculate)\b/i.test(prompt);
    if (prompt.length>2000 || (!numberedDrawing && !bank) ||
        /\[blank\]|_{2,}/i.test(prompt)) return false;
    // The merged fields would all count toward the grade. Keep the separate
    // questions when the teacher needs to decide which positions earn credit.
    if (/\b(?:optional|bonus|extra credit|(?:choose|complete|label|identify|answer|do)\s+(?:any|only|at least|(?:\d+|one|two|three|four|five)\s+(?:out\s+)?of))\b/i.test(prompt)) return false;
    // Check the source instruction independently of the recovery notice.
    const gaps=[...prompt.matchAll(/\bthere is no[ \t]*#[ \t]*([1-9]\d?)\b/gi)];
    const gap=Number(gaps[0]?.[1]);
    if (gaps.length>1 || (gaps.length && (gap<2 || gap>positions.length)) ||
        positions.some((n,i)=>Number(n)!==i+1+(i+1>=gap?1:0))) return false;
    if (!bank) {
        for (const [,first,last] of prompt.matchAll(/\b(\d+)\s*(?:to|through|[-–—])\s*(\d+)\b/gi))
            if (Number(first)!==1 || Number(last)!==Number(positions.at(-1))) return false;
        for (const [,count] of prompt.matchAll(/\b(\d+)\s+(?:numbered\s+)?(?:parts|structures|features|components|organs|labels|regions)\b/gi))
            if (Number(count)!==positions.length) return false;
    }
    return true;
}

// Confirmed uploads have distinct object identities, even for identical
// filenames. Cached rows must stand on their own, without borrowing a live
// upload or dismissing ambiguous neighbours using only their filenames.
function isolatedGroup(questions,item,start,rows,prompt,sources,confirmed) {
    const source=sources?.get(item);
    if (rows.some(q=>sources?.get(q)!==source)) return false;
    return !questions.some((q,i)=>(i<start || i>=start+rows.length) &&
        q?.sourcePage===item.sourcePage && q.sourceLabel===item.sourceLabel &&
        typeof q.prompt==='string' && q.prompt.startsWith(prompt+'\n') &&
        (!confirmed?.has(source) || sources.get(q)===source));
}

function restoredGroup(questions,item,start,sources,confirmed) {
    const labels=restoredLabels(item);
    const match=item.prompt.match(/^([\s\S]+)\nLabel [1-9]\d{0,2}: ___$/);
    const heading=item.title.match(/^(.+ · )[1-9]\d{0,2}$/);
    if (!labels || !match || !heading || heading[1]!=='Page '+item.sourcePage+' · ' ||
        typeof item.sourceLabel!=='string' || !item.sourceLabel.trim() ||
        !Number.isInteger(item.sourcePage) || item.sourcePage<1 || typeof item.diagram.id!=='string' ||
        typeof (item.diagram.alt??'')!=='string' || (item.diagram.kind??'static-image')!=='static-image' ||
        (Object.keys(item.diagram).some(k=>!['id','alt','kind'].includes(k)) && !rawCrop(item.diagram) &&
            (!item.diagram.flowerSet || !guidedFlower(item.diagram)))) return;
    const prompt=match[1];
    const bank=/\bword\s+(?:bank|list)\b/i.test(prompt);
    const positions=labels.split(', ');
    if (!validLabelPositions(prompt,positions)) return;
    const rows=questions.slice(start,start+positions.length);
    if (rows.length!==positions.length || !isolatedGroup(questions,item,start,rows,prompt,sources,confirmed)) return;
    const ordered=new Map();
    let points=0;
    for (const q of rows) {
        if (!q || q.worksheetImport!==true || q.type!=='essay' || q.sourceLabel!==item.sourceLabel ||
            q.sourcePage!==item.sourcePage || restoredLabels(q)!==labels || q.verified || q.answerVerified ||
            q.approved || q.verification || Object.keys(q).some(k=>!printedBankFields.has(k)) ||
            !Number.isInteger(q.points) || q.points<1 || typeof q.title!=='string' ||
            JSON.stringify(q.diagram)!==JSON.stringify(item.diagram)) return;
        const n=q.title.slice(heading[1].length);
        const answer=restoredAnswer(q.referenceKey,n,bank);
        if (!positions.includes(n) || q.title!==heading[1]+n || ordered.has(n) ||
            q.prompt!==prompt+'\nLabel '+n+': ___' || answer===undefined) return;
        ordered.set(n,{q,answer});
        points+=q.points;
    }
    if (points>9998 || heading[1].length+labels.length>254) return;
    const sorted=positions.map(n=>ordered.get(n).q);
    if (item.diagram.flowerSet && !matchesFlowerLabels(item.diagram,positions.map(n=>({
        number:Number(n),q:ordered.get(n).q,suggestion:ordered.get(n).answer
    })))) return;
    const parts=positions.map(n=>({type:'string',points:ordered.get(n).q.points,prompt:n+' ___',
        blankanswer:ordered.get(n).answer}));
    const terms=parts.map(part=>part.blankanswer).filter(Boolean);
    const alt=item.diagram.alt??'';
    return {parts,points,rows:sorted,prompt,terms,numbered:true,restored:true,reviewAlt:true,
        alt:missingLabelDescription(alt)?'':alt,title:heading[1]+labels,snapshot:JSON.stringify(rows)};
}

function printedBankGroup(questions,item,start,sources,confirmed) {
    const match=item.prompt.match(/^(Use the word bank(?: below)? to label the parts of (?:a|an|the) [\p{L} -]{1,80}\.?\r?\nWord bank:[ \t]*([^\r\n_]+))\nLabel [1-9]\d?: ___$/iu);
    const heading=item.title.match(/^(.+ · )[1-9]\d?$/);
    if (!match || !heading || match[1].length>1970) return;
    const prompt=match[1],terms=match[2].split(',').map(term=>term.trim());
    const count=terms.length;
    if (count<2 || count>26 || terms.some(term=>!/^\p{L}[\p{L}\p{M} '’-]{0,79}$/u.test(term)) ||
        new Set(terms.map(term=>term.toLowerCase().replace(/ +/g,' '))).size!==count) return;
    const rows=questions.slice(start,start+count);
    if (rows.length!==count || !isolatedGroup(questions,item,start,rows,prompt,sources,confirmed)) return;
    const image=diagram=>JSON.stringify({...diagram,alt:undefined});
    const ordered=new Map();
    let points=0;
    for (const q of rows) {
        if (!q || q.worksheetImport!==true || q.type!=='essay' || q.sourcePage!==item.sourcePage ||
            q.sourceLabel!==item.sourceLabel || image(q.diagram)!==image(item.diagram) ||
            typeof (q.diagram?.alt??'')!=='string' ||
            q.approved || q.verified || q.answerVerified || q.verification ||
            !Number.isInteger(q.points) || q.points<1 || typeof q.title!=='string' ||
            typeof (q.sourceWarning??'')!=='string' || typeof (q.referenceKey??'')!=='string' ||
            Object.keys(q).some(key=>!printedBankFields.has(key))) return;
        const n=Number(q.title.slice(heading[1].length));
        if (!Number.isInteger(n) || n<1 || n>count || ordered.has(n) || q.title!==heading[1]+n ||
            q.prompt!==prompt+'\nLabel '+n+': ___') return;
        ordered.set(n,q);
        points+=q.points;
    }
    if (points>9998) return;
    const sorted=Array.from({length:count},(_,i)=>ordered.get(i+1));
    const description=sharedDescription(sorted);
    if (!description) return;
    const parts=sorted.map((q,i)=>({type:'string',points:q.points,prompt:(i+1)+' ___',blankanswer:''}));
    return {...description,parts,points,rows:sorted,prompt,terms,numbered:true,title:heading[1]+'1–'+count,snapshot:JSON.stringify(rows)};
}

// The teacher can keep the separate written questions or explicitly replace
// the whole run. Numbering may start after another section of the worksheet.
export function wordBankGroup(questions,item,sources,confirmed) {
    const start=questions.indexOf(item);
    if (start<0 || !item?.diagram?.id || !item.sourcePage || !item.worksheetImport) return;
    if (typeof item.title!=='string' || typeof item.prompt!=='string') return;
    if (typeof item.sourceWarning==='string' && item.sourceWarning.includes(restoredMarker))
        return restoredGroup(questions,item,start,sources,confirmed);
    if (/\nLabel \d+: ___$/.test(item.prompt)) return printedBankGroup(questions,item,start,sources,confirmed);
    const heading=item.title.match(/^(.*?)([1-9]\d{0,2})$/);
    if (!heading || /\d$/.test(heading[1]) || !item.prompt.endsWith(heading[2]+'. [blank]')) return;
    const prompt=item.prompt.slice(0,-(heading[2]+'. [blank]').length);
    if (!/Write the letter from the word bank on the correct line\.?\s*$/i.test(prompt) ||
        !/\bword bank\b[^\n]{0,110}\b(?:drawing|diagram|figure)\b/i.test(prompt) ||
        /\[blank\]|\b(?:optional|choose any|bonus|points?|marks?)\b/i.test(prompt)) return;
    // Match the importer's complete bank check, including cached drafts.
    const entries=[],seen=new Set();
    for (const line of prompt.split(/\r\n?|\n/)) {
        if (!/^\s*(?:\([a-z]\)|[a-z]\s*[.):–—-])/i.test(line)) continue;
        const entry=line.match(/^([A-Z])\.[ \t]+([\p{L}\p{M}’' -]{1,80})[ \t]*$/u);
        if (!entry || entry[1]!==String.fromCharCode(65+entries.length)) return;
        entry[2]=entry[2].trim().replace(/ +/g,' ');
        const term=entry[2].toLowerCase();
        if (!/\p{L}/u.test(term) || seen.has(term)) return;
        seen.add(term);
        entries.push(entry);
    }
    if (entries.length<2 || entries.length>26) return;
    const first=Number(heading[2]);
    const rows=questions.slice(start,start+entries.length);
    let points=0;
    if (rows.length!==entries.length || first+rows.length>1000 ||
        rows.some(q=>sources?.get(q)!==sources?.get(item))) return;
    for (const adjacent of [questions[start-1],questions[start+rows.length]]) {
        if (adjacent?.sourcePage===item.sourcePage && adjacent.sourceLabel===item.sourceLabel &&
            adjacent.prompt?.startsWith(prompt) && /^(?:\d+\. )?\[blank\]$/.test(adjacent.prompt.slice(prompt.length))) return;
    }
    const parts=[];
    for (const [i,q] of rows.entries()) {
        const n=first+i;
        if (!q.worksheetImport || q.type!=='essay' || q.title!==heading[1]+n || q.prompt!==prompt+n+'. [blank]' ||
            q.sourcePage!==item.sourcePage || q.sourceLabel!==item.sourceLabel || q.approved || q.verified ||
            q.answerVerified || q.answerSeal || q.qid || q.rubric || q.hintNotes || q.variants || q.parts || q.pin ||
            Object.hasOwn(q,'sketch') || q.bestOf || q.figure || i && q.referenceKey || !Number.isInteger(q.points) || q.points<1 ||
            JSON.stringify(q.diagram)!==JSON.stringify(item.diagram)) return;
        points+=q.points;
        parts.push({type:'string',points:q.points,prompt:n+' ___',blankanswer:''});
    }
    if (points>9998) return;
    return {parts,points,rows,prompt:prompt.trim(),terms:entries.map(m=>m[1]),names:entries.map(m=>m[2]),
        last:first+rows.length-1,snapshot:JSON.stringify(rows)};
}
