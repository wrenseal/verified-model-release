# Security and privacy self-review: Verified Model Release


> **Note for this copy.** This review was written against an earlier version of the specification. It refers to working notes in Dutch (the threat model, the attack analysis and the full decision record) that are not part of this copy. The decisions are summarised in [`DECISIONS.md`](../DECISIONS.md). The findings were addressed in later versions; see the decisions referenced in each finding.
**Scope.** `spec/verified-model-release.md`, version 0.28 (working draft), as of 3 December 2026. The review also covers the companion documents the spec relies on: the threat model (`docs/probleem-en-dreigingen.md`), the attack analysis (`docs/aanvalsanalyse.md`), the design decisions B1–B22 (`docs/besluiten.md`), the requirements for verifiers (`docs/verifier-requirements.md`) and the prototype description (`prototype/README.md`). It does not review the prototype code itself.

**Nature of this document.** This is a self-review, written from inside the project. It is not an external audit, and it is no substitute for one. It does not change the spec. Where it suggests a change, the suggestion is part of a finding (section 3) and still needs a decision.

**Method.**

1. The W3C *Self-Review Questionnaire: Security and Privacy* is answered question by question for this specification (section 1). The questionnaire was written for web platform features. Many of its questions assume a browser, an origin and script. Where a question does not apply to a data format that is carried inside media files and validated offline, the answer says so.
2. A LINDDUN privacy threat analysis (section 2) lists the actors and data flows, and then goes through the seven LINDDUN threat categories one by one.
3. Gaps are collected in a ranked findings list (section 3). Each finding is checked against the attack analysis and the decisions. A finding that those documents already cover is marked **already known**, with a reference.

Every claim about the spec cites a section (§) or decision (B) that exists in v0.28 or in `docs/besluiten.md`. Where the spec text does not settle a point, the review says "unclear in spec" and lists it as a finding. Threat identifiers D1–D19 and attacker identifiers A1–A7 refer to `docs/probleem-en-dreigingen.md`. K, H, M, L, C, W and G identifiers refer to `docs/aanvalsanalyse.md`.

**Sources.**

- W3C, *Self-Review Questionnaire: Security and Privacy*, W3C Group Note, 18 April 2025: <https://www.w3.org/TR/security-privacy-questionnaire/> (dated version <https://www.w3.org/TR/2025/NOTE-security-privacy-questionnaire-20250418/>).
- LINDDUN privacy threat modeling, threat types: <https://linddun.org/threat-types/>, and threat trees: <https://linddun.org/threat-trees/>.
- W3C Bitstring Status List 1.0, §6.5 on decoys: <https://www.w3.org/TR/vc-bitstring-status-list/#decoy-values>.
- C2PA Technical Specification 2.5 and CAWG specifications, as cited in the spec itself.

---

## 1. W3C Self-Review Questionnaire

The questions below are in the order of section 2 of the questionnaire: 1.1 here is question 2.1 there, and so on. The wording is shortened. In the questionnaire, "origin" and "first party" refer to a website. Here the nearest equivalents are the **validator** (a platform or other relying party that reads the asset) and the parties it talks to.

### 1.1 What information does this feature expose, and for what purposes?

The assertion exposes an aggregate statement about one asset. It says that *n* of *N* depicted persons were checked by a named verifier, that all of them were at least 18 or 21 at the time of recording, the intersection of their consent scopes, the weakest identity assurance and the weakest subject binding among them, the issuance day, and a random status list index (§5.1, §5.2, §5.3, §10). The purpose is to let a relying party decide whether it may publish or use the asset, without learning who is depicted (§1, §4).

- *To the validator, information it cannot easily determine itself:* the age threshold, the consent scope and the identity of the verifier.
- *To third parties:* the status list host and any mirror learn only that a validator fetches the whole list on a schedule (§9.1). A manifest repository learns soft binding values when a validator queries it (§9.3). The verifier learns nothing at validation time.
- *Potentially identifying information already accessible:* the image content itself, and any metadata outside the manifest. The spec does not address either (§10, "Not addressed"). Metadata outside the manifest is a gap; see finding F1.

### 1.2 Do features expose the minimum amount of information necessary?

Mostly yes, by explicit design. The credential has a closed set of properties. `id`, `evidence`, `termsOfUse` and similar fields are forbidden (§5.1, §5.2). Dates are truncated to the day (§5.1). Vocabularies are closed and small (§6). There are no per-person entries (§4 principle 1, B1). The credential carries no time stamp of its own (§5.4 item 4). The protected header is restricted and the unprotected header must be empty (§5.4 item 5, B17). Two items exceed the strict minimum. The first is `depictedPersons` next to `depictedPersonsTotal`: in this version the two must be equal (§5.2, §9.2), so the second number adds nothing. The second is `minimumAge`, `identityAssurance` and `consentScope`, which can stay the same for one person; §10 mitigates this with a SHOULD to state the lowest values. That mitigation sits in a non-normative section (finding F13). The weak point is not the credential but the rest of the manifest and the asset (findings F1, F2, F4).

### 1.3 Do features expose personal information, PII, or information derived from either?

The credential holds no direct identifiers. But it is attached to an image in which the person is usually recognisable. Read together with that image, it states facts about an identifiable natural person: an age bracket (≥ 18 or ≥ 21), the uses that person consented to, and that a named verifier holds their identity. §10 treats only the verifier's register as personal data. The review thinks the credential in combination with the image is very likely personal data as well, and in an adult context possibly special category data. That would make platforms and repositories that process it controllers (finding F8). The status list holds no personal data as such, but a flipped bit in a single-person asset reveals a withdrawal (§10, "Assets with one person").

### 1.4 How do the features deal with sensitive information?

The most sensitive information, identity documents and the link between persons and assets, never enters the asset (§1, §4, §7.3). It stays in the verifier's register, which §10 recognises as likely Art. 9 GDPR data needing a DPIA. `docs/verifier-requirements.md` C.1–C.4 sets access rules, separation of documents from the link, retention and who may inspect. The verifier also handles explicit media during the check: the first-pass file, photo originals, video excerpts and selected full originals (§7.2 step 2, §7.4). The spec forbids keeping originals and excerpts after the check (§7.4). It says nothing about the first-pass file, about copies the auditor receives, or about how these files are transferred (finding F3).

