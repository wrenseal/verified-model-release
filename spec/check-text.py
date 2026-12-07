"""Checks the text of the spec for broken internal references.

  1. every section reference (§5.3) points to a heading of the spec;
  2. every decision reference (B21) points to a decision in DECISIONS.md;
  3. no RFC 2119 keyword is used in a non-normative section or paragraph;
  4. every relative link points to a file that exists;
  5. the version in the spec header matches spec/README.md;
  6. with --links: every external link answers, and its #fragment exists on the page.

Run:  python3 -I spec/check-text.py           (offline)
      python3 -I spec/check-text.py --links   (also fetches every external link once)
"""
import re
import sys
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SPEC = ROOT / "spec/verified-model-release.md"
TEXTS = [SPEC, ROOT / "spec/README.md", ROOT / "prototype/README.md", ROOT / "conformance/README.md"]
failures = 0


def check(ok: bool, what: str, details: list[str]) -> None:
    global failures
    print(f"  {'ok  ' if ok else 'FAIL'} {what}")
    for d in details[:25]:
        print(f"         {d}")
    if len(details) > 25:
        print(f"         ... and {len(details) - 25} more")
    failures += 0 if ok else 1


spec = SPEC.read_text(encoding="utf-8")
lines = spec.splitlines()

# 1. Section references. A § belongs to another document when it sits in the text of a link, when
#    the name of that document comes right before it ("C2PA 2.5 §14.12") or right after it
#    ("§4.1 of the consent draft"), or when it is in section 2, which lists other documents.
headings = set()
for line in lines:
    m = re.match(r"^#{2,4} (\d+(?:\.\d+)*)\.? ", line)
    if m:
        headings.add(m.group(1))
NAMES = r"(C2PA|CAWG|vc-jose-cose|claims aggregation|consent draft|Consent draft|Security Considerations|RFC|Directive|U\.S\.C\.?|VC Data Model|Bitstring Status List|identity assertion|identity|v0\.22)"
BEFORE = re.compile(NAMES + r"[\w .()-]{0,12}$", re.I)
AFTER = re.compile(r"^(\s*and §[\d.]+)?\s+of (the )?" + NAMES, re.I)
bad = []
section = None
for n, line in enumerate(lines, 1):
    h = re.match(r"^#{2,4} (\d+)", line)
    if h:
        section = h.group(1)
    if section == "2":
        continue
    for m in re.finditer(r"§\s?(\d+(?:\.\d+)*)", line):
        before = line[: m.start()]
        if before.count("[") > before.count("]") or BEFORE.search(before) or AFTER.search(line[m.end():]):
            continue
        if m.group(1) not in headings:
            bad.append(f"line {n}: §{m.group(1)}")
print("Section references")
check(not bad, f"every § reference points to a heading ({len(headings)} headings)", bad)

# 2. Decision references.
decisions = set(re.findall(r"^\| \*\*(B\d+)\*\* \|", (ROOT / "DECISIONS.md").read_text(encoding="utf-8"), re.M))
bad = []
for f in TEXTS:
    for n, line in enumerate(f.read_text(encoding="utf-8").splitlines(), 1):
        for m in re.finditer(r"\bB(\d{1,2})\b", line):
            if f"B{m.group(1)}" not in decisions:
                bad.append(f"{f.relative_to(ROOT)} line {n}: B{m.group(1)}")
print("\nDecision references")
check(not bad, f"every decision reference exists in DECISIONS.md ({len(decisions)} decisions)", bad)

