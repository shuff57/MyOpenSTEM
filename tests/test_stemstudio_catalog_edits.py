"""Offline synthetic catalog proof tests. Set STUDIO_CATALOG_RENDER_TEST=1 for PHP/verSHion."""
from io import BytesIO
import json
import os
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest

from PIL import Image, PngImagePlugin
from stemstudio_catalog_edits import (
    audit, changed, confirmed_catalog_change, controls, digest, encode, renderer, store_png,
)


def image(color='navy',note='',size=8):
    file = BytesIO()
    drawing = Image.new('RGBA',(size,size),(0,0,0,0))
    drawing.putpixel((2,2),Image.new('RGBA',(1,1),color).getpixel((0,0)))
    metadata = PngImagePlugin.PngInfo()
    metadata.add_text('note',note)
    drawing.save(file,'PNG',pnginfo=metadata)
    return file.getvalue()


class CatalogEdits(unittest.TestCase):
    def setUp(self):
        tmp = TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        root = Path(tmp.name)
        self.folder = root/'7-primary'/'0'
        self.folder.mkdir(parents=True)
        self.audit = root/'audit'
        self.draft = self.folder/'draft.json'
        self.original = image()
        self.d = dict(id=store_png(self.folder,self.original),source='triangle',params=dict(flip=False),
                      alt='PRIVATE synthetic title')

    def run_audit(self,diagrams,render):
        self.draft.write_bytes(encode(dict(questions=[dict(diagram=d) for d in diagrams])))
        self.hash = digest(self.draft.read_bytes())
        counts = audit([self.draft],self.audit,render)
        data = (self.audit/'edit-7.jsonl').read_text()
        self.assertNotIn('PRIVATE',data)
        self.events = list(map(json.loads,data.splitlines()))
        return counts

    def valid(self,receipt=None,d=None):
        return confirmed_catalog_change(d or self.d,receipt or self.events[0],self.hash,self.folder,self.audit)

    def test_visible_controls_on_actual_imported_settings(self):
        specs = [
            dict(id='lab-apparatus',params=dict(instrument='Balance',mass=4)),
            dict(id='spring',params=dict(picture='One spring',extension=25)),
            dict(id='science-comparison',params=dict(model='Liquid level',initial=5,final=15)),
            dict(id='scatterplot',params=dict(axes_mode='Manual',x_from='5',x_to='20',x_count_by='1')),
            dict(id='triangle',params=dict(unknown='PRIVATE')),
        ]
        plans = controls('--edits',specs)
        for row in plans[:4]:
            self.assertTrue(row['edits'])
            for edit in row['edits']:
                self.assertEqual([key for key,v in edit['params'].items() if row['initial'].get(key)!=v],
                                 [edit['control']])
        a,b,c,d = [{e['control'] for e in plan['edits']} for plan in plans[:4]]
        self.assertIn('mass',a)
        self.assertFalse(a & {'volume','temperature'})
        self.assertFalse(b & {'unloaded_length','loaded_length','no_load_label'})
        self.assertFalse(c & {'count','seconds','animate'})
        self.assertFalse(d & {'x_from','x_to','x_count_by'})
        self.assertEqual(plans[3]['initial']['xmin'],5)
        self.assertIsNone(plans[4])

    def test_need_every_binding_and_both_files(self):
        def render(spec,reload=False):
            return image('red') if spec['params'].get('flip') else self.original
        self.assertEqual(self.run_audit([self.d,self.d],render),{'confirmed':2})
        event = self.events[0]
        self.assertTrue(self.valid())
        for patch in [dict(page='8-primary'),dict(output=2),dict(draft='f'*64),dict(source='rectangle'),
                      dict(catalog=True),dict(control='other'),dict(binding='0'*64),dict(error='failed'),
                      dict(edited=store_png(self.audit,image('green')))]:
            self.assertFalse(self.valid(event|patch))
        self.assertFalse(self.valid(d=dict(self.d,params={'flip':True})))
        self.draft.write_bytes(self.draft.read_bytes()+b'\n')
        self.assertFalse(self.valid())
        self.draft.write_bytes(self.draft.read_bytes()[:-1])
        for folder,key in [(self.folder,self.d['id']),(self.audit,event['edited'])]:
            path = folder/(key+'.png')
            raw = path.read_bytes()
            path.write_bytes(image('red','changed'))
            self.assertFalse(self.valid())
            path.write_bytes(raw)
        self.assertTrue(self.valid())

    def test_reject_static_stale_and_invisible(self):
        data = [dict(self.d,source='crop'),dict(self.d,source='unknown'),dict(self.d,params={}),
                dict(self.d,markup={'layers':[]}),dict(self.d,id='studio-'+'0'*64),self.d]
        def render(spec,reload=False):
            return image(note='changed') if spec['params']!=self.d['params'] else self.original
        counts = self.run_audit(data,render)
        self.assertEqual(counts,{'no controls':4,'missing image':1,'no visible edit':1})
        self.assertFalse(any(self.valid(ev,d) for ev,d in zip(self.events,data)))
        self.assertFalse(changed(self.original,image(size=12)))
        transparent = Image.open(BytesIO(self.original)).convert('RGBA')
        transparent.putpixel((0,0),(0,255,0,0))
        temp = BytesIO()
        transparent.save(temp,'PNG')
        self.assertFalse(changed(self.original,temp.getvalue()))

    def test_original_and_reload_are_both_checked(self):
        stale = dict(self.d,id=store_png(self.folder,image('orange')))
        def render(spec,reload=False):
            return image('red' if not reload else 'orange') if spec['params']!=self.d['params'] else self.original
        self.assertEqual(self.run_audit([stale,self.d],render),{'original mismatch':1,'reload mismatch':1})

    def test_mixed_sources_do_not_replay_the_bare_generator(self):
        overlays = [self.d | {key:{}} for key in ('pdfObjects','pdfDrawing','bookRecipe','markup')]
        self.assertEqual(self.run_audit(overlays,lambda *args, **kwargs:self.fail('Rendered an overlay')),
                         {'no controls':4})

    def test_labelled_multipart_edit_refreshes_the_review_panel(self):
        # Saving the drawing dispatches studio-edit on the card. The label
        # review listener checks whether that event came from its own panel.
        q = dict(worksheetImport=True,type='multipart',prompt='Name the objects',points=2,diagram=self.d,
                 responseLayout=dict(fields=[dict(kind='label',box=[])]*2,owner=0),
                 parts=[dict(prompt=name,type='string',points=1,blankanswer=value)
                        for name,value in [('A','Spring'),('B','Weight')]])
        spec = dict(id=self.d['source'],params=self.d['params'],question=q)
        result, = controls('--edits',[spec])
        self.assertTrue(result['edits'])

    def test_advanced_geometry_keeps_the_actual_part_positions(self):
        script = """import {flowerSpec} from './javascript/stemstudio-flower-drawing.js';
            console.log(JSON.stringify(flowerSpec({settings:{span:274,height:367,width:140},labels:{petal:1,ovary:2}})));"""
        flower = json.loads(subprocess.check_output(['node','--input-type=module','-e',script],
            cwd=Path(__file__).resolve().parents[1]))
        flower.update(id=self.d['id'], originalCrop=dict(id='studio-'+'b'*64,alt='Plant'))
        part = dict(prompt='Record the length',type='number',points=1,number='2')
        layout = dict(fields=[dict(kind='value',box=[])]*2,owner=1)
        def spec(d):
            q = dict(worksheetImport=True,type='multipart',prompt='Two measurements',points=2,diagram=d,
                     responseLayout=layout,parts=[part | dict(pin=dict(x=25,y=60)),part])
            return dict(id=d['source'],params=d['params'],question=q)
        normal,guided,hybrid = controls('--edits',[spec(self.d), spec(flower), spec(flower | dict(pdfDrawing={}))])
        self.assertFalse(normal['advanced'])
        self.assertTrue(normal['edits'])
        self.assertTrue(guided['advanced'])
        self.assertTrue({'point','label'} <= {e['control'] for e in guided['edits']})
        self.assertIsNone(hybrid)

    @unittest.skipUnless(os.getenv('STUDIO_CATALOG_RENDER_TEST')=='1','opt-in packaged renderer')
    def test_real_sparse_drawings(self):
        line = dict(nodes=dict(A=[30,60],B=[85,25]),segments=[{'from':'A','to':'B'}])
        specs = [dict(id='spring',params=dict(picture='One spring',extension=25)),
                 dict(id='lab-apparatus',params=dict(instrument='Balance',mass=4)),
                 dict(id='science-comparison',params=dict(model='Liquid level',initial=5,final=15)),
                 dict(id='coordinate-grid',params=dict(xmin=-4,xmax=6)),
                 dict(id='geometry-diagram',params=dict(diagram=json.dumps(line))),
                 dict(id='geometry-diagram',params=dict(diagram=json.dumps(line|dict(
                     labels=[dict(text='P',at=[35,70])]))))]
        with renderer() as render:
            diagrams = [dict(source=s['id'],params=s['params'],id=store_png(self.folder,render(s))) for s in specs]
            self.assertEqual(self.run_audit(diagrams,render),{'confirmed':len(diagrams)})
        for d,ev in zip(diagrams,self.events):
            self.assertTrue(self.valid(ev,d))
        self.assertIn(self.events[-2]['control'],('point','style'))


if __name__=='__main__':
    unittest.main()
