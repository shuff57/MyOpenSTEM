// A private checkpoint for newly changed illustrations. Keep it on the
// question so replacing or removing the diagram cannot discard the warning.
import {nativeSettings} from './stemstudio-native.js';

const punnett=['Tt','Tt','T','t','T','t'];
const positions=['Upper left','Upper right','Lower left','Lower right'];
const color=key=>/^#[0-9a-f]{3,8}$/i.test(key);

// A palette can distinguish data series, or the question may name a
// color in the directions, an answer, a label bank or the accessible text.
// Do not treat stored paint codes or library metadata as color references.
const colorCue=/\b(?:colou?r(?:s|ed|ing)?|hue|shad(?:e[ds]?|ing)|darker|lighter|black|white|gr[ae]y|red|orange|yellow|green|blue|purple|violet|indigo|pink|brown|teal|cyan|magenta|navy|turquoise|gold|silver)\b|#[\da-f]{6}\b/i;
function colorMatters(source,{diagram,title,sourceLabel,librarySection,...question}) {
    if (['transformations','coordinate-grid','number-line'].includes(source)) return true;
    const namesColor=value=>typeof value==='string'?colorCue.test(value):
        value && typeof value==='object' && Object.values(value).some(namesColor);
    return namesColor(diagram.alt) || namesColor(diagram.labels) || namesColor(question);
}

function meaningChanged(item,source,before,after,controls) {
    const initial=key=>color(key)?key:controls?.[key]?.[3] ?? (source==='native-punnett'?punnett[key]:
        nativeSettings[source]?.find(row=>row[0]===key)?.[2]);
    for (const key of new Set([...Object.keys(before),...Object.keys(after)])) {
        const from=before[key]??initial(key),to=after[key]??initial(key);
        if (from===to) continue;
        const paint=color(key) || controls?.[key]?.[1]==='color';
        if (paint && String(from).toLowerCase()===String(to).toLowerCase()) continue;
        const slides=key==='color' && controls?.color?.[0]==='Color (for slides)';
        if ((paint || slides) && !colorMatters(source,item)) continue;
        return true;
    }
    return false;
}

// Re-key only known exercises. Settings such as a time axis, replacement
// unit labels or a different cross require the teacher's own interpretation.
function reading(source,params) {
    const keys=Object.keys(params).filter(k=>!color(k));
    if (source==='native-punnett') {
        if (keys.some(k=>!/^[0-5]$/.test(k))) return;
        const [top,left,a,b,c,d]=punnett.map((v,i)=>params[i]??v);
        if (top==='Tt' && left==='Tt' && [a,b,c,d].every(v=>v==='t'||v==='T') && a!==b && c!==d)
            return {source,columns:a+b,rows:c+d};
    } else if (source==='waves' || source==='native-wave') {
        const native=source==='native-wave';
        const allowed=native?['wavelength','amplitude']:['wl','amp','color'];
        const wl=params[native?'wavelength':'wl']??4;
        const amp=params[native?'amplitude':'amp']??3;
        if (keys.every(k=>allowed.includes(k)) && Number.isFinite(amp) && amp>=0.1 && amp<=(native?5:100) &&
            Number.isFinite(wl) && wl>=(native?0.5:0.1) && wl<=(native?6:100) && Number.isInteger(wl*10))
            return {source,wl,amp};
    }
}

function cells({columns,rows}) {
    if (![columns,rows].every(s=>s==='Tt'||s==='tT')) return;
    return positions.map((_,i)=>columns[i%2]===rows[i>>1]?columns[i%2].repeat(2):'Tt');
}

function matches(item,prior) {
    if (!prior || !item.diagram || item.variants || item.worksheetImport || item.referenceKey ||
        item.diagram.bookReview || item.diagram.bookRecipe) return false;
    if (prior.source==='native-punnett') {
        const expected=cells(prior);
        return expected && item.type==='multipart' && Array.isArray(item.parts) && item.parts.length===4 &&
            item.prompt==='Cross Tt × Tt. Enter each genotype or drag a label to each cell.' &&
            item.diagram.labels==='Tt, tt, TT' && item.parts.every((part,i)=>
                part?.type==='string' && part.casesensitive==='1' && !part.referenceKey &&
                part.prompt===positions[i]+' ___' && part.pin?.x===(i%2?79:46) && part.pin?.y===(i<2?47:79) &&
                part.blankanswer===expected[i] && !part.blankalt2 &&
                (part.blankalt1??'')===(expected[i]==='Tt'?'tT':''));
    }
    return ['waves','native-wave'].includes(prior.source) && Number.isFinite(prior.wl) &&
        item.type==='number' && ['Enter the wavelength in meters.','Find the wavelength in meters.'].includes(item.prompt) &&
        item.number===String(prior.wl) && !item.units && !item.requireunits;
}

export function markFigureAnswerReview(item,edit) {
    // Imported questions have a separate mandatory worksheet review.
    if (item.worksheetImport || item.removedBookFigure || item.diagram?.bookReview || item.type==='essay' ||
        (item.type==='multipart' && item.parts?.every(p=>p.type==='essay'))) return;
    const {source,params,controls}=edit || {};
    if (source && params && item.diagram && source===(item.diagram.source || item.diagram.id)) {
        const before=item.diagram.params || {};
        if (!meaningChanged(item,source,before,params,controls)) return;
        // Repeated edits before review must compare against the last key,
        // not against the immediately preceding (unconfirmed) picture.
        const prior=Object.hasOwn(item,'figureAnswerReview')?item.figureAnswerReview:reading(source,before);
        if (prior?.source===source && matches(item,prior)) {
            item.figureAnswerReview=prior;
            return;
        }
    }
    item.figureAnswerReview=true;
}

