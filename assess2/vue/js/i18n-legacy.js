(function(){System.register([],function(e,t){var n,r,i,a,o,s,c,l,u,d,f,p,m,h,g,_,v,y,b,x,S,C,w,T,E,ee,te,ne,re,ie,D,ae,oe,O,se,k,ce,le,ue,de,fe,pe,me,he,ge,_e,ve,ye,A,be,xe,j,Se,M,Ce,we,Te,Ee,De,Oe,ke,Ae,je,Me,Ne,Pe,Fe,Ie,Le,Re,ze,Be,Ve,He,Ue,We,Ge,Ke,qe,Je,Ye,Xe,Ze,Qe,$e,et,tt,nt,N,rt,it,at,ot,st,ct,lt,P,ut,dt,ft,pt,mt,ht,gt,_t,F,vt,yt,bt,xt,St,Ct,wt,Tt,Et,Dt,Ot,kt,I,At,L,jt,Mt,Nt,Pt,Ft,It,Lt,Rt,zt,Bt,Vt,Ht,Ut,Wt,Gt,Kt,qt,Jt,Yt,Xt,Zt,Qt,$t,en,tn,nn,rn,an,on,sn,cn,ln,un,dn,fn,pn,mn,hn,gn,_n,vn,yn,R,bn,xn,z,Sn,B,Cn,wn,V,Tn,En,Dn,H,On,kn,U,An,jn,Mn,Nn,Pn,Fn,In,Ln,Rn,zn,Bn,Vn,Hn,Un,Wn,Gn,Kn,qn,Jn,Yn,Xn,Zn,Qn,$n,er,tr,nr,rr,ir,ar,or,sr,cr,lr,ur,dr,fr,pr,mr,hr,gr,_r,vr,yr,br,xr,Sr,Cr,W,wr,Tr,Er,Dr,Or,kr,Ar,jr,Mr,Nr,Pr,Fr,Ir,Lr,Rr,zr,Br,Vr,Hr,Ur,Wr,Gr,Kr,qr,Jr,Yr,Xr,Zr,Qr,$r,ei,ti,ni,ri,ii,ai,oi,si,ci,li,ui,di,fi,pi,mi,hi,gi,_i,vi,yi,bi,xi,Si,Ci,wi,Ti,Ei,Di,Oi,ki,Ai,ji,Mi,Ni,Pi,Fi,Ii,Li,Ri,zi,Bi,Vi,Hi,Ui,Wi,Gi,Ki,qi,Ji,Yi,Xi,G,Zi,Qi,$i,ea,ta,na,ra,ia,aa,oa,sa,ca,la,ua,da,fa,pa,ma,ha,ga,_a,va,ya,ba,xa,Sa,Ca,wa,Ta,Ea,Da,Oa,ka,Aa,ja,Ma,Na,Pa,Fa,Ia,La,Ra,za,Ba,Va,Ha,Ua,Wa;function Ga(e){let t=Object.create(null);for(let n of e.split(`,`))t[n]=1;return e=>e in t}function Ka(e){if(m(e)){let t={};for(let n=0;n<e.length;n++){let r=e[n],i=y(r)?qa(r):Ka(r);if(i)for(let e in i)t[e]=i[e]}return t}if(y(e)||x(e))return e}function qa(e){let t={};return e.replace(ge,e=>e.startsWith(`/*`)?``:e).split(me).forEach(e=>{if(e){let n=e.split(he);n.length>1&&(t[n[0].trim()]=n[1].trim())}}),t}function Ja(e){let t=``;if(y(e))t=e;else if(m(e))for(let n=0;n<e.length;n++){let r=Ja(e[n]);r&&(t+=r+` `)}else if(x(e))for(let n in e)e[n]&&(t+=n+` `);return t.trim()}function Ya(e){return!!e||e===``}function Xa(e,t,n){if(e.length!==t.length)return!1;let r=!0;for(let i=0;r&&i<e.length;i++)r=eo(e[i],t[i],n);return r}function Za(e,t,n){if(e.size!==t.size)return!1;let r=Array.from(t),i=new Uint8Array(r.length);for(let t of e){let e=-1;for(let a=0;a<r.length;a++)if(!i[a]&&eo(t,r[a],n)){e=a;break}if(e<0)return!1;i[e]=1}return!0}function Qa(e,t,n){let r=h(e),i=h(t);if(r||i||(r=g(e),i=g(t),r||i))return r&&i?Za(e,t,n):!1;if(Object.keys(e).length!==Object.keys(t).length)return!1;for(let r in e){let i=p(e,r),a=p(t,r);if(i&&!a||!i&&a||!eo(e[r],t[r],n))return!1}return no(e)===no(t)}function $a(e,t,n,r){n||(n=[new Map,new Map]);let[i,a]=n;if(i.has(e)||a.has(t))return i.get(e)===t&&a.get(t)===e;i.set(e,t),a.set(t,e);let o=r(e,t,n);return i.delete(e),a.delete(t),o}function eo(e,t,n){if(e===t)return!0;let r=_(e),i=_(t);return r||i?r&&i?e.getTime()===t.getTime():!1:(r=b(e),i=b(t),r||i?e===t:(r=m(e),i=m(t),r||i?r&&i?$a(e,t,n,Xa):!1:(r=x(e),i=x(t),r||i?!r||!i?!1:$a(e,t,n,Qa):String(e)===String(t))))}function to(e,t){return e.findIndex(e=>eo(e,t))}function no(e){return Object.getPrototypeOf(e)===null&&e[Symbol.toPrimitive]==null&&typeof e.toString!=`function`&&typeof e.valueOf!=`function`?w(e):String(e)}function ro(){return j}function io(e,t=!1){j&&(j.active?j.cleanups.push(e):e())}function ao(e,t=!1){e.flags|=8,t?(e.next=De,De=e):(e.next=Ee,Ee=e)}function oo(){Te++}function so(){if(--Te>0)return;if(De){let e=De;for(De=void 0;e;){let t=e.next;e.next=void 0,e.flags&=-9,e=t}}let e;for(;Ee;){let t=Ee;for(Ee=void 0;t;){let n=t.next;if(t.next=void 0,t.flags&=-9,t.flags&1)try{t.trigger()}catch(t){e||(e=t)}t=n}}if(e)throw e}function co(e){for(let t=e.deps;t;t=t.nextDep)t.version=-1,t.prevActiveLink=t.dep.activeLink,t.dep.activeLink=t}function lo(e){let t,n=e.depsTail,r=n;for(;r;){let e=r.prevDep;r.version===-1?(r===n&&(n=e),po(r),mo(r)):t=r,r.dep.activeLink=r.prevActiveLink,r.prevActiveLink=void 0,r=e}e.deps=t,e.depsTail=n}function uo(e){for(let t=e.deps;t;t=t.nextDep)if(t.dep.version!==t.version||t.dep.computed&&(fo(t.dep.computed)||t.dep.version!==t.version))return!0;return!!e._dirty}function fo(e){if(e.flags&4&&!(e.flags&16)||(e.flags&=-17,e.globalVersion===Ae)||(e.globalVersion=Ae,!e.isSSR&&e.flags&128&&(!e.deps&&!e._dirty||!uo(e))))return;e.flags|=2;let t=e.dep,n=M,r=Oe;M=e,Oe=!0;try{co(e);let n=e.fn(e._value);(t.version===0||k(n,e._value))&&(e.flags|=128,e._value=n,t.version++)}catch(e){throw t.version++,e}finally{M=n,Oe=r,lo(e),e.flags&=-3}}function po(e,t=!1){let{dep:n,prevSub:r,nextSub:i}=e;if(r&&(r.nextSub=i,e.prevSub=void 0),i&&(i.prevSub=r,e.nextSub=void 0),n.subs===e&&(n.subs=r,!r&&n.computed)){n.computed.flags&=-5;for(let e=n.computed.deps;e;e=e.nextDep)po(e,!0)}!t&&!--n.sc&&n.map&&n.map.delete(n.key)}function mo(e){let{prevDep:t,nextDep:n}=e;t&&(t.nextDep=n,e.prevDep=void 0),n&&(n.prevDep=t,e.nextDep=void 0)}function ho(){ke.push(Oe),Oe=!1}function go(){let e=ke.pop();Oe=e===void 0||e}function _o(e){let{cleanup:t}=e;if(e.cleanup=void 0,t){let e=M;M=void 0;try{t()}finally{M=e}}}function vo(e){if(e.dep.sc++,e.sub.flags&4){let t=e.dep.computed;if(t&&!e.dep.subs){t.flags|=20;for(let e=t.deps;e;e=e.nextDep)vo(e)}let n=e.dep.subs;n!==e&&(e.prevSub=n,n&&(n.nextSub=e)),e.dep.subs=e}}function K(e,t,n){if(Oe&&M){let t=Ne.get(e);t||Ne.set(e,t=new Map);let r=t.get(n);r||(t.set(n,r=new Me),r.map=t,r.key=n),r.track()}}function yo(e,t,n,r,i,a){let o=Ne.get(e);if(!o){Ae++;return}let s=e=>{e&&e.trigger()};if(oo(),t===`clear`)o.forEach(s);else{let i=m(e),a=i&&ee(n);if(i&&n===`length`){let e=Number(r);o.forEach((t,n)=>{(n===`length`||n===Ie||!b(n)&&n>=e)&&s(t)})}else switch((n!==void 0||o.has(void 0))&&s(o.get(n)),a&&s(o.get(Ie)),t){case`add`:i?a&&s(o.get(`length`)):(s(o.get(Pe)),h(e)&&s(o.get(Fe)));break;case`delete`:i||(s(o.get(Pe)),h(e)&&s(o.get(Fe)));break;case`set`:h(e)&&s(o.get(Pe))}}so()}function bo(e){let t=q(e);return t===e||(K(t,`iterate`,Ie),Vo(e))?t:Bo(e)?zo(e)?t.map(e=>rt(N(e))):t.map(rt):t.map(N)}function xo(e){return K(e=q(e),`iterate`,Ie),e}function So(e){return Bo(e)?zo(e)?Le:rt:N}function Co(e,t,n){let r=xo(e),i=r[t],a=i.call(r);if(r!==e&&!Vo(e)){if(a[Symbol.toStringTag]===`Array Iterator`){let e=Object.create(Object.getPrototypeOf(a));return e.next=()=>wo(a.next(),n),i!==ze[t]&&Object.defineProperties(e,{return:{get(){let e=a.return;return typeof e==`function`?e.bind(a):e}},throw:{get(){let e=a.throw;return typeof e==`function`?e.bind(a):e}}}),e}a._next=a.next,a.next=()=>wo(a._next(),n)}return a}function wo(e,t){return e.done||(e.value=t(e.value)),e}function To(e,t,n,r,i,a){let o=xo(e),s=o!==e&&!Vo(e),c=o[t];if(c!==ze[t]){let t=c.apply(e,a);return s?N(t):t}let l=n;if(o!==e){if(s){let t=So(e);l=function(r,i){return n.call(this,t(r),i,e)}}else n.length>2&&(l=function(t,r){return n.call(this,t,r,e)})}let u=c.call(o,l,r);return s&&i?i(u):u}function Eo(e,t,n,r){let i=xo(e),a=i!==e&&!Vo(e),o=n,s=!1;if(i!==e){if(a){let t=So(e);s=r.length===0,o=function(r,i,a){return s&&(s=!1,r=t(r)),n.call(this,r,t(i),a,e)}}else n.length>3&&(o=function(t,r,i){return n.call(this,t,r,i,e)})}let c=i[t](o,...r);return s?So(e)(c):c}function Do(e,t,n){let r=q(e);K(r,`iterate`,Ie);let i=r[t](...n);return(i===-1||i===!1)&&Ho(n[0])?(n[0]=q(n[0]),r[t](...n)):i}function Oo(e,t,n=[]){ho(),oo();let r=q(e)[t].apply(e,n);return so(),go(),r}function ko(e){b(e)||(e=String(e));let t=q(this);return K(t,`has`,e),t.hasOwnProperty(e)}function Ao(e,t,n){return function(...r){let i=this.__v_raw,a=q(i),o=h(a),s=e===`entries`||e===Symbol.iterator&&o,c=e===`keys`&&o,l=i[e](...r),d=n?Je:t?rt:N;return!t&&K(a,`iterate`,c?Fe:Pe),u(Object.create(l),{next(){let{value:e,done:t}=l.next();return t?{value:e,done:t}:{value:s?[d(e[0]),d(e[1])]:d(e),done:t}}})}}function jo(e){return function(...t){return e===`delete`?!1:e===`clear`?void 0:this}}function Mo(e,t){let n={get(n){let r=this.__v_raw,i=q(r),a=q(n);e||(k(n,a)&&K(i,`get`,n),K(i,`get`,a));let{has:o}=Ye(i),s=t?Je:e?rt:N;if(o.call(i,n))return s(r.get(n));if(o.call(i,a))return s(r.get(a));r!==i&&r.get(n)},get size(){let t=this.__v_raw;return!e&&K(q(t),`iterate`,Pe),t.size},has(t){let n=this.__v_raw,r=q(n),i=q(t);return e||(k(t,i)&&K(r,`has`,t),K(r,`has`,i)),t===i?n.has(t):n.has(t)||n.has(i)},forEach(n,r){let i=this,a=i.__v_raw,o=q(a),s=t?Je:e?rt:N;return!e&&K(o,`iterate`,Pe),a.forEach((e,t)=>n.call(r,s(e),s(t),i))}};return u(n,e?{add:jo(`add`),set:jo(`set`),delete:jo(`delete`),clear:jo(`clear`)}:{add(e){let n=q(this),r=Ye(n),i=q(e),a=!t&&!Vo(e)&&!Bo(e)?i:e;return r.has.call(n,a)||k(e,a)&&r.has.call(n,e)||k(i,a)&&r.has.call(n,i)||(n.add(a),yo(n,`add`,a,a)),this},set(e,n){t||Vo(n)||Bo(n)||(n=q(n));let r=q(this),{has:i,get:a}=Ye(r),o=i.call(r,e);o||(e=q(e),o=i.call(r,e));let s=a.call(r,e);return r.set(e,n),o?k(n,s)&&yo(r,`set`,e,n,s):yo(r,`add`,e,n),this},delete(e){let t=q(this),{has:n,get:r}=Ye(t),i=n.call(t,e);i||(e=q(e),i=n.call(t,e));let a=r?r.call(t,e):void 0,o=t.delete(e);return i&&yo(t,`delete`,e,void 0,a),o},clear(){let e=q(this),t=e.size!==0,n=e.clear();return t&&yo(e,`clear`,void 0,void 0,void 0),n}}),[`keys`,`values`,`entries`,Symbol.iterator].forEach(r=>{n[r]=Ao(r,e,t)}),n}function No(e,t){let n=Mo(e,t);return(r,i,a)=>i===`__v_isReactive`?!e:i===`__v_isReadonly`?e:i===`__v_isShallow`?t:i===`__v_raw`?r:Reflect.get(p(n,i)&&i in r?n:r,i,a)}function Po(e){switch(e){case`Object`:case`Array`:return 1;case`Map`:case`Set`:case`WeakMap`:case`WeakSet`:return 2;default:return 0}}function Fo(e){return Bo(e)?e:Ro(e,!1,Ge,Xe,$e)}function Io(e){return Ro(e,!1,qe,Ze,et)}function Lo(e){return Ro(e,!0,Ke,Qe,tt)}function Ro(e,t,n,r,i){if(!x(e)||e.__v_raw&&!(t&&e.__v_isReactive)||e.__v_skip||!Object.isExtensible(e))return e;let a=i.get(e);if(a)return a;let o=Po(T(e));if(o===0)return e;let s=new Proxy(e,o===2?r:n);return i.set(e,s),s}function zo(e){return Bo(e)?zo(e.__v_raw):!!(e&&e.__v_isReactive)}function Bo(e){return!!(e&&e.__v_isReadonly)}function Vo(e){return!!(e&&e.__v_isShallow)}function Ho(e){return e?!!e.__v_raw:!1}function q(e){let t=e&&e.__v_raw;return t?q(t):e}function Uo(e){return!p(e,`__v_skip`)&&Object.isExtensible(e)&&le(e,`__v_skip`,!0),e}function J(e){return e?e.__v_isRef===!0:!1}function Wo(e){return Ko(e,!1)}function Go(e){return Ko(e,!0)}function Ko(e,t){return J(e)?e:new it(e,t)}function qo(e){return J(e)?e.value:e}function Jo(e){return zo(e)?e:new Proxy(e,at)}function Yo(e,t,n=!1){let r,i;return v(e)?r=e:(r=e.get,i=e.set),new ot(r,i,n)}function Xo(e,t=!1,n=lt){if(n){let t=ct.get(n);t||ct.set(n,t=[]),t.push(e)}}function Zo(e,t,n=i){let{immediate:r,deep:a,once:s,scheduler:c,augmentJob:l,call:u,onStop:f}=n,p=e=>a?e:Vo(e)||a===!1||a===0?Qo(e,1):Qo(e),h,g,_,y,b=!1,x=!1;if(J(e)?(g=()=>e.value,b=Vo(e)):zo(e)?(g=()=>p(e),b=!0):m(e)?(x=!0,b=e.some(e=>zo(e)||Vo(e)),g=()=>e.map(e=>{if(J(e))return e.value;if(zo(e))return p(e);if(v(e))return u?u(e,2):e()})):g=v(e)?t?u?()=>u(e,2):e:()=>{if(_){ho();try{_()}finally{go()}}let t=lt;lt=h;try{return u?u(e,3,[y]):e(y)}finally{lt=t}}:o,t&&a){let e=g,t=a===!0?1/0:a;g=()=>Qo(e(),x?t+1:t)}let S=ro(),C=()=>{h.stop(),S&&S.active&&d(S.effects,h)},w=!1;if(s&&t){let e=t;t=(...t)=>{w=!0;try{return e(...t)}finally{C()}}}let T=x?Array(e.length).fill(st):st,E=e=>{if(!w&&h.flags&1&&(h.dirty||e)){if(t){let n=h.run();if(e||a||b||(x?n.some((e,t)=>k(e,T[t])):k(n,T))){let e=lt;ho();try{_&&_(),lt=h;let e=[n,T===st?void 0:x&&T[0]===st?[]:T,y];T=n,u?u(t,3,e):t(...e)}finally{lt=e,go()}}}else h.run()}};return l&&l(E),h=new we(g),h.scheduler=c?()=>c(E,!1):E,y=e=>Xo(e,!1,h),_=h.onStop=()=>{let e=ct.get(h);if(e){if(u)u(e,4);else for(let t of e)t();ct.delete(h)}},f&&(h.onStop=()=>{_(),f()}),t?r?E(!0):T=h.run():c?c(E.bind(null,!0),!0):h.run(),C.pause=h.pause.bind(h),C.resume=h.resume.bind(h),C.stop=C,C}function Qo(e,t=1/0,n){if(t<=0||!x(e)||e.__v_skip||(n=n||new Map,(n.get(e)||0)>=t))return e;if(n.set(e,t),t--,J(e))Qo(e.value,t,n);else if(m(e)){if(zo(e)&&!Bo(e)&&!Vo(e)){let r=q(e);K(r,`iterate`,Ie);for(let e=0;e<r.length;e++){let i=r[e];Qo(J(i)?i:N(i),t,n)}}else for(let r=0;r<e.length;r++)Qo(e[r],t,n)}else if(g(e)||h(e))e.forEach(e=>{Qo(e,t,n)});else if(E(e)){for(let r in e)Qo(e[r],t,n);let r=q(e);for(let i of Object.getOwnPropertySymbols(r))Object.prototype.propertyIsEnumerable.call(r,i)&&Qo(e[i],t,n)}return e}function $o(e,t,n,r){try{return r?e(...r):e()}catch(e){ts(e,t,n)}}function es(e,t,n,r){if(v(e)){let i=$o(e,t,n,r);return i&&S(i)&&i.catch(e=>{ts(e,t,n,void 0,!0)}),i}if(m(e)){let i=[];for(let a=0;a<e.length;a++)i.push(es(e[a],t,n,r));return i}}function ts(e,t,n,r=!0,a=!1){let o=t?t.vnode:null,{errorHandler:s,throwUnhandledErrorInProduction:c}=t&&t.appContext.config||i;if(t){let r=t.parent,i=t.proxy,o=`https://vuejs.org/error-reference/#runtime-${n}`;for(;r;){let t=r.ec;if(t&&!r.isUnmounted&&(!a||r.scope.active)){for(let n=0;n<t.length;n++)if(t[n](e,i,o)===!1)return}r=r.parent}if(s){ho(),$o(s,null,10,[e,i,o]),go();return}}ns(e,n,o,r,c)}function ns(e,t,n,r=!0,i=!1){if(i)throw e;console.error(e)}function rs(e){let t=ht||mt;return e?t.then(this?e.bind(this):e):t}function is(e){let t=ut+1,n=P.length;for(;t<n;){let r=t+n>>>1,i=P[r],a=_t(i);a<e||a===e&&i.flags&2?t=r+1:n=r}return t}function as(e){if(!(e.flags&1)){let t=_t(e),n=P[P.length-1];!n||!(e.flags&2)&&t>=_t(n)?P.push(e):P.splice(is(t),0,e),e.flags|=1,os()}}function os(){ht||(ht=mt.then(ds))}function ss(e){if(!m(e))ft&&e.id===-1?ft.splice(pt+1,0,e):e.flags&1||(dt.push(e),e.flags|=1);else for(let t=0;t<e.length;t++)dt.push(e[t]);os()}function cs(e,t,n,r=ut+1){for(;r<P.length;r++){let n=P[r];if(n&&n.flags&2){if(e&&n.id!==e.uid||t!==void 0&&!(n.id>=t))continue;P.splice(r,1),r=e?r-1:ut,n.flags&4&&(n.flags&=-2),n(),n.flags&4||(n.flags&=-2)}}}function ls(e,t,n=0){if(dt.length){let e=dt,r=0;if(t){e=[];for(let i=0;i<dt.length;i++){let a=dt[i];(a.i===void 0?t.has(a):!a.i||a.i.uid<n)?dt[r++]=a:e.push(a)}}let i=[...new Set(e)].sort((e,t)=>_t(e)-_t(t));if(dt.length=r,ft){for(let e=0;e<i.length;e++)ft.push(i[e]);return}for(ft=i,pt=0;pt<ft.length;pt++){let e=ft[pt];e.flags&4&&(e.flags&=-2),e.flags&8||e(),e.flags&=-2}ft=null,pt=0}}function us(e,t){if(gt){e();return}let n=t===void 0?void 0:new Set(dt);e(),gt=!0;try{cs(void 0,t),ls(void 0,n,t)}finally{gt=!1}}function ds(e){try{for(ut=0;ut<P.length;ut++){let e=P[ut];e&&!(e.flags&8)&&(e.flags&4&&(e.flags&=-2),$o(e,e.i,e.i?15:14),e.flags&4||(e.flags&=-2))}}finally{for(;ut<P.length;ut++){let e=P[ut];e&&(e.flags&=-2)}ut=-1,P.length=0,ls(e),ht=null,(P.length||dt.length)&&ds(e)}}function fs(e){let t=F;return F=e,vt=e&&e.type.__scopeId||null,t}function ps(e,t=F,n){if(!t||e._n)return e;let r=(...n)=>{r._d&&Hc(-1);let i=fs(t),a=wn.length,o;try{o=e(...n)}finally{for(let e=wn.length;e>a;e--)Vc();fs(i),r._d&&Hc(1)}return o};return r._n=!0,r._c=!0,r._d=!0,r}function ms(e,t){if(F===null)return e;let n=dl(F),r=e.dirs||(e.dirs=[]);for(let e=0;e<t.length;e++){let[a,o,s,c=i]=t[e];a&&(v(a)&&(a={mounted:a,updated:a}),a.deep&&Qo(o),r.push({dir:a,instance:n,value:o,oldValue:void 0,arg:s,modifiers:c}))}return e}function hs(e,t,n,r){let i=e;if(r===`beforeMount`)e._mount=e;else if(r===`beforeUpdate`){let n=t&&t._mount;n&&(n._latest=e,e._mount=n)}else if(r===`mounted`){let t=e._latest;e._mount=e._latest=void 0,t&&(i=t,t._mount=void 0)}let a=i.dirs,o=t&&t.dirs;for(let s=0;s<a.length;s++){let c=a[s];o?c.oldValue=o[s].value:r===`mounted`&&c.oldValue!==void 0&&(c=u({},c,{oldValue:void 0}));let l=c.dir[r];l&&(ho(),es(l,n,8,[e.el,c,i,t]),go())}}function gs(e,t){if(U){let n=U.provides,r=U.parent&&U.parent.provides;r===n&&(n=U.provides=Object.create(r)),n[e]=t}}function _s(e,t,n=!1){let r=An();if(r||nn){let i=nn?nn._context.provides:r?r.parent==null||r.ce?r.vnode.appContext&&r.vnode.appContext.provides:r.parent.provides:void 0;if(i&&e in i)return i[e];if(arguments.length>1)return n&&v(t)?t.call(r&&r.proxy):t}}function vs(e,t){return bs(e,null,t)}function ys(e,t,n){return bs(e,t,n)}function bs(e,t,n=i){let{immediate:r,deep:a,flush:s,once:c}=n,l=u({},n),d=t&&r||!t&&s!==`post`,f;if(Fn){if(s===`sync`){let e=bt();f=e.__watcherHandles||(e.__watcherHandles=[])}else if(!d){let e=()=>{};return e.stop=o,e.resume=o,e.pause=o,e}}let p=U,m;if(p&&ro()!==p.scope){if(p.scope.active){let e=p.scope.run(()=>new Se);e.run(()=>io(()=>Promise.resolve().then(()=>{p=null,m&&(m.i=null)}))),l.onStop=()=>e.stop()}else p=null}l.call=(e,t,n)=>es(e,p,t,n);let h=!1;s===`post`?l.scheduler=e=>{e.i=p,R(e,p&&p.suspense)}:s!==`sync`&&(h=!0,l.scheduler=(e,t)=>{t?e():as(e)}),l.augmentJob=e=>{m=e,t&&(e.flags|=4),h&&(e.flags|=2,p&&(e.id=p.uid,e.i=p))};let g=Zo(e,t,l);return Fn&&(f?f.push(g):d&&g()),g}function xs(e,t,n){let r=this.proxy,i=y(e)?e.includes(`.`)?Ss(r,e):()=>r[e]:e.bind(r,r),a;v(t)?a=t:(a=t.handler,n=t);let o=Nn(this),s=bs(i,a.bind(r),n);return o(),s}function Ss(e,t){let n=t.split(`.`);return()=>{let t=e;for(let e=0;e<n.length&&t;e++)t=t[n[e]];return t}}function Cs(e,t,n,{o:{insert:r},m:i},a=2){a===0&&(e.targetStart&&r(e.targetStart,t,n),r(e.targetAnchor,t,n),n=e.targetAnchor);let{el:o,anchor:s,shapeFlag:c,children:l,props:u}=e,d=a===2;if(d&&r(o,t,n),!xt.has(e)&&(!d||wt(u))&&c&16)for(let e=0;e<l.length;e++)i(l[e],t,n,2);d&&r(s,t,n)}function ws(e,t,n,r,i,a,{o:{nextSibling:o,parentNode:s,querySelector:c,insert:l,createText:u}},d){function f(e,n){let r=n;for(;r;){if(r&&r.nodeType===8){if(r.data===`teleport start anchor`)t.targetStart=r;else if(r.data===`teleport anchor`){t.targetAnchor=r,e._lpa=t.targetAnchor&&o(t.targetAnchor);break}}r=o(r)}}function p(e,t){t.anchor=d(o(e),t,s(e),n,r,i,a)}let m=t.target=Ot(t.props,c),h=wt(t.props);if(m){let c=m._lpa||m.firstChild;if(t.shapeFlag&16){if(h)f(m,c),p(e,t),t.targetAnchor||Es(m,t,u,l,s(e)===m?e:null);else{t.anchor=o(e),f(m,c);let s=!!t.targetAnchor;s||Es(m,t,u,l),d(s?c&&o(c):null,t,m,n,r,i,a,t.targetAnchor)}}Ts(t,h)}else h&&t.shapeFlag&16&&(p(e,t),t.targetStart=e,t.targetAnchor=o(e));return t.anchor&&o(t.anchor)}function Ts(e,t){let n=e.ctx;n&&n.ut&&(t?n.ut(e.el,e.anchor):n.ut(e.targetStart,e.targetAnchor))}function Es(e,t,n,r,i=null){let a=t.targetStart=n(``),o=t.targetAnchor=n(``);return a[St]=o,e&&(r(a,e,i),r(o,e,i)),o}function Ds(){let e={isMounted:!1,isLeaving:!1,isUnmounting:!1,leavingVNodes:new Map};return zt(()=>{e.isMounted=!0}),Ht(()=>{e.isUnmounting=!0}),e}function Os(e){let t=e[0];if(e.length>1){for(let n of e)if(n.type!==B){t=n;break}}return t}function ks(e,t){let{leavingVNodes:n}=e,r=n.get(t.type);return r||(r=Object.create(null),n.set(t.type,r)),r}function As(e,t,n,r){let{appear:i,mode:a,persisted:o=!1,onBeforeEnter:s,onEnter:c,onAfterEnter:l,onEnterCancelled:u,onBeforeLeave:d,onLeave:f,onAfterLeave:p,onLeaveCancelled:h,onBeforeAppear:g,onAppear:_,onAfterAppear:v,onAppearCancelled:y}=t,b=String(e.key),x=ks(n,e),S=(e,t)=>{e&&es(e,r,9,t)},C=(e,t)=>{let n=t[1];S(e,t),m(e)?e.every(e=>e.length<=1)&&n():e.length<=1&&n()},w={mode:a,persisted:o,beforeEnter(t){let r=s;if(!n.isMounted){if(i)r=g||s;else return}t[I]&&t[I](!0);let a=x[b];if(a&&Kc(e,a)){let e=a.el[I];if(!e){let t=Fs(a);e=t&&t.el[I]}e&&e()}S(r,[t])},enter(e){if(e[I]){w.delayedLeave&&w.delayedLeave();return}let t=c,r=l,a=u;if(!n.isMounted){if(i)t=_||c,r=v||l,a=y||u;else return}let o=!1;e[At]=t=>{o||(o=!0,S(t?a:r,[e]),w.delayedLeave&&w.delayedLeave(),e[At]=void 0)};let s=e[At].bind(null,!1);t?C(t,[e,s]):s()},leave(t,r){let i=String(e.key);if(t[At]&&t[At](!0),n.isUnmounting)return r();S(d,[t]);let a=!1;t[I]=n=>{a||(a=!0,r(),S(n?h:p,[t]),t[I]=void 0,x[i]===e&&delete x[i])};let o=t[I].bind(null,!1);x[i]=e,f?C(f,[t,o]):o()},clone(e){let i=As(e,t,n,r);return i.afterLeave=()=>{w.afterLeave&&w.afterLeave()},i.delayLeave=(e,t,n)=>{w.delayLeave?w.delayLeave(e,t,n):n()},i.delayedLeave=()=>{w.delayedLeave&&w.delayedLeave()},i}};return w}function js(e){if(It(e))return e=Yc(e),e.children=null,e}function Ms(e){if(!It(e))return Ct(e.type)&&e.children?Os(e.children):e;if(e.component)return e.component.subTree;let{shapeFlag:t,children:n}=e;if(n){if(t&16)return n[0];if(t&32&&v(n.default))return n.default()}}function Ns(e,t){if(e.shapeFlag&6&&e.component){e.transition=t;let n=e.component.subTree;Ns(Ct(n.type)&&Ms(n)||n,t)}else if(e.shapeFlag&128){let n=e.suspense;if(n){let e=n.isHydrating?n.pendingBranch:n.activeBranch;e&&Ns(e,t.clone(e))}else e.ssContent.transition=t.clone(e.ssContent),e.ssFallback.transition=t.clone(e.ssFallback)}else if(e.transition=t,e.type===z&&m(e.children)){let n=yc(e.children,!1);n&&Ns(n,t)}}function Ps(e,t=!1,n){let r=[],i=0;for(let a=0;a<e.length;a++){let o=e[a],s=n==null?o.key:String(n)+String(o.key==null?a:o.key);o.type===z?(o.patchFlag&128&&i++,r=r.concat(Ps(o.children,t,s))):(t||o.type!==B)&&r.push(s==null?o:Yc(o,{key:s}))}if(i>1)for(let e=0;e<r.length;e++)r[e].patchFlag=-2;return r}function Fs(e){if(e.component)return Fs(e.component.subTree);if(e.type===z){let t=m(e.children)&&yc(e.children,!1);return t?Fs(t):void 0}if(e.type!==B)return e}function Is(e,t){return v(e)?u({name:e.name},t,{setup:e}):e}function Ls(e){e.ids=[e.ids[0]+e.ids[2]+++`-`,0,0]}function Rs(e,t){let n;return!!((n=Object.getOwnPropertyDescriptor(e,t))&&!n.configurable)}function zs(e,t,n,r,a=!1){if(m(e)){e.forEach((e,i)=>zs(e,t&&(m(t)?t[i]:t),n,r,a));return}if(Ft(r)&&!a){r.shapeFlag&512&&r.type.__asyncResolved&&r.component.subTree.component&&zs(e,t,n,r.component.subTree);return}let o=r.shapeFlag&4?dl(r.component):r.el,c=a?null:o,{i:l,r:u}=e,f=t&&t.r,h=l.refs===i?l.refs={}:l.refs,g=l.setupState,_=q(g),b=g===i?s:e=>!Rs(h,e)&&p(_,e),x=(e,t)=>!(t&&Rs(h,t));if(f!=null&&f!==u){if(Bs(t),y(f))h[f]=null,b(f)&&(g[f]=null);else if(J(f)){let e=t;x(f,e.k)&&(f.value=null),e.k&&(h[e.k]=null)}}if(v(u))$o(u,l,12,[c,h]);else{let t=y(u),r=J(u);if(t||r){let i=()=>{if(e.f){let n=t?b(u)?g[u]:h[u]:x(u)||!e.k?u.value:h[e.k];if(a)m(n)&&d(n,o);else if(m(n))n.includes(o)||n.push(o);else if(t)h[u]=[o],b(u)&&(g[u]=h[u]);else{let t=[o];x(u,e.k)&&(u.value=t),e.k&&(h[e.k]=t)}}else t?(h[u]=c,b(u)&&(g[u]=c)):r&&(x(u,e.k)&&(u.value=c),e.k&&(h[e.k]=c))};if(c){let t=()=>{i(),Pt.delete(e)};t.id=-1,Pt.set(e,t),R(t,n)}else Bs(e),i()}}}function Bs(e){let t=Pt.get(e);t&&(t.flags|=8,Pt.delete(e))}function Vs(e,t){Us(e,`a`,t)}function Hs(e,t){Us(e,`da`,t)}function Us(e,t,n=U){let r=e.__wdc||(e.__wdc=()=>{let t=n;for(;t;){if(t.isDeactivated)return;t=t.parent}return e()});if(Gs(t,r,n),n){let e=n.parent;for(;e&&e.parent;)It(e.parent.vnode)&&Ws(r,t,n,e),e=e.parent}}function Ws(e,t,n,r){let i=Gs(t,e,r,!0),a=Gs(`um`,()=>d(r[t],i),n);a.flags=16}function Gs(e,t,n=U,r=!1){if(n){let i=n[e]||(n[e]=[]),a=t.__weh||(t.__weh=(...r)=>{ho();let i=Nn(n),a=es(t,n,e,r);return i(),go(),a});return r?i.unshift(a):i.push(a),a}}function Ks(e,t=U){Gs(`ec`,e,t)}function qs(e,t){return Ys(qt,e,!0,t)||e}function Js(e){return y(e)?Ys(qt,e,!1)||e:e||Jt}function Ys(e,t,n=!0,r=!1){let i=F||U;if(i){let n=i.type;if(e===qt){let e=fl(n,!1);if(e&&(e===t||e===D(t)||e===O(D(t))))return n}let a=Xs(i[e]||n[e],t)||Xs(i.appContext[e],t);return!a&&r?n:a}}function Xs(e,t){return e&&(e[t]||e[D(t)]||e[O(D(t))])}function Zs(e,t,n,r){let i,a=n&&n[r],o=m(e);if(o||y(e)){let n=o&&zo(e),r=!1,s=!1;n&&(r=!Vo(e),s=Bo(e),e=xo(e)),i=Array(e.length);for(let n=0,o=e.length;n<o;n++)i[n]=t(r?s?rt(N(e[n])):N(e[n]):e[n],n,void 0,a&&a[n])}else if(typeof e==`number`){if(!Number.isInteger(e)||e<0)i=[];else{i=Array(e);for(let n=0;n<e;n++)i[n]=t(n+1,n,void 0,a&&a[n])}}else if(x(e)){if(e[Symbol.iterator])i=Array.from(e,(e,n)=>t(e,n,void 0,a&&a[n]));else{let n=Object.keys(e);i=Array(n.length);for(let r=0,o=n.length;r<o;r++){let o=n[r];i[r]=t(e[o],o,r,a&&a[r])}}}else i=[];return n&&(n[r]=i),i}function Qs(e,t,n,r,i,a){if(n==null&&(n={}),F.ce||F.parent&&Ft(F.parent)&&F.parent.ce){let e=a!=null&&n.key==null?u({},n,{key:a}):n,i=Object.keys(e).length>0;return t!=="default"&&(e.name=t),X(),Wc(z,null,[H(`slot`,e,r&&r())],i?-2:64)}let o=e[t];o&&o._c&&(o._d=!1);let s=wn.length;X();let c;try{let i=o&&$s(o(n)),s=n.key||a||i&&i.key;c=Wc(z,{key:(s&&!b(s)?s:`_${t}`)+(!i&&r?`_fb`:``)},i||(r?r():[]),i&&e._===1?64:-2)}catch(e){for(let e=wn.length;e>s;e--)Vc();throw e}finally{o&&o._c&&(o._d=!0)}return!i&&c.scopeId&&(c.slotScopeIds=[c.scopeId+`-s`]),c}function $s(e){return e.some(e=>!Gc(e)||!(e.type===B||e.type===z&&!$s(e.children)))?e:null}function ec(e){return m(e)?e.reduce((e,t)=>(e[t]=null,e),{}):e}function tc(e){let t=ac(e),n=e.proxy,r=e.ctx;$t=!1,t.beforeCreate&&rc(t.beforeCreate,e,`bc`);let{data:i,computed:a,methods:s,watch:c,provide:l,inject:u,created:d,beforeMount:f,mounted:p,beforeUpdate:h,updated:g,activated:_,deactivated:y,beforeDestroy:b,beforeUnmount:S,destroyed:C,unmounted:w,render:T,renderTracked:E,renderTriggered:ee,errorCaptured:te,serverPrefetch:ne,expose:re,inheritAttrs:ie,components:D,directives:ae,filters:oe}=t;if(u&&nc(u,r,null),s)for(let e in s){let t=s[e];v(t)&&(r[e]=t.bind(n))}if(i){let t=i.call(n,n);x(t)&&(e.data=Fo(t))}if($t=!0,a)for(let e in a){let t=a[e],i=v(t)?t.bind(n,n):v(t.get)?t.get.bind(n,n):o,s=!v(t)&&v(t.set)?t.set.bind(n):o,c=Bn({get:i,set:s});Object.defineProperty(r,e,{enumerable:!0,configurable:!0,get:()=>c.value,set:e=>c.value=e})}if(c)for(let e in c)ic(c[e],r,n,e);if(l){let e=v(l)?l.call(n):l;Reflect.ownKeys(e).forEach(t=>{gs(t,e[t])})}d&&rc(d,e,`c`);function O(e,t){m(t)?t.forEach(t=>e(t.bind(n))):t&&e(t.bind(n))}if(O(Rt,f),O(zt,p),O(Bt,h),O(Vt,g),O(Vs,_),O(Hs,y),O(Ks,te),O(Kt,E),O(Gt,ee),O(Ht,S),O(Ut,w),O(Wt,ne),m(re)){if(re.length){let t=e.exposed||(e.exposed={});re.forEach(e=>{Object.defineProperty(t,e,{get:()=>n[e],set:t=>n[e]=t,enumerable:!0})})}else e.exposed||(e.exposed={})}T&&e.render===o&&(e.render=T),ie!=null&&(e.inheritAttrs=ie),D&&(e.components=D),ae&&(e.directives=ae),ne&&Ls(e)}function nc(e,t,n=o){m(e)&&(e=lc(e));for(let n in e){let r=e[n],i;i=x(r)?`default`in r?_s(r.from||n,r.default,!0):_s(r.from||n):_s(r),J(i)?Object.defineProperty(t,n,{enumerable:!0,configurable:!0,get:()=>i.value,set:e=>i.value=e}):t[n]=i}}function rc(e,t,n){es(m(e)?e.map(e=>e.bind(t.proxy)):e.bind(t.proxy),t,n)}function ic(e,t,n,r){let i=r.includes(`.`)?Ss(n,r):()=>n[r];if(y(e)){let n=t[e];v(n)&&ys(i,n)}else if(v(e))ys(i,e.bind(n));else if(x(e)){if(m(e))e.forEach(e=>ic(e,t,n,r));else{let r=v(e.handler)?e.handler.bind(n):t[e.handler];v(r)&&ys(i,r,e)}}}function ac(e){let t=e.type,{mixins:n,extends:r}=t,{mixins:i,optionsCache:a,config:{optionMergeStrategies:o}}=e.appContext,s=a.get(t),c;return s?c=s:!i.length&&!n&&!r?c=t:(c={},i.length&&i.forEach(e=>oc(c,e,o,!0)),oc(c,t,o)),x(t)&&a.set(t,c),c}function oc(e,t,n,r=!1){let{mixins:i,extends:a}=t;a&&oc(e,a,n,!0),i&&i.forEach(t=>oc(e,t,n,!0));for(let i in t)if(!(r&&i===`expose`)){let r=en[i]||n&&n[i];e[i]=r?r(e[i],t[i]):t[i]}return e}function sc(e,t){return t?e?function(){return u(v(e)?e.call(this,this):e,v(t)?t.call(this,this):t)}:t:e}function cc(e,t){return uc(lc(e),lc(t))}function lc(e){if(m(e)){let t={};for(let n=0;n<e.length;n++)t[e[n]]=e[n];return t}return e}function Y(e,t){return e?[...new Set([].concat(e,t))]:t}function uc(e,t){return e?u(Object.create(null),e,t):t}function dc(e,t){return e?m(e)&&m(t)?[...new Set([...e,...t])]:u(Object.create(null),ec(e),ec(t==null?{}:t)):t}function fc(e,t){if(!e)return t;if(!t)return e;let n=u(Object.create(null),e);for(let r in t)n[r]=Y(e[r],t[r]);return n}function pc(){return{app:null,config:{isNativeTag:s,performance:!1,globalProperties:{},optionMergeStrategies:{},errorHandler:void 0,warnHandler:void 0,compilerOptions:{}},mixins:[],components:{},directives:{},provides:Object.create(null),optionsCache:new WeakMap,propsCache:new WeakMap,emitsCache:new WeakMap}}function mc(e,t){return function(n,r=null){v(n)||(n=u({},n)),r!=null&&!x(r)&&(r=null);let i=pc(),a=new WeakSet,o=[],s=!1,c=i.app={_uid:tn++,_component:n,_props:r,_container:null,_context:i,_instance:null,version:Vn,get config(){return i.config},set config(e){},use(e,...t){return a.has(e)||(e&&v(e.install)?(a.add(e),e.install(c,...t)):v(e)&&(a.add(e),e(c,...t))),c},mixin(e){return i.mixins.includes(e)||i.mixins.push(e),c},component(e,t){return t?(i.components[e]=t,c):i.components[e]},directive(e,t){return t?(i.directives[e]=t,c):i.directives[e]},mount(a,o,l){if(!s){let u=c._ceVNode||H(n,r);return u.appContext=i,l===!0?l=`svg`:l===!1&&(l=void 0),o&&t?t(u,a):e(u,a,l),s=!0,c._container=a,a.__vue_app__=c,dl(u.component)}},onUnmount(e){o.push(e)},unmount(){s&&(es(o,c._instance,16),e(null,c._container),delete c._container.__vue_app__)},provide(e,t){return i.provides[e]=t,c},runWithContext(e){let t=nn;nn=c;try{return e()}finally{nn=t}}};return c}}function hc(e,t,...n){if(e.isUnmounted)return;let r=e.vnode.props||i,a=n,o=t.startsWith(`update:`),s=o&&rn(r,t.slice(7));s&&(s.trim&&(a=n.map(e=>y(e)?e.trim():e)),s.number&&(a=a.map(ue)));let c,l=r[c=se(t)]||r[c=se(D(t))];!l&&o&&(l=r[c=se(oe(t))]),l&&es(l,e,6,a);let u=r[c+`Once`];if(u){if(!e.emitted)e.emitted={};else if(e.emitted[c])return;e.emitted[c]=!0,es(u,e,6,a)}}function gc(e,t,n=!1){let r=n?an:t.emitsCache,i=r.get(e);if(i!==void 0)return i;let a=e.emits,o={},s=!1;if(!v(e)){let r=e=>{let n=gc(e,t,!0);n&&(s=!0,u(o,n))};!n&&t.mixins.length&&t.mixins.forEach(r),e.extends&&r(e.extends),e.mixins&&e.mixins.forEach(r)}return!a&&!s?(x(e)&&r.set(e,null),null):(m(a)?a.forEach(e=>o[e]=null):u(o,a),x(e)&&r.set(e,o),o)}function _c(e,t){return!e||!c(t)?!1:(t=t.slice(2),t=t===`Once`?t:t.replace(/Once$/,``),p(e,t[0].toLowerCase()+t.slice(1))||p(e,oe(t))||p(e,t))}function vc(e){let{type:t,vnode:n,proxy:r,withProxy:i,propsOptions:[a],slots:o,attrs:s,emit:c,render:u,renderCache:d,props:f,data:p,setupState:m,ctx:h,inheritAttrs:g}=e,_=fs(e),v,y;try{if(n.shapeFlag&4){let e=i||r,t=e;v=Qc(u.call(t,e,d,f,m,p,h)),y=s}else{let e=t;v=Qc(e.length>1?e(f,{attrs:s,slots:o,emit:c}):e(f,null)),y=t.props?s:on(s)}}catch(t){wn.length=0,ts(t,e,1),v=H(B)}let b=v;if(y&&g!==!1){let e=Object.keys(y),{shapeFlag:t}=b;e.length&&t&7&&(a&&e.some(l)&&(y=sn(y,a)),b=Yc(b,y,!1,!0))}return n.dirs&&(b=Yc(b,null,!1,!0),b.dirs=b.dirs?b.dirs.concat(n.dirs):n.dirs),n.transition&&Ns(Ct(b.type)&&Ms(b)||b,n.transition),v=b,fs(_),v}function yc(e,t=!0){let n;for(let t=0;t<e.length;t++){let r=e[t];if(Gc(r)){if(r.type!==B||r.children===`v-if`){if(n)return;n=r}}else return}return n}function bc(e,t,n){let{props:r,children:i,component:a}=e,{props:o,children:s,patchFlag:c}=t,l=a.emitsOptions;if(t.dirs||t.transition)return!0;if(n&&c>=0){if(c&1024)return!0;if(c&16)return r?xc(r,o,l):!!o;if(c&8){let e=t.dynamicProps;for(let t=0;t<e.length;t++){let n=e[t];if(Sc(o,r,n)&&!_c(l,n))return!0}}}else return(i||s)&&(!s||!s.$stable)?!0:r===o?!1:r?!o||xc(r,o,l):!!o;return!1}function xc(e,t,n){let r=Object.keys(t);if(r.length!==Object.keys(e).length)return!0;for(let i=0;i<r.length;i++){let a=r[i];if(!p(e,a)||Sc(t,e,a)&&!_c(n,a))return!0}return!1}function Sc(e,t,n){let r=e[n],i=t[n];return n===`style`&&x(r)&&x(i)?!eo(r,i):r!==i}function Cc({vnode:e,parent:t,suspense:n},r){for(;t;){let n=t.subTree;if(n.suspense&&n.suspense.activeBranch===e&&(n.suspense.vnode.el=n.el=r,e=n),n===e)(e=t.vnode).el=r,t=t.parent;else break}n&&n.activeBranch===e&&(n.vnode.el=r)}function wc(e,t,n,r=!1){let i={},a=ln();e.propsDefaults=Object.create(null),Ec(e,t,i,a);for(let t in e.propsOptions[0])t in i||(i[t]=void 0);e.props=n?r?i:Io(i):e.type.props?i:a,e.attrs=a}function Tc(e,t,n,r){let{props:i,attrs:a,vnode:{patchFlag:o}}=e,s=q(i),[c]=e.propsOptions,l=!1;if((r||o>0)&&!(o&16)){if(o&8){let n=e.vnode.dynamicProps;for(let r=0;r<n.length;r++){let o=n[r];if(_c(e.emitsOptions,o))continue;let u=t[o];if(c){if(p(a,o))u!==a[o]&&(a[o]=u,l=!0);else{let t=D(o);i[t]=Dc(c,s,t,u,e,!1)}}else u!==a[o]&&(a[o]=u,l=!0)}}}else{Ec(e,t,i,a)&&(l=!0);let r;for(let a in s)t&&(p(t,a)||(r=oe(a))!==a&&p(t,r))||(c?n&&(n[a]!==void 0||n[r]!==void 0)&&(i[a]=Dc(c,s,a,void 0,e,!0)):delete i[a]);if(a!==s)for(let e in a)t&&p(t,e)||(delete a[e],l=!0)}l&&yo(e.attrs,`set`,``)}function Ec(e,t,n,r){let[a,o]=e.propsOptions,s=!1,c;if(t)for(let i in t){if(te(i))continue;let l=t[i],u;a&&p(a,u=D(i))?!o||!o.includes(u)?n[u]=l:(c||(c={}))[u]=l:_c(e.emitsOptions,i)||i in r&&l===r[i]||(r[i]=l,s=!0)}if(o){let t=q(n),r=c||i;for(let i=0;i<o.length;i++){let s=o[i];n[s]=Dc(a,t,s,r[s],e,!p(r,s))}}return s}function Dc(e,t,n,r,i,a){let o=e[n];if(o!=null){let e=p(o,`default`);if(e&&r===void 0){let e=o.default;if(o.type!==Function&&!o.skipFactory&&v(e)){let{propsDefaults:a}=i;if(n in a)r=a[n];else{let o=Nn(i);r=a[n]=e.call(null,t),o()}}else r=e;i.ce&&i.ce._setProp(n,r)}o[0]&&(a&&!e?r=!1:o[1]&&(r===``||r===oe(n))&&(r=!0))}return r}function Oc(e,t,n=!1){let r=n?dn:t.propsCache,o=r.get(e);if(o)return o;let s=e.props,c={},l=[],d=!1;if(!v(e)){let r=e=>{d=!0;let[n,r]=Oc(e,t,!0);u(c,n),r&&l.push(...r)};!n&&t.mixins.length&&t.mixins.forEach(r),e.extends&&r(e.extends),e.mixins&&e.mixins.forEach(r)}if(!s&&!d)return x(e)&&r.set(e,a),a;if(m(s))for(let e=0;e<s.length;e++){let t=D(s[e]);kc(t)&&(c[t]=i)}else if(s)for(let e in s){let t=D(e);if(kc(t)){let n=s[e],r=c[t]=m(n)||v(n)?{type:n}:u({},n),i=r.type,a=!1,o=!0;if(m(i))for(let e=0;e<i.length;++e){let t=i[e],n=v(t)&&t.name;if(n===`Boolean`){a=!0;break}n===`String`&&(o=!1)}else a=v(i)&&i.name===`Boolean`;r[0]=a,r[1]=o,(a||p(r,`default`))&&l.push(t)}}let f=[c,l];return x(e)&&r.set(e,f),f}function kc(e){return e[0]!==`$`&&!te(e)}function Ac(e){return jc(e)}function jc(e,t){let n=pe();n.__VUE__=!0;let{insert:r,remove:s,patchProp:c,createElement:l,createText:u,createComment:d,setText:f,setElementText:p,parentNode:m,nextSibling:h,setScopeId:g=o,insertStaticContent:_}=e,v=(e,t,n,r=null,i=null,o=null,s=void 0,c=null,l=!!t.dynamicChildren)=>{if(e===t)return;e&&!Kc(e,t)&&(r=ye(e),me(e,i,o,!0),e=null),t.patchFlag===-2&&(l=!1,t.dynamicChildren=null),t.dynamicChildren&&e&&e.dynamicChildren&&e.dynamicChildren.hasOnce&&(t.dynamicChildren===a&&(t.dynamicChildren=[]),t.dynamicChildren.hasOnce=!0);let{type:u,ref:d,shapeFlag:f}=t;switch(u){case Sn:y(e,t,n,r);break;case B:b(e,t,n,r);break;case Cn:e==null&&x(t,n,r,s);break;case z:D(e,t,n,r,i,o,s,c,l);break;default:f&1?w(e,t,n,r,i,o,s,c,l):f&6?ae(e,t,n,r,i,o,s,c,l):(f&64||f&128)&&u.process(e,t,n,r,i,o,s,c,l,be)}d!=null&&i?zs(d,e&&e.ref,o,t||e,!t):d==null&&e&&e.ref!=null&&zs(e.ref,null,o,e,!0)},y=(e,t,n,i)=>{if(e==null)r(t.el=u(t.children),n,i);else{let n=t.el=e.el;t.children!==e.children&&f(n,t.children)}},b=(e,t,n,i)=>{e==null?r(t.el=d(t.children||``),n,i):t.el=e.el},x=(e,t,n,r)=>{[e.el,e.anchor]=_(e.children,t,n,r,e.el,e.anchor)},S=({el:e,anchor:t},n,i)=>{let a;for(;e&&e!==t;)a=h(e),r(e,n,i),e=a;r(t,n,i)},C=({el:e,anchor:t})=>{let n;for(;e&&e!==t;)n=h(e),s(e),e=n;s(t)},w=(e,t,n,r,i,a,o,s,c)=>{if(t.type===`svg`?o=`svg`:t.type===`math`&&(o=`mathml`),e==null)T(t,n,r,i,a,o,s,c);else{let n=e.el&&e.el._isVueCE?e.el:null;try{n&&n._beginPatch(),ne(e,t,i,a,o,s,c)}finally{n&&n._endPatch()}}},T=(e,t,n,i,a,o,s,u)=>{let d,f,{props:m,shapeFlag:h,transition:g,dirs:_}=e;if(d=e.el=l(e.type,o,m&&m.is,m),h&8?p(d,e.children):h&16&&ee(e.children,d,null,i,a,Mc(e,o),s,u),_&&hs(e,null,i,`created`),E(d,e,e.scopeId,s,i),m){for(let e in m)e!==`value`&&!te(e)&&c(d,e,null,m[e],o,i);`value`in m&&c(d,`value`,null,m.value,o),(f=m.onVnodeBeforeMount)&&nl(f,i,e)}_&&hs(e,null,i,`beforeMount`);let v=Pc(a,g);v?g.beforeEnter(d):g&&!g.persisted&&(d[xn]=!0),r(d,t,n),((f=m&&m.onVnodeMounted)||v||_)&&R(()=>{try{f&&nl(f,i,e),v&&g.enter(d),_&&hs(e,null,i,`mounted`)}finally{}},a)},E=(e,t,n,r,i)=>{if(n&&g(e,n),r)for(let t=0;t<r.length;t++)g(e,r[t]);if(i){let n=i.subTree;if(t===n||bn(n.type)&&(n.ssContent===t||n.ssFallback===t)){let t=i.vnode;E(e,t,t.scopeId,t.slotScopeIds,i.parent)}}},ee=(e,t,n,r,i,a,o,s,c=0)=>{for(let l=c;l<e.length;l++){let c=e[l]=s?$c(e[l]):Qc(e[l]);v(null,c,t,n,r,i,a,o,s)}},ne=(e,t,n,r,a,o,s)=>{let l=t.el=e.el,{patchFlag:u,dynamicChildren:d,dirs:f}=t;u|=e.patchFlag&16;let m=e.props||i,h=t.props||i,g;if(n&&Nc(n,!1),(g=h.onVnodeBeforeUpdate)&&nl(g,n,t,e),f&&hs(t,e,n,`beforeUpdate`),n&&Nc(n,!0),d&&(!e.dynamicChildren||e.dynamicChildren.length!==d.length)&&(u=0,s=!1,d=null),(m.innerHTML&&h.innerHTML==null||m.textContent&&h.textContent==null)&&p(l,``),d?re(e.dynamicChildren,d,l,n,r,Mc(t,a),o):s||le(e,t,l,null,n,r,Mc(t,a),o,!1),u>0){if(u&16)ie(l,m,h,n,a);else if(u&2&&m.class!==h.class&&c(l,`class`,null,h.class,a),u&4&&c(l,`style`,m.style,h.style,a),u&8){let e=t.dynamicProps;for(let t=0;t<e.length;t++){let r=e[t],i=m[r],o=h[r];(o!==i||r===`value`)&&c(l,r,i,o,a,n)}}u&1&&e.children!==t.children&&p(l,t.children)}else!s&&d==null&&ie(l,m,h,n,a);((g=h.onVnodeUpdated)||f)&&R(()=>{g&&nl(g,n,t,e),f&&hs(t,e,n,`updated`)},r)},re=(e,t,n,r,i,a,o)=>{for(let s=0;s<t.length;s++){let c=e[s],l=t[s],u=c.el||zc(c),d=u&&(c.type===z||!Kc(c,l)||c.shapeFlag&198)?m(u):n;v(c,l,d,null,r,i,a,o,!0)}},ie=(e,t,n,r,a)=>{if(t!==n){if(t!==i)for(let i in t)!te(i)&&!(i in n)&&c(e,i,t[i],null,a,r);for(let i in n){if(te(i))continue;let o=n[i],s=t[i];o!==s&&i!==`value`&&c(e,i,s,o,a,r)}`value`in n&&c(e,`value`,t.value,n.value,a)}},D=(e,t,n,i,a,o,s,c,l)=>{let d=t.el=e?e.el:u(``),f=t.anchor=e?e.anchor:u(``),{patchFlag:p,dynamicChildren:m,slotScopeIds:h}=t;h&&(c=c?c.concat(h):h),e==null?(r(d,n,i),r(f,n,i),ee(t.children||[],n,f,a,o,s,c,l)):p>0&&p&64&&m&&e.dynamicChildren&&e.dynamicChildren.length===m.length?(re(e.dynamicChildren,m,n,a,o,s,c),(t.key!=null||a&&t===a.subTree)&&Fc(e,t,!0)):le(e,t,n,f,a,o,s,c,l)},ae=(e,t,n,r,i,a,o,s,c)=>{t.slotScopeIds=s,e==null?t.shapeFlag&512?i.ctx.activate(t,n,r,o,c):oe(t,n,r,i,a,o,c):O(e,t,c)},oe=(e,t,n,r,i,a,o)=>{let s=e.component=il(e,r,i);if(It(e)&&(s.ctx.renderer=be),ol(s,!1,o),s.asyncDep){if(i&&i.registerDep(s,se,o,a),!e.el){let r=s.subTree=H(B);b(null,r,t,n),e.placeholder=r.el}}else se(s,e,t,n,i,a,o)},O=(e,t,n)=>{let r=t.component=e.component;if(bc(e,t,n)){if(r.asyncDep&&!r.asyncResolved){t.el=e.el,t.placeholder=e.placeholder,k(r,t,n);return}r.next=t,r.update()}else t.el=e.el,t.placeholder=e.placeholder,r.vnode=t},se=(e,t,n,r,i,a,o)=>{let s=()=>{if(e.isMounted){let{next:t,bu:n,u:r,parent:s,vnode:c}=e;{let n=Lc(e);if(n){t&&(t.el=c.el,k(e,t,o)),n.asyncDep.then(()=>{let t=()=>{e.job.flags&8||(i&&i.pendingBranch?R(t,i):l())};t.flags=48,R(t,i)});return}}let u=t,d;Nc(e,!1),t?(t.el=c.el,k(e,t,o)):t=c,n&&ce(n),(d=t.props&&t.props.onVnodeBeforeUpdate)&&nl(d,s,t,c),Nc(e,!0);let f=vc(e),p=e.subTree;e.subTree=f,v(p,f,m(p.el||zc(p)),ye(p),e,i,a),t.el=f.el,u===null&&Cc(e,f.el),r&&R(r,i),(d=t.props&&t.props.onVnodeUpdated)&&R(()=>nl(d,s,t,c),i)}else{let o,{el:s,props:c}=t,{bm:l,m:u,parent:d,root:f,type:p}=e,m=Ft(t);if(Nc(e,!1),l&&ce(l),!m&&(o=c&&c.onVnodeBeforeMount)&&nl(o,d,t),Nc(e,!0),s&&j){let t=()=>{e.subTree=vc(e),j(s,e.subTree,e,i,null)};m&&p.__asyncHydrate?p.__asyncHydrate(s,e,t):t()}else{f.ce&&f.ce._hasShadowRoot()&&f.ce._injectChildStyle(p,e.parent?e.parent.type:void 0);let o=e.subTree=vc(e);v(null,o,n,r,e,i,a),t.el=o.el}if(u&&R(u,i),!m&&(o=c&&c.onVnodeMounted)){let e=t;R(()=>nl(o,d,e),i)}(t.shapeFlag&256||d&&Ft(d.vnode)&&d.vnode.shapeFlag&256)&&e.a&&R(e.a,i),e.isMounted=!0,t=n=r=null}};e.scope.on();let c=e.effect=new we(s);e.scope.off();let l=e.update=c.run.bind(c),u=e.job=c.runIfDirty.bind(c);u.i=e,u.id=e.uid,c.scheduler=()=>as(u),Nc(e,!0),l()},k=(e,t,n)=>{t.component=e;let r=e.vnode.props;e.vnode=t,e.next=null,Tc(e,t.props,r,n),yn(e,t.children,n),ho(),cs(e),go()},le=(e,t,n,r,i,a,o,s,c=!1)=>{let l=e&&e.children,u=e?e.shapeFlag:0,d=t.children,{patchFlag:f,shapeFlag:m}=t;if(f>0){if(f&128){de(l,d,n,r,i,a,o,s,c);return}if(f&256){ue(l,d,n,r,i,a,o,s,c);return}}m&8?(u&16&&ve(l,i,a),d!==l&&p(n,d)):u&16?m&16?de(l,d,n,r,i,a,o,s,c):ve(l,i,a,!0):(u&8&&p(n,``),m&16&&ee(d,n,r,i,a,o,s,c))},ue=(e,t,n,r,i,o,s,c,l)=>{e=e||a,t=t||a;let u=e.length,d=t.length,f=Math.min(u,d),p=0;for(;p<f;p++){let r=t[p]=l?$c(t[p]):Qc(t[p]);v(e[p],r,n,null,i,o,s,c,l)}u>d?ve(e,i,o,!0,!1,f):ee(t,n,r,i,o,s,c,l,f)},de=(e,t,n,r,i,o,s,c,l)=>{let u=0,d=t.length,f=e.length-1,p=d-1;for(;u<=f&&u<=p;){let r=e[u],a=t[u]=l?$c(t[u]):Qc(t[u]);if(Kc(r,a))v(r,a,n,null,i,o,s,c,l);else break;u++}for(;u<=f&&u<=p;){let r=e[f],a=t[p]=l?$c(t[p]):Qc(t[p]);if(Kc(r,a))v(r,a,n,null,i,o,s,c,l);else break;f--,p--}if(u>f){if(u<=p){let e=p+1,a=e<d?t[e].el:r;for(;u<=p;)v(null,t[u]=l?$c(t[u]):Qc(t[u]),n,a,i,o,s,c,l),u++}}else if(u>p)for(;u<=f;)me(e[u],i,o,!0),u++;else{let m=u,h=u,g=new Map;for(u=h;u<=p;u++){let e=t[u]=l?$c(t[u]):Qc(t[u]);e.key!=null&&g.set(e.key,u)}let _,y=0,b=p-h+1,x=!1,S=0,C=Array(b);for(u=0;u<b;u++)C[u]=0;for(u=m;u<=f;u++){let r=e[u];if(y>=b){me(r,i,o,!0);continue}let a;if(r.key!=null)a=g.get(r.key);else for(_=h;_<=p;_++)if(C[_-h]===0&&Kc(r,t[_])){a=_;break}a===void 0?me(r,i,o,!0):(C[a-h]=u+1,a>=S?S=a:x=!0,v(r,t[a],n,null,i,o,s,c,l),y++)}let w=x?Ic(C):a;for(_=w.length-1,u=b-1;u>=0;u--){let e=h+u,a=t[e],f=t[e+1],p=e+1<d?f.el||zc(f):r;C[u]===0?v(null,a,n,p,i,o,s,c,l):x&&(_<0||u!==w[_]?fe(a,n,p,2):_--)}}},fe=(e,t,n,i,a=null)=>{let{el:o,type:c,transition:l,children:u,shapeFlag:d}=e;if(d&6)fe(e.component.subTree,t,n,i);else if(d&128)e.suspense.move(t,n,i);else if(d&64)c.move(e,t,n,be);else if(c===z){r(o,t,n);for(let e=0;e<u.length;e++)fe(u[e],t,n,i);r(e.anchor,t,n)}else if(c===Cn)S(e,t,n);else if(i!==2&&d&1&&l){if(i===0)l.persisted&&!o[I]?r(o,t,n):(l.beforeEnter(o),r(o,t,n),R(()=>l.enter(o),a));else{let{leave:i,delayLeave:a,afterLeave:c}=l,u=()=>{e.ctx.isUnmounted?s(o):r(o,t,n)},d=()=>{let e=o._isLeaving||!!o[I];o._isLeaving&&o[I](!0),l.persisted&&!e?u():i(o,()=>{u(),c&&c()})};a?a(o,u,d):d()}}else r(o,t,n)},me=(e,t,n,r=!1,i=!1)=>{let{type:a,props:o,ref:s,children:c,dynamicChildren:l,shapeFlag:u,patchFlag:d,dirs:f,cacheIndex:p,memo:m}=e;if((d===-2||l&&l.hasOnce)&&(i=!1),s!=null&&(ho(),zs(s,null,n,e,!0),go()),p==null||e.ctx&&e.ctx!==t||(t.renderCache[p]=void 0),u&256&&t.ctx.deactivate(e))return;let h=u&1&&f,g=!Ft(e),_;if(g&&(_=o&&o.onVnodeBeforeUnmount)&&nl(_,t,e),u&6)_e(e.component,n,r);else{if(u&128){e.suspense.unmount(n,r);return}h&&hs(e,null,t,`beforeUnmount`),u&64?e.type.remove(e,t,n,be,r):l&&!l.hasOnce&&(a!==z||d>0&&d&64)?ve(l,t,n,!1,!0):(a===z&&d&384||!i&&u&16)&&ve(c,t,n),r&&he(e)}let v=m!=null&&p==null;(g&&(_=o&&o.onVnodeUnmounted)||h||v)&&R(()=>{_&&nl(_,t,e),h&&hs(e,null,t,`unmounted`),v&&(e.el=null)},n)},he=e=>{let{type:t,el:n,anchor:r,transition:i}=e,a=t===z;if(a&&!i){ge(n,r);return}if(t===Cn){C(e),i&&!i.persisted&&i.afterLeave&&i.afterLeave();return}let o=a?Fs(e):e,c=()=>{a?m(n)&&ge(n,r):s(n),i&&!i.persisted&&i.afterLeave&&i.afterLeave()};if(o&&o.shapeFlag&1&&i&&!i.persisted){let{leave:e,delayLeave:t}=i,n=o.el,r=()=>e(n,c);t?t(n,c,r):r()}else c()},ge=(e,t)=>{let n;for(;e!==t;)n=h(e),s(e),e=n;s(t)},_e=(e,t,n)=>{let{bum:r,scope:i,job:a,subTree:o,um:s,m:c,a:l}=e;Rc(c),Rc(l),r&&ce(r),i.stop(),a?(a.flags|=8,me(o,e,t,n)):o&&(o.transition=e.vnode.transition,me(o,e,t,n)),s&&R(s,t);let u=()=>{e.isUnmounted=!0};u.flags=16,R(u,t)},ve=(e,t,n,r=!1,i=!1,a=0)=>{for(let o=a;o<e.length;o++)me(e[o],t,n,r,i)},ye=e=>{if(e.shapeFlag&6)return ye(e.component.subTree);if(e.shapeFlag&128)return e.suspense.next();let t=h(e.anchor||e.el),n=t&&t[St];return n?h(n):t},A=(e,t,n)=>{us(()=>{e==null?t._vnode&&me(t._vnode,null,null,!0):v(t._vnode||null,e,t,null,null,null,n),t._vnode=e},e&&t._vnode?void 0:e&&e.component?e.component.uid:rl())},be={p:v,um:me,m:fe,r:he,mt:oe,mc:ee,pc:le,pbc:re,n:ye,o:e},xe,j;return t&&([xe,j]=t(be)),{render:A,hydrate:xe,createApp:mc(A,xe)}}function Mc({type:e,props:t},n){return n===`svg`&&e===`foreignObject`||n===`mathml`&&e===`annotation-xml`&&t&&t.encoding&&t.encoding.includes(`html`)?void 0:n}function Nc({effect:e,job:t},n){n?(e.flags|=32,t.flags|=4):(e.flags&=-33,t.flags&=-5)}function Pc(e,t){return(!e||e&&!e.pendingBranch)&&t&&!t.persisted}function Fc(e,t,n=!1){let r=e.children,i=t.children;if(m(r)&&m(i))for(let e=0;e<r.length;e++){let t=r[e],a=i[e];a.shapeFlag&1&&!a.dynamicChildren&&((a.patchFlag<=0||a.patchFlag===32)&&(a=i[e]=$c(i[e]),a.el=t.el),!n&&a.patchFlag!==-2&&Fc(t,a)),a.type===Sn&&(a.patchFlag===-1&&(a=i[e]=$c(a)),a.el=t.el),a.type===B&&!a.el&&(a.el=t.el)}}function Ic(e){let t=e.slice(),n=[0],r,i,a,o,s,c=e.length;for(r=0;r<c;r++){let c=e[r];if(c!==0){if(i=n[n.length-1],e[i]<c){t[r]=i,n.push(r);continue}for(a=0,o=n.length-1;a<o;)s=a+o>>1,e[n[s]]<c?a=s+1:o=s;c<e[n[a]]&&(a>0&&(t[r]=n[a-1]),n[a]=r)}}for(a=n.length,o=n[a-1];a-->0;)n[a]=o,o=t[o];return n}function Lc(e){let t=e.subTree.component;if(t)return t.asyncDep&&!t.asyncResolved?t:Lc(t)}function Rc(e){if(e)for(let t=0;t<e.length;t++)e[t].flags|=8}function zc(e){if(e.placeholder)return e.placeholder;let t=e.component;if(t)return zc(t.subTree);let n=e.suspense;return n&&n.activeBranch?zc(n.activeBranch):null}function Bc(e,t){t&&t.pendingBranch?m(e)?t.effects.push(...e):t.effects.push(e):ss(e)}function X(e=!1){wn.push(V=e?null:[])}function Vc(){wn.pop(),V=wn[wn.length-1]||null}function Hc(e,t=!1){Tn+=e,e<0&&V&&t&&(V.hasOnce=!0)}function Uc(e){return e.dynamicChildren=Tn>0?V||a:null,Vc(),Tn>0&&V&&V.push(e),e}function Z(e,t,n,r,i,a){return Uc(Q(e,t,n,r,i,a,!0))}function Wc(e,t,n,r,i){return Uc(H(e,t,n,r,i,!0))}function Gc(e){return e?e.__v_isVNode===!0:!1}function Kc(e,t){return e.type===t.type&&e.key===t.key}function Q(e,t=null,n=null,r=0,i=null,a=e===z?0:1,o=!1,s=!1){let c={__v_isVNode:!0,__v_skip:!0,type:e,props:t,key:t&&En(t),ref:t&&Dn(t),scopeId:vt,slotScopeIds:null,children:n,component:null,suspense:null,ssContent:null,ssFallback:null,dirs:null,transition:null,el:null,anchor:null,target:null,targetStart:null,targetAnchor:null,staticCount:0,shapeFlag:a,patchFlag:r,dynamicProps:i,dynamicChildren:null,appContext:null,ctx:F};return s?(el(c,n),a&128&&e.normalize(c)):n&&(c.shapeFlag|=y(n)?8:16),Tn>0&&!o&&V&&(c.patchFlag>0||a&6)&&c.patchFlag!==32&&V.push(c),c}function qc(e,t=null,n=null,r=0,i=null,a=!1){if(e&&e!==Jt||(e=B),Gc(e)){let r=Yc(e,t,!0);return n&&el(r,n),Tn>0&&!a&&V&&(r.shapeFlag&6?V[V.indexOf(e)]=r:V.push(r)),r.patchFlag=-2,r}if(pl(e)&&(e=e.__vccOpts),t){t=Jc(t);let{class:e,style:n}=t;e&&!y(e)&&(t.class=Ja(e)),x(n)&&(Ho(n)&&!m(n)&&(n=u({},n)),t.style=Ka(n))}let o=y(e)?1:bn(e)?128:Ct(e)?64:x(e)?4:v(e)?2:0;return Q(e,t,n,r,i,o,a,!0)}function Jc(e){return e?Ho(e)?u({},e):un(e)?u({},e[Rn]||e):e:null}function Yc(e,t,n=!1,r=!1){let{props:i,ref:a,patchFlag:o,children:s,transition:c}=e,l=t?tl(i||{},t):i,u={__v_isVNode:!0,__v_skip:!0,type:e.type,props:l,key:l&&En(l),ref:t&&t.ref?n&&a?m(a)?a.concat(Dn(t)):[a,Dn(t)]:Dn(t):a,scopeId:e.scopeId,slotScopeIds:e.slotScopeIds,children:s,target:e.target,targetStart:e.targetStart,targetAnchor:e.targetAnchor,staticCount:e.staticCount,shapeFlag:e.shapeFlag,patchFlag:t&&e.type!==z?o===-1?16:o|16:o,dynamicProps:e.dynamicProps,dynamicChildren:e.dynamicChildren,appContext:e.appContext,dirs:e.dirs,transition:c,component:e.component,suspense:e.suspense,ssContent:e.ssContent&&Yc(e.ssContent),ssFallback:e.ssFallback&&Yc(e.ssFallback),placeholder:e.placeholder,el:e.el,anchor:e.anchor,ctx:e.ctx,ce:e.ce,cacheIndex:e.cacheIndex};return c&&r&&Ns(u,c.clone(u)),u}function Xc(e=` `,t=0){return H(Sn,null,e,t)}function Zc(e,t){let n=H(Cn,null,e);return n.staticCount=t,n}function $(e=``,t=!1){return t?(X(),Wc(B,null,e)):H(B,null,e)}function Qc(e){return e==null||typeof e==`boolean`?H(B):m(e)?H(z,null,e.slice()):Gc(e)?$c(e):H(Sn,null,String(e))}function $c(e){return e.el===null&&e.patchFlag!==-1||e.memo?e:Yc(e)}function el(e,t){let n=0,{shapeFlag:r}=e;if(t==null)t=null;else if(m(t))n=16;else if(typeof t==`object`){if(r&65){let n=t.default;n&&(n._c&&(n._d=!1),el(e,n()),n._c&&(n._d=!0));return}{n=32;let r=t._;!r&&!un(t)?t._ctx=F:r===3&&F&&(F.slots._===1?t._=1:(t._=2,e.patchFlag|=1024))}}else if(v(t)){if(r&65){el(e,{default:t});return}t={default:t,_ctx:F},n=32}else t=String(t),r&64?(n=16,t=[Xc(t)]):n=8;e.children=t,e.shapeFlag|=n}function tl(...e){let t={};for(let n=0;n<e.length;n++){let r=e[n];for(let e in r)if(e===`class`)t.class!==r.class&&(t.class=Ja([t.class,r.class]));else if(e===`style`)t.style=Ka([t.style,r.style]);else if(c(e)){let n=t[e],i=r[e];i&&n!==i&&!(m(n)&&n.includes(i))?t[e]=n?[].concat(n,i):i:i==null&&n==null&&!l(e)&&(t[e]=i)}else e!==``&&(t[e]=r[e])}return t}function nl(e,t,n,r=null){es(e,t,7,[n,r])}function rl(){return kn}function il(e,t,n){let r=e.type,a=(t?t.appContext:e.appContext)||On,o={uid:kn++,vnode:e,type:r,parent:t,appContext:a,root:null,next:null,subTree:null,effect:null,update:null,job:null,scope:new Se(!0),render:null,proxy:null,exposed:null,exposeProxy:null,withProxy:null,provides:t?t.provides:Object.create(a.provides),ids:t?t.ids:[``,0,0],accessCache:null,renderCache:[],components:null,directives:null,propsOptions:Oc(r,a),emitsOptions:gc(r,a),emit:null,emitted:null,propsDefaults:i,inheritAttrs:r.inheritAttrs,ctx:i,data:i,props:i,attrs:i,slots:i,refs:i,setupState:i,setupContext:null,suspense:n,suspenseId:n?n.pendingId:0,asyncDep:null,asyncResolved:!1,isMounted:!1,isUnmounted:!1,isDeactivated:!1,bc:null,c:null,bm:null,m:null,bu:null,u:null,um:null,bum:null,da:null,a:null,rtg:null,rtc:null,ec:null,sp:null};return o.ctx={_:o},o.root=t?t.root:o,o.emit=hc.bind(null,o),e.ce&&e.ce(o),o}function al(e){return e.vnode.shapeFlag&4}function ol(e,t=!1,n=!1){t&&Mn(t);let{props:r,children:i}=e.vnode,a=al(e);wc(e,r,a,t),vn(e,i,n||t);let o=a?sl(e,t):void 0;return t&&Mn(!1),o}function sl(e,t){let n=e.type;e.accessCache=Object.create(null),e.proxy=new Proxy(e.ctx,Qt);let{setup:r}=n;if(r){ho();let n=e.setupContext=r.length>1?ul(e):null,i=Nn(e),a=$o(r,e,0,[e.props,n]),o=S(a);if(go(),i(),(o||e.sp)&&!Ft(e)&&Ls(e),o){if(a.then(Pn,Pn),t)return a.then(n=>{Mn(!0);try{cl(e,n,t)}finally{Mn(!1)}}).catch(t=>{ts(t,e,0,void 0,!0),e.ssrRender=(e,t)=>t(`<!---->`)});e.asyncDep=a}else cl(e,a,t)}else ll(e,t)}function cl(e,t,n){v(t)?e.type.__ssrInlineRender?e.ssrRender=t:e.render=t:x(t)&&(e.setupState=Jo(t)),ll(e,n)}function ll(e,t,n){let r=e.type;if(!e.render){if(!t&&In&&!r.render){let t=r.template||ac(e).template;if(t){let{isCustomElement:n,compilerOptions:i}=e.appContext.config,{delimiters:a,compilerOptions:o}=r;r.render=In(t,u(u({isCustomElement:n,delimiters:a},i),o))}}e.render=r.render||o,Ln&&Ln(e)}{let t=Nn(e);ho();try{tc(e)}finally{go(),t()}}}function ul(e){return{attrs:new Proxy(e.attrs,zn),slots:e.slots,emit:e.emit,expose:t=>{e.exposed=t||{}}}}function dl(e){return e.exposed?e.exposeProxy||(e.exposeProxy=new Proxy(Jo(Uo(e.exposed)),{get(t,n){if(n in t)return t[n];if(n in Xt)return Xt[n](e)},has(e,t){return t in e||t in Xt}})):e.proxy}function fl(e,t=!0){return v(e)?e.displayName||e.name:e.name||t&&e.__name}function pl(e){return v(e)&&`__vccOpts`in e}function ml(e,t,n){try{Hc(-1);let r=arguments.length;return r===2?x(t)&&!m(t)?Gc(t)?H(e,null,[t]):H(e,t):H(e,null,t):(r>3?n=Array.prototype.slice.call(arguments,2):r===3&&Gc(n)&&(n=[n]),H(e,t,n))}finally{Hc(1)}}function hl(e){let t={};for(let n in e)n in $n||(t[n]=e[n]);if(e.css===!1)return t;let{name:n=`v`,type:r,duration:i,enterFromClass:a=`${n}-enter-from`,enterActiveClass:o=`${n}-enter-active`,enterToClass:s=`${n}-enter-to`,appearFromClass:c=a,appearActiveClass:l=o,appearToClass:d=s,leaveFromClass:f=`${n}-leave-from`,leaveActiveClass:p=`${n}-leave-active`,leaveToClass:m=`${n}-leave-to`}=e,h=gl(i),g=h&&h[0],_=h&&h[1],{onBeforeEnter:v,onEnter:y,onEnterCancelled:b,onLeave:x,onLeaveCancelled:S,onBeforeAppear:C=v,onAppear:w=y,onAppearCancelled:T=b}=t,E=(e,t,n,r)=>{e._enterResolve=void 0,e._enterCancelled=r,yl(e,t?d:s),yl(e,t?l:o),n&&n()},ee=(e,t)=>{e._leaveResolve=void 0,e._isLeaving=!1,yl(e,f),yl(e,m),yl(e,p),t&&t()},te=e=>(t,n)=>{let i=e?w:y,o=()=>{t._enterResolve===o&&E(t,e,n)};t._enterResolve=o,rr(i,[t,o]),bl(()=>{yl(t,e?c:a),t._enterResolve===o&&(vl(t,e?d:s),ir(i)||xl(t,r,g,o))})};return u(t,{onBeforeEnter(e){rr(v,[e]),vl(e,a),vl(e,o)},onBeforeAppear(e){rr(C,[e]),vl(e,c),vl(e,l)},onEnter:te(!1),onAppear:te(!0),onLeave(e,t){e._isLeaving=!0;let n=()=>{e._leaveResolve===n&&ee(e,t)};e._leaveResolve=n,vl(e,f),e._enterCancelled?(vl(e,p),Tl(e)):(Tl(e),vl(e,p)),bl(()=>{e._leaveResolve===n&&(yl(e,f),vl(e,m),ir(x)||xl(e,r,_,n))}),rr(x,[e,n])},onEnterCancelled(e){E(e,!1,void 0,!0),rr(b,[e])},onAppearCancelled(e){E(e,!0,void 0,!0),rr(T,[e])},onLeaveCancelled(e){ee(e),rr(S,[e])}})}function gl(e){if(e==null)return null;if(x(e))return[_l(e.enter),_l(e.leave)];{let t=_l(e);return[t,t]}}function _l(e){return de(e)}function vl(e,t){t.split(/\s+/).forEach(t=>t&&e.classList.add(t)),(e[Qn]||(e[Qn]=new Set)).add(t)}function yl(e,t){t.split(/\s+/).forEach(t=>t&&e.classList.remove(t));let n=e[Qn];n&&(n.delete(t),n.size||(e[Qn]=void 0))}function bl(e){requestAnimationFrame(()=>{requestAnimationFrame(e)})}function xl(e,t,n,r){let i=e._endId=++ar,a=()=>{i===e._endId&&r()};if(n!=null)return setTimeout(a,n);let{type:o,timeout:s,propCount:c}=Sl(e,t);if(!o)return r();let l=o+`end`,u=0,d=()=>{e.removeEventListener(l,f),a()},f=t=>{t.target===e&&++u>=c&&d()};setTimeout(()=>{u<c&&d()},s+1),e.addEventListener(l,f)}function Sl(e,t){let n=window.getComputedStyle(e),r=e=>(n[e]||``).split(`, `),i=r(`${Xn}Delay`),a=r(`${Xn}Duration`),o=Cl(i,a),s=r(`${Zn}Delay`),c=r(`${Zn}Duration`),l=Cl(s,c),u=null,d=0,f=0;t===Xn?o>0&&(u=Xn,d=o,f=a.length):t===Zn?l>0&&(u=Zn,d=l,f=c.length):(d=Math.max(o,l),u=d>0?o>l?Xn:Zn:null,f=u?u===Xn?a.length:c.length:0);let p=u===Xn&&/\b(?:transform|all)(?:,|$)/.test(r(`${Xn}Property`).toString());return{type:u,timeout:d,propCount:f,hasTransform:p}}function Cl(e,t){for(;e.length<t.length;)e=e.concat(e);return Math.max(...t.map((t,n)=>wl(t)+wl(e[n])))}function wl(e){return e===`auto`?0:Number(e.slice(0,-1).replace(`,`,`.`))*1e3}function Tl(e){return(e?e.ownerDocument:document).body.offsetHeight}function El(e,t,n){let r=e[Qn];r&&(t=(t?[t,...r]:[...r]).join(` `)),t==null?e.removeAttribute(`class`):n?e.setAttribute(`class`,t):e.className=t}function Dl(e,t){e.style.display=t?e[or]:`none`,e[sr]=!t}function Ol(e,t,n){let r=e.style,i=y(n),a=!1;if(n&&!i){if(t){if(y(t))for(let e of t.split(`;`)){let t=e.slice(0,e.indexOf(`:`)).trim();n[t]==null&&kl(r,t,``)}else for(let e in t)n[e]==null&&kl(r,e,``)}for(let i in n){i===`display`&&(a=!0);let o=n[i];o==null?kl(r,i,``):jl(e,i,!y(t)&&t?t[i]:void 0,o)||kl(r,i,o)}}else if(i){if(t!==n){let e=r[lr];e&&(n+=`;`+e),r.cssText=n,a=ur.test(n)}}else t&&e.removeAttribute(`style`);or in e&&(i&&t===n||(e[or]=a?r.display:``),e[sr]&&(r.display=`none`))}function kl(e,t,n){if(m(n))n.forEach(n=>kl(e,t,n));else if(n==null&&(n=``),t.startsWith(`--`))dr.test(n)?e.setProperty(t,n.replace(dr,``),`important`):e.setProperty(t,n);else{let r=Al(e,t);dr.test(n)?e.setProperty(oe(r),n.replace(dr,``),`important`):e[r]=n}}function Al(e,t){let n=pr[t];if(n)return n;let r=D(t);if(r!==`filter`&&r in e)return pr[t]=r;r=O(r);for(let n=0;n<fr.length;n++){let i=fr[n]+r;if(i in e)return pr[t]=i}return t}function jl(e,t,n,r){return e.tagName===`TEXTAREA`&&(t===`width`||t===`height`)&&y(r)&&n===r}function Ml(e,t,n,r,i,a=ve(t)){r&&t.startsWith(`xlink:`)?n==null?e.removeAttributeNS(mr,t.slice(6,t.length)):e.setAttributeNS(mr,t,n):n==null||a&&!Ya(n)?e.removeAttribute(t):e.setAttribute(t,a?``:b(n)?String(n):n)}function Nl(e,t,n,r,i){if(t===`innerHTML`||t===`textContent`){n!=null&&(e[t]=t===`innerHTML`?Wn(n):n);return}let a=e.tagName;if(t===`value`&&a!==`PROGRESS`&&!a.includes(`-`)){let r=a===`OPTION`?e.getAttribute(`value`)||``:e.value,i=n==null?e.type===`checkbox`?`on`:``:String(n);r===i&&`_value`in e||(e.value=i),n==null&&e.removeAttribute(t),e._value=n;return}let o=!1;if(n===``||n==null){let r=typeof e[t];r===`boolean`?n=Ya(n):n==null&&r===`string`?(n=``,o=!0):r===`number`&&(n=0,o=!0)}try{e[t]=n}catch(e){}o&&e.removeAttribute(i||t)}function Pl(e,t,n,r){e.addEventListener(t,n,r)}function Fl(e,t,n,r){e.removeEventListener(t,n,r)}function Il(e,t,n,r,i=null){let a=e[hr]||(e[hr]={}),o=a[t];if(r&&o)o.value=r;else{let[n,s]=Ll(t);r?Pl(e,n,a[t]=Rl(r,i),s):o&&(Fl(e,n,o,s),a[t]=void 0)}}function Ll(e){let t,n;for(;(n=e.match(gr))&&!_r.test(e);)t||(t={}),e=e.slice(0,e.length-n[1].length),t[n[1].toLowerCase()]=!0;return[e[2]===`:`?e.slice(3):oe(e.slice(2)),t]}function Rl(e,t){let n=e=>{if(!e._vts)e._vts=Date.now();else if(e._vts<=n.attached)return;let r=n.value;if(m(r)){let n=e.stopImmediatePropagation;e.stopImmediatePropagation=()=>{n.call(e),e._stopped=!0};let i=r.slice(),a=[e];for(let n=0;n<i.length&&!e._stopped;n++){let e=i[n];e&&es(e,t,5,a)}}else es(r,t,5,[e])};return n.value=e,n.attached=br(),n}function zl(e,t,n,r){if(r)return!!(t===`innerHTML`||t===`textContent`||t in e&&xr(t)&&v(n));if(t===`spellcheck`||t===`draggable`||t===`translate`||t===`autocorrect`||t===`sandbox`&&e.tagName===`IFRAME`||t===`form`||t===`list`&&e.tagName===`INPUT`||t===`type`&&e.tagName===`TEXTAREA`)return!1;if(t===`width`||t===`height`){let t=e.tagName;if(t===`IMG`||t===`VIDEO`||t===`CANVAS`||t===`SOURCE`)return!1}return xr(t)&&y(n)?!1:t in e}function Bl(e,t){let n=e._def.props;if(!n)return!1;let r=D(t);return Array.isArray(n)?n.some(e=>D(e)===r):Object.keys(n).some(e=>D(e)===r)}function Vl(e){e.target.composing=!0}function Hl(e){let t=e.target;t.composing&&(t.composing=!1,t.dispatchEvent(new Event(`input`)))}function Ul(e,t,n){return t&&(e=e.trim()),n&&(e=ue(e)),e}function Wl(e,{value:t,oldValue:n},r){e._modelValue=t;let i;if(m(t))i=to(t,r.props.value)>-1;else if(g(t))i=t.has(r.props.value);else{if(t===n)return;i=eo(t,Jl(e,!0))}e.checked!==i&&(e.checked=i)}function Gl(e,t,n){if(!n||m(e))return eo(e,t);if(g(e)){if(e.size!==t.length)return!1;for(let n of t)if(!e.has(n))return!1;return!0}return!1}function Kl(e,t,n=!1){let r=e.multiple,i=m(t);if(!r||i||g(t)){for(let a=0,o=e.options.length;a<o;a++){let o=e.options[a],s=ql(o);if(r){if(i){let e=typeof s;o.selected=e===`string`||e===`number`?t.some(e=>String(e)===String(s)):to(t,s)>-1}else o.selected=t.has(s)||n&&typeof s==`string`&&t.has(ue(s))}else if(eo(ql(o),t)){e.selectedIndex!==a&&(e.selectedIndex=a);return}}!r&&e.selectedIndex!==-1&&(e.selectedIndex=-1)}}function ql(e){return`_value`in e?e._value:e.value}function Jl(e,t){let n=t?`_trueValue`:`_falseValue`;return n in e?e[n]:t}function Yl(){return Nr||(Nr=Ac(Mr))}function Xl(e){if(e instanceof SVGElement)return`svg`;if(typeof MathMLElement==`function`&&e instanceof MathMLElement)return`mathml`}function Zl(e){return y(e)?document.querySelector(e):e}function Ql(e,t,n,r,i,a){return X(),Z(`span`,null,[(X(),Z(`svg`,{xmlns:`http://www.w3.org/2000/svg`,class:`svgicon`,role:`img`,"aria-hidden":`true`,viewBox:`0 0 24 24`,width:a.iconwidth,height:a.iconwidth,fill:`none`,stroke:a.stroke,"stroke-width":a.strokewidth,"stroke-linecap":`round`,"stroke-linejoin":`round`},[n.name==`retake`?(X(),Z(z,{key:0},[t[0]||(t[0]=Q(`polyline`,{points:`17 1 21 5 17 9`},null,-1)),t[1]||(t[1]=Q(`path`,{d:`M3 11V9a4 4 0 0 1 4-4h14`},null,-1)),t[2]||(t[2]=Q(`polyline`,{points:`7 23 3 19 7 15`},null,-1)),t[3]||(t[3]=Q(`path`,{d:`M21 13v2a4 4 0 0 1-4 4H3`},null,-1))],64)):n.name==`calendar`?(X(),Z(z,{key:1},[t[4]||(t[4]=Q(`rect`,{x:`3`,y:`4`,width:`18`,height:`18`,rx:`2`,ry:`2`},null,-1)),t[5]||(t[5]=Q(`line`,{x1:`16`,y1:`2`,x2:`16`,y2:`6`},null,-1)),t[6]||(t[6]=Q(`line`,{x1:`8`,y1:`2`,x2:`8`,y2:`6`},null,-1)),t[7]||(t[7]=Q(`line`,{x1:`3`,y1:`10`,x2:`21`,y2:`10`},null,-1))],64)):n.name==`retry`?(X(),Z(z,{key:2},[t[8]||(t[8]=Q(`polyline`,{points:`1 4 1 10 7 10`},null,-1)),t[9]||(t[9]=Q(`path`,{d:`M3.51 15a9 9 0 1 0 2.13-9.36L1 10`},null,-1))],64)):n.name==`alert`?(X(),Z(z,{key:3},[t[10]||(t[10]=Q(`path`,{d:`M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z`},null,-1)),t[11]||(t[11]=Q(`line`,{x1:`12`,y1:`9`,x2:`12`,y2:`13`},null,-1)),t[12]||(t[12]=Q(`line`,{x1:`12`,y1:`17`,x2:`12`,y2:`17`},null,-1))],64)):n.name==`info`?(X(),Z(z,{key:4},[t[13]||(t[13]=Q(`circle`,{cx:`12`,cy:`12`,r:`10`},null,-1)),t[14]||(t[14]=Q(`line`,{x1:`12`,y1:`16`,x2:`12`,y2:`12`},null,-1)),t[15]||(t[15]=Q(`line`,{x1:`12`,y1:`8`,x2:`12`,y2:`8`},null,-1))],64)):n.name==`timer`?(X(),Z(z,{key:5},[t[16]||(t[16]=Q(`circle`,{cx:`12`,cy:`12`,r:`10`},null,-1)),t[17]||(t[17]=Q(`polyline`,{points:`12 6 12 12 16 14`},null,-1))],64)):n.name==`lock`?(X(),Z(z,{key:6},[t[18]||(t[18]=Q(`rect`,{x:`3`,y:`11`,width:`18`,height:`11`,rx:`2`,ry:`2`},null,-1)),t[19]||(t[19]=Q(`path`,{d:`M7 11V7a5 5 0 0 1 10 0v4`},null,-1))],64)):n.name==`square-check`?(X(),Z(z,{key:7},[t[20]||(t[20]=Q(`polyline`,{points:`9 11 12 14 22 4`},null,-1)),t[21]||(t[21]=Q(`path`,{d:`M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11`},null,-1))],64)):n.name==`group`?(X(),Z(z,{key:8},[t[22]||(t[22]=Q(`path`,{d:`M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2`},null,-1)),t[23]||(t[23]=Q(`circle`,{cx:`9`,cy:`7`,r:`4`},null,-1)),t[24]||(t[24]=Q(`path`,{d:`M23 21v-2a4 4 0 0 0-3-3.87`},null,-1)),t[25]||(t[25]=Q(`path`,{d:`M16 3.13a4 4 0 0 1 0 7.75`},null,-1))],64)):n.name==`incorrect`?(X(),Z(`path`,{key:9,stroke:e.colors.wrong,d:`M18 6 L6 18 M6 6 L18 18`},null,8,Lr)):n.name==`correct`?(X(),Z(`polyline`,{key:10,stroke:e.colors.correct,points:`20 6 9 17 4 12`},null,8,Rr)):n.name==`partial`?(X(),Z(`path`,{key:11,stroke:e.colors.partial,d:`M 5.3,10.6 9,14.2 18.5,4.6 21.4,7.4 9,19.8 2.7,13.5 z`},null,8,zr)):n.name==`dot`?(X(),Z(`circle`,{key:12,cx:`12`,cy:`12`,r:`8`,fill:e.colors.neutral},null,8,Br)):n.name==`unattempted`?(X(),Z(`circle`,{key:13,cx:`12`,cy:`12`,r:`8`,fill:e.colors.neutral},null,8,Vr)):n.name==`partattempted`?(X(),Z(`circle`,{key:14,cx:`12`,cy:`12`,r:`8`,stroke:e.colors.neutral},null,8,Hr)):n.name==`print`?(X(),Z(z,{key:15},[t[26]||(t[26]=Q(`polyline`,{points:`6 9 6 2 18 2 18 9`},null,-1)),t[27]||(t[27]=Q(`path`,{d:`M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2`},null,-1)),t[28]||(t[28]=Q(`rect`,{x:`6`,y:`14`,width:`12`,height:`8`},null,-1))],64)):n.name==`left`?(X(),Z(`polyline`,Ur)):n.name==`right`?(X(),Z(`polyline`,Wr)):n.name==`downarrow`?(X(),Z(`polygon`,{key:18,fill:e.colors.dark,"stroke-linecap":`square`,points:`6 6 18 6 12 14`},null,8,Gr)):n.name==`file`?(X(),Z(z,{key:19},[t[29]||(t[29]=Zc(`<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>`,5))],64)):n.name==`close`?(X(),Z(`path`,Kr)):n.name==`message`?(X(),Z(z,{key:21},[t[30]||(t[30]=Q(`path`,{d:`M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z`},null,-1)),t[31]||(t[31]=Q(`polyline`,{points:`22,6 12,13 2,6`},null,-1))],64)):n.name==`forum`?(X(),Z(`path`,qr)):n.name==`video`?(X(),Z(z,{key:23},[t[32]||(t[32]=Q(`rect`,{x:`1`,y:`4`,width:`22`,height:`16`,rx:`2`,ry:`2`},null,-1)),t[33]||(t[33]=Q(`polygon`,{points:`9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02`},null,-1))],64)):n.name==`eqned`?(X(),Z(z,{key:24},[t[34]||(t[34]=Q(`polyline`,{points:`1 10 4 10 7 22 10 2 22 2`},null,-1)),t[35]||(t[35]=Q(`rect`,{x:`14`,y:`7`,width:`6`,height:`12`,rx:`2`,ry:`2`},null,-1))],64)):n.name==`eqnedoff`?(X(),Z(z,{key:25},[t[36]||(t[36]=Q(`polyline`,{points:`1 10 4 10 7 22 10 2 22 2`},null,-1)),t[37]||(t[37]=Q(`rect`,{x:`14`,y:`7`,width:`6`,height:`12`,rx:`2`,ry:`2`},null,-1)),t[38]||(t[38]=Q(`polyline`,{points:`0 2 24 22`},null,-1))],64)):n.name==`more`?(X(),Z(z,{key:26},[Q(`circle`,{fill:a.stroke,cx:`12`,cy:`12`,r:`1`},null,8,Jr),Q(`circle`,{fill:a.stroke,cx:`12`,cy:`4`,r:`1`},null,8,Yr),Q(`circle`,{fill:a.stroke,cx:`12`,cy:`20`,r:`1`},null,8,Xr)],64)):n.name==`clipboard`?(X(),Z(z,{key:27},[t[39]||(t[39]=Q(`path`,{d:`M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2`},null,-1)),t[40]||(t[40]=Q(`rect`,{x:`8`,y:`2`,width:`8`,height:`4`,rx:`1`,ry:`1`},null,-1)),t[41]||(t[41]=Q(`path`,{d:`M 9 12 h 6 M 9 16 h6`},null,-1))],64)):n.name==`extlink`?(X(),Z(z,{key:28},[t[42]||(t[42]=Q(`path`,{d:`M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6`},null,-1)),t[43]||(t[43]=Q(`polyline`,{points:`15 3 21 3 21 9`},null,-1)),t[44]||(t[44]=Q(`line`,{x1:`10`,y1:`14`,x2:`21`,y2:`3`},null,-1))],64)):n.name==`sidebar`?(X(),Z(z,{key:29},[t[45]||(t[45]=Q(`rect`,{x:`3`,y:`3`,width:`18`,height:`18`,rx:`2`,ry:`2`},null,-1)),t[46]||(t[46]=Q(`line`,{x1:`15`,y1:`3`,x2:`15`,y2:`21`},null,-1))],64)):$(``,!0)],8,Ir)),a.alttext.length>0?(X(),Z(`span`,Zr,A(a.alttext),1)):$(``,!0)])}function $l(e,t){return e.exact_completion===!0?t>=1?`correct`:t>0?`partial`:`incorrect`:t>.99?`correct`:t<.01?`incorrect`:`partial`}function eu(e){let{rawscore:t,score:n,points_possible:r}=e;return e.exact_completion===!0&&Number.isFinite(t)&&t>0&&t<1&&Number(r)>0&&(n===0||n===Number(r))&&Math.abs(t*r-n)<=.005+5e-5*r?Math.round(t*1e4)/100:null}function tu(e,t,n,r,i,a){return X(),Z(`ul`,ei,[(X(!0),Z(z,null,Zs(a.penalties,(t,n)=>(X(),Z(`li`,{key:n},A(t.pct)+`% `+A(e.$t(`penalties-`+t.type)),1))),128))])}function nu(e,t,n,r,i,a){return X(),Z(`span`,{onKeydown:t[0]||(t[0]=jr(e=>a.triggerOpen(e,!1),[`esc`])),class:`dropdown-wrap`,onMouseover:t[1]||(t[1]=e=>a.triggerOpen(e,!0)),onMouseleave:t[2]||(t[2]=e=>a.triggerOpen(e,!1)),onTouchstart:t[3]||(t[3]=(...e)=>a.triggerOpen&&a.triggerOpen(...e)),onFocusin:t[4]||(t[4]=e=>a.triggerOpen(e,!0)),onFocusout:t[5]||(t[5]=e=>a.triggerOpen(e,!1)),"aria-describedby":a.showDescribedBy?e.uid:void 0,tabindex:n.tabindex?n.tabindex:void 0},[Qs(e.$slots,`default`),H(nr,{name:`fade`,persisted:``},{default:ps(()=>[ms(Q(`div`,{class:`dropdown-pane tooltip-pane`,ref:`pane`,id:n.tipid?n.tipid:e.uid,role:`tooltip`},A(n.tip),9,ri),[[cr,e.open]])]),_:1})],40,ni)}function ru(e,t,n,r,i,a){return X(),Z(`details`,oi,[Q(`summary`,null,A(n.gradebook?`AI grading`:`AI grading preview`),1),n.gradebook?(X(),Z(`p`,si,`Requesting a suggestion sends the written response and rubric to the configured AI model.`)):$(``,!0),n.parts.length>1?(X(),Z(`label`,ci,[t[5]||(t[5]=Xc(` Part `,-1)),ms(Q(`select`,{"onUpdate:modelValue":t[0]||(t[0]=e=>i.selected=e),disabled:!!i.loading},[(X(!0),Z(z,null,Zs(n.parts,e=>(X(),Z(`option`,{key:e.part,value:e.part},A(e.part+1),9,ui))),128))],8,li),[[Er,i.selected,void 0,{number:!0}]])])):$(``,!0),Q(`button`,{type:`button`,disabled:!!i.loading,onClick:t[1]||(t[1]=(...e)=>a.requestPreview&&a.requestPreview(...e))},A(i.loading===`suggest`?`Getting suggestion…`:n.gradebook?`Suggest grade`:`Preview AI grade`),9,di),Q(`div`,fi,[i.error?(X(),Z(`p`,pi,A(i.error),1)):$(``,!0),i.suggestion?(X(),Z(z,{key:1},[Q(`p`,null,[Q(`strong`,null,A(n.gradebook?`Suggested score`:`Suggested preview score`),1),Xc(` `+A(i.suggestion.points)+` of `+A(i.suggestion.maxPoints)+` points`,1)]),i.suggestion.rubricSource?(X(),Z(`p`,mi,A(i.suggestion.rubricSource),1)):$(``,!0),Q(`ul`,null,[(X(!0),Z(z,null,Zs(i.suggestion.criteria,(e,t)=>(X(),Z(`li`,{key:t},[Q(`strong`,null,A(e.criterion)+` (`+A(e.score)+`/`+A(e.max)+`)`,1),Xc(` `+A(e.evidence),1)]))),128))]),a.approval?$(``,!0):(X(),Z(`p`,hi,A(i.suggestion.feedback),1))],64)):$(``,!0)]),a.approval?(X(),Z(`div`,gi,[Q(`label`,null,[Xc(` Awarded points (maximum `+A(i.suggestion.maxPoints)+`) `,1),ms(Q(`input`,{"onUpdate:modelValue":t[2]||(t[2]=e=>i.points=e),type:`number`,min:`0`,max:i.suggestion.maxPoints,step:`any`,disabled:!!i.loading,required:``},null,8,_i),[[Tr,i.points,void 0,{number:!0}]])]),Q(`label`,null,[t[6]||(t[6]=Xc(` Feedback `,-1)),ms(Q(`textarea`,{"onUpdate:modelValue":t[3]||(t[3]=e=>i.feedback=e),rows:`3`,maxlength:`2000`,disabled:!!i.loading,required:``},null,8,vi),[[Tr,i.feedback]])]),n.unsavedGrades?(X(),Z(`p`,yi,`Save your other gradebook changes before applying this score.`)):$(``,!0),Q(`button`,{type:`button`,disabled:!!i.loading||n.blocked||n.unsavedGrades||!a.canApply,onClick:t[4]||(t[4]=(...e)=>a.applyGrade&&a.applyGrade(...e))},A(i.loading===`apply`?`Applying…`:n.gradebook?`Apply to gradebook`:`Apply to preview`),9,bi)])):$(``,!0)])}function iu(e){let t=e.getElementsByTagName(`iframe`);for(let e of t)e.src&&e.src.match(/enablejsapi/)?e.contentWindow.postMessage(`{"event":"command","func":"pauseVideo"}`,`*`):e.src&&e.src.match(/(youtu|vimeo|screencast)/)&&(e.src=e.src)}function au(e,t,n,r,i,a){return X(),Z(`table`,Si,[t[0]||(t[0]=Q(`caption`,{class:`sr-only`},`Category Scores`,-1)),Q(`thead`,null,[Q(`tr`,null,[Q(`th`,null,A(e.$t(`catlist-category`)),1),Q(`th`,null,A(e.$t(`catlist-score`)),1)])]),Q(`tbody`,null,[(X(!0),Z(z,null,Zs(a.catScores,(t,n)=>(X(),Z(`tr`,{key:n},[Q(`td`,null,A(t.name),1),Q(`td`,null,[Xc(A(t.pct)+`% `,1),Q(`span`,Ci,A(e.$t(`catlist-pts`,{pts:t.tot,poss:t.poss})),1)])]))),128))])])}function ou(e,t,n,r,i,a){let o=qs(`icons`),s=qs(`tooltip-span`),c=qs(`router-link`);return X(),Z(`div`,{class:`menubutton`,onKeyup:t[2]||(t[2]=jr(e=>a.toggleOpen(!1),[`esc`])),onKeydown:[t[3]||(t[3]=jr(kr(e=>a.handleUpDown(-1),[`prevent`]),[`up`])),t[4]||(t[4]=jr(kr(e=>a.handleUpDown(1),[`prevent`]),[`down`])),t[5]||(t[5]=(...e)=>a.handleKeys&&a.handleKeys(...e))],onFocusin:t[6]||(t[6]=(...e)=>a.handleFocus&&a.handleFocus(...e)),onFocusout:t[7]||(t[7]=(...e)=>a.handleBlur&&a.handleBlur(...e))},[H(s,{show:!e.open,tip:n.header,tipid:`mbtip`+n.id},{default:ps(()=>[Q(`button`,{id:n.id,ref:`button`,tabindex:e.open?-1:0,class:Ja({nobutton:!!n.nobutton,"flex-nowrap-center":!0}),"aria-haspopup":`true`,"aria-controls":n.id+`_wrap`,"aria-expanded":e.open?`true`:`false`,"aria-describedby":n.header===``?void 0:`mbtip`+n.id,onClick:t[0]||(t[0]=(...e)=>a.toggleOpen&&a.toggleOpen(...e)),onKeydown:t[1]||(t[1]=jr(kr((...e)=>a.toggleOpen&&a.toggleOpen(...e),[`prevent`]),[`space`]))},[a.hasButton?$(``,!0):Qs(e.$slots,`default`,{option:n.options[n.selected],selected:!0},void 0,void 0,0),a.hasButton?Qs(e.$slots,`button`,{},void 0,void 0,1):$(``,!0),n.noarrow?$(``,!0):(X(),Wc(o,{key:2,class:`mb_downarrow`,name:`downarrow`,size:`micro`}))],42,Ti)]),_:3},8,[`show`,`tip`,`tipid`]),H(nr,{name:`fade`},{default:ps(()=>[e.open?(X(),Z(`ul`,{key:0,role:`menu`,"aria-labelledby":n.id,"aria-activedescendant":n.id+`_`+e.curSelected,id:n.id+`_wrap`,tabindex:`-1`,class:Ja({"menubutton-right":n.position==`right`})},[n.header?(X(),Z(`li`,Di,A(n.header),1)):$(``,!0),(X(!0),Z(z,null,Zs(a.filteredOptions,(t,r)=>(X(),Z(`li`,{key:r,class:Ja({listsubitem:t.subitem})},[t.internallink?(X(),Wc(c,{key:0,to:t.internallink,onClick:a.toggleOpen,onMouseover:t=>e.curSelected=r,id:n.id+`_`+r,class:Ja({"menubutton-focus":r==e.curSelected}),role:`menuitem`,tabindex:`-1`},{default:ps(()=>[a.hasSlot?Qs(e.$slots,`default`,{option:t,selected:!1},void 0,void 0,0):(X(),Z(z,{key:1},[Xc(A(t.label),1)],64))]),_:2},1032,[`to`,`onClick`,`onMouseover`,`id`,`class`])):(X(),Wc(Js(a.getLinkProps(t,r).is),tl({key:1,ref_for:!0},a.getLinkProps(t,r),{onClick:e=>a.linkClick(e,t),onKeydown:jr(e=>a.linkClick(e,t),[`enter`]),onMouseover:t=>e.curSelected=r,id:n.id+`_`+r,class:{"menubutton-focus":r==e.curSelected},role:t.onclick?`menuitem button`:`menuitem`,tabindex:`-1`}),{default:ps(()=>[a.hasSlot?Qs(e.$slots,`default`,{option:t,selected:!1},void 0,void 0,0):(X(),Z(z,{key:1},[Xc(A(t.label),1)],64))]),_:2},1040,[`onClick`,`onKeydown`,`onMouseover`,`id`,`class`,`role`]))],2))),128))],10,Ei)):$(``,!0)]),_:3})],32)}function su(e,t,n,r,i,a){return e.rendered?ms((X(),Z(`div`,{key:0,innerHTML:n.textobj.html,ref:`main`},null,8,ki)),[[cr,e.expanded]]):$(``,!0)}function cu(e,t,n,r,i,a){let o=qs(`inter-question-text`);return a.texts.length>0?(X(),Z(`div`,Mi,[(X(!0),Z(z,null,Zs(a.texts,(e,t)=>(X(),Wc(o,{textobj:e,key:t,active:n.active,class:`questionpane introtext`},null,8,[`textobj`,`active`]))),128))])):$(``,!0)}function lu(e,t){let n=-1,r=e.interquestion_text,i=[];for(let e in t)if(t[e].hasOwnProperty(`text`)){let a=t[e].text;if(JSON.stringify(a)===JSON.stringify(n))for(let t=0;t<a.length;t++)i[i.length-1-t].displayUntil=e;else{for(let t=0;t<a.length;t++)i.push(Object.assign({orig:1e5},r[a[t]])),i[i.length-1].displayBefore=e,i[i.length-1].displayUntil=e;n=a.slice()}}else n=-1;for(let e in r)r[e].hasOwnProperty(`displayBefore`)&&i.push(Object.assign({orig:e},r[e])),r[e].hasOwnProperty(`atend`)&&(i.push(Object.assign({orig:e},r[e])),i[i.length-1].displayBefore=t.length,i[i.length-1].displayUntil=t.length);i.length>0&&(i.sort(function(e,t){return parseInt(e.displayBefore)===parseInt(t.displayBefore)?e.orig-t.orig:e.displayBefore-t.displayBefore}),e.interquestion_text=i)}function uu(e,t){e.interquestion_pages=[];let n=0;for(let t in e.interquestion_text)if(e.interquestion_text[t].displayBefore=parseInt(e.interquestion_text[t].displayBefore),e.interquestion_text[t].displayUntil=parseInt(e.interquestion_text[t].displayUntil),e.interquestion_text[t].forntype=parseInt(e.interquestion_text[t].forntype)>0,e.interquestion_text[t].ispage=parseInt(e.interquestion_text[t].ispage)>0,e.interquestion_text[t].ispage){if(e.interquestion_pages.length>0){let r=[];for(let i=n;i<e.interquestion_text[t].displayBefore;i++)r.push(i);n=e.interquestion_text[t].displayBefore,e.interquestion_pages[e.interquestion_pages.length-1][0].questions=r}e.interquestion_pages.push([e.interquestion_text[t]])}else e.interquestion_pages.length>0&&e.interquestion_pages[e.interquestion_pages.length-1].push(e.interquestion_text[t]);if(e.interquestion_pages.length>0&&t){let r=[];for(let e=n;e<t.length;e++)r.push(e);e.interquestion_pages[e.interquestion_pages.length-1][0].questions=r}else delete e.interquestion_pages}function du(e,t){this._show=this.show.bind(this),this._hide=this.hide.bind(this),this._maintainFocus=this._maintainFocus.bind(this),this._bindKeypress=this._bindKeypress.bind(this),this.container=e,this.dialog=e.querySelector(`dialog, [role="dialog"], [role="alertdialog"]`),this.role=this.dialog.getAttribute(`role`)||`dialog`,this.useDialog=`show`in document.createElement(`dialog`)&&this.dialog.nodeName===`DIALOG`,this._listeners={},this.create(t)}function fu(e){return Array.prototype.slice.call(e)}function pu(e,t){return fu((t||document).querySelectorAll(e))}function mu(e){if(NodeList.prototype.isPrototypeOf(e))return fu(e);if(Element.prototype.isPrototypeOf(e))return[e];if(typeof e==`string`)return pu(e)}function hu(e){var t=gu(e),n=e.querySelector(`[autofocus]`)||t[0];n&&n.focus()}function gu(e){return pu(Pi.join(`,`),e).filter(function(e){return!!(e.offsetWidth||e.offsetHeight||e.getClientRects().length)})}function _u(e,t){var n=gu(e),r=n.indexOf(document.activeElement);t.shiftKey&&r===0?(n[n.length-1].focus(),t.preventDefault()):!t.shiftKey&&r===n.length-1&&(n[0].focus(),t.preventDefault())}function vu(e){var t=fu(e.parentNode.childNodes).filter(function(e){return e.nodeType===1});return t.splice(t.indexOf(e),1),t}function yu(e,t,n,r,i,a){let o=qs(`icons`);return X(),Z(`div`,Ri,[Q(`div`,{class:`dialog-overlay`,tabindex:`-1`,onClick:t[2]||(t[2]=(...e)=>a.clearError&&a.clearError(...e))},[Q(`div`,{class:`dialog`,ref:`dialog`,role:`dialog`,"aria-modal":`true`,"aria-labelledby":`error_hdr`,"aria-describedby":`error_body`,tabindex:`-1`,onClick:t[1]||(t[1]=kr(()=>{},[`stop`]))},[Q(`div`,zi,[Q(`div`,Bi,[H(o,{name:`alert`}),Xc(` `+A(a.errorTitle),1)]),Q(`button`,{type:`button`,class:`plain slim`,"aria-label":e.$t(`close`),onClick:t[0]||(t[0]=(...e)=>a.clearError&&a.clearError(...e))},[H(o,{name:`close`})],8,Vi)]),Q(`div`,Hi,A(a.errorMsg),1)],512)])],512)}function bu(e,t,n,r,i,a){return X(),Z(`div`,Wi,[Q(`div`,Gi,[Q(`div`,{class:`dialog`,ref:`dialog`,role:`alertdialog`,"aria-modal":`true`,"aria-labelledby":`confirm_hdr`,"aria-describedby":`confirm_body`,tabindex:`-1`,onClick:t[2]||(t[2]=kr(()=>{},[`stop`]))},[Q(`div`,Ki,A(e.$t(`confirm-confirm`)),1),Q(`div`,qi,[Q(`p`,null,A(a.confirmBody),1),Q(`div`,Ji,[Q(`button`,{onClick:t[0]||(t[0]=(...e)=>a.doOk&&a.doOk(...e)),class:`primary`,key:`okbtn`},A(a.okMessage),1),a.cancelMessage===``?$(``,!0):(X(),Z(`button`,{key:0,onClick:t[1]||(t[1]=(...e)=>a.doCancel&&a.doCancel(...e)),class:`secondary`},A(a.cancelMessage),1))])])],512)])],512)}function xu(e,t,n){return n===t||n instanceof Zi&&t instanceof Zi&&n.value===t.value||t instanceof Zi&&typeof n==`string`&&n===e.memoizeIntlObject(Intl.PluralRules,t.opts).select(t.value)}function Su(e,t,n){return t[n]?ju(e,t[n].value):(e.reportError(RangeError(`No default`)),new G)}function Cu(e,t){let n=[],r=Object.create(null);for(let i of t)i.type===`narg`?r[i.name]=wu(e,i.value):n.push(wu(e,i));return{positional:n,named:r}}function wu(e,t){switch(t.type){case`str`:return t.value;case`num`:return new Zi(t.value,{minimumFractionDigits:t.precision});case`var`:return Tu(e,t);case`mesg`:return Eu(e,t);case`term`:return Du(e,t);case`func`:return Ou(e,t);case`select`:return ku(e,t);default:return new G}}function Tu(e,{name:t}){let n;if(e.params){if(Object.prototype.hasOwnProperty.call(e.params,t))n=e.params[t];else return new G(`$${t}`)}else if(e.args&&Object.prototype.hasOwnProperty.call(e.args,t))n=e.args[t];else return e.reportError(ReferenceError(`Unknown variable: $${t}`)),new G(`$${t}`);if(n instanceof Xi)return n;switch(typeof n){case`string`:return n;case`number`:return new Zi(n);case`object`:if(Qi.supportsValue(n))return new Qi(n);default:return e.reportError(TypeError(`Variable type not supported: $${t}, ${typeof n}`)),new G(`$${t}`)}}function Eu(e,{name:t,attr:n}){let r=e.bundle._messages.get(t);if(!r)return e.reportError(ReferenceError(`Unknown message: ${t}`)),new G(t);if(n){let i=r.attributes[n];return i?ju(e,i):(e.reportError(ReferenceError(`Unknown attribute: ${n}`)),new G(`${t}.${n}`))}return r.value?ju(e,r.value):(e.reportError(ReferenceError(`No value: ${t}`)),new G(t))}function Du(e,{name:t,attr:n,args:r}){let i=`-${t}`,a=e.bundle._terms.get(i);if(!a)return e.reportError(ReferenceError(`Unknown term: ${i}`)),new G(i);if(n){let t=a.attributes[n];if(t){e.params=Cu(e,r).named;let n=ju(e,t);return e.params=null,n}return e.reportError(ReferenceError(`Unknown attribute: ${n}`)),new G(`${i}.${n}`)}e.params=Cu(e,r).named;let o=ju(e,a.value);return e.params=null,o}function Ou(e,{name:t,args:n}){let r=e.bundle._functions[t];if(!r)return e.reportError(ReferenceError(`Unknown function: ${t}()`)),new G(`${t}()`);if(typeof r!=`function`)return e.reportError(TypeError(`Function ${t}() is not callable`)),new G(`${t}()`);try{let t=Cu(e,n);return r(t.positional,t.named)}catch(n){return e.reportError(n),new G(`${t}()`)}}function ku(e,{selector:t,variants:n,star:r}){let i=wu(e,t);if(i instanceof G)return Su(e,n,r);for(let t of n)if(xu(e,i,wu(e,t.key)))return ju(e,t.value);return Su(e,n,r)}function Au(e,t){if(e.dirty.has(t))return e.reportError(RangeError(`Cyclic reference`)),new G;e.dirty.add(t);let n=[],r=e.bundle._useIsolating&&t.length>1;for(let i of t)if(typeof i==`string`)n.push(e.bundle._transform(i));else{if(e.placeables++,e.placeables>$i)throw e.dirty.delete(t),RangeError(`Too many placeables expanded: ${e.placeables}, max allowed is ${$i}`);r&&n.push(ea),n.push(wu(e,i).toString(e)),r&&n.push(ta)}return e.dirty.delete(t),n.join(``)}function ju(e,t){return typeof t==`string`?e.bundle._transform(t):Au(e,t)}function Mu(e,t){let n=Object.create(null);for(let[r,i]of Object.entries(e))t.includes(r)&&(n[r]=i.valueOf());return n}function Nu(e,t){let n=e[0];if(n instanceof G)return new G(`NUMBER(${n.valueOf()})`);if(n instanceof Zi)return new Zi(n.valueOf(),{...n.opts,...Mu(t,ra)});if(n instanceof Qi)return new Zi(n.toNumber(),{...Mu(t,ra)});throw TypeError(`Invalid argument to NUMBER`)}function Pu(e,t){let n=e[0];if(n instanceof G)return new G(`DATETIME(${n.valueOf()})`);if(n instanceof Qi||n instanceof Zi)return new Qi(n,Mu(t,ia));throw TypeError(`Invalid argument to DATETIME`)}function Fu(e){let t=Array.isArray(e)?e.join(` `):e,n=aa.get(t);return n===void 0&&(n=new Map,aa.set(t,n)),n}function Iu(e,t){return Array.isArray(t)?t.map(t=>Lu(e,t)):Lu(e,t)}function Lu(e,t){for(let n of e)if(n.hasMessage(t))return n;return null}function Ru(e,t){let n=new oa(e,{functions:t._functions,useIsolating:t._useIsolating,transform:t._transform});return n._terms=new Map(t._terms),n._messages=new Map(t._messages),n}function zu(e,t){if(!e)throw Error(`[fluent-vue] ${t}`)}function Bu(e,...t){console.warn(`[fluent-vue] ${e}`,...t)}function*Vu(e,t){for(let n of e)yield*t(n)}function Hu(e,t,n=!1){if(t==null)return e;let r=t.$options??t.type;if(r._fluent!=null)return r._fluent;let i=Uu(e,r.fluent);return!n&&typeof window<`u`&&(r._fluent=i),i}function Uu(e,t){return t==null?e:new Fa(Bn(()=>Pa.from(Vu(e.bundles.value,e=>Object.entries(t).map(([t,n])=>{let r=t.split(/[\s+,]/);if(e.locales.filter(e=>r.includes(e)).length===0)return e;let i=Ru(r,e);return i.addResource(n,{allowOverrides:!0}),i})))),e.options)}function Wu(e){zu(typeof DOMParser<`u`,`DOMParser is not available. Please provide a custom parseMarkup function.`);let t=new DOMParser().parseFromString(e,`text/html`);return Array.from(t.body.childNodes)}function Gu(e){Bu(`Could not find translation for key [${e}]`)}function Ku(e){return e.warnMissing===!0||e.warnMissing==null?Gu:e.warnMissing===!1?()=>{}:e.warnMissing}function qu(e){return{warnMissing:Ku(e),parseMarkup:e.parseMarkup??Wu,mapVariable:e.mapVariable,globalFormatName:e.globals?.functions?.format??`$t`,globalFormatAttrsName:e.globals?.functions?.formatAttrs??`$ta`,directiveName:e.globals?.directive??`t`,componentName:e.globals?.component??`i18n`,componentTag:e.componentTag??`span`}}function Ju(e){return e.replace(La,(e,t)=>t.toUpperCase())}function Yu(e,t){return Is({name:e.componentName,props:{path:{type:String,required:!0},tag:{type:[String,Boolean],default:e.componentTag},args:{type:Object,default:()=>({})},html:{type:Boolean,default:!1},noTag:{type:Boolean,default:!1}},setup(e,{slots:n,attrs:r}){let i=An(),a=Hu(t,i?.vnode?.ctx??i?.proxy?.$vnode?.context),o=Bn(()=>{let t=Object.assign({},e.args,...Object.keys(n).map(e=>({[e]:`\uFFFF\uFFFE${e}\uFFFF`}))),r=a.formatWithAttrs(e.path,t),i=Object.fromEntries(Object.entries(r.attributes).map(([e,t])=>[Ju(e),t]));return{value:r.value,attributes:i}}),s=e=>e?.split(`￿`).map(e=>e.startsWith(`￾`)?n[e.replace(`￾`,``)](o.value.attributes):e),c=e=>{if(e.nodeType===3)return s(e.nodeValue);if(e.nodeType===1){let t=e;return ml(t.nodeName.toLowerCase(),{...Object.fromEntries(Array.from(t.attributes).map(e=>[e.name,e.value]))},Array.from(t.childNodes).map(e=>c(e)))}return Bu(`Unsupported node type: ${e.nodeType}. If you need support for it, please, create an issue in fluent-vue repository.`),[]},l=Bn(()=>!e.html||!Ra.test(o.value.value)?s(o.value.value):a.options.parseMarkup(o.value.value).map(c));return()=>e.tag===!1||e.noTag?l.value:ml(e.tag,{...r},l.value)}})}function Xu(e,t,n=[]){if(n.includes(e))return!0;let r=e.toLowerCase(),i=t.localName;if(za.global.includes(r))return!0;if(za[i]==null)return!1;if(za[i].includes(r))return!0;if(t.namespaceURI===`http://www.w3.org/1999/xhtml`&&i===`input`&&r===`value`){let e=t.type.toLowerCase();if(e===`submit`||e===`button`||e===`reset`)return!0}return!1}function Zu(e,t,n){let r=n.arg;if(r===void 0){Bu(`v-t directive is missing arg with translation key`);return}let i=t.formatWithAttrs(r,n.value);i.hasValue&&(e.textContent=i.value);let a=Object.keys(n.modifiers);for(let[t,n]of Object.entries(i.attributes))Xu(t,e,a)?e.setAttribute(t,n):Bu(`Attribute '${t}' on element <${e.tagName.toLowerCase()}> is not localizable. Remove it from the translation. Translation key: ${r}`)}function Qu(e){return{mounted(t,n){vs(()=>{Zu(t,Hu(e,n.instance),n)})},updated(t,n){Zu(t,Hu(e,n.instance),n)},getSSRProps(t){let n=Hu(e,t.instance);if(t.arg===void 0)return Bu(`v-t directive is missing arg with translation key`),{};let r=n.formatWithAttrs(t.arg,t.value),i=r.attributes;return r.hasValue&&(i.textContent=r.value),i}}}function $u(e){let t=Go(e.bundles),n=qu(e),r=new Fa(t,n);return{get bundles(){return t.value},set bundles(e){t.value=e},mergedWith:e=>Uu(r,e),format:r.format.bind(r),formatAttrs:r.formatAttrs.bind(r),formatWithAttrs:r.formatWithAttrs.bind(r),$t:r.format.bind(r),$ta:r.formatAttrs.bind(r),install(e){{let t=e;t.provide(Ia,r),t.config.globalProperties[n.globalFormatName]=function(e,t){let n=An();return Hu(r,n?.proxy).format(e,t)},t.config.globalProperties[n.globalFormatAttrsName]=function(e,t){let n=An();return Hu(r,n?.proxy).formatAttrs(e,t)},t.directive(n.directiveName,Qu(r))}e.component(n.componentName,Yu(n,r))}}}async function ed(e){let n=await Yi(Object.assign({"./locales/de.ftl":()=>Ni(()=>t.import(`./de-legacy.js?v=BtiyQ09j`),void 0,t.meta.url),"./locales/en.ftl":()=>Ni(()=>Promise.resolve().then(()=>Ba),void 0,t.meta.url)}),`./locales/${e}.ftl?raw`,3),r=new oa(e);r.addResource(new ja(n.default)),Ua.bundles=[r,Ha]}return e({$:Io,B:ml,F:$,G:Zs,H:rs,I:Z,J:ys,K:Qs,L:Xc,N:Q,P:Wc,Q:Wo,U:X,V:_s,W:gs,X:ms,Y:ps,Z:Fo,_:$l,a:uu,et:Go,f:iu,g:eu,i:du,nt:Ja,o:lu,q:qs,rt:Ka,tt:qo,z:Is}),{setters:[],execute:function(){n=Object.defineProperty,r=(e,t)=>{let r=Object.setPrototypeOf({},null);for(var i in e)n(r,i,{get:e[i],enumerable:!0});return t&1||n(r,Symbol.toStringTag,{value:`Module`}),t&2?r:Object.preventExtensions(r)},(function(){let e=document.createElement(`link`).relList;if(e&&e.supports&&e.supports(`modulepreload`))return;for(let e of document.querySelectorAll(`link[rel="modulepreload"]`))n(e);new MutationObserver(e=>{for(let t of e)if(t.type===`childList`)for(let e of t.addedNodes)e.tagName===`LINK`&&e.rel===`modulepreload`&&n(e)}).observe(document,{childList:!0,subtree:!0});function t(e){let t={};return e.integrity&&(t.integrity=e.integrity),e.referrerPolicy&&(t.referrerPolicy=e.referrerPolicy),t.credentials=e.crossOrigin===`use-credentials`?`include`:e.crossOrigin===`anonymous`?`omit`:`same-origin`,t}function n(e){if(e.ep)return;e.ep=!0;let n=t(e);fetch(e.href,n)}})(),i={},a=[],o=()=>{},s=()=>!1,c=e=>e.charCodeAt(0)===111&&e.charCodeAt(1)===110&&(e.charCodeAt(2)>122||e.charCodeAt(2)<97),l=e=>e.startsWith(`onUpdate:`),u=Object.assign,d=(e,t)=>{let n=e.indexOf(t);n>-1&&e.splice(n,1)},f=Object.prototype.hasOwnProperty,p=(e,t)=>f.call(e,t),m=Array.isArray,h=e=>w(e)===`[object Map]`,g=e=>w(e)===`[object Set]`,_=e=>w(e)===`[object Date]`,v=e=>typeof e==`function`,y=e=>typeof e==`string`,b=e=>typeof e==`symbol`,x=e=>typeof e==`object`&&!!e,S=e=>(x(e)||v(e))&&v(e.then)&&v(e.catch),C=Object.prototype.toString,w=e=>C.call(e),T=e=>w(e).slice(8,-1),E=e=>w(e)===`[object Object]`,ee=e=>y(e)&&e!==`NaN`&&e[0]!==`-`&&``+parseInt(e,10)===e,te=Ga(`,key,ref,ref_for,ref_key,onVnodeBeforeMount,onVnodeMounted,onVnodeBeforeUpdate,onVnodeUpdated,onVnodeBeforeUnmount,onVnodeUnmounted`),ne=1e4,re=e=>{let t=Object.create(null),n=0;return r=>{let i=t[r];return i===void 0?(++n>ne&&(t=Object.create(null),n=1),t[r]=e(r)):i}},ie=/-\w/g,D=re(e=>e.replace(ie,e=>e.slice(1).toUpperCase())),ae=/\B([A-Z])/g,oe=re(e=>e.replace(ae,`-$1`).toLowerCase()),O=re(e=>e.charAt(0).toUpperCase()+e.slice(1)),se=re(e=>e?`on${O(e)}`:``),k=(e,t)=>!Object.is(e,t),ce=(e,...t)=>{for(let n=0;n<e.length;n++)e[n](...t)},le=(e,t,n,r=!1)=>{Object.defineProperty(e,t,{configurable:!0,enumerable:!1,writable:r,value:n})},ue=e=>{let t=parseFloat(e);return isNaN(t)?e:t},de=e=>{let t=y(e)?Number(e):NaN;return isNaN(t)?e:t},pe=()=>fe||(fe=typeof globalThis<`u`?globalThis:typeof self<`u`?self:typeof window<`u`?window:typeof global<`u`?global:{}),me=/;(?![^(]*\))/g,he=/:([^]+)/,ge=/"(?:[^"\\]|\\[^])*"|'(?:[^'\\]|\\[^])*'|\\[^]|\/\*[^]*?\*\//g,_e=`itemscope,allowfullscreen,disablepictureinpicture,disableremoteplayback,formnovalidate,ismap,nomodule,novalidate,playsinline,readonly`,ve=Ga(_e),_e+``,ye=e=>!!(e&&e.__v_isRef===!0),e(`it`,A=e=>y(e)?e:e==null?``:m(e)||x(e)&&(e.toString===C||!v(e.toString))?ye(e)?A(e.value):JSON.stringify(e,be,2):String(e)),be=(e,t)=>ye(t)?be(e,t.value):h(t)?{[`Map(${t.size})`]:[...t.entries()].reduce((e,[t,n],r)=>(e[xe(t,r)+` =>`]=n,e),{})}:g(t)?{[`Set(${t.size})`]:[...t.values()].map(e=>xe(e))}:b(t)?xe(t):x(t)&&!m(t)&&!E(t)?String(t):t,xe=(e,t=``)=>{var n;return b(e)?`Symbol(${(n=e.description)==null?t:n})`:e},Se=class{constructor(e=!1){this.detached=e,this._active=!0,this._on=0,this.effects=[],this.cleanups=[],this._isPaused=!1,this._warnOnRun=!0,this.__v_skip=!0,!e&&j&&(j.active?(this.parent=j,this.index=(j.scopes||(j.scopes=[])).push(this)-1):(this._active=!1,this._warnOnRun=!1))}get active(){return this._active}pause(){if(this._active){this._isPaused=!0;let e,t;if(this.scopes){let n=this.scopes.slice();for(e=0,t=n.length;e<t;e++)n[e].pause()}for(e=0,t=this.effects.length;e<t;e++)this.effects[e].pause()}}resume(){if(this._active&&this._isPaused){this._isPaused=!1;let e,t;if(this.scopes){let n=this.scopes.slice();for(e=0,t=n.length;e<t;e++)n[e].resume()}let n=this.effects.slice();for(e=0,t=n.length;e<t;e++)n[e].resume()}}run(e){if(this._active){let t=j;try{return j=this,e()}finally{j=t}}}on(){++this._on===1&&(this.prevScope=j,j=this)}off(){if(this._on>0&&--this._on===0){if(j===this)j=this.prevScope;else{let e=j;for(;e;){if(e.prevScope===this){e.prevScope=this.prevScope;break}e=e.prevScope}}this.prevScope=void 0}}stop(e){if(this._active){this._active=!1;let t,n;for(t=0,n=this.effects.length;t<n;t++)this.effects[t].stop();for(this.effects.length=0,t=0,n=this.cleanups.length;t<n;t++)this.cleanups[t]();if(this.cleanups.length=0,this.scopes){let e=this.scopes.slice();for(t=0,n=e.length;t<n;t++)e[t].stop(!0);this.scopes.length=0}if(!this.detached&&this.parent&&!e){let e=this.parent.scopes.pop();e&&e!==this&&(this.parent.scopes[this.index]=e,e.index=this.index)}this.parent=void 0}}},Ce=new WeakSet,we=class{constructor(e){this.fn=e,this.deps=void 0,this.depsTail=void 0,this.flags=5,this.next=void 0,this.cleanup=void 0,this.scheduler=void 0,j&&(j.active?j.effects.push(this):this.flags&=-2)}pause(){this.flags|=64}resume(){this.flags&64&&(this.flags&=-65,Ce.has(this)&&(Ce.delete(this),this.trigger()))}notify(){this.flags&2&&!(this.flags&32)||this.flags&8||ao(this)}run(){if(!(this.flags&1))return this.fn();this.flags|=2,_o(this),co(this);let e=M,t=Oe;M=this,Oe=!0;try{return this.fn()}finally{lo(this),M=e,Oe=t,this.flags&=-3}}stop(){if(this.flags&1){for(let e=this.deps;e;e=e.nextDep)po(e);this.deps=this.depsTail=void 0,_o(this),this.onStop&&this.onStop(),this.flags&=-2}}trigger(){this.flags&64?Ce.add(this):this.scheduler?this.scheduler():this.runIfDirty()}runIfDirty(){uo(this)&&this.run()}get dirty(){return uo(this)}},Te=0,Oe=!0,ke=[],Ae=0,je=class{constructor(e,t){this.sub=e,this.dep=t,this.version=t.version,this.nextDep=this.prevDep=this.nextSub=this.prevSub=this.prevActiveLink=void 0}},Me=class{constructor(e){this.computed=e,this.version=0,this.activeLink=void 0,this.subs=void 0,this.map=void 0,this.key=void 0,this.sc=0,this.__v_skip=!0}track(e){if(!M||!Oe||M===this.computed)return;let t=this.activeLink;if(t===void 0||t.sub!==M)t=this.activeLink=new je(M,this),M.deps?(t.prevDep=M.depsTail,M.depsTail.nextDep=t,M.depsTail=t):M.deps=M.depsTail=t,vo(t);else if(t.version===-1&&(t.version=this.version,t.nextDep)){let e=t.nextDep;e.prevDep=t.prevDep,t.prevDep&&(t.prevDep.nextDep=e),t.prevDep=M.depsTail,t.nextDep=void 0,M.depsTail.nextDep=t,M.depsTail=t,M.deps===t&&(M.deps=e)}return t}trigger(e){this.version++,Ae++,this.notify(e)}notify(e){oo();try{for(let e=this.subs;e;e=e.prevSub)e.sub.notify()&&e.sub.dep.notify()}finally{so()}}},Ne=new WeakMap,Pe=Symbol(``),Fe=Symbol(``),Ie=Symbol(``),Le=e=>rt(N(e)),Re={__proto__:null,[Symbol.iterator](){return Co(this,Symbol.iterator,So(this))},concat(...e){return bo(this).concat(...e.map(e=>m(e)?bo(e):e))},entries(){let e=So(this);return Co(this,`entries`,t=>(t[1]=e(t[1]),t))},every(e,t){return To(this,`every`,e,t,void 0,arguments)},filter(e,t){return To(this,`filter`,e,t,e=>e.map(So(this)),arguments)},find(e,t){return To(this,`find`,e,t,e=>So(this)(e),arguments)},findIndex(e,t){return To(this,`findIndex`,e,t,void 0,arguments)},findLast(e,t){return To(this,`findLast`,e,t,e=>So(this)(e),arguments)},findLastIndex(e,t){return To(this,`findLastIndex`,e,t,void 0,arguments)},forEach(e,t){return To(this,`forEach`,e,t,void 0,arguments)},includes(...e){return Do(this,`includes`,e)},indexOf(...e){return Do(this,`indexOf`,e)},join(e){return bo(this).join(e)},lastIndexOf(...e){return Do(this,`lastIndexOf`,e)},map(e,t){return To(this,`map`,e,t,void 0,arguments)},pop(){return Oo(this,`pop`)},push(...e){return Oo(this,`push`,e)},reduce(e,...t){return Eo(this,`reduce`,e,t)},reduceRight(e,...t){return Eo(this,`reduceRight`,e,t)},shift(){return Oo(this,`shift`)},some(e,t){return To(this,`some`,e,t,void 0,arguments)},splice(...e){return Oo(this,`splice`,e)},toReversed(){return bo(this).toReversed()},toSorted(e){return bo(this).toSorted(e)},toSpliced(...e){return bo(this).toSpliced(...e)},unshift(...e){return Oo(this,`unshift`,e)},values(){return Co(this,`values`,So(this))}},ze=Array.prototype,Be=Ga(`__proto__,__v_isRef,__isVue`),Ve=new Set(Object.getOwnPropertyNames(Symbol).filter(e=>e!==`arguments`&&e!==`caller`).map(e=>Symbol[e]).filter(b)),He=class{constructor(e=!1,t=!1){this._isReadonly=e,this._isShallow=t}get(e,t,n){if(t===`__v_skip`)return e.__v_skip;let r=this._isReadonly,i=this._isShallow;if(t===`__v_isReactive`)return!r;if(t===`__v_isReadonly`)return r;if(t===`__v_isShallow`)return i;if(t===`__v_raw`)return n===(r?i?nt:tt:i?et:$e).get(e)||Object.getPrototypeOf(e)===Object.getPrototypeOf(n)?e:void 0;let a=m(e);if(!r){let e;if(a&&(e=Re[t]))return e;if(t===`hasOwnProperty`)return ko}let o=Reflect.get(e,t,J(e)?e:n);if((b(t)?Ve.has(t):Be(t))||(r||K(e,`get`,t),i))return o;if(J(o)){let e=a&&ee(t)?o:o.value;return r&&x(e)?Lo(e):e}return x(o)?r?Lo(o):Fo(o):o}},Ue=class extends He{constructor(e=!1){super(!1,e)}set(e,t,n,r){let i=e[t],a=m(e)&&ee(t);if(!this._isShallow){let e=Bo(i);if(!Vo(n)&&!Bo(n)&&(i=q(i),n=q(n)),!a&&J(i)&&!J(n))return e||(i.value=n),!0}let o=a?Number(t)<e.length:p(e,t),s=Reflect.set(e,t,n,J(e)?e:r);return e===q(r)&&s&&(o?k(n,i)&&yo(e,`set`,t,n,i):yo(e,`add`,t,n)),s}deleteProperty(e,t){let n=p(e,t),r=e[t],i=Reflect.deleteProperty(e,t);return i&&n&&yo(e,`delete`,t,void 0,r),i}has(e,t){let n=Reflect.has(e,t);return b(t)&&Ve.has(t)||K(e,`has`,t),n}ownKeys(e){return K(e,`iterate`,m(e)?`length`:Pe),Reflect.ownKeys(e)}},We=class extends He{constructor(e=!1){super(!0,e)}set(e,t){return!0}deleteProperty(e,t){return!0}},Ge=new Ue,Ke=new We,qe=new Ue(!0),Je=e=>e,Ye=e=>Reflect.getPrototypeOf(e),Xe={get:No(!1,!1)},Ze={get:No(!1,!0)},Qe={get:No(!0,!1)},$e=new WeakMap,et=new WeakMap,tt=new WeakMap,nt=new WeakMap,N=e=>x(e)?Fo(e):e,rt=e=>x(e)?Lo(e):e,it=class{constructor(e,t){this.dep=new Me,this.__v_isRef=!0,this.__v_isShallow=!1,this._rawValue=t?e:q(e),this._value=t?e:N(e),this.__v_isShallow=t}get value(){return this.dep.track(),this._value}set value(e){let t=this._rawValue,n=this.__v_isShallow||Vo(e)||Bo(e);e=n?e:q(e),k(e,t)&&(this._rawValue=e,this._value=n?e:N(e),this.dep.trigger())}},at={get:(e,t,n)=>t===`__v_raw`?e:qo(Reflect.get(e,t,n)),set:(e,t,n,r)=>{let i=e[t];return J(i)&&!J(n)?(i.value=n,!0):Reflect.set(e,t,n,r)}},ot=class{constructor(e,t,n){this.fn=e,this.setter=t,this._value=void 0,this.dep=new Me(this),this.__v_isRef=!0,this.deps=void 0,this.depsTail=void 0,this.flags=16,this.globalVersion=Ae-1,this.next=void 0,this.effect=this,this.__v_isReadonly=!t,this.isSSR=n}notify(){if(this.flags|=16,!(this.flags&8)&&M!==this)return ao(this,!0),!0}get value(){let e=this.dep.track();return fo(this),e&&(e.version=this.dep.version),this._value}set value(e){this.setter&&this.setter(e)}},st={},ct=new WeakMap,lt=void 0,P=[],ut=-1,dt=[],ft=null,pt=0,mt=Promise.resolve(),ht=null,gt=!1,_t=e=>e.id==null?e.flags&2?-1:1/0:e.id,F=null,vt=null,yt=Symbol.for(`v-scx`),bt=()=>_s(yt),xt=new WeakMap,St=Symbol(`_vte`),Ct=e=>e.__isTeleport,wt=e=>e&&(e.disabled||e.disabled===``),Tt=e=>e&&(e.defer||e.defer===``),Et=e=>typeof SVGElement<`u`&&e instanceof SVGElement,Dt=e=>typeof MathMLElement==`function`&&e instanceof MathMLElement,Ot=(e,t)=>{let n=e&&e.to;return y(n)?t?t(n):null:n},kt={name:`Teleport`,__isTeleport:!0,process(e,t,n,r,i,a,o,s,c,l){let{mc:u,pc:d,pbc:f,o:{insert:p,querySelector:m,createText:h,createComment:g,parentNode:_}}=l,v=wt(t.props),{dynamicChildren:y}=t,b=(e,t,n)=>{e.shapeFlag&16&&u(e.children,t,n,i,a,o,s,c)},x=(e=t)=>{let n=wt(e.props),r=e.target=Ot(e.props,m),a=Es(r,e,h,p);r&&(o!==`svg`&&Et(r)?o=`svg`:o!==`mathml`&&Dt(r)&&(o=`mathml`),i&&i.isCE&&(i.ce._teleportTargets||(i.ce._teleportTargets=new Set)).add(r),n||(b(e,r,a),Ts(e,!1)))},S=e=>{let t=()=>{if(xt.get(e)===t){if(xt.delete(e),wt(e.props)){let t=_(e.el)||n;b(e,t,e.anchor),Ts(e,!0)}x(e)}};xt.set(e,t),R(t,a)};if(e==null){let e=t.el=h(``),i=t.anchor=h(``);if(p(e,n,r),p(i,n,r),Tt(t.props)||a&&a.pendingBranch){S(t);return}v&&(b(t,n,i),Ts(t,!0)),x()}else{t.el=e.el;let r=t.anchor=e.anchor,u=xt.get(e);if(u){u.flags|=8,xt.delete(e),S(t);return}t.targetStart=e.targetStart;let p=t.target=e.target,h=t.targetAnchor=e.targetAnchor,g=wt(e.props),_=g?n:p,b=g?r:h;if(o===`svg`||Et(p)?o=`svg`:(o===`mathml`||Dt(p))&&(o=`mathml`),y?(f(e.dynamicChildren,y,_,i,a,o,s),Fc(e,t,!0)):c||d(e,t,_,b,i,a,o,s,!1),v)g?t.props&&e.props&&t.props.to!==e.props.to&&(t.props.to=e.props.to):Cs(t,n,r,l,1);else if((t.props&&t.props.to)!==(e.props&&e.props.to)){let e=Ot(t.props,m);e&&(t.target=e,Cs(t,e,null,l,0))}else g&&Cs(t,p,h,l,1);Ts(t,v)}},remove(e,t,n,{um:r,o:{remove:i}},a){let{shapeFlag:o,children:s,anchor:c,targetStart:l,targetAnchor:u,target:d,props:f}=e,p=wt(f),m=a||!p,h=xt.get(e);if(h&&(h.flags|=8,xt.delete(e)),d&&(i(l),i(u)),a&&i(c),!h&&(p||d)&&o&16)for(let e=0;e<s.length;e++){let i=s[e];r(i,t,n,m,!!i.dynamicChildren)}},move:Cs,hydrate:ws},e(`j`,kt),I=Symbol(`_leaveCb`),At=Symbol(`_enterCb`),L=[Function,Array],jt={mode:String,appear:Boolean,persisted:Boolean,onBeforeEnter:L,onEnter:L,onAfterEnter:L,onEnterCancelled:L,onBeforeLeave:L,onLeave:L,onAfterLeave:L,onLeaveCancelled:L,onBeforeAppear:L,onAppear:L,onAfterAppear:L,onAppearCancelled:L},Mt={name:`BaseTransition`,props:jt,setup(e,{slots:t}){let n=An(),r=Ds();return()=>{let i=t.default&&Ps(t.default(),!0),a=i&&i.length?Os(i):n.subTree?$():void 0;if(!a)return;let o=q(e),{mode:s}=o;if(r.isLeaving)return js(a);let c=Ms(a);if(!c)return js(a);let l=As(c,o,r,n);c.type!==B&&Ns(c,l);let u=n.subTree&&Ms(n.subTree);if(u&&u.type!==B&&!Kc(u,c)&&Fs(n.subTree)){let e=As(u,o,r,n);if(Ns(u,e),s===`out-in`&&c.type!==B)return r.isLeaving=!0,e.afterLeave=()=>{if(r.isLeaving=!1,!(n.job.flags&8)){if(n.effect.flags&2){let e=()=>{n.job.flags&8||n.update()};e.i=n,as(e)}else n.update()}delete e.afterLeave,u=void 0},js(a);s===`in-out`&&c.type!==B?e.delayLeave=(t,n,i)=>{let a=ks(r,u);a[String(u.key)]=u,t[I]=()=>{n(),t[I]=void 0,delete l.delayedLeave,delete e.delayLeave,u=void 0},l.delayedLeave=()=>{i(),delete l.delayedLeave,delete e.delayLeave,u=void 0}}:u=void 0}else u&&(u=void 0);return a}}},Nt=Mt,Pt=new WeakMap,pe().requestIdleCallback,pe().cancelIdleCallback,Ft=e=>!!e.type.__asyncLoader,It=e=>e.type.__isKeepAlive,Lt=e=>(t,n=U)=>{Fn&&e!==`sp`||Gs(e,(...e)=>t(...e),n)},Rt=Lt(`bm`),zt=Lt(`m`),Bt=Lt(`bu`),Vt=Lt(`u`),Ht=Lt(`bum`),Ut=Lt(`um`),Wt=Lt(`sp`),Gt=Lt(`rtg`),Kt=Lt(`rtc`),qt=`components`,Jt=Symbol.for(`v-ndc`),Yt=e=>e?al(e)?dl(e):Yt(e.parent):null,Xt=u(Object.create(null),{$:e=>e,$el:e=>e.vnode.el,$data:e=>e.data,$props:e=>e.props,$attrs:e=>e.attrs,$slots:e=>e.slots,$refs:e=>e.refs,$parent:e=>Yt(e.parent),$root:e=>Yt(e.root),$host:e=>e.ce,$emit:e=>e.emit,$options:e=>ac(e),$forceUpdate:e=>e.f||(e.f=()=>{as(e.update)}),$nextTick:e=>e.n||(e.n=rs.bind(e.proxy)),$watch:e=>xs.bind(e)}),Zt=(e,t)=>e!==i&&!e.__isScriptSetup&&p(e,t),Qt={get({_:e},t){if(t===`__v_skip`)return!0;let{ctx:n,setupState:r,data:a,props:o,accessCache:s,type:c,appContext:l}=e;if(t[0]!==`$`){let e=s[t];if(e!==void 0)switch(e){case 1:return r[t];case 2:return a[t];case 4:return n[t];case 3:return o[t]}else if(Zt(r,t))return s[t]=1,r[t];else if(a!==i&&p(a,t))return s[t]=2,a[t];else if(p(o,t))return s[t]=3,o[t];else if(n!==i&&p(n,t))return s[t]=4,n[t];else $t&&(s[t]=0)}let u=Xt[t],d,f;if(u)return t===`$attrs`&&K(e.attrs,`get`,``),u(e);if((d=c.__cssModules)&&(d=d[t]))return d;if(n!==i&&p(n,t))return s[t]=4,n[t];if(f=l.config.globalProperties,p(f,t))return f[t]},set({_:e},t,n){let{data:r,setupState:a,ctx:o}=e;return Zt(a,t)?(a[t]=n,!0):r!==i&&p(r,t)?(r[t]=n,!0):p(e.props,t)||t[0]===`$`&&t.slice(1)in e?!1:(o[t]=n,!0)},has({_:{data:e,setupState:t,accessCache:n,ctx:r,appContext:a,props:o,type:s}},c){let l;return!!(n[c]||e!==i&&c[0]!==`$`&&p(e,c)||Zt(t,c)||p(o,c)||p(r,c)||p(Xt,c)||p(a.config.globalProperties,c)||(l=s.__cssModules)&&l[c])},defineProperty(e,t,n){return n.get==null?p(n,`value`)&&this.set(e,t,n.value,null):e._.accessCache[t]=0,Reflect.defineProperty(e,t,n)}},$t=!0,en={data:sc,props:dc,emits:dc,methods:uc,computed:uc,beforeCreate:Y,created:Y,beforeMount:Y,mounted:Y,beforeUpdate:Y,updated:Y,beforeDestroy:Y,beforeUnmount:Y,destroyed:Y,unmounted:Y,activated:Y,deactivated:Y,errorCaptured:Y,serverPrefetch:Y,components:uc,directives:uc,watch:fc,provide:sc,inject:cc},tn=0,nn=null,rn=(e,t)=>t===`modelValue`||t===`model-value`?e.modelModifiers:e[`${t}Modifiers`]||e[`${D(t)}Modifiers`]||e[`${oe(t)}Modifiers`],an=new WeakMap,on=e=>{let t;for(let n in e)(n===`class`||n===`style`||c(n))&&((t||(t={}))[n]=e[n]);return t},sn=(e,t)=>{let n={};for(let r in e)l(r)&&r.slice(9)in t||(n[r]=e[r]);return n},cn={},ln=()=>Object.create(cn),un=e=>Object.getPrototypeOf(e)===cn,dn=new WeakMap,fn=e=>e===`_`||e===`_ctx`||e===`$stable`,pn=e=>m(e)?e.map(Qc):[Qc(e)],mn=(e,t,n)=>{if(t._n)return t;let r=ps((...e)=>pn(t(...e)),n);return r._c=!1,r},hn=(e,t,n)=>{let r=e._ctx;for(let n in e){if(fn(n))continue;let i=e[n];if(v(i))t[n]=mn(n,i,r);else if(i!=null){let e=pn(i);t[n]=()=>e}}},gn=(e,t)=>{let n=pn(t);e.slots.default=()=>n},_n=(e,t,n)=>{for(let r in t)(n||!fn(r))&&(e[r]=t[r])},vn=(e,t,n)=>{let r=e.slots=ln();if(e.vnode.shapeFlag&32){let e=t._;e?(_n(r,t,n),n&&le(r,`_`,e,!0)):hn(t,r)}else t&&gn(e,t)},yn=(e,t,n)=>{let{vnode:r,slots:a}=e,o=!0,s=i;if(r.shapeFlag&32){let e=t._;e?n&&e===1?o=!1:_n(a,t,n):(o=!t.$stable,hn(t,a)),s=t}else t&&(gn(e,t),s={default:1});if(o)for(let e in a)!fn(e)&&s[e]==null&&delete a[e]},R=Bc,bn=e=>e.__isSuspense,xn=Symbol(`_deferredEnter`),e(`A`,z=Symbol.for(`v-fgt`)),Sn=Symbol.for(`v-txt`),B=Symbol.for(`v-cmt`),Cn=Symbol.for(`v-stc`),wn=[],V=null,Tn=1,En=({key:e})=>e==null?null:e,Dn=({ref:e,ref_key:t,ref_for:n})=>(typeof e==`number`&&(e=``+e),e==null?null:y(e)||J(e)||v(e)?{i:F,r:e,k:t,f:!!n}:e),e(`R`,H=qc),On=pc(),kn=0,U=null,An=()=>U||F;{let e=pe(),t=(t,n)=>{let r;return(r=e[t])||(r=e[t]=[]),r.push(n),e=>{r.length>1?r.forEach(t=>t(e)):r[0](e)}};jn=t(`__VUE_INSTANCE_SETTERS__`,e=>U=e),Mn=t(`__VUE_SSR_SETTERS__`,e=>Fn=e)}if(Nn=e=>{let t=U;return jn(e),e.scope.on(),()=>{e.scope.off(),jn(t)}},Pn=()=>{U&&U.scope.off(),jn(null)},Fn=!1,Rn=Symbol(),zn={get(e,t){return K(e,`get`,``),t===Rn?e:e[t]}},e(`M`,Bn=(e,t)=>Yo(e,t,Fn)),Vn=`3.5.47`,Hn=void 0,Un=typeof window<`u`&&window.trustedTypes,Un)try{Hn=Un.createPolicy(`vue`,{createHTML:e=>e})}catch(e){}Wn=Hn?e=>Hn.createHTML(e):e=>e,Gn=`http://www.w3.org/2000/svg`,Kn=`http://www.w3.org/1998/Math/MathML`,qn=typeof document<`u`?document:null,Jn=qn&&qn.createElement(`template`),Yn={insert:(e,t,n)=>{t.insertBefore(e,n||null)},remove:e=>{let t=e.parentNode;t&&t.removeChild(e)},createElement:(e,t,n,r)=>{let i=t===`svg`?qn.createElementNS(Gn,e):t===`mathml`?qn.createElementNS(Kn,e):n?qn.createElement(e,{is:n}):qn.createElement(e);return e===`select`&&r&&r.multiple!=null&&i.setAttribute(`multiple`,r.multiple),i},createText:e=>qn.createTextNode(e),createComment:e=>qn.createComment(e),setText:(e,t)=>{e.nodeValue=t},setElementText:(e,t)=>{e.textContent=t},parentNode:e=>e.parentNode,nextSibling:e=>e.nextSibling,querySelector:e=>qn.querySelector(e),setScopeId(e,t){e.setAttribute(t,``)},insertStaticContent(e,t,n,r,i,a){let o=n?n.previousSibling:t.lastChild;if(i&&(i===a||i.nextSibling))for(;t.insertBefore(i.cloneNode(!0),n),i!==a&&(i=i.nextSibling););else{Jn.innerHTML=Wn(r===`svg`?`<svg>${e}</svg>`:r===`mathml`?`<math>${e}</math>`:e);let i=Jn.content;if(r===`svg`||r===`mathml`){let e=i.firstChild;for(;e.firstChild;)i.appendChild(e.firstChild);i.removeChild(e)}t.insertBefore(i,n)}return[o?o.nextSibling:t.firstChild,n?n.previousSibling:t.lastChild]}},Xn=`transition`,Zn=`animation`,Qn=Symbol(`_vtc`),$n={name:String,type:String,css:{type:Boolean,default:!0},duration:[String,Number,Object],enterFromClass:String,enterActiveClass:String,enterToClass:String,appearFromClass:String,appearActiveClass:String,appearToClass:String,leaveFromClass:String,leaveActiveClass:String,leaveToClass:String},er=u({},jt,$n),tr=e=>(e.displayName=`Transition`,e.props=er,e),e(`x`,nr=tr((e,{slots:t})=>ml(Nt,hl(e),t))),rr=(e,t=[])=>{m(e)?e.forEach(e=>e(...t)):e&&e(...t)},ir=e=>e?m(e)?e.some(e=>e.length>1):e.length>1:!1,ar=0,or=Symbol(`_vod`),sr=Symbol(`_vsh`),e(`D`,cr={name:`show`,beforeMount(e,{value:t},{transition:n}){e[or]=e.style.display===`none`?``:e.style.display,n&&t?n.beforeEnter(e):Dl(e,t)},mounted(e,{value:t},{transition:n}){n&&t&&n.enter(e)},updated(e,{value:t,oldValue:n},{transition:r}){!t!=!n&&(r?t?(r.beforeEnter(e),Dl(e,!0),r.enter(e)):r.leave(e,()=>{Dl(e,!1)}):Dl(e,t))},beforeUnmount(e,{value:t}){Dl(e,t)}}),lr=Symbol(``),ur=/(?:^|;)\s*display\s*:/,dr=/\s*!important$/,fr=[`Webkit`,`Moz`,`ms`],pr={},mr=`http://www.w3.org/1999/xlink`,hr=Symbol(`_vei`),gr=/(Once|Passive|Capture)$/,_r=/^on:?(?:Once|Passive|Capture)$/,vr=0,yr=Promise.resolve(),br=()=>vr||(yr.then(()=>vr=0),vr=Date.now()),xr=e=>e.charCodeAt(0)===111&&e.charCodeAt(1)===110&&e.charCodeAt(2)>96&&e.charCodeAt(2)<123,Sr=(e,t,n,r,i,a)=>{let o=i===`svg`;t===`class`?El(e,r,o):t===`style`?Ol(e,n,r):c(t)?l(t)||Il(e,t,n,r,a):(t[0]===`.`?(t=t.slice(1),1):t[0]===`^`?(t=t.slice(1),0):zl(e,t,r,o))?(Nl(e,t,r),e.tagName.includes(`-`)||t!==`value`&&t!==`checked`&&t!==`selected`||Ml(e,t,r,o,a,t!==`value`)):e._isVueCE&&(Bl(e,t)||e._def.__asyncLoader&&(/[A-Z]/.test(t)||!y(r)))?Nl(e,D(t),r,a,t):(t===`true-value`?e._trueValue=r:t===`false-value`&&(e._falseValue=r),Ml(e,t,r,o))},Cr=e=>{let t=e.props[`onUpdate:modelValue`]||!1;return m(t)?e=>ce(t,e):t},W=Symbol(`_assign`),wr=Symbol(`_initialValue`),e(`E`,Tr={created(e,{modifiers:{lazy:t,trim:n,number:r}},i){e.parentNode&&(e.type===`text`?e[wr]=e.defaultValue.replace(/[\r\n]/g,``):e.type===`textarea`&&(e[wr]=e.defaultValue.replace(/\r\n?/g,`
`))),e[W]=Cr(i);let a=r||i.props&&i.props.type===`number`;Pl(e,t?`change`:`input`,t=>{t.target.composing||e[W](Ul(e.value,n,a))}),(n||a)&&Pl(e,`change`,()=>{e.value=Ul(e.value,n,a)}),t||(Pl(e,`compositionstart`,Vl),Pl(e,`compositionend`,Hl),Pl(e,`change`,Hl))},mounted(e,{value:t,modifiers:{trim:n,number:r}}){let i=t==null?``:t,a=e[wr];delete e[wr],a!==void 0&&(e.type===`text`||e.type===`textarea`)&&e.value!==a?e[W](Ul(e.value,n,r)):e.value=i},beforeUpdate(e,{value:t,oldValue:n,modifiers:{lazy:r,trim:i,number:a}},o){if(e[W]=Cr(o),e.composing)return;let s=(a||e.type===`number`)&&!/^0\d/.test(e.value)?ue(e.value):e.value,c=t==null?``:t;if(s===c)return;let l=e.getRootNode();(l instanceof Document||l instanceof ShadowRoot)&&l.activeElement===e&&e.type!==`range`&&(r&&t===n||i&&e.value.trim()===c)||(e.value=c)}}),e(`C`,{deep:!0,created(e,t,n){e[W]=Cr(n),Pl(e,`change`,()=>{let t=e._modelValue,n=ql(e),r=e.checked,i=e[W];if(m(t)){let e=to(t,n),a=e!==-1;if(r&&!a)i(t.concat(n));else if(!r&&a){let n=[...t];n.splice(e,1),i(n)}}else if(g(t)){let e=new Set(t);r?e.add(n):e.delete(n),i(e)}else i(Jl(e,r))})},mounted:Wl,beforeUpdate(e,t,n){e[W]=Cr(n),Wl(e,t,n)}}),e(`w`,{created(e,{value:t},n){e.checked=eo(t,n.props.value),e[W]=Cr(n),Pl(e,`change`,()=>{e[W](ql(e))})},beforeUpdate(e,{value:t,oldValue:n},r){e[W]=Cr(r),t!==n&&(e.checked=eo(t,r.props.value))}}),e(`T`,Er={deep:!0,created(e,{value:t,modifiers:{number:n}},r){e._modelValue=t,Pl(e,`change`,()=>{let t=Array.prototype.filter.call(e.options,e=>e.selected).map(e=>n?ue(ql(e)):ql(e)),r=e.multiple,i=r?g(e._modelValue)?new Set(t):t:t[0],a=e._pendingValue=[r,r?m(i)?t.slice():t:i];try{e[W](i)}finally{rs(()=>{e._pendingValue===a&&(e._pendingValue=void 0)})}}),e[W]=Cr(r)},mounted(e,{value:t,modifiers:{number:n}}){Kl(e,t,n)},beforeUpdate(e,{value:t},n){e._modelValue=t,e[W]=Cr(n)},updated(e,{value:t,modifiers:{number:n}}){let r=e._pendingValue;e._pendingValue=void 0,r&&r[0]===e.multiple&&Gl(t,r[1],r[0])||Kl(e,t,n)}}),Dr=[`ctrl`,`shift`,`alt`,`meta`],Or={stop:e=>e.stopPropagation(),prevent:e=>e.preventDefault(),self:e=>e.target!==e.currentTarget,ctrl:e=>!e.ctrlKey,shift:e=>!e.shiftKey,alt:e=>!e.altKey,meta:e=>!e.metaKey,left:e=>`button`in e&&e.button!==0,middle:e=>`button`in e&&e.button!==1,right:e=>`button`in e&&e.button!==2,exact:(e,t)=>Dr.some(n=>e[`${n}Key`]&&!t.includes(n))},e(`k`,kr=(e,t)=>{if(!e)return e;let n=e._withMods||(e._withMods={}),r=t.join(`.`);return n[r]||(n[r]=(n,...r)=>{for(let e=0;e<t.length;e++){let r=Or[t[e]];if(r&&r(n,t))return}return e(n,...r)})}),Ar={esc:`escape`,space:` `,up:`arrow-up`,left:`arrow-left`,right:`arrow-right`,down:`arrow-down`,delete:`backspace`},e(`O`,jr=(e,t)=>{let n=e._withKeys||(e._withKeys={}),r=t.join(`.`),i=n[r];if(i)return i;let a=t.some(e=>e===`left`||e===`right`);return n[r]=n=>{if(!(`key`in n))return a?e(n):void 0;let r=oe(n.key);if(t.some(e=>e===r||Ar[e]===r))return e(n)}}),Mr=u({patchProp:Sr},Yn),e(`S`,(...e)=>{let t=Yl().createApp(...e),{mount:n}=t;return t.mount=e=>{let r=Zl(e);if(!r)return;let i=t._component;v(i)||i.render||i.template||(i.template=r.innerHTML),r.nodeType===1&&(r.textContent=``);let a=n(r,!1,Xl(r));return r instanceof Element&&(r.removeAttribute(`v-cloak`),r.setAttribute(`data-v-app`,``)),a},t}),e(`b`,Pr=(e,t)=>{let n=e.__vccOpts||e;for(let[e,r]of t)n[e]=r;return n}),Fr={name:`Icons`,data:function(){return{id:null,colors:{dark:`#000`,neutral:`#00a`,wrong:`#900`,correct:`#090`,partial:`#fb0`,warn:`#900`,subdued:`#757575`}}},props:[`name`,`size`,`color`,`alt`],computed:{alttext(){return this.alt||this.alt===``?this.alt===``?``:this.$t(this.alt):this.$t(`icons-`+this.name)},stroke(){return this.color?this.colors.hasOwnProperty(this.color)?this.colors[this.color]:this.color:this.colors.dark},iconwidth(){switch(this.size){case`micro`:return 12;case`small`:return 16;case`medium`:return 20}return 16},strokewidth(){switch(this.size){case`micro`:return 2.5;case`small`:case`medium`:return 2}return 2}}},Ir=[`width`,`height`,`stroke`,`stroke-width`],Lr=[`stroke`],Rr=[`stroke`],zr=[`stroke`],Br=[`fill`],Vr=[`fill`],Hr=[`stroke`],Ur={key:16,points:`15 18 9 12 15 6`},Wr={key:17,points:`9 18 15 12 9 6`},Gr=[`fill`],Kr={key:20,d:`M18 6 L6 18 M6 6 L18 18`},qr={key:22,d:`M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z`},Jr=[`fill`],Yr=[`fill`],Xr=[`fill`],Zr={key:0,class:`sronly`},e(`y`,Qr=Pr(Fr,[[`render`,Ql]])),e(`v`,{methods:{drillGoalLabel(e){if(!e)return``;let t=e.n;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-goal_time_maxcorrect`,{n:t});case`count_time`:return this.$t(`drill-goal_count_time`,{n:t});case`count_correct_time`:return this.$t(`drill-goal_count_correct_time`,{n:t});case`count_correct_attempts`:return this.$t(`drill-goal_count_correct_attempts`,{n:t});case`streak_time`:return this.$t(`drill-goal_streak_time`,{n:t});case`streak_attempts`:return this.$t(`drill-goal_streak_attempts`,{n:t});default:return``}},drillProgressLabel(e,t){if(!e)return``;let n=e.n;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-progress_time_maxcorrect`,{count:t});case`count_time`:return this.$t(`drill-progress_count_time`,{count:t,n});case`count_correct_time`:case`count_correct_attempts`:return this.$t(`drill-progress_count_correct`,{count:t,n});case`streak_time`:case`streak_attempts`:return this.$t(`drill-progress_streak`,{count:t,n});default:return``}},drillResultLabel(e){if(!e)return``;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-result_time_maxcorrect`,{correct:e.correct,n:e.n});case`count_time`:return this.$t(`drill-result_count_time`,{n:e.n,time:e.time});case`count_correct_time`:return this.$t(`drill-result_count_correct_time`,{n:e.n,time:e.time});case`count_correct_attempts`:return this.$t(`drill-result_count_correct_attempts`,{n:e.n,attempts:e.attempts});case`streak_time`:return this.$t(`drill-result_streak_time`,{n:e.n,time:e.time});case`streak_attempts`:return this.$t(`drill-result_streak_attempts`,{n:e.n,attempts:e.attempts});default:return``}}}}),$r={name:`PreviousAttempts`,props:[`part`,`submitby`],data:function(){return{expanded:!1}},computed:{penalties(){let e=this.submitby===`by_question`,t=this.part.penalties;for(let n in t)t[n].type===`regen`&&e&&(t[n].type=`trysimilar`);return t}}},ei={class:`listpane`},e(`h`,Pr($r,[[`render`,tu]])),ti={name:`TooltipSpan`,props:[`tip`,`show`,`tabindex`,`tipid`],data:function(){return{open:!1,uid:`tooltip-`+Math.random().toString(36).substring(2,11)}},computed:{showDescribedBy(){return(this.tabindex===0||this.tabindex===`0`)&&this.tip!==``}},methods:{triggerOpen(e,t){this.tip!==void 0&&this.tip!==``&&(this.open=this.show===!1?!1:typeof t==`boolean`?t:!this.open,this.open&&this.$nextTick(()=>{this.$refs.pane.style.right=``;let e=this.$refs.pane.getBoundingClientRect(),t=document.documentElement.clientWidth;e.right>=t&&(this.$refs.pane.style.right=`12px`)}),e.type===`touchstart`&&this.open&&e.currentTarget.focus(),e.type===`touchstart`&&e.cancelable)}}},ni=[`aria-describedby`,`tabindex`],ri=[`id`],e(`m`,ii=Pr(ti,[[`render`,nu]])),ai={props:{qn:Number,seed:[Number,String],parts:Array,gradebook:Object,blocked:Boolean,unsavedGrades:Boolean},emits:[`applied`,`applying`],data(){return{selected:this.parts[0].part,loading:``,suggestion:null,points:``,feedback:``,error:``}},computed:{approval(){return this.gradebook?this.suggestion?.token:this.suggestion?.approval},canApply(){return!!this.approval&&Number.isFinite(this.points)&&this.points>=0&&this.points<=this.suggestion.maxPoints&&this.feedback.trim()!==``}},watch:{selected(){this.suggestion=null,this.error=``}},methods:{async request(e,t){let n=this.gradebook||window.stemStudioGradePreview,r=this.gradebook?`${n.url}&action=${t}`:n.url,i={"X-STEM-STUDIO":n.token,"Content-Type":`application/json`};window.CSRFP?._getAuthKey&&(i[`csrfp-token`]=window.CSRFP._getAuthKey());let a=await fetch(r,{method:`POST`,headers:i,body:JSON.stringify(e)}),o=await a.json();if(!a.ok||o.error)throw Error(o.error||`The grading preview is temporarily unavailable.`);return o},async requestPreview(){this.loading=`suggest`,this.suggestion=null,this.error=``;try{let{part:e,tries:t,responseHash:n}=this.parts.find(e=>e.part===this.selected),r=this.gradebook?{uid:this.gradebook.uid,responseHash:n}:{seed:this.seed,tries:t},i=await this.request({question:this.qn,part:e,...r},`suggest`);if(!i.suggestion)throw Error(`The grading preview is temporarily unavailable.`);this.suggestion=i.suggestion,this.points=this.suggestion.points,this.feedback=this.suggestion.feedback}catch(e){this.error=e instanceof SyntaxError?`The grading preview is temporarily unavailable.`:e.message}finally{this.loading=``}},async applyGrade(){if(this.loading||this.blocked||this.unsavedGrades||!this.canApply)return;this.loading=`apply`,this.error=``,this.$emit(`applying`,!0);let e=this.gradebook?`The grade could not be applied.`:`The preview grade could not be applied.`;try{let t=this.gradebook?{token:this.approval}:{action:`apply`,approval:this.approval};if(!(await this.request({...t,points:this.points,feedback:this.feedback},`applyGrade`)).applied)throw Error(e);this.suggestion=null}catch(t){this.error=t instanceof SyntaxError?e:t.message;return}finally{this.loading=``,this.$emit(`applying`,!1)}this.$emit(`applied`,this.seed)}}},oi={class:`stem-grade-preview`},si={key:0},ci={key:1},li=[`disabled`],ui=[`value`],di=[`disabled`],fi={role:`status`},pi={key:0},mi={key:0},hi={key:1},gi={key:2,class:`preview-grade-edits`},_i=[`max`,`disabled`],vi=[`disabled`],yi={key:0},bi=[`disabled`],e(`p`,Pr(ai,[[`render`,ru],[`__scopeId`,`data-v-829523d9`]])),xi={name:`SummaryCategories`,props:[`data`],computed:{catScores(){let e=this.data,t=[];for(let n in e){if(!e[n].hasOwnProperty(`category`)||e[n].category===``)continue;let r=!1;for(let i=0;i<t.length;i++)if(t[i].name===e[n].category){t[i].tot+=e[n].score,t[i].poss+=e[n].points_possible,r=!0;break}r||t.push({name:e[n].category,tot:e[n].score,poss:e[n].points_possible})}for(let e=0;e<t.length;e++)t[e].pct=Math.round(1e3*t[e].tot/t[e].poss)/10;return t.sort(function(e,t){return e.name<t.name}),t}}},Si={class:`scorelist`},Ci={class:`subdued med-left`},e(`d`,Pr(xi,[[`render`,au]])),wi={name:`MenuButton`,props:[`options`,`selected`,`id`,`header`,`nobutton`,`noarrow`,`position`,`searchby`],components:{Icons:Qr,TooltipSpan:ii},data:function(){return{open:!1,curSelected:0,keybuffer:``,closetimer:null}},computed:{hasButton(){return!!this.$slots.button},hasSlot(){return!!this.$slots.default},filteredOptions(){let e={};for(let t in this.options)this.options[t]!==null&&(e[t]=this.options[t]);return e}},methods:{getLinkProps(e,t){return e.internallink?{is:`router-link`,to:e.internallink}:e.link?{is:`a`,href:e.link,target:e.target||`_blank`}:{is:`span`}},linkClick(e,t){t.link&&t.popup&&(e.preventDefault(),window.GB_show(t.label,t.link,t?.popupwidth??400,t?.popupheight??400,!1),this.toggleOpen(!1,!0)),t.onclick&&(e.preventDefault(),t.onclick(),this.toggleOpen(!1,!0))},toggleOpen(e,t){this.open=typeof e==`boolean`?e:!this.open,this.open?(this.curSelected=this.selected?this.selected:0,this.$nextTick(this.fitMenuInViewport),this.$nextTick(this.scrollToCurrent),this.$nextTick(()=>{document.getElementById(this.id+`_`+this.curSelected).focus()})):t||this.$nextTick(()=>{document.getElementById(this.id).focus()})},fitMenuInViewport(){let e=document.getElementById(this.id+`_wrap`);e.style.left=``,e.style.right=``;let t=e.getBoundingClientRect(),n=e.clientHeight,r=t.top,i=window.innerHeight;r+n>i-30?e.style.height=i-r-30+`px`:e.style.height=`auto`;let a=Math.max(0,document.documentElement.clientWidth-t.width),o=Math.min(8,a/2),s=Math.max(o,Math.min(t.left,a-o));s!==t.left&&(e.style.left=s-this.$el.getBoundingClientRect().left-this.$el.clientLeft+`px`,e.style.right=`auto`)},scrollToCurrent(){let e=document.getElementById(this.id+`_`+this.curSelected),t=e.offsetTop,n=e.clientHeight,r=document.getElementById(this.id+`_wrap`);r.scrollTop=t-(r.clientHeight/2-n/2)},handleUpDown(e){this.open?this.curSelected=(this.curSelected+e+this.options.length)%this.options.length:(this.toggleOpen(),e===1?this.curSelected=0:e===-1&&(this.curSelected=this.options.length-1)),this.$nextTick(()=>{document.getElementById(this.id+`_`+this.curSelected).focus()})},processKeyBuffer(e){if(this.keybuffer!==``){let e=RegExp(`^`+this.keybuffer,`i`);for(let t in this.options)if(this.options[t][this.searchby].toString().match(e)){this.curSelected=t,this.$nextTick(this.scrollToCurrent);break}}e&&(this.keybuffer=``)},handleKeys(e){if(this.open){let t=e.key.toLowerCase();t===`home`?this.curSelected=0:t===`end`?this.curSelected=this.options.length-1:this.searchby&&this.options[Object.keys(this.options)[0]].hasOwnProperty(this.searchby)&&(t>=`0`&&t<=`9`||t>=`a`&&t<=`z`)&&(this.keybuffer+=t,this.processKeyBuffer(!1),setTimeout(()=>this.processKeyBuffer(!0),300))}},handleBlur(){this.closetimer=setTimeout(()=>{this.open=!1},50)},handleFocus(){clearTimeout(this.closetimer)}}},Ti=[`id`,`tabindex`,`aria-controls`,`aria-expanded`,`aria-describedby`],Ei=[`aria-labelledby`,`aria-activedescendant`,`id`],Di={key:0,class:`menubutton-header`},e(`u`,Pr(wi,[[`render`,ou]])),Oi={name:`InterQuestionText`,props:[`textobj`,`active`],components:{},data:function(){return{expanded:!0,rendered:!1}},methods:{renderMath(){this.rendered=!0,this.$nextTick(()=>{setTimeout(window.drawPics,100),window.initlinkmarkup(this.$refs.main),window.initSageCell(this.$refs.main),window.rendermathnode(this.$refs.main)})}},updated(){this.active&&this.expanded&&!this.rendered&&this.renderMath()},mounted(){this.active&&this.expanded&&this.renderMath()},watch:{active:function(e,t){this.active&&this.expanded&&!this.rendered&&this.renderMath(),e===!1&&iu(this.$refs.main)}}},ki=[`innerHTML`],e(`l`,Ai=Pr(Oi,[[`render`,su]])),ji={name:`InterQuestionTextList`,props:[`qn`,`pos`,`active`,`textlist`,`lastq`],components:{InterQuestionText:Ai},computed:{texts(){return this.pos===`all`?this.allText:this.pos===`after`?this.postText:this.preText},allText(){let e=[];for(let t in this.textlist){let n=this.textlist[t];n.text!==``&&e.push({html:n.text,expanded:n.forntype===!0||this.qn===n.displayBefore})}return e},preText(){let e=[];for(let t in this.textlist){let n=this.textlist[t];(this.pos===`beforeexact`&&this.qn===n.displayBefore||this.pos!==`beforeexact`&&this.qn>=n.displayBefore&&this.qn<=n.displayUntil)&&n.text!==``&&e.push({html:n.text,expanded:n.forntype===!0||this.qn===n.displayBefore})}return e},postText(){let e=[];if(this.qn===this.lastq)for(let t in this.textlist){let n=this.textlist[t];this.qn<n.displayBefore&&n.text!==``&&e.push({html:n.text,expanded:n.forntype===1||this.qn===n.displayBefore})}return e}}},Mi={key:0},e(`c`,Pr(ji,[[`render`,cu]])),e(`s`,Ni=function(e,t,n){let r=Promise.resolve();function i(e){let t=new Event(`vite:preloadError`,{cancelable:!0});if(t.payload=e,window.dispatchEvent(t),!t.defaultPrevented)throw e}return r.then(t=>{for(let e of t||[])e.status===`rejected`&&i(e.reason);return e().catch(i)})}),Pi=[`a[href]:not([tabindex^="-"]):not([inert])`,`area[href]:not([tabindex^="-"]):not([inert])`,`input:not([disabled]):not([inert])`,`select:not([disabled]):not([inert])`,`textarea:not([disabled]):not([inert])`,`button:not([disabled]):not([inert])`,`iframe:not([tabindex^="-"]):not([inert])`,`audio:not([tabindex^="-"]):not([inert])`,`video:not([tabindex^="-"]):not([inert])`,`[contenteditable]:not([tabindex^="-"]):not([inert])`,`[tabindex]:not([tabindex^="-"]):not([inert])`],Fi=9,du.prototype.create=function(e){return this._targets=this._targets||mu(e)||vu(this.container),this.shown=this.dialog.hasAttribute(`open`),this.dialog.setAttribute(`role`,this.role),this.useDialog?this.container.setAttribute(`data-a11y-dialog-native`,``):this.shown?this.container.removeAttribute(`aria-hidden`):this.container.setAttribute(`aria-hidden`,!0),this._fire(`create`),this},du.prototype.show=function(e){return this.shown||(this.shown=!0,Ii=document.activeElement,this.useDialog?this.dialog.showModal(e instanceof Event?void 0:e):(this.dialog.setAttribute(`open`,``),this.container.removeAttribute(`aria-hidden`),this._targets.forEach(function(e){e.setAttribute(`aria-hidden`,`true`)})),hu(this.dialog),document.body.addEventListener(`focus`,this._maintainFocus,!0),document.addEventListener(`keydown`,this._bindKeypress),this._fire(`show`,e)),this},du.prototype.hide=function(e){return this.shown&&(this.shown=!1,this.useDialog?this.dialog.close(e instanceof Event?void 0:e):(this.dialog.removeAttribute(`open`),this.container.setAttribute(`aria-hidden`,`true`),this._targets.forEach(function(e){e.removeAttribute(`aria-hidden`)})),Ii&&Ii.focus(),document.body.removeEventListener(`focus`,this._maintainFocus,!0),document.removeEventListener(`keydown`,this._bindKeypress),this._fire(`hide`,e)),this},du.prototype.destroy=function(){return this.hide(),this._fire(`destroy`),this._listeners={},this},du.prototype.on=function(e,t){return this._listeners[e]===void 0&&(this._listeners[e]=[]),this._listeners[e].push(t),this},du.prototype.off=function(e,t){var n=this._listeners[e].indexOf(t);return n>-1&&this._listeners[e].splice(n,1),this},du.prototype._fire=function(e,t){(this._listeners[e]||[]).forEach(function(e){e(this.container,t)}.bind(this))},du.prototype._bindKeypress=function(e){this.shown&&e.which===Fi&&_u(this.dialog,e)},du.prototype._maintainFocus=function(e){this.shown&&!this.container.contains(e.target)&&hu(this.dialog)},Li={name:`ErrorDialog`,props:[`errormsg`,`lastpos`],data:function(){return{dialog:null}},components:{Icons:Qr},computed:{isError(){return typeof this.errormsg==`string`},errorTitle(){return this.isError?this.$t(`error-error`):this.errormsg.title},errorMsg(){return this.isError?this.$t(`error-`+this.errormsg):this.errormsg.msg}},methods:{clearError(){this.errormsg===`no_session`&&window.location.reload(),this.$emit(`clearerror`)}},mounted(){let e=this.lastpos||null;window.$(document).on(`keyup.dialog`,e=>{e.key===`Escape`&&this.clearError()}),this.dialog=new du(this.$refs.wrap),this.dialog.show(),window.innerHeight>2e3&&e!==null&&(this.$refs.dialog.style.top=Math.max(20,e-this.$refs.dialog.offsetHeight)+`px`)},beforeUnmount(){window.$(document).off(`keyup.dialog`),this.dialog.destroy()}},Ri={class:`fullwrap`,ref:`wrap`},zi={class:`pane-header flexrow`},Bi={style:{"flex-grow":`1`},id:`error_hdr`},Vi=[`aria-label`],Hi={class:`pane-body`,id:`error_body`},e(`r`,Pr(Li,[[`render`,yu]])),Ui={name:`ConfirmDialog`,props:[`data`,`lastpos`],data:function(){return{dialog:null}},computed:{confirmBody(){return this.$t(this.data.body,this.data.params||{})},okMessage(){return this.$t(this.data.ok?this.data.ok:`confirm-ok`)},cancelMessage(){return this.$t(this.data.cancel?this.data.cancel:`confirm-cancel`)}},methods:{doCancel(){typeof this.data.cancelaction==`function`&&this.data.cancelaction(),this.$emit(`close`)},doOk(){typeof this.data.action==`function`&&this.data.action(),this.$emit(`close`)}},mounted(){let e=this.lastpos||null;window.$(document).on(`keyup.dialog`,e=>{e.key===`Escape`&&this.doCancel()}),this.dialog=new du(this.$refs.wrap),this.dialog.show(),window.innerHeight>2e3&&e!==null&&(this.$refs.dialog.style.top=Math.max(20,e-this.$refs.dialog.offsetHeight)+`px`)},beforeUnmount(){window.$(document).off(`keyup.dialog`),this.dialog.destroy()}},Wi={class:`fullwrap`,ref:`wrap`},Gi={class:`dialog-overlay`,tabindex:`-1`},Ki={class:`sr-only`,id:`confirm_hdr`},qi={class:`pane-body`,id:`confirm_body`},Ji={class:`flexrow flexright`},e(`n`,Pr(Ui,[[`render`,bu]])),Yi=(e,t,n)=>{let r=t.lastIndexOf(`?`),i=e[r===-1||r<t.lastIndexOf(`/`)?t:t.slice(0,r)];return i?typeof i==`function`?i():Promise.resolve(i):new Promise((e,r)=>{(typeof queueMicrotask==`function`?queueMicrotask:setTimeout)(r.bind(null,Error(`Unknown variable dynamic import: `+t+(t.split(`/`).length===n?``:`. Note that variables only represent file names one level deep.`))))})},Xi=class{constructor(e){this.value=e}valueOf(){return this.value}},G=class extends Xi{constructor(e=`???`){super(e)}toString(e){return`{${this.value}}`}},Zi=class extends Xi{constructor(e,t={}){super(e),this.opts=t}toString(e){if(e)try{return e.memoizeIntlObject(Intl.NumberFormat,this.opts).format(this.value)}catch(t){e.reportError(t)}return this.value.toString(10)}},Qi=class e extends Xi{static supportsValue(t){if(typeof t==`number`||t instanceof Date)return!0;if(t instanceof Xi)return e.supportsValue(t.valueOf());if(`Temporal`in globalThis){let e=globalThis.Temporal;if(t instanceof e.Instant||t instanceof e.PlainDateTime||t instanceof e.PlainDate||t instanceof e.PlainMonthDay||t instanceof e.PlainTime||t instanceof e.PlainYearMonth)return!0}return!1}constructor(t,n={}){t instanceof e?(n={...t.opts,...n},t=t.value):t instanceof Xi&&(t=t.valueOf()),typeof t==`object`&&`calendarId`in t&&n.calendar===void 0&&(n={...n,calendar:t.calendarId}),super(t),this.opts=n}[Symbol.toPrimitive](e){return e===`string`?this.toString():this.toNumber()}toNumber(){let e=this.value;if(typeof e==`number`)return e;if(e instanceof Date)return e.getTime();if(`epochMilliseconds`in e)return e.epochMilliseconds;if(`toZonedDateTime`in e)return e.toZonedDateTime(`UTC`).epochMilliseconds;throw TypeError(`Unwrapping a non-number value as a number`)}toString(e){if(e)try{return e.memoizeIntlObject(Intl.DateTimeFormat,this.opts).format(this.value)}catch(t){e.reportError(t)}return typeof this.value==`number`||this.value instanceof Date?new Date(this.value).toISOString():this.value.toString()}},$i=100,ea=`⁨`,ta=`⁩`,na=class{constructor(e,t,n){this.dirty=new WeakSet,this.params=null,this.placeables=0,this.bundle=e,this.errors=t,this.args=n}reportError(e){if(!this.errors||!(e instanceof Error))throw e;this.errors.push(e)}memoizeIntlObject(e,t){let n=this.bundle._intls.get(e);n||(n={},this.bundle._intls.set(e,n));let r=JSON.stringify(t);return n[r]||(n[r]=new e(this.bundle.locales,t)),n[r]}},ra=[`unitDisplay`,`currencyDisplay`,`useGrouping`,`minimumIntegerDigits`,`minimumFractionDigits`,`maximumFractionDigits`,`minimumSignificantDigits`,`maximumSignificantDigits`],ia=[`dateStyle`,`timeStyle`,`fractionalSecondDigits`,`dayPeriod`,`hour12`,`weekday`,`era`,`year`,`month`,`day`,`hour`,`minute`,`second`,`timeZoneName`],aa=new Map,oa=class{constructor(e,{functions:t,useIsolating:n=!0,transform:r=e=>e}={}){this._terms=new Map,this._messages=new Map,this.locales=Array.isArray(e)?e:[e],this._functions={NUMBER:Nu,DATETIME:Pu,...t},this._useIsolating=n,this._transform=r,this._intls=Fu(e)}hasMessage(e){return this._messages.has(e)}getMessage(e){return this._messages.get(e)}addResource(e,{allowOverrides:t=!1}={}){let n=[];for(let r=0;r<e.body.length;r++){let i=e.body[r];if(i.id.startsWith(`-`)){if(t===!1&&this._terms.has(i.id)){n.push(Error(`Attempt to override an existing term: "${i.id}"`));continue}this._terms.set(i.id,i)}else{if(t===!1&&this._messages.has(i.id)){n.push(Error(`Attempt to override an existing message: "${i.id}"`));continue}this._messages.set(i.id,i)}}return n}formatPattern(e,t=null,n=null){if(typeof e==`string`)return this._transform(e);let r=new na(this,n,t);try{return Au(r,e).toString(r)}catch(e){if(r.errors&&e instanceof Error)return r.errors.push(e),new G().toString(r);throw e}}},sa=/^(-?[a-zA-Z][\w-]*) *= */gm,ca=/\.([a-zA-Z][\w-]*) *= */y,la=/\*?\[/y,ua=/(-?[0-9]+(?:\.([0-9]+))?)/y,da=/([a-zA-Z][\w-]*)/y,fa=/([$-])?([a-zA-Z][\w-]*)(?:\.([a-zA-Z][\w-]*))?/y,pa=/^[A-Z][A-Z0-9_-]*$/,ma=/([^{}\n\r]+)/y,ha=/([^\\"\n\r]*)/y,ga=/\\([\\"])/y,_a=/\\u([a-fA-F0-9]{4})|\\U([a-fA-F0-9]{6})/y,va=/^\n+/,ya=/ +$/,ba=/ *\r?\n/g,xa=/( *)$/,Sa=/{\s*/y,Ca=/\s*}/y,wa=/\[\s*/y,Ta=/\s*] */y,Ea=/\s*\(\s*/y,Da=/\s*->\s*/y,Oa=/\s*:\s*/y,ka=/\s*,?\s*/y,Aa=/\s+/y,ja=class{constructor(e){this.body=[],sa.lastIndex=0;let t=0;for(;;){let n=sa.exec(e);if(n===null)break;t=sa.lastIndex;try{this.body.push(s(n[1]))}catch(e){if(e instanceof SyntaxError)continue;throw e}}function n(n){return n.lastIndex=t,n.test(e)}function r(n,r){if(e[t]===n)return t++,!0;if(r)throw new r(`Expected ${n}`);return!1}function i(e,r){if(n(e))return t=e.lastIndex,!0;if(r)throw new r(`Expected ${e.toString()}`);return!1}function a(n){n.lastIndex=t;let r=n.exec(e);if(r===null)throw SyntaxError(`Expected ${n.toString()}`);return t=n.lastIndex,r}function o(e){return a(e)[1]}function s(e){let t=l(),n=c();if(t===null&&Object.keys(n).length===0)throw SyntaxError(`Expected message value or attributes`);return{id:e,value:t,attributes:n}}function c(){let e=Object.create(null);for(;n(ca);){let t=o(ca),n=l();if(n===null)throw SyntaxError(`Expected attribute value`);e[t]=n}return e}function l(){let r;if(n(ma)&&(r=o(ma)),e[t]===`{`||e[t]===`}`)return u(r?[r]:[],1/0);let i=x();return i?r?u([r,i],i.length):(i.value=S(i.value,va),u([i],i.length)):r?S(r,ya):null}function u(r=[],i){for(;;){if(n(ma)){r.push(o(ma));continue}if(e[t]===`{`){r.push(d());continue}if(e[t]===`}`)throw SyntaxError(`Unbalanced closing brace`);let a=x();if(a)r.push(a),i=Math.min(i,a.length);else break}let a=r.length-1,s=r[a];typeof s==`string`&&(r[a]=S(s,ya));let c=[];for(let e of r)e instanceof Ma&&(e=e.value.slice(0,e.value.length-i)),e&&c.push(e);return c}function d(){i(Sa,SyntaxError);let e=f();if(i(Ca))return e;if(i(Da)){let t=h();return i(Ca,SyntaxError),{type:`select`,selector:e,...t}}throw SyntaxError(`Unclosed placeable`)}function f(){if(e[t]===`{`)return d();if(n(fa)){let[,e,t,n=null]=a(fa);if(e===`$`)return{type:`var`,name:t};if(i(Ea)){let r=p();if(e===`-`)return{type:`term`,name:t,attr:n,args:r};if(pa.test(t))return{type:`func`,name:t,args:r};throw SyntaxError(`Function names must be all upper-case`)}return e===`-`?{type:`term`,name:t,attr:n,args:[]}:{type:`mesg`,name:t,attr:n}}return _()}function p(){let n=[];for(;;){switch(e[t]){case`)`:return t++,n;case void 0:throw SyntaxError(`Unclosed argument list`)}n.push(m()),i(ka)}}function m(){let e=f();return e.type===`mesg`&&i(Oa)?{type:`narg`,name:e.name,value:_()}:e}function h(){let e=[],t=0,i;for(;n(la);){r(`*`)&&(i=t);let n=g(),a=l();if(a===null)throw SyntaxError(`Expected variant value`);e[t++]={key:n,value:a}}if(t===0)return null;if(i===void 0)throw SyntaxError(`Expected default variant`);return{variants:e,star:i}}function g(){i(wa,SyntaxError);let e;return e=n(ua)?v():{type:`str`,value:o(da)},i(Ta,SyntaxError),e}function _(){if(n(ua))return v();if(e[t]===`"`)return y();throw SyntaxError(`Invalid expression`)}function v(){let[,e,t=``]=a(ua),n=t.length;return{type:`num`,value:parseFloat(e),precision:n}}function y(){r(`"`,SyntaxError);let n=``;for(;;)if(n+=o(ha),e[t]===`\\`)n+=b();else{if(r(`"`))return{type:`str`,value:n};throw SyntaxError(`Unclosed string literal`)}}function b(){if(n(ga))return o(ga);if(n(_a)){let[,e,t]=a(_a),n=parseInt(e||t,16);return n<=55295||57344<=n?String.fromCodePoint(n):`�`}throw SyntaxError(`Unknown escape sequence`)}function x(){let n=t;switch(i(Aa),e[t]){case`.`:case`[`:case`*`:case`}`:case void 0:return!1;case`{`:return C(e.slice(n,t))}return e[t-1]===` `&&C(e.slice(n,t))}function S(e,t){return e.replace(t,``)}function C(e){let t=e.replace(ba,`
`),n=xa.exec(e)[1].length;return new Ma(t,n)}}},Ma=class{constructor(e,t){this.value=e,this.length=t}},Na=class extends Array{static from(e){return e instanceof this?e:new this(e)}},Pa=class extends Na{constructor(e){if(super(),Symbol.iterator in Object(e))this.iterator=e[Symbol.iterator]();else throw TypeError(`Argument must implement the iteration protocol.`)}[Symbol.iterator](){let e=this,t=0;return{next(){return e.length<=t&&e.push(e.iterator.next()),e[t++]}}}touchNext(e=1){let t=0;for(;t++<e;){let e=this[this.length-1];if(e&&e.done)break;this.push(this.iterator.next())}return this[this.length-1]}},Fa=class{constructor(e,t){this.options=t,this.format=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e);return this._format(n,r,t)??e},this.formatAttrs=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e);return this._formatAttrs(n,r,t)??{}},this.formatWithAttrs=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e),i=this._format(n,r,t);return{value:i??e,attributes:this._formatAttrs(n,r,t)??{},hasValue:i!==null}},this.$t=this.format,this.$ta=this.formatAttrs,this.bundles=e}getBundle(e){return Iu(this.bundles.value,e)}getMessage(e,t){let n=e?.getMessage(t);return n===void 0?(this.options.warnMissing(t),null):n}formatPattern(e,t,n,r){let i=[],a=this.mapArgs(r),o=e.formatPattern(n,a,i);for(let e of i)Bu(`Error when formatting message with key [${t}]`,e);return o}mapArgs(e){if(e==null)return e;let t=this.options.mapVariable;if(t==null)return e;let n={};for(let[r,i]of Object.entries(e))n[r]=t(i)??i;return n}_format(e,t,n){return e===null||t===null||t.value===null?null:this.formatPattern(e,t.id,t.value,n)}_formatAttrs(e,t,n){if(e===null||t===null)return null;let r={};for(let[i,a]of Object.entries(t.attributes))r[i]=this.formatPattern(e,t.id,a,n);return r}},Ia=Symbol(`root-context`),La=/-(\w)/g,Ra=/<|&#?\w+;/,za={global:[`title`,`aria-label`,`aria-valuetext`,`aria-moz-hint`],a:[`download`],area:[`download`,`alt`],input:[`alt`,`placeholder`],menuitem:[`label`],menu:[`label`],optgroup:[`label`],option:[`label`],track:[`label`],img:[`alt`],textarea:[`placeholder`],th:[`abbr`]},Ba=r({default:()=>Va}),Va=`# Time units
nth = 
    { $n ->
        [1] first
        [2] second
        [3] third
        [4] fourth
        *[other] {$n}th
    }

seconds = 
    { $n ->
        [one] 1 second
        *[other] {$n} seconds
    }

minutes = 
    { $n ->
        [one] 1 minute
        *[other] {$n} minutes
    }

hours = 
    { $n ->
        [one] 1 hour
        *[other] {$n} hours
    }

longdate = DATETIME($date, dateStyle: "long")

# Basic UI
close = Close
loading = Loading...
intro = Intro / Instructions
next = Next
previous = Previous
question_n = Question {$n}
extracredit = Extra Credit
jumptocontent = Skip Navigation

# Launch section
launch-continue_assess = Resume
launch-retake_assess = Retake
launch-start_assess = Start
launch-timewarning = This assessment has a time limit. Once you start the assessment, the timer will not pause for any reason. Are you sure you are ready to start?
launch-resetmsg = Teachers: you can reset your attempts on this assessment if desired.
launch-doreset = Reset
launch-view_as_stu = Acting as student: {$name}
launch-scorelist = Score List
launch-itemanalysis = Item Analysis
launch-gblinks = Gradebook Links
launch-a11ywarn = If you are using a screenreader, you should turn on the drawing accessibility option, and set math entry to calculator-style.

# Closed section
closed-hidden = This assessment is not currently available.
closed-notyet = This assessment is not yet available. It will be available {$sd} until {$ed}.
closed-pastdue = This assessment was due {$ed}.
closed-pasttime = The timelimit has expired on this assessment.
closed-needprereq = You have not yet met the prerequisite requirements to work on this assessment
closed-prereqreq = Prerequisite: {$str}.
closed-no_attempts = You have used all your attempts at this assessment.
closed-retakewait = This assessment requires a break between retakes. You can retake the assessment at: {$date}.
closed-latepassn = 
    { $n ->
        [one] You have one LatePass available.
        *[other] You have {$n} LatePasses available.
    }
closed-latepass_needed = 
    { $n ->
        [one] You can redeem one LatePass to reopen this assessment until {$date}
        *[other] You can redeem {$n} LatePasses to reopen this assessment until {$date}
    }
closed-practice_no_latepass = This assessment is now open for un-graded practice.
closed-practice_w_latepass = You can also open the assessment for un-graded practice.
closed-will_block_latepass = If you do so, you will not be able to later use a LatePass.
closed-confirm = Are you SURE you want to do this? If you do, you will not be able to later use a LatePass.
closed-can_view_scored = You can review your scored assessment.
closed-view_scored = View scored assessment
closed-use_latepass = 
    { $n ->
        [one] Redeem LatePass
        *[other] Redeem {$n} LatePasses
    }
closed-do_practice = Practice
closed-unsubmitted_pastdue = You have an unsubmitted assessment attempt.
closed-unsubmitted_overtime = You have an unsubmitted assessment attempt whose time limit has expired.
closed-submit_now = Submit it now
closed-exit = Exit
assessment-back_to_course = Back to class
closed-teacher_preview = This assessment is closed to students, but you can preview it.
closed-teacher_preview_button = Student Preview
closed-teacher_previewall_button = Teacher Preview

# Due dialog
duedialog-due = Due Date Reached
duedialog-nowdue = This assessment is due now.
duedialog-byq_unsubmitted = You have work that has not yet been submitted for grading.
duedialog-bya_unsubmitted = This assessment attempt has not been submitted for grading.
duedialog-submitnow = Submit for grading

# Set list
setlist-practice = This assessment is in un-graded practice mode.
setlist-points_possible = {$pts} points possible.
setlist-due_at = Due {$date}.
setlist-originally_due = Originally due {$date}.
setlist-latepass_used = 
    { $n ->
        [one] You used one LatePass.
        *[other] You used {$n} LatePasses.
    }
setlist-extension = You were granted an extension.
setlist-penalty = A penalty of {$p}% will be applied.
setlist-penalty_after = A penalty of {$p}% will be applied after {$date}.
setlist-penalty_interval = A penalty of {$p}% every {$hrs} hours is being applied for late work; a {$cur}% penalty currently applies.
setlist-penalty_interval_after = A penalty of {$p}% every {$hrs} hours will be applied after {$date}.
setlist-earlybonus = A bonus of {$p}% will be applied until {$date}.
setlist-take = 
    { $n ->
        [one] You can take this assessment one time.
        *[other] You can take this assessment {$n} times.
    }
setlist-take_more = 
    { $n ->
        [one] You can take this assessment one more time.
        *[other] You can take this assessment {$n} more times.
    }
setlist-attempt_inprogress = You have an assessment attempt in progress.
setlist-cur_attempt_n_of = You are working on attempt {$n} of {$nmax}.
setlist-keep_highest_q = Best attempt on each question recorded as grade.
setlist-keep_highest = Highest scored attempt recorded as grade.
setlist-keep_average = Average score recorded as grade.
setlist-keep_last = Last attempt recorded as grade.
setlist-retake_penalty = A penalty of {$p}% will be applied on the next retake.
setlist-time_expires = Your current assessment time limit expires at {$date}.
setlist-time_expires_wgrace = Your current assessment time limit expires at {$date}, and the grace period ends {$grace}.
setlist-time_expired = Your current assessment time limit expired at {$date}.
setlist-time_grace_expires = Your current assessment time limit expired at {$date}. The grace period ends {$grace}.
setlist-timelimit = Time limit: {$time}.
setlist-timelimit_wgrace = Time limit: {$time}, with a grace period of {$grace}.
setlist-timelimit_wgrace_penalty = Time limit: {$time}, with a grace period of {$grace} subject to a {$penalty}% penalty.
setlist-timelimit_extend = Extended from the original {$time}.
setlist-timelimit_restricted = Because of the upcoming due date, your time limit will expire at the due date, {$due}.
setlist-timelimit_wgrace_restricted = Time limit: {$time}, with a grace period which expires at the due date, {$due}.
setlist-timelimit_wgrace_restricted_penalty = Time limit: {$time}, with a grace period subject to a {$penalty}% penalty which expires at the due date, {$due}.
setlist-timelimit_ext = You have been given a {$n} minute extension on the time limit
setlist-timelimit_ext_used = You have used a {$n} minute timelimit extension
setlist-excused = You have been excused from this assignment. It will not be counted in your grade.
setlist-submitnote = Submit your unsubmitted attempt for scoring.
setlist-submitretake = Submit your unsubmitted attempt for scoring and to be able to retake the assessment.
setlist-latepass_needed = 
    { $n ->
        [one] You can redeem one LatePass to extend the due date to {$date}
        *[other] You can redeem {$n} LatePasses to extend the due date to {$date}
    }
setlist-retakewait = 
    { $n ->
        [one] You must wait 1 hour between retakes
        *[other] You must waitn {$n} hours between retakes
    }
    
# Group
group-isgroup = This is a group assessment.
group-teacher_auto = This assessment allows students to select their own group members, up to {$n}.
group-teacher_preset = This assessment uses groups that the instructor must create in advance.
group-needpreset = You are not yet a member of a group. Contact your instructor to be added to a group.
group-members = Group Members
group-max = max {$n}
group-remove = Remove
group-add = Add to group:
group-select = Select...
group-addbutton = Add

# Password
password-requires = This assessment requires a password.
password-label = Password:

# Question info
qinfo-tryn = Try {$n} of {$nmax}
qinfo-regenn = Version {$n} of {$nmax}
qinfo-tries_remaining = 
    { $n ->
        [one] 1 try on this question remaining
        *[other] {$n} tries on this question remaining
    }
qinfo-tries_remaining_range = {$min} to {$max} tries remaining depending on the part - see Details
qinfo-regens_remaining = 
    { $n ->
        [one] You can Get a Similar Question 1 more time
        *[other] You can Get a Similar Question {$n} more times
    }

# Question
question-submit = Check answer
question-checkans = Check answer
question-saveans = Save answer
question-send = Submit answer
question-checking = Checking...
question-slow = This is taking longer than usual. Keep this page open; your answer stays in the box.
question-sending = Sending...
question-next = Next question
question-submit_seqnext = Check part
question-send_seqnext = Submit part
question-checkans_seqnext = Check Part Answer
question-saveans_seqnext = Next Part
question-submit_submitall = Check all parts
question-send_submitall = Submit all parts
question-checkans_submitall = Check All Parts
question-saveans_submitall = Save All Parts
question-withdrawn = This question was withdrawn by the instructor. You do not need to complete this question.
question-jump_to_answer = Jump to Answer
question-jump_warn = This will use up your remaining tries at this version of the question.
question-showwork = Show work here by typing it or attaching a file or picture
question-showwork_n = Work for question {$n}
question-uploadwork = Show work here by attaching a file or picture
question-prep-upload = Preparing upload...
question-uploading = Uploading...
question-intronext = To begin, navigate to a question using the selector or > Next button above.
question-firstq = First Question

# Drill
drill-goal_time_maxcorrect = Do as many questions as possible in {$n} seconds.
drill-goal_count_time = Complete {$n} questions as quickly as possible.
drill-goal_count_correct_time = Complete {$n} questions correctly as quickly as possible.
drill-goal_count_correct_attempts = Complete {$n} questions correctly with as few errors as possible.
drill-goal_streak_time = Complete {$n} questions correctly in a row as quickly as possible.
drill-goal_streak_attempts = Complete {$n} questions correctly in a row with as few errors as possible.
drill-start = Start
drill-incorrect_tryagain = Incorrect. Try again.
drill-partial_tryagain = Partially incorrect. Try again.
drill-correct_next = Correct. Try the next question.
drill-incorrect_next = Incorrect, and out of tries. Try the next question.
drill-partial_next = Partially incorrect, and out of tries. Try the next question.
drill-outoftries = Out of tries. Review the answer below, then continue.
drill-next = Next Question
drill-complete = Nice work!
drill-restart = Try Again
drill-result_time_maxcorrect =
    { $correct ->
        [one] In {$n} seconds limit, 1 question correct.
        *[other] In {$n} seconds limit, {$correct} questions correct.
    }
drill-result_count_time =
    { $n ->
        [one] Attempted 1 question in {$time} seconds.
        *[other] Attempted {$n} questions in {$time} seconds.
    }
drill-result_count_correct_time =
    { $n ->
        [one] 1 question correct in {$time} seconds.
        *[other] {$n} questions correct in {$time} seconds.
    }
drill-result_count_correct_attempts =
    { $n ->
        [one] 1 question correct in {$attempts} attempts.
        *[other] {$n} questions correct in {$attempts} attempts.
    }
drill-result_streak_time =
    { $n ->
        [one] 1 question correct in a row in {$time} seconds.
        *[other] {$n} questions correct in a row in {$time} seconds.
    }
drill-result_streak_attempts =
    { $n ->
        [one] 1 question correct in a row in {$attempts} attempts.
        *[other] {$n} questions correct in a row in {$attempts} attempts.
    }
drill-progress_time_maxcorrect =
    { $count ->
        [one] Progress: 1 question correct.
        *[other] Progress: {$count} questions correct.
    }
drill-progress_count_time = Progress: {$count} of {$n} questions attempted.
drill-progress_count_correct = Progress: {$count} of {$n} questions answered correctly.
drill-progress_streak = Progress: Streak of {$count} out of {$n} correct in a row.
drill-best_correct = Personal best: {$n} correct
drill-best_time = Personal best: {$n} seconds
drill-best_attempts = Personal best: {$n} attempts
drill-history_title = Drill Attempt History

# Header
header-score = Score: {$pts}/{$poss}
header-practicescore = Practice score: {$pts}/{$poss}
header-possible = 
    { $n ->
        [one] 1 point possible
        *[other] {$n} points possible
    }
header-answered = Answered: {$n}/{$tot}
header-to_retry = {$n} to try again
header-drills_completed = Drills completed: {$n}/{$tot}
header-assess_submit = Turn in
header-keep_working = Keep working
header-tries_left =
    { $n ->
        [one] 1 try left
        *[other] {$n} tries left
    }
header-tries_left_range = {$min} to {$max} tries left
header-review_progress = Review progress
header-resources_header = Resources
header-pts = 
    { $n ->
        [one] 1 pt
        *[other] {$n} pts
    }
header-details = Details
header-warn_unattempted = There appears to be unattempted questions. Are you sure you want to submit now?
header-withdrawn = Question withdrawn
header-use_mq = Use equation editor
header-enable_mq = Turn on math keyboard
header-disable_mq = Turn off math keyboard
header-work_save = Save progress
header-work_unsaved = Not saved yet
header-work_saved = Progress saved
header-math_keys = Math keyboard
header-work_save_avail = Save progress button available
header-work_saving = Saving...
header-confirm_assess_submit = Turn in {$name}? You can't change your answers after you turn it in.
header-confirm_assess_all_answered =
    { $tot ->
        [one] You answered the question.
        *[other] You answered all {$tot} questions.
    } Turn in {$name}? You can't change your answers after you turn it in.
header-confirm_assess_unattempted_submit = 
    { $n ->
        [one] No answer yet for question {$list}.
        *[other] No answer yet for questions {$list}.
    } Turn in {$name} anyway? You can't change your answers after you turn it in.
header-confirm_assess_nowork_submit = You have not added your work. Turn in {$name} anyway? You can't add work after you turn it in.
header-preview_all = Instructor Preview of All Questions

# Resource
resource-sidebar = Open in a sidebar
resource-newtab = Open in a new tab

# Text
text-hide = Hide text
text-show = Show question text

# Single-session claim overlay
claim-lost-title = Assessment opened elsewhere
claim-lost-body = This assessment attempt has been opened in another browser or session, so it can no longer be used here. Anything you entered here after that point was not saved.
claim-offline-title = Connection lost
claim-offline-body = Your connection to the server has been interrupted. The questions are hidden until it is restored. Please check your internet connection; this page will continue automatically once you are back online.

# Errors
error-error = Error
error-invalid_password = The password you entered was invalid
error-invalid_aid = Invalid assessment ID
error-invalid_record = This assessment record is incomplete or unavailable. Please contact your instructor or site administrator before trying again.
error-no_access = You must be a student, teacher, or tutor to access this assessment
error-teacher_only = You must be a teacher to access this feature
error-missing_param = Missing required parameter on API call
error-not_avail = The assessment is not currently available
error-not_ready = The assessment is not ready for this action
error-not_practice = The assessment is no longer in practice mode. Go back and open the assessment again.
error-timelimit_expired = Timelimit has expired
error-timesup_submitting = Timelimit has expired. Submitting now.
error-workafter_expired = Time for adding work after has expired
error-workafter_submitting = Time for adding work after has expired. Saving now.
error-out_of_regens = No more Get a Similar Question remain
error-need_group = Cannot start the assessment until you have been added to a group
error-out_of_attempts = You have used all your assessment attempts
error-already_submitted = Submission rejected. You have submitted this assessment elsewhere since it was displayed here, so the question(s) you were trying to submit may be out of date.
error-no_active_attempt = You do not have an active attempt
error-no_session = Your login session expired. To continue you will need to log in again.
error-lti_no_session = Your session expired. Please go back to your LMS and open the assignment again.
error-fast_regen = Hey, how about slowing down and trying the problem before hitting Get a Similar Question? Wait 5 seconds before trying again.
error-attempt_in_use = This assessment is already open in another browser or device with this account. Close it there, or wait a few minutes and try again.
error-nochange = Your answers have not changed since your last submission.
error-noserver = The site is not responding
error-parseerror = Server sent an invalid response
error-livepoll_wrongquestion = Submitted question is not the current question.
error-livepoll_notopen = This question is not open for submissions.
error-need_relaunch = Necessary information is missing. Please go back to your LMS and open the assignment again.
error-ytnotready = YouTube is not ready yet. Please be patient for a few seconds.
error-file_upload_error = Error uploading file
error-file_toolarge = Error uploading file - too large. Must be under 15MB
error-file_invalidtype = Error uploading file - invalid file type

# Confirm
confirm-ok = OK
confirm-cancel = Cancel
confirm-confirm = Confirm

# Score result
scoreresult-correct = Correct
scoreresult-incorrect = Not correct
scoreresult-partial = Partially correct
scoreresult-retry = Retry this question
scoreresult-next = Next question
scoreresult-retryq = Change your answer and check again.
scoreresult-trysimilar = Get a similar question
scoreresult-scorepts = 
    { $poss ->
        [one] {$pts} of {$poss} pt
        *[other] {$pts} of {$poss} pts
    }
scoreresult-figure_fraction = Partial credit ({ $percent }% correct). Points are rounded.
scoreresult-scorelast = Score on last try:
scoreresult-score_so_far = Score so far:
scoreresult-submitted = Question submitted.
scoreresult-see_details = See Details for more.
scoreresult-manual_grade = Your instructor still needs to grade the written work in this question.
scoreresult-jumptoincorrect = Jump to first editable incorrect part
scoreresult-jumptoincorrectstart = Jump to start of first editable incorrect part
scoreresult-jumptolast = Jump to after last submitted part
scoreresult-allpartscorrect = All graded parts are correct.
scoreresult-onepartincorrect = At least one scored part is incorrect.

# Sequential Score results
seqresult-incorrect = One or more answers were incorrect
seqresult-continue = Continue working on this part
seqresult-next = Continue to the next part

# Summary
summary-progress_title = Progress for {$name}
summary-results_title = Turned in: {$name}
summary-nothing_to_turn_in = Your answers are saved as you go. There is nothing to turn in.
summary-all_answered = You answered every question. Your teacher can see your work, and there is nothing to turn in.
summary-right_count = { $tot ->
    [one] { $n ->
        [one] You got it right.
       *[other] You did not get it right this time.
    }
   *[other] You got { $n } of { $tot } questions right.
}
summary-no_total = Your work is turned in.
summary-teacher_has_it = Your teacher can see it now.
summary-not_turned_in = Not turned in yet.
summary-saved_not_turned_in = Saved. Not turned in yet.
summary-find_in = You can find this any time in
summary-grades = Grades
summary-next_due = Next: {$name} · {$due}
summary-viewwork_work = You can view your work in the gradebook.
summary-viewwork_work_after = You can view your work in the gradebook after the due date.
summary-viewwork_immediately = You can view your work and scores in the gradebook.
summary-viewwork_after_due = You can view your work and scores in the gradebook after the due date.
summary-viewwork_work_scores_after = You can view your work in the gradebook, and scores after the due date.
summary-viewwork_work_after_lp = You can view your work in the gradebook after the LatePass period.
summary-viewwork_after_lp = You can view your work and scores in the gradebook after the LatePass period.
summary-viewwork_never = { " " }
summary-score = Score
summary-recordedscore = Recorded Score
summary-not_graded = Not graded yet
summary-still_waiting = Your teacher still needs to grade some of your answers.
summary-use_override = Instructor grade override is recorded
summary-scorepts = 
    { $poss ->
        [one] {$pts} of {$poss} pt
        *[other] {$pts} of {$poss} pts
    }
summary-retake_penalty = {$n}% retake penalty applied
summary-late_penalty = {$n}% late work penalty applied
summary-scorelist = Score List
summary-reshowquestions = Review Questions
summary-new_excused = Based on your results in this assessment, the following assessments have been excused:

# Score list
scorelist-question = Question
scorelist-score = Score
scorelist-pts = 
    { $poss ->
        [one] {$pts} of {$poss} pt
        *[other] {$pts} of {$poss} pts
    }
scorelist-unattempted = Unattempted

# Category list
catlist-category = Category
catlist-score = Score
catlist-pts = 
    { $poss ->
        [one] {$pts} of {$poss} pt
        *[other] {$pts} of {$poss} pts
    }

# Previous attempts
prev-previous_attempts = Previous Attempts
prev-scored_attempts = Scored Attempts
prev-all_attempts = All Attempts
prev-date = Date
prev-score = Score
prev-so_far = {$pct}% so far
prev-viewingb = Review your work

# Penalties
penalties-applied = Penalties/bonus applied
penalties-retry = Retry penalty
penalties-regen = Assessment retake penalty
penalties-trysimilar = Try Similar Question penalty
penalties-late = Late work penalty
penalties-early = Early work bonus
penalties-overtime = Overtime penalty

# Question details
qdetails-question_details = Question Details
qdetails-part = Part
qdetails-lasttry = Results on last try:
qdetails-score = Score
qdetails-try = Tries Remaining
qdetails-penalties = Penalties
qdetails-category = Category
qdetails-gbscore = Recorded score
qdetails-bestpractice = Best practice score
qdetails-lastscore = Score on last try
qdetails-score_so_far = Score so far
qdetails-awaiting_grade = Awaiting instructor grading
qdetails-answered = Answered
qdetails-license = License
qdetails-extracredit = This question is extra credit

# Timer
timer-hrs = 
    { $n ->
        [one] hr
        *[other] hrs
    }
timer-min = 
    { $n ->
        [one] min
        *[other] mins
    }
timer-overtime = Overtime
timer-show = Show timelimit countdown
timer-sr-remaining = { $time } remaining

# Help
helps-help = Question Help
helps-message_instructor = Message instructor
helps-post_to_forum = Post to forum
helps-video = Video
helps-read = Read
helps-written_example = Written Example

# Unload warnings
unload-alert = Alert
unload-unsubmitted_questions = You have entered answers that have not yet been submitted. Are you sure you want to leave?
unload-unsubmitted_assessment = You have not submitted your assessment for grading yet. Don't forget to come back and do that.
unload-unsubmitted_done_assessment = You have attempted every question, but have not submitted your assessment yet. Don't forget to come back and do that.
unload-unsubmitted_work = You have unsubmitted work. If you leave now your work will be lost. Are you sure you want to leave?

# Pages
pages-next = Next Page

# Print
print-print_version = Print Ready Version
print-print = Print
print-hide_text = Hide Intro and Between-Question Text
print-show_text = Show Intro and Between-Question Text
print-hide_qs = Hide Questions
print-show_qs = Show Questions

# Video cued
videocued-start = Play video
videocued-continue = Continue video to {$title}
videocued-skipto = Jump video to {$title}

# Live poll
livepoll-settings = LivePoll Settings
livepoll-show_question_default = Show question on this screen when first selected
livepoll-show_results_live_default = Show results as they come in on this screen
livepoll-show_results_after = Show results on this screen after question is closed
livepoll-show_answers_after = Show correct answers automatically after question is closed
livepoll-use_timer = Use question timer
livepoll-seconds = seconds
livepoll-show_question = Show question on this screen
livepoll-show_results = Show results
livepoll-show_answers = Show correct answers
livepoll-stucnt = 
    { $n ->
        [0] No students
        [one] 1 student
        *[other] {$n} students
    }
livepoll-open_input = Open student input
livepoll-close_input = Close student input
livepoll-new_version = Generate a similar question
livepoll-waiting = Waiting for the instructor to start a question
livepoll-numresults = 
    { $n ->
        [one] 1 result received
        *[other] {$n} results received
    }
livepoll-answer = Answer
livepoll-frequency = Frequency

# LTI
lti-more = More options
lti-userprefs = User Preferences
lti-msgs = 
    { $n ->
        [0] Messages
        [one] Messages (1 new)
        *[other] Messages ({$n} new)
    }
lti-forum = 
    { $n ->
        [0] Forum
        [one] Forum (1 new)
        *[other] Forum ({$n} new)
    }
lti-use_latepass = Redeem LatePass

# Icons
icons-retake = Reattempts
icons-calendar = Date
icons-retry = Retries
icons-alert = Alert
icons-info = Info
icons-timer = Timer
icons-lock = Lock
icons-square-check = Check
icons-group = Group
icons-incorrect = Incorrect
icons-correct = Correct
icons-partial = Partially correct
icons-dot = Dot
icons-attempted = Attempted
icons-partattempted = Partially attempted
icons-unattempted = Unattempted
icons-print = Print
icons-left = Previous
icons-right = Next
icons-downarrow = Expand
icons-file = File
icons-close = Close
icons-message = Message
icons-forum = Forum
icons-video = Video
icons-eqned = Equation editor
icons-eqnedoff = Equation editor disabled
icons-more = More
icons-clipboard = Clipboard
icons-rubric = Rubric
icons-none = 

# Gradebook
gradebook-detail_title = Student work
gradebook-started = Started
gradebook-lastchange = Last Changed
gradebook-time_onscreen = 
    { $n ->
        [one] Total time questions were on-screen
        *[other] Total time questions were on-screen (all attempts)
    }
gradebook-time_on_version = Time spent on this version
gradebook-due = Due Date
gradebook-originally_due = Originally Due
gradebook-make_exception = Make Exception
gradebook-edit_exception = Edit Exception
gradebook-attempt_n = Attempt {$n}
gradebook-version_n = Version {$n}
gradebook-scored_attempt = Scored attempt
gradebook-practice_attempt = Practice attempt
gradebook-submitted = Submitted
gradebook-scored = scored
gradebook-score = Score
gradebook-not_started = Not started
gradebook-not_submitted = Not submitted
gradebook-best_on_question = Grade is calculated on the best version of each question
gradebook-keep_best = Grade is calculated on the best assessment attempt
gradebook-keep_avg = Grade is calculated on the average of all assessment attempts
gradebook-keep_last = Grade is calculated on the last assessment attempt
gradebook-full_credit_parts = Full credit all parts
gradebook-full_manual_parts = Full credit all manually-graded parts
gradebook-full_credit = Full credit
gradebook-add_feedback = Add feedback
gradebook-feedback = Feedback
gradebook-try_copy = Try a copy
gradebook-copy_title = Drawing copy · {$label}
gradebook-copy_note = Experiment here without changing the submitted drawing or grade. Closing discards your edits.
gradebook-copy_reset = Restore submitted drawing
gradebook-copy_error = This drawing could not be copied. The submitted work is unchanged.
gradebook-feedback_for = Feedback for {$name}
gradebook-general_feedback = General feedback
gradebook-use_in_msg = Use in Message
gradebook-msg_student = Message student
gradebook-clear_hdr = Delete confirmation
gradebook-clear_all = Delete all attempts
gradebook-clear_attempt = Delete this attempt
gradebook-clear_qwork = Delete work on question
gradebook-question_id = Question ID
gradebook-seed = Seed
gradebook-msg_owner = Message owner to report problems
gradebook-had_help = Had help available
gradebook-save = Save changes
gradebook-save_return = Save and return
gradebook-savenext = Save and next student
gradebook-return = Return to Gradebook
gradebook-back_grades = Back to your grades
gradebook-show_instructions = Show instructions
gradebook-hide_instructions = Hide instructions
gradebook-grade_title = Grade work
gradebook-saved_position = Saved. {$done} of {$total} graded, {$left} left.
gradebook-still_saving = Still saving. Keep this page open.
gradebook-position = {$done} of {$total} graded
gradebook-teacher_comment = Your teacher's comment
gradebook-all_graded = That was the last one waiting.
gradebook-your_score = Your score: {$score}
gradebook-score_so_far = Your score so far: {$score}
gradebook-teacher_said = From your teacher
gradebook-details = Dates and details
gradebook-enter_number = Enter a number
gradebook-not_graded = Not graded yet
gradebook-ai_heading = AI grading suggestions
gradebook-ai_suggests = AI suggests counting this as correct
gradebook-ai_needs_you = Needs your grading
gradebook-ai_needs_teacher = Needs the teacher's grading
gradebook-ai_view_only = No credit until a teacher who can change scores decides.
gradebook-ai_answered = Student answered:
gradebook-ai_suggest_note = No credit until you approve. Approving gives { $points } of { $possible } points.
gradebook-ai_failed_note = The AI could not check this answer. It has no credit yet; type a score out of { $possible } in the score box.
gradebook-ai_approve = Approve ({ $points ->
    [one] 1 point
   *[other] { $points } points
})
gradebook-ai_decline = Decline ({ $points } points)
gradebook-ai_type = Type a score
gradebook-ai_approve_label = Approve ({ $points ->
    [one] 1 point
   *[other] { $points } points
}), question { $question } part { $part }
gradebook-ai_decline_label = Decline ({ $points } points), question { $question } part { $part }
gradebook-ai_type_label = Type a score, question { $question } part { $part }
gradebook-ai_approved = Approved: { $points } of { $possible } points.
gradebook-ai_declined = Declined: { $points } of { $possible } points.
gradebook-ai_scored = Graded: { $points } of { $possible } points.
gradebook-ai_still_unsaved = Your other changes are not saved yet.
gradebook-ai_save_fail = Not saved. Check your connection and try again.
gradebook-ai_list_label = Answers waiting for you
gradebook-ai_waiting = { $n ->
    [one] 1 AI suggestion is waiting for your approval.
   *[other] { $n } AI suggestions are waiting for your approval.
}
gradebook-ai_failed_count = { $n ->
    [one] 1 answer the AI could not check needs your grading.
   *[other] { $n } answers the AI could not check need your grading.
}
gradebook-not_graded_count = { $n ->
    [one] 1 question not graded yet.
   *[other] { $n } questions not graded yet.
}
gradebook-graded_of = { $total ->
    [one] { $done } of 1 question graded.
   *[other] { $done } of { $total } questions graded.
}
gradebook-more = Dates, attempts and other actions
gradebook-add_general = Comment on the whole assignment
gradebook-back_waiting = Back to work to grade
gradebook-save_grade_next = Save and grade next: { $name }
gradebook-grade_next = Grade next: { $name }
gradebook-next_student = Next Student
gradebook-saved_score = Saved. Score in gradebook: { $score }
gradebook-gb_score = Score in Gradebook
gradebook-override = Override score
gradebook-overridden = Overridden by teacher
gradebook-assess_excused = This assessment has been excused.
gradebook-multi_ip = This student accessed this assessment from more than one IP address, which could be a sign of the assessment being shared. It can also happen innocently, such as when switching between wifi and mobile data.
gradebook-multi_ip_blocked = { $n } attempt(s) to open it from another session were blocked.
gradebook-unexcuse = Unexcuse
gradebook-view_as_stu = View as student
gradebook-print = Print version
gradebook-filters = Filters and Options
gradebook-hide = Hide
gradebook-hide_perfect = Score = 100% (before penalties)
gradebook-hide_100 = Score ≥ 100% (after penalties)
gradebook-hide_nonzero = 0 < score < 100% (before penalties)
gradebook-hide_zero = Score = 0
gradebook-hide_fb = Questions with Feedback
gradebook-hide_nowork = Questions without Work
gradebook-hide_unans = Unanswered questions
gradebook-quick_grade = Quick grade
gradebook-saving = Saving...
gradebook-saved = Saved
gradebook-save_fail = Error saving
gradebook-clear_completely_msg = Delete all student attempts, as if the student never started the assessment. If the student takes the assessment, they will get new versions of all questions.
gradebook-clear_all_work_msg = Delete all student work, but retain the most recent question versions.
gradebook-clear_attempt_regen_msg = Delete this assessment attempt completely. If the student retakes the assessment, they will get new versions of all questions.
gradebook-clear_attempt_msg = Delete work on this attempt. Student will be able to redo this attempt with the same question versions.
gradebook-clear_qver_regen_msg = Delete this question version entirely.
gradebook-clear_qver_regen_msg2 = Delete student work on this question version, and generate a new version of the question.
gradebook-clear_qver_msg = Delete student work on this question version, but keep the version.
gradebook-clear_warning = WARNING: This action will delete student data and CAN NOT be undone.
gradebook-unsaved_warn = Warning: You have unsaved score or feedback changes. If you change versions now, your changes will be discarded.
gradebook-unsubmitted = This assessment attempt has not been submitted for grading.
gradebook-show_tries = Show all tries
gradebook-show_penalties = Show applied penalties
gradebook-show_autosaves = Show autosaves
gradebook-all_tries = All Tries
gradebook-part_n = Part {$n}
gradebook-try_n = Try {$n}
gradebook-autosaves = Autosaves
gradebook-autosave_info = Autosaves have been entered by the student but not submitted for grading, so are not included in the scoring.
gradebook-autosave_byassess = Autosaves will be scored when the assessment attempt is submitted for scoring.
gradebook-has_autosaves = This student has autosaved answers that have not been submitted for scoring.
gradebook-score_autosaves = Score autosaves now
gradebook-view_edit = View/Edit Question
gradebook-show_all_ans = Show All Answers
gradebook-show_all_work = Show All Work
gradebook-no_versions = No assessment attempts available to view yet
gradebook-minutes = minutes
gradebook-avail_never = Grade is currently hidden by the teacher.
gradebook-avail_manual = Grade is currently hidden by the teacher.
gradebook-avail_after_take = Will show after you submit an assessment attempt.
gradebook-avail_after_due = Will show after the due date.
gradebook-avail_after_lp = Will show after the LatePass period.
gradebook-latepass_blocked_practice = Use of a LatePass is currently blocked because the student viewed the assessment in practice mode.
gradebook-latepass_blocked_gb = Use of a LatePass is currently blocked because the student viewed the assessment answers in the gradebook.
gradebook-latepass_blocked_lpcutoff = Use of a LatePass is currently blocked because it is past the LatePass cutoff date.
gradebook-latepass_blocked_courseend = Use of a LatePass is currently blocked because it is past the course end date.
gradebook-latepass_blocked_pastdue = Use of a LatePass is currently blocked because it is past the due date, and LatePasses are set to only allow use before.
gradebook-latepass_blocked_toolate = Use of a LatePass is currently blocked because it is too far past the due date to be reopened using the allowed number of LatePasses.
gradebook-latepass_blocked_toofew = Use of a LatePass is currently blocked because the student does not have enough LatePasses.
gradebook-clear_latepass_block = Clear Block
gradebook-showwork = View Work
gradebook-hidework = Hide Work
gradebook-nowork = No Work Added
gradebook-workon = ShowWork Enabled
gradebook-show_excused = Show Auto-Excused
gradebook-hide_excused = Hide Auto-Excused
gradebook-excused_list = Based on the results of this assessment, the following assessments have been excused:
gradebook-show_endmsg = Show End Message
gradebook-hide_endmsg = Hide End Message
gradebook-has_timeext = Has a {$n} minute time limit extension available
gradebook-used_timeext = Used a {$n} minute time limit extension
gradebook-attemptext = Exception given for {$n} additional versions
gradebook-preview_files = Preview All Files
gradebook-introtexts = Intro and between-question text
gradebook-floating_scoreboxes = Floating Scoreboxes
gradebook-sidebyside = Side-by-Side
gradebook-no_edit = This page is view only. You can't change answers here.
gradebook-activitylog = Activity Log
gradebook-nextq = Next Question
gradebook-prevq = Previous Question
gradebook-oneatatime = One at a time
gradebook-a11yalt = Accessible alternative
gradebook-set_as_last = Move to Last
gradebook-setaslast_warn = This will move this attempt to be the last attempt, making it the scored attempt
gradebook-manualstatus0 = Grade has not been released to the student
gradebook-manualbutton0 = Release grade
gradebook-manualstatus1 = Grade has been released to the student
gradebook-manualbutton1 = Un-Release grade
gradebook-release_on_save = Release grade to student on Save
gradebook-attempt_score = Score on this attempt
gradebook-scoredirty = Score does not reflect unsaved changes

# Work
work-add = Add Work
work-hide = Hide work entry
work-noquestions = No questions require work
work-save = Save Work
work-duein = Work must be submitted by {$date}
work-save_continue = Save Work and Continue
work-add_prev = You can still show or attach work for the previous attempt
work-remove = Are you sure you want to remove this file?
work-all = Add work here for all questions
work-gbtitle = Work

# Regions
regions-questions = Questions and text
regions-q_and_vid = Video and questions
regions-pagenav = Page navigation
regions-qnav = Question navigation
regions-qvidnav = Video and question navigation
regions-aheader = Assessment info

# Links
links-settings = Settings
links-questions = Questions

# LatePass reasons
latepass-reason0 = LatePasses are not enabled.
latepass-reason2 = LatePasses cannot be used because it is past the LatePass cutoff time.
latepass-reason3 = LatePasses cannot be used because it is past the course end date.
latepass-reason4 = LatePasses cannot be used because it is past assessment end date, and LatePasses must be used before that.
latepass-reason5 = LatePasses cannot be used because it is too far past the due date for the allowed number to LatePasses to reopen it.
latepass-reason6 = LatePasses cannot be used because you do not have enough LatePasses to reopen this assesssment.
latepass-reason7 = LatePasses cannot be used because you have opened this assessment in Practice Mode, and that blocks use of LatePasses.
latepass-reason8 = LatePasses cannot be used because you have reviewed this assessment in the Gradebook, and that blocks use of LatePasses.
latepass-reason9 = LatePasses cannot be used because you are out of attempts.
latepass-reason10 = LatePasses cannot be used because the late penalty is already 100% or more.\r`,Ha=new oa(`en`),Ha.addResource(new ja(Va)),e(`t`,Ua=$u({bundles:[Ha]})),Wa=document.getElementsByTagName(`html`)[0].getAttribute(`lang`).substring(0,2),Wa!==`en`&&ed(Wa)}}})})();