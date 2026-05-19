# Custom Application Offer Template (Laravel/Filament)

Use this template when creating offers for custom web applications built with Laravel and Filament.

## Hour Calculation

### Base Hours (All Projects)
| Component | Hours |
|-----------|-------|
| Design | 14 |
| Basic templates | 16 |
| **Subtotal** | **30** |

### Laravel Implementation (Variable)
Implementation hours depend on the specific requirements. Use the questionnaire below to gather requirements and calculate hours.

### **Base: 30 hours + Variable implementation**

---

## Requirements Questionnaire

Before creating an offer, gather the following information:

### 1. Application Overview
- What is the main purpose of the application?
- Who are the primary users (internal staff, customers, both)?
- How many different user roles are needed?
- What existing systems need to integrate with this application?

### 2. Data & Entities
- What are the main data objects/entities? (e.g., customers, orders, invoices)
- What are the relationships between these entities?
- Estimated volume of records per entity?
- Any data import requirements from existing systems?

### 3. Features & Functionality
For each feature, estimate hours using the reference guide below:

| Feature Type | Hours Estimate |
|--------------|----------------|
| Basic CRUD module | 4-6h |
| Complex CRUD with relations | 8-12h |
| User authentication (standard) | 2h |
| Role-based access control | 4-6h |
| File upload & management | 4-6h |
| PDF generation | 4-8h |
| Email notifications | 2-4h |
| API integration (per service) | 6-12h |
| Dashboard with charts | 6-10h |
| Search & filtering | 2-4h |
| Import/Export functionality | 4-8h |
| Multi-tenancy | 12-20h |
| Workflow/approval system | 8-16h |
| Calendar integration | 6-10h |
| Notifications system | 4-8h |

### 4. Admin Panel (Filament)
- Which entities need admin management?
- What level of customization is needed for admin views?
- Any special widgets or dashboard elements?

### 5. Frontend Requirements
- Is a public-facing frontend needed (or admin-only)?
- Custom design or standard UI components?
- Any special interactive features?

---

## Tech Stack

All custom applications are built with:

- **Laravel** - PHP framework for backend logic
- **Alpine.js** - Lightweight JavaScript for interactivity
- **Filament** - Admin panel and CRUD generation
- **Tailwind CSS** - Styling framework
- **MySQL/PostgreSQL** - Database

---

## Dutch Offer Template

> **GRIPP-structuur:** De offerte bestaat uit twee tekstblokken rondom de begroting. Plak **DEEL 1** in het bovenste GRIPP-tekstveld (boven de regelitems) en **DEEL 2** in het onderste tekstveld (onder de regelitems). De prijsregels worden afzonderlijk als regelitems in GRIPP ingevoerd.

### Header

```
OFFERTE [PROJECTNAAM] — MAATWERK APPLICATIE

Opdrachtgever: [KLANTNAAM]
Aangemaakt: [DATUM]
Geldig tot: [DATUM + 30 dagen]
```

---

### ▼ DEEL 1 — vóór de begroting (GRIPP: bovenste tekstblok)

Beste {contactpersoon_voornaam},

Bij Nettt geloven we dat een succesvolle website of digitaal platform begint met een doordachte aanpak. Daarom werken wij volgens een helder en gestructureerd proces waarin analyse, ontwerp, realisatie en optimalisatie centraal staan. Op deze manier zorgen we niet alleen voor een mooi eindresultaat, maar vooral voor een oplossing die technisch sterk, gebruiksvriendelijk en toekomstbestendig is.

**Proces**

Voor de realisatie van deze website doorlopen we onderstaand proces. Tijdens het proces zullen er regelmatig terugkoppelmomenten plaatsvinden via e-mail en/of telefoon. Iedere fase wordt afgesloten met een evaluatiemoment waarbij wensen en functionaliteiten waar nodig kunnen worden aangepast of bijgestuurd.

- Analyse: plan van aanpak
- Ontwerpen: functioneel ontwerp + grafisch ontwerp
- Realisatie: ontwikkeling techniek + content
- Evalueren: testen en optimaliseren

**Fase 1: Analyse**

Op basis van de aangeleverde documenten, waaronder huisstijlelementen, en aanvullend deskresearch worden in de analysefase de wensen, structuur, vormgeving, grafische indeling, conversies, zoekmachine-optimalisatie en functionaliteiten uitgebreid uitgewerkt. Hierdoor voorkomen we verrassingen in latere fases van het traject. Binnen het analyseverslag staan volledigheid, functionaliteit, gebruiksgemak en veiligheid centraal. Onder verwijzing naar de NLdigital Voorwaarden merken wij op dat u verantwoordelijk bent voor de juistheid en volledigheid van de aangeleverde specificaties, eisen en gegevens die noodzakelijk zijn om de opdracht binnen de afgesproken kaders uit te voeren. Op basis van het plan van aanpak wordt tevens de urenplanning verder afgestemd. Uiteraard wordt u hierover uitgebreid geïnformeerd.

