import {suggestedTableMarker,tableModes} from './stemstudio-cell-grading.js?v=13';
import {missingPrintedNames} from './stemstudio-printed-names.js?v=1';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';
import {labelContextProblems} from './stemstudio-label-context.js?v=11';
import {elementSymbols,decayConflict} from './stemstudio-elements.js?v=1';
import {activities,figureScope,sourceFigureIssue} from './stemstudio-figure-context.js?v=5';
import {plotProblem} from './stemstudio-plot-grading.js?v=1';
import {checkSourcePoints,pointProblem} from './stemstudio-credits.js?v=1';

// Mirror stemStudioBalanceLayout. Check the printed slots only. Chemistry,
// coefficient values and credit are still checked by the native engine.
const coefficientLabel='(?:Question )?[1-9][0-9]{0,2}[.):]';
const coefficientDirections=new RegExp(
    '^((?:(?:Directions|Instructions|Balancing (?:chemical )?equations)[.:] )?'+
    '(?:'+coefficientLabel+' )?(?:Please )?Balance (?:(?:each of the|all of the|all the|the|this|each|these) )?'+
    '(?:following )?(?:chemical )?(?:equations?|reactions?)(?: (?:(?:shown|given|listed) )?below)?'+
    '(?: (?:with|using) (?:the )?(?:(?:smallest|lowest|least) )?(?:positive )?(?:whole[ -]number|integer) coefficients'+
    '| by (?:writing|adding|filling in) (?:the )?(?:correct |missing )?coefficients)?[.:]'+
    '(?: (?:Fill in|Enter|Write) (?:(?:all|the) )?(?:([1-8]|one|two|three|four|five|six|seven|eight) )?'+
    '(?:missing )?coefficients[.:])?(?: Ensure the number of atoms on both sides matches[.])?'+
    '(?: '+coefficientLabel+')?) (.+)$','iu');

