var e=Object.defineProperty,t=(t,n)=>{let r=Object.setPrototypeOf({},null);for(var i in t)e(r,i,{get:t[i],enumerable:!0});return n&1||e(r,Symbol.toStringTag,{value:`Module`}),n&2?r:Object.preventExtensions(r)};(function(){let e=document.createElement(`link`).relList;if(e&&e.supports&&e.supports(`modulepreload`))return;for(let e of document.querySelectorAll(`link[rel="modulepreload"]`))n(e);new MutationObserver(e=>{for(let t of e)if(t.type===`childList`)for(let e of t.addedNodes)e.tagName===`LINK`&&e.rel===`modulepreload`&&n(e)}).observe(document,{childList:!0,subtree:!0});function t(e){let t={};return e.integrity&&(t.integrity=e.integrity),e.referrerPolicy&&(t.referrerPolicy=e.referrerPolicy),t.credentials=e.crossOrigin===`use-credentials`?`include`:e.crossOrigin===`anonymous`?`omit`:`same-origin`,t}function n(e){if(e.ep)return;e.ep=!0;let n=t(e);fetch(e.href,n)}})();function n(e){let t=Object.create(null);for(let n of e.split(`,`))t[n]=1;return e=>e in t}var r={},i=[],a=()=>{},o=()=>!1,s=e=>e.charCodeAt(0)===111&&e.charCodeAt(1)===110&&(e.charCodeAt(2)>122||e.charCodeAt(2)<97),c=e=>e.startsWith(`onUpdate:`),l=Object.assign,u=(e,t)=>{let n=e.indexOf(t);n>-1&&e.splice(n,1)},d=Object.prototype.hasOwnProperty,f=(e,t)=>d.call(e,t),p=Array.isArray,m=e=>C(e)===`[object Map]`,h=e=>C(e)===`[object Set]`,g=e=>C(e)===`[object Date]`,_=e=>typeof e==`function`,v=e=>typeof e==`string`,y=e=>typeof e==`symbol`,b=e=>typeof e==`object`&&!!e,x=e=>(b(e)||_(e))&&_(e.then)&&_(e.catch),S=Object.prototype.toString,C=e=>S.call(e),w=e=>C(e).slice(8,-1),T=e=>C(e)===`[object Object]`,E=e=>v(e)&&e!==`NaN`&&e[0]!==`-`&&``+parseInt(e,10)===e,ee=n(`,key,ref,ref_for,ref_key,onVnodeBeforeMount,onVnodeMounted,onVnodeBeforeUpdate,onVnodeUpdated,onVnodeBeforeUnmount,onVnodeUnmounted`),te=1e4,ne=e=>{let t=Object.create(null),n=0;return(r=>{let i=t[r];return i===void 0?(++n>te&&(t=Object.create(null),n=1),t[r]=e(r)):i})},re=/-\w/g,D=ne(e=>e.replace(re,e=>e.slice(1).toUpperCase())),ie=/\B([A-Z])/g,ae=ne(e=>e.replace(ie,`-$1`).toLowerCase()),oe=ne(e=>e.charAt(0).toUpperCase()+e.slice(1)),O=ne(e=>e?`on${oe(e)}`:``),se=(e,t)=>!Object.is(e,t),ce=(e,...t)=>{for(let n=0;n<e.length;n++)e[n](...t)},le=(e,t,n,r=!1)=>{Object.defineProperty(e,t,{configurable:!0,enumerable:!1,writable:r,value:n})},ue=e=>{let t=parseFloat(e);return isNaN(t)?e:t},de=e=>{let t=v(e)?Number(e):NaN;return isNaN(t)?e:t},fe,pe=()=>fe||(fe=typeof globalThis<`u`?globalThis:typeof self<`u`?self:typeof window<`u`?window:typeof global<`u`?global:{});function me(e){if(p(e)){let t={};for(let n=0;n<e.length;n++){let r=e[n],i=v(r)?ve(r):me(r);if(i)for(let e in i)t[e]=i[e]}return t}if(v(e)||b(e))return e}var he=/;(?![^(]*\))/g,ge=/:([^]+)/,_e=/"(?:[^"\\]|\\[^])*"|'(?:[^'\\]|\\[^])*'|\\[^]|\/\*[^]*?\*\//g;function ve(e){let t={};return e.replace(_e,e=>e.startsWith(`/*`)?``:e).split(he).forEach(e=>{if(e){let n=e.split(ge);n.length>1&&(t[n[0].trim()]=n[1].trim())}}),t}function k(e){let t=``;if(v(e))t=e;else if(p(e))for(let n=0;n<e.length;n++){let r=k(e[n]);r&&(t+=r+` `)}else if(b(e))for(let n in e)e[n]&&(t+=n+` `);return t.trim()}var ye=`itemscope,allowfullscreen,disablepictureinpicture,disableremoteplayback,formnovalidate,ismap,nomodule,novalidate,playsinline,readonly`,be=n(ye);ye+``;function xe(e){return!!e||e===``}function Se(e,t,n){if(e.length!==t.length)return!1;let r=!0;for(let i=0;r&&i<e.length;i++)r=Ee(e[i],t[i],n);return r}function Ce(e,t,n){if(e.size!==t.size)return!1;let r=Array.from(t),i=new Uint8Array(r.length);for(let t of e){let e=-1;for(let a=0;a<r.length;a++)if(!i[a]&&Ee(t,r[a],n)){e=a;break}if(e<0)return!1;i[e]=1}return!0}function we(e,t,n){let r=m(e),i=m(t);if(r||i||(r=h(e),i=h(t),r||i))return r&&i?Ce(e,t,n):!1;if(Object.keys(e).length!==Object.keys(t).length)return!1;for(let r in e){let i=f(e,r),a=f(t,r);if(i&&!a||!i&&a||!Ee(e[r],t[r],n))return!1}return Oe(e)===Oe(t)}function Te(e,t,n,r){n||(n=[new Map,new Map]);let[i,a]=n;if(i.has(e)||a.has(t))return i.get(e)===t&&a.get(t)===e;i.set(e,t),a.set(t,e);let o=r(e,t,n);return i.delete(e),a.delete(t),o}function Ee(e,t,n){if(e===t)return!0;let r=g(e),i=g(t);return r||i?r&&i?e.getTime()===t.getTime():!1:(r=y(e),i=y(t),r||i?e===t:(r=p(e),i=p(t),r||i?r&&i?Te(e,t,n,Se):!1:(r=b(e),i=b(t),r||i?!r||!i?!1:Te(e,t,n,we):String(e)===String(t))))}function De(e,t){return e.findIndex(e=>Ee(e,t))}function Oe(e){return Object.getPrototypeOf(e)===null&&e[Symbol.toPrimitive]==null&&typeof e.toString!=`function`&&typeof e.valueOf!=`function`?C(e):String(e)}var ke=e=>!!(e&&e.__v_isRef===!0),A=e=>v(e)?e:e==null?``:p(e)||b(e)&&(e.toString===S||!_(e.toString))?ke(e)?A(e.value):JSON.stringify(e,Ae,2):String(e),Ae=(e,t)=>ke(t)?Ae(e,t.value):m(t)?{[`Map(${t.size})`]:[...t.entries()].reduce((e,[t,n],r)=>(e[je(t,r)+` =>`]=n,e),{})}:h(t)?{[`Set(${t.size})`]:[...t.values()].map(e=>je(e))}:y(t)?je(t):b(t)&&!p(t)&&!T(t)?String(t):t,je=(e,t=``)=>y(e)?`Symbol(${e.description??t})`:e,j,Me=class{constructor(e=!1){this.detached=e,this._active=!0,this._on=0,this.effects=[],this.cleanups=[],this._isPaused=!1,this._warnOnRun=!0,this.__v_skip=!0,!e&&j&&(j.active?(this.parent=j,this.index=(j.scopes||(j.scopes=[])).push(this)-1):(this._active=!1,this._warnOnRun=!1))}get active(){return this._active}pause(){if(this._active){this._isPaused=!0;let e,t;if(this.scopes){let n=this.scopes.slice();for(e=0,t=n.length;e<t;e++)n[e].pause()}for(e=0,t=this.effects.length;e<t;e++)this.effects[e].pause()}}resume(){if(this._active&&this._isPaused){this._isPaused=!1;let e,t;if(this.scopes){let n=this.scopes.slice();for(e=0,t=n.length;e<t;e++)n[e].resume()}let n=this.effects.slice();for(e=0,t=n.length;e<t;e++)n[e].resume()}}run(e){if(this._active){let t=j;try{return j=this,e()}finally{j=t}}}on(){++this._on===1&&(this.prevScope=j,j=this)}off(){if(this._on>0&&--this._on===0){if(j===this)j=this.prevScope;else{let e=j;for(;e;){if(e.prevScope===this){e.prevScope=this.prevScope;break}e=e.prevScope}}this.prevScope=void 0}}stop(e){if(this._active){this._active=!1;let t,n;for(t=0,n=this.effects.length;t<n;t++)this.effects[t].stop();for(this.effects.length=0,t=0,n=this.cleanups.length;t<n;t++)this.cleanups[t]();if(this.cleanups.length=0,this.scopes){let e=this.scopes.slice();for(t=0,n=e.length;t<n;t++)e[t].stop(!0);this.scopes.length=0}if(!this.detached&&this.parent&&!e){let e=this.parent.scopes.pop();e&&e!==this&&(this.parent.scopes[this.index]=e,e.index=this.index)}this.parent=void 0}}};function Ne(){return j}function Pe(e,t=!1){j&&(j.active?j.cleanups.push(e):e())}var M,Fe=new WeakSet,Ie=class{constructor(e){this.fn=e,this.deps=void 0,this.depsTail=void 0,this.flags=5,this.next=void 0,this.cleanup=void 0,this.scheduler=void 0,j&&(j.active?j.effects.push(this):this.flags&=-2)}pause(){this.flags|=64}resume(){this.flags&64&&(this.flags&=-65,Fe.has(this)&&(Fe.delete(this),this.trigger()))}notify(){this.flags&2&&!(this.flags&32)||this.flags&8||Be(this)}run(){if(!(this.flags&1))return this.fn();this.flags|=2,$e(this),Ue(this);let e=M,t=Ye;M=this,Ye=!0;try{return this.fn()}finally{We(this),M=e,Ye=t,this.flags&=-3}}stop(){if(this.flags&1){for(let e=this.deps;e;e=e.nextDep)qe(e);this.deps=this.depsTail=void 0,$e(this),this.onStop&&this.onStop(),this.flags&=-2}}trigger(){this.flags&64?Fe.add(this):this.scheduler?this.scheduler():this.runIfDirty()}runIfDirty(){Ge(this)&&this.run()}get dirty(){return Ge(this)}},Le=0,Re,ze;function Be(e,t=!1){e.flags|=8,t?(e.next=ze,ze=e):(e.next=Re,Re=e)}function Ve(){Le++}function He(){if(--Le>0)return;if(ze){let e=ze;for(ze=void 0;e;){let t=e.next;e.next=void 0,e.flags&=-9,e=t}}let e;for(;Re;){let t=Re;for(Re=void 0;t;){let n=t.next;if(t.next=void 0,t.flags&=-9,t.flags&1)try{t.trigger()}catch(t){e||(e=t)}t=n}}if(e)throw e}function Ue(e){for(let t=e.deps;t;t=t.nextDep)t.version=-1,t.prevActiveLink=t.dep.activeLink,t.dep.activeLink=t}function We(e){let t,n=e.depsTail,r=n;for(;r;){let e=r.prevDep;r.version===-1?(r===n&&(n=e),qe(r),Je(r)):t=r,r.dep.activeLink=r.prevActiveLink,r.prevActiveLink=void 0,r=e}e.deps=t,e.depsTail=n}function Ge(e){for(let t=e.deps;t;t=t.nextDep)if(t.dep.version!==t.version||t.dep.computed&&(Ke(t.dep.computed)||t.dep.version!==t.version))return!0;return!!e._dirty}function Ke(e){if(e.flags&4&&!(e.flags&16)||(e.flags&=-17,e.globalVersion===et)||(e.globalVersion=et,!e.isSSR&&e.flags&128&&(!e.deps&&!e._dirty||!Ge(e))))return;e.flags|=2;let t=e.dep,n=M,r=Ye;M=e,Ye=!0;try{Ue(e);let n=e.fn(e._value);(t.version===0||se(n,e._value))&&(e.flags|=128,e._value=n,t.version++)}catch(e){throw t.version++,e}finally{M=n,Ye=r,We(e),e.flags&=-3}}function qe(e,t=!1){let{dep:n,prevSub:r,nextSub:i}=e;if(r&&(r.nextSub=i,e.prevSub=void 0),i&&(i.prevSub=r,e.nextSub=void 0),n.subs===e&&(n.subs=r,!r&&n.computed)){n.computed.flags&=-5;for(let e=n.computed.deps;e;e=e.nextDep)qe(e,!0)}!t&&!--n.sc&&n.map&&n.map.delete(n.key)}function Je(e){let{prevDep:t,nextDep:n}=e;t&&(t.nextDep=n,e.prevDep=void 0),n&&(n.prevDep=t,e.nextDep=void 0)}var Ye=!0,Xe=[];function Ze(){Xe.push(Ye),Ye=!1}function Qe(){let e=Xe.pop();Ye=e===void 0||e}function $e(e){let{cleanup:t}=e;if(e.cleanup=void 0,t){let e=M;M=void 0;try{t()}finally{M=e}}}var et=0,tt=class{constructor(e,t){this.sub=e,this.dep=t,this.version=t.version,this.nextDep=this.prevDep=this.nextSub=this.prevSub=this.prevActiveLink=void 0}},nt=class{constructor(e){this.computed=e,this.version=0,this.activeLink=void 0,this.subs=void 0,this.map=void 0,this.key=void 0,this.sc=0,this.__v_skip=!0}track(e){if(!M||!Ye||M===this.computed)return;let t=this.activeLink;if(t===void 0||t.sub!==M)t=this.activeLink=new tt(M,this),M.deps?(t.prevDep=M.depsTail,M.depsTail.nextDep=t,M.depsTail=t):M.deps=M.depsTail=t,rt(t);else if(t.version===-1&&(t.version=this.version,t.nextDep)){let e=t.nextDep;e.prevDep=t.prevDep,t.prevDep&&(t.prevDep.nextDep=e),t.prevDep=M.depsTail,t.nextDep=void 0,M.depsTail.nextDep=t,M.depsTail=t,M.deps===t&&(M.deps=e)}return t}trigger(e){this.version++,et++,this.notify(e)}notify(e){Ve();try{for(let e=this.subs;e;e=e.prevSub)e.sub.notify()&&e.sub.dep.notify()}finally{He()}}};function rt(e){if(e.dep.sc++,e.sub.flags&4){let t=e.dep.computed;if(t&&!e.dep.subs){t.flags|=20;for(let e=t.deps;e;e=e.nextDep)rt(e)}let n=e.dep.subs;n!==e&&(e.prevSub=n,n&&(n.nextSub=e)),e.dep.subs=e}}var it=new WeakMap,at=Symbol(``),ot=Symbol(``),st=Symbol(``);function N(e,t,n){if(Ye&&M){let t=it.get(e);t||it.set(e,t=new Map);let r=t.get(n);r||(t.set(n,r=new nt),r.map=t,r.key=n),r.track()}}function ct(e,t,n,r,i,a){let o=it.get(e);if(!o){et++;return}let s=e=>{e&&e.trigger()};if(Ve(),t===`clear`)o.forEach(s);else{let i=p(e),a=i&&E(n);if(i&&n===`length`){let e=Number(r);o.forEach((t,n)=>{(n===`length`||n===st||!y(n)&&n>=e)&&s(t)})}else switch((n!==void 0||o.has(void 0))&&s(o.get(n)),a&&s(o.get(st)),t){case`add`:i?a&&s(o.get(`length`)):(s(o.get(at)),m(e)&&s(o.get(ot)));break;case`delete`:i||(s(o.get(at)),m(e)&&s(o.get(ot)));break;case`set`:m(e)&&s(o.get(at))}}He()}function lt(e){let t=F(e);return t===e||(N(t,`iterate`,st),P(e))?t:Yt(e)?Jt(e)?t.map(e=>Qt(I(e))):t.map(Qt):t.map(I)}function ut(e){return N(e=F(e),`iterate`,st),e}var dt=e=>Qt(I(e));function ft(e){return Yt(e)?Jt(e)?dt:Qt:I}var pt={__proto__:null,[Symbol.iterator](){return mt(this,Symbol.iterator,ft(this))},concat(...e){return lt(this).concat(...e.map(e=>p(e)?lt(e):e))},entries(){let e=ft(this);return mt(this,`entries`,t=>(t[1]=e(t[1]),t))},every(e,t){return _t(this,`every`,e,t,void 0,arguments)},filter(e,t){return _t(this,`filter`,e,t,e=>e.map(ft(this)),arguments)},find(e,t){return _t(this,`find`,e,t,e=>ft(this)(e),arguments)},findIndex(e,t){return _t(this,`findIndex`,e,t,void 0,arguments)},findLast(e,t){return _t(this,`findLast`,e,t,e=>ft(this)(e),arguments)},findLastIndex(e,t){return _t(this,`findLastIndex`,e,t,void 0,arguments)},forEach(e,t){return _t(this,`forEach`,e,t,void 0,arguments)},includes(...e){return yt(this,`includes`,e)},indexOf(...e){return yt(this,`indexOf`,e)},join(e){return lt(this).join(e)},lastIndexOf(...e){return yt(this,`lastIndexOf`,e)},map(e,t){return _t(this,`map`,e,t,void 0,arguments)},pop(){return bt(this,`pop`)},push(...e){return bt(this,`push`,e)},reduce(e,...t){return vt(this,`reduce`,e,t)},reduceRight(e,...t){return vt(this,`reduceRight`,e,t)},shift(){return bt(this,`shift`)},some(e,t){return _t(this,`some`,e,t,void 0,arguments)},splice(...e){return bt(this,`splice`,e)},toReversed(){return lt(this).toReversed()},toSorted(e){return lt(this).toSorted(e)},toSpliced(...e){return lt(this).toSpliced(...e)},unshift(...e){return bt(this,`unshift`,e)},values(){return mt(this,`values`,ft(this))}};function mt(e,t,n){let r=ut(e),i=r[t],a=i.call(r);if(r!==e&&!P(e)){if(a[Symbol.toStringTag]===`Array Iterator`){let e=Object.create(Object.getPrototypeOf(a));return e.next=()=>ht(a.next(),n),i!==gt[t]&&Object.defineProperties(e,{return:{get(){let e=a.return;return typeof e==`function`?e.bind(a):e}},throw:{get(){let e=a.throw;return typeof e==`function`?e.bind(a):e}}}),e}a._next=a.next,a.next=()=>ht(a._next(),n)}return a}function ht(e,t){return e.done||(e.value=t(e.value)),e}var gt=Array.prototype;function _t(e,t,n,r,i,a){let o=ut(e),s=o!==e&&!P(e),c=o[t];if(c!==gt[t]){let t=c.apply(e,a);return s?I(t):t}let l=n;if(o!==e){if(s){let t=ft(e);l=function(r,i){return n.call(this,t(r),i,e)}}else n.length>2&&(l=function(t,r){return n.call(this,t,r,e)})}let u=c.call(o,l,r);return s&&i?i(u):u}function vt(e,t,n,r){let i=ut(e),a=i!==e&&!P(e),o=n,s=!1;if(i!==e){if(a){let t=ft(e);s=r.length===0,o=function(r,i,a){return s&&(s=!1,r=t(r)),n.call(this,r,t(i),a,e)}}else n.length>3&&(o=function(t,r,i){return n.call(this,t,r,i,e)})}let c=i[t](o,...r);return s?ft(e)(c):c}function yt(e,t,n){let r=F(e);N(r,`iterate`,st);let i=r[t](...n);return(i===-1||i===!1)&&Xt(n[0])?(n[0]=F(n[0]),r[t](...n)):i}function bt(e,t,n=[]){Ze(),Ve();let r=F(e)[t].apply(e,n);return He(),Qe(),r}var xt=n(`__proto__,__v_isRef,__isVue`),St=new Set(Object.getOwnPropertyNames(Symbol).filter(e=>e!==`arguments`&&e!==`caller`).map(e=>Symbol[e]).filter(y));function Ct(e){y(e)||(e=String(e));let t=F(this);return N(t,`has`,e),t.hasOwnProperty(e)}var wt=class{constructor(e=!1,t=!1){this._isReadonly=e,this._isShallow=t}get(e,t,n){if(t===`__v_skip`)return e.__v_skip;let r=this._isReadonly,i=this._isShallow;if(t===`__v_isReactive`)return!r;if(t===`__v_isReadonly`)return r;if(t===`__v_isShallow`)return i;if(t===`__v_raw`)return n===(r?i?Ht:Vt:i?Bt:zt).get(e)||Object.getPrototypeOf(e)===Object.getPrototypeOf(n)?e:void 0;let a=p(e);if(!r){let e;if(a&&(e=pt[t]))return e;if(t===`hasOwnProperty`)return Ct}let o=Reflect.get(e,t,L(e)?e:n);if((y(t)?St.has(t):xt(t))||(r||N(e,`get`,t),i))return o;if(L(o)){let e=a&&E(t)?o:o.value;return r&&b(e)?Kt(e):e}return b(o)?r?Kt(o):Wt(o):o}},Tt=class extends wt{constructor(e=!1){super(!1,e)}set(e,t,n,r){let i=e[t],a=p(e)&&E(t);if(!this._isShallow){let e=Yt(i);if(!P(n)&&!Yt(n)&&(i=F(i),n=F(n)),!a&&L(i)&&!L(n))return e||(i.value=n),!0}let o=a?Number(t)<e.length:f(e,t),s=Reflect.set(e,t,n,L(e)?e:r);return e===F(r)&&s&&(o?se(n,i)&&ct(e,`set`,t,n,i):ct(e,`add`,t,n)),s}deleteProperty(e,t){let n=f(e,t),r=e[t],i=Reflect.deleteProperty(e,t);return i&&n&&ct(e,`delete`,t,void 0,r),i}has(e,t){let n=Reflect.has(e,t);return y(t)&&St.has(t)||N(e,`has`,t),n}ownKeys(e){return N(e,`iterate`,p(e)?`length`:at),Reflect.ownKeys(e)}},Et=class extends wt{constructor(e=!1){super(!0,e)}set(e,t){return!0}deleteProperty(e,t){return!0}},Dt=new Tt,Ot=new Et,kt=new Tt(!0),At=e=>e,jt=e=>Reflect.getPrototypeOf(e);function Mt(e,t,n){return function(...r){let i=this.__v_raw,a=F(i),o=m(a),s=e===`entries`||e===Symbol.iterator&&o,c=e===`keys`&&o,u=i[e](...r),d=n?At:t?Qt:I;return!t&&N(a,`iterate`,c?ot:at),l(Object.create(u),{next(){let{value:e,done:t}=u.next();return t?{value:e,done:t}:{value:s?[d(e[0]),d(e[1])]:d(e),done:t}}})}}function Nt(e){return function(...t){return e===`delete`?!1:e===`clear`?void 0:this}}function Pt(e,t){let n={get(n){let r=this.__v_raw,i=F(r),a=F(n);e||(se(n,a)&&N(i,`get`,n),N(i,`get`,a));let{has:o}=jt(i),s=t?At:e?Qt:I;if(o.call(i,n))return s(r.get(n));if(o.call(i,a))return s(r.get(a));r!==i&&r.get(n)},get size(){let t=this.__v_raw;return!e&&N(F(t),`iterate`,at),t.size},has(t){let n=this.__v_raw,r=F(n),i=F(t);return e||(se(t,i)&&N(r,`has`,t),N(r,`has`,i)),t===i?n.has(t):n.has(t)||n.has(i)},forEach(n,r){let i=this,a=i.__v_raw,o=F(a),s=t?At:e?Qt:I;return!e&&N(o,`iterate`,at),a.forEach((e,t)=>n.call(r,s(e),s(t),i))}};return l(n,e?{add:Nt(`add`),set:Nt(`set`),delete:Nt(`delete`),clear:Nt(`clear`)}:{add(e){let n=F(this),r=jt(n),i=F(e),a=!t&&!P(e)&&!Yt(e)?i:e;return r.has.call(n,a)||se(e,a)&&r.has.call(n,e)||se(i,a)&&r.has.call(n,i)||(n.add(a),ct(n,`add`,a,a)),this},set(e,n){t||P(n)||Yt(n)||(n=F(n));let r=F(this),{has:i,get:a}=jt(r),o=i.call(r,e);o||(e=F(e),o=i.call(r,e));let s=a.call(r,e);return r.set(e,n),o?se(n,s)&&ct(r,`set`,e,n,s):ct(r,`add`,e,n),this},delete(e){let t=F(this),{has:n,get:r}=jt(t),i=n.call(t,e);i||(e=F(e),i=n.call(t,e));let a=r?r.call(t,e):void 0,o=t.delete(e);return i&&ct(t,`delete`,e,void 0,a),o},clear(){let e=F(this),t=e.size!==0,n=e.clear();return t&&ct(e,`clear`,void 0,void 0,void 0),n}}),[`keys`,`values`,`entries`,Symbol.iterator].forEach(r=>{n[r]=Mt(r,e,t)}),n}function Ft(e,t){let n=Pt(e,t);return(r,i,a)=>i===`__v_isReactive`?!e:i===`__v_isReadonly`?e:i===`__v_isShallow`?t:i===`__v_raw`?r:Reflect.get(f(n,i)&&i in r?n:r,i,a)}var It={get:Ft(!1,!1)},Lt={get:Ft(!1,!0)},Rt={get:Ft(!0,!1)},zt=new WeakMap,Bt=new WeakMap,Vt=new WeakMap,Ht=new WeakMap;function Ut(e){switch(e){case`Object`:case`Array`:return 1;case`Map`:case`Set`:case`WeakMap`:case`WeakSet`:return 2;default:return 0}}function Wt(e){return Yt(e)?e:qt(e,!1,Dt,It,zt)}function Gt(e){return qt(e,!1,kt,Lt,Bt)}function Kt(e){return qt(e,!0,Ot,Rt,Vt)}function qt(e,t,n,r,i){if(!b(e)||e.__v_raw&&!(t&&e.__v_isReactive)||e.__v_skip||!Object.isExtensible(e))return e;let a=i.get(e);if(a)return a;let o=Ut(w(e));if(o===0)return e;let s=new Proxy(e,o===2?r:n);return i.set(e,s),s}function Jt(e){return Yt(e)?Jt(e.__v_raw):!!(e&&e.__v_isReactive)}function Yt(e){return!!(e&&e.__v_isReadonly)}function P(e){return!!(e&&e.__v_isShallow)}function Xt(e){return e?!!e.__v_raw:!1}function F(e){let t=e&&e.__v_raw;return t?F(t):e}function Zt(e){return!f(e,`__v_skip`)&&Object.isExtensible(e)&&le(e,`__v_skip`,!0),e}var I=e=>b(e)?Wt(e):e,Qt=e=>b(e)?Kt(e):e;function L(e){return e?e.__v_isRef===!0:!1}function $t(e){return tn(e,!1)}function en(e){return tn(e,!0)}function tn(e,t){return L(e)?e:new nn(e,t)}var nn=class{constructor(e,t){this.dep=new nt,this.__v_isRef=!0,this.__v_isShallow=!1,this._rawValue=t?e:F(e),this._value=t?e:I(e),this.__v_isShallow=t}get value(){return this.dep.track(),this._value}set value(e){let t=this._rawValue,n=this.__v_isShallow||P(e)||Yt(e);e=n?e:F(e),se(e,t)&&(this._rawValue=e,this._value=n?e:I(e),this.dep.trigger())}};function rn(e){return L(e)?e.value:e}var an={get:(e,t,n)=>t===`__v_raw`?e:rn(Reflect.get(e,t,n)),set:(e,t,n,r)=>{let i=e[t];return L(i)&&!L(n)?(i.value=n,!0):Reflect.set(e,t,n,r)}};function on(e){return Jt(e)?e:new Proxy(e,an)}var sn=class{constructor(e,t,n){this.fn=e,this.setter=t,this._value=void 0,this.dep=new nt(this),this.__v_isRef=!0,this.deps=void 0,this.depsTail=void 0,this.flags=16,this.globalVersion=et-1,this.next=void 0,this.effect=this,this.__v_isReadonly=!t,this.isSSR=n}notify(){if(this.flags|=16,!(this.flags&8)&&M!==this)return Be(this,!0),!0}get value(){let e=this.dep.track();return Ke(this),e&&(e.version=this.dep.version),this._value}set value(e){this.setter&&this.setter(e)}};function cn(e,t,n=!1){let r,i;return _(e)?r=e:(r=e.get,i=e.set),new sn(r,i,n)}var ln={},un=new WeakMap,dn=void 0;function fn(e,t=!1,n=dn){if(n){let t=un.get(n);t||un.set(n,t=[]),t.push(e)}}function pn(e,t,n=r){let{immediate:i,deep:o,once:s,scheduler:c,augmentJob:l,call:d,onStop:f}=n,m=e=>o?e:P(e)||o===!1||o===0?mn(e,1):mn(e),h,g,v,y,b=!1,x=!1;if(L(e)?(g=()=>e.value,b=P(e)):Jt(e)?(g=()=>m(e),b=!0):p(e)?(x=!0,b=e.some(e=>Jt(e)||P(e)),g=()=>e.map(e=>{if(L(e))return e.value;if(Jt(e))return m(e);if(_(e))return d?d(e,2):e()})):g=_(e)?t?d?()=>d(e,2):e:()=>{if(v){Ze();try{v()}finally{Qe()}}let t=dn;dn=h;try{return d?d(e,3,[y]):e(y)}finally{dn=t}}:a,t&&o){let e=g,t=o===!0?1/0:o;g=()=>mn(e(),x?t+1:t)}let S=Ne(),C=()=>{h.stop(),S&&S.active&&u(S.effects,h)},w=!1;if(s&&t){let e=t;t=(...t)=>{w=!0;try{return e(...t)}finally{C()}}}let T=x?Array(e.length).fill(ln):ln,E=e=>{if(!w&&h.flags&1&&(h.dirty||e)){if(t){let n=h.run();if(e||o||b||(x?n.some((e,t)=>se(e,T[t])):se(n,T))){let e=dn;Ze();try{v&&v(),dn=h;let e=[n,T===ln?void 0:x&&T[0]===ln?[]:T,y];T=n,d?d(t,3,e):t(...e)}finally{dn=e,Qe()}}}else h.run()}};return l&&l(E),h=new Ie(g),h.scheduler=c?()=>c(E,!1):E,y=e=>fn(e,!1,h),v=h.onStop=()=>{let e=un.get(h);if(e){if(d)d(e,4);else for(let t of e)t();un.delete(h)}},f&&(h.onStop=()=>{v(),f()}),t?i?E(!0):T=h.run():c?c(E.bind(null,!0),!0):h.run(),C.pause=h.pause.bind(h),C.resume=h.resume.bind(h),C.stop=C,C}function mn(e,t=1/0,n){if(t<=0||!b(e)||e.__v_skip||(n=n||new Map,(n.get(e)||0)>=t))return e;if(n.set(e,t),t--,L(e))mn(e.value,t,n);else if(p(e)){if(Jt(e)&&!Yt(e)&&!P(e)){let r=F(e);N(r,`iterate`,st);for(let e=0;e<r.length;e++){let i=r[e];mn(L(i)?i:I(i),t,n)}}else for(let r=0;r<e.length;r++)mn(e[r],t,n)}else if(h(e)||m(e))e.forEach(e=>{mn(e,t,n)});else if(T(e)){for(let r in e)mn(e[r],t,n);let r=F(e);for(let i of Object.getOwnPropertySymbols(r))Object.prototype.propertyIsEnumerable.call(r,i)&&mn(e[i],t,n)}return e}function hn(e,t,n,r){try{return r?e(...r):e()}catch(e){_n(e,t,n)}}function gn(e,t,n,r){if(_(e)){let i=hn(e,t,n,r);return i&&x(i)&&i.catch(e=>{_n(e,t,n,void 0,!0)}),i}if(p(e)){let i=[];for(let a=0;a<e.length;a++)i.push(gn(e[a],t,n,r));return i}}function _n(e,t,n,i=!0,a=!1){let o=t?t.vnode:null,{errorHandler:s,throwUnhandledErrorInProduction:c}=t&&t.appContext.config||r;if(t){let r=t.parent,i=t.proxy,o=`https://vuejs.org/error-reference/#runtime-${n}`;for(;r;){let t=r.ec;if(t&&!r.isUnmounted&&(!a||r.scope.active)){for(let n=0;n<t.length;n++)if(t[n](e,i,o)===!1)return}r=r.parent}if(s){Ze(),hn(s,null,10,[e,i,o]),Qe();return}}vn(e,n,o,i,c)}function vn(e,t,n,r=!0,i=!1){if(i)throw e;console.error(e)}var R=[],yn=-1,bn=[],xn=null,Sn=0,Cn=Promise.resolve(),wn=null;function Tn(e){let t=wn||Cn;return e?t.then(this?e.bind(this):e):t}function En(e){let t=yn+1,n=R.length;for(;t<n;){let r=t+n>>>1,i=R[r],a=Pn(i);a<e||a===e&&i.flags&2?t=r+1:n=r}return t}function Dn(e){if(!(e.flags&1)){let t=Pn(e),n=R[R.length-1];!n||!(e.flags&2)&&t>=Pn(n)?R.push(e):R.splice(En(t),0,e),e.flags|=1,On()}}function On(){wn||(wn=Cn.then(Fn))}function kn(e){if(!p(e))xn&&e.id===-1?xn.splice(Sn+1,0,e):e.flags&1||(bn.push(e),e.flags|=1);else for(let t=0;t<e.length;t++)bn.push(e[t]);On()}function An(e,t,n,r=yn+1){for(;r<R.length;r++){let n=R[r];if(n&&n.flags&2){if(e&&n.id!==e.uid||t!==void 0&&!(n.id>=t))continue;R.splice(r,1),r=e?r-1:yn,n.flags&4&&(n.flags&=-2),n(),n.flags&4||(n.flags&=-2)}}}function jn(e,t,n=0){if(bn.length){let e=bn,r=0;if(t){e=[];for(let i=0;i<bn.length;i++){let a=bn[i];(a.i===void 0?t.has(a):!a.i||a.i.uid<n)?bn[r++]=a:e.push(a)}}let i=[...new Set(e)].sort((e,t)=>Pn(e)-Pn(t));if(bn.length=r,xn){for(let e=0;e<i.length;e++)xn.push(i[e]);return}for(xn=i,Sn=0;Sn<xn.length;Sn++){let e=xn[Sn];e.flags&4&&(e.flags&=-2),e.flags&8||e(),e.flags&=-2}xn=null,Sn=0}}var Mn=!1;function Nn(e,t){if(Mn){e();return}let n=t===void 0?void 0:new Set(bn);e(),Mn=!0;try{An(void 0,t),jn(void 0,n,t)}finally{Mn=!1}}var Pn=e=>e.id==null?e.flags&2?-1:1/0:e.id;function Fn(e){try{for(yn=0;yn<R.length;yn++){let e=R[yn];e&&!(e.flags&8)&&(e.flags&4&&(e.flags&=-2),hn(e,e.i,e.i?15:14),e.flags&4||(e.flags&=-2))}}finally{for(;yn<R.length;yn++){let e=R[yn];e&&(e.flags&=-2)}yn=-1,R.length=0,jn(e),wn=null,(R.length||bn.length)&&Fn(e)}}var z=null,In=null;function Ln(e){let t=z;return z=e,In=e&&e.type.__scopeId||null,t}function Rn(e,t=z,n){if(!t||e._n)return e;let r=(...n)=>{r._d&&xa(-1);let i=Ln(t),a=va.length,o;try{o=e(...n)}finally{for(let e=va.length;e>a;e--)ya();Ln(i),r._d&&xa(1)}return o};return r._n=!0,r._c=!0,r._d=!0,r}function zn(e,t){if(z===null)return e;let n=no(z),i=e.dirs||(e.dirs=[]);for(let e=0;e<t.length;e++){let[a,o,s,c=r]=t[e];a&&(_(a)&&(a={mounted:a,updated:a}),a.deep&&mn(o),i.push({dir:a,instance:n,value:o,oldValue:void 0,arg:s,modifiers:c}))}return e}function Bn(e,t,n,r){let i=e;if(r===`beforeMount`)e._mount=e;else if(r===`beforeUpdate`){let n=t&&t._mount;n&&(n._latest=e,e._mount=n)}else if(r===`mounted`){let t=e._latest;e._mount=e._latest=void 0,t&&(i=t,t._mount=void 0)}let a=i.dirs,o=t&&t.dirs;for(let s=0;s<a.length;s++){let c=a[s];o?c.oldValue=o[s].value:r===`mounted`&&c.oldValue!==void 0&&(c=l({},c,{oldValue:void 0}));let u=c.dir[r];u&&(Ze(),gn(u,n,8,[e.el,c,i,t]),Qe())}}function Vn(e,t){if(Z){let n=Z.provides,r=Z.parent&&Z.parent.provides;r===n&&(n=Z.provides=Object.create(r)),n[e]=t}}function Hn(e,t,n=!1){let r=Ha();if(r||Ti){let i=Ti?Ti._context.provides:r?r.parent==null||r.ce?r.vnode.appContext&&r.vnode.appContext.provides:r.parent.provides:void 0;if(i&&e in i)return i[e];if(arguments.length>1)return n&&_(t)?t.call(r&&r.proxy):t}}var Un=Symbol.for(`v-scx`),Wn=()=>Hn(Un);function Gn(e,t){return qn(e,null,t)}function Kn(e,t,n){return qn(e,t,n)}function qn(e,t,n=r){let{immediate:i,deep:o,flush:s,once:c}=n,u=l({},n),d=t&&i||!t&&s!==`post`,f;if(Ja){if(s===`sync`){let e=Wn();f=e.__watcherHandles||(e.__watcherHandles=[])}else if(!d){let e=()=>{};return e.stop=a,e.resume=a,e.pause=a,e}}let p=Z,m;if(p&&Ne()!==p.scope){if(p.scope.active){let e=p.scope.run(()=>new Me);e.run(()=>Pe(()=>Promise.resolve().then(()=>{p=null,m&&(m.i=null)}))),u.onStop=()=>e.stop()}else p=null}u.call=(e,t,n)=>gn(e,p,t,n);let h=!1;s===`post`?u.scheduler=e=>{e.i=p,H(e,p&&p.suspense)}:s!==`sync`&&(h=!0,u.scheduler=(e,t)=>{t?e():Dn(e)}),u.augmentJob=e=>{m=e,t&&(e.flags|=4),h&&(e.flags|=2,p&&(e.id=p.uid,e.i=p))};let g=pn(e,t,u);return Ja&&(f?f.push(g):d&&g()),g}function Jn(e,t,n){let r=this.proxy,i=v(e)?e.includes(`.`)?Yn(r,e):()=>r[e]:e.bind(r,r),a;_(t)?a=t:(a=t.handler,n=t);let o=Ga(this),s=qn(i,a.bind(r),n);return o(),s}function Yn(e,t){let n=t.split(`.`);return()=>{let t=e;for(let e=0;e<n.length&&t;e++)t=t[n[e]];return t}}var Xn=new WeakMap,Zn=Symbol(`_vte`),Qn=e=>e.__isTeleport,$n=e=>e&&(e.disabled||e.disabled===``),er=e=>e&&(e.defer||e.defer===``),tr=e=>typeof SVGElement<`u`&&e instanceof SVGElement,nr=e=>typeof MathMLElement==`function`&&e instanceof MathMLElement,rr=(e,t)=>{let n=e&&e.to;return v(n)?t?t(n):null:n},ir={name:`Teleport`,__isTeleport:!0,process(e,t,n,r,i,a,o,s,c,l){let{mc:u,pc:d,pbc:f,o:{insert:p,querySelector:m,createText:h,createComment:g,parentNode:_}}=l,v=$n(t.props),{dynamicChildren:y}=t,b=(e,t,n)=>{e.shapeFlag&16&&u(e.children,t,n,i,a,o,s,c)},x=(e=t)=>{let n=$n(e.props),r=e.target=rr(e.props,m),a=lr(r,e,h,p);r&&(o!==`svg`&&tr(r)?o=`svg`:o!==`mathml`&&nr(r)&&(o=`mathml`),i&&i.isCE&&(i.ce._teleportTargets||(i.ce._teleportTargets=new Set)).add(r),n||(b(e,r,a),cr(e,!1)))},S=e=>{let t=()=>{if(Xn.get(e)===t){if(Xn.delete(e),$n(e.props)){let t=_(e.el)||n;b(e,t,e.anchor),cr(e,!0)}x(e)}};Xn.set(e,t),H(t,a)};if(e==null){let e=t.el=h(``),i=t.anchor=h(``);if(p(e,n,r),p(i,n,r),er(t.props)||a&&a.pendingBranch){S(t);return}v&&(b(t,n,i),cr(t,!0)),x()}else{t.el=e.el;let r=t.anchor=e.anchor,u=Xn.get(e);if(u){u.flags|=8,Xn.delete(e),S(t);return}t.targetStart=e.targetStart;let p=t.target=e.target,h=t.targetAnchor=e.targetAnchor,g=$n(e.props),_=g?n:p,b=g?r:h;if(o===`svg`||tr(p)?o=`svg`:(o===`mathml`||nr(p))&&(o=`mathml`),y?(f(e.dynamicChildren,y,_,i,a,o,s),ca(e,t,!0)):c||d(e,t,_,b,i,a,o,s,!1),v)g?t.props&&e.props&&t.props.to!==e.props.to&&(t.props.to=e.props.to):ar(t,n,r,l,1);else if((t.props&&t.props.to)!==(e.props&&e.props.to)){let e=rr(t.props,m);e&&(t.target=e,ar(t,e,null,l,0))}else g&&ar(t,p,h,l,1);cr(t,v)}},remove(e,t,n,{um:r,o:{remove:i}},a){let{shapeFlag:o,children:s,anchor:c,targetStart:l,targetAnchor:u,target:d,props:f}=e,p=$n(f),m=a||!p,h=Xn.get(e);if(h&&(h.flags|=8,Xn.delete(e)),d&&(i(l),i(u)),a&&i(c),!h&&(p||d)&&o&16)for(let e=0;e<s.length;e++){let i=s[e];r(i,t,n,m,!!i.dynamicChildren)}},move:ar,hydrate:or};function ar(e,t,n,{o:{insert:r},m:i},a=2){a===0&&(e.targetStart&&r(e.targetStart,t,n),r(e.targetAnchor,t,n),n=e.targetAnchor);let{el:o,anchor:s,shapeFlag:c,children:l,props:u}=e,d=a===2;if(d&&r(o,t,n),!Xn.has(e)&&(!d||$n(u))&&c&16)for(let e=0;e<l.length;e++)i(l[e],t,n,2);d&&r(s,t,n)}function or(e,t,n,r,i,a,{o:{nextSibling:o,parentNode:s,querySelector:c,insert:l,createText:u}},d){function f(e,n){let r=n;for(;r;){if(r&&r.nodeType===8){if(r.data===`teleport start anchor`)t.targetStart=r;else if(r.data===`teleport anchor`){t.targetAnchor=r,e._lpa=t.targetAnchor&&o(t.targetAnchor);break}}r=o(r)}}function p(e,t){t.anchor=d(o(e),t,s(e),n,r,i,a)}let m=t.target=rr(t.props,c),h=$n(t.props);if(m){let c=m._lpa||m.firstChild;if(t.shapeFlag&16){if(h)f(m,c),p(e,t),t.targetAnchor||lr(m,t,u,l,s(e)===m?e:null);else{t.anchor=o(e),f(m,c);let s=!!t.targetAnchor;s||lr(m,t,u,l),d(s?c&&o(c):null,t,m,n,r,i,a,t.targetAnchor)}}cr(t,h)}else h&&t.shapeFlag&16&&(p(e,t),t.targetStart=e,t.targetAnchor=o(e));return t.anchor&&o(t.anchor)}var sr=ir;function cr(e,t){let n=e.ctx;n&&n.ut&&(t?n.ut(e.el,e.anchor):n.ut(e.targetStart,e.targetAnchor))}function lr(e,t,n,r,i=null){let a=t.targetStart=n(``),o=t.targetAnchor=n(``);return a[Zn]=o,e&&(r(a,e,i),r(o,e,i)),o}var B=Symbol(`_leaveCb`),ur=Symbol(`_enterCb`);function dr(){let e={isMounted:!1,isLeaving:!1,isUnmounting:!1,leavingVNodes:new Map};return zr(()=>{e.isMounted=!0}),Hr(()=>{e.isUnmounting=!0}),e}var fr=[Function,Array],pr={mode:String,appear:Boolean,persisted:Boolean,onBeforeEnter:fr,onEnter:fr,onAfterEnter:fr,onEnterCancelled:fr,onBeforeLeave:fr,onLeave:fr,onAfterLeave:fr,onLeaveCancelled:fr,onBeforeAppear:fr,onAppear:fr,onAfterAppear:fr,onAppearCancelled:fr},mr={name:`BaseTransition`,props:pr,setup(e,{slots:t}){let n=Ha(),r=dr();return()=>{let i=t.default&&Sr(t.default(),!0),a=i&&i.length?hr(i):n.subTree?X():void 0;if(!a)return;let o=F(e),{mode:s}=o;if(r.isLeaving)return yr(a);let c=br(a);if(!c)return yr(a);let l=vr(c,o,r,n);c.type!==W&&xr(c,l);let u=n.subTree&&br(n.subTree);if(u&&u.type!==W&&!Ta(u,c)&&Cr(n.subTree)){let e=vr(u,o,r,n);if(xr(u,e),s===`out-in`&&c.type!==W)return r.isLeaving=!0,e.afterLeave=()=>{if(r.isLeaving=!1,!(n.job.flags&8)){if(n.effect.flags&2){let e=()=>{n.job.flags&8||n.update()};e.i=n,Dn(e)}else n.update()}delete e.afterLeave,u=void 0},yr(a);s===`in-out`&&c.type!==W?e.delayLeave=(t,n,i)=>{let a=_r(r,u);a[String(u.key)]=u,t[B]=()=>{n(),t[B]=void 0,delete l.delayedLeave,delete e.delayLeave,u=void 0},l.delayedLeave=()=>{i(),delete l.delayedLeave,delete e.delayLeave,u=void 0}}:u=void 0}else u&&(u=void 0);return a}}};function hr(e){let t=e[0];if(e.length>1){for(let n of e)if(n.type!==W){t=n;break}}return t}var gr=mr;function _r(e,t){let{leavingVNodes:n}=e,r=n.get(t.type);return r||(r=Object.create(null),n.set(t.type,r)),r}function vr(e,t,n,r){let{appear:i,mode:a,persisted:o=!1,onBeforeEnter:s,onEnter:c,onAfterEnter:l,onEnterCancelled:u,onBeforeLeave:d,onLeave:f,onAfterLeave:m,onLeaveCancelled:h,onBeforeAppear:g,onAppear:_,onAfterAppear:v,onAppearCancelled:y}=t,b=String(e.key),x=_r(n,e),S=(e,t)=>{e&&gn(e,r,9,t)},C=(e,t)=>{let n=t[1];S(e,t),p(e)?e.every(e=>e.length<=1)&&n():e.length<=1&&n()},w={mode:a,persisted:o,beforeEnter(t){let r=s;if(!n.isMounted){if(i)r=g||s;else return}t[B]&&t[B](!0);let a=x[b];if(a&&Ta(e,a)){let e=a.el[B];if(!e){let t=Cr(a);e=t&&t.el[B]}e&&e()}S(r,[t])},enter(e){if(e[B]){w.delayedLeave&&w.delayedLeave();return}let t=c,r=l,a=u;if(!n.isMounted){if(i)t=_||c,r=v||l,a=y||u;else return}let o=!1;e[ur]=t=>{o||(o=!0,S(t?a:r,[e]),w.delayedLeave&&w.delayedLeave(),e[ur]=void 0)};let s=e[ur].bind(null,!1);t?C(t,[e,s]):s()},leave(t,r){let i=String(e.key);if(t[ur]&&t[ur](!0),n.isUnmounting)return r();S(d,[t]);let a=!1;t[B]=n=>{a||(a=!0,r(),S(n?h:m,[t]),t[B]=void 0,x[i]===e&&delete x[i])};let o=t[B].bind(null,!1);x[i]=e,f?C(f,[t,o]):o()},clone(e){let i=vr(e,t,n,r);return i.afterLeave=()=>{w.afterLeave&&w.afterLeave()},i.delayLeave=(e,t,n)=>{w.delayLeave?w.delayLeave(e,t,n):n()},i.delayedLeave=()=>{w.delayedLeave&&w.delayedLeave()},i}};return w}function yr(e){if(jr(e))return e=Aa(e),e.children=null,e}function br(e){if(!jr(e))return Qn(e.type)&&e.children?hr(e.children):e;if(e.component)return e.component.subTree;let{shapeFlag:t,children:n}=e;if(n){if(t&16)return n[0];if(t&32&&_(n.default))return n.default()}}function xr(e,t){if(e.shapeFlag&6&&e.component){e.transition=t;let n=e.component.subTree;xr(Qn(n.type)&&br(n)||n,t)}else if(e.shapeFlag&128){let n=e.suspense;if(n){let e=n.isHydrating?n.pendingBranch:n.activeBranch;e&&xr(e,t.clone(e))}else e.ssContent.transition=t.clone(e.ssContent),e.ssFallback.transition=t.clone(e.ssFallback)}else if(e.transition=t,e.type===U&&p(e.children)){let n=Mi(e.children,!1);n&&xr(n,t)}}function Sr(e,t=!1,n){let r=[],i=0;for(let a=0;a<e.length;a++){let o=e[a],s=n==null?o.key:String(n)+String(o.key==null?a:o.key);o.type===U?(o.patchFlag&128&&i++,r=r.concat(Sr(o.children,t,s))):(t||o.type!==W)&&r.push(s==null?o:Aa(o,{key:s}))}if(i>1)for(let e=0;e<r.length;e++)r[e].patchFlag=-2;return r}function Cr(e){if(e.component)return Cr(e.component.subTree);if(e.type===U){let t=p(e.children)&&Mi(e.children,!1);return t?Cr(t):void 0}if(e.type!==W)return e}function wr(e,t){return _(e)?l({name:e.name},t,{setup:e}):e}function Tr(e){e.ids=[e.ids[0]+e.ids[2]+++`-`,0,0]}function Er(e,t){let n;return!!((n=Object.getOwnPropertyDescriptor(e,t))&&!n.configurable)}var Dr=new WeakMap;function Or(e,t,n,i,a=!1){if(p(e)){e.forEach((e,r)=>Or(e,t&&(p(t)?t[r]:t),n,i,a));return}if(Ar(i)&&!a){i.shapeFlag&512&&i.type.__asyncResolved&&i.component.subTree.component&&Or(e,t,n,i.component.subTree);return}let s=i.shapeFlag&4?no(i.component):i.el,c=a?null:s,{i:l,r:d}=e,m=t&&t.r,h=l.refs===r?l.refs={}:l.refs,g=l.setupState,y=F(g),b=g===r?o:e=>!Er(h,e)&&f(y,e),x=(e,t)=>!(t&&Er(h,t));if(m!=null&&m!==d){if(kr(t),v(m))h[m]=null,b(m)&&(g[m]=null);else if(L(m)){let e=t;x(m,e.k)&&(m.value=null),e.k&&(h[e.k]=null)}}if(_(d))hn(d,l,12,[c,h]);else{let t=v(d),r=L(d);if(t||r){let i=()=>{if(e.f){let n=t?b(d)?g[d]:h[d]:x(d)||!e.k?d.value:h[e.k];if(a)p(n)&&u(n,s);else if(p(n))n.includes(s)||n.push(s);else if(t)h[d]=[s],b(d)&&(g[d]=h[d]);else{let t=[s];x(d,e.k)&&(d.value=t),e.k&&(h[e.k]=t)}}else t?(h[d]=c,b(d)&&(g[d]=c)):r&&(x(d,e.k)&&(d.value=c),e.k&&(h[e.k]=c))};if(c){let t=()=>{i(),Dr.delete(e)};t.id=-1,Dr.set(e,t),H(t,n)}else kr(e),i()}}}function kr(e){let t=Dr.get(e);t&&(t.flags|=8,Dr.delete(e))}pe().requestIdleCallback,pe().cancelIdleCallback;var Ar=e=>!!e.type.__asyncLoader,jr=e=>e.type.__isKeepAlive;function Mr(e,t){Pr(e,`a`,t)}function Nr(e,t){Pr(e,`da`,t)}function Pr(e,t,n=Z){let r=e.__wdc||(e.__wdc=()=>{let t=n;for(;t;){if(t.isDeactivated)return;t=t.parent}return e()});if(Ir(t,r,n),n){let e=n.parent;for(;e&&e.parent;)jr(e.parent.vnode)&&Fr(r,t,n,e),e=e.parent}}function Fr(e,t,n,r){let i=Ir(t,e,r,!0),a=Ir(`um`,()=>u(r[t],i),n);a.flags=16}function Ir(e,t,n=Z,r=!1){if(n){let i=n[e]||(n[e]=[]),a=t.__weh||(t.__weh=(...r)=>{Ze();let i=Ga(n),a=gn(t,n,e,r);return i(),Qe(),a});return r?i.unshift(a):i.push(a),a}}var Lr=e=>(t,n=Z)=>{Ja&&e!==`sp`||Ir(e,(...e)=>t(...e),n)},Rr=Lr(`bm`),zr=Lr(`m`),Br=Lr(`bu`),Vr=Lr(`u`),Hr=Lr(`bum`),Ur=Lr(`um`),Wr=Lr(`sp`),Gr=Lr(`rtg`),Kr=Lr(`rtc`);function qr(e,t=Z){Ir(`ec`,e,t)}var Jr=`components`;function Yr(e,t){return Qr(Jr,e,!0,t)||e}var Xr=Symbol.for(`v-ndc`);function Zr(e){return v(e)?Qr(Jr,e,!1)||e:e||Xr}function Qr(e,t,n=!0,r=!1){let i=z||Z;if(i){let n=i.type;if(e===Jr){let e=ro(n,!1);if(e&&(e===t||e===D(t)||e===oe(D(t))))return n}let a=$r(i[e]||n[e],t)||$r(i.appContext[e],t);return!a&&r?n:a}}function $r(e,t){return e&&(e[t]||e[D(t)]||e[oe(D(t))])}function ei(e,t,n,r){let i,a=n&&n[r],o=p(e);if(o||v(e)){let n=o&&Jt(e),r=!1,s=!1;n&&(r=!P(e),s=Yt(e),e=ut(e)),i=Array(e.length);for(let n=0,o=e.length;n<o;n++)i[n]=t(r?s?Qt(I(e[n])):I(e[n]):e[n],n,void 0,a&&a[n])}else if(typeof e==`number`){if(!Number.isInteger(e)||e<0)i=[];else{i=Array(e);for(let n=0;n<e;n++)i[n]=t(n+1,n,void 0,a&&a[n])}}else if(b(e)){if(e[Symbol.iterator])i=Array.from(e,(e,n)=>t(e,n,void 0,a&&a[n]));else{let n=Object.keys(e);i=Array(n.length);for(let r=0,o=n.length;r<o;r++){let o=n[r];i[r]=t(e[o],o,r,a&&a[r])}}}else i=[];return n&&(n[r]=i),i}function ti(e,t,n,r,i,a){if(n??(n={}),z.ce||z.parent&&Ar(z.parent)&&z.parent.ce){let e=a!=null&&n.key==null?l({},n,{key:a}):n,i=Object.keys(e).length>0;return t!=="default"&&(e.name=t),K(),Ca(U,null,[Y(`slot`,e,r&&r())],i?-2:64)}let o=e[t];o&&o._c&&(o._d=!1);let s=va.length;K();let c;try{let i=o&&ni(o(n)),s=n.key||a||i&&i.key;c=Ca(U,{key:(s&&!y(s)?s:`_${t}`)+(!i&&r?`_fb`:``)},i||(r?r():[]),i&&e._===1?64:-2)}catch(e){for(let e=va.length;e>s;e--)ya();throw e}finally{o&&o._c&&(o._d=!0)}return!i&&c.scopeId&&(c.slotScopeIds=[c.scopeId+`-s`]),c}function ni(e){return e.some(e=>!wa(e)||!(e.type===W||e.type===U&&!ni(e.children)))?e:null}var ri=e=>e?qa(e)?no(e):ri(e.parent):null,ii=l(Object.create(null),{$:e=>e,$el:e=>e.vnode.el,$data:e=>e.data,$props:e=>e.props,$attrs:e=>e.attrs,$slots:e=>e.slots,$refs:e=>e.refs,$parent:e=>ri(e.parent),$root:e=>ri(e.root),$host:e=>e.ce,$emit:e=>e.emit,$options:e=>pi(e),$forceUpdate:e=>e.f||(e.f=()=>{Dn(e.update)}),$nextTick:e=>e.n||(e.n=Tn.bind(e.proxy)),$watch:e=>Jn.bind(e)}),ai=(e,t)=>e!==r&&!e.__isScriptSetup&&f(e,t),oi={get({_:e},t){if(t===`__v_skip`)return!0;let{ctx:n,setupState:i,data:a,props:o,accessCache:s,type:c,appContext:l}=e;if(t[0]!==`$`){let e=s[t];if(e!==void 0)switch(e){case 1:return i[t];case 2:return a[t];case 4:return n[t];case 3:return o[t]}else if(ai(i,t))return s[t]=1,i[t];else if(a!==r&&f(a,t))return s[t]=2,a[t];else if(f(o,t))return s[t]=3,o[t];else if(n!==r&&f(n,t))return s[t]=4,n[t];else ci&&(s[t]=0)}let u=ii[t],d,p;if(u)return t===`$attrs`&&N(e.attrs,`get`,``),u(e);if((d=c.__cssModules)&&(d=d[t]))return d;if(n!==r&&f(n,t))return s[t]=4,n[t];if(p=l.config.globalProperties,f(p,t))return p[t]},set({_:e},t,n){let{data:i,setupState:a,ctx:o}=e;return ai(a,t)?(a[t]=n,!0):i!==r&&f(i,t)?(i[t]=n,!0):f(e.props,t)||t[0]===`$`&&t.slice(1)in e?!1:(o[t]=n,!0)},has({_:{data:e,setupState:t,accessCache:n,ctx:i,appContext:a,props:o,type:s}},c){let l;return!!(n[c]||e!==r&&c[0]!==`$`&&f(e,c)||ai(t,c)||f(o,c)||f(i,c)||f(ii,c)||f(a.config.globalProperties,c)||(l=s.__cssModules)&&l[c])},defineProperty(e,t,n){return n.get==null?f(n,`value`)&&this.set(e,t,n.value,null):e._.accessCache[t]=0,Reflect.defineProperty(e,t,n)}};function si(e){return p(e)?e.reduce((e,t)=>(e[t]=null,e),{}):e}var ci=!0;function li(e){let t=pi(e),n=e.proxy,r=e.ctx;ci=!1,t.beforeCreate&&di(t.beforeCreate,e,`bc`);let{data:i,computed:o,methods:s,watch:c,provide:l,inject:u,created:d,beforeMount:f,mounted:m,beforeUpdate:h,updated:g,activated:v,deactivated:y,beforeDestroy:x,beforeUnmount:S,destroyed:C,unmounted:w,render:T,renderTracked:E,renderTriggered:ee,errorCaptured:te,serverPrefetch:ne,expose:re,inheritAttrs:D,components:ie,directives:ae,filters:oe}=t;if(u&&ui(u,r,null),s)for(let e in s){let t=s[e];_(t)&&(r[e]=t.bind(n))}if(i){let t=i.call(n,n);b(t)&&(e.data=Wt(t))}if(ci=!0,o)for(let e in o){let t=o[e],i=ao({get:_(t)?t.bind(n,n):_(t.get)?t.get.bind(n,n):a,set:!_(t)&&_(t.set)?t.set.bind(n):a});Object.defineProperty(r,e,{enumerable:!0,configurable:!0,get:()=>i.value,set:e=>i.value=e})}if(c)for(let e in c)fi(c[e],r,n,e);if(l){let e=_(l)?l.call(n):l;Reflect.ownKeys(e).forEach(t=>{Vn(t,e[t])})}d&&di(d,e,`c`);function O(e,t){p(t)?t.forEach(t=>e(t.bind(n))):t&&e(t.bind(n))}if(O(Rr,f),O(zr,m),O(Br,h),O(Vr,g),O(Mr,v),O(Nr,y),O(qr,te),O(Kr,E),O(Gr,ee),O(Hr,S),O(Ur,w),O(Wr,ne),p(re)){if(re.length){let t=e.exposed||(e.exposed={});re.forEach(e=>{Object.defineProperty(t,e,{get:()=>n[e],set:t=>n[e]=t,enumerable:!0})})}else e.exposed||(e.exposed={})}T&&e.render===a&&(e.render=T),D!=null&&(e.inheritAttrs=D),ie&&(e.components=ie),ae&&(e.directives=ae),ne&&Tr(e)}function ui(e,t,n=a){p(e)&&(e=vi(e));for(let n in e){let r=e[n],i;i=b(r)?`default`in r?Hn(r.from||n,r.default,!0):Hn(r.from||n):Hn(r),L(i)?Object.defineProperty(t,n,{enumerable:!0,configurable:!0,get:()=>i.value,set:e=>i.value=e}):t[n]=i}}function di(e,t,n){gn(p(e)?e.map(e=>e.bind(t.proxy)):e.bind(t.proxy),t,n)}function fi(e,t,n,r){let i=r.includes(`.`)?Yn(n,r):()=>n[r];if(v(e)){let n=t[e];_(n)&&Kn(i,n)}else if(_(e))Kn(i,e.bind(n));else if(b(e)){if(p(e))e.forEach(e=>fi(e,t,n,r));else{let r=_(e.handler)?e.handler.bind(n):t[e.handler];_(r)&&Kn(i,r,e)}}}function pi(e){let t=e.type,{mixins:n,extends:r}=t,{mixins:i,optionsCache:a,config:{optionMergeStrategies:o}}=e.appContext,s=a.get(t),c;return s?c=s:!i.length&&!n&&!r?c=t:(c={},i.length&&i.forEach(e=>mi(c,e,o,!0)),mi(c,t,o)),b(t)&&a.set(t,c),c}function mi(e,t,n,r=!1){let{mixins:i,extends:a}=t;a&&mi(e,a,n,!0),i&&i.forEach(t=>mi(e,t,n,!0));for(let i in t)if(!(r&&i===`expose`)){let r=hi[i]||n&&n[i];e[i]=r?r(e[i],t[i]):t[i]}return e}var hi={data:gi,props:bi,emits:bi,methods:yi,computed:yi,beforeCreate:V,created:V,beforeMount:V,mounted:V,beforeUpdate:V,updated:V,beforeDestroy:V,beforeUnmount:V,destroyed:V,unmounted:V,activated:V,deactivated:V,errorCaptured:V,serverPrefetch:V,components:yi,directives:yi,watch:xi,provide:gi,inject:_i};function gi(e,t){return t?e?function(){return l(_(e)?e.call(this,this):e,_(t)?t.call(this,this):t)}:t:e}function _i(e,t){return yi(vi(e),vi(t))}function vi(e){if(p(e)){let t={};for(let n=0;n<e.length;n++)t[e[n]]=e[n];return t}return e}function V(e,t){return e?[...new Set([].concat(e,t))]:t}function yi(e,t){return e?l(Object.create(null),e,t):t}function bi(e,t){return e?p(e)&&p(t)?[...new Set([...e,...t])]:l(Object.create(null),si(e),si(t??{})):t}function xi(e,t){if(!e)return t;if(!t)return e;let n=l(Object.create(null),e);for(let r in t)n[r]=V(e[r],t[r]);return n}function Si(){return{app:null,config:{isNativeTag:o,performance:!1,globalProperties:{},optionMergeStrategies:{},errorHandler:void 0,warnHandler:void 0,compilerOptions:{}},mixins:[],components:{},directives:{},provides:Object.create(null),optionsCache:new WeakMap,propsCache:new WeakMap,emitsCache:new WeakMap}}var Ci=0;function wi(e,t){return function(n,r=null){_(n)||(n=l({},n)),r!=null&&!b(r)&&(r=null);let i=Si(),a=new WeakSet,o=[],s=!1,c=i.app={_uid:Ci++,_component:n,_props:r,_container:null,_context:i,_instance:null,version:so,get config(){return i.config},set config(e){},use(e,...t){return a.has(e)||(e&&_(e.install)?(a.add(e),e.install(c,...t)):_(e)&&(a.add(e),e(c,...t))),c},mixin(e){return i.mixins.includes(e)||i.mixins.push(e),c},component(e,t){return t?(i.components[e]=t,c):i.components[e]},directive(e,t){return t?(i.directives[e]=t,c):i.directives[e]},mount(a,o,l){if(!s){let u=c._ceVNode||Y(n,r);return u.appContext=i,l===!0?l=`svg`:l===!1&&(l=void 0),o&&t?t(u,a):e(u,a,l),s=!0,c._container=a,a.__vue_app__=c,no(u.component)}},onUnmount(e){o.push(e)},unmount(){s&&(gn(o,c._instance,16),e(null,c._container),delete c._container.__vue_app__)},provide(e,t){return i.provides[e]=t,c},runWithContext(e){let t=Ti;Ti=c;try{return e()}finally{Ti=t}}};return c}}var Ti=null,Ei=(e,t)=>t===`modelValue`||t===`model-value`?e.modelModifiers:e[`${t}Modifiers`]||e[`${D(t)}Modifiers`]||e[`${ae(t)}Modifiers`];function Di(e,t,...n){if(e.isUnmounted)return;let i=e.vnode.props||r,a=n,o=t.startsWith(`update:`),s=o&&Ei(i,t.slice(7));s&&(s.trim&&(a=n.map(e=>v(e)?e.trim():e)),s.number&&(a=a.map(ue)));let c,l=i[c=O(t)]||i[c=O(D(t))];!l&&o&&(l=i[c=O(ae(t))]),l&&gn(l,e,6,a);let u=i[c+`Once`];if(u){if(!e.emitted)e.emitted={};else if(e.emitted[c])return;e.emitted[c]=!0,gn(u,e,6,a)}}var Oi=new WeakMap;function ki(e,t,n=!1){let r=n?Oi:t.emitsCache,i=r.get(e);if(i!==void 0)return i;let a=e.emits,o={},s=!1;if(!_(e)){let r=e=>{let n=ki(e,t,!0);n&&(s=!0,l(o,n))};!n&&t.mixins.length&&t.mixins.forEach(r),e.extends&&r(e.extends),e.mixins&&e.mixins.forEach(r)}return!a&&!s?(b(e)&&r.set(e,null),null):(p(a)?a.forEach(e=>o[e]=null):l(o,a),b(e)&&r.set(e,o),o)}function Ai(e,t){return!e||!s(t)?!1:(t=t.slice(2),t=t===`Once`?t:t.replace(/Once$/,``),f(e,t[0].toLowerCase()+t.slice(1))||f(e,ae(t))||f(e,t))}function ji(e){let{type:t,vnode:n,proxy:r,withProxy:i,propsOptions:[a],slots:o,attrs:s,emit:l,render:u,renderCache:d,props:f,data:p,setupState:m,ctx:h,inheritAttrs:g}=e,_=Ln(e),v,y;try{if(n.shapeFlag&4){let e=i||r,t=e;v=Na(u.call(t,e,d,f,m,p,h)),y=s}else{let e=t;v=Na(e.length>1?e(f,{attrs:s,slots:o,emit:l}):e(f,null)),y=t.props?s:Ni(s)}}catch(t){va.length=0,_n(t,e,1),v=Y(W)}let b=v;if(y&&g!==!1){let e=Object.keys(y),{shapeFlag:t}=b;e.length&&t&7&&(a&&e.some(c)&&(y=Pi(y,a)),b=Aa(b,y,!1,!0))}return n.dirs&&(b=Aa(b,null,!1,!0),b.dirs=b.dirs?b.dirs.concat(n.dirs):n.dirs),n.transition&&xr(Qn(b.type)&&br(b)||b,n.transition),v=b,Ln(_),v}function Mi(e,t=!0){let n;for(let t=0;t<e.length;t++){let r=e[t];if(wa(r)){if(r.type!==W||r.children===`v-if`){if(n)return;n=r}}else return}return n}var Ni=e=>{let t;for(let n in e)(n===`class`||n===`style`||s(n))&&((t||(t={}))[n]=e[n]);return t},Pi=(e,t)=>{let n={};for(let r in e)c(r)&&r.slice(9)in t||(n[r]=e[r]);return n};function Fi(e,t,n){let{props:r,children:i,component:a}=e,{props:o,children:s,patchFlag:c}=t,l=a.emitsOptions;if(t.dirs||t.transition)return!0;if(n&&c>=0){if(c&1024)return!0;if(c&16)return r?Ii(r,o,l):!!o;if(c&8){let e=t.dynamicProps;for(let t=0;t<e.length;t++){let n=e[t];if(Li(o,r,n)&&!Ai(l,n))return!0}}}else return(i||s)&&(!s||!s.$stable)?!0:r===o?!1:r?!o||Ii(r,o,l):!!o;return!1}function Ii(e,t,n){let r=Object.keys(t);if(r.length!==Object.keys(e).length)return!0;for(let i=0;i<r.length;i++){let a=r[i];if(!f(e,a)||Li(t,e,a)&&!Ai(n,a))return!0}return!1}function Li(e,t,n){let r=e[n],i=t[n];return n===`style`&&b(r)&&b(i)?!Ee(r,i):r!==i}function Ri({vnode:e,parent:t,suspense:n},r){for(;t;){let n=t.subTree;if(n.suspense&&n.suspense.activeBranch===e&&(n.suspense.vnode.el=n.el=r,e=n),n===e)(e=t.vnode).el=r,t=t.parent;else break}n&&n.activeBranch===e&&(n.vnode.el=r)}var zi={},Bi=()=>Object.create(zi),Vi=e=>Object.getPrototypeOf(e)===zi;function Hi(e,t,n,r=!1){let i={},a=Bi();e.propsDefaults=Object.create(null),Wi(e,t,i,a);for(let t in e.propsOptions[0])t in i||(i[t]=void 0);e.props=n?r?i:Gt(i):e.type.props?i:a,e.attrs=a}function Ui(e,t,n,r){let{props:i,attrs:a,vnode:{patchFlag:o}}=e,s=F(i),[c]=e.propsOptions,l=!1;if((r||o>0)&&!(o&16)){if(o&8){let n=e.vnode.dynamicProps;for(let r=0;r<n.length;r++){let o=n[r];if(Ai(e.emitsOptions,o))continue;let u=t[o];if(c){if(f(a,o))u!==a[o]&&(a[o]=u,l=!0);else{let t=D(o);i[t]=Gi(c,s,t,u,e,!1)}}else u!==a[o]&&(a[o]=u,l=!0)}}}else{Wi(e,t,i,a)&&(l=!0);let r;for(let a in s)t&&(f(t,a)||(r=ae(a))!==a&&f(t,r))||(c?n&&(n[a]!==void 0||n[r]!==void 0)&&(i[a]=Gi(c,s,a,void 0,e,!0)):delete i[a]);if(a!==s)for(let e in a)t&&f(t,e)||(delete a[e],l=!0)}l&&ct(e.attrs,`set`,``)}function Wi(e,t,n,i){let[a,o]=e.propsOptions,s=!1,c;if(t)for(let r in t){if(ee(r))continue;let l=t[r],u;a&&f(a,u=D(r))?!o||!o.includes(u)?n[u]=l:(c||(c={}))[u]=l:Ai(e.emitsOptions,r)||r in i&&l===i[r]||(i[r]=l,s=!0)}if(o){let t=F(n),i=c||r;for(let r=0;r<o.length;r++){let s=o[r];n[s]=Gi(a,t,s,i[s],e,!f(i,s))}}return s}function Gi(e,t,n,r,i,a){let o=e[n];if(o!=null){let e=f(o,`default`);if(e&&r===void 0){let e=o.default;if(o.type!==Function&&!o.skipFactory&&_(e)){let{propsDefaults:a}=i;if(n in a)r=a[n];else{let o=Ga(i);r=a[n]=e.call(null,t),o()}}else r=e;i.ce&&i.ce._setProp(n,r)}o[0]&&(a&&!e?r=!1:o[1]&&(r===``||r===ae(n))&&(r=!0))}return r}var Ki=new WeakMap;function qi(e,t,n=!1){let a=n?Ki:t.propsCache,o=a.get(e);if(o)return o;let s=e.props,c={},u=[],d=!1;if(!_(e)){let r=e=>{d=!0;let[n,r]=qi(e,t,!0);l(c,n),r&&u.push(...r)};!n&&t.mixins.length&&t.mixins.forEach(r),e.extends&&r(e.extends),e.mixins&&e.mixins.forEach(r)}if(!s&&!d)return b(e)&&a.set(e,i),i;if(p(s))for(let e=0;e<s.length;e++){let t=D(s[e]);Ji(t)&&(c[t]=r)}else if(s)for(let e in s){let t=D(e);if(Ji(t)){let n=s[e],r=c[t]=p(n)||_(n)?{type:n}:l({},n),i=r.type,a=!1,o=!0;if(p(i))for(let e=0;e<i.length;++e){let t=i[e],n=_(t)&&t.name;if(n===`Boolean`){a=!0;break}n===`String`&&(o=!1)}else a=_(i)&&i.name===`Boolean`;r[0]=a,r[1]=o,(a||f(r,`default`))&&u.push(t)}}let m=[c,u];return b(e)&&a.set(e,m),m}function Ji(e){return e[0]!==`$`&&!ee(e)}var Yi=e=>e===`_`||e===`_ctx`||e===`$stable`,Xi=e=>p(e)?e.map(Na):[Na(e)],Zi=(e,t,n)=>{if(t._n)return t;let r=Rn((...e)=>Xi(t(...e)),n);return r._c=!1,r},Qi=(e,t,n)=>{let r=e._ctx;for(let n in e){if(Yi(n))continue;let i=e[n];if(_(i))t[n]=Zi(n,i,r);else if(i!=null){let e=Xi(i);t[n]=()=>e}}},$i=(e,t)=>{let n=Xi(t);e.slots.default=()=>n},ea=(e,t,n)=>{for(let r in t)(n||!Yi(r))&&(e[r]=t[r])},ta=(e,t,n)=>{let r=e.slots=Bi();if(e.vnode.shapeFlag&32){let e=t._;e?(ea(r,t,n),n&&le(r,`_`,e,!0)):Qi(t,r)}else t&&$i(e,t)},na=(e,t,n)=>{let{vnode:i,slots:a}=e,o=!0,s=r;if(i.shapeFlag&32){let e=t._;e?n&&e===1?o=!1:ea(a,t,n):(o=!t.$stable,Qi(t,a)),s=t}else t&&($i(e,t),s={default:1});if(o)for(let e in a)!Yi(e)&&s[e]==null&&delete a[e]},H=ha;function ra(e){return ia(e)}function ia(e,t){let n=pe();n.__VUE__=!0;let{insert:o,remove:s,patchProp:c,createElement:l,createText:u,createComment:d,setText:f,setElementText:p,parentNode:m,nextSibling:h,setScopeId:g=a,insertStaticContent:_}=e,v=(e,t,n,r=null,a=null,o=null,s=void 0,c=null,l=!!t.dynamicChildren)=>{if(e===t)return;e&&!Ta(e,t)&&(r=ye(e),he(e,a,o,!0),e=null),t.patchFlag===-2&&(l=!1,t.dynamicChildren=null),t.dynamicChildren&&e&&e.dynamicChildren&&e.dynamicChildren.hasOnce&&(t.dynamicChildren===i&&(t.dynamicChildren=[]),t.dynamicChildren.hasOnce=!0);let{type:u,ref:d,shapeFlag:f}=t;switch(u){case ga:y(e,t,n,r);break;case W:b(e,t,n,r);break;case _a:e??x(t,n,r,s);break;case U:ie(e,t,n,r,a,o,s,c,l);break;default:f&1?w(e,t,n,r,a,o,s,c,l):f&6?ae(e,t,n,r,a,o,s,c,l):(f&64||f&128)&&u.process(e,t,n,r,a,o,s,c,l,xe)}d!=null&&a?Or(d,e&&e.ref,o,t||e,!t):d==null&&e&&e.ref!=null&&Or(e.ref,null,o,e,!0)},y=(e,t,n,r)=>{if(e==null)o(t.el=u(t.children),n,r);else{let n=t.el=e.el;t.children!==e.children&&f(n,t.children)}},b=(e,t,n,r)=>{e==null?o(t.el=d(t.children||``),n,r):t.el=e.el},x=(e,t,n,r)=>{[e.el,e.anchor]=_(e.children,t,n,r,e.el,e.anchor)},S=({el:e,anchor:t},n,r)=>{let i;for(;e&&e!==t;)i=h(e),o(e,n,r),e=i;o(t,n,r)},C=({el:e,anchor:t})=>{let n;for(;e&&e!==t;)n=h(e),s(e),e=n;s(t)},w=(e,t,n,r,i,a,o,s,c)=>{if(t.type===`svg`?o=`svg`:t.type===`math`&&(o=`mathml`),e==null)T(t,n,r,i,a,o,s,c);else{let n=e.el&&e.el._isVueCE?e.el:null;try{n&&n._beginPatch(),ne(e,t,i,a,o,s,c)}finally{n&&n._endPatch()}}},T=(e,t,n,r,i,a,s,u)=>{let d,f,{props:m,shapeFlag:h,transition:g,dirs:_}=e;if(d=e.el=l(e.type,a,m&&m.is,m),h&8?p(d,e.children):h&16&&te(e.children,d,null,r,i,aa(e,a),s,u),_&&Bn(e,null,r,`created`),E(d,e,e.scopeId,s,r),m){for(let e in m)e!==`value`&&!ee(e)&&c(d,e,null,m[e],a,r);`value`in m&&c(d,`value`,null,m.value,a),(f=m.onVnodeBeforeMount)&&La(f,r,e)}_&&Bn(e,null,r,`beforeMount`);let v=sa(i,g);v?g.beforeEnter(d):g&&!g.persisted&&(d[ma]=!0),o(d,t,n),((f=m&&m.onVnodeMounted)||v||_)&&H(()=>{try{f&&La(f,r,e),v&&g.enter(d),_&&Bn(e,null,r,`mounted`)}finally{}},i)},E=(e,t,n,r,i)=>{if(n&&g(e,n),r)for(let t=0;t<r.length;t++)g(e,r[t]);if(i){let n=i.subTree;if(t===n||pa(n.type)&&(n.ssContent===t||n.ssFallback===t)){let t=i.vnode;E(e,t,t.scopeId,t.slotScopeIds,i.parent)}}},te=(e,t,n,r,i,a,o,s,c=0)=>{for(let l=c;l<e.length;l++){let c=e[l]=s?Pa(e[l]):Na(e[l]);v(null,c,t,n,r,i,a,o,s)}},ne=(e,t,n,i,a,o,s)=>{let l=t.el=e.el,{patchFlag:u,dynamicChildren:d,dirs:f}=t;u|=e.patchFlag&16;let m=e.props||r,h=t.props||r,g;if(n&&oa(n,!1),(g=h.onVnodeBeforeUpdate)&&La(g,n,t,e),f&&Bn(t,e,n,`beforeUpdate`),n&&oa(n,!0),d&&(!e.dynamicChildren||e.dynamicChildren.length!==d.length)&&(u=0,s=!1,d=null),(m.innerHTML&&h.innerHTML==null||m.textContent&&h.textContent==null)&&p(l,``),d?re(e.dynamicChildren,d,l,n,i,aa(t,a),o):s||ue(e,t,l,null,n,i,aa(t,a),o,!1),u>0){if(u&16)D(l,m,h,n,a);else if(u&2&&m.class!==h.class&&c(l,`class`,null,h.class,a),u&4&&c(l,`style`,m.style,h.style,a),u&8){let e=t.dynamicProps;for(let t=0;t<e.length;t++){let r=e[t],i=m[r],o=h[r];(o!==i||r===`value`)&&c(l,r,i,o,a,n)}}u&1&&e.children!==t.children&&p(l,t.children)}else!s&&d==null&&D(l,m,h,n,a);((g=h.onVnodeUpdated)||f)&&H(()=>{g&&La(g,n,t,e),f&&Bn(t,e,n,`updated`)},i)},re=(e,t,n,r,i,a,o)=>{for(let s=0;s<t.length;s++){let c=e[s],l=t[s],u=c.el||fa(c),d=u&&(c.type===U||!Ta(c,l)||c.shapeFlag&198)?m(u):n;v(c,l,d,null,r,i,a,o,!0)}},D=(e,t,n,i,a)=>{if(t!==n){if(t!==r)for(let r in t)!ee(r)&&!(r in n)&&c(e,r,t[r],null,a,i);for(let r in n){if(ee(r))continue;let o=n[r],s=t[r];o!==s&&r!==`value`&&c(e,r,s,o,a,i)}`value`in n&&c(e,`value`,t.value,n.value,a)}},ie=(e,t,n,r,i,a,s,c,l)=>{let d=t.el=e?e.el:u(``),f=t.anchor=e?e.anchor:u(``),{patchFlag:p,dynamicChildren:m,slotScopeIds:h}=t;h&&(c=c?c.concat(h):h),e==null?(o(d,n,r),o(f,n,r),te(t.children||[],n,f,i,a,s,c,l)):p>0&&p&64&&m&&e.dynamicChildren&&e.dynamicChildren.length===m.length?(re(e.dynamicChildren,m,n,i,a,s,c),(t.key!=null||i&&t===i.subTree)&&ca(e,t,!0)):ue(e,t,n,f,i,a,s,c,l)},ae=(e,t,n,r,i,a,o,s,c)=>{t.slotScopeIds=s,e==null?t.shapeFlag&512?i.ctx.activate(t,n,r,o,c):oe(t,n,r,i,a,o,c):O(e,t,c)},oe=(e,t,n,r,i,a,o)=>{let s=e.component=Va(e,r,i);if(jr(e)&&(s.ctx.renderer=xe),Ya(s,!1,o),s.asyncDep){if(i&&i.registerDep(s,se,o,a),!e.el){let r=s.subTree=Y(W);b(null,r,t,n),e.placeholder=r.el}}else se(s,e,t,n,i,a,o)},O=(e,t,n)=>{let r=t.component=e.component;if(Fi(e,t,n)){if(r.asyncDep&&!r.asyncResolved){t.el=e.el,t.placeholder=e.placeholder,le(r,t,n);return}r.next=t,r.update()}else t.el=e.el,t.placeholder=e.placeholder,r.vnode=t},se=(e,t,n,r,i,a,o)=>{let s=()=>{if(e.isMounted){let{next:t,bu:n,u:r,parent:s,vnode:c}=e;{let n=ua(e);if(n){t&&(t.el=c.el,le(e,t,o)),n.asyncDep.then(()=>{let t=()=>{e.job.flags&8||(i&&i.pendingBranch?H(t,i):l())};t.flags=48,H(t,i)});return}}let u=t,d;oa(e,!1),t?(t.el=c.el,le(e,t,o)):t=c,n&&ce(n),(d=t.props&&t.props.onVnodeBeforeUpdate)&&La(d,s,t,c),oa(e,!0);let f=ji(e),p=e.subTree;e.subTree=f,v(p,f,m(p.el||fa(p)),ye(p),e,i,a),t.el=f.el,u===null&&Ri(e,f.el),r&&H(r,i),(d=t.props&&t.props.onVnodeUpdated)&&H(()=>La(d,s,t,c),i)}else{let o,{el:s,props:c}=t,{bm:l,m:u,parent:d,root:f,type:p}=e,m=Ar(t);if(oa(e,!1),l&&ce(l),!m&&(o=c&&c.onVnodeBeforeMount)&&La(o,d,t),oa(e,!0),s&&Ce){let t=()=>{e.subTree=ji(e),Ce(s,e.subTree,e,i,null)};m&&p.__asyncHydrate?p.__asyncHydrate(s,e,t):t()}else{f.ce&&f.ce._hasShadowRoot()&&f.ce._injectChildStyle(p,e.parent?e.parent.type:void 0);let o=e.subTree=ji(e);v(null,o,n,r,e,i,a),t.el=o.el}if(u&&H(u,i),!m&&(o=c&&c.onVnodeMounted)){let e=t;H(()=>La(o,d,e),i)}(t.shapeFlag&256||d&&Ar(d.vnode)&&d.vnode.shapeFlag&256)&&e.a&&H(e.a,i),e.isMounted=!0,t=n=r=null}};e.scope.on();let c=e.effect=new Ie(s);e.scope.off();let l=e.update=c.run.bind(c),u=e.job=c.runIfDirty.bind(c);u.i=e,u.id=e.uid,c.scheduler=()=>Dn(u),oa(e,!0),l()},le=(e,t,n)=>{t.component=e;let r=e.vnode.props;e.vnode=t,e.next=null,Ui(e,t.props,r,n),na(e,t.children,n),Ze(),An(e),Qe()},ue=(e,t,n,r,i,a,o,s,c=!1)=>{let l=e&&e.children,u=e?e.shapeFlag:0,d=t.children,{patchFlag:f,shapeFlag:m}=t;if(f>0){if(f&128){fe(l,d,n,r,i,a,o,s,c);return}if(f&256){de(l,d,n,r,i,a,o,s,c);return}}m&8?(u&16&&k(l,i,a),d!==l&&p(n,d)):u&16?m&16?fe(l,d,n,r,i,a,o,s,c):k(l,i,a,!0):(u&8&&p(n,``),m&16&&te(d,n,r,i,a,o,s,c))},de=(e,t,n,r,a,o,s,c,l)=>{e=e||i,t=t||i;let u=e.length,d=t.length,f=Math.min(u,d),p=0;for(;p<f;p++){let r=t[p]=l?Pa(t[p]):Na(t[p]);v(e[p],r,n,null,a,o,s,c,l)}u>d?k(e,a,o,!0,!1,f):te(t,n,r,a,o,s,c,l,f)},fe=(e,t,n,r,a,o,s,c,l)=>{let u=0,d=t.length,f=e.length-1,p=d-1;for(;u<=f&&u<=p;){let r=e[u],i=t[u]=l?Pa(t[u]):Na(t[u]);if(Ta(r,i))v(r,i,n,null,a,o,s,c,l);else break;u++}for(;u<=f&&u<=p;){let r=e[f],i=t[p]=l?Pa(t[p]):Na(t[p]);if(Ta(r,i))v(r,i,n,null,a,o,s,c,l);else break;f--,p--}if(u>f){if(u<=p){let e=p+1,i=e<d?t[e].el:r;for(;u<=p;)v(null,t[u]=l?Pa(t[u]):Na(t[u]),n,i,a,o,s,c,l),u++}}else if(u>p)for(;u<=f;)he(e[u],a,o,!0),u++;else{let m=u,h=u,g=new Map;for(u=h;u<=p;u++){let e=t[u]=l?Pa(t[u]):Na(t[u]);e.key!=null&&g.set(e.key,u)}let _,y=0,b=p-h+1,x=!1,S=0,C=Array(b);for(u=0;u<b;u++)C[u]=0;for(u=m;u<=f;u++){let r=e[u];if(y>=b){he(r,a,o,!0);continue}let i;if(r.key!=null)i=g.get(r.key);else for(_=h;_<=p;_++)if(C[_-h]===0&&Ta(r,t[_])){i=_;break}i===void 0?he(r,a,o,!0):(C[i-h]=u+1,i>=S?S=i:x=!0,v(r,t[i],n,null,a,o,s,c,l),y++)}let w=x?la(C):i;for(_=w.length-1,u=b-1;u>=0;u--){let e=h+u,i=t[e],f=t[e+1],p=e+1<d?f.el||fa(f):r;C[u]===0?v(null,i,n,p,a,o,s,c,l):x&&(_<0||u!==w[_]?me(i,n,p,2):_--)}}},me=(e,t,n,r,i=null)=>{let{el:a,type:c,transition:l,children:u,shapeFlag:d}=e;if(d&6)me(e.component.subTree,t,n,r);else if(d&128)e.suspense.move(t,n,r);else if(d&64)c.move(e,t,n,xe);else if(c===U){o(a,t,n);for(let e=0;e<u.length;e++)me(u[e],t,n,r);o(e.anchor,t,n)}else if(c===_a)S(e,t,n);else if(r!==2&&d&1&&l){if(r===0)l.persisted&&!a[B]?o(a,t,n):(l.beforeEnter(a),o(a,t,n),H(()=>l.enter(a),i));else{let{leave:r,delayLeave:i,afterLeave:c}=l,u=()=>{e.ctx.isUnmounted?s(a):o(a,t,n)},d=()=>{let e=a._isLeaving||!!a[B];a._isLeaving&&a[B](!0),l.persisted&&!e?u():r(a,()=>{u(),c&&c()})};i?i(a,u,d):d()}}else o(a,t,n)},he=(e,t,n,r=!1,i=!1)=>{let{type:a,props:o,ref:s,children:c,dynamicChildren:l,shapeFlag:u,patchFlag:d,dirs:f,cacheIndex:p,memo:m}=e;if((d===-2||l&&l.hasOnce)&&(i=!1),s!=null&&(Ze(),Or(s,null,n,e,!0),Qe()),p==null||e.ctx&&e.ctx!==t||(t.renderCache[p]=void 0),u&256&&t.ctx.deactivate(e))return;let h=u&1&&f,g=!Ar(e),_;if(g&&(_=o&&o.onVnodeBeforeUnmount)&&La(_,t,e),u&6)ve(e.component,n,r);else{if(u&128){e.suspense.unmount(n,r);return}h&&Bn(e,null,t,`beforeUnmount`),u&64?e.type.remove(e,t,n,xe,r):l&&!l.hasOnce&&(a!==U||d>0&&d&64)?k(l,t,n,!1,!0):(a===U&&d&384||!i&&u&16)&&k(c,t,n),r&&ge(e)}let v=m!=null&&p==null;(g&&(_=o&&o.onVnodeUnmounted)||h||v)&&H(()=>{_&&La(_,t,e),h&&Bn(e,null,t,`unmounted`),v&&(e.el=null)},n)},ge=e=>{let{type:t,el:n,anchor:r,transition:i}=e,a=t===U;if(a&&!i){_e(n,r);return}if(t===_a){C(e),i&&!i.persisted&&i.afterLeave&&i.afterLeave();return}let o=a?Cr(e):e,c=()=>{a?m(n)&&_e(n,r):s(n),i&&!i.persisted&&i.afterLeave&&i.afterLeave()};if(o&&o.shapeFlag&1&&i&&!i.persisted){let{leave:e,delayLeave:t}=i,n=o.el,r=()=>e(n,c);t?t(n,c,r):r()}else c()},_e=(e,t)=>{let n;for(;e!==t;)n=h(e),s(e),e=n;s(t)},ve=(e,t,n)=>{let{bum:r,scope:i,job:a,subTree:o,um:s,m:c,a:l}=e;da(c),da(l),r&&ce(r),i.stop(),a?(a.flags|=8,he(o,e,t,n)):o&&(o.transition=e.vnode.transition,he(o,e,t,n)),s&&H(s,t);let u=()=>{e.isUnmounted=!0};u.flags=16,H(u,t)},k=(e,t,n,r=!1,i=!1,a=0)=>{for(let o=a;o<e.length;o++)he(e[o],t,n,r,i)},ye=e=>{if(e.shapeFlag&6)return ye(e.component.subTree);if(e.shapeFlag&128)return e.suspense.next();let t=h(e.anchor||e.el),n=t&&t[Zn];return n?h(n):t},be=(e,t,n)=>{Nn(()=>{e==null?t._vnode&&he(t._vnode,null,null,!0):v(t._vnode||null,e,t,null,null,null,n),t._vnode=e},e&&t._vnode?void 0:e&&e.component?e.component.uid:Ba())},xe={p:v,um:he,m:me,r:ge,mt:oe,mc:te,pc:ue,pbc:re,n:ye,o:e},Se,Ce;return t&&([Se,Ce]=t(xe)),{render:be,hydrate:Se,createApp:wi(be,Se)}}function aa({type:e,props:t},n){return n===`svg`&&e===`foreignObject`||n===`mathml`&&e===`annotation-xml`&&t&&t.encoding&&t.encoding.includes(`html`)?void 0:n}function oa({effect:e,job:t},n){n?(e.flags|=32,t.flags|=4):(e.flags&=-33,t.flags&=-5)}function sa(e,t){return(!e||e&&!e.pendingBranch)&&t&&!t.persisted}function ca(e,t,n=!1){let r=e.children,i=t.children;if(p(r)&&p(i))for(let e=0;e<r.length;e++){let t=r[e],a=i[e];a.shapeFlag&1&&!a.dynamicChildren&&((a.patchFlag<=0||a.patchFlag===32)&&(a=i[e]=Pa(i[e]),a.el=t.el),!n&&a.patchFlag!==-2&&ca(t,a)),a.type===ga&&(a.patchFlag===-1&&(a=i[e]=Pa(a)),a.el=t.el),a.type===W&&!a.el&&(a.el=t.el)}}function la(e){let t=e.slice(),n=[0],r,i,a,o,s,c=e.length;for(r=0;r<c;r++){let c=e[r];if(c!==0){if(i=n[n.length-1],e[i]<c){t[r]=i,n.push(r);continue}for(a=0,o=n.length-1;a<o;)s=a+o>>1,e[n[s]]<c?a=s+1:o=s;c<e[n[a]]&&(a>0&&(t[r]=n[a-1]),n[a]=r)}}for(a=n.length,o=n[a-1];a-->0;)n[a]=o,o=t[o];return n}function ua(e){let t=e.subTree.component;if(t)return t.asyncDep&&!t.asyncResolved?t:ua(t)}function da(e){if(e)for(let t=0;t<e.length;t++)e[t].flags|=8}function fa(e){if(e.placeholder)return e.placeholder;let t=e.component;if(t)return fa(t.subTree);let n=e.suspense;return n&&n.activeBranch?fa(n.activeBranch):null}var pa=e=>e.__isSuspense,ma=Symbol(`_deferredEnter`);function ha(e,t){t&&t.pendingBranch?p(e)?t.effects.push(...e):t.effects.push(e):kn(e)}var U=Symbol.for(`v-fgt`),ga=Symbol.for(`v-txt`),W=Symbol.for(`v-cmt`),_a=Symbol.for(`v-stc`),va=[],G=null;function K(e=!1){va.push(G=e?null:[])}function ya(){va.pop(),G=va[va.length-1]||null}var ba=1;function xa(e,t=!1){ba+=e,e<0&&G&&t&&(G.hasOnce=!0)}function Sa(e){return e.dynamicChildren=ba>0?G||i:null,ya(),ba>0&&G&&G.push(e),e}function q(e,t,n,r,i,a){return Sa(J(e,t,n,r,i,a,!0))}function Ca(e,t,n,r,i){return Sa(Y(e,t,n,r,i,!0))}function wa(e){return e?e.__v_isVNode===!0:!1}function Ta(e,t){return e.type===t.type&&e.key===t.key}var Ea=({key:e})=>e??null,Da=({ref:e,ref_key:t,ref_for:n})=>(typeof e==`number`&&(e=``+e),e==null?null:v(e)||L(e)||_(e)?{i:z,r:e,k:t,f:!!n}:e);function J(e,t=null,n=null,r=0,i=null,a=e===U?0:1,o=!1,s=!1){let c={__v_isVNode:!0,__v_skip:!0,type:e,props:t,key:t&&Ea(t),ref:t&&Da(t),scopeId:In,slotScopeIds:null,children:n,component:null,suspense:null,ssContent:null,ssFallback:null,dirs:null,transition:null,el:null,anchor:null,target:null,targetStart:null,targetAnchor:null,staticCount:0,shapeFlag:a,patchFlag:r,dynamicProps:i,dynamicChildren:null,appContext:null,ctx:z};return s?(Fa(c,n),a&128&&e.normalize(c)):n&&(c.shapeFlag|=v(n)?8:16),ba>0&&!o&&G&&(c.patchFlag>0||a&6)&&c.patchFlag!==32&&G.push(c),c}var Y=Oa;function Oa(e,t=null,n=null,r=0,i=null,a=!1){if(e&&e!==Xr||(e=W),wa(e)){let r=Aa(e,t,!0);return n&&Fa(r,n),ba>0&&!a&&G&&(r.shapeFlag&6?G[G.indexOf(e)]=r:G.push(r)),r.patchFlag=-2,r}if(io(e)&&(e=e.__vccOpts),t){t=ka(t);let{class:e,style:n}=t;e&&!v(e)&&(t.class=k(e)),b(n)&&(Xt(n)&&!p(n)&&(n=l({},n)),t.style=me(n))}let o=v(e)?1:pa(e)?128:Qn(e)?64:b(e)?4:_(e)?2:0;return J(e,t,n,r,i,o,a,!0)}function ka(e){return e?Xt(e)?l({},e):Vi(e)?l({},e[$a]||e):e:null}function Aa(e,t,n=!1,r=!1){let{props:i,ref:a,patchFlag:o,children:s,transition:c}=e,l=t?Ia(i||{},t):i,u={__v_isVNode:!0,__v_skip:!0,type:e.type,props:l,key:l&&Ea(l),ref:t&&t.ref?n&&a?p(a)?a.concat(Da(t)):[a,Da(t)]:Da(t):a,scopeId:e.scopeId,slotScopeIds:e.slotScopeIds,children:s,target:e.target,targetStart:e.targetStart,targetAnchor:e.targetAnchor,staticCount:e.staticCount,shapeFlag:e.shapeFlag,patchFlag:t&&e.type!==U?o===-1?16:o|16:o,dynamicProps:e.dynamicProps,dynamicChildren:e.dynamicChildren,appContext:e.appContext,dirs:e.dirs,transition:c,component:e.component,suspense:e.suspense,ssContent:e.ssContent&&Aa(e.ssContent),ssFallback:e.ssFallback&&Aa(e.ssFallback),placeholder:e.placeholder,el:e.el,anchor:e.anchor,ctx:e.ctx,ce:e.ce,cacheIndex:e.cacheIndex};return c&&r&&xr(u,c.clone(u)),u}function ja(e=` `,t=0){return Y(ga,null,e,t)}function Ma(e,t){let n=Y(_a,null,e);return n.staticCount=t,n}function X(e=``,t=!1){return t?(K(),Ca(W,null,e)):Y(W,null,e)}function Na(e){return e==null||typeof e==`boolean`?Y(W):p(e)?Y(U,null,e.slice()):wa(e)?Pa(e):Y(ga,null,String(e))}function Pa(e){return e.el===null&&e.patchFlag!==-1||e.memo?e:Aa(e)}function Fa(e,t){let n=0,{shapeFlag:r}=e;if(t==null)t=null;else if(p(t))n=16;else if(typeof t==`object`){if(r&65){let n=t.default;n&&(n._c&&(n._d=!1),Fa(e,n()),n._c&&(n._d=!0));return}{n=32;let r=t._;!r&&!Vi(t)?t._ctx=z:r===3&&z&&(z.slots._===1?t._=1:(t._=2,e.patchFlag|=1024))}}else if(_(t)){if(r&65){Fa(e,{default:t});return}t={default:t,_ctx:z},n=32}else t=String(t),r&64?(n=16,t=[ja(t)]):n=8;e.children=t,e.shapeFlag|=n}function Ia(...e){let t={};for(let n=0;n<e.length;n++){let r=e[n];for(let e in r)if(e===`class`)t.class!==r.class&&(t.class=k([t.class,r.class]));else if(e===`style`)t.style=me([t.style,r.style]);else if(s(e)){let n=t[e],i=r[e];i&&n!==i&&!(p(n)&&n.includes(i))?t[e]=n?[].concat(n,i):i:i==null&&n==null&&!c(e)&&(t[e]=i)}else e!==``&&(t[e]=r[e])}return t}function La(e,t,n,r=null){gn(e,t,7,[n,r])}var Ra=Si(),za=0;function Ba(){return za}function Va(e,t,n){let i=e.type,a=(t?t.appContext:e.appContext)||Ra,o={uid:za++,vnode:e,type:i,parent:t,appContext:a,root:null,next:null,subTree:null,effect:null,update:null,job:null,scope:new Me(!0),render:null,proxy:null,exposed:null,exposeProxy:null,withProxy:null,provides:t?t.provides:Object.create(a.provides),ids:t?t.ids:[``,0,0],accessCache:null,renderCache:[],components:null,directives:null,propsOptions:qi(i,a),emitsOptions:ki(i,a),emit:null,emitted:null,propsDefaults:r,inheritAttrs:i.inheritAttrs,ctx:r,data:r,props:r,attrs:r,slots:r,refs:r,setupState:r,setupContext:null,suspense:n,suspenseId:n?n.pendingId:0,asyncDep:null,asyncResolved:!1,isMounted:!1,isUnmounted:!1,isDeactivated:!1,bc:null,c:null,bm:null,m:null,bu:null,u:null,um:null,bum:null,da:null,a:null,rtg:null,rtc:null,ec:null,sp:null};return o.ctx={_:o},o.root=t?t.root:o,o.emit=Di.bind(null,o),e.ce&&e.ce(o),o}var Z=null,Ha=()=>Z||z,Ua,Wa;{let e=pe(),t=(t,n)=>{let r;return(r=e[t])||(r=e[t]=[]),r.push(n),e=>{r.length>1?r.forEach(t=>t(e)):r[0](e)}};Ua=t(`__VUE_INSTANCE_SETTERS__`,e=>Z=e),Wa=t(`__VUE_SSR_SETTERS__`,e=>Ja=e)}var Ga=e=>{let t=Z;return Ua(e),e.scope.on(),()=>{e.scope.off(),Ua(t)}},Ka=()=>{Z&&Z.scope.off(),Ua(null)};function qa(e){return e.vnode.shapeFlag&4}var Ja=!1;function Ya(e,t=!1,n=!1){t&&Wa(t);let{props:r,children:i}=e.vnode,a=qa(e);Hi(e,r,a,t),ta(e,i,n||t);let o=a?Xa(e,t):void 0;return t&&Wa(!1),o}function Xa(e,t){let n=e.type;e.accessCache=Object.create(null),e.proxy=new Proxy(e.ctx,oi);let{setup:r}=n;if(r){Ze();let n=e.setupContext=r.length>1?to(e):null,i=Ga(e),a=hn(r,e,0,[e.props,n]),o=x(a);if(Qe(),i(),(o||e.sp)&&!Ar(e)&&Tr(e),o){if(a.then(Ka,Ka),t)return a.then(n=>{Wa(!0);try{Za(e,n,t)}finally{Wa(!1)}}).catch(t=>{_n(t,e,0,void 0,!0),e.ssrRender=(e,t)=>t(`<!---->`)});e.asyncDep=a}else Za(e,a,t)}else Qa(e,t)}function Za(e,t,n){_(t)?e.type.__ssrInlineRender?e.ssrRender=t:e.render=t:b(t)&&(e.setupState=on(t)),Qa(e,n)}function Qa(e,t,n){let r=e.type;e.render||(e.render=r.render||a);{let t=Ga(e);Ze();try{li(e)}finally{Qe(),t()}}}var $a=Symbol(),eo={get(e,t){return N(e,`get`,``),t===$a?e:e[t]}};function to(e){return{attrs:new Proxy(e.attrs,eo),slots:e.slots,emit:e.emit,expose:t=>{e.exposed=t||{}}}}function no(e){return e.exposed?e.exposeProxy||(e.exposeProxy=new Proxy(on(Zt(e.exposed)),{get(t,n){if(n in t)return t[n];if(n in ii)return ii[n](e)},has(e,t){return t in e||t in ii}})):e.proxy}function ro(e,t=!0){return _(e)?e.displayName||e.name:e.name||t&&e.__name}function io(e){return _(e)&&`__vccOpts`in e}var ao=(e,t)=>cn(e,t,Ja);function oo(e,t,n){try{xa(-1);let r=arguments.length;return r===2?b(t)&&!p(t)?wa(t)?Y(e,null,[t]):Y(e,t):Y(e,null,t):(r>3?n=Array.prototype.slice.call(arguments,2):r===3&&wa(n)&&(n=[n]),Y(e,t,n))}finally{xa(1)}}var so=`3.5.47`,co=void 0,lo=typeof window<`u`&&window.trustedTypes;if(lo)try{co=lo.createPolicy(`vue`,{createHTML:e=>e})}catch{}var uo=co?e=>co.createHTML(e):e=>e,fo=`http://www.w3.org/2000/svg`,po=`http://www.w3.org/1998/Math/MathML`,mo=typeof document<`u`?document:null,ho=mo&&mo.createElement(`template`),go={insert:(e,t,n)=>{t.insertBefore(e,n||null)},remove:e=>{let t=e.parentNode;t&&t.removeChild(e)},createElement:(e,t,n,r)=>{let i=t===`svg`?mo.createElementNS(fo,e):t===`mathml`?mo.createElementNS(po,e):n?mo.createElement(e,{is:n}):mo.createElement(e);return e===`select`&&r&&r.multiple!=null&&i.setAttribute(`multiple`,r.multiple),i},createText:e=>mo.createTextNode(e),createComment:e=>mo.createComment(e),setText:(e,t)=>{e.nodeValue=t},setElementText:(e,t)=>{e.textContent=t},parentNode:e=>e.parentNode,nextSibling:e=>e.nextSibling,querySelector:e=>mo.querySelector(e),setScopeId(e,t){e.setAttribute(t,``)},insertStaticContent(e,t,n,r,i,a){let o=n?n.previousSibling:t.lastChild;if(i&&(i===a||i.nextSibling))for(;t.insertBefore(i.cloneNode(!0),n),i!==a&&(i=i.nextSibling););else{ho.innerHTML=uo(r===`svg`?`<svg>${e}</svg>`:r===`mathml`?`<math>${e}</math>`:e);let i=ho.content;if(r===`svg`||r===`mathml`){let e=i.firstChild;for(;e.firstChild;)i.appendChild(e.firstChild);i.removeChild(e)}t.insertBefore(i,n)}return[o?o.nextSibling:t.firstChild,n?n.previousSibling:t.lastChild]}},_o=`transition`,vo=`animation`,yo=Symbol(`_vtc`),bo={name:String,type:String,css:{type:Boolean,default:!0},duration:[String,Number,Object],enterFromClass:String,enterActiveClass:String,enterToClass:String,appearFromClass:String,appearActiveClass:String,appearToClass:String,leaveFromClass:String,leaveActiveClass:String,leaveToClass:String},xo=l({},pr,bo),So=(e=>(e.displayName=`Transition`,e.props=xo,e))((e,{slots:t})=>oo(gr,To(e),t)),Co=(e,t=[])=>{p(e)?e.forEach(e=>e(...t)):e&&e(...t)},wo=e=>e?p(e)?e.some(e=>e.length>1):e.length>1:!1;function To(e){let t={};for(let n in e)n in bo||(t[n]=e[n]);if(e.css===!1)return t;let{name:n=`v`,type:r,duration:i,enterFromClass:a=`${n}-enter-from`,enterActiveClass:o=`${n}-enter-active`,enterToClass:s=`${n}-enter-to`,appearFromClass:c=a,appearActiveClass:u=o,appearToClass:d=s,leaveFromClass:f=`${n}-leave-from`,leaveActiveClass:p=`${n}-leave-active`,leaveToClass:m=`${n}-leave-to`}=e,h=Eo(i),g=h&&h[0],_=h&&h[1],{onBeforeEnter:v,onEnter:y,onEnterCancelled:b,onLeave:x,onLeaveCancelled:S,onBeforeAppear:C=v,onAppear:w=y,onAppearCancelled:T=b}=t,E=(e,t,n,r)=>{e._enterResolve=void 0,e._enterCancelled=r,ko(e,t?d:s),ko(e,t?u:o),n&&n()},ee=(e,t)=>{e._leaveResolve=void 0,e._isLeaving=!1,ko(e,f),ko(e,m),ko(e,p),t&&t()},te=e=>(t,n)=>{let i=e?w:y,o=()=>{t._enterResolve===o&&E(t,e,n)};t._enterResolve=o,Co(i,[t,o]),Ao(()=>{ko(t,e?c:a),t._enterResolve===o&&(Oo(t,e?d:s),wo(i)||Mo(t,r,g,o))})};return l(t,{onBeforeEnter(e){Co(v,[e]),Oo(e,a),Oo(e,o)},onBeforeAppear(e){Co(C,[e]),Oo(e,c),Oo(e,u)},onEnter:te(!1),onAppear:te(!0),onLeave(e,t){e._isLeaving=!0;let n=()=>{e._leaveResolve===n&&ee(e,t)};e._leaveResolve=n,Oo(e,f),e._enterCancelled?(Oo(e,p),Io(e)):(Io(e),Oo(e,p)),Ao(()=>{e._leaveResolve===n&&(ko(e,f),Oo(e,m),wo(x)||Mo(e,r,_,n))}),Co(x,[e,n])},onEnterCancelled(e){E(e,!1,void 0,!0),Co(b,[e])},onAppearCancelled(e){E(e,!0,void 0,!0),Co(T,[e])},onLeaveCancelled(e){ee(e),Co(S,[e])}})}function Eo(e){if(e==null)return null;if(b(e))return[Do(e.enter),Do(e.leave)];{let t=Do(e);return[t,t]}}function Do(e){return de(e)}function Oo(e,t){t.split(/\s+/).forEach(t=>t&&e.classList.add(t)),(e[yo]||(e[yo]=new Set)).add(t)}function ko(e,t){t.split(/\s+/).forEach(t=>t&&e.classList.remove(t));let n=e[yo];n&&(n.delete(t),n.size||(e[yo]=void 0))}function Ao(e){requestAnimationFrame(()=>{requestAnimationFrame(e)})}var jo=0;function Mo(e,t,n,r){let i=e._endId=++jo,a=()=>{i===e._endId&&r()};if(n!=null)return setTimeout(a,n);let{type:o,timeout:s,propCount:c}=No(e,t);if(!o)return r();let l=o+`end`,u=0,d=()=>{e.removeEventListener(l,f),a()},f=t=>{t.target===e&&++u>=c&&d()};setTimeout(()=>{u<c&&d()},s+1),e.addEventListener(l,f)}function No(e,t){let n=window.getComputedStyle(e),r=e=>(n[e]||``).split(`, `),i=r(`${_o}Delay`),a=r(`${_o}Duration`),o=Po(i,a),s=r(`${vo}Delay`),c=r(`${vo}Duration`),l=Po(s,c),u=null,d=0,f=0;t===_o?o>0&&(u=_o,d=o,f=a.length):t===vo?l>0&&(u=vo,d=l,f=c.length):(d=Math.max(o,l),u=d>0?o>l?_o:vo:null,f=u?u===_o?a.length:c.length:0);let p=u===_o&&/\b(?:transform|all)(?:,|$)/.test(r(`${_o}Property`).toString());return{type:u,timeout:d,propCount:f,hasTransform:p}}function Po(e,t){for(;e.length<t.length;)e=e.concat(e);return Math.max(...t.map((t,n)=>Fo(t)+Fo(e[n])))}function Fo(e){return e===`auto`?0:Number(e.slice(0,-1).replace(`,`,`.`))*1e3}function Io(e){return(e?e.ownerDocument:document).body.offsetHeight}function Lo(e,t,n){let r=e[yo];r&&(t=(t?[t,...r]:[...r]).join(` `)),t==null?e.removeAttribute(`class`):n?e.setAttribute(`class`,t):e.className=t}var Ro=Symbol(`_vod`),zo=Symbol(`_vsh`),Bo={name:`show`,beforeMount(e,{value:t},{transition:n}){e[Ro]=e.style.display===`none`?``:e.style.display,n&&t?n.beforeEnter(e):Vo(e,t)},mounted(e,{value:t},{transition:n}){n&&t&&n.enter(e)},updated(e,{value:t,oldValue:n},{transition:r}){!t!=!n&&(r?t?(r.beforeEnter(e),Vo(e,!0),r.enter(e)):r.leave(e,()=>{Vo(e,!1)}):Vo(e,t))},beforeUnmount(e,{value:t}){Vo(e,t)}};function Vo(e,t){e.style.display=t?e[Ro]:`none`,e[zo]=!t}var Ho=Symbol(``),Uo=/(?:^|;)\s*display\s*:/;function Wo(e,t,n){let r=e.style,i=v(n),a=!1;if(n&&!i){if(t){if(v(t))for(let e of t.split(`;`)){let t=e.slice(0,e.indexOf(`:`)).trim();n[t]??Ko(r,t,``)}else for(let e in t)n[e]??Ko(r,e,``)}for(let i in n){i===`display`&&(a=!0);let o=n[i];o==null?Ko(r,i,``):Xo(e,i,!v(t)&&t?t[i]:void 0,o)||Ko(r,i,o)}}else if(i){if(t!==n){let e=r[Ho];e&&(n+=`;`+e),r.cssText=n,a=Uo.test(n)}}else t&&e.removeAttribute(`style`);Ro in e&&(i&&t===n||(e[Ro]=a?r.display:``),e[zo]&&(r.display=`none`))}var Go=/\s*!important$/;function Ko(e,t,n){if(p(n))n.forEach(n=>Ko(e,t,n));else if(n??(n=``),t.startsWith(`--`))Go.test(n)?e.setProperty(t,n.replace(Go,``),`important`):e.setProperty(t,n);else{let r=Yo(e,t);Go.test(n)?e.setProperty(ae(r),n.replace(Go,``),`important`):e[r]=n}}var qo=[`Webkit`,`Moz`,`ms`],Jo={};function Yo(e,t){let n=Jo[t];if(n)return n;let r=D(t);if(r!==`filter`&&r in e)return Jo[t]=r;r=oe(r);for(let n=0;n<qo.length;n++){let i=qo[n]+r;if(i in e)return Jo[t]=i}return t}function Xo(e,t,n,r){return e.tagName===`TEXTAREA`&&(t===`width`||t===`height`)&&v(r)&&n===r}var Zo=`http://www.w3.org/1999/xlink`;function Qo(e,t,n,r,i,a=be(t)){r&&t.startsWith(`xlink:`)?n==null?e.removeAttributeNS(Zo,t.slice(6,t.length)):e.setAttributeNS(Zo,t,n):n==null||a&&!xe(n)?e.removeAttribute(t):e.setAttribute(t,a?``:y(n)?String(n):n)}function $o(e,t,n,r,i){if(t===`innerHTML`||t===`textContent`){n!=null&&(e[t]=t===`innerHTML`?uo(n):n);return}let a=e.tagName;if(t===`value`&&a!==`PROGRESS`&&!a.includes(`-`)){let r=a===`OPTION`?e.getAttribute(`value`)||``:e.value,i=n==null?e.type===`checkbox`?`on`:``:String(n);r===i&&`_value`in e||(e.value=i),n??e.removeAttribute(t),e._value=n;return}let o=!1;if(n===``||n==null){let r=typeof e[t];r===`boolean`?n=xe(n):n==null&&r===`string`?(n=``,o=!0):r===`number`&&(n=0,o=!0)}try{e[t]=n}catch{}o&&e.removeAttribute(i||t)}function es(e,t,n,r){e.addEventListener(t,n,r)}function ts(e,t,n,r){e.removeEventListener(t,n,r)}var ns=Symbol(`_vei`);function rs(e,t,n,r,i=null){let a=e[ns]||(e[ns]={}),o=a[t];if(r&&o)o.value=r;else{let[n,s]=os(t);r?es(e,n,a[t]=us(r,i),s):o&&(ts(e,n,o,s),a[t]=void 0)}}var is=/(Once|Passive|Capture)$/,as=/^on:?(?:Once|Passive|Capture)$/;function os(e){let t,n;for(;(n=e.match(is))&&!as.test(e);)t||(t={}),e=e.slice(0,e.length-n[1].length),t[n[1].toLowerCase()]=!0;return[e[2]===`:`?e.slice(3):ae(e.slice(2)),t]}var ss=0,cs=Promise.resolve(),ls=()=>ss||(cs.then(()=>ss=0),ss=Date.now());function us(e,t){let n=e=>{if(!e._vts)e._vts=Date.now();else if(e._vts<=n.attached)return;let r=n.value;if(p(r)){let n=e.stopImmediatePropagation;e.stopImmediatePropagation=()=>{n.call(e),e._stopped=!0};let i=r.slice(),a=[e];for(let n=0;n<i.length&&!e._stopped;n++){let e=i[n];e&&gn(e,t,5,a)}}else gn(r,t,5,[e])};return n.value=e,n.attached=ls(),n}var ds=e=>e.charCodeAt(0)===111&&e.charCodeAt(1)===110&&e.charCodeAt(2)>96&&e.charCodeAt(2)<123,fs=(e,t,n,r,i,a)=>{let o=i===`svg`;t===`class`?Lo(e,r,o):t===`style`?Wo(e,n,r):s(t)?c(t)||rs(e,t,n,r,a):(t[0]===`.`?(t=t.slice(1),1):t[0]===`^`?(t=t.slice(1),0):ps(e,t,r,o))?($o(e,t,r),e.tagName.includes(`-`)||t!==`value`&&t!==`checked`&&t!==`selected`||Qo(e,t,r,o,a,t!==`value`)):e._isVueCE&&(ms(e,t)||e._def.__asyncLoader&&(/[A-Z]/.test(t)||!v(r)))?$o(e,D(t),r,a,t):(t===`true-value`?e._trueValue=r:t===`false-value`&&(e._falseValue=r),Qo(e,t,r,o))};function ps(e,t,n,r){if(r)return!!(t===`innerHTML`||t===`textContent`||t in e&&ds(t)&&_(n));if(t===`spellcheck`||t===`draggable`||t===`translate`||t===`autocorrect`||t===`sandbox`&&e.tagName===`IFRAME`||t===`form`||t===`list`&&e.tagName===`INPUT`||t===`type`&&e.tagName===`TEXTAREA`)return!1;if(t===`width`||t===`height`){let t=e.tagName;if(t===`IMG`||t===`VIDEO`||t===`CANVAS`||t===`SOURCE`)return!1}return ds(t)&&v(n)?!1:t in e}function ms(e,t){let n=e._def.props;if(!n)return!1;let r=D(t);return Array.isArray(n)?n.some(e=>D(e)===r):Object.keys(n).some(e=>D(e)===r)}var hs=e=>{let t=e.props[`onUpdate:modelValue`]||!1;return p(t)?e=>ce(t,e):t};function gs(e){e.target.composing=!0}function _s(e){let t=e.target;t.composing&&(t.composing=!1,t.dispatchEvent(new Event(`input`)))}var Q=Symbol(`_assign`),vs=Symbol(`_initialValue`);function ys(e,t,n){return t&&(e=e.trim()),n&&(e=ue(e)),e}var bs={created(e,{modifiers:{lazy:t,trim:n,number:r}},i){e.parentNode&&(e.type===`text`?e[vs]=e.defaultValue.replace(/[\r\n]/g,``):e.type===`textarea`&&(e[vs]=e.defaultValue.replace(/\r\n?/g,`
`))),e[Q]=hs(i);let a=r||i.props&&i.props.type===`number`;es(e,t?`change`:`input`,t=>{t.target.composing||e[Q](ys(e.value,n,a))}),(n||a)&&es(e,`change`,()=>{e.value=ys(e.value,n,a)}),t||(es(e,`compositionstart`,gs),es(e,`compositionend`,_s),es(e,`change`,_s))},mounted(e,{value:t,modifiers:{trim:n,number:r}}){let i=t??``,a=e[vs];delete e[vs],a!==void 0&&(e.type===`text`||e.type===`textarea`)&&e.value!==a?e[Q](ys(e.value,n,r)):e.value=i},beforeUpdate(e,{value:t,oldValue:n,modifiers:{lazy:r,trim:i,number:a}},o){if(e[Q]=hs(o),e.composing)return;let s=(a||e.type===`number`)&&!/^0\d/.test(e.value)?ue(e.value):e.value,c=t??``;if(s===c)return;let l=e.getRootNode();(l instanceof Document||l instanceof ShadowRoot)&&l.activeElement===e&&e.type!==`range`&&(r&&t===n||i&&e.value.trim()===c)||(e.value=c)}},xs={deep:!0,created(e,t,n){e[Q]=hs(n),es(e,`change`,()=>{let t=e._modelValue,n=Ds(e),r=e.checked,i=e[Q];if(p(t)){let e=De(t,n),a=e!==-1;if(r&&!a)i(t.concat(n));else if(!r&&a){let n=[...t];n.splice(e,1),i(n)}}else if(h(t)){let e=new Set(t);r?e.add(n):e.delete(n),i(e)}else i(Os(e,r))})},mounted:Ss,beforeUpdate(e,t,n){e[Q]=hs(n),Ss(e,t,n)}};function Ss(e,{value:t,oldValue:n},r){e._modelValue=t;let i;if(p(t))i=De(t,r.props.value)>-1;else if(h(t))i=t.has(r.props.value);else{if(t===n)return;i=Ee(t,Os(e,!0))}e.checked!==i&&(e.checked=i)}var Cs={created(e,{value:t},n){e.checked=Ee(t,n.props.value),e[Q]=hs(n),es(e,`change`,()=>{e[Q](Ds(e))})},beforeUpdate(e,{value:t,oldValue:n},r){e[Q]=hs(r),t!==n&&(e.checked=Ee(t,r.props.value))}},ws={deep:!0,created(e,{value:t,modifiers:{number:n}},r){e._modelValue=t,es(e,`change`,()=>{let t=Array.prototype.filter.call(e.options,e=>e.selected).map(e=>n?ue(Ds(e)):Ds(e)),r=e.multiple,i=r?h(e._modelValue)?new Set(t):t:t[0],a=e._pendingValue=[r,r?p(i)?t.slice():t:i];try{e[Q](i)}finally{Tn(()=>{e._pendingValue===a&&(e._pendingValue=void 0)})}}),e[Q]=hs(r)},mounted(e,{value:t,modifiers:{number:n}}){Es(e,t,n)},beforeUpdate(e,{value:t},n){e._modelValue=t,e[Q]=hs(n)},updated(e,{value:t,modifiers:{number:n}}){let r=e._pendingValue;e._pendingValue=void 0,r&&r[0]===e.multiple&&Ts(t,r[1],r[0])||Es(e,t,n)}};function Ts(e,t,n){if(!n||p(e))return Ee(e,t);if(h(e)){if(e.size!==t.length)return!1;for(let n of t)if(!e.has(n))return!1;return!0}return!1}function Es(e,t,n=!1){let r=e.multiple,i=p(t);if(!r||i||h(t)){for(let a=0,o=e.options.length;a<o;a++){let o=e.options[a],s=Ds(o);if(r){if(i){let e=typeof s;o.selected=e===`string`||e===`number`?t.some(e=>String(e)===String(s)):De(t,s)>-1}else o.selected=t.has(s)||n&&typeof s==`string`&&t.has(ue(s))}else if(Ee(Ds(o),t)){e.selectedIndex!==a&&(e.selectedIndex=a);return}}!r&&e.selectedIndex!==-1&&(e.selectedIndex=-1)}}function Ds(e){return`_value`in e?e._value:e.value}function Os(e,t){let n=t?`_trueValue`:`_falseValue`;return n in e?e[n]:t}var ks=[`ctrl`,`shift`,`alt`,`meta`],As={stop:e=>e.stopPropagation(),prevent:e=>e.preventDefault(),self:e=>e.target!==e.currentTarget,ctrl:e=>!e.ctrlKey,shift:e=>!e.shiftKey,alt:e=>!e.altKey,meta:e=>!e.metaKey,left:e=>`button`in e&&e.button!==0,middle:e=>`button`in e&&e.button!==1,right:e=>`button`in e&&e.button!==2,exact:(e,t)=>ks.some(n=>e[`${n}Key`]&&!t.includes(n))},js=(e,t)=>{if(!e)return e;let n=e._withMods||(e._withMods={}),r=t.join(`.`);return n[r]||(n[r]=((n,...r)=>{for(let e=0;e<t.length;e++){let r=As[t[e]];if(r&&r(n,t))return}return e(n,...r)}))},Ms={esc:`escape`,space:` `,up:`arrow-up`,left:`arrow-left`,right:`arrow-right`,down:`arrow-down`,delete:`backspace`},Ns=(e,t)=>{let n=e._withKeys||(e._withKeys={}),r=t.join(`.`),i=n[r];if(i)return i;let a=t.some(e=>e===`left`||e===`right`);return n[r]=(n=>{if(!(`key`in n))return a?e(n):void 0;let r=ae(n.key);if(t.some(e=>e===r||Ms[e]===r))return e(n)})},Ps=l({patchProp:fs},go),Fs;function Is(){return Fs||(Fs=ra(Ps))}var Ls=((...e)=>{let t=Is().createApp(...e),{mount:n}=t;return t.mount=e=>{let r=zs(e);if(!r)return;let i=t._component;_(i)||i.render||i.template||(i.template=r.innerHTML),r.nodeType===1&&(r.textContent=``);let a=n(r,!1,Rs(r));return r instanceof Element&&(r.removeAttribute(`v-cloak`),r.setAttribute(`data-v-app`,``)),a},t});function Rs(e){if(e instanceof SVGElement)return`svg`;if(typeof MathMLElement==`function`&&e instanceof MathMLElement)return`mathml`}function zs(e){return v(e)?document.querySelector(e):e}var Bs=(e,t)=>{let n=e.__vccOpts||e;for(let[e,r]of t)n[e]=r;return n},Vs={name:`Icons`,data:function(){return{id:null,colors:{dark:`#000`,neutral:`#00a`,wrong:`#900`,correct:`#090`,partial:`#fb0`,warn:`#900`,subdued:`#757575`}}},props:[`name`,`size`,`color`,`alt`],computed:{alttext(){return this.alt||this.alt===``?this.alt===``?``:this.$t(this.alt):this.$t(`icons-`+this.name)},stroke(){return this.color?this.colors.hasOwnProperty(this.color)?this.colors[this.color]:this.color:this.colors.dark},iconwidth(){switch(this.size){case`micro`:return 12;case`small`:return 16;case`medium`:return 20}return 16},strokewidth(){switch(this.size){case`micro`:return 2.5;case`small`:case`medium`:return 2}return 2}}},Hs=[`width`,`height`,`stroke`,`stroke-width`],Us=[`stroke`],Ws=[`stroke`],Gs={key:11,points:`20 6 9 17 4 12`},Ks={key:12,d:`M18 6 L6 18 M6 6 L18 18`},qs=[`stroke`],Js=[`fill`],Ys=[`fill`],Xs=[`stroke`],Zs={key:18,points:`15 18 9 12 15 6`},Qs={key:19,points:`9 18 15 12 9 6`},$s=[`fill`],ec={key:22,d:`M18 6 L6 18 M6 6 L18 18`},tc={key:24,d:`M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z`},nc=[`fill`],rc=[`fill`],ic=[`fill`],ac={key:0,class:`sronly`};function oc(e,t,n,r,i,a){return K(),q(`span`,null,[(K(),q(`svg`,{xmlns:`http://www.w3.org/2000/svg`,class:`svgicon`,role:`img`,"aria-hidden":`true`,viewBox:`0 0 24 24`,width:a.iconwidth,height:a.iconwidth,fill:`none`,stroke:a.stroke,"stroke-width":a.strokewidth,"stroke-linecap":`round`,"stroke-linejoin":`round`},[n.name==`retake`?(K(),q(U,{key:0},[t[0]||(t[0]=J(`polyline`,{points:`17 1 21 5 17 9`},null,-1)),t[1]||(t[1]=J(`path`,{d:`M3 11V9a4 4 0 0 1 4-4h14`},null,-1)),t[2]||(t[2]=J(`polyline`,{points:`7 23 3 19 7 15`},null,-1)),t[3]||(t[3]=J(`path`,{d:`M21 13v2a4 4 0 0 1-4 4H3`},null,-1))],64)):n.name==`calendar`?(K(),q(U,{key:1},[t[4]||(t[4]=J(`rect`,{x:`3`,y:`4`,width:`18`,height:`18`,rx:`2`,ry:`2`},null,-1)),t[5]||(t[5]=J(`line`,{x1:`16`,y1:`2`,x2:`16`,y2:`6`},null,-1)),t[6]||(t[6]=J(`line`,{x1:`8`,y1:`2`,x2:`8`,y2:`6`},null,-1)),t[7]||(t[7]=J(`line`,{x1:`3`,y1:`10`,x2:`21`,y2:`10`},null,-1))],64)):n.name==`retry`?(K(),q(U,{key:2},[t[8]||(t[8]=J(`polyline`,{points:`1 4 1 10 7 10`},null,-1)),t[9]||(t[9]=J(`path`,{d:`M3.51 15a9 9 0 1 0 2.13-9.36L1 10`},null,-1))],64)):n.name==`alert`?(K(),q(U,{key:3},[t[10]||(t[10]=J(`path`,{d:`M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z`},null,-1)),t[11]||(t[11]=J(`line`,{x1:`12`,y1:`9`,x2:`12`,y2:`13`},null,-1)),t[12]||(t[12]=J(`line`,{x1:`12`,y1:`17`,x2:`12`,y2:`17`},null,-1))],64)):n.name==`info`?(K(),q(U,{key:4},[t[13]||(t[13]=J(`circle`,{cx:`12`,cy:`12`,r:`10`},null,-1)),t[14]||(t[14]=J(`line`,{x1:`12`,y1:`16`,x2:`12`,y2:`12`},null,-1)),t[15]||(t[15]=J(`line`,{x1:`12`,y1:`8`,x2:`12`,y2:`8`},null,-1))],64)):n.name==`timer`?(K(),q(U,{key:5},[t[16]||(t[16]=J(`circle`,{cx:`12`,cy:`12`,r:`10`},null,-1)),t[17]||(t[17]=J(`polyline`,{points:`12 6 12 12 16 14`},null,-1))],64)):n.name==`lock`?(K(),q(U,{key:6},[t[18]||(t[18]=J(`rect`,{x:`3`,y:`11`,width:`18`,height:`11`,rx:`2`,ry:`2`},null,-1)),t[19]||(t[19]=J(`path`,{d:`M7 11V7a5 5 0 0 1 10 0v4`},null,-1))],64)):n.name==`square-check`?(K(),q(U,{key:7},[t[20]||(t[20]=J(`polyline`,{points:`9 11 12 14 22 4`},null,-1)),t[21]||(t[21]=J(`path`,{d:`M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11`},null,-1))],64)):n.name==`group`?(K(),q(U,{key:8},[t[22]||(t[22]=J(`path`,{d:`M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2`},null,-1)),t[23]||(t[23]=J(`circle`,{cx:`9`,cy:`7`,r:`4`},null,-1)),t[24]||(t[24]=J(`path`,{d:`M23 21v-2a4 4 0 0 0-3-3.87`},null,-1)),t[25]||(t[25]=J(`path`,{d:`M16 3.13a4 4 0 0 1 0 7.75`},null,-1))],64)):n.name==`incorrect`?(K(),q(`path`,{key:9,stroke:e.colors.wrong,d:`M18 6 L6 18 M6 6 L18 18`},null,8,Us)):n.name==`correct`?(K(),q(`polyline`,{key:10,stroke:e.colors.correct,points:`20 6 9 17 4 12`},null,8,Ws)):n.name==`tick`?(K(),q(`polyline`,Gs)):n.name==`cross`?(K(),q(`path`,Ks)):n.name==`partial`?(K(),q(`path`,{key:13,stroke:e.colors.partial,d:`M 5.3,10.6 9,14.2 18.5,4.6 21.4,7.4 9,19.8 2.7,13.5 z`},null,8,qs)):n.name==`dot`?(K(),q(`circle`,{key:14,cx:`12`,cy:`12`,r:`8`,fill:e.colors.neutral},null,8,Js)):n.name==`unattempted`?(K(),q(`circle`,{key:15,cx:`12`,cy:`12`,r:`8`,fill:e.colors.neutral},null,8,Ys)):n.name==`partattempted`?(K(),q(`circle`,{key:16,cx:`12`,cy:`12`,r:`8`,stroke:e.colors.neutral},null,8,Xs)):n.name==`print`?(K(),q(U,{key:17},[t[26]||(t[26]=J(`polyline`,{points:`6 9 6 2 18 2 18 9`},null,-1)),t[27]||(t[27]=J(`path`,{d:`M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2`},null,-1)),t[28]||(t[28]=J(`rect`,{x:`6`,y:`14`,width:`12`,height:`8`},null,-1))],64)):n.name==`left`?(K(),q(`polyline`,Zs)):n.name==`right`?(K(),q(`polyline`,Qs)):n.name==`downarrow`?(K(),q(`polygon`,{key:20,fill:e.colors.dark,"stroke-linecap":`square`,points:`6 6 18 6 12 14`},null,8,$s)):n.name==`file`?(K(),q(U,{key:21},[t[29]||(t[29]=Ma(`<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>`,5))],64)):n.name==`close`?(K(),q(`path`,ec)):n.name==`message`?(K(),q(U,{key:23},[t[30]||(t[30]=J(`path`,{d:`M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z`},null,-1)),t[31]||(t[31]=J(`polyline`,{points:`22,6 12,13 2,6`},null,-1))],64)):n.name==`forum`?(K(),q(`path`,tc)):n.name==`video`?(K(),q(U,{key:25},[t[32]||(t[32]=J(`rect`,{x:`1`,y:`4`,width:`22`,height:`16`,rx:`2`,ry:`2`},null,-1)),t[33]||(t[33]=J(`polygon`,{points:`9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02`},null,-1))],64)):n.name==`eqned`?(K(),q(U,{key:26},[t[34]||(t[34]=J(`polyline`,{points:`1 10 4 10 7 22 10 2 22 2`},null,-1)),t[35]||(t[35]=J(`rect`,{x:`14`,y:`7`,width:`6`,height:`12`,rx:`2`,ry:`2`},null,-1))],64)):n.name==`eqnedoff`?(K(),q(U,{key:27},[t[36]||(t[36]=J(`polyline`,{points:`1 10 4 10 7 22 10 2 22 2`},null,-1)),t[37]||(t[37]=J(`rect`,{x:`14`,y:`7`,width:`6`,height:`12`,rx:`2`,ry:`2`},null,-1)),t[38]||(t[38]=J(`polyline`,{points:`0 2 24 22`},null,-1))],64)):n.name==`more`?(K(),q(U,{key:28},[J(`circle`,{fill:a.stroke,cx:`12`,cy:`12`,r:`1`},null,8,nc),J(`circle`,{fill:a.stroke,cx:`4`,cy:`12`,r:`1`},null,8,rc),J(`circle`,{fill:a.stroke,cx:`20`,cy:`12`,r:`1`},null,8,ic)],64)):n.name==`clipboard`?(K(),q(U,{key:29},[t[39]||(t[39]=J(`path`,{d:`M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2`},null,-1)),t[40]||(t[40]=J(`rect`,{x:`8`,y:`2`,width:`8`,height:`4`,rx:`1`,ry:`1`},null,-1)),t[41]||(t[41]=J(`path`,{d:`M 9 12 h 6 M 9 16 h6`},null,-1))],64)):n.name==`extlink`?(K(),q(U,{key:30},[t[42]||(t[42]=J(`path`,{d:`M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6`},null,-1)),t[43]||(t[43]=J(`polyline`,{points:`15 3 21 3 21 9`},null,-1)),t[44]||(t[44]=J(`line`,{x1:`10`,y1:`14`,x2:`21`,y2:`3`},null,-1))],64)):n.name==`sidebar`?(K(),q(U,{key:31},[t[45]||(t[45]=J(`rect`,{x:`3`,y:`3`,width:`18`,height:`18`,rx:`2`,ry:`2`},null,-1)),t[46]||(t[46]=J(`line`,{x1:`15`,y1:`3`,x2:`15`,y2:`21`},null,-1))],64)):X(``,!0)],8,Hs)),a.alttext.length>0?(K(),q(`span`,ac,A(a.alttext),1)):X(``,!0)])}var sc=Bs(Vs,[[`render`,oc]]),cc={methods:{drillGoalLabel(e){if(!e)return``;let t=e.n;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-goal_time_maxcorrect`,{n:t});case`count_time`:return this.$t(`drill-goal_count_time`,{n:t});case`count_correct_time`:return this.$t(`drill-goal_count_correct_time`,{n:t});case`count_correct_attempts`:return this.$t(`drill-goal_count_correct_attempts`,{n:t});case`streak_time`:return this.$t(`drill-goal_streak_time`,{n:t});case`streak_attempts`:return this.$t(`drill-goal_streak_attempts`,{n:t});default:return``}},drillProgressLabel(e,t){if(!e)return``;let n=e.n;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-progress_time_maxcorrect`,{count:t});case`count_time`:return this.$t(`drill-progress_count_time`,{count:t,n});case`count_correct_time`:case`count_correct_attempts`:return this.$t(`drill-progress_count_correct`,{count:t,n});case`streak_time`:case`streak_attempts`:return this.$t(`drill-progress_streak`,{count:t,n});default:return``}},drillResultLabel(e){if(!e)return``;switch(e.style){case`time_maxcorrect`:return this.$t(`drill-result_time_maxcorrect`,{correct:e.correct,n:e.n});case`count_time`:return this.$t(`drill-result_count_time`,{n:e.n,time:e.time});case`count_correct_time`:return this.$t(`drill-result_count_correct_time`,{n:e.n,time:e.time});case`count_correct_attempts`:return this.$t(`drill-result_count_correct_attempts`,{n:e.n,attempts:e.attempts});case`streak_time`:return this.$t(`drill-result_streak_time`,{n:e.n,time:e.time});case`streak_attempts`:return this.$t(`drill-result_streak_attempts`,{n:e.n,attempts:e.attempts});default:return``}}}},lc={name:`PreviousAttempts`,props:[`part`,`submitby`],data:function(){return{expanded:!1}},computed:{penalties(){let e=this.submitby===`by_question`,t=this.part.penalties;for(let n in t)t[n].type===`regen`&&e&&(t[n].type=`trysimilar`);return t}}},uc={class:`listpane`};function dc(e,t,n,r,i,a){return K(),q(`ul`,uc,[(K(!0),q(U,null,ei(a.penalties,(t,n)=>(K(),q(`li`,{key:n},A(t.pct)+`% `+A(e.$t(`penalties-`+t.type)),1))),128))])}var fc=Bs(lc,[[`render`,dc]]),pc={name:`TooltipSpan`,props:[`tip`,`show`,`tabindex`,`tipid`],data:function(){return{open:!1,uid:`tooltip-`+Math.random().toString(36).substring(2,11)}},computed:{showDescribedBy(){return(this.tabindex===0||this.tabindex===`0`)&&this.tip!==``}},methods:{triggerOpen(e,t){this.tip!==void 0&&this.tip!==``&&(this.open=this.show===!1?!1:typeof t==`boolean`?t:!this.open,this.open&&this.$nextTick(()=>{this.$refs.pane.style.right=``;let e=this.$refs.pane.getBoundingClientRect(),t=document.documentElement.clientWidth;e.right>=t&&(this.$refs.pane.style.right=`12px`)}),e.type===`touchstart`&&this.open&&e.currentTarget.focus(),e.type===`touchstart`&&e.cancelable)}}},mc=[`aria-describedby`,`tabindex`],hc=[`id`];function gc(e,t,n,r,i,a){return K(),q(`span`,{onKeydown:t[0]||(t[0]=Ns(e=>a.triggerOpen(e,!1),[`esc`])),class:`dropdown-wrap`,onMouseover:t[1]||(t[1]=e=>a.triggerOpen(e,!0)),onMouseleave:t[2]||(t[2]=e=>a.triggerOpen(e,!1)),onTouchstart:t[3]||(t[3]=(...e)=>a.triggerOpen&&a.triggerOpen(...e)),onFocusin:t[4]||(t[4]=e=>a.triggerOpen(e,!0)),onFocusout:t[5]||(t[5]=e=>a.triggerOpen(e,!1)),"aria-describedby":a.showDescribedBy?e.uid:void 0,tabindex:n.tabindex?n.tabindex:void 0},[ti(e.$slots,`default`),Y(So,{name:`fade`,persisted:``},{default:Rn(()=>[zn(J(`div`,{class:`dropdown-pane tooltip-pane`,ref:`pane`,id:n.tipid?n.tipid:e.uid,role:`tooltip`},A(n.tip),9,hc),[[Bo,e.open]])]),_:1})],40,mc)}var _c=Bs(pc,[[`render`,gc]]),vc={props:{qn:Number,seed:[Number,String],parts:Array,gradebook:Object,blocked:Boolean,unsavedGrades:Boolean},emits:[`applied`,`applying`],data(){return{selected:this.parts[0].part,loading:``,suggestion:null,points:``,feedback:``,error:``}},computed:{approval(){return this.gradebook?this.suggestion?.token:this.suggestion?.approval},canApply(){return!!this.approval&&Number.isFinite(this.points)&&this.points>=0&&this.points<=this.suggestion.maxPoints&&this.feedback.trim()!==``}},watch:{selected(){this.suggestion=null,this.error=``}},methods:{async request(e,t){let n=this.gradebook||window.stemStudioGradePreview,r=this.gradebook?`${n.url}&action=${t}`:n.url,i={"X-STEM-STUDIO":n.token,"Content-Type":`application/json`};window.CSRFP?._getAuthKey&&(i[`csrfp-token`]=window.CSRFP._getAuthKey());let a=await fetch(r,{method:`POST`,headers:i,body:JSON.stringify(e)}),o=await a.json();if(!a.ok||o.error)throw Error(o.error||`The grading preview is temporarily unavailable.`);return o},async requestPreview(){this.loading=`suggest`,this.suggestion=null,this.error=``;try{let{part:e,tries:t,responseHash:n}=this.parts.find(e=>e.part===this.selected),r=this.gradebook?{uid:this.gradebook.uid,responseHash:n}:{seed:this.seed,tries:t},i=await this.request({question:this.qn,part:e,...r},`suggest`);if(!i.suggestion)throw Error(`The grading preview is temporarily unavailable.`);this.suggestion=i.suggestion,this.points=this.suggestion.points,this.feedback=this.suggestion.feedback}catch(e){this.error=e instanceof SyntaxError?`The grading preview is temporarily unavailable.`:e.message}finally{this.loading=``}},async applyGrade(){if(this.loading||this.blocked||this.unsavedGrades||!this.canApply)return;this.loading=`apply`,this.error=``,this.$emit(`applying`,!0);let e=this.gradebook?`The grade could not be applied.`:`The preview grade could not be applied.`;try{let t=this.gradebook?{token:this.approval}:{action:`apply`,approval:this.approval};if(!(await this.request({...t,points:this.points,feedback:this.feedback},`applyGrade`)).applied)throw Error(e);this.suggestion=null}catch(t){this.error=t instanceof SyntaxError?e:t.message;return}finally{this.loading=``,this.$emit(`applying`,!1)}this.$emit(`applied`,this.seed)}}},yc={class:`stem-grade-preview`},bc={key:0},xc={key:1},Sc=[`disabled`],Cc=[`value`],wc=[`disabled`],Tc={role:`status`},Ec={key:0},Dc={key:0},Oc={key:1},kc={key:2,class:`preview-grade-edits`},Ac=[`max`,`disabled`],jc=[`disabled`],Mc={key:0},Nc=[`disabled`];function Pc(e,t,n,r,i,a){return K(),q(`details`,yc,[J(`summary`,null,A(n.gradebook?`AI grading`:`AI grading preview`),1),n.gradebook?(K(),q(`p`,bc,`Requesting a suggestion sends the written response and rubric to the configured AI model.`)):X(``,!0),n.parts.length>1?(K(),q(`label`,xc,[t[5]||(t[5]=ja(` Part `,-1)),zn(J(`select`,{"onUpdate:modelValue":t[0]||(t[0]=e=>i.selected=e),disabled:!!i.loading},[(K(!0),q(U,null,ei(n.parts,e=>(K(),q(`option`,{key:e.part,value:e.part},A(e.part+1),9,Cc))),128))],8,Sc),[[ws,i.selected,void 0,{number:!0}]])])):X(``,!0),J(`button`,{type:`button`,disabled:!!i.loading,onClick:t[1]||(t[1]=(...e)=>a.requestPreview&&a.requestPreview(...e))},A(i.loading===`suggest`?`Getting suggestion…`:n.gradebook?`Suggest grade`:`Preview AI grade`),9,wc),J(`div`,Tc,[i.error?(K(),q(`p`,Ec,A(i.error),1)):X(``,!0),i.suggestion?(K(),q(U,{key:1},[J(`p`,null,[J(`strong`,null,A(n.gradebook?`Suggested score`:`Suggested preview score`),1),ja(` `+A(i.suggestion.points)+` of `+A(i.suggestion.maxPoints)+` points`,1)]),i.suggestion.rubricSource?(K(),q(`p`,Dc,A(i.suggestion.rubricSource),1)):X(``,!0),J(`ul`,null,[(K(!0),q(U,null,ei(i.suggestion.criteria,(e,t)=>(K(),q(`li`,{key:t},[J(`strong`,null,A(e.criterion)+` (`+A(e.score)+`/`+A(e.max)+`)`,1),ja(` `+A(e.evidence),1)]))),128))]),a.approval?X(``,!0):(K(),q(`p`,Oc,A(i.suggestion.feedback),1))],64)):X(``,!0)]),a.approval?(K(),q(`div`,kc,[J(`label`,null,[ja(` Awarded points (maximum `+A(i.suggestion.maxPoints)+`) `,1),zn(J(`input`,{"onUpdate:modelValue":t[2]||(t[2]=e=>i.points=e),type:`number`,min:`0`,max:i.suggestion.maxPoints,step:`any`,disabled:!!i.loading,required:``},null,8,Ac),[[bs,i.points,void 0,{number:!0}]])]),J(`label`,null,[t[6]||(t[6]=ja(` Feedback `,-1)),zn(J(`textarea`,{"onUpdate:modelValue":t[3]||(t[3]=e=>i.feedback=e),rows:`3`,maxlength:`2000`,disabled:!!i.loading,required:``},null,8,jc),[[bs,i.feedback]])]),n.unsavedGrades?(K(),q(`p`,Mc,`Save your other gradebook changes before applying this score.`)):X(``,!0),J(`button`,{type:`button`,disabled:!!i.loading||n.blocked||n.unsavedGrades||!a.canApply,onClick:t[4]||(t[4]=(...e)=>a.applyGrade&&a.applyGrade(...e))},A(i.loading===`apply`?`Applying…`:n.gradebook?`Apply to gradebook`:`Apply to preview`),9,Nc)])):X(``,!0)])}var Fc=Bs(vc,[[`render`,Pc],[`__scopeId`,`data-v-829523d9`]]);function Ic(e){let t=e.getElementsByTagName(`iframe`);for(let e of t)e.src&&e.src.match(/enablejsapi/)?e.contentWindow.postMessage(`{"event":"command","func":"pauseVideo"}`,`*`):e.src&&e.src.match(/(youtu|vimeo|screencast)/)&&(e.src=e.src)}var Lc={name:`SummaryCategories`,props:[`data`],computed:{catScores(){let e=this.data,t=[];for(let n in e){if(!e[n].hasOwnProperty(`category`)||e[n].category===``)continue;let r=!1;for(let i=0;i<t.length;i++)if(t[i].name===e[n].category){t[i].tot+=e[n].score,t[i].poss+=e[n].points_possible,r=!0;break}r||t.push({name:e[n].category,tot:e[n].score,poss:e[n].points_possible})}return t.sort(function(e,t){return e.name<t.name}),t}}},Rc={class:`scorelist`};function zc(e,t,n,r,i,a){return K(),q(`table`,Rc,[t[0]||(t[0]=J(`caption`,{class:`sr-only`},`Category Scores`,-1)),J(`thead`,null,[J(`tr`,null,[J(`th`,null,A(e.$t(`catlist-category`)),1),J(`th`,null,A(e.$t(`catlist-score`)),1)])]),J(`tbody`,null,[(K(!0),q(U,null,ei(a.catScores,(t,n)=>(K(),q(`tr`,{key:n},[J(`td`,null,A(t.name),1),J(`td`,null,A(e.$score(t.tot,t.poss)),1)]))),128))])])}var Bc=Bs(Lc,[[`render`,zc]]),Vc={name:`MenuButton`,props:[`options`,`selected`,`id`,`header`,`nobutton`,`noarrow`,`position`,`searchby`],components:{Icons:sc,TooltipSpan:_c},data:function(){return{open:!1,curSelected:0,keybuffer:``,closetimer:null}},computed:{hasButton(){return!!this.$slots.button},hasSlot(){return!!this.$slots.default},filteredOptions(){let e={};for(let t in this.options)this.options[t]!==null&&(e[t]=this.options[t]);return e}},methods:{getLinkProps(e,t){return e.internallink?{is:`router-link`,to:e.internallink}:e.link?{is:`a`,href:e.link,target:e.target||`_blank`}:{is:`span`}},linkClick(e,t){t.disabled?e.preventDefault():(t.link&&t.popup&&(e.preventDefault(),window.GB_show(t.label,t.link,t?.popupwidth??400,t?.popupheight??400,!1),this.toggleOpen(!1,!0)),t.onclick&&(e.preventDefault(),t.onclick(),this.toggleOpen(!1,!0)))},toggleOpen(e,t){this.open=typeof e==`boolean`?e:!this.open,this.open?(this.curSelected=this.selected?this.selected:0,this.$nextTick(this.fitMenuInViewport),this.$nextTick(this.scrollToCurrent),this.$nextTick(()=>{document.getElementById(this.id+`_`+this.curSelected).focus()})):t||this.$nextTick(()=>{document.getElementById(this.id).focus()})},fitMenuInViewport(){let e=document.getElementById(this.id+`_wrap`);e.style.left=``,e.style.right=``;let t=e.getBoundingClientRect(),n=e.clientHeight,r=t.top,i=window.innerHeight;r+n>i-30?e.style.height=i-r-30+`px`:e.style.height=`auto`;let a=Math.max(0,document.documentElement.clientWidth-t.width),o=Math.min(8,a/2),s=Math.max(o,Math.min(t.left,a-o));s!==t.left&&(e.style.left=s-this.$el.getBoundingClientRect().left-this.$el.clientLeft+`px`,e.style.right=`auto`)},scrollToCurrent(){let e=document.getElementById(this.id+`_`+this.curSelected),t=e.offsetTop,n=e.clientHeight,r=document.getElementById(this.id+`_wrap`);r.scrollTop=t-(r.clientHeight/2-n/2)},handleUpDown(e){this.open?this.curSelected=(this.curSelected+e+this.options.length)%this.options.length:(this.toggleOpen(),e===1?this.curSelected=0:e===-1&&(this.curSelected=this.options.length-1)),this.$nextTick(()=>{document.getElementById(this.id+`_`+this.curSelected).focus()})},processKeyBuffer(e){if(this.keybuffer!==``){let e=RegExp(`^`+this.keybuffer,`i`);for(let t in this.options)if(this.options[t][this.searchby].toString().match(e)){this.curSelected=t,this.$nextTick(this.scrollToCurrent);break}}e&&(this.keybuffer=``)},handleKeys(e){if(this.open){let t=e.key.toLowerCase();t===`home`?this.curSelected=0:t===`end`?this.curSelected=this.options.length-1:this.searchby&&this.options[Object.keys(this.options)[0]].hasOwnProperty(this.searchby)&&(t>=`0`&&t<=`9`||t>=`a`&&t<=`z`)&&(this.keybuffer+=t,this.processKeyBuffer(!1),setTimeout(()=>this.processKeyBuffer(!0),300))}},handleBlur(){this.closetimer=setTimeout(()=>{this.open=!1},50)},handleFocus(){clearTimeout(this.closetimer)}}},Hc=[`id`,`tabindex`,`aria-controls`,`aria-expanded`,`aria-describedby`],Uc=[`aria-labelledby`,`aria-activedescendant`,`id`],Wc={key:0,class:`menubutton-header`};function Gc(e,t,n,r,i,a){let o=Yr(`icons`),s=Yr(`tooltip-span`),c=Yr(`router-link`);return K(),q(`div`,{class:`menubutton`,onKeyup:t[2]||(t[2]=Ns(e=>a.toggleOpen(!1),[`esc`])),onKeydown:[t[3]||(t[3]=Ns(js(e=>a.handleUpDown(-1),[`prevent`]),[`up`])),t[4]||(t[4]=Ns(js(e=>a.handleUpDown(1),[`prevent`]),[`down`])),t[5]||(t[5]=(...e)=>a.handleKeys&&a.handleKeys(...e))],onFocusin:t[6]||(t[6]=(...e)=>a.handleFocus&&a.handleFocus(...e)),onFocusout:t[7]||(t[7]=(...e)=>a.handleBlur&&a.handleBlur(...e))},[Y(s,{show:!e.open,tip:n.header,tipid:`mbtip`+n.id},{default:Rn(()=>[J(`button`,{id:n.id,ref:`button`,tabindex:e.open?-1:0,class:k({nobutton:!!n.nobutton,"flex-nowrap-center":!0}),"aria-haspopup":`true`,"aria-controls":n.id+`_wrap`,"aria-expanded":e.open?`true`:`false`,"aria-describedby":n.header===``?void 0:`mbtip`+n.id,onClick:t[0]||(t[0]=(...e)=>a.toggleOpen&&a.toggleOpen(...e)),onKeydown:t[1]||(t[1]=Ns(js((...e)=>a.toggleOpen&&a.toggleOpen(...e),[`prevent`]),[`space`]))},[a.hasButton?X(``,!0):ti(e.$slots,`default`,{option:n.options[n.selected],selected:!0},void 0,void 0,0),a.hasButton?ti(e.$slots,`button`,{},void 0,void 0,1):X(``,!0),n.noarrow?X(``,!0):(K(),Ca(o,{key:2,class:`mb_downarrow`,name:`downarrow`,size:`micro`}))],42,Hc)]),_:3},8,[`show`,`tip`,`tipid`]),Y(So,{name:`fade`},{default:Rn(()=>[e.open?(K(),q(`ul`,{key:0,role:`menu`,"aria-labelledby":n.id,"aria-activedescendant":n.id+`_`+e.curSelected,id:n.id+`_wrap`,tabindex:`-1`,class:k({"menubutton-right":n.position==`right`})},[n.header?(K(),q(`li`,Wc,A(n.header),1)):X(``,!0),(K(!0),q(U,null,ei(a.filteredOptions,(t,r)=>(K(),q(`li`,{key:r,class:k({listsubitem:t.subitem})},[t.internallink?(K(),Ca(c,{key:0,to:t.internallink,onClick:a.toggleOpen,onMouseover:t=>e.curSelected=r,id:n.id+`_`+r,class:k({"menubutton-focus":r==e.curSelected}),role:`menuitem`,tabindex:`-1`},{default:Rn(()=>[a.hasSlot?ti(e.$slots,`default`,{option:t,selected:!1},void 0,void 0,0):(K(),q(U,{key:1},[ja(A(t.label),1)],64))]),_:2},1032,[`to`,`onClick`,`onMouseover`,`id`,`class`])):(K(),Ca(Zr(a.getLinkProps(t,r).is),Ia({key:1,ref_for:!0},a.getLinkProps(t,r),{onClick:e=>a.linkClick(e,t),onKeydown:Ns(e=>a.linkClick(e,t),[`enter`]),onMouseover:t=>e.curSelected=r,id:n.id+`_`+r,class:{"menubutton-focus":r==e.curSelected},role:t.onclick?`menuitem button`:`menuitem`,"aria-disabled":t.disabled?`true`:null,tabindex:`-1`}),{default:Rn(()=>[a.hasSlot?ti(e.$slots,`default`,{option:t,selected:!1},void 0,void 0,0):(K(),q(U,{key:1},[ja(A(t.label),1)],64))]),_:2},1040,[`onClick`,`onKeydown`,`onMouseover`,`id`,`class`,`role`,`aria-disabled`]))],2))),128))],10,Uc)):X(``,!0)]),_:3})],32)}var Kc=Bs(Vc,[[`render`,Gc]]),qc={name:`InterQuestionText`,props:[`textobj`,`active`],components:{},data:function(){return{expanded:!0,rendered:!1}},methods:{renderMath(){this.rendered=!0,this.$nextTick(()=>{setTimeout(window.drawPics,100),window.initlinkmarkup(this.$refs.main),window.initSageCell(this.$refs.main),window.rendermathnode(this.$refs.main)})}},updated(){this.active&&this.expanded&&!this.rendered&&this.renderMath()},mounted(){this.active&&this.expanded&&this.renderMath()},watch:{active:function(e,t){this.active&&this.expanded&&!this.rendered&&this.renderMath(),e===!1&&Ic(this.$refs.main)}}},Jc=[`innerHTML`];function Yc(e,t,n,r,i,a){return e.rendered?zn((K(),q(`div`,{key:0,innerHTML:n.textobj.html,ref:`main`},null,8,Jc)),[[Bo,e.expanded]]):X(``,!0)}var Xc=Bs(qc,[[`render`,Yc]]),Zc=[`a[href]:not([tabindex^="-"]):not([inert])`,`area[href]:not([tabindex^="-"]):not([inert])`,`input:not([disabled]):not([inert])`,`select:not([disabled]):not([inert])`,`textarea:not([disabled]):not([inert])`,`button:not([disabled]):not([inert])`,`iframe:not([tabindex^="-"]):not([inert])`,`audio:not([tabindex^="-"]):not([inert])`,`video:not([tabindex^="-"]):not([inert])`,`[contenteditable]:not([tabindex^="-"]):not([inert])`,`[tabindex]:not([tabindex^="-"]):not([inert])`],Qc=9,$c;function el(e,t){this._show=this.show.bind(this),this._hide=this.hide.bind(this),this._maintainFocus=this._maintainFocus.bind(this),this._bindKeypress=this._bindKeypress.bind(this),this.container=e,this.dialog=e.querySelector(`dialog, [role="dialog"], [role="alertdialog"]`),this.role=this.dialog.getAttribute(`role`)||`dialog`,this.useDialog=`show`in document.createElement(`dialog`)&&this.dialog.nodeName===`DIALOG`,this._listeners={},this.create(t)}el.prototype.create=function(e){return this._targets=this._targets||rl(e)||sl(this.container),this.shown=this.dialog.hasAttribute(`open`),this.dialog.setAttribute(`role`,this.role),this.useDialog?this.container.setAttribute(`data-a11y-dialog-native`,``):this.shown?this.container.removeAttribute(`aria-hidden`):this.container.setAttribute(`aria-hidden`,!0),this._fire(`create`),this},el.prototype.show=function(e){return this.shown||(this.shown=!0,$c=document.activeElement,this.useDialog?this.dialog.showModal(e instanceof Event?void 0:e):(this.dialog.setAttribute(`open`,``),this.container.removeAttribute(`aria-hidden`),this._targets.forEach(function(e){e.setAttribute(`aria-hidden`,`true`)})),il(this.dialog),document.body.addEventListener(`focus`,this._maintainFocus,!0),document.addEventListener(`keydown`,this._bindKeypress),this._fire(`show`,e)),this},el.prototype.hide=function(e){return this.shown&&(this.shown=!1,this.useDialog?this.dialog.close(e instanceof Event?void 0:e):(this.dialog.removeAttribute(`open`),this.container.setAttribute(`aria-hidden`,`true`),this._targets.forEach(function(e){e.removeAttribute(`aria-hidden`)})),$c&&$c.focus(),document.body.removeEventListener(`focus`,this._maintainFocus,!0),document.removeEventListener(`keydown`,this._bindKeypress),this._fire(`hide`,e)),this},el.prototype.destroy=function(){return this.hide(),this._fire(`destroy`),this._listeners={},this},el.prototype.on=function(e,t){return this._listeners[e]===void 0&&(this._listeners[e]=[]),this._listeners[e].push(t),this},el.prototype.off=function(e,t){var n=this._listeners[e].indexOf(t);return n>-1&&this._listeners[e].splice(n,1),this},el.prototype._fire=function(e,t){(this._listeners[e]||[]).forEach(function(e){e(this.container,t)}.bind(this))},el.prototype._bindKeypress=function(e){this.shown&&e.which===Qc&&ol(this.dialog,e)},el.prototype._maintainFocus=function(e){this.shown&&!this.container.contains(e.target)&&il(this.dialog)};function tl(e){return Array.prototype.slice.call(e)}function nl(e,t){return tl((t||document).querySelectorAll(e))}function rl(e){if(NodeList.prototype.isPrototypeOf(e))return tl(e);if(Element.prototype.isPrototypeOf(e))return[e];if(typeof e==`string`)return nl(e)}function il(e){var t=al(e),n=e.querySelector(`[autofocus]`)||t[0];n&&n.focus()}function al(e){return nl(Zc.join(`,`),e).filter(function(e){return!!(e.offsetWidth||e.offsetHeight||e.getClientRects().length)})}function ol(e,t){var n=al(e),r=n.indexOf(document.activeElement);t.shiftKey&&r===0?(n[n.length-1].focus(),t.preventDefault()):!t.shiftKey&&r===n.length-1&&(n[0].focus(),t.preventDefault())}function sl(e){var t=tl(e.parentNode.childNodes).filter(function(e){return e.nodeType===1});return t.splice(t.indexOf(e),1),t}var cl={name:`InterQuestionTextList`,props:[`qn`,`pos`,`active`,`textlist`,`lastq`],components:{InterQuestionText:Xc},computed:{texts(){return this.pos===`all`?this.allText:this.pos===`after`?this.postText:this.preText},allText(){let e=[];for(let t in this.textlist){let n=this.textlist[t];n.text!==``&&e.push({html:n.text,expanded:n.forntype===!0||this.qn===n.displayBefore})}return e},preText(){let e=[];for(let t in this.textlist){let n=this.textlist[t];(this.pos===`beforeexact`&&this.qn===n.displayBefore||this.pos!==`beforeexact`&&this.qn>=n.displayBefore&&this.qn<=n.displayUntil)&&n.text!==``&&e.push({html:n.text,expanded:n.forntype===!0||this.qn===n.displayBefore})}return e},postText(){let e=[];if(this.qn===this.lastq)for(let t in this.textlist){let n=this.textlist[t];this.qn<n.displayBefore&&n.text!==``&&e.push({html:n.text,expanded:n.forntype===1||this.qn===n.displayBefore})}return e}}},ll={key:0};function ul(e,t,n,r,i,a){let o=Yr(`inter-question-text`);return a.texts.length>0?(K(),q(`div`,ll,[(K(!0),q(U,null,ei(a.texts,(e,t)=>(K(),Ca(o,{textobj:e,key:t,active:n.active,class:`questionpane introtext`},null,8,[`textobj`,`active`]))),128))])):X(``,!0)}var dl=Bs(cl,[[`render`,ul]]),fl=`modulepreload`,pl=function(e,t){return new URL(e,t).href},ml={},hl={},gl=function(e){return e.pathname.endsWith(`.css`)},_l=function(e,t,n){if(t in e)return e[t];let r=n();if(!r){e[t]=void 0;return}let i=r.then(()=>{e[t]=void 0},n=>{throw delete e[t],n});return e[t]=i,i},vl=function(e,t,n){let r=Promise.resolve();if(t&&t.length>0){let e,i=document.querySelector(`meta[property=csp-nonce]`),a=i?.nonce||i?.getAttribute(`nonce`);function o(e){return Promise.all(e.map(e=>Promise.resolve(e).then(e=>({status:`fulfilled`,value:e}),e=>({status:`rejected`,reason:e}))))}function s(e){return import.meta.resolve?new URL(import.meta.resolve(e)):new URL(e,import.meta.url)}r=o(t.map(t=>{t=pl(t,n);let r=s(t),i=gl(r);return _l(ml,r.href,()=>{if(e===void 0){e={all:new Set,styles:new Set};let t=document.getElementsByTagName(`link`);for(let n=t.length-1;n>=0;n--){let r=t[n];e.all.add(r.href),r.rel===`stylesheet`&&e.styles.add(r.href)}}let t=i?e.styles:e.all,n=i?hl[r.href]:void 0;if(!n&&t.has(r.href))return;let o=document.createElement(`link`);if(o.rel=i?`stylesheet`:fl,i||(o.as=`script`),o.crossOrigin=``,o.href=r.href,a&&o.setAttribute(`nonce`,a),n&&delete hl[r.href],n?.isConnected?n.replaceWith(o):document.head.appendChild(o),i)return new Promise((e,t)=>{let n=i=>{o.removeEventListener(`load`,n),o.removeEventListener(`error`,n),i.type===`error`?(hl[r.href]=o,t(Error(`Unable to preload CSS for ${r}`))):e(i)};o.addEventListener(`load`,n),o.addEventListener(`error`,n)})})}).filter(e=>e!==void 0))}function i(e){let t=new Event(`vite:preloadError`,{cancelable:!0});if(t.payload=e,window.dispatchEvent(t),!t.defaultPrevented)throw e}return r.then(t=>{for(let e of t||[])e.status===`rejected`&&i(e.reason);return e().catch(i)})};function yl(e,t){let n=-1,r=e.interquestion_text,i=[];for(let e in t)if(t[e].hasOwnProperty(`text`)){let a=t[e].text;if(JSON.stringify(a)===JSON.stringify(n))for(let t=0;t<a.length;t++)i[i.length-1-t].displayUntil=e;else{for(let t=0;t<a.length;t++)i.push(Object.assign({orig:1e5},r[a[t]])),i[i.length-1].displayBefore=e,i[i.length-1].displayUntil=e;n=a.slice()}}else n=-1;for(let e in r)r[e].hasOwnProperty(`displayBefore`)&&i.push(Object.assign({orig:e},r[e])),r[e].hasOwnProperty(`atend`)&&(i.push(Object.assign({orig:e},r[e])),i[i.length-1].displayBefore=t.length,i[i.length-1].displayUntil=t.length);i.length>0&&(i.sort(function(e,t){return parseInt(e.displayBefore)===parseInt(t.displayBefore)?e.orig-t.orig:e.displayBefore-t.displayBefore}),e.interquestion_text=i)}function bl(e,t){e.interquestion_pages=[];let n=0;for(let t in e.interquestion_text)if(e.interquestion_text[t].displayBefore=parseInt(e.interquestion_text[t].displayBefore),e.interquestion_text[t].displayUntil=parseInt(e.interquestion_text[t].displayUntil),e.interquestion_text[t].forntype=parseInt(e.interquestion_text[t].forntype)>0,e.interquestion_text[t].ispage=parseInt(e.interquestion_text[t].ispage)>0,e.interquestion_text[t].ispage){if(e.interquestion_pages.length>0){let r=[];for(let i=n;i<e.interquestion_text[t].displayBefore;i++)r.push(i);n=e.interquestion_text[t].displayBefore,e.interquestion_pages[e.interquestion_pages.length-1][0].questions=r}e.interquestion_pages.push([e.interquestion_text[t]])}else e.interquestion_pages.length>0&&e.interquestion_pages[e.interquestion_pages.length-1].push(e.interquestion_text[t]);if(e.interquestion_pages.length>0&&t){let r=[];for(let e=n;e<t.length;e++)r.push(e);e.interquestion_pages[e.interquestion_pages.length-1][0].questions=r}else delete e.interquestion_pages}var xl={name:`ErrorDialog`,props:[`errormsg`,`lastpos`],data:function(){return{dialog:null}},components:{Icons:sc},computed:{isError(){return typeof this.errormsg==`string`},errorTitle(){return this.isError?this.$t(`error-error`):this.errormsg.title},errorMsg(){return this.isError?this.$t(`error-`+this.errormsg):this.errormsg.msg}},methods:{clearError(){this.errormsg===`no_session`&&window.location.reload(),this.$emit(`clearerror`)}},mounted(){let e=this.lastpos||null;window.$(document).on(`keyup.dialog`,e=>{e.key===`Escape`&&this.clearError()}),this.dialog=new el(this.$refs.wrap),this.dialog.show(),window.innerHeight>2e3&&e!==null&&(this.$refs.dialog.style.top=Math.max(20,e-this.$refs.dialog.offsetHeight)+`px`)},beforeUnmount(){window.$(document).off(`keyup.dialog`),this.dialog.destroy()}},Sl={class:`fullwrap`,ref:`wrap`},Cl={class:`pane-header flexrow`},wl={style:{"flex-grow":`1`},id:`error_hdr`},Tl=[`aria-label`],El={class:`pane-body`,id:`error_body`};function Dl(e,t,n,r,i,a){let o=Yr(`icons`);return K(),q(`div`,Sl,[J(`div`,{class:`dialog-overlay`,tabindex:`-1`,onClick:t[2]||(t[2]=(...e)=>a.clearError&&a.clearError(...e))},[J(`div`,{class:`dialog`,ref:`dialog`,role:`dialog`,"aria-modal":`true`,"aria-labelledby":`error_hdr`,"aria-describedby":`error_body`,tabindex:`-1`,onClick:t[1]||(t[1]=js(()=>{},[`stop`]))},[J(`div`,Cl,[J(`div`,wl,[Y(o,{name:`alert`}),ja(` `+A(a.errorTitle),1)]),J(`button`,{type:`button`,class:`plain slim`,"aria-label":e.$t(`close`),onClick:t[0]||(t[0]=(...e)=>a.clearError&&a.clearError(...e))},[Y(o,{name:`close`})],8,Tl)]),J(`div`,El,A(a.errorMsg),1)],512)])],512)}var Ol=Bs(xl,[[`render`,Dl]]),kl={name:`ConfirmDialog`,props:[`data`,`lastpos`],data:function(){return{dialog:null,answered:!1}},computed:{confirmBody(){return this.$t(this.data.body,this.data.params||{})},okMessage(){return this.$t(this.data.ok?this.data.ok:`confirm-ok`)},cancelMessage(){return this.$t(this.data.cancel?this.data.cancel:`confirm-cancel`)}},methods:{doCancel(){typeof this.data.cancelaction==`function`&&this.data.cancelaction(),this.$emit(`close`)},doOk(){this.answered||(this.answered=!0,typeof this.data.action==`function`&&this.data.action(),this.$emit(`close`))}},mounted(){let e=this.lastpos||null;window.$(document).on(`keyup.dialog`,e=>{e.key===`Escape`&&this.doCancel()}),this.dialog=new el(this.$refs.wrap),this.dialog.show(),window.innerHeight>2e3&&e!==null&&(this.$refs.dialog.style.top=Math.max(20,e-this.$refs.dialog.offsetHeight)+`px`)},beforeUnmount(){window.$(document).off(`keyup.dialog`),this.dialog.destroy()}},Al={class:`fullwrap`,ref:`wrap`},jl={class:`dialog-overlay`,tabindex:`-1`},Ml={key:0,class:`dialog-title`,id:`confirm_hdr`},Nl={key:1,class:`sr-only`,id:`confirm_hdr`},Pl={class:`pane-body`,id:`confirm_body`},Fl={class:`flexrow flexright`};function Il(e,t,n,r,i,a){return K(),q(`div`,Al,[J(`div`,jl,[J(`div`,{class:`dialog`,ref:`dialog`,role:`alertdialog`,"aria-modal":`true`,"aria-labelledby":`confirm_hdr`,"aria-describedby":`confirm_body`,tabindex:`-1`,onClick:t[2]||(t[2]=js(()=>{},[`stop`]))},[n.data.title?(K(),q(`h2`,Ml,A(e.$t(n.data.title,n.data.params||{})),1)):(K(),q(`div`,Nl,A(e.$t(`confirm-confirm`)),1)),J(`div`,Pl,[J(`p`,null,A(a.confirmBody),1),J(`div`,Fl,[a.cancelMessage===``?X(``,!0):(K(),q(`button`,{key:0,onClick:t[0]||(t[0]=(...e)=>a.doCancel&&a.doCancel(...e)),class:`secondary`},A(a.cancelMessage),1)),J(`button`,{onClick:t[1]||(t[1]=(...e)=>a.doOk&&a.doOk(...e)),class:`primary`,key:`okbtn`},A(a.okMessage),1)])])],512)])],512)}var Ll=Bs(kl,[[`render`,Il]]),Rl=(e,t,n)=>{let r=t.lastIndexOf(`?`),i=e[r===-1||r<t.lastIndexOf(`/`)?t:t.slice(0,r)];return i?typeof i==`function`?i():Promise.resolve(i):new Promise((e,r)=>{(typeof queueMicrotask==`function`?queueMicrotask:setTimeout)(r.bind(null,Error(`Unknown variable dynamic import: `+t+(t.split(`/`).length===n?``:`. Note that variables only represent file names one level deep.`))))})},zl=class{constructor(e){this.value=e}valueOf(){return this.value}},$=class extends zl{constructor(e=`???`){super(e)}toString(e){return`{${this.value}}`}},Bl=class extends zl{constructor(e,t={}){super(e),this.opts=t}toString(e){if(e)try{return e.memoizeIntlObject(Intl.NumberFormat,this.opts).format(this.value)}catch(t){e.reportError(t)}return this.value.toString(10)}},Vl=class e extends zl{static supportsValue(t){if(typeof t==`number`||t instanceof Date)return!0;if(t instanceof zl)return e.supportsValue(t.valueOf());if(`Temporal`in globalThis){let e=globalThis.Temporal;if(t instanceof e.Instant||t instanceof e.PlainDateTime||t instanceof e.PlainDate||t instanceof e.PlainMonthDay||t instanceof e.PlainTime||t instanceof e.PlainYearMonth)return!0}return!1}constructor(t,n={}){t instanceof e?(n={...t.opts,...n},t=t.value):t instanceof zl&&(t=t.valueOf()),typeof t==`object`&&`calendarId`in t&&n.calendar===void 0&&(n={...n,calendar:t.calendarId}),super(t),this.opts=n}[Symbol.toPrimitive](e){return e===`string`?this.toString():this.toNumber()}toNumber(){let e=this.value;if(typeof e==`number`)return e;if(e instanceof Date)return e.getTime();if(`epochMilliseconds`in e)return e.epochMilliseconds;if(`toZonedDateTime`in e)return e.toZonedDateTime(`UTC`).epochMilliseconds;throw TypeError(`Unwrapping a non-number value as a number`)}toString(e){if(e)try{return e.memoizeIntlObject(Intl.DateTimeFormat,this.opts).format(this.value)}catch(t){e.reportError(t)}return typeof this.value==`number`||this.value instanceof Date?new Date(this.value).toISOString():this.value.toString()}},Hl=100,Ul=`⁨`,Wl=`⁩`;function Gl(e,t,n){return n===t||n instanceof Bl&&t instanceof Bl&&n.value===t.value||t instanceof Bl&&typeof n==`string`&&n===e.memoizeIntlObject(Intl.PluralRules,t.opts).select(t.value)}function Kl(e,t,n){return t[n]?tu(e,t[n].value):(e.reportError(RangeError(`No default`)),new $)}function ql(e,t){let n=[],r=Object.create(null);for(let i of t)i.type===`narg`?r[i.name]=Jl(e,i.value):n.push(Jl(e,i));return{positional:n,named:r}}function Jl(e,t){switch(t.type){case`str`:return t.value;case`num`:return new Bl(t.value,{minimumFractionDigits:t.precision});case`var`:return Yl(e,t);case`mesg`:return Xl(e,t);case`term`:return Zl(e,t);case`func`:return Ql(e,t);case`select`:return $l(e,t);default:return new $}}function Yl(e,{name:t}){let n;if(e.params){if(Object.prototype.hasOwnProperty.call(e.params,t))n=e.params[t];else return new $(`$${t}`)}else if(e.args&&Object.prototype.hasOwnProperty.call(e.args,t))n=e.args[t];else return e.reportError(ReferenceError(`Unknown variable: $${t}`)),new $(`$${t}`);if(n instanceof zl)return n;switch(typeof n){case`string`:return n;case`number`:return new Bl(n);case`object`:if(Vl.supportsValue(n))return new Vl(n);default:return e.reportError(TypeError(`Variable type not supported: $${t}, ${typeof n}`)),new $(`$${t}`)}}function Xl(e,{name:t,attr:n}){let r=e.bundle._messages.get(t);if(!r)return e.reportError(ReferenceError(`Unknown message: ${t}`)),new $(t);if(n){let i=r.attributes[n];return i?tu(e,i):(e.reportError(ReferenceError(`Unknown attribute: ${n}`)),new $(`${t}.${n}`))}return r.value?tu(e,r.value):(e.reportError(ReferenceError(`No value: ${t}`)),new $(t))}function Zl(e,{name:t,attr:n,args:r}){let i=`-${t}`,a=e.bundle._terms.get(i);if(!a)return e.reportError(ReferenceError(`Unknown term: ${i}`)),new $(i);if(n){let t=a.attributes[n];if(t){e.params=ql(e,r).named;let n=tu(e,t);return e.params=null,n}return e.reportError(ReferenceError(`Unknown attribute: ${n}`)),new $(`${i}.${n}`)}e.params=ql(e,r).named;let o=tu(e,a.value);return e.params=null,o}function Ql(e,{name:t,args:n}){let r=e.bundle._functions[t];if(!r)return e.reportError(ReferenceError(`Unknown function: ${t}()`)),new $(`${t}()`);if(typeof r!=`function`)return e.reportError(TypeError(`Function ${t}() is not callable`)),new $(`${t}()`);try{let t=ql(e,n);return r(t.positional,t.named)}catch(n){return e.reportError(n),new $(`${t}()`)}}function $l(e,{selector:t,variants:n,star:r}){let i=Jl(e,t);if(i instanceof $)return Kl(e,n,r);for(let t of n)if(Gl(e,i,Jl(e,t.key)))return tu(e,t.value);return Kl(e,n,r)}function eu(e,t){if(e.dirty.has(t))return e.reportError(RangeError(`Cyclic reference`)),new $;e.dirty.add(t);let n=[],r=e.bundle._useIsolating&&t.length>1;for(let i of t)if(typeof i==`string`)n.push(e.bundle._transform(i));else{if(e.placeables++,e.placeables>Hl)throw e.dirty.delete(t),RangeError(`Too many placeables expanded: ${e.placeables}, max allowed is ${Hl}`);r&&n.push(Ul),n.push(Jl(e,i).toString(e)),r&&n.push(Wl)}return e.dirty.delete(t),n.join(``)}function tu(e,t){return typeof t==`string`?e.bundle._transform(t):eu(e,t)}var nu=class{constructor(e,t,n){this.dirty=new WeakSet,this.params=null,this.placeables=0,this.bundle=e,this.errors=t,this.args=n}reportError(e){if(!this.errors||!(e instanceof Error))throw e;this.errors.push(e)}memoizeIntlObject(e,t){let n=this.bundle._intls.get(e);n||(n={},this.bundle._intls.set(e,n));let r=JSON.stringify(t);return n[r]||(n[r]=new e(this.bundle.locales,t)),n[r]}};function ru(e,t){let n=Object.create(null);for(let[r,i]of Object.entries(e))t.includes(r)&&(n[r]=i.valueOf());return n}var iu=[`unitDisplay`,`currencyDisplay`,`useGrouping`,`minimumIntegerDigits`,`minimumFractionDigits`,`maximumFractionDigits`,`minimumSignificantDigits`,`maximumSignificantDigits`];function au(e,t){let n=e[0];if(n instanceof $)return new $(`NUMBER(${n.valueOf()})`);if(n instanceof Bl)return new Bl(n.valueOf(),{...n.opts,...ru(t,iu)});if(n instanceof Vl)return new Bl(n.toNumber(),{...ru(t,iu)});throw TypeError(`Invalid argument to NUMBER`)}var ou=[`dateStyle`,`timeStyle`,`fractionalSecondDigits`,`dayPeriod`,`hour12`,`weekday`,`era`,`year`,`month`,`day`,`hour`,`minute`,`second`,`timeZoneName`];function su(e,t){let n=e[0];if(n instanceof $)return new $(`DATETIME(${n.valueOf()})`);if(n instanceof Vl||n instanceof Bl)return new Vl(n,ru(t,ou));throw TypeError(`Invalid argument to DATETIME`)}var cu=new Map;function lu(e){let t=Array.isArray(e)?e.join(` `):e,n=cu.get(t);return n===void 0&&(n=new Map,cu.set(t,n)),n}var uu=class{constructor(e,{functions:t,useIsolating:n=!0,transform:r=e=>e}={}){this._terms=new Map,this._messages=new Map,this.locales=Array.isArray(e)?e:[e],this._functions={NUMBER:au,DATETIME:su,...t},this._useIsolating=n,this._transform=r,this._intls=lu(e)}hasMessage(e){return this._messages.has(e)}getMessage(e){return this._messages.get(e)}addResource(e,{allowOverrides:t=!1}={}){let n=[];for(let r=0;r<e.body.length;r++){let i=e.body[r];if(i.id.startsWith(`-`)){if(t===!1&&this._terms.has(i.id)){n.push(Error(`Attempt to override an existing term: "${i.id}"`));continue}this._terms.set(i.id,i)}else{if(t===!1&&this._messages.has(i.id)){n.push(Error(`Attempt to override an existing message: "${i.id}"`));continue}this._messages.set(i.id,i)}}return n}formatPattern(e,t=null,n=null){if(typeof e==`string`)return this._transform(e);let r=new nu(this,n,t);try{return eu(r,e).toString(r)}catch(e){if(r.errors&&e instanceof Error)return r.errors.push(e),new $().toString(r);throw e}}},du=/^(-?[a-zA-Z][\w-]*) *= */gm,fu=/\.([a-zA-Z][\w-]*) *= */y,pu=/\*?\[/y,mu=/(-?[0-9]+(?:\.([0-9]+))?)/y,hu=/([a-zA-Z][\w-]*)/y,gu=/([$-])?([a-zA-Z][\w-]*)(?:\.([a-zA-Z][\w-]*))?/y,_u=/^[A-Z][A-Z0-9_-]*$/,vu=/([^{}\n\r]+)/y,yu=/([^\\"\n\r]*)/y,bu=/\\([\\"])/y,xu=/\\u([a-fA-F0-9]{4})|\\U([a-fA-F0-9]{6})/y,Su=/^\n+/,Cu=/ +$/,wu=/ *\r?\n/g,Tu=/( *)$/,Eu=/{\s*/y,Du=/\s*}/y,Ou=/\[\s*/y,ku=/\s*] */y,Au=/\s*\(\s*/y,ju=/\s*->\s*/y,Mu=/\s*:\s*/y,Nu=/\s*,?\s*/y,Pu=/\s+/y,Fu=class{constructor(e){this.body=[],du.lastIndex=0;let t=0;for(;;){let n=du.exec(e);if(n===null)break;t=du.lastIndex;try{this.body.push(s(n[1]))}catch(e){if(e instanceof SyntaxError)continue;throw e}}function n(n){return n.lastIndex=t,n.test(e)}function r(n,r){if(e[t]===n)return t++,!0;if(r)throw new r(`Expected ${n}`);return!1}function i(e,r){if(n(e))return t=e.lastIndex,!0;if(r)throw new r(`Expected ${e.toString()}`);return!1}function a(n){n.lastIndex=t;let r=n.exec(e);if(r===null)throw SyntaxError(`Expected ${n.toString()}`);return t=n.lastIndex,r}function o(e){return a(e)[1]}function s(e){let t=l(),n=c();if(t===null&&Object.keys(n).length===0)throw SyntaxError(`Expected message value or attributes`);return{id:e,value:t,attributes:n}}function c(){let e=Object.create(null);for(;n(fu);){let t=o(fu),n=l();if(n===null)throw SyntaxError(`Expected attribute value`);e[t]=n}return e}function l(){let r;if(n(vu)&&(r=o(vu)),e[t]===`{`||e[t]===`}`)return u(r?[r]:[],1/0);let i=x();return i?r?u([r,i],i.length):(i.value=S(i.value,Su),u([i],i.length)):r?S(r,Cu):null}function u(r=[],i){for(;;){if(n(vu)){r.push(o(vu));continue}if(e[t]===`{`){r.push(d());continue}if(e[t]===`}`)throw SyntaxError(`Unbalanced closing brace`);let a=x();if(a)r.push(a),i=Math.min(i,a.length);else break}let a=r.length-1,s=r[a];typeof s==`string`&&(r[a]=S(s,Cu));let c=[];for(let e of r)e instanceof Iu&&(e=e.value.slice(0,e.value.length-i)),e&&c.push(e);return c}function d(){i(Eu,SyntaxError);let e=f();if(i(Du))return e;if(i(ju)){let t=h();return i(Du,SyntaxError),{type:`select`,selector:e,...t}}throw SyntaxError(`Unclosed placeable`)}function f(){if(e[t]===`{`)return d();if(n(gu)){let[,e,t,n=null]=a(gu);if(e===`$`)return{type:`var`,name:t};if(i(Au)){let r=p();if(e===`-`)return{type:`term`,name:t,attr:n,args:r};if(_u.test(t))return{type:`func`,name:t,args:r};throw SyntaxError(`Function names must be all upper-case`)}return e===`-`?{type:`term`,name:t,attr:n,args:[]}:{type:`mesg`,name:t,attr:n}}return _()}function p(){let n=[];for(;;){switch(e[t]){case`)`:return t++,n;case void 0:throw SyntaxError(`Unclosed argument list`)}n.push(m()),i(Nu)}}function m(){let e=f();return e.type===`mesg`&&i(Mu)?{type:`narg`,name:e.name,value:_()}:e}function h(){let e=[],t=0,i;for(;n(pu);){r(`*`)&&(i=t);let n=g(),a=l();if(a===null)throw SyntaxError(`Expected variant value`);e[t++]={key:n,value:a}}if(t===0)return null;if(i===void 0)throw SyntaxError(`Expected default variant`);return{variants:e,star:i}}function g(){i(Ou,SyntaxError);let e;return e=n(mu)?v():{type:`str`,value:o(hu)},i(ku,SyntaxError),e}function _(){if(n(mu))return v();if(e[t]===`"`)return y();throw SyntaxError(`Invalid expression`)}function v(){let[,e,t=``]=a(mu),n=t.length;return{type:`num`,value:parseFloat(e),precision:n}}function y(){r(`"`,SyntaxError);let n=``;for(;;)if(n+=o(yu),e[t]===`\\`)n+=b();else{if(r(`"`))return{type:`str`,value:n};throw SyntaxError(`Unclosed string literal`)}}function b(){if(n(bu))return o(bu);if(n(xu)){let[,e,t]=a(xu),n=parseInt(e||t,16);return n<=55295||57344<=n?String.fromCodePoint(n):`�`}throw SyntaxError(`Unknown escape sequence`)}function x(){let n=t;switch(i(Pu),e[t]){case`.`:case`[`:case`*`:case`}`:case void 0:return!1;case`{`:return C(e.slice(n,t))}return e[t-1]===` `&&C(e.slice(n,t))}function S(e,t){return e.replace(t,``)}function C(e){return new Iu(e.replace(wu,`
`),Tu.exec(e)[1].length)}}},Iu=class{constructor(e,t){this.value=e,this.length=t}},Lu=class extends Array{static from(e){return e instanceof this?e:new this(e)}},Ru=class extends Lu{constructor(e){if(super(),Symbol.iterator in Object(e))this.iterator=e[Symbol.iterator]();else throw TypeError(`Argument must implement the iteration protocol.`)}[Symbol.iterator](){let e=this,t=0;return{next(){return e.length<=t&&e.push(e.iterator.next()),e[t++]}}}touchNext(e=1){let t=0;for(;t++<e;){let e=this[this.length-1];if(e&&e.done)break;this.push(this.iterator.next())}return this[this.length-1]}};function zu(e,t){return Array.isArray(t)?t.map(t=>Bu(e,t)):Bu(e,t)}function Bu(e,t){for(let n of e)if(n.hasMessage(t))return n;return null}function Vu(e,t){let n=new uu(e,{functions:t._functions,useIsolating:t._useIsolating,transform:t._transform});return n._terms=new Map(t._terms),n._messages=new Map(t._messages),n}function Hu(e,t){if(!e)throw Error(`[fluent-vue] ${t}`)}function Uu(e,...t){console.warn(`[fluent-vue] ${e}`,...t)}var Wu=class{constructor(e,t){this.options=t,this.format=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e);return this._format(n,r,t)??e},this.formatAttrs=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e);return this._formatAttrs(n,r,t)??{}},this.formatWithAttrs=(e,t)=>{let n=this.getBundle(e),r=this.getMessage(n,e),i=this._format(n,r,t);return{value:i??e,attributes:this._formatAttrs(n,r,t)??{},hasValue:i!==null}},this.$t=this.format,this.$ta=this.formatAttrs,this.bundles=e}getBundle(e){return zu(this.bundles.value,e)}getMessage(e,t){let n=e?.getMessage(t);return n===void 0?(this.options.warnMissing(t),null):n}formatPattern(e,t,n,r){let i=[],a=this.mapArgs(r),o=e.formatPattern(n,a,i);for(let e of i)Uu(`Error when formatting message with key [${t}]`,e);return o}mapArgs(e){if(e==null)return e;let t=this.options.mapVariable;if(t==null)return e;let n={};for(let[r,i]of Object.entries(e))n[r]=t(i)??i;return n}_format(e,t,n){return e===null||t===null||t.value===null?null:this.formatPattern(e,t.id,t.value,n)}_formatAttrs(e,t,n){if(e===null||t===null)return null;let r={};for(let[i,a]of Object.entries(t.attributes))r[i]=this.formatPattern(e,t.id,a,n);return r}};function*Gu(e,t){for(let n of e)yield*t(n)}function Ku(e,t,n=!1){if(t==null)return e;let r=t.$options??t.type;if(r._fluent!=null)return r._fluent;let i=qu(e,r.fluent);return!n&&typeof window<`u`&&(r._fluent=i),i}function qu(e,t){return t==null?e:new Wu(ao(()=>Ru.from(Gu(e.bundles.value,e=>Object.entries(t).map(([t,n])=>{let r=t.split(/[\s+,]/);if(e.locales.filter(e=>r.includes(e)).length===0)return e;let i=Vu(r,e);return i.addResource(n,{allowOverrides:!0}),i})))),e.options)}var Ju=Symbol(`root-context`);function Yu(e){Hu(typeof DOMParser<`u`,`DOMParser is not available. Please provide a custom parseMarkup function.`);let t=new DOMParser().parseFromString(e,`text/html`);return Array.from(t.body.childNodes)}function Xu(e){Uu(`Could not find translation for key [${e}]`)}function Zu(e){return e.warnMissing===!0||e.warnMissing==null?Xu:e.warnMissing===!1?()=>{}:e.warnMissing}function Qu(e){return{warnMissing:Zu(e),parseMarkup:e.parseMarkup??Yu,mapVariable:e.mapVariable,globalFormatName:e.globals?.functions?.format??`$t`,globalFormatAttrsName:e.globals?.functions?.formatAttrs??`$ta`,directiveName:e.globals?.directive??`t`,componentName:e.globals?.component??`i18n`,componentTag:e.componentTag??`span`}}var $u=/-(\w)/g;function ed(e){return e.replace($u,(e,t)=>t.toUpperCase())}var td=/<|&#?\w+;/;function nd(e,t){return wr({name:e.componentName,props:{path:{type:String,required:!0},tag:{type:[String,Boolean],default:e.componentTag},args:{type:Object,default:()=>({})},html:{type:Boolean,default:!1},noTag:{type:Boolean,default:!1}},setup(e,{slots:n,attrs:r}){let i=Ha(),a=Ku(t,i?.vnode?.ctx??i?.proxy?.$vnode?.context),o=ao(()=>{let t=Object.assign({},e.args,...Object.keys(n).map(e=>({[e]:`\uFFFF\uFFFE${e}\uFFFF`}))),r=a.formatWithAttrs(e.path,t),i=Object.fromEntries(Object.entries(r.attributes).map(([e,t])=>[ed(e),t]));return{value:r.value,attributes:i}}),s=e=>e?.split(`￿`).map(e=>e.startsWith(`￾`)?n[e.replace(`￾`,``)](o.value.attributes):e),c=e=>{if(e.nodeType===3)return s(e.nodeValue);if(e.nodeType===1){let t=e;return oo(t.nodeName.toLowerCase(),{...Object.fromEntries(Array.from(t.attributes).map(e=>[e.name,e.value]))},Array.from(t.childNodes).map(e=>c(e)))}return Uu(`Unsupported node type: ${e.nodeType}. If you need support for it, please, create an issue in fluent-vue repository.`),[]},l=ao(()=>!e.html||!td.test(o.value.value)?s(o.value.value):a.options.parseMarkup(o.value.value).map(c));return()=>e.tag===!1||e.noTag?l.value:oo(e.tag,{...r},l.value)}})}var rd={global:[`title`,`aria-label`,`aria-valuetext`,`aria-moz-hint`],a:[`download`],area:[`download`,`alt`],input:[`alt`,`placeholder`],menuitem:[`label`],menu:[`label`],optgroup:[`label`],option:[`label`],track:[`label`],img:[`alt`],textarea:[`placeholder`],th:[`abbr`]};function id(e,t,n=[]){if(n.includes(e))return!0;let r=e.toLowerCase(),i=t.localName;if(rd.global.includes(r))return!0;if(rd[i]==null)return!1;if(rd[i].includes(r))return!0;if(t.namespaceURI===`http://www.w3.org/1999/xhtml`&&i===`input`&&r===`value`){let e=t.type.toLowerCase();if(e===`submit`||e===`button`||e===`reset`)return!0}return!1}function ad(e,t,n){let r=n.arg;if(r===void 0){Uu(`v-t directive is missing arg with translation key`);return}let i=t.formatWithAttrs(r,n.value);i.hasValue&&(e.textContent=i.value);let a=Object.keys(n.modifiers);for(let[t,n]of Object.entries(i.attributes))id(t,e,a)?e.setAttribute(t,n):Uu(`Attribute '${t}' on element <${e.tagName.toLowerCase()}> is not localizable. Remove it from the translation. Translation key: ${r}`)}function od(e){return{mounted(t,n){Gn(()=>{ad(t,Ku(e,n.instance),n)})},updated(t,n){ad(t,Ku(e,n.instance),n)},getSSRProps(t){let n=Ku(e,t.instance);if(t.arg===void 0)return Uu(`v-t directive is missing arg with translation key`),{};let r=n.formatWithAttrs(t.arg,t.value),i=r.attributes;return r.hasValue&&(i.textContent=r.value),i}}}function sd(e){let t=en(e.bundles),n=Qu(e),r=new Wu(t,n);return{get bundles(){return t.value},set bundles(e){t.value=e},mergedWith:e=>qu(r,e),format:r.format.bind(r),formatAttrs:r.formatAttrs.bind(r),formatWithAttrs:r.formatWithAttrs.bind(r),$t:r.format.bind(r),$ta:r.formatAttrs.bind(r),install(e){{let t=e;t.provide(Ju,r),t.config.globalProperties[n.globalFormatName]=function(e,t){let n=Ha();return Ku(r,n?.proxy).format(e,t)},t.config.globalProperties[n.globalFormatAttrsName]=function(e,t){let n=Ha();return Ku(r,n?.proxy).formatAttrs(e,t)},t.directive(n.directiveName,od(r))}e.component(n.componentName,nd(n,r))}}}var cd=t({default:()=>ld}),ld=`# Time units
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
intro = Intro and instructions
next = Next
previous = Previous
question_n = Question {$n}
question_n_of = Question {$n} of {$tot}
extracredit = Extra credit
jumptocontent = Skip navigation

