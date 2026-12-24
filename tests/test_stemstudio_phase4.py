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

    def questions(self,*items):
        self.draft.write_text(json.dumps(dict(questions=items)))
        self.grade['draft']=digest(self.draft)
        self.save()

    def table_draft(self,rows,ambiguous=None,verified=True):
        row = dict(id=1,student=self.student,count=rows,source='original',figure_tasks=[])
        if ambiguous: row['ambiguous_tasks']=ambiguous
        (self.root/'manifest.json').write_text(json.dumps([row]))
        (self.root/'manifest.sha256').write_text(''.join(
            f'{digest(self.root/name)}  {name}\n' for name in ['manifest.json','protocol.md','1.pdf']))
        table=dict(rows=[['Given','Answer']]+[[str(i),dict(answer=str(i+1))] for i in range(rows)])
        self.draft.write_text(json.dumps(dict(questions=[dict(type='table',prompt='t',verified=verified,table=table)])))
        self.grade = dict(draft=digest(self.draft),tasks=[dict(outputs=[1],cells=[i+1],correct=True,notes='Row')
                                                         for i in range(rows)])
        self.save()

    def test_table_rows_share_one_graded_table(self):
        self.table_draft(3)
        result=report(self.root)
        self.assertEqual((result['ready'],result['tasks'],result['passes']),(3,3,True))
        self.grade['tasks'][2]['cells']=[1]
        self.save()
        with self.assertRaises(ValueError):
            report(self.root)
        self.grade['tasks'][2].pop('cells')
        self.save()
        with self.assertRaises(ValueError):
            report(self.root)

    def test_table_is_all_or_nothing(self):
        self.table_draft(3)
        self.grade['tasks'][1]['correct']=False
        self.save()
        result=report(self.root)
        self.assertEqual((result['ready'],result['false_ready'],result['passes']),(2,1,False))

    def test_table_claims_require_unique_real_answers(self):
        self.table_draft(2)
        for target in ([999],[0],[True],[1,1],[[1,1]],[[0,2]],[[1,3]],[[1,2],1],[[1,True]],[]):
            with self.subTest(target=target):
                self.grade['tasks'][0]['cells']=target
                self.save()
                with self.assertRaises(ValueError): report(self.root)
        self.grade['tasks'][0]['cells']=[1]
        for bad in (None,dict(rows=[['Header'],['given']]),dict(rows=[['Header'],[dict(answer=' ')]])):
            self.questions(dict(type='table',verified=True,table=bad))
            with self.assertRaises(ValueError): report(self.root)

    def test_table_coordinates_and_unclaimed_row(self):
        self.table_draft(2)
        a,b=self.grade['tasks']
        a['cells']=[[1,2]]
        b['cells']=[[1,3]]
        rows=[['Given','One','Two'],['x',dict(answer='1'),dict(answer='2')]]
        self.questions(dict(type='table',verified=True,table=dict(rows=rows)))
        self.assertTrue(report(self.root)['passes'])
        rows.append(['y',dict(answer='3'),dict(answer='4')])
        self.questions(dict(type='table',verified=True,table=dict(rows=rows)))
        result=report(self.root)
        self.assertEqual((result['extras'],result['false_ready'],result['passes']),(1,1,False))
        b['cells']=[1]
        self.save()
        with self.assertRaises(ValueError): report(self.root)
        a.pop('cells')
        self.save()
        with self.assertRaises(ValueError): report(self.root)

    def test_multipart_native_positions(self):
        self.build(2)
        a,b=self.grade['tasks']
        a.update(outputs=[1],parts=[1])
        b.update(outputs=[1],parts=[2,3])
        parts=[dict(type='essay',prompt='why?',referenceKey='explanation'),
               dict(type='number',number=0),dict(type='string',blankanswer='x')]
        self.questions(dict(type='multipart',parts=parts,verified=True))
        self.assertTrue(report(self.root)['passes'])
        b['parts']=[2]
        self.save()
        result=report(self.root)
        self.assertEqual((result['extras'],result['false_ready'],result['passes']),(1,1,False))
        for bad in ([1],[2,2],[0],[4],[False],[],None):
            with self.subTest(bad=bad):
                b['parts']=bad
                self.save()
                with self.assertRaises(ValueError): report(self.root)
        b['parts']=[2,3]
        a['cells']=[1]
        self.save()
        with self.assertRaises(ValueError): report(self.root)
        a.pop('cells')
        a.pop('parts')
        self.save()
        with self.assertRaises(ValueError): report(self.root)
        self.grade['tasks'].reverse()
        self.save()
        with self.assertRaises(ValueError): report(self.root)

    def test_multipart_shares_figure_but_not_verdict(self):
        self.build(2,figures=[1,2])
        image=self.run/'0/image.png'
        image.write_bytes(b'figure')
        key='studio-'+digest(image)
        image.rename(image.with_name(key+'.png'))
        diagram=dict(id=key,source='geometry-diagram',params={})
        parts=[dict(type='number',number=1),dict(type='essay',referenceKey='reason')]
        for i,t in enumerate(self.grade['tasks'],1):
            t.update(outputs=[1],parts=[i],figure=True)
        self.questions(dict(type='multipart',parts=parts,verified=True,diagram=diagram))
        result=report(self.root)
        self.assertEqual((result['ready'],result['preserved'],result['editable']),(2,2,0))
        self.grade['tasks'][1]['figure']=False
        self.save()
        result=report(self.root)
        self.assertEqual((result['ready'],result['preserved'],result['false_ready']),(1,1,1))

    def test_declared_ambiguous_hold_leaves_denominator(self):
        self.build(2)
        self.draft.write_text(json.dumps(dict(questions=[dict(prompt='a',verified=True),dict(prompt='b',verified=False)])))
        self.grade['draft']=digest(self.draft)
        self.save()
        self.assertFalse(report(self.root)['passes'])
        row=json.loads((self.root/'manifest.json').read_text())[0]
        row['ambiguous_tasks']=[2]
        (self.root/'manifest.json').write_text(json.dumps([row]))
        (self.root/'manifest.sha256').write_text(''.join(
            f'{digest(self.root/name)}  {name}\n' for name in ['manifest.json','protocol.md','1.pdf']))
        result=report(self.root)
        self.assertEqual((result['justified_holds'],result['ready'],result['passes']),(1,1,True))
        self.assertEqual((result['raw_correct'],result['correct'],result['correct_percent']),(2,1,100))
        from stemstudio_acceptance import acceptance
        metrics=acceptance(self.root)['metrics']
        self.assertEqual((metrics['transcription'],metrics['answers']),((1,1),(1,1)))

    def test_ambiguous_is_not_a_missing_output(self):
        self.table_draft(1,ambiguous=[1],verified=False)
        result=report(self.root)
        self.assertEqual((result['task_denominator'],result['ready_percent'],result['passes']),(0,None,False))
        self.assertEqual(result['perfect'],0)
        self.grade['tasks'][0].pop('cells')
        self.questions(dict(type='essay',approved=True,verified=False,referenceKey='manual key'))
        self.assertEqual(report(self.root)['justified_holds'],0)
        self.grade['tasks']=[dict(outputs=[],correct=False,notes='Not imported')]
        self.questions()
        result=report(self.root)
        self.assertEqual((result['justified_holds'],result['gate_denominator'],result['pages'][0]['misses']),(0,1,[1]))

    def test_declared_ambiguous_wrong_approval_still_counts(self):
        self.build(1)
        row=json.loads((self.root/'manifest.json').read_text())[0]
        row['ambiguous_tasks']=[1]
        (self.root/'manifest.json').write_text(json.dumps([row]))
        (self.root/'manifest.sha256').write_text(''.join(
            f'{digest(self.root/name)}  {name}\n' for name in ['manifest.json','protocol.md','1.pdf']))
        self.grade['tasks'][0]['correct']=False
        self.save()
        result=report(self.root)
        self.assertEqual((result['justified_holds'],result['false_ready'],result['passes']),(0,1,False))

    def test_blind(self):
        export(self.root,self.root/'blind')
        self.assertNotIn('verified',(self.root/'blind/1.json').read_text())
        self.assertTrue(report(self.root)['passes'])

    def test_blind_nested_keys_and_table(self):
        cell=dict(answer='zero',accept=['0'],options=['zero','one'],approved=True,verified=True)
        part=dict(type='essay',referenceKey='criterion',approved=True,verified=False,answerSeal='private')
        number=dict(type='number',number='1',units='mm',sigfigs=1)
        self.questions(dict(type='multipart',parts=[part,number],bestOf=1,verified=True),
                       dict(type='table',table=dict(rows=[['key'],[cell]],verified=True),parts=None))
        export(self.root,self.root/'blind')
        data=(self.root/'blind/1.json').read_text()
        for field in ('verified','approved','answerSeal'):
            self.assertNotIn(field,data)
        a,b=json.loads(data)['questions']
        self.assertEqual(a['parts'][0]['referenceKey'],'criterion')
        self.assertEqual((a['bestOf'],a['parts'][1]),(1,number))
        self.assertEqual(b['table']['rows'][1][0],dict(answer='zero',accept=['0'],options=['zero','one']))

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
        self.assertEqual((result['task_denominator'],result['gate_denominator']),(100,101))
        self.assertEqual((result['task_correct_percent'],result['task_ready_percent']),(100,100))
        self.assertAlmostEqual(result['ready_percent'],10000/101)
        self.assertAlmostEqual(result['correct_percent'],10000/101)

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

    def test_supplementary_multipart_keys(self):
        from stemstudio_acceptance import acceptance
        self.build(2)
        parts=[dict(type='essay',prompt='a. Name the process.'),dict(type='essay',prompt='b. Explain.')]
        q=dict(type='multipart',referenceKey='a. Growth\nb. New cells.',parts=parts,verified=True)
        for i,t in enumerate(self.grade['tasks'],1):
            t.update(outputs=[1],parts=[i])
        self.questions(q)
        frozen=acceptance(self.root)
        self.assertEqual(frozen['metrics']['automatic'],(2,2))
        audited=acceptance(self.root,include_supplementary=True)
        strict=audited.pop('supplementary')
        self.assertEqual(audited,frozen)
        self.assertEqual(strict['answers_after_multipart_check'],(0,2))
        self.assertEqual(strict['ready_after_multipart_check'],(0,2))
        self.assertEqual(len(strict['multipart_flags']),2)
        self.assertIsNone(strict['draft_bound_editable'])
        parts[0]['referenceKey']='Growth'
        parts[1]['referenceKey']=q['referenceKey']
        self.questions(q)
        strict=acceptance(self.root,include_supplementary=True)['supplementary']
        self.assertEqual(strict['ready_after_multipart_check'],(1,2))
        self.assertEqual(strict['multipart_flags'][0]['missing_part_keys'],{1:[2]})
        parts[1]=dict(type='number',number=0)
        self.questions(q)
        self.assertFalse(acceptance(self.root,include_supplementary=True)['supplementary']['multipart_flags'])
        q['type']='essay'
        self.questions(q)
        with self.assertRaises(ValueError): acceptance(self.root,include_supplementary=True)

    def test_supplementary_whole_and_held_multipart(self):
        from stemstudio_acceptance import acceptance
        parts=[dict(type='essay',prompt='a.'),dict(type='essay',prompt='b.')]
        q=dict(type='multipart',parts=parts,verified=True)
        self.questions(q)
        strict=acceptance(self.root,include_supplementary=True)['supplementary']
        self.assertEqual(strict['ready_after_multipart_check'],(0,1))
        self.assertEqual(strict['answers_after_multipart_check'],(0,1))
        self.table_draft(1,ambiguous=[1],verified=False)
        self.grade['tasks'][0].pop('cells')
        self.questions(dict(q,verified=False))
        strict=acceptance(self.root,include_supplementary=True)['supplementary']
        self.assertEqual(strict['answers_after_multipart_check'],(0,0))
        self.assertFalse(strict['multipart_flags'])

    def test_supplementary_edits_require_visible_draft_bound_change(self):
        from PIL import Image, PngImagePlugin
        from stemstudio_acceptance import acceptance
        self.build(figures=[1])
        audit=self.root/'separate'
        audit.mkdir()
        def png(folder,color,comment=''):
            file=folder/'test.png'
            metadata=PngImagePlugin.PngInfo()
            metadata.add_text('comment',comment)
            Image.new('RGBA',(4,4),color).save(file,pnginfo=metadata)
            key='studio-'+digest(file)
            file.rename(folder/(key+'.png'))
            return key
        original=png(self.run/'0','blue')
        edited=png(audit,'red')
        diagram=dict(id=original)
        q=dict(type='essay',verified=True,diagram=diagram,referenceKey='Blue.')
        self.grade['tasks'][0]['figure']=True
        self.questions(q)
        self.assertEqual(report(self.root)['preserved'],1)
        self.assertEqual(acceptance(self.root)['metrics']['editable'],(0,1))
        def count(**changes):
            ev=dict(page='1-primary',output=1,id=original,source=diagram.get('source'),
                    draft=digest(self.draft),edited=edited)
            (audit/'edit-1.jsonl').write_text(json.dumps(ev | changes))
            result=acceptance(self.root,audit_dir=audit)
            return result['supplementary']['draft_bound_editable']['passed']
        self.assertEqual(count(),0)
        diagram.update(source='crop',params={'width':500})
        self.questions(q)
        self.assertEqual(count(),0)
        diagram['source']='geometry-diagram'
        self.questions(q)
        self.assertEqual(count(),0)
        diagram.update(source='triangle',params={'flip':False})
        self.questions(q)
        self.assertEqual(count(),1)
        self.assertEqual(count(draft='0'*64),0)
        self.assertEqual(count(edited='studio-'+'b'*64),0)
        self.assertEqual(count(edited=png(audit,'blue','new metadata')),0)
        self.assertEqual(count(error='unstable'),0)
        (audit/(edited+'.png')).write_bytes(b'edited file was replaced')
        self.assertEqual(count(),0)
        self.assertFalse((self.root/'edit-1.jsonl').exists())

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

    def test_fallback_is_distinct_and_zdr_off(self):
        from stemstudio_phase4 import SOL, SONNET
        manifest=self.root/'manifest.json'
        checksum=self.root/'manifest.sha256'
        previous=digest(manifest)
        rows=json.loads(manifest.read_text())
        rows[0].update(review_model=SOL,vision_route='cheaper')
        manifest.write_text(json.dumps(rows))
        checksum.write_text(checksum.read_text().replace(previous,digest(manifest)))
        self.assertFalse(report(self.root)['passes'])
        self.receipts.append(dict(self.receipts[0],model=SOL,requested_model=SONNET))
        for r in self.receipts:
            r.update(route='cheaper',zdr=False)
        self.write_receipts()
        self.assertTrue(report(self.root)['passes'])
        for field,bad in [('zdr',True),('route','openai'),('reasoning_effort','low')]:
            self.receipts[-1][field]=bad
            self.write_receipts()
            self.assertFalse(report(self.root)['passes'])
            self.receipts[-1].update(route='cheaper',zdr=False,reasoning_effort='high')

    def test_acceptance_needs_all_four_metrics(self):
        from stemstudio_acceptance import acceptance
        self.build(figures=[1])
        image=self.run/'0/image.png'
        image.write_bytes(b'figure')
        key='studio-'+digest(image)
        image.rename(image.with_name(key+'.png'))
        diagram=dict(id=key,source='geometry-diagram',params={'width':500})
        self.draft.write_text(json.dumps(dict(questions=[dict(verified=True,diagram=diagram)])))
        self.grade['draft']=digest(self.draft)
        task=self.grade['tasks'][0]
        task['figure']=True
        self.save()
        self.assertFalse(acceptance(self.root)['passes'])
        ev=dict(page='1-primary',output=1,id=key,source=diagram['source'],edited='studio-'+'b'*64)
        (self.root/'edit-1.jsonl').write_text(json.dumps(ev))
        self.assertTrue(acceptance(self.root)['passes'])
        for flag in ('answer_correct','prompt_correct'):
            task[flag]=False
            self.save()
            self.assertFalse(acceptance(self.root)['passes'])
            self.assertEqual(report(self.root)['false_ready'],1)
            task[flag]=True
