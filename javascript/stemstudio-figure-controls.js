// Hide inactive controls without discarding values when a teacher switches modes.
export function figureControlVisible(source, key, values) {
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
