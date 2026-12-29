// v2 settings contain the opening values actually used by the renderer.
// Reject an old cached catalog instead of mixing it with current controls.
export function prepareFigureCatalog(figures, images) {
    for (const [id,[,,,settings]] of Object.entries(figures)) {
        if (images && Object.keys(settings).length && !/^vs-[a-f0-9]{64}$/.test(images[id])) {
            throw new Error('Reload Studio to get the current figure images.');
        }
        for (const field of Object.values(settings)) {
            if (!field[4]?.type) throw new Error('Reload Studio to get the current figure settings.');
        }
    }
}

// Some verSHion desktop controls get their label from the surrounding
// card. Flat forms need a standalone caption and distinct accessible names.
const words = {
    obj:'Object 1', obj2:'Object 2', obj3:'Object 3', ang:'Angle', cont:'Contact force',
    ten:'Tension', grav:'Gravity', norm:'Normal force', fric:'Friction', app:'Applied force',
    vel:'Velocity', acc:'Acceleration', len:'Length', h:'Height', lab:'label',
    xlabel:'Horizontal axis title', ytitle:'Vertical axis title', eq:'Equivalence point',
    half:'Half-equivalence point',
};
function caption(key) {
    const name=key.split('_').map(word=>Object.hasOwn(words,word)?words[word]:word).join(' ');
    return name.charAt(0).toUpperCase()+name.slice(1);
}

export function figureDisplayLabels(params, live) {
    const labels={}, counts=new Map();
    for (const [key,[raw,,,,meta]] of Object.entries(params)) {
        // A fresh preview might switch a contextual caption back to the raw label.
        const text=(live ? live[key] : meta.display) || raw || caption(key);
        // A short desktop caption and subtitle share a separator. Preserve
        // spaced pipes used in multiline syntax examples.
        const label=text.replace(/^([^|]*\S)\|(\S[^|]*)$/, '$1 ($2)');
        labels[key]=label;
        counts.set(label,(counts.get(label)||0)+1);
    }
    for (const [key,label] of Object.entries(labels)) {
        if (counts.get(label)>1) labels[key]=label+' ('+key.replaceAll('_',' ')+')';
    }
    return labels;
}

export function figureInput([,kind,,,meta]) {
    if (kind==='number' || kind==='integer') {
        // A float step is a slider increment. Typed values need not fall on its grid.
        return {type:'number',min:meta.min,max:meta.max,step:kind==='integer'?1:'any'};
    }
    if (kind==='choice') return {choices:new Map(meta.options.map(value=>[value,value]))};
    if (kind==='bool') return {type:'checkbox'};
    if (kind==='color') return {type:'color'};
    return kind==='multiline' ? {rows:5} : {};
}

// Hide inactive controls without discarding values when a teacher switches modes.
export function figureControlVisible(source, key, values) {
    // The Half-equivalence point menu supersedes the old checkbox.
    if (source === 'titration-curve' && key === 'half') return false;
    if (source === 'lab-apparatus') {
        const instrument = values.instrument ?? 'Cylinder';
        if (key === 'mass') return instrument === 'Balance';
        if (key === 'temperature') return instrument === 'Thermometer';
        if (key === 'volume') return !['Balance', 'Thermometer'].includes(instrument);
    }
    if (source === 'science-comparison') {
        const model = values.model ?? 'Reaction';
        if (key === 'count') return ['Reaction', 'Evaporation', 'Mixture'].includes(model);
        if (key === 'initial' || key === 'final') return model === 'Liquid level';
        // Worksheet figures are saved as static frames.
        if (key === 'seconds' || key === 'animate') return false;
    }
    if (source === 'coordinate-grid' && key === 'shape_fill') return !values.shape_shade;
    if (source === 'spring' && ['unloaded_length','loaded_length','no_load_label'].includes(key)) {
        return (values.picture ?? 'Before and after') === 'Before and after';
    }
    if (source === 'scatterplot') {
        const manual = values.axes_mode === 'Manual';
        if (key === 'break_x' || key === 'break_y') {
            const axis = key.slice(-1);
            const start = values[axis + (manual ? 'min' : '_from')];
            return values.axis_style !== 'None' && (start == null || start === '' || Number(start) > 0);
        }
        if (/^[xy]_(from|to|count_by)$/.test(key)) return !manual;
        if (/^[xy](min|max|step)$/.test(key)) return manual;
    }
    return true;
}

// Keep the editor's numeric inputs consistent with the render of a sparse import.
export function prepareFigureControls(source, values) {
    if (source !== 'scatterplot' || values.axes_mode !== 'Manual') return;
    for (const axis of ['x','y']) {
        const keys = ['min','max','step'].map(s => axis+s);
        if (keys.some(k => Object.hasOwn(values,k))) continue;
        const range = ['_from','_to','_count_by'].map(s => values[axis+s]);
        if (range.some(v => v == null || String(v).trim() === '' || !Number.isFinite(Number(v)))) continue;
        const [lo,hi,step] = range.map(Number);
        if (lo < hi && step > 0) Object.assign(values,{[keys[0]]:lo,[keys[1]]:hi,[keys[2]]:step});
    }
}
