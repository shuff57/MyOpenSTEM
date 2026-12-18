import json
from hashlib import sha256
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from stemstudio_screen import screen


class ScreenTests(unittest.TestCase):
    @patch('stemstudio_screen.preflight')
    @patch('stemstudio_screen.manifest', return_value=[{'id': 1}, {'id': 2}])
    def test_only_reviewed_documents(self, manifest, preflight):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            approved = {}
            for name in ('1.pdf', '2.pdf'):
                data = name.encode()
                (root / name).write_bytes(data)
                approved[name] = sha256(data).hexdigest()
            decisions = root / 'student-screen.json'
            with self.assertRaises(FileNotFoundError):
                screen(root)
            with patch('stemstudio_screen.subprocess.run') as command:
                screen(root, True)
                self.assertEqual(command.call_count, 2)
                self.assertFalse(decisions.exists())
            for bad in [{}, {'1.pdf': approved['1.pdf']}, dict(approved, extra='x'),
                        {**approved, '2.pdf': approved['1.pdf']}]:
                decisions.write_text(json.dumps(bad))
                with self.assertRaises(ValueError):
                    screen(root)
            decisions.write_text(json.dumps(approved))
            screen(root)
            (root / '1.pdf').write_bytes(b'changed')
            with self.assertRaises(ValueError):
                screen(root)
