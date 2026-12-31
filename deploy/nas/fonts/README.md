The print versions of the Earth science diagrams use the Noto Sans variable face for regular text and the renderer's bundled weights for headings. This keeps exported labels aligned when the import container has only DejaVu installed. The packaged runtime includes the [font license](OFL-NotoSans.txt).

The source is [Noto Sans](https://github.com/notofonts/latin-greek-cyrillic) version 2.015 from the Fedora google-noto-sans-vf-fonts package. The original `NotoSans[wght].ttf` has SHA-256 `fb53504de62e767a54695416123d68d67f71c9b69722175184ad56e7dd13547b`. To reproduce the subset, run the following from the pinned renderer checkout with FontTools 4.67.0 and the original file.

```sh
python3 - <<'PY' > subset.lst
from fontTools.ttLib import TTFont
points = TTFont('assets/fonts/NotoSans-Regular.ttf').getBestCmap()
print(','.join('U+%04X' % point for point in points))
PY
pyftsubset 'NotoSans[wght].ttf' --unicodes-file=subset.lst --name-IDs='*' \
    --layout-features='*' --output-file=NotoSans-Variable.ttf
```
