"""The supplementary acceptance report must see the same task as the student."""
import unittest
from stemstudio_acceptance import indistinguishable_labels


class VisibleLabels(unittest.TestCase):
    def test_hidden_identity(self):
        rows = [dict(title=f'Page 1 · {i}', prompt='Label the drawing.\n___', type='essay',
                     diagram=dict(id='shared',alt=f'Worksheet figure · {i}'),
                     referenceKey=f'Private {i}') for i in (2,1,3)]
        rows[1]['prompt']='Label the drawing.   ___'
        self.assertEqual(indistinguishable_labels(rows), [[1,2,3]])
        for i, row in enumerate(rows,1):
            row['prompt'] = f'Label the drawing. Marker {i}: ___'
        self.assertEqual(indistinguishable_labels(rows), [])

    def test_distinct_images_and_pins(self):
        q = dict(type='string',prompt='Label the diagram. ___', diagram=dict(id='example'))
        self.assertEqual(indistinguishable_labels([q,dict(q,diagram=dict(id='other')),
                                                   dict(q,pin=dict(x=12,y=80))]), [])