function description(state,detailed) {
    if (state.source!=='native-punnett') {
        const position=n=>Number((state.wl*n/4).toFixed(4));
        if (detailed) return 'Displacement versus distance. Crests at '+position(1)+' m and '+position(5)+' m reach '+state.amp+' cm.';
        return 'Wave with adjacent crests at '+position(1)+' and '+position(5)+' meters.';
    }
    const order=s=>s[0]+' then '+s[1];
    return state.columns==='Tt' && state.rows==='Tt'?'Both axes have T then t.':
        'Columns from left to right show '+order(state.columns)+'. Rows from top to bottom show '+order(state.rows)+'.';
}

export function matchingAnswers(item) {
    const prior=item.figureAnswerReview;
    if (!matches(item,prior) || item.diagram.source!==prior.source) return;
    const next=reading(prior.source,item.diagram.params || {});
    if (!next) return;
    const detailed=next.source==='native-wave' && Number.isFinite(prior.amp) && item.diagram.alt===description(prior,true);
    const alt=item.diagram.alt===description(prior,detailed)?description(next,detailed):null;
    if (next.source==='native-punnett') {
        const answers=cells(next);
        if (answers.some((a,i)=>a!==item.parts[i].blankanswer)) return {answers,alt};
    } else if (next.wl!==prior.wl) return {number:String(next.wl),alt};
}

function advice(item,offer) {
    if (offer) return (offer.answers?
        'Rows from left to right would be '+offer.answers.slice(0,2).join(', ')+' and '+offer.answers.slice(2).join(', ')+'. Both Tt and tT will count for Tt.':
        'The wavelength would change from '+item.number+' to '+offer.number+' meters.')+
        (offer.alt?' The matching image description will also update.':' Your description will stay as written.');
    if (item.diagram) {
        const current=reading(item.diagram.source,item.diagram.params || {});
        if (current && !matches(item,current))
            return 'This question uses custom wording, positions or answers. Check the key by hand. Your entries will be kept.';
    }
    return 'The current answers will be used. Edit them if needed.';
}

function useAnswers(item,proposal) {
    if (proposal.answers) item.parts.forEach((part,i)=>{
        part.blankanswer=proposal.answers[i];
        if (part.blankanswer==='Tt') part.blankalt1='tT';
        else delete part.blankalt1;
    });
    else item.number=proposal.number;
    if (proposal.alt) item.diagram.alt=proposal.alt;
    item.figureAnswerReview=true;
}

export function mountFigureAnswerReview({item,card,node,button,active,changed,actions}) {
    let notice,offer,info,intro,apply,confirm;
    function finish() {
        const group=card.parentElement;
        const index=Array.from(group.children).indexOf(card);
        card.dispatchEvent(new Event('studio-edit'));
        changed();
        const replacement=group.children[index];
        const target=replacement?.hidden?group.querySelector('.studio-flagged:not([hidden])'):replacement;
        (target?.querySelector('[data-review-field="figureAnswers"]') ||
            target?.querySelector('[data-review-field="figure"],textarea'))?.focus();
    }
    function refresh() {
        if (!Object.hasOwn(item,'figureAnswerReview')) return;
        if (!notice) {
            notice=node('div');
            actions.after(notice);
            notice.className='studio-book-review';
            node('strong','Check answers after changing the figure',notice);
            intro=node('p',null,notice);
            info=node('p',null,notice);
            const buttons=node('div',null,notice);
            buttons.className='studio-actions';
            apply=button('Use matching answers',buttons,()=>{
                if (!active() || !offer || JSON.stringify(offer)!==JSON.stringify(matchingAnswers(item))) return;
                useAnswers(item,offer);
                finish();
            });
            confirm=button('',buttons,()=>{
                if (!active() || !Object.hasOwn(item,'figureAnswerReview')) return;
                delete item.figureAnswerReview;
                finish();
            });
            card.addEventListener('input',refresh);
            card.addEventListener('change',refresh);
        }
        offer=matchingAnswers(item);
        const note=advice(item,offer);
        const missing=!item.diagram && !item.figure;
        const instructions=missing?'The drawing was removed. Check that students have everything they need and the answers still match.':
            'Review the prompt, image description, answer positions and scoring key before assigning. You can still try the question.';
        const label=missing?'Students can answer without this figure':offer?'Keep my current answers and confirm':'I checked this drawing and its answers';
        if (intro.textContent!==instructions) intro.textContent=instructions;
        // WebKit can cancel a click if an input blur between pointer down
        // and pointer up replaces the text node under the pointer.
        if (info.textContent!==note) info.textContent=note;
        if (confirm.textContent!==label) confirm.textContent=label;
        apply.hidden=!offer;
        delete (offer?confirm:apply).dataset.reviewField;
        (offer?apply:confirm).dataset.reviewField='figureAnswers';
    }
    card.refreshFigureAnswers=(reveal=false)=>{
        refresh();
        if (!notice || !reveal) return;
        // The apply action closes the previous controls while the editor
        // is inert. Return keyboard focus to the new review once it unlocks.
        requestAnimationFrame(()=>{
            if (!active() || (document.activeElement!==document.body && !card.contains(document.activeElement))) return;
            notice.tabIndex=-1;
            notice.focus();
        });
    };
    refresh();
}
