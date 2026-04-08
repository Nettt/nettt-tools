---
name: nettt-add-todo
description: This skill creates a todo for this project
license: MIT
metadata:
    author: Nettt
---

# Nettt add todo

This skill creates a todo for this project. It works as follows:

1. **Check and, if needed, create the directory structure.** Todos are stored in a `prompts` directory in the project root with the following structure:

   ```
   prompts/
     _finished/      # All finished todo documents
       .gitkeep
     documentation/  # All required info and context for the todos
       .gitkeep
     todo/           # The current/open todos
       .gitkeep
   ```

   If this structure (or any of the subdirectories) does not yet exist, create it first. Each directory must contain a `.gitkeep` file so that empty directories are tracked by git.

2. Use /plan mode
3. Review the input and create a plan
4. Write the todo in the following format:
   - **Title:** A clear title as a heading (`# Plan: ...`)
   - **Context:** Short description of the problem or motivation (what and why)
   - **Changes:** Detailed technical description per change, including file locations and code examples
   - **Files Summary:** Table with all affected files and their changes
   - **Implementation Order:** Numbered order for implementation
   - **Verification:** Steps to verify that the implementation is correct
5. Write the todo to `prompts/todo/YYYY-MM-DD_name_of_todo.md`
