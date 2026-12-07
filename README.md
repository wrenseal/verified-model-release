<p align="center"><img src="assets/wrenseal.svg" alt="Wrenseal logo: a line drawing of a wren whose tail and back form a check mark" width="128"></p>

# Wrenseal: verified model release

An open specification for a C2PA assertion in which an independent verifier states, with a signature, that the people shown in an image or video were checked: they were adults at the time of recording, and they consented to a stated use. It does this without saying who they are. Two assets with the same person cannot be linked through the assertion.

**Status:** working draft. Not for production use. All identities, keys and hashes are test values.

## What is here

| Path | Content |
|---|---|
| [`spec/`](spec/) | The specification (working draft v0.59), JSON Schema, CDDL, JSON-LD context, examples, and scripts that check the text, the schemas and the traceability matrix |
| [`conformance/`](conformance/) | A conformance test set: 171 validator vectors, 18 real C2PA files and 39 cases for the verifier's checks before signing, with a traceability matrix from every normative statement to its test |
| [`prototype/`](prototype/) | A PHP prototype that issues, embeds and validates the credential, with its tests |
| [`docs/`](docs/) | A security and privacy self-review (English), and three supporting notes that the traceability matrix cites: enforcement, requirements for verifiers, and unlinkability |
| [`assets/`](assets/) | The Wrenseal logo (SVG and 512 px PNG) |
| [`DECISIONS.md`](DECISIONS.md) | The design decisions B1 to B45 in short form |
| [`NOTICE`](NOTICE) | Copyright and licences |

## In brief

- **The credential.** A W3C Verifiable Credential (2.0), secured as COSE_Sign1 in the same way as a CAWG identity claims aggregation credential. It contains only facts that hold for everyone it covers: how many people, the minimum age, the shared consent scope, and the weakest level of checking. Two assets with the same person cannot be linked through it.
- **The binding.** The credential is bound to the asset's C2PA hard binding. The producer learns it from a first signing pass with reserved space; the verifier checks that first-pass file before it signs.
- **Revocation.** When a person withdraws consent, the verifier sets a bit at a random index in a W3C Bitstring Status List, published on a fixed schedule with decoys. Validators download lists whole; nobody learns which asset is checked.
- **Trust.** Validators follow a list of trusted verifiers: status, end of certification, the highest levels a verifier may claim, and each key with its algorithm.
- **Signature algorithms.** ESP256, ES256 and the post-quantum ML-DSA-65. A list can retire an algorithm from a date announced in advance; credentials are secured again before that date.
- **Session code route.** For recordings that a verifier does not attend, a short-lived code shown in the recording ties it to a session the verifier registered. The code is never visible in the published asset.
- **Formats.** Tested with JPEG, PNG, GIF, TIFF, WebP, AVIF, HEIC, SVG and PDF, and for video MP4, MOV, AVI and fragmented MP4 (DASH).
- **Derived assets.** An excerpt or compilation needs its own credential. A revoked source still revokes an excerpt that has none.

## Running the tests

PHP 8.3 or later. The C2PA tests also need c2patool 0.29 and ffmpeg; the gate cases for visible codes need zbar.

```
php prototype/tests/run.php            # simulated manifests
php prototype/tests/c2pa.php           # real image and video files
php prototype/tests/session.php        # the session code route
php prototype/tests/conformance.php    # the conformance test set against the prototype
```

The Python checks need a virtual environment with the packages in `spec/requirements-check.txt`:

```
python3 -m venv .venv && .venv/bin/pip install -r spec/requirements-check.txt
.venv/bin/python -I spec/check-text.py
.venv/bin/python -I spec/check-schemas.py
.venv/bin/python -I spec/check-traceability.py
```

See [`prototype/README.md`](prototype/README.md) for what is real and what is simulated, and [`conformance/README.md`](conformance/README.md) for the vector format.

## Related discussion

- CAWG consent assertion, issue #7: <https://github.com/decentralized-identity/cawg-consent-assertion/issues/7>
- CAWG consent assertion, issue #8 (consent in an ingredient manifest): <https://github.com/decentralized-identity/cawg-consent-assertion/issues/8>
- CAWG consent assertion, issue #11 (verifiable credentials for consent): <https://github.com/decentralized-identity/cawg-consent-assertion/issues/11>

## Licence

- The specification and the other documentation (`spec/`, `conformance/`, `docs/`, `assets/`, this README, `DECISIONS.md`): [Creative Commons Attribution 4.0 International](spec/LICENSE) (CC BY 4.0).
- The prototype code (`prototype/`): [Apache License 2.0](prototype/LICENSE).

Copyright 2026 The Wrenseal contributors.
