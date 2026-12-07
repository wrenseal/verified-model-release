# Handhaving: wie controleert welke regel

**Stand:** spec v0.38, 3 december 2026. Werkdocument, informatief.

De spec dwingt zelf niets af. Dit overzicht laat per regel zien wie hem controleert, en wat er gebeurt als iemand hem breekt. Er zijn vier lagen, van hard naar zacht:

| Laag | Wie | Hoe hard |
|---|---|---|
| **A. Automatisch** | elke validator, bij elk bestand | breken = geen geldig resultaat; niemand hoeft op te letten |
| **B. Poort** | de controleur, vóór hij tekent | breken = geen credential; achteraf veranderen breekt de vingerafdruk |
| **C. Toezicht** | certificatie-instelling, auditor, lijstbeheerder | breken = schorsing of verwijdering van de lijst; werkt alleen als iemand de lijst beheert |
| **D. Vertrouwen** | niemand kan het controleren | breken schaadt vooral de privacy van de afgebeelde persoon; niemand merkt het |

De kolom *Prototype* zegt of `prototype/tests/run.php` (deel 1) of `prototype/tests/c2pa.php` (deel 2) de regel test. Laag A en de controles van laag B op het bestand staan ook in de conformiteitstest (`conformance/`, besluit B30).

---

## A. Automatisch: elke validator

| Regel | Spec | Als gebroken | Prototype |
|---|---|---|---|
| Het credential is ondertekend en niet gewijzigd | §5.4, §9.1 stap 2 | `signature_mismatch` | deel 1, 2 |
| De sleutel staat voor die controleur op de lijst, niet alleen in het DID-document | §9.1 stap 2 (B25) | `untrusted_issuer` | deel 1 |
| Een gestolen sleutel telt alleen met een tijdstempel van vóór de diefstal | §9.1 (B17, B25) | `untrusted_issuer` | deel 1 |
| De controleur staat op de lijst, is niet geschorst of verwijderd, en is gecertificeerd voor de genoemde niveaus | §9.1 stap 3 (B5, B10) | `untrusted_issuer` | deel 1 |
| Het credential hoort bij dit bestand (`c2paAsset` = vingerafdruk van de pixels) | §7.1, §9.1 stap 4 | `binding_mismatch` | deel 1, 2 |
| Geen uitzonderingen in de vingerafdruk buiten het manifest | §7.2 stap 2, §9.1 stap 4 | `binding_mismatch` | deel 2 |
| Binnen de geldigheidsduur | §9.1 stap 5 | `expired` | deel 1 |
| Niet ingetrokken; statuslijst vers en van dezelfde controleur | §9.1 stap 6 | `revoked` of `status_unavailable` | deel 1 |
| Het credential volgt het schema: geen extra velden, datums op dag, alleen bekende waarden | §5.1, §5.2, §9.1 stap 1 | `credential.malformed` | deel 1, schemacontrole |
| Geen vrije ruimte: alleen vaste velden in de beschermde header, lege onbeschermde header, opvulling alleen nullen | §5.4 punt 5, §7.1 | `credential.malformed` | deel 1, 2 |
| Precies één credential per bestand | §9.2 (B18) | `multiple_credentials` | deel 1 |
| Alle afgebeelde personen gedekt (`depictedPersons` = `depictedPersonsTotal`) | §9.2 | `count_mismatch` | deel 1 |
| Volledig gegenereerd beeld krijgt nooit een geldig resultaat | §9.2 | niet geldig | deel 1 |
| De verwijzing in `cawg.consent` klopt (relatieve URI, bestaand label, `uri` = statuslijst, elk één keer) | §8 stap 3 (B21) | `consent_reference_mismatch` | deel 1, 2 |
| Een teruggevonden manifest (soft binding) geeft nooit "geldig" | §9.3 | hoogstens `recovered_unbound` of `revoked` | deel 1, 2 |
| Een afgeleid bestand is alleen geldig met een eigen credential | §9.4 (B7) | hoogstens `derived_unbound` | deel 1, 2 |
| PLUS *Model Release Status* beslist niets | §8.1 | wordt genegeerd | deel 2 |

**Waarom dit werkt:** een validator heeft niemand nodig om te vertrouwen behalve de lijst. Een vervalst, verplaatst of ingetrokken credential valt er vanzelf uit.

---

## B. Poort: de controleur, vóór hij tekent

| Regel | Spec | Als gebroken | Prototype |
|---|---|---|---|
| Iedere gedekte persoon was op de opnamedatum minstens 18 | §5.2 (B16) | geen credential | deel 1 |
| Toestemming voor afbeelding, en voor de genoemde reikwijdte | §5.2, §6.1 | geen credential | deel 1 |
| Vroegste opnamedatum vastgesteld; bestand gemaakt uit opnames van die sessie | §5.2, §7.4 (B16) | geen credential | niet getest (procedure) |
| Het voorbereide bestand klopt met de `signer_payload` | §7.2 stap 2 | geen credential | deel 2 |
| Geen identificerende metadata buiten het manifest (toegestane lijst; video: tijden nul, alleen beeld en geluid) | §7.3 (B23, B24, B27) | geen credential | deel 2 |
| Geen naam van een afgebeelde persoon in copyright-, software- of handlervelden | §7.3 | geen credential | deel 2 |
| Geen miniaturen van ingrediënten, geen miniatuur in een ingrediëntmanifest | §7.3 (B26) | geen credential | deel 2 |
| Afgeleid bestand: toestemming voor `derivative_works`, reikwijdte niet ruimer dan voor de bron | §9.4 (B29) | geen credential | deel 1 |
| Laagste waarden die de producent vraagt, niet de hoogste die kunnen | §5.2 | (SHOULD) | niet getest |

