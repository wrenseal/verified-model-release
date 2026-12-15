# Verified Model Release: specification

Candidate v0.9. Not for production use while the namespace is a placeholder (Appendix D of the specification).

From this version on, the content changes only for a reason from outside: a finding of an implementer, a list operator or a verifier, a change in C2PA or CAWG, or an error. Each change is recorded in Appendix F of the specification. Trial implementations are welcome; use the conformance set in [`../conformance/`](../conformance/README.md) to check a validator.

A verified model release is a third-party signed statement, bound to one C2PA asset. It says that the depicted persons were verified to be adults and consented to a stated scope. It does this without identifying them and without making their assets linkable to each other.

| File | Content |
|---|---|
| [`verified-model-release.md`](verified-model-release.md) | Normative text |
| [`schema/credential.schema.json`](schema/credential.schema.json) | JSON Schema (2020-12) for the unsecured credential |
| [`schema/assertion.cddl`](schema/assertion.cddl) | CDDL for the C2PA assertion that carries the credential |
| [`examples/credential.json`](examples/credential.json) | Example credential (test identity `did:web:test-verifier.example`) |
| [`context/v1.jsonld`](context/v1.jsonld) | JSON-LD context, to be published at the placeholder URL `https://example.org/vmr/0.1/context/` |
| [`examples/metadata-plus.json`](examples/metadata-plus.json) | Producer-declared PLUS model release status in `cawg.metadata` (existing vocabulary, §6.7) |
| [`examples/consent-reference.json`](examples/consent-reference.json) | Proposed `cawg.consent` reference (not part of the CAWG draft) |

The namespace `org.example.vmr` and the URLs under `https://example.org/vmr/` are placeholders. All identities, keys and hashes in the examples are test values.
