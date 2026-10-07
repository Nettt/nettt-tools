---
name: nettt-php-guidelines
description: Nettt-specific PHP and Laravel conventions that extend the Spatie guidelines. These guidelines ensure consistency across all Nettt projects.
metadata:
author: Nettt
tags: php, laravel, nettt, coding standards
---

## Foundation

This skill builds upon the **spatie-laravel-php-standards** skill. Follow the Spatie guidelines as the foundation first, then apply the Nettt-specific conventions below.

> **Important:** Always use the `spatie-laravel-php-standards` skill as the basis for all PHP/Laravel code.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
