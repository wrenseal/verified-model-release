# Calculating unlinkability

*4 December 2026. The numbers come from `spec/unlinkability.py` (fixed seeds, reproducible). The assumptions are illustrative, not measured; they are stated with each part.*

Goal: turn the claims in spec §5 and §10 ("not linkable") into numbers, and see where they do not hold.

## A. Stable values in a credential

**Number of combinations.** `minimumAge` (2) × `consentScope` (32 sets, `depiction` always) × `identityAssurance` (2) × `subjectBinding` (2) = **256**. With `validUntil` added (absent, or any date at midnight) that is **934,656** over ten years.

**What counts.** A person becomes recognisable when their assets make up a large share of all credentials from that verifier with the same stable values. Assumption: 50 assets per year with one verifier.

| How common the values are (p) | 10 per day | 100 per day | 1,000 per day |
|---|---|---|---|
| 0.6 (the default values) | 2% | 0% | 0% |
| 0.05 (a common variant) | 22% | 3% | 0% |
| 0.005 (a rare set of consents) | 73% | 22% | 3% |
| 1/3650 (one `validUntil` date in ten years) | **98%** | **83%** | 33% |

**Finding 1: `validUntil` links.** §5.1 requires that `validUntil` is not later than the earliest end of the consent of the persons. If someone gave consent until a date of their own, that same date is in all of their assets. With a small or medium-sized verifier those assets can be recognised by it. §10 does not name `validUntil` among the values that stay the same for a person; that is a gap in the privacy analysis.

**Proposal 1 (spec §5.1).** `validUntil` only on a coarse boundary: the first day of a calendar quarter, rounded down, so that it never falls later than the end of the consent. That is about 40 values in ten years instead of 3,650, shared by everyone whose consent ends in the same quarter. Further, name `validUntil` in §10 among the values that stay the same for a person, and add to §5.2 that producers preferably omit `validUntil` or choose the same one for all their assets.

**Finding 2: rare consents.** An unusual set of `consentScope` (p = 0.005) makes 73% of the group a single person at a verifier with 10 credentials per day. §5.2 already asks producers for one fixed set; that is necessary, and the numbers show why. No change, but a sentence in §10 with the order of magnitude.

## B. Decoys: what the number of changes reveals

An observer compares two consecutive status lists and counts the changed bits *T*. Real revocations *R* (Poisson with mean λ), decoys *D*. 200,000 simulated publications per rule.

| Rule | λ | Information about R in T (bits) | Observer certain: no revocation | Observer certain: a revocation |
|---|---|---|---|---|
| D uniform 1..16 (prototype) | 0.2 | 0.052 | 5.2% | 1.3% |
| Draw T first (8..40), D = T − R | 0.2 | 0.000 | 0% | 0% |
| D uniform 1..16 (prototype) | 2 | 0.223 | 0.9% | 12.7% |
| Draw T first (8..40), D = T − R | 2 | 0.001 | 0% | 0% |
| D uniform 1..16 (prototype) | 10 | 0.511 | 0% | 78% |
| Draw T first (8..40), D = T − R | 10 | 0.275 | 0% | 86% |

**Finding 3: the rule in the prototype leaks.** A fixed number of decoys *on top of* the real revocations makes the total grow with *R*. One changed bit means "no revocation"; more than 16 means "certainly a revocation". §5.3 item 5 requires precisely that the number of changes does *not* reveal this, and Bitstring Status List §6.5 warns about it.

**Proposal 2 (spec §5.3 item 5, and the prototype).** First draw the total number of changes *T* from a fixed distribution, independent of the revocations, and then make up the rest with decoys (*D* = *T* − *R*). The lower bound of that distribution must be above the usual number of revocations per publication; otherwise only an exceptionally large batch leaks (λ = 10 in the table). A text proposal:

> At each publication the verifier SHOULD first draw the total number of changed indexes from a fixed distribution that does not depend on the revocations pending, and then make up the difference with decoys. The lower bound of that distribution SHOULD exceed the number of revocations usually published at once.

## C. Someone with several assets of the same person

A holder follows *M* assets from one verifier, of which *k* are of one person. The person withdraws; their *k* bits flip, in one publication or spread over *w* weeks. Assumption: every other asset is revoked with probability 0.002 per week (about 10% per year).

| M | k | 1 week | 4 weeks | 12 weeks |
|---|---|---|---|---|
| 100 | 5 | 96% of the flipped bits are the person's | 87% | 69% |
| 1,000 | 5 | 72% | 39% | 17% |
| 1,000 | 20 | 91% | 72% | 46% |
| 10,000 | 20 | 50% | 20% | 8% |

**Finding 4: spreading helps less than §5.3 item 7 suggests.** Whoever follows a few hundred assets sees mainly that person's bits flip, even with spreading over four weeks. Decoys do not help here, because they only touch unused entries. §10 already says this in words ("harder but not impossible"); the numbers make it concrete. This is the limit of Bitstring Status List: only cryptographic revocation (§12, open issue 3) solves it.

**Proposal 3 (spec §10).** Under "Withdrawing everything at once", state the order of magnitude: whoever follows a hundred assets from a verifier largely recognises a withdrawal of five of them, even with spreading over four weeks. And in §5.3 item 7, explain this honestly to the person: spreading helps against a casual observer, not against someone who deliberately follows many assets.

## What is not covered

- Recognition of a person from the image itself (§10, "Not addressed").
- The day of issue (`validFrom`): shared by all credentials of a verifier on that day; assets from one recording session can be linked through their content anyway.
- Fingerprints of tooling (padding, order of assertions): they link to a producer, not to a person, except when the producer is depicted themselves (§10).
- The URL of the status list: it divides credentials by period of issue (a list fills up), but is coarser than the day of issue that is already in them.

## Status

- **Proposals 1 and 2: implemented** in spec v0.43 (decision B34). `validUntil` only on the start of a quarter (schema, validator, two new vectors); decoys according to "draw the total first" (§5.3 items 5 and 6, `Issuer::publishStatusList`, with a test over 80 publications). In the table of part B the old rule of the prototype appears as "uniform 1..16 (prototype before v0.43)".
- **Proposal 3: implemented** in spec v0.44 (decision B35). §5.3 item 7 now requires the verifier to also explain the limit of spreading; §10 names the numbers from part C.
