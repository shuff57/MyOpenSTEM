// Compare both sets of public response players without touching a live site.
// Only the diagram bank originates in this repository. Other players are
// already checked by the editor build and should be changed at both ends.
import {readFileSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

const [book,mode]=process.argv.slice(2);
if (!book || !['--check','--copy-labels'].includes(mode))
    throw Error('Use node util/sync-figure-players.mjs ../bookSHelf --check or --copy-labels');
const root=fileURLToPath(new URL('../',import.meta.url));
const plugin=resolve(book,'scripts/workflows/templates/plugins/figure-lab');
for (const [a,b] of [
    ['assessment/libs/figureangle.js','figureangle.js'],
    ['assessment/libs/figuremolecule.js','figuremolecule.js'],
    ['assessment/libs/figuregrid.js','figuregrid.js'],
    ['assessment/libs/figurepoints.js','figurepoints.js'],
    ['assessment/libs/figuresegments.js','figuresegments.js'],
    ['assessment/libs/figuretarget.js','figuretarget.js'],
    ['javascript/stemstudio-labels.js','figurelabels.js']
]) {
    const from=readFileSync(resolve(root,a));
    const path=resolve(plugin,b);
    if (mode==='--copy-labels' && b==='figurelabels.js') writeFileSync(path,from);
    if (!readFileSync(path).equals(from)) throw Error('Different learner controls in '+a+' and '+b);
}
console.log('Book and assessment use the same seven response players.');
