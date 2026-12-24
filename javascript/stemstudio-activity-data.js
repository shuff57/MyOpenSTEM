// Figure Studio exports data only. The server compiles the answer key and controls.
const text = (s, max) => typeof s === 'string' && s.trim() && s.length <= max;
export const isActivity = item => ['plantcell','flower3d','figureviews','figuretarget','figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'].includes(item?.type);

const hasFields = (value, fields) => value && typeof value === 'object' && !Array.isArray(value) &&
    Object.keys(value).length === fields.length && fields.every(field=>Object.hasOwn(value, field));

// Validate and copy the portable question before any image upload. Both
// Figure Studio and the homework importer pass the same authoring validators.
// Older comparison and cell files did not always include a points field.
export function checkedActivity(input,{validTargets,shareTargets,validShare,validPoints,validGraphQuestion,
        validSegmentQuestion,validGrid,validAngle,validTriangle,readMolecule},strict=false) {
    if (input?.type==='figuremolecule') {
        if (input.format!=='figure-activity-12' || input.points!==1 || !readMolecule ||
            !hasFields(input,['format','type','title','prompt','points','molecule','showLonePairs','partial','criteria']))
            throw Error('Choose a graded 3D molecule activity from Figure Studio.');
        return readMolecule(input);
    }
    if (input?.type==='flower3d') {
        const fields=['format','type','title','prompt','points','targets','partial'];
        const weighted=Object.hasOwn(input,'partWeights');
        if (weighted) fields.push('partWeights');
        if (input.format!=='figure-activity-7' || input.points!==1 || !hasFields(input,fields) ||
            !text(input.title,254) || !text(input.prompt,2000) || !validTargets(input) || typeof input.partial!=='boolean')
            throw Error('Choose a 3D flower activity with a prompt and one or more distinct flower parts.');
        if (weighted && (!shareTargets(input) || !Object.values(input.partWeights).every(validShare)))
            throw Error('For weighted flower parts, enable partial credit and give each of at least two answers 1–100 whole shares.');
        const {format,...item}=input;
        return item;
    }
    if (input?.type==='figurepoints') {
        if (input.format==='figure-activity-11') {
            const fields=['format','type','title','prompt','points','labels','graph','targets','scoring'];
            if (!hasFields(input,fields) || input.points!==1 || !text(input.title,254) ||
                !text(input.prompt,2000) || [input.title,input.prompt].some(s=>/[\0\ud800-\udfff]/u.test(s)) ||
                !validSegmentQuestion(input))
                throw Error('Check the line, segment choices and grading rules.');
            const {format,...item}=input;
            return item;
        }
        if (input.format==='figure-activity-6') {
            const required=['format','type','title','prompt','points','labels','graph','targets','scoring'];
            if (!hasFields(input,required) || input.points!==1 || !text(input.title,254) ||
                !text(input.prompt,2000) || !validGraphQuestion(input))
                throw Error('Check the graph scales, labels, point values, fixed coordinates and grading rules.');
            const {format,...item}=input;
            return item;
        }
        const fields=['format','type','title','prompt','points','labels','min','max','targets','scoring'];
        if (input.format!=='figure-activity-5' || input.points!==1 || !text(input.title,254) ||
            !text(input.prompt,2000) || !hasFields(input,fields) || !validPoints(input))
            throw Error('Check each point, grid limit and scoring rule.');
        const {format,...item}=input;
        return item;
    }
    if (input?.type==='figuregrid') {
        const fields=['format','type','title','prompt','points','grid','solution','criteria','partial','showMeasurements'];
        if (input.format!=='figure-activity-4' || input.points!==1 || !text(input.title,254) ||
            !text(input.prompt,2000) || !hasFields(input,fields) || !validGrid(input))
            throw Error('Check the grid outlines, model answer and grading criteria.');
        const {format,...item}=input;
        return item;
    }
    if (input?.type==='figureangle') {
        const fields=['format','type','title','prompt','points','angle','target','tolerance'];
        if (Object.hasOwn(input,'near')) fields.push('near');
        if (input.format!=='figure-activity-8' || input.points!==1 || !text(input.title,254) ||
            !text(input.prompt,2000) || !hasFields(input,fields) || input.angle?.mode!=='draw' || !validAngle(input))
            throw Error('Check the starting angle, answer, snap step and credit ranges in Figure Studio.');
        const {format,...item}=input;
        return item;
    }
    if (input?.type==='figuretriangle') {
        const fields=['format','type','title','prompt','points','triangle','solution','criteria','partial'];
        if (Object.hasOwn(input,'showMeasurements')) fields.push('showMeasurements');
        if (input.format!=='figure-activity-3' || input.points!==1 || !text(input.title,254) ||
            !text(input.prompt,2000) || !hasFields(input,fields) || !validTriangle(input))
            throw Error('Check the starting triangle, model answer and grading criteria.');
        const {format,...item}=input;
        return item;
    }
    // Older importers must reject custom scoring rules they cannot preserve.
    const v2 = input?.format === 'figure-activity-2';
    const extended = v2 && input.type==='plantcell' && Object.hasOwn(input,'partWeights');
    if (!['plantcell','figureviews'].includes(input?.type) || (!extended && input.format !== 'figure-activity-1') || !text(input.prompt,2000)
        || !text(input.title,254)) throw Error('Choose a graded activity from Figure Studio’s Export menu.');
    if (Object.hasOwn(input,'slider') && (input.type !== 'figureviews' || typeof input.slider !== 'boolean'))
        throw Error('The slider option must be true or false and only applies to figure choices.');
    if (Object.hasOwn(input,'partWeights') && (input.type !== 'plantcell' || !shareTargets(input) ||
        !Object.values(input.partWeights).every(validShare)))
        throw Error('For weighted plant cells, enable partial credit and give each of at least two selected structures 1–100 whole shares.');
    if (strict) {
        const fields=['format','title','type','prompt'];
        if (Object.hasOwn(input,'points')) fields.push('points');
        if (input.type==='plantcell') fields.push('targets','partial');
        else fields.push('views');
        if (extended) fields.push('partWeights');
        if (Object.hasOwn(input,'slider')) fields.push('slider');
        if (!hasFields(input,fields) || ('points' in input && input.points!==1))
            throw Error('This version cannot preserve all grading settings. Open the original draft.');
    }
    const item = {type:input.type,title:input.title,prompt:input.prompt,points:1};
    if (item.type === 'plantcell') {
        const {targets,partial} = input;
        if (!validTargets(input) || typeof partial !== 'boolean')
            throw Error('Check the plant structures selected for grading.');
        if (Object.hasOwn(input,'partWeights')) item.partWeights = input.partWeights;
        return {...item,targets,partial};
    }
    const {views} = input;
    if (!Array.isArray(views) || views.length < 2 || views.length > 8 ||
        !views.some(v => v?.credit === 100) || !views.some(v => v?.credit < 100) ||
        views.some(v => !text(v?.alt,500) || !Number.isInteger(v.credit) || v.credit < 0 || v.credit > 100))
        throw Error('Use 2–8 images with descriptions, scores from 0 to 100, and at least one full and one lower score.');
    // A comparison carries final pixels. A generator ID or a hidden-answer
    // flag cannot change them. Reject conflicting image settings before upload,
    // while keeping older one-point files and their unrelated metadata usable.
    if (['id','source','params','mode','show_answers','answer_key','png','diagram','targetImage'].some(
        key=>Object.hasOwn(input,key)) || views.some(v=>!hasFields(v,['alt','credit','png'])))
        throw Error('Comparison pictures are fixed. Open the original draft and export the student drawings again.');
    return {...item,slider:input.slider ?? false,views:views.map(({png,alt,credit})=>({png,alt,credit}))};
}
