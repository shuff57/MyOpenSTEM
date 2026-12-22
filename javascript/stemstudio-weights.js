import {partCents} from './stemstudio-credits.js?v=1';

// Work on a private copy until Apply. These controls live outside the
// question card so exploring a split cannot invalidate a teacher's review.
export function balancePartPoints({root,node,button,field,item,current,apply}) {
    const original=JSON.stringify(item);
    const points=Number(item.points),total=points*100;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-label-review';
    dialog.style.cssText='padding-bottom:0;scroll-padding:1rem 0 9rem';
    dialog.setAttribute('aria-label','Balance part points');
    dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    node('h2','Balance part points',dialog);
    node('p','Edit a score or check Keep to hold that amount. Split rest divides the remaining points among unchecked parts. If the split is uneven, the first parts get 0.01 more. Only Apply changes the draft.',dialog);
    const list=node('ol',null,dialog);
    const rows=item.parts.map((part,i)=>{
        const row=node('li',null,list);
        const name='Part '+(i+1);
        const info=node('div',null,row);
        node('strong',name,info);
        node('span',' · '+(part.prompt||'Untitled part'),info);
        const keep=field(info,'Keep',false,null,{type:'checkbox'});
        keep.parentElement.style.minHeight='44px';
        keep.style.cssText='width:1.2rem;height:1.2rem;min-height:0';
        keep.setAttribute('aria-label','Keep points for '+name);
        keep.onchange=refresh;
        const value=partCents(part.points)===null?part.points:Number(part.points);
        const amount=field(row,'Points',value,null,{type:'number',min:.01,step:.01});
        amount.inputMode='decimal';
        amount.setAttribute('aria-label','Points for '+name);
        amount.oninput=()=>{
            keep.checked=true;
            refresh();
        };
        const was=node('small','Was '+(part.points??'unset'),amount.parentElement);
        return {keep,amount,was};
    });
    const footer=node('div',null,dialog);
    footer.className='studio-actions';
    footer.style.cssText='border-top:1px solid var(--stem-border,#d6cbbb);gap:.4rem';
    const status=node('span',null,footer);
    status.setAttribute('role','status');
    status.style.flexBasis='100%';
    button('Cancel',footer,()=>dialog.close());
    const split=button('Split rest',footer,()=>{
        const {free,share}=refresh();
        if (split.disabled) return;
        free.forEach(({amount},i)=>{
            amount.value=share(i);
        });
        refresh();
    });
    const commit=button('Apply',footer,()=>{
        const {values}=refresh();
        if (commit.disabled) return;
        dialog.close();
        apply(values);
    });
    commit.className='studio-primary';

    function refresh() {
        const free=[];
        let left=total, sum=0, invalid=-1, invalidKept=false;
        const values=rows.map(({amount,keep,was},i)=>{
            const value=amount.valueAsNumber;
            const cents=partCents(value);
            const valid=cents!==null;
            amount.setAttribute('aria-invalid',String(!valid));
            was.hidden=value===Number(item.parts[i]?.points);
            if (!valid && invalid<0) invalid=i;
            if (keep.checked) {
                if (!valid) invalidKept=true;
                left-=cents;
            } else free.push(rows[i]);
            sum+=cents;
            return value;
        });
        const stale=!current() || JSON.stringify(item)!==original;
        const share=i=>(Math.floor(left/free.length)+(i<left%free.length?1:0))/100;
        split.disabled=stale || invalidKept || left<free.length ||
            free.every(({amount},i)=>amount.valueAsNumber===share(i));
        const unit=points===1?' point':' points';
        const error=stale?'The question changed. Cancel and reopen to use the current scores.':
            invalid>=0?'Part '+(invalid+1)+' needs positive points with up to two decimal places.':
            free.length && left<free.length?'Reduce the kept scores to leave at least 0.01 for each remaining part.':
            sum!==total?(Math.abs(total-sum)/100)+(sum>total?' over':' short of')+' the '+points+'-point total.'+(!free.length?' Uncheck Keep on a part to use Split rest.':''):'';
        const changed=values.some((value,i)=>value!==Number(item.parts[i]?.points));
        commit.disabled=!!error || !changed;
        status.classList.toggle('studio-error',!!error);
        const preview=split.disabled?'':' '+(left/100)+' to split across '+free.length+' '+(free.length===1?'part.':'parts.');
        status.textContent=(error || points+unit+' assigned.'+(changed?' Check the new scores.':''))+preview;
        return {free,share,values};
    }
    refresh();
    dialog.showModal();
}
