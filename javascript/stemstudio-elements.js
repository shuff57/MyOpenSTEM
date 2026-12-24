import {holdApproval} from './stemstudio-approval-holds.js?v=1';

// Atomic numbers follow the order of the native periodic table. Reuse
// these symbols when checking the ownership of balance coefficients.
export const elementSymbols=new Map(('H He Li Be B C N O F Ne Na Mg Al Si P S Cl Ar K Ca Sc Ti V Cr Mn Fe Co Ni Cu Zn Ga Ge As Se Br Kr '+
    'Rb Sr Y Zr Nb Mo Tc Ru Rh Pd Ag Cd In Sn Sb Te I Xe Cs Ba La Ce Pr Nd Pm Sm Eu Gd Tb Dy Ho Er Tm Yb Lu '+
    'Hf Ta W Re Os Ir Pt Au Hg Tl Pb Bi Po At Rn Fr Ra Ac Th Pa U Np Pu Am Cm Bk Cf Es Fm Md No Lr '+
    'Rf Db Sg Bh Hs Mt Ds Rg Cn Nh Fl Mc Lv Ts Og').split(' ').map((symbol,i)=>[symbol,i+1]));

const arrows = /->|⇒|\\(?:longrightarrow|rightarrow|to)/g;
const digits = (text,alphabet)=>[...text].map(c=>alphabet.indexOf(c)).join('');
const term = /\^\d{1,3}\s*_(\d{1,3})\s*([A-Z][a-z]?)(?![a-zA-Z])/g;

// Mirror stemStudioDecayElementConflict. Inspect only a reference equation
// or the missing term. A teacher's explanation can cite a counterexample.
// Return an editor location only. No private answer enters the review map.
export function decayConflict(item) {
    if (!item?.worksheetImport || !['essay','multipart'].includes(item.type) ||
        typeof item.prompt!=='string' || !/\bdecay\b/iu.test(item.prompt)) return;
    const fill=/(?:_{2,}|\[blank\])/i.test(item.prompt) && item.prompt.replace(arrows,'→').includes('→');
    const keys=[item.referenceKey,...(Array.isArray(item.parts)?item.parts.map(p=>p?.referenceKey):[])];
    for (const [i,key] of keys.entries()) {
        if (typeof key!=='string') continue;
        const text=key.replace(arrows,'→').replace(/\\(?:mathrm|text)\{([A-Z][a-z]?)\}/g,'$1')
            .replace(/([_^])\{(\d{1,3})\}/g,'$1$2')
            .replace(/[⁰¹²³⁴⁵⁶⁷⁸⁹]+/gu,d=>'^'+digits(d,'⁰¹²³⁴⁵⁶⁷⁸⁹'))
            .replace(/[₀-₉]+/gu,d=>'_'+digits(d,'₀₁₂₃₄₅₆₇₈₉'));
        for (const line of text.split(/[\n\r\v\f\u0085\u2028\u2029]/u)) {
            for (const match of line.matchAll(term)) {
                const symbol=match[2];
                if (!elementSymbols.has(symbol) || elementSymbols.get(symbol)===Number(match[1])) continue;
                const left=line.slice(0,match.index), right=line.slice(match.index+match[0].length);
                const inEquation=line.includes('→') ?
                    /[→+]\s*(?:\{\})?$/.test(left) || /^\s*→/.test(right) :
                    fill && /^\s*(?:\{\})?$/.test(left) && /^\s*(?:;\s*(?:alpha|beta)(?:\s+decay)?)?\.?\s*$/i.test(right);
                if (inEquation) return i ? {field:'referenceKey',part:i-1} : {field:'referenceKey'};
            }
        }
    }
}

export function decayReview({item,review,approval,node,clearReview}) {
    let notice;
    function refresh() {
        const conflict=decayConflict(item);
        holdApproval(approval,'decay',!!conflict);
        if (!conflict) {
            notice?.remove();
            notice=null;
            return;
        }
        if (item.approved || item.verified || item.answerVerified || item.answerSeal || approval.checked) clearReview();
        if (!notice) {
            notice=node('p',null);
            notice.className='studio-error';
            notice.setAttribute('role','status');
            approval.parentElement.before(notice);
        }
        const prefix=conflict.part===undefined?'':'Part '+(conflict.part+1)+' · ';
        const text=prefix+'Check the teacher reference. An atomic number and element symbol disagree in the decay equation.';
        if (notice.textContent!==text) notice.textContent=text;
    }
    refresh();
    return refresh;
}
