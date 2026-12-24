// The server supplies examples for teachers and regenerates the versions
// from the original question. Never use an example as a student answer.
export function practiceOption(item) {
    if (item?.worksheetImport!==true) return;
    const line=item.type==='essay' && item.diagram?.source==='coordinate-grid';
    if (!line && item.type!=='number') return;
    const key=line?'linePractice':'numericPractice';
    const versions=line?item.lineVersions:item.numericVersions;
    if (typeof item[key]!=='boolean' || !Number.isSafeInteger(versions?.count) || versions.count<2 ||
        (line && typeof versions.requireIntercept!=='boolean') ||
        !Array.isArray(versions.examples) || !versions.examples.length ||
        !versions.examples.every(text=>typeof text==='string' && text.trim())) return;
    return {key,line,versions,enabled:item[key] && !item.variants};
}

const labelStrides=new Map([
    ['No numbers',0],['Every line',1],['Every 2nd line',2],['Every 5th line',5],['Every 10th line',10]
]);

export function linePlayer(item) {
    if (!item?.linePractice || !practiceOption(item)?.line || item.variants) return;
    const {xmax,ymax,xnum}=item.diagram.params || {};
    const spec={labels:'AB',line:[xmax,ymax]};
    if (labelStrides.has(xnum)) spec.labelStride=labelStrides.get(xnum);
    if (item.lineVersions.subdivisions===2) spec.subdivisions=2;
    if (item.lineVersions.openFrame===true) spec.openFrame=true;
    return spec;
}

export function practiceNotice(item,text) {
    if (!linePlayer(item)) return text;
    return text.replaceAll('No answer was supplied. Verify the prompt and add a key or use manual grading.',
        'Check the equation and the grid against the original worksheet.');
}

export function practiceInfo(parent,option,node) {
    const {line,versions,enabled}=option;
    const summary=enabled?'Automatic grading · '+versions.count+' versions':
        line?'Original worksheet · Teacher grading':'Original worksheet · Fixed answer';
    node('strong',summary,parent);
    const rule=line?(versions.subdivisions===2?'Students plot two different points on the line at whole- or half-unit coordinates.':
        'Students plot two different grid points on the line.')+
        (versions.requireIntercept?' One must be the y-intercept.':'')+
        ' Versions change the slope or y-intercept and keep the same grid and difficulty.':
        'Students get different numbers at the same difficulty. Each version has its own answer.';
    node('p',enabled?rule:
        'Turn on practice for '+versions.count+' automatically graded versions.',parent);
    node('p','Example versions · '+versions.examples.slice(0,2).join('  ·  '),parent);
}

export function practiceControl({option,item,card,index,node,field,active,change}) {
    const {key,line,enabled}=option;
    const panel=node('div',null,card);
    panel.className='studio-book-review';
    const toggle=field(panel,line?'Use randomized line practice':'Use randomized number practice',enabled,value=>{
        if (!active() || toggle.disabled || value===item[key]) return;
        item[key]=value;
        card.dispatchEvent(new Event('studio-edit'));
        change();
    },{type:'checkbox'});
    toggle.dataset.reviewField=key;
    const body=node('div',null,panel);
    body.id='studio-practice-'+index;
    toggle.setAttribute('aria-describedby',body.id);
    practiceInfo(body,option,node);
    if (enabled) node('small','Turn off practice to edit the original question.',body);
    if (!line && !enabled) {
        const note=node('p','Clear the value and answer pairs and replace {{value}} before turning on practice.',panel);
        const refresh=()=>{
            toggle.disabled=!!item.variants || !!item.prompt?.includes('{{value}}');
            note.hidden=!toggle.disabled;
            body.hidden=toggle.disabled;
        };
        card.addEventListener('input',refresh);
        refresh();
    }
}