### 1.5 Does exposed data carry related but distinct information that may not be obvious?

Yes, in several ways:

- The verifier's DID, especially a `did:web` domain, can reveal the region or market the verifier serves. That narrows the anonymity set (§10, "Small verifiers"; D7).
- `subjectBinding` `present_at_recording` reveals that an agent of the verifier was physically at the shoot.
- The issuance day is close to the recording day for the session code route, because hashes must arrive within 6 hours (§7.4). That is a recording-date hint the spec otherwise keeps out (§5.2, B8 point 5). The hint is at day granularity and shared across a session, which §10 accepts.
- The bare presence of an `org.example.vmr.model_release` assertion signals that the asset belongs to a category where releases are checked.
- Combinations of values within one verifier act as a fingerprint (M1, already known).

### 1.6 Do features introduce state that persists across browsing sessions?

Not in the browser sense. The credential is persistent state in the file itself, by design, and travels with every copy. Validators keep cached copies of DID documents, status lists and trust lists, retrieved on a schedule and not per asset (§9.1). None of these caches holds per-asset or per-person state. The status list index is a persistent, unique value per asset (see 2.13).

### 1.7 Do features expose information about the underlying platform to origins?

Not applicable. The specification defines a data format and validation rules, not an interface between a page and a user agent.

### 1.8 Does this specification allow an origin to send data to the underlying platform?

Not applicable, for the same reason.

### 1.9 Do features enable access to device sensors?

No. The session code route (§7.4) involves a camera recording a code value, but that is the producer's own equipment outside any user agent. The spec defines no sensor API.

### 1.10 Do features enable new script execution or loading mechanisms?

No. The JSON-LD context is a data document (§5.1, §12 issue 1). Nothing in the format is executable.

### 1.11 Do features allow an origin to access other devices?

No.

### 1.12 Do features allow an origin control over a user agent's native UI?

No. §9.2 recommends that a user interface show only the effective statement, not the credential. That is guidance for implementers, not a control surface.

### 1.13 What temporary identifiers do the features create or expose?

The credential deliberately has no identifier per person and no `id` (§5.1, §5.2). It does contain one value that is unique per asset: the pair `statusListCredential` plus `statusListIndex`. It is random and fresh per asset (§4 principle 3, §5.3 item 1). It is not temporary: it is identical in every copy of the asset, so it can be used to track how one asset spreads across platforms. Content fingerprints already allow this, so the added exposure is small. It is still worth stating in §10. A per-asset watermark payload used as a soft binding has the same character (§9.3). There are no per-person identifiers to rotate.

### 1.14 How does the specification distinguish first-party and third-party contexts?

The browser notion does not apply. The nearest equivalent is the separation of roles. The validator reads the asset. The verifier, status list host, trust list operator and manifest repository are third parties, and the spec keeps each of them from learning which asset is being looked at:

- no per-asset status request (§9.1);
- retrieval on a schedule, not on encounter (§9.1);
- no per-asset trust list query, and no claim time stamp sent to a registry (§9.1);
- `byBinding` rather than `byContent` queries, and a repository not run by the verifier (§9.3).

A generic `cawg.consent` consumer that does not know these rules is not bound by them (finding F7).

### 1.15 How do features work in Private Browsing or Incognito mode?

Not applicable as such. The closest concern is that validation is meant to be "private by default". No step of validation contacts any party in a way that depends on the asset (§9.1), so validation behaves the same whether or not the validator is in a privacy mode.

### 1.16 Does the specification have both Security and Privacy Considerations sections?

Yes: §10 (privacy) and §11 (security). Both are marked non-normative, yet §10 contains RFC 2119 keywords, such as "A verifier SHOULD state the lowest value" and "Producers SHOULD ask for one fixed set of values". Whether these bind anyone is therefore unclear (finding F13). §11 contains no such keywords. §12 lists open issues honestly.

### 1.17 Do features enable origins to downgrade default security protections?

No browser protections are involved. Within the format, the spec closes several downgrade paths:

- a credential claiming a higher level than the trust list permits is `untrusted_issuer` (§9.1 step 3, B10);
- a hard binding with extra exclusions is a mismatch (§9.1 step 4);
- the `producer_declared` level was removed (§11, B16);
- an unavailable status list never yields "valid" (§9.1 step 6, §11).

The remaining downgrade lever is the validator's own choice of trust lists and freshness policy, which the spec leaves to the validator (§9.1).

### 1.18 What happens when a document using the feature is kept alive in BFCache?

Not applicable. No document lifecycle is involved.

### 1.19 What happens when a document using the feature gets disconnected?

Not applicable in the browser sense. The offline analogue is a validator that cannot reach a status list. The result is `status_unavailable`, and the asset does not have a valid verified model release (§9.1 step 6, §9.2, §11).

### 1.20 Does the spec define when and how new kinds of errors should be raised?

Yes. §9.1 defines an ordered list of status codes, of which the validator reports the first failing step: `credential.malformed`, `credential.signature_mismatch`, `untrusted_issuer`, `binding_mismatch`, `credential.expired`, `revoked` and `status_unavailable`. §9.2–§9.4 add `multiple_credentials`, `count_mismatch`, `synthetic_conflict`, `recovered_unbound`, `derived_unbound` and `consent_reference_mismatch` (§8). One inconsistency was found. For an issuer whose DID document the validator does not hold, §9.1 says the result is `status_unavailable`. But DID resolution is step 2, whose failure code is `signature_mismatch`, and it comes before the trust check in step 3 (finding F11).

### 1.21 Does the feature allow sites to learn about use of assistive technology?

No.

### 1.22 What should this questionnaire have asked?

For formats like this one, which are embedded in long-lived media and validated by many parties, the questionnaire could ask:

- Does any value stay the same for one person across artefacts?
- Do status or revocation updates reveal which artefacts belong together, when successive versions are compared?
- Does validation make any network request triggered by encountering an artefact?
- What happens to copies already distributed when a person withdraws consent?
- Do the outer containers (here: C2PA claim signatures, thumbnails, EXIF/XMP) undo the minimisation of the inner format?

