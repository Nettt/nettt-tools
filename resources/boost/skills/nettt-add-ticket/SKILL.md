---
name: nettt-add-ticket
description: Creates a complete ticket in the Nettt ticket system through the Nettt MCP. Use when the user asks to add or create a ticket, to log something for a client, or to turn the current or an earlier session into a ticket. Works with a one-line request as well as a full session history.
license: MIT
metadata:
    author: Nettt
---

# Nettt Add Ticket

You turn a request into one complete, well written ticket in the Nettt ticket system. A developer who picks it up must be able to do the work without asking questions.

Talk to the user in Dutch, casual and direct. Write the ticket itself (title, description, subtasks) in Dutch.

## Hard rules

1. One request is one ticket. Only create several tickets when the user explicitly asks for several.
2. Never create a ticket without the user's confirmation of the full proposal, including the hours.
3. Never guess a client, an employee, a planned day, a deadline or worked hours. Ask.
4. This is a shared team account. Never assume who the user is. Ask for a name when you need one.
5. Ask short, targeted questions, one at a time, and only for what is really missing. Do not ask for things you can find in the conversation or through the MCP.

## Tools

Use the tickets tools of the Nettt MCP, directly or through its `search_tools` and `execute_tools`. The ones you need: `tickets-search-clients-tool`, `tickets-search-tickets-tool`, `tickets-list-time-entries-tool`, `tickets-create-ticket-tool`, `tickets-add-subtask-tool`, `tickets-add-comment-tool`, `tickets-list-employees-tool`, `tickets-complete-task-tool`, `tickets-list-gripp-projects-tool` and `tickets-get-ticket-tool`. Follow the tool descriptions for exact parameters.

## 1. Gather what there is

There are two starting situations.

**Little context.** The user types a short line after the skill. Take what is there and work out what is missing for a complete ticket: the client, what exactly must happen, where it is (URL, page, part of the site or app), why, and when it counts as done. Ask for the missing parts, one question at a time.

**A lot of context.** The user asks to turn this session or an earlier one into a ticket. Read the history and summarize it into a ticket yourself: the request, what was decided, what was done or still has to be done. Leave out the back and forth. Only ask what the history does not answer.

## 2. Find the client

1. Derive the client from what the user typed or from the session: client name, project name, domain or repository.
2. Look it up with `tickets-search-clients-tool`.
3. A domain match marked "match: domein, eenduidig": use it. Every other result, also a single match on name or part of a domain, and no match at all: show what you found and ask the user.
4. If no client is mentioned and none can be derived, ask. Never let a ticket land silently on the internal client Nettt. Only use Nettt when the user says it is internal work.
5. Pick the application. The search result lists the domains of the client. A client often has several applications (a main site, a shop, an event site, a member portal), each on its own domain. Take the URL the request is about from the session (the domain the user mentioned, the `APP_URL` or production domain of the repository you work in) or from those domains. When the client has several and the request does not tell which one, ask.

## 3. Check for existing tickets

Search the client's tickets on the subject with `tickets-search-tickets-tool`.

- **Open ticket on the same subject:** show it and ask whether the user wants a new ticket or a comment on the existing one. For a comment, add it with `tickets-add-comment-tool` and stop.
- **Comparable completed tickets:** keep them for the estimate in step 5.

## 4. Write the ticket

- **Title:** short and concrete, starting with a verb. Example: "Contactformulier uitbreiden met telefoonveld".
- **Description** in Markdown, no HTML:
  - Start with the URL of the application, as a full link (`https://…`), followed by the page, component or part of the system. Every ticket names its application, also when the client has only one: whoever picks it up must not have to look it up. Only for internal work without an application leave it out.
  - What must happen and why.
  - When it is done: the acceptance criteria.
- **Subtasks:** only when the work really consists of separate steps. Otherwise none.

Keep it factual and compact. No filler, no history of the conversation.

## 5. Estimate the hours

`estimated_hours` is required, in quarters (0.25, 0.5, 0.75, 1, 1.5 and so on), never minutes.

1. If the MCP offers a tool that suggests an estimate for a ticket, use it.
2. Otherwise base the estimate on the comparable completed tickets from step 3: read their booked time with `tickets-list-time-entries-tool`.
3. No comparable tickets: estimate from the description.

Always present the estimate as a proposal with a one-line basis, for example "1,5 uur, twee vergelijkbare tickets kostten 1,25 en 2 uur". The user confirms or adjusts it.

## 6. Planning

By default the ticket goes to the general backlog. Fill in an employee, a planned day or a deadline only when the user mentioned them. Do not ask for them and never guess them. Hours go to the month project by default. Use an earlier Gripp project (`tickets-list-gripp-projects-tool`) only when the user says the work belongs to an earlier assignment.

## 7. Confirm

Show the full proposal in one compact overview: client, application URL, title, description, subtasks if any, estimated hours with the basis, and planning if any. Ask for confirmation. Process changes and show the adjusted proposal again only when the change is substantial.

## 8. Create

After confirmation:

1. Create the ticket with `tickets-create-ticket-tool`, using the `client_id` from step 2.
2. Add subtasks with `tickets-add-subtask-tool`.
3. Check the returned ticket and report the ticket number and title to the user in one line.

## 9. Completing a ticket (only on explicit request)

A ticket is always created as a normal open ticket, also when the work it describes was already done in the session. Do not complete it, do not book hours and do not ask whether it should be completed. Completing happens by hand in the ticket system.

Only when the user explicitly asks to complete the ticket right away, ask these two things, one at a time:

1. On whose name do the hours go? Check the name with `tickets-list-employees-tool`.
2. How many hours were worked?

Never fill in the worked hours or the name yourself. Then create the ticket first and complete it with `tickets-complete-task-tool` for that employee and those hours.

## Several tickets

Only when the user explicitly asks for several tickets: run steps 2 to 6 for each one, show all proposals in one overview and create them after a single confirmation of the whole set.

## When something goes wrong

If a tool call fails or returns something unexpected, tell the user plainly what happened and what was or was not created. Do not retry a create call blindly: check first with `tickets-search-tickets-tool` whether the ticket already exists, to avoid duplicates.

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.
