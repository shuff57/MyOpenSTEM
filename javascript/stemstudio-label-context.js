import {nativeAnswer} from './stemstudio-label-activity.js?v=12';
import {pinHundredths} from './stemstudio-pins.js?v=8';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';

// Mirrors worksheetlabelcontext.php. Never move a key or picture between cards.
// A title can be renamed or removed and is not visible to the student.
function candidate(item) {
    if (item?.worksheetImport!==true || !['essay','string'].includes(item.type) || item.variants ||
        typeof item.prompt!=='string') return;
    // A teacher can put the label and blank on the same line as the directions.
    const text=item.prompt.trim().replace(/\s+/g,' ');
    const tail=text.match(/ (?:(?:label )?(?:# ?)?([1-9]\d{0,2}) ?[.):] ?)?(?:\[blank\]|_{2,}) ?[.!?]?$/i);
    if (!tail || text.match(/_{2,}|\[blank\]/gi)?.length!==1) return;
    const directions=text.slice(0,tail.index);
    const stem=directions.toLowerCase();
    const marker=!!tail[1] || /\b(?:label|arrow|part|number|line|position|structure|region)\s*#?\s*\d+\b/.test(stem);
    const picture=/\b(?:diagram|drawing|figure(?! of speech)|illustration|image|picture)\b/.test(stem);
    if (!picture && /\b(?:speech|sentence|equation|paragraph)\b/.test(stem)) return;
    const bank=/\bword\s+(?:bank|list)\b/.test(stem) && /\b(?:label|identify|name|fill|blanks?|parts?)\b/.test(stem);
    // Keep the same exceptions as stemStudioNumberedDrawingPrompt.
    const numbered=(picture || /\b(?:numbered|labelled|labeled)\b/.test(stem)) &&
        /\b(?:name|identify|label)\b/.test(stem) &&
        /\b(?:each|every|numbered|labelled|labeled) (?:of the )?(?:part|structure|feature|component|organ|label|region)s?\b/.test(stem) &&
        !/\b(?:word (?:bank|list)|speech|sentence|equation|paragraph|choose|select|optional|bonus|either|any|only|except|skip|letter|points?|marks?|extra credit|functions?|purposes?|explain|describe|compare|justify|discuss|why|draw|sketch|calculate)\b/.test(stem);
    const image=item.diagram?.id ?? item.figure;
    const id=typeof image==='string'?image.trim():'';
    // Short captions such as “Label 1: ___” may omit the word diagram.
    // Only include them when both the drawing and the exact spot are present.
    const direct=item.type==='string' && id && (marker || item.pin) && /\b(?:name|identify|label)\b/.test(stem);
    if (!numbered && !bank && !(marker && picture) && !direct) return;
    const bankDrawing=bank && /\blabel (?:the )?parts of (?:a|an|the) [\p{L} -]+[.]? word (?:bank|list):/u.test(stem);
    // A marker identifies a spot, not the drawing it refers to.
    const missing=!id && (numbered || picture || bankDrawing);
    const located=marker || !!(id && item.pin);
    const number=typeof item.title==='string' && item.title.match(/^Page [1-9]\d* · ([1-9]\d{0,2})$/)?.[1];
    // Compare only single, automatically graded targets. A deliberate written
    // response or a choice among several labels need not have one spelling.
    let slot;
    if (located && id && item.type==='string' &&
        !/\b(?:any|either|choose|select|another|different|one of|or|optional|except)\b/i.test(stem)) {
        const x=pinHundredths(item.pin?.x),y=pinHundredths(item.pin?.y);
        const position=tail[1]?'label '+tail[1]:x!==null && y!==null?'pin '+x+','+y:marker?'prompt':'';
        const diagram=!!item.diagram;
        const accepted=[item.blankanswer,item.blankalt1,item.blankalt2]
            .map(v=>typeof v==='string' || Number.isFinite(v)?nativeAnswer(String(v),{diagram}):'');
        if (position && accepted[0]) slot={position,directions,diagram,bank:item.diagram?.labels??'',
            sensitive:String(item.casesensitive)==='1' || item.casesensitive===true,accepted:accepted.filter(Boolean)};
    }
    return {stem,number,id,missing,located,slot};
}

function conflict(a,b) {
    if (!a || !b || a.position!==b.position || a.directions!==b.directions || a.bank!==b.bank) return false;
    // Diagram keys use StringScorePart's ASCII-only case folding.
    const fold=a.diagram || b.diagram?text=>text.replace(/[a-z]/g,c=>c.toUpperCase()):text=>text.toLowerCase();
    return !a.accepted.some(key=>b.accepted.some(other=>a.sensitive && b.sensitive?
        key===other:fold(key)===fold(other)));
}

function separateTasks(a,b,current,other) {
    if (current.number && other.number && current.number!==other.number) return true;
    // A duplicate may have a new title and point value. Comparing the primary
    // key only disambiguates copies. No private text leaves this check.
    if (a.type!==b.type) return true;
    const key=a.type==='string'?'blankanswer':'referenceKey';
    const left=a[key]??'',right=b[key]??'';
    return left!==right || (!left && (a.title??'')!==(b.title??''));
}

// A grouped label's visible address is the printed number under the shared
// directions, never its position in the parts array.
function* targets(item) {
    if (item?.type!=='multipart') {
        yield item;
        return;
    }
    if (item.worksheetImport!==true || item.variants || item.bestOf!=null ||
        !Array.isArray(item.parts) || item.parts.length>26 || typeof item.prompt!=='string') return;
    const intro=item.prompt.trim().replace(/\s+/g,' ');
    if (!/\b(?:name|identify|label)\b/i.test(intro) ||
        !/\b(?:numbered|labelled|labeled|diagram|drawing|figure|illustration|picture|image)\b/i.test(intro) ||
        /\b(?:sentence|speech|paragraph|equation|either|choose|optional|any|one of)\b/i.test(intro)) return;
    for (const [partIndex,part] of item.parts.entries()) {
        if (!['string','essay'].includes(part?.type) || typeof part.prompt!=='string') continue;
        const label=part.prompt.trim().match(/^(?:label\s+)?#?\s*([1-9]\d{0,2})\s*[.):]?\s*(?:_{2,}|\[blank\])\s*[.!?]?$/i);
        if (label) yield {...part,worksheetImport:true,prompt:intro+' Label '+label[1]+': ___',
            diagram:item.diagram,figure:item.figure,partIndex};
    }
}

export function labelContextProblems(items) {
    const matches=[],positions=new Map();
    for (const [index,item] of items.entries()) {
        for (const target of targets(item)) {
            const current=candidate(target);
            if (!current) continue;
            current.index=index;
            current.part=target.partIndex;
            matches.push(current);
            if (current.slot) {
                const key=current.slot.position;
                if (!positions.has(key)) positions.set(key,[]);
                positions.get(key).push(current);
            }
        }
    }
    const result=new Map();
    for (const current of matches) {
        const {index}=current;
        if (result.has(index)) continue;
        if (current.missing) result.set(index,'figure');
        else if (current.slot) {
            const other=positions.get(current.slot.position).find(row=>
                row!==current && row.id===current.id && conflict(current.slot,row.slot));
            if (other?.index===index) result.set(index,{field:'prompt',first:current.part,part:other.part});
            else if (other) result.set(index,{other:other.index,field:current.slot.position.startsWith('pin ')?'pin':'prompt'});
        } else if (!current.located && matches.some(other=>other.index!==index && current.stem===other.stem &&
            (!current.id || !other.id || current.id===other.id) && separateTasks(items[index],items[other.index],current,other))) {
            result.set(index,'prompt');
        }
    }
    return result;
}

// This hold depends on the whole draft. Changing a sibling must not change
// this question's stored key, approval or Undo history. A direct edit still
// clears the original review through the normal card edit handler.
export function labelApproval({item,card,review,approval,status,node}) {
    let note;
    card.updateLabelContext=(row,issue)=>{
        if (row!==item || (!issue && !note)) return;
        holdApproval(approval,'label',!!issue);
        if (!issue) {
            note.remove();
            note=null;
            approval.checked=!!item.approved && !approval.disabled;
            approval.parentElement.hidden=!!item.verified;
            status.hidden=!(item.answerVerified ?? item.verified);
            return;
        }
        if (!note) {
            note=node('p');
            note.className='studio-error';
            note.setAttribute('role','status');
            review.prepend(note);
        }
        const message=issue==='figure'?'Attach the labeled drawing or rewrite this question so it stands alone.':
            issue==='prompt'?'Students cannot see the title. Identify the label in the student prompt.':
            issue.part!==undefined?'Parts '+(issue.first+1)+' and '+(issue.part+1)+' use the same printed label but accept different answers. Check the label numbers and keys.':
            'Question '+(issue.other+1)+' asks for the same position but accepts a different answer. '+
                'Check the positions and keys. If both answers are valid, add one as an alternate.';
        if (note.textContent!==message) note.textContent=message;
        approval.checked=false;
        approval.parentElement.hidden=false;
        status.hidden=true;
    };
}
