# Testing
Real WordPress + Playwright (`pwforms.js`): create from template, add fields by click and drag, reorder, edit, delete, publish, save, reload, render by shortcode, validate, submit, entries list and view, CSV download.
Direct checks: honeypot, timing token, bad token, validation, draft refusal, missing form, rate limit, CSV formula safety.
0.2: block saved and rendered with styles; style/CSS injection attempts via block and shortcode dropped; block editor (real WP) shows the block, live styled preview, form picker, colour and spacing panels; block in inserter.
Elementor widget: only a stub check (controls register, renders). Needs a real Elementor check on staging.
Not yet tested: mail delivery (no mail server in the test environment).

## 0.4
Real WordPress, eval (31 checks): logic cleaning (forward and self references dropped), hidden fields neither required nor stored nor trusted, every operator, calculation end to end (server ignores the posted total), CAPTCHA with a mocked provider (no token, good, bad, v3 score and action, provider down, fail-open filter, unconfigured), clamping, upload helpers, path traversal.
Browser (30 checks, `pw04.js`): builder (add, rename with formula follow, conditions UI, steps, calc, file), publish, reload, multi-step navigation and validation, live total, client and server file refusals, real upload, private storage, authenticated download, anonymous and bad-nonce refusals, entry delete removes file, form delete removes folder. CAPTCHA widget (7 checks, stubbed provider script). No-JS multipart post.
Not tested: the real Cloudflare and Google services (sandbox blocks them), Nginx deny rule, mail delivery, Elementor itself.

## 0.5
Eval (34 checks): name parts defaults, one part, three parts, none (first forced on), required and hidden-part handling, phone E.164 and refusals, 00 prefix, national number without JS, date format/min/max/no-past, rendering, Automator picker parts, starter templates. Browser (22 checks, `pw05.js`): builder part toggles (cannot hide the last part), phone and date settings, front end flag list (search, pick UK, +44), calendar with past days disabled, display format vs posted ISO value, client-side phone validity, stored E.164 and name parts. Automator bridge (3 checks): parts become first and last name, one-part names, explicit dotted mapping.