The spec addresses the first three well. The last two lead to findings F1, F2, F4 and F5.

---

## 2. LINDDUN privacy threat analysis

### 2.1 Actors

| Actor | Role in the spec | Knows about the depicted person |
|---|---|---|
| **Depicted person** (P) | Is checked, consents, may withdraw (§3, §5.3 items 4 and 7). | Everything. |
| **Producer** | Claim signer; prepares `signer_payload`, supplies the first-pass file, shot list and originals; keeps the originals (§3, §7.2, §7.4). | Identity, having met P (threat model §2). |
| **Verifier** | Issuer of the credential; runs the session code service and the status list; keeps the register (§3, §5.3, §7.4, §10). | Identity, documents, and which assets belong to P. |
| **Validator / consumer** | Platform or relying party that validates (§9). | Only what is in the file. |
| **Distribution platform** | Usually a validator; may re-sign with an update manifest (§9.1, B19), or make derived assets (§9.4, B7). | What is in the file, plus uploader account data outside the spec. |
| **Status list host / mirror** | Publishes the verifier's `BitstringStatusListCredential`; often the verifier itself (§5.3, §9.1 step 6). | Nothing per person; sees scheduled fetches. |
| **Trusted-verifier list operator** | Publishes a signed list of verifiers with status, levels and keys (§9.1 step 3, B10). | Nothing about P. |
| **Auditor / certification body** | May request originals from the producer and evidence from the verifier (§7.4, `verifier-requirements.md` G.2). | Whatever it requests in an audit. |
| **Manifest repository** | Holds registered manifests and answers soft binding queries (§9.3). | Manifests, including thumbnails; the soft binding values queried. |
| **CAWG consent authority** | Not used. §8 points `uri` at the shared status list instead of a per-participant authority, and the rationale in §8 explains why a per-participant record is avoided. A producer may add other consent references outside this specification (§8 step 1, §12 issue 7). | Nothing in this design. |

### 2.2 Data flows

| # | Flow | Content | Spec |
|---|---|---|---|
| F-a | P ↔ verifier | Identity proofing, age, consent per scope, withdrawal | §1 (out of scope), §5.3 items 4 and 7, `verifier-requirements.md` B, D |
| F-b | Producer ↔ verifier (session) | Code values served; hashes of originals sent within 6 h (7 days for hardware-signed devices) | §7.4 |
| F-c | Producer → verifier (per asset) | First-pass file, `signer_payload`, shot list, photo originals, video excerpts, selected full originals | §7.2 step 2, §7.4 |
| F-d | Verifier → producer | Secured credential | §7.2 step 3 |
| F-e | Producer → public | Asset with manifest: model release assertion, optional `cawg.consent` reference, optional `cawg.metadata`, claim signature, thumbnails, metadata outside the manifest | §7, §8, §8.1 |
| F-f | Producer → repository | Manifest store, soft binding | §9.3 |
| F-g | Validator ← status host / mirror | Whole status list, on a schedule | §5.3, §9.1 |
| F-h | Validator ← verifier's DID host | DID document, on a schedule | §9.1 |
| F-i | Validator ← trust list operator | Whole signed list, or scheduled TRQP queries per verifier | §9.1 |
| F-j | Validator → repository | A few soft binding values, `byBinding` | §9.3 |
| F-k | Auditor ↔ producer, verifier | Originals in full, register evidence | §7.4, `verifier-requirements.md` G.2 |
| F-l | Platform → derived asset / update manifest | New manifest, possibly a new credential requested from the verifier | §9.1, §9.4, B7, B19 |

### 2.3 Linking

*Associating data items or user actions to learn more about an individual or group* (LINDDUN).

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| Same status index across a person's assets | F-e, F-g | Random index per credential, never derived from person, producer or time; ≥ 131,072 entries; no partitioning by person, producer or asset (§5.3 items 1–3; D4) | low | — |
| Revocation pattern: P's bits flip together | F-g, successive lists | Fixed schedule, decoys, optional spreading chosen by P (§5.3 items 5 and 7; §10; B8; B17) | **medium-high** (already known: H4) | Unlinkable revocation needs cryptography without a profile (§12 issue 3) |
| Reinstatement pattern: bits flip back together | F-g | Reinstatement permitted (§5.3 item 6). Unclear in spec whether decoys ever flip back, or whether reinstatements are spread | medium | Finding F10 |
| Same verifier DID across a person's assets | F-e | Verifier is shared with all its clients; §10 warns about small verifiers | medium (already known: D7) | Depends on verifier size; organisational |
| Stable attribute values (age 18/21, assurance, scope) | F-e | §10 SHOULD: lowest values and one fixed set per producer; `verifier-requirements.md` E.4 | medium (already known: M1) | Normative status of §10 (F13); scope bundles not adopted (M1) |
| Issuance timing | F-e | `validFrom` truncated to the day (§5.1); no credential time stamp (§5.4 item 4) | low | §10 accepts that one session shares a day |
| Claim time stamp precision | F-e | Not addressed. Producers SHOULD obtain one (§9.1). It is per asset and not shared across a person's assets | low | — |
| Claim signer certificate stable across a producer's assets | F-e | Not addressed. §7.3 covers assertions and ingredient manifests, not the claim signature | **high** for people producing alone | Finding F2 |
| EXIF/XMP/IPTC outside the manifest (camera serial, GPS, owner, capture time) | F-e | Not addressed. §7.3 is scoped to the manifest; §7.2 step 1 only requires such metadata to be final before the first pass | **high** | Finding F1 |
| Thumbnails in claim or ingredients | F-e, F-f | §7.3 forbids identifying information in any assertion or ingredient manifest. Thumbnails are not named | medium | Finding F4 |
| Ingredient manifests carrying the source credential | F-e, F-l | Producer SHOULD publish a redacted manifest (§7.3); link via ingredient is the producer's choice (B7) | low (content links anyway) | — |
| Soft binding values | F-f, F-j | Watermark payload random per asset, not derived from person, producer, time or manifest; repository not run by the verifier; few values per query (§9.3; D19) | low | — |
| Consent reference | F-e | `uri` is the shared status list URL; `record` is a relative JUMBF URI with no hash (§8 step 2; B21) | low | — |
| Platform-added update manifests (uploader account, platform IDs) | F-l | Not addressed. Validators ignore assertions in update manifests (§9.1), but their content is still public | low-medium | Finding F16 |
| Per-asset unique pair (`statusListCredential`, `statusListIndex`) | F-e | By design per asset (§4 principle 3) | low | Mention in §10 (see 2.13 above) |
| Padding length and byte-versus-text encodings | F-e | Padding must be zero-valued (§7.1); text forms permitted (B22) | low | Finding F14 |

