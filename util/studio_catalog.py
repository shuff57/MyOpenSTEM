"""Project verSHion's typed registry into the existing Studio catalog format.

Run util/studio_figures.py for the pinned figure workflow. The retired
BINARY BOOK_DOCS command parsed help text and could overwrite both libraries.
"""

import json
import math
import re
from decimal import Decimal

from studio_figure_build import SCHEMA

# Studio's existing subject filters are more granular than the upstream tabs.
# New figures inherit their own registry subject, even if the order changes.
GROUPS = {
    'Algebra 1 / IM1': 'coordinate-grid mapping-diagram slope-triangle sequences-series table-of-values',
    'Geometry': ('composite-shape number-line triangle rectangle parallelogram trapezoid kite regular-polygon '
                 'angles parallel-lines prism cylinder pyramid cone sphere geometry-diagram polar-grid '
                 'direction-field circle right-triangle-trig complex-plane transformations triangle-centres '
                 'segment-addition protractor solid-net'),
    'Statistics': ('box-plot histogram venn-diagram two-way-table stem-and-leaf scatterplot probability-tree '
                   'normal-curve dot-plot residual-plot confidence-interval discrete-distribution '
                   'sampling-distribution rejection-region chi-square-table frequency-table pie-chart bar-chart ogive'),
    'Measurement': 'ruler-reading',
    'Calculus': 'tangent-secant-lines riemann-sums polar-parametric slope-fields derivative-graphs limits-discontinuities',
    'Precalculus': 'sine-cosine unit-circle conic-sections',
    'Middle school math': 'fraction-models base-ten-blocks',
    'Astronomy': 'moon-seasons hr-diagram',
    'Environmental science': 'climate-graph',
    'Earth science': 'population-pyramid grid-reference map-scale',
    'Financial math': 'break-even time-value loan-amortisation org-chart swot marketing-funnel',
    'Language arts': 'plot-arc organiser timeline cause-effect family-tree sentence-diagram structure-chart',
    'Health': 'food-plate heart-zones court-layout',
    'Anatomy': 'body-map brain-regions',
    'Engineering': 'block-diagram free-body gear-train orthographic',
    'Art': 'colour-wheel perspective-grid',
    'Psychology': 'maslow',
    'Science': 'experiment-flow science-comparison science-callouts',
}
SUBJECT = {key: group for group, keys in GROUPS.items() for key in keys.split()}
EDITOR = dict(float='number', int='integer', bool='bool', text='text', choice='choice', color='color',
              long='multiline', list='multiline', data='multiline')
RESERVED = ('shelf-', 'native-', 'studio-', 'vs-')


