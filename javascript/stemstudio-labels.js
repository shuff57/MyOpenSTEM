// Work with the player's native inputs, including questions loaded after navigation.
(() => {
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
        chip.setAttribute('aria-pressed','true');
    }
    document.addEventListener('click', event => {
        const chip = event.target.closest('.studio-diagram .studio-label');
        if (chip) select(chip);
        else if (event.target.matches('.studio-diagram input')) apply(event.target,selected);
    });
    document.addEventListener('keydown', event => {
        if (selected && event.key === 'Enter' && event.target.matches('.studio-diagram input')) {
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
    for (const type of ['dragover','drop']) document.addEventListener(type,event=>{
        if (selected && event.target.matches('.studio-diagram input')) {
            event.preventDefault();
            if (type === 'drop') apply(event.target,selected);
        }
    });
})();
