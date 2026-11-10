---
name: nettt-mail
description: Stel een e-mail van Nettt op (aan een klant, leverancier of collega) in de vaste Nettt-opmaak en schrijfstijl en zet hem als concept in Outlook. Gebruik bij "schrijf een mail", "mail naar [klant]", "beantwoord deze mail", "stuur [klant] een update", "laat [klant] weten dat ...", "maak een concept", of wanneer er na afgerond werk een update naar de klant moet. Schrijft in simpele taal voor niet-technische klanten en past altijd nettt-fix-writing-style toe.
---

# Nettt Mail

Doel: een mail die klinkt alsof een Nettt-collega hem zelf typte, die een klant zonder technische kennis in een keer snapt, en die er in Outlook precies zo uitziet als onze eigen mails.

Drie dingen maken een Nettt-mail:

1. **Simpele taal.** De meeste klanten zijn niet technisch. Schrijf over wat zij merken, niet over hoe het werkt.
2. **Onze schrijfstijl.** De skill `nettt-fix-writing-style` hoort bij deze skill en is een vaste stap.
3. **Onze opmaak.** Vaste HTML-bouwstenen, zie `references/html.md`. Die opmaak is essentieel; wijk er niet van af.

## Werkwijze

1. **Afzender bepalen.** Zie "Afzender" hieronder. Twijfel je wie de mail stuurt, vraag het voordat je iets schrijft.
2. **Context verzamelen.**
   - Antwoord op een mail: zoek de mail op in de mailbox van de afzender en lees de mail en de thread met `email-get-mail-tool`. Kijk hoe de klant schrijft (aanhef, je/u, toon).
   - Update over werk: verzamel wat er gedaan is. In een project kijk je in `changelog.md`, `git log` of het ticket. In de vault in de klantmap.
   - Ontbreekt iets wezenlijks (aan wie, wat moet de klant weten of doen), stel dan een gerichte vraag. Niet gokken.
3. **Schrijf de tekst** volgens de regels hieronder.
4. **Haal de tekst door `nettt-fix-writing-style`.** Altijd, ook bij korte mails. Roep de skill aan en verwerk de uitkomst.
5. **Zet de tekst in de HTML-bouwstenen** uit `references/html.md`, inclusief handtekening met logo.
6. **Maak een concept in de mailbox van de afzender** (zie "Concept maken"). Het logo gaat automatisch mee. Nooit versturen.
7. **Laat in de chat zien:** afzender, onderwerp, ontvangers (aan/cc), de mailtekst als platte tekst en de Outlook-link.

## Afzender

De mail gaat uit namens een van deze collega's. De afzender bepaalt de naam in de handtekening, het e-mailadres in de handtekening en de mailbox waarin het concept komt.

| Afzender | Naam in handtekening | Mailbox en e-mailadres |
|---|---|---|
| Marc | Marc Hensen | `marc@nettt.nl` |
| Cas | Cas Heynen | `cas@nettt.nl` |
| Kevin | Kevin Janssen | `kevin@nettt.nl` |
| Chantal | Chantal Hensen | `chantal@nettt.nl` |

Zo bepaal je wie het is:

1. **Genoemd in de vraag.** "Mail namens Cas", "Kevin wil de klant laten weten dat ...", "antwoord vanuit Chantal": dan is dat de afzender.
2. **Een antwoord op een mail.** De afzender is degene aan wie de mail gericht was, als dat een van de collega's uit de tabel is.
3. **Niets genoemd.** Dan is het de gebruiker van deze sessie. Haal die uit `git config user.email` of het profiel van de gebruiker en zoek die op in de tabel.
4. **Twijfel, of een afzender die niet in de tabel staat.** Vraag het. Gok nooit, want het concept komt in de mailbox van die persoon terecht.

Schrijf de mail ook in de stem van de afzender: met `ik` bedoel je de afzender zelf, niet de gebruiker die de vraag stelt.

## Schrijven voor een niet-techneut

Toets elke zin: snapt de eigenaar van een bakkerij dit zonder te googelen?

- **Beschrijf het effect, niet de techniek.** Vertel wat de klant ziet of merkt.
- **Laat pure achtergrondklussen weg.** Updates, opschonen van code, tests en serverwerk noem je niet, tenzij de klant ernaar vroeg of er iets van merkt.
- **Geen vakjargon en geen afkortingen.** Moet een term echt blijven (bijvoorbeeld omdat de klant hem zelf gebruikte), leg hem dan in een paar woorden uit.
- **Korte zinnen, een onderwerp per alinea.**
- **Moet de klant iets doen?** Zeg dat duidelijk en concreet, in een eigen alinea: wat, waar en wanneer.
- **Pas het niveau aan de ontvanger aan.** Een collega of de IT-partner van een klant mag wel technische termen krijgen. De contactpersoon bij de klant niet.