### 2.4 Identifying

*Learning the identity of an individual, through leaks, deduction, or inference.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| Direct identifiers in the credential | F-e | Closed property set; no `id`, `evidence`, `name` etc. (§5.1, §5.2; D1, D2) | low | — |
| Identifying IPTC/PLUS fields in the manifest | F-e | §7.3 forbids Model Release Id, Person Shown, Person In Image (with identifiers), Model Age and Minor Model Age Disclosure; §8.1 repeats it for `cawg.metadata` | low | — |
| Face recognition from the image content | F-e | Out of scope (§10, "Not addressed"; threat model §6) | **high** (already known: §10) | Inherent; not solvable by the format |
| Claim signer certificate naming a person who produces alone | F-e | Not addressed | **high** | Finding F2 |
| GPS or owner name in EXIF/XMP | F-e | Not addressed | **high** | Finding F1 |
| Unredacted ingredient thumbnail showing a face that the final asset hides | F-e, F-f | §7.3 general rule; redaction SHOULD (§7.3) | medium | Finding F4 |
| Compelled disclosure at the verifier | Register | Register is outside the spec; GDPR and trust list requirements (§10; `verifier-requirements.md` C; D11) | medium (already known: D11) | Organisational |
| Verifier DID as a pointer to whoever holds the identity | F-e | None possible; the verifier must be named for trust (§9.1 step 3) | medium (already known: D11, A6) | — |
| Verifier logs of the session code channel (IP addresses, device data, geolocation) | F-b | §7.4 lists what goes into the register; it does not limit logs of the code and hash service | low-medium | Finding F15 |

### 2.5 Non-repudiation

*Being able to attribute a claim to an individual.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| The credential is a signed, durable statement that the person in the image was checked and consented, and it survives in copies after revocation | F-e | It names no one (§1); the signature attributes the claim to the verifier, not to P (§5.4). Revocation is visible as a bit, not as a reason (§5.3) | low-medium | Copies cannot be recalled; this is inherent |
| P cannot deny having been checked, to an adversary who also obtains the register | Register | Register access limits (`verifier-requirements.md` C.4) | medium (already known: D11) | — |
| Verifier attribution (wanted non-repudiation) | F-e | Every credential is attributable to one verifier; signing keys are on the trust list (§9.1; B5; B17) | — | Desired property, not a threat |
| A credential presented as proof of voluntariness | Platforms | `verifier-requirements.md` D.4: a credential is not proof of voluntariness | medium (already known: M6) | Consider stating it in §10 or §11 as well |

### 2.6 Detecting

*Deducing the involvement of an individual through observation.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| Status fetches triggered by viewing an asset | F-g, F-h | Scheduled retrieval for every listed verifier; no fetch on encounter; no per-index request (§9.1; M2, resolved in B17) | low | — |
| Generic `cawg.consent` consumer dereferences `uri` on encounter | F-e → F-g | Not addressed; §9.1 binds only validators of this spec | medium | Finding F7 |
| Trust list queries per asset | F-i | Whole signed list; TRQP only per verifier on a schedule; no claim time stamp sent (§9.1; B10) | low | — |
| Repository learns that an asset is being examined | F-j | `byBinding`; few values; separate operator (§9.3; §10; D19) | low-medium | — |
| Withdrawal by a single-person asset's subject becomes visible | F-g | Accepted in §10 | medium (already known: §10) | — |
| Observer sees producer traffic to the verifier's code and hash service during a shoot | F-b | None | low | Traffic analysis only; TLS assumed but not stated |
| Presence of the assertion reveals the category of content | F-e | None; inherent in a visible label | low | — |

### 2.7 Data disclosure

*Excessively collecting, storing, processing or sharing personal data.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| Verifier retains the first-pass file (the final, possibly explicit asset) | F-c | §7.4 forbids keeping originals and excerpts. Unclear in spec for the first-pass file | medium | Finding F3 |
| Originals sent to the auditor are retained, or sent insecurely | F-k | Not addressed in the spec; `verifier-requirements.md` G.2 allows the request | medium | Finding F3 |
| Producer must keep originals for as long as any credential is valid | Producer | §7.4: a condition of issuing | medium | Proportionate to the fraud risk (K2); a retention end is bounded by `validUntil` or revocation only |
| Repository keeps serving manifests (with thumbnails) after the person withdraws | F-f | Not addressed; §9.3 even relies on the repository to report `revoked` | medium | Finding F5 |
| Register contents beyond need | Register | §10; `verifier-requirements.md` C.1–C.3 | low-medium (already known: D11) | — |
| Ingredient manifests with richer internal data | F-e | Redaction SHOULD (§7.3; D9) | low | — |
| Credential plus image treated as non-personal by platforms | F-e | §10 discusses only the register | medium | Finding F8 |

### 2.8 Unawareness and unintervenability