# Launch section
launch-continue_assess = Resume
launch-continue_quiz = Resume quiz
launch-continue_homework = Resume homework
launch-retake_assess = Retake
launch-start_assess = Start
launch-start_quiz = Start quiz
launch-start_homework = Start homework
launch-timewarning = This assignment has a time limit. Once you start, the timer does not stop. Are you ready to start?
launch-resetmsg = Teachers: you can reset your attempts on this assignment if desired.
launch-doreset = Reset
launch-view_as_stu = Acting as student: {$name}
launch-scorelist = Results by student
launch-itemanalysis = Results by question
launch-gblinks = Gradebook links
launch-a11ywarn = If you are using a screenreader, you should turn on the drawing accessibility option, and set math entry to calculator-style.

# Closed section
closed-hidden = This assignment is not currently available.
closed-notyet = This assignment is not yet available. It will be available {$sd} until {$ed}.
closed-pastdue = This assignment was due {$ed}.
closed-pasttime = The time limit for this assignment is over.
closed-needprereq = You can’t open this assignment yet.
closed-prereqreq = You need {$str} first.
closed-no_attempts = You have used all your attempts at this assignment.
closed-retakewait = This assignment requires a break between retakes. You can retake the assignment at: {$date}.
closed-latepassn = 
    { $n ->
        [one] You have one LatePass available.
        *[other] You have {$n} LatePasses available.
    }
