---
name: nettt-gitdeploy-vm05
description: Verzamelt alle wijzigingen sinds de laatste release in een /deploy map in de project root, klaar om via FTP naar de server te uploaden. Gebruik deze skill wanneer de gebruiker vraagt om een deploy bundel, FTP upload package, of wijzigingen sinds de laatste release wil verzamelen.
---

# Nettt Gitdeploy (vm05)

Deze skill bundelt het `gitdeploy.sh` script en gebruikt het om alle wijzigingen sinds de laatste release te verzamelen in een `deploy/` map in de project root. Handig voor (oudere) projecten zonder geautomatiseerde deployment, waarbij wijzigingen handmatig via FTP geüpload moeten worden.

## Wanneer deze skill gebruiken

- De gebruiker vraagt om een "deploy", "deploy bundel", of "FTP package"
- De gebruiker wil "wijzigingen sinds de laatste release verzamelen"
- De gebruiker wil bestanden klaarzetten om handmatig naar een server te uploaden

## Stappen

### Stap 1: Controleer op niet-gecommitte wijzigingen

1. Voer `git status` uit om te controleren of er nog niet-gecommitte wijzigingen zijn.
2. Als er nog openstaande wijzigingen zijn:
   - Meld dit aan de gebruiker.
   - Roep de `/nettt-commit` skill aan om alle wijzigingen eerst te committen en te pushen.
   - Wacht tot de commit is afgerond voordat je verder gaat.
3. Pas daarna ga je door naar de volgende stap — anders worden niet-gecommitte wijzigingen niet meegenomen in de deploy bundel.

### Stap 2: Bepaal de basis (laatste release)

1. Haal de laatste release tag op:
   ```bash
   git describe --tags --abbrev=0
   ```
2. Als er geen tag bestaat, vraag de gebruiker om een commit/tag/branch op te geven.
3. Bevestig met de gebruiker welke basis gebruikt wordt vóór je verder gaat.

### Stap 3: Ruim oud `gitdeploy.sh` script op

1. Controleer of er een `gitdeploy.sh` (of `git-deploy.sh`) bestand in de project root staat.
2. Als dit het geval is: verwijder het bestand. Het gebundelde script in de skill is de canonieke versie en een losse kopie in de root is overbodig en raakt mogelijk verouderd.
3. Meld aan de gebruiker welk bestand is verwijderd.

### Stap 4: Zorg dat `/deploy` in `.gitignore` staat

1. Lees `.gitignore` in de project root.
2. Controleer of `/deploy` (of een equivalent zoals `deploy/`) al uitgesloten is.
3. Zo niet, voeg een regel toe:
   ```
   /deploy
   ```
4. Als er nog geen `.gitignore` bestaat, maak deze aan met deze regel.

### Stap 5: Voer het gitdeploy script uit

1. Het script is gebundeld bij deze skill onder `scripts/gitdeploy.sh`.
2. Maak het script uitvoerbaar en voer het uit vanuit de project root, met de release tag als argument:
   ```bash
   bash .ai/skills/nettt-gitdeploy-vm05/scripts/gitdeploy.sh <release-tag>
   ```
3. Het script maakt een `deploy/` map in de huidige werkdirectory met:
   - Alle gewijzigde/toegevoegde bestanden (mapstructuur behouden)
   - `deleted.txt` met verwijderde paden (handmatig verwijderen via FTP)
   - `renames.txt` met hernoemde bestanden (oude paden blijven op server staan)

### Stap 6: Rapporteer aan de gebruiker

1. Toon hoeveel bestanden zijn gekopieerd.
2. Wijs op `deleted.txt` en `renames.txt` als deze bestaan — de gebruiker moet die paden handmatig op de server opruimen.
3. Bevestig dat de inhoud van `deploy/` klaar is om via FTP te uploaden.

## Belangrijke opmerkingen

- Het script leegt de `deploy/` map automatisch als deze al bestaat.
- Verwijderde en hernoemde bestanden worden **niet** automatisch op de server verwijderd — alleen gerapporteerd in `deleted.txt` / `renames.txt`.
- Voer het script altijd uit vanuit de project root, niet vanuit een subdirectory.
- Voorkom dat de `deploy/` map per ongeluk gecommit wordt — daarom is stap 2 (`.gitignore`) verplicht.
