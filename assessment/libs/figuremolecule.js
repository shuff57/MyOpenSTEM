/* One public molecular-geometry player for books, previews and assignments.
   The native response is authoritative. Rotation never changes the answer. */
(function () {
    'use strict';
    if (globalThis.FigureMolecule) return;
    const shapes=Object.freeze(['Linear','Trigonal planar','Tetrahedral','Trigonal pyramidal','Bent',
        'Trigonal bipyramidal','Octahedral','Square planar','See-saw']);
    const geometries=Object.freeze(['Linear','Trigonal planar','Tetrahedral','Trigonal bipyramidal','Octahedral']);
    const views=new WeakMap();
    let serial=0;
    const kinds=['shape','geometry','lone','angle','pair'];
    const blank=()=>Array(6).fill(null);
    const degrees=s=>/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,3})?$/.test(s) && Number(s)<=180;
    function parse(text,config) {
        const checks=config?.checks, size=config?.model?.atoms?.length;
        if (typeof text!=='string' || text.length>128 || /[^\t-\r -~]/.test(text) ||
            !Array.isArray(checks) || !Array.isArray(config?.model?.atoms) || size<3 || size>7 ||
            checks.some(c=>!kinds.includes(c)) || new Set(checks).size!==checks.length ||
            checks.includes('angle') && checks.includes('pair')) return null;
        if (!text.trim()) return blank();
        const cells=text.split(',').map(s=>s.trim());
        if (cells.length!==6) return null;
        const pair=checks.includes('angle') || checks.includes('pair') || config.explore===true;
        const allowed=[checks.includes('shape'),checks.includes('geometry'),checks.includes('lone'),pair,pair,checks.includes('angle')];
        const limits=[shapes.length,geometries.length,4,size-1,size-1];
        const result=blank();
        for (let i=0;i<6;i++) {
            const v=cells[i];
            if (v==='-') continue;
            if (!allowed[i]) return null;
            if (i===5 ? !degrees(v) : !/^[0-9]$/.test(v) || Number(v)>limits[i] || i!==2 && v==='0') return null;
            result[i]=Number(v);
        }
        return result[3]!==null && result[3]===result[4] ? null : result;
    }

    function valid(config) {
        if (!parse('',config)) return false;
        const {model,checks,target,explore}=config;
        const list=(x,n)=>Array.isArray(x) && x.length===n && x.every(Number.isFinite);
        const direction=v=>list(v,3) && Math.abs(Math.hypot(...v)-1)<1e-5;
        const keys=(o,names)=>o && Object.keys(o).every(k=>names.includes(k));
        return keys(config,['model','checks','target','explore','id','qn']) &&
            (explore===true ? !checks.length : (explore===undefined || explore===false) && checks.length>0) &&
            (checks.includes('pair') ? Number.isFinite(target) && target>0 && target<=180 : !Object.hasOwn(config,'target')) &&
            keys(model,['name','open','atoms','lone']) && typeof model.name==='string' && /^[A-Za-z0-9]{2,12}$/.test(model.name) &&
            list(model.open,2) && Math.abs(model.open[1])<=90 && Array.isArray(model.atoms) &&
            model.atoms.every((atom,i)=>keys(atom,['sym','pos']) && /^[A-Z][a-z]?$/.test(atom.sym) &&
                (i ? direction(atom.pos) : list(atom.pos,3) && !Math.hypot(...atom.pos))) &&
            Array.isArray(model.lone) && model.lone.length<=4 && model.lone.every(direction);
    }

    function el(parent,tag,cls,text) {
        const n=parent.ownerDocument.createElement(tag);
        if (cls) n.className=cls;
        if (tag==='button') n.type='button';
        if (text!=null) n.textContent=text;
        parent.appendChild(n);
        return n;
    }
    function graphic(parent,tag,attrs,text) {
        const n=parent.ownerDocument.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [attr,value] of Object.entries(attrs)) n.setAttribute(attr,value);
        if (text!=null) n.textContent=text;
        parent.appendChild(n);
        return n;
    }
    function styles(doc) {
        if (doc.getElementById('fmolecule-style')) return;
        const style=el(doc.head,'style');
        style.id='fmolecule-style';
        style.textContent=[
            '.fmolecule{box-sizing:border-box;container-type:inline-size;width:100%;max-width:860px;min-width:0;overflow-wrap:anywhere;',
            '  background:#fff;color:#183c44;text-align:left;font:15px/1.42 system-ui,sans-serif;border:1px solid #bcd0d3;border-radius:16px;}',
            '.fmolecule *{box-sizing:border-box;min-width:0}',
            '.fmolecule .fm-layout{display:grid;grid-template-columns:100%}',
            // Keep the model under a student's pointer when a response or
            // reminder changes height in the neighboring column.
            '.fmolecule .fm-view{margin:0;display:grid;align-content:start;align-items:center;background:linear-gradient(150deg,#edf6f5,#f5f9fd 72%);border-radius:15px;padding:10px}',
            '.fmolecule .fm-head,.fmolecule .fm-history{display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between}',
            '.fmolecule .fm-formula{font:700 22px/1.2 system-ui,sans-serif;letter-spacing:.02em}',
            '.fmolecule .fm-hint,.fmolecule .fm-head{font:500 13px/1.4 system-ui,sans-serif;letter-spacing:normal;color:#405c67}',
            '.fmolecule .fm-stage{position:relative;width:100%;touch-action:pinch-zoom;user-select:none;-webkit-user-select:none;cursor:grab;outline-offset:1px;border-radius:8px}',
            '.fmolecule .fm-stage:active{cursor:grabbing}',
            '.fmolecule .fm-scene{display:block;width:100%;height:auto;max-height:355px;overflow:visible}',
            '.fmolecule .fm-scene text{font-family:system-ui,sans-serif;pointer-events:none;letter-spacing:0}',
            '.fmolecule .fm-tools{display:grid;grid-template-columns:repeat(4,minmax(32px,1fr)) minmax(72px,1.7fr);gap:4px;margin:4px 0 6px}',
            '.fmolecule .fm-body{display:grid;gap:12px;padding:13px;',
            '  grid-template-columns:minmax(0,1fr);align-content:start}',
            '.fmolecule button,.fmolecule select,.fmolecule input{display:block;box-sizing:border-box;max-width:100%;height:auto;min-height:44px;',
            '  margin:0;padding:7px 9px;vertical-align:middle;background:#fff;color:#16464c;border:1px solid #98b8bf;',
            '  border-radius:9px;box-shadow:none;font:500 16px/1.25 system-ui,sans-serif;text-transform:none;letter-spacing:normal}',
            '.fmolecule label{display:grid;gap:5px;color:#183c44;font:650 14px/1.4 system-ui,sans-serif;text-align:left;margin:0}',
            '.fmolecule label input,.fmolecule label select{width:100%}',
            '.fmolecule button{font-weight:650;font-size:14px;cursor:pointer;padding:6px;text-align:center;white-space:normal}',
            '.fmolecule .fm-tools button:nth-child(-n+4){font-size:22px;line-height:1;padding:1px}',
            '.fmolecule .fm-tools.fm-measuring{grid-template-columns:repeat(4,minmax(0,1fr))}',
            '.fmolecule .fm-tools.fm-measuring button:nth-child(n+5){grid-column:span 2}',
            '.fmolecule button.fm-review-angle{color:#783700;background:#fff3dc;border-color:#bf7a24}',
            '.fmolecule .fm-selection .fm-review-angle{margin-top:5px}',
            '.fmolecule button:hover:enabled,.fmolecule button.fm-hot:enabled{background:#e3f5f2;border-color:#177970}',
            '.fmolecule .fm-atom[aria-pressed="true"]{color:#fff;background:#07645c;border-color:#064b46;box-shadow:inset 0 -3px 0 #053c38}',
            '.fmolecule :is(button,select,input,.fm-stage):focus-visible{outline:3px solid #b64b07;outline-offset:2px}',
            '.fmolecule :disabled{opacity:.62;cursor:default}',
            '.fmolecule .fm-atoms{display:grid;grid-template-columns:repeat(var(--cols),minmax(0,1fr));gap:5px;margin:7px 0}',
            '.fmolecule .fm-atom{display:flex;align-items:center;justify-content:center;gap:5px;padding:5px 3px}',
            '.fmolecule .fm-number{display:inline-grid;place-items:center;width:max(22px,1.2em);height:max(22px,1.2em);line-height:1;background:#e2efee;color:#183c44;border-radius:50%;font-weight:700}',
            '.fmolecule .fm-help{border-top:1px solid #d5e2e1;padding:0 12px;background:#f9fbfb;border-radius:0 0 16px 16px}',
            '.fmolecule .fm-help summary{cursor:pointer;padding:12px 0;color:#225961;font-size:14px;font-weight:600}',
            '.fmolecule .fm-help p{font:14px/1.5 system-ui,sans-serif;margin:0 0 12px;color:#314953}',
            '.fmolecule .fm-best{font-size:13px;padding:4px 11px;border-radius:22px;background:#fafffe}',
            '.fmolecule .fm-head{padding-left:5px}',
            '.fmolecule .fm-formula{margin-right:auto}',
            '.fmolecule .fm-positions{flex:1 0 100%;padding:9px 11px;background:#fff;color:#234954;border-radius:10px;font-size:14px}',
            '.fmolecule .fm-positions ul{margin:6px 0 0;padding-left:0;list-style:none}',
            '.fmolecule .fm-positions li{margin:5px 0}',
            '.fmolecule .fm-position{position:relative;width:100%;padding:7px 28px 7px 9px;text-align:left;font-weight:400;line-height:1.35}',
            '.fmolecule .fm-position[aria-pressed=true]{background:#e0f5f0;border-color:#09645d}',
            '.fmolecule .fm-position[aria-pressed=true]:after{content:"";position:absolute;right:10px;top:13px;width:10px;height:5px;border:solid currentColor;border-width:0 0 3px 3px;transform:rotate(-45deg)}',
            '.fmolecule .fm-position:disabled{opacity:1}',
            '.fmolecule .fm-body .fm-context,.fmolecule .fm-position-tools{display:flex;flex-wrap:wrap;align-items:center;gap:5px 10px}',
            '.fmolecule .fm-position-tools{flex:1 0 100%}',
            '.fmolecule .fm-measure{display:grid;gap:6px;scroll-margin-block:6px}',
            '.fmolecule .fm-lone-note{margin-top:-8px}',
            // A third tap must not move the other atoms under the next tap.
            '.fmolecule .fm-map-warning{position:absolute;inset:0;border-radius:inherit;background:#fff4e8;color:#873700;',
            '  display:flex;align-items:center;justify-content:center;padding:0 4px;font-size:inherit;line-height:1;font-weight:650;pointer-events:none}',
            '.fmolecule .fm-context span,.fmolecule .fm-position-tools span{flex:1 1 125px}',
            '.fmolecule .fm-stage-summary{min-height:24px;text-align:center;line-height:1.5;pointer-events:none}',
            '.fmolecule .fm-readout.fm-attention,.fmolecule .fm-attention{color:#873700;font-weight:650}',
            '.fmolecule .fm-position,.fmolecule .fm-atom{scroll-margin-block:6px}',
            '.fmolecule .fm-map[aria-expanded=true]{background:#d8f1ec;border-color:#177970}',
            // Native submissions can disable a whole fieldset, including
            // view buttons. Keep the text available even without a toggle.
            '.fmolecule .fm-map:disabled,.fmolecule .fm-map:enabled[aria-expanded=false]+.fm-positions{display:none}',
            '.fmolecule .fm-map[aria-expanded=false]~.fm-position-tools,.fmolecule .fm-map:disabled~.fm-position-tools{display:none}',
            '.fmolecule .fm-atom:disabled[aria-pressed=true]{opacity:1}',
            '.fmolecule .fm-atom[aria-pressed=true]:is(:hover,.fm-hot):enabled{background:#065852}',
            '.fmolecule .fm-readout{font:650 14px/1.45 system-ui,sans-serif;color:#145850}',
            '.fmolecule .fm-history{justify-content:flex-start;gap:5px}',
            '.fmolecule .fm-history button{flex:1 1 5em;padding:5px 3px;font-size:13px}',
            '.fmolecule .fm-error{font-weight:550;color:#962f10;background:#fff1e8;border-radius:7px;padding:7px}',
            '.fmolecule [aria-invalid=true]{border-color:#b63c18}',
            '.fmolecule [hidden]{display:none!important}',
            '@container (min-width:630px){.fmolecule .fm-layout{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr)}}',
            '@container (max-width:298px){.fmolecule .fm-atoms[data-size="5"]{grid-template-columns:repeat(3,minmax(0,1fr))}}',
            '@container (max-width:240px){.fmolecule .fm-atoms{grid-template-columns:repeat(2,minmax(0,1fr))}}',
            '@container (max-width:288px){.fmolecule .fm-tools{grid-template-columns:repeat(4,1fr)}.fmolecule .fm-tools button:last-child{grid-column:1/-1}}',
            '@media screen and (max-height:420px){.fmolecule .fm-scene{max-height:clamp(144px,100dvh - 64px,355px)}}',
            '@media (prefers-reduced-motion:reduce){.fmolecule button{transition:none}}',
            '@media (forced-colors:active){.fmolecule .fm-atom[aria-pressed=true]{position:relative}',
            '.fmolecule .fm-atom[aria-pressed=true]:after{content:"";position:absolute;inset:auto 5px 3px;border-bottom:3px solid currentColor}}'
        ].join('\n');
    }

    const colours={
        C:['#97a7b8','#394a60','#172332','white'],H:['#fff','#eef4f7','#a3bcc9','#163143'],
        N:['#a5d5ff','#2a65ae','#153468','white'],O:['#ffa592','#c43b40','#781e32','white'],
        F:['#bdfee1','#66d3af','#188775','#123c36'],Cl:['#cbf4a5','#8ed36d','#3a814b','#153c24'],
        S:['#fff3b0','#f5c95e','#bd7125','#4a3212'],P:['#ffe5ae','#ffac64','#bc542b','#522407'],
        Xe:['#ded7ff','#7863c0','#473686','white']
    };
    const rad=Math.PI/180;
    const wrap=n=>(n%360+360)%360;
    // verSHion chemistry/vsepr.rs: view_matrix and project_rotated. Keep the
    // molecule in model space. Only project after both rotations.
    function projection(turn,tilt) {
        const s=Math.sin(turn*rad),c=Math.cos(turn*rad),v=Math.sin(tilt*rad),u=Math.cos(tilt*rad);
        return ([x,y,z],length=99)=>{
            const depth=z*c-x*s;
            return {x:194+length*(x*c+z*s),y:150-length*(y*u-depth*v),z:y*v+depth*u};
        };
    }
    // Directions describe the projected atom center, never the offset
    // number badge. Positive depth is nearer to the viewer in this scene.
    function positionText(p) {
        const dx=p.x-194,dy=p.y-150,depth=Math.abs(p.z);
        let where='Aligned with the center';
        if (Math.hypot(dx,dy)>=9) {
            const side=dx<0?'left':'right';
            if (Math.abs(dx)<.35*Math.abs(dy)) where=dy<0?'Above':'Below';
            else if (Math.abs(dy)<.35*Math.abs(dx)) where=dx<0?'Left':'Right';
            else where=(dy<0?'Upper ':'Lower ')+side;
        }
        const distance=depth<.08 ? 'at about the same depth' :
            (depth<.35?'slightly ':depth>.8?'well ':'')+(p.z>0?'in front':'behind');
        return where+', '+distance+'.';
    }
    function angle(model,a,b) {
        const u=model.atoms[a].pos,v=model.atoms[b].pos;
        const cos=u.reduce((sum,n,i)=>sum+n*v[i],0)/(Math.hypot(...u)*Math.hypot(...v));
        return Math.round(10*Math.acos(Math.max(-1,Math.min(1,cos)))/rad)/10;
    }

    // The preset camera frames the original illustration. Larger numbered
    // targets can hide a pair of electrons at that angle. Keep the preset
    // when it's clear, otherwise make a small rotation of the entire model.
    function clearance(model,turn,tilt) {
        const project=projection(turn,tilt);
        const points=model.atoms.map(({pos,sym},i)=>{
            const p=project(pos);
            return {...p,r:i?(sym==='H'?23:26)+p.z*2:32};
        });
        for (const v of model.lone) points.push({...project(v,79),r:21});
        let gap=Infinity;
        points.forEach((p,i)=>{
            for (let k=0;k<i;k++) {
                const q=points[k];
                gap=Math.min(gap,Math.hypot(p.x-q.x,p.y-q.y)-p.r-q.r);
            }
        });
        return gap;
    }
    function openingView(model) {
        const [turn,tilt]=model.open;
        if (clearance(model,turn,tilt)>=6) return model.open;
        for (let d=5;d<=80;d+=5) {
            let best=6, view;
            for (let i=-d;i<=d;i+=5) {
                const a=wrap(turn+i);
                for (const b of [tilt+d-Math.abs(i),tilt-d+Math.abs(i)]) {
                    if (Math.abs(b)>90) continue;
                    const gap=clearance(model,a,b);
                    if (gap>=best+.01) {
                        best=gap;
                        view=[a,b];
                    }
                }
            }
            if (view) return view;
        }
        return bestView(model);
    }
    function bestView(model) {
        let best=-Infinity, view=model.open;
        for (let turn=0;turn<180;turn+=10) {
            for (let tilt=-80;tilt<=80;tilt+=10) {
                const gap=clearance(model,turn,tilt);
                if (gap>best+.01) {
                    best=gap;
                    view=[turn,tilt];
                }
            }
        }
        return view;
    }

    function scene(stage,model,uid) {
        const svg=graphic(stage,'svg',{class:'fm-scene',viewBox:'0 0 388 300','aria-hidden':true,focusable:'false'});
        const defs=graphic(svg,'defs',{});
        const fill=name=>'url(#'+uid+'-'+name+')';
        for (const sym of new Set(model.atoms.map(a=>a.sym))) {
            const coloursForAtom=colours[sym]||colours.S;
            const grad=graphic(defs,'radialGradient',{id:uid+'-'+sym,cx:'.32',cy:'.26',r:'.79'});
            [0,.55,1].forEach((offset,i)=>graphic(grad,'stop',{offset,'stop-color':coloursForAtom[i]}));
        }
        const layer=graphic(svg,'g',{});
        const circle=(parent,x,y,r,fill,stroke,width,attrs={})=>
            graphic(parent,'circle',{cx:x,cy:y,r,fill,stroke,'stroke-width':width,...attrs});
        const glyph=(parent,x,y,size,fill,str)=>graphic(parent,'text',{
            x,y:y+size*.35,'font-size':size,'font-weight':700,'text-anchor':'middle',fill
        },str);
        const cloudAngle=p=>Math.atan2(p.y-150,p.x-194);
        const rx=21,ry=15,cloudStroke=1.3;
        let atoms=[],labels=[],clouds=[];
        function draw(turn,tilt,chosen,hover) {
            layer.replaceChildren();
            const project=projection(turn,tilt);
            atoms=model.atoms.map((atom,i)=>{
                const p=project(atom.pos);
                return {...p,i,sym:atom.sym,r:i?(atom.sym==='H'?23:26)+p.z*2:32};
            }).sort((a,b)=>a.z-b.z);
            labels=[];
            // The rear bonds sit behind the hub. The near ones leave the near
            // face. Separate broad and narrow strokes give each rod a lit rim.
            function rod(atom) {
                const {x,y,z,i}=atom;
                const dx=x-194,dy=y-150,d=Math.hypot(dx,dy);
                if (d<26) return;
                const base=z>0 ? 25 : 11;
                const selected=chosen.includes(i);
                const stroke=selected?'#097064':z>0?'#526d7a':'#899da9';
                const attrs={x1:194+dx*base/d,y1:150+dy*base/d,x2:x,y2:y,'stroke-linecap':'round'};
                graphic(layer,'line',{...attrs,stroke,'stroke-width':14+z*2});
                graphic(layer,'line',{...attrs,stroke:selected?'#63c6b2':'#cbdbe1','stroke-width':6+z,
                    transform:'translate(-.8,-1.4)'});
            }
            function ball({x,y,z,r,i,sym}) {
                const selected=chosen.includes(i);
                const g=graphic(layer,'g',i?{'data-atom':i}: {class:'fm-center'});
                if (selected || hover && hover===i) {
                    circle(g,x,y,r+5,'none','#fff',8);
                    circle(g,x,y,r+5,'none',selected?'#07645c':'#a34b16',4);
                }
                circle(g,x,y,r,fill(sym),'#36505e',1.4);
                circle(g,x-r*.34,y-r*.50,r*.16,'#fff','none',0,{opacity:'.33'});
                glyph(g,x,y,i?21:24,(colours[sym]||colours.S)[3],sym);
            }
            function lone(p) {
                const a=cloudAngle(p)*180/Math.PI;
                const g=graphic(layer,'g',{class:'fm-lone',transform:'translate('+p.x+','+p.y+') rotate('+a+')'});
                graphic(g,'ellipse',{cx:0,cy:0,rx,ry,fill:'#ece9f8','fill-opacity':.92,stroke:'#8172ae','stroke-width':cloudStroke});
                for (const y of [-6,6]) circle(g,3,y,4.6,'#583a91','#fff',1);
            }
            // A cloud projected over an atom would hide its symbol. Keep
            // the original direction and offer a better camera angle instead.
            clouds=[];
            for (const v of model.lone) {
                const p=project(v,79), distance=q=>Math.hypot(p.x-q.x,p.y-q.y);
                if (atoms.some(a=>distance(a)<a.r+14) || clouds.some(q=>distance(q)<34)) continue;
                clouds.push(p);
            }
            for (const a of atoms) if (a.i) rod(a);
            for (const p of clouds) if (p.z<0) lone(p);
            for (const a of atoms) ball(a);
            for (const p of clouds) if (p.z>=0) lone(p);
            // Draw the closest marker first when searching for label space.
            // Hidden atoms are always reachable from the numbered buttons.
            for (const atom of atoms.slice().reverse()) {
                const {i,x,y,r}=atom;
                if (!i || atoms.some(a=>a.z>atom.z && Math.hypot(x-a.x,y-a.y)<a.r*.86)) continue;
                const direction=Math.atan2(y-150,x-194);
                let pos;
                for (const offset of [0,.56,-.56,1.12,-1.12,1.68,-1.68,2.24,-2.24,Math.PI]) {
                    const a=direction+offset;
                    const p={x:x+(r+5)*Math.cos(a),y:y+(r+5)*Math.sin(a),i,r:14};
                    if (labels.some(q=>Math.hypot(q.x-p.x,q.y-p.y)<30) ||
                        clouds.some(q=>Math.hypot(q.x-p.x,q.y-p.y)<36) ||
                        atoms.some(b=>b!==atom && Math.hypot(b.x-p.x,b.y-p.y)<b.r+8)) continue;
                    pos=p;
                    break;
                }
                if (!pos) continue;
                labels.push(pos);
                const selected=chosen.includes(i);
                const g=graphic(layer,'g',{'data-badge':i});
                circle(g,pos.x,pos.y,14,selected?'#07645c':'#fff',selected?'#fff':'#426878',1.8);
                glyph(g,pos.x,pos.y,17,selected?'#fff':'#123842',i);
            }
            const overlap=clouds.length<model.lone.length ? 'Some features overlap in this view. Try Best view.' :
                atoms.some((a,i)=>atoms.slice(i+1).some(b=>Math.hypot(a.x-b.x,a.y-b.y)<a.r+b.r-6)) ?
                'Atoms overlap in this view. Try Best view.' : '';
            return {atoms,clouds,overlap};
        }
        function hit(event) {
            const point=svg.createSVGPoint(),matrix=svg.getScreenCTM();
            if (!matrix || !matrix.a) return 0;
            // Firefox may omit CSS zoom from the screen transform. Fit this
            // centered viewBox to its painted bounds for an unrotated scene.
            if (matrix.a>0 && matrix.a===matrix.d && !matrix.b && !matrix.c && svg.currentCSSZoom!==1) {
                const rect=svg.getBoundingClientRect(),box=svg.viewBox.baseVal;
                const scale=Math.min(rect.width/box.width,rect.height/box.height);
                if (!scale) return 0;
                matrix.a=matrix.d=scale;
                matrix.e=rect.left+(rect.width-box.width*scale)/2;
                matrix.f=rect.top+(rect.height-box.height*scale)/2;
            }
            point.x=event.clientX;
            point.y=event.clientY;
            const at=point.matrixTransform(matrix.inverse());
            const distance=a=>Math.hypot(at.x-a.x,at.y-a.y);
            for (const a of labels) if (distance(a)<=a.r) return a.i;
            // Check visible lone pairs in paint order before expanding
            // the touch targets into empty space.
            let rearCloud=false;
            for (const p of clouds) {
                const a=cloudAngle(p), c=Math.cos(a), s=Math.sin(a), x=at.x-p.x, y=at.y-p.y;
                if (Math.hypot((x*c+y*s)/(rx+cloudStroke/2),(y*c-x*s)/(ry+cloudStroke/2))>1) continue;
                if (p.z>=0) return 0;
                rearCloud=true;
            }
            for (let i=atoms.length-1;i>=0;i--) if (distance(atoms[i])<=atoms[i].r) return atoms[i].i;
            if (rearCloud) return 0;
            // Only expand numbered atoms. A hidden sphere can share the
            // same screen center as the one in front of it.
            const near=atoms.filter(a=>labels.some(b=>b.i===a.i) && distance(a)<=21/Math.abs(matrix.a));
            return near.sort((a,b)=>distance(a)-distance(b))[0]?.i||0;
        }
        return {draw,hit};
    }

    function mount(host,config,input) {
        if (!host || !valid(config)) throw Error('Invalid molecular model or question');
        views.get(host)?.view.destroy();
        if (config.explore) input=null;
        const doc=host.ownerDocument, uid='fm-'+(++serial);
        const {model,checks,explore,target}=config;
        const measure=checks.includes('angle'), pick=checks.includes('pair'), choose=measure || pick || explore;
        const locked=()=>!explore && (globalThis.FigureLocks?.locked(input) ??
            (!input || !input.isConnected || input.readOnly || input.matches(':disabled') ||
                !!input.closest('[data-readonly-question]')));
        styles(doc);
        const fallback=Array.from(host.childNodes);
        const root=el(host,'div','fmolecule');
        const layout=el(root,'div','fm-layout');
        const left=el(layout,'div','fm-view');
        const head=el(left,'div','fm-head');
        el(head,'span','fm-formula',model.name.replace(/[0-9]/g,n=>'₀₁₂₃₄₅₆₇₈₉'[n]));
        const best=el(head,'button','fm-best','Best view');
        best.title='Rotate to separate overlapping atoms';
        best.onclick=()=>rotate(...bestView(model));
        const mapButton=el(head,'button','fm-best fm-map','Positions');
        mapButton.setAttribute('aria-label','Atom positions');
        mapButton.setAttribute('aria-expanded','false');
        const map=el(head,'div','fm-positions');
        map.id=uid+'-positions';
        map.setAttribute('role','region');
        map.setAttribute('aria-label','Current model positions');
        mapButton.setAttribute('aria-controls',map.id);
        let fromAngle=false;
        const mapWarning=doc.createElement('small');
        mapWarning.className='fm-map-warning';
        mapWarning.setAttribute('aria-hidden','true');
        const expand=(open,returnToAngle=false)=>{
            mapButton.setAttribute('aria-expanded',String(open));
            fromAngle=returnToAngle;
            mapWarning.remove();
        };
        mapButton.onclick=()=>expand(mapButton.getAttribute('aria-expanded')!=='true');
        const center=model.atoms[0].sym;
        el(map,'div','','Each numbered atom is bonded to '+center+'. Directions and depth are relative to this central atom.');
        const locations=el(map,'ul');
        const positionButtons=[];
        const locationsByAtom=model.atoms.map(({sym},i)=>{
            if (!i) return;
            const row=el(locations,'li');
            const b=el(row,'button','fm-position');
            positionButtons.push(b);
            el(b,'strong','','Atom '+i+' ('+sym+') ');
            const text=el(b,'span');
            text.id=uid+'-position-'+i;
            return text;
        });
        // The position list is a second way to operate the same atom choices.
        // Keep the measured result outside the descriptions of the projected view.
        const positionTools=el(head,'div','fm-position-tools');
        const mapSelection=el(positionTools,'span','fm-readout');
        mapSelection.setAttribute('aria-hidden','true');
        const stage=el(left,'div','fm-stage');
        stage.tabIndex=0;
        stage.setAttribute('role','group');
        stage.setAttribute('aria-label','Rotate model of '+model.name);
        const shortcuts=model.atoms.slice(1).map((_,i)=>i+1);
        stage.setAttribute('aria-keyshortcuts','ArrowLeft ArrowRight ArrowUp ArrowDown Home '+shortcuts.join(' '));
        stage.setAttribute('aria-describedby',uid+'-help');
        const drawing=scene(stage,model,uid);
        const stageSummary=el(stage,'div','fm-readout fm-stage-summary');
        stageSummary.setAttribute('aria-hidden','true');
        const tools=el(left,'div','fm-tools');
        const opening=openingView(model);
        let [turn,tilt]=opening;
        let raw=input?.value||'', slots=parse(raw,config), draft=null;
        // Remember the two atoms the learner entered the value for. This
        // is local editing context, never a comparison with the model's key.
        function measuredPair() {
            if (!measure || slots?.[5]==null || slots[3]==null || slots[4]==null) return null;
            return [slots[3],slots[4]].sort((a,b)=>a-b).join(' and ');
        }
        let enteredFor=measuredPair();
        let drag, hover=0, inspect=0, disposed=false, publishing=false, typing=false;
        let back=[],forward=[];
        const on=(parent,name,handler)=>{
            const b=el(parent,'button','',name);
            b.onclick=handler;
            return b;
        };
        for (const [label,icon,dx,dy] of [['Turn left','←',-15,0],['Turn right','→',15,0],
            ['Tilt up','↑',0,15],['Tilt down','↓',0,-15]]) {
            const b=on(tools,icon,()=>rotate(turn+dx,tilt+dy));
            b.setAttribute('aria-label',label);
            b.title=label;
        }
        on(tools,'Reset view',()=>rotate(...opening));
        const help=el(left,'div','fm-hint','Drag or use arrows to rotate. Home resets. Press a number to '+
            (choose?'select.':'highlight.'));
        const legend=el(help,'span');
        help.id=uid+'-help';
        const overlap=el(help,'div','fm-readout');
        const body=el(layout,'div','fm-body');
        const atomBlock=el(body,'div','fm-selection');
        el(atomBlock,'strong','',pick?'Find a '+target+'° bond angle':choose?'Choose two outer atoms':'Inspect an outer atom');
        el(atomBlock,'div','fm-hint',choose?'Tap the model or use the numbers. Select again to remove.':'Choose a number to highlight it on the model.');
        const row=el(atomBlock,'div','fm-atoms');
        const count=model.atoms.length-1;
        row.dataset.size=String(count);
        row.style.setProperty('--cols',count===6?3:count);
        const buttons=model.atoms.slice(1).map(({sym},j)=>{
            const i=j+1;
            const b=el(row,'button');
            b.className='fm-atom';
            b.dataset.atom=String(i);
            b.setAttribute('aria-label','Select atom '+i);
            b.setAttribute('aria-describedby',uid+'-symbol-'+i+' '+locationsByAtom[i].id);
            el(b,'span','fm-number',String(i));
            el(b,'span','',sym).id=uid+'-symbol-'+i;
            b.onpointerenter=()=>highlight(i);
            b.onpointerleave=()=>highlight(0);
            b.onfocus=()=>highlight(i);
            b.onblur=()=>highlight(0);
            return b;
        });
        const readout=el(atomBlock,'div','fm-readout');
        readout.setAttribute('role','status');
        const fields=[];
        function control(name,index,options) {
            const label=el(body,'label','',name);
            const field=el(label,options?'select':'input','');
            field.setAttribute('aria-label',name);
            fields[index]=field;
            if (options) {
                el(field,'option','','Choose…').value='';
                options.forEach((v,i)=>el(field,'option','',v).value=String(i+(index===2?0:1)));
                field.onchange=()=>set(index,field.value);
            } else {
                field.type='text';
                field.inputMode='decimal';
                field.autocomplete='off';
                field.oninput=()=>set(index,field.value);
                field.onblur=()=>{typing=false;};
            }
        }
        for (const key of checks) {
            if (key==='shape') control('Molecular shape',0,shapes);
            if (key==='geometry') control('Electron geometry',1,geometries);
            if (key==='lone') {
                control('Lone pairs on the central atom',2,['0','1','2','3','4']);
                const note=el(body,'div','fm-hint fm-lone-note','Dots can be hidden by the view or left out of the model.');
                note.id=uid+'-lone-note';
                fields[2].setAttribute('aria-describedby',note.id);
            }
            if (key==='angle') control('Angle in degrees',5);
        }
        function jump(target) {
            target.focus({preventScroll:true});
            target.scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});
        }
        let context, chooseAtoms, toAngle, measureBox, angleEntry, recheck, keep;
        function keepAngleVisible() {
            // Focus can reach the last visible line of the phone, leaving the
            // pair or validation message just below the virtual keyboard.
            const field=fields[5];
            if (doc.activeElement!==field) return;
            doc.defaultView.requestAnimationFrame(()=>{
                if (disposed || doc.activeElement!==field) return;
                const viewport=doc.defaultView.visualViewport?.height || doc.defaultView.innerHeight;
                const fits=measureBox.getBoundingClientRect().height+12<=viewport;
                (fits?measureBox:field).scrollIntoView({block:fits?'nearest':'center',inline:'nearest',behavior:'instant'});
            });
        }
        if (measure) {
            const angleField=fields[5];
            angleField.onfocus=keepAngleVisible;
            measureBox=el(body,'div','fm-measure');
            const label=angleField.parentElement;
            label.before(measureBox);
            measureBox.append(label);
            const line=el(measureBox,'div','fm-context');
            context=el(line,'span','fm-hint');
            context.id=uid+'-context';
            chooseAtoms=on(line,'Choose atoms',()=>{
                expand(true,true);
                const next=positionButtons.find(b=>b.getAttribute('aria-pressed')==='false');
                jump(selected().length===2?positionButtons[0]:next);
            });
            const editAngle=()=>{
                if (disposed || !canWrite() || angleField.disabled) return;
                expand(false);
                jump(angleField);
            };
            toAngle=on(positionTools,'Go to angle',editAngle);
            tools.classList.add('fm-measuring');
            angleEntry=on(tools,'Angle entry',editAngle);
            recheck=on(atomBlock,'Review angle',editAngle);
            recheck.classList.add('fm-review-angle');
            angleField.id=uid+'-degrees';
            for (const control of [toAngle,recheck,angleEntry]) {
                control.setAttribute('aria-controls',angleField.id);
                control.setAttribute('aria-describedby',context.id);
            }
            keep=on(line,'Keep this value',()=>{
                if (!canWrite() || !measuredPair()) return;
                enteredFor=measuredPair();
                refresh();
                jump(angleField);
            });
        }
        // The two rows support the same keyboard choices and no extra tab stop
        // is exposed until the learner opens the position list.
        for (const group of [positionButtons,buttons]) group.forEach((b,index)=>{
            b.onclick=()=>toggle(index+1,group===positionButtons);
            if (group===positionButtons) b.onblur=()=>mapWarning.remove();
            b.onkeydown=event=>{
                if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
                if (event.key==='Enter' && event.repeat) event.preventDefault();
                const step={ArrowLeft:-1,ArrowUp:-1,ArrowRight:1,ArrowDown:1}[event.key];
                if (!step) return;
                event.preventDefault();
                event.stopPropagation();
                jump(group[(index+step+group.length)%group.length]);
            };
        });
        function leavePositions(event) {
            if (event.key!=='Escape' || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            event.stopPropagation();
            const target=fromAngle && !fields[5].disabled?fields[5]:mapButton;
            expand(false);
            jump(target);
        }
        map.onkeydown=positionTools.onkeydown=leavePositions;
        const warning=el(body,'div','fm-error');
        warning.setAttribute('role','status');
        warning.id=uid+'-warning';
        if (measureBox) context.parentElement.before(warning);
        const notice=el(body,'div','fm-hint');
        notice.setAttribute('role','status');
        let undo,redo,clear;
        if (!explore) {
            const actions=el(body,'div','fm-history');
            undo=on(actions,'Undo answer',()=>move(back,forward));
            redo=on(actions,'Redo answer',()=>move(forward,back));
            clear=on(actions,'Clear answer',()=>commit('',null,false));
        }
        // Keep the real form control in place: the LMS can annotate the
        // paragraph beside it with score and feedback after this mounts.
        // Only fold a pristine native field and its own static label.
        let details, reveal, restoreLabel;
        if (fallback.length) {
            details=el(root,'details','fm-help');
            const p=host.nextElementSibling;
            const native=p && p.tagName==='P' && input && input.parentNode===p &&
                input.id==='qn'+config.qn && /^figuremolecule_[a-f0-9]+$/.test(host.id) &&
                !input.hidden && p.children.length===1 && input.type==='text' &&
                p.textContent.trim()==='Molecule response';
            const summary=el(details,'summary','',native?'Enter a text response':'Text response guide');
            details.append(...fallback);
            if (native) {
                summary.setAttribute('aria-controls',input.id);
                const labels=[];
                for (const child of Array.from(p.childNodes)) {
                    if (child.nodeType!==3 || !child.textContent.trim()) continue;
                    const span=doc.createElement('span');
                    child.before(span);
                    span.append(child);
                    labels.push(span);
                }
                reveal=()=>{
                    const hide=!details.open && !!slots && doc.activeElement!==input;
                    for (const node of [...labels,input]) node.hidden=hide;
                };
                details.ontoggle=reveal;
                restoreLabel=()=>{
                    details.ontoggle=null;
                    input.hidden=false;
                    for (const node of labels) node.replaceWith(...node.childNodes);
                };
            }
        }
        const selected=()=>choose?(slots?.slice(3,5).filter(v=>v!=null) || []):inspect?[inspect]:[];
        // Only plain, non-live text is updated. Keep it stable through a
        // drag and when selecting, editing or focusing a numbered button.
        let frame,describedTurn,describedTilt;
        const displayedPairs=[];
        function describe() {
            if (disposed || !frame || drag || turn===describedTurn && tilt===describedTilt) return;
            describedTurn=turn;
            describedTilt=tilt;
            for (const p of frame.atoms) if (p.i) announce(locationsByAtom[p.i],positionText(p));
            // Use exactly the dots drawn by this view, including occlusion.
            while (displayedPairs.length>frame.clouds.length) displayedPairs.pop().remove();
            frame.clouds.forEach((p,i)=>{
                if (!displayedPairs[i]) displayedPairs.push(el(locations,'li','fm-pair'));
                announce(displayedPairs[i],'Lone pair. '+positionText(p));
            });
            announce(legend,frame.clouds.length?' Purple dots show lone pairs.':'');
            announce(overlap,frame.overlap);
        }
        function paint() {
            if (disposed) return;
            frame=drawing.draw(turn,tilt,selected(),hover);
            describe();
        }
        function release() {
            drag=null;
            describe();
        }
        function rotate(a,b) {
            if (disposed) return;
            turn=wrap(a);
            tilt=Math.max(-90,Math.min(90,b));
            paint();
        }
        function highlight(i) {
            if (i===hover) return;
            hover=i;
            buttons.forEach((b,j)=>b.classList.toggle('fm-hot',j+1===hover));
            paint();
        }
        function announce(node,text) {
            if (node.textContent!==text) node.textContent=text;
            node.hidden=!text;
        }
        function refresh() {
            if (disposed) return;
            mapWarning.remove();
            const lock=locked(), invalid=!slots;
            if (invalid && details) details.open=true;
            reveal?.();
            const pair=selected();
            for (const group of [buttons,positionButtons]) group.forEach((b,i)=>{
                b.disabled=!!choose && (lock || invalid);
                b.setAttribute('aria-pressed',String(pair.includes(i+1)));
            });
            let text='Center '+center;
            if (pair.length===1) text='Atom '+pair[0]+' · '+model.atoms[pair[0]].sym+' bonded to '+center;
            if (pair.length===2) {
                text='Atoms '+pair.join(' and ')+' · '+model.atoms[pair[0]].sym+'–'+center+'–'+model.atoms[pair[1]].sym;
                if (explore) text+=' · '+angle(model,...pair)+'°';
            }
            const summary=pair.length===2 ? 'Atoms '+pair.join(' and ')+(explore?' · '+angle(model,...pair)+'°':'')
                : pair.length ? 'Atom '+pair[0]+(choose && !lock?' · One more':'')
                : !choose?'Inspect an outer atom':lock?'No atoms selected':'Choose two outer atoms';
            const current=measuredPair();
            const review=!lock && current && enteredFor && current!==enteredFor;
            const previous=review?raw.split(',')[5].trim()+'°':'';
            announce(stageSummary,summary);
            announce(mapSelection,review?summary+' · Review '+previous:summary);
            if (choose && pair.length===1 && !lock) text+='. Choose one more atom.';
            if (review) text+='. You entered '+previous+' for atoms '+enteredFor+'.';
            announce(readout,text);
            for (const node of [readout,stageSummary]) node.classList.remove('fm-attention');
            fields.forEach((f,i)=>{
                const value=i===5 ? draft??(slots?.[i]!=null ? raw.split(',')[i].trim() : '') :
                    slots?.[i]==null ? '' : String(slots[i]);
                if (f.value!==value) f.value=value;
                f.disabled=lock || invalid;
            });
            if (measure) {
                const f=fields[5];
                f.setAttribute('aria-invalid',String(draft!==null));
                const missing=pair.length<2 && !!f.value;
                const message=pair.length===2 ? 'Atoms '+pair.join(' and ')+' at '+center+'.'
                    : pair.length ? 'Atom '+pair[0]+(lock?' only.':'. Choose one more atom.')
                    : lock?'No atoms selected.':'Choose two outer atoms.';
                const prompt=review?' You entered '+previous+' for atoms '+enteredFor+'. Keep it or change it.':'';
                announce(context,invalid?'':(missing?'Incomplete. ':'')+message+prompt);
                context.classList.toggle('fm-attention',!!(missing || review));
                angleEntry.disabled=lock || invalid;
                angleEntry.classList.toggle('fm-review-angle',!!review);
                announce(angleEntry,review?'Review '+previous:'Angle entry');
                recheck.hidden=keep.hidden=!review;
                if (review) announce(keep,'Keep '+previous);
                chooseAtoms.hidden=toAngle.hidden=lock || invalid;
                f.setAttribute('aria-describedby',context.id+(draft!==null?' '+warning.id:''));
            }
            const hadWarning=!warning.hidden;
            announce(warning,invalid?'This saved answer could not be read. Correct the text response or clear the answer to start again.':
                draft!==null?'Angle not saved. Use 0 to 180 with up to three decimal places.':'');
            if (measure && !hadWarning && !warning.hidden) keepAngleVisible();
            announce(notice,lock?'Answer locked. You can still inspect the model.':'');
            if (!explore) {
                const focus=doc.activeElement;
                undo.disabled=lock || !back.length;
                redo.disabled=lock || !forward.length;
                clear.disabled=lock || !raw && draft===null;
                if (!lock && [undo,redo,clear].includes(focus) && focus.disabled) {
                    const next=focus===undo?redo:undo;
                    (next.disabled?stage:next).focus({preventScroll:true});
                }
            }
            paint();
        }

        const snapshot=()=>({raw,draft,enteredFor});
        function sync(force=false) {
            if (disposed || publishing || !input || !force && raw===input.value) return;
            raw=input.value;
            slots=parse(raw,config);
            enteredFor=measuredPair();
            draft=null;
            typing=false;
            back=[];
            forward=[];
            drag=null;
            refresh();
        }
        // Re-read the field on each gesture too. Browsers and LMS recovery
        // can replace its value without sending an input event.
        function canWrite() {
            if (disposed) return false;
            if (input && input.value!==raw) {
                sync();
                return false;
            }
            if (!locked()) return true;
            refresh();
            return false;
        }
        function publish(next) {
            raw=next.raw;
            draft=next.draft;
            slots=parse(raw,config);
            enteredFor=slots?.[5]==null?null:next.enteredFor??measuredPair();
            refresh();
            if (!input || raw===input.value || explore) return;
            publishing=true;
            try {
                input.value=raw;
                for (const type of ['input','change']) {
                    input.dispatchEvent(new Event(type,{bubbles:true}));
                    if (disposed || input.value!==raw) break;
                }
            } finally {
                publishing=false;
                sync();
            }
        }
        function commit(text,incomplete,group) {
            if (!canWrite() || text===raw && incomplete===draft) return;
            if (!(typing && group)) {
                back.push(snapshot());
                if (back.length>48) back.shift();
            }
            typing=group;
            forward=[];
            // Grouped edits are typed angles. Other controls keep the
            // association through deselection and replacement of either atom.
            publish({raw:text,draft:incomplete,enteredFor:group?null:enteredFor});
        }
        function move(from,to) {
            if (!canWrite() || !from.length) return;
            typing=false;
            to.push(snapshot());
            publish(from.pop());
        }
        function update(index,value,incomplete,group) {
            const tokens=raw.trim()?raw.split(',').map(s=>s.trim()):Array(6).fill('-');
            tokens[index]=value||'-';
            const text=tokens.every(v=>v==='-')?'':tokens.join(',');
            if (parse(text,config)) commit(text,incomplete,group);
            else refresh();
        }
        function set(index,value) {
            if (!canWrite() || !slots) return;
            if (index!==5) update(index,value,draft,false);
            else {
                const valid=!value || degrees(value);
                update(index,valid?value:'',valid?null:value,true);
            }
        }
        function toggle(i,fromPositions=false) {
            if (disposed) return;
            if (!choose) {
                inspect=inspect===i?0:i;
                refresh();
                return;
            }
            if (!canWrite() || !slots) return;
            if (slots[3]===i || slots[4]===i) update(slots[3]===i?3:4,'',draft,false);
            else if (slots[3]===null || slots[4]===null) update(slots[3]===null?3:4,String(i),draft,false);
            else {
                const pair=selected();
                announce(readout,'Atoms '+pair.join(' and ')+' selected. Remove one before choosing another.');
                const prompt='Remove '+pair.join(' or ')+' first.';
                announce(stageSummary,prompt);
                if (fromPositions) {
                    const button=positionButtons[i-1];
                    mapWarning.textContent=prompt;
                    button.append(mapWarning);
                    button.scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});
                }
                for (const node of [readout,stageSummary]) node.classList.add('fm-attention');
            }
        }

        stage.onkeydown=event=>{
            const key=event.key;
            if (event.altKey || event.ctrlKey || event.metaKey || disposed) return;
            const step=event.shiftKey?30:10;
            if (key==='Home') rotate(...opening);
            else if (key==='ArrowRight') rotate(turn+step,tilt);
            else if (key==='ArrowLeft') rotate(turn-step,tilt);
            else if (key==='ArrowUp') rotate(turn,tilt+step);
            else if (key==='ArrowDown') rotate(turn,tilt-step);
            else if (/^[1-6]$/.test(key) && +key<model.atoms.length) {
                if (!event.repeat) toggle(+key);
            } else if (key==='Escape' && drag) {
                rotate(drag.turn,drag.tilt);
                release();
            } else return;
            event.preventDefault();
        };
        stage.onpointerdown=event=>{
            if (event.pointerType==='touch' && !event.isPrimary) {
                release(); // Allow a two-finger zoom without recording a tap.
                return;
            }
            if (disposed || event.button!==0 || event.isPrimary===false || drag) return;
            sync();
            stage.setPointerCapture(event.pointerId);
            drag={id:event.pointerId,x:event.clientX,y:event.clientY,turn,tilt,
                atom:drawing.hit(event),mayPick:!choose || !locked(),moved:false};
        };
        stage.onpointermove=event=>{
            if (!drag) {
                if (event.pointerType==='mouse') highlight(drawing.hit(event));
                return;
            }
            if (drag.id!==event.pointerId) return;
            const dx=event.clientX-drag.x,dy=event.clientY-drag.y;
            if (!drag.moved && Math.hypot(dx,dy)<6) return;
            drag.moved=true;
            highlight(0);
            const factor=240/Math.max(220,Math.min(500,stage.getBoundingClientRect().width));
            rotate(drag.turn+dx*factor,drag.tilt-dy*factor);
        };
        stage.onpointerup=event=>{
            if (!drag || drag.id!==event.pointerId) return;
            stage.onpointermove(event);
            const g=drag;
            release();
            if (!g.moved && g.mayPick && g.atom && drawing.hit(event)===g.atom) toggle(g.atom);
        };
        stage.onpointercancel=stage.onlostpointercapture=event=>{
            if (drag?.id===event.pointerId) release();
        };
        stage.onpointerleave=()=>highlight(0);
        const syncInput=()=>sync();
        const resetInput=()=>sync(true);
        const form=input?.form;
        const formReset=event=>{
            queueMicrotask(()=>{if (!event.defaultPrevented) resetInput();});
        };
        const lockChanged=()=>{
            if (locked()) drag=null;
            sync();
            refresh();
        };
        let stop;
        if (input) {
            for (const name of ['input','change']) input.addEventListener(name,syncInput);
            input.addEventListener('stemstudio:trialreset',resetInput);
            form?.addEventListener('reset',formReset);
            stop=globalThis.FigureLocks?.watch(input,lockChanged);
            if (!stop) {
                let previous=locked();
                const observer=new MutationObserver(()=>{
                    const next=locked();
                    if (next!==previous) {
                        previous=next;
                        lockChanged();
                    }
                });
                observer.observe(doc,{subtree:true,childList:true,attributes:true,
                    attributeFilter:['disabled','readonly','data-readonly-question']});
                stop=()=>observer.disconnect();
            }
        }
        const view={
            reset() {
                if (disposed) return;
                drag=null;
                inspect=0;
                highlight(0);
                rotate(...opening);
                if (canWrite()) {
                    back=[];
                    forward=[];
                    typing=false;
                    publish({raw:'',draft:null});
                }
            },
            destroy() {
                if (disposed) return;
                disposed=true;
                drag=null;
                stop?.();
                restoreLabel?.();
                form?.removeEventListener('reset',formReset);
                if (input) {
                    for (const name of ['input','change']) input.removeEventListener(name,syncInput);
                    input.removeEventListener('stemstudio:trialreset',resetInput);
                }
                if (root.parentNode===host) root.replaceWith(...fallback);
                views.delete(host);
            }
        };
        refresh();
        views.set(host,{view,input,root,key:JSON.stringify(config)});
        return view;
    }
    function start(config) {
        const host=document.getElementById(config.id);
        if (!host) return;
        const input=document.getElementById('qn'+config.qn), previous=views.get(host);
        if (previous && previous.input===input && previous.root.parentNode===host &&
            previous.key===JSON.stringify(config)) return previous.view;
        return mount(host,config,input);
    }
    globalThis.FigureMolecule={mount,start,parse,shapes,geometries};
})();