closed-latepass_needed = 
    { $n ->
        [one] You can use one LatePass to reopen this assignment until {$date}
        *[other] You can use {$n} LatePasses to reopen this assignment until {$date}
    }
closed-practice_no_latepass = You can still open this assignment for practice. It doesn’t change your grade.
closed-practice_w_latepass = You can also open it for practice. It doesn’t change your grade.
closed-will_block_latepass = If you do, you can’t use a LatePass here later.
closed-confirm = Are you sure? If you do, you can’t use a LatePass here later.
closed-can_view_scored = You can review your scored assignment.
closed-view_scored = View scored assignment
closed-use_latepass = 
    { $n ->
        [one] Use LatePass
        *[other] Use {$n} LatePasses
    }
closed-do_practice = Practice
closed-unsubmitted_pastdue = You have work you have not turned in.
closed-unsubmitted_overtime = You have work you have not turned in, and its time limit is over.
closed-submit_now = Turn it in now
closed-exit = Exit
assessment-back_to_course = Back to class
assessment-back = Back
closed-teacher_preview = This assignment is closed to students, but you can preview it.
closed-teacher_preview_button = Preview as a student
closed-teacher_previewall_button = See all questions

# Due dialog
duedialog-due = It is due now
duedialog-nowdue = The time to work on this assignment is over.
duedialog-byq_unsubmitted = You have work you have not turned in.
duedialog-bya_unsubmitted = You have work you have not turned in.
duedialog-submitnow = Turn in

