import {pageReference,questionReference} from './stemstudio-review.js?v=42';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';

const keyHeading=/(?:\b(?:solution|answer key|correct answer)s?\s*[:=]|(?:^|\n)\s*(?:ans\.?|answers?)\s*[:=])/iu;

// Compare the complete printed number, including any letter suffix. A
// decimal, range or part of a longer heading is never a numbered owner.
function printedNumber(title,matchCase=false) {
    const label=typeof title==='string' && title.split(' · ')[1]?.trim();
    const match=label && /^(?:([1-9]\d*[a-z]?)[.):]?|\(([1-9]\d*[a-z]?)\))$/i.exec(label);
    const value=match ? (match[1] || match[2]) : undefined;
    return matchCase ? value : value?.toLowerCase();
}

// Only a unique printed label on the same source page is useful context.
// Do not infer the source from today's order or copy a key into the prompt.
function relatedQuestion(item,questions,phrase,cropSources,{draft,sameSavedSource,confirmedSource}={},self=false) {
    const number=/(\d+[a-z]?)$/i.exec(phrase)?.[1];
    if (!number || !item.worksheetImport || !questions.includes(item) ||
        !Number.isInteger(item.sourcePage) || item.sourcePage<1 || typeof item.sourceLabel!=='string' ||
        !item.sourceLabel.trim() || item.sourceDetached || item.qid || draft?.published) return;
    const source=cropSources?.get(item);
    const matches=questions.filter(q=>q.worksheetImport && q.sourceLabel===item.sourceLabel &&
        q.sourcePage===item.sourcePage && printedNumber(q.title)===number.toLowerCase() &&
        cropSources?.get(q)===source);
    const row=matches[0];
    if (matches.length!==1 || (row===item)!==self || row.sourceDetached || row.qid || row.title.split(' · ').length!==2 ||
        typeof row.prompt!=='string' || (!self && !row.prompt.trim()) || keyHeading.test(row.prompt)) return;
    if (source && (self || confirmedSource) && (confirmedSource?.(item)!==source || confirmedSource?.(row)!==source)) return;
    if (!source && draft?.sourceLinks!=null && (!Array.isArray(draft.sourceLinks) ||
        (draft.sourceLinks.length && !sameSavedSource?.(self?[item]:[row,item])))) return;
    return row;
}

export function relatedPrompt(item,questions,phrase,cropSources,ownership) {
    return relatedQuestion(item,questions,phrase,cropSources,ownership)?.prompt;
}

function ownNumber(item,phrase) {
    const number=printedNumber(item.title,true);
    return !!number && /(\d+[a-z]?)$/i.exec(phrase)?.[1]===number;
}

// A printed number can identify the card but cannot identify a part
// after splitting. Offer only public prompts and let the teacher choose.
export function selfPartPrompts(item,questions,cropSources,ownership) {
    if (item.type!=='multipart' || item.bestOf || !Array.isArray(item.parts)) return [];
    const ref=questionReference(item);
    if (ref?.part===undefined) return [];
    const target=item.parts[ref.part];
    const text=target.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/g,'\n');
    const end=ref.start+ref.length, phrase=text.slice(ref.start,end);
    if (!ownNumber(item,phrase) || /^(?:\.\d|\s*[-–—/]\s*\d)/u.test(text.slice(end)) ||
        !relatedQuestion(item,questions,phrase,cropSources,ownership,true)) return [];
    const local=part=>part && !part.sourceDetached && !part.qid && !Object.hasOwn(part,'pin') &&
        (!cropSources?.has(part) || cropSources.get(part)===cropSources.get(item)) &&
        (part.sourceLabel===undefined || part.sourceLabel===item.sourceLabel) &&
        (part.sourcePage===undefined || part.sourcePage===item.sourcePage) &&
        typeof part.prompt==='string' && !!part.prompt.trim() && [...part.prompt].length<=2000 &&
        !keyHeading.test(part.prompt) && !/\b(?:answer key|teacher key|correct answer|(?:answers?|solutions?|rubric)\s*[:=])/iu.test(part.prompt);
    if (!local(target)) return [];
    const choices=[];
    item.parts.forEach((part,index)=>{
        if (part!==target && local(part) && !questionReference({worksheetImport:true,prompt:part.prompt}))
            choices.push({index,prompt:part.prompt});
    });
    return choices;
}

