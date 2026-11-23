---
name: nettt-mail
description: Draft an email from Nettt (to a client, supplier or colleague) in the standard Nettt layout and writing style and save it as a draft in Outlook. Use for "schrijf een mail", "mail naar [klant]", "beantwoord deze mail", "stuur [klant] een update", "laat [klant] weten dat ...", "maak een concept", or whenever a client needs an update after finished work. Writes in plain language for non-technical clients and always applies nettt-fix-writing-style.
---

# Nettt Mail

Goal: an email that sounds as if a Nettt colleague typed it, that a client without technical knowledge understands in one read, and that looks in Outlook exactly like our own emails.

The emails themselves are written in Dutch. Dutch text quoted in this skill is literal email copy and stays Dutch.

Three things make a Nettt email:

1. **Plain language.** Most clients are not technical. Write about what they notice, not about how it works.
2. **Our writing style.** The skill `nettt-fix-writing-style` belongs to this skill and is a fixed step.
3. **Our layout.** Fixed HTML building blocks, see `references/html.md`. The layout is essential; do not deviate from it.

## Workflow

1. **Determine the sender.** See "Sender" below. If you are unsure who sends the email, ask before you write anything.
2. **Gather context.**
   - Reply to an email: find the email in the sender's mailbox and read the email and thread with `email-get-mail-tool`. Note how the client writes (greeting, je/u, tone).
   - Update about work: collect what was done. In a project, check `changelog.md`, `git log` or the ticket. In the vault, check the client folder.
   - If something essential is missing (who it goes to, what the client must know or do), ask a targeted question. Do not guess.
3. **Write the text** following the rules below. If the email needs documentation or a longer explanation, follow "Documentation emails" as well.
4. **Run the text through `nettt-fix-writing-style`.** Always, even for short emails. Invoke the skill and apply the result.
5. **Put the text in the HTML building blocks** from `references/html.md`, including the signature with logo.
6. **Create a draft in the sender's mailbox** (see "Creating the draft"). The logo is included automatically. Never send.
7. **Show in the chat:** sender, subject, recipients (to/cc), the email text as plain text and the Outlook link.

## Sender

The email goes out on behalf of one of these colleagues. The sender determines the name in the signature, the email address in the signature and the mailbox where the draft is created.

| Sender | Name in signature | Mailbox and email address |
|---|---|---|
| Marc | Marc Hensen | `marc@nettt.nl` |
| Cas | Cas Heynen | `cas@nettt.nl` |
| Kevin | Kevin Janssen | `kevin@nettt.nl` |
| Chantal | Chantal Hensen | `chantal@nettt.nl` |

How to determine who it is:

1. **Named in the request.** "Mail namens Cas", "Kevin wil de klant laten weten dat ...", "antwoord vanuit Chantal": that person is the sender.
2. **A reply to an email.** The sender is the person the email was addressed to, if that is one of the colleagues in the table.
3. **Nobody named.** Then it is the user of this session. Get it from `git config user.email` or the user's profile and look it up in the table.
4. **In doubt, or a sender who is not in the table.** Ask. Never guess, because the draft ends up in that person's mailbox.

Write the email in the sender's voice as well: `ik` means the sender, not the user making the request.

## Writing for a non-technical reader

Test every sentence: would the owner of a bakery understand this without googling?

- **Describe the effect, not the technology.** Say what the client sees or notices.
- **Leave out pure background work.** Do not mention updates, code cleanup, tests and server work, unless the client asked about them or notices something.
- **No jargon and no abbreviations.** If a term really has to stay (for example because the client used it), explain it in a few words.
- **Short sentences, one topic per paragraph.**
- **Does the client have to do something?** Say so clearly and concretely, in its own paragraph: what, where and when.
- **Match the level to the recipient.** A colleague or the client's IT partner may get technical terms. The contact person at the client may not.

