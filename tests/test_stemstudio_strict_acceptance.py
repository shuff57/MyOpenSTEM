"""Synthetic worker records only. No credentials, source corpus or model calls."""
import json
from hashlib import sha256
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch

from PIL import Image, PngImagePlugin
import test_stemstudio_phase4 as fixtures
from stemstudio_acceptance import acceptance
from stemstudio_phase4 import digest
from stemstudio_first_evidence import blind_packet
from stemstudio_strict_acceptance import attempt_fingerprint, review_conflicts, strict_acceptance


def item(kind='number', **changes):
    # Only the original worker can authenticate a verification seal. These
    # fake fields exercise the recorded metadata contract, never a live site.
    q = dict(type=kind, worksheetImport=True, prompt='What is 8 minus 8?', points=1,
             verified=True, answerVerified=True, approved=False, verification='fixture',
             answerSeal='a'*64, answerCheck='blind')
    if kind == 'number':
        q['number'] = 0
    return q | changes


def task(*outputs, **changes):
    return dict(outputs=list(outputs), correct=True, accepts_correct=True, rejects_wrong=True,
                notes='Compared with frozen input') | changes


def image(folder, color, note=''):
    path = folder/'test.png'
    metadata = PngImagePlugin.PngInfo()
    metadata.add_text('note',note)
    Image.new('RGB',(3,3),color).save(path,pnginfo=metadata)
    key = 'studio-'+digest(path)
    path.rename(folder/(key+'.png'))
    return key


class StudentLabelReport(unittest.TestCase):
    def test_no_credit_for_truncated_reports_or_failed_processes(self):
        for code, payload, reason in [
            (1, b'PRIVATE-TEXT', 'Node exit 1'), (-9, b'', 'Node signal 9'),
            (0, b'PRIVATE-TEXT', 'Unreadable'), (0, b'[]', 'Incomplete'),
            (0, b'["figure"]', 'Incomplete'), (0, b'[[false]]', 'Incomplete'),
            (0, b'[[],[]]', 'Incomplete')
        ]:
            result = subprocess.CompletedProcess([], code, payload, b'PRIVATE-ERROR')
            with self.subTest(code=code, reason=reason), patch('subprocess.run', return_value=result):
                with self.assertRaisesRegex(ValueError, reason) as caught:
                    review_conflicts([item()])
                self.assertNotIn('PRIVATE', str(caught.exception))


