---
name: nettt-documentation
description: Generates comprehensive project documentation for developers. Analyzes the entire codebase and produces a structured documentation folder with separate files per module, API integration, and core topic. Each section starts with a plain-language client overview followed by detailed developer documentation. Uses multiple agents for complex projects.
user-invocable: true
argument-hint: [output-directory]
allowed-tools: Bash, Read, Grep, Glob, Agent, Write, Edit
---

# Nettt Documentation Generator

Generate complete project documentation in English. Output goes into a `documentation/` directory (or the path provided via `$ARGUMENTS`) with separate files and subfolders per module and integration.

## Step 1: Detect project type

Read `composer.json` and determine the project type:

1. If `statamic/cms` is in `require` → **Statamic** project
2. If `filament/filament` is in `require` → **Laravel + Filament** project
3. If `laravel/nova` is in `require` → **Laravel + Nova** project
4. Otherwise → standard **Laravel** project

Store the detected type for use in all subsequent steps.

## Step 2: Gather project metadata

Read and analyze these files (skip any that don't exist):

- `composer.json` — project name, PHP version, dependencies
- `package.json` — frontend dependencies
- `.env.example` — all environment variables (including API credentials)
- `CLAUDE.md` — existing project documentation (primary source of truth for custom features and exceptions)
- `changelog.md` — version history
- Run `git describe --tags --abbrev=0 2>/dev/null` for current version
- Run `git log --oneline -20` for recent history

## Step 3: Discover modules

Detect all functional modules in the project. A "module" is a logical feature area of the application (e.g., webshop, portfolio, news, events, users).

### For Statamic projects:

- List collections in `content/collections/` — each collection is a potential module
- Read blueprints in `resources/blueprints/collections/` for structure
- List fieldsets in `resources/fieldsets/` for shared components
- Check `content/navigation/` for site structure
- Check `content/globals/` for global settings
- Check `content/taxonomies/` for taxonomy definitions
- Scan `app/Tags/` for custom Antlers tags (group with related modules)
- Scan `app/Services/` for business logic (group with related modules)

### For Laravel + Filament projects:

- List Resources in `app/Filament/Resources/` — each resource maps to a module
- List Models in `app/Models/` — group related models into modules
- Scan `app/Livewire/` for interactive components (group with related modules)
- Scan `app/Services/` for business logic (group with related modules)
- Scan `app/Http/Controllers/` for feature groups
- Read `database/migrations/` for database structure

### For Laravel + Nova projects:

- List Resources in `app/Nova/` — each resource maps to a module
- Same model/service/controller scanning as Filament

### For all project types:

- Scan `app/Jobs/`, `app/Listeners/`, `app/Console/Commands/` for background processes — assign to relevant modules
- Check `routes/web.php` and `routes/api.php` for endpoint groups

**Group related items into logical modules.** For example: `Product` model + `ProductResource` + `ProductService` + product views = module "Products". A module may contain sub-modules (e.g., Products module contains: product management, categories, inventory).

## Step 4: Discover API integrations

Scan the codebase for external API connections:

1. Grep for `Http::` / `Guzzle` / `curl_` / `new Client` in `app/`
2. Grep `.env.example` for keys containing `API`, `TOKEN`, `SECRET`, `KEY`, `ENDPOINT`, `WEBHOOK`
3. Check config files for external URLs or API configuration
4. Check `routes/api.php` for webhook endpoints

For each integration found, record:
- Name and purpose
- Which Service/class handles it
- Environment variables (credentials) from `.env.example`
- Endpoints used

## Step 5: Assess complexity

Score the project (1 point per criterion met):

- [ ] CLAUDE.md exists and has more than 200 lines
- [ ] More than 3 files in `app/Services/`
- [ ] More than 5 modules detected in Step 3
- [ ] More than 50 view files (`.blade.php` or `.antlers.html`)
- [ ] More than 2 API integrations detected in Step 4
- [ ] More than 5 Filament/Nova Resources OR more than 5 Statamic collections

**Score >= 3** → use **multi-agent mode** (Step 6b)
**Score < 3** → use **single-pass mode** (Step 6a)

## Step 6a: Single-pass mode (simple projects)

Write all documentation files sequentially. Follow the output structure defined in Step 7.

For each file:
1. Start with a `## Client Overview` section (2-3 sentences in plain language, no jargon)
2. Then write detailed developer documentation
3. Flag any exceptions, edge cases, or workarounds you find with a note — collect these for `special-cases.md`

Pay special attention to CLAUDE.md — scan it thoroughly for any mentions of workarounds, caveats, edge cases, cache strategies, special behavior, or conditional logic.

After writing all files, proceed to Step 7.

## Step 6b: Multi-agent mode (complex projects)

### Phase 1 — Orchestrator (you)

You are the orchestrator. Based on Steps 2-4, prepare work packages:

1. **Create the chapter plan**: List every file and subfolder that needs to be created
2. **Assign workers**: Group work into agent tasks:
   - **Worker "General"**: `README.md`, `architecture.md`, `configuration.md`, `deployment.md`, `development-workflow.md`
   - **Worker per module** (or group 2-3 small modules per worker): Full module documentation with subfolders
   - **Worker "API Integrations"**: All files in `api-integrations/`
   - **Worker "Admin Panel"**: `admin-panel/README.md`
3. **Prepare file lists**: For each worker, list the exact source files they need to read

### Phase 2 — Spawn worker agents (parallel where possible)

Spawn each worker using the Agent tool. Use this prompt template for each worker:

```
You are documenting [TOPIC] for the [PROJECT-NAME] project ([PROJECT-TYPE]).

## Your task
Write the documentation files listed below. Each file must start with a "## Client Overview" section (2-3 sentences in plain language for non-technical clients), followed by detailed developer documentation.

## Source files to read
[EXACT LIST OF FILES AND DIRECTORIES TO READ]

## Context from CLAUDE.md
[RELEVANT EXCERPTS FROM CLAUDE.md FOR THIS TOPIC]

## Files to create
[LIST OF OUTPUT FILES WITH PATHS RELATIVE TO documentation/]

## File format
Use markdown. Include code examples where helpful. Reference file paths relative to the project root.

## Important
- Flag any exceptions, edge cases, workarounds, or non-obvious behavior with "**Special Case:**" markers
- Do NOT create the files — return ALL content as a single response with clear `--- FILE: path/to/file.md ---` separators between files
- Be thorough but concise — document what IS, not what could be
```

**Important worker instructions:**
- Workers must NOT write files themselves — they return content that you (the orchestrator) will write
- Spawn independent workers in parallel using multiple Agent tool calls in one message
- Each worker should use the `sonnet` model for speed, unless the module is particularly complex

### Phase 3 — Spawn reviewer agent

After ALL workers complete, spawn a single reviewer agent:

```
You are reviewing project documentation for [PROJECT-NAME].

## Your task
Review the following documentation for quality and completeness.

## All documentation content
[CONCATENATED OUTPUT FROM ALL WORKERS]

## Original CLAUDE.md content
[FULL CLAUDE.md CONTENT]

## Checklist
1. Check that every Service, Model, Tag, Listener, Resource, and Command mentioned in CLAUDE.md appears somewhere in the documentation
2. Collect ALL items marked with "**Special Case:**" and compile them into a single `special-cases.md` file
3. Check for duplicate content across files — flag any
4. Check that cross-references between files are consistent
5. Verify the README.md table of contents matches the actual files
6. Flag any modules or integrations from CLAUDE.md that are NOT documented

## Output format
Return:
1. A list of issues found (if any), with the file path and what to fix
2. The complete content for `special-cases.md`
3. An updated `README.md` with correct table of contents and links
```

After the reviewer completes, apply fixes and write all files.

## Step 7: Write the documentation

Create the output directory structure. Default path: `documentation/` in the project root (or `$ARGUMENTS` if provided).

### Required structure:

```
documentation/
├── README.md                          # Project overview + table of contents with links
├── architecture.md                    # Tech stack, framework versions, packages, high-level structure
├── configuration.md                   # .env variables, config files, feature flags
├── deployment.md                      # Deployment process, server requirements, caching
├── development-workflow.md            # Dev commands, testing, code quality, git workflow
├── special-cases.md                   # ALL collected exceptions, edge cases, workarounds
│
├── api-integrations/                  # Only if integrations exist
│   ├── README.md                      # Overview of all integrations
│   └── [integration-name].md          # One file per integration
│
├── admin-panel/                       # Filament/Nova/Statamic CP
│   └── README.md                      # Panel configuration, customizations, permissions
│
└── [module-name]/                     # One folder per module
    ├── README.md                      # Module overview + links to sub-docs
    └── [sub-module].md                # One file per sub-component
```

### README.md format:

```markdown
# [Project Name] — Project Documentation

> Generated on [date] | Version [git tag] | Type: [Statamic/Laravel+Filament/Laravel+Nova]

## Client Overview
[3-5 sentences: what this application does, who it's for, key features]

## Table of Contents

### General
- [Architecture](architecture.md)
- [Configuration](configuration.md)
- [Deployment](deployment.md)
- [Development Workflow](development-workflow.md)
- [Special Cases & Exceptions](special-cases.md)

### Modules
- [Module Name](module-name/README.md) — short description
- ...

### API Integrations
- [Integration Name](api-integrations/integration-name.md) — short description
- ...

### Admin Panel
- [Admin Panel](admin-panel/README.md)
```

### API integration file format:

```markdown
# [Integration Name]

## Client Overview
[What this integration does for the client, in plain language]

## Credentials

| Variable | Description | Example |
|----------|-------------|---------|
| `VARIABLE_NAME` | What it's for | `example-value` |

## Endpoints

| Method | URL | Purpose |
|--------|-----|---------|
| GET | `/api/...` | ... |

## Implementation
- **Service:** `app/Services/ExampleService.php`
- **Config:** `config/services.php` → `example` key

[Technical details: how data flows, error handling, retry logic]

## Special Cases
[Rate limits, known issues, workarounds]
```

### Module README.md format:

```markdown
# [Module Name]

## Client Overview
[What this module does for the end user, in plain language]

## Overview
| Component | Path |
|-----------|------|
| Model | `app/Models/Example.php` |
| Resource | `app/Filament/Resources/ExampleResource.php` |
| Service | `app/Services/ExampleService.php` |
| Views | `resources/views/example/` |

## Sub-components
- [Sub-component](sub-component.md) — short description
- ...

## Special Cases
[Module-wide exceptions, if any]
```

### Module sub-component file format:

```markdown
# [Sub-component Name]

## Client Overview
[Brief explanation for the client]

## Technical Structure
[Models, relationships, database structure, blueprints]

## Functionality
[What it does, how it works, code examples]

## Configuration
[Relevant config/env variables]

## Special Cases
[Edge cases, workarounds, exceptions]
```

## Step 8: Report completion

Tell the user:
- The full directory tree of generated documentation
- Number of modules documented
- Number of API integrations documented
- Whether multi-agent or single-pass mode was used
- Any warnings (missing CLAUDE.md, empty modules, undocumented items found by reviewer)

## Important notes

- CLAUDE.md is the **primary source of truth** for custom features, exceptions, and architecture decisions. Always read it first and cross-reference findings against actual code.
- When documenting API credentials, use values from `.env.example` — NEVER read or expose actual `.env` values.
- Do not document standard Laravel/Statamic/Filament/Nova behavior — focus on what is **custom or project-specific**.
- Every "Special Case" found anywhere should be duplicated into `special-cases.md` with a reference to where it applies.
- If the `documentation/` directory already exists, read existing files first and update them rather than overwriting blindly. Preserve any manually added content.
- Create directories with `mkdir -p` before writing files.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
