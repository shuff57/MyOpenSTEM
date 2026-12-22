import {entries as textbook} from './stemstudio-book-catalog.js?v=1';
import {bookTopics} from './stemstudio-book-topics.js?v=2';
import {indexTemplate} from './stemstudio-template-match.js?v=1';
export {matchTemplate} from './stemstudio-template-match.js?v=1';

// Search metadata stays on the picker entry. Only entry.question is copied
// into a draft, so search terms never become student text or answer keys.
export const questionFormats = {
    '':'All', interactive:'Interactive figures', pinned:'Answers on a figure',
    table:'Tables', multipart:'Multipart', selection:'Choice or matching',
    number:'Numbers', expression:'Expressions or equations', text:'Short text',
    variants:'Randomized numbers'
};

const types = {
    figurepoints:['interactive','Plot points'], plot:['interactive','Draw a graph'],
    trig:['interactive','Graph a wave'], figuretarget:['interactive','Mark a location'],
    figuretriangle:['interactive','Adjust a triangle'], figuregrid:['interactive','Resize on a grid'],
    figuremolecule:['interactive','Explore a 3D molecule'],
    figureangle:['interactive','Use a protractor'], flower3d:['interactive','Select on a 3D flower'],
    plantcell:['interactive','Select in 3D'], multipart:['multipart','Multipart'], table:['table','Table'],
    choices:['selection','Multiple choice'], multans:['selection','Select all'], matching:['selection','Matching'],
    number:['number','Number'], numfunc:['expression','Expression'], chemeqn:['expression','Chemical equation'],
    string:['text','Short text']
};

const count = (n,what) => n+' '+what+(n===1?'':'s');
// Teachers may know the same activity by the diagram's published title or
// the starter's title. Only index the public names, never the answer fields.
const bookTitles = new Map(textbook.map(e=>['book-chem-11-'+e.slug,e.title]));
const starterTitles = new Map(bookTopics().map(e=>[e.question.diagram.id,e.title]));

export function describeTemplate(entry) {
    const q=entry.question;
    const [format,label]=types[q.type] || ['other','Question'];
    const action=q.graph ? 'Line graph' : q.type==='plot' ? {
        vector:'Draw a vector', line:'Draw a line', dot:'Plot points', lineseg:'Draw line segments'
    }[q.plotMode] : '';
    const formats=[format], detail=[action || label], terms=[entry.description,label,action];
    if (/\bIM[123]\b/.test(entry.subject)) terms.push('integrated math mathematics');
    const bookTitle=bookTitles.get(q.diagram?.id);
    if (bookTitle) terms.push('chem11',bookTitle);
    // A single question can have answers both on and below the diagram.
    if (q.pin || q.parts?.some(p=>p.pin)) {
        formats.push('pinned','interactive');
        detail.push('Answer on figure');
        terms.push('pinned answer on figure diagram');
    }
    if (formats.includes('interactive')) terms.push('interactive figure');
    if (q.type==='figuremolecule') {
        terms.push(q.molecule,'VSEPR molecular geometry bond angles');
        if (q.molecule==='NH3') terms.push('ammonia lone pairs');
        if (q.molecule==='PCl5') terms.push('phosphorus pentachloride');
    }
    if (['figurepoints','plot','trig'].includes(q.type)) terms.push('graphing plotting');
    if (q.diagram || q.figure || q.targetImage) terms.push('figure diagram',q.diagram?.id,q.figure,q.targetImage?.id);
    // A single task can mix calculations, typed expressions and choices.
    // Index each response type once and only use the public instructions.
    if (q.parts) {
        for (const type of new Set(q.parts.map(part=>part.type))) {
            if (!Object.hasOwn(types,type)) continue;
            const [partFormat,partLabel]=types[type];
            if (!formats.includes(partFormat)) formats.push(partFormat);
            detail.push(partLabel);
        }
        terms.push(...q.parts.map(part=>part.prompt));
        detail.push(count(q.parts.length,'part'));
    }
    if (formats.includes('selection')) terms.push('selected response');
    if (formats.includes('expression')) terms.push('symbolic response');
    if (formats.includes('number')) terms.push('numbers numeric');
    if (q.type==='multans' || q.parts?.some(part=>part.type==='multans')) terms.push('select all that apply');
    for (const part of q.parts || [q]) {
        if (part.type==='matching') terms.push(part.item1,part.item2,part.item3,part.item4);
    }
    if (q.table) {
        const cells=q.table.rows.slice(1).flat().filter(c=>typeof c==='object');
        detail.push(count(cells.length,'answer cell'));
        // Only the printed givens. Never include answers, alternate
        // spellings, dropdown values or the right side of a matching pair.
        terms.push('tables graded cells',...q.table.rows.flat().filter(c=>typeof c==='string'));
        if (cells.some(c=>c.options?.length)) terms.push('dropdown drop-down');
    }
    if (q.variants) {
        formats.push('variants');
        detail.push(count(q.variants.trim().split(/\r?\n/).length,'version'));
        // The tile shows the first student value instead of {{value}}.
        // Never index the second column of the value/answer pairs.
        terms.push('randomized variants versions',q.prompt.replace('{{value}}',q.variants.split(',')[0]));
    }
    detail.push(count(q.points,'point'));
    const formatSummary=detail.join(' · ');
    terms.push(formatSummary);
    const description=terms.filter(Boolean).join(' ');
    return {...entry,formats,formatSummary,description,templateIndex:indexTemplate(entry,description)};
}

