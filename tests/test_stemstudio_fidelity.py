"""Offline tests for strict thresholds and review evidence."""

import io
import unittest
from contextlib import redirect_stdout

from stemstudio_fidelity import key_text, score


class FidelityTests(unittest.TestCase):
    def setUp(self):
        self.rows = [
            {
                "kind": kind,
                "number": str(i),
                "candidate_hash": f"{kind}-{i}",
                "source_hash": "original",
                "page": "page1",
                "answer": "0" if kind == "answer" else "",
            }
            for kind, n in [("answer", 410), ("figure", 120)]
            for i in range(n)
        ]
        self.reviews = [
            dict(row, verdict="pass", basis="reviewed") for row in self.rows
        ]

    def result(self):
        with redirect_stdout(io.StringIO()):
            return score(self.rows, self.reviews)

    def test_independent_thresholds(self):
        for row in self.reviews[:8] + self.reviews[-2:]:
            row["verdict"] = ""
        self.assertTrue(self.result())
        self.reviews[8]["verdict"] = "wrong"
        self.assertFalse(self.result())
        self.reviews[8]["verdict"] = "pass"
        self.reviews[-3]["verdict"] = "unclear"
        self.assertFalse(self.result())

    def test_stale_or_missing_reviews(self):
        for key in self.rows[0]:
            with self.subTest(key=key):
                old = self.reviews[0][key]
                self.reviews[0][key] = "changed"
                with self.assertRaises(ValueError):
                    self.result()
                self.reviews[0][key] = old
        self.reviews.pop()
        with self.assertRaises(ValueError):
            self.result()

    def test_evidence_required(self):
        self.reviews[0]["basis"] = " "
        with self.assertRaises(ValueError):
            self.result()
        self.reviews[0]["basis"] = "checked"
        self.rows[0]["candidate_hash"] = self.reviews[0]["candidate_hash"] = ""
        with self.assertRaises(ValueError):
            self.result()

    def test_active_answer(self):
        self.assertEqual(
            key_text({"type": "number", "number": 0, "referenceKey": "2"}), "0"
        )
        self.assertEqual(key_text({"type": "numfunc", "referenceKey": "2"}), "")
        self.assertEqual(key_text({"type": "essay", "referenceKey": " "}), "")
        self.assertEqual(key_text({"type": "multipart", "referenceKey": "x"}), "x")


if __name__ == "__main__":
    unittest.main()
