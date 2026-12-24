// Rechecking one condition must leave every unrelated approval hold in place.
const approvalHolds=new WeakMap();
export function holdApproval(input,reason,active) {
    let reasons=approvalHolds.get(input);
    if (!reasons) approvalHolds.set(input,reasons=new Set());
    if (active) reasons.add(reason);
    else reasons.delete(reason);
    input.disabled=reasons.size>0;
}
