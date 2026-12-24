"""Opt-in, offline audit of the teacher's verSHion parameter controls.

  PHP_BIN=php python3 -B tests/stemstudio_catalog_edits.py --catalog
  PHP_BIN=php python3 -B tests/stemstudio_catalog_edits.py --audit-dir NEW_DIR DRAFT...

Supply original PAGE-primary/0/draft.json files. Use a private destination.
Studio's PHP runtime needs the packaged renderer. The later receipt check uses
Node and Pillow only. Keep the receipts and audit directory in trusted custody.
"""
import argparse
from base64 import b64decode
from collections import Counter
from contextlib import contextmanager
from hashlib import sha256
from io import BytesIO
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

from PIL import Image, ImageChops


ROOT = Path(__file__).resolve().parents[1]
STUDIO = re.compile(r'studio-[0-9a-f]{64}')
PAGE = re.compile(r'(\d+)-primary')


def encode(value):
    return json.dumps(value,sort_keys=True,separators=(',',':'),allow_nan=False).encode()


def digest(raw):
    return sha256(raw).hexdigest()


def controls(mode,specs=None):
    # Only the renderer process and this local pipe see private settings.
    request = b'' if specs is None else encode(specs)
    result = subprocess.run(['node',str(Path(__file__).with_suffix('.mjs')),mode],cwd=ROOT,input=request,
                            stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=60,check=True)
    return json.loads(result.stdout)


@contextmanager
def renderer():
    """Use one isolated PHP process for a batch. Never pass data as arguments."""
    command = [os.environ.get('PHP_BIN','php'),str(Path(__file__).with_suffix('.php')),'--render']
    with subprocess.Popen(command,cwd=ROOT,stdin=subprocess.PIPE,stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL) as process:
        def render(spec,reload=False):
            process.stdin.write(encode(dict(spec=spec,reload=reload))+b'\n')
            process.stdin.flush()
            line = process.stdout.readline()
            if not line:
                raise RuntimeError()
            return None if line==b'-\n' else b64decode(line.rstrip(),validate=True)
        try:
            yield render
        finally:
            process.stdin.close()
            if process.wait(timeout=30):
                raise RuntimeError()


def picture(raw):
    with Image.open(BytesIO(raw),formats=['PNG']) as im:
        if im.width*im.height>16000000 or im.n_frames!=1:
            raise ValueError()
        # Composite on the native white worksheet. Invisible RGB, transparent
        # padding and PNG metadata changes cannot establish editability.
        rgba = im.convert('RGBA')
        paper = Image.new('RGB',im.size,'white')
        visible = paper.copy()
        visible.paste(rgba,mask=rgba.getchannel('A'))
        box = ImageChops.difference(paper,visible).getbbox()
        if not box:
            raise ValueError()
        return visible,box


def changed(before,after):
    a,ab = picture(before)
    b,bb = picture(after)
    if a.size!=b.size:
        a,b = a.crop(ab),b.crop(bb)
    return a.size!=b.size or ImageChops.difference(a,b).getbbox() is not None


def load_png(folder,key):
    if not isinstance(key,str) or not STUDIO.fullmatch(key):
        raise ValueError()
    path = folder/(key+'.png')
    if path.is_symlink() or not path.is_file() or path.stat().st_size>67108864:
        raise ValueError()
    raw = path.read_bytes()
    if key!='studio-'+digest(raw):
        raise ValueError()
    return raw


def spec_for(d):
    if (not isinstance(d,dict) or not isinstance(d.get('source'),str) or d['source']=='crop'
            or any(key in d for key in ('markup','bookRecipe','pdfDrawing','pdfObjects'))
            or not re.fullmatch(r'[a-z0-9-]{1,90}',d['source'])
            or not isinstance(d.get('params'),dict) or not d['params']
            or len(encode(d['params']))>60000 or not STUDIO.fullmatch(d.get('id') or '')):
        return None
    return dict(id=d['source'],params=d['params'])


def record_for(d,base,initial,edit,edited):
    # No parameter values or text labels are written to the receipt. Rebuild
    # the one changed control from the exact saved question during validation.
    event = dict(base,id=d['id'],source=d['source'],control=edit['control'],edited=edited)
    return dict(event,binding=digest(encode([event,d,initial,edit['params']])))


def confirmed_catalog_change(diagram,evidence,draft_hash,original_dir,audit_dir):
    """Check a catalog receipt against the original question and decoded PNGs."""
    try:
        spec = spec_for(diagram)
        page = original_dir.parent.name
        pos = evidence['output']
        if (not spec or not PAGE.fullmatch(page) or original_dir.name!='0' or original_dir.is_symlink()
                or audit_dir.is_symlink() or audit_dir.resolve()==original_dir.resolve()
                or type(pos) is not int or pos<1 or type(evidence['catalog']) is not int
                or evidence['catalog']!=1 or evidence['page']!=page or evidence['draft']!=draft_hash
                or evidence['source']!=spec['id'] or evidence['id']!=diagram['id'] or 'error' in evidence):
            return False
        draft = original_dir/'draft.json'
        if draft.is_symlink():
            return False
        raw = draft.read_bytes()
        question = json.loads(raw)['questions'][pos-1]
        if digest(raw)!=draft_hash or encode(question['diagram'])!=encode(diagram):
            return False
        before = load_png(original_dir,diagram['id'])
        after = load_png(audit_dir,evidence['edited'])
        if not changed(before,after):
            return False
        plan, = controls('--edits',[dict(spec,question=question)])
        base = dict(page=page,output=pos,draft=draft_hash,catalog=1)
        return any(record_for(diagram,base,plan['initial'],edit,evidence['edited'])==evidence
                   for edit in plan['edits'])
    except (KeyError,IndexError,ValueError,TypeError,AttributeError,OverflowError,OSError,
            Image.DecompressionBombError,subprocess.SubprocessError):
        return False


