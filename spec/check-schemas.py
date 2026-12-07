"""Checks the machine-readable parts of the spec against each other and against the prototype.

  1. schema/credential.schema.json is a valid JSON Schema 2020-12 document;
  2. examples/credential.json and the credentials the prototype issues pass it;
  3. broken credentials fail it (the schema has teeth);
  4. schema/assertion.cddl compiles, and the assertion data the prototype writes passes it;
  5. examples/consent-reference.json has the same shape as the prototype's references;
  6. the JSON-LD context expands every term of the example and the prototype credentials;
  7. the credentials in the conformance vectors (conformance/validator) agree with the schema:
     every credential passes it, except in the malformed-* vectors, where it fails it unless the
     fault is one the schema cannot see (COSE header, padding, the two extra checks of 9.1 step 1).

Setup (once):  python3 -m venv .venv && .venv/bin/pip install -r spec/requirements-check.txt
Run:           .venv/bin/python -I spec/check-schemas.py

Step 6 fetches the W3C VC 2.0 context once and caches it in .venv/jsonld-cache.
"""
import base64
import copy
import json
import subprocess
import sys
import urllib.request
from pathlib import Path

import cbor2
import jsonschema
import pycddl
from pyld import jsonld

ROOT = Path(__file__).resolve().parent.parent
SPEC = ROOT / "spec"
failures = 0


def check(ok: bool, what: str, detail: str = "") -> None:
    global failures
    print(f"  {'ok  ' if ok else 'FAIL'} {what}" + (f"\n         {detail}" if detail and not ok else ""))
    failures += 0 if ok else 1


def load(p: Path):
    return json.loads(p.read_text(encoding="utf-8"))


samples = json.loads(subprocess.run(["php", str(ROOT / "prototype/tests/emit-samples.php")],
                                    check=True, capture_output=True, text=True).stdout)
print(f"Prototype samples from: {samples['source']}\n")

# 1-3. JSON Schema
print("JSON Schema (schema/credential.schema.json)")
schema = load(SPEC / "schema/credential.schema.json")
try:
    jsonschema.Draft202012Validator.check_schema(schema)
    check(True, "is a valid 2020-12 schema")
except jsonschema.SchemaError as e:
    check(False, "is a valid 2020-12 schema", str(e).splitlines()[0])
validator = jsonschema.Draft202012Validator(schema, format_checker=jsonschema.FormatChecker())


def errors(doc):
    return sorted(validator.iter_errors(doc), key=lambda e: list(e.path))


example = load(SPEC / "examples/credential.json")
errs = errors(example)
check(not errs, "examples/credential.json passes", "; ".join(f"{list(e.path)}: {e.message}" for e in errs[:3]))
for name, cred in samples["credentials"].items():
    errs = errors(cred)
    check(not errs, f"prototype credential '{name}' passes", "; ".join(f"{list(e.path)}: {e.message}" for e in errs[:3]))

base = next(iter(samples["credentials"].values()))
broken = {
    "minimumAge 17": lambda c: c["credentialSubject"].__setitem__("minimumAge", 17),
    "no c2paAsset": lambda c: c["credentialSubject"].pop("c2paAsset"),
    "no credentialStatus": lambda c: c.pop("credentialStatus"),
    "an identifying field in the subject": lambda c: c["credentialSubject"].__setitem__("name", "Test Person"),
    "unknown consent scope": lambda c: c["credentialSubject"]["consentScope"].append("everything"),
}
for what, mutate in broken.items():
    c = copy.deepcopy(base)
    mutate(c)
    check(bool(errors(c)), f"rejects a credential with {what}")

# 4. CDDL
print("\nCDDL (schema/assertion.cddl)")
cddl_text = (SPEC / "schema/assertion.cddl").read_text(encoding="utf-8")
try:
    cddl = pycddl.Schema(cddl_text)
    check(True, "compiles")
except Exception as e:  # noqa: BLE001 - report any compile error
    cddl = None
    check(False, "compiles", str(e).splitlines()[0])
if cddl is not None:
    for name, b64 in samples["assertions"].items():
        data = base64.b64decode(b64)
        try:
            cddl.validate_cbor(data)
            check(True, f"prototype assertion '{name}' passes")
        except Exception as e:  # noqa: BLE001
            check(False, f"prototype assertion '{name}' passes", str(e).splitlines()[0][:300])
    good = {"signer_payload": {"hard_binding": {"alg": "sha256", "hash": b"\x00" * 32}, "sig_type": "org.example.vmr.cose_vc"},
            "signature": b"\xd2"}
    try:
        cddl.validate_cbor(cbor2.dumps(good))
        check(True, "a hand-made assertion with byte strings passes")
    except Exception as e:  # noqa: BLE001
        check(False, "a hand-made assertion with byte strings passes", str(e).splitlines()[0][:300])
    bad = copy.deepcopy(good)
    bad["signer_payload"]["sig_type"] = "something.else"
    try:
        cddl.validate_cbor(cbor2.dumps(bad))
        check(False, "rejects a wrong sig_type")
    except Exception:  # noqa: BLE001
        check(True, "rejects a wrong sig_type")
    if not samples["assertions"]:
        print("  (no prototype assertions: c2patool not installed)")

