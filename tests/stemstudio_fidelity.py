"""Create or score a private answer and figure review ledger.

python3 tests/stemstudio_fidelity.py BENCHMARK SOLVED_DIRECTORY LEDGER.csv [--score]
Each document in SOLVED_DIRECTORY is a native teacher draft named SOURCE_ID.json.
Only a documented pass for the same content and source earns credit. Review
keys outside the student application. Do not commit the private ledger.
"""

import csv
import json
import sys
from collections import Counter
from hashlib import sha256
from pathlib import Path

from stemstudio_first_pass import above_target, audit, require

FIELDS = [
    "kind",
    "page",
    "number",
    "source_hash",
    "candidate_hash",
    "answer",
    "verdict",
    "basis",
]


def fingerprint(obj):
    return sha256(
        json.dumps(obj, sort_keys=True, ensure_ascii=False).encode()
    ).hexdigest()


def key_text(item):
    field = {"number": "number", "numfunc": "expression", "chemeqn": "equation"}.get(
        item["type"], "referenceKey"
    )
    value = item.get(field)
    if value is None or not str(value).strip():
        return ""
    return str(value).strip()


def evidence(root, solved):
    cases = json.loads((root / "cases.json").read_text())["cases"]
    report = json.loads((root / "live/report.json").read_text())
    offsets = Counter()
    for case, row in zip(cases, report["cases"], strict=True):
        doc = case["source_id"]
        store = root / "live/documents" / doc / "store"
        path = solved / (doc + ".json")
        draft = json.loads(path.read_text())["questions"] if path.exists() else []
        found = {}
        if row["status"] == "completed":
            pages = json.loads((store / "trace.json").read_text())["pages"]
            page = pages[row["page_index"]]
            for number, item in zip(
                row["question_numbers"], page["items"], strict=True
            ):
                index = item.get("question_index")
                if index is None or number is None:
                    continue
                require(number not in found, "Ambiguous question number")
                position = offsets[doc] + index
                native = draft[position] if position < len(draft) else {}
                if native:
                    require(native["sourcePage"] == page["page"], "Page order changed")
                    require(
                        native["title"].endswith(
                            " · " + str(item.get("label") or number)
                        ),
                        "Printed label changed",
                    )
                found[number] = (page["questions"][index], native)
            offsets[doc] += len(page["questions"])
        for number in case["question_numbers"]:
            question, native = found.get(number, ({}, {}))
            base = {
                "page": case["id"],
                "number": str(number),
                "source_hash": case["sha256"],
            }
            answer = key_text(native) if native else ""
            yield dict(
                base,
                kind="answer",
                answer=answer,
                candidate_hash=fingerprint([question, native]) if answer else "",
            )
            if number in case["required_figure_numbers"]:
                figure = question.get("figure")
                image = question.get("image") or {}
                media = store / image.get("file", "")
                diagram = native.get("diagram") or {}
                digest = ""
                if figure and media.is_file() and number not in row["figure_missing"]:
                    require(
                        media.resolve().is_relative_to((store / "media").resolve()),
                        "Unexpected figure path",
                    )
                    require(
                        sha256(media.read_bytes()).hexdigest() == media.stem,
                        "Media changed",
                    )
                    require(
                        diagram.get("source") == figure["id"]
                        and diagram.get("params") == figure["params"],
                        "Draft figure changed",
                    )
                    digest = fingerprint([image, figure, diagram])
                yield dict(base, kind="figure", answer="", candidate_hash=digest)


def score(expected, recorded):
    total = Counter()
    passed = Counter()
    for current, review in zip(expected, recorded, strict=True):
        require(
            all(current[k] == review[k] for k in current), "Review evidence changed"
        )
        kind = current["kind"]
        total[kind] += 1
        if review["verdict"] == "pass":
            require(
                bool(current["candidate_hash"] and review["basis"].strip()),
                "Pass lacks evidence",
            )
            passed[kind] += 1
        else:
            print(
                kind,
                current["page"],
                current["number"],
                review["verdict"] or "unreviewed",
            )
    require(total == {"answer": 410, "figure": 120}, "Unexpected denominators")
    for kind, n in total.items():
        print(f"{kind}: {passed[kind]}/{n} ({passed[kind] / n:.3%})")
    return all(above_target(passed[k], n) for k, n in total.items())


if __name__ == "__main__":
    root, solved, ledger = map(Path, sys.argv[1:4])
    require(audit(root), "Incomplete recovery")
    rows = list(evidence(root, solved))
    if sys.argv[4:] == ["--score"]:
        with ledger.open(newline="") as f:
            sys.exit(0 if score(rows, csv.DictReader(f)) else 1)
    with ledger.open("x", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=FIELDS)
        writer.writeheader()
        writer.writerows(rows)
