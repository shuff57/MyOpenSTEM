"""Exercise native isotope rendering, actual form submission and grading offline."""
import base64
import json
import os
from pathlib import Path
import subprocess

from playwright.sync_api import sync_playwright


ROOT = Path(__file__).resolve().parents[1]
PHP = """<?php
define('SIM_NAME','chemistry');
require 'tests/sim_engine.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once 'includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('i',32)];
$item=['type'=>'table','points'=>3,'prompt'=>'Complete the table.', 'table'=>['rows'=>[
    ['Row','Isotope'],['A',['answer'=>'³⁶Cl']],['B',['answer'=>'³⁶₁₇Cl⁻']],['C',['answer'=>'⁴⁰₂₀Ca²⁺']]]]];
$q=stemStudioCompileQuestion($item,true);
"""


def php(code):
    return json.loads(subprocess.check_output(
        [os.environ.get('PHP_BIN', 'php')], input=(PHP + code).encode(), cwd=ROOT))


def score(data):
    payload = base64.b64encode(json.dumps(data).encode()).decode()
    return php(f"$_POST=json_decode(base64_decode('{payload}'),true);"+"""
        $result=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
        if ($result['errors']) throw new RuntimeException(json_encode($result['errors']));
        echo json_encode($result['raw'],JSON_THROW_ON_ERROR);
    """)


fixture = php("""
    $render=stemStudioRender($DBH,$q,7,true,false);
    echo json_encode(['html'=>$render['html'],'params'=>$render['jsparams']],JSON_THROW_ON_ERROR);
""")
assert all(fixture['params'][str(i)]['calcformat'] == 'isotopesymbol' for i in range(1000, 1003))
sources = ['javascript/drawing.js', 'javascript/AMhelpers2.js', 'javascript/eqntips.js',
           'mathquill/AMtoMQ.js', 'mathquill/mqeditor.js', 'mathquill/mqedlayout.js']
with sync_playwright() as playwright:
    browser = playwright.chromium.launch()
    for scripts in (sources, ['javascript/assess2_min.js']):
        page = browser.new_page()
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.route('**/*', lambda route: route.abort())
        page.set_content('<div id="questionwrap0">' + fixture['html'] + '</div>'
                         '<div id="ehdd" style="display:none"><span id="ehddtext"></span></div>'
                         '<div id="eh"></div>')
        page.evaluate("window._ = s => s; window.callbackstack = {};")
        for path in ['javascript/jquery.min.js', 'javascript/general.js', 'mathquill/mathquill.min.js', *scripts,
                     'javascript/assess2supp.js']:
            page.add_script_tag(path=ROOT / path)
        page.evaluate("""params => {
            allJsParams[0] = params;
            imathasAssess.init(params, false, document.getElementById('questionwrap0'));
        }""", fixture['params'])
        cases = [
            (['³⁶Cl', '³⁶₁₇Cl⁻', '⁴⁰₂₀Ca²⁺'], [1, 1, 1]),
            (['^36Cl', '^36_17Cl-', '40Ca^2+'], [1, 1, 1]),
            (['^3^6Cl', '³⁶₁₆Cl⁻', '⁴⁰₂₀Ca²⁻'], [0, 0, 0]),
        ]
        for values, expected in cases:
            for index, value in enumerate(values, 1000):
                page.locator(f'#qn{index}').fill(value)
            submitted = page.evaluate('Object.fromEntries(dopresubmit(0, true))')
            assert [submitted[f'qn{i}'] for i in range(1000, 1003)] == values, submitted
            assert score(submitted) == expected, submitted
        # The other notation hints use the same literal input path. Ordinary
        # strings still need the usual math normalization.
        normalized = page.evaluate("""() => {
            return ['isotopemass','isotopesymbol','isotopesuper','isotopenuclear','isotopeformat',''].map(format => {
                allJsParams[0][1000].calcformat = format;
                return imathasAssess.preSubmitString('qn1000', '³⁶Cl');
            });
        }""")
        assert normalized == ['³⁶Cl'] * 5 + ['^3^6Cl'], normalized
        assert not errors, errors
        page.close()
    browser.close()
print('Isotope form submission and grading passed with source and production scripts.')