# 3. RFC 2119 keywords in non-normative text. A section is non-normative when its first
#    paragraph says so; a paragraph when it opens with "*Rationale (non-normative):*" or
#    "*Non-normative:*". A keyword after "a", "an" or "the" is mentioned, not used.
KEYWORD = re.compile(r"(?<![\w-])(MUST NOT|MUST|SHALL NOT|SHALL|SHOULD NOT|SHOULD|MAY|REQUIRED|RECOMMENDED|OPTIONAL)(?![\w-])")
bad = []
level_off = None  # heading level of the non-normative section we are in
para_off = False
for n, line in enumerate(lines, 1):
    h = re.match(r"^(#{2,4}) ", line)
    if h:
        level = len(h.group(1))
        if level_off is not None and level <= level_off:
            level_off = None
        current_level = level
        continue
    if line.strip() == "*This section is non-normative.*":
        level_off = current_level
        continue
    if line.strip() == "" or re.match(r"^\s*(\d+\.|-) ", line):
        para_off = False
    if line.strip() == "":
        continue
    if re.match(r"^\s*(\*Rationale \(non-normative\):\*|\*Non-normative:\*)", line):
        para_off = True
    if level_off is not None or para_off:
        for m in KEYWORD.finditer(line):
            if re.search(r"\b(a|an|the)\s+$", line[: m.start()]):
                continue
            bad.append(f"line {n}: {m.group(1)} ... {line[max(0, m.start() - 50): m.end() + 30].strip()}")
print("\nRFC 2119 keywords")
check(not bad, "no keyword is used in non-normative text", bad)

# 4. Relative links.
LINK = re.compile(r"\[[^\]]*\]\(([^)\s]+)\)")
bad = []
external = {}
for f in TEXTS:
    for n, line in enumerate(f.read_text(encoding="utf-8").splitlines(), 1):
        for m in LINK.finditer(line):
            url = m.group(1)
            if url.startswith(("http://", "https://")):
                external.setdefault(url, f"{f.relative_to(ROOT)} line {n}")
            elif not url.startswith(("#", "mailto:")):
                target = (f.parent / url.split("#")[0]).resolve()
                if not target.exists():
                    bad.append(f"{f.relative_to(ROOT)} line {n}: {url}")
print("\nLinks")
check(not bad, "every relative link points to an existing file", bad)

# 5. Version.
v_spec = re.search(r"^\*\*Version:\*\* (\d+\.\d+)", spec, re.M)
v_readme = re.search(r"Working draft v(\d+\.\d+)", (ROOT / "spec/README.md").read_text(encoding="utf-8"))
print("\nVersion")
check(bool(v_spec and v_readme and v_spec.group(1) == v_readme.group(1)),
      f"spec header and spec/README.md agree (v{v_spec.group(1) if v_spec else '?'})",
      [] if v_spec and v_readme and v_spec.group(1) == v_readme.group(1) else [f"README: v{v_readme.group(1) if v_readme else '?'}"])

# 6. External links (optional, network).
if "--links" in sys.argv:
    pages: dict[str, tuple[int, str]] = {}
    bad = []
    unverified = []
    for url, where in sorted(external.items()):
        page, _, frag = url.partition("#")
        if page not in pages:
            req = urllib.request.Request(page, headers={"User-Agent": "spec-link-check"})
            try:
                with urllib.request.urlopen(req, timeout=30) as r:
                    pages[page] = (r.status, r.read(4_000_000).decode("utf-8", "replace"))
            except urllib.error.HTTPError as e:
                pages[page] = (e.code, "")
            except Exception as e:  # noqa: BLE001 - report any network error
                pages[page] = (0, str(e))
        status, body = pages[page]
        if status == 202:  # accepted but not served: the site's protection against automated requests
            unverified.append(f"{where}: {url}")
        elif status != 200:
            bad.append(f"{where}: {url} -> {status or body[:60]}")
        elif frag and not re.search(rf"""(id|name)=["']{re.escape(frag)}["']""", body):
            bad.append(f"{where}: {url} -> no #{frag} on the page")
    print("\nExternal links")
    check(not bad, f"every external link answers, with its fragment ({len(external)} links, {len(pages)} pages)", bad)
    if unverified:
        print("         not verifiable automatically (HTTP 202), check by hand:")
        for u in unverified:
            print(f"           {u}")
else:
    print(f"\n  (external links not checked; run with --links: {len(external)} links)")

print(f"\n{'All checks passed.' if failures == 0 else f'{failures} check(s) failed.'}")
sys.exit(1 if failures else 0)
