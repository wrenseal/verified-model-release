# Conformance test set

Test cases with fixed inputs and expected outcomes for the [verified model release](../spec/verified-model-release.md) (working draft v0.59). Any validator or verifier can run them to show that it follows the spec's rules, whatever language it is written in.

> **Test values only.** Every identity is a `did:web:test-*.example` test identity. The keys exist only to sign these cases: only their public halves are stored, and the private halves were discarded after generation. The images are generated colour gradients and shapes, and the video is an ffmpeg test pattern with a tone. Nothing is recorded, and nothing shows a person. The names in `gate/` ("Test Person A") are test strings.

The set has three parts:

| Part | For | Cases | Needs |
|---|---|---|---|
| [`validator/`](validator/) | validators: spec §8 and §9, on a manifest already read by C2PA validation | 171 JSON files | JSON, CBOR, COSE with ESP256, ES256 and ML-DSA-65, and for status lists base64url, GZIP and the bit order of Bitstring Status List 1.0 |
| [`assets/`](assets/) | validators: the same rules on real files with a C2PA Manifest | 18 files, [`assets.json`](assets/assets.json) | a C2PA validator |
| [`gate/`](gate/) | verifiers: what they check before they sign (spec §5.2, §7.3) | 39 cases on 36 files, [`gate.json`](gate/gate.json) | a metadata reader, a C2PA reader, and for the session code cases a QR reader that also reads video frames |

What the set does not cover:

- the verifier's check of age, identity, consent and recordings (§5.2, §7.4). These are procedures, checked by audit, not by software;
- the issuer's rules for status indexes and decoys (§5.3). They are statistical, and only the verifier's register shows them;
- the rules for producers, platforms and repositories that nothing can check (see `docs/handhaving.md`, Dutch, layer D).

[`traceability.md`](traceability.md) lists every normative statement of the spec, and which case, prototype check, schema or audit covers it. Statements marked `gap` or `partial` say what case would close them. `spec/check-traceability.py` fails when a statement changes and its trace does not.

## Expected outcomes

Every case has an `expected` object. Only what the spec prescribes is in it:

| Member | Meaning |
|---|---|
| `valid` | `true` if the asset has a valid verified model release (§9.2). Always present. |
| `code` | The asset's result. A string: that code. A list: any of these codes. `null`: no code of this spec, as when there is no manifest at all (the prototype calls this `absent`). The order of results in §9.2 decides which code an asset gets when several apply. If `code` is missing, the spec does not prescribe an asset-level code for that case. |
| `credentials` | The §9.1 result of each model release assertion of the content manifest, by label. Missing means the case is about the asset's result; a validator need not compare per credential. |
| `effective` | The effective statement (§9.2), when `valid` is `true`: exactly `depictedPersons`, `minimumAge`, `consentScope` (in the order of §6.1), `identityAssurance` and `subjectBinding`. |
| `notices` | Informational codes reported next to the result (§7.3, `thumbnail_present`). Missing means none. |

A C2PA failure is reported with C2PA's own code (`assertion.dataHash.mismatch`, `claimSignature.mismatch`).

## `validator/`: vectors

Each file is one self-contained case. A validator builds its state from the file, validates `manifest`, and compares the result with `expected`.

| Member | Meaning |
|---|---|
| `id`, `title`, `spec` | Name, description, and the sections of the spec that decide the case. |
| `now` | The time of validation. |
| `freshness_seconds` | The validator's freshness policy for status lists (§9.1 step 6). |
| `mode` | `asset`: the manifest is the asset's own content manifest. `recovered`: it was found through a soft binding (§9.3); its hard binding does not match the asset, which is the one C2PA failure ignored, so `c2pa_failure` is `null` unless another check failed. Any other failure means the manifest is not used: as if none was found. A recovered manifest without model release assertions is as if none was found too, unless one of its ingredients evaluates to `revoked` (§9.3 item 4). |
| `trust_list` | The list of trusted verifiers (§9.1): per verifier `did`, `status`, `since` (for a suspension the date *D* from which it applies), `notAfter`, `maxIdentityAssurance`, `maxSubjectBinding`, `keys` with `kid`, `alg` (the algorithm the key is used with: `ESP256`, `ES256` or `ML-DSA-65`, §5.4 item 7), `publicKeyJwk` (an EC or, for ML-DSA-65, an AKP key as in RFC 9964) and `compromisedSince`, and `statusLists`, the URLs of its status lists. Optionally `retired`: the algorithms the list retires, each with `alg` and `from`, the date *R* (§9.1, "Retired algorithms"). A claim time stamp in a vector counts as signed with an algorithm the validator still trusts. This JSON form is only for the test set; the spec defines what a list records, not its format. |
| `trust_lists` | Instead of `trust_list`, in cases about a validator that follows more than one list (§9.1, "More than one list"): a list of lists in the same form. A case has one of the two. |
| `status_lists` | The status list credentials the validator holds a current copy of, from its scheduled retrieval: URL → standard base64 (RFC 4648 §4, with padding) of the `COSE_Sign1` bytes. A URL that is missing has no current copy. A validator must not fetch anything while running a case. |
| `manifest` | What C2PA validation of the asset yields (below). |
| `expected` | The outcome (above). |

