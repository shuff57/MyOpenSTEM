// These drawings use bookSHelf's annotated SVG, including its eye line,
// magnifiers and legend. A generator with the same name is not a substitute.
import {book,entries,textbookRevision} from './stemstudio-book-catalog.js?v=1';
import {allProblems,changedParams,initialValues} from './bookshelf/c4f4890232/controls.js';
import {applyRecipe,drawFor,generatorParams,ownsControls,recipeAlt,recipeAltGaps,recipeApplies,
    recipeFits,recipeNotes,recipeSchema,relinkLabels} from './bookshelf/aa7d3563c8/recipes.js';
import {draftBody} from './bookshelf/c4f4890232/drafts.js';

const record=value=>value!==null && typeof value==='object' && !Array.isArray(value);
const pairsEqual=(a,b)=>record(a) && record(b) && Object.keys(a).length===Object.keys(b).length &&
    Object.keys(a).every(key=>Object.hasOwn(b,key) && a[key]===b[key]);
const salts=['KNO₃','NaCl','Ce₂(SO₄)₃'];
const editable={
    'density-by-displacement':['before','after','color'],
    'definition-measurement':['mass'],
    'meniscus-at-eye-level':['volume'],
    'neon-spectrum':['custom'],
    'solubility-bars':['data']
};
const shapeError='Choose a supported CHEM 11 figure with its original generator and recipe.';
const settingsError='These settings do not fit the textbook drawing. Check the readings, labels and scale.';
const invalid=message=>{ throw new Error(message); };
export const textbookId=entry=>'book-'+book+'-'+entry.slug;

export function textbookEntry(figure) {
    if (!record(figure) || figure.markup || figure.source || figure.pdfDrawing || figure.pdfObjects) return null;
    if (!Object.hasOwn(figure,'bookRecipe')) return entries.find(e=>textbookId(e)===figure.id) || null;
    const saved=figure.bookRecipe;
    if (!/^studio-[0-9a-f]{64}$/.test(figure.id) || saved?.book!==book ||
        !record(saved.params)) return null;
    return entries.find(e=>e.slug===saved.slug && saved.revision===textbookRevision(e)) || null;
}

// This is the teacher's private, editable source. Only the re-encoded PNG
// and reviewed description travel into a student's question or printout.
export function savedTextbook(entry,drawing,id,alt) {
    if (drawing.original) return {id:textbookId(entry),alt};
    if (!/^studio-[0-9a-f]{64}$/.test(id)) invalid('The picture could not be saved. Try again.');
    const params={...drawing.params};
    // The generator default (22.4 mL) differs from the published reading.
    // An empty object would become [] after a PHP associative JSON round trip.
    if (entry.recipe==='meniscus-at-eye-level' && !Object.keys(params).length) params.volume=drawing.values.volume;
    return {id,alt,bookRecipe:{book,revision:textbookRevision(entry),slug:entry.slug,params}};
}

export function bookFile(entry,drawing,alt) {
    return draftBody({book,entry,generator:entry.generator,params:{...drawing.params},alt,reason:'',
        recipe:entry.recipe,recipeNote:drawing.notes.join(' '),url:'https://oerbookshelf.app/shelf/chem-11/'});
}

// No URL is followed. Never copy a file's notes, HTML, provenance or answer
// settings to the draft. Its proposed alt text is shown only for review.
export function readBookFile(raw) {
    const entry=entries.find(e=>e.figure_number===raw?.figure);
    if (!entry || raw?.kind!=='figure' || raw.book!==book || raw.generator!==entry.generator ||
        raw.recipe!==entry.recipe || raw.base?.generator!==entry.generator ||
        !pairsEqual(raw.base.params,entry.params) || !record(raw.params) ||
        (Object.hasOwn(raw,'revision') && raw.revision!==textbookRevision(entry))) invalid(shapeError);
    const alt=typeof raw.alt==='string' && raw.alt.length<=500 ? raw.alt.trim() : '';
    return {entry,params:raw.params,alt};
}

