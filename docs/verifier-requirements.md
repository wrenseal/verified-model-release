# Requirements for verifiers and the trust list

*Draft, 26 November 2026. Belongs to open issue 6 of the spec and threats D11, D12, D14 and D16. None of this can be enforced technically. It works through admission to, oversight of and removal from the trust list.*

## 1. Why this is needed

A credential is only as reliable as the verifier that issues it. The design makes errors **attributable** (every credential is signed by one verifier) and **recoverable** (revocation). But it cannot force a verifier to be honest or careful. The trust list must do that: who is on it, who comes off it, and who checks that.

## 2. What a verifier is, and what it is not

**It is:** an independent party that establishes that every verified depicted person is real, was an adult on the date of recording, and gave consent for the stated consent scope. That party issues a credential about this and maintains the status list.

**It is not:**

- an assessor of the content, except for age and consent;
- an operator of the manifest repository (B3);
- a party that puts identity data in the asset.

**Possible kinds of verifiers:**

| Kind | Strong in | Weak in |
|---|---|---|
| Age and identity verification company | document checks, liveness, scale | binding to the image; usually `asset_compared`, with a session code in advance (B16) |
| Independent on-set verifier | present at the recording (`present_at_recording`) | scale, cost |
| Notary or other profession with a disciplinary regime | independence, supervision, duty to retain records | technology, scale |

## 3. Requirements

### A. Independence (D12)

1. No ownership, control or shared management with a producer for which the verifier issues credentials. No financial dependence on one producer, for example no more than a fixed share of revenue.
2. **Payment per check, not per approval.** A refusal costs the producer as much as a credential, so that approving is not more profitable than refusing.
3. Never at the same time the claim signer of the same asset.

### B. The check itself (D14)

1. **Identity** at least at the level the credential states (`identityAssurance`). `substantial` requires a check of an official identity document and of its possession, as in the Mastercard requirement for content providers.
2. **Age on the date of recording**, not on the date of the check. The earliest date of recording must be proven, not only declared by the producer: the verifier was present at the recording, or the recordings show a rolling session code from the verifier (spec §5.2 and §7.4, B16). Material from before the check gets no credential.
3. **Consent in writing**, per element of the consent scope. Established with the person themselves, not only through the producer. The verifier speaks with each person at least once without the producer present, and then explains how withdrawal works. It also explains what withdrawal cannot do: copies that have already been distributed continue to exist; and whoever consented to `ai_training` cannot have models that are already trained rolled back (spec §6.1). For the session code route it also explains what the register then keeps: the hashes of the recordings, and when each recording was made, to within a quarter of an hour (N2). This is also stated in the written consent.
4. **Binding to the image** according to the level the credential states (`subjectBinding`). The verifier compares the **final result**, not an earlier version.
5. **Refuse** when in doubt about age, identity or voluntariness. Also refuse for synthetically altered persons (spec §5.2).
6. Every check is recorded, refusals included.
7. **Original recordings (B16, spec §7.4).** The verifier has the hashes of the original recordings: recorded itself on set, or received no later than 6 hours after the producer's displayed code value (7 days for a camera that signs in hardware). For each asset it checks that no session code is visible in the image (spec §7.3), and further the shot list, photos in full, for video the excerpt with code value and persons, and a random selection of at least one in five video recordings in full. It does not keep the recordings themselves afterwards; hashes, shot lists and code value intervals go into the register.
8. **Session codes** are random, at least 64 bits, change at least every quarter of an hour, and cannot be derived from anything the producer holds. The verifier records when each code value was current.
9. **The producer's duty to keep the recordings.** The verifier issues a credential only if the producer commits to keep the original recordings for as long as a credential from the session is valid, and to show them on request to the verifier or the auditor. If a recording is missing or its hash does not match, the verifier revokes all credentials from the session and reports this to the list operator.
10. **Recordings and first-pass files (B28, spec §7.4).** Transfer only encrypted. Do not store with third parties, except with a processor under the same rules. Delete after the check, including from caches and backups, and use for nothing else. The same applies to the auditor (G.2), once the audit of that session is complete.

### C. Register and personal data (D11)

1. The register (credential → persons → evidence) is the only point where assets can be linked to persons. Strict access rules and logging apply. Documents are stored separately from the link credential → person.
2. **Special categories of personal data.** For adult content the register is almost certainly data concerning a person's sex life within the meaning of Art. 9 GDPR. That requires a valid exemption, a DPIA and additional security. National rules for identity documents also apply, in the Netherlands for example for the BSN (citizen service number).
3. Retention period: as short as the law allows, but long enough to be able to provide "supporting documents upon request" for as long as the credential is valid. As soon as no credential from a session is valid any more, the verifier deletes the hashes, shot lists and code value intervals of that session (spec §7.4). They show, to within a quarter of an hour, when the recordings were made, and are then no longer needed for any check.
4. Access only for:
   - the person themselves;
   - a competent authority with a legal basis;
   - the auditor of the list, during a spot check.
   
   **Never for platforms or producers**, except for what the producer already knows.
5. **Logs of the service for session codes and hashes** (spec §7.4). That service sees when and from where a producer fetches code values and sends hashes, and therefore when and where recordings take place. The verifier records only what belongs in the register (hashes, shot lists, code value intervals). It keeps IP addresses and device data at most as long as needed to prevent abuse of the service, and at most 7 days. The service does not ask for location data.

### D. Revocation

