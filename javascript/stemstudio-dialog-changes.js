// Cancel is the explicit discard action. Escape and a browser back gesture
// should leave a teacher's unfinished work available to edit.
export function protectDialogChanges(dialog,changed,status,discard='Cancel') {
    // Image loading and validation can update the form's normal status
    // asynchronously. Keep the warning readable until the next action.
    const notice=document.createElement('p');
    notice.setAttribute('role','alert');
    notice.tabIndex=-1;
    notice.textContent='Unsaved changes. Keep editing or choose '+discard+' to discard them.';
    // Moving focus to the notice can commit an input's change event.
    for (const type of ['input','click']) dialog.addEventListener(type,()=>{
        if (notice.isConnected) notice.remove();
    });
    function warn(event) {
        if (event.defaultPrevented || !changed()) return;
        event.preventDefault();
        if (!notice.isConnected) status.before(notice);
        notice.focus({preventScroll:true});
        notice.scrollIntoView({block:'center'});
    }
    // After one prevented close, a browser can deliver a non-cancelable
    // second cancel event. Handle Escape before the native close request.
    dialog.addEventListener('keydown',event=>{
        if (event.key==='Escape' && !event.isComposing) warn(event);
    });
    dialog.addEventListener('cancel',warn);
    function beforeLeave(event) {
        if (!dialog.open || !changed()) return;
        event.preventDefault();
        event.returnValue=true;
    }
    window.addEventListener('beforeunload',beforeLeave);
    dialog.addEventListener('close',()=>window.removeEventListener('beforeunload',beforeLeave),{once:true});
}
