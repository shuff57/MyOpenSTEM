// The PNG renderer begins with verSHion start_params(), whereas catalog.json
// lists each field's raw default. Keep only the differences for the renderer
// pinned by deploy/nas/prepare-vershion.sh. Never replace an explicit edit.
const opening = {
    'angles': {"letters": false, "shade": false},
    'bar-chart': {"cat_title": "Way to school", "title": "How we get to school"},
    'bohr-model': {"nucleus": "Balls"},
    'box-plot': {"data": ""},
    'cell-cycle': {"pointer": "S", "readout": "DNA amount"},
    'cell-diagram': {"cell": "Plant cell"},
    'cone': {"fill": "White"},
    'coordinate-grid': {"equations": ""},
    'cylinder': {"fill": "White"},
    'gas-syringe': {"mag_show": "Instrument and magnifier"},
    'heating-cooling-curve': {"curve_color": "#c0392b", "plateau_labels": "The change (Melting)", "scale": "To scale"},
    'kite': {"fill": "#ffffff", "flip": true},
    'leaf-cross-section': {"label_size": "Large"},
    'length-reading': {"mag_show": "Ruler and one magnifier above"},
    'line-spectrum': {"strips": "Hydrogen; Helium; Sodium; Unknown = Hydrogen + Sodium"},
    'mapping-diagram': {"fill": "White", "inputs": "", "outputs": "", "pairs": ""},
    'mass-reading': {"mag_show": "Instrument and magnifier"},
    'mass-spectrum': {"element": "Magnesium", "relative": false, "values": true},
    'micropipette-reading': {"shape": "Short body, long shaft and tip"},
    'number-line': {"inequality": ""},
    'ogive': {"read": "Value at a percentile"},
    'orbital-diagram': {"config": false, "element": "8 O - Oxygen"},
    'osmosis': {"answer_key": true},
    'parallel-lines': {"marked": "", "unknown": ""},
    'parallelogram': {"fill": "#ffffff"},
    'particle-diagram': {"a_charge": "−", "b_charge": "+", "b_count": 4, "b_shade": "White", "b_size": "S"},
    'ph-reading': {"meter": "Probe in a beaker"},
    'photoelectron-spectrum': {"element": "11 Na - Sodium"},
    'photosynthesis': {"show_graph": true},
    'pie-chart': {"key": "Right", "labels": "Name and percent", "title": "How we get to school", "title_kind": "Chart title"},
    'prism': {"fill": "White"},
    'projectile-motion': {"ball_at": "Is centred on the ground line"},
    'pyramid': {"fill": "White"},
    'rectangle': {"fill": "#ffffff"},
    'regular-polygon': {"fill": "#ffffff"},
    'ruler-reading': {"magnify": "Ruler and magnifiers"},
    'soil-texture': {"guides": true},
    'sphere': {"fill": "White"},
    'temperature-reading': {"mag_show": "Instrument and magnifier"},
    'trapezoid': {"fill": "#ffffff"},
    'triangle': {"fill": "#ffffff"},
    'vector-diagram': {"bold": true, "res_style": "Dashed"},
    'venn-diagram': {"fill": "Blue"},
    'volume-by-displacement': {"arrow": false, "marble_color": "Gray"},
    'volume-reading': {"mag_show": "Instrument and magnifier"},
    'xylem-phloem': {"label_size": "Large", "view": "Stem"},
};

export function prepareFigureCatalog(figures) {
    for (const [id,overrides] of Object.entries(opening)) {
        const params=figures[id]?.[3];
        for (const [key,value] of Object.entries(overrides)) {
            if (params?.[key]) params[key][3]=value;
        }
    }
}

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
