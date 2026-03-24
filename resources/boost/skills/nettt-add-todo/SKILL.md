---
name: nettt-add-todo
description: This skill create a todo for this project
license: MIT
metadata:
    author: Nettt
---

# Nettt add todo

Deze skill maakt een todo aan voor dit project. Dit werkt als volgt:

1. Gebruik de /plan modus
2. Bekijk de input en maak een plan
3. Schrijf de todo in het volgende format:
   - **Titel:** Een duidelijke titel als heading (`# Plan: ...`)
   - **Context:** Korte omschrijving van het probleem of de aanleiding (wat en waarom)
   - **Changes:** Gedetailleerde technische omschrijving per wijziging, inclusief bestandslocaties en code-voorbeelden
   - **Files Summary:** Tabel met alle betrokken bestanden en hun wijzigingen
   - **Implementation Order:** Genummerde volgorde voor implementatie
   - **Verification:** Stappen om te verifiëren dat de implementatie correct is
4. Schrijf de todo weg naar `@prompts/todo/YYYY-MM-DD_naam_van_todo.md`