| Technical | Write it like this |
|---|---|
| cache geleegd | je ziet nu direct de nieuwste versie van de pagina |
| bug in de checkout gefixt | afrekenen werkt weer zoals het hoort |
| DNS-records aangepast | je domeinnaam verwijst nu naar de nieuwe website |
| SSL-certificaat vernieuwd | de website is weer veilig bereikbaar (het slotje in de adresbalk) |
| Livewire-component / migratie / deploy | leave out, or describe what changed for the client |
| responsive gemaakt | ziet er nu ook goed uit op de telefoon |
| in het CMS | in het beheer van je website |
| redirect ingesteld | de oude link stuurt bezoekers nu door naar de nieuwe pagina |

## Tone

- **Greeting: follow the client's tone.** If the client writes informally or we already know each other: `Hey [voornaam],`. New client, first contact or a formal sender: `Beste [naam],`. If in doubt, use `Beste`. Multiple recipients: `Hey Brecht en Sanne,`.
- **Je or u:** `je` by default. If the client uses `u`, use `u` as well, consistently throughout the email.
- **We or ik:** write work and agreements on behalf of Nettt with `we` ("we hebben het live gezet"). Use `ik` only when it is really about the sender ("ik bel je morgen even").
- **Standard closing line:** `Mocht je nog vragen of opmerkingen hebben, dan horen we het graag.` Leave it out for a very short reply of one or two sentences ("We pakken het snel op!").
- **Length:** as short as possible. A confirmation is one sentence. Do not repeat what the client wrote.

## Structure

1. Greeting
2. The core in the first sentence: what happened, or what you want from the client
3. Explanation in short paragraphs
4. List for multiple items or tasks (see below)
5. What the client has to do, if anything
6. Closing line
7. Signature

No headings in an email. For two groups of items, put a short introductory sentence above each list ("Dit hebben we gedaan:", "Wat we nog van je nodig hebben:"). No tables; if there really is a list of data, send it as an attachment.

### Lists

Two forms, chosen by how much text each item has:

- **Form A, bold heading with explanation below.** For tasks that need a sentence or more of explanation. A blank line goes between items.
- **Form B, bold heading with colon and text on the same line.** For short items. No blank lines between them.

The HTML for both forms is in `references/html.md`.

## Documentation emails

Use this format whenever a task or finished job needs documentation or a longer explanation: how the client uses a new feature, step-by-step instructions for the admin, how something works now. A short update or a reply does not need it.

Fixed structure:

1. **Greeting**, as usual.
2. **Short intro in the sender's own voice.** Two or three sentences the sender could have typed themselves: what was done and why the explanation follows. Plain and personal, no AI tone. For example: `De nieuwe vacaturepagina staat live. Omdat je er straks zelf mee aan de slag gaat, heb ik de uitleg op een rij gezet.`
3. **One sentence saying AI wrote the explanation below.** For example: `De uitleg hieronder is door AI geschreven en door ons nagekeken.` Only write "nagekeken" if the sender actually reviews the draft before sending, which they always do because we only create drafts.
4. **The opening AI marker** `--- 🤖 AI gegenereerd ---`, bold, on its own line.
5. **The documentation itself** (see below).
6. **The closing AI marker**, the same bold line again, so the two markers enclose the AI-written block.
7. **The usual ending:** closing line and the full signature, exactly as in every other email.

Both markers stand on their own line with a blank line before and after, and use the HTML building block "AI marker" in `references/html.md`. They are the only place an emoji is allowed in a Nettt email; `nettt-fix-writing-style` must leave them alone.

The documentation part:

- **Jip-en-Janneketaal.** Even simpler than the rest of the email. Write for someone who has never seen the admin before: short sentences, one action per sentence, name buttons and menu items exactly as they appear on screen. Bold is only for list headings, so put the literal label between straight quotes: klik op "Opslaan".
- **Steps as a list in form A.** The bold heading is the step (`Stap 1: open het beheer`), the explanation below says what to do and what the client then sees.
- **Always screenshots.** Every step the client has to perform gets a screenshot directly below its explanation, showing exactly where to click or what to fill in. A general explanation without steps gets at least one screenshot of the result. Make the screenshots yourself (see "Making screenshots"); never ask the user for them and never leave a placeholder.
- **Start from what the client wants to achieve**, not from how the system is built. "Een nieuwe vacature plaatsen", not "het vacature-model".
- **End the documentation with what to do if it goes wrong**: who to contact. Keep it to one sentence.

