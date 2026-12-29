"""Reconcile a pinned local reader with a private Assessment Studio asset tree.

See docs/studio-bookshelf.md. No download, working-tree fallback, in-place
refresh, authoring, approval or publishing. The default is a dry run.
"""
import argparse
from collections import Counter
from functools import lru_cache
from hashlib import sha256
from importlib.metadata import version
import json
import os
from pathlib import Path, PurePosixPath
import posixpath
import re
import shutil
import subprocess
import sys
from urllib.parse import parse_qsl, unquote, urlsplit

from bs4 import BeautifulSoup
from PIL import Image
from playwright.sync_api import Error as BrowserError

from studio_shelf_svg import (
    Renderer, Skip, SENSITIVE_TEXT, clean, context, hide_styled_content, illustration,
    utf16_length,
)


def encode(value):
    return json.dumps(value, ensure_ascii=False, allow_nan=False, separators=(",", ":")).encode()


def decode(data):
    def unique(pairs):
        result = dict(pairs)
        if len(result) != len(pairs):
            raise ValueError("duplicate JSON property")
        return result

    def invalid(_):
        raise ValueError("non-finite JSON number")

    return json.loads(data, object_pairs_hook=unique, parse_constant=invalid)


def digest(data):
    return sha256(data).hexdigest()


# A leading // denotes a network path. Inside a sentence require a host
# separator or path, since programming labels also use // for division.
DESCRIPTION_LINK = re.compile(
    r"\b(?:https?|ftp|file|javascript|data|mailto|tel):|\bwww\.|^\s*//\S|"
    r"(?<![\w/])//(?:\[[\da-f:]+\]|[\w-]+(?:[.:]\w|[/@?#]))", re.I,
)


def read_descriptions(path, revision):
    """Private corrections to picker defaults, never new images or saved draft edits."""
    if path is None:
        return {}, None
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 2_000_000:
        raise ValueError("invalid description file")
    raw = path.read_bytes()
    data = decode(raw)
    if (not isinstance(data, dict) or set(data) != {"revision", "descriptions"}
            or data["revision"] != revision or not isinstance(data["descriptions"], dict)
            or not data["descriptions"]):
        raise ValueError("expected descriptions pinned to the selected reader revision")
    for key, value in data["descriptions"].items():
        if (not SHELF.fullmatch(key) or not isinstance(value, str) or not clean(value)
                or utf16_length(value) > 500 or SENSITIVE_TEXT.search(value)
                or SENSITIVE_TEXT.search(clean(value)) or re.search(r"[<>]", value)
                or DESCRIPTION_LINK.search(value)):
            raise ValueError("invalid private description")
    return data["descriptions"], digest(raw)


INDEX = re.compile(r"docs/shelf/([a-z0-9]+(?:-[a-z0-9]+)*)/index\.html")
SHELF = re.compile(r"shelf-[a-f0-9]{20}")
NUMBER = re.compile(r"(?:[0-9]+|[A-Z])\.[0-9]+")
# Keep existing course labels stable for previously saved library mappings.
COURSES = {"chem-11": "CHEM 11", "introduction-to-environmental-horticulture":
           "Introduction to Environmental Horticulture"}
# Course titles legitimately include words like "private", "solutions" or
# "student". Match auxiliary directories and file suffixes, not topic words.
PRIVATE_PATH = re.compile(
    r"(?:^|/)(?:drafts?|preview|staging|private|teachers?|instructors?|students?|"
    r"keys?|solutions?|answers?|practice|tutor|teach|notes|admin)(?:/|[._-]|$)"
    r"|[._-](?:answer[-_]?key|solutions?|answers?|keys?|teacher|draft|preview|private|notes)"
    r"(?:[-_.](?:v|rev)?[0-9]+)*(?:\.html)?$", re.I,
)


