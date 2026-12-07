# Security reference

For step 9 of `nettt-test-development`, and for every other skill that judges whether visitor input is handled safely.

## Where encoding happens, and where it does not

| Engine | Output | Encoded? |
| --- | --- | --- |
| Blade | `{{ $x }}` | Yes, for HTML |
| Blade | `{!! $x !!}` | No |
| Antlers | `{{ get:x }}`, `{{ post:x }}`, `{{ old:x }}`, `{{ get_post:x }}` | Yes, for HTML: Statamic sanitises these four in the cascade |
| Antlers | every other variable: view model, controller data, tag output, `current_full_url`, `segment_1`, a field's `value` and `old` inside a form tag | **No. Antlers outputs variables raw** |

So in Antlers the request value that reaches a template through PHP (`$request->input('q')` passed on as `query`) is unencoded, while the same value read as `{{ get:q }}` is encoded. Trace the variable, do not trust its name.

HTML encoding only protects HTML. The context decides what is needed:

| Context | Example | Safe form |
| --- | --- | --- |
| HTML text | `<h2>Resultaten voor "{{ query }}"</h2>` | Antlers `{{ query \| sanitize }}`, Blade `{{ $query }}` |
| Attribute value | `value="{{ name }}"` | Same, and always quote the attribute |
| JavaScript string in an attribute (`x-data`, `x-init`, `@click`, `:class`, `onclick`) | `x-init="query = '{{ get:q }}'"` | Do not template the value into the string. Read it in JavaScript (`new URLSearchParams(location.search).get('q') ?? ''`), or pass JSON outside quotes: Antlers `x-data="{ query: {{ query \| to_json \| sanitize }} }"`, Blade `x-data="{ query: @js($query) }"` |
| JavaScript in a `<script>` block | `start: '{{ get:start }}'` | Read it in JavaScript, or Antlers `{{ value \| to_json:safe }}` outside quotes, Blade `@js($value)` |
| URL attribute (`href`, `src`, `action`) | `href="{{ link }}"` | Allow only relative paths and `http`, `https`, `mailto`, `tel`; then encode |
| HTML on purpose (`x-html`, `innerHTML`, `{!! !!}`, `\| raw`) | rich text | Only content from the CMS that an editor wrote; never a request value |

Why the JavaScript rows differ: the browser decodes entities in an attribute before Alpine or an event handler evaluates it, so `&#039;` is a quote again by the time the code runs. Inside `<script>` nothing is decoded, but a backslash still swallows the closing quote and `</script>` still closes the block.

## Worked example

A reflected XSS on a Statamic 6 site, reported from outside. Three contexts were open on the search and filter pages:

```antlers
<h2>Resultaten voor "{{ query }}"</h2>                      {{# HTML text, view-model variable: raw #}}
<input type="hidden" name="q" value="{{ hidden_q }}">       {{# attribute, view-model variable: raw #}}
<form x-data="liveSearch()" x-init="query = '{{ get:q }}'"> {{# JS string in an attribute: HTML-encoded, still open #}}
```

`/zoeken?q="><script>alert(1)</script>` ran in the first two; `/zoeken?q=');alert(1);//` ran in the third. The fix: `| entities` on the first two, and `x-init="query = new URLSearchParams(window.location.search).get('q') ?? ''"` for the third. No test, review or audit had sent a hostile value, and reading the template did not help: `{{ get:q }}` looks like the dangerous one and `{{ query }}` looks harmless, while the opposite was true.

## Reading the probe result

`security-probe.mjs` writes `security.md` and `security.json`. Per finding:

- **`xss`, script executed**: proven. Fix.
- **`xss`, not executed**: the breaking character came back unencoded in that context, but the confirming payload did not run (a filter, a CSP, a script error before it). Treat it as open until the response shows the character encoded.
- **`sql`, `open-redirect`, `csrf`, `authorisation` 200 on a protected route, `exposed-file` with secrets**: proven. Fix.
- **`errors`** (a 500 on hostile input): a defect. Validate the input or handle the type; a 500 on `?page[]=1` is the common one.
- **`debug`, `headers`, `cookies`**: measured locally. A stack trace and a debug toolbar are normal with `APP_DEBUG=true`; headers and `Secure` cookies are often set by the production web server or `.env`. Report them as "check on live" and let `nettt-launch-site` verify, unless the application is the place that should set them.
- **`host-header`**: check `TrustProxies` before reporting; trusting every proxy is only right behind a proxy that overwrites the header.

"Not proven by this run" in `security.md` lists what the probe could not decide. Each line there is yours to finish by hand:

- **Identifiers in a URL (IDOR).** Log in as user A, open user B's record by id. Repeat as a visitor. Check the policy or scope in the controller, not only the route middleware.
- **CP and admin permissions.** A role without the permission opens the URL directly (not through the menu) and posts to the action URL.
- **Stored input where staff read it.** The probe's test submissions carry its marker (`nxp....`). Open them in the CP submissions list, the admin panel and the logged notification mail: the payload must show as text.
- **Uploads.** Find where an accepted file landed. It must not be reachable under the public folder with an executable or scriptable type (`.php`, `.phtml`, `.svg`, `.html`).
- **Public API** (`/api`, GraphQL): which collections and fields it exposes, and whether drafts and private entries are filtered.

## The test that guards a fix

One feature test per fixed input, in the project's suite, so the release gate carries it from then on:

```php
it('encodes the search term wherever the search page shows it', function () {
    $payload = "Zoekterm \"><script>alert(1)</script>');alert(2);//";

    $this->get('/zoeken?'.http_build_query(['q' => $payload]))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee("');alert(2);//", false)
        ->assertSee('Resultaten voor &ldquo;Zoekterm &quot;&gt;&lt;script&gt;', false);
});
```

- Send all three breakers in one value: `"`, `<` and `'`.
- **Assert that the encoded value is there**, not only that the raw one is absent. A test that never reaches the template passes `assertDontSee` and proves nothing. In Statamic feature tests this happens for real: the cascade can keep the request the application booted with, which leaves `get:`, `post:` and `old:` empty.
- A JavaScript context has no encoded form to assert on: assert that the value is absent from the attribute or script, and add a browser test when the page reads it client-side.
- Authorisation: one test as a visitor and one as a user without the right, both on the URL itself. CSRF: a POST without token answers 419. Validation: the hostile value answers 422 or a redirect with errors, never 500.