def store_png(folder,raw):
    key = 'studio-'+digest(raw)
    path = folder/(key+'.png')
    if path.exists():
        if load_png(folder,key)!=raw:
            raise ValueError()
    else:
        with path.open('xb') as file:
            file.write(raw)
    return key


def replay(question,base,spec,plan,folder,audit_dir,render):
    d = question['diagram']
    if not plan:
        return dict(base,error='no controls')
    try:
        original = load_png(folder,d['id'])
    except (OSError,ValueError):
        return dict(base,error='missing image')
    if render(spec)!=original:
        return dict(base,error='original mismatch')
    initial = plan['initial']
    if initial!=spec['params'] and render(dict(id=spec['id'],params=initial))!=original:
        return dict(base,error='editor mismatch')
    for edit in plan['edits']:
        updated = dict(id=spec['id'],params=edit['params'])
        png = render(updated)
        if not png or png==original:
            continue
        try:
            if not changed(original,png):
                continue
        except (OSError,ValueError,Image.DecompressionBombError):
            continue
        if render(dict(updated,question=question),reload='studio-'+digest(png))!=png:
            return dict(base,error='reload mismatch')
        return record_for(d,base,initial,edit,store_png(audit_dir,png))
    return dict(base,error='no visible edit')


def audit(paths,destination,render):
    destination.mkdir(mode=0o700)
    counts = Counter()
    for path in paths:
        page = path.parent.parent.name
        match = PAGE.fullmatch(page)
        if (not match or path.name!='draft.json' or path.parent.name!='0' or path.is_symlink()
                or path.parent.is_symlink() or path.parent.parent.is_symlink()):
            raise ValueError()
        raw = path.read_bytes()
        questions = json.loads(raw)['questions']
        rows = [(i,q) for i,q in enumerate(questions,1) if q.get('diagram')]
        specs = [spec_for(q['diagram']) for _,q in rows]
        cards = [dict(spec,question=q) if spec else None for (_,q),spec in zip(rows,specs,strict=True)]
        plans = controls('--edits',cards) if cards else []
        with (destination/f'edit-{match[1]}.jsonl').open('xb') as ledger:
            for ((pos,q),spec,plan) in zip(rows,specs,plans,strict=True):
                base = dict(page=page,output=pos,draft=digest(raw),catalog=1)
                evidence = replay(q,base,spec,plan,path.parent,destination,render)
                ledger.write(encode(evidence)+b'\n')
                counts[evidence.get('error','confirmed')] += 1
    return counts


def catalog(render):
    """Synthetic fixtures only. Use the same draft audit as a first upload."""
    specs = controls('--catalog')
    with TemporaryDirectory(prefix='studio-edits-') as tmp:
        paths = []
        for i in range(0,len(specs),100):
            folder = Path(tmp)/f'{1+i//100}-primary'/'0'
            folder.mkdir(parents=True)
            rows = []
            for spec in specs[i:i+100]:
                image = render(spec)
                if not image:
                    raise ValueError()
                d = dict(id=store_png(folder,image),source=spec['id'],params=spec['params'],alt='Drawing')
                rows.append(dict(type='essay',points=1,prompt='Study the drawing.',diagram=d))
            path = folder/'draft.json'
            path.write_bytes(encode(dict(questions=rows)))
            paths.append(path)
        receipts = Path(tmp)/'audit'
        counts = audit(paths,receipts,render)
        # The standalone catalog check also exercises the independent receipt
        # reader, with the same page/output mapping as the strict scorer.
        for page,path in enumerate(paths,1):
            raw = path.read_bytes()
            questions = json.loads(raw)['questions']
            events = (receipts/f'edit-{page}.jsonl').read_text().splitlines()
            for q,line in zip(questions,events,strict=True):
                event = json.loads(line)
                if 'error' not in event and not confirmed_catalog_change(
                        q['diagram'],event,digest(raw),path.parent,receipts):
                    counts['confirmed'] -= 1
                    counts['receipt mismatch'] += 1
        return counts


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--catalog',action='store_true')
    parser.add_argument('--audit-dir',type=Path)
    parser.add_argument('drafts',nargs='*',type=Path)
    args = parser.parse_args()
    if not any(vars(args).values()):
        parser.print_usage()
        return 0
    if (args.catalog and (args.audit_dir or args.drafts)) or (not args.catalog and not (args.audit_dir and args.drafts)):
        return 2
    try:
        with renderer() as render:
            counts = catalog(render) if args.catalog else audit(args.drafts,args.audit_dir,render)
        n = sum(counts.values())
        print(json.dumps(dict(drawings=n,results=counts),sort_keys=True))
        return 0 if n and counts['confirmed']==n else 1
    except (OSError,KeyError,TypeError,ValueError,AttributeError,RuntimeError,subprocess.SubprocessError):
        print('Offline drawing audit incomplete. Check the runtime, drafts and private output directory.',file=sys.stderr)
        return 2


if __name__=='__main__':
    sys.exit(main())
