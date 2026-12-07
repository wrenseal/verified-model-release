# Verified Model Release

**Version:** 0.60 (working draft, not for implementation)
**Date:** 2026-12-07

> **Placeholders.** The namespace `org.example.vmr` and the URL prefix `https://example.org/vmr/0.1/` are placeholders. §1.1 sets out where they occur and the rules for the final namespace.

## 1. Scope

This specification defines the **verified model release**. It is a statement, signed by an independent third party, that the persons depicted in a specific C2PA asset were verified to be adults and gave consent for a stated scope. It also defines how the statement is carried in a C2PA Manifest, and how it is validated.

The statement **does not identify the depicted persons**. It does not let anyone tell whether two assets depict the same person. Nothing in the statement or its status check lets anyone relate it to the persons it covers, except the third party that performed the verification. The producer who made the asset knows who is in it anyway, because it worked with them.

This specification does not define:

- how a verifier checks age, identity or consent (the "KYC" process);
- whether an asset is authentic;
- how relying parties act on the result.

**Dependencies.** The credential (§5), its signing (§5.4) and the assertion that carries it (§7) rest only on published specifications: C2PA 2.5, CAWG Identity Assertion 1.3, and the W3C Verifiable Credentials, VC-JOSE-COSE and Bitstring Status List Recommendations. Four parts depend on something not yet settled:

1. **Linking from `cawg.consent` (§8)** proposes an extension to the CAWG consent draft, which is itself a draft with unmerged corrections. Until CAWG adopts it, a reference made as §8 describes does not conform to that draft. §8 is optional; nothing else depends on it.
2. **The serialisation of `cawg.consent`**, CBOR or JSON, is open in the consent draft (§8).
3. **The namespace** `org.example.vmr` is a placeholder (§1.1). Assets made with it will not validate once a namespace is settled.
4. **The list of trusted verifiers** (§9.1) is defined by what it records, not by its format, and no list operator exists yet.

The specification also assumes two things outside any standard: that independent verifiers can be accredited for this role, and that platforms read the assertion when an asset is uploaded, before transcoding removes the manifest. A manifest found again through a soft binding never gives a valid result (§9.3).


### 1.1 Namespace

This version uses placeholders. They occur in five places, and each is covered by a signature once an asset is made:

| Where | Placeholder | Signed by |
|---|---|---|
| Label of the assertion (§7.1) and its URI in the claim and in `record` (§8) | `org.example.vmr.model_release` | producer (claim signature) |
| `sig_type` (§7.1), also inside the credential's `c2paAsset` | `org.example.vmr.cose_vc` | producer and verifier |
| `@context` of the credential (§5.1) | `https://example.org/vmr/0.1/context/` | verifier |
| Term IRIs in the context (`context/v1.jsonld`) | `https://example.org/vmr/0.1/vocab#` | none; fixed by the context URL |
| Result codes (§9.5) | `org.example.vmr.` | none; reported by validators |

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

## 2. Normative references

