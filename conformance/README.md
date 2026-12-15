# Conformance test set

Test cases with fixed inputs and expected outcomes for the [verified model release](../spec/verified-model-release.md) (candidate v0.9). Any validator or verifier can run them to show that it follows the spec's rules, whatever language it is written in.

> **Test values only.** Every identity is a `did:web:test-*.example` test identity. The keys exist only to sign these cases: only their public halves are stored, and the private halves were discarded after generation. The images are generated colour gradients and shapes, and the video is an ffmpeg test pattern with a tone. Nothing is recorded, and nothing shows a person. The names in `gate/` ("Test Person A") are test strings.

The set has three parts:

| Part | For | Cases | Needs |
|---|---|---|---|
| [`validator/`](validator/) | validators: spec appendix A and §9, on a manifest already read by C2PA validation | 280 JSON files | JSON, CBOR, COSE with ESP256, ES256 and ML-DSA-65, and for status lists base64url, GZIP and the bit order of Bitstring Status List 1.0 |
| [`assets/`](assets/) | validators: the same rules on real files with a C2PA Manifest | 18 files, [`assets.json`](assets/assets.json) | a C2PA validator |
| [`gate/`](gate/) | verifiers: what they check before they sign (spec §7.3, on the requirements of §6) | 68 cases on 65 files, [`gate.json`](gate/gate.json) | a metadata reader, a C2PA reader, and for the session code cases a QR reader that also reads video frames |

What the set does not cover:

- the verifier's check of age, identity, consent and recordings (§4.2, §7.2). These are procedures, checked by audit, not by software;
- the issuer's rules for status indexes and decoys (§7.4). They are statistical, and only the verifier's register shows them;
- the rules for producers, platforms and repositories that nothing can check.
- the exclusion lists of ingredient manifests (§9.1 step 4, §9.5), the time stamp's own algorithm (§8.3), a hard binding whose `alg` comes from the claim (§9.1 step 4), and a CBOR map in the assertion with the same key twice (§9.1 step 1): the manifest form of the vectors does not carry them.
- the verifier's duty to set every unassigned index after a key compromise (§7.4 item 9), and a validator's source of time (§9.1, "Time"): only the outcome of a clock earlier than an accepted `validFrom` is a vector (`latest_accepted`).
- `now` exactly at a credential's `validUntil` (§9.1 step 5): `validUntil` is the start of a quarter, and a vector's `now` is fixed, so no vector reaches it. The other equal times (*C*, *S*, `notAfter`) have vectors.
- more than one manifest found through a soft binding (§9.4): a vector holds one manifest.

## Expected outcomes

Every case has an `expected` object. Only what the spec prescribes is in it:

| Member | Meaning |
|---|---|
| `valid` | `true` if the asset has a valid verified model release (§9.2). Always present. |
| `code` | The asset's result. A string: that code. A list: any of these codes. `null`: no code of this spec, as when there is no manifest at all. The order of results in §9.2 decides which code an asset gets when several apply. If `code` is missing, the spec does not prescribe an asset-level code for that case. |
| `credentials` | The §9.1 result of each model release assertion of the content manifest, by label. Missing means the case is about the asset's result; a validator need not compare per credential. |
| `effective` | The effective statement (§9.2), when `valid` is `true`: exactly `depictedPersons`, `minimumAge`, `consentScope` (in the order of §4.3.1), `identityAssurance`, `subjectBinding`, and `validUntil` if the credential has one, in that order. |
| `notices` | Informational codes reported next to the result: `thumbnail_present` (§6.5), and `review_required` next to a `revoked` that does not come through the asset's own content manifest with a hard binding that matches its bytes and with every check of step 4 on the asset passing (§9.1, "When a revocation counts"). Missing means none. |

A C2PA failure is reported with C2PA's own code (`assertion.dataHash.mismatch`, `claimSignature.mismatch`).

## `validator/`: vectors

Each file is one self-contained case. A validator builds its state from the file, validates `manifest`, and compares the result with `expected`.

