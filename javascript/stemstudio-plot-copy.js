// Read only the printed instruction. A private key, image or guessed sequence
// must never supply a missing point or silently remove another instruction.
import {pointsPrompt} from './stemstudio-points.js?v=1';
import {coordinatePlotCopy} from './stemstudio-coordinate-copy.js?v=4';

export function plottingCopy(item) {
    if (!item?.worksheetImport || item.type!=='essay' || typeof item.prompt!=='string') return;
    const transformed=coordinatePlotCopy(item);
    if (transformed) return transformed;
    const lines=item.prompt.trim().replace(/−/g,'-').split(/\s*\n\s*/);
    if (/^Workout$/i.test(lines[0])) lines.shift();
    if (!/^(?:Make a copy of the grid shown and then )?plot (?:the |these |the following )?(?:labelled |labeled )?points[:.]?$/i.test(lines.shift()) ||
        !lines.length || lines.length>12) return;
    const targets=[];
    let labels='', max=2, negative=false;
    for (const line of lines) {
        const row=/^(?:\(([a-l])\)\s*)?([A-Z])\s*(\$?)\(\s*(-?\d{1,2})\s*,\s*(-?\d{1,2})\s*\)\3[,.]?$/.exec(line);
        if (!row || labels.includes(row[2]) || (row[1] && row[1].charCodeAt(0)!==97+targets.length)) return;
        const x=Number(row[4]), y=Number(row[5]);
        max=Math.max(max,Math.abs(x),Math.abs(y));
        if (max>10) return;
        negative ||= x<0 || y<0;
        labels+=row[2];
        targets.push([x,y,1]);
    }
    max=Math.min(10,max+1);
    const copy={title:'Plot labelled points',type:'figurepoints',points:1,labels,targets,min:negative?-max:0,max,scoring:'point'};
    copy.prompt=pointsPrompt(copy);
    return copy;
}
