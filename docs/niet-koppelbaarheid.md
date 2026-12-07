# Rekenen aan niet-koppelbaarheid

*4 december 2026. De getallen komen uit `spec/unlinkability.py` (vaste seeds, herhaalbaar). De aannames zijn illustratief, niet gemeten; ze staan bij elk deel.*

Doel: de beweringen in spec §5 en §10 ("niet koppelbaar") omzetten in getallen, en zien waar ze niet houden.

## A. Vaste waarden in een verklaring

**Aantal combinaties.** `minimumAge` (2) × `consentScope` (32 sets, `depiction` altijd) × `identityAssurance` (2) × `subjectBinding` (2) = **256**. Met `validUntil` erbij (afwezig, of elke datum om middernacht) zijn dat er over tien jaar **934.656**.

**Wat telt.** Een persoon wordt herkenbaar als zijn bestanden een groot deel uitmaken van alle verklaringen bij die controleur met dezelfde vaste waarden. Aanname: 50 bestanden per jaar bij één controleur.

| Hoe gewoon de waarden zijn (p) | 10 per dag | 100 per dag | 1.000 per dag |
|---|---|---|---|
| 0,6 (de standaardwaarden) | 2% | 0% | 0% |
| 0,05 (een gangbare variant) | 22% | 3% | 0% |
| 0,005 (een zeldzame set toestemmingen) | 73% | 22% | 3% |
| 1/3650 (één `validUntil`-datum in tien jaar) | **98%** | **83%** | 33% |

**Bevinding 1: `validUntil` koppelt.** §5.1 eist dat `validUntil` niet later ligt dan het vroegste einde van de toestemming van de personen. Heeft iemand toestemming gegeven tot een eigen datum, dan staat diezelfde datum in al zijn bestanden. Bij een kleine of middelgrote controleur zijn die bestanden daaraan te herkennen. §10 noemt `validUntil` niet bij de waarden die gelijk blijven voor een persoon; dat is een gat in de privacy-analyse.

**Voorstel 1 (spec §5.1).** `validUntil` alleen op een grove grens: de eerste dag van een kalenderkwartaal, naar beneden afgerond, zodat het nooit later valt dan het einde van de toestemming. Dat zijn ongeveer 40 waarden in tien jaar in plaats van 3.650, gedeeld door iedereen wiens toestemming in hetzelfde kwartaal eindigt. Verder in §10 `validUntil` noemen bij de waarden die gelijk blijven voor een persoon, en in §5.2 toevoegen dat producenten `validUntil` bij voorkeur weglaten of voor al hun bestanden hetzelfde kiezen.

**Bevinding 2: zeldzame toestemmingen.** Een ongewone set `consentScope` (p = 0,005) maakt bij een controleur met 10 verklaringen per dag 73% van de groep tot één persoon. §5.2 vraagt producenten al om één vaste set; dat is nodig, en de getallen laten zien waarom. Geen wijziging, wel een zin in §10 met de orde van grootte.

## B. Lokposities: wat het aantal wijzigingen verraadt

Een waarnemer vergelijkt twee opeenvolgende statuslijsten en telt de gewijzigde bits *T*. Echte intrekkingen *R* (Poisson met gemiddelde λ), lokposities *D*. 200.000 gesimuleerde publicaties per regel.

| Regel | λ | Informatie over R in T (bits) | Waarnemer zeker: geen intrekking | Waarnemer zeker: wel intrekking |
|---|---|---|---|---|
| D uniform 1..16 (prototype) | 0,2 | 0,052 | 5,2% | 1,3% |
| T eerst trekken (8..40), D = T − R | 0,2 | 0,000 | 0% | 0% |
| D uniform 1..16 (prototype) | 2 | 0,223 | 0,9% | 12,7% |
| T eerst trekken (8..40), D = T − R | 2 | 0,001 | 0% | 0% |
| D uniform 1..16 (prototype) | 10 | 0,511 | 0% | 78% |
| T eerst trekken (8..40), D = T − R | 10 | 0,275 | 0% | 86% |

