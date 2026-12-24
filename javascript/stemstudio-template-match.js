// Shared by the assignment picker and the offline teacher editor. Keep
// this text matcher independent of textbook assets and answer keys.
// Keep short scientific terms intact. In particular, linear isn't a match
// for nonlinear, and ions shouldn't match the end of every "equations".
const forms = new Map(Object.entries({
    solving:'solve', solved:'solve', balancing:'balance', balanced:'balance', finding:'find',
    quadratics:'quadratic', vertices:'vertex', matrices:'matrix', axes:'axis', indices:'index',
    cellular:'cell', gases:'gas', molarity:'molar concentration'
}));
function topicWord(word) {
    if (forms.has(word)) return forms.get(word);
    // "Tables" is the picker format. A periodic table is a different topic.
    if (word==='tables' || !/^[a-z]{3,}s$/.test(word) || /(?:ss|us|is|ics|series|species)$/.test(word)) return word;
    if (word.endsWith('ies')) return word.slice(0,-3)+'y';
    if (/(?:ss|sh|ch|x|z)es$/.test(word)) return word.slice(0,-2);
    return word.slice(0,-1);
}
const topicWords = text => (text.normalize('NFKD').toLowerCase().replace(/\p{M}/gu,'')
    .replace(/\bnon[\s‐–-]+linear\b/g,'nonlinear')
    .replace(/['’]s\b/g,'s').match(/[\p{L}\p{N}]+/gu) || []).map(topicWord).join(' ');
export function indexTemplate(entry,description) {
    const pad=(...fields)=>' '+topicWords(fields.join(' '))+' ';
    return {
        title:pad(entry.title),
        topics:pad(entry.subject,entry.topic,entry.unit,entry.objective),
        // Randomized questions already include their visible first prompt.
        other:pad(entry.level,description,entry.question.variants?'':entry.question.prompt)
    };
}

// The picker scores every entry for one keystroke. Tokenize once, without
// retaining a history of searches or exposing search metadata in a draft.
let lastQuery;
export function matchTemplate(index,query) {
    if (!query) return 1;
    if (lastQuery?.query!==query) {
        const phrase=topicWords(query);
        if (!phrase) return 1;
        const all=phrase.split(' ');
        const significant=all.filter(term=>!/^(?:a|an|the|of|to|and|for|in|on|with)$/.test(term));
        const terms=(significant.length?significant:all).map(term=>({
            word:' '+term+' ',
            prefix:term.length>=3 && /^\p{L}+$/u.test(term)?' '+term:null
        }));
        lastQuery={query,phrase:' '+phrase+' ',terms};
    }
    const {phrase,terms}=lastQuery;
    let score=index.title===phrase?30:index.title.includes(phrase)?15:0;
    for (const {word,prefix} of terms) {
        if (index.title.includes(word)) score+=5;
        else if (index.topics.includes(word)) score+=4;
        else if (index.other.includes(word)) score+=3;
        // Teachers can still type a partial word. Short units and numbers
        // must match a whole token rather than the start of a longer one.
        else if (prefix && (index.title.includes(prefix) || index.topics.includes(prefix) || index.other.includes(prefix))) score++;
        else return 0;
    }
    return score;
}
