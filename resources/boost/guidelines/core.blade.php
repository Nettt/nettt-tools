{{--
    Nettt's Laravel & PHP Guidelines for AI Code Assistants

    Maintained by: Nettt (https://www.nettt.nl)
--}}

# Project Coding Guidelines

- This codebase follows Nettt's Laravel & PHP guidelines.
- Always activate the `nettt-php-guidelines` skill whenever writing, editing, reviewing, or formatting Laravel or PHP code.

# Client Documentation

- When the project has a `documentation/manifest.json`, the client-facing CMS documentation must always match the project. Activate the `nettt-documentation` skill whenever you add, change or remove anything the client notices in the CMS or on the website (blocks, fields, roles, modules, menus, settings), and update the docs, manifest and screenshots in the same piece of work.
- When the project has no `documentation/manifest.json` yet, activate the `nettt-documentation` skill when the user asks for documentation, docs, klantdocumentatie or a handleiding.

# Security for every new feature

A feature that adds or changes one of the items below is finished only when the check is done and a test sends hostile input to it, in the same piece of work.

- **Input** (form field, query or route parameter, header, cookie, import): validate type, length and allowed values on the server. Hostile input ends in a validation error, never in a 500.
- **Output** of anything a visitor or editor typed, also when it was stored first or handed to the view by a controller, view model or tag: encode it for the context it lands in. Antlers prints variables raw, so add `| sanitize`; Statamic only encodes `get:`, `post:` and `old:` itself. Blade's double curly braces encode for HTML only. Never write a value into a JavaScript string (`x-data`, `x-init`, event attributes, script blocks): read it in JavaScript, or pass it as JSON outside quotes (`| to_json`, `Js::from()`).
- **Route**: decide who may call it and enforce that with middleware and a policy. A route that changes something is a POST with CSRF, never a GET.
- **Query**: request values reach SQL through bindings only; column and direction names through a whitelist.
- **Upload**: validate mime type, extension and size, generate the file name, and keep executable types out of the public folder.
- **Permission**: test the URL itself as a visitor and as a user without the right, including someone else's id in the URL.

The test sends `"><script>alert(1)</script>');alert(2);//` and asserts that the encoded value is in the response. Asserting only that the raw value is absent also passes when the template is never reached.

Activate the `nettt-test-development` skill (step 9 and `references/security.md`) for the rule per output context, a worked example and the probe that attacks the local site.