**Bevinding 3: de regel in het prototype lekt.** Een vast aantal lokposities *bovenop* de echte intrekkingen laat het totaal meegroeien met *R*. Eén gewijzigde bit betekent "geen intrekking"; meer dan 16 betekent "zeker een intrekking". §5.3 punt 5 eist precies dat het aantal wijzigingen dat níet verraadt, en Bitstring Status List §6.5 waarschuwt ervoor.

**Voorstel 2 (spec §5.3 punt 5, en het prototype).** Eerst het totale aantal wijzigingen *T* trekken uit een vaste verdeling, onafhankelijk van de intrekkingen, en daarna aanvullen met lokposities (*D* = *T* − *R*). De ondergrens van die verdeling moet boven het gebruikelijke aantal intrekkingen per publicatie liggen; anders lekt alleen een uitzonderlijk grote partij (λ = 10 in de tabel). Een tekstvoorstel:

> At each publication the verifier SHOULD first draw the total number of changed indexes from a fixed distribution that does not depend on the revocations pending, and then make up the difference with decoys. The lower bound of that distribution SHOULD exceed the number of revocations usually published at once.

## C. Iemand met meerdere bestanden van dezelfde persoon

Een houder volgt *M* bestanden van één controleur, waarvan *k* van één persoon. De persoon trekt in; diens *k* bits klappen om, in één publicatie of verspreid over *w* weken. Aanname: elk ander bestand wordt met kans 0,002 per week ingetrokken (ongeveer 10% per jaar).

| M | k | 1 week | 4 weken | 12 weken |
|---|---|---|---|---|
| 100 | 5 | 96% van de omgeklapte bits is van de persoon | 87% | 69% |
| 1.000 | 5 | 72% | 39% | 17% |
| 1.000 | 20 | 91% | 72% | 46% |
| 10.000 | 20 | 50% | 20% | 8% |

**Bevinding 4: spreiden helpt minder dan §5.3 punt 7 suggereert.** Wie een paar honderd bestanden volgt, ziet ook bij spreiden over vier weken vooral de bits van die persoon omklappen. Lokposities helpen hier niet, want ze raken alleen ongebruikte posities. §10 zegt dit al in woorden ("harder but not impossible"); de getallen maken het concreet. Dit is de grens van Bitstring Status List: alleen cryptografische intrekking (§12, open punt 3) lost het op.

**Voorstel 3 (spec §10).** Bij "Withdrawing everything at once" de orde van grootte noemen: wie honderd bestanden van een controleur volgt, herkent een intrekking van vijf ervan ook bij spreiden over vier weken grotendeels. En in §5.3 punt 7 de persoon dit eerlijk uitleggen: spreiden helpt tegen een toevallige waarnemer, niet tegen iemand die gericht veel bestanden volgt.

## Wat er niet in zit

- Herkenning van een persoon aan het beeld zelf (§10, "Not addressed").
- De uitgiftedag (`validFrom`): gedeeld door alle verklaringen van een controleur op die dag; bestanden van één opnamesessie zijn toch al via de inhoud te koppelen.
- Vingerafdrukken van gereedschap (padding, volgorde van assertions): koppelen aan een producent, niet aan een persoon, behalve als de producent zelf in beeld is (§10).
- De URL van de statuslijst: die verdeelt verklaringen naar periode van uitgifte (een lijst raakt vol), maar is grover dan de uitgiftedag die er al in staat.

## Stand

- **Voorstel 1 en 2: doorgevoerd** in spec v0.43 (besluit B34). `validUntil` alleen op het begin van een kwartaal (schema, validator, twee nieuwe vectoren); lokposities volgens "eerst het totaal trekken" (§5.3 punten 5 en 6, `Issuer::publishStatusList`, met een test over 80 publicaties). In de tabel van deel B staat de oude regel van het prototype als "uniform 1..16 (prototype before v0.43)".
- **Voorstel 3: doorgevoerd** in spec v0.44 (besluit B35). §5.3 punt 7 eist nu dat de controleur ook de grens van spreiden uitlegt; §10 noemt de getallen uit deel C.
