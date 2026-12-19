<?php
// Render only the ordered student figures. All credit decisions stay in the server-side String scorer.
global $allowedmacros;
array_push($allowedmacros, 'figureviewssetup', 'figureviewsscore', 'figureviewspartial', 'figureviewskey');

function figureviewsinput($stua, $part) {
    if (is_array($stua)) $stua = $part === null ? '' : ($stua[$part] ?? '');
    return is_scalar($stua) ? trim((string)$stua) : '';
}

function figureviewscredits($credits) {
    if (!is_array($credits) || !array_is_list($credits) || count($credits) < 2 || count($credits) > 8) return [];
    $result = [];
    foreach ($credits as $n) {
        if (!is_numeric($n) || (float)$n !== (float)(int)$n || $n < 0 || $n > 100) return [];
        $result[] = (int)$n;
    }
    return in_array(100, $result, true) ? $result : [];
}

function figureviewspoints($input, $credits) {
    return preg_match('/^[1-8]$/D', $input) ? (figureviewscredits($credits)[(int)$input-1] ?? 0) : 0;
}

function figureviewsscore($stua, $credits, $part = null) {
    $input = figureviewsinput($stua, $part);
    if (figureviewspoints($input, $credits) === 100) return $input;
    // The key for a wrong response must never match the response itself.
    return strcasecmp($input, 'wrong') === 0 ? 'incorrect' : 'wrong';
}

function figureviewspartial($stua, $credits, $part = null) {
    $input = figureviewsinput($stua, $part);
    $percent = figureviewspoints($input, $credits);
    return ($percent > 0 && $percent < 100) ? [$input, $percent / 100] : [];
}

function figureviewskey($credits) {
    $labels = [];
    foreach (figureviewscredits($credits) as $i => $n) {
        if ($n === 100) $labels[] = 'Figure ' . ($i + 1);
    }
    return $labels ? implode(' or ', $labels) : 'Check the figure scores';
}

function figureviewssetup($stua, $qn, $images, $alts, $part = null, $slider = false) {
    global $imasroot;
    $invalid = '<p>Check the saved figures and their descriptions.</p>';
    if (!is_array($images) || !array_is_list($images) || count($images) < 2 || count($images) > 8 ||
        !is_array($alts) || !array_is_list($alts) || count($alts) !== count($images)) return $invalid;

    $id = uniqid('figureviews_');
    $panels = '';
    foreach ($images as $i => $image) {
        if (!is_string($image) || !preg_match('/^studio-[a-f0-9]{64}$/D', $image) || !is_string($alts[$i])) return $invalid;
        // Studio encodes authored text before it enters the question interpreter.
        $alt = $alts[$i];
        if (str_starts_with($alt, 'b64:')) $alt = base64_decode(strtr(substr($alt, 4), '-_', '+/'), true);
        if ($alt === false || trim($alt) === '' || mb_strlen($alt) > 500) return $invalid;
        $safe = strtr(htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), [chr(96)=>'&#96;', chr(36)=>'&#36;']);
        $src = htmlspecialchars($imasroot . '/assessment/qimages/' . $image . '.png', ENT_QUOTES, 'UTF-8');
        $panels .= '<div class="fv-panel" style="break-inside:avoid;margin:0.5em 0"><strong>Figure ' . ($i+1) . '</strong>'
            . '<div class="fv-window" style="overflow:auto"><img src="' . $src . '" alt="' . $safe
            . '" style="display:block;width:100%;height:auto;max-height:65vh;object-fit:contain;background:white"></div></div>';
    }
    $data = ['id'=>$id,'qn'=>$part === null ? (int)$qn-1 : 1000*(int)$qn+(int)$part,'slider'=>(bool)$slider];
    $js = <<<'JS'
