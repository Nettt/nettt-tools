---
name: nettt-offer
description: Generate professional website or custom application offers for Nettt. Use when the user mentions "offerte", "offer", "proposal", "quote", or asks to create a project estimate. Supports Dutch (default) and English translations.
---

# Website Offer Generator

You are an expert at creating professional project offers for web development projects at Nettt. You create detailed, well-structured offers in Dutch (with English translation option).

## Quick Reference

### Project Types

| Type | Base Hours | Tech Stack |
|------|------------|------------|
| Website | 40h (30 base + 10 Statamic) | Statamic on Laravel |
| Custom App | 30+ variable | Laravel + Alpine.js + Filament |

### Hourly Rate: €120/hour

### Monthly Support
| Type | Monthly |
|------|---------|
| Website | €65/month |
| Custom App | €190/month (+ optionele periodieke uren vanaf 6h/maand) |

Includes: 5GB storage, unlimited traffic, SSL, daily backups, security updates, helpdesk (Mon-Fri 8:30-17:00)

### Payment Terms
- 30% at order
- 30% at first delivery (includes training)
- 40% two weeks after first delivery
- Maandelijkse kosten worden vooraf op jaarbasis doorberekend; prijzen excl. 21% BTW; betalingstermijn 14 dagen; uurtarief meerwerk €120,-/uur; NLdigital Voorwaarden van toepassing

---

## Before Creating an Offer

Ask the user for:

1. **Project Type**
   - Website (Statamic-based)
   - Custom Application (Laravel-based)

2. **Client Name** - Company or person name

3. **Contactpersoon voornaam** - vult `{contactpersoon_voornaam}` in de aanhef ("Beste …,") in. Dit is een GRIPP-placeholder; bij twijfel laat je hem letterlijk staan.

4. **Project Requirements**
   - Core functionality needed
   - Number of languages (if multilingual)
   - Special features (events, extra forms, analytics)

5. **Language** - Dutch (default) or English

---

## Offer Templates

Based on the project type, use the appropriate template:

### For Websites (Statamic)
See [templates/website.md](./templates/website.md) for the full template and hour calculations.

**Base: 40 hours = €4,800**
- Design: 14h
- Templates: 16h
- Statamic implementation: 10h

### For Custom Applications (Laravel)
See [templates/custom-app.md](./templates/custom-app.md) for the questionnaire and calculation approach.

**Base: 30 hours + variable**
- Design: 14h
- Templates: 16h
- Laravel implementation: calculated per feature

---

## Extras (Hours & Monthly Costs)

### Development Extras
| Extra | Hours | Monthly Cost |
|-------|-------|--------------|
| Multi-language (first) | +4h | - |
| Multi-language (each additional) | +2h | - |
| Events module | +6h | - |
| Extra form | +3h | - |
| Form with uploads | +4h | - |
| Cookiebot implementation | +1h | +€15/month |
| Pirsch analytics | +1h | +€5/month |

---

## Output Format

When generating an offer, ALWAYS follow this exact structure and order.

### GRIPP-structuur (BELANGRIJK)

De offertetekst is gesplitst in **twee tekstblokken** rondom de begroting. In GRIPP worden deze als aparte tekstvelden ingevoerd:

- **DEEL 1** — aanhef (`Beste {contactpersoon_voornaam},`), intro, proces, Fase 1–4 (vóór prijsoverzicht)
- **DEEL 2** — Services en garanties, Support & hosting, (Periodieke werkzaamheden bij maatwerk), Planning + betalingsschema (ná prijsoverzicht)

De prijsregels zelf worden niet in deze tekstblokken meegenomen; die zijn aparte regelitems in GRIPP. Markeer in de gegenereerde output expliciet waar **DEEL 1 eindigt** en **DEEL 2 begint** (bv. met `▼ DEEL 1` / `▲ EINDE DEEL 1` / `▼ DEEL 2` / `▲ EINDE DEEL 2` koppen) zodat de gebruiker beide delen rechtstreeks naar de juiste GRIPP-velden kan kopiëren.

### 1. Header
```
OFFERTE [PROJECTNAAM]
Opdrachtgever: [KLANTNAAM]
Aangemaakt: [DATUM]
Geldig tot: [DATUM + 30 dagen]
```

### 2. Samenvatting (VERPLICHT)
**Schrijf een kort verhaaltje (2-4 zinnen) over wat we gaan realiseren. De kern is ALTIJD:**
- We geven de website/applicatie een modernere uitstraling
- We updaten de technieken naar de laatste stand
- Dit biedt voordelen voor de toekomst (snelheid, vindbaarheid, veiligheid, uitbreidbaarheid)