// Only plain strings in a native table are public givens. Never stringify
// an answer object, including its label, selected option or accepted forms.
export function printedTableGivens(prior) {
    const rows=prior?.type==='table' && prior.table?.rows;
    if (!Array.isArray(rows) || rows.length<2 || rows.length>41 || !Array.isArray(rows[0])) return [];
    const width=rows[0].length;
    if (!width || width>12 || rows.some(row=>!Array.isArray(row) || row.length!==width) ||
        rows[0].some(cell=>typeof cell!=='string')) return [];
    const clean=s=>s.trim().replace(/\s+/g,' ');
    for (const row of rows) for (const cell of row) {
        if (typeof cell!=='string') continue;
        if (cell.length>600 || [...cell].length>300 || keyHeading.test(cell) ||
            /\b(?:answer key|correct answer|teacher key)s?\b/iu.test(clean(cell)) ||
            (row!==rows[0] && /^(?:answers?|solutions?)$/iu.test(clean(cell)))) return [];
    }
    const headers=rows[0].map(clean), names=headers.map(h=>h.toLowerCase());
    const result=[];
    for (let r=1;r<rows.length;r++) {
        const facts=[];
        rows[r].forEach((cell,c)=>{
            if (typeof cell!=='string' || !cell.trim() || /_{2,}|\[blank\]|^\s*\?+\s*$/iu.test(cell) ||
                /^(?:answers?|solutions?)$/iu.test(headers[c])) return;
            const repeated=names.indexOf(names[c])!==names.lastIndexOf(names[c]);
            const heading=headers[c] ? headers[c]+(repeated?' (column '+(c+1)+')':'') : 'Column '+(c+1);
            facts.push(heading+': '+clean(cell));
        });
        if (facts.length) result.push({row:r,text:'Row '+r+'. '+facts.join(' · ')});
    }
    return result;
}

// A teacher chooses the givens and edits a detached copy. Never copy the
// entire source item or insert the answer to the previous problem.
export function checkRewrittenPrompt(original,text) {
    if (!text.trim()) return 'Write the question students should answer.';
    if ([...text].length>2000) return 'Shorten the prompt to 2,000 characters or fewer.';
    if (keyHeading.test(text)) return 'Remove the answer or solution heading from the student prompt.';
    const slots=s=>(s.match(/_{2,}|\[blank\]/gi)||[]).length;
    if (slots(text)!==slots(original)) return 'Keep the same number of answer blanks. Change the fields separately in the editor.';
    if (questionReference({worksheetImport:true,prompt:text}))
        return 'Replace the reference with the information students need.';
    return '';
}

// Mirror the narrow generated wrapper in stemStudioRecoverExerciseContexts.
// Expired checks cannot authorize a change. This proposal uses only text
// already in the student's prompt and still requires a separate Apply.
const plainFields=new Set(['title','type','prompt','points','worksheetImport','sourcePage','sourceLabel',
    'referenceKey','sourceWarning','approved','answerCheck','answerSeal','sourceCheck',
    'verified','answerVerified','verification']);
