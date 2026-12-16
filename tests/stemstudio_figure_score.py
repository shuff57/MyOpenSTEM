"""Score a frozen, independently rated student figure set without dropping failures."""
import argparse
import io
from PIL import Image
import hashlib
import json
from pathlib import Path


def score(ids, folder, reviews):
    if not ids or len(ids) != len(set(ids)):
        raise ValueError('Missing or repeated case IDs')
    expected = set(ids)

    def index(rows):
        result = {row['id']: row for row in rows}
        if len(result) != len(rows) or not set(result) <= expected:
            raise ValueError('Duplicate or unexpected case')
        return result

    attempts = index(json.loads((folder / 'attempts.json').read_text()))
    verdicts = index(reviews)
    hashes = {}
    misses = []
    for name in ids:
        attempt = attempts.get(name, {})
        verdict = verdicts.get(name, {})
        spec = attempt.get('figure', {})
        path = folder / attempt.get('png', '')
        if (not spec.get('id') or not isinstance(spec.get('params'), dict)
                or path.resolve().parent != folder.resolve() or not path.is_file()):
            misses.append(name)
            continue
        image = path.read_bytes()
        hashes[name] = hashlib.sha256(image).hexdigest()
        try:
            with Image.open(io.BytesIO(image), formats=['PNG']) as png:
                png.verify()
        except (OSError, ValueError, SyntaxError, Image.DecompressionBombError):
            misses.append(name)
            continue
        if (verdict.get('figure') is not True
                or not str(verdict.get('note') or '').strip()):
            misses.append(name)
    passed = len(ids) - len(misses)
    return dict(passed=passed, total=len(ids), percent=100 * passed / len(ids),
                above98=100 * passed > 98 * len(ids), misses=misses, sha256=hashes)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for field in ['ids', 'folder', 'reviews']:
        parser.add_argument(field, type=Path)
    args = parser.parse_args()
    result = score(json.loads(args.ids.read_text()), args.folder, json.loads(args.reviews.read_text()))
    print(json.dumps(result, indent=2))
    raise SystemExit(0 if result['above98'] else 1)
