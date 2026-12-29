// Classic dedicated worker, using the Speech Rule Engine shipped with
// MathJax. Keep the engine and its dictionaries on the same local origin.
self.maps = new URL('./mathjax4/sre/mathmaps', self.location).href;
self.addEventListener('message', event => {
    // The bundled worker also listens for its own MathJax command protocol.
    // This private worker receives only KaTeX presentation MathML.
    event.stopImmediatePropagation();
    const speech = event.data.map(math => {
        try { return self.SRE.toSpeech(math); }
        catch { return ''; }
    });
    self.postMessage({cmd: 'Worksheet', speech});
});
importScripts('./mathjax4/sre/speech-worker.js');