class Reader:
    """Read only regular Git blobs from the selected commit. Never open a linked path."""

    def __init__(self, repo, revision):
        if not re.fullmatch(r"(?:[0-9a-f]{40}|[0-9a-f]{64})", revision):
            raise ValueError("supply a full local commit hash")
        self.repo = repo.resolve(strict=True)
        self.revision = revision
        size = {b"sha1": 40, b"sha256": 64}.get(self.git("rev-parse", "--show-object-format").strip())
        if (len(revision) != size
                or self.git("rev-parse", "--verify", revision + "^{commit}").strip() != revision.encode()):
            raise ValueError("revision must be the commit ID in this repository's object format")
        self.blobs = {}
        for record in self.git("ls-tree", "-rzl", revision, "--", "docs").split(b"\0"):
            if not record:
                continue
            fields, name = record.split(b"\t", 1)
            if not name.endswith((b".html", b".css")):
                continue
            mode, kind, oid, size = fields.split()
            if kind == b"blob" and mode in (b"100644", b"100755"):
                self.blobs[os.fsdecode(name)] = (oid.decode("ascii"), int(size))
        self.indexes = sorted(name for name in self.blobs if INDEX.fullmatch(name))
        if not self.indexes:
            raise ValueError("commit contains no shelf indexes")

    def git(self, *args):
        env = {k: v for k, v in os.environ.items() if not k.startswith("GIT_")}
        env.update(GIT_ALLOW_PROTOCOL="", GIT_TERMINAL_PROMPT="0", GIT_OPTIONAL_LOCKS="0")
        return subprocess.run(["git", "--no-lazy-fetch", "--no-replace-objects", "-C",
                               str(self.repo), *args], check=True, capture_output=True,
                              env=env, timeout=30).stdout

    def read(self, path):
        oid, size = self.blobs[path]
        if size > 4_000_000:
            raise ValueError("reader blob exceeds 4 MB")
        return self.git("cat-file", "blob", oid).decode("utf-8-sig")

    def resolve(self, slug, link):
        if not isinstance(link, str) or not link:
            raise Skip("no-read-link")
        if (len(link) > 1024 or re.search(r"[\x00-\x20\\\x7f]", link)
                or link.startswith("//") or re.search("%(?:2f|5c|2e)", link, re.I)):
            raise Skip("unsafe-link")
        try:
            url = urlsplit(link)
            path = unquote(url.path, errors="strict")
        except ValueError:
            raise Skip("unsafe-link") from None
        if url.scheme or url.netloc or not re.fullmatch(r"[A-Za-z0-9._ /-]+", path):
            raise Skip("unsafe-link")
        # The two '..' segments in the normal reader link climb from the
        # shelf index to docs/. Only that exact prefix or a site root is valid.
        if path.startswith("../../"):
            path = path[6:]
        elif path.startswith("/"):
            path = path[1:]
        else:
            raise Skip("unsafe-link")
        if not path.startswith(slug + "/") or any(
                not part or part.startswith(".") or part != part.strip() for part in path.split("/")):
            raise Skip("unsafe-link")
        if (PRIVATE_PATH.search(path[len(slug) + 1:]) or
                any(k.lower() not in {"v", "version"} for k, v in parse_qsl(url.query, keep_blank_values=True))):
            raise Skip("restricted-path")
        full = "docs/" + path
        if not full.endswith(".html"):
            full += ".html"
        if full not in self.blobs:
            raise Skip("missing-or-nonregular")
        return full

    @lru_cache(maxsize=64)
    def stylesheet(self, path):
        return self.read(path)

    def styles(self, soup, path):
        for link in soup.select('link[rel~="stylesheet"]'):
            if link.find_parent(["template", "noscript"]):
                continue
            href = link.get("href", "").split("?")[0]
            if not re.fullmatch(r"[a-zA-Z0-9._/-]+\.css", href) or href.startswith("//"):
                raise Skip("unsupported-stylesheet")
            folder = "docs" if href.startswith("/") else posixpath.dirname(path)
            css = posixpath.normpath(posixpath.join(folder, href.lstrip("/")))
            if not css.startswith("docs/") or css not in self.blobs:
                raise Skip("missing-stylesheet")
            yield self.stylesheet(css)
        for tag in soup.find_all("style"):
            if tag.find_parent(["svg", "template", "noscript"]):
                continue
            yield tag.get_text()

    def units(self, index):
        # Parse the single JSON literal, never execute inline reader JS.
        soup = BeautifulSoup(self.read(index), "html.parser")
        blocks = []
        for script in soup.find_all("script", src=False):
            if (script.has_attr("nomodule") or script.find_parent(["template", "noscript"])
                    or script.get("type", "") not in {"", "text/javascript", "application/javascript", "module"}):
                continue
            text = script.string or ""
            if not re.search(r"(?m)^\s*const\s+UNITS\s*=", text):
                continue
            # Allow only the reader's strict-mode preamble and single-line
            # comments before the literal. Never accept a commented-out index.
            match = re.match(r"""\s*(?:['"]use strict['"]\s*;\s*)?(?://[^\n]*\n\s*)*"""
                             r"const\s+UNITS\s*=\s*(\[.*?\])\s*;[ \t]*$", text, re.M)
            if not match or len(re.findall(r"(?m)^\s*const\s+UNITS\s*=", text)) != 1:
                raise ValueError("ambiguous or unsupported UNITS declaration")
            blocks.append(match[1])
        if len(blocks) != 1:
            raise ValueError("expected one JSON UNITS array per shelf")
        units = decode(blocks[0])
        if not isinstance(units, list) or not units:
            raise ValueError("empty or invalid shelf")
        for unit in units:
            if not (isinstance(unit, list) and len(unit) >= 3 and isinstance(unit[2], list)
                    and type(unit[0]) in (str, int) and isinstance(unit[1], str)):
                raise ValueError("invalid chapter row")
            chapter, name, entries, *_ = unit
            for entry in entries:
                if not isinstance(entry, dict):
                    raise ValueError("invalid section row")
                yield str(chapter), name, entry