| Member | Meaning |
|---|---|
| `id`, `title`, `spec` | Name, description, and the sections of the spec that decide the case. |
| `now` | The time of validation. |
| `freshness_seconds` | The validator's freshness policy for status lists (§9.1 step 6). |
| `mode` | `asset`: the manifest is the asset's own content manifest. `recovered`: it was found through a soft binding (§9.4); its hard binding does not match the asset, which is ignored, as is `signingCredential.untrusted`, so `c2pa_failure` is `null` or `signingCredential.untrusted` unless another check failed. Any other failure means the manifest is not used: as if none was found. A recovered manifest without model release assertions is as if none was found too, unless one of its ingredients evaluates to `revoked` (§9.4 item 4). |
| `trust_list` | The list of trusted verifiers (§8): `validFrom`, the time the operator issued it (§8.5, "Freshness of a list"; the validator applies `freshness_seconds` to it as to status lists), and per verifier `did`, `status`, `since` (for a suspension the date *S* from which it applies), `notAfter`, `maxIdentityAssurance`, `maxSubjectBinding`, `keys` with `kid`, `alg` (the algorithm the key is used with: `ESP256`, `ES256` or `ML-DSA-65`, §4.4 item 7), `publicKeyJwk` (an EC or, for ML-DSA-65, an AKP key as in RFC 9964) and `compromisedSince`, and `statusLists`, the URLs of its status lists. Optionally `retired`: the algorithms the list retires, each with `alg` and `from`, the date *R* (§8.3, "Retired algorithms"). A claim time stamp in a vector counts as signed with an algorithm the validator still trusts. This JSON form is only for the test set; the spec defines what a list records, not its format. It has no `id` and no signature of the list operator (§8.5): a validator under test takes each list as the one it is configured to follow, retrieved and verified. |
| `trust_lists` | Instead of `trust_list`, in cases about a validator that follows more than one list (§8.4, "More than one list"): a list of lists in the same form. A case has one of the two. |
| `status_list_retrievals` | Optional. Later scheduled retrievals, after the copies in `status_lists` were taken: a list of rounds in order, each URL → standard base64 of the copy served at that URL. The validator applies the rule for replacing a held copy (§9.1, "Status lists") to each, then validates. A round may also have the member `trust_list`: a later copy of the list of trusted verifiers, in the form of `trust_list`, that the validator receives after the round's status lists are served (§8.5). |
| `latest_accepted` | Optional. The latest `validFrom` of a list or status list that the validator accepted before this case (§9.1, "Time"). If `now` is earlier, no list is fresh. |
| `status_lists` | The status list credentials the validator holds a current copy of, from its scheduled retrieval: URL → standard base64 (RFC 4648 §4, with padding) of the `COSE_Sign1` bytes. A URL that is missing has no current copy. A validator must not fetch anything while running a case. |
| `manifest` | What C2PA validation of the asset yields (below). |
| `expected` | The outcome (above). |

`manifest`:

