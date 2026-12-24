// The single-question tools and review queue must apply the same safeguards.
// Never turn an existing activity, multipart question or custom rubric into a number.
const allowed=new Set(['type','worksheetImport','title','prompt','points','referenceKey','diagram','sourcePage',
    'sourceLabel','sourceWarning','sourceCheck','answerSeal','answerCheck','verified','answerVerified','verification',
    'approved','librarySection','rubric','hintNotes']);

export function numericSource(item) {
    return item?.type==='essay' && item.worksheetImport===true && !item.approved && !item.rubric && !item.hintNotes &&
        Number.isInteger(item.points) && item.points>=1 && item.points<=9998 &&
        !Object.keys(item).some(k=>!allowed.has(k)) &&
        typeof item.prompt==='string' && typeof item.referenceKey==='string' && item.referenceKey.length<=48 &&
        (!item.diagram || typeof item.diagram.id==='string' && /^[a-z0-9-]{1,90}$/.test(item.diagram.id) &&
            !item.diagram.labels);
}

// A page inventory keeps its physical crop even when the sole answer belongs
// below it. Only this angle tool can reuse that layout. Neither a redraw nor
// a placed response can claim the original image's page coordinates.
export function numericAngleSource(item) {
    if (!item?.diagram) return false;
    if (!Object.hasOwn(item,'responseLayout')) return numericSource(item);
    const {responseLayout:layout,...source}=item;
    const image=item.diagram;
    if (!numericSource(source) || !Number.isInteger(item.sourcePage) || item.sourcePage<1 || item.sourcePage>9999 ||
        !/^studio-[a-f0-9]{64}$/.test(image.id) ||
        typeof image.alt!=='string' || !image.alt.trim() || [...image.alt].length>500 ||
        Object.keys(image).some(key=>!['id','alt','kind','pdfObjects'].includes(key)) ||
        (Object.hasOwn(image,'kind') && image.kind!=='static-image') ||
        (Object.hasOwn(image,'pdfObjects') && (!image.pdfObjects || typeof image.pdfObjects!=='object' ||
            Array.isArray(image.pdfObjects)))) return false;
    if (layout?.owner!==0 || Object.keys(layout).some(key=>!['owner','fields','figureBox','cropId'].includes(key)) ||
        (Object.hasOwn(layout,'cropId') && layout.cropId!==image.id) ||
        !Array.isArray(layout.fields) || layout.fields.length!==1) return false;
    const field=layout.fields[0],box=layout.figureBox;
    // Mirror stemStudioTaskCropBounds, including the minimum source size.
    return field?.kind==='value' && Object.keys(field).every(key=>key==='kind' || key==='box') &&
        Array.isArray(field.box) && field.box.length===0 &&
        Array.isArray(box) && box.length===4 && [...box].every(n=>Number.isInteger(n) && n>=0 && n<=1000) &&
        box[2]-box[0]>=12 && box[3]-box[1]>=10;
}

// Only guide a teacher who has already selected numeric grading.
// Wording never determines a target, tolerance or approval.
export function estimatedReading(prompt) {
    return /\b(?:estimat(?:e[ds]?|ing|ion)|approximat(?:e(?:ly|[ds])?|ing|ion))\b|≈/iu.test(prompt);
}

// The multipart answer editor accepts at most 12 whole and 12 fractional digits.
// Preserve plain decimal text for the native scorer, including significant zeros.
export function partDecimal(raw,margin=false) {
    const text=String(raw??'').trim().replace(/^−/,'-');
    if (!/^[+-]?(?:\d{1,12}(?:\.\d{1,12})?|\.\d{1,12})$/.test(text) || (margin && text.startsWith('-'))) return null;
    return text.replace(/^\+/,'').replace(/^(-?)\./,(_,sign)=>sign+'0.');
}

// Do not round either end of a grade band through binary floating point.
// Leave other valid grading formats (scientific notation, etc.) to native Check.
export function partRange(answer,tolerance,units='') {
    const key=partDecimal(answer), limit=partDecimal(tolerance,true);
    if (key===null || limit===null) return '';
    const scaled=text=>{
        const [whole,fraction='']=text.split('.');
        return BigInt(whole+fraction.padEnd(12,'0'));
    };
    const show=value=>{
        const digits=(value<0n?-value:value).toString().padStart(13,'0');
        const fraction=digits.slice(-12).replace(/0+$/,'');
        return (value<0n?'-':'')+digits.slice(0,-12)+(fraction?'.'+fraction:'')+(units?' '+units:'');
    };
    const n=scaled(key), d=scaled(limit);
    return d===0n?'Require an exact answer. Target '+show(n)+'.':
        'Accept '+show(n-d)+' through '+show(n+d)+', including both limits.';
}

export const numericDecimal=/^(?:0|[1-9]\d{0,5})(?:\.\d{1,4})?$/;
const decimal=text=>text.trim().replace(/^\.(?=\d)/,'0.');

export function numericLimits(answer,margin,units) {
    const number=decimal(answer),tolerance=decimal(margin);
    const degrees=units==='°';
    if (!numericDecimal.test(number) || degrees && Number(number)>360)
        return {issue:degrees?'Use 0 to 360 degrees, with up to four decimal places.':'Check the reference value.',field:'number'};
    if (!numericDecimal.test(tolerance) || degrees && Number(tolerance)>360)
        return {issue:'Use a nonnegative tolerance with up to four decimal places.'+(degrees?' The limit is 360 degrees.':''),field:'tolerance'};
    if (degrees && Number(tolerance)>=Math.max(Number(number),360-Number(number)))
        return {issue:'This tolerance would accept every angle. Choose a smaller value.',field:'tolerance'};
    const value=n=>Number(n.toFixed(4))+(degrees?'':' ')+units;
    return {number,tolerance,range:Number(tolerance)===0?'Exactly '+value(+number):
        value(+number-Number(tolerance))+' through '+value(+number+Number(tolerance))+', including both limits'};
}
