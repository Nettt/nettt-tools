# Developmentcontrole {Project} - {datum}

**Omgeving:** lokaal `{local url}` (commit `{sha}`), security-probe in stap 9, full-page cache tijdelijk aan in stap 10
**Bronnen:** {plan van aanpak / PvE / briefing}, {ontwerpbestanden}
**Screenshots:** `{pad naar index.html}` (niet in git)

## Oordeel

| Onderdeel | Oordeel | Kern |
| --- | --- | --- |
| Plan van aanpak | GO / NO-GO | ... |
| Techniek | GO / NO-GO | ... |
| Ontwerp | GO / NO-GO | ... |
| Toegankelijkheid (WCAG 2.2 AA) | GO / NO-GO | ... |
| Screenshots en responsive | GO / NO-GO | ... |
| Documentatie | GO / NO-GO | ... |
| SEO en GEO | GO / NO-GO | ... |
| Beveiliging | GO / NO-GO | ... |
| Full-page cache | GO / NO-GO | ... |

**Totaal: GO / NO-GO** - één zin waarom.

## Bevindingen

| ID | Onderdeel | Ernst | Bevinding | Waar | Status |
| --- | --- | --- | --- | --- | --- |
| TD-01 | Techniek | hoog | ... | `pad:regel` of URL | gefixt / voorstel / klantactie / bekend |

Ernst: **hoog** blokkeert oplevering of lancering, **middel** voor lancering oplossen, **laag** verbetering.

## Plan van aanpak

Tabel `Eis | Bron | Status | Bewijs` en de belangrijkste gaten.

## Ontwerp en responsive

Per pagina de afwijkingen, daarna de responsive punten.

## Beveiliging

Wat er is aangevallen (aantal pagina's, invoervelden en formulieren, marker van de probe) en de uitkomst per onderdeel: XSS per context (HTML-tekst, attribuut, JavaScript), opgeslagen invoer, CSRF, open redirects, blootgestelde bestanden, foutpagina's, headers en cookies, autorisatie, uploads, rate limiting, SQL-injectie. Per bevinding: bewezen in de browser of alleen onversleuteld teruggekomen. Daarna wat handmatig is gecontroleerd en wat niet kon (bijvoorbeeld geen tweede account), en wat alleen lokaal gemeten is en op live gecontroleerd moet worden.

## Full-page cache

Pagina's met een formulier en hun uitsluiting, resultaat van de verzendtest per formulier, en wat er gecachet werd en wat niet.

## Gefixt in deze ronde

- TD-xx: wat er veranderd is en welke test het bewaakt.

## Voorstellen (keuze van Nettt of klant)

- TD-xx: voorstel, met de afweging.

## Klantacties

- Wat de klant moet aanleveren of beslissen.

## Bekend en geaccepteerd

- Afwijkingen die eerder zijn geaccepteerd, met datum.
