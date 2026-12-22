// A crop may omit the page heading. The answer, apparent shape and
// orientation never establish an angle relationship on their own.
export const angleInstruction='Give the angle in degrees as a number without the degree sign.';
export const angleConditions={
    right:'The outer angle is a right angle.',
    straight:'The angles lie on a straight line.',
    point:'The angles meet around a point.'
};
export const angleTotals={right:90,straight:180,point:360};

// Mirror stemStudioAnglePrompt. A direction must describe the entire
// exercise, not just contain words such as "angle" or "straight line".
const heading=/^(?:in this (?:diagram|figure), )?the (?:outer angle is a right angle|(?:(two|three|four|[234]) )?angles (?:form a right angle|(?:lie on|form) a straight line|meet around a point))\. /i;
const countOf=n=>({two:2,three:3,four:4})[n.toLowerCase()] || Number(n);
const kindOf=line=>/right angle/i.test(line)?'right':/straight line/i.test(line)?'straight':'point';

// Mirrors worksheetanglecontext.php. A topic, question number or blank can
// signal missing information. Only a complete assertion can supply a total.
export function anglePrefix(prefix) {
    if (typeof prefix!=='string' || prefix.length>2000) return null;
    const line=prefix.trim().replace(/\s+/gu,' ');
    const statement=(line+' ').match(heading);
    if (statement?.[0]===line+' ') return {kind:kindOf(line),count:statement[1]?countOf(statement[1]):null};
    if (!/\b(?:angles?|complementary|supplementary)\b/i.test(line)) return null;
    const families=[/\b(?:right[ -]angles?|complementary|perpendicular)\b/i,
        /\b(?:straight[ -](?:lines?|angles?)|supplementary)\b/i,
        /\b(?:(?:around|about|at) (?:(?:a|the|one) point|points)|full (?:turns?|circles?))\b/i]
        .filter(pattern=>pattern.test(line)).length;
    if (!families && !/^(?:(?:missing|unknown|adjacent|mixed) )?angles?[.:]?$/i.test(line)) return null;
    return {kind:families>1?'mixed':'unclear',count:null};
}

const mark=String.raw`(?:angle\s+|(?:m\s*)?(?:∠|\\(?:measured)?angle)\s*)`;
const label=String.raw`(?:[a-z0-9]{1,3}|\\\([a-z0-9]{1,3}\\\))`;
const marked=String.raw`(?:${mark}${label}|\\\(${mark}[a-z0-9]{1,3}\\\))`;
const slot=String.raw`(?:_{2,}|\[blank\])(?:\s*(?:°|degrees?))?\.?`;
const question=String.raw`(?:calculate|find|determine|work\s+out|what\s+is|give)\s+`+
    String.raw`(?:the\s+)?(?:(?:size|measure|value)\s+of\s+(?:the\s+)?)?(?:(?:missing|unknown)\s+)?`+
    String.raw`([a-z]|\\\([a-z]\\\)|${marked}|angle(?:\s+measure)?)(?:\s+in\s+degrees)?[.?:]?(?:\s*(?:=\s*)?${slot})?`;
const direct=String.raw`(${marked}|angle)\s*[:=]\s*${slot}`;
const request=new RegExp(String.raw`(?<![\p{L}\p{N}_])(?:exam\s+question:\s+)?(?:${question}|${direct})`+
    String.raw`(?:\s+give\s+the\s+angle\s+in\s+degrees\s+as\s+a\s+number\s+without\s+the\s+degree\s+sign\.)?$`,'iu');
const named=new RegExp('^'+mark+'?([a-z])$','iu');
function angleTail(text) {
    if (typeof text!=='string' || text.length>3200) return null;
    const match=text.trim().match(request);
    if (!match) return null;
    const variable=(match[2]??match[1]).replace(/\\[()]/g,'').match(named)?.[1];
    return {target:match[0],prefix:match.input.slice(0,match.index).trimEnd(),variable};
}
export function angleContext(text) {
    if (typeof text!=='string' || text.length>2000) return null;
    const task=angleTail(text);
    const context=task && anglePrefix(task.prefix);
    return context?{target:task.target,prefix:task.prefix,...context}:null;
}
function needsDirection(text,key) {
    const task=angleTail(text);
    if (!task) return false;
    const context=anglePrefix(task.prefix);
    if (context) return !Object.hasOwn(angleTotals,context.kind);
    return /\bangles?\b|∠|\\measuredangle\b|\bdegrees?\b|°/iu.test(text) ||
        typeof key==='string' && /\d\s*(?:°|degrees?)\.?$/iu.test(key.trim());
}
export function nakedAngle(item) {
    if (item.variants || !['essay','number'].includes(item.type)) return false;
    const task=angleTail(item.prompt);
    if (!task) return false;
    if (Object.hasOwn(angleTotals,anglePrefix(task.prefix)?.kind)) return true;
    return /^(?:\(?[a-z0-9]{1,3}[.)]|(?:(?:missing|unknown|adjacent|mixed) )?angles?(?: practice)?[.:]?)?$/iu.test(task.prefix) &&
        needsDirection(item.prompt,item.referenceKey);
}

