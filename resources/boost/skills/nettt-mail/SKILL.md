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

1. **Context verzamelen.**
   - Antwoord op een mail: lees de mail en de thread met `email-get-mail-tool`. Kijk hoe de klant schrijft (aanhef, je/u, toon).
   - Update over werk: verzamel wat er gedaan is. In een project kijk je in `changelog.md`, `git log` of het ticket. In de vault in de klantmap.
   - Ontbreekt iets wezenlijks (aan wie, wat moet de klant weten of doen), stel dan een gerichte vraag. Niet gokken.
2. **Schrijf de tekst** volgens de regels hieronder.
3. **Haal de tekst door `nettt-fix-writing-style`.** Altijd, ook bij korte mails. Roep de skill aan en verwerk de uitkomst.
4. **Zet de tekst in de HTML-bouwstenen** uit `references/html.md`, inclusief handtekening.
5. **Maak een concept in Outlook** (zie "Concept maken"). Nooit versturen.
6. **Laat in de chat zien:** onderwerp, ontvangers (aan/cc), de mailtekst als platte tekst en de Outlook-link.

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

- **Naam:** de afzender. Haal die uit `git config user.name`, uit het profiel van de gebruiker, of vraag het.
- **E-mailadres:** de mailbox waaruit het concept wordt gemaakt.

Geen logo en geen placeholder voor een logo. Dat zet de afzender er zelf bij als het nodig is.

## Concept maken

Gebruikt de mailtools van de Nettt MCP (`nettt-mcp-tools`):

- **Nieuwe mail:** `email-create-draft-tool` met `to`, `cc`, `subject` en de HTML als `body`.
- **Antwoord:** `email-create-reply-draft-tool` met het `id` van de mail waarop je antwoordt. Zet `reply_all` aan als er in de thread meer mensen meelezen die het antwoord moeten krijgen. Twijfel je, vraag het.
- **Aanpassen:** `email-update-draft-tool`. De `body` vervangt de hele tekst, dus stuur altijd de complete HTML inclusief handtekening.
- **Nooit** `email-send-draft-tool` of `email-send-mail-tool` gebruiken, tenzij de gebruiker in dit gesprek uitdrukkelijk vraagt om te versturen.

Zijn de mailtools niet beschikbaar, geef de mail dan als platte tekst in de chat met dezelfde opbouw, zodat de gebruiker hem zelf in Outlook kan zetten.

## Snelle check

Loop dit langs voordat het concept wordt aangemaakt:

- Snapt een niet-techneut elke zin?
- Staat de kern in de eerste zin?
- Is duidelijk wat de klant moet doen, als dat er is?
- Past de aanhef bij hoe de klant schrijft, en is je/u consequent?
- Is de tekst door `nettt-fix-writing-style` gegaan (geen em-dashes, rechte aanhalingstekens, geen AI-frasen)?
- Alleen de HTML-bouwstenen uit `references/html.md`, met witregels op de juiste plekken?
- Volledige handtekening met de juiste naam en het juiste e-mailadres?
- Concept, niet verstuurd?

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.

The Obsidian vault keeps its own copy of this skill in `.ai/skills/nettt-mail` (without this section). Apply every change to both copies so they stay the same.