const number=(key,label,min,max,step)=>({key,label,kind:{min,max,step,type:step===1?'int':'float'}});
function formFields(schema,recipe) {
    if (recipe==='neon-spectrum') return [20,21,22].map(mass=>
        number('peak'+mass,'Abundance at m/z '+mass+' (%)',.01,99.98,.01));
    if (recipe==='solubility-bars') return salts.flatMap((salt,i)=>[20,60].map(temp=>
        number('solute'+i+'at'+temp,salt+' at '+temp+' °C',0,120,1)));
    return editable[recipe].map(key=>{
        const field=schema.params.find(p=>p.key===key);
        if (key==='before' || key==='after') return {...field,kind:{...field.kind,max:25}};
        return field;
    });
}

function toForm(recipe,values) {
    const fields={};
    if (recipe==='neon-spectrum') {
        const peaks=values.custom.split(',');
        if (peaks.length!==3) invalid('Enter the three neon peaks at m/z 20, 21 and 22.');
        for (const [index,peak] of peaks.entries()) {
            const match=/^(20|21|22):(\d{1,2}(?:\.\d{1,2})?)$/.exec(peak.trim());
            if (!match || Number(match[1])!==index+20) invalid('Keep the three peaks in mass order, with up to two decimal places.');
            fields['peak'+match[1]]=Number(match[2]);
        }
    } else if (recipe==='solubility-bars') {
        const rows=values.data.split(/\r?\n/);
        if (rows.length!==3) invalid(settingsError);
        rows.forEach((row,i)=>{
            const cells=row.split(',').map(s=>s.trim());
            if (cells.length!==3 || cells[0]!==salts[i] || !cells.slice(1).every(n=>/^(?:0|[1-9]\d{0,2})$/.test(n)))
                invalid('Keep all three salts in book order. Enter whole grams per 100 g water.');
            fields['solute'+i+'at20']=Number(cells[1]);
            fields['solute'+i+'at60']=Number(cells[2]);
        });
    } else {
        for (const key of editable[recipe]) fields[key]=values[key];
    }
    return fields;
}

// Rebuild from the opening values on every edit. In particular, swapping
// two percentages or reusing a previous cylinder reading can never cause
// a cascading replacement in the labels or accessible description.
function toValues(recipe,opening,fields,form) {
    if (!record(fields) || Object.keys(fields).length!==form.length) invalid(settingsError);
    for (const {key,label,kind} of form) {
        const n=fields[key];
        if (kind.type==='choice') {
            if (!kind.options.includes(n)) invalid(settingsError);
        } else {
            const scale=Math.round(1/kind.step);
            if (!Number.isFinite(n) || n<kind.min || n>kind.max || Math.round(n*scale)/scale!==n)
                invalid(label+' must be between '+kind.min+' and '+kind.max+' in steps of '+kind.step+'.');
        }
    }
    const values={...opening};
    if (recipe==='neon-spectrum') {
        if (Object.values(fields).reduce((total,n)=>total+Math.round(n*100),0)!==10000)
            invalid('The three abundances must add up to 100%.');
        values.custom=[20,21,22].map(mass=>mass+':'+fields['peak'+mass]).join(',');
    } else if (recipe==='solubility-bars') {
        values.data=salts.map((salt,i)=>[salt,fields['solute'+i+'at20'],fields['solute'+i+'at60']].join(', ')).join('\n');
    } else {
        if (recipe==='density-by-displacement' && fields.before>=fields.after)
            invalid('The submerged rock must raise the water level. Choose a larger second reading.');
        for (const {key} of form) {
            values[key]=fields[key];
            Object.assign(values,relinkLabels(recipe,key,opening,values));
        }
    }
    return values;
}