def encode(data):
    return json.dumps(data, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode()


def read(path):
    def unique(pairs):
        obj = dict(pairs)
        if len(pairs) != len(obj):
            raise ValueError(f'Duplicate JSON key in {path.name}')
        return obj
    return json.loads(path.read_bytes(), object_pairs_hook=unique)


def valid(value, kind):
    name = kind['type']
    if name == 'bool':
        return type(value) is bool
    if name in ('float', 'int'):
        return (type(value) in (int, float) and (name == 'float' or type(value) is int)
                and math.isfinite(value) and kind['min'] <= value <= kind['max'])
    if not isinstance(value, str):
        return False
    if name == 'choice':
        return value in kind['options']
    if name == 'color':
        return bool(re.fullmatch('#[a-fA-F0-9]{6}', value))
    return len(value) <= (500 if name == 'text' else 24000)


def field(param):
    kind = dict(param['kind'])
    name, default = kind['type'], param['default']
    if not all(isinstance(param[k], str) for k in ('key', 'hint', 'label')):
        raise ValueError('Expected text field metadata')
    if name not in EDITOR:
        raise ValueError(f'Unrecognized parameter kind {name}')
    limits = ''
    if name in ('float', 'int'):
        if not all(type(kind[k]) in (int, float) and math.isfinite(kind[k]) and
                   (name == 'float' or type(kind[k]) is int) for k in ('min', 'max')):
            raise ValueError('Invalid numeric bounds')
        limits = '..'.join(format(Decimal(str(kind[k])), 'f').removesuffix('.0') for k in ('min', 'max'))
        if name == 'float' and not (math.isfinite(kind['step']) and kind['step'] >= 0):
            raise ValueError('Invalid slider step')
    elif name == 'choice':
        options = kind['options']
        if (not isinstance(options, list) or not options or not all(isinstance(v, str) for v in options)
                or len(set(options)) != len(options)):
            raise ValueError('Invalid choice list')
        limits = ' | '.join(options)
    elif name == 'bool':
        limits = 'true/false'
    elif name == 'color':
        if not isinstance(kind['palette'], list) or not all(valid(color, kind) for color in kind['palette']):
            raise ValueError('Invalid color palette')
        limits = ' | '.join(kind['palette'])
    elif name == 'data':
        n = kind['columns']
        if type(n) is not int or n < 1:
            raise ValueError('Invalid number of data columns')
        limits = {1: 'comma separated', 2: 'one x, y per line'}.get(n, f'{n} numbers per row')
    if not valid(default, kind):
        raise ValueError(f"Invalid opening value for {param['key']}")
    if param['hint']:
        kind['hint'] = param['hint']
    # Keep the existing search/import tuple, including the raw upstream label.
    # Its fifth entry carries the structured controls losslessly.
    return [param['label'], EDITOR[name], limits, default, kind]


def project(rows):
    figures = {}
    for row in rows:
        slug = row['id']
        if (not re.fullmatch('[a-z0-9-]{1,90}', slug) or slug.startswith(RESERVED)
                or slug == 'constructor' or slug in figures or row['version'] != SCHEMA or not row['params']):
            raise ValueError(f'Unsupported schema, duplicate or invalid figure {slug}')
        params = {}
        for param in row['params']:
            key = param['key']
            if (not re.fullmatch('[a-zA-Z_][a-zA-Z_0-9]*', key) or key in params
                    or key in ('__proto__', 'prototype', 'constructor')):
                raise ValueError(f'Duplicate or invalid field {slug}.{key}')
            params[key] = field(param)
        for key, label in row['labels'].items():
            if not isinstance(label, str) or not label.strip():
                raise ValueError(f'Invalid contextual label {slug}.{key}')
            params[key][4]['display'] = label
        for key, before, after in row['student']:
            meta = params[key][4]
            if 'student' in meta or not isinstance(before, list) or not all(valid(v, meta) for v in [*before, after]):
                raise ValueError(f'Invalid student rule for {slug}.{key}')
            meta['student'] = [before, after]
        figures[slug] = [row['title'], SUBJECT.get(slug, row['subject']), row['blurb'], params]
    if not figures:
        raise ValueError('Empty figure registry')
    return figures


def compatible(existing, updated):
    # A new pin must not silently strand saved specs. Handle a breaking
    # change with an explicit migration and tests before regenerating.
    for slug, row in existing.items():
        if slug not in updated:
            raise ValueError(f'Missing previously installed figure {slug}')
        for key, old in row[3].items():
            new = updated[slug][3].get(key)
            if not new or old[1] != new[1] or not valid(old[3], new[4]):
                raise ValueError(f'Missing or incompatible setting {slug}.{key}')
            if len(old) > 4 and (old[4]['type'] != new[4]['type'] or
                                old[4].get('columns') != new[4].get('columns')):
                raise ValueError(f'Changed parameter format {slug}.{key}')
            if len(old) > 4 and old[3] != new[3]:
                raise ValueError(f'Changed opening value for sparse saved diagrams {slug}.{key}')
            if old[1] == 'choice':
                options = old[4]['options'] if len(old) > 4 else old[2].split(' | ')
                if set(options) - set(new[4]['options']):
                    raise ValueError(f'Removed choices for {slug}.{key}')
            if old[1] in ('number', 'integer'):
                lo, hi = map(float, old[2].split('..'))
                if lo < new[4]['min'] or hi > new[4]['max']:
                    raise ValueError(f'Narrower range for {slug}.{key}')


def editable(catalog):
    return {key: row for key, row in catalog['figures'].items() if not key.startswith(('shelf-', 'native-'))}


if __name__ == '__main__':
    raise SystemExit('Use python3 util/studio_figures.py --help for verSHion. Refresh bookSHelf independently.')
