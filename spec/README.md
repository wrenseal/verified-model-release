# Verified Model Release: specification

Working draft v0.60. Not for implementation.

A verified model release is a third-party signed statement, bound to one C2PA asset. It says that the depicted persons were verified to be adults and consented to a stated scope. It does this without identifying them and without making their assets linkable to each other.

| File | Content |
|---|---|
| [`verified-model-release.md`](verified-model-release.md) | Normative text |
| [`schema/credential.schema.json`](schema/credential.schema.json) | JSON Schema (2020-12) for the unsecured credential |
| [`schema/assertion.cddl`](schema/assertion.cddl) | CDDL for the C2PA assertion that carries the credential |
| [`examples/credential.json`](examples/credential.json) | Example credential (test identity `did:web:test-verifier.example`) |
| [`context/v1.jsonld`](context/v1.jsonld) | JSON-LD context, to be published at the placeholder URL `https://example.org/vmr/0.1/context/` |
| [`examples/metadata-plus.json`](examples/metadata-plus.json) | Producer-declared PLUS model release status in `cawg.metadata` (existing vocabulary, §8.1) |
| [`examples/consent-reference.json`](examples/consent-reference.json) | Proposed `cawg.consent` reference (not part of the CAWG draft) |

The namespace `org.example.vmr` and the URLs under `https://example.org/vmr/` are placeholders. All identities, keys and hashes in the examples are test values.

## Checking the schemas

`check-schemas.py` checks the JSON Schema, the CDDL, the examples and the JSON-LD context against each other and against real output of the prototype (`prototype/tests/emit-samples.php`):

```
python3 -m venv .venv && .venv/bin/pip install -r spec/requirements-check.txt   # once
.venv/bin/python -I spec/check-schemas.py
```

## Checking the text

`check-text.py` checks that every section reference (§) and decision reference (B) exists, that no RFC 2119 keyword is used in non-normative text, that relative links work, and that the version in the spec matches this README. It needs no packages. With `--links` it also fetches every external link once and checks its `#fragment`:

```
python3 -I spec/check-text.py            # offline, after every change
python3 -I spec/check-text.py --links    # now and then
```

A reference to another document's section needs that document's name right before or after it (`C2PA 2.5 §14.12`, `§4.1 of the consent draft`); otherwise it is read as a reference to this spec.