# Set list
setlist-practice = This is practice. It doesn’t change your grade.
setlist-due_at = Due {$date}
setlist-questions =
    { $n ->
        [one] 1 question
        *[other] {$n} questions
    }
setlist-saves = Your answers save as you go, so you can stop and come back.
setlist-saves_timed = Your answers save as you go.
setlist-turn_in_once = You can turn it in once.
setlist-score_at_end = You’ll see your score so far when you turn it in.
setlist-nothing_to_turn_in = There is nothing to turn in.
setlist-no_timelimit = no time limit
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
        [one] You can take this assignment one time.
        *[other] You can take this assignment {$n} times.
    }
setlist-take_more = 
    { $n ->
        [one] You can take this assignment one more time.
        *[other] You can take this assignment {$n} more times.
    }
setlist-attempt_inprogress = You have started this assignment.
setlist-cur_attempt_n_of = You are working on attempt {$n} of {$nmax}.
setlist-keep_highest_q = Best attempt on each question recorded as grade.
setlist-keep_highest = Highest scored attempt recorded as grade.
setlist-keep_average = Average score recorded as grade.
setlist-keep_last = Last attempt recorded as grade.
setlist-retake_penalty = A penalty of {$p}% will be applied on the next retake.
setlist-time_expires = Your time ends at {$date}.
setlist-time_expires_wgrace = Your time ends at {$date}. The grace period ends {$grace}.
setlist-time_expired = Your time ended at {$date}.
setlist-time_grace_expires = Your time ended at {$date}. The grace period ends {$grace}.
setlist-timelimit = Time limit: {$time}.
setlist-timelimit_wgrace = Time limit: {$time}, with a grace period of {$grace}.
setlist-timelimit_wgrace_penalty = Time limit: {$time}, with a grace period of {$grace} subject to a {$penalty}% penalty.
setlist-timelimit_extend = Extended from the original {$time}.
setlist-timelimit_restricted = Because of the upcoming due date, your time limit will expire at the due date, {$due}.
setlist-timelimit_wgrace_restricted = Time limit: {$time}, with a grace period which expires at the due date, {$due}.
setlist-timelimit_wgrace_restricted_penalty = Time limit: {$time}, with a grace period subject to a {$penalty}% penalty which expires at the due date, {$due}.
setlist-timelimit_ext = You have {$n} extra minutes on the time limit.
setlist-timelimit_ext_used = You used {$n} extra minutes on the time limit.
setlist-excused = You have been excused from this assignment. It does not count in your grade.
setlist-submitnote = Turn in the work you have so far, so it gets a score.
setlist-submitretake = Turn in the work you have so far, so it gets a score. Then you can take the assignment again.
setlist-latepass_needed = 
    { $n ->
        [one] You can use one LatePass to extend the due date to {$date}
        *[other] You can use {$n} LatePasses to extend the due date to {$date}
    }
