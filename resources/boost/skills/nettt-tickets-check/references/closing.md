# Closing

## Ticket comment

Internal (`tickets-add-comment-tool`, plain text), placed before completing the ticket. English, like the control tickets themselves.

```text
Control round <YYYY-MM-DD> by <reviewer>.

Result: <approved as built | approved after fixes>
Released in <version> (main <sha>), deployed via Envoyer at <time>, verified live.

Decisions:
- <question> -> <answer>

Fixes after review:
- <what> (<commit sha>)

Caveats:
- <anything accepted as-is, with the reason>

Check after go-live:
- <what, where, when> (or "nothing")
```

For a ticket that was not taken into the round: no comment and no completion. It stays open as it is; its reason is on the living page and in the wrap-up.

## Hours

1. Per ticket, call `tickets-complete-task-tool` with `employee` (the user running the round) and without `hours_confirmed`. Nothing is completed yet; collect estimate, registered hours and suggestion.
2. Put all tickets in one `AskUserQuestion` (control tickets and the main tickets waiting on them), with the suggestion per ticket. The user decides; the estimate is often too high for a review.
3. Per ticket, call again with the chosen `hours`, `hours_confirmed: true` and a short `description` (max 255 characters, e.g. `Control round: review, fixes, release 1.5.0, live check`).
4. Read the ticket back with `tickets-get-ticket-tool` to confirm it is completed.

## Client mail

Through `nettt-mail`, in Dutch, plain language for a non-technical reader. Read the client's latest mails first (`email-search-mails-tool` on the client's name or domain) to match greeting and je/u. Structure:

1. Greeting.
2. First sentence: the changes are live.
3. "Dit is er veranderd:" with a list per subject, what the client notices (form A or B from `nettt-mail`).
4. Particulars, only when they apply: a test order you placed, something the client will see once (a mail, a status), something that behaves differently than they might expect.
5. "Wat we nog van je nodig hebben:" with the open questions from the changelog's `Vragen` bullet, each concrete: what, where, when.
6. Closing line and signature.

Show the draft as plain text in the chat with the Outlook link. Changes go through `email-update-draft-tool` with the full HTML body, signature and logo reference included.
