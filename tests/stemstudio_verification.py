"""Score an offline snapshot of server checks against the frozen review ledger.

Usage: python3 tests/stemstudio_verification.py BENCHMARK SOLVED LEDGER CHECKED
The PHP harness validates signatures before export. This report is not an
authorization mechanism. It never calls a model or changes the original ledger.
"""

import csv
import json
import sys
from collections import Counter
from pathlib import Path

from stemstudio_fidelity import above_target, audit, evidence, require, score

METADATA = {"verified", "answerVerified", "answerSeal", "answerCheck", "verification"}


def unchanged(before, after):
    def content(q):
        return {k: v for k, v in q.items() if k not in METADATA}

    require(content(before) == content(after), "Question or proposed key changed")
    require(type(after["answerVerified"]) is bool, "Missing check result")
    require(type(after["verified"]) is bool, "Missing assignment gate")
    require(
        after["verified"]
        == (after["answerVerified"] and not after.get("sourceWarning")),
        "Source review bypass or inconsistent check",
    )
    if after["answerVerified"]:
        require(after["verification"], "Missing verification method")
        if "answerCheck" in after:
            require(len(after["answerSeal"]) == 64, "Missing verification signature")


def run(root, solved, ledger, checked):
    require(audit(root), "Incomplete recovery")
    with ledger.open(newline="") as f:
        records = list(csv.DictReader(f))
    require(score(evidence(root, solved), records), "Incomplete key review")
    cases = json.loads((root / "cases.json").read_text())["cases"]
    totals = Counter()
    reviews = {
        (r["page"], int(r["number"])): r for r in records if r["kind"] == "answer"
    }
    for doc in sorted({c["source_id"] for c in cases}):
        before = json.loads((solved / (doc + ".json")).read_text())["questions"]
        after = json.loads((checked / (doc + ".json")).read_text())["questions"]
        ids = [
            (c["id"], n)
            for c in cases
            if c["source_id"] == doc
            for n in c["question_numbers"]
        ]
        for key, original, result in zip(ids, before, after, strict=True):
            unchanged(original, result)
            review = reviews.pop(key)
            totals["items"] += 1
            totals["ready"] += result["verified"]
            if result["answerVerified"]:
                totals["checked"] += 1
                totals[result.get("answerCheck", "local")] += 1
                if review["verdict"] == "pass":
                    totals["confirmed"] += 1
                    continue
                totals["unsupported"] += 1
                require(
                    not result["verified"],
                    "Unsupported key allowed through assignment gate",
                )
            print(*key, review["verdict"], result["verification"] or "pending")
    require(not reviews and totals["items"] == 410, "Incomplete answer set")
    print(dict(totals))
    print(
        f"Confirmed independent verification: {totals['confirmed']}/410 ({totals['confirmed'] / 410:.3%})"
    )
    return above_target(totals["confirmed"], 410)


if __name__ == "__main__":
    sys.exit(0 if run(*map(Path, sys.argv[1:])) else 1)