setlist-retakewait = 
    { $n ->
        [one] You must wait 1 hour between retakes
        *[other] You must wait {$n} hours between retakes
    }
    
# Group
group-isgroup = This is a group assignment.
group-teacher_auto = This assignment allows students to select their own group members, up to {$n}.
group-teacher_preset = This assignment uses groups that the teacher must create in advance.
group-needpreset = You are not yet a member of a group. Contact your teacher to be added to a group.
group-members = Group members
group-max = max {$n}
group-remove = Remove
group-add = Add to group:
group-select = Select...
group-addbutton = Add

# Password
password-requires = This assignment requires a password.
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
        [one] You can get a similar question 1 more time
        *[other] You can get a similar question {$n} more times
    }

# Question
question-submit = Check answer
question-checkans = Check answer
question-saveans = Save answer
question-send = Submit answer
question-checking = Checking...
question-sending = Sending...
question-next = Next question
question-previous = Previous question
question-skip = Skip for now
question-try_again = Try again
question-opens_after_check = Question {$n} is still being checked. This question opens right after that.
question-opens_after_send = Your answer to question {$n} is still being sent. This question opens right after that.
question-uses_try = Each check uses 1 try. It turns in your answer.
question-unchecked_edit = This edit hasn’t been checked. Checking it uses 1 try.
question-go_to = Go to question {$n}
question-all_saved = Your work is saved, and there is nothing to turn in.
question-saved_some_open = This answer is saved. There is nothing to turn in at the end.
question-finish = See your results
question-submit_seqnext = Check part
question-send_seqnext = Submit part
question-checkans_seqnext = Check part
question-saveans_seqnext = Next part
question-submit_submitall = Check all parts
question-send_submitall = Submit all parts
question-checkans_submitall = Check all parts
question-saveans_submitall = Save all parts
question-withdrawn = This question was withdrawn by the teacher. You do not need to complete this question.
question-jump_to_answer = Show the answer
question-jump_warn = This uses up the tries you have left on this version of the question.
question-showwork = Show work here by typing it or attaching a file or picture
question-showwork_n = Work for question {$n}
question-uploadwork = Show work here by attaching a file or picture
question-prep-upload = Preparing upload...
question-uploading = Uploading...
question-intronext = To begin, navigate to a question using the selector or > Next button above.
question-firstq = First question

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
drill-next = Next question
drill-complete = Nice work!
drill-restart = Try again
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
drill-history_title = Drill attempt history

