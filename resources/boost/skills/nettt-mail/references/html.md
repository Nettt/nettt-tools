# HTML-bouwstenen Nettt-mail

Afgeleid van de voorbeeldmail die Marc op 9 oktober 2026 in Outlook opmaakte. Neem de stijlen letterlijk over. Outlook zet `<p>`-tags en kopjes om naar eigen marges, en dan klopt de regelafstand niet meer. Daarom bestaat alles uit losse `<div>`'s.

Vervang alleen de tekst tussen de tags. Escape `&`, `<` en `>` in de tekst als `&amp;`, `&lt;` en `&gt;`.

## Alinea

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Tekst van de alinea.</div>
```

## Witregel

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
```

Witregels staan na de aanhef, tussen alinea's, voor en na een opsomming en voor de handtekening. Nooit twee witregels achter elkaar.

## Opsomming vorm A: vette kop met uitleg eronder

Voor punten met een zin of meer uitleg. Elk punt behalve het laatste eindigt met een witregel-`<div>` binnen de `<li>`.

```html
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop van punt 1</b></div><div>Uitleg bij punt 1.</div><div><br></div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop van punt 2</b></div><div>Uitleg bij punt 2.</div><div><br></div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop van het laatste punt</b></div><div>Uitleg bij het laatste punt.</div></li>
</ul>
```

## Opsomming vorm B: vette kop met dubbele punt

Voor korte punten. Geen witregels tussen de punten. De spatie na de dubbele punt staat binnen de `<b>`.

```html
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop: </b>korte tekst.</div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop: </b>korte tekst.</div></li>
</ul>
```

Een punt zonder kop mag ook in vorm B: `<div>Alleen tekst.</div>` binnen de `<li>`.

## Afbeelding

Voor een screenshot, zie "Afbeeldingen in een mail" in `SKILL.md`. Maximaal 620 pixels breed, met `width` en `height` in de juiste verhouding. Binnen een `<li>` staat de afbeelding in een eigen `<div>`, met een witregel-`<div>` ervoor en erna.

```html
<div><img src="cid:stap-1" alt="Korte beschrijving van de afbeelding" width="620" height="400" style="width: 620px; height: 400px;"></div>
```

## Handtekening

Vervang `{NAAM}` en `{EMAIL}` met de gegevens van de afzender (zie "Afzender" in `SKILL.md`). Telefoonnummer, adres en logo zijn voor iedereen gelijk. Het logo verwijst naar `cid:nettt-logo`: de MCP stuurt die afbeelding automatisch mee bij het aanmaken van het concept.

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm;">Met vriendelijke groet,</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm 0cm 12pt;">{NAAM}</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm;"><img src="cid:nettt-logo" alt="Nettt Interactieve Media" width="117" height="52" style="width: 117px; height: 52px;"></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;">&nbsp;</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;"><span style="color: black;"><b>Nettt Interactieve Media</b><br>Stationsweg 84<br>6075 CD Herkenbosch<br>&nbsp;<br>T. </span><a href="tel:+31475358905" style="color: rgb(0, 120, 215);">+31 (0)475 35 89 05</a><span style="color: black;"><br>E. </span><a href="mailto:{EMAIL}" style="color: rgb(41, 141, 190);">{EMAIL}</a></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;"><br><a href="https://www.nettt.nl/" style="color: rgb(41, 141, 190);">www.nettt.nl</a></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;">&nbsp;</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm; margin-bottom: 12pt;"><span style="color: black;">Op al onze diensten en services zijn de </span><a href="https://www.nettt.nl/assets/nldigital-voorwaarden-nl.pdf" style="color: rgb(5, 99, 193);">NLdigital Voorwaarden</a><span style="color: black;"> van toepassing.</span></div>
```

## Volledig voorbeeld

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Beste Marc,</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Vandaag hebben we een paar aanpassingen gedaan aan je website.</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Dit hebben we gedaan:</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Contactformulier aangepast</b></div><div>Het formulier stuurt nu ook een bevestiging naar de bezoeker.</div><div><br></div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Foto's op de homepage</b></div><div>Die laden nu sneller, vooral op de telefoon.</div></li>
</ul>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">En verder:</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Footer: </b>het telefoonnummer is bijgewerkt.</div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Nieuws: </b>de datum staat nu boven elk bericht.</div></li>
</ul>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Mocht je nog vragen of opmerkingen hebben, dan horen we het graag.</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm;">Met vriendelijke groet,</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm 0cm 12pt;">Marc Hensen</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(33, 33, 33); margin: 0cm;"><img src="cid:nettt-logo" alt="Nettt Interactieve Media" width="117" height="52" style="width: 117px; height: 52px;"></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;">&nbsp;</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;"><span style="color: black;"><b>Nettt Interactieve Media</b><br>Stationsweg 84<br>6075 CD Herkenbosch<br>&nbsp;<br>T. </span><a href="tel:+31475358905" style="color: rgb(0, 120, 215);">+31 (0)475 35 89 05</a><span style="color: black;"><br>E. </span><a href="mailto:marc@nettt.nl" style="color: rgb(41, 141, 190);">marc@nettt.nl</a></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;"><br><a href="https://www.nettt.nl/" style="color: rgb(41, 141, 190);">www.nettt.nl</a></div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm;">&nbsp;</div>
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 9pt; margin: 0cm; margin-bottom: 12pt;"><span style="color: black;">Op al onze diensten en services zijn de </span><a href="https://www.nettt.nl/assets/nldigital-voorwaarden-nl.pdf" style="color: rgb(5, 99, 193);">NLdigital Voorwaarden</a><span style="color: black;"> van toepassing.</span></div>
```
