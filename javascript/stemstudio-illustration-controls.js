// Production and the offline catalog checker use exactly the same label order.
export function illustrationText(svg) {
    return [...svg.querySelectorAll('text,tspan')].flatMap(el=>[...el.childNodes])
        .filter(node=>node.nodeType===Node.TEXT_NODE && node.textContent.trim());
}

// Each call receives a detached copy. Drawing and the catalog calibration
// both go through this path. SVG fragments and teachers' captions are not paint.
const attributes=['style','fill','stroke','color','stop-color','flood-color','lighting-color'];
const styled=svg=>[svg,...svg.querySelectorAll(attributes.map(key=>'['+key+']').join(','))];
export function illustrationUrl(svg,params) {
    if (Object.keys(params).some(key=>key.startsWith('#'))) {
        const paint=text=>text.replace(/url\([^)]*\)|#[a-f0-9]{6}\b/ig,
            value=>/^#[a-f0-9]{6}$/i.test(params[value])?params[value]:value);
        for (const style of svg.querySelectorAll('style')) style.textContent=paint(style.textContent);
        for (const element of styled(svg)) {
            for (const key of attributes) if (element.hasAttribute(key))
                element.setAttribute(key,paint(element.getAttribute(key)));
        }
    }
    illustrationText(svg).forEach((node,i)=>{ if (Object.hasOwn(params,i)) node.textContent=params[i]; });
    return 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(new XMLSerializer().serializeToString(svg));
}

export function illustrationControls(svg) {
    // Textbook drawings freeze a particular animation frame. Exclude
    // invisible layers and palettes for the surrounding textbook theme.
    // Inspect the detached SVG only, never mount the source in the page.
    const opacity=new Map(), rules=[];
    const uncomment=css=>css.replace(/\/\*[\s\S]*?\*\//g,'');
    for (const layer of svg.querySelectorAll('[opacity]')) opacity.set(layer,Number(layer.getAttribute('opacity')));
    function inspect(elements,body) {
        if (!elements.length) return;
        const alpha=body.match(/(?:^|;)\s*opacity\s*:\s*([\d.]+)\s*(?:;|$|!)/i);
        if (alpha) for (const element of elements) opacity.set(element,Number(alpha[1]));
        rules.push({elements,body});
    }
    for (const style of svg.querySelectorAll('style')) {
        for (const [,selector,body] of uncomment(style.textContent).matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
            if (!/opacity|var\(|#/i.test(body) || /^\s*[\d.]+%/.test(selector)) continue;
            try {
                const matches=[...svg.querySelectorAll(selector)];
                if (svg.matches(selector)) matches.push(svg);
                inspect(matches,body);
            } catch { /* Invalid selectors cannot paint this image. */ }
        }
    }
    for (const element of styled(svg)) {
        for (const key of attributes) if (element.hasAttribute(key)) inspect([element],uncomment(element.getAttribute(key)));
    }
    function visible(element) {
        for (;element;element=element.parentElement) if (opacity.get(element)===0) return false;
        return true;
    }
    // Exclude CSS comments, unused variables and fragment IDs such
    // as url(#def541-under) that resemble six-digit color literals.
    const css=rules.filter(rule=>rule.elements.some(visible)).map(rule=>rule.body).join(';').replace(/url\([^)]*\)/gi,'');
    const used=new Set([...css.matchAll(/var\(\s*(--[\w-]+)/g)].map(match=>match[1]));
    const palette=css.replace(/(--[\w-]+)\s*:[^;]*/g,(declaration,key)=>used.has(key)?declaration:'');
    const colors=[...new Set(palette.match(/#[a-f0-9]{6}\b/ig)||[])];
    const hidden=[];
    illustrationText(svg).forEach((label,i)=>{ if (!visible(label.parentElement)) hidden.push(i); });
    return {hidden,colors};
}

// CSS animations can be held between keyframes or have a final fill that
// overrides the layer's normal paint. Only use measured exceptions for an
// exact source match. A missing catalog must never prevent an ordinary edit.
let measurements;
export async function illustrationFrame(svg,source,raw,base) {
    if (raw && globalThis.crypto?.subtle) {
        try {
            measurements ??= fetch(base+'/img/studio/illustration-frames.json').then(response=>response.json());
            const record=(await measurements)[source];
            if (record) {
                const digest=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(raw));
                const hex=Array.from(new Uint8Array(digest),b=>b.toString(16).padStart(2,'0')).join('');
                if (record.sha256===hex) return record;
            }
        } catch { /* Fall through to source inspection if unavailable. */ }
    }
    return illustrationControls(svg);
}
