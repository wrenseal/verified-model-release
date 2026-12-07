# Eisen voor controleurs en de vertrouwde lijst

*Concept, 26 november 2026. Hoort bij open punt 6 van de spec en dreigingen D11, D12, D14 en D16. Niets hiervan is technisch af te dwingen. Het werkt via toelating tot, toezicht op en verwijdering van de vertrouwde lijst.*

## 1. Waarom dit nodig is

Een stempel is zo betrouwbaar als de controleur die het afgeeft. Het ontwerp maakt fouten **toerekenbaar** (elk stempel is ondertekend door één controleur) en **herstelbaar** (intrekken). Maar het kan een controleur niet dwingen eerlijk of zorgvuldig te zijn. Dat moet de vertrouwde lijst doen: wie erop staat, wie eraf gaat, en wie dat controleert.

## 2. Wat een controleur is, en wat niet

**Wel:** een onafhankelijke partij die vaststelt dat elke gecontroleerde persoon in beeld echt is, volwassen was op de opnamedatum, en toestemming gaf voor de genoemde reikwijdte. Die partij geeft daarover een stempel af en houdt de statuslijst bij.

**Niet:**

- een beoordelaar van de inhoud, behalve leeftijd en toestemming;
- een beheerder van de manifest repository (B3);
- een partij die identiteitsgegevens in het bestand zet.

**Mogelijke soorten controleurs:**

| Soort | Sterk in | Zwak in |
|---|---|---|
| Bedrijf voor leeftijds- en identiteitsverificatie | documentcontrole, liveness, schaal | koppeling aan het beeld; meestal `asset_compared`, met een sessiecode vooraf (B16) |
| Onafhankelijke set-controleur | aanwezig bij de opname (`present_at_recording`) | schaal, kosten |
| Notaris of ander beroep met tuchtrecht | onafhankelijkheid, toezicht, bewaarplicht | techniek, schaal |

## 3. Eisen

### A. Onafhankelijkheid (D12)

1. Geen eigendom, zeggenschap of gedeeld bestuur met een producent waarvoor de controleur stempels afgeeft. Geen financiële afhankelijkheid van één producent, bijvoorbeeld niet meer dan een vast deel van de omzet.
2. **Betaling per controle, niet per goedkeuring.** Een weigering kost de producent evenveel als een stempel, zodat goedkeuren niet lonender is dan weigeren.
3. Nooit tegelijk claim signer van hetzelfde bestand.

### B. De controle zelf (D14)

1. **Identiteit** ten minste op het niveau dat het stempel noemt (`identityAssurance`). Bij `substantial` hoort controle van een officieel identiteitsbewijs én van het bezit ervan, zoals bij de Mastercard-eis voor content providers.
2. **Leeftijd op de opnamedatum**, niet op de controledatum. De vroegste opnamedatum moet bewezen zijn, niet alleen door de producent verklaard: de controleur was bij de opname, of de opnames tonen een wisselende sessiecode van de controleur (spec §5.2 en §7.4, B16). Materiaal van vóór de controle krijgt geen stempel.
3. **Toestemming schriftelijk**, per onderdeel van de reikwijdte. Met de persoon zelf vastgesteld, niet alleen via de producent. De controleur spreekt elke persoon minstens één keer zonder de producent erbij, en vertelt dan hoe intrekken werkt. Hij vertelt ook wat intrekken niet kan: kopieën die al verspreid zijn, blijven bestaan; en wie toestemming gaf voor `ai_training`, kan modellen die al getraind zijn niet laten terugdraaien (spec §6.1). Bij de route met sessiecodes vertelt hij ook wat het register dan bewaart: de hashes van de opnames, en wanneer elke opname gemaakt is, tot op een kwartier (N2). Dat staat ook in de schriftelijke toestemming.
4. **Koppeling aan het beeld** volgens het niveau dat het stempel noemt (`subjectBinding`). De controleur vergelijkt het **eindresultaat**, niet een eerdere versie.
5. **Weigeren** bij twijfel over leeftijd, identiteit of vrijwilligheid. Ook weigeren bij synthetisch veranderde personen (spec §5.2).
6. Elke controle wordt vastgelegd, ook de weigeringen.
7. **Ruwe opnames (B16, spec §7.4).** De controleur heeft de hashes van de ruwe opnames: zelf vastgelegd op de set, of uiterlijk 6 uur na de getoonde code van de producent ontvangen (7 dagen bij een camera die in hardware tekent). Per bestand controleert hij dat er geen sessiecode in beeld staat (spec §7.3), en verder de lijst van shots, foto's volledig, van video het fragment met code en personen, en een willekeurige keuze van minstens één op de vijf video-opnames volledig. De opnames zelf bewaart hij daarna niet; hashes, shotlijsten en code-intervallen gaan in het register.
8. **Sessiecodes** zijn willekeurig, minstens 64 bit, wisselen minstens elk kwartier, en zijn niet af te leiden uit iets wat de producent heeft. De controleur legt vast wanneer elke code geldig was.
9. **Bewaarplicht van de producent.** De controleur geeft alleen een stempel als de producent zich verplicht de ruwe opnames te bewaren zolang een stempel uit de sessie geldt, en ze op verzoek te tonen aan de controleur of de auditor. Ontbreekt een opname of klopt de hash niet, dan trekt de controleur alle stempels uit de sessie in en meldt dat aan de lijstbeheerder.
10. **Opnames en voorbereide bestanden (B28, spec §7.4).** Alleen versleuteld overdragen. Niet opslaan bij derden, behalve bij een verwerker onder dezelfde regels. Na de controle wissen, ook uit caches en back-ups, en nergens anders voor gebruiken. Hetzelfde geldt voor de auditor (G.2), na afloop van de audit van die sessie.

