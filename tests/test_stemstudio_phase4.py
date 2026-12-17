import json
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest

from stemstudio_phase4 import digest, export, report, MODEL, TERRA


class Phase4(unittest.TestCase):
    def setUp(self):
        tmp = TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.run = self.root/'1-primary'
        (self.run/'0').mkdir(parents=True)
        (self.root/'reviews').mkdir()
        self.review = self.root/'reviews/1.json'
        self.draft = self.run/'0/draft.json'
        (self.root/'1.pdf').write_bytes(b'student')
        self.student = digest(self.root/'1.pdf')
        (self.root/'protocol.md').write_text('fixed')
        self.receipts = [
            dict(worksheet=self.student,model=TERRA,requested_model=TERRA,route='openai',
                 images=1,status=200,reasoning_effort='high',reserved_pico=3,estimate_pico=2),
            dict(worksheet=self.student,model=MODEL,status=200,reserved_pico=2,settled_pico=2)]
        self.write_receipts()
        (self.run/'timings.jsonl').write_text(json.dumps(dict(model=TERRA,worksheet=self.student,elapsed_ms=9000)))
        self.build()

    def build(self,n=1,extras=0,figures=None):
        row = dict(id=1,student=self.student,count=n,source='original',figure_tasks=figures or [])
        (self.root/'manifest.json').write_text(json.dumps([row]))
        (self.root/'manifest.sha256').write_text(''.join(
            f'{digest(self.root/name)}  {name}\n' for name in ['manifest.json','protocol.md','1.pdf']))
        self.draft.write_text(json.dumps(dict(questions=[dict(prompt='test',verified=True)]*(n+extras))))
        self.grade = dict(draft=digest(self.draft),tasks=[dict(outputs=[i+1],correct=True,notes='Checked')
                                                         for i in range(n)])
        self.save()

    def save(self):
        self.review.write_text(json.dumps(self.grade))

    def test_blind(self):
        export(self.root,self.root/'blind')
        self.assertNotIn('verified',(self.root/'blind/1.json').read_text())
        self.assertTrue(report(self.root)['passes'])

    def test_cutoff(self):
        for n in (50,51):
            self.build(n)
            self.grade['tasks'][0]['correct']=False
            self.draft.write_text(self.draft.read_text().replace('true','false',1))
            self.grade['draft']=digest(self.draft)
            self.save()
            self.assertEqual(report(self.root)['passes'],n==51)

    def test_extras(self):
        self.build(100,1)
        result=report(self.root)
        self.assertEqual((result['perfect'],result['false_ready'],result['passes']),(0,1,False))

    def test_missing_grades_and_partial(self):
        self.review.unlink()
        self.assertEqual(report(self.root)['ready'],0)
        self.save()
        (self.run/'timings.jsonl').unlink()
        self.assertFalse(report(self.root)['passes'])

    def test_mapping(self):
        self.build(2)
        self.grade['tasks'][1]['outputs']=[1]
        self.save()
        with self.assertRaises(ValueError): report(self.root)

    def test_changes(self):
        for path in [self.root/'protocol.md',self.root/'1.pdf',self.draft]:
            data=path.read_bytes()
            path.write_bytes(data+b' ')
            with self.assertRaises(ValueError): report(self.root)
            path.write_bytes(data)

    def test_editable_requires_review_and_changed_render(self):
        from stemstudio_editable_score import evaluate
        self.build(figures=[1])
        image=self.run/'0/image.png'
        image.write_bytes(b'figure')
        key='studio-'+digest(image)
        image.rename(image.with_name(key+'.png'))
        d=dict(id=key,source='geometry-diagram',params={'width':500})
        self.draft.write_text(json.dumps(dict(questions=[dict(verified=True,diagram=d)])))
        self.grade['draft']=digest(self.draft)
        self.grade['tasks'][0]['figure']=True
        self.save()
        self.assertFalse(evaluate(self.root)['above_target'])
        ev=dict(page='1-primary',output=1,id=key,source=d['source'],edited='studio-'+'b'*64)
        f=self.root/'edit-1.jsonl'
        for bad in [dict(edited=key),dict(error='failed'),dict(id='stale'),dict(source=None)]:
            f.write_text(json.dumps(ev | bad))
            self.assertFalse(evaluate(self.root)['above_target'])
        f.write_text(json.dumps(ev))
        self.assertTrue(evaluate(self.root)['above_target'])
        self.grade['tasks'][0]['figure']=False
        self.save()
        self.assertFalse(evaluate(self.root)['above_target'])
        f.write_text((json.dumps(ev)+'\n')*2)
        with self.assertRaises(ValueError): evaluate(self.root)

    def test_missing_diagram(self):
        self.build(figures=[1])
        self.grade['tasks'][0]['figure']=True
        self.save()
        with self.assertRaises(ValueError): report(self.root)

    def test_pending(self):
        (self.run/'pending.json').write_text(json.dumps(dict(worksheet=self.student,reserved_pico=5)))
        self.assertFalse(report(self.root)['passes'])
        self.assertEqual(report(self.root)['reserved_pico'],10)

    def write_receipts(self):
        (self.run/'usage.jsonl').write_text(''.join(json.dumps(r)+'\n' for r in self.receipts))

    def test_wrong_route(self):
        for record,field,wrong in [(0,'reasoning_effort','low'),(1,'route','openai'),(1,'status',500),
                                   (0,'images',0),(0,'requested_model',MODEL)]:
            original = self.receipts[record].copy()
            self.receipts[record][field]=wrong
            self.write_receipts()
            self.assertFalse(report(self.root)['passes'])
            self.receipts[record]=original

    def test_negative_cost(self):
        self.receipts[1]['settled_pico']=-1
        self.write_receipts()
        with self.assertRaises(ValueError): report(self.root)

    def test_receipts_not_double_counted(self):
        self.receipts[1]['estimate_pico']=3
        self.write_receipts()
        result=report(self.root)
        self.assertEqual((result['priced_pico'],result['settled_pico'],result['estimated_pico']),(4,2,2))
        self.assertEqual(result['held_pico'],0)
        self.receipts.append(dict(worksheet=self.student,model=MODEL,status=503,reserved_pico=7))
        self.write_receipts()
        result=report(self.root)
        self.assertEqual((result['priced_pico'],result['held_pico'],result['passes']),(4,7,False))

    def test_review_slot(self):
        from stemstudio_phase4 import SOL, SONNET
        manifest=self.root/'manifest.json'
        checksum=self.root/'manifest.sha256'
        previous=digest(manifest)
        rows=json.loads(manifest.read_text())
        rows[0]['review_model']=SOL
        manifest.write_text(json.dumps(rows))
        checksum.write_text(checksum.read_text().replace(previous,digest(manifest)))
        self.assertTrue(report(self.root)['passes'])  # no escalation
        self.receipts.append(dict(self.receipts[0],model=SOL,requested_model=SONNET))
        self.write_receipts()
        self.assertTrue(report(self.root)['passes'])
        self.receipts[-1]['requested_model']=MODEL
        self.write_receipts()
        self.assertFalse(report(self.root)['passes'])
        self.receipts[-1]=dict(self.receipts[1],model=SONNET)
        self.write_receipts()
        self.assertFalse(report(self.root)['passes'])