def objectives(soup, row):
    found = []
    skipped = Counter()
    for li in soup.select(".learning-objectives li"):
        # Never let a hidden child, script, form value or model answer become
        # part of a visible item's text. Keep punctuation next to inline code.
        if context(li) or any(context(child) or child.name not in {
                "b", "i", "em", "strong", "sup", "sub", "span", "code", "br", "small",
            } for child in li.find_all(True)):
            skipped["restricted-objective"] += 1
            continue
        for br in li.find_all("br"):
            br.replace_with(" ")
        value = clean(li.get_text())
        if (not value or utf16_length(value) > 500 or SENSITIVE_TEXT.search(value)
                or SENSITIVE_TEXT.search(clean(li.get_text(" ")))):
            skipped["invalid-objective"] += 1
        elif value in found:
            skipped["duplicate-objective"] += 1
        else:
            found.append(value)
    row["objectives"] = len(found)
    row["objective_skips"] = dict(skipped)
    return found


def kind(number, path):
    if not number:
        if path.endswith("/attribution.html"):
            return "attribution"
        if path.endswith("_assembled.html"):
            return "assembled"
        return "reference"
    if number[0].isalpha():
        return "appendix"
    if path.lower().endswith("_chapter_review.html"):
        return "review"
    return "section"


def check_png(path):
    with Image.open(path, formats=["PNG"]) as image:
        if image.width * image.height > 16_000_000:
            raise ValueError("base image exceeds Studio limits")
        image.verify()
    with Image.open(path, formats=["PNG"]) as image:
        image.load()


def base_files(base):
    """Validate the complete Studio tree, including previously archived pairs."""
    files = {}
    for path in sorted(base.rglob("*")):
        name = path.relative_to(base).as_posix()
        if path.is_symlink():
            raise ValueError("symlink in base")
        if name == "sources" and path.is_dir():
            continue
        if not path.is_file() or not re.fullmatch(
                r"(?:catalog\.json|vershion\.lock\.json|[a-z0-9-]{1,90}\.png|"
                r"sources/[a-z0-9-]{1,90}\.json)", name):
            raise ValueError("unexpected file in Studio base")
        if name.endswith(".png"):
            check_png(path)
        files[name] = path
    if "catalog.json" not in files:
        raise ValueError("missing base catalog")
    catalog = decode(files["catalog.json"].read_bytes())
    if not (isinstance(catalog, dict) and isinstance(catalog.get("figures"), dict)
            and isinstance(catalog.get("sections"), list)):
        raise ValueError("invalid base catalog")
    for key, row in catalog["figures"].items():
        if not re.fullmatch("[a-z0-9-]{1,90}", key) or not isinstance(row, list) or len(row) < 4:
            raise ValueError("invalid figure in base")
        if not key.startswith("native-") and key + ".png" not in files:
            raise ValueError("missing base PNG: " + key)
    # Newer installations keep original filenames for saved placements and
    # map picker choices to immutable images. Verify both sides of that map.
    images = catalog.get("figureImages", {})
    if not isinstance(images, dict):
        raise ValueError("invalid figure image map")
    for key, name in images.items():
        if (key not in catalog["figures"] or key.startswith(("shelf-", "native-"))
                or not isinstance(name, str) or not re.fullmatch(r"vs-[a-f0-9]{64}", name)
                or name + ".png" not in files or digest(files[name + ".png"].read_bytes()) != name[3:]):
            raise ValueError("invalid immutable figure image")
    for name in files:
        key = PurePosixPath(name).stem
        if key.startswith("shelf-") and (not SHELF.fullmatch(key) or key + ".png" not in files
                                        or f"sources/{key}.json" not in files):
            raise ValueError("incomplete legacy artwork pair")
        if name.startswith("sources/shelf-") and not isinstance(decode(files[name].read_bytes()), str):
            raise ValueError("invalid legacy illustration")
    return files, catalog