// A teacher may explicitly replace a topic in the preview. Never discard a
// named angle, assertion, example, qualification or student instruction.
const topic=/(?:right angles?|straight lines?|angles? (?:in (?:a )?right angles?|on (?:a )?straight lines?|around (?:a )?points?)|(?:complementary|supplementary)(?: angles?)?)/i;
const topicOnly=new RegExp('^'+topic.source+'(?:(?: (?:and|or|&) |, | / | )'+topic.source+'){0,2}[.:]?$','i');
export function angleTeacherTask(prompt) {
    const context=angleContext(prompt);
    if (context && ['mixed','unclear'].includes(context.kind) &&
        topicOnly.test(context.prefix.replace(/\s+/gu,' '))) return context.target;
    return prompt;
}
export function angleWithCondition(prompt,kind) {
    if (Object.hasOwn(angleConditions,kind)) return angleConditions[kind]+' '+angleTeacherTask(prompt).trim();
}

export function singleAnglePrompt(prompt,namedOnly=true) {
    if (typeof prompt!=='string' || prompt.length>2000) return;
    const task=angleTail(prompt);
    if (!task || (namedOnly && !task.variable)) return;
    const result={variable:task.variable};
    if (!task.prefix) return result;
    const prefix=anglePrefix(task.prefix);
    if (!Object.hasOwn(angleTotals,prefix?.kind)) return;
    result.requiredKind=prefix.kind;
    if (prefix.count) result.requiredCount=prefix.count;
    return result;
}

// A teacher may type a heading directly. Explicit facts can veto a
// conflicting scalar key, but cannot verify the drawing or that key.
export function angleDirectionIssue(item) {
    if (!item?.worksheetImport || !item.diagram?.id || item.diagram.source || item.variants ||
        !['essay','number'].includes(item.type) || typeof item.prompt!=='string') return '';
    const prompt=item.prompt.trim().replace(/\s+/g,' ');
    const prefix=prompt.match(heading);
    if (!prefix) return '';
    if (heading.test(prompt.slice(prefix[0].length)))
        return 'Use one printed direction for the whole group of angles.';
    const task=singleAnglePrompt(prompt,false);
    if (!task?.requiredKind) return '';
    const total=angleTotals[task.requiredKind];
    const bad=value=>!(typeof value==='number' || typeof value==='string' &&
        /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())) ||
        !(Number(value)>0 && Number(value)<total);
    const reference=typeof item.referenceKey==='string' &&
        item.referenceKey.trim().replace(/−/g,'-').match(/^(?:(?:m?\s*∠\s*|angle\s+)?([a-z])\s*=\s*)?([+-]?(?:\d+(?:\.\d*)?|\.\d+))\s*(°|degrees?)?\.?$/i);
    const key=item.units && !reference?.[3]?null:reference;
    if (key && task.variable && key[1] && key[1]!==task.variable) return 'Check the angle letter in the prompt and the reference key.';
    if (key && bad(key[2]) || item.type==='number' && !item.units && bad(item.number))
        return 'The printed direction requires an angle greater than 0° and less than '+total+'°. Check the answer.';
    if (key && item.type==='number' && !item.units && Number(key[2])!==Number(item.number))
        return 'The number and the angle in the teacher reference disagree. Check both answers.';
    return '';
}

export function bareAngleCrop(item,prompt=item?.prompt) {
    if (!item?.worksheetImport || !item.diagram?.id || item.diagram.source || typeof prompt!=='string') return false;
    if (['number','essay'].includes(item.type)) return needsDirection(prompt,item.referenceKey);
    return item.type==='multipart' && Array.isArray(item.parts) && item.parts.some(part=>
        typeof part?.prompt==='string' && needsDirection(prompt+'\n'+part.prompt,part.referenceKey??item.referenceKey));
}

// This confirmation belongs solely to the current edit. Never serialize it
// as an approval. A changed prompt or a new image needs its own decision.
export function angleContextIssue(item,prompt,number,checkedPrompt) {
    if (bareAngleCrop(item,prompt) && checkedPrompt!==prompt)
        return {field:'context',issue:'Check the figure and original directions. Add any missing information to the prompt.'};
    const lead=prompt.trim().replace(/\s+/g,' ');
    const prefix=lead.match(heading);
    if (!prefix) return;
    if (heading.test(lead.slice(prefix[0].length)))
        return {field:'prompt',issue:'Use one printed direction for the whole group of angles.'};
    const total=/right angle/i.test(prefix[0])?90:/straight line/i.test(prefix[0])?180:360;
    if (!(Number(number)>0 && Number(number)<total))
        return {field:'number',issue:'For this group of angles the missing angle must be greater than 0° and less than '+total+'°.'};
}

// The question may be supplied directly by typing, including relationships
// other than these three common headings. Do not replace custom wording.
export function angleContextControl({node,field,parent,item,prompt,checkedPrompt,change}) {
    const box=node('div',null,parent);
    const control=field(box,'Angle information in the source','',value=>{
        if (!bareAngleCrop(item,prompt.value)) return;
        if (Object.hasOwn(angleConditions,value)) {
            prompt.value=angleWithCondition(prompt.value,value);
            prompt.dispatchEvent(new Event('input',{bubbles:true}));
            prompt.focus();
            return;
        }
        change(value==='visible'?prompt.value:null);
    },{choices:{'':'Check the original worksheet',visible:'All needed marks are visible',
        right:'Add right angle (90°)',straight:'Add straight line (180°)',point:'Add full turn (360°)'}});
    control.style.cssText='width:100%;max-width:100%;min-height:44px';
    node('small','Use a printed fact or add your own condition. A topic alone cannot establish a right angle. Check the revised student prompt before applying.',box);
    function reset() {
        box.hidden=!bareAngleCrop(item,prompt.value);
        control.required=!box.hidden;
        control.value='';
    }
    reset();
    if (!box.hidden && checkedPrompt===prompt.value) control.value='visible';
    prompt.addEventListener('input',()=>{
        reset();
        change(null);
    });
    return control;
}