function linkedCoefficients(prompt,parts) {
    const match=coefficientDirections.exec(prompt);
    if (!match) return false;
    const stated=match[2]?.toLowerCase();
    let text=match[3];
    const ratio=/ (_{3,}(?: *: *_{3,})+)$/.exec(text);
    if (ratio) text=text.slice(0,ratio.index);
    const sides=text.split(/\s*(?:→|->)\s*/);
    if (sides.length!==2) return false;
    const terms=sides.flatMap(side=>side.split('+').map(term=>term.trim()));
    if (terms.length<3 || terms.length>8 || (ratio && ratio[1].split(':').length!==terms.length)) return false;
    const species=new Set(),fields=[];
    for (const term of terms) {
        const slot=/^(_{3,}|\[blank\]|[1-9]\d{0,2}) *([A-Z(][A-Za-z0-9₀-₉()]{0,59})$/u.exec(term);
        if (!slot) return false;
        // ASCII and subscript spellings identify the same species. The
        // link still has to match the actual spelling on the worksheet.
        const name=slot[2].replace(/[₀-₉]/gu,d=>'₀₁₂₃₄₅₆₇₈₉'.indexOf(d));
        if (species.has(name) || !/^(?:(?:[A-Z][a-z]?|\((?:[A-Z][a-z]?(?:[1-9]\d?)?)+\))(?:[1-9]\d?)?)+$/.test(name) ||
            name.match(/[A-Z][a-z]?/g).some(symbol=>!elementSymbols.has(symbol))) return false;
        species.add(name);
        if (!/^\d/.test(slot[1])) fields.push(slot[2]);
        else if (ratio) return false;
    }
    if (fields.length<2 || fields.length!==parts.length) return false;
    if (stated && Number(stated)!==fields.length &&
        ['','one','two','three','four','five','six','seven','eight'].indexOf(stated)!==fields.length) return false;
    const remaining=new Set(fields);
    return parts.every((part,i)=>{
        const prefixes=['Enter the smallest whole-number coefficients once each, including any 1s. ',
            'Use whole-number coefficients consistent with the printed values, including any 1s. '];
        const original='Coefficient of '+fields[i];
        const label=part.prompt?.trim() || '';
        const name=part.coefficientFor ?? ((i?[original]:prefixes.map(p=>p+original)).includes(label)?fields[i]:null);
        const prefix=prefixes.find(p=>label.startsWith(p));
        const visible=prefix?label.slice(prefix.length):label;
        return part.type==='number' && (!visible.startsWith('Coefficient of ') || visible==='Coefficient of '+name) &&
            remaining.delete(name);
    });
}

function linkedResponses(item) {
    const parts=item.parts;
    if (!Array.isArray(parts) || !parts.length || item.bestOf) return false;
    const prompt=item.prompt.trim().replace(/\s+/gu,' ');
    const count=(prompt.match(/_{2,}|\[blank\]/gi)||[]).length;
    const names=new Set(parts.map(part=>part?.prompt));
    if (count===parts.length && !/^Parts \d+–\d+[^\S\r\n]*$/mu.test(item.prompt) &&
        parts.every((_,i)=>names.has('Blank '+(i+1)+' ___'))) return true;
    if (count===1 && parts.length===2 && item.referenceKey && names.has('Missing particle or nucleus') &&
        names.has('Type of decay') && /\b(?:alpha or beta|beta or alpha) decay\b/i.test(prompt)) return true;
    if (/\bBalance\b/iu.test(prompt) && [...item.prompt].length<=2000 && linkedCoefficients(prompt,parts)) return true;
    if (item.diagram?.source!=='geometry-diagram' || !item.diagram.id || parts.length!==8 ||
        !item.referenceKey || (prompt.match(/_{2,}|\[blank\]/gi)||[]).length!==8) return false;
    const printed=/(?:^|\n)(?:Please )?label the diagram and fill in the blanks below\.\n\*\*[^*\n]+ Equation\*\*\n___[^\S\n]+___\n(.+)$/is.exec(
        item.prompt.trim().replace(/\r\n?/g,'\n'));
    if (!printed) return false;
    const rows=printed[1].split('\n');
    if (rows.length===6 && /^\p{L}+(?: \p{L}+)*$/u.test(rows[2])) rows.splice(2,1);
    if (rows.length!==5 || rows.splice(2,1)[0]!=='→') return false;
    const addresses=new Set(['Left label','Right label']);
    const sections=['Left word row','Left formula row','Right word row','Right formula row'];
    for (const [i,row] of rows.entries()) {
        const blanks=row.match(/___/g);
        if (!blanks) return false;
        blanks.forEach((_,n)=>addresses.add(sections[i]+' · blank '+(n+1)));
    }
    return addresses.size===parts.length && parts.every(part=>addresses.delete(part.prompt));
}

// Match stemStudioWorksheetLiteralText. Quoting an exercise or writing
// "example" alone does not turn a real answer space into a reference.
function literalText(text) {
    if (text.includes('|') || !/_{2,}|\[blank\]/i.test(text)) return text;
    const match=/^([^"“”'‘’\n]{0,80})(["“'‘])([^"“”'‘’\n]{1,240})(["”'’])(.*)$/su.exec(text);
    if (!match) return text;
    const [,prefix,open,quote,close,tail]=match;
    if ((open==='“'?'”':open==='‘'?'’':open)!==close || quote.match(/_{2,}|\[blank\]/gi)?.length!==1) return text;
    const lead=prefix.replace(/^\s*(?:\d+[a-z]?|[a-z])[.)]\s+/iu,'').trim();
    const symbol=/^(?:the )?(?:symbol|marker|placeholder|code|log code|string)$/iu.test(lead) &&
        /^\s*(?:_{2,}|\[blank\])\s*$/iu.test(quote);
    if (!symbol && !/^(?:(?:read|study|consider|inspect) (?:the |this )?)?(?:sentence|phrase|quotation|example|text|string|message):?$/iu.test(lead))
        return text;
    let definition='',task=tail.trim();
    if (!/[.!?]\s*$/u.test(quote)) {
        const parts=/^([^.!?\n]{0,140})(?:[.!?]\s+|\n+)\s*(\S.*)$/su.exec(tail);
        if (!parts) return text;
        definition=parts[1].trim();
        task=parts[2];
    }
    const count=!definition && /^(?:count(?: the(?: number of)?)?|how many|what is the number of)\s+(?:underscores?|characters?|words?|letters?|symbols?|spaces?)\b/iu.test(task);
    const defined=symbol && /^(?:is|means|stands for|represents|indicates|denotes)\s+(?:(?:the|a)\s+)?(?:placeholder|missing (?:data|value)|no (?:data|reading)|not (?:measured|recorded)|unavailable|\p{L}+ is off)\b/iu.test(definition);
    if (defined && (/_{2,}|\[blank\]/i.test(definition) ||
        !/(?:^|[.!?]\s+|\n+)\s*(?:please )?(?:how|what|which|count|name|identify|state|find|calculate|determine|write|give|enter)\b/iu.test(
            task.split(/_{2,}|\[blank\]/i,1)[0]))) return text;
    if ((!count && !defined) ||
        /\b(?:fill|complete|replace|supply|insert|substitute|missing (?:word|letter|symbol|term|number)|in your (?:answer|response))\b/iu.test(task)) return text;
    return text.replace(/_{2,}|\[blank\]/i,blank=>' '.repeat(blank.length));
}

// Match stemStudioUnassignedPrompt and stemStudioWithoutWorkGrids. Keep the exact
// character range so a teacher resolves just the field being shown, even when
// a scratch grid or several identical underlines precede the response.
export function worksheetQuestionText(prompt) {
    return literalText(prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/g,'\n')
        .replace(/^Context(?: from exercise \d+[a-z]?)? \(for reference only\)\n.*?\n\nQuestion\n/isu,''));
}

function typedBlank(item) {
    if (!['number','numfunc','string'].includes(item?.type)) return;
    if (typeof item.prompt!=='string' || !/_{2,}|\[blank\]/i.test(item.prompt)) return;
    // Match stemStudioMultipleTypedSlots. A textarea counts CRLF as
    // one character when selecting the second, unrepresented blank.
    const text=item.prompt.replace(/\r\n?/g,'\n');
    const prompt=worksheetQuestionText(text);
    const slots=[...promptBlanks(prompt)];
    if (slots.length<2 || (item.type!=='string' && slots.length===2 &&
        /^\s*(?:use|enter|write|put) the same (?:number|value|expression) in both blanks[.:!]\s/iu.test(prompt))) return;
    return {start:text.length-prompt.length+slots[1].start,length:slots[1].length,merged:slots.length};
}

export function sharedBlank(item) {
    if (!item.worksheetImport) return;
    if (item.type!=='multipart') return typedBlank(item);
    if (Array.isArray(item.sharedResponses) && Array.isArray(item.parts)) {
        for (const name of item.sharedResponses) {
            if (typeof name!=='string' || !/^Response [A-Z]$/.test(name)) continue;
            const marker='('+name+')',prefix=name+'. ';
            let location,owner;
            for (const [i,p] of [item,...item.parts].entries()) {
                if (typeof p?.prompt!=='string') continue;
                if (i && p.prompt.startsWith(prefix)) {
                    if (owner!==undefined) return {name,part:i-1,start:0,length:prefix.length,duplicate:true,
                        repair:'Parts '+(owner+1)+' and '+i+' both start with “'+name+'.” Keep that label only on the matching part.'};
                    owner=i-1;
                }
                let start=p.prompt.indexOf(marker);
                if (start<0) continue;
                if (location || p.prompt.indexOf(marker,start+marker.length)>=0) {
                    if (!location) start=p.prompt.indexOf(marker,start+marker.length);
                    return {name,start,length:marker.length,...(i?{part:i-1}:{}),duplicate:true,
                        repair:'Keep just one '+marker+'. Replace any extra copy with ___ for a separate answer or remove it if repeated by mistake.'};
                }
                location={name,start,length:marker.length,...(i?{part:i-1}:{})};
            }
            if (location && owner===undefined) return location;
            if (!location && owner!==undefined) return {name,part:owner,start:0,length:prefix.length,
                repair:'Part '+(owner+1)+' has lost its link. Restore '+marker+' in the prompt or rewrite that part without “'+name+'.” as a standalone task.'};
        }
    }
    if (typeof item.sourceWarning==='string' && Array.isArray(item.parts) &&
        item.sourceWarning.includes('Check the blank in the shared directions against the worksheet.')) {
        for (const [part,p] of item.parts.entries()) {
            if (typeof p?.prompt!=='string') continue;
            const match=/\[blank\][^\r\n]*[\r\n\v\f\u0085\u2028\u2029](?=[\s\S]*\S)/u.exec(p.prompt);
            if (match) return {start:match.index,length:7,part};
        }
    }
    if (typeof item.prompt==='string' && /_{2,}|\[blank\]/i.test(item.prompt) && !linkedResponses(item)) {
        const orphan=promptBlanks(item.prompt).next().value;
        if (orphan) return orphan;
    }
    if (Array.isArray(item.parts)) for (const [part,field] of item.parts.entries()) {
        const blank=typedBlank(field);
        if (blank) return {...blank,part};
    }
}

export function* promptBlanks(prompt) {
    const lines=[...prompt.matchAll(/([^\r\n\v\f\u0085\u2028\u2029]*)(?:\r\n|[\r\n\v\f\u0085\u2028\u2029]|$)/gu)];
    const pipe=i=>/\s\|\s/.test(lines[i]?.[1] || '');
    const work=/^(?:\*\*)?(?:problem(?: statement)?|question|given|unknowns?|formula|equation|define variables|variables?|substitutions?|work|solution|calculations?|answer|units?)(?:\*\*)?$/i;
    for (let i=0;i<lines.length;i++) {
        const line=lines[i][1];
        if (pipe(i) && pipe(i+1) && !pipe(i-1) && !pipe(i+2)) {
            const headers=line.split('|'), cells=lines[i+1][1].split('|');
            if (headers.length>=2 && headers.length===cells.length && headers.every(h=>work.test(h.trim())) &&
                cells.slice(1).every(c=>/^(?:_{3,}|\[blank\])?$/i.test(c.trim()))) {
                i++;
                continue;
            }
        }
        for (const match of line.matchAll(/_{2,}|\[blank\]/gi))
            yield {start:lines[i].index+match.index,length:match[0].length};
    }
}

// Match stemStudioDirectedVisual. "Draw a graph using the graph above"
// requires a source, while a student can reuse a graph they already made.
// Mirror stemStudioVisualTableLookup. Use only visible givens, never the
// answers of an editable table or data supplied by a later part.
function visualTableLookup(context,tail,native,asLabel=false) {
    const request=tail.replace(/\s+/gu,' ').split(/[.?!;](?=\s|$)/u,1)[0].trim();
    const lookup=/^[,:]?\s*(?:to )?(?:(?:find|read|give|state|identify|report|determine|what is) )?(?:the )?(?:(difference between|sum of) (?:the )?)?(.{2,70}?) (?:at|for|of) (.{1,90})$/iu.exec(request);
    if (!lookup) return false;
    const rows=[...native];
    let end=false;
    for (const line of context.split('\n')) {
        if (!line.includes('|')) {
            if (rows.length) end=true;
            continue;
        }
        if (native.length || end || !/\s\|\s/u.test(line) || /[\\$=\p{Cf}]/u.test(line)) return false;
        let cells=line.split('|').map(s=>s.trim());
        if (cells[0]==='' && cells.at(-1)==='') cells=cells.slice(1,-1);
        if (cells.includes('') || /_{2,}|\[\s*(?:blank\s*)?\]/iu.test(line)) return false;
        rows.push(cells);
    }
    if (rows.length<(native.length?2:3) || rows.length>41 || !Array.isArray(rows[0])) return false;
    const width=rows[0].length;
    if (width<2 || width>16 || rows.some(row=>!Array.isArray(row) || row.length!==width)) return false;
    // Match the label students see in HTML and print. Keep identity and
    // unit-bearing decimal collisions in sync with stemStudioVisualTableLookup.
    const fold=s=>s.replace(/\s+/gu,' ').trim();
    const head=rows.shift().slice(),columns=[],pair=!!lookup[1],name=lookup[2].toLowerCase();
    if (asLabel && (pair || native.length || !/[a-z]{2}/i.test(head.join(' ')))) return false;
    for (const [c,cell] of head.entries()) {
        if (typeof cell!=='string' || /\p{Cf}/u.test(cell)) return false;
        head[c]=fold(cell);
        if (!head[c]) return false;
        const heading=head[c].replace(/\s*(?:\([^()]*\)|\[[^\[\]]*\])$/u,'').trim().toLowerCase();
        const plural=/(?:s|x|z|ch|sh)$/u.test(heading)?heading+'es':
            /[^aeiou]y$/u.test(heading)?heading.slice(0,-1)+'ies':heading+'s';
        if (heading===name || (pair && (plural===name || (width===2 && (' '+plural).endsWith(' '+name))))) {
            const note=/(?:\(([^()]*)\)|\[([^\[\]]*)\])$/u.exec(head[c]);
            if (note) {
                if (asLabel) return false;
                const unit=(note[2]??note[1]).trim();
                if (!/^(?:[kcmnµμ]?m(?:[²³]|\^[23])?|[kmµμ]?g|[mµμ]?L|ms|s|min|h|Hz|mol|N|J|W|V|A|Ω|k?Pa|atm|K|°[CF]?|%|ft|in|lb|oz|mi|mph|m\/s[²]?|km\/h|[kmµμ]?g\/(?:m?L|c?m³)|mol\/L)$/u.test(unit) &&
                    !/^(?:(?:kilo|centi|milli)?met(?:er|re)s?|(?:kilo|milli)?grams?|(?:milli)?lit(?:er|re)s?|seconds?|minutes?|hours?|days?|feet|inches|miles|percent|(?:ten|hundred|thousand|million)s)$/i.test(unit)) return false;
            }
            columns.push(c);
        }
    }
    if (columns.length!==1 || !columns[0]) return false;
    const labels=pair?lookup[3].split(/ and /iu):[lookup[3]];
    if (labels.length!==(pair?2:1)) return false;
    const suffix=/(?:\(([^()]+)\)|\[([^\[\]]+)\])$/u.exec(head[0]);
    let unit=suffix?(suffix[2]??suffix[1]).trim():'';
    if (/^(?:id|identifier|name|code|label)$/i.test(unit)) unit='';
    // Mirror stemStudioExactDecimal's bounds without rounding labels to JS Numbers.
    const decimal=s=>{
        const m=/^([+−-]?)([0-9]{0,24})(?:\.([0-9]{0,24}))?(?:[eE]([+-]?[0-9]{1,2}))?$/.exec(s.trim().replaceAll('−','-'));
        if (!m || !(m[2] || m[3]) || Math.abs(m[4] || 0)>48) return null;
        const digits=(m[2]+(m[3] || '')).replace(/^0+/,'');
        if (!digits) return '0';
        const power=Number(m[4] || 0)-(m[3] || '').length+digits.length;
        return (m[1]==='-'?'-':'')+digits.replace(/0+$/,'')+'e'+power;
    };
    const numeric=/^[+−-]?(?:[0-9]|\.[0-9])/u;
    const reading=id=>decimal(id) ?? (id.endsWith(unit)?decimal(id.slice(0,-unit.length)):null);
    const selected=new Set();
    for (const label of labels) {
        let matches=0,target=null;
        if (unit && numeric.test(label)) {
            target=reading(label);
            if (target===null) return false;
        }
        for (const row of rows) {
            if (typeof row[0]!=='string' || /\p{Cf}/u.test(row[0])) return false;
            const id=fold(row[0]);
            if (!id) return false;
            if (id!==label && id+' '+unit!==label) {
                if (target!==null && numeric.test(id)) {
                    const other=reading(id);
                    if (other===null || other===target) return false;
                }
                continue;
            }
            if (selected.has(id)) return false;
            selected.add(id);
            const value=row[columns[0]];
            if (asLabel) {
                const word=fold(value);
                if (!/^\p{L}[\p{L}\p{M} '’-]{0,79}$/u.test(word)) return false;
                for (const other of rows) {
                    const candidate=fold(other[columns[0]]);
                    if (candidate!==word && candidate.toLowerCase()===word.toLowerCase()) return false;
                }
            } else if (typeof value!=='string' || !/^[+\-−]?(?:\d+(?:\.\d+)?|\.\d+)$/u.test(value.trim())) return false;
            ++matches;
        }
        if (matches!==1) return false;
    }
    return true;
}
const geometryNoun='(?:triangle|rectangle|circle|square|quadrilateral|polygon|parallelogram|trapezoid|prism|pyramid|cylinder|cone|sphere)';
function directedVisual(text,earlier,context,native,value) {
    const shape='(?:(?:right|isosceles|equilateral|scalene|acute|obtuse)\\s+)?'+geometryNoun;
    const diagram='(?:(?:'+shape+'|circuit|cell|ray|angle|force|vector)\\s+)?(?:diagram|drawing|illustration|figure|picture)';
    const data='(?:(?:(?:bar|pie|scatter|line|column)\\s+)?(?:graph|chart|plot)|table)';
    const art='(?:'+diagram+'|'+data+'|'+shape+')';
    const own='\\s+(?:that\\s+)?you\\s+(?:just\\s+)?(?:drew|made|constructed|created|plotted|sketched)\\b';
    const pattern=new RegExp(
        String.raw`\b(?:use|using|see|read|refer\s+(?:back\s+)?to|look\s+at|from|according\s+to|based\s+on|in\s+the|on\s+the)\s+(?:the\s+)?`+
        String.raw`(?:(?:printed|given|provided|supplied)\s+)?`+
        String.raw`(?:same\s+(${art})(?!\s+paper\b|\s+to\s+(?:draw|plot|graph|sketch|make|create|construct)\b|`+
        String.raw`\s+(?:as\s+in|as|from|in|for)\s+(?:the\s+)?(?:question|problem|exercise)s?\s*#?\s*[0-9]+[a-z]?\b)|`+
        String.raw`(${art})\s+(?:(?:shown\s+)?(?:above|below|(?:at|on|to)\s+(?:the\s+)?(?:left|right)(?!\s+(?:of|angle|triangle)\b))|shown|pictured|illustrated)|`+
        String.raw`(?:(${art})\s+|fig\.?\s*)#?([1-9][0-9]{0,2}[a-z]?)|`+
        String.raw`((?:${shape}|circuit|cell|ray|angle|force|vector)\s+(?:diagram|drawing|illustration))|`+
        String.raw`(${art})(?=\s+(?:to\s+answer|for|in)\s+(?:both|all|each\s+of\s+the)\s+(?:parts|questions|items))`+
        String.raw`|(${diagram}|${data})(?=[,.:;?!]|\s+(?:to|for|and)\s+|$${value?'|'+own:''})`+
        String.raw`(?!\s+to\s+(?:draw|plot|graph|sketch|make|create|construct)\b|\s+for\s+(?:question|problem|exercise)\s+#?\d))\b`+
        (value?'':'(?!'+own+')')+String.raw`|\b(?:does|did)\s+the\s+(${data})\s+(?:show|indicate|display|give|list)\b`,'giu');
    for (const m of text.matchAll(pattern)) {
        if (['chart','table'].includes(m[7]?.toLowerCase())) {
            const tail=text.slice(m.index+m[0].length);
            // Only the opening instruction can refer to this editable
            // response table. Continue checking any other citations.
            if (!earlier && /^in\s+the\s+table$/iu.test(m[0]) && /^(?:[.:]|$)/u.test(tail) &&
                /^(?:(?:[0-9]{1,4}|[a-z])[.)] )?(?:please )?(?:fill |(?:fill(?: in)?|write|record|enter) (?:(?:one|the) (?:sum|product|number|value|answer) in )?(?:the |each |every |all )?(?:(?:missing|blank|empty) )?(?:entries|entry|values?|cells?|blanks?|box|boxes) )$/iu
                    .test(text.slice(0,m.index).replace(/\s+/gu,' ')) &&
                native.slice(1).some(row=>Array.isArray(row) && row.some(cell=>cell && typeof cell==='object'))) continue;
            if (visualTableLookup(context,tail,native)) continue;
            if (/^[.?!]?$/u.test(tail.trim())) {
                const line=context.trim().split(/\r?\n/).at(-1).trim().replace(/\s+/gu,' ');
                const request=/^(?:(?:[a-z]|[0-9]{1,3})[.)] )?((?:find|read|give|state|identify|report|determine|what is) [^|;?!]{2,170}?) (?:using|from) (?:the )?(?:chart|table)[.?!]?$/iu.exec(line);
                if (request && visualTableLookup(context,request[1],native)) continue;
            }
        }
        const before=(earlier+text.slice(0,m.index)).replace(/\s+/gu,' ');
        const prior=/^.*(?:[.!?;](?= |$)|\bthen\b)/iu.exec(before)?.[0];
        if (!prior) return m;
        const noun=(m[1] || m[2] || m[3] || m[5] || m[6] || m[7] || m[8] || 'figure').toLowerCase().replace(/\s+/gu,' ');
        const id=m[4]?' #?'+m[4]:'';
        if (!id && ['graph','plot'].includes(noun) && /\b(?:plot|graph) (?:the |these )?points\b/iu.test(prior)) continue;
        if (!new RegExp(String.raw`\b(?:draw|construct|sketch|make|create|plot) (?:your (?:own )?|an? |the )?`+
            String.raw`(?:(?:line|bar|scatter|new|labelled|labeled) )?${noun}${id}\b`,'iu').test(prior)) return m;
    }
}

// Keep other visual references, including references in cells.
function tableTaskReference(prompt,context,asLabel,citation=false) {
    const lines=[],table=[];
    for (const line of prompt.split('\n')) (line.includes('|')?table:lines).push(line);
    let text=lines.join(' ').replace(/\s+/gu,' ').trim();
    if (asLabel) text=text.replace(/^((?:(?:[a-z]|\d{1,3})[.)] )?)copy (the [\p{L}\p{M} -]{2,70}?) listed (at|for) ([\p{L}\p{M}\p{N} -]{1,90}?):?( _{2,})?$/iu,
        '$1state $2 $3 $4$5');
    if (citation && !/\b(?:chart|table)\b/iu.test(text)) return false;
    const request=new RegExp(String.raw`^(?:(?:[a-z]|\d{1,3})[.)] )?`+
        String.raw`(?:(?:use|using|read|look at|according to|based on|from) (?:the )?(?:chart|table)[,:]? (?:to )?)?`+
        String.raw`((?:find|read|give|state|identify|report|determine|what is) [\p{L}\p{M} '’-]{2,74} (?:at|for|of) `+
        String.raw`(?:[\p{L}\p{M}\p{N} '’+−-]|\.(?=\d)){1,90}?)(?: (?:using|from) (?:the )?(?:chart|table))?[.?!]?(?: _{2,})?$`,'iu').exec(text);
    return !!request && (!citation || !directedVisual([...table,request[1]].join('. ').replace(/\s*\|\s*/gu,'. '),'',context,[],false)) &&
        visualTableLookup(context,request[1],[],asLabel);
}

