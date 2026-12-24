// node tests/stemstudio_reasoning.mjs
import assert from 'node:assert/strict';
import {classroomTemplates} from '../javascript/stemstudio-classroom-templates.js';
import {reasoningTemplates} from '../javascript/stemstudio-reasoning.js';

const catalog=classroomTemplates(), courses=new Map();
const numbers=text=>(text.replaceAll('−','-').replace(/(?<=\d),(?=\d{3}\b)/g,'')
    .match(/[+-]?\d+(?:\.\d+)?/g) || []).map(Number);
const options=q=>[q.correct,q.correct2??q.wrong3,q.wrong1,q.wrong2];
function validateChoices(q) {
    const values=options(q);
    assert.deepEqual(Object.keys(q).filter(k=>/^(correct|wrong)\d*$/.test(k)).sort(),
        q.type==='multans'?['correct','correct2','wrong1','wrong2']:['correct','wrong1','wrong2','wrong3']);
    assert.ok(values.every(s=>typeof s==='string' && s.trim() && s.length<=250),q.prompt);
    assert.equal(new Set(values.map(s=>s.trim().toLowerCase())).size,4,q.prompt);
}
reasoningTemplates((subject,unit)=>(title,level,topic,objective,prompt,fields)=>{
    const rows=catalog.filter(row=>row.title===title);
    assert.equal(rows.length,1,title);
    const [entry]=rows, q=entry.question;
    assert.deepEqual(q,{title,prompt,points:1,...fields});
    for (const [key,value] of Object.entries({subject,unit,topic,objective,level})) assert.ok(value && value===entry[key],title);
    assert.ok(title.length<=254 && prompt.trim() && prompt.length<=2000);
    if (!courses.has(subject)) courses.set(subject,{});
    const pair=courses.get(subject);
    assert.ok(!pair[q.type],subject);
    pair[q.type]=q;
    if (q.type==='multans') {
        assert.equal(level,'Practice');
        assert.equal(q.points,1);
        assert.match(q.prompt,/Select the two true statements\.$/);
        validateChoices(q);
    } else {
        assert.equal(q.type,'multipart');
        assert.equal(level,'Challenge');
        assert.equal(q.points,2);
        assert.deepEqual(q.parts.map(p=>[p.type,p.points]),[['number',1],['choices',1]]);
        const [calc,reason]=q.parts;
        for (const part of q.parts) assert.match(part.prompt,/^.{1,1999}\?$/u);
        assert.equal(calc.tolerance,'0');
        assert.match(calc.number,/^-?\d+(?:\.\d+)?$/);
        validateChoices(reason);
    }
});
assert.equal(courses.size,19);
assert.deepEqual(new Set(courses.keys()),new Set(catalog.map(e=>e.subject)));

// Read values only from learner-facing text. Check units, operators and signs
// separately so that a different problem with identical digits cannot pass.
const words=['zero','one','two','three','four','five','six','seven','eight','nine'];
const tenths=(x,y)=>(Math.round(x*10)-Math.round(y*10))/10;
function check(subject, setup, claims, task, solve, explanation) {
    const {multans:pick,multipart:problem}=courses.get(subject);
    courses.delete(subject);
    assert.match(pick.prompt,setup,subject);
    const expected=claims(numbers(pick.prompt),pick);
    for (const [i,key] of ['correct','correct2'].entries()) {
        assert.ok(pick[key].replaceAll('−','-').includes(expected[i]),subject+' · '+expected[i]);
        assert.deepEqual(numbers(pick[key]),numbers(expected[i]),subject+' statement values');
    }
    const [calc,why]=problem.parts;
    const text=problem.prompt+' '+calc.prompt;
    assert.match(text,task,subject);
    const result=solve(numbers(text),why);
    assert.ok(Number.isFinite(result) && Number(calc.number)===result,subject+' · '+text+' → '+result);
    assert.match(why.correct,explanation,subject);
}

check('Middle school math',/liter tank holds .* liters/,([size,water])=>[100*water/size+'% full','room for '+(size-water)],
    /students.*at most .*students.*smallest number of vans/,([n,seats])=>Math.ceil(n/seats),/remaining students still need seats/);
