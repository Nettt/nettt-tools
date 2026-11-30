# Closing

## Ticket comment

Internal (`tickets-add-comment-tool`, plain text), placed before completing the ticket. English, like the control tickets themselves.

```text
Delivered <YYYY-MM-DD> by <user>.

Review: <_bestanden/controle/<ticket>/rapport.md, verdict | confirmed by <user>>
Released in <version> (main <sha>), deployed <via Envoyer at <time> | via FTP upload (vm05) at <time>>, verified live.

Decisions:
- <question> -> <answer>   (or "none")

Caveats:
- <anything accepted as-is, with the reason>

Check after go-live:
- <what, where, when> (or "nothing")
```

For a ticket that was not taken into the round, still needs review or was sent back: no completion. It stays open; its reason is on the living page and in the wrap-up. A ticket sent back from the spec gate gets a comment with the blocking problem only when the user agreed to it.

## Hours

1. Per ticket, call `tickets-complete-task-tool` with `employee` (the user running the round) and without `hours_confirmed`. Nothing is completed yet; collect estimate, registered hours and suggestion.
2. Put all tickets in one `AskUserQuestion` (the round's tickets and the main tickets waiting on them), with the suggestion per ticket. The user decides; the estimate is often too high for a delivery.
3. Per ticket, call again with the chosen `hours`, `hours_confirmed: true` and a short `description` (max 255 characters, e.g. `Delivery: spec check, release 1.5.0, live check, client mail`).
4. Read the ticket back with `tickets-get-ticket-tool` to confirm it is completed.

## Client mail

Through `nettt-mail`, in Dutch, plain language for a non-technical reader. Start from the "Voor de klant" section of each review report when present; it was written for this mail. Read the client's latest mails first (`email-search-mails-tool` on the client's name or domain) to match greeting and je/u. Structure:

1. Greeting.
2. First sentence: the changes are live.
3. "Dit is er veranderd:" with a list per subject: what the client notices and where to find it (form A or B from `nettt-mail`).
4. For anything the client has to use themselves (a CP task, a new form, a setting): how it works, step by step.
5. Particulars, only when they apply: a test order you placed, something the client will see once (a mail, a status), something that behaves differently than they might expect.
6. "Wat we nog van je nodig hebben:" with the open questions from the changelog's `Vragen` bullet, each concrete: what, where, when.
7. Closing line and signature.

No technique and no internal matters (branches, reviews, servers). Show the draft as plain text in the chat with the Outlook link. Never send it. Changes go through `email-update-draft-tool` with the full HTML body, signature and logo reference included.
