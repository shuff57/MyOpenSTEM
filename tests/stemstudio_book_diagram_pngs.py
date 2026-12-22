"""Check student PNGs for the intended static states of four CHEM 11 diagrams.

Run python3 -B tests/stemstudio_book_diagram_pngs.py with Pillow installed.
The published SVGs use screen animations. These positions come from their
static paths, including the particle trays' 1.08 scale. They are independent
of the Studio rasterizer, the names of the SVG classes and the answer keys.
"""
from pathlib import Path
import unittest

from PIL import Image


ASSETS = Path(__file__).resolve().parents[1] / 'img' / 'studio'
INK = (24, 45, 67)
RUST = (165, 61, 22)
WHITE = (255, 255, 255)


class StaticBookDrawings(unittest.TestCase):
    def load(self, slug, width, height):
        with Image.open(ASSETS / f'book-chem-11-{slug}.png') as source:
            self.assertEqual(source.format, 'PNG')
            self.assertEqual(source.width * height, source.height * width)
            self.scale = source.width / width
            self.assertGreaterEqual(self.scale, 1)
            white = Image.new('RGBA', source.size, WHITE + (255,))
            self.image = Image.alpha_composite(white, source.convert('RGBA')).convert('RGB')

    def at(self, x, y, expected):
        actual = self.image.getpixel((round(x * self.scale), round(y * self.scale)))
        self.assertLessEqual(max(abs(a-b) for a, b in zip(actual, expected)), 3,
                             f'Expected {expected} at ({x}, {y}), saw {actual}')

    def test_reacted_particles(self):
        self.load('limiting-particle-counts', 710, 480)
        # Eight vertical H–Cl bonds replace the old horizontal H–H and Cl–Cl bonds.
        for x in (481, 619):
            for y in (111, 238):
                for offset in (-38, 38):
                    self.at(x + offset, y, INK)
                    self.at(x + offset + 13, y - 20, (217, 237, 249))
                    self.at(x + offset + 13, y + 20, (255, 237, 223))
                    self.at(x, y + offset, WHITE)

    def test_electron_and_ions(self):
        self.load('valence-transfer', 620, 380)
        self.at(168, 102, RUST)  # Electron starts at sodium above.
        self.at(168, 298, WHITE)
        self.at(440, 298, RUST)  # Electron joins the chloride octet below.
        self.at(423, 280, INK)
        self.at(533, 280, INK)
        # Require visible charge symbols in the two otherwise empty corners.
        for box in ((155, 250, 178, 279), (540, 232, 565, 262)):
            patch = self.image.crop(tuple(round(v * self.scale) for v in box)).convert('L')
            self.assertGreater(sum(patch.histogram()[:128]), 5 * self.scale**2, box)

    def test_larger_paler_volume(self):
        self.load('dilution-comparison', 620, 394)
        self.at(132, 145, WHITE)
        self.at(132, 240, (64, 150, 207))
        self.at(488, 145, (153, 207, 236))
        self.at(488, 240, (153, 207, 236))

    def test_same_low_pressure(self):
        self.load('boyle-comparison', 760, 386)
        # Both dots start at the low-pressure end for the compression task.
        self.at(310, 266, RUST)
        self.at(490, 266, RUST)


if __name__ == '__main__':
    unittest.main()