### Making screenshots

- Take them from the live or test environment the client actually uses, logged in with a role that sees what the client sees. Use the browser tooling (Claude in Chrome by default). Save the PNG files in the scratchpad or `~/Herd/<project>/_bestanden/`, never in the vault.
- Show only the relevant part of the screen. Crop with `sips --cropToHeightWidth` or take an element screenshot.
- No passwords, tokens, personal data of other people or data of other clients in view. If they cannot be avoided, pick another page or record.
- Scale large files down before adding them: `sips --resampleWidth 1240 file.png`. In the HTML the image is shown at 620 pixels wide (see the "Image" building block), so it stays sharp on retina screens.
- Add them to the draft with the procedure in "Images in an email".

## Subject line

Short and concrete, so the client can find the email later: `Aanpassingen website 9 oktober`, `Graag controleren: nieuwe producten op de website`. For a reply, keep the subject of the thread.

## Layout

The layout is essential. Use **only** the building blocks from `references/html.md` and copy the styles literally. The main rules:

- Every paragraph is its own `<div>` with Arial 11pt
- A blank line is a separate `<div>` with only `<br>`
- Blank line after the greeting, between paragraphs, before and after a list, and before the signature
- Never `<p>`, `<h1>` to `<h6>`, `<table>`, `<hr>` or custom CSS classes
- Bold (`<b>`) only for the heading of a list item, not in running text

## Signature

Always the full Nettt signature from `references/html.md`, also on replies. Fill in:

- **Name:** the sender's name from the table under "Sender".
- **Email address:** the sender's mailbox, the same one the draft is created in.

The Nettt logo always belongs in the signature, below the name. In the HTML it is `<img src="cid:nettt-logo">`. The MCP sends the file itself automatically as soon as the body references `cid:nettt-logo` (see "Creating the draft").

## Creating the draft

Uses the mail tools of the Nettt MCP (`nettt-mcp-tools`). Pass `mailbox` with the sender's mailbox on every call, even if it is the default mailbox. The draft then lands in the sender's Concepten folder, and the sender sends it from Outlook.

- **New email:** `email-create-draft-tool` with `mailbox`, `to`, `cc`, `subject` and the HTML as `body`.
- **Reply:** `email-create-reply-draft-tool` with the `id` of the email you reply to. That `id` belongs to the mailbox: find the email in the sender's mailbox (`email-search-mails-tool` or `email-recent-mails-tool` with `mailbox`), not in the user's. Set `reply_all` if more people in the thread should get the reply. If in doubt, ask. If someone who is not in the thread must be in cc, add them afterwards with `email-update-draft-tool`, because the reply tool has no `cc`.
- **Logo:** included automatically. If the body contains `<img src="cid:nettt-logo">`, the MCP sends the logo in the same call that creates the draft. Do **not** add it separately with `email-add-draft-attachment-tool`: a draft that exists without a logo even briefly can be sent without one from an already open Outlook. If the MCP cannot find the logo, it does not create a draft and says why; pass that message on.
- **Editing:** `email-update-draft-tool`. The `body` replaces the entire text, so always send the complete HTML including signature and logo reference. The logo stays; if it is gone anyway, the tool restores it.
- **Never** use `email-send-draft-tool` or `email-send-mail-tool`, unless the user explicitly asks to send in this conversation.

If the mail tools are not available, give the email as plain text in the chat with the same structure, so the user can put it in Outlook themselves.

## Images in an email

