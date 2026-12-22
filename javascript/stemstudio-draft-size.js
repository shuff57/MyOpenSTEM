// The request and the stored document each have a 2.5 MB limit. PHP
// escapes slashes and non-ASCII UTF-16 code units when saving the draft.
// Optional source links can be dropped on either side of the request.
export function fitsDraft(value,revision=0,reserve=0) {
    const {sourceLinks,...draft}=value;
    const limit=2500000-reserve;
    const json=JSON.stringify(draft);
    let bytes=json.length;
    if (bytes>limit) return false;
    for (let i=0;i<json.length;i++) {
        const code=json.charCodeAt(i);
        if (code>127) bytes+=5;
        else if (code===47) bytes++;
        if (bytes>limit) return false;
    }
    return new Blob([JSON.stringify({draft,revision})]).size<=limit;
}