function sharedTableDirection(item,text,parts) {
    const fields=item.responseLayout?.fields;
    if (!text.includes('|') || parts.length<2 || parts.length>12 ||
        !Array.isArray(fields) || fields.length!==parts.length) return false;
    const lines=[],grid=[];
    for (const line of text.split('\n')) (line.includes('|')?grid:lines).push(line);
    const match=/^use the (?:table|chart) to answer (both|all|the following) (?:parts|questions)\.?$/iu
        .exec(lines.join(' ').replace(/\s+/gu,' ').trim());
    if (!match || (match[1].toLowerCase()==='both' && parts.length!==2) ||
        directedVisual(grid.join('. ').replace(/\s*\|\s*/gu,'. '),'',text,[],false)) return false;
    return parts.every((part,i)=>{
        const kind=fields[i]?.kind;
        return typeof part?.prompt==='string' && !part.prompt.includes('|') &&
            ['value','label'].includes(kind) && tableTaskReference(part.prompt,text,kind==='label');
    });
}

// Match stemStudioExternalPageReference. A teacher can provide the missing
// context and approve the edited card even if it still cites the page.
export function pageReference(item) {
    if (!item?.worksheetImport) return;
    const parts=item.type==='multipart' && Array.isArray(item.parts)?item.parts:[];
    const owner=item.responseLayout?.owner??0;
    const embedded=activities.includes(item.type) || ['plot','trig'].includes(item.type);
    let earlier='',context='';
    const native=item.type==='table' && Array.isArray(item.table?.rows)?item.table.rows:[];
    let local;
    const art=String.raw`(?:data|diagram|figure|fig\.?|table|chart|graph|image|picture|map|plot|drawing|illustration|${geometryNoun})s?`+
        String.raw`(?:\s+(?:[a-z]?\d+[a-z]?|[a-z]))?(?:\s+(?:shown|given|provided|printed))?`;
    const page=new RegExp(
        String.raw`\b(?:previous|next|following|preceding|facing|opposite)\s+page\b|`+
        String.raw`\b(?:see|shown|given|printed|`+art+String.raw`)\s+overleaf\b|`+
        String.raw`\b(?:see\s+|use\s+|using\s+|refer\s+(?:back\s+)?to\s+|turn\s+(?:back\s+)?to\s+|`+
        '('+art+String.raw`)(?:\s+(?:on|from)\s+(?:the\s+)?|,\s*|\s*\(\s*))`+
        String.raw`(?:(?:page\s+|pg?\.\s*)#?\s*([1-9]\d*)\b|((?:this|same)\s+page)\b)\)?`,'giu');
    for (const [index,row] of [item,...parts].entries()) {
        if (typeof row?.prompt!=='string') continue;
        const text=row.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/g,'\n');
        const owned=item.figure || (item.diagram?.id && (owner===0 || owner===(parts.length?index:1)));
        for (const match of text.matchAll(page)) {
            if (match[3] || (match[2] && Number(match[2])===item.sourcePage)) {
                if (!match[1] || owned) continue;
                if (/^(?:data|table)/iu.test(match[1]) && item.type==='table' && item.table?.rows?.length) continue;
                local??={local:true,start:match.index,length:match[0].length,...(index?{part:index-1}:{})};
                continue;
            }
            return {start:match.index,length:match[0].length,...(index?{part:index-1}:{})};
        }
        context+='\n\n'+text;
        const response=item.responseLayout?.fields?.[parts.length?index-1:0]?.kind;
        const match=!local && !owned && !embedded && directedVisual(text,earlier,context,native,response==='value');
        if (match && !(index===0 && sharedTableDirection(item,text,parts)) &&
            !(response==='label' && tableTaskReference(text,context,true,true)))
            local={local:true,start:match.index,length:match[0].length,...(index?{part:index-1}:{})};
        earlier+=text+'. ';
    }
    return local;
}