class Catalog:
    def __init__(self, base, reader, renderer):
        self.base = base
        self.files, self.catalog = base_files(base)
        self.reader = reader
        self.renderer = renderer
        self.base_hashes = {k: digest(v.read_bytes()) for k, v in self.files.items()}
        self.history = {Path(k).stem for k in self.files if k.startswith("sources/shelf-")}
        self.rows = []
        self.controls = {}
        self.sections = []
        self.figures = {key: value for key, value in self.catalog["figures"].items()
                        if not SHELF.fullmatch(key)}

    def add(self, svg, course, section):
        art = illustration(svg)
        if art.key not in self.controls:
            source = f"sources/{art.key}.json"
            existing = decode(self.files[source].read_bytes()) if source in self.files else None
            xml, png, counts = self.renderer.render(art, existing)
            if png is not None:
                self.files[source] = encode(xml)
                self.files[art.key + ".png"] = png
            self.controls[art.key] = {**counts, "alt": art.label_source, "motion": art.motion}
            self.figures[art.key] = [art.label, course, section, {}]
        return art.key

    def page(self, row, title, chapter, course, path):
        section = row["number"] + " " + title
        soup = BeautifulSoup(self.reader.read(path), "html.parser")
        hide_styled_content(soup, self.reader.styles(soup, path))
        goals = objectives(soup, row)
        artwork = []
        skipped = Counter()
        row["images"] = len(soup.find_all("img"))
        row["illustrations"] = []
        top_level = (node for node in soup.find_all("svg") if node.find_parent("svg") is None)
        for position, svg in enumerate(top_level, start=1):
            if svg.get("role") != "img":
                skipped["not-illustration"] += 1
                continue
            record = {"position": position}
            row["illustrations"].append(record)
            try:
                failure = context(svg)
                if failure:
                    raise Skip(failure)
                key = self.add(svg, course, section)
                record["id"] = key
                if key in artwork:
                    raise Skip("duplicate-svg")
            except Skip as error:
                record["status"] = str(error)
                skipped[str(error)] += 1
                continue
            record["status"] = "indexed"
            artwork.append(key)
        row["svg_skips"] = dict(skipped)
        row["figures"] = artwork
        if not goals and not artwork:
            # The old picker fabricates an "apply ..." objective for empty
            # sections. Keep these in the coverage report only.
            raise Skip("no-objective-or-illustration")
        self.sections.append([course, chapter, section, goals, artwork])

    def scan(self):
        for index in self.reader.indexes:
            slug = INDEX.fullmatch(index)[1]
            course = COURSES.get(slug, slug.replace("-", " ").title())
            seen = {}
            paths = set()
            for pos, (ch, name, entry) in enumerate(self.reader.units(index), start=1):
                row = {"course": slug, "position": pos}
                self.rows.append(row)
                try:
                    number = entry.get("num", "")
                    if not isinstance(number, str) or number and not NUMBER.fullmatch(number):
                        raise Skip("invalid-number")
                    row["number"] = number
                    if entry.get("built", True) is not True or any(entry.get(k) for k in
                            ("draft", "preview", "private", "hidden", "teacherOnly")):
                        raise Skip("not-built-or-private")
                    path = self.reader.resolve(slug, entry.get("read"))
                    row.update(path=path, blob=self.reader.blobs[path][0], kind=kind(number, path))
                    if not number:
                        raise Skip("reference-only")
                    if not re.fullmatch(re.escape(number) + r"(?:_[^/]+)?\.html", PurePosixPath(path).name):
                        raise Skip("inconsistent-page")
                    if (not ch and number[0].isdigit()) or (ch and ch != number.split(".")[0]):
                        raise Skip("inconsistent-chapter")
                    title = entry.get("title")
                    if not all(isinstance(v, str) and clean(v) and not SENSITIVE_TEXT.search(v)
                               for v in (name, title)):
                        raise Skip("invalid-title")
                    chapter = clean(f"{ch} · {name}" if ch else name)
                    if len(chapter) > 160 or len(number) + len(title) + 1 > 160:
                        raise Skip("oversize-title")
                    if path in paths:
                        raise Skip("duplicate-link")
                    if number in seen:
                        raise ValueError("conflicting section numbers in " + slug)
                    self.page(row, clean(title), chapter, course, path)
                    paths.add(path)
                    seen[number] = path
                    row["status"] = "indexed"
                except Skip as error:
                    row["status"] = str(error)
        if not self.sections:
            raise ValueError("nothing eligible to index")

    def stage(self, descriptions, description_digest):
        old = set(self.catalog["figures"]) & self.history
        current = set(self.controls)
        if descriptions.keys() - current:
            raise ValueError("private description refers to an unavailable illustration")
        for key, value in descriptions.items():
            self.figures[key][0] = value
            self.controls[key]["original_alt"] = self.controls[key]["alt"]
            self.controls[key]["alt"] = "private-description"
        courses = {}
        for slug in sorted({r["course"] for r in self.rows}):
            rows = [r for r in self.rows if r["course"] == slug]
            visuals = {key for row in rows for key in row.get("figures", [])}
            courses[slug] = {
                "rows": len(rows),
                "readable": sum("blob" in r for r in rows),
                "kinds": dict(Counter(r["kind"] for r in rows if "kind" in r)),
                "status": dict(Counter(r["status"] for r in rows)),
                "objectives": sum(r.get("objectives", 0) for r in rows),
                "illustrations": len(visuals),
                "images": sum(r.get("images", 0) for r in rows),
                "svg_skips": dict(sum((Counter(r.get("svg_skips", {})) for r in rows), Counter())),
            }
        report = {
            "format": 1, "revision": self.reader.revision, "courses": courses, "pages": self.rows,
            "controls": self.controls, "added": sorted(current - self.history),
            "reused": sorted(current & self.history), "retired": sorted(old - current),
            "history_only": sorted(self.history - current),
        }
        self.catalog.update(sections=self.sections, figures=self.figures)
        self.files["catalog.json"] = encode(self.catalog)
        files = {"studio/" + k: v for k, v in self.files.items()}
        files["report.json"] = encode(report)
        manifest = {
            "format": 1, "revision": self.reader.revision,
            "inputs": {"base": digest(encode(self.base_hashes)),
                       "indexes": {p: self.reader.blobs[p][0] for p in self.reader.indexes}},
            "renderer": {"chromium": self.renderer.browser.version,
                         **{k: version(k) for k in ("beautifulsoup4", "playwright", "tinycss2")}},
            "sha256": {name: digest(value) if isinstance(value, bytes)
                       else self.base_hashes[value.relative_to(self.base).as_posix()]
                       for name, value in sorted(files.items())},
        }
        if description_digest is not None:
            manifest["inputs"]["descriptions"] = description_digest
        files["manifest.json"] = encode(manifest)
        return files, report, manifest