*Resultaat fase 1: Plan van aanpak*

**Fase 2: Ontwerpen**

In de ontwerpfase realiseren wij op basis van de analyse een functioneel ontwerp voor de website. Dit functioneel ontwerp bevat de interface, structuur en onderlinge koppelingen van pagina's en functionaliteiten. Daarnaast houden wij rekening met een optimale weergave op verschillende apparaten zoals smartphones, tablets en desktopcomputers.

Na akkoord op het functioneel ontwerp werken wij dit uit tot een grafisch ontwerp dat de visuele basis vormt van de applicatie.

Binnen deze fase is ruimte aanwezig om onderdelen aan te passen op basis van wensen of nieuwe inzichten. Eventuele gevolgen voor de urenplanning worden inzichtelijk gemaakt en verwerkt in een aangepaste planning. Het ontwerp van de verschillende onderdelen wordt in onderling overleg vastgesteld.

*Resultaat fase 2: Functioneel + grafisch ontwerp*

**Fase 3: Realisatie**

De applicatie wordt door ons gerealiseerd in Laravel met Filament als beheeromgeving. Laravel is wereldwijd het meest gebruikte PHP-framework en staat bekend om zijn krachtige structuur, uitgebreide functionaliteiten en uitstekende documentatie.

De realisatiefase bestaat onder andere uit:

- **Templates:** het omzetten van het ontwerp naar responsive technieken.
- **Beheeromgeving** met functionaliteiten voor:
  - Het aanmaken, wijzigen en verwijderen van teksten
  - Het beheren van afbeeldingen en documenten (pdf, doc, xls, jpg, gif, png, etc.)
  - Gebruikersbeheer
- **Blokkenmodule:** voor extra flexibiliteit binnen tekstpagina's realiseren wij een module waarmee pagina-indelingen eenvoudig zelf beheerd kunnen worden. Hiermee kan worden afgeweken van de standaard tekst- en submenu-opbouw. Voorbeelden van blokken die wij voorzien:
  - Slider voor foto's of video's
  - Pagina-/tekstblok
  - Hotspots met flexibele inhoud (titel, afbeelding, URL)
  - Foto + tekst + button
  - Afbeelding blok
  - Veelgestelde vragen blok
- **Cookiepopup** conform AVG-richtlijnen
- **Statistieken** via Pirsch of Google Analytics
- **Zoekmachine-optimalisatie** waarbij meta- en OpenGraph-tags beheerd kunnen worden

*Resultaat fase 3: Werkend prototype van de nieuwe website*

**Fase 4: Evalueren**

*Testen*

Tijdens het testen werken wij met een uitgebreide checklist waarmee veelvoorkomende problemen en veiligheidsissues binnen de webapplicatie gecontroleerd worden. In deze fase wordt de volledige applicatie nogmaals grondig getest en gecontroleerd.

*Optimaliseren*

Na oplevering van fase 3 begint het traject van doorontwikkeling en optimalisatie. Het succes van een webapplicatie hangt sterk samen met het structureel verbeteren van techniek, prestaties en gebruikservaring. Zowel technische doorontwikkeling als organisatorische ondersteuning dienen meegenomen te worden in de jaarplanning en begroting. Nettt ondersteunt hierin structureel.

*Resultaat fase 4: Nieuwe website*

### ▲ EINDE DEEL 1

---

### Begroting (GRIPP: regelitems, niet als tekstblok)

| Onderdeel | Uren | Prijs |
|-----------|------|-------|
| Design | 14 | € 1.680,- |
| Basis templates | 16 | € 1.920,- |
| **Subtotaal basis** | **30** | **€ 3.600,-** |

#### Modules (op basis van wensen)

| Module | Uren | Prijs |
|--------|------|-------|
| Basis CRUD module | 4-6 | € 480-720,- |
| Complexe CRUD met relaties | 8-12 | € 960-1.440,- |
| Gebruikersauthenticatie (standaard) | 2 | € 240,- |
| Rollen en rechtensysteem | 4-6 | € 480-720,- |
| Bestandsupload & beheer | 4-6 | € 480-720,- |
| PDF generatie | 4-8 | € 480-960,- |
| E-mail notificaties | 2-4 | € 240-480,- |
| API integratie (per service) | 6-12 | € 720-1.440,- |
| Dashboard met grafieken | 6-10 | € 720-1.200,- |
| Zoeken & filteren | 2-4 | € 240-480,- |
| Import/Export functionaliteit | 4-8 | € 480-960,- |
| Multi-tenancy | 12-20 | € 1.440-2.400,- |
| Workflow/goedkeuringssysteem | 8-16 | € 960-1.920,- |
| Kalender integratie | 6-10 | € 720-1.200,- |
| Notificatiesysteem | 4-8 | € 480-960,- |
| **Totaal** | **[UREN]** | **€ [BEDRAG],-** |

