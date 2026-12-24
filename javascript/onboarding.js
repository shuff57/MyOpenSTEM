document.querySelectorAll('.stem-onboarding').forEach(tour => {
    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;

    const opener = tour.querySelector('summary');
    const content = tour.querySelector('.stem-onboarding-content');
    const title = content.querySelector('.stem-onboarding-title');
    const steps = [...content.querySelectorAll('.stem-onboarding-step')];
    const controls = content.querySelector('.stem-onboarding-controls');
    const progress = controls.querySelector('.stem-onboarding-progress');
    const buttons = Object.fromEntries([...controls.querySelectorAll('button')].map(button => [button.dataset.tourAction, button]));
    const dialog = document.createElement('dialog');
    let current = 0;
    let openedFrom = opener;

    dialog.className = 'stem-onboarding-dialog';
    dialog.setAttribute('aria-label', title.textContent.trim());
    opener.setAttribute('aria-haspopup', 'dialog');
    tour.after(dialog);

    function showStep(index, focus) {
        current = index;
        steps.forEach((step, position) => {
            step.hidden = position !== current;
            if (step.hidden) step.querySelector('video')?.pause();
        });
        buttons.back.hidden = current === 0;
        buttons.next.hidden = current === steps.length - 1;
        buttons.done.hidden = !buttons.next.hidden;
        progress.hidden = steps.length === 1;
        progress.textContent = progress.dataset.format.replace('{current}', current + 1).replace('{total}', steps.length);
        if (focus) steps[current].querySelector('h3').focus();
    }

    function openTour(event) {
        event.preventDefault();
        openedFrom = event.currentTarget;
        dialog.append(content);
        controls.hidden = false;
        showStep(0, false);
        dialog.showModal();
        title.focus();
    }
    opener.addEventListener('click', openTour);
    if (tour.id) {
        document.querySelectorAll(`a[href="#${tour.id}"]`).forEach(link => link.addEventListener('click', openTour));
    }
    function closeTour() {
        dialog.close();
        content.querySelectorAll('video').forEach(video => video.pause());
        tour.append(content);
        controls.hidden = true;
        steps.forEach(step => { step.hidden = false; });
        openedFrom.focus();
    }
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeTour();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeTour();
        }
    });
    buttons.back.addEventListener('click', () => showStep(current - 1, true));
    buttons.next.addEventListener('click', () => showStep(current + 1, true));
    buttons.close.addEventListener('click', closeTour);
    buttons.done.addEventListener('click', closeTour);

    content.addEventListener('error', event => {
        const video = event.target.closest?.('video');
        if (video) {
            video.hidden = true;
            video.parentElement.querySelector('.stem-onboarding-media-error').hidden = false;
        }
    }, true);
});
