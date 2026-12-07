# Enforcement: who checks which rule

**Status:** spec v0.38, 3 December 2026. Working document, informative.

The spec itself enforces nothing. This overview shows, for each rule, who checks it and what happens when someone breaks it. There are four layers, from hard to soft:

| Layer | Who | How hard |
|---|---|---|
| **A. Automatic** | every validator, for every asset | broken = no valid result; nobody has to pay attention |
| **B. Gate** | the verifier, before it signs | broken = no credential; a later change breaks the hard binding |
| **C. Oversight** | certification body, auditor, list operator | broken = suspension or removal from the list; works only if someone operates the list |
| **D. Trust** | nobody can check it | breaking it harms mainly the privacy of the depicted person; nobody notices |

The column *Prototype* says whether `prototype/tests/run.php` (part 1) or `prototype/tests/c2pa.php` (part 2) tests the rule. Layer A and the checks of layer B on the asset are also in the conformance test (`conformance/`, decision B30).

---

## A. Automatic: every validator

| Rule | Spec | If broken | Prototype |
|---|---|---|---|
| The credential is signed and not modified | §5.4, §9.1 step 2 | `signature_mismatch` | part 1, 2 |
| The key is on the list for that verifier, not only in the DID document | §9.1 step 2 (B25) | `untrusted_issuer` | part 1 |
| A stolen key counts only with a timestamp from before the theft | §9.1 (B17, B25) | `untrusted_issuer` | part 1 |
| The verifier is on the list, is not suspended or removed, and is certified for the stated levels | §9.1 step 3 (B5, B10) | `untrusted_issuer` | part 1 |
| The credential belongs to this asset (`c2paAsset` = hard binding of the pixels) | §7.1, §9.1 step 4 | `binding_mismatch` | part 1, 2 |
| No exclusions from the hard binding outside the manifest | §7.2 step 2, §9.1 step 4 | `binding_mismatch` | part 2 |
| Within the validity period | §9.1 step 5 | `expired` | part 1 |
| Not revoked; status list fresh and from the same verifier | §9.1 step 6 | `revoked` or `status_unavailable` | part 1 |
| The credential follows the schema: no extra properties, dates to the day, only known values | §5.1, §5.2, §9.1 step 1 | `credential.malformed` | part 1, schema check |
| No free space: only fixed fields in the protected header, empty unprotected header, padding only zeros | §5.4 item 5, §7.1 | `credential.malformed` | part 1, 2 |
| Exactly one credential per asset | §9.2 (B18) | `multiple_credentials` | part 1 |
| All depicted persons covered (`depictedPersons` = `depictedPersonsTotal`) | §9.2 | `count_mismatch` | part 1 |
| A fully generated image never gets a valid result | §9.2 | not valid | part 1 |
| The reference in `cawg.consent` is correct (relative URI, existing label, `uri` = status list, each once) | §8 step 3 (B21) | `consent_reference_mismatch` | part 1, 2 |
| A recovered manifest (soft binding) never gives "valid" | §9.3 | at most `recovered_unbound` or `revoked` | part 1, 2 |
| A derived asset is valid only with its own credential | §9.4 (B7) | at most `derived_unbound` | part 1, 2 |
| PLUS *Model Release Status* decides nothing | §8.1 | is ignored | part 2 |

**Why this works:** a validator needs to trust nobody except the list. A forged, moved or revoked credential drops out by itself.

---

## B. Gate: the verifier, before it signs

| Rule | Spec | If broken | Prototype |
|---|---|---|---|
| Every covered person was at least 18 on the date of recording | §5.2 (B16) | no credential | part 1 |
| Consent to depiction, and to the stated consent scope | §5.2, §6.1 | no credential | part 1 |
| Earliest date of recording established; asset made from recordings of that session | §5.2, §7.4 (B16) | no credential | not tested (procedure) |
| The first-pass file matches the `signer_payload` | §7.2 step 2 | no credential | part 2 |
| No identifying metadata outside the manifest (allowed list; video: times zero, only image and sound) | §7.3 (B23, B24, B27) | no credential | part 2 |
| No name of a depicted person in copyright, software or handler fields | §7.3 | no credential | part 2 |
| No ingredient thumbnails, no thumbnail in an ingredient manifest | §7.3 (B26) | no credential | part 2 |
| Derived asset: consent to `derivative_works`, consent scope not wider than for the source | §9.4 (B29) | no credential | part 1 |
| Lowest values the producer asks for, not the highest possible | §5.2 | (SHOULD) | not tested |