class StrictAcceptance(unittest.TestCase):
    def setUp(self):
        self.p = fixtures.Phase4()
        self.p.setUp()
        self.addCleanup(self.p.doCleanups)
        self.root = self.p.root
        self.audit = self.root/'audit'
        self.audit.mkdir()
        self.original = self.p.run/'0'
        (self.original/'usage').mkdir()
        self.meter = self.original/'usage'/'worker.jsonl'
        self.engine = self.original/'native.json'
        for i,r in enumerate(self.p.receipts,1):
            r.update(prompt=i*100, output=i*10, cached=0)
        self.p.write_receipts()
        self.key = image(self.original,'blue')
        self.edited = image(self.audit,'red')
        self.diagram = dict(source='triangle',id=self.key,params={'flip':False},alt='A triangle.')
        self.prepare([item(diagram=self.diagram)],[task(1,figure=True)])

    def prepare(self, questions, tasks, **details):
        p = self.p
        p.build(len(tasks),figures=[i for i,t in enumerate(tasks,1) if 'figure' in t])
        if details:
            path = self.root/'manifest.json'
            row, = json.loads(path.read_text())
            path.write_text(json.dumps([row | details]))
            (self.root/'manifest.sha256').write_text(''.join(
                f'{digest(self.root/name)}  {name}\n' for name in ('manifest.json','protocol.md','1.pdf')))
        p.grade['tasks'] = tasks
        p.questions(*questions)
        self.events = [dict(started=1,version=1),dict(start='php-1'),dict(start=0),
                       dict(end=0,status=200,id='second',usage=dict(prompt_tokens=200,completion_tokens=20)),
                       dict(end='php-1',status=200,id='first',usage=dict(prompt_tokens=100,completion_tokens=10)),
                       dict(finished=2,success=True,questions=len(questions))]
        self.write_events(self.events)
        native = []
        for q in questions:
            if not q.get('verified'):
                native.append(dict(status='held'))
                continue
            parts=q.get('parts') or [q]
            tested=sum(part['type'] not in ('essay','trig') for part in parts)
            native.append(dict(status='ready',seeds=[7,99,4242],points=q['points'],scoredParts=tested))
            if q['type']=='table':
                cells={(r,c):cell for r,row in enumerate(q['table']['rows']) if r
                       for c,cell in enumerate(row,1) if isinstance(cell,dict)}
                manual=[pos for pos,cell in cells.items() if cell.get('grading')=='written']
                native[-1].update(scoredParts=len(cells)-len(manual),manualCells=manual)
        self.engine.write_text(json.dumps(dict(version=1,draft=digest(p.draft),outputs=native)))
        row, = json.loads((self.root/'manifest.json').read_text())
        p.grade['packet_sha256'] = sha256(blind_packet(self.root,row)).hexdigest()
        p.save()
        self.evidence = dict(audit_dir=self.audit, manifest_sha256=digest(self.root/'manifest.json'),
                             attempt_sha256=attempt_fingerprint(self.root))
        self.receipts = [dict(page='1-primary',output=j,id=q['diagram']['id'],source=q['diagram'].get('source'),
                              edited=self.edited,draft=digest(p.draft))
                         for j,q in enumerate(questions,1) if q.get('diagram')]
        self.write_edits()

    def write_edits(self):
        (self.audit/'edit-1.jsonl').write_text(''.join(json.dumps(ev)+'\n' for ev in self.receipts))

    def write_events(self,events):
        self.meter.write_text(''.join(json.dumps(ev)+'\n' for ev in events))

    def score(self, **options):
        return strict_acceptance(self.root, **(self.evidence | options))

    def cli(self, *args):
        return subprocess.run([sys.executable,'-B',str(Path(__file__).with_name('stemstudio_strict_acceptance.py')),
                               str(self.root),*args],text=True,capture_output=True)

    def test_diagnostic_and_qualifying_commands(self):
        self.assertTrue(self.score()['passes'])
        diagnostic = self.cli()
        self.assertEqual(diagnostic.returncode,1)
        data = json.loads(diagnostic.stdout)
        self.assertTrue(data['diagnostic_only'])
        self.assertEqual(data['metrics']['editable'],[0,1])
        self.assertEqual(data['figures']['edit_unproven'],1)
        witness = self.cli('--fingerprint').stdout.strip()
        args = ['--attempt-sha256',witness,'--lock-sha256',digest(self.root/'manifest.sha256'),
                '--audit-dir',str(self.audit)]
        self.assertEqual(self.cli(*args).returncode,0)
        self.p.grade['tasks'][0]['accepts_correct'] = False
        self.p.save()
        failed = self.cli(*args)
        self.assertEqual(failed.returncode,1)
        data = json.loads(failed.stdout)
        self.assertEqual(data['metrics']['answers'],[1,1])
        self.assertEqual(data['metrics']['correct'],[0,1])
        self.assertEqual(data['false_approvals'],1)
        self.assertNotIn('minus', failed.stdout)
        self.p.grade['draft'] = 'wrong'
        self.p.save()
        self.assertEqual(self.cli(*args).returncode,2)

    def test_shared_essay_and_nonexistent_edit_beat_the_frozen_report(self):
        parts = [dict(type='essay',prompt=t,points=0.5) for t in ('A. Is it blue?', 'B. Is it red?')]
        q = item('multipart',parts=parts,referenceKey='A. Yes\nB. No',diagram=self.diagram)
        tasks = [task(1,parts=[i],figure=True) for i in (1,2)]
        self.prepare([q],tasks)
        old = self.receipts[0] | dict(edited='studio-'+'b'*64,draft='0'*64)
        (self.root/'edit-1.jsonl').write_text(json.dumps(old))
        (self.audit/'edit-1.jsonl').unlink()
        self.assertTrue(acceptance(self.root,audit_dir=self.audit)['passes'])
        result = self.score()
        self.assertEqual(result['metrics']['transcription'],(2,2))
        for name in ('answers','correct','automatic','editable'):
            self.assertEqual(result['metrics'][name],(0,2))
        self.assertEqual(result['false_approvals'],2)
        self.assertFalse(result['passes'])
        parts[0]['referenceKey']='Yes'
        parts[1]['referenceKey']=q['referenceKey']
        self.prepare([q],tasks)
        self.assertEqual(self.score()['metrics']['answers'],(1,2))
        self.assertEqual(self.score()['metrics']['automatic'],(0,2))
        parts[1]['referenceKey']='No'
        self.prepare([q],tasks)
        self.assertTrue(self.score()['passes'])

    def test_split_task_count_and_unsafe_sibling(self):
        parts = [item(diagram=self.diagram),item(verified=False,answerVerified=False)]
        review = task(1,2,figure=True,figure_outputs=[1])
        self.prepare(parts,[review],response_counts=[2])
        result = self.score()
        self.assertEqual(result['metrics']['correct'],(1,1))
        self.assertEqual(result['metrics']['automatic'],(0,1))
        self.assertEqual(result['metrics']['editable'],(1,1))
        self.assertEqual(result['false_approvals'],0)
        review['correct'] = False
        self.prepare(parts,[review],response_counts=[2])
        self.assertEqual(self.score()['false_approvals'],1)
        self.prepare([item('essay',referenceKey='A. Yes\nB. No')],[task(1)],response_counts=[2])
        result = self.score()
        self.assertEqual(result['metrics']['correct'],(0,1))
        self.assertEqual(result['pages'][0]['field_mismatches'],[1])
        self.prepare([item()],[task(1),task(1)])
        with self.assertRaises(ValueError):
            self.score()

    def test_table_positions_and_placeholder_keys(self):
        row = ['Given',dict(answer='0'),dict(answer='2')]
        q = item('table',table=dict(rows=[['Name','X','Y'],row]),diagram=self.diagram)
        tasks = [task(1,cells=[[1,i]],figure=True) for i in (2,3)]
        self.prepare([q],tasks)
        self.assertTrue(self.score()['passes'])
        for value in ('?', '[blank]', 'review', 'undetermined', 'unknown', '___', ''):
            row[2] = dict(answer=value)
            self.prepare([q],tasks)
            result = self.score()
            self.assertEqual(result['metrics']['answers'],(1,2),value)
            self.assertEqual(result['false_approvals'],1,value)
            self.assertEqual(result['metrics']['automatic'],(0,2),value)
        row[2] = dict(answer='unknown',options=['unknown','present'])
        self.prepare([q],tasks)
        self.assertTrue(self.score()['passes'])
        row[2] = dict(answer='present',options=['unknown','absent'])
        self.prepare([q],tasks)
        self.assertFalse(self.score()['passes'])
        row[2] = dict(answer='unknown',grading='text')
        self.prepare([q],tasks)
        self.assertEqual(self.score()['metrics']['answers'],(2,2))
        self.assertFalse(self.score()['passes'])
        row[2] = dict(answer='1')
        self.prepare([q],[task(1,cells=[1],figure=True)],response_counts=[2])
        self.assertTrue(self.score()['passes'])
        self.prepare([q],tasks[:1])
        result = self.score()
        self.assertEqual((result['extras'],result['false_approvals']),(1,1))
        self.assertEqual(result['metrics']['automatic'],(0,2))
        self.prepare([q],[tasks[0],tasks[0]])
        with self.assertRaises(ValueError):
            self.score()

    def test_hidden_titles_and_identical_answer_positions(self):
        shared = 'These structures are numbered. Name each structure.\n[blank]'
        questions = [item('essay',title=f'Page 4 · {i}',diagram=self.diagram,prompt=shared,referenceKey=k)
                     for i,k in enumerate(['stem','root'],1)]
        tasks = [task(i,figure=True) for i in (1,2)]
        self.prepare(questions,tasks)
        result = self.score()
        self.assertEqual(result['pages'][0]['visibility_conflicts'],[1,2])
        self.assertEqual(result['metrics']['transcription'],(0,2))
        self.assertEqual(result['false_approvals'],2)
        for i,q in enumerate(questions,1):
            q['prompt']=shared.replace('[blank]',f'Label {i}: ___')
        self.prepare(questions,tasks)
        self.assertTrue(self.score()['passes'])
        part = dict(type='number',number='1',pin={'x':40,'y':50})
        self.prepare([item('multipart',diagram=self.diagram,parts=[part,part])],
                     [task(1,figure=True)],response_counts=[2])
        self.assertEqual(self.score()['pages'][0]['visibility_conflicts'],[1])

    def test_editor_receipt_must_match_a_real_control_on_this_draft(self):
        from stemstudio_catalog_edits import controls, record_for, spec_for
        plan, = controls('--edits',[spec_for(self.diagram)])
        base = dict(page='1-primary',output=1,draft=digest(self.p.draft),catalog=1)
        receipt = record_for(self.diagram,base,plan['initial'],plan['edits'][0],self.edited)
        for change,credit in [({},1),({'control':'unknown'},0),({'binding':'0'*64},0),({'catalog':True},0)]:
            self.receipts = [receipt | change]
            self.write_edits()
            self.assertEqual(self.score()['metrics']['editable'],(credit,1))

    def test_edited_pixels_must_be_bound_to_draft_output_and_file(self):
        for changes in [dict(catalog=1),dict(catalog=None),dict(catalog=False),
                        dict(draft='0'*64),dict(edited='studio-'+'c'*64),dict(id='wrong'),
                        dict(source='lab-apparatus'),dict(edited=image(self.audit,'blue','metadata'))]:
            original = self.receipts[0]
            self.receipts[0] = original | changes
            self.write_edits()
            result = self.score()
            self.assertFalse(result['passes'])
            self.assertEqual(result['metrics']['automatic'],(1,1))
            self.assertEqual(result['metrics']['editable'],(0,1))
            self.receipts[0] = original
        self.receipts *= 2
        self.write_edits()
        with self.assertRaises(ValueError):
            self.score()
        self.prepare([item(diagram=dict(id=self.key,alt='Crop'))],[task(1,figure=True)])
        result = self.score()
        self.assertEqual(result['figures']['usable'],1)
        self.assertEqual(result['figures']['static'],1)
        self.assertEqual(result['metrics']['automatic'],(1,1))
        self.assertFalse(result['passes'])

    def test_figure_subset_cannot_hide_a_static_sibling(self):
        questions = [item(diagram=self.diagram),item(diagram={'id':self.key,'alt':'A static crop'})]
        self.prepare(questions,[task(1,2,figure=True)],response_counts=[2])
        self.assertEqual(self.score()['metrics']['editable'],(0,1))
        self.p.grade['tasks'][0]['figure_outputs']=[1]
        self.p.save()
        with self.assertRaises(ValueError):
            self.score()

    def scoped_item(self, owner, **change):
        parts = [dict(type='number',prompt=f'Side {i}',number=i,points=1) for i in (1,2)]
        layout = dict(owner=owner,figureBox=[20,50,950,900],fields=[dict(kind='value',box=[]) for _ in parts])
        return item('multipart',points=2,parts=parts,prompt='Use the given lengths.',sourcePage=1,
                    diagram=self.diagram,responseLayout=layout) | change

    def test_figure_credit_is_per_claim_even_on_a_shared_card(self):
        tasks = [task(1,parts=[i],figure=True) for i in (1,2)]
        for owner,misses in [(0,[]),(1,[2]),(2,[1])]:
            self.prepare([self.scoped_item(owner)],tasks)
            result = self.score()
            self.assertEqual(result['pages'][0]['figure_mismatches'],misses)
            self.assertEqual(result['pages'][0]['unsafe_tasks'],misses)
            self.assertEqual(result['metrics']['editable'],(2-len(misses),2))
            self.assertEqual(result['metrics']['answers'],(2,2))
            self.assertEqual(result['metrics']['correct'],(2-len(misses),2))
            self.assertEqual(result['metrics']['automatic'],(0 if misses else 2,2))
        q = self.scoped_item(1)
        self.prepare([q],[task(1,parts=[1]),tasks[1]])
        self.assertEqual(self.score()['metrics']['editable'],(0,1))
        self.prepare([q],[tasks[0],task(1,parts=[2])])
        self.assertTrue(self.score()['passes'])
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        self.assertTrue(self.score()['passes'])

    def test_scope_packet_matches_native_caption_and_pins(self):
        q = self.scoped_item(2,verified=False)
        q['diagram'] = self.diagram | dict(allowPartialPins=True,
                                          originalCrop=dict(id='studio-'+'b'*64,alt='hidden'))
        q['parts'][1]['pin'] = dict(x=30,y=65,width=18,label='B')
        q['responseLayout']['cropId'] = q['diagram']['originalCrop']['id']
        q['sourceLabel'] = 'hidden'
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        packet = blind_packet(self.root,dict(id=1,student=self.p.student))
        self.assertNotIn(b'hidden',packet)
        self.assertNotIn(b'cropId',packet)
        data, = json.loads(packet)['questions']
        self.assertEqual(data['figure_scope'],dict(sourcePage=1,owner=2,pinnedParts=[2],
                         allowPartialPins=True,caption='Figure for Part 2'))
        self.assertEqual(data['parts'][1]['pin'],q['parts'][1]['pin'])
        result = self.score()
        self.assertEqual(result['figures']['usable'],1)
        self.assertEqual(result['metrics']['editable'],(1,1))
        self.assertEqual(result['metrics']['automatic'],(0,1))
        self.assertEqual(result['false_approvals'],0)
        q['parts'][0]['pin'] = q['parts'][1].pop('pin')
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        data, = json.loads(blind_packet(self.root,dict(id=1,student=self.p.student)))['questions']
        self.assertEqual(data['figure_scope']['caption'],'')
        self.assertEqual(data['figure_scope']['pinnedParts'],[1])
        self.assertEqual(self.score()['figures']['usable'],0)

    def test_wrong_page_invalid_owner_and_other_parts_writing_space_are_held(self):
        space = self.scoped_item(1)
        space['responseLayout']['fields'][1]['box'] = [100,100,200,200]
        for q in [space,self.scoped_item(3),self.scoped_item(True),self.scoped_item('1'),
                  self.scoped_item(1,sourcePage=2),self.scoped_item(1,sourcePage=True)]:
            self.prepare([q],[task(1,figure=True)],response_counts=[2])
            result = self.score()
            self.assertEqual(result['pages'][0]['figure_mismatches'],[1])
            self.assertEqual(result['metrics']['editable'],(0,1))
            self.assertEqual(result['false_approvals'],1)

    def test_previous_packet_hash_is_checked_without_replacing_evidence(self):
        for owner in (0,1):
            self.prepare([self.scoped_item(owner)],[task(1,figure=True)],response_counts=[2])
            # Recreate the old file independently of the compatibility reader.
            previous = json.loads(blind_packet(self.root,dict(id=1,student=self.p.student)))
            previous['questions'][0].pop('figure_scope')
            raw = (json.dumps(previous,sort_keys=True,indent=2,ensure_ascii=False)+'\n').encode()
            self.p.grade['packet_sha256'] = sha256(raw).hexdigest()
            self.p.save()
            result = self.score()
            self.assertEqual('missing scoped figure review' in result['issues'],bool(owner))
            self.assertEqual(result['passes'],not owner)
            self.assertEqual(result['metrics']['automatic'],(1,1))
            self.assertEqual(attempt_fingerprint(self.root),self.evidence['attempt_sha256'])

    def test_legacy_edit_must_change_visible_ink(self):
        def drawing(folder, size, paper, ink='blue'):
            canvas = Image.new('RGBA',(size,size),paper)
            canvas.putpixel((1,1),(0,0,255,255) if ink == 'blue' else (255,0,0,255))
            path = folder/'figure.png'
            canvas.save(path)
            key = 'studio-'+digest(path)
            path.rename(folder/(key+'.png'))
            return key
        original = drawing(self.original,4,(255,255,255,0))
        self.prepare([item(diagram=self.diagram | dict(id=original))],[task(1,figure=True)])
        for size,ink,credit in [(4,'blue',0),(8,'blue',0),(4,'red',1)]:
            self.receipts[0]['edited'] = drawing(self.audit,size,'white',ink)
            self.write_edits()
            result = self.score()
            self.assertEqual(result['metrics']['editable'],(credit,1))
            self.assertEqual(result['metrics']['automatic'],(1,1))
            self.assertEqual(result['false_approvals'],0)
        for key,value in [('markup',{'version':1}),('pdfObjects',{'version':1}),
                          ('pdfDrawing',{'version':1}),('bookRecipe',{})]:
            diagram = self.diagram | {key:value}
            self.prepare([item(diagram=diagram)],[task(1,figure=True)])
            self.assertEqual(self.score()['metrics']['editable'],(0,1))

    def test_supported_key_sets_and_individual_checks(self):
        for q in (item('choices',correct='Y',wrong1='N'),
                  item('multans',correct='2',correct2='4',wrong1='3'),
                  item('matching',item1='A',match1='1',item2='B',match2='2'),
                  item('numfunc',expression='2x',variables='x'),item('chemeqn',equation='2H2 + O2 -> 2H2O'),
                  item('string',blankanswer='red',prompt='Name the color ___')):
            self.prepare([q | dict(diagram=self.diagram)],[task(1,figure=True)],
                         response_counts=[2 if q['type']=='matching' else 1])
            self.assertTrue(self.score()['passes'],q['type'])
        for kind in ('fields','arithmetic-fields','slope-intercept','blind','calculation','reconciled'):
            self.prepare([item(diagram=self.diagram,answerCheck=kind,answerSeal='a'*64)],[task(1,figure=True)])
            self.assertTrue(self.score()['passes'],kind)
        for q in (item('choices',correct='Y',wrong1='Y'),item('multans',correct='A',wrong1='B'),
                  item('matching',item1='A',match1='1',item2='B'),
                  item('essay',referenceKey='Answer: unavailable.'),item(number='5_5'),
                  item('multans',correct='1',correct2='2',correct7='3',wrong1='4')):
            self.prepare([q | dict(diagram=self.diagram)],[task(1,figure=True)])
            self.assertEqual(self.score()['false_approvals'],1,q['type'])

    def test_threshold_without_excusing_holds_or_teacher_intervention(self):
        for n in (50,51):
            questions = [item(diagram=self.diagram)] + [item()]*(n-2) + [item(verified=False)]
            tasks = [task(1,figure=True)] + [task(i) for i in range(2,n+1)]
            self.prepare(questions,tasks,ambiguous_tasks=[n])
            result = self.score()
            self.assertEqual(result['metrics']['correct'],(n,n))
            self.assertEqual(result['metrics']['automatic'],(n-1,n))
            self.assertEqual(result['passes'],n==51)
        questions[-1]['approved']=True
        tasks[-1]['correct']=False
        self.prepare(questions,tasks)
        result = self.score()
        self.assertEqual(result['false_approvals'],1)
        self.assertFalse(result['passes'])

    def test_unreported_kind_or_stale_proof_cannot_pass(self):
        for kind in ('figuretarget','figureangle','figurepoints','flower3d','plot','unknown'):
            self.prepare([item(kind,diagram=self.diagram)],[task(1,figure=True)])
            self.assertEqual(self.score()['metrics']['answers'],(0,1))
        for attrs in [dict(worksheetImport=False),dict(sourceWarning='Unclear'),dict(approved=True),
                      dict(verified=1),dict(answerVerified=False),dict(answerSeal='not-a-seal')]:
            self.prepare([item(diagram=self.diagram,**attrs)],[task(1,figure=True)])
            self.assertEqual(self.score()['false_approvals'],1)

    def test_local_verification_and_unrecorded_response_acceptance(self):
        local = item()
        del local['answerSeal'], local['answerCheck']
        self.prepare([item(diagram=self.diagram),local],[task(1,figure=True),task(2)])
        self.assertTrue(self.score()['passes'])
        del self.p.grade['tasks'][1]['accepts_correct']
        self.p.save()
        result = self.score()
        self.assertTrue(result['diagnostic_only'])
        self.assertFalse(result['passes'])
        self.assertEqual(result['metrics']['answers'],(2,2))
        self.prepare([local | dict(diagram=self.diagram)],[task(1,figure=True)])
        self.assertEqual(self.score()['false_approvals'],1)

    def test_placement_review_and_orphaned_blank(self):
        layout = dict(owner=1,figureBox=[0,0,900,900],fields=[dict(kind='value',box=[10,20,30,40])])
        self.prepare([item(responseLayout=layout,diagram=self.diagram)],[task(1,figure=True)])
        result = self.score()
        self.assertEqual(result['metrics']['correct'],(1,1))
        self.assertEqual(result['false_approvals'],1)
        parts = [dict(type='number',prompt='First value',number='1'),
                 dict(type='number',prompt='Second value',number='2')]
        q = item('multipart',prompt='Name the system: ___',parts=parts,diagram=self.diagram)
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        self.assertEqual(self.score()['pages'][0]['visibility_conflicts'],[1])

    def test_fingerprints_attempts_and_provider_failures(self):
        self.assertFalse(self.score(manifest_sha256='0'*64)['passes'])
        self.assertFalse(self.score(attempt_sha256='0'*64)['passes'])
        self.assertFalse(self.score(attempt_sha256=None)['passes'])
        (self.p.run/'1').mkdir()
        self.assertFalse(self.score()['passes'])
        (self.p.run/'1').rmdir()
        (self.root/'1-retry').mkdir()
        self.assertFalse(self.score()['passes'])
        (self.root/'1-retry').rmdir()
        self.p.receipts[0]['cached']=12
        self.p.write_receipts()
        self.assertFalse(self.score()['passes'])
        self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
        self.events[4]['usage']['prompt_tokens_details'] = dict(cached_tokens=12)
        self.write_events(self.events)
        self.assertTrue(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
        for change in [{},dict(retry=True),dict(cache_hit=True),dict(status=500)]:
            self.p.receipts.append(self.p.receipts[0] | change)
            self.p.write_receipts()
            self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
            self.p.receipts.pop()
        self.p.receipts[0]['request_id']=self.p.receipts[1]['request_id']='duplicate'
        self.p.write_receipts()
        self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])

    def test_missing_first_draft_cannot_be_replaced_by_recovery(self):
        self.p.draft.rename(self.original/'checkpoint.json')
        result = self.score(attempt_sha256=attempt_fingerprint(self.root))
        self.assertEqual(result['metrics']['automatic'],(0,1))
        self.assertEqual(result['metrics']['editable'],(0,1))
        self.assertFalse(result['passes'])

    def test_complete_blind_export_and_legacy_limit(self):
        q = item('multans',correct='1',correct2='2',correct6='3',wrong5='4',wrong6='5',
                 diagram=self.diagram | dict(labels='x,y,z'),title='Private name',verification='hidden assurance',
                 sourceWarning='hidden warning',sourceCheck=dict(version=1,pageHash='a'*64))
        self.prepare([q],[task(1,figure=True)])
        packets = self.root/'blind'
        self.assertEqual(self.cli('--export',str(packets)).returncode,0)
        self.assertEqual(self.cli('--export',str(packets)).returncode,2)
        self.assertEqual(packets.stat().st_mode & 0o077,0)
        packet = packets/'1.json'
        self.assertEqual(digest(packet),self.p.grade['packet_sha256'])
        self.assertNotIn('hidden',packet.read_text())
        data, = json.loads(packet.read_text())['questions']
        self.assertEqual(data['correct6'],'3')
        self.assertEqual(data['wrong6'],'5')
        self.assertEqual(data['private_title'],'Private name')
        self.assertEqual(data['description'],self.diagram['alt'])
        self.assertEqual(data['word_bank'],'x,y,z')
        self.assertEqual(digest(packets/data['image']),self.key[7:])
        self.assertEqual(digest(packets/'1.pdf'),self.p.student)
        for key in ('answerSeal','answerCheck','worksheetImport','verified','sourceCheck'):
            self.assertNotIn(key,data)
        self.assertTrue(self.score()['passes'])
        self.p.grade['packet_sha256'] = 'f'*64
        self.p.save()
        with self.assertRaises(ValueError):
            self.score()
        del self.p.grade['packet_sha256']
        self.p.save()
        self.assertEqual(self.score()['metrics']['answers'],(0,1))
        self.assertTrue(self.score()['diagnostic_only'])

    def test_numeric_only_student_issues_and_invalid_controls(self):
        for opts in (dict(prompt='Use the result of question 4.'),dict(missingImage=True),
                     dict(prompt='Read the chart on\npage 7.',sourcePage=8),
                     dict(prompt='Use the figure on the previous page.'),
                     dict(prompt='Enter the minimum ___ and maximum [blank].'),
                     dict(sourcePointsReview=True),
                     dict(prompt='What is {{value}} minus one?')):
            self.prepare([item(**opts)],[task(1)])
            self.assertEqual(self.score()['pages'][0]['visibility_conflicts'],[1],opts)
            self.assertEqual(self.score()['false_approvals'],1)
        for opts in (dict(points=0),dict(points='0.5'),dict(tolerance=-1),dict(sigfigs=25),
                     dict(tolerance='NaN'),dict(units='m!')):
            self.prepare([item(diagram=self.diagram,**opts)],[task(1,figure=True)])
            self.assertEqual(self.score()['pages'][0]['grading_conflicts'],[1],opts)
            self.assertEqual(self.score()['false_approvals'],1)

    def test_student_control_counts_not_question_counts(self):
        pairs = item('matching',item1='a',match1='A',item2='b',match2='B',item4='c',match4='C')
        graph = item('trig',wave='sin',amplitude=2,midline=0,gradeaxes=True,gradebounds=True)
        for q,count in ((pairs,3),(graph,5),(graph|dict(gradeaxes=1,gradebounds='0'),3),
                        (graph|dict(gradeaxes=False,gradebounds=' 1 '),3)):
            qs = [item(diagram=self.diagram),q]
            tasks = [task(1,figure=True),task(2)]
            self.prepare(qs,tasks)
            self.assertEqual(self.score()['pages'][0]['field_mismatches'],[2])
            self.prepare(qs,tasks,response_counts=[1,count])
            self.assertTrue(self.score()['passes'])

    def test_wrong_answer_receives_credit_or_was_never_tried(self):
        for q in (item(number='4',tolerance=1),item('string',prompt='Two plus two ___',blankanswer='4',blankalt1='5')):
            self.prepare([q|dict(diagram=self.diagram)],[task(1,figure=True,rejects_wrong=False)])
            result = self.score()
            self.assertFalse(result['passes'])
            self.assertEqual(result['false_approvals'],1)
            self.assertEqual(result['metrics']['correct'],(0,1))
            del self.p.grade['tasks'][0]['rejects_wrong']
            self.p.save()
            self.assertIn('untested wrong answers',self.score()['issues'])
        self.prepare([item('essay',referenceKey='Use a diagram.',diagram=self.diagram)],[task(1,figure=True)])
        del self.p.grade['tasks'][0]['rejects_wrong']
        self.p.save()
        self.assertTrue(self.score()['passes'])

    def test_worker_timeout_or_extra_meter_is_never_a_clean_attempt(self):
        e = self.events
        for changed in (e[:-1], e[:4]+e[5:], e[:3]+[e[3]|dict(status=0)]+e[4:],
                        e[:-1]+[e[-1]|dict(success=False)], e[:-1]+[e[-1]|dict(questions=2)],
                        e[:4]+[e[4]|dict(usage=None)]+e[5:], e[:1]+[dict(route='missing-keys')]+e[1:],
                        e[:4]+[e[4]|dict(usage=dict(prompt_tokens=110,completion_tokens=10))]+e[5:],
                        e[:3]+[e[1]]+e[3:],e[:4]+[e[4]|dict(id='second')]+e[5:]):
            self.write_events(changed)
            current = attempt_fingerprint(self.root)
            self.assertNotEqual(current,self.evidence['attempt_sha256'])
            self.assertFalse(self.score(attempt_sha256=current)['passes'])
        self.write_events(e)
        self.assertTrue(self.score()['passes'])
        extra = self.meter.with_name('second.jsonl')
        extra.write_bytes(self.meter.read_bytes())
        self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
        extra.unlink()
        self.meter.unlink()
        self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])

    def test_local_table_dispatch_count_survives_lost_matching_receipts(self):
        e = self.events
        prefix = e[:1]+[dict(route='response-table',grid=dict(rows=4,columns=3,blanks=2))]+e[1:-1]
        for sent in (None, '2', True, 1, 2, 3):
            finish = e[-1].copy()
            if sent is not None:
                finish['dispatches'] = sent
            self.write_events(prefix+[finish])
            result = self.score(attempt_sha256=attempt_fingerprint(self.root))
            self.assertEqual('worker dispatch count mismatch' in result['issues'],sent != 2)

    def test_provider_receipt_needs_status_and_no_outstanding_call(self):
        pending = self.p.run/'pending.json'
        pending.touch()
        self.assertIn('pending request',self.score(attempt_sha256=attempt_fingerprint(self.root))['issues'])
        pending.unlink()
        original = self.p.receipts[0]
        for bad in (original|dict(error={'message':'failed'}), {k:v for k,v in original.items() if k!='status'}):
            self.p.receipts[0] = bad
            self.p.write_receipts()
            self.assertIn('provider failure',self.score(attempt_sha256=attempt_fingerprint(self.root))['issues'])

    def test_equal_totals_are_distinct_with_independent_worker_responses(self):
        self.p.receipts.append(self.p.receipts[0].copy())
        self.p.write_receipts()
        e=self.events
        end=e[4]|dict(end='php-3',id='third')
        self.write_events(e[:-1]+[dict(start='php-3'),end,e[-1]])
        self.assertTrue(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
        del end['id']
        self.write_events(e[:-1]+[dict(start='php-3'),end,e[-1]])
        self.assertFalse(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])

    def test_native_evidence_is_bound_and_requires_the_key_and_seeds(self):
        proof=json.loads(self.engine.read_text())
        for bad in (dict(status='failed'),dict(scoredParts=0),dict(points=3),dict(seeds=[7])):
            report=proof|dict(outputs=[proof['outputs'][0]|bad])
            self.engine.write_text(json.dumps(report))
            fingerprint=attempt_fingerprint(self.root)
            self.assertNotEqual(fingerprint,self.evidence['attempt_sha256'])
            result=self.score(attempt_sha256=fingerprint)
            self.assertEqual(result['pages'][0]['native_failures'],[1])
            self.assertEqual(result['false_approvals'],1)
        self.engine.write_text(json.dumps(proof|dict(draft='bad')))
        with self.assertRaises(ValueError):
            self.score()
        self.engine.unlink()
        self.assertIn('missing first-pass native checks',self.score()['issues'])

    def test_invalid_credit_is_a_failure_after_verification_is_withdrawn(self):
        self.prepare([item(verified=False,points=0)],[task(1)])
        proof=json.loads(self.engine.read_text())
        self.engine.write_text(json.dumps(proof|dict(outputs=[dict(status='failed')])))
        result=self.score(attempt_sha256=attempt_fingerprint(self.root))
        self.assertEqual(result['pages'][0]['native_failures'],[1])
        self.assertEqual(result['pages'][0]['grading_conflicts'],[1])
        self.assertEqual(result['metrics']['automatic'],(0,1))
        self.assertEqual(result['metrics']['correct'],(0,1))
        self.assertEqual(result['false_approvals'],0)
        self.assertFalse(result['passes'])
        # Require an exact, content-free failure or hold on unverified rows.
        for output in (dict(status='failed',notes='unexpected'),dict(status='ready')):
            self.engine.write_text(json.dumps(proof|dict(outputs=[output])))
            with self.assertRaises(ValueError):
                self.score(attempt_sha256=attempt_fingerprint(self.root))

    def test_mixed_table_uses_native_written_positions(self):
        rows=[['A','B'],[dict(answer='red'),dict(answer='A longer handwritten description goes here.')]]
        q=item('table',table=dict(rows=rows),diagram=self.diagram)
        tasks=[task(1,cells=[[1,c]],figure=True) for c in (1,2)]
        del tasks[1]['rejects_wrong']
        self.prepare([q],tasks)
        self.assertFalse(self.score()['passes'])
        proof=json.loads(self.engine.read_text())
        proof['outputs'][0].update(scoredParts=1,manualCells=[[1,2]])
        self.engine.write_text(json.dumps(proof))
        self.assertTrue(self.score(attempt_sha256=attempt_fingerprint(self.root))['passes'])
        proof['outputs'][0]['manualCells']=[[2,1]]
        self.engine.write_text(json.dumps(proof))
        with self.assertRaises(ValueError):
            self.score()

    def test_local_source_identity_and_real_zero_options(self):
        local=item(sourceCheck=dict(version=1,pageHash='a'*64))
        del local['answerSeal'],local['answerCheck']
        parts=[dict(type='number',prompt='First result',number=0,points='0.25'),
               dict(type='choices',prompt='Next result',correct=0,wrong1=1,points=0.75)]
        qs=[item(diagram=self.diagram),local,item('multipart',prompt='',parts=parts),
            item('matching',item2=0,match2=0,item4=1,match4=1)]
        ts=[task(1,figure=True),task(2),task(3),task(4)]
        self.prepare(qs,ts,response_counts=[1,1,2,2])
        self.assertTrue(self.score()['passes'])
        qs[1]['sourceCheck']['pageHash']=''
        self.prepare(qs,ts,response_counts=[1,1,2,2])
        self.assertEqual(self.score()['false_approvals'],1)

    def test_pins_that_render_on_top_of_each_other_are_flagged(self):
        part=dict(type='number',number=2,prompt='A',points=0.5,pin=dict(x='50',y=40,width=20))
        other=part|dict(prompt='B',pin=dict(x=50.001,y=40))
        q=item('multipart',diagram=self.diagram,parts=[part,other])
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        self.assertEqual(self.score()['pages'][0]['visibility_conflicts'],[1])
        other['pin']['x']=70
        self.prepare([q],[task(1,figure=True)],response_counts=[2])
        self.assertTrue(self.score()['passes'])


if __name__ == '__main__':
    unittest.main()