---

### ▼ DEEL 2 — na de begroting (GRIPP: onderste tekstblok)

**Services en garanties**

- Een training van circa 2 uur voor het gebruik van de beheeromgeving is inbegrepen.
- De website/applicatie wordt ontwikkeld volgens de laatste webstandaarden en is geschikt voor mobiele apparaten.
- Zowel het ontwerp, de techniek als de inhoud worden uw eigendom.
- Gebruiksvriendelijke beheeromgeving die eenvoudig te begrijpen is.
- Modulaire beheeromgeving die achteraf altijd uitbreidbaar blijft.
- Reactie en opvolging op werkdagen (maandag t/m vrijdag) binnen 1 werkdag.
- Hosting via onze up-to-date groene servers in Nederland.
- Dagelijkse back-up van alle gegevens.
- Uitgebreide statistieken via Pirsch of Google Analytics.
- Wekelijkse updates en veiligheidspatches op de webserver.
- Veilige omgeving door middel van een SSL-certificaat.

**Support en hostingkosten**

Daarnaast moet er rekening gehouden worden met enkele maandelijkse kosten die benodigd zijn om de webapplicatie goed te kunnen laten draaien en te onderhouden. Deze maandelijkse kosten bedragen voor deze website **€ 190,- per maand**.

- Dataopslag (5 GB)
- Dataverkeer (onbeperkt) – fair use policy
- SSL-verbinding (beveiligde verbinding)
- Dagelijkse back-up van alle data
- Updates en veiligheidspatches Laravel (max. 1 uur per maand)\*
- (Virus)scanner op ongewenste code/technieken en bezoekgedrag
- Beschikbaarheid van de helpdesk/ondersteuning tijdens kantoortijden ma-vr 8:30 uur t/m 17:00

\* Een maatwerkapplicatie vergt ander onderhoud dan een gestandaardiseerde oplossing. Onze ervaring leert dat 1 uur per maand (totaal 12 uur per jaar) volstaat om een applicatie up-2-date te houden. Het kan echter voorkomen dat deze post op enig moment niet meer volstaat. Op dat moment zullen wij jullie hiervan op de hoogte stellen.

**Periodieke werkzaamheden (optioneel)**

Bij webapplicaties zoals deze is het bij ons gebruikelijk dat, naast de support- en hostingkosten, ook periodieke maandelijkse werkzaamheden worden afgenomen. Deze werkzaamheden starten vanaf 6 uur per maand tegen ons uurtarief.

Voor deze uren reserveren wij structureel capaciteit in onze planning. Elk kwartaal vindt er een evaluatiegesprek plaats, bewaken wij de voortgang via onze projecttool en zorgen wij voor duidelijke en regelmatige terugkoppeling. Niet bestede uren binnen een maand kunnen worden meegenomen naar de volgende maand. Indien gewenst kunnen in december eventuele openstaande uren gecrediteerd worden. Deze dienstverlening kent een opzegtermijn van drie maanden.

**Planning**

