import assert from 'node:assert/strict';
import test from 'node:test';
import {execFileSync} from 'node:child_process';
import {fitsDraft} from '../javascript/stemstudio-draft-size.js';

test('ordinary draft at the exact request boundary with optional upload metadata',()=>{
    const revision=235,draft={title:'',questions:[]};
    const room=2500000-Buffer.byteLength(JSON.stringify({draft,revision}));
    draft.title='x'.repeat(room);
    assert.equal(fitsDraft(draft,revision),true);
    const links={...draft,sourceLinks:['a'.repeat(14000)]};
    assert.equal(fitsDraft(links,revision),true);
    assert.equal(links.sourceLinks.length,1);
    assert.equal(fitsDraft(draft,revision,1),false);
    draft.title+='x';
    assert.equal(fitsDraft(draft,revision),false);
});

test('the store accounts for Unicode and slashes even when the UTF-8 request fits',()=>{
    for (const group of ['Énergie ½ × Δμ 𝛼','気温・密度','1/2 m/s²','a/\\b\n\t"']) {
        const draft={title:'',questions:[{prompt:group.repeat(100)}]};
        const size=Number(execFileSync(process.env.PHP_BIN||'php',['-r',
            'echo strlen(json_encode(json_decode(stream_get_contents(STDIN),true,48,JSON_THROW_ON_ERROR),JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));'],
            {input:JSON.stringify(draft)}));
        draft.title='x'.repeat(2500000-size);
        assert.equal(fitsDraft(draft),true,group);
        draft.title+='x';
        assert.ok(Buffer.byteLength(JSON.stringify({draft,revision:0}))<2500000);
        assert.equal(fitsDraft(draft),false,group);
    }
});