check('Algebra 1 / IM1',/straight line passes through/,([x,y,u,v])=>{
    const slope=(v-y)/(u-x);
    return ['slope is '+slope,'y-axis at (0, '+(y-slope*x)+')'];
},/trip costs .*dollar pass.*whole trips.*smallest.*strictly lower/,([regular,fee,reduced],why)=>{
    const tie=fee/(regular-reduced);
    assert.deepEqual(numbers(why.prompt),[tie]);
    return Math.floor(tie)+1;
},/total costs are equal/);
check('Geometry / IM2',/factor of .*both directions/,([k])=>['angles have the same measures',k*k+' times its original drawn area'],
    /toy .*ladder.*no thickness.*rectangular box.*greatest possible ladder length in centimeters/,dims=>Math.hypot(...dims),/opposite corners through the interior/);
check('Algebra 2 / IM3',/y = \(x − \d+\)\(x \+ \d+\)/,([a,b])=>['('+a+', 0) and ('+(-b)+', 0)','symmetry is x = '+(a-b)/2],
    /noon and halves every hour.*p\.m\./,([start,hours])=>start/2**hours,/multiplies .*same factor/);
check('Precalculus',/vector points from/,([x,y,u,v])=>['components are ('+(u-x)+', '+(v-y)+')','magnitude is '+Math.hypot(u-x,v-y)],
    /consecutive brightness peaks.*sinusoidal.*complete cycles.*seconds/,([a,b,t])=>Math.floor(t/(b-a)),/between consecutive maxima/);
check('Calculus',/f′\(x\) = \(x − \d+\)\(x − \d+\)/,([a,b])=>{
    assert.ok(a<b);
    return ['decreases between x = '+a+' and x = '+b,'local minimum at x = '+b];
},/s\(t\) = t² \+ \d+.*instantaneous velocity equal its average velocity/,([c,a,b])=>((b*b+c)-(a*a+c))/(b-a)/2,/tangent slope .*secant slope/);
check('Statistics',/blue and .*orange.*without replacement/,([blue,orange])=>{
    const n=blue+orange;
    return ['both are blue is '+(blue*(blue-1)/2)+'/'+(n*(n-1)/2),'chance of blue is '+blue+'/'+(n-1)];
},/morning.*afternoon.*percentage points.*morning.*exceed.*afternoon/,([a,b,c,d])=>100*(b*c-a*d)/(a*c),/different enrollment totals/);
check('Financial math',/goes up .*%.*% off the new price/,([price,up,off])=>{
    const high=price*(100+up)/100;
    return ['before the sale is '+high,'sale price is '+high*(100-off)/100];
},/per liter.*bottle costs.*lowers.*per liter.*same in total/,([a,fee,b])=>fee/(a-b),/savings per liter/);
check('Physics',/at rest.*negligible.*east/,([m,v,n])=>[n+' kg cart moves west at '+m*v/n+' m/s','combined momentum is still zero'],
    /east.*west.*east as positive.*average velocity in m\/s/,([east,west,seconds])=>(east-west)/seconds,/second reduces displacement/);
check('Chemistry',/H₂ molecules.*O₂ molecule.*H₂O molecules/,([h,o,w])=>{
    assert.equal(h*2,w*2); assert.equal(o*2,w);
    return [words[h*2]+' hydrogen atoms','decreases by '+words[h+o-w]];
},/N₂ \+ \d+ H₂ → \d+ NH₃.*nitrogen molecules.*hydrogen molecules.*ammonia molecules/,([ratio,yieldCount,n,h])=>{
    const groups=Math.min(n,Math.floor(h/ratio));
    assert.equal(h-ratio*groups,0); assert.equal(n-groups,1);
    return groups*yieldCount;
},/All hydrogen is used and one nitrogen molecule remains/);
check('Biology',/A is completely dominant over a.*Aa with aa.*allele at random/,()=>['Half the offspring are expected to be Aa','Half the offspring are expected to show the recessive trait'],
    /marks .*beetles.*keep their marks.*random sample.*population size/,([tagged,found,n])=>tagged*n/found,/equally likely to be sampled/);