export function contextSuggestion(item,prior,questions) {
    if (!prior || !Number.isInteger(item.sourcePage) || item.sourcePage<1 ||
        prior.sourcePage!==item.sourcePage || prior.sourceLabel!==item.sourceLabel ||
        typeof item.sourceLabel!=='string' || !questions.includes(prior) ||
        questions.indexOf(prior)>=questions.indexOf(item) || prior.sourceWarning ||
        !['Check the reference to another problem and include its required information here.',
            'Check the referenced exercise and include any missing information before assigning.',''].includes(item.sourceWarning??'')) return;
    for (const row of [prior,item]) {
        if (row.worksheetImport!==true || row.type!=='essay' || row.approved ||
            !Number.isInteger(row.points) || row.points<1 || row.points>9998 ||
            typeof row.referenceKey!=='string' || !row.referenceKey.trim() || typeof row.prompt!=='string' ||
            /^(?:\?+|_{2,}|\[blank\]|null|\[\]|\{\}|review|unknown|undetermined|not enough information)$/iu.test(row.referenceKey.trim()) ||
            Object.keys(row).some(k=>!plainFields.has(k)) || pageReference(row)) return;
    }
    const title=/^([^·\r\n]+) · ([1-9]\d*[a-z]?)$/iu.exec(item.title);
    const header=/^Context from exercise ([1-9]\d*[a-z]?) \(for reference only\)\n/u.exec(item.prompt);
    if (!title || !header || !item.sourceLabel.endsWith(' · '+title[1]) ||
        prior.title!==title[1]+' · '+header[1] || item.prompt.split('\n\nQuestion\n').length!==2) return;
    for (const label of [header[1],title[2]]) {
        const owners=questions.filter(q=>q.sourcePage===item.sourcePage && q.sourceLabel===item.sourceLabel &&
            printedNumber(q.title)===label.toLowerCase());
        if (owners.length!==1) return;
    }
    const prefix=header[0]+prior.prompt+'\n\nQuestion\n';
    if (!item.prompt.startsWith(prefix) || [...item.prompt].length>2000 || [...prior.prompt].length<24 || [...prior.prompt].length>1800 ||
        !/\p{L}{2,}(?:\s+\p{L}{2,}){2}/u.test(prior.prompt) || (prior.prompt.match(/\b\d+(?:[.,]\d+)?/gu)||[]).length<2 ||
        /_{2,}|\[blank\]|\||\b(?:answers?|solutions?|results?|responses?|work|calculations?|previous(?:ly)?|earlier|prior|your|you)\b/iu.test(item.prompt) ||
        /\b(?:obtained|found|computed|derived|recorded|determined|calculated|reported|steps?|parts?)\b/iu.test(item.prompt) ||
        /\b(?:diagrams?|figures?|images?|charts?|graphs?|plots?|tables?|pictures?|data|drawings?|shown)\b/iu.test(item.prompt) ||
        /\b(?:above|below|overleaf|pages?|passage|missing|insufficient|unknown|undetermined|unspecified|not enough)\b/iu.test(item.prompt)) return;
    const request=item.prompt.slice(prefix.length);
    const citation=/\bin\s+(?:problem|exercise|question)\s*#?\s*([1-9]\d*[a-z]?)\b/iu.exec(request);
    if (!citation || citation[1].toLowerCase()!==header[1] ||
        !/\b(?:what|where|how|why|when|which|who|find|give|calculate|determine|state|explain|estimate|describe|write|solve)\b|\?/iu.test(request)) return;
    const replacement=citation[0].startsWith('I')?'In the context above':'in the context above';
    const revised=request.slice(0,citation.index)+replacement+request.slice(citation.index+citation[0].length);
    if (/#\s*\d|\b(?:q\.?|parts?|questions?|exercises?|problems?)\s*(?:no\.?|number)?\s*\d/iu.test(prior.prompt+'\n'+revised) ||
        checkRewrittenPrompt(item.prompt,prefix+revised)) return;
    return {text:prefix+revised,start:prefix.length+citation.index,length:replacement.length};
}

