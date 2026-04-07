---
name: nettt-add-todo
description: This skill create a todo for this project
license: MIT
metadata:
    author: Nettt
---

# Nettt add todo

Deze skill maakt een todo aan voor dit project. Dit werkt als volgt:

1. **Controleer en maak indien nodig de directory structuur aan.** De todo's worden opgeslagen in een `prompts` directory in de root van het project met de volgende structuur:

   ```
   prompts/
     _finished/      # Alle afgeronde todo-documenten
       .gitkeep
     documentation/  # Alle benodigde info en context bij de todo's
       .gitkeep
     todo/           # De actuele/openstaande todo's
       .gitkeep
   ```

   Als deze structuur (of een van de subdirectories) nog niet bestaat, maak deze dan eerst aan. Elke directory moet een `.gitkeep` bestand bevatten zodat lege directories door git worden bijgehouden.

2. Gebruik de /plan modus
3. Bekijk de input en maak een plan
4. Schrijf de todo in het volgende format:
   - **Titel:** Een duidelijke titel als heading (`# Plan: ...`)
   - **Context:** Korte omschrijving van het probleem of de aanleiding (wat en waarom)
   - **Changes:** Gedetailleerde technische omschrijving per wijziging, inclusief bestandslocaties en code-voorbeelden
   - **Files Summary:** Tabel met alle betrokken bestanden en hun wijzigingen
   - **Implementation Order:** Genummerde volgorde voor implementatie
   - **Verification:** Stappen om te verifiëren dat de implementatie correct is
5. Schrijf de todo weg naar `prompts/todo/YYYY-MM-DD_naam_van_todo.md`

