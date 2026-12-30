// Run node tests/stemstudio_autosave_approval.mjs. A late autosave must
// never uncheck an unrelated row or mark the rejected draft as saved.
import assert from 'node:assert/strict';
import {draftSession} from '../javascript/stemstudio-session.js';

const events={}, elements=new Map();
globalThis.window={addEventListener(name,fn){events[name]=fn;}};
globalThis.document={hidden:true,addEventListener(name,fn){events[name]=fn;}};
function byId(name) {
    if (!elements.has(name)) elements.set(name,{addEventListener(){},replaceChildren(){}});
    return elements.get(name);
}
const first={worksheetImport:true,approved:false,prompt:'One'};
const second={worksheetImport:true,approved:true,prompt:'Two'};
const state={draft:{questions:[first,second]},draftRev:7};
const file={name:'source.pdf'}, cropSources=new WeakMap([[first,file]]);
let reply;
const shown=[], requests=[];
const session=draftSession({state,cropSources,byId,invalidateDraft(){},renderDraft(){},
    onApprovalIssues(issues){shown.push(issues);},
    api(action,body) {
        assert.equal(action,'autosave');
        requests.push(structuredClone(body));
        return new Promise(resolve=>{reply=resolve;});
    }});
const issue={index:0,reason:'Check the field.'};
const save=()=>{
    events.visibilitychange();
    assert(session.settle());
    return session.settle();
};
session.reset();
first.approved=true;
session.change();
let done=save();
reply({revision:8,approvalIssues:[issue,issue,{index:-1,reason:'stale'},{index:1,reason:''},null]});
await done;
assert.deepEqual(shown,[[issue]]);
assert.equal(state.draft.questions[0],first);
assert.equal(cropSources.get(first),file);
assert(!first.approved && second.approved);
assert.equal(state.draftRev,8);
assert.equal(byId('sync').textContent,'Saved');
events.beforeunload({preventDefault:()=>assert.fail('Stored approval should match')});

// A delayed response while dragging a different question to the top.
first.approved=true;
session.change();
done=save();
state.draft.questions.reverse();
session.change();
reply({revision:9,approvalIssues:[issue]});
await done;
assert.equal(shown.length,1);
assert(first.approved && second.approved);
assert.equal(state.draft.questions[0],second);
assert.equal(byId('sync').textContent,'Unsaved changes · Autosaves shortly');

// Undo during this window restores the submitted, rejected approval. It
// must still be dirty and require a check of the restored order.
byId('undo-draft').onclick();
assert.equal(byId('sync').textContent,'Unsaved changes · Autosaves shortly');
assert.equal(cropSources.get(state.draft.questions[0]),file);
done=save();
assert.equal(requests.at(-1).revision,9);
assert.equal(requests.at(-1).draft.questions[0].prompt,'One');
reply({revision:10,approvalIssues:[issue]});
await done;
assert.equal(shown.length,2);
assert.deepEqual(state.draft.questions.map(q=>q.approved),[false,true]);
assert.equal(byId('sync').textContent,'Saved');

// The original result cannot annotate a correction entered during the save.
const edited=state.draft.questions[0];
edited.approved=true;
session.change();
done=save();
edited.prompt='Updated';
edited.approved=false;
session.change();
reply({revision:11,approvalIssues:[issue]});
await done;
assert.equal(shown.length,2);
assert.equal(edited.prompt,'Updated');
assert.equal(byId('sync').textContent,'Unsaved changes · Autosaves shortly');
done=save();
reply({revision:12});
await done;
assert.equal(byId('sync').textContent,'Saved');
assert.equal(requests.at(-1).draft.questions[0].prompt,'Updated');

// A different loaded revision retains its own content and revision.
edited.approved=true;
session.change();
done=save();
state.draft={questions:[second]};
state.draftRev=23;
session.reset();
reply({revision:13,approvalIssues:[issue]});
await done;
assert.equal(state.draftRev,23);
assert.equal(shown.length,2);
assert.equal(second.approved,true);
assert.equal(byId('sync').textContent,'Saved');
assert.equal(requests.length,6);
console.log('Delayed save, rejected check, Undo, reorder, edit and reload passed.');
