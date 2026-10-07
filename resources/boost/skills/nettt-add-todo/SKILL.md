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

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
