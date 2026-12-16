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