// Match the different course names used by the illustration libraries
// without changing their displayed subjects, captions or student alt text.
const subjectTerms = {
    'Integrated Math 1':'im1 integrated mathematics',
    'Algebra 1 / IM1':'integrated math mathematics',
    'Geometry':'im2 integrated math mathematics',
    'Introduction To Stats':'statistics',
    'CHEM 11':'chemistry chem11'
};
// These drawings support lessons outside their primary catalog subject.
// Keep the associations local to the specific models used in those lessons.
const im3 = new Set(['complex-plane','sequences-series','coordinate-grid','conic-sections']);
const physicalScience = new Map([
    ['free-body-diagram','net force'], ['pendulum','conservation of energy'],
    ['energy-bar-chart','energy transfer'], ['motion-graphs','motion'],
    ['waves','waves'], ['native-wave','waves'],
    ['heating-cooling-curve','phase changes'], ['native-heating','phase changes'],
    ['particle-diagram','states of matter'], ['volume-by-displacement','density'],
    ['book-chem-11-density-by-displacement','density'],
    ['book-chem-11-thermal-equilibrium','energy transfer']
]);
export function searchableEntry(entry) {
    const extra = [subjectTerms[entry.subject]];
    if (bookTitles.has(entry.id)) extra.push('chemistry chem11 editable textbook figure',starterTitles.get(entry.id));
    if (im3.has(entry.id)) extra.push('im3 integrated math mathematics');
    if (physicalScience.has(entry.id)) extra.push('physical science',physicalScience.get(entry.id));
    return extra.some(Boolean) ? {...entry,description:[entry.description,...extra].filter(Boolean).join(' ')} : entry;
}

// Different illustrations can have the same caption and section. Use
// stable labels even when a search or question-specific ranking reorders them.
export function figureVariants(figures) {
    const groups=new Map(), variants=new Map();
    for (const [id,[title,subject]] of Object.entries(figures)) {
        const key=JSON.stringify([subject,title]);
        if (!groups.has(key)) groups.set(key,[]);
        groups.get(key).push(id);
    }
    for (const ids of groups.values()) {
        if (ids.length>1) ids.forEach((id,i)=>variants.set(id,'Version '+(i+1)+' of '+ids.length));
    }
    return variants;
}

// Use the catalog's compact course identifiers as a single search term.
// The ordinary substring matcher would match "I" and "1" almost everywhere.
// Algebra II belongs to Integrated Math 3, and Geometry to Integrated Math 2.
const levels = {i:1,ii:2,iii:3,one:1,two:2,three:3};
const level = word => levels[word.toLowerCase()] || Number(word);
export function catalogQuery(text) {
    return text.normalize('NFKC')
        .replace(/\b(?:(?:integrated[\s-]*)?math(?:ematics)?|im)[\s-]*(iii|ii|i|one|two|three|[123])\b/gi,
            (_,n)=>'im'+level(n))
        .replace(/\b(?:algebra|alg)[\s-]*(ii|i|one|two|[12])\b/gi,
            (_,n)=>level(n)===1?'im1':'im3')
        // Keep course 11 together so a measurement of 11 doesn't match.
        .replace(/\bchem(?:istry)?[\s-]*11\b/gi,'chem11')
        .replace(/\bphys(?:ical)?[\s-]+(?:sci|sciences?)\b/gi,'physical science')
        .replace(/\b(?:phys(?:ics)?|chem(?:istry)?)(?:[\s-]*(?:i|one|1))?\b/gi,
            term=>/^phys/i.test(term)?'physics':'chemistry')
        .replace(/\bstats\b/gi,'statistics')
        .replace(/\b(graph|figure|equation)s\b/gi,'$1');
}

export function templateQuery(text) {
    return catalogQuery(text)
        // A course name alone should exclude unrelated chemistry topics.
        .replace(/^\s*geometry\s*$/i,'im2')
        .replace(/\bchoice or matching\b/gi,'selected response')
        .replace(/\bexpressions or equations?\b/gi,'symbolic response')
        .replace(/\b(?:mcqs?|multiple[\s-]+choices)\b/gi,'multiple choice')
        .replace(/\b(?:multi(?:ple)?[\s-]*select|select[\s-]+all(?:[\s-]+that[\s-]+apply)?)\b/gi,'select all that apply')
        .replace(/\bmulti[\s-]+part\b/gi,'multipart')
        .replace(/\banswers? on (?:a |the )?(?:diagram|figure)\b/gi,'pinned');
}