# Header
header-score = Score: {$score}
header-practicescore = Practice score: {$score}
header-possible = 
    { $n ->
        [one] 1 point possible
        *[other] {$n} points possible
    }
header-answered = Answered: {$n} of {$tot}
header-to_retry = {$n} to try again
header-drills_completed = Drills completed: {$n} of {$tot}
header-assess_submit = Turn in
header-turn_in_quiz = Turn in quiz
header-turning_in = Turning in...
header-keep_working = Keep working
header-tries_left =
    { $n ->
        [one] 1 try left
        *[other] {$n} tries left
    }
header-tries_left_range = {$min} to {$max} tries left
header-review_progress = Review progress
header-see_all = See all questions
header-turn_in_early = Turn in early
header-n_done = {$n} of {$tot} done
header-n_answered = {$n} of {$tot} answered
header-ready_to_turn_in =
    { $tot ->
        [one] Answered. Ready to turn in.
        *[other] All {$tot} answered. Ready to turn in.
    }

# The line under an answer
answer-hint_number = Type a number. Decimals are OK.
answer-hint_whole = Type an integer with no decimal point.
answer-more = More about typing answers
answer-no_try = This didn’t use a try.
answer-kept = Your answer was saved.
answer-kept_quiz = Saved. You can change it until you turn it in.
answer-noanswer = Answer the question first.
answer-nochange = Change your answer first. No try was used.
answer-held = No try was used. Press again to send it as it is.
answer-slow = Slow connection. Keep this page open so your answer gets through.
answer-slow_checking = Slow connection. Still checking your answer. You can go on to another question. Keep this tab open.
answer-slow_sending = Slow connection. Still sending your answer. You can go on to another question. Keep this tab open.
answer-other_checking = Question {$n} is still being checked. What you enter here is saved after that.
answer-other_sending = Your answer to question {$n} is still being sent. What you enter here is saved after that.
answer-waited = { $n } seconds so far.
answer-slow_turn_in = Slow connection. Keep this page open so your answers get through.
answer-slow_save = Slow connection. Keep this page open. Your earlier answer is still being saved, and this one goes out right after it.
answer-slow_save_turn_in = Slow connection. Keep this page open. Your earlier answer is still being saved.

