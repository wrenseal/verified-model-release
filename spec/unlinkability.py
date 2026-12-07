"""Numbers behind the unlinkability claims of the spec (sections 5, 10). Reproducible: fixed seeds, no network.

A. Values in a credential that stay the same for a person: how many combinations exist, and how much
   of a combination's population one person makes up at a verifier, depending on how common it is.
B. Decoys (section 5.3 item 5): what an observer who compares successive status lists learns about the
   number of real revocations, for the prototype's rule (uniform 1..16 decoys) and for an alternative
   (draw the total number of changes first, then fill up with decoys).
C. Someone who holds several of one person's assets (section 5.3 item 7): how clearly a withdrawal shows,
   with and without spreading over several publications.

The assumptions are stated where they are used. They are illustrative, not measured.

Run: .venv/bin/python -I spec/unlinkability.py
"""

import math
import random
from collections import Counter

SCOPES_OPTIONAL = ["public_distribution", "download", "commercial_use", "derivative_works", "ai_training"]


def section(title: str) -> None:
    print(f"\n## {title}\n")


# --- A. Values that stay the same for a person -------------------------------------------------------

def part_a() -> None:
    section("A. Stable values in a credential")
    scope_sets = 2 ** len(SCOPES_OPTIONAL)  # depiction is always present
    base = 2 * scope_sets * 2 * 2  # minimumAge x consentScope x identityAssurance x subjectBinding
    print(f"minimumAge 2 x consentScope {scope_sets} x identityAssurance 2 x subjectBinding 2 = {base} combinations")
    print(f"validUntil: absent, or any midnight date. Over ten years: {base} x {365 * 10 + 1} = {base * (365 * 10 + 1):,} combinations\n")

    # A person's assets at one verifier form a class with everyone else's assets that carry the same stable values.
    # Share of that class that is this person's: own / (own + others). Close to 1 means the values link the assets.
    print("Share of a value class that is one person's own assets, over one year at one verifier.")
    print("Assumption: the person has 50 assets a year with this verifier; the verifier issues V credentials a day;")
    print("a fraction p of all credentials carries the same stable values.\n")
    print("| p (how common the values are) | V = 10/day | V = 100/day | V = 1,000/day |")
    print("|---|---|---|---|")
    own = 50
    for p, label in [(0.6, "0.6 (the defaults)"), (0.05, "0.05 (a common variant)"), (0.005, "0.005 (a rare scope set)"),
                     (1 / 3650, "1/3650 (one validUntil date in ten years)")]:
        cells = []
        for v in (10, 100, 1000):
            others = v * 365 * p
            cells.append(f"{own / (own + others):.0%}")
        print(f"| {label} | " + " | ".join(cells) + " |")
    print("\nReading: with the defaults, one person's assets are a small part of a large class. A rare scope set or a")
    print("personal validUntil date makes the class mostly that person's: the values link the assets.")


# --- B. Decoys and the number of real revocations ---------------------------------------------------

def poisson(lam: float, rng: random.Random) -> int:
    # Knuth; fine for small lambda
    l, k, p = math.exp(-lam), 0, 1.0
    while True:
        p *= rng.random()
        if p <= l:
            return k
        k += 1


def mutual_information(pairs: list[tuple[int, int]]) -> float:
    n = len(pairs)
    joint = Counter(pairs)
    pr = Counter(r for r, _ in pairs)
    pt = Counter(t for _, t in pairs)
    return sum(c / n * math.log2((c / n) / ((pr[r] / n) * (pt[t] / n))) for (r, t), c in joint.items())


def part_b() -> None:
    section("B. Decoys: what the number of changes per publication reveals")
    print("An observer compares two successive status lists and counts changed bits T. R real revocations, D decoys.")
    print("Assumption: R per publication is Poisson with mean lambda. 200,000 simulated publications per row.\n")
    print("| Rule | lambda | I(R;T) bits | P(observer is sure R = 0) | P(observer is sure R >= 1) |")
    print("|---|---|---|---|---|")
    rng = random.Random(20261204)
    for lam in (0.2, 2.0, 10.0):
        for rule in ("uniform 1..16 (prototype before v0.43)", "total first: T uniform 8..40, D = T - R"):
            pairs = []
            for _ in range(200_000):
                r = poisson(lam, rng)
                if rule.startswith("uniform"):
                    t = r + rng.randint(1, 16)
                else:
                    t = max(rng.randint(8, 40), r + 1)  # if R exceeds the draw, at least one decoy still flips
                pairs.append((r, t))
            # The observer is sure of R = 0 when every R that produces this T is 0; likewise for R >= 1.
            by_t: dict[int, set[int]] = {}
            for r, t in pairs:
                by_t.setdefault(t, set()).add(r)
            sure0 = sum(1 for r, t in pairs if by_t[t] == {0}) / len(pairs)
            sure1 = sum(1 for r, t in pairs if 0 not in by_t[t]) / len(pairs)
            print(f"| {rule} | {lam} | {mutual_information(pairs):.3f} | {sure0:.1%} | {sure1:.1%} |")
    print("\nReading: with a fixed range of decoys added to R, T grows with R, so T reveals R: a large T means")
    print("revocations, T = 1 means none. Drawing T first and filling up with decoys keeps T independent of R")
    print("as long as R stays below the lower bound of the range; only larger batches show.")


# --- C. Someone who holds several of one person's assets ---------------------------------------------

def part_c() -> None:
    section("C. Holding several of one person's assets")
    print("A holder watches M assets of one verifier, k of which show one person. The person withdraws; their k")
    print("bits flip, all in one publication, or spread at random over w weekly publications.")
    print("Assumption: any other credential is revoked with probability r = 0.002 per week (about 10% a year).\n")
    print("Expected unrelated flips the holder sees in the same window, and the share of flips that are the person's:\n")
    print("| M held | k of the person | w = 1 week | w = 4 weeks | w = 12 weeks |")
    print("|---|---|---|---|---|")
    r = 0.002
    for m, k in [(100, 5), (1000, 5), (1000, 20), (10000, 20)]:
        cells = []
        for w in (1, 4, 12):
            unrelated = (m - k) * r * w
            cells.append(f"{unrelated:.1f} unrelated, {k / (k + unrelated):.0%} the person's")
        print(f"| {m:,} | {k} | " + " | ".join(cells) + " |")
    print("\nReading: a holder of 100 assets still sees mostly the person's bits flip when the revocations are spread")
    print("over four weeks (87%). Spreading helps a holder of thousands, or when the person has few assets among")
    print("them. Decoys do not help here: they touch only unused indexes, never the indexes of assets someone holds.")


if __name__ == "__main__":
    print("# Unlinkability: numbers")
    part_a()
    part_b()
    part_c()