`manifest`:

| Member | Meaning |
|---|---|
| `c2pa_failure` | The first C2PA validation failure that the validator does not accept, or `null` if C2PA validation succeeded. |
| `c2pa_informational` | Optional. Informational C2PA codes, such as `assertion.dataHash.additionalExclusions`. |
| `claim_time_stamp` | The time of a trusted RFC 3161 time stamp on the claim signature, or `null`. |
| `hard_binding` | The content manifest's hard binding assertion: `alg` and `hash`, or `alg` and `merkle` for fragmented BMFF (§7.1). |
| `created_source_types` | The `digitalSourceType` of each `c2pa.created` action. |
| `model_releases` | A list of the `org.example.vmr.model_release` assertions in the order the claim lists them (§9.2 result 5 depends on it), each with `label`, `signer_payload`, `signature` and optional `pad1`, `pad2`, as CBOR (§7.1) decodes them. Any other member, apart from `label`, is a further member of the assertion (§9.1 step 1). |
| `consent_references` | Optional. Present if and only if the manifest has a `cawg.consent` assertion (§8 step 3): its `consent_references`, exactly as found, of any type. |
| `thumbnails` | Optional. The labels of the thumbnail assertions in this manifest, such as `c2pa.thumbnail.claim.jpeg` (§7.3). An ingredient's thumbnails count even when its `c2pa_failure` is not `null`; the notice depends only on the asset's own C2PA validation. |
| `ingredients` | Ingredient manifests (§9.4), in the same form. C2PA does not compare their hard binding with any bytes; step 4 of §9.1 still compares each credential with it. An ingredient's `c2pa_failure` other than `null` means C2PA could not confirm its integrity, so the validator does not use it. |

Update manifests (§9.1) are resolved by C2PA validation before a vector begins: `manifest` is always the content manifest. The real files in `assets/` test update manifests themselves.

In `model_releases` and `hard_binding`, a CBOR byte string is written as `{"bytes": "<base64>"}`. A JSON string is the text form that §7.1 allows for tools that can only write text. §7.1 requires validators to accept both forms, and some vectors use the text form.

## `assets/`: real files

[`assets.json`](assets/assets.json) holds `now`, `freshness_seconds`, `trust_list` and `status_lists` for all files, in the same form as above, and one entry per file with `file`, `title`, `spec` and `expected`.

The claims are signed with the built-in test certificate of c2patool 0.29.0. C2PA reports that certificate as `signingCredential.untrusted`. `accepted_c2pa_failures` lists that one code: a validator running the set accepts it and no other failure. Whether the producer's certificate is trusted is C2PA's concern, not this specification's.

## `gate/`: before the verifier signs

Each file is a first-pass file, as a producer hands it to a verifier (§7.2 step 2): the asset with a C2PA Manifest that carries a placeholder for the credential. [`gate.json`](gate/gate.json) lists the cases. Each has `file`, `title`, `spec`, `depicted_names` (the names the verifier knows for the depicted persons), optionally `session_codes` (the code values the verifier served for the session, §7.4) and `expected`:

- `sign`: `true` if the verifier may sign; `false` if §7.3 requires it to refuse;
- `refuse`: what at least must be refused. The names are those of [ExifTool](https://exiftool.org/) (`Group:Tag`) for asset metadata, and for what is inside the manifest: `c2pa.thumbnail` for a thumbnail that is not allowed, `c2pa.thumbnail.claim` with an ExifTool name for metadata in the claim thumbnail, the property name (such as `plus:ModelReleaseID`) for an identifying IPTC/PLUS property, `name of a depicted person` for such a name in any value, `c2pa.created` for an asset declared as generated wholly by an algorithm, and `session code value` for a code value of the session that is visible in the image or in any frame (§7.3). The session code cases use QR codes; a code value shown as text is left to the verifier's own look at the file. They are there to make a case readable; a verifier that uses another reader matches them by meaning.

## Running the prototype against the set

```sh
php prototype/tests/conformance.php
```

It runs all three parts; `assets/` and `gate/` are skipped if c2patool or ExifTool is missing, and the session code cases if zbarimg (from zbar) is missing. `.venv/bin/python -I spec/check-schemas.py` also checks every credential in `validator/` against the JSON Schema. That is a second check of §9.1 step 1, independent of the prototype.

## Regenerating

```sh
php prototype/tests/conformance-make.php         # validator/
php prototype/tests/conformance-make-files.php   # assets/ and gate/ (needs c2patool, ExifTool, ffmpeg, qrencode)
```

The expected outcomes are written by hand in these two scripts, from the spec text. They are not taken from the prototype. New keys are generated on every run, so every signature changes: regenerate only when the cases change, and commit the result.
