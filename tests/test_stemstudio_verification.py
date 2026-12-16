"""Run python3 tests/test_stemstudio_verification.py without any API credentials."""

import unittest

from stemstudio_verification import unchanged


class VerificationTests(unittest.TestCase):
    def setUp(self):
        self.original = {
            "type": "essay",
            "prompt": "Explain",
            "referenceKey": "A",
            "verified": False,
        }
        self.checked = dict(
            self.original,
            answerVerified=True,
            verified=True,
            verification="Verified",
            answerCheck="blind",
            answerSeal="0" * 64,
        )

    def test_question_frozen(self):
        unchanged(self.original, self.checked)
        for field in (
            "prompt",
            "referenceKey",
            "number",
            "diagram",
            "sourcePage",
            "approved",
        ):
            with self.subTest(field=field), self.assertRaises(ValueError):
                unchanged(self.original, dict(self.checked, **{field: "changed"}))

    def test_source_warning(self):
        before = dict(self.original, sourceWarning="Check the scan")
        after = dict(self.checked, sourceWarning="Check the scan")
        with self.assertRaises(ValueError):
            unchanged(before, after)
        unchanged(before, dict(after, verified=False))

    def test_signed_source_result(self):
        before = dict(self.original, sourceWarning="Check the scan")
        proof = {"version": 1, "pageHash": "d" * 64}
        after = dict(self.checked, sourceWarning="Check the scan", sourceCheck=proof)
        unchanged(before, after)
        for change in (
            {"sourceCheck": dict(proof, version=2)},
            {"sourceCheck": dict(proof, pageHash="")},
            {"answerSeal": ""},
            {"answerVerified": False},
            {"verified": False},
        ):
            with self.subTest(change=change), self.assertRaises(ValueError):
                unchanged(before, dict(after, **change))

    def test_incomplete_metadata(self):
        for field, value in (
            ("answerSeal", ""),
            ("verification", ""),
            ("answerVerified", 1),
            ("verified", False),
        ):
            with self.subTest(field=field), self.assertRaises(ValueError):
                unchanged(self.original, dict(self.checked, **{field: value}))


if __name__ == "__main__":
    unittest.main()