| Member | Meaning |
|---|---|
| `c2pa_failure` | The first C2PA validation failure, or `null` if there is none. When it is any code other than a claim signature failure (`claimSignature.mismatch`, `claimSignature.missing`, `ingredient.claimSignature.mismatch`, `ingredient.manifest.mismatch`), the credentials are still evaluated, and a revoked one gives `revoked` (§9.1, "When a revocation counts"); with `assertion.dataHash.mismatch` or `assertion.bmffHash.mismatch` it also carries `review_required`. A credential that matches the manifest but fails one of the checks on the asset at hand (`other_assertions`, `merkle_chunks`, `c2pa_uuid_boxes`, exclusions, `ftyp`) is `revoked` if its bit is set, otherwise `binding_mismatch` (§9.1 step 4). `signingCredential.untrusted` is not a failure for this specification (§9.1, "C2PA validation"): a case with only that code is validated as if it were `null`. |
| `c2pa_informational` | Optional. Informational C2PA codes, such as `assertion.dataHash.additionalExclusionsPresent`. |
| `bmff_exclusions` | Optional. For a `c2pa.hash.bmff.v3` hard binding: its `exclusions`, as found. A validator checks this list itself (§9.1 step 4); a C2PA code for BMFF exclusions does not decide the case. Each entry has `xpath`, and optionally `data` (a list of `{"offset", "value"}`, `value` as standard base64 text) and `subset` (a list of `{"offset", "length"}`), as in the C2PA BMFF hash. |
| `ftyp` | Optional. For a `c2pa.hash.bmff.v3` hard binding that excludes `/ftyp`: the asset's `ftyp` box, as `{"bytes": base64}`, header included. The validator checks its brands (§9.1 step 4). Absent: the vector does not test the brands. |
| `data_exclusions` | Optional. For a `c2pa.hash.data` hard binding: its `exclusions`, as found, each `{"start", "length"}`. A validator checks this list itself (§9.1 step 4), also in an ingredient: more than one entry is a mismatch, and so is one entry that differs from `manifest_store`. Absent: only `c2pa_informational` tells. |
| `manifest_store` | Optional, with `data_exclusions`. The byte range `{"start", "length"}` of the C2PA Manifest Store with its zero padding, as the validator found it in the asset. |
| `other_assertions` | Optional. Labels of other assertions in the manifest that §9.1 step 4 looks at: a multi-asset hash (`c2pa.hash.multi-asset`) or the hash assertion of a part (a label ending in `.part`) makes the hard binding a mismatch, also in an ingredient; an embedded data assertion (`c2pa.embedded-data…`) or an alternative content representation makes it a mismatch in the asset's own content manifest only. A second hard binding assertion (any of the labels of C2PA 2.5 §14.10.1.2: `c2pa.hash.data`, `.boxes`, `.collection.data`, `.segment`, `.bmff.v2`, `.bmff.v3`, with or without an instance suffix) means that the credential is not bound at all: `binding_mismatch`, and the status bit is not checked (§9.1 step 4). |
| `c2pa_uuid_boxes` | Optional. For a BMFF asset: the `box_purpose` of every top-level C2PA `uuid` box, in file order. A validator checks them (§9.1 step 4): at most one each of `manifest`, `original` and `update`, not `manifest` with `original`, `merkle` only when `hard_binding` has `merkle`, no other purpose. |
| `claim_time_stamp` | The time of a trusted RFC 3161 time stamp on the claim signature (C2PA reports `timeStamp.trusted`, §9.1), or `null`. |
| `claim_time_stamp_alg` | Optional, with `claim_time_stamp`. The signature family of the time-stamping authority: `ECDSA`, `RSA` or `ML-DSA`. Absent means unknown. It matters only after a retirement (§8.3): then a time stamp signed with ECDSA or RSA, or with an unknown algorithm, does not excuse a key with a retired ECDSA algorithm. |
| `claim_version` | Optional. The C2PA claim version; absent means 2. For a version 1 claim `claim_time_stamp` does not count (§9.1). |
| `hard_binding` | The content manifest's hard binding assertion: `alg` and `hash`; `alg` and `merkle` for fragmented BMFF without a hash; or `alg`, `hash` and `merkle` when a BMFF hash has both (§5.1). |
| `merkle_chunks` | Optional, with a `merkle` hard binding. The chunks the validator found in the asset, in file order, each `[map, leaf]`: the index of the Merkle map in `hard_binding.merkle` and the leaf index (`location`) from the chunk's C2PA merkle box; `null` for a top-level box after the initialization segment that belongs to no chunk. Every leaf of every map exactly once and in order, or the hard binding is a mismatch (§9.1 step 4). Absent: the vector does not test this. |
| `hard_binding_label` | Optional. The label of that hard binding assertion; absent means `c2pa.hash.data`. Every vector with `bmff_exclusions`, `ftyp` or a `merkle` member states `c2pa.hash.bmff.v3`. Only `c2pa.hash.data` and `c2pa.hash.bmff.v3` can carry a credential (§5.1). |
| `created_source_types` | The `digitalSourceType` of each `c2pa.created` action. |
| `model_releases` | A list of the model release assertions that the claim references (label `org.example.vmr.model_release`, with or without `__n`), in the order the claim lists them: for a version 2 claim `created_assertions` before `gathered_assertions` (§9.2 result 5 depends on it), each with `label`, `signer_payload`, `signature` and optional `pad1`, `pad2`, as CBOR (§5.1) decodes them. Any other member, apart from `label`, is a further member of the assertion (§9.1 step 1). |
| `consent_references` | Optional. Present if and only if the manifest has a `cawg.consent` assertion (Appendix A step 3): its `consent_references`, exactly as found, of any type. |
| `thumbnails` | Optional. The labels of the thumbnail assertions in this manifest, such as `c2pa.thumbnail.claim.jpeg` (§6.5). Every ingredient thumbnail and every claim thumbnail, in any manifest, gives the notice `thumbnail_present`. An ingredient's thumbnails count even when its `c2pa_failure` is not `null`; the notice depends only on the asset's own C2PA validation. |
| `ingredients` | Ingredient manifests (§9.5), in the same form. C2PA does not compare their hard binding with any bytes; step 4 of §9.1 still compares each credential with it. An ingredient whose `c2pa_failure` says that its claim signature does not hold (`claimSignature.mismatch`, `claimSignature.missing`, `ingredient.claimSignature.mismatch`, `ingredient.manifest.mismatch`) is not used; any other code, such as one that the ingredient assertion stores, does not exclude it (§9.5). An ingredient is used also when the asset's own `c2pa_failure` is not `null`, and then only a `revoked` from it changes the result. An ingredient whose `c2pa_failure` is any other code is evaluated, but does not shield what lies below it. The `ftyp` brand check, `merkle_chunks` and embedded data are not applied to an ingredient; its exclusion list is examined. An ingredient may have `relationship` (`parentOf`, `componentOf`, `inputTo`); every relationship counts the same (§9.5). |

