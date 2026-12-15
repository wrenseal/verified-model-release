# Verified Model Release

**Version:** 0.9 (candidate; not for production use while the namespace is a placeholder)
**Date:** 2026-12-13

> **Status.** Version 0.9 is a candidate. Every role has been tried from the text by readers without prior knowledge, and the validator rules are covered by the conformance set. From this version on, the content changes only for a reason from outside: a finding of an implementer, a list operator or a verifier, a change in C2PA or CAWG, or an error. Every change is recorded in Appendix F. Trial implementations are welcome; Appendix E lists what is still open.
>
> **Placeholders.** The namespace `org.example.vmr` and the URL prefix `https://example.org/vmr/0.1/` are placeholders. Appendix D sets out where they occur and the rules for the final namespace.

## How to read this document

*This section is non-normative.*

Section 3 gives an overview of the whole process. After that, each role finds its duties in a few sections. Section 12 lists them per role.

| If you are | Read first | Then |
|---|---|---|
| a **verifier** (issuer) | §4 the credential, §7 the verifier's procedure (§7.1 step 3 lists what it does before issuing) | §6 the requirements on the asset, which the verifier checks; §9.1 step 4 and "C2PA validation" in §9.1, for the hard binding it accepts (§7.1 step 2); §7.4 its status lists and register; §8 what a list records about it; §9.5 issuing for a derived asset; Appendix D |
| a **producer** | §7.1 constructing the assertion, including what the final manifest may change (step 4) and the audio (step 2); §7.2 its part in checking the recordings, which starts during the recording (code values, hashes within 6 hours, keeping the originals); §6 the requirements on the asset | §5 the assertion; §9.1 step 4, the exclusions a hard binding may have; §8.2 a trusted time stamp on a version 2 claim; §9.4 a watermark, embedded before the first pass |
| a **validator** or **platform** | §9 validation | §8 lists of trusted verifiers; §9.3 checking published assets again |
| a **list operator** | §8 lists of trusted verifiers | §2.2 the auditor it engages; §4.4 securing; §7.2 and §7.4 items 3 and 9, what verifiers report to it and when they need a new key or URL recorded; §9.1 how validators use a list; §10 and §11 |
| an **auditor** | §7.2 checking the recordings, including the auditor's duties; §7.4 item 10, the register | §7.1 and §7.3, what the verifier checked; §6 the requirements on the asset; §8.1 and §8.2, what a list operator does with the outcome |
| a reviewer | §1, §3 | §10 privacy and §11 security considerations; Appendix E open issues |

Appendix B shows a credential, its securing, the assertion, a status list and a list entry, and one validation step by step. Rationales and notes marked non-normative explain a choice; they add no requirement.

## 1. Scope

This specification defines the **verified model release**. It is a statement, signed by an independent third party, that the persons depicted in a specific C2PA asset were verified to be adults and gave consent for a stated scope. It also defines how the statement is carried in a C2PA Manifest, and how it is validated.

The statement **does not identify the depicted persons**. It does not let anyone tell whether two assets depict the same person. Nothing in the statement or its status check identifies the persons it covers or is designed to relate it to them, except for the third party that performed the verification; values that many assets share can still narrow this down (§10). The producer who made the asset knows who is in it anyway, because it worked with them.

This specification does not define:

- how a verifier checks age, identity or consent (the "KYC" process);
- whether an asset is authentic;
- how relying parties act on the result;
- how the producer and the verifier exchange the first-pass file, the recordings and the credentials. §7.1 and §7.2 say what is exchanged, not by which protocol.

*Non-normative:* an asset in which not every depicted person can be verified, such as one with a crowd or unverified extras, cannot have a valid verified model release (§9.2, condition 4). A live stream has no manifest while it is broadcast; only a recording of it can carry a credential.

*Non-normative:* a verified model release does not take over any duty that law places on a producer or a platform, such as keeping records of the age and identity of performers under 18 U.S.C. § 2257 in the United States, verifying age, or obtaining consent. It is evidence that a check took place, and it sits next to those duties.

## 2. Conformance and terms

### 2.1 Key words

