import {bookTopics} from './stemstudio-book-topics.js?v=2';
import {book,entries,revision} from './bookshelf/c4f4890232/figures.js';

// The editor has already validated and rendered the drawing. Keep the key
// calculation synchronous and independent of the renderer. Pin its four
// default profiles so a different scale, instrument, normalization, axis or
// added option disables the suggestion. Tests compare real WASM value maps.
const defaults = {
    'volume-by-displacement': {
        size:'10 mL',color:'Gray',before:4,after:6,object:'Marbles',count:2,marble_color:'Gray',
        arrow:false,dotted:false,title:'',lab_before:'Before',lab_after:'After',marks:'Automatic',
        numbered:'Automatic',unit:'mL',mag_show:'Cylinders only',mag_marks:2,answer:false,title_style:'Text',
    },
    'lab-apparatus': {
        instrument:'Cylinder',volume:22.4,mass:69.658,temperature:24,labels:true,
        show_answers:false,theme:'Light',description:'',
    },
    'mass-spectrum': {
        source:'Element',element:'Magnesium',custom:'35:75.8, 37:24.2',molecule:false,relative:false,
        values:true,title:'',custom_name:'Element X',show_name:true,leave_out:0,answer:false,label_size:'Medium',
        title_style:'Text',xtitle_style:'Text',xtitle:'Mass-to-charge ratio (m/z)',ytitle_style:'Text',
        ytitle:'Abundance (%)',xaxis_fit:true,xaxis_from:22,xaxis_to:28,xaxis_by:0.5,xaxis_num:'Every 2nd line',
        xaxis_lab:'None',xaxis_lab_text:'x',xaxis_lo:'None',xaxis_hi:'None',yaxis_from:0,yaxis_to:100,
        yaxis_by:10,yaxis_num:'Every line',yaxis_lab:'None',yaxis_lab_text:'y',yaxis_lo:'None',
        yaxis_hi:'None',minor_grid:'None',
    },
    'bar-chart': {
        data:'Walk, 12\nCar, 9\nBus, 6\nBike, 3',name1:'',name2:'',layout:'Side by side',orient:'Vertical',
        measure:'Frequency (count)',order:'As typed',gap:'Medium',cat_ticks:false,cat_names_up:false,
        val_arrow:false,values:true,values_at:'At the end',decimals:0,scale_auto:true,scale_min:0,
        scale_max:20,scale_step:0,numbers:'Every line',grid:true,grid_weight:'Standard',minor:'None',
        err_caps:true,err_note:'',look:'Color',fill_list:'',key:'Above',title_kind:'Text',
        title:'How we get to school',cat_kind:'Text',cat_title:'Way to school',val_kind:'Text',
        val_title:'',blank:'The values on the bars',questions:false,style:'Colour',label_size:'Medium',show_answers:true,
    },
};

const readings = {
    'density-by-displacement':['before','after','lab_before','lab_after','color'],
    'definition-measurement':['mass'],
    'meniscus-at-eye-level':['volume'],
    'meteorite-neon-spectrum':['custom'],
    'solubility-observations':['data'],
};

// Test exact representability at the requested step before computing in
// integer ticks. A value off the grid must never be rounded into a valid one.
function ticks(value, scale, max) {
    if (!Number.isFinite(value) || value<=0 || value>max) return null;
    const n=Math.round(value*scale);
    return n/scale===value ? n : null;
}
const halfUp=(n,d)=>Math.floor((2*n+d)/(2*d));
function decimal(n,places) {
    const s=String(Math.abs(n)).padStart(places+1,'0');
    return (n<0?'-':'')+s.slice(0,-places)+'.'+s.slice(-places);
}

