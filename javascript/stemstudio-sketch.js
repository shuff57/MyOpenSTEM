// A drawing area is a teacher decision. A detected drawing in the response
// plan opens the choice, but never replaces the current response by itself.
export function sketchOptions({item,card,hint,node,field,change}) {
    const panel=node('details',null,card);
    panel.className='studio-sketch-options';
    panel.open=!!item.sketch || hint;
    const headline=node('summary','',panel);
    if (hint) node('p','This part may ask for a drawing. Check the worksheet before choosing the answer area.',panel);
    const modes={written:'Written response',freehand:'Freehand sketch',line:'Straight lines on a grid'};
    const initial=item.sketch?.mode;
    const unknown=Object.hasOwn(item,'sketch') && !['line','freehand'].includes(initial);
    if (unknown) modes.invalid='Unrecognized drawing settings';
    const choose=field(panel,'Student answer area',unknown?'invalid':initial||'written',mode=>{
        if (mode==='invalid') return;
        if (mode==='written') delete item.sketch;
        else if (mode==='freehand') item.sketch={mode};
        else item.sketch={...grid};
        choose.querySelector('option[value=invalid]')?.remove();
        refresh();
        change();
    },{choices:modes});
    choose.dataset.reviewField='sketch';
    const details=node('div',null,panel);
    const grid=initial==='line'?{...item.sketch}:{mode:'line',xmin:-5,xmax:5,ymin:-5,ymax:5};

    function refresh() {
        const mode=choose.value;
        headline.textContent=mode==='written'&&!hint?'Offer a drawing instead…':
            'Answer area · '+modes[mode];
        details.replaceChildren();
        if (mode==='written') return;
        if (mode==='invalid') {
            node('p','Choose an answer area before assigning this question.',details).className='studio-error';
            return;
        }
        node('p',mode==='line'?'Students place two points for each straight line. The line continues across the grid.':
            'Students can sketch on a blank canvas. Keep any printed diagram in the question for reference.',details);
        if (mode==='line') {
            const controls=node('div',null,details);
            controls.className='studio-fields';
            const inputs=[];
            for (const [key,label] of [['xmin','Minimum x'],['xmax','Maximum x'],['ymin','Minimum y'],['ymax','Maximum y']]) {
                const lower=key.endsWith('min');
                const input=field(controls,label,grid[key],value=>{
                    item.sketch[key]=grid[key]=value.trim()===''?null:Number(value);
                    check();
                    change();
                },{type:'number',step:1,min:lower?-12:1,max:lower?-1:12});
                input.required=true;
                inputs.push(input);
            }
            const issue=node('p',null,details);
            issue.setAttribute('role','status');
            function check() {
                for (const input of inputs) input.setAttribute('aria-invalid',String(!input.validity.valid));
                const bad=inputs.some(input=>!input.validity.valid);
                issue.className=bad?'studio-error':'';
                issue.textContent=bad?'Use whole numbers from −12 to −1 for minimums and 1 to 12 for maximums.':
                    'The grid includes the origin. Match both scales to your question.';
            }
            check();
        }
        node('small','You grade the drawing with the rubric below. A mark alone earns no automatic credit.',details);
    }
    refresh();
}
