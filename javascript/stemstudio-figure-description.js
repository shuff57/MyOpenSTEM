// Both editors use the same test before carrying a student description to
// an updated picture. Optional guides can disclose a location even when
// the separate answer key was off for both renderings.
export function hiddenFigureDetails(studentEdits, id, definitions, before = {}, after = {}) {
    const remaining = studentEdits(id, definitions, after);
    if (Object.keys(studentEdits(id, definitions, before)).some(key => !Object.hasOwn(remaining, key))) return true;
    if (id !== 'titration-curve') return false;
    const level = (key, values) => {
        const style = values[key] ?? definitions[key]?.[3];
        // Older diagrams supplied only the boolean half-equivalence guide.
        if (key === 'half_mark' && values.half && style === 'Not marked') return 2;
        return style === 'Dot' ? 1 : !style || style === 'Not marked' ? 0 : 2;
    };
    return ['equiv', 'half_mark'].some(key => level(key, before) > level(key, after));
}