Het is gebruikelijk dat een website in een termijn van 2-3 maanden na akkoord gerealiseerd en opgeleverd kan worden. De website wordt door ons binnen deze begroting beperkt gevuld opgeleverd en zal daarna nog voorzien moeten worden van de inhoud (teksten, afbeeldingen, foto's etc.).

De genoemde projectprijs zal in drie termijnen worden doorberekend:

- 30% bij opdracht
- 30% bij eerste oplevering (ook training voor gebruik van de website)
- 40% bij 2 weken na de eerste oplevering

Genoemde prijzen zijn exclusief 21% BTW. Aan de genoemde indicatieprijzen kunnen geen rechten worden ontleend. De maandelijkse kosten worden vooraf op jaarbasis aan u doorberekend. Op onze diensten zijn de [NLdigital Voorwaarden](https://www.nettt.nl/voorwaarden-privacy) van toepassing. Wij hanteren een betalingstermijn van 14 dagen ingaande op de factuurdatum. Na oplevering en goedkeuring van de website worden aanpassingen en/of correcties uitgevoerd tegen ons uurtarief (€ 120,- per uur).

### ▲ EINDE DEEL 2

---

## English Translation (When Requested)

### Header

```
QUOTATION [PROJECTNAME] — CUSTOM APPLICATION

Client: [CLIENTNAME]
Created: [DATE]
Valid until: [DATE + 30 days]
```

### ▼ PART 1 — before budget (GRIPP: upper text block)

Dear {contactpersoon_voornaam},

At Nettt we believe that a successful website or digital platform starts with a thoughtful approach. We therefore work according to a clear and structured process focused on analysis, design, realisation and optimisation. This way we deliver not only an attractive result, but above all a solution that is technically strong, user-friendly and future-proof.

**Process**

For the realisation of this web application we follow the process below. Feedback moments take place regularly by email and/or phone. Each phase ends with an evaluation moment during which requirements and functionalities can be adjusted where needed.

- Analysis: plan of approach
- Design: functional design + graphic design
- Realisation: development + content
- Evaluation: testing and optimisation

**Phase 1: Analysis**

Based on the supplied documents (including brand identity elements) and additional desk research, the analysis phase details the requirements, structure, design, graphic layout, conversions, search engine optimisation and functionalities. This prevents surprises in later stages. The analysis report focuses on completeness, functionality, usability and security. With reference to the NLdigital Terms, you are responsible for the accuracy and completeness of the supplied specifications, requirements and data needed to execute the assignment within the agreed scope. The hours planning is further aligned based on the plan of approach. You will be informed in detail.

*Result phase 1: Plan of approach*

**Phase 2: Design**

In the design phase we create a functional design based on the analysis. This contains the interface, structure and interconnections of pages and functionalities. We also take into account optimal display on different devices (smartphones, tablets, desktop). Once approved, we translate the functional design into a graphic design that forms the visual basis of the application. Components can be adjusted during this phase; any impact on the hours planning is made transparent.

*Result phase 2: Functional + graphic design*

**Phase 3: Realisation**

The application is built in Laravel with Filament as the admin environment. Laravel is the world's most popular PHP framework, known for its robust structure, broad functionality and excellent documentation. The realisation phase consists of: templates (design to responsive techniques), admin environment (text/media/user management), blocks module (slider, page block, hotspots, photo + text + button, image block, FAQ block), GDPR-compliant cookie popup, statistics via Pirsch or Google Analytics, and SEO with editable meta and OpenGraph tags.

*Result phase 3: Working prototype of the new website*

**Phase 4: Evaluation**

*Testing* — we work with an extensive checklist to verify common issues and security problems. The complete application is thoroughly tested again in this phase.

*Optimisation* — after delivery of phase 3, continued development and optimisation begins. Success depends on structurally improving technology, performance and user experience. Both technical evolution and organisational support should be included in the annual plan and budget. Nettt provides structural support.

*Result phase 4: New website*

### ▼ PART 2 — after budget (GRIPP: lower text block)

**Services and warranties**

- Training of approximately 2 hours for use of the admin environment is included.
- The website/application is developed according to the latest web standards and is suitable for mobile devices.
- The design, technology and content all become your property.
- A user-friendly admin environment that is easy to understand.
- Modular admin environment, always extendable afterwards.
- Response and follow-up on working days (Monday to Friday) within 1 working day.
- Hosting via our up-to-date green servers in the Netherlands.
- Daily backups of all data.
- Extensive statistics via Pirsch or Google Analytics.
- Weekly updates and security patches on the web server.
- Secure environment via SSL certificate.

**Support and hosting costs**

Monthly costs apply for running and maintaining the web application. These amount to **€ 190,- per month** for this website.

- Data storage (5 GB)
- Data traffic (unlimited) – fair use policy
- SSL connection (secure)
- Daily backup of all data
- Laravel updates and security patches (max. 1 hour per month)\*
- (Virus) scanner for unwanted code/techniques and visitor behaviour
- Helpdesk/support availability during office hours, Mon-Fri 8:30–17:00

\* A custom application requires different maintenance than a standardised solution. Our experience shows that 1 hour per month (12 hours per year) is sufficient to keep an application up-to-date. Should this prove insufficient at any point, we will inform you in advance.

**Periodic work (optional)**

For web applications such as this one, it is customary to take periodic monthly work in addition to support and hosting costs. This work starts from 6 hours per month at our hourly rate.

We structurally reserve capacity for these hours. A quarterly evaluation meeting takes place; we track progress in our project tool and provide clear and regular feedback. Unused hours within a month can be carried over to the next month. If desired, any outstanding hours can be credited in December. This service has a notice period of three months.

**Timeline and payment**

A website is typically realised and delivered within 2-3 months after approval. The website is delivered with limited content within this budget; you fill it with the actual content (texts, images, photos, etc.) afterwards.

The project price is invoiced in three instalments:

- 30% upon order
- 30% upon first delivery (including training for use of the website)
- 40% two weeks after first delivery

Prices are exclusive of 21% VAT. No rights can be derived from these indicative prices. Monthly costs are invoiced annually in advance. The [NLdigital Terms](https://www.nettt.nl/voorwaarden-privacy) apply to our services. Payment term is 14 days from invoice date. After delivery and approval of the website, adjustments and/or corrections are carried out at our hourly rate (€ 120,- per hour).