def safe_destination(output, base, repo):
    if output.is_symlink():
        raise ValueError("refusing symlink destination")
    dest = output.resolve()
    if not dest.parent.is_dir():
        raise ValueError("create a private parent directory outside Git first")
    if any(dest.is_relative_to(path) or path.is_relative_to(dest) for path in (base, repo)):
        raise ValueError("output must be separate from both inputs")
    for parent in (dest, *dest.parents):
        if ((parent / ".git").exists() or parent.name == ".git"
                or (parent / "HEAD").is_file() and (parent / "objects").is_dir()):
            raise ValueError("output must be outside Git")
    return dest


def differences(dest, hashes):
    actual = set()
    if dest.is_dir():
        for path in dest.rglob("*"):
            name = path.relative_to(dest).as_posix()
            if not path.is_symlink() and path.is_dir() and name in {"studio", "studio/sources"}:
                continue
            actual.add(name)
    changed = []
    for name in sorted(set(hashes) & actual):
        path = dest / name
        if (path.is_symlink() or not path.is_file()
                or digest(path.read_bytes()) != hashes[name]):
            changed.append(name)
    return sorted(set(hashes) - actual), changed, sorted(actual - set(hashes))


def write(dest, files, hashes):
    # New private target only. Never replace an old run, hardlink to the app
    # or chmod an input. Write the manifest last and verify the finished tree.
    dest.mkdir(mode=0o700)
    try:
        for name, value in files.items():
            path = dest / name
            path.parent.mkdir(parents=True, exist_ok=True)
            if isinstance(value, bytes):
                path.write_bytes(value)
            else:
                shutil.copyfile(value, path)
        if any(differences(dest, hashes)):
            raise ValueError("stage verification failed, check for input changes")
    except BaseException:
        shutil.rmtree(dest)
        raise