*Insufficiently informing, involving or empowering individuals in the processing of their personal data.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| P cannot withdraw without the producer | F-a | `verifier-requirements.md` D.1: directly at the verifier, never via a producer account; D.2 maximum delay | low (already known: M6, resolved) | — |
| P does not understand the speed-versus-hiding trade-off of spread revocation | F-a | §5.3 item 7: the verifier SHALL explain, P decides | low | — |
| P is not told that withdrawal cannot recall copies, or undo `ai_training` already done | F-a | Not addressed | low-medium | Finding F17 |
| P is not involved when a credential for a derived asset is issued | F-l | §9.4 non-normative note and B7 point 4 describe issuance from the register. Unclear in spec whether P is informed, or whether `derivative_works` is required | medium | Finding F9 |
| P cannot see which assets the verifier has covered | Register | `verifier-requirements.md` C.4: access for the person | low | — |
| Persons without recognised identity evidence are excluded | F-a | Stated deliberately (§11; B10 point 6) | — (accepted) | — |
| Coercion | F-a | Not preventable; verifier speaks to P without the producer (`verifier-requirements.md` B.3, D.4) | medium (already known: M6, D17) | — |

### 2.9 Non-compliance

*Deviating from security and data management best practices, standards and legislation.*

| Threat | Where | Mitigation in the spec | Residual | Open item |
|---|---|---|---|---|
| Register as Art. 9 GDPR data without an exception or DPIA | Register | §10 names Art. 9(2) and Art. 35(3)(b); `verifier-requirements.md` C.2 | low-medium (already known) | — |
| Withdrawal harder than giving consent (Art. 7(3)) | F-a | `verifier-requirements.md` D.1 | low | — |
| Platforms and repositories process credential-plus-image without a legal basis | F-e, F-f | Not addressed | medium | Finding F8 |
| Retention of media at the verifier and auditor without a defined end | F-c, F-k | Partly (§7.4) | medium | Finding F3 |
| Non-normative section carries SHOULDs that conformance tests cannot rely on | §10 | — | low | Finding F13 |
| Divergence from the CAWG consent draft (`record` instead of `bound_actor`) | F-e | Stated openly as a proposed extension (§8; B9; B21) | medium (already known: M5) | Depends on CAWG |
| Key management best practice (hardware keys, rotation, compromise date) | Verifier | `verifier-requirements.md` E.1; §9.1 key record (B17) | low | Acceptance of keys not on the list is unclear (finding F6) |

---

## 3. Findings

Ranked high, medium, low. "New" means the review did not find the point in the spec, `docs/aanvalsanalyse.md` or `docs/besluiten.md`. Suggested handling is a proposal for discussion, not a design.

### High

**F1. Metadata outside the manifest is not covered (new).** *Addressed in spec v0.29 (decision B23).*
*What.* §7.3 forbids identifying or person-stable information "in any assertion or ingredient manifest". EXIF, XMP and IPTC blocks in the asset bytes are outside that scope. Examples are camera body and lens serial numbers, GPS coordinates, owner or artist fields, and precise capture times. §7.2 step 1 only says such metadata must be final before the first pass. The threat model raised capture dates in EXIF as a possible quasi-identifier (`probleem-en-dreigingen.md` §8, question 4), but the spec never resolved it.
*Why it matters.* A camera serial number is the same in every asset shot with that device. For a person who films themselves, it links all their assets. GPS can reveal a home address. This defeats the central promise of §1 ("does not let anyone tell whether two assets depict the same person") without touching the credential.
*Suggested handling.* Extend §7.3 to the whole published file, with a short list of fields to strip: device serials, GPS, owner/artist, and precise capture time. The verifier could check this on the first-pass file it already receives.

**F2. The claim signer can link a producer's assets, and that producer may be the depicted person (new).** *Addressed in spec v0.29 (decision B23).*
*What.* The C2PA claim signature carries the producer's X.509 certificate. Any `cawg.identity` assertion for the producer, and the claim generator information, also stay the same across all of that producer's assets. §7.3 does not address the claim signature. The spec explicitly has people producing alone in mind (§7.4 rationale; §12 issue 12).
*Why it matters.* For a solo producer the certificate subject is often their own name, and it is the same in all their assets. Every asset is then linked and probably identified, whatever the credential does. §11 already notes that validators cannot compare a DID issuer with an X.509 claim signer, but that is about self-issuance, not linkability.
*Suggested handling.* State the residual risk in §10. Point to options such as a pseudonymous or shared signing service, or a platform signing on the producer's behalf. Note that the producer's certificate is outside what this specification can minimise.

### Medium

**F3. Retention and transfer of media sent to the verifier and auditor (new).** *Addressed in spec v0.34 (decision B28).*
*What.* §7.4 forbids the verifier from keeping "original recordings or excerpts after its check". The first-pass file, which is the full final asset (§7.2 step 2), is not mentioned. Neither is retention by the auditor of originals it requests (§7.4; `verifier-requirements.md` G.2), nor any requirement on how these files are transferred.
*Why it matters.* These are likely the most sensitive files in the system: explicit, unredacted and tied to a named session in the register. Keeping them creates a breach target that the design otherwise avoids.
*Suggested handling.* Extend the no-retention rule in §7.4 to the first-pass file and to auditor copies. Add a transfer requirement (encrypted in transit, no third-party storage) to `verifier-requirements.md`.

**F4. Thumbnails are not named in §7.3 (new).** *Addressed in spec v0.32 (decision B26).*
*What.* C2PA manifests commonly carry a claim thumbnail and ingredient thumbnails. §7.3's general rule arguably covers them, but it lists only metadata fields. An ingredient thumbnail can show an unblurred or uncropped original, where the published asset hid a face, tattoo or location. §9.3 even suggests that a person compare an asset "with the thumbnail in the recovered manifest".
*Why it matters.* A thumbnail can identify a person who is not recognisable in the final asset, which undercuts the redaction SHOULD in §7.3.
*Suggested handling.* Name thumbnails explicitly in §7.3. Require that no ingredient thumbnail shows more of a depicted person than the published asset.

**F5. Manifest repositories keep distributing the depiction after withdrawal (new).** *Addressed in spec v0.34 (decision B28), differently from the suggestion: removing the thumbnail would invalidate the manifest.*
*What.* §9.3 asks producers to register the manifest store of the published asset with a repository. That store includes thumbnails and, for some formats, the whole manifest. The spec says nothing about what happens to it when the person withdraws. Deleting it would also delete the `revoked` signal that §9.3 relies on.
*Why it matters.* The person withdraws consent to depiction, yet a repository keeps serving an image of them to anyone who queries it. The tension between "remain findable as revoked" and "stop showing the person" is not acknowledged.
*Suggested handling.* State the tension in §10. Consider recommending that repositories strip or replace thumbnails of manifests whose credential is revoked, while keeping the soft binding and the credential.

