# HTML building blocks for Nettt emails

Derived from the example email Marc formatted in Outlook on 9 October 2026. Copy the styles literally. Outlook converts `<p>` tags and headings to its own margins, which breaks the line spacing. That is why everything consists of separate `<div>` elements.

Only replace the text between the tags. Escape `&`, `<` and `>` in the text as `&amp;`, `&lt;` and `&gt;`.

## Paragraph

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);">Paragraph text.</div>
```

## Blank line

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><br></div>
```

Blank lines go after the greeting, between paragraphs, before and after a list and before the signature. Never two blank lines in a row.

## List form A: bold heading with explanation below

For items with a sentence or more of explanation. Every item except the last ends with a blank-line `<div>` inside the `<li>`.

```html
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Heading of item 1</b></div><div>Explanation of item 1.</div><div><br></div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Heading of item 2</b></div><div>Explanation of item 2.</div><div><br></div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Heading of the last item</b></div><div>Explanation of the last item.</div></li>
</ul>
```

## List form B: bold heading with colon

For short items. No blank lines between items. The space after the colon goes inside the `<b>`.

```html
<ul style="margin-top: 0px; margin-bottom: 0px; list-style-type: disc;">
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop: </b>korte tekst.</div></li>
<li style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0); margin-top: 0px; margin-bottom: 0px;"><div><b>Kop: </b>korte tekst.</div></li>
</ul>
```

An item without a heading is also allowed in form B: `<div>Text only.</div>` inside the `<li>`.

## Image

For a screenshot, see "Images in an email" in `SKILL.md`. At most 620 pixels wide, with `width` and `height` in the correct ratio. Inside an `<li>` the image goes in its own `<div>`, with a blank-line `<div>` before and after it.

```html
<div><img src="cid:step-1" alt="Korte beschrijving van de afbeelding" width="620" height="400" style="width: 620px; height: 400px;"></div>
```

## AI marker

Only in documentation emails (see "Documentation emails" in `SKILL.md`). The same bold line goes twice: once directly before the documentation and once directly after it, before the closing line, so it marks the AI-written block on both sides. Blank-line `<div>` before and after each marker. The robot is written as the entity `&#129302;`, so it survives every step between the MCP and Outlook.

```html
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 11pt; color: rgb(0, 0, 0);"><b>--- &#129302; AI gegenereerd ---</b></div>
```

## Signature

Replace `{NAAM}` and `{EMAIL}` with the sender's details (see "Sender" in `SKILL.md`). Phone number, address and logo are the same for everyone. The logo references `cid:nettt-logo`: the MCP sends that image automatically when the draft is created.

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

## Full example

The email copy stays Dutch, because the emails are written in Dutch.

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
