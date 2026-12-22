import {pointLimit} from './stemstudio-graph-redraw-model.js?v=2';

// Keep marks anchored to the worksheet pixels. If the teacher changes
// the scale or aligns an edge again, no mark is lost or silently moved.
export function traceMarks({node,button,field,picture,canvas,changed,draw}) {
    let points=null, frame, axes, cursor, confirmed;
    const history=[];
    const panel=node('div',null,picture);
    panel.hidden=true;
    const choice=field(panel,'Trace action','',select,{choices:{'':'Add a point'}});
    choice.style.cssText='max-width:100%;min-height:44px';
    node('small','Tap a bend to snap to the nearest tick. With the image focused, use arrows to aim and Enter to place. Choose an existing point to move or remove it.',panel);
    const tools=node('div',null,panel);
    tools.className='studio-actions';
    button('Aim on image',tools,()=>canvas.focus());
    const remove=button('Remove trace point',tools,()=>{
        if (!enabled() || choice.value==='') return;
        edit(points.filter((_,i)=>i!==Number(choice.value)));
    });
    const undo=button('Undo trace change',tools,()=>{
        if (!enabled() || !history.length) return;
        points=history.pop();
        resetTools();
    });
    const clear=button('Clear trace points',tools,()=>{
        if (enabled() && points.length) edit([]);
    });
    const feedback=node('small',null,panel);
    feedback.setAttribute('role','status');

    const signature=()=>JSON.stringify([frame?.left,frame?.right,frame?.top,frame?.bottom,axes?.x,axes?.y]);
    const enabled=()=>points!==null && confirmed===signature();
    const steps=a=>Math.round((a.max-a.min)*a.divisions/a.step);
    const clamp=(v,n)=>Math.max(0,Math.min(n,v));
    function target(x,y) {
        const nx=steps(axes.x),ny=steps(axes.y);
        const i=clamp(Math.round(x),nx),j=clamp(Math.round(y),ny);
        const value=(a,t)=>Number((a.min+t*a.step/a.divisions).toFixed(3));
        return {i,j,x:frame.left+i/nx*(frame.right-frame.left),y:frame.bottom-j/ny*(frame.bottom-frame.top),
            name:'('+value(axes.x,i)+', '+value(axes.y,j)+')'};
    }
    const nearest=p=>target((p.x-frame.left)*steps(axes.x)/(frame.right-frame.left),
        (frame.bottom-p.y)*steps(axes.y)/(frame.bottom-frame.top));
    const action=()=>choice.value===''?'Add point':'Move point '+(Number(choice.value)+1);
    function select() {
        if (!enabled()) return;
        const selected=choice.value===''?null:points[Number(choice.value)];
        remove.disabled=!selected;
        cursor=selected?nearest(selected):null;
        feedback.textContent=selected?'Next mark moves this point.':'Next mark adds a point.';
        changed();
    }
    function resetTools() {
        choice.length=1;
        points.forEach((p,i)=>{
            const {x,y,name}=nearest(p);
            const label=Math.hypot(x-p.x,y-p.y)<0.5?name:'near '+name;
            node('option','Move '+(i+1)+' · '+label,choice).value=i;
        });
        choice.value='';
        cursor=null;
        undo.disabled=!history.length;
        clear.disabled=!points.length;
        remove.disabled=true;
        feedback.textContent=points.length+(points.length===1?' point marked.':' points marked.');
        changed();
    }
    function edit(next) {
        history.push(points);
        if (history.length>40) history.shift();
        points=next;
        resetTools();
    }
    function place(p) {
        const at=choice.value===''?-1:Number(choice.value);
        if (at<0 && points.length>=pointLimit) {
            feedback.textContent='Use at most '+pointLimit+' points. Move or remove one first.';
            return;
        }
        if (points.some((q,i)=>i!==at && nearest(q).i===p.i)) {
            feedback.textContent='This X tick already has a point. Choose it under Trace action to move it.';
            return;
        }
        const remaining=points.filter((_,i)=>i!==at);
        edit([...remaining,{x:p.x,y:p.y}].sort((a,b)=>a.x-b.x));
        cursor=p;
        feedback.textContent=(at<0?'Added ':'Moved to ')+p.name+'. '+points.length+' marked.';
        draw();
    }
    return {
        get points() { return points; },
        get pendingMove() { return choice.value!==''; },
        get cursor() { return cursor; },
        get label() { return action()+' at '+(cursor||target(0,0)).name+'. Use arrows to aim, Enter to place.'; },
        enabled,
        configure(bounds,model,visible) {
            frame=bounds;
            axes=model;
            panel.hidden=!visible || !enabled();
        },
        begin(initial,inspect) {
            if (points===null) points=initial.slice();
            confirmed=signature();
            resetTools();
            if (Number.isInteger(inspect) && points[inspect]) {
                choice.value=String(inspect);
                select();
            }
            canvas.focus();
        },
        close() {
            points=cursor=confirmed=null;
            history.length=0;
            choice.value='';
            panel.hidden=true;
        },
        click(p,pad) {
            if (p.x<frame.left-pad || p.x>frame.right+pad || p.y<frame.top-pad || p.y>frame.bottom+pad) {
                feedback.textContent='Mark a point inside the dashed frame.';
                return;
            }
            place(nearest(p));
        },
        key(event) {
            const delta={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowDown:[0,-1],ArrowUp:[0,1]}[event.key];
            const here=cursor||target(0,0);
            if (event.key==='Enter' || event.key===' ') {
                event.preventDefault();
                if (!event.repeat) place(here);
            } else if (delta) {
                event.preventDefault();
                const step=event.shiftKey?5:1;
                cursor=target(here.i+delta[0]*step,here.j+delta[1]*step);
                feedback.textContent=action()+' at '+cursor.name+'. Press Enter to place.';
                draw();
            }
        }
    };
}