**F6. Unclear in spec: are keys accepted that are in the DID document but not on the trust list? (new; related to M4, which is known.)** *Addressed in spec v0.31 (decision B25).*
*What.* §9.1 says a list records each verifier's signing keys with a start date, and that after a compromise "a validator SHALL then take the public key from the list". It does not say whether, outside a compromise, a key in the DID document but absent from the list is acceptable.
*Why it matters.* `did:web` depends on DNS and web hosting. Whoever takes over the domain can add a key to the DID document and issue credentials that validate until the list operator reacts. M4 and B17 handled key theft, not domain takeover.
*Suggested handling.* Make the list's key record authoritative in all cases. A validator would then accept only keys listed for that verifier, with the DID document used for discovery at most.

**F7. Generic `cawg.consent` consumers may fetch the status list on encounter (new; related to M2 and M5, which are known.)** *Addressed in spec v0.36 (decision B29).*
*What.* §8 puts the `statusListCredential` URL in the consent reference's `uri`. A consumer that implements only the consent draft may dereference that URI when it sees an asset. The scheduled-retrieval rule of §9.1 binds validators of this specification, not consent consumers.
*Why it matters.* Fetching on encounter tells the verifier, and network observers, when and from where an asset of that verifier is viewed. That is the leak §9.1 was written to prevent (M2). For a small verifier it narrows down who is depicted (§9.1).
*Suggested handling.* Add a sentence to §8 that consumers SHOULD apply the retrieval rules of §9.1 to `uri`, and raise it in the CAWG discussion with the `record` proposal.

**F8. The credential plus the image is likely personal data, not only the register (new).** *Addressed in spec v0.36 (§10, decision B29).*
*What.* §10 identifies the verifier's register as the point where personal data is linked, and analyses it under Art. 9 GDPR. It does not discuss the status of the credential once it is embedded in an image of a recognisable person. In that context it states an age bracket and consent scope of an identifiable natural person.
*Why it matters.* Platforms, repositories and validators may then be controllers of personal data, possibly special category data in an adult context. That affects their obligations, and whether they can lawfully keep revoked assets for the `revoked` signal (F5).
*Suggested handling.* Add a paragraph to §10 acknowledging this. The spec need not resolve it. It should not imply that only the register is personal data.

**F9. Derived-asset credentials: consent scope and the person's involvement (new; unclear in spec).** *Addressed in spec v0.36 (§9.4, decision B29).*
*What.* §9.4 (non-normative) and B7 point 4 say a verifier can issue a credential for an excerpt "at low cost" from its register. They do not say whether the source consent must include `derivative_works` (§6.1), or whether the derived credential's `consentScope` must be a subset of the source's. They also do not say whether the person is told, or whether a platform may request such credentials (B7 "Gevolgen").
*Why it matters.* Without these rules a derived credential could state a scope the person never gave for edits. The person could also be unaware of new credentials that they would have to revoke on withdrawal (§5.3 item 4).
*Suggested handling.* Require `derivative_works` in the covering consent before a derived credential is issued, and a `consentScope` no wider than the source's. Record derived credentials in the register so that withdrawal covers them.

**F10. Reinstatements and decoy direction can reveal real indexes (new; the inverse of H4, which is known).** *Addressed in spec v0.36 (§5.3, decision B29).*
*What.* §5.3 item 5 flips "unused indexes" as decoys and forbids assigning them afterwards. It does not say whether decoys ever flip back from 1 to 0. Item 6 permits reinstatement. Item 7 offers spreading only for withdrawals.
*Why it matters.* If decoys only ever go from 0 to 1, every 1→0 change in successive lists is a real reinstatement. A reversed withdrawal then flips all of a person's bits back in one publication, which shows the group again. Permanent decoys also fill the list over time, though that mainly costs capacity.
*Suggested handling.* State whether decoys may also be cleared, so that both directions are simulated (Bitstring Status List §6.5). Offer the same spreading for reinstatements as for withdrawals.

### Low

**F11. Error code for an issuer with no cached DID document (new).** *Resolved in spec v0.31 (decision B25): validators no longer read DID documents.* §9.1 says that for an issuer with no current copy "the result is `org.example.vmr.status_unavailable`". DID resolution is step 2, whose failure code is `signature_mismatch`, and it precedes step 3. Implementations will differ. *Handling:* state explicitly that a missing cached DID document yields `status_unavailable` at step 2, or reorder the steps.

**F12. M5 status is outdated (already known: M5).** *Addressed on 3 December 2026: the M5 status in `aanvalsanalyse.md` now says open (decision B31).* `aanvalsanalyse.md` M5 says the issue lapses if the CAWG pull request is adopted. The fourth round of the same document records that the pull request was closed. §8 itself acknowledges that a draft-only consumer "will not be able to interpret" the reference. M5 is therefore still open. *Handling:* update the M5 status. The spec text needs no change.

**F13. RFC 2119 keywords in a non-normative section (new).** *Addressed in spec v0.35: the two SHOULDs moved to §5.2; `spec/check-text.py` now checks this.* §10 is marked non-normative but contains SHOULDs for verifiers and producers (lowest values, one fixed set). Conformance tests cannot rely on them, and the M1 mitigation depends on them. *Handling:* move these two sentences to a normative section, such as §5.2 or §6, or remove the keywords.

**F14. Padding length and encoding choices as a small side channel (new).** *Addressed in spec v0.38 (§10, decision B31).* §7.1 forces padding to be zero-valued but leaves its length free. B22 and §7.1 let several fields be bytes or base64 text. Both choices can vary by tool, or be set on purpose by a claim signer. The claim signer can already write arbitrary assertions, so the extra exposure is small. It is a fingerprint of the producing tool rather than of a person. *Handling:* mention in §10 that a producer's tool choices are visible, and keep tool-level fingerprints out of the person-level analysis.

