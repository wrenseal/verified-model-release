<p align="center"><img src="assets/wrenseal.svg" alt="Wrenseal logo: a line drawing of a wren whose tail and back form a check mark" width="128"></p>

# Wrenseal: verified model release

[![DOI](https://zenodo.org/badge/DOI/10.5281/zenodo.25239106.svg)](https://doi.org/10.5281/zenodo.25239106)

A verified model release is a C2PA assertion in which an independent verifier states, in a signed and revocable credential, that it checked the age and consent of the persons depicted in one asset. It does this without identifying them, and without making their assets linkable to each other.

**Status:** candidate v0.9. Not for production use while the namespace is a placeholder (Appendix D of the specification). From this version on, the content changes only for a reason from outside: a finding of an implementer, a list operator or a verifier, a change in C2PA or CAWG, or an error. Trial implementations are welcome.

## Contents

| Folder | Content |
|---|---|
| [`spec/`](spec/README.md) | The specification, JSON Schema, CDDL, JSON-LD context and examples |
| [`conformance/`](conformance/README.md) | Validator vectors with exact expected results, real asset cases, and first-pass files a verifier must refuse |

All test material is generated: neutral test images and videos, test keys and `did:web` test identities.

## Related discussion

- CAWG consent assertion, issue #7: <https://github.com/decentralized-identity/cawg-consent-assertion/issues/7>
- CAWG consent assertion, issue #8 (consent in an ingredient manifest): <https://github.com/decentralized-identity/cawg-consent-assertion/issues/8>
- CAWG consent assertion, issue #11 (verifiable credentials for consent): <https://github.com/decentralized-identity/cawg-consent-assertion/issues/11>

## License

- The text of the specification (`spec/verified-model-release.md`, `spec/README.md`) and this README are licensed under the [Creative Commons Attribution 4.0 International License](https://creativecommons.org/licenses/by/4.0/) (CC BY 4.0); see [`LICENSE-SPEC`](LICENSE-SPEC).
- Everything else, including the schemas, the JSON-LD context, the examples, the conformance set and the logo in `assets/`, is licensed under the [Apache License, Version 2.0](https://www.apache.org/licenses/LICENSE-2.0); see [`LICENSE`](LICENSE). Schemas, examples and vectors can therefore be copied into implementations without the attribution terms of CC BY.

Copyright 2026 The Wrenseal contributors.

## Citing

Cite a released version, not the repository. The releases are archived on Zenodo: [doi:10.5281/zenodo.25239106](https://doi.org/10.5281/zenodo.25239106) always resolves to the latest version; version 0.9.2 is [doi:10.5281/zenodo.25239107](https://doi.org/10.5281/zenodo.25239107). See also [`CITATION.cff`](CITATION.cff). Earlier working drafts, with a prototype and supporting notes, remain in the history of this repository; they are superseded by this version.