export function referenceTool({root,item,state,approval,review,promptInput,card,button,node,field,cropSources,
    clearReview,sameSavedSource,confirmedSource}) {
    let group, heading, mark, related, summary, context;
    const ownership=()=>({draft:state.draft,sameSavedSource,confirmedSource});
    const owner=phrase=>relatedQuestion(item,state.draft.questions,phrase,cropSources,ownership());
    const siblings=()=>selfPartPrompts(item,state.draft.questions,cropSources,ownership());
    const target=ref=>ref.part===undefined?promptInput:
        card.querySelector('.studio-parts')?.children[ref.part]?.querySelector('[data-review-field="prompt"]');
    function select() {
        const ref=questionReference(item);
        if (!ref) return;
        const input=target(ref);
        if (!input) return;
        input.focus({preventScroll:true});
        input.setSelectionRange(ref.start,ref.start+ref.length);
        input.scrollIntoView({block:'center'});
    }
    function rewrite() {
        const ref=questionReference(item);
        const input=ref && target(ref);
        if (!input || !input.isConnected || !context.textContent || state.draft.published || state.busy) return;
        const original=input.value, snapshot=JSON.stringify(item), phrase=mark.textContent;
        const self=ownNumber(item,phrase), parts=self?siblings():[];
        const draft=state.draft, prior=self?item:owner(phrase);
        if (original.slice(ref.start,ref.start+ref.length)!==phrase ||
            (self ? !parts.length : !prior || prior.prompt!==context.textContent)) return refresh();
        const file=cropSources?.get(item);
        const provenance=JSON.stringify([prior,draft.sourceLinks]);
        const propose=()=>!self && ref.part===undefined && original===item.prompt &&
            (!file || confirmedSource?.(item)===file) && contextSuggestion(item,prior,draft.questions);
        const suggestion=propose();
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-rebuild';
        const title='Rewrite '+(ref.part===undefined?'question':'part '+(ref.part+1))+' with context';
        dialog.setAttribute('aria-label',title);
        dialog.onclose=()=>dialog.remove();
        node('h2',title,dialog);
        node('p','Select only the facts students need. Check the original for figures, then finish the wording below.',dialog);
        let partPicker;
        if (self) {
            const choices={'':'Choose a part'};
            for (const {index} of parts) choices['p'+index]='Part '+(index+1);
            partPicker=field(dialog,'Source part','',choice=>{
                if (stale()) return;
                const chosen=parts.find(p=>'p'+p.index===choice);
                given.value=chosen?.prompt??'';
                given.setSelectionRange(0,0);
                insert.disabled=!chosen;
                validate();
            },{choices});
            partPicker.setAttribute('aria-label','Source part');
        }
        const given=field(dialog,self?'Selected part prompt':'Related student prompt',self?'':prior.prompt,null,{rows:4});
        given.readOnly=true;
        function insertSelection(from) {
            if (stale()) return;
            const selection=from.value.slice(from.selectionStart,from.selectionEnd).trim();
            if (!selection) {
                warning.textContent=from===given ? 'Select the text to use in the related prompt first.' :
                    'Select a row or highlight the table facts to use first.';
                from.focus();
                return;
            }
            const start=next.selectionStart, end=next.selectionEnd;
            const before=next.value.slice(0,start), after=next.value.slice(end);
            const join=from!==given && rows.some(r=>before.endsWith(r.text)) && rows.some(r=>selection.startsWith(r.text));
            const text=join?'\n'+selection:selection;
            if (text.length>4000 || [...(before+text+after)].length>2000) {
                warning.textContent='Select fewer facts or shorten the wording to fit 2,000 characters.';
                return;
            }
            const normalize=s=>s.trim().replace(/\s+/g,' ');
            const existing=[before,after].map(normalize);
            if (selection.split('\n').some(line=>/\s/.test(line.trim()) && existing.some(s=>s.includes(normalize(line))))) {
                warning.textContent='Some of that text is already in the revised prompt. Select only the missing facts.';
                return;
            }
            next.setRangeText(text,start,end,from===given?'select':'end');
            next.focus();
            validate();
        }
        const insert=button('Insert selected text',dialog,()=>insertSelection(given));
        insert.disabled=self;
        const rows=printedTableGivens(prior);
        let insertFacts;
        if (rows.length) {
            node('p','Only printed givens are shown. Select rows or highlight the facts students need. Check any omitted cells against the original.',dialog);
            const all=rows.map(r=>r.text).join('\n');
            const choices={'':'Highlight text or choose rows',all:'All rows with givens'};
            for (const {row} of rows) choices['r'+row]='Row '+row;
            const picker=field(dialog,'Select table facts','',choice=>{
                facts.value=rows.find(r=>'r'+r.row===choice)?.text ?? all;
                facts.focus();
                facts.setSelectionRange(0,choice?facts.value.length:0);
            },{choices});
            const facts=field(dialog,'Printed table givens',all,null,{rows:5});
            facts.readOnly=true;
            insertFacts=button('Insert selected givens',dialog,()=>insertSelection(facts));
            picker.setAttribute('aria-label','Select table facts');
        }
        let suggest;
        if (suggestion) {
            node('p','The earlier prompt is already included. Replace only the question reference below, then check the wording.',dialog);
            suggest=button('Use the included context',dialog,()=>{
                if (next.value!==original || stale()) return;
                next.value=suggestion.text;
                next.focus();
                next.setSelectionRange(suggestion.start,suggestion.start+suggestion.length);
                validate();
            });
        }
        const next=field(dialog,'Revised student prompt',original,validate,{rows:6});
        next.autofocus=true;
        node('p','The answer and point value stay the same. Check both before approving.',dialog);
        const warning=node('p',null,dialog);
        warning.setAttribute('role','status');
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button('Cancel',actions,()=>dialog.close());
        function stale() {
            if (!input.isConnected || state.busy || state.draft!==draft || draft.published || target(ref)!==input ||
                !draft.questions.includes(item) || original!==input.value || snapshot!==JSON.stringify(item) ||
                (self ? JSON.stringify(siblings())!==JSON.stringify(parts) : owner(phrase)!==prior) ||
                cropSources?.get(item)!==file || provenance!==JSON.stringify([prior,draft.sourceLinks]) ||
                (suggestion && propose()?.text!==suggestion.text)) {
                warning.textContent='A question changed. Close this window and check both prompts again.';
                apply.disabled=insert.disabled=true;
                if (partPicker) partPicker.disabled=true;
                if (insertFacts) insertFacts.disabled=true;
                if (suggest) suggest.disabled=true;
                return true;
            }
            return false;
        }
        const apply=button('Apply prompt',actions,()=>{
            if (stale() || !validate()) return;
            dialog.close();
            input.value=next.value.trim();
            input.dispatchEvent(new Event('input',{bubbles:true}));
            input.focus({preventScroll:true});
            input.scrollIntoView({block:'center'});
        });
        function validate() {
            if (insert.disabled) {
                if (partPicker && !partPicker.disabled) warning.textContent='Choose the intended part and check its printed givens.';
                apply.disabled=true;
                return false;
            }
            if (suggest) suggest.disabled=next.value!==original;
            warning.textContent=checkRewrittenPrompt(original,next.value);
            apply.disabled=!!warning.textContent;
            return !apply.disabled;
        }
        validate();
        dialog.showModal();
        next.setSelectionRange(ref.start,ref.start+ref.length);
    }
    function refresh() {
        const ref=questionReference(item);
        holdApproval(approval,'question',!!ref);
        if (!ref) {
            group?.remove();
            return;
        }
        if (item.verified || item.answerVerified || item.approved || item.answerSeal ||
            item.answerCheck || item.verification || item.sourceCheck || approval.checked) clearReview();
        if (!group) {
            group=node('div');
            heading=node('strong',null,group);
            heading.setAttribute('role','status');
            const text=node('p','Replace “',group);
            mark=node('mark',null,text);
            text.append('” with the facts or directions students need. Questions can appear in another order.');
            button('Select reference in prompt',group,select);
            related=node('details',null,group);
            summary=node('summary',null,related);
            context=node('p',null,related);
            context.style.whiteSpace='pre-wrap';
            node('p','Check the original for diagrams or other givens. Leave the earlier answer out of the new prompt.',related);
            button('Rewrite with context…',related,rewrite).setAttribute('aria-haspopup','dialog');
        }
        if (!group.parentElement) review.prepend(group);
        const row=ref.part===undefined?item:item.parts[ref.part];
        const phrase=row.prompt.replace(/\r\n?/g,'\n').slice(ref.start,ref.start+ref.length);
        const self=ownNumber(item,phrase);
        const title=(ref.part===undefined?'Question':'Part '+(ref.part+1))+(self ?
            ' refers to this question’s own printed number. Check which part was intended.' :
            ' needs information from another question');
        if (heading.textContent!==title) heading.textContent=title;
        if (mark.textContent!==phrase) mark.textContent=phrase;
        const label=self?'Check the other parts':'Check the related student prompt';
        if (summary.textContent!==label) summary.textContent=label;
        const prompt=self ? (siblings().length?'Choose the intended part in the rewrite window.':'') : owner(phrase)?.prompt;
        if (context.textContent!==(prompt || '')) {
            related.open=false;
            context.textContent=prompt || '';
        }
        related.hidden=!prompt;
    }
    root.addEventListener('studio-upload-linked',refresh);
    card.addEventListener('studio-remove',()=>root.removeEventListener('studio-upload-linked',refresh),{once:true});
    refresh();
    return refresh;
}