| Technisch | Zo schrijf je het |
|---|---|
| cache geleegd | je ziet nu direct de nieuwste versie van de pagina |
| bug in de checkout gefixt | afrekenen werkt weer zoals het hoort |
| DNS-records aangepast | je domeinnaam verwijst nu naar de nieuwe website |
| SSL-certificaat vernieuwd | de website is weer veilig bereikbaar (het slotje in de adresbalk) |
| Livewire-component / migratie / deploy | weglaten, of beschrijven wat er voor de klant veranderde |
| responsive gemaakt | ziet er nu ook goed uit op de telefoon |
| in het CMS | in het beheer van je website |
| redirect ingesteld | de oude link stuurt bezoekers nu door naar de nieuwe pagina |

## Toon

- **Aanhef: volg de toon van de klant.** Schrijft de klant informeel of kennen we elkaar al: `Hey [voornaam],`. Nieuwe klant, eerste contact of een formele afzender: `Beste [naam],`. Twijfel je, kies dan `Beste`. Meerdere ontvangers: `Hey Brecht en Sanne,`.
- **Je of u:** standaard `je`. Gebruikt de klant `u`, schrijf dan ook `u`, en dan consequent in de hele mail.
- **We of ik:** werk en afspraken namens Nettt schrijf je met `we` ("we hebben het live gezet"). `Ik` alleen als het echt om de afzender gaat ("ik bel je morgen even").
- **Vaste afsluiter:** `Mocht je nog vragen of opmerkingen hebben, dan horen we het graag.` Bij een heel kort antwoord van een of twee zinnen laat je die weg ("We pakken het snel op!").
- **Lengte:** zo kort als kan. Een bevestiging is een zin. Geen herhaling van wat de klant zelf schreef.

## Opbouw

1. Aanhef
2. De kern in de eerste zin: wat is er gebeurd, of wat wil je van de klant
3. Toelichting in korte alinea's
4. Opsomming bij meerdere punten of werkzaamheden (zie hieronder)
5. Wat de klant moet doen, als dat er is
6. Afsluiter
7. Handtekening

Geen kopjes in een mail. Bij twee groepen punten zet je een korte inleidende zin boven elke lijst ("Dit hebben we gedaan:", "Wat we nog van je nodig hebben:"). Geen tabellen; is er echt een lijst met data, stuur die als bijlage mee.

### Opsommingen

Twee vormen, kies op basis van hoeveel tekst er per punt is:

- **Vorm A, vette kop met uitleg eronder.** Voor werkzaamheden die een zin of meer uitleg nodig hebben. Tussen de punten staat een witregel.
- **Vorm B, vette kop met dubbele punt en tekst op dezelfde regel.** Voor korte punten. Geen witregels ertussen.

De HTML voor beide vormen staat in `references/html.md`.

## Onderwerpregel

Kort en concreet, zodat de klant de mail later terugvindt: `Aanpassingen website 9 oktober`, `Graag controleren: nieuwe producten op de website`. Bij een antwoord blijft het onderwerp van de thread staan.

## Opmaak

De opmaak is essentieel. Gebruik **alleen** de bouwstenen uit `references/html.md` en neem de stijlen letterlijk over. De belangrijkste regels:

- Elke alinea is een eigen `<div>` met Arial 11pt
- Een witregel is een aparte `<div>` met alleen `<br>`
- Witregel na de aanhef, tussen alinea's, voor en na een opsomming, en voor de handtekening
- Nooit `<p>`, `<h1>` t/m `<h6>`, `<table>`, `<hr>` of eigen CSS-klassen
- Vet (`<b>`) alleen voor de kop van een opsommingspunt, niet midden in lopende tekst

## Handtekening

Altijd de volledige Nettt-handtekening uit `references/html.md`, ook bij antwoorden. Vul in:

- **Naam:** de naam van de afzender uit de tabel onder "Afzender".
- **E-mailadres:** de mailbox van de afzender, dezelfde als waarin het concept komt.

Het Nettt-logo hoort altijd in de handtekening, onder de naam. In de HTML staat het als `<img src="cid:nettt-logo">`. Het bestand zelf stuurt de MCP automatisch mee zodra de body naar `cid:nettt-logo` verwijst (zie "Concept maken").

## Concept maken

Gebruikt de mailtools van de Nettt MCP (`nettt-mcp-tools`). Geef bij elke call `mailbox` mee met de mailbox van de afzender, ook als dat de standaardmailbox is. Het concept komt dan in de map Concepten van de afzender, die het zelf vanuit Outlook verstuurt.