1. The depicted person can withdraw consent themselves, directly with the verifier, without involvement or consent of the producer, and free of charge.
   Withdrawal never runs through an account, phone number or email address that the producer controls. The person can always identify themselves again, for example with eID or an identity document, and withdraw that way, even if they no longer have access to the original account.
   **As easy as giving consent** ([Art. 7(3) GDPR](https://gdpr-info.eu/art-7-gdpr/): "as easy to withdraw as to give consent"). If the person could give consent online, they can also withdraw online; no stronger identity check is required than was needed to give consent. The verifier may check that the request comes from the person themselves.
2. **Maximum delay** between withdrawal and publication, for example 24 hours. Batching changes (spec §5.3, D5) may not unreasonably hold up the revocation. Only if the person chooses so themselves does the verifier spread the revocations over a few weeks (spec §5.3 item 7).
3. On an error of its own, the verifier revokes the credentials and reports this to the operator of the list.
4. **A credential is not proof of voluntariness.** The verifier says so in its terms and in its communication with platforms. It cannot rule out coercion, only refuse when in doubt (B.5).
5. **Withdrawal applies per verifier.** A withdrawal works only for the credentials of the verifier that receives it. If another verifier has verified the same person, for example for a compilation (spec §9.4), that verifier's credential remains valid. The verifier says so when consent is given and when it is withdrawn, and asks whether the person was also verified by another verifier, so that they can withdraw there as well (B45).

### E. Technology

1. Keys in secure hardware: a hardware security module or cloud key management service that does not release the private key. The module's current validation (for example FIPS 140-3 or Common Criteria) lists the key's algorithm; a validation that lists only other algorithms does not count (spec §5.4 item 9, B46). One key per verifier or per period, never per person or per producer (spec §5.4). Every key is on the trust list; on theft the verifier reports the date, so that the list blocks the key from then on (spec §9.1).
2. Status list according to spec §5.3: at least 131,072 entries, random indexes, batched publication with decoys, at least once every 24 hours. Between publications the verifier re-signs the list at least every 12 hours, without changing bits (spec §5.3 item 8, B45); otherwise it falls outside the platforms' freshness limit of 24 hours. The list must also be available to caches and mirrors. The URL of each status list is on the trust list before the first credential refers to it (spec §5.3 item 3, B37); validators fetch only those URLs.
3. No tracking parameters and no request per asset (spec §9.1, D8).
4. **Default values.** The verifier states `minimumAge` 18 and `identityAssurance` `substantial`, unless the producer asks for a higher value (spec §10).

### F. Continuity (D16)

1. A successor arranged in advance, or escrow, for the register and the status list.
2. If a verifier stops, the status list remains available and persons can still withdraw.

### G. Oversight

1. **Certification** by a certification body that a national accreditation body has accredited according to **ISO/IEC 17065** (decided in B10). There are three separate roles: the scheme owner sets the requirements, the certification body assesses, and the list operator publishes. None of the three is a producer or a verifier. For the age part the requirements follow ISO/IEC 27566-1:2025. The British [ACCS](https://accscheme.com/) already works this way. This is the same line as in the CAWG discussion (cert-policy [#5](https://github.com/decentralized-identity/cawg-certificate-policy/issues/5)): a certificate says who signs; whether that party is competent and impartial is a matter of accreditation.
2. Annual audit, plus **spot checks**: for a randomly chosen credential the verifier must show the evidence to the auditor. The auditor can also request original recordings from the producer (B.9).
3. Incidents, such as a leaked register or a compromised key, are reported within a fixed period.

### H. Sanctions

1. **Suspension:** new credentials are no longer accepted.
2. **Removal:** no credential of the verifier counts any more.
3. **Decided (B5):** on suspension, credentials remain valid if an independent timestamp on the manifest proves that it existed before the date of suspension. On proven fraud (`distrusted`) no credential counts any more.

## 4. The trust list itself

| Question | Options | Considerations |
|---|---|---|
| Who operates the list? | industry organisation, payment networks, CAWG/DIF, regulator | Must be independent of producers and verifiers. Several lists side by side (per country or sector) are possible, because the validator chooses which lists it follows. |
| How is the list published? | **decided (B10):** a signed file that the validator fetches in full. TRQP may be added, but only with a query per verifier and not per asset | Aligns with the CAWG work on trust registry checks (identity [#297](https://github.com/decentralized-identity/cawg-identity-assertion/issues/297), [#298](https://github.com/decentralized-identity/cawg-identity-assertion/issues/298)). |
| What does it contain per verifier? | **decided (B10):** DID, status with date (B5), end of certification (`notAfter`), highest permitted `identityAssurance` and `subjectBinding` | Permitted levels prevent a verifier from claiming a higher level than it is accredited for. |
| Transparency | public list, public reasons for suspension | Trust for platforms. Depicted persons can see whether their verifier still counts. |

## 5. Open questions

1. Who wants to and can operate the list? Is there an existing organisation, or does one need to be created?
2. ~~Effective date per verifier on suspension~~: decided in B5.
3. ~~Enforcing permitted levels~~: decided in B10. A credential with a higher level than permitted gives `untrusted_issuer`.
4. ~~17065 or 17020~~: decided in B10. It will be 17065: certification of an ongoing service, with spot checks as oversight.
5. ~~Persons without an identity document~~: decided in B10. They fall outside the scope, deliberately and visibly (spec §11). There will be no lower level, such as an estimate or someone who vouches for you.
