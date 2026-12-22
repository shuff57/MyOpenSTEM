#!/bin/bash
set -eo pipefail

declare -a filename
filename[0]=javascript/drawing
filename[1]=javascript/AMhelpers2
filename[2]=javascript/eqntips
filename[3]=mathquill/AMtoMQ
filename[4]=mathquill/mqeditor
filename[5]=mathquill/mqedlayout
filename[6]=javascript/mathparser
filename[7]=javascript/ASCIIMathML
filename[8]=javascript/ASCIIsvg
filename[9]=javascript/ASCIIMathTeXImg
filename[10]=javascript/rubric

# Ship the same board as the teacher preview. Submitting or resuming an
# assessment must not depend on a second request for the drawing editor.
buildBoards() {
  node --input-type=module <<'JS'
import {build} from 'vite';
for (const [entry, name] of [
  ['stemstudio-sketch-board', 'imathasStudioSketch'],
  ['stemstudio-plot-board', 'imathasStudioPlot']
]) {
const [result] = await build({
  configFile: false, envFile: false, publicDir: false, logLevel: 'error',
  build: {
    write: false, minify: false,
    lib: {entry: '../../javascript/' + entry + '.js', name, formats: ['iife']}
  }
});
if (result.output.length !== 1 || !result.output[0].code) throw Error('Expected one drawing module');
process.stdout.write(result.output[0].code + '\n');
}
JS
}

for name in ${filename[@]}; do
  echo Minifying ${name}
  if [[ "$name" == javascript/drawing ]]; then
    { buildBoards && cat ../../javascript/drawing.js; } |
      ./node_modules/.bin/terser --mangle --compress --output ../../javascript/drawing_min.js
  else
    ./node_modules/.bin/terser ../../${name}.js --mangle --compress --output ../../${name}_min.js
  fi
done

rm ../../javascript/assess2_min.js
for i in {0..5}; do
  echo "adding ${filename[$i]} to assess2_min.js";
  cat ../../${filename[$i]}_min.js >> ../../javascript/assess2_min.js
done