def run(args):
    base = args.base.resolve(strict=True)
    dest = safe_destination(args.output, base, args.bookshelf.resolve())
    if args.write and dest.exists():
        raise ValueError("destination exists, choose a fresh private stage")
    if args.descriptions:
        source = safe_destination(args.descriptions, base, args.bookshelf.resolve())
        if source.is_relative_to(dest):
            raise ValueError("keep private description input outside the output")
    descriptions, description_digest = read_descriptions(args.descriptions, args.revision)
    reader = Reader(args.bookshelf, args.revision)
    with Renderer() as renderer:
        build = Catalog(base, reader, renderer)
        build.scan()
        files, report, manifest = build.stage(descriptions, description_digest)
    hashes = {**manifest["sha256"], "manifest.json": digest(files["manifest.json"])}
    mode = "check" if args.check else "write" if args.write else "dry run"
    print(f"{mode} {args.revision[:12]} | {len(report['courses'])} shelves | "
          f"{len(build.sections)}/{len(build.rows)} indexed | "
          f"{sum(c['objectives'] for c in report['courses'].values())} objectives | "
          f"{len(build.controls)} illustrations "
          f"({len(report['added'])} new, {len(report['reused'])} reused) | "
          f"{len(report['history_only'])} history only")
    for slug, course in report["courses"].items():
        print(f"  {slug}: {course['status'].get('indexed', 0)}/{course['rows']} indexed, "
              f"{course['objectives']} objectives, {course['illustrations']} illustrations")
    if args.write:
        write(dest, files, hashes)
        print(f"verified {len(files)} files in new private stage")
    elif args.check:
        missing, changed, extra = differences(dest, hashes)
        if missing or changed or extra:
            print(f"drift: {len(missing)} missing, {len(changed)} changed, {len(extra)} unexpected")
            # Don't echo arbitrary extra filenames from the supplied target.
            for name in (missing + changed)[:5]:
                print("  " + name)
            return 1
        print(f"clean: {len(files)} verified files")
    return 0


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--bookshelf", type=Path, required=True, help="local Git repository")
    parser.add_argument("--revision", required=True, help="full commit hash")
    parser.add_argument("--base", type=Path, required=True, help="complete input img/studio directory")
    parser.add_argument("--output", type=Path, required=True, help="private stage outside Git")
    parser.add_argument("--descriptions", type=Path, help="optional private description JSON for this commit")
    action = parser.add_mutually_exclusive_group()
    action.add_argument("--dry-run", action="store_true", help="report without writing (default)")
    action.add_argument("--write", action="store_true", help="create a new verified private stage")
    action.add_argument("--check", action="store_true", help="compare a stage without writing")
    args = parser.parse_args()
    try:
        return run(args)
    except BrowserError:
        print("error: offline Chromium render failed, check Playwright or STUDIO_CHROMIUM", file=sys.stderr)
    except (subprocess.SubprocessError, OSError):
        print("error: unavailable local Git commit, file or image", file=sys.stderr)
    except (ValueError, RecursionError) as error:
        # Only explicit, controlled validation reasons. Do not print input data,
        # rendering errors, file contents or the original subprocess output.
        reason = str(error) if type(error) is ValueError else "invalid reader or catalog data"
        print("error: " + reason, file=sys.stderr)
    return 2


if __name__ == "__main__":
    sys.exit(main())
