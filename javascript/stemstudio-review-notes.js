// The draft stores plain text. A coverage bullet includes its source so that
// appending another PDF never assigns a page warning to the latest filename.
// Count Unicode code points to match PHP mb_strlen at the 2,000 character cap.
const length=text=>Array.from(text).length;
const source=draft=>String(draft.sourceLabel || draft.title || 'Worksheet').replace(/\s+/gu,' ').trim();
const shortened='Some import notes were shortened. Check all selected pages against the original.';

export function mergeImportNotes(previous,incoming,{partial=false,pages}={}) {
    const coverage=[], details=[];
    let clipped=false, omitted=0;
    if (partial) {
        const scope=pages?.saved ? 'Recovered '+pages.saved+' only. This import did not include '+pages.remaining+'.'
            : 'Check the recovered questions against the original.';
        coverage.push('• '+source(incoming)+' · Import interrupted. '+scope);
    }
    // Keep the newest page warnings visible even after repeated recoveries.
    for (const draft of [incoming,previous]) {
        for (const raw of (draft.reviewNotes || '').split(/\r?\n/)) {
            let line=raw.trim();
            // The server's interrupted inventory prefixes its first line
            // with the recovered range. Keep the rest of that line intact.
            const checkpoint=line.match(/^(Recovered pages? \d+(?:–\d+)? from the selection \d+–\d+\.)(?:\s+|$)/);
            if (checkpoint) {
                if (!(partial && draft===incoming && pages?.saved && line.startsWith('Recovered '+pages.saved+' ')))
                    coverage.push('• '+source(draft)+' · '+checkpoint[1]);
                line=line.slice(checkpoint[0].length);
            }
            if (!line) continue;
            // Older conversions put the manual key count and the first
            // page warning on the same line.
            const keys=line.match(/^\d+ responses need a manual key or rubric\. (?=Page \d+ )/);
            if (keys) {
                details.push(keys[0].trim());
                line=line.slice(keys[0].length);
            }
            if (line.startsWith('• ')) coverage.push(line);
            else if (line.startsWith('… ')) {
                clipped=true;
                omitted+=Number(line.match(/^… (\d+) earlier page warnings? omitted\./)?.[1] || 0);
            } else if (/^Page \d+ needs manual review\. No questions were read\./.test(line) ||
                       /^Page \d+ · .* contains illustrated options\./.test(line)) {
                // Older drafts have unscoped page notices.
                coverage.push('• '+source(draft)+' · '+line);
            } else details.push(line);
        }
    }
    const full=[...coverage,...details].join('\n');
    if (!clipped && length(full)<=2000) return full;
    const notice=()=> '… '+(omitted ? omitted+' earlier page warning'+(omitted===1?'':'s')+' omitted. ' : '')+shortened;
    // If even the summaries exceed the cap, keep complete page ranges and
    // carry the count of omitted warnings forward on subsequent appends.
    while (coverage.length && length([...coverage,notice()].join('\n'))>2000) {
        coverage.pop();
        ++omitted;
    }
    const prefix=[...coverage,notice()].join('\n');
    const limit=2000-length(prefix)-1;
    if (limit<=1) return prefix;
    let body=details.join('\n');
    if (length(body)>limit) {
        body=Array.from(body).slice(0,limit-1).join('');
        const last=body.lastIndexOf('\n');
        body=last<0 ? body.trimEnd()+'…' : body.slice(0,last);
    }
    return (prefix+'\n'+body).trimEnd();
}