### C. Register en persoonsgegevens (D11)

1. Het register (stempel → personen → bewijs) is het enige punt waar bestanden aan personen te koppelen zijn. Er gelden strikte toegangsregels en logging. Documenten worden gescheiden opgeslagen van de koppeling stempel → persoon.
2. **Bijzondere persoonsgegevens.** Bij volwassenencontent is het register vrijwel zeker een gegeven over iemands seksleven in de zin van art. 9 AVG. Dat vraagt een geldige uitzonderingsgrond, een DPIA en extra beveiliging. Ook nationale regels voor identiteitsbewijzen gelden, in Nederland bijvoorbeeld voor het BSN.
3. Bewaartermijn: zo kort als de wet toelaat, maar lang genoeg om "supporting documents upon request" te kunnen leveren zolang het stempel geldig is. Zodra geen stempel uit een sessie meer geldig is, wist de controleur de hashes, shotlijsten en code-intervallen van die sessie (spec §7.4). Ze tonen tot op een kwartier wanneer de opnames gemaakt zijn, en zijn dan voor geen controle meer nodig.
4. Inzage alleen voor:
   - de persoon zelf;
   - een bevoegde instantie met wettelijke grondslag;
   - de auditor van de lijst, bij een steekproef.
   
   **Nooit voor platforms of producenten**, behalve voor wat de producent al weet.
5. **Logs van de dienst voor sessiecodes en hashes** (spec §7.4). Die dienst ziet wanneer en vanaf waar een producent codes ophaalt en hashes stuurt, en dus wanneer en waar opnames plaatsvinden. De controleur legt alleen vast wat in het register hoort (hashes, shotlijsten, code-intervallen). IP-adressen en apparaatgegevens bewaart hij hooguit zo lang als nodig is om misbruik van de dienst te weren, en ten hoogste 7 dagen. Locatiegegevens vraagt de dienst niet op.

### D. Intrekking