# 5. Consent reference example vs prototype
print("\nConsent reference (examples/consent-reference.json)")
ex_refs = load(SPEC / "examples/consent-reference.json")["consent_references"]
for name, refs in samples["consent_references"].items():
    same = [sorted(r) for r in ex_refs] == [sorted(r) for r in refs] and \
           [sorted(r.get("record", {})) for r in ex_refs] == [sorted(r.get("record", {})) for r in refs]
    check(same, f"same fields as the prototype's references ('{name}')",
          f"example {[sorted(r) for r in ex_refs]} vs prototype {[sorted(r) for r in refs]}")
    check(all(r["record"]["url"] == ex_refs[0]["record"]["url"] for r in refs), f"same record URL ('{name}')")

# 7. Conformance vectors: an implementation of step 1 of spec 9.1 independent of the prototype.
print("\nConformance vectors (conformance/validator)")
# Malformed for a reason the schema cannot see: in the COSE header, the padding or another member of the
# assertion, or one of the requirements that spec 9.1 step 1 checks besides the schema (a comparison, a calendar date, base64).
OUTSIDE_SCHEMA = {"malformed-unprotected-header", "malformed-extra-protected-header", "malformed-padding", "malformed-padding-text",
                  "malformed-total-below-covered", "malformed-validfrom-invalid-date", "malformed-hash-not-base64",
                  "malformed-extra-assertion-member"}


def credentials(manifest):
    for a in manifest.get("model_releases", []):
        sig = a["signature"]
        raw = base64.b64decode(sig["bytes"] if isinstance(sig, dict) else sig)
        try:
            payload = cbor2.loads(raw).value[2]
            yield json.loads(payload)
        except (ValueError, AttributeError, IndexError, TypeError, cbor2.CBORDecodeError):
            yield None  # not a COSE_Sign1 or not JSON: nothing for the schema to judge
    for ingredient in manifest.get("ingredients", []):
        yield from credentials(ingredient)


wrong = []
judged = 0
for f in sorted((ROOT / "conformance/validator").glob("*.json")):
    vector = load(f)
    for cred in credentials(vector["manifest"]):
        if cred is None:
            continue
        judged += 1
        # malformed-cose-*: the COSE structure is wrong (spec 5.4 items 5 and 6), the credential inside is fine.
        should_pass = not vector["id"].startswith("malformed-") or vector["id"] in OUTSIDE_SCHEMA or vector["id"].startswith("malformed-cose-")
        if (not errors(cred)) != should_pass:
            wrong.append(f"{f.name}: schema {'rejects' if should_pass else 'accepts'} it")
check(not wrong, f"schema and vectors agree on {judged} credentials", "; ".join(wrong[:5]))

# 6. JSON-LD
print("\nJSON-LD (context/v1.jsonld)")
cache = ROOT / ".venv/jsonld-cache"
cache.mkdir(exist_ok=True)
local = {"https://example.org/vmr/0.1/context/": SPEC / "context/v1.jsonld"}


def loader(url, options=None):
    if url in local:
        doc = load(local[url])
    else:
        f = cache / (base64.urlsafe_b64encode(url.encode()).decode() + ".json")
        if not f.exists():
            with urllib.request.urlopen(url, timeout=20) as r:  # public W3C context only
                f.write_bytes(r.read())
        doc = load(f)
    return {"contentType": "application/ld+json", "contextUrl": None, "documentUrl": url, "document": doc}


def keys(o, path=""):
    out = set()
    if isinstance(o, dict):
        for k, v in o.items():
            if k.startswith("@"):
                continue
            out.add(f"{path}/{k}")
            if k != "c2paAsset":  # @json literal: its inside is not JSON-LD
                out |= keys(v, f"{path}/{k}")
    elif isinstance(o, list):
        for v in o:
            out |= keys(v, path)
    return out


try:
    docs = {"examples/credential.json": example} | {f"prototype '{n}'": c for n, c in samples["credentials"].items()}
    for name, doc in docs.items():
        expanded = jsonld.expand(doc, {"documentLoader": loader})
        back = jsonld.compact(expanded, doc["@context"], {"documentLoader": loader})
        lost = keys(doc) - keys(back)
        check(not lost, f"every term of {name} expands", f"dropped: {sorted(lost)}")
except OSError as e:
    print(f"  skipped: could not fetch a context ({e})")

print(f"\n{'All checks passed.' if failures == 0 else f'{failures} check(s) failed.'}")
sys.exit(1 if failures else 0)
