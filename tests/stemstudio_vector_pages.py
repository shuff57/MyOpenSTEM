"""Original single-page PDF drawings for the Studio crop and classroom tests.

Import pdf_page(name) for bytes or pipe this script's stdout to a local reader.
Coordinates in the PDF are in points from the lower left. Studio's preview
is four pixels per point, with the origin at the upper left.
"""
import argparse
import sys

PREVIEW = (2000, 1600)
CROP = (200, 320, 1600, 960)  # left, top, width, height

# V1: the perpendicular sides have lengths 146 and 192 points. Use mm at
# half this drawing scale in the classroom question. Each edge is a separate
# paint operation. Editing the vertical edge must not recolour the other two.
TRIANGLE = b"""0 G 2.5 w
112 271 m 112 125 l S
112 125 m 304 125 l S
304 125 m 112 271 l S
0 g
BT /F1 18 Tf 88 277 Td (A) Tj ET
BT /F1 18 Tf 88 106 Td (B) Tj ET
BT /F1 18 Tf 312 106 Td (C) Tj ET
"""

# V2: a simplified animal cell. Leader 1 begins on its outer boundary.
# Leader 2 begins inside the coloured central oval, above the fill in
# paint order. The two closed shapes have four independent cubics apiece.
CELL = b"""0.25 0.65 0.85 rg
158 193 m
158 214 175 228 197 228 c
219 228 236 214 236 193 c
236 172 219 158 197 158 c
175 158 158 172 158 193 c
h f
0 G 2.5 w
110 200 m
110 247 145 275 195 275 c
245 275 280 247 280 200 c
280 153 245 125 195 125 c
145 125 110 153 110 200 c
h S
280 200 m 318 250 l S
198 193 m 314 147 l S
0 g
BT /F1 18 Tf 322 253 Td (1) Tj ET
BT /F1 18 Tf 320 134 Td (2) Tj ET
"""


AXES = b"""0.2 0.24 0.3 RG 1.7 w
114 288 m 114 125 l 399 125 l S
0.08 0.42 0.26 RG 2 w
114 125 m 189 203 l 263 203 l 360 265 l S
0 g
BT /F1 13 Tf 219 94 Td (Time \\(s\\)) Tj ET
BT /F1 11 Tf 107 108 Td (0) Tj ET
BT /F1 11 Tf 186 108 Td (1) Tj ET
BT /F1 11 Tf 260 108 Td (2) Tj ET
BT /F1 11 Tf 357 108 Td (3) Tj ET
"""
AXIS_MATRIX = {
    'axis-up': b'0 1 -1 0 83 168',
    'axis-down': b'0 -1 1 0 70 246',
    'axis-diagonal': b'0.866 0.5 -0.5 0.866 170 235',
}


def stream(data, attributes=b''):
    return (b'<< ' + attributes + b' /Length %d >>\nstream\n' % len(data) + data + b'\nendstream')


def pdf_page(name):
    """Return deterministic PDF bytes for a diagram, graph, bitmap or shaded drawing."""
    extra_resources = b''
    extra_objects = []
    if name in AXIS_MATRIX:
        drawing = AXES + b'BT /F1 13 Tf ' + AXIS_MATRIX[name] + b' Tm (Speed \\(m/s\\)) Tj ET\n'
    elif name == 'scan':
        extra_resources = b'/XObject << /Photo 6 0 R >>'
        bitmap = bytes(32 if (3*x - 16)**2 + (4*y - 14)**2 < 115 else 244
                       for y in range(8) for x in range(12))
        extra_objects.append(stream(bitmap, b'/Type /XObject /Subtype /Image /ColorSpace /DeviceGray '
                                            b'/BitsPerComponent 8 /Width 12 /Height 8'))
        drawing = b'q 240 0 0 160 95 120 cm /Photo Do Q\n'
    elif name == 'shading':
        # The ordinary edges are intentional. A reader that silently drops
        # the unsupported axial colour gradient would offer a partial redraw.
        extra_resources = b'/Shading << /Colour 6 0 R >>'
        extra_objects.append(b'<< /ShadingType 2 /ColorSpace /DeviceRGB /Coords [112 125 304 125] '
                             b'/Function << /FunctionType 2 /Domain [0 1] /C0 [0 0 1] /C1 [1 0 0] /N 1 >> '
                             b'/Extend [true true] >>')
        drawing = b'q 112 271 m 112 125 l 304 125 l h W n /Colour sh Q\n' + TRIANGLE
    else:
        drawing = {'V1': TRIANGLE, 'V2': CELL}[name]
    # Keep ordinary text above and below the crop to catch accidental
    # whole-page extraction, even when it would draw off the canvas.
    content = (b'BT /F1 14 Tf 72 362 Td (OUTSIDE-TOP) Tj ET\n' + drawing +
               b'BT /F1 14 Tf 72 26 Td (OUTSIDE-BOTTOM) Tj ET\n')
    objects = [
        b'<< /Type /Catalog /Pages 2 0 R >>',
        b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '
        b'/Resources << /Font << /F1 4 0 R >> ' + extra_resources + b' >> >>',
        b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        stream(content),
        *extra_objects,
    ]
    document = bytearray(b'%PDF-1.4\n%\xe2\xe3\xcf\xd3\n')
    offsets = []
    for index, body in enumerate(objects, 1):
        offsets.append(len(document))
        document.extend(b'%d 0 obj\n' % index + body + b'\nendobj\n')
    xref = len(document)
    document.extend(b'xref\n0 %d\n0000000000 65535 f \n' % (len(objects)+1))
    for offset in offsets:
        document.extend(b'%010d 00000 n \n' % offset)
    document.extend(b'trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n' %
                    (len(objects)+1, xref))
    return bytes(document)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('name', choices=['V1','V2','scan','shading',*AXIS_MATRIX])
    sys.stdout.buffer.write(pdf_page(parser.parse_args().name))