// Match stemStudioDependsOnProblem. Keep the location for direct edits in
// the student prompt, even when the dependency is in a multipart response.
const references=[
    /\bsame\s+[\p{L}-]+(?:\s+[\p{L}-]+){0,4}\s+(?:problem|question|exercise)s?\s*#?\s*\d+[a-z]?\b/iu,
    /\b(?:use|using|from|refer\s+to|as\s+in|see|in|based\s+on|revisit|repeat|like|as\s+for)\s+(?:(?:the|your)\s+)?(?:(?:answer|result|solution|response|work|calculation|data|graph|diagram|table|value)s?\s+(?:to|from|in|for|of)\s+)?(?:problem|question|exercise)s?\s*#?\s*\d+[a-z]?\b/iu,
    /\b(?:answer|result|solution|response|work|calculation|data|graph|diagram|table|value)s?\s+(?:to|from|in|for|of)\s+(?:(?:the\s+)?(?:problem|question|exercise)s?\s*#?|#)\s*\d+[a-z]?\b/iu,
    /\b(?:the|your|this|a|an)\s+(?:previous|preceding|prior|last|earlier|next)\s+(?:problem|question|exercise)s?\b/iu,
    /\b(?:use|using|from|based\s+on|check|compare|take)\s+(?:(?:the|your)\s+)?(?:previous|preceding|prior)\s+(?:answer|result|solution|response)s?\b/iu,
    /\b(?:answer|solution|result|response|calculation|work)s?\s+(?:you\s+(?:got|found|calculated|obtained)\s+)?(?:to|from|in|for|of)\s+(?:the\s+)?(?:q\.?\s*#?|#|(?:question|exercise|problem)\s+no\.)\s*\d+[a-z]?\b/iu,
    /\b(?:see|refer\s+(?:back\s+)?to|revisit|repeat|as\s+in|as\s+for)\s+q\.?\s*#?\s*\d+[a-z]?\b/iu,
    /\b(?:use|using|from|based\s+on|see|refer\s+to)\s+(?:(?:the|your)\s+)?(?:problem|question|exercise)s?\s+(?:above|below|before\s+this\s+one)\b/iu,
    /\b(?:use|using|from|based\s+on|see|refer\s+to)\s+(?:(?:the|your)\s+)?(?:problem|question|exercise)s?\s+(?:no\.?|number)\s*#?\s*\d+[a-z]?\b/iu,
];
// Mirror stemStudioOwnBlockHeading. Spaces keep the positions for direct edits.
function ownBlockHeading(text,number) {
    if (number===null) return text;
    const rest=text.replace(/(?<=^|[.!?:] )(?:In|For) (?:exercises|problems|questions) (\d{1,3}) ?(?:-|–|—|‒|‑|to|through|thru) ?(\d{1,3})[,:]? (?=(?:please )?(?:answer|balance|calculate|choose|circle|classify|complete|compute|convert|decide|describe|determine|evaluate|explain|expand|factor|fill|find|give|graph|identify|indicate|label|list|match|measure|name|round|select|simplify|sketch|solve|state|tell|use|write)\b)/gimu,
        (all,a,b)=>+a<+b && number>=+a && number<=+b?' '.repeat(all.length):all);
    if (rest===text || /\b(?:problems?|questions?|exercises?)\s*#?\s*\d|\b(?:your|previous|preceding|prior|earlier)\b[^.?!\n]{0,40}\b(?:answer|result|solution|response|work)s?\b|\byou (?:found|got|calculated|obtained|wrote|drew|made)\b/iu.test(rest))
        return text;
    return rest;
}
export function questionReference(item) {
    if (!item?.worksheetImport) return;
    const own=/^\s*(\d{1,3})[a-z]?\s*$/.exec(String(item.title??'').split(' · ')[1]??'');
    const number=own?+own[1]:null;
    const parts=item.type==='multipart' && Array.isArray(item.parts)?item.parts:[];
    for (const [i,row] of [item,...parts].entries()) {
        if (typeof row?.prompt!=='string') continue;
        const text=row.prompt.replace(/\r\n?|[\v\f\u0085\u2028\u2029]/g,'\n');
        const start=/^Context from exercise \d+[a-z]? \(for reference only\)\n/i.exec(text)?.[0].length || 0;
        const prompt=ownBlockHeading(text.slice(start),number);
        let first;
        for (const re of references) {
            const match=re.exec(prompt);
            if (match && (!first || match.index<first.index)) first=match;
        }
        if (first) return {start:first.index+start,length:first[0].length,...(i?{part:i-1}:{})};
    }
}

// Keep the next-answer action, the grading report and the source notice in
// step. A teacher can deliberately ask for a written response with no key,
// or explicitly select a literal such as "null" in a text or dropdown cell.
export function tableCellNeedsKey(item,cell) {
    if (cell?.grading==='written') return false;
    const value=typeof cell?.answer==='string'?cell.answer.trim():'';
    if (!value) return true;
    if (cell.grading==='text' || cell.options?.length) return false;
    return ['null','[blank]','___','[]','{}','[[]]'].includes(value.toLowerCase()) || suggestedTableMarker(item,cell);
}

// The answer cells still without a key, named as the editor numbers them.
function unresolvedTableKeys(item) {
    if (item.type!=='table' || !item.worksheetImport || !Array.isArray(item.table?.rows)) return [];
    return item.table.rows.flatMap((row,r)=>!r || !Array.isArray(row) ? [] :
        row.flatMap((cell,c)=>typeof cell!=='string' && tableCellNeedsKey(item,cell) ?
            ['row '+r+', column '+(c+1)] : []));
}

// Load can return a draft saved before the key guard existed. Discard its
// stale approval before Undo captures the initial snapshot.
export function resetTableApproval(item) {
    if (!unresolvedTableKeys(item).length) return;
    for (const flag of ['approved','verified','answerVerified']) if (item[flag]) item[flag]=false;
    if (item.verification) item.verification='';
}

export function tableApproval({item,approval,review,node,status}) {
    if (item.type!=='table') return;
    let notice;
    function refresh() {
        const cells=unresolvedTableKeys(item), missing=cells.length;
        holdApproval(approval,'table',missing>0);
        if (!missing) {
            notice?.remove();
            notice=null;
            return;
        }
        // A review hold is not an edit. Preserve the original check evidence
        // until the teacher actually changes a field.
        if (item.approved || item.verified || item.answerVerified || item.verification) resetTableApproval(item);
        approval.checked=false;
        approval.parentElement.hidden=false;
        status.hidden=true;
        if (!notice) {
            notice=node('p',null,review);
            notice.setAttribute('role','status');
            approval.parentElement.before(notice);
        }
        const text='No answer key in '+cells.slice(0,6).join('; ')+(missing>6?'; and '+(missing-6)+' more':'')+
            '. Enter the key or choose written grading for '+(missing===1?'that cell':'those cells')+' first.';
        if (notice.textContent!==text) notice.textContent=text;
    }
    refresh();
    return refresh;
}

// The source check signs the original warning. Correct its presentation only.
export function reviewMessage(item) {
    let warning=item.sourceWarning || '';
    // The live name review names only the fields that still need work.
    // Keep the worksheet audit in the draft without repeating its old list.
    if (item.worksheetImport && ['multipart','string'].includes(item.type))
        warning=warning.replace(/The worksheet allows more than one name\. Check the accepted answers for part\(s\) [\d, ]+ and add each allowed name before approving\./g,'').trim();
    if (item.worksheetImport && !item.approved && !item.verified && !item.answerVerified) {
        const deviation=/\b(?:standard[\s\p{Pd}]+deviation|std\.?[\s\p{Pd}]*dev(?:iation)?|s\.?d)\b(?!\s+cards?\b)/iu;
        const prompts=[item,...(Array.isArray(item.parts)?item.parts:[])];
        let reminder='';
        if (prompts.some(part=>deviation.test(part?.prompt))) {
            reminder='Check every reading and sign. For standard deviation, divide the sum of squared deviations by n for a population or n − 1 for a sample, then take the square root.';
            if (item.type==='choices') reminder+=' Make sure only one option gives that value, including equivalent units.';
        } else if (prompts.some(part=>/\b(?:find|calculate|compute|determine|give|what (?:is|was|are)) (?:(?:the|all|new|arithmetic) ){0,2}(?:mean|median|modes?|range|average|most frequent (?:number|value|score))\b(?= of (?!(?:the |a )?(?:function|triangle|graph|projectile|relation)|[a-z] *[=(])|[.?:]|$)/i.test(part?.prompt))) {
            reminder='Check the full list, including signs, repeated values and any exclusions.';
            if (prompts.some(part=>/\bmodes?\b|most frequent/i.test(part?.prompt))) reminder+=' Check for a tie before accepting a single mode.';
            if (item.type==='choices') reminder+=' Make sure only one option gives the correct value.';
        } else if (item.answerSeal && ['blind','fields','calculation','reconciled'].includes(item.answerCheck)) {
            reminder=item.type==='choices'
                ? 'Check that exactly one option is correct before approving this saved question.'
                : 'Check each saved answer against the worksheet before approving.';
        }
        if (reminder && !warning.includes(reminder)) warning=(warning+' '+reminder).trim();
    }
    const citation=!item.approved && pageReference(item);
    const pageNotice='Check the reference to another page. Include the required figure or information here before approving.';
    const localNotice='Check the referenced figure or data. Attach the figure to the question or part that uses it, or include the information students need in the prompt.';
    const current=citation && (citation.local?localNotice:pageNotice);
    for (const notice of [pageNotice,localNotice]) {
        if (current===notice) {
            if (!warning.includes(notice)) warning=(warning+' '+notice).trim();
        } else if (warning.includes(notice)) warning=warning.replaceAll(' '+notice,'').replaceAll(notice,'').trim();
    }
    if (item.sourcePointsReview===true && item.approved===true && !pointProblem(item))
        warning=warning.replaceAll('Check the printed points and each part’s share against the worksheet. The assigned values need your review.',
            'Teacher reviewed the printed points.');
    const decay='An atomic number and element symbol disagree in the decay answer. Check the reference before assigning.';
    if (warning.includes(decay)) warning=warning.replaceAll(decay,decayConflict(item)?'':
        'Check the revised reference against the worksheet.').trim();
    const blanks='Fill every empty answer cell before assigning.';
    if (warning.includes(blanks)) {
        const cells=Array.isArray(item.table?.rows)?item.table.rows.slice(1).flat().filter(c=>typeof c!=='string'):[];
        const pending=cells.filter(cell=>tableCellNeedsKey(item,cell)).length;
        const written=cells.filter(cell=>cell?.grading==='written').length +
            Object.values(tableModes(item) || {}).filter(mode=>mode==='written' || mode==='review').length;
        const instruction=!cells.length?'Check each answer field against the worksheet.':
            pending?'Enter a key or choose a written response for '+(pending===1?'the last blank.':pending+' remaining blanks.'):
            written?'Review the answer keys and '+written+' teacher-graded '+(written===1?'response.':'responses.'):
            'Check the completed answer keys against the worksheet.';
        warning=warning.replaceAll(blanks,instruction);
    }
    const blank=sharedBlank(item);
    if (item.worksheetImport && (item.type==='number' || item.type==='numfunc' || item.type==='string' ||
        (item.type==='multipart' && (item.sharedResponses?.length || blank?.merged)))) warning=warning.replace(
        'Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.',
        'Check that each answer has its own field or choose a written response for manual grading.');
    if (!blank || blank.merged) warning=warning.replace(
        'The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.',
        'Check that each printed response has its own field or is identified as workspace.');
    if (!questionReference(item)) warning=warning.replace(
        'Check the reference to another problem and include its required information here.',
        'Check the revised prompt and answer against the original worksheet.');
    const missing='No answer was supplied. Verify the prompt and add a key or use manual grading.';
    if (!warning.includes(missing)) return warning;
    const checked=(item.answerVerified ?? item.verified)===true;
    if (item.type==='number' || item.type==='essay') {
        // Editing clears verification. A zero still counts as an answer, and
        // an old teacher note cannot substitute for a missing numeric key.
        const key=item.type==='number' ? item.number : item.referenceKey;
        const present=Number.isFinite(key) || (typeof key==='string' &&
            !['','null','[blank]','___','[]','{}','[[]]'].includes(key.trim().toLowerCase()));
        if (!present) return warning;
        if (!checked) return warning.replaceAll(missing,'Check the prompt and answer against the original worksheet.');
    }
    if (!checked) return warning;
    return warning.replaceAll(missing,item.verified ? 'This key was checked.' :
        'This key was checked. Check the original prompt.');
}

// A card no automatic check finished says why in words. Without this it looks
// like any card that only waits for approval, and one tick approves it.
export function holdReason(item) {
    if (!item.worksheetImport || item.approved===true || item.verified) return '';
    if (item.answerVerified) return 'Held for your review: the answer passed its automatic check, but the question was not fully checked against the worksheet. Compare them before you approve.';
    const blank=value=>!String(value??'').trim();
    if ((item.type==='essay' && blank(item.referenceKey)) || (item.type==='number' && blank(item.number)))
        return 'Held for your review: there is no answer key for this question. Add one, or decide how you will grade it, before you approve.';
    return 'Held for your review: no automatic check has confirmed this answer. Compare the question and the answer with the worksheet before you approve.';
}

// An automatic check never stands in for the teacher's approval of an import.
export const awaitsApproval = q => !!q.worksheetImport && q.approved!==true;

export const needsReview = q => Boolean(Object.hasOwn(q,'figureAnswerReview') || q.diagram?.bookReview || q.removedBookFigure || q.worksheetImport && ((!q.approved && (!q.verified || pageReference(q))) ||
    checkSourcePoints(q) || pointProblem(q) || plotProblem(q) || sharedBlank(q) ||
    questionReference(q) || figureScope(q)?.conflict || sourceFigureIssue(q)==='required' || missingPrintedNames(q).length || decayConflict(q) || unresolvedTableKeys(q).length));

export function reviewFilter(items, only, cards) {
    const labels=labelContextProblems(items);
    const flags=items.map((q,i)=>labels.has(i) || needsReview(q) || awaitsApproval(q));
    const pending=flags.filter(Boolean).length;
    const active=only && pending>0;
    items.forEach((q,i)=>{
        const card=cards[i];
        if (!card) return;
        card.updateLabelContext?.(q,labels.get(i));
        const flagged=flags[i];
        const hidden=active && !flagged;
        if (card.hidden!==hidden) card.hidden=hidden;
        card.classList.toggle('studio-flagged',flagged);
        const badge=card.querySelector('.studio-review-badge');
        // Only a teacher's approval finishes an imported card.
        const text=flagged?'Needs review':'Teacher approved';
        if (badge && badge.textContent!==text) badge.textContent=text;
    });
    return {active,pending};
}

// Count only the current upload. The teacher's draft can contain other
// worksheets. A key can be available while its check is still pending.
export function importSummary(questions, summary, imported = false) {
    const label=questions+(questions===1?' question':' questions')+(imported?' imported':'');
    const {fields,keyed,pendingTables,missingTableKeys,writtenTableCells}=summary || {};
    if (summary?.questions!==questions || !Number.isSafeInteger(fields) || !Number.isSafeInteger(keyed) ||
        fields<1 || keyed<0 || keyed>fields) return label;
    const pending=Number.isSafeInteger(pendingTables) && pendingTables>0 && pendingTables<=questions;
    const missing=Number.isSafeInteger(missingTableKeys) && missingTableKeys>0 && missingTableKeys<=fields-keyed;
    const written=Number.isSafeInteger(writtenTableCells) && writtenTableCells>0 &&
        writtenTableCells<=fields-keyed-(missing?missingTableKeys:0);
    if (fields===1 && written) return label+' · 1 teacher-graded table cell';
    if (fields===1) return label+' · '+(keyed?'1 answer field with a key':
        missing?'1 table cell needs a key':'1 answer field without a key');
    const parts=[label,keyed+' of '+fields+(pending?' planned':'')+' answer fields with keys'];
    if (!summary.stage) {
        if (written) parts.push(writtenTableCells+(writtenTableCells===1?' teacher-graded table cell':' teacher-graded table cells'));
        if (missing) parts.push(missingTableKeys===1?'1 table cell needs a key':missingTableKeys+' table cells need keys');
        if (pending) parts.push(pendingTables===1?'1 table still uses one written response':
            pendingTables+' tables still use one written response each');
    }
    return parts.join(' · ');
}

export function pageRecovery(range) {
    const {first,through,last}=range || {};
    if (![first,through,last].every(Number.isSafeInteger) || first<1 || last<=first || last>9999 ||
        last-first>=20 || through<first-1 || through>=last) return null;
    const describe=(start,end)=>start===end?'page '+start:'pages '+start+'–'+end;
    return {read:through-first+1,total:last-first+1,next:through+1,last,
        saved:through>=first ? describe(first,through) : '', remaining:describe(through+1,last)};
}

export function progressText(progress) {
    if (!progress) return '';
    let stage={redraw:'Rebuilding figure',conversion:'Reading pages and building figures',answers:'Writing answer keys',
        verification:'Checking answers independently',source:'Comparing with the worksheet'}[progress.stage] || 'Importing';
    const pages=pageRecovery(progress.partialPages);
    if (progress.stage==='inventory' && pages) {
        stage='Checking page '+pages.next+' · '+pages.read+' of '+pages.total+' selected pages read';
    } else if (progress.stage==='conversion' && pages?.saved) {
        stage='Reading the full selection · Recovery copy for '+pages.saved;
    }
    const seconds=progress.seconds;
    const counts=progress.fields===undefined ? progress.keys+' of '+progress.questions+' keys available' :
        importSummary(progress.questions,progress);
    return [stage,progress.questions ? counts : '',
        Math.floor(seconds/60)+'m '+String(seconds%60).padStart(2,'0')+'s'].filter(Boolean).join(' · ');
}

// Rank locally. No worksheet text leaves the editor when browsing replacements.
export function suggestFigures(entries, item) {
    const tokens=text=>new Set((text.toLowerCase().match(/[a-z0-9]{3,}/g)||[])
        .map(w=>w.replace(/s$/,'')).filter(w=>!['the','and','for','with','from','each','what','find','figure','diagram','question','shown','use','worksheet','thi','that','page'].includes(w)));
    const words=tokens([item.prompt,item.diagram?.alt,...(item.parts||[]).map(p=>p.prompt)].join(' '));
    return entries.map(e=>{
        const title=tokens(e.title+' '+e.id);
        const description=tokens(e.description || '');
        let score=0;
        for (const term of words) score+=title.has(term)?5:description.has(term)?1:0;
        return {e,score};
    }).sort((a,b)=>b.score-a.score).map(({e})=>e);
}
