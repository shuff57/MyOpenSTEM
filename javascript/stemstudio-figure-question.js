import {partCents,wholePoints} from './stemstudio-credits.js?v=1';
import {pinHundredths} from './stemstudio-pins.js?v=8';
import {textAnswerPrompt} from './stemstudio-part-answers.js?v=22';
import {promptBlanks} from './stemstudio-review.js?v=37';

// A figure in the picker has no question, key, approval or source evidence.
// Keep the teacher's working fields private. Only project the selected
// scorer, the student directions and the reviewed drawing onto a native item.
const trim=value=>typeof value==='string'?value.trim():'';
const ok=(text,max)=>text && [...text].length<=max;
const validId=value=>typeof value==='string' && /^[a-z0-9-]{1,90}$/.test(value);
const decimal=value=>/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(value) && Number.isFinite(Number(value));
const invalid=(error,field,index)=>({error,field,index});

export function newFigureField(type='number') {
    return {type,answer:'',points:'1',direction:'',variables:'x',tolerance:'0',matchCase:false};
}

export function figureQuestion({diagram,title,prompt,rows}) {
    if (!validId(diagram?.id)) return invalid('Choose an available figure.','image');
    const alt=trim(diagram.alt);
    prompt=trim(prompt);
    if (!ok(prompt,2000)) return invalid('Enter the question in up to 2,000 characters.','prompt');
    if (!ok(alt,500)) return invalid('Describe the figure and the answer locations in up to 500 characters.','alt');
    // A field on a drawing has no value/answer pairs to resolve a variant token.
    const fixed='Replace {{value}} with a fixed value for this figure.';
    if (prompt.includes('{{value}}')) return invalid(fixed,'prompt');
    if (alt.includes('{{value}}')) return invalid(fixed,'alt');
    if (!Array.isArray(rows) || !rows.length || rows.length>26)
        return invalid('Place between 1 and 26 answers.','rows');
    const mixed=rows.some(row=>row.type!=='string');
    if (mixed && rows.length>8)
        return invalid('Use up to eight answers when a field takes a number or an expression.','type',
            rows.findIndex(row=>row.type!=='string'));
    const single=rows.length===1;
    if ((!single || rows[0].type!=='string') && promptBlanks(prompt).next().value)
        return invalid('Remove the blank from the question. The answer fields go on the figure.','prompt');
    const parts=[],positions=new Map();
    let total=0;
    for (const [i,row] of rows.entries()) {
        const fail=(message,field)=>invalid('Answer '+(i+1)+' · '+message,field,i);
        for (const axis of ['x','y','width']) if (row.invalid?.[axis]!==undefined)
            return fail(axis==='width'?'Enter 12–60% with up to two decimal places, or clear the width.':
                'Enter 0–100% with up to two decimal places, or place the field again.',axis);
        const x=pinHundredths(row.pin?.x),y=pinHundredths(row.pin?.y);
        if (x===null || y===null) return fail('Choose a position on the figure.','pin');
        const at=x+','+y;
        if (positions.has(at)) return fail('Move this field away from answer '+positions.get(at)+'.','pin');
        positions.set(at,i+1);
        const pin={x:x/100,y:y/100};
        if (row.pin.width!==undefined) {
            const width=pinHundredths(row.pin.width);
            if (width===null || width<1200 || width>6000)
                return fail('Choose a width from 12% to 60%, or clear the width.','width');
            pin.width=width/100;
        }
        const cents=partCents(row.points);
        if (!cents) return fail('Enter positive points with up to two decimal places.','points');
        total+=cents;
        const answer=trim(row.answer);
        if (!answer) return fail('Enter the correct answer.','answer');
        if (answer.includes('{{value}}')) return fail(fixed,'answer');
        if (trim(row.direction).includes('{{value}}')) return fail(fixed,'direction');
        let instruction=[single?prompt:'',trim(row.direction)].filter(Boolean).join('\n');
        if (row.type!=='string' && promptBlanks(instruction).next().value)
            return fail('Remove the extra blank from the field directions.','direction');
        const part={type:row.type,pin,points:cents/100};
        if (row.type==='number') {
            part.number=answer.replaceAll('−','-');
            if (!decimal(part.number)) return fail('Enter a number without a unit.','answer');
            const tolerance=trim(row.tolerance);
            if (tolerance!=='' && (!decimal(tolerance) || Number(tolerance)<0))
                return fail('Enter 0 for exact, a positive tolerance or leave it blank.','tolerance');
            if (tolerance) part.tolerance=tolerance;
            instruction||='Enter the number.';
        } else if (row.type==='string') {
            if (!ok(answer,120)) return fail('Use up to 120 characters for the answer.','answer');
            if (/\s\*or\*\s/i.test(answer)) return fail('Enter one answer. Add alternate answers on the saved question.','answer');
            part.blankanswer=answer;
            if (row.matchCase) part.casesensitive='1';
            instruction=instruction?textAnswerPrompt(instruction):'___';
            if (!instruction) return fail('Use at most one blank per text field.',single?'prompt':'direction');
        } else if (row.type==='numfunc') {
            if (!ok(answer,250)) return fail('Use up to 250 characters for the expression.','answer');
            part.expression=answer;
            const vars=trim(row.variables).split(',').map(trim);
            if (vars.length>3 || new Set(vars).size!==vars.length || vars.some(v=>!/^[a-zA-Z]$/.test(v) || v==='e'))
                return fail('List one to three distinct letters, separated by commas. The letter e is reserved.','variables');
            part.variables=vars.join(',');
            instruction||='Enter the expression.';
        } else return fail('Choose a number, short text or an expression.','type');
        if (!ok(instruction,2000)) return fail('Shorten these directions to fit 2,000 characters.',single?'prompt':'direction');
        part.prompt=instruction;
        parts.push(part);
    }
    if (!wholePoints(total/100)) return invalid('Adjust the points to a whole total from 1 to 9,998.','points',rows.length-1);
    const art={id:diagram.id,alt};
    if (diagram.source!==undefined || diagram.params!==undefined) {
        if (!validId(diagram.source) || !diagram.params || typeof diagram.params!=='object' || Array.isArray(diagram.params))
            return invalid('Reopen the figure and choose its student copy again.','image');
        art.source=diagram.source;
        art.params=structuredClone(diagram.params);
    }
    const question=single?parts[0]:{type:'multipart',prompt,points:total/100,parts};
    question.title=[...(trim(title)||'Figure question')].slice(0,254).join('');
    question.diagram=art;
    return {question};
}
