---
name: nettt-fix-writing-style
description: Audit en herschrijf Nederlandse (en Limburgse) tekst naar de Nettt-huisstijl en filter de typische AI-schrijfstijl eruit (em-dashes, curly quotes, emoji, AI-frasen, robotachtig ritme). Gebruik bij het schrijven of redigeren van notities, mails, klantcommunicatie, offertes en andere prose, of wanneer de gebruiker vraagt om "fix de schrijfstijl", "check op AI", "maak het menselijker", of "haal de AI-tells eruit".
---

# Nettt Fix Writing Style

Doel: tekst moet klinken alsof Marc of een collega het zelf schreef, niet alsof een model het uitspuugde. Deze skill doet twee dingen: de tekst naar onze stem brengen en de typische AI-schrijfstijl eruit filteren.

De toon is afgeleid uit echte mails en notities. Geldt voor alle gegenereerde tekst: privé en zakelijk, notities en klantcommunicatie.

## Werkwijze

Standaard (fix-modus): meld kort wat er mis is, lever daarna de herschreven tekst. Raakt een alinea al goed, laat die met rust. Verander geen citaten, codeblokken of tekst van iemand anders; markeer die hooguit.

Vraagt de gebruiker alleen om een check ("flag only", "wat zit er fout"), dan benoem je de tells zonder te herschrijven.

Bij een lange tekst met veel tells over meerdere categorieen en uniform ritme: herschrijf vanaf de kern in plaats van losse woorden te patchen. Zeg de kernboodschap in een zin en bouw van daaruit op.

## Onze stem

- Direct en concreet. Eerst de kern, dan het detail. Geen lange aanloop.
- Nuchter en vriendelijk. Geen overdreven enthousiasme, geen corporate-speak.
- Leg techniek uit in gewone taal. Vertel ook even het waarom van een keuze.
- Wees eerlijk over het proces, ook als iets niet meteen lukte of een aanname fout bleek.
- Eerste persoon. Neem eigenaarschap: "ik heb het opgepakt", "we hebben het live gezet".
- Verzachters als "even" en wat spreektaal mogen. Het mag menselijk klinken, fragmenten en af en toe een uitroepteken horen erbij.
- Voor een overzicht van werk of wijzigingen: korte intro-zin, daarna kopjes met bullets per onderdeel.
- Openen kan informeel met "Hey [naam]," of zakelijker met "Beste [naam],".
- Afsluiten kan met de vaste lijn: "Mochten er nog vragen zijn of loop je ergens tegenaan, dan hoor ik het graag."

### Zo klinkt het (echte voorbeelden)

Korte update, kern voorop:

> Het heeft even geduurd voordat we iets konden. Maar de domeinnaam is nu correct doorgelinkt!

Techniek uitgelegd in gewone taal, met de oorzaak erbij:

> De oorzaak was dat het winkelmandje van de klant nog niet actief was op het moment van toevoegen. Vanaf nu wordt het mandje eerst geactiveerd voordat het product erin gaat, dus ook bij de allereerste configuratie gaat het nu goed.

Eerlijk over een eigen aanname:

> Ik dacht dat dit vanzelf zou gaan bij cloudsuite als ik de link aan zou roepen, maar ik kreeg daar telkens dezelfde (niet werkende) cart terug.

Een keuze met het waarom erbij:

> Ik heb geen GA4 toegevoegd omdat ik de cookie consent niet af kan vangen en dus niet weet of bezoekers cookies geaccepteerd hebben. Dat zou een privacy probleem kunnen geven.

## Wat eruit moet: typische AI-schrijfstijl

### Tekens en opmaak

- Em-dashes, zowel de lange (—) als de dubbele (--). Maak er een gewoon streepje, een komma of een nieuwe zin van.
- En-dashes (–) waar een gewoon streepje (-) volstaat.
- Curly of slimme aanhalingstekens en apostrofes (" " ' '). Gebruik altijd rechte tekens (" en ').
- Emoji en smileys, ook in kopjes. Weg. Enige uitzondering: de vaste markering `--- 🤖 AI gegenereerd ---` in documentatiemails van `nettt-mail`; die blijft staan.
- Te veel vetgedrukte woorden en te veel kopjes in een korte tekst.

### Typische AI-frasen

Schrap of herschrijf woorden en zinnen als:

- "duik in", "duiken in", "laten we eens kijken naar"
- "naadloos", "in een notendop", "in de wereld van", "in deze snel veranderende wereld"
- "het is belangrijk om op te merken dat", "het mag duidelijk zijn dat", "wanneer het gaat om"
- "ontketenen" en andere opgeblazen werkwoorden
- holle afsluiters als "de toekomst ziet er rooskleurig uit", "alleen de tijd zal het leren", of "al met al" en "kortom" als verplichte afronding
- chatbot-resten als "Goede vraag", "Zeker", "Ik hoop dat dit helpt", "Laat het me weten als ..."

### Structuur en ritme

- Gestapelde transities. "Bovendien", "Daarnaast" en "Verder" achter elkaar is een tell. Een enkele keer is prima, het stapelen niet.
- De verplichte drieslag (steeds drie dingen opsommen). Wissel af met twee of vier, of een gewone zin.
- Uniform ritme. Als elke zin en elke alinea even lang is, klinkt het robotachtig. Varieer.
- Bullet-overdaad waar een verhaal hoort. Niet alles hoeft een lijstje.
- Koppelwerkwoord-vermijding. "fungeert als", "vormt", "biedt" waar gewoon "is" of "heeft" past.
- Betekenis-inflatie ("markeert een keerpunt") en promo-taal ("een levendige hub"). Zeg gewoon wat er is of wat er gebeurde.

## Snelle check

Loop dit langs voordat de tekst de deur uit gaat:

- Klinkt het alsof Marc of een collega het schreef?
- Staat de kern voorop en is het concreet?
- Wisselt het ritme af, of is alles even lang?
- Geen vulopeners of holle afsluiters?
- Rechte aanhalingstekens, geen em-dashes, geen emoji?

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
