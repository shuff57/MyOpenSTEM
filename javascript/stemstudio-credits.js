// Match stemStudioCompileQuestion and parseQuestionPartPoints. Old drafts
// can contain numeric strings. Never silently round or redistribute points.
export function wholePoints(value) {
    if (typeof value==='string' && /^\+?[1-9]\d*$/.test(value.trim())) value=Number(value);
    return Number.isInteger(value) && value>=1 && value<=9998;
}

export function partCents(value) {
    if (typeof value==='string' && /^\+?(?:\d+(?:\.\d*)?|\.\d+)(?:e[-+]?\d+)?$/i.test(value.trim()))
        value=Number(value);
    if (!Number.isFinite(value) || value<=0 || value>9998) return null;
    const cents=Math.round(value*100);
    return cents/100===value ? cents : null;
}

export const validBestOf=item=>Number.isInteger(item.bestOf) && item.bestOf>0 &&
    item.bestOf<item.parts?.length && item.parts.length<=6;

export function pointProblem(item) {
    if (!wholePoints(item.points)) return {field:'points',label:'Fix question points',
        message:'Enter a whole-number total from 1 to 9998.'};
    if (item.type!=='multipart') return;
    if (!Array.isArray(item.parts) || item.parts.length<2) return {field:'parts',label:'Add a part',
        message:'Add a second part or choose a single response type.'};
    if (item.parts.length>26) return {field:'remove-part',part:26,name:'Part 27',label:'Check extra parts',
        message:'Move extra parts to a separate question. A diagram supports at most 26 labels.'};
    // Optional responses share one grade. Their inactive individual weights
    // are preserved in case the teacher switches back to grading every part.
    if (Object.hasOwn(item,'bestOf')) {
        if (!validBestOf(item)) return {field:'bestOf',label:'Check optional credit',
            message:'Choose how many correct answers earn full credit or restore individual points.'};
        return;
    }
    let sum=0;
    for (let i=0;i<item.parts.length;i++) {
        const cents=partCents(item.parts[i]?.points);
        if (cents===null) return {field:'points',part:i,name:'Part '+(i+1),label:'Fix part points',
            message:'Part '+(i+1)+' needs positive points up to 9998 with at most two decimal places.'};
        sum+=cents;
    }
    if (sum!==Number(item.points)*100) return {field:'balance',label:'Balance part points',
        message:sum/100+' of '+Number(item.points)+' points assigned. Adjust the total or balance the part points.'};
}

export const checkSourcePoints=item=>item.sourcePointsReview===true && item.approved!==true;

// A loaded draft can predate this check. Keep the original evidence until
// an actual edit, but never let a prior source check approve conflicting credit.
export function resetPointApproval(item) {
    if (!item.worksheetImport) return;
    if (item.sourcePointsReview===true && item.verified) item.verified=false;
    if (!pointProblem(item)) return;
    for (const flag of ['approved','verified','answerVerified']) if (item[flag]) item[flag]=false;
}

// Keep sub-point differences visible, even on a long one-point exercise.
export function partPointSummary(item) {
    if (item.type!=='multipart' || Object.hasOwn(item,'bestOf') || pointProblem(item)) return '';
    const groups=[];
    for (let i=0;i<item.parts.length;) {
        const value=Number(item.parts[i].points);
        const first=++i;
        while (i<item.parts.length && Number(item.parts[i].points)===value) i++;
        const label=i===first?'Part '+i:'Parts '+first+'–'+i;
        groups.push(label+' · '+value+(value===1?' point':' points')+(i>first?' each':''));
    }
    return groups.join(' | ');
}
