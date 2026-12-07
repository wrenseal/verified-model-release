# Prototype

> **Not for production use.** This is a research prototype that shows the design works. Its CBOR and COSE code is written from scratch, and it has only been reviewed by automated AI code reviews within the same development session, not by an independent party. A real implementation should use a vetted C2PA and COSE library and undergo an external security audit.

Implements the verified model release of [`../spec/verified-model-release.md`](../spec/verified-model-release.md) in plain PHP (8.3 or later). It needs the `openssl`, `zlib` and `gd` extensions. There are no Composer packages and no other dependencies.

```sh
php prototype/tests/run.php    # part 1: simulated manifest
php prototype/tests/c2pa.php   # part 2: real JPEG and video via c2patool (skipped if c2patool is not installed)
php prototype/tests/conformance.php   # the conformance test set in ../conformance
php prototype/tests/session.php       # the session code route for the date of recording (spec 7.4)
```

Part 2 calls [`c2patool`](https://github.com/contentauth/c2patool), the C2PA reference CLI, as an external program (tested with 0.29.0). The video checks also use [`ffmpeg`](https://ffmpeg.org/) to generate test-pattern video; they are skipped when it is not installed. The metadata checks use [ExifTool](https://exiftool.org/) (tested with 13.55) and are skipped without it. It signs with c2patool's built-in test certificate. The validator therefore accepts the C2PA failure `signingCredential.untrusted`, and only that one. Trust in the producer's certificate is C2PA's concern, not this specification's.

## What is real and what is simulated

| Part | Status |
|---|---|
| Credential (VC 2.0 JSON) secured as COSE_Sign1 with ESP256, ES256 or ML-DSA-65 | real |
| Aggregation over persons (decision B1): counts, minimum age, scope intersection, weakest assurance and binding | real |
| Issuer key in a `did:web` document (`JsonWebKey2020`) | real format, served by `SimulatedWeb` |
| Bitstring Status List: random indexes, batched publication with decoy flips, signed list credential; signing again between publications with every bit unchanged (`signStatusListAgain()`, spec 5.3 item 8) | real format, served by `SimulatedWeb` |
| Validator, spec section 9.1 steps 1–6 and section 9.2 | real; step 1 checks the shape in code, mirroring the JSON Schema. Status lists are retrieved only by `retrieveStatusLists()`, the scheduled retrieval of the URLs on the trust list; validating an asset makes no network request (`SimulatedWeb` logs every request). A forbidden thumbnail (spec 7.3) is reported in `AssetResult::$notices` as `thumbnail_present`, without changing the result. |
| Producer's `cawg.identity` (spec 8) | real, via c2patool's `cawg_x509_signer` setting (`C2paTool` option `identity`): an X.509 test certificate of a studio, generated at run time, with `cawg.consent` among the referenced assertions. Never a depicted person (spec 7.3). The test certificate is not on a CAWG trust list, so c2pa-rs reports `cawg.x509.credential.untrusted` and `.invalid`; the test accepts those, as it accepts the untrusted claim signing certificate. |
| Status list announcement | the prototype's verifier lists its status list URL as a `TestStatusListAnnouncement` service in its DID document, which the list operator reads when it adds the verifier. The spec leaves this channel open. |
| Session code route (spec 7.4, route 2) | real verifier logic: rolling code values, hash deadlines, shot list, random selection of originals, revoking a session. Originals are random test bytes; reading the code value from the scene and comparing persons, clothing and place are human work and are given in the test. No producer app. |
| C2PA manifest, part 1 | simulated (`SimulatedManifest`, a JSON sidecar; the hard binding hashes the whole file) |
| Soft binding and recovery (spec 9.3) | `c2pa.soft-binding` assertion is real. The algorithm is a test-only 64-bit DCT pHash (`org.example.vmr.test-phash`), not on the C2PA list. The repository is simulated with the `/matches/byBinding` query shape; it holds real sidecar `.c2pa` manifest stores. |
| C2PA manifest, part 2 | real: embedded in JPEG and read back by `c2patool` (`C2paProducer`, `C2paManifestView`). The producer signs twice: once to learn the hard binding hash, once with the credentials (spec 7.2). |
| Video, part 2 | real: MP4 (`c2pa.hash.bmff.v3` with `hash`) and DASH (`merkle`, signed and validated with `c2patool … fragment`). The producer reserves space with placeholder assertions and pads the final manifest to the same size, for every format (decision B6). Ingredient manifests are followed transitively (decision B7). |

All keys, DIDs (`did:web:test-*.example`) and images are generated at run time and are test values only. Test images are colour gradients and shapes, with no people. The only stored files are those of the conformance test set, made the same way by `tests/conformance-make-files.php` (see [`../conformance/README.md`](../conformance/README.md)).

## Source

| File | Content |
|---|---|
| `src/Cbor.php` | Minimal CBOR encoder/decoder |
| `src/Crypto.php` | the algorithms of spec 5.4 item 7 (`Alg`), P-256 and ML-DSA-65 keys as JWK (`EcKey`, `MlDsaKey`), COSE_Sign1. ML-DSA-65 needs OpenSSL 3.5 or later; PHP has no ML-DSA key type, so keys are generated with the `openssl` CLI |
| `src/Model.php` | Vocabularies (spec section 6), `VerifiedPerson` (issuer-internal only), bitstring |
| `src/Issuer.php` | `ReleaseIssuer` (the spec's *verifier*), `SimulatedWeb` |
| `src/Manifest.php` | `ManifestView` interface, `SimulatedManifest` |
| `src/SoftBinding.php` | `TestPhash` (test-only perceptual hash), `SimulatedRepository` |
| `src/C2pa.php` | `C2paTool`, `C2paProducer`, `C2paManifestView`, `UploadCheck` |
| `src/Validator.php` | `ReleaseValidator`, status codes, shape check |
| `src/Session.php` | `SessionCodeService`: the verifier's side of the session code route (spec 7.4); `VisibleCodeCheck`: no code value visible in the first-pass file (spec 7.3) |

## Why the producer code is complicated

Most of the code in `C2paProducer` (the two signing passes, and the loop in `embed()` that pads the manifest to the reserved size, with its special cases for RIFF pad bytes, CBOR length headers and base64 in SVG) is a workaround for c2patool. c2patool only reveals the hard binding after it has signed. The prototype therefore signs once to learn the hash, and then adjusts padding until the final manifest has exactly the same size.

A real producer does not need this. c2pa-rs offers embeddable signing for this purpose (in 0.92: `Builder::placeholder`, `Builder::update_hash_from_stream`, `Builder::sign_embeddable`):
1. The producer reserves a fixed-size placeholder manifest, with room for the credentials.
2. It embeds the placeholder and computes the hash.
3. It obtains the credentials.
4. It signs, and c2pa-rs pads the result to the placeholder's size.

The specification requires only the outcome: the bytes outside the manifest are identical, so the hard binding the verifier signed is the one in the final file (spec 7.2). The complexity here says something about the tool, not about the design.

## Test report (2026-11-27)

### Part 1: 170 of 170 checks pass

The scenarios:

1. **Building blocks.** CBOR round trip and known encodings; COSE sign and verify via JWK; bitstring encode/decode.
2. **One verifier per asset (decision B18).** Two verifiers, each covering one person: `multiple_credentials`. The attack this prevents: the same person covered by two verifiers and the other person by none, with counts that add up. One verifier covering both persons: valid, with its own aggregate as the effective statement.
3. **Integrity and trust.**
   - A self-issued credential → `untrusted_issuer`.
   - A credential moved to another asset → `binding_mismatch`, both with the original and with a fresh `signer_payload`.
   - A scope widened after signing → `signature_mismatch`.
   - A recompressed or cropped asset → C2PA hard binding failure.
4. **Counts.** A person not covered, or verifiers disagreeing on the total → `count_mismatch`.
5. **Issuance refused.** A person under 18, or no consent to depiction. For a derived asset (spec 9.4, decision B29): no consent to `derivative_works`. With it, the credential is issued, recorded in the register, and found by a withdrawal.
6. **Withdrawal.**
   - All credentials covering the person are revoked at the next publication, not before (batching). Other persons are unaffected.
   - An unreachable list, a stale list, or a list signed with a foreign key → `status_unavailable`.
   - A reversed withdrawal (spec 5.3 items 6 and 7, decision B29): the credentials are valid again after the next publication. In the same publication earlier decoys are cleared, so the changes from 1 to 0 are more than the real reinstatements.
7. **Privacy.**
   - No credential id and no subject id. The issuance time is truncated to the day.
   - Two credentials for the same person share only verifier-wide or vocabulary values, and have different status indexes.
   - The COSE protected headers are byte-identical.
   - Decoy indexes are never assigned.
   - An observer comparing two lists sees more flipped bits than real revocations.

8. **`cawg.consent` references** (spec 8, decisions B9 and B21):
   - Without `cawg.consent`: valid. The link is optional.
   - One correct reference per credential: valid. `record.url` is the relative JUMBF URI of the assertion, with the multiple-instance label; it carries no hash of its own.
   - Each of these → `consent_reference_mismatch`: a wrong `uri`, a credential that is not referenced, a credential referenced twice, a non-existent label, an absolute JUMBF URI (which could name an ingredient's manifest).
   - Other consent references (asset consent) alongside: still valid. So is a `record` that names no model release, such as an external record.
   - References use the existing type `permission_record`. A `permission_record` without `record`, alongside or alone, is not ours and is ignored.
   - A model release `record` with another `reference_type` or with `consent_domain` `asset`, or `record` set to `null` → `consent_reference_mismatch`.
   - Review regressions (automated AI review, 26 November 2026). Each of these → `consent_reference_mismatch`, never an exception:
     - `record` as a string or an empty map, or with a `url` that is not a string;
     - a reference without `uri`;
     - `bound_actor` next to a model release `record`;
     - entries of `consent_references` that are not maps.
   - Extra `alg` and `hash` members in `record` are ignored: the claim's hash of the assertion counts. In part 1 (simulated manifests) there is no claim signature, so there the reference relies on the simulation's own integrity.
   - Recovered manifest: correct references give `recovered_unbound`; a mismatching reference gives `absent`.
   - The references contain only the verifiers' status list URLs and per-asset hashes.

9. **Trust list: suspension, end of certification, permitted levels** (spec 9.1 step 3, decisions B5 and B10):
   - Active verifier: valid without a time stamp.
   - Suspended verifier: valid only with a claim time stamp before the suspension date. No time stamp, or a later one → `untrusted_issuer`.
   - A backdated `validFrom` with a later time stamp → `untrusted_issuer`, because `validFrom` is not used.
   - Distrusted verifier: always `untrusted_issuer`.
   - Certification ended: valid only with a claim time stamp before the end date. Not yet ended: valid without a time stamp.
   - A credential at exactly the permitted levels: valid. A `subjectBinding` or `identityAssurance` above the permitted level → `untrusted_issuer`; the same credential from a verifier certified for that level is valid.
   - A trust list entry with an unknown level is refused.
   - More than one list (spec 9.1, decision B45): `ReleaseValidator` accepts several `TrustList`s. Steps 2 and 3 are evaluated within one list at a time; a `distrusted` status or a compromised key on any list is decisive; the status list must be recorded on a list that trusts the credential. Covered by the `lists-*` vectors.
   - Review regressions (automated AI review, 26 November 2026):
     - `notAfter` is inclusive, as in X.509: at exactly `notAfter` still certified, one second later not; a time stamp at exactly `notAfter` counts.
     - A scheduled suspension that has not yet started: valid without a time stamp.
     - Suspension and `notAfter` together: a time stamp must precede both.
     - Distrusted at permitted levels, or within certification but above the permitted level: `untrusted_issuer`.
     - A recovered manifest from a verifier whose certification ended, or above the permitted level: `absent`, never `recovered_unbound`.
   - Claim time stamps in part 1 are simulated. `C2paManifestView::claimTimestamp()` reads c2patool's output, but it is untested, because the prototype does not contact a time stamp authority.

   - **Keys come from the list** (spec 9.1 step 2, decision B25). The list operator records a verifier's keys from its DID document when it adds the verifier; the validator never reads the DID document. After a takeover of the verifier's domain, a credential signed with the key from the new DID document → `signature_mismatch`; a key under a new `kid` → `untrusted_issuer`; the status list published there → `status_unavailable`, so it cannot hide a revocation. A key marked compromised since *C*: valid only with a claim time stamp before *C*; the verifier rotates to a new key, which signs later credentials and the status list.
10. **Synthetic content** (spec 5.2, 9.2):
    - A manifest declaring `trainedAlgorithmicMedia` or `algorithmicMedia` in a `c2pa.created` action → `synthetic_conflict`, even with a valid credential.
    - `compositeWithTrainedAlgorithmicMedia` and `digitalCapture` → valid.

11. **Security review regressions** (one test per finding of an automated AI code review, 26 November 2026; not an independent audit):
    - The same credential embedded twice, or two credentials of one verifier → `multiple_credentials` (was `duplicate_issuer` before B18). Before the fix, one verified person out of two gave a valid result.
    - Crafted CBOR (a huge list count with a negative length, 10,000 levels of nesting, an argument above `PHP_INT_MAX`) → rejected. As a model release signature → `malformed`. Before the fix, the validator process ran out of memory.
    - COSE_Sign1 with another `typ` → rejected, for credentials and status lists alike.
    - A status list that expands to 64 MB → rejected without decompressing it all (limit 2 MB).
    - `c2pa.created` in a multiple-instance actions assertion (`c2pa.actions.v2__1`) → seen by the synthetic check.

12. **Second security review regressions** (a second automated AI code review of the fixed code, 26 November 2026; not an independent audit):
    - The shape check now matches the schema exactly:
      - `credentialSchema` only with the two schema constants;
      - real calendar dates only (no month 13, no 30 February);
      - no trailing newlines (`\z` instead of `$`);
      - `validUntil` may not be null;
      - the credential hash must be plain base64 and not empty.
    - A signed credential with an impossible date → `malformed`, no exception.
    - `consent_references` or `cawg.consent` of the wrong type → `consent_reference_mismatch`, no `TypeError`.
    - A signed document of another type at the status list URL → `status_unavailable`.
    - A nearly full status list still publishes a pending revocation. Before the fix, the revocation was lost and the credential stayed valid.
    - CBOR maps with duplicate keys or integer-like text keys, and a COSE header with `crit` → rejected.

13. **Padding, Merkle bindings and derived assets** (spec 7.1, 9.4, decisions B6, B7):
    - Padding of only `0` characters or zero bytes: valid. Padding carrying a value or a non-zero byte → `malformed`.
    - The Merkle form of `hard_binding` is well-formed; an extra field or a hash in display form → `malformed`. Merkle bindings compare independently of key order.
    - An excerpt whose only credential is in its ingredient (the source) → `derived_unbound`, never valid. Unrelated content with the same ingredient gets the same result.
    - An excerpt with its own credential: valid. A compilation finds the source two levels deep.
    - After a withdrawal in the source: an excerpt or compilation without its own credential → `revoked`. An excerpt with its own credential for a person still consenting stays valid.

14. **Video review regressions** (an automated AI code review of the video code, 26 November 2026; not an independent audit). Spec 9.4 now applies per level:
    - A compilation of a valid excerpt whose source is revoked → `derived_unbound`, not `revoked`.
    - Own credentials all valid but counts disagree, with a revoked source → `count_mismatch`.
    - An excerpt manifest on other bytes, with a revoked source → hard binding failure.

15. **Reading the C2PA `uuid` box** (repository copy for video, spec 9.3; layout from C2PA 2.5 Appendix A.5):
    - The manifest store is extracted after the header, purpose and offset; trailing padding is dropped.
    - A C2PA `uuid` box with purpose `merkle` before the manifest box is skipped.
    - A `uuid` box too small for its UUID is never read beyond.
    - Another UUID, only another purpose (`update`), a payload that is not JUMBF, box sizes beyond the file or below their header, and random bytes give `null`, never an error.
    - Not supported: the update workflow, where the active manifest is in an `update` box.

**Findings fed back into the spec:**

- Decoy indexes must never be assigned (§5.3).
- The status list credential needs explicit checks: issuer, `id`, purpose and freshness (§9.1).

### Part 2: 127 of 127 checks pass (121 without macOS `sips`)

- Other image and video formats: PNG, WebP, TIFF, GIF, AVIF, SVG, MOV and AVI (and HEIC and PDF where macOS `sips` can make them) each give a valid credential, with the hard binding of the first pass (spec 7.2). WebP needed a fix: RIFF pads a chunk of odd length with one byte, so a manifest one byte shorter gave the same file size but a different hash. The producer now compares the hard binding itself and grows the manifest by one byte when needed. (Prompted by a remark from a C2PA implementer on Discord, 27 November 2026.) WebM and MKV are not supported by c2patool 0.29 ("type is unsupported"); such video must be converted, for example to MP4, before step 1.
- The verifier's check with `asset_compared` (spec 7.2 step 2, `VerifierAssetCheck`): the producer hands over the first-pass file, and the verifier validates its hard binding with c2patool and compares it with the `signer_payload`. This passes for every format above, and one changed byte in the media data is caught. The original file would not do for TIFF, WebP, AVIF, AVI or MOV, because inserting the manifest changes hashed bytes.
- Formats and settings probed outside the test suite (28 November 2026), all with c2patool 0.29: every image and video format that c2pa-rs 0.92.1 lists was tried, except JPEG XL (no encoder available here). DNG (as TIFF), M4V and MP4 with `faststart` (`moov` at the front) also gave a valid credential. SVG first failed: it stores the manifest as base64 text, so a pad character is not a file byte. The producer now scales its padding step by the ratio it measures. A file that already had a manifest also works (the earlier manifest becomes an ingredient). A remote manifest URL is written into the asset's XMP (`dcterms:provenance`), which the hash covers: the same URL in both passes gives the same hard binding (JPEG), a different URL a different one. This is why spec 7.2 step 1 forbids a URL that depends on the manifest.
- Tool versions (28 November 2026): c2patool 0.26.0 (c2pa-rs 0.70) and 0.28.0 (c2pa-rs 0.91) were built from crates.io and crossed with 0.29.0 (c2pa-rs 0.92), first pass with one version and final signing with the other, in both directions.
  - 0.28 against 0.29: the same hard binding for every format.
  - 0.26 against 0.29: the same for JPEG, PNG, GIF, WebP, AVIF, HEIC, MOV and AVI. Different for TIFF (0.29 excludes the 4-byte directory entry separately and places the manifest elsewhere), SVG (0.29 declares the C2PA namespace on the root element) and MP4 (0.29 also excludes `free` and `skip` boxes). PDF cannot be signed by 0.26 or 0.28 at all.
  - JPEG, PNG and GIF kept the same hash even though the 0.29 manifest was about 45 KB larger. The producer now accepts a matching hard binding at any size, instead of insisting on the reserved size.
- Thumbnails (spec 7.3, decision B26, `VerifierAssetCheck::thumbnails`): c2pa-rs adds a claim thumbnail and, for the source file, an ingredient thumbnail by default, under one setting. The prototype's `C2paTool` turns that setting off, so the producer writes no thumbnails; a claim thumbnail would have to be supplied by the producer itself (tried by hand: with the setting off, a `thumbnail` in the manifest definition gives only `c2pa.thumbnail.claim`). The verifier refuses a first pass signed with c2patool's default settings (ingredient thumbnail), and one whose source already had a manifest with thumbnails: the producer adds none, but the ingredient's manifest keeps them. Removing them needs C2PA redaction, which c2patool does not offer.
- Asset metadata outside the manifest (spec 7.3, decision B24, `AssetMetadataCheck`): the verifier reads every tag ExifTool finds in the first-pass file, skips the C2PA Manifest itself, and refuses anything not on the allowlist. A JPEG straight from PHP's GD encoder is already refused: GD writes a comment block with its name, which is free text. With all metadata removed before the first pass, the file passes. So does a file with orientation, software, a studio's rights and *Model Release Status*. A serial number, location, recording time, caption, person shown, keyword, creator contact, embedded thumbnail and an arbitrary vendor property (`xmpMM:DocumentID`) are each refused, as is a PNG text chunk. A copyright notice that contains a depicted person's name is refused; the verifier passes the names it knows. Video in BMFF (spec 7.3, v0.33): an MP4 with video and audio and a MOV pass with metadata removed and zero times, and so does ffmpeg's encoder name. Refused: a creation time (in `mvhd`, `tkhd` and `mdhd`), a location in `udta`, a title, a subtitle track, a timecode track, and a handler name with a depicted person's name. QuickTime's per-track data handlers (`url`, `alis`) are technical. The allowlist covers JPEG, PNG and BMFF. In other formats (AVI, WebP, TIFF, HEIC, ...) the container's own groups are not on it, so the check fails closed, as spec 7.3 requires when the verifier is unsure. A file ExifTool cannot read completely (a warning or error) is refused too.
- Inside the first-pass manifest (spec 7.3, 5.2; found through the traceability matrix): `VerifierAssetCheck::manifestContents` refuses the IPTC/PLUS properties that spec 7.3 lists (such as `plus:ModelReleaseID` and `plus:MinorModelAgeDisclosure`) in any assertion of any manifest, and the name of a depicted person in any value, such as `dc:creator` in `cawg.metadata` or an ingredient's title. A `cawg.identity` assertion is not examined: its content sits inside a signature. `claimThumbnail` extracts the active manifest's claim thumbnail with c2patool and holds it to the same allowlist as the asset, so a thumbnail with a GPS location is refused. `whollySynthetic` refuses a first pass whose `c2pa.created` declares wholly generated content. `AssetMetadataCheck` now asks ExifTool for both group levels (`-G0:1`), because JSON assertions inside the manifest appear as `JUMBF:JSON` and were otherwise read as asset metadata. A custom claim thumbnail needs a manifest file next to it: c2patool resolves resources relative to the manifest file, so `C2paTool::sign` writes one in that case.
- Code values in the content (spec 7.3, decision B42, `VisibleCodeCheck`): the verifier reads QR codes and barcodes in the first-pass file with `zbarimg` (from [zbar](https://github.com/mchehab/zbar)), in every frame of a video extracted with ffmpeg, and refuses when one contains a code value it served for the session. A code value shown as text is not found by software; that part of the check is the verifier's own look at the file. The gate cases are skipped when zbarimg is missing.
- A change to the asset after the first pass, such as a watermark applied too late, makes the producer refuse to embed, with an error that says the asset or settings differ from the first pass.
- Review regressions (automated AI review, 28 November 2026):
  - A hard binding with exclusions beyond the manifest store (`assertion.dataHash.additionalExclusions`, `assertion.bmffHash.additionalExclusions`, which C2PA reports only as information) is rejected, both in the verifier's check and in validation, where it gives `binding_mismatch` (spec 9.1 step 4). The excluded bytes are not covered by the hash. c2patool cannot write such exclusions, so the test changes the validation result.
  - When `pad1` alone cannot reach the reserved size, because the CBOR text header grows by one byte at lengths 24, 256 and 65536, the producer adds an empty `pad2`. A credential with an empty `pad2` is valid.

Real JPEGs with real C2PA manifests:

- One verifier with two persons: valid. Two verifiers (`model_release` and `model_release__1`): `multiple_credentials`.
- An update manifest added with `c2patool --update` (C2PA 2.5 §11.3.3), content unchanged: still valid, also after two updates in a row. The credential is read from the content manifest, the first standard manifest behind the updates (spec 9.1). One changed image byte after the update: `assertion.dataHash.mismatch`. Not covered: a claim time stamp is not read through update manifests, so a credential from a suspended verifier is then treated as having no time stamp (fails closed).
- The same image signed again with a new manifest: still valid (decision B2).
- A credential of another image: `binding_mismatch`.
- One changed byte in the image: `assertion.dataHash.mismatch`, reported by C2PA.
- Recompression or cropping with an ordinary image library (GD): the manifest is lost entirely → absent.
- Withdrawal: revoked.
- No internal person reference anywhere in the manifest store.
- A `cawg.metadata` assertion with a PLUS model release status next to the credential (spec 8.1):
  - c2patool carries it, and the result comes from the credential only, whether the status matches (`MR-UMR`) or contradicts (`MR-NON`).
  - The content is the example from `spec/examples/metadata-plus.json`.
  - Review regressions (automated AI review, 27 November 2026):
    - The assertion is a created assertion in a JSON box, as CAWG Metadata 1.1 requires. Before the fix the prototype wrote CBOR.
    - A declared `MR-UMR` without any credential → `absent`.
    - An MP4 with `cawg.metadata` and consent references is valid, with the hard binding of the first pass.
    - Extra assertions that are not a list of definitions are refused; the assertion kinds of an unsigned file are an error, not two empty lists.
- In the real manifest, `cawg.consent` is a created assertion, as the consent draft requires, and the model release assertions are gathered assertions (C2PA 2.5 10.2.2). c2patool gathers custom assertions by default, so the prototype marks `cawg.consent` as created.
- A credential with a `cawg.consent` reference: valid. The reference labels match the labels `c2patool` assigned, and the references have type `permission_record`.
- Declared through `c2patool --create trainedAlgorithmicMedia` → `synthetic_conflict`. The same credential with `digitalCapture` → valid.
- Security review regressions:
  - `c2patool` output without `validation_results`, or with state `Invalid` and no listed failure → fails closed.
  - `c2pa.hash.data` without `alg` → the claim's `alg` applies.
  - An upload that is not an image → `absent`, no exception.
  - Not covered by a test: `c2patool` now writes stderr to a temporary file, so a long error output can no longer block the process.

**Findings:**

1. **Salted hashed URIs.** C2PA implementations add a random salt to each assertion. A hashed URI to the hard binding therefore cannot be known before signing, except through c2pa-rs library hooks. The spec now binds to the hash value inside the hard binding instead (spec v0.2, decision B2 in `DECISIONS.md`). The same problem applied to `bound_credential`; decision B4 solved it with a label plus a hash of the credential. Decision B21 (spec v0.27) replaced that with `record`, a relative JUMBF URI without a hash: the claim already lists the assertion with its hash.
2. **Edits lose the manifest.** Ordinary editing tools drop the manifest altogether, so after an edit there is nothing left to validate. Recovering the manifest needs a soft binding (watermark or fingerprint) plus a manifest repository. That is still out of scope.
3. **Byte strings.** `c2patool` builds assertion CBOR from JSON, so byte strings become base64 text. The spec now allows that for `signature` (spec 7.1).

**Soft binding** (spec 9.3, decision B3):

- The signed original with a soft binding: valid.
- A recompressed or cropped copy without a manifest: the manifest is recovered from the repository → `recovered_unbound`. It is never valid, and it gives no effective statement.
- An unrelated image: nothing found.
- A forged soft binding on other content (collision): at most `recovered_unbound`, never valid.
- After withdrawal: the recompressed copy is found and reported `revoked`. Another person of the same verifier stays valid.
- The repository saw only `alg` + `value` queries, never the asset.

`TestPhash` distances measured over 10 test images: recompression 0–2, 10-pixel crop 2–12, unrelated image ≥ 26 (threshold 14). This says nothing about real-world robustness; that comes from a listed algorithm.

A further finding: for JPEG the sidecar manifest's hard binding hash equals the embedded one (both cover the same bytes). The same credentials therefore serve the published file and a sidecar. Measured for eight formats: JPEG, PNG and GIF give the same hard binding in a sidecar; TIFF, WebP, AVIF, AVI and MOV do not. For those formats the repository copy must be extracted from the published file (spec 9.3).

**Video** (spec 7.1, 7.2, 9.4, decisions B6, B7), on generated test-pattern video:

- MP4 without reserved space: the producer refuses, because the hard binding would change once the credentials are added.
- MP4 with reserved space: valid, with zero-only padding in the final manifest.
- Credentials of another video → `binding_mismatch`. One changed byte in the video data → `assertion.bmffHash.mismatch`.
- Padding carrying a value in a real MP4 → `malformed`.
- An excerpt made with ffmpeg has no manifest. With the signed source as ingredient only → `derived_unbound`. With its own credential → valid. After a withdrawal in the source, the first → `revoked`, the second stays valid.
- DASH: the hard binding is a Merkle tree, with no single hash. Init segment plus media segments: valid. One changed byte in a segment → `assertion.bmffHash.mismatch`.
- Video review regressions:
  - An output directory that would overwrite the input segments: refused, and the input stays intact. Before the fix, the producer deleted the input.
  - Fragmented signing without a digital source type: refused. Before the fix, it defaulted to `digitalCapture`, which hid synthetic content from the synthetic check.
  - A missing media segment: not valid. Before the fix, a failed fragment validation that listed only the accepted test-certificate code counted as valid.
  - DASH with 30 segments and two persons: valid. The reserve now grows per segment, for implementations that store a full row of Merkle hashes. `c2patool` stores only the root, so this test would probably also have passed before the change.
  - An ingredient manifest without a C2PA validation success: ignored.
  - A tampered excerpt with a revoked source: the C2PA failure stays the result.

**Findings:**

4. **BMFF hashes depend on the manifest size.** Box positions are part of the hash, and in a non-fragmented MP4 the chunk offsets inside `moov` change too. Two manifests of exactly the same size give the same hash. This led to the reserved-size procedure (decision B6), the same mechanism the CAWG identity assertion uses.
5. **Fragment mode.** `c2patool … fragment` validates the init segment together with its segments, but prints no detailed assertion store. `C2paTool::readFragmented()` combines the detailed store of the init segment with that validation outcome. On failure it reads failure codes from c2patool's text output, which is fragile.

**Soft binding for video** (spec 9.3), on generated test-pattern video:

- The soft binding has one block per second, each with a `timespan` scope (C2PA 2.5 §16.3.7). The signed video is valid.
- The repository copy is the manifest store extracted from the published video (`C2paProducer::repositoryCopy()`, `BmffManifest`). It carries the credentials' hard binding. A separately signed sidecar would not, because for BMFF the embedded manifest shifts the boxes. For JPEG the copy is likewise extracted from the published file's APP11 segments (`JpegManifest`), so the repository holds the same manifest as the file (spec 9.3), not a separately signed sidecar.
- A re-encoded copy without a manifest → `recovered_unbound`. A three-second excerpt from the middle is traced to its source → `recovered_unbound`. An unrelated video → nothing found.
- A 12-second upload sends exactly 4 fingerprints, sampled evenly over the whole video.
- After a withdrawal: the excerpt without a manifest is found and reported `revoked`.
- Review regressions (an automated AI code review of this code, 26 November 2026; not an independent audit):
  - Five seconds of other footage in front of a published video: still traced. Before the fix, only the first four seconds were sampled.
  - An unrelated video that opens with the same black frame as a revoked video: that one frame does match, but one matching interval is not enough (spec 9.3), so it is not reported `revoked`.
  - An upload that is not a video: `absent`. A missing ffmpeg is now an error instead of a silent skip.
  - A soft binding without values: refused.

The fingerprints are `TestPhash` values of video frames extracted with ffmpeg: one per second for the producer, at most four spread over the upload for the validator. Test patterns change little over time, so this shows the mechanism, not the robustness of a real video fingerprint. The `uuid` box layout follows C2PA 2.5 Appendix A.5.

**Limit of the synthetic rule:** it only works on what the manifest *declares*: an AI-generated image whose manifest says `digitalCapture`, or that has no manifest, is not detected (see the threat model, section 5a).