- [C2PA Technical Specification 2.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html): hard bindings (§12.2.2), hashed URIs (§9.4.2), redaction (§8.8). Section numbers elsewhere in this specification refer to this version.
- [CAWG Identity Assertion 1.3](https://cawg.io/identity/1.3/): labels, the `signer_payload` structure, and identity claims aggregation (§8.1), whose credential mechanism this specification reuses.
- [W3C Verifiable Credentials Data Model 2.0](https://www.w3.org/TR/vc-data-model-2.0/)
- [W3C Securing Verifiable Credentials using JOSE and COSE](https://www.w3.org/TR/vc-jose-cose/), §3.3.1
- [W3C Bitstring Status List 1.0](https://www.w3.org/TR/vc-bitstring-status-list/)
- [RFC 2119](https://www.rfc-editor.org/rfc/rfc2119) key words; [RFC 8610](https://www.rfc-editor.org/rfc/rfc8610) CDDL.
- [RFC 9052](https://www.rfc-editor.org/rfc/rfc9052) and [RFC 9053](https://www.rfc-editor.org/rfc/rfc9053) COSE; [RFC 9864](https://www.rfc-editor.org/rfc/rfc9864) fully specified algorithms (ESP256); [RFC 9964](https://www.rfc-editor.org/rfc/rfc9964) ML-DSA for JOSE and COSE.

Informative:

- [CAWG Consent Assertion](https://cawg.io/consent/1.0-draft+initial-version/), Version 1.0 Draft of 12 July 2026 ("the consent draft"). Corrections are proposed in the unmerged [pull request #5](https://github.com/decentralized-identity/cawg-consent-assertion/pull/5) (v0.22); where this specification relies on that text, it says so.
- [CAWG Metadata Assertion 1.1](https://cawg.io/metadata/1.1/)
- [Commission Implementing Regulation (EU) 2015/1502](https://eur-lex.europa.eu/eli/reg_impl/2015/1502/oj) (levels of assurance)

## 3. Terms

- **Depicted person.** A natural person who is recognisably shown in the asset.
- **Verifier.** An independent party that verifies age, identity and consent of depicted persons, and issues verified model release credentials. A verifier is the *issuer* of the credential.
- **Producer.** The party that signs the C2PA claim (the claim signer).
- **Validator.** A party that evaluates the model release assertions of an asset (§9), such as a platform deciding on publication.
- **List operator.** A party that maintains a list of trusted verifiers (§9.1).
- **Verified model release credential** (in this document: *credential*). The verifiable credential defined in §5.
- **Aggregate statement.** A statement that holds for every person a credential covers, without describing any of them individually.

## 4. Design principles

*This section is non-normative. The design decisions behind it are summarised in `DECISIONS.md`.*

1. **Aggregate, not per person.** A credential makes only statements that hold for *all* persons it covers. Examples: the number of persons, that all were adults, the intersection of their consent scopes, and the lowest assurance level among them. It contains no per-person entries and no pseudonyms. A relying party has to reject an asset as soon as any depicted person withdraws consent, so per-person detail would give it nothing it can act on. Per-person detail would also leak information.
2. **One credential per asset.** One verifier covers every depicted person of an asset. A person who was verified elsewhere is verified again by this verifier. With several verifiers per asset, two of them could cover the same person while another depicted person was covered by nobody, and no validator could tell (decision B18).
3. **Nothing stable across assets.** Every value in a credential either is shared with many unrelated assets (issuer, vocabulary values, day-granular dates) or is fresh and random for this asset (status list index). Nothing in a credential or its status check is stable for one person across assets.
4. **Status without callbacks.** Revocation is checked against a complete, cacheable list. A status check never tells the verifier which asset is being checked.

## 5. The credential

A credential is a W3C Verifiable Credential (data model 2.0), secured with COSE as described in vc-jose-cose §3.3.1. This follows CAWG identity claims aggregation (§8.1.4). The unsecured credential is described by the JSON Schema in `schema/credential.schema.json`. An example is in `examples/credential.json`.

### 5.1 Top-level properties

A credential SHALL contain exactly the following properties, and no others:

| Property | Requirement |
|---|---|
| `@context` | SHALL be `["https://www.w3.org/ns/credentials/v2", "https://example.org/vmr/0.1/context/"]`. |
| `type` | SHALL be `["VerifiableCredential", "VerifiedModelReleaseCredential"]`. |
| `issuer` | SHALL be a DID (string). `did:web` is RECOMMENDED. |
| `validFrom` | SHALL be the issuance date, truncated to midnight UTC (`YYYY-MM-DDT00:00:00Z`). |
| `validUntil` | OPTIONAL. If present, SHALL be the first day of a calendar quarter at midnight UTC (`YYYY-01-01`, `-04-01`, `-07-01` or `-10-01`, then `T00:00:00Z`), and SHALL be no later than the earliest end of consent among the persons covered: that end, rounded down to the start of its quarter. |
| `credentialSubject` | See §5.2. |
| `credentialStatus` | See §5.3. |
| `credentialSchema` | OPTIONAL. If present, SHALL reference this specification's schema. |

A credential SHALL NOT contain `id`, `name`, `description`, `evidence`, `termsOfUse`, `refreshService`, `confidenceMethod` or `renderMethod`. Each of these could carry a value that is unique per person, or that is the same across all assets of one person.

### 5.2 Credential subject

`credentialSubject` SHALL be an object with exactly the following properties. In particular, it SHALL NOT contain `id`.

| Property | Type | Meaning |
|---|---|---|
| `depictedPersons` | integer ≥ 1 | *n*: the number of depicted persons in this asset that this verifier verified. In this version *n* SHALL equal *N* (§4, principle 2). The two properties are kept apart so that a later version can allow more than one verifier per asset. |
| `depictedPersonsTotal` | integer ≥ `depictedPersons` | *N*: the total number of depicted persons in this asset, as established by this verifier. |
| `minimumAge` | `18` \| `21` | Every one of the *n* persons had at least this age at the time of recording. |
| `consentScope` | array of scope values (§6.1), unique, non-empty, MUST include `depiction` | Every one of the *n* persons consented to each listed use. This is the intersection of their individual consents. |
| `identityAssurance` | assurance value (§6.2) | The lowest level of identity proofing applied to any of the *n* persons. |
| `subjectBinding` | binding value (§6.3) | The weakest method by which any of the *n* verified persons was matched to a person in this asset. |
| `c2paAsset` | object | The `signer_payload` of the carrying assertion (§7), serialised to JSON as in CAWG Identity Assertion §8.1.2.6 ("Binding to C2PA asset"): the snake_case field names unchanged, byte strings as standard base64 (RFC 4648 §4, not URL-safe). |

A verifier SHALL NOT issue a credential if any of the *n* persons was under `minimumAge` at the time of recording, or did not consent to `depiction`.

**Time of recording.** A verifier SHALL NOT issue a credential unless it has established an earliest date of recording *D* by one of the routes in §7.4, and that each of the *n* persons had at least `minimumAge` on *D*. *D* SHALL NOT be taken from the producer's statement, from file metadata or from a time stamp. A time stamp shows that a recording existed before a time, not that it was made after one. Neither *D* nor anything else from §7.4 is included in the credential (§12, open issue 5). Material recorded before the verifier was involved can therefore not receive a credential (§12, open issue 16).

A credential attests to real persons as they were recorded. Therefore:

- A verifier SHALL NOT issue a credential if the asset was generated wholly by an algorithm. This includes assets whose C2PA actions declare the digital source type `trainedAlgorithmicMedia` or `algorithmicMedia` from the [IPTC Digital Source Type vocabulary](https://cv.iptc.org/newscodes/digitalsourcetype/). The verifier looks at every action and at the content itself; a validator checks only the `c2pa.created` action of the content manifest (§9.2), so the verifier's check is the broader one.
- A verifier SHALL NOT issue a credential if the depiction of any person in the asset is wholly or partly synthetic, or was synthetically altered, for example a swapped face, a changed apparent age, or a generated body.
- An asset that contains synthetic elements without altering any depicted person MAY receive a credential, for example a generated background (`compositeWithTrainedAlgorithmicMedia`). As for every credential, the verifier SHALL have compared the first-pass file, which has the bytes of the final asset (§7.2 step 2).

**Values that stay the same for a person.** A verifier SHOULD state the lowest value that the producer asks for, not the highest it could attest: `minimumAge` 18 and `identityAssurance` `substantial`, unless a higher value is requested. Producers SHOULD ask for one fixed set of values for all their assets, rather than per person. The same holds for `validUntil`: producers SHOULD leave it out, or use the same value for all their assets where consent allows. Such values are often the same in all of a person's assets, and within one verifier they split its clients into groups (§10).

### 5.3 Credential status

`credentialStatus` SHALL be a single `BitstringStatusListEntry` with `statusPurpose` set to `revocation`. Further requirements:

1. `statusListIndex` SHALL be chosen uniformly at random from the unused indexes of the list. It SHALL NOT be derived from any property of a person, a producer or a time.
2. The status list SHALL have at least 131,072 entries. This is the minimum length in Bitstring Status List 1.0.
3. A verifier SHOULD use a single `statusListCredential` URL for all credentials until that list is full. It SHALL NOT partition lists by person, producer or asset. Before it issues the first credential that references a status list, the verifier SHALL have that list's URL recorded on every list of trusted verifiers it is on (§9.1), since validators retrieve only the status lists recorded there.
4. When a person withdraws consent, the verifier SHALL revoke every credential that covers that person.
5. The verifier SHOULD publish revocations in batches, on a fixed schedule that does not depend on when withdrawals arrive. At each publication it SHOULD first draw the total number of indexes to set from a fixed distribution that does not depend on the revocations pending, and then make up the difference with decoys: unused indexes it sets. The lower bound of that distribution SHOULD exceed the number of revocations usually published at once. Adding a random number of decoys to the revocations is not enough: the total then grows with the number of revocations and reveals it. Bitstring Status List 1.0 [§6.5](https://www.w3.org/TR/vc-bitstring-status-list/#decoy-values) warns that decoys harm privacy if they do not simulate the population. This keeps the bits revoked for one person from showing up together as a group when successive lists are compared. An index flipped as a decoy SHALL NOT be assigned to a credential afterwards, because that credential would start out revoked.
6. A revoked credential MAY be reinstated, for example when a withdrawal is reversed. It SHALL NOT be reused for another asset. Decoys (item 5) SHALL also flip in the other direction: at each publication the verifier SHOULD draw the total number of indexes to clear in the same way, and make up the difference between it and the reinstatements by clearing earlier decoys, so that a change from 1 to 0 does not reveal a real reinstatement. A cleared decoy stays unassigned.
7. When a person withdraws consent, the verifier SHOULD offer to spread the revocations over several consecutive publications, each credential in a publication chosen at random, for example over four weeks. It SHALL explain that this hides better which assets belong together, but delays the withdrawal. It SHALL also explain the limit: spreading hides the revocations from someone who sees a few of the person's assets by chance, not from someone who deliberately follows many of that verifier's assets (§10). The person decides; without a choice, all revocations are published in the next publication. The same applies when a withdrawal is reversed (item 6).

   *Rationale (non-normative):* decoys (item 5) flip unused indexes. Someone who holds several of a person's assets watches only those assets' indexes, and decoys never touch them. Without spreading, all of them flip in the same publication. Spreading does not make this impossible either, see §10.
8. **Signing again.** The verifier SHALL sign its status list again, with a new `validFrom`, at least every 12 hours, also when no bit changes. A *publication* in items 5 to 7 is a signing at which bits change: revocations, reinstatements and decoys are applied only at publications, on the fixed schedule of item 5. A signing between publications SHALL leave every bit unchanged. Publications SHOULD take place at least once every 24 hours.

   *Rationale (non-normative):* a validator that decides on publication accepts a status list for at most 24 hours (§9.1 step 6). A list signed again every 12 hours leaves it time to retrieve a fresh copy. Drawing decoys only at publications keeps their number per publication independent of how often a verifier signs.

### 5.4 Securing

1. The credential SHALL be secured as a `COSE_Sign1` structure as described in vc-jose-cose §3.3.1. This is the mechanism of CAWG identity claims aggregation §8.1.4 ("Verifiable credential proof mechanism"), including the content type header `application/vc` that CAWG identity §8.1.5.2.1 requires.
2. The signing key SHALL be a verification method in the issuer's DID document.
3. A verifier SHALL NOT use signing keys that are specific to a person or a producer.
4. A credential SHALL NOT carry its own RFC 3161 time stamp, although CAWG identity §8.1.4 permits one (the `sigTst2` header of CAWG identity §8.1.5.2.5). A time stamp has sub-second precision, so credentials issued in one session would be linkable by their issuance times. Trust in time comes from the C2PA claim's own time stamp.
5. The protected header SHALL contain exactly `alg`, `kid`, `typ` and `cty`, with the values in the table below. The unprotected header SHALL be an empty map. A validator SHALL treat anything else as malformed (§9.1 step 1). The unprotected header is not covered by the signature: anyone who handles the credential could otherwise store an identifier there, for example one per person, without breaking the signature.

6. The `COSE_Sign1` SHALL be tagged (CBOR tag 18). The payload SHALL be present as a byte string holding the credential as UTF-8 JSON, not detached. The signature SHALL have the form its algorithm defines: for ESP256 and ES256 the 64-byte concatenation of *r* and *s* (RFC 9053 §2.1), for ML-DSA-65 the signature of 3309 bytes, made with an empty context string ([RFC 9964](https://www.rfc-editor.org/rfc/rfc9964)). A validator SHALL treat anything else as malformed.

   | Label | Header | Value |
   |---|---|---|
   | 1 | `alg` | one of the algorithms of item 7. Any other value is malformed. |
   | 3 | `cty` | the text string `application/vc` |
   | 4 | `kid` | a byte string: the UTF-8 bytes of the DID URL of the verification method, for example `did:web:verifier.example#key-1` |
   | 16 | `typ` | the text string `application/vc+cose` |

   Status list credentials (§9.1 step 6) are secured in exactly the same way.

   *Non-normative:* the same applies to any other securing mechanism. If the credential is ever carried with an embedded proof, such as a Data Integrity proof in a consent credential (§8), it should carry exactly one proof, by the issuer. A proof set accepts further proofs, and each can carry its own key identifier.

7. **Signature algorithms.** A verifier SHALL sign credentials and status lists with one of these algorithms, and a validator SHALL accept all three:

   | Algorithm | `alg` | Key | Reference |
   |---|---|---|---|
   | ESP256 | `-9` | EC2, curve P-256 | [RFC 9864 §2.1](https://www.rfc-editor.org/rfc/rfc9864) |
   | ES256 | `-7` | EC2, curve P-256 | RFC 9053 §2.1 |
   | ML-DSA-65 | `-49` | AKP, `alg` ML-DSA-65 | [RFC 9964](https://www.rfc-editor.org/rfc/rfc9964) |

   A key SHALL be used with one algorithm only: the one the list of trusted verifiers records for it (§9.1). A verifier SHOULD use ESP256 rather than ES256 for a new key. It SHALL NOT sign with an algorithm from the date *R* on (now ≥ *R*) from which a list it is on retires that algorithm, and it SHALL NOT issue a credential with a `validUntil` later than *R* (§9.1, "Retired algorithms"). A credential signed with an algorithm that has such a date SHALL therefore have a `validUntil`. These are rules for issuing, for dates announced before the credential was issued; a validator does not check them.

   *Rationale (non-normative):* ESP256 and ES256 give the same signatures with the same key. The IANA registry marks ES256 as deprecated because the name alone does not fix the curve; here the key on the list fixes it, so ES256 stays acceptable. A validator still compares the header's `alg` exactly with the algorithm recorded for the key (§9.1 step 2): a key recorded as ESP256 does not verify an ES256 header. ML-DSA-65 is the post-quantum algorithm, at NIST security category 3. C2PA 2.5 §12.3.1 also allows ML-DSA-44 and ML-DSA-87; one post-quantum algorithm keeps validators simple. Composite signatures, which pair a classical and a post-quantum algorithm, are not used: a credential can be secured again instead (item 8).

   *Non-normative:* CAWG identity claims aggregation, whose securing this specification reuses (item 1), currently lists different algorithms for signing and for validating. Its signing section allows the C2PA algorithms "in version 2.4 or any subsequent version". Its validation section accepts only `-7`, `-35` to `-39` and `-8`, and gives `cawg.ica.invalid_alg` for anything else ([validating.adoc at commit 4266ecb](https://github.com/decentralized-identity/cawg-identity-assertion/blob/4266ecb/docs/modules/ROOT/partials/credential-types/identity-claims-aggregation/validating.adoc)). ESP256 and ML-DSA-65 are not among them. That list does not apply to this assertion, which has its own label and its own validation (§9). A validator that reuses CAWG's code for claims aggregation still has to accept the three algorithms above, as this item requires. Aligning the CAWG validation list with C2PA 2.5 is under discussion in [identity issue #283](https://github.com/decentralized-identity/cawg-identity-assertion/issues/283).

8. **Securing again.** Before an algorithm is retired, a verifier MAY secure a credential it issued again, with a key that uses another algorithm. The credential secured again SHALL keep `validFrom`, `validUntil`, the status entry and every other member, except `c2paAsset` where the hard binding changes (below). One status bit then still revokes both, and nothing changes that is shared with the person's other assets. The producer, or a platform acting for it, adds it in a new standard manifest, of which the earlier manifest becomes an ingredient (§9.4); not in an update manifest, whose model release assertions are not counted (§9.1). Securing again issues no new credential, so the rules for issuing for a derived asset (§9.4) do not apply. The earlier manifest is now an ingredient manifest: a claim thumbnail in it SHALL be removed by redaction, as §7.3 requires for every ingredient manifest.
   - For JPEG, PNG and GIF, adding a manifest leaves the hashed bytes unchanged. The hard binding stays the same, and the payload SHALL be the same bytes.
   - For other formats the hashed bytes depend on the size of the manifest store (§7.2 step 1), which grows by the new manifest and, for ML-DSA-65, by a signature of 3309 bytes. The producer makes a new first pass with a reserved size and the verifier checks it as in §7.2 step 2. `c2paAsset` then carries the new hard binding; nothing else in the payload changes.

   *Non-normative:* a verifier that secures again does so for all of its credentials that are still valid, in one run, not person by person.

9. **Key protection.** A verifier SHALL hold each signing key, for credentials and for status lists, in a cryptographic module that does not release the private key, such as a hardware security module or a cloud key management service. The module's current validation, for example under FIPS 140-3 or Common Criteria, SHALL list the key's signature algorithm (item 7); a validation that lists only other algorithms does not count for that key. A validator does not check this; it is a condition for a verifier's entry on a list of trusted verifiers (§9.1).

   *Non-normative:* in December 2026 ML-DSA-65 is offered by several hardware security modules and by at least two cloud key management services, and at least one hardware security module is validated under FIPS 140-3 with ML-DSA. No qualified signature creation device under eIDAS with ML-DSA was found. A verifier that wants to be anchored through an EU trusted list (§12, open issue 17) therefore uses ESP256 or ES256 for now.

## 6. Vocabularies

Values are closed lists. A list changes only in a new version of this specification. A small, fixed vocabulary is a privacy requirement: it keeps the number of possible combinations of values small, so that many unrelated assets share each combination.

### 6.1 Consent scope

| Value | The person consented to … |
|---|---|
| `depiction` | being recorded and appearing in the asset. Always required. |
| `public_distribution` | the asset being published or distributed to the public. |
| `download` | recipients downloading and keeping a copy. |
| `commercial_use` | use of the asset for commercial purposes, including advertising and licensing. |
| `derivative_works` | edits, excerpts and compilations being made from the asset. |
| `ai_training` | use of the asset for training or fine-tuning AI/ML models. |

*Informative:* `ai_training` corresponds to the CAWG Training and Data Mining Assertion.

### 6.2 Identity assurance

The values are ordered from weakest to strongest. A verifier MAY state a weaker value than the one it applied, for example to stay within the level it is certified for (§9.1 step 3).

| Value | Meaning |
|---|---|
| `substantial` | Identity proofing at least equivalent to level *substantial* in section 2.1.2 of the Annex to [Implementing Regulation (EU) 2015/1502](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=CELEX:32015R1502) ("Identity proofing and verification (natural person)"). In its first alternative, the person has been verified to be in possession of evidence recognised by a Member State that represents the claimed identity, the evidence has been checked to be genuine, and steps have been taken to minimise the risk of lost, stolen, suspended, revoked or expired evidence. |
| `high` | Identity proofing at least equivalent to level *high* in the same section. In its first alternative, this adds photo or biometric evidence that is checked as valid against an authoritative source, and a comparison of one or more physical characteristics of the person with that source. |

### 6.3 Subject binding

The values are ordered from weakest to strongest. A verifier MAY state a weaker value than the one it applied, for example to stay within the level it is certified for (§9.1 step 3).

| Value | Meaning |
|---|---|
| `asset_compared` | The verifier compared each verified person with the persons shown in this asset, and established the time of recording by a route of §7.4. It is the value for the session code route, and the weaker value that a verifier that was present may state. |
| `present_at_recording` | The verifier, or an agent acting for it, was present at the recording, confirmed the identity of each depicted person, and recorded there the hashes of the original recordings (§7.4). Before issuing, the verifier also compared the persons in this asset as for `asset_compared`. |

## 7. The assertion

### 7.1 Label and structure

A credential is carried in a C2PA assertion with the label `org.example.vmr.model_release`. The assertion is serialised as CBOR according to `schema/assertion.cddl`. Its structure follows the CAWG identity assertion ([§5.2](https://cawg.io/identity/1.3/#_cbor_schema)), with three differences: the binding (`hard_binding` instead of `referenced_assertions`), `pad1` being optional, and text forms being accepted for byte strings. It is not a `cawg.identity` assertion and does not use that label.

The assertion SHOULD be listed in the claim's `gathered_assertions` ([C2PA 2.5 §10.2.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)): it is "provided to the claim generator by other components in the workflow" and is "not attributed to the signer". Its fields:

- `signer_payload` contains `hard_binding` and `sig_type`.
- `hard_binding` is copied from the hard binding assertion of the manifest:
  - For `c2pa.hash.data` (JPEG and other non-BMFF formats), and for `c2pa.hash.bmff.v3` when it contains `hash` (for example a non-fragmented MP4), `hard_binding` SHALL contain `alg` and `hash`. `alg` is the hash algorithm identifier. `hash` is the hash value over the asset, with the manifest excluded. It SHOULD be a byte string. A producing tool that can only write text MAY store it as standard base64 text. Validators SHALL accept both forms.
  - For `c2pa.hash.bmff.v3` without `hash` (fragmented content validated with a Merkle tree, [C2PA 2.5 §16.3.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_bmff_based_hash)), `hard_binding` SHALL contain `alg` and `merkle`, a copy of the assertion's `merkle` array. In that copy, `hashes` and `initHash` follow the same rule as `hash`: byte strings, or standard base64 text from a tool that can only write text.
- `sig_type` SHALL be `org.example.vmr.cose_vc`.
- `signature` contains the `COSE_Sign1` structure from §5.4. It SHOULD be a byte string. A producing tool that can only write text MAY store it as standard base64 text. Validators SHALL accept both forms.
- `pad1` and `pad2` are optional padding, used to give the assertion a reserved size (§7.2). As in the [CAWG identity assertion §6.2](https://cawg.io/identity/1.3/#_creating_the_assertion), they SHALL contain only zero-value bytes. A producing tool that can only write text MAY store them as text consisting only of the character `0` (U+0030). A validator SHALL treat any other content as `org.example.vmr.credential.malformed`: padding must not be able to carry a value that identifies anyone.

*Rationale (non-normative):* the CAWG identity assertion binds through a hashed URI to the hard binding assertion. That hash includes a random salt that C2PA implementations add to each assertion. It is therefore only known while the manifest is being signed, and only reachable through library hooks. The hash value inside the hard binding is stable and can be learned in a first signing pass. Binding to it ties the credential to the asset's content rather than to one particular manifest. Re-signing identical content keeps the credential valid, provided the bytes outside the manifest stay the same (§7.2 step 1). Any change to the content invalidates it.

A manifest SHALL contain at most one such assertion. A validator evaluates every model release assertion (§9.1), and an asset with more than one does not have a valid verified model release (§9.2, `org.example.vmr.multiple_credentials` in its place in the order of results).

### 7.2 Constructing the assertion

1. The producer first makes every change to the asset content that the final file will have: a watermark used as a soft binding (§9.3), re-encoding, and any metadata outside the manifest. A change after this step changes the hard binding, and the credential no longer matches.

   The producer then determines the hard binding of the asset. With tools that do not expose it before signing, this is done by signing once (the *first pass*) and reading the values from the resulting hard binding assertion. The bytes outside the manifest store SHALL be identical in the first pass and in the final file. In practice the producer keeps these the same: the input file, the tool and its version (which decides where the manifest goes and what the hash excludes; between c2patool 0.26 and 0.29 the hash of the same TIFF, SVG and MP4 file differs), embedding versus a sidecar, the digital source type or parent ingredient given to the tool, and any remote manifest URL. A remote manifest URL is written into the asset (XMP), so it SHALL NOT depend on the manifest's label or instance identifier, which are new at every signing. Assertions inside the manifest may differ; the padding absorbs the difference in size.

   In many formats the hard binding depends on the size of the manifest. In BMFF (MP4, MOV) box positions are part of the hash. The producer SHALL therefore sign the first pass with placeholder assertions of a reserved size, one per expected credential, as in the [CAWG identity assertion §6.3](https://cawg.io/identity/1.3/#_interaction_with_data_hash_assertion) and C2PA 2.5 §11.7. The same applies to any other format whose hashed bytes depend on the manifest's size. That includes `c2pa.hash.data` in RIFF-based formats (WebP, AVI): the manifest chunk is excluded, but the RIFF size field in the file header is not. RIFF also follows a chunk of odd length with a pad byte, which lies outside the exclusion; a manifest one byte shorter therefore gives the same file size but different hashed bytes. The producer SHALL compare the hard binding itself, not only the file size. In TIFF, inserting the manifest adds an entry to the image file directory, which the hash covers. SVG stores the manifest as base64 text, so the file size changes in steps of four characters for every three bytes of manifest; the padding has to be adjusted accordingly. For JPEG, PNG and GIF the reservation is harmless.

   The credential binds to the algorithm and hash value of the producer's hard binding (§7.1), whatever algorithm the producer's tool chose. The verifier does not choose its own.
2. The producer prepares a `signer_payload` with that `hard_binding`, and provides the first-pass file. The verifier SHALL validate the hard binding of that file with a C2PA validator, so that its algorithm, exclusions and hash are those of these bytes. It SHALL refuse a hard binding with exclusions beyond the manifest store (§9.1 step 4), and SHALL check that the hard binding equals the `hard_binding` in the `signer_payload`. It then compares the persons shown in that same file.

   The verifier also checks, with the shot list and the original recordings, that the asset was made from recordings of a session whose time it established (§7.4).

   *Rationale (non-normative):* the credential binds to a hash that the producer supplies. Without the first-pass file, a verifier would sign a hash of content it never saw; even a verifier that attended the recording could then be given the hash of a different or altered recording. Without the check in §7.4, the verifier could not tell when the asset was recorded (§5.2).

   *Rationale (non-normative):* the original file, before any manifest was inserted, is not enough. In TIFF, WebP, AVI and BMFF (MP4, MOV, AVIF), inserting the manifest changes bytes that the hash covers, so a hash computed over the original does not match. In the prototype only JPEG, PNG and GIF kept the same hashed bytes, and only when the file had no manifest before and no remote manifest URL was used. The first-pass file has the bytes of the final file.
3. The verifier checks the depicted persons it covers. It then returns the secured credential with `c2paAsset` set to that `signer_payload`.
4. The producer writes the assertions, and the optional `cawg.consent` reference (§8), and signs the claim. Where step 1 used placeholders, the producer adjusts `pad1`/`pad2` so that the manifest has exactly the size of the first pass. The producer SHALL check that the resulting hard binding is identical to the one in the credentials.

### 7.3 Relationship to other metadata

A manifest carrying this assertion SHALL NOT contain, in any assertion or ingredient manifest, information that identifies a depicted person or that is stable across assets for that person. This includes:

- the IPTC/PLUS properties *Model Release Id*, *Person Shown*, *Person In Image* (with identifiers) and *Model Age*;
- the IPTC/PLUS property *Minor Model Age Disclosure* (`plus:MinorModelAgeDisclosure`). It states the age of the youngest model, as an exact age from 15 to 24, or as "Age 14 or Under", "Age 25 or Over" or "Age Unknown": in [PLUS LDF](https://ns.useplus.org/LDF/ldf-XMPSpecification#MinorModelAgeDisclosure), `AG-A18` means "Age 18", not "18 or over". That is finer than `minimumAge`, so it is a quasi-identifier;
- a `cawg.identity` assertion naming a depicted person.

The IPTC/PLUS property *Model Release Status* MAY be present (§8.1).

**Code values in the content.** The published asset SHALL NOT show a code value of the session code route (§7.4), as text or as a machine-readable code, in any part of the image or any frame. The verifier SHALL check the first-pass file for the code values of the session, which it knows, and SHALL NOT issue a credential while one is visible.

*Rationale (non-normative):* a code value is random and was current for one interval of at most 15 minutes of one session. Assets that show the same value are visibly from the same interval, and therefore show the same persons, even where no face is visible. The value would also lead anyone with access to the register straight from the image to the session.

**Metadata outside the manifest.** Asset metadata outside the C2PA Manifest ([C2PA 2.5 §12.2.2.9](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#asset_metadata_bindings)) is limited to an allowlist. Asset metadata here is any data in the asset that a decoder does not need to render the content: EXIF, XMP and IPTC-IIM blocks, maker notes, text chunks (PNG `tEXt`, `iTXt` and `zTXt`, RIFF `INFO`), BMFF `udta` and `meta` boxes, and comparable structures in other formats. The published asset SHALL contain no asset metadata other than:

1. technical properties that describe how to render the content: dimensions, orientation, resolution, colour space and ICC profile, bit depth, sampling, frame rate, duration and codec parameters;
2. the XMP property `dcterms:provenance`, when it points to the active manifest ([C2PA 2.5 §14.5.3.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html));
3. the IPTC/PLUS property *Model Release Status* (§8.1);
4. a copyright notice, a licensor and a rights URL, provided none of them names or otherwise identifies a depicted person;
5. the name and version of the software that wrote the asset, such as EXIF `Software` and XMP `xmp:CreatorTool`.

Everything else is excluded. This includes the date and time of recording, location, serial numbers of devices and lenses, maker notes, embedded thumbnails and previews, face and person regions, captions, titles, keywords and comments, editing history (`xmpMM:History`), creator contact information, and the IPTC/PLUS properties listed above. A property that is not listed but that a decoder needs to render the content counts as item 1. When the verifier cannot tell whether a property is of that kind, it SHALL treat it as excluded.

**Video in BMFF (MP4, MOV).** Some boxes that the format requires carry metadata. The following conditions apply:

- **Times.** The creation and modification times in the `mvhd`, `tkhd` and `mdhd` boxes cannot be omitted. They SHALL be zero.
- **Tracks.** The asset SHALL contain only video and audio tracks (handler types `vide` and `soun`). Excluded are:
  - timed metadata tracks (`meta`);
  - text, subtitle and chapter tracks (`text`, `sbtl`, `subt`);
  - timecode tracks (`tmcd`);
  - hint tracks;
  - cover art.
- **Names in required boxes.** Free-text names in required boxes, such as the handler name in `hdlr` and the compressor name in a visual sample entry, count as item 5. They may name software, and SHALL NOT name or otherwise identify a depicted person.

Metadata in `udta` and `meta` boxes, such as `ilst` items and the QuickTime `keys` (for example `com.apple.quicktime.location.ISO6709`), falls under the allowlist like any other asset metadata. An encoder name is item 5; everything else is excluded.

*Rationale (non-normative):* a timed metadata track can carry a location for every second of the recording, as action cameras and drones write it. A timecode track can carry the time of day of the recording. A subtitle or chapter track is free text.

*Rationale (non-normative):* an allowlist rather than a list of forbidden properties, because the set of metadata properties is open: vendors and applications keep adding them, and a name can hide in any free-text field. The date of recording was a SHOULD in v0.29 (decision B23). It is now excluded, as in the credential (§12, item 5).

Because a hard binding with exclusions beyond the manifest store is refused (§7.2 step 2), asset metadata is covered by the hard binding. It cannot change after the first pass without breaking the credential. The verifier SHALL therefore check the first-pass file and SHALL NOT issue a credential while it contains asset metadata outside the allowlist, or a property of item 4 that identifies a depicted person. C2PA does not attribute asset metadata to the claim signer (C2PA 2.5 §12.2.2.9), so this check is the only point where it is controlled.

**Thumbnails.** A manifest SHOULD NOT carry a claim thumbnail (`c2pa.thumbnail.claim`, [C2PA 2.5 §16.6.1.1.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_claim_thumbnails)): a manifest registered with a repository keeps it after a withdrawal (§9.3). If it carries one, it SHALL be a reduced rendering of the asset's own content and SHALL contain no asset metadata outside the allowlist above. The manifest store SHALL NOT contain:

- an ingredient thumbnail (a label starting with `c2pa.thumbnail.ingredient`, [C2PA 2.5 §16.6.1.1.2](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_ingredient_thumbnails)), in the active manifest or in any ingredient manifest;
- a claim thumbnail in an ingredient manifest. The content manifest, and an update manifest above it, are not ingredient manifests.

C2PA recommends generating ingredient thumbnails, and common tools add them by default. A producer SHALL therefore turn them off, or remove them from ingredient manifests by redaction ([C2PA 2.5 §8.8](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). The verifier SHALL check the manifest store of the first-pass file and SHALL NOT issue a credential while it contains such a thumbnail. A validator that notices one in the published asset SHOULD report it, with the informational code `org.example.vmr.thumbnail_present` next to the asset's result. This applies when C2PA validation of the asset's own manifest store succeeded, to every manifest in that store, including an ingredient manifest whose own integrity C2PA could not confirm, and whether or not the asset has a model release assertion; not to a manifest recovered through a soft binding (§9.3). The code does not change that result: the thumbnail is outside the hard binding, so it says nothing about the credential. A platform that receives this notice SHOULD NOT display the reported thumbnail, or offer it separately from the asset.

*Rationale (non-normative):* an ingredient thumbnail shows the ingredient, not the published asset. It can show what the producer cropped or blurred: a face, a tattoo, a room. A rule like "no more than the published asset shows" cannot be checked by anyone, so the rule is that there are none. Thumbnails do not affect the hard binding, so a producer could add one after the verifier's check; that is why validators are asked to report it.

**The claim signature.** The certificate in the claim signature, and the claim generator information, SHALL NOT identify a depicted person. A producer who is also depicted SHOULD sign through a claim generator whose certificate is shared by many unrelated producers, such as a signing service or the certificate of the tool itself. This matches the C2PA trust model, in which claim signing certificates are issued to "hardware & software signers" ([C2PA 2.5 §2.3.16](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)). The claim signature is not covered by the hard binding and may differ from the one on the first-pass file, so the verifier cannot check this. It rests on the producer (§10).

Producers SHOULD publish only a redacted manifest (C2PA redaction) when the internal workflow carried richer data.

**Update manifests.** A party that adds an update manifest to an asset carrying this assertion, such as a platform that re-signs an asset on upload (§9.1), SHOULD NOT add an assertion that identifies a depicted person or that is the same across a person's assets, such as the identifier of an uploader's account. An update manifest cannot change the content or the asset metadata, so the allowlist above is not at stake. Validators ignore model release assertions in update manifests (§9.1), but the rest of an update manifest is public.

*Rationale (non-normative):* for a person who publishes their own assets, the uploader account is that person. An account identifier in every asset they upload would link all of them, whatever the credential does.

### 7.4 The verifier's check of the recordings

This section sets out how a verifier establishes the earliest date of recording *D* (§5.2), and that an asset was made from recordings of that session. Nothing in it enters the credential or the assertion; it binds the verifier's process, and the trust list audits it (§9.1 step 3).

**Terms.**

- *Session:* a period of recording with the same depicted persons, covered by one check. One session check MAY cover several assets made from that session. The identity, age and consent of the persons are checked once per session.
- *Original recording:* a file as the recording device wrote it. A still taken from a video original recording is part of that original, not a separate one.
- *Shot list:* for one asset, the list that maps every part of the asset to an original recording and a position in it. For video this is every shot (editing software can export it as an edit decision list); for an image, the original it came from.
- *Code value:* a random value of at least 64 bits that the verifier serves for one session, shown as text or as a machine-readable code. A code value is current for at most 15 minutes and is then replaced by a new one. Code values are drawn at random when served; they SHALL NOT be derivable from anything the producer holds. The verifier records the interval in which each value was current.

**Routes for *D*.** One of the following SHALL apply:

1. **Presence** (`present_at_recording`). The verifier, or an agent acting for it, is present at the recording. Before leaving the session it computes the hash of each original recording itself, or takes it from a C2PA Manifest that the recording device signed. *D* is the day of the recording.
2. **Session code** (`asset_compared`). During the recording the producer obtains the current code value from the verifier, for example with an app or a web page. Then:
   1. Each original recording shows a current code value, on a screen or card in the scene, not added afterwards. In a video original it appears within the first 10 seconds, in the same continuous shot as the depicted persons, with no cut in between. In a photo original it appears in the image. The code value is evidence for the verifier only: the producer cuts or crops it out of the published asset (§7.3), and the shot list then refers to the part of the original without it.
   2. The verifier SHALL receive the hash of each original recording no later than 6 hours after the code value shown in it stopped being current. If the original carries a C2PA Manifest signed by the recording device with a key that the device protects in hardware, and the signer is on a list of recording devices that the verifier follows (§12, open issue 11), the hash MAY arrive up to 7 days later. The verifier records the hashes and when it received them. A hash received before the code value shown in that original was served SHALL NOT be accepted: a recording that already existed cannot show that code value.
   3. *D* is the day the first code value of the session was served.

   An original recording whose hash the verifier did not receive in time SHALL NOT be used for an asset that receives a credential.

**Per asset.** For each asset the producer provides, besides the first-pass file (§7.2 step 2):

1. **The shot list.** The verifier SHALL check that it covers the whole asset without gaps, and that it refers only to original recordings whose hashes it received in time.
2. **For each original in the shot list:** a photo original in full; for a video original, the excerpt in which the code value and the depicted persons appear. The verifier SHALL check the code value against its record, and that every part of the asset is consistent with the excerpt of its original: the same persons, clothing and place.
3. **Selected originals in full.** After receiving 1 and 2, the verifier selects video originals from the shot list at random, from a source the producer cannot predict: at least three, or all if there are fewer, and at least one in five. The producer provides them in full. The verifier SHALL check their hashes, that the excerpt is the start of the original, that there is no cut between the code value and the persons, and that the positions in the shot list match the asset.

The verifier SHALL NOT keep original recordings, excerpts or first-pass files after its check, and SHALL NOT use them for any other purpose. It keeps the hashes, the shot lists and the intervals of the code values in its register. An auditor of the trust list that receives originals or first-pass files is bound in the same way, and SHALL delete them when its audit of that session is complete. Deletion includes copies in caches and backups.

Media sent to the verifier or to the auditor SHALL be encrypted in transit. It SHALL NOT be stored by a third party, other than a processor bound by the same rules on use and deletion.

*Rationale (non-normative):* these are the most sensitive files in the design: unredacted, sometimes never published, and tied by the register to the persons depicted. Apart from the register, nothing of them is kept beyond hashes.

**Keeping and producing the originals.** As a condition of issuing, the producer SHALL keep the original recordings of the session for as long as any credential from it is valid, and SHALL provide any of them in full on request of the verifier or of the auditor of the trust list. If an original is not provided, or does not have the recorded hash, the verifier SHALL revoke every credential from that session and report it to the operator of the trust list.

*Rationale (non-normative):*

- The danger is old material of a person who was a minor then and is an adult now. A code that was secret until the session shows that a recording was made after it was served. The time limit on the hashes shows that it existed soon after. Together they bound the time of recording without trusting the producer.
- A code value shown in the scene can be added afterwards to old material by editing. The rolling code and the time limit of 6 hours leave little time for that. The consistency check in "per asset" item 2 requires old material to match the persons, clothing and place of the session. Random selection, the duty to keep the originals, and later requests by an auditor make a forgery that was accepted discoverable later. The hashes the verifier holds make it evidence of fraud. A recording device that signs in hardware closes this route, because editing after capture breaks its signature; presence closes it too.
- Selecting from the asset's own shot list, not from all originals, ensures that the check covers what is in the asset.
- Photo originals are small and are therefore always provided in full. Video originals can be hundreds of gigabytes per session; they are selected at random.
- File names, sequence numbers and capture dates in metadata are written by the producer's equipment and can be changed. They SHALL NOT replace a code value.
- In practice the session code route needs an app that shows the current code value and sends the hash of each recording when it ends. Without one, the time limit is hard to meet for a producer working alone. Such an app is a convenience. The security of the route does not depend on it, because it rests on the code values and the times recorded by the verifier.

## 8. Linking from `cawg.consent` (proposed extension)

*This section proposes an extension to the [CAWG Consent Assertion](https://cawg.io/consent/1.0-draft+initial-version/) (Version 1.0 Draft, 12 July 2026). It is not part of the CAWG draft until CAWG adopts it. The credential and the assertion in §5–§7 do not depend on it.*

The published consent draft has no way to bind identity consent to a participant who holds no `cawg.identity` assertion: consent draft §4.3 requires `bound_actor`, a reference to that assertion. In v0.22 (pull request #5), `bound_actor` is the label of that assertion without a hash, and the participant is bound by the identity assertion that lists the consent assertion among its referenced assertions; neither works without an identity assertion. How that binding is built is under discussion in [consent issue #7](https://github.com/decentralized-identity/cawg-consent-assertion/issues/7). A producer MAY express each verified model release as a consent reference. If it does, the following rules apply.

1. There SHALL be one consent reference per `org.example.vmr.model_release` assertion. These references are carried in the manifest's single `cawg.consent` assertion, alongside any other consent references. The consent draft (§4) calls the consent assertion "signer-attested" and says "it is not a gathered assertion"; pull request #5 names the C2PA term, a created assertion. The `cawg.consent` assertion SHALL therefore be listed in the claim's `created_assertions`. A producer that has a `cawg.identity` assertion SHOULD list `cawg.consent` among its referenced assertions; pull request #5 recommends this for every consent assertion. It also requires it for the identity assertion of a participant who "holds a credential and is identified in the manifest". A person covered by a verified model release is not identified, so that requirement does not apply to the references of this section.
2. Each such reference SHALL contain:
   - `reference_type`: `permission_record`, an existing value of the consent draft (§4.2: "another record expressing permissions for the asset"). The status list at `uri`, read at the credential's `statusListIndex`, says whether the permission still stands;
   - `consent_domain`: `identity`;
   - `uri`: the `statusListCredential` URL of the credential. That URL is shared by all credentials of the verifier, so it is not linkable;
   - `record` (proposed new field, used instead of `bound_actor`): a map with
     - `url`: the JUMBF URI of the model release assertion in the same manifest, in the relative form the claim's assertion list uses: `self#jumbf=c2pa.assertions/` followed by the assertion's label, including any `__n` suffix.

   `record` carries no hash. The claim lists the model release assertion with its hash, and C2PA validation checks that hash ([C2PA 2.5 §14.10.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), so the assertion is already protected. Such a reference SHALL NOT contain `bound_actor`: a consumer that knows only the consent draft would follow it.
3. A validator SHALL recognise these references by a `record` whose `url` ends in `c2pa.assertions/` followed by a model release label (§7.1, including any `__n` suffix), whether the URI is relative or absolute; not by their type. A `record` that names another kind of record is not covered by this section. If the manifest has a `cawg.consent` assertion and any of the following holds, the consent checks fail without examining the references further (the result is `org.example.vmr.consent_reference_mismatch`, in its place in the order of §9.2): `consent_references` is not an array; an entry of it is not a map; an entry has a `record` that is not a map with a string `url`. Otherwise, if any reference is covered by this section, a validator SHALL check all of the following:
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
- **Where the draft is heading.** Pull request #5 lists as future work "a way to reference a subject who holds no identity assertion in the manifest" and "a field identifying the asset by its C2PA content binding". A `record` pointing to a model release assertion is one answer to the first. It also gives the second: the credential in that assertion carries the asset's hard binding in `c2paAsset` (§7.1). v0.22 §4.3 also says a reference "SHOULD also identify the asset by reference to that content binding"; the credential does this.
- **Which manifest counts.** v0.22 §4 tells a consumer to read "the `cawg.consent` assertion present in each manifest in the C2PA manifest store". This specification counts only the content manifest: a reference in an ingredient manifest gives the derived asset no verified model release (§9.4). An ingredient's own references are still checked when that ingredient is evaluated as an asset in its own right (§9.4). [Consent issue #8](https://github.com/decentralized-identity/cawg-consent-assertion/issues/8) proposes the same rule for the consent draft.
- **Who declares.** §4.1 of the consent draft says identity consent is "declarable only by that participant or by that participant's authorized representative". Here the participant declares consent to the verifier. The verifier attests that this happened; it does not declare the consent. The consent draft (§3) assigns the same role to its signer: "The signer does not declare the consent itself." Pull request #5 keeps this for the claim signer and any identity endorser: "Neither declares the consent itself."
- **Serialisation.** The consent draft says the assertion is "carried as a CAWG metadata assertion", which would mean JSON-LD; pull request #5 removes those words and says nothing else about serialisation; its one example is written in JSON notation. Until CAWG settles it, this specification does not fix whether `cawg.consent` is CBOR or JSON. The prototype writes CBOR.
- **Where the terms are.** The consent draft references terms that live at an authority and can change. Here the terms (`consentScope`) are fixed in the credential, and only their revocation is live. Narrowing consent means revoking the credential and issuing a new one.

*Rationale (non-normative):* The only departure from the consent draft's schema is `record` in place of `bound_actor` (decisions B9 and B21). The same field, with a `hashed_ext_uri` for a record outside the manifest, is proposed to CAWG. `record` does not use a hashed URI. A hashed URI covers a random salt that C2PA implementations add to each assertion, so a producer could not compute it before signing without library hooks (compare §7.1). A test with c2patool 0.29.0 confirmed this: two signings of the same input gave the same assertion two different hashes. It is not needed either: a test of both forms showed that a reference with its own credential hash (`bound_credential`, used up to v0.26) and a plain URI catch the same changes once C2PA validation is applied, and that neither protects against the claim signer, who writes both. What binds the credential to the asset is `c2paAsset` (§9.1). v0.22 drops the hash from `bound_actor` for a related reason, so that "no hash cycle can form". The design also deliberately differs from the draft's model of a live, per-participant record at a consent authority. A per-participant URI would make every asset of that participant linkable. Here, the current state is the revocation bit in a shared status list instead.

### 8.1 Producer-declared model release metadata

*This subsection needs no change to any CAWG or C2PA specification.*

Photo metadata already has vocabulary for model releases. The [IPTC Photo Metadata Standard](http://www.iptc.org/std/photometadata/specification/IPTC-PhotoMetadata-2025.1.html) includes the [PLUS](http://ns.useplus.org/LDF/ldf-XMPSpecification) property *Model Release Status* (`plus:ModelReleaseStatus`: "Summarises the availability and scope of model releases authorising usage of the likenesses"), with the values `MR-NON` (none), `MR-NAP` (not applicable), `MR-UMR` (unlimited model releases) and `MR-LMR` (limited or incomplete model releases). The [CAWG Metadata Assertion 1.1](https://cawg.io/metadata/1.1/) can carry it: "there are no restrictions on the metadata fields which can be represented".

A producer MAY add a `cawg.metadata` assertion with `plus:ModelReleaseStatus` next to the model release assertions, so that software that does not know this specification still sees, in existing vocabulary, that releases exist. As CAWG Metadata 1.1 §3 requires, the assertion is "a single JSON content type box containing the JSON-LD serialization", with an `@context`. It is the producer's own declaration, so it SHOULD be listed in the claim's `created_assertions`. An example is given in `examples/metadata-plus.json`.

The two differ in weight (informative):

| | `plus:ModelReleaseStatus` in `cawg.metadata` | Verified model release (§5–§7) |
|---|---|---|
| Who states it | the producer (or whoever signs over the metadata) | an independent verifier |
| What it is | a declaration | evidence that a check took place |
| Revocable per asset | no | yes |

A validator SHALL NOT derive the result of §9 from these properties, in either direction. A declared `MR-UMR` without a valid credential is not a verified model release, and a declared `MR-NON` does not invalidate one. A validator MAY report a contradiction.

§7.3 applies in full to this assertion. Of the properties it forbids, three are model release properties that a producer might expect to add here: *Minor Model Age Disclosure* (`plus:MinorModelAgeDisclosure`), *Model Age* (`Iptc4xmpExt:ModelAge`) and *Model Release Id* (`plus:ModelReleaseID`).

## 9. Validation

The requirements on how a manifest is built are requirements on the producer: which claim list an assertion is in (§7.1, §8, §8.1), what other metadata the manifest carries (§7.3), and whether a `cawg.identity` assertion references `cawg.consent` (§8). A validator is not required to check them, and the results in this section do not depend on them. A validator MAY report a violation that it notices.

*Non-normative:* the conformance test set in [`conformance/`](../conformance/README.md) has cases with fixed inputs and expected outcomes for this section, for §8, and for the verifier's checks of §7.3.

### 9.1 Per credential

**Content manifest.** If the active manifest is a standard manifest, it is the *content manifest*. If it is an update manifest ([C2PA 2.5 §11.3.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), the content manifest is the first standard manifest reached by following its `parentOf` ingredients. This is the manifest whose hard binding C2PA uses to validate the asset's content (C2PA 2.5 §14.12). A validator SHALL take the model release assertions, the hard binding (step 4), the claim time stamp (step 3), the `cawg.consent` assertion (§8) and the `c2pa.created` action (§9.2) from the content manifest. Model release assertions in an update manifest SHALL NOT be counted.

*Rationale (non-normative):* an update manifest adds information without changing the content, and has no hard binding of its own. The hard binding that the credential binds to is still the one that validates the asset. Without this rule, a platform that re-signs a stamped asset without changing it would make the credential disappear. A manifest store moved onto other content still fails: C2PA validates the content manifest's hard binding against the asset's bytes. An edited asset has a new standard manifest, and §9.4 applies.

For each `org.example.vmr.model_release` assertion in the content manifest, a validator SHALL perform the steps below. It SHALL issue the status code given for the first failing step.

| # | Step | On failure |
|---|---|---|
| 1 | Parse the `COSE_Sign1` and the credential. Check the credential against the schema, and against the requirements of §5 that the schema cannot express: `depictedPersonsTotal` ≥ `depictedPersons`; `validFrom` and `validUntil` are dates that exist in the calendar; every hash in `c2paAsset` decodes as standard base64 (RFC 4648 §4, with padding). The schema's `format` keywords are annotations and are not asserted. The assertion itself is not checked against the CDDL here, except that it has no members other than `signer_payload`, `signature`, `pad1` and `pad2`, that `signature` holds a `COSE_Sign1`, and that `pad1` and `pad2` hold only zeros (§7.1); any other difference in `signer_payload` is found by step 4. | `org.example.vmr.credential.malformed` |
| 2 | Take the signing key identified by `kid` from the issuer's entry in a list of trusted verifiers (below); keys recorded for another verifier are not considered. Before the signature is verified, in this order: a key marked compromised is not usable unless a time stamp excuses it; from *R* on, a key whose recorded algorithm is retired is not usable unless a time stamp excuses it (below). Then compare the header's `alg` with the algorithm recorded for the key, and verify the signature. | `org.example.vmr.untrusted_issuer` if no list the validator follows records a usable key with that `kid` for the issuer; `org.example.vmr.credential.signature_mismatch` if `alg` differs from the recorded algorithm or the signature does not verify |
| 3 | Check that the issuer is trusted, as described below. | `org.example.vmr.untrusted_issuer`. A validator MAY run the later steps for diagnosis, but the credential's result stays `untrusted_issuer`; a set status bit does not make it `revoked`. |
| 4 | Check that `c2paAsset` equals the assertion's `signer_payload`, and that its `hard_binding` (`alg` and `hash`, or `alg` and `merkle` member by member) equals the hard binding assertion of the content manifest. Where C2PA leaves out a hard binding's `alg` and the claim's algorithm applies, that effective algorithm is the one copied and compared. Values are compared, not encodings: a hash is compared as bytes, whether it is base64 text in the credential (§5.2) or a CBOR byte string in the assertion. Any difference, including a `sig_type` that differs only in the assertion, gives this step's code. That the hard binding matches the asset's bytes is checked by C2PA validation, which SHALL have succeeded. If it has not, the asset's result is the C2PA failure (§9.2), and this specification prescribes no result per credential. A hard binding with exclusions beyond the manifest store (C2PA reports `assertion.dataHash.additionalExclusions` or `assertion.bmffHash.additionalExclusions`, as information only) SHALL be treated as a mismatch: the credential binds `alg` and `hash`, not the exclusions, so excluded bytes could show anything. | `org.example.vmr.binding_mismatch` |
| 5 | Check that `validFrom` ≤ now, and that now < `validUntil` if `validUntil` is present. | `org.example.vmr.credential.expired` |
| 6 | Take the validator's retrieved copy of the complete status list (below), from any mirror or cache, that is not older than the validator's freshness policy. Check the bit. A freshness policy SHOULD NOT exceed 24 hours for a validator that decides on publication, such as a platform. | `org.example.vmr.revoked` if set, `org.example.vmr.status_unavailable` if no fresh list is available |

If all steps succeed, the result is `org.example.vmr.credential_valid`.

**Trusted verifiers (step 3).** This specification does not designate who maintains a list of trusted verifiers. As for C2PA signers ([C2PA 2.5 §13.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)) and identity claims aggregators ([CAWG identity 1.3 §8.1.5](https://cawg.io/identity/1.3/)), each validator chooses the lists it follows. A list SHOULD be maintained by a party that is neither a producer nor a verifier, from the results of certifying verifiers against published requirements (see `docs/verifier-requirements.md`, informative). A list records, for each verifier:

- its DID;
- a status and, where applicable, a date (table below);
- `notAfter`, the end of its certification, if any;
- the highest `identityAssurance` (§6.2) and the highest `subjectBinding` (§6.3) it is certified for;
- its signing keys, each identified by its `kid`, with its algorithm (§5.4 item 7; for an AKP key, the key's own `alg` member SHALL equal it, and a key whose `alg` member differs is not usable: step 2 gives `org.example.vmr.untrusted_issuer`) and, after a compromise, with the date *C* of the compromise;
- the URLs of its status lists (`statusListCredential`, §5.3 item 3).

A list also records the algorithms it retires, each with the date *R* from which it no longer trusts them (below).

A credential signed with a key that the list marks as compromised since *C* is trusted only if the claim signature has a trusted RFC 3161 time stamp earlier than *C*. Unlike a suspension, this holds from the moment the list marks the key, even while *C* lies in the future: a key that someone else may hold is not trusted for credentials without such a time stamp. Otherwise step 2 gives `org.example.vmr.untrusted_issuer`. `did:web` keeps no history of keys: if the verifier removed the key from its DID document, honest credentials signed earlier could no longer be verified, and if it left the key there, the thief could continue to sign. The list's record of keys solves both.

**Retired algorithms.** A list operator retires an algorithm when it can no longer assume that nobody can forge its signatures; for ESP256 and ES256 this is expected by 2035 at the latest: [NIST IR 8547](https://csrc.nist.gov/pubs/ir/8547/final) (Table 2) deprecates ECDSA after 2030 and disallows it after 2035. It announces the date *R* in advance. From *R* on (now ≥ *R*), a credential signed with a key whose recorded algorithm is retired is trusted only if the claim signature has a trusted RFC 3161 time stamp earlier than *R*, and that time stamp is itself signed with an algorithm the validator still trusts; otherwise step 2 gives `org.example.vmr.untrusted_issuer`. Before *R* nothing changes: unlike a compromise, a retirement is announced ahead, and until *R* no one is assumed able to forge. From *R* on, a status list signed with that algorithm is not accepted at all, since it has no claim time stamp. A verifier therefore records a key with another algorithm before *R*, and signs its status lists with it from *R* on: a credential that a time stamp excuses still needs a status list that can be accepted. Retirement, like a compromise, is decided before the signature is verified (step 2).

*Rationale (non-normative):* a time stamp signed with ECDSA can be forged by whoever can forge ECDSA, so after *R* it proves nothing about older ECDSA credentials. A credential either expires before *R* (§5.4 item 7 limits its `validUntil`) or is secured again with a post-quantum key before *R* (§5.4 item 8). An asset whose producer does neither loses its verified model release at *R*; it is not reported as revoked.

A validator SHALL always take the public key from the list, never from the DID document. A key that appears in the DID document but not in the list is not trusted (step 2, `org.example.vmr.untrusted_issuer`). Status list credentials (step 6) are verified with the list's keys in the same way. A status list signed with a key compromised since *C* is not accepted at all, since it has no claim time stamp: after a compromise, the verifier signs its status lists with a new key.

A list operator records a verifier's keys from its DID document when it adds the verifier, and when the verifier announces a new key. It SHOULD confirm a new key with the verifier through a second channel before recording it. It records a new status list URL when the verifier announces it, in the same way.

*Rationale (non-normative):* the status list URLs are on the list so that a validator knows what to retrieve before it sees any asset. A validator that learned them from assets would retrieve a new URL soon after an asset of that verifier turned up somewhere, which tells the verifier just that. `did:web` rests on DNS and web hosting. Whoever takes over the verifier's domain controls its DID document and could add a key, issue credentials with it, and publish a status list that hides revocations. The list is not on that domain, so the takeover does not reach it.

| Status | The issuer is trusted for a credential if … |
|---|---|
| `active` | always. |
| `suspended` since date *D* | now is earlier than *D* (a suspension may be scheduled), or the C2PA claim signature of the manifest carrying the credential has a trusted RFC 3161 time stamp (C2PA §10.3.2.5) that is earlier than *D*. |
| `distrusted` | never. |

In addition, the issuer is trusted only if:

- `notAfter` is absent, or now is not later than `notAfter`, or the claim signature has a trusted RFC 3161 time stamp not later than `notAfter`. As in X.509 ([RFC 5280 §4.1.2.5](https://www.rfc-editor.org/rfc/rfc5280#section-4.1.2.5)), `notAfter` is the last instant at which the certification holds; and
- the credential's `identityAssurance` and `subjectBinding` are no higher than the levels the list permits for that verifier.

A credential that claims a higher level than permitted results in `org.example.vmr.untrusted_issuer`: for that level, the verifier is not trusted.

**More than one list.** A validator that follows more than one list SHALL evaluate steps 2 and 3 within one list at a time: the key, its algorithm, any compromise and any retirement (step 2), and the status, `notAfter` and permitted levels (step 3) all come from the same list. A credential passes these steps if at least one list satisfies all of them. Even then, the issuer is not trusted, and the result is `org.example.vmr.untrusted_issuer`, if any list the validator follows marks the issuer `distrusted`, or marks the key compromised since a date *C* while the claim signature has no trusted RFC 3161 time stamp earlier than *C*. In step 6, the status list SHALL be one that a list satisfying steps 2 and 3 records for the issuer, signed with a key that the same list records; if several lists satisfy them, any one of them.

*Rationale (non-normative):* taking the key from one list and the status from another could trust a credential that no single list trusts. A list that distrusts a verifier, or reports a compromised key, knows something the others may not know yet, so a validator that follows it acts on it. A suspension, an end of certification, lower permitted levels or a retired algorithm are one list's own policy and do not overrule another list.

`validFrom` SHALL NOT be used for any of these dates. It is set by the verifier, so a suspended verifier could backdate it. Producers SHOULD obtain a trusted time stamp on the claim signature, so that their credentials remain usable if a verifier is later suspended. A recovered manifest (§9.3) is evaluated with its own claim time stamp.

A validator SHALL NOT request status in any way that identifies the credential or the asset, for example with a query parameter, a per-credential URL or a per-index request.

A validator SHALL retrieve status lists (step 6) independently of encountering assets. It does not need DID documents, since keys come from the list (step 2). It retrieves, on a schedule or when a cached copy expires, every status list URL that the lists it follows record. If it meets a `statusListCredential` that the lists do not record for that issuer, or one for which it holds no current copy, it SHALL NOT fetch it at that moment; the result is `org.example.vmr.status_unavailable`. A retrieval triggered by an asset would tell the verifier, and anyone watching the network, when and from where an asset of that verifier is being looked at. With a small verifier that narrows down who is depicted.

A list of trusted verifiers SHOULD be published as a signed document that a validator retrieves as a whole. A validator SHALL NOT query a list operator per asset: that would tell the operator which verifier was seen, where and when. A list operator MAY also offer a live query interface such as the [ToIP Trust Registry Query Protocol 2.0](https://trustoverip.github.io/tswg-trust-registry-protocol/approved/). A validator that uses one SHALL retrieve a verifier's current entry (status with date, `notAfter`, permitted levels) independently of encountering assets, for example on a schedule or when a cached entry expires, and SHALL evaluate the claim time stamp locally. It SHALL NOT send a claim time stamp or any other per-asset value: a time stamp is nearly unique per asset, and a query triggered by an asset reveals when it was seen. Evaluating against the time of a validated time stamp follows the proposal in [CAWG identity issue #297](https://github.com/decentralized-identity/cawg-identity-assertion/issues/297); sending that time to the registry does not.

For step 6, a status list counts as available only if all of the following hold:

- it is secured in the same way as the credential (§5.4 items 5 and 6), and its signature verifies with the key that the list of trusted verifiers records for the credential's issuer under the `kid` in its header. That key SHALL NOT be marked compromised, its recorded algorithm SHALL NOT be retired from a date *R* ≤ now, and the header's `alg` SHALL equal that algorithm: a status list has no claim time stamp (above);
- its `issuer` equals the credential's `issuer`;
- its `type` is `["VerifiableCredential", "BitstringStatusListCredential"]` and its `credentialSubject.type` is `BitstringStatusList`;
- its `id` equals `statusListCredential`, and a list the validator follows records that URL for the issuer;
- its `statusPurpose` is `revocation`;
- its `encodedList` decodes as Bitstring Status List 1.0 prescribes (multibase base64url without padding, then GZIP), to at least 131,072 entries (§5.3 item 2), and `statusListIndex` lies within them;
- its `validFrom` is not later than now, and now is no later than `validFrom` plus the validator's freshness policy;
- if it has `validUntil`, now is earlier than `validUntil`.

The bit for a credential is the one at `statusListIndex`, counted from the most significant bit of the first byte, as in Bitstring Status List 1.0. A set bit means revoked.

Unlike credentials, a status list carries its full publication time. It is one shared document, so its time links nothing.

### 9.2 Per asset

An asset has a **valid verified model release** if and only if:

1. there is at least one `org.example.vmr.model_release` assertion;
2. every one of them is `org.example.vmr.credential_valid`;
3. there is exactly one (§4, principle 2). This also rejects the same credential embedded twice;
4. its `depictedPersons` equals its `depictedPersonsTotal`.

The result for the asset SHALL be the first of the following that applies:

1. C2PA validation of the content manifest failed: C2PA's own failure code (§9.1).
2. There is no model release assertion: no code of this specification; the asset does not have a valid verified model release.
3. Any credential is `revoked`: `org.example.vmr.revoked`.
4. The content manifest declares wholly generated content (below): `org.example.vmr.synthetic_conflict`.
5. Condition 2 fails: the code of the first credential, in the order the claim lists the assertions, that is not `credential_valid`.
6. Condition 3 fails: `org.example.vmr.multiple_credentials`.
7. Condition 4 fails: `org.example.vmr.count_mismatch`.
8. A check on consent references fails (§8 step 3): `org.example.vmr.consent_reference_mismatch`.
9. Otherwise: `org.example.vmr.credential_valid`, and the asset has a valid verified model release.

Revocation comes first after a C2PA failure because it is the one result that a platform must act on whatever else is wrong. §9.3 and §9.4 give it the same precedence. Versions 0.23 and earlier allowed one credential per verifier, combined by summing; a validator of this version reports such an asset as `multiple_credentials`. An asset "evaluates to" a code in §9.3 and §9.4 in this sense.

The effective statement for the asset is the credential's own aggregate, with exactly these members: `depictedPersons` (which equals `depictedPersonsTotal` by condition 4), `minimumAge`, `consentScope` (in the order of §6.1), `identityAssurance` and `subjectBinding`.

If the content manifest declares that the asset was generated wholly by an algorithm (digital source type `http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia` or `http://cv.iptc.org/newscodes/digitalsourcetype/algorithmicMedia` in a `c2pa.created` action, compared as exact strings), the asset does not have a valid verified model release, whatever its credentials say. The result is `org.example.vmr.synthetic_conflict`.

A user interface SHOULD show only the effective statement, not the credential itself.

Credentials in ingredient manifests SHALL NOT be counted, except those of the content manifest reached through update manifests (§9.1).

### 9.3 Recovery through a soft binding

Ordinary editing, for example recompression or cropping, usually removes the C2PA Manifest. To make the verified model release recoverable, a producer SHOULD:

- add a `c2pa.soft-binding` assertion ([C2PA 2.5 §16.3.7](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#soft_binding_assertion)), using an algorithm from the C2PA soft binding algorithm list;
- register the manifest with a manifest repository that implements the C2PA Soft Binding Resolution API.

This specification adds nothing to these mechanisms. Its rules are about how a validator treats a manifest found through them, plus three points for time-based media and repositories:

- For video and audio, a producer SHOULD compute the soft binding per time interval, with one block per interval and a `timespan` scope in milliseconds ([C2PA 2.5 §16.3.7](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#soft_binding_assertion)). An excerpt can then be traced to its source.
- The manifest registered with a repository SHOULD be the manifest store of the published asset itself. For formats other than JPEG, PNG and GIF it SHALL be: a separately signed copy (a sidecar) is a hash over the original file, and in those formats the embedded manifest changes the hashed bytes (§7.2), so its credentials would fail step 4 of §9.1. For BMFF, the manifest store is in the C2PA `uuid` box with `box_purpose` `manifest` ([C2PA 2.5 Appendix A.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_embedding_manifests_into_bmff_based_assets)).
- A validator SHOULD send only a few soft binding values per asset, for example one per sampled interval up to a small fixed number, with the intervals spread over the whole asset. For time-based media with more than one sampled interval, a validator SHOULD treat a manifest as found only when at least two intervals match the same manifest. A single generic frame, such as a black frame or a fade, can otherwise tie unrelated content to a revoked release. Every value sent tells the repository something about the asset.

When the asset has no valid C2PA Manifest of its own, a validator MAY query a manifest repository with the asset's soft binding values. It SHOULD use `/matches/byBinding` rather than `/matches/byContent`, so that the repository does not receive the asset itself. If a manifest is found:

1. The validator validates the recovered manifest's model release assertions as in §9.1, and the recovered manifest itself with C2PA validation. A failed match between the recovered manifest's hard binding and the asset at hand is expected; it is the only C2PA failure that is ignored. Step 4 of §9.1 still applies: each credential's `hard_binding` SHALL equal the recovered manifest's hard binding.
2. If any credential is `org.example.vmr.revoked`, the result is **`org.example.vmr.revoked`**.
3. Otherwise, if the recovered manifest does not declare wholly generated content (§9.2), every credential is `org.example.vmr.credential_valid` as in item 1, conditions 3 and 4 of §9.2 hold and no check on consent references fails (§8), the result is **`org.example.vmr.recovered_unbound`**. Only the C2PA comparison of the recovered hard binding with the asset's bytes is excused, not the comparison of step 4. This means: a verified model release exists for an original that resembles this asset.
4. Otherwise, if an ingredient of the recovered manifest evaluates to `org.example.vmr.revoked`, the result is **`org.example.vmr.revoked`**, unless the recovered manifest has at least one credential of its own and all of them are `org.example.vmr.credential_valid`. Ingredients are evaluated as in §9.4.
5. Otherwise, the result is the same as if no manifest had been found.

A validator SHALL NOT report a valid verified model release on the basis of a soft binding match. A soft binding can collide, or be copied onto different content (C2PA Security Considerations §4.3.2.6). A match may therefore support a decision to restrict use, but never a decision to allow it.

`org.example.vmr.revoked` found through a soft binding SHOULD lead to review by a person, not to automatic removal. Someone can copy the watermark of a revoked asset onto other material to have that material removed.

*Non-normative:* `recovered_unbound` gives a platform something to act on. It can ask the uploader for the original with its manifest. It can also have a person compare the asset with the thumbnail in the recovered manifest, if it has one.

**After a withdrawal.** A repository keeps a revoked manifest unchanged. Removing its thumbnail would make C2PA validation reject the claim (`assertion.missing`, [C2PA 2.5 §14.10.4.1](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html)), and the asset would no longer be recognisable as revoked. A repository, and a platform that recovers a manifest, SHOULD NOT show the claim thumbnail of a manifest whose credential is revoked, except to a person reviewing the match.

The repository SHALL NOT be operated by a verifier that issued credentials in the manifest, or on its behalf. A watermark payload used as a soft binding SHALL be random per asset, and SHALL be chosen and embedded before the first pass (§7.2 step 1). It SHALL NOT depend on the manifest, its label or its identifier: a watermark scheme that encodes the manifest identifier, or that receives an identifier from the repository at registration, cannot be used, because embedding it would change the hashed bytes after the verifier signed. It SHALL NOT be derived from a person, a producer or a time.

### 9.4 Derived assets: excerpts, fragments and compilations

An excerpt, a trimmed or re-encoded version, or a compilation is a new asset with its own manifest. The source asset appears in it as an ingredient (`parentOf` or `componentOf`, [C2PA 2.5 §16.5.3](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_relationship)). C2PA does not evaluate the hard bindings of ingredients (C2PA 2.5 §14.11.3.3.1). An ingredient therefore does not show that the new asset has anything to do with the source.

- A derived asset has a valid verified model release only through its own credentials (§9.1, §9.2). They count the persons depicted in the derived asset itself.
- A validator SHALL NOT report a valid verified model release on the basis of a model release assertion in an ingredient manifest. The content manifest reached through update manifests (§9.1) is not an ingredient in this sense: the asset's content is validated against its hard binding.
- A validator SHALL use only ingredient manifests whose integrity C2PA validation confirmed, and SHALL NOT use ingredients at all when the derived asset's own manifest fails C2PA validation. The C2PA failure is then the result.
- The rules below apply per level. Each ingredient is first evaluated as an asset in its own right, with these same rules, including the order of §9.2 and the checks of §8 on its own `cawg.consent`, and with its own claim time stamp, except that C2PA does not compare its hard binding with any bytes. Step 4 of §9.1 still compares each of its credentials with the ingredient manifest's own hard binding. An ingredient whose own credentials are all `org.example.vmr.credential_valid` shields what lies below it, by the rule below, even if its result is not valid for another reason, such as `count_mismatch`.
- If an ingredient evaluates to `org.example.vmr.revoked`, the result for the derived asset SHALL be `org.example.vmr.revoked`, unless the derived asset has at least one credential of its own and all of them are `org.example.vmr.credential_valid`. In that case, the derived asset's own result applies, even if it is not valid for another reason, such as `count_mismatch`. Otherwise `revoked` replaces whatever other result §9.2 gives the derived asset, including `synthetic_conflict`; a C2PA failure of the derived asset stays, since ingredients are then not used.
- Otherwise, if the derived asset has no credentials of its own and an ingredient evaluates to a valid verified model release or to `org.example.vmr.derived_unbound`, a validator MAY report `org.example.vmr.derived_unbound`. Like `recovered_unbound` (§9.3), this is never a valid result.

**Issuing for a derived asset.** A credential for a derived asset is issued like any other (§5.2, §7.2, §7.3), with these additions:

1. every covered person's consent SHALL include `derivative_works` (§6.1);
2. the credential's `consentScope` SHALL NOT be wider than what each covered person consented to for the source;
3. the verifier SHALL record the credential in its register like any other, so that a withdrawal (§5.3 item 4) also revokes it, and so that the person can see it when they ask which credentials cover them.

*Non-normative:* a verifier can issue a credential for a derived asset at low cost. It already has the persons in its register, so it only needs to establish who is depicted in the derived asset. A compilation of assets from different verifiers needs one verifier that covers all its persons and checked their sessions (§7.4); the credentials of the sources do not carry over. A `c2pa.soft-binding` with a `timespan` scope (C2PA 2.5 §16.3.7) lets an excerpt be traced to its source through §9.3.

### 9.5 Status codes

*Non-normative:* this table collects the codes defined in §8 and §9. The sections named decide when each code applies.

| Code | Applies to | Meaning | Section |
|---|---|---|---|
| `org.example.vmr.credential_valid` | credential; asset | The credential passed every step of §9.1. For an asset: §9.2 holds, and the effective statement applies. | §9.1, §9.2 |
| `org.example.vmr.credential.malformed` | credential | Not a valid `COSE_Sign1`, not a valid credential, or padding that is not zero. | §9.1 step 1, §5.4, §7.1 |
| `org.example.vmr.untrusted_issuer` | credential | No usable key on the list, or the issuer is not trusted for this credential. | §9.1 steps 2 and 3 |
| `org.example.vmr.credential.signature_mismatch` | credential | The signature does not verify with the key from the list. | §9.1 step 2 |
| `org.example.vmr.binding_mismatch` | credential | The credential belongs to other content, or the hard binding has exclusions beyond the manifest store. | §9.1 step 4 |
| `org.example.vmr.credential.expired` | credential | Outside `validFrom` and `validUntil`. | §9.1 step 5 |
| `org.example.vmr.revoked` | credential; asset | The status bit is set. For an asset also through a recovered manifest or an ingredient. | §9.1 step 6, §9.3, §9.4 |
| `org.example.vmr.status_unavailable` | credential | No fresh, authentic copy of the status list. | §9.1 step 6 |
| `org.example.vmr.multiple_credentials` | asset | More than one model release assertion. | §9.2 |
| `org.example.vmr.count_mismatch` | asset | `depictedPersons` differs from `depictedPersonsTotal`. | §9.2 |
| `org.example.vmr.synthetic_conflict` | asset | The content manifest declares wholly generated content. | §9.2 |
| `org.example.vmr.consent_reference_mismatch` | asset | A consent reference to a model release assertion fails a check. | §8 |
| `org.example.vmr.recovered_unbound` | asset | A valid release exists for a resembling original found through a soft binding. Never valid. | §9.3 |
| `org.example.vmr.derived_unbound` | asset | Only an ingredient has a valid release. Never valid. Optional. | §9.4 |
| `org.example.vmr.thumbnail_present` | asset, informational | An ingredient thumbnail, or a claim thumbnail in an ingredient manifest (§7.3). Reported next to the result; does not change it. | §7.3 |

A failed C2PA validation is reported with C2PA's own code. An asset without any model release assertion has no result code from this specification: it does not have a valid verified model release.

## 10. Privacy considerations

*This section is non-normative.*

- **What a credential reveals:**
  - that *n* of *N* depicted persons were verified by this verifier;
  - the effective age threshold, consent scope and assurance;
  - the issuance day.
  
  Of these, only the verifier's identity and the issuance day are shared with the person's other assets. The verifier's identity is also shared with all of that verifier's other clients.
- **Small verifiers.** If a verifier has few clients, or few clients in one region, then naming it narrows the anonymity set. Validators and trust list operators should prefer verifiers with large, diverse client bases.
- **Assets with one person.** In an asset with a single depicted person, a revocation reveals that this person withdrew consent. It reveals nothing about the person's other assets, provided §5.3 is followed.
- **Issuance day.** All assets from one recording session will usually share an issuance day. They are typically linkable through their content anyway. Credentials covering one person across sessions on different days share nothing.
- **The verifier's register.** The verifier necessarily keeps a register that relates credentials to persons, for example to produce supporting documents on request. This register is the single point at which assets become linkable. It is subject to data-protection law and to the trust list's requirements, not to this specification. Where the assets depict sexual activity, the register is very likely data concerning a person's sex life, a special category under [GDPR Art. 9(1)](https://gdpr-info.eu/art-9-gdpr/). Processing it then needs an exception under Art. 9(2), presumably explicit consent, and, being large-scale processing of such data, a data protection impact assessment under [Art. 35(3)(b)](https://gdpr-info.eu/art-35-gdpr/).
- **Repository lookups.** A query for a soft binding tells the repository that someone is examining that asset. Keeping the repository separate from the verifier (§9.3) means that no single party learns both who is depicted and who is looking. `byBinding` queries reveal less than `byContent` queries.
- **Values that stay the same for a person.** `identityAssurance`, `minimumAge`, `validUntil` and, in assets with one person, `consentScope` are often the same in all of a person's assets. A rare value links: at a verifier issuing 100 credentials a day, a person's own assets would make up about 83% of all credentials sharing one exact `validUntil` date, which is why §5.1 allows only the start of a quarter (`docs/unlinkability.md`). Within one verifier they split its clients into groups. §5.2 therefore asks verifiers to state the lowest value the producer asks for, and producers to ask for one fixed set of values.
- **The credential in a published asset.** The register is not the only personal data. Next to an image of a recognisable person, the credential states facts about that person: that they were at least 18 or 21 when recorded, and what they consented to. Platforms, repositories and validators that process such assets may therefore process personal data, and with sexual content possibly data concerning a person's sex life (GDPR Art. 9). This specification does not settle their obligations, including whether they may keep a revoked asset to recognise it later (§9.3). It keeps what they process small: no identifier, no date of birth, no exact age.
- **Repositories after a withdrawal.** A repository keeps the manifest of a revoked asset, because that is what keeps the asset recognisable as revoked (§9.3). Any thumbnail in that manifest therefore stays stored after the person withdrew consent to being depicted. §7.3 discourages claim thumbnails for that reason, and §9.3 asks repositories and platforms not to show them once revoked. Without a thumbnail, a person reviewing a revoked match has only the match itself to go on, which leaves some room for a copied watermark to cause a wrongful removal.
- **Withdrawing everything at once.** Someone who holds several of a person's assets can see their bits flip when the person withdraws (§5.3 items 5 and 7). Spreading the revocations over time makes this harder but not impossible, and the person may prefer speed. In numbers: someone who follows 100 assets of one verifier, 5 of them the person's, and assumes that about 10% of credentials are revoked in a year, would see about one unrelated revocation over four weeks next to the person's five. Spread over four weeks, still about 87% of the changes they see are the person's; in one publication, 96%. Spreading helps mainly against someone who follows thousands of assets (`docs/unlinkability.md`, part C). A revocation mechanism that links nothing needs cryptography without an interoperable profile yet (§12, open issue 3).
- **The producer's certificate and identity assertion.** All assets signed with the same claim signing certificate, or carrying the same producer `cawg.identity` assertion (§8), are linkable as that signer's assets. For a studio, this links an asset to the studio, not to a person. For a producer who works alone and is depicted, a personal certificate would link all of that person's assets and could name them, whatever the credential does. §7.3 forbids that, but neither verifiers nor validators can enforce it. Signing services and tool certificates are the practical way to meet it.
- **Metadata outside the manifest.** Device serial numbers, location and names in EXIF or XMP would undo the unlinkability of the credential. §7.3 therefore allows only a short list of asset metadata in the whole published asset, and the verifier checks the first-pass file against it. Metadata that a platform adds after distribution is outside this specification.
- **Manifests added later.** A platform that adds an update manifest writes into the asset after the producer and the verifier are done. §7.3 asks it not to add an identifier that is the same across a person's assets, such as an uploader account. Nobody checks this before publication.
- **Fingerprints of tools.** The length of the padding (§7.1), the choice between byte strings and text (§7.1), the claim generator and the order of assertions differ between producing tools. They can show which tool or which producer made an asset. They are the same for all persons that producer works with, so they do not single out a person, except where the producer is the depicted person (see the producer's certificate above).
- **Not addressed:** recognition of a person from the image content itself.

## 11. Security considerations

*This section is non-normative.*

- **Binding to content.** The binding (§7.1) relies on C2PA validation of the hard binding, including its rules that only the manifest itself may be excluded from the hash.
- **Synthetic content.** A wholly generated asset cannot obtain a credential, because there is nobody to verify. A credential cannot be moved onto one either (§7.1, §9.3). This specification does not detect content. Where verified model releases are required, synthetic depictions of people are excluded because they cannot meet the requirement, not because they are recognised.
- **Self-issued credentials.** A producer issuing credentials for itself is prevented only by the trust list. A validator cannot reliably compare a DID issuer with an X.509 claim signer.
- **Wrong person.** A wrong or underage person being presented as the verified person is not prevented cryptographically. `subjectBinding` makes the strength of the match visible.
- **A verified face on another person's body.** An undeclared edit can put the face of a verified adult on the body of someone who was not verified. The verifier compares the asset with the original recordings (§7.4): each part of the asset must come from an original of the session and be consistent with it. This makes the edit visible when the swapped body is not in the session's originals; it relies on the verifier's attention, not on cryptography.
- **Covering one person twice.** With several verifiers per asset, two of them could each cover the same person, so that the counts held while another depicted person was covered by nobody. Since version 0.24 an asset has exactly one credential (§9.2).
- **Undercounting.** A depicted person who is not counted cannot be detected by validation. `depictedPersonsTotal` is established by the verifier, which saw the asset (§7.2 step 2). This reduces the risk but does not remove it.
- **Substituted content.** The credential binds to a hash that the producer supplies. A verifier that does not examine the bytes behind that hash attests to content it has not seen. §7.2 step 2 therefore requires the first-pass file and the original recordings for every credential. Version 0.20 and earlier had a value `producer_declared`, with which the verifier did not see the asset; it was removed in version 0.21.
- **Recordings made before a person was an adult.** A person who is an adult today may appear in material recorded when they were not. The verifier cannot tell from the asset when it was recorded, and a time stamp gives only a latest date. §5.2 therefore requires an earliest date *D* that does not come from the producer alone, established as in §7.4. With the session code route a residual risk remains: a producer who adds code values to old material convincingly within the time limit, with matching persons, clothing and place, and whose forged originals are neither selected nor later requested. The check makes this costly and leaves evidence; it does not make it impossible. Presence, or originals signed in hardware by the recording device, removes this risk.
- **Soft binding collisions.** An attacker may give different content the soft binding of a verified asset. §9.3 therefore never turns a soft binding match into a valid result. The worst outcome is a false alarm through a revoked credential.
- **Unavailable status.** An unreachable status list results in `status_unavailable`, never in "valid".
- **Verifier key compromise.** Handled through the list of trusted verifiers, which marks the key as compromised from the date *C*: from the moment it is marked, a credential signed with that key counts only with a trusted claim time stamp earlier than *C* (§9.1). The verifier records a new key and issues new credentials where needed. Continuity of a verifier's register and status list is a trust list requirement.
- **Persons without recognised identity evidence.** A verifier can only cover a person whose identity was proofed at level `substantial` or higher (§6.2). A person who cannot be proofed at that level, for example an undocumented person without evidence recognised by a Member State and without an eID means, cannot be covered by a credential. An asset in which such a person appears cannot have a complete verified model release (§9.2), so they are in practice excluded from assets where one is required. This is deliberate. Age estimation or vouching is not certain enough near the age threshold, and that certainty is what the credential attests. Relying parties that require verified model releases should be aware that they exclude these persons.

## 12. Open issues

1. Namespace and context URL. *Partly resolved in v0.12:* the JSON-LD context is drafted in `context/v1.jsonld` and expands every term of the example credential. [VC Data Model 2.0 §5.2](https://www.w3.org/TR/vc-data-model-2.0/#semantic-interoperability) requires it to be published at the URL in `@context`. The namespace and URL stay placeholders until there is a host. *Prepared in v0.41:* §1.1 lists where the placeholders occur and the rules for the final namespace; only the domain remains to be chosen.
2. ~~Video: fragments, excerpts and compilations~~: resolved in v0.8 (§9.4, decision B7).
3. ~~Unlinkable revocation~~: resolved in v0.12 (decision B8). Bitstring Status List with random indexes, a fixed publication schedule and decoys (§5.3) is the mechanism for this version. Accumulators and BBS-based proofs have no COSE-secured, interoperable profile for VC 2.0 yet and are left to a later version.
4. ~~Other `minimumAge` thresholds~~: resolved in v0.12 (decision B8). `18` matches the age below which a person is a minor in [18 U.S.C. § 2256(1)](https://www.law.cornell.edu/uscode/text/18/2256) and a child in Directive 2011/93/EU Art. 2(a); `21` serves jurisdictions and platforms with a higher limit. A further threshold needs a new version of this specification, so that a validator never meets a value it cannot order.
5. ~~Binding the time of recording~~: resolved in v0.12 (decision B8). It is not bound. `minimumAge` already refers to the time of recording, and a recording date would make assets linkable and narrow down who is depicted. *Amended in v0.21 (decision B16):* the verifier must establish the earliest date of recording before issuing (§5.2), but that date stays out of the credential.
6. ~~Governance of the list of trusted verifiers~~: resolved in v0.15 (§9.1 step 3, decision B10). Validators choose their lists; a list records status, end of certification and permitted levels, and is retrieved as a whole. Who operates a list is organisational and outside this specification.
7. ~~Territory or time in `consentScope`~~: resolved in v0.12 (decision B8). No. `consentScope` states what every covered person consented to without condition; `validUntil` bounds it in time. Conditional terms belong at a consent authority referenced through `cawg.consent`, outside this specification. Such a reference is per participant, so it makes that participant's assets linkable (see the rationale in §8).
8. ~~Hard bindings for BMFF~~: resolved in v0.8 (§7.1, §7.2, decision B6).
9. ~~§8 `bound_credential` salt problem~~: resolved in v0.4 (label plus credential hash, decision B4). *Superseded in v0.27 (decision B21):* a relative JUMBF URI in `record`, without a hash of its own.
10. ~~eIDAS citation~~: resolved in v0.12. §6.2 cites section 2.1.2 of the Annex and summarises the first alternative of each level from the regulation's text.
11. **Recording devices that sign in hardware** (§7.4). Which list of recording devices a verifier follows, and how it learns that a device's key is protected in hardware, is not yet settled. The C2PA trust list for claim signers is a candidate; whether it says enough about the device's key protection has to be established.
12. **Practicality of the session code route** (§7.4). The time limit of 6 hours, the selection of at least one in five video originals and the 15-minute code interval are first values. They are to be tested with producers, including people producing alone, before this specification is stable.
13. ~~Covering one person twice~~: resolved in v0.24 (decision B18). One verifier per asset. A region of the asset per covered person would allow several verifiers again; it may be added in a later version if there is demand.
14. ~~Signature algorithms~~: resolved in v0.52 (§5.4 items 7 and 8, §9.1 "Retired algorithms", decision B43). ESP256, ES256 and ML-DSA-65; the list records each key's algorithm and the date from which it retires an algorithm; credentials expire before that date or are secured again.
15. **Approval of the final asset by each depicted person.** In this version a verifier attests that each person gave consent to it; a person does not approve the final asset. Two forms are being considered, neither of which adds a property to the credential: a right for each person to review the final asset before issuance and to refuse it for that asset without withdrawing consent, and a verifier policy, recorded on the list of trusted verifiers (§9.1), under which every depicted person signs the asset's hard binding and the signatures stay with the verifier. A signature by the person inside the asset is not considered: the person's key would be the same in all of their assets (§4, principle 3). Whether verifiers can offer either form, at what cost, and whether producers and performers want it, is to be tested with them before this specification is stable.
16. **Material recorded before the verifier was involved.** In this version such material cannot receive a credential (§5.2, "Time of recording"): consent can still be given today, but nothing the producer holds shows that each person was adult on the day of recording, and file dates and time stamps do not bound that day from below. Producers and platforms hold existing catalogues, so this is likely the first question they ask. Two directions are being considered. A lower bound on the date of recording that the producer cannot alter, for example the start of validity of the signing certificate of a recording device that signed the original in hardware, would let a verifier establish *D* where every person was adult on that bound. A separate, weaker statement for other existing material would have to be distinguishable by every validator, so that it never passes as a credential under this specification. Neither is specified. How large existing catalogues are, and what platforms require for them, is to be tested with producers and platforms first.
17. **Alignment with the EUDI Wallet and eIDAS trust services.** This specification follows the CAWG identity assertion (§8): a W3C Verifiable Credential secured with COSE, a Bitstring Status List, and `did:web` issuers. The [EUDI Wallet Architecture and Reference Framework](https://github.com/eu-digital-identity-wallet/eudi-doc-architecture-and-reference-framework) makes ISO/IEC 18013-5 mdoc and SD-JWT VC the formats wallets support, uses the IETF Token Status List, and anchors issuers in X.509 certificates and trusted lists, not DIDs. Those formats bind attestations issued to a wallet; a credential carried in a C2PA manifest is not issued to a wallet. Because a validator takes keys only from the list of trusted verifiers (§9.1), a later version could let a verifier be anchored by an X.509 certificate or an entry on an EU trusted list without changing the credential. This is to be revisited when the Token Status List is published as an RFC, when a COSE profile for W3C Verifiable Credentials exists in ETSI TS 119 472-1, or when CAWG admits other credential formats.
18. **Depicted persons who are minors.** This version covers adults only (`minimumAge` 18 or 21, §5.2). That limit is a safety boundary: a credential that could also cover minors would protect only as long as every relying party checks the stated age. Many media also depict minors, whose consent is given by a legal representative, possibly with the child's assent, and may later be withdrawn by the child. The [CAWG consent assertion](https://github.com/decentralized-identity/cawg-consent-assertion) already names a representative who declares consent for a participant. If minors are covered, the preferred direction is a shared core (credential binding, status list, list of trusted verifiers, unlinkability) with separate profiles and a separate credential type for adults and for general media, so that a validator can never take one for the other, and with scopes that the general profile excludes. This is to be decided only after the legal requirements for consent on behalf of minors are established and media producers have confirmed the need.

## 13. Conformance

A party conforms to this specification in one or more of the roles below. It conforms in a role when it meets every requirement of the sections listed for that role. Requirements addressed to another role do not apply to it.

| Role | Sections |
|---|---|
| **Verifier** | §5 (the credential: content, status, securing); §6; §7.2 steps 2 and 3; the verifier's checks in §7.3 (metadata outside the manifest, code values, thumbnails); §7.4; recording status list URLs and keys, and signing status lists after a retirement (§9.1); issuing for a derived asset in §9.4. The verifier requirements in `docs/verifier-requirements.md` are informative; a list operator may make them binding. |
| **Producer** | §5.4 item 8, if it adds a credential secured again; §7.1; §7.2 steps 1 and 4, and providing the first-pass file in step 2; §7.3; the producer's duties in §7.4 (code values, hashes of the originals, keeping and producing the originals); §8 and §8.1, if it writes `cawg.consent` or `cawg.metadata`; the producer's rules for soft bindings in §9.3. |
| **Validator** | §9, including the retrieval rules in §9.1 and the consent reference checks of §8 step 3; not retrieving the context URL (§1.1); reporting `thumbnail_present` (§7.3). A validator that also queries a manifest repository meets §9.3. |
| **List operator** | What a list records, how keys are recorded and published (§9.1). |
| **Repository** | §9.3: operation independent of the verifier, the manifest kept unchanged, thumbnails of revoked manifests not shown. |
| **Platform** | As a validator, §9. Not displaying a reported thumbnail (§7.3). If it adds an update manifest, the update manifest rule in §7.3. If it acts on a recovered manifest, §9.3. |
| **Consumer of `cawg.consent`** | Retrieving `uri` (§8). |

*Non-normative:* the conformance test set in [`conformance/`](../conformance/README.md) tests the validator role, and the verifier's checks of §7.3 on files. Which roles a party claims, and whether it passes the test set, is for the list operator to record, not for this specification.