**Why this works:** the hard binding is fixed at the moment the verifier signs. Anyone who puts metadata back afterwards or changes the image breaks the credential (layer A).

**What this does not cover:** the manifest itself is outside the hard binding. What the producer adds to the manifest after the check, the verifier does not see (see layer D).

---

## C. Oversight: who checks the verifier

| Rule | Where | Who | If broken |
|---|---|---|---|
| Certification according to ISO/IEC 17065 | requirements G.1 (B10) | certification body | not on the list |
| Annual audit and spot checks: show evidence for a random credential | requirements G.2 | auditor | suspension |
| Request original recordings from the producer | §7.4, requirements B.9 | verifier, auditor | producer does not provide them: all credentials of the session revoked, report to the list operator |
| Keep no recordings or first-pass files; transfer encrypted | §7.4, requirements B.10 (B28) | auditor | suspension |
| Status index random, one list for everyone, decoys in two directions | §5.3 (B8, B29) | auditor (spot check in the register) | suspension |
| On withdrawal, revoke all credentials of the person, derived ones included; offer spreading | §5.3 items 4 and 7, §9.4 | auditor, complaint by the person | suspension |
| No keys per person or per producer | §5.4 item 3 | auditor | suspension |
| Register secured, access restricted | requirements C | auditor, privacy supervisory authority | suspension; GDPR enforcement |
| Payment per check, not per approval | requirements A.2 | certification body | not certified |
| Report incidents (leaked register, stolen key) | requirements G.3 | verifier | suspension; key marked as stolen |
| Sanctions | requirements H (B5) | list operator | `suspended` or `distrusted` |

**Why this works:** the list is what layer A uses. A sanction on the list therefore takes effect directly in every validator.

**Precondition:** someone must operate the list and organise the certification. The spec designates nobody (§12, item 6). As long as that does not happen, this layer exists only on paper.

---

## D. Trust: nobody can check it

| Rule | Spec | Who should do it | Why it cannot be checked | What the spec does |
|---|---|---|---|---|
| The producer's certificate names no depicted person | §7.3 (B23) | producer | outside the hard binding; can change after the check | residual risk in §10; shared signing service recommended |
| Add no ingredient thumbnail after the check | §7.3 (B26) | producer | same | validators SHOULD report it |
| No `cawg.identity` that names a depicted person | §7.3 | producer | a validator does not know who is depicted | none |
| Fetch status lists and the `uri` in `cawg.consent` on a schedule, not per asset | §8, §9.1 | validators, readers of `cawg.consent` | happens at the validator itself | rule in §8 and §9.1; readers who do not know the spec do not know it |
| Send few soft binding values per asset to the repository | §9.3 | validators | same | SHOULD |
| Repository not operated by the verifier | §9.3 | repository | organisational | SHALL, without a check |
| No longer show the thumbnail of a revoked manifest | §9.3 (B28) | repository, platform | happens at their own end | SHOULD |
| Have a match through a soft binding assessed by a person, not removed automatically | §9.3 | platform | same | SHOULD |
| No identifying or stable value (such as an uploader account) in an update manifest | §7.3 (B31) | platform | happens after the check, at the platform itself | SHOULD; named in §10 |
| Producers ask for the same values for all their assets | §5.2 | producer | behaviour | SHOULD |

**Consequence:** whoever breaks these rules harms mainly the privacy of the depicted person, not the validity. That is also why the design keeps the credential itself as empty as possible: what is not in it cannot leak when someone does not keep to these rules.

---

## What is missing

1. **An operator of the list** and a certification scheme (layer C). Organisational, not technical. The most important open question.
2. ~~**A public conformance test.**~~ Made in `conformance/` (B30): 91 vectors for validators, 13 real files, 27 cases for the verifier's gate. What is still missing is someone who keeps track of the results: as long as the list operator does not exist, nobody tests whether a validator passes the test.
3. **A reporting point.** Layer D and the right of validators to report (§7.3, thumbnails) make sense only if there is a place to report to. The obvious place is the list operator.
4. **Guarantees at platforms.** Nobody forces platforms to use the spec or to follow layer D. That depends on legislation and on the requirements of their payment partners, not on the spec.
