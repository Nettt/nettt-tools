# Living page

The page the user follows during the whole delivery round. All page text is Dutch. Build it from the skeleton below after `Artifact` `action: "quickstart"` (`intent: "other"`); where the quickstart's page contract differs from this skeleton, the contract wins.

## File and publishing

- Write the page to the session's scratchpad directory (or another temp directory outside the repository), never into the project: it must not end up in a commit.
- Title: `Oplevering <Klant>`. Icon on the first publish: `checklist`.
- Publish once, give the user the link, and keep the same file path for every update so the URL stays the same.

## Update rules

Update after every answer, every status change and every finished step:

- Small change (a status chip, one decision, one check): `Artifact` publish with `edits` on the same `file_path`.
- Larger change (several tickets, a new block): Edit the file, then publish the same `file_path` in the same response.
- Bump "Bijgewerkt" in the header on every publish.
- A check that turned out wrong stays visible, struck through, with one line why ("Klopt niet: de mail gaat alleen naar nieuwe orders, zie `app/Listeners/SendOrderMail.php:31`").

## Statuses

One chip per ticket, in the overview table and in the ticket block. Exactly one of:

| Chip | Class | Meaning |
|---|---|---|
| Wacht | `s-wait` | Collected, review gate not checked yet |
| Review nodig | `s-review` | No finished review (no report, or an open decision); waits for `nettt-tickets-review` |
| Gereviewd | `s-ok` | Review finished, spec gate passed or running |
| Terug naar review | `s-fix` | Blocking problem in the spec gate; sent back, not in this release |
| Klaar voor release | `s-dev` | Reviewed and spec gate passed, waiting for the release |
| Live | `s-live` | Released, deployed and verified live |
| Niet meegenomen | `s-skip` | Left out of this round (unclear or not chosen); show the reason |

## Check results

Used for the review gate, the spec gate and the live check of each ticket.

| Class | Label | Use for |
|---|---|---|
| `f-crit` | Blokkeert | Stops the ticket: no finished review, or a blocking problem in the spec gate |
| `f-warn` | Let op | A non-blocking deviation or a caveat the user decided on |
| `f-ok` | Ok | Checked and correct; say what you checked |

## Skeleton