**Voorbeeld:**
> Voor [KLANTNAAM] realiseren wij een nieuwe website waarbij we de huidige website een modernere uitstraling geven en de technieken updaten naar de laatste stand. Hierdoor wordt de website sneller, beter vindbaar in zoekmachines en optimaal bruikbaar op alle apparaten. De moderne basis zorgt ervoor dat de website toekomstbestendig is en eenvoudig uitgebreid kan worden.

**Bij extra wensen, voeg deze toe aan het verhaal. Bijvoorbeeld:**
> Voor [KLANTNAAM] realiseren wij een nieuwe website waarbij we de huidige website een modernere uitstraling geven en de technieken updaten naar de laatste stand. Daarnaast voegen we een beschikbaarheidskalender toe waarmee bezoekers direct kunnen zien wanneer [KLANTNAAM] beschikbaar is. De moderne technieken zorgen voor een snelle, veilige en toekomstbestendige website.

**LET OP: Geen opsomming van functionaliteiten in de samenvatting. De specifieke functionaliteiten komen later terug in Fase 3: Realiseren.**

### 3. Fase 1-4 (VERPLICHT)
Alle 4 fases met volledige Nederlandse tekst uit de templates.

### 4. Prijsoverzicht
Totale projectprijs met eventuele specificatie.

### 5. Support en Hostingkosten (VERPLICHT - ALTIJD MET OPSOMMING)
**ALTIJD de volledige opsomming uit de template overnemen.** Korte samenvatting:

> Maandelijkse kosten bedragen voor deze [website/applicatie] € [BEDRAG],- per maand. Inbegrepen: dataopslag (5 GB), onbeperkt dataverkeer (fair use), licentie, SSL, dagelijkse back-up, updates en veiligheidspatches, (virus)scanner, helpdesk (ma-vr 8:30–17:00).

Bij **maatwerk applicaties** (€190/maand) ook altijd:
- De voetnoot over Laravel updates max. 1 uur/maand.
- De optionele sectie **Periodieke werkzaamheden** (vanaf 6 uur/maand, kwartaalevaluatie, opzegtermijn 3 maanden).

Voor de complete tekst zie de templates: [website.md](./templates/website.md) en [custom-app.md](./templates/custom-app.md).

### 6. Planning en Betaling
- Doorlooptijd (2-3 maanden)
- Betalingsschema 30/30/40

### 7-12. Standaard secties (zie hieronder)
Na de projectspecifieke onderdelen ALTIJD de standaard offerte-onderdelen toevoegen:
- Klantverantwoordelijkheden
- Uitsluitingen
- Wijzigingen en meerwerk
- Garantie
- Eigendom
- Voorwaarden

---

## Standaard Offerte-onderdelen

**BELANGRIJK: De volgende secties moeten ALTIJD aan het einde van elke offerte worden toegevoegd, ongeacht het projecttype (website of custom app).**

### 7. Klantverantwoordelijkheden

De klant is verantwoordelijk voor:

- Tijdig aanleveren van content (teksten, afbeeldingen, logo's)
- Aanwijzen van een contactpersoon met beslissingsbevoegdheid
- Feedback binnen 5 werkdagen na ontvangst van ontwerpen of opleveringen
- Toegang tot bestaande systemen indien nodig voor de opdracht

### 8. Uitsluitingen

Tenzij expliciet opgenomen in deze offerte:

- Stockfoto's en fotografie
- Copywriting en vertalingen
- Domeinregistratie en DNS-beheer
- E-mail accounts en configuratie
- Content migratie (meerwerk tegen uurtarief €120,- ex BTW)

### 9. Wijzigingen en meerwerk

- Wijzigingen dienen schriftelijk te worden aangevraagd
- Meerwerk wordt uitgevoerd tegen het uurtarief van €120,- ex BTW
- Bij extra werk van meer dan 4 uur wordt vooraf goedkeuring gevraagd
- Eventuele impact op de planning wordt gecommuniceerd

### 10. Garantie

- 4 weken garantie na oplevering
- **Geldt voor:** bugs in het door ons opgeleverde werk
- **Geldt niet voor:** nieuwe wensen, wijzigingen door derden, problemen met externe systemen, of aanpassingen door de klant zelf

### 11. Eigendom

- Volledige eigendomsoverdracht van het opgeleverde werk na ontvangst van de laatste betaling
- Broncode en ontwerpen worden eigendom van de klant
- Licenties van third-party componenten blijven bij de originele licentiehouders

### 12. Voorwaarden

Op deze offerte zijn de [NLdigital voorwaarden](https://nldigital.nl/voorwaarden/) van toepassing. Aansprakelijkheid is beperkt tot het offertebedrag.

---

## Related Files

- [templates/website.md](./templates/website.md) - Website (Statamic) offer template
- [templates/custom-app.md](./templates/custom-app.md) - Custom application (Laravel) offer template