- **Nieuwe mail:** `email-create-draft-tool` met `mailbox`, `to`, `cc`, `subject` en de HTML als `body`.
- **Antwoord:** `email-create-reply-draft-tool` met het `id` van de mail waarop je antwoordt. Dat `id` hoort bij de mailbox: zoek de mail op in de mailbox van de afzender (`email-search-mails-tool` of `email-recent-mails-tool` met `mailbox`), niet in die van de gebruiker. Zet `reply_all` aan als er in de thread meer mensen meelezen die het antwoord moeten krijgen. Twijfel je, vraag het. Moet er iemand in cc die niet in de thread zit, zet die er dan daarna bij met `email-update-draft-tool`, want de reply-tool heeft geen `cc`.
- **Logo:** gaat vanzelf mee. Staat `<img src="cid:nettt-logo">` in de body, dan stuurt de MCP het logo mee in dezelfde call die het concept aanmaakt. Voeg het **niet** los toe met `email-add-draft-attachment-tool`: een concept dat ook maar even zonder logo bestaat, kan vanuit een al geopende Outlook zonder logo verstuurd worden. Kan de MCP het logo niet vinden, dan maakt hij geen concept aan en zegt hij waarom; geef die melding door.
- **Aanpassen:** `email-update-draft-tool`. De `body` vervangt de hele tekst, dus stuur altijd de complete HTML inclusief handtekening en logo-verwijzing. Het logo blijft staan; is het toch weg, dan zet de tool het terug.
- **Nooit** `email-send-draft-tool` of `email-send-mail-tool` gebruiken, tenzij de gebruiker in dit gesprek uitdrukkelijk vraagt om te versturen.

Zijn de mailtools niet beschikbaar, geef de mail dan als platte tekst in de chat met dezelfde opbouw, zodat de gebruiker hem zelf in Outlook kan zetten.

## Afbeeldingen in een mail

Screenshots horen als afbeelding in de tekst, op de plek waar ze uitleg geven. Lever altijd een compleet concept op: geen aanduidingen als `[SCREENSHOT 1]` die de gebruiker zelf moet vervangen.

Typ de inhoud van een afbeelding **nooit** zelf over als base64 in `email-add-draft-attachment-tool`. Een lange reeks komt dan afgekapt binnen zonder foutmelding, en een inline afbeelding is daarna niet meer uit het concept te verwijderen of te controleren. Gebruik de echte bestanden via een tijdelijk bericht in Outlook op de Mac:

1. **Maak het tijdelijke bericht** met AppleScript, met de bestanden als gewone bijlage. Gebruik absolute paden en een onderwerp dat je terug kunt vinden:

   ```applescript
   tell application "Microsoft Outlook"
     set m to make new outgoing message with properties {subject:"Tijdelijk: afbeeldingen mail", content:"Wordt verwijderd."}
     make new attachment at m with properties {file:(POSIX file "/absoluut/pad/stap-1.png")}
     make new attachment at m with properties {file:(POSIX file "/absoluut/pad/stap-2.png")}
     open m
   end tell
   ```

   `open m` is nodig: daardoor komt het bericht in Concepten. `save m` geeft een fout in de nieuwe Outlook. Werk alleen met de `m` die je net hebt aangemaakt. `last outgoing message` kan een concept van de gebruiker zijn, en dat wil je niet openen of aanpassen.
2. **Zoek het tijdelijke bericht** met `email-search-mails-tool` op het onderwerp. Het staat er meestal binnen een halve minuut. Controleer met `email-get-mail-tool` of alle bijlagen erbij staan.
3. **Maak het echte concept** met de volledige HTML, inclusief de bouwsteen "Afbeelding" uit `references/html.md` en een eigen `cid` per afbeelding.
4. **Zet elke afbeelding in het concept** met `email-add-draft-attachment-tool`: `source` is `mail`, `mail_id` is het tijdelijke bericht, `attachment` is de bestandsnaam, `inline` is `true` en `content_id` is de `cid` uit de HTML.
5. **Controleer het resultaat.** De grootte in het antwoord van de tool moet gelijk zijn aan het lokale bestand. Met `email-get-mail-tool` (`format` `html`, `find` `cid:`) zie je of elke afbeelding in de tekst staat.
6. **Ruim op.** Sluit het venster van het tijdelijke bericht (`every window whose name contains` het onderwerp) en verplaats het bericht met `email-move-mail-tool` naar `deleteditems`.

Is een inline afbeelding toch fout, maak dan een nieuw concept en verplaats het oude naar `deleteditems`. `email-remove-draft-attachment-tool` werkt niet op inline afbeeldingen.

Is Outlook op de Mac niet beschikbaar, zeg dat dan en geef de bestandspaden, zodat de gebruiker de afbeeldingen zelf kan toevoegen.

## Snelle check

Loop dit langs voordat het concept wordt aangemaakt:

- Snapt een niet-techneut elke zin?
- Staat de kern in de eerste zin?
- Is duidelijk wat de klant moet doen, als dat er is?
- Past de aanhef bij hoe de klant schrijft, en is je/u consequent?
- Is de tekst door `nettt-fix-writing-style` gegaan (geen em-dashes, rechte aanhalingstekens, geen AI-frasen)?
- Alleen de HTML-bouwstenen uit `references/html.md`, met witregels op de juiste plekken?
- Klopt de afzender, en staan naam, e-mailadres en mailbox van die afzender in de handtekening en de tool-calls?
- Staat `<img src="cid:nettt-logo" ...>` in de handtekening, en is het logo niet los toegevoegd?
- Staan screenshots als echte afbeelding in de tekst, zonder aanduidingen om zelf in te vullen?
- Concept, niet verstuurd?

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.

The Obsidian vault keeps its own copy of this skill in `.ai/skills/nettt-mail` (without this section). Apply every change to both copies so they stay the same.
