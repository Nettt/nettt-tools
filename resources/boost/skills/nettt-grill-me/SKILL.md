---
name: nettt-grill-me
description: Interview the user relentlessly about a plan or design to turn a rough prompt into the strongest possible plan. Use when the user wants to stress-test or pressure-cook a plan before building, or uses any 'grill me' / 'grill' trigger phrase.
license: MIT
metadata:
    author: Nettt
    source: https://github.com/mattpocock/skills/blob/main/skills/productivity/grilling/SKILL.md
---

# Nettt Grill Me

> Based on [mattpocock/skills — productivity/grilling](https://github.com/mattpocock/skills/blob/main/skills/productivity/grilling/SKILL.md).

Interview me relentlessly about every aspect of this plan until we reach a shared understanding. Walk down each branch of the design tree, resolving dependencies between decisions one-by-one. For each question, provide your recommended answer.

Ask the questions one at a time, waiting for feedback on each question before continuing. Asking multiple questions at once is bewildering.

If a question can be answered by exploring the codebase, explore the codebase instead.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