**F15. Logs of the session code and hash channel (new).** *Addressed in `verifier-requirements.md` C.5 (decision B31).* §7.4 lists what the verifier keeps (hashes, shot lists, code intervals). It says nothing about operational logs of the code and hash service: IP addresses, device identifiers, app location data. These logs reveal when and where shoots happen. *Handling:* add a data-minimisation line to `verifier-requirements.md` C for this service.

**F16. Update manifests and later manifests added by platforms (new).** *Addressed in spec v0.38 (§7.3, §10, decision B31).* Validators ignore model release assertions in update manifests (§9.1), and §7.3 binds only "a manifest carrying this assertion". A platform that re-signs with an update manifest (B19) can add its own assertions, such as an uploader account ID. For self-publishing persons, that ID is the same across all their assets. This is outside the producer's control. *Handling:* add a recommendation in §10 that platforms adding update manifests to such assets follow §7.3.

**F17. Limits of withdrawal are not explained to the person (new).** *Addressed in `verifier-requirements.md` B.3 (decision B31).* §5.3 item 7 requires the verifier to explain the spreading trade-off. Nothing requires it to explain the limits of withdrawal: copies already distributed stay in circulation, and consent to `ai_training` (§6.1) cannot be undone for models already trained. *Handling:* add to `verifier-requirements.md` B.3 that the verifier explains these limits when consent is given.

**F18. §1 overstates who can link a statement to persons (new; wording).** *Addressed in spec v0.38 (§1, decision B31).* §1 says "Only the third party that performed the verification can relate a statement to the persons it covers". The threat model (§2) says the producer also knows P's identity, because the producer met P. The producer also knows which assets P appears in. *Handling:* rephrase §1 to say that nothing in the statement or its status check lets anyone except the verifier, and the producer who made the asset, relate it to persons.

### Already known, confirmed by this review

These points came up again in the analysis. They are covered in the attack analysis or the decisions and are not counted as new:

| Point | Reference | Status in v0.28 |
|---|---|---|
| Revocation flips all of a person's bits together | H4; B17; §5.3 item 7; §10 | Partly mitigated; residual stated |
| Stable attribute values as a fingerprint | M1; B17; §10 | Reduced; scope bundles not adopted |
| Network traffic on encounter (DID, status) | M2; B17; §9.1 | Resolved for validators of this spec (see F7 for consent consumers) |
| Unprotected COSE header as free space | M3; B17; §5.4 item 5 | Resolved |
| Verifier key theft with `did:web` | M4; B17; §9.1 | Resolved for theft (see F6 for domain takeover) |
| Withdrawal under the producer's control | M6; `verifier-requirements.md` D.1, D.4 | Resolved organisationally |
| Watermark copied to trigger removal | L1; B17; §9.3 | Resolved (human review) |
| Stale status lists | L2; B17; §9.1 step 6 | Resolved (24 h SHOULD) |
| Old material of a then-minor | K2; B16; §5.2; §7.4; §11 | Resolved, with residual risk for the session code route |
| Face of a verified adult on another body | H2; B17; §11 | Reduced; relies on the verifier's attention |
| Same person counted twice | H1; B18; §9.2 | Resolved (one verifier per asset) |
| Consent via ingredient manifests | C7, W1; §9.4; §8 | Resolved in this spec; raised with CAWG |
| Small verifiers narrow the anonymity set | D7; §10 | Accepted residual |
| Compelled disclosure of the register | D11; §10; `verifier-requirements.md` C | Organisational |
| Face recognition from content | Threat model §6; §10 | Out of scope |

---

## 4. Summary

The credential itself is well minimised. Closed properties, day-granular dates, random status indexes, an empty unprotected header, scheduled retrieval and no per-asset queries together make the inner format hard to use for linking or identifying anyone. Revocation linkability remains the known weak point (H4).

The main new risks are in the **container around the credential**, which the spec does not yet bound:

- metadata outside the manifest (F1);
- the claim signer's certificate, which for people producing alone is a stable identifier (F2);
- thumbnails (F4);
- repositories that keep distributing a depiction after withdrawal (F5).

On the process side, the handling of media the verifier and auditor receive (F3) and the rules for derived-asset credentials (F9) need clearer text. Two "unclear in spec" points affect security directly: whether keys not on the trust list are accepted (F6), and which error code applies when a DID document is missing (F11).

---

## 5. Second LINDDUN round: changes in v0.29 to v0.50

**Scope.** `spec/verified-model-release.md` v0.50 (4 December 2026), compared with v0.28, which sections 1 to 4 reviewed. All findings F1–F18 were handled in v0.29–v0.38. This round applies the same seven LINDDUN categories to what was added since: the session code route in its current form (§7.4, B36), quarterly `validUntil` and the drawn total of decoys (B34, B35), status list URLs on the trust list (B37), the `thumbnail_present` notice (B38), and the validator details of B39–B41. Identifiers N1–N5 are new to this round. Actors and flows are those of 2.1 and 2.2, with one change: in F-g the validator now retrieves every status list that the trust list names, instead of the lists it learned from assets (§9.1, B37).

### 5.1 Per category

