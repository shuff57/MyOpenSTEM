"""Prove that real student handouts preserve the model without digital inputs or keys."""
import base64
import json
import os
from pathlib import Path
import subprocess
import unittest
from io import BytesIO

from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
MODELS = json.loads((ROOT/'assessment/libs/figuremolecule.json').read_text())


def handout(items):
    raw = subprocess.run([os.environ.get('PHP_BIN','php'),'tests/stemstudio_paper_graph.php',
                          '--starter-batch-json'],cwd=ROOT,input=json.dumps(items).encode(),
                         check=True,capture_output=True).stdout
    return json.loads(raw)['worksheet']


def exercise(model,check,show=False):
    return dict(type='figuremolecule',molecule=model['name'],prompt='Rotate the model and answer the questions.',
                points=3,showLonePairs=show,partial=True,title='PRIVATE_TEACHER_NAME',
                criteria=[dict(check='shape',weight=2),dict(check='geometry',weight=1),
                          dict(check='lone',weight=1),dict(weight=5,**check)])


class PaperMolecule(unittest.TestCase):
    def test_print_all_and_repeat_without_answers(self):
        items = [exercise(m,dict(check='angle',tolerance=0.8),True) for m in MODELS]
        for model in MODELS:
            angles = sorted({p[2] for p in model['pairs']})
            if len(angles)>1:
                items.append(exercise(model,dict(check='pair',target=angles[0])))
        items.append(dict(items[3],prompt='Which bonds can you see?',showLonePairs=False))
        items.append(items[3])
        result = handout(items)
        self.assertEqual(len(result['questions']),len(items))
        self.assertEqual(len(result['figures']),12)
        for item,q in zip(items,result['questions']):
            model = next(m for m in MODELS if m['name']==item['molecule'])
            body = q['html']
            for private in ['PRIVATE_', 'Molecule response', 'Rotate the model', 'figuremolecule',
                            'partial', 'criteria', 'weight', 'tolerance', '<input', '<script', 'answerbox']:
                self.assertNotIn(private,body)
            self.assertEqual(body.count('studio-molecule-paper'),1)
            self.assertEqual(body.count('Molecular shape '),1)
            self.assertEqual(body.count('Electron geometry '),1)
            self.assertEqual(body.count('Number of lone pairs '),1)
            self.assertEqual(body.count('Dot pair ('),len(model['lone']) if item['showLonePairs'] else 0)
            self.assertEqual(body.count('<img '),1)
            for i,atom in enumerate(model['atoms'][1:],1):
                self.assertIn(f"{atom['sym']} {i} (",body)
            rule = item['criteria'][-1]
            if rule['check']=='angle':
                self.assertIn('Choose atoms',body)
            else:
                self.assertIn(f"forming {rule['target']}°",body)
                self.assertNotIn('Choose atoms',body)
            if item['prompt'].startswith('Which'):
                self.assertIn(item['prompt'],body)
            else:
                self.assertIn('Use the diagram',body)
        for ident,asset in result['figures'].items():
            self.assertTrue(any(ident in q['html'] for q in result['questions']))
            with Image.open(BytesIO(base64.b64decode(asset['data'],validate=True))) as image:
                self.assertEqual(image.format,'PNG')
                self.assertEqual(image.size,(552,552))
                self.assertGreater(len(image.getcolors()),1)
