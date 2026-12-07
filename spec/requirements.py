"""Extracts the normative statements of the spec: every sentence or table row with an RFC 2119 key word.

Each statement gets an ID from its section and its position there (R-9.1-03), and a short hash of its
text, so that a changed statement is noticed. Used by check-traceability.py.

Run: .venv/bin/python -I spec/requirements.py          # list the statements
"""

import hashlib
import re
import sys
from pathlib import Path

SPEC = Path(__file__).parent / "verified-model-release.md"
KEYWORD = re.compile(r"\b(SHALL NOT|SHALL|SHOULD NOT|SHOULD|MAY|MUST NOT|MUST|REQUIRED|RECOMMENDED|OPTIONAL)\b")
HEADING = re.compile(r"^(#{2,4}) (\d+(?:\.\d+)*)\.? ")
# Sentence ends: a full stop, question or exclamation mark, then a space and a capital, a backtick or a quote.
SENTENCE_END = re.compile(r"(?<=[.!?])\s+(?=[A-Z`*\"(\[])")


def strength(text: str) -> str:
    found = KEYWORD.findall(text)
    for k in ("SHALL NOT", "MUST NOT", "SHALL", "MUST", "REQUIRED", "SHOULD NOT", "SHOULD", "RECOMMENDED", "MAY", "OPTIONAL"):
        if k in found:
            return {"MUST NOT": "SHALL NOT", "MUST": "SHALL", "REQUIRED": "SHALL", "RECOMMENDED": "SHOULD", "OPTIONAL": "MAY"}.get(k, k)
    return ""


def units(lines: list[str]):
    """Yields (section, text) for each paragraph, list item and table row, skipping non-normative text."""
    section = "0"
    buf: list[str] = []
    skip = False  # inside a non-normative paragraph, or a code block

    def flush():
        nonlocal buf
        text = " ".join(s.strip() for s in buf).strip()
        buf = []
        return text

    in_code = False
    for line in lines:
        if line.startswith("```"):
            in_code = not in_code
            if buf:
                yield section, flush()
            continue
        if in_code:
            continue
        m = HEADING.match(line)
        if m:
            if buf:
                yield section, flush()
            section = m.group(2)
            continue
        stripped = line.strip()
        starts_item = bool(re.match(r"^(\s*)([-*]|\d+\.)\s", line)) or stripped.startswith("|") or stripped.startswith(">")
        if not stripped or starts_item:
            if buf:
                yield section, flush()
            if stripped:
                buf.append(stripped)
            continue
        buf.append(stripped)
    if buf:
        yield section, flush()


def non_normative(text: str) -> bool:
    t = text.lstrip("> -*0123456789.|")
    return bool(re.match(r"^\*?(Rationale|Non-normative|Informative|Example|Fit with)", t, re.I)) or "(non-normative)" in t[:60]


def statements() -> list[dict]:
    lines = SPEC.read_text(encoding="utf-8").splitlines()
    out: list[dict] = []
    counter: dict[str, int] = {}
    normative = True
    for section, text in units(lines):
        if section in ("0", "1") and text.startswith(">"):
            pass
        # A paragraph that starts as non-normative stays so until the next heading or paragraph.
        if non_normative(text):
            continue
        if section.split(".")[0] in ("2", "3", "12"):
            continue  # references, terms and open issues state no requirements
        if text.startswith("|"):
            pieces = [text] if KEYWORD.search(text) else []
        else:
            pieces = [p for p in SENTENCE_END.split(text) if KEYWORD.search(p)]
        for p in pieces:
            p = re.sub(r"\s+", " ", p).strip()
            counter[section] = counter.get(section, 0) + 1
            out.append({
                "id": f"R-{section}-{counter[section]:02d}",
                "section": section,
                "strength": strength(p),
                "hash": hashlib.sha256(p.encode()).hexdigest()[:8],
                "text": p,
            })
    return out


if __name__ == "__main__":
    s = statements()
    for r in s:
        print(f"{r['id']:12} {r['strength']:10} {r['hash']}  {r['text'][:150]}")
    print(f"{len(s)} statements", file=sys.stderr)
