import {angleInstruction} from './stemstudio-angle-answer.js?v=10';
import {measurementInstruction} from './stemstudio-measurement-answer.js?v=6';
import {estimatedReading,partRange} from './stemstudio-numeric-key.js?v=3';

// NumberScorePart checks required significant figures before tolerance.
// Preserve existing drafts, including an inactive tolerance, until the
// teacher explicitly edits a field or chooses which rule to keep.
let sequence=0;

export function validTolerance(raw) {
    if (raw==='') return true;
    const text=String(raw).trim(), value=Number(text);
    return /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(text) &&
        Number.isFinite(value) && value>=0 && (value!==0 || !/[1-9]/.test(text.split(/e/i)[0]));
}

// Match only the directions added by the two conversion tools. In a shared
// prompt a qualified instruction for one part must not constrain its siblings.
function unitConflict(prompt,shared,units,pooled,exact) {
    const instruction=units?angleInstruction:measurementInstruction;
    const plain=text=>text.trim().replace(/\s+/g,' ');
    const lines=shared.split(/\r\n?|\n/).map(plain).filter(Boolean);
    const scoped=/\b(?:part|question)\s+\(?(?:[a-z]|\d+)\b|\bonly\W*$/i;
    const applies=text=>lines.some((line,i)=>line===text && !scoped.test(lines[i-1] || '')) ||
        (' '+plain(prompt)+' ').includes(' '+text+' ');
    if (exact && applies(measurementInstruction))
        return 'The prompt accepts equivalent measurements. Clear the exact unit requirement or revise the directions.';
    if (exact && [...plain(prompt).matchAll(/\bnumber (?:immediately )?followed by (?:the (?:unit )?symbol )?([a-z]{1,3})(?=[.!?,;]| in |$)/giu)]
        .some(match=>match[1]!==units))
        return 'The unit symbol in the prompt differs from Required units. Make both spellings match.';
    if (!applies(instruction)) return '';
    if (units) return 'The prompt asks for a number without the degree sign. Clear Required units or edit the prompt.';
    return pooled?'The prompt requires units. Select all parts to set Required units or edit the prompt.':
        'The prompt requires units. Set Required units or edit the prompt.';
}

// Keep in sync with STEM_STUDIO_UNIT_SYMBOLS. Unsupported expressions
// can still use the existing equivalent-measurements grading rule.
const symbols=new Set('mm cm m km mg g kg mL L s min h mol N J W V A Hz Pa kPa'.split(' '));
export function numberPrecision({card,item,pooled,imported,promptInput,sharedPrompt,node,button,field,invalidateDraft}) {
    const rules=node('details',null,card);
    node('summary',pooled?'Precision':'Units and precision',rules);
    const inputs=node('div',null,rules);
    inputs.className='studio-fields';
    const fields={};
    for (const [name,label] of [['units','Required units'],['tolerance','Absolute tolerance'],['sigfigs','Significant figures']]) {
        if (pooled && name!=='tolerance' && !item[name]) continue;
        fields[name]=field(inputs,label,item[name],value=>{
            item[name]=value;
            refresh();
            invalidateDraft();
        });
    }
    const {tolerance,sigfigs}=fields;
    const key=card.querySelector('[data-review-field="number"]');
    const literal=fields.units && field(rules,'Require this exact unit symbol',item.exactUnit,value=>{
        if (value) item.exactUnit=true;
        else delete item.exactUnit;
        refresh();
        invalidateDraft();
    },{type:'checkbox'});
    const unitHelp=literal && node('p',null,rules);
    tolerance.dataset.tolerance='';
    if (sigfigs) sigfigs.inputMode='numeric';
    const help=node('p',null,rules);
    help.id='studio-precision-'+(++sequence);
    help.setAttribute('aria-live','polite');
    help.style.overflowWrap='anywhere';
    const choices=node('div',null,rules);
    choices.className='studio-actions';
    // Keep the notice visible even with the panel folded after a reload.
    const notice=node('p',null,card);
    notice.className='studio-error';
    notice.id=help.id+'-notice';
    notice.setAttribute('aria-live','polite');
    rules.before(notice);
    const useTolerance=button('Use tolerance only',choices,()=>keep(tolerance,sigfigs));
    const useDigits=button('Use significant figures only',choices,()=>keep(sigfigs,tolerance));
    function keep(active,inactive) {
        if (choices.hidden || !inactive) return;
        inactive.value='';
        // Use the normal field path for approval, multipart navigation and
        // draft history. One deliberate choice should take one Undo.
        inactive.dispatchEvent(new Event('input',{bubbles:true}));
        active.focus();
    }
    function refresh() {
        const value=tolerance.value, digits=sigfigs?.value || '';
        const invalidTolerance=!validTolerance(value);
        const invalidDigits=!!digits && !/^\+?(?:[1-9]|1[0-2])$/.test(digits.trim());
        const conflict=!!digits && !!value;
        const unsupported=pooled && (digits || fields.units?.value);
        const unit=fields.units?.value.trim() || '';
        const exact=literal?.checked;
        const directions=exact && !symbols.has(unit)?'Enter a supported symbol such as mL, kg or cm, or uncheck the exact unit requirement.':
            unitConflict(promptInput.value,sharedPrompt?.value || '',unit,pooled,exact);
        if (literal) {
            literal.parentElement.hidden=!exact && (!symbols.has(unit) || pooled);
            unitHelp.hidden=literal.parentElement.hidden;
            const help=exact && symbols.has(unit)?'Students must type '+unit+' with this capitalization. Other units do not earn credit.':
                exact?'Supported symbols include '+[...symbols].join(', ')+'.':'Equivalent measurements are accepted.';
            if (unitHelp.textContent!==help) unitHelp.textContent=help;
        }
        fields.units?.setAttribute('aria-invalid',String(!!directions));
        if (directions) fields.units?.setAttribute('aria-describedby',notice.id);
        else fields.units?.removeAttribute('aria-describedby');
        tolerance.setAttribute('aria-invalid',String(invalidTolerance));
        sigfigs?.setAttribute('aria-invalid',String(invalidDigits));
        choices.hidden=!conflict;
        useTolerance.disabled=invalidTolerance;
        useDigits.disabled=invalidDigits || !!pooled;
        const precision=unsupported?'Clear required units and significant figures to offer a choice of parts.':
            conflict && !invalidDigits && !invalidTolerance?
                'Significant figures determine the grade. The absolute tolerance is ignored.':
            invalidDigits?'Enter 1 to 12 significant figures or leave the field blank.':
            invalidTolerance?'Enter a nonnegative absolute tolerance or leave it blank.':'';
        notice.textContent=[directions,precision].filter(Boolean).join(' ');
        notice.hidden=!notice.textContent;
        for (const input of [tolerance,sigfigs]) input?.setAttribute('aria-describedby',
            notice.hidden?help.id:notice.id+' '+help.id);
        const single=key && !item.variants && !promptInput.value.includes('{{value}}') && !pooled;
        const range=single && !notice.textContent && !digits && value && !key.value.includes('−') &&
            (!unit || symbols.has(unit)) && partRange(key.value,value,unit);
        help.textContent=conflict?'Choose which rule to keep. This clears the other field.':
            invalidDigits || invalidTolerance?'Correct the highlighted setting before assigning.':
            digits?'Use '+Number(digits)+' significant '+(Number(digits)===1?'figure':'figures')+
                ' in Correct number. Include trailing zeros when needed and tell students how many figures to give.':
            value!==''?(Number(value)===0?(range || 'Require an exact answer.'):
                'Allow an absolute difference of up to '+value.trim()+(unit?' '+unit:'')+'.'+(range?' '+range:'')):
            single && estimatedReading((sharedPrompt?.value||'')+'\n'+promptInput.value)?
                (imported?'Only the exact value is accepted for this estimate. Enter the largest difference to accept.':
                    'This estimate uses the default grading rule. Enter the largest difference to accept, or 0 for an exact answer.'):
            imported?(pooled?'Leave blank for an exact answer, or enter the largest difference to accept.':
                'Leave both blank for an exact answer. To accept close answers, enter an absolute tolerance or a significant figure count.'):
            pooled?'Enter an absolute tolerance. Use 0 for an exact answer or leave blank for the default.':
                'Choose one rule. Enter an absolute tolerance (0 for exact) or a significant figure count. Leave both blank for the default.';
    }
    key?.addEventListener('input',refresh);
    card.addEventListener('input',e=>{
        if (e.target.dataset?.reviewField==='variants') refresh();
    });
    promptInput.addEventListener('input',refresh);
    sharedPrompt?.addEventListener('input',refresh);
    refresh();
}
