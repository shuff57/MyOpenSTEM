"""Prepare offline page images, or check the digest list from visual inspection."""
from hashlib import sha256
from pathlib import Path
import argparse
import json
import subprocess

from stemstudio_phase4 import manifest
from stemstudio_endpoint import preflight


def screen(root, render=False):
    rows = manifest(root)
    paths = [root / f"{r['id']}.pdf" for r in rows]
    preflight(paths)
    if render:
        previews = root / 'screen'
        previews.mkdir(exist_ok=True)
        for path in paths:
            subprocess.run(['pdftoppm', '-scale-to', '1500', '-png', str(path),
                            str(previews / path.stem)], check=True, timeout=60)
        return
    # A successful text extraction cannot establish that the page is blank.
    # Require a separate decision about the visible student material per PDF.
    approved = json.loads((root / 'student-screen.json').read_text())
    if not isinstance(approved, dict) or set(approved) != {p.name for p in paths}:
        raise ValueError('Missing or unexpected visual screening decisions')
    for path in paths:
        if approved[path.name] != sha256(path.read_bytes()).hexdigest():
            raise ValueError(f'Student screening mismatch for {path.name}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('--render', action='store_true')
    args = parser.parse_args()
    screen(args.root, args.render)
