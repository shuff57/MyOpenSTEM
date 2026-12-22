// A color edit can leave every reading unchanged. Keep a teacher's own
// description, but do not reuse a previous value after a measurement edit.
const profiles={
    'definition-measurement':['mass'],
    'density-by-displacement':['before','after'],
    'meniscus-at-eye-level':['volume'],
    'neon-spectrum':['peak20','peak21','peak22'],
    'solubility-bars':['solute0at20','solute0at60','solute1at20','solute1at60','solute2at20','solute2at60']
};

export const normalizeDescription=text=>text.normalize('NFKC').replace(/[\s\p{Cf}]+/gu,' ').trim();

// Only recognize direct readings. A description can also include the scale
// capacity, a tick interval or the dry mass, so don't assume that every
// number is a measurement or try to evaluate free-form chemistry text.
function statedReading(recipe,fields,text) {
    if (recipe!=='definition-measurement' && recipe!=='meniscus-at-eye-level') return null;
    const measured=recipe==='definition-measurement' ? fields.mass : fields.volume;
    const units=recipe==='definition-measurement'
        ? {mg:1,g:1000,kg:1000000,milligram:1,gram:1000,kilogram:1000000}
        : {ml:1,l:1000,milliliter:1,millilitre:1,liter:1000,litre:1000};
    const quantities=new Set();
    let matches=false;
    for (const [,value,unit] of text.matchAll(/(?:^|[^\p{L}\d.,])([+−-]?\d+(?:[.,]\d+)?) *(mg|kg|g|ml|l|(?:milli|kilo)?grams?|(?:milli)?lit(?:er|re)s?)\b/giu)) {
        // SI prefixes and symbols are case-sensitive. In particular ML
        // cannot stand for a millilitre. Written unit names may use capitals.
        const scale=unit.length<=2 && !/^(?:mg|kg|g|m[Ll]|[Ll])$/.test(unit)
            ? undefined : units[unit.toLowerCase().replace(/s$/,'')];
        quantities.add(value+unit);
        if (!scale) continue;
        // Compare in milligrams or tenths of a millilitre, preserving
        // significant differences instead of rounding the teacher's input.
        const expected=recipe==='definition-measurement'?Math.round(measured*1000)/scale:Math.round(measured*10)/(10*scale);
        if (Number(value.replace(',','.'))===expected ||
            (/^\d{1,3},\d{3}$/.test(value) && Number(value.replace(',',''))===expected)) matches=true;
    }
    if (quantities.size!==1) return null;
    if (matches) return true;
    if (/\b(?:capacity|rated|divisions?|increments?|ticks?|range|between|halfway|tenths?)\b/i.test(text)) return null;
    return false;
}

export function bookDescriptions(recipe,starterAlt,base) {
    const keys=Object.hasOwn(profiles,recipe) && profiles[recipe];
    const spaced=text=>text.replace(/[\s\p{Cf}]+/gu,' ').trim();
    const key=drawing=>drawing && JSON.stringify(keys ? keys.map(k=>drawing.fields[k]) : drawing.params);
    const generated=(drawing,text)=>!!(drawing && (spaced(text)===spaced(drawing.alt) ||
        (drawing.original && spaced(text)===spaced(starterAlt))));
    const originals=new Set([base?.alt,starterAlt].filter(Boolean).map(normalizeDescription));
    const stale=(drawing,text,source)=>{
        if (!drawing || !text || generated(drawing,text)) return false;
        const normalized=normalizeDescription(text);
        // A teacher can paste the published wording into an already edited
        // copy, after the original dialog and its local history have closed.
        if (base && originals.has(normalized) && key(base)!==key(drawing)) return true;
        const observed=statedReading(recipe,drawing.fields,normalized);
        return observed===null ? source!==key(drawing) : !observed;
    };
    return {key,generated,stale,measurement:!!keys};
}