check('Physical science',/uniform block.*mass.*volume.*three equal pieces/,([m,v],q)=>{
    assert.match(q.title,/Three pieces/);
    return ['mass of '+m/3+' g','density of '+m/v+' g/cm³'];
},/receives .* J.*transfers .* J.*percent.*lifting mechanism/,([input,lift])=>lift*100/input,/lifting, heating and sound transfers add up/);
check('Earth science',/A, B and C.*bottom to top.*crack cuts A and B/,()=>['A is older than layer B','crack formed after layer B'],
    /each drop .*mm.*Before paving.*After paving.*fewer millimeters.*soak/,([rain,before,after])=>(rain-before)-(rain-after),/same rainfall leaves as runoff/);
check('Environmental science',/born.*die.*enter.*leave/,([start,b,d,i,e])=>['deaths add '+(b-d)+' deer','population is '+(start+b-d+i-e)+' deer'],
    /lamps rated.*same light output.*hours per day.*Wh in .*kWh.*kilowatt-hours.*saved/,([n,w,m,v,h,wh,kwh])=>{
        assert.equal(n,m);
        return (n*w-m*v)*h*kwh/wh;
    },/same number of lamps operating for the same time/);
check('Anatomy',/right ventricle → vessels X → lung capillaries → vessels Y → left atrium/,(_,q)=>{
    assert.doesNotMatch(q.prompt,/pulmonary arter|pulmonary vein|oxygen/i,'The prompt must leave both inferences to the student');
    assert.match(q.wrong1,/Y are the venae cavae/);
    assert.match(q.wrong2,/X has just picked up oxygen/);
    return ['X are pulmonary arteries','Y carries more oxygen than blood at X'];
},
    /liter.*per breath.*breaths each minute.*liters.*one minute/,([volume,rate],why)=>{
        const flow=volume*rate;
        assert.deepEqual(options(why).map(option=>numbers(option).reduce((a,b)=>a*b)===flow),[true,false,false,false]);
        return flow;
    },/liter per breath/);
check('Astronomy',/identical stars.*inversely proportional to distance squared/,([a,b])=>[words[b/a]+' times as distant',words[(b/a)**2]+' times as bright'],
    /shadow.*spacing stays constant.*next passage/,times=>{
        const periods=times.slice(1).map((t,i)=>t-times[i]);
        assert.equal(new Set(periods).size,1); assert.equal(periods.length,3);
        return times.at(-1)+periods[0];
    },/elapsed time by the three intervals/);
check('Measurement',/reference mass.*readings/,([ref,...values])=>[
    'span '+tenths(Math.max(...values),Math.min(...values))+' g',
    'mean reading is '+(values.reduce((a,b)=>a+b)/values.length-ref).toFixed(1)+' g above'],
    /starts at .*cm.*ends at .*cm.*centimeters/,([a,b])=>tenths(b,a),/difference between the two readings/);
check('Science',/extra hour.*increase growth.*hours.*grew.*respectively/,([,b,c,x,y,z])=>{
    assert.ok(x<y && y===z);
    return [b+'-hour and '+c+'-hour groups had equal growth','contradict a strict increase'];
},/Four trials had a mean.*seconds.*missing trial/,([mean,...records])=>mean*4-records.reduce((a,b)=>a+b),/four times the mean/);
check('Engineering',/at least .*kg.*no greater than .*g.*most.*support/,([load,mass],q)=>{
    const accepted=options(q).filter(s=>{
        const [m,capacity]=numbers(s); return m<=mass && capacity>=load;
    });
    assert.equal(accepted.length,2);
    return accepted;
},/shaft diameter ranges.*inner diameter ranges.*inner diameter minus shaft diameter.*smallest.*millimeters/,
    ([,shaftMax,openingMin])=>tenths(openingMin,shaftMax),/smallest opening and the largest shaft/);
assert.equal(courses.size,0);
console.log('19 subjects · 38 reasoning starters, 19 independent calculations and paired choices passed.');
