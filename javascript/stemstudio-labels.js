// Work with the player's native inputs, including questions loaded after navigation.
(() => {
    // Switch layout without replacing any of the assessment's native inputs.
    const style = document.createElement('style');
    style.textContent = `
        @media screen {
            .studio-diagram .studio-label { min-height:44px; margin:3px }
            .studio-diagram .studio-label[aria-pressed=true] { outline:3px solid currentColor }
            .studio-diagram .studio-answer-layout { display:block!important; min-height:44px; margin:8px 0 }
            .studio-diagram .studio-answer-list { min-width:0!important }
            .studio-answer-list .studio-answer-pin { position:static!important; transform:none!important;
                display:flex; align-items:center; gap:8px; min-height:48px }
            .studio-answer-list .studio-answer-pin input { flex:1; min-width:0; min-height:40px }
            .studio-pin-number { position:absolute; background:white; color:black; border:1px solid;
                text-align:center; min-width:1.5em; border-radius:50%; line-height:1.5 }
        }
        @media print { .studio-diagram .studio-answer-layout,.studio-pin-number { display:none!important } }`;
    document.head.append(style);
    function layout(button) {
        const frame = button.nextElementSibling;
        if (!frame) return;
        const below = frame.classList.toggle('studio-answer-list');
        button.textContent = below ? 'Move answer fields onto the image' : 'Move answer fields below the image';
        const image = frame.querySelector('img');
        if (!below) {
            const wrap = frame.querySelector('.studio-pin-map');
            if (wrap) wrap.replaceWith(image);
            return;
        }
        const wrap = document.createElement('div');
        wrap.className = 'studio-pin-map';
        wrap.style.position = 'relative';
        image.replaceWith(wrap);
        wrap.append(image);
        for (const pin of frame.querySelectorAll('.studio-answer-pin')) {
            const marker = document.createElement('span');
            marker.className = 'studio-pin-number';
            marker.textContent = pin.querySelector('strong').textContent;
            marker.setAttribute('aria-hidden','true');
            for (const key of ['left','top','transform']) marker.style[key] = pin.style[key];
            wrap.append(marker);
        }
    }
    let selected;
    function apply(input, chip) {
        if (!chip || !input || input.disabled || input.readOnly ||
            input.closest('.studio-diagram') !== chip.closest('.studio-diagram')) return;
        input.value = chip.textContent;
        input.dispatchEvent(new Event('input', {bubbles:true}));
        input.dispatchEvent(new Event('change', {bubbles:true}));
        input.focus();
        chip.setAttribute('aria-pressed','false');
        selected = null;
    }
    function select(chip) {
        selected?.setAttribute('aria-pressed','false');
        selected = chip;
        chip?.setAttribute('aria-pressed','true');
    }
    document.addEventListener('click', event => {
        const toggle = event.target.closest('.studio-diagram .studio-answer-layout');
        if (toggle) return layout(toggle);
        const chip = event.target.closest('.studio-diagram .studio-label');
        if (chip) select(chip === selected ? null : chip);
        else if (event.target.matches('.studio-diagram input')) apply(event.target,selected);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') select(null);
        if (selected && event.key === 'Enter' && event.target.matches('.studio-diagram input') &&
            selected.closest('.studio-diagram') === event.target.closest('.studio-diagram')) {
            event.preventDefault();
            apply(event.target,selected);
        }
    });
    document.addEventListener('dragstart', event => {
        const chip = event.target.closest('.studio-diagram .studio-label');
        if (chip) {
            select(chip);
            event.dataTransfer.setData('text/plain',chip.textContent);
        }
    });
    document.addEventListener('dragend', event => {
        if (event.target === selected) select(null);
    });
    for (const type of ['dragover','drop']) document.addEventListener(type,event=>{
        if (selected && event.target.matches('.studio-diagram input')) {
            event.preventDefault();
            if (type === 'drop') apply(event.target,selected);
        }
    });
})();