header-resources_header = Resources
header-pts = 
    { $n ->
        [one] 1 point
        *[other] {$n} points
    }
header-details = Details
header-tries_points = Tries and points
header-warn_unattempted = Some questions have no answer yet. Do you want to turn this in now?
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
header-confirm_assess_title = Turn in {$name}?
header-confirm_assess_submit = You can’t change your answers after you turn it in.
header-confirm_assess_all_answered =
    { $tot ->
        [one] You answered the question.
        *[other] You answered all {$tot} questions.
    } You can’t change your answers after you turn it in.
header-confirm_assess_unattempted_submit = 
    { $n ->
        [one] No answer yet for question {$list}.
        *[other] No answer yet for questions {$list}.
    } You can’t change your answers after you turn it in.
header-confirm_assess_nowork_submit = You have not added your work. You can’t add work after you turn it in.
header-preview_all = All questions, as the teacher sees them

# Resource
resource-sidebar = Open in a sidebar
resource-newtab = Open in a new tab

# Text
text-hide = Hide text
text-show = Show question text

# Single-session claim overlay
claim-lost-title = Assignment opened elsewhere
claim-lost-body = This assignment attempt has been opened in another browser or session, so it can no longer be used here. Anything you entered here after that point was not saved.
claim-offline-title = Connection lost
claim-offline-body = Your connection to the server has been interrupted. The questions are hidden until it is restored. Please check your internet connection; this page will continue automatically once you are back online.