function describe(entry,p,fields) {
    switch (entry.recipe) {
        case 'density-by-displacement':
            return 'A cylinder with 1 mL divisions shows '+p.lab_before+' of water before and '+p.lab_after+
                ' after a rock is fully submerged.';
        case 'definition-measurement':
            return 'The digital balance displays '+p.mass+' g. The same mass appears below the scale.';
        case 'meniscus-at-eye-level': {
            const whole=Math.floor(p.volume),tenths=Math.round(p.volume*10)%10;
            return 'The eye-level line meets the bottom of the meniscus '+
                (tenths ? tenths+(tenths===1?' tenth':' tenths')+' of the way from '+whole+' mL to '+(whole+1)+' mL.'
                    : 'at the '+whole+' mL mark.');
        }
        case 'neon-spectrum':
            return 'For singly charged neon ions, the peaks at nominal m/z 20, 21 and 22 have abundances of '+
                fields.peak20+'%, '+fields.peak21+'% and '+fields.peak22+'%, respectively.';
        case 'solubility-bars':
            return 'Approximate grams of solute per 100 g water at 20 °C and 60 °C, respectively. '+
                salts.map((salt,i)=>salt+' '+fields['solute'+i+'at20']+' and '+fields['solute'+i+'at60']).join(', ')+'.';
    }
}

// Preserve the book's SVG and generator data for interchange. Edited peaks
// may put a percentage above the viewBox or against its neighbour. Give
// just the local student raster enough headroom and a small horizontal gap.
export function studentDrawing(entry,drawing) {
    // An SVG loaded into an image can animate even when the surrounding
    // document disables motion. Use the book's static print state for
    // students and the preview, as in util/studio_book_recipes.py.
    const svg=drawing.svg.replace(/^@media screen and \(prefers-reduced-motion:no-preference\)\{[^\n]*\}\n/gm,'');
    if (svg.includes('animation:')) invalid('This diagram needs a still picture for the worksheet.');
    if (entry.recipe!=='neon-spectrum' || drawing.original) return svg;
    const pattern=/<text x="([\d.]+)" y="([\d.]+)" font-size="([\d.]+)" [^>]*>([\d.]+%)<\/text>/g;
    const peaks=Array.from(svg.matchAll(pattern),m=>({x:Number(m[1]),y:Number(m[2]),font:Number(m[3]),label:m[4]}));
    if (peaks.length!==3 || peaks.some((p,i)=>parseFloat(p.label)!==drawing.fields['peak'+(20+i)]))
        invalid('The abundance labels do not match the readings. Check the spectrum.');
    const extra=Math.max(0,...peaks.map(({font,y})=>Math.ceil(font+2-y)));
    let copy=svg.replace(pattern,(tag,x,y,size,label)=>{
        // Adjacent peaks are one tick apart. Condense only wide labels
        // that share a vertical band. Leave short percentages unchanged.
        if (label.length<5 || !peaks.some(p=>p.x!==Number(x) && Math.abs(p.x-x)<70 && Math.abs(p.y-y)<Number(size)+3)) return tag;
        return tag.replace('<text ','<text textLength="56" lengthAdjust="spacingAndGlyphs" ');
    });
    if (extra) copy=copy.replace('height="413.12" viewBox="0 0 502.56 413.12"',
        'height="'+(413.12+extra)+'" viewBox="0 -'+extra+' 502.56 '+(413.12+extra)+'"');
    return copy;
}

