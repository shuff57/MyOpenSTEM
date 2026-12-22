// Reproduce the pre-rendered student view with the same parameter values
// the teacher receives when reopening the figure. No inference or uploads.
import {execFileSync} from 'node:child_process';
import {mkdtempSync,readFileSync,rmSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {deepStrictEqual,ok} from 'node:assert/strict';
import {parseArgs} from 'node:util';
import {createHash} from 'node:crypto';
import {templates} from '../javascript/stemstudio-templates.js';

const {values:{check,container,engine}}=parseArgs({options:{
    check:{type:'boolean'},container:{type:'string'},engine:{type:'string'}
}});
if (engine!==undefined && !['docker','podman'].includes(engine)) throw new Error('Choose docker or podman.');
if (engine && !container) throw new Error('Specify the local container with --container.');
if (container!==undefined && !/^[A-Za-z0-9][A-Za-z0-9_.-]*$/.test(container))
    throw new Error('Choose a local container name or ID.');
const binary=process.env.VERSHION_BIN;
if (!container && !binary) throw new Error('Set VERSHION_BIN or use --container with the packaged runtime.');
// Render only. A development shell may also have document options exported.
const hostEnv=Object.fromEntries(Object.entries(process.env).filter(([key])=>!key.startsWith('VERSHION_')));
const digest=png=>createHash('sha256').update(png).digest('hex');
function render(source,params,output) {
    const settings=JSON.stringify(params);
    if (container) {
        // Use the packaged fonts and runtime. Pass both arguments as data.
        // A render must not inherit a document job or any provider settings.
        const script=[
            'd=$(mktemp -d)',
            'trap \'rm -rf "$d"\' EXIT',
            'env -i PATH=/usr/bin:/bin VERSHION_RENDER_FIG="$1" VERSHION_FIG_PARAMS="$2" '+
                'VERSHION_OUT="$d/figure.png" /opt/vershion/vershion >&2',
            'cat "$d/figure.png"'
        ].join('\n');
        return execFileSync(engine || 'docker',['exec',container,'sh','-ec',script,'render',source,settings],
            {timeout:20000,maxBuffer:64*1024*1024});
    }
    execFileSync(binary,[],{timeout:20000,env:{
        ...hostEnv,VERSHION_RENDER_FIG:source,VERSHION_FIG_PARAMS:settings,VERSHION_OUT:output
    }});
    return readFileSync(output);
}
const drawings=new Map();
for (const {question} of templates()) {
    for (const image of [question.diagram,question.targetImage]) {
        if (!image?.id?.startsWith('starter-')) continue;
        const {id,source,params}=image;
        ok(/^[a-z0-9-]+$/.test(source) && id==='starter-'+source && Object.keys(params).length);
        if (drawings.has(id)) deepStrictEqual(drawings.get(id),{source,params});
        drawings.set(id,{source,params});
    }
}
ok(drawings.size>0);
const dir=mkdtempSync(join(tmpdir(),'studio-render-'));
try {
    const generated=[],differences=[],hidden={};
    for (const [id,{source,params}] of drawings) {
        const png=render(source,params,join(dir,id+'.png'));
        ok(png.length>=33 && png.subarray(0,8).toString('hex')==='89504e470d0a1a0a' &&
            png.toString('ascii',12,16)==='IHDR' && png.readUInt32BE(16)>0 && png.readUInt32BE(20)>0 &&
            png.readUInt32BE(16)*png.readUInt32BE(20)<=16000000,id+' did not render a valid classroom image');
        const file=new URL('../img/studio/'+id+'.png',import.meta.url);
        if (params.show_answers===false) hidden[id]={params,sha256:digest(png)};
        if (check) {
            const saved=readFileSync(file);
            if (!png.equals(saved)) differences.push(id+' expected '+digest(saved)+' received '+digest(png));
        } else generated.push({file,png});
    }
    // Bind each named student preset to both the settings and the pixels
    // that the renderer produced. The full named source can contain a key.
    const file=new URL('../img/studio/hidden-starters.json',import.meta.url);
    const list=JSON.stringify(hidden,null,2)+'\n';
    if (check) {
        if (readFileSync(file,'utf8')!==list) differences.push('The student preset list is out of date.');
    } else generated.push({file,png:list});
    if (differences.length) throw new Error(differences.join('\n')+
        '\nCheck the verSHion build and installed fonts. Use --container to reproduce the classroom environment.');
    // A failed renderer must leave the entire existing catalog intact.
    for (const {file,png} of generated) writeFileSync(file,png);
    console.log(drawings.size+' classroom drawings '+(check?'matched':'generated'));
} finally {
    rmSync(dir,{recursive:true,force:true});
}