# Errors
error-error = Error
error-invalid_password = The password you entered was invalid
error-invalid_aid = Invalid assignment ID
error-no_access = You must be a student, teacher, or tutor to access this assignment
error-teacher_only = You must be a teacher to access this feature
error-missing_param = Missing required parameter on API call
error-not_avail = The assignment is not currently available
error-not_ready = The assignment is not ready for this action
error-not_practice = The assignment is no longer in practice mode. Go back and open the assignment again.
error-timelimit_expired = The time limit is over
error-timesup_submitting = The time limit is over. Turning in now.
error-workafter_expired = The time for adding work is over
error-workafter_submitting = The time for adding work is over. Saving now.
error-out_of_regens = You can’t get another similar question
error-need_group = Cannot start the assignment until you have been added to a group
error-out_of_attempts = You have used all your assignment attempts
error-already_submitted = We already received a submission. No new changes were saved. Check what’s shown before trying again.
error-no_active_attempt = You do not have an active attempt
error-no_session = You have been signed out. Sign in again to go on.
error-lti_no_session = Your session expired. Please go back to your LMS and open the assignment again.
error-fast_regen = Try the problem before you get a similar question. Wait 5 seconds, then press it again.
error-attempt_in_use = This assignment is already open in another browser or device with this account. Close it there, or wait a few minutes and try again.
error-nochange = Your answers have not changed since you last sent them.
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
scoreresult-not_yet = Not right yet
scoreresult-partial = Partially correct
scoreresult-retry = Retry this question
scoreresult-next = Next question
scoreresult-retryq = Change your answer, then try again.
scoreresult-trysimilar = Get a similar question
scoreresult-scorepts = {$score}
scoreresult-scorelast = Score on last try:
scoreresult-score_so_far = Score so far:
scoreresult-submitted = Question submitted.
scoreresult-see_details = See “Tries and points” for more.
scoreresult-manual_grade = Your teacher still needs to grade the written work in this question.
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
summary-turned_in = Turned in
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
summary-teacher_has_it = Your teacher can see it.
summary-not_turned_in = Not\xA0turned\xA0in\xA0yet.
summary-all_saved =
    { $tot ->
        [one] Answered and saved. Not\xA0turned\xA0in\xA0yet.
        *[other] All {$tot} answered and saved. Not\xA0turned\xA0in\xA0yet.
    }
summary-saved_in_grades = Saved in your grades.
summary-nice_work = Nice work, {$name}.
summary-all_right =
    { $tot ->
        [one] You got it right.
        *[other] All {$tot} right.
    }
summary-each_score = Score for each question
summary-next_due = Next: {$name}
summary-viewwork_work = You can view your work in the gradebook.
summary-viewwork_work_after = You can view your work in the gradebook after the due date.
summary-viewwork_immediately = You can view your work and scores in the gradebook.
summary-viewwork_after_due = You can view your work and scores in the gradebook after the due date.
summary-viewwork_work_scores_after = You can view your work in the gradebook, and scores after the due date.
summary-viewwork_work_after_lp = You can view your work in the gradebook after the LatePass period.
summary-viewwork_after_lp = You can view your work and scores in the gradebook after the LatePass period.
summary-viewwork_never = { " " }
summary-score = Score
summary-recordedscore = Recorded score
summary-use_override = Teacher grade override is recorded
summary-retake_penalty = {$n}% retake penalty applied
summary-late_penalty = {$n}% late work penalty applied
summary-scorelist = Score list
summary-reshowquestions = Review questions
summary-new_excused = Based on your results in this assignment, the following assignments have been excused:

# Score list
scorelist-question = Question
scorelist-score = Score
scorelist-pts = {$score}
scorelist-unattempted = Unattempted

# Category list
catlist-category = Category
catlist-score = Score

# Previous attempts
prev-previous_attempts = Previous attempts
prev-scored_attempts = Scored attempts
prev-all_attempts = All attempts
prev-date = Date
prev-score = Score
prev-viewingb = Review your work

# Penalties
penalties-applied = Penalties/bonus applied
penalties-retry = Retry penalty
penalties-regen = Assignment retake penalty
penalties-trysimilar = Similar question penalty
penalties-late = Late work penalty
penalties-early = Early work bonus
penalties-overtime = Overtime penalty

# Question details
qdetails-question_details = Question details
qdetails-part = Part
qdetails-lasttry = Results on last try:
qdetails-score = Score
qdetails-try = Tries left
qdetails-penalties = Penalties
qdetails-category = Category
qdetails-gbscore = Recorded score
qdetails-bestpractice = Best practice score
qdetails-lastscore = Score on last try
qdetails-score_so_far = Score so far
qdetails-awaiting_grade = Not graded yet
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
timer-show = Show the time left
timer-sr-remaining = { $time } remaining

# Help
helps-help = Question help
helps-message_instructor = Message teacher
helps-ask_about_question = Ask your teacher about this question
helps-post_to_forum = Post to forum
helps-video = Video
helps-read = Read
helps-written_example = Written example

# Unload warnings
unload-alert = Alert
unload-unsubmitted_questions = You typed answers you have not sent yet. Do you want to leave?
unload-unsubmitted_assessment = You have not turned this in yet. Remember to come back and turn it in.
unload-unsubmitted_done_assessment = You answered every question, but you have not turned this in yet. Remember to come back and turn it in.
unload-unsubmitted_work = You have work you have not saved. If you leave now, it is lost. Do you want to leave?

# Pages
pages-next = Next page

# Print
print-print_version = Print version
print-print = Print
print-hide_text = Hide the text around questions
print-show_text = Show the text around questions
print-hide_qs = Hide questions
print-show_qs = Show questions

# Video cued
videocued-start = Play video
videocued-continue = Continue video to {$title}
videocued-skipto = Jump video to {$title}

# Live poll
livepoll-settings = LivePoll settings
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
livepoll-waiting = Waiting for the teacher to start a question
livepoll-numresults = 
    { $n ->
        [one] 1 result received
        *[other] {$n} results received
    }
livepoll-answer = Answer
livepoll-frequency = Frequency

# LTI
lti-more = More
lti-userprefs = Preferences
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
lti-use_latepass = Use LatePass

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
gradebook-started = Started
gradebook-lastchange = Last change
gradebook-time_onscreen = 
    { $n ->
        [one] Total time questions were on-screen
        *[other] Total time questions were on-screen (all attempts)
    }
gradebook-time_on_version = Time spent on this version
gradebook-due = Due
gradebook-originally_due = Originally due
gradebook-make_exception = Give more time
gradebook-edit_exception = Change the time given
gradebook-attempt_n = Attempt {$n}
gradebook-version_n = Version {$n}
gradebook-scored_attempt = The attempt that counts
gradebook-practice_attempt = Practice attempt
gradebook-submitted = Submitted
gradebook-scored = scored
gradebook-score = Score
gradebook-not_started = Not started
gradebook-not_submitted = Not submitted
gradebook-best_on_question = The best version of each question counts
gradebook-keep_best = The best attempt counts
gradebook-keep_avg = The average of all attempts counts
gradebook-keep_last = The last attempt counts
gradebook-full_credit_parts = Full credit for all parts
gradebook-full_manual_parts = Full credit for the parts you grade
gradebook-full_credit = Full credit
gradebook-add_feedback = Add feedback
gradebook-feedback = Feedback
gradebook-feedback_for = Feedback for {$name}
gradebook-general_feedback = Overall feedback
gradebook-use_in_msg = Send a message about this question
gradebook-msg_student = Message student
gradebook-clear_hdr = Delete work
gradebook-clear_all = Delete all attempts
gradebook-clear_attempt = Delete this attempt
gradebook-clear_qwork = Delete work on question
gradebook-question_id = Question ID
gradebook-seed = Seed
gradebook-msg_owner = Message owner to report problems
gradebook-had_help = Had help available
gradebook-save = Save
gradebook-savenext = Save and next student
gradebook-return = Back to Gradebook
gradebook-back_grades = Back to your grades
gradebook-show_between = Show text between questions
gradebook-hide_between = Hide text between questions
gradebook-n_right = {$n} of {$total} right
gradebook-see_question = See question {$n}
gradebook-see_questions = See questions
gradebook-see_all = See all {$n}
gradebook-place_of = Student {$n} of {$total}
gradebook-with_work = with work
gradebook-previous = Previous
gradebook-next_short = Next
gradebook-student = student
gradebook-student_answer = Student’s answer:
gradebook-practice_question = Practice question {$n}
gradebook-show_question = Show question {$n}
gradebook-hide_question = Hide question {$n}
gradebook-your_answer = Your answer:
gradebook-no_answer = no answer
gradebook-not_in_yet = not turned in yet
gradebook-practice_again = Practice the whole assignment
gradebook-practice_note = Practice doesn’t change your grade.
gradebook-practice_review = Practice doesn’t change the student’s grade.
gradebook-try_again = Try again
gradebook-scores_changed = { $n ->
    [one] 1 score changed
   *[other] { $n } scores changed
}
gradebook-opening_next = Saved. Opening the next one.
gradebook-turned_in = turned in on time
gradebook-turned_in_late = turned in late, { $date }
gradebook-correct_answer = Correct answer:
gradebook-no_credit = No credit
gradebook-half_credit = Half credit
gradebook-position = {$done} of {$total} graded
gradebook-choose_student = Choose student
gradebook-all_graded = That was the last one waiting.
gradebook-score_so_far = {$score} so far
gradebook-look_again = To look at again ({$n})
gradebook-right_group = Right ({$n})
gradebook-assignment_feedback = Teacher feedback on this assignment
gradebook-question_feedback = Teacher feedback on question { $n }
gradebook-details = Dates and time spent
gradebook-enter_number = Enter a number. For 8 out of 10, type 8.
gradebook-above_maximum = Above full credit.
gradebook-not_graded = Not graded yet
gradebook-to_grade = To grade
gradebook-more_for = More for question { $n }
gradebook-graded_of = { $total ->
    [one] { $done } of 1 question graded.
   *[other] { $done } of { $total } questions graded.
}
gradebook-more = More about this work
gradebook-add_general = Feedback on the whole assignment
gradebook-back_waiting = Back to Grade work
gradebook-grade_next = Next: { $name }
gradebook-save_next = Save and next
gradebook-save_stay = Save and stay here
gradebook-still_to_grade = Still to grade
gradebook-give_score = Give a score first
gradebook-n_blank = { $n ->
   [one] 1 answer still needs a score
   *[other] { $n } answers still need a score
    }
gradebook-skip = Skip
gradebook-enter_action = Enter in score box: { $action }
gradebook-enter_saves = Enter in score box saves changes
gradebook-save_comment = In feedback, Ctrl or ⌘ + Enter saves without moving on
gradebook-feedback_score = If you save feedback with no score, this answer will be graded at { $n }.
gradebook-feedback_parts = Saving feedback marks the whole answer graded. Blank scores keep their current points.
gradebook-or_type = or type a score
gradebook-score_for = Score for question { $n }
gradebook-n_not_saved = { $n ->
   [one] 1 change not saved
   *[other] { $n } changes not saved
    }
gradebook-not_a_number = A score is not a number
gradebook-undo = Undo
gradebook-undo_ask = { $n ->
   [one] Undo this change? What you typed will be gone.
   *[other] Undo all { $n } changes? What you typed will be gone.
    }
gradebook-waited = { $n } seconds so far.
gradebook-retry_here = “Try again” soon
gradebook-retry_in = Retry in { $n } s if needed.
gradebook-retry_soon = If saving takes { $n } seconds, you can choose Try again.
gradebook-slow = Slow connection. Your score is kept on this page until it is saved.
gradebook-saving_score = { $n ->
   [one] Saving { $name }’s score
   *[other] Saving { $name }’s scores
    }
gradebook-saving_changes = Saving the changes for { $name }
gradebook-no_changes = No changes yet
gradebook-saved_was = Saved { $name }. Score in gradebook: { $score }.
gradebook-change_score = Change this score
gradebook-right = Right
gradebook-all_right = All { $n } right.
gradebook-wrong = Wrong
gradebook-partly = Partly right
gradebook-unanswered = Not answered
gradebook-answered = Answered
gradebook-not_turned_in = Not turned in
gradebook-leave_ask = Save your changes?
gradebook-leave_stay = Stay
gradebook-leave_drop = Leave without saving
gradebook-leave_saving = Still saving
gradebook-leave_saving_body = If you leave now, the score may not be saved.
gradebook-leave_wait = Keep waiting
gradebook-leave_anyway = Leave anyway
gradebook-leave_bad = A score is not a number
gradebook-leave_bad_body = It cannot be saved until it is.
gradebook-leave_fix = Stay and fix it
gradebook-next_student = Next student
gradebook-saved_score = Saved. Score in gradebook: { $score }
gradebook-out_of = of { $n }
gradebook-gb_score = Score in gradebook
gradebook-override = Override score
gradebook-overridden = overridden by the teacher
gradebook-assess_excused = This assignment has been excused.
gradebook-multi_ip = Opened from more than one internet address. That can be shared work, or just a change from wifi to mobile data.
gradebook-multi_ip_blocked = { $n } attempt(s) to open it from another session were blocked.
gradebook-unexcuse = Stop excusing it
gradebook-view_as_stu = View as student
gradebook-print = Print version
gradebook-filters = Filters and options
gradebook-hide = Hide
gradebook-hide_perfect = Full score before penalties
gradebook-hide_100 = Full score after penalties
gradebook-hide_nonzero = Part of the points before penalties
gradebook-hide_zero = Score of 0
gradebook-hide_fb = Questions with feedback
gradebook-hide_nowork = Questions without shown work
gradebook-hide_unans = Questions not answered
gradebook-quick_grade = Quick grade
gradebook-saving = Saving…
gradebook-saved = Saved
gradebook-save_fail = Not saved. Check your connection, then try again.
gradebook-clear_completely_msg = Delete all attempts, as if the student never started. If they start again, they get new versions of all questions.
gradebook-clear_all_work_msg = Delete all of the student’s work, but keep the last version of each question.
gradebook-clear_attempt_regen_msg = Delete this attempt. If the student tries again, they get new versions of all questions.
gradebook-clear_attempt_msg = Delete the work on this attempt. The student can do it again with the same questions.
gradebook-clear_qver_regen_msg = Delete this version of the question.
gradebook-clear_qver_regen_msg2 = Delete the student’s work on this version, and make a new version of the question.
gradebook-clear_qver_msg = Delete the student’s work on this version of the question, but keep the version.
gradebook-clear_warning = This deletes the student’s work for good. You can’t undo it.
gradebook-unsaved_warn = Switching attempts will discard all unsaved changes for this student.
gradebook-unsaved_question = Switching versions will discard unsaved changes to this question. Your other edits will stay.
gradebook-discard_switch = Discard and switch
gradebook-switch_retry = Your last save may have reached the gradebook. Save again to confirm your changes before switching.
gradebook-switch_fix = Your last save may have reached the gradebook. Correct the invalid score and save again before switching.
gradebook-unsubmitted = This attempt has not been turned in.
gradebook-show_tries = Show all tries
gradebook-show_penalties = Show penalties
gradebook-show_autosaves = Show answers not turned in
gradebook-all_tries = All tries
gradebook-part_n = Part {$n}
gradebook-try_n = Try {$n}
gradebook-autosaves = Answers not turned in
gradebook-autosave_info = The student entered these answers but has not turned them in, so they do not count yet.
gradebook-autosave_byassess = They get a score when the attempt is turned in.
gradebook-has_autosaves = This student has answers that are not turned in, so they have no score.
gradebook-score_autosaves = Score them now
gradebook-view_edit = See or edit the question
gradebook-show_all_ans = Show all answers
gradebook-show_all_work = Show all work
gradebook-no_versions = There is no attempt to look at yet.
gradebook-minutes = minutes
gradebook-avail_never = Your teacher has hidden this grade.
gradebook-avail_manual = Your teacher has not released this grade yet.
gradebook-avail_after_take = You will see this after you turn in an attempt.
gradebook-avail_after_due = You will see this after the due date.
gradebook-avail_after_lp = You will see this once LatePasses can no longer be used.
gradebook-latepass_blocked_practice = The student can’t use a LatePass, because they opened this assignment for practice.
gradebook-latepass_blocked_gb = The student can’t use a LatePass, because they opened this assignment from their grades.
gradebook-latepass_blocked_lpcutoff = The student can’t use a LatePass, because the last day to use one has passed.
gradebook-latepass_blocked_courseend = The student can’t use a LatePass, because the class has ended.
gradebook-latepass_blocked_pastdue = The student can’t use a LatePass, because this assignment takes them only before its due date.
gradebook-latepass_blocked_toolate = The student can’t use a LatePass, because it is too long past the due date.
gradebook-latepass_blocked_toofew = The student does not have enough LatePasses.
gradebook-clear_latepass_block = Let them use a LatePass
gradebook-showwork = Show work
gradebook-hidework = Hide work
gradebook-nowork = No work added
gradebook-workon = Students can show their work
gradebook-show_excused = Show what this excused
gradebook-hide_excused = Hide what this excused
gradebook-excused_list = This score excused the student from:
gradebook-show_endmsg = Show the closing message
gradebook-hide_endmsg = Hide the closing message
gradebook-has_timeext = Has a {$n} minute time limit extension available
gradebook-used_timeext = Used a {$n} minute time limit extension
gradebook-attemptext = More attempts given: {$n}
gradebook-preview_files = Show all files
gradebook-introtexts = Text before and between questions
gradebook-floating_scoreboxes = Keep the score boxes in view
gradebook-sidebyside = Question and work side by side
gradebook-no_edit = This page is view only. You can’t change answers here.
gradebook-activitylog = Activity log
gradebook-nextq = Next question
gradebook-prevq = Previous question
gradebook-oneatatime = One question at a time
gradebook-a11yalt = Accessible alternative
gradebook-set_as_last = Make this the last attempt
gradebook-save_before_clear = Save your changes before deleting work.
gradebook-confirm_delete = Delete work
gradebook-save_before_move = Save your changes before moving this attempt.
gradebook-order_unknown = The connection was interrupted. Reload the attempts to see which one counts before grading.
gradebook-refresh_attempts = Reload attempts
gradebook-setaslast_warn = This makes it the last attempt, so it is the one that counts.
gradebook-manualstatus0 = The student can’t see this grade yet
gradebook-manualbutton0 = Release grade
gradebook-manualstatus1 = The student can see this grade
gradebook-manualbutton1 = Hide the grade again
gradebook-release_on_save = Show the student this grade once it is saved
gradebook-attempt_score = Score on this attempt
gradebook-scoredirty = Changes not saved are not in it

# Work
work-add = Add work
work-hide = Hide work entry
work-noquestions = No questions require work
work-save = Save work
work-duein = Add your work by {$date}
work-save_continue = Save work and continue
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
regions-aheader = Assignment info

# Links
links-settings = Settings
links-questions = Questions

# LatePass reasons
latepass-reason0 = LatePasses are not enabled.
latepass-reason2 = LatePasses cannot be used because it is past the LatePass cutoff time.
latepass-reason3 = LatePasses cannot be used because this assignment is due on or after the day the class ends.
latepass-reason4 = LatePasses had to be used before the due date.
latepass-reason5 = It is too long past the due date to open this again with LatePasses.
latepass-reason6 = You do not have enough LatePasses to open this assignment again.
latepass-reason7 = LatePasses cannot be used because you opened this assignment for practice.
latepass-reason8 = LatePasses cannot be used because you opened this assignment from your grades.
latepass-reason9 = LatePasses cannot be used because you are out of attempts.
latepass-reason10 = LatePasses cannot be used because the late penalty is already 100% or more.
`;window.stemWords=(function(){function e(e){return typeof window._==`function`?window._(e):e}function t(e,t,n){var r=t>0?Math.round(1e8*e/t)/1e6:0,i=Math.round(r);return[5*Math.ceil(r/5)].concat(n||[]).forEach(function(e){r<e&&e<=i&&(i=Math.floor(r))}),i+`%`}function n(e){return isNaN(e)||e===``||e===null?e:Math.round(e*1e3)/1e3}function r(t,r){return isNaN(t)?String(t):e(`%1 of %2`).replace(`%1`,n(t)).replace(`%2`,n(r))}function i(e,n,i){return r(e,n)+(n>0&&!isNaN(e)?` (`+t(e,n,i)+`)`:``)}return{percent:t,points:r,score:i}})();var ud={install(e){let{score:t,points:n,percent:r}=window.stemWords;Object.assign(e.config.globalProperties,{$score:t,$points:n,$percent:r})}},dd=new uu(`en`);dd.addResource(new Fu(ld));var fd=sd({bundles:[dd]});async function pd(e){let t=await Rl(Object.assign({"./locales/de.ftl":()=>vl(()=>import(`./de.js?v=Bb3VFY0v`),[],import.meta.url),"./locales/en.ftl":()=>vl(()=>Promise.resolve().then(()=>cd),void 0,import.meta.url)}),`./locales/${e}.ftl?raw`,3),n=new uu(e);n.addResource(new Fu(t.default)),fd.bundles=[n,dd]}var md=document.getElementsByTagName(`html`)[0].getAttribute(`lang`).substring(0,2);md!==`en`&&pd(md);export{$t as $,sr as A,Hn as B,Cs as C,Ns as D,Bo as E,q as F,ei as G,Tn as H,ja as I,Zr as J,ti as K,Y as L,J as M,Ca as N,js as O,X as P,Wt as Q,wr as R,xs as S,bs as T,K as U,Ia as V,Vn as W,Rn as X,Kn as Y,zn as Z,cc as _,bl as a,A as at,So as b,dl as c,Kc as d,Gt as et,Bc as f,fc as g,_c as h,Ol as i,me as it,ao as j,U as k,el as l,Fc as m,ud as n,rn as nt,yl as o,Ic as p,Yr as q,Ll as r,k as rt,vl as s,fd as t,en as tt,Xc as u,sc as v,ws as w,Ls as x,Bs as y,oo as z};