// These diagram recipes own their controls. Only the recipe may turn
// them into generator data, so a file cannot introduce arbitrary shapes.
function diagramRenderer(entry,wasm) {
    const {recipe,generator}=entry;
    const schema=recipeSchema(recipe);
    const form=schema.params;
    function draw(fields) {
        if (!record(fields) || Object.keys(fields).length!==form.length) invalid(settingsError);
        for (const {key,label,kind} of form) {
            if (!Object.hasOwn(fields,key)) invalid(settingsError);
            const value=fields[key];
            if (kind.type==='int' && !Number.isInteger(value)) invalid(label+' needs a whole number.');
            if (kind.type==='text' && (typeof value!=='string' || !value.trim() || value.length>500 ||
                /[<>\p{Cc}\p{Cf}\p{Cs}\p{Zl}\p{Zp}]/u.test(value)))
                invalid('Use a visible, single line of plain text for '+label+'.');
            if (kind.type==='choice' && !kind.options.includes(value)) invalid(settingsError);
        }
        const values={...fields};
        const problems=Object.values(allProblems(schema,values)).flat();
        if (problems.length) invalid(problems[0]);
        const params=changedParams(schema,values);
        const original=pairsEqual(params,entry.params);
        const alt=original ? entry.alt : recipeAlt(recipe,values,entry.alt) ?? entry.alt;
        const raw=drawFor(wasm,recipe,generator,JSON.stringify(generatorParams(recipe,values)));
        const svg=applyRecipe(recipe,raw,{cls:entry.cls,title:entry.title,alt},values);
        const gaps=recipeAltGaps(recipe,values,entry.alt);
        // The pinned description does not state the changed volume ratio.
        if (recipe==='dilution-comparison' && values.factor==='1.5') gaps.push('Volume factor');
        const notes=recipeNotes(recipe,raw);
        if (recipe==='molecular-prefixes' && !original)
            notes.push('Check both compound names against the elements and atom counts you chose.');
        return {values,fields,params,alt,svg,original,notes,gaps};
    }
    function restore(params) {
        if (!record(params)) invalid(settingsError);
        const {values,unknown}=initialValues(schema,params);
        if (unknown.length) invalid(settingsError);
        return draw(values);
    }
    return {form,draw,restore};
}

export function bookRenderer(entry,wasm) {
    if (!entries.includes(entry) || !recipeFits(entry.recipe,entry.generator)) invalid(shapeError);
    const {recipe,generator}=entry;
    if (ownsControls(recipe,generator)) return diagramRenderer(entry,wasm);
    const schema=JSON.parse(wasm.param_schema(generator));
    const {values:opening,unknown}=initialValues(schema,entry.params);
    if (unknown.length) invalid(shapeError);
    const form=formFields(schema,recipe);
    function draw(fields) {
        const values=toValues(recipe,opening,fields,form);
        const params=changedParams(schema,values);
        if (Object.keys(allProblems(schema,values)).length || !recipeApplies(recipe,entry.params,params)) invalid(settingsError);
        const original=pairsEqual(params,entry.params);
        const alt=original ? entry.alt : describe(entry,values,fields);
        const raw=drawFor(wasm,recipe,generator,JSON.stringify(params));
        let svg;
        try {
            svg=applyRecipe(recipe,raw,{cls:entry.cls,title:entry.title,alt});
        } catch (err) {
            if (recipe==='solubility-bars' && err.message.includes('change the chart')) {
                invalid('These bars do not fit the textbook scale. Check for missing or zero readings, or revert your edits.');
            }
            throw err;
        }
        return {values,fields,params,alt,svg,original,notes:recipeNotes(recipe,raw)};
    }
    function restore(params) {
        if (!record(params) || Object.values(params).some(v=>!['string','number','boolean'].includes(typeof v) ||
            (typeof v==='string' && v.length>500))) invalid(settingsError);
        const {values,unknown}=initialValues(schema,params);
        if (unknown.length || Object.keys(allProblems(schema,values)).length) invalid(settingsError);
        const fields=toForm(recipe,values);
        const derived=toValues(recipe,opening,fields,form);
        // Compare the complete profile, even for the two book recipes that
        // accept arbitrary generator settings. Only data may differ there.
        for (const key of ['custom','data']) {
            if (editable[recipe].includes(key)) values[key]=derived[key];
        }
        if (!pairsEqual(values,derived)) invalid(settingsError);
        return draw(fields);
    }
    return {form,draw,restore};
}

// The 12 MB engine is fetched from this installation on the first edit.
// Failed loads can be retried without losing the previously saved image.
let runtime;
export async function openBookRenderer(entry) {
    runtime??=import('./bookshelf/c4f4890232/wasm/vershion_figures_wasm.js').then(async wasm=>{
        await wasm.default();
        return wasm;
    }).catch(()=>{
        runtime=null;
        invalid('The local textbook renderer could not load. Your saved picture is still available. Try again.');
    });
    return bookRenderer(entry,await runtime);
}