**Waarom dit werkt:** de vingerafdruk ligt vast op het moment dat de controleur tekent. Wie daarna metadata terugzet of het beeld verandert, breekt het credential (laag A).

**Wat dit niet dekt:** het manifest zelf valt buiten de vingerafdruk. Wat de producent na de controle aan het manifest toevoegt, ziet de controleur niet (zie laag D).

---

## C. Toezicht: wie controleert de controleur

| Regel | Waar | Wie | Als gebroken |
|---|---|---|---|
| Certificatie volgens ISO/IEC 17065 | eisen G.1 (B10) | certificatie-instelling | niet op de lijst |
| Jaarlijkse audit en steekproeven: bewijs tonen voor een willekeurig credential | eisen G.2 | auditor | schorsing |
| Ruwe opnames opvragen bij de producent | §7.4, eisen B.9 | controleur, auditor | producent levert niet: alle credentials van de sessie ingetrokken, melding aan lijstbeheerder |
| Geen opnames of voorbereide bestanden bewaren; versleuteld overdragen | §7.4, eisen B.10 (B28) | auditor | schorsing |
| Statusindex willekeurig, één lijst voor iedereen, lokmiddelen in twee richtingen | §5.3 (B8, B29) | auditor (steekproef in het register) | schorsing |
| Bij intrekking alle credentials van de persoon intrekken, ook afgeleide; spreiding aanbieden | §5.3 punten 4 en 7, §9.4 | auditor, klacht van de persoon | schorsing |
| Geen sleutels per persoon of producent | §5.4 punt 3 | auditor | schorsing |
| Register beveiligd, inzage beperkt | eisen C | auditor, toezichthouder privacy | schorsing; AVG-handhaving |
| Betaling per controle, niet per goedkeuring | eisen A.2 | certificatie-instelling | niet gecertificeerd |
| Incidenten melden (gelekt register, gestolen sleutel) | eisen G.3 | controleur | schorsing; sleutel als gestolen gemarkeerd |
| Sancties | eisen H (B5) | lijstbeheerder | `suspended` of `distrusted` |

**Waarom dit werkt:** de lijst is wat laag A gebruikt. Een sanctie op de lijst werkt dus direct door in elke validator.

**Voorwaarde:** iemand moet de lijst beheren en de certificatie organiseren. De spec wijst niemand aan (§12, punt 6). Zolang dat niet gebeurt, bestaat deze laag alleen op papier.

---

## D. Vertrouwen: niemand kan het controleren

| Regel | Spec | Wie zou het moeten doen | Waarom niet te controleren | Wat de spec doet |
|---|---|---|---|---|
| Het certificaat van de producent noemt geen afgebeelde persoon | §7.3 (B23) | producent | valt buiten de vingerafdruk; kan na de controle veranderen | restrisico in §10; gedeelde ondertekendienst aanbevolen |
| Geen miniatuur van een ingrediënt na de controle toevoegen | §7.3 (B26) | producent | idem | validators SHOULD het melden |
| Geen `cawg.identity` die een afgebeelde persoon noemt | §7.3 | producent | een validator weet niet wie er afgebeeld is | geen |
| Statuslijsten en de `uri` in `cawg.consent` op schema ophalen, niet per bestand | §8, §9.1 | validators, lezers van `cawg.consent` | gebeurt bij de validator zelf | regel in §8 en §9.1; lezers die de spec niet kennen, weten het niet |
| Weinig soft-bindingwaarden per bestand naar de repository sturen | §9.3 | validators | idem | SHOULD |
| Repository niet beheerd door de controleur | §9.3 | repository | organisatorisch | SHALL, zonder controle |
| Miniatuur van een ingetrokken manifest niet meer tonen | §9.3 (B28) | repository, platform | gebeurt bij hen zelf | SHOULD |
| Een match via een soft binding laten beoordelen door een persoon, niet automatisch verwijderen | §9.3 | platform | idem | SHOULD |
| Geen identificerende of vaste waarde (zoals een uploaderaccount) in een update-manifest | §7.3 (B31) | platform | gebeurt na de controle, bij het platform zelf | SHOULD; genoemd in §10 |
| Producenten vragen voor al hun bestanden dezelfde waarden | §5.2 | producent | gedrag | SHOULD |

**Gevolg:** wie deze regels breekt, schaadt vooral de privacy van de afgebeelde persoon, niet de geldigheid. Dat is ook de reden waarom het ontwerp het credential zelf zo leeg mogelijk houdt: wat er niet in staat, kan ook niet lekken als iemand zich hier niet aan houdt.

---

## Wat ontbreekt

1. **Een beheerder van de lijst** en een certificatieschema (laag C). Organisatorisch, niet technisch. De belangrijkste open vraag.
2. ~~**Een openbare conformiteitstest.**~~ Gemaakt in `conformance/` (B30): 91 vectoren voor validators, 13 echte bestanden, 27 gevallen voor de poort van de controleur. Wat nog ontbreekt, is iemand die de uitslag bijhoudt: zolang de lijstbeheerder niet bestaat, toetst niemand of een validator de test haalt.
3. **Een meldpunt.** Laag D en het meldrecht van validators (§7.3, miniaturen) hebben pas zin als er een plek is om te melden. De voor de hand liggende plek is de lijstbeheerder.
4. **Garanties bij platforms.** Niemand dwingt platforms de spec te gebruiken of laag D te volgen. Dat hangt af van wetgeving en van de eisen van hun betaalpartners, niet van de spec.