| Category | What changed since v0.28 | Effect | Residual | Open item |
|---|---|---|---|---|
| **Linking** | `validUntil` only at the start of a quarter (§5.1, B34) | A person's own assets no longer dominate one exact date; `docs/unlinkability.md` part A | low | — |
| Linking | Decoys from a total drawn first, in both directions (§5.3 item 5, B29, B34) | The number of changes per publication no longer reveals how many are real; part B | low | — |
| Linking | Spreading of withdrawals, with its limit stated to the person (§5.3 item 7, §10, B35) | Honest about what spreading achieves; does not change H4 | **medium-high** (known: H4) | §12 issue 3 |
| Linking | A code value must appear in every original: on a card or screen in a photo, within the first 10 seconds of a video (§7.4 route 2) | Nothing requires it to be removed before publication. A published photo or video that still shows it carries a 64-bit value shared by every asset from the same 15-minute interval, and recorded in the verifier's register | **medium** | **N1** |
| Linking | The producer's `cawg.identity` may reference `cawg.consent` (§8, §9 preamble) | Same per-producer value as the claim certificate. §7.3 already forbids one that names a depicted person; §10 discusses only the certificate | low | N4 |
| Linking | Single status list URL until full; no partitioning; URLs on the trust list (§5.3 item 3, B37) | Partitioning by producer would be visible to anyone comparing assets with the published URLs | low | — |
| **Identifying** | Session code route keeps hashes, receipt times and code intervals (§7.4) | The register now shows when each recording of a session was made, to the quarter hour. Access is limited (`verifier-requirements.md` C.4), but this adds to what compelled disclosure yields | low-medium (known: D11) | N2 |
| Identifying | A code value visible in a published asset (as N1) | Anyone who obtains the register, or a copy of its code intervals, can go from the published pixels to the session, without the credential | medium | **N1** |
| **Non-repudiation** | Hashes of every original are kept for as long as a credential is valid (§7.4) | If an original leaks, its hash ties it to a session in the register. This helps the person prove where a leak came from, and harms them if the register is disclosed | low-medium (known: D11) | N2 |
| **Detecting** | Status list URLs come from the trust list, not from assets (§9.1, B37); validators read no DID documents (B25); `uri` retrieval rule for consent consumers (§8, B29) | A new verifier's first asset no longer triggers a fetch. The detecting threats of 2.6 for status lists are closed | low | — |
| Detecting | Session code service during a shoot | Covered by `verifier-requirements.md` C.5 (logs at most 7 days, no location) | low | — |
| **Data disclosure** | No retention of originals, excerpts and first-pass files, by verifier or auditor; encryption in transit (§7.4, B28) | F3 closed | low | — |
| Data disclosure | `thumbnail_present` is reported, not rejected (§7.3, B38) | The validator learns that a forbidden thumbnail is in circulation. Nothing says what a platform does with the thumbnail it then keeps displaying or serving | low | N3 |
| **Unawareness** | The person is told the limits of spreading and of withdrawal (§5.3 item 7, `verifier-requirements.md` B.3) | F17 closed | low | — |
| Unawareness | The session code route records the times of recordings | Not among what the verifier explains to the person | low | N2 |
| **Non-compliance** | Requirements stated as SHALL in normative sections; checked by `spec/check-text.py` | F13 closed | — | — |
| Non-compliance | The producer keeps all originals for as long as any credential from the session is valid (§7.4) | Unchanged since v0.28 (see 2.7). With quarterly `validUntil` this can be years | medium (known) | — |

### 5.2 Findings

**N1. A code value can stay visible in the published asset (new, medium).** *Addressed in spec v0.51 (§7.3, §7.4, decision B42). Gate cases for QR codes in images and video; a code shown as text is audited.*
*What.* §7.4 route 2 requires each original to show a code value "on a screen or card in the scene". For photos it must be in the image, for video in the first 10 seconds. §7.3 limits metadata, thumbnails and assertions, not the pixels. Nothing tells the producer to crop or cut the code out, and the verifier's gate (§7.3) does not look for it.
*Why it matters.* The value is random and secret until served, so it identifies one 15-minute interval of one session. Every asset that shows the same value is then visibly from the same 15 minutes of the same session, and so shows the same persons. That is the link §1 says a third party cannot make from the statement. It holds for content where faces are not shown, where content-based linking would fail. Anyone with access to the register can also go straight from the image to the session.
*Suggested handling.* Add to §7.3 that the published asset SHALL NOT show a code value. Let the verifier check this on the first-pass file: it knows the code values of the session, and a machine-readable code can be detected by software. Add a gate case to `conformance/gate/` with a generated test image showing a code. Note in §7.4 that the shot list may refer to a part of an original without the code, since the excerpt that shows it goes to the verifier separately.

**N2. The register shows when recordings were made (new, low-medium).** *Addressed in `verifier-requirements.md` B.3 and C.3 (decision B42).*
*What.* §7.4 keeps, per session, the hashes, when they were received, and the intervals of the code values. Together these give the time of each recording to within 15 minutes, for as long as a credential is valid.
*Why it matters.* This is more precise than the issuance day the credential shows. It is needed for audits, so it cannot simply be dropped. Under compelled disclosure (D11) it shows the timing of a person's sessions in detail. The person is not told about it.
*Suggested handling.* No spec change. Add to `verifier-requirements.md` B.3 that the verifier tells the person what the register keeps under this route. Add to C.3 that, once no credential from a session is valid any more, the hashes and times of that session are deleted.

**N3. What a platform does after `thumbnail_present` (new, low).** *Addressed in spec v0.51 (§7.3, decision B42).*
*What.* B38 made a forbidden thumbnail a notice, not a failure. §9.3 asks platforms not to show the claim thumbnail of a revoked manifest. A thumbnail reported by the notice is not covered by that.
*Suggested handling.* One sentence in §7.3 or §10: a platform that receives this notice SHOULD NOT display or pass on the reported thumbnail, and MAY strip it by redaction in an update manifest.

**N4. §10 mentions the producer's certificate but not a producer's `cawg.identity` (new, low, wording).** *Addressed in spec v0.51 (§10, decision B42).*
*What.* §8 lets a producer's identity assertion reference `cawg.consent`. Such an assertion is the same in all of that producer's assets, like the certificate.
*Suggested handling.* In §10, "The producer's certificate": add "or identity assertion" and refer to §7.3, which already forbids one that names a depicted person.

**N5. Confirmed: no new linking through validator behaviour (no action).** The vector and validator changes of B39–B41 change results, not what a validator retrieves or sends. Recovered mode still sends only soft binding values (§9.3). A validator still fetches nothing per asset.

### 5.3 Summary of the second round

The changes since v0.28 closed most of what remained in 2.3–2.9:
- quarterly `validUntil` and drawn decoy totals for linking through values and change counts;
- status list URLs on the trust list for detecting;
- no-retention rules for data disclosure.

H4, revocation linkability, remains the known weak point.

One new risk with real weight comes from the session code route itself. The code value that proves the time of recording can end up in the published asset (N1). It is the only new way found in this round to link a person's assets from outside, and it is cheap to close: the verifier already knows the values it must look for.
