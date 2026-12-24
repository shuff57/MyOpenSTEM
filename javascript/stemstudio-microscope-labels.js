import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {pinHundredths} from './stemstudio-pins.js?v=8';
import {nativeAnswer} from './stemstudio-label-activity.js?v=12';

// Names for the same component, never a guess about which arrow points
// to it. Keep the lens separate from its tube and the stage from its slide.
// https://www.isu.edu/biology/biolab/instructor-training/technology/microscopes/
// https://pressbooks.hcfl.edu/microlabmanual/chapter/exercise-4-the-light-microscope/
const names=[
    ['ocular lens','eyepiece'],['ocular lenses','eyepieces'],
    ['objective lens','objective'],['objective lenses','objectives'],
    ['revolving nosepiece','turret'],['illuminator','light source'],
    ['coarse adjustment knob','coarse focus knob','coarse focusing knob'],
    ['fine adjustment knob','fine focus knob','fine focusing knob'],
    ['microscope slide','slide'],['eyepiece tube','ocular tube'],['power switch','on/off switch']
];
const normalize=value=>typeof value==='string'?nativeAnswer(value).normalize('NFKC').toLowerCase():'';
// Require a student-visible label task, not a title or upload name. Additional
// instructions (word banks, exact spelling, comparisons) need teacher edits.
const caption=/^(?:(?:label|identify|name) (?:the )?)?(?:(?:parts|structures|components) of (?:a |the )?(?:compound |light )?microscope|(?:compound |light )?microscope (?:parts|structures|components))(?: worksheet| diagram)?[.!:]?$/;
const marker=/^(?:(?:label |#)?(?:[a-z]|[1-9]\d?)|(?:left|right) (?:blank|box|label), (?:first|second|third|[a-z-]+th) from top)[.):]?\s*___$/;
// A singular/plural or qualified version elsewhere can indicate two arrows
// requiring different terms. It is grounds to skip, never to award credit.
const family=word=>word.replace(/lenses$/,'lens').replace(/(eyepiece|objective)s$/,'$1');
function ambiguous(group,other) {
    if (group.some(term=>family(term)===family(other))) return true;
    if (group.includes('turret')) return /\b(?:nosepiece|turret)\b/.test(other);
    if (group.includes('power switch')) return /\bswitch\b/.test(other);
    return false;
}

export function microscopeTerms(item) {
    const parts=item?.parts,layout=item?.responseLayout;
    if (item?.worksheetImport!==true || item.type!=='multipart' || !item.diagram?.id || item.diagram.labels ||
        item.qid || item.bestOf || item.variants || !caption.test(normalize(item.prompt)) ||
        !Array.isArray(parts) || parts.length<2 || parts.length>26 ||
        layout?.owner!==0 || !Array.isArray(layout.fields) || layout.fields.length!==parts.length ||
        layout.fields.some(f=>f?.kind!=='label') || (layout.cropId && layout.cropId!==item.diagram.id)) return [];
    const labels=new Set(),pins=new Set(),boxes=new Set(),keys=[];
    for (const [index,part] of parts.entries()) {
        const prompt=normalize(part?.prompt);
        if (part?.type!=='string' || !marker.test(prompt) || !normalize(part.blankanswer)) return [];
        const location=prompt.replace(/^(?:label |#)/,'').replace(/[.):]?\s*___$/,'')
            .replace(/ (blank|box|label), /,' ');
        if (part.pin) {
            const x=pinHundredths(part.pin.x),y=pinHundredths(part.pin.y);
            if (x===null || y===null || pins.has(x+','+y)) return [];
            pins.add(x+','+y);
        }
        const box=layout.fields[index].box;
        if (!Array.isArray(box)) return [];
        if (box.length) {
            if (box.length!==4 || boxes.has(box.join())) return [];
            boxes.add(box.join());
        }
        if (labels.has(location)) return [];
        labels.add(location);
        keys.push([part.blankanswer,part.blankalt1,part.blankalt2].map(normalize));
    }
    const offers=[];
    for (const [index,part] of parts.entries()) {
        // Don't second-guess teacher additions, capitalization or constraints.
        if (part.blankalt1 || part.blankalt2 || part.casesensitive || part.variants) continue;
        const group=names.find(g=>g.includes(keys[index][0]));
        if (!group || keys.some((values,j)=>j!==index && values.some(v=>ambiguous(group,v)))) continue;
        const alternate=group.find(term=>term!==keys[index][0]);
        offers.push({index,alternate});
    }
    return offers;
}

export function offerMicroscopeTerms({item,card,state,node,button,active,review,changed}) {
    if (!item.worksheetImport || item.type!=='multipart' || state.draft.published ||
        !Array.isArray(item.responseLayout?.fields) || !item.responseLayout.fields.every(f=>f?.kind==='label')) return;
    const panel=node('details',null,card);
    panel.className='studio-expression-review studio-microscope-terms';
    node('summary','Review alternate microscope names',panel);
    const body=node('div',null,panel);
    const refresh=()=>{
        panel.open=false;
        body.replaceChildren();
        panel.hidden=!microscopeTerms(item).length;
    };
    refresh();
    for (const event of ['input','change','studio-edit']) card.addEventListener(event,e=>{
        if (!panel.contains(e.target)) queueMicrotask(refresh);
    });
    panel.ontoggle=()=>{
        body.replaceChildren();
        if (!panel.open || !active()) return;
        const entries=microscopeTerms(item);
        if (!entries.length) return refresh();
        const snapshot=JSON.stringify(item);
        node('p','Check the arrows first. Selected names will earn full credit alongside the current answers. Review the question again after applying.',body);
        const check=(text)=>{
            const label=node('label',null,body);
            label.className='studio-inline';
            label.style.minHeight='44px';
            const input=node('input',null,label);
            input.type='checkbox';
            input.style.cssText='width:auto;min-height:0;flex:none';
            node('span',text,label);
            return input;
        };
        const all=entries.length>1 && check('Select all '+entries.length+' suggestions');
        const choices=entries.map(({index,alternate})=>{
            const part=item.parts[index];
            const spot=part.prompt.replace(/[.):]?\s*___\s*$/,'');
            return check('Part '+(index+1)+' ('+spot+') · Also accept “'+alternate+'” for “'+part.blankanswer+'”');
        });
        const status=node('p',null,body);
        status.setAttribute('role','status');
        const apply=button('Apply selected names',body,()=>{
            if (!active() || JSON.stringify(item)!==snapshot || !body.contains(apply)) return refresh();
            const parts=item.parts.slice();
            let count=0;
            entries.forEach(({index,alternate},i)=>{
                if (choices[i].checked) {
                    parts[index]={...parts[index],blankalt1:alternate};
                    ++count;
                }
            });
            if (!count) return;
            const questions=state.draft.questions.map(q=>q===item?{...q,parts}:q);
            if (!fitsDraft({...state.draft,questions},state.draftRev)) {
                status.textContent='This change would exceed the draft size limit. Move some questions into another draft.';
                return;
            }
            review();
            item.parts=parts;
            changed();
        });
        apply.disabled=true;
        body.oninput=event=>event.stopPropagation();
        body.onchange=event=>{
            event.stopPropagation();
            if (event.target===all) for (const choice of choices) choice.checked=all.checked;
            const count=choices.filter(c=>c.checked).length;
            if (all) {
                all.checked=count===choices.length;
                all.indeterminate=!!count && !all.checked;
            }
            apply.disabled=!count;
        };
    };
}
