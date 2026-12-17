"""Build teacher figure and curriculum index from local verSHion and bookSHelf checkouts.
Run with python3 util/studio_catalog.py BINARY BOOK_DOCS
"""
import hashlib, json, os, re, subprocess, sys
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
import base64
from playwright.sync_api import sync_playwright
from bs4 import BeautifulSoup

binary, docs = sys.argv[1], Path(sys.argv[2])
dest = Path(__file__).resolve().parents[1] / 'img/studio'
dest.mkdir(exist_ok=True)
catalog = subprocess.check_output([binary], env=dict(os.environ, VERSHION_FIGURE_CATALOG='1'), text=True)
groups = {'free-body-diagram':'Physics','population-growth':'Biology','volume-reading':'Chemistry',
          'coordinate-grid':'Geometry','box-plot':'Statistics','mapping-diagram':'Algebra 1 / IM1',
          'ruler-reading':'Measurement','tangent-secant-lines':'Calculus','geometry-diagram':'Geometry',
          'energy-bar-chart':'Physics','histogram':'Statistics','logic-circuit':'Computing',
          't-account':'Accounting','supply-demand':'Economics','earth-cycles':'Earth science',
          'music-staff':'Music','break-even':'Financial math','plot-arc':'Language arts',
          'food-plate':'Health','block-diagram':'Engineering','colour-wheel':'Art',
          'maslow':'Psychology','experiment-flow':'Science','conic-sections':'Precalculus','limits-discontinuities':'Calculus'}
extra={'molecular-structure':'Chemistry','lewis-vsepr':'Chemistry','lab-apparatus':'Chemistry',
       'science-comparison':'Science','science-callouts':'Science','dna-feature-map':'Biology',
       'pathway-process':'Biology','feynman-diagram':'Physics',
       'moon-seasons':'Astronomy','hr-diagram':'Astronomy','body-map':'Anatomy','brain-regions':'Anatomy',
       'climate-graph':'Environmental science','table-of-values':'Algebra 1 / IM1','coordinate-grid':'Algebra 1 / IM1',
       'slope-triangle':'Algebra 1 / IM1','sequences-series':'Algebra 1 / IM1','sine-cosine':'Precalculus',
       'unit-circle':'Precalculus','fraction-models':'Middle school math','base-ten-blocks':'Middle school math'}
figures={}
for block in re.split(r'(?m)(?=^[\w-]+ - )', catalog.strip()):
    if not block: continue
    header, description, *lines = block.splitlines()
    key,title=header.split(' - ',1)
    if key in groups: subject=groups[key]
    params={}
    for line in lines:
        match=re.match(r'  (\w+) \((.*)\): (integer|number|choice|bool|text|color|(?:multi-line|list|numbers|pairs|rows) text) (.*?), default (.*)',line)
        if not match: continue
        name,label,kind,limits,value=match.groups()
        if kind.endswith(' text'): kind='multiline'

        try: default=json.JSONDecoder().raw_decode(value)[0]
        except ValueError: raise ValueError(line)
        params[name]=[label,kind,limits,default]
    figures[key]=[title,extra.get(key,subject),description,params]

def render(key):
    target=dest/(key+'.png')
    subprocess.run([binary],env=dict(os.environ,VERSHION_RENDER_FIG=key,VERSHION_OUT=str(target)),check=True,timeout=20)
if '--reuse-renders' not in sys.argv:
    with ThreadPoolExecutor(6) as pool: list(pool.map(render,figures))
(dest/'sources').mkdir(exist_ok=True)
play=sync_playwright().start()
browser=play.chromium.launch()
page=browser.new_page()
sections=[]
for index in sorted(docs.glob('shelf/*/index.html')):
    units=json.loads(re.search(r'^const UNITS = (.*?);\s*$',index.read_text(),re.M)[1])
    for chapter, name, entries, *_ in units:
        for section in entries:
            if not section.get('read'): continue
            source=(index.parent/section['read']).resolve()
            if not source.is_file() or not source.is_relative_to(docs.resolve()): continue
            soup=BeautifulSoup(source.read_text(),'html.parser')
            objectives=[li.get_text(' ',strip=True) for li in soup.select('.learning-objectives li')]
            course=index.parent.name.replace('-',' ').title()
            ids=[]
            for svg in soup.select('svg[role="img"]'):
                if not svg.get('viewbox') or svg.find(['script','foreignobject','image']): continue
                svg['viewBox']=svg.attrs.pop('viewbox')
                for el in svg.find_all(True):
                    if el.name=='lineargradient': el.name='linearGradient'
                    if el.name=='clippath': el.name='clipPath'
                raw=str(svg)
                if re.search(r'(?:href=.|url\(\s*)[^#]',raw,re.I) or '@import' in raw: continue
                key='shelf-'+hashlib.sha256(raw.encode()).hexdigest()[:20]
                # Freeze the book's authored reduced-motion layout in both PNG and editor.
                raw=re.sub(r'@media\s*\(prefers-reduced-motion:\s*reduce\)', '@media all', raw)
                title=svg.get('aria-label') or (svg.title.get_text(strip=True) if svg.title else section['title'])
                try:
                    x,y,w,h=map(float,svg['viewBox'].replace(',',' ').split())
                    if not (w>100 and 0.1<h/w<4): continue
                    data, xml=page.evaluate("""async ([raw, ratio]) => {
                        const svg=new DOMParser().parseFromString(raw, 'text/html').querySelector('svg');
                        const canvas=document.createElement('canvas');
                        canvas.width=900; canvas.height=Math.round(900*ratio);
                        svg.setAttribute('width',canvas.width); svg.setAttribute('height',canvas.height);
                        const img=new Image();
                        img.src='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(new XMLSerializer().serializeToString(svg));
                        await img.decode();
                        canvas.getContext('2d').drawImage(img,0,0);
                        return [canvas.toDataURL().split(',')[1],new XMLSerializer().serializeToString(svg)];
                    }""", [raw,h/w])
                    (dest/(key+'.png')).write_bytes(base64.b64decode(data))
                    (dest/'sources'/(key+'.json')).write_text(json.dumps(xml,ensure_ascii=False))
                except Exception as error:
                    print(source.name,error); continue
                ids.append(key)
                figures[key]=[title[:200],course,section['num']+' '+section['title'],{}]
            sections.append([course,str(chapter)+' · '+name,section['num']+' '+section['title'],objectives,ids])
(dest/'catalog.json').write_text(json.dumps(dict(figures=figures,sections=sections),ensure_ascii=False,separators=(',',':')))
browser.close()
play.stop()
print(len(figures),len(sections))