The key words "MUST", "MUST NOT", "REQUIRED", "SHALL", "SHALL NOT", "SHOULD", "SHOULD NOT", "RECOMMENDED", "NOT RECOMMENDED", "MAY", and "OPTIONAL" in this document are to be interpreted as described in BCP 14 ([RFC 2119](https://www.rfc-editor.org/rfc/rfc2119), [RFC 8174](https://www.rfc-editor.org/rfc/rfc8174)) when, and only when, they appear in all capitals, as shown here. Sections, paragraphs and notes marked non-normative, rationales, and examples are informative.

### 2.2 Roles

A party may act in more than one role. Section 12 lists the requirements per role.

- **Verifier.** An independent party that verifies age, identity and consent of depicted persons, and issues verified model release credentials. A verifier is the *issuer* of the credential.
- **Producer.** The party that signs the C2PA claim (the claim signer). A service that signs claims on a producer's behalf takes on the producer's duties for the assets it signs.
- **Validator.** A party that evaluates the model release assertions of an asset (§9), such as a platform deciding on publication.
- **Platform.** A validator that publishes assets, or decides whether others may, on the basis of the result. It also checks the assets it publishes again (§9.3).
- **List operator.** A party that maintains a list of trusted verifiers (§8).
- **Auditor.** A party that audits verifiers on behalf of a list operator, such as the body that certified them. It may ask a producer for original recordings (§7.2).
- **Manifest repository** (in this document: *repository*). A service that keeps C2PA manifests and finds them by soft binding values (§9.4).
- **Consumer of `cawg.consent`.** A party that reads the consent references of Appendix A.

### 2.3 Terms

- **Depicted person.** A natural person who is shown in the asset, wholly or in part, whether or not the person can be recognised. A person whose face is blurred, masked, turned away or out of frame is a depicted person.
- **Verified model release credential** (in this document: *credential*). The verifiable credential defined in §4.
- **Aggregate statement.** A statement that holds for every person a credential covers, without describing any of them individually.
- **Asset.** A file or stream of digital content with a C2PA manifest store, as in C2PA 2.5.
- **Model release assertion.** The C2PA assertion that carries a credential (§5).
- **First pass, first-pass file.** The producer's first signing of an asset, made to learn its hard binding, and the file it produces. Its bytes outside the manifest store are those of the final file (§7.1).
- **Content manifest.** The standard manifest whose hard binding validates the asset's content: the active manifest, or, below update manifests, the standard manifest that their single `parentOf` ingredients lead to; found by a walk that §9.1 defines.
- **Update manifest.** A manifest in a `c2um` box, which adds information without changing the content, as in C2PA 2.5 §11.3.3 (§6.6, §9.1).
- **Status list.** The verifier's signed Bitstring Status List, in which a set bit means that a credential is revoked (§7.4).
- **List of trusted verifiers** (in this document also: *list*). A signed document of a list operator that records which verifiers a validator trusts, with their keys and status lists (§8).
- **Fresh.** A status list or a list of trusted verifiers that is recent enough for the validator to rely on; defined in §8.5.
- **Publication.** For an asset: making it available to others, as a platform does. For a status list: a signing at which bits change (§7.4 item 8).
- **Session, original recording, shot list, code value.** Terms of the verifier's check of the recordings, defined in §7.2.
- **Register.** The verifier's own record that relates each credential it issued, by status list and index, to the persons it covers and to the session and its recordings (§7.2, §7.4 item 10). It is the only place where assets can be related to persons (§10).
- **Trusted time stamp, claim time stamp.** The *claim time stamp* is the RFC 3161 time stamp on the C2PA claim signature of the content manifest. It is *trusted* when C2PA validation reports `timeStamp.trusted` for it and the claim is a version 2 claim or later (§9.1, "C2PA validation").
- **Recovered manifest.** The content manifest of a manifest store found through a soft binding, when the asset has no valid manifest of its own or none with a valid credential (§9.4).
- **Soft binding.** A watermark or fingerprint by which a manifest can be found again after it was removed, as in C2PA 2.5 §16.3.7 (§9.4).

## 3. Overview

### 3.1 The process

*This section is non-normative.*

```
 producer                        verifier                        validator, platform
 ───────────────────────────     ───────────────────────────     ───────────────────────────
 1 records a session        ──▶  checks age, identity and
   (verifier present, or         consent of every depicted
   session code values)          person
 2 edits; signs the first   ──▶  3 checks the recordings and
   pass with a placeholder         the first-pass file;
                                   issues the credential
 4 writes the credential    ◀──
   into the manifest; signs
 5 publishes or uploads     ──────────────────────────────▶  6 validates the asset
                                                                and publishes it
                                 7 on a withdrawal: sets the
                                   status bit             ──▶  8 rechecks published
                                                                assets on each new
                                                                status list
                  list operator: signs the list of trusted verifiers ──▶ validators
```

1. The producer records a session. The verifier establishes the earliest day of recording, by being present or through code values shown in the recordings (§7.2), and verifies every depicted person.
2. The producer makes every change to the asset and signs it once: the *first pass*. Its manifest holds a placeholder of a reserved size for the credential (§7.1).
3. The verifier checks the original recordings against the asset, and the first-pass file against the requirements of §6 (§7.3): no identifying metadata, one presentation, no hidden data. It then issues a credential bound to the asset's hard binding (§4, §5).
4. The producer replaces the placeholder with the credential and signs again. The hard binding stays the same.
5. The asset is published or uploaded with its manifest.
6. A validator checks the credential against a list of trusted verifiers (§8) and the verifier's status list, and the asset as a whole (§9.1, §9.2).
7. When a person withdraws consent, the verifier sets the status bit of every credential that covers them (§7.4). Decoys keep this from linking assets.
8. A platform checks the assets it publishes again against each new status list, without retrieving anything per asset (§9.3).

### 3.2 Design principles

*This section is non-normative. Decision numbers (B…) in this document refer to the editor's decision log, which is not part of this publication.*

1. **Aggregate, not per person.** A credential makes only statements that hold for *all* persons it covers. Examples: the number of persons, that all were adults, the intersection of their consent scopes, and the lowest assurance level among them. It contains no per-person entries and no pseudonyms. A relying party has to reject an asset as soon as any depicted person withdraws consent, so per-person detail would give it nothing it can act on. Per-person detail would also leak information.
2. **One credential per asset.** One verifier covers every depicted person of an asset. A person who was verified elsewhere is verified again by this verifier. With several verifiers per asset, two of them could cover the same person while another depicted person was covered by nobody, and no validator could tell (decision B18).
3. **Nothing stable across assets.** Every value in a credential either is shared with many unrelated assets (issuer, vocabulary values, day-granular dates) or is fresh and random for this asset (status list index), or is computed from the asset itself (`c2paAsset`). Nothing in a credential or its status check is stable for one person across assets.
4. **Status without callbacks.** Revocation is checked against a complete, cacheable list. A status check never tells the verifier which asset is being checked.

### 3.3 Dependencies

**Dependencies.** The credential (§4), its signing (§4.4) and the assertion that carries it (§5) rest only on published specifications: C2PA 2.5, CAWG Identity Assertion 1.4, and the W3C Verifiable Credentials, VC-JOSE-COSE and Bitstring Status List Recommendations. Four parts depend on something not yet settled:

1. **Linking from `cawg.consent` (Appendix A)** proposes an extension to the CAWG consent draft (§13), which is itself a draft with unmerged corrections. A reference made as Appendix A describes does not conform to that draft, and the draft's editor has said that a verifier's statement is a different statement from the participant's own declaration that the consent assertion covers. Appendix A is optional and on hold until CAWG takes up the question; nothing else depends on it. The assertion of §5 on its own carries a verified model release.
2. **The serialisation of `cawg.consent`**, CBOR or JSON, is not settled: the consent draft (§4) says the assertion is "carried as a CAWG metadata assertion", which would mean JSON-LD, and pull request #5 removes those words (Appendix A).
3. **The namespace** `org.example.vmr` is a placeholder (Appendix D). Assets made with it will not validate once a namespace is settled.
4. **The list of trusted verifiers** (§8) is defined by what it records, not by its format, and no list operator exists yet.

The specification also assumes two things outside any standard: that independent verifiers can be accredited for this role, and that platforms read the assertion when an asset is uploaded, before transcoding removes the manifest. A manifest found again through a soft binding never gives a valid result (§9.4).

## 4. The credential

A credential is a W3C Verifiable Credential (data model 2.0), secured with COSE as described in vc-jose-cose §3.3.1. This follows CAWG identity claims aggregation (§8.1.4). The unsecured credential SHALL validate against the JSON Schema in `schema/credential.schema.json` (draft 2020-12). That schema is a normative part of this specification: some rules are stated only there, such as `statusListIndex` as a decimal string, `statusListCredential` as an `https` URL, no `id` in `credentialStatus` and the exact `credentialSchema` value. A credential that does not validate against it is malformed (§9.1 step 1). Where the text and the schema disagree, that is an error in this specification, and the stricter rule applies until it is corrected. An example is in `examples/credential.json`.

### 4.1 Top-level properties

A credential SHALL contain exactly the following properties, and no others:

| Property | Requirement |
|---|---|
| `@context` | SHALL be `["https://www.w3.org/ns/credentials/v2", "https://example.org/vmr/0.1/context/"]`. |
| `type` | SHALL be `["VerifiableCredential", "VerifiedModelReleaseCredential"]`. |
| `issuer` | SHALL be a DID (string). `did:web` is RECOMMENDED. |
| `validFrom` | SHALL be the issuance date, truncated to midnight UTC (`YYYY-MM-DDT00:00:00Z`). |
| `validUntil` | OPTIONAL. If present, SHALL be the first day of a calendar quarter at midnight UTC (`YYYY-01-01`, `-04-01`, `-07-01` or `-10-01`, then `T00:00:00Z`), and SHALL be no later than the earliest end of consent among the persons covered: that end, rounded down to the start of its quarter. SHALL be present when the consent of a person covered ends on a known date. A verifier SHALL NOT issue a credential whose `validUntil` would not be later than its `validFrom`. |
| `credentialSubject` | See §4.2. |
| `credentialStatus` | See §7.4. |
| `credentialSchema` | OPTIONAL. If present, SHALL reference this specification's schema. |

A credential SHALL NOT contain `id`, `name`, `description`, `evidence`, `termsOfUse`, `refreshService`, `confidenceMethod` or `renderMethod`. Each of these could carry a value that is unique per person, or that is the same across all assets of one person.

### 4.2 Credential subject

`credentialSubject` SHALL be an object with exactly the following properties. In particular, it SHALL NOT contain `id`.

| Property | Type | Meaning |
|---|---|---|
| `depictedPersons` | integer ≥ 1 | *n*: the number of depicted persons in this asset that this verifier verified. In this version *n* SHALL equal *N* (§3.2, principle 2). The two properties are kept apart so that a later version can allow more than one verifier per asset. |
| `depictedPersonsTotal` | integer ≥ `depictedPersons` | *N*: the total number of depicted persons in this asset, as established by this verifier. |
| `minimumAge` | `18` \| `21` | Every one of the *n* persons had at least this age at the time of recording. |
| `consentScope` | array of scope values (§4.3.1), unique, non-empty, MUST include `depiction`, listed in the order of §4.3.1 | Every one of the *n* persons consented to each listed use. This is the intersection of their individual consents. |
| `identityAssurance` | assurance value (§4.3.2) | The lowest level of identity proofing applied to any of the *n* persons. |
| `subjectBinding` | binding value (§4.3.3) | The weakest method by which any of the *n* verified persons was matched to a person in this asset. |
| `c2paAsset` | object | The `signer_payload` of the carrying assertion (§5), serialised to JSON as in CAWG Identity Assertion §8.1.2.6 ("Binding to C2PA asset"): the snake_case field names unchanged, byte strings as standard base64 (RFC 4648 §4, not URL-safe). |

A verifier SHALL NOT issue a credential if any of the *n* persons was under `minimumAge` at the time of recording, or did not consent to `depiction`.

**Time of recording.** A verifier SHALL NOT issue a credential unless it has established an earliest date of recording *D* by one of the routes in §7.2, and that each of the *n* persons had at least `minimumAge` on *D*. *D* SHALL NOT be taken from the producer's statement, from file metadata or from a time stamp. A time stamp shows that a recording existed before a time, not that it was made after one. Neither *D* nor anything else from §7.2 is included in the credential (Appendix F, resolved issue 5). Material recorded before the verifier was involved can therefore not receive a credential (Appendix E, open issue 16).

A credential attests to real persons as they were recorded. Therefore:

- A verifier SHALL NOT issue a credential if the asset was generated wholly by an algorithm. This includes assets whose C2PA actions declare the digital source type `trainedAlgorithmicMedia` or `algorithmicMedia` from the [IPTC Digital Source Type vocabulary](https://cv.iptc.org/newscodes/digitalsourcetype/). The verifier looks at every action and at the content itself; a validator checks only the `c2pa.created` action of the content manifest (§9.2), so the verifier's check is the broader one.
- A verifier SHALL NOT issue a credential if the depiction of any person in the asset is wholly or partly synthetic, or was synthetically altered, for example a swapped face, a changed apparent age, or a generated body.
- An asset that contains synthetic elements without altering any depicted person MAY receive a credential, for example a generated background (`compositeWithTrainedAlgorithmicMedia`). As for every credential, the verifier SHALL have compared the first-pass file, which has the bytes of the final asset (§7.1 step 2).

**Values that stay the same for a person.** A verifier SHOULD state the values that the producer asks for, not higher values that its check would also support. Unless the producer asks for more, these are `minimumAge` 18 and `identityAssurance` `substantial`. Producers SHOULD ask for one fixed set of values for all their assets, rather than per person. The same holds for `validUntil`: producers SHOULD leave it out, or use the same value for all their assets where consent allows. Such values are often the same in all of a person's assets, and within one verifier they split its clients into groups (§10).

### 4.3 Vocabularies

Values are closed lists. A list changes only in a new version of this specification. A small, fixed vocabulary is a privacy requirement: it keeps the number of possible combinations of values small, so that many unrelated assets share each combination.

#### 4.3.1 Consent scope

| Value | The person consented to … |
|---|---|
| `depiction` | being recorded and appearing in the asset. Always required. |
| `public_distribution` | the asset being published or distributed to the public. |
| `download` | recipients downloading and keeping a copy. |
| `commercial_use` | use of the asset for commercial purposes, including advertising and licensing. |
| `derivative_works` | edits, excerpts and compilations being made from the asset. |
| `ai_training` | use of the asset for training or fine-tuning AI/ML models. |

*Informative:* `ai_training` corresponds to the CAWG Training and Data Mining Assertion.

#### 4.3.2 Identity assurance

The values are ordered from weakest to strongest. A verifier MAY state a weaker value than the one it applied, for example to stay within the level it is certified for (§8.2).

| Value | Meaning |
|---|---|
| `substantial` | Identity proofing at least equivalent to level *substantial* in section 2.1.2 of the Annex to [Implementing Regulation (EU) 2015/1502](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=CELEX:32015R1502) ("Identity proofing and verification (natural person)"). In its first alternative, the person has been verified to be in possession of evidence recognised by a Member State that represents the claimed identity, the evidence has been checked to be genuine, and steps have been taken to minimise the risk of lost, stolen, suspended, revoked or expired evidence. |
| `high` | Identity proofing at least equivalent to level *high* in the same section. In its first alternative, this adds photo or biometric evidence that is checked as valid against an authoritative source, and a comparison of one or more physical characteristics of the person with that source. |

#### 4.3.3 Subject binding

The values are ordered from weakest to strongest. A verifier MAY state a weaker value than the one it applied, for example to stay within the level it is certified for (§8.2).

| Value | Meaning |
|---|---|
| `asset_compared` | The verifier compared each verified person with the persons shown in this asset, and established the time of recording by a route of §7.2. It is the value for the session code route, and the weaker value that a verifier that was present may state. |
| `present_at_recording` | The verifier, or an agent acting for it, was present at the recording, confirmed the identity of each depicted person, and recorded there the hashes of the original recordings (§7.2). Before issuing, the verifier also compared the persons in this asset as for `asset_compared`. |

### 4.4 Securing

1. The credential SHALL be secured as a `COSE_Sign1` structure as described in vc-jose-cose §3.3.1. This is the mechanism of CAWG identity claims aggregation §8.1.4 ("Verifiable credential proof mechanism"), including the content type header `application/vc` that CAWG identity §8.1.5.2.1 requires.
2. The signing key SHALL be a verification method in the issuer's DID document, referenced from its `assertionMethod` relationship ([DID 1.0 §5.3.2](https://www.w3.org/TR/did-core/#assertion)). A list operator records it from there (§8.1); validators take keys from the list, not from the DID document.
3. A verifier SHALL NOT use signing keys that are specific to a person or a producer.
4. A credential SHALL NOT carry its own RFC 3161 time stamp, although CAWG identity §8.1.4 permits one (the `sigTst2` header of CAWG identity §8.1.5.2.5). A time stamp has sub-second precision, and the credential carries nothing that the claim does not already show. Trust in time comes from the C2PA claim's own time stamp, which links assets signed in one run; §10 addresses that.
5. The protected header SHALL contain exactly `alg`, `kid`, `typ` and `cty`, with the values in the table below. The unprotected header SHALL be an empty map. A validator SHALL treat anything else as malformed (§9.1 step 1); for `kid` that is a value that is not a byte string, not valid UTF-8, or not an absolute DID URL with a fragment (a relative `#key-1` is malformed). A `kid` whose DID part differs from `issuer` in any byte, compared without normalising case or percent-encoding, is well-formed: step 2 of §9.1 finds no key for it. vc-jose-cose §3.3.3 lets a recipient ignore header members it does not understand; this specification rejects them, because a member outside the fixed set could carry a value per person. The unprotected header is not covered by the signature: anyone who handles the credential could otherwise store an identifier there, for example one per person, without breaking the signature.

   | Label | Header | Value |
   |---|---|---|
   | 1 | `alg` | one of the algorithms of item 7. Any other value is malformed. |
   | 3 | `cty` | the text string `application/vc` |
   | 4 | `kid` | a byte string: the UTF-8 bytes of the DID URL of the verification method, for example `did:web:verifier.example#key-1` |
   | 16 | `typ` | the text string `application/vc+cose` |

6. The `COSE_Sign1` SHALL be tagged (CBOR tag 18). The payload SHALL be present as a byte string holding the credential as UTF-8 JSON, not detached. The signature SHALL have the form its algorithm defines: for ESP256 and ES256 the 64-byte concatenation of *r* and *s* (RFC 9053 §2.1), for ML-DSA-65 the signature of 3309 bytes, made with an empty context string ([RFC 9964](https://www.rfc-editor.org/rfc/rfc9964)). A validator SHALL treat anything else as malformed.

   *Non-normative:* the same applies to any other securing mechanism. If the credential is ever carried with an embedded proof, such as a Data Integrity proof in a consent credential (Appendix A), it should carry exactly one proof, by the issuer. A proof set accepts further proofs, and each can carry its own key identifier.

7. **Signature algorithms.** A verifier SHALL sign credentials and status lists with one of these algorithms, and a validator SHALL accept all three:

   | Algorithm | `alg` | Key | Reference |
   |---|---|---|---|
   | ESP256 | `-9` | EC2, curve P-256 | [RFC 9864 §2.1](https://www.rfc-editor.org/rfc/rfc9864) |
   | ES256 | `-7` | EC2, curve P-256 | RFC 9053 §2.1 |
   | ML-DSA-65 | `-49` | AKP, `alg` ML-DSA-65 | [RFC 9964](https://www.rfc-editor.org/rfc/rfc9964) |

   A key SHALL be used with one algorithm only: the one the list of trusted verifiers records for it (§8.1). A verifier SHOULD use ESP256 rather than ES256 for a new key. It SHALL NOT sign with an algorithm from the date *R* on (now ≥ *R*) from which a list it is on retires that algorithm, and it SHALL NOT issue a credential with a `validUntil` later than the *R* of the algorithm that secures it (§8.3). A credential signed with an algorithm that has such a date SHALL therefore have a `validUntil`. These are rules for issuing, for dates announced before the credential was issued; a validator does not check them.

   *Rationale: Appendix C, §4.4.*

   *Non-normative:* CAWG identity claims aggregation, whose securing this specification reuses (item 1), currently lists different algorithms for signing and for validating. Its signing section allows the C2PA algorithms "in version 2.4 or any subsequent version". Its validation section accepts only `-7`, `-35` to `-39` and `-8`, and gives `cawg.ica.invalid_alg` for anything else ([validating.adoc at commit 4266ecb](https://github.com/decentralized-identity/cawg-identity-assertion/blob/4266ecb/docs/modules/ROOT/partials/credential-types/identity-claims-aggregation/validating.adoc)). ESP256 and ML-DSA-65 are not among them. That list does not apply to this assertion, which has its own label and its own validation (§9). A validator that reuses CAWG's code for claims aggregation still has to accept the three algorithms above, as this item requires. Aligning the CAWG validation list with C2PA 2.5 is under discussion in [identity issue #283](https://github.com/decentralized-identity/cawg-identity-assertion/issues/283).

8. **Securing again.** Before an algorithm is retired, a verifier MAY secure a credential it issued again, with a key that uses another algorithm. The credential secured again SHALL keep `validFrom`, `validUntil`, the status entry and every other member, except `c2paAsset` where the hard binding changes (below). One status bit then still revokes both, and nothing changes that is shared with the person's other assets. The producer, or a platform acting for it, adds it in a new standard manifest, of which the earlier manifest becomes an ingredient (§9.5); not in an update manifest, whose model release assertions are not counted (§9.1). Securing again issues no new credential, so the rules for issuing for a derived asset (§9.5) do not apply. The earlier manifest is now an ingredient manifest: a claim thumbnail in it SHALL be removed by redaction, as §6.5 requires for every ingredient manifest.
   - For JPEG, PNG and GIF, adding a manifest leaves the hashed bytes unchanged. The hard binding stays the same, and the payload SHALL be the same bytes.
   - For other formats the hashed bytes depend on the size of the manifest store (§7.1 step 1), which grows by the new manifest and, for ML-DSA-65, by a signature of 3309 bytes. The producer makes a new first pass with a reserved size and the verifier checks it as in §7.1 step 2. `c2paAsset` then carries the new hard binding; nothing else in the payload changes.

   *Non-normative:* a verifier that secures again does so for all of its credentials that are still valid, in one run, not person by person.

9. **Key protection.** A verifier SHALL hold each signing key, for credentials and for status lists, in a cryptographic module that does not release the private key, such as a hardware security module or a cloud key management service. The module's current validation, for example under FIPS 140-3 or Common Criteria, SHALL list the key's signature algorithm (item 7); a validation that lists only other algorithms does not count for that key. A validator does not check this; it is a condition for a verifier's entry on a list of trusted verifiers (§8).

   *Non-normative:* in December 2026 ML-DSA-65 is offered by several hardware security modules and by at least two cloud key management services, and at least one hardware security module is validated under FIPS 140-3 with ML-DSA. No qualified signature creation device under eIDAS with ML-DSA was found. A verifier that wants to be anchored through an EU trusted list (Appendix E, open issue 17) therefore uses ESP256 or ES256 for now.

Status list credentials (§9.1 step 6) are secured in exactly the same way, as items 1 to 7 and 9 describe.

## 5. The assertion

### 5.1 Label and structure

A credential is carried in a C2PA assertion with the label `org.example.vmr.model_release`. The assertion is serialised as CBOR according to `schema/assertion.cddl`, which is a normative part of this specification. Its structure follows the CAWG identity assertion ([§5.2](https://cawg.io/identity/1.4/#_cbor_schema)), with three differences: the binding (`hard_binding` instead of `referenced_assertions`), `pad1` being optional, and text forms being accepted for byte strings. It is not a `cawg.identity` assertion and does not use that label.

The assertion SHOULD be listed in the claim's `gathered_assertions` ([C2PA 2.5 §10.2.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)): it is "provided to the claim generator by other components in the workflow" and is "not attributed to the signer". Its fields:

- `signer_payload` contains `hard_binding` and `sig_type`.
- `hard_binding` is copied from the hard binding assertion of the manifest:
  - For `c2pa.hash.data` (JPEG and other non-BMFF formats), and for `c2pa.hash.bmff.v3` when it contains `hash` but no `merkle` (for example a non-fragmented MP4), `hard_binding` SHALL contain `alg` and `hash`. `alg` is the hash algorithm identifier. `hash` is the hash value over the asset, with the manifest excluded. It SHOULD be a byte string. A producing tool that can only write text MAY store it as standard base64 text. Validators SHALL accept both forms.
  - For `c2pa.hash.bmff.v3` without `hash` (fragmented content validated with a Merkle tree, [C2PA 2.5 §16.3.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_bmff_based_hash)), `hard_binding` SHALL contain `alg` and `merkle`, a copy of the assertion's `merkle` array. In that copy, `hashes` and `initHash` follow the same rule as `hash`: byte strings, or standard base64 text from a tool that can only write text.
  - For `c2pa.hash.bmff.v3` with both `hash` and `merkle`, `hard_binding` SHALL contain `alg`, `hash` and `merkle`. C2PA then excludes the `mdat` payload from `hash` ([C2PA 2.5 A.5.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_exclusion_list_requirements)), so only `merkle` binds the samples; a credential with `hash` alone would hold for other samples of the same sizes.
  - `alg` is the algorithm that applies to the hard binding: its own `alg`, or, where it has none, the claim's (§9.1 step 4). The `merkle` copy is verbatim: a member absent from the assertion, such as an `alg` of a Merkle entry, stays absent.
- Only these two hard bindings are defined. A content manifest whose hard binding is another assertion, such as a general box hash (`c2pa.hash.boxes`, [C2PA 2.5 §16.3.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_general_box_hash)), a collection data hash, a multi-asset hash or a segment hash, cannot carry a valid credential: §9.1 step 4 gives `org.example.vmr.binding_mismatch`.
- `sig_type` SHALL be `org.example.vmr.cose_vc`.
- `signature` contains the `COSE_Sign1` structure from §4.4. It SHOULD be a byte string. A producing tool that can only write text MAY store it as standard base64 text. Validators SHALL accept both forms.
- `pad1` and `pad2` are optional padding, used to give the assertion a reserved size (§7.1). As in the [CAWG identity assertion §6.2](https://cawg.io/identity/1.4/#_creating_the_assertion), they SHALL contain only zero-value bytes; empty padding has length zero and is allowed. A producing tool that can only write text MAY store them as text consisting only of the character `0` (U+0030). A validator SHALL treat any other content as `org.example.vmr.credential.malformed`: padding must not be able to carry a value that identifies anyone.

*Rationale: Appendix C, §5.1.*

*Non-normative:* in the conformance vectors, `signature` takes about 0.9 kB for a credential secured with ES256 or ESP256, and about 4.2 kB with ML-DSA-65 (vectors 001 and 142). A reservation of 2 kB and 5 kB respectively leaves room for longer identifiers and URLs. The size that counts is that of the whole assertion, and the producer compares the hard binding itself (§7.1 step 1).

A manifest SHALL contain at most one such assertion. A validator evaluates every model release assertion (§9.1), and an asset with more than one does not have a valid verified model release (§9.2, `org.example.vmr.multiple_credentials` in its place in the order of results).

## 6. Requirements on the asset

### 6.1 Metadata outside the manifest

Asset metadata outside the C2PA Manifest ([C2PA 2.5 §12.2.2.9](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#asset_metadata_bindings)) is limited to an allowlist. Asset metadata here is any data in the asset that a decoder does not need to render the content: EXIF, XMP and IPTC-IIM blocks, maker notes, text chunks (PNG `tEXt`, `iTXt` and `zTXt`, RIFF `INFO`), BMFF `udta` and `meta` boxes, and comparable structures in other formats. The published asset SHALL contain no asset metadata other than:

1. technical properties that describe how to render the content: dimensions, orientation, resolution, colour information within the limits of "One presentation" below, bit depth, sampling, frame rate, duration and codec parameters;
2. the XMP property `dcterms:provenance`, only for a remote manifest, when it locates the manifest store ([C2PA 2.5 §14.5.3.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)) and its URL does not depend on the manifest's label or instance identifier (§7.1 step 1), and the URL contains no name, path element or other value that identifies a depicted person or is the same across that person's assets, apart from the host; the host SHALL NOT identify a depicted person, SHALL NOT be operated by or for a depicted person, SHALL be operated for many producers, not for this producer alone (such as a manifest repository or a platform), and is neither the verifier nor a party acting on its behalf ([C2PA 2.5 §14.5.3.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html));
3. the IPTC/PLUS property *Model Release Status* (§6.7);
4. a copyright notice, a licensor and a rights URL, provided none of them names or otherwise identifies a depicted person, or is the same across that person's assets and not across others, such as a licensor identifier per person;
5. the name and version of the software that wrote the asset, such as EXIF `Software` and XMP `xmp:CreatorTool`.

Everything else is excluded. This includes the date and time of recording, location, serial numbers of devices and lenses, maker notes, embedded thumbnails and previews, face and person regions, captions, titles, keywords and comments, editing history (`xmpMM:History`), creator contact information, and the IPTC/PLUS properties that §6.6 lists. A property that is not listed but that a decoder needs to render the content counts as item 1.

**Video in BMFF (MP4, MOV).** Some boxes that the format requires carry metadata. The following conditions apply:

- **Times.** The creation and modification times in the `mvhd`, `tkhd` and `mdhd` boxes cannot be omitted. They SHALL be zero.
- **Decode times.** In a fragmented asset, the `baseMediaDecodeTime` in the `tfdt` box of the first fragment of each track SHALL be zero, and the `earliest_presentation_time` of the first `sidx` box of each track SHALL be at most one second; each later `tfdt` SHALL equal the previous one plus the durations of the samples in between, and the `earliest_presentation_time` of each later `sidx` SHALL equal the previous one's plus the sum of its `subsegment_duration` values. A producer reference time box (`prft`) SHALL NOT be present. An encoder or recorder can otherwise write the time of recording there; `prft` holds it as wall-clock time by definition.
- **Tracks.** The asset SHALL contain only video and audio tracks (handler types `vide` and `soun`). Excluded are:
  - timed metadata tracks (`meta`);
  - text, subtitle and chapter tracks (`text`, `sbtl`, `subt`);
  - timecode tracks (`tmcd`);
  - hint tracks;
  - cover art.
- **Names in required boxes.** Free-text names in required boxes, such as the handler name in `hdlr` and the compressor name in a visual sample entry, count as item 5. They may name software, and SHALL NOT name or otherwise identify a depicted person.

Metadata in `udta` and `meta` boxes, such as `ilst` items and the QuickTime `keys` (for example `com.apple.quicktime.location.ISO6709`), falls under the allowlist like any other asset metadata. An encoder name is item 5; everything else is excluded.

*Rationale (non-normative):* a timed metadata track can carry a location for every second of the recording, as action cameras and drones write it. A timecode track can carry the time of day of the recording. A subtitle or chapter track is free text.

*Rationale (non-normative):* an allowlist rather than a list of forbidden properties, because the set of metadata properties is open: vendors and applications keep adding them, and a name can hide in any free-text field. The date of recording is excluded, as in the credential (Appendix F, resolved issue 5).

### 6.2 Every byte accounted for

The asset SHALL contain only structures on the verifier's list for its format (§7.3), whatever they hold. The verifier SHALL publish these lists, as it publishes its list of ICC profiles (§6.3), so that a producer can prepare a file that it accepts. The list holds only the structures that carry the coded content, those a decoder needs to render it, the containers of asset metadata on the allowlist, and the C2PA manifest store. Excluded in particular are:

- data after the end of the content, such as after a JPEG end-of-image marker, a PNG `IEND` chunk or the last box of a BMFF file;
- comment segments (JPEG `COM`), and unknown, private or vendor segments, chunks and boxes;
- a JUMBF box other than the C2PA manifest store;
- `free` and `skip` boxes with content other than zero bytes;
- in BMFF, more than one `mdat` box in a file that is not fragmented, and any byte of `mdat` that no sample of a track refers to;
- metadata in the coded stream: H.264 and HEVC SEI messages, among them user data, also where they sit in the decoder configuration (`hvcC`), and AV1 metadata OBUs.

A producer removes these structures before the first pass; for H.264 and HEVC that means removing SEI messages, which encoders such as x264 and x265 write by default with their settings.

*Rationale: Appendix C, §6.2.*

### 6.3 One presentation

The asset SHALL be such that every decoder shows the same content, so that what the verifier examined is what any viewer sees. The asset SHALL contain one image, or one video track with at most one audio track. It SHALL NOT contain other images that a decoder may show or use in rendering: pages, secondary images (such as the images of a JPEG Multi-Picture Format file, or HEIF image items other than the primary image, the tiles it is derived from and its alpha plane), auxiliary images such as depth maps, gain maps for HDR display, or a default image of an animated image that is not also one of its frames. An animated image counts as video.

Colour information SHALL be limited to what common decoders apply in the same way:

- an embedded ICC profile SHALL be one of the standard profiles on a list that the verifier publishes, such as sRGB and Display P3, compared by content;
- in PNG, `gAMA` and `cHRM` SHALL only be present together with an `sRGB` chunk and with the sRGB values; `cICP`, `mDCV` and `cLLI` SHALL NOT be present;
- in video, colour signalling SHALL describe standard dynamic range (BT.709 primaries, BT.709 or sRGB transfer), or be absent, both in the container and in the coded stream; frames SHALL be progressive; a clean aperture (`clap`) that differs from the coded size SHALL NOT be present.

*Rationale (non-normative):* a decoder that applies a gamma or an ICC curve shows other values than one that ignores it. A PNG whose content lies near black, with a large file gamma, looks black in one viewer and shows the content clearly in another. That is the gain-map effect through a colour channel.

*Rationale: Appendix C, §6.3.*

### 6.4 Code values in the content

The published asset SHALL NOT show a code value of the session code route (§7.2), as text or as a machine-readable code, in any part of the image or any frame.

*Rationale: Appendix C, §6.4.*

### 6.5 Thumbnails

A manifest SHOULD NOT carry a claim thumbnail (`c2pa.thumbnail.claim`, [C2PA 2.5 §16.6.1.1.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_claim_thumbnails)): a manifest registered with a repository keeps it after a withdrawal (§9.4). If it carries one, it SHALL be a reduced rendering of the asset's own content and SHALL contain no asset metadata outside the allowlist above. The manifest store SHALL NOT contain:

- an ingredient thumbnail (a label starting with `c2pa.thumbnail.ingredient`, [C2PA 2.5 §16.6.1.1.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_ingredient_thumbnails)), in the active manifest or in any ingredient manifest;
- a claim thumbnail in an ingredient manifest. The content manifest, and an update manifest above it, are not ingredient manifests.

C2PA recommends generating ingredient thumbnails, and common tools add them by default. A producer SHALL therefore turn them off, or remove them from ingredient manifests by redaction ([C2PA 2.5 §8.8](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). A validator that finds one in the published asset SHOULD report it, with the informational code `org.example.vmr.thumbnail_present` next to the asset's result. This applies when C2PA validation of the asset's own manifest store succeeded, to every manifest in that store, including an ingredient manifest whose own integrity C2PA could not confirm, and whether or not the asset has a model release assertion; not to a manifest recovered through a soft binding (§9.4). The code does not change that result: the thumbnail is outside the hard binding, so it says nothing about the credential. A platform that receives this notice SHOULD NOT display the reported thumbnail, or offer it separately from the asset. A validator SHOULD also report `org.example.vmr.thumbnail_present` for a claim thumbnail in the content manifest or in an update manifest above it: nothing ties it to the content that the verifier checked, since anyone who signs the asset again can replace it. A platform SHALL NOT display such a thumbnail as a rendering of the asset.

*Rationale: Appendix C, §6.5.*

### 6.6 The manifest store

A manifest carrying this assertion SHALL NOT contain, in any assertion or ingredient manifest, information that identifies a depicted person or that is stable across assets for that person. This includes:

- the IPTC/PLUS properties *Model Release Id*, *Person Shown*, *Person In Image* (with identifiers) and *Model Age*;
- the IPTC/PLUS property *Minor Model Age Disclosure* (`plus:MinorModelAgeDisclosure`). It states the age of the youngest model, as an exact age from 15 to 24, or as "Age 14 or Under", "Age 25 or Over" or "Age Unknown": in [PLUS LDF](https://ns.useplus.org/LDF/ldf-XMPSpecification#MinorModelAgeDisclosure), `AG-A18` means "Age 18", not "18 or over". That is finer than `minimumAge`, so it is a quasi-identifier;
- a `cawg.identity` assertion naming a depicted person.

The IPTC/PLUS property *Model Release Status* MAY be present (§6.7).

**The manifest store.** The allowlist for asset metadata also applies inside the manifest store, in every manifest, including ingredient manifests:

- a metadata assertion (a label ending in `.metadata` or `.metadata.ingredient`, [C2PA 2.5 §16.6.8](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_metadata), or a deprecated one such as `stds.exif` and `stds.iptc`) SHALL contain only properties that the allowlist permits, under the same conditions;
- the claim's `dc:title`, and an ingredient's `dc:title`, SHALL be absent or `untitled`. Common tools fill them with the file name;
- the actions assertion SHALL contain only its actions, `allActionsIncluded` and `softwareAgents`; an action SHALL contain only `action`, `digitalSourceType`, `softwareAgent` (a name and version) or `softwareAgentIndex`, `reason`, and `parameters` with only references to ingredients (`ingredients`, `ingredient`) or redactions (`redacted`). So no `when`, which for `c2pa.created` is close to the time of recording, no `description` and no free parameters;
- an ingredient assertion SHALL contain only its format, `dc:title` (above), `instanceID`, `documentID`, `relationship`, the references to its manifest and their validation results, and a thumbnail (which the rules on thumbnails above exclude): no `description`, `informational_URI` or `metadata`;
- no assertion SHALL carry assertion metadata (`metadata`, [C2PA 2.5 §16.9.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_metadata_about_assertions));
- only these assertions SHALL be present: actions, ingredients, hard bindings, thumbnails, soft bindings, metadata assertions, training and mining assertions, `cawg.identity`, `cawg.consent` and model release assertions. Any other assertion, such as `c2pa.asset-ref`, `c2pa.certificate-status`, `c2pa.time-stamp` or a vendor assertion, is excluded (a time stamp on an ingredient manifest records a time shared by that person's assets);
- there SHALL be no embedded data assertion (a label starting with `c2pa.embedded-data`, [C2PA 2.5 §16.6.6](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_embedded_data)) and no alternative content representation (`c2pa.alternative-content-representation`, C2PA 2.5 §16.6.2), such as an [Original Preservation Image](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_original_preservation_image).

A producer SHALL NOT use the same ingredient, with the same `instanceID`, `documentID` or ingredient manifest, in assets of different sessions that depict a common person, and SHOULD NOT do so in other assets of different sessions: those values are shared by every asset that uses it, and so link them.

An ingredient manifest signed when the content was recorded, such as by a camera, has a claim signature and a time stamp that redaction cannot remove ([C2PA 2.5 §8.8](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_redaction_of_assertions)): the time of recording, and a certificate that may belong to one device. A producer SHOULD NOT include such a manifest. If a depicted person owns the device, its certificate is stable across that person's assets, which the first paragraph of this section forbids.

*Rationale: Appendix C, §6.6.*

**The claim signature.** The certificate in the claim signature, and the claim generator information, SHALL NOT identify a depicted person. A producer who is also depicted SHALL sign through a claim generator whose certificate is shared by many unrelated producers, such as a signing service or the certificate of the tool itself. This matches the C2PA trust model, in which claim signing certificates are issued to "hardware & software signers" ([C2PA 2.5 §2.3.16](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). The claim signature is not covered by the hard binding and may differ from the one on the first-pass file, so the verifier cannot check this. It rests on the producer (§10).

Producers SHOULD publish only a redacted manifest (C2PA redaction) when the internal workflow carried richer data.

**Update manifests.** A party that adds an update manifest to an asset carrying this assertion, such as a platform that re-signs an asset on upload (§9.1), SHOULD NOT add an assertion that identifies a depicted person or that is the same across a person's assets, such as the identifier of an uploader's account. The rules under "The manifest store" above bind the producer, for the manifests it signs; for an update manifest that another party adds, this paragraph applies instead. An update manifest cannot change the content or the asset metadata outside the manifest store (§6.1). Validators ignore model release assertions in update manifests (§9.1), but the rest of an update manifest is public.

*Rationale (non-normative):* for a person who publishes their own assets, the uploader account is that person. An account identifier in every asset they upload would link all of them, whatever the credential does.

### 6.7 Producer-declared model release metadata

*This subsection needs no change to any CAWG or C2PA specification.*

Photo metadata already has vocabulary for model releases. The [IPTC Photo Metadata Standard](http://www.iptc.org/std/photometadata/specification/IPTC-PhotoMetadata-2025.1.html) includes the [PLUS](http://ns.useplus.org/LDF/ldf-XMPSpecification) property *Model Release Status* (`plus:ModelReleaseStatus`: "Summarises the availability and scope of model releases authorising usage of the likenesses"), with the values `MR-NON` (none), `MR-NAP` (not applicable), `MR-UMR` (unlimited model releases) and `MR-LMR` (limited or incomplete model releases). The [CAWG Metadata Assertion 1.1](https://cawg.io/metadata/1.1/) can carry it: "there are no restrictions on the metadata fields which can be represented".

A producer MAY add a `cawg.metadata` assertion with `plus:ModelReleaseStatus` next to the model release assertions, so that software that does not know this specification still sees, in existing vocabulary, that releases exist. As CAWG Metadata 1.1 §3 requires, the assertion is "a single JSON content type box containing the JSON-LD serialization", with an `@context`. It is the producer's own declaration, so it SHOULD be listed in the claim's `created_assertions`. An example is given in `examples/metadata-plus.json`.

The two differ in weight (informative):

| | `plus:ModelReleaseStatus` in `cawg.metadata` | Verified model release (§4–§5) |
|---|---|---|
| Who states it | the producer (or whoever signs over the metadata) | an independent verifier |
| What it is | a declaration | evidence that a check took place |
| Revocable per asset | no | yes |

A validator SHALL NOT derive the result of §9 from these properties, in either direction. A declared `MR-UMR` without a valid credential is not a verified model release, and a declared `MR-NON` does not invalidate one. A validator MAY report a contradiction.

§6 applies in full to this assertion. Of the properties it forbids, three are model release properties that a producer might expect to add here: *Minor Model Age Disclosure* (`plus:MinorModelAgeDisclosure`), *Model Age* (`Iptc4xmpExt:ModelAge`) and *Model Release Id* (`plus:ModelReleaseID`).

## 7. The verifier's procedure

### 7.1 Constructing the assertion

1. The producer first makes every change to the asset content that the final file will have: a watermark used as a soft binding (§9.4), re-encoding, and any metadata outside the manifest. A change after this step changes the hard binding, and the credential no longer matches.

   The producer then determines the hard binding of the asset. With tools that do not expose it before signing, this is done by signing once (the *first pass*) and reading the values from the resulting hard binding assertion. The bytes outside the manifest store SHALL be identical in the first pass and in the final file. In practice the producer keeps these the same: the input file, the tool and its version (which decides where the manifest goes and what the hash excludes; between c2patool 0.26 and 0.29 the hash of the same TIFF, SVG and MP4 file differs), embedding versus a sidecar, the digital source type or parent ingredient given to the tool, and any remote manifest URL. A remote manifest URL is written into the asset (XMP), so it SHALL NOT depend on the manifest's label or instance identifier, which are new at every signing. What the final manifest may change is set out in step 4; the padding absorbs the difference in size.

   In many formats the hard binding depends on the size of the manifest. In BMFF (MP4, MOV) box positions are part of the hash. The producer SHALL therefore sign the first pass with a placeholder assertion of a reserved size for the credential, as in the [CAWG identity assertion §6.3](https://cawg.io/identity/1.4/#_interaction_with_data_hash_assertion) and C2PA 2.5 §11.7. The same applies to any other format whose hashed bytes depend on the manifest's size. That includes `c2pa.hash.data` in RIFF-based formats (WebP, AVI): the manifest chunk is excluded, but the RIFF size field in the file header is not. RIFF also follows a chunk of odd length with a pad byte, which lies outside the exclusion; a manifest one byte shorter therefore gives the same file size but different hashed bytes. The producer SHALL compare the hard binding itself, not only the file size. In TIFF, inserting the manifest adds an entry to the image file directory, which the hash covers. SVG stores the manifest as base64 text, so the file size changes in steps of four characters for every three bytes of manifest; the padding has to be adjusted accordingly. For JPEG, PNG and GIF the reservation is harmless.

   The credential binds to the algorithm and hash value of the producer's hard binding (§5.1), whatever algorithm the producer's tool chose. The verifier does not choose its own.
2. The producer prepares a `signer_payload` with that `hard_binding`, and provides the first-pass file. The verifier SHALL validate the hard binding of that file with a C2PA validator, so that its algorithm, exclusions and hash are those of these bytes, and checks the file as §7.3 describes. It SHALL refuse a hard binding with exclusions beyond those §9.1 step 4 allows, and SHALL check that the hard binding equals the `hard_binding` in the `signer_payload`. It then compares the persons shown in that same file, and listens to its audio in full. It SHALL NOT issue while the audio names a depicted person or otherwise identifies one. A person who can only be heard is not a depicted person (§2.3); the credential says nothing about them.

   The verifier also checks, with the shot list and the original recordings, that the asset was made from recordings of a session whose time it established (§7.2).

   *Rationale: Appendix C, §7.1.*
3. The verifier checks the depicted persons it covers. Before it returns a credential, the verifier SHALL have done all of the following; each is set out where it is referenced:
   1. checked each covered person's age, identity and consent, at the levels the credential states, before the recording of the session (§4.2, §4.3, §7.2);
   2. validated the hard binding of the first-pass file and compared it with the `signer_payload` (step 2);
   3. checked the first-pass file (§7.3);
   4. compared the persons shown and listened to the audio (step 2);
   5. checked the recordings, the shot list and the excerpts, and selected originals (§7.2);
   6. set `validUntil` where a covered person's consent ends on a known date, and where an algorithm retires (§4.1, §4.4);
   7. assigned a status list index and recorded the credential in its register (§7.4).

   It then returns the secured credential with `c2paAsset` set to that `signer_payload`.
4. The producer writes the assertions, and the optional `cawg.consent` reference (Appendix A), and signs the claim. Where step 1 used placeholders, the producer adjusts `pad1`/`pad2` so that the manifest has exactly the size of the first pass. The producer SHALL check that the resulting hard binding is identical to the one in the credentials. A producer SHOULD NOT sign the final files of different sessions in one run, and a signing service shared by producers SHOULD NOT sign the files of different sessions of one client one after another: their claim time stamps would link them (§10).

   The verifier checked the manifest store of the first pass (§7.3), not that of the final file, so the final manifest SHALL NOT add anything the verifier did not see. Compared with the first pass, the final file SHALL differ only in:
   - the model release assertions, which take the place of the placeholders;
   - consent references of Appendix A, in a `cawg.consent` assertion;
   - what is new at every signing: the claim signature and its time stamp, the manifest's label, instance identifiers, the salts of assertions, and the hashes in hashed URIs that follow from these changes;
   - the size of the manifest as the hard binding records it: an exclusion's length and the `pad` of the hard binding assertion.

   Every other assertion SHALL be present in the first pass with the same content, including a soft binding (§9.4) and a `cawg.metadata` assertion (§6.7), and every other manifest in the store SHALL be the same as in the first pass. The verifier SHOULD obtain the final file before it is published and compare its manifest store with that of the first pass. A verifier that finds a final file that does not meet this paragraph SHALL revoke the credentials it issued for that asset.

### 7.2 Checking the recordings

This section sets out how a verifier establishes the earliest date of recording *D* (§4.2), and that an asset was made from recordings of that session. Nothing in it enters the credential or the assertion; it binds the verifier's process, which an auditor engaged by the list operator audits (§2.2).

**Terms.**

- *Session:* a period of recording with the same depicted persons, covered by one check. One session check MAY cover several assets made from that session. The verifier SHALL check the identity, age and consent of the persons once per session, before the session's recording starts: under route 1 before the recording, under route 2 before it serves the first code value of the session. A person whose check is not complete by then is not covered by that session. A session has one continuous series of code values (route 2) or one presence of the verifier (route 1), and so one *D*; recordings in different media, such as photos and video, MAY belong to the same session. An asset MAY be made from recordings of more than one session: each is then checked as this section describes, and *D* is the earliest of their dates.
- *Original recording:* a file as the recording device wrote it. A still taken from a video original recording is part of that original, not a separate one. When a device splits one continuous recording into several files, for example at a file size limit, those files together are one original recording: the code value need appear only in the first, the verifier receives the hash of every file within the time of route 2, item 2, and "in full" means all of them.
- *Shot list:* for one asset, the list that maps every part of the asset to an original recording and a position in it. For video this is every shot (editing software can export it as an edit decision list); for an image, the original it came from.
- *Code value:* a value that the verifier serves for one session, shown as text or as a machine-readable code. The verifier SHALL draw each code value at random, with at least 64 bits, when it serves it, and SHALL replace it with a new one after at most 15 minutes; a code value SHALL NOT be derivable from anything the producer holds. The verifier SHALL record the interval in which each value was current.

**Routes for *D*.** One of the following SHALL apply:

1. **Presence** (`present_at_recording`). The verifier, or an agent acting for it, is present at the recording. Before leaving the session it computes the hash of each original recording itself, or takes it from a C2PA Manifest that the recording device signed. *D* is the day of the recording.
2. **Session code** (`asset_compared`). During the recording the producer obtains the current code value from the verifier, for example with an app or a web page. Then:
   1. Each original recording shows a current code value, on a screen or card in the scene, not added afterwards. In a video original it appears within the first 10 seconds, in the same continuous shot as the depicted persons, with no cut in between. In a photo original it appears in the image. The code value is evidence for the verifier only: the producer cuts or crops it out of the published asset (§6.4), and the shot list then refers to the part of the original without it.
   2. The verifier SHALL receive the hash of each original recording no later than 6 hours after the code value shown in it stopped being current. If the original carries a C2PA Manifest signed by the recording device with a key that the device protects in hardware, and the signer is on a list of recording devices that the verifier follows (Appendix E, open issue 11), the hash MAY arrive up to 7 days later. The verifier records the hashes and when it received them. A hash received before the code value shown in that original was served SHALL NOT be accepted: a recording that already existed cannot show that code value.
   3. *D* is the day the first code value of the session was served.

   An original recording whose hash the verifier did not receive in time SHALL NOT be used for an asset that receives a credential.

**Per asset.** For each asset the producer SHALL provide, besides the first-pass file (§7.1 step 2):

1. **The shot list.** The verifier SHALL check that it covers the whole asset without gaps, and that it refers only to original recordings whose hashes it received in time.
2. **For each original in the shot list:** a photo original in full; for a video original, the excerpt in which the code value and the depicted persons appear. The verifier SHALL check the hash of a photo original against the one it received, and the code value against its record, and that every part of the asset is consistent with the excerpt of its original: the same persons, clothing and place.
3. **Selected originals in full.** After receiving 1 and 2, the verifier selects video originals from the shot list at random, from a source the producer cannot predict: at least three, or all if there are fewer, and at least one in five. The producer provides them in full. The verifier SHALL check their hashes, that the excerpt is the start of the original, that there is no cut between the code value and the persons, and that the positions in the shot list match the asset.

Under the presence route (route 1) there is no code value. Item 1 applies as written. In item 2 the producer provides every original in the shot list in full, and the verifier SHALL check its hash against the one it computed or took at the recording, and that every part of the asset is consistent with it. Item 3 then needs no selection.

The verifier SHALL NOT keep original recordings, excerpts or first-pass files after its check, and SHALL NOT use them for any other purpose. It keeps the hashes, the shot lists and the intervals of the code values in its register. An auditor that receives originals, first-pass files or extracts of the register is bound in the same way, and SHALL delete them when its audit of that session is complete, and no later than 90 days after it received them. Where its audit leads to a revocation, a compromise mark, a suspension or distrust, it MAY keep what shows the finding until that decision can no longer be contested, and no longer than one year. Deletion includes copies in caches and backups. The verifier SHALL NOT keep copies of the identity evidence it examined in its check of a person beyond what its assurance level or the law requires, and SHALL NOT keep the final file of §7.1 step 4 after comparing it. For each person, the register holds an internal reference and the result and levels of the check; it MAY hold a means to reach the person, for instance about a withdrawal.

A producer that sends media to the verifier or to an auditor SHALL encrypt it in transit. The verifier and the auditor SHALL NOT have it stored by a third party, other than a processor bound by the same rules on use and deletion.

*Rationale (non-normative):* these are the most sensitive files in the design: unredacted, sometimes never published, and tied by the register to the persons depicted. Apart from the register, nothing of them is kept beyond hashes.

**Keeping and producing the originals.** An auditor that asks a producer for originals SHALL identify itself with an engagement from the list operator that names the verifier and the session; the producer SHOULD confirm it with the list operator before it provides them, and SHALL NOT provide them to anyone else than the verifier or such an auditor. As a condition of issuing, the producer SHALL keep the original recordings of the session whose hashes the verifier received, for as long as any credential from the session is valid, and SHALL provide any of them in full on request of the verifier or of an auditor. An original whose hash the verifier did not receive is not covered: it cannot be used (route 2, above), and keeping it is not required. If an original whose hash the verifier received is not provided, to the verifier or to an auditor that identified itself as above, or does not have the recorded hash, the auditor reports it to the verifier, and the verifier SHALL revoke every credential from that session and report it to the operator of every list of trusted verifiers it is on.

*Rationale: Appendix C, §7.2.*

### 7.3 Checking the first-pass file

Asset metadata is covered by the hard binding, because a hard binding with exclusions beyond those §9.1 step 4 allows is refused (§7.1 step 2). It cannot change after the first pass without breaking the credential. C2PA does not attribute asset metadata to the claim signer (C2PA 2.5 §12.2.2.9), so this check is the only point where it is controlled. The verifier checks the first-pass file it received in §7.1 step 2, before it issues:

1. **Metadata** (§6.1). The verifier SHALL NOT issue a credential while the file contains asset metadata outside the allowlist, or a value that an item of the allowlist excludes: a `dcterms:provenance` that does not meet item 2 (where the verifier cannot see whether its host is operated for many producers, it SHALL ask the producer to declare it; the declaration suffices unless the verifier has reason to doubt it), a property of item 4 that identifies a depicted person or is the same across that person's assets, a name in item 5 or in a required BMFF box that identifies one, or BMFF times and tracks that §6.1 excludes. When the verifier cannot tell whether a property is one that a decoder needs to render the content (§6.1 item 1), it SHALL treat it as excluded.
2. **Structures** (§6.2). The verifier SHALL parse the file completely, and SHALL NOT issue a credential while it contains a structure that is not on its list for that format, whatever the structure holds. A format, or a variant of one, for which the verifier has no such list is refused.
3. **One presentation** (§6.3). The verifier SHALL examine every coded frame of the video track, including frames that an edit list leaves out of the presentation, and SHALL examine an image's colour values also where its alpha channel makes them transparent. It SHALL NOT issue a credential while the file does not meet §6.3.

   *Non-normative:* the examination may be automated, done by a person, or both; this specification does not prescribe which. What counts is that nothing a decoder can show is left out. Common decoders skip the frames an edit list leaves out unless told otherwise; FFmpeg, for example, decodes them with the option `-ignore_editlist 1`.
4. **Code values** (§6.4). The verifier SHALL check the file for the code values of the session, which it knows, and SHALL NOT issue a credential while one is visible.
5. **Thumbnails** (§6.5). The verifier SHALL check the manifest store of the file and SHALL NOT issue a credential while it contains a thumbnail that §6.5 excludes.
6. **The manifest store** (§6.6). The verifier SHALL check the manifest store of the file and SHALL NOT issue a credential while it contains information that the first list of §6.6 excludes, such as a `cawg.identity` assertion that names a depicted person, or any of the items that §6.6, "The manifest store", excludes.

The claim signature (§6.6) is not covered by the hard binding and may differ in the final file, so the verifier cannot check it before issuing. The rest of the final manifest is bound to the first pass by §7.1 step 4. The persons shown and the audio are compared in §7.1 step 2, the recordings in §7.2.

### 7.4 Credential status

`credentialStatus` SHALL be a single `BitstringStatusListEntry` with `statusPurpose` set to `revocation`. Further requirements:

1. `statusListIndex` SHALL be chosen uniformly at random from the unused indexes of the list. It SHALL NOT be derived from any property of a person, a producer or a time.
2. The status list SHALL have at least 131,072 and at most 16,777,216 entries. The minimum is that of Bitstring Status List 1.0; the maximum bounds what a validator decompresses.
3. A verifier SHALL have one status list in use at a time, referenced by every credential it issues, and SHALL start a new one only when that list is full or after a key compromise (item 9). It SHALL NOT partition lists by person, producer, asset, session or time, other than by filling them one after another. Before it issues the first credential that references a status list, the verifier SHALL have that list's URL recorded on every list of trusted verifiers it is on (§8.1), since validators retrieve only the status lists recorded there. *Non-normative:* a validator may keep its copy of a list until that copy is no longer fresh (§8.5); a URL recorded less than that before the first credential is issued can give `status_unavailable` in the meantime. Recording it ahead by at least the longest freshness policy that validators may use, 7 days (§8.5), avoids that.
4. When a person withdraws consent, the verifier SHALL revoke every credential that covers that person.
5. The verifier SHOULD publish revocations in batches, on a fixed schedule that does not depend on when withdrawals arrive. At each publication it SHOULD first draw the total number of indexes to set from a fixed distribution that does not depend on the revocations pending, and then make up the difference with decoys: unused indexes it sets. The lower bound of that distribution SHOULD exceed the number of revocations usually published at once. Adding a random number of decoys to the revocations is not enough: the total then grows with the number of revocations and reveals it. Bitstring Status List 1.0 [§6.5](https://www.w3.org/TR/vc-bitstring-status-list/#decoy-values) warns that decoys harm privacy if they do not simulate the population. This keeps the bits revoked for one person from showing up together as a group when successive lists are compared. An index flipped as a decoy SHALL NOT be assigned to a credential afterwards, because that credential would start out revoked.
6. A revocation is final. The verifier SHALL NOT clear a bit once it has been set, neither for a revoked credential nor for a decoy (item 5). [Bitstring Status List 1.0 §2.1](https://www.w3.org/TR/vc-bitstring-status-list/#bitstringstatuslistentry) defines the `revocation` purpose as not reversible, and validators and caches may treat a set bit as final. This version provides no way to issue a new credential for an asset whose credential was revoked, also when a person reverses a withdrawal or narrows their consent (Appendix A): the verifier that revoked it issues no new credential for it (Appendix E, issue 36). The verifier SHALL NOT issue a new credential for an asset whose credential it revoked. A revoked credential SHALL NOT be reused for another asset.

   *Rationale: Appendix C, §7.4.*
7. When a person withdraws consent, the verifier SHOULD offer to spread the revocations over several consecutive publications, each credential in a publication chosen at random, for example over four weeks. It SHALL explain that this hides better which assets belong together, but delays the withdrawal. It SHALL also explain the limit: spreading hides the revocations from someone who sees a few of the person's assets by chance, not from someone who deliberately follows many of that verifier's assets (§10). The person decides; without a choice, all revocations are published in the next publication.

   *Rationale (non-normative):* decoys (item 5) flip unused indexes. Someone who holds several of a person's assets watches only those assets' indexes, and decoys never touch them. Without spreading, all of them flip in the same publication. Spreading does not make this impossible either, see §10.
8. **Signing again.** The verifier SHALL sign its status list again, with a new `validFrom`, at least every 12 hours, also when no bit changes. A *publication* in items 5 to 7 is a signing at which bits change: revocations and decoys are applied only at publications, on the fixed schedule of item 5. A signing between publications SHALL leave every bit unchanged. Publications SHOULD take place at least once every 24 hours.

   *Rationale (non-normative):* a validator that follows the recommended freshness policy of 24 hours accepts a status list for at most that long (§8.5). A list signed again every 12 hours leaves it time to retrieve a fresh copy. Drawing decoys only at publications keeps their number per publication independent of how often a verifier signs.
9. **After a key compromise.** When a signing key is compromised, the verifier SHALL, at the next publication, set every index of each status list that its register does not record as assigned to a credential, and SHALL compare the signing log of its key module with its register: a signature that it cannot match to a credential it issued is reported to every list operator concerned. New credentials then use a new status list. A thief who signs credentials picks unused indexes, which the verifier could otherwise never revoke.

   *Non-normative:* setting all unassigned indexes reveals how many credentials of that list are still valid. That is the price of making forged credentials revocable, and it is the one exception to the fixed distribution of item 5; a thief who reused an assigned index can only be stopped through *C* (§8.1).
10. **Register.** The verifier SHALL keep a register (§2.3) that relates each status list URL and index it assigned to the persons the credential covers and to the session, with the hashes, shot lists and intervals of the code values of §7.2. For each session it SHALL also record the producer, the route of §7.2, the time at which the check of each covered person was completed, and the originals it selected under §7.2, "Per asset", item 3, with the source of the random selection. It uses the register to revoke on a withdrawal (item 4) or a missing original (§7.2), to find the unassigned indexes after a compromise (item 9), and to tell a person which credentials cover them.
11. **Content of a status list.** Each status list SHALL meet every condition under which §9.1 step 6 accepts a status list.

## 8. Lists of trusted verifiers

### 8.1 What a list records

**Trusted verifiers (§9.1 steps 2 and 3).** This specification does not designate who maintains a list of trusted verifiers. As for C2PA signers ([C2PA 2.5 §13.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)) and identity claims aggregators ([CAWG identity 1.4 §8.1.5](https://cawg.io/identity/1.4/)), each validator chooses the lists it follows. A list SHOULD be maintained by a party that is neither a producer nor a verifier, from the results of certifying verifiers against published requirements. A list records, for each verifier:

- its DID;
- a status and, where applicable, a date (§8.2);
- `notAfter`, the end of its certification, if any;
- the highest `identityAssurance` (§4.3.2) and the highest `subjectBinding` (§4.3.3) it is certified for;
- its signing keys, each identified by its `kid`, with its algorithm (§4.4 item 7; for an AKP key, the key's own `alg` member SHALL equal it, and a key whose `alg` member differs is not usable: §9.1 step 2 gives `org.example.vmr.untrusted_issuer`) and, after a compromise, with the date *C* of the compromise;
- the URLs of its status lists (`statusListCredential`, §7.4 item 3).

A list also records the algorithms it retires, each with the date *R* from which it no longer trusts them (§8.3).

Every date on a list (*S*, *C*, *R*, `notAfter` and the list's `validFrom`) SHALL be a time in UTC in the form of [RFC 3339](https://www.rfc-editor.org/rfc/rfc3339), ending in `Z`, with whole seconds from 00 to 59, such as `2027-01-12T00:00:00Z`. The same form applies to the `validFrom` of a status list (§9.1, "Status lists").

A credential signed with a key that the list marks as compromised since *C* is trusted only if the claim signature has a trusted RFC 3161 time stamp earlier than *C*. *C* SHALL be no later than the earliest time at which, as far as the verifier and the list operator can establish, someone other than the verifier could have used the key; when that is uncertain, the earliest date that cannot be excluded. A time stamp before *C* excuses a credential, so a *C* set too late keeps the credentials of a thief valid. Unlike a suspension, the mark takes effect when the list records it, whatever the date *C*: a key that someone else may hold is not trusted for credentials without a time stamp before *C*. Otherwise §9.1 step 2 gives `org.example.vmr.untrusted_issuer`. `did:web` keeps no history of keys: if the verifier removed the key from its DID document, honest credentials signed earlier could no longer be verified, and if it left the key there, the thief could continue to sign. The list's record of keys solves both.

The list operator SHALL keep a record of the evidence on which it chose *C*, for the auditor and for any later correction to an earlier date. A compromise mark SHALL NOT wait for anything else. In the same copy of the list that sets the mark, or an earlier one, the list operator SHALL record any new key and status list URL that the verifier has announced and the list operator has confirmed (below), and it SHOULD ask the verifier for them before it marks the key: from the mark on, every status list signed with the marked key is refused, and all of the verifier's credentials give `org.example.vmr.status_unavailable` until a status list signed with another key is recorded (§7.4 item 9).

A validator SHALL always take the public key from the list, never from the DID document. A key that appears in the DID document but not in the list is not trusted (§9.1 step 2, `org.example.vmr.untrusted_issuer`). Status list credentials (§9.1 step 6) are verified with the list's keys in the same way. A status list signed with a key compromised since *C* is not accepted at all, since it has no claim time stamp: after a compromise, the verifier signs its status lists with a new key.

**Keeping marks.** A list operator SHALL NOT record one status list URL for more than one verifier; a validator treats a URL that the lists it follows record for more than one issuer as not available. A list operator SHALL NOT remove from its list a compromise mark, the key it marks, a `distrusted` status or a retired algorithm, and SHALL NOT move a date *C* or *R* to a later date; it MAY move one to an earlier date, also to less than a year ahead, for instance when an algorithm is broken sooner than expected. A list operator SHALL NOT remove a verifier's entry, nor a key or a status list URL from it, also when the verifier is suspended or distrusted or its certification ends (it keeps its `notAfter`): without them a validator can no longer read the status bit, and a withdrawal would show as `org.example.vmr.untrusted_issuer` instead of `org.example.vmr.revoked` (§9.1, "Steps 2 and 3 with the lists", item 5). A validator SHALL keep applying a compromise mark, a `distrusted` status and a retirement that it found in an accepted copy of a list, with the earliest date it found, also when a later copy no longer records it. Otherwise whoever can sign or serve a copy of the list, for example with a stolen operator key, could make trust return that was taken away.

A compromise mark applies to the key material, not only to the `kid` under which it is recorded: a validator SHALL treat a key as marked compromised since *C* if any list it follows marks a key with the same JWK Thumbprint ([RFC 7638](https://www.rfc-editor.org/rfc/rfc7638); for an AKP key with the members `alg`, `kty` and `pub`, [RFC 9964 §6](https://www.rfc-editor.org/rfc/rfc9964#section-6)) compromised since *C*, under any DID or `kid`. The same key can be recorded under two identifiers, for example while a verifier moves its `did:web` to another domain.

A list operator SHALL first record a retired algorithm with its date *R* at least one year before *R* (a later move to an earlier date is allowed, above), so that verifiers can record keys with another algorithm and secure credentials again (§4.4 item 8) before *R*.

A list operator records a verifier's keys from its DID document when it adds the verifier. Afterwards, it SHALL record a new key or a new status list URL only when the verifier has announced it and the list operator has confirmed the announcement through a channel that does not depend on the verifier's domain or DID document, agreed when the verifier was added (for example a contact recorded at certification). When the verifier holds a key on the list that is not marked compromised, the announcement SHALL also be signed with that key, unless the verifier reports that it can no longer use that key, the list operator confirms the report through the same independent channel, and the verifier's auditor confirms it as well. A key that is lost, not stolen, is not marked compromised. The list operator SHALL keep a record of each confirmation, for the auditor.

A list operator that receives a report from a verifier or an auditor (§7.2, §7.4 item 9) SHALL decide without delay whether it marks a key compromised (above) or suspends the verifier (§8.2), and SHALL keep a record of the report and its decision.

*Rationale: Appendix C, §8.1.*

### 8.2 When an issuer is trusted

| Status | The issuer is trusted for a credential if … |
|---|---|
| `active` | always. |
| `suspended` since date *S* | now is earlier than *S* (a suspension may be scheduled), or the C2PA claim signature of the manifest carrying the credential has a trusted claim time stamp (§2.3; §9.1, "C2PA validation") that is earlier than *S*. |
| `distrusted` | never. |

In addition, the issuer is trusted only if:

- `notAfter` is absent, or now is not later than `notAfter`, or the claim signature has a trusted RFC 3161 time stamp not later than `notAfter`. As in X.509 ([RFC 5280 §4.1.2.5](https://www.rfc-editor.org/rfc/rfc5280#section-4.1.2.5)), `notAfter` is the last instant at which the certification holds; and
- the credential's `identityAssurance` and `subjectBinding` are no higher than the levels the list permits for that verifier.

A credential that claims a higher level than permitted results in `org.example.vmr.untrusted_issuer`: for that level, the verifier is not trusted.

*Non-normative:* a list records only the current status, so a change acts on every credential, also those issued earlier. A date *S* in the past takes trust from credentials with a time stamp between *S* and now. Lifting a suspension, or moving `notAfter` to a later date, makes trusted again the credentials issued in between; a list operator that does so accepts them. See Appendix E, issue 32.

`validFrom` SHALL NOT be used for any of these dates. It is set by the verifier, so a suspended verifier could backdate it. Producers SHOULD obtain a trusted time stamp on the claim signature, so that their credentials remain usable if a verifier is later suspended. A recovered manifest (§9.4) is evaluated with its own claim time stamp, that of the content manifest of the store that was found.

### 8.3 Retired algorithms

**Retired algorithms.** A list operator retires an algorithm when it can no longer assume that nobody can forge its signatures; for ESP256 and ES256 this is expected by 2035 at the latest: [NIST IR 8547](https://csrc.nist.gov/pubs/ir/8547/final) (Table 2) deprecates ECDSA after 2030 and disallows it after 2035. It first announces the date *R* in advance, at least one year before *R*; it may later move *R* to an earlier date (§8.1, "Keeping marks"). From *R* on (now ≥ *R*), a credential signed with a key whose recorded algorithm is retired is trusted only if the claim signature has a trusted RFC 3161 time stamp earlier than *R*, and that time stamp is itself signed with an algorithm that whoever can forge the retired one cannot forge. From the *R* of ESP256 or ES256, a time stamp counts only if every signature from the time-stamp token up to the trust anchor of its time-stamping authority, the token's and those of the certificates in its chain, is ML-DSA (`id-ml-dsa-44`, `id-ml-dsa-65` or `id-ml-dsa-87`, the identifiers that C2PA 2.5 §13 uses for certificates); a signature with ECDSA, EdDSA or RSA anywhere in it does not count, since these fall to the same attack, and whoever can forge one could certify a time-stamping key of their own. For the retirement of any other algorithm, this version names no time stamp algorithm, so no time stamp counts. Otherwise §9.1 step 2 gives `org.example.vmr.untrusted_issuer`. Before *R* nothing changes: unlike a compromise, a retirement is announced ahead, and until *R* no one is assumed able to forge. From *R* on, a status list signed with that algorithm is not accepted at all, since it has no claim time stamp. A verifier SHALL therefore have a key with another algorithm recorded before *R*, or, where *R* was moved to a date too near to record such a key before it, as soon as it can; and SHALL sign its status lists with it from *R* on: a credential that a time stamp excuses still needs a status list that can be accepted. Retirement, like a compromise, is decided before the signature is verified (§9.1 step 2).

*Rationale: Appendix C, §8.3.*

### 8.4 More than one list

**More than one list.** A validator may follow more than one list. Steps 2 and 3 of §9.1 are evaluated within one list at a time: the key, its algorithm, any compromise and any retirement, and the status, `notAfter` and permitted levels all come from the same list, so that a credential is never trusted by combining what different lists record. Marks that take trust away, a compromised key or a distrusted issuer, count from any list the validator follows. §9.1, "Steps 2 and 3 with the lists", gives the order in which all of this is decided.

*Rationale: Appendix C, §8.4.*

### 8.5 Publishing a list, and freshness

A list of trusted verifiers SHALL be published as a document signed by its list operator, which a validator retrieves as a whole. The validator SHALL obtain the operator's key when it chooses to follow the list, not from the list itself, and SHALL NOT use a copy whose signature does not verify under that key. A list SHALL carry an identifier, `id`, a URL chosen by its operator that it does not reuse for another list. The validator SHALL obtain the identifier together with the key, and SHALL NOT use a copy whose `id` differs: an operator that signs more than one list with the same key, for example a list for tests next to its list for production, could otherwise have one served in place of the other. A validator SHALL NOT query a list operator per asset: that would tell the operator which verifier was seen, where and when.

**Freshness of a list.** A list of trusted verifiers SHALL carry the time at which it was issued, as `validFrom`, and its operator SHALL issue it again at least every 12 hours, also when nothing changes. A list of trusted verifiers, or a status list (§9.1, "Status lists"), is *fresh* if its `validFrom` is not later than now and now is no later than `validFrom` plus the validator's *freshness policy*: a period the validator chooses, which SHALL NOT exceed 7 days, and SHOULD NOT exceed 24 hours for a validator that decides on publication, such as a platform. The upper limit bounds how long after a status list's `validFrom` any validator, such as a viewer that cannot reach the verifier, can still show an asset revoked after it as valid; batching and spreading revocations (§7.4 items 5 and 7) add to the time from a withdrawal. A clock set back makes no copy fresh (§9.1, "Time"). A list that is not fresh SHALL NOT be used to trust a credential in §9.1 steps 2 and 3, nor to make a status list available in §9.1 step 6 (§9.1, "Status lists"); its `distrusted` marks and its compromise marks still apply. If no list the validator follows is fresh, §9.1, "Steps 2 and 3 with the lists", items 1 and 2, gives the result: marks that take trust away come first. A validator SHALL NOT replace a copy of a list with one that has an earlier `validFrom`, and SHALL NOT take a copy whose `validFrom` is later than now, nor apply any mark that only such a copy records: kept, such a copy would make every genuine copy look older and block it.

*Rationale: Appendix C, §8.5.*

### 8.6 Live query interfaces

A list operator MAY also offer a live query interface such as the [ToIP Trust Registry Query Protocol 2.0](https://trustoverip.github.io/tswg-trust-registry-protocol/approved/). A validator that uses one SHALL retrieve the current entry (status with date, `notAfter`, permitted levels) of every verifier on that list, independently of encountering assets, for example on a schedule or when a cached entry expires, and SHALL evaluate the claim time stamp locally. It SHALL NOT send a claim time stamp or any other per-asset value: a time stamp is nearly unique per asset, and a query triggered by an asset reveals when it was seen. Evaluating against the time of a validated time stamp follows the proposal in [CAWG identity issue #297](https://github.com/decentralized-identity/cawg-identity-assertion/issues/297); sending that time to the registry does not. For an entry retrieved through a live query interface, the time of retrieval takes the place of `validFrom`.

## 9. Validation

The requirements on how a manifest is built are requirements on the producer: which claim list an assertion is in (§5.1, Appendix A, §6.7), what other metadata the manifest carries (§6), and whether a `cawg.identity` assertion references `cawg.consent` (Appendix A). A validator is not required to check them, and the results in this section do not depend on them. A validator MAY report a violation that it finds; for thumbnails, §6.5 asks it to report one (SHOULD).

*Non-normative:* the conformance test set in [`conformance/`](../conformance/README.md) has cases with fixed inputs and expected outcomes for this section, for Appendix A, and for the verifier's checks of §6.

### 9.1 Per credential

**Content manifest.** The *content manifest* is found by the following walk, which this specification defines itself, whatever a C2PA implementation reports. It starts at the active manifest.

- **(a)** The current manifest's claim signature SHALL verify ("When a revocation counts", below, item 1); otherwise the asset has no content manifest.
- **(b)** If the current manifest is a standard manifest (a `c2ma` box, or a `c2md` box, which C2PA 2.5 §11.5 requires consumers to accept as a standard manifest), it is the content manifest.
- **(c)** If it is an update manifest (a `c2um` box, [C2PA 2.5 §11.3.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), its claim SHALL reference no hard binding assertion and exactly one ingredient assertion in total, and that assertion's `relationship` SHALL be `parentOf`. Its reference to a manifest is the `activeManifest` field in a `c2pa.ingredient.v3` assertion and the `c2pa_manifest` field in a `c2pa.ingredient` or `c2pa.ingredient.v2` assertion (each label with or without an instance suffix `__n`); any other such field is ignored. That reference SHALL resolve to a manifest in the same manifest store (for BMFF, the `original` and `update` boxes together, §9.4) that the walk has not visited (a label that is ambiguous leaves it unresolved, as C2PA 2.5 §9.4.1 says), and its hash SHALL match; for a `c2pa.ingredient.v3` assertion, a match of the hash in its `claimSignature` field suffices instead, as C2PA 2.5 §14.11.3.3.1 allows after a redaction. The walk continues with that manifest.
- **(d)** Otherwise the asset has no content manifest.

A compressed manifest (a `c2cm` box, C2PA 2.5 §11.5.2) is decompressed (C2PA 2.5 §14.5.4) and walked as the manifest it contains; the hash of a reference to it is computed over the `c2cm` box, as C2PA 2.5 §11.5.2 says. The labels of assertions are those of the assertion boxes that the claim's references resolve to. Only the box types named here are walked; any other gives no content manifest. For a valid result, the hard binding that this walk finds SHALL itself match the asset's bytes, as "When a revocation counts" (below, item 4, second condition) defines a match: a valid result never rests on C2PA having validated a different manifest ([C2PA 2.5 §14.12](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). Where the asset has no content manifest, the result is the C2PA failure, no credential in the asset counts, ingredients are not evaluated (§9.5), and §9.4 applies as for an asset without a manifest of its own. Whoever handles a file can bring this about, for instance by adding an update manifest whose `parentOf` ingredient is broken; that is no more than removing the manifest ("When a revocation counts", item 5). A validator SHALL take the model release assertions, the hard binding (step 4 below), the claim time stamp (steps 2 and 3 below), the `cawg.consent` assertion (Appendix A) and the `c2pa.created` action (§9.2) from the content manifest. Model release assertions in an update manifest (a `c2um` box) SHALL NOT be counted.

*Rationale: Appendix C, §9.1.*

**C2PA validation.** C2PA validation *succeeds* when the active manifest and the content manifest would each be Valid ([C2PA 2.5 §13.3.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_valid_manifest)), and the asset a Valid asset (C2PA 2.5 §13.3.3), if their signing credentials were trusted: the validator carries on with C2PA validation after `signingCredential.untrusted` as it would for a trusted signing credential, and no failure code other than `signingCredential.untrusted` is reported for those manifests. Only codes that the validator's own C2PA validation produces count: a code stored in a manifest, such as an ingredient assertion's `validationResults`, is never evidence of success or of a match (§9.5). The asset's content is then not modified since the content manifest was signed. They need not be Trusted (C2PA 2.5 §13.3.6). The credential's trust comes from the list of trusted verifiers, not from the claim signer, so `signingCredential.untrusted` is not a failure for this specification; any other C2PA failure code for those manifests is. This includes `signingCredential.ocsp.revoked`: a certificate that its own issuer revoked is more than one that the validator does not trust. Only an OCSP response that the manifest itself carries counts, so that every validator sees the same; a validator SHALL NOT fetch one ("No requests triggered by an asset", below). A producer could have its own signing certificate revoked to hide a revocation; "When a revocation counts" (below) therefore still applies. A validator MAY also require Trusted manifests as its own policy; it then reports C2PA's failure code.

A *trusted RFC 3161 time stamp* on the claim signature is one for which C2PA validation reports `timeStamp.trusted`: its time-stamping authority is on a TSA trust list that the validator follows ([C2PA 2.5 §13.4.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#time-stamp-authorities)), the time stamp is not rejected, and the claim is a version 2 claim or later (a `c2pa.claim.v2` claim, with a `sigTst2` time stamp). A version 1 claim never has a trusted time stamp: C2PA had no TSA trust lists before claim version 2, and c2pa-rs 0.92 reports `timeStamp.trusted` for any time-stamping authority on such a claim, so a claim signer could backdate with a time-stamping authority of their own. `timeStamp.validated` alone is not enough: it shows that the time stamp is well-formed and matches the signature, not who made it.

A *model release assertion* is an assertion that the claim references with the label `org.example.vmr.model_release`, with or without an instance suffix `__n`; an assertion in the store that the claim does not reference does not count. For each model release assertion in the content manifest, a validator SHALL perform the steps below. It SHALL issue the status code given for the first failing step ("On failure").

1. **Parse.** Parse the `COSE_Sign1` and the credential. The credential, like a status list, SHALL be I-JSON ([RFC 7493](https://www.rfc-editor.org/rfc/rfc7493)): in particular no object has two members with the same name, since parsers differ in which one they keep.

   Check the credential against the schema, and against the requirements of §4 that the schema cannot express: `depictedPersonsTotal` ≥ `depictedPersons`; `consentScope` lists its values in the order of §4.3.1; `validFrom` and `validUntil` are dates that exist in the calendar; `statusListIndex` is below 16,777,216 (§7.4 item 2); every hash in `c2paAsset` decodes as standard base64 (RFC 4648 §4, with padding). The schema's `format` keywords are annotations and are not asserted.

   The assertion itself is not checked against the CDDL here, except that it has no members other than `signer_payload`, `signature`, `pad1` and `pad2`, that `signature` holds a `COSE_Sign1`, that `pad1` and `pad2` hold only zeros (§5.1), and that no CBOR map in the assertion or in the `COSE_Sign1` has two entries with the same key ([RFC 8949 §5.6](https://www.rfc-editor.org/rfc/rfc8949#section-5.6)); a missing `signature` is malformed. A value that the assertion stores as text instead of a byte string (§5.1) SHALL be standard base64 (RFC 4648 §4, with padding); any other text is malformed. A missing `signer_payload`, and any other difference in it, is found by step 4.

   On failure: `org.example.vmr.credential.malformed`.
2. **Key and signature.** Take the signing key identified by `kid` from the issuer's entry in a list of trusted verifiers (§8); keys recorded for another verifier are not considered, so a `kid` whose DID is not the `issuer` finds no key. Before the signature is verified, in this order: a key marked compromised is not usable unless a time stamp excuses it; from *R* on, a key whose recorded algorithm is retired is not usable unless a time stamp excuses it (§8.1, §8.3).

   Then compare the header's `alg` with the algorithm recorded for the key, and verify the signature.

   On failure:
   - `org.example.vmr.status_unavailable` if no list the validator follows is fresh (§8.5), subject to "Steps 2 and 3 with the lists", items 1 and 2;
   - `org.example.vmr.untrusted_issuer` if no fresh list records a usable key with that `kid` for the issuer;
   - `org.example.vmr.credential.signature_mismatch` if `alg` differs from the recorded algorithm or the signature does not verify.

   "Steps 2 and 3 with the lists" below decides which of these applies, also with a single list: marks that take trust away come first, also on a list that is not fresh.
3. **Trusted issuer.** Check that the issuer is trusted, as described in §8.2. If this fails, the status bit of a bound credential is still checked ("When a revocation counts", below): a withdrawal is then not lost because the verifier is no longer trusted. Which status list counts here, and when a mark on another list makes this step fail, is set out in "Steps 2 and 3 with the lists" below, item 5. A validator MAY run the other steps for diagnosis, but they do not change the result.

   On failure:
   - `org.example.vmr.revoked` if the credential is bound and the bit is set;
   - `org.example.vmr.binding_mismatch` if step 4 fails;
   - otherwise `org.example.vmr.untrusted_issuer`.
4. **Binding.** Check that `c2paAsset` equals the assertion's `signer_payload`, and that its `hard_binding` (`alg`, and `hash` and `merkle` where present, `merkle` member by member; `hash` and `merkle` present exactly where the hard binding assertion has them) equals the hard binding assertion of the content manifest, which SHALL be `c2pa.hash.data` or `c2pa.hash.bmff.v3` (§5.1). The content manifest SHALL contain exactly one hard binding assertion that its claim references (in `created_assertions`, or for a version 1 claim in `assertions`; this specification does not accept one in `gathered_assertions`, as C2PA 2.5 §14.12 does not for a manifest found through update manifests): one with the label `c2pa.hash.data`, `c2pa.hash.boxes`, `c2pa.hash.collection.data`, `c2pa.hash.segment`, `c2pa.hash.bmff.v2` or `c2pa.hash.bmff.v3`, with or without an instance suffix ([C2PA 2.5 §14.10.1.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). Assertions in the store that the claim does not reference are ignored, as for model release assertions. Otherwise the hard binding SHALL be treated as a mismatch, also where C2PA reports a match for one of them (C2PA itself rejects such a manifest with `assertion.multipleHardBindings`). Where C2PA leaves out a hard binding's `alg` and the claim's algorithm applies, that effective algorithm is the one copied and compared. Values are compared, not encodings: a hash is compared as bytes, whether it is base64 text in the credential (§4.2) or a CBOR byte string in the assertion. Any difference, including a `sig_type` that differs only in the assertion, gives this step's code.

   That the hard binding matches the asset's bytes is checked by C2PA validation, which SHALL have succeeded, and SHALL hold for the content manifest that the walk of "Content manifest" found, as "When a revocation counts" (item 4, second condition) defines a match. If it has not, the asset's result is the C2PA failure, unless a credential is revoked by "When a revocation counts" (below).

   A hard binding with other exclusions than these SHALL be treated as a mismatch, because the credential binds `alg` and `hash`, not the exclusions, so excluded bytes could show anything: for `c2pa.hash.data`, more than one entry in `exclusions`, since the manifest store is one contiguous range, or an entry that contains anything other than the manifest store and zero padding (C2PA 2.5 §14.12.1 already requires this of the manifest checked against the asset, with `assertion.dataHash.mismatch`; a validator SHALL check it itself and not rely on its C2PA implementation); for `c2pa.hash.bmff.v3`, any entry in `exclusions` other than the C2PA `uuid` box (`xpath` `/uuid` with exactly one `data` entry, whose `offset` is 8 and whose `value` is the 16 bytes of the C2PA extended box type `D8FEC3D6-1B0E-483C-9297-5828877EC481`, [C2PA 2.5 §A.5.1.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_embedding_manifests_into_bmff_based_assets); no `subset`), `/mfra` and `/ftyp` without `data` or `subset`, and, where the map has both `hash` and `merkle`, `/mdat` with no `data` and a single `subset` entry at offset 16 and length 0. An entry SHALL have no members other than `xpath`, `data` and `subset`. C2PA allows more (`length`, `version`, `flags`, `exact`; [C2PA 2.5 §16.3.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_bmff_based_hash)), but the exclusions above need none of them, and each would let more bytes vary. This includes `/free` and `/skip`.

   Where `/ftyp` is excluded, the asset's `ftyp` box SHALL name as major and compatible brands only `isom`, `iso2` to `iso6`, `mp41`, `mp42`, `avc1`, `M4V ` and `qt  `, each compatible brand at most once; otherwise the hard binding SHALL be treated as a mismatch. The excluded box can change after signing: a HEIF or AVIF brand would make readers look for images, and other bytes could carry a value per copy. The brand check applies only where the hard binding is compared with the bytes of the asset being validated, that is to its content manifest. For an ingredient manifest (§9.5) and a recovered manifest (§9.4), the validator examines the exclusion list as below, without the brand check: their asset's bytes are not at hand.

   For a fragmented asset whose hard binding has `merkle`, the validator SHALL also check, itself, that the asset holds every chunk that the Merkle maps cover, each exactly once and in the order of its leaves, and that every top-level box after the initialization segment belongs to such a chunk or is an exclusion that this step allows; otherwise the hard binding SHALL be treated as a mismatch. C2PA 2.5 §16.3.2.6 validates one chunk at a time, and c2pa-rs 0.92 accepts a missing or a swapped segment, so an excerpt of the chunks, or a reordering, would otherwise keep the credential (compare §9.5). Each chunk carries its leaf index (`location`) in its C2PA merkle box. Like the brand check, this applies only to the content manifest of the asset at hand.

   The validator SHALL examine the exclusion list itself, also in an ingredient manifest (§9.5) and a recovered manifest (§9.4). C2PA's informational codes do not suffice: it issues `assertion.dataHash.additionalExclusionsPresent` ([C2PA 2.5 §14.12.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_validating_a_data_hash)) only for the manifest it checks against the asset, and `assertion.bmffHash.additionalExclusionsPresent` for `/ftyp` but not for `/free` and `/skip`. Where C2PA issues the data hash code, the validator SHALL also treat the hard binding as a mismatch.

   The content manifest SHALL NOT contain a multi-asset hash assertion (`c2pa.hash.multi-asset`, [C2PA 2.5 §16.3.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)) or the hash assertion of a part (a label ending in `.part`); if it does, the hard binding SHALL be treated as a mismatch. When the hard binding does not match the asset, C2PA validates a multi-asset hash instead and, if that matches, records no failure for the hard binding (C2PA 2.5 §14.12.4): content that the credential does not cover would then pass C2PA validation, while the hard binding assertion still equals the credential. This applies to an ingredient manifest (§9.5) and a recovered manifest (§9.4) as well.

   The content manifest, and an update manifest above it, SHALL NOT contain an embedded data assertion or an alternative content representation (§6.6); if one does, the hard binding SHALL be treated as a mismatch. Both carry content that the hard binding does not cover and that a consumer may present, so the credential would appear to cover content that no verifier saw. Like the brand check, this applies only to the content manifest of the asset at hand: in an ingredient or a recovered manifest it would only hide a revocation.

   Every top-level `uuid` box of a BMFF asset that carries the C2PA identifier SHALL have the `box_purpose` `manifest`, `original`, `update` or `merkle` (C2PA 2.5 Appendix A.5). There SHALL be at most one box with each of `manifest`, `original` and `update`, not both `manifest` and `original`, and boxes with `merkle` only where the hard binding has a `merkle` member. Otherwise the hard binding SHALL be treated as a mismatch: the exclusion of the C2PA `uuid` box covers every box with that identifier, so another one could carry a value per copy.

   The comparison of `c2paAsset` with the assertion and the hard binding assertion (the first paragraph of this step) decides whether the credential is bound; the other checks of this step are about the asset at hand and its manifests, and whoever handles the file can make them fail. If only those fail, a bound credential's status bit is still checked ("When a revocation counts", below).

   On failure: `org.example.vmr.revoked` if the credential is bound and the bit is set; otherwise `org.example.vmr.binding_mismatch`.
5. **Validity period.** Check that `validFrom` ≤ now, and that now < `validUntil` if `validUntil` is present. If this fails, the status bit of a bound credential is still checked ("When a revocation counts", below): a withdrawal is then not hidden by expiry, also not below another asset (§9.4, §9.5).

   On failure:
   - `org.example.vmr.revoked` if the bit is set;
   - otherwise `org.example.vmr.credential.expired`.
6. **Status.** Take the validator's held copy of the complete status list, if it is available ("Status lists", below), and check the bit.

   On failure:
   - `org.example.vmr.revoked` if the bit is set;
   - `org.example.vmr.status_unavailable` if no status list is available.

If all steps succeed, the result is `org.example.vmr.credential_valid`.

**When a revocation counts.** This is the one rule on when `org.example.vmr.revoked` takes precedence over other failures; steps 3 to 5, §9.2, §9.4 and §9.5 refer to it.

1. A credential is *bound* to a manifest when the comparison of step 4, first paragraph, succeeds for that manifest and that manifest's claim signature verifies. The validator SHALL establish the latter itself: the claim signature verifies when the `COSE_Sign1` signature over the claim verifies ([RFC 9052 §4.4](https://www.rfc-editor.org/rfc/rfc9052#section-4.4)), with the algorithm in its protected header, under the public key of the first certificate of the `x5chain` in its protected header, or, where the protected header has none, in its unprotected header, which C2PA 2.5 §13.5 requires validators to accept, for compatibility with earlier versions ([C2PA 2.5 §13.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). In the header used, the `x5chain` is the value under the integer label 33, or, if that is absent, under the string label `x5chain`; if both are present with different values, the signature does not verify. A single byte string is a chain of one certificate. The algorithm SHALL be one that C2PA 2.5 §12.3.1 allows, with the key type, curve and key size that C2PA 2.5 §12.3 requires for it; any other does not verify. Nothing else is considered here: not the rest of the unprotected header, not the certificates' validity, profile, trust or revocation, and not the time stamp (C2PA 2.5 Chapter 13, C2PA 2.5 §14.8 and C2PA 2.5 §14.9); these remain part of C2PA validation. The validator SHALL NOT depend on whether its C2PA implementation reports `claimSignature.validated`: C2PA validates an ingredient manifest by comparing hashes and need not verify its signature (C2PA 2.5 §14.11.3.3), and it may reject a claim on its certificate before verifying the signature (C2PA 2.5 §14.7).
2. For a bound credential that passes steps 1 and 2, the validator SHALL check the status bit whenever a status list is available, whatever else fails: C2PA validation of that manifest or of a manifest above it, the checks of step 4 on the asset at hand, step 3, or step 5. If the bit is set, the credential is `org.example.vmr.revoked`. For the asset, §9.2 puts this result before a C2PA failure and every other result; §9.4 and §9.5 apply it, with the exceptions they state (the shield of §9.5, and a credential bound to the asset's own manifest in §9.4). Whoever handles a file can add an update manifest, damage another assertion or change content bytes without breaking the claim signature; under a narrower rule that alone would hide a revocation.
3. A credential that is not bound gives no `revoked`, and its status bit is not checked: a credential copied onto another manifest cannot have that asset reported.
4. A whole manifest, with its hard binding, can still be copied onto other content. `org.example.vmr.revoked` therefore shows that the manifest's content was revoked. It shows that the asset at hand is that content only where all of the following hold:
   - the bound manifest is the asset's own content manifest;
   - its one hard binding assertion matches the asset's bytes: C2PA reports `assertion.dataHash.match` or `assertion.bmffHash.match` for it, for every chunk where it validates chunks, and no `mismatch` or `malformed` code for it; where C2PA reports neither a match nor such a code for it or for some chunk, the validator SHALL compare the hash of the assertion, or of every chunk, itself, and the comparison SHALL succeed;
   - every check of step 4 on the asset at hand passes, so that no content outside the binding is shown.

   Other C2PA failures, for instance of an update manifest above the content manifest, do not affect this: with these three conditions the bytes are the revoked content. In every other case (a hard binding that does not match, content outside the binding, a recovered manifest (§9.4), or an ingredient (§9.5)) the result SHALL NOT lead to automatic removal or blocking: a person reviews it first. The validator SHALL report the informational code `org.example.vmr.review_required` next to `org.example.vmr.revoked` if and only if no revoked credential is bound to the asset's own content manifest under these conditions, so that a platform can tell the two apart.
5. **Limit.** Whoever handles a file can still make a credential fail before its status bit is checked, for instance by making the model release assertion malformed (step 1, such as by changing its padding), by changing its `signer_payload` so that the credential is not bound, or by changing the `kid` so that step 2 fails. The effect is the same as removing the manifest, which anyone can do: the asset then has no valid credential, and §9.4 still permits a repository query. This specification guarantees no more than that: whatever is done to a file, its result is never better than if its manifest had been removed, and recovery through a soft binding stays possible.

**Steps 2 and 3 with the lists.** A validator follows one or more lists of trusted verifiers. The key is found by the credential's `issuer` and the `kid` of its protected header, in the issuer's entry on each list; a key recorded only in another verifier's entry is not the issuer's key. A mark that a list records for that `kid` in the issuer's entry applies to it, whatever key material another list records under the same `kid`. A compromise mark also applies to every key with the same key material, under any DID or `kid` (§8.1, "Keeping marks"). A validator SHALL determine the outcome of steps 2 and 3 in this order; the first item that applies decides:

1. **Compromise.** If any list the validator follows, fresh or not (§8.5), marks the key compromised since a date *C*, and the claim signature has no trusted RFC 3161 time stamp earlier than *C*: `org.example.vmr.untrusted_issuer`. Step 2 fails, and the status bit is not checked.
2. **No fresh list.** If no list the validator follows is fresh: `org.example.vmr.untrusted_issuer` if any list marks the issuer `distrusted`, otherwise `org.example.vmr.status_unavailable`.
3. **Usable key.** Within each fresh list on its own, the key with that `kid` in the issuer's entry is usable if that list does not mark it compromised, or a time stamp excuses the mark; from *R* on, if its recorded algorithm is not retired on that list, or a time stamp excuses it (§8.3); and, for an AKP key, if its own `alg` member equals the recorded algorithm (§8.1). If no fresh list has a usable key: `org.example.vmr.status_unavailable` if a list that is not fresh has one by these rules, since that condition is temporary; otherwise `org.example.vmr.untrusted_issuer`.
4. **Signature.** A list is a *verifying list* if it has a usable key whose recorded algorithm equals the header's `alg` and under which the signature verifies. If there is none: `org.example.vmr.credential.signature_mismatch`.
5. **Trust.** Step 3 fails if any list the validator follows, fresh or not, marks the issuer `distrusted`, or if no verifying list trusts the issuer for this credential (§8.2). The status bit of a bound credential is then still checked ("When a revocation counts"), from a status list that a verifying list records: `org.example.vmr.revoked` if the bit is set; otherwise `org.example.vmr.binding_mismatch` if step 4 fails, and `org.example.vmr.untrusted_issuer` if it does not.
6. **Deciding lists.** Otherwise the verifying lists that trust the issuer are the *deciding lists*, and steps 5 and 6 take the status list from them. The bit counts as set if the status list is available (below) under any deciding list and shows it set; as clear if it is available under at least one and shows it clear; a status list is unavailable only if it is available under none of them. The same applies to the verifying lists in item 5.

**Time.** A validator SHALL take *now* from a source of time that an attacker on the network cannot set, such as a local clock synchronised with Network Time Security ([RFC 8915](https://www.rfc-editor.org/rfc/rfc8915)). *Now* SHALL NOT be earlier than the latest `validFrom` of any list or status list the validator has accepted. If its clock shows an earlier time, the validator SHALL treat no list of trusted verifiers and no status list as fresh, so that a clock set back cannot make old copies fresh again and newer copies look as if they come from the future.

**Status lists.** How a validator retrieves and accepts a status list is set out here and in the paragraphs below; when one is fresh, in §8.5. A validator SHALL NOT request status in any way that identifies the credential or the asset, for example with a query parameter, a per-credential URL or a per-index request.

**No requests triggered by an asset.** While validating an asset, a validator SHALL NOT make any network request other than retrieving a remote manifest (§6.1 item 2) and querying a manifest repository (§9.4). In particular, it SHALL NOT resolve the issuer's DID or the `kid`, SHALL NOT retrieve `credentialSchema.id`, and SHALL NOT check online whether a certificate in a C2PA Manifest is revoked; only an OCSP response stored in the manifest counts ("C2PA validation", above). Each such request tells its recipient when and from where an asset is being examined, and a DID document is served by the verifier, which holds the register.

A validator SHALL retrieve status lists (step 6) independently of encountering assets. It does not need DID documents, since keys come from the list (step 2). It retrieves, on a schedule or when a cached copy expires, every status list URL that the lists it follows record. If it meets a `statusListCredential` that the lists do not record for that issuer, or one for which it holds no current copy, it SHALL NOT fetch it at that moment; the result is `org.example.vmr.status_unavailable`. A retrieval triggered by an asset would tell the verifier, and anyone watching the network, when and from where an asset of that verifier is being looked at. With a small verifier that narrows down who is depicted.

A validator SHALL keep, for each status list URL, the latest `validFrom` of any copy it has accepted: the *floor*. A retrieved copy of a status list, from the verifier, a mirror or a cache, SHALL replace the validator's held copy only if all of the following hold, judged for the URL and not for a credential:

- its `id` equals the URL, and a list the validator follows records that URL for its `issuer`, and no list it follows records that URL for another issuer;
- it is secured as §4.4 items 5 and 6 describe, and its signature verifies under a key that the same list records for that issuer, with the recorded algorithm, not retired on that list from a date *R* ≤ now; no list the validator follows marks that key compromised, whatever the date of the mark;
- its payload is I-JSON, its `type`, `credentialSubject.type` and `statusPurpose` are as below, and its `encodedList` decodes to a size within the bounds below;
- its `validFrom` has the form of §8.1 (RFC 3339 ending in `Z`, whole seconds), is not later than now, and is not earlier than the floor.

Otherwise the validator keeps the held copy, also when the held copy no longer meets the conditions for being available, for example because its key has since been marked compromised or its algorithm retired; the status list is then not available until a copy that meets them arrives. A verifier publishes such a copy with another key at its next publication (§7.4 item 9, §8.3). Without this rule a mirror, a cache or whoever controls the network could serve a copy signed before a revocation, still within the freshness policy, and so undo the revocation for up to that policy's length, also for published assets.

For steps 3, 5 and 6, the held copy of a status list counts as *available* only if all of the following hold:

- it is secured in the same way as the credential (§4.4 items 5 and 6), and its signature verifies with the key that the list supplying it ("Steps 2 and 3 with the lists", items 5 and 6) records for the credential's issuer under the `kid` in its header. That key SHALL NOT be marked compromised on any list the validator follows, fresh or not, whatever the date of the mark, its recorded algorithm SHALL NOT be retired on the supplying list from a date *R* ≤ now, for an AKP key its own `alg` member SHALL equal the recorded algorithm, and the header's `alg` SHALL equal that algorithm: a status list has no claim time stamp;
- its payload is I-JSON (step 1);
- its `issuer` equals the credential's `issuer`;
- its `type` is `["VerifiableCredential", "BitstringStatusListCredential"]` and its `credentialSubject.type` is `BitstringStatusList`;
- its `id` equals `statusListCredential`, and the list under which the validator takes it ("Steps 2 and 3 with the lists", item 6) records that URL for the issuer, and no list the validator follows, fresh or not, records that URL for another issuer (§8.1);
- its `credentialSubject.statusPurpose` is `revocation`;
- its `encodedList` decodes as Bitstring Status List 1.0 prescribes (multibase base64url without padding, then GZIP), to at least 131,072 and at most 16,777,216 entries (§7.4 item 2), and `statusListIndex` lies within them; a validator stops decompressing beyond that size;
- it has a `validFrom` in the form of RFC 3339 ending in `Z` (§8.1);
- it is fresh (§8.5);
- if it has `validUntil`, now is earlier than `validUntil`.

Other members, such as `@context`, are not checked.

The bit for a credential is the one at `statusListIndex`, counted from the most significant bit of the first byte, as in Bitstring Status List 1.0. A set bit means revoked.

Unlike credentials, a status list carries its full publication time. It is one shared document, so its time links nothing.

### 9.2 Per asset

An asset has a **valid verified model release** if and only if:

1. there is at least one `org.example.vmr.model_release` assertion;
2. every one of them is `org.example.vmr.credential_valid`;
3. there is exactly one (§3.2, principle 2). This also rejects the same credential embedded twice;
4. its `depictedPersons` equals its `depictedPersonsTotal`.

The result for the asset SHALL be the first of the following that applies:

1. C2PA validation failed (§9.1, "C2PA validation"), for the active manifest or the content manifest: C2PA's own failure code, unless a credential of the content manifest is `org.example.vmr.revoked` by "When a revocation counts" (§9.1), or §9.5 gives `org.example.vmr.revoked`; then that is the result. Where there is no content manifest (§9.1, "Content manifest"), the C2PA failure code is the result; where C2PA reports no failure, it is `claim.hardBindings.missing`, the code C2PA 2.5 §14.12 uses when it finds no manifest with a hard binding. Where C2PA reports success but the hard binding of the content manifest does not match the asset's bytes (§9.1, "Content manifest"), the C2PA failure code is the `mismatch` code that C2PA 2.5 defines for that kind of hard binding (for instance `assertion.dataHash.mismatch` or `assertion.bmffHash.mismatch`).
2. There is no model release assertion: no code of this specification; the asset does not have a valid verified model release.
3. Any credential is `revoked`: `org.example.vmr.revoked`.
4. The content manifest declares wholly generated content (below): `org.example.vmr.synthetic_conflict`.
5. Condition 2 fails: the code of the first credential, in the order the claim lists the assertions (for a version 2 claim, `created_assertions` before `gathered_assertions`), that is not `credential_valid`.
6. Condition 3 fails: `org.example.vmr.multiple_credentials`.
7. Condition 4 fails: `org.example.vmr.count_mismatch`.
8. A check on consent references fails (Appendix A step 3): `org.example.vmr.consent_reference_mismatch`.
9. Otherwise: `org.example.vmr.credential_valid`, and the asset has a valid verified model release.

For a recovered manifest (§9.4) and a derived asset (§9.5), those sections add to this list, among them the optional `org.example.vmr.derived_unbound`. Both say when their result replaces the C2PA failure of item 1: a recovered `revoked` or `recovered_unbound` replaces it, since recovery serves assets whose own manifest is missing or broken, and so does `revoked` from an ingredient.

Appendix A is a proposed extension, because CAWG has not yet settled how `cawg.consent` refers to other assertions. Its step 3 nevertheless applies to validators now, through item 8: a consent reference to a model release assertion that does not match would otherwise go unnoticed.

Revocation comes first, before a C2PA failure too (item 1, §9.1 "When a revocation counts"), because it is the one result that a platform must act on whatever else is wrong. §9.4 and §9.5 give it the same precedence. An asset "evaluates to" a code in §9.4 and §9.5 in this sense.

The effective statement for the asset is the credential's own aggregate, with exactly these members: `depictedPersons` (which equals `depictedPersonsTotal` by condition 4), `minimumAge`, `consentScope` (in the order of §4.3.1), `identityAssurance`, `subjectBinding`, and `validUntil` if the credential has one. With `validUntil` a platform that shows the statement can then tell when it ends.

If the content manifest declares that the asset was generated wholly by an algorithm (digital source type `http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia` or `http://cv.iptc.org/newscodes/digitalsourcetype/algorithmicMedia` in a `c2pa.created` action, compared as exact strings), the asset does not have a valid verified model release, whatever its credentials say. The result is `org.example.vmr.synthetic_conflict`.

A user interface SHOULD show only the effective statement, not the credential itself.

Credentials in ingredient manifests SHALL NOT be counted towards a valid result, except those of the content manifest (§9.1); §9.5 uses them for `org.example.vmr.revoked`.

### 9.3 Checking published assets again

**After publication.** A validator that publishes an asset because it has a valid verified model release SHALL keep, for as long as it publishes the asset, the secured credential (the `COSE_Sign1`) and the time of the trusted claim time stamp that it used and the signature algorithms of that time stamp and of its certificate chain (§8.3), or the fact that there was none. It SHALL repeat steps 2, 3, 5 and 6 of §9.1 for that credential, taking step 4 as passed, each time it retrieves a status list or a list of trusted verifiers, and also, whether or not a retrieval succeeded, when a copy it holds stops being fresh and when the credential's `validUntil` passes, without retrieving the asset and without any request that identifies the credential (§9.1). If a step fails, the asset no longer has a valid verified model release from that moment, with that step's code. The validator SHALL then no longer present the asset as having one. What else it does with the asset, such as removing it, is its own policy or set by law.

*Rationale: Appendix C, §9.3.*

### 9.4 Recovery through a soft binding

Ordinary editing, for example recompression or cropping, usually removes the C2PA Manifest. To make the verified model release recoverable, a producer SHOULD:

- add a `c2pa.soft-binding` assertion ([C2PA 2.5 §16.3.7](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#soft_binding_assertion)), using an algorithm from the C2PA soft binding algorithm list;
- register the manifest with a manifest repository that implements the C2PA Soft Binding Resolution API ([C2PA 2.5 §16.3.7.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_soft_binding_resolution_api)).

This specification adds nothing to these mechanisms. Its rules are about how a validator treats a manifest found through them, plus three points for time-based media and repositories:

- For video and audio, a producer SHOULD compute the soft binding per time interval, with one block per interval and a `timespan` scope in milliseconds ([C2PA 2.5 §16.3.7](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#soft_binding_assertion)). An excerpt can then be traced to its source.
- The manifest registered with a repository SHOULD be the manifest store of the published asset itself. For formats other than JPEG, PNG and GIF it SHALL be: a separately signed copy (a sidecar) is a hash over the original file, and in those formats the embedded manifest changes the hashed bytes (§7.1), so its credentials would fail step 4 of §9.1. For BMFF, the manifest store is in the C2PA `uuid` box with `box_purpose` `manifest`; after an update manifest it is split over the boxes with `box_purpose` `original` and `update`, which are registered together ([C2PA 2.5 Appendix A.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_embedding_manifests_into_bmff_based_assets)).
- A validator SHOULD send only a few soft binding values per asset, for example one per sampled interval up to a small fixed number, with the intervals spread over the whole asset. For time-based media with more than one sampled interval, a validator SHOULD treat a manifest as found only when at least two intervals match the same manifest. A single generic frame, such as a black frame or a fade, can otherwise tie unrelated content to a revoked release. Every value sent tells the repository something about the asset.

When the asset has no valid C2PA Manifest of its own, or its own manifest has no credential that is `org.example.vmr.credential_valid`, a validator MAY query a manifest repository with the asset's soft binding values. It SHOULD use `/matches/byBinding` rather than `/matches/byContent`, so that the repository does not receive the asset itself. If a manifest is found:

1. The recovered manifest is the content manifest that the walk of §9.1 ("Content manifest") finds in the manifest store that was found, starting at that store's active manifest, also where the repository matched another manifest in it; its claim time stamp is the one evaluated (§8.2). For BMFF, the boxes with `box_purpose` `original` and `update` together form that manifest store, and the active manifest is the last one in the `update` box (C2PA 2.5 Appendix A.5). If the walk finds no content manifest, item 5 applies. The validator validates the recovered manifest's model release assertions as in §9.1, and the recovered manifest itself with C2PA validation. A failed match between the recovered manifest's hard binding and the asset at hand (`assertion.dataHash.mismatch`, `assertion.bmffHash.mismatch`) is expected; it is ignored, as is `signingCredential.untrusted` (§9.1, "C2PA validation"); no other C2PA failure is. A recovered manifest with another C2PA failure is used for item 2 only, as far as "When a revocation counts" (§9.1) allows; otherwise item 5 applies. Step 4 of §9.1 still applies: each credential's `hard_binding` SHALL equal the recovered manifest's hard binding.
2. If any credential is `org.example.vmr.revoked`, the result is **`org.example.vmr.revoked`**.
3. Otherwise, if the recovered manifest does not declare wholly generated content (§9.2), every credential is `org.example.vmr.credential_valid` as in item 1, conditions 3 and 4 of §9.2 hold and no check on consent references fails (Appendix A), the result is **`org.example.vmr.recovered_unbound`**. Only the C2PA comparison of the recovered hard binding with the asset's bytes is excused, not the comparison of step 4. This means: a verified model release exists for an original that resembles this asset.
4. Otherwise, if §9.5 gives `org.example.vmr.revoked` for the recovered manifest, taken as a derived asset of its own ingredients, the result is **`org.example.vmr.revoked`**.
5. Otherwise, the result is the same as if no manifest had been found.

Where the asset has a manifest of its own that failed C2PA validation, a result of items 2 to 4 replaces that failure code as the asset's result; with item 5, the C2PA failure code stays. Where the asset has a valid manifest of its own, only a result `org.example.vmr.revoked` (item 2 or item 4) replaces its result, and not when a credential is bound to the asset's own content manifest, passes steps 1 to 4 of §9.1, and that manifest's hard binding matches the asset's bytes as "When a revocation counts" (§9.1, item 4) defines it: the asset is then what that credential describes, also when its own status is temporarily unavailable, and a recovered manifest of the same content says nothing more about it. Only a credential that a trusted verifier signed qualifies, so that someone handling the file cannot block recovery with a credential of their own. Where the asset's own manifest gives `org.example.vmr.revoked` (§9.1, §9.5), that stays the result, whatever the recovered manifests give.

If more than one manifest is found, the validator evaluates each by items 1 to 5. If any of them gives `org.example.vmr.revoked` (item 2 or item 4), the result is `org.example.vmr.revoked`, with the same exception for a credential bound to the asset's own manifest as above, which leads to review by a person, not to automatic removal (below). Otherwise, if their results differ, the result is the same as if no manifest had been found, and the validator SHOULD report the asset for review by a person. A manifest that someone registers with the soft binding values of another asset could otherwise decide that asset's result, or hide its revocation. The validator SHOULD give the person who reviews the match every manifest found.

A validator SHALL NOT report a valid verified model release on the basis of a soft binding match. A soft binding can collide, or be copied onto different content (C2PA Security Considerations §4.3.2.6). A match may therefore support a decision to restrict use, but never a decision to allow it.

`org.example.vmr.revoked` found through a soft binding SHALL NOT lead to automatic removal or blocking: a person reviews the match first. Someone can copy the watermark of a revoked asset onto other material to have that material removed.

*Non-normative:* `recovered_unbound` gives a platform something to act on. It can ask the uploader for the original with its manifest. It can also have a person compare the asset with the thumbnail in the recovered manifest, if it has one.

**After a withdrawal.** A repository keeps a revoked manifest unchanged. Removing its thumbnail would make C2PA validation reject the claim (`assertion.missing`, [C2PA 2.5 §14.10.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), and the manifest would no longer be usable for item 2: a manifest recovered with that failure still counts for `revoked` only if its claim signature verifies, and removing an assertion that the claim lists is not reliable to tolerate. A repository, and a platform that recovers a manifest, SHOULD NOT show the claim thumbnail of a manifest whose credential is revoked, except to a person reviewing the match.

A verifier SHALL NOT operate a repository that holds manifests with its credentials, or have one operated on its behalf. A watermark payload used as a soft binding SHALL be random per asset, and SHALL be chosen and embedded before the first pass (§7.1 step 1). It SHALL NOT depend on the manifest, its label or its identifier: a watermark scheme that encodes the manifest identifier, or that receives an identifier from the repository at registration, cannot be used, because embedding it would change the hashed bytes after the verifier signed. It SHALL NOT be derived from a person, a producer or a time.

### 9.5 Derived assets: excerpts, fragments and compilations

An excerpt, a trimmed or re-encoded version, or a compilation is a new asset with its own manifest. The source asset appears in it as an ingredient (`parentOf`, `componentOf` or `inputTo`, [C2PA 2.5 §16.5.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_relationship)). C2PA does not evaluate the hard bindings of ingredients (C2PA 2.5 §14.11.3.3.1). An ingredient therefore does not show that the new asset has anything to do with the source. The rules below apply to an ingredient of any relationship: an asset used as input, for example to a generative edit, can still show the persons it depicts.

- A derived asset has a valid verified model release only through its own credentials (§9.1, §9.2). They count the persons depicted in the derived asset itself.
- A validator SHALL NOT report a valid verified model release on the basis of a model release assertion in an ingredient manifest. The content manifest (§9.1) is not an ingredient in this sense: the asset's content is validated against its hard binding.
- A validator SHALL use an ingredient manifest when its own validation finds that the ingredient assertion's reference to it holds (`ingredient.manifest.validated` or `ingredient.claimSignature.validated`, [C2PA 2.5 §14.11.3.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)) and that the ingredient's claim signature verifies. Other failure codes for that ingredient do not exclude it, and the results that the ingredient assertion stores (`validationResults`, which step 5 of C2PA 2.5 §14.11.3.3 returns next to the validator's own) are not used: the producer of the derived asset writes them, and could otherwise exclude a revoked ingredient. An ingredient can only make the derived asset revoked, and only through a credential that a verifier signed and that is bound to the ingredient's own hard binding (§9.1 step 4), so a damaged ingredient can at most cause a false alarm. Ingredients are used also when the derived asset's own manifest fails C2PA validation, for `revoked` only (below), but not when the asset has no content manifest (§9.1); this applies to the asset at hand, not to a recovered manifest, which with such a failure is used for item 2 of §9.4 only (§9.4 item 1). A producer can still leave an ingredient out, or break its signature, and so remove this signal; then only recovery through a soft binding (§9.4) remains.
- The rules below apply per level. Each ingredient is first evaluated as an asset in its own right, with these same rules, including the order of §9.2 and the checks of Appendix A on its own `cawg.consent`, and with its own claim time stamp, except that C2PA does not compare its hard binding with any bytes, and that item 1 of §9.2 does not apply to it: an ingredient that is used (above) is evaluated whatever other C2PA codes it has. Step 4 of §9.1 still compares each of its credentials with the ingredient manifest's own hard binding. An ingredient that has at least one credential of its own, all of them `org.example.vmr.credential_valid`, and that does not fail C2PA validation itself, shields what lies below it, by the rule below, even if its result is not valid for another reason, such as `count_mismatch`.
- If an ingredient evaluates to `org.example.vmr.revoked`, the result for the derived asset SHALL be `org.example.vmr.revoked`, unless the derived asset's own manifest passes C2PA validation and it has at least one credential of its own and all of them are `org.example.vmr.credential_valid`. In that case, the derived asset's own result applies, even if it is not valid for another reason, such as `count_mismatch`. Otherwise `revoked` replaces whatever other result §9.2 gives the derived asset, including `synthetic_conflict` and a C2PA failure of the derived asset (§9.1, "When a revocation counts", which also says that this result is reviewed by a person): a producer could otherwise damage its own manifest, for example with a stored ingredient failure that C2PA reports, to hide the revocation.
- Otherwise, if the derived asset has no credentials of its own and an ingredient evaluates to a valid verified model release or to `org.example.vmr.derived_unbound`, a validator MAY report `org.example.vmr.derived_unbound`. Like `recovered_unbound` (§9.4), this is never a valid result.

**Issuing for a derived asset.** A credential for a derived asset is issued like any other (§4.2, §6, §7.1 to §7.4), with the additions below. An asset made from original recordings (§7.2), such as an excerpt of a recording, is not a derived asset in this sense: a derived asset has its source asset as a C2PA ingredient, and an original recording is not one.

1. every covered person's consent SHALL include `derivative_works` (§4.3.1);
2. the credential's `consentScope` SHALL NOT be wider than what each covered person consented to for the source;
3. the verifier SHALL record the credential in its register like any other, so that a withdrawal (§7.4 item 4) also revokes it, and so that the person can see it when they ask which credentials cover them.

*Non-normative:* a verifier can issue a credential for a derived asset at low cost. It already has the persons in its register, so it only needs to establish who is depicted in the derived asset. A compilation of assets from different verifiers needs one verifier that covers all its persons and checked their sessions (§7.2); the credentials of the sources do not carry over. A `c2pa.soft-binding` with a `timespan` scope (C2PA 2.5 §16.3.7) lets an excerpt be traced to its source through §9.4.

### 9.6 Status codes

*Non-normative:* this table collects the codes defined in Appendix A, §6.5 and §9. The sections named decide when each code applies.

| Code | Applies to | Meaning | Section |
|---|---|---|---|
| `org.example.vmr.credential_valid` | credential; asset | The credential passed every step of §9.1. For an asset: §9.2 holds, and the effective statement applies. | §9.1, §9.2 |
| `org.example.vmr.credential.malformed` | credential | Not a valid `COSE_Sign1`, not a valid credential, or padding that is not zero. | §9.1 step 1, §4.4, §5.1 |
| `org.example.vmr.untrusted_issuer` | credential | No usable key on the list, or the issuer is not trusted for this credential. | §9.1 steps 2 and 3 |
| `org.example.vmr.credential.signature_mismatch` | credential | The signature does not verify with the key from the list. | §9.1 step 2 |
| `org.example.vmr.binding_mismatch` | credential | The credential belongs to other content, the hard binding is of another kind than §5.1 defines, it has exclusions beyond those §9.1 step 4 allows, or another check of §9.1 step 4 on the asset fails (for instance embedded data, an extra `uuid` box, a brand, or chunks a Merkle tree does not cover). | §9.1 step 4 |
| `org.example.vmr.credential.expired` | credential | Outside `validFrom` and `validUntil`. | §9.1 step 5 |
| `org.example.vmr.revoked` | credential; asset | The status bit is set, also when the credential has expired or its verifier is no longer trusted. For an asset also through a recovered manifest or an ingredient. | §9.1 steps 3 to 6 and "When a revocation counts", §9.2, §9.4, §9.5 |
| `org.example.vmr.status_unavailable` | credential | No fresh, authentic copy of the status list, or no fresh list of trusted verifiers. | §9.1 steps 2 and 6 |
| `org.example.vmr.multiple_credentials` | asset | More than one model release assertion. | §9.2 |
| `org.example.vmr.count_mismatch` | asset | `depictedPersons` differs from `depictedPersonsTotal`. | §9.2 |
| `org.example.vmr.synthetic_conflict` | asset | The content manifest declares wholly generated content. | §9.2 |
| `org.example.vmr.consent_reference_mismatch` | asset | A consent reference to a model release assertion fails a check. | Appendix A |
| `org.example.vmr.recovered_unbound` | asset | A valid release exists for a resembling original found through a soft binding. Never valid. | §9.4 |
| `org.example.vmr.derived_unbound` | asset | Only an ingredient has a valid release. Never valid. Optional. | §9.5 |
| `org.example.vmr.review_required` | asset, informational | Next to `revoked`, if and only if no revoked credential is bound to the asset's own content manifest with a hard binding that matches the asset's bytes and with every check of §9.1 step 4 on the asset passing (§9.1, "When a revocation counts", item 4). The result may not lead to automatic removal or blocking. | §9.1 |
| `org.example.vmr.thumbnail_present` | asset, informational | An ingredient thumbnail, or a claim thumbnail in an ingredient manifest; also, where §6.5 recommends reporting it, a claim thumbnail in the content manifest or an update manifest above it (§6.5). Reported next to the result; does not change it. Applies to any asset whose C2PA validation succeeded, with or without a model release assertion. | §6.5 |

*Non-normative:* the codes differ in whether they can change for the same asset. `status_unavailable` is temporary: the same asset may be valid once a fresh list is retrieved, so a platform can try again. `untrusted_issuer` can change when a list changes: a verifier may be reinstated on a list; a compromise mark or a `distrusted` status is kept (§8.1), so `untrusted_issuer` from one of those does not change back, nor from a retired algorithm, which is kept as well. A status bit, once set, stays set (§7.4 item 6), so `revoked` from step 6 does not change back. `credential.expired` stays once `validUntil` has passed. The other codes depend only on the asset and the credential, and do not change.

A failed C2PA validation is reported with C2PA's own code. An asset without any model release assertion has no result code from this specification: it does not have a valid verified model release.

## 10. Privacy considerations

*This section is non-normative.*

- **What a credential reveals:**
  - that *n* of *N* depicted persons were verified by this verifier;
  - the effective age threshold, consent scope and assurance;
  - the issuance day.
  
  Of these, the verifier's identity and the issuance day are shared with the person's other assets, and often more ("Values that stay the same for a person", below). The verifier's identity is also shared with all of that verifier's other clients.
- **Small verifiers.** If a verifier has few clients, or few clients in one region, then naming it narrows the anonymity set. Validators and list operators should prefer verifiers with large, diverse client bases.
- **Assets with one person.** In an asset with a single depicted person, a revocation usually reveals that this person withdrew consent; it can also follow from a missing original (§7.2) or a final file that does not match (§7.1 step 4). It reveals nothing about the person's other assets, provided §7.4 is followed.
- **Issuance day.** All assets from one recording session will usually share an issuance day. They are typically linkable through their content anyway. Credentials covering one person across sessions on different days share nothing in the credential that credentials of other persons do not also share, apart from the values listed under "Values that stay the same for a person" below; an ingredient used in several sessions would link them as well (§6.6).
- **Claim time stamps.** The claim time stamp (§9.1, "C2PA validation") is public and has sub-second precision, and a time-stamping authority often numbers its tokens in sequence. Assets signed in one run are linkable through their time stamps, also when they come from different sessions or are signed through a shared signing service. §7.1 step 4 therefore asks producers not to sign different sessions in one run; sessions signed minutes apart are still linkable.
- **The verifier's register.** The verifier necessarily keeps a register that relates credentials to persons, for example to produce supporting documents on request. This register is the single point at which assets become linkable. It is subject to data-protection law and to the requirements of the list operators, not to this specification. Where the assets depict sexual activity, the register is very likely data concerning a person's sex life, a special category under [GDPR Art. 9(1)](https://gdpr-info.eu/art-9-gdpr/). Processing it then needs an exception under Art. 9(2), presumably explicit consent, and, being large-scale processing of such data, a data protection impact assessment under [Art. 35(3)(b)](https://gdpr-info.eu/art-35-gdpr/).
- **Remote manifests.** A validator that retrieves a remote manifest (`dcterms:provenance`, §6.1 item 2) tells its host that the asset is being examined, as a repository lookup does. Its URL is the producer's choice, so §6.1 limits what it may contain: its host is shared with other producers' assets, so that it does not stand for a person, and it may not be the verifier: the verifier could otherwise relate each retrieval to persons through its register.
- **A dishonest verifier.** A verifier sees every person it verifies and chooses every status index (§7.4 item 1). It could choose indexes, or other values it sets, so that someone it tells how can link a person's assets. Nobody outside can tell a randomly chosen index from a chosen one. Like the register, this rests on certification and audit, not on anything a validator can check.
- **Repository lookups.** A query for a soft binding tells the repository that someone is examining that asset. Keeping the repository separate from the verifier (§9.4) means that no single party learns both who is depicted and who is looking. `byBinding` queries reveal less than `byContent` queries.
- **Values that stay the same for a person.** `identityAssurance`, `minimumAge`, `validUntil` and, in assets with one person, `consentScope` are often the same in all of a person's assets. A rare value links: at a verifier issuing 100 credentials a day, a person's own assets would make up about 83% of all credentials sharing one exact `validUntil` date, which is why §4.1 allows only the start of a quarter. Within one verifier they split its clients into groups. §4.2 therefore asks verifiers to state the lowest value the producer asks for, and producers to ask for one fixed set of values.
- **The credential in a published asset.** The register is not the only personal data. Next to an image of a recognisable person, the credential states facts about that person: that they were at least 18 or 21 when recorded, and what they consented to. Platforms, repositories and validators that process such assets may therefore process personal data, and with sexual content possibly data concerning a person's sex life (GDPR Art. 9). This specification does not settle their obligations, including whether they may keep a revoked asset to recognise it later (§9.4). It keeps what they process small: no identifier, no date of birth, no exact age.
- **Repositories after a withdrawal.** A repository keeps the manifest of a revoked asset, because that is what keeps the asset recognisable as revoked (§9.4). Any thumbnail in that manifest therefore stays stored after the person withdrew consent to being depicted. §6.5 discourages claim thumbnails for that reason, and §9.4 asks repositories and platforms not to show them once revoked. Without a thumbnail, a person reviewing a revoked match has only the match itself to go on, which leaves some room for a copied watermark to cause a wrongful removal.
- **Withdrawing everything at once.** Someone who holds several of a person's assets can see their bits flip when the person withdraws (§7.4 items 5 and 7). Spreading the revocations over time makes this harder but not impossible, and the person may prefer speed. In numbers: someone who follows 100 assets of one verifier, 5 of them the person's, and assumes that about 10% of credentials are revoked in a year, would see about one unrelated revocation over four weeks next to the person's five. Spread over four weeks, still about 87% of the changes they see are the person's; in one daily publication, about 99.5%. Spreading helps mainly against someone who follows thousands of assets. A revocation mechanism that links nothing needs cryptography without an interoperable profile yet (Appendix F, resolved issue 3).
- **The producer's certificate and identity assertion.** All assets signed with the same claim signing certificate, or carrying the same producer `cawg.identity` assertion (Appendix A), are linkable as that signer's assets. For a studio, this links an asset to the studio, not to a person. For a producer who works alone and is depicted, a personal certificate would link all of that person's assets and could name them, whatever the credential does. §6 forbids that, but neither verifiers nor validators can enforce it. Signing services and tool certificates are the practical way to meet it. Likewise, only the producer can avoid using one ingredient in assets of different sessions that depict a common person (§6.6): a verifier would have to keep the ingredient identifiers of every asset it covers, and cannot see other verifiers' sessions.
- **Metadata outside the manifest.** Device serial numbers, location and names in EXIF or XMP would undo the unlinkability of the credential. §6.1 therefore allows only a short list of asset metadata in the whole published asset, and the verifier checks the first-pass file against it. Metadata that a platform adds after distribution is outside this specification.
- **Manifests added later.** A platform that adds an update manifest writes into the asset after the producer and the verifier are done. §6.6 asks it not to add an identifier that is the same across a person's assets, such as an uploader account. Nobody checks this before publication.
- **Fingerprints of tools.** The length of the padding (§5.1), the choice between byte strings and text (§5.1), the claim generator and the order of assertions differ between producing tools. They can show which tool or which producer made an asset. They are the same for all persons that producer works with, so they do not single out a person, except where the producer is the depicted person (see the producer's certificate above).
- **Not addressed:** recognition of a person from the image content itself.

## 11. Security considerations

*This section is non-normative.*

- **Binding to content.** The binding (§5.1) relies on the hard binding of the content manifest matching the asset's bytes, which the validator establishes for that manifest (§9.1, "When a revocation counts", item 4), and on the limits that §9.1 step 4 sets on what may be excluded from the hash.
- **A revoked manifest on other content.** Anyone can copy a whole revoked manifest, or cite it as an ingredient, next to other content, and so have the copies they deliver reported as revoked. Only a revocation through a credential bound to the asset's own content manifest, with a hard binding that matches the asset's bytes and every check of §9.1 step 4 on the asset passing, may lead to automatic removal; every other one is reviewed by a person (§9.1, "When a revocation counts"), so that genuine copies of that other content are not blocked by a perceptual hash taken from the false report.
- **Damaging a file instead of stripping it.** Someone handling a file can damage the model release assertion so that its revocation no longer shows from the file itself. That is no more than removing the manifest: recovery through a soft binding stays possible (§9.1, "When a revocation counts", item 5).
- **Synthetic content.** A wholly generated asset cannot obtain a credential, because there is nobody to verify. A credential cannot be moved onto one either (§5.1, §9.4). This specification does not detect content. Where verified model releases are required, synthetic depictions of people are excluded because they cannot meet the requirement, not because they are recognised.
- **Self-issued credentials.** A producer issuing credentials for itself is prevented only by the list operator, which certifies verifiers as independent. A validator cannot reliably compare a DID issuer with an X.509 claim signer.
- **Wrong person.** A wrong or underage person being presented as the verified person is not prevented cryptographically. `subjectBinding` makes the strength of the match visible.
- **A verified face on another person's body.** An undeclared edit can put the face of a verified adult on the body of someone who was not verified. The verifier compares the asset with the original recordings (§7.2): each part of the asset must come from an original of the session and be consistent with it. This makes the edit visible when the swapped body is not in the session's originals; it relies on the verifier's attention, not on cryptography.
- **Covering one person twice.** With several verifiers per asset, two of them could each cover the same person, so that the counts held while another depicted person was covered by nobody. An asset has exactly one credential (§9.2).
- **Undercounting.** A depicted person who is not counted cannot be detected by validation. `depictedPersonsTotal` is established by the verifier, which saw the asset (§7.1 step 2). This reduces the risk but does not remove it.
- **Substituted content.** The credential binds to a hash that the producer supplies. A verifier that does not examine the bytes behind that hash attests to content it has not seen. §7.1 step 2 therefore requires the first-pass file and the original recordings for every credential.
- **Recordings made before a person was an adult.** A person who is an adult today may appear in material recorded when they were not. The verifier cannot tell from the asset when it was recorded, and a time stamp gives only a latest date. §4.2 therefore requires an earliest date *D* that does not come from the producer alone, established as in §7.2. With the session code route a residual risk remains: a producer who adds code values to old material convincingly within the time limit, with matching persons, clothing and place, and whose forged originals are neither selected nor later requested. The check makes this costly and leaves evidence; it does not make it impossible. Presence, or originals signed in hardware by the recording device, removes this risk.
- **Soft binding collisions.** An attacker may give different content the soft binding of a verified asset. §9.4 therefore never turns a soft binding match into a valid result. The worst outcome is a false alarm through a revoked credential, which a person reviews before anything is removed (§9.4). A second manifest registered with the same soft binding cannot hide a revocation either.
- **Unavailable status.** An unreachable status list, or a list of trusted verifiers that is not fresh, results in `status_unavailable`, or in `untrusted_issuer` where a mark takes trust away (§9.1, "Steps 2 and 3 with the lists"), never in "valid". A held copy that is still fresh is used meanwhile; the freshness policy (§8.5) bounds for how long.
- **Verifier key compromise.** Handled through the list of trusted verifiers, which marks the key as compromised from the date *C*: from the moment it is marked, a credential signed with that key counts only with a trusted claim time stamp earlier than *C* (§8.1). The verifier records a new key and issues new credentials where needed. Continuity of a verifier's register and status list is a requirement for the list operator to set.
- **Persons without recognised identity evidence.** A verifier can only cover a person whose identity was proofed at level `substantial` or higher (§4.3.2). A person who cannot be proofed at that level, for example an undocumented person without evidence recognised by a Member State and without an eID means, cannot be covered by a credential. An asset in which such a person appears cannot have a complete verified model release (§9.2), so they are in practice excluded from assets where one is required. This is deliberate. Age estimation or vouching is not certain enough near the age threshold, and that certainty is what the credential attests. Relying parties that require verified model releases should be aware that they exclude these persons.

## 12. Conformance

A party conforms to this specification in one or more of the roles of §2.2. It conforms in a role when it meets every requirement of the sections listed for that role. Requirements addressed to another role do not apply to it.

| Role | Sections | Tested by the conformance set |
|---|---|---|
| **Verifier** | §4 (the credential: content and securing; §4.3 the vocabularies); §6.2 and §6.3, publishing its lists of structures and ICC profiles; §7.1 steps 2 and 3, and comparing the final file and revoking in step 4; §7.2; §7.3; §7.4, including the register; a key with another algorithm before a retirement (§8.3); issuing for a derived asset (§9.5); not operating a repository for its own credentials (§9.4); the placeholders of Appendix D. Certification criteria beyond this specification are for a list operator to set. | §7.3, with the gate cases. The rest is procedure and is checked by audit. |
| **Producer** | §4.4 item 8, if it adds a credential secured again; §5.1; §6; §7.1 steps 1 and 4 (in step 4, a final manifest that adds nothing the verifier did not see), and providing the first-pass file in step 2; the producer's duties in §7.2 (code values, hashes of the originals, the shot list and excerpts, encrypting media it sends, keeping and producing the originals, only to the verifier or an identified auditor); a trusted claim time stamp (§2.3, §8.2, SHOULD); Appendix A and §6.7, if it writes `cawg.consent` or `cawg.metadata`; the producer's rules for soft bindings and watermarks in §9.4; the placeholders of Appendix D. | Indirectly: a producer's file passes or fails the verifier's checks of §7.3. |
| **Validator** | §4.4 items 5 to 7 (the form of the header and the signature, and accepting all three algorithms); §6.7 (not deriving the result from *Model Release Status*); §9.1, §9.2, §9.4 and §9.5, including the retrieval rules of §9.1 and §8.5 and Appendix A step 3; the validator's rules in §8.1 (keys only from the list, keeping marks, key material), §8.3 and §8.4; §8.6, if it uses a live query interface; not retrieving the context URL (Appendix D); reporting `thumbnail_present` (§6.5, SHOULD) and `review_required` (§9.1). §9.6 lists the codes and adds no requirement. | The validator vectors. |
| **Platform** | As a validator; checking published assets again (§9.3); not displaying a reported thumbnail (§6.5); the update manifest rule of §6.6, if it adds an update manifest; §9.4, if it acts on a recovered manifest. | As a validator. §9.3 has no vectors: it concerns a platform's behaviour over time. |
| **List operator** | §8: what a list records, in the date form of §8.1; keeping marks, entries, keys and status list URLs, and announcing *R* (§8.1); a compromise mark with the evidence for *C* and the verifier's new key and URL (§8.1); deciding on reports (§8.1); publishing and freshness (§8.5). | Not tested: the validator vectors contain lists, but do not judge them. |
| **Auditor** | §7.2: identifying itself to a producer with the list operator's engagement; using originals, first-pass files and register extracts only for the audit, deleting them when the audit of a session is complete and within the limits of §7.2, and not having them stored by a third party; reporting an original that is not provided or differs. | Not tested. |
| **Repository** | §9.4: operation independent of the verifier, the manifest kept unchanged, thumbnails of revoked manifests not shown. | Not tested. |
| **Consumer of `cawg.consent`** | Retrieving `uri` (Appendix A). | Not tested. |

*Non-normative:* the conformance test set is in [`conformance/`](../conformance/README.md). A validator vector gives an input and the exact expected result, so it can be scored automatically. A gate case gives a file and what at least must be refused; the names of what is found differ between tools, so a result is compared by meaning, and scoring needs a person or a mapping of names. Which roles a party claims, and whether it passes the test set, is for the list operator to record, not for this specification.

## 13. References

- [C2PA Technical Specification 2.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html): hard bindings (§12.2.2), hashed URIs (§9.4.2), redaction (§8.8), time stamps (§10.3.2.5, validated as in §14.8), the Soft Binding Resolution API (§16.3.7.5). Section numbers elsewhere in this specification refer to this version.
- [CAWG Identity Assertion 1.4](https://cawg.io/identity/1.4/): labels, the `signer_payload` structure, and identity claims aggregation (§8.1), whose credential mechanism this specification reuses.
- [W3C Verifiable Credentials Data Model 2.0](https://www.w3.org/TR/vc-data-model-2.0/)
- [W3C Securing Verifiable Credentials using JOSE and COSE](https://www.w3.org/TR/vc-jose-cose/), §3.3.1
- [W3C Bitstring Status List 1.0](https://www.w3.org/TR/vc-bitstring-status-list/)
- [Decentralized Identifiers (DIDs) v1.0](https://www.w3.org/TR/did-1.0/) for the syntax of DIDs and DID URLs, and the [`did:web` method](https://w3c-ccg.github.io/did-method-web/). Keys are taken from the list of trusted verifiers (§8), not by resolving the DID.
- [RFC 7493](https://www.rfc-editor.org/rfc/rfc7493) I-JSON; [RFC 4648](https://www.rfc-editor.org/rfc/rfc4648) base64; [RFC 3161](https://www.rfc-editor.org/rfc/rfc3161) time stamps; [RFC 5280](https://www.rfc-editor.org/rfc/rfc5280) X.509 certificates.
- [RFC 2119](https://www.rfc-editor.org/rfc/rfc2119) and [RFC 8174](https://www.rfc-editor.org/rfc/rfc8174) key words; [RFC 8610](https://www.rfc-editor.org/rfc/rfc8610) CDDL; [JSON Schema draft 2020-12](https://json-schema.org/draft/2020-12) (the credential schema).
- [RFC 9052](https://www.rfc-editor.org/rfc/rfc9052) and [RFC 9053](https://www.rfc-editor.org/rfc/rfc9053) COSE; [RFC 9596](https://www.rfc-editor.org/rfc/rfc9596) the COSE `typ` header parameter; [RFC 9864](https://www.rfc-editor.org/rfc/rfc9864) fully specified algorithms (ESP256); [RFC 9964](https://www.rfc-editor.org/rfc/rfc9964) ML-DSA for JOSE and COSE.

- [IPTC Photo Metadata Standard 2025.1](http://www.iptc.org/std/photometadata/specification/IPTC-PhotoMetadata-2025.1.html) with the [PLUS](http://ns.useplus.org/LDF/ldf-XMPSpecification) properties (§6.1, §6.6, §6.7), and the [IPTC Digital Source Type vocabulary](https://cv.iptc.org/newscodes/digitalsourcetype/) (§9.2).
- [Commission Implementing Regulation (EU) 2015/1502](https://eur-lex.europa.eu/eli/reg_impl/2015/1502/oj): the levels of assurance that `identityAssurance` refers to (§4.3.2).

Informative:

- [CAWG Consent Assertion](https://cawg.io/consent/1.0-draft+initial-version/), Version 1.0 Draft of 12 July 2026 ("the consent draft"). Corrections are proposed in the unmerged [pull request #5](https://github.com/decentralized-identity/cawg-consent-assertion/pull/5) (v0.22); where this specification relies on that text, it says so.
- [CAWG Metadata Assertion 1.1](https://cawg.io/metadata/1.1/)

## Appendix A. Linking from `cawg.consent` (proposed extension)

*This section proposes an extension to the [CAWG Consent Assertion](https://cawg.io/consent/1.0-draft+initial-version/) (Version 1.0 Draft, 12 July 2026). It is not part of the CAWG draft until CAWG adopts it. The credential and the assertion in §4–§5 do not depend on it.*

*Status (non-normative):* this section is on hold. The consent draft keeps `bound_actor` required for identity consent. Its editor sees a verifier's statement that it checked age and consent as "a different statement from a participant's own declaration", and leaves where such a statement belongs (the consent assertion, a credential type or a profile) to the group, under the future work item "a way to reference a subject who holds no identity assertion" ([consent issue #13](https://github.com/decentralized-identity/cawg-consent-assertion/issues/13#issuecomment-7540936103)). Until CAWG settles that item, the assertion of §5 on its own is the way to carry a verified model release, and producers are advised not to add the references of this section to assets they distribute. The rules below stay, so that the design can be tested and offered when the item is taken up. They will be revised to whatever CAWG decides.

The published consent draft has no way to bind identity consent to a participant who holds no `cawg.identity` assertion: consent draft §4.3 requires `bound_actor`, a reference to that assertion. In v0.22 (pull request #5), `bound_actor` is the label of that assertion without a hash, and the participant is bound by the identity assertion that lists the consent assertion among its referenced assertions; neither works without an identity assertion. How that binding is built is under discussion in [consent issue #7](https://github.com/decentralized-identity/cawg-consent-assertion/issues/7). A producer MAY express each verified model release as a consent reference. If it does, the following rules apply.

1. There SHALL be one consent reference per `org.example.vmr.model_release` assertion. These references are carried in the manifest's single `cawg.consent` assertion, alongside any other consent references. The consent draft (§4) calls the consent assertion "signer-attested" and says "it is not a gathered assertion"; pull request #5 names the C2PA term, a created assertion. The `cawg.consent` assertion SHALL therefore be listed in the claim's `created_assertions`. A producer that has a `cawg.identity` assertion SHOULD list `cawg.consent` among its referenced assertions; pull request #5 recommends this for every consent assertion. It also requires it for the identity assertion of a participant who "holds a credential and is identified in the manifest". A person covered by a verified model release is not identified, so that requirement does not apply to the references of this section.
2. Each such reference SHALL contain:
   - `reference_type`: `permission_record`, an existing value of the consent draft (§4.2: "another record expressing permissions for the asset"). The status list at `uri`, read at the credential's `statusListIndex`, says whether the permission still stands;
   - `consent_domain`: `identity`;
   - `uri`: the `statusListCredential` URL of the credential. That URL is shared by all credentials of the verifier, so it is not linkable;
   - `record` (proposed new field, used instead of `bound_actor`): a map with
     - `url`: the JUMBF URI of the model release assertion in the same manifest, in the relative form the claim's assertion list uses: `self#jumbf=c2pa.assertions/` followed by the assertion's label, including any `__n` suffix.

   `record` carries no hash. The claim lists the model release assertion with its hash, and C2PA validation checks that hash ([C2PA 2.5 §14.10.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), so the assertion is already protected. Such a reference SHALL NOT contain `bound_actor`: a consumer that knows only the consent draft would follow it.
3. A validator SHALL recognise these references by a `record` whose `url` ends in `c2pa.assertions/` followed by a model release label (§5.1, including any `__n` suffix), whether the URI is relative or absolute; not by their type. A `record` that names another kind of record, such as a map with `hashed_ext_uri` and no `url`, is not covered by this section. A validator SHALL read a `cawg.consent` assertion in CBOR and in JSON (§3.3 item 2); if it is neither, the consent checks fail. These checks are reached only for an asset with a model release assertion (§9.2, item 2 comes before item 8). With more than one `cawg.consent` assertion, the references of all of them are checked together, as one list. If the manifest has a `cawg.consent` assertion (referenced by the claim, with or without `__n`) and any of the following holds, the consent checks fail without examining the references further (the result is `org.example.vmr.consent_reference_mismatch`, in its place in the order of §9.2): `consent_references` is not an array; an entry of it is not a map; an entry has a `record` that is not a map, or whose `url` is present but not a string. Otherwise, if any reference is covered by this section, a validator SHALL check all of the following:
   - each such reference has `reference_type` `permission_record` and `consent_domain` `identity`, and no `bound_actor`;
   - its `url` is in the relative form of step 2. An absolute JUMBF URI could name an assertion in an ingredient's manifest;
   - its `url` names an existing model release assertion of the content manifest;
   - its `uri` equals the credential's `statusListCredential`;
   - every model release assertion is referenced exactly once.

   If no reference is covered by this section, these checks do not apply, and a validator does not check step 1 either (§9): a `cawg.consent` assertion with only other references passes.

   Other members of `record`, such as `alg` or `hash`, are ignored. These checks are reached only when every credential is `credential_valid` (§9.2, order of results), so the credential named in a reference can always be read. A validator relies on C2PA validation of the content manifest (§9.1) for the integrity of the assertion. If any check fails, the result is `org.example.vmr.consent_reference_mismatch`, and the asset does not have a valid verified model release.

**Retrieving `uri`.** Any party that dereferences the `uri` of such a reference, including a consumer of `cawg.consent` that implements nothing else of this specification, SHALL do so as §9.1 requires for status lists: on a schedule or when a cached copy expires, never because it encountered an asset.

*Rationale (non-normative):* a status list fetched when an asset is viewed tells the verifier, and anyone watching the network, when and from where an asset of that verifier is looked at. With a small verifier that narrows down who is depicted. A generic consent consumer would not know this unless the consent specification says so.

An example is given in `examples/consent-reference.json`.

*Fit with the consent draft (non-normative):*

- **What conforms.** The label, the single assertion per manifest, `uri`, `reference_type` and `consent_domain` are used as §4 and §4.2 of the consent draft define them.
- **What departs.** Consent draft §4.3 requires `bound_actor` for identity consent, and §7 states that "Participant identity, including the identity of persons depicted in an asset, is carried through the CAWG identity assertion". A reference with `record` and no `bound_actor` therefore does not conform to the consent draft as published. A consumer that knows only the draft will not be able to interpret it.
- **Where the draft is heading.** Pull request #5 lists as future work "a way to reference a subject who holds no identity assertion in the manifest" and "a field identifying the asset by its C2PA content binding". A `record` pointing to a model release assertion is one answer to the first; the editor has said the answer may also be a credential type or a profile (see the status note above). It also gives the second: the credential in that assertion carries the asset's hard binding in `c2paAsset` (§5.1). v0.22 §4.3 also says a reference "SHOULD also identify the asset by reference to that content binding"; the credential does this.
- **Which manifest counts.** v0.22 §4 tells a consumer to read "the `cawg.consent` assertion present in each manifest in the C2PA manifest store". This specification counts only the content manifest: a reference in an ingredient manifest gives the derived asset no verified model release (§9.5). An ingredient's own references are still checked when that ingredient is evaluated as an asset in its own right (§9.5). [Consent issue #8](https://github.com/decentralized-identity/cawg-consent-assertion/issues/8) proposes the same rule for §4 of the consent draft: a reference "applies to the asset only when it is in the manifest whose hard binding C2PA uses to validate the asset's content", and a reference in any other manifest applies to that ingredient. The editor has said he will adopt this wording as written ([comment](https://github.com/decentralized-identity/cawg-consent-assertion/issues/8#issuecomment-7540797088)), together with a sentence for §4.3: a reference in a manifest relocated through a soft binding applies to the asset only if that manifest's hard binding validates against the asset. Neither is in pull request #5 yet. For a relocated manifest this specification is stricter: it never gives a valid result (§9.4).
- **Who declares.** §4.1 of the consent draft says identity consent is "declarable only by that participant or by that participant's authorized representative". Here the participant declares consent to the verifier. The verifier attests that this happened; it does not declare the consent. The consent draft (§3) assigns the same role to its signer: "The signer does not declare the consent itself." Pull request #5 keeps this for the claim signer and any identity endorser: "Neither declares the consent itself."
- **Serialisation.** The consent draft says the assertion is "carried as a CAWG metadata assertion", which would mean JSON-LD; pull request #5 removes those words and says nothing else about serialisation; its one example is written in JSON notation. Until CAWG settles it, this specification does not fix whether `cawg.consent` is CBOR or JSON.
- **Where the terms are.** The consent draft references terms that live at an authority and can change. Here the terms (`consentScope`) are fixed in the credential, and only their revocation is live. Narrowing consent means revoking the credential; this version issues no new one in its place (§7.4 item 6).

*Rationale (non-normative):* The only departure from the consent draft's schema is `record` in place of `bound_actor` (decisions B9 and B21). The same field, with a `hashed_ext_uri` for a record outside the manifest, is proposed to CAWG. `record` does not use a hashed URI. A hashed URI covers a random salt that C2PA implementations add to each assertion, so a producer could not compute it before signing without library hooks (compare §5.1). A test with c2patool 0.29.0 confirmed this: two signings of the same input gave the same assertion two different hashes. It is not needed either: a test of both forms showed that a reference with its own credential hash (`bound_credential`, used up to v0.26) and a plain URI catch the same changes once C2PA validation is applied, and that neither protects against the claim signer, who writes both. What binds the credential to the asset is `c2paAsset` (§9.1). v0.22 drops the hash from `bound_actor` for a related reason, so that "no hash cycle can form". The design also deliberately differs from the draft's model of a live, per-participant record at a consent authority. A per-participant URI would make every asset of that participant linkable. Here, the current state is the revocation bit in a shared status list instead.

## Appendix B. Examples

*This appendix is non-normative.* The examples are taken from conformance vector [`001-valid-basic`](../conformance/validator/001-valid-basic.json). `did:web:test-verifier-a.example` is a test identity, and every key and hash is a test value.

### B.1 The credential

The payload of the `COSE_Sign1` (§4), for one depicted person:

```json
{
  "@context": [
    "https://www.w3.org/ns/credentials/v2",
    "https://example.org/vmr/0.1/context/"
  ],
  "type": [
    "VerifiableCredential",
    "VerifiedModelReleaseCredential"
  ],
  "issuer": "did:web:test-verifier-a.example",
  "validFrom": "2026-11-20T00:00:00Z",
  "credentialSubject": {
    "depictedPersons": 1,
    "depictedPersonsTotal": 1,
    "minimumAge": 18,
    "consentScope": [
      "depiction",
      "public_distribution"
    ],
    "identityAssurance": "substantial",
    "subjectBinding": "asset_compared",
    "c2paAsset": {
      "hard_binding": {
        "alg": "sha256",
        "hash": "ysfSb5VRKYPCMt9RAAWi4gB82dQtaucd80UxFUX0wck="
      },
      "sig_type": "org.example.vmr.cose_vc"
    }
  },
  "credentialStatus": {
    "type": "BitstringStatusListEntry",
    "statusPurpose": "revocation",
    "statusListIndex": "90210",
    "statusListCredential": "https://test-verifier-a.example/status/1"
  }
}
```

### B.2 The COSE structure

In CBOR diagnostic notation (§4.4). The vector uses ES256 (`-7`); a new key would use ESP256 (`-9`).

```
18([
  << { 1: -7,                                       / alg: ES256 /
       3: "application/vc",                          / content type /
       4: h'6469643a7765623a746573742d76657269666965722d612e6578616d706c65236b65792d31',
                                                      / kid: "did:web:test-verifier-a.example#key-1" /
      16: "application/vc+cose" } >>,               / typ /
  {},                                               / no unprotected header /
  h'7b224063...',                                    / the credential of B.1, 750 bytes /
  h'...'                                             / signature, 64 bytes /
])
```

The whole `COSE_Sign1` is 904 bytes.

### B.3 The assertion

The `org.example.vmr.model_release` assertion (§5.1), in CBOR diagnostic notation. It has no padding here; with a reserved size, `pad1` and `pad2` hold only zeros.

```
{
  "signer_payload": {
    "hard_binding": {
      "alg": "sha256",
      "hash": h'cac7d26f95512983c232df510005a2e2007cd9d42d6ae71df345311545f4c1c9'
    },
    "sig_type": "org.example.vmr.cose_vc"
  },
  "signature": h'd28458...'                          / the COSE_Sign1 of B.2 /
}
```

`c2paAsset` in the credential is the same `signer_payload` in JSON, with the hash as standard base64.

### B.4 A status list

The payload of the verifier's signed status list (§7.4), secured as in B.2. `encodedList` is shortened; it is 83 characters for the minimum of 131,072 entries.

```json
{
  "@context": [
    "https://www.w3.org/ns/credentials/v2"
  ],
  "id": "https://test-verifier-a.example/status/1",
  "type": [
    "VerifiableCredential",
    "BitstringStatusListCredential"
  ],
  "issuer": "did:web:test-verifier-a.example",
  "validFrom": "2026-12-01T06:00:00Z",
  "credentialSubject": {
    "type": "BitstringStatusList",
    "statusPurpose": "revocation",
    "encodedList": "uH4sIAAAAAAAAE-3..."
  }
}
```

### B.5 An entry on a list of trusted verifiers

What a list records about a verifier (§8.1), in the form the conformance vectors use (`trust_list` in [`conformance/README.md`](../conformance/README.md)). This specification defines what a list records, not this form.

```json
{
  "did": "did:web:test-verifier-a.example",
  "status": "active",
  "since": null,
  "notAfter": null,
  "maxIdentityAssurance": "high",
  "maxSubjectBinding": "present_at_recording",
  "keys": [
    {
      "kid": "did:web:test-verifier-a.example#key-1",
      "alg": "ES256",
      "publicKeyJwk": {
        "kty": "EC",
        "crv": "P-256",
        "x": "WnaU2pnu8FPzh0CQezOUVOIJLch2IHI6FS-JBsRBG3I",
        "y": "u0Y_X7F6yeeX35I6R8Kb6zLSk4O06U7OOM6Fe5Rv97E"
      },
      "compromisedSince": null
    }
  ],
  "statusLists": [
    "https://test-verifier-a.example/status/1"
  ]
}
```

### B.6 Validation step by step

The vector validates at `2026-12-01T12:00:00Z`, with a freshness policy of 24 hours. The list was issued at `2026-12-01T06:00:00Z` and the status list at `2026-12-01T06:00:00Z`, so both are fresh (§8.5).

1. **Parse** (§9.1 step 1). The `COSE_Sign1` and the credential parse; the credential is I-JSON and passes the schema; `depictedPersonsTotal` (1) ≥ `depictedPersons` (1); the hash decodes as standard base64.
2. **Key and signature** (step 2). The list records `did:web:test-verifier-a.example#key-1` for the issuer, with algorithm ES256 and not compromised; the header's `alg` is ES256 and the signature verifies.
3. **Trusted issuer** (step 3, §8.2). The issuer is `active`, with no `notAfter`, and certified up to `high` and `present_at_recording`; the credential states `substantial` and `asset_compared`.
4. **Binding** (step 4). `c2paAsset` equals the `signer_payload`, which equals the content manifest's `c2pa.hash.data` assertion, and C2PA validation succeeded.
5. **Validity period** (step 5). `validFrom` (`2026-11-20T00:00:00Z`) is not later than now; there is no `validUntil`.
6. **Status** (step 6). Bit 90210 of the fresh status list is not set.

The credential is `org.example.vmr.credential_valid`. Per asset (§9.2), there is exactly one credential and it covers every depicted person, so the asset has a valid verified model release, with the effective statement:

```json
{
  "depictedPersons": 1,
  "minimumAge": 18,
  "consentScope": [
    "depiction",
    "public_distribution"
  ],
  "identityAssurance": "substantial",
  "subjectBinding": "asset_compared"
}
```

## Appendix C. Rationale

*This appendix is non-normative.* It collects the longer rationales, in the order of the sections they explain. Shorter ones stay in the text.

### To §4.4 Securing

*Rationale (non-normative):* ESP256 and ES256 give the same signatures with the same key. The IANA registry marks ES256 as deprecated because the name alone does not fix the curve; here the key on the list fixes it, so ES256 stays acceptable. A validator still compares the header's `alg` exactly with the algorithm recorded for the key (§9.1 step 2): a key recorded as ESP256 does not verify an ES256 header. ML-DSA-65 is the post-quantum algorithm, at NIST security category 3. C2PA 2.5 §12.3.1 also allows ML-DSA-44 and ML-DSA-87; one post-quantum algorithm keeps validators simple. Composite signatures, which pair a classical and a post-quantum algorithm, are not used: a credential can be secured again instead (item 8).

### To §5.1 Label and structure

*Rationale (non-normative):* the CAWG identity assertion binds through a hashed URI to the hard binding assertion. That hash includes a random salt that C2PA implementations add to each assertion. It is therefore only known while the manifest is being signed, and only reachable through library hooks. The hash value inside the hard binding is stable and can be learned in a first signing pass. Binding to it ties the credential to the asset's content rather than to one particular manifest. Re-signing identical content keeps the credential valid, provided the bytes outside the manifest stay the same (§7.1 step 1). Any change to the content invalidates it.

### To §6.2 Every byte accounted for

*Rationale (non-normative):* the allowlist above names properties, but a file can carry bytes that no metadata reader reports: a second image after the end of the first, a vendor chunk, user data in the video stream, a range of `mdat` that no track plays. The hard binding covers them, so they reach every copy of the published asset, and anyone who parses the file can read them. Such bytes can also hold an uncropped original or a recording time. Listing the structures that may exist, rather than inspecting what each one holds, closes the channel without having to understand it.

### To §6.3 One presentation

*Rationale (non-normative):* players differ. One shows the first video track, another lets the viewer choose; one follows an edit list, a converter may not; an HDR display applies a gain map that other displays ignore; a decoder that does not animate shows an APNG's default image. Each difference lets an asset show the verifier one thing and a viewer another, while the hard binding covers both. A gain map can make detail visible in areas that look uniform without it.

### To §6.4 Code values in the content

*Rationale (non-normative):* a code value is random and was current for one interval of at most 15 minutes of one session. Assets that show the same value are visibly from the same interval, and therefore show the same persons, even where no face is visible. The value would also lead anyone with access to the register straight from the image to the session.

### To §6.5 Thumbnails

*Rationale (non-normative):* an ingredient thumbnail shows the ingredient, not the published asset. It can show what the producer cropped or blurred: a face, a tattoo, a room. A rule like "no more than the published asset shows" cannot be checked by anyone, so the rule is that there are none. Thumbnails do not affect the hard binding, so a producer could add one after the verifier's check; that is why validators are asked to report it.

### To §6.6 The manifest store

*Rationale (non-normative):* a camera's manifest typically carries EXIF with the location and time of recording, and an Original Preservation Image is the unedited capture, with everything the producer later cropped or blurred. As parts of an ingredient manifest they travel with the published asset. Like thumbnails, they are outside the hard binding, so a producer could add them after the verifier's check; that rests on the producer (§10).

### To §7.1 Constructing the assertion

*Rationale (non-normative):* the credential binds to a hash that the producer supplies. Without the first-pass file, a verifier would sign a hash of content it never saw; even a verifier that attended the recording could then be given the hash of a different or altered recording. Without the check in §7.2, the verifier could not tell when the asset was recorded (§4.2).

*Rationale (non-normative):* the original file, before any manifest was inserted, is not enough. In TIFF, WebP, AVI and BMFF (MP4, MOV, AVIF), inserting the manifest changes bytes that the hash covers, so a hash computed over the original does not match. In the editor's tests only JPEG, PNG and GIF kept the same hashed bytes, and only when the file had no manifest before and no remote manifest URL was used. The first-pass file has the bytes of the final file.

*Rationale (non-normative):* the hard binding does not cover the manifest store, so it cannot keep the final manifest equal to the first pass. Without step 4's rule, a producer could add an identifying assertion, a thumbnail or a name after the verifier issued, and the credential would still validate; a role test in v0.86 showed this with c2patool. A validator cannot tell what the first pass held, so the rule binds the producer, and the verifier's comparison of the final file is the check. What may differ is what changes at every signing anyway (the salts give every assertion a new hash, and c2patool gives the parent ingredient a new instance identifier when the input has none) and what the credential supplies. A soft binding and `cawg.metadata` do not depend on the credential, so they can be in the first pass, where the verifier checks them.

### To §7.2 Checking the recordings

*Rationale (non-normative):*

- The danger is old material of a person who was a minor then and is an adult now. A code that was secret until the session shows that a recording was made after it was served. The time limit on the hashes shows that it existed soon after. Together they bound the time of recording without trusting the producer.
- A code value shown in the scene can be added afterwards to old material by editing. The rolling code and the time limit of 6 hours leave little time for that. The consistency check in "per asset" item 2 requires old material to match the persons, clothing and place of the session. Random selection, the duty to keep the originals, and later requests by an auditor make a forgery that was accepted discoverable later. The hashes the verifier holds make it evidence of fraud. A recording device that signs in hardware closes this route, because editing after capture breaks its signature; presence closes it too.
- Selecting from the asset's own shot list, not from all originals, ensures that the check covers what is in the asset.
- Photo originals are small and are therefore always provided in full. Video originals can be hundreds of gigabytes per session; they are selected at random.
- File names, sequence numbers and capture dates in metadata are written by the producer's equipment and can be changed. They cannot replace a code value.
- In practice the session code route needs an app that shows the current code value and sends the hash of each recording when it ends. Without one, the time limit is hard to meet for a producer working alone. Such an app is a convenience. The security of the route does not depend on it, because it rests on the code values and the times recorded by the verifier.

### To §7.4 Credential status

*Rationale (non-normative):* if bits could be cleared, decoys would have to be cleared too, so that a change from 1 to 0 does not reveal a real reinstatement; a decoy cleared soon after it was set would let anyone who keeps successive lists see that the bits that stay set are almost exactly the real revocations. With no bit ever cleared, every set bit stays set, and a bit that stays set says nothing. Decoys use up indexes: at 8 to 40 per daily publication, a list of 131,072 entries holds about fifteen years of decoys, besides the credentials themselves (item 3). A reversed withdrawal is rare; this version does not re-issue in that case (Appendix E, issue 36), which keeps the meaning of a set bit the same for every validator.

### To §8.1 What a list records

*Rationale (non-normative):* the status list URLs are on the list so that a validator knows what to retrieve before it sees any asset. A validator that learned them from assets would retrieve a new URL soon after an asset of that verifier turned up somewhere, which tells the verifier just that. `did:web` rests on DNS and web hosting. Whoever takes over the verifier's domain controls its DID document and could add a key, issue credentials with it, and publish a status list that hides revocations. The list is not on that domain, and the list operator confirms every new key outside it (§8.1), so the takeover does not reach it.

### To §8.3 Retired algorithms

*Rationale (non-normative):* a time stamp signed with ECDSA can be forged by whoever can forge ECDSA, so after *R* it proves nothing about older ECDSA credentials. A credential either expires before *R* (§4.4 item 7 limits its `validUntil`) or is secured again with a post-quantum key before *R* (§4.4 item 8). An asset whose producer does neither loses its verified model release at *R*; it is not reported as revoked.

### To §8.4 More than one list

*Rationale (non-normative):* taking the key from one list and the status from another could trust a credential that no single list trusts. A list that distrusts a verifier, or reports a compromised key, knows something the others may not know yet, so a validator that follows it acts on it. A suspension, an end of certification, lower permitted levels or a retired algorithm are one list's own policy and do not overrule another list.

### To §8.5 Publishing a list, and freshness

*Rationale (non-normative):* a list is how a compromise or a distrust reaches validators. Without a freshness rule, whoever holds a stolen key could keep a validator on an old copy, from a cache or by blocking its retrieval, on which the key is not yet marked compromised, and sign status lists with that key that hide revocations. With the rule, this ends at most one freshness period after the operator marks the key. Marks on a stale list still apply, because they only take trust away.

### To §9.1 Per credential

*Rationale (non-normative):* the JSON Schema is stricter than C2PA for the integers of a Merkle map (`count` at least 1, `uniqueId` and `localId` not negative). A hard binding with other values does not describe real chunks, so a credential that copies it is treated as malformed. Further: an update manifest adds information without changing the content, and has no hard binding of its own. The hard binding that the credential binds to is still the one that validates the asset. Without this rule, a platform that re-signs a stamped asset without changing it would make the credential disappear. A manifest store moved onto other content still fails: the validator requires the hard binding of the content manifest that its own walk finds to match the asset's bytes (§9.1, "Content manifest"). An edited asset has a new standard manifest, and §9.5 applies.

### To §9.3 Checking published assets again

*Rationale (non-normative):* a withdrawal is published as a status bit. A platform that checks only on upload never sees the bit set for an asset it already published, and a withdrawal would reach no asset that is online. The kept credential is enough: the content has not changed, so steps 1 and 4 need not be repeated. Expiry (`validUntil`), a suspension and a compromised key reach published assets in the same way.

## Appendix D. Namespace

This version uses placeholders. They occur in six places; once an asset is made, four of them are covered by a signature:

| Where | Placeholder | Signed by |
|---|---|---|
| Label of the assertion (§5.1) and its URI in the claim and in `record` (Appendix A) | `org.example.vmr.model_release` | producer (claim signature) |
| `sig_type` (§5.1), also inside the credential's `c2paAsset` | `org.example.vmr.cose_vc` | producer and verifier |
| `@context` of the credential (§4.1) | `https://example.org/vmr/0.1/context/` | verifier |
| `credentialSchema.id`, if present (§4.1), and the schema's `$id` | `https://example.org/vmr/0.1/schema/credential.schema.json` | verifier |
| Term IRIs in the context (`context/v1.jsonld`) | `https://example.org/vmr/0.1/vocab#` | none; fixed by the context URL |
| Result codes (§9.6) | `org.example.vmr.` | none; reported by validators |

An asset that carries a placeholder cannot be changed to the final namespace afterwards. Producers and verifiers SHALL NOT use the placeholders outside testing.

The final namespace SHALL be one of:

1. **`cawg`**, if the Creator Assertions Working Group adopts this specification. Labels then follow CAWG's own form, such as `cawg.model_release`.
2. **An entity-specific namespace**, as [C2PA 2.5 §8.2.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html) defines it: the Internet domain name of the entity, written in reverse order and beginning with its top-level domain, such as `org.example`. The domain SHALL be held for this specification alone, not by a verifier, producer, validator or vendor of tools for them, so that no party's implementation appears to be the official one. It SHOULD be transferable to a neutral owner.

For an entity-specific namespace *ns*:

- the assertion label is *ns*`.model_release`, `sig_type` is *ns*`.cose_vc`, and result codes are *ns*`.`*code*;
- the context URL SHALL be a stable URL under the control of the same owner, either on that domain or through a permanent identifier service such as [w3id.org](https://w3id.org/). It SHALL contain a version, as `/v1`, and the document at it SHALL NOT change once published. A changed context gets a new URL;
- the namespace itself carries no version. A backwards-compatible change of the assertion adds a version to the label, as [C2PA 2.5 §8.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html) does (*ns*`.model_release.v2`). An incompatible change gets a new label.

A validator compares the context URL as a string (§9.1 step 1) and SHALL NOT retrieve it while validating an asset. Retrieving it would tell its host when credentials are being checked, as a status list fetched per asset would (§9.1 step 6).

If CAWG adopts this specification after assets have been made in an entity-specific namespace, the version that moves to `cawg` SHOULD require validators to accept both namespaces for assets whose claim was signed before a stated date.

*Rationale (non-normative):* the namespace is written into every asset and signed there, so it lasts as long as the assets do. A domain that lapses could be registered by someone else, who could then publish a different document at the context URL. Holding the domain for the specification alone, and never retrieving the context during validation, limit what such a party could do.

## Appendix E. Open issues

Issues keep their numbers; resolved issues are listed in Appendix F.

- **Issue 1.** Namespace and context URL. *Partly resolved in v0.12:* the JSON-LD context is drafted in `context/v1.jsonld` and expands every term of the example credential. [VC Data Model 2.0 §5.2](https://www.w3.org/TR/vc-data-model-2.0/#semantic-interoperability) requires it to be published at the URL in `@context`. The namespace and URL stay placeholders until there is a host. *Prepared in v0.41:* Appendix D lists where the placeholders occur and the rules for the final namespace; only the domain remains to be chosen.
- **Issue 11.** **Recording devices that sign in hardware** (§7.2). Which list of recording devices a verifier follows, and how it learns that a device's key is protected in hardware, is not yet settled. The C2PA trust list for claim signers is a candidate; whether it says enough about the device's key protection has to be established.
- **Issue 12.** **Practicality of the session code route** (§7.2). The time limit of 6 hours, the selection of at least one in five video originals and the 15-minute code interval are first values. They are to be tested with producers, including people producing alone, before this specification is stable.
- **Issue 15.** **Approval of the final asset by each depicted person.** In this version a verifier attests that each person gave consent to it; a person does not approve the final asset. Two forms are being considered, neither of which adds a property to the credential: a right for each person to review the final asset before issuance and to refuse it for that asset without withdrawing consent, and a verifier policy, recorded on the list of trusted verifiers (§8), under which every depicted person signs the asset's hard binding and the signatures stay with the verifier. A signature by the person inside the asset is not considered: the person's key would be the same in all of their assets (§3.2, principle 3). Whether verifiers can offer either form, at what cost, and whether producers and performers want it, is to be tested with them before this specification is stable.
- **Issue 16.** **Material recorded before the verifier was involved.** In this version such material cannot receive a credential (§4.2, "Time of recording"): consent can still be given today, but nothing the producer holds shows that each person was adult on the day of recording, and file dates and time stamps do not bound that day from below. Producers and platforms hold existing catalogues, so this is likely the first question they ask. Two directions are being considered. A lower bound on the date of recording that the producer cannot alter, for example the start of validity of the signing certificate of a recording device that signed the original in hardware, would let a verifier establish *D* where every person was adult on that bound. A separate, weaker statement for other existing material would have to be distinguishable by every validator, so that it never passes as a credential under this specification. Neither is specified. How large existing catalogues are, and what platforms require for them, is to be tested with producers and platforms first.
- **Issue 17.** **Alignment with the EUDI Wallet and eIDAS trust services.** This specification follows the identity claims aggregation of the CAWG identity assertion (CAWG identity 1.4 §8): a W3C Verifiable Credential secured with COSE, a Bitstring Status List, and `did:web` issuers. The [EUDI Wallet Architecture and Reference Framework](https://github.com/eu-digital-identity-wallet/eudi-doc-architecture-and-reference-framework) makes ISO/IEC 18013-5 mdoc and SD-JWT VC the formats wallets support, uses the IETF Token Status List, and anchors issuers in X.509 certificates and trusted lists, not DIDs. Those formats bind attestations issued to a wallet; a credential carried in a C2PA manifest is not issued to a wallet. Because a validator takes keys only from the list of trusted verifiers (§8), a later version could let a verifier be anchored by an X.509 certificate or an entry on an EU trusted list without changing the credential. This is to be revisited when the Token Status List is published as an RFC, when a COSE profile for W3C Verifiable Credentials exists in ETSI TS 119 472-1, or when CAWG admits other credential formats.
- **Issue 18.** **Depicted persons who are minors.** This version covers adults only (`minimumAge` 18 or 21, §4.2). That limit is a safety boundary: a credential that could also cover minors would protect only as long as every relying party checks the stated age. Many media also depict minors, whose consent is given by a legal representative, possibly with the child's assent, and may later be withdrawn by the child. The [CAWG consent assertion](https://github.com/decentralized-identity/cawg-consent-assertion) already names a representative who declares consent for a participant. If minors are covered, the preferred direction is a shared core (credential binding, status list, list of trusted verifiers, unlinkability) with separate profiles and a separate credential type for adults and for general media, so that a validator can never take one for the other, and with scopes that the general profile excludes. This is to be decided only after the legal requirements for consent on behalf of minors are established and media producers have confirmed the need.
- **Issue 19.** **The `url` field of status codes** (§9). This specification does not say what the `url` field of its own status codes contains. CAWG Identity Assertion 1.4 changed the `url` of identity assertion status codes from the label to a JUMBF URI reference that also names the manifest ([status codes](https://cawg.io/identity/1.4/#_status_codes)), so that results for more than one manifest stay apart. The same form would suit this specification, where it matters whether a model release assertion sits in the content manifest or in an ingredient's manifest (§9.5). To be decided with the next change to §9, together with the conformance cases that check it.
- **Issue 20.** **Freshness of an entry from a live query** (§8.6). For an entry retrieved through a live query interface, the time of retrieval takes the place of `validFrom`. An answer that a cache or an attacker repeats is then fresh however old it is, and could hide a compromise mark. Two directions are being considered: require a signed time of issue in each answer, so that freshness is measured as for a list; or let a live query only take trust away (a distrust or compromise mark), never make an entry fresh. The second is simpler and costs nothing in privacy; the first keeps live query usable on its own. Whether ToIP Trust Registry Query Protocol answers can carry a signed time is to be established first. Until this is decided, §8.6 applies as written; a validator does best not to rely on a live query alone.
- **Issue 21.** **Re-securing does not reach published assets** (§4.4 item 8, §9.3). A platform keeps the credential it checked on upload. When the list retires that credential's algorithm, the platform's recheck fails at the retirement date, although the producer can secure the credential again (§4.4). Nothing in this version lets the producer hand the new credential to the platform. Two directions are being considered: a platform accepts a later manifest for an asset it publishes when its content binding equals the kept one, and keeps the new credential; or retirement applies per credential, so that a credential whose claim signature has a trusted time stamp before the retirement date stays trusted. The second only moves the problem, since the time stamp's own algorithm retires too, unless time stamps are renewed as in [RFC 4998](https://www.rfc-editor.org/rfc/rfc4998). The retirement of ESP256 and ES256 is expected by 2035 at the latest, so there is time, but platforms decide how they store credentials now.
- **Issue 22.** **An outage of the list affects every platform at once** (§8.5, §9.3). If no list a validator follows is fresh, every credential gives `status_unavailable`, and a platform that rechecks published assets loses the verified model release of all of them at the same moment. That is correct for a single upload, which can wait, but heavy for a catalogue: it would be taken down by an outage of one operator, which §9.6 calls temporary. Directions being considered: a longer freshness limit for assets already published than for new uploads, within the ceiling of 7 days (§8.5), which leaves a withdrawal unseen for longer; requirements on list operators for mirrors and availability, as for status lists; or a statement that `status_unavailable` for a published asset does not by itself call for removal, leaving it explicitly to platform policy (§9.3). The trade-off is between a withdrawal that arrives late and a catalogue that goes offline; it is to be discussed with platforms.
- **Issue 23.** **Chains of update manifests** (§9.1, "C2PA validation"). C2PA validation succeeds when the active manifest and the content manifest are each Valid. For update manifests between the two, the walk of §9.1 requires a claim signature that verifies and a well-formed reference to the parent. Whether each of them has to be fully Valid as well is open.
- **Issue 25.** **Securing again for formats other than JPEG, PNG and GIF** (§4.4 item 8). The new first pass has a new hard binding, and the text does not require the verifier to compare its content with that of the asset it covered before. The credential secured again could then be bound to other content. A rule that the bytes outside the manifest store are those of the earlier asset, apart from what the larger manifest store moves, is still to be written.
- **Issue 26.** **Several keys or algorithms per verifier at the same time** (§4.4 items 3 and 7, §8.1). A verifier may record several keys. Nothing limits how many it uses at once, so keys could split its customers into groups that a key identifies. A limit, or a rule on how keys are assigned to credentials, is open.
- **Issue 27.** **How long producers keep the originals** (§7.2, "Keeping and producing the originals"). A producer keeps the originals for as long as any credential from the session is valid; without `validUntil` that is without end. A disk lost years later then revokes every credential of the session, at the cost of the persons depicted. A limit on the period, or another consequence of a lost original, is open.
- **Issue 28.** **The cost of issuing for a derived asset** (§9.5, "Issuing for a derived asset"). An excerpt or compilation goes through the whole check of §7.1 and §7.2 again, also when every person was already covered for the source. Whether a lighter check can be safe, for example one bound to the source's credentials, is open.
- **Issue 29.** **Scope** (§1). The allowlist for metadata (§6.1) and the session code route (§7.2) do not fit stock photography, news or AI training data. Whether §1 should limit the specification explicitly to sensitive or intimate imagery, or define profiles per field of use, is open.
- **Issue 30.** **The list operator's own key** (§8.5). A validator obtains the operator's key once, when it chooses to follow the list. Nothing defines how that key is replaced, how its compromise is made known, or when its algorithm retires (§8.3 covers verifiers' keys only). A thief of the key could sign copies that add verifiers; the rule that marks are kept (§8.1) limits only what such copies can take away.
- **Issue 31.** **Encoding freedom** (§4.4, §5.1). JSON whitespace, member order and escapes, `18.0` next to `18`, unused base64 bits, CBOR that is not deterministic and the second valid ECDSA signature all give the verifier, or whoever signs the claim, bytes to choose. That is a small channel next to the status index (§10). Requiring JCS ([RFC 8785](https://www.rfc-editor.org/rfc/rfc8785)) for the payload, deterministic CBOR ([RFC 8949 §4.2](https://www.rfc-editor.org/rfc/rfc8949#section-4.2)) and a low *s* for ECDSA would close it; whether that is worth the cost for implementers is open.
- **Issue 32.** **Changes of status act backwards** (§8.2). A list records only a verifier's current status. Lifting a suspension, or moving `notAfter` later, makes the credentials issued in between trusted again, and lowering a permitted level takes trust from credentials already issued. Preventing that would need a history of status on the list, which validators then evaluate against the claim time stamp.
- **Issue 33.** **One list for every validator** (§8.5). Nothing makes a list operator give every validator the same copy: it could hide a `distrusted` status from some, or recognise validators by what it serves them. Validators can compare copies; a transparency log of copies, as for certificates ([RFC 9162](https://www.rfc-editor.org/rfc/rfc9162)), would make a split view detectable.
- **Issue 34.** **No end date for a key** (§8.1). A key stays usable for new credentials until it is marked compromised or its algorithm retires. An end date per key, honoured like `notAfter` with the claim time stamp, would let a verifier retire a key without a compromise mark. This touches issue 26.
- **Issue 35.** **The form of a list** (§3.3, §8.5, Appendix B.5). This specification defines what a list records, not its format, its signature or how a validator obtains the operator's key and `id`. Two list operators can publish lists that no single validator reads. A format, for example a JSON document secured as in §4.4, is to be decided with the first list operators.
- **Issue 36.** **Re-issue after a reversed withdrawal** (§7.4 item 6). This version keeps a revocation final and issues no new credential for revoked content, also when a person reverses a withdrawal or narrows their consent. Attempts to allow a re-issue in v0.9 showed what it needs: the register records, for each index, the hard binding and the reason for the revocation; every covered person consents again to this asset, and nobody has a withdrawal that is not reversed; the consent stated is no wider, and the age and assurance no higher, than what was checked before the recording; the new first pass has the same content and its manifest store is checked again (§7.1 step 2, §7.3); the originals are still kept; and the re-issues of one person are spread over days so that they do not link. The same holds after a revocation in error, under §7.1 step 4 or under §7.2. To be designed as one procedure in a later version.

## Appendix F. Changes

*This appendix is non-normative.* Decision numbers (B…) refer to the editor's decision log (§3.2).

### F.1 Section numbers

Version 0.75 arranged the sections by role; version 0.78 added §7.3 and §8.6. Texts written for version 0.74 and earlier use the old numbers:

| Up to v0.74 | Now |
|---|---|
| 1 Scope | §1 |
| 1.1 Namespace | Appendix D |
| 2 Normative references | §13 |
| 3 Terms | §2.2, §2.3 |
| 4 Design principles | §3.2 |
| 5.1, 5.2 | §4.1, §4.2 |
| 5.3 Credential status | §7.4 |
| 5.4 Securing | §4.4 |
| 6 Vocabularies | §4.3 |
| 7.1 Label and structure | §5.1 |
| 7.2 Constructing the assertion | §7.1 |
| 7.3 Relationship to other metadata | §6.1 to §6.6; the verifier's checks in §7.3 |
| 7.4 The verifier's check of the recordings | §7.2 |
| 8 Linking from `cawg.consent` | Appendix A |
| 8.1 Producer-declared model release metadata | §6.7 |
| 9.1 Per credential | §9.1; the parts on lists in §8 |
| 9.2 Per asset | §9.2; "After publication" in §9.3 |
| 9.3 Recovery through a soft binding | §9.4 |
| 9.4 Derived assets | §9.5 |
| 9.5 Status codes | §9.6 |
| 10, 11 | §10, §11 |
| 12 Open issues | Appendix E; resolved issues in Appendix F |
| 13 Conformance | §12 |

### F.2 Resolved issues

- **Issue 2.** ~~Video: fragments, excerpts and compilations~~: resolved in v0.8 (§9.5, decision B7).
- **Issue 3.** ~~Unlinkable revocation~~: resolved in v0.12 (decision B8). Bitstring Status List with random indexes, a fixed publication schedule and decoys (§7.4) is the mechanism for this version. Accumulators and BBS-based proofs have no COSE-secured, interoperable profile for VC 2.0 yet and are left to a later version.
- **Issue 4.** ~~Other `minimumAge` thresholds~~: resolved in v0.12 (decision B8). `18` matches the age below which a person is a minor in [18 U.S.C. § 2256(1)](https://www.law.cornell.edu/uscode/text/18/2256) and a child in Directive 2011/93/EU Art. 2(a); `21` serves jurisdictions and platforms with a higher limit. A further threshold needs a new version of this specification, so that a validator never meets a value it cannot order.
- **Issue 5.** ~~Binding the time of recording~~: resolved in v0.12 (decision B8). It is not bound. `minimumAge` already refers to the time of recording, and a recording date would make assets linkable and narrow down who is depicted. *Amended in v0.21 (decision B16):* the verifier must establish the earliest date of recording before issuing (§4.2), but that date stays out of the credential.
- **Issue 6.** ~~Governance of the list of trusted verifiers~~: resolved in v0.15 (§8, decision B10). Validators choose their lists; a list records status, end of certification and permitted levels, and is retrieved as a whole. Who operates a list is organisational and outside this specification.
- **Issue 7.** ~~Territory or time in `consentScope`~~: resolved in v0.12 (decision B8). No. `consentScope` states what every covered person consented to without condition; `validUntil` bounds it in time. Conditional terms belong at a consent authority referenced through `cawg.consent`, outside this specification. Such a reference is per participant, so it makes that participant's assets linkable (see the rationale in Appendix A).
- **Issue 8.** ~~Hard bindings for BMFF~~: resolved in v0.8 (§5.1, §7.1, decision B6).
- **Issue 9.** ~~Appendix A `bound_credential` salt problem~~: resolved in v0.4 (label plus credential hash, decision B4). *Superseded in v0.27 (decision B21):* a relative JUMBF URI in `record`, without a hash of its own.
- **Issue 10.** ~~eIDAS citation~~: resolved in v0.12. §4.3.2 cites section 2.1.2 of the Annex and summarises the first alternative of each level from the regulation's text.
- **Issue 13.** ~~Covering one person twice~~: resolved in v0.24 (decision B18). One verifier per asset. A region of the asset per covered person would allow several verifiers again; it may be added in a later version if there is demand.
- **Issue 24.** ~~The success condition of C2PA validation, written out~~: resolved after v0.9 (§9.1, "C2PA validation", decision B75). It is the outcome C2PA would give if the signing credentials were trusted, with validation carried on after `signingCredential.untrusted`.
- **Issue 14.** ~~Signature algorithms~~: resolved in v0.52 (§4.4 items 7 and 8, §8.3, decision B43). ESP256, ES256 and ML-DSA-65; the list records each key's algorithm and the date from which it retires an algorithm; credentials expire before that date or are secured again.

### F.3 Removed

- Up to version 0.20 a credential could state `producer_declared`, with which the verifier did not see the asset. It was removed in version 0.21 (§7.1 step 2 now requires the first-pass file).
- In version 0.29 the date of recording in asset metadata was a SHOULD (decision B23); it is now excluded (§6.1).
- Up to version 0.23 an asset could carry credentials of several verifiers, combined by summing; since version 0.24 it has exactly one (§9.2), and a validator reports such an asset as `multiple_credentials`.

### F.4 Changes since the candidate

Version 0.9 is the first candidate. Changes to it are listed here, each with its reason.

- None yet.