1. De persoon in beeld kan zelf intrekken, rechtstreeks bij de controleur, zonder tussenkomst of toestemming van de producent, en kosteloos.
   Het intrekken loopt nooit via een account, telefoonnummer of e-mailadres dat de producent beheert. De persoon kan zich altijd opnieuw identificeren, bijvoorbeeld met eID of een identiteitsbewijs, en daarmee intrekken, ook als hij of zij geen toegang meer heeft tot het oorspronkelijke account.
   **Even makkelijk als toestemming geven** ([art. 7(3) AVG](https://gdpr-info.eu/art-7-gdpr/): "as easy to withdraw as to give consent"). Kon de persoon online toestemming geven, dan kan hij ook online intrekken; er wordt geen zwaardere identiteitscontrole gevraagd dan bij het geven van toestemming nodig was. De controleur mag wel nagaan dat het verzoek van de persoon zelf komt.
2. **Maximale vertraging** tussen intrekking en publicatie, bijvoorbeeld 24 uur. Het bundelen van wijzigingen (spec §5.3, D5) mag de intrekking niet onredelijk ophouden. Alleen als de persoon er zelf voor kiest, spreidt de controleur de intrekkingen over enkele weken (spec §5.3 punt 7).
3. Bij een eigen fout trekt de controleur de stempels in en meldt dat aan de beheerder van de lijst.
4. **Een stempel is geen bewijs van vrijwilligheid.** De controleur zegt dat in zijn voorwaarden en in zijn communicatie met platforms. Hij kan dwang niet uitsluiten, alleen weigeren als hij twijfelt (B.5).
5. **Intrekken geldt per controleur.** Een intrekking werkt alleen voor de stempels van de controleur die haar ontvangt. Heeft een andere controleur dezelfde persoon gecontroleerd, bijvoorbeeld voor een compilatie (spec §9.4), dan blijft diens stempel geldig. De controleur zegt dat bij het geven van toestemming en bij het intrekken, en vraagt of de persoon ook door een andere controleur is gecontroleerd, zodat hij of zij daar ook kan intrekken (B45).

### E. Techniek

1. Sleutels in beveiligde hardware. Eén sleutel per controleur of per periode, nooit per persoon of per producent (spec §5.4). Elke sleutel staat op de vertrouwde lijst; bij diefstal meldt de controleur de datum, zodat de lijst de sleutel vanaf dan blokkeert (spec §9.1).
2. Statuslijst volgens spec §5.3: minimaal 131.072 posities, willekeurige indexen, gebundelde publicatie met lokwijzigingen, minstens eens per 24 uur. Tussen publicaties ondertekent de controleur de lijst minstens elke 12 uur opnieuw, zonder bits te wijzigen (spec §5.3 punt 8, B45); anders valt hij bij platforms buiten hun versheidsgrens van 24 uur. De lijst moet ook voor caches en mirrors beschikbaar zijn. De URL van elke statuslijst staat op de vertrouwde lijst voordat de eerste stempel ernaar verwijst (spec §5.3 punt 3, B37); validators halen alleen die URL's op.
3. Geen trackingparameters en geen opvraging per bestand (spec §9.1, D8).
4. **Standaardwaarden.** De controleur noemt `minimumAge` 18 en `identityAssurance` `substantial`, tenzij de producent om een hogere waarde vraagt (spec §10).

### F. Continuïteit (D16)

1. Een vooraf geregelde opvolger, of escrow, voor het register en de statuslijst.
2. Stopt een controleur, dan blijft de statuslijst beschikbaar en kunnen personen nog intrekken.

### G. Toezicht

1. **Certificatie** door een certificatie-instelling die een nationale accreditatie-instantie heeft geaccrediteerd volgens **ISO/IEC 17065** (besloten in B10). Er zijn drie gescheiden rollen: de schema-eigenaar stelt de eisen, de certificatie-instelling toetst, en de lijstbeheerder publiceert. Geen van drieën is een producent of een controleur. Voor het leeftijdsdeel sluiten de eisen aan bij ISO/IEC 27566-1:2025. Het Britse [ACCS](https://accscheme.com/) werkt al op deze manier. Dit is dezelfde lijn als in de CAWG-discussie (cert-policy [#5](https://github.com/decentralized-identity/cawg-certificate-policy/issues/5)): een certificaat zegt wie tekent; of die partij bekwaam en onpartijdig is, hoort bij accreditatie.
2. Jaarlijkse audit, plus **steekproeven**: voor een willekeurig gekozen stempel moet de controleur het bewijs aan de auditor tonen. De auditor kan daarbij ook ruwe opnames bij de producent opvragen (B.9).
3. Incidenten, zoals een gelekt register of een gecompromitteerde sleutel, worden binnen een vaste termijn gemeld.

### H. Sancties

1. **Schorsing:** nieuwe stempels worden niet meer geaccepteerd.
2. **Verwijdering:** geen enkel stempel van de controleur telt nog.
3. **Besloten (B5):** bij schorsing blijven stempels geldig als een onafhankelijk tijdstempel op het manifest bewijst dat het vóór de schorsingsdatum bestond. Bij aangetoonde fraude (`distrusted`) telt geen enkel stempel meer.

## 4. De vertrouwde lijst zelf

| Vraag | Opties | Overwegingen |
|---|---|---|
| Wie beheert de lijst? | sectororganisatie, betaalnetwerken, CAWG/DIF, toezichthouder | Moet onafhankelijk zijn van producenten én controleurs. Meerdere lijsten naast elkaar (per land of sector) zijn mogelijk, omdat de validator kiest welke lijsten hij volgt. |
| Hoe wordt de lijst gepubliceerd? | **besloten (B10):** een ondertekend bestand dat de validator in zijn geheel ophaalt. TRQP mag erbij, maar alleen met een vraag per controleur en niet per bestand | Sluit aan bij het CAWG-werk aan trust registry checks (identity [#297](https://github.com/decentralized-identity/cawg-identity-assertion/issues/297), [#298](https://github.com/decentralized-identity/cawg-identity-assertion/issues/298)). |
| Wat staat er per controleur in? | **besloten (B10):** DID, status met datum (B5), einde van de certificatie (`notAfter`), hoogste toegestane `identityAssurance` en `subjectBinding` | Toegelaten niveaus voorkomen dat een controleur een hoger niveau claimt dan waarvoor hij is geaccrediteerd. |
| Transparantie | openbare lijst, openbare redenen bij schorsing | Vertrouwen voor platforms. Personen in beeld kunnen zien of hun controleur nog meetelt. |

## 5. Open vragen

1. Wie wil en kan de lijst beheren? Is er een bestaande organisatie, of moet die er komen?
2. ~~Ingangsdatum per controleur bij schorsing~~: besloten in B5.
3. ~~Toegelaten niveaus afdwingen~~: besloten in B10. Een stempel met een hoger niveau dan toegelaten geeft `untrusted_issuer`.
4. ~~17065 of 17020~~: besloten in B10. Het wordt 17065: certificatie van een doorlopende dienst, met steekproeven als toezicht.
5. ~~Personen zonder identiteitsbewijs~~: besloten in B10. Zij vallen erbuiten, bewust en zichtbaar (spec §11). Er komt geen lager niveau, zoals een schatting of iemand die voor je instaat.
