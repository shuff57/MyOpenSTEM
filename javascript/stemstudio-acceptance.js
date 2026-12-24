// What an imported card will accept. The server compiles the card and runs the
// real scorer, so this screen never restates a grading rule.
const results=new Map();
let queue=Promise.resolve();
const reviewKeys=new Set(['approved','verified','answerVerified','verification','answerSeal','answerCheck','sourceCheck']);
const signature=item=>JSON.stringify(item,(key,value)=>reviewKeys.has(key)?undefined:value);
const copy=item=>JSON.parse(JSON.stringify(item));

// One request at a time: a worksheet can hold many cards.
function load(item,key,api) {
    if (!results.has(key)) {
        const sent=copy(item);
        const request=queue.then(()=>api('acceptance',{item:sent}));
        queue=request.catch(()=>{});
        results.set(key,request);
        request.catch(()=>results.delete(key));
        if (results.size>200) results.delete(results.keys().next().value);
    }
    return results.get(key);
}

export function acceptancePanel({item,approval,node,button,api,renderCheck,apply}) {
    const panel=node('div');
    panel.className='studio-acceptance';
    approval.parentElement.before(panel);
    node('strong','What will be accepted',panel);
    const status=node('p','',panel);
    status.setAttribute('role','status');
    status.hidden=true;
    // A margin the teacher may turn on. It stays out of the folded lists.
    const offers=node('div',null,panel);
    const list=node('div',null,panel);
    const actions=node('div',null,panel);
    actions.className='studio-actions';
    let shown='', visible=false, ticket=0, timer, tried='', focused='';
    const reveal=button('Show accepted answers',actions,()=>{
        visible=true;
        show();
    });
    const attempt=button('Try an answer',actions,async()=>{
        const before=JSON.stringify(item);
        attempt.disabled=true;
        trial.replaceChildren();
        node('p','Loading the question…',trial);
        try {
            const {check}=await api('previewItem',{item:copy(item)});
            if (JSON.stringify(item)!==before) { trial.replaceChildren(); return; }
            trial.replaceChildren();
            tried=before;
            renderCheck(trial,check,item);
        } catch (error) {
            trial.replaceChildren();
            node('p',error.message,trial).className='studio-error';
        } finally {
            attempt.disabled=false;
        }
    });
    const trial=node('div',null,panel);
    // Typing a trial response is not an edit to the card.
    for (const type of ['input','change']) trial.addEventListener(type,event=>event.stopPropagation());

    function say(text) {
        status.textContent=text;
        status.hidden=!text;
    }

    // The server says what each choice accepts. Nothing changes until a click.
    function renderOffers(fields) {
        offers.replaceChildren();
        let target=null;
        if (apply) fields.forEach((field,index)=>{
            const offer=field.offer;
            if (!offer) return;
            const group=node('div',null,offers);
            group.className='studio-margin';
            group.setAttribute('role','group');
            group.setAttribute('aria-label','Margin · '+(field.label || 'this answer'));
            node('p',[field.label,offer.summary].filter(Boolean).join(' · '),group).className='studio-margin-summary';
            offer.choices.forEach((choice,n)=>{
                // What is on reads before its Undo, so the button is unambiguous.
                if (choice.on) node('p',choice.text,group);
                const control=button(choice.on?'Undo':choice.button,group,()=>{
                    focused=index+':'+n;
                    apply(index,offer.key,choice.set,!choice.on);
                    clearTimeout(timer);
                    show();
                });
                if (choice.on) control.setAttribute('aria-label','Undo: '+choice.button);
                if (focused===index+':'+n) target=control;
                if (!choice.on) node('p',choice.text,group);
            });
        });
        return target;
    }

    function render({fields,notes}) {
        list.replaceChildren();
        const many=fields.length>3;
        for (const field of fields) {
            const box=node(many?'details':'div',null,list);
            const name=[field.label,field.key?'Key: '+field.key:''].filter(Boolean).join(' · ');
            node(many?'summary':'p',[name,many && field.ai?'AI may suggest other answers':''].filter(Boolean).join(' · '),box);
            // A model never changes a score: it can only suggest one to the teacher.
            for (const [label,values] of [['Also accepted',field.also],['Also accepted, added at import',field.added],
                ['Also tried and accepted',field.accepted],
                [field.ai?'Tried and marked wrong (AI may suggest one to you)':'Tried and marked wrong',field.rejected]]) {
                if (values.length) node('p',label+': '+values.join(' | '),box);
            }
            const rules=node('ul',null,box);
            for (const rule of field.rules) node('li',rule,rules);
        }
        for (const note of notes) node('p',note,list);
    }

    function show() {
        const key=signature(item);
        if (key===shown) {
            list.hidden=offers.hidden=false;
            say('');
            return;
        }
        shown=key;
        const mine=++ticket;
        reveal.hidden=true;
        list.hidden=offers.hidden=true;
        say('Checking what will be accepted…');
        load(item,key,api).then(result=>{
            if (mine!==ticket) return;
            const target=renderOffers(result.fields);
            render(result);
            list.hidden=offers.hidden=false;
            say('');
            // The button pressed is replaced; keep the teacher there, but
            // never pull them back from something they have moved on to.
            if (target && (document.activeElement===document.body || panel.contains(document.activeElement)))
                target.focus();
            focused='';
        }).catch(error=>{
            if (mine!==ticket) return;
            shown=focused='';
            offers.replaceChildren();
            list.replaceChildren();
            say('The accepted answers are not listed yet. '+error.message);
            reveal.hidden=false;
        });
    }

    if (typeof IntersectionObserver==='function') {
        reveal.hidden=true;
        const watch=new IntersectionObserver(entries=>{
            if (!entries.some(entry=>entry.isIntersecting)) return;
            watch.disconnect();
            visible=true;
            show();
        },{rootMargin:'400px'});
        watch.observe(panel);
    }

    // Called after any change to the card.
    return ()=>{
        if (tried && JSON.stringify(item)!==tried) {
            tried='';
            trial.replaceChildren();
        }
        if (!visible) return;
        clearTimeout(timer);
        if (signature(item)===shown) return;
        // Never leave the old answers beside a changed key.
        ++ticket;
        shown='';
        list.hidden=offers.hidden=true;
        say('Updating…');
        timer=setTimeout(show,900);
    };
}
