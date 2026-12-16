import hashlib
import tempfile
import unittest
from pathlib import Path
import json
from PIL import Image
from stemstudio_figure_score import score


class FigureScore(unittest.TestCase):
    def test_cases_cannot_be_dropped(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            ids = [str(n) for n in range(50)]
            attempts = [dict(id=i, figure=dict(id='spring', params={}), png=i+'.png') for i in ids]
            (root/'attempts.json').write_text(json.dumps(attempts))
            for row in attempts:
                Image.new('RGB', (2, 2)).save(root/row['png'])
            reviews = [dict(id=i, figure=True, note='Reviewed') for i in ids]
            self.assertTrue(score(ids, root, reviews)['above98'])
            missing = score(ids, root, reviews[:-1])
            self.assertEqual(missing['percent'], 98)
            self.assertFalse(missing['above98'])
            self.assertRaises(ValueError, score, ids, root, reviews + [reviews[0]])
            (root/'0.png').unlink()
            reviews[1]['figure'] = 'false'
            (root/'2.png').write_bytes(b'broken')
            self.assertEqual(score(ids, root, reviews)['misses'], ['0', '1', '2'])

    def test_failed_or_changed_replay_cannot_pass(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            row = dict(id='a', figure=dict(id='spring', params={}), png='a.png')
            source = root / 'attempts.json'
            source.write_text(json.dumps([row]))
            image = root / 'a.png'
            Image.new('RGB', (4, 3)).save(image)
            reviews = [dict(id='a', figure=True, note='Reviewed')]
            case = dict(id='a', studentHtml='<img src="a.png">', sha256=hashlib.sha256(image.read_bytes()).hexdigest())
            receipt = dict(attemptsSha256=hashlib.sha256(source.read_bytes()).hexdigest(), cases=[case])
            self.assertRaises(ValueError, score, ['a'], root, reviews, require_replay=True)

            def passed():
                (root / 'replay.json').write_text(json.dumps(receipt))
                return score(['a'], root, reviews)['passed']
            self.assertEqual(passed(), 1)
            case['studentHtml'] = '<img src="other.png">'
            self.assertEqual(passed(), 0)
            case['studentHtml'] = '<img src="a.png">'
            case['error'] = 'figure failed to reopen'
            self.assertEqual(passed(), 0)
            del case['error']
            Image.new('RGB', (5, 3)).save(image)
            self.assertEqual(passed(), 0)
            receipt['cases'] = []
            self.assertEqual(passed(), 0)
            source.write_text('[]')
            self.assertRaises(ValueError, passed)