Screenshots belong in the text as images, at the point where they explain something. Always deliver a complete draft: no placeholders like `[SCREENSHOT 1]` for the user to replace.

**Never** type out the contents of an image as base64 in `email-add-draft-attachment-tool`. A long string arrives truncated without an error, and an inline image cannot be removed from the draft or verified afterwards. Use the real files through a temporary message in Outlook on the Mac:

1. **Create the temporary message** with AppleScript, with the files as regular attachments. Use absolute paths and a subject you can find again:

   ```applescript
   tell application "Microsoft Outlook"
     set m to make new outgoing message with properties {subject:"Temporary: email images", content:"Will be deleted."}
     make new attachment at m with properties {file:(POSIX file "/absolute/path/step-1.png")}
     make new attachment at m with properties {file:(POSIX file "/absolute/path/step-2.png")}
     open m
   end tell
   ```

   `open m` is required: it puts the message in Concepten. `save m` throws an error in the new Outlook. Only work with the `m` you just created. `last outgoing message` can be one of the user's own drafts, which you must not open or change.
2. **Find the temporary message** with `email-search-mails-tool` on the subject. It usually appears within half a minute. Use `email-get-mail-tool` to check that all attachments are there.
3. **Create the real draft** with the complete HTML, including the "Image" building block from `references/html.md` and a separate `cid` per image.
4. **Add each image to the draft** with `email-add-draft-attachment-tool`: `source` is `mail`, `mail_id` is the temporary message, `attachment` is the file name, `inline` is `true` and `content_id` is the `cid` from the HTML.
5. **Verify the result.** The size in the tool's response must match the local file. `email-get-mail-tool` (`format` `html`, `find` `cid:`) shows whether every image is in the text.
6. **Clean up.** Close the window of the temporary message (`every window whose name contains` the subject) and move the message to `deleteditems` with `email-move-mail-tool`.

If an inline image is wrong anyway, create a new draft and move the old one to `deleteditems`. `email-remove-draft-attachment-tool` does not work on inline images.

If Outlook on the Mac is not available, say so and give the file paths, so the user can add the images themselves.

## Quick check

Go through this before the draft is created:

- Does a non-technical reader understand every sentence?
- Is the core in the first sentence?
- Is it clear what the client has to do, if anything?
- Does the greeting match how the client writes, and is je/u consistent?
- Has the text been through `nettt-fix-writing-style` (no em dashes, straight quotes, no AI phrases)?
- Only the HTML building blocks from `references/html.md`, with blank lines in the right places?
- Is the sender correct, and are the sender's name, email address and mailbox in the signature and the tool calls?
- Is `<img src="cid:nettt-logo" ...>` in the signature, and was the logo not added separately?
- Are screenshots real images in the text, with no placeholders to fill in?
- Documentation email: personal intro first, then the sentence that AI wrote the explanation, steps with a screenshot each, enclosed by the bold `--- 🤖 AI gegenereerd ---` marker before and after, then the usual closing line and signature?
- Draft, not sent?

## Keeping this skill up to date

This skill ships with the `nettt/nettt-tools` package and is shared by every Nettt project. If something in it is wrong, outdated or missing, do not edit the copy in this project (`.ai/skills/`, `.claude/skills/`, `.agents/skills/`): the next package update overwrites it. Tell the user what is wrong and advise fixing it in the `nettt-tools` repository, followed by a release and `composer update nettt/nettt-tools` in the projects. Keep the proposed fix generic, so it works for every project that uses this skill and not only this one.

The same applies to the tools the skill relies on, such as `nettt:*` artisan commands, the vm06 scripts or MCP tools. If one of them is missing, fails or behaves differently than described here, first check whether this project runs an older `nettt/nettt-tools` version and advise updating it. If the latest version has the same problem, advise upgrading the tool in its own repository. Do not work around it with a project-specific fix.

The Obsidian vault keeps its own copy of this skill in `.ai/skills/nettt-mail` (without this section). Apply every change to both copies so they stay the same.