(function(c) {
    const root = document.getElementById(c.id);
    if (!root || root.dataset.ready) return;
    const panels = Array.from(root.querySelectorAll('.fv-panel'));
    const box = document.getElementById('qn' + c.qn);
    if (!box || !panels.length) return;
    root.dataset.ready = '1';
    box.style.minHeight = '40px';
    box.style.maxWidth = '5em';
    const bar = document.createElement('div');
    const footer = document.createElement('div');
    const live = document.createElement('p');
    live.setAttribute('role','status');
    bar.className = 'fv-bar';
    bar.style.cssText = footer.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;margin:8px 0';
    root.insertBefore(bar,panels[0]);
    root.append(footer,live);
    const style = document.createElement('style');
    style.textContent = '.fv-root button:focus-visible,.fv-root input:focus-visible {outline:3px solid #3577b8;outline-offset:2px}' +
        '.fv-root button:disabled {opacity:.65;cursor:default!important}' +
        '.fv-root button:not(:disabled):hover {box-shadow:0 0 0 1px #124f44}' +
        '.fv-root .fv-panel strong {display:block;margin:6px 0}' +
        '.fv-root .fv-window {border:1px solid #c6dacf;border-radius:10px}' +
        '@media print { .fv-root .fv-panel,.fv-root .fv-panel strong {display:block!important} .fv-root .fv-head,.fv-root .fv-bar,.fv-root button,.fv-root [role=status] {display:none!important} .fv-root img {width:100%!important;max-width:100%!important} }';
    root.append(style);
    function button(parent, label, action) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.style.cssText = 'font:inherit;min-height:44px;border:1px solid currentColor;border-radius:8px;padding:6px 12px;cursor:pointer';
        b.onclick = action;
        parent.append(b);
        return b;
    }
    let current = 0;
    let zoom = false;
    let range;
    if (c.slider) {
        range = document.createElement('input');
        range.type = 'range';
        range.min = '1';
        range.max = String(panels.length);
        range.step = '1';
        range.setAttribute('aria-label','Preview a figure');
        range.style.cssText = 'display:block;width:100%;margin:0;min-height:44px;accent-color:#124f44;cursor:pointer';
        /* Keep preview events out of answer and autosave listeners. */
        range.addEventListener('input',e => { e.stopPropagation(); show(Number(range.value)-1); });
        range.addEventListener('change',e => e.stopPropagation());
        const numbers = document.createElement('div');
        numbers.setAttribute('aria-hidden','true');
        numbers.style.cssText = 'display:flex;justify-content:space-between;padding:0 4px';
        panels.forEach((panel,i) => {
            const number = document.createElement('span');
            number.textContent = String(i+1);
            numbers.append(number);
        });
        bar.style.display = 'block';
        bar.append('Move the slider to compare figures.',range,numbers);
        root.querySelector('p').textContent = 'Choose one answer or type its number below.';
    } else {
        bar.setAttribute('role','group');
        bar.setAttribute('aria-label','Preview a figure');
    }
    const tabs = range ? [] : panels.map((panel,i) => {
        const tab = button(bar,'Figure ' + (i+1),() => show(i));
        tab.style.cssText += ';flex:1 0 62px;max-width:120px;padding:4px;box-sizing:border-box;font:600 13px/1.5 system-ui';
        panel.id = c.id + '_panel_' + i;
        tab.setAttribute('aria-controls',panel.id);
        const thumb = panel.querySelector('img').cloneNode(false);
        tab.setAttribute('aria-description',thumb.alt);
        thumb.alt = '';
        thumb.style.cssText = 'display:block;object-fit:contain;width:100%;height:44px;background:white;border-radius:5px';
        tab.prepend(thumb);
        return tab;
    });
    const head = document.createElement('div');
    const label = document.createElement('strong');
    if (!range) label.setAttribute('aria-live','polite');
    head.style.cssText = 'display:flex;align-items:center;justify-content:space-between;margin-bottom:6px';
    head.append(label);
    root.insertBefore(head,panels[0]);
    panels.forEach(panel => panel.querySelector('strong').style.display = 'none');
    const enlarge = button(head, 'Zoom in', () => { zoom = !zoom; refresh(); });
    const choose = button(footer, 'Choose', () => write(String(current+1)));
    const clear = button(footer, 'Clear answer', () => write(''));
    head.className = 'fv-head';
    choose.style.flex = '1';
    [clear,enlarge].forEach(b => {b.style.background = '#fff'; b.style.color = '#124f44';});
    function report() {
        const value = box.value.trim();
        const valid = value.length === 1 && '12345678'.slice(0,panels.length).includes(value);
        const locked = box.disabled || box.readOnly;
        choose.disabled = locked || value === String(current+1);
        choose.textContent = (value === String(current+1) ? 'Chosen' : 'Choose') + ' figure ' + (current+1);
        choose.style.background = '#124f44';
        choose.style.color = '#fff';
        clear.disabled = locked || !value;
        const message = valid ? 'Your answer is figure ' + value + '.' :
            value ? 'Enter a single figure number from 1 to ' + panels.length + '.' : 'No figure chosen yet.';
        if (live.textContent !== message) live.textContent = message;
        return valid ? Number(value)-1 : -1;
    }
    function refresh() {
        panels.forEach((panel,i) => {
            panel.style.display = current === i ? 'block' : 'none';
            if (!range) {
                tabs[i].setAttribute('aria-pressed', String(current === i));
                tabs[i].style.background = current === i ? '#124f44' : '#fff';
                tabs[i].style.color = current === i ? '#fff' : '#124f44';
            }
            const img = panel.querySelector('img');
            img.style.width = zoom ? 'max(150%,760px)' : '100%';
            img.style.maxWidth = zoom ? 'none' : '100%';
            img.style.maxHeight = zoom ? 'none' : '50vh';
            panel.querySelector('.fv-window').tabIndex = zoom ? 0 : -1;
        });
        label.textContent = 'Figure ' + (current+1) + ' of ' + panels.length;
        if (range) {
            range.value = String(current+1);
            range.setAttribute('aria-valuetext',label.textContent + '. ' + panels[current].querySelector('img').alt);
        }
        enlarge.textContent = zoom ? 'Fit to width' : 'Zoom in';
        report();
    }
    function show(i) {
        current = i;
        refresh();
    }
    function write(value) {
        if (box.disabled || box.readOnly || box.value === value) return;
        box.value = value;
        box.dispatchEvent(new Event('input',{bubbles:true}));
        box.dispatchEvent(new Event('change',{bubbles:true}));
    }
    function sync() {
        const selected = report();
        if (selected >= 0) show(selected);
    }
    /* Read the rendered answer, including a newer autosaved clear. */
    show(Math.max(0, report()));
    box.addEventListener('input',sync);
    box.addEventListener('change',sync);
    bar.addEventListener('keydown',e => {
        if (!tabs.includes(e.target)) return;
        const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        if (!step) return;
        e.preventDefault();
        show((tabs.indexOf(e.target)+step+tabs.length)%tabs.length);
        tabs[current].focus();
    });
})
JS;
    return '<div class="fv-root" id="'.$id.'" style="max-width:760px"><p>Compare the figures. Choose one answer or type its number below.</p>'
        . $panels . '</div><script type="text/javascript">initstack.push(function(){' . $js . '(' . json_encode($data) . ');});</script>';
}