```html
<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Oplevering Klantnaam</title>
<style>
:root {
  --bg: #f7f7f5; --surface: #ffffff; --text: #1d1d1b; --muted: #6b6b66; --line: #e3e3de;
  --crit: #b42318; --crit-bg: #fdecea; --warn: #9a5b00; --warn-bg: #fff4e0;
  --ok: #1e7a3c; --ok-bg: #e7f6ec; --info: #1f5fbf; --info-bg: #e8f0fc;
  --dev: #6b3fb5; --dev-bg: #f1ebfb; --wait: #55554f; --wait-bg: #ededea;
}
@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --bg: #161615; --surface: #1f1f1d; --text: #ececea; --muted: #a3a39d; --line: #34342f;
    --crit: #ff8a80; --crit-bg: #3a1714; --warn: #ffc56b; --warn-bg: #362810;
    --ok: #7bd99a; --ok-bg: #12301d; --info: #8ab4ff; --info-bg: #15243d;
    --dev: #c6a6ff; --dev-bg: #2a1f3d; --wait: #c2c2bc; --wait-bg: #2b2b28;
  }
}
:root[data-theme="dark"] {
  --bg: #161615; --surface: #1f1f1d; --text: #ececea; --muted: #a3a39d; --line: #34342f;
  --crit: #ff8a80; --crit-bg: #3a1714; --warn: #ffc56b; --warn-bg: #362810;
  --ok: #7bd99a; --ok-bg: #12301d; --info: #8ab4ff; --info-bg: #15243d;
  --dev: #c6a6ff; --dev-bg: #2a1f3d; --wait: #c2c2bc; --wait-bg: #2b2b28;
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 960px; margin: 0 auto; padding: 24px 16px 64px; }
header p { color: var(--muted); margin: 4px 0 0; }
section { background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: 16px; margin-top: 20px; }
h1 { font-size: 1.5rem; margin: 0; } h2 { font-size: 1.15rem; margin: 0 0 8px; } h3 { font-size: .95rem; margin: 16px 0 6px; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: .9rem; }
th, td { text-align: left; padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
code { font-size: .85em; overflow-wrap: anywhere; }
.chip { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .8rem; font-weight: 600; white-space: nowrap; }
.s-wait { color: var(--wait); background: var(--wait-bg); }
.s-review { color: var(--info); background: var(--info-bg); }
.s-ok { color: var(--ok); background: var(--ok-bg); }
.s-fix { color: var(--warn); background: var(--warn-bg); }
.s-dev { color: var(--dev); background: var(--dev-bg); }
.s-live { color: var(--bg); background: var(--ok); }
.s-skip { color: var(--muted); background: transparent; border: 1px dashed var(--line); }
ul.findings { list-style: none; padding: 0; margin: 0; }
ul.findings li { border-left: 4px solid; padding: 6px 10px; margin: 6px 0; border-radius: 4px; }
.f-crit { border-color: var(--crit); background: var(--crit-bg); }
.f-warn { border-color: var(--warn); background: var(--warn-bg); }
.f-ok { border-color: var(--ok); background: var(--ok-bg); }
.f-label { font-weight: 700; margin-right: 6px; }
.wrong { text-decoration: line-through; opacity: .7; }
dl.decisions dt { font-weight: 600; margin-top: 8px; }
dl.decisions dd { margin: 2px 0 0; color: var(--muted); }
</style>
</head>
<body>
<main>
  <header>
    <h1>Oplevering Klantnaam</h1>
    <p>Project <code>project-map</code> · server vm06 · laatste release <code>1.4.0</code> · Bijgewerkt 20-11-2026 14:05</p>
  </header>

  <section id="overzicht">
    <h2>Overzicht</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>Ticket</th><th>Onderwerp</th><th>Hoofdticket</th><th>Status</th><th>Open</th></tr></thead>
      <tbody>
        <tr><td><a href="#t-512">#512</a></td><td>Maattabel per product</td><td>#498</td><td><span class="chip s-dev">Klaar voor release</span></td><td>-</td></tr>
        <tr><td>#520</td><td>Nieuw contactformulier</td><td>-</td><td><span class="chip s-review">Review nodig</span></td><td>Geen rapport in <code>_bestanden/controle/520/</code></td></tr>
        <tr><td>#517</td><td>Exportknop orders</td><td>#503</td><td><span class="chip s-skip">Niet meegenomen</span></td><td>Geen merge-commit op develop</td></tr>
        <tr><td>geen ticket</td><td>Merge <code>a1b2c3d</code> zonder ticket</td><td>-</td><td><span class="chip s-wait">Wacht</span></td><td>Meenemen in release?</td></tr>
      </tbody>
    </table></div>
  </section>

  <section id="t-512">
    <h2>#512 Controle: Maattabel per product <span class="chip s-dev">Klaar voor release</span></h2>
    <p>Hoofdticket #498 · branch <code>feature/size-table</code> · merge <code>a1b2c3d</code> · review <code>_bestanden/controle/512/rapport.md</code></p>

    <h3>Controles</h3>
    <ul class="findings">
      <li class="f-ok"><span class="f-label">Ok</span>Review: rapport aanwezig, oordeel "goed met opmerkingen", geen open beslissingen, fixes van de reviewer staan op develop.</li>
      <li class="f-ok"><span class="f-label">Ok</span>Spec-check: wat er gebouwd is klopt met #498, geen mails of koppelingen die afgaan.</li>
      <li class="f-warn"><span class="f-label">Let op</span>Afwijking die niet blokkeert, met de keuze van de product owner.</li>
      <li class="f-ok"><span class="f-label">Ok</span>Live: commando of pagina waarmee gecontroleerd is, en het resultaat.</li>
      <li class="f-warn wrong"><span class="f-label">Let op</span>... <em>Klopt niet: reden.</em></li>
    </ul>

    <h3>Beslissingen</h3>
    <dl class="decisions">
      <dt>Vraag zoals gesteld</dt><dd>Antwoord van de product owner, met datum en tijd.</dd>
    </dl>
  </section>

  <section id="afronding">
    <h2>Afronding</h2>
    <ul>
      <li>Spec-check: ...</li>
      <li>Release: <code>1.5.0</code>, deploy (Envoyer op vm06, of FTP-upload op vm05): ...</li>
      <li>Live gecontroleerd: ...</li>
      <li>Tickets afgerond: #512 (0,5 u), ...</li>
      <li>Mailconcept: ...</li>
    </ul>
  </section>
</main>
</body>
</html>
```