Update manifests (§9.1) are resolved by C2PA validation before a vector begins: `manifest` is always the content manifest. The real files in `assets/` test update manifests themselves.

In `model_releases` and `hard_binding`, a CBOR byte string is written as `{"bytes": "<base64>"}`. A JSON string is the text form that §5.1 allows for tools that can only write text. §5.1 requires validators to accept both forms, and some vectors use the text form.

## `assets/`: real files

[`assets.json`](assets/assets.json) holds `now`, `freshness_seconds`, `trust_list` and `status_lists` for all files, in the same form as above, and one entry per file with `file`, `title`, `spec` and `expected`.

The claims are signed with the built-in test certificate of c2patool 0.29.0. C2PA reports that certificate as `signingCredential.untrusted`. `accepted_c2pa_failures` lists that one code: a validator running the set accepts it and no other failure. This follows §9.1, "C2PA validation": the manifests must be Valid, not Trusted.

## `gate/`: before the verifier signs

Each file is a first-pass file, as a producer hands it to a verifier (§7.1 step 2): the asset with a C2PA Manifest that carries a placeholder for the credential. [`gate.json`](gate/gate.json) lists the cases. Each has `file`, `title`, `spec`, `depicted_names` (the names the verifier knows for the depicted persons), optionally `session_codes` (the code values the verifier served for the session, §7.2) and `expected`:

- `sign`: `true` if the verifier may sign; `false` if §6 requires it to refuse;
- `refuse`: what at least must be refused. The names are those of [ExifTool](https://exiftool.org/) (`Group:Tag`) for asset metadata, and for what is inside the manifest: `c2pa.thumbnail` for a thumbnail that is not allowed, `c2pa.thumbnail.claim` with an ExifTool name for metadata in the claim thumbnail, the property name (such as `plus:ModelReleaseID`) for an identifying IPTC/PLUS property, `name of a depicted person` for such a name in any value, `c2pa.created` for an asset declared as generated wholly by an algorithm, and `session code value` for a code value of the session that is visible in the image or in any frame (§6). The session code cases use QR codes; a code value shown as text is left to the verifier's own look at the file. They are there to make a case readable; a verifier that uses another reader matches them by meaning.

## How the set was made

The expected outcomes were written by hand from the spec text, not taken from an implementation. The keys were generated for this set only, and their private halves were discarded.
