"""PHP_BIN=php python3 -B tests/stemstudio_vector_import.py

Real Poppler PDF extraction, no online services or shared image directory.
The PHP fixture supplies synthetic inventory and source-audit responses.
"""
from base64 import b64encode
import json
import os
from pathlib import Path
import subprocess

from stemstudio_vector_pages import AXES, AXIS_MATRIX, CELL, TRIANGLE, pdf_page, stream

ROOT = Path(__file__).resolve().parents[1]


def pdf(*graphics, width=500, height=400):
    """Independent page objects sharing a single font. Marginal words are outside every crop."""
    ids = [4+2*i for i in range(len(graphics))]
    objects = [b'<< /Type /Catalog /Pages 2 0 R >>',
               b'<< /Type /Pages /Kids ['+b' '.join(b'%d 0 R' % i for i in ids)+b'] /Count %d >>' % len(ids),
               b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>']
    for index, body in enumerate(graphics):
        header = b'0 g BT /F1 14 Tf 72 364 Td (EXTERNAL-HEADER-%d) Tj ET\n' % (index+1)
        footer = b'\n0 g BT /F1 12 Tf 72 25 Td (EXTERNAL-FOOTER-%d) Tj ET\n' % (index+1)
        objects.extend([b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Contents %d 0 R '
                        b'/Resources << /Font << /F1 3 0 R >> >> >>' % (width, height, ids[index]+1),
                        stream(header+body+footer)])
    blob = bytearray(b'%PDF-1.4\n%\xe1\xe2\xe3\xe4\n')
    offsets = []
    for index, body in enumerate(objects, 1):
        offsets.append(len(blob))
        blob.extend(b'%d 0 obj\n' % index+body+b'\nendobj\n')
    xref = len(blob)
    blob.extend(b'xref\n0 %d\n0000000000 65535 f \n' % (len(objects)+1))
    for pos in offsets:
        blob.extend(b'%010d 00000 n \n' % pos)
    blob.extend(b'trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n' % (len(objects)+1, xref))
    return bytes(blob)


def fixtures():
    # Several pairs have identical cropped pixels. A successful extraction at
    # one location must not license a hidden or unsupported word elsewhere.
    def actual(original, replacement, body=TRIANGLE):
        # A marked span can announce a different character from the one
        # actually printed. Same length, ink, position and crop bytes.
        return pdf(body.replace(b'(A) Tj', b'/Span << /ActualText ('+replacement+
                                b') >> BDC ('+original+b') Tj EMC'))

    white = b'1 g BT /F1 15 Tf 360 210 Td (GHOST) Tj ET\n'
    def alternate_axis(name):
        return pdf(AXES+b'BT /F1 13 Tf '+AXIS_MATRIX[name]+b' Tm '
                   b'/Span << /ActualText (Speed \\(m/h\\)) >> BDC (Speed \\(m/s\\)) Tj EMC ET\n')

    twins = (b'q 1 0 0 1 -75 0 cm\n'+TRIANGLE+b'Q\nq 1 0 0 1 175 0 cm\n'+TRIANGLE)
    lines = b''.join(b'%d %d m %d %d l S\n' % (340+i%25, 120+i//25, 341+i%25, 121+i//25)
                     for i in range(406))
    return {
        **{name: pdf_page(name) for name in ('V1', 'V2', 'scan', 'shading')},
        **{name: pdf_page(name) for name in AXIS_MATRIX},
        'alternateUp': alternate_axis('axis-up'),
        'alternateDown': alternate_axis('axis-down'),
        'odd': pdf(TRIANGLE, width=501, height=401),
        'second': pdf(TRIANGLE, CELL),
        'answerBox': pdf(TRIANGLE+b'0 G 1.5 w 358 178 64 28 re S\n'),
        'curved': pdf(b'0 G 2 w 100 120 m 180 280 260 125 350 220 c S\n'),
        'covered': pdf(TRIANGLE+b'1 g 86 272 20 21 re f\n'),
        'ocr': pdf(TRIANGLE+b'0 g BT /F1 15 Tf 3 Tr 350 210 Td (GHOST) Tj ET\n'),
        # This rule enters the word's bounding box but never touches its glyphs.
        'underline': pdf(TRIANGLE+b'0 G 1.4 w 358 208 m 424 208 l S\n'+white),
        'thin': pdf(TRIANGLE+b'0 g BT /F1 10 Tf 360 210 Td (x) Tj ET\n'),
        'words': pdf(TRIANGLE+b'0 g BT /F1 11 Tf 357 212 Td (Time \\(s\\)) Tj ET\n'),
        'sameText': actual(b'A', b'A'),
        'substitute': actual(b'A', b'4'),
        'substituteDigit': actual(b'10', b'70'),
        'substituteWord': actual(b'NO', b'10'),
        # Both B and C are present elsewhere in the original drawing.
        'otherLabel': actual(b'A', b'B'),
        'swapped': actual(b'A', b'B', TRIANGLE.replace(b'(B) Tj',
                          b'/Span << /ActualText (A) >> BDC (B) Tj EMC')),
        'offCrop': pdf(TRIANGLE+b'BT /F1 12 Tf 300 25 Td /Span << /ActualText (4) >> BDC (A) Tj EMC ET\n'),
        'reverse': pdf(TRIANGLE+b'0 g 348 198 83 44 re f\n'+white.replace(b'GHOST', b'SCALE')),
        'complex': pdf(TRIANGLE+lines),
        'repeated': pdf(twins+b'Q\n'),
        'samePage': pdf(twins+b'1 g BT /F1 14 Tf 225 221 Td (GHOST) Tj ET\nQ\n'),
        'otherPage': pdf(TRIANGLE, TRIANGLE+white),
    }


if __name__ == '__main__':
    data = {name: b64encode(source).decode() for name, source in fixtures().items()}
    subprocess.run([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_vector_import.php'],
                   cwd=ROOT, input=json.dumps(data).encode(), check=True)
