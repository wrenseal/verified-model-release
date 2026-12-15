# Release notes

## v0.9 (candidate)

The first candidate of the Verified Model Release specification.

**What it is.** A C2PA assertion that carries a credential signed by an independent verifier. The credential states that the verifier checked the age, identity and consent of the persons depicted in one asset, at stated levels, without naming them. It is revocable through a status list, and credentials for the same person are not linkable across assets.

**What is in this release.**
- The specification, with JSON Schema, CDDL, a JSON-LD context and examples (`spec/`).
- A conformance set: validator vectors with exact expected results, cases with real C2PA assets, and first-pass files a verifier must refuse (`conformance/`).

**How it was tested.** Readers without prior knowledge built validators from the text of an earlier draft alone, three times; the last one passed every vector of the set at that time on the first run. The text was then revised after several independent reviews, mainly the validation rules of §9, and the conformance set was extended to match. Each other role (producer, verifier, list operator and auditor) was also played from the text by such a reader.

**Status.** Not for production use while the namespace `org.example.vmr` is a placeholder (Appendix D). From this version on, the content changes only for a reason from outside: a finding of an implementer, a list operator or a verifier, a change in C2PA or CAWG, or an error. Changes are listed in Appendix F.4. Appendix E lists the open issues.

**Relation to CAWG.** Appendix A proposes a way to link a verified model release from the CAWG consent assertion. It is on hold until CAWG decides how consent is referenced for a person who holds no identity assertion.

Trial implementations, and findings from them, are welcome.
