import {worksheetQuestionText,questionReference} from './stemstudio-review.js?v=42';
import {wholePoints,pointProblem,partCents} from './stemstudio-credits.js?v=1';
import {anglePrefix,angleTotals} from './stemstudio-angle-context.js?v=2';

// A suggestion can change a single unplaced written field only. The
// original combined key stays attached to the question for the teacher.
const protectedFields=['qid','rubric','sketch','parts','variants','pin','bestOf','tableCells','figure',
    'hintNotes','tolerance','sigfigs','units','table','sharedResponses','number','expression','blankanswer'];
function unplacedEssay(item) {
    if (item.worksheetImport!==true || item.type!=='essay' || !wholePoints(item.points) ||
        protectedFields.some(key=>Object.hasOwn(item,key)) || typeof item.prompt!=='string') return false;
    if (Object.hasOwn(item,'responseLayout')) {
        const layout=item.responseLayout, field=layout?.fields?.[0];
        if (layout?.owner!==0 || !Array.isArray(layout.fields) || layout.fields.length!==1 ||
            !['value','written'].includes(field?.kind) || !Array.isArray(field.box) || field.box.length) return false;
    }
    return true;
}
export function canPreviewRequests(item) {
    if (!unplacedEssay(item) ||
        /_{2,}|\[blank\]|\||\b(?:choose|select|pick|either|optional|bonus|examples?|steps?|for reference only|draw|plot|sketch|illustrate|options?|bank|multiple[- ]choice)\b/i.test(item.prompt)) return false;
    // Only offer a preview for likely lists. The server applies the same
    // complete-request and sequence checks as the page inventory.
    const entries=item.prompt.split(/(?:(?:^|\s)(?:\((?:[a-z]|[ivx]{2,4}|\d{1,2})\)|(?:[a-z]|[ivx]{2,4}|\d{1,2})\)|part\s+(?:[a-z]|[ivx]{2,4}|\d{1,2}):)|^[ \t]*(?:[a-z]|[ivx]{2,4}|\d{1,2})\.)(?=\s+\S)/im);
    const heading=entries.shift();
    if (entries.length<2 || entries.length>12 || heading.includes('?') ||
        /\b(?:any|only|at least|a minimum of|(?:answer|solve|complete|do|attempt)\s+(?:one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|\d+))\b/i.test(heading)) return false;
    const arithmetic=/\b(?:calculate|evaluate|compute|find|solve|simplify|work out)\b/i.test(heading);
    return entries.every(line=>/^\s*(?:calculate|evaluate|compute|find|what|how|why|when|which|where|is|are|does|do|can|determine|give|state|name|identify|report|record|list|describe|explain)\b/i.test(line) ||
        (arithmetic && /^\s*[+−.\d-]/.test(line)));
}

const words=text=>text.trim().replace(/\s+/g,' ');
export function requestProposal(item,reply) {
    if (!canPreviewRequests(item) || typeof reply?.prompt!=='string' || !Array.isArray(reply.parts) ||
        reply.parts.length<2 || reply.parts.length>12 || typeof reply.notice!=='string' || !reply.notice ||
        reply.parts.some(p=>p?.type!=='essay' || typeof p.prompt!=='string' || !p.prompt.trim() ||
            !Number.isFinite(p.points)) ||
        words([reply.prompt,...reply.parts.map(p=>p.prompt)].join(' '))!==words(item.prompt) ||
        pointProblem({type:'multipart',points:item.points,parts:reply.parts})) return null;
    return {prompt:reply.prompt || 'Complete each part.',points:Number(item.points),
        parts:reply.parts.map(({prompt,points})=>({type:'essay',prompt,points})),index:0,added:true};
}

// Marking lines is an explicit teacher action, independent of any suggested
// solution. Keep the original reference private and attached to the parent.
const editable=new Set(['type','points','prompt','title','librarySection','worksheetImport','referenceKey',
    'sourcePage','sourceLabel','sourceWarning','sourcePointsReview','sourceCheck','sourceDetached','diagram',
    'approved','verified','answerVerified','verification','answerSeal','answerCheck','responseLayout']);