function calculate(slug,p) {
    if (slug==='density-by-displacement') {
        const before=ticks(p.before,20,25), after=ticks(p.after,20,25);
        // The second trial must also fit the cylinder, including the bubble.
        if (!before || !after || after<=before || after+10>500 || !['Gray','Blue','Red','Green'].includes(p.color)) return null;
        const label=n=>decimal(n*5,2).replace(/0$/,'')+' mL';
        if (p.lab_before!==label(before) || p.lab_after!==label(after)) return null;
        const volume=after-before;
        const density=v=>decimal(halfUp(2520,v),1); // 12.60 g, 20 ticks/mL, tenths
        const first=density(volume), second=density(volume+10);
        return first===second ? null : [first,second]; // The follow-up asks why they differ.
    }
    if (slug==='definition-measurement') {
        const wet=ticks(p.mass,1000,999);
        if (!wet || wet<=16900) return null;
        const loss=wet-16900;
        return [String(loss/1000),decimal(halfUp(1000*loss,wet),1)];
    }
    if (slug==='meniscus-at-eye-level') {
        const volume=ticks(p.volume,10,50);
        if (!volume) return null;
        // 0.400 mol/L times tenths of mL gives 4*volume hundredths of a mmol.
        // The final 100.0 mL shifts the decimal two places. Keep significant zeros.
        const amount=4*volume, shift=3-String(amount).length;
        const digits=shift<0 ? halfUp(amount,10) : amount*10**shift;
        return [decimal(digits,2+shift),decimal(digits,4+shift)];
    }
    if (slug==='meteorite-neon-spectrum') {
        if (typeof p.custom!=='string' || p.custom.length>100) return null;
        const peaks=p.custom.split(',');
        if (peaks.length!==3) return null;
        const percentages=[];
        for (const [i,peak] of peaks.entries()) {
            const match=/^(20|21|22):([0-9]{1,2})(?:\.([0-9]{1,2}))?$/.exec(peak.trim());
            if (!match || Number(match[1])!==20+i) return null;
            percentages.push(100*Number(match[2])+Number((match[3] || '').padEnd(2,'0')));
        }
        const [a,b,c]=percentages;
        if (!a || !b || !c || a+b+c!==10000) return null;
        // One hundredth of a percent represents two ions. Each moved ion
        // lowers the reported total mass number by exactly one.
        return [String(2*b),decimal(a+b,2),decimal(-b,4)];
    }
    if (slug==='solubility-observations') {
        if (typeof p.data!=='string' || p.data.length>200) return null;
        const rows=p.data.split(/\r?\n/);
        if (rows.length!==3) return null;
        const answers=[];
        for (const [i,row] of rows.entries()) {
            const [name,...numbers]=row.split(',').map(value=>value.trim());
            if (name!==['KNO₃','NaCl','Ce₂(SO₄)₃'][i] || numbers.length!==2 ||
                !numbers.every(s=>/^\d{1,3}$/.test(s) && Number(s)<=120)) return null;
            const [cold,hot]=numbers.map(Number);
            answers.push(String(Math.max(0,hot-cold)/2),hot>=cold?'Saturated':'Unsaturated');
        }
        return answers;
    }
    return null;
}

const record=v=>v!==null && typeof v==='object' && !Array.isArray(v);
function same(a,b,ignore=[]) {
    if (a===b) return true;
    if (Array.isArray(b)) return Array.isArray(a) && a.length===b.length && b.every((v,i)=>same(a[i],v,ignore));
    if (!record(a) || !record(b)) return false;
    const keys=v=>Object.keys(v).filter(k=>!ignore.includes(k));
    return keys(a).length===keys(b).length && keys(b).every(k=>Object.hasOwn(a,k) && same(a[k],b[k],ignore));
}

function fields(question) {
    if (question.type==='multipart') return question.parts.flatMap((part,i)=>part.type==='number' ?
        [{owner:part,key:'number',label:'Part '+(i+1)+' · '+part.prompt}] : []);
    const [head,...rows]=question.table.rows;
    return rows.flatMap(row=>[1,2].map(c=>({owner:row[c],key:'answer',label:row[0]+' · '+head[c]})));
}

// Build a proposal only. The editor presents the changes before an explicit
// Apply, then replaces the drawing separately. Recheck the entire original
// question (including distractors and unchanged answers) before any write.
export function textbookAnswers(item,entry,before,after) {
    const slug=entry?.slug;
    if (typeof slug!=='string' || !Object.hasOwn(readings,slug)) return null;
    const figure=entries.find(e=>e.slug===slug);
    const starter=bookTopics().find(e=>e.question.diagram.id==='book-chem-11-'+slug)?.question;
    if (!figure || !starter || !record(before) || !record(after)) return null;
    const base=defaults[figure.generator], opening={...base,...figure.params};
    if (![before,after].every(p=>same(p,opening,readings[slug]))) return null;
    const old=calculate(slug,before), next=calculate(slug,after);
    if (!old || !next) return null;
    const {diagram,...expected}=starter;
    const original=item?.diagram?.id;
    const previous={...before};
    const slots=fields(expected);
    if (slots.length!==old.length || slots.length!==next.length) return null;
    const changes=[];
    slots.forEach(({owner,key,label},i)=>{
        owner[key]=old[i];
        if (old[i]!==next[i]) changes.push({label,from:old[i],to:next[i]});
    });
    function matches(question) {
        if (!record(question) || !record(question.diagram) || question.diagram.id!==original) return false;
        // These two top-level strings describe the destination and source.
        // They never alter the student prompt, drawing or answer settings.
        const {diagram:current,librarySection,sourceLabel,...body}=question;
        if ([librarySection,sourceLabel].some(v=>v!==undefined && typeof v!=='string')) return false;
        if (!same(body,expected,['title','description','label','points','weight','pin'])) return false;
        if (current.labels) return false;
        if (original===diagram.id) return !current.bookRecipe && same(previous,opening);
        const saved=current.bookRecipe;
        return typeof original==='string' && /^studio-[0-9a-f]{64}$/.test(original) &&
            saved?.book===book && saved.revision===revision && saved.slug===slug && record(saved.params) &&
            same({...base,...saved.params},previous);
    }
    if (!matches(item)) return null;
    return {changes,starterAlt:diagram.alt,apply(question) {
        if (!matches(question)) return false;
        const targets=fields(question);
        if (new Set(targets.map(t=>t.owner)).size!==targets.length) return false;
        if (targets.some(({owner,key},i)=>old[i]!==next[i] && !Object.getOwnPropertyDescriptor(owner,key)?.writable)) return false;
        targets.forEach(({owner,key},i)=>{ if (old[i]!==next[i]) owner[key]=next[i]; });
        return true;
    }};
}
