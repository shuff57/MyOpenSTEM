export function gridFromDiagram(params) {
    return globalThis.FigureGrid.gridFromDiagram(params);
}

function suggestedPrompt(item) {
    const goal=globalThis.FigureGrid.measure(item.solution);
    const targets=item.criteria.map(({measure,tolerance})=>{
        const units=measure==='area'?' square units':' units';
        const value=String(goal[measure])+(tolerance?' ± '+tolerance:'');
        return (measure==='area'?'an area':'a perimeter')+' of '+value+units;
    });
    return 'Make a shape with '+targets.join(' and ')+'.';
}

export function newGridQuestion(grid) {
    const {measure}=globalThis.FigureGrid;
    const start=measure(grid);
    // Prefer a first move that changes area without changing perimeter.
    const moves=grid.flatMap((_,i)=>[1,-1].map(step=>{
      const lines=grid.slice();
      lines[i]+=step;
      return lines;
    })).filter(lines=>measure(lines)?.turns===start.turns);
    const solution=moves.find(lines=>measure(lines).perimeter===start.perimeter) || moves[0] || grid;
    const item={type:'figuregrid',points:1,grid,solution,
      criteria:[{measure:'area',weight:2,tolerance:0},{measure:'perimeter',weight:1,tolerance:0}],
      partial:true,showMeasurements:true};
    item.prompt=suggestedPrompt(item);
    return item;
}

// The teacher draws one valid example. Only the measurements they choose count.
export function validGrid(item) {
    const measure=globalThis.FigureGrid.measure;
    const start=measure(item?.grid);
    const rules=item?.criteria;
    return !!start && measure(item.solution)?.turns===start.turns &&
        typeof item.partial==='boolean' && typeof item.showMeasurements==='boolean' &&
        Array.isArray(rules) && rules.length>=1 && rules.length<=2 &&
        rules.every(r=>r && Object.keys(r).length===3 && ['area','perimeter'].includes(r.measure) &&
            Number.isInteger(r.weight) && r.weight>=1 && r.weight<=100 &&
            Number.isInteger(r.tolerance) && r.tolerance>=0 && r.tolerance<=20) &&
        new Set(rules.map(r=>r.measure)).size===rules.length;
}

export function gridEditor(parent,item,changed,promptInput) {
    const api=globalThis.FigureGrid;
    const el=(host,tag,text)=>{
        const child=document.createElement(tag);
        if (text) child.textContent=text;
        if (tag==='button') child.type='button';
        host.append(child);
        return child;
    };
    const root=el(parent,'div');
    const tools=el(root,'div');
    const mode=el(tools,'strong');
    const toggle=el(tools,'button','Try as a student');
    toggle.style.margin='6px';
    const player=el(root,'div');
    const marks=el(root,'div');
    const summary=el(root,'p');
    summary.setAttribute('aria-live','polite');
    const settings=el(root,'div');
    let lastPrompt=suggestedPrompt(item);
    function setPrompt() {
        promptInput.value=item.prompt=lastPrompt;
        promptInput.dispatchEvent(new Event('input',{bubbles:true}));
    }
    if (promptInput) {
        const use=el(settings,'button','Use targets as prompt');
        use.onclick=()=>{
            if (promptInput.value.trim() && promptInput.value!==lastPrompt &&
                !confirm('Replace your question with the current targets?')) return;
            setPrompt();
            promptInput.focus();
        };
    }
    let student=false;
    function render() {
        player.replaceChildren();
        mode.textContent=student?'Student preview':'Model answer · Move sides to set your targets';
        toggle.textContent=student?'Back to model answer':'Try as a student';
        summary.hidden=marks.hidden=settings.hidden=student;
        const trial=el(player,'div');
        const report=el(player,'p');
        const initial=student?item.grid:item.solution;
        let answer=null;
        api.mount(trial,item.grid,{initial,show:!student || item.showMeasurements,onChange:lines=>{
            answer=lines;
            report.textContent='';
            if (!student) {
                item.solution=lines;
                refresh();
                changed();
            }
        }});
        if (student) {
            report.setAttribute('role','status');
            el(player,'button','Check trial score').onclick=()=>{
                report.textContent=answer?'Trial score '+score(answer)+'%. Your model answer is unchanged.':
                    'Move a side or choose Reset shape before checking.';
            };
        }
    }
    toggle.onclick=()=>{ student=!student; render(); };
    function score(lines) {
        const actual=api.measure(lines), target=api.measure(item.solution);
        let total=0, earned=0;
        for (const {measure,weight,tolerance} of item.criteria) {
            total+=weight;
            if (Math.abs(actual[measure]-target[measure])<=tolerance) earned+=weight;
        }
        return item.partial ? Math.round(1000*earned/total)/10 : earned===total?100:0;
    }
    function refresh() {
        const previous=lastPrompt;
        lastPrompt=suggestedPrompt(item);
        if (previous!==lastPrompt && promptInput?.value===previous) setPrompt();
        const result=api.measure(item.solution);
        const targets=item.criteria.map(r=>r.measure+' '+result[r.measure]+(r.tolerance?' ± '+r.tolerance:''));
        const credit=score(item.grid);
        summary.textContent='Grade '+targets.join(' and ')+'. Starting shape earns '+credit+'%.'+
            (credit===100?' Change the model or criteria to require a move.':'')+' Check that the prompt matches.';
        for (const row of rows) {
            row.check.disabled=row.check.checked && item.criteria.length===1;
            row.weight.disabled=!row.check.checked || !item.partial || item.criteria.length===1;
            row.tolerance.disabled=!row.check.checked;
        }
        partial.disabled=item.criteria.length===1;
    }
    function choice(parent,label,checked,change) {
        const wrap=el(parent,'label');
        const input=el(wrap,'input');
        input.type='checkbox';
        input.checked=checked;
        input.style.width='auto';
        wrap.append(' '+label+' ');
        input.onchange=()=>{ change(input.checked); refresh(); changed(); };
        return input;
    }
    const rows=['area','perimeter'].map(name=>{
        const row=el(marks,'div');
        row.style.cssText='display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:.5em 0';
        const existing=item.criteria.find(r=>r.measure===name);
        const rule=existing || {measure:name,weight:1,tolerance:0};
        const check=choice(row,'Grade '+name,!!existing,on=>{
            if (on) item.criteria.push(rule);
            else item.criteria=item.criteria.filter(r=>r!==rule);
        });
        function select(label,key,min,max) {
            const wrap=el(row,'label',label+' ');
            const input=el(wrap,'select');
            input.setAttribute('aria-label',name+' '+label.toLowerCase());
            input.style.width='auto';
            for (let n=min;n<=max;n++) el(input,'option',String(n)).value=n;
            input.value=rule[key];
            input.onchange=()=>{ rule[key]=Number(input.value); refresh(); changed(); };
            return input;
        }
        return {check,weight:select('Weight','weight',1,100),tolerance:select('Tolerance','tolerance',0,20)};
    });
    const partial=choice(settings,'Award weighted partial credit',item.partial,v=>item.partial=v);
    choice(settings,'Show live area and perimeter to students',item.showMeasurements,v=>item.showMeasurements=v);
    el(settings,'p','Any valid shape with these measurements earns credit. Tolerance is in square units for area and units for perimeter. Use zero for exact matches.');
    render();
    refresh();
}