const marker=/_{2,}|\[blank\]/gi;

// Two named blanks and one separate writing request. These proposed starts
// are offsets into the printed text. Never derive a boundary from the key.
function mixedStarts(item,prompt,rows) {
    if (rows.length<3 || rows.length>4 || rows[0].blank || rows.at(-1).blank ||
        !rows.slice(1,-1).every(r=>r.blank) || item.sourceDetached || item.answerVerified || item.answerSeal ||
        item.answerCheck || /missing figure/i.test(item.sourceWarning || '')) return;
    // Alternative answers, worked examples, point annotations and additional
    // tasks make an automatic selection misleading, even in a preview.
    const directions=words(prompt);
    if (/\b(?:or|either|any|only|whichever|select|pick|skip|ignore|best of|all but|just one|single|same|do not|then)\b/i.test(directions) ||
        /\b(?:(?:answer|complete|fill(?: in)?|do) (?:one|1)|not required|examples?|answers? (?:are|is) given|show your work)\b/i.test(directions) ||
        /\b(?:copy|draw|sketch|illustrate|equations?|tables?|\d+\s*(?:points?|pts?|marks?))\b/i.test(directions)) return;
    const intro=rows[0].text, last=rows.at(-1).text;
    if (intro.includes('?') || /\band\b/i.test(last) ||
        (!item.diagram?.id && /\b(?:graph|chart|diagram|figure|drawing|illustration|picture)\b/i.test(prompt)) ||
        !/^(?:in (?:one|a) sentence,?\s+)?(?:describe|explain|justify|compare|contrast|predict|discuss)\s+[^:;?!.]+[.?!]?$/i.test(last)) return;

    const left=rows[1];
    let pair=rows.slice(1,-1);
    if (pair.length===1) {
        // A printed suffix stays on the left. A connecting arrow starts the
        // next caption. Arrows pointing to name blanks stay with their labels.
        const [a,b]=left.text.matchAll(marker);
        const end=a.index+a[0].length;
        const gap=left.text.slice(end,b.index);
        const prefix=/→\s*$/u.test(left.text.slice(0,a.index)) ? /^\s+/ : /^\s*\S+\s+/;
        const boundary=gap.match(prefix);
        if (!boundary) return;
        const cut=end+boundary[0].length;
        pair=[{...left,text:left.text.slice(0,cut).trimEnd(),position:'first'},
            {...left,text:left.text.slice(cut),position:'second',start:prompt.indexOf(left.text,left.start)+cut}];
    }
    // Recognise complete familiar symbols only. Unknown suffixes, compound
    // directions and repeated captions need a teacher to clarify the prompt.
    const unit=/^(?:[kcmµμn]?m(?:[²³]|\^[23])?|[mµμk]?g|m?L|m?s|min|h|°[CF]?|%|m\/s[²]?|km\/h|g\/mL|kg\/m³|N|J|V|A|Ω)[,;]?$/u;
    const names=[];
    const naming=/→\s*(?:_{2,}|\[blank\])$/iu.test(pair[0].text);
    if (naming && (!item.diagram?.id || !/\b(?:label|identify|name)\b/i.test(intro) ||
        !/\b(?:diagram|figure|drawing|illustration|picture)\b/i.test(intro))) return;
    for (const [i,part] of pair.entries()) {
        const [label,suffix]=part.text.split(marker);
        const text=i && !naming ? label.replace(/^→\s+/u,'') : label;
        const match=text.match(/^(\p{L}[\p{L}\p{M}\p{N}’' -]{0,64}?)\s*([:=→])\s*$/u);
        if (!match || /^(?:and|per|with|where|while|plus|minus)\b/i.test(match[1]) ||
            (match[2]==='→')!==naming || (naming ? suffix.trim()!=='' : !unit.test(suffix.trim()))) return;
        names.push(words(match[1]).toLowerCase());
    }
    if (names[0]===names[1]) return;
    return {prompt,rows:[rows[0],...pair,rows.at(-1)],suggested:[1,2,3]};
}

export function printedLines(item) {
    if (!unplacedEssay(item) || item.approved || item.verified || Object.keys(item).some(k=>!editable.has(k)) ||
        [...item.prompt].length>2000 || !/_{2,}|\[blank\]/i.test(item.prompt) ||
        /[|]|\{\{|(?:^|\s)(?:optional|bonus|choose|either|multiple[- ]choice|for reference only)\b/i.test(item.prompt) ||
        (item.referenceKey!=null && typeof item.referenceKey!=='string') ||
        (item.sourceWarning!=null && (typeof item.sourceWarning!=='string' ||
            item.sourceWarning.includes('Check the blank in the shared directions against the worksheet.')))) return;
    const layout=item.responseLayout;
    if (layout && ((Object.hasOwn(layout,'figureBox') && (!Array.isArray(layout.figureBox) || layout.figureBox.length)) ||
        Object.keys(layout).some(k=>!['owner','fields','figureBox'].includes(k)) ||
        Object.keys(layout.fields[0]).some(k=>!['kind','box'].includes(k)))) return;
    const image=item.diagram;
    if (image && (!image.id || image.labels || image.bookReview || image.flowerSet)) return;
    const prompt=item.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/gu,'\n').trim();
    // A quote, scratch grid or excerpt from another exercise is not a slot.
    if (worksheetQuestionText(prompt)!==prompt) return;
    const rows=[];
    let blanks=0;
    for (const match of prompt.matchAll(/^.*\S.*$/gmu)) {
        const text=match[0].trim(), n=(text.match(marker) || []).length;
        blanks+=n;
        if (blanks>12 || rows.length>=36) return;
        rows.push({text,blank:n>0,start:match.index,line:prompt.slice(0,match.index).split('\n').length});
    }
    const suggestion=blanks===2 && mixedStarts(item,prompt,rows);
    if (suggestion) return suggestion;
    if (blanks!==rows.filter(row=>row.blank).length) return;
    // One ordinary fill-in needs no extra controls. Include a separate
    // printed request that can accompany a single measured value.
    if (rows.length<2 || (blanks===1 && !rows.some(r=>!r.blank &&
        /[?]|\b(?:compare|contrast|describe|discuss|predict|argue|explain|design|justify|evaluate|suggest|name|state|identify|write|give|show)\b/i.test(r.text)))) return;
    return {prompt,rows};
}

// Only match a complete printed fact, including one wrapped across lines.
// A topic such as "Right angles" never supplies a relationship.
export function angleStatements(text,standalone=false) {
    const statements=[];
    for (const match of text.matchAll(/^(?=([ \t]*(?:the|in)\s+[^.!?]{1,180}\.))/gimu)) {
        const end=match.index+match[1].length;
        // "In this diagram," and the following sentence can start on two
        // printed lines, but together they still give only one direction.
        if (statements.at(-1)?.end===end) continue;
        if (standalone && !/^[ \t]*(?:\n|$)/u.test(text.slice(end))) continue;
        if (Object.hasOwn(angleTotals,anglePrefix(match[1])?.kind)) statements.push({start:match.index,end});
    }
    return statements;
}

function angleSplitIssue(prompt,rows,starts) {
    const headings=angleStatements(prompt,true);
    if (!headings.length) return;
    // A shared premise attached to the first answer would disappear if that
    // part were removed. Leave the decision about its scope to the teacher.
    if (headings.length===1 && headings[0].end<=rows.find(row=>row.blank).start) {
        if (headings[0].end<=rows[starts[0]].start) return;
        return 'Keep the angle statement in the shared directions above the first check. If it applies to one answer, put it on the same line as that answer.';
    }
    // Separate diagrams can have separate facts. From the first local fact,
    // require a complete statement and a task together in each response.
    const local=starts.slice(-headings.length);
    if (local.length!==headings.length || !headings.every(({start,end},i)=>{
        const from=rows[local[i]].start,to=rows[local[i+1]]?.start??prompt.length;
        return start>=from && end<to && !prompt.slice(from,start).match(marker) && prompt.slice(end,to).trim();
    })) return 'Keep each angle statement with its own response. Use separate questions for groups with different directions.';
}

// Starts refer to source lines or the two explicit fields on one line. Keep
// intervening lines, including wrapped units, labels and repeated wording.
export function printedProposal(item,starts) {
    const source=printedLines(item);
    if (!source || !Array.isArray(starts) || starts.some((i,j)=>!Number.isInteger(i) ||
        !source.rows[i] || (j && i<=starts[j-1]))) return {error:'The question changed. Close and reopen this preview.'};
    if (starts.length<2) return {error:'Choose the first line of at least two responses.'};
    if (starts.length>12) return {error:'Use up to 12 written parts.'};
    const {prompt,rows}=source;
    const intro=prompt.slice(0,rows[starts[0]].start).trim();
    if (intro.match(marker)) return {error:'A blank is still in the shared directions. Start a response at or before that blank.'};
    // Keep the visible label instructions on the parent with their drawing.
    // Moving them into part one would hide later labels from the context check.
    const labels=text=>/\b(?:label|identify|name)\b/i.test(text) &&
        /\b(?:drawing|diagram|figure|illustration|picture|image)\b/i.test(text);
    if (labels(prompt)) {
        if (!item.diagram?.id) return {error:'Attach the drawing before splitting its labels.'};
        if (!labels(intro)) return {error:'Keep the label instructions in the shared directions above the first check.'};
    }
    const points=Number(item.points), cents=points*100, count=starts.length;
    const parts=starts.map((row,i)=>({
        type:'essay',prompt:prompt.slice(rows[row].start,rows[starts[i+1]]?.start).trim(),
        // Mark this manual field as intentionally unkeyed, including on a
        // legacy recovery pass with a numbered reference on the parent.
        referenceKey:'',points:(Math.floor(cents/count)+(i<cents%count?1:0))/100
    }));
    const combined=parts.findIndex(part=>(part.prompt.match(marker) || []).length>1);
    if (combined>=0) return {error:'Part '+(combined+1)+' contains two blanks. Start a separate response for each one.'};
    const error=angleSplitIssue(prompt,rows,starts);
    if (error) return {error};
    if (pointProblem({type:'multipart',points,parts})) return {error:'Check the question total before splitting.'};
    return {prompt:intro || 'Complete each part.',points,parts,index:0,added:true};
}

// A labelled blank may already have its own part, with the remaining
// directions folded into it. Append only after the final written field.
// Earlier addresses stay fixed. Never shift a pin or split a placed field.
export function trailingLines(item) {
    const parts=item?.parts;
    if (item?.worksheetImport!==true || item.type!=='multipart' || item.approved || item.verified ||
        !Array.isArray(parts) || parts.length<2 || parts.length>=12 || parts.at(-1)?.type!=='essay' ||
        Object.keys(item).some(k=>k!=='parts' && !editable.has(k)) || pointProblem(item) ||
        (parts.length>=8 && parts.some(p=>!['essay','string'].includes(p.type))) ||
        typeof item.prompt!=='string' || /_{2,}|\[blank\]|Parts \d+–\d+/i.test(item.prompt) ||
        (item.referenceKey!=null && typeof item.referenceKey!=='string')) return;
    const last=parts.at(-1);
    if (Object.keys(last).some(k=>!['type','prompt','referenceKey','points'].includes(k)) ||
        (Object.hasOwn(last,'referenceKey') && typeof last.referenceKey!=='string') ||
        partCents(last.points)<2 || typeof last.prompt!=='string' || [...last.prompt].length>2000 ||
        /\{\{|\||\b(?:optional|bonus|choose|either|multiple[- ]choice|for reference only|response [a-z])\b/i.test(
            item.prompt+'\n'+last.prompt)) return;
    if (Object.hasOwn(item,'responseLayout')) {
        const layout=item.responseLayout,fields=layout?.fields;
        if (layout?.owner!==0 || !Array.isArray(fields) || fields.length!==parts.length ||
            fields.some(f=>!Array.isArray(f?.box)) || fields.at(-1).box.length ||
            !['value','written'].includes(fields.at(-1).kind)) return;
    }
    if (item.diagram && (!item.diagram.id || item.diagram.labels || item.diagram.bookReview || item.diagram.flowerSet)) return;
    const prompt=last.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/gu,'\n').trim();
    const blanks=[...prompt.matchAll(marker)];
    if (blanks.length!==1 || worksheetQuestionText(prompt)!==prompt) return;
    const rows=prompt.split('\n'),blank=prompt.slice(0,blanks[0].index).split('\n').length;
    if (rows.length>36 || blank>=rows.length) return;
    const tail=rows.slice(blank).join('\n');
    // Never offer a boundary through a wrapped citation. The teacher still
    // has to make the follow-up self-contained before approval.
    const prior=questionReference({worksheetImport:true,prompt});
    const offset=prompt.length-tail.length;
    if (prior && prior.start<offset && prior.start+prior.length>offset) return;
    const citation=questionReference({worksheetImport:true,prompt:tail});
    const request=/[?]|\b(?:compare|contrast|describe|discuss|predict|explain|justify|evaluate|identify|write|show|give|find|calculate|draw|sketch|plot|construct|place|label|complete|illustrate)\b/i;
    const end=citation?blank+tail.slice(0,citation.start).split('\n').length:rows.findLastIndex(row=>request.test(row))+1;
    const starts=[];
    for (let i=blank;i<end;i++) if (rows[i].trim()) starts.push(i);
    if (starts.length) return {rows,starts,keyed:!!last.referenceKey?.trim()};
}

function trailingPair(last,rows,start) {
    const cents=partCents(last.points);
    return [{...last,prompt:rows.slice(0,start).join('\n').trim(),points:Math.ceil(cents/2)/100},
        {type:'essay',prompt:rows.slice(start).join('\n').trim(),points:Math.floor(cents/2)/100,referenceKey:''}];
}

export function trailingProposal(item,start,owner) {
    const source=trailingLines(item);
    if (!source?.starts.includes(start) || (source.keyed && !['original','follow'].includes(owner))) return;
    const [first,next]=trailingPair(item.parts.at(-1),source.rows,start);
    if (source.keyed && owner==='follow') {
        next.referenceKey=first.referenceKey;
        first.referenceKey='';
    }
    const parts=[...item.parts.slice(0,-1),first,next];
    const result={prompt:item.prompt,points:item.points,parts,index:parts.length-1};
    const layout=item.responseLayout;
    if (layout) result.responseLayout={...layout,fields:[...layout.fields,{kind:'written',box:[]}]};
    return result;
}

export function trailingPartsTool({item,card,review,approval,node,button,field,commit}) {
    if (item.parts.at(-1)?.type!=='essay') return;
    const part=item.parts.length;
    const panel=node('div');
    const open=button('Separate a follow-up in Part '+part,panel,show);
    const preview=node('div',null,panel);
    approval.parentElement.before(panel);
    function reset() {
        panel.hidden=!trailingLines(item);
        open.setAttribute('aria-expanded','false');
        preview.replaceChildren();
    }
    function show() {
        const source=trailingLines(item);
        if (!source || preview.firstElementChild) return reset();
        const expected=JSON.stringify(item);
        open.setAttribute('aria-expanded','true');
        const group=node('div',null,preview);
        group.className='studio-shared-blank';
        group.setAttribute('role','group');
        group.setAttribute('aria-label','Separate a follow-up');
        node('p','Split only if the worksheet asks for a separate response. Keep units with the blank.',group);
        const choices={'':'Choose a line…'};
        for (const i of source.starts) choices['line'+i]='Line '+(i+1)+' · '+source.rows[i].trim().slice(0,25);
        const line=field(group,'First line of the follow-up','',()=>{
            if (key) key.value='';
            refresh();
        },{choices});
        const copy=node('div',null,group);
        copy.style.whiteSpace='pre-wrap';
        const key=source.keyed && field(group,'Keep the existing part key with','',refresh,
            {choices:{'':'Choose a response…',original:'Part '+part+' · Printed blank',follow:'Part '+(part+1)+' · Follow-up'}});
        const status=node('p',null,group);
        status.setAttribute('role','status');
        node('small','You grade both responses. Review the points and replace any question references before approval.'+
            (item.diagram?.id?' The figure stays unchanged. Check whether students need a drawing space.':''),group);
        const actions=node('div',null,group);
        actions.className='studio-actions';
        const apply=button('Separate responses',actions,()=>{
            if (apply.disabled || !group.isConnected || !card.contains(review)) return;
            if (JSON.stringify(item)!==expected) return reset();
            const result=trailingProposal(item,start(),key?.value);
            if (!result) return refresh();
            item.sourcePointsReview=true;
            if (result.responseLayout) item.responseLayout=result.responseLayout;
            commit(result);
        });
        function start() { return source.starts.find(i=>'line'+i===line.value); }
        function refresh() {
            const i=start();
            copy.replaceChildren();
            const last=item.parts.at(-1);
            const fields=i===undefined?[last]:trailingPair(last,source.rows,i);
            fields.forEach(({points,prompt},j)=>{
                node('strong','Part '+(part+j)+' · '+points+(Number(points)===1?' point':' points'),copy);
                node('p',prompt,copy);
            });
            if (key) key.disabled=i===undefined;
            apply.disabled=i===undefined || (source.keyed && !key.value);
            status.textContent=i===undefined?'Choose where the follow-up starts.':
                apply.disabled?'Choose which response keeps the part key.':'Question total · '+item.points+
                    (Number(item.points)===1?' point':' points');
        }
        function cancel() { reset(); open.focus(); }
        button('Cancel',actions,cancel);
        group.addEventListener('keydown',event=>{
            if (event.key==='Escape') {
                event.preventDefault();
                event.stopPropagation();
                cancel();
            }
        });
        for (const type of ['input','change']) group.addEventListener(type,event=>event.stopPropagation());
        refresh();
        line.focus();
    }
    card.addEventListener('input',reset);
    card.addEventListener('change',reset);
    reset();
}

export function requestPartsTool({item,card,review,approval,api,node,button,commit}) {
    const panel=node('div');
    const open=button('Preview separate written parts',panel,show);
    const preview=node('div',null,panel);
    approval.parentElement.before(panel);
    let revision=0;
    function reset() {
        revision++;
        const manual=printedLines(item);
        panel.hidden=!manual && !canPreviewRequests(item);
        // A textarea can emit change between pointerdown and click on
        // this button. Replacing its text node cancels that click in WebKit.
        const label=manual?'Split printed responses':'Preview separate written parts';
        if (open.textContent!==label) open.textContent=label;
        if (manual) open.setAttribute('aria-expanded','false');
        else open.removeAttribute('aria-expanded');
        preview.setAttribute('role',manual?'presentation':'status');
        preview.replaceChildren();
        open.disabled=false;
    }
    function markLines(source) {
        const expected=JSON.stringify(item);
        const group=node('div',null,preview);
        group.className='studio-shared-blank';
        group.setAttribute('role','group');
        group.setAttribute('aria-label','Split printed responses');
        open.setAttribute('aria-expanded','true');
        node('strong',source.suggested?'Review the three suggested parts.':'Check the first line of each response.',group);
        node('p',source.suggested?'Each check starts a written part. Clear the last check to keep the explanation with the second answer.':
            'Earlier lines stay shared. Unchecked lines continue the last part. Keep labels and units together.',group);
        if (source.suggested && item.diagram?.id) node('p','Check the diagram for visible answers before assigning.',group);
        const controls=source.rows.map(({text,line,position},i)=>{
            const label=node('label',null,group);
            label.className='studio-inline';
            label.style.minHeight='44px';
            const start=node('input',null,label);
            start.type='checkbox';
            start.checked=source.suggested?.includes(i) ?? false;
            const copy=node('span',null,label);
            const note=node('small',null,copy);
            node('br',null,copy);
            const excerpt=node('span',text.replace(/_{9,}/g,'________'),copy);
            excerpt.style.whiteSpace='pre-wrap';
            const location=(position?'at the '+position+' blank ':'')+'on line '+line;
            start.setAttribute('aria-label','Start a response '+location+'. '+text.replace(marker,'blank'));
            start.addEventListener('change',refresh);
            return {start,note};
        });
        const status=node('p',null,group);
        status.setAttribute('role','status');
        node('p','You grade each part. Edit points or grading before approval.',group);
        if (item.referenceKey) node('p','The original key stays in Teacher reference only.',group);
        const actions=node('div',null,group);
        actions.className='studio-actions';
        const apply=button('Use written parts',actions,()=>{
            if (!group.isConnected || !card.contains(review)) return;
            if (JSON.stringify(item)!==expected) {
                reset();
                preview.textContent='The question changed. Reopen the preview to check the new wording.';
                return;
            }
            const result=printedProposal(item,selected());
            if (result.error) return refresh();
            item.type='multipart';
            item.sourcePointsReview=true;
            if (item.sourceWarning) {
                const old='Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.';
                item.sourceWarning=item.sourceWarning.replaceAll(old,'').trim();
                if (!item.sourceWarning) delete item.sourceWarning;
            }
            commit(result);
        });
        function selected() {
            return controls.flatMap(({start},i)=>start.checked?[i]:[]);
        }
        function refresh() {
            const starts=selected(),result=printedProposal(item,starts);
            let part=0;
            for (const {start,note} of controls) {
                if (start.checked) part++;
                const amount=result.parts?.[part-1]?.points;
                note.textContent=!part?'Shared directions':!start.checked?'Continue part '+part:
                    'Part '+part+(result.error?'':' · '+amount+(amount===1?' point':' points'));
                start.setAttribute('aria-description',note.textContent);
            }
            status.textContent=result.error || starts.length+' written parts · '+result.points+
                (result.points===1?' point total':' points total');
            apply.disabled=!!result.error;
            apply.textContent=result.error?'Use written parts':'Use '+starts.length+' written parts';
        }
        function cancel() { reset(); open.focus(); }
        button('Keep one response',actions,cancel);
        group.addEventListener('keydown',event=>{
            if (event.key==='Escape') {
                event.preventDefault();
                event.stopPropagation();
                cancel();
            }
        });
        // Preview choices are not edits to the draft.
        for (const type of ['input','change']) group.addEventListener(type,event=>event.stopPropagation());
        refresh();
        controls[0].start.focus();
    }
    async function show() {
        const source=printedLines(item);
        if (source) return preview.firstElementChild?reset():markLines(source);
        if (open.disabled || !canPreviewRequests(item)) return;
        const expected=JSON.stringify(item), ticket=++revision;
        const current=()=>ticket===revision && panel.isConnected && card.contains(review) &&
            expected===JSON.stringify(item);
        open.disabled=true;
        preview.textContent='Checking the numbered requests…';
        try {
            const reply=await api('previewRequests',{prompt:item.prompt,points:Number(item.points)});
            if (!current()) return;
            const result=requestProposal(item,reply);
            if (!result) throw new Error('The suggested parts do not match the current question. Keep the original and check the labels.');
            preview.replaceChildren();
            const group=node('div',null,preview);
            group.className='studio-shared-blank';
            group.setAttribute('role','group');
            group.setAttribute('aria-label','Suggested written parts');
            node('strong',result.prompt,group);
            for (const part of result.parts) {
                const row=node('p',part.prompt,group);
                row.style.whiteSpace='pre-wrap';
                node('strong',' · '+part.points+(part.points===1?' point':' points'),row);
            }
            node('p','Each part will be teacher graded. You can change the answers and points before approving.',group);
            if (item.referenceKey) node('p','The combined answer stays in Teacher reference only.',group);
            const apply=button('Use '+result.parts.length+' written parts',group,()=>{
                if (!current() || !group.isConnected) return;
                item.type='multipart';
                if (typeof item.sourceWarning==='string' && item.sourceWarning.includes(reply.notice)) {
                    item.sourceWarning=item.sourceWarning.replaceAll(reply.notice,'').trim();
                    if (!item.sourceWarning) delete item.sourceWarning;
                }
                commit(result);
            });
            button('Keep one response',group,()=>{ reset(); open.focus(); });
            apply.focus();
        } catch (error) {
            if (current()) preview.textContent=error.message;
        } finally {
            if (ticket===revision) {
                if (!current()) reset();
                else open.disabled=false;
            }
        }
    }
    card.addEventListener('input',reset);
    card.addEventListener('change',reset);
    reset();
}